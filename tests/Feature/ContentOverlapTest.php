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

    public function test_今日より前の案件は出さない(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-15 09:00'));
        $this->mk('きのうA社', '2027-03-13');
        $this->mk('きのうB社', '2027-03-14');
        $this->mk('きょうC社', '2027-03-15');
        $this->mk('あすD社', '2027-03-17');

        $html = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->getContent();
        $this->assertStringNotContainsString('きのうA社', $html);
        $this->assertStringNotContainsString('きのうB社', $html);
        $this->assertStringContainsString('きょうC社', $html);   // 今日の案件は出す
        $this->assertStringContainsString('あすD社', $html);
    }

    public function test_かぶりが無い月は出ない(): void
    {
        $this->mk('ひとりA社', '2027-03-01');
        $this->mk('ひとりB社', '2027-03-20');

        $this->assertSame([], $this->sections($this->emp()));
        $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->assertSee('この月は、同じコンテンツのかぶりはありません')->assertSee('この月は、同じ物品を使うかぶり（別のコンテンツ）はありません');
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

    public function test_他拠点とも_全拠点で見たときだけ出る_拠点をしぼると自拠点だけ(): void
    {
        $this->mk('東京の会社', '2027-03-14');
        $this->mk('名古屋の会社', '2027-03-16', ['CT-900'], ['office' => '名古屋']);

        // 全拠点：東京のカードに名古屋の案件が「他拠点とも」で並ぶ。
        $s = $this->sections($this->emp('東京', 'manager'), '&office=all');
        $this->assertSame('東京', $s[0]['office']);
        $g = $s[0]['groups'][0];
        $this->assertFalse($g['inner']);
        $this->assertTrue($g['cross']);
        $this->assertSame([true, false], array_column($g['items'], 'own'));
        $this->actingAsPerson($this->emp('東京', 'manager'))->get('/content-overlap?office=all&month='.self::YM)
            ->assertSee('他拠点とも')->assertSee('名古屋の会社');

        // 拠点をしぼる（一般社員＝自拠点・管理者が東京を選ぶ）：他拠点とのかぶりだけのまとまりは出ない（2026-12-18 小沼さん）。
        $this->assertSame([], $this->sections($this->emp('東京')));
        $this->assertSame([], $this->sections($this->emp('東京', 'manager'), '&office=東京'));
        $this->actingAsPerson($this->emp('東京'))->get('/content-overlap?month='.self::YM)
            ->assertDontSee('名古屋の会社');
    }

    public function test_拠点をしぼると_拠点内のかぶりに他拠点の案件は混ぜない(): void
    {
        $this->mk('東京1社', '2027-03-14');
        $this->mk('東京2社', '2027-03-15');
        $this->mk('名古屋の会社', '2027-03-16', ['CT-900'], ['office' => '名古屋']);

        $g = $this->sections($this->emp('東京'))[0]['groups'][0];
        $this->assertTrue($g['inner']);
        $this->assertFalse($g['cross']);
        $this->assertSame([true, true], array_column($g['items'], 'own'));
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

    // ---- 調整メモ（案件ごと・2026-12-10 小沼さん） ----

    private function saveNote(Person $me, string $pid, array $data)
    {
        return $this->actingAsPerson($me)->postJson('/content-overlap/note', array_merge(['project_id' => $pid], $data));
    }

    public function test_調整メモを保存できて_要調整のバッジとカレンダーの印が出る(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        $this->mk('かぶりB社', '2027-03-14');
        $me = $this->emp();

        $this->saveNote($me, $a->id, ['items_manual' => 'チャンバラ刀', 'note' => '東北から20本借りる', 'status' => '要調整'])
            ->assertOk()->assertJson(['ok' => true, 'cleared' => false, 'note' => ['status' => '要調整', 'items' => 'チャンバラ刀', 'by' => $me->name]]);
        $this->assertDatabaseHas('project_overlap_notes', [
            'project_id' => $a->id, 'items_manual' => 'チャンバラ刀', 'note' => '東北から20本借りる', 'status' => '要調整', 'updated_by' => $me->id, 'items_auto' => null,
        ]);

        $html = $this->actingAsPerson($me)->get('/content-overlap?month='.self::YM)->assertOk()->getContent();
        $this->assertStringContainsString('東北から20本借りる', $html);
        $this->assertStringContainsString('<span class="co-badge adj">要調整</span>', $html);
        $this->assertMatchesRegularExpression('/class="co-card[^"]*has-adj/', $html);
        $this->assertStringContainsString('data-co-adj-day', $html);   // カレンダーのマスの印
        $this->assertStringContainsString('✎ 調整メモ', $html);
    }

    public function test_調整済みは薄く_印はカレンダーに出ない(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        $this->mk('かぶりB社', '2027-03-14');
        $me = $this->emp();
        $this->saveNote($me, $a->id, ['note' => '済んだ', 'status' => '調整済み'])->assertOk();

        $html = $this->actingAsPerson($me)->get('/content-overlap?month='.self::YM)->assertOk()->getContent();
        $this->assertStringContainsString('✓調整済み', $html);
        $this->assertMatchesRegularExpression('/<li class="[^"]*co-done/', $html);
        $this->assertStringNotContainsString('data-co-adj-day', $html);
        $this->assertDoesNotMatchRegularExpression('/class="co-card[^"]*has-adj/', $html);
    }

    public function test_全部空にすると消える(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        $me = $this->emp();
        $this->saveNote($me, $a->id, ['note' => 'あとで', 'status' => '要調整'])->assertOk();
        $this->assertDatabaseCount('project_overlap_notes', 1);

        $this->saveNote($me, $a->id, ['items_manual' => '', 'note' => ' ', 'status' => ''])->assertOk()->assertJson(['ok' => true, 'cleared' => true]);
        $this->assertDatabaseCount('project_overlap_notes', 0);
    }

    public function test_知らない状態は422(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        $this->saveNote($this->emp(), $a->id, ['status' => 'あとで'])->assertStatus(422);
        $this->assertDatabaseCount('project_overlap_notes', 0);
    }

    public function test_ほかの拠点の案件は一般社員は書けない_管理者は書ける_画面は読むだけ(): void
    {
        $this->mk('かぶりA社', '2027-03-14');
        $nagoya = $this->mk('名古屋の会社', '2027-03-15', ['CT-900'], ['office' => '名古屋']);

        $this->saveNote($this->emp('東京'), $nagoya->id, ['note' => 'だめ'])->assertStatus(403);
        $this->assertDatabaseCount('project_overlap_notes', 0);

        // 運営する拠点の社員は書ける。
        $this->saveNote($this->emp('名古屋'), $nagoya->id, ['note' => '名古屋のメモ', 'status' => '要調整'])->assertOk();
        // 管理者はどれでも。
        $this->saveNote($this->emp('大阪', 'manager'), $nagoya->id, ['note' => '管理者のメモ', 'status' => '要調整'])->assertOk();

        // 東京の一般社員の画面：拠点をしぼっているので名古屋の案件（とそのメモ）は出ない（2026-12-18）。
        $html = $this->actingAsPerson($this->emp('東京'))->get('/content-overlap?month='.self::YM)->assertOk()->getContent();
        $this->assertStringNotContainsString('管理者のメモ', $html);

        // 管理者が全拠点で見る：名古屋の案件のメモが見え、管理者は書けるので入力欄も出る。
        $html = $this->actingAsPerson($this->emp('東京', 'manager'))->get('/content-overlap?office=all&month='.self::YM)->assertOk()->getContent();
        $this->assertStringContainsString('管理者のメモ', $html);
        preg_match_all('/<li[^>]*data-co-pid="([^"]+)"[^>]*>(.*?)<\/li>/s', $html, $m, PREG_SET_ORDER);
        $this->assertNotEmpty($m);
        foreach ($m as $li) {
            $this->assertStringContainsString('data-co-f="note"', $li[2]);
        }
    }

    public function test_巻き取った拠点の社員が書ける(): void
    {
        $p = $this->mk('かぶりA社', '2027-03-14');
        ProjectShare::create(['project_id' => $p->id, 'office' => '名古屋', 'kind' => '巻き取り']);
        $this->saveNote($this->emp('東京'), $p->id, ['note' => 'x'])->assertStatus(403);
        $this->saveNote($this->emp('名古屋'), $p->id, ['note' => 'x'])->assertOk();
    }

    public function test_見るだけアカウントは書けない(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        $ro = PersonFactory::new()->create(['permission' => 'admin', 'office' => '東京', 'must_onboard' => false, 'email' => \App\Support\ReadOnlyAccounts::EMAILS[0]]);
        $this->saveNote($ro, $a->id, ['note' => 'x'])->assertStatus(403);
        $this->assertDatabaseCount('project_overlap_notes', 0);
    }

    public function test_自動入力の物品が入っていれば空で保存しても行は残り_自動の値は消さない(): void
    {
        $a = $this->mk('かぶりA社', '2027-03-14');
        \App\Models\ProjectOverlapNote::create(['project_id' => $a->id, 'items_auto' => '玉入れ']);
        $this->saveNote($this->emp(), $a->id, ['items_manual' => '', 'note' => '', 'status' => ''])->assertOk();
        $this->assertDatabaseHas('project_overlap_notes', ['project_id' => $a->id, 'items_auto' => '玉入れ']);
    }
}
