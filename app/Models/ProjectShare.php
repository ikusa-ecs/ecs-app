<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 案件の拠点間共有（設計書19.2）。テーブルは project_shares。
 * 「登録拠点ではない拠点が、この案件にヘルプ／巻き取りで関わっている」という1関係。
 */
class ProjectShare extends Model
{
    protected $table = 'project_shares';

    protected $guarded = [];

    protected static function booted(): void
    {
        // 巻き取り先はカレンダーの題名に出るので、変わったら予定も直す（2026-12-23）。
        // ⚠ まとめて消す処理（->where(...)->delete()）はここを通らない＝その場所で CalendarFollow を呼ぶ。
        static::saved(fn (ProjectShare $s) => ($s->wasRecentlyCreated || $s->wasChanged()) && \App\Support\CalendarFollow::projectChanged($s->project_id));
        static::deleted(fn (ProjectShare $s) => \App\Support\CalendarFollow::projectChanged($s->project_id));
        // お願いした・区分を変えた・外したを、その拠点のアサイン担当に知らせる（2026-12-25 小沼さん）。
        static::created(fn (ProjectShare $s) => \App\Support\ProjectChangeNotice::shareChanged($s, null, $s->kind));
        static::updated(fn (ProjectShare $s) => \App\Support\ProjectChangeNotice::shareChanged($s, $s->getOriginal('kind'), $s->kind));
        static::deleted(fn (ProjectShare $s) => \App\Support\ProjectChangeNotice::shareChanged($s, $s->getOriginal('kind'), null));
    }

    /** 対象案件（おおもと）。 */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
