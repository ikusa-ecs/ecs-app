<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Project;
use App\Models\Setting;
use App\Support\SheetDiffCheck;
use App\Support\SheetWriteBack;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ECSで案件を保存したら、すぐアサイン表のその箱を書き直してもらう（2026-12-21 小沼さん）。
 * 正本＝App\Support\SheetWriteBack。本物のGASは呼ばない（Http::fake）。
 *
 * 【守りたいこと】
 *  ① 東京の2月以降（ECSが正）の案件を保存したら、返事のあとに1回だけGASへ送る（書く値は sheetFieldsFor）
 *  ② 運営人数が「仮」なら人数は空で送る（表の人数に入れない）
 *  ③ 1月の案件・ほかの拠点・キャンセル・URLが無いときは送らない
 *  ④ GASが失敗しても保存は止まらない
 *  ⑤ 表に書く欄が変わっていない保存では送らない
 */
class SheetWriteBackTest extends TestCase
{
    use RefreshDatabase;

    private const GAS = 'https://script.google.com/macros/s/test-deploy/exec';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ecs.sheet_write_back' => true]);
        // 「今日」を決め打ち（今日から1/31までは空欄うめ・2/1からはECSが正）。
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-21 10:00', 'Asia/Tokyo'));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    /** 合言葉とURLを入れて、見張りを動かす（案件を作ったあとに呼ぶ＝作ったときの分は送らない）。 */
    private function turnOn(?string $url = self::GAS): void
    {
        config(['ecs.sheet_sync_token' => 'test-token-0123456789abcdef']);
        if ($url !== null) {
            Setting::put(SheetDiffCheck::gasUrlKey('東京'), $url);
        }
    }

    private function project(array $attrs = []): Project
    {
        return Project::create($attrs + [
            'id' => 'P-2027-0101', 'project_name' => '水合戦', 'client' => 'あり',
            'start_date' => '2027-02-10', 'start_time' => '9:00', 'end_time' => '18:00',
            'office' => '東京', 'status' => '調整中', 'required_count' => 6,
        ]);
    }

    /** 返事を返し終わったところ（リクエストの終わり）を起こす。 */
    private function endOfRequest(): void
    {
        $this->app->terminate();
    }

