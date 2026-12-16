<?php

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Support\DirectorSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * P-2026-0530 を、2026-12-16 14:20 の取込の前に戻す（小沼さん 12/16「0530は元に戻す仕組みを作って」）。
 *
 * 【何があったか】大阪のアサイン表の 1/21「格付けバトル」NTTデータMHIシステムズ様を、
 *   まちがえて P-2026-0530（『会議室』・下関・東京→福岡の巻き取り）につないで上書きした。
 *   正しくは P-2026-0531（『格付け』・東京→大阪の巻き取り・依頼表 No.593）。0531 には入れ直し済み。
 *
 * 【戻すもの】そのとき変わった17項目（編集履歴に残っている「前の値」）と、足した大阪の7人のアサイン。
 *   D の写し（菅井 遥）は、アサインを消すと DirectorSync が合わせ直す。
 *
 * ⚠ そのあと誰かが 0530 を直していたら、触らない（運営シートURLと集合時間が取込の値のままのときだけ戻す）。
 * ⚠ 2回流しても同じ（2回目は値が戻っているので何もしない）。
 */
return new class extends Migration
{
    private const ID = 'P-2026-0530';

    private const DATE = '2026-01-21';

    /** 取込で入った値（これが今も残っているときだけ戻す）。 */
    private const IMPORTED_SHEET_URL = '260121_格付けバトル_関西拠点_株式会社NTTデータMHIシステムズ様_運営シート_本多';

    /** 編集履歴の「前の値」。（空）は null。 */
    private const BEFORE = [
        'start_time' => '15:30',
        'event_enter_time' => '17:30',
        'event_start_time' => '18:00',
        'event_end_time' => '20:00',
        'guest_count' => 115,
        'team_count' => 3,
        'format' => null,
        'broadcast' => null,
        'operation_place' => '現地',
        'assembly_type' => null,
        'lodging' => '要確認',
        'staff_role' => null,
        'transport' => null,
        'pub_logo' => null,
        'pub_article' => null,
        'pub_video' => null,
        'ops_sheet_url' => '全体管理シート_NTTデータMHIシステムズ様',
    ];

    /** 取込で足した大阪の人（この日・この案件の行だけ消す）。 */
    private const ADDED = ['菅井 遥', '池田昌広', '塩﨑 陽矢', '小林果矢', '阪東優美', '横田恵理', '後藤モナ'];

    public function up(): void
    {
        if (! Schema::hasTable('projects') || ! Schema::hasTable('assignments')) {
            return;
        }
        $p = Project::find(self::ID);
        if (! $p || (string) $p->ops_sheet_url !== self::IMPORTED_SHEET_URL || (string) $p->start_time !== '15:00') {
            return;
        }

        // 項目＝ふつうに保存する（編集履歴に「戻した」ことが残る）。
        $p->fill(self::BEFORE)->save();

        // アサイン＝足した7人の、この日の行だけ。今日（12/16）より前に入っていた行は消さない。
        $ids = Person::whereIn('name', self::ADDED)->pluck('id')->all();
        Assignment::where('project_id', self::ID)
            ->whereDate('date', self::DATE)
            ->whereIn('staff_id', $ids)
            ->where(fn ($q) => $q->whereNull('assigned_at')->orWhere('assigned_at', '>=', '2026-12-16 00:00:00'))
            ->get()
            ->each(fn (Assignment $a) => $a->delete());

        DirectorSync::refreshMirror(self::ID);
    }

    public function down(): void
    {
        // 戻さない（まちがいを戻すための直しなので、やり直しはしない）。
    }
};
