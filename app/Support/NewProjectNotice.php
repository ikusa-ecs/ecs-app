<?php

namespace App\Support;

use App\Models\Content;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 差し込み案件の知らせ（先人の要件定義 #19／2026-12-09 小沼さん）。
 *
 * 新しく案件が登録されたら、チャットワークの「新しい案件」の部屋に1通送る。
 * 小沼さんの決め：**全部知らせる・メンションは「追加案件」のときだけ**（2026-12-17）。
 * 「新しい案件（全部）」の部屋を決めたら：いつもの部屋＝追加案件だけ＋夕方18時に通常案件のまとめ1通／全部の部屋＝全部を1件ずつ（メンションなし）（2026-12-21）。
 *
 * 送るとき：人が1件ずつ登録したとき＝案件登録（複製・「同じ内容で次の日程」も含む）と、Salesforce受信箱からの登録。
 * 送らないとき：
 *   ・CSV一括取込・アサイン表の取込（まとめて何十件もできる＝部屋が埋まる。アサイン表にある案件は、すでにみんな知っている）
 *   ・開催日が過ぎた案件（あとから実績として入れたもの＝差し込みではない）
 *   ・部屋の番号が設定されていないとき（設定画面の「チャットワークの部屋」で決める）
 * 連日イベントは、日数ぶん送らず1通にまとめる（「12/20〜12/22（3日間）」）。
 *
 * ⚠ 送れなくても案件の保存は止めない（知らせは補助）。
 */
