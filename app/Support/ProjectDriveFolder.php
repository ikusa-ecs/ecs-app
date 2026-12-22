<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 案件のドライブのフォルダを作る（正本・2026-12-04 小沼さん）。
 * もとはGAS（createFolderAndCopyTemplateFiles）でやっていたことを、ECSの案件から押せるようにしたもの。
 *
 * 流れ：①コンテンツの表（スプレッドシートの「データベース」タブ）をその場で読む（ECSには写さない＝表を直せばすぐ効く）
 *       ②案件のコンテンツに合う行を探す（コンテンツ名＝「サービス」列、または略称＝「略称」列。最初に合ったコンテンツを使う）
 *       ③その行の「運営ドライブ」（親フォルダ）の中に「{開催日yymmdd}_{サービス}_{企業名}様_{営業担当}」のフォルダを作る
 *       ④運営シート・台本などのひな形を、そのフォルダにコピーする（空の列は飛ばす）
 *       ⑤コピーした運営シートのURLを、案件の「運営シートURL」が空なら入れる（貼ってあるURLは変えない・fillOpsSheet）
 *       ⑥コピーした運営シートの空のセルに、会社名・日程などECSで分かることを書く（上書きしない・OpsSheetPrefill）
 * 決まり：・押した人のGoogle名義で作る（鍵は GoogleCalendarSync と同じ。ドライブを許可した連携だけ＝hasDrive）。
 *         ・1つの案件（連日イベントは1つのイベント）にフォルダは1つ。もうあれば作らない＝何回押しても増えない。
 *           連日イベントは根っこ（ProjectSeries::rootId）の案件にだけ覚える。2日目以降は根っこのフォルダを見る。
 *         ・ひな形がフォルダのURLのときはコピーできない（GASと同じく飛ばして、知らせに書く）。
 * ⚠ 表の場所（スプレッドシートID・タブ名）は config/services.php の drive_folder にだけ書く。
 */
final class ProjectDriveFolder
{
    private const SHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /** 表の見出し（GASと同じ）。親フォルダの列と、コピーするひな形の列（この順にコピーする）。 */
    public const COL_SERVICE = 'サービス';

    public const COL_SHORT = '略称';

    public const COL_PARENT = '運営ドライブ';

    /** 案件のフォルダの中に作るフォルダ（2026-12-15 小沼さん）。 */
    public const PHOTO_FOLDER = '写真';

    public const TEMPLATE_COLS = ['運営シート', '台本', '準備マニュアル', '運営マニュアル', 'ヒント集', '入力シート', '閲覧シート', 'その他'];

    /** フォルダを覚えておく案件（連日イベントは根っこの案件。見つからなければその案件）。 */
    public static function holder(Project $project): Project
    {
        $rootId = ProjectSeries::rootId($project);
        if ((string) $rootId === (string) $project->id) {
            return $project;
        }

        return Project::find($rootId) ?? $project;
    }

    /** もう作ってあるフォルダのURL（無ければ null）。連日イベントは根っこのフォルダ。 */
    public static function url(Project $project): ?string
    {
        $h = self::holder($project);

        return $h->drive_folder_id ? ((string) $h->drive_folder_url ?: self::folderUrl((string) $h->drive_folder_id)) : null;
    }

    /**
     * フォルダを作って、ひな形をコピーする。
     *
     * @return array{ok:bool, message:string, url:?string, copied:int, skipped:list<string>, failed:list<string>, already?:bool}
     */
    public static function create(Person $me, Project $project): array
    {
        $out = ['ok' => false, 'message' => '', 'url' => null, 'copied' => 0, 'skipped' => [], 'failed' => []];
        $holder = self::holder($project);

        if ($holder->drive_folder_id) {
            return ['ok' => true, 'already' => true, 'url' => self::url($holder),
                'message' => 'この案件のドライブのフォルダはもうあります（新しくは作っていません）。'] + $out;
        }
        $err = self::precheck($me, $holder);
        if ($err !== null) {
            return ['message' => $err] + $out;
        }
        $client = trim((string) $holder->client);

        // 2人がほぼ同時に押しても2つできないように、作っているあいだは同じ案件を止める。
        $lock = Cache::lock('drive-folder:'.$holder->id, 120);
        if (! $lock->get()) {
            return ['message' => 'いま、ほかの人がこの案件のフォルダを作っています。少し待ってから開き直してください。'] + $out;
        }
        try {
            $holder->refresh();
            if ($holder->drive_folder_id) {
                return ['ok' => true, 'already' => true, 'url' => self::url($holder),
                    'message' => 'この案件のドライブのフォルダはもうあります（新しくは作っていません）。'] + $out;
            }

            return self::build($me, $holder, $client, $out);
        } finally {
            $lock->release();
        }
    }

