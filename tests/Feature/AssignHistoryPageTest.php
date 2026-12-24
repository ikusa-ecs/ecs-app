<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Project;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * お客様別のアサイン履歴（/assign-history）。会社をしぼらずに開いても、50社ずつに分けて出す（2026-12-24）。
 * 全部を一度に読むと、本番ではメモリが足りず500になっていた。
 */
class AssignHistoryPageTest extends TestCase
{
    use RefreshDatabase;

    private function assigned(string $id, string $client, string $status = '確定', bool $cancelled = false): void
    {
        Project::create(['id' => $id, 'project_name' => '案件'.$id, 'client' => $client, 'start_date' => '2026-10-01',
            'office' => '東京', 'is_cancelled' => $cancelled]);
        Assignment::create(['project_id' => $id, 'staff_id' => 'S-1', 'date' => '2026-10-01', 'role' => 'D', 'status' => $status]);
    }

    public function test_50社ずつに分けて_案件の多い順_会社名なしは最後に出す(): void
    {
        PersonFactory::new()->staff()->create(['id' => 'S-1', 'name' => '常連の人']);
        for ($i = 1; $i <= 51; $i++) {
            $this->assigned('P-'.$i, sprintf('会社%02d', $i));
        }
        $this->assigned('P-60', '会社51');       // 会社51だけ2件＝いちばん上
        $this->assigned('P-61', '');
        $this->assigned('P-62', '');
        $this->assigned('P-63', '');             // 会社名なしは3件あっても最後
        $this->assigned('P-70', '外した会社', 'キャンセル');
        $this->assigned('P-71', '中止の会社', '確定', true);
        $me = PersonFactory::new()->create(['permission' => 'admin', 'must_onboard' => false]);

        $r = $this->actingAsPerson($me)->get('/assign-history')->assertOk()->assertSee('全52社のうち 1〜50社目')->assertSee('次の50社');
        $this->assertCount(50, $r->viewData('clients'));
        $this->assertSame(['会社51', 2], [$r->viewData('clients')[0]['label'], count($r->viewData('clients')[0]['projects'])]);
        $this->assertSame('常連の人', $r->viewData('clients')[0]['regulars'][0]['name']);
        $this->assertCount(52, $r->viewData('clientNames'));   // えらぶ欄には全部の会社（外した・中止は出ない）

        $r = $this->actingAsPerson($me)->get('/assign-history?page=2')->assertOk()->assertSee('全52社のうち 51〜52社目')->assertSee('前の50社');
        $this->assertSame(['会社50', '（クライアント未設定）'], $r->viewData('clients')->pluck('label')->all());

        // 会社でしぼっても、えらぶ欄からほかの会社へ移れる
        $r = $this->actingAsPerson($me)->get('/assign-history?client='.urlencode('会社03'))->assertOk()->assertSee('1 社を表示')->assertDontSee('次の50社');
        $this->assertSame(['会社03'], $r->viewData('clients')->pluck('label')->all());
        $this->assertCount(52, $r->viewData('clientNames'));
        $this->actingAsPerson($me)->get('/assign-history?client='.urlencode('（クライアント未設定）'))->assertOk()->assertSee('案件 3 件');
        $this->actingAsPerson($me)->get('/assign-history?client=nai')->assertOk()->assertSee('まだアサイン履歴がありません');
        $this->actingAsPerson($me)->get('/assign-history?page=99')->assertOk()->assertSee('51〜52社目');
    }
}
