<?php

namespace App\Support;

use App\Models\Office;
use App\Models\Person;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * 拠点の「表示範囲」を決める共通部品（全拠点運用・設計書19.2(1)）。
 *
 * ルール：
 *  ・管理者・Administrator（manager/admin）＝全拠点を見られる。画面上のスイッチで拠点を選べる。
 *      選択なし＝全拠点（filter が null）。
 *  ・一般社員・スタッフ（employee/staff）＝自分の拠点だけ。スイッチは出さず、常に自拠点で固定。
 *
 * 現状は全員が東京なので、絞っても絞らなくても見える案件は同じ（＝実害なく仕組みだけ入る）。
 */
class OfficeScope
{
    /**
     * 拠点が未設定の人・案件を、どの拠点あつかいにするか（既定）。
     * これまで '東京' が3か所に直書きされていたので、正本をここ1つにする。
     * ※ 実データ投入時に people.office を埋め直すまでの保険。
     */
    public const DEFAULT_OFFICE = '東京';

    /**
     * 「全拠点」をURLに書くときの合言葉（2026-09-10 baba要望）。
     *
     * ⚠ 以前は「?office= が空＝全拠点」だったが、**画面をはじめて開いたときは自拠点で始める**
     *   ことにしたので、「何も指定していない（＝自拠点）」と「全拠点をわざわざ選んだ」を
     *   区別する必要が出た。空文字だと `array_filter` を通ったリンクで消えてしまい、
     *   月を動かしただけで全拠点→自拠点に戻ってしまうため、消えない文字にしてある。
     */
    public const ALL = 'all';

    /**
     * その拠点で見るときに、一緒に混ぜて見せる拠点（2026-12-18 小沼さん決定）。
     *
     * 東北は支部がなく、東京の一部。東北のスタッフさんがいるので名札（office＝東北）は残しているだけ。
     * → **「東京」でしぼったら、東北の案件・東北の人も一緒に出す**（アサイン表・案件一覧・ボード・名簿など）。
     *   「東北」でしぼれば、今まで通り東北だけ。データは書きかえない（戻すときはここを空にするだけ）。
     * ⚠ 集計（拠点ごとに数える画面）はここを通さない＝東京と東北は別の行のまま。
     */
    public const INCLUDES = ['東京' => ['東北']];

    /** その拠点でしぼるときに含める拠点名（自分＋INCLUDES）。例：東京 → [東京, 東北]。 */
    public static function members(string $office): array
    {
        return array_values(array_unique(array_merge([$office], self::INCLUDES[$office] ?? [])));
    }

    /** その拠点がまとめて見られる親の拠点（例：東北 → 東京）。どこにも含まれなければ自分。空は東京。 */
    public static function groupOf(?string $office): string
    {
        $office = trim((string) $office) ?: self::DEFAULT_OFFICE;
        foreach (self::INCLUDES as $parent => $kids) {
            if (in_array($office, $kids, true)) {
                return $parent;
            }
        }

        return $office;
    }

    /** 拠点 $view の画面に、拠点 $b のもの（案件・人）を出すか。空は東京あつかい。 */
    public static function covers(?string $view, ?string $owner): bool
    {
        $view = trim((string) $view) ?: self::DEFAULT_OFFICE;
        $owner = trim((string) $owner) ?: self::DEFAULT_OFFICE;

        return in_array($owner, self::members($view), true);
    }

    /** 管理者以上か（＝全拠点を見られる・スイッチを出す対象か）。 */
    public static function canSeeAll(): bool
    {
        $perm = Auth::user()->permission ?? 'staff';

        return in_array($perm, ['manager', 'admin'], true);
    }

    /** ログインしている人の拠点（未設定なら東京）。 */
    public static function mine(): string
    {
        return trim((string) (Auth::user()->office ?? '')) ?: self::DEFAULT_OFFICE;
    }

    /**
     * 絞り込んだ拠点（null＝全拠点）を、URLに載せる文字に直す。
     * リンクを作るときは必ずこれを通す（空文字にすると `array_filter` で消えるため）。
     */
    public static function param(?string $office): string
    {
        return $office === null ? self::ALL : $office;
    }

