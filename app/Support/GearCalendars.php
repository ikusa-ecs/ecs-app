<?php

namespace App\Support;

use App\Models\GearCalendar;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 車・音響機材の予約（Googleのリソースカレンダーへの招待）の正本（2026-12-02 小沼さん）。
 *
 * 【決まり（再提案しない）】
 *  ・予約の「正」はGoogleカレンダー。ECSは予約の表を持たない。押さえる＝案件の予定にリソース（機材のカレンダー）を
 *    ゲスト（attendees）として足すだけ（会議室と同じ仕組み）。外す＝そのリソースだけ外す。
 *  ・台帳（どの機材がどのカレンダーか）は gear_calendars。kind＝audio（音響）／vehicle（車両・東京のIKUSAカー4台・2026-12-02）。
 *  ・Googleへは events.patch・sendUpdates=none。今のゲストを読んでから足す／外す＝人や他の機材は消さない（DirectorCalendarInvite と同じ流儀）。
 *  ・鍵＝押した人・開いた人の鍵（GoogleCalendarSync::tokenFor）。
 *
 * 【空きの見方】⚠ freeBusy ではなく、機材のカレンダーの events.list で見る。
 *   今の鍵の許可（scope）は calendar.events だけで、freeBusy はこの許可では断られることがあるため
 *   （新しい許可を全員にもらい直さずに済むように）。events.list なら「何の予定で埋まっているか」の題名も出せる。
 *
 * 【リソース側の予定と案件の結び方】機材のカレンダーに出る予定のIDは、元の予定（【東京】イベントなど）のIDと同じ
 *   （2026-12-02 gws で確かめた：7917217d6pjcvv4rmsbj69i4o1 が両方で同じ）。なので project_calendar_events.google_event_id で結ぶ。
 *   念のため iCalUID（「ID@google.com」）からも同じIDを取り出して結ぶ。
 */
final class GearCalendars
{
    public const KIND_AUDIO = 'audio';

    public const KIND_VEHICLE = 'vehicle';

    /** 種類 => 画面の名前。 */
    public const KINDS = [self::KIND_AUDIO => '音響機材', self::KIND_VEHICLE => '車両'];

    /** 種類 => 案件の列（「+」でつないだ選択肢）。車両＝移動（transport。「IKUSAカー2台」は need() で2台）。 */
    public const FIELDS = [self::KIND_AUDIO => 'audio_equipment', self::KIND_VEHICLE => 'transport'];

    /** 機材を押さえる対象にならない選択肢（会場の音響を使う・音響なし）。 */
    public const NOT_GEAR = ['会場音響', '不要', '車不要'];   // 車不要＝移動で「車はいらない」（12/3 小沼さん）

    /** 「要らない」をそのまま言っている選択肢（「不要（不要）」と重ねて出さない）。 */
    private const SAYS_NONE = ['不要', '車不要'];

    /**
     * 押さえる先の予定の順番。⚠ 招待先は1つだけ（ARENAのように予定が複数ある案件で、同じ機材を複数の予定に入れると
     * 自分どうしで重なって断られるため）。
     *  1. main＝拠点のイベントカレンダーの終日（ふつうの案件。今まで人が手で招待していた場所）
     *  2. office_copy＝ARENA案件の、拠点のイベントカレンダー側の終日コピー（拠点の人が見るカレンダー・日にち単位で機材と同じ）
     *  3. arena_allday＝ARENAイベントの終日
     *  4. arena_timed＝時刻つき（最後の手段）
     */
    public const TARGET_ORDER = [
        ProjectEventCalendar::KIND_MAIN,
        ProjectEventCalendar::KIND_OFFICE_COPY,
        ProjectEventCalendar::KIND_ARENA_ALLDAY,
        ProjectEventCalendar::KIND_ARENA_TIMED,
    ];

    /** 月の一覧で、機材のカレンダーを読んだ結果をとっておく秒数（同じ月を何度も開いてもGoogleを待たせない）。 */
    public const CACHE_SECONDS = 300;

    /** 押さえた／外したあと、一覧の読み取りをとっておかない秒数（機材カレンダーに載るまでのすき間・2026-12-18）。 */
    public const FRESH_SECONDS = 120;

    /** 返事の状態 => 画面の言葉。 */
    public const STATUS_TEXT = [
        'accepted' => '✅ 押さえ済み',
        'needsAction' => '⏳ 返事待ち',
        'tentative' => '△ 仮',
        'declined' => '❌ 断られた（重なり）',
    ];

    private const TZ = 'Asia/Tokyo';

    /** 機材の状態（gear_calendars.repair_status）。空＝使える。どれかなら空き一覧でグレー・押さえられない（12/3 小沼さん）。 */
    public const REPAIR_STATUSES = ['故障中', '修理中'];

    /**
     * 状態を変える（空＝使えるに戻す・期間も消す）。期間は $from〜$until（その日を含む・Y-m-d）。空＝はじまり／おわりを決めない。
     * 「何日から何日まで」（12/3 小沼さん）。
     */
    public static function setRepair(GearCalendar $gear, string $status, string $from = '', string $until = ''): void
    {
        $status = trim($status);
        if ($status !== '' && ! in_array($status, self::REPAIR_STATUSES, true)) {
            throw new RuntimeException('状態は「故障中」「修理中」か空です');
        }
        $day = function (string $v, string $what): ?string {
            $v = trim($v);
            if ($v === '') {
                return null;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
                throw new RuntimeException($what.'の日付が読めません');
            }

            return $v;
        };
        $f = $status === '' ? null : $day($from, 'いつから');
        $u = $status === '' ? null : $day($until, 'いつまで');
        if ($f && $u && $f > $u) {
            throw new RuntimeException('「いつまで」が「いつから」より前になっています');
        }
        $gear->update(['repair_status' => $status === '' ? null : $status, 'repair_from' => $f, 'repair_until' => $u]);
    }

    /** その日（Y-m-d）に故障中・修理中か。期間の空は「ずっと」。 */
    public static function repairOn(GearCalendar $gear, string $ymd): bool
    {
        if ((string) $gear->repair_status === '') {
            return false;
        }
        $f = $gear->repair_from?->format('Y-m-d');
        $u = $gear->repair_until?->format('Y-m-d');

        return ($f === null || $ymd >= $f) && ($u === null || $ymd <= $u);
    }

    /** 画面に出す言葉「修理中（12/5〜12/10）」。期間が無ければ「修理中」。使えるなら空。 */
    public static function repairText(GearCalendar $gear): string
    {
        if ((string) $gear->repair_status === '') {
            return '';
        }
        $f = $gear->repair_from?->format('n/j');
        $u = $gear->repair_until?->format('n/j');

        return $gear->repair_status.($f || $u ? '（'.($f ?? '').'〜'.($u ?? '').'）' : '');
    }

    /** $from〜$to（翌0時まで）のうち、故障中・修理中の日があれば その言葉。無ければ空。 */
    private static function repairBlock(GearCalendar $gear, Carbon $from, Carbon $to): string
    {
        for ($d = $from->copy(); $d->lt($to); $d->addDay()) {
            if (self::repairOn($gear, $d->format('Y-m-d'))) {
                return self::repairText($gear);
            }
        }

        return '';
    }

    // ===== 台帳 =====

    /** 台帳（拠点・種類で絞る。null＝絞らない）。並び＝拠点・sort・id。 */
    public static function all(?string $office = null, ?string $kind = self::KIND_AUDIO, bool $activeOnly = true): Collection
    {
        return GearCalendar::query()
            ->when($office !== null, fn ($q) => $q->where('office', $office))
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->when($activeOnly, fn ($q) => $q->where('active', true))
            ->orderBy('office')->orderBy('sort')->orderBy('id')
            ->get();
    }

    /**
     * 今ある行を直せるか。Administrator＝全部。管理者＝自分の拠点の行だけ（拠点も変えられない）。
     * ⚠ 2026-12-18 大阪の方が東京の14行を大阪の機材に書き換えてしまい、東京の空き一覧が空になった。
     */
    public static function canEditRow(GearCalendar $gear, ?Person $me): bool
    {
        if (! $me) {
            return false;
        }
        if ($me->permission === 'admin') {
            return true;
        }

        return $me->permission === 'manager'
            && $gear->office === (trim((string) $me->office) ?: OfficeScope::DEFAULT_OFFICE);
    }

    /** 台帳を1行足す／直す（設定画面から）。カレンダーIDは URL ごと貼られても中身だけ取り出す。 */
    public static function save(array $row, ?GearCalendar $gear = null): GearCalendar
    {
        $data = [
            'office' => mb_substr(trim((string) ($row['office'] ?? '')), 0, 50) ?: OfficeScope::DEFAULT_OFFICE,
            'kind' => array_key_exists((string) ($row['kind'] ?? ''), self::KINDS) ? (string) $row['kind'] : self::KIND_AUDIO,
            'label' => mb_substr(trim((string) ($row['label'] ?? '')), 0, 255),
            'option_label' => (($o = mb_substr(trim((string) ($row['option_label'] ?? '')), 0, 255)) === '') ? null : $o,
            'calendar_id' => self::cleanId((string) ($row['calendar_id'] ?? '')),
            'sort' => (int) ($row['sort'] ?? 0),
            'active' => (bool) ($row['active'] ?? true),
        ];
        if ($data['label'] === '' || $data['calendar_id'] === '') {
            throw new RuntimeException('機材の名前とカレンダーIDは必ず入れてください');
        }
        if ($gear) {
            $gear->update($data);

            return $gear;
        }

        return GearCalendar::create($data);
    }

