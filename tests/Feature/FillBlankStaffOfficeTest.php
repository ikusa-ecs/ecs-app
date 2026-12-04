<?php

namespace Tests\Feature;

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 拠点が空欄のスタッフだけを東京にする（2026-12-04）。社員・拠点が入っている人には触らない。
 */
class FillBlankStaffOfficeTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_staff_become_tokyo_and_others_are_untouched(): void
    {
        Person::query()->insert([
            ['id' => 'S-901', 'name' => '空欄スタッフ', 'role' => 'staff', 'office' => null],
            ['id' => 'S-902', 'name' => '空文字スタッフ', 'role' => 'staff', 'office' => ''],
            ['id' => 'S-903', 'name' => '名古屋スタッフ', 'role' => 'staff', 'office' => '名古屋'],
            ['id' => 'E-901', 'name' => '空欄社員', 'role' => 'employee', 'office' => null],
        ]);

        $m = require database_path('migrations/2026_12_04_000001_fill_blank_staff_office_tokyo.php');
        $m->up();

        $this->assertSame('東京', Person::find('S-901')->office);
        $this->assertSame('東京', Person::find('S-902')->office);
        $this->assertSame('名古屋', Person::find('S-903')->office);
        $this->assertNull(Person::find('E-901')->office);
    }
}
