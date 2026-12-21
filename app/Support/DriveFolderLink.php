<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * すでにドライブにある案件のフォルダを探して、ECSの案件につなぐ（2026-12-21 小沼さん「1月からの案件であるものはもうつないでほしい」）。
 * つなぐと、だれかが「📁 フォルダを作る」を押して同じ案件のフォルダが2つできるのを防げる。
 *
 * 探す場所：
 *  - ★大型・周年事業／★周遊謎各種（config services.drive_folder.search_parents）
 *  - 案件のコンテンツの「運営ドライブ」（コンテンツの表の行。前のGASが作ったフォルダがここにある）
 * 合わせ方：フォルダ名の頭の日付（270219・20270219・2702 など）＋企業名。最後は人がチェックして決める（自動ではつながない）。
 */
class DriveFolderLink
{
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    /**
     * フォルダ名の頭の日付。【受注】(中型) などの頭の札は外して読む。
     * 「270219」「20270219」「270321-22」→ その日（day=true）。「2702」「202702」→ その月（day=false）。読めなければ null。
     *
     * @return array{date:Carbon, day:bool}|null
     */
    public static function dateOf(string $name): ?array
    {
        $n = trim((string) preg_replace('/^(\s*(【[^】]*】|\([^)]*\)|（[^）]*）))+/u', '', $name));
        if (preg_match('/^(20)?(\d{2})(\d{2})(\d{2})(?!\d)/', $n, $m)) {
            $y = 2000 + (int) $m[2];
            $mo = (int) $m[3];
            $d = (int) $m[4];
            if ($mo >= 1 && $mo <= 12 && checkdate($mo, max(1, $d), $y)) {
                return $d === 0 ? ['date' => Carbon::create($y, $mo, 1), 'day' => false] : ['date' => Carbon::create($y, $mo, $d), 'day' => true];
            }
        }
        if (preg_match('/^(20)?(\d{2})(\d{2})(?!\d)/', $n, $m) && (int) $m[3] >= 1 && (int) $m[3] <= 12) {
            return ['date' => Carbon::create(2000 + (int) $m[2], (int) $m[3], 1), 'day' => false];
        }

        return null;
    }

    /** 企業名をくらべやすくする（株式会社・様・空白・カッコの中を外す）。 */
    public static function norm(string $s): string
    {
        $s = mb_convert_kana($s, 'asKV');
        $s = (string) preg_replace('/[（(][^）)]*[）)]/u', '', $s);
        $s = str_replace(['株式会社', '(株)', '有限会社', '合同会社', '一般社団法人', '一般財団法人', '公益財団法人', '社会福祉法人', '様', '御中', ' ', '　', '・', '-'], '', $s);

        return mb_strtolower($s);
    }

    /** フォルダ名に企業名が入っているか。 */
    public static function clientMatches(string $client, string $folderName): bool
    {
        $c = self::norm($client);
        if (mb_strlen($c) < 2) {
            return false;
        }
        $f = self::norm($folderName);
        if (str_contains($f, $c)) {
            return true;
        }
        // フォルダのほうが短く書かれている（「NTTデータ」と「NTTデータMSE」）ときは、区切りごとに見る
        foreach (preg_split('/[_＿]/u', $folderName) ?: [] as $seg) {
            $s = self::norm($seg);
            if (mb_strlen($s) >= 3 && ! preg_match('/^\d/', $s) && str_contains($c, $s)) {
                return true;
            }
        }

        return false;
    }

    /** 日付が合うか。日まで書いてあればその日（連日イベントは開催の期間に入っていればよい）、月だけならその月。 */
    public static function dateMatches(array $when, Carbon $from, Carbon $to): bool
    {
        if ($when['day']) {
            return $when['date']->betweenIncluded($from->copy()->startOfDay(), $to->copy()->startOfDay());
        }

        return $when['date']->format('Ym') === $from->format('Ym');
    }

