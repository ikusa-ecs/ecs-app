<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\SfInboxItem;
use App\Support\SfChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** 「SFで更新されました」のOK（POST /sf-change/{id}・2026-12-23 小沼さん）。中身の正本＝App\Support\SfChange。 */
class SfChangeController extends Controller
{
    public function apply(Request $request, int $id)
    {
        $item = SfInboxItem::findOrFail($id);
        $project = Project::find($item->project_id);
        abort_unless($project && SfChange::canUse($item, $project, Auth::user()), 403, 'この案件は変えられません（ほかの拠点の案件です）。');

        $choices = array_map(fn ($v) => is_string($v) ? $v : SfChange::KEEP, (array) $request->input('pick', []));
        // 「ECSはこのまま」＝どれも反映せずに確認ずみにする
        $res = SfChange::apply($item, Auth::user(), $request->input('do') === 'keep' ? [] : $choices, (string) $request->input('token'));

        return redirect($request->input('from') === 'form' ? '/project-form?project='.urlencode((string) $request->input('back_id', $project->id)) : '/mypage')
            ->with($res['ok'] ? 'sfc_status' : 'sfc_error', $res['message']);
    }
}
