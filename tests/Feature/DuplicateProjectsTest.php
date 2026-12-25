<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectHistory;
use App\Models\SfInboxItem;
use App\Support\BoardBulkDelete;
use App\Support\DuplicateProjects;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 二重登録の注意と、案件を消した記録（🐞#21・2026-12-25 小沼さん）。 */
class DuplicateProjectsTest extends TestCase
{
    use RefreshDatabase;

    private function me(string $permission = 'employee', string $office = '東京')
    {
        return PersonFactory::new()->create(['permission' => $permission, 'office' => $office, 'must_onboard' => false, 'name' => '山田 太郎']);
    }

    private function project(array $over = []): Project
    {
        return ProjectFactory::new()->create($over + ['office' => '東京', 'start_date' => '2027-01-20', 'client' => '株式会社ＫＢＣ', 'content_names' => ['水合戦']]);
    }

    public function test_同じ日と同じ会社だけを見つける(): void
    {
        $p = $this->project();
        $this->project(['start_date' => '2027-01-21']);
        $this->project(['client' => '別の会社']);
        $this->project(['is_cancelled' => true]);
        $ids = fn (...$a) => DuplicateProjects::find(...$a)->pluck('id')->all();

        $this->assertSame([$p->id], $ids(['2027-01-20'], 'KBC様'), '全角半角・株式会社・様のちがいは同じ会社');
        $this->assertCount(2, $ids(['2027-01-20', '2027-01-21'], 'KBC'), '連日はどの日も見る');
        $this->assertSame([], $ids(['2027-01-22'], 'KBC'));
        foreach (['', null, '未定', '顧客名なし'] as $c) {
            $this->assertSame([], $ids(['2027-01-20'], $c));
        }
        $this->assertSame([], $ids(['', 'こわれた日付', ['x']], 'KBC'));

        // 本番に結ぶ設営・リハは、その本番も、同じ本番に結んだほかの日も出さない
        $setup = $this->project(['date_type' => '前日設営', 'parent_project_id' => $p->id]);
        $this->assertSame([], $ids(['2027-01-20'], 'KBC', $p->id));
        $this->assertSame([], $ids(['2027-01-20'], 'KBC', $setup->id));
    }

    public function test_画面からの問い合わせ(): void
    {
        $p = $this->project(['status' => '下書き']);
        $this->actingAsPerson($this->me())->getJson('/project-form/duplicates?client=KBC&dates[]=2027-01-20')
            ->assertOk()->assertExactJson(['rows' => ['1/20 水合戦（東京・'.$p->id.'・下書き）']]);
        $this->getJson('/project-form/duplicates')->assertOk()->assertExactJson(['rows' => []]);
        $this->getJson('/project-form/duplicates?client[]=a&dates=x&parent[]=b')->assertOk()->assertExactJson(['rows' => []]);
    }

    public function test_スタッフは問い合わせできない(): void
    {
        $this->project();
        $staff = PersonFactory::new()->create(['permission' => 'staff', 'office' => '東京', 'must_onboard' => false]);
        $r = $this->actingAsPerson($staff)->getJson('/project-form/duplicates?client=KBC&dates[]=2027-01-20');
        $this->assertNotSame(200, $r->status());
    }

    public function test_Salesforceの取り込み待ちのカードに注意が出る(): void
    {
        SfInboxSample::seed();
        $me = $this->me('manager');
        $html = fn () => $this->actingAsPerson($me)->get('/sf-inbox?show=waiting&office=all')->assertOk()->getContent();
        $this->assertStringNotContainsString('もうECSにあります', $html());

        $made = null;
        foreach (SfInboxItem::where('status', SfInboxItem::WAITING)->get() as $item) {
            $v = \App\Support\SfInboxDraft::previewFor($item);
            if (! empty($v['date']) && ! empty($v['client'])) {
                $made = $this->project(['start_date' => $v['date'], 'client' => $v['client']]);
                break;
            }
        }
        $this->assertNotNull($made, '見本に、日付と会社の入った商談がある');
        $this->assertStringContainsString('もうECSにあります', $html());
        $this->assertStringContainsString($made->id.'）', $html());
    }

    public function test_消した記録が残り_自分の拠点なら見える(): void
    {
        $me = $this->me('admin');
        $p = $this->project(['project_name' => '消える案件']);
        $kid = $this->project(['project_name' => 'つられて消える設営', 'date_type' => '前日設営', 'parent_project_id' => $p->id]);
        $this->actingAsPerson($me)->post('/projects/'.$p->id.'/delete')->assertRedirect();
        $this->assertNull(Project::find($p->id));

        $rows = ProjectHistory::where('action', 'deleted')->orderBy('project_id')->get();
        $this->assertEqualsCanonicalizing([$p->id, $kid->id], $rows->pluck('project_id')->all());
        $h = $rows->firstWhere('project_id', $p->id);
        $this->assertSame(['山田 太郎', '消える案件', '2027/1/20・株式会社ＫＢＣ様', '登録拠点：東京'],
            [$h->person_name, $h->project_name, $h->old_value, $h->field_label]);

        $this->actingAsPerson($this->me())->get('/project-history')->assertOk()
            ->assertSee('この案件を削除しました')->assertSee('2027/1/20・株式会社ＫＢＣ様')->assertSee('今は無い案件')
            ->assertDontSee('href="/project-form?project='.$p->id.'"', false);
        $this->actingAsPerson($this->me('employee', '大阪'))->get('/project-history')->assertOk()->assertDontSee('この案件を削除しました');
    }

    public function test_まとめて削除も記録が残る(): void
    {
        BoardBulkDelete::setEnabled(true);
        $a = $this->project();
        $b = $this->project(['office' => '東北']);
        $this->actingAsPerson($this->me('admin'))->postJson('/projects/bulk-delete', ['ids' => [$a->id, $b->id], 'preview' => true])->assertOk();
        $this->assertSame(0, ProjectHistory::where('action', 'deleted')->count(), '下見では残さない');
        $this->postJson('/projects/bulk-delete', ['ids' => [$a->id, $b->id]])->assertOk();
        $this->assertSame(2, ProjectHistory::where('action', 'deleted')->count());
        $this->actingAsPerson($this->me())->get('/project-history')->assertSee('登録拠点：東北');   // 東北は東京の画面に出す
    }
}
