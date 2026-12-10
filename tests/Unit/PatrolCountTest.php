<?php

namespace Tests\Unit;

use App\Support\PatrolCount;
use PHPUnit\Framework\TestCase;

class PatrolCountTest extends TestCase
{
    public function test_patrol_field_wins(): void
    {
        $this->assertSame(1, PatrolCount::of(1, '関丸'));
        $this->assertSame(2, PatrolCount::of('2', '4'));
    }

    public function test_number_only_note_counts_when_patrol_is_empty(): void
    {
        // 1/20 本能寺のFC＝担当の欄に「4」（巡回の欄は空）
        $this->assertSame(4, PatrolCount::of(null, '4'));
        $this->assertSame(4, PatrolCount::of('', '４'));
        $this->assertSame(3, PatrolCount::of(null, '巡3'));
        $this->assertSame(2, PatrolCount::of(null, '巡回 2'));
    }

    public function test_text_note_is_zero(): void
    {
        $this->assertSame(0, PatrolCount::of(null, '関丸'));
        $this->assertSame(0, PatrolCount::of(null, '軍師4'));
        $this->assertSame(0, PatrolCount::of(null, ''));
    }
}