    /**
     * 覚えているフォルダが、今もドライブにあるか（2026-12-21 小沼さん「ゴミ箱に入れたらどうなる」）。読むだけ。
     *  ・none＝まだ作っていない／ok＝ある／trashed＝ゴミ箱の中／gone＝見つからない（完全に消えた か、この人に見る権限が無い）
     *  ・unknown＝調べられなかった（Google連携なし・一時的なエラー）＝画面には何も出さない
     * ⚠ ドライブは「見る権限が無い」ときも 404 を返すので、gone は「消えた」と決めつけない（画面の文で両方を伝える）。
     *
     * @return array{state:string, url:?string}
     */
    public static function check(Person $me, Project $project): array
    {
        $holder = self::holder($project);
        $url = self::url($holder);
        if (! $holder->drive_folder_id) {
            return ['state' => 'none', 'url' => null];
        }
        try {
            $token = GoogleCalendarSync::tokenFor($me);
            $r = Http::withToken($token)->get(self::FILES_URL.'/'.rawurlencode((string) $holder->drive_folder_id),
                ['supportsAllDrives' => 'true', 'fields' => 'id,trashed']);
        } catch (\Throwable $e) {
            return ['state' => 'unknown', 'url' => $url];
        }
        if ($r->status() === 404) {
            return ['state' => 'gone', 'url' => $url];
        }
        if (! $r->successful()) {
            return ['state' => 'unknown', 'url' => $url];
        }

        return ['state' => $r->json('trashed') ? 'trashed' : 'ok', 'url' => $url];
    }

    /**
     * コンテンツが変わったら、フォルダを今のコンテンツの場所へ移し、名前のコンテンツ部分も変える（2026-12-22 小沼さん
     * 「コンセンサスで登録して、あとでコンテンツが決まったら、フォルダの名前が変わってそのコンテンツのフォルダに入ってほしい」）。
     *  ・押した人（保存した人）のGoogle名義。ドライブ連携が無ければ何もしない（画面に「📁 移す」ボタンが残る）。
     *  ・名前は頭の「{yymmdd}_{前のサービス}_」だけを「{yymmdd}_{今のサービス}_」に変える。形がちがう名前は変えずに移すだけ。
     *  ・中のひな形（運営シートなど）は入れかえない。リンクは変わらない。
     *
     * @return array{ok:bool, moved:bool, message:string}
     */
    public static function relocate(Person $me, Project $project): array
    {
        $holder = self::holder($project);
        $none = ['ok' => true, 'moved' => false, 'message' => ''];
        if (! $holder->drive_folder_id || ! GoogleCalendarSync::hasDrive($me)) {
            return $none;
        }
        $token = GoogleCalendarSync::tokenFor($me);
        $rows = self::table($token);
        $row = $rows === null ? null : self::match($holder, $rows);
        $parentId = $row ? self::folderId((string) ($row[self::COL_PARENT] ?? '')) : null;
        if (! $row || $parentId === null) {
            return $none;   // 今のコンテンツに作る場所が無い＝そのまま
        }
        $service = (string) $row[self::COL_SERVICE];
        if ($service === (string) $holder->drive_folder_service) {
            return $none;
        }
        $id = rawurlencode((string) $holder->drive_folder_id);
        $cur = Http::withToken($token)->get(self::FILES_URL.'/'.$id, ['supportsAllDrives' => 'true', 'fields' => 'name,parents,trashed']);
        if (! $cur->successful() || $cur->json('trashed')) {
            return ['ok' => false, 'moved' => false, 'message' => 'ドライブのフォルダを新しいコンテンツの場所へ移せませんでした（フォルダを開けません）。'];
        }
        $name = (string) $cur->json('name', '');
        $newName = self::renamed($name, (string) $holder->drive_folder_service, $service);
        $parents = (array) $cur->json('parents', []);
        $query = ['supportsAllDrives' => 'true', 'fields' => 'id'];
        if (! in_array($parentId, $parents, true)) {
            $query['addParents'] = $parentId;
            $query['removeParents'] = implode(',', $parents);
        }
        $r = Http::withToken($token)->patch(self::FILES_URL.'/'.$id.'?'.http_build_query($query), $newName !== $name ? ['name' => $newName] : (object) []);
        if (! $r->successful()) {
            return ['ok' => false, 'moved' => false, 'message' => 'ドライブのフォルダを新しいコンテンツの場所へ移せませんでした（'.self::errorText($r->status()).'）。'
                .'移す先（データベースタブ「'.$service.'」の運営ドライブ）を、あなたのGoogleで編集できるか確かめてください。'];
        }
        $holder->update(['drive_folder_service' => $service]);

        return ['ok' => true, 'moved' => true, 'message' => 'ドライブのフォルダを「'.$service.'」の場所へ移しました'.($newName !== $name ? '（名前：'.$newName.'）' : '').'。'];
    }

