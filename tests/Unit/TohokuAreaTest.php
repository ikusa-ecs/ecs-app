<?php

namespace Tests\Unit;

use App\Support\TohokuArea;
use PHPUnit\Framework\TestCase;

class TohokuAreaTest extends TestCase
{
    public function test_会場住所が東北6県なら登録拠点が東京でも東北(): void
    {
        $this->assertTrue(TohokuArea::isTohoku('東京', '〒960-0406 福島県伊達市堂ノ内 イオンモール伊達'));
        $this->assertTrue(TohokuArea::isTohoku('東京', '宮城県仙台市青葉区'));
    }

    public function test_登録拠点が東北なら住所が無くても東北(): void
    {
        $this->assertTrue(TohokuArea::isTohoku('東北', ''));
    }

    public function test_東北以外の住所は東北ではない(): void
    {
        $this->assertFalse(TohokuArea::isTohoku('東京', '東京都江東区有明'));
        $this->assertFalse(TohokuArea::isTohoku('', null));
    }
}
