<?php

namespace Tests\Unit;

use App\Support\ClientName;
use PHPUnit\Framework\TestCase;

/** 会社名の「様」（2026-12-10 小沼さん「会社名の後は絶対に様」「検索で様が入っていても」）。 */
class ClientNameSamaTest extends TestCase
{
    public function test_with_sama(): void
    {
        $this->assertSame('株式会社かんき出版様', ClientName::withSama('株式会社かんき出版'));
        $this->assertSame('株式会社かんき出版様', ClientName::withSama(' 株式会社かんき出版様 '));   // 重ねない
        $this->assertSame('A様（B様）', ClientName::withSama('A様（B様）'));
        $this->assertSame('東京都御中', ClientName::withSama('東京都御中'));
        $this->assertSame('', ClientName::withSama(null));
        $this->assertSame('顧客名なし', ClientName::withSama('顧客名なし'));
        $this->assertSame('未定', ClientName::withSama('未定'));
    }

    public function test_strip_for_search(): void
    {
        $this->assertSame('株式会社かんき出版', ClientName::stripForSearch('株式会社かんき出版様'));
        $this->assertSame('かんき 格付け', ClientName::stripForSearch('かんき様 格付け'));
        $this->assertSame('東京都', ClientName::stripForSearch('東京都御中'));
        $this->assertSame('格付け', ClientName::stripForSearch('格付け'));
    }
}