    /** 今のコンテンツの行と、フォルダを作った（移した）行がちがうか。作った行を覚えていない古いフォルダは false。 */
    public static function needsMove(Person $me, Project $project): bool
    {
        $holder = self::holder($project);
        if (! $holder->drive_folder_id || trim((string) $holder->drive_folder_service) === '' || ! GoogleCalendarSync::hasDrive($me)) {
            return false;
        }
        $rows = self::table(GoogleCalendarSync::tokenFor($me));
        $row = $rows === null ? null : self::match($holder, $rows);

        return $row && self::folderId((string) ($row[self::COL_PARENT] ?? '')) !== null
            && (string) $row[self::COL_SERVICE] !== (string) $holder->drive_folder_service;
    }

    /** 「{yymmdd}_{前}_…」の前の部分だけを今のサービスに。前が分からないときは2つ目の区切りを見る。形がちがえばそのまま。 */
    public static function renamed(string $name, string $old, string $new): string
    {
        if ($old !== '' && preg_match('/^(\d{6}_)'.preg_quote($old, '/').'(_.*)$/u', $name, $m)) {
            return $m[1].$new.$m[2];
        }
        if ($old === '' && preg_match('/^(\d{6}_)[^_]+(_.*)$/u', $name, $m)) {
            return $m[1].$new.$m[2];
        }

        return $name;
    }

    /**
     * ゴミ箱に入った・消えたフォルダを忘れる（そのあと、ふつうの「作る」で新しく作れる）。2026-12-21 小沼さん。
     * ⚠ 調べ直して trashed / gone のときだけ忘れる（あるフォルダを忘れて2つ目を作らないため）。運営シートURLは触らない。
     *
     * @return array{ok:bool, message:string}
     */
    public static function forgetIfMissing(Person $me, Project $project): array
    {
        $holder = self::holder($project);
        $st = self::check($me, $project);
        if (! in_array($st['state'], ['trashed', 'gone'], true)) {
            return ['ok' => false, 'message' => $st['state'] === 'ok'
                ? 'フォルダはドライブにあります（ゴミ箱の中ではありません）。作り直しはしません。'
                : 'フォルダの状態を調べられませんでした。少し待ってからもう一度押してください。'];
        }
        $holder->update(['drive_folder_id' => null, 'drive_folder_url' => null, 'drive_folder_by' => null, 'drive_folder_at' => null]);

        return ['ok' => true, 'message' => ''];
    }

