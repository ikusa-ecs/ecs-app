<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ProjectFinance;
use App\Models\SfProduct;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 2026-12-14 小沼さん
 *  ・収支一覧の絞り込み（入力状況・担当者・自分が営業担当・自分がD）
 *  ・Salesforce商品の対応表に、商品を1件だけ手で足す
 */
class FinanceListFilterAndSfAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_収支一覧を入力状況_担当者_自分の担当で絞り込める(): void
    {
        $me = PersonFactory::new()->create(['office' => '東京', 'name' => '小沼 太郎']);
        $other = PersonFactory::new()->create(['office' => '東京', 'name' => '関根 花子']);
        $date = Carbon::today()->addDays(3)->format('Y-m-d');
        $month = Carbon::parse($date)->format('Y-m');

        $mySales = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'sales_owners' => ['小沼　太郎']]);
        $myD = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'sales_owners' => ['関根 花子']]);
        $none = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'sales_owners' => []]);
        Assignment::create(['project_id' => $myD->id, 'staff_id' => $me->id, 'role' => 'D', 'status' => '確定', 'date' => $date]);
        ProjectFinance::create(['project_id' => $none->id, 'revenue' => 100000, 'items' => ['highway' => ['amount' => 1000]]]);

        $ids = fn (string $q) => collect($this->actingAsPerson($me)->get("/finance-list?month={$month}{$q}")
            ->assertOk()->original->getData()['rows'])->pluck('id')->sort()->values()->all();

        $this->assertSame([$mySales->id], $ids('&mine=sales'));   // 全角スペースの違いは同じ人とみなす
        $this->assertSame([$myD->id], $ids('&mine=d'));
        $this->assertSame([$none->id], $ids('&status=filled'));
        $this->assertSame(collect([$mySales->id, $myD->id])->sort()->values()->all(), $ids('&status=unfilled'));
        $this->assertSame(collect([$myD->id])->all(), $ids('&person=' . urlencode('関根 花子')));
        $this->assertCount(3, $ids(''));

        // 絞り込んだときは合計もその分だけ・選択肢に担当者が出る
        $data = $this->actingAsPerson($me)->get("/finance-list?month={$month}&status=filled")->original->getData();
        $this->assertSame(100000, $data['summary']['revenue']);
        $this->assertSame(3, $data['totalInMonth']);
        $this->assertContains('関根 花子', $data['people']->all());
        $this->actingAsPerson($me)->get("/finance-list?month={$month}&mine=d")->assertOk()
            ->assertSee('自分がD')->assertSee('絞り込み中')->assertSee('絞り込みをやめる');
        $this->actingAsPerson($me)->get("/finance-list/export.csv?month={$month}&mine=d")->assertOk();
    }

    public function test_SF商品を1件だけ足せる_同じIdは足さない_スタッフや社員は使えない(): void
    {
        $manager = PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($manager)->post('/sf-products/add', [
            'sf_product_id' => '01tTL00001HkOgAYAV', 'name' => '社員-1グランプリ（ビジパ）',
        ])->assertRedirect('/sf-products?show=all');
        $this->actingAsPerson($manager)->get('/sf-products?show=all')->assertOk()->assertSee('商品を1件だけ足す')->assertSee('社員-1グランプリ');

        $p = SfProduct::where('sf_product_id', '01tTL00001HkOgAYAV')->first();
        $this->assertNotNull($p);
        $this->assertSame('ビジパ', $p->family);
        $this->assertSame(SfProduct::PENDING, $p->handling);

        // 同じIdは2つにならない
        $this->actingAsPerson($manager)->post('/sf-products/add', ['sf_product_id' => '01tTL00001HkOgAYAV', 'name' => '別名']);
        $this->assertSame(1, SfProduct::where('sf_product_id', '01tTL00001HkOgAYAV')->count());
        $this->assertSame('社員-1グランプリ（ビジパ）', SfProduct::where('sf_product_id', '01tTL00001HkOgAYAV')->value('name'));

        // Idの形が違えば断る
        $this->actingAsPerson($manager)->post('/sf-products/add', ['sf_product_id' => 'abc', 'name' => 'x'])->assertSessionHasErrors('sf_product_id');

        // 一般社員は使えない
        $emp = PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($emp)->post('/sf-products/add', ['sf_product_id' => '01tTL00001HkOgAZZZ', 'name' => 'y'])->assertForbidden();
        $this->assertSame(0, SfProduct::where('sf_product_id', '01tTL00001HkOgAZZZ')->count());
    }
}
