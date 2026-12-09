<?php

namespace Tests\Unit;

use App\Support\StaffAllowances;
use App\Support\StaffInvoiceDraft;
use PHPUnit\Framework\TestCase;

/**
 * 請求書の目安（マニュアル「請求書作成（26年5月～）」の書き方・標準単価）。2026-10-13。
 */
class StaffInvoiceDraftTest extends TestCase
{
    private function c(string $ymd, array $o = []): array
    {
        return $o + ['ymd' => $ymd, 'name' => '戦国運動会', 'format' => 'リアル', 'roleCode' => 'FC',
            'dayType' => '本番', 'lodging' => '', 'cancelled' => false, 'status' => '確定'];
    }

    /** 手当の記録の1行（StaffAllowances::row の形）。 */
    private function a(string $md, string $date, string $kind, int $unit, string $project = '', string $note = ''): array
    {
        return ['id' => 1, 'staffId' => 'S', 'staff' => '', 'projectId' => '', 'project' => $project, 'date' => $date, 'md' => $md,
            'kind' => $kind, 'count' => 1, 'unit' => $unit, 'amount' => $unit, 'note' => $note, 'by' => '', 'auto' => false, 'switchable' => false];
    }

    public function test_items_follow_the_manual(): void
    {
        $d = StaffInvoiceDraft::build([
            $this->c('2026-10-05', ['roleCode' => 'MC']),
            $this->c('2026-10-12'),
            $this->c('2026-10-18', ['format' => 'リアルロング', 'lodging' => '前泊有']),
            // はしご＝同じ日に2案件（リアル）
            $this->c('2026-10-20', ['roleCode' => 'MC']),
            $this->c('2026-10-20', ['roleCode' => 'MC', 'name' => '謎パ']),
            $this->c('2026-10-25', ['format' => 'オンライン']),
            $this->c('2026-10-10', ['dayType' => 'リハ日', 'name' => '鷹狩り']),
            $this->c('2026-10-30', ['dayType' => '前日設営']),
            $this->c('2026-10-28', ['cancelled' => true, 'name' => '水合戦']),
        ], '新宿', [
            // 前日設営・リハは手当の記録（アサインから自動で入る行）を見る（2026-10-13）。
            $this->a('10/30', '2026-10-30', '前日設営手当', 4000),
            $this->a('10/10', '2026-10-10', '事前リハーサル手当', 2000, '鷹狩り'),
            // 4時間以上のリハ＝1日分として数える。
            $this->a('10/31', '2026-10-31', StaffAllowances::SIX_HOURS, 9000, 'NEW運動会'),
            // 自動で数えるMCと同じ日に手で入れても二重にしない。アサインに無い日は足す。
            $this->a('10/5', '2026-10-05', 'MC手当', 1000),
            $this->a('10/26', '2026-10-26', 'MC手当', 1000),
            $this->a('10/11', '2026-10-11', '大型手当', 3000, '', '大型の手当'),
        ]);

        $labels = array_column($d['items'], 'label');
        $this->assertContains('オンラインイベント：10/25', $labels);
        $this->assertContains('リアルイベント：10/5、12、18', $labels, '同じ月は日だけ続ける・中止とリハ日・前日設営は入れない');
        $this->assertContains('リアルイベント2案件/日：10/20', $labels);
        $this->assertContains('MC手当：10/5、10/20(2案件)、10/26', $labels);
        $this->assertContains('ロング手当：10/18', $labels);
        $this->assertContains('前日設営手当：10/30', $labels);
        $this->assertContains('事前リハーサル手当：10/10（鷹狩りリハーサル）', $labels);
        $this->assertContains('前泊手当：10/17（10/18本番の戦国運動会のため）', $labels);

        $byLabel = array_column($d['items'], null, 'label');
        $this->assertSame(27000, $byLabel['リアルイベント：10/5、12、18']['amount']);
        $this->assertSame(13500, $byLabel['リアルイベント2案件/日：10/20']['price'], '2案件/日＝×1.5');
        $this->assertSame(4000, $byLabel['MC手当：10/5、10/20(2案件)、10/26']['amount']);
        $this->assertContains('リアルイベント（4時間以上のリハ・設営＝1日分）：10/31（NEW運動会）', $labels);
        $this->assertSame(9000, $byLabel['リアルイベント（4時間以上のリハ・設営＝1日分）：10/31（NEW運動会）']['amount']);
        // 大型手当は自動ぶんと手入力ぶんを1行にまとめる（2026-12-09 小沼さん・1件1行から変更）。
        $this->assertContains('大型手当：10/11', $labels);

        $checks = implode("\n", $d['checks']);
        $this->assertStringContainsString('最寄り駅「新宿」', $checks);
        $this->assertStringContainsString('キャンセル料の対象かも：10/28 水合戦', $checks);
        $this->assertStringContainsString('二重に数えていません：MC手当 10/5', $checks);
    }

