<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 案件応募。テーブルは applications。設計書8章 applications に対応。
 * 「スタッフ × 案件」を1行で持つ＝本人が個別案件に応募したデータの単一ソース。
 * 「選ばれた率」（応募件数のうち実アサインされた割合）の元になる。
 */
class Application extends Model
{
    protected $table = 'applications';

    // id は自動採番（integer）。FK（staff_id/project_id）だけ文字列。
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'applied_at' => 'datetime',
            'is_trial' => 'boolean',
        ];
    }

    /** 試しのエントリーを外す絞り込みの名前。 */
    public const TRIAL_SCOPE = 'notTrial';

    /**
     * 社員の試し見のエントリー（is_trial）は、ふだんはどこにも出さない（2026-12-17 小沼さん）。
     * エントリー一覧・候補・件数・CSV など、この表を読むところ全部に効く＝画面ごとに書き忘れない。
     * スタッフ画面で本人の分を読むときだけ withTrials() で外す。
     */
    protected static function booted(): void
    {
        static::addGlobalScope(self::TRIAL_SCOPE, fn ($q) => $q->where($q->qualifyColumn('is_trial'), false));
    }

    /** 試しのエントリーも含めて読む（スタッフ画面の本人の分だけ）。 */
    public static function withTrials()
    {
        return static::withoutGlobalScope(self::TRIAL_SCOPE);
    }

    /** スタッフ。people を参照。 */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'staff_id');
    }

    /** 応募先の案件。projects を参照。 */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
