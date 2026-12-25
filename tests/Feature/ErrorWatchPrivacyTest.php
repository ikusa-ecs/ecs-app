<?php

namespace Tests\Feature;

use App\Models\ErrorReport;
use App\Models\Person;
use App\Support\ErrorWatch;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** エラーの記録・知らせに、入力した個人情報が入らないこと（2026-12-25 安全性の棚卸し）。 */
class ErrorWatchPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_error_keeps_the_place_but_not_the_values(): void
    {
        PersonFactory::new()->create(['email' => 'secret-taro@example.com']);
        $me = PersonFactory::new()->create();
        Route::middleware('web')->get('/__dup', function () use ($me) {
            Person::where('id', $me->id)->update(['email' => 'secret-taro@example.com', 'nearest_station' => '秘密駅']);
        });

        $this->actingAsPerson($me)->get('/__dup?q=山田太郎&project=P-1&email=secret-taro@example.com')->assertStatus(500);

        $row = ErrorReport::firstOrFail();
        $all = implode("\n", [$row->message, $row->detail, urldecode((string) $row->url), ErrorWatch::body($row)]);
        foreach (['secret-taro', '秘密駅', '山田太郎'] as $ng) {
            $this->assertStringNotContainsString($ng, $all);
        }
        $this->assertStringContainsString('update people', $row->message);
        $this->assertStringContainsString('people.email', $row->message);
        // テストの中では画面のURLが付かない（コマンド扱い）ので、URLは直接確かめる。案件の番号は残し、検索した名前は落とす。
        $this->assertSame('http://x.test/assign?project=P-1', ErrorWatch::safeUrl('http://x.test/assign?q=山田太郎&project=P-1&email=a@example.com#z'));
    }

    public function test_mysql_messages_and_wrapped_errors(): void
    {
        $make = function (string $sql, string $raw, array $info) {
            $pdo = new \PDOException($raw);
            $pdo->errorInfo = $info;

            return new \Illuminate\Database\QueryException('mysql', $sql, ['himitsu@example.com'], $pdo);
        };
        $dup = $make('insert into `people` (`email`) values (?)', "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'himitsu@example.com' for key 'people.people_email_unique'", ['23000', 1062, '']);
        $this->assertSame('データベースのエラー（23000/1062）：insert people・people.people_email_unique', ErrorWatch::safeMessage($dup));

        $long = $make('update `people` set `height` = ? where `id` = ?', "SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'height' at row 1", ['22001', 1406, '']);
        $wrapped = new \ErrorException($long->getMessage().' (View: x)', 0, 1, 'x', 1, $long);
        $this->assertSame('データベースのエラー（22001/1406）：update people・height', ErrorWatch::safeMessage($wrapped));

        $col = $make('select * from `people` where `x` = ?', "SQLSTATE[42S22]: Column not found: 1054 Unknown column 'x' in 'where clause'", ['42S22', 1054, '']);
        $this->assertSame('データベースのエラー（42S22/1054）：select people・x', ErrorWatch::safeMessage($col));

        $this->assertSame('送れない：（メール） （電話） 案件 P-2026-0001', ErrorWatch::safeMessage(new \RuntimeException('送れない：a.b@example.co.jp 090-1234-5678 案件 P-2026-0001')));
    }

    public function test_reset_link_token_is_not_recorded(): void
    {
        $url = ErrorWatch::safeUrl('https://ecs.test/reset-password/abcdef123456?email=a@example.com');
        $this->assertSame('https://ecs.test/reset-password/…', $url);
    }

    /** ほかの人と同じメールは、500ではなく入力チェックで断る（マイプロフィール・マイページ・初回の初期設定）。 */
    public function test_duplicate_email_is_refused_before_the_database(): void
    {
        PersonFactory::new()->create(['email' => 'taken@example.com']);
        $me = PersonFactory::new()->create(['email' => 'mine@example.com', 'role' => 'staff', 'permission' => 'staff', 'must_onboard' => false]);
        $this->actingAsPerson($me);

        foreach (['/profile', '/profile/basic'] as $path) {
            $this->post($path, ['name' => 'わたし', 'email' => 'taken@example.com'])->assertSessionHasErrors('email');
            $this->post($path, ['name' => 'わたし', 'email' => 'mine@example.com'])->assertSessionHasNoErrors();
        }
        $me->forceFill(['must_onboard' => true])->save();
        $this->post('/onboarding', ['email' => 'taken@example.com'])->assertSessionHasErrors('email');
        $this->assertSame('mine@example.com', $me->fresh()->email);
    }
}
