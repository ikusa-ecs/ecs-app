<?php

namespace App\Http\Controllers;

use App\Models\GearCalendar;
use App\Models\GoogleCalendarLink;
use App\Models\Project;
use App\Support\DirectorCalendarInvite;
use App\Support\GearCalendars;
use App\Support\GoogleCalendarSync;
use App\Support\OfficeScope;
use App\Support\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * 車・音響機材の予約（Googleのリソースカレンダーへの招待）（2026-12-02 小沼さん）。中身の正本＝App\Support\GearCalendars。
 *
 *  ・GET  /gear                        … 機材の空き一覧（月の表）＋食い違い一覧（週1の見比べの代わり）
 *  ・GET  /gear/project/{id}           … 案件編集の「押さえている機材（カレンダーより）」の中身（AJAX）
 *  ・POST /gear/project/{id}/hold      … 押さえる（AJAX）
 *  ・POST /gear/project/{id}/release   … 外す（AJAX）
 *  ・GET  /gear/marks                  … アサイン表の音響のマスの印（AJAX）
 *  ・POST /settings/gear-calendars     … 台帳の追加・編集・止める（管理者以上＝ルートの tier:manager）
 * 【使う人】社員以上（ルートのグループが tier:employee）。押さえる・外すは、その案件を直せる人か営業担当（カレンダー登録と同じ門）。
 */
class GearController extends Controller
{
    /** 連携のチェック。だめなら JSON の返事、よければ null（カレンダー登録・D招待と同じ言い方）。 */
    private function linkGate()
    {
        if (! GoogleCalendarSync::configured()) {
            return response()->json(['ok' => false, 'message' => 'Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）'], 422);
        }
        if (! GoogleCalendarLink::whereKey(Auth::id())->exists()) {
            return response()->json(['ok' => false, 'needLink' => true, 'message' => 'Googleカレンダーとまだ連携していません。「🔗 Googleカレンダーと連携する」から連携してください（はじめに1回だけ）'], 422);
        }

        return null;
    }

    /** 書いてよいか＝その案件を直せる人（自拠点・共有された拠点・管理者）か営業担当（カレンダー登録と同じ）。 */
    private function mayTouch(Project $project): bool
    {
        $me = Auth::user();
        $isSales = in_array(trim((string) $me->name), array_map('trim', (array) ($project->sales_owners ?? [])), true);

        return $isSales || ProjectAccess::canEdit($project, $me);
    }

    /** 種類（?kind=vehicle なら車両・それ以外は音響）。2026-12-02 車両を足した。 */
    private function kind(Request $request): string
    {
        $k = (string) $request->input('kind', '');

        return array_key_exists($k, GearCalendars::KINDS) ? $k : GearCalendars::KIND_AUDIO;
    }

