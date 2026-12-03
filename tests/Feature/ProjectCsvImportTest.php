<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Project;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * 案件CSV一括取込（POST /project-import → ProjectController@import）の結合テスト。
 *
 * 仕様書 IT-CSV-01 / IT-CSV-02 / IT-CSV-03 に対応。
 * import() の実装に合わせ、見出し行に日本語の列名を持つCSVを作って投げる。
 * 必須3項目＝「案件名」「開催日(YYYY-MM-DD)」「運営人数(1以上の整数)」。
 * コンテンツ名は案件名から発番/紐づけされ、project.content_ids に入る。
 */
class ProjectCsvImportTest extends TestCase
{
    use RefreshDatabase;

    /** テスト用CSVを組み立てる（1行目＝見出し、以降＝データ行）。 */
    private function makeCsv(array $header, array $rows): string
    {
        $lines = [implode(',', $header)];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        return implode("\n", $lines);
    }

    /** IT-CSV-01：有効な行を2件含むCSV → projects に2件作成される。 */
    public function test_valid_csv_imports_projects(): void
    {
        $user = PersonFactory::new()->create();

        $csv = $this->makeCsv(
            ['案件名', '開催日', '運営人数'],
            [
                ['謎解き脱出ゲーム', '2026-07-20', '5'],
                ['サバイバルゲーム', '2026-08-15', '8'],
            ]
        );
        $file = UploadedFile::fake()->createWithContent('cases.csv', $csv);

        $response = $this->actingAsPerson($user)
            ->post('/project-import', ['csv' => $file]);

        $response->assertRedirect('/projects');
        $this->assertSame(2, Project::count());

        $p1 = Project::where('project_name', '謎解き脱出ゲーム')->first();
        $this->assertNotNull($p1);
        $this->assertSame(5, $p1->required_count);
        $this->assertStringStartsWith('2026-07-20', $p1->start_date->format('Y-m-d'));

        $p2 = Project::where('project_name', 'サバイバルゲーム')->first();
        $this->assertNotNull($p2);
        $this->assertSame(8, $p2->required_count);
        $this->assertStringStartsWith('2026-08-15', $p2->start_date->format('Y-m-d'));
    }

    /** 音響機材の旧い名前（SANWA・クラシックプロ）は、カレンダー表記の今の名前で入る（2026-12-03 小沼さん）。 */
    public function test_old_audio_names_are_imported_with_calendar_names(): void
    {
        $user = PersonFactory::new()->create();
        $csv = $this->makeCsv(['案件名', '開催日', '運営人数', '音響機材'], [
            ['音響の旧名A', '2026-07-20', '5', 'SANWA+会場音響'],
            ['音響の旧名B', '2026-07-21', '5', 'クラシックプロ中'],
        ]);
        $this->actingAsPerson($user)->post('/project-import', ['csv' => UploadedFile::fake()->createWithContent('cases.csv', $csv)])
            ->assertRedirect('/projects');

        $this->assertSame('サンワ+会場音響', Project::where('project_name', '音響の旧名A')->value('audio_equipment'));
        $this->assertSame('CLASSIC PRO中', Project::where('project_name', '音響の旧名B')->value('audio_equipment'));
    }

    /**
     * IT-CSV-02：必須項目が欠けた行はスキップされ、正常行だけ登録される。
     *
     * ⚠ 2026-09-08 baba要望で**運営人数は必須をやめた**（空欄なら参加人数とコンテンツから
     *   「仮」の人数を入れる）。必須は「案件名」と「開催日」の2つ。
     *   仮の人数の中身は tests/Feature/RequiredCountEstimateTest.php で見張っている。
     */
    public function test_rows_missing_required_fields_are_skipped(): void
    {
        $user = PersonFactory::new()->create();

        // 1件目=正常 / 2件目=開催日なし / 3件目=運営人数なし（＝仮で入る）
        $csv = $this->makeCsv(
            ['案件名', '開催日', '運営人数'],
            [
                ['正常案件', '2026-07-20', '5'],
                ['開催日欠け', '', '5'],
                ['人数欠け', '2026-08-15', ''],
            ]
        );
        $file = UploadedFile::fake()->createWithContent('cases.csv', $csv);

        $response = $this->actingAsPerson($user)
            ->post('/project-import', ['csv' => $file]);

        $response->assertRedirect('/projects');
        // 登録されるのは「正常案件」と「人数欠け」の2件（開催日が無い行だけ落ちる）。
        $this->assertSame(2, Project::count());
        $this->assertNotNull(Project::where('project_name', '正常案件')->first());
        $this->assertNull(Project::where('project_name', '開催日欠け')->first());

        // 人数が空の行は入る＝運営人数は「仮」で最少の5名。
        $noCount = Project::where('project_name', '人数欠け')->first();
        $this->assertNotNull($noCount, '運営人数が空だと取り込めていない');
        $this->assertSame(5, (int) $noCount->required_count);
        $this->assertTrue((bool) $noCount->count_tentative);
    }

    /** IT-CSV-03：コンテンツ名（案件名）が台帳につながる（台帳に無ければ単発・取込では台帳を増やさない＝2026-09-29）。 */
    public function test_content_name_is_linked_to_content_id(): void
    {
        $user = PersonFactory::new()->create();

        $csv = $this->makeCsv(
            ['案件名', '開催日', '運営人数'],
            [
                ['謎解き脱出ゲーム', '2026-07-20', '5'],
            ]
        );
        $file = UploadedFile::fake()->createWithContent('cases.csv', $csv);

        $this->actingAsPerson($user)
            ->post('/project-import', ['csv' => $file])
            ->assertRedirect('/projects');

        // ⚠ 2026-09-29 から、取込では台帳に足さない（baba「コンテンツは量産しないでほしい」）。
        //   台帳に無い名前は「単発」として案件に文字で残る。
        $this->assertNull(Content::where('content_name', '謎解き脱出ゲーム')->first(), '取込で台帳が増えている');
        $project = Project::where('project_name', '謎解き脱出ゲーム')->first();
        $this->assertNotNull($project);
        $this->assertSame(['謎解き脱出ゲーム'], $project->content_names);

        // 台帳にあるコンテンツは、書き方が少し違っても・複数書いてあってもつながる。
        $a = Content::create(['id' => 'CT-900', 'content_name' => '謎パ', 'active' => true]);
        $b = Content::create(['id' => 'CT-901', 'content_name' => '格付けバトル', 'active' => true]);
        $csv2 = $this->makeCsv(['案件名', '開催日', '運営人数'], [['謎パ・格付け バトル', '2026-07-21', '5']]);
        $this->actingAsPerson($user)
            ->post('/project-import', ['csv' => UploadedFile::fake()->createWithContent('cases2.csv', $csv2)])
            ->assertRedirect('/projects');
        $p2 = Project::whereDate('start_date', '2026-07-21')->first();
        $this->assertSame([$a->id, $b->id], $p2->content_ids, '2つのコンテンツにつながる');
        $this->assertSame(2, Content::count(), '台帳は増えない');
    }
}
