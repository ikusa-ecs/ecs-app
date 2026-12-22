<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Models\SfProduct;
use App\Support\SfInboxSample;
use App\Support\SfOffice;
use App\Support\SfOpportunityMap;
use App\Support\SfProductCsv;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Salesforce連携の「SFにつながなくても作れる部分」（2026-11-16）。
 *  ・拠点の読み替え（SfOffice）
 *  ・商品の対応表の取込（取り込み直しても人の設定が消えない）
 *  ・受信箱（案件が増えるのは「登録」を押したときだけ・二重登録しない・管理者以上だけ）
 */
class SfIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): Person
    {
        return PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);
    }

    // ── 拠点 ──

    public function test_拠点はオフィスを落として6拠点に合えば読み替える(): void
    {
        $this->assertSame('東京', SfOffice::toEcs('東京オフィス'));
        $this->assertSame('札幌', SfOffice::toEcs('札幌オフィス'));
        $this->assertSame('名古屋', SfOffice::toEcs(' 名古屋オフィス　'));
        $this->assertSame('大阪', SfOffice::toEcs('大阪'));
    }

    public function test_読み替えられない拠点は空にせず要確認_null(): void
    {
        $this->assertNull(SfOffice::toEcs('東北・北海道オフィス'));
        $this->assertNull(SfOffice::toEcs(''));
        $this->assertNull(SfOffice::toEcs(null));
        $this->assertNull(SfOffice::toEcs('横浜オフィス'));
    }

    // ── 商品の対応表 ──

    public function test_205件のCSVを取り込める_候補は写すだけで無視に決めない(): void
    {
        $r = SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));

        $this->assertSame(205, $r['created']);
        $this->assertSame([], $r['skipped']);
        $this->assertSame(205, SfProduct::count());
        $this->assertSame(205, SfProduct::where('handling', SfProduct::PENDING)->count());
        $this->assertSame(28, SfProduct::whereNotNull('hint')->count());
        $this->assertSame('△機材の可能性', SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->value('hint'));
    }

    public function test_取り込み直しても人が決めた扱いとメモは消えない(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        $csv = (string) file_get_contents(SfProductCsv::bundledPath());
        SfProductCsv::import($csv);

        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['handling' => 'content', 'content_id' => 'CT-001', 'note' => '確認ずみ']);
        SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->update(['handling' => 'ignore']);

        // 名前が変わったCSVを取り込み直す
        $csv2 = str_replace('チャンバラ合戦（合戦・運動）', 'チャンバラ合戦・新（合戦・運動）', $csv);
        $r = SfProductCsv::import($csv2);

        $this->assertSame(0, $r['created']);
        $this->assertSame(205, $r['updated']);
        $row = SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->first();
        $this->assertSame('チャンバラ合戦・新（合戦・運動）', $row->name);
        $this->assertSame('content', $row->handling);
        $this->assertSame('CT-001', $row->content_id);
        $this->assertSame('確認ずみ', $row->note);
        $this->assertSame('ignore', SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->value('handling'));
    }

    public function test_対応表の画面で1件ずつ保存できる_コンテンツは台帳にあるものだけ(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        $me = $this->manager();

        $this->actingAsPerson($me)->get('/sf-products')->assertOk()->assertSee('まだ決めていない商品')->assertSee('205');

        $this->actingAsPerson($me)->postJson('/sf-products/save', ['sf_product_id' => '01tTL00000GeaGTYAZ', 'handling' => 'content', 'content_id' => 'CT-999'])
            ->assertStatus(422);
        $this->actingAsPerson($me)->postJson('/sf-products/save', ['sf_product_id' => '01tTL00000GeaGTYAZ', 'handling' => 'content', 'content_id' => 'CT-001'])
            ->assertOk()->assertJson(['ok' => true, 'pending' => 204]);
        $this->assertSame('CT-001', SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->value('content_id'));

        // 未対応に戻すと、コンテンツのつながりも外れる
        $this->actingAsPerson($me)->postJson('/sf-products/save', ['sf_product_id' => '01tTL00000GeaGTYAZ', 'handling' => 'pending'])
            ->assertOk()->assertJson(['pending' => 205]);
        $this->assertNull(SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->value('content_id'));
    }

    public function test_あそ研の商品ははじめから印つき_画面で外せて取り込み直しても戻らない(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        $me = $this->manager();

        // 商品ファミリが「あそ研」の商品だけ、はじめから「あそ研も一緒に付ける」
        $this->assertGreaterThan(0, SfProduct::where('family', 'あそ研')->count());
        $this->assertSame(0, SfProduct::where('family', 'あそ研')->where('with_asoken', false)->count());
        $this->assertSame(0, SfProduct::where('family', '!=', 'あそ研')->where('with_asoken', true)->count());

        $asoken = SfProduct::where('family', 'あそ研')->first();
        $this->actingAsPerson($me)->get('/sf-products?show=all')->assertOk()->assertSee('も一緒に付ける');

        // 印を送らない保存では、今の印を残す
        $this->actingAsPerson($me)->postJson('/sf-products/save', ['sf_product_id' => $asoken->sf_product_id, 'handling' => 'content', 'content_id' => 'CT-001'])
            ->assertOk()->assertJson(['with_asoken' => true]);
        // 画面で外せる
        $this->actingAsPerson($me)->postJson('/sf-products/save', ['sf_product_id' => $asoken->sf_product_id, 'handling' => 'content', 'content_id' => 'CT-001', 'with_asoken' => '0'])
            ->assertOk()->assertJson(['with_asoken' => false]);

        // 取り込み直しても、人が外した印は戻らない
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        $this->assertFalse((bool) $asoken->fresh()->with_asoken);
    }

    public function test_あそ研も一緒に付ける商品は_コンテンツとあそ研の2つで案件になる(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['handling' => 'content', 'content_id' => 'CT-001', 'with_asoken' => true]);
        SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->update(['handling' => 'ignore']);
        $payload = SfInboxSample::payloads()[0];

        // 台帳に「あそ研」が無いあいだは足さずに、注意で知らせる（黙って落とさない）
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['チャンバラ合戦'], array_column($p['contents'], 'content_name'));
        $this->assertStringContainsString('あそ研', implode(' ', $p['warnings']));

        // 台帳にあれば、2つ付く
        Content::create(['id' => 'CT-002', 'content_name' => 'あそ研']);
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['チャンバラ合戦', 'あそ研'], array_column($p['contents'], 'content_name'));
        $attrs = SfOpportunityMap::toProjectAttributes($p);
        $this->assertSame(['CT-001', 'CT-002'], $attrs['content_ids']);
        $this->assertSame('チャンバラ合戦・あそ研', $attrs['project_name']);

        // 印を外すと1つだけ
        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['with_asoken' => false]);
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['チャンバラ合戦'], array_column($p['contents'], 'content_name'));

        // 「あそ研」そのものにつないだ商品に印が付いていても、あそ研は1つだけ
        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['content_id' => 'CT-002', 'with_asoken' => true]);
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['あそ研'], array_column($p['contents'], 'content_name'));
    }

    // ── 受信箱 ──

    public function test_受信箱に入っても見ても案件は増えない(): void
    {
        SfInboxSample::seed();
        $this->actingAsPerson($this->manager())->get('/sf-inbox?office=all')
            ->assertOk()->assertSee('案件として登録')->assertSee('見本')->assertSee('要確認')
            ->assertSee('複数日です');

        $this->assertSame(4, SfInboxItem::count());
        $this->assertSame(0, Project::count());
    }

    public function test_下見は対応表で引く_未対応は名前で出し無視は出さない(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['handling' => 'content', 'content_id' => 'CT-001']);
        SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->update(['handling' => 'ignore']);

        $payload = SfInboxSample::payloads()[0];
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['チャンバラ合戦'], array_column($p['contents'], 'content_name'));
        $this->assertSame([], $p['unmatched']);   // エアー遊具は無視＝出さない

        // エアー遊具を未対応に戻すと、名前のまま「未対応」に出る
        SfProduct::where('sf_product_id', '01tTL00000GeaGjYAJ')->update(['handling' => 'pending']);
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['エアー遊具（合戦・運動）'], array_column($p['unmatched'], 'name'));

        // 商品Idが来ないとき（調査のときのSOQLの形）は、括弧つきフルネームで引く
        unset($payload['OpportunityLineItems']['records'][0]['Product2Id'], $payload['OpportunityLineItems']['records'][0]['PricebookEntry']['Product2']['Id']);
        $p = SfOpportunityMap::preview($payload);
        $this->assertSame(['チャンバラ合戦'], array_column($p['contents'], 'content_name'));
    }

    public function test_登録を押したときだけ案件が1件でき_二重には登録できない(): void
    {
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        SfProductCsv::import((string) file_get_contents(SfProductCsv::bundledPath()));
        SfProduct::where('sf_product_id', '01tTL00000GeaGTYAZ')->update(['handling' => 'content', 'content_id' => 'CT-001']);
        SfInboxSample::seed();
        $me = $this->manager();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000001')->first();

        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertRedirect('/sf-inbox');
        $this->assertSame(1, Project::count());

        $project = Project::first();
        $this->assertSame('P-2027-0001', $project->id);
        $this->assertSame('東京', $project->office);
        $this->assertSame('2027-01-20', $project->start_date->format('Y-m-d'));
        $this->assertSame('【見本】株式会社サンプル商事', $project->client);
        $this->assertSame(['CT-001'], $project->content_ids);
        // 未対応のエアー遊具は、黙って落とさず案件名に残る（台帳には足さない）
        $this->assertSame(['チャンバラ合戦', 'エアー遊具（合戦・運動）'], $project->content_names);
        $this->assertSame(80, $project->guest_count);
        $this->assertSame(6, $project->required_count);
        $this->assertSame('Aヨミ', $project->yomi);
        $this->assertFalse($project->staff_published);
        $this->assertSame(1, Content::count());

        $item->refresh();
        $this->assertSame(SfInboxItem::REGISTERED, $item->status);
        $this->assertSame($project->id, $item->project_id);

        // もう一度押しても増えない・戻しても増えない
        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertSessionHas('error');
        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/reopen")->assertSessionHas('error');
        $this->assertSame(1, Project::count());
        $this->assertSame(SfInboxItem::REGISTERED, $item->refresh()->status);
    }

    public function test_拠点が要確認なら選ぶまで登録しない(): void
    {
        SfInboxSample::seed();
        $me = $this->manager();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000003')->first(); // 東北・北海道オフィス

        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => ''])->assertSessionHas('error');
        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '横浜'])->assertSessionHas('error');
        $this->assertSame(0, Project::count());

        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '札幌'])->assertSessionHas('status');
        $this->assertSame('札幌', Project::first()->office);
        $this->assertSame(45, Project::first()->guest_count);
        $this->assertTrue((bool) Project::first()->count_tentative);   // 運営人数が空＝仮
    }

    public function test_見送りは消さずに残し_取り込み待ちに戻せる(): void
    {
        SfInboxSample::seed();
        $me = $this->manager();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000002')->first();

        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/skip")->assertSessionHas('status');
        $this->assertSame(SfInboxItem::SKIPPED, $item->refresh()->status);
        // 見送りは登録できない
        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '大阪'])->assertSessionHas('error');
        $this->assertSame(0, Project::count());

        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/reopen")->assertSessionHas('status');
        $this->assertSame(SfInboxItem::WAITING, $item->refresh()->status);
        $this->assertSame(4, SfInboxItem::count());
    }

    public function test_見本だけ消せる(): void
    {
        SfInboxSample::seed();
        SfInboxItem::create(['sf_opportunity_id' => '006TL00002MxQIeYAN', 'payload' => ['Id' => '006TL00002MxQIeYAN'], 'status' => 'waiting']);

        $this->artisan('ecs:sf-sample --clear')->assertSuccessful();
        $this->assertSame(1, SfInboxItem::count());
        $this->assertSame('006TL00002MxQIeYAN', SfInboxItem::first()->sf_opportunity_id);
    }

    public function test_スタッフは入れない_社員は受信箱だけ入れて商品の対応表には入れない(): void
    {
        SfInboxSample::seed();
        $item = SfInboxItem::first();
        $employee = PersonFactory::new()->create(['must_onboard' => false]);
        $staff = PersonFactory::new()->staff()->create(['must_onboard' => false]);

        $this->actingAsPerson($employee)->get('/sf-inbox')->assertOk();   // 2026-12-22 小沼さん：社員にも開けた
        $this->actingAsPerson($employee)->post('/sf-inbox/check-fields')->assertForbidden();
        $this->actingAsPerson($employee)->get('/sf-products')->assertForbidden();
        $this->actingAsPerson($employee)->post('/sf-products/import', ['bundled' => 1])->assertForbidden();
        $this->actingAsPerson($staff)->get('/sf-inbox')->assertRedirect('/staff-portal');
        $this->actingAsPerson($staff)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertRedirect('/staff-portal');
        $this->assertSame(0, Project::count());
        $this->assertSame(0, SfProduct::count());

        // メニュー：受信箱は社員にも、商品の対応表は管理者以上だけ
        $this->actingAsPerson($employee)->get('/settings')->assertOk()->assertSee('Salesforce受信箱')->assertDontSee('Salesforce商品の対応表');
        $this->actingAsPerson($this->manager())->get('/settings')->assertOk()->assertSee('Salesforce受信箱')->assertSee('Salesforce商品の対応表');
    }

    public function test_会場は商談の会場からたどって_会場名と住所をつなげて入る(): void
    {
        $base = SfInboxSample::payloads()[0];

        $p = SfOpportunityMap::preview($base);
        $this->assertSame('【見本】丸の内ホール　東京都千代田区丸の内1-1-1', $p['location']);

        // 住所が空の会場＝会場名だけ
        $p = SfOpportunityMap::preview(array_merge($base, ['kaijoanken__r' => ['Name' => 'Aホール', 'kaijojusho__c' => null]]));
        $this->assertSame('Aホール', $p['location']);

        // 会場が未入力＝空（エラーにしない）
        $p = SfOpportunityMap::preview(array_merge($base, ['kaijoanken__r' => null]));
        $this->assertNull($p['location']);

        // SFに投げる検索文は、会場をたどる名前で読む（作らなかった Venue_Address__c は読まない）
        $soql = \App\Support\SfPull::soql(null);
        $this->assertStringContainsString('kaijoanken__r.kaijojusho__c', $soql);
        $this->assertStringContainsString('kaijoanken__r.Name', $soql);
        $this->assertStringNotContainsString('Venue_Address__c', $soql);
    }

    public function test_受信箱の上に_最後に読んだ時刻と結果が出る(): void
    {
        config(['services.salesforce.url' => 'https://example.my.salesforce.com', 'services.salesforce.client_id' => 'id', 'services.salesforce.client_secret' => 'secret']);
        \Illuminate\Support\Facades\Cache::flush();

        // まだ読んでいない
        $this->actingAsPerson($this->manager())->get('/sf-inbox')->assertOk()->assertSee('最後に読んだ時刻が、まだありません')->assertSee('5分ほどこの表示になることがあります');

        // 失敗したら、赤でその理由
        \Illuminate\Support\Facades\Http::fake([
            '*/services/oauth2/token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => \Illuminate\Support\Facades\Http::response([['errorCode' => 'INVALID_FIELD', 'message' => "No such column 'abc__c' on entity 'Opportunity'."]], 400),
        ]);
        \App\Support\SfPull::run(true);
        $this->actingAsPerson($this->manager())->get('/sf-inbox')->assertOk()
            ->assertSee('最後に読んだ時刻')->assertSee('INVALID_FIELD')->assertSee("No such column 'abc__c'");
    }
}
