<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\BroadcastMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Administrator（全権）専用の管理コンソール。
 *
 * 権限4段階のうち「Administrator だけができること」をこの1画面に集約する。
 *   ・権限変更（社員の昇格／降格＝この画面のメイン機能）
 *   ・共通設定（マスタ削除・システム設定）／アカウント発行 などへの入口（集約リンク）
 *
 * ルートは tier:admin で保護（管理者・社員には見えない）。
 */
class AdminConsoleController extends Controller
{
    /** 権限一覧を表示（社員ごとに現在の権限＋変更プルダウン）。 */
    public function index(Request $request)
    {
        // 表示する拠点（2026-12-02 小沼さん「全拠点と拠点ごとを選べるように」）。null＝全拠点。
        // ほかの画面と同じスイッチ（partials.office_switch）＝はじめは自分の拠点。
        $office = \App\Support\OfficeScope::filter($request);

        return view('admin_console', [
            // 並びは社員名簿と同じ社歴順（入社日の古い人が上・未入力は末尾）。
            'employees'      => $employees = Person::employees()->bySeniority()->get(),
            // 拠点ごとに分けて並べる（2026-12-02 小沼さん「東京とか名古屋とか所属ごとに分けて」）。
            // 並びは拠点スイッチと同じ（拠点マスタの順）。拠点が空の人は東京（ほかの画面と同じ考え方＝OfficeScope）。
            'employeeGroups' => array_filter($this->groupByOffice($employees), fn ($k) => $office === null || $k === $office, ARRAY_FILTER_USE_KEY),
            'officeScope'    => $office,
            // 「イベプラをまとめて管理者に」のボタンに出す人数（0なら押せない）。表示している拠点の人だけ。
            'eveplaPromoteCount' => $this->eveplaToPromote($office)->count(),
            'staffCount'     => Person::staff()->notTrial()->count(),   // 🧪お試しスタッフは数えない（12/17）
            // 「スタッフを社員に切り替える」の選択肢（在籍中のスタッフ・あいうえお順）。
            // 🧪お試しスタッフは社員に切り替えさせない（12/17）。
            'staffChoices'   => Person::staff()->notTrial()->inService()->byKana()->get(['id', 'name', 'office']),
            'adminCount'     => Person::where('permission', 'admin')->count(),
            // 表示用ラベル・色はビューの @php に頼らずコントローラから渡す（Blade の @php 挙動に依存しない）
            'permLabels'     => ['employee' => '社員', 'manager' => '管理者', 'admin' => 'Administrator'],
            'permBadgeColor' => ['employee' => '#6e5b49', 'manager' => '#2c6ca0', 'admin' => '#b5673a'],
            // 外のシステムに渡すAPIの鍵（2026-12-02）。使える鍵が上・止めた鍵は下。
            'apiClients'     => \App\Models\ApiClient::orderByRaw('revoked_at is not null')->orderByDesc('id')->get(),
        ]);
    }

    /**
     * 社員を拠点ごとに分ける。返り値＝拠点名 => 社員の束（中は社歴順のまま）。
     * 拠点マスタの順に並べ、マスタに無い拠点（止めた拠点など）は最後に足す＝だれも消えない。
     *
     * @return array<string, \Illuminate\Support\Collection>
     */
    private function groupByOffice($employees): array
    {
        $groups = $employees->groupBy(fn (Person $p) => $p->office ?: \App\Support\OfficeScope::DEFAULT_OFFICE);
        $out = [];
        foreach (\App\Support\OfficeScope::options() as $office) {
            if ($groups->has($office)) {
                $out[$office] = $groups->pull($office);
            }
        }
        foreach ($groups as $office => $people) {
            $out[$office] = $people;
        }

        return $out;
    }

    /**
     * お知らせメールの送り先を数える（送る前の確認用）。2026-10-22 baba要望。
     * 返すのは id と名前だけ（画面のJSがこの id を BATCH 人ずつ送信に回す）。
     */
    public function broadcastPreview(Request $request)
    {
        $data = $request->validate(['target' => ['required', Rule::in(array_keys(BroadcastMail::TARGETS))]]);
        $people = BroadcastMail::recipients($data['target']);

        return response()->json([
            'count' => $people->count(),
            'ids'   => $people->map(fn (Person $p) => (string) $p->getKey())->all(),
            'batch' => BroadcastMail::BATCH,
        ]);
    }

