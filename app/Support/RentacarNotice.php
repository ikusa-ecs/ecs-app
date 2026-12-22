<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 「移動・車両」がレンタカーになったら、Dへチャットワークで知らせてタスクを付ける（2026-12-18 小沼さん）。
 *
 * 小沼さんの決め：
 *   ・送る部屋＝ECS連絡用（共通の部屋＝ChatworkRooms::COMMON）
 *   ・宛先＝D（タスクもDに付ける）。期限＝送った日から3営業日後の18:00（土日祝を飛ばす）
 *   ・Dがまだ決まっていなければ送らない → あとでDが決まったとき（移動がレンタカーのままなら）送る
 *
 * 入口は Project の保存1か所（案件編集・案件一覧のセル・車・音響機材の空き・取込など、どこから変えても同じ）。
 * 送らないとき：開催日が過ぎた・キャンセル・下書き・すでに同じDへ送った（rentacar_notice_logs）。
 * Dの宛先は名簿の chatwork_id が正。無ければ部屋のメンバーの表示名で探す。見つからなければタスクなしで知らせだけ送る。
 * ⚠ 送れなくても案件の保存は止めない（知らせは補助）。
 */
final class RentacarNotice
{
    public const TASK_BIZ_DAYS = 3;

    /** 移動・車両の欄にレンタカーが入っているか（「IKUSAカー+レンタカー」なども含む）。 */
    public static function isRentacar(?string $transport): bool
    {
        return str_contains((string) $transport, 'レンタカー');
    }

    /** 保存のあとに呼ぶ（Project::saved）。移動かDが変わったときだけ見る。 */
    public static function onSaved(Project $project): void
    {
        if (! $project->wasRecentlyCreated && ! $project->wasChanged(['transport', 'director_id'])) {
            return;
        }
        if (! self::shouldSend($project)) {
            return;
        }
        $pid = (string) $project->id;
        $did = (string) $project->director_id;
        DB::afterCommit(function () use ($pid, $did) {
            try {
                $project = Project::find($pid);
                if ($project && (string) $project->director_id === $did && self::shouldSend($project)) {
                    self::send($project);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** 送る条件（部屋・トークンは send で見る）。 */
    public static function shouldSend(Project $project): bool
    {
        if (! self::isRentacar($project->transport)) {
            return false;
        }
        $did = trim((string) $project->director_id);
        if ($did === '') {
            return false;   // D未定＝Dが決まったときに送る
        }
        if ($project->is_cancelled || in_array((string) $project->status, ['下書き', '完了'], true)) {
            return false;
        }
        if (! $project->start_date) {
            return false;
        }
        try {
            if (Carbon::parse($project->start_date)->toDateString() < Carbon::now('Asia/Tokyo')->toDateString()) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }
        if (! Schema::hasTable('rentacar_notice_logs')) {
            return false;
        }

        return ! DB::table('rentacar_notice_logs')
            ->where('project_id', (string) $project->id)->where('director_id', $did)->exists();
    }

    private static function send(Project $project): void
    {
        $room = ChatworkRooms::for(ChatworkRooms::COMMON);
        $client = new ChatworkClient;
        if ($room === '' || ! $client->hasToken()) {
            return;
        }
        $director = Person::find($project->director_id);
        $name = (string) ($director->name ?? $project->director_id);
        $cwid = self::cwidFor($client, $room, $director);

        $limit = WorkDays::add(Carbon::now('Asia/Tokyo'), self::TASK_BIZ_DAYS)->setTime(18, 0, 0);
        $body = self::body($project, $name, $limit);

        if ($cwid !== '') {
            $client->postTask($room, $body, $cwid, $limit->timestamp);
        } else {
            // 宛先が分からない＝タスクは付けられない。知らせだけ送って、だれかが気づけるようにする。
            $client->postMessage($room, $body."\n（".$name.'さんのチャットワークIDが名簿に無いため、タスクは付けられませんでした）');
        }

        DB::table('rentacar_notice_logs')->insertOrIgnore([
            'project_id' => (string) $project->id,
            'director_id' => (string) $project->director_id,
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Dのチャットワークの番号（名簿が正・無ければ部屋のメンバーの表示名）。 */
    private static function cwidFor(ChatworkClient $client, string $room, ?Person $director): string
    {
        if (! $director) {
            return '';
        }
        $id = trim((string) $director->chatwork_id);
        if ($id !== '') {
            return $id;
        }
        try {
            $want = ChatworkIds::normName((string) $director->name);
            foreach ($client->roomMembers($room) as $m) {
                if (isset($m['name'], $m['account_id']) && ChatworkIds::normName((string) $m['name']) === $want) {
                    return (string) $m['account_id'];
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return '';
    }

    /** タスク（またはメッセージ）の文。 */
    public static function body(Project $project, string $directorName, Carbon $limit): string
    {
        $date = Carbon::parse($project->start_date);
        $wd = ['日', '月', '火', '水', '木', '金', '土'][$date->dayOfWeek];
        $lines = [
            '【レンタカーの手配（期限 '.$limit->format('n/j').'）】',
            $directorName.'さん、この案件の移動・車両が「'.trim((string) $project->transport).'」になりました。レンタカーの手配をお願いします。',
            '開催日：'.$date->format('Y/n/j').'（'.$wd.'）',
            '案件名：'.((string) $project->project_name ?: '（未入力）'),
        ];
        $client = ClientName::withSama(ProjectFieldLabels::display('client', $project->client));
        if ($client !== '（空）') {
            $lines[] = 'クライアント：'.$client;
        }
        $office = trim((string) $project->office);
        if ($office !== '') {
            $lines[] = '拠点：'.$office;
        }
        $lines[] = url('/project-form?project='.urlencode((string) $project->id));

        return implode("\n", $lines);
    }
}
