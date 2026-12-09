<?php

namespace Tests\Feature;

use App\Support\CountDeadlineReminderService;
use App\Support\FinanceReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * リマインドの文面の見た目（2026-12-09 小沼さん「見にくい」→ 枠・日付ごと・メンションは案件の行に）。
 */
class ReminderMessageTest extends TestCase
{
    use RefreshDatabase;

    private function body(object $service, array $cases, array $ids): string
    {
        $m = new \ReflectionMethod($service, 'buildBody');
        $unknown = [];
        $tasks = [];

        return $m->invokeArgs($service, [$cases, $ids, false, &$unknown, &$tasks]);
    }

    public function test_人数確定は日付ごと_メンションは案件の行(): void
    {
        $c = fn ($date, $content, $client, $sales, $d) => [
            'key' => $date.$content, 'id' => 'P', 'dateStr' => $date, 'eventDate' => '2026-12-23', 'daysLeft' => 14,
            'content' => $content, 'client' => $client, 'sales' => $sales, 'director' => $d, 'alreadySent' => false,
        ];
        $body = $this->body(new CountDeadlineReminderService, [
            $c('12/23(水)', '謎解き脱出ゲーム', '〇〇株式会社', '山田 太郎', '佐藤 花子'),
            $c('12/23(水)', '水合戦', '', '鈴木 一郎', ''),
            $c('12/24(木)', 'ヒラメキクエスト', '△△株式会社', '名簿にない人', '佐藤 花子'),
        ], ['山田太郎' => '111', '佐藤花子' => '222', '鈴木一郎' => '333']);

        $this->assertStringStartsWith('[info][title]📣 参加人数の確定のお願い', $body);
        $this->assertSame(1, substr_count($body, '📅 12/23(水)'));   // 同じ日付は1回だけ
        $this->assertStringContainsString('営業 [To:111]山田 太郎さん　／　D [To:222]佐藤 花子さん', $body);
        $this->assertStringContainsString('D 未定', $body);
        $this->assertStringContainsString('営業 名簿にない人さん', $body);
        $this->assertStringNotContainsString('CWID', $body);
    }

    public function test_収支も同じ形(): void
    {
        $body = $this->body(new FinanceReminderService, [[
            'key' => 'P', 'id' => 'P', 'dateStr' => '12/5(土)', 'eventDate' => '2026-12-05', 'deadline' => '2026-12-10',
            'deadlineStr' => '12/10', 'daysLate' => 3, 'content' => '謎解き', 'client' => '〇〇株式会社', 'office' => '東京',
            'sales' => '山田 太郎', 'director' => '佐藤 花子', 'alreadySent' => false,
        ]], ['山田太郎' => '111', '佐藤花子' => '222']);

        $this->assertStringStartsWith('[info][title]💰 収支の入力のお願い（1件）', $body);
        $this->assertStringContainsString('⚠ 締切 12/10（3日すぎ）', $body);
        $this->assertStringContainsString('D [To:222]佐藤 花子さん　／　営業 [To:111]山田 太郎さん', $body);
    }
}