    /** カレンダーIDの前後の空白を落とす。URLごと貼られたら ?cid= / ?src= の中身だけ（EventCalendars と同じ）。 */
    public static function cleanId(string $id): string
    {
        $id = trim($id);
        if (preg_match('/[?&](?:cid|src)=([^&]+)/', $id, $m)) {
            $id = urldecode($m[1]);
        }

        return mb_substr(trim($id), 0, 255);
    }

    // ===== 案件まわり =====

    /**
     * 車・音響を出す拠点＝案件を運営する拠点（巻き取りがあれば巻き取った拠点・無ければ登録した拠点・空は東京）。
     * 2026-12-25 🐞#24：登録した拠点だけを見ていて、東京が巻き取った名古屋の案件で東京の車が選べなかった。
     * ⚠ イベントカレンダーの登録先（EventCalendarTitle::office＝登録した拠点）とは別。
     * ⚠ 案件をまとめて回すときは shares を先に読んでおく（1件ずつ問い合わせないため）。
     */
    public static function officeOf(Project $project): string
    {
        return ContentOverlap::operatingOffice($project);
    }

    /** 案件の選択肢を「+」で分けたもの（空・重複を落とす）。 */
    public static function picks(Project $project, string $kind = self::KIND_AUDIO): array
    {
        $raw = (string) ($project->{self::FIELDS[$kind]} ?? '');

        return array_values(array_unique(array_filter(array_map('trim', explode('+', $raw)), fn ($v) => $v !== '')));
    }

    /**
     * 押さえるべき種類（その拠点の台帳に同じ名前の機材がある選択肢だけ）。会場音響・不要は外す。
     *
     * @param  Collection|null  $gears  その拠点の台帳（まとめて引いたもの）
     * @return list<string>
     */
    public static function wanted(Project $project, string $kind = self::KIND_AUDIO, ?Collection $gears = null): array
    {
        return array_keys(self::need($project, $kind, $gears));
    }

    /**
     * 押さえるべき種類 => 必要な台数（2026-12-02 車両を足したとき）。
     *  ・選択肢がそのまま台帳の名前と同じ＝1台（音響はすべてこれ＝今までと同じ動き）
     *  ・「IKUSAカー2台」のように「名前＋数字＋台」で、名前が台帳にある＝その台数（全角数字も可）
     *  ・同じ名前が2回出たら多いほう（「IKUSAカー+IKUSAカー2台」＝2台。足し算はしない）
     *  ・台帳に無いもの（電車・レンタカー・飛行機・会場音響・不要）は対象外
     *
     * @return array<string,int>
     */
    public static function need(Project $project, string $kind = self::KIND_AUDIO, ?Collection $gears = null): array
    {
        $gears ??= self::all(self::officeOf($project), $kind);
        $labels = self::labelsOf($gears, self::officeOf($project));
        $out = [];
        foreach (self::picks($project, $kind) as $o) {
            if (in_array($o, self::NOT_GEAR, true)) {
                continue;
            }
            // 号機名（「IKUSAカー1号・3号」＝2台）も読む（12/3 ①カレンダー→ECS で書く形）
            foreach (self::gearCount($o, $labels) as $name => $n) {
                $out[$name] = max($out[$name] ?? 0, $n);
            }
        }

        return $out;
    }

    /** その拠点の台帳の「結ぶ名前」（選択肢名）。 */
    private static function labelsOf(Collection $gears, string $office): array
    {
        return $gears->where('office', $office)->pluck('option_label')->filter()->map(fn ($v) => trim((string) $v))->unique()->values()->all();
    }

    /**
     * 「+」で分けた1つが車・機材の言葉なら 選択肢名 => 台数。違えば []（電車・レンタカー・会場音響など）。
     *  ・選択肢名そのもの（「IKUSAカー」）＝1台
     *  ・「IKUSAカー2台」＝2台（全角数字も可）
     *  ・号機名（「IKUSAカー1号・3号」「サンワ1号・CUBE」）＝号の数（選択肢名だけの部分は1台）。⚠ 知らない言葉が混じれば機材の言葉とみなさない
     *
     * @return array<string,int>
     */
    private static function gearCount(string $o, array $labels): array
    {
        $o = trim($o);
        if ($o === '' || in_array($o, self::NOT_GEAR, true)) {
            return [];
        }
        if (in_array($o, $labels, true)) {
            return [$o => 1];
        }
        if (preg_match('/^(.+?)\s*([0-9０-９]+)\s*台$/u', $o, $m) && in_array(trim($m[1]), $labels, true)) {
            return [trim($m[1]) => max(1, (int) mb_convert_kana($m[2], 'n'))];
        }
        $cur = null;
        $nums = [];
        $plain = [];
        foreach (explode('・', $o) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (in_array($part, $labels, true)) {
                $cur = $part;
                $plain[$part] = ($plain[$part] ?? 0) + 1;

                continue;
            }
            if (preg_match('/^(.*?)\s*([0-9０-９]+)\s*号$/u', $part, $m)) {
                $name = trim($m[1]) === '' ? $cur : trim($m[1]);   // 「3号」だけ＝前の選択肢の続き
                if ($name === null || ! in_array($name, $labels, true)) {
                    return [];
                }
                $cur = $name;
                $nums[$name][(int) mb_convert_kana($m[2], 'n')] = true;

                continue;
            }

            return [];
        }
        $out = [];
        foreach (array_unique(array_merge(array_keys($nums), array_keys($plain))) as $name) {
            $out[$name] = count($nums[$name] ?? []) + ($plain[$name] ?? 0);
        }

        return $out;
    }

    /** 台帳の名前の【N号】の N（全角数字も可）。号の無い機材は null。 */
    public static function numberOf(GearCalendar $g): ?int
    {
        return preg_match('/【\s*([0-9０-９]+)\s*号\s*】/u', (string) $g->label, $m) ? (int) mb_convert_kana($m[1], 'n') : null;
    }

    /**
     * 押さえている号機を、案件の欄に書く形にする（12/3 小沼さんが選んだ形）。
     * 選択肢名＋「N号」。同じ選択肢の号は「・」でまとめて選択肢名は1回だけ。号の無い機材は選択肢名だけ。違う選択肢どうしも「・」。
     * 例：「IKUSAカー1号・3号」「サンワ1号・CUBE」。並び＝台帳の順（選択肢の出てきた順・号は小さい順）。結ぶ名前の無い機材は書かない。
     *
     * @param  iterable<GearCalendar>  $held
     */
    public static function heldText(iterable $held): string
    {
        $by = [];
        foreach ($held as $g) {
            $opt = trim((string) $g->option_label);
            if ($opt === '') {
                continue;
            }
            $by[$opt] ??= ['nums' => [], 'plain' => 0];
            $n = self::numberOf($g);
            if ($n === null) {
                $by[$opt]['plain']++;
            } else {
                $by[$opt]['nums'][$n] = $n;
            }
        }
        $parts = [];
        foreach ($by as $opt => $x) {
            ksort($x['nums']);
            foreach (array_values($x['nums']) as $i => $n) {
                $parts[] = ($i === 0 ? $opt : '').$n.'号';
            }
            for ($i = 0; $i < $x['plain']; $i++) {
                $parts[] = $opt;
            }
        }

        return implode('・', $parts);
    }

    /**
     * 欄の新しい値。「+」で分け、車・機材の言葉（選択肢名・「IKUSAカーN台」・号機名）だけを $heldText に置き換える
     * （最初に出てきた場所に1回。無ければ最後に足す）。NOT_GEAR・電車・レンタカーなどはそのまま。
     * 書き換えが要らない（押さえ0台・同じ値）なら null。
     */
    public static function rewriteField(?string $current, string $heldText, array $labels, array $heldCounts = []): ?string
    {
        if ($heldText === '') {
            return null;   // 1台も押さえていない＝人が書いた「IKUSAカー2台」などの意図を消さない
        }
        $tokens = array_values(array_filter(array_map('trim', explode('+', (string) $current)), fn ($v) => $v !== '' && $v !== 'ー'));
        $out = [];
        $placed = false;
        foreach ($tokens as $t) {
            if ($count = self::gearCount($t, $labels)) {
                // 人が書いた「IKUSAカー2台」で、まだ足りない（1台だけ押さえた）ときは書き換えない
                // ＝「2台いる」が消えて「⚠ まだ 1/2台」が出なくなるのを防ぐ。足りたら号機名にする。
                if (preg_match('/台$/u', $t)) {
                    foreach ($count as $name => $n) {
                        if (($heldCounts[$name] ?? 0) < $n) {
                            return null;
                        }
                    }
                }
                if (! $placed) {
                    $out[] = $heldText;
                    $placed = true;
                }

                continue;
            }
            $out[] = $t;
        }
        if (! $placed) {
            $out[] = $heldText;
        }

        return $out === $tokens ? null : implode('+', $out);
    }

