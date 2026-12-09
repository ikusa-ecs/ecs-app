<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 請求書の立替（写真つき・2026-12-09 小沼さん）。写真は local ディスク（storage/app/private）＝URLで直接は開けない。 */
class StaffInvoiceExpense extends Model
{
    protected $table = 'staff_invoice_expenses';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StaffInvoice::class, 'staff_invoice_id');
    }
}
