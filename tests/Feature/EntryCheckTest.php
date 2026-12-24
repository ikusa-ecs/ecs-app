<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Project;
use App\Support\EntryCheck;
use Carbon\Carbon;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * エントリーの点検（2026-10-02 baba）。取込でIDがずれて、エントリーが別の案件を指していないか。
 * ⚠ 見るだけ。データを変えないことも見張る。
 */
class EntryCheckTest extends TestCase
{
    use RefreshDatabase;

    private function project(string $id, string $date, string $name, string $client = 'A社'): Project
    {
        return Project::create([
            'id' => $id, 'project_name' => $name, 'client' => $client, 'start_date' => $date,
            'office' => '東京', 'status' => '未着手', 'staff_published' => true,
        ]);
    }

    private function entry(string $staff, string $pid, string $at): void
    {
        Application::create(['staff_id' => $staff, 'project_id' => $pid, 'intent' => '希望', 'applied_at' => $at]);
    }

    public function test_エントリーのあとに中身が書き換わった案件を出す(): void
    {
        PersonFactory::new()->staff()->create(['id' => 'S-1', 'name' => '先に押した人']);
        PersonFactory::new()->staff()->create(['id' => 'S-2', 'name' => 'あとで押した人']);

        Carbon::setTestNow('2026-09-20 10:00');
        $p = $this->project('P-1', '2026-11-08', '運動会');
        $this->entry('S-1', 'P-1', '2026-09-20 10:00');

        Carbon::setTestNow('2026-09-30 09:00');
        $p->update(['start_date' => '2026-11-15', 'project_name' => '謎解き']);   // 取込で書き換わった
        $this->entry('S-2', 'P-1', '2026-09-30 12:00');                         // 書き換わったあとに押した人
        Carbon::setTestNow();

        $r = EntryCheck::rows(Carbon::parse('2026-09-01'));

        $this->assertSame(['S-1'], array_column($r['changed'], 'staff_id'), '押し直していない人だけ出す');
        $labels = array_column($r['changed'][0]['diffs'], 'label');
        $this->assertContains('開催日', $labels);
        $this->assertContains('案件名', $labels);

        // 期間より前の変更は出さない
        $this->assertSame([], EntryCheck::rows(Carbon::parse('2026-10-01'))['changed']);
    }

    public function test_同じ日にあとから別の番号でできた案件と_消えた案件を出す(): void
    {
        PersonFactory::new()->staff()->create(['id' => 'S-1', 'name' => '古い方の人']);
        PersonFactory::new()->staff()->create(['id' => 'S-2', 'name' => '両方押した人']);

        Carbon::setTestNow('2026-09-20 10:00');
        $this->project('P-OLD', '2026-11-08', '運動会');
        $this->entry('S-1', 'P-OLD', '2026-09-20 10:00');
        $this->entry('S-2', 'P-OLD', '2026-09-20 10:00');
        $this->entry('S-1', 'P-GONE', '2026-09-20 10:00');

        Carbon::setTestNow('2026-09-30 09:00');
        $this->project('P-NEW', '2026-11-08', '運動会');
        $this->project('P-OTHER', '2026-11-08', '別の会', 'B社');   // 別の案件は出さない
        $this->entry('S-2', 'P-NEW', '2026-09-30 12:00');
        Carbon::setTestNow();

        $r = EntryCheck::rows(Carbon::parse('2026-09-01'));

        $this->assertCount(1, $r['twins']);
        $this->assertSame('S-1', $r['twins'][0]['staff_id']);
        $this->assertSame('P-NEW', $r['twins'][0]['twin_id']);
        $this->assertSame(['P-GONE'], array_column($r['missing'], 'project_id'));
    }

    public function test_案件名がガラッと変わったかの見分け(): void
    {
        $this->assertTrue(EntryCheck::bigNameChange('【11/8】A社 運動会', '【11/15】ベータ商事 謎解き'));
        $this->assertFalse(EntryCheck::bigNameChange('A社 運動会', 'A社 運動会（雨天時は体育館）'), '付け足しだけ');
        $this->assertFalse(EntryCheck::bigNameChange('A社　運動会', 'Ａ社 運動会'), '書き方の違いだけ');
        $this->assertFalse(EntryCheck::bigNameChange('', 'A社 運動会'), '空から入っただけ');
    }

    public function test_ガラッとだけに絞れる(): void
    {
        $manager = PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);
        PersonFactory::new()->staff()->create(['id' => 'S-1', 'name' => '名前が変わった人']);
        PersonFactory::new()->staff()->create(['id' => 'S-2', 'name' => '日付だけ変わった人']);