    /**
     * 作る前に「どこに・どんな名前で作るか」だけを調べる（作らない・2026-12-15 小沼さん「OKを押してから作る」）。
     *
     * @return array{ok:bool, message:string, already?:bool, url?:?string, parent_name?:string, parent_url?:string, name?:string, photo?:string}
     */
    public static function preview(Person $me, Project $project): array
    {
        $holder = self::holder($project);
        if ($holder->drive_folder_id) {
            return ['ok' => true, 'already' => true, 'url' => self::url($holder),
                'message' => 'この案件のドライブのフォルダはもうあります（新しくは作りません）。'];
        }
        $err = self::precheck($me, $holder);
        if ($err !== null) {
            return ['ok' => false, 'message' => $err];
        }
        $token = GoogleCalendarSync::tokenFor($me);
        $plan = self::plan($me, $holder, trim((string) $holder->client), $token);
        if (isset($plan['error'])) {
            return ['ok' => false, 'message' => $plan['error']];
        }
        // 親フォルダの名前（読めなければ「（名前を読めませんでした）」＝URLは出す）
        $r = Http::withToken($token)->get(self::FILES_URL.'/'.rawurlencode($plan['parentId']), ['supportsAllDrives' => 'true', 'fields' => 'name']);
        $parentName = $r->successful() ? (string) $r->json('name', '') : '';

        return ['ok' => true, 'message' => '',
            'parent_name' => $parentName !== '' ? $parentName : '（名前を読めませんでした）',
            'parent_url' => self::folderUrl($plan['parentId']),
            'name' => $plan['base'].'_'.$plan['sales'],
            'photo' => self::PHOTO_FOLDER, 'days' => self::photoDays($holder)];
    }

    /**
     * 写真フォルダの中に作る日のフォルダの名前（「12/14」の形・開催日順）。連日イベント（本番が2日以上）のときだけ。1日なら空。
     * 日は ProjectSeries::daysFor（キャンセルの日は入らない）の本番の日。⚠ フォルダを作ったあとに足した日は入らない（手で作る）。
     *
     * @return list<string>
     */
    public static function photoDays(Project $holder): array
    {
        $days = [];
        foreach (ProjectSeries::daysFor([$holder])[ProjectSeries::rootId($holder)] ?? [] as $d) {
            if ($d['type'] === '本番') {
                $days[$d['md']] = true;
            }
        }

        return count($days) >= 2 ? array_keys($days) : [];
    }

    /** 作れない理由（作れるなら null）。create と preview で同じ。 */
    private static function precheck(Person $me, Project $holder): ?string
    {
        if (! GoogleCalendarSync::hasDrive($me)) {
            return 'ドライブのフォルダを作るには、マイページでGoogleと連携し直してください。';
        }
        if (! $holder->start_date) {
            return '開催日が決まっていないので、フォルダは作れません（フォルダ名の頭に開催日を付けるため）。';
        }
        if (trim((string) $holder->client) === '') {
            return 'クライアント（企業名）が空なので、フォルダは作れません。';
        }

        return null;
    }

    /**
     * 表を読んで、親フォルダ・名前を決める。create と preview で同じ。
     *
     * @return array{error?:string, row?:array, parentId?:string, base?:string, sales?:string}
     */
    private static function plan(Person $me, Project $holder, string $client, string $token): array
    {
        $rows = self::table($token);
        if ($rows === null) {
            return ['error' => 'コンテンツの表（データベースタブ）を読めませんでした。表を見る権限があるか確かめてください。'];
        }
        $row = self::match($holder, $rows);
        if (! $row) {
            return ['error' => 'データベースタブにこのコンテンツが無いので、フォルダは作れません。'];
        }
        $parentId = self::folderId((string) ($row[self::COL_PARENT] ?? ''));
        if ($parentId === null) {
            return ['error' => 'データベースタブの「'.$row[self::COL_SERVICE].'」の行に、運営ドライブ（親フォルダ）のURLが無いので、フォルダは作れません。'];
        }
        $sales = trim((string) (((array) ($holder->sales_owners ?? []))[0] ?? '')) ?: trim((string) $me->name);
        // お客様名には必ず「様」を1つだけ付ける（もとから「様」「御中」が付いていたら外してから付け直す＝「様様」にしない）
        $customer = preg_replace('/[\s　]*(様|御中)$/u', '', $client) ?: $client;
        $base = Carbon::parse($holder->start_date)->format('ymd').'_'.$row[self::COL_SERVICE].'_'.$customer.'様';

        return ['row' => $row, 'parentId' => $parentId, 'base' => $base, 'sales' => $sales];
    }

