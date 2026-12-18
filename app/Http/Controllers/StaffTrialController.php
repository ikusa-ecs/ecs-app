<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Support\OfficeScope;
use App\Support\TrialStaff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * 🧪お試しスタッフの記録をまとめて消す（2026-12-17 小沼さん「取り消しもどこかで一括のができるようにしたい」）。
 * 正本＝App\Support\TrialStaff。社員以上だけ（ルートの門で止める）。
 *
 * 消すもの＝お試しスタッフ（S-TRIAL）が持っている行ぜんぶ（エントリー・アサイン・稼働希望・請求書・手当・プロフィールなど）。
 * 消さないもの＝お試しスタッフ本人の行（people）＝次に押したらすぐまた試せるように。
 * ⚠ テーブルが無い・列が無いサーバーでも落ちないよう、1つずつ有無を見てから消す。
 */
class StaffTrialController extends Controller
{
    /** staff_id（など）で消すテーブル。[テーブル, 列, 報告に出す名前（null＝出さない）] */
    private const TABLES = [
        ['applications', 'staff_id', 'エントリー'],
        ['shift_preferences', 'staff_id', '稼働希望'],
        ['staff_invoice_checks', 'staff_id', null],
        ['staff_allowances', 'staff_id', '手当'],
        ['staff_billing_profiles', 'staff_id', null],
        ['staff_billing_profile_logs', 'staff_id', null],
        ['staff_role_eligibility', 'staff_id', null],
        ['staff_skills', 'staff_id', null],
        ['staff_relations', 'staff_id', null],
        ['staff_relations', 'partner_id', null],
        ['staff_content_experience', 'staff_id', null],
        ['staff_role_experience', 'staff_id', null],
        ['staff_notifications', 'staff_id', null],
        ['person_notes', 'person_id', null],
        ['person_histories', 'target_id', null],
        ['google_calendar_events', 'person_id', null],
        ['google_calendar_links', 'person_id', null],
    ];

    /**
     * お試しで見る拠点を選ぶ（2026-12-18 小沼さん「東京の画面しか見れない」）。
     * 選んだ拠点はこのログインのあいだ覚える。空・知らない拠点＝自分の拠点に戻す。
     * お試しスタッフ本人の拠点は、次にスタッフ画面を開いたとき（門＝ActAsTrialStaff）に入れ替わる。
     */
    public function office(Request $request): RedirectResponse
    {
        $office = trim((string) $request->input('office', ''));
        if ($office !== '' && in_array($office, OfficeScope::options(), true)) {
            $request->session()->put(TrialStaff::SESSION_OFFICE, $office);
        } else {
            $request->session()->forget(TrialStaff::SESSION_OFFICE);
        }

        return redirect('/staff-portal');
    }

    public function reset(): RedirectResponse
    {
        $id = TrialStaff::ID;
        $counts = ['エントリー' => 0, 'アサイン' => 0, '稼働希望' => 0, '請求書' => 0, '手当' => 0];

        DB::transaction(function () use ($id, &$counts) {
            // ① アサインは1件ずつモデルで消す＝カレンダーの印・Dの写し（DirectorSync が保存のあとに合わせる）・案件の編集履歴が、ふだんの「外す」と同じに動く。
            if (Schema::hasTable('assignments')) {
                foreach (Assignment::where('staff_id', $id)->get() as $a) {
                    $a->delete();
                    $counts['アサイン']++;
                }
            }

            // ② 請求書：先に立替の写真（サーバーのファイル）を消してから、子の行→本体の順に消す。
            //   ⚠ 子の行は「親を消すと一緒に消える」設定だが、SQLite では効かないことがあるので自分で消す。
            if (Schema::hasTable('staff_invoices')) {
                $invIds = DB::table('staff_invoices')->where('staff_id', $id)->pluck('id')->all();
                if ($invIds) {
                    if (Schema::hasTable('staff_invoice_expenses') && Schema::hasColumn('staff_invoice_expenses', 'photo_path')) {
                        $paths = DB::table('staff_invoice_expenses')->whereIn('staff_invoice_id', $invIds)
                            ->where('photo_path', '!=', '')->pluck('photo_path')->filter()->all();
                        if ($paths) {
                            Storage::disk('local')->delete($paths);
                        }
                    }
                    foreach (['staff_invoice_items', 'staff_invoice_travels', 'staff_invoice_expenses'] as $child) {
                        if (Schema::hasTable($child)) {
                            DB::table($child)->whereIn('staff_invoice_id', $invIds)->delete();
                        }
                    }
                    $counts['請求書'] = DB::table('staff_invoices')->whereIn('id', $invIds)->delete();
                }
                // 写真の置き場所（staff_invoices/S-TRIAL/…）に残ったファイルもまとめて消す。
                Storage::disk('local')->deleteDirectory('staff_invoices/'.$id);
            }

            // ③ そのほか、お試しスタッフの行。DB::table で消す＝モデルの「お試しを隠す」絞り込みを通らない。
            foreach (self::TABLES as [$table, $col, $label]) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                    continue;
                }
                $n = DB::table($table)->where($col, $id)->delete();
                if ($label) {
                    $counts[$label] += $n;
                }
            }
        });

        $parts = [];
        foreach ($counts as $label => $n) {
            $parts[] = $label.$n.'件';
        }

        return redirect('/staff-portal')
            ->with('trial_status', '🧹 お試しの記録を消しました（'.implode('・', $parts).'）');
    }
}
