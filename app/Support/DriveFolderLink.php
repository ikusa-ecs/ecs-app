<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * すでにドライブにある案件のフォルダを探して、ECSの案件につなぐ（2026-12-21 小沼さん「1月からの案件であるものはもうつないでほしい」）。
 * つなぐと、だれかが「📁 フォルダを作る」を押して同じ案件のフォルダが2つできるのを防げる。
 *
 * 探す場所：◯イベント運営フォルダ（config services.drive_folder.search_root）の下ぜんぶ。★大型・★周遊・コンテンツごとのフォルダも入っている。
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
     * 名前が「yymm…」「20yymm…」で始まるフォルダを、ドライブ全体の検索で探す（その月の分だけ）。読めなければ null。
     * ⚠ フォルダを1つずつたどると、◯イベント運営フォルダは3,000以上あって何分もかかる（2026-12-21 調べ）。検索なら月に2回で済む。
     *
     * @return list<array{id:string, name:string, parents:list<string>}>|null
     */
    public static function search(string $token, Carbon $month): ?array
    {
        $out = [];
        foreach ([$month->format('ym'), $month->format('Ym')] as $prefix) {
            $page = null;
            do {
                $res = Http::withToken($token)->get(self::FILES_URL, array_filter([
                    'q' => "mimeType='application/vnd.google-apps.folder' and trashed=false and name contains '".$prefix."'",
                    'fields' => 'nextPageToken,files(id,name,parents)', 'pageSize' => 1000, 'corpora' => 'allDrives',
                    'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'pageToken' => $page,
                ]));
                if (! $res->successful()) {
                    return null;
                }
                foreach ((array) $res->json('files', []) as $f) {
                    $when = self::dateOf((string) $f['name']);
                    if ($when && $when['date']->format('Ym') === $month->format('Ym')) {
                        $out[(string) $f['id']] = ['id' => (string) $f['id'], 'name' => (string) $f['name'], 'parents' => array_values((array) ($f['parents'] ?? []))];
                    }
                }
                $page = $res->json('nextPageToken');
            } while ($page);
        }

        return array_values($out);
    }

    /**
     * 親をたどって、◯イベント運営フォルダ（config services.drive_folder.search_root）の下にあるものだけ残す。
     * 案件フォルダの中のフォルダ（親の名前が日付で始まる＝「…_運営マニュアル」など）は外す。
     *
     * @param  array<string, array{name:string, parents:list<string>}>  $known  id => 名前と親（分かっている分。ここで足していく）
     * @param  list<string>  $ids
     * @return array<string, string>  残ったid => 親フォルダの名前
     */
    public static function underRoot(string $token, array &$known, array $ids): array
    {
        $root = (string) config('services.drive_folder.search_root');
        $walk = function (string $id) use (&$known, $root) {   // 戻り値：true＝下にある／false＝無い／string＝まだ分からない親
            for ($i = 0, $cur = $id; $i < 12; $i++) {
                if ($cur === $root) {
                    return true;
                }
                if (! isset($known[$cur])) {
                    return $cur;
                }
                $cur = (string) ($known[$cur]['parents'][0] ?? '');
                if ($cur === '') {
                    return false;
                }
            }

            return false;
        };
        for ($round = 0; $round < 12; $round++) {
            $need = [];
            foreach ($ids as $id) {
                $r = $walk($id);
                if (is_string($r)) {
                    $need[$r] = true;
                }
            }
            if (! $need) {
                break;
            }
            foreach (array_chunk(array_keys($need), 20) as $chunk) {
                $res = Http::pool(fn (Pool $pool) => array_map(fn ($pid) => $pool->as($pid)->withToken($token)
                    ->get(self::FILES_URL.'/'.rawurlencode($pid), ['fields' => 'id,name,parents', 'supportsAllDrives' => 'true']), $chunk));
                foreach ($chunk as $pid) {
                    $r = $res[$pid] ?? null;
                    $ok = $r instanceof \Illuminate\Http\Client\Response && $r->successful();
                    $known[$pid] = ['name' => $ok ? (string) $r->json('name') : '', 'parents' => $ok ? array_values((array) $r->json('parents', [])) : []];
                }
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $parent = (string) ($known[$id]['parents'][0] ?? '');
            $pname = (string) ($known[$parent]['name'] ?? '');
            if ($walk($id) === true && ! self::dateOf($pname)) {
                $out[$id] = $pname;
            }
        }

        return $out;
    }

    /**
     * その月から先の、まだフォルダがつながっていない案件と、合いそうなフォルダ（◯イベント運営フォルダの下だけ）。
     *
     * @return array{items:list<array>, unread:list<string>}
     */
    public static function candidates(Person $me, Carbon $fromMonth): array
    {
        $token = GoogleCalendarSync::tokenFor($me);

        // 連日イベントは根っこの案件にだけフォルダを覚える。開催の期間＝まとまりの最初〜最後の日。
        $projects = Project::notCancelled()->whereNotNull('start_date')
            ->where('start_date', '>=', $fromMonth->copy()->startOfMonth()->toDateString())
            ->orderBy('start_date')->get();
        $groups = [];
        foreach ($projects as $p) {
            $h = ProjectDriveFolder::holder($p);
            if ($h->drive_folder_id || trim((string) $h->client) === '') {
                continue;
            }
            $key = (string) $h->id;
            $d = Carbon::parse($p->start_date);
            if (! isset($groups[$key])) {
                $groups[$key] = ['holder' => $h, 'from' => $d, 'to' => $d];
            }
            $groups[$key]['from'] = $d->lt($groups[$key]['from']) ? $d : $groups[$key]['from'];
            $groups[$key]['to'] = $d->gt($groups[$key]['to']) ? $d : $groups[$key]['to'];
        }

        // 案件のある月だけ探す（連日イベントは最後の日の月まで）
        $months = [];
        foreach ($groups as $g) {
            for ($m = $g['from']->copy()->startOfMonth(); $m->lte($g['to']); $m->addMonth()) {
                $months[$m->format('Y-m')] = $m->copy();
            }
        }
        ksort($months);
        $folders = [];
        $unread = [];
        $known = [];
        foreach ($months as $ym => $m) {
            $list = self::search($token, $m);
            if ($list === null) {
                $unread[] = $m->format('Y年n月');

                continue;
            }
            foreach ($list as $f) {
                $folders[$f['id']] = $f;
                $known[$f['id']] = ['name' => $f['name'], 'parents' => $f['parents']];
            }
        }

        $matched = [];   // 案件key => [フォルダid => 日まで合うか]
        foreach ($groups as $key => $g) {
            foreach ($folders as $f) {
                $when = self::dateOf($f['name']);
                if ($when && self::dateMatches($when, $g['from'], $g['to']) && self::clientMatches((string) $g['holder']->client, $f['name'])) {
                    $matched[$key][$f['id']] = $when['day'];
                }
            }
        }
        $all = [];
        foreach ($matched as $hits) {
            $all += array_fill_keys(array_keys($hits), true);
        }
        $ok = $all ? self::underRoot($token, $known, array_keys($all)) : [];

        $items = [];
        foreach ($matched as $key => $hits) {
            $list = [];
            foreach ($hits as $id => $day) {
                if (isset($ok[$id])) {
                    $list[] = ['id' => $id, 'name' => $folders[$id]['name'], 'where' => $ok[$id], 'day' => $day];
                }
            }
            if ($list) {
                $g = $groups[$key];
                $items[] = ['project' => $g['holder'], 'from' => $g['from'], 'to' => $g['to'], 'hits' => $list];
            }
        }
        usort($items, fn ($a, $b) => $a['from'] <=> $b['from']);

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
