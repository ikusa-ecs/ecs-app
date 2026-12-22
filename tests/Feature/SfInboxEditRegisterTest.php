<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Models\SfProduct;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SFの受信箱の「✏ 編集」→ 直しをとっておく → 「案件として登録」で直した値の案件（2026-12-04 小沼さん・正本＝App\Support\SfInboxDraft）。
 * まとめて登録・まとめて見送り、マイページのカード（最初は閉じる・ヨミと「直しあり」の札）も見る。
 *
 * 見本：1=東京・Aヨミ（チャンバラ合戦の商品・CT-001につなぐ）／2=大阪・確定／3=拠点が分からない・Bヨミ／4=拠点空欄。担当営業はみな sample-sales@example.com。
 */
class SfInboxEditRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SfInboxSample::seed();
        Content::create(['id' => 'CT-001', 'content_name' => 'チャンバラ合戦']);
        Content::create(['id' => 'CT-002', 'content_name' => 'ヒラクエ']);
        SfProduct::create(['sf_product_id' => '01tTL00000GeaGTYAZ', 'name' => 'チャンバラ合戦（合戦・運動）', 'handling' => SfProduct::CONTENT, 'content_id' => 'CT-001']);
        SfProduct::create(['sf_product_id' => '01tTL00000GeaGjYAJ', 'name' => 'エアー遊具（合戦・運動）', 'handling' => SfProduct::IGNORE]);
    }

    private function manager(): Person
    {
        return PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false, 'email' => 'boss@example.com']);
    }

    private function owner(): Person
    {
        return PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false, 'email' => 'sample-sales@example.com']);
    }

    private function other(): Person
    {
        return PersonFactory::new()->create(['office' => '東京', 'must_onboard' => false, 'email' => 'someone-else@example.com']);
    }

    private function item(int $n): SfInboxItem
    {
        return SfInboxItem::where('sf_opportunity_id', sprintf('006SAMPLE%09d', $n))->firstOrFail();
    }

    /**
     * 編集画面を開いて、画面がはじめに入れる値（window.ECS_EDIT）を、そのまま保存するときの形にする。
     *
     * @return array<string, mixed>
     */
    private function openForm(Person $me, SfInboxItem $item, string $from): array
    {
        $res = $this->actingAsPerson($me)->get("/project-form?sf_item={$item->id}&from={$from}")->assertOk();
        $E = $res->viewData('editProject');
        $this->assertNull($E['id']);

        $data = array_filter([
            'sf_item_id' => (string) $item->id,
            'sf_from' => $from,
            'intent' => 'publish',
            'content_names' => implode(',', $E['content_names']),
            'oneoff_content_names' => implode(',', $E['oneoff_content_names']),
            'yomi' => $E['yomi'],
            'scale' => $E['scale'],
            'sales_owner' => $E['sales_owner'],
            'agency' => $E['agency'],
            'office' => $E['office'],
            'format' => $E['format'],
            'client' => $E['client'],
            'start_date' => $E['start_date'],
            'start_time' => $E['start_time'],
            'end_time' => $E['end_time'],
            'location' => $E['location'],
            'required_count' => $E['required_count'],
            'count_tentative' => $E['count_tentative'] ? 'on' : null,
            'guest_count' => $E['guest_count'],
            'team_count' => $E['team_count'],
            'note' => $E['note'],
        ], fn ($v) => $v !== null && $v !== '');
        if (! empty($E['sf_series'])) {
            $data['has_series'] = 'on';
            $data['series_dates'] = array_column($E['sf_series'], 'date');
            $data['series_types'] = array_column($E['sf_series'], 'type');
        }

        return $data + ['project_id' => ''];
    }

    // (a) 開いても保存しても案件はできず、受信箱は「待ち」のまま・直しが残る
    public function test_編集を開いても保存しても案件はできず_直しだけ残る(): void
    {
        $owner = $this->owner();
        $item = $this->item(1);
        $res = $this->actingAsPerson($owner)->get("/project-form?sf_item={$item->id}&from=mypage")->assertOk()
            ->assertSee('下書きを直しています')->assertSee('保存しても案件はまだできません')
            ->assertDontSee('既存案件「');
        $this->assertSame(['チャンバラ合戦'], $res->viewData('editProject')['content_names']);
        $this->assertSame('2027-01-20', $res->viewData('editProject')['start_date']);

        $data = $this->openForm($owner, $item, 'mypage');
        $data['content_names'] = 'ヒラクエ';
        $data['start_time'] = '9:00';
        $data['note'] = '駐車場あり';
        $this->actingAsPerson($owner)->post('/project-form', $data)
            ->assertRedirect('/mypage#sf-item-'.$item->id)
            ->assertSessionHas('sf_status', fn ($m) => str_contains($m, '直した内容を保存しました'))
            ->assertSessionHas('sf_open_item', $item->id);

        $this->assertSame(0, Project::count());
        $item->refresh();
        $this->assertSame(SfInboxItem::WAITING, $item->status);
        $this->assertSame('ヒラクエ', $item->edits['attributes']['project_name']);
        $this->assertSame('9:00', $item->edits['attributes']['start_time']);

        // もう一度開くと、直した値が入っている
        $E = $this->actingAsPerson($owner)->get("/project-form?sf_item={$item->id}&from=mypage")->viewData('editProject');
        $this->assertSame(['ヒラクエ'], $E['content_names']);
        $this->assertSame('駐車場あり', $E['note']);

        // 受信箱（管理者）から保存すると受信箱に戻る
        $boss = $this->manager();
        $this->actingAsPerson($boss)->post('/project-form', ['sf_from' => 'inbox'] + $this->openForm($boss, $item, 'inbox'))
            ->assertRedirect('/sf-inbox?show=waiting&office=all#sf-item-'.$item->id)->assertSessionHas('status');
        $this->assertSame(0, Project::count());
    }

    public function test_編集画面の保存も必須欄の決まりは通常と同じ(): void
    {
        $owner = $this->owner();
        $data = $this->openForm($owner, $this->item(1), 'mypage');
        unset($data['content_names']);
        $this->actingAsPerson($owner)->post('/project-form', $data)->assertSessionHasErrors('content_names');
        $this->assertNull($this->item(1)->edits);
    }

    // (b) 直しありで登録 → 直した値で案件 (h) 直しありの札と「SFの値 → 直した値」
    public function test_直しありで登録すると直した値で案件ができる_カードに直しありと差が出る(): void
    {
        $owner = $this->owner();
        $item = $this->item(1);
        $data = $this->openForm($owner, $item, 'mypage');
        $data['content_names'] = 'ヒラクエ';
        $data['start_time'] = '9:00';
        $data['end_time'] = '18:00';
        $data['note'] = '駐車場あり';
        $this->actingAsPerson($owner)->post('/project-form', $data);

        $html = $this->actingAsPerson($owner)->get('/mypage')->assertOk()->getContent();
        $mine = (string) strstr($html, 'id="sfMine"');
        // 閉じた1行に「直しあり」の札、中に「SFの値 → 直した値」
        $this->assertMatchesRegularExpression('/<summary class="sfm-sum">(?:(?!<\/summary>).)*✏ 直しあり/su', $mine);
        $this->assertMatchesRegularExpression('/<th>コンテンツ<\/th><td class="sfx-diff-from">チャンバラ合戦<\/td><td class="sfx-diff-arrow">→<\/td><td class="sfx-diff-to">ヒラクエ<\/td>/u', $mine);
        $this->assertStringContainsString('直しを取り消す', $mine);
        $this->actingAsPerson($this->manager())->get('/sf-inbox?show=waiting')->assertSee('✏ 直しあり')->assertSee('sfx-diff-to', false);

        $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京'])
            ->assertSessionHas('sf_status', fn ($m) => str_contains($m, '直した内容で作りました'));
        $p = Project::firstOrFail();
        $this->assertSame('ヒラクエ', $p->project_name);
        $this->assertSame(['CT-002'], $p->content_ids);
        $this->assertSame('9:00', $p->start_time);
        $this->assertSame('18:00', $p->end_time);
        $this->assertSame('駐車場あり', $p->note);
        $this->assertSame('未着手', $p->status);
        $this->assertFalse((bool) $p->staff_published);
        $this->assertSame(SfInboxItem::REGISTERED, $item->refresh()->status);
        $this->assertSame($p->id, $item->project_id);
        $this->assertDatabaseHas('project_finances', ['project_id' => $p->id, 'revenue_source' => 'sf']);
    }

    // (c) 直しを取り消す → SFの値に戻る
    public function test_直しを取り消すとSFの値に戻る(): void
    {
        $owner = $this->owner();
        $item = $this->item(1);
        $data = $this->openForm($owner, $item, 'mypage');
        $data['content_names'] = 'ヒラクエ';
        $this->actingAsPerson($owner)->post('/project-form', $data);
        $this->assertNotNull($item->refresh()->edits);

        $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/clear-edits")->assertRedirect('/mypage')->assertSessionHas('sf_status');
        $this->assertNull($item->refresh()->edits);
        $this->actingAsPerson($owner)->get('/mypage')->assertDontSee('class="sfx-edited"', false);

        $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京']);
        $this->assertSame('チャンバラ合戦', Project::firstOrFail()->project_name);
    }

    // (d) まとめて登録：複数できる・1件失敗しても他はできる
    public function test_まとめて登録は1件失敗しても残りを登録する(): void
    {
        $boss = $this->manager();
        $one = $this->item(1);
        $two = $this->item(2);
        $four = $this->item(4);   // 拠点空欄＝拠点を送らなければ要確認で断られる
        $this->actingAsPerson($boss)->post('/sf-inbox/bulk-register', [
            'ids' => [$one->id, $two->id, $four->id],
            'office' => [$one->id => '東京', $two->id => '大阪'],
        ])->assertSessionHas('status', fn ($m) => str_contains($m, '2件登録しました・1件できませんでした') && str_contains($m, '拠点が読み取れませんでした'));

        $this->assertSame(SfInboxItem::REGISTERED, $one->refresh()->status);
        $this->assertSame(SfInboxItem::REGISTERED, $two->refresh()->status);
        $this->assertSame(SfInboxItem::WAITING, $four->refresh()->status);
        $this->assertSame('大阪', Project::findOrFail($two->project_id)->office);

        // もう登録ずみの商談をまとめて登録しても作らない
        $before = Project::count();
        $this->actingAsPerson($boss)->post('/sf-inbox/bulk-register', ['ids' => [$one->id]])->assertSessionHas('error');
        $this->assertSame($before, Project::count());
    }

    public function test_マイページのまとめて登録は本人の拠点で_直しも使う(): void
    {
        $owner = $this->owner();
        $data = $this->openForm($owner, $this->item(1), 'mypage');
        $data['content_names'] = 'ヒラクエ';
        $this->actingAsPerson($owner)->post('/project-form', $data);

        $this->actingAsPerson($owner)->post('/mypage/sf-inbox/bulk-register', ['ids' => [$this->item(1)->id, $this->item(3)->id]])
            ->assertRedirect('/mypage')->assertSessionHas('sf_status', fn ($m) => str_contains($m, '2件登録しました。'));
        $this->assertSame('ヒラクエ', Project::findOrFail($this->item(1)->project_id)->project_name);
        $this->assertSame('東京', Project::findOrFail($this->item(3)->project_id)->office);   // 拠点が分からない商談も本人の拠点
    }

    public function test_まとめて見送り_登録ずみは見送れない_見送った商談は戻せる(): void
    {
        $owner = $this->owner();
        $this->item(2)->update(['status' => SfInboxItem::REGISTERED]);
        $this->actingAsPerson($owner)->post('/mypage/sf-inbox/bulk-skip', ['ids' => [$this->item(1)->id, $this->item(2)->id, $this->item(3)->id]])
            ->assertSessionHas('sf_status', fn ($m) => str_contains($m, '2件見送りました・1件できませんでした'));
        $this->assertSame(SfInboxItem::SKIPPED, $this->item(1)->status);
        $this->assertSame(SfInboxItem::REGISTERED, $this->item(2)->status);
        $this->assertSame(SfInboxItem::SKIPPED, $this->item(3)->status);
        $this->actingAsPerson($owner)->post('/mypage/sf-inbox/'.$this->item(1)->id.'/reopen')->assertSessionHas('sf_status');
        $this->assertSame(SfInboxItem::WAITING, $this->item(1)->status);

        $this->actingAsPerson($this->manager())->post('/sf-inbox/bulk-skip', ['ids' => [$this->item(4)->id]])->assertSessionHas('status');
        $this->assertSame(SfInboxItem::SKIPPED, $this->item(4)->status);
        $this->assertSame(0, Project::count());
    }

    // (e) 社員がほかの拠点の、他人の商談：開く・保存・取り消し・登録・まとめて登録・まとめて見送りすべて断る
    public function test_社員はほかの拠点の他人の商談を開く保存登録まとめて処理すべて断られる(): void
    {
        $item = $this->item(1);
        $data = $this->openForm($this->owner(), $item, 'mypage');

        $other = $this->other();
        $other->forceFill(['office' => '大阪'])->save();   // 商談は東京。同じ拠点なら直せる（下の test_同じ拠点の社員は…）
        $this->actingAsPerson($other)->get("/project-form?sf_item={$item->id}")->assertForbidden();
        $this->actingAsPerson($other)->post('/project-form', $data)->assertForbidden();
        $this->actingAsPerson($other)->post("/mypage/sf-inbox/{$item->id}/clear-edits")->assertForbidden();
        $this->actingAsPerson($other)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertForbidden();
        $this->actingAsPerson($other)->post('/mypage/sf-inbox/bulk-register', ['ids' => [$item->id]])
            ->assertSessionHas('sf_error', fn ($m) => str_contains($m, 'あなたが担当営業の商談ではありません'));
        $this->actingAsPerson($other)->post('/mypage/sf-inbox/bulk-skip', ['ids' => [$item->id]])
            ->assertSessionHas('sf_error', fn ($m) => str_contains($m, 'あなたが担当営業の商談ではありません'));
        // 社員は受信箱（管理者用）のまとめて処理には入れない
        $this->actingAsPerson($other)->post('/sf-inbox/bulk-register', ['ids' => [$item->id]])->assertForbidden();
        $this->actingAsPerson($other)->post('/sf-inbox/bulk-skip', ['ids' => [$item->id]])->assertForbidden();

        $this->assertSame(0, Project::count());
        $item->refresh();
        $this->assertSame(SfInboxItem::WAITING, $item->status);
        $this->assertNull($item->edits);
    }

    // 2026-12-22 小沼さん：SFの所有者を変えられないときも、同じ拠点の社員が受信箱から営業担当を自分に変えて登録できる
    public function test_同じ拠点の社員は受信箱から営業担当を自分に変えて登録できる(): void
    {
        $item = $this->item(1);
        $me = $this->other();
        $data = $this->openForm($me, $item, 'inbox');
        $data['sales_owner'] = $me->name;

        $this->actingAsPerson($me)->post('/project-form', $data)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(0, Project::count());
        $this->actingAsPerson($me)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertSessionHas('status');
        $this->assertSame([$me->name], Project::first()->sales_owners);
    }

    // (f) 登録ずみ・見送りに編集保存 → 断る
    public function test_登録ずみや見送りの商談は直しを保存できない_開くこともできない(): void
    {
        $boss = $this->manager();
        $item = $this->item(1);
        $data = $this->openForm($boss, $item, 'inbox');
        $item->update(['status' => SfInboxItem::REGISTERED]);

        $this->actingAsPerson($boss)->post('/project-form', $data)
            ->assertRedirect('/sf-inbox')->assertSessionHas('error', fn ($m) => str_contains($m, '直した内容は保存できません'));
        $this->assertNull($item->refresh()->edits);
        $this->assertSame(0, Project::count());
        $this->actingAsPerson($boss)->get("/project-form?sf_item={$item->id}&from=inbox")->assertRedirect('/sf-inbox');

        $item->update(['status' => SfInboxItem::SKIPPED]);
        $this->actingAsPerson($boss)->post('/project-form', $data)->assertSessionHas('error');
        $this->assertNull($item->refresh()->edits);
    }

    // (g) 直し無しの登録は今までと同じ
    public function test_直しなしの登録は今までと同じ中身(): void
    {
        $owner = $this->owner();
        $this->actingAsPerson($owner)->post('/mypage/sf-inbox/'.$this->item(1)->id.'/register', ['office' => '東京'])
            ->assertSessionHas('sf_status', fn ($m) => ! str_contains($m, '直した内容'));
        $p = Project::firstOrFail();
        $this->assertSame('チャンバラ合戦', $p->project_name);
        $this->assertSame(['CT-001'], $p->content_ids);
        $this->assertSame('【見本】株式会社サンプル商事', $p->client);
        $this->assertSame('2027-01-20', $p->start_date->format('Y-m-d'));
        $this->assertSame(6, (int) $p->required_count);
        $this->assertSame(80, (int) $p->guest_count);
        $this->assertSame('本番', $p->date_type);
        $this->assertSame([$owner->name], $p->sales_owners);
    }

    public function test_複数日の商談は編集画面の連日イベントに日付が入り_直しても日数ぶん作る(): void
    {
        $boss = $this->manager();
        $item = $this->item(1);
        $item->update(['payload' => array_merge($item->payload, ['kaisainissu__c' => 2])]);
        $data = $this->openForm($boss, $item, 'inbox');
        $this->assertSame(['2027-01-21'], $data['series_dates']);
        $data['series_dates'] = ['2027-01-22'];   // 2日目を直す
        $this->actingAsPerson($boss)->post('/project-form', $data);
        $this->assertSame(0, Project::count());

        $this->actingAsPerson($boss)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])->assertSessionHas('status');
        $this->assertSame(2, Project::count());
        $first = Project::whereDate('start_date', '2027-01-20')->firstOrFail();
        $this->assertSame($first->id, Project::whereDate('start_date', '2027-01-22')->value('parent_project_id'));
    }

    // (h) ボタン・マイページのカード
    public function test_ボタンが並ぶ_マイページのカードは閉じていて1行にヨミの札(): void
    {
        $id = $this->item(1)->id;
        $boss = $this->manager();
        $this->actingAsPerson($boss)->get('/sf-inbox?show=waiting')->assertOk()
            ->assertSeeInOrder(['<span class="sfx-btns">', '案件として登録', '✏ 編集', 'form="sfSkip'.$id.'"', '見送り'], false)
            ->assertSee('/project-form?sf_item='.$id.'&amp;from=inbox', false)
            ->assertSee('選んだものを案件として登録')->assertSee('選んだものを見送り')
            ->assertSee('name="ids[]" value="'.$id.'" form="sfBulk"', false)
            ->assertDontSee('<details class="sfm-card"', false);

        $owner = $this->owner();
        $html = $this->actingAsPerson($owner)->get('/mypage')->assertOk()
            ->assertSee('/project-form?sf_item='.$id.'&amp;from=mypage', false)
            ->assertSee('<details class="sfm-card"', false)
            ->getContent();
        $mine = (string) strstr($html, 'id="sfMine"');
        $this->assertDoesNotMatchRegularExpression('/data-sf-item="\d+"\s+open\s*>/', $mine);
        $this->assertMatchesRegularExpression('/<summary class="sfm-sum">(?:(?!<\/summary>).)*Aヨミ/su', $mine);
        $this->assertStringNotContainsString('class="sfx-edited"', $mine);

        $html = $this->actingAsPerson($owner)->withSession(['sf_open_item' => $id])->get('/mypage')->getContent();
        $this->assertMatchesRegularExpression('/data-sf-item="'.$id.'"\s+open\s*>/', $html);
    }
}
