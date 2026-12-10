<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 「コンテンツのかぶり」の調整メモ（案件ごと1行・2026-12-10 小沼さん）。テーブルは project_overlap_notes。
 *
 * かぶっている物品は「手入力（items_manual）」と「自動（items_auto）」を分けて持つ。
 * 将来 ECS に物品リストを持ったら、items_auto だけを自動で入れ直し、画面では両方を並べて出す想定
 * （人の書いた items_manual は自動処理で上書きしない）。今は items_auto を使う処理は無い。
 */
class ProjectOverlapNote extends Model
{
    protected $table = 'project_overlap_notes';

    /** 選べる状態（空＝未入力）。⚠ 増やすならここ1か所。 */
    public const STATUSES = ['要調整', '調整済み'];

    protected $fillable = ['project_id', 'items_manual', 'items_auto', 'note', 'status', 'updated_by'];

    /** かぶっている物品（自動と手入力を並べた形・画面用）。 */
    public function itemsText(): string
    {
        return implode('・', array_values(array_filter([
            trim((string) $this->items_auto),
            trim((string) $this->items_manual),
        ], fn ($v) => $v !== '')));
    }
}
