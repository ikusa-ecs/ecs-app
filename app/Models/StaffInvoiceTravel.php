<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 請求書の交通費（1日1行・往復の金額・2026-12-09 小沼さん）。 */
class StaffInvoiceTravel extends Model
{
    protected $table = 'staff_invoice_travels';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'integer'];
    }
}
