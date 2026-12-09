<?php

namespace Tests\Feature;

use App\Support\CountDeadlineReminderService;
use App\Support\FinanceReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * リマインドの文面（2026-12-09 小沼さん）。
 * 「見にくい」→ 枠で囲む／人数確定は営業さんごと・収支は D ごとにまとめる／メンションは見出しに1回／拠点を見出しに。
 * タスクは D に。D が決まっていない・チャットワークIDが無い（スタッフさん・AJさん）ときは営業さんに。
 */
class ReminderMessageTest extends TestCase
{
    use RefreshDatabase;

    private array $tasks = [];

    private function body(object $service, array $cases, array $ids, string $office = '東京'): string
    {
        $m = new \ReflectionMethod($service, 'buildBody');
        $unknown = [];
        $this->tasks = [];

        return $m->invokeArgs($service, [$cases, $ids, false, &$unknown, &$this->tasks, $office]);
    }

    private function countCase(string $content, string $sales, string $d): array
    {
        return [
            'key' => $content, 'id' => 'P', 'dateStr' => '12/23(水)', 'eventDate' => '2026-12-23', 'daysLeft' => 14,
            'content' => $content, 'client' => '〇〇株式会社', 'sales' => $sales, 'director' => $d,
            'office' => '東京', 'alreadySent' => false,
        ];
    }

    public function test_人数確定は営業さんごと_Dが居なければ営業さんにタスク(): void
    {
        $body = $this->body(new CountDeadlineReminderService, [
            $this->countCase('謎解き', '山田 太郎', '佐藤 花子'),
            $this->countCase('ARENA場所貸し', '山田 太郎', 'AJ 次郎'),   // 名簿に無いD（表に書いてある名前）
            $this->countCase('水合戦', '鈴木 一郎', ''),
        ], ['山田太郎' => '111', '佐藤花子' => '222', '鈴木一郎' => '333']);

        $this->assertStringStartsWith('[info][title]【東京】📣 参加人数の確定のお願い（開催2週間前・3件）', $body);
        $this->assertSame(1, substr_count($body, '[To:111]'));   // 営業さんへのメンションは見出しに1回
        $this->assertStringContainsString('👤 営業 [To:111]山田 太郎さん', $body);
        $this->assertStringContainsString('D AJ 次郎さん', $body);   // 表の名前をそのまま出す
        $this->assertStringContainsString('D 未定', $body);
        $this->assertStringNotContainsString('CWID', $body);

        // タスク：佐藤（D）・山田（AJ さんの案件の営業）・鈴木（D未定の案件の営業）
        $this->assertEqualsCanonicalizing(['222', '111', '333'], array_map('strval', array_keys($this->tasks)));
    }

    public function test_収支はDごと(): void
    {
        $body = $this->body(new FinanceReminderService, [[
            'key' => 'P', 'id' => 'P', 'dateStr' => '12/5(土)', 'eventDate' => '2026-12-05', 'deadline' => '2026-12-10',
            'deadlineStr' => '12/10', 'daysLate' => 3, 'content' => '謎解き', 'client' => '〇〇株式会社', 'office' => '大阪',
            'sales' => '山田 太郎', 'director' => '佐藤 花子', 'alreadySent' => false,
        ]], ['山田太郎' => '111', '佐藤花子' => '222'], '大阪');

        $this->assertStringStartsWith('[info][title]【大阪】💰 収支の入力のお願い（1件）', $body);
        $this->assertStringContainsString('👤 D [To:222]佐藤 花子さん', $body);
        $this->assertStringContainsString('⚠ 締切 12/10（3日すぎ）　営業 山田 太郎さん', $body);
        $this->assertSame(['222'], array_map('strval', array_keys($this->tasks)));
    }
}