    /**
     * 実際に絞り込む拠点名を返す。null＝全拠点（絞らない）。
     *  ・管理者以上：スイッチで選んだ拠点（?office=）。
     *      **何も指定していないときは自分の拠点で始める**（2026-09-10 baba要望）。
     *      「全拠点」を見たいときは ?office=all を選ぶ。
     *  ・それ以外  ：自分の拠点で固定（未設定なら東京）。
     */
    public static function filter(Request $request): ?string
    {
        return self::fromValue($request->query('office'));
    }

    /**
     * 拠点の指定（'all'／拠点名／未指定）を、絞り込みに使う値に直す。null＝全拠点。
     *
     * ⚠ `filter()` はURLの `?office=` しか見ない。**フォームで送る（POST）ときは
     *   こちらに `$request->input('office')` を渡す**（下見と実行で拠点がズレるのを防ぐ）。
     */
    public static function fromValue(?string $value): ?string
    {
        if (self::canSeeAll()) {
            $sel = trim((string) $value);

            if ($sel === self::ALL) {
                return null;   // 全拠点をわざわざ選んだとき
            }

            if ($sel !== '') {
                return $sel;   // スイッチで選んだ拠点
            }

            return self::mine();   // 何も選んでいない＝自分の拠点で始める
        }

        return Auth::user()->office ?: self::DEFAULT_OFFICE;
    }

    /**
     * 見るだけなら社員も拠点を選べる画面用（アサイン表・2026-12-25 説明会「全員見れた方がいい」）。null＝全拠点。
     * ⚠ 直せるかどうかは別（ProjectAccess::canEdit）＝社員が直せるのは今までどおり自拠点の案件だけ。
     */
    public static function filterView(Request $request): ?string
    {
        if (self::canSeeAll() || ! self::canView()) {
            return self::filter($request);
        }
        $sel = trim((string) $request->query('office', ''));

        return $sel === self::ALL ? null : (in_array($sel, self::options(), true) ? $sel : self::mine());
    }

    /** 見るだけなら全拠点を選べる人か（社員以上）。 */
    public static function canView(): bool
    {
        return in_array(Auth::user()->permission ?? 'staff', ['employee', 'manager', 'admin'], true);
    }

    /**
     * 「必ずどこか1拠点」を返す（＝全拠点は無し）。
     *
     * 公開ボードのように、全拠点をまとめて操作すると事故になる画面で使う
     * （2026-08-21 baba：全拠点表示のまま一括公開すると、他拠点の未公開案件まで
     *  スタッフに出てしまう）。管理者以上はスイッチで拠点を選べるが「全拠点」は選べない。
     */
    public static function filterSingle(Request $request): string
    {
        if (self::canSeeAll()) {
            $sel = trim((string) $request->query('office', ''));
            if ($sel !== '' && in_array($sel, self::options(), true)) {
                return $sel;
            }
        }

        return trim((string) (Auth::user()->office ?? '')) ?: self::DEFAULT_OFFICE;
    }

    /**
     * スイッチのハイライト用に「今どこを見ているか」を返す（'all'＝全拠点）。管理者以上のみ意味を持つ。
     * ⚠ URLの値をそのまま返さない。何も指定していないときは自拠点で始めるので、
     *   filter() と同じ判断を通して「実際に見ている拠点」を返す（光る場所と中身をそろえる）。
     */
    public static function selected(Request $request): string
    {
        return self::param(self::filter($request));
    }

    /** スイッチに並べる拠点の選択肢（有効な拠点・並び順）。 */
    public static function options(): array
    {
        return Office::where('active', true)->orderBy('sort_order')->pluck('name')->all();
    }

