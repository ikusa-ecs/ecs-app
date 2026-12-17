<?php

namespace App\Support;

use App\Models\Person;
use App\Models\Setting;
use App\Models\StaffBillingProfile;
use App\Models\StaffInvoice;
use App\Models\StaffInvoiceCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

/**
 * スタッフの請求書の流れ（正本・2026-12-09 小沼さん）：作成 → 提出 → チェック（ECS）→ OK → 格納（Googleドライブ）。
 *   提出   … 本人。請求元・振込先がそろっていて、品目が1つ以上あるとき。提出したときの品目・金額を snapshot に残す
 *            （提出後に手当の記録などが変わっても、チェックするのは「出したもの」）。請求書チェックの📨を自動で付ける。
 *            締切（翌月5日）を過ぎても止めない＝「遅れ」の印だけ。チャットワークに知らせる（部屋が空なら送らない）。
 *   差し戻し … 社員以上。コメントを付けて本人に戻す（本人が直して出し直せる。格納のファイル名に【修正】が付く）。✅は外す。
 *   OK     … 社員以上。✅を付けて、そのままドライブに置く（StaffInvoiceDrive）。置けなければ「OK・格納まだ」でやり直せる。
 */
final class StaffInvoiceFlow
{
    /** チャットワークの送り先（請求書専用の部屋）を入れる settings の鍵。空なら送らない。 */
    public const ROOM_KEY = 'staff_invoice_chatwork_room';

    /** 📨 を自動で付けたときの「だれ」。 */
    public const RECEIVED_BY = 'スタッフ提出';

