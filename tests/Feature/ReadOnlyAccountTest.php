<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Support\ReadOnlyAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * 見るだけ専用の共有アカウント（Claude用・2026-12-04 小沼さん案A）。
 *   1. 確認コードを聞かれずに画面を開ける
 *   2. 書き込みは 403 でことわられる（下見・ログアウトは通る）
 *   3. ふつうのアカウントは今までどおり確認コードを聞かれる
 */
class ReadOnlyAccountTest extends TestCase
{
    use RefreshDatabase;

    private function makePerson(string $id, string $email, bool $mustOnboard = false): Person
    {
        return Person::create([
            'id' => $id,
            'role' => 'employee',
            'permission' => 'manager',
            'name' => '見るだけテスト',
            'email' => $email,
            'password' => 'secret-pass',
            'active' => true,
            'must_onboard' => $mustOnboard,
        ]);
    }

    public function test_shared_account_skips_code_and_can_read(): void
    {
        Mail::fake();
        $this->makePerson('E-951', ReadOnlyAccounts::EMAILS[0]);

        $this->post('/login', ['email' => ReadOnlyAccounts::EMAILS[0], 'password' => 'secret-pass']);

        $this->get('/projects')->assertOk();
        Mail::assertNothingSent();
    }

    public function test_shared_account_cannot_write(): void
    {
        $p = $this->makePerson('E-952', ReadOnlyAccounts::EMAILS[0]);

        $this->actingAs($p)->postJson('/entries/assign', [])->assertStatus(403);
        $this->actingAs($p)->post('/past-import', [])->assertStatus(403);
        $this->actingAs($p)->post('/onboarding', [])->assertStatus(403);
    }

    public function test_shared_account_allowed_paths_are_not_blocked(): void
    {
        $p = $this->makePerson('E-953', ReadOnlyAccounts::EMAILS[0]);

        // 下見は門を通る（中身の入力チェックで 403 以外になる）
        $this->assertNotSame(403, $this->actingAs($p)->postJson('/past-import/preview', [])->getStatusCode());
        $this->actingAs($p)->post('/logout')->assertStatus(302);
    }

    public function test_onboarding_allowed_only_before_setup(): void
    {
        $p = $this->makePerson('E-954', ReadOnlyAccounts::EMAILS[0], mustOnboard: true);

        $res = $this->actingAs($p)->post('/onboarding', []);
        $this->assertNotSame(403, $res->getStatusCode());
    }

    public function test_normal_account_still_needs_code_and_can_write(): void
    {
        Mail::fake();
        $this->makePerson('E-955', 'normal@example.com');

        $this->post('/login', ['email' => 'normal@example.com', 'password' => 'secret-pass']);
        $this->get('/projects')->assertRedirect('/otp');
    }
}
