<?php

namespace App\Support;

use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use Illuminate\Support\Facades\Auth;

/**
 * 案件を保存したら、登録ずみのカレンダーの予定も自動で直す／Dが「確定」になったら自動で招待する（2026-12-23 小沼さん）。
 *
 * 【いつ動くか】保存のたびに案件IDを覚えるだけ。Googleへ送るのは、画面に返事を返したあと（保存は遅くならない・失敗しても保存は済んでいる）。
 *   ・案件・巻き取りの保存 → 予定を直す（ProjectEventCalendar::register）
 *   ・Dのアサインの変化（正本 DirectorSync::queueRefresh）・カレンダーに登録／つないだとき → 確定のDを招待（DirectorCalendarInvite）
 *
 * 【決まり】
 *   ・押した人（保存した人）のGoogle名義。連携していない人の保存では何もしない＝「↻ カレンダーも直す」「この月のDをカレンダーに招待」が残る。
 *   ・カレンダーに登録していない案件を、勝手に登録しない。Google側で消された予定も、勝手に作り直さない。
 *   ・手で作った予定をはじめて上書きするときは確認が要るので、自動では直さない（「↻」が残る）。
 *   ・Dの招待は「確定」の人だけ足す。Dでなくなった人は、ECSが招待した分だけ外す。仮に戻しただけの人は外さない。通知メールは出さない。
 */
final class CalendarFollow
{
    /** 1回の保存で使う時間の上限（秒）。月まとめの確定など、たくさんのときに裏の処理が長くなりすぎないように。残りはボタンで。 */
    private const BUDGET = 90;

    private array $update = [];

    private array $invite = [];

    private ?Person $by = null;

    private bool $hooked = false;

    /** 案件が変わった＝予定を直す。 */
    public static function projectChanged(?string $projectId): void
    {
        app(self::class)->touch('update', (string) $projectId);
    }

    /** Dが変わった・予定ができた＝招待を合わせる。 */
    public static function directorChanged(?string $projectId): void
    {
        app(self::class)->touch('invite', (string) $projectId);
    }

    private function touch(string $what, string $projectId): void
    {
        $me = Auth::user();
        if ($projectId === '' || ! $me instanceof Person || ! GoogleCalendarSync::configured()) {
            return;
        }
        $this->{$what}[$projectId] = true;
        $this->by = $me;
        if (! $this->hooked) {
            $this->hooked = true;
            app()->terminating(fn () => $this->flush());
        }
    }

    /** 覚えた案件をまとめて送る。失敗しても例外は外へ出さない。 */
    public function flush(): void
    {
        [$update, $invite, $me] = [array_keys($this->update), array_keys($this->invite), $this->by];
        $this->update = $this->invite = [];
        $this->by = null;
        $this->hooked = false;
        try {
            // 予定のある案件だけ（ほとんどの保存はここで終わる＝Googleに聞かない）
            $known = ProjectCalendarEvent::whereIn('project_id', array_merge($update, $invite))->where('google_event_id', '!=', '')
                ->pluck('project_id')->map(fn ($v) => (string) $v)->unique()->all();
            // 連日のまとまりは同じ1本の予定を持つので、ほかの日もそろえる
            $days = Project::whereIn('id', $update)->get()->flatMap(fn (Project $p) => ProjectSeries::siblingIds($p))->map(fn ($v) => (string) $v)->all();
            $days = $days ? ProjectCalendarEvent::whereIn('project_id', $days)->where('google_event_id', '!=', '')->pluck('project_id')->map(fn ($v) => (string) $v)->all() : [];
            $update = array_values(array_unique(array_merge(array_intersect($update, $known), $days)));
            $invite = array_values(array_intersect($invite, $known));
            if (($update === [] && $invite === []) || ! $me || ! GoogleCalendarLink::whereKey($me->id)->exists()) {
                return;
            }
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        @set_time_limit(self::BUDGET + 60);
        $until = microtime(true) + self::BUDGET;
        foreach ([['update', $update], ['invite', $invite]] as [$what, $ids]) {
            foreach ($ids as $id) {
                if (microtime(true) > $until) {
                    return;
                }
                try {
                    $project = Project::find($id);
                    if ($project) {
                        $what === 'update' ? self::updateOne($me, $project) : DirectorCalendarInvite::follow($me, $project);
                    }
                } catch (\Throwable $e) {
                    // 連携切れなど。ボタンが残るので、エラーの知らせ（チャットワーク）は出さずログだけ。
                    \Illuminate\Support\Facades\Log::warning('カレンダーを自動で直せませんでした：'.$id.' '.$e->getMessage());
                }
            }
        }
    }

    private static function updateOne(Person $me, Project $project): void
    {
        if (ProjectEventCalendar::state($project)['state'] === 'stale') {
            // 確認が要るもの（手で作った予定・つなぐ候補がある）は、何も書かずに返ってくる
            ProjectEventCalendar::register($me, $project, false, [], false, false);
        }
    }
}
