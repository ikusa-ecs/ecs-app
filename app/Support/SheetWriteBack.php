<?php

namespace App\Support;

use App\Http\Controllers\PastProjectImportController;
use App\Models\Assignment;
use App\Models\Project;
use App\Models\SheetSync;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ECSで案件を保存したら、すぐアサイン表のその案件の箱を書き直してもらう係（2026-12-21 小沼さん決定）。
 *
 * 【なぜ】「ECSが正」の日（EcsMaster・東京は2027-02-01から）の案件は、取込でECSを書き換えない。
 *   そのままだと、ECSで直したことが表に出ず、表を見る人が古い値で動いてしまう。
 *   小沼さん「ECSから作成したものに関してはECSでの更新は自動でアサイン表に転記してほしい」
 *   →「保存してすぐ」「東京2月以降は全部」（「ECSから作成」でない箱も）。
 *
 * 【しくみ】
 *   1. 案件（projects）を保存した・アサインを変えた → 案件IDを覚えるだけ（touch）。保存は遅くしない。
 *   2. 返事を返し終わったあと（app()->terminating）に、覚えた案件をまとめて1回だけ拠点のGASへ送る。
 *      同じ案件を何回保存しても、1回の操作で送るのは1件ぶん（最後の姿）。
 *   3. GASは受け取ったら「受け付けた」とすぐ返し、裏で表を書く（表の100行目のIDで箱を探す・
 *      無ければ空き箱に「ECSから作成」で書く＝朝チェックの「ECSにだけある案件」と同じ書き方）。
 *
 * 【送らないもの】
 *   ・今日より前の案件・ほかの拠点（EcsMaster に日付が無い大阪・名古屋など）の案件
 *     ⚠ 今日から「ECSが正」の前の日まで（東京は1/31まで）は「表の空いているマスだけ埋める」（blanks）で送る
 *       （2026-12-21 小沼さん）。頼みの名前も別（ACTION_BLANKS）＝古いGASが上書きしないように。
 *   ・キャンセルの案件（朝チェックの ecs-only・ecs-to-sheet と同じ＝キャンセルは表に書かない。
 *     表のキャンセルの印は人が付ける）・他の拠点に巻き取られた案件
 *   ・拠点のGASのURL（設定 sheet_gas_url:東京）か合言葉（ECS_SHEET_SYNC_TOKEN）が無いとき
 *   ・表から取り込んでいる最中の保存（/past-import・/diff-check/import・/sheet-sync）＝値は表から来たもの
 *   ・表に書く欄もアサインも変わっていない保存
 *
 * 【書く値】正本＝PastProjectImportController::sheetFieldsFor（ECSにだけある案件を書くときと同じ）。
 *   運営人数が「仮」の案件は空で送る＝表の人数には入れない（2026-12-21 小沼さん「仮で入ってるものは
 *   アサイン表の人数には入れないでほしい」）。GASは空の欄は書かない（表の値を消さない）。
 *
 * ⚠ ここで失敗しても保存は止めない（ログに残すだけ）。返事を返したあとに動くので、画面にも出ない。
 * ⚠ 急いで止めたいときは .env に ECS_SHEET_WRITE_BACK=false（設定 ecs.sheet_write_back）。
 */
class SheetWriteBack
{
    /** 変わったら表を書き直す案件の欄（sheetFieldsFor が使う欄＋拠点・キャンセル）。 */
    public const WATCH = [
        'project_name', 'date_type', 'start_date', 'start_time', 'end_time', 'scale', 'sales_owners',
        'client', 'operation_place', 'event_enter_time', 'event_start_time', 'event_end_time',
        'guest_count', 'team_count', 'required_count', 'required_count_min', 'count_tentative',
        'location', 'note', 'office', 'is_cancelled',
    ];

    /** GASへ頼むときの頼みの名前（GAS側の doPost と合わせる）。ECSが正の日（2月以降）＝表をECSの値で書き直す。 */
    public const ACTION = 'writeProjects';

    /**
     * 今日から「ECSが正」の前の日まで（12/21〜1/31）の案件＝表の空いているマスだけ埋める頼み（2026-12-21 小沼さん
     * 「今日以降のやつでアサイン表は空白でECSに入ってるものは入れられる？」）。スタッフはECSが正（2月以降と同じ）。
     * ⚠ わざと別の頼みの名前にしている：まだ古いGAS（mode を知らない）は writeProjects なら表を上書きしてしまうが、
     *   この名前なら「知らない頼みです」で断る（ECSはログに残すだけ）＝1月までの表の値を上書きする事故が起きない。
     */
    public const ACTION_BLANKS = 'writeProjectsBlanks';

