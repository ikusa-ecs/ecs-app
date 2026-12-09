<?php

namespace App\Support;

use App\Models\Office;
use App\Models\Project;
use App\Models\ProjectFinance;
use App\Models\SfInboxItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SFの受信箱の1件を「案件として登録」する正本（2026-11-16）。
 *
 * 【決まり】
 *   ・projects が増えるのは、ここを通ったときだけ（受信箱に入っただけでは何も変えない）。
 *   ・取り込み待ちの商談だけ登録できる。登録ずみ・見送りの商談は二重に登録しない。
 *   ・拠点は SfOffice で読み替える。読み替えられない（要確認）ときは、画面で人が選んだ拠点を使う。
 *     選ばれていなければ登録しない（推測で東京などに入れない）。
 *   ・ID は既存と同じ P-西暦-連番（ProjectController::nextProjectId と同じ決まり）。
 *   ・登録直後は非公開・状態は「未着手」（CSV一括取込と同じ）。公開はボードで担当が行う。
 *   ・複数日の商談（開催日数が2以上）は、日数ぶんの案件を連日イベントとして作る（2026-11-20 小沼さん）。
 *     初日＋翌日…と連続した日付で、2日目からは parent_project_id に初日のIDを入れて結ぶ（案件登録の連日イベントと同じ結び方）。
 *     中身（参加人数なども）は各日に同じ値。日付が飛ぶ・人数が合計のときは人が登録後に直す。
 *     作る日数は SfOpportunityMap::preview の series_days（下見の注意書きと同じ数）。開催日が空・日数が多すぎるときは初日だけ。
 *     受信箱の project_id には初日（親）の案件を入れる。
 *   ・営業担当（sales_owners）：担当営業のメールから名簿で1人に決まればその人。
 *     マイページから本人が登録したときは、決まらなくても押した本人を入れる（$fallbackSalesOwner）。
 *     ⚠ 受信箱（管理者）からの登録では押した人を入れない（押した管理者が営業とは限らないため）。
 *   ・収支の売上：SFの金額（税込）を税抜きにして、初日の案件に「仮」で入れる（prefillRevenue。2026-12-04 小沼さん）。
 */
