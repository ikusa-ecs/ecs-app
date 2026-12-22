<?php

namespace App\Support;

use App\Models\Content;
use App\Models\Person;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * マスタでコンテンツを足したら、コンテンツの表（データベースタブ）にも行を足して、つなぎ（contents.drive_service）まで済ませる
 * （2026-12-22 小沼さん「マスタで追加したら表の行もつなぎも自動でやって」）。
 * 書くのは追加した人のGoogle（ドライブ連携ずみ＝drive の権限でシートにも書ける）。書けなくてもコンテンツの追加は残す。
 * 表にもう同じ「サービス」の行があれば足さずに、つなぎだけする。
 */
class DriveTableRow
{
    private const SHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets/';

    /** 表の列（A=No. のあと、B〜L）。ProjectDriveFolder の見出しと同じ並び。 */
    public const COLS = ['サービス', '略称', '運営ドライブ', '運営シート', '台本', '準備マニュアル', '運営マニュアル', 'ヒント集', '入力シート', '閲覧シート', 'その他'];

    /**
     * @param  array<string, string>  $urls  運営ドライブ・ひな形の列名 => URL（空は空のまま）
     * @return string 画面に出すひとこと
     */
    public static function addFor(?Person $me, Content $content, array $urls): string
    {
        if (! ($me instanceof Person) || ! GoogleCalendarSync::hasDrive($me)) {
            return 'コンテンツの表には足せませんでした（マイページでGoogleと連携し、ドライブを許可してください）。「📁 ドライブの表とのつなぎ」から、あとで足せます。';
        }
        $service = trim((string) $content->content_name);
        try {
            $token = GoogleCalendarSync::tokenFor($me);
            $rows = ProjectDriveFolder::table($token);
            if ($rows === null) {
                return 'コンテンツの表を読めなかったので、行は足していません。';
            }
            $exists = collect($rows)->contains(fn ($r) => ($r[ProjectDriveFolder::COL_SERVICE] ?? '') === $service);
            if (! $exists) {
                $sheet = (string) config('services.drive_folder.sheet_id');
                $tab = "'".str_replace("'", "''", (string) config('services.drive_folder.tab'))."'";
                // No.＝A列のいちばん大きい数字＋1
                $a = Http::withToken($token)->get(self::SHEETS_URL.rawurlencode($sheet).'/values/'.rawurlencode($tab.'!A2:A'));
                $no = collect((array) $a->json('values', []))->map(fn ($v) => (int) (((array) $v)[0] ?? 0))->max() + 1;
                $line = [(string) $no, $service, trim((string) $content->short_name)];
                foreach (array_slice(self::COLS, 2) as $col) {
                    $line[] = trim((string) ($urls[$col] ?? ''));
                }
                $res = Http::withToken($token)->post(self::SHEETS_URL.rawurlencode($sheet).'/values/'.rawurlencode($tab.'!A:L')
                    .':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS', ['values' => [$line]]);
                if (! $res->successful()) {
                    return 'コンテンツの表に行を足せませんでした（表を直す権限があるか確かめてください）。';
                }
            }
            if (Schema::hasColumn('contents', 'drive_service')) {
                $content->drive_service = $service;
                $content->save();
            }

            return $exists ? 'コンテンツの表にもう同じ名前の行があったので、その行とつなぎました。'
                : 'コンテンツの表にも行を足して、つなぎました。'.(trim((string) ($urls['運営ドライブ'] ?? '')) === '' ? '（作る場所＝運営ドライブが空なので、表に入れるまでフォルダは作れません）' : '');
        } catch (\Throwable $e) {
            report($e);

            return 'コンテンツの表に行を足せませんでした：'.$e->getMessage();
        }
    }
}