    /** 1件ごとの書き方（GASは mode が無ければ ecs とみなす）。 */
    public const MODE_ECS = 'ecs';

    public const MODE_BLANKS = 'blanks';

    /** 返事を待つ秒数（GASはすぐ「受け付けた」と返す作り）。 */
    public const TIMEOUT = 10;

    /** この操作で書き直す案件ID => true */
    private array $pending = [];

    private bool $hooked = false;

    /** 見張りを付ける（AppServiceProvider から1回呼ぶ）。 */
    public static function register(): void
    {
        // ⚠ saved で wasRecentlyCreated を見ると、作った直後の同じ案件を2回目に保存したときも「新しい」と出る
        //   （印が残る）。作った・書き換えたを分けて見る。
        Project::created(fn (Project $p) => app(self::class)->touch((string) $p->getKey()));
        Project::updated(function (Project $p) {
            if ($p->wasChanged(self::WATCH)) {
                app(self::class)->touch((string) $p->getKey());
            }
        });
        // アサイン：1行ずつの保存・削除はここで拾う。まとめて消す処理（->where(...)->delete()）は
        // アサインの履歴の見張り（AssignmentHistory::flush）から touchMany で受け取る。
        Assignment::saved(fn (Assignment $a) => app(self::class)->touch((string) $a->project_id));
        Assignment::deleted(fn (Assignment $a) => app(self::class)->touch((string) $a->project_id));
    }

    /** 動かしてよいか（スイッチ・合言葉）。URLは送るときに見る。 */
    public static function enabled(): bool
    {
        return (bool) config('ecs.sheet_write_back', true) && (string) config('ecs.sheet_sync_token') !== '';
    }

