<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Project;
use App\Support\DriveFolderLink;
use App\Support\GoogleCalendarSync;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * マスタ「🔗 すでにあるフォルダをつなぐ」（2026-12-21 小沼さん「1月からの案件であるものはもうつないでほしい」）。
 * ★大型・★周遊・コンテンツの運営ドライブから、日付と企業名が合うフォルダを探して出す。チェックしたものだけつなぐ。
 * 読むのは見る人のGoogle（ドライブ連携ずみ）。中身は App\Support\DriveFolderLink。
 */
class DriveLinkController extends Controller
{
    public function index(Request $request)
    {
        $me = Auth::user();
        $from = $this->from($request);
        $why = '';
        $res = ['items' => [], 'unread' => []];
        if (! ($me instanceof Person) || ! GoogleCalendarSync::hasDrive($me)) {
            $why = 'ドライブを探すには、マイページで「ドライブのフォルダも作る」を許可してGoogleと連携してください。';
        } else {
            try {
                $res = DriveFolderLink::candidates($me, $from);
            } catch (\Throwable $e) {
                report($e);
                $why = 'ドライブを探せませんでした：'.$e->getMessage();
            }
        }

        return view('drive_link', ['items' => $res['items'], 'unread' => $res['unread'], 'why' => $why, 'from' => $from]);
    }

    public function save(Request $request)
    {
        $me = Auth::user();
        abort_unless($me instanceof Person, 403);
        $n = 0;
        foreach ((array) $request->input('link', []) as $projectId => $folderId) {
            $folderId = trim((string) $folderId);
            $p = Project::find($projectId);
            if ($p && $folderId !== '' && DriveFolderLink::link($me, $p, $folderId)) {
                $n++;
            }
        }

        return redirect('/masters/drive-link?from='.$this->from($request)->format('Y-m'))
            ->with('status', $n > 0 ? "{$n}件の案件にフォルダをつなぎました。" : 'つないだ案件はありませんでした。');
    }

    private function from(Request $request): Carbon
    {
        $ym = (string) $request->input('from', '');

        return preg_match('/^\d{4}-\d{2}$/', $ym) ? Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay() : Carbon::now()->startOfMonth();
    }
}