    public function test_2月以降の東京の案件を直したら1回だけ送る(): void
    {
        $p = $this->project();
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        PersonFactory::new()->create(['id' => 'S-001', 'name' => '山田 花子', 'office' => '東京']);
        $p->update(['operation_place' => '体育館']);
        $p->update(['note' => 'メモ']);   // 同じ操作で2回保存しても1回
        Assignment::create(['project_id' => $p->id, 'staff_id' => 'S-001', 'date' => '2027-02-10', 'role' => 'D', 'status' => '仮']);
        $this->endOfRequest();

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) {
            $item = $r['items'][0] ?? [];

            return $r->url() === self::GAS
                && $r['action'] === SheetWriteBack::ACTION
                && $r['token'] === 'test-token-0123456789abcdef'
                && count($r['items']) === 1
                && $item['id'] === 'P-2027-0101'
                && $item['tab'] === '202702'
                && $item['fields']['運営場所'] === '体育館'
                && $item['fields']['備考'] === 'ECSから作成／メモ'
                && $item['fields']['運営人数'] === '6名'
                && $item['members'] === [['name' => '山田 花子', 'role' => 'D']];
        });
    }

    public function test_運営人数が仮なら人数は空で送る(): void
    {
        $p = $this->project(['required_count' => 4, 'count_tentative' => true]);
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        $p->update(['client' => 'べつ']);
        $this->endOfRequest();

        Http::assertSent(fn (HttpRequest $r) => ($r['items'][0]['fields']['運営人数'] ?? null) === '');
    }

    /** 時刻でない「終日」は、その文字のまま集合・解散に入れて送る。拘束は計算しない（2026-12-21 小沼さん）。 */
    public function test_終日はそのまま送る_拘束は空(): void
    {
        $p = $this->project(['start_time' => '10:00', 'end_time' => '17:00']);
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        $p->update(['start_time' => '終日', 'end_time' => '終日']);
        $this->endOfRequest();

        Http::assertSent(function (HttpRequest $r) {
            $f = $r['items'][0]['fields'] ?? [];

            return ($f['集合'] ?? null) === '終日' && ($f['解散'] ?? null) === '終日' && ($f['拘束'] ?? null) === '';
        });
    }

    public function test_昨日の案件やほかの拠点やキャンセルは送らない(): void
    {
        $jan = $this->project(['id' => 'P-2027-0001', 'start_date' => '2026-12-20']);
        $osaka = $this->project(['id' => 'P-2027-0002', 'office' => '大阪']);
        $nagoya = $this->project(['id' => 'P-2027-0003', 'office' => '名古屋']);
        $cancel = $this->project(['id' => 'P-2027-0004']);
        $this->turnOn();
        Http::fake();

        $jan->update(['note' => 'a']);
        $osaka->update(['note' => 'a']);
        $nagoya->update(['note' => 'a']);
        $cancel->update(['is_cancelled' => true]);
        $this->endOfRequest();

        Http::assertNothingSent();
    }

    public function test_URLが無ければ送らない(): void
    {
        $p = $this->project();
        $this->turnOn(null);
        Http::fake();

        $p->update(['note' => 'a']);
        $this->endOfRequest();

        Http::assertNothingSent();
    }

    public function test_GASが失敗しても保存は止まらない(): void
    {
        $p = $this->project();
        $this->turnOn();
        Http::fake([self::GAS => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

        $p->update(['note' => '保存される']);
        $this->endOfRequest();

        $this->assertSame('保存される', Project::find('P-2027-0101')->note);

        // 古いGAS（知らない頼み＝ok:false）でも止まらない
        Http::fake([self::GAS => Http::response(['ok' => false, 'message' => '合言葉が違うか、知らない頼みです'])]);
        $p->update(['note' => 'もう一度']);
        $this->endOfRequest();
        $this->assertSame('もう一度', Project::find('P-2027-0101')->note);
    }

    public function test_表に書く欄が変わらない保存では送らない(): void
    {
        $this->project();
        $p = Project::find('P-2027-0101');        // 画面の保存と同じく、DBから読んだ案件
        $this->turnOn();
        Http::fake();

        $p->update(['note' => null]);              // 変わらない
        $p->update(['status' => '確定']);           // 表に書かない欄
        $this->endOfRequest();

        Http::assertNothingSent();
    }

    public function test_アサインだけ外しても送る(): void
    {
        $p = $this->project();
        PersonFactory::new()->create(['id' => 'S-001', 'name' => '山田 花子', 'office' => '東京']);
        $a = Assignment::create(['project_id' => $p->id, 'staff_id' => 'S-001', 'date' => '2027-02-10', 'role' => 'D', 'status' => '仮']);
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        $a->delete();
        $this->endOfRequest();

        Http::assertSent(fn (HttpRequest $r) => $r['items'][0]['id'] === 'P-2027-0101' && $r['items'][0]['members'] === []);
    }

    public function test_東北の2月以降の案件も東京の表へ送る(): void
    {
        $tohoku = $this->project(['id' => 'P-2027-0201', 'office' => '東北']);
        $tohokuJan = $this->project(['id' => 'P-2027-0202', 'office' => '東北', 'start_date' => '2026-12-01']);   // 過去
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        $tohoku->update(['note' => 'a']);
        $tohokuJan->update(['note' => 'a']);
        $this->endOfRequest();

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::GAS && $r['office'] === '東京'
            && array_column($r['items'], 'id') === ['P-2027-0201']);
    }

    /** 境目：昨日＝送らない・今日＝空欄うめ・1/31＝空欄うめ・2/1＝ECSが正。空欄うめは別の頼みの名前で別に送る。 */
    public function test_今日から1月までは空欄うめで別の頼みとして送る(): void
    {
        $y = $this->project(['id' => 'P-2026-0901', 'start_date' => '2026-12-20']);
        $t = $this->project(['id' => 'P-2026-0902', 'start_date' => '2026-12-21']);
        $j = $this->project(['id' => 'P-2027-0031', 'start_date' => '2027-01-31', 'office' => '東北']);
        $f = $this->project(['id' => 'P-2027-0201', 'start_date' => '2027-02-01']);
        $c = $this->project(['id' => 'P-2027-0032', 'start_date' => '2027-01-10']);
        $this->turnOn();
        Http::fake([self::GAS => Http::response(['ok' => true])]);

        foreach ([$y, $t, $j, $f] as $p) {
            $p->update(['note' => 'a']);
        }
        $c->update(['is_cancelled' => true]);
        $this->endOfRequest();

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => $r['action'] === SheetWriteBack::ACTION_BLANKS && $r['office'] === '東京'
            && array_column($r['items'], 'id') === ['P-2026-0902', 'P-2027-0031']
            && array_unique(array_column($r['items'], 'mode')) === ['blanks']
            && $r['items'][0]['tab'] === '202612');
        Http::assertSent(fn (HttpRequest $r) => $r['action'] === SheetWriteBack::ACTION
            && array_column($r['items'], 'id') === ['P-2027-0201'] && $r['items'][0]['mode'] === 'ecs');
    }

    /** 表の備考から外す印（取込・下見・差分・空欄うめの共通の入口 noteWithMarks が使う）。 */
    public function test_備考の印を外す(): void
    {
        $strip = fn (string $s) => \App\Http\Controllers\PastProjectImportController::stripEcsMark($s);
        $this->assertSame('メモ', $strip("ECSから作成／メモ\n【ECSにいない人】山田 太郎・佐藤 花子"));
        $this->assertSame('', $strip("ECSから作成\n【ECSにいない人】山田 太郎"));
        $this->assertSame('', $strip('【ECSにいない人】山田 太郎'));
        $this->assertSame("上\n下", $strip("上\n【ECSにいない人】山田\n下"));
        $this->assertSame('ふつうの備考', $strip('ふつうの備考'));
    }

    public function test_スイッチが切れていれば送らない(): void
    {
        $p = $this->project();
        $this->turnOn();
        config(['ecs.sheet_write_back' => false]);
        Http::fake();

        $p->update(['note' => 'a']);
        $this->endOfRequest();

        Http::assertNothingSent();
    }
}
