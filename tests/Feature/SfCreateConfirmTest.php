<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Support\SfCreateConfirm;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * SFの商談を登録したあとの「カレンダーとフォルダの確認の一覧」（2026-12-21 小沼さん
 * 「チェックが入ってるカレンダーとフォルダが一覧に並んであってるかを確認して、間違ってたらそこで編集できて、OKで作成にしたい」）。
 * 中身の正本＝App\Support\SfCreateConfirm。Googleにつながる部分は SfInboxOfficeMypageTest・ProjectDriveFolderTest で確かめる。
 */
class SfCreateConfirmTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): Person
    {
        return PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false, 'email' => 'sample-sales@example.com']);
    }

    private function item(int $n): SfInboxItem
    {
        return SfInboxItem::where('sf_opportunity_id', sprintf('006SAMPLE%09d', $n))->firstOrFail();
    }

    private function manager(): Person
    {
        return PersonFactory::new()->create(['name' => '管理者', 'permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
    }

    /** 案件登録フォームに送る最低限の内容（ProjectShareFromFormTest と同じ）。 */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'ikusa_count' => '5', 'intent' => 'publish', 'content_names' => '水合戦', 'client' => 'テスト株式会社',
            'start_date' => Carbon::today()->copy()->addDays(20)->toDateString(), 'required_count' => 8, 'office' => '東京',
        ], $extra);
    }

    public function test_まとめて登録でチェックがあれば_選んだ全部の案件を確認の一覧に並べる(): void
    {
        SfInboxSample::seed();
        $owner = $this->owner();

        $res = $this->actingAsPerson($owner)->post('/mypage/sf-inbox/bulk-register', [
            'ids' => [$this->item(1)->id, $this->item(3)->id], 'with_calendar' => '1', 'with_folder' => '1',
        ]);
        $ids = [$this->item(1)->project_id, $this->item(3)->project_id];
        $this->assertNotContains(null, $ids);
        $url = SfCreateConfirm::url($ids, true, true, 'mypage');
        $res->assertRedirect($url)->assertSessionHas('status', fn ($m) => str_contains($m, '2件登録しました'));

        $page = $this->actingAsPerson($owner)->get($url)->assertOk()
            ->assertSee('まだカレンダーの予定とドライブのフォルダは作っていません')
            ->assertSee('OK・作成');
        foreach ($ids as $id) {
            $page->assertSee('/project-form?project='.urlencode($id).'&return_to=', false);
        }
    }

    public function test_チェックが無ければ今までどおりマイページに戻る(): void
    {
        SfInboxSample::seed();
        $this->actingAsPerson($this->owner())->post('/mypage/sf-inbox/bulk-register', ['ids' => [$this->item(1)->id]])
            ->assertRedirect('/mypage');
    }

    public function test_直すから来た編集画面は_保存すると確認の一覧に戻る(): void
    {
        $me = $this->manager();
        $this->actingAsPerson($me)->post('/project-form', $this->payload());
        $p = Project::firstOrFail();
        $url = SfCreateConfirm::url([$p->id], true, true, 'mypage');

        $this->actingAsPerson($me)->get('/project-form?project='.urlencode($p->id).'&return_to='.urlencode($url))
            ->assertOk()->assertSee('name="return_to"', false)->assertSee('カレンダーとフォルダの確認');

        $this->actingAsPerson($me)->post('/project-form', $this->payload([
            'project_id' => $p->id, 'client' => '直した株式会社', 'return_to' => $url,
        ]))->assertRedirect($url)->assertSessionHas('status');
        $this->assertSame('直した株式会社', $p->fresh()->client);

        // 一覧には直した中身が出る
        $this->actingAsPerson($me)->get($url)->assertSee('直した株式会社');
    }

    public function test_戻り先は確認の一覧だけ_ほかのURLは無視して今までどおり一覧へ(): void
    {
        $me = $this->manager();
        $this->actingAsPerson($me)->post('/project-form', $this->payload());
        $p = Project::firstOrFail();

        foreach (['https://example.com/x', '//example.com', '/projects?x=1', '/sf-create-confirmx'] as $bad) {
            $this->actingAsPerson($me)->post('/project-form', $this->payload(['project_id' => $p->id, 'return_to' => $bad]))
                ->assertRedirect('/projects');
            $this->actingAsPerson($me)->get('/project-form?project='.urlencode($p->id).'&return_to='.urlencode($bad))
                ->assertDontSee('name="return_to"', false);
        }
    }

    public function test_作るものにチェックが無ければ何もしない(): void
    {
        $me = $this->manager();
        $url = SfCreateConfirm::url(['P-X'], true, false, 'mypage');
        $this->actingAsPerson($me)->post('/sf-create-confirm/run', ['self' => $url])
            ->assertRedirect($url)->assertSessionHas('error');
    }

    public function test_ほかの拠点の案件は作れない(): void
    {
        $this->actingAsPerson($this->manager())->post('/project-form', $this->payload());
        $p = Project::firstOrFail();
        $osaka = PersonFactory::new()->create(['name' => '大阪の人', 'office' => '大阪', 'must_onboard' => false]);
        $url = SfCreateConfirm::url([$p->id], true, true, 'mypage');

        $this->actingAsPerson($osaka)->get($url)->assertOk()->assertSee('この案件は作れません')->assertDontSee('class="cf-edit"', false);
        $this->actingAsPerson($osaka)->post('/sf-create-confirm/run', ['self' => $url, 'cal_ids' => [$p->id], 'folder_ids' => [$p->id]])
            ->assertSessionHas('done_lines', fn ($l) => str_contains(implode('', $l), 'この案件は作れません'));
        $this->assertNull($p->fresh()->drive_folder_id);
    }

    public function test_見つからない案件はその旨を出す(): void
    {
        $this->actingAsPerson($this->manager())->get(SfCreateConfirm::url(['P-NONE'], true, false, 'mypage'))
            ->assertOk()->assertSee('案件 P-NONE が見つかりません');
    }

    public function test_スタッフは開けない(): void
    {
        $staff = PersonFactory::new()->staff()->create(['must_onboard' => false]);
        $res = $this->actingAsPerson($staff)->get(SfCreateConfirm::url(['P-X'], true, false, 'mypage'));
        $this->assertContains($res->status(), [302, 403]);
        $this->assertStringNotContainsString('OK・作成', (string) $res->getContent());
    }
}
