<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 「時間が来たら勝手に動くもの」の一覧を見張る。
 *
 * ⚠ 自動送信は**気づかないうちに全員へ飛ぶ**ので、増やすときは必ず人が決める。
 *   2026-09-15 に実際にヒヤリとした：人数確定リマインドが平日9時の自動送信になっていたが、
 *   本番にチャットワークのトークンが入っていなかったため**一度も飛んでいなかった**。
 *   トークンを入れた瞬間、翌朝いきなり41件ぶんのメッセージとタスクが飛ぶ状態だった。
 *   → baba「一旦自動送信はやめたい」で止めた。
 */
class ScheduledJobsTest extends TestCase
{
    use RefreshDatabase;

    /** いま自動で動いてよいもの。⚠ ここに無いものが動いていたらテストが落ちる。 */
    private const ALLOWED = [
        // 届かなかった日に知らせるだけ（誰かへ一斉送信はしない）。
        'sheet-sync-watch',
        // 謎解きの紙が120部を切ったら1回だけ知らせる（2026-10-15 baba要望＝自動で送ってほしい）。
        'paper-stock-alert',
        // SFの商談を読んで受信箱に入れるだけ（誰にも送信しない・案件も作らない）。2026-11-20 MTG決定＝ECSが5分おきに自動で読む。
        'sf-pull',
        'sf-pull-all',
        // 車・機材カレンダーに載っている号機名で、案件の移動・音響を書き戻すだけ（誰にも送信しない・Googleには書かない）。2026-12-03 小沼さん。
        'gear-write-back',
        // 人数確定・収支未入力リマインド。平日10時・設定画面のスイッチが入っているときだけ（既定＝切）。2026-12-09 小沼さん。
        'count-deadline-reminder',
        'finance-reminder',
        // 新しい案件の「今日のまとめ」。夕方18時・ECS連絡の部屋へ1通（メンションなし）。「新しい案件（全部）」の部屋を決めたときだけたまる・0件なら送らない。2026-12-21 小沼さん「まとめては連絡部屋」。
        'new-project-digest',
        // エントリー締切の当日の朝9時・人が足りない追加案件をDへ（マイページの通知スイッチをオンにしたDだけ To・だれもオンでなければ送らない）。2026-12-22 小沼さん「締切の当日の朝」。
        'entry-deadline-notice',
        // 新人スタッフの初回フォロー所感のお願い。毎朝9時・昨日が開催日で新人が初めて入った案件ごとに1回だけ、ECS連絡の部屋でDへ。2026-12-23 小沼さん。
        'first-follow-request',
    ];

    private function names(): array
    {
        return collect(app(Schedule::class)->events())
            ->map(fn ($e) => (string) $e->description)
            ->filter()
            ->values()
            ->all();
    }

    public function test_勝手に動くものが増えていない(): void
    {
        foreach ($this->names() as $name) {
            $this->assertContains($name, self::ALLOWED,
                "「{$name}」が自動で動く設定になっています。"
                .'人に一斉送信するものを自動にするときは、必ず baba の判断を取ってから '
                .'ScheduledJobsTest::ALLOWED に足してください。');
        }
    }

    /**
     * 人数確定・収支未入力リマインドは、設定画面のスイッチが入っているときだけ平日10時に動く。
     * （2026-09-15 baba「一旦やめたい」で止め → 2026-12-09 小沼さん「10時に自動で」。既定＝切）
     */
    public function test_リマインドはスイッチが切なら動かない(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => in_array($e->description, ['count-deadline-reminder', 'finance-reminder'], true));
        $this->assertCount(2, $events);
        \Carbon\Carbon::setTestNow('2026-12-09 10:00');   // 平日（土日祝に回すと「休みなので動かない」が正しくなるため日付を決める）

        foreach ($events as $e) {
            $this->assertSame('0 10 * * 1-5', $e->expression, $e->description.' は平日10時');
            \App\Support\AutoReminders::set(false);
            $this->assertFalse($e->filtersPass($this->app), $e->description.' が切なのに動く');
            \App\Models\Setting::put(\App\Support\AutoReminders::KEY, '1');
            $this->assertTrue($e->filtersPass($this->app), $e->description.' が入なのに動かない');
        }
    }
}
