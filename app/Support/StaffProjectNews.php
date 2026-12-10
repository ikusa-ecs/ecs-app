<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectHistory;
use App\Support\OfficeScope;
use Illuminate\Support\Carbon;

/**
 * スタッフ画面の「最近の変更（あなたに関係するもの）」の正本（2026-09-09 baba要望）。
 *
 * 【babaの言葉】「スタッフの画面に追加項目で、時間が編集されたものや案件が追加された みたいな、
 *   社員側の編集履歴みたいなやつの、スタッフにかかわることだけがのっているバージョンがほしい」
 *
 * 【何を出すか】社員側の編集履歴（project_histories）から、**スタッフに関係するものだけ**を選ぶ。
 *   ① 自分がアサインされている案件（仮・確定）の変更
 *   ② 自分がエントリーした案件の変更
 *   ③ 公開中（募集中）の案件が**新しく出た**こと
 *
 * ⚠ **見せてよい案件だけ**にする。社員だけが知っている案件の変更を、
 *   関係のないスタッフに見せない（自分が関わる案件か、公開中の募集案件だけ）。
 * ⚠ **スタッフに関係する項目だけ**にする（下の FIELDS）。
 *   運営人数・確度・売上のような社内の数字を、スタッフの画面に出さない。
 * ⚠ 過去の案件の変更は出さない（もう関係ないため）。開催日が今日以降のものだけ。
 */
final class StaffProjectNews
{
    /** 何日前までさかのぼるか（画面が長くなりすぎないように）。 */
    public const DAYS = 30;

    /**
     * 「公開」を表す言葉（ProjectFieldLabels が履歴に書いている文字）。
     * ⚠ ここを直すときは ProjectFieldLabels::BOOLEAN_WORDS の staff_published と必ず合わせる。
     */
    public const PUBLISHED_WORD = '公開';

    /**
     * 最大何件出すか。
     * ⚠ 2026-09-18 に 30 → 60 へ（baba「11月分をたくさん登録したら、前のが全部消えてしまった」）。
     *   枠は伸ばさず、画面側（.news-list）で**中だけスクロール**する。
     */
    public const LIMIT = 60;

    /**
     * スタッフに関係する項目（DBの列名）。ここに無い項目の変更は出さない。
     *
     * ⚠ 日本語名は App\Support\ProjectFieldLabels が正本（ここに書き写さない）。
     * ⚠ 増やすときは「スタッフが知って意味があるか」で考える。
     *   運営人数・お客様人数・確度・拠点などは**社内の都合**なので入れない。
     */
    public const FIELDS = [
        'start_date',          // 開催日
        'start_time',          // 集合時間（スタッフ）
        'end_time',            // 解散時間（スタッフ）
        'assembly_type',       // 集合形式
        'assembly_detail',     // 集合場所の詳細
        'location',            // 会場住所
        'project_name',        // 案件名
        'format',              // 実施形態
        'online_tool',         // オンラインツール
        'lodging',             // 宿泊
        // ⚠ ケータリングは**入れない**（2026-09-09 baba「スタッフに関係ないからいらない」）。
        //   お客様向けの手配なので、スタッフの動きは変わらない。戻すときはここに1行足す。
        // ⚠ 移動・車両（transport）も**入れない**（2026-09-18 baba「移動車両はいらない」）。
        //   社内の手配なので、スタッフの動きは変わらない。戻すときは 'transport' を1行足す。
    ];

