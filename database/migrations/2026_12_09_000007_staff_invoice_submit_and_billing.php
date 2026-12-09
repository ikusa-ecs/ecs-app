<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * スタッフの請求書・第2歩（2026-12-09 小沼さん）。流れ＝作成 → 提出 → チェック（ECS）→ OK → 格納（Googleドライブ）。
 *
 * staff_billing_profiles     … 請求元・振込先（1人1行・毎月使い回す）。⚠ 中身は全部「暗号化」して入れる（モデルの encrypted）。
 *                               DBをそのまま見られても、住所・口座は読めない。列は text（暗号化すると長くなるため）。
 * staff_billing_profile_logs … 本人以外が中身を見た・本人が直した、の記録（誰が・いつ・どの項目か。値そのものは残さない）。
 * staff_invoices に足す列     … 提出・差し戻し・OK・格納の状態と日時、提出したときの明細（金額と品目だけ・個人情報は入れない）。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_billing_profiles')) {
            Schema::create('staff_billing_profiles', function (Blueprint $table) {
                $table->string('staff_id', 40)->primary();
                // ↓ すべて暗号化して入れる（StaffBillingProfile の casts）
                $table->text('name')->nullable();
                $table->text('postal')->nullable();
                $table->text('address')->nullable();
                $table->text('building')->nullable();
                $table->text('tel')->nullable();
                $table->text('email')->nullable();
                $table->text('reg_no')->nullable();       // 登録番号（T＋13けた・任意）
                $table->text('bank_name')->nullable();
                $table->text('bank_branch')->nullable();
                $table->text('bank_type')->nullable();    // 普通／当座
                $table->text('bank_number')->nullable();
                $table->text('bank_holder')->nullable();  // 口座名義（カナ）
                $table->boolean('has_reg_no')->default(false);   // 番号が有るか（社員に見せてよいのは「有る・無い」だけ）
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('staff_billing_profile_logs')) {
            Schema::create('staff_billing_profile_logs', function (Blueprint $table) {
                $table->id();
                $table->string('staff_id', 40);           // だれの情報か
                $table->string('actor_id', 40)->nullable();
                $table->string('actor_name', 100)->nullable();
                $table->string('action', 30);             // edit／view／pdf／store
                $table->string('fields', 300)->nullable(); // 直した項目の名前（値は残さない）
                $table->timestamp('created_at')->nullable();
                $table->index(['staff_id', 'created_at']);
            });
        }
        Schema::table('staff_invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('staff_invoices', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable();
                $table->json('snapshot')->nullable();          // 提出したときの品目・金額（個人情報は入れない）
                $table->timestamp('returned_at')->nullable();
                $table->string('returned_by', 100)->nullable();
                $table->text('return_comment')->nullable();
                $table->boolean('was_returned')->default(false); // 一度でも差し戻された＝格納のファイル名に【修正】
                $table->timestamp('approved_at')->nullable();
                $table->string('approved_by', 100)->nullable();
                $table->timestamp('stored_at')->nullable();
                $table->string('stored_by', 100)->nullable();
                $table->string('drive_file_id', 200)->nullable();
                $table->string('drive_file_url', 500)->nullable();
                $table->string('drive_file_name', 300)->nullable();
                $table->string('store_error', 300)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('staff_invoices', function (Blueprint $table) {
            foreach (['submitted_at', 'snapshot', 'returned_at', 'returned_by', 'return_comment', 'was_returned', 'approved_at', 'approved_by',
                'stored_at', 'stored_by', 'drive_file_id', 'drive_file_url', 'drive_file_name', 'store_error'] as $c) {
                if (Schema::hasColumn('staff_invoices', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('staff_billing_profile_logs');
        Schema::dropIfExists('staff_billing_profiles');
    }
};
