<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\ShiftPreference;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 「保存しました」と出るのに残らない、を直した見張り（2026-12-21 見直しで発見・小沼さん「おすすめでいい」）。
 */
class SilentDropFixTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): Person
    {
        return PersonFactory::new()->staff()->create(['id' => 'S-900', 'email' => 'test-db-staff@example.com']);
    }

    /** 〇の日にエントリーして画面がその日を送らなくなっても、その日の〇は消えない。 */
    public function test_スタッフの希望_送られてこない日は残す(): void
    {
        $me = $this->staff();
        $this->actingAsPerson($me)->postJson('/staff-portal/availability', [
            'period' => '2027-01', 'state' => ['2027-1-5' => 'ok', '2027-1-6' => 'ok', '2027-1-7' => 'ng'], 'memo' => '前',
        ])->assertJson(['ok' => true]);
        // 1/5 はエントリーの日になった＝画面は送らない。1/6 は未定に戻した。
        $this->actingAsPerson($me)->postJson('/staff-portal/availability', [
            'period' => '2027-01', 'state' => ['2027-1-6' => 'maybe', '2027-1-7' => 'ng'], 'memo' => '後',
        ])->assertJson(['ok' => true]);

        $rows = ShiftPreference::where('staff_id', 'S-900')->get()->mapWithKeys(fn ($r) => [substr((string) $r->date, 0, 10) => $r->availability]);
        $this->assertSame('稼働可', $rows['2027-01-05'] ?? null, 'エントリーの日の〇が消えた');
        $this->assertArrayNotHasKey('2027-01-06', $rows->all(), '未定に戻した日は消える');
        $this->assertSame('NG', $rows['2027-01-07'] ?? null);
        $this->assertSame(['後'], ShiftPreference::where('staff_id', 'S-900')->pluck('note')->unique()->values()->all(), 'コメントは月に1つにそろう');
    }

    /** 〇×が無くコメントだけなら、黙って捨てずに断る。 */
    public function test_スタッフの希望_コメントだけは断る(): void
    {
        $me = $this->staff();
        $this->actingAsPerson($me)->postJson('/staff-portal/availability', [
            'period' => '2027-01', 'state' => ['2027-1-5' => 'maybe'], 'memo' => '土日希望',
        ])->assertJson(['ok' => false]);
        // コメントも〇×も無いなら、今までどおり ok。
        $this->actingAsPerson($me)->postJson('/staff-portal/availability', [
            'period' => '2027-01', 'state' => ['2027-1-5' => 'maybe'], 'memo' => '',
        ])->assertJson(['ok' => true]);
    }

    /** 社員の出勤可能日：月のメモだけなら断る。 */
    public function test_社員の出勤可能日_メモだけは断る(): void
    {
        $me = PersonFactory::new()->create();
        $this->actingAsPerson($me)->postJson('/employee-availability/save', [
            'employee_id' => $me->id, 'period' => '2027-01', 'state' => [], 'memo' => '後半は出張',
        ])->assertJson(['ok' => false]);
        $this->actingAsPerson($me)->postJson('/employee-availability/save', [
            'employee_id' => $me->id, 'period' => '2027-01', 'state' => ['2027-1-8' => 'ok'], 'memo' => '後半は出張',
        ])->assertJson(['ok' => true]);
    }

    /** 連日イベントで「他の拠点にお願いする」を付けると、作った全部の日に印が付く。 */
    public function test_連日イベントの他拠点へのお願いは全部の日に付く(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $d = Carbon::today()->addDays(30);
        $this->actingAsPerson($me)->post('/project-form', [
            'client' => 'テスト株式会社', 'content_names' => '謎解き', 'required_count' => '10', 'ikusa_count' => '5',
            'start_date' => $d->format('Y-m-d'), 'office' => '東京', 'intent' => 'publish',
            'has_series' => '1', 'series_dates' => [$d->copy()->addDay()->format('Y-m-d'), $d->copy()->addDays(2)->format('Y-m-d')],
            'share_multi' => '1', 'share_offices' => ['大阪'], 'share_kinds' => ['大阪' => '巻き取り'],
        ])->assertRedirect();

        $this->assertSame(3, Project::count());
        foreach (Project::pluck('id') as $id) {
            $this->assertTrue(ProjectShare::where('project_id', $id)->where('office', '大阪')->exists(), "{$id} に大阪の印が無い");
        }
    }
}
