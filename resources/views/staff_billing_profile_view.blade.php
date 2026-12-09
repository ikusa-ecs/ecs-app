@extends('layouts.app')
{{-- 請求元・振込先を見る（管理者以上・2026-12-09 小沼さん）。コントローラ＝StaffInvoiceCheckController::profile。
     ⚠ 口座番号は下4けただけ（maskedNumber）。開いたら記録に残る（StaffBillingAccess::log）。直すのは本人だけ。 --}}
@section('title', '請求元・振込先')
@section('h1', '請求元・振込先')
@php $active = 'staff_invoice_check'; @endphp
@section('content')
<div class="panel" style="max-width:640px;">
  <p><a href="/staff-invoice-check">← 請求書チェックにもどる</a></p>
  <h2 style="margin-top:0;">🔒 {{ $staff->name }}さんの請求元・振込先</h2>
  <p class="si-who" style="font-size:12px; color:var(--muted);">個人情報です。見たことは記録に残ります。メモ・チャットに写さないでください。口座番号は下4けただけ出しています。</p>
  @if (! $p)
    <p>まだ登録されていません。</p>
  @else
    <table style="border-collapse:collapse; width:100%; font-size:14px;">
      @foreach ($fields as $f => $label)
        <tr style="border-top:1px solid var(--line);">
          <th style="text-align:left; padding:6px 8px; width:40%; font-weight:600;">{{ $label }}</th>
          <td style="padding:6px 8px;">{{ $f === 'bank_number' ? $p->maskedNumber() : ($p->{$f} ?: '—') }}</td>
        </tr>
      @endforeach
    </table>
    <p style="font-size:12px; color:var(--muted);">最後に直した日：{{ $p->updated_at?->format('Y/n/j H:i') }}</p>
  @endif
</div>
@endsection
