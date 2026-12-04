<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\ContentDifficulty;
use App\Models\Person;
use App\Models\ShiftPreference;
use App\Support\OfficeScope;
use App\Support\RookieDifficulty;
use App\Support\RookieExperienceSheet;
use App\Support\RookieFcPlan;
use App\Support\Rookies;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 新人ページ（/rookies・2026-10-09 baba要望）。
 * 見る・直す＝社員以上（新人が自分で直せるように・2026-10-09 baba決定）。門はルートの tier:employee。
 * ⚠ FCの案は**見るだけ**（ここからアサインは保存しない）。中身の正本＝App\Support\RookieFcPlan。
 */
class RookieController extends Controller
{
    public function index(Request $request)
    {
        $office = OfficeScope::filter($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->query('month').'-01')->startOfDay()
            : Carbon::today()->startOfMonth();

        $plan = RookieFcPlan::build($month, $office);

        return view('rookies', [
            'month' => $month,
            'office' => $office,
            'rookies' => $plan['rookies'],
            'picks' => $plan['picks'],
            'openCases' => $plan['openCases'],
            'busy' => $plan['busy'],
            // 新人のお休み（2026-10-17 baba「新入社員のところにもお休みが分かるように」）。
            // D決めと同じ＝出勤可能日の「NG」と「希望休」だけ（△は入れるかもしれないので休みにしない）。
            // 形： { "E-001": { "2026-10-06": true } }（日付で見るのJSのキーに合わせてゼロ埋め）
            'dayOff' => ShiftPreference::query()
                ->whereIn('staff_id', collect($plan['rookies'])->pluck('id')->all())
                ->whereIn('availability', ['NG', '希望休'])
                // ⚠ whereBetween(…, 月末)だと日時で入っている行は月末が落ちる＝翌月1日「より前」で切る。
                ->where('date', '>=', $month->toDateString())
                ->where('date', '<', $month->copy()->addMonth()->toDateString())
                ->get(['staff_id', 'date'])
                ->filter(fn (ShiftPreference $sp) => $sp->date)
                ->groupBy('staff_id')
                ->map(fn ($rows) => $rows->mapWithKeys(fn ($sp) => [$sp->date->toDateString() => true])),
            // 新人がDで入っている案件を日付順に（2026-10-13 baba「ディレクターの一覧を見たい」）。
            'dRows' => collect($plan['rookies'])
                ->flatMap(fn ($r) => collect($r['dCases'])->map(fn ($c) => $c + ['rookie' => $r['name'], 'rookieId' => $r['id']]))
                ->sortBy('date')->values(),
            'graduated' => Rookies::graduated($office),
            // FCの案で外した案件（新人ごと・2026-11-11）。画面の「外した案」の一覧と「戻す」に使う。
            'skipped' => self::skippedList(collect($plan['rookies'])->pluck('id')->all()),
            'others' => OfficeScope::applyToPeople(Person::employees()->where('active', true), $office)
                ->orderBy('id')->get(['id', 'name'])
                ->reject(fn ($p) => collect($plan['rookies'])->contains('id', $p->id))->values(),
            // OJT担当に選べる人＝在籍中の社員（拠点を問わない）。
            'employees' => Person::employees()->where('active', true)->orderBy('id')->get(['id', 'name']),
            // 月ごとの目標の表＝セールス版とイベプラ版（2026-10-13）。
            'targetSets' => [Rookies::SALES => Rookies::targets(Rookies::SALES), Rookies::EVENTPLAN => Rookies::targets(Rookies::EVENTPLAN)],
            // 並び＝種類（リアル→オンライン）→ 分類（シートで最初に出てきた順）→ 足した順。
            // 画面で足した行は、同じ分類のいちばん下に入る（2026-11-11 小沼さん）。
            'difficulties' => $diffs = self::orderedDifficulties(),
            'difficultyCategories' => $diffs->pluck('category')->filter()->unique()->values(),
            'contents' => Content::where('active', true)->orderBy('content_name')->get(['id', 'content_name']),
            'unlinked' => $plan['unlinked'],
            // 難易度表と経験の「全社員」表示（2026-12-04 小沼さん）。新人以外の在籍中の社員（この拠点）と、その経験の回数。
            'mxOthers' => $mxOthers = OfficeScope::applyToPeople(Person::employees()->where('active', true), $office)
                ->orderBy('id')->get(['id', 'name', 'rookie_overrides'])
                ->reject(fn ($p) => collect($plan['rookies'])->contains('id', $p->id))->values(),
            'mxOtherDone' => RookieFcPlan::doneMap($mxOthers, Carbon::today()->max($month)),
            'canEdit' => true,   // 社員以上ならだれでも直せる（この画面に来られるのは社員以上だけ）
        ]);
    }

