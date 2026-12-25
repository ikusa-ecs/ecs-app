<?php

namespace Tests\Feature;

use App\Models\ProjectShare;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表の日付の下（実施形態の横）に「巻き取り」「ヨミ」の札を出す（2026-11-12 小沼さん）。
 * 「追加」の札は前からある。ヨミは「確定」以外のときだけ出す。
 */
class AssignSheetHeadTagTest extends TestCase
{
    use RefreshDatabase;

    public function test_巻き取りとヨミの札が出る・確定のヨミは出ない(): void
    {
        $date = Carbon::today()->addDays(10)->format('Y-m-d');
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $a = ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'yomi' => 'Bヨミ', 'category' => '追加案件']);
        ProjectShare::create(['project_id' => $a->id, 'office' => '大阪', 'kind' => '巻き取り']);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'yomi' => '確定']);

        $html = $this->actingAsPerson($me)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        $this->assertStringContainsString('<span class="htag takeover" title="他拠点との巻き取り">大阪が巻き取り</span>', $html);
        $this->assertStringContainsString('<span class="htag yomi" title="ヨミ（受注の見込み）">Bヨミ</span>', $html);
        $this->assertStringContainsString('<span class="htag extra">追加案件</span>', $html);
        $this->assertSame(1, substr_count($html, 'class="htag yomi"'), '確定のヨミまで札になっている');
    }

    public function test_前泊は目立つ札・無はいままでどおり(): void
    {
        // 2026-12-21 🐞 くわえさん「アサイン表の前泊有が見えにくい」
        $date = Carbon::today()->addDays(10)->format('Y-m-d');
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'lodging' => '前泊有']);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'lodging' => '無']);

        $html = $this->actingAsPerson($me)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        $this->assertStringContainsString('<span class="htag lodging">前泊有</span>', $html);
        $this->assertStringContainsString('<span class="htag">無</span>', $html);
        $this->assertSame(1, substr_count($html, 'class="htag lodging"'));
    }

    /** 2026-12-25 🐞#22：ヘルプで人を出すだけの案件は「ヘルプのみ」の色・「D未定」は出さない・空き枠は残す。 */
    public function test_ヘルプだけの案件はヘルプの色でD未定を出さない(): void
    {
        $date = Carbon::today()->addDays(10)->format('Y-m-d');
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        $make = function (string $office, array $shares) use ($date) {
            $p = ProjectFactory::new()->create(['office' => $office, 'start_date' => $date, 'format' => 'オンライン', 'required_count' => 3, 'director_id' => null]);
            foreach ($shares as $o => $kind) {
                ProjectShare::create(['project_id' => $p->id, 'office' => $o, 'kind' => $kind]);
            }

            return $p->id;
        };
        $help = $make('名古屋', ['大阪' => 'ヘルプ', '東京' => 'ヘルプ']);
        $taken = $make('名古屋', ['東京' => '巻き取り']);
        $own = $make('東京', ['名古屋' => 'ヘルプ']);
        $tohoku = $make('東北', ['東京' => 'ヘルプ']);

        $cards = function (string $q = '') use ($me, $date) {
            return collect($this->actingAsPerson($me)->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m').$q)
                ->assertOk()->original->getData()['cards'])->keyBy('id');
        };
        $hasD = fn ($c) => collect($c['blockLines'])->contains(fn ($l) => str_contains(json_encode($l), '"dAuto":true'));

        $c = $cards('&office='.urlencode('東京'));
        $this->assertSame('help', $c[$help]['typeKey']);
        $this->assertFalse($hasD($c[$help]));
        $this->assertFalse($c[$help]['noStaffing']);   // 人は出す＝黄色い枠は残る
        foreach ([$taken => 'online', $own => 'online', $tohoku => 'tohoku'] as $id => $type) {
            $this->assertSame($type, $c[$id]['typeKey'], $id);
            $this->assertTrue($hasD($c[$id]), $id);
        }

        // 登録した拠点（名古屋）で見れば、いつもどおり
        $c = $cards('&office='.urlencode('名古屋'));
        $this->assertSame('online', $c[$help]['typeKey']);
        $this->assertTrue($hasD($c[$help]));
    }
}
