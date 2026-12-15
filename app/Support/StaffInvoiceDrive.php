<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * OKになった請求書PDFを、Googleドライブの決まった場所に置く（格納・正本・2026-12-09 小沼さん）。
 * 置いたあと、管理部がドライブから支払いをする（ここは今までどおり）。
 *
 * 置き場所：親フォルダ（config services.staff_invoice_drive.parent_id）
 *           / 提出月「YYYYMM」で始まるフォルダ（勤務月の翌月。例 11月勤務 → 202612。済んだ月は「202611【済】」のように
 *             名前が変わるので「頭が合う」もので探す）
 *           / 「戦」
 *           / 拠点（東京・大阪・名古屋・福岡・東北・札幌）
 *   無いフォルダは作る。共有ドライブでも動くよう supportsAllDrives を付ける。
 * 名義：OKを押した社員のGoogle（ProjectDriveFolder と同じ鍵＝GoogleCalendarSync::tokenFor・ドライブの許可が要る＝hasDrive）。
 * ⚠ 前に置いたファイルは消さない（出し直し→もう一度OKなら新しいファイルが増える）。
 */
final class StaffInvoiceDrive
{
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    /** 「戦」のフォルダ名。 */
    public const SUB = '戦';

    public static function parentId(): string
    {
        return (string) config('services.staff_invoice_drive.parent_id', '');
    }

    /** 提出月のフォルダ名の頭（勤務月の翌月・YYYYMM）。 */
    public static function submitMonth(string $ym): string
    {
        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->addMonthNoOverflow()->format('Ym');
    }

    /**
     * PDFを置く。
     *
     * @return array{ok:bool, message:string, id?:string, url?:string}
     */
    public static function store(Person $me, string $ym, string $office, string $fileName, string $pdf): array
    {
        $f = self::officeFolder($me, $ym, $office);
        if (! $f['ok']) {
            return $f;
        }
        try {
            $file = self::upload($f['token'], $f['id'], $fileName, $pdf);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'ドライブに置きました。', 'id' => $file['id'], 'url' => $file['url']];
    }

    /**
     * 置き場所（提出月／戦／拠点）のフォルダ。無ければ作る。PDFとレシートの写真は同じフォルダに置く（2026-12-15）。
     *
     * @return array{ok:bool, message:string, id?:string, token?:string}
     */
    public static function officeFolder(Person $me, string $ym, string $office): array
    {
        if (! GoogleCalendarSync::hasDrive($me)) {
            return ['ok' => false, 'message' => 'ドライブに置くには、マイページでGoogleと連携し直してください（ドライブの許可が要ります）。OKは付いています。連携したら「📁 格納する」を押してください。'];
        }
        $parent = self::parentId();
        if ($parent === '') {
            return ['ok' => false, 'message' => '置き場所（親フォルダ）が決まっていません。'];
        }
        try {
            $token = GoogleCalendarSync::tokenFor($me);
            $month = self::folder($token, $parent, self::submitMonth($ym), true);
            $sub = self::folder($token, $month, self::SUB, false);
            $id = self::folder($token, $sub, trim($office) !== '' ? trim($office) : '拠点なし', false);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => '', 'id' => $id, 'token' => $token];
    }

    /** ファイルを1つ置く（PDF・レシートの写真）。失敗したら RuntimeException。 */
    public static function put(string $token, string $folderId, string $fileName, string $bytes, string $mime): array
    {
        return self::upload($token, $folderId, $fileName, $bytes, $mime);
    }

    /** $parent の中のフォルダを探す（$prefix＝頭が合えばよい）。無ければ作る。返り値＝フォルダID。 */
    private static function folder(string $token, string $parent, string $name, bool $prefix): string
    {
        $q = "'".str_replace("'", "\\'", $parent)."' in parents and mimeType='".self::FOLDER_MIME."' and trashed=false";
        $pageToken = null;
        $found = [];
        do {
            $res = Http::withToken($token)->get(self::FILES_URL, array_filter([
                'q' => $q, 'fields' => 'nextPageToken,files(id,name)', 'pageSize' => 1000,
                'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'pageToken' => $pageToken,
            ]));
            if (! $res->successful()) {
                throw new \RuntimeException('ドライブのフォルダを読めませんでした（'.self::errorText($res->status()).'）。');
            }
            foreach ((array) $res->json('files', []) as $f) {
                $n = (string) ($f['name'] ?? '');
                if ($prefix ? str_starts_with($n, $name) : $n === $name) {
                    $found[] = ['id' => (string) $f['id'], 'name' => $n];
                }
            }
            $pageToken = $res->json('nextPageToken');
        } while ($pageToken);

        if ($found) {
            // ちょうど同じ名前があればそれ。無ければ頭が合うもの（例 202611【済】）。
            usort($found, fn ($a, $b) => [$a['name'] !== $name, $a['name']] <=> [$b['name'] !== $name, $b['name']]);

            return $found[0]['id'];
        }

        $res = Http::withToken($token)->post(self::FILES_URL.'?supportsAllDrives=true&fields=id', [
            'name' => $name, 'mimeType' => self::FOLDER_MIME, 'parents' => [$parent],
        ]);
        $id = (string) $res->json('id', '');
        if (! $res->successful() || $id === '') {
            throw new \RuntimeException('ドライブにフォルダ「'.$name.'」を作れませんでした（'.self::errorText($res->status()).'）。');
        }

        return $id;
    }

    /** ファイルを1つ置く（multipart）。既定はPDF。 */
    private static function upload(string $token, string $parent, string $fileName, string $pdf, string $mime = 'application/pdf'): array
    {
        $boundary = 'ecs'.bin2hex(random_bytes(8));
        $meta = json_encode(['name' => $fileName, 'parents' => [$parent], 'mimeType' => $mime], JSON_UNESCAPED_UNICODE);
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$meta}\r\n"
            ."--{$boundary}\r\nContent-Type: {$mime}\r\n\r\n{$pdf}\r\n--{$boundary}--";
        $res = Http::withToken($token)->withBody($body, 'multipart/related; boundary='.$boundary)
            ->post(self::UPLOAD_URL.'?uploadType=multipart&supportsAllDrives=true&fields=id,webViewLink');
        $id = (string) $res->json('id', '');
        if (! $res->successful() || $id === '') {
            throw new \RuntimeException('ドライブに「'.$fileName.'」を置けませんでした（'.self::errorText($res->status()).'）。');
        }

        return ['id' => $id, 'url' => (string) $res->json('webViewLink', '') ?: 'https://drive.google.com/file/d/'.$id.'/view'];
    }

    private static function errorText(int $status): string
    {
        return match (true) {
            $status === 401 => 'Googleとの連携が切れています',
            $status === 403 => 'そのフォルダに書き込む権限がありません',
            $status === 404 => 'フォルダが見つかりません',
            default => 'エラー '.$status,
        };
    }
}
