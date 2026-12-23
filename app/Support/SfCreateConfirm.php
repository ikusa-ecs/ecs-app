<?php

namespace App\Support;

use App\Http\Controllers\ProjectDriveFolderController;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;

/**
 * SFの商談を「案件として登録」したあとの「カレンダーとフォルダの確認の一覧」（2026-12-21 小沼さん
 * 「チェックが入ってるカレンダーとフォルダが一覧に並んであってるかを確認して、間違ってたらそこで編集できて、OKで作成にしたい」
 * 「案件の中身を直せるようにして」）。画面＝SfCreateConfirmController／sf_create_confirm.blade.php。
 *
 *  ・登録のときに「📅 カレンダーにも入れる」「📁 ドライブのフォルダも作る」にチェックがあれば、その場では作らずにこの一覧へ来る。
 *  ・一覧には案件ごとに、作る予定（どのカレンダー・予定名・日）と、作るフォルダ（場所・名前）を並べる。
 *  ・違っていたら「✏ 直す」＝案件の編集画面（?return_to= でこの一覧に戻る）。予定名・フォルダ名は案件の中身から決まるので、元を直す。
 *  ・「OK・作成」で、チェックが残っている分だけ作る（押した人のGoogle名義）。
 * ⚠ 作る中身の正本は ProjectEventCalendar（カレンダー）・ProjectDriveFolder（フォルダ）。ここでは並べて呼ぶだけ。
 */
final class SfCreateConfirm
{
    public const PATH = '/sf-create-confirm';

    /** 一度に並べる上限（フォルダの下見はGoogleに聞くので、多すぎると開くのが遅くなる）。 */
    public const MAX = 50;

    /** 一覧のURL。 */
    public static function url(array $projectIds, bool $cal, bool $folder, string $from): string
    {
        return self::PATH.'?'.http_build_query([
            'p' => implode(',', array_values(array_unique(array_map('strval', $projectIds)))),
            'cal' => $cal ? 1 : 0,
            'folder' => $folder ? 1 : 0,
            'from' => $from === 'inbox' ? 'inbox' : 'mypage',
        ]);
    }

    /** 編集画面から戻ってよい先か（この一覧だけ。ほかのサイトや別の画面へは戻さない）。 */
    public static function safeReturn($to): ?string
    {
        $to = is_string($to) ? trim($to) : '';
        if ($to === self::PATH || str_starts_with($to, self::PATH.'?')) {
            return $to;
        }

        return null;
    }

