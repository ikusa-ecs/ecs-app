<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarLink;
use App\Models\Project;
use App\Support\ProjectEventCalendar;
use App\Support\GoogleCalendarSync;
use App\Support\MyGoodsCases;
use App\Support\OfficeScope;
use App\Support\PersonalCases;
use App\Support\SfInboxOwner;
use App\Support\SfOffice;
use App\Support\SfOpportunityMap;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * マイページ（S-015 / /mypage）。
 *
 * これまで画面は public/ecs/data/cases.js（仮データ）と、Blade内ベタ書きの
 * MY_ASSIGN（案件ID→自分のポジション）をブラウザで読んで描いていた。
 * ここでは DB から「ログイン中の社員（＝自分）」の情報を読み、
 *   ① アサインされた案件 … assignments（自分が割り当てられた行）
 *   ② 営業担当の案件   … projects（自分が営業担当の案件）
 * を cases.js と「同じ形」に詰め替えて Blade に渡す。
 *
 * ※認証はMTG後。それまでは「自分」を固定で決める（社員 E-007 / baba）。
 *   DB に該当データが無ければ Blade 側が今までの見本表示にフォールバックする。
 */
class MyPageController extends Controller
{
    public function index()
    {
        $today = Carbon::today();

        // 「自分」まわりの共通部品（収支入力 /mypage-finance と同じ定義）。
        $me = PersonalCases::meModel();

        // 通知設定（自分の people.notify_settings）。未設定なら全オフを既定にする。
        $saved = ($me && is_array($me->notify_settings)) ? $me->notify_settings : [];
        $notify = [
            'follow'   => (bool) ($saved['follow'] ?? false),
            'assign'   => (bool) ($saved['assign'] ?? false),
            'deadline' => (bool) ($saved['deadline'] ?? false),
        ];

        $sfOffices = OfficeScope::options() ?: SfOffice::ECS_OFFICES;

        // 自分が営業担当（1人目）の、今日から先の案件。カレンダーとドライブで同じものを見る（1回だけ読む）。
        $mySales = $this->mySalesProjects($me, $today);

        return view('mypage', [
            'me' => PersonalCases::meInfo($me),
            'cases' => PersonalCases::cases($today, $me),
            'myAssign' => PersonalCases::myAssign($me),
            'notify' => $notify,
            // 新人スタッフの初回フォロー所感を書ける行（F-014・2026-12-22）。無ければ画面に枠を出さない。
            'firstFollow' => \App\Support\FirstFollow::rowsFor($me, $today),
            // Googleカレンダーとの連携（2026-11-02）。configured＝管理者が鍵を入れたか／linked＝本人が連携したか。
            'googleCal' => [
                'configured' => GoogleCalendarSync::configured(),
                'linked' => $me ? GoogleCalendarLink::whereKey($me->id)->exists() : false,
                'email' => $me ? (string) (GoogleCalendarLink::find($me->id)->google_email ?? '') : '',
                'syncedAt' => $me ? optional(GoogleCalendarLink::find($me->id)?->synced_at)->format('n/j H:i') : null,
                // ドライブも許可ずみか（2026-12-04）＝SF商談の登録で「📁 ドライブのフォルダも作る」を出すか。
                'drive' => GoogleCalendarSync::hasDrive($me),
            ],
            // 自分が担当営業の、SFから届いた「取り込み待ち」の商談（2026-11-20）。本人が見て登録／見送りを押す。
            'sfMine' => $this->sfMine($me),
            // SFで失注になって案件をキャンセルにした知らせ（2026-12-14 小沼さん）。「確認した」で消える。
            'sfLost' => $me ? SfInboxOwner::lostFor($me)->map(fn ($item) => [
                'item' => $item,
                'name' => (string) (SfOpportunityMap::get($item->payload ?? [], SfOpportunityMap::F_NAME) ?? '（商談名なし）'),
            ])->all() : [],
            // 本人が見送った商談（マイページから戻せるように・2026-11-20 小沼さん）。
            'sfSkipped' => $me ? SfInboxOwner::skippedFor($me)->map(fn ($item) => [
                'item' => $item,
                'name' => (string) (SfOpportunityMap::get($item->payload ?? [], SfOpportunityMap::F_NAME) ?? '（商談名なし）'),
                'date' => SfOpportunityMap::get($item->payload ?? [], SfOpportunityMap::F_DATE),
            ])->all() : [],
            // 自分が物品担当の案件（2026-11-30 小沼さん）。今日から2週間＋それより先。Dでない・アサインなしは要注意。
            'myGoods' => MyGoodsCases::for($me, $today),
            // 「営業担当の案件」の「📅 カレンダーに登録」の状態（2026-12-01 小沼さん・FB No.33）。案件ID => {state, reason, label}。
            // ⚠ 状態の作り方の正本＝App\Support\ProjectEventCalendar。ここでは今日から先の自分の営業案件だけを渡す。
            'calStates' => $this->calStates($mySales),
            // 「営業担当の案件」の「📁 ドライブ」（2026-12-21 小沼さん）。案件ID => {url}（url が null＝まだ作っていない）。
            // ⚠ フォルダの正本＝App\Support\ProjectDriveFolder（連日イベントは1日目のフォルダ）。作るのは編集画面の確認の窓で。
            'driveStates' => $this->driveStates($mySales),
            'sfOffices' => $sfOffices,
            // 登録フォームの拠点のはじめの値＝押す本人の拠点（2026-11-20 小沼さん）。SFの担当拠点は表に参考として出すだけ。
            // 本人の拠点が選択肢に無い／空なら null＝「選んでください」＋必須（推測で東京などに入れない）。
            'sfMyOffice' => ($me && in_array(trim((string) $me->office), $sfOffices, true)) ? trim((string) $me->office) : null,
        ]);
    }

