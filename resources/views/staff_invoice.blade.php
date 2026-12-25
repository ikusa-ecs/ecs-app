<!DOCTYPE html>
{{-- スタッフ本人の「🧾 請求書」（第1歩・下書き・2026-12-09 小沼さん）。コントローラ＝StaffInvoiceController。
     明細と金額の正本＝StaffInvoiceDraft（社員側の請求書チェックと同じ）。ここでは計算し直さない。
     第2歩（2026-12-09 小沼さん）：請求元・振込先の登録へのリンク／自分で足す品目／PDF／提出・差し戻し・OK・格納の状態。
     ⚠ 住所・口座の値はこの画面に出さない（登録ずみか、だけ）。値を出すのは登録の画面（staff_billing_profile）だけ。
     提出後（差し戻し以外）は入力欄を止める（fieldset disabled）＝サーバー側でも止めている（StaffInvoiceController::locked）。
     スマホで使う前提＝1列・大きめのボタン。色は共通の変数（var(--panel)・var(--ink)・var(--line)）だけで書く。 --}}
<html lang="ja" data-theme="{{ \App\Support\Themes::current() }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @include('partials.pwa_head')
  <title>請求書｜ECS スタッフ画面</title>
  <link rel="stylesheet" href="/ecs/style.css?v={{ \App\Support\Asset::ver('ecs/style.css') }}">
  @verbatim
  <style>
    body { background: var(--bg); color: var(--ink); }
    .iv-shell { max-width: 760px; margin: 0 auto; padding: 0 0 60px; }
    .iv-head { background: var(--brand-fill); color: #fff; padding: 14px 16px 12px; position: sticky; top: 0; z-index: 5; }
    .iv-head a { color: #fff; font-size: 13px; text-decoration: none; opacity: .9; }
    .iv-head h1 { font-size: 19px; margin: 4px 0 0; }
    .iv-body { padding: 12px; }
    .iv-card { background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
    .iv-card h2 { font-size: 15px; margin: 0 0 8px; }
    /* ④⑤は押すと開く（はじめは閉じる・2026-12-09 小沼さん）。 */
    details.iv-fold > summary { cursor: pointer; list-style: none; }
    details.iv-fold > summary::-webkit-details-marker { display: none; }
    details.iv-fold > summary h2 { margin: 0; display: flex; align-items: center; gap: 4px; }
    details.iv-fold > summary h2::before { content: '▶'; font-size: 11px; color: var(--muted, #888); transition: transform .15s; }
    details.iv-fold[open] > summary h2::before { transform: rotate(90deg); }
    details.iv-fold[open] > summary { margin-bottom: 8px; }
    .iv-fold-n { font-size: 13px; font-weight: 500; color: var(--muted, #888); }
    .iv-sub { font-size: 12.5px; color: var(--muted); line-height: 1.7; margin: 0 0 8px; }
    .iv-month { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .iv-month select { font-size: 15px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-family: inherit; }
    .iv-flash { border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; font-size: 13.5px; line-height: 1.6; }
    .iv-flash.ok { background: var(--brand-soft); border: 1px solid var(--line); }
    .iv-flash.warn, .iv-flash.err { background: var(--warn-soft); border: 1px solid var(--warn); }
    .iv-day { border-top: 1px solid var(--line); padding: 7px 0; font-size: 13.5px; }
    .iv-day:first-of-type { border-top: 0; }
    .iv-day .d { font-weight: 700; margin-right: 6px; }
    .iv-abs { display: inline-block; margin-left: 6px; font-size: 12px; }
    .iv-abs > summary { cursor: pointer; color: var(--muted, #888); text-decoration: underline; list-style: none; display: inline; }
    .iv-abs > summary::-webkit-details-marker { display: none; }
    .iv-abs[open] { display: block; margin: 6px 0 2px; }
    .iv-abs form { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-top: 4px; }
    .iv-abs select { font-size: 14px; padding: 5px 6px; }
    .iv-absent { margin-top: 10px; padding: 8px 10px; border-radius: 10px; background: #fff4e5; border: 1px solid #f0c48a; font-size: 13px; }
    .iv-absent .row { display: flex; justify-content: space-between; gap: 8px; align-items: center; margin-top: 6px; }
    .iv-absent .row button { white-space: nowrap; }
    .iv-day .meta { color: var(--muted); font-size: 12px; }
    .iv-items { width: 100%; border-collapse: collapse; font-size: 13px; }
    .iv-items td { border-top: 1px solid var(--line); padding: 6px 4px; vertical-align: top; }
    .iv-items td.n { text-align: right; white-space: nowrap; }
    .iv-items tr.sum td { font-weight: 800; border-top: 2px solid var(--line); }
    .iv-items tr.grand td { font-size: 15px; }
    .iv-note { font-size: 12.5px; background: var(--warn-soft); border-radius: 8px; padding: 6px 10px; margin: 6px 0 0; line-height: 1.6; }
    .iv-tr { display: grid; grid-template-columns: 74px 1fr; gap: 4px 8px; align-items: center; border-top: 1px solid var(--line); padding: 8px 0; }
    .iv-tr:first-of-type { border-top: 0; }
    .iv-tr .d { font-weight: 700; font-size: 13.5px; }
    /* 会場があるときは「日付 📍会場」を見出しの1行にして、金額・区間はその下に全幅で並べる。 */
    .iv-tr .d.has-place { grid-column: 1 / -1; }
    .iv-tr .d.has-place ~ * { grid-column: 1 / -1; }
    .iv-tr .iv-place { font-weight: 400; font-size: 12px; color: var(--muted); margin-left: 8px; }
    .iv-tr .iv-asm { margin-left: 8px; white-space: nowrap; color: var(--ink); }
    .iv-tr .in { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .iv-body input[type=number], .iv-body input[type=text], .iv-body input[type=date] {
      font-size: 16px; padding: 7px 8px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-family: inherit; }
    .iv-tr input[type=number] { width: 96px; }
    .iv-tr input[type=text] { flex: 1; min-width: 140px; }
    .iv-tr .over { grid-column: 2; font-size: 12px; color: var(--warn); display: none; }
    .iv-tr.is-over .over { display: block; }
    .iv-tr.is-over input[type=number] { border-color: var(--warn); }
    .iv-tr .pre { grid-column: 2; font-size: 11.5px; color: var(--muted); }
    .iv-btn { font-size: 15px; padding: 10px 16px; border-radius: 10px; border: 0; background: var(--brand-fill); color: #fff; cursor: pointer; font-family: inherit; font-weight: 700; }
    .iv-btn.sub { background: var(--panel); color: var(--ink); border: 1px solid var(--line); font-weight: 500; font-size: 13px; padding: 6px 10px; }
    .iv-ex { border-top: 1px solid var(--line); padding: 8px 0; font-size: 13.5px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .iv-ex .amt { font-weight: 700; }
    .iv-ex .memo { color: var(--muted); flex: 1; min-width: 120px; }
    .iv-ex form { margin: 0; }
    .iv-edit-btn { display: inline-block; list-style: none; cursor: pointer; margin-top: 2px; padding: 4px 12px; border-radius: 999px;
      border: 1px solid var(--brand-fill); color: var(--brand-fill); background: var(--panel, #fff); font-size: 13px; font-weight: 700; }
    .iv-edit-btn::-webkit-details-marker { display: none; }
    details[open] > .iv-edit-btn { background: var(--brand-fill); color: #fff; }
    .iv-add-h { font-size: 14px; margin: 14px 0 4px; padding-top: 10px; border-top: 2px solid var(--line); }
    .iv-ts { margin: 8px 0; padding: 8px 10px; border: 1px dashed var(--line); border-radius: 10px; }
    .iv-ts summary { cursor: pointer; font-weight: 700; font-size: 14px; }
    .iv-plan { margin-top: 10px; border-top: 1px solid var(--line); padding-top: 8px; }
    .iv-plan h4 { font-size: 14px; margin: 10px 0 4px; }
    .iv-plan .ck { display: flex; gap: 6px; align-items: flex-start; font-size: 14px; }
    .iv-plan .bulk { display: flex; gap: 6px; flex-wrap: wrap; margin: 4px 0 6px; font-size: 12px; align-items: center; }
    .iv-days { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 6px; }
    .iv-day { display: flex; align-items: center; gap: 6px; font-size: 13px; border: 1px solid var(--line); border-radius: 8px; padding: 4px 6px; }
    .iv-day.unset { border-color: var(--danger, #b91c1c); }
    .iv-day { flex-wrap: wrap; }
    .iv-day.is-other { grid-column: 1 / -1; }
    .iv-day .oth { display: flex; gap: 6px; align-items: center; flex: 1 1 100%; }
    .iv-day .oth input[name^=other_route] { flex: 1; min-width: 0; }
    .iv-day .oth input[name^=other_fare] { width: 80px; }
    .iv-day span { min-width: 58px; font-weight: 700; }
    .iv-day select { flex: 1; min-width: 0; font-size: 13px; }
    .iv-fare { border: 1px solid var(--line); border-radius: 10px; padding: 6px 8px; margin-top: 6px; }
    .iv-fare .row { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; font-size: 13px; }
    .iv-fare input[name^=route] { flex: 1 1 160px; }
    .iv-fare input[name^=fare] { width: 90px; }
    .iv-ts textarea { width: 100%; box-sizing: border-box; font-size: 13px; font-family: inherit; margin-top: 6px; }
    .iv-add { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; margin-top: 8px; }
    .iv-add label { font-size: 13px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 3px; min-width: 0; }
    /* レシート写真の「ファイルを選択」ボタンを、指で押しやすい大きさにする（2026-12-15 小沼さん「ボタンが小さい」）。
       ⚠ 中身（カメラ／写真ライブラリを選べるスマホの標準メニュー）は変えない＝見た目だけ。 */
    .iv-add input[type=file] { font-size: 14px; width: 100%; }
    .iv-add input[type=file]::file-selector-button { font-size: 15px; font-weight: 700; padding: 10px 18px; margin-right: 10px;
      border-radius: 10px; border: 1px solid var(--brand-fill); background: var(--panel, #fff); color: var(--brand-fill);
      cursor: pointer; font-family: inherit; }
    .iv-add input[type=file]::-webkit-file-upload-button { font-size: 15px; font-weight: 700; padding: 10px 18px; margin-right: 10px;
      border-radius: 10px; border: 1px solid var(--brand-fill); background: var(--panel, #fff); color: var(--brand-fill);
      cursor: pointer; font-family: inherit; }
    .iv-total { display: flex; justify-content: space-between; font-size: 13.5px; padding: 3px 0; }
    .iv-state { border-radius: 10px; padding: 10px 12px; font-size: 13.5px; line-height: 1.7; border: 1px solid var(--line); margin-bottom: 10px; }
    .iv-state.returned { background: var(--warn-soft); border-color: var(--warn); }
    .iv-state.done { background: var(--brand-soft); }
    .iv-state b.lb { font-size: 15px; }
    .iv-links { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
    .iv-links a { font-size: 13.5px; padding: 7px 12px; border: 1px solid var(--line); border-radius: 8px; color: var(--ink); text-decoration: none; background: var(--panel); }
    .iv-body fieldset { border: 0; padding: 0; margin: 0; min-width: 0; }
    .iv-body select { font-size: 15px; padding: 7px 8px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-family: inherit; }
    .iv-item-row { border-top: 1px solid var(--line); padding: 8px 0; font-size: 13.5px; }
    .iv-item-row .top { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .iv-item-row .amt { font-weight: 700; margin-left: auto; }
    .iv-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .iv-total.grand { font-size: 17px; font-weight: 800; border-top: 2px solid var(--line); margin-top: 4px; padding-top: 6px; }
  </style>
  @endverbatim
</head>
<body>
<div class="iv-shell">
  <div class="iv-head">
    <a href="/staff-portal">← スタッフ画面にもどる</a>
    <h1>🧾 請求書（{{ $statusLabel }}）</h1>
  </div>
  <div class="iv-body">

    @if (session('ok'))<div class="iv-flash ok">{{ session('ok') }}</div>@endif
    @if (session('warn'))<div class="iv-flash warn">⚠ {{ session('warn') }}</div>@endif
    @if ($errors->any())
      <div class="iv-flash err">@foreach ($errors->all() as $e)<div>⚠ {{ $e }}</div>@endforeach</div>
    @endif

    <div class="iv-card">
      <form method="GET" action="/staff/invoice" class="iv-month">
        <select name="ym" onchange="this.form.submit()" aria-label="月を選ぶ">
          @foreach ($monthOptions as $opt)
            <option value="{{ $opt }}" @selected($opt === $ym)>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $opt.'-01')->format('Y年n月') }}ぶん</option>
          @endforeach
        </select>
        <noscript><button type="submit" class="iv-btn sub">表示</button></noscript>
      </form>
      <p class="iv-sub" style="margin-top:8px;">
        ECSに入っている<b>確定</b>のアサインから、明細と金額を自動で出しています。あなたが入れるのは<b>交通費</b>と<b>立替</b>だけです。
        締切は<b>{{ $deadline }}</b>（翌月5日）。できあがったら、いちばん下の「提出する」を押してください。
        @if ($savedAt)<br>最後に保存：{{ $savedAt }}@endif
      </p>
      <div class="iv-links">
        <a href="/staff/invoice/profile?ym={{ $ym }}">🏠 請求元・振込先の登録 {{ $profileDone ? '（登録ずみ）' : '（⚠ まだ）' }}</a>
        <a href="/staff/invoice/pdf?ym={{ $ym }}" target="_blank" rel="noopener">📄 PDFを見る</a>
      </div>
    </div>

    {{-- いまの状態（下書き／提出済み／差し戻し／OK・格納済み・2026-12-09 小沼さん） --}}
    <div class="iv-state {{ $status === 'returned' ? 'returned' : (in_array($status, ['approved', 'stored'], true) ? 'done' : '') }}">
      <b class="lb">いまの状態：{{ $statusLabel }}</b>
      @if ($status === 'draft')
        <br>まだ提出していません。入れ終わったら、いちばん下の「提出する」を押してください。
      @elseif ($status === 'submitted')
        <br>{{ $invoice->submitted_at->format('n/j H:i') }} に提出しました。会社でチェックしています（このあいだは直せません）。
        @if ($invoice->isLate())<br>※ 締切（翌月5日）を過ぎての提出です。@endif
      @elseif ($status === 'returned')
        <br>担当から<b>差し戻し</b>がありました。直してから、もう一度「提出する」を押してください。
        <div style="margin-top:6px; white-space:pre-wrap;">💬 {{ $invoice->return_comment }}</div>
        <div class="iv-sub" style="margin:4px 0 0;">{{ $invoice->returned_at?->format('n/j H:i') }} {{ $invoice->returned_by }}</div>
      @else
        <br>OKになりました。{{ $status === 'stored' ? '会社の置き場所に入りました。お支払いをお待ちください。' : 'このあと会社の置き場所に入ります。' }}
      @endif
    </div>

    {{-- ① 働いた日（確定のアサイン） --}}
    <div class="iv-card">
      <h2>① {{ $month->format('n') }}月に働いた日</h2>
      @forelse ($days as $ymd => $d)
        <div class="iv-day">
          <span class="d">{{ $d['date'] }}</span>
          @foreach ($d['cases'] as $c)
            <div>{{ $c['name'] }}
              <span class="meta">{{ implode('／', array_filter([$c['role'], $c['format'], in_array($c['dayType'], ['', '本番'], true) ? '' : $c['dayType']])) }}</span>
              {{-- 欠席した（2026-12-09 小沼さん「体調不良とかで欠席した場合」）。付けるとその仕事の報酬・手当・交通費が外れる。 --}}
              @if ($editable)
                <details class="iv-abs">
                  <summary>欠席した</summary>
                  <form method="POST" action="/staff/invoice/absence">@csrf
                    <input type="hidden" name="ym" value="{{ $ym }}">
                    <input type="hidden" name="key" value="{{ \App\Support\StaffInvoiceMonth::caseKey($c) }}">
                    <select name="reason">@foreach ($absenceReasons as $r)<option>{{ $r }}</option>@endforeach</select>
                    <button type="submit" class="iv-btn sub">欠席にする</button>
                  </form>
                </details>
                {{-- 遅刻した（2026-12-09 小沼さん）。減額は自動（StaffInvoiceMonth::lateDeduction）。 --}}
                <details class="iv-abs">
                  <summary>遅刻した</summary>
                  <form method="POST" action="/staff/invoice/late">@csrf
                    <input type="hidden" name="ym" value="{{ $ym }}">
                    <input type="hidden" name="key" value="{{ \App\Support\StaffInvoiceMonth::caseKey($c) }}">
                    <label style="display:flex; align-items:center; gap:4px;">遅れた時間<input type="number" name="minutes" min="1" max="720" step="1" inputmode="numeric" required style="width:70px; font-size:14px; padding:5px;">分</label>
                    <label style="display:flex; align-items:center; gap:4px;"><input type="checkbox" name="notified" value="1">集合の10分より前に連絡した</label>
                    <button type="submit" class="iv-btn sub">遅刻を入れる</button>
                  </form>
                </details>
              @endif
            </div>
          @endforeach
        </div>
      @empty
        @if (! $absent)<p class="iv-sub">この月の確定したアサインはありません。</p>@endif
      @endforelse
      @if ($absent)
        <div class="iv-absent">
          <b>🤒 欠席にした仕事</b>（報酬・手当・交通費は請求書に入りません。担当にも伝わります）
          @foreach ($absent as $c)
            <div class="row">
              <span><s>{{ $c['date'] }} {{ $c['name'] }}</s>（{{ $c['absentReason'] }}）</span>
              @if ($editable)
                <form method="POST" action="/staff/invoice/absence" style="margin:0;">@csrf
                  <input type="hidden" name="ym" value="{{ $ym }}">
                  <input type="hidden" name="key" value="{{ \App\Support\StaffInvoiceMonth::caseKey($c) }}">
                  <input type="hidden" name="undo" value="1">
                  <button type="submit" class="iv-btn sub">取り消す</button>
                </form>
              @endif
            </div>
          @endforeach
        </div>
      @endif
      @if ($late)
        <div class="iv-absent">
          <b>⏰ 遅刻した仕事</b>（減額は「② 報酬・手当」に入ります。担当にも伝わります）
          @foreach ($late as $c)
            @php $lt = $c['late']; @endphp
            <div class="row">
              <span>{{ $c['date'] }} {{ $c['name'] }}：{{ $lt['minutes'] }}分の遅刻
                @if ($lt['exempt'])→ 10分以内で前もって連絡したので、減額なし
                @elseif ($lt['byStaff'])→ 減額は担当が入れています
                @elseif (! $lt['hours'])→ 集合・解散の時刻が分からないので、減額は担当が計算します
                @else→ <b>−{{ number_format($lt['amount']) }}円</b>（日当{{ number_format($lt['base']) }}円 ÷ 予定{{ rtrim(rtrim(number_format($lt['hours'], 1), '0'), '.') }}時間 × {{ rtrim(rtrim(number_format($lt['billMinutes'] / 60, 1), '0'), '.') }}時間ぶん・30分単位で切り上げ）@endif
              </span>
              @if ($editable)
                <form method="POST" action="/staff/invoice/late" style="margin:0;">@csrf
                  <input type="hidden" name="ym" value="{{ $ym }}">
                  <input type="hidden" name="key" value="{{ \App\Support\StaffInvoiceMonth::caseKey($c) }}">
                  <input type="hidden" name="undo" value="1">
                  <button type="submit" class="iv-btn sub">取り消す</button>
                </form>
              @endif
            </div>
          @endforeach
        </div>
      @endif
      @foreach ($notes as $n)
        <p class="iv-note">⚠ {{ $n }}</p>
      @endforeach
    </div>

    {{-- ② 報酬・手当（自動） --}}
    <div class="iv-card">
      <h2>② 報酬・手当（自動で計算）</h2>
      @if ($draft['items'])
        <table class="iv-items">
          @foreach ($draft['items'] as $it)
            <tr><td>{{ $it['label'] }}</td><td class="n">{{ $it['qty'] }}<br>× {{ number_format($it['price']) }}円</td><td class="n">{{ number_format($it['amount']) }}円</td></tr>
          @endforeach
          <tr class="sum"><td>小計</td><td></td><td class="n">{{ number_format($draft['total']) }}円</td></tr>
        </table>
        <p class="iv-sub" style="margin-top:6px;">1日に2案件は×1.5、3案件は×2で数えています。運転・スライドなどの手当は、担当が記録したぶんだけ入っています。足りない・違うと思ったら担当にお知らせください。</p>
      @else
        <p class="iv-sub">この月の報酬・手当はまだありません。</p>
      @endif
    </div>

    {{-- 📄 CSV でまとめて入れる（交通費・手当）（2026-12-15 小沼さん・スタッフ要望）。正本＝StaffInvoiceCsv。
         ひな形をダウンロード → 表計算で書いて保存 → ここで読み込む。1行でもおかしければ何も入れない（理由は画面の下に出る）。 --}}
    @if ($editable && $travels)
    <details class="iv-card iv-fold" id="csv">
      <summary><h2 style="display:inline;">📄 CSVでまとめて入れる（交通費・手当）</h2></summary>
      <ol class="iv-sub" style="margin:6px 0; padding-left:20px; line-height:1.8;">
        <li><a href="/staff/invoice/csv?ym={{ $ym }}"><b>⬇ この月のひな形をダウンロード</b></a>（働いた日が1行ずつ入っています）</li>
        <li>Excel やスプレッドシートで、<b>交通費（往復・円）・区間（駅の名前）</b>と、手当があれば<b>手当の種類・回数</b>を書いて、<b>CSVで保存</b>します。
          同じ日に手当が2つあるときは、その日の行をコピーして2行にしてください（交通費は1行にだけ）。日付・案件・会場は変えないでください。</li>
        <li>下でファイルを選んで「読み込む」。交通費は ③ に、手当は ⑤ に入ります（交通費を書かなかった日は、今のままです）。</li>
      </ol>
      <p class="iv-sub" style="margin:0 0 6px;">使える手当の種類：@foreach ($allowanceOptions as $ao){{ $ao['kind'] }}@if ($ao['amount'] === null)（金額を書く）@endif{{ $loop->last ? '' : '・' }}@endforeach</p>
      <form method="POST" action="/staff/invoice/csv" enctype="multipart/form-data" class="iv-add" onsubmit="var b=this.querySelector('button');if(b){b.disabled=true;b.textContent='読み込んでいます…';}">@csrf
        <input type="hidden" name="ym" value="{{ $ym }}">
        <label>CSVファイル<input type="file" name="csv" accept=".csv,text/csv,text/plain" required></label>
        <button type="submit" class="iv-btn">読み込む</button>
      </form>
    </details>
    @endif

    {{-- ③ 交通費（日ごと） --}}
    <div class="iv-card" id="travel">
      <h2>③ 交通費（日ごと・往復）</h2>
      <p class="iv-sub">往復の金額を入れてください。日付の下に<b>会場と集合形式</b>が出ます。<b>前に同じ会場（事務所集合の日は同じ集合先）で入れた金額</b>があれば、はじめから入っています（違う日は直してください）。<b>初めての会場の日は空</b>です。かからなかった日は 0 か空にしてください。往復{{ number_format($travelCap) }}円を超える日は注意が出ます（保存はできます。理由を区間メモに書いてください）。</p>
      @if ($travels)
        <form method="POST" action="/staff/invoice/travel" id="travelForm">@csrf
          <fieldset @disabled(! $editable)>
          <input type="hidden" name="ym" value="{{ $ym }}">
          @foreach ($travels as $i => $t)
            <div class="iv-tr {{ ($t['amount'] ?? 0) > $travelCap ? 'is-over' : '' }}">
              {{-- 会場と集合形式は1行ぶん使って上に出す（日付の欄に詰めると読めなかった・2026-12-15 小沼さん「ぐちゃってなってて分かりにくい」）。 --}}
              <span class="d {{ $t['place'] !== '' ? 'has-place' : '' }}">{{ $t['label'] }}@if ($t['place'] !== '')<span class="iv-place">📍 {{ $t['place'] }}<span class="iv-asm">🚩 集合：{{ $t['assembly'] }}</span></span>@endif</span>
              <span class="in">
                <input type="hidden" name="travel[{{ $i }}][date]" value="{{ $t['ymd'] }}">
                <input type="number" name="travel[{{ $i }}][amount]" value="{{ $t['amount'] }}" min="0" max="100000" step="1" inputmode="numeric" placeholder="円" class="js-travel" aria-label="{{ $t['label'] }}の往復の金額">円
                <input type="text" name="travel[{{ $i }}][memo]" value="{{ $t['memo'] }}" maxlength="200" placeholder="区間（例 新宿〜幕張本郷）" aria-label="{{ $t['label'] }}の区間">
              </span>
              <span class="over">⚠ 往復{{ number_format($travelCap) }}円を超えています（理由を区間メモに）</span>
              @if ($t['prefilled'])<span class="pre">前に同じ会場で入れた金額です（まだ保存していません）</span>@endif
            </div>
          @endforeach
          @if ($editable)<div style="margin-top:8px;"><button type="submit" class="iv-btn">交通費を下書きに保存</button></div>@endif
          </fieldset>
        </form>
      @else
        <p class="iv-sub">働いた日がないので、交通費の欄はありません。</p>
      @endif
    </div>

    {{-- ④ 立替（写真つき） --}}
    <details class="iv-card iv-fold" id="expenses" @if ($errors->any() && old('amount') !== null) open @endif>
      <summary><h2>④ 立替（その場で立て替えたお金）@if (count($expenses))<span class="iv-fold-n">（{{ count($expenses) }}件）</span>@endif</h2></summary>
      <p class="iv-sub">立て替えた場合は<b>レシート・領収書の写真</b>を付けて入れてください。<b>昼食費のレシートも含みます。</b>（写真は会社の担当だけが見られます）</p>
      @foreach ($expenses as $e)
        <div class="iv-ex">
          <span>{{ $e->date->format('n/j') }}</span>
          <span>［{{ $expenseKinds[\App\Support\StaffInvoicePdf::expenseKind($e->kind)][0] }}］</span>
          <span class="amt">{{ number_format(\App\Support\StaffInvoicePdf::expenseClaim($e)) }}円</span>
          @if (($expenseKinds[\App\Support\StaffInvoicePdf::expenseKind($e->kind)][2] ?? null) && $e->amount > $expenseKinds[\App\Support\StaffInvoicePdf::expenseKind($e->kind)][2])<span style="color:var(--warn); font-size:12px;">⚠ レシート{{ number_format($e->amount) }}円・上限の{{ number_format($expenseKinds[\App\Support\StaffInvoicePdf::expenseKind($e->kind)][2]) }}円まで請求</span>@endif
          <span class="memo">{{ $e->memo }}</span>
          {{-- 格納ずみの写真はドライブへ移した（サーバーには無い・スタッフはドライブを見られない）＝印だけ出す（2026-12-15）。 --}}
          @if ($e->drive_file_id)<span class="iv-sub" style="margin:0;">📁 格納ずみ</span>@elseif ((string) $e->photo_path !== '')<a href="/staff/invoice/photo/{{ $e->id }}" target="_blank" rel="noopener">📷 写真</a>@endif
          @if ($editable)
          <form method="POST" action="/staff/invoice/expense/{{ $e->id }}/delete" onsubmit="return confirm('この立替を消しますか？（写真も消えます）');">@csrf
            <button type="submit" class="iv-btn sub">消す</button>
          </form>
          @endif
        </div>
      @endforeach
      @if ($editable)
      <form method="POST" action="/staff/invoice/expense" enctype="multipart/form-data" class="iv-add">@csrf
        <input type="hidden" name="ym" value="{{ $ym }}">
        {{-- 種類で税区分が変わる（2026-12-09 小沼さん）。正本＝StaffInvoicePdf::EXPENSE_KINDS。 --}}
        <label>種類
          <select name="kind" required>
            @foreach ($expenseKinds as $k => $kd)
              <option value="{{ $k }}" @selected(old('kind', 'travel') === $k)>{{ $kd[0] }}（{{ $kd[1] === 'free' ? '非課税' : '10%内税' }}{{ $kd[2] ? '・上限 税込'.number_format($kd[2]).'円' : '' }}）</option>
            @endforeach
          </select>
        </label>
        <label>日付<input type="date" name="date" required value="{{ old('date') }}" min="{{ $month->format('Y-m-d') }}" max="{{ $month->copy()->endOfMonth()->format('Y-m-d') }}"></label>
        <label>金額（円）<input type="number" name="amount" required min="1" step="1" inputmode="numeric" value="{{ old('amount') }}"></label>
        <label>なにに使ったか<input type="text" name="memo" maxlength="200" placeholder="例 新幹線 東京→名古屋（担当の指示）" value="{{ old('memo') }}"></label>
        <label>レシート・領収書の写真（必須）<input type="file" name="photo" accept="image/*" required></label>
        <div><button type="submit" class="iv-btn">＋ 立替を足す</button></div>
      </form>
      @endif
    </details>

    {{-- ⑤ 自分で足す品目（常勤のぶんなど・2026-12-09 小沼さん）。金額＝数量×単価（円未満切り捨て）。 --}}
    <details class="iv-card iv-fold" id="items" @if ($errors->any() && old('label') !== null) open @endif>
      <summary><h2>⑤ 自分で足す品目@if (count($items))<span class="iv-fold-n">（{{ count($items) }}件）</span>@endif</h2></summary>
      <p class="iv-sub">ECSのアサインに無いお仕事（例：<b>常勤勤務 11/5・12</b>、時給 1,375円 × 7.5時間）は、ここに自分で足してください。金額は「数量 × 単価」です（1円未満は切り捨て）。担当がチェックで確かめます。</p>
      @foreach ($items as $it)
        <div class="iv-item-row">
          <div class="top">
            <span>{{ $it->label }}{{ $it->memo ? '（'.$it->memo.'）' : '' }}</span>
            <span class="iv-sub" style="margin:0;">{{ $it->qtyText() }}{{ $it->unit }} × {{ number_format($it->unit_price) }}円・{{ $taxTypes[$it->tax_type] ?? '10%内税' }}</span>
            <span class="amt">{{ number_format($it->amount()) }}円</span>
          </div>
          @if ($editable)
            <details style="margin-top:4px;">
              {{-- はっきりしたボタンにする（小さい灰色の字だと押せる所が狭く、下の「出勤簿から入れる」を押してしまっていた・2026-12-15）。 --}}
              <summary class="iv-edit-btn">✎ 直す・消す</summary>
              <form method="POST" action="/staff/invoice/item" class="iv-add">@csrf
                <input type="hidden" name="ym" value="{{ $ym }}"><input type="hidden" name="id" value="{{ $it->id }}">
                <label>品目<input type="text" name="label" required maxlength="150" value="{{ $it->label }}"></label>
                <div class="iv-grid2">
                  <label>数量<input type="text" name="qty" required inputmode="decimal" value="{{ $it->qtyText() }}"></label>
                  <label>単位<input type="text" name="unit" required maxlength="20" list="ivUnits" value="{{ $it->unit }}"></label>
                  <label>単価（円）<input type="number" name="unit_price" required min="1" step="1" inputmode="numeric" value="{{ $it->unit_price }}"></label>
                  <label>税<select name="tax_type">@foreach ($taxTypes as $tk => $tl)<option value="{{ $tk }}" @selected($it->tax_type === $tk)>{{ $tl }}</option>@endforeach</select></label>
                </div>
                <label>メモ（任意）<input type="text" name="memo" maxlength="200" value="{{ $it->memo }}"></label>
                <div><button type="submit" class="iv-btn sub">直す</button></div>
              </form>
              <form method="POST" action="/staff/invoice/item/{{ $it->id }}/delete" onsubmit="return confirm('この品目を消しますか？');" style="margin-top:6px;">@csrf
                <button type="submit" class="iv-btn sub">消す</button>
              </form>
            </details>
          @endif
        </div>
      @endforeach
      @if ($editable)
        {{-- 📋 出勤簿から入れる（2026-12-15 小沼さん）。貼り付け or CSV を読み取って、「常勤勤務 11/2・4・9…／合計時間／時給」と
             日ごとの出社場所（在宅／拠点の出社先（設定画面・東京＝Arena/One-Ikebukuro・ほか＝事務所）／その他）→ 場所ごとの通勤交通費 を出す。本人が確かめて「⑤に入れる」でまとめて足す。
             読み方の正本＝TimesheetImport・通勤交通費の正本＝CommuteFare。
             ⚠ イベント・手当は読まない（② で自動で出る＝二重になるため）。 --}}
        <h3 class="iv-add-h">＋ 新しく足す</h3>
        {{-- 常勤（スタッフ名簿でチェック）の人だけ（2026-12-15 小沼さん）。欄が無くてもJSは「読み取る」を押したときだけ動く＝こわれない。 --}}
        @if ($isFulltime ?? false)
        <details class="iv-ts" id="ivTs" data-ym="{{ $ym }}" data-hourly="{{ $lastHourly ?? '' }}" data-has-jokin="{{ $items->filter(fn ($i) => str_starts_with($i->label, '常勤'))->pluck('label')->implode('、') }}">
          <summary>📋 出勤簿から入れる（常勤勤務の時間・通勤交通費）</summary>
          <p class="iv-sub">出勤簿のスプレッドシートで、<b>見出し（日・労働時間）の行から最後の日まで</b>を選んでコピーし、下の枠に貼ってください（<b>シート全体を選んでもOK</b>）。
            CSVファイル（スプレッドシートの「ファイル → ダウンロード → CSV」）を選んでも読めます。<b>イベントや手当は読みません</b>（② に自動で出るため）。
            読み取ったら、<b>日ごとに出社した場所（在宅・出社先・その他）を選ぶと、通勤交通費も入れられます</b>。</p>
          <textarea id="ivTsText" rows="4" placeholder="ここに出勤簿を貼り付け"></textarea>
          <label class="iv-sub" style="margin:6px 0 0;">または CSVファイル <input type="file" id="ivTsFile" accept=".csv,text/csv,text/plain"></label>
          <div style="margin-top:8px;"><button type="button" class="iv-btn sub" onclick="ivReadTimesheet()">読み取る</button></div>
          <p class="iv-note" id="ivTsMsg" style="display:none;"></p>
          {{-- 読み取ったあとに出る：勤務時間＋日ごとの出社場所（在宅／拠点の出社先／その他）＋場所ごとの区間・往復運賃 →「⑤に入れる」（2026-12-15 小沼さん）。正本＝CommuteFare。 --}}
          <div id="ivTsPlan"></div>
        </details>
        @endif
        <form method="POST" action="/staff/invoice/item" class="iv-add" id="ivItemAdd">@csrf
          <input type="hidden" name="ym" value="{{ $ym }}">
          {{-- 手当を選ぶ（2026-12-09 小沼さん）。選ぶと品目名・単位・単価・税が入る＝あとは日付と回数だけ。 --}}
          <label>手当を選ぶ（手当のときだけ）
            <select id="ivAllowPick" onchange="ivPickAllowance(this)" style="width:100%; max-width:100%; box-sizing:border-box;">
              <option value="">― 手当ではない（自由に書く）―</option>
              @foreach ($allowanceOptions as $ao)
                <option value="{{ $ao['kind'] }}" data-amount="{{ $ao['amount'] ?? '' }}" data-recorded="{{ $ao['recorded'] ? '1' : '' }}">{{ $ao['kind'] }}{{ $ao['amount'] ? '（'.number_format($ao['amount']).'円）' : '（金額は自分で）' }}</option>
              @endforeach
            </select>
          </label>
          <p class="iv-note" id="ivAllowWarn" style="display:none;"></p>
          <label>品目<input type="text" name="label" required maxlength="150" placeholder="例 常勤勤務 11/5・12" value="{{ old('label') }}"></label>
          <div class="iv-grid2">
            <label>数量<input type="text" name="qty" required inputmode="decimal" placeholder="例 7.5" value="{{ old('qty') }}"></label>
            <label>単位<input type="text" name="unit" required maxlength="20" list="ivUnits" value="{{ old('unit', '時間') }}"></label>
            <label>単価（円）<input type="number" name="unit_price" required min="1" step="1" inputmode="numeric" placeholder="例 1375" value="{{ old('unit_price') }}"></label>
            <label>税<select name="tax_type">@foreach ($taxTypes as $tk => $tl)<option value="{{ $tk }}" @selected(old('tax_type', '10') === $tk)>{{ $tl }}</option>@endforeach</select></label>
          </div>
          <label>メモ（任意）<input type="text" name="memo" maxlength="200" value="{{ old('memo') }}"></label>
          <div><button type="submit" class="iv-btn">＋ 品目を足す</button></div>
        </form>
        <datalist id="ivUnits">@foreach ($itemUnits as $u)<option value="{{ $u }}">@endforeach</datalist>
      @elseif (! count($items))
        <p class="iv-sub">足した品目はありません。</p>
      @endif
    </details>

    {{-- ⑥ 合計 --}}
    <div class="iv-card" id="totalCard" data-base="{{ (int) $draft['total'] }}" data-expense="{{ $expenseTotal + $itemTotal }}" data-cap="{{ $travelCap }}">
      <h2>⑥ 合計</h2>
      <div class="iv-total"><span>報酬・手当</span><span>{{ number_format($draft['total']) }}円</span></div>
      <div class="iv-total"><span>交通費</span><span id="travelTotal">{{ number_format($travelTotal) }}円</span></div>
      {{-- 立替・自分で足した品目は、ない人（0円）には出さない（2026-12-09 小沼さん）。 --}}
      @if ($expenseTotal != 0)<div class="iv-total"><span>立替</span><span>{{ number_format($expenseTotal) }}円</span></div>@endif
      @if ($itemTotal != 0)<div class="iv-total"><span>自分で足した品目</span><span>{{ number_format($itemTotal) }}円</span></div>@endif
      <div class="iv-total grand"><span>合計</span><span id="grandTotal">{{ number_format($draft['total'] + $travelTotal + $expenseTotal + $itemTotal) }}円</span></div>
      {{-- 税の分け方（PDFと同じ計算＝StaffInvoicePdf）。保存したぶんで計算する。 --}}
      <p class="iv-sub" style="margin-top:6px;">
        保存したぶんの税の分け方：10%対象 {{ number_format($lines['taxable']) }}円（うち消費税 {{ number_format($lines['tax']) }}円）／非課税 {{ number_format($lines['free']) }}円<br>
        報酬・手当は10%の<b>税込み</b>（内税）、交通費は<b>非課税</b>です。ECSが自動で分けるので、自分で計算しなくて大丈夫です。
      </p>
      @if ($hasUnsaved && $editable)<p class="iv-sub" style="margin-top:6px;">※ 交通費に、まだ保存していない「前に同じ会場で入れた金額」が入っています。「交通費を下書きに保存」を押すと保存されます。</p>@endif
    </div>

    {{-- 提出（2026-12-09 小沼さん）。締切を過ぎても出せる（遅れの印が付くだけ）。 --}}
    @if ($editable)
      <div class="iv-card" id="submit">
        <h2>提出する</h2>
        @if ($cannotSubmit)
          <p class="iv-note">⚠ {{ $cannotSubmit }}</p>
          <a class="iv-btn sub" href="/staff/invoice/pdf?ym={{ $ym }}" target="_blank" rel="noopener" style="text-decoration:none; font-size:15px; padding:10px 16px; display:inline-block;">📄 PDFを見る</a>
        @else
          <p class="iv-sub">提出する前に「📄 PDFを見る」で中身を確かめてください。提出したあとは直せません（担当から差し戻されたら直せます）。<br>
            交通費をまだ保存していなければ、先に「交通費を下書きに保存」を押してください。</p>
          {{-- PDFを見るは提出の横にも置く（2026-12-09 小沼さん：全部入れると下まで来るので、上まで戻らずに確かめられるように）。 --}}
          <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <a class="iv-btn sub" href="/staff/invoice/pdf?ym={{ $ym }}" target="_blank" rel="noopener" style="text-decoration:none; font-size:15px; padding:10px 16px;">📄 PDFを見る</a>
            <form method="POST" action="/staff/invoice/submit" style="margin:0;" onsubmit="return confirm('{{ $month->format('n') }}月ぶんの請求書を提出しますか？');">@csrf
              <input type="hidden" name="ym" value="{{ $ym }}">
              <button type="submit" class="iv-btn">{{ $status === 'returned' ? '直したので、もう一度提出する' : '提出する' }}</button>
            </form>
          </div>
        @endif
      </div>
    @endif
  </div>
</div>
@verbatim
<script>
  // 📋 出勤簿から入れる（2026-12-15 小沼さん）。貼り付け or CSV をサーバーで読み取り（正本 TimesheetImport）、
  // 下の「⑤ 自分で足す品目」の入力欄に入れる。⚠ ここでは保存しない＝本人が確かめて「＋ 品目を足す」を押す。
  // CSV は UTF-8（スプレッドシートのダウンロード）を前提に、文字化けしていたら Shift_JIS（Excel保存）で読み直す。
  function ivReadFileText(file) {
    return file.arrayBuffer().then(function (buf) {
      var t = new TextDecoder('utf-8').decode(buf);
      if (t.indexOf('\uFFFD') >= 0) { try { t = new TextDecoder('shift_jis').decode(buf); } catch (e) {} }
      return t;
    });
  }
  function ivReadTimesheet() {
    var box = document.getElementById('ivTs'), msg = document.getElementById('ivTsMsg');
    var form = document.getElementById('ivItemAdd');
    var fileEl = document.getElementById('ivTsFile'), textEl = document.getElementById('ivTsText');
    function say(t, bad) { msg.style.display = ''; msg.style.color = bad ? 'var(--danger, #b91c1c)' : ''; msg.textContent = t; }
    var file = fileEl.files && fileEl.files[0];
    var getText = file ? ivReadFileText(file) : Promise.resolve(textEl.value);
    getText.then(function (text) {
      if (!text.trim()) { say('出勤簿を貼り付けるか、CSVファイルを選んでください。', true); return; }
      say('読み取っています…');
      return fetch('/staff/invoice/timesheet', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                   'X-CSRF-TOKEN': form.querySelector('input[name=_token]').value },
        body: JSON.stringify({ ym: box.dataset.ym, text: text })
      }).then(function (r) { return r.json().catch(function () { return null; }); }).then(function (res) {
        if (!res || !res.ok) { say((res && (res.message || (res.errors && Object.values(res.errors)[0][0]))) || '読み取れませんでした。', true); return; }
        say(res.dayCount + '日・合計 ' + res.totalText + ' を読み取りました。下で確かめて「⑤に入れる」を押してください。', false);
        ivTsPlan(res, form.querySelector('input[name=_token]').value);
      });
    }).catch(function () { say('通信エラーで読み取れませんでした。', true); });
  }

  // 出勤簿を読んだあとのパネル（2026-12-15 小沼さん：常勤さんは在宅の日・Arena・One-Ikebukuro で交通費がちがう）。
  // 勤務時間の1行＋場所ごとの通勤交通費の行を「⑤に入れる」でまとめて足す（保存は /staff/invoice/timesheet/save）。
  // 区間と往復運賃は、場所ごとに前に入れたものが入る（初めては空）。出勤簿に「在宅」「Arena」「池袋」などがあれば、その日ははじめから選ぶ。
  function ivEsc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ivTsPlan(res, token) {
    var box = document.getElementById('ivTs'), wrap = document.getElementById('ivTsPlan');
    var places = res.places || {}, mem = res.commute || {}, hasJokin = !!box.dataset.hasJokin;
    var h = '<form method="POST" action="/staff/invoice/timesheet/save" class="iv-plan" onsubmit="return ivTsPlanCheck(this)">'
      + '<input type="hidden" name="_token" value="' + ivEsc(token) + '"><input type="hidden" name="ym" value="' + ivEsc(box.dataset.ym) + '">'
      + '<input type="hidden" name="label" value="' + ivEsc(res.label) + '"><input type="hidden" name="qty" value="' + ivEsc(res.qty) + '">'
      + '<h4>① 勤務時間</h4>'
      // 勤務時間ははじめからチェック（入れ忘れ＝報酬が足りない方が困る・2026-12-15 小沼さん「常勤分がPDFにのってない」）。
      // もう「常勤勤務」の行がある月は、その行の名前を赤で出して二重に気づけるようにする。
      + '<label class="ck"><input type="checkbox" name="with_hours" value="1" checked> <span>' + ivEsc(res.label) + '（合計 ' + ivEsc(res.totalText) + '）を入れる'
      + (hasJokin ? '<br><small style="color:var(--danger,#b91c1c);">⚠ この月にはもう「' + ivEsc(box.dataset.hasJokin) + '」が入っています。同じ日なら二重になるので、チェックを外すか、上の行を消してから入れてください。</small>' : '') + '</span></label>'
      + '<label style="font-size:13px;">時給（円）<input type="text" name="unit_price" inputmode="numeric" style="width:110px;" value="' + ivEsc(box.dataset.hourly || '') + '" placeholder="例 1375"></label>'
      + '<h4>② 通勤（日ごとに出社した場所を選ぶ）</h4>'
      + '<p class="iv-sub" style="margin:0;">在宅の日は交通費に入りません。1日に2か所回った日（例 家⇒池袋⇒Arena⇒家）は「その他」を選んで、その日の区間と金額を書いてください。</p>'
      + '<div class="bulk">まとめて：<button type="button" class="iv-btn sub" onclick="ivTsBulk(\'home\')">全部 在宅</button>';
    Object.keys(places).forEach(function (k) { h += '<button type="button" class="iv-btn sub" onclick="ivTsBulk(\'' + k + '\')">全部 ' + ivEsc(places[k]) + '</button>'; });
    h += '</div><div class="iv-days">';
    (res.days || []).forEach(function (d) {
      h += '<div class="iv-day"><span>' + ivEsc(d.md) + '</span><select name="place[' + d.day + ']" onchange="ivTsSum()" aria-label="' + ivEsc(d.md) + 'の場所">'
        + '<option value=""' + (d.place ? '' : ' selected') + '>— 選ぶ —</option>'
        + '<option value="home"' + (d.place === 'home' ? ' selected' : '') + '>在宅</option>';
      Object.keys(places).forEach(function (k) { h += '<option value="' + k + '"' + (d.place === k ? ' selected' : '') + '>' + ivEsc(places[k]) + '</option>'; });
      // その他＝1日に両方回る日（家⇒池袋⇒Arena⇒家 など）。その日だけ区間と金額を手で書く（覚えない・2026-12-15 小沼さん）。
      h += '<option value="other">その他（区間と金額を書く）</option></select>'
        + '<div class="oth" style="display:none;"><input type="text" name="other_route[' + d.day + ']" maxlength="60" placeholder="区間（例 新宿〜池袋〜新木場〜新宿）">'
        + '<input type="text" name="other_fare[' + d.day + ']" inputmode="numeric" placeholder="金額">円</div></div>';
    });
    h += '</div>';
    Object.keys(places).forEach(function (k) {
      var m = mem[k] || null;
      h += '<div class="iv-fare" data-p="' + k + '" style="display:none;"><b>🚃 ' + ivEsc(places[k]) + '</b> <span class="cnt"></span>'
        + '<div class="row"><input type="text" name="route[' + k + ']" maxlength="60" placeholder="区間（例 新宿〜池袋）" value="' + ivEsc(m ? m.route : '') + '">'
        + '往復<input type="text" name="fare[' + k + ']" inputmode="numeric" placeholder="例 480" value="' + ivEsc(m ? m.fare : '') + '">円 <b class="sum"></b></div>'
        + '<p class="iv-sub" style="margin:2px 0 0;">' + (m ? '前に入れた区間・運賃です（変わったら直してください）' : '初めてなので、区間（駅の名前）と往復の運賃を入れてください') + '</p></div>';
    });
    h += '<div style="margin-top:10px;"><button type="submit" class="iv-btn">⑤に入れる</button></div></form>';
    wrap.innerHTML = h;
    ivTsSum();
    wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function ivTsBulk(v) {
    document.querySelectorAll('#ivTsPlan select[name^=place]').forEach(function (s) { s.value = v; });
    ivTsSum();
  }
  // 場所ごとの日数・合計を出す。選んでいない日は赤い枠。
  function ivTsSum() {
    try {
      var cnt = {};
      document.querySelectorAll('#ivTsPlan select[name^=place]').forEach(function (s) {
        cnt[s.value] = (cnt[s.value] || 0) + 1;
        var day = s.closest('.iv-day');
        day.classList.toggle('unset', !s.value);
        day.classList.toggle('is-other', s.value === 'other');
        day.querySelector('.oth').style.display = s.value === 'other' ? '' : 'none';
      });
      document.querySelectorAll('#ivTsPlan .iv-fare').forEach(function (f) {
        var n = cnt[f.dataset.p] || 0, fare = parseInt(String(f.querySelector('input[name^=fare]').value).replace(/[^0-9]/g, ''), 10) || 0;
        f.style.display = n ? '' : 'none';
        f.querySelector('.cnt').textContent = n + '日';
        f.querySelector('.sum').textContent = fare ? '＝ ' + (n * fare).toLocaleString() + '円' : '';
      });
    } catch (e) { console.error(e); }
  }
  document.addEventListener('input', function (e) { if (e.target && e.target.closest && e.target.closest('#ivTsPlan .iv-fare')) ivTsSum(); });
  // 押したその場で、足りないものを知らせる（2026-12-15 小沼さん「押せない」＝何も入らずエラーがページの上に出て見えなかった）。
  // 足りないときは、画面の下の赤い知らせ（partials/save_toast）で理由を出す。無い画面では小窓。
  function ivSay(m) { if (window.ecsToast) window.ecsToast(m, false); else alert([].concat(m).join('\n')); }
  function ivTsPlanCheck(f) {
    var num = function (v) { return parseInt(String(v || '').replace(/[^0-9０-９]/g, '').replace(/[０-９]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); }), 10) || 0; };
    var withHours = f.querySelector('[name=with_hours]').checked, cnt = {};
    f.querySelectorAll('select[name^=place]').forEach(function (s) { cnt[s.value] = (cnt[s.value] || 0) + 1; });
    var go = Object.keys(cnt).filter(function (k) { return k && k !== 'home'; });
    if (!withHours && !go.length) {
      ivSay(['入れるものがありません。', '勤務時間を入れるなら「① 勤務時間」にチェックを付けてください。', '交通費を入れるなら「② 通勤」で出社した日の場所を選んでください。']);
      return false;
    }
    if (withHours && num(f.querySelector('[name=unit_price]').value) < 1) { ivSay('時給（円）を入れてください。'); f.querySelector('[name=unit_price]').focus(); return false; }
    var noFare = [];
    f.querySelectorAll('.iv-fare').forEach(function (b) { if ((cnt[b.dataset.p] || 0) && num(b.querySelector('input[name^=fare]').value) < 1) noFare.push(b.querySelector('b').textContent.replace('🚃 ', '')); });
    if (noFare.length) { ivSay(noFare.join('・') + ' の往復の運賃を入れてください。'); return false; }
    var unset = 0;
    f.querySelectorAll('select[name^=place]').forEach(function (s) { if (!s.value) unset++; });
    var miss = 0;
    f.querySelectorAll('select[name^=place]').forEach(function (s) {
      if (s.value !== 'other') return;
      var d = s.closest('.iv-day');
      if (!d.querySelector('[name^=other_route]').value.trim() || !d.querySelector('[name^=other_fare]').value.trim()) miss++;
    });
    if (miss) { ivSay('「その他」を選んだ日が ' + miss + '日 あります。その日の区間と金額を入れてください。'); return false; }
    if (unset && !confirm('場所を選んでいない日が ' + unset + '日 あります。その日は交通費に入りません（在宅と同じ）。このまま入れますか？')) return false;
    var btn = f.querySelector('button[type=submit]');
    if (btn) { btn.disabled = true; btn.textContent = '入れています…'; }
    return true;
  }

  // 「手当を選ぶ」（2026-12-09 小沼さん）。選んだ手当の名前・金額を入れて、日付を書いてもらう。
  // すでに社員が手当の記録に入れている種類なら、二重にならないように注意を出す。
  function ivPickAllowance(sel) {
    try {
      var f = sel.form, o = sel.options[sel.selectedIndex], warn = document.getElementById('ivAllowWarn');
      warn.style.display = 'none';
      if (!sel.value) return;
      f.label.value = sel.value + '：';
      f.unit.value = '回';
      if (!f.qty.value) f.qty.value = '1';
      f.unit_price.value = o.getAttribute('data-amount') || '';
      f.tax_type.value = '10';
      f.label.placeholder = '例 ' + sel.value + '：11/3、10';
      if (o.getAttribute('data-recorded')) {
        warn.textContent = '⚠ ' + sel.value + 'は、担当がもう入れている日があります（上の「② 報酬・手当」に出ています）。入っていない日だけ足してください。';
        warn.style.display = 'block';
      }
      f.label.focus();
      f.label.setSelectionRange(f.label.value.length, f.label.value.length);
    } catch (e) { console.error(e); }
  }
  // ④⑤ははじめ閉じている。足した・消したあと（#expenses / #items で戻ってくる）はその欄を開いて見せる（2026-12-09 小沼さん）。
  (function () {
    try {
      var id = (location.hash || '').slice(1);
      var d = id ? document.getElementById(id) : null;
      if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView(); }
    } catch (e) { console.error(e); }
  })();
  // 交通費を打つたびに、合計と「往復の上限を超えた」の注意を出し直す（保存はボタンで）。
  (function () {
    try {
      var card = document.getElementById('totalCard');
      if (!card) return;
      var base = Number(card.dataset.base) || 0;
      var expense = Number(card.dataset.expense) || 0;
      var cap = Number(card.dataset.cap) || 0;
      var fmt = function (n) { return n.toLocaleString('ja-JP') + '円'; };
      var inputs = document.querySelectorAll('.js-travel');
      var redraw = function () {
        var sum = 0;
        inputs.forEach(function (el) {
          var v = Number(el.value) || 0;
          sum += v;
          var row = el.closest('.iv-tr');
          if (row) row.classList.toggle('is-over', cap > 0 && v > cap);
        });
        document.getElementById('travelTotal').textContent = fmt(sum);
        document.getElementById('grandTotal').textContent = fmt(base + sum + expense);
      };
      inputs.forEach(function (el) { el.addEventListener('input', redraw); });
    } catch (e) { console.error(e); }
  })();

  // 立替の写真を送る前に小さくする（スマホの写真は3〜5MBあり、本番サーバーの受け取り上限で413になった・2026-12-23 小沼さん）。
  // 長い辺を2000pxまで・JPEGにする。縮められない形式（端末によってはHEIC）のときは元のまま送る。
  (function () {
    try {
      // ⚠ 「form.iv-add」で探さない＝働いた日がある人は先にCSVの欄（同じclass）が出るので、そちらに付いて写真が縮まず413になった（2026-12-25 小沼さん）。
      var input = document.querySelector('#expenses input[name="photo"]');
      if (!input) return;
      var form = input.form;
      var LIMIT = 900 * 1024;   // これより小さければ何もしない
      var busy = false;
      form.addEventListener('submit', function (ev) {
        if (busy) return;
        var file = input.files && input.files[0];
        if (!file || file.size <= LIMIT) return;
        ev.preventDefault();
        busy = true;
        var btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.textContent = '写真を小さくしています…'; }
        var url = URL.createObjectURL(file);
        var img = new Image();
        // 縮めても上限（本番nginx 約1MB）を超えるなら、送らずに本人へ案内し、ECS連絡の部屋へ知らせる。
        // ⚠ 送ると nginx が 413 で断り、ECSには届かない＝見張り（ErrorWatch）も気づけないため（2026-12-23 小沼さん）。
        var SERVER_MAX = 950 * 1024;
        var done = function () {
          URL.revokeObjectURL(url);
          var f = input.files[0];
          if (f && f.size > SERVER_MAX) {
            busy = false;
            if (btn) { btn.disabled = false; btn.textContent = '＋ 立替を足す'; }
            alert('写真が大きすぎて送れませんでした（' + (f.size / 1048576).toFixed(1) + 'MB）。\nレシートを写した写真をスクショ（画面の撮影）して、そのスクショを選び直してください。\n担当にも自動で知らせました。');
            try {
              var tk = form.querySelector('input[name="_token"]');
              fetch('/client-error', { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': tk ? tk.value : '' },
                body: JSON.stringify({ message: '立替の写真が大きすぎて送れなかった（縮めたあと ' + Math.round(f.size / 1024) + 'KB・元 ' + Math.round(file.size / 1024) + 'KB・' + (file.type || '形式不明') + '）',
                  source: 'staff_invoice 立替の写真', url: location.href }) });
            } catch (e) { console.error(e); }
            return;
          }
          form.submit();
        };
        img.onload = function () {
          // 上限より小さくなるまで、だんだん小さく・粗くする（レシートの文字が読める程度まで）。
          var steps = [[2000, 0.8], [1600, 0.7], [1200, 0.6]];
          var tryStep = function (i) {
            try {
              var w = img.naturalWidth, h = img.naturalHeight;
              var r = Math.min(1, steps[i][0] / Math.max(w, h));
              var c = document.createElement('canvas');
              c.width = Math.round(w * r); c.height = Math.round(h * r);
              c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
              c.toBlob(function (blob) {
                if (blob && blob.size > LIMIT && i + 1 < steps.length) { tryStep(i + 1); return; }
                if (blob && blob.size < file.size && typeof DataTransfer !== 'undefined') {   // 古いブラウザは入れ替えられない→done で大きさを見る
                  var dt = new DataTransfer();
                  dt.items.add(new File([blob], (file.name.replace(/\.[^.]+$/, '') || 'receipt') + '.jpg', { type: 'image/jpeg' }));
                  input.files = dt.files;
                }
                done();
              }, 'image/jpeg', steps[i][1]);
            } catch (e) { console.error(e); done(); }
          };
          tryStep(0);
        };
        img.onerror = done;
        img.src = url;
      });
    } catch (e) { console.error(e); }
  })();
</script>
@endverbatim
@include('partials.save_toast')
</body>
</html>
