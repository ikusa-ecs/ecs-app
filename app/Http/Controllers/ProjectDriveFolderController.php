<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\ProjectDriveFolder;
use Illuminate\Support\Facades\Auth;

/**
 * 案件の編集画面の「📁 ドライブのフォルダを作る」（2026-12-04 小沼さん）。中身の正本＝App\Support\ProjectDriveFolder。
 *  ・GET  /project-drive-folder/{id}/preview … 作る前に場所と名前を見せる（画面で「OK」を押したら create）。
 *  ・POST /project-drive-folder/{id}/create … 押した人の名義でフォルダを作り、ひな形をコピーして、編集画面に戻す。
 * 【押せる人】カレンダー登録（ProjectCalendarController::register）と同じ＝その案件の営業担当か、その案件を直せる人。
 * ⚠ もう作ってあれば作らない（1つの案件にフォルダは1つ）。
 */
class ProjectDriveFolderController extends Controller
{
    /** GET /project-drive-folder/{id}/preview … 作る前に「どこに・どんな名前で」を返す（作らない・JSON）。 */
    public function preview(string $id)
    {
        $project = Project::find($id);
        abort_unless($project, 404, '案件が見つかりません');
        $me = Auth::user();
        abort_unless($me instanceof Person && self::allowed($project, $me), 403, 'この案件のフォルダは作れません（ほかの拠点の案件です）');
        try {
            return response()->json(ProjectDriveFolder::preview($me, $project));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => '調べられませんでした：'.$e->getMessage()]);
        }
    }

    public function create(string $id)
    {
        $project = Project::find($id);
        abort_unless($project, 404, '案件が見つかりません');
        $me = Auth::user();
        abort_unless($me instanceof Person && self::allowed($project, $me), 403, 'この案件のフォルダは作れません（ほかの拠点の案件です）');

        $back = '/project-form?project='.urlencode((string) $project->id);
        try {
            $res = ProjectDriveFolder::create($me, $project);
        } catch (\Throwable $e) {
            report($e);

            return redirect($back)->with('drive_error', 'フォルダは作れませんでした：'.$e->getMessage());
        }

        return redirect($back)->with($res['ok'] ? 'drive_status' : 'drive_error', $res['message']);
    }

    /** 押してよい人か（営業担当か、その案件を直せる人）。画面のボタンを出すかどうかにも使う。 */
    public static function allowed(Project $project, Person $me): bool
    {
        $isSales = in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);

        return $isSales || ProjectAccess::canEdit($project, $me);
    }
}
