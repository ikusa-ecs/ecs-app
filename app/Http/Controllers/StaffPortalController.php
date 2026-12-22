<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Assignment;
use App\Models\Content;
use App\Models\Project;
use App\Models\ShiftPreference;
use App\Models\StaffRoleEligibility;
use App\Support\StaffProjectNews;
use App\Support\ActiveBonus;
use App\Support\AssignmentRole;
use App\Support\DispatchRows;
use App\Support\StaffOfficeReach;
use App\Support\OfficeScope;
use App\Support\OfficeSettings;
use App\Support\ProjectSeries;
use App\Support\ProfileOptions;
use App\Support\ProjectContentName;
use App\Support\ProjectFormats;
use App\Support\RecruitStatus;
use App\Support\StaffDayEventCount;
use App\Support\StaffExtra;
use App\Support\DateChange;
use App\Support\RepeatHistory;
use App\Support\StaffLinks;
use App\Support\TestAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * スタッフ側ポータル（/staff-portal）。
 *
 * 「確定アサイン」タブと、稼働希望カレンダーの「イベント（確定）」表示を
 * DB の projects テーブルから作る。これまではブラウザの localStorage
 * （ecs_publish_<id>）を見ていたため、公開の状態が同じブラウザの中でしか
 * 共有されなかった。ここでは公開の「背骨」である staff_published 列を読み、
 * 担当が公開ボード（/assign-publish）で公開ONにした案件だけをスタッフに見せる。
 *
 * ※ 募集中タブ（エントリー）は応募フロー側の話なので、ここでは触らない
 *   （画面側は従来どおり cases.js を読む）。ここで渡すのは「公開済み案件」だけ。
 */
class StaffPortalController extends Controller
{
    /**
     * 募集人数が未定（空欄・0）のときにスタッフ画面へ見せる既定の人数。
     * 人数はセールスが案件登録で入れるのが正しいが、未定のまま公開されても
     * 「満員＝エントリーできない」にならないようにするための保険（2026-08-20 baba 指示）。
     *
     * ⚠ 数の正本は App\Support\RecruitStatus。社員側の画面（日別ボード）も同じ数で
     *   「締切／募集中」を判定するので、ここに別の数を書かないこと（2026-08-28）。
     */
    private const DEFAULT_NEED = RecruitStatus::DEFAULT_NEED;

    /**
     * 「終わった案件」をさかのぼって見せる日数（2026-09-07）。
     * 400日＝13か月ぶん。月末に前年同月ぶんの請求を作り直すことがあるので、1年ちょうどでは足りない。
     * ⚠ ここを無制限にすると、何年も続けたときに画面が重くなる。増やすならこの1か所だけ直す。
     */
    private const PAST_DAYS = 400;

