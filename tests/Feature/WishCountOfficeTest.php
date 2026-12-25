<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ProjectShare;
use App\Models\ShiftPreference;
use App\Support\WishCount;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 希望数の「その日の案件数」は、その人の拠点の案件だけ（2026-12-25 FBシート No.37）。 */
class WishCountOfficeTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2027-05-10';

    private function staff(?string $office): string
    {
        $id = PersonFactory::new()->staff()->create(['office' => $office])->id;
        ShiftPreference::create(['staff_id' => $id, 'period' => '2027-05', 'date' => self::DAY, 'availability' => '稼働可']);

        return $id;
    }

    private function project(?string $office, ?string $takenBy = null, string $kind = '巻き取り')
    {
        $p = ProjectFactory::new()->create(['office' => $office, 'start_date' => self::DAY, 'status' => '募集中']);
        if ($takenBy) {
            ProjectShare::create(['project_id' => $p->id, 'office' => $takenBy, 'kind' => $kind]);
        }

        return $p;
    }

    public function test_only_own_office_projects_are_counted(): void
    {
        [$nagoya, $osaka, $tokyo, $tohoku, $blank] = array_map(fn ($o) => $this->staff($o), ['名古屋', '大阪', '東京', '東北', null]);
        $this->project('名古屋');
        $this->project('東京');
        $this->project('東京');
        $this->project('東北');
        $this->project(null);
        $this->project('東京', '名古屋');            // 名古屋が巻き取り＝名古屋で数え、東京では数えない
        $this->project('東京', '名古屋', 'ヘルプ');   // ヘルプ＝どちらでも数える

        $w = array_map(fn ($v) => $v['wish'], WishCount::forMonth('2027-05'));

        $this->assertSame(3, $w[$nagoya]);
        $this->assertSame(1, $w[$osaka], '自分の拠点に案件が無い日は1');
        $this->assertSame(5, $w[$tokyo], '東京は東北・拠点が空の案件も入れる');
        $this->assertSame(1, $w[$tohoku]);
        $this->assertSame(5, $w[$blank], '拠点が空の人は東京あつかい');
    }

    public function test_entries_and_days_are_unchanged(): void
    {
        $id = $this->staff('名古屋');
        foreach ([$this->project('東京'), $this->project('東京')] as $p) {
            Application::create(['project_id' => $p->id, 'staff_id' => $id, 'intent' => '希望']);
        }

        $this->assertSame(['wish' => 2, 'days' => 1, 'okDays' => 1, 'entries' => 2], WishCount::forMonth('2027-05')[$id]);
    }
}
