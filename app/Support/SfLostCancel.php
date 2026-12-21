<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectCalendarEvent;
use Illuminate\Support\Facades\Http;

/**
 * SFで失注になった商談の案件を片づける（2026-12-14 小沼さん「失注になったらキャンセルにしてほしい」
 * 「Googleドライブを作っていたら削除」「カレンダーは【キャンセル】を付ける」＝12/15）。呼ぶのは SfPull::store だけ。
 *
 * 【やること】
 *  ① 案件をキャンセルにする（is_cancelled。手でキャンセルにしたときと同じ印＝消さない・アサインの記録も残る）。
 *     連日イベントは全日まとめて。
 *  ② ドライブのフォルダをゴミ箱へ移す（作った人の Google 名義）。完全には消さない＝30日はゴミ箱から戻せる。
 *
 *  ③ カレンダーの予定は消さず、名前の頭に【キャンセル】を付ける（2026-12-15 小沼さん「消すかどうかは人が決める」）。
 *  ④ ECS連絡用のチャットワーク部屋（共通の部屋）にも知らせる（2026-12-21 小沼さん。スタッフへのお断りは
 *     アサイン担当がするので、営業さんの伝え忘れの保険）。送れなくても①〜③は取り消さない。
 * ⚠ ②が失敗しても①は取り消さない（キャンセルが本題）。失敗は結果の文に残す。
 * ⚠ 動くのは「失注に変わったとき」の1回だけ（SfPull が前のフェーズと比べる）。
 *   人があとでキャンセルを外しても、夜の全件読みでまたキャンセルにはしない。
 */
final class SfLostCancel
{
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    /** カレンダーの予定名の頭に付ける印。 */
    public const CAL_MARK = '【キャンセル】';

    /**
     * @return array{cancelled:int, folder:?string, calendar:int, errors:list<string>, note:string}
     */
    public static function run(string $projectId): array
    {
        $out = ['cancelled' => 0, 'folder' => null, 'calendar' => 0, 'errors' => [], 'note' => ''];
        $root = Project::find($projectId);
        if (! $root) {
            $out['note'] = '案件（'.$projectId.'）が見つからなかったので、何もしていません。';

            return $out;
        }

        // 連日イベントは、2日目からが parent_project_id で初日につながっている
        $projects = Project::where('id', $root->id)->orWhere('parent_project_id', $root->id)->get();

        // ① キャンセル
        foreach ($projects as $p) {
            if (! $p->is_cancelled) {
                $p->is_cancelled = true;
                $p->save();
                $out['cancelled']++;
            }
        }

        // ② ドライブ
        self::trashFolder(ProjectDriveFolder::holder($root), $out);

        // ③ カレンダー（消さずに予定名の頭へ【キャンセル】）
        self::markCalendar($projects->pluck('id')->all(), $out);

        $out['note'] = self::note($root, $projects->pluck('id')->all(), $out);

        // ④ チャットワーク（ECS連絡用の部屋）
        self::sendChatwork($root, $projects->pluck('id')->all(), $out);

        return $out;
    }

    /** 押さえていたスタッフの名前（外した人＝アサインのキャンセルは数えない）。 */
    private static function staffNames(array $ids): array
    {
        return Assignment::whereIn('project_id', $ids)->where(fn ($q) => $q->where('status', '!=', 'キャンセル')->orWhereNull('status'))
            ->with('staff:id,name')->get()->map(fn ($a) => (string) optional($a->staff)->name)->filter()->unique()->values()->all();
    }

    /** チャットワークに送る文（ECS連絡用の部屋）。 */
    public static function chatworkBody(Project $root, array $ids): string
    {
        $office = trim((string) $root->office) ?: '拠点未設定';
        $lines = [];
        $lines[] = '開催日：'.($root->start_date ?: '未定').(count($ids) > 1 ? '（連日'.count($ids).'日ぶん）' : '');
        $lines[] = '案件名：'.((string) $root->project_name ?: '（未入力）');
        $client = ClientName::withSama(ProjectFieldLabels::display('client', $root->client));
        if ($client !== '（空）') {
            $lines[] = 'クライアント：'.$client;
        }
        $sales = ProjectFieldLabels::display('sales_owners', $root->sales_owners);
        if ($sales !== '（空）') {
            $lines[] = '営業担当：'.$sales;
        }
        $names = self::staffNames($ids);
        $lines[] = $names !== []
            ? 'アサインしていたスタッフ（'.count($names).'人）：'.implode('、', $names)."\nアサイン担当の方は、スタッフへ失注もしくは延期になった連絡をお願いします。"
            : 'アサインしていたスタッフ：いません';
        $lines[] = url('/project-form?project='.urlencode((string) $root->id));

        return '[info][title]🔴 Salesforceで失注になったので、案件をキャンセルにしました（'.$office.'）[/title]'.implode("\n", $lines).'[/info]';
    }

    /** ECS連絡用の部屋へ送る。部屋・トークンが無ければ送らない。失敗は errors に残す。 */
    private static function sendChatwork(Project $root, array $ids, array &$out): void
    {
        $room = ChatworkRooms::for(ChatworkRooms::COMMON);
        $client = new ChatworkClient;
        if ($room === '' || ! $client->hasToken()) {
            return;
        }
        try {
            $client->postMessage($room, ChatworkMentions::prefix(ChatworkRooms::COMMON, self::chatworkBody($root, $ids)));
        } catch (\Throwable $e) {
            report($e);
            $out['errors'][] = 'チャットワークに知らせを送れませんでした';
        }
    }