    /** お知らせメールを送る（1回で BATCH 人まで）。⚠ 件名・本文は保存しない。 */
    public function broadcastSend(Request $request)
    {
        $data = $request->validate([
            'target'  => ['required', Rule::in(array_keys(BroadcastMail::TARGETS))],
            'ids'     => ['required', 'array', 'max:'.BroadcastMail::BATCH],
            'ids.*'   => ['string'],
            'subject' => ['required', 'string', 'max:200'],
            'body'    => ['required', 'string', 'max:10000'],
        ], [], ['subject' => '件名', 'body' => '本文']);

        return response()->json(
            BroadcastMail::sendTo($data['ids'], $data['target'], $data['subject'], $data['body'])
        );
    }

    /** 1人の権限を変更する。 */
    public function updatePermission(Request $request)
    {
        $data = $request->validate([
            'id'         => ['required', 'string', Rule::exists('people', 'id')],
            'permission' => ['required', Rule::in(['employee', 'manager', 'admin'])],
        ], [], [
            'permission' => '権限',
        ]);

        $me = Auth::user();
        $target = Person::findOrFail($data['id']);
        $new = $data['permission'];

        // 権限変更は社員のみ（スタッフは role=staff・権限=staff 固定）。
        if ($target->role !== 'employee') {
            return back()->with('admin_error', 'スタッフの権限は変更できません（権限変更は社員が対象です）。');
        }

        // 自分自身の Administrator 権限は外せない（自分を締め出す事故を防ぐ）。
        if ($target->getKey() === $me->getKey() && $new !== 'admin') {
            return back()->with('admin_error', '自分自身のAdministrator権限は外せません。他のAdministratorに依頼してください。');
        }

        // 最後の Administrator を降格させない（全権が誰もいなくなるのを防ぐ）。
        if ($target->permission === 'admin' && $new !== 'admin') {
            $adminCount = Person::where('permission', 'admin')->count();
            if ($adminCount <= 1) {
                return back()->with('admin_error', '最後のAdministratorの権限は外せません。先に別の人をAdministratorにしてください。');
            }
        }

        if ($target->permission === $new) {
            return back()->with('admin_status', "{$target->name} さんの権限は変わりませんでした（すでに同じ権限です）。");
        }

        $labels = ['employee' => '社員', 'manager' => '管理者', 'admin' => 'Administrator'];
        $old = $labels[$target->permission] ?? $target->permission;

        $target->permission = $new;
        $target->save();

        return back()->with('admin_status', "{$target->name} さんの権限を「{$old}」→「{$labels[$new]}」に変更しました。");
    }

    /**
     * スタッフを社員に切り替える（2026-12-17 小沼さん「内定者が社員になるとき」）。Administrator だけ（ルートは tier:admin）。
     * ⚠ ID は S- のまま変えない（小沼さん了承）。アサイン・経験回数・請求などの記録が people.id でつながっているため、
     *   ID を変えたり社員を新しく発行したりすると、内定者時代の記録が切れて同じ人が2人になる。
     * 1人を save する＝編集履歴（PersonHistoryRecorder）に「区分：スタッフ → 社員」などが残る。
     */
    public function staffToEmployee(Request $request)
    {
        $target = Person::find((string) $request->input('id'));
        $data = $request->validate([
            'id'            => ['required', 'string', Rule::exists('people', 'id')],
            'permission'    => ['required', Rule::in(['employee', 'manager', 'admin'])],
            'department'    => ['nullable', Rule::in(\App\Support\Departments::ALL)],
            'departments'   => ['nullable', 'array'],
            'departments.*' => [Rule::in(\App\Support\Departments::ALL)],
            'hire_date'     => ['nullable', 'date'],
            // 会社のメールに変えるときだけ入れる（空なら今のまま）。
            'email'         => ['nullable', 'email', Rule::unique('people', 'email')->ignore($target?->getKey(), 'id')],
        ], [
            'email.unique' => 'このメールアドレスは既に使われています。',
        ], [
            'permission' => '権限', 'department' => '主な所属', 'hire_date' => '入社日', 'email' => 'メールアドレス',
        ]);

        if (! $target || $target->role !== 'staff') {
            return back()->with('admin_error', 'この人はスタッフではないため、切り替えできません。');
        }

        $target->role = 'employee';
        $target->permission = $data['permission'];
        $target->department = ($data['department'] ?? null) ?: null;
        $target->departments = \App\Support\Departments::normalize($data['department'] ?? null, $data['departments'] ?? []);
        if (! empty($data['hire_date'])) {
            $target->hire_date = $data['hire_date'];
        }
        if (! empty($data['email'])) {
            $target->email = $data['email'];
        }
        $target->save();
        \Illuminate\Support\Facades\Log::info('スタッフを社員に切り替え', ['by' => Auth::id(), 'id' => $target->id]);

        $labels = ['employee' => '社員', 'manager' => '管理者', 'admin' => 'Administrator'];

        return back()->with('admin_status', "{$target->name} さん（{$target->id}）をスタッフから社員（権限：{$labels[$data['permission']]}）に切り替えました。IDはそのまま、これまでの記録も残っています。");
    }

