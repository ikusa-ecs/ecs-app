<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectHistory;
use App\Models\ProjectShare;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 登録拠点と拠点のヘルプ・巻き取りを、他拠点依頼表に合わせるデータ直し（2026-12-16）。 */
class FixOfficesByIraiSheetTest extends TestCase
{
    use RefreshDatabase;

    private function runFix(): void
    {
        (require database_path('migrations/2026_12_16_000002_fix_offices_by_irai_sheet.php'))->up();
    }

    private function shares(string $id): array
    {
        return ProjectShare::where('project_id', $id)->pluck('kind', 'office')->sort()->all();
    }

    public function test_突き合わせたときのままなら依頼表に合わせる(): void
    {
        // P-2026-0007：依頼表 No.729「大阪→東京 巻き取り」。ECSは東京の案件に「東京 巻き取り」が付いていた。
        ProjectFactory::new()->create(['id' => 'P-2026-0007', 'office' => '東京']);
        ProjectShare::create(['project_id' => 'P-2026-0007', 'office' => '東京', 'kind' => '巻き取り']);
        // P-2026-1288：依頼表 No.743「名古屋→大阪 ヘルプ」。ECSは名古屋の案件で印なし。
        ProjectFactory::new()->create(['id' => 'P-2026-1288', 'office' => '名古屋']);

        $this->runFix();

        $this->assertSame('大阪', Project::find('P-2026-0007')->office);
        $this->assertSame(['東京' => '巻き取り'], $this->shares('P-2026-0007'));
        $this->assertSame('名古屋', Project::find('P-2026-1288')->office);
        $this->assertSame(['大阪' => 'ヘルプ'], $this->shares('P-2026-1288'));

        $h = ProjectHistory::where('project_id', 'P-2026-0007')->where('field', 'office')->first();
        $this->assertSame('東京', $h->old_value);
        $this->assertSame('大阪', $h->new_value, '登録拠点の変更は編集履歴に残る');
        $this->assertSame(1, ProjectHistory::where('project_id', 'P-2026-1288')->where('field', 'project_shares')->count());

        // 2回流しても同じ。
        $this->runFix();
        $this->assertSame(1, ProjectHistory::where('project_id', 'P-2026-1288')->where('action', 'updated')->count());
    }

    public function test_そのあと誰かが直していたら触らない(): void
    {
        // 名古屋の案件に、人がもう「東京 ヘルプ」を付けていた（突き合わせたときと違う）。
        ProjectFactory::new()->create(['id' => 'P-2026-1288', 'office' => '名古屋']);
        ProjectShare::create(['project_id' => 'P-2026-1288', 'office' => '東京', 'kind' => 'ヘルプ']);
        // 登録拠点がもう変わっていた。
        ProjectFactory::new()->create(['id' => 'P-2026-0007', 'office' => '福岡']);

        $this->runFix();

        $this->assertSame(['東京' => 'ヘルプ'], $this->shares('P-2026-1288'));
        $this->assertSame('福岡', Project::find('P-2026-0007')->office);
        $this->assertSame(0, ProjectHistory::whereIn('project_id', ['P-2026-1288', 'P-2026-0007'])->where('action', 'updated')->count());
    }
}
