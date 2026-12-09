<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * スタッフが作る請求書（1行＝1人×1か月・2026-12-09 小沼さん）。
 * status：draft（下書き）→ submitted（提出・チェック待ち）→ approved（OK・まだ格納していない）→ stored（OK・格納済み）
 *         submitted → returned（差し戻し・本人が直して出し直す）
 * 書き込みは StaffInvoiceController（本人の分だけ）と StaffInvoiceCheckController（社員以上）から。
 */
class StaffInvoice extends Model
{
    protected $table = 'staff_invoices';

    protected $guarded = [];

    /** 本人が直せる状態（下書き・差し戻し）。 */
    public const EDITABLE = ['draft', 'returned'];

    public const LABELS = [
        'draft' => '下書き',
        'submitted' => '提出済み（チェック待ち）',
        'returned' => '差し戻し',
        'approved' => 'OK（格納まだ）',
        'stored' => 'OK・格納済み',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime', 'returned_at' => 'datetime', 'approved_at' => 'datetime', 'stored_at' => 'datetime',
            'snapshot' => 'array', 'was_returned' => 'boolean', 'absences' => 'array', 'lates' => 'array',
        ];
    }

    public function travels(): HasMany
    {
        return $this->hasMany(StaffInvoiceTravel::class)->orderBy('date');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(StaffInvoiceExpense::class)->orderBy('date')->orderBy('id');
    }

    /** 本人が自分で足した品目（常勤のぶんなど・2026-12-09 小沼さん）。 */
    public function items(): HasMany
    {
        return $this->hasMany(StaffInvoiceItem::class)->orderBy('sort')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status ?: 'draft', self::EDITABLE, true);
    }

    /** 締切（勤務月の翌月5日）を過ぎてから出したか。止めはしない・印だけ。 */
    public function isLate(): bool
    {
        return $this->submitted_at !== null
            && $this->submitted_at->copy()->startOfDay()->gt(Carbon::createFromFormat('Y-m-d', $this->ym.'-01')->addMonth()->day(5));
    }
}