    /** 卒業（out）／新人に入れる（in）／元に戻す（空＝自動）。 */
    public function setState(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'state' => ['nullable', 'in:in,out'],
        ]);
        $p = Person::findOrFail($data['id']);
        $p->rookie_state = $data['state'] ?? null;
        $p->save();

        return back()->with('ok', $p->name.'さんを'.match ($p->rookie_state) {
            Rookies::OUT => '卒業（独り立ち）にしました。',
            Rookies::IN => '新人に入れました。',
            default => '元に戻しました。',
        });
    }

    /** OJT担当とひとことメモ（2026-10-09 baba要望）。 */
    public function setOjt(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'ojt' => ['nullable', 'string', 'exists:people,id'],
            // セールスの新人だけ＝セールス側のOJT（2026-10-19 baba）。ojt はイベプラ側。
            'ojt_sales' => ['nullable', 'string', 'exists:people,id'],
            // チームリーダー（2026-10-13 baba）。
            'leader' => ['nullable', 'string', 'exists:people,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $p = Person::findOrFail($data['id']);
        $p->rookie_ojt_id = $data['ojt'] ?: null;
        if ($request->has('ojt_sales')) {
            $p->rookie_ojt_sales_id = $data['ojt_sales'] ?: null;
        }
        if ($request->has('leader')) {
            $p->rookie_leader_id = $data['leader'] ?: null;
        }
        $p->rookie_note = $data['note'] ?? null;
        $p->save();

        return back()->with('ok', $p->name.'さんのOJT担当・チームリーダー・メモを保存しました。');
    }

    /**
     * 新人の研修先（期間・2026-11-11 小沼さん「15日までは東京・16日以降は福岡みたいな場合は？」）。
     * 足す＝from・to・office／外す＝remove_from（その期間の開始日）。保存の形の正本＝Rookies::trainingPeriods。
     * 名簿の拠点は変えない＝ほかの画面には効かない。新人ページだけ、期間中は研修先の拠点にも出て、FCの案はその日にいる拠点で組む。
     */
    public function setTraining(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'remove_from' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['required_without:remove_from', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_without:remove_from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'office' => ['required_without:remove_from', 'nullable', 'string', 'in:'.implode(',', OfficeScope::options())],
        ]);
        $p = Person::findOrFail($data['id']);
        $periods = Rookies::trainingPeriods($p);
        if (! empty($data['remove_from'])) {
            $periods = array_values(array_filter($periods, fn ($t) => $t['from'] !== $data['remove_from']));
            $msg = $p->name.'さんの研修の期間を外しました。';
        } else {
            // 重なる期間は、新しく入れたほうで置きかえる（同じ日に2つの拠点にいないように）。
            $periods = array_values(array_filter($periods, fn ($t) => $t['to'] < $data['from'] || $t['from'] > $data['to']));
            $periods[] = ['from' => $data['from'], 'to' => $data['to'], 'office' => $data['office']];
            usort($periods, fn ($a, $b) => strcmp($a['from'], $b['from']));
            $msg = $p->name.'さんは '.Carbon::parse($data['from'])->format('n/j').'〜'.Carbon::parse($data['to'])->format('n/j')
                .' を'.$data['office'].'で研修にしました（その間は'.$data['office'].'の新人ページにも出て、FCの案は'.$data['office'].'のイベントで組みます）。';
        }
        $p->rookie_training = $periods ?: null;
        $p->save();

        return back()->with('ok', $msg);
    }

    /**
     * FCの案の「外す」（2026-11-11 小沼さん「微妙だったら外して別のが見たい」）。
     * この新人にはこの案件（連日のイベントは1日目）を出さない＝開き直すと別の案件を探す。undo=1 で戻す。
     */
    public function skipPick(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'project' => ['required', 'string', 'exists:projects,id'],
            'undo' => ['nullable', 'boolean'],
        ]);
        $p = Person::findOrFail($data['id']);
        $root = (string) \App\Support\ProjectSeries::rootId(\App\Models\Project::findOrFail($data['project']));
        $skips = array_values(array_unique(array_map('strval', (array) ($p->rookie_skips ?? []))));
        $skips = ! empty($data['undo'])
            ? array_values(array_diff($skips, [$root, $data['project']]))
            : array_values(array_unique(array_merge($skips, [$root])));
        $p->rookie_skips = $skips ?: null;
        $p->save();
        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('ok', ! empty($data['undo']) ? '外した案を戻しました。' : $p->name.'さんの案からこの案件を外しました（別の案件を探します）。');
    }

    /**
     * 新人のチャットワークID（2026-10-28 baba「入れられるようにしてほしい」）。
     * ⚠ 名簿の登録と同じ決まり（数字だけ・32文字まで）。空にすると消す。
     * ⚠ 社員名簿・スタッフ名簿の画面にはこの欄が無いので、新人ページから入れられるようにしている。
     */
    public function setChatwork(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'chatwork_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+$/'],
        ], [
            'chatwork_id.regex' => 'チャットワークIDは数字だけで入れてください。',
        ]);
        $p = Person::findOrFail($data['id']);
        $p->chatwork_id = trim((string) ($data['chatwork_id'] ?? '')) ?: null;
        $p->save();

        return back()->with('ok', $p->name.'さんのチャットワークIDを保存しました。');
    }

    /**
     * 参加したいイベント（2026-10-17 baba「希望を優先にアサインできるか候補を」）。
     * 受け取り：id＋wishes[]＝コンテンツ台帳のID（空＝希望なし）。台帳に無いIDは捨てる。
     */
    public function setWishes(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'wishes' => ['nullable', 'array'],
            // ⚠ 画面は「全部外した」を伝えるため空の wishes[] を必ず送る＝空は null になって届く（nullable が要る）。
            'wishes.*' => ['nullable', 'string'],
        ]);
        $ids = array_values(array_unique(array_filter($data['wishes'] ?? [])));
        $ids = Content::whereIn('id', $ids)->pluck('id')->map(fn ($x) => (string) $x)
            ->sortBy(fn ($x) => array_search($x, $ids, true))->values()->all();
        $p = Person::findOrFail($data['id']);
        $p->rookie_wishes = $ids ?: null;
        $p->save();

        return back()->with('ok', $p->name.'さんの参加したいイベントを保存しました。');
    }

    /**
     * 経験を手で直す（2026-10-09 baba「大型で受付だったから実は経験していない、みたいなことがある」）。
     * 受け取り：id＋ov[コンテンツID][fc|d]＝''（アサインから自動）／done（やった）／none（やっていない）。
     */
    public function setExp(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'exists:people,id'],
            'ov' => ['nullable', 'array'],
            'ov.*.fc' => ['nullable', 'in:done,none'],
            'ov.*.d' => ['nullable', 'in:done,none'],
        ]);
        $out = [];
        foreach (($data['ov'] ?? []) as $cid => $o) {
            $o = array_filter(['fc' => $o['fc'] ?? null, 'd' => $o['d'] ?? null]);
            if ($o) {
                $out[(string) $cid] = $o;
            }
        }
        $p = Person::findOrFail($data['id']);
        $p->rookie_overrides = $out ?: null;
        $p->save();

        return back()->with('ok', $p->name.'さんの経験を保存しました。');
    }

    public function setTargets(Request $request)
    {
        $kind = $request->input('kind') === Rookies::EVENTPLAN ? Rookies::EVENTPLAN : Rookies::SALES;
        Rookies::saveTargets((array) $request->input('t', []), $kind);

        return back()->with('ok', $kind.'新人の月ごとの目標を保存しました。');
    }

    /** 「コンテンツ難易度」CSVを取り込む（リアル／オンライン）。 */
    public function import(Request $request)
    {
        $request->validate([
            'kind' => ['required', 'in:'.RookieDifficulty::REAL.','.RookieDifficulty::ONLINE],
            'file' => ['required', 'file', 'max:2048'],
        ]);
        $r = RookieDifficulty::import((string) file_get_contents($request->file('file')->getRealPath()), $request->input('kind'));

        return back()->with('ok', $request->input('kind').'の難易度を'.$r['saved'].'件 取り込みました（台帳につながった '
            .$r['linked'].'件・まだつながっていない '.$r['unlinked'].'件）。');
    }

    /**
     * 「新人経験値」シートのCSVを取り込む（ECSより前の経験・2026-10-13 baba）。
     * チェックが入っているところだけ「やった」にする＝入れ直すと増えたぶんが足される。正本＝RookieExperienceSheet。
     */
    public function importExperience(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:4096']]);
        $r = RookieExperienceSheet::import((string) file_get_contents($request->file('file')->getRealPath()));

        $msg = $r['people'].'人ぶんを読み、経験の印を'.$r['marks'].'件 入れました。';
        if ($r['unknownPeople']) {
            $msg .= ' ⚠ 名簿で見つからない名前（入れていません）：'.implode('・', $r['unknownPeople']).'。';
        }
        if ($r['unlinked']) {
            $msg .= ' ⚠ 難易度表で台帳につながっていないコンテンツ（入れていません・つないでから入れ直してください）：'
                .implode('・', $r['unlinked']).'。';
        }

        return back()->with('ok', $msg);
    }

    /**
     * 難易度表に1行足す（2026-11-11 小沼さん「CSVじゃなくてそのページで追加削除できるように」）。
     * 台帳のコンテンツを選んで足す＝最初からつながっている。名前（sheet_name）は台帳の名前。
     * ⚠ 同じ種類・同じ名前の行がもうあれば足さない（CSVの入れ直しで上書きされる行と同じ決まり＝unique(kind, sheet_name)）。
     */
    public function addDifficulty(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:'.RookieDifficulty::REAL.','.RookieDifficulty::ONLINE],
            'content_id' => ['required', 'string', 'exists:contents,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'difficulty' => ['nullable', 'integer', 'between:1,4'],
            'need' => ['nullable', 'in:,must,recommend'],
            'one_of' => ['nullable', 'boolean'],
        ]);
        $name = (string) \App\Models\Content::whereKey($data['content_id'])->value('content_name');
        $dup = ContentDifficulty::where('kind', $data['kind'])
            ->where(fn ($q) => $q->where('sheet_name', $name)->orWhere('content_id', $data['content_id']))->exists();
        if ($dup) {
            return back()->with('ok', '⚠ '.$data['kind'].'の難易度表に「'.$name.'」はもうあります（足していません）。');
        }
        ContentDifficulty::create([
            'kind' => $data['kind'],
            'sheet_name' => $name,
            'category' => ($data['category'] ?? '') !== '' ? $data['category'] : null,
            'difficulty' => $data['difficulty'] ?? null,
            'must' => ($data['need'] ?? '') === 'must',
            'recommend' => ($data['need'] ?? '') === 'recommend',
            'one_of' => (bool) ($data['one_of'] ?? false),
            'content_id' => $data['content_id'],
        ]);

        return back()->with('ok', $data['kind'].'の難易度表に「'.$name.'」を足しました。');
    }

    /** 難易度表の行を1つ消す（2026-11-11 小沼さん）。新人の経験の記録は消えない（経験はコンテンツにつけてある）。 */
    public function deleteDifficulty(Request $request)
    {
        $data = $request->validate(['id' => ['required', 'integer', 'exists:content_difficulties,id']]);
        $d = ContentDifficulty::findOrFail($data['id']);
        $d->delete();

        return back()->with('ok', $d->kind.'の難易度表から「'.$d->sheet_name.'」を消しました。');
    }

    /** 外した案の一覧（新人ID・名前・案件ID・案件名・日付）。これからの案件だけ。 */
    private static function skippedList(array $ids): array
    {
        $out = [];
        foreach (Person::whereIn('id', $ids)->whereNotNull('rookie_skips')->get(['id', 'name', 'rookie_skips']) as $p) {
            $pids = array_map('strval', (array) $p->rookie_skips);
            foreach (\App\Models\Project::whereIn('id', $pids)->where('start_date', '>=', Carbon::today()->toDateString())->orderBy('start_date')->get() as $pr) {
                $out[] = ['rookieId' => $p->id, 'rookie' => $p->name, 'projectId' => $pr->id,
                    'name' => (string) ($pr->project_name ?? $pr->id), 'date' => optional($pr->start_date)->format('n/j')];
            }
        }

        return $out;
    }

    /** 難易度表の並び（種類→分類の最初の行の順→id）。同じ分類の行がまとまり、足した行はその分類の最後に来る。 */
    public static function orderedDifficulties()
    {
        $all = ContentDifficulty::orderBy('kind', 'desc')->orderBy('id')->get();
        $first = [];
        foreach ($all as $d) {
            $first[$d->kind.'|'.($d->category ?? '')] ??= $d->id;
        }

        return $all->sortBy([
            fn ($a, $b) => strcmp($b->kind, $a->kind),
            fn ($a, $b) => $first[$a->kind.'|'.($a->category ?? '')] <=> $first[$b->kind.'|'.($b->category ?? '')],
            fn ($a, $b) => $a->id <=> $b->id,
        ])->values();
    }

    /** 難易度の行を台帳のコンテンツにつなぐ（空＝外す）。 */
    public function link(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:content_difficulties,id'],
            'content_id' => ['nullable', 'string', 'exists:contents,id'],
        ]);
        ContentDifficulty::whereKey($data['id'])->update(['content_id' => $data['content_id'] ?: null]);
        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);   // 画面はその場で保存する（読み込み直さない・2026-10-09）
        }

        return back()->with('ok', 'コンテンツをつなぎました。');
    }
}