    /** ?p= の並び（案件ID）。 */
    public static function ids(?string $p): array
    {
        $ids = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $p)), fn ($s) => $s !== '')));

        return array_slice($ids, 0, self::MAX);
    }

    /** カレンダーと連携しているか。 */
    public static function hasCalendar(Person $me): bool
    {
        return GoogleCalendarSync::configured() && GoogleCalendarLink::whereKey($me->id)->exists();
    }

    /**
     * 一覧の1行ずつ。
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(Person $me, array $ids, bool $cal, bool $folder): array
    {
        $hasCal = $cal && self::hasCalendar($me);
        $hasDrive = $folder && GoogleCalendarSync::hasDrive($me);
        $rows = [];
        foreach ($ids as $id) {
            $p = Project::find($id);
            if (! $p) {
                $rows[] = ['id' => $id, 'missing' => true];

                continue;
            }
            $row = ['id' => (string) $p->id, 'missing' => false, 'allowed' => ProjectDriveFolderController::allowed($p, $me),
                'info' => self::info($p), 'cal' => null, 'folder' => null];
            if ($row['allowed'] && $cal) {
                $row['cal'] = $hasCal ? self::calendarRow($p)
                    : ['state' => 'blocked', 'reason' => 'Googleカレンダーと連携していません（マイページで連携できます）'];
            }
            if ($row['allowed'] && $folder) {
                $row['folder'] = $hasDrive ? self::folderRow($me, $p)
                    : ['state' => 'blocked', 'reason' => 'Googleドライブの許可がありません（マイページでGoogleと連携し直してください）'];
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** 案件の中身（一覧で確かめる欄）。 */
    private static function info(Project $p): array
    {
        $time = trim(trim((string) $p->event_start_time).'〜'.trim((string) $p->event_end_time), '〜');

        return [
            'date' => $p->start_date ? $p->start_date->format('Y/m/d') : '未定',
            'name' => (string) $p->project_name,
            'client' => ClientName::withSama((string) $p->client),
            'content' => ProjectContentName::of($p, [], ''),
            'office' => (string) $p->office,
            'location' => trim((string) $p->location),
            'time' => $p->event_time_tbd ? '未定' : $time,
            'sales' => implode('、', array_filter(array_map('trim', (array) ($p->sales_owners ?? [])))),
        ];
    }

    /** カレンダーの行：作る予定の一覧／もう入っている／作れない理由。 */
    private static function calendarRow(Project $p): array
    {
        $state = ProjectEventCalendar::state($p);
        // 手でつないだ予定は、ここでは直さない（はじめの1回は確認が要るため📅から直す・2026-12-23）
        if ($state['state'] === 'done' || ! empty($state['handLinked'])) {
            return ['state' => 'done', 'reason' => ''];
        }
        if ($state['state'] === 'blocked') {
            return ['state' => 'blocked', 'reason' => (string) $state['reason']];
        }
        $plan = ProjectEventCalendar::plan($p);
        if (! $plan['ok']) {
            return ['state' => 'blocked', 'reason' => (string) $plan['reason']];
        }
        $items = [];
        foreach ($plan['items'] as $kind => $it) {
            $items[] = [
                'label' => ProjectEventCalendar::KIND_LABELS[ProjectEventCalendar::baseKind((string) $kind)] ?? (string) $kind,
                'summary' => (string) ($it['body']['summary'] ?? ''),
                'when' => self::when($it['body']),
            ];
        }

        // stale＝前に入れた予定と中身が変わっている（作成で上書きして直す）
        return ['state' => $state['state'] === 'stale' ? 'stale' : 'new', 'office' => (string) $plan['office'], 'items' => $items];
    }

    /** 予定の日時を読める形に（終日は終わりの日が1日先で入っているので戻す）。 */
    public static function when(array $body): string
    {
        if (isset($body['start']['date'])) {
            $s = Carbon::parse($body['start']['date']);
            $e = Carbon::parse($body['end']['date'] ?? $body['start']['date'])->subDay();

            return $s->format('n/j').($e->gt($s) ? '〜'.$e->format('n/j') : '').'（終日）';
        }
        if (isset($body['start']['dateTime'])) {
            $s = Carbon::parse($body['start']['dateTime']);
            $e = Carbon::parse($body['end']['dateTime'] ?? $body['start']['dateTime']);

            return $s->format('n/j H:i').'〜'.$e->format('H:i');
        }

        return '';
    }

    /** フォルダの行：作る場所と名前／もうある／作れない理由。 */
    private static function folderRow(Person $me, Project $p): array
    {
        try {
            $res = ProjectDriveFolder::preview($me, $p);
        } catch (\Throwable $e) {
            report($e);

            return ['state' => 'blocked', 'reason' => '調べられませんでした：'.$e->getMessage()];
        }
        if (! empty($res['already'])) {
            return ['state' => 'done', 'url' => (string) ($res['url'] ?? '')];
        }
        if (empty($res['ok'])) {
            ProjectDriveFolderController::noteFailure($p, $res);

            return ['state' => 'blocked', 'reason' => (string) ($res['message'] ?? '')];
        }

        return ['state' => 'new', 'parent_name' => (string) $res['parent_name'], 'parent_url' => (string) $res['parent_url'],
            'name' => (string) $res['name']];
    }

    /**
     * 「OK・作成」。チェックが残っている案件だけ、カレンダー・フォルダを作る（押した人の名義）。
     * ⚠ 1件うまくいかなくても残りは続ける。案件そのものは変えない。
     *
     * @return list<string> 1件ずつの結果の文
     */
    public static function run(Person $me, array $calIds, array $folderIds): array
    {
        $lines = [];
        $ids = array_values(array_unique(array_merge($calIds, $folderIds)));
        foreach ($ids as $id) {
            $p = Project::find($id);
            if (! $p) {
                continue;
            }
            $label = trim(($p->start_date ? $p->start_date->format('n/j').' ' : '').($p->project_name ?: $p->id));
            if (! ProjectDriveFolderController::allowed($p, $me)) {
                $lines[] = $label.'：この案件は作れません（ほかの拠点の案件です）';

                continue;
            }
            $parts = [];
            if (in_array($id, $calIds, true)) {
                $parts[] = self::calendar($me, $p);
            }
            if (in_array($id, $folderIds, true)) {
                $parts[] = self::folder($me, $p);
            }
            $lines[] = $label.'：'.implode(' ', $parts);
        }

        return $lines;
    }

    /** カレンダーに入れる（中身は前の calendarAfterRegister と同じ）。 */
    private static function calendar(Person $me, Project $p): string
    {
        $later = '（マイページの「営業担当の案件」の📅から入れ直せます）';
        if (! self::hasCalendar($me)) {
            return '📅 カレンダーには入れていません：Googleカレンダーと連携していません'.$later;
        }
        try {
            $res = ProjectEventCalendar::register($me, $p);
        } catch (\Throwable $e) {
            report($e);

            return '📅 カレンダーには入れられませんでした：'.$e->getMessage().$later;
        }
        if (! empty($res['ask'])) {
            return '📅 同じ日・同じ企業名の予定がもうあったので、新しくは作っていません。つなぐか新しく作るかを📅から選んでください'.$later;
        }
        if (! empty($res['confirm'])) {
            return '📅 手で作った予定につながっているので、まだ書き換えていません。📅の「↻ カレンダーも直す」で確かめてから直してください'.$later;
        }
        if (($res['failed'] ?? 0) > 0) {
            return '📅 カレンダーに入れきれなかった分があります：'.implode('／', $res['errors'] ?? []).$later;
        }

        return '📅 カレンダーに入れました。';
    }

    /** フォルダを作る（中身の正本＝ProjectDriveFolder::create）。 */
    private static function folder(Person $me, Project $p): string
    {
        try {
            $res = ProjectDriveFolder::create($me, $p);
        } catch (\Throwable $e) {
            report($e);

            return '📁 フォルダは作れませんでした：'.$e->getMessage();
        }
        ProjectDriveFolderController::noteFailure($p, $res);

        return ($res['ok'] ? '📁 ' : '📁 フォルダは作れませんでした：').(string) ($res['message'] ?? '');
    }
}