    /**
     * ① カレンダー → ECS（12/3 小沼さん）。押さえている号機（$gearIds・断られたものは除いて渡す）で、案件の欄を号機名に書き換える。
     * 書いたら新しい値、書かなかったら null（0台・同じ値・中止の案件）。
     *
     * ⚠ ふつうの保存の流れを通さない：Project::whereKey()->update() はモデルのイベント（saving/updated/saved）を起こさない
     *   ＝ 履歴の自動記録・CalendarSyncQueue（カレンダー直しの印）・あとで足す②（ECS→カレンダー）のフックが動かない
     *   ＝ ①で書いた値を②が送り返して行ったり来たりしない。履歴は下で「カレンダーから」として1行ずつ残す。
     *
     * @param  list<int|string>  $gearIds  押さえている機材のID（重なってよい）
     * @param  Collection  $gears  台帳（その拠点・その種類。ほかの拠点が混じっていても拠点で絞る）
     */
    public static function writeBack(Project $project, string $kind, array $gearIds, Collection $gears): ?string
    {
        if ($project->is_cancelled) {
            return null;
        }
        $office = self::officeOf($project);
        $mine = $gears->where('office', $office);
        $ids = array_flip(array_map('intval', $gearIds));
        $held = $mine->filter(fn ($g) => isset($ids[(int) $g->id]));
        $text = self::heldText($held);
        $field = self::FIELDS[$kind];
        $old = $project->getAttribute($field);
        $counts = $held->countBy(fn ($g) => trim((string) $g->option_label))->all();
        $new = self::rewriteField($old, $text, self::labelsOf($mine, $office), $counts);
        if ($new === null) {
            return null;
        }
        Project::whereKey($project->getKey())->update([$field => $new]);
        $project->setAttribute($field, $new);
        $project->syncOriginalAttribute($field);
        try {
            ProjectHistoryRecorder::recordFromCalendar($project, $field, $old, $new);
        } catch (\Throwable $e) {
            report($e);
        }

        return $new;
    }

