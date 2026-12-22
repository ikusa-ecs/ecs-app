<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\ContentRoleRequirement;
use App\Models\Office;
use App\Support\AssignmentRole;
use App\Support\ContentCleanup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * マスタ管理（/masters）。設定画面の「管理する」から開く。
 *
 * ・コンテンツ（contents）… 追加・編集・削除できる
 * ・拠点（offices）        … 追加・編集・削除できる
 * ・ポジション（役割）      … 一覧表示のみ。役割コードはシステムの土台（正本 AssignmentRole）
 *                            のため、画面からは変更しない（追加・変更は開発対応）。
 */
class MasterController extends Controller
{
    public function index(Request $request)
    {
        // 並びは「並び順（▲▼で決めたもの）→ ID」。拠点と同じ考え方。
        $contents = Content::orderBy('sort_order')->orderBy('id')->get();

        // 「拠点ごとの選択肢」で編集中の拠点。
        // ⚠ 2026-09-10 baba要望＝**はじめは自分の拠点**（以前は拠点マスタの先頭＝いつも東京だった）。
        //   自分の拠点が拠点マスタに無いときだけ、先頭の拠点にする。
        $offices = \App\Support\OfficeScope::options();
        $optionOffice = (string) $request->query('office', '');
        if (! in_array($optionOffice, $offices, true)) {
            $mine = \App\Support\OfficeScope::mine();
            $optionOffice = in_array($mine, $offices, true)
                ? $mine
                : ($offices[0] ?? \App\Support\OfficeScope::DEFAULT_OFFICE);
        }
        $optionTexts = [];
        foreach (array_keys(\App\Support\OfficeOptions::KINDS) as $kind) {
            $optionTexts[$kind] = \App\Support\OfficeOptions::text($optionOffice, $kind);
        }

        return view('masters', [
            'contents' => $contents,
            // 種類（リアル／オンライン）→分類（スプシの分類）ごとにまとめて並べる（2026-11-11 小沼さん）。正本＝ContentGenre
            'contentGroups' => \App\Support\ContentGenre::group($contents),
            'genreOptions' => \App\Support\ContentGenre::genreOptions(),
            'offices' => Office::orderBy('sort_order')->orderBy('id')->get(),
            // 役割は正本のコード→ラベル。編集不可（表示のみ）。
            'positions' => AssignmentRole::LABELS,
            // 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）。
            // どの拠点を編集中かは ?office= で切り替える（既定＝拠点マスタの先頭）。
            'optionOffices' => \App\Support\OfficeScope::options(),
            'optionOffice'  => $optionOffice,
            'optionKinds'   => \App\Support\OfficeOptions::KINDS,
            'optionTexts'   => $optionTexts,
            // コンテンツごとの必要人数の合計（規模別）。一覧で「今何人で登録されているか」が
            // すぐ分かるように渡す（毎回「必要人数」画面を開かなくてよいように・2026-08-21 baba）。
            'reqTotals' => $this->requirementTotals(),
            // コンテンツごとの「使われている案件の件数」（2026-08-31 baba要望）。
            // まとめて削除で、使われているものを選べないようにするために使う。
            'usedCounts' => $this->contentUsageCounts(),
            // まとめて削除を出すか＝Administrator のみ（1件ずつの削除と同じ線引き）。
            'canDelete' => optional(Auth::user())->permission === 'admin',
            // コンテンツID => つながっているSFの商品（商品名・18桁の番号）の一覧（2026-11-20 小沼さん）。
            // 一覧の行の「▼」で開いたときだけ見せる。行ごとに引くと件数ぶんDBを読むので、ここで1回にまとめて引く。
            // 「つながっている」＝扱いが「コンテンツ」で content_id が入っているもの（無視・未対応は出さない）。
            'sfProductsByContent' => \App\Models\SfProduct::query()
                ->where('handling', \App\Models\SfProduct::CONTENT)
                ->whereNotNull('content_id')
                ->orderBy('name')
                ->get(['content_id', 'name', 'sf_product_id'])
                ->groupBy('content_id'),
        ]);
    }

