<?php

namespace App\Models;

use App\Support\StaffAllowances;
use Illuminate\Database\Eloquent\Model;

/**
 * 手当の種類ごとの設定（2026-12-09 小沼さん）。足した種類（is_custom）と、もとからある種類の説明の書き換え。
 * 読むのは StaffAllowances だけ。書き込みは App\Http\Controllers\AllowanceKindController から。
 */
class AllowanceKindSetting extends Model
{
    protected $table = 'allowance_kind_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_custom' => 'boolean', 'active' => 'boolean', 'amount' => 'integer', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => StaffAllowances::flush());
        static::deleted(fn () => StaffAllowances::flush());
    }
}