    /**
     * /gear：month() で読んだ結果から、その月の案件の欄に書き戻す（Googleはもう呼ばない）。案件ID => 書いた値。
     * 案件の予定（main・前泊・ARENA・手でつないだ予定）とつながっている案件だけ（linkedIds）。
     * 同じGoogle予定に2つ以上の案件がつないであれば（手でつないだ連日など）、それぞれに書く（byProject が案件ごとに持つ）。
     * その拠点の機材が1台でも読めなかったら書かない（読めた分だけで書くと、載っている号を落とすため）。
     */
    public static function writeBackMonth(array $month, iterable $projects, string $kind): array
    {
        $linked = self::linkedIds($projects);
        $out = [];
        foreach ($projects as $p) {
            try {
                if (! isset($linked[(string) $p->id])) {
                    continue;
                }
                $mine = $month['gears']->where('office', self::officeOf($p));
                if ($mine->isEmpty() || $mine->contains(fn ($g) => isset($month['errors'][$g->id]))) {
                    continue;
                }
                $ids = collect($month['byProject'][(string) $p->id] ?? [])->reject(fn ($h) => $h['status'] === 'declined')->pluck('gear_id')->all();
                if (($new = self::writeBack($p, $kind, $ids, $mine)) !== null) {
                    $out[(string) $p->id] = $new;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /**
     * 毎朝1回（routes/console.php の Schedule）：今日以降の、カレンダーとつながっている案件の欄を書き戻す。
     * 鍵＝その案件の予定を登録した人（project_calendar_events.registered_by）。連携が無い・切れていれば飛ばす。
     * 同じ予定は1回だけ読む（音響・車で2回読まない・連日で同じ予定につないだ案件どうしでも）。
     *
     * @return array{projects:int, written:int, skipped:int, errors:int}
     */
    public static function writeBackDaily(): array
    {
        $res = ['projects' => 0, 'written' => 0, 'skipped' => 0, 'errors' => 0];
        if (! GoogleCalendarSync::configured()) {
            return $res;
        }
        $today = Carbon::now(self::TZ)->format('Y-m-d');
        $projects = Project::notCancelled()->with('shares')->whereDate('start_date', '>=', $today)
            ->whereIn('id', ProjectCalendarEvent::where('google_event_id', '!=', '')->select('project_id'))
            ->orderBy('start_date')->orderBy('id')->get();
        $tokens = [];
        $reads = [];
        $gearsOf = [];
        foreach ($projects as $p) {
            $res['projects']++;
            try {
                $records = ProjectCalendarEvent::where('project_id', $p->id)->get();
                $target = self::target($records);
                if (! $target || $records->contains('kind', ProjectEventCalendar::KIND_MANUAL)) {
                    $res['skipped']++;

                    continue;
                }
                $by = (string) ($target->registered_by ?: $records->pluck('registered_by')->filter()->first());
                if ($by !== '' && ! array_key_exists($by, $tokens)) {
                    $tokens[$by] = null;
                    $person = Person::find($by);
                    if ($person && \App\Models\GoogleCalendarLink::whereKey($person->id)->exists()) {
                        try {
                            $tokens[$by] = GoogleCalendarSync::tokenFor($person);
                        } catch (\Throwable $e) {
                            report($e);   // 連携が切れている＝その人の案件は飛ばす
                        }
                    }
                }
                $token = $by !== '' ? $tokens[$by] : null;
                if (! $token) {
                    $res['skipped']++;

                    continue;
                }
                $office = self::officeOf($p);
                foreach (array_keys(self::KINDS) as $kind) {
                    $gears = $gearsOf[$office.'|'.$kind] ??= self::all($office, $kind);
                    if ($gears->isEmpty()) {
                        continue;
                    }
                    $held = self::heldOn($token, $records, $gears, $reads);
                    $ids = array_column(array_filter($held, fn ($h) => $h['status'] !== 'declined'), 'gear_id');
                    if (self::writeBack($p, $kind, $ids, $gears) !== null) {
                        $res['written']++;
                    }
                }
            } catch (\Throwable $e) {
                report($e);
                $res['errors']++;
            }
        }

        return $res;
    }

    /** 案件の予定の控えのうち、機材を入れる先の1つ（TARGET_ORDER の順）。予定IDが無ければ null。 */
    public static function target(Collection $records): ?ProjectCalendarEvent
    {
        foreach (self::TARGET_ORDER as $kind) {
            $row = $records->first(fn ($r) => $r->kind === $kind && (string) $r->google_event_id !== '' && (string) $r->calendar_id !== '');
            if ($row) {
                return $row;
            }
        }

        return null;
    }

    /**
     * カレンダーの予定とつながっている案件のID（機材を入れる先の予定がある＝target が見つかる）。
     * つながっていない案件は、手でカレンダーに押さえてあってもECSからは見分けられない
     * → 「押さえ忘れ」ではなく「カレンダー未登録」として別に出す（2026-12-02 小沼さん）。
     *
     * @param  iterable<Project>  $projects
     * @return array<string, true>
     */
    public static function linkedIds(iterable $projects): array
    {
        $ids = [];
        foreach ($projects as $p) {
            $ids[] = (string) $p->id;
        }
        $out = [];
        if ($ids) {
            foreach (ProjectCalendarEvent::whereIn('project_id', $ids)->get()->groupBy('project_id') as $pid => $records) {
                if (self::target($records)) {
                    $out[(string) $pid] = true;
                }
            }
        }

        return $out;
    }

    /** 案件の予定のID（自分の予定は「埋まり」に数えない）。 */
    public static function eventIds(Collection $records): array
    {
        return $records->pluck('google_event_id')->map(fn ($v) => (string) $v)->filter()->unique()->values()->all();
    }

    /** 案件の日にち（JSTの0時〜翌0時）。連日イベントは日ごとに別の案件なので1日ぶん。 */
    public static function dayRange(Project $project): array
    {
        $from = Carbon::parse($project->start_date->format('Y-m-d'), self::TZ)->startOfDay();

        return [$from, $from->copy()->addDay()];
    }

    /**
     * 案件編集の「押さえている機材（カレンダーより）」ボックスの中身。
     * state＝ok／unregistered（カレンダー未登録）／manual（手で印だけ）／nodate。
     */
    public static function box(Person $me, Project $project, string $kind = self::KIND_AUDIO): array
    {
        $office = self::officeOf($project);
        $gears = self::all($office, $kind);
        $out = ['ok' => true, 'kind' => $kind, 'state' => 'ok', 'message' => '', 'office' => $office, 'held' => [], 'candidates' => [], 'picks' => self::picks($project, $kind)];
        if (! $project->start_date) {
            return ['state' => 'nodate', 'message' => '開催日が未定のため、機材を押さえられません'] + $out;
        }
        $records = ProjectCalendarEvent::where('project_id', $project->id)->get();
        if ($records->contains('kind', ProjectEventCalendar::KIND_MANUAL)) {
            return ['state' => 'manual', 'message' => 'この案件は「手で登録済み」の印だけで、カレンダーの予定とつながっていません。機材を押さえるには、予定をつないでください（カレンダー未登録の案件の画面の「🔗 手でつなぐ」）'] + $out;
        }
        $target = self::target($records);
        if (! $target) {
            return ['state' => 'unregistered', 'message' => '先にカレンダーに登録してください（機材は、カレンダーの案件の予定に招待して押さえます）'] + $out;
        }

        $token = GoogleCalendarSync::tokenFor($me);
        // 押さえているものは、ほかの拠点の車・機材でも出す（巻き取りを付ける前に元の拠点の車を押さえていたとき、外せるように）。
        $known = self::all(null, $kind);
        $out['held'] = self::heldOn($token, $records, $known);
        $heldIds = array_column($out['held'], 'gear_id');
        // 押さえている機材の、一覧のとっておきを捨てる（一覧が古いまま「⚠ まだ」でも、ここを開けば次は正しく出る・2026-12-18 水内さん）
        foreach ($known->whereIn('id', $heldIds) as $g) {
            self::forgetMonth($g, $project);
        }
        // ① カレンダー → ECS：載っている号機で欄を書き換える（断られたものは除く・0台や同じ値なら何もしない）。
        // synced＝画面の「移動・車両」「音響機材」のチェックも同じ値に入れ替えるため（保存し直したときに古い値で戻さないように）。
        try {
            $ids = array_column(array_filter($out['held'], fn ($h) => $h['status'] !== 'declined'), 'gear_id');
            if (($new = self::writeBack($project, $kind, $ids, $gears)) !== null) {
                $out['synced'] = ['field' => self::FIELDS[$kind], 'value' => $new];
                $out['picks'] = self::picks($project, $kind);
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $ours = self::eventIds($records);
        [$from, $to] = self::dayRange($project);
        if ($kind === self::KIND_VEHICLE && self::preStayRow($records)) {
            $from = $from->copy()->subDay();   // 前泊の日も空いているか（hold と同じ）
            $out['preStay'] = true;
        }

        // 号ごとの空き（同じ号を2回読まないよう、1回読んだらとっておく）
        $memo = [];
        $rowOf = function (GearCalendar $g) use (&$memo, $heldIds, $token, $from, $to, $ours): array {
            if (isset($memo[$g->id])) {
                return $memo[$g->id];
            }
            $row = ['gear_id' => $g->id, 'label' => $g->label, 'held' => in_array($g->id, $heldIds, true), 'free' => false, 'busy' => [], 'error' => '', 'repair' => ''];
            if (($rep = self::repairBlock($g, $from, $to)) !== '') {
                $row['repair'] = $rep;   // 「修理中（12/5〜12/10）」（チェック一覧で🔧つきで出す）
                $row['error'] = $rep.'のため使えません';   // その日が期間に入っていれば押さえる候補にしない（外すのはできる）
            } else {
                try {
                    $row['busy'] = array_column(self::busy($token, $g, $from, $to, $ours), 'summary');
                    $row['free'] = $row['busy'] === [];
                } catch (\Throwable $e) {
                    report($e);
                    $row['error'] = $e->getMessage();
                }
            }

            return $memo[$g->id] = $row;
        };

        foreach (self::need($project, $kind, $gears) as $opt => $n) {
            $rows = [];
            foreach ($gears->where('option_label', $opt) as $g) {
                $rows[] = $rowOf($g);
            }
            // need＝必要な台数（IKUSAカー2台なら2）／heldCount＝その種類で押さえている台数（断られたものも数える＝画面で❌が見える）
            $out['candidates'][] = ['option' => $opt, 'need' => $n, 'heldCount' => count(array_filter($rows, fn ($r) => $r['held'])), 'gears' => $rows];
        }

        // 車は「号」ごとのチェック一覧（12/3 小沼さん「号まで選択できるように」「複数台」）。
        // 保存されている移動の値にかかわらず、その拠点の車を全部出す（画面で移動を IKUSAカー に変えた直後でも選べるように）。
        // checkable＝チェックを付けられる（空いている）。押さえ済みは外せる。埋まり・故障/修理中・読めないものは付けられない。
        if ($kind === self::KIND_VEHICLE) {
            $status = collect($out['held'])->keyBy('gear_id');
            $out['checks'] = [];
            $others = $known->whereIn('id', $heldIds)->where('office', '!=', $office);   // ほかの拠点の、押さえている車（外すため）
            foreach ($gears->concat($others) as $g) {
                try {
                    $row = $rowOf($g);
                    $h = $status->get($g->id);
                    $row['option'] = (string) $g->option_label;
                    $row['status'] = $h['status'] ?? '';
                    $row['statusText'] = $h['statusText'] ?? '';
                    $row['checkable'] = $row['held'] || ($row['free'] && $row['error'] === '');
                    $out['checks'][] = $row;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $out;
    }

    /**
     * 案件の予定のゲストのうち、台帳の機材（＝押さえている機材）。予定IDのある控えをすべて読む（ARENAの別の予定に入っていても見えるように）。
     *
     * @return list<array{gear_id:int, label:string, option:string, status:string, statusText:string, kind:string}>
     */
    public static function heldOn(string $token, Collection $records, Collection $gears, array &$memo = []): array
    {
        $byMail = $gears->keyBy(fn ($g) => mb_strtolower($g->calendar_id));
        $out = [];
        foreach ($records as $row) {
            if ((string) $row->google_event_id === '' || (string) $row->calendar_id === '') {
                continue;
            }
            // $memo＝読んだ予定のゲストをとっておく（毎朝の書き戻しで、同じ予定を何度も読まない）
            $url = self::eventUrl($row);
            if (! array_key_exists($url, $memo)) {
                $got = Http::withToken($token)->get($url);
                if (! $got->successful()) {
                    throw new RuntimeException(self::errorText($got->status(), 'read'));
                }
                $memo[$url] = (array) ($got->json('attendees') ?? []);
            }
            foreach ($memo[$url] as $a) {
                $g = $byMail->get(mb_strtolower((string) ($a['email'] ?? '')));
                if (! $g) {
                    continue;
                }
                $st = (string) ($a['responseStatus'] ?? 'needsAction');
                $out[] = ['gear_id' => $g->id, 'label' => $g->label, 'option' => (string) $g->option_label, 'status' => $st,
                    'statusText' => self::STATUS_TEXT[$st] ?? $st, 'kind' => (string) $row->kind];
            }
        }

        return $out;
    }

    /**
     * その機材が、その時間に埋まっている予定（自分の案件の予定・断った予定・取り消された予定・「予定なし」扱いは除く）。
     *
     * @param  list<string>  $ours  自分の案件の予定ID
     * @return list<array{id:string, summary:string}>
     */
    public static function busy(string $token, GearCalendar $gear, Carbon $from, Carbon $to, array $ours = []): array
    {
        $out = [];
        foreach (self::fetch($token, $gear->calendar_id, $from, $to) as $item) {
            try {
                $ev = self::normalize($item, $gear->calendar_id);
                if (in_array($ev['id'], $ours, true) || in_array($ev['baseId'], $ours, true)) {
                    continue;
                }
                if ($ev['status'] === 'declined' || $ev['cancelled'] || $ev['transparent']) {
                    continue;
                }
                // Googleは終日の予定を「そのカレンダーの時間帯」で探す。時間帯が日本でないカレンダー（3号・4号・CUBE）では
                // 前の日の終日の予定まで返ってくるので、日付で確かめる（2026-12-25 🐞#23：前日の予定で「埋まり」になっていた）。
                if ($ev['start'] !== null && $ev['end'] !== null
                    && ($ev['end'] <= $from->format('Y-m-d') || $ev['start'] >= $to->format('Y-m-d'))) {
                    continue;
                }
                $out[] = ['id' => $ev['id'], 'summary' => $ev['summary']];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /**
     * 押さえる（案件の予定に機材を招待）。押す直前にもう一度空きを確かめる（取り合い防止）。
     *
     * @return array{ok:bool, status:string, statusText:string, already:bool}
     */
    public static function hold(Person $me, Project $project, GearCalendar $gear): array
    {
        [$records, $target] = self::targetOrFail($project, $gear);
        $token = GoogleCalendarSync::tokenFor($me);
        [$from, $to] = self::dayRange($project);
        // 車は前泊の日も要る（12/3 小沼さん）。前泊の予定があれば、前日も空きを確かめて、そちらにも招待する。
        $pre = $gear->kind === self::KIND_VEHICLE ? self::preStayRow($records) : null;
        if ($pre) {
            $from = $from->copy()->subDay();
        }
        if (($rep = self::repairBlock($gear, $from, $to)) !== '') {
            throw new RuntimeException('「'.$gear->label.'」は'.$rep.'です。ほかの号機を選んでください');
        }
        $busy = self::busy($token, $gear, $from, $to, self::eventIds($records));
        if ($busy) {
            throw new RuntimeException('「'.$gear->label.'」は、もう埋まっています（'.implode('／', array_column($busy, 'summary')).'）。ほかの号機を選んでください');
        }

        $url = self::eventUrl($target);
        $mail = mb_strtolower($gear->calendar_id);
        $already = self::invite($token, $url, $gear);
        if ($pre) {
            self::invite($token, self::eventUrl($pre), $gear);
        }
        if (! $already) {
            self::history($project, null, $gear->label);
        }
        // もう入っていても捨てる（一覧が古いまま「⚠ まだ」と出ていても、ここで押せば直る・2026-12-18 水内さん）
        self::forgetMonth($gear, $project);
        $st = self::statusOn($token, $url, $mail);

        return ['ok' => true, 'status' => $st, 'statusText' => self::STATUS_TEXT[$st] ?? $st, 'already' => $already];
    }

    /** 予定に機材を招待する（もう入っていれば何もしない）。もう入っていたか を返す。 */
    private static function invite(string $token, string $url, GearCalendar $gear): bool
    {
        $got = Http::withToken($token)->get($url);
        if (! $got->successful()) {
            throw new RuntimeException(self::errorText($got->status(), 'read'));
        }
        $now = (array) ($got->json('attendees') ?? []);
        $mail = mb_strtolower($gear->calendar_id);
        if (collect($now)->contains(fn ($a) => mb_strtolower((string) ($a['email'] ?? '')) === $mail)) {
            return true;
        }
        $now[] = ['email' => $gear->calendar_id, 'resource' => true];
        $res = Http::withToken($token)->patch($url.'?sendUpdates=none', ['attendees' => array_values($now)]);
        if (! $res->successful()) {
            throw new RuntimeException(self::errorText($res->status(), 'write'));
        }

        return false;
    }

    /** 前泊の日の予定の控え（予定IDのあるもの）。無ければ null。 */
    public static function preStayRow(Collection $records): ?ProjectCalendarEvent
    {
        return $records->first(fn ($r) => $r->kind === ProjectEventCalendar::KIND_PRE_STAY
            && (string) $r->google_event_id !== '' && (string) $r->calendar_id !== '');
    }

    /** 外す（指定の機材だけ。人や他の機材は消さない）。案件の予定のどれに入っていても外す。 */
    public static function release(Person $me, Project $project, GearCalendar $gear): array
    {
        $records = ProjectCalendarEvent::where('project_id', $project->id)->get();
        $token = GoogleCalendarSync::tokenFor($me);
        $mail = mb_strtolower($gear->calendar_id);
        $removed = 0;
        foreach ($records as $row) {
            if ((string) $row->google_event_id === '' || (string) $row->calendar_id === '') {
                continue;
            }
            $url = self::eventUrl($row);
            $got = Http::withToken($token)->get($url);
            if (! $got->successful()) {
                throw new RuntimeException(self::errorText($got->status(), 'read'));
            }
            $now = (array) ($got->json('attendees') ?? []);
            $keep = array_values(array_filter($now, fn ($a) => mb_strtolower((string) ($a['email'] ?? '')) !== $mail));
            if (count($keep) === count($now)) {
                continue;
            }
            $res = Http::withToken($token)->patch($url.'?sendUpdates=none', ['attendees' => $keep]);
            if (! $res->successful()) {
                throw new RuntimeException(self::errorText($res->status(), 'write'));
            }
            $removed++;
        }
        if ($removed > 0) {
            self::history($project, $gear->label, null);
            self::forgetMonth($gear, $project);
        }

        return ['ok' => true, 'removed' => $removed];
    }

    /**
     * 外した号を案件の欄から消す（空き一覧の「外す」＝取り消し・2026-12-18 小沼さん「おさえたけどやっぱりわからないから戻そう」）。
     *  例「IKUSAカー1号・3号」から1号 →「IKUSAカー3号」／「IKUSAカー1号」から1号 →「IKUSAカー」（種類は残す＝要るかどうかは変えない）
     *  ／「電車+IKUSAカー1号」→「電車+IKUSAカー」。号の無い1台だけの機材（CUBE）はそのまま。
     * 書いたら新しい値、何も変えなければ null。①と同じく保存のフックを通さない（②で押さえ直さない）。履歴は残す。
     */
    public static function dropFromField(Project $project, GearCalendar $gear): ?string
    {
        $kind = $gear->kind;
        $field = self::FIELDS[$kind] ?? null;
        $opt = trim((string) $gear->option_label);
        $n = self::numberOf($gear);
        if (! $field || $opt === '' || $n === null) {
            return null;
        }
        $old = (string) $project->getAttribute($field);
        $tokens = [];
        foreach (explode('+', $old) as $t) {
            $t = trim($t);
            if ($t === '') {
                continue;
            }
            $parts = [];   // [名前, 号 or null]
            $cur = '';
            foreach (array_map('trim', explode('・', $t)) as $p) {
                if (preg_match('/^(.*?)\s*([0-9０-９]+)\s*号$/u', $p, $m)) {
                    $cur = trim($m[1]) !== '' ? trim($m[1]) : $cur;
                    $parts[] = [$cur, (int) mb_convert_kana($m[2], 'n')];
                } else {
                    $cur = $p;
                    $parts[] = [$p, null];
                }
            }
            $had = (bool) array_filter($parts, fn ($x) => $x[0] === $opt);
            $parts = array_values(array_filter($parts, fn ($x) => ! ($x[0] === $opt && $x[1] === $n)));
            if ($had && ! array_filter($parts, fn ($x) => $x[0] === $opt)) {
                $parts[] = [$opt, null];   // 号が全部なくなった＝種類だけ残す
            }
            $text = [];
            $prev = null;
            foreach ($parts as [$name, $num]) {
                $text[] = $num === null ? $name : (($prev === $name ? '' : $name).$num.'号');
                $prev = $name;
            }
            $tokens[] = implode('・', $text);
        }
        $new = implode('+', array_values(array_unique($tokens)));
        if ($new === $old) {
            return null;
        }
        Project::whereKey($project->getKey())->update([$field => $new]);
        $project->setAttribute($field, $new);
        $project->syncOriginalAttribute($field);
        try {
            ProjectHistoryRecorder::recordFromCalendar($project, $field, $old, $new);
        } catch (\Throwable $e) {
            report($e);
        }

        return $new;
    }

    /**
     * ② ECS → カレンダー（12/3 小沼さん）。保存で移動・音響の欄が変わったら、保存した人の名義で押さえ直す。
     *  ・動かすのは「号まで決まっている」機材だけ（「IKUSAカー1号」「サンワ2号」、号の無い1台だけの機材＝「CUBE」）。
     *  ・「IKUSAカー」「IKUSAカー2台」「サンワ」（3台ある）のように、どれか決まっていない書き方では何もしない＝押さえている号も外さない。
     *  ・変わった分だけ動かす：新しく書いた号＝押さえる／消した号＝外す（ほかの欄・手で足したゲストは触らない）。
     *  ・⚠ ①（カレンダー→ECS）は Project::whereKey()->update() で書くので、ここ（保存の入口）は通らない＝行ったり来たりしない。
     *
     * @param  array<string,?string>  $old  欄 => 保存する前の値（音響・移動のうち渡したものだけ見る）
     * @return list<string> 画面に出す知らせ（空＝カレンダーは触っていない）
     */
    public static function pushOnSave(?Person $me, Project $project, array $old): array
    {
        if ($project->is_cancelled || ! $project->start_date) {
            return [];
        }
        $office = self::officeOf($project);
        $plans = [];
        foreach (self::FIELDS as $kind => $field) {
            if (! array_key_exists($field, $old) || (string) $old[$field] === (string) $project->getAttribute($field)) {
                continue;
            }
            $gears = self::all($office, $kind)->where('office', $office);
            [$was, $wasLoose] = self::specified($old[$field], $gears);
            [$now, $loose] = self::specified($project->getAttribute($field), $gears);
            $add = array_diff_key($now, $was);
            $drop = array_filter(array_diff_key($was, $now), fn ($g) => ! isset($loose[trim((string) $g->option_label)]));
            // 「IKUSAカー2台」→「電車」のように、どの号か書いていなかった種類を丸ごとやめた＝その種類で押さえているものを全部外す
            // （外さないと、次に開いたとき①で「電車+IKUSAカー1号・2号」に戻ってしまう）
            $named = $loose + array_flip(array_map(fn ($g) => trim((string) $g->option_label), $now));
            $gone = array_diff_key($wasLoose, $named);
            if ($add || $drop || $gone) {
                $plans[] = [$add, $drop, $gone, $gears];
            }
        }
        if (! $plans || ! GoogleCalendarSync::configured()) {
            return [];
        }
        if (! $me || ! GoogleCalendarLink::whereKey($me->id)->exists()) {
            return ['車・機材のカレンダーには反映していません（Googleカレンダーと連携すると、カレンダーにも反映されます）'];
        }

        $done = [];
        $errors = [];
        foreach ($plans as [$add, $drop, $gone, $gears]) {
            if ($gone) {
                try {
                    $records = ProjectCalendarEvent::where('project_id', $project->id)->get();
                    foreach (self::heldOn(GoogleCalendarSync::tokenFor($me), $records, $gears) as $h) {
                        if (isset($gone[$h['option']])) {
                            $drop[(int) $h['gear_id']] = $gears->firstWhere('id', $h['gear_id']);
                        }
                    }
                } catch (\Throwable $e) {
                    $errors[] = 'カレンダーを読めず、外せませんでした（'.$e->getMessage().'）';
                }
            }
            foreach (array_filter($drop) as $g) {
                try {
                    if (self::release($me, $project, $g)['removed'] > 0) {
                        $done[] = '外した：'.$g->label;
                    }
                } catch (\Throwable $e) {
                    $errors[] = '「'.$g->label.'」を外せませんでした（'.$e->getMessage().'）';
                }
            }
            foreach ($add as $g) {
                try {
                    if (! self::hold($me, $project, $g)['already']) {
                        $done[] = '押さえた：'.$g->label;
                    }
                } catch (\Throwable $e) {
                    $errors[] = '「'.$g->label.'」を押さえられませんでした（'.$e->getMessage().'）';
                }
            }
        }
        $out = $done ? ['カレンダーにも反映しました（'.implode('／', $done).'）'] : [];

        return array_merge($out, $errors);
    }

    /**
     * 欄の値から「どれか決まっている」機材（ID => 機材）と、「どれか決まっていない」選択肢名（名前 => true）。
     *  ・「IKUSAカー1号・3号」＝1号と3号／「サンワ1号・CUBE」＝サンワ1号とCUBE（CUBEは1台だけなので決まっている）
     *  ・「IKUSAカー」「IKUSAカー2台」「サンワ」（2台以上ある）＝決まっていない
     *  ・台帳に無い号（「IKUSAカー9号」）・電車などは無視
     *
     * @return array{0:array<int,GearCalendar>, 1:array<string,bool>}
     */
    private static function specified(?string $value, Collection $gears): array
    {
        $labels = $gears->pluck('option_label')->filter()->map(fn ($v) => trim((string) $v))->unique()->values()->all();
        $byLabel = $gears->groupBy(fn ($g) => trim((string) $g->option_label));
        $picked = [];
        $loose = [];
        $one = function (string $name) use ($byLabel, &$picked, &$loose): void {
            $list = $byLabel->get($name, collect());
            if ($list->count() === 1) {
                $picked[(int) $list->first()->id] = $list->first();
            } else {
                $loose[$name] = true;
            }
        };
        foreach (explode('+', (string) $value) as $t) {
            $t = trim($t);
            if (! self::gearCount($t, $labels)) {
                continue;   // 機材の言葉でない（電車・会場音響・知らない言葉まじり）
            }
            if (preg_match('/^(.+?)\s*[0-9０-９]+\s*台$/u', $t, $m)) {
                $loose[trim($m[1])] = true;

                continue;
            }
            $cur = null;
            foreach (explode('・', $t) as $part) {
                $part = trim($part);
                if (in_array($part, $labels, true)) {
                    $cur = $part;
                    $one($part);

                    continue;
                }
                if (preg_match('/^(.*?)\s*([0-9０-９]+)\s*号$/u', $part, $m)) {
                    $cur = trim($m[1]) === '' ? $cur : trim($m[1]);
                    $n = (int) mb_convert_kana($m[2], 'n');
                    $g = $byLabel->get((string) $cur, collect())->first(fn ($x) => self::numberOf($x) === $n);
                    if ($g) {
                        $picked[(int) $g->id] = $g;
                    }
                }
            }
        }

        return [$picked, $loose];
    }

    // ===== 月の一覧（/gear）・食い違い・アサイン表の印 =====

    /**
     * 月の機材の埋まりを読む（開いた人の鍵・機材ごとに数分とっておく）。
     *
     * @return array{gears:Collection, days:list<string>, events:array<int, list<array>>, errors:array<int,string>, byProject:array<string, list<array>>}
     */
    public static function month(string $token, string $ym, ?string $office, string $kind = self::KIND_AUDIO, int $pad = 0): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym.'-01', self::TZ)->startOfDay();
        $end = $start->copy()->addMonthNoOverflow()->startOfMonth();
        $days = [];
        for ($d = $start->copy(); $d->lt($end); $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }
        // pad＝前後の月を何日ぶん一緒に読むか（空き一覧の表で前後を見ながら決めるため・12/3 小沼さん）。
        // days はその月だけのまま（食い違いの判定は月の中だけ）。表に出す日は viewDays。
        $pad = max(0, min(7, $pad));
        $from = $start->copy()->subDays($pad);
        $to = $end->copy()->addDays($pad);
        $viewDays = [];
        for ($d = $from->copy(); $d->lt($to); $d->addDay()) {
            $viewDays[] = $d->format('Y-m-d');
        }
        $gears = self::all($office, $kind);
        $events = [];
        $errors = [];
        foreach ($gears as $g) {
            $events[$g->id] = [];
            try {
                $key = self::monthKey($g->calendar_id, $ym, $pad);
                $items = Cache::get($key);
                if (! is_array($items)) {
                    $items = self::fetch($token, $g->calendar_id, $from, $to);
                    // ⚠ 失敗はとっておかない。押さえた／外したすぐあと（FRESH_SECONDS）もとっておかない＝
                    //   Googleの機材カレンダーに載るまで数秒かかるので、そのすき間に読んだ古い結果を5分使い回さないため
                    //   （2026-12-18 水内さん「押さえたのに一覧ではまだ、空きを見て押さえるを押すともう押さえている」）。
                    if (! Cache::has($key.':fresh')) {
                        Cache::put($key, $items, self::CACHE_SECONDS);
                    }
                }
                foreach ($items as $item) {
                    try {
                        $ev = self::normalize($item, $g->calendar_id);
                        if (! $ev['cancelled']) {
                            $events[$g->id][] = $ev;
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
                $errors[$g->id] = $e->getMessage();
            }
        }

        // 予定ID → 案件（ECSが覚えている予定）。
        $ids = collect($events)->flatten(1)->flatMap(fn ($ev) => [$ev['id'], $ev['baseId']])->filter()->unique()->values()->all();
        $rows = $ids ? ProjectCalendarEvent::whereIn('google_event_id', $ids)->get(['project_id', 'google_event_id']) : collect();
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $r->google_event_id][] = (string) $r->project_id;
        }
        $byProject = [];
        foreach ($events as $gid => $list) {
            foreach ($list as $i => $ev) {
                $pids = array_values(array_unique(array_merge($map[$ev['id']] ?? [], $map[$ev['baseId']] ?? [])));
                $events[$gid][$i]['projects'] = $pids;
                foreach ($pids as $pid) {
                    $byProject[$pid][] = ['gear_id' => $gid, 'status' => $ev['status'], 'event' => $ev['id']];
                }
            }
        }

        return ['gears' => $gears, 'days' => $days, 'viewDays' => $viewDays, 'events' => $events, 'errors' => $errors, 'byProject' => $byProject];
    }

    /**
     * 食い違い（週1の見比べの代わり）。
     *  a＝案件で選んだ機材の種類を、必要な台数ぶん押さえていない（音響は1台・IKUSAカー2台なら2台。断られたものも数える＝d で出る）
     *  b＝同じ機材が同じ日に2件以上
     *  c＝中止（キャンセル）の案件の予定に機材が入ったまま
     *  d＝押さえが断られた（declined）まま
     *
     * @param  iterable<Project>  $projects  その月の案件（DirectorCalendarInvite::projectsOf と同じ流儀で選んだもの）
     * @return list<array{type:string, typeText:string, day:string, text:string, project_id:?string}>
     */
    public static function mismatches(array $month, iterable $projects, string $kind = self::KIND_AUDIO): array
    {
        $gears = $month['gears']->keyBy('id');
        $out = [];
        $linked = self::linkedIds($projects);

        // a：選んだのに押さえていない
        foreach ($projects as $p) {
            try {
                if (! $gears->contains('office', self::officeOf($p))) {
                    continue;   // その拠点の機材を読んでいない（拠点で絞った月の一覧）
                }
                // e：カレンダーの予定とつながっていない＝押さえたか分からない（押さえ忘れとは言わない）
                if (! isset($linked[(string) $p->id])) {
                    $opts = array_keys(self::need($p, $kind, $month['gears']));
                    if ($opts && $p->start_date) {
                        $out[] = self::issue('e', $p->start_date->format('Y-m-d'), self::name($p).'：「'.implode('・', $opts).'」を選んでいますが、案件がカレンダーの予定とつながっていないため、押さえたか分かりません', (string) $p->id);
                    }

                    continue;
                }
                $held = collect($month['byProject'][(string) $p->id] ?? []);
                foreach (self::need($p, $kind, $month['gears']) as $opt => $n) {
                    // 押さえている台数＝その種類の機材の数（同じ機材が2つの予定に入っていても1台。断られたものは d で出すのでここでは数える）
                    $has = $held->filter(fn ($h) => (string) optional($gears->get($h['gear_id']))->option_label === $opt)->pluck('gear_id')->unique()->count();
                    $err = $gears->where('option_label', $opt)->contains(fn ($g) => isset($month['errors'][$g->id]));
                    if ($has < $n && ! $err) {
                        $text = $has === 0 && $n === 1
                            ? '：「'.$opt.'」を選んでいるのに、カレンダーで押さえていません'
                            : '：「'.$opt.'」が'.$n.'台必要なのに、カレンダーで押さえているのは'.$has.'台です';
                        $out[] = self::issue('a', $p->start_date->format('Y-m-d'), self::name($p).$text, (string) $p->id);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $cancelled = Project::whereIn('id', array_keys($month['byProject']))->get()->keyBy(fn ($p) => (string) $p->id);
        foreach ($month['events'] as $gid => $list) {
            $g = $gears->get($gid);
            if (! $g) {
                continue;
            }
            // b：同じ日に2件以上（断られた予定は数えない）
            $perDay = [];
            foreach ($list as $ev) {
                if ($ev['status'] === 'declined' || $ev['transparent']) {
                    continue;
                }
                foreach ($ev['days'] as $d) {
                    $perDay[$d][] = $ev['summary'];
                }
            }
            foreach ($perDay as $d => $titles) {
                if (count($titles) >= 2 && in_array($d, $month['days'], true)) {
                    $out[] = self::issue('b', $d, '「'.$g->label.'」が同じ日に'.count($titles).'件：'.implode('／', $titles), null);
                }
            }
            foreach ($list as $ev) {
                try {
                    $day = $ev['days'][0] ?? '';
                    // c：中止の案件に入ったまま
                    foreach ($ev['projects'] ?? [] as $pid) {
                        $p = $cancelled->get($pid);
                        if ($p && $p->is_cancelled && $ev['status'] !== 'declined') {
                            $out[] = self::issue('c', $day, '中止の案件の予定に「'.$g->label.'」が入ったまま：'.$ev['summary'], $pid);
                        }
                    }
                    // d：断られたまま
                    if ($ev['status'] === 'declined') {
                        $out[] = self::issue('d', $day, '「'.$g->label.'」の押さえが断られたまま（重なり）：'.$ev['summary'], $ev['projects'][0] ?? null);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        usort($out, fn ($x, $y) => [$x['day'], $x['type']] <=> [$y['day'], $y['type']]);

        return $out;
    }

    /** 食い違いの種類 => 画面の言葉。 */
    public const ISSUE_TEXT = [
        'a' => '押さえ忘れ',
        'b' => '同じ日に重なり',
        'c' => '中止なのに入ったまま',
        'd' => '断られたまま',
        'e' => 'カレンダー未登録',
    ];

    /**
     * アサイン表の音響のマスに付ける印（2026-12-02 小沼さん「アサイン表は印だけで」）。
     * 案件ID => [{option, ok, title}]。ok＝その種類の機材を押さえ済み（accepted）。
     *
     * @param  iterable<Project>  $projects
     */
    public static function marks(array $month, iterable $projects, string $kind = self::KIND_AUDIO): array
    {
        $gears = $month['gears']->keyBy('id');
        $out = [];
        $linked = self::linkedIds($projects);
        foreach ($projects as $p) {
            try {
                if (! $gears->contains('office', self::officeOf($p))) {
                    continue;
                }
                $held = collect($month['byProject'][(string) $p->id] ?? []);
                foreach (self::need($p, $kind, $month['gears']) as $opt => $n) {
                    // つながっていない案件＝押さえたか分からない（⚠️ではなく🔗）
                    if (! isset($linked[(string) $p->id])) {
                        $out[(string) $p->id][] = ['option' => $opt, 'ok' => false, 'unlinked' => true, 'need' => $n, 'held' => 0,
                            'title' => $opt.'：案件がカレンダーの予定とつながっていないため、押さえたか分かりません（カレンダー未登録の案件の画面でつなげます）'];

                        continue;
                    }
                    $mine = $held->filter(fn ($h) => (string) optional($gears->get($h['gear_id']))->option_label === $opt);
                    if ($gears->where('option_label', $opt)->contains(fn ($g) => isset($month['errors'][$g->id]))) {
                        continue;   // 読めなかった機材がある種類は、印を出さない
                    }
                    // ok＝押さえ済み（accepted）の台数が必要な台数に届いている。音響は必要1台なので今までと同じ。
                    $okCount = $mine->filter(fn ($h) => $h['status'] === 'accepted')->pluck('gear_id')->unique()->count();
                    $ok = $okCount >= $n;
                    $names = $mine->unique('gear_id')->map(fn ($h) => $gears->get($h['gear_id'])->label.'（'.(self::STATUS_TEXT[$h['status']] ?? $h['status']).'）')->values()->all();
                    $out[(string) $p->id][] = [
                        'option' => $opt, 'ok' => $ok, 'need' => $n, 'held' => $okCount,
                        'title' => $opt.($n > 1 ? '（'.$n.'台必要・押さえ'.$okCount.'台）' : '').'：'.($names ? implode('・', $names) : 'カレンダーで押さえていません'),
                    ];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /**
     * 案件ごとの押さえ状況（空き一覧の「案件ごと」の表）。2026-12-03 小沼さん
     * 「必要ないものなのか、まだ押さえられていないのかも分かるようにしたい」。
     *  ok＝押さえ済み／todo＝まだ（台数不足も）／unlinked＝カレンダー未登録で分からない／
     *  none＝不要（会場音響・電車など台帳に無い選択肢だけ）／blank＝未記入（要るか要らないか未定）／unknown＝読めず・台帳なし
     *
     * @param  array  $marks  marks() の結果（その種類の分）
     * @return list<array{cls:string,text:string,title:string}>
     */
    public static function chips(Project $project, string $kind, array $marks): array
    {
        $picks = self::picks($project, $kind);
        // オンラインの案件は車がいらない＝移動が空でも「未記入」にしない（12/3 小沼さん）。案件のデータは書き換えない。
        if (! $picks && $kind === self::KIND_VEHICLE && str_contains((string) $project->format, 'オンライン')) {
            return [['cls' => 'none', 'text' => '不要（オンライン）', 'title' => 'オンラインの案件なので車はいりません（移動は空のまま）']];
        }
        if (! $picks) {
            return [['cls' => 'blank', 'text' => '未記入', 'title' => '案件編集で「'.self::KINDS[$kind].'」が選ばれていません（要るか要らないか、まだ決まっていない）']];
        }
        $mine = $marks[(string) $project->id] ?? [];
        $out = [];
        foreach ($mine as $m) {
            $label = $m['option'].($m['need'] > 1 ? ' '.$m['held'].'/'.$m['need'].'台' : '');
            $cls = ! empty($m['unlinked']) ? 'unlinked' : ($m['ok'] ? 'ok' : 'todo');
            $out[] = ['cls' => $cls, 'text' => ['ok' => '✅ ', 'todo' => '⚠ まだ ', 'unlinked' => '🔗 '][$cls].$label, 'title' => $m['title']];
        }
        if (! $out) {
            if (self::need($project, $kind)) {
                return [['cls' => 'unknown', 'text' => '？ '.implode('+', $picks), 'title' => 'カレンダーが読めなかったか、この拠点の台帳に無いため確かめられません']];
            }

            $text = array_diff($picks, self::SAYS_NONE) ? '不要（'.implode('+', $picks).'）' : '不要';

            return [['cls' => 'none', 'text' => $text, 'title' => '押さえる機材・車はありません（会場音響・電車など）']];
        }

        return $out;
    }

    // ===== 下まわり =====

    /** 機材のカレンダーの予定を読む（singleEvents）。読めなければ日本語の理由で止める。 */
    public static function fetch(string $token, string $calendarId, Carbon $from, Carbon $to): array
    {
        $items = [];
        $page = null;
        for ($i = 0; $i < 10; $i++) {
            $res = Http::withToken($token)->get(ProjectEventCalendar::eventsUrl($calendarId), array_filter([
                'timeMin' => $from->copy()->setTimezone(self::TZ)->format('Y-m-d\TH:i:sP'),
                'timeMax' => $to->copy()->setTimezone(self::TZ)->format('Y-m-d\TH:i:sP'),
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => 250,
                'pageToken' => $page,
            ]));
            if (! $res->successful()) {
                throw new RuntimeException(self::errorText($res->status(), 'gear'));
            }
            $items = array_merge($items, (array) ($res->json('items') ?? []));
            $page = $res->json('nextPageToken');
            if (! $page) {
                break;
            }
        }

        return $items;
    }

    /**
     * 予定1件を扱いやすい形に。start／end＝始まりの日と終わりの次の日（JST・読めなければ null）。days＝かかっている日（JST・終わりの日は含めない。0時ちょうど終わりの時刻つきも同じ）。
     * status＝機材自身の返事（accepted／declined など）。
     */
    public static function normalize(array $item, string $calendarId): array
    {
        $id = (string) ($item['id'] ?? '');
        $uid = (string) ($item['iCalUID'] ?? '');
        $base = $uid !== '' ? preg_replace('/@google\.com$/', '', $uid) : $id;
        $start = self::dayOf($item['start'] ?? [], false);
        $end = self::dayOf($item['end'] ?? [], true);
        $days = [];
        if ($start) {
            $d = Carbon::parse($start, self::TZ);
            $last = $end ? Carbon::parse($end, self::TZ) : $d->copy()->addDay();
            for ($n = 0; $d->lt($last) && $n < 62; $d->addDay(), $n++) {
                $days[] = $d->format('Y-m-d');
            }
            if (! $days) {
                $days[] = $start;
            }
        }
        $mail = mb_strtolower($calendarId);
        $self = collect((array) ($item['attendees'] ?? []))->first(fn ($a) => ! empty($a['self']) || mb_strtolower((string) ($a['email'] ?? '')) === $mail);

        return [
            'id' => $id,
            'baseId' => (string) $base,
            'summary' => trim((string) ($item['summary'] ?? '')) ?: '（題名なし）',
            'start' => $start,
            'end' => $start === null ? null : max($end ?? '', Carbon::parse($start, self::TZ)->addDay()->format('Y-m-d')),
            'days' => $days,
            'status' => (string) ($self['responseStatus'] ?? 'accepted'),   // ゲストの欄が無い＝機材のカレンダーに直接入れた予定
            'cancelled' => ($item['status'] ?? '') === 'cancelled',
            'transparent' => ($item['transparency'] ?? '') === 'transparent',
        ];
    }

    /** start／end の日付（JST）。$isEnd で時刻つきの終わりが0時ちょうどならその日（含めない側）、それ以外は翌日。 */
    private static function dayOf(array $t, bool $isEnd): ?string
    {
        if (! empty($t['date'])) {
            return (string) $t['date'];
        }
        if (empty($t['dateTime'])) {
            return null;
        }
        $c = Carbon::parse((string) $t['dateTime'])->setTimezone(self::TZ);
        if ($isEnd && $c->format('H:i:s') !== '00:00:00') {
            return $c->copy()->addDay()->format('Y-m-d');
        }

        return $c->format('Y-m-d');
    }

    /** 押さえる先の予定（無ければ日本語の理由で止める）。 */
    private static function targetOrFail(Project $project, GearCalendar $gear): array
    {
        if (! $project->start_date) {
            throw new RuntimeException('開催日が未定のため、機材を押さえられません');
        }
        if (! $gear->active) {
            throw new RuntimeException('この機材は台帳で止められています');
        }
        if ($gear->office !== self::officeOf($project)) {
            throw new RuntimeException('この機材は案件の拠点（'.self::officeOf($project).'）の機材ではありません');
        }
        $records = ProjectCalendarEvent::where('project_id', $project->id)->get();
        if ($records->contains('kind', ProjectEventCalendar::KIND_MANUAL)) {
            throw new RuntimeException('この案件は「手で登録済み」の印だけで、カレンダーの予定とつながっていないため押さえられません');
        }
        $target = self::target($records);
        if (! $target) {
            throw new RuntimeException('先にカレンダーに登録してください');
        }

        return [$records, $target];
    }

    private static function statusOn(string $token, string $url, string $mail): string
    {
        try {
            $got = Http::withToken($token)->get($url);
            foreach ((array) ($got->json('attendees') ?? []) as $a) {
                if (mb_strtolower((string) ($a['email'] ?? '')) === $mail) {
                    return (string) ($a['responseStatus'] ?? 'needsAction');
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return 'needsAction';
    }

    private static function eventUrl(ProjectCalendarEvent $row): string
    {
        return ProjectEventCalendar::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id);
    }

    public static function monthKey(string $calendarId, string $ym, int $pad = 0): string
    {
        return 'gear-events:'.sha1($calendarId).':'.$ym.($pad > 0 ? ':pad'.$pad : '');
    }

    /** 空き一覧の表で前後の月を何日ぶん出すか（12/3 小沼さん「前後の月3日くらい」）。 */
    public const VIEW_PAD = 3;

    /**
     * 押さえた／外したら、その月のとっておきを捨てる（一覧にすぐ出るように）。
     * 前後の日も出す一覧（pad つき）は、前後の月の表にもその日が出るので、前月・翌月の分も捨てる。
     */
    private static function forgetMonth(GearCalendar $gear, Project $project): void
    {
        if (! $project->start_date) {
            return;
        }
        $base = Carbon::parse($project->start_date->format('Y-m-01'), self::TZ);
        $keys = [self::monthKey($gear->calendar_id, $base->format('Y-m'))];
        foreach ([$base->copy()->subMonthNoOverflow(), $base, $base->copy()->addMonthNoOverflow()] as $m) {
            $keys[] = self::monthKey($gear->calendar_id, $m->format('Y-m'), self::VIEW_PAD);
        }
        foreach ($keys as $key) {
            Cache::forget($key);
            Cache::put($key.':fresh', true, self::FRESH_SECONDS);   // しばらくは読んでもとっておかない（month() 参照）
        }
    }

    /** 案件の編集履歴に1行（だれが・いつ は履歴の仕組みが入れる）。失敗しても押さえ自体は止めない。 */
    private static function history(Project $project, ?string $old, ?string $new): void
    {
        try {
            ProjectHistoryRecorder::recordNote($project, '押さえた機材（カレンダー）', $old, $new);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function issue(string $type, string $day, string $text, ?string $projectId): array
    {
        return ['type' => $type, 'typeText' => self::ISSUE_TEXT[$type], 'day' => $day, 'text' => $text, 'project_id' => $projectId];
    }

    /** 案件の名前（日付なし。「コンテンツ名（企業名）」）。空き一覧の案件ごとの表で使う。 */
    public static function nameOf(Project $p): string
    {
        return ProjectContentName::of($p).(trim((string) $p->client) !== '' ? '（'.\App\Support\ClientName::withSama((string) $p->client).'）' : '');
    }

    /**
     * カレンダーのマスに出す短い名前＝「案件名（企業名）」だけ（【確定東】や時間・担当は出さない）。
     * 案件とつながっていればECSの名前。つながっていなければ予定名「【確定東】会議室_○○様45名_…」から読み取る。
     */
    public static function shortTitle(string $summary, ?Project $p = null): string
    {
        // 前泊の日の予定（【前泊】【確定東】…）は頭に「前泊 」を付けて、本番の日と見分ける
        $head = str_starts_with(trim($summary), ProjectEventCalendar::PRE_STAY_MARK) ? '前泊 ' : '';
        if ($p) {
            return $head.self::nameOf($p);
        }
        $s = trim(preg_replace('/^(【[^】]*】\s*)+/u', '', trim($summary)));
        $parts = explode('_', $s);
        if (count($parts) < 2) {
            return $head.$s;
        }
        $client = trim(preg_replace(['/\s*\d+\s*名.*$/u', '/様$/u'], '', trim($parts[1])));

        return $head.trim($parts[0]).($client !== '' ? '（'.$client.'）' : '');
    }

    private static function name(Project $p): string
    {
        return ($p->start_date ? $p->start_date->format('n/j').' ' : '').ProjectContentName::of($p)
            .(trim((string) $p->client) !== '' ? '（'.\App\Support\ClientName::withSama((string) $p->client).'）' : '');
    }

    /** Googleの返事の番号 → 日本語の案内（D招待・カレンダー登録と同じ言い方）。 */
    public static function errorText(int $status, string $what): string
    {
        return match (true) {
            $status === 403 && $what === 'write' => 'この予定を変える権限がありません（Googleカレンダー側で、案件のイベントカレンダーの「予定の変更」権限をもらってください）',
            $status === 403 && $what === 'gear' => 'この機材のカレンダーを見る権限がありません（Googleカレンダー側で、機材のカレンダーを見られるようにしてもらってください）',
            $status === 403 => '案件の予定を見る権限がありません（Googleカレンダー側で、イベントカレンダーの権限をもらってください）',
            $status === 404 && $what === 'gear' => '機材のカレンダーが見つかりません（設定画面の台帳のカレンダーIDを確かめてください）',
            $status === 404 => '案件の予定がカレンダーに見つかりません（消されたかもしれません。カレンダー登録をやり直してください）',
            $status === 401 => 'Googleとの連携が切れています。もう一度「Googleカレンダーと連携」を押してください',
            default => 'Googleカレンダーとのやりとりに失敗しました（'.$status.'）',
        };
    }
}