    public function index()
    {
        $today = Carbon::today();

        // ログイン本人（people名簿の1行）。本人の確定アサインだけを見せるために使う。
        $me = Auth::user();

        // 本人の「確定」アサインだけを引く（仮＝まだ調整中はスタッフに見せない）。
        // ⚠ ここを status!='キャンセル' にすると「仮」も本人の確定アサインとして出てしまう。
        //   画面の説明文（調整中のものは出ません）と食い違うので、必ず '確定' で絞る。
        // 1行＝案件×日なので、同じ案件で複数日ある人は日ごとに1件ずつ出る（2日目だけの担当も正しい日で出る）。
        $mine = $me
            ? Assignment::where('staff_id', $me->id)
                ->where('status', '確定')
                ->orderBy('date')
                ->get()
            : collect();

        // 本人が「確定」でアサインされた案件を取り出す（下書き・キャンセルは除く）。
        // ⚠ 2026-10-05 baba決定：**案件が非公開でも、確定した人には確定アサインを見せる**。
        //   「公開」＝募集を始める（募集中タブに出す）スイッチ、「確定」＝その人のアサインが決まった、の2つは別もの。
        //   以前はここで公開ONも条件にしていたため、募集をかけずに社内で決めた案件は、
        //   確定にしても本人の画面に出なかった。公開は募集タブ（recruitJobs）だけが見る。
        $projects = $mine->isEmpty()
            ? collect()
            : Project::whereIn('id', $mine->pluck('project_id')->unique()->all())
                ->notCancelled()->needsAssign()   // キャンセルになった案件は本人にも見せない（2026-08-26）
                // ⚠ ここで除くのは「下書き」だけ。以前は「完了」もここで除いていたが、
                //   終わった案件はたいてい「完了」になるため、**終わった案件が1件も出せなかった**
                //   （2026-09-04 まーみさん「請求書を作るとき過去の案件を見返したい」）。
                //   これからの分から「完了」を外すのは、下の $published の絞り込みで行う。
                ->whereNotIn('status', ['下書き'])
                ->get()
                ->keyBy('id');

        // 本人がエントリーのときに書いた一言（applications.note）。案件ID => 本文。
        // ⚠ 2026-08-28 baba要望：確定したあとも「自分が何と書いて応募したか」を見返せるようにする。
        //   前は募集中タブに残っている間しか見られず、確定になると消えていた。
        // ⚠ 下の 'myNote'（assignments.remark＝担当が本人に向けて書いた一言）とは**別物**。
        //   同じ名前にすると入れ違うので、こちらは 'entryNote' で渡す。
        $myEntryNotes = ($me && ! $projects->isEmpty())
            ? Application::where('staff_id', $me->id)
                ->whereIn('project_id', $projects->keys()->all())
                ->pluck('note', 'project_id')
                ->all()
            : [];

        $allMine = $mine
            ->map(function (Assignment $a) use ($today, $projects, $myEntryNotes) {
                $p = $projects->get($a->project_id);
                if (! $p) {
                    return null;   // 未公開／下書きの案件は出さない
                }

                // 表示する日＝そのアサインの日（無ければ案件の開催日）。
                $date = $a->date ?: $p->start_date;
                if (! $date) {
                    return null;
                }

                // off ＝ 今日から何日後か（マイナス＝過去）。画面が日付計算に使う。
                $off = intdiv($date->copy()->startOfDay()->timestamp - $today->timestamp, 86400);

                return [
                    'id' => $p->id,
                    'content' => $p->project_name,
                    'client' => $p->client ?? '',
                    'place' => $p->location ?? '',
                    'meetPlace' => $p->assembly_type ?? '',
                    // スタッフ向けの集合・解散時間。担当が公開ボードで直していれば優先、無ければ社員の時間。
                    'meet' => $p->staff_meet_time ?? $p->start_time ?? '—',
                    'leave' => $p->staff_leave_time ?? $p->end_time ?? '—',
                    'off' => $off,
                    // 「これからの分」に出すかどうかの判定材料。⚠ ここで捨てず、下でふるい分ける
                    //   （終わった案件は done / archived でも見返せるようにするため）。
                    'done' => ($p->status === '完了'),
                    'archived' => ($p->is_archived === true),
                    // 本人の担当ポジション（表示名）。役割コード→表示名は必ず AssignmentRole::label() を使う
                    // （日本語直書き禁止＝表記ゆれ防止）。role2 は兼任。
                    'mine' => true,
                    'myRole' => AssignmentRole::label($a->role),
                    'myRole2' => AssignmentRole::label($a->role2),
                    // 当日の詳細（スタッフ画面の詳細パネルで見せる）。
                    'enter' => $p->event_enter_time ?? '',
                    'evStart' => $p->event_start_time ?? '',
                    'evEnd' => $p->event_end_time ?? '',
                    'evTbd' => (bool) $p->event_time_tbd,   // 本番時間未定（案件登録のチェック）
                    'lodging' => $p->lodging ?? '',
                    // 前泊の集合時間（2026-09-15・FBシート No.14）。
                    // ⚠ 当日の集合時間とは別もの。前の日に集まる時間。
                    'stayPreMeet' => (string) ($p->stay_pre_meet_time ?? ''),
                    'outdoor' => (bool) $p->is_outdoor,
                    // 当日必要な情報（案件登録・公開ボードのどちらからでも入れられる）
                    'meetDetail' => (string) ($p->assembly_detail ?? ''),
                    'belongings' => (string) ($p->staff_belongings ?? ''),
                    'dresscode' => (string) ($p->staff_dresscode ?? ''),
                    'staffNotes' => (string) ($p->staff_notes ?? ''),
                    // 担当がこの人だけに向けて書いた一言（assignments.remark）＝運営→本人。
                    'myNote' => trim((string) ($a->remark ?? '')),
                    // ⚠ 本人がエントリーのときに書いた一言（applications.note）＝本人→運営。
                    //   上の myNote とは向きが逆の別物なので、名前を分けている。
                    'entryNote' => trim((string) ($myEntryNotes[$p->id] ?? '')),
                ];
            })
            ->filter()
            ->values();

        // これからの分（当日を含む）。⚠ 片付け済み（アーカイブ）と「完了」は出さない＝今までどおり。
        $published = $allMine
            ->filter(fn ($c) => $c['off'] >= 0 && ! $c['done'] && ! $c['archived'])
            ->sortBy('off')
            ->values();

        // 終わった分（昨日まで）。新しい順に、直近 PAST_DAYS 日ぶんだけ。
        // ⚠ こちらは「完了」も片付け済みも**出す**。見返すことが目的なので、
        //   担当が片付けたかどうかで本人の履歴が消えてはいけない（2026-09-07）。
        $pastJobs = $allMine
            ->filter(fn ($c) => $c['off'] < 0 && $c['off'] >= -self::PAST_DAYS)
            ->sortByDesc('off')
            ->values();

        // 稼働希望カレンダーの対象月。既定＝今日基準の当月（?period= があればそれを優先）。
        $prefPeriod = $this->prefPeriod();

        return view('staff_portal', [
            // 画面の日付の基準＝**サーバーの今日**（2026-10-15 FBシートNo.24）。
            // 案件の日付は「今日から何日後(off)」で渡しているので、JSがスマホの今日に足すと、
            // 数日前に開いたページが出たときにその日数ぶんずれる（11/1が11/3に見えた）。
            'serverToday' => $today->toDateString(),
            'published' => $published,
            // 終わった案件（新しい順）。⚠ カレンダーの「イベント」印には使わない
            //   （使うと過去の月まで印が付いて、希望の入力と紛らわしくなる）。
            'pastJobs' => $pastJobs,
            'recruitJobs' => $this->recruitJobs($today, $me),
            // 本人の拠点（案件カードに「自分の拠点ではない案件」の拠点名の印を出すための基準）。
            // 空（＝拠点が決まらない）のときは印を出さない。
            'myOffice' => (string) (OfficeScope::filter(request()) ?? ''),
            // 「最近の変更（あなたに関係するもの）」＝社員側の編集履歴のうち、
            // スタッフに関係する項目だけ（2026-09-09 baba要望）。正本＝App\Support\StaffProjectNews。
            'news' => StaffProjectNews::forPerson($me),
            // お知らせ文＝本人の拠点のもの（2026-08-25 baba要望：拠点ごとに出し分ける）。
            'notice' => OfficeSettings::get(OfficeSettings::NOTICE, OfficeScope::filter(request())),
            // 体験用（見本）アカウントか。true のときは応募・希望が保存されないので、
            // 画面の上に注意を出す（2026-08-21 baba：保存されないのに応募できたように見えた）。
            'mockOnly' => (! $me || TestAccounts::isMockOnly($me)),
            // 🧪お試しスタッフになりかわっているか（2026-12-17）。上に知らせと「戻る」「お試しの記録を消す」を出す。正本＝TrialStaff。
            'trialBy' => \App\Support\TrialStaff::isTrial($me) ? request()->attributes->get('trial_by') : null,
            'myProfile' => $this->myProfile($me),           // 設定タブの初期表示（本人のDB値）
            // 生年月日がまだの人だけ、画面の上に控えめな案内を出す（2026-12-09 小沼さん・必須にはしない）。
            // 見本アカウントは保存できないので出さない（押しても入れられない案内になる）。
            'needBirthDate' => $me && ! TestAccounts::isMockOnly($me) && empty($me->birth_date),
            // 請求書の案内（2026-12-09 小沼さん「請求書のボタンがわかりづらい」）。差し戻し中／月はじめで未提出のときだけ。
            'invoiceNotice' => $this->invoiceNotice($me),
            'prefPeriod' => $prefPeriod,                     // 稼働希望カレンダーの対象月（当月）
            'prefMeta' => $this->prefMeta($prefPeriod),      // その月の見出し・締切・日数・1日の曜日
            // その日のイベント件数（2026-10-07 スタッフ要望）。未公開も数える・件数だけ。正本＝StaffDayEventCount。
            'dayEventCounts' => StaffDayEventCount::forMonth($prefPeriod, OfficeScope::filter(request())),
            'myPrefs' => $this->myPrefs($me),               // 本人の希望（カレンダー初期表示）
            'myPrefMemo' => $this->myPrefMemo($me, $prefPeriod), // 希望のコメント（初期表示）
            'staffLinks' => StaffLinks::all(),               // 便利リンク集（共通設定で社員が編集）
            // アクティブスタッフ増加計画（2026-09-17 baba要望）。本人の今月の回数と「あと◯回」だけ。
            // ⚠ 会社のコスト・削減額・ほかの人の順位は**出さない**（社員だけが見るもの）。
            // ⚠ 共通設定で「実施中」にしていないあいだは null＝画面に出さない
            //   （やっていないのに「あと1回でボーナス」と出るのを防ぐ）。
            'bonus' => ($me && ActiveBonus::showToStaff())
                ? ActiveBonus::forStaff((string) $me->id, $today->format('Y-m'))
                : null,
            'bonusTiers' => ActiveBonus::tiers(),
        ]);
    }

