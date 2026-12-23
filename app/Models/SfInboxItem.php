<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * SFの商談の受信箱。テーブルは sf_inbox_items（2026-11-16）。
 * ⚠ ここに入っただけでは案件（projects）は変わらない。登録は App\Support\SfInboxRegister。
 */
class SfInboxItem extends Model
{
    protected $table = 'sf_inbox_items';

    protected $guarded = [];

    /** 取り込み待ち。 */
    public const WAITING = 'waiting';

    /** 案件として登録ずみ。 */
    public const REGISTERED = 'registered';

    /** 見送り（消さずに残す）。 */
    public const SKIPPED = 'skipped';

    /**
     * 「人ではなく仕組みが見送りにした」の印（decided_by に入れる・2026-11-30）。
     * 商品がぜんぶ「無視」（アサインがいらない商品）だけの商談は、はじめから見送りに入れる（App\Support\SfPull）。
     * 人が押した見送りと見分けるために使う。人が「取り込み待ちに戻す」を押すと decided_by はその人に変わる。
     */
    public const AUTO_NO_ASSIGN = 'auto:no-assign';

    /** 仕組みが見送りにした商談か（画面の札に使う）。 */
    public function isAutoSkipped(): bool
    {
        return $this->status === self::SKIPPED && $this->decided_by === self::AUTO_NO_ASSIGN;
    }

    public const LABELS = [
        self::WAITING => '取り込み待ち',
        self::REGISTERED => '登録ずみ',
        self::SKIPPED => '見送り',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'pending_payload' => 'array',   // 登録したあとにSFで変わった中身（2026-12-23・SfChange）
            'changed_at' => 'datetime',
            // 受信箱の「✏ 編集」で直した内容（2026-12-04）。null＝直しなし。中身の形は App\Support\SfInboxDraft。
            'edits' => 'array',
            'received_at' => 'datetime',
            'decided_at' => 'datetime',
            'lost_at' => 'datetime',        // 失注でキャンセルにした（2026-12-14・SfLostCancel）
            'lost_seen_at' => 'datetime',
            'is_sample' => 'boolean',
        ];
    }
}