        Carbon::setTestNow('2026-09-20 10:00');
        $a = $this->project('P-A', '2026-11-08', 'アルファ社 運動会');
        $b = $this->project('P-B', '2026-11-09', 'ガンマ社 謎解き');
        $this->entry('S-1', 'P-A', '2026-09-20 10:00');
        $this->entry('S-2', 'P-B', '2026-09-20 10:00');
        Carbon::setTestNow('2026-09-30 09:00');
        $a->update(['project_name' => 'ベータ商事 脱出ゲーム']);
        $b->update(['start_date' => '2026-11-10']);
        Carbon::setTestNow();

        $this->actingAsPerson($manager)->get('/entry-check?from=2026-09-01')
            ->assertSee('名前が変わった人')->assertSee('日付だけ変わった人');
        $this->actingAsPerson($manager)->get('/entry-check?from=2026-09-01&big=1')
            ->assertSee('名前が変わった人')->assertDontSee('日付だけ変わった人');

        // 全体LINEに貼る一覧：ガラッとの案件だけ・元と今の日付／案件名／クライアントだけ・スタッフ名は出さない
        $text = EntryCheck::announceText(EntryCheck::rows(Carbon::parse('2026-09-01'))['changed']);
        $this->assertSame("元）11/8(日) アルファ社 運動会／A社様\n今）11/8(日) ベータ商事 脱出ゲーム／A社様", $text);
        $this->assertStringNotContainsString('名前が変わった人', $text);
    }

    public function test_同じ日に同じ企業と同じコンテンツの案件を組で出す(): void
    {
        $mk = fn ($id, $date, $client, $content) => Project::create([
            'id' => $id, 'project_name' => $client.' '.$content, 'client' => $client, 'content_names' => [$content],
            'start_date' => $date, 'office' => '東京', 'status' => '未着手',
        ]);
        $mk('P-1', '2026-11-08', 'A社', '謎パ');
        $mk('P-2', '2026-11-08', 'Ａ社 ', '謎パ');      // 書き方違いの同じ企業
        $mk('P-3', '2026-11-08', 'A社', '運動会');     // コンテンツが違う
        $mk('P-4', '2026-11-09', 'A社', '謎パ');       // 日が違う
        $mk('P-5', '2026-08-01', 'A社', '謎パ');
        $mk('P-6', '2026-08-01', 'A社', '謎パ');       // 期間より前

        $d = EntryCheck::sameDayDuplicates(Carbon::parse('2026-09-01'));

        $this->assertCount(1, $d);
        $this->assertSame(['P-1', 'P-2'], array_column($d[0]['projects'], 'id'));
    }

    public function test_管理者だけが開けて_データは変えない(): void
    {
        $employee = PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $manager = PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);
        $this->project('P-1', '2026-11-08', '運動会');
        $this->entry('S-9', 'P-1', '2026-09-20 10:00');

        $this->actingAsPerson($employee)->get('/entry-check')->assertForbidden();
        $this->actingAsPerson($manager)->get('/entry-check?from=2026-09-01')
            ->assertOk()->assertSee('エントリーの点検');
        $this->assertSame(1, Application::count());

        // 入口＝CSV一括取込のハブにカードがある（URL直打ちでしか行けなかった・2026-10-02 baba）
        $this->actingAsPerson($manager)->get('/imports')->assertOk()->assertSee('href="/entry-check"', false);
    }

    public function test_エントリーが増えても_DBを読む回数は増えない(): void
    {
        PersonFactory::new()->staff()->create(['id' => 'S-1', 'name' => '人']);
        $count = function (): int {
            $n = 0;
            \DB::listen(function () use (&$n) { $n++; });
            EntryCheck::rows(Carbon::parse('2026-09-01'));

            return $n;
        };
        $this->project('P-1', '2026-11-08', '運動会1');
        $this->entry('S-1', 'P-1', '2026-09-20 10:00');
        $this->entry('S-1', 'P-GONE1', '2026-09-20 10:00');
        $first = $count();
        for ($i = 2; $i <= 12; $i++) {
            $this->project('P-'.$i, '2026-11-08', '運動会'.$i);
            $this->entry('S-1', 'P-'.$i, '2026-09-20 10:00');
            $this->entry('S-1', 'P-GONE'.$i, '2026-09-20 10:00');
        }
        $this->assertSame($first, $count());
    }
}
