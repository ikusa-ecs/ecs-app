<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\Person;
use App\Support\GoogleCalendarSync;
use App\Support\ProjectDriveFolder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * マスタ「📁 ドライブの表とのつなぎ」（2026-12-21 小沼さん）。
 * ECSのコンテンツが、フォルダを作るときに見る「コンテンツの表（データベースタブ）」のどの行に当たるかを見て、1つずつ選べる。
 * 名前や略称が表とずれていて79個つながっていなかった（平山さんの格付けバトル・梅津さんの消えた資料 など）。
 * 表は見る人のGoogle（ドライブ連携ずみ）で読む。選んだ行は contents.drive_service（正本＝ProjectDriveFolder::rowFor）。
 */
class DriveMapController extends Controller
{
    public function index()
    {
        $me = Auth::user();
        $rows = null;
        $why = '';
        if (! ($me instanceof Person) || ! GoogleCalendarSync::hasDrive($me)) {
            $why = 'コンテンツの表を読むには、マイページで「ドライブのフォルダも作る」を許可してGoogleと連携してください。';
        } else {
            try {
                $rows = ProjectDriveFolder::table(GoogleCalendarSync::tokenFor($me));
                if ($rows === null) {
                    $why = 'コンテンツの表（データベースタブ）を読めませんでした。表を見る権限があるか確かめてください。';
                }
            } catch (\Throwable $e) {
                report($e);
                $why = 'コンテンツの表を読めませんでした：'.$e->getMessage();
            }
        }

        $hasCol = Schema::hasColumn('contents', 'drive_service');
        $list = [];
        $counts = ['ok' => 0, 'noplace' => 0, 'none' => 0];
        foreach (Content::orderBy('sort_order')->orderBy('id')->get() as $c) {
            $service = $hasCol ? (string) ($c->drive_service ?? '') : '';
            $state = '';
            $hit = null;
            if ($rows !== null) {
                $hit = ProjectDriveFolder::rowFor((string) $c->content_name, (string) ($c->short_name ?? ''), $service, $rows);
                $state = ! $hit ? 'none'
                    : (ProjectDriveFolder::folderId((string) ($hit[ProjectDriveFolder::COL_PARENT] ?? '')) === null ? 'noplace' : 'ok');
                if ($c->active) {
                    $counts[$state]++;
                }
            }
            $list[] = ['id' => $c->id, 'name' => (string) $c->content_name, 'short' => (string) ($c->short_name ?? ''),
                'active' => (bool) $c->active, 'service' => $service, 'state' => $state,
                'hit' => $hit[ProjectDriveFolder::COL_SERVICE] ?? ''];
        }
        $options = [];
        foreach ((array) $rows as $r) {
            $options[] = ['service' => $r[ProjectDriveFolder::COL_SERVICE], 'short' => $r[ProjectDriveFolder::COL_SHORT] ?? '',
                'place' => ProjectDriveFolder::folderId((string) ($r[ProjectDriveFolder::COL_PARENT] ?? '')) !== null];
        }

        return view('drive_map', ['list' => $list, 'options' => $options, 'why' => $why, 'counts' => $counts,
            'readable' => $rows !== null, 'hasCol' => $hasCol]);
    }

    public function save(Request $request)
    {
        abort_unless(Schema::hasColumn('contents', 'drive_service'), 503, 'まだ準備中です（データベースの列がありません）。');
        $n = 0;
        foreach ((array) $request->input('rows', []) as $id => $service) {
            $c = Content::find($id);
            if (! $c) {
                continue;
            }
            $service = mb_substr(trim((string) $service), 0, 200);
            $new = $service !== '' ? $service : null;
            if ($c->drive_service !== $new) {
                $c->drive_service = $new;
                $c->save();
                $n++;
            }
        }

        return redirect('/masters/drive-map')->with('status', $n > 0 ? "ドライブの表とのつなぎを{$n}件保存しました。" : '変わったところはありませんでした。');
    }
}
