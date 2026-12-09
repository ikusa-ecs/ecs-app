<?php

namespace App\Http\Controllers;

use App\Models\AllowanceKindAmount;
use App\Models\AllowanceKindSetting;
use App\Support\StaffAllowances;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * 手当の種類と金額を変える（請求書チェックの「⚙ 手当の種類と金額」タブ・2026-12-09 小沼さん）。
 * 見るのは社員以上（タブは StaffInvoiceCheckController）、変える・足すのは**管理者以上**（ルートが tier:manager）。
 *
 * ・金額を変える＝「適用開始日（ふだんは今日）から この金額」を履歴に1行足す。その日より前の手当は前の金額のまま。
 *   同じ種類・同じ日をもう一度入れると上書き（打ちまちがいの直し方）。
 * ・もとからある種類は名前を変えない・消さない（名前で数え方が決まっているため）。金額と説明だけ変えられる。
 *   金額を入れる種類（キャンセル料・遅刻の減額・その他）と「1日分として数える」は説明だけ。
 * ・足した種類は「止める」と選択肢から消える（入っている手当は請求書の目安でそのまま数える）。消さない。
 * 読む側の正本＝App\Support\StaffAllowances（kinds／hints／amountOn）。
 */
class AllowanceKindController extends Controller
{
    /** 金額・説明を変える（1つの種類）。 */
    public function update(Request $request)
    {
        $all = array_keys(StaffAllowances::kinds(true));
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in($all)],
            'amount' => ['nullable', 'integer', 'min:0', 'max:200000'],
            'effective_from' => ['nullable', 'date'],
            'hint' => ['nullable', 'string', 'max:1000'],
        ], [], ['kind' => '手当の種類', 'amount' => '金額', 'effective_from' => '適用開始日', 'hint' => '説明']);
        $kind = $data['kind'];
        $by = (string) (Auth::user()->name ?? '');
        $done = [];

        // 金額（決まった金額の種類だけ）。今の金額と同じなら何もしない。
        if (StaffAllowances::isFixed($kind) && isset($data['amount'])) {
            $from = Carbon::parse($data['effective_from'] ?? Carbon::today())->format('Y-m-d');
            if ((int) $data['amount'] !== StaffAllowances::amountOn($kind, $from)) {
                AllowanceKindAmount::updateOrCreate(['kind' => $kind, 'effective_from' => $from],
                    ['amount' => (int) $data['amount'], 'created_by' => $by]);
                $done[] = '金額を '.number_format((int) $data['amount']).'円（'.Carbon::parse($from)->format('Y/n/j').'から）';
            }
        }

        // 説明。もとからある種類で規定の説明と同じ（または空）なら、書き換えを消して規定に戻す。
        if ($request->has('hint')) {
            $hint = trim((string) ($data['hint'] ?? ''));
            $current = StaffAllowances::hints()[$kind] ?? '';
            if ($hint !== $current) {
                $default = StaffAllowances::HINTS[$kind] ?? null;
                $setting = AllowanceKindSetting::firstOrNew(['kind' => $kind]);
                $setting->hint = ($hint === '' || $hint === $default) ? null : $hint;
                if (! $setting->exists) {
                    $setting->is_custom = false;
                    $setting->created_by = $by;
                }
                $setting->save();
                $done[] = '説明';
            }
        }

        return back()->with('ok', $done ? '「'.$kind.'」の'.implode('と', $done).'を変えました。' : '「'.$kind.'」は変わっていません（同じ内容でした）。');
    }

    /** 手当の種類を足す。 */
    public function store(Request $request)
    {
        $request->merge(['kind' => trim((string) $request->input('kind'))]);
        $data = $request->validate([
            // もとからある種類・足した種類（止めたものも）と同じ名前はだめ。
            'kind' => ['required', 'string', 'max:40', Rule::notIn(array_keys(StaffAllowances::KINDS)), Rule::unique('allowance_kind_settings', 'kind')],
            'mode' => ['required', Rule::in(['fixed', 'each'])],
            'amount' => ['nullable', 'integer', 'min:0', 'max:200000', 'required_if:mode,fixed'],
            'hint' => ['nullable', 'string', 'max:1000'],
        ], ['kind.not_in' => 'その名前の手当はもうあります。', 'kind.unique' => 'その名前の手当はもうあります（止めた手当も含みます）。',
            'amount.required_if' => '金額を入れてください（毎回金額を入れる手当なら「毎回入れる」を選んでください）。'],
            ['kind' => '手当の名前', 'amount' => '金額', 'hint' => '説明']);

        AllowanceKindSetting::create([
            'kind' => $data['kind'],
            'is_custom' => true,
            'amount' => $data['mode'] === 'fixed' ? (int) $data['amount'] : null,
            'hint' => trim((string) ($data['hint'] ?? '')) ?: null,
            'active' => true,
            'sort' => (int) AllowanceKindSetting::where('is_custom', true)->max('sort') + 1,
            'created_by' => (string) (Auth::user()->name ?? ''),
        ]);

        return back()->with('ok', '手当「'.$data['kind'].'」を足しました。「手当の記録」の種類から選べます。');
    }

    /** 足した種類を止める／戻す（止めると選択肢から消える・入っている手当はそのまま数える）。 */
    public function toggle(Request $request)
    {
        $data = $request->validate(['kind' => ['required', 'string']]);
        abort_unless(StaffAllowances::isCustom($data['kind']), 422, 'もとからある手当は止められません。');
        $s = AllowanceKindSetting::where('kind', $data['kind'])->firstOrFail();
        $s->active = ! $s->active;
        $s->save();

        return back()->with('ok', '手当「'.$s->kind.'」を'.($s->active ? '戻しました（選べるようになりました）。' : '止めました（選択肢から消えます。入っている手当はそのまま数えます）。'));
    }
}
