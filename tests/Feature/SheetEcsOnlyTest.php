<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\SheetSync;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 「ECSにあるのにアサイン表に無い案件」の窓口（GET /past-import/ecs-only・2026-12-07 小沼さん）。
 *
 * 【なぜ要るか】毎朝の差分は「表→ECS」の向きだけ。ECSで先に登録した案件が表に書かれないままになる。
 *   朝チェックがこの窓口を読んで、表の空き箱に書き込む。
 *
 * 【守りたいこと】
 *  ① 表にある案件（下見と同じつなぎ方でつながる案件）は出さない＝二重に書かない
 *  ② 名前違いで表にあるかもしれない案件（同じ日・同じ顧客）は items ではなく similar に回す
 *  ③ 書いたものを翌朝取り込んでも差分が出ない（備考の「ECSから作成」は外して比べる）
 */
class SheetEcsOnlyTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-token-0123456789abcdef';

    private const A = 13;   // 1件目のブロックの左端の列

    private const W = 10;   // 1ブロックの横幅

    protected function setUp(): void
    {
        parent::setUp();
        // 「今日以降」を決め打ちにする（テストを走らせる日で結果が変わらないように）。
        Carbon::setTestNow('2026-12-07 09:00:00');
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

    /**
     * 月ごとのアサイン表（1案件＝横1ブロック）。100行目まで作る。
     *
     * @param  list<array<string, mixed>>  $blocks  1ブロック＝['日程','コンテンツ','顧客',…,'members'=>[[名前,P]],'id'=>100行目]
     */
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

    private function send(array $rows, string $tab = '202701'): SheetSync
    {
        $this->postJson('/sheet-sync', ['token' => self::TOKEN, 'tab' => $tab, 'office' => '東京', 'rows' => $rows])->assertOk();

        return SheetSync::where('tab', $tab)->firstOrFail();
    }

    private function project(array $attrs): Project
    {
        return Project::create($attrs + [
            'start_date' => '2027-01-13', 'start_time' => '15:00', 'office' => '東京',
            'status' => '調整中', 'required_count' => 2,
        ]);
    }

    private function ecsOnly(Person $me, string $query = 'office=東京&from=2027-01&to=2027-02'): array
    {
        return $this->actingAsPerson($me)->getJson('/past-import/ecs-only?'.$query)->assertOk()->json();
    }

    /** 表にある案件は出ない／無い案件は fields・members つきで出る／タブが無い月は missing。 */
    public function test_表に無い案件だけが中身つきで出る(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0001', 'project_name' => '水合戦', 'content_names' => ['水合戦'], 'client' => '株式会社あり']);
        $this->project(['id' => 'P-2027-0016', 'project_name' => 'ジャンサバ', 'content_names' => ['ジャンサバ'],
            'client' => '株式会社なし', 'end_time' => '23:00', 'required_count' => 2, 'guest_count' => 400,
            'scale' => '小型', 'sales_owners' => ['営業太郎'], 'operation_place' => '現地', 'note' => '駐車場あり']);
        PersonFactory::new()->create(['id' => 'S-001', 'name' => '池田 裕子', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        Assignment::create(['project_id' => 'P-2027-0016', 'staff_id' => 'S-001', 'date' => '2027-01-13', 'role' => 'D', 'status' => '仮']);

        $this->send($this->sheet([['日程' => '1月13日(水)', 'コンテンツ' => '水合戦', '顧客' => 'あり様', '集合' => '15:00']]));

        $res = $this->ecsOnly($me);
        $this->assertTrue($res['ok']);
        $this->assertSame(['2027-02'], $res['missing'], 'タブの無い月を知らせていない');
        $items = $res['months']['2027-01']['items'];
        $this->assertSame(['P-2027-0016'], array_column($items, 'id'), '表にある案件が出ている／無い案件が出ていない');

        $f = $items[0]['fields'];
        $this->assertSame('2027/01/13', $f['日程']);
        $this->assertSame('ジャンサバ', $f['コンテンツ']);
        $this->assertSame('15:00', $f['集合']);
        $this->assertSame('23:00', $f['解散']);
        $this->assertSame('8:00', $f['拘束']);
        $this->assertSame('400名', $f['人数']);
        $this->assertSame('2名', $f['運営人数']);
        $this->assertSame('ECSから作成／駐車場あり', $f['備考']);
        // 氏名は名簿の名前そのまま（取込の照合がいちばん確実に当たる書き方）。
        $this->assertSame([['name' => Person::find('S-001')->name, 'role' => 'D']], $items[0]['members']);
        $this->assertSame('202701', $res['months']['2027-01']['tab']);
    }

    /** キャンセル・他拠点・巻き取られた案件・過去日は出ない。 */
    public function test_キャンセル他拠点巻き取り過去日は出ない(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0002', 'project_name' => 'A', 'client' => 'a', 'is_cancelled' => true]);
        $this->project(['id' => 'P-2027-0003', 'project_name' => 'B', 'client' => 'b', 'office' => '名古屋']);
        $this->project(['id' => 'P-2027-0004', 'project_name' => 'C', 'client' => 'c']);
        ProjectShare::create(['project_id' => 'P-2027-0004', 'office' => '名古屋', 'kind' => '巻き取り']);
        $this->project(['id' => 'P-2026-0900', 'project_name' => 'D', 'client' => 'd', 'start_date' => '2026-12-01']);
        $this->project(['id' => 'P-2027-0005', 'project_name' => 'E', 'client' => 'e']);

        $this->send($this->sheet([['日程' => '12月20日(日)', 'コンテンツ' => '別件', '顧客' => 'zz']]), '202612');
        $this->send($this->sheet([['日程' => '1月20日(水)', 'コンテンツ' => '別件', '顧客' => 'zz']]));

        $res = $this->ecsOnly($me, 'office=東京&from=2026-12&to=2027-01');
        $this->assertSame([], $res['months']['2026-12']['items'], '過去日の案件が出ている');
        $this->assertSame(['P-2027-0005'], array_column($res['months']['2027-01']['items'], 'id'));
    }

    /** 同じ日に同じ顧客のブロックがある（名前違いの同じ案件かもしれない）＝similar に回す。 */
    public function test_同じ日同じ顧客はsimilarに回る(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0010', 'project_name' => 'ARENA場所貸し(用途記入)',
            'content_names' => ['ARENA場所貸し(用途記入)'], 'client' => '株式会社IKUSA']);

        $this->send($this->sheet([
            ['日程' => '1月13日(水)', 'コンテンツ' => '別の案件', '顧客' => 'ほか'],
            ['日程' => '1月13日(水)', 'コンテンツ' => 'ARENA貸し出し', '顧客' => 'IKUSA様'],
        ]));

        $m = $this->ecsOnly($me)['months']['2027-01'];
        $this->assertSame([], $m['items'], '名前違いの案件を「表に無い」として出している（二重に書かれる）');
        $this->assertSame('P-2027-0010', $m['similar'][0]['id']);
        $this->assertSame(self::A + self::W, $m['similar'][0]['col'], 'どのブロックが似ているか（列）が違う');
    }

    /** 表に書いたもの（備考の頭に「ECSから作成」）を取り込んでも差分が出ない。ECSの備考に印も入らない。 */
    public function test_ECSから作成の備考を取り込んでも差分が出ない(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0016', 'project_name' => 'ジャンサバ', 'content_names' => ['ジャンサバ'],
            'client' => '株式会社テスト', 'end_time' => '23:00', 'required_count' => 2, 'guest_count' => 400,
            'scale' => '小型', 'sales_owners' => ['営業太郎'], 'operation_place' => '現地',
            'location' => '東京都千代田区1-1', 'note' => '駐車場あり']);
        PersonFactory::new()->create(['id' => 'S-001', 'name' => '池田 裕子', 'role' => 'staff', 'permission' => 'staff', 'office' => '東京']);
        Assignment::create(['project_id' => 'P-2027-0016', 'staff_id' => 'S-001', 'date' => '2027-01-13', 'role' => 'D', 'status' => '仮']);

        // まだ表に無い（別の日の案件だけ）。
        $this->send($this->sheet([['日程' => '1月20日(水)', 'コンテンツ' => '別件', '顧客' => 'zz']]));
        $item = $this->ecsOnly($me)['months']['2027-01']['items'][0];
        $f = $item['fields'];

        // 朝チェックが表の空き箱に書いた、の再現（窓口が返した値をそのまま置く）。
        $sync = $this->send($this->sheet([
            ['日程' => '1月20日(水)', 'コンテンツ' => '別件', '顧客' => 'zz'],
            ['日程' => $f['日程'], 'コンテンツ' => $f['コンテンツ'], '案件規模' => $f['案件規模'], '営業担当' => $f['営業担当'],
                '顧客' => $f['顧客名(代理店名)'], '運営場所' => $f['運営場所'], '集合' => $f['集合'], '解散' => $f['解散'],
                '拘束' => $f['拘束'], '入場' => $f['入場'], '開始' => $f['開始'], '終了' => $f['終了'], '人数' => $f['人数'],
                'チーム数' => $f['チーム数'], '運営人数' => $f['運営人数'], '会場' => $f['会場住所(〒なし)'], '備考' => $f['備考'],
                'members' => array_map(fn ($m) => [$m['name'], $m['role']], $item['members'])],
        ]));

        // ① もう「表に無い」には出ない。
        $this->assertSame([], $this->ecsOnly($me)['months']['2027-01']['items'], '書いたのに、まだ表に無いと言っている');

        // ② 下見で「変化なし」。
        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $sync->id, 'mode' => 'これから'])
            ->assertOk()->json('rows');
        $row = collect($rows)->firstWhere('name', 'ジャンサバ');
        $this->assertNotNull($row);
        $this->assertSame('same', $row['diff']['kind'],
            '書いたものを取り込むと差分が出る：'.json_encode($row['diff'], JSON_UNESCAPED_UNICODE));

        // ③ 取り込んでも、ECSの備考に「ECSから作成」は入らない。
        $this->actingAsPerson($me)->post('/past-import', ['sync' => $sync->id, 'mode' => 'これから'])->assertRedirect('/past-import');
        $this->assertSame('駐車場あり', Project::find('P-2027-0016')->note);
        $this->assertSame(1, Project::where('project_name', 'ジャンサバ')->count(), '同じ案件が増えた');
    }

    /**
     * 表の備考の「【ECSにいない人】…」の行（ECSで外した人をGASが備考に移したもの・2026-12-21 小沼さん）は、
     * 下見で差分に出ない・取り込んでもECSの備考に入らない。
     */
    public function test_ECSにいない人の行は差分に出ず備考にも入らない(): void
    {
        $me = $this->manager();
        $this->project(['id' => 'P-2027-0016', 'project_name' => 'ジャンサバ', 'client' => 'てすと',
            'end_time' => '23:00', 'note' => '駐車場あり']);
        $f = \App\Http\Controllers\PastProjectImportController::sheetFieldsFor(Project::find('P-2027-0016'));
        $sync = $this->send($this->sheet([
            ['日程' => $f['日程'], 'コンテンツ' => $f['コンテンツ'], '顧客' => $f['顧客名(代理店名)'], '集合' => $f['集合'],
                '解散' => $f['解散'], '拘束' => $f['拘束'], '運営人数' => $f['運営人数'], 'id' => 'P-2027-0016',
                '備考' => $f['備考']."\n【ECSにいない人】山田 太郎・佐藤 花子"],
        ]));

        $rows = $this->actingAsPerson($me)->postJson('/past-import/preview', ['sync' => $sync->id, 'mode' => 'これから'])
            ->assertOk()->json('rows');
        $row = collect($rows)->firstWhere('name', 'ジャンサバ');
        $this->assertNotNull($row);
        $this->assertSame('same', $row['diff']['kind'], json_encode($row['diff'], JSON_UNESCAPED_UNICODE));

        $this->actingAsPerson($me)->post('/past-import', ['sync' => $sync->id, 'mode' => 'これから'])->assertRedirect('/past-import');
        $this->assertSame('駐車場あり', Project::find('P-2027-0016')->note);
    }

    /** 一般社員は開けない（下見と同じ門＝管理者以上）。 */
    public function test_一般社員は開けない(): void
    {
        $employee = PersonFactory::new()->create(['id' => 'E-050', 'name' => '一般社員',
            'permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($employee)->getJson('/past-import/ecs-only?office=東京')->assertForbidden();
    }
}
