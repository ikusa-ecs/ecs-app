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
 * 「ECSが正」（2026-12-16 小沼さん決定）。
 *
 *  ① 東京の 2027-02-01 以降の案件は、アサイン表から何も入れない（下見で ecsMaster・はじめから外す／取込でも入れない）。
 *     1月の案件は今までどおり入る。
 *  ② 移動車両はECSの値を表に書き戻す（GET /past-import/ecs-to-sheet）。ECSが空・同じなら出さない。
 */
class EcsMasterTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-0123456789abcdef';

    private const A = 13;

    private const W = 10;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 09:00:00');
        config(['ecs.sheet_sync_token' => self::TOKEN]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function manager(): Person
    {
        return PersonFactory::new()->create([
            'id' => 'E-001', 'name' => '取込担当', 'permission' => 'manager',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    /** @param  list<array<string, mixed>>  $blocks */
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
            $set(7, [0 => '顧客名（代理店名）', 3 => $b['顧客'] ?? '']);
            $set(9, [0 => '集合/解散/拘束時間', 3 => $b['集合'] ?? '', 5 => $b['解散'] ?? '']);
            $set(12, [0 => '運営人数 / 形式', 3 => $b['運営人数'] ?? '2名']);
            $set(13, [0 => '移動方法', 3 => $b['移動'] ?? '']);
            $set(14, [0 => '備考', 3 => '']);
            $set(15, [0 => 'NO', 1 => '名前', 4 => 'P']);
            foreach (array_values($b['members'] ?? []) as $i => [$name, $role]) {
                $set(16 + $i, [0 => (string) ($i + 1), 1 => $name, 4 => $role]);
            }
        }

        return $rows;
    }

    private function send(array $rows, string $tab): SheetSync
    {
        $this->postJson('/sheet-sync', ['token' => self::TOKEN, 'tab' => $tab, 'office' => '東京', 'rows' => $rows])->assertOk();

        return SheetSync::where('tab', $tab)->firstOrFail();
    }

    private function project(array $attrs): Project
    {
        return Project::create($attrs + [
            'start_time' => '15:00', 'end_time' => '20:00', 'office' => '東京',
            'status' => '調整中', 'required_count' => 2,
        ]);
    }

    /** ① 2月の案件は下見で「ECSが正」・はじめから外す。1月は今までどおり。 */
    public function test_2月以降は下見でECSが正になり外れる(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0101', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'client' => '株式会社あり', 'start_date' => '2027-02-10']);
        $feb = $this->send($this->sheet([
            ['日程' => '2月10日(水)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '集合' => '9:00'],
            ['日程' => '2月12日(金)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'なし様', '集合' => '10:00'],
        ]), '202702');
        $jan = $this->send($this->sheet([['日程' => '1月20日(水)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'いち様']]), '202701');

        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $feb->id, 'mode' => 'future'])
            ->assertOk()->json('rows');
        $this->assertCount(2, $rows);
        foreach ($rows as $r) {
            $this->assertTrue($r['ecsMaster'], '2月の案件が「ECSが正」になっていない：'.$r['name']);
            $this->assertTrue($r['skip'], '2月の案件がはじめから外れていない：'.$r['name']);
        }

        $janRows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $jan->id, 'mode' => 'future'])
            ->assertOk()->json('rows');
        $this->assertFalse($janRows[0]['ecsMaster'], '1月の案件まで「ECSが正」になっている');
        $this->assertFalse($janRows[0]['skip']);
    }

    /** ① 取込でも2月の案件は入れない（すでにある案件も上書きしない・新しい案件も作らない）。1月は入る。 */
    public function test_2月以降は取込でも入れない(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0101', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'client' => '株式会社あり', 'start_date' => '2027-02-10']);
        PersonFactory::new()->create(['id' => 'S-001', 'name' => '池田 裕子', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        $feb = $this->send($this->sheet([
            ['日程' => '2月10日(水)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '集合' => '9:00', 'members' => [['池田裕子', 'D']]],
            ['日程' => '2月12日(金)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'なし様', '集合' => '10:00'],
        ]), '202702');

        // 画面を通さずに送っても（skip の印なし）入れない＝サーバーが止める。
        $this->actingAsPerson($me)->post('/past-import', ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京'])
            ->assertRedirect('/past-import')
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2月1日以降の案件2件は取り込みませんでした'));

        $this->assertSame('15:00', Project::find('P-2027-0101')->start_time, 'ECSの集合時間が表で上書きされた');
        $this->assertSame(0, Assignment::where('project_id', 'P-2027-0101')->count(), '表のスタッフが入った');
        $this->assertSame(1, Project::count(), '表にだけある2月の案件が作られた');

        $jan = $this->send($this->sheet([['日程' => '1月20日(水)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'いち様']]), '202701');
        $this->actingAsPerson($me)->post('/past-import', ['sync' => $jan->id, 'mode' => 'future', 'office' => '東京'])
            ->assertRedirect('/past-import');
        $this->assertSame(2, Project::count(), '1月の案件が入らなくなった');
    }

    /** ② 移動車両：ECSの値が表と違うときだけ、書き戻す欄として出す。 */
    public function test_移動車両はECSの値を表へ(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2026-1001', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'client' => '株式会社あり', 'start_date' => '2026-12-20', 'transport' => 'IKUSAカー1号']);
        $this->project(['id' => 'P-2026-1002', 'project_name' => 'ジャンサバ', 'content_names' => ['ジャンサバ'],
            'client' => '株式会社いち', 'start_date' => '2026-12-21', 'transport' => 'サンワ1号']);
        $this->project(['id' => 'P-2026-1003', 'project_name' => '謎パ', 'content_names' => ['謎パ'],
            'client' => '株式会社に', 'start_date' => '2026-12-22', 'transport' => '']);
        $this->send($this->sheet([
            ['日程' => '12月20日(日)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '移動' => 'IKUSAカー'],
            ['日程' => '12月21日(月)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'いち様', '移動' => 'サンワ 1号'],
            ['日程' => '12月22日(火)', 'コンテンツ' => '謎パ', '顧客' => 'に様', '移動' => '電車'],
        ]), '202612');

        $res = $this->actingAsPerson($me)->getJson('/past-import/ecs-to-sheet?office=東京&from=2026-12&to=2027-01')
            ->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertSame(['2027-01'], $res['missing']);
        $items = $res['months']['2026-12']['items'];
        // 1002＝空白のちがいだけ（同じ）／1003＝ECSが空＝表を消さない。どちらも出さない。
        $this->assertSame(['P-2026-1001'], array_column($items, 'id'));
        $this->assertSame('IKUSAカー', $items[0]['sheet']);
        $this->assertSame('IKUSAカー1号', $items[0]['ecs']);
        $this->assertSame(self::A, $items[0]['col']);
        $this->assertSame('移動方法', $items[0]['field']);
    }
}
