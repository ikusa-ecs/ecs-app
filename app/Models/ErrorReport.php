<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 本番のエラー・🐞おかしい報告の記録（2026-12-14）。正本＝App\Support\ErrorWatch。 */
class ErrorReport extends Model
{
    protected $guarded = [];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'notified_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public const KIND_LABELS = [
        'js' => '画面のプログラムが止まった',
        'server' => 'サーバーのエラー（500）',
        'rejected' => '保存を断られた',
        'drive' => 'ドライブのフォルダを作れなかった',
        'report' => '🐞 不具合の報告',
    ];
}
