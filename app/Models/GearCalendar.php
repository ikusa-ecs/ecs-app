<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 車・音響機材の台帳の1行（2026-12-02 小沼さん）。機材1つ＝Googleのリソースカレンダー1つ。
 * 読み書きの正本＝App\Support\GearCalendars。⚠ 予約そのものはGoogleカレンダーが正（ここには持たない）。
 */
class GearCalendar extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'sort' => 'integer',
            'repair_from' => 'date',
            'repair_until' => 'date',
        ];
    }
}
