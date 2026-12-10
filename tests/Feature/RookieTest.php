<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Content;
use App\Models\ContentDifficulty;
use App\Models\Person;
use App\Models\ShiftPreference;
use App\Support\RookieDifficulty;
use App\Support\RookieFcPlan;
use App\Support\Rookies;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 新人ページ（2026-10-09 baba要望・正本=Rookies／RookieDifficulty／RookieFcPlan）。
 * 決めたこと：案を出すのはFCだけ（Dは人が決める）／新人は卒業ボタンで外す／
 * FCに入れるのは運営人数に空きがある案件・1案件に新人1人・その月のFC目標（イベント数−D数）まで。
 */
class RookieTest extends TestCase
{
    use RefreshDatabase;

    /** シートの書き方（見出しに改行・●／◻︎の印・右に別の表）をそのまま再現した抜粋。 */
    private const REAL_CSV = ",,,,,,,\n"
        .",コンテンツ名,難易度,\"新人\nD必修\",\"新人\nD推奨\",\"セールス\nD推奨\",,\n"
        ."達成目安,ー,ー,6ヶ月,12ヶ月,,,暦\n"
        ."謎解き脱出,ある会議室からの脱出,1,●,●,,,1ヶ月目\n"
        .",秘密の会議室からの脱出,3,,,,,2ヶ月目\n"
        ."運動会,戦国運動会,3,◻︎,◻︎,,,\n"
        .",NEW運動会,3,◻︎,◻︎,,,\n"
        .",混乱する捜査会議からの脱出\t\t\t,3,,●,,,\n"
        .",D数,,10,17,,,\n";

    public function test_シートのCSVを読む(): void
    {
        $rows = RookieDifficulty::parse(self::REAL_CSV);

        $this->assertCount(5, $rows);
        $this->assertSame(['sheet_name' => 'ある会議室からの脱出', 'category' => '謎解き脱出', 'difficulty' => 1,
            'must' => true, 'recommend' => true, 'one_of' => false], $rows[0]);
        $this->assertSame('運動会', $rows[3]['category'], '分類は下の行に引き継ぐ');
        $this->assertTrue($rows[3]['one_of'], '◻︎＝同じ分類から1つ');
        $this->assertSame('混乱する捜査会議からの脱出', $rows[4]['sheet_name'], '後ろのタブは外す');
    }

    public function test_取込で名前が合えば台帳につなぐ(): void
    {
        Content::create(['id' => 'CT-1', 'content_name' => 'ある会議室からの脱出', 'active' => true]);
        $r = RookieDifficulty::import(self::REAL_CSV, RookieDifficulty::REAL);

        $this->assertSame(5, $r['saved']);
        $this->assertSame('CT-1', ContentDifficulty::where('sheet_name', 'ある会議室からの脱出')->value('content_id'));
        $this->assertNull(ContentDifficulty::where('sheet_name', '秘密の会議室からの脱出')->value('content_id'), '合わない名前は勘でつながない');
    }