    /**
     * 自分あての取り込み待ちの商談と、その下見（受信箱と同じ SfOpportunityMap::preview）。
     * ⚠ どのヨミ（確度）も自動では登録しない＝ここは並べるだけ。登録は本人が押したときだけ。
     * ⚠ 1件の中身が壊れていても、マイページ全体は止めない。
     */
    private function sfMine($me): array
    {
        if (! $me) {
            return [];
        }

        return SfInboxOwner::waitingFor($me)->map(function ($item) {
            try {
                $p = \App\Support\SfInboxDraft::previewFor($item);   // 「✏ 編集」で直していれば直したあとの値（2026-12-04）
            } catch (\Throwable $e) {
                $p = null;
            }

            return ['item' => $item, 'p' => $p];
        })->pipe(fn ($rows) => SfOpportunityMap::sortByEventDate($rows))->all();   // 開催日が近い順（2026-12-04）
    }

    /**
     * 自分が営業担当（1人目）の、今日から先の案件のカレンダー登録の状態。
     * ⚠ 失敗してもマイページ全体は止めない（ボタンが出ないだけ）。
     */
    private function calStates(\Illuminate\Support\Collection $mySales): array
    {
        if ($mySales->isEmpty()) {
            return [];
        }
        try {
            return ProjectEventCalendar::states($mySales);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * 自分が営業担当（1人目）の、今日から先の案件のドライブのフォルダ（2026-12-21 小沼さん）。案件ID => ['url' => ?string]。
     * ⚠ 失敗してもマイページ全体は止めない（ボタンが出ないだけ）。1件の失敗も、その行だけ出さない。
     */
    private function driveStates(\Illuminate\Support\Collection $mySales): array
    {
        if ($mySales->isEmpty() || ! \App\Support\GoogleCalendarSync::configured()) {
            return [];
        }
        try {
            $out = [];
            foreach ($mySales as $p) {
                try {
                    $out[$p->id] = ['url' => \App\Support\ProjectDriveFolder::url($p)];
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $out;
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * 自分が営業担当（1人目）の、今日から先の案件。カレンダーとドライブで同じものを見る。
     * ⚠ 読めなくてもマイページ全体は止めない（空＝ボタンが出ないだけ）。
     */
    private function mySalesProjects($me, Carbon $today): \Illuminate\Support\Collection
    {
        if (! $me || trim((string) $me->name) === '') {
            return collect();
        }
        $name = trim((string) $me->name);
        try {
            return Project::whereDate('start_date', '>=', $today->format('Y-m-d'))
                ->whereNotNull('sales_owners')
                // ⚠ 名前はJSONの中にあるので、SQLの LIKE では探さない（日本語の書き方・エスケープがDBで違うため）。PHPで見る。
                ->get()
                ->filter(fn (Project $p) => trim((string) ((is_array($p->sales_owners) ? $p->sales_owners : [])[0] ?? '')) === $name)
                ->values();
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    /**
     * 通知設定の保存（POST /mypage/notify）。
     *
     * マイページの通知オン・オフ（フォロー所感／アサイン確定／締切間近）を
     * 自分（people）の notify_settings に保存する。
     * 認証はMTG後のため「自分」は PersonalCases::meModel() 固定（E-007/baba）。
     * 自分が見つからない場合は保存だけスキップして正常応答を返す。
     */
    public function saveNotify(Request $request)
    {
        $data = $request->validate([
            'follow'   => 'required|boolean',
            'assign'   => 'required|boolean',
            'deadline' => 'required|boolean',
        ]);

        $me = PersonalCases::meModel();
        if (! $me) {
            return response()->json(['ok' => true, 'saved' => false]);
        }

        $me->notify_settings = [
            'follow'   => (bool) $data['follow'],
            'assign'   => (bool) $data['assign'],
            'deadline' => (bool) $data['deadline'],
        ];
        $me->save();

        return response()->json(['ok' => true]);
    }

    /**
     * 新人スタッフの初回フォロー所感を保存して、ECS連絡の部屋へ共有する（POST /mypage/first-follow・F-014・2026-12-22 小沼さん）。
     * 書けるのは、その案件に入っている社員（D含む）だけ（正本＝App\Support\FirstFollow）。
     */
    public function saveFirstFollow(Request $request)
    {
        $data = $request->validateWithBag('firstFollow', [
            'project_id' => 'required|string',
            'staff_id' => 'required|string',
            'note' => 'required|string|max:2000',
        ], [
            'note.required' => '所感を入れてください。',
            'note.max' => '所感は2000字までにしてください。',
        ]);

        $me = PersonalCases::meModel();
        $r = $me ? \App\Support\FirstFollow::save($me, $data['project_id'], $data['staff_id'], trim($data['note'])) : ['ok' => false];
        if (! $r['ok']) {
            return redirect('/mypage#firstFollow')->withErrors(['note' => 'この案件・スタッフの所感は書けません（入っている案件の、新人スタッフの初回だけです）。'], 'firstFollow');
        }

        return redirect('/mypage#firstFollow')->with('ff_status', $r['sent']
            ? '初回フォロー所感を保存して、チャットワーク（ECS連絡）に共有しました。'
            : '初回フォロー所感を保存しました（通知をオンにしている人がいない、またはチャットワークの設定が無いため、チャットワークには送っていません）。');
    }
}
