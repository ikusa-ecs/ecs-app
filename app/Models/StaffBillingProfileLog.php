<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 請求元・振込先を「本人以外が見た」「直した」の記録（2026-12-09 小沼さん）。
 * ⚠ 値そのものは入れない（どの項目を直したか、の名前だけ）。書き込みは App\Support\StaffBillingAccess::log からだけ。
 */
class StaffBillingProfileLog extends Model
{
    protected $table = 'staff_billing_profile_logs';

    protected $guarded = [];

    public const UPDATED_AT = null;
}