    /**
     * イベプラの社員を、まとめて管理者にする対象（2026-12-02 小沼さん「イベプラは管理者。いっぱいいて面倒」）。
     * ＝在籍中の社員で、所属（兼務を含む）にイベプラがあり、いまの権限が「社員」の人だけ。
     * ⚠ 上げるだけ。管理者・Administratorの人には触らない（下げる事故を起こさない）。
     */
    private function eveplaToPromote(?string $office = null)
    {
        return Person::employees()->where('active', true)->where('permission', 'employee')->get()
            ->filter(fn (Person $p) => in_array('イベプラ', $p->departmentList(), true))
            // 拠点で絞るときは、一覧の分け方と同じ（拠点が空の人は東京）。null＝全拠点。
            ->filter(fn (Person $p) => $office === null || ($p->office ?: \App\Support\OfficeScope::DEFAULT_OFFICE) === $office)
            ->values();
    }

    public function promoteEvepla(Request $request)
    {
        // 画面で見ていた拠点の人だけ（見えていない拠点の人を変えない）。値はフォームの hidden で受け取る。
        $office = \App\Support\OfficeScope::fromValue($request->input('office'));
        $targets = $this->eveplaToPromote($office);
        if ($targets->isEmpty()) {
            return back()->with('admin_status', 'イベプラで「社員」のままの人はいませんでした（変更なし）。');
        }

        // 1人ずつ save する＝編集履歴（PersonHistoryRecorder・先人 #48）に「権限：社員 → 管理者」が残る。
        //   まとめて update すると保存イベントを通らず、履歴に残らない。
        Person::whereIn('id', $targets->pluck('id'))->get()->each(function (Person $p) {
            $p->permission = 'manager';
            $p->save();
        });
        \Illuminate\Support\Facades\Log::info('イベプラをまとめて管理者に', ['by' => Auth::id(), 'ids' => $targets->pluck('id')->all()]);

        return back()->with('admin_status', 'イベプラの '.$targets->count().'名 を「社員」→「管理者」に変更しました：'.$targets->pluck('name')->implode('、'));
    }

    /**
     * 名簿のCSV書き出し（GET /admin-console/people.csv・Administratorだけ）（2026-12-02 小沼さん）。
     * ECSの社員IDと名前・メールを、ほかのシステム（駐車場アプリの「社員リスト」など）に渡すため。
     * 先頭6列は駐車場アプリの「社員リスト」と同じ並び（名前・名字・メール・LINEユーザーID・ECSの社員ID・車両管理担当）＝そのまま貼れる。
     * who＝employee（社員だけ・はじめ）／staff（スタッフだけ）／all（全員）。退職した人は retired=1 のときだけ入れる。
     * Excel でそのまま開けるよう UTF-8 BOM 付き。
     */
    public function exportPeopleCsv(Request $request)
    {
        $who = (string) $request->query('who', 'employee');
        // 🧪お試しスタッフ（S-TRIAL）は名簿に出さない（2026-12-17 小沼さん・正本 TrialStaff）。
        $query = Person::query()->notTrial()->byKana();
        if ($who === 'employee') {
            $query->employees();
        } elseif ($who === 'staff') {
            $query->staff();
        }
        if (! $request->boolean('retired')) {
            $query->inService();
        }
        $roles = ['employee' => '社員', 'staff' => 'スタッフ'];
        $perms = ['staff' => 'スタッフ', 'employee' => '社員', 'manager' => '管理者', 'admin' => 'Administrator'];

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM（Excelで文字化けしない）
        fputcsv($handle, ['名前', '名字', 'メール', 'LINEユーザーID', 'ECSの社員ID', '車両管理担当', '区分', '権限', '拠点', '在籍']);
        foreach ($query->get() as $p) {
            $name = trim((string) $p->name);
            fputcsv($handle, [
                $name,
                preg_split('/[\s　]+/u', $name)[0] ?? $name,   // 名字＝名前の空白より前（空白が無ければ名前のまま）
                (string) $p->email,
                '',
                (string) $p->id,
                '',
                $roles[$p->role] ?? (string) $p->role,
                $perms[$p->permission] ?? (string) $p->permission,
                (string) $p->office,
                $p->active === false || $p->active === 0 ? '退職' : '在籍',
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        $label = ['employee' => '社員', 'staff' => 'スタッフ', 'all' => '全員'][$who] ?? '社員';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"people.csv\"; filename*=UTF-8''".rawurlencode('ECS名簿_'.$label.'_'.now('Asia/Tokyo')->format('Ymd').'.csv'),
        ]);
    }
}
