<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 拠点が空欄のスタッフを「東京」にする（2026-12-04 小沼さん「拠点書いてない人東京でいれてほしい」）。
 *
 * なぜ：空欄の人は画面の多くで東京あつかいになっているが、ヘルプの自動記録（CrossOfficeHelp）は
 *   空欄を「拠点不明」として扱うので、東京の人を名古屋の案件に入れても「東京からヘルプ」が付かなかった
 *   （1/21 ブロンコビリー名古屋の池田裕子さんで発覚）。本番で空欄だったのはスタッフ29人（社員は0人）。
 * ⚠ スタッフだけ・空欄の人だけを書き換える。すでに拠点が入っている人には触らない。
 * 戻すことはしない（どの人が空欄だったかは区別できなくなるため、down は何もしない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('people')
            ->where('role', 'staff')
            ->where(function ($q) {
                $q->whereNull('office')->orWhere('office', '');
            })
            ->update(['office' => '東京']);
    }

    public function down(): void
    {
        // 何もしない（上の説明のとおり）。
    }
};