    private static function build(Person $me, Project $holder, string $client, array $out): array
    {
        $token = GoogleCalendarSync::tokenFor($me);

        $plan = self::plan($me, $holder, $client, $token);
        if (isset($plan['error'])) {
            return ['message' => $plan['error']] + $out;
        }
        ['row' => $row, 'parentId' => $parentId, 'base' => $base, 'sales' => $sales] = $plan;

        // ① フォルダを作る（親が共有ドライブでも作れるよう supportsAllDrives を付ける）
        $res = Http::withToken($token)->post(self::FILES_URL.'?supportsAllDrives=true&fields=id,webViewLink', [
            'name' => $base.'_'.$sales,
            'mimeType' => self::FOLDER_MIME,
            'parents' => [$parentId],
        ]);
        $folderId = (string) $res->json('id', '');
        if (! $res->successful() || $folderId === '') {
            // 親フォルダが「見つからない／権限がない」＝ほとんどは、その人に親フォルダが共有されていないだけ（2026-12-21 エラーの見張り：
            // 格付け・リモリンピックの親フォルダが個別共有で、平山さん・柳沢さんが入っていなかった）。どこを共有してもらえばよいかを出す。
            if (in_array($res->status(), [403, 404], true)) {
                return ['message' => 'ドライブのフォルダを作れませんでした。親フォルダ（データベースタブ「'.$row[self::COL_SERVICE].'」の運営ドライブ）を、あなたのGoogleでは開けません。'
                    .'フォルダの持ち主か、すでに入っている人に「編集者」で共有してもらってください：'.self::folderUrl($parentId)] + $out;
            }

            return ['message' => 'ドライブのフォルダを作れませんでした（'.self::errorText($res->status()).'）。'] + $out;
        }
        $url = (string) $res->json('webViewLink', '') ?: self::folderUrl($folderId);

        // 作ったらすぐ案件に覚える（このあとのコピーが途中で失敗しても、もう一度押してフォルダが2つにならないように）。
        $holder->update(['drive_folder_id' => $folderId, 'drive_folder_url' => $url,
            'drive_folder_by' => (string) $me->id, 'drive_folder_at' => Carbon::now(),
            'drive_folder_service' => (string) $row[self::COL_SERVICE]]);   // どの行で作ったか（コンテンツが変わったら移す＝relocate）

        // ② ひな形をコピーする。名前＝{yymmdd}_{サービス}_{企業名}様_{項目名}（運営シートだけ後ろに営業担当も付ける＝GASと同じ）
        $copied = 0;
        $skipped = [];
        $failed = [];
        $opsUrl = null;   // コピーした運営シートのURL（案件の「運営シートURL」に入れる用）
        $opsId = null;    // コピーした運営シートのID（会社名・日程などを書き込む用＝OpsSheetPrefill）
        foreach (self::TEMPLATE_COLS as $col) {
            $src = trim((string) ($row[$col] ?? ''));
            if ($src === '') {
                continue;
            }
            if (self::folderId($src) !== null) {
                $skipped[] = $col.'（フォルダのURLなのでコピーできません）';

                continue;
            }
            $fileId = self::fileId($src);
            if ($fileId === null) {
                $skipped[] = $col.'（URLからファイルが分かりません）';

                continue;
            }
            $name = $base.'_'.$col.($col === '運営シート' ? '_'.$sales : '');
            $r = Http::withToken($token)->post(self::FILES_URL.'/'.rawurlencode($fileId).'/copy?supportsAllDrives=true&fields=id', [
                'name' => $name,
                'parents' => [$folderId],
            ]);
            if ($r->successful() && $r->json('id')) {
                $copied++;
                if ($col === '運営シート') {
                    $opsId = (string) $r->json('id');
                    $opsUrl = 'https://docs.google.com/spreadsheets/d/'.$opsId.'/edit';
                }
            } else {
                $failed[] = $col.'（'.self::errorText($r->status()).'）';
            }
        }

        // ③ 中に「写真」フォルダも作る（当日の写真を入れる用・2026-12-15 小沼さん）。失敗してもフォルダ作りは止めない。
        $photo = Http::withToken($token)->post(self::FILES_URL.'?supportsAllDrives=true&fields=id', [
            'name' => self::PHOTO_FOLDER,
            'mimeType' => self::FOLDER_MIME,
            'parents' => [$folderId],
        ]);
        $photoId = $photo->successful() ? (string) $photo->json('id', '') : '';
        $photoNote = $photoId !== ''
            ? ''
            : ' 「'.self::PHOTO_FOLDER.'」フォルダは作れませんでした（手で作ってください）。';
        // ④ 連日イベントは、写真フォルダの中に日ごとのフォルダ「12/14」も作る（写真アルバム検索が、この名前の日付順に見出しを分ける）。
        $days = $photoId !== '' ? self::photoDays($holder) : [];
        $dayFailed = [];
        foreach ($days as $md) {
            $d = Http::withToken($token)->post(self::FILES_URL.'?supportsAllDrives=true&fields=id', [
                'name' => $md,
                'mimeType' => self::FOLDER_MIME,
                'parents' => [$photoId],
            ]);
            if (! $d->successful() || ! $d->json('id')) {
                $dayFailed[] = $md;
            }
        }
        if ($dayFailed) {
            $photoNote .= ' 「'.self::PHOTO_FOLDER.'」の中の日のフォルダ（'.implode('・', $dayFailed).'）は作れませんでした（手で作ってください）。';
        }

        $msg = '📁 ドライブのフォルダを作りました（ひな形'.$copied.'件をコピー）。'.$photoNote;
        if ($skipped) {
            $msg .= ' コピーしなかったもの：'.implode('／', $skipped).'。';
        }
        if ($failed) {
            $msg .= ' コピーできなかったもの：'.implode('／', $failed).'。フォルダに手で入れてください。';
        }
        if ($opsUrl !== null) {
            $msg .= self::fillOpsSheet($holder, $opsUrl);
            // コピーした運営シートの空のところに、会社名・日程などを入れる（失敗してもフォルダ作りは止めない）
            try {
                $msg .= OpsSheetPrefill::message(OpsSheetPrefill::fill($token, (string) $opsId, $holder));
            } catch (\Throwable $e) {
                report($e);
                $msg .= ' 運営シートには書き込めませんでした（途中で止まりました）。';
            }
        }

        return ['ok' => true, 'message' => $msg, 'url' => $url, 'copied' => $copied, 'skipped' => $skipped, 'failed' => $failed] + $out;
    }

