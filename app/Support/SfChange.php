<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectFinance;
use App\Models\SfInboxItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 「案件として登録」したあとにSFの商談（申込書をふくむ）が変わったら知らせ、OKを押したらECSの案件に反映する（2026-12-23 小沼さん）。
 *
 * 【流れ】
 *   1. SfPull が読んだ中身が登録したときと違えば、notice() が pending_payload にとっておく（案件はまだ変えない）。
 *   2. 担当営業のマイページと案件の編集画面に「SFで更新されました」と、変わった項目だけを出す（rows）。
 *   3. 人が選んで「OK」→ apply() が案件を直す。「ECSはこのまま」→ dismiss()。どちらも、同じ変更はもう出ない。
 *
 * 【決まり】
 *   ・SFから来る値の読み替えは SfOpportunityMap だけ（ここでは作らない）。
 *   ・商談と申込書の値が違うときは両方出して選んでもらう（登録のときは商談が優先のまま）。
 *   ・ECSで人が直した項目は、はじめは「今のまま」を選んでおく（手で直した内容を消さない）。
 *   ・SFで空になった項目は出さない（ECSの中身を空にしない）。拠点も変えない（見える人が変わってしまうため）。
 *   ・連日イベント：開催日は動かさず知らせるだけ。ほかの項目は、1日目と同じ値だった日だけ一緒に直す（日ごとに直した値を消さない）。
 *   ・お客様の申込書（時間・会場・人数）は、ECSが空欄の項目だけ自動で入れる。もう入っている項目は変えずに知らせる（2026-12-25 説明会・横山さん）。
 *   ・収支の売上は、SFから仮に入れたまま（人が確かめていない）ときだけ出す。
 */
final class SfChange
{
    /** 見比べる案件の項目（出す順）。 */
    private const FIELDS = ['yomi', 'start_date', 'event_start_time', 'event_end_time', 'start_time', 'end_time',
        'guest_count', 'team_count', 'required_count', 'location', 'content_names', 'client', 'agency', 'sales_owners',
        'scale', 'format', 'online_tool', 'lodging', 'note'];

    /** 申込書にもある項目。 */
    private const APPLY_FIELDS = ['guest_count', 'location', 'event_start_time', 'event_end_time'];

    /** 予備日・リハなど（本番でない日）にも一緒に当ててよい項目。時間・人数は日によって違うので入れない。 */
    private const COMMON_FIELDS = ['yomi', 'content_names', 'client', 'agency', 'sales_owners', 'scale'];

    private const REVENUE = 'revenue';

    public const KEEP = 'keep';

    /** 選べる元の名前。 */
    private const SOURCES = ['opp' => '商談', 'apply' => '申込書'];

    /**
     * SfPull から：登録ずみの商談の新しい中身を見比べて、知らせることがあればとっておく。
     *
     * @return bool 新しく知らせることができたか
     */
    public static function notice(SfInboxItem $item, array $payload, ?string $email): bool
    {
        if (! $item->project_id || ! Project::whereKey($item->project_id)->exists()) {
            return false;
        }
        if ($item->pending_payload == $payload) {
            return false;
        }
        $item->pending_payload = $payload;
        $filled = $item->payload == $payload ? [] : self::fillBlanks($item);
        $view = $item->payload == $payload ? null : self::view($item);
        if ($view === null && $filled !== []) {
            // 自動で入れて、ほかに知らせることが無い＝この中身は確認ずみ（あとで人が空に戻しても、同じ申込書でまた入れない）
            $item->update(['payload' => $payload, 'pending_payload' => null, 'changed_at' => null]);

            return false;
        }
        if ($view === null) {
            // 見せる違いが無い（関係ない項目だけ・SFで元に戻した）
            if (SfPull::isLost((array) $item->payload) && ! SfPull::isLost($payload)) {
                // 失注から前と同じ中身で戻った。控えを失注のままにすると、次の失注でキャンセルにならない（2026-12-24 小沼さん）
                $item->update(['payload' => $payload, 'pending_payload' => null, 'changed_at' => null]);
            } elseif ($item->getOriginal('pending_payload') !== null) {
                $item->update(['pending_payload' => null, 'changed_at' => null]);
            }

            return false;
        }
        $item->update(['pending_payload' => $payload, 'changed_at' => now(), 'owner_email' => $email ?? $item->owner_email]);

        return true;
    }