final class SfInboxRegister
{
    /**
     * @param  string|null  $fallbackSalesOwner  メールで営業担当が決まらないときに入れる名前（マイページから本人が押したときだけ渡す）
     * @return array{ok: bool, message: string, project_id?: string}
     */
    public static function register(SfInboxItem $item, ?string $chosenOffice, ?string $byPersonId, ?string $fallbackSalesOwner = null): array
    {
        return DB::transaction(function () use ($item, $chosenOffice, $byPersonId, $fallbackSalesOwner) {
            // 押した瞬間の状態で確かめ直す（2人が同時に押しても二重にならないように）
            $fresh = SfInboxItem::lockForUpdate()->find($item->id);
            if (! $fresh || $fresh->status !== SfInboxItem::WAITING) {
                return ['ok' => false, 'message' => 'この商談は取り込み待ちではないので登録できません（すでに登録ずみか、見送りになっています）。'];
            }
            if ($fresh->project_id && Project::whereKey($fresh->project_id)->exists()) {
                return ['ok' => false, 'message' => "この商談はすでに案件（{$fresh->project_id}）になっています。"];
            }

            $p = SfOpportunityMap::preview($fresh->payload ?? []);
            // 受信箱の「✏ 編集」でとっておいた直し（2026-12-04 小沼さん）。無ければ null＝今までどおりSFの値。
            $edits = SfInboxDraft::editsOf($fresh);

            // 拠点：押したときに選んでいた拠点 → 直しの拠点 → SFの拠点
            $office = $edits['attributes']['office'] ?? $p['office'];
            $chosen = trim((string) $chosenOffice);
            if ($chosen !== '') {
                if (! self::isOffice($chosen)) {
                    return ['ok' => false, 'message' => "拠点「{$chosen}」はECSにありません。"];
                }
                $office = $chosen;
            }
            if ($office === null || $office === '') {
                return ['ok' => false, 'message' => '拠点が読み取れませんでした（SFの値：'.($p['office_raw'] ?? '空欄').'）。拠点を選んでから登録してください。'];
            }

            $attrs = self::attributes($p, $edits);
            $attrs['office'] = $office;
            $fallback = trim((string) $fallbackSalesOwner);
            if (empty($attrs['sales_owners']) && $fallback !== '') {
                $attrs['sales_owners'] = [$fallback];
            }
            $firstDate = $attrs['start_date'] ?? null;
            $firstDate = $firstDate ? Carbon::parse($firstDate)->toDateString() : null;
            $attrs['id'] = self::nextProjectId($firstDate);

            $project = Project::create($attrs);

            // 2日目から（連日イベント）。⚠ 同じトランザクションの中で作る＝途中で失敗したら初日ごと取り消される。
            $made = 0;
            $lastDate = $firstDate;
            $seen = [(string) $firstDate => true];
            foreach (self::seriesRows($p, $edits, $firstDate) as $row) {
                $date = (string) ($row['date'] ?? '');
                if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) || isset($seen[$date])) {
                    continue;
                }
                $seen[$date] = true;
                $day = $attrs;
                $day['id'] = self::nextProjectId($date);
                $day['start_date'] = $date;
                $type = (string) ($row['type'] ?? '本番');
                $day['date_type'] = SubDateProject::isType($type) ? $type : '本番';
                // 行ごとの集合・解散・人数（空なら1日目と同じ）＝案件登録の連日イベント（ProjectController::createSeriesDays）と同じ決まり
                if (preg_match('/^\d{1,2}:\d{2}$/', (string) ($row['start'] ?? ''))) {
                    $day['start_time'] = $row['start'];
                    $day['staff_meet_time'] = null;
                }
                if (preg_match('/^\d{1,2}:\d{2}$/', (string) ($row['end'] ?? ''))) {
                    $day['end_time'] = $row['end'];
                    $day['staff_leave_time'] = null;
                }
                if (ctype_digit((string) ($row['count'] ?? ''))) {
                    $day['required_count'] = (int) $row['count'];
                    $day['required_count_min'] = null;
                }
                $day['parent_project_id'] = $project->id;
                Project::create($day);
                $made++;
                $lastDate = $date;
            }

            // 差し込み案件の知らせ（先人 #19・2026-12-09）。トランザクションが確定してから送る（取り消されたら送らない）。
            NewProjectNotice::notify($project, $made, $made > 0 ? $lastDate : null, 'Salesforce受信箱から');

            $prefilled = self::prefillRevenue($project->id, $p['amount'] ?? null);

            $fresh->update([
                'status' => SfInboxItem::REGISTERED,
                'project_id' => $project->id,   // 初日（親）の案件
                'decided_by' => $byPersonId,
                'decided_at' => now(),
            ]);

            $message = "案件「{$project->project_name}」を登録しました（ID: {$project->id}）。";
            if ($edits !== null) {
                $message .= '「✏ 編集」で直した内容で作りました。';
            }
            if ($made > 0) {
                $message .= '連日イベントとして'.($made + 1)."日ぶん（{$firstDate}〜{$lastDate}）作りました。日付や参加人数が違う日は、案件を開いて直してください。";
            }
            if ($prefilled !== null) {
                $message .= '収支の売上に、SFの金額から税抜きで '.number_format($prefilled).'円 を仮に入れました（収支入力で確かめて保存してください）。';
            }

            return ['ok' => true, 'message' => $message, 'project_id' => $project->id];
        });
    }

    /**
     * 案件に入れる中身（ID・拠点を除く）＝SFの値に、受信箱の「✏ 編集」でとっておいた直しを重ねたもの。
     * ⚠ 直しを案件に当てるのはここ1か所（1件の登録・一括登録・受信箱の下見がみなここを通る）。2026-12-04 小沼さん。
     *
     * @param  array<string, mixed>  $p  SfOpportunityMap::preview の結果
     * @param  array<string, mixed>|null  $edits  SfInboxDraft::editsOf の結果（null＝直しなし）
     * @return array<string, mixed>
     */
    public static function attributes(array $p, ?array $edits): array
    {
        $attrs = SfOpportunityMap::toProjectAttributes($p) + [
            'office' => $p['office'],
            'date_type' => '本番',
            'is_recruiting' => true,
            'status' => '未着手',
            'staff_published' => false,
        ];
        if ($edits !== null) {
            // 直しは案件の編集画面で保存した値そのもの（空欄も「空にした」として当てる）。状態・公開は登録のときの決まりのまま。
            foreach ($edits['attributes'] as $k => $v) {
                if (in_array($k, ['id', 'status', 'staff_published'], true)) {
                    continue;
                }
                $attrs[$k] = $v;
            }
        }

        return $attrs;
    }

    /**
     * 2日目からの日程（連日イベント）。直しがあれば編集画面の「連日イベント」の行、無ければSFの開催日数（連続した日付）。
     *
     * @return list<array{date: string, type?: string, start?: ?string, end?: ?string, count?: ?string}>
     */
    public static function seriesRows(array $p, ?array $edits, ?string $firstDate): array
    {
        if ($edits !== null) {
            return array_values(array_filter((array) ($edits['series'] ?? []), 'is_array'));
        }
        $rows = [];
        $days = max(1, (int) ($p['series_days'] ?? 1));
        for ($i = 1; $i < $days && $firstDate !== null; $i++) {
            $rows[] = ['date' => Carbon::parse($firstDate)->addDays($i)->toDateString(), 'type' => '本番'];
        }

        return $rows;
    }

    /**
     * 収支の売上に、SFの商談金額（税込）から税抜き（÷1.1・円未満切り捨て）を仮に入れる（2026-12-04 小沼さん）。
     *   ・入れるのは初日（親）の案件だけ（商談の金額は連日ぶんまとめての額のため）。
     *   ・金額が空・0以下なら何もしない。
     *   ・すでに人が売上を入れている（収支の行があって売上が空でない）ときは上書きしない。
     *   ・revenue_source='sf' の印を付ける＝人が収支入力で保存するまで「仮」。経費が入るまでは未入力あつかい。
     *
     * @return int|null  入れた売上（税抜き）。入れなかったら null
     */
    public static function prefillRevenue(string $projectId, $amount): ?int
    {
        $amount = is_numeric($amount) ? (int) $amount : 0;
        if ($amount <= 0) {
            return null;
        }
        $fin = ProjectFinance::where('project_id', $projectId)->first();
        if ($fin && $fin->revenue !== null) {
            return null;   // 人が入れた売上は触らない
        }
        // 税込→税抜き。intdiv で割る＝小数の誤差で1円ずれないように（110000→100000）
        $revenue = intdiv($amount * 10, 11);

        ProjectFinance::updateOrCreate(
            ['project_id' => $projectId],
            [
                'revenue' => $revenue,
                'revenue_source' => ProjectFinance::SOURCE_SF,
                'revenue_sf_amount' => $amount,
            ]
        );

        return $revenue;
    }

    /** ECSの拠点か（拠点マスタに有効な名前があればそれを正とし、無ければ6拠点で見る）。 */
    public static function isOffice(string $name): bool
    {
        $names = Office::where('active', true)->pluck('name')->all();
        if ($names === []) {
            $names = SfOffice::ECS_OFFICES;
        }

        return in_array($name, $names, true);
    }

    /** 案件IDを発番：P-YYYY-NNNN（年は開催日。未定なら今年）。⚠ ProjectController::nextProjectId と同じ決まり。 */
    private static function nextProjectId(?string $startDate): string
    {
        $year = $startDate ? Carbon::parse($startDate)->year : Carbon::now()->year;
        $prefix = 'P-'.$year.'-';
        $maxSeq = Project::where('id', 'like', $prefix.'%')->pluck('id')
            ->map(fn ($id) => (int) substr($id, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }
}