    /**
     * 空き一覧。音響と車を1ページに上下で並べる（2026-12-03 小沼さん「別のタブになってるけど同じページに出してほしい」）。
     * 日付の列がずれずに見比べられるよう、表は1つにまとめ、種類ごとに見出しの帯を入れる。
     * ?kind= は昔のリンク用に受け取るだけ（どちらでも両方出す）。
     */
    public function index(Request $request)
    {
        $office = OfficeScope::filter($request);
        $ym = (string) $request->query('ym', '');
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            $ym = Carbon::now('Asia/Tokyo')->format('Y-m');
        }
        $me = Auth::user();
        $configured = GoogleCalendarSync::configured();
        $linked = $me ? GoogleCalendarLink::whereKey($me->id)->exists() : false;
        $error = '';
        $projects = null;
        $sections = [];
        $issues = [];
        $days = [];
        $marks = [];
        foreach (array_keys(GearCalendars::KINDS) as $kind) {
            $month = null;
            $kindIssues = [];
            if ($configured && $linked && $error === '') {
                try {
                    $month = GearCalendars::month(GoogleCalendarSync::tokenFor($me), $ym, $office, $kind, GearCalendars::VIEW_PAD);   // 前後3日も表に出す（12/3）
                    // 拠点をしぼったときは「自拠点の案件」と「自拠点が巻き取った案件」だけ（ヘルプで関わるだけの他拠点の案件は出さない・
                    // 2026-12-18 小沼さん「車と音響の空きも拠点のヘルプは表示しなくていい。自拠点と巻き取りのみで」）。
                    // 判定は ContentOverlap::operatingOffice（巻き取りがあれば巻き取った拠点・無ければ登録した拠点）。
                    $projects ??= DirectorCalendarInvite::projectsOf($ym, $office)
                        ->loadMissing('shares:id,project_id,office,kind')
                        ->filter(fn ($p) => $office === null || \App\Support\ContentOverlap::operatingOffice($p) === $office)
                        ->values();
                    // ① カレンダー → ECS：載っている号機で、その月の案件の移動・音響を書き戻す（いま読んだ結果を使う＝Googleは余分に呼ばない）。
                    // 食い違い・印・案件ごとの表より先に＝書いた値で判定する（空欄でも載っていれば「未記入」でなくなる）。
                    GearCalendars::writeBackMonth($month, $projects, $kind);
                    $kindIssues = GearCalendars::mismatches($month, $projects, $kind);
                    $marks[$kind] = GearCalendars::marks($month, $projects, $kind);
                } catch (\Throwable $e) {
                    report($e);
                    $error = $e->getMessage();
                }
            }
            $days = $days ?: ($month['viewDays'] ?? []);   // 表に出す日＝前後3日つき
            $sections[] = [
                'kind' => $kind,
                'kindText' => GearCalendars::KINDS[$kind],
                'gearHead' => $kind === GearCalendars::KIND_VEHICLE ? '車' : '機材',
                'gears' => $month['gears'] ?? GearCalendars::all($office, $kind),
                'cells' => $this->cells($month['events'] ?? [], $month['viewDays'][0] ?? ''),
                'gearErrors' => $month['errors'] ?? [],
            ];
            // 故障中・修理中：機材ID => {text, from, until, days[日付]=true}（期間の日のマスだけグレー・12/3）
            $repair = [];
            foreach ($sections[array_key_last($sections)]['gears'] as $g) {
                if ((string) $g->repair_status === '') {
                    continue;
                }
                $repair[$g->id] = ['text' => GearCalendars::repairText($g), 'from' => $g->repair_from?->format('Y-m-d') ?? '',
                    'until' => $g->repair_until?->format('Y-m-d') ?? '',
                    'days' => array_fill_keys(array_values(array_filter($days, fn ($d) => GearCalendars::repairOn($g, $d))), true)];
            }
            $sections[array_key_last($sections)]['repair'] = $repair;
            // 車が全部出払っている日（12/3 小沼さん「車4台とも出払ってる日は色を付けて」）。
            // 拠点ごとに、その拠点の車がすべて「予定あり（断られたものは除く）」か故障・修理中なら その日を full にする。
            $full = [];
            if ($kind === GearCalendars::KIND_VEHICLE) {
                $sec = $sections[array_key_last($sections)];
                foreach ($sec['gears']->groupBy('office') as $officeGears) {
                    foreach ($days as $d) {
                        $out = $officeGears->every(fn ($g) => isset($repair[$g->id]['days'][$d])
                            || collect($sec['cells'][$g->id][$d] ?? [])->contains(fn ($c) => $c['status'] !== 'declined'));
                        if ($out) {
                            $full[$d] = true;
                        }
                    }
                }
            }
            $sections[array_key_last($sections)]['full'] = $full;
            foreach ($kindIssues as $is) {
                $issues[] = $is + ['kind' => $kind, 'kindText' => GearCalendars::KINDS[$kind]];
            }
        }
        // 案件ごとの押さえ状況（12/3）：その月の案件を全部並べ、音響・車それぞれ「済み／まだ／不要／未記入」を出す
        // 過去（開催日が今日より前）の案件は出さない（12/3 小沼さん「過去のやつは出さなくていい」）。今日の案件は出す。
        $today = Carbon::now('Asia/Tokyo')->format('Y-m-d');
        $projectRows = [];
        if ($error === '' && $projects !== null) {
            // アサインの人数（12/3）：アサイン表と同じ数え方＝入っている人（キャンセル除く）＋派遣の人数 ／ 運営人数
            $ids = collect($projects)->pluck('id')->all();
            // 🧪お試しスタッフは数えない（2026-12-17 小沼さん）。
            $assigned = \App\Models\Assignment::real()->whereIn('project_id', $ids)->where('status', '!=', 'キャンセル')
                ->get(['project_id'])->countBy('project_id')->all();
            $dispatched = \App\Support\DispatchRows::liveCountsFor($ids);
            $lastEdit = self::lastEdits($ids);
            foreach ($projects as $p) {
                if ($p->start_date && $p->start_date->format('Y-m-d') < $today) {
                    continue;
                }
                $row = ['id' => (string) $p->id, 'dayText' => $p->start_date?->format('n/j') ?? '', 'name' => GearCalendars::nameOf($p)];
                // 時間・お客様の人数・アサインの人数・D（12/3 小沼さん）。⚠ 画面（Blade）では組み立てない。
                $row['timeText'] = $this->span($p->start_time, $p->end_time);
                $ev = $this->span($p->event_start_time, $p->event_end_time);
                $row['eventTimeText'] = $p->event_time_tbd ? '未定' : $ev;
                $row['guestText'] = $p->guest_count !== null ? $p->guest_count.'名'.(trim((string) $p->guest_count_type) !== '' ? '（'.trim((string) $p->guest_count_type).'）' : '') : '—';
                $filled = ($assigned[$p->id] ?? 0) + ($dispatched[$p->id] ?? 0);
                $need = (int) ($p->required_count ?? 0);
                $row['assignText'] = $filled.' / '.($need > 0 ? $need : '—').'名';
                $row['assignShort'] = $need > 0 && $filled < $need;   // 足りない＝色を付ける
                $row['director'] = $p->director?->name ?? '';
                // 実施形態（リアル／オンライン など）。色は案件一覧と同じ（正本＝ProjectFormats::badgeCode）（12/3）
                $row['format'] = trim((string) $p->format);
                $row['formatCls'] = \App\Support\ProjectFormats::badgeCode($p->format);
                $open = false;
                foreach (array_keys(GearCalendars::KINDS) as $kind) {
                    $row[$kind] = GearCalendars::chips($p, $kind, $marks[$kind] ?? []);
                    // 未記入なら、この表から選んで決められるように選択肢を付ける（12/3 小沼さん）。
                    // 選択肢は案件編集と同じ（拠点ごとのマスタ）。保存は /projects/cells（拠点チェック・編集履歴が効く）。
                    // 未記入でなくても「✏ 変える」で選び直せる（12/3 小沼さん「⚠ まだ SANWA から音響を変えるのに案件編集に行かないといけない」）。
                    $row['choices'][$kind] = \App\Support\OfficeOptions::get(GearCalendars::officeOf($p), GearCalendars::FIELDS[$kind]);
                    $row['blank'][$kind] = $row[$kind][0]['cls'] === 'blank';
                    $row['edited'][$kind] = $lastEdit[(string) $p->id][$kind] ?? null;   // 最後に変えた日と人（12/18 小沼さん）
                    // 「⚠ まだ」があれば、この表から押さえられる（12/3 小沼さん「車を押さえるのも空き一覧のページで」）。中身は案件編集と同じ /gear/project/{id}
                    $row['canHold'][$kind] = collect($row[$kind])->contains(fn ($c) => $c['cls'] === 'todo');
                    $open = $open || collect($row[$kind])->contains(fn ($c) => in_array($c['cls'], ['todo', 'unlinked', 'blank', 'unknown'], true));
                }
                $row['open'] = $open;   // 気にすべきものが1つでもある（「まだの案件だけ」で残す）
                // 日付ごとに背景を交互に変える（12/3 小沼さん「日付ごとに背景を変えてわかるように」）。日が変わったら色を切り替える。
                $prev = end($projectRows);
                $row['band'] = $prev === false ? 0 : ($prev['dayText'] === $row['dayText'] ? $prev['band'] : 1 - $prev['band']);
                $projectRows[] = $row;
            }
        }
        $dayHeads = array_map(function ($d) use ($ym) {
            $w = (int) Carbon::parse($d)->dayOfWeek;

            // その月の外（前後3日）は薄く・日付に月を付ける（12/3）
            $out = substr($d, 0, 7) !== $ym;

            return ['date' => $d, 'out' => $out, 'num' => $out ? (int) substr($d, 5, 2).'/'.(int) substr($d, 8, 2) : (int) substr($d, 8, 2), 'wd' => ['日', '月', '火', '水', '木', '金', '土'][$w], 'cls' => trim(($w === 0 ? 'sun' : ($w === 6 ? 'sat' : '')).($out ? ' out' : ''))];
        }, $days);
        // 食い違いは日付順にまとめる（日の無いものは最後。同じ日の中は音響→車の順のまま）
        // 食い違いも過去の日の分は出さない（もう押さえ直せないため。日の無いものは残す）
        $issues = collect($issues)->reject(fn ($is) => $is['day'] !== '' && ($is['day'] < $today || substr($is['day'], 0, 7) !== $ym))->sortBy(fn ($is) => $is['day'] !== '' ? $is['day'] : '9999')->values()->all();
        $issues = array_map(fn ($is) => $is + ['dayText' => $is['day'] !== '' ? Carbon::parse($is['day'])->format('n/j') : ''], $issues);
        $base = Carbon::createFromFormat('Y-m-d', $ym.'-01');
        $officeParam = (string) $request->query('office', '');

