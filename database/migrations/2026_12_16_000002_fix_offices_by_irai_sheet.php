<?php

use App\Models\Project;
use App\Models\ProjectHistory;
use App\Models\ProjectShare;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * 案件の「登録拠点」と「拠点のヘルプ・巻き取り」を、他拠点依頼表に合わせる（小沼さん 12/16「拠点のまきとりのやつで違うものも変更していいよ」）。
 *
 * 【なぜ】昔の案件は各拠点のアサイン表から取り込んだので、ヘルプ・巻き取りの印が付いていない／
 *   取り込んだ表の拠点で登録されている。正は依頼表（1Q2UMO…「アサイン依頼表2022/11～」）。
 *   依頼元＝登録拠点、依頼先＝ヘルプ／巻き取りで関わる拠点。
 *
 * 【中身】database/data/2026_12_16_irai_office_fix.json（330件・12/16 に突き合わせた結果）。
 *   - 登録拠点を依頼元に変える（91件）。
 *   - 依頼先の拠点にヘルプ／巻き取りの印を付ける・種類を合わせる。
 *   - 登録拠点になった拠点の印は外す（自分の拠点に印は要らない）。
 *   - 依頼表に無い拠点の印は消さない（ECSのほうが詳しいことがある）。
 *
 * ⚠ 今の登録拠点と印が、突き合わせたときのまま（_before と同じ）のときだけ直す。
 *   そのあと誰かが直していたら触らない。2回流しても同じ（2回目は _before と合わないので何もしない）。
 * ⚠ 案件はモデルの save を通さない（保存のたびにカレンダーの直し印が付くため。カレンダーは変えない）。
 *   そのかわり編集履歴は自分で1行ずつ残す。
 */
return new class extends Migration
{
    private const FILE = 'data/2026_12_16_irai_office_fix.json';

    private const WHO = '他拠点依頼表に合わせる（データ直し 12/16）';

    public function up(): void
    {
        if (! Schema::hasTable('projects') || ! Schema::hasTable('project_shares')) {
            return;
        }
        $path = database_path(self::FILE);
        if (! is_file($path)) {
            return;
        }

        foreach (json_decode(file_get_contents($path), true) ?: [] as $row) {
            $this->fixOne($row);
        }
    }

    /** 1件ぶん。今の値が突き合わせたときのままなら直す。 */
    private function fixOne(array $row): void
    {
        $project = Project::find($row['id']);
        if (! $project || (string) $project->office !== (string) $row['office_before']) {
            return;
        }
        $now = ProjectShare::where('project_id', $project->id)->pluck('kind', 'office')->all();
        if (! $this->sameShares($now, (array) $row['shares_before'])) {
            return;
        }

        $after = (array) $row['shares_after'];

        if ($row['office_after'] !== $row['office_before']) {
            Project::whereKey($project->id)->update(['office' => $row['office_after']]);
            $this->history($project, 'office', '登録拠点', $row['office_before'], $row['office_after']);
        }

        ProjectShare::where('project_id', $project->id)
            ->whereNotIn('office', array_keys($after) ?: [''])
            ->delete();
        foreach ($after as $office => $kind) {
            ProjectShare::updateOrCreate(
                ['project_id' => $project->id, 'office' => $office],
                ['kind' => $kind]
            );
        }

        if (! $this->sameShares($now, $after)) {
            $this->history($project, 'project_shares', '拠点のヘルプ・巻き取り', $this->label($now), $this->label($after));
        }
    }

    private function sameShares(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a == $b;
    }

    /** 例：「大阪（巻き取り）・名古屋（ヘルプ）」。無ければ「なし」。 */
    private function label(array $shares): string
    {
        ksort($shares);
        $parts = [];
        foreach ($shares as $office => $kind) {
            $parts[] = "{$office}（{$kind}）";
        }

        return $parts ? implode('・', $parts) : 'なし';
    }

    private function history(Project $project, string $field, string $label, string $old, string $new): void
    {
        ProjectHistory::create([
            'project_id' => $project->id,
            'project_name' => $project->project_name,
            'action' => 'updated',
            'field' => $field,
            'field_label' => $label,
            'old_value' => $old,
            'new_value' => $new,
            'person_id' => null,
            'person_name' => self::WHO,
        ]);
    }

    public function down(): void
    {
        // 戻さない（直す前の値は編集履歴に残っている）。
    }
};
