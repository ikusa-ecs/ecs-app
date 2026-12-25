<?php

namespace Tests\Feature;

use App\Support\MyMenu;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * マイメニュー（左メニューのよく使う項目を本人が選んで並べる・2026-12-02）を守るテスト。
 *
 * ⚠ 守りたいのは4つ。
 *   ① 選んだ並びはアカウントに残る（端末が変わっても同じメニュー）。
 *   ② 変えられるのは自分のぶんだけ。
 *   ③ 知らない形の値は捨てる（URLを書き換えられても画面が崩れない）。
 *   ④ スタッフには並べ替え画面を出さない（社員用メニューの名前が見えてしまうため）。
 */
class MyMenuTest extends TestCase
{
    use RefreshDatabase;

    /** 先頭に足される必須（「不具合を報告」だけは最後に足される）。 */
    private function top(): array
    {
        return array_values(array_diff(MyMenu::REQUIRED, [MyMenu::BUG_REPORT]));
    }

    public function test_saved_order_is_kept_on_the_account(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false]);

        $this->actingAsPerson($me)
            ->post('/my-menu', ['keys' => json_encode(['/assign', '/projects', 'popup:projects-agg'])])
            ->assertRedirect('/my-menu');

        // 必須の2つ（出勤可能日・アサイン表）は先頭に足される。
        $this->assertSame([...$this->top(), '/assign', '/projects', 'popup:projects-agg', MyMenu::BUG_REPORT], MyMenu::keysFor($me->fresh()));

        // サイドバーに並びが渡っている（JSがこれを見て「★ マイメニュー」を作る）。
        $this->actingAsPerson($me->fresh())->get('/my-menu')
            ->assertOk()
            ->assertSee(json_encode([...$this->top(), '/assign', '/projects', 'popup:projects-agg', MyMenu::BUG_REPORT]), false);
    }

    public function test_empty_resets_to_the_usual_menu(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false, 'menu_prefs' => '["/assign"]']);

        $this->actingAsPerson($me)->post('/my-menu', ['keys' => '[]'])->assertRedirect('/my-menu');

        $this->assertNull($me->fresh()->menu_prefs);
    }

    public function test_unknown_values_are_dropped(): void
    {
        $this->assertSame(
            ['/assign', 'popup:assign-wishlist'],
            MyMenu::normalize(['/assign', 'javascript:alert(1)', 'https://evil.example/', '<b>', 123, '/assign', 'popup:assign-wishlist'])
        );
        $this->assertSame([], MyMenu::normalize('not-an-array'));
    }

    public function test_it_only_changes_your_own_menu(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false]);
        $other = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false, 'menu_prefs' => '["/projects"]']);

        $this->actingAsPerson($me)->post('/my-menu', ['keys' => '["/assign"]', 'person_id' => $other->id]);

        $this->assertSame(['/projects'], json_decode($other->fresh()->menu_prefs, true));
        $this->assertSame([...$this->top(), '/assign', MyMenu::BUG_REPORT], MyMenu::keysFor($me->fresh()));
    }

    /** ⚠ はじめのセットのURLが、サイドバーに本当にある（URLを変えたのにセットを直し忘れると、黙って項目が消えるため）。 */
    public function test_preset_keys_exist_in_the_sidebar(): void
    {
        $sidebar = file_get_contents(resource_path('views/partials/sidebar.blade.php'));
        foreach (MyMenu::PRESETS as $code => $preset) {
            $this->assertSame($preset['keys'], MyMenu::normalize($preset['keys']), "{$code} に保存できない形の値がある");
            foreach ($preset['keys'] as $key) {
                // 別窓で開く項目（popup:◯◯）は href ではなく data-menu-key で探す。
                $needle = str_starts_with($key, 'popup:') ? 'data-menu-key="'.$key.'"' : 'href="'.$key.'"';
                $this->assertStringContainsString($needle, $sidebar, "{$code} の {$key} がサイドバーに無い");
            }
        }
    }

    /** ⚠ 出勤可能日・アサイン表は必ず入る（外して保存しても戻る）。何も選んでいない人はそのまま。 */
    public function test_required_items_are_always_in(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false]);

        $this->actingAsPerson($me)->post('/my-menu', ['keys' => '["/projects"]']);
        $this->assertSame([...$this->top(), '/projects', MyMenu::BUG_REPORT], MyMenu::keysFor($me->fresh()));

        // 自分で並べた位置はそのまま残す。
        $mine = array_merge(['/projects'], array_reverse(MyMenu::REQUIRED));
        $this->assertSame($mine, MyMenu::withRequired($mine));
        $this->assertSame([], MyMenu::withRequired([]));
    }

    /** 必須の項目が、サイドバーに本当にある（前に保存した人にも「不具合を報告」が出る・2026-12-25 🐞#27）。 */
    public function test_required_keys_exist_in_the_sidebar(): void
    {
        $sidebar = file_get_contents(resource_path('views/partials/sidebar.blade.php'));
        foreach (MyMenu::REQUIRED as $key) {
            $this->assertStringContainsString(str_starts_with($key, 'popup:') ? 'data-menu-key="'.$key.'"' : 'href="'.$key.'"', $sidebar);
        }
        $old = PersonFactory::new()->create(['permission' => 'employee', 'menu_prefs' => '["/projects"]']);
        $this->assertSame(MyMenu::BUG_REPORT, collect(MyMenu::keysFor($old))->last());
    }

    /** セットのボタンが並べ替え画面に出る。 */
    public function test_preset_buttons_are_shown(): void
    {
        $me = PersonFactory::new()->create(['permission' => 'employee', 'must_onboard' => false]);

        $this->actingAsPerson($me)->get('/my-menu')
            ->assertOk()
            ->assertSee('セールス向け')
            ->assertSee('イベプラ向け')
            ->assertSee('全表示（いままでどおり）');
    }

    public function test_staff_cannot_open_it(): void
    {
        $staff = PersonFactory::new()->create(['permission' => 'staff', 'must_onboard' => false]);

        $this->actingAsPerson($staff)->get('/my-menu')->assertRedirect();  // 門（EnsureTier）がスタッフ画面へ帰す
    }
}
