<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 案件の収支（売上・経費明細・メモ）。テーブルは project_finances（案件1件＝1行）。
 * items は経費明細のJSON（費目キー→数量/金額）。マイページ収支入力の保存先。
 */
class ProjectFinance extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'revenue' => 'integer',
            'revenue_sf_amount' => 'integer',
        ];
    }

    /** revenue_source の値：SFの商談金額（税込）から税抜きで仮に入れた売上（2026-12-04 小沼さん）。人が保存したら null に戻す。 */
    public const SOURCE_SF = 'sf';

    /** 売上が「SFから仮に入れたまま」か（人がまだ確かめていない）。 */
    public function isSfProvisional(): bool
    {
        return $this->revenue_source === self::SOURCE_SF;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
