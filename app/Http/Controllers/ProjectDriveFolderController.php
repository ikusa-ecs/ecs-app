<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Project;
use App\Support\ErrorWatch;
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
            $res = ProjectDriveFolder::preview($me, $project);
            self::noteFailure($project, $res);

            return response()->json($res);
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

        self::noteFailure($project, $res);

        return redirect($back)->with($res['ok'] ? 'drive_status' : 'drive_error', $res['message']);
    }

    /**
     * 作れなかった（表にコンテンツが無い・開催日が無い など）ときは、エラー報告に残してチャットワークにも知らせる
     * （2026-12-21 小沼さん。平山さんの 2/13 格付けバトルで、画面の赤い字だけで終わって気づけなかった）。
     * 同じ案件・同じ理由は ErrorWatch が1行にまとめる（作る前の確認と作るボタンで2回出ても1行）。
     * 「ほかの人が作っている最中」は待てば済むので残さない。
     */
    public static function noteFailure(Project $project, array $res): void
    {
        $msg = trim((string) ($res['message'] ?? ''));
        if (! empty($res['ok']) || $msg === '' || str_starts_with($msg, 'いま、ほかの人が')) {
            return;
        }
        $what = trim(implode('・', array_filter([\App\Support\ProjectContentName::of($project), (string) $project->client])));
        ErrorWatch::record('drive', '案件 '.$project->id.($what !== '' ? '（'.$what.'）' : '').'：'.$msg,
            null, url('/project-form?project='.urlencode((string) $project->id)), 'drive|'.$project->id.'|'.$msg);
    }

    /**
     * GET /project-drive-folder/{id}/check … 覚えているフォルダが今もあるか（ゴミ箱・消えた）を返す（読むだけ・JSON・2026-12-21）。
     * 編集画面が開いたあとに1回だけ呼ぶ（画面を開くたびにGoogleを待たせないため）。
     */
    public function check(string $id)
    {
        $project = Project::find($id);
        abort_unless($project, 404, '案件が見つかりません');
        $me = Auth::user();
        abort_unless($me instanceof Person && self::allowed($project, $me), 403, 'この案件のフォルダは見られません');
        try {
            $st = ProjectDriveFolder::check($me, $project);
            // コンテンツが変わって、フォルダが前のコンテンツの場所のままなら「📁 移す」を出す（2026-12-22）
            $st['move'] = $st['state'] === 'ok' && ProjectDriveFolder::needsMove($me, $project);

            return response()->json($st);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['state' => 'unknown', 'url' => null]);
        }
    }

    /**
     * POST /project-drive-folder/{id}/forget … ゴミ箱に入った・消えたフォルダを忘れて、編集画面の「作る」の確認へ進む（2026-12-21）。
     * ⚠ サーバーで調べ直して、ゴミ箱／見つからないときだけ忘れる（あるフォルダを忘れて2つ目を作らないため）。
     */
    public function forget(string $id)
    {
        $project = Project::find($id);
        abort_unless($project, 404, '案件が見つかりません');
        $me = Auth::user();
        abort_unless($me instanceof Person && self::allowed($project, $me), 403, 'この案件のフォルダは作れません（ほかの拠点の案件です）');

        $back = '/project-form?project='.urlencode((string) $project->id);
        try {
            $res = ProjectDriveFolder::forgetIfMissing($me, $project);
        } catch (\Throwable $e) {
            report($e);

            return redirect($back)->with('drive_error', '作り直せませんでした：'.$e->getMessage());
        }

        // 忘れたら、そのまま「この場所に、この名前で作ります」の確認を出す（#drive-folder）
        return $res['ok'] ? redirect($back.'#drive-folder') : redirect($back)->with('drive_error', $res['message']);
    }

    /** POST /project-drive-folder/{id}/move … フォルダを今のコンテンツの場所へ移し、名前も変える（2026-12-22・正本＝ProjectDriveFolder::relocate）。 */
    public function move(string $id)
    {
        $project = Project::find($id);
        abort_unless($project, 404, '案件が見つかりません');
        $me = Auth::user();
        abort_unless($me instanceof Person && self::allowed($project, $me), 403, 'この案件のフォルダは動かせません（ほかの拠点の案件です）');

        $back = '/project-form?project='.urlencode((string) $project->id);
        try {
            $res = ProjectDriveFolder::relocate($me, $project);
        } catch (\Throwable $e) {
            report($e);

            return redirect($back)->with('drive_error', 'フォルダを移せませんでした：'.$e->getMessage());
        }
        self::noteFailure($project, $res);

        return redirect($back)->with($res['ok'] ? 'drive_status' : 'drive_error', $res['message'] ?: 'フォルダは、もう今のコンテンツの場所にあります。');
    }

    /** 押してよい人か（営業担当か、その案件を直せる人）。画面のボタンを出すかどうかにも使う。 */
    public static function allowed(Project $project, Person $me): bool
    {
        $isSales = in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);

        return $isSales || ProjectAccess::canEdit($project, $me);
    }
}