    /**
     * 稼働希望カレンダーの対象月（YYYY-MM）。
     * 既定＝今日基準の当月（now()）。URL に ?period=YYYY-MM が付いていればそれを優先。
     * ※以前は '2026-07' 直書きだったが、月が変わっても正しい当月を見せるため今日基準にした。
     */
    private function prefPeriod(): string
    {
        $param = (string) request('period', '');
        if (preg_match('/^\d{4}-\d{1,2}$/', $param)) {
            return $param;
        }

        return now()->format('Y-m');
    }

    /**
     * 稼働希望カレンダーの「その月の情報」。画面の見出し・マスの並びに使う。
     *
     * これまで画面に「2026年7月」「1日は火曜（＝先頭の空マス2つ）」「31日ぶん」が
     * 直書きされていたため、月が変わると表示と保存対象月がズレていた。ここで月から計算して渡す。
     *
     * ⚠ 以前は「締切＝対象月の前月25日」も計算して画面に出していたが、やめた（2026-08-25 baba）。
     *   実際の運用の締切と合っておらず、過ぎた日付が出て混乱のもとになるため。
     *   締切の連絡はLINEで行う（ECS＝見せる・記録する／LINE＝連絡する、の分担）。
     *
     * @return array{year:int,month:int,days:int,firstDow:int,label:string}
     */
    /** 稼働希望カレンダーで先に進める月数（当月＋この数）。半年先まで出せる（2026-08-21 baba）。 */
    private const PREF_MONTHS_AHEAD = 6;

    private function prefMeta(string $period): array
    {
        [$y, $m] = array_map('intval', array_pad(explode('-', $period), 2, 1));
        $first = Carbon::create($y, $m, 1)->startOfDay();

        // 月を切り替えられる範囲＝当月から半年先まで（2026-08-21 baba）。
        // 大型案件は早くから日程が決まるので、先の月の希望も出しておけるようにする。
        // 下限は当月（過ぎた月の希望を出す意味がないため）。
        $min = Carbon::now()->startOfMonth();
        $max = $min->copy()->addMonthsNoOverflow(self::PREF_MONTHS_AHEAD);
        $prev = $first->copy()->subMonthNoOverflow();
        $next = $first->copy()->addMonthNoOverflow();

        return [
            'year' => $y,
            'month' => $m,
            'days' => $first->daysInMonth,
            'firstDow' => (int) $first->dayOfWeek,   // 0=日曜
            'label' => $y.'年'.$m.'月',
            // いま表示している月（YYYY-MM に揃えたもの）。プルダウンの選択中の判定に使う。
            'value' => $first->format('Y-m'),
            // 月の切り替え（2026-08-21 baba要望）。範囲外は null＝ボタンを出さない。
            'prev' => $prev->gte($min) ? $prev->format('Y-m') : null,
            'next' => $next->lte($max) ? $next->format('Y-m') : null,
            'prevLabel' => $prev->format('n月'),
            'nextLabel' => $next->format('n月'),
            // 月を直接選べるプルダウン用（当月〜半年先）。押す回数を減らすため。
            'months' => $this->prefMonthOptions($min, $max),
            'isPast' => $first->lt($min),   // 過ぎた月＝入力してもらう月ではない
        ];
    }

    /**
     * 稼働希望カレンダーの月プルダウンの選択肢（当月〜半年先）。
     *
     * @return array<int, array{value:string,label:string}>
     */
    private function prefMonthOptions(Carbon $min, Carbon $max): array
    {
        $out = [];
        for ($d = $min->copy(); $d->lte($max); $d->addMonthNoOverflow()) {
            $out[] = ['value' => $d->format('Y-m'), 'label' => $d->format('Y年n月')];
        }

        return $out;
    }

    /** DBの availability → カレンダーの状態語（ok/ng/maybe）。「希望」も画面では〇(ok)扱い。 */
    private const PREF_TO_VIEW = ['稼働可' => 'ok', '希望' => 'ok', 'NG' => 'ng', '未定' => 'maybe'];

    /**
     * 設定タブ（プロフィール／できるポジション・スキル）の初期表示に使う、本人のDB値。
     * テスト用アカウント（DBに実体が無い）や未ログインのときは null＝画面は空欄で開く。
     */
    /**
     * 画面の上に出す請求書の案内（2026-12-09 小沼さん）。出さないときは null。
     * ① 差し戻された請求書があれば、いつでも出す（直して出し直してもらう）。
     * ② 1〜5日（締切＝翌月5日まで）で、前の月に確定の稼働があり、まだ提出していなければ出す。
     * 見本アカウントは保存できないので出さない。
     */
    private function invoiceNotice($me): ?array
    {
        if (! $me || TestAccounts::isMockOnly($me)) {
            return null;
        }
        try {
            $returned = \App\Models\StaffInvoice::where('staff_id', $me->id)->where('status', 'returned')->orderByDesc('ym')->first();
            if ($returned) {
                $m = Carbon::createFromFormat('Y-m-d', $returned->ym.'-01');

                return ['kind' => 'returned', 'ym' => $returned->ym, 'text' => $m->month.'月ぶんの請求書が差し戻されました。コメントを見て直し、もう一度提出してください。'];
            }
            $today = Carbon::today();
            if ($today->day > 5) {
                return null;
            }
            $month = $today->copy()->startOfMonth()->subMonth();
            $inv = \App\Models\StaffInvoice::where('staff_id', $me->id)->where('ym', $month->format('Y-m'))->first();
            if ($inv && ! in_array($inv->status, ['draft'], true)) {
                return null;
            }
            if (empty(\App\Support\StaffInvoiceMonth::own($me, $month)['cases'])) {
                return null;
            }

            return ['kind' => 'due', 'ym' => $month->format('Y-m'), 'text' => $month->month.'月ぶんの請求書の提出をお願いします（締切 '.$today->month.'/5）。'];
        } catch (\Throwable $e) {
            // 案内が出せなくても画面は開く（ほかのタブを止めない）。
            Log::warning('invoiceNotice failed: '.$e->getMessage());

            return null;
        }
    }

