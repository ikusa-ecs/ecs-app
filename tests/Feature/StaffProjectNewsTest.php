<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\ProjectHistory;
use App\Support\StaffProjectNews;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * スタッフ画面の「最近の変更（あなたに関係するもの）」を守るテスト（2026-09-09 baba要望
 * 「社員側の編集履歴みたいなやつの、スタッフにかかわることだけがのっているバージョンがほしい」）。
 *
 * ⚠ ここで守りたいのは4つ。
 *   ① 自分が関わる案件の変更が出る（集合時間が変わった、など）。
 *   ② **社内の数字は出さない**（運営人数・確度など。スタッフに関係しない）。
 *   ③ **見せてよい案件だけ**（自分が関わる案件か、いま公開中の募集案件）。
 *   ④ 終わった案件の変更は出さない（もう関係ない）。
 */
class StaffProjectNewsTest extends TestCase
{
    use RefreshDatabase;

    private function staff()
    {
        return PersonFactory::new()->staff()->create(['office' => '東京', 'must_onboard' => false]);
    }

    private function history($project, string $field, string $from, string $to, string $action = 'updated'): void
    {
        ProjectHistory::create([
            'project_id' => $project->id,
            'project_name' => $project->project_name,
            'action' => $action,
            'field' => $field,
            'field_label' => \App\Support\ProjectFieldLabels::label($field),
            'old_value' => $from,
            'new_value' => $to,
        ]);
    }

    /** 自分がアサインされている案件の「集合時間が変わった」が出る。 */
    public function test_it_shows_changes_on_my_project(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'project_name' => 'わたしの案件', 'office' => '東京',
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'FC', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');

        // ⚠ 案件を作った時点で「新しい募集が出ました」の記録も残る（案件登録の履歴）。
        //   ここで見たいのは「変更」の行なので、そこだけ取り出す。
        $news = collect(StaffProjectNews::forPerson($me))->where('action', 'updated')->values();

        $this->assertCount(1, $news);
        $this->assertSame('わたしの案件', $news[0]['name']);
        $this->assertSame('8:30', $news[0]['to']);
        $this->assertTrue($news[0]['mine'], '自分の案件だと分かるようにすること');
    }