    /**
     * コピーした運営シートのURLを、案件の「運営シートURL」（ops_sheet_url）に入れる（2026-12-04 小沼さん）。知らせに足す一文を返す。
     * ⚠ 空の日だけ入れる＝だれかが貼ったURLは上書きしない。連日イベントは根っことその日たち（parent_project_id が根っこ）の空の日すべて。
     * 1件ずつ update する＝編集履歴（ProjectHistoryRecorder）に押した人の名前で残る。
     */
    private static function fillOpsSheet(Project $holder, string $opsUrl): string
    {
        $days = Project::where('id', $holder->id)->orWhere('parent_project_id', $holder->id)->get();
        $filled = 0;
        $kept = 0;
        foreach ($days as $p) {
            if (trim((string) $p->ops_sheet_url) === '') {
                $p->update(['ops_sheet_url' => $opsUrl]);
                $filled++;
            } else {
                $kept++;
            }
        }
        if ($filled === 0) {
            return ' 運営シートURLはもう入っていたので変えていません。';
        }

        return ' 運営シートURLにも入れました'.($kept > 0 ? '（もう入っていた日は変えていません）' : '').'。';
    }

    /**
     * 「データベース」タブを読んで、見出しを名前にした行の一覧にする。読めなければ null。
     *
     * @return list<array<string, string>>|null
     */
    public static function table(string $token): ?array
    {
        $id = (string) config('services.drive_folder.sheet_id');
        $range = "'".str_replace("'", "''", (string) config('services.drive_folder.tab'))."'!".(string) config('services.drive_folder.range', 'B1:L');
        $res = Http::withToken($token)->get(self::SHEETS_URL.rawurlencode($id).'/values/'.rawurlencode($range));
        if (! $res->successful()) {
            return null;
        }
        $values = (array) $res->json('values', []);
        $head = array_map(fn ($v) => trim((string) $v), (array) array_shift($values));
        $rows = [];
        foreach ($values as $line) {
            $r = [];
            foreach ($head as $i => $h) {
                if ($h !== '') {
                    $r[$h] = trim((string) (((array) $line)[$i] ?? ''));
                }
            }
            if (($r[self::COL_SERVICE] ?? '') !== '') {
                $rows[] = $r;
            }
        }

        return $rows;
    }