    /**
     * 案件（projects）を拠点で絞る。$office が null なら何もしない（＝全拠点）。
     *
     * 「その拠点で登録された案件」＋「その拠点に共有（ヘルパ/巻き取り）された案件」を見せる。
     * ※ 同じ式を各画面にコピペすると片方だけ直して食い違うので、ここ1か所に置いて呼び出す。
     *
     * ⚠ **拠点が空の案件は「東京」あつかい**（人を絞る applyToPeople と同じ考え方）。
     *   2026-09-10 追加。はじめの表示が自拠点になったので、ここを手当てしないと
     *   **拠点を入れ忘れた案件がどの画面からも消えてしまう**（前は全拠点表示だったので見えていた）。
     */
    public static function applyToProjects($query, ?string $office)
    {
        return $query->when($office, fn ($q) => $q->where(function ($qq) use ($office) {
            $qq->whereIn('office', self::members($office));
            if ($office === self::DEFAULT_OFFICE) {
                $qq->orWhereNull('office')->orWhere('office', '');
            }
            $qq->orWhereHas('shares', fn ($s) => $s->whereIn('office', self::members($office)));
        }));
    }

    /**
     * その案件は「いま見ている拠点のボード」に属するか（2026-09-18）。
     *
     * ⚠ **applyToProjects（一覧に出す条件）と必ず同じ答えにすること。**
     *   2026-09-18 に事故になった：公開ボードの保存側だけ `$project->office !== $scope` と
     *   素の文字比べをしていたため、
     *     ・**拠点が空の案件**（一覧には東京として出る）
     *     ・**他拠点からヘルプ／巻き取りで来ている案件**（一覧には出る）
     *   が保存だけ黙って弾かれていた。画面は先に「公開中」に変えるので、
     *   **押せたのに、開き直すと非公開に戻る**という見え方になる（baba報告）。
     *
     * @param  string|null  $office  いま見ている拠点（null・空＝全拠点＝いつでも true）
     */
    public static function belongsTo(Project $project, ?string $office): bool
    {
        $scope = trim((string) $office);
        if ($scope === '') {
            return true;
        }

        // 拠点が空の案件は東京あつかい（名簿・案件・applyToProjects と同じ決まり）。
        // 東京で見ているときは東北の案件も東京の案件（INCLUDES）。
        if (self::covers($scope, $project->office)) {
            return true;
        }

        // その拠点に共有（ヘルプ／巻き取り）されている案件も、その拠点のボードに出る。
        return $project->shares()->whereIn('office', self::members($scope))->exists();
    }

    /**
     * 「その拠点が運営する案件」だけに絞る（2026-11-27 小沼さん・派遣一覧）。
     *
     * 運営拠点＝巻き取りがあれば巻き取った拠点、無ければ登録した拠点。
     *   ・東京の案件を名古屋が巻き取り → 名古屋にだけ出る（東京には出ない）
     *   ・ヘルプで人を出しているだけの案件 → 運営は変わらないので、登録した拠点にだけ出る
     *
     * ⚠ 使うのは**派遣一覧だけ**。applyToProjects（＝共有された案件も見せる）とは別もの。
     *   ほかの画面に広げるときは、先に小沼さんに確かめる。
     * ⚠ $office が null（全拠点）のときは何もしない。拠点が空の案件は東京あつかい。
     */
    public static function operatedBy($query, ?string $office)
    {
        return $query->when($office, fn ($q) => $q->where(function ($qq) use ($office) {
            // ① 自分の拠点で登録して、どこにも巻き取られていない案件
            $qq->where(function ($own) use ($office) {
                $own->where(function ($o) use ($office) {
                    $o->whereIn('office', self::members($office));
                    if ($office === self::DEFAULT_OFFICE) {
                        $o->orWhereNull('office')->orWhere('office', '');
                    }
                })->whereDoesntHave('shares', fn ($s) => $s->where('kind', '巻き取り')->whereNotIn('office', self::members($office)));
            });
            // ② 自分の拠点が巻き取った案件
            $qq->orWhereHas('shares', fn ($s) => $s->where('kind', '巻き取り')->whereIn('office', self::members($office)));
        }));
    }

