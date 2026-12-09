<?php

namespace App\Models;

use App\Support\StaffAllowances;
use Illuminate\Database\Eloquent\Model;

/**
 * 手当の金額の履歴（「この日から この金額」・2026-12-09 小沼さん）。読むのは StaffAllowances::amountOn だけ。
 * 書き込みは App\Http\Controllers\AllowanceKindController から。
 */
class AllowanceKindAmount extends Model
{
    protected $table = 'allowance_kind_amounts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'effective_from' => 'date'];
    }

    protected static function booted(): void
    {
        // 書き換えたら、覚えておいた種類・金額を読み直す（同じリクエストの中でも新しい金額で数える）。
        static::saved(fn () => StaffAllowances::flush());
        static::deleted(fn () => StaffAllowances::flush());
    }
}
