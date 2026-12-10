<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Person;
use App\Models\ProjectShare;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * コンテンツのかぶり（/content-overlap・2026-12-10 小沼さん）。
 * 正本＝App\Support\ContentOverlap。標準は「日付の差が4日以内（5日の幅）」でかぶり。
 */
class ContentOverlapTest extends TestCase
{
    use RefreshDatabase;

    private const YM = '2027-03';

    protected function setUp(): void
    {
        parent::setUp();
        Content::create(['id' => 'CT-900', 'content_name' => 'テスト謎']);
        Content::create(['id' => 'CT-901', 'content_name' => 'べつの謎']);
        Content::create(['id' => 'CT-001', 'content_name' => '運動会']);
        Content::create(['id' => 'CT-102', 'content_name' => 'NEW運動会']);
    }

    private function emp(string $office = '東京', string $perm = 'employee'): Person
    {
        return PersonFactory::new()->create(['permission' => $perm, 'office' => $office, 'must_onboard' => false]);
    }

    private function mk(string $client, string $date, array $ids = ['CT-900'], array $extra = [])
    {
        return ProjectFactory::new()->create(array_merge([
            'office' => '東京', 'client' => $client, 'project_name' => $client.'の案件',
            'content_ids' => $ids, 'start_date' => $date,
        ], $extra));
    }

    /** @return array<int, array{office:string, groups:array}> */
    private function sections(Person $me, string $qs = '')
    {
        return $this->actingAsPerson($me)->get('/content-overlap?month='.self::YM.$qs)
            ->assertOk()->original->getData()['sections'];
    }

    public function test_同じ日に同じコンテンツ2件は拠点内のかぶり_ちがうコンテンツはかぶらない(): void
    {
        $this->mk('かぶりA社', '2027-03-14');
        $this->mk('かぶりB社', '2027-03-14');
        $this->mk('ちがうC社', '2027-03-14', ['CT-901']);

        $html = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->assertOk()->getContent();
        $this->assertStringContainsString('かぶりA社様', $html);
        $this->assertStringContainsString('かぶりB社様', $html);
        $this->assertStringNotContainsString('ちがうC社', $html);

        $s = $this->sections($this->emp());
        $this->assertCount(1, $s[0]['groups']);
        $g = $s[0]['groups'][0];
        $this->assertSame(2, $g['count']);
        $this->assertTrue($g['inner']);
        $this->assertFalse($g['cross']);
        $this->assertSame('テスト謎', $g['label']);
    }

    public function test_同じ会社の同じコンテンツだけなら出さない_別の会社が入れば出す(): void
    {
        $this->mk('おなじD社', '2027-03-10');
        $this->mk('おなじD社 様', '2027-03-11');
        $this->assertSame([], $this->sections($this->emp()));

        $this->mk('べつのE社', '2027-03-12');
        $s = $this->sections($this->emp());
        $this->assertCount(1, $s[0]['groups']);
        $this->assertSame(3, $s[0]['groups'][0]['count']);
    }

    public function test_Dと人数とチーム数を出す_Dが無ければ未定(): void
    {
        $d = PersonFactory::new()->create(['name' => 'かぶりディレクター']);
        $this->mk('人数F社', '2027-03-14', ['CT-900'], ['director_id' => $d->id, 'guest_count' => 120, 'team_count' => 20]);
        $this->mk('人数G社', '2027-03-14');

        $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)
            ->assertSee('D：かぶりディレクター')->assertSee('120名・20チーム')->assertSee('D：未定')
            ->assertDontSee('SD：');

