<!DOCTYPE html>
{{-- スタッフ本人の「🧾 請求書」（第1歩・下書き・2026-12-09 小沼さん）。コントローラ＝StaffInvoiceController。
     明細と金額の正本＝StaffInvoiceDraft（社員側の請求書チェックと同じ）。ここでは計算し直さない。
     ⚠ 住所・口座・インボイス番号・PDF・提出はまだ決まっていない＝この画面には出さない。
     スマホで使う前提＝1列・大きめのボタン。色は共通の変数（var(--panel)・var(--ink)・var(--line)）だけで書く。 --}}
<html lang="ja" data-theme="{{ \App\Support\Themes::current() }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @include('partials.pwa_head')
  <title>請求書（下書き）｜ECS スタッフ画面</title>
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
    .iv-sub { font-size: 12.5px; color: var(--muted); line-height: 1.7; margin: 0 0 8px; }
    .iv-month { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .iv-month select { font-size: 15px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-family: inherit; }
    .iv-flash { border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; font-size: 13.5px; line-height: 1.6; }
    .iv-flash.ok { background: var(--brand-soft); border: 1px solid var(--line); }
    .iv-flash.warn, .iv-flash.err { background: var(--warn-soft); border: 1px solid var(--warn); }
    .iv-day { border-top: 1px solid var(--line); padding: 7px 0; font-size: 13.5px; }
    .iv-day:first-of-type { border-top: 0; }
    .iv-day .d { font-weight: 700; margin-right: 6px; }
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
    .iv-add { display: grid; gap: 8px; margin-top: 8px; }
    .iv-add label { font-size: 13px; display: grid; gap: 3px; }
    .iv-total { display: flex; justify-content: space-between; font-size: 13.5px; padding: 3px 0; }
    .iv-total.grand { font-size: 17px; font-weight: 800; border-top: 2px solid var(--line); margin-top: 4px; padding-top: 6px; }
  </style>
  @endverbatim
</head>
<body>
<div class="iv-shell">
  <div class="iv-head">
    <a href="/staff-portal">← スタッフ画面にもどる</a>
    <h1>🧾 請求書（下書き）</h1>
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
        締切は<b>{{ $deadline }}</b>（翌月5日）。いまは<b>下書きの保存</b>まで（提出のしかたは、決まりしだいお知らせします）。
        @if ($savedAt)<br>最後に保存：{{ $savedAt }}@endif
      </p>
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
            </div>
          @endforeach
        </div>
      @empty
        <p class="iv-sub">この月の確定したアサインはありません。</p>
      @endforelse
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

    {{-- ③ 交通費（日ごと） --}}
    <div class="iv-card" id="travel">
      <h2>③ 交通費（日ごと・往復）</h2>
      <p class="iv-sub">往復の金額を入れてください。<b>はじめは前回の金額</b>が入っています（違う日は直してください）。かからなかった日は 0 か空にしてください。往復{{ number_format($travelCap) }}円を超える日は注意が出ます（保存はできます。理由を区間メモに書いてください）。</p>
      @if ($travels)
        <form method="POST" action="/staff/invoice/travel" id="travelForm">@csrf
          <input type="hidden" name="ym" value="{{ $ym }}">
          @foreach ($travels as $i => $t)
            <div class="iv-tr {{ ($t['amount'] ?? 0) > $travelCap ? 'is-over' : '' }}">
              <span class="d">{{ $t['label'] }}</span>
              <span class="in">
                <input type="hidden" name="travel[{{ $i }}][date]" value="{{ $t['ymd'] }}">
                <input type="number" name="travel[{{ $i }}][amount]" value="{{ $t['amount'] }}" min="0" max="100000" step="1" inputmode="numeric" placeholder="円" class="js-travel" aria-label="{{ $t['label'] }}の往復の金額">円
                <input type="text" name="travel[{{ $i }}][memo]" value="{{ $t['memo'] }}" maxlength="200" placeholder="区間（例 新宿〜幕張本郷）" aria-label="{{ $t['label'] }}の区間">
              </span>
              <span class="over">⚠ 往復{{ number_format($travelCap) }}円を超えています（理由を区間メモに）</span>
              @if ($t['prefilled'])<span class="pre">前回の金額を入れています（まだ保存していません）</span>@endif
            </div>
          @endforeach
          <div style="margin-top:8px;"><button type="submit" class="iv-btn">交通費を下書きに保存</button></div>
        </form>
      @else
        <p class="iv-sub">働いた日がないので、交通費の欄はありません。</p>
      @endif
    </div>

    {{-- ④ 立替（写真つき） --}}
    <div class="iv-card" id="expenses">
      <h2>④ 立替（その場で立て替えたお金）</h2>
      <p class="iv-sub">めったにありませんが、立て替えた場合は<b>レシート・領収書の写真</b>を付けて入れてください（写真は会社の担当だけが見られます）。</p>
      @foreach ($expenses as $e)
        <div class="iv-ex">
          <span>{{ $e->date->format('n/j') }}</span>
          <span class="amt">{{ number_format($e->amount) }}円</span>
          <span class="memo">{{ $e->memo }}</span>
          <a href="/staff/invoice/photo/{{ $e->id }}" target="_blank" rel="noopener">📷 写真</a>
          <form method="POST" action="/staff/invoice/expense/{{ $e->id }}/delete" onsubmit="return confirm('この立替を消しますか？（写真も消えます）');">@csrf
            <button type="submit" class="iv-btn sub">消す</button>
          </form>
        </div>
      @endforeach
      <form method="POST" action="/staff/invoice/expense" enctype="multipart/form-data" class="iv-add">@csrf
        <input type="hidden" name="ym" value="{{ $ym }}">
        <label>日付<input type="date" name="date" required value="{{ old('date') }}" min="{{ $month->format('Y-m-d') }}" max="{{ $month->copy()->endOfMonth()->format('Y-m-d') }}"></label>
        <label>金額（円）<input type="number" name="amount" required min="1" step="1" inputmode="numeric" value="{{ old('amount') }}"></label>
        <label>なにに使ったか<input type="text" name="memo" maxlength="200" placeholder="例 会場までのタクシー（担当の指示）" value="{{ old('memo') }}"></label>
        <label>レシート・領収書の写真（必須）<input type="file" name="photo" accept="image/*" required></label>
        <div><button type="submit" class="iv-btn">＋ 立替を足す</button></div>
      </form>
    </div>

    {{-- ⑤ 合計 --}}
    <div class="iv-card" id="totalCard" data-base="{{ (int) $draft['total'] }}" data-expense="{{ $expenseTotal }}" data-cap="{{ $travelCap }}">
      <h2>⑤ 合計</h2>
      <div class="iv-total"><span>報酬・手当</span><span>{{ number_format($draft['total']) }}円</span></div>
      <div class="iv-total"><span>交通費</span><span id="travelTotal">{{ number_format($travelTotal) }}円</span></div>
      <div class="iv-total"><span>立替</span><span>{{ number_format($expenseTotal) }}円</span></div>
      <div class="iv-total grand"><span>合計</span><span id="grandTotal">{{ number_format($draft['total'] + $travelTotal + $expenseTotal) }}円</span></div>
      @if ($hasUnsaved)<p class="iv-sub" style="margin-top:6px;">※ 交通費に、まだ保存していない「前回の金額」が入っています。「交通費を下書きに保存」を押すと保存されます。</p>@endif
    </div>
  </div>
</div>
@verbatim
<script>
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
</script>
@endverbatim
</body>
</html>