    /**
     * 親フォルダの中のフォルダ（ごみ箱は除く）。読めなければ null。
     *
     * @return list<array{id:string, name:string}>|null
     */
    public static function children(string $token, string $parentId): ?array
    {
        $out = [];
        $page = null;
        do {
            $res = Http::withToken($token)->get(self::FILES_URL, array_filter([
                'q' => "'".$parentId."' in parents and mimeType='application/vnd.google-apps.folder' and trashed=false",
                'fields' => 'nextPageToken,files(id,name)', 'pageSize' => 1000,
                'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'pageToken' => $page,
            ]));
            if (! $res->successful()) {
                return $out === [] ? null : $out;
            }
            foreach ((array) $res->json('files', []) as $f) {
                $out[] = ['id' => (string) $f['id'], 'name' => (string) $f['name']];
            }
            $page = $res->json('nextPageToken');
        } while ($page);

        return $out;
    }

    /**
     * その月から先の、まだフォルダがつながっていない案件と、合いそうなフォルダ。
     *
     * @return array{items:list<array>, unread:list<string>}
     */
    public static function candidates(Person $me, Carbon $fromMonth): array
    {
        $token = GoogleCalendarSync::tokenFor($me);
        $rows = ProjectDriveFolder::table($token) ?? [];

        // 連日イベントは根っこの案件にだけフォルダを覚える。開催の期間＝まとまりの最初〜最後の日。
        $projects = Project::notCancelled()->whereNotNull('start_date')
            ->where('start_date', '>=', $fromMonth->copy()->startOfMonth()->toDateString())
            ->orderBy('start_date')->get();
        $groups = [];
        foreach ($projects as $p) {
            $h = ProjectDriveFolder::holder($p);
            $key = (string) $h->id;
            if (! isset($groups[$key])) {
                $groups[$key] = ['holder' => $h, 'from' => Carbon::parse($h->start_date ?? $p->start_date), 'to' => Carbon::parse($h->start_date ?? $p->start_date)];
            }
            $d = Carbon::parse($p->start_date);
            $groups[$key]['from'] = $d->lt($groups[$key]['from']) ? $d : $groups[$key]['from'];
            $groups[$key]['to'] = $d->gt($groups[$key]['to']) ? $d : $groups[$key]['to'];
        }

        $parents = [];   // id => 表示名
        foreach ((array) config('services.drive_folder.search_parents', []) as $label => $id) {
            $parents[(string) $id] = (string) $label;
        }
        $perProject = [];
        foreach ($groups as $key => $g) {
            if ($g['holder']->drive_folder_id || trim((string) $g['holder']->client) === '') {
                continue;
            }
            $row = $rows ? ProjectDriveFolder::match($g['holder'], $rows) : null;
            $pid = $row ? ProjectDriveFolder::folderId((string) ($row[ProjectDriveFolder::COL_PARENT] ?? '')) : null;
            if ($pid && ! isset($parents[$pid])) {
                $parents[$pid] = (string) $row[ProjectDriveFolder::COL_SERVICE];
            }
            $perProject[$key] = $pid;
        }

        $folders = [];   // 親id => list
        $unread = [];
        foreach ($parents as $pid => $label) {
            $list = self::children($token, $pid);
            if ($list === null) {
                $unread[] = $label;
                $list = [];
            }
            $folders[$pid] = $list;
        }

        $items = [];
        foreach ($perProject as $key => $ownParent) {
            $g = $groups[$key];
            $h = $g['holder'];
            $hits = [];
            foreach ($folders as $pid => $list) {
                foreach ($list as $f) {
                    $when = self::dateOf($f['name']);
                    if ($when && self::dateMatches($when, $g['from'], $g['to']) && self::clientMatches((string) $h->client, $f['name'])) {
                        $hits[$f['id']] = ['id' => $f['id'], 'name' => $f['name'], 'where' => $parents[$pid], 'day' => $when['day']];
                    }
                }
            }
            if ($hits) {
                $items[] = ['project' => $h, 'from' => $g['from'], 'to' => $g['to'], 'hits' => array_values($hits)];
            }
        }

        return ['items' => $items, 'unread' => $unread];
    }

    /** つなぐ。すでにつながっていたら何もしない（false）。 */
    public static function link(Person $me, Project $project, string $folderId): bool
    {
        $h = ProjectDriveFolder::holder($project);
        if ($h->drive_folder_id || ! preg_match('/^[A-Za-z0-9_-]{10,}$/', $folderId)) {
            return false;
        }
        $h->update(['drive_folder_id' => $folderId, 'drive_folder_url' => 'https://drive.google.com/drive/folders/'.$folderId,
            'drive_folder_by' => (string) $me->id, 'drive_folder_at' => Carbon::now()]);

        return true;
    }
}
