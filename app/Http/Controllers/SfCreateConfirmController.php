<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\SfCreateConfirm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * SFの商談を登録したあとの「カレンダーとフォルダの確認の一覧」（2026-12-21 小沼さん）。中身の正本＝App\Support\SfCreateConfirm。
 *  ・GET  /sf-create-confirm?p=案件ID,…&cal=1&folder=1&from=mypage|inbox … 作るものを並べる（まだ作らない）。
 *  ・POST /sf-create-confirm/run … チェックが残っている分だけ作り、同じ一覧に戻す（作ったものは「✅」になる）。
 * 【使える人】社員以上。行ごとに、その案件の営業担当か、その案件を直せる人か（ProjectDriveFolderController::allowed）を確かめる。
 */
class SfCreateConfirmController extends Controller
{
    public function show(Request $request)
    {
        $me = Auth::user();
        abort_unless($me instanceof Person, 403);
        $ids = SfCreateConfirm::ids($request->query('p'));
        $cal = $request->boolean('cal');
        $folder = $request->boolean('folder');
        $from = $request->query('from') === 'inbox' ? 'inbox' : 'mypage';
        $self = SfCreateConfirm::url($ids, $cal, $folder, $from);

        return view('sf_create_confirm', [
            'rows' => SfCreateConfirm::rows($me, $ids, $cal, $folder),
            'cal' => $cal,
            'folder' => $folder,
            'self' => $self,
            'back' => $from === 'inbox' ? '/sf-inbox' : '/mypage',
            'backLabel' => $from === 'inbox' ? 'Salesforce受信箱' : 'マイページ',
        ]);
    }

    public function run(Request $request)
    {
        $me = Auth::user();
        abort_unless($me instanceof Person, 403);
        $back = SfCreateConfirm::safeReturn((string) $request->input('self')) ?? SfCreateConfirm::PATH;
        $calIds = array_values(array_filter(array_map('strval', (array) $request->input('cal_ids', []))));
        $folderIds = array_values(array_filter(array_map('strval', (array) $request->input('folder_ids', []))));
        if ($calIds === [] && $folderIds === []) {
            return redirect($back)->with('error', '作るものにチェックがありません。');
        }
        $lines = SfCreateConfirm::run($me, array_slice($calIds, 0, SfCreateConfirm::MAX), array_slice($folderIds, 0, SfCreateConfirm::MAX));

        return redirect($back)->with('done_lines', $lines);
    }
}
