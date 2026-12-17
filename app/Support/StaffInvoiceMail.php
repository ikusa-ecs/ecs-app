<?php

namespace App\Support;

use App\Mail\StaffInvoiceStatusMail;
use App\Models\Person;
use App\Models\StaffInvoice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * スタッフの請求書の知らせメール（2026-12-09 小沼さん「請求書送ったよ・受理されたよ・差し戻しがあるよ」）。
 *   submitted＝提出を受け付けました／approved＝確認して受理しました／returned＝差し戻しがあります（理由つき）。
 * ⚠ 送れなくても提出・OK・差し戻しは止めない（ログに残すだけ）。
 * ⚠ 住所・振込先・金額は書かない（メールは転送・誤送信がありうる。中身は本人の画面で見てもらう）。
 * 送り先＝本人のログイン用メールアドレス。見本・見るだけのアカウントには送らない。
 */
class StaffInvoiceMail
{
    public const EVENTS = ['submitted', 'approved', 'returned'];

    /** 送ったら true。 */
    public static function send(StaffInvoice $inv, string $event, ?string $comment = null): bool
    {
        try {
            $staff = Person::find($inv->staff_id);
            $email = trim((string) ($staff?->email ?? ''));
            if (! $staff || ! in_array($event, self::EVENTS, true) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || TestAccounts::isMockOnly($staff) || ReadOnlyAccounts::isReadOnly($staff)
                // 🧪お試しスタッフには送らない（2026-12-17 小沼さん・社員が試しただけ）。
                || TrialStaff::isTrial($staff)) {
                return false;
            }
            [$subject, $body] = self::text($inv, $event, $comment);
            Mail::to($email)->send(new StaffInvoiceStatusMail($subject, $body, (string) $staff->name));

            return true;
        } catch (Throwable $e) {
            Log::warning('staff invoice mail failed', ['invoice' => $inv->id, 'event' => $event, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** 件名と本文。 @return array{0: string, 1: string} */
    public static function text(StaffInvoice $inv, string $event, ?string $comment = null): array
    {
        $m = (int) substr($inv->ym, 5, 2).'月ぶん';
        $url = rtrim((string) config('app.url'), '/').'/staff/invoice?ym='.$inv->ym;

        return match ($event) {
            'submitted' => [
                '【ECS】'.$m.'の請求書を受け付けました',
                $m."の請求書の提出を受け付けました。ありがとうございます。\n担当が内容を確認します。確認が終わったら、またメールでお知らせします。\n\n請求書の画面：\n".$url,
            ],
            'approved' => [
                '【ECS】'.$m.'の請求書を受理しました',
                $m."の請求書を担当が確認し、受理しました。ありがとうございました。\n\n請求書の画面：\n".$url,
            ],
            'returned' => [
                '【ECS】'.$m.'の請求書に差し戻しがあります',
                $m."の請求書に、担当から差し戻しがありました。\n内容を直して、もう一度「提出する」を押してください。\n\n■差し戻しの理由\n".trim((string) $comment)."\n\n請求書の画面：\n".$url,
            ],
        };
    }
}