        return view('gear', [
            'officeScope' => $office,
            'officeParam' => $officeParam,
            // 月送りのリンクに付ける続き（拠点を保つ）
            'officeQs' => $officeParam !== '' ? '&office='.urlencode($officeParam) : '',
            'sections' => $sections,
            'anyGear' => collect($sections)->contains(fn ($s) => $s['gears']->isNotEmpty()),
            'monthText' => (int) substr($ym, 0, 4).'年'.(int) substr($ym, 5, 2).'月',
            'dayHeads' => $dayHeads,
            'ym' => $ym,
            'prevYm' => $base->copy()->subMonthNoOverflow()->format('Y-m'),
            'nextYm' => $base->copy()->addMonthNoOverflow()->format('Y-m'),
            'days' => $days,
            'issues' => $issues,
            'projectRows' => $projectRows,
            'gearFields' => GearCalendars::FIELDS,   // 未記入を決めるときに送る列名（audio_equipment／transport）
            'error' => $error,
            'gcal' => ['configured' => $configured, 'linked' => $linked],
        ]);
    }

    /** 「9:00〜18:00」の形（片方だけなら片方・どちらも無ければ空）。 */
    private function span(?string $from, ?string $to): string
    {
        $f = trim((string) $from);
        $t = trim((string) $to);
        $f = preg_match('/^(\d{1,2}):(\d{2})/', $f, $m) ? (int) $m[1].':'.$m[2] : $f;
        $t = preg_match('/^(\d{1,2}):(\d{2})/', $t, $m) ? (int) $m[1].':'.$m[2] : $t;

        return ($f === '' && $t === '') ? '' : $f.'〜'.$t;
    }

    /**
     * 表のマス：機材ID => 日 => [{summary, status, project, cls, short, title}]
     * ⚠ 画面（Blade）では計算しない（このリポジトリのBladeの罠）。マスの色・短い題名もここで作る。
     * 連日の予定はカレンダーのように1本の帯でつなぐ（12/3 小沼さん）：
     *   join＝'l'（前の日とつながる）・'r'（次の日とつながる）・'lr'（両方）・''（1日だけ）。
     *   題名は帯の頭（予定の初日か、表の左端の日）だけに出す。同じ予定が同じ段に並ぶよう、連日の予定を上に・始まりの早い順に並べる。
     */
    private function cells(array $events, string $firstDay = ''): array
    {
        $cells = [];
        // マスの短い題名は「案件名（企業名）」だけ（12/3 小沼さん「【確定東】いらない」）。案件とつながっていればECSの名前を使う。
        $pids = collect($events)->flatten(1)->map(fn ($ev) => $ev['projects'][0] ?? null)->filter()->unique()->values();
        $projects = $pids->isEmpty() ? collect() : Project::whereIn('id', $pids)->get()->keyBy(fn ($p) => (string) $p->id);
        foreach ($events as $gid => $list) {
            foreach ($list as $k => $ev) {
                $evDays = array_values($ev['days']);
                foreach ($evDays as $i => $d) {
                    $prev = $i > 0 && $evDays[$i - 1] === date('Y-m-d', strtotime($d.' -1 day')) && $d !== $firstDay;
                    $next = isset($evDays[$i + 1]) && $evDays[$i + 1] === date('Y-m-d', strtotime($d.' +1 day'));
                    // 帯の頭から何日つづくか（題名をその幅まで出す）
                    $span = 1;
                    while (! $prev && isset($evDays[$i + $span]) && $evDays[$i + $span] === date('Y-m-d', strtotime($d.' +'.$span.' day'))) {
                        $span++;
                    }
                    $cells[$gid][$d][] = [
                        'summary' => $ev['summary'], 'status' => $ev['status'], 'project' => $ev['projects'][0] ?? null,
                        'key' => $k,
                        'join' => ($prev ? 'l' : '').($next ? 'r' : ''),
                        'head' => ! $prev,   // 帯の頭だけ題名を出す
                        'width' => 14 + 13 * ($span - 1),
                        'sort' => (count($evDays) > 1 ? '0' : '1').($evDays[0] ?? '').$ev['summary'],
                    ];
                }
            }
        }
        // 重なり（同じ日に2件以上）は、連日の帯なら全部の日を同じ色に（日ごとに色が変わると帯が切れて見える）
        $multi = [];
        foreach ($cells as $gid => $byDay) {
            foreach ($byDay as $list) {
                if (count(array_filter($list, fn ($c) => $c['status'] !== 'declined')) >= 2) {
                    foreach ($list as $c) {
                        $multi[$gid][$c['key']] = true;
                    }
                }
            }
        }
        foreach ($cells as $gid => $byDay) {
            foreach ($byDay as $d => $list) {
                usort($list, fn ($a, $b) => strcmp($a['sort'], $b['sort']));
                $cells[$gid][$d] = $list;
                foreach ($list as $i => $c) {
                    $declined = $c['status'] === 'declined';
                    $cells[$gid][$d][$i] += [
                        'cls' => ($declined ? 'declined' : (isset($multi[$gid][$c['key']]) ? 'multi' : '')).($c['join'] !== '' ? ' join-'.$c['join'] : ''),
                        'short' => $c['head'] ? mb_strimwidth(GearCalendars::shortTitle($c['summary'], $projects->get((string) $c['project'])), 0, $c['width'], '…') : '',
                        'title' => $c['summary'].($declined ? '（断られた）' : ''),
                    ];
                }
            }
        }

        return $cells;
    }

    public function box(Request $request, string $id)
    {
        $kind = $this->kind($request);
        $project = Project::find($id);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        if ($bad = $this->linkGate()) {
            return $bad;
        }
        try {
            $res = GearCalendars::box(Auth::user(), $project, $kind);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($res + [
            'canTouch' => $this->mayTouch($project),
            // 一覧は音響・車を1ページに並べた（12/3）。車の欄から開いたら車の帯へ飛ぶ。
            'gearUrl' => '/gear?ym='.$project->start_date?->format('Y-m').'#gear-'.$kind,
        ]);
    }

    public function hold(Request $request, string $id)
    {
        return $this->change($request, $id, true);
    }

    public function release(Request $request, string $id)
    {
        return $this->change($request, $id, false);
    }

    /**
     * 案件ごと・種類ごとの「最後に変えた日と人」（空き一覧の音響・車のマスに小さく出す・2026-12-18 小沼さん
     * 「音響機材とくるまを編集した日と名前を小さくでいいから表示するようにしてほしい」）。
     * 見るのは案件の編集履歴：欄（audio_equipment／transport）の変更と、押さえた／外した機材の1行（どちらの種類かは台帳の表示名で見分ける）。
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, array{text:string, title:string}>>
     */
    public static function lastEdits(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $fieldKind = array_flip(GearCalendars::FIELDS);
        $labelKind = GearCalendar::query()->pluck('kind', 'label')->all();
        $out = [];
        $rows = \App\Models\ProjectHistory::whereIn('project_id', $ids)
            ->where(fn ($q) => $q->whereIn('field', array_values(GearCalendars::FIELDS))->orWhere('field_label', '押さえた機材（カレンダー）'))
            ->orderByDesc('id')->limit(5000)
            ->get(['project_id', 'field', 'old_value', 'new_value', 'person_name', 'created_at']);
        foreach ($rows as $h) {
            $kind = $h->field ? ($fieldKind[$h->field] ?? null) : ($labelKind[(string) ($h->new_value ?: $h->old_value)] ?? null);
            $pid = (string) $h->project_id;
            if (! $kind || isset($out[$pid][$kind]) || ! $h->created_at) {
                continue;   // 新しい順なので、はじめに見つけた1行が最後の変更
            }
            $who = trim((string) $h->person_name) ?: '—';
            $at = $h->created_at->copy()->timezone('Asia/Tokyo');
            $out[$pid][$kind] = [
                'text' => $at->format('n/j').' '.$who,
                'title' => '最後に変えた：'.$at->format('Y/n/j H:i').' '.$who.'（'.trim((string) $h->old_value).' → '.trim((string) $h->new_value).'）',
            ];
        }

        return $out;
    }

    private function change(Request $request, string $id, bool $hold)
    {
        $project = Project::find($id);
        if (! $project) {
            return response()->json(['ok' => false, 'message' => '案件が見つかりません'], 404);
        }
        if (! $this->mayTouch($project)) {
            return response()->json(['ok' => false, 'message' => 'この案件は変えられません（ほかの拠点の案件です）'], 403);
        }
        if ($bad = $this->linkGate()) {
            return $bad;
        }
        $gear = GearCalendar::find((int) $request->input('gear_id'));
        if (! $gear) {
            return response()->json(['ok' => false, 'message' => '機材が見つかりません（ページを読み直してください）'], 404);
        }
        // kind が送られてきたら、機材の種類と同じか確かめる（音響の欄から車を押さえるような取り違えを止める）
        if ($request->filled('kind') && $gear->kind !== $this->kind($request)) {
            return response()->json(['ok' => false, 'message' => '機材の種類が合いません（ページを読み直してください）'], 422);
        }
        try {
            $res = $hold ? GearCalendars::hold(Auth::user(), $project, $gear) : GearCalendars::release(Auth::user(), $project, $gear);
            // 空き一覧の「外す」（取り消し）は、案件の欄からその号も消す（残すと次に開いたとき「⚠ まだ ○号」になる・2026-12-18 小沼さん）。
            // ⚠ 案件編集の箱からは送らない（画面の入力欄が古いまま保存されて押さえ直すのを防ぐため・あちらは synced で入れ替える）。
            if (! $hold && $request->boolean('fix_field') && ($new = GearCalendars::dropFromField($project, $gear)) !== null) {
                $res['synced'] = ['field' => GearCalendars::FIELDS[$gear->kind] ?? '', 'value' => $new];
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($res);
    }

    /**
     * アサイン表の音響のマスの印（GET /gear/marks?month=YYYY-MM&office=・AJAX）。
     * アサイン表と同じ案件（拠点の絞り・キャンセル以外・完了/下書き以外）のその月ぶんを、まとめて返す。
     * ⚠ 未連携・読めないときは marks を空で返す＝印を出さないだけ（表は壊さない）。
     */
    public function marks(Request $request)
    {
        $ym = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return response()->json(['ok' => false, 'marks' => []]);
        }
        if ($this->linkGate()) {
            return response()->json(['ok' => false, 'marks' => []]);
        }
        $office = OfficeScope::filterView($request);   // アサイン表と同じ拠点（見るだけなら社員も選べる）
        $from = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfMonth();
        try {
            $projects = OfficeScope::applyToProjects(Project::query(), $office)
                ->with('shares')
                ->notCancelled()
                ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['完了', '下書き']))
                ->whereBetween('start_date', [$from->format('Y-m-d'), $from->copy()->endOfMonth()->format('Y-m-d').' 23:59:59'])
                ->get();
            $token = GoogleCalendarSync::tokenFor(Auth::user());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'marks' => []]);
        }
        // 種類ごとに別々に読む＝片方が読めなくても、もう片方の印は出す。
        $kinds = [];
        foreach (array_keys(GearCalendars::KINDS) as $kind) {
            try {
                $kinds[$kind] = (object) GearCalendars::marks(GearCalendars::month($token, $ym, null, $kind), $projects, $kind);
            } catch (\Throwable $e) {
                report($e);
                $kinds[$kind] = (object) [];
            }
        }

        // marks＝音響（今までどおり）／kinds＝{audio, vehicle}（2026-12-02 車両を足した）
        return response()->json(['ok' => true, 'marks' => $kinds[GearCalendars::KIND_AUDIO], 'kinds' => $kinds]);
    }

    /**
     * 台帳の保存（POST /settings/gear-calendars・管理者以上）。
     * rows[ID][...]＝今ある行を直す（active を外す＝止める）／new[...]＝1行足す（名前が空なら足さない）。
     */
    public function saveSettings(Request $request)
    {
        $rows = (array) $request->input('rows', []);
        $errors = [];
        foreach ($rows as $gid => $row) {
            $gear = GearCalendar::find((int) $gid);
            if (! $gear || ! is_array($row)) {
                continue;
            }
            // ほかの拠点の行は直さない（Administratorだけ全部）。拠点の付け替えも Administrator だけ。
            if (! GearCalendars::canEditRow($gear, Auth::user())) {
                continue;
            }
            if (optional(Auth::user())->permission !== 'admin') {
                $row['office'] = $gear->office;
            }
            try {
                GearCalendars::save($row + ['active' => false], $gear);   // チェックが外れていると送られてこない＝止める
                if (array_key_exists('repair_status', $row)) {   // 故障中・修理中と期間（12/3）
                    GearCalendars::setRepair($gear, (string) $row['repair_status'], (string) ($row['repair_from'] ?? ''), (string) ($row['repair_until'] ?? ''));
                }
            } catch (\Throwable $e) {
                $errors[] = $gear->label.'：'.$e->getMessage();
            }
        }
        // 足す行：画面は空き行を5つ出す（news[0..4]・2026-12-18 大阪「全て入りきらず」）。
        // 古い形 new[...]（1行だけ）も受け付ける。名前もカレンダーIDも空の行は飛ばす。
        $news = array_values((array) $request->input('news', []));
        if ($request->has('new')) {
            $news[] = (array) $request->input('new');
        }
        foreach ($news as $i => $new) {
            $new = (array) $new;
            if (trim((string) ($new['label'] ?? '')) === '' && trim((string) ($new['calendar_id'] ?? '')) === '') {
                continue;
            }
            try {
                GearCalendars::save($new + ['active' => true]);
            } catch (\Throwable $e) {
                $errors[] = '新しい機材'.($i + 1).'：'.$e->getMessage();
            }
        }

        return back()->with('gear_calendars_status', $errors ? '保存できなかった行があります：'.implode('／', $errors) : '機材の台帳を保存しました。');
    }
}