    private function myProfile($me): ?array
    {
        if (! $me || TestAccounts::isMockOnly($me)) {
            return null;
        }

        $elig = $me->roleEligibilities->pluck('position')->all();

        return [
            'height' => $me->height,
            'shoe_size' => $me->shoe_size,
            'shirt_size' => $me->shirt_size,
            'prefecture' => $me->prefecture,
            'nearest_station' => $me->nearest_station,
            // IKUSAで働き始めた年月（2026-09-01 baba要望）。本人が直せるようにするため出す。
            'hire_date' => $me->hire_date?->format('Y-m-d'),
            // 生年月日（2026-12-09 小沼さん）。⚠ 本人の画面にだけ渡す＝他の人の画面には出さない。
            'birth_date' => $me->birth_date?->format('Y-m-d'),
            'appeal' => $me->appeal,
            'liked_contents' => $me->liked_contents,
            'disliked_contents' => $me->disliked_contents,
            'strong_positions' => $me->strong_positions,
            'weak_positions' => $me->weak_positions,
            'mcPass' => (bool) $me->mc_audition_passed,
            'kigurumi' => (bool) $me->can_kigurumi,
            'stay' => (bool) $me->can_stay_over,
            'drive' => $me->driving_level,
            'english' => $me->english_level,
            // 本人の申告（2026-08-31 baba要望）。社員の「マイプロフィール」と同じ項目。
            'other_languages' => $me->other_languages,
            'challenge_positions' => (array) $me->challenge_positions,
            'online_tools' => (array) $me->online_tools,
            'online_tools_other' => $me->online_tools_other,
            'profile_note' => $me->profile_note,
            // OP・軍師(SP) は「できる役割」= staff_role_eligibility。トグルの初期ON/OFFに使う。
            'op' => in_array(AssignmentRole::OP, $elig, true),
            'gunshi' => in_array(AssignmentRole::SP, $elig, true),
        ];
    }

    /**
     * 設定タブ「プロフィール（自分の情報）」をDB(people)へ保存（AJAX・本人分のみ）。
     * これまで localStorage 保存だったものを本物化。テスト用アカウントは保存しない（/profile と同じ方針）。
     */
    public function saveProfile(Request $request)
    {
        $user = Auth::user();
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json(['ok' => false, 'message' => 'テスト用アカウントは保存できません（見本のため）。']);
        }

        $data = $request->validate([
            'height' => ['nullable', 'string', 'max:20'],
            'shoe_size' => ['nullable', 'string', 'max:20'],
            'shirt_size' => ['nullable', 'string', 'max:20'],
            'prefecture' => ['nullable', 'string', 'max:20'],
            'nearest_station' => ['nullable', 'string', 'max:100'],
            // IKUSAで働き始めた年月（2026-09-01 baba要望）。
            // ⚠ これまで初回の初期設定でしか入れられず、間違えても本人が直せなかった。
            'hire_date' => ['nullable', 'date'],
            // 生年月日（2026-12-09 小沼さん）。ここでは任意。決まりの正本＝App\Support\BirthDate。
            'birth_date' => \App\Support\BirthDate::RULE,
            'appeal' => ['nullable', 'string', 'max:1000'],
            'liked_contents' => ['nullable', 'string', 'max:1000'],
            'disliked_contents' => ['nullable', 'string', 'max:1000'],
            'strong_positions' => ['nullable', 'string', 'max:1000'],
            'weak_positions' => ['nullable', 'string', 'max:1000'],
            // 本人の申告（2026-08-31 baba要望）。
            // ⚠ 決まりは書き写さない。正本＝App\Support\ProfileExtras::RULES。
        ] + \App\Support\ProfileExtras::RULES, \App\Support\BirthDate::MESSAGES, \App\Support\BirthDate::LABELS);

        // スタッフ画面だけの項目（身長・アピール等）。Person は guarded=[] なので列名一致でそのまま入る。
        // ⚠ 本人の申告6項目は下の ProfileExtras に任せるので、ここでは触らない
        //   （2回入れると、片方の決まりだけ直したときに食い違う）。
        // ⚠ 生年月日は fill で入れない＝空で送られたときに消えてしまうため。下の BirthDate::apply に任せる。
        $user->fill(array_diff_key($data, \App\Support\ProfileExtras::RULES, ['birth_date' => true]));

        // 生年月日：空なら触らない（入力済みの値を空で上書きしない）。正本＝App\Support\BirthDate。
        \App\Support\BirthDate::apply($user, $request->all());

        // 本人の申告6項目。「送られてきた欄だけ直す」決まりの正本＝App\Support\ProfileExtras。
        \App\Support\ProfileExtras::apply($user, $request->all());

        $user->save();