    public static function month(string $ym): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
    }

    /** いまの品目・金額（下書き・差し戻しはその場で計算／提出後は snapshot）。 */
    public static function lines(StaffInvoice $inv, ?Person $staff = null): array
    {
        if (! $inv->isEditable() && is_array($inv->snapshot) && isset($inv->snapshot['rows'])) {
            return $inv->snapshot;
        }
        $staff ??= Person::findOrFail($inv->staff_id);
        $own = StaffInvoiceMonth::own($staff, self::month($inv->ym));
        $inv->loadMissing(['travels', 'expenses', 'items']);

        return StaffInvoicePdf::lines($own['draft'], $inv);
    }

    /** PDFの中身。$masked＝住所・振込先を伏せる（社員の確認用）。 */
    public static function pdf(StaffInvoice $inv, bool $masked): string
    {
        $staff = Person::findOrFail($inv->staff_id);
        $profile = StaffBillingProfile::find($inv->staff_id);

        return StaffInvoicePdf::render(StaffInvoicePdf::data($staff, $profile, $inv->ym, self::lines($inv, $staff), $masked));
    }

    /**
     * 提出できないわけ（できるなら null）。
     */
    public static function cannotSubmit(StaffInvoice $inv, ?StaffBillingProfile $profile, array $lines): ?string
    {
        if (! $inv->isEditable()) {
            return 'この月の請求書はもう提出しています。';
        }
        if (! $profile || ! $profile->isComplete()) {
            return '先に「請求元・振込先の登録」をすませてください（住所・電話・メール・振込先が要ります）。';
        }
        if (! $lines['rows']) {
            return 'この月は品目が1つもないので、提出できません（確定のアサインが無い月です）。';
        }

        return null;
    }

    public static function submit(StaffInvoice $inv, array $lines, Person $me): void
    {
        $inv->forceFill([
            'status' => 'submitted', 'submitted_at' => Carbon::now(), 'snapshot' => $lines,
            'approved_at' => null, 'approved_by' => null, 'store_error' => null,
        ])->save();

        // 請求書チェックの📨を自動で付ける（出し直しのときは日時を新しくする）。✅は外す（出し直したものはまだ見ていない）。
        $row = StaffInvoiceCheck::firstOrNew(['staff_id' => $inv->staff_id, 'ym' => $inv->ym]);
        $row->received_at = $inv->submitted_at;
        $row->received_by = self::RECEIVED_BY;
        $row->checked_at = null;
        $row->checked_by = null;
        $row->save();

        self::notify($inv, $me);
        // 本人に「受け付けました」のメール（2026-12-09 小沼さん）。送れなくても提出は止めない。
        StaffInvoiceMail::send($inv, 'submitted');
    }

    /** 差し戻す（コメントは本人の画面に出す）。 */
    public static function returnBack(StaffInvoice $inv, Person $by, string $comment): void
    {
        $inv->forceFill([
            'status' => 'returned', 'returned_at' => Carbon::now(), 'returned_by' => (string) $by->name,
            'return_comment' => $comment, 'was_returned' => true,
            'approved_at' => null, 'approved_by' => null,
        ])->save();
        StaffInvoiceCheck::where('staff_id', $inv->staff_id)->where('ym', $inv->ym)->update(['checked_at' => null, 'checked_by' => null]);
        // 本人に「差し戻しがあります」のメール（理由つき・2026-12-09 小沼さん）。
        StaffInvoiceMail::send($inv, 'returned', $comment);
    }

    /** OK（✅を付ける）。このあと store() で格納する。 */
    public static function approve(StaffInvoice $inv, Person $by): void
    {
        $inv->forceFill(['status' => 'approved', 'approved_at' => Carbon::now(), 'approved_by' => (string) $by->name, 'store_error' => null])->save();
        $row = StaffInvoiceCheck::firstOrNew(['staff_id' => $inv->staff_id, 'ym' => $inv->ym]);
        $row->checked_at = Carbon::now();
        $row->checked_by = (string) $by->name;
        $row->save();
        // 本人に「受理しました」のメール（2026-12-09 小沼さん）。ドライブへの格納の成否とは別（格納は社員側の作業）。
        StaffInvoiceMail::send($inv, 'approved');
    }

    /**
     * ドライブに置く（OKのあと・やり直しも）。
     *
     * @return array{ok:bool, message:string}
     */
    public static function store(StaffInvoice $inv, Person $by): array
    {
        $staff = Person::findOrFail($inv->staff_id);
        // 🧪お試しスタッフはドライブに置かない（2026-12-17 小沼さん）。社員が流れを試せるよう、「格納ずみ」にだけする。
        //   ファイルは作らないので drive_file_* は空・レシートの写真もサーバーに残したまま（お試しを消すときにまとめて消す）。
        if (TrialStaff::isTrial($staff)) {
            $inv->forceFill([
                'status' => 'stored', 'stored_at' => Carbon::now(), 'stored_by' => (string) $by->name,
                'drive_file_id' => null, 'drive_file_url' => null, 'drive_file_name' => null, 'store_error' => null,
            ])->save();

            return ['ok' => true, 'message' => 'OKにしました（🧪お試しスタッフなので、ドライブには置いていません）。'];
        }
        $profile = StaffBillingProfile::find($inv->staff_id);
        $isNew = ! isset(StaffInvoiceMonth::workedBefore([$inv->staff_id], self::month($inv->ym))[$inv->staff_id]);
        $name = trim((string) ($profile?->name ?: $staff->name));
        $file = StaffInvoicePdf::fileName($inv, $name, $isNew, trim((string) ($profile?->reg_no ?? '')) !== '');

        $pdf = StaffInvoicePdf::render(StaffInvoicePdf::data($staff, $profile, $inv->ym, self::lines($inv, $staff), false));
        $fail = function (string $message) use ($inv) {
            $inv->forceFill(['store_error' => mb_substr($message, 0, 300)])->save();

            return ['ok' => false, 'message' => $message];
        };
        $folder = StaffInvoiceDrive::officeFolder($by, $inv->ym, (string) ($staff->office ?? ''));
        if (! $folder['ok']) {
            return $fail($folder['message']);
        }
        try {
            // ① レシートの写真を、PDFと同じフォルダに置く（2026-12-15 小沼さん）。
            //   置けた写真は1枚ずつすぐ覚える＝途中で失敗してやり直しても、同じ写真を二重に置かない。
            self::storeReceipts($inv, $name, $folder['token'], $folder['id']);
            // ② 請求書のPDF。
            $res = StaffInvoiceDrive::put($folder['token'], $folder['id'], $file, $pdf, 'application/pdf');
        } catch (\RuntimeException $e) {
            return $fail($e->getMessage());
        }
        $inv->forceFill([
            'status' => 'stored', 'stored_at' => Carbon::now(), 'stored_by' => (string) $by->name,
            'drive_file_id' => $res['id'], 'drive_file_url' => $res['url'], 'drive_file_name' => $file, 'store_error' => null,
        ])->save();
        // 住所・振込先が入ったPDFをドライブに置いた＝記録に残す。
        StaffBillingAccess::log($by, $inv->staff_id, 'store', [$file]);
        // ③ ドライブに入ったレシートの写真は、サーバーから消す（2026-12-15 小沼さん「写真のデータをずっと持ってる必要はない」）。
        //   ⚠ 消すのは drive_file_id がある（＝ドライブに入ったのを確かめた）写真だけ。
        self::forgetStoredReceipts($inv);

        return ['ok' => true, 'message' => 'OKにして、ドライブに置きました（'.$file.'）。'];
    }

    /** レシートの写真の名前：【レシート】yymm_氏名_番号.拡張子（番号＝日付順）。 */
    public static function receiptName(string $ym, string $name, int $n, string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'jpg';
        $name = preg_replace('/[\\\\\/:*?"<>|\s　]+/u', '', $name);

        return '【レシート】'.Carbon::createFromFormat('Y-m-d', $ym.'-01')->format('ym').'_'.$name.'_'.$n.'.'.$ext;
    }

    /** まだドライブに入っていないレシートの写真を置く。失敗したら RuntimeException（置けた分は覚えたまま）。 */
    private static function storeReceipts(StaffInvoice $inv, string $name, string $token, string $folderId): void
    {
        $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif',
            'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif'];
        $expenses = $inv->expenses()->orderBy('date')->orderBy('id')->get();
        foreach ($expenses->values() as $i => $e) {
            if ($e->drive_file_id || (string) $e->photo_path === '') {
                continue;
            }
            $disk = Storage::disk('local');
            if (! $disk->exists($e->photo_path)) {
                throw new \RuntimeException('レシートの写真（'.$e->date->format('n/j').' '.number_format((int) $e->amount).'円）がサーバーに見つかりません。担当に知らせてください。');
            }
            $ext = strtolower(pathinfo($e->photo_path, PATHINFO_EXTENSION));
            $f = StaffInvoiceDrive::put($token, $folderId, self::receiptName($inv->ym, $name, $i + 1, $e->photo_path),
                (string) $disk->get($e->photo_path), $mimes[$ext] ?? 'application/octet-stream');
            $e->forceFill(['drive_file_id' => $f['id'], 'drive_file_url' => $f['url']])->save();
        }
    }

    /** ドライブに入ったレシートの写真をサーバーから消す（photo_path を '' に）。 */
    private static function forgetStoredReceipts(StaffInvoice $inv): void
    {
        foreach ($inv->expenses()->whereNotNull('drive_file_id')->where('photo_path', '!=', '')->get() as $e) {
            Storage::disk('local')->delete($e->photo_path);
            $e->forceFill(['photo_path' => ''])->save();
        }
    }

    /**
     * 提出をチャットワークに知らせる（2026-12-09 小沼さん）。部屋が空なら送らない。
     * ⚠ 金額・住所・口座は入れない（だれが・何月ぶん・画面のリンクだけ）。送れなくても提出は止めない。
     */
    public static function notify(StaffInvoice $inv, Person $staff): bool
    {
        // 🧪お試しスタッフの提出は外に知らせない（2026-12-17 小沼さん）。社員が試しただけで部屋に通知が飛ばないように。
        if (TrialStaff::isTrial($staff) || TrialStaff::isTrial((string) $inv->staff_id)) {
            return false;
        }
        $room = trim((string) Setting::get(self::ROOM_KEY, ''));
        $client = app(ChatworkClient::class);
        if ($room === '' || ! $client->hasToken()) {
            return false;
        }
        $m = self::month($inv->ym);
        $body = '[info][title]🧾 請求書が提出されました[/title]'
            .$staff->name.'さん（'.((string) ($staff->office ?? '') ?: '拠点なし').'）'.$m->format('Y年n月').'勤務分'
            .($inv->was_returned ? '（再提出）' : '').($inv->isLate() ? '【締切後】' : '')."\n"
            .'請求書チェックで確かめてください：'.rtrim((string) config('app.url'), '/').'/staff-invoice-check?ym='.$inv->ym.'[/info]';
        try {
            $client->postMessage($room, $body);

            return true;
        } catch (\Throwable $e) {
            // 値（本文）はログに入れない。
            Log::warning('staff invoice chatwork notify failed: '.$e->getCode());

            return false;
        }
    }
}