final class NewProjectNotice
{
    /**
     * 登録された案件を知らせる。トランザクションの中で呼ばれても、確定してから送る（取り消されたら送らない）。
     *
     * @param  int  $extraDays  連日イベントで、ほかに作った日数（0＝1日だけ）
     * @param  string|null  $lastDate  連日イベントの最終日（Y-m-d）
     * @param  string|null  $via  どこから登録したか（例「Salesforce受信箱から」）
     */
    public static function notify(Project $project, int $extraDays = 0, ?string $lastDate = null, ?string $via = null): void
    {
        $who = optional(Auth::user())->name;
        DB::afterCommit(function () use ($project, $extraDays, $lastDate, $via, $who) {
            try {
                self::send($project, $extraDays, $lastDate, $via, $who);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    private static function send(Project $project, int $extraDays, ?string $lastDate, ?string $via, ?string $who): void
    {
        if (! self::shouldSend($project)) {
            return;
        }
        $room = ChatworkRooms::for(ChatworkRooms::NEW_PROJECT);
        // 「全部」の部屋（2026-12-21 小沼さん）。同じ番号なら2通にしない＝無いのと同じ。
        $allRoom = ChatworkRooms::for(ChatworkRooms::NEW_PROJECT_ALL);
        if ($allRoom === $room) {
            $allRoom = '';
        }
        $client = new ChatworkClient;
        if (($room === '' && $allRoom === '') || ! $client->hasToken()) {
            return;
        }
        // 拠点の人が選ばれていればその拠点のアサイン担当に（2026-12-16 小沼さん）。空なら共通の人。
        // メンションは既定で無し（小沼さん）。設定画面で人を選んだときだけ頭に付く（ほかの知らせと同じ入口）。
        // ⚠ メンションは「追加案件」のときだけ（2026-12-17 小沼さん）。通常案件は知らせだけ送り、だれも呼ばない。
        $body = self::body($project, $extraDays, $lastDate, $via, $who);
        $text = self::shouldMention($project)
            ? ChatworkMentions::prefix(ChatworkMentions::kindFor(ChatworkRooms::NEW_PROJECT, $project->office), $body)
            : $body;
        // 全部の部屋があるときは、いつもの部屋には「追加案件」だけ送る（ほかの人は追加案件だけ見えればよい）。
        if ($room !== '' && ($allRoom === '' || self::shouldMention($project))) {
            $client->postMessage($room, $text);
        } elseif ($room !== '') {
            // 通常案件は、いつもの部屋には夕方18時の「今日のまとめ」で1回だけ出す（2026-12-21 小沼さん「まとめては連絡部屋」）。
            self::queueDigest($project, $extraDays, $lastDate);
        }
        // 全部の部屋には、通常案件も追加案件も送る。だれも呼ばない（見張り用）。
        if ($allRoom !== '') {
            $client->postMessage($allRoom, $body);
        }
    }

    /** メンションを付けるか＝区分が「追加案件」のときだけ（2026-12-17 小沼さん）。 */
    public static function shouldMention(Project $project): bool
    {
        return trim((string) $project->category) === '追加案件';
    }

    /** 開催日が今日より前なら送らない（日付が空＝未定の案件は送る）。 */
    public static function shouldSend(Project $project): bool
    {
        $date = $project->start_date;
        if ($date === null || $date === '') {
            return true;
        }
        try {
            return Carbon::parse($date)->toDateString() >= Carbon::now('Asia/Tokyo')->toDateString();
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** チャットワークに送る文（メンションは付けない）。 */
    public static function body(Project $project, int $extraDays = 0, ?string $lastDate = null, ?string $via = null, ?string $who = null): string
    {
        $office = trim((string) $project->office) ?: '拠点未設定';
        $master = Content::query()->pluck('content_name', 'id');
        $content = ProjectContentName::of($project, $master, '');

        $lines = [];
        $lines[] = '開催日：'.self::dateText($project->start_date, $extraDays, $lastDate);
        $lines[] = '案件名：'.((string) $project->project_name ?: '（未入力）');
        foreach ([
            'クライアント' => ClientName::withSama(ProjectFieldLabels::display('client', $project->client)),
            'コンテンツ' => $content !== '' ? $content : '（空）',
            '実施形態' => ProjectFieldLabels::display('format', $project->format),
            '運営人数' => ProjectFieldLabels::display('required_count', $project->required_count),
            '営業担当' => ProjectFieldLabels::display('sales_owners', $project->sales_owners),
        ] as $label => $value) {
            if ($value !== '（空）') {
                $lines[] = $label.'：'.$value;
            }
        }
        $by = trim(($via ? $via.'　' : '').($who ? '登録：'.$who : ''));
        if ($by !== '') {
            $lines[] = $by;
        }
        $lines[] = url('/project-form?project='.urlencode((string) $project->id));

        return '[info][title]🆕 新しい案件が登録されました（'.$office.'）[/title]'.implode("\n", $lines).'[/info]';
    }

    /** まとめ待ちの案件を覚えておく settings のキー（JSONの並び）。 */
    public const DIGEST_KEY = 'new_project_digest';

    /** 通常案件を「今日のまとめ」に入れる。 */
    private static function queueDigest(Project $project, int $extraDays, ?string $lastDate): void
    {
        $list = json_decode((string) Setting::get(self::DIGEST_KEY, '[]'), true) ?: [];
        $list[] = ['id' => (string) $project->id, 'extra' => $extraDays, 'last' => $lastDate];
        Setting::put(self::DIGEST_KEY, json_encode($list, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 夕方18時：その日に登録された通常案件を、いつもの「新しい案件」の部屋へ1通にまとめて送る（2026-12-21 小沼さん）。
     * 0件なら送らない。消えた案件・キャンセルになった案件は入れない。送れなかったら次の回にもう一度。
     *
     * @return int まとめに入れた件数（送れなかったら0）
     */
    public static function sendDigest(): int
    {
        $list = json_decode((string) Setting::get(self::DIGEST_KEY, '[]'), true) ?: [];
        if ($list === []) {
            return 0;
        }
        $room = ChatworkRooms::for(ChatworkRooms::NEW_PROJECT);
        $client = new ChatworkClient;
        if ($room === '' || ! $client->hasToken()) {
            return 0;
        }
        $master = Content::query()->pluck('content_name', 'id');
        $projects = Project::query()->whereIn('id', array_column($list, 'id'))->get()->keyBy('id');
        $lines = [];
        foreach ($list as $item) {
            $p = $projects->get($item['id']);
            if ($p === null || (bool) ($p->is_cancelled ?? false)) {
                continue;
            }
            $content = ProjectContentName::of($p, $master, '');
            $lines[] = '・'.(trim((string) $p->office) ?: '拠点未設定').'　'
                .self::dateText($p->start_date, (int) ($item['extra'] ?? 0), $item['last'] ?? null).'　'
                .((string) $p->project_name ?: ($content !== '' ? $content : '（案件名未入力）'))
                .(trim((string) $p->client) !== '' ? '　'.ClientName::withSama(ProjectFieldLabels::display('client', $p->client)) : '')
                ."\n　".url('/project-form?project='.urlencode((string) $p->id));
        }
        if ($lines !== []) {
            $client->postMessage($room, '[info][title]🗓 今日登録された案件（通常案件 '.count($lines).'件）[/title]'.implode("\n", $lines).'[/info]');
        }
        Setting::put(self::DIGEST_KEY, '[]');

        return count($lines);
    }

    /** 2026/12/20（日）／連日なら 2026/12/20（日）〜12/22（火）（3日間）／空なら「未定」。 */
    private static function dateText($start, int $extraDays, ?string $lastDate): string
    {
        if ($start === null || $start === '') {
            return '未定';
        }
        try {
            $s = Carbon::parse($start);
        } catch (\Throwable $e) {
            return (string) $start;
        }
        $w = ['日', '月', '火', '水', '木', '金', '土'];
        $text = $s->format('Y/m/d').'（'.$w[$s->dayOfWeek].'）';
        if ($extraDays > 0 && $lastDate) {
            $e = Carbon::parse($lastDate);
            $text .= '〜'.$e->format('n/j').'（'.$w[$e->dayOfWeek].'）（'.($extraDays + 1).'日間）';
        }

        return $text;
    }
}