        $sd = PersonFactory::new()->create(['name' => 'かぶりサブ']);
        $this->mk('人数K社', '2027-03-14', ['CT-900'], ['sd_id' => $sd->id]);
        $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->assertSee('SD：かぶりサブ');
    }

    public function test_カレンダーはその日の件数と期間の合計を分けて出す(): void
    {
        $this->mk('カレA社', '2027-03-14');
        $this->mk('カレB社', '2027-03-17');
        $html = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM.'&view=cal')->assertOk()->getContent();
        $this->assertStringContainsString("<b>この日1件</b>", $html);
        $this->assertStringContainsString('前後で計2件', $html);
        $this->assertStringContainsString('3/14〜3/17で計2件', $html);   // マスの title（マウスを乗せると出る）
    }

    public function test_あそ研のかぶりも出し_その案件のほかのコンテンツを並べる(): void
    {
        Content::create(['id' => 'CT-950', 'content_name' => 'あそ研']);
        $this->mk('あそH社', '2027-03-14', ['CT-950', 'CT-900']);
        $this->mk('あそI社', '2027-03-15', ['CT-950', 'CT-901']);

        $labels = array_column($this->sections($this->emp())[0]['groups'], 'label');
        $this->assertContains('あそ研', $labels);
        $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)
            ->assertSee('＋テスト謎')->assertSee('＋べつの謎');
    }

    public function test_かぶりが無い月は出ない(): void
    {
        $this->mk('ひとりA社', '2027-03-01');
        $this->mk('ひとりB社', '2027-03-20');

        $this->assertSame([], $this->sections($this->emp()));
        $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->assertSee('この月はコンテンツのかぶりはありません');
    }

    public function test_5日の幅は4日差までかぶり_5日差はかぶらない_同じ日だけにも切り替えられる(): void
    {
        $this->mk('よっか前社', '2027-03-10');
        $this->mk('よっか後社', '2027-03-14');   // 4日差 → かぶり
        $this->mk('いつか後社', '2027-03-19');   // 3/14 から5日差 → かぶらない

        $g = $this->sections($this->emp())[0]['groups'];
        $this->assertCount(1, $g);
        $this->assertSame(['2027-03-10', '2027-03-14'], array_column($g[0]['items'], 'ymd'));
        $this->assertSame('2027-03-10', $g[0]['from']);
        $this->assertSame('2027-03-14', $g[0]['to']);

        // 同じ日だけ（?span=1）なら4日差もかぶらない。
        $this->assertSame([], $this->sections($this->emp(), '&span=1'));
    }

    public function test_他拠点とも_自拠点が1件でも他拠点に同じコンテンツがあれば出る(): void
    {
        $this->mk('東京の会社', '2027-03-14');
        $this->mk('名古屋の会社', '2027-03-16', ['CT-900'], ['office' => '名古屋']);

        $s = $this->sections($this->emp('東京'));
        $this->assertCount(1, $s);
        $this->assertSame('東京', $s[0]['office']);
        $g = $s[0]['groups'][0];
        $this->assertFalse($g['inner']);
        $this->assertTrue($g['cross']);
        $this->assertSame([true, false], array_column($g['items'], 'own'));

        $this->actingAsPerson($this->emp('東京'))->get('/content-overlap?month='.self::YM)
            ->assertSee('他拠点とも')->assertSee('名古屋の会社');
    }

    public function test_全拠点では拠点ごとにまとめる_巻き取りは巻き取った拠点で数える(): void
    {
        $this->mk('東京1社', '2027-03-14');
        $this->mk('東京2社', '2027-03-15');
        $p = $this->mk('巻き取られ社', '2027-03-14');
        ProjectShare::create(['project_id' => $p->id, 'office' => '名古屋', 'kind' => '巻き取り']);

        $s = $this->sections($this->emp('東京', 'manager'), '&office=all');
        $this->assertSame(['東京', '名古屋'], array_column($s, 'office'));
        $tokyo = $s[0]['groups'][0];
        $this->assertTrue($tokyo['inner']);
        $this->assertTrue($tokyo['cross']);
        $nagoya = $s[1]['groups'][0];
        $this->assertFalse($nagoya['inner']);
        $this->assertTrue($nagoya['cross']);
    }

    public function test_キャンセル_下書き_完了は数えない(): void
    {
        $this->mk('のこる社', '2027-03-14');
        $this->mk('中止社', '2027-03-14', ['CT-900'], ['is_cancelled' => true]);
        $this->mk('下書き社', '2027-03-14', ['CT-900'], ['status' => '下書き']);
        $this->mk('完了社', '2027-03-15', ['CT-900'], ['status' => '完了']);

        $this->assertSame([], $this->sections($this->emp()));
    }

    public function test_連日イベントの日どうしはかぶりにしない(): void
    {
        $main = $this->mk('連日社', '2027-03-14');
        $this->mk('連日社', '2027-03-15', ['CT-900'], ['parent_project_id' => $main->id]);

        $this->assertSame([], $this->sections($this->emp()));

        // ちがうイベントが入ればかぶり（連日の2日とも並ぶ）。
        $this->mk('べつイベント社', '2027-03-17');
        $g = $this->sections($this->emp())[0]['groups'][0];
        $this->assertSame(3, $g['count']);
    }

    public function test_運動会とNEW運動会は同じなかま_4日差でかぶり(): void
    {
        $this->mk('ふつう運動会社', '2027-03-14', ['CT-001']);
        $this->mk('NEW運動会社', '2027-03-18', ['CT-102']);

        $g = $this->sections($this->emp())[0]['groups'][0];
        $this->assertSame('運動会（NEW・戦国・防災ふくむ）', $g['label']);
        $this->assertSame(['運動会', 'NEW運動会'], array_column($g['items'], 'name'));
    }

    public function test_コンテンツIDが無い案件は名前で台帳に合わせる(): void
    {
        $this->mk('ID付き社', '2027-03-14');
        $this->mk('名前だけ社', '2027-03-14', [], ['content_ids' => null, 'content_names' => ['テスト 謎']]);

        $g = $this->sections($this->emp())[0]['groups'][0];
        $this->assertSame(2, $g['count']);
    }

    public function test_カレンダーのかぶりの日に印が出る(): void
    {
        $this->mk('カレA社', '2027-03-14');
        $this->mk('カレB社', '2027-03-17');

        $html = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM.'&view=cal')->assertOk()->getContent();
        $this->assertStringContainsString('data-co-day="2027-03-14"', $html);
        $this->assertStringContainsString('data-co-day="2027-03-17"', $html);
        $this->assertStringNotContainsString('data-co-day="2027-03-15"', $html);
        $this->assertStringContainsString('data-co-detail="2027-03-17"', $html);
    }

    public function test_スタッフは入れない(): void
    {
        $this->actingAsPerson($this->emp('東京', 'staff'))->get('/content-overlap')->assertRedirect('/staff-portal');
    }
}
