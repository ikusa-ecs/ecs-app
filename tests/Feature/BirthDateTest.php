<?php

namespace Tests\Feature;

use App\Models\Person;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 生年月日（people.birth_date）の入れ方・守り方（2026-12-09 小沼さん「飛行機の手配で要る」）。
 *
 * ⚠ 見張りたいこと：
 *   ・初回の初期設定ではスタッフも社員も必須
 *   ・あとから入れる画面（マイページ・/profile・スタッフ画面・名簿）で、**空で上書きされて消えない**
 *   ・間違った日付（未来・15歳未満・無い日）は止まる
 *   ・個人情報なので、名簿の一覧には出ない
 */
class BirthDateTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $id, string $role, string $perm, array $extra = []): Person
    {
        return PersonFactory::new()->create(array_merge([
            'id' => $id, 'role' => $role, 'permission' => $perm,
            'office' => '東京', 'must_onboard' => false, 'birth_date' => null,
        ], $extra));
    }

    private function onboardingInput(Person $me, array $extra = []): array
    {
        return array_merge([
            'name' => $me->name,
            'name_kana' => 'てすと たろう',
            'password' => 'password1234',
            'password_confirmation' => 'password1234',
            'hire_date' => '2020-04-01',
        ], $extra);
    }

    // ===== 初回の初期設定 =====

    public function test_onboarding_requires_birth_date_for_staff_and_employee(): void
    {
        $me = $this->person('S-BD1', 'staff', 'staff', ['must_onboard' => true]);
        $this->actingAsPerson($me)->post('/onboarding', $this->onboardingInput($me))
            ->assertSessionHasErrors('birth_date');
        $this->assertTrue((bool) $me->fresh()->must_onboard, 'スタッフは生年月日なしでは先へ進めない');

        // 社員も必須（12/16 小沼さん＝社員にも広げた）。
        $emp = $this->person('E-BD1', 'employee', 'employee', ['must_onboard' => true]);
        $html = $this->actingAsPerson($emp)->get('/onboarding')->assertOk()->getContent();
        $this->assertStringContainsString('name="birth_y"', $html, '社員の初期設定に生年月日の欄が出ていない');
        $this->actingAsPerson($emp)->post('/onboarding', $this->onboardingInput($emp))
            ->assertSessionHasErrors('birth_date');
        $this->assertTrue((bool) $emp->fresh()->must_onboard, '社員も生年月日なしでは先へ進めない');
        $this->actingAsPerson($emp)->post('/onboarding', $this->onboardingInput($emp, [
            'birth_y' => '1990', 'birth_m' => '1', 'birth_d' => '1',
        ]))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $emp->fresh()->must_onboard);
        $this->assertSame('1990-01-01', $emp->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_onboarding_saves_birth_date_from_three_selects(): void
    {
        foreach ([['S-BD2', 'staff', 'staff']] as [$id, $role, $perm]) {
            $me = $this->person($id, $role, $perm, ['must_onboard' => true]);

            $this->actingAsPerson($me)->post('/onboarding', $this->onboardingInput($me, [
                'birth_y' => '1998', 'birth_m' => '7', 'birth_d' => '23',
            ]))->assertSessionHasNoErrors()->assertRedirect();

            $fresh = $me->fresh();
            $this->assertSame('1998-07-23', $fresh->birth_date?->format('Y-m-d'));
            $this->assertFalse((bool) $fresh->must_onboard);
        }
    }

    public function test_onboarding_page_shows_birth_date_selects_and_note(): void
    {
        $me = $this->person('S-BD3', 'staff', 'staff', ['must_onboard' => true]);
        $html = $this->actingAsPerson($me)->get('/onboarding')->assertOk()->getContent();

        $this->assertStringContainsString('name="birth_y"', $html);
        $this->assertStringContainsString('name="birth_d"', $html);
        $this->assertStringContainsString('身分証と同じ、正しい生年月日', $html);
        $this->assertStringContainsString('入社年月日（IKUSAで働き始めた日）ではありません', $html);
    }

    // ===== 間違った日付は止まる =====

    public function test_future_too_young_too_old_and_missing_day_are_rejected(): void
    {
        $me = $this->person('S-BD4', 'staff', 'staff');
        $nextYear = (string) (now()->year + 1);
        $tenYearsAgo = (string) (now()->year - 10);

        $cases = [
            '未来' => [$nextYear, '1', '1'],
            '15歳未満' => [$tenYearsAgo, '1', '1'],
            '1920年より前' => ['1910', '1', '1'],
            '無い日（2/30）' => ['2001', '2', '30'],
            '日を選んでいない' => ['2001', '2', ''],
        ];
        foreach ($cases as $label => [$y, $m, $d]) {
            $this->actingAsPerson($me)->post('/profile/basic', [
                'birth_y' => $y, 'birth_m' => $m, 'birth_d' => $d,
            ])->assertSessionHasErrors('birth_date');
            $this->assertNull($me->fresh()->birth_date, "{$label} は保存されない");
        }

        // 日本語のメッセージ（属性名「生年月日」）で返る。
        $res = $this->actingAsPerson($me)->postJson('/profile/basic', ['birth_y' => '2001', 'birth_m' => '2', 'birth_d' => '30']);
        $res->assertStatus(422);
        $this->assertStringContainsString('無い日', (string) $res->json('errors.birth_date.0'));
        $res = $this->actingAsPerson($me)->postJson('/profile/basic', ['birth_y' => $nextYear, 'birth_m' => '1', 'birth_d' => '1']);
        $this->assertStringContainsString('15歳未満', (string) $res->json('errors.birth_date.0'));
    }

    public function test_exactly_fifteen_today_is_accepted(): void
    {
        $me = $this->person('S-BD5', 'staff', 'staff');
        $d = now()->subYears(15);

        $this->actingAsPerson($me)->post('/profile/basic', [
            'birth_y' => (string) $d->year, 'birth_m' => (string) $d->month, 'birth_d' => (string) $d->day,
        ])->assertSessionHasNoErrors();

        $this->assertSame($d->format('Y-m-d'), $me->fresh()->birth_date?->format('Y-m-d'));
    }

    // ===== あとから入れる画面 =====

    public function test_profile_saves_birth_date(): void
    {
        $me = $this->person('S-BD6', 'staff', 'staff');

        $this->actingAsPerson($me)->post('/profile', [
            'name' => $me->name,
            'birth_y' => '1990', 'birth_m' => '12', 'birth_d' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('1990-12-01', $me->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_mypage_name_only_save_keeps_birth_date(): void
    {
        $me = $this->person('S-BD7', 'staff', 'staff', ['birth_date' => '1990-01-02']);

        // 氏名だけ送る（生年月日のキーなし）。
        $this->actingAsPerson($me)->post('/profile/basic', ['name' => '新しい 名前'])->assertSessionHasNoErrors();
        $this->assertSame('1990-01-02', $me->fresh()->birth_date?->format('Y-m-d'));

        // 欄はあるが空で送られてきても、入っている値は消さない。
        $this->actingAsPerson($me)->post('/profile/basic', [
            'name' => '新しい 名前', 'birth_y' => '', 'birth_m' => '', 'birth_d' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame('1990-01-02', $me->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_profile_pages_show_saved_birth_date(): void
    {
        $me = $this->person('S-BD8', 'staff', 'staff', ['birth_date' => '1988-03-04']);
        $html = $this->actingAsPerson($me)->get('/profile')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="1988" selected/', $html, '/profile に保存済みの年が選ばれている');

        // 社員も本人が入れられる（12/16 社員にも広げた）。
        $emp = $this->person('E-BD8', 'employee', 'employee');
        foreach (['/profile', '/mypage'] as $url) {
            $html = $this->actingAsPerson($emp)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('name="birth_y"', $html, "社員の {$url} に生年月日の欄が出ていない");
        }
        $this->actingAsPerson($emp)->post('/profile/basic', ['name' => $emp->name, 'birth_y' => '1990', 'birth_m' => '1', 'birth_d' => '1']);
        $this->assertSame('1990-01-01', $emp->fresh()->birth_date?->format('Y-m-d'), '社員の生年月日が保存されない');
    }

    public function test_staff_portal_profile_saves_and_keeps_birth_date(): void
    {
        $me = $this->person('S-BD9', 'staff', 'staff');

        $this->actingAsPerson($me)->postJson('/staff-portal/profile', [
            'height' => '170', 'birth_y' => '2000', 'birth_m' => '2', 'birth_d' => '29',
        ])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('2000-02-29', $me->fresh()->birth_date?->format('Y-m-d'));

        // 空で送られても消えない。
        $this->actingAsPerson($me)->postJson('/staff-portal/profile', [
            'height' => '171', 'birth_y' => '', 'birth_m' => '', 'birth_d' => '',
        ])->assertOk();
        $this->assertSame('2000-02-29', $me->fresh()->birth_date?->format('Y-m-d'));

        // 無い日はエラー（日本語のメッセージ）。
        $this->actingAsPerson($me)->postJson('/staff-portal/profile', [
            'birth_y' => '2001', 'birth_m' => '2', 'birth_d' => '29',
        ])->assertStatus(422)->assertJsonValidationErrors('birth_date');
    }

    // ===== スタッフ画面の案内 =====

    public function test_staff_portal_shows_notice_only_when_birth_date_is_empty(): void
    {
        $empty = $this->person('S-BD10', 'staff', 'staff');
        $html = $this->actingAsPerson($empty)->get('/staff-portal')->assertOk()->getContent();
        $this->assertStringContainsString('生年月日の登録をお願いします', $html);
        $this->assertStringContainsString('生年月日を保存', $html, '欄のすぐ下の保存ボタン');

        $filled = $this->person('S-BD11', 'staff', 'staff', ['birth_date' => '1999-09-09']);
        $html = $this->actingAsPerson($filled)->get('/staff-portal')->assertOk()->getContent();
        $this->assertStringNotContainsString('生年月日の登録をお願いします', $html);
        $this->assertStringContainsString('1999-09-09', $html, '本人の画面には自分の生年月日が渡る（欄に入れるため）');
    }

    // ===== 名簿（管理者以上） =====

    public function test_admin_can_save_birth_date_via_staff_edit_and_other_fields_stay(): void
    {
        $admin = $this->person('E-BD12', 'employee', 'admin');
        $staff = $this->person('S-BD12', 'staff', 'staff', ['planner_impression' => 'メモ']);

        $this->actingAsPerson($admin)->postJson("/staff/{$staff->id}/edit", [
            'impression' => 'メモ',
            'birth_y' => '1985', 'birth_m' => '6', 'birth_d' => '15',
        ])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('1985-06-15', $staff->fresh()->birth_date?->format('Y-m-d'));

        // 生年月日を送らない保存（読み込み前など）では消えない。
        $this->actingAsPerson($admin)->postJson("/staff/{$staff->id}/edit", ['impression' => 'メモ2'])->assertOk();
        $this->assertSame('1985-06-15', $staff->fresh()->birth_date?->format('Y-m-d'));
        $this->assertSame('メモ2', $staff->fresh()->planner_impression);

        // 無い日は止まる（ほかの項目も保存されない）。
        $this->actingAsPerson($admin)->postJson("/staff/{$staff->id}/edit", [
            'impression' => 'メモ3', 'birth_y' => '1985', 'birth_m' => '2', 'birth_d' => '30',
        ])->assertStatus(422);
        $this->assertSame('1985-06-15', $staff->fresh()->birth_date?->format('Y-m-d'));

        // 1人ぶんの読み込み口。
        $this->actingAsPerson($admin)->getJson("/people/{$staff->id}/birth-date")
            ->assertOk()->assertJson(['ok' => true, 'birth_date' => '1985-06-15']);
    }

    public function test_admin_can_read_and_save_employee_birth_date_on_employee_list(): void
    {
        // 12/16 社員にも広げた（小沼さん）。社員名簿の詳細で管理者以上が見る・直す。
        $admin = $this->person('E-BD13', 'employee', 'manager');
        $emp = $this->person('E-BD14', 'employee', 'employee', ['hire_date' => '2020-04-01']);

        $this->assertStringContainsString('birthDateAdminTpl', $this->actingAsPerson($admin)->get('/employees')->getContent(), '社員名簿に生年月日の欄が出ていない');
        $this->actingAsPerson($admin)->postJson("/employees/{$emp->id}/profile", [
            'birth_y' => '1979', 'birth_m' => '11', 'birth_d' => '3',
        ])->assertOk();
        $this->assertSame('1979-11-03', $emp->fresh()->birth_date?->format('Y-m-d'));
        $this->assertSame('2020-04-01', $emp->fresh()->hire_date?->format('Y-m-d'), '入社年月日が消えた');
        $this->actingAsPerson($admin)->getJson("/people/{$emp->id}/birth-date")
            ->assertOk()->assertJson(['birth_date' => '1979-11-03']);

        // 空で送られても消さない。
        $this->actingAsPerson($admin)->postJson("/employees/{$emp->id}/profile", ['height' => '170'])->assertOk();
        $this->assertSame('1979-11-03', $emp->fresh()->birth_date?->format('Y-m-d'));

        // 管理者でない社員は、他の社員の生年月日を見る・直すことはできない。
        $other = $this->person('E-BD14b', 'employee', 'employee');
        $this->actingAsPerson($other)->getJson("/people/{$emp->id}/birth-date")->assertStatus(403);
        $this->actingAsPerson($other)->postJson("/employees/{$emp->id}/profile", [
            'birth_y' => '1980', 'birth_m' => '1', 'birth_d' => '1',
        ])->assertStatus(403);
        $this->assertSame('1979-11-03', $emp->fresh()->birth_date?->format('Y-m-d'));
        $this->assertStringNotContainsString('birthDateAdminTpl', $this->actingAsPerson($other)->get('/employees')->getContent(), '管理者でない人に生年月日の欄が出ている');
    }

    public function test_plain_employee_cannot_read_or_write_others_birth_date(): void
    {
        $emp = $this->person('E-BD15', 'employee', 'employee');
        $staff = $this->person('S-BD15', 'staff', 'staff', ['birth_date' => '1990-01-01']);

        $this->actingAsPerson($emp)->get("/people/{$staff->id}/birth-date")->assertStatus(403);
        $this->actingAsPerson($emp)->postJson("/staff/{$staff->id}/edit", [
            'birth_y' => '1991', 'birth_m' => '1', 'birth_d' => '1',
        ])->assertStatus(403);
        $this->assertSame('1990-01-01', $staff->fresh()->birth_date?->format('Y-m-d'));
    }

    public function test_staff_list_does_not_contain_birth_dates(): void
    {
        $admin = $this->person('E-BD16', 'employee', 'admin');
        $this->person('S-BD16', 'staff', 'staff', ['birth_date' => '1993-08-17']);
        $this->person('E-BD17', 'employee', 'employee', ['birth_date' => '1981-10-21']);

        foreach (['/staff', '/employees', '/staff/export.csv'] as $url) {
            $html = $this->actingAsPerson($admin)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('1993-08-17', $html, "{$url} にスタッフの生年月日が出ない");
            $this->assertStringNotContainsString('1981-10-21', $html, "{$url} に社員の生年月日が出ない");
            $this->assertStringNotContainsString('"birth_date":', $html, "{$url} のデータに birth_date が混ざらない");
        }

        // 管理者以上の名簿には、詳細で使う欄の部品だけは入っている。
        $html = $this->actingAsPerson($admin)->get('/staff')->getContent();
        $this->assertStringContainsString('birthDateAdminTpl', $html);
    }

    public function test_birth_date_is_hidden_from_json(): void
    {
        $p = $this->person('S-BD18', 'staff', 'staff', ['birth_date' => '1993-08-17']);
        $this->assertArrayNotHasKey('birth_date', $p->fresh()->toArray());
    }
}
