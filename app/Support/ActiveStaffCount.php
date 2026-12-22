<?php

namespace App\Support;

use App\Models\Application;
use App\Models\Person;
use Illuminate\Support\Carbon;

/**
 * 危険日の「スタッフの7割」に使う、拠点ごとの稼働スタッフ数の正本（2026-12-22 小沼さん）。
 *
 * 【決まり】拠点のまとまり（東京・大阪…。東北は東京に入る＝OfficeScope::groupOf）ごとに、
 *   ・その拠点のスタッフが**ECSでエントリーし始めてから3か月たった**拠点
 *       → 在籍中のスタッフのうち、直近3か月に1回でもエントリーした人の数
 *         （「Bで3か月エントリー0の人は外す方法で人数を調節して」）
 *   ・まだ3か月たっていない拠点（大阪のように、エントリーをまだECSで受けていない拠点）
 *       → ECSに登録してあって**ログインできる**在籍スタッフの数（パスワード・メールあり。臨時・お試し・テストは外す）
 *         （「大阪はECS登録してくれた人数でログインできる人数で設定してほしい。3か月エントリーがたまったらその人数から危険日を割り出して」）
 *   ・どちらも0人 → いままでの目安 DangerDayRule::ACTIVE_STAFF（40名）（0人だと毎日が危険日になるため）
 * 画面のJSには byGroup() を window.ECS_ACTIVE_STAFF_BY_GROUP で渡す（cases.js の ECS_activeStaffFor が読む）。
 */
final class ActiveStaffCount
{
    /** 何か月エントリーが無ければ外すか（＝何か月たまったらエントリーで数えるか）。 */
    public const MONTHS = 3;

    /** @return array<string,int> 拠点のまとまり（東京・大阪…）→ 人数 */
    public static function byGroup(): array
    {
        $since = Carbon::now()->subMonths(self::MONTHS);

        // 在籍中のスタッフ（お試しは外す）と、その人のエントリーの「最初」「最後」。
        $staff = Person::query()->staff()->inService()->notTrial()->get();
        $span = Application::query()->real()
            ->whereIn('staff_id', $staff->pluck('id'))
            ->selectRaw('staff_id, MIN(COALESCE(applied_at, created_at)) AS first_at, MAX(COALESCE(applied_at, created_at)) AS last_at')
            ->groupBy('staff_id')->get()->keyBy('staff_id');

        $started = [];   // 拠点 → エントリーし始めてから3か月たったか
        $recent = [];    // 拠点 → 直近3か月にエントリーした人数
        $login = [];     // 拠点 → ログインできる人数
        foreach ($staff as $p) {
            $g = OfficeScope::groupOf((string) $p->office);
            $s = $span->get($p->id);
            if ($s && $s->first_at && Carbon::parse($s->first_at)->lte($since)) {
                $started[$g] = true;
            }
            if ($s && $s->last_at && Carbon::parse($s->last_at)->gte($since)) {
                $recent[$g] = ($recent[$g] ?? 0) + 1;
            }
            if (self::canLogin($p)) {
                $login[$g] = ($login[$g] ?? 0) + 1;
            }
        }

        $out = [];
        foreach (array_unique(array_merge(array_keys($recent), array_keys($login))) as $g) {
            $n = ! empty($started[$g]) ? ($recent[$g] ?? 0) : ($login[$g] ?? 0);
            if ($n > 0) {
                $out[$g] = $n;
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

    /** ログインできるスタッフか（一斉メールの送り先と同じ決め＝BroadcastMail::recipients）。 */
    private static function canLogin(Person $p): bool
    {
        return $p->password !== null && trim((string) $p->email) !== ''
            && ! $p->is_spot && ! TestAccounts::isTest($p);
    }
}
