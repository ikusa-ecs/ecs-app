<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * スタッフが自分で足す品目（常勤のぶんなど・2026-12-09 小沼さん）。金額＝数量×単価（円未満切り捨て＝amount()）。
 * 書き込みは StaffInvoiceController からだけ（本人の分だけ・提出前と差し戻し中だけ）。
 */
class StaffInvoiceItem extends Model
{
    protected $table = 'staff_invoice_items';

    protected $guarded = [];

    /** 単位の選択肢（自由に書いてもよい）。 */
    public const UNITS = ['時間', '日', '回', '式'];

    /** 税区分 => 画面の名前。 */
    public const TAX_TYPES = ['10' => '10%内税', 'free' => '非課税'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:2', 'unit_price' => 'integer', 'sort' => 'integer'];
    }

    /** 金額（数量×単価・円未満切り捨て）。 */
    public function amount(): int
    {
        // 小数のずれを防ぐため、数量を100倍の整数にしてから掛ける。
        return intdiv((int) round((float) $this->qty * 100) * (int) $this->unit_price, 100);
    }

    /** 数量の見せ方（7.50 → 7.5・2.00 → 2）。 */
    public function qtyText(): string
    {
        return rtrim(rtrim(number_format((float) $this->qty, 2, '.', ''), '0'), '.');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StaffInvoice::class, 'staff_invoice_id');
    }
}
