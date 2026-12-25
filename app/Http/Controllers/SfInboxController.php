<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\SfInboxItem;
use App\Models\SfProduct;
use App\Support\GoogleCalendarSync;
use App\Support\OfficeScope;
use App\Support\SfCreateConfirm;
use App\Support\SfInboxOwner;
use App\Support\SfInboxRegister;
use App\Support\SfOffice;
use App\Support\SfOpportunityMap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Salesforceの商談の受信箱（/sf-inbox・社員以上）。2026-11-16。
 *
 * ⚠ 2026-12-22 小沼さん：社員にも開けた（それまでは管理者以上）。社員は自分の拠点＋拠点が分からない商談。
 *   だれが使えるかの正本＝SfInboxDraft::canUse。まとめて登録・見送りと項目しらべは管理者以上のまま（routes の tier:manager）。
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

    /** 探す言葉（前後の空白を取り、長すぎるものは切る）。 */
    private static function searchWord(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim(preg_replace('/[\s\x{3000}]+/u', ' ', $value) ?? ''), 0, 100) : '';
    }

    /**
     * 商談が、探す言葉に合うか。見るのは 商談名・お客様名・代理店・コンテンツ名・商談Id。
     * 全角・半角、大文字・小文字、空白のちがいは気にしない。空白で区切った言葉は、全部入っているものだけ。
     */
    private static function matches(array $r, string $q): bool
    {
        $norm = fn (string $s) => mb_strtolower(preg_replace('/\s+/u', '', mb_convert_kana($s, 'asKV')) ?? '');
        $p = $r['p'] ?? [];
        $payload = is_array($r['item']->payload) ? $r['item']->payload : [];
        // ⚠ 言葉どうしがつながって別の言葉に見えないように、改行ではなく「|」で区切る
        $text = $norm(implode('|', array_filter([
            (string) ($p['sf_name'] ?? $payload['Name'] ?? ''),
            (string) ($p['client'] ?? ''),
            (string) ($p['agency'] ?? ''),
            (string) $r['item']->sf_opportunity_id,
            ...array_map(fn ($c) => (string) ($c['content_name'] ?? ''), $p['contents'] ?? []),
            ...array_map(fn ($u) => (string) ($u['name'] ?? ''), $p['unmatched'] ?? []),
        ])));
        foreach (explode(' ', $q) as $word) {
            if (! str_contains($text, $norm($word))) {
                return false;
            }
        }

        return true;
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
        $scoped = $all->filter(fn ($r) => \App\Support\SfInboxDraft::visibleIn($r['office'], $officeScope))->values();

        // 案件名で探す（2026-12-22 小沼さん）。タブの件数も、合った分だけで数える。
        $q = self::searchWord($request->query('q'));
        if ($q !== '') {
            $scoped = $scoped->filter(fn ($r) => self::matches($r, $q))->values();
        }

        $shown = $scoped->filter(fn ($r) => self::inTab($r, $show))->values();

        // ほかの人の商談なら、押す前の確認に「○○さんの商談です」と出す（2026-12-22 小沼さん）。
        // 名前はSFの所有者のメールから引く（「✏ 編集」で変えた営業担当ではなく）。
        $me = Auth::user();
        $nameByEmail = Person::whereNotNull('email')->get(['id', 'name', 'email'])
            ->mapWithKeys(fn (Person $x) => [mb_strtolower(trim((string) $x->email)) => (string) $x->name]);
        $shown = $shown->map(function (array $r) use ($me, $nameByEmail) {
            $r['p'] = \App\Support\DuplicateProjects::addToSfCard($r['item'], $r['p']);   // 同じ日・同じ会社の案件がもうあれば注意（🐞#21）
            $mail = SfInboxOwner::emailOf($r['item']);
            $r['others'] = SfInboxOwner::isOwner($r['item'], $me instanceof Person ? $me : null) ? null
                : ($mail === '' ? '担当営業が分からない商談です。'
                    : (isset($nameByEmail[$mail]) ? $nameByEmail[$mail].'さん' : $mail).'の商談です。');

            return $r;
        });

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
            'q' => $q,
            // まとめて登録・見送り・項目しらべ・商品の対応表は管理者以上だけ
            'isManager' => OfficeScope::canSeeAll(),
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
        $item = $this->usableOrAbort($id);
        $r = SfInboxRegister::register($item, $request->input('office'), Auth::id());

        // マイページと同じく、カレンダー・フォルダにチェックがあれば、作る前の確認の一覧へ（2026-12-21 小沼さん・正本 SfCreateConfirm）。
        if ($to = self::confirmUrl($request, $r['ok'] ? [(string) ($r['project_id'] ?? '')] : [], 'inbox')) {
            return redirect($to)->with('status', $r['message']);
        }

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /** 選んだ商談をまとめて「案件として登録」（受信箱・管理者以上・2026-12-04 小沼さん）。 */
    public function bulkRegister(Request $request)
    {
        $r = self::bulk($request, false);
        if ($to = self::confirmUrl($request, $r['project_ids'], 'inbox')) {
            return redirect($to)->with('status', $r['message']);
        }

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /** 選んだ商談をまとめて「案件として登録」（マイページ・本人あての商談だけ・2026-12-04 小沼さん）。 */
    public function bulkRegisterMine(Request $request)
    {
        $r = self::bulk($request, true);
        if ($to = self::confirmUrl($request, $r['project_ids'], 'mypage')) {
            return redirect($to)->with('status', $r['message']);
        }

        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message']);
    }

    /**
     * まとめて登録の中身。1件ずつ「案件として登録」と同じ道（SfInboxRegister::register）を通す。
     * 1件うまくいかなくても残りは続け、「N件登録・M件できなかった（理由）」をまとめて返す。
     *   ・拠点：カードで選んでいた拠点（office[ID]）。送られて来なければ、マイページは本人の拠点、受信箱は直し・SFの拠点。
     *     それでも決まらない（要確認の）商談は登録しないで理由を出す（推測で東京などに入れない）。
     *   ・マイページからは本人あての商談だけ（他人の商談が混ざっていたら、その件は断る）。
     *   ・カレンダー・フォルダは、ここでは作らない。チェックがあれば、呼ぶ側が確認の一覧へ送る（2026-12-21・SfCreateConfirm）。
     *
     * @return array{ok: bool, message: string, project_ids: list<string>}
     */
    private static function bulk(Request $request, bool $mine): array
    {
        $me = Auth::user();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        if ($ids === []) {
            return ['ok' => false, 'message' => '登録する商談を選んでください（カードの左のチェック）。', 'project_ids' => []];
        }
        if (count($ids) > 50) {
            return ['ok' => false, 'message' => '一度に登録できるのは50件までです。', 'project_ids' => []];
        }
        $offices = (array) $request->input('office', []);
        $myOffice = $me instanceof Person ? trim((string) $me->office) : '';
        $done = [];
        $failed = [];
        $projectIds = [];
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
                if (! empty($r['project_id'])) {
                    $projectIds[] = (string) $r['project_id'];
                }
                $done[] = $label.'（'.($r['project_id'] ?? '').'）';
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

        return ['ok' => $done !== [], 'message' => $msg, 'project_ids' => $projectIds];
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

    /** 「✏ 編集」でとっておいた直しを捨てて、SFの値に戻す（受信箱）。 */
    public function clearEdits(Request $request, int $id)
    {
        $item = $this->usableOrAbort($id);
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
        $item = $this->usableOrAbort($id);
        $r = self::doSkip($item);

        return redirect(self::backUrl($request))->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    /**
     * 取り込み待ちに戻す。見送りのものだけ。
     * ⚠ 登録ずみは戻さない（戻すと同じ商談から案件が2つできる）。
     */
    public function reopen(Request $request, int $id)
    {
        $item = $this->usableOrAbort($id);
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

        // 「📅 カレンダーにも入れる」「📁 ドライブのフォルダも作る」にチェックがあれば、その場では作らずに
        // 作る前の確認の一覧へ（2026-12-21 小沼さん・正本 SfCreateConfirm）。
        if ($to = self::confirmUrl($request, $r['ok'] ? [(string) ($r['project_id'] ?? '')] : [], 'mypage')) {
            return redirect($to)->with('status', $r['message']);
        }

        // 登録できたら、知らせの横に「編集画面を開く」を出せるように案件のIDも渡す（2026-11-20 小沼さん）。
        return redirect('/mypage')->with($r['ok'] ? 'sf_status' : 'sf_error', $r['message'])
            ->with('sf_project_id', $r['ok'] ? ($r['project_id'] ?? null) : null)
            // うまくいかなかったときは、その商談のカードを開いた状態で出す（マイページのカードは最初は閉じているため）。
            ->with('sf_open_item', $r['ok'] ? null : $item->id);
    }

    /**
     * 登録できた案件で「📅 カレンダーにも入れる」「📁 ドライブのフォルダも作る」にチェックがあれば、確認の一覧のURL（無ければ null）。
     * その場では作らず、一覧で作る予定とフォルダを見てから「OK・作成」で作る（2026-12-21 小沼さん・正本 SfCreateConfirm）。
     */
    private static function confirmUrl(Request $request, array $projectIds, string $from): ?string
    {
        $projectIds = array_values(array_filter($projectIds, fn ($id) => $id !== ''));
        $cal = $request->boolean('with_calendar');
        $folder = $request->boolean('with_folder');
        if ($projectIds === [] || (! $cal && ! $folder)) {
            return null;
        }

        return SfCreateConfirm::url($projectIds, $cal, $folder, $from);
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

    /** 受信箱で使ってよい商談でなければ 403（社員は自分の拠点・拠点が分からない商談・自分が担当営業の商談）。正本＝SfInboxDraft::canUse。 */
    private function usableOrAbort(int $id): SfInboxItem
    {
        $item = SfInboxItem::findOrFail($id);
        abort_unless(\App\Support\SfInboxDraft::canUse($item, Auth::user()), 403, 'ほかの拠点の商談です。');

        return $item;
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

        // 探していた言葉も付けて戻す（押すたびに探し直しにならないように）
        $word = self::searchWord($request->input('q'));
        if ($word !== '') {
            $q['q'] = $word;
        }

        return '/sf-inbox'.($q ? '?'.http_build_query($q) : '');
    }
}
