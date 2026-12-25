<?php

namespace App\Models;

use App\Support\ProjectHistoryRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 案件。テーブルは projects。設計書8章の projects に対応。
 */
class Project extends Model
{
    protected $table = 'projects';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'content_ids' => 'array',
            'content_names' => 'array',
            'sales_owners' => 'array',
            'base_locations' => 'array',
            'arena_options' => 'array',
            'start_date' => 'date',
            'extra_published_at' => 'date',
            'drive_folder_at' => 'datetime',   // ドライブのフォルダを作った日時（2026-12-04・ProjectDriveFolder）
            'is_recruiting' => 'boolean',
            'is_multi' => 'boolean',
            'is_outdoor' => 'boolean',
            'is_toc' => 'boolean',
            'count_tentative' => 'boolean',
            'team_tentative' => 'boolean',
            'is_repeat' => 'boolean',
            'alcohol' => 'boolean',
            'event_time_tbd' => 'boolean',
            'prep_line_sent' => 'boolean',
            'prep_line_created' => 'boolean',   // 画面の名前は「LINE招待」（2026-12-15）
            'prep_line_box' => 'boolean',       // 「LINE作成」＝箱を作った（2026-12-15）
            'prep_line_double_check' => 'boolean',
            'prep_handover' => 'boolean',
            'prep_script' => 'boolean',
            'staff_published' => 'boolean',
            'staff_extra' => 'boolean',   // null に意味がある（区分に合わせる）。正本＝StaffExtra
            // どの拠点のスタッフに公開しているか（null＝これまでどおり関わる全拠点）。正本＝App\Support\OfficePublish（2026-09-30）
            'published_offices' => 'array',
            // 拠点ごとの必要人数（例 {"東京":1,"名古屋":9}・null＝運営人数1つで動く）。正本＝App\Support\OfficeCounts（2026-10-09）
            'office_counts' => 'array',
            'is_archived' => 'boolean',   // 手動アーカイブ（null=自動判定）
            // イベント数に数えるか（null=自動判定／true=数える／false=数えない・先-2）
            'count_as_event' => 'boolean',
            'is_cancelled' => 'boolean',   // キャンセルになった案件（2026-08-26）
            'no_assign' => 'boolean',      // アサイン不要＝IKUSAは運営に入らない（2026-10-09）。正本＝scopeNeedsAssign
        ];
    }

    /**
     * 編集履歴（先-1／2026-08-18）を残すための入口。
     * 案件を書き換える画面はどれもここを通るので、画面ごとの書き足しは要らない。
     * 中身は App\Support\ProjectHistoryRecorder に置く（このモデルは薄いままにする）。
     */
    protected static function booted(): void
    {
        // 会場住所（location）から「都道府県・市区町村」を切り出して写す（2026-09-03）。
        // ⚠ location は自由記述の1本なので、そのままでは場所で探せない
        //   （体験先さがし /taiken-search で「千葉県流山市の近く」を出したい）。
        // ⚠ 切り出し方の正本は App\Support\AddressParts。ここには書かない。
        // ⚠ 都道府県が書かれていない住所は空のまま（推測で埋めない＝間違いに気づけなくなる）。
        // ⚠ 保存する画面がいくつもあるので、入口はここ1つにする（画面ごとに書くと片方だけ抜ける）。
        static::saving(function (Project $project) {
            if (! $project->isDirty('location') && $project->exists) {
                return;
            }
            $parts = \App\Support\AddressParts::of($project->location);
            $project->prefecture = $parts['prefecture'] !== '' ? $parts['prefecture'] : null;
            $project->city = $parts['city'] !== '' ? $parts['city'] : null;
        });

        // ARENA場所貸しは音響をアリーナのものを使う＝はじめから「会場音響」（2026-12-18 小沼さん）。
        // ⚠ 作るときだけ・音響が空のときだけ（あとで手で直したものは上書きしない）。
        // ⚠ 案件登録・Salesforce受信箱・CSV取込など入口がいくつもあるので、ここ1か所で入れる。画面側も同じ（project_form の onFormatChange）。
        static::creating(function (Project $project) {
            if (str_contains((string) $project->format, 'ARENA') && trim((string) $project->audio_equipment) === '') {
                $project->audio_equipment = '会場音響';
            }
        });

        static::created(fn (Project $project) => ProjectHistoryRecorder::recordCreated($project));
        static::updated(fn (Project $project) => ProjectHistoryRecorder::recordUpdated($project));
        // 開催日を変えたら、アサインの日付も一緒に移す（2026-10-09）。中身は AssignmentDateFollow。
        static::updated(fn (Project $project) => \App\Support\AssignmentDateFollow::follow($project));
        static::deleted(fn (Project $project) => ProjectHistoryRecorder::recordDeleted($project));
        // 移動・車両がレンタカーになったら、Dへチャットワークで知らせてタスクを付ける（2026-12-18 小沼さん）。中身は RentacarNotice。
        static::saved(fn (Project $project) => \App\Support\RentacarNotice::onSaved($project));
        // アサイン状況が「確定」になったら、Dのうちマイページの通知をオンにした人へ知らせる（2026-12-22 小沼さん）。中身は AssignConfirmNotice。
        static::saved(fn (Project $project) => \App\Support\AssignConfirmNotice::onSaved($project));

        // 登録ずみのイベントカレンダーの予定も自動で直す（2026-12-23 小沼さん）。送るのは画面に返事を返したあと。中身は CalendarFollow。
        static::updated(fn (Project $project) => \App\Support\CalendarFollow::projectChanged($project->id));

        // 開催日が変わったら、その拠点のアサイン担当に知らせる（2026-12-25 小沼さん）。送るのは画面に返事を返したあと。中身は ProjectChangeNotice。
        static::updated(fn (Project $project) => \App\Support\ProjectChangeNotice::projectUpdated($project));

        // Googleカレンダーの「直す必要がある」印（2026-08-27）。中身は CalendarSyncQueue に置く。
        // ⚠ ここで Google へは送らない。送るのは別のタイミング。
        //   通信が遅い・失敗したときに案件の保存そのものが止まらないようにするため。
        static::saved(fn (Project $project) => \App\Support\CalendarSyncQueue::markSaved($project));
        // ⚠ 削除は「消えたあと」に呼ばれる。予定IDは待ち行列に残っているので、それを頼りに消す。
        static::deleted(fn (Project $project) => \App\Support\CalendarSyncQueue::markDeleted($project));
    }

    /**
     * キャンセルになっていない案件だけ。
     *
     * 中止になった案件を「これからの仕事」として並べる画面（アサイン表・D決め・
     * 公開ボード・日別ボード・スタッフ画面など）で使う。
     * ⚠ 案件一覧・収支・編集履歴には出す（記録なので隅すと見つからなくなる。
     *   とくに収支はキャンセル料が発生する）。
     */
    public function scopeNotCancelled($query)
    {
        return $query->where(function ($q) {
            $q->where('is_cancelled', false)->orWhereNull('is_cancelled');
        });
    }

    /**
     * 人を入れる案件だけ（「アサイン不要」の印が付いていないもの・2026-10-09 baba要望）。
     *
     * 例：会場備え付けのBBQ＝IKUSAのアクティビティではないので、Dもスタッフも要らない。
     * 使うのは**人を入れる画面**＝日別ボード・D決め・公開ボード・スタッフ画面の募集・自動アサイン・
     * 希望の数・危険日など。⚠ 案件一覧・アサイン表・収支・編集履歴には出す（案件があること・売上は残す）。
     */
    public function scopeNeedsAssign($query)
    {
        return $query->where(function ($q) {
            $q->where('no_assign', false)->orWhereNull('no_assign');
        });
    }

    /**
     * 人を入れる案件＋「アサイン不要」でも**もう人が入っている**案件（2026-12-17 小沼さん
     * 「社員がアサインされてるのに日別ボードに出ないのはこまる」）。
     * 人が入っている＝D・SDが決まっている、またはキャンセルでないアサインが1件でもある。
     * さらに、**ヘルプ・巻き取りで受け取った拠点**では「アサイン不要」を見ない（同日 小沼さん
     * 「他拠点が自拠点では人がいらないからアサイン不要にしている場合もある」）。
     * 印は案件に1つだけなので、登録した拠点が「うちでは不要」の意味で付けると、受け取った拠点からも消えてしまうため。
     * $office ＝いま見ている拠点（null＝全拠点＝どこかの拠点に渡している案件は出す）。
     * 使うのは日別ボードだけ（入っている人が見えなくなると困るため）。募集・自動アサインなどは needsAssign のまま。
     */
    public function scopeNeedsAssignOrStaffed($query, ?string $office = null)
    {
        return $query->where(function ($q) use ($office) {
            $q->where('no_assign', false)->orWhereNull('no_assign')
                ->orWhereHas('shares', fn ($s) => $office ? $s->whereIn('office', \App\Support\OfficeScope::members($office)) : $s)
                ->orWhereNotNull('director_id')
                ->orWhereNotNull('sd_id')
                ->orWhereIn('id', Assignment::query()->select('project_id')->where('status', '!=', 'キャンセル'));
        });
    }

    /** 編集履歴（新しい順に取り出すのは呼び出し側で）。 */
    public function histories(): HasMany
    {
        return $this->hasMany(ProjectHistory::class, 'project_id');
    }

    /** ディレクター（社員）。people を参照。 */
    public function director(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'director_id');
    }

    /** SD（サブディレクター・社員）。people を参照。 */
    public function subDirector(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'sd_id');
    }

    /** 物品担当（社員）。people を参照。 */
    public function goodsOwner(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'goods_owner_id');
    }

    /** 拠点間の共有（ヘルプ／巻き取りで関わっている拠点）。全拠点運用・設計書19.2。 */
    public function shares(): HasMany
    {
        return $this->hasMany(ProjectShare::class, 'project_id');
    }
}