    /**
     * 申込書で新しく届いた値を、ECSが空欄の項目にだけ入れる。
     * ⚠ 商談にも違う値があるとき（どちらが正しいか人が選ぶ）・終わった案件・キャンセルの案件には入れない。
     *
     * @return list<string> 入れた項目
     */
    private static function fillBlanks(SfInboxItem $item): array
    {
        $project = Project::find($item->project_id);
        $view = $project && ! $project->is_cancelled ? self::view($item, $project) : null;
        $done = [];
        foreach ($view['rows'] ?? [] as $row) {
            $opt = count($row['options']) === 1 ? reset($row['options']) : null;   // 商談と申込書が同じ値なら1つにまとまっている
            if ($row['now'] !== '' || $opt === null || ! str_contains($opt['from'], self::SOURCES['apply']) || ! in_array($row['field'], self::APPLY_FIELDS, true)) {
                continue;
            }
            $done[$row['field']] = $opt['value'];
        }
        if ($done === []) {
            return [];
        }
        HistorySource::as('Salesforceの申込書（空欄だけ自動で入れた）', fn () => DB::transaction(function () use ($project, $done) {
            // 連日は、本番の日で同じく空欄の項目だけ一緒に入れる（apply() と同じ考え方）
            $days = Project::where('parent_project_id', $project->id)->get()->filter(fn (Project $d) => ($d->date_type ?: '本番') === '本番');
            foreach ($days->prepend($project) as $day) {
                foreach ($done as $field => $value) {
                    if (self::text($field, $day->{$field}) === '') {
                        self::put($day, $field, $value, []);
                    }
                }
                $day->save();
            }
        }));

        return array_keys($done);
    }

    /** この人に出してよいか（担当営業・ECSの営業担当・その案件を直せる人）。 */
    public static function canUse(SfInboxItem $item, Project $project, ?Person $me): bool
    {
        return $me !== null && $me->role !== 'staff' && (self::isMine($item, $project, $me) || ProjectAccess::canEdit($project, $me));
    }

