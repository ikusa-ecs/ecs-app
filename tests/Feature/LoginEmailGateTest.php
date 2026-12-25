<?php

namespace Tests\Feature;

use App\Mail\LoginInviteMail;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** ログイン用メールの書き換えで、他人として入れないか（2026-12-25 安全性の棚卸し・正本＝LoginEmailGate）。 */
class LoginEmailGateTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $permission, array $attrs = [])
    {
        return PersonFactory::new()->create($attrs + [
            'role' => $permission === 'staff' ? 'staff' : 'employee', 'permission' => $permission, 'active' => true,
        ]);
    }

    private function used(): array
    {
        return ['password' => 'secret-pass', 'password_set_at' => now(), 'must_onboard' => false];
    }

    public function test_manager_cannot_replace_the_email_of_someone_who_already_logs_in(): void
    {
        Mail::fake();
        foreach (['admin', 'manager', 'employee', 'staff'] as $i => $perm) {
            $target = $this->person($perm, ['email' => "real{$i}@example.com"] + $this->used());

            $this->actingAsPerson($this->person('manager'))
                ->postJson('/people/'.$target->id.'/invite', ['email' => "evil{$i}@example.com"])
                ->assertStatus(403)->assertJsonPath('ok', false);

            $this->assertSame("real{$i}@example.com", $target->fresh()->email, $perm);
        }
        Mail::assertNothingSent();
    }

    /** メールが空の Administrator に、管理者が自分のメールを付けることもできない（1人ずつ・まとめての両方）。 */
    public function test_manager_cannot_give_an_email_to_an_admin_without_one(): void
    {
        Mail::fake();
        $admin = $this->person('admin', ['name' => '見本上子', 'email' => null, 'office' => '東京']);
        $this->actingAsPerson($this->person('manager'));

        $this->postJson('/people/'.$admin->id.'/invite', ['email' => 'evil@example.com'])->assertStatus(403);
        $this->post('/people-email-bulk', ['pick' => ['0'], 'rows' => [[
            'person_id' => $admin->id, 'name' => '見本上子', 'kana' => '', 'email' => 'evil@example.com', 'office' => '東京',
        ]]]);

        $this->assertNull($admin->fresh()->email);
        Mail::assertNothingSent();
    }

    public function test_resending_to_the_same_email_still_works(): void
    {
        Mail::fake();
        $target = $this->person('staff', ['email' => 'same@example.com'] + $this->used());

        $this->actingAsPerson($this->person('manager'))
            ->postJson('/people/'.$target->id.'/invite', ['email' => 'Same@example.com'])->assertOk();

        $this->assertSame('same@example.com', $target->fresh()->email);
        Mail::assertSent(LoginInviteMail::class);
    }

    /** 「決めた日時」の記録が無い前からの利用者でも、送り直し→書き換えの2回の操作で変えられない。 */
    public function test_resending_first_does_not_open_the_gate(): void
    {
        Mail::fake();
        $old = $this->person('employee', ['email' => 'old@example.com', 'password' => 'secret-pass', 'password_set_at' => null, 'must_onboard' => false]);
        $this->actingAsPerson($this->person('manager'));

        $this->postJson('/people/'.$old->id.'/invite', ['email' => 'old@example.com'])->assertOk();
        $this->postJson('/people/'.$old->id.'/invite', ['email' => 'evil@example.com'])->assertStatus(403);
        $this->assertSame('old@example.com', $old->fresh()->email);
    }

    public function test_typo_can_be_fixed_before_first_login_and_admin_can_always_change(): void
    {
        Mail::fake();
        $new = $this->person('staff', ['email' => 'typo@example.com', 'password' => 'temp-pass', 'password_set_at' => null, 'must_onboard' => true]);
        $this->actingAsPerson($this->person('manager'))
            ->postJson('/people/'.$new->id.'/invite', ['email' => 'right@example.com'])->assertOk();
        $this->assertSame('right@example.com', $new->fresh()->email);

        $old = $this->person('staff', ['email' => 'old@example.com'] + $this->used());
        $this->actingAsPerson($this->person('admin'))
            ->postJson('/people/'.$old->id.'/invite', ['email' => 'moved@example.com'])->assertOk();
        $this->assertSame('moved@example.com', $old->fresh()->email);
    }
}
