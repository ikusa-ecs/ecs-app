<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 案件の「アサイン状況」が確定になったら、その案件の D に知らせる（2026-12-22 小沼さん・マイページの通知設定「案件のアサインが確定したとき」）。
 *
 * ・入口は Project の保存1か所（日別ボードの「✓ 確定にする」・案件一覧・案件編集、どこから変えても同じ）。
 * ・送るのは「確定以外 → 確定」に変わったときだけ（確定のまま別の欄を直しても送らない）。
 * ・宛先＝その案件の D のうち、マイページのスイッチをオンにした人だけ（To）。だれもオンでなければ送らない。
 * 送らないとき：新しく作った案件（取込で最初から確定など）・キャンセル・開催日が過ぎた案件（昔の取込で確定にしたもの）。
 * ⚠ 送れなくても案件の保存は止めない。
 */
final class AssignConfirmNotice
{
    /** 保存のあとに呼ぶ（Project::saved）。 */
    public static function onSaved(Project $project): void
    {
        // ⚠ wasRecentlyCreated は作ったあとずっと true のままなので使わない（作ったときは wasChanged が空＝送らない）。
        if (! $project->wasChanged('status') || (string) $project->status !== '確定') {
            return;
        }
        if (! self::shouldSend($project)) {
            return;
        }
        $pid = (string) $project->id;
        DB::afterCommit(function () use ($pid) {
            try {
                $p = Project::find($pid);
                if ($p && (string) $p->status === '確定' && self::shouldSend($p)) {
                    self::send($p);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public static function shouldSend(Project $project): bool
    {
        if ($project->is_cancelled) {
            return false;
        }
        if (! $project->start_date) {
            return true;
        }
        try {
            return Carbon::parse($project->start_date)->toDateString() >= Carbon::now('Asia/Tokyo')->toDateString();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function send(Project $project): void
    {
        $to = MyNotify::toLines(MyNotify::directorsOf($project), MyNotify::ASSIGN);
        if ($to === '') {
            return;
        }
        MyNotify::post($to, self::body($project));
    }

    public static function body(Project $project): string
    {
        return '[info][title]✅ アサインが確定しました[/title]'.implode("\n", MyNotify::projectLines($project)).'[/info]';
    }
}
