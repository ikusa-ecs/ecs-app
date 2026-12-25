<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Support\SfChange;
use App\Support\SfInboxRegister;
use App\Support\SfPull;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 登録したあとにSFの商談・申込書が変わったら知らせ、OKでECSの案件に反映する（2026-12-23 小沼さん）。
 * 本物のSFにはつながず、にせものの返事で確かめる。
 */
class SfChangeTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '006AAAAAAAAAAAAAC1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
    }

    private function pull(array $over = []): array
    {
        config([
            'services.salesforce.url' => 'https://example.my.salesforce.com',
            'services.salesforce.client_id' => 'test-id',
            'services.salesforce.client_secret' => 'test-secret',
        ]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => Http::response(['done' => true, 'totalSize' => 1, 'records' => [$over + [
                'Id' => self::ID, 'Name' => '更新テスト商談', 'StageName' => 'Bヨミ',
                'Account' => ['Name' => 'テスト株式会社'], 'Owner' => ['Email' => 'sales@example.com'],
                'kaisaibi__c' => '2027-02-10', 'ninzu__c' => 80, 'OpportunityLineItems' => null, 'apply_info__r' => null,
            ]]]),
        ]);

        return SfPull::run(true);
    }

    private function registered(array $over = []): Project
    {
        $this->pull($over);
        $r = SfInboxRegister::register($this->item(), '東京', null);
        $this->assertTrue($r['ok'], $r['message']);

        return Project::findOrFail($r['project_id']);
    }

    private function item(): SfInboxItem
    {
        return SfInboxItem::where('sf_opportunity_id', self::ID)->firstOrFail();
    }

    private function sales(array $over = []): Person
    {
        return PersonFactory::new()->create($over + ['email' => 'sales@example.com', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
    }

    /** 行を「項目 => 行」で。 */
    private function rows(): array
    {
        return array_column(SfChange::view($this->item())['rows'] ?? [], null, 'field');
    }

    public function test_変わった項目だけ知らせ_OKで反映して消える(): void
    {
        $p = $this->registered();
        $me = $this->sales();
        $this->assertSame(0, $this->pull()['changed'], '同じ中身なら知らせない');

        $this->assertSame(1, $this->pull(['StageName' => '受注', 'ninzu__c' => 100])['changed']);
        $this->assertSame(80, (int) $p->fresh()->guest_count, 'OKを押すまで案件は変わらない');
        $this->assertSame(0, $this->pull(['StageName' => '受注', 'ninzu__c' => 100])['changed'], '同じ変更は1回だけ数える');
        $this->assertEqualsCanonicalizing(['yomi', 'guest_count'], array_keys($this->rows()));

        $this->actingAsPerson($me)->get('/mypage')->assertOk()->assertSee('Salesforceで更新されました。ECSの情報も更新しますか？');
        $this->actingAsPerson($me)->get('/project-form?project='.$p->id)->assertOk()->assertSee('Salesforceで更新されました。ECSの情報も更新しますか？');

        $v = SfChange::view($this->item());
        $this->actingAsPerson($me)->post('/sf-change/'.$this->item()->id, ['token' => $v['token'], 'do' => 'apply', 'pick' => ['yomi' => 'opp', 'guest_count' => 'opp']])
            ->assertRedirect('/mypage')->assertSessionHas('sfc_status');
        $p->refresh();
        $this->assertSame('確定', $p->yomi);
        $this->assertSame(100, (int) $p->guest_count);
        $this->assertNull($this->item()->changed_at);
        $this->assertSame(0, $this->pull(['StageName' => '受注', 'ninzu__c' => 100])['changed'], '反映した変更はもう出ない');
        $this->actingAsPerson($me)->get('/mypage')->assertOk()->assertDontSee('Salesforceで更新されました。');
    }

    public function test_人が直した項目は今のままを選んでおく_このままで確認ずみにできる(): void
    {
        $p = $this->registered();
        $me = $this->sales();
        $p->update(['guest_count' => 90]);
        $this->pull(['ninzu__c' => 100]);
        $row = $this->rows()['guest_count'];
        $this->assertTrue($row['touched']);
        $this->assertSame(SfChange::KEEP, $row['default']);

        $v = SfChange::view($this->item());
        $this->actingAsPerson($me)->post('/sf-change/'.$this->item()->id, ['token' => $v['token'], 'do' => 'keep', 'pick' => ['guest_count' => 'opp']]);
        $this->assertSame(90, (int) $p->fresh()->guest_count);
        $this->assertNull($this->item()->changed_at);
        $this->assertSame(0, $this->pull(['ninzu__c' => 100])['changed']);
    }

    public function test_申込書が届いて商談と違うときは両方から選べる(): void
    {
        $p = $this->registered();
        $this->pull(['apply_info__r' => ['participants_number__c' => 120, 'event_place_name__c' => 'テスト会館']]);
        $rows = $this->rows();
        $this->assertSame('120', preg_replace('/\D/', '', $rows['guest_count']['options']['apply']['text']));
        $this->assertSame('apply', $rows['guest_count']['default']);
        $this->assertArrayNotHasKey('location', $rows, '空欄だった会場は自動で入ったので、もう聞かない');
        $this->assertSame('テスト会館', $p->fresh()->location);
        $this->assertSame(80, (int) $p->fresh()->guest_count, '入っていた人数は変えない');

        $res = SfChange::apply($this->item(), $this->sales(), ['guest_count' => 'apply'], SfChange::view($this->item())['token']);
        $this->assertTrue($res['ok'], $res['message']);
        $this->assertSame(120, (int) $p->fresh()->guest_count);
        $this->assertSame('テスト会館', $p->fresh()->location);

        // 商談も申込書も変わって値が違う＝両方出る
        $this->pull(['ninzu__c' => 110, 'apply_info__r' => ['participants_number__c' => 130, 'event_place_name__c' => 'テスト会館']]);
        $this->assertSame(['opp', 'apply'], array_keys($this->rows()['guest_count']['options']));
    }

    /** 申込書は空欄だけ自動で入れる（2026-12-25 説明会・横山さん）。 */
    public function test_申込書は空欄だけ自動で入る(): void
    {
        $p = $this->registered();
        $p->update(['event_start_time' => '10:00']);   // 人が入れた時間
        $form = ['apply_info__r' => ['event_place_name__c' => 'テスト会館']];
        $this->assertSame(0, $this->pull($form)['changed'], '入れるだけで済んだら知らせない');
        $this->assertSame('テスト会館', $p->fresh()->location);
        $this->assertSame('10:00', substr((string) $p->fresh()->event_start_time, 0, 5));
        $h = \App\Models\ProjectHistory::where('project_id', $p->id)->where('field', 'location')->latest('id')->first();
        $this->assertStringContainsString('申込書', (string) $h->source);

        // あとで人が空に戻しても、同じ申込書では入れ直さない
        $p->fresh()->update(['location' => null]);
        $this->pull($form);
        $this->assertNull($p->fresh()->location);
    }

    public function test_申込書の自動は_商談と食い違うとき・キャンセルの案件には入れない(): void
    {
        $p = $this->registered(['ninzu__c' => null]);
        $this->assertNull($p->guest_count);
        $this->pull(['ninzu__c' => 50, 'apply_info__r' => ['participants_number__c' => 60]]);
        $this->assertNull($p->fresh()->guest_count, 'どちらが正しいかは人が選ぶ');
        $this->assertSame(['opp', 'apply'], array_keys($this->rows()['guest_count']['options']));

        $p->fresh()->update(['is_cancelled' => true]);
        $this->pull(['ninzu__c' => null, 'apply_info__r' => ['event_place_name__c' => 'テスト会館']]);
        $this->assertNull($p->fresh()->location);
    }

    public function test_申込書の自動は_連日の本番の空欄にも入る(): void
    {
        $p = $this->registered(['kaisainissu__c' => 3]);
        $days = Project::where('parent_project_id', $p->id)->orderBy('start_date')->get();
        $days[1]->update(['location' => '別の会場']);
        $this->pull(['kaisainissu__c' => 3, 'apply_info__r' => ['event_place_name__c' => 'テスト会館']]);
        $this->assertSame(['テスト会館', 'テスト会館', '別の会場'], [$p->fresh()->location, $days[0]->fresh()->location, $days[1]->fresh()->location]);
    }

    public function test_SFで空になった項目・元に戻した変更・申込書が読めない回は知らせない(): void
    {
        $p = $this->registered();
        $this->assertSame(0, $this->pull(['ninzu__c' => null])['changed']);
        $this->assertSame(80, (int) $p->fresh()->guest_count);
        $this->assertSame(1, $this->pull(['ninzu__c' => 100])['changed']);
        $this->pull();
        $this->assertNull($this->item()->changed_at, 'SFで元に戻したら知らせも消える');
    }

    public function test_見ている間に変わったら反映しない(): void
    {
        $p = $this->registered();
        $this->pull(['ninzu__c' => 100]);
        $old = SfChange::view($this->item())['token'];
        $this->pull(['ninzu__c' => 200]);
        $this->assertFalse(SfChange::apply($this->item(), $this->sales(), ['guest_count' => 'opp'], $old)['ok']);
        $this->assertSame(80, (int) $p->fresh()->guest_count);
    }

    public function test_連日は開催日を動かさず_同じ値の日だけ一緒に直す(): void
    {
        $p = $this->registered(['kaisainissu__c' => 3]);
        $days = Project::where('parent_project_id', $p->id)->orderBy('start_date')->get();
        $this->assertCount(2, $days);
        $days[1]->update(['guest_count' => 30]);   // 3日目だけ人が直した

        $this->pull(['kaisainissu__c' => 3, 'ninzu__c' => 100, 'kaisaibi__c' => '2027-02-11']);
        $v = SfChange::view($this->item());
        $this->assertArrayNotHasKey('start_date', array_column($v['rows'], null, 'field'));
        $this->assertStringContainsString('開催日がSFで', implode('', $v['notes']));
        SfChange::apply($this->item(), $this->sales(), ['guest_count' => 'opp', 'start_date' => 'opp'], $v['token']);
        $this->assertSame([100, 100, 30], [(int) $p->fresh()->guest_count, (int) $days[0]->fresh()->guest_count, (int) $days[1]->fresh()->guest_count]);
        $this->assertSame('2027-02-10', $p->fresh()->start_date->format('Y-m-d'));
    }

    public function test_コンテンツ未定で登録しても_決まったら案件名も変わる(): void
    {
        \App\Models\Content::create(['id' => 'CT-901', 'content_name' => 'テスト謎']);
        \App\Models\SfProduct::create(['sf_product_id' => '01tAAAAAAAAAAAAAA1', 'name' => 'テスト謎', 'handling' => 'content', 'content_id' => 'CT-901']);
        $p = $this->registered();
        $this->assertSame('（コンテンツ未定）', $p->project_name);
        $line = ['Product2Id' => '01tAAAAAAAAAAAAAA1', 'PricebookEntry' => ['Product2' => ['Id' => '01tAAAAAAAAAAAAAA1', 'Name' => 'テスト謎']]];
        $this->pull(['OpportunityLineItems' => ['records' => [$line]]]);
        SfChange::apply($this->item(), $this->sales(), ['content_names' => 'opp'], SfChange::view($this->item())['token']);
        $this->assertSame(['テスト謎', ['テスト謎']], [$p->fresh()->project_name, $p->fresh()->content_names]);
    }

    public function test_設営日つきは_日程を確かめる知らせも出す(): void
    {
        $p = $this->registered();
        $d = Project::create(['id' => 'P-2027-9001', 'project_name' => '設営', 'start_date' => '2027-02-09', 'date_type' => '前日設営', 'parent_project_id' => $p->id, 'office' => '東京']);
        $this->pull(['ninzu__c' => 100]);
        $this->assertSame([], SfChange::view($this->item())['notes']);   // 開催日が変わらなければ出さない
        $this->pull(['kaisaibi__c' => '2027-03-05']);
        $v = SfChange::view($this->item());
        $this->assertStringContainsString('前日設営（2/9）', implode('', $v['notes']));
        $r = SfChange::apply($this->item(), $this->sales(), ['start_date' => 'opp'], $v['token']);
        $this->assertStringContainsString('前日設営（2/9）', $r['message']);
        $this->assertSame(['2027-03-05', '2027-02-09'], [$p->fresh()->start_date->format('Y-m-d'), $d->fresh()->start_date->format('Y-m-d')]);
    }

    public function test_失注から戻ったヨミは_人が直した扱いにしない(): void
    {
        $this->registered();
        $this->pull(['StageName' => '失注']);
        $this->pull(['StageName' => 'Aヨミ']);
        $this->assertSame([false, 'opp'], [$this->rows()['yomi']['touched'], $this->rows()['yomi']['default']]);
    }

    public function test_失注の前にOKを押していなかった変更は_戻ったときの知らせに出る(): void
    {
        $p = $this->registered();
        $this->pull(['ninzu__c' => 100]);                              // 知らせが出たが、押さないまま
        $this->pull(['ninzu__c' => 100, 'StageName' => '失注']);
        $this->assertNull($this->item()->changed_at);
        $this->pull(['ninzu__c' => 100, 'StageName' => '失注']);       // 失注のまま読み直しても、またキャンセルにしない
        $this->assertNull($this->item()->changed_at);
        $this->pull(['ninzu__c' => 100, 'StageName' => 'Aヨミ']);
        $this->assertSame(['yomi', 'guest_count'], array_keys($this->rows()));
        $v = SfChange::view($this->item());
        $this->assertTrue(SfChange::apply($this->item(), $this->sales(), ['yomi' => 'opp', 'guest_count' => 'opp'], $v['token'])['ok']);
        $this->assertSame([100, 'Aヨミ'], [(int) $p->fresh()->guest_count, $p->fresh()->yomi]);
        $this->pull(['ninzu__c' => 100, 'StageName' => 'Aヨミ']);
        $this->assertNull($this->item()->changed_at);
    }

    public function test_失注の前に確認ずみにした変更は_戻ったときに出さない(): void
    {
        $this->registered();
        $this->pull(['ninzu__c' => 100]);
        $v = SfChange::view($this->item());
        SfChange::apply($this->item(), $this->sales(), [], $v['token']);   // ECSはこのまま
        $this->pull(['ninzu__c' => 100, 'StageName' => '失注']);
        $this->pull(['ninzu__c' => 100, 'StageName' => 'Aヨミ']);
        $this->assertSame(['yomi'], array_keys($this->rows()));
    }

    public function test_失注から同じヨミで戻り_実施に戻したあとの失注でも_キャンセルになる(): void
    {
        $p = $this->registered();
        $this->pull(['StageName' => '失注']);
        $this->assertTrue((bool) $p->fresh()->is_cancelled);
        $this->pull();                                                  // 前と同じBヨミで復活＝知らせる違いは無い
        $this->assertNull($this->item()->changed_at);
        $this->assertTrue((bool) $p->fresh()->is_cancelled);            // 実施に戻すのは人
        $p->fresh()->update(['is_cancelled' => false]);
        $this->pull();
        $this->assertFalse((bool) $p->fresh()->is_cancelled);
        $this->pull(['StageName' => '失注']);
        $this->assertTrue((bool) $p->fresh()->is_cancelled);
    }

    public function test_復活の知らせにOKを押さないうちの失注でも_キャンセルになる(): void
    {
        $p = $this->registered();
        $this->pull(['StageName' => '失注']);
        $this->pull(['StageName' => 'Aヨミ', 'ninzu__c' => 100]);
        $this->assertNotNull($this->item()->changed_at);
        $p->fresh()->update(['is_cancelled' => false]);
        $this->pull(['StageName' => '失注', 'ninzu__c' => 100]);
        $this->assertTrue((bool) $p->fresh()->is_cancelled);
        $this->assertNull($this->item()->changed_at);
        $p->fresh()->update(['is_cancelled' => false]);
        $this->pull(['StageName' => '失注', 'ninzu__c' => 100]);        // 失注のまま読み直しただけなら戻さない
        $this->assertFalse((bool) $p->fresh()->is_cancelled);
        $this->pull(['StageName' => 'Aヨミ', 'ninzu__c' => 100]);
        $this->assertSame(['yomi', 'guest_count'], array_keys($this->rows()));
    }

    public function test_会場住所が短くなるだけなら今のままを選んでおく(): void
    {
        $long = ['kaijoanken__r' => ['kaijojusho__c' => 'テスト会館 東京都千代田区1-1 3F']];
        $this->registered($long);
        $this->pull(['kaijoanken__r' => ['kaijojusho__c' => 'テスト会館']]);
        $this->assertSame([true, 'keep'], [$this->rows()['location']['shorter'], $this->rows()['location']['default']]);
        $this->actingAsPerson($this->sales())->get('/mypage')->assertOk()->assertSee('今のほうがくわしい住所です');
        $this->pull(['kaijoanken__r' => ['kaijojusho__c' => '別の会館 大阪市北区2-2']]);
        $this->assertSame([false, 'opp'], [$this->rows()['location']['shorter'], $this->rows()['location']['default']]);
    }

    public function test_押せる人(): void
    {
        $this->registered();
        $this->pull(['ninzu__c' => 100]);
        $url = '/sf-change/'.$this->item()->id;
        $other = $this->sales(['email' => 'other@example.com', 'office' => '福岡']);
        $this->actingAsPerson($other)->post($url)->assertForbidden();
        $this->actingAsPerson($other)->get('/mypage')->assertOk()->assertDontSee('Salesforceで更新されました。');
        $staff = $this->sales(['email' => 'st@example.com', 'permission' => 'staff', 'role' => 'staff']);
        $this->assertNotSame(200, $this->actingAsPerson($staff)->post($url)->getStatusCode());
        $this->assertNotNull($this->item()->changed_at);
    }

    public function test_失注は更新の知らせでなくキャンセルのまま(): void
    {
        $this->registered();
        $this->pull(['ninzu__c' => 100]);
        $this->pull(['StageName' => '失注']);
        $this->assertNull($this->item()->changed_at);
        $this->assertNotNull($this->item()->lost_at);
    }
}
