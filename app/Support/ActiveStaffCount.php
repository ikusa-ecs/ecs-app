<?php

namespace App\Support;

use App\Models\Application;
use App\Models\Person;
use Illuminate\Support\Carbon;

/**
 * 危険日の「スタッフの7割」に使う、拠点ごとの稼働スタッフ数の正本（2026-12-22 小沼さん「Bで3か月エントリー0の人は外す方法で人数を調節して」）。
 *
 * 数える人＝在籍中のスタッフ（お試しは外す）のうち、**直近3か月に1回でもエントリーした人**。
 * 拠点は名簿の拠点（空なら東京）を OfficeScope::groupOf でまとめる（東北は東京に入る）。
 * ⚠ 数えた結果が0人の拠点は、いままでの目安 DangerDayRule::ACTIVE_STAFF（40名）を使う
 *   （0人だと「7割＝0名」になり、毎日が危険日になってしまうため）。
 * 画面のJSには byGroup() を window.ECS_ACTIVE_STAFF_BY_GROUP で渡す（cases.js の ECS_activeStaffFor が読む）。
 */
final class ActiveStaffCount
{
    /** 何か月エントリーが無ければ外すか。 */
    public const MONTHS = 3;

    /** @return array<string,int> 拠点のまとまり（東京・大阪…）→ 人数 */
    public static function byGroup(): array
    {
        $since = Carbon::now()->subMonths(self::MONTHS);
        $activeIds = Application::query()->real()
            ->where(function ($q) use ($since) {
                $q->where('applied_at', '>=', $since)
                    ->orWhere(fn ($q2) => $q2->whereNull('applied_at')->where('created_at', '>=', $since));
            })
            ->distinct()->pluck('staff_id')->all();

        $out = [];
        if ($activeIds !== []) {
            $people = Person::query()->staff()->inService()->notTrial()
                ->whereIn('id', $activeIds)->pluck('office');
            foreach ($people as $office) {
                $g = OfficeScope::groupOf((string) $office);
                $out[$g] = ($out[$g] ?? 0) + 1;
            }
        }

        return $out;
    }

    /** その拠点（null＝全部）の人数。0人なら目安の40名。 */
    public static function forOffice(?string $office): int
    {
        $by = self::byGroup();
        $n = ($office === null || $office === '') ? array_sum($by) : ($by[OfficeScope::groupOf($office)] ?? 0);

        return $n > 0 ? $n : DangerDayRule::ACTIVE_STAFF;
    }
}