    /** ⚠ 社内の数字（運営人数など）は出さない。 */
    public function test_it_hides_internal_fields(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'office' => '東京',
        ]);
        Application::create(['project_id' => $p->id, 'staff_id' => $me->id, 'intent' => '希望']);
        $this->history($p, 'required_count', '5', '8');
        $this->history($p, 'yomi', 'B', 'A');

        // ⚠ 「変更」の行が1つも無いこと（案件が出たことの記録だけは残ってよい）。
        $changes = collect(StaffProjectNews::forPerson($me))->where('action', 'updated');

        $this->assertCount(0, $changes, '社内の数字を出してしまっている');
    }


    /**
     * ⚠ ケータリングは出さない（2026-09-09 baba「スタッフに関係ないからいらない」）。
     *   お客様向けの手配なので、スタッフの動きは変わらない。
     */
    public function test_catering_is_not_shown(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'office' => '東京',
        ]);
        Application::create(['project_id' => $p->id, 'staff_id' => $me->id, 'intent' => '希望']);
        $this->history($p, 'catering', 'なし', 'あり');

        $changes = collect(StaffProjectNews::forPerson($me))->where('action', 'updated');

        $this->assertCount(0, $changes, 'ケータリングを出してしまっている');
    }

    /**
     * ⚠ 移動・車両も出さない（2026-09-18 baba「移動車両はいらない」）。
     *   社内の手配なので、スタッフの動きは変わらない。
     */
    public function test_transport_is_not_shown(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'office' => '東京',
        ]);
        Application::create(['project_id' => $p->id, 'staff_id' => $me->id, 'intent' => '希望']);
        $this->history($p, 'transport', '電車', 'レンタカー');

        $changes = collect(StaffProjectNews::forPerson($me))->where('action', 'updated');

        $this->assertCount(0, $changes, '移動・車両を出してしまっている');
    }

    /**
     * 企業名（お客様）も渡すこと（2026-09-09 baba
     * 「同じコンテンツが同日にあるかもしれないから企業名も入れてほしい」）。
     */
    public function test_it_carries_the_client_name(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'project_name' => '謎解き', 'client' => '○○商事', 'office' => '東京',
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'FC', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');

        $news = collect(StaffProjectNews::forPerson($me))->where('action', 'updated')->values();

        $this->assertSame('○○商事', $news[0]['client']);
    }

    /** ⚠ 公開していない・自分と関係ない案件の変更は出さない。 */
    public function test_it_hides_projects_the_staff_cannot_see(): void
    {
        $me = $this->staff();
        $secret = ProjectFactory::new()->create([   // published() なし＝未公開
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'project_name' => '社内だけの案件', 'office' => '東京',
        ]);
        $this->history($secret, 'start_time', '9:00', '8:00');

        $this->assertSame([], StaffProjectNews::forPerson($me), '公開していない案件を見せてしまっている');
    }

    /** 公開中の案件が新しく出たことは、関わっていなくても知らせる。 */
    public function test_new_published_projects_are_announced(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(7)->format('Y-m-d'),
            'project_name' => '新しい募集', 'office' => '東京',
        ]);
        // ⚠ 案件を登録した時点で「created」の記録が残る（App\Support\ProjectHistoryRecorder）。
        //   ここでは、それがそのままスタッフのお知らせになることを確かめる。

        $news = StaffProjectNews::forPerson($me);

        $this->assertCount(1, $news);
        $this->assertSame('created', $news[0]['action']);
        $this->assertFalse($news[0]['mine']);
    }

    /** 公開でも「募集しない（この人数で確定）」の案件は新しい募集として出さない（2026-12-10 小沼さん）。 */
    public function test_公開でも募集しない案件は新しい募集に出さない(): void
    {
        $me = $this->staff();
        ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(7)->format('Y-m-d'),
            'project_name' => '募集しない案件', 'office' => '東京', 'is_recruiting' => false,
        ]);

        $this->assertCount(0, StaffProjectNews::forPerson($me));
    }

    /** ⚠ 終わった案件の変更は出さない。 */
    public function test_past_projects_are_not_shown(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->subDays(3)->format('Y-m-d'), 'office' => '東京',
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'FC', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:00');

        $this->assertSame([], StaffProjectNews::forPerson($me), '終わった案件の変更を出してしまっている');
    }

    /** スタッフ画面に出ていること。 */
    public function test_the_staff_screen_shows_the_news(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            'project_name' => '時間が変わった案件', 'client' => '○○商事', 'office' => '東京',
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'FC', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');

        $this->actingAsPerson($me)->get('/staff-portal')
            ->assertOk()
            ->assertSee('最近の変更')
            ->assertSee('時間が変わった案件')
            ->assertSee('が変わりました', false)
            // ⚠ 企業名も出す（同じ日に同じコンテンツが2件あっても見分けられるように）。
            ->assertSee('○○商事')
            // ⚠ 新しい募集は目立たせる（変更のお知らせに埋もれさせない）。
            ->assertSee('🆕 新しい募集が出ました')
            ->assertSee('class="news-new"', false);
    }

    /**
     * 🔢 ホーム画面のアイコンの数字（2026-12-09 小沼さん・案A）。
     * 画面に「履歴の番号の一覧」が渡っていて、数字を付ける仕組みが入っていること。
     */
    public function test_the_badge_script_gets_the_news_ids(): void
    {
        $me = $this->staff();
        $p = ProjectFactory::new()->published()->create([
            'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'office' => '東京',
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date->format('Y-m-d'), 'role' => 'FC', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');
        $ids = array_column(\App\Support\StaffProjectNews::forPerson($me), 'id');

        $html = $this->actingAsPerson($me)->get('/staff-portal')->assertOk()->getContent();
        $this->assertStringContainsString('const ids = '.json_encode($ids).';', $html);
        $this->assertStringContainsString('navigator.setAppBadge', $html);
        $this->assertStringContainsString('id="newsBox"', $html);
    }

    /**
     * ⚠ 他の拠点の案件は出さない（2026-09-18 baba指摘
     * 「東京でログインしているのに、最近の変更が名古屋のことばかり」）。
     *
     * それまで**拠点でまったく絞っていなかった**ので、他拠点の公開案件の変更まで全部出ていた。
     * 絞り方は募集一覧と同じ＝自拠点の案件＋自拠点に共有（ヘルプ／巻き取り）された案件。
     */
    public function test_他拠点の公開案件は出さない(): void
    {
        $me = PersonFactory::new()->staff()->create(['office' => '東京', 'must_onboard' => false]);

        $tokyo = ProjectFactory::new()->published()->create([
            'office' => '東京', 'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
        ]);
        $nagoya = ProjectFactory::new()->published()->create([
            'office' => '名古屋', 'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
        ]);
        $this->history($tokyo, 'start_time', '9:00', '8:30');
        $this->history($nagoya, 'start_time', '9:00', '8:30');

        $ids = collect(StaffProjectNews::forPerson($me))->pluck('projectId');

        $this->assertTrue($ids->contains($tokyo->id), '自分の拠点の変更が出ていません');
        $this->assertFalse($ids->contains($nagoya->id), '他拠点の変更が出てしまっています');
    }

    /** 自分の拠点に共有（ヘルプ）された他拠点の案件は出す（募集一覧と同じ範囲）。 */
    public function test_自拠点にヘルプで来ている案件は出す(): void
    {
        $me = PersonFactory::new()->staff()->create(['office' => '東京', 'must_onboard' => false]);

        $p = ProjectFactory::new()->published()->create([
            'office' => '名古屋', 'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
        ]);
        \App\Models\ProjectShare::create([
            'project_id' => $p->id, 'office' => '東京', 'kind' => 'ヘルプ',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');

        $ids = collect(StaffProjectNews::forPerson($me))->pluck('projectId');

        $this->assertTrue($ids->contains($p->id), '自拠点にヘルプで来ている案件が出ていません');
    }

    /**
     * ⚠ 自分が入っている案件は、拠点が違っても出す。
     * 他拠点の案件に入っている人が、その変更を知れないと困るため。
     */
    public function test_自分が入っている案件は拠点が違っても出す(): void
    {
        $me = PersonFactory::new()->staff()->create(['office' => '東京', 'must_onboard' => false]);

        $p = ProjectFactory::new()->published()->create([
            'office' => '名古屋', 'start_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
        ]);
        Assignment::create([
            'project_id' => $p->id, 'staff_id' => $me->id,
            'date' => $p->start_date, 'role' => 'OP', 'status' => '確定',
        ]);
        $this->history($p, 'start_time', '9:00', '8:30');

        $ids = collect(StaffProjectNews::forPerson($me))->pluck('projectId');

        $this->assertTrue($ids->contains($p->id), '自分が入っている他拠点の案件が出ていません');
    }

    /**
     * 公開にした瞬間も「新しい募集が出ました」として出す（2026-09-18 baba指摘
     * 「案件追加して公開にしたのに、最近の変更が15:44から増えない」）。
     *
     * ⚠ それまで「新しい募集」は**登録した時刻（created）**だけだった。
     *   前に登録しておいた案件を今日公開しても新しい行が出ず、
     *   スタッフから見ると「募集は増えたのに、お知らせが無い」状態だった。
     */
    public function test_公開にしたら新しい募集として出る(): void
    {
        $me = $this->staff();

        // 前に登録してあった（＝created の記録は古い）未公開の案件。
        $p = ProjectFactory::new()->create([
            'office' => '東京',
            'start_date' => Carbon::today()->addDays(10)->format('Y-m-d'),
            'project_name' => 'あとから公開した案件',
        ]);

        // 公開にする（公開ボードと同じ保存のしかた＝モデルに入れて save）。
        $p->staff_published = true;
        $p->save();

        $news = collect(StaffProjectNews::forPerson($me));
        $new = $news->firstWhere('projectId', $p->id);

        $this->assertNotNull($new, '公開したのにお知らせが出ていません');
        $this->assertSame('created', $new['action'], '「新しい募集が出ました」として出すこと');
    }

    /** ⚠ 非公開に戻したことは知らせない（調整中に戻しただけのことが多いため）。 */
    public function test_非公開に戻したことは知らせない(): void
    {
        $me = $this->staff();

        $p = ProjectFactory::new()->published()->create([
            'office' => '東京',
            'start_date' => Carbon::today()->addDays(10)->format('Y-m-d'),
        ]);
        $p->staff_published = false;
        $p->save();

        // 公開していないので、そもそもこの案件の話は1件も出ない。
        $ids = collect(StaffProjectNews::forPerson($me))->pluck('projectId');
        $this->assertFalse($ids->contains($p->id), '非公開に戻したことを知らせてしまっています');
    }

    /**
     * たくさん登録しても前のぶんが消えない（2026-09-18 baba指摘
     * 「11月分をたくさん登録したから、前のが全部消えちゃってる」）。
     * ⚠ 60件まで出す。枠は伸ばさず、画面側で**中だけスクロール**する。
     */
    public function test_六十件まで出す(): void
    {
        $me = $this->staff();

        // 70件ぶんの「新しい募集」を作る（登録した順＝新しいものが上に来る）。
        for ($i = 0; $i < 70; $i++) {
            ProjectFactory::new()->published()->create([
                'office' => '東京',
                'start_date' => Carbon::today()->addDays(20)->format('Y-m-d'),
                'project_name' => '案件'.$i,
            ]);
        }

        $news = StaffProjectNews::forPerson($me);

        $this->assertSame(60, count($news), '60件まで出すこと');
        $this->assertSame(60, StaffProjectNews::LIMIT);

        // 枠の中でスクロールする指定があること（枠そのものは伸ばさない）。
        $html = $this->actingAsPerson($me)->get('/staff-portal')->assertOk()->getContent();
        $this->assertStringContainsString('overflow-y: auto', $html, '枠の中でスクロールする指定がありません');
    }
}
