<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * スタッフの請求書の知らせ（提出を受け付けた／OK＝受理した／差し戻し）。2026-12-09 小沼さん。
 * 送る判断・文面は App\Support\StaffInvoiceMail。⚠ 住所・振込先・金額は書かない（本人の画面で見てもらう）。
 */
class StaffInvoiceStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $bodyText,
        public string $name,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.staff_invoice_status');
    }
}