    /** 難易度表のつなぎはその場で保存（画面を読み込み直さない・2026-10-09 baba）。 */
    public function test_つなぎはJSONで返す(): void
    {
        Content::create(['id' => 'CT-9', 'content_name' => 'ジャングルサバイバル', 'active' => true]);
        $d = ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'ジャンサバ', 'difficulty' => 1]);
        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($me)->postJson('/rookies/link', ['id' => $d->id, 'content_id' => 'CT-9'])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('CT-9', $d->fresh()->content_id);
        $this->assertStringContainsString('function rkLink(sel)', $this->actingAsPerson($me)->get('/rookies')->getContent());
    }

    /** 難易度表の行を画面で足す・消す（CSVなし・2026-11-11 小沼さん）。 */
    public function test_難易度表を画面で足して消す(): void
    {
        Content::create(['id' => 'CT-5', 'content_name' => '謎解き新作', 'active' => true]);
        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($me)->get('/rookies')->assertOk()->assertSee('＋ 行を足す');
        $this->actingAsPerson($me)->post('/rookies/difficulty/add', [
            'kind' => 'リアル', 'content_id' => 'CT-5', 'category' => '謎解き脱出', 'difficulty' => 2, 'need' => 'must',
        ])->assertRedirect();
        $d = ContentDifficulty::where('kind', 'リアル')->sole();
        $this->assertSame(['謎解き新作', 'CT-5', 2, true, false], [$d->sheet_name, $d->content_id, $d->difficulty, $d->must, $d->recommend]);

        // 同じものは二重に足さない
        $this->actingAsPerson($me)->post('/rookies/difficulty/add', ['kind' => 'リアル', 'content_id' => 'CT-5']);
        $this->assertSame(1, ContentDifficulty::count());

        $this->actingAsPerson($me)->post('/rookies/difficulty/delete', ['id' => $d->id])->assertRedirect();
        $this->assertSame(0, ContentDifficulty::count());

        // 足した行は、同じ分類のいちばん下に入る（ほかの分類の後ろではない・2026-11-11 小沼さん）
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'A', 'category' => '謎解き脱出']);
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'B', 'category' => '合戦系']);
        $this->actingAsPerson($me)->post('/rookies/difficulty/add', ['kind' => 'リアル', 'content_id' => 'CT-5', 'category' => '謎解き脱出']);
        $this->assertSame(['A', '謎解き新作', 'B'],
            \App\Http\Controllers\RookieController::orderedDifficulties()->pluck('sheet_name')->all());
    }

    /** 研修先（期間）：福岡の新人を「12/1〜12/15は東京」。名簿の拠点は変えない（2026-11-11 小沼さん）。 */
    public function test_研修先の期間() : void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $r = PersonFactory::new()->create(['name' => '福岡の新人', 'role' => 'employee', 'office' => '福岡',
            'department' => 'イベプラ', 'hire_date' => '2026-12-01', 'active' => true]);
        \App\Models\Office::firstOrCreate(['name' => '東京']);
        \App\Models\Office::firstOrCreate(['name' => '福岡']);

        $this->actingAsPerson($me)->post('/rookies/training', ['id' => $r->id, 'from' => '2026-12-01', 'to' => '2026-12-15', 'office' => '東京'])->assertRedirect();
        $r->refresh();
        $this->assertSame('福岡', $r->office, '名簿の拠点は変えない');
        $this->assertSame('東京', \App\Support\Rookies::officeOn($r, '2026-12-15'));
        $this->assertSame('福岡', \App\Support\Rookies::officeOn($r, '2026-12-16'), '16日からは福岡');

        $names = fn ($office, $ym) => \App\Support\Rookies::list($office, \Illuminate\Support\Carbon::parse($ym.'-01'))->pluck('name')->all();
        $this->assertContains('福岡の新人', $names('東京', '2026-12'));
        $this->assertNotContains('福岡の新人', $names('東京', '2027-01'), '翌月は東京に出ない');
        $this->assertContains('福岡の新人', $names('福岡', '2026-12'), '所属の拠点からも消さない');
        $this->actingAsPerson($me)->get('/rookies?office=東京&month=2026-12')->assertOk()->assertSee('12/1〜12/15は東京で研修');

        // 最初の形（月ごと {"2026-12":"東京"}）も月まるごととして読む
        $r->rookie_training = ['2026-12' => '東京'];
        $r->save();
        $this->assertSame('東京', \App\Support\Rookies::officeOn($r->fresh(), '2026-12-31'));

        // 外す
        $this->actingAsPerson($me)->post('/rookies/training', ['id' => $r->id, 'remove_from' => '2026-12-01'])->assertRedirect();
        $this->assertNull($r->fresh()->rookie_training);
    }

    public function test_新人は自動で出て卒業で消える(): void
    {
        $new = PersonFactory::new()->create(['role' => 'employee', 'department' => 'イベプラ', 'hire_date' => Carbon::today()->subMonths(3), 'office' => '東京']);
        PersonFactory::new()->create(['role' => 'employee', 'department' => 'イベプラ', 'hire_date' => Carbon::today()->subYears(5), 'office' => '東京']);
        PersonFactory::new()->create(['role' => 'employee', 'department' => 'クリエイティブ', 'hire_date' => Carbon::today()->subMonths(3), 'office' => '東京']);

        $this->assertSame([$new->id], Rookies::list()->pluck('id')->all());
        $this->assertSame(4, Rookies::monthNo($new, Carbon::today()->startOfMonth()));

        $new->rookie_state = Rookies::OUT;
        $new->save();
        $this->assertSame([], Rookies::list()->pluck('id')->all());
    }

    public function test_FCの案は空きのある案件に目標まで(): void
    {
        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $rookie = PersonFactory::new()->create(['name' => '新人A', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);   // 1ヶ月目＝FC目標10
        $open = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 3, 'status' => '調整中']);
        $full = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 1, 'status' => '調整中']);
        $staff = PersonFactory::new()->create(['office' => '東京']);
        Assignment::create(['project_id' => $full->id, 'staff_id' => $staff->id, 'role' => 'OP', 'status' => '確定', 'date' => $day->format('Y-m-d')]);

        $plan = RookieFcPlan::build(Carbon::today(), '東京');
        $this->assertSame([$open->id], array_column($plan['picks'], 'projectId'), '満員の案件には入れない・同じ日は1件');
        $this->assertSame('新人A', $plan['picks'][0]['rookie']);
        $this->assertSame(10, $plan['rookies'][0]['target']['fc']);

        // 出勤可能日が×なら入れない。
        ShiftPreference::create(['staff_id' => $rookie->id, 'period' => $day->format('Y-m'), 'date' => $day->format('Y-m-d'), 'availability' => 'NG']);
        $this->assertSame([], RookieFcPlan::build(Carbon::today(), '東京')['picks']);
    }

    /** 研修先の期間中は、所属の拠点（福岡）のイベントにFCの案を出さない（pickOne も研修先を見る・2026-11-11）。 */
    public function test_研修中は所属の拠点の案に出ない(): void
    {
        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $rookie = PersonFactory::new()->create(['name' => '福岡の新人', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '福岡',
            'rookie_training' => [['from' => $day->toDateString(), 'to' => $day->toDateString(), 'office' => '東京']]]);
        $fk = ProjectFactory::new()->create(['office' => '福岡', 'start_date' => $day->format('Y-m-d'), 'required_count' => 3, 'status' => '調整中']);
        $tk = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 3, 'status' => '調整中']);

        $this->assertSame([], array_column(RookieFcPlan::build(Carbon::today(), '福岡')['picks'], 'projectId'), 'この日は東京にいる');
        $this->assertSame([$tk->id], array_column(RookieFcPlan::build(Carbon::today(), '東京')['picks'], 'projectId'));
    }

    /** FCの案の「外して別の案」：外した案件は出さず、同じ日のほかの案件を探す。戻せば また出る（2026-11-11 小沼さん）。 */
    public function test_FCの案を外すと別の案件(): void
    {
        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $rookie = PersonFactory::new()->create(['name' => '新人A', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);
        $a = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 3, 'status' => '調整中']);
        $b = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 3, 'status' => '調整中']);
        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);

        $first = RookieFcPlan::build(Carbon::today(), '東京')['picks'][0]['projectId'];
        $other = $first === $a->id ? $b->id : $a->id;

        $this->actingAsPerson($me)->postJson('/rookies/skip', ['id' => $rookie->id, 'project' => $first])->assertOk();
        $this->assertSame([$other], array_column(RookieFcPlan::build(Carbon::today(), '東京')['picks'], 'projectId'), '外した案件は出さず別の案件');
        $this->actingAsPerson($me)->get('/rookies')->assertOk()->assertSee('外した案：');

        $this->actingAsPerson($me)->postJson('/rookies/skip', ['id' => $rookie->id, 'project' => $first, 'undo' => true])->assertOk();
        $this->assertNull($rookie->fresh()->rookie_skips);
    }

    /** 1案件に入れる新人＝ふつう1人／8名を超えると2人／大型で12名以上は何人でも（2026-10-09 baba）。 */
    public function test_1案件に入れる新人の数(): void
    {
        $p = fn (int $n, string $scale = '') => ProjectFactory::new()->make(['required_count' => $n, 'scale' => $scale]);

        $this->assertSame(1, RookieFcPlan::capFor($p(8), 8));
        $this->assertSame(2, RookieFcPlan::capFor($p(9), 9));
        $this->assertSame(2, RookieFcPlan::capFor($p(12, '中型'), 12));
        $this->assertSame(2, RookieFcPlan::capFor($p(11, '大型'), 11));
        $this->assertGreaterThan(100, RookieFcPlan::capFor($p(12, '大型'), 12));

        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        foreach (['A', 'B', 'C'] as $n) {
            PersonFactory::new()->create(['name' => '新人'.$n, 'role' => 'employee', 'department' => 'イベプラ',
                'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);
        }
        $big = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'), 'required_count' => 10, 'status' => '調整中']);

        $picks = RookieFcPlan::build(Carbon::today(), '東京')['picks'];
        $this->assertCount(2, array_filter($picks, fn ($x) => $x['projectId'] === $big->id), '8名を超える案件は2人まで');
    }

    /** 大型はいろいろ学べるので、FCで経験していても後回しにしない（2026-10-14 baba）。 */
    public function test_大型は経験があっても後回しにしない(): void
    {
        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        Content::create(['id' => 'CT-B', 'content_name' => '戦国運動会', 'active' => true]);
        $rookie = PersonFactory::new()->create(['name' => '経験ずみ新人', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'rookie_overrides' => ['CT-B' => ['fc' => 'done']]]);
        $mk = fn (string $scale) => ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'),
            'required_count' => 12, 'scale' => $scale, 'content_ids' => ['CT-B'], 'status' => '調整中']);

        $big = $mk('大型');
        $pick = collect(RookieFcPlan::build(Carbon::today(), '東京')['picks'])->firstWhere('projectId', $big->id);
        $this->assertSame('経験ずみ新人', $pick['rookie']);
        $this->assertStringContainsString('大型（経験があっても学べる）', $pick['why']);

        $big->delete();
        $mid = $mk('中型');
        $pick = collect(RookieFcPlan::build(Carbon::today(), '東京')['picks'])->firstWhere('projectId', $mid->id);
        $this->assertStringNotContainsString('大型', $pick['why'] ?? '', '大型でなければ今までどおり');
    }

    /** 難易度表と経験（2026-10-17 baba「難易度表プラス誰がどれを経験したかがわかるところ」）。 */
    public function test_難易度表と経験の表(): void
    {
        Content::create(['id' => 'CT-1', 'content_name' => 'ある会議室からの脱出', 'active' => true]);
        RookieDifficulty::import(self::REAL_CSV, RookieDifficulty::REAL);   // 「ある会議室」だけ台帳につながる
        $mk = fn (string $name, array $ov = []) => PersonFactory::new()->create(['name' => $name, 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'must_onboard' => false, 'rookie_overrides' => $ov]);
        $fcMan = $mk('FCやった人');
        $mk('Dやった人', ['CT-1' => ['d' => 'done']]);
        $mk('まだの人');
        $past = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->subMonths(2)->format('Y-m-d'),
            'content_ids' => ['CT-1'], 'status' => '調整中']);
        Assignment::create(['project_id' => $past->id, 'staff_id' => $fcMan->id, 'role' => 'FC', 'status' => '確定', 'date' => $past->start_date->format('Y-m-d')]);

        $html = $this->actingAsPerson($fcMan)->get('/rookies')->assertOk()->getContent();
        $this->assertStringContainsString('data-tab="matrix">📚 難易度表と経験', $html);
        // 名前（見出し）はスクロールしても見える＝枠の中で縦にスクロール（2026-10-17 baba）。
        $this->assertStringContainsString('<div class="rk-mx-wrap">', $html);
        $this->assertStringContainsString('table.rk-mx th { position: sticky; top: 0;', $html);
        $this->assertSame(1, substr_count($html, '<span class="fc">FC</span>'), 'アサインからFC1回');
        $this->assertSame(1, substr_count($html, '<span class="d">D</span>'), '手で直したD');
        $this->assertGreaterThan(0, substr_count($html, '<td class="c todo">'), '必修なのにまだ＝薄い赤');
        $this->assertGreaterThan(0, substr_count($html, '<td class="c rk-small">—</td>'), '台帳につながっていない行');
    }

    /** 難易度表と経験を全社員ぶん（2026-12-04 小沼さん）。新人でない社員の列も出る（はじめは隠す）・まだの赤は付けない。 */
    public function test_難易度表と経験_全社員(): void
    {
        Content::create(['id' => 'CT-1', 'content_name' => 'ある会議室からの脱出', 'active' => true]);
        RookieDifficulty::import(self::REAL_CSV, RookieDifficulty::REAL);
        $vet = PersonFactory::new()->create(['name' => 'ベテラン', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->subYears(5), 'office' => '東京', 'must_onboard' => false]);
        $past = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->subMonths(2)->format('Y-m-d'),
            'content_ids' => ['CT-1'], 'status' => '調整中']);
        Assignment::create(['project_id' => $past->id, 'staff_id' => $vet->id, 'role' => 'D', 'status' => '確定', 'date' => $past->start_date->format('Y-m-d')]);
        $future = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->addMonths(2)->format('Y-m-d'),
            'content_ids' => ['CT-1'], 'status' => '調整中']);
        Assignment::create(['project_id' => $future->id, 'staff_id' => $vet->id, 'role' => 'FC', 'status' => '確定', 'date' => $future->start_date->format('Y-m-d')]);

        $html = $this->actingAsPerson($vet)->get('/rookies?office=東京')->assertOk()->getContent();
        $this->assertStringContainsString('<th class="who mx-other">ベテラン</th>', $html);
        $this->assertStringContainsString('<table class="rk rk-mx only-rookie" id="rkMx">', $html);
        $this->assertSame(1, substr_count($html, '<span class="d">D</span>'), '済んだD1回');
        $this->assertSame(0, substr_count($html, '<span class="fc">FC</span>'), '先の予定は数えない');
        $this->assertStringNotContainsString('<td class="c mx-other todo">', $html);
        $this->assertStringContainsString('function rkMxFilter()', $html);
        $this->assertStringContainsString('id="rkMxQ"', $html);
    }

    /** 本人が参加したいイベントを優先（2026-10-17 baba「希望を優先に」・強さは「まだやっていない」と同じ）。 */
    public function test_参加したいイベントを優先して画面から入れられる(): void
    {
        $day = Carbon::today()->addDays(1);
        if (! $day->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        Content::create(['id' => 'CT-W', 'content_name' => 'チャンバラ合戦', 'active' => true]);
        $mk = fn (string $name) => PersonFactory::new()->create(['name' => $name, 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'must_onboard' => false,
            'rookie_overrides' => ['CT-W' => ['fc' => 'done']]]);
        $mk('希望なし新人');
        $wisher = $mk('希望あり新人');   // あとに作る＝点が同じなら負ける側
        $project = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $day->format('Y-m-d'),
            'required_count' => 12, 'content_ids' => ['CT-W'], 'status' => '調整中']);

        // 画面から保存（台帳に無いIDは捨てる・同じものは1つ）。
        $this->actingAsPerson($wisher)->post('/rookies/wishes', ['id' => $wisher->id, 'wishes' => ['', 'CT-W', 'CT-NONE', 'CT-W']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['CT-W'], $wisher->fresh()->rookie_wishes);

        $pick = collect(RookieFcPlan::build(Carbon::today(), '東京')['picks'])->firstWhere('projectId', $project->id);
        $this->assertSame('希望あり新人', $pick['rookie']);
        $this->assertStringContainsString('本人の希望', $pick['why']);

        $this->actingAsPerson($wisher)->get('/rookies')->assertOk()
            ->assertSee('🙋 参加したいイベント')->assertSee('id="rkContentList"', false)
            ->assertSee('<option value="チャンバラ合戦">', false)->assertSee('onclick="rkDropWish(this)"', false);

        // 全部外す＝希望なし。
        $this->actingAsPerson($wisher)->post('/rookies/wishes', ['id' => $wisher->id, 'wishes' => ['']])->assertRedirect();
        $this->assertNull($wisher->fresh()->rookie_wishes);
    }

    /** 本番とリハ日・前日設営があるイベントは、出られる日は全部同じ新人（2026-10-09 baba）。 */
    public function test_同じイベントの日は全部同じ新人(): void
    {
        $d1 = Carbon::today()->addDays(1);
        $d2 = Carbon::today()->addDays(2);
        if (! $d2->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $rookie = PersonFactory::new()->create(['name' => '新人D', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);
        $main = ProjectFactory::new()->create(['id' => 'P-MAIN', 'office' => '東京', 'start_date' => $d2->format('Y-m-d'),
            'required_count' => 5, 'status' => '調整中', 'date_type' => '本番']);
        $prep = ProjectFactory::new()->create(['id' => 'P-PREP', 'office' => '東京', 'start_date' => $d1->format('Y-m-d'),
            'required_count' => 3, 'status' => '調整中', 'date_type' => '前日設営', 'parent_project_id' => 'P-MAIN']);
        // 翌月の予備日（月の外でも同じイベントなら入れる）。
        $spare = ProjectFactory::new()->create(['id' => 'P-SPARE', 'office' => '東京', 'start_date' => Carbon::today()->addMonth()->format('Y-m-d'),
            'required_count' => 3, 'status' => '調整中', 'date_type' => '予備日', 'parent_project_id' => 'P-MAIN']);

        $picks = RookieFcPlan::build(Carbon::today(), '東京')['picks'];
        $this->assertEqualsCanonicalizing(['P-MAIN', 'P-PREP', 'P-SPARE'], array_column($picks, 'projectId'));
        $this->assertSame(['新人D'], array_values(array_unique(array_column($picks, 'rookie'))));

        // 前日設営の日が×なら、その日だけ外す。
        ShiftPreference::create(['staff_id' => $rookie->id, 'period' => $d1->format('Y-m'), 'date' => $d1->format('Y-m-d'), 'availability' => 'NG']);
        $picks = RookieFcPlan::build(Carbon::today(), '東京')['picks'];
        $this->assertEqualsCanonicalizing(['P-MAIN', 'P-SPARE'], array_column($picks, 'projectId'));
    }

    /** 前泊の案件は前日も空いていないと入れない／必修の札（2026-10-09 baba）。 */
    public function test_前泊は前日も見る_必修の札(): void
    {
        $d1 = Carbon::today()->addDays(1);
        $d2 = Carbon::today()->addDays(2);
        if (! $d2->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        Content::create(['id' => 'CT-1', 'content_name' => '会議室', 'active' => true]);
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'ある会議室からの脱出', 'difficulty' => 1, 'must' => true, 'content_id' => 'CT-1']);
        $rookie = PersonFactory::new()->create(['name' => '新人E', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);
        ProjectFactory::new()->create(['id' => 'P-STAY', 'office' => '東京', 'start_date' => $d2->format('Y-m-d'),
            'required_count' => 5, 'status' => '調整中', 'lodging' => '前泊', 'content_ids' => ['CT-1']]);

        $picks = RookieFcPlan::build(Carbon::today(), '東京')['picks'];
        $this->assertSame(['P-STAY'], array_column($picks, 'projectId'));
        $this->assertSame('必修', $picks[0]['mark']);
        $this->assertTrue($picks[0]['first']);
        $this->assertTrue($picks[0]['preStay']);

        // 前日（土曜など）が×なら入れない。
        ShiftPreference::create(['staff_id' => $rookie->id, 'period' => $d1->format('Y-m'), 'date' => $d1->format('Y-m-d'), 'availability' => 'NG']);
        $this->assertSame([], RookieFcPlan::build(Carbon::today(), '東京')['picks']);

        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $this->assertStringContainsString('function rkAssign(rows)', $this->actingAsPerson($me)->get('/rookies')->getContent());
    }

    /** 新人ごとの月の案件一覧・コピー用の文・案のとおり入れたら何件か（2026-10-09 baba）。 */
    public function test_案件一覧とコピーと入れたら何件(): void
    {
        $d1 = Carbon::today()->addDays(1);
        $d2 = Carbon::today()->addDays(2);
        if (! $d2->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $ojt = PersonFactory::new()->create(['name' => '先輩OJT', 'role' => 'employee', 'office' => '東京']);
        $rookie = PersonFactory::new()->create(['name' => '新人F', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'rookie_ojt_id' => $ojt->id]);
        $done = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d1->format('Y-m-d'), 'required_count' => 1,
            'status' => '調整中', 'project_name' => '水合戦', 'content_names' => ['水合戦'], 'client' => 'A社']);
        Assignment::create(['project_id' => $done->id, 'staff_id' => $rookie->id, 'role' => 'FC', 'status' => '仮', 'date' => $d1->format('Y-m-d')]);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d2->format('Y-m-d'), 'required_count' => 5, 'status' => '調整中']);

        $r = collect(RookieFcPlan::build(Carbon::today(), '東京')['rookies'])->firstWhere('id', $rookie->id);
        $this->assertCount(1, $r['cases']);
        $this->assertSame('水合戦', $r['cases'][0]['name']);
        // 2026-12-10 小沼さん「ごちゃごちゃして読みづらい」で並べ直した形（1行目＝名前と月・2行目＝OJT・件数つき見出し・番号）。
        $this->assertStringContainsString('【新人】新人Fさん　'.Carbon::today()->startOfMonth()->format('n月').'のアサイン確認', $r['copyText']);
        // 見出しのあとで改行（2026-10-19 baba）。
        $this->assertStringContainsString("のアサイン確認[/title]OJT：先輩OJT\n", $r['copyText']);
        $this->assertStringContainsString('■ FC・そのほか 1件', $r['copyText']);
        $this->assertMatchesRegularExpression('/\n1\. \d+\/\d+\(.\) 水合戦（A社様） FC［仮］/u', $r['copyText']);
        // D／FC／これから入れる案に分かれ、最後に確認のお願い（2026-10-13 baba）。
        $this->assertStringContainsString("■ D（ディレクター） 0件\n\n", $r['copyText']);
        $this->assertStringContainsString('■ これからFCで入れる案（まだ入っていません）', $r['copyText']);
        $this->assertStringEndsWith("[/info]\nこの内容で問題ないか確認をお願いします。", $r['copyText']);
        $this->assertStringStartsWith('[info][title]【新人】新人Fさん', $r['copyText']);
        $this->assertSame(1, $r['monthFc']);
        $this->assertSame(1, $r['pickInMonth']);
        $this->assertSame(2, $r['afterFc'], 'いま1件＋案1件');

        // 画面に「ぜんぶ入れたら合計＋何件」が出る（2026-10-13 baba）。
        $this->actingAsPerson($ojt)->get('/rookies')->assertOk()
            ->assertSee('この案をぜんぶ入れたら')
            ->assertSee('合計')
            // 案の新人を替える・外す・案に無い案件に入れる・日付で見る（2026-10-14 baba「案の人や案件を変えられない」）。
            ->assertSee('onchange="rkSwap(this)"', false)->assertSee('>外して別の案</button>', false)
            ->assertSee('id="rkAddCase"', false)->assertSee('id="rkDist"', false)->assertSee('window.rkDist = function', false)
            // タブ・新人ごとに見る（2026-10-14 baba「ページが長くて探しにくい」「新人ごとに見られない」）。
            ->assertSee('id="rkTabs"', false)->assertSee('data-tab="settings"', false)
            ->assertSee('id="rkWhoBar"', false)->assertSee('data-who="'.$rookie->id.'"', false)->assertSee('👟 この人のFCの案');
        // 手で入れられる案件＝空きのある案件（満員の水合戦は出ない）。もう入っている日も渡る。
        $plan = RookieFcPlan::build(Carbon::today(), '東京');
        $this->assertNotContains($done->id, array_column($plan['openCases'], 'projectId'), '満員は出ない');
        $this->assertCount(1, $plan['openCases']);
        $this->assertSame([$d1->format('Y-m-d')], $plan['busy'][$rookie->id]);

        // Dで入ると「Dの一覧」とコピー文のDの欄に出る。
        Assignment::where('project_id', $done->id)->where('role', 'FC')->delete();
        Assignment::create(['project_id' => $done->id, 'staff_id' => $rookie->id, 'role' => 'D', 'status' => '確定', 'date' => $d1->format('Y-m-d')]);
        $r = collect(RookieFcPlan::build(Carbon::today(), '東京')['rookies'])->firstWhere('id', $rookie->id);
        $this->assertCount(1, $r['dCases']);
        $this->assertStringContainsString("■ D（ディレクター） 1件\n1. ".$d1->format('n/j'), $r['copyText']);
        $this->actingAsPerson($ojt)->get('/rookies')->assertOk()
            ->assertSee('🎬 Dの一覧')->assertSee('全員分をまとめてコピー');
    }

    /** ARENA場所貸しには新人を入れない（2026-10-09 baba）。 */
    /** イベプラ・セールスのどちらでもない人は、新人の一覧に出ない（手の印が残っていても）（2026-10-28 baba）。 */
    public function test_イベプラ_セールス以外は新人に出ない(): void
    {
        $other = PersonFactory::new()->create(['name' => '社長', 'role' => 'employee', 'department' => '経営',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'rookie_state' => 'in']);
        $sales = PersonFactory::new()->create(['name' => '新人S', 'role' => 'employee', 'department' => 'セールス',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);

        $ids = Rookies::list('東京')->pluck('id')->all();
        $this->assertNotContains($other->id, $ids);
        $this->assertContains($sales->id, $ids);
        $this->assertNotNull($other->fresh()->rookie_state, '印は消さずに隠すだけ');
    }

    /** 新人ページから、新人のチャットワークIDを入れられる（2026-10-28 baba）。数字だけ・空なら消す。 */
    public function test_新人ページからチャットワークIDを入れる(): void
    {
        $me = PersonFactory::new()->create(['name' => '社員M', 'role' => 'employee', 'office' => '東京']);
        $rookie = PersonFactory::new()->create(['name' => '新人C', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);

        $this->actingAsPerson($me)->post('/rookies/chatwork', ['id' => $rookie->id, 'chatwork_id' => 'abc'])->assertSessionHasErrors('chatwork_id');
        $this->assertNull($rookie->fresh()->chatwork_id);

        $this->actingAsPerson($me)->post('/rookies/chatwork', ['id' => $rookie->id, 'chatwork_id' => ' 4455 '])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('4455', $rookie->fresh()->chatwork_id);

        $html = $this->actingAsPerson($me)->get('/rookies')->assertOk()->getContent();
        $this->assertStringContainsString('name="chatwork_id"', $html);

        $this->actingAsPerson($me)->post('/rookies/chatwork', ['id' => $rookie->id, 'chatwork_id' => ''])->assertRedirect();
        $this->assertNull($rookie->fresh()->chatwork_id);
    }

    /** 文に集合・解散・本番終了・会場・前泊を出す。関東の会場に関東の外から来る人は⚠【遠方】（2026-10-28 baba）。 */
    public function test_コピー文に時間と会場と遠方の印(): void
    {
        $d1 = Carbon::today()->addDays(1);
        if (! $d1->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $far = PersonFactory::new()->create(['name' => '遠方さん', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'prefecture' => '大阪府']);
        $near = PersonFactory::new()->create(['name' => '近所さん', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'prefecture' => '千葉県']);
        $project = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d1->format('Y-m-d'), 'required_count' => 1,
            'status' => '調整中', 'project_name' => '謎パ', 'content_names' => ['謎パ'], 'client' => 'A社',
            'location' => '東京都千代田区1-1', 'start_time' => '09:00', 'end_time' => '18:00', 'event_end_time' => '17:00',
            'lodging' => '前泊有', 'stay_pre_meet_time' => '20:00']);
        foreach ([$far, $near] as $rookie) {
            Assignment::create(['project_id' => $project->id, 'staff_id' => $rookie->id, 'role' => 'FC', 'status' => '仮', 'date' => $d1->format('Y-m-d')]);
        }

        $rows = collect(RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies']);

        $text = $rows->firstWhere('id', $far->id)['copyText'];
        $this->assertStringContainsString('　⚠ 遠方　前泊あり（前日の集合 20:00）', $text);
        $this->assertStringContainsString('　時間：集合 09:00／解散 18:00／本番終了 17:00', $text);
        $this->assertStringContainsString('　会場：東京都千代田区', $text);
        $this->assertStringNotContainsString('⚠ 遠方', $rows->firstWhere('id', $near->id)['copyText']);
    }

    public function test_ARENA場所貸しは外す(): void
    {
        $this->assertTrue(RookieFcPlan::isArenaRental(ProjectFactory::new()->make(['format' => 'ARENA場所貸し'])));
        $this->assertTrue(RookieFcPlan::isArenaRental(ProjectFactory::new()->make(['format' => 'リアル', 'project_name' => 'ARENA場所貸し(マルシェ)', 'content_names' => ['ARENA場所貸し(マルシェ)']])));
        $this->assertFalse(RookieFcPlan::isArenaRental(ProjectFactory::new()->make(['format' => 'リアル', 'project_name' => '謎パ', 'content_names' => ['謎パ']])));
    }

    public function test_セールスの新人はOJTが2人(): void
    {
        // 2026-10-19 baba「セールスのOJTはイベプラとセールスのOJTがつく」。イベプラ側＝ojt・セールス側＝ojt_sales。
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $sales = PersonFactory::new()->create(['name' => '新人S', 'role' => 'employee', 'department' => 'セールス',
            'hire_date' => Carbon::today()->subMonth(), 'office' => '東京']);
        $plan = PersonFactory::new()->create(['name' => '新人P', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->subMonth(), 'office' => '東京']);
        $ojtP = PersonFactory::new()->create(['name' => 'イベOJT', 'role' => 'employee', 'office' => '東京']);
        $ojtS = PersonFactory::new()->create(['name' => 'セルOJT', 'role' => 'employee', 'office' => '東京']);

        $this->actingAsPerson($me)->post('/rookies/ojt', ['id' => $sales->id, 'ojt' => $ojtP->id, 'ojt_sales' => $ojtS->id])->assertRedirect();
        $this->assertSame([$ojtP->id, $ojtS->id], [$sales->fresh()->rookie_ojt_id, $sales->fresh()->rookie_ojt_sales_id]);
        // ojt_sales を送らない保存（イベプラの新人の欄など）では、セールス側は消さない。
        $this->post('/rookies/ojt', ['id' => $sales->id, 'ojt' => $ojtP->id, 'note' => 'メモ'])->assertRedirect();
        $this->assertSame($ojtS->id, $sales->fresh()->rookie_ojt_sales_id);

        $rows = collect(\App\Support\RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies']);
        $this->assertStringContainsString("【新人】新人Sさん　".Carbon::today()->startOfMonth()->format('n月')."のアサイン確認[/title]OJT：イベOJT（イベプラ）・セルOJT（セールス）\n", $rows->firstWhere('id', $sales->id)['copyText']);
        // 先頭にメンション（2026-10-19 baba）＝本人＋OJT。リーダーには付けない。
        // セールスの新人はセールス側のOJTだけ（イベプラ側には付けない）。IDの無い人は cwMissing に出る。
        $leader = PersonFactory::new()->create(['name' => 'リーダーL', 'role' => 'employee', 'office' => '東京', 'chatwork_id' => '999']);
        $sales->update(['chatwork_id' => '111']);
        $ojtP->update(['chatwork_id' => '222']);
        $plan->update(['rookie_ojt_id' => $ojtP->id, 'rookie_leader_id' => $leader->id]);
        $this->post('/rookies/ojt', ['id' => $sales->id, 'ojt' => $ojtP->id, 'leader' => $leader->id])->assertRedirect();
        $rows = collect(\App\Support\RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies']);
        $r = $rows->firstWhere('id', $sales->id);
        $this->assertStringStartsWith("[To:111]新人Sさん\n[info][title]【新人】新人S", $r['copyText'], 'イベプラ側OJT・リーダーには付けない');
        $this->assertSame(['セルOJT'], $r['cwMissing']);
        $ojtS->update(['chatwork_id' => '333']);
        $r = collect(\App\Support\RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies'])->firstWhere('id', $sales->id);
        $this->assertStringStartsWith("[To:111]新人Sさん[To:333]セルOJTさん\n", $r['copyText']);
        // イベプラの新人は今までのOJT（イベプラ側）に付ける。本人はIDが無いので cwMissing。
        $p = collect(\App\Support\RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies'])->firstWhere('id', $plan->id);
        $this->assertStringStartsWith("[To:222]イベOJTさん\n", $p['copyText']);
        $this->assertSame(['新人P'], $p['cwMissing']);
        $this->get('/rookies')->assertOk()->assertSee('メンションが付きません：新人P', false);

        // 欄が2つ出るのはセールスの新人だけ。
        $html = $this->get('/rookies')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'name="ojt_sales"'));
        $this->assertStringContainsString('value="セルOJT"', $html);
        $this->assertFalse($rows->firstWhere('id', $plan->id)['sales']);
    }

    public function test_画面と卒業ボタン(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $new = PersonFactory::new()->create(['name' => '新人B', 'role' => 'employee', 'department' => 'セールス',
            'hire_date' => Carbon::today()->subMonth(), 'office' => '東京']);

        $this->actingAsPerson($me)->get('/rookies')->assertOk()->assertSee('新人B');
        // OJT担当とメモ（2026-10-09 baba要望）。
        $this->actingAsPerson($me)->post('/rookies/ojt', ['id' => $new->id, 'ojt' => $me->id, 'note' => '水曜はNG'])->assertRedirect();
        $this->assertSame([$me->id, '水曜はNG'], [$new->fresh()->rookie_ojt_id, $new->fresh()->rookie_note]);
        // チームリーダー（2026-10-13 baba）。確認文の見出しにも出る。
        $leader = PersonFactory::new()->create(['name' => 'リーダー丸', 'role' => 'employee', 'office' => '東京']);
        $this->post('/rookies/ojt', ['id' => $new->id, 'ojt' => $me->id, 'leader' => $leader->id, 'note' => '水曜はNG'])->assertRedirect();
        $this->assertSame($leader->id, $new->fresh()->rookie_leader_id);
        $this->assertSame($me->id, $new->fresh()->rookie_ojt_id, 'OJT担当はそのまま');
        $r = collect(\App\Support\RookieFcPlan::build(Carbon::today()->startOfMonth(), '東京')['rookies'])->firstWhere('id', $new->id);
        $this->assertStringContainsString('　リーダー：リーダー丸', $r['copyText']);
        // OJT担当・チームリーダーは名前を打つと候補が出る欄（2026-10-14 baba）。いまの人の名前が入っていて、候補と引き当て表に社員が出る。
        $this->get('/rookies')->assertOk()
            ->assertSee('list="rkEmpList"', false)->assertSee('value="リーダー丸"', false)
            ->assertSee('<option value="リーダー丸">', false)->assertSee('"id":"'.$leader->id.'"', false)
            // 目次と縮める仕組み（2026-10-13）。中身はJSが見出しから作る。
            ->assertSee('id="rkToc"', false)->assertSee('function rkToc()', false);
        $this->actingAsPerson($me)->post('/rookies/state', ['id' => $new->id, 'state' => 'out'])->assertRedirect();
        $this->assertSame('out', $new->fresh()->rookie_state);

        // 社員なら直せる（新人が自分で直せるように・2026-10-09 baba）／スタッフは入れない。
        $emp = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($emp)->post('/rookies/state', ['id' => $new->id, 'state' => 'in'])->assertRedirect();
        $this->assertSame('in', $new->fresh()->rookie_state);
        $staff = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($staff)->post('/rookies/state', ['id' => $new->id, 'state' => 'out']);
        $this->assertSame('in', $new->fresh()->rookie_state, 'スタッフは直せない（スタッフ画面へ戻される）');
    }

    /** 経験を手で直す（2026-10-09 baba「大型で受付だったから実は経験していない」）。 */
    public function test_経験を手で直す(): void
    {
        Content::create(['id' => 'CT-1', 'content_name' => '戦国運動会', 'active' => true]);
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => '戦国運動会', 'difficulty' => 3, 'must' => true, 'content_id' => 'CT-1']);
        $new = PersonFactory::new()->create(['name' => '新人C', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->subMonths(2), 'office' => '東京']);
        $past = ProjectFactory::new()->create(['office' => '東京', 'start_date' => Carbon::today()->subDays(10)->format('Y-m-d'), 'content_ids' => ['CT-1']]);
        Assignment::create(['project_id' => $past->id, 'staff_id' => $new->id, 'role' => 'UKE', 'status' => '確定',
            'date' => $past->start_date->format('Y-m-d')]);

        $exp = fn () => collect(RookieFcPlan::build(Carbon::today(), '東京')['rookies'])->firstWhere('id', $new->id);
        $this->assertSame(['戦国運動会'], $exp()['progress']['must']['readyD'], '自動ではFC済＝D準備OK');

        $me = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($me)->post('/rookies/exp', ['id' => $new->id, 'ov' => ['CT-1' => ['fc' => 'none', 'd' => '']]])->assertRedirect();
        $this->assertSame(['CT-1' => ['fc' => 'none']], $new->fresh()->rookie_overrides);
        $this->assertSame(['戦国運動会'], $exp()['progress']['must']['left'], 'やっていないにしたら「まだ」に戻る');
        $this->assertSame(1, $exp()['exp'][0]['fcAuto'], '自動の回数はそのまま見える');
    }

    /**
     * 目標の表はセールス版とイベプラ版（2026-10-13 baba）。所属で選ぶ。
     * イベプラの7ヶ月目からは D数を決めない＝FCの目標はイベント数 − 実際のD数。
     */
    public function test_イベプラ新人は_イベプラの表(): void
    {
        $ep = PersonFactory::new()->make(['department' => 'イベプラ']);
        $sales = PersonFactory::new()->make(['department' => 'セールス']);
        $this->assertSame(Rookies::EVENTPLAN, Rookies::kindOf($ep));
        $this->assertSame(Rookies::SALES, Rookies::kindOf($sales));

        $this->assertSame(['events' => 10, 'd' => 0, 'fc' => 10, 'dFree' => false, 'kind' => 'イベプラ'], Rookies::targetFor(2, Rookies::EVENTPLAN));
        $this->assertSame(8, Rookies::targetFor(2, Rookies::SALES)['events'], 'セールスは前のまま');
        $t = Rookies::targetFor(8, Rookies::EVENTPLAN, 3);
        $this->assertTrue($t['dFree']);
        $this->assertSame(4, $t['fc'], '7件まで − Dを3件やった＝FCは4件');

        // 画面から保存。セールスの表は変わらない。D数を空＝決めない。
        $me = PersonFactory::new()->create(['role' => 'employee']);
        $this->actingAsPerson($me)->post('/rookies/targets', ['kind' => 'イベプラ', 't' => [1 => ['events' => 9, 'd' => '1'], 7 => ['events' => 6, 'd' => '']]])
            ->assertRedirect();
        $this->assertSame([9, 1], Rookies::targets(Rookies::EVENTPLAN)[1]);
        $this->assertSame([6, null], Rookies::targets(Rookies::EVENTPLAN)[7]);
        $this->assertSame(Rookies::DEFAULT_TARGETS, Rookies::targets(Rookies::SALES));
        $this->actingAsPerson($me)->get('/rookies')->assertOk()->assertSee('イベプラ新人')->assertSee('セールス新人');
    }

    /**
     * 「新人経験値」シートの取込（ECSより前の経験・2026-10-13 baba）。
     * チェックが入っているところだけ「やった」にする／空欄は触らない（手で入れた印を消さない）／
     * 名簿に無い名前・台帳につながっていないコンテンツは入れずに知らせる。
     */
    public function test_新人経験値シートを取り込む(): void
    {
        $csv = "４,コンテンツ名,難易度,\"新人セールス\nD必修\",新人セールス\nD推奨,熊上 結愛,15ヵ月,大霜　知弘,7ヵ月,知らない 人,1ヵ月,,暦\n"
            ."達成目安,ー,ー,6ヶ月,12ヶ月,経験あり,D経験あり,経験あり,D経験あり,経験あり,D経験あり,,暦\n"
            ."謎解き脱出,ある会議室からの脱出,1,●,●,TRUE,TRUE,TRUE,FALSE,TRUE,FALSE,,1ヶ月目\n"
            .",秘密の会議室からの脱出,3,,,TRUE,FALSE,FALSE,FALSE,FALSE,FALSE,,2ヶ月目\n"
            .",ミッションスクランブル,2,●,●,FALSE,FALSE,FALSE,FALSE,FALSE,FALSE,,\n"
            .",D数,,10,17,FALSE,FALSE,FALSE,FALSE,FALSE,FALSE,,\n"
            // 下半分＝オンライン（見出しに名前は無い・人の列は上と同じ）。「消えた資料」はリアルにもある名前。
            ."【オンライン】,コンテンツ名,難易度,\"新人\nD必修\",,,,,,,,,\n"
            ."達成目安,ー,ー,6ヶ月,ー,FALSE,FALSE,FALSE,FALSE,FALSE,FALSE,,\n"
            ."リモ探,消えた資料,2,,,FALSE,FALSE,TRUE,TRUE,FALSE,FALSE,,\n";
        // 2列目の見出しに改行が入るので、そのセルを引用符でくくる（シートのCSVと同じ）。
        $csv = str_replace("新人セールス\nD推奨,熊上", "\"新人セールス\nD推奨\",熊上", $csv);

        $p1 = PersonFactory::new()->create(['name' => '熊上 結愛', 'role' => 'employee']);
        $p2 = PersonFactory::new()->create(['name' => '大霜 知弘', 'role' => 'employee',
            'rookie_overrides' => ['CT-3' => ['fc' => 'none']]]);
        Content::create(['id' => 'CT-1', 'content_name' => '会議室', 'active' => true]);
        Content::create(['id' => 'CT-3', 'content_name' => 'ミッスク', 'active' => true]);
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'ある会議室からの脱出', 'difficulty' => 1, 'content_id' => 'CT-1']);
        ContentDifficulty::create(['kind' => 'リアル', 'sheet_name' => 'ミッションスクランブル', 'difficulty' => 2, 'content_id' => 'CT-3']);
        // 同じ名前でもリアルとオンラインは別の台帳（リアルの「消えた資料」はつながっていない）。
        Content::create(['id' => 'CT-ON', 'content_name' => 'リモート消えた資料', 'active' => true]);
        ContentDifficulty::create(['kind' => 'オンライン', 'sheet_name' => '消えた資料', 'difficulty' => 2, 'content_id' => 'CT-ON']);

        $this->actingAsPerson($p1)->post('/rookies/import-exp', [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('exp.csv', $csv),
        ])->assertRedirect()->assertSessionHas('ok', fn ($m) => str_contains($m, '知らない 人')
            && str_contains($m, '秘密の会議室からの脱出'));

        $this->assertSame(['CT-1' => ['fc' => 'done', 'd' => 'done']], $p1->fresh()->rookie_overrides);
        // 全角空白の名前でも同じ人。空欄（ミッスク FALSE）は手で入れた「やっていない」を消さない。
        $this->assertSame(['CT-3' => ['fc' => 'none'], 'CT-1' => ['fc' => 'done'], 'CT-ON' => ['fc' => 'done', 'd' => 'done']],
            $p2->fresh()->rookie_overrides, 'オンラインの部分も同じ1枚で入る');
    }

    /** 日付で見るに新人のお休み（2026-10-17 baba「新入社員のところにもお休みが分かるように」）。 */
    public function test_日付で見るに新人のお休みを渡す(): void
    {
        $rookie = PersonFactory::new()->create(['name' => '新人H', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京', 'must_onboard' => false]);
        $month = Carbon::today()->startOfMonth();
        $last = $month->copy()->endOfMonth();
        foreach ([[$month, 'NG'], [$last, '希望休'], [$month->copy()->addDay(), '未定'], [$month->copy()->addMonth(), 'NG']] as [$d, $a]) {
            ShiftPreference::create(['staff_id' => $rookie->id, 'period' => $d->format('Y-m'), 'date' => $d->toDateString(), 'availability' => $a]);
        }

        $html = $this->actingAsPerson($rookie)->get('/rookies')->assertOk()->getContent();
        $this->assertStringContainsString('var RK_DAYOFF = ', $html);
        $this->assertStringContainsString('"'.$month->toDateString().'":true', $html, '×は休み');
        $this->assertStringContainsString('"'.$last->toDateString().'":true', $html, '月末の希望休も落とさない');
        $this->assertStringNotContainsString('"'.$month->copy()->addDay()->toDateString().'":true', $html, '△は休みにしない');
        $this->assertStringNotContainsString('"'.$month->copy()->addMonth()->toDateString().'":true', $html, 'ほかの月は入れない');
        $this->assertStringContainsString('<span class="cnt">前', $html, '前半・後半・計は名前の横');
    }

    /** 先の月を見ているときは、その月が始まるまでに入っている予定も経験に数える（2026-11-12 小沼さん）。 */
    public function test_先の月はそれまでの予定を済んだものとして数える(): void
    {
        $d1 = Carbon::today()->addDays(1);
        if (! $d1->isSameMonth(Carbon::today())) {
            $this->markTestSkipped('月末は翌月になるので見ない');
        }
        $rookie = PersonFactory::new()->create(['name' => '新人Z', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => Carbon::today()->startOfMonth(), 'office' => '東京']);
        $soon = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d1->format('Y-m-d'), 'required_count' => 1,
            'status' => '調整中', 'content_ids' => ['C-SOON']]);
        Assignment::create(['project_id' => $soon->id, 'staff_id' => $rookie->id, 'role' => 'FC', 'status' => '仮', 'date' => $d1->format('Y-m-d')]);

        $now = collect(RookieFcPlan::build(Carbon::today(), '東京')['rookies'])->firstWhere('id', $rookie->id);
        $this->assertArrayNotHasKey('C-SOON', $now['fcDone'], '今月を見ているときは、まだ開催していないので数えない');

        $next = collect(RookieFcPlan::build(Carbon::today()->addMonthNoOverflow(), '東京')['rookies'])->firstWhere('id', $rookie->id);
        $this->assertSame(1, $next['fcDone']['C-SOON'] ?? 0, '来月を見ているときは、今月の予定は済んだものとして数える');
    }

    /**
     * Dの件数（D◯件・D済）は本番日だけ数える（2026-11-16 小沼さん決定）。
     * 同じ新人が本番と前日設営のDでも1件。前日設営のDはFCにも数えない。案件の一覧には両方出る。
     */
    public function test_Dの件数は本番日だけ(): void
    {
        $month = Carbon::today()->subMonthNoOverflow()->startOfMonth();
        $rookie = PersonFactory::new()->create(['name' => '新人D', 'role' => 'employee', 'department' => 'イベプラ',
            'hire_date' => $month->copy(), 'office' => '東京']);
        $main = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $month->copy()->addDays(9)->format('Y-m-d'),
            'status' => '調整中', 'content_ids' => ['C-UNDO'], 'date_type' => '本番']);
        $setup = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $month->copy()->addDays(8)->format('Y-m-d'),
            'status' => '調整中', 'content_ids' => ['C-UNDO'], 'date_type' => '前日設営', 'parent_project_id' => $main->id]);
        foreach ([$main, $setup] as $p) {
            Assignment::create(['project_id' => $p->id, 'staff_id' => $rookie->id, 'role' => 'D', 'status' => '確定', 'date' => $p->start_date->format('Y-m-d')]);
        }

        $r = collect(RookieFcPlan::build($month, '東京')['rookies'])->firstWhere('id', $rookie->id);
        $this->assertNotNull($r);
        $this->assertSame(1, $r['monthD'], '本番日のDだけ');
        $this->assertSame(0, $r['monthFc'], '前日設営のDをFCに数えない');
        $this->assertSame(2, $r['monthEvents']);
        $this->assertCount(2, $r['cases'], '案件の一覧には前日設営も出す');
        $this->assertSame(1, $r['dDone']['C-UNDO'] ?? 0, 'D済も本番日だけ');
    }
}
