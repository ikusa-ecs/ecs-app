<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\SheetSync;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 今日〜ECSが正の前の日（東京は1/31まで）の案件は、表→ECSの取込でスタッフを「足すだけ」（2026-12-21 小沼さん「足すだけにする」）。
 * 正本＝App\Support\EcsMaster::staffOnly（ECSで保存したときの表への書き戻し SheetWriteBack と同じ範囲）。
 *
 * 【守りたいこと】表にいないECSの人を消さない・役割を変えない・表にだけいる人は足す・下見と取込が同じ・昨日の案件は今までどおり。
 */
class StaffOnlyImportTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-0123456789abcdef';

    private const A = 13;

    private const W = 10;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00', 'Asia/Tokyo'));
        config(['ecs.sheet_sync_token' => self::TOKEN]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sheet(array $blocks): array
    {
        $cols = self::A + self::W * max(1, count($blocks)) + 2;
        $rows = array_fill(0, 100, array_fill(0, $cols, ''));
        foreach ($blocks as $n => $b) {
            $a = self::A + self::W * $n;
            $set = function (int $r, array $cells) use (&$rows, $a) {
                foreach ($cells as $off => $v) {
                    $rows[$r][$a + $off] = (string) $v;
                }
            };
            $set(0, [0 => (string) ($n + 1)]);
            $set(3, [0 => '日程', 3 => $b['日程']]);
            $set(4, [0 => 'コンテンツ', 3 => $b['コンテンツ']]);
            $set(5, [0 => '案件規模', 3 => $b['案件規模'] ?? '']);
            $set(6, [0 => '営業担当', 3 => $b['営業担当'] ?? '']);
            $set(7, [0 => '顧客名（代理店名）', 3 => $b['顧客'] ?? '']);
            $set(8, [0 => '運営場所', 3 => $b['運営場所'] ?? '']);
            $set(9, [0 => '集合/解散/拘束時間', 3 => $b['集合'] ?? '', 5 => $b['解散'] ?? '', 7 => $b['拘束'] ?? '']);
            $set(10, [0 => '入場/開始/終了', 3 => $b['入場'] ?? '', 5 => $b['開始'] ?? '', 7 => $b['終了'] ?? '']);
            $set(11, [0 => '人数/チーム数', 3 => $b['人数'] ?? '', 5 => $b['チーム数'] ?? '']);
            $set(12, [0 => '運営人数 / 形式', 3 => $b['運営人数'] ?? '']);
            $set(13, [0 => '会場住所(〒なし)', 3 => $b['会場'] ?? '']);
            $set(14, [0 => '備考', 3 => $b['備考'] ?? '']);
            $set(15, [0 => 'NO', 1 => '名前', 4 => 'P']);
            foreach (array_values($b['members'] ?? []) as $i => [$name, $role]) {
                $set(16 + $i, [0 => (string) ($i + 1), 1 => $name, 4 => $role]);
            }
            if (! empty($b['id'])) {
                $rows[99][0] = 'ECS案件ID（自動・編集しないでください）';
                $set(99, [0 => $b['id']]);
            }
        }

        return $rows;
    }

    private function send(array $rows, string $tab = '202612'): SheetSync
    {
        $this->postJson('/sheet-sync', ['token' => self::TOKEN, 'tab' => $tab, 'office' => '東京', 'rows' => $rows])->assertOk();

        return SheetSync::where('tab', $tab)->firstOrFail();
    }

    /** ECSの案件（D＝S-001・MC＝S-002）と、表（S-002をOP・S-003をD／S-001はいない）。 */
    private function setUpCase(string $id, string $date, string $sheetDate, string $tab, string $office = '東京'): array
    {
        $me = PersonFactory::new()->create(['id' => 'E-001', 'name' => '取込担当', 'permission' => 'manager',
            'office' => '東京', 'must_onboard' => false]);
        foreach (['S-001' => '池田 裕子', 'S-002' => '佐藤 次郎', 'S-003' => '鈴木 三郎'] as $sid => $name) {
            PersonFactory::new()->create(['id' => $sid, 'name' => $name, 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        }
        Project::create(['id' => $id, 'project_name' => '水合戦', 'content_names' => ['水合戦'], 'client' => 'あり',
            'start_date' => $date, 'start_time' => '15:00', 'office' => $office, 'status' => '調整中', 'required_count' => 3]);
        Assignment::create(['project_id' => $id, 'staff_id' => 'S-001', 'date' => $date, 'role' => 'D', 'status' => '確定']);
        Assignment::create(['project_id' => $id, 'staff_id' => 'S-002', 'date' => $date, 'role' => 'MC', 'status' => '仮']);
        $sync = $this->send($this->sheet([[
            '日程' => $sheetDate, 'コンテンツ' => '水合戦', '顧客' => 'あり', '集合' => '15:00', '運営場所' => '体育館',
            'members' => [['佐藤 次郎', 'OP'], ['鈴木 三郎', 'D']], 'id' => $id,
        ]]), $tab);

        return [$me, $sync];
    }

    private function preview(Person $me, SheetSync $sync): array
    {
        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $sync->id, 'mode' => 'これから', 'office' => '東京'])
            ->assertOk()->json('rows');

        return collect($rows)->firstWhere('name', '水合戦');
    }

    private function import(Person $me, SheetSync $sync): void
    {
        $this->actingAsPerson($me)->post('/past-import', ['sync' => $sync->id, 'mode' => 'これから', 'office' => '東京'])
            ->assertRedirect('/past-import');
    }

    private function roles(string $id): array
    {
        return Assignment::where('project_id', $id)->orderBy('staff_id')->pluck('role', 'staff_id')->all();
    }

    public function test_今日の案件はスタッフを表から入れない_下見と取込が同じ(): void
    {
        [$me, $sync] = $this->setUpCase('P-2026-0500', '2026-12-21', '12月21日(月)', '202612');

        $row = $this->preview($me, $sync);
        $this->assertTrue($row['staffOnly']);
        $this->assertSame('スタッフはECSが正（表からは入れない）', $row['staffOnlyNote']);
        $this->assertSame([], $row['diff']['people']['remove'], '下見で外すと出ている');
        $this->assertSame([], $row['diff']['people']['role'], '下見で役割が変わると出ている');
        $this->assertSame([], $row['diff']['people']['swap'], '下見で入れ替えと出ている');
        $this->assertSame([], $row['diff']['people']['add'], '下見で足すと出ている（2026-12-21 表からは入れない）');

        $this->import($me, $sync);
        $this->assertSame(['S-001' => 'D', 'S-002' => 'MC'], $this->roles('P-2026-0500'));
        $this->assertSame('確定', Assignment::where('staff_id', 'S-001')->value('status'));
        // 案件の欄は今までどおり入る
        $this->assertSame('体育館', Project::find('P-2026-0500')->operation_place);
    }

    public function test_1月31日の東北の案件も表から入れない(): void
    {
        [$me, $sync] = $this->setUpCase('P-2027-0099', '2027-01-31', '1月31日(日)', '202701', '東北');

        $this->assertTrue($this->preview($me, $sync)['staffOnly']);
        $this->import($me, $sync);
        $this->assertSame(['S-001' => 'D', 'S-002' => 'MC'], $this->roles('P-2027-0099'));
    }

    public function test_昨日の案件は今までどおり表に合わせる(): void
    {
        [$me, $sync] = $this->setUpCase('P-2026-0499', '2026-12-20', '12月20日(日)', '202612');

        $row = $this->preview($me, $sync);
        $this->assertFalse($row['staffOnly']);
        // 今までどおり＝Dが入れ替わる（池田→鈴木）と出る
        $this->assertNotSame([], $row['diff']['people']['swap'], '昨日の案件なのに入れ替えが出ない');

        $this->import($me, $sync);
        $roles = $this->roles('P-2026-0499');
        $this->assertArrayNotHasKey('S-001', $roles, '昨日の案件で表にいないDが残った（今までの動きと違う）');
        $this->assertSame('D', $roles['S-003']);
    }

    public function test_範囲の境目(): void
    {
        $f = fn ($o, $d) => \App\Support\EcsMaster::staffOnly($o, $d);
        $this->assertFalse($f('東京', '2026-12-20'));
        $this->assertTrue($f('東京', '2026-12-21'));
        $this->assertTrue($f('東北', '2027-01-31'));
        $this->assertFalse($f('東京', '2027-02-01'));
        $this->assertFalse($f('大阪', '2026-12-25'));
        $this->assertFalse($f('名古屋', '2026-12-25'));
    }
}