    /** 報酬規定（2026-10-13）：大型MCとMCは併用不可・遅刻の減額は引く・キャンセル料は入れた金額。 */
    public function test_rules_from_the_pay_regulation(): void
    {
        $d = StaffInvoiceDraft::build([
            $this->c('2026-10-05', ['roleCode' => 'MC']),
            $this->c('2026-10-12', ['roleCode' => 'MC']),
        ], '', [
            $this->a('10/12', '2026-10-12', '大型MC手当', 2000, '大運動会'),
            $this->a('10/5', '2026-10-05', StaffAllowances::LATE, 3600, '', '2時間遅刻'),
            $this->a('10/20', '2026-10-20', 'キャンセル料', 3000, '', '前日キャンセル'),
        ]);
        $byLabel = array_column($d['items'], null, 'label');
        $this->assertArrayHasKey('MC手当：10/5', $byLabel, '大型MCの日（10/12）はMC手当から外す');
        $this->assertSame(2000, $byLabel['大型MC手当：10/12（大運動会）']['amount']);
        $this->assertSame(-3600, $byLabel['遅刻の減額：10/5（2時間遅刻）']['amount'], '遅刻の減額は引く');
        $this->assertSame(3000, $byLabel['キャンセル料：10/20（前日キャンセル）']['amount']);
        // 9,000×2日 ＋ MC 1,000 ＋ 大型MC 2,000 − 3,600 ＋ 3,000
        $this->assertSame(18000 + 1000 + 2000 - 3600 + 3000, $d['total']);
        $this->assertStringContainsString('大型MC手当と併用不可', implode("\n", $d['checks']));
    }

    /** 人ごとの日給（2026-12-09 小沼さん）。入っていればそれ（×1.5・×2・4時間以上のリハにも効く）、空なら標準。 */
    public function test_own_daily_rate_replaces_standard(): void
    {
        $cases = [
            $this->c('2026-10-05'),
            $this->c('2026-10-12'), $this->c('2026-10-12', ['name' => '2本目']),
            $this->c('2026-10-20', ['format' => 'オンライン']),
        ];
        $six = $this->a('10/25', '2026-10-25', StaffAllowances::SIX_HOURS, 9000, 'リハ');

        $d = StaffInvoiceDraft::build($cases, '', [$six], ['リアル' => 10000, 'オンライン' => null]);
        $byLabel = array_column($d['items'], null, 'label');
        $this->assertSame(10000, $byLabel['リアルイベント：10/5']['price']);
        $this->assertSame(15000, $byLabel['リアルイベント2案件/日：10/12']['price'], '1日2案件＝その人の日給×1.5');
        $this->assertSame(6000, $byLabel['オンラインイベント：10/20']['price'], 'オンラインは空＝標準');
        $this->assertSame(10000, $byLabel['リアルイベント（4時間以上のリハ・設営＝1日分）：10/25（リハ）']['amount']);
        $this->assertSame(10000 + 15000 + 6000 + 10000, $d['total']);
        $this->assertStringContainsString('リアル 10,000円', implode("\n", $d['checks']));

        // 空（null・0）＝標準のまま。
        $std = StaffInvoiceDraft::build($cases, '', [$six], ['リアル' => null, 'オンライン' => 0]);
        $this->assertSame(9000 + 13500 + 6000 + 9000, $std['total']);
        $this->assertStringNotContainsString('この人だけの金額', implode("\n", $std['checks']));
    }

    /** 大型手当は規模「大型」の本番から自動（2026-12-09 小沼さん）。同じ日の手入力は足さない・別の日の手入力は足す。 */
    public function test_large_allowance_is_automatic_and_not_doubled(): void
    {
        $d = StaffInvoiceDraft::build([
            $this->c('2026-11-05', ['scale' => '大型']),
            $this->c('2026-11-12', ['scale' => '大型']),
            $this->c('2026-11-13', ['scale' => '中型']),
            $this->c('2026-11-14', ['scale' => '大型', 'cancelled' => true]),
            $this->c('2026-11-15', ['scale' => '大型', 'dayType' => 'リハ']),
        ], '', [
            $this->a('11/5', '2026-11-05', '大型手当', 3000, '大運動会'),   // 自動と同じ日＝足さない
            $this->a('11/20', '2026-11-20', '大型手当', 3000, '別の大型'),  // アサインに無い日＝足す
        ]);
        $big = array_values(array_filter($d['items'], fn ($i) => str_starts_with($i['label'], '大型手当')));
        $this->assertCount(1, $big, '大型手当は1行にまとめる（手入力ぶんを別の行で二重に出さない）');
        $this->assertSame('大型手当：11/5、12、20', $big[0]['label']);
        $this->assertSame(9000, $big[0]['amount']);   // 3回×3,000円（12/9 訂正）
        $this->assertStringContainsString('大型手当 11/5', implode("\n", $d['checks']));
    }
}
