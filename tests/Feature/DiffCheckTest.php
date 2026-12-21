<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Models\Setting;
use App\Models\SheetSync;
use App\Support\SheetDiffCheck;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 差分チェック（/diff-check・2026-12-17 小沼さん）。
 *
 * 分け方は小沼さんのPCのスクリプト（朝チェック_分類.php）と同じであること、
 * チェック → 取込の組み立て、門（管理者以上）、拠点の取り違えをしないこと、を見張る。
 */
class DiffCheckTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-12-17';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::TODAY.' 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(string $perm, string $office = '東京', string $id = 'E-001'): Person
    {
        return PersonFactory::new()->create([
            'id' => $id, 'name' => '担当'.$perm, 'permission' => $perm,
            'office' => $office, 'must_onboard' => false,
        ]);
    }

    /** 分ける前の1件（itemsFromPreview の形）。 */
    private function item(array $over = []): array
    {
        return $over + [
            'kind' => 'changed', 'sync' => 1, 'period' => '2027-01', 'index' => 0,
            'date' => '2027-01-20', 'name' => '水合戦（株式会社テスト）',
            'fields' => [], 'staffs' => [], 'remarks' => [],
            'remembered' => false, 'bell' => false, 'ecsMaster' => false, 'doubt' => [], 'errors' => [],
        ];
    }

    private function field(string $label, string $old, string $new): array
    {
        return ['label' => $label, 'old' => $old, 'new' => $new];
    }

    // ── 分け方（朝チェック_分類.php と同じ） ──

    public function test_先の案件で運営人数だけ変わったらA(): void
    {
        $g = SheetDiffCheck::groupOf($this->item(['fields' => [$this->field('運営人数', '5', '6')]]), self::TODAY);
        $this->assertSame('A', $g);
    }

    public function test_7日以内の案件はB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item([
            'date' => '2026-12-22', 'fields' => [$this->field('運営人数', '5', '6')],
        ]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_スタッフが変わったらB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item([
            'fields' => [$this->field('運営人数', '5', '6')], 'staffs' => ['＋山田 太郎（スタッフ）'],
        ]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_数字が3倍以上跳んだらB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item(['fields' => [$this->field('運営人数', '5', '15')]]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_キャンセルの項目は前が空でもB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item(['fields' => [$this->field('キャンセル', '（空）', 'キャンセル')]]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_前が空の項目と音響機材はA(): void
    {
        $g = SheetDiffCheck::groupOf($this->item(['fields' => [
            $this->field('会場', '（空）', '東京ドーム'), $this->field('音響機材', 'あり', 'なし'),
        ]]), self::TODAY);
        $this->assertSame('A', $g);
    }

    public function test_怪しい印があればAにせずB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item([
            'fields' => [$this->field('運営人数', '5', '6')], 'doubt' => ['似た案件がECSにある'],
        ]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_前に外したあと変わった案件はB(): void
    {
        $g = SheetDiffCheck::groupOf($this->item(['fields' => [$this->field('運営人数', '5', '6')], 'bell' => true]), self::TODAY);
        $this->assertSame('B', $g);
    }

    public function test_過ぎた案件の備考だけの変更は出さない_これからならA(): void
    {
        $past = $this->item(['date' => '2026-12-01', 'remarks' => ['遅れて来る']]);
        $this->assertNull(SheetDiffCheck::groupOf($past, self::TODAY));

        $future = $this->item(['date' => '2026-12-18', 'remarks' => ['遅れて来る']]);
        $this->assertSame('A', SheetDiffCheck::groupOf($future, self::TODAY), '備考だけならこれからの案件は7日以内でもA');
    }

    public function test_新規はC_読めないはD_ECSが正はF_外したものは最後の1行(): void
    {
        $groups = SheetDiffCheck::classify([
            $this->item(['kind' => 'new', 'date' => '2027-01-25', 'index' => 1]),
            $this->item(['kind' => 'other', 'index' => 2, 'errors' => ['日程が読めません']]),
            $this->item(['kind' => 'new', 'ecsMaster' => true, 'index' => 3, 'date' => '2027-02-05']),
            $this->item(['remembered' => true, 'index' => 4, 'fields' => [$this->field('運営人数', '5', '6')]]),
            $this->item(['index' => 5, 'date' => '2027-01-10', 'fields' => [$this->field('運営人数', '5', '6')]]),
            $this->item(['index' => 6, 'date' => '2027-01-05', 'fields' => [$this->field('運営人数', '5', '6')]]),
        ], self::TODAY, '東京');

        $this->assertSame([1], array_column($groups['C'], 'index'));
        $this->assertSame([2], array_column($groups['D'], 'index'));
        $this->assertSame([3], array_column($groups['F'], 'index'));
        $this->assertSame([4], array_column($groups['E'], 'index'));
        $this->assertSame([6, 5], array_column($groups['A'], 'index'), '区分の中は日付の早い順');
    }

    /** ECSが正の日の「空欄だけ埋める」（2026-12-21）：Aにはせず必ずB。表にだけある案件は今までどおりF。 */
    public function test_ECSが正の空欄だけ埋めるはB(): void
    {
        $rows = [
            ['index' => 0, 'date' => '2027-02-10', 'name' => '水合戦', 'client' => 'あり', 'ecsMaster' => true, 'ecsFill' => true,
                'diff' => ['kind' => 'changed', 'changes' => [['label' => '会場', 'was' => '', 'now' => '東京ドーム']], 'people' => []]],
            ['index' => 1, 'date' => '2027-02-11', 'name' => '謎', 'client' => 'い', 'ecsMaster' => true, 'ecsFill' => true,
                'diff' => ['kind' => 'same', 'changes' => [], 'people' => []]],
            ['index' => 2, 'date' => '2027-02-12', 'name' => 'ジャンサバ', 'client' => 'なし', 'ecsMaster' => true, 'ecsFill' => false,
                'diff' => ['kind' => 'new', 'changes' => [], 'people' => []]],
        ];
        $items = SheetDiffCheck::itemsFromPreview($rows, 1, '2027-02');
        $this->assertSame([0, 2], array_column($items, 'index'), '変わらない（same）ものは出さない');
        $groups = SheetDiffCheck::classify($items, self::TODAY, '東京');
        $this->assertSame([0], array_column($groups['B'], 'index'), '前が空の項目だけでもAにしない');
        $this->assertSame([], $groups['A']);
        $this->assertSame([2], array_column($groups['F'], 'index'));
    }

    public function test_大阪ではDを出さない(): void
    {
        $groups = SheetDiffCheck::classify([$this->item(['kind' => 'other', 'errors' => ['x']])], self::TODAY, '大阪');
        $this->assertSame([], $groups['D']);
    }

    public function test_下見の行から要約を作る_他の拠点と空の列は出さない(): void
    {
        $rows = [
            ['index' => 0, 'date' => '2027-01-20', 'name' => '水合戦', 'client' => '株式会社テスト', 'people' => 0, 'errors' => [],
                'diff' => ['kind' => 'changed', 'changes' => [['label' => '運営人数', 'was' => '5', 'now' => '6']],
                    'people' => ['add' => ['山田（スタッフ）'], 'remove' => [], 'role' => [], 'swap' => [], 'remark' => []]]],
            ['index' => 1, 'date' => '', 'name' => '', 'client' => '', 'people' => 0, 'errors' => ['日程が読めません']],
            ['index' => 2, 'date' => '2027-01-21', 'name' => 'x', 'client' => 'y', 'otherOffice' => ['kind' => 'other'], 'errors' => [],
                'diff' => ['kind' => 'new']],
            ['index' => 3, 'date' => '2027-01-22', 'name' => 'z', 'client' => '', 'cancelled' => true, 'errors' => [], 'diff' => ['kind' => 'new']],
            ['index' => 4, 'date' => '2027-01-23', 'name' => 'z', 'client' => '', 'errors' => [], 'diff' => ['kind' => 'same']],
        ];
        $items = SheetDiffCheck::itemsFromPreview($rows, 9, '2027-01');

        $this->assertCount(1, $items);
        $this->assertSame('水合戦（株式会社テスト）', $items[0]['name']);
        $this->assertSame([['label' => '運営人数', 'old' => '5', 'new' => '6']], $items[0]['fields']);
        $this->assertSame(['＋山田（スタッフ）'], $items[0]['staffs']);
    }

    // ── チェック → 取込の組み立て ──

    public function test_まるごと_項目だけ_チェックなしはskip(): void
    {
        $edits = SheetDiffCheck::editsFor([0, 1, 2, 3, 4], [
            0 => ['all' => true, 'fields' => ['運営人数']],
            1 => ['all' => false, 'fields' => ['運営人数', 'メンバーの備考']],
            3 => ['all' => false, 'fields' => ['（新しく入る）']],
        ]);

        $this->assertArrayNotHasKey(0, $edits, 'まるごと＝何も書かない');
        $this->assertSame(['only' => ['運営人数', 'スタッフ']], $edits[1], '備考はスタッフと一緒に入る');
        $this->assertSame(['skip' => true], $edits[2]);
        $this->assertArrayNotHasKey(3, $edits, '新しく入る案件はまるごと');
        $this->assertSame(['skip' => true], $edits[4]);
    }

    /** 下見・取込の代わり（中身を見張るため）。 */
    private function fakeService(array $rowsBySync): object
    {
        $fake = new class($rowsBySync) extends SheetDiffCheck
        {
            public array $imports = [];

            public function __construct(private array $rowsBySync) {}

            public function preview(SheetSync $sync): array
            {
                return ['ok' => true, 'rows' => $this->rowsBySync[$sync->id] ?? []];
            }

            public function import(SheetSync $sync, array $edits): array
            {
                $this->imports[] = ['sync' => $sync->id, 'office' => $sync->office, 'edits' => $edits];

                return ['error' => null, 'status' => '取り込みました'];
            }
        };
        $this->app->instance(SheetDiffCheck::class, $fake);

        return $fake;
    }

    private function sync(string $office, string $period): SheetSync
    {
        return SheetSync::create([
            'source' => 'gas', 'tab' => str_replace('-', '', $period), 'period' => $period, 'office' => $office,
            'rows' => [['x']], 'received_at' => Carbon::now(), 'changed_at' => Carbon::now(),
        ]);
    }

    private function pvRow(int $i, string $date, string $name): array
    {
        return ['index' => $i, 'date' => $date, 'name' => $name, 'client' => 'C', 'errors' => [],
            'diff' => ['kind' => 'changed', 'changes' => [['label' => '運営人数', 'was' => '5', 'now' => '6']], 'people' => []]];
    }

    public function test_チェックした月だけ取込を呼び_チェックなしの行はskip(): void
    {
        $me = $this->person('manager');
        $jan = $this->sync('東京', '2027-01');
        $feb = $this->sync('東京', '2027-02');
        $fake = $this->fakeService([
            $jan->id => [$this->pvRow(0, '2027-01-20', 'A'), $this->pvRow(1, '2027-01-21', 'B')],
            $feb->id => [$this->pvRow(0, '2027-02-20', 'Z')],
        ]);

        $picks = [
            ['sync' => $jan->id, 'index' => 1, 'date' => '2027-01-21', 'name' => 'B（C）',
                'stamp' => SheetDiffCheck::stampOf($jan), 'all' => false, 'fields' => ['運営人数']],
        ];
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '東京', 'picks' => json_encode($picks)])
            ->assertRedirect('/diff-check?office='.urlencode('東京'));

        $this->assertCount(1, $fake->imports, 'チェックの無い月（2月）は呼ばない');
        $this->assertSame($jan->id, $fake->imports[0]['sync']);
        $this->assertSame([0 => ['skip' => true], 1 => ['only' => ['運営人数']]], $fake->imports[0]['edits']);
    }

    public function test_ほかの拠点の受信箱は取り込まない(): void
    {
        $me = $this->person('manager');
        $tokyo = $this->sync('東京', '2027-01');
        $fake = $this->fakeService([$tokyo->id => [$this->pvRow(0, '2027-01-20', 'A')]]);

        $picks = [['sync' => $tokyo->id, 'index' => 0, 'date' => '2027-01-20', 'name' => 'A（C）',
            'stamp' => SheetDiffCheck::stampOf($tokyo), 'all' => true, 'fields' => []]];
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '大阪', 'picks' => json_encode($picks)])
            ->assertRedirect()->assertSessionHas('diff_errors');

        $this->assertSame([], $fake->imports, '東京の表を大阪として取り込んではいけない');
        $this->actingAsPerson($me)->getJson('/diff-check/month?office='.urlencode('大阪').'&sync='.$tokyo->id)->assertNotFound();
    }

    public function test_別の案件かもの行は取り込まない_画面にも印を出す(): void
    {
        $me = $this->person('manager');
        $jan = $this->sync('東京', '2027-01');
        $idBad = ['idMismatch' => '⚠ シートの100行目のID「P-1」は別の案件'] + $this->pvRow(0, '2027-01-20', 'A');
        $similar = ['dup' => ['kind' => 'similar']] + $this->pvRow(1, '2027-01-21', 'B');
        $ok = $this->pvRow(2, '2027-01-22', 'C');
        $fake = $this->fakeService([$jan->id => [$idBad, $similar, $ok]]);

        $this->assertSame(['表のIDと違う案件につながった'], SheetDiffCheck::blocks($idBad));
        $this->assertSame(['似た案件がECSにある'], SheetDiffCheck::blocks($similar));
        $this->assertSame([], SheetDiffCheck::blocks($ok));

        $stamp = SheetDiffCheck::stampOf($jan);
        $picks = [
            ['sync' => $jan->id, 'index' => 0, 'date' => '2027-01-20', 'name' => 'A（C）', 'stamp' => $stamp, 'all' => true],
            ['sync' => $jan->id, 'index' => 1, 'date' => '2027-01-21', 'name' => 'B（C）', 'stamp' => $stamp, 'all' => false, 'fields' => ['運営人数']],
            ['sync' => $jan->id, 'index' => 2, 'date' => '2027-01-22', 'name' => 'C（C）', 'stamp' => $stamp, 'all' => true],
        ];
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '東京', 'picks' => json_encode($picks)])
            ->assertRedirect()->assertSessionHas('diff_errors');

        $this->assertCount(1, $fake->imports);
        $this->assertSame([0 => ['skip' => true], 1 => ['skip' => true]], array_intersect_key($fake->imports[0]['edits'], [0 => 1, 1 => 1]),
            '別の案件かもの行（IDちがい・似た案件）は、まるごとでも項目だけでも入れない');
        $this->assertArrayNotHasKey(2, array_filter($fake->imports[0]['edits'], fn ($e) => ! empty($e['skip'])), 'ふつうの行は入る');
    }

    public function test_表が届き直したり行がずれたら取り込まない(): void
    {
        $me = $this->person('manager');
        $jan = $this->sync('東京', '2027-01');
        $fake = $this->fakeService([$jan->id => [$this->pvRow(0, '2027-01-20', 'A')]]);

        $old = ['sync' => $jan->id, 'index' => 0, 'date' => '2027-01-20', 'name' => 'A（C）', 'stamp' => '2000-01-01 00:00:00', 'all' => true];
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '東京', 'picks' => json_encode([$old])]);
        $moved = ['stamp' => SheetDiffCheck::stampOf($jan), 'name' => '別の案件（C）'] + $old;
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '東京', 'picks' => json_encode([$moved])]);

        $this->assertSame([], $fake->imports);
    }

    // ── 門 ──

    public function test_管理者未満は入れない(): void
    {
        $this->actingAsPerson($this->person('staff', '東京', 'S-001'))->get('/diff-check')->assertRedirect('/staff-portal');
        $this->actingAsPerson($this->person('employee', '東京', 'E-002'))->get('/diff-check')->assertForbidden();
        $this->actingAsPerson($this->person('employee', '東京', 'E-003'))->post('/diff-check/import', ['office' => '東京', 'picks' => '[]'])->assertForbidden();
        $this->actingAsPerson($this->person('manager', '東京', 'E-004'))->get('/diff-check')->assertOk()->assertSee('差分チェック');
    }

    // ── 表から読み直す ──

    public function test_URLが無ければGASを呼ばない(): void
    {
        Http::fake();
        config(['ecs.sheet_sync_token' => 'tok']);
        $this->actingAsPerson($this->person('manager'))->postJson('/diff-check/refresh', ['office' => '東京'])
            ->assertStatus(422)->assertJson(['ok' => false]);
        Http::assertNothingSent();
    }

    public function test_URLがあれば合言葉をのせて頼む(): void
    {
        Http::fake(['script.google.com/*' => Http::response(['ok' => true])]);
        config(['ecs.sheet_sync_token' => 'tok-123']);
        Setting::put('sheet_gas_url:大阪', 'https://script.google.com/macros/s/OSAKA/exec');
        Setting::put('sheet_gas_url:東京', 'https://script.google.com/macros/s/TOKYO/exec');

        $this->actingAsPerson($this->person('manager'))->postJson('/diff-check/refresh', ['office' => '大阪'])
            ->assertOk()->assertJson(['ok' => true]);

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://script.google.com/macros/s/OSAKA/exec'
            && $r->method() === 'POST' && $r->data() === ['token' => 'tok-123', 'action' => 'send']);
    }

    public function test_GASが200で断ったら送っていますにしない(): void
    {
        config(['ecs.sheet_sync_token' => 'tok']);
        Setting::put('sheet_gas_url:東京', 'https://script.google.com/macros/s/TOKYO/exec');
        $me = $this->person('manager');

        // 1回目＝合言葉ちがいの断り（JSON）／2回目＝「全員」でない公開・doPost の無い版＝Googleの画面（HTML）が 200 で返る
        Http::fake(['script.google.com/*' => Http::sequence()
            ->push(['ok' => false, 'message' => '合言葉が違うか、知らない頼みです'], 200)
            ->push('<html>Sign in</html>', 200)]);

        $this->actingAsPerson($me)->postJson('/diff-check/refresh', ['office' => '東京'])
            ->assertStatus(502)->assertJson(['ok' => false, 'message' => 'GASの返事：合言葉が違うか、知らない頼みです']);
        $this->actingAsPerson($me)->postJson('/diff-check/refresh', ['office' => '東京'])
            ->assertStatus(502)->assertJson(['ok' => false])
            ->assertJsonPath('message', fn ($m) => str_contains($m, '「全員」'));
    }

    public function test_設定画面でGASのURLを保存できる_ほかの住所は保存しない(): void
    {
        $this->actingAsPerson($this->person('manager'))->post('/settings/sheet-gas-urls', ['urls' => [
            '東京' => 'https://script.google.com/macros/s/T/exec',
            '大阪' => 'https://example.com/steal',
        ]])->assertRedirect();

        $this->actingAsPerson(Person::find('E-001'))->get('/settings')->assertOk()
            ->assertSee('アサイン表GASのURL')->assertSee('https://script.google.com/macros/s/T/exec');
        $this->assertSame('https://script.google.com/macros/s/T/exec', SheetDiffCheck::gasUrl('東京'));
        $this->assertSame('', SheetDiffCheck::gasUrl('大阪'));
        $this->actingAsPerson($this->person('employee', '東京', 'E-009'))->post('/settings/sheet-gas-urls', ['urls' => ['東京' => '']])
            ->assertForbidden();
    }

    // ── 本物の受信箱で、見る → 取り込む → 消える ──

    /** 月ごとのアサイン表（2案件）。SheetIdWritebackTest と同じ形。 */
    private function monthlyRows(string $d1, string $d2): array
    {
        $w = 10;
        $cols = 13 + $w * 2 + 2;
        $blank = fn () => array_fill(0, $cols, '');
        $put = function (array $row, array $cells) {
            foreach ($cells as $i => $v) {
                $row[$i] = $v;
            }

            return $row;
        };
        $a = 13;
        $b = 13 + $w;

        return [
            $put($blank(), [$a => '1', $b => '2']),
            $blank(), $blank(),
            $put($blank(), [$a => '日程', $a + 3 => $d1, $a + 6 => '宿泊', $a + 7 => '無', $b => '日程', $b + 3 => $d2, $b + 6 => '宿泊', $b + 7 => '無']),
            $put($blank(), [$a => 'コンテンツ', $a + 3 => '会議室', $b => 'コンテンツ', $b + 3 => '水合戦']),
            $put($blank(), [$a => '案件規模', $a + 3 => '小型', $b => '案件規模', $b + 3 => '小型']),
            $put($blank(), [$a => '顧客名（代理店名）', $a + 3 => '株式会社テスト', $b => '顧客名（代理店名）', $b + 3 => '株式会社サンプル']),
            $put($blank(), [$a => '集合/解散/拘束時間', $a + 3 => '9:00', $a + 5 => '17:00', $b => '集合/解散/拘束時間', $b + 3 => '10:00', $b + 5 => '18:00']),
            $put($blank(), [$a => '運営人数 / 形式', $a + 3 => '5名', $b => '運営人数 / 形式', $b + 3 => '5名']),
            $put($blank(), [$a => 'NO', $a + 1 => '名前', $a + 4 => 'P', $b => 'NO', $b + 1 => '名前', $b + 4 => 'P']),
        ];
    }

    public function test_チェックした案件だけ入り_取り直すと表から消える(): void
    {
        $me = $this->person('manager');
        $sync = SheetSync::create([
            'source' => 'gas', 'tab' => '202701', 'period' => '2027-01', 'office' => '東京',
            'rows' => $this->monthlyRows('1月20日(水)', '1月21日(木)'), 'received_at' => Carbon::now(), 'changed_at' => Carbon::now(),
        ]);
        $url = '/diff-check/month?office='.urlencode('東京').'&sync='.$sync->id;

        $items = $this->actingAsPerson($me)->getJson($url)->assertOk()->json('items');
        $this->assertCount(2, $items);
        $this->assertSame(['C', 'C'], array_column($items, 'group'), 'ECSにまだ無い案件はC');

        $first = collect($items)->firstWhere('date', '2027-01-20');
        $picks = [['sync' => $sync->id, 'index' => $first['index'], 'date' => $first['date'], 'name' => $first['name'],
            'stamp' => SheetDiffCheck::stampOf($sync), 'all' => false, 'fields' => ['（新しく入る）']]];
        $this->actingAsPerson($me)->post('/diff-check/import', ['office' => '東京', 'picks' => json_encode($picks)])
            ->assertRedirect()->assertSessionHas('diff_done');

        $this->assertSame(1, Project::count(), 'チェックした1件だけ入る');
        $this->assertSame('東京', Project::first()->office);

        $after = $this->actingAsPerson($me)->getJson($url)->assertOk()->json('items');
        $this->assertSame(['2027-01-21'], array_column($after, 'date'), '取り込んだ案件は差分から消える');
    }

    public function test_ECSが正の日の新規はFでチェック欄なし(): void
    {
        $me = $this->person('manager');
        $sync = SheetSync::create([
            'source' => 'gas', 'tab' => '202702', 'period' => '2027-02', 'office' => '東京',
            'rows' => $this->monthlyRows('2月20日(土)', '2月21日(日)'), 'received_at' => Carbon::now(),
        ]);
        $items = $this->actingAsPerson($me)->getJson('/diff-check/month?office='.urlencode('東京').'&sync='.$sync->id)->json('items');
        $this->assertSame(['F', 'F'], array_column($items, 'group'));

        // 画面はチェック欄を JS で作る。F はチェック欄を作らない決まりが書いてあること。
        $this->actingAsPerson($me)->get('/diff-check')->assertOk()->assertSee('D・F はチェック欄なし', false);
    }
}
