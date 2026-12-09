<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * スタッフが作る請求書（1行＝1人×1か月・2026-12-09 小沼さん）。今は下書き（status='draft'）だけ。
 * 書き込みは App\Http\Controllers\StaffInvoiceController からだけ（本人の分だけ）。
 */
class StaffInvoice extends Model
{
    protected $table = 'staff_invoices';

    protected $guarded = [];

    public function travels(): HasMany
    {
        return $this->hasMany(StaffInvoiceTravel::class)->orderBy('date');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(StaffInvoiceExpense::class)->orderBy('date')->orderBy('id');
    }
}
