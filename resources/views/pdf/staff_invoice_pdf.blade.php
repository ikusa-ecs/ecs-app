<!DOCTYPE html>
{{-- スタッフの請求書PDF（2026-12-09 小沼さん）。中身を作るのは App\Support\StaffInvoicePdf（ここでは計算しない）。
     dompdf で A4 縦にする。フォントは resources/fonts の BIZ UDPゴシック（SIL OFL）。外の画像・URLは読まない。 --}}
<html lang="ja">
<head>
<meta charset="UTF-8">
<style>
  @font-face { font-family: 'bizud'; font-weight: normal; src: url('{{ $fontDir }}/BIZUDPGothic-Regular.ttf'); }
  @font-face { font-family: 'bizud'; font-weight: bold; src: url('{{ $fontDir }}/BIZUDPGothic-Bold.ttf'); }
  @page { margin: 18mm 16mm 16mm; }
  body { font-family: 'bizud'; font-size: 10pt; color: #222; line-height: 1.5; }
  h1 { font-size: 22pt; text-align: center; letter-spacing: 8pt; margin: 0 0 14pt; font-weight: bold; }
  table { border-collapse: collapse; width: 100%; }
  .top td { vertical-align: top; }
  .client { font-size: 14pt; font-weight: bold; border-bottom: 1.2pt solid #222; padding-bottom: 2pt; }
  .meta td { padding: 1pt 0; font-size: 9.5pt; }
  .meta td.k { color: #555; width: 26mm; }
  .from { font-size: 9.5pt; }
  .from .nm { font-size: 11pt; font-weight: bold; }
  .amount { margin: 12pt 0 10pt; }
  .amount td { padding: 6pt 8pt; font-size: 13pt; font-weight: bold; border-bottom: 1.2pt solid #222; }
  .items th { background: #eceff3; font-weight: bold; font-size: 9pt; padding: 4pt 5pt; border: 0.6pt solid #bbb; }
  .items td { padding: 4pt 5pt; border: 0.6pt solid #bbb; font-size: 9pt; vertical-align: top; }
  .n { text-align: right; white-space: nowrap; }
  .c { text-align: center; white-space: nowrap; }
  .sum td { padding: 3pt 5pt; font-size: 9.5pt; }
  .sum td.k { text-align: right; color: #444; }
  .sum tr.grand td { font-weight: bold; font-size: 11pt; border-top: 1pt solid #222; }
  .box { border: 0.8pt solid #bbb; padding: 6pt 8pt; margin-top: 12pt; font-size: 9.5pt; }
  .box .t { font-weight: bold; margin-bottom: 2pt; }
  .masked { color: #a33; font-size: 9pt; margin-top: 4pt; }
</style>
</head>
<body>
  <h1>請求書</h1>

  <table class="top">
    <tr>
      <td style="width:55%; padding-right:10mm;">
        <div class="client">{{ $d['client'] }} 御中</div>
        <table class="meta" style="margin-top:8pt;">
          <tr><td class="k">件名</td><td>{{ $d['subject'] }}</td></tr>
        </table>
        <table class="amount"><tr><td>ご請求金額</td><td class="n">¥{{ number_format($d['total']) }}－</td></tr></table>
      </td>
      <td style="width:45%;">
        <table class="meta">
          <tr><td class="k">請求書番号</td><td>{{ $d['number'] }}</td></tr>
          <tr><td class="k">発行日</td><td>{{ $d['issued'] }}</td></tr>
          <tr><td class="k">お支払期限</td><td>{{ $d['due'] }}</td></tr>
        </table>
        <div class="from" style="margin-top:10pt;">
          <div class="nm">{{ $d['from']['name'] }}</div>
          @if ($d['from']['postal'] !== '')<div>〒{{ $d['from']['postal'] }}</div>@endif
          @if ($d['from']['address'] !== '')<div>{{ $d['from']['address'] }}</div>@endif
          @if ($d['from']['building'] !== '')<div>{{ $d['from']['building'] }}</div>@endif
          @if ($d['from']['tel'] !== '')<div>TEL {{ $d['from']['tel'] }}</div>@endif
          @if ($d['from']['email'] !== '')<div>{{ $d['from']['email'] }}</div>@endif
          @if ($d['from']['reg_no'] !== '')<div>登録番号 {{ $d['from']['reg_no'] }}</div>@endif
          @if ($d['masked'])<div class="masked">※ 社員の確認用のため、住所・連絡先・振込先は伏せています</div>@endif
        </div>
      </td>
    </tr>
  </table>

  <table class="items" style="margin-top:10pt;">
    <tr><th style="width:56%;">品目</th><th style="width:10%;">数量</th><th style="width:13%;">単価</th><th style="width:13%;">金額</th><th style="width:8%;">税</th></tr>
    @foreach ($d['rows'] as $r)
      <tr>
        <td>{{ $r['label'] }}</td>
        <td class="c">{{ $r['qty'] }}</td>
        <td class="n">{{ $r['price'] !== null ? number_format($r['price']) : '' }}</td>
        <td class="n">{{ number_format($r['amount']) }}</td>
        <td class="c">{{ $r['tax'] === 'free' ? '非課税' : '10%' }}</td>
      </tr>
    @endforeach
  </table>

  <table style="margin-top:6pt;">
    <tr>
      <td style="width:45%;"></td>
      <td style="width:55%;">
        <table class="sum">
          <tr><td class="k">小計</td><td class="n">{{ number_format($d['total']) }}円</td></tr>
          <tr><td class="k">10%対象（税込）</td><td class="n">{{ number_format($d['taxable']) }}円（うち消費税 {{ number_format($d['tax']) }}円）</td></tr>
          <tr><td class="k">非課税</td><td class="n">{{ number_format($d['free']) }}円</td></tr>
          <tr class="grand"><td class="k">合計</td><td class="n">{{ number_format($d['total']) }}円</td></tr>
        </table>
      </td>
    </tr>
  </table>

  <div class="box">
    <div class="t">お振込先</div>
    @if ($d['bank'])
      <div>{{ $d['bank']['name'] }}　{{ $d['bank']['branch'] }}　{{ $d['bank']['type'] }}　{{ $d['bank']['number'] }}</div>
      <div>口座名義　{{ $d['bank']['holder'] }}</div>
    @else
      <div>（伏せています）</div>
    @endif
  </div>
  <div style="margin-top:8pt; font-size:8.5pt; color:#555;">報酬・手当は10%の税込み金額です（端数切捨て）。交通費は非課税です。源泉徴収はありません。</div>
</body>
</html>
