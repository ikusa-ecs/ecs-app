<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Models\SfProduct;
use App\Support\GoogleCalendarSync;
use App\Support\OfficeScope;
use App\Support\ProjectDriveFolder;
use App\Support\ProjectEventCalendar;
use App\Support\SfInboxOwner;
use App\Support\SfInboxRegister;
use App\Support\SfOffice;
use App\Support\SfOpportunityMap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Salesforceの商談の受信箱（/sf-inbox・管理者以上）。2026-11-16。
 *
 * ⚠ 届いただけでは案件は変わらない。「案件として登録」を押したときだけ projects に1件作る
 *   （中身は App\Support\SfInboxRegister）。見送りは消さずに残す。
 * ⚠ 拠点ごとに分ける（2026-11-20 小沼さん）。はじめは自分の拠点・切り替えでほかの拠点／全拠点（OfficeScope）。
 *   ただし拠点が読めない（要確認の）商談は、どの拠点を選んでいても「拠点が分からない商談」として出す
 *   （どこか1拠点に寄せると、ほかの拠点の人が見落とすため）。
 * ⚠ 担当営業のマイページからも、本人あての商談に限って登録・見送りできる（registerMine／skipMine・2026-11-20）。
 */
class SfInboxController extends Controller
{
    /** 取り込み待ちのうち「確定・Aヨミ」のタブ／「B・Cヨミ」のタブ（ヨミが分からないものもこちら）。2026-12-04 小沼さん */
    public const WAITING_HI = 'waiting_a';

    public const WAITING_LO = 'waiting_bc';

    /** タブとして受け付ける値（waiting＝取り込み待ちぜんぶ・前からのリンク用） */
    private const SHOWS = [self::WAITING_HI, self::WAITING_LO, SfInboxItem::WAITING, SfInboxItem::REGISTERED, SfInboxItem::SKIPPED, 'all'];

    /** その商談が、そのタブに出るか。 */
    private static function inTab(array $r, string $show): bool
    {
        $status = $r['item']->status;
        $hi = in_array($r['p']['yomi'] ?? null, ['確定', 'Aヨミ'], true);

        return match ($show) {
            'all' => true,
            self::WAITING_HI => $status === SfInboxItem::WAITING && $hi,
            self::WAITING_LO => $status === SfInboxItem::WAITING && ! $hi,
            default => $status === $show,
        };
    }