    private static function isMine(SfInboxItem $item, Project $project, Person $me): bool
    {
        return SfInboxOwner::isOwner($item, $me)
            || in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);
    }

    /**
     * マイページに出す知らせ（自分が担当営業の案件・終わった案件は出さない）。
     *
     * @return list<array>
     */
    public static function listFor(?Person $me): array
    {
        if (! $me) {
            return [];
        }
        $out = [];
        foreach (SfInboxItem::where('status', SfInboxItem::REGISTERED)->whereNotNull('changed_at')->orderByDesc('changed_at')->get() as $item) {
            try {
                $project = Project::find($item->project_id);
                if ($project && self::isMine($item, $project, $me) && ($v = self::view($item, $project))) {
                    $out[] = $v;
                }
            } catch (\Throwable $e) {
                report($e);   // 1件の中身が壊れていても、画面は止めない
            }
        }

        return $out;
    }

    /** 案件の編集画面に出す知らせ（連日の2日目からは、1日目の商談の知らせ）。無ければ null。 */
    public static function forProject(?string $projectId, ?Person $me): ?array
    {
        $project = $projectId ? Project::find($projectId) : null;
        if (! $project) {
            return null;
        }
        $item = SfInboxItem::whereIn('project_id', array_filter([(string) $project->id, (string) $project->parent_project_id]))
            ->whereNotNull('changed_at')->first();
        $root = $item ? Project::find($item->project_id) : null;

        return $root && self::canUse($item, $root, $me) ? self::view($item, $root) : null;
    }

    /**
     * 画面に出す中身。知らせることが無ければ null。
     *
     * @return array{item:SfInboxItem, project:Project, name:string, at:string, rows:list<array>, notes:list<string>, token:string}|null
     */
    public static function view(SfInboxItem $item, ?Project $project = null): ?array
    {
        $project ??= Project::find($item->project_id);
        $new = $item->pending_payload;
        if (! $project || ! is_array($new) || $item->status !== SfInboxItem::REGISTERED) {
            return null;
        }
        $base = (array) $item->payload;
        $newDate = (string) (SfOpportunityMap::get($new, SfOpportunityMap::F_DATE) ?? '');
        if ($project->start_date && max($project->start_date->format('Y-m-d'), $newDate) < Carbon::today()->format('Y-m-d')) {
            return null;   // もう終わった案件
        }
        [$rows, $notes] = self::rows($project, self::values($base), self::values($new), SfPull::isLost($base));
        $rev = self::revenueRow($project, $base, $new);
        if ($rev) {
            $rows[] = $rev;
        }
        $d0 = (int) SfOpportunityMap::get($base, SfOpportunityMap::F_DAYS);
        $d1 = (int) SfOpportunityMap::get($new, SfOpportunityMap::F_DAYS);
        if ($d1 > 0 && max(1, $d0) !== $d1) {
            $notes[] = '開催日数が '.max(1, $d0).'日 → '.$d1.'日 に変わりました。日を足す・減らすのは、案件の編集画面の「連日イベント」でしてください。';
        }
        if ($rows === [] && $notes === []) {
            return null;
        }
        if ($project->is_cancelled) {
            $notes[] = 'この案件はECSでキャンセルになっています。実施に戻すときは、案件一覧の「↩ 実施に戻す」を押してください。';
        }

        return [
            'item' => $item,
            'project' => $project,
            'name' => ($project->start_date ? $project->start_date->format('n/j').' ' : '').ProjectContentName::of($project)
                .(trim((string) $project->client) !== '' ? '（'.ClientName::withSama((string) $project->client).'）' : ''),
            'at' => $item->changed_at ? $item->changed_at->format('n/j H:i') : '',
            'rows' => $rows,
            'notes' => $notes,
            // 見ている間にSFやECSが変わったら、見ていない値で上書きしないための印
            'token' => sha1(json_encode([$new, array_map(fn ($r) => [$r['field'], $r['now']], $rows)], JSON_UNESCAPED_UNICODE)),
        ];
    }

    /**
     * 選んだ値を案件に反映する。
     *
     * @param  array<string, string>  $choices  項目 => 'opp'／'apply'／'keep'
     * @return array{ok:bool, message:string}
     */
    public static function apply(SfInboxItem $item, Person $me, array $choices, string $token): array
    {
        $contentsChanged = false;
        $res = DB::transaction(function () use ($item, $choices, $token, &$contentsChanged) {
            $fresh = SfInboxItem::lockForUpdate()->find($item->id);
            $view = $fresh ? self::view($fresh) : null;
            if ($view === null) {
                return ['ok' => false, 'message' => 'この知らせは、もう確認ずみです。'];
            }
            if (! hash_equals($view['token'], $token)) {
                return ['ok' => false, 'message' => '見ている間に中身が変わりました。新しい内容を出したので、もう一度確かめてから押してください。'];
            }
            $project = $view['project'];
            $new = self::values((array) $fresh->pending_payload);
            $done = [];
            $days = Project::where('parent_project_id', $project->id)->get();
            foreach ($view['rows'] as $row) {
                $opt = $row['options'][(string) ($choices[$row['field']] ?? self::KEEP)] ?? null;
                if ($opt === null) {
                    continue;
                }
                $done[] = $row['label'];
                if ($row['field'] === self::REVENUE) {
                    ProjectFinance::where('project_id', $project->id)->where('revenue_source', ProjectFinance::SOURCE_SF)
                        ->first()?->update(['revenue' => $opt['value'], 'revenue_sf_amount' => (int) SfOpportunityMap::get((array) $fresh->pending_payload, SfOpportunityMap::F_AMOUNT)]);

                    continue;
                }
                $was = self::text($row['field'], $project->{$row['field']});
                foreach ($days as $day) {
                    $may = ($day->date_type ?: '本番') === '本番' || in_array($row['field'], self::COMMON_FIELDS, true);
                    if ($may && self::text($row['field'], $day->{$row['field']}) === $was) {
                        self::put($day, $row['field'], $opt['value'], $new['opp']);
                    }
                }
                self::put($project, $row['field'], $opt['value'], $new['opp']);
                $contentsChanged = $contentsChanged || $row['field'] === 'content_names';
            }
            $project->save();
            $days->each(fn (Project $d) => $d->isDirty() && $d->save());
            $fresh->update(['payload' => $fresh->pending_payload, 'pending_payload' => null, 'changed_at' => null]);

            $sub = $project->wasChanged('start_date') ? self::subDays($project) : '';

            return ['ok' => true, 'project' => $project, 'message' => $done === []
                ? 'ECSの案件は変えずに、確認ずみにしました。'
                : 'Salesforceの更新をECSの案件に反映しました（'.implode('・', $done).'）。'
                    .($sub !== '' ? ' '.$sub.'の日程は動かしていません。案件の編集画面で確かめてください。' : '')];
        });
        if ($res['ok'] && $contentsChanged) {
            // 編集画面でコンテンツを変えたときと同じ（フォルダを今のコンテンツの場所へ）。失敗しても反映は済んでいる。
            try {
                $res['message'] = trim($res['message'].' '.ProjectDriveFolder::relocate($me, $res['project']->fresh())['message']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        unset($res['project']);

        return $res;
    }

    // ===== 下まわり =====

    /** 商談と申込書それぞれの値（案件の列の形）。 @return array{opp:array, apply:array} */
    private static function values(array $payload): array
    {
        $key = strtok(SfOpportunityMap::F_APPLY_START, '.');
        $apply = is_array($payload[$key] ?? null) ? SfOpportunityMap::toProjectAttributes(SfOpportunityMap::preview([$key => $payload[$key]])) : [];
        unset($payload[$key]);
        $opp = SfOpportunityMap::toProjectAttributes(SfOpportunityMap::preview($payload));

        return ['opp' => $opp, 'apply' => array_intersect_key($apply, array_flip(self::APPLY_FIELDS))];
    }

    /** @return array{0: list<array>, 1: list<string>} 行・知らせだけの文 */
    private static function rows(Project $project, array $base, array $new, bool $fromLost = false): array
    {
        $rows = [];
        $notes = [];
        foreach (self::FIELDS as $f) {
            $now = self::text($f, $project->{$f});
            $was = [];       // 登録したとき（前に見たとき）のSFの値
            $options = [];
            $pick = null;    // SFで変わったほう（両方なら商談）
            foreach (self::SOURCES as $src => $srcName) {
                $was[] = $old = self::text($f, $base[$src][$f] ?? null);
                $v = $new[$src][$f] ?? null;
                $t = self::text($f, $v);
                if ($t === '' || $t === $now) {
                    continue;
                }
                if ($t !== $old) {
                    $pick ??= $src;
                }
                $same = array_key_first(array_filter($options, fn ($o) => $o['text'] === $t));
                if ($same !== null) {
                    $options[$same]['from'] .= '・'.$srcName;
                    $pick = $pick === $src ? $same : $pick;

                    continue;
                }
                $options[$src] = ['value' => $v, 'text' => $t, 'from' => $srcName];
            }
            if ($pick === null) {
                continue;
            }
            if ($f === 'start_date' && self::hasOtherDays($project)) {
                $notes[] = '開催日がSFで '.$options[$pick]['text'].' に変わりました（ECSは '.($now ?: '未定').'）。連日イベントなので、日程は案件の編集画面で直してください。';

                continue;
            }
            if ($f === 'start_date' && ($sub = self::subDays($project)) !== '') {
                $notes[] = $sub.'の日程は、開催日を変えても動きません。案件の編集画面で確かめてください。';
            }
            $touched = $now !== '' && ! in_array($now, $was, true);   // ECSで人が直した
            if ($f === 'yomi' && $fromLost) {
                $touched = false;   // 失注のあいだはSFのヨミが無いので、人が直したように見えるだけ
            }
            // 会場住所が今より短くなるだけのときは「今のまま」から（番地や階が消えないように・2026-12-24 小沼さん）
            $shorter = $f === 'location' && self::isPartOf($options[$pick]['text'], $now);
            if ($f === 'note' && $touched) {
                // 備考は、ECSで書き足した内容を消さないよう、下に足す
                foreach ($options as $k => $o) {
                    $options[$k]['value'] = rtrim((string) $project->note)."\n".$o['value'];
                    $options[$k]['from'] .= '・今の備考の下に足す';
                }
            }
            $rows[] = ['field' => $f, 'label' => $f === 'content_names' ? 'コンテンツ' : ProjectFieldLabels::label($f),
                'now' => $now, 'touched' => $touched, 'options' => $options, 'shorter' => $shorter,
                'default' => $touched || $shorter ? self::KEEP : $pick];
        }

        return [$rows, $notes];
    }

    /** 収支の売上（SFから仮に入れたままのときだけ）。 */
    private static function revenueRow(Project $project, array $base, array $new): ?array
    {
        $old = (int) SfOpportunityMap::get($base, SfOpportunityMap::F_AMOUNT);
        $amount = (int) SfOpportunityMap::get($new, SfOpportunityMap::F_AMOUNT);
        $fin = $amount > 0 && $amount !== $old ? ProjectFinance::where('project_id', $project->id)->first() : null;
        if (! $fin || $fin->revenue_source !== ProjectFinance::SOURCE_SF) {
            return null;
        }
        $value = intdiv($amount * 10, 11);   // 税込→税抜き（SfInboxRegister::prefillRevenue と同じ）
        if ((int) $fin->revenue === $value) {
            return null;
        }

        return ['field' => self::REVENUE, 'label' => '収支の売上（仮・税抜き）', 'now' => number_format((int) $fin->revenue).'円', 'touched' => false,
            'options' => ['opp' => ['value' => $value, 'text' => number_format($value).'円', 'from' => '商談']], 'default' => 'opp'];
    }

    /** 案件に値を入れる（一緒に動く列もそろえる）。 */
    private static function put(Project $p, string $field, mixed $value, array $opp): void
    {
        if ($field === 'content_names') {
            // 案件名を人が付け直していなければ、案件名もコンテンツに合わせる（登録のときと同じ。未定で登録した案件もここで名前が付く）
            if (in_array(trim((string) $p->project_name), ['', '（コンテンツ未定）', implode('・', (array) $p->content_names)], true)) {
                $p->project_name = $opp['project_name'];
            }
            $p->content_ids = $opp['content_ids'];
        }
        $p->{$field} = $value;
        match ($field) {
            'required_count' => $p->fill(['required_count_min' => null, 'count_tentative' => false]),
            'team_count' => $p->team_tentative = false,
            'event_start_time', 'event_end_time' => $p->event_time_tbd = false,
            default => null,
        };
    }

    /** ほかの日とまとまっている本番の案件か。 */
    private static function hasOtherDays(Project $p): bool
    {
        return $p->parent_project_id || Project::where('parent_project_id', $p->id)->where('date_type', '本番')->exists();
    }

    /** 一緒に登録した設営日・リハ日など（本番でない日）。例「前日設営（2/9）・リハ（2/8）」。無ければ ''。 */
    private static function subDays(Project $p): string
    {
        return Project::where('parent_project_id', $p->id)->whereNotNull('date_type')->whereNotIn('date_type', ['本番', ''])
            ->orderBy('start_date')->get()
            ->map(fn (Project $d) => $d->date_type.'（'.($d->start_date ? $d->start_date->format('n/j') : '日付未定').'）')->implode('・');
    }

    /** $short が $long の一部か（空白のちがいは気にしない）。 */
    private static function isPartOf(string $short, string $long): bool
    {
        [$s, $l] = [preg_replace('/\s+/u', '', $short), preg_replace('/\s+/u', '', $long)];

        return $s !== '' && $s !== $l && str_contains($l, $s);
    }

    /** 見比べる・画面に出す文字（空は ''）。 */
    private static function text(string $field, mixed $value): string
    {
        $s = ProjectFieldLabels::display($field, $value);
        if ($s === '（空）') {
            return '';
        }

        return preg_match('/\A(\d{1,2}):(\d{2})(?::\d{2})?\z/', $s, $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : $s;   // 9:00 と 09:00 は同じ
    }
}