    /**
     * 「ほかの拠点に巻き取られた案件」を、登録拠点の画面から外す（2026-09-16 baba要望）。
     *
     * 巻き取り＝その拠点が運営を引き取る、という意味（ヘルプ＝人だけ出す、とは違う）。
     * 引き取られた側は人を入れないので、**日別ボードに並んでいると邪魔になる**。
     *
     * ⚠ 使うのは**日別ボードとスタッフ公開ボードだけ**（2026-09-16 baba決定）。
     *   公開ボードも外す理由＝引き取られた案件を、登録拠点が自分のスタッフに
     *   募集として出してしまうのを防ぐため。
     *   案件一覧・集計・収支からは消さない。消すと
     *   ・巻き取りを「解除」する入口（案件一覧）にたどり着けなくなる
     *   ・登録拠点の売上・実績が画面から消える
     *   ⚠ ほかの画面にも広げたくなったら、必ず baba に確かめてから。
     *
     * ⚠ $office が null（全拠点）のときは何もしない＝全部見せる。
     *
     * しくみ：その案件に「自分の拠点**以外**への巻き取り」があるなら外す。
     *   ・巻き取った拠点から見ると、その行は自分あてなので外れない（＝ちゃんと出る）。
     *   ・ヘルプの行は見ない（ヘルプは運営が変わらないので、登録拠点にも出したまま）。
     */
    public static function hideTakenOver($query, ?string $office, bool $showWhenOriginHelps = false)
    {
        return $query->when($office, fn ($q) => $q->whereDoesntHave(
            'shares',
            function ($s) use ($office, $showWhenOriginHelps) {
                $s->where('kind', '巻き取り')->whereNotIn('office', self::members($office));
                // 「登録した拠点からも人を出す」印（2026-09-30 baba要望）が付いていて、いま見ているのが
                // 登録した拠点なら、外さない（＝日別ボードに出す）。⚠ 拠点が空の案件は東京あつかい。
                if ($showWhenOriginHelps) {
                    $s->where(fn ($w) => $w->where('origin_helps', false)->orWhereNull('origin_helps')
                        ->orWhereRaw(
                            "COALESCE(NULLIF(projects.office, ''), ?) NOT IN (".implode(',', array_fill(0, count(self::members($office)), '?')).')',
                            array_merge([self::DEFAULT_OFFICE], self::members($office))
                        ));
                }
            }
        ));
    }

    /**
     * 人（people＝社員・スタッフ）を拠点で絞る。$office が null なら何もしない（＝全拠点）。
     *
     * $keepIds ＝拠点が違っても必ず残す人（例：すでにその案件へアサインされている他拠点のヘルプ）。
     *   理由：D決め・アサイン画面の保存は「いま画面に出ている人で上書き」なので、
     *        候補から消えた人は保存した瞬間に担当を外されてしまう。それを防ぐための逃げ道。
     *
     * ⚠ people.office が空の人は「東京」扱いにする（OfficeScope::filter の既定と同じ考え方）。
     *   実データ投入時に拠点を埋め直すまでの保険。
     *
     * @param  array<int|string, string>  $keepIds
     */
    public static function applyToPeople($query, ?string $office, array $keepIds = [])
    {
        return $query->when($office, fn ($q) => $q->where(function ($qq) use ($office, $keepIds) {
            $qq->whereIn('office', self::members($office));
            if ($office === self::DEFAULT_OFFICE) {
                $qq->orWhereNull('office')->orWhere('office', '');
            }
            if ($keepIds) {
                $qq->orWhereIn('id', $keepIds);
            }
        }));
    }

    /**
     * その人は「いま見ている拠点」の人か（1人ずつ判定する版）。
     * ⚠ applyToPeople（一覧で絞る条件）と必ず同じ答えにすること＝拠点が空の人は東京あつかい。
     *
     * @param  string|null  $office  いま見ている拠点（null＝全拠点＝いつでも true）
     */
    public static function personIn(?Person $person, ?string $office): bool
    {
        if (! $office) {
            return true;
        }
        if (! $person) {
            return false;
        }
        // 東京で見ているときは東北の人も東京の人（INCLUDES）。空の人は東京あつかい。
        return self::covers($office, $person->office);
    }
}