    public function index(Request $request)
    {
        // 取り込み待ちは「確定・Aヨミ」と「B・Cヨミ」の2つのタブに分ける（2026-12-04 小沼さん）。はじめは確定・Aヨミ。
        // waiting（取り込み待ちぜんぶ）は前からのリンク用に残す。
        $show = (string) $request->query('show', self::WAITING_HI);
        if (! in_array($show, self::SHOWS, true)) {
            $show = self::WAITING_HI;
        }
        // 絞る拠点（null＝全拠点）。はじめは自分の拠点。
        $officeScope = OfficeScope::filter($request);

        $items = SfInboxItem::query()->orderByDesc('received_at')->orderByDesc('id')->get();

        // 登録ずみの商談は、SFの拠点が読めなくても案件の拠点で分けられる（登録するときに人が選んだので）。
        $projectOffices = Project::whereIn('id', $items->pluck('project_id')->filter()->unique()->values())
            ->pluck('office', 'id');

        $all = $items->map(function (SfInboxItem $item) use ($projectOffices) {
            // ⚠ 1件の中身が壊れていても、画面全体は止めない
            try {
                // 「✏ 編集」で直していれば、直したあとの値（2026-12-04 小沼さん）
                $preview = \App\Support\SfInboxDraft::previewFor($item);
            } catch (\Throwable $e) {
                $preview = null;
            }
            $office = $preview['office'] ?? null;
            if ($office === null && $item->project_id) {
                $office = trim((string) ($projectOffices[$item->project_id] ?? '')) ?: null;
            }

            return ['item' => $item, 'p' => $preview, 'office' => $office];
        });
        // 開催日が近い順（空はいちばん下・2026-12-04 小沼さん）
        $all = SfOpportunityMap::sortByEventDate($all);

        // 選んだ拠点の商談＋拠点が分からない商談。全拠点なら全部。
        $scoped = $all->filter(fn ($r) => $officeScope === null || $r['office'] === null || $r['office'] === $officeScope)->values();

        $shown = $scoped->filter(fn ($r) => self::inTab($r, $show))->values();

        $offices = OfficeScope::options();
        if ($offices === []) {
            $offices = SfOffice::ECS_OFFICES;
        }

        $countOf = fn (string $status) => $scoped->filter(fn ($r) => $r['item']->status === $status)->count();

        return view('sf_inbox', [
            // 拠点が分からない商談（どの拠点でも出す）と、拠点が分かる商談を分けて渡す。
            'unknownRows' => $shown->filter(fn ($r) => $r['office'] === null)->values(),
            'rows' => $shown->filter(fn ($r) => $r['office'] !== null)->values(),
            'show' => $show,
            'offices' => $offices,
            'officeScope' => $officeScope,
            // 最後に自動で読んだときの結果（null＝まだ一度も読んでいない）
            'lastRun' => \App\Support\SfPull::lastRun(),
            // タブ・ボタンのリンクに付ける拠点（「全拠点」は 'all'＝空文字にしない）。
            'officeParam' => OfficeScope::param($officeScope),
            'counts' => [
                self::WAITING_HI => $scoped->filter(fn ($r) => self::inTab($r, self::WAITING_HI))->count(),
                self::WAITING_LO => $scoped->filter(fn ($r) => self::inTab($r, self::WAITING_LO))->count(),
                SfInboxItem::WAITING => $countOf(SfInboxItem::WAITING),
                SfInboxItem::REGISTERED => $countOf(SfInboxItem::REGISTERED),
                SfInboxItem::SKIPPED => $countOf(SfInboxItem::SKIPPED),
                'all' => $scoped->count(),
            ],
            'pendingProducts' => SfProduct::where('handling', SfProduct::PENDING)->count(),
            // 押す人のGoogle連携（2026-12-04）。calendar＝連携ずみ（📅を出す）／drive＝ドライブも許可ずみ（📁を出す）。
            'gcal' => [
                'configured' => GoogleCalendarSync::configured(),
                'calendar' => GoogleCalendarSync::configured() && Auth::id() && GoogleCalendarLink::whereKey(Auth::id())->exists(),
                'drive' => GoogleCalendarSync::hasDrive(Auth::user() instanceof Person ? Auth::user() : null),
            ],
        ]);
    }

    /**
     * 「項目を1つずつ確かめる」ボタン（2026-12-02）。読めない項目をまとめて画面に出す。読むだけ。
     */
    public function checkFields()
    {
        if (! \App\Support\SfClient::configured()) {
            return redirect('/sf-inbox')->with('error', 'SFの鍵がまだ設定されていません。');
        }

        return redirect('/sf-inbox')->with('field_check', \App\Support\SfPull::checkFields());
    }

    /** 案件として登録（このときだけ projects が増える）。 */
    public function register(Request $request, int $id)
    {
        $item = SfInboxItem::findOrFail($id);
        $r = SfInboxRegister::register($item, $request->input('office'), Auth::id());

        // マイページと同じく、チェックがあれば押した人の名義でカレンダー・フォルダも作る（2026-12-04 小沼さん）。
        // ⚠ どちらも失敗しても案件の登録は取り消さない（知らせに一文足すだけ）。
        $folderUrl = null;
        if ($r['ok'] && ! empty($r['project_id'])) {
            if ($request->boolean('with_calendar')) {
                $r['message'] .= self::calendarAfterRegister((string) $r['project_id']);
            }
            if ($request->boolean('with_folder')) {
                $r['message'] .= self::folderAfterRegister((string) $r['project_id'], $folderUrl);
            }
        }

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message'])
            ->with('folder_url', $folderUrl);
    }