    /** 表から取り込んでいる最中か（その保存は表に書き戻さない）。 */
    private static function importing(): bool
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return false;
        }
        try {
            return request()->is('past-import*', 'diff-check/import*', 'sheet-sync*', 'sheet-inbox*');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** 案件IDを覚える（保存のたびに呼ばれる。ここでは送らない）。 */
    public function touch(string $projectId): void
    {
        if ($projectId === '' || ! self::enabled() || self::importing()) {
            return;
        }
        $this->pending[$projectId] = true;
        if (! $this->hooked) {
            $this->hooked = true;
            app()->terminating(function () {
                $this->flush();
            });
        }
    }

    /** @param  iterable<string>  $projectIds */
    public function touchMany(iterable $projectIds): void
    {
        foreach ($projectIds as $id) {
            $this->touch((string) $id);
        }
    }

    /** 覚えた案件をまとめてGASへ送る（返事を返したあと）。失敗しても例外は外へ出さない。 */
    public function flush(): void
    {
        $ids = array_keys($this->pending);
        $this->pending = [];
        $this->hooked = false;
        if ($ids === []) {
            return;
        }
        try {
            $byOffice = [];   // 拠点 => 書き方 => 案件
            foreach (Project::whereIn('id', $ids)->get() as $p) {
                $target = self::targetFor($p);
                if ($target === null) {
                    continue;
                }
                [$office, $mode] = $target;
                $byOffice[$office][$mode][] = self::itemFor($p, $office) + ['mode' => $mode];
            }
            foreach ($byOffice as $office => $modes) {
                foreach ($modes as $mode => $items) {
                    $this->send($office, $items, $mode === self::MODE_BLANKS ? self::ACTION_BLANKS : self::ACTION);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('sheet write-back failed', ['ids' => $ids, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 表に書く拠点（書かない案件は null）。
     * ⚠ 拠点が空の案件は東京あつかい（ecs-only と同じ）。
     * ⚠ 東北の案件は東京の表に書く（東北は東京の一部＝OfficeScope::groupOf・2026-12-21 小沼さん「東京の表にいれてほしい」）。
     *   日付も東京の「ECSが正」の日で見て、送り先も東京のGAS。
     */
    public static function officeFor(Project $p): ?string
    {
        return self::targetFor($p)[0] ?? null;
    }

    /**
     * [表に書く拠点, 書き方]（書かない案件は null）。
     *   ・ECSが正の日（東京は2/1）から先 … ecs（表をECSの値で書き直す）
     *   ・今日（日本時間・送るとき）から、その前の日まで … blanks（表の空いているマスだけ埋める・スタッフはECSが正）
     *   ・今日より前・キャンセル・巻き取られた案件・ECSが正の日が無い拠点（大阪・名古屋など） … 書かない
     */
    public static function targetFor(Project $p): ?array
    {
        if ($p->is_cancelled) {
            return null;
        }
        $office = OfficeScope::groupOf($p->office);
        $date = optional($p->start_date)->format('Y-m-d');
        $from = EcsMaster::from($office);
        if ($from === null || $date === null) {
            return null;
        }
        if (EcsMaster::applies($office, $date)) {
            $mode = self::MODE_ECS;
        } elseif (EcsMaster::staffOnly($office, $date)) {   // 今日〜ECSが正の前の日（取込の「スタッフは足すだけ」と同じ範囲）
            $mode = self::MODE_BLANKS;
        } else {
            return null;
        }
        // 他の拠点に巻き取られた案件は、相手の拠点が運営する＝この拠点の表に書く案件ではない。
        $takenOver = $p->shares()->where('kind', '巻き取り')->whereNotIn('office', OfficeScope::members($office))->exists();

        return $takenOver ? null : [$office, $mode];
    }

    /** GASへ送る1件ぶん。 */
    public static function itemFor(Project $p, string $office): array
    {
        $date = optional($p->start_date)->format('Y-m-d');
        $ym = substr((string) $date, 0, 7);
        $tab = (string) (SheetSync::where('office', $office)->where('period', $ym)->value('tab') ?? '');

        return [
            'id' => (string) $p->id,
            'date' => $date,
            'tab' => $tab !== '' ? $tab : str_replace('-', '', $ym),
            'fields' => PastProjectImportController::sheetFieldsFor($p),
            'members' => self::membersFor($p),
        ];
    }

    /**
     * その案件の日に入っている人（取り消した人・お試しスタッフは除く）。
     * role＝表のP列に書く役割コード。コードとして読めない役割の人は role を空で送る
     * （GASは「表にいれば残す・P列は触らない／いなければ足さない」＝表で別の役割に読み替わらないように）。
     *
     * @return list<array{name: string, role: string}>
     */
    public static function membersFor(Project $p): array
    {
        $date = optional($p->start_date)->format('Y-m-d');
        if ($date === null) {
            return [];
        }
        $rows = Assignment::with('staff:id,name')
            ->where('project_id', $p->id)
            ->whereDate('date', $date)
            ->where(fn ($q) => $q->where('status', '!=', 'キャンセル')->orWhereNull('status'))
            ->where('staff_id', '!=', TrialStaff::ID)
            ->orderBy('id')
            ->get(['id', 'staff_id', 'role']);

        $order = array_flip([AssignmentRole::D, AssignmentRole::SD, AssignmentRole::MC, AssignmentRole::OP,
            AssignmentRole::FC, AssignmentRole::CK, AssignmentRole::SP, AssignmentRole::RP]);
        $out = [];
        $seen = [];
        foreach ($rows as $a) {
            $name = PersonLookup::displayName((string) optional($a->staff)->name);
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $role = (string) $a->role;
            if (! AssignmentRole::isValid($role) || AssignmentRole::fromLabel($role) !== $role) {
                $role = '';
            }
            $out[] = ['name' => $name, 'role' => $role, 'o' => $order[$role] ?? 99];
        }
        usort($out, fn ($x, $y) => $x['o'] <=> $y['o']);

        return array_map(fn ($m) => ['name' => $m['name'], 'role' => $m['role']], $out);
    }

    /** 拠点のGASへ1回で送る。 */
    private function send(string $office, array $items, string $action = self::ACTION): void
    {
        $url = SheetDiffCheck::gasUrl($office);
        if ($url === '' || ! SheetDiffCheck::isGasUrl($url)) {
            return;
        }
        $ids = array_column($items, 'id');
        try {
            $res = Http::timeout(self::TIMEOUT)->asJson()->post($url, [
                'token' => (string) config('ecs.sheet_sync_token'),
                'action' => $action,
                'office' => $office,
                'items' => $items,
            ]);
        } catch (\Throwable $e) {
            Log::warning('sheet write-back: GASにつながらない', ['office' => $office, 'ids' => $ids, 'error' => $e->getMessage()]);

            return;
        }
        // ⚠ GASは断るときも 200 で返す（合言葉ちがい・まだ古いコード＝「知らない頼みです」）。中身の ok まで見る。
        $reply = $res->json();
        if (! $res->successful() || ! is_array($reply) || ($reply['ok'] ?? false) !== true) {
            Log::warning('sheet write-back: GASが受け付けなかった', [
                'office' => $office, 'ids' => $ids, 'status' => $res->status(),
                'message' => is_array($reply) ? ($reply['message'] ?? null) : null,
            ]);
        }
    }
}
