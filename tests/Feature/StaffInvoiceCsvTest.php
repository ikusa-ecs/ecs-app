<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceItem;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 請求書を CSV でまとめて入れる（交通費・手当）（2026-12-15 小沼さん・スタッフ要望）。正本＝StaffInvoiceCsv。
 */
class StaffInvoiceCsvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staffWithTwoDays()
    {
        $me = PersonFactory::new()->create(['role' => 'staff', 'permission' => 'staff', 'office' => '東京', 'name' => 'CSV花子']);
        foreach (['2026-11-07' => '戦国運動会', '2026-11-21' => '水合戦'] as $d => $n) {
            $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $d, 'project_name' => $n, 'format' => 'リアル', 'location' => '幕張メッセ']);
            Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'FC', 'status' => '確定', 'date' => $d]);
        }

        return $me;
    }

    private function upload(string $csv, string $name = 'a.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $csv);
    }

    public function test_template_has_one_row_per_work_day(): void
    {
        $me = $this->staffWithTwoDays();
        $res = $this->actingAsPerson($me)->get('/staff/invoice/csv?ym=2026-11')->assertOk();
        $body = $res->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF日付,曜日,", $body);   // Excel で化けないように BOM
        $this->assertStringContainsString('2026/11/07,土,', $body);
        $this->assertStringContainsString('2026/11/21,土,', $body);
        $this->assertStringContainsString('幕張メッセ', $body);
    }

    public function test_import_puts_travel_and_allowances(): void
    {
        $me = $this->staffWithTwoDays();
        $csv = "\xEF\xBB\xBF日付,曜日,案件（変えない）,会場（変えない）,交通費（往復・円）,区間（駅の名前）,手当の種類,手当の回数,手当の金額（決まっていない手当だけ）,メモ\n"
            ."2026/11/07,土,戦国運動会,幕張メッセ,\"1,280\",新宿〜海浜幕張,運転,,,社用車で機材\n"
            ."2026/11/07,土,戦国運動会,幕張メッセ,,,MC手当,,,\n"
            ."2026/11/21,土,水合戦,幕張メッセ,640,,運転手当,1,,\n";
        $this->actingAsPerson($me)->post('/staff/invoice/csv', ['ym' => '2026-11', 'csv' => $this->upload($csv)])
            ->assertRedirect('/staff/invoice?ym=2026-11#csv')->assertSessionHas('ok');

        $inv = StaffInvoice::where('staff_id', $me->id)->first();
        $tr = $inv->travels()->orderBy('date')->get()->map(fn ($t) => [$t->date->format('Y-m-d'), $t->amount, $t->memo])->all();
        $this->assertSame([['2026-11-07', 1280, '新宿〜海浜幕張'], ['2026-11-21', 640, null]], $tr);
        $items = StaffInvoiceItem::orderBy('sort')->get()->map(fn ($i) => [$i->label, $i->qtyText(), $i->unit_price, $i->memo])->all();
        $this->assertSame([['運転手当：11/7、21', '2', 2000, '11/7 社用車で機材'], ['MC手当：11/7', '1', 1000, null]], $items);
    }

    public function test_import_saves_nothing_when_a_row_is_wrong(): void
    {
        $me = $this->staffWithTwoDays();
        $csv = "日付,交通費（往復・円）,区間（駅の名前）,手当の種類,手当の回数\n"
            ."11/7,640,新宿〜海浜幕張,,\n"            // これは正しい
            ."11/8,500,,,\n"                          // お仕事が無い日
            ."11/21,abc,,,\n"                         // 数字でない
            ."11/21,,,ねこ手当,\n"                     // 無い種類
            ."12/1,100,,,\n";                         // 別の月
        $this->actingAsPerson($me)->from('/staff/invoice?ym=2026-11')->post('/staff/invoice/csv', ['ym' => '2026-11', 'csv' => $this->upload($csv)])
            ->assertSessionHasErrors();
        $errors = session('errors')->all();
        $this->assertCount(4, $errors);
        $this->assertStringContainsString('11/8', $errors[0]);
        $this->assertStringContainsString('お仕事', $errors[0]);
        $this->assertSame(0, StaffInvoice::where('staff_id', $me->id)->withCount('travels')->value('travels_count') ?? 0);
        $this->assertSame(0, StaffInvoiceItem::count());
    }

    public function test_shift_jis_from_excel_is_read(): void
    {
        $me = $this->staffWithTwoDays();
        $csv = mb_convert_encoding("日付,交通費（往復・円）,区間（駅の名前）\n2026/11/21,640,新宿〜海浜幕張\n", 'SJIS-win', 'UTF-8');
        $this->actingAsPerson($me)->post('/staff/invoice/csv', ['ym' => '2026-11', 'csv' => $this->upload($csv)])->assertSessionHas('ok');
        // Shift_JIS では「〜」が「～」になる（Excel の保存のしかた）。文字が化けていないことを見る。
        $this->assertSame(['新宿', '海浜幕張'], preg_split('/[〜～]/u', StaffInvoice::where('staff_id', $me->id)->first()->travels()->value('memo')));
    }
}
