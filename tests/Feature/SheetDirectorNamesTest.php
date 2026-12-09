<?php

namespace Tests\Feature;

use App\Models\SheetSync;
use App\Support\SheetDirectorNames;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * アサイン表に書いてある D の名前を、案件IDごとに読む（2026-12-09 小沼さん）。
 * 名簿に無い人（AJさんなど）でも、書いてあるとおりの名前を返す。D 以外の人は返さない。
 */
class SheetDirectorNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_表のDの名前を案件IDで返す(): void
    {
        $a = 4;
        $cols = $a + 12;
        $row = fn (array $cells) => array_replace(array_fill(0, $cols, ''), $cells);

        $rows = [
            $row([$a => '1']), $row([]), $row([]),
            $row([$a => '日程', $a + 3 => '12月23日(水)']),
            $row([$a => 'コンテンツ', $a + 3 => 'ARENA場所貸し']),
            $row([$a => '顧客名（代理店名）', $a + 3 => '〇〇株式会社']),
            $row([$a => '運営人数 / 形式', $a + 3 => '3名']),
            $row([$a => 'NO', $a + 1 => '名前', $a + 4 => 'P']),
            $row([$a => '1', $a + 1 => 'AJ 次郎', $a + 4 => 'D']),
            $row([$a => '2', $a + 1 => '現場 三郎', $a + 4 => 'FC']),
        ];

        SheetSync::create([
            'source' => 'gas', 'tab' => '202612', 'period' => Carbon::today()->format('Y-m'), 'office' => '東京',
            'rows' => $rows, 'project_ids' => [(string) $a => 'P-2026-1150'],
        ]);

        $this->assertSame(['P-2026-1150' => 'AJ 次郎'], SheetDirectorNames::byProject());
    }
}
