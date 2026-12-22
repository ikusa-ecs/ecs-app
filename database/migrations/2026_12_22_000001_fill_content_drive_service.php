<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * コンテンツと「コンテンツの表（データベースタブ）」の行を、はっきり分かるものだけ結ぶ（2026-12-22 小沼さん「わかるものはつないでいいよ」）。
 * 名前がずれていて「✖ 表の行が無い」になっていたもの。まだ選ばれていない（drive_service が空）コンテンツだけ入れる＝人が選んだものは変えない。
 * 迷うもの（電脳light・リモ会short・運動会・オードブル など）は入れない。マスタ「📁 ドライブの表とのつなぎ」で人が選ぶ。
 */
return new class extends Migration
{
    private const MAP = [
        'CT-002' => '秘密の会議室からの脱出',
        'CT-008' => '謎めく学校からの脱出',
        'CT-012' => '防災周遊謎解き 災害都市からの大脱出',
        'CT-033' => 'マダミス_青い月',
        'CT-034' => 'マダミス_赤いトランク',
        'CT-040' => 'リアル探偵_消えた資料',
        'CT-048' => 'オール社員感謝祭(リアル)',
        'CT-061' => '場所貸し',
        'CT-062' => 'ARENAイベント',
        'CT-076' => 'リモ探_消えた資料',
        'CT-077' => 'リモ探_消えた資料light',
        'CT-081' => 'オンライン ゾンビパンデミック',
        'CT-083' => 'オンライン ビジトレ',
        'CT-105' => 'チームビルディングBBQ_キラナ',
        'CT-149' => '脱出型お化け屋敷_うしろのひきこさん',
        'CT-151' => '縁日イベント',
        'CT-158' => 'リーダーシップ グレートチーム',
        'CT-174' => 'チームビルディングクルーズ',
        'CT-210' => 'e-sportsレクリエーション',
        'CT-215' => 'リアルビジトレ',
        'CT-226' => 'チームビルディング餅つき',
        'CT-229' => 'WAPPEN FACTORY_ワッペンワークショップ',
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('contents', 'drive_service')) {
            return;
        }
        foreach (self::MAP as $id => $service) {
            DB::table('contents')->where('id', $id)->whereNull('drive_service')->update(['drive_service' => $service]);
        }
    }

    public function down(): void
    {
        // 人があとから選び直したかもしれないので、戻さない
    }
};
