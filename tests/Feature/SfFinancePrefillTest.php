<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectFinance;
use App\Models\SfInboxItem;
use App\Support\FinanceItems;
use App\Support\FinanceReminderService;
use App\Support\SfInboxRegister;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * SFの商談を案件に登録したとき、収支の売上にSFの金額を「仮」で入れる（2026-12-04 小沼さん）。
 *  ・SFの金額は税込 → 税抜き（÷1.1・切り捨て）で入れる。入れるのは初日（親）の案件だけ。
 *  ・人が入れた売上は上書きしない。
 *  ・「仮(SF)」の売上だけでは入力済みにしない（経費が入るまでは未入力あつかい）＝リマインドも止めない。
 *  ・人が収支入力で保存したら「仮」の印は消える。
 */
class SfFinancePrefillTest extends TestCase
{
    use RefreshDatabase;

    /** 見本の1件目（東京・2027-01-20）を、金額・日数を変えて使う。 */
    private function item(int $amount = 110000, int $days = 1): SfInboxItem
    {
        SfInboxSample::seed();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000001')->firstOrFail();
        $item->update(['payload' => array_merge($item->payload, ['Amount' => $amount, 'kaisainissu__c' => $days])]);

        return $item;
    }

    public function test_税込110000円は税抜き100000円で初日の案件だけに仮で入る(): void
    {
        $r = SfInboxRegister::register($this->item(110000, 3), '東京', null);
        $this->assertTrue($r['ok']);
        $this->assertStringContainsString('100,000円 を仮に入れました', $r['message']);
        $this->assertSame(3, Project::count());

        $fin = ProjectFinance::where('project_id', $r['project_id'])->firstOrFail();
        $this->assertSame(100000, $fin->revenue);
        $this->assertSame(ProjectFinance::SOURCE_SF, $fin->revenue_source);
        $this->assertSame(110000, $fin->revenue_sf_amount);

        // 2日目・3日目には入れない（商談の金額は連日ぶんまとめての額）
        $this->assertSame(1, ProjectFinance::count());
    }

    public function test_金額が空なら入れない(): void
    {
        SfInboxSample::seed();
        $item = SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000001')->firstOrFail();
        $item->update(['payload' => array_merge($item->payload, ['Amount' => null])]);
        $this->assertTrue(SfInboxRegister::register($item, '東京', null)['ok']);
        $this->assertSame(0, ProjectFinance::count());
    }

    public function test_人が入れた売上は上書きしない(): void
    {
        // 次に発番される案件ID（2027年の1件目）に、すでに人が売上を入れていた場合
        ProjectFinance::create(['project_id' => 'P-2027-0001', 'revenue' => 55555, 'items' => []]);
        $r = SfInboxRegister::register($this->item(), '東京', null);
        $this->assertSame('P-2027-0001', $r['project_id']);

        $fin = ProjectFinance::where('project_id', 'P-2027-0001')->firstOrFail();
        $this->assertSame(55555, $fin->revenue);
        $this->assertNull($fin->revenue_source);
    }

    public function test_仮の売上だけでは入力済みにしない_経費が入れば入力済み(): void
    {
        $fin = new ProjectFinance(['revenue' => 100000, 'items' => [], 'revenue_source' => ProjectFinance::SOURCE_SF]);
        $this->assertFalse(FinanceItems::isFilledFinance($fin));

        $fin->items = ['staff_real' => ['qty' => 2]];
        $this->assertTrue(FinanceItems::isFilledFinance($fin));

        // 印の無い（人が入れた）売上は今までどおり入力済み
        $this->assertTrue(FinanceItems::isFilledFinance(new ProjectFinance(['revenue' => 100000, 'items' => []])));
        $this->assertTrue(FinanceItems::isFilled(100000, []));
        $this->assertFalse(FinanceItems::isFilledFinance(null));
    }

    public function test_仮の売上だけの案件にはリマインドが届く(): void
    {
        $project = ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(14)->format('Y-m-d')]);
        ProjectFinance::create([
            'project_id' => $project->id, 'revenue' => 100000, 'items' => [],
            'revenue_source' => ProjectFinance::SOURCE_SF, 'revenue_sf_amount' => 110000,
        ]);

        $ids = collect(app(FinanceReminderService::class)->collectCases())->pluck('id')->all();
        $this->assertSame([$project->id], $ids);
    }

    public function test_収支入力で保存すると仮の印が消える_画面には注意書きの元が渡る(): void
    {
        $me = PersonFactory::new()->create();
        $p = ProjectFactory::new()->create(['sales_owners' => [$me->name]]);
        ProjectFinance::create([
            'project_id' => $p->id, 'revenue' => 100000, 'items' => [],
            'revenue_source' => ProjectFinance::SOURCE_SF, 'revenue_sf_amount' => 110000,
        ]);

        // 画面には、SFの金額（税込）が渡る＝注意書きが出る
        $this->actingAsPerson($me)->get('/mypage-finance?case='.urlencode($p->id))
            ->assertOk()
            ->assertSee('revSfNote', false)
            ->assertViewHas('finances', fn ($f) => ($f[$p->id]['sfAmount'] ?? null) === 110000);

        $this->actingAsPerson($me)
            ->postJson('/mypage-finance/save', ['project_id' => $p->id, 'revenue' => 100000, 'items' => []])
            ->assertOk();

        $fin = ProjectFinance::where('project_id', $p->id)->firstOrFail();
        $this->assertNull($fin->revenue_source);
        $this->assertTrue(FinanceItems::isFilledFinance($fin));
    }

    public function test_収支一覧に仮SFの札が出て未入力に数える(): void
    {
        $boss = PersonFactory::new()->manager()->create(['must_onboard' => false]);
        $p = ProjectFactory::new()->create(['start_date' => Carbon::today()->subDays(2)->format('Y-m-d')]);
        ProjectFinance::create([
            'project_id' => $p->id, 'revenue' => 100000, 'items' => [],
            'revenue_source' => ProjectFinance::SOURCE_SF, 'revenue_sf_amount' => 110000,
        ]);

        $this->actingAsPerson($boss)->get('/finance-list?month='.Carbon::today()->subDays(2)->format('Y-m').'&office=all')
            ->assertOk()
            ->assertSee('仮(SF)');
    }
}