    /** 選んだ商談をまとめて「案件として登録」（受信箱・管理者以上・2026-12-04 小沼さん）。 */
    public function bulkRegister(Request $request)
    {
        $r = self::bulk($request, false);

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /** 選んだ商談をまとめて「案件として登録」（マイページ・本人あての商談だけ・2026-12-04 小沼さん）。 */
    public function bulkRegisterMine(Request $request)
    {
        $r = self::bulk($request, true);

        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message']);
    }

    /**
     * まとめて登録の中身。1件ずつ「案件として登録」と同じ道（SfInboxRegister::register）を通す。
     * 1件うまくいかなくても残りは続け、「N件登録・M件できなかった（理由）」をまとめて返す。
     *   ・拠点：カードで選んでいた拠点（office[ID]）。送られて来なければ、マイページは本人の拠点、受信箱は直し・SFの拠点。
     *     それでも決まらない（要確認の）商談は登録しないで理由を出す（推測で東京などに入れない）。
     *   ・マイページからは本人あての商談だけ（他人の商談が混ざっていたら、その件は断る）。
     *   ・カレンダー・フォルダは、チェックがあれば1件ずつ作る（1件のときと同じ）。
     *
     * @return array{ok: bool, message: string}
     */
    private static function bulk(Request $request, bool $mine): array
    {
        $me = Auth::user();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        if ($ids === []) {
            return ['ok' => false, 'message' => '登録する商談を選んでください（カードの左のチェック）。'];
        }
        if (count($ids) > 50) {
            return ['ok' => false, 'message' => '一度に登録できるのは50件までです。'];
        }
        $offices = (array) $request->input('office', []);
        $myOffice = $me instanceof Person ? trim((string) $me->office) : '';
        $done = [];
        $failed = [];
        foreach ($ids as $id) {
            $item = SfInboxItem::find($id);
            $label = '商談ID '.$id;
            try {
                if (! $item) {
                    $failed[] = $label.'：見つかりません';

                    continue;
                }
                $label = (string) (SfOpportunityMap::get($item->payload ?? [], SfOpportunityMap::F_NAME) ?? $label);
                if ($mine && ! ($me instanceof Person && SfInboxOwner::isOwner($item, $me))) {
                    $failed[] = $label.'：あなたが担当営業の商談ではありません';

                    continue;
                }
                $office = trim((string) ($offices[$id] ?? ''));
                if ($office === '' && $mine && SfInboxRegister::isOffice($myOffice)) {
                    $office = $myOffice;
                }
                $r = $mine
                    ? SfInboxRegister::register($item, $office, Auth::id(), (string) ($me->name ?? ''))
                    : SfInboxRegister::register($item, $office, Auth::id());
                if (! $r['ok']) {
                    $failed[] = $label.'：'.$r['message'];

                    continue;
                }
                $extra = '';
                if (! empty($r['project_id'])) {
                    $url = null;
                    if ($request->boolean('with_calendar')) {
                        $extra .= self::calendarAfterRegister((string) $r['project_id']);
                    }
                    if ($request->boolean('with_folder')) {
                        $extra .= self::folderAfterRegister((string) $r['project_id'], $url);
                    }
                }
                $done[] = $label.'（'.($r['project_id'] ?? '').'）'.$extra;
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $label.'：うまく登録できませんでした（'.$e->getMessage().'）';
            }
        }

        $msg = count($done).'件登録しました';
        $msg .= $failed ? '・'.count($failed).'件できませんでした。' : '。';
        if ($done) {
            $msg .= ' 【登録】'.implode('／', $done);
        }
        if ($failed) {
            $msg .= ' 【できなかった】'.implode('／', $failed);
        }

        return ['ok' => $done !== [], 'message' => $msg];
    }

    /** 選んだ商談をまとめて「見送り」（受信箱・管理者以上・2026-12-04 小沼さん）。 */
    public function bulkSkip(Request $request)
    {
        $r = self::bulkSkipRun($request, false);

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /** 選んだ商談をまとめて「見送り」（マイページ・本人あての商談だけ）。 */
    public function bulkSkipMine(Request $request)
    {
        $r = self::bulkSkipRun($request, true);

        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message']);
    }

    /**
     * まとめて見送りの中身。1件ずつ「見送り」と同じ道（doSkip）を通す＝取り込み待ちだけ見送れる（登録ずみは見送れない）。
     * マイページからは本人あての商談だけ（他人の商談が混ざっていたら、その件は断る）。見送った商談は消えずに残り、戻せる。
     *
     * @return array{ok: bool, message: string}
     */
    private static function bulkSkipRun(Request $request, bool $mine): array
    {
        $me = Auth::user();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        if ($ids === []) {
            return ['ok' => false, 'message' => '見送る商談を選んでください（カードの左のチェック）。'];
        }
        if (count($ids) > 50) {
            return ['ok' => false, 'message' => '一度に見送れるのは50件までです。'];
        }
        $done = 0;
        $failed = [];
        foreach ($ids as $id) {
            $item = SfInboxItem::find($id);
            $label = '商談ID '.$id;
            try {
                if (! $item) {
                    $failed[] = $label.'：見つかりません';

                    continue;
                }
                $label = (string) (SfOpportunityMap::get($item->payload ?? [], SfOpportunityMap::F_NAME) ?? $label);
                if ($mine && ! ($me instanceof Person && SfInboxOwner::isOwner($item, $me))) {
                    $failed[] = $label.'：あなたが担当営業の商談ではありません';

                    continue;
                }
                $r = self::doSkip($item);
                if ($r['ok']) {
                    $done++;
                } else {
                    $failed[] = $label.'：'.$r['message'];
                }
            } catch (\Throwable $e) {
                report($e);
                $failed[] = $label.'：うまく見送れませんでした（'.$e->getMessage().'）';
            }
        }
        $msg = $done.'件見送りました'.($failed ? '・'.count($failed).'件できませんでした。 【できなかった】'.implode('／', $failed) : '。見送った商談は「見送り」に残り、戻せます。');

        return ['ok' => $done > 0, 'message' => $msg];
    }

    /** 「✏ 編集」でとっておいた直しを捨てて、SFの値に戻す（受信箱・管理者以上）。 */
    public function clearEdits(Request $request, int $id)
    {
        $item = SfInboxItem::findOrFail($id);
        if (! \App\Support\SfInboxDraft::isOpen($item)) {
            return redirect(self::backUrl($request))->with('error', '取り込み待ちの商談だけ直しを取り消せます。');
        }
        \App\Support\SfInboxDraft::clearEdits($item);

        return redirect(self::backUrl($request))->with('status', '直しを取り消しました（Salesforceの値に戻りました）。');
    }

    /** 「✏ 編集」でとっておいた直しを捨てる（マイページ・本人あての商談だけ）。 */
    public function clearEditsMine(int $id)
    {
        $item = $this->mineOrAbort($id);
        if (! \App\Support\SfInboxDraft::isOpen($item)) {
            return redirect('/mypage')->with('sf_error', '取り込み待ちの商談だけ直しを取り消せます。')->with('sf_open_item', $item->id);
        }
        \App\Support\SfInboxDraft::clearEdits($item);

        return redirect('/mypage')->with('sf_status', '直しを取り消しました（Salesforceの値に戻りました）。')->with('sf_open_item', $item->id);
    }

    /** 見送り（消さずに残す）。取り込み待ちのものだけ。 */
    public function skip(Request $request, int $id)
    {
        $item = SfInboxItem::findOrFail($id);
        $r = self::doSkip($item);

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /**
     * 取り込み待ちに戻す。見送りのものだけ。
     * ⚠ 登録ずみは戻さない（戻すと同じ商談から案件が2つできる）。
     */
    public function reopen(Request $request, int $id)
    {
        $item = SfInboxItem::findOrFail($id);
        if ($item->status !== SfInboxItem::SKIPPED) {
            return redirect(self::backUrl($request, $item->status))->with('error', '見送りの商談だけ取り込み待ちに戻せます（登録ずみの商談は戻せません）。');
        }
        $item->update(['status' => SfInboxItem::WAITING, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        return redirect(self::backUrl($request, SfInboxItem::SKIPPED))->with('status', '取り込み待ちに戻しました。');
    }

    /**
     * マイページから「案件として登録」（本人あての商談だけ・2026-11-20）。
     * ⚠ 本人かどうかは必ずここ（サーバー側）で確かめる。ボタンを隠すだけだと、URLを打てば他人の商談も登録できてしまう。
     * ⚠ 登録そのものは受信箱と同じ SfInboxRegister を通す（二重に登録しない仕組みを1か所に保つ）。
     */
    public function registerMine(Request $request, int $id)
    {
        $item = $this->mineOrAbort($id);
        // 営業担当には必ず本人が入るように、メールで名前が決まらないときは押した本人の名前を渡す（2026-11-20 小沼さん）。
        $r = SfInboxRegister::register($item, $request->input('office'), Auth::id(), (string) (Auth::user()->name ?? ''));

        // 「📅 カレンダーにも入れる」にチェックがあれば、続けてカレンダーにも予定を作る（2026-12-04 小沼さん）。
        if ($r['ok'] && $request->boolean('with_calendar') && ! empty($r['project_id'])) {
            $r['message'] .= self::calendarAfterRegister((string) $r['project_id']);
        }
        // 「📁 ドライブのフォルダも作る」にチェックがあれば、続けてフォルダも作る（2026-12-04 小沼さん）。
        $folderUrl = null;
        if ($r['ok'] && $request->boolean('with_folder') && ! empty($r['project_id'])) {
            $r['message'] .= self::folderAfterRegister((string) $r['project_id'], $folderUrl);
        }

        // 登録できたら、知らせの横に「編集画面を開く」を出せるように案件のIDも渡す（2026-11-20 小沼さん）。
        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message'])
            ->with('sf_project_id', $r['ok'] ? ($r['project_id'] ?? null) : null)
            ->with('sf_folder_url', $folderUrl)
            // うまくいかなかったときは、その商談のカードを開いた状態で出す（マイページのカードは最初は閉じているため）。
            ->with('sf_open_item', $r['ok'] ? null : $item->id);
    }

    /**
     * 登録した直後にドライブのフォルダも作る（2026-12-04 小沼さん）。知らせの後ろに足す一文を返す。中身の正本＝ProjectDriveFolder。
     * ⚠ 失敗しても案件の登録は取り消さない（案件はもうできている）＝あとから案件の編集画面の「📁 ドライブのフォルダを作る」で作れる、と伝えるだけ。
     * $url には作れたフォルダのURLを入れる（知らせの横に「フォルダを開く」を出す用）。
     */
    private static function folderAfterRegister(string $projectId, ?string &$url = null): string
    {
        $me = Auth::user();
        $project = Project::find($projectId);
        if (! $me instanceof Person || ! $project) {
            return '';
        }
        $later = '（案件の編集画面の「📁 ドライブのフォルダを作る」から作れます）';
        if (! ProjectDriveFolder::url($project) && ! GoogleCalendarSync::hasDrive($me)) {
            return ' フォルダは作っていません：Googleと連携し直すと作れます'.$later;
        }
        try {
            $res = ProjectDriveFolder::create($me, $project);
        } catch (\Throwable $e) {
            report($e);

            return ' フォルダは作れませんでした：'.$e->getMessage().$later;
        }
        if (! $res['ok']) {
            return ' フォルダは作れませんでした：'.$res['message'].$later;
        }
        $url = $res['url'];

        return ' '.$res['message'];
    }

    /**
     * 登録した直後にカレンダーにも予定を作る（2026-12-04 小沼さん）。知らせの後ろに足す一文を返す。
     * ⚠ 失敗しても案件の登録は取り消さない（案件はもうできている）＝あとからマイページの📅で入れ直せる、と伝えるだけ。
     * ⚠ 同じ日に企業名が同じ予定がもうある（手で作ってあった）ときは、勝手に作らない＝二重にしないため。本人に📅で選んでもらう。
     */
    private static function calendarAfterRegister(string $projectId): string
    {
        $me = Auth::user();
        $project = Project::find($projectId);
        if (! $me instanceof Person || ! $project) {
            return '';
        }
        $later = '（マイページの「営業担当の案件」の📅から入れ直せます）';
        if (! GoogleCalendarSync::configured() || ! GoogleCalendarLink::whereKey($me->id)->exists()) {
            return ' カレンダーには入れていません：Googleカレンダーと連携していません'.$later;
        }
        try {
            $res = ProjectEventCalendar::register($me, $project);
        } catch (\Throwable $e) {
            report($e);

            return ' カレンダーには入れられませんでした：'.$e->getMessage().$later;
        }
        if (! empty($res['ask'])) {
            return ' カレンダーに同じ日・同じ企業名の予定がもうあったので、新しくは作っていません。つなぐか新しく作るかを📅から選んでください'.$later;
        }
        if (($res['failed'] ?? 0) > 0) {
            return ' カレンダーに入れきれなかった分があります：'.implode('／', $res['errors'] ?? []).$later;
        }

        return ' 📅 カレンダーにも入れました。';
    }

    /** マイページから「見送り」（本人あての商談だけ・2026-11-20）。 */
    public function skipMine(int $id)
    {
        $item = $this->mineOrAbort($id);
        $r = self::doSkip($item);

        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message'])
            ->with('sf_open_item', $r['ok'] ? null : $item->id);
    }

    /**
     * マイページから、見送った商談を「取り込み待ち」に戻す（本人あての商談だけ・2026-11-20 小沼さん）。
     * 営業さんが「まだ決まっていないので、いったん見送り」と押したあと、自分で戻せるようにする（それまでは管理者しか戻せなかった）。
     * ⚠ 登録ずみは戻さない（戻すと同じ商談から案件が2つできる）。
     */
    public function reopenMine(int $id)
    {
        $item = $this->mineOrAbort($id);
        if ($item->status !== SfInboxItem::SKIPPED) {
            return redirect('/mypage')->with('sf_error', '見送りの商談だけ戻せます。');
        }
        $item->update(['status' => SfInboxItem::WAITING, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        return redirect('/mypage')->with('sf_status', '取り込み待ちに戻しました。');
    }

    /** 失注でキャンセルにした知らせを「確認した」（本人あてだけ・2026-12-14 小沼さん）。 */
    public function seenLostMine(int $id)
    {
        $item = $this->mineOrAbort($id);
        if ($item->lost_at !== null && $item->lost_seen_at === null) {
            $item->update(['lost_seen_at' => now()]);
        }

        return redirect('/mypage')->with('sf_status', '失注の知らせを確認ずみにしました。');
    }

    /** 本人あての商談でなければ 403（管理者でも、マイページの入口からは本人あてだけ）。 */
    private function mineOrAbort(int $id): SfInboxItem
    {
        $item = SfInboxItem::findOrFail($id);
        $me = Auth::user();
        abort_unless($me instanceof Person && SfInboxOwner::isOwner($item, $me), 403, 'あなたが担当営業の商談ではありません。');

        return $item;
    }

    /** @return array{ok: bool, message: string} */
    private static function doSkip(SfInboxItem $item): array
    {
        if ($item->status !== SfInboxItem::WAITING) {
            return ['ok' => false, 'message' => '取り込み待ちの商談だけ見送りにできます。'];
        }
        $item->update(['status' => SfInboxItem::SKIPPED, 'decided_by' => Auth::id(), 'decided_at' => now()]);

        return ['ok' => true, 'message' => '見送りにしました（消えずに残っています。あとで取り込み待ちに戻せます）。'];
    }

    /**
     * 押したあとに戻る先。見ていたタブ（show）と拠点（view_office）をフォームから受け取って付け直す
     * （付けないと、ほかの拠点を見ていたのに押すたびに自分の拠点へ戻ってしまう）。
     * ⚠ 拠点の値はそのまま信じず OfficeScope::fromValue を通す（一般社員なら自拠点に固定される）。
     */
    private static function backUrl(Request $request, ?string $defaultShow = null): string
    {
        $q = [];
        $show = (string) $request->input('show', $defaultShow ?? '');
        if (in_array($show, self::SHOWS, true)) {
            $q['show'] = $show;
        }
        if (trim((string) $request->input('view_office', '')) !== '') {
            $q['office'] = OfficeScope::param(OfficeScope::fromValue($request->input('view_office')));
        }

        return '/sf-inbox'.($q ? '?'.http_build_query($q) : '');
    }
}
