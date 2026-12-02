<?php

namespace Tests\Unit;

use App\Support\MonthlySheetReader;
use PHPUnit\Framework\TestCase;

/**
 * アサイン表の日程を Y-m-d にそろえる（2026-12-02）。
 * 年つき「2026年8月14日(金)」がそのまま返ると、SheetIdCheck::fits の日付比較で外れて
 * 受け取り時にシート100行目のIDが黙って空にされていた（2026-11-18 発見）。
 */
class MonthlySheetReaderCompleteDateTest extends TestCase
{
    private array $period = ['year' => 2026, 'month' => 8];

    public function test_year_written_dates_become_ymd(): void
    {
        $this->assertSame('2026-08-14', MonthlySheetReader::completeDate('2026年8月14日(金)', $this->period));
        $this->assertSame('2026-08-15', MonthlySheetReader::completeDate('2026/8/15', $this->period));
        $this->assertSame('2026-08-15', MonthlySheetReader::completeDate('2026-08-15', $this->period));
        $this->assertSame('2027-01-03', MonthlySheetReader::completeDate(' 2027年1月3日（日） ', $this->period));
    }

    public function test_dates_without_year_still_use_sheet_year(): void
    {
        $this->assertSame('2026-08-14', MonthlySheetReader::completeDate('8月14日(金)', $this->period));
        // 12月のシートに1月の日付＝翌年（今までどおり）
        $this->assertSame('2027-01-05', MonthlySheetReader::completeDate('1月5日', ['year' => 2026, 'month' => 12]));
    }

    public function test_unreadable_values_are_returned_as_is(): void
    {
        $this->assertSame('2026年 未定', MonthlySheetReader::completeDate('2026年 未定', $this->period));
        $this->assertSame('2026年2月30日', MonthlySheetReader::completeDate('2026年2月30日', $this->period));
        $this->assertSame('', MonthlySheetReader::completeDate('', $this->period));
    }
}
