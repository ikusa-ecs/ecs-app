<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Models\Project;
use App\Support\DirectorExperience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 「Dにしようとしている人が、その案件のコンテンツ未経験か」を答えるだけの窓口（2026-12-15 小沼さん）。
 *
 * GET /director-experience?person=<people.id>&project=<projects.id>
 *   → {inexperienced: bool, contents: [未経験のコンテンツ名…], name: "その人の名前"}
 *
 * ⚠ 判定の中身は App\Support\DirectorExperience（正本）。ここは聞かれたことを返すだけ。
 * ⚠ 見るだけ（何も保存しない）。Dを決められる画面と同じく社員以上（ルートの tier:employee）。
 * ⚠ 人や案件が見つからないときは「未経験ではない」と返す＝窓を出さずに今までどおり保存させる
 *   （確かめられないことで保存を止めないため）。
 */
class DirectorExperienceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $person = Person::find((string) $request->query('person', ''));
        $project = Project::find((string) $request->query('project', ''));

        if (! $person || ! $project) {
            return response()->json(['inexperienced' => false, 'contents' => [], 'name' => $person->name ?? '']);
        }

        $missing = DirectorExperience::inexperiencedContents($person, $project);

        return response()->json([
            'inexperienced' => $missing !== [],
            'contents' => $missing,
            'name' => (string) $person->name,
        ]);
    }
}