    /**
     * 案件のコンテンツに合う行。コンテンツを並び順に見て、マスタで決めた行（drive_service）→ 無ければ名前＝「サービス」か略称＝「略称」の最初の行（rowFor）。
     *
     * @param  list<array<string, string>>  $rows
     * @return array<string, string>|null
     */
    public static function match(Project $project, array $rows): ?array
    {
        $names = ProjectContentName::names($project);
        $shorts = ContentShortName::map($names);
        $services = self::serviceMap($names);
        foreach ($names as $n) {
            $n = trim((string) $n);
            $row = self::rowFor($n, (string) ($shorts[$n] ?? ''), (string) ($services[$n] ?? ''), $rows);
            if ($row) {
                return $row;
            }
        }

        return null;
    }

    /**
     * コンテンツ1つ → 表の行。マスタで「表のこの行」と決めてあれば（drive_service）その行だけを見る（2026-12-21 小沼さん）。
     * 決めていなければ今までどおり＝名前＝「サービス」か、略称＝「略称」の最初の行。
     */
    public static function rowFor(string $name, string $short, string $service, array $rows): ?array
    {
        $name = trim($name);
        $short = trim($short);
        $service = trim($service);
        if ($service !== '') {
            foreach ($rows as $r) {
                if (($r[self::COL_SERVICE] ?? '') === $service) {
                    return $r;
                }
            }

            return null;
        }
        foreach ($rows as $r) {
            if (($r[self::COL_SERVICE] ?? '') === $name || ($short !== '' && ($r[self::COL_SHORT] ?? '') === $short)) {
                return $r;
            }
        }

        return null;
    }

    /** コンテンツ名 → マスタで決めた表の行の名前（drive_service）。決めていないものは入らない。 */
    public static function serviceMap(array $names): array
    {
        $names = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $names), fn ($n) => $n !== ''));
        if ($names === [] || ! \Illuminate\Support\Facades\Schema::hasColumn('contents', 'drive_service')) {
            return [];
        }

        return \App\Models\Content::whereIn('content_name', $names)
            ->whereNotNull('drive_service')->where('drive_service', '!=', '')
            ->pluck('drive_service', 'content_name')->all();
    }

    /** ファイルのURL（/d/{ID}/ か ?id={ID}）からIDを取り出す。 */
    public static function fileId(string $url): ?string
    {
        if (preg_match('#/d/([A-Za-z0-9_-]{10,})#', $url, $m) || preg_match('#[?&]id=([A-Za-z0-9_-]{10,})#', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    /** フォルダのURL（/folders/{ID}）からIDを取り出す。フォルダでなければ null。 */
    public static function folderId(string $url): ?string
    {
        return preg_match('#/folders/([A-Za-z0-9_-]{10,})#', $url, $m) ? $m[1] : null;
    }

    private static function folderUrl(string $id): string
    {
        return 'https://drive.google.com/drive/folders/'.$id;
    }

    private static function errorText(int $status): string
    {
        return match (true) {
            $status === 401 => 'Googleとの連携が切れています',
            $status === 403 => '権限がありません。親フォルダやひな形を見られるか確かめてください',
            $status === 404 => '見つかりません。URLが合っているか、見る権限があるか確かめてください',
            default => 'Googleの返事 '.$status,
        };
    }
}
