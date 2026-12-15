<?php

namespace Tests\Feature;

use App\Models\StaffInvoice;
use App\Models\StaffInvoiceItem;
use App\Support\CommuteFare;
use App\Support\TimesheetImport;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 出勤簿から常勤勤務の時間を読み取る（2026-12-15 小沼さん）。
 * 実物の出勤簿3種の「形」をまねた見本で確かめる（名前・中身は架空）。
 */
class TimesheetImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 形①：日が1列目・「労働時間」と「合計労働時間」の両方・イベントの行（セルの中に改行）・翌月1日の行・合計の行（貼り付け＝タブ区切り）。 */
    public function test_format_with_events_and_next_month_row(): void
    {
        $t = "2026年 11月度出勤簿\t\t\t氏名：見本\n"
           . "日\t曜\t始業時刻\t\t\t終業時刻\t\t\t休憩時間\t\t\t労働時間\t\t\t合計労働時間\t備考\t\t\t\tイベント\tその他手当\n"
           . "1\t日\t\t\t\t\t\t\t\t\t\t\t\t\t0:00\t\"リアルイベント\n（D手当）\"\t\t\t\t11000\t5000\n"
           . "2\t月\t9:30\t\t\t17:30\t\t\t1:00\t\t\t7:00\t\t\t7:00\n"
           . "4\t水\t8:00\t\t\t17:00\t\t\t1:00\t\t\t8:00\t\t\t8:00\n"
           . "17\t火\t10:00\t\t\t15:30\t\t\t1:00\t\t\t4:30\t\t\t4:30\n"
           . "\t\t\t\t\t\t\t\t\t\t\t\t\t\t\tオンラインイベント\t\t\t\t9000\n"
           . "30\t月\t8:00\t\t\t17:00\t\t\t1:00\t\t\t8:00\t\t\t8:00\n"
           . "1\t火\t8:00\t\t\t17:00\t\t\t1:00\t\t\t8:00\t\t\t8:00\n"
           . "合計時間\t\t\t\t\t\t\t\t\t\t\t27:30\t\t\t27:30\t\t\t\t\t20000\t5000\n";

        $r = TimesheetImport::parse($t, 2026, 11);

        $this->assertTrue($r['ok'], $r['message'] ?? '');
        $this->assertSame([2, 4, 17, 30], array_column($r['days'], 'day'), '翌月1日の行は読まない・イベントの日（0:00）は入れない');
        $this->assertSame(27 * 60 + 30, $r['totalMinutes']);
        $this->assertSame('27.5', TimesheetImport::hours($r['totalMinutes']));
        $this->assertSame('常勤勤務 11/2・4・17・30', TimesheetImport::label(11, $r['days']));
    }

    /** 形②：「合計労働時間」が無い・「０」の行・11月なのに31日の行（CSV＝カンマ区切り）。 */
    public function test_format_with_zero_row_and_day_31(): void
    {
        $t = "2026年 11月度出勤簿,,,,氏名：見本\n"
           . "日,曜,始業時刻,,,終業時刻,,,休憩時間,,,労働時間,,,備考\n"
           . "０,-\n"
           . "4,水,12:00,,,13:00,,,,,,1:00,,,在宅\n"
           . "13,金,18:00,,,20:30,,,0:00,,,2:30,,,在宅\n"
           . "30,月,16:00,,,17:00,,,0:00,,,1:00,,,在宅\n"
           . "31,火\n"
           . "合計時間\n";

        $r = TimesheetImport::parse($t, 2026, 11);

        $this->assertTrue($r['ok'], $r['message'] ?? '');
        $this->assertSame([4, 13, 30], array_column($r['days'], 'day'));
        $this->assertSame('4.5', TimesheetImport::hours($r['totalMinutes']));
    }

    /** 形③：日が2列目・「8:00:00」の書き方・空の日は「0:00:00」・日の無い行。 */
    public function test_format_with_seconds_and_day_in_second_column(): void
    {
        $t = "\t年\t月\t\t氏名\n\t2026\t11\t\t見本\n\n"
           . "\t日\t曜\t始業時刻\t終業時刻\t休憩時間\t労働時間\t備考\n"
           . "\t1\t日\t\t\t\t0:00:00\n"
           . "\t9\t月\t10:00\t19:00\t1:00\t8:00:00\n"
           . "\t12\t木\t17:00\t19:00\t\t2:00:00\n"
           . "\t\t\t\t\t\t0:00:00\n"
           . "\t合計時間\t\t\t\t\t10:00:00\n";

        $r = TimesheetImport::parse($t, 2026, 11);

        $this->assertTrue($r['ok'], $r['message'] ?? '');
        $this->assertSame([9, 12], array_column($r['days'], 'day'));
        $this->assertSame('10', TimesheetImport::hours($r['totalMinutes']));
    }

    /** 見出しが無い・読めない時間・時間の入った日が無い → 理由を返す。 */
    public function test_errors_explain_what_to_do(): void
    {
        $this->assertStringContainsString('見出し', TimesheetImport::parse("2\t月\t7:00", 2026, 11)['message']);
        $this->assertStringContainsString('11/2', TimesheetImport::parse("日\t労働時間\n2\tやすみ", 2026, 11)['message']);
        $this->assertFalse(TimesheetImport::parse("日\t労働時間\n2\t0:00", 2026, 11)['ok']);
    }

    /** 画面の入口：読んだ結果（品目名・合計時間）を返すだけで、保存はしない。 */
    public function test_endpoint_returns_label_and_hours_without_saving(): void
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京']);

        $this->actingAsPerson($me)->postJson('/staff/invoice/timesheet', [
            'ym' => '2026-11', 'text' => "日\t労働時間\n2\t7:00\n4\t8:00\n",
        ])->assertOk()->assertJson(['ok' => true, 'label' => '常勤勤務 11/2・4', 'qty' => '15', 'dayCount' => 2, 'totalText' => '15時間']);

        $this->assertSame(0, StaffInvoiceItem::count(), '読み取りだけで保存してはいけない');

        $this->actingAsPerson($me)->postJson('/staff/invoice/timesheet', ['ym' => '2026-11', 'text' => "x\ty"])
            ->assertStatus(422)->assertJson(['ok' => false]);
    }

    /** 画面：⑤に「📋 出勤簿から入れる」が出て、前に入れた常勤勤務の時給が入っている。 */
    public function test_page_shows_timesheet_box_with_last_hourly(): void
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'is_fulltime' => true]);
        $inv = StaffInvoice::create(['staff_id' => $me->id, 'ym' => '2026-10', 'status' => 'draft']);
        StaffInvoiceItem::create(['staff_invoice_id' => $inv->id, 'label' => '常勤勤務 10/1', 'qty' => 8, 'unit' => '時間',
            'unit_price' => 1575, 'tax_type' => '10', 'sort' => 1]);

        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()
            ->assertSee('📋 出勤簿から入れる', false)
            ->assertSee('data-hourly="1575"', false);
    }

    public function test_timesheet_box_is_only_for_fulltime_staff(): void
    {
        // 名簿で「常勤」にチェックが無い人には出さない（2026-12-15 小沼さん）。
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'is_fulltime' => false]);
        $this->actingAsPerson($me)->get('/staff/invoice?ym=2026-11')->assertOk()
            ->assertDontSee('id="ivTs"', false)
            ->assertSee('＋ 新しく足す', false);   // ⑤ の手入力はそのまま使える
    }

    public function test_place_hint_is_read_from_the_row(): void
    {
        // 出勤簿に「Arena」「在宅」「池袋」があれば、その日の場所の見当をつける（無い日は null＝本人が選ぶ）。
        $text = "日\t労働時間\t場所\n2\t7:00\tArena\n4\t7:00\t在宅\n5\t7:00\tOne-Ikebukuro\n9\t7:00\t";
        $r = TimesheetImport::parse($text, 2026, 11);
        $this->assertTrue($r['ok']);
        $tokyo = CommuteFare::placesFor('東京');
        $this->assertSame(['p1' => 'Arena', 'p2' => 'One-Ikebukuro'], $tokyo);
        $this->assertSame(['p1', 'home', 'p2', null], array_map(fn ($d) => CommuteFare::guess($d['note'], $tokyo), $r['days']));
        $this->assertSame('p2', CommuteFare::guess('池袋', $tokyo));
        $this->assertSame('home', CommuteFare::guess('リモート', $tokyo));
        // 東京以外は、はじめ「事務所」だけ。「出社」と書いてあれば事務所。
        $this->assertSame(['p1' => '事務所'], CommuteFare::placesFor('大阪'));
        $this->assertSame('p1', CommuteFare::guess('出社', CommuteFare::placesFor('名古屋')));
        $this->assertNull(CommuteFare::guess('Arena', CommuteFare::placesFor('名古屋')));
    }

    public function test_save_adds_hours_and_commute_lines_by_place(): void
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'is_fulltime' => true]);
        $this->actingAsPerson($me)->post('/staff/invoice/timesheet/save', [
            'ym' => '2026-11', 'with_hours' => '1', 'label' => '常勤勤務 11/2・4・5・12', 'qty' => '28', 'unit_price' => '1,375',
            'place' => [2 => 'p1', 4 => 'home', 5 => 'p2', 9 => 'other', 12 => 'p1', 31 => 'p1'],
            'other_route' => [9 => '新宿〜池袋〜新木場〜新宿'], 'other_fare' => [9 => '１,０２０'],
            'route' => ['p1' => '新宿〜新木場', 'p2' => '新宿〜池袋'],
            'fare' => ['p1' => '560', 'p2' => '３４０'],
        ])->assertRedirect('/staff/invoice?ym=2026-11#items');

        $this->assertSame(['10', 'free', 'free', 'free'], StaffInvoiceItem::orderBy('sort')->pluck('tax_type')->all());   // 交通費は非課税（③と同じ）
        $items = StaffInvoiceItem::orderBy('sort')->get(['label', 'qty', 'unit', 'unit_price'])->toArray();
        $this->assertCount(4, $items);
        $this->assertSame(['常勤勤務 11/2・4・5・12', '28.00', '時間', 1375], array_values($items[0]));
        // 在宅（11/4）と月に無い日（11/31）は入らない。場所ごとに1行・回数×往復運賃。
        $this->assertSame(['通勤交通費 Arena（新宿〜新木場） 11/2・12', '2.00', '回', 560], array_values($items[1]));
        $this->assertSame(['通勤交通費 One-Ikebukuro（新宿〜池袋） 11/5', '1.00', '回', 340], array_values($items[2]));
        // 1日に両方回った日＝その他（その日だけ区間と金額を書く・覚えない）。
        $this->assertSame(['通勤交通費 その他（新宿〜池袋〜新木場〜新宿） 11/9', '1.00', '回', 1020], array_values($items[3]));

        // 次に読むとき、場所ごとに区間と運賃を覚えている（初めての場所は無い）。
        $this->assertSame(['p1' => ['fare' => 560, 'route' => '新宿〜新木場'], 'p2' => ['fare' => 340, 'route' => '新宿〜池袋']],
            CommuteFare::memory((string) $me->id, '東京'));
        $res = $this->actingAsPerson($me)->postJson('/staff/invoice/timesheet', ['ym' => '2026-12', 'text' => "日\t労働時間\n1\t7:00"])->assertOk();
        $this->assertSame(560, $res->json('commute.p1.fare'));
        $this->assertSame('Arena', $res->json('places.p1'));
        $this->assertSame('12/1(火)', $res->json('days.0.md'));
    }

    public function test_save_asks_for_fare_when_a_place_has_days(): void
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'is_fulltime' => true]);
        $this->actingAsPerson($me)->from('/staff/invoice?ym=2026-11')->post('/staff/invoice/timesheet/save', [
            'ym' => '2026-11', 'place' => [2 => 'p1'], 'fare' => ['p1' => ''],
        ])->assertSessionHasErrors('fare');
        // その他を選んだのに金額が無い。
        $this->actingAsPerson($me)->from('/staff/invoice?ym=2026-11')->post('/staff/invoice/timesheet/save', [
            'ym' => '2026-11', 'place' => [9 => 'other'], 'other_route' => [9 => '新宿〜池袋〜新木場'], 'other_fare' => [9 => ''],
        ])->assertSessionHasErrors('other_fare');
        // 全部在宅で勤務時間も入れない＝入れるものが無い。
        $this->actingAsPerson($me)->from('/staff/invoice?ym=2026-11')->post('/staff/invoice/timesheet/save', [
            'ym' => '2026-11', 'place' => [2 => 'home'],
        ])->assertSessionHasErrors('place');
        $this->assertSame(0, StaffInvoiceItem::count());
    }

    public function test_places_follow_office_and_settings(): void
    {
        // 大阪の常勤さん＝はじめは「事務所」。Arena（東京の出社先）は送っても入らない。
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '大阪', 'is_fulltime' => true]);
        $this->actingAsPerson($me)->postJson('/staff/invoice/timesheet', ['ym' => '2026-11', 'text' => "日\t労働時間\t場所\n2\t7:00\t出社"])
            ->assertOk()->assertJsonPath('places', ['p1' => '事務所'])->assertJsonPath('days.0.place', 'p1');
        $this->actingAsPerson($me)->post('/staff/invoice/timesheet/save', [
            'ym' => '2026-11', 'place' => [2 => 'p1'], 'route' => ['p1' => '梅田〜本町'], 'fare' => ['p1' => '460'],
        ])->assertRedirect();
        $this->assertSame('通勤交通費 事務所（梅田〜本町） 11/2', StaffInvoiceItem::value('label'));

        // 設定画面で大阪の出社先を変える（管理者以上）→ その名前で選べる。空にすると、はじめの値に戻る。
        $admin = PersonFactory::new()->create(['role' => 'employee', 'permission' => 'admin', 'office' => '東京']);
        $this->actingAsPerson($admin)->post('/settings/commute-places', ['places' => ['大阪' => "大阪事務所\n梅田会場\n大阪事務所"]])->assertRedirect();
        $this->assertSame(['p1' => '大阪事務所', 'p2' => '梅田会場'], CommuteFare::placesFor('大阪'));
        $this->actingAsPerson($admin)->get('/settings')->assertOk()->assertSee('常勤さんの出社先（通勤交通費）', false)->assertSee("大阪事務所\n梅田会場", false);
        $this->actingAsPerson($admin)->post('/settings/commute-places', ['places' => ['大阪' => '']])->assertRedirect();
        $this->assertSame(['p1' => '事務所'], CommuteFare::placesFor('大阪'));

        // スタッフ・社員は変えられない。
        $this->actingAsPerson($me)->post('/settings/commute-places', ['places' => ['大阪' => 'X']]);
        $this->assertSame(['p1' => '事務所'], CommuteFare::placesFor('大阪'));
    }
}
