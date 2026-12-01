<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 案件を拠点のイベントカレンダーに入れた予定の控え（2026-12-01 小沼さん・FB No.33）。
 * 書き込みは App\Support\ProjectEventCalendar からだけ。
 */
class ProjectCalendarEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'linked' => 'boolean',
            'registered_at' => 'datetime',
            'invited_emails' => 'array',   // ECSが招待したゲスト（2026-12-01・DirectorCalendarInvite）
        ];
    }
}