        return response()->json(['ok' => true, 'message' => 'プロフィールを保存しました。']);
    }

    /**
     * 設定タブ「できるポジション・スキル」をDBへ保存（AJAX・本人分のみ）。
     * MC合格・着ぐるみ・前泊・運転・英語は people 列へ。OP・軍師(SP) は staff_role_eligibility。
     * OP/SP は「この2つの範囲だけ」入れ替える（範囲外＝管理者が名簿で付けた他の役割は温存）。
     */
    public function savePositions(Request $request)
    {
        $user = Auth::user();
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json(['ok' => false, 'message' => 'テスト用アカウントは保存できません（見本のため）。']);
        }

        $user->mc_audition_passed = $request->boolean('mc');
        $user->can_kigurumi = $request->boolean('kigurumi');
        $user->can_stay_over = $request->boolean('stay');
        // 運転・英語（マイプロフィール /profile・マイページと同じ列・同じ値）。
        // ⚠ 保存のしかたはここに書かない。正本＝App\Support\ProfileExtras。
        //   この画面だけ欄の名前が drive / english なので、ここで言い換えて渡す。
        \App\Support\ProfileExtras::apply($user, [
            'driving_level' => $request->input('drive'),
            'english_level' => $request->input('english'),
        ]);
        $user->save();

        // OP・軍師(SP) の「できる役割」を、この2つの範囲だけ入れ替える（他の役割は消さない）。
        $want = [];
        if ($request->boolean('op')) {
            $want[] = AssignmentRole::OP;
        }
        if ($request->boolean('gunshi')) {
            $want[] = AssignmentRole::SP;
        }
        DB::transaction(function () use ($user, $want) {
            StaffRoleEligibility::where('staff_id', $user->id)
                ->whereIn('position', [AssignmentRole::OP, AssignmentRole::SP])
                ->delete();
            foreach ($want as $pos) {
                StaffRoleEligibility::create(['staff_id' => $user->id, 'position' => $pos]);
            }
        });

        return response()->json(['ok' => true, 'message' => '保存しました。']);
    }

    /**
     * 稼働希望カレンダーの初期表示に使う、本人の希望（date "Y-M-D" => ok/ng/maybe）。
     * 画面のキーは月/日ゼロ埋めなし（employee-availability と同じ形）。テスト/未ログインは空。
     */
    private function myPrefs($me): array
    {
        if (! $me || TestAccounts::isMockOnly($me)) {
            return [];
        }
        $map = [];
        foreach (ShiftPreference::where('staff_id', $me->id)->get() as $sp) {
            $d = $sp->date;
            if (! $d) {
                continue;
            }
            $view = self::PREF_TO_VIEW[$sp->availability] ?? null;
            if ($view !== null) {
                $map[$d->year.'-'.$d->month.'-'.$d->day] = $view;
            }
        }

        return $map;
    }

    /** 希望のコメント（対象月の note を1つ拾う）。 */
    private function myPrefMemo($me, string $period): string
    {
        if (! $me || TestAccounts::isMockOnly($me)) {
            return '';
        }
        $row = ShiftPreference::where('staff_id', $me->id)
            ->where('period', $period)
            ->whereNotNull('note')
            ->where('note', '!=', '')
            ->first();

        return $row->note ?? '';
    }

    /**
     * 稼働希望カレンダーの提出（POST /staff-portal/availability・本人分のみ）。
     * その月ぶんを「作り直す」＝本人×対象月の既存行を消してから、ok(稼働可)/ng(NG) だけ入れ直す。
     * 未定は行を持たない（＝希望なし）。テスト用アカウントは保存しない。
     */
    public function saveAvailability(Request $request)
    {
        $user = Auth::user();
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json(['ok' => false, 'message' => 'テスト用アカウントは保存できません（見本のため）。']);
        }

        $period = (string) $request->input('period', '');
        $state = (array) $request->input('state', []);   // { "Y-M-D": "ok"|"ng"|"maybe" }
        $memo = $request->input('memo');

        // period（YYYY-MM）から対象の年・月を取り出す（その月を作り直す範囲）。
        if (! preg_match('/^(\d{4})-(\d{1,2})$/', $period, $mm)) {
            return response()->json(['ok' => false, 'message' => 'period（対象月）が不正です。'], 422);
        }
        $year = (int) $mm[1];
        $month = (int) $mm[2];

        $toDb = ['ok' => '稼働可', 'ng' => 'NG'];   // 未定は保存しない（行なし＝希望なし）

        // 送られてきた日（画面で押せる日）だけを読む。エントリー中・確定の日は画面が送らない＝その日の希望は消さずに残す
        // （2026-12-21 見直しで発見：〇の日にエントリーすると、次の提出でその〇が消え、取り消すと候補から外れていた）。
        $days = [];
        foreach ($state as $key => $value) {
            $parts = explode('-', (string) $key);
            if (count($parts) !== 3 || ! checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                continue;
            }
            $date = Carbon::create((int) $parts[0], (int) $parts[1], (int) $parts[2])->format('Y-m-d');
            if ((int) substr($date, 0, 4) !== $year || (int) substr($date, 5, 2) !== $month) {
                continue;
            }
            $days[$date] = $toDb[$value] ?? null;   // null＝未定（行を消す）
        }

        // コメントだけでは置き場所が無い（コメントは〇×の日の行に書く）。黙って捨てずに知らせる（2026-12-21 見直しで発見）。
        $hasMark = in_array('稼働可', $days, true) || in_array('NG', $days, true)
            || ShiftPreference::where('staff_id', $user->id)->whereYear('date', $year)->whereMonth('date', $month)
                ->whereNotIn(DB::raw('date(date)'), array_keys($days))->exists();
        if (! $hasMark && trim((string) $memo) !== '') {
            return response()->json(['ok' => false, 'message' => 'コメントだけでは保存できません。1日以上「〇（稼働可）」か「×（NG）」を付けてから提出してください。']);
        }

        $saved = DB::transaction(function () use ($user, $year, $month, $period, $days, $memo) {
            // 送られてきた日だけ消して入れ直す（未定に戻した日も確実に消える）。送られてこない日（エントリー・確定の日）は残す。
            ShiftPreference::where('staff_id', $user->id)
                ->whereIn(DB::raw('date(date)'), array_keys($days))
                ->delete();
            // コメントは月に1つ＝残した日の行もそろえる。
            ShiftPreference::where('staff_id', $user->id)->whereYear('date', $year)->whereMonth('date', $month)
                ->update(['note' => $memo]);

            $n = 0;
            foreach ($days as $date => $availability) {
                if ($availability === null) {
                    continue;   // maybe（未定）や不正値は入れない
                }
                ShiftPreference::create([
                    'staff_id' => $user->id,
                    'period' => $period,
                    'date' => $date,
                    'availability' => $availability,
                    'note' => $memo,
                ]);
                $n++;
            }

            return $n;
        });

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    /**
     * 案件へのエントリー（応募＋一言コメント）を DB(applications) へ本物保存（AJAX・本人分のみ）。
     * これまで画面はモックで状態を切り替えるだけだったものを本物化。
     *  - action=apply（既定）… 応募（同じ人×同じ案件は上書き＝updateOrCreate）。
     *  - action=cancel        … 応募の取り消し（その行を削除）。
     * テスト用アカウント・未ログインは保存しない（見本のため）＝ saveProfile/saveAvailability と同じ方針。
     */
    public function saveEntry(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string', 'exists:projects,id'],
            'intent' => ['nullable', 'in:希望,可'],
            'note' => ['nullable', 'string', 'max:1000'],
            'action' => ['nullable', 'in:apply,cancel'],
        ]);

        $action = $data['action'] ?? 'apply';
        $applied = ($action !== 'cancel');   // apply→応募済み・cancel→未応募

        $user = Auth::user();

        // テスト用アカウント・未ログインは実DBに本人が居ないので保存しない（見本）。
        // 画面は成功として扱えるよう ok:true を返しつつ saved:false で「保存はしていない」と伝える。
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json([
                'ok' => true,
                'saved' => false,
                'applied' => $applied,
                'message' => 'テスト用アカウントのため保存されません（見本）。',
            ]);
        }

        if ($action === 'cancel') {
            Application::where('staff_id', $user->id)
                ->where('project_id', $data['project_id'])
                ->delete();

            return response()->json(['ok' => true, 'saved' => true, 'applied' => false]);
        }

        // 応募（同じ人×同じ案件は1行だけ＝上書き）。
        Application::updateOrCreate(
            ['staff_id' => $user->id, 'project_id' => $data['project_id']],
            [
                'intent' => $data['intent'] ?? '希望',
                'note' => $data['note'] ?? null,
                'applied_at' => now(),
            ]
        );

        // ⚠ 「エントリーしたのに記録が無い」という報告を追えるように、通ったことを記録に残す
        //   （2026-08-28 baba報告）。ここに行が出ていなければ、そもそも押せていない／
        //   通信が届いていない、と切り分けられる。個人情報は名前とIDだけにとどめる。
        Log::info('staff entry saved', [
            'staff_id' => $user->id,
            'staff_name' => $user->name,
            'project_id' => $data['project_id'],
        ]);

        return response()->json(['ok' => true, 'saved' => true, 'applied' => true]);
    }

    /**
     * 連日イベントの全日程に、まとめてエントリーする（2026-10-16 baba要望＝「4日間出られる人」を募集したい）。
     *
     * ⚠ エントリーできる日は「この人の募集中タブに出ている日」だけ（recruitJobs と同じ判定）。
     *   非公開の日・他拠点の日・終わった日・満員の日は飛ばして、飛ばした日を返す（画面で知らせる）。
     * ⚠ すでにエントリーしている日はそのまま（コメントを消さない）。
     *
     * 2026-10-16 追加（baba要望「1日だけでも、その日のカードを探すのが大変」）：
     *   apply_ids／cancel_ids を送ると、**選んだ日だけ**エントリー・取り消しする。
     *   対象は同じイベントの日（本番＋リハ日・前日設営・予備日＝ProjectSeries::daysFor）だけ。
     *   送らなければ、これまでどおり本番の全日程。
     */
    public function saveSeriesEntry(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['required', 'string', 'exists:projects,id'],
            'apply_ids' => ['nullable', 'array'],
            'apply_ids.*' => ['string'],
            'cancel_ids' => ['nullable', 'array'],
            'cancel_ids.*' => ['string'],
        ]);

        if ($request->has('apply_ids') || $request->has('cancel_ids')) {
            return $this->saveGroupChoice($data);
        }

        $user = Auth::user();
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json([
                'ok' => true,
                'saved' => false,
                'message' => 'テスト用アカウントのため保存されません（見本）。',
            ]);
        }

        $base = Project::findOrFail($data['project_id']);
        $seriesIds = array_merge([$base->id], ProjectSeries::siblingIds($base));

        // この人の募集中タブに出ている日（＝エントリーできる日）だけを対象にする。
        $visible = $this->recruitJobs(Carbon::today(), $user)
            ->filter(fn ($j) => in_array($j['id'], $seriesIds, true) && ! $j['archived'])
            ->keyBy('id');

        $applied = [];
        $skipped = [];
        foreach ($seriesIds as $pid) {
            $j = $visible->get($pid);
            if (! $j) {
                $skipped[] = $pid;   // 非公開・他拠点・終わった日
                continue;
            }
            if ($j['applied']) {
                $applied[] = $pid;   // もうエントリー済み＝触らない
                continue;
            }
            if ($j['filled'] >= $j['need']) {
                $skipped[] = $pid;   // 満員
                continue;
            }
            Application::create([
                'staff_id' => $user->id,
                'project_id' => $pid,
                'intent' => '希望',
                'note' => null,
                'applied_at' => now(),
            ]);
            $applied[] = $pid;
        }

        Log::info('staff series entry saved', [
            'staff_id' => $user->id,
            'staff_name' => $user->name,
            'project_ids' => $applied,
            'skipped' => $skipped,
        ]);

        return response()->json(['ok' => true, 'saved' => true, 'applied' => $applied, 'skipped' => $skipped]);
    }

    /**
     * 同じイベントの中から「選んだ日」だけエントリー／取り消しする（saveSeriesEntry から呼ぶ）。
     * ⚠ 同じイベント以外の案件IDが混ざっていても触らない（よその案件を書き換えない）。
     */
    private function saveGroupChoice(array $data)
    {
        $user = Auth::user();
        if (! $user || TestAccounts::isMockOnly($user)) {
            return response()->json([
                'ok' => true,
                'saved' => false,
                'message' => 'テスト用アカウントのため保存されません（見本）。',
            ]);
        }

        $base = Project::findOrFail($data['project_id']);
        $groupIds = array_column(ProjectSeries::daysFor([$base])[ProjectSeries::rootId($base)] ?? [], 'id');

        $visible = $this->recruitJobs(Carbon::today(), $user)
            ->filter(fn ($j) => in_array($j['id'], $groupIds, true) && ! $j['archived'])
            ->keyBy('id');

        $applied = [];
        $skipped = [];
        foreach (array_unique($data['apply_ids'] ?? []) as $pid) {
            if (! in_array($pid, $groupIds, true)) {
                continue;
            }
            $j = $visible->get($pid);
            if (! $j || (! $j['applied'] && $j['filled'] >= $j['need'])) {
                $skipped[] = $pid;   // 非公開・他拠点・終わった日・満員
                continue;
            }
            if (! $j['applied']) {
                Application::create([
                    'staff_id' => $user->id,
                    'project_id' => $pid,
                    'intent' => '希望',
                    'note' => null,
                    'applied_at' => now(),
                ]);
            }
            $applied[] = $pid;
        }

        $cancelled = [];
        foreach (array_unique($data['cancel_ids'] ?? []) as $pid) {
            if (! in_array($pid, $groupIds, true) || in_array($pid, $applied, true)) {
                continue;
            }
            Application::where('staff_id', $user->id)->where('project_id', $pid)->delete();
            $cancelled[] = $pid;
        }

        Log::info('staff group entry saved', [
            'staff_id' => $user->id,
            'staff_name' => $user->name,
            'applied' => $applied,
            'cancelled' => $cancelled,
            'skipped' => $skipped,
        ]);

        return response()->json([
            'ok' => true, 'saved' => true,
            'applied' => $applied, 'cancelled' => $cancelled, 'skipped' => $skipped,
        ]);
    }

    /**
     * 募集中タブに出す案件リスト（projects から）。
     * 「募集する・完了/下書きでない」案件を、画面の jobs 変換がそのまま読める項目名で返す。
     * 本人がログイン中なら「自分が応募済みか（applied）＋intent/コメント」も案件ごとに載せる。
     */
    private function recruitJobs(Carbon $today, $me)
    {
        // 本人の応募（案件ID → 行）。テスト/未ログインは空＝応募状態なし。
        $myApps = ($me && ! TestAccounts::isMockOnly($me))
            ? Application::where('staff_id', $me->id)->get()->keyBy('project_id')
            : collect();

        // 募集は自分の拠点の案件だけ見せる（全拠点運用・2026-08-05 baba確定＝公開ボードと合わせる）。
        // スタッフは権限 staff なので OfficeScope は常に「自分の拠点」を返す（切替は無い）。
        $office = OfficeScope::filter(request());

        // ⚠ 公開ボードで「公開する」を押した案件だけを募集タブに出す（staff_published）。
        //   ここを is_recruiting だけで判定すると、セールスが登録した瞬間（＝まだ調整中）に
        //   クライアント名・会場までスタッフ全員に見えてしまう。公開の入口は公開ボードの1つだけにする。
        // ⚠ 2026-10-07 baba要望で変更：**エントリーした人にも、非公開になった案件は見せない**。
        //   以前は「応募したのに消えると取り消せない」ので、非公開・他拠点になっても応募した人には残していた。
        //   そのため、他拠点に巻き取られた（＝この拠点のスタッフは要らなくなった）案件や、
        //   非公開に戻した案件が、エントリーした人にだけ見え続けていた。
        //   応募の記録（applications）は消さない＝社員側のエントリー一覧には残る。
        //   確定した人は、非公開でも「確定アサイン」タブで見える（こちらは別の決まり・2026-10-05）。
        $projects = Project::where('is_recruiting', true)
            ->notCancelled()->needsAssign()   // キャンセルになった案件は募集もしない（2026-08-26）
            ->whereNotIn('status', ['完了', '下書き'])
            ->where(function ($q) use ($office) {
                // ⚠ 公開は拠点ごと（2026-09-30）＝**自分の拠点で公開された**案件だけ（正本＝OfficePublish）。
                //   巻き取られた案件もここで外れる（scopePublishedFor が見る）。
                // ＋東北の案件は、東北で公開中なら東京のスタッフにも出す（2026-11-20 小沼さん決定）。
                //   自拠点の決まりと追加の組は、どちらも正本 StaffOfficeReach にまとめてある
                //   （まとめてエントリーの門＝saveSeriesEntry もこの一覧を使うので、一覧と門がずれない）。
                if ($office) {
                    StaffOfficeReach::scopeVisibleToStaff($q, $office);
                } else {
                    $q->where('staff_published', true);
                }
            })
            ->orderBy('start_date')
            ->get();

        if ($projects->isEmpty()) {
            return collect();
        }

        // 充足数＝確定/仮アサイン（キャンセル除く）の人数。案件ごとにまとめて数える。
        // 充足数＝**「確定」のアサインだけ**を数える（2026-08-28 baba決定）。
        // ⚠ 以前は「仮」も数えていたため、アサイン表を取り込んでシートのメンバーが
        //   仮で入った瞬間に「締切・満員」になり、**スタッフがエントリーできなくなっていた**。
        //   仮＝まだ声掛け中で決まっていないので、その枠は募集を続ける。
        // 🧪お試しスタッフの確定は数えない＝本物のスタッフの残り枠を減らさない（2026-12-17 小沼さん）。
        $filledByProject = Assignment::real()->whereIn('project_id', $projects->pluck('id'))
            ->where('status', '確定')
            ->get(['project_id', 'staff_id'])
            ->groupBy('project_id')
            ->map(fn ($rows) => $rows->pluck('staff_id')->unique()->count());
        // 派遣で埋まっている人数も足す（依頼中＋確定・派遣10名＝10名・2026-09-29 baba決定）。
        // ⚠ 会社に頼んだ枠にスタッフを重ねて募集しないため。正本＝DispatchRows::liveCountsFor。
        foreach (DispatchRows::liveCountsFor($projects->pluck('id')) as $pid => $n) {
            $filledByProject[$pid] = ($filledByProject[$pid] ?? 0) + $n;
        }

        $contentNames = Content::pluck('content_name', 'id');

        // 通常案件の締切＝**その拠点の**「一斉締切日」（settings）。追加案件は下の deadlineLabel で個別計算。
        // ⚠ 以前は全国共通だったため、東京の締切が東北のスタッフにも出ていた（2026-08-25 baba）。
        $bulkDeadline = OfficeSettings::get(OfficeSettings::DEADLINE, $office);
        // よその拠点から広げて見せている案件（東京のスタッフに出す東北の案件）は、その拠点の一斉締切（正本＝StaffOfficeReach）。
        $reachDeadlines = [];
        foreach (StaffOfficeReach::deadlineSourcesFor($office) as $src) {
            $reachDeadlines[$src] = OfficeSettings::get(OfficeSettings::DEADLINE, $src);
        }

        // 連日イベント（同じ案件を何日かに分けて開催）のまとまり。2026-09-15・FBシート No.16。
        // ⚠ 画面に出ている案件だけで数えない（groupFor が取り直す）。
        //   拠点や公開の絞り込みで隠れた日が抜けると「全3日なのに全2日」と出る。
        $seriesGroups = ProjectSeries::groupFor($projects);
        // 同じイベントの全部の日（本番＋リハ日・前日設営・予備日）。1枚のカードから日を選んでエントリーするため（2026-10-16）。
        // 日付が変わった案件の印（7日間・全員に見える・2026-10-26）。正本＝App\Support\DateChange。
        $dateChanges = DateChange::forProjects($projects->pluck('id')->all());
        // リピートの前回（2026-10-26 baba要望）。スタッフの画面には名前は出さず、「前回の案件」かと「自分も前回入ったか」だけ出す。
        $repeatPrev = RepeatHistory::forProjects($projects, false);
        $groupDays = ProjectSeries::daysFor($projects);
        // ⚠ リハ日・前日設営・予備日は、**この人に公開している日だけ**並べる（2026-10-16 baba決定）。
        //   社員だけで出る日（スタッフに募集しない日）が「募集前」と出続けると紛らわしいため。
        //   本番の日は非公開でも残す（「何日のイベントか」が分かるように＝「募集前」と出る）。
        $visibleIds = $projects->pluck('id')->flip();
        foreach ($groupDays as $root => $days) {
            $groupDays[$root] = array_values(array_filter(
                $days,
                fn ($d) => $d['type'] === '本番' || isset($visibleIds[$d['id']])
            ));
        }

        return $projects->map(function (Project $p) use ($today, $filledByProject, $contentNames, $bulkDeadline, $myApps, $seriesGroups, $groupDays, $dateChanges, $repeatPrev, $me, $office, $reachDeadlines) {
            $off = $p->start_date
                ? intdiv($p->start_date->copy()->startOfDay()->timestamp - $today->copy()->startOfDay()->timestamp, 86400)
                : 0;

            // 見出し＝コンテンツ名。複数選んであれば「A・B」と全部つなぐ（正本＝ProjectContentName）。
            $content = ProjectContentName::of($p, $contentNames);

            // 実施形態のバッジ。⚠ 振り分けは正本（ProjectFormats::badgeCode）に任せる。
            //   ここで自前に「オンライン／ロング／リアル」の3つだけに分けていたため、
            //   **ARENA場所貸し・体験会・未入力は空文字**になっていた。画面はその空文字で
            //   対応表を引くので値が見つからず、そこで募集一覧の描画が止まっていた
            //   （お知らせだけ出て一覧が空。2026-08-28 baba報告）。
            //   badgeCode は必ず何かを返すので、実施形態が増えても止まらない。
            $format = trim((string) ($p->format ?? ''));
            $fmt = ProjectFormats::badgeCode($format);

            // 画面の jobs 変換（staff_portal.blade）がそのまま読める項目名で返す。
            return [
                'id' => $p->id,
                'content' => $content,
                'client' => $p->client ?? '',
                'place' => $p->location ?? '',
                'meetPlace' => $p->assembly_type ?? '',
                'area' => $p->operation_place ?? '',
                // 案件の拠点（どこの拠点の案件か）。画面の「東北の案件のみ」で使う（2026-11-20 小沼さん）。
                // 東北の案件は東北で公開していれば東京のスタッフにも出す（正本＝StaffOfficeReach・2026-11-20）ので、
                // 東京のスタッフの一覧に東北の案件が混ざる。⚠ 拠点が空の案件は東京として扱う（一覧に出す条件と同じ＝OfficeScope）。
                'office' => trim((string) ($p->office ?? '')) !== '' ? (string) $p->office : OfficeScope::DEFAULT_OFFICE,
                // 東北の案件か（登録拠点が東北、または会場住所が東北6県＝正本 TohokuArea・2026-12-02）。
                'tohoku' => \App\Support\TohokuArea::isTohoku($p->office, $p->location),
                'fmt' => $fmt,
                // 実施形態の名前そのもの。バッジにこれを出す＝新しい実施形態が増えても
                // 画面側に書き足さなくてよい（正本＝ProjectFormats::ALL）。
                'fmtText' => $format,
                'scale' => $p->scale ?? '',
                // ⚠ スタッフの画面の「リピート」は、下の repeatPrev（＝本人が入ったことがある案件）だけ（2026-11-25 小沼さん）。
                //   入ったことがない人はリピートかどうかを知らないので、「リピート案件」のチェックだけでは札を出さない。
                'repeat' => false,
                'lodging' => $p->lodging ?? '無',
                'dayType' => $p->date_type ?? '本番',
                'parentId' => $p->parent_project_id,
                // 連日イベント（⑦日目／全⑦日）。1日だけの案件は null。
                // 数え方の正本＝App\Support\ProjectSeries（画面で数え直さない）。
                'series' => ProjectSeries::positionOf($p, $seriesGroups),
                // 同じ連日イベントの日をまとめるための印（「全日まとめてエントリー」で使う）。
                'seriesRoot' => ProjectSeries::rootId($p),
                // 同じイベントの全部の日（2日以上あるときだけ）。⚠ 募集していない日も入る＝画面で「募集前」と出す。
                'groupDays' => count($groupDays[ProjectSeries::rootId($p)] ?? []) > 1 ? $groupDays[ProjectSeries::rootId($p)] : null,
                'dateChange' => $dateChanges[(string) $p->id] ?? null,   // 日付が変わった印（旧→新・7日間）
                // リピートの札：**この人が、このお客様の案件に入ったことがあるときだけ**出す（前回・前々回は問わない。名前は出さない）。
                'repeatPrev' => ($repeatPrev[(string) $p->id]['staffCounts'][(string) $me->id] ?? 0) > 0 ? [
                    'date' => $repeatPrev[(string) $p->id]['date'],
                    'mine' => in_array((string) $me->id, $repeatPrev[(string) $p->id]['staffIds'], true),
                ] : null,
                'off' => $off,
                // 募集人数は本来セールスが案件登録で入れる項目。まだ未定（空欄・0）のときは
                // 画面が「満員」に見えてエントリーできなくなるので、既定 5名 として見せる（2026-08-20 baba）。
                'need' => ((int) ($p->required_count ?? 0)) > 0 ? (int) $p->required_count : self::DEFAULT_NEED,
                'filled' => $filledByProject->get($p->id, 0),
                'meet' => $p->start_time ?? '—',
                'leave' => $p->end_time ?? '—',
                'enter' => $p->event_enter_time ?? '—',
                'evStart' => $p->event_start_time ?? '—',
                'evEnd' => $p->event_end_time ?? '—',
                'evTbd' => (bool) $p->event_time_tbd,   // 本番時間未定（案件登録のチェック）
                // スタッフに伝えること。応募するかの判断に要るので、確定後だけでなく
                // 募集中のカードにも「備考」として出す（2026-08-21 baba）。
                'staffNotes' => (string) ($p->staff_notes ?? ''),
                'category' => $p->category ?? '通常案件',
                // スタッフ画面で「追加」として上に出すか（区分とは別・2026-10-07）。正本＝StaffExtra。
                'staffExtra' => StaffExtra::is($p),
                // ⚠ よその拠点から広げて見せている案件（東京のスタッフに出す東北の案件）は、
                //   その拠点（東北）の一斉締切を出す。アサインを決めるのは東北の担当なので（2026-11-20）。
                'deadline' => $this->deadlineLabel($p, StaffOfficeReach::isReachedProject($p, $office)
                    ? ($reachDeadlines[trim((string) $p->office)] ?? $bulkDeadline)
                    : $bulkDeadline),
                'recruit' => true,
                'archived' => $off < 0,   // 過去のイベントは募集タブに出さない
                'draft' => false,
                // 本人がこの案件に応募済みか＋その内容（画面で応募状態・コメントを復元するために渡す）。
                'applied' => $myApps->has($p->id),
                'myIntent' => optional($myApps->get($p->id))->intent ?? '希望',
                'myNote' => optional($myApps->get($p->id))->note ?? '',
            ];
        })->values();
    }

    /**
     * スタッフ画面に出す「締切」の表示ラベル（例 "7/5"）。締切は表示だけ＝過ぎても応募は受け付ける。
     *  - 通常案件＝全体で1つの一斉締切日（未設定なら空文字＝表示しない）。
     *  - 追加案件＝公開した日（extra_published_at・無ければ登録日）＋3日。その日が土日なら月曜にずらす。
     */
    private function deadlineLabel(Project $p, string $bulkDeadline): string
    {
        // ⚠ 区分ではなく「スタッフ画面の追加」で決める（2026-10-07・正本＝StaffExtra）。
        if (StaffExtra::is($p)) {
            $base = $p->extra_published_at ?? $p->created_at;
            if (! $base) {
                return '';
            }
            $d = Carbon::parse($base)->startOfDay()->addDays(3);
            if ($d->isSaturday()) {
                $d->addDays(2);   // 土曜 → 月曜
            } elseif ($d->isSunday()) {
                $d->addDay();     // 日曜 → 月曜
            }

            return $d->format('n/j');
        }

        // 通常案件＝一斉締切日（未設定なら空＝チップを出さない）。
        if ($bulkDeadline === '') {
            return '';
        }
        try {
            return Carbon::parse($bulkDeadline)->format('n/j');
        } catch (\Exception $e) {
            return '';
        }
    }
}
