<?php

namespace Tests\Feature;

use App\Mail\LoginInviteMail;
use App\Models\Office;
use App\Models\Person;
use App\Support\AccountRequestIntake;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** 発行依頼フォームからのアカウント自動発行（POST /sheet-sync kind=accounts・2026-12-25 小沼さん）。 */
class AccountRequestIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ecs.sheet_sync_token' => 'tok', 'services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);
        Mail::fake();
        foreach (['東京', '大阪'] as $i => $o) {
            Office::firstOrCreate(['name' => $o], ['active' => true, 'sort_order' => $i]);
        }
    }

    private function row(string $name, string $email, string $office = '大阪', string $kana = '', int $row = 5, string $note = ''): array
    {
        return compact('row', 'name', 'kana', 'email', 'office', 'note');
    }

    private function send(array ...$rows): array
    {
        return $this->postJson('/sheet-sync', ['token' => 'tok', 'kind' => 'accounts', 'rows' => $rows])->assertOk()->json('results');
    }

    private function staff(array $a): Person
    {
        return PersonFactory::new()->staff()->create($a + ['office' => '大阪', 'email' => null, 'invited_at' => null, 'password_set_at' => null]);
    }

    public function test_new_person_is_created_and_invited(): void
    {
        $r = $this->send($this->row('新人 花子', 'Hana@Example.jp', '大阪', 'しんじん はなこ'));

        $this->assertTrue($r[0]['done'] && $r[0]['sent']);
        $p = Person::where('email', 'Hana@Example.jp')->firstOrFail();
        $this->assertSame(['staff', 'staff', '大阪', true], [$p->role, $p->permission, $p->office, (bool) $p->must_onboard]);
        $this->assertStringStartsWith('S-', $p->id);
        Mail::assertSent(LoginInviteMail::class, 1);
        Http::assertSent(fn ($q) => str_contains(urldecode($q->body()), '新人') && ! str_contains(urldecode($q->body()), 'Example.jp'));

        // もう一度届いても、作り直さない・送り直さない・報告もしない。チェックだけ付ける。
        $r = $this->send($this->row('新人 花子', 'hana@example.jp'));
        $this->assertSame([true, false], [$r[0]['done'], $r[0]['sent']]);
        $this->assertSame(1, Person::where('name', 'like', '新人%')->count());
        Mail::assertSent(LoginInviteMail::class, 1);
        Http::assertSentCount(1);
    }

    public function test_person_on_the_list_without_email(): void
    {
        $p = $this->staff(['name' => '名簿太郎']);
        $this->assertTrue($this->send($this->row('名簿　太郎', 'taro@example.jp'))[0]['sent']);
        $this->assertSame('taro@example.jp', $p->fresh()->email);
        $this->assertNotNull($p->fresh()->invited_at);
        $this->assertSame(1, Person::where('name', '名簿太郎')->count());
    }

    public function test_unclear_people_are_not_touched(): void
    {
        $this->staff(['name' => '斎藤一', 'name_kana' => 'さいとうはじめ']);
        $this->staff(['name' => '別 人', 'email' => 'used@example.jp']);
        $this->staff(['name' => '変更 済', 'email' => 'old@example.jp']);
        $this->staff(['name' => '東京 子', 'office' => '東京']);
        PersonFactory::new()->create(['name' => '社員 さん', 'office' => '大阪', 'email' => null]);
        $before = Person::count();

        $r = $this->send(
            $this->row('齋藤一', 'a@example.jp'),                         // 漢字の形ちがい
            $this->row('斉東肇', 'b@example.jp', '大阪', 'サイトウ ハジメ'),   // よみが同じ
            $this->row('知らない 人', 'USED@example.jp'),                   // 別の人のメール
            $this->row('変更 済', 'new@example.jp'),
            $this->row('東京 子', 'c@example.jp', '大阪'),
            $this->row('社員 さん', 'd@example.jp'),
            $this->row('拠点 なし', 'e@example.jp', '火星'),
            $this->row('変な http://x', 'f@example.jp'),
            $this->row('メール 変', 'xxx'),
        );

        foreach ($r as $i => $x) {
            $this->assertFalse($x['done'], "{$i}番目：{$x['message']}");
        }
        $this->assertSame($before, Person::count());
        Mail::assertNothingSent();
        Http::assertSentCount(1);

        // 前と同じ理由で止まっている人は、2回目からは報告しない。
        $this->send($this->row('メール 変', 'xxx', note: $r[8]['message']));
        Http::assertSentCount(1);
    }

    public function test_mail_failure_is_retried_next_time(): void
    {
        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('送れない'));
        $first = $this->send($this->row('失敗 子', 'x@example.jp'))[0];
        $this->assertSame([false, false], [$first['done'], $first['sent']]);
        $this->assertNull(Person::where('name', 'like', '失敗%')->sole()->invited_at);

        Mail::swap($fake);
        $this->assertTrue($this->send($this->row('失敗 子', 'x@example.jp'))[0]['sent']);
        $this->assertSame(1, Person::where('name', 'like', '失敗%')->count(), '2人に増えない');
    }

    public function test_later_answer_wins_and_daily_limit(): void
    {
        $r = $this->send($this->row('二回 答', 'one@example.jp', row: 5), $this->row('二回 答', 'two@example.jp', row: 6));
        $this->assertSame([[5, false], [6, true]], array_map(fn ($x) => [$x['row'], $x['done']], $r));
        $this->assertSame('two@example.jp', Person::where('name', 'like', '二回%')->sole()->email);

        PersonFactory::new()->staff()->count(AccountRequestIntake::MAX_NEW_PER_DAY)->create();
        $this->assertFalse($this->send($this->row('上限 超', 'z@example.jp'))[0]['done']);
    }

    public function test_wrong_token_and_chatwork_failure(): void
    {
        $this->postJson('/sheet-sync', ['token' => 'x', 'kind' => 'accounts', 'rows' => [$this->row('侵 入', 'q@example.jp')]])->assertForbidden();
        $this->assertSame(0, Person::where('name', 'like', '侵%')->count());

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.chatwork.com/*' => Http::response('', 500)]);
        $this->assertTrue($this->send($this->row('報告 失敗', 'w@example.jp'))[0]['done']);
    }
}