    /** マイページに出す文（何をしたか・人がすること）。 */
    private static function note(Project $root, array $ids, array $out): string
    {
        $lines = [];
        $days = count($ids) > 1 ? '（連日'.count($ids).'日ぶん）' : '';
        $lines[] = '案件「'.((string) $root->project_name ?: $root->id).'」（'.$root->id.'・開催日 '.($root->start_date ?: '未定').'）'.$days.'をキャンセルにしました。';
        if ($out['folder'] === 'trashed') {
            $lines[] = 'ドライブのフォルダはゴミ箱へ移しました（30日以内ならゴミ箱から戻せます）。';
        }
        if ($out['calendar'] > 0) {
            $lines[] = 'カレンダーの予定（'.$out['calendar'].'件）の名前の頭に「'.self::CAL_MARK.'」を付けました。予定を消すかどうかは、見て決めてください。';
        }
        // 押さえていたスタッフ（外した人＝アサインのキャンセルは数えない）
        $names = self::staffNames($ids);
        if ($names !== []) {
            $lines[] = 'アサインしていたスタッフ（'.count($names).'人）：'.implode('、', $names).'。アサイン担当さんにキャンセルを伝えて、スタッフへ失注もしくは延期になった連絡をしてもらってください。';
        }
        foreach ($out['errors'] as $e) {
            $lines[] = '⚠ '.$e;
        }

        return implode("\n", $lines);
    }

    /**
     * ECSで登録・つないだカレンダーの予定の名前の頭に【キャンセル】を付ける（2026-12-15 小沼さん
     * 「【キャンセル】をつけるにしよう」「けすかどうかは人が決める」）。予定は消さない。
     * 登録した人の Google 名義で直す。連日の1本の予定は1回だけ直す。もう無い予定（404・410）は飛ばす。
     */
    private static function markCalendar(array $projectIds, array &$out): void
    {
        $rows = ProjectCalendarEvent::whereIn('project_id', $projectIds)->where('google_event_id', '!=', '')->get()
            ->unique(fn ($r) => $r->calendar_id.'|'.$r->google_event_id);
        $tokens = [];
        foreach ($rows as $row) {
            $by = (string) $row->registered_by;
            if (! array_key_exists($by, $tokens)) {
                $tokens[$by] = self::tokenOf($by, $out, 'カレンダー');
            }
            $token = $tokens[$by];
            if ($token === null) {
                continue;
            }
            $url = ProjectEventCalendar::eventsUrl($row->calendar_id).'/'.rawurlencode($row->google_event_id);
            try {
                $got = Http::withToken($token)->get($url);
                if (in_array($got->status(), [404, 410], true) || ($got->successful() && $got->json('status') === 'cancelled')) {
                    continue;   // もう消されている
                }
                if (! $got->successful()) {
                    $out['errors'][] = 'カレンダーの予定に印を付けられませんでした（'.$got->status().'）';

                    continue;
                }
                $summary = (string) $got->json('summary');
                if (str_starts_with($summary, self::CAL_MARK)) {
                    continue;   // もう付いている
                }
                $res = Http::withToken($token)->patch($url, ['summary' => self::CAL_MARK.$summary]);
            } catch (\Throwable $e) {
                report($e);
                $out['errors'][] = 'カレンダーの予定に印を付けられませんでした';

                continue;
            }
            if ($res->successful()) {
                $out['calendar']++;
            } else {
                $out['errors'][] = 'カレンダーの予定に印を付けられませんでした（'.$res->status().'）';
            }
        }
    }

    /** フォルダをゴミ箱へ。 */
    private static function trashFolder(Project $holder, array &$out): void
    {
        $folderId = (string) $holder->drive_folder_id;
        if ($folderId === '') {
            return;
        }
        $token = self::tokenOf($holder->drive_folder_by, $out, 'ドライブ');
        if ($token === null) {
            return;
        }
        try {
            $res = Http::withToken($token)->patch(self::FILES_URL.'/'.rawurlencode($folderId).'?supportsAllDrives=true', ['trashed' => true]);
        } catch (\Throwable $e) {
            report($e);
            $out['errors'][] = 'ドライブのフォルダをゴミ箱へ移せませんでした';

            return;
        }
        if ($res->successful() || $res->status() === 404) {
            // フォルダの記録を外す（案件の画面に、ゴミ箱のフォルダへのリンクを出さないため）
            $holder->update(['drive_folder_id' => null, 'drive_folder_url' => null]);
            $out['folder'] = 'trashed';
        } else {
            $out['errors'][] = 'ドライブのフォルダをゴミ箱へ移せませんでした（'.$res->status().'）';
        }
    }

    /** 作った人の Google の通行証。連携が切れていれば null（理由は errors に）。 */
    private static function tokenOf(?string $personId, array &$out, string $what): ?string
    {
        $person = $personId ? Person::find($personId) : null;
        if (! $person) {
            $out['errors'][] = $what.'：作った人が分からないので消せませんでした';

            return null;
        }
        try {
            return GoogleCalendarSync::tokenFor($person);
        } catch (\Throwable $e) {
            $out['errors'][] = $what.'：'.$person->name.'さんのGoogle連携が使えないので消せませんでした';

            return null;
        }
    }
}