    /**
     * コンテンツID => それを使っている案件の件数。
     *
     * ⚠ projects.content_ids は JSON の配列なので、SQLでは環境ごとに書き方が変わる
     *   （SQLite と MySQL で違う）。件数は多くないので、PHP側で数えて食い違いを無くす。
     *
     * @return array<string,int>
     */
    private function contentUsageCounts(): array
    {
        $counts = [];
        foreach (\App\Models\Project::pluck('content_ids') as $ids) {
            foreach (array_unique((array) $ids) as $id) {
                if (is_string($id) && $id !== '') {
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    /**
     * チェックしたコンテンツをまとめて削除する（Administrator のみ・2026-08-31 baba要望）。
     *
     * 【なぜ要るか】案件CSVの取込は、台帳に無いコンテンツ名を見つけると台帳に足す
     * （`ProjectController::resolveContentIds`）。書き方がゆれた名前や一度きりの名前が
     * どんどん増えるので、1件ずつ消していられない。
     *
     * ⚠ **案件で使われているコンテンツは消さない。** 消すと、その案件が指しているIDの
     *   行方が分からなくなり、案件のコンテンツ名が出なくなる。数えたうえで、はっきり断る。
     */
    public function contentBulkDestroy(Request $request)
    {
        $ids = array_values(array_filter((array) $request->input('del', []), 'is_string'));

        if ($ids === []) {
            return redirect('/masters#contents')->with('status', '削除するコンテンツが選ばれていませんでした。');
        }

        $used = $this->contentUsageCounts();
        $deleted = [];
        $refused = [];

        foreach ($ids as $id) {
            $content = Content::find($id);
            if (! $content) {
                continue;
            }
            if (($used[$id] ?? 0) > 0) {
                $refused[] = $content->content_name.'（案件'.$used[$id].'件で使用中）';
                continue;
            }
            $name = $content->content_name;
            $content->delete();
            // 必要人数の設定も一緒に消す（孤立データを残さない＝1件ずつの削除と同じ）。
            ContentRoleRequirement::where('content_id', $id)->delete();
            $deleted[] = $name;
        }

        $msg = count($deleted).'件のコンテンツを削除しました。';
        if ($refused) {
            $msg .= ' 使われているため削除しなかったもの：'.implode('／', $refused);
        }

        return redirect('/masters#contents')->with('status', $msg);
    }

    /**
     * 取込で増えてしまったコンテンツの片づけ（2026-09-29 baba「コンテンツは量産しないでほしい」）。
     * 候補を出すだけ。つなぎ直して消すのは人が選んで押したものだけ。正本＝App\Support\ContentCleanup。
     */
    public function contentCleanup()
    {
        return view('content_cleanup', ['candidates' => ContentCleanup::candidates()]);
    }

    /** コンテンツ台帳の整理（2026-10-09 baba確認済みの案を一気に直す）。正本＝App\Support\ContentReorg。 */
    public function contentReorg()
    {
        $all = \App\Support\ContentReorg::preview();
        // もう終わった行（足してある・台帳から消えた）は並べない＝残っている行だけ見せる（2026-11-18 小沼さん）。
        // 見せないだけで、実行（apply）の中身は変えていない。
        $rows = array_values(array_filter($all, fn ($r) => ! \App\Support\ContentReorg::isFinished($r)));

        return view('content_reorg', [
            'rows' => $rows,
            'okCount' => count(array_filter($rows, fn ($r) => $r['ok'])),
            'finishedCount' => count($all) - count($rows),
        ]);
    }

    /** 単発にする（台帳から消して、使っている案件には名前だけ残す・2026-10-09 baba要望）。 */
    public function contentOneoff(string $id)
    {
        $r = \App\Support\ContentReorg::toOneoff($id);

        return redirect('/masters#contents')->with('status', $r['message']);
    }

    public function contentReorgApply()
    {
        $r = \App\Support\ContentReorg::apply();

        return redirect('/masters/content-reorg')->with('status',
            "{$r['done']}件を直しました（案件{$r['projects']}件をつなぎ直しました）。止めたもの {$r['skipped']}件。");
    }

    public function contentCleanupApply(Request $request)
    {
        $ids = array_values(array_filter((array) $request->input('ids', []), 'is_string'));
        if ($ids === []) {
            return redirect('/masters/content-cleanup')->with('status', '片づけるコンテンツが選ばれていませんでした。');
        }

        $r = ContentCleanup::apply($ids);

        return redirect('/masters/content-cleanup')->with('status',
            count($r['done']).'件のコンテンツを片づけました（案件'.$r['projects'].'件をつなぎ直しました）'
            .($r['done'] ? '：'.implode('／', $r['done']) : '').'。');
    }

    /**
     * コンテンツID => ['小型'=>人数, '中型'=>人数, '大型'=>人数] の合計。
     * 設定が1件も無いコンテンツはキーごと入らない（画面では「未設定」と出す）。
     */
    private function requirementTotals(): array
    {
        $totals = [];
        foreach (ContentRoleRequirement::all() as $r) {
            $totals[$r->content_id][$r->scale] = ($totals[$r->content_id][$r->scale] ?? 0) + (int) $r->count;
        }

        return $totals;
    }

    // ── コンテンツ ──────────────────────────────────────────

    public function contentStore(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'string'],
            'content_name' => ['required', 'string', 'max:100'],
            // 略称（2026-08-27 baba要望）。カレンダーの予定名などで正式名のかわりに使う。
            // ⚠ 空でよい＝空のときは正式名を使う。
            'short_name' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', 'in:,リアル,オンライン'],
            'genre' => ['nullable', 'string', 'max:100'],
            'sheets_per_team' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $content = ($data['id'] ?? null)
            ? Content::find($data['id'])
            : new Content(['id' => $this->nextContentId()]);

        if (! $content) {
            return back()->with('status', 'コンテンツが見つかりませんでした。');
        }

        $content->content_name = $data['content_name'];
        $content->short_name = trim((string) ($data['short_name'] ?? '')) ?: null;
        if ($request->has('category')) {
            $content->category = $data['category'] ?? null;
        }
        $content->kind = ($data['kind'] ?? '') !== '' ? $data['kind'] : null;
        $content->genre = trim((string) ($data['genre'] ?? '')) ?: null;
        $content->is_physical = $request->boolean('is_physical');
        $content->needs_paper = $request->boolean('needs_paper');
        $content->sheets_per_team = max(1, (int) ($data['sheets_per_team'] ?? 1));
        $content->active = $request->boolean('active');
        // 新規は末尾に足す（拠点と同じ）。並べ替えたいときは▲▼で動かす。
        if (! $content->exists) {
            $content->sort_order = (int) (Content::max('sort_order') ?? 0) + 10;
        }
        $isNew = ! $content->exists;
        $content->save();

        // 新しく足したときは、コンテンツの表にも行を足してつなぐ（2026-12-22 小沼さん）。正本＝App\Support\DriveTableRow
        $note = '';
        if ($isNew) {
            $urls = [];
            foreach (array_slice(\App\Support\DriveTableRow::COLS, 2) as $i => $col) {
                $urls[$col] = mb_substr(trim((string) $request->input('drive_urls.'.$i, '')), 0, 500);
            }
            $note = ' '.\App\Support\DriveTableRow::addFor(Auth::user(), $content, $urls);
        }

        return redirect('/masters#contents')
            ->with('status', 'コンテンツを保存しました：' . $content->content_name . $note);
    }

    /** コンテンツを一括保存（既存の全行をまとめて更新）。物品(is_physical)は触らない＝画面から廃止。 */
    public function contentBulkStore(Request $request)
    {
        $n = $this->saveContentRows($request);

        return redirect('/masters#contents')->with('status', "コンテンツを{$n}件まとめて保存しました。");
    }

    /** 画面の各行（名前・分類・紙・枚数・有効）を保存する。保存できた件数を返す。 */
    private function saveContentRows(Request $request): int
    {
        $rows = $request->input('rows', []);
        $n = 0;
        foreach ($rows as $id => $vals) {
            $content = Content::find($id);
            if (! $content) {
                continue;
            }
            $content->content_name = trim($vals['content_name'] ?? $content->content_name) ?: $content->content_name;
            // 略称は空にできる（空＝正式名を使う）ので、送られてきたら空でもそのまま保存する。
            if (array_key_exists('short_name', $vals)) {
                $content->short_name = trim((string) $vals['short_name']) ?: null;
            }
            // 盛り上げ系・真面目系の「分類」は画面から外した（2026-11-11）＝送られてきたときだけ直す（消さない）。
            if (array_key_exists('category', $vals)) {
                $content->category = $vals['category'];
            }
            // 種類・分類（スプシの分類・2026-11-11 小沼さん）。
            if (array_key_exists('kind', $vals)) {
                $content->kind = in_array($vals['kind'], \App\Support\ContentGenre::KINDS, true) ? $vals['kind'] : null;
            }
            if (array_key_exists('genre', $vals)) {
                $content->genre = trim((string) $vals['genre']) ?: null;
            }
            $content->needs_paper = ! empty($vals['needs_paper']);
            $content->sheets_per_team = max(1, (int) ($vals['sheets_per_team'] ?? 1));
            $content->active = ! empty($vals['active']);
            $content->save();
            $n++;
        }

        return $n;
    }

    /** コンテンツの並び順を1つ上下に入れ替える（編集中の内容も先に保存する）。拠点と同じ作り。 */
    public function contentMove(Request $request, string $id, string $dir)
    {
        $this->saveContentRows($request);   // 編集中の内容を先に保存

        // 動かすのは同じ種類・分類のまとまりの中だけ（画面はまとまりごとに並べているため・2026-11-11）。
        $me = Content::find($id);
        $ordered = Content::orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($c) => !$me || ($c->kind === $me->kind && ($c->kind === null || $c->genre === $me->genre)))->values();
        $pos = $ordered->search(fn ($c) => $c->id === $id);
        if ($pos !== false) {
            $swapWith = $dir === 'up' ? $pos - 1 : $pos + 1;
            if ($swapWith >= 0 && $swapWith < $ordered->count()) {
                $a = $ordered[$pos];
                $b = $ordered[$swapWith];
                [$a->sort_order, $b->sort_order] = [$b->sort_order, $a->sort_order];
                $a->save();
                $b->save();
            }
        }

        return redirect('/masters#contents');
    }

    public function contentDestroy(string $id)
    {
        $content = Content::find($id);
        if ($content) {
            $content->delete();
            // 必要人数の設定も一緒に消す（孤立データを残さない）。
            ContentRoleRequirement::where('content_id', $id)->delete();
        }

        return redirect('/masters#contents')->with('status', 'コンテンツを削除しました。');
    }

    /** コンテンツ別・規模別の必要ポジション人数の一覧（規模×ポジションのグリッド）。 */
    public const REQ_SCALES = ['小型', '中型', '大型'];

    public function contentReqs(string $id)
    {
        $content = Content::find($id);
        if (! $content) {
            return redirect('/masters#contents')->with('status', 'コンテンツが見つかりませんでした。');
        }

        // 既存の設定を「規模|ポジション => 人数」に。
        $saved = ContentRoleRequirement::where('content_id', $id)
            ->get()
            ->mapWithKeys(fn ($r) => [$r->scale . '|' . $r->position => $r->count])
            ->all();

        return view('content_requirements', [
            'content' => $content,
            'scales' => self::REQ_SCALES,
            'positions' => AssignmentRole::positionLabels(),   // コード => ラベル
            'saved' => $saved,
        ]);
    }

    public function contentReqsSave(Request $request, string $id)
    {
        $content = Content::find($id);
        if (! $content) {
            return redirect('/masters#contents')->with('status', 'コンテンツが見つかりませんでした。');
        }

        // req[規模][ポジション] = 人数。0（または空）は保存せず、既存があれば消す。
        $req = $request->input('req', []);
        foreach (self::REQ_SCALES as $scale) {
            foreach (array_keys(AssignmentRole::positionLabels()) as $pos) {
                $count = (int) ($req[$scale][$pos] ?? 0);
                if ($count > 0) {
                    ContentRoleRequirement::updateOrCreate(
                        ['content_id' => $id, 'scale' => $scale, 'position' => $pos],
                        ['count' => $count]
                    );
                } else {
                    ContentRoleRequirement::where('content_id', $id)
                        ->where('scale', $scale)->where('position', $pos)->delete();
                }
            }
        }

        return redirect('/masters/contents/' . $id . '/requirements')
            ->with('status', '「' . $content->content_name . '」の必要人数を保存しました。');
    }

    /** 次のコンテンツID（CT-001 形式）。 */
    private function nextContentId(): string
    {
        // 生SQL（CAST ... AS INTEGER）は SQLite専用で MySQL では構文エラーになるため、
        // DBに依存しないよう ID一覧をPHP側で数値化して最大＋1を求める。
        $max = Content::where('id', 'like', 'CT-%')
            ->pluck('id')
            ->map(fn ($id) => (int) substr($id, 3))
            ->max();
        $n = ($max ?? 0) + 1;

        return 'CT-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * 拠点ごとの選択肢を保存する（2026-08-21 baba）。
     * 1行1項目のテキストで受け取る＝非エンジニアでも書き足し・削除がしやすいため。
     * 既定（App\Support\OfficeOptions::DEFAULTS）と同じ内容なら「設定なし」に戻る。
     */
    public function officeOptionsSave(Request $request)
    {
        $offices = \App\Support\OfficeScope::options();

        $data = $request->validate([
            'office' => ['required', 'string', Rule::in($offices)],
        ]);

        foreach (array_keys(\App\Support\OfficeOptions::KINDS) as $kind) {
            \App\Support\OfficeOptions::put(
                $data['office'],
                $kind,
                (string) $request->input('kinds.' . $kind, '')
            );
        }

        // 2026-12-21 から画面は共通設定（上の拠点の切り替えで変わる）。保存したら共通設定のその拠点へ戻す。
        return redirect('/settings?office=' . urlencode($data['office']) . '#office-options')
            ->with('office_options_status', $data['office'] . 'の選択肢を保存しました。');
    }

    // ── 拠点（事務所）──────────────────────────────────────

    /** 拠点を新規追加（並び順は末尾に自動採番）。 */
    public function officeStore(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
        ]);

        $office = new Office();
        $office->name = $data['name'];
        $office->sort_order = (int) (Office::max('sort_order') ?? 0) + 10;   // 末尾に足す
        $office->active = $request->boolean('active');
        $office->save();

        return redirect('/masters#offices')
            ->with('status', '拠点を追加しました：' . $office->name);
    }

    /** 拠点を一括保存（名前・有効をまとめて更新）。並び順は上下ボタンで管理。 */
    public function officeBulkStore(Request $request)
    {
        $n = $this->saveOfficeRows($request);

        return redirect('/masters#offices')->with('status', "拠点を{$n}件まとめて保存しました。");
    }

    /** 拠点の並び順を1つ上下に入れ替える（編集中の名前・有効も先に保存する）。 */
    public function officeMove(Request $request, int $id, string $dir)
    {
        $this->saveOfficeRows($request);   // 編集中の内容を先に保存

        $ordered = Office::orderBy('sort_order')->orderBy('id')->get();
        $pos = $ordered->search(fn ($o) => $o->id === $id);
        if ($pos !== false) {
            $swapWith = $dir === 'up' ? $pos - 1 : $pos + 1;
            if ($swapWith >= 0 && $swapWith < $ordered->count()) {
                $a = $ordered[$pos];
                $b = $ordered[$swapWith];
                [$a->sort_order, $b->sort_order] = [$b->sort_order, $a->sort_order];
                $a->save();
                $b->save();
            }
        }

        return redirect('/masters#offices');
    }

    public function officeDestroy(int $id)
    {
        $office = Office::find($id);
        if ($office) {
            $office->delete();
        }

        return redirect('/masters#offices')->with('status', '拠点を削除しました。');
    }

    /** 一括フォームの拠点行（名前・有効）を保存。保存件数を返す。 */
    private function saveOfficeRows(Request $request): int
    {
        $rows = $request->input('rows', []);
        $n = 0;
        foreach ($rows as $id => $vals) {
            $office = Office::find($id);
            if (! $office) {
                continue;
            }
            $name = trim($vals['name'] ?? '');
            if ($name !== '') {
                $office->name = $name;
            }
            $office->active = ! empty($vals['active']);
            $office->save();
            $n++;
        }

        return $n;
    }
}
