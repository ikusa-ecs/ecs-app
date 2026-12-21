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

    /**
     * ③ 人が押した取込（fill_blanks=1）は「空欄だけ埋める」（2026-12-21 小沼さん決定）の準備：
     *    2/10 の案件＝集合はECSに値あり（変えない）・解散と移動はECSが空（埋まる）・
     *    ECSに 佐藤（FC・確定・備考あり）と 鈴木（表にいない）。表は 池田（D・ECSにいない）と 佐藤（D）。
     */
    private function febFillSetup(): array
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0101', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'client' => '株式会社あり', 'start_date' => '2027-02-10', 'end_time' => null, 'transport' => null]);
        PersonFactory::new()->create(['id' => 'S-001', 'name' => '池田 裕子', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        PersonFactory::new()->create(['id' => 'S-002', 'name' => '佐藤 花子', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        PersonFactory::new()->create(['id' => 'S-003', 'name' => '鈴木 一郎', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        Assignment::create(['project_id' => 'P-2027-0101', 'staff_id' => 'S-002', 'date' => '2027-02-10',
            'role' => 'FC', 'status' => '確定', 'remark' => 'ECSの備考']);
        Assignment::create(['project_id' => 'P-2027-0101', 'staff_id' => 'S-003', 'date' => '2027-02-10',
            'role' => 'FC', 'status' => '仮']);
        $feb = $this->send($this->sheet([
            ['日程' => '2月10日(水)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '集合' => '9:00', '解散' => '18:00',
                '移動' => '電車', 'members' => [['池田裕子', 'D'], ['佐藤花子', 'D']]],
            ['日程' => '2月12日(金)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'なし様', '集合' => '10:00'],
        ]), '202702');

        return [$me, $feb];
    }

    /** ③ 下見：ECSにある案件は「空欄だけ埋める」で、埋まる欄と足す人だけが出る。表にだけある案件は今までどおり外れる。 */
    public function test_人が押した下見は空欄だけ埋めるの差分になる(): void
    {
        [$me, $feb] = $this->febFillSetup();

        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview',
            ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京', 'fill_blanks' => '1'])->assertOk()->json('rows');

        $this->assertTrue($rows[0]['ecsMaster']);
        $this->assertTrue($rows[0]['ecsFill'], 'ECSにある2月の案件が「空欄だけ埋める」になっていない');
        $this->assertFalse($rows[0]['skip'], '空欄だけ埋める案件がはじめから外れている');
        $this->assertSame('changed', $rows[0]['diff']['kind']);
        $labels = array_column($rows[0]['diff']['changes'], 'label');
        $this->assertContains(\App\Support\ProjectFieldLabels::label('end_time'), $labels, '空の解散時間が埋まると出ていない');
        $this->assertContains(\App\Support\ProjectFieldLabels::label('transport'), $labels, '空の移動が埋まると出ていない');
        $this->assertNotContains(\App\Support\ProjectFieldLabels::label('start_time'), $labels, 'ECSに値のある集合時間まで変わると出た');
        $this->assertCount(1, $rows[0]['diff']['people']['add'], '足す人は池田さんだけのはず');
        $this->assertStringContainsString('池田', $rows[0]['diff']['people']['add'][0]);
        $this->assertSame([], $rows[0]['diff']['people']['remove'], '外れる人が出た');
        $this->assertSame([], $rows[0]['diff']['people']['role'], '役割が変わる人が出た');

        // 表にだけある案件は今までどおり（作らない・チェックできない）。
        $this->assertTrue($rows[1]['ecsMaster']);
        $this->assertFalse($rows[1]['ecsFill']);
        $this->assertTrue($rows[1]['skip']);
    }

    /** ③ 取込：空欄だけ埋まる・値のある欄はそのまま・だれも外さず役割も備考も変えない・新しい案件は作らない。下見と同じ結果。 */
    public function test_人が押した取込は空欄だけ埋めて人は足すだけ(): void
    {
        [$me, $feb] = $this->febFillSetup();

        $this->actingAsPerson($me)->post('/past-import',
            ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京', 'fill_blanks' => '1'])
            ->assertRedirect('/past-import')
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2月1日以降の案件1件は取り込みませんでした'));

        $p = Project::find('P-2027-0101');
        $this->assertSame('15:00', $p->start_time, 'ECSに値のある集合時間が表で上書きされた');
        $this->assertSame('18:00', $p->end_time, '空だった解散時間が埋まっていない');
        $this->assertSame('電車', $p->transport, '空だった移動が埋まっていない');
        $this->assertSame('調整中', $p->status, '状態が変わった');
        $this->assertSame(1, Project::count(), '表にだけある2月の案件が作られた');

        $a = Assignment::where('project_id', 'P-2027-0101')->get()->keyBy('staff_id');
        $this->assertCount(3, $a, '人が外れた／足されていない');
        $this->assertSame('D', $a['S-001']->role, 'ECSにいなかった池田さんが足されていない');
        $this->assertSame('FC', $a['S-002']->role, 'ECSにいる人の役割が表で変わった');
        $this->assertSame('確定', $a['S-002']->status);
        $this->assertSame('ECSの備考', $a['S-002']->remark);
        $this->assertTrue($a->has('S-003'), '表にいない人がECSから外された');

        // 取り込んだあとに下見し直すと、もう何も変わらない（＝下見と取込が同じ決まり）。
        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview',
            ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京', 'fill_blanks' => '1'])->assertOk()->json('rows');
        $this->assertSame('same', $rows[0]['diff']['kind'], '取り込んだのに、まだ差分が出る＝下見と取込がずれている');
    }

    /** ③ 毎朝の自動取込（fill_blanks を送らない）は今までどおり何も入れない。 */
    public function test_毎朝の自動取込は空欄も埋めない(): void
    {
        [$me, $feb] = $this->febFillSetup();

        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京'])
            ->assertOk()->json('rows');
        $this->assertFalse($rows[0]['ecsFill']);
        $this->assertTrue($rows[0]['skip']);

        $this->actingAsPerson($me)->post('/past-import', ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京'])
            ->assertRedirect('/past-import')
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2月1日以降の案件2件は取り込みませんでした'));
        $this->assertNull(Project::find('P-2027-0101')->end_time, '自動取込で空欄が埋まった');
        $this->assertSame(2, Assignment::where('project_id', 'P-2027-0101')->count(), '自動取込で人が足された');
    }

    /** ③ ECSの運営人数が「仮」：表に人数があれば入れて仮を外す／表が空欄なら仮のまま（2026-12-21 小沼さん）。 */
    public function test_仮の人数は表の人数で埋まり空欄なら仮のまま(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0201', 'project_name' => '水合戦', 'content_names' => ['水合戦'],
            'client' => '株式会社あり', 'start_date' => '2027-02-10', 'required_count' => 5, 'count_tentative' => true]);
        $this->project(['id' => 'P-2027-0202', 'project_name' => 'ジャンサバ', 'content_names' => ['ジャンサバ'],
            'client' => '株式会社なし', 'start_date' => '2027-02-12', 'required_count' => 4, 'count_tentative' => true]);
        $feb = $this->send($this->sheet([
            ['日程' => '2月10日(水)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '運営人数' => '3名'],
            ['日程' => '2月12日(金)', 'コンテンツ' => 'ジャンサバ', '顧客' => 'なし様', '運営人数' => ''],
        ]), '202702');

        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview',
            ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京', 'fill_blanks' => '1'])->assertOk()->json('rows');
        $this->assertSame('changed', $rows[0]['diff']['kind']);
        $this->assertContains(\App\Support\ProjectFieldLabels::label('required_count'), array_column($rows[0]['diff']['changes'], 'label'));
        $this->assertNotContains(\App\Support\ProjectFieldLabels::label('required_count'), array_column($rows[1]['diff']['changes'], 'label'),
            '表が空欄なのに仮の人数が変わると出た');

        $this->actingAsPerson($me)->post('/past-import',
            ['sync' => $feb->id, 'mode' => 'future', 'office' => '東京', 'fill_blanks' => '1'])->assertRedirect('/past-import');

        $a = Project::find('P-2027-0201');
        $this->assertSame(3, (int) $a->required_count, '表の人数で仮の人数が埋まっていない');
        $this->assertFalse((bool) $a->count_tentative, '表の人数が入ったのに仮のまま');
        $b = Project::find('P-2027-0202');
        $this->assertSame(4, (int) $b->required_count, '表が空欄なのに人数が変わった');
        $this->assertTrue((bool) $b->count_tentative, '表が空欄なのに仮が外れた');
    }

    /** ③ 空欄だけ埋めるの絞り方（正本 EcsMaster::fillBlanks）。 */
    public function test_空欄の判定と絞り方(): void
    {
        $this->assertTrue(\App\Support\EcsMaster::isBlank(null));
        $this->assertTrue(\App\Support\EcsMaster::isBlank(' 　'));
        $this->assertTrue(\App\Support\EcsMaster::isBlank([]));
        $this->assertFalse(\App\Support\EcsMaster::isBlank(false));
        $this->assertFalse(\App\Support\EcsMaster::isBlank(0));

        $p = new Project(['start_time' => '15:00', 'end_time' => '', 'note' => null, 'required_count' => null, 'is_cancelled' => false]);
        $out = \App\Support\EcsMaster::fillBlanks($p, [
            'start_time' => '9:00', 'end_time' => '18:00', 'note' => '', 'is_cancelled' => true,
            'required_count' => 3, 'count_tentative' => true, 'status' => '確定', 'project_name' => '別名',
        ]);
        $this->assertSame(['end_time' => '18:00'], $out, '空のECS欄に表の値があるところだけのはず（仮の人数・キャンセル・状態・名前は入れない）');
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