    /**
     * その人に関係する「最近の変更」。新しい順。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forPerson(?Person $person): array
    {
        if (! $person) {
            return [];
        }

        $today = Carbon::today();
        $since = $today->copy()->subDays(self::DAYS);

        // ① 自分が関わる案件＝**確定**のアサイン。
        //    ⚠ こちらは**拠点で絞らない**。他拠点の案件に入っている人は、その変更を知る必要がある。
        //    ⚠ 2026-10-07 baba要望：エントリーしただけの案件は、ここでは拾わない（下の②＝公開中の案件で拾う）。
        //      前はエントリーした案件をここで拾っていたので、非公開に戻した・他拠点に巻き取られた案件の変更が
        //      エントリーした人にだけ出続けていた。仮のアサインも同じ理由で拾わない（スタッフに見せるのは確定だけ）。
        $mine = Assignment::where('staff_id', $person->id)
            ->where('status', '確定')
            ->pluck('project_id')
            ->unique();

        // ② 公開中の案件（募集としてスタッフに見えているもの）。
        //    ⚠ 公開していない案件は、そもそもスタッフに見せていないので出さない。
        //    ⚠ **自分の拠点のぶんだけ**（2026-09-18 baba指摘
        //      「東京でログインしているのに、最近の変更が名古屋のことばかり」）。
        //      それまで拠点で絞っておらず、他拠点の公開案件の変更まで全部出ていた。
        //      絞り方は募集一覧と同じ＝自拠点の案件＋自拠点に共有（ヘルプ／巻き取り）された案件。
        //      ⚠ 拠点が空の人は東京あつかい（名簿・案件と同じ決まり）。
        $office = trim((string) ($person->office ?? '')) ?: OfficeScope::DEFAULT_OFFICE;

        // ⚠ 公開は拠点ごと（2026-09-30）＝自分の拠点で公開された案件だけ（正本＝OfficePublish）。
        // ＋東北の案件は東北で公開中なら東京のスタッフにも出す（2026-11-20）。募集中タブと同じ正本 StaffOfficeReach を通す
        //   （ここだけ別の式にすると、募集タブに出ている東北の案件の変更がお知らせに出ない）。
        // ⚠ 募集一覧（StaffPortalController の募集中タブ）と同じく「募集する」案件だけ（2026-12-10 小沼さん）。
        //   公開でも「募集しない（この人数で確定）」の案件は募集一覧に出ないのに、ここにだけ
        //   「🆕 新しい募集が出ました」と出ていた（12/9 かんき出版 3/19・サバ研 2/10）。
        $open = StaffOfficeReach::scopeVisibleToStaff(Project::query(), $office)
            ->where('is_recruiting', true)
            ->whereNotIn('status', ['完了', '下書き'])
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', $today->format('Y-m-d'))
            ->notCancelled()->needsAssign()
            ->pluck('id');

        $ids = $mine->merge($open)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        // 開催日が今日以降の案件だけ（終わった案件の変更は出さない）。
        $projects = Project::whereIn('id', $ids)
            ->whereNotNull('start_date')
            ->whereDate('start_date', '>=', $today->format('Y-m-d'))
            ->notCancelled()->needsAssign()
            ->get(['id', 'project_name', 'start_date', 'client', 'staff_published', 'is_recruiting'])
            ->keyBy('id');

        if ($projects->isEmpty()) {
            return [];
        }

        $mineSet = $mine->flip();

        $rows = ProjectHistory::whereIn('project_id', $projects->keys())
            ->where('created_at', '>=', $since)
            ->where(function ($q) {
                // 変更は「スタッフに関係する項目」だけ。新しく出た案件（created）はそのまま。
                // ⚠ **公開にした瞬間**も「新しい募集が出ました」として出す（2026-09-18 baba指摘
                //   「案件追加して公開にしたのに、最近の変更が15:44から増えない」）。
                //   created は**登録した時刻**なので、前に登録した案件を今日公開しても新しい行が出ず、
                //   スタッフから見ると「急に募集が増えたのに、お知らせが無い」状態だった。
                $q->where('action', 'created')
                    ->orWhere(fn ($qq) => $qq->where('action', 'updated')->whereIn('field', self::FIELDS))
                    ->orWhere(fn ($qq) => $qq->where('action', 'updated')->where('field', 'staff_published'));
            })
            ->orderByDesc('id')
            ->limit(self::LIMIT * 3)   // 出せない行を落としたあとで LIMIT に切るので少し多めに引く
            ->get();

        $out = [];
        foreach ($rows as $h) {
            $p = $projects[$h->project_id] ?? null;
            if (! $p) {
                continue;
            }

            // ⚠ 「新しく出た案件」は、いま公開中のものだけ知らせる。
            //   下書きのまま登録された案件を「案件が追加されました」と出すと、
            //   スタッフには見えない案件の話になってしまう。
            if ($h->action === 'created' && (! $p->staff_published || ! $p->is_recruiting)) {
                continue;
            }

            // 公開の切り替え（2026-09-18）。
            //   ・非公開 → 公開 ＝「新しい募集が出ました」として出す（created と同じ見せ方）。
            //   ・公開 → 非公開 ＝ **出さない**。募集が消えたことをわざわざ知らせない
            //     （調整中に戻しただけのことが多く、スタッフを不安にさせるだけ）。
            $action = $h->action;
            if ($h->action === 'updated' && $h->field === 'staff_published') {
                if ((string) $h->new_value !== self::PUBLISHED_WORD || ! $p->staff_published || ! $p->is_recruiting) {
                    continue;
                }
                $action = 'created';
            }

            $out[] = [
                'id' => $h->id,
                'projectId' => $h->project_id,
                'name' => (string) ($p->project_name ?: $h->project_name),
                'client' => (string) ($p->client ?? ''),
                'date' => optional($p->start_date)->format('Y-m-d'),
                'action' => $action,
                // 日本語名の正本は ProjectFieldLabels。記録した当時の名前が残っていればそれを使う。
                'label' => (string) ($h->field_label ?: ProjectFieldLabels::label((string) $h->field) ?: ''),
                'from' => (string) ($h->old_value ?? ''),
                'to' => (string) ($h->new_value ?? ''),
                'at' => optional($h->created_at)->format('Y-m-d H:i'),
                // 自分が関わっている案件か（＝「あなたの案件」と印を付ける）。
                'mine' => isset($mineSet[$h->project_id]),
            ];

            if (count($out) >= self::LIMIT) {
                break;
            }
        }

        return $out;
    }
}
