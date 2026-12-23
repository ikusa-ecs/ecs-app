<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\FirstFollow;
use App\Support\PersonalCases;
use Illuminate\Http\Request;

/**
 * 新人スタッフの初回フォロー所感の入力画面（GET/POST /first-follow/{案件ID}・F-014・2026-12-23 小沼さん）。
 * Googleフォームのような、JSなしの1枚の画面。社員以上ならだれでも開ける・書ける（ルートの tier:employee）。
 * 正本＝App\Support\FirstFollow（新人の決め方・保存・チャットワーク）。
 */
class FirstFollowController extends Controller
{
    public function show(string $projectId)
    {
        $project = Project::find($projectId);
        abort_unless($project && FirstFollow::ready(), 404);
        $rookies = FirstFollow::newcomers(collect([$project]))[(string) $project->id] ?? [];
        $notes = FirstFollow::notesOf((string) $project->id);
        $writers = \App\Models\Person::whereIn('id', $notes->pluck('written_by')->filter()->unique())->pluck('name', 'id');

        return view('first_follow', [
            'project' => $project,
            'rookies' => $rookies,
            'notes' => $notes,
            'writers' => $writers,
        ]);
    }

    public function save(Request $request, string $projectId)
    {
        $project = Project::find($projectId);
        abort_unless($project && FirstFollow::ready(), 404);
        $data = $request->validate([
            'notes' => 'array',
            'notes.*' => 'nullable|string|max:2000',
        ], ['notes.*.max' => '所感は1人2000字までにしてください。']);

        $me = PersonalCases::meModel();
        abort_unless($me, 403);
        $r = FirstFollow::save($me, $project, (array) ($data['notes'] ?? []));
        $back = redirect('/first-follow/'.rawurlencode((string) $project->id));
        if ($r['saved'] === 0) {
            return $back->with('ff_status', '保存するものがありませんでした（空の欄・前と同じ文は保存しません）。');
        }

        return $back->with('ff_status', $r['saved'].'人ぶんの所感を保存しました。'.($r['sent']
            ? 'チャットワーク（ECS連絡）にも知らせました。'
            : 'チャットワークの設定が無いため、チャットワークには送っていません。'));
    }
}
