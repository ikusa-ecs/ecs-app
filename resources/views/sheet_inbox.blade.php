@extends('layouts.app')
@section('title', 'アサイン表の受信箱')
@section('h1', 'アサイン表の受信箱')
@php($active = 'sheet_inbox')

{{-- 毎朝スプレッドシートから届いたアサイン表を、月ごとに並べる画面（2026-09-10 baba要望）。
     ⚠ 届いた時点ではECSのデータは1文字も変わっていない。反映は「差分を見て取り込む」を押したときだけ。 --}}

@push('head')
<style>
  .sx-wrap { max-width: 980px; }
  .sx-lead { font-size: 13px; color: #6b5c49; line-height: 1.8; margin: 0 0 14px; }
  .sx-lead b { color: var(--ink); }
  .sx-flash { border-radius: 10px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; line-height: 1.8; }
  .sx-flash.warn { background: #fdf3e2; color: #8a5a10; border: 1px solid #ecd9b6; }
  .sx-flash.ok { background: #eef6f0; color: #166534; border: 1px solid #bfe6d2; }
  .sx-card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; }
  table.sx-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  table.sx-table th, table.sx-table td { border: 1px solid var(--line); padding: 7px 9px; text-align: left; }
  table.sx-table th { background: #f6f1ea; font-size: 12px; }
  .sx-need { font-weight: 700; color: #8a5a10; }
  .sx-done { color: #9a8f80; }
  .sx-when { font-size: 11.5px; color: #9a8f80; }
  .sx-empty { font-size: 13px; color: #6b5c49; line-height: 1.9; }

  /* 黒ベース（2026-09-09の決まり）。面＝var(--panel)・文字＝var(--ink) に読み替える。 */
  html[data-theme="dark"] .sx-lead,
  html[data-theme="dark"] .sx-empty,
  html[data-theme="dark"] .sx-when { color: var(--muted); }
  html[data-theme="dark"] table.sx-table th { background: var(--surface-2); }
  html[data-theme="dark"] .sx-flash.warn { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
  html[data-theme="dark"] .sx-flash.ok { background: var(--ok-soft); color: var(--ok-ink); border-color: var(--ok-line); }
  html[data-theme="dark"] .sx-need { color: var(--warn-ink); }
  html[data-theme="dark"] .sx-done { color: var(--muted-dim); }
  .sx-diff .n-chg { font-weight: 700; color: #8a5a10; }
  .sx-diff .n-new { font-weight: 700; color: #2c6ca0; }
  html[data-theme="dark"] .sx-diff .n-chg { color: var(--warn-ink); }
  html[data-theme="dark"] .sx-diff .n-new { color: var(--info-ink); }
</style>
@endpush

@push('scripts')
<script>
  // 差分の件数を1か月ずつ数える（2026-09-30）。⚠ 判定は取込の下見（/past-import/preview）そのもの。
  //   一度に全部たのむとサーバーが重くなるので、上から順に1つずつ。
  (function () {
    var cells = Array.prototype.slice.call(document.querySelectorAll('td.sx-diff[data-sync]'));
    var token = @json(csrf_token());
    var office = @json($office);
    function next() {
      var td = cells.shift();
      if (!td) return;
      var fd = new FormData();
      fd.append('sync', td.dataset.sync);
      fd.append('mode', td.dataset.mode);
      fd.append('office', office);
      fetch('/past-import/preview', {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.ok) { td.innerHTML = '<span class="sx-when">数えられませんでした</span>'; return; }
          var chg = 0, nw = 0, same = 0, ng = 0, who = 0, off = 0;
          (d.rows || []).forEach(function (r) {
            if (r.cancelled) return;
            // 取り込まないと決まっている行は数えない（2026-12-16 小沼さん「一回まわせばきえる？」）。
            //   他の拠点の案件（決められない ambiguous は人が選ぶので数える）・ECSが正の日・
            //   前に「取り込まない」にして表が変わっていない行・案件も人も無い空の列。
            var empty = r.errors && r.errors.length && !r.name && !r.client && !r.people;
            if ((r.otherOffice && r.otherOffice.kind === 'other') || r.ecsMaster
                || (r.skipMemo && r.skipMemo.remembered) || empty) { off++; return; }
            if (r.errors && r.errors.length) { ng++; return; }
            var k = (r.diff && r.diff.kind) || '';
            if (k === 'changed') chg++; else if (k === 'new') nw++; else if (k === 'same') same++;
            // 人が変わる案件の数（2026-10-08）
            var p = (r.diff && r.diff.people) || {};
            if ((p.add || []).length || (p.remove || []).length || (p.role || []).length || (p.swap || []).length) who++;
          });
          var parts = [];
          if (chg) parts.push('<span class="n-chg">✏️ 変わる ' + chg + (who ? '（👤人が変わる ' + who + '）' : '') + '</span>');
          if (nw) parts.push('<span class="n-new">🆕 新規 ' + nw + '</span>');
          if (ng) parts.push('<span class="sx-need">⚠ エラー ' + ng + '</span>');
          td.innerHTML = (parts.length ? parts.join('<br>') : '<span class="sx-done">差分なし</span>')
            + '<br><span class="sx-when">✅ 変化なし ' + same + '</span>'
            + (off ? '<br><span class="sx-when">🔕 取り込まない ' + off + '</span>' : '');
          // 差分が1つも無い月は、取り込むものが無い＝「差分を見て取り込む」を「差分なし」に変えて、取り込み済みと同じく隠す（2026-10-28 baba）。
          var row = td.closest('tr');
          if (row && !chg && !nw && !ng) {
            row.setAttribute('data-nodiff', '1');
            var btn = row.querySelector('a.btn');
            if (btn) { btn.textContent = '差分なし'; btn.removeAttribute('href'); btn.className = 'btn'; btn.style.opacity = '0.5'; }
            var box = document.getElementById('sxHideDone');
            if (box) box.dispatchEvent(new Event('change'));
          }
        })
        .catch(function () { td.innerHTML = '<span class="sx-when">数えられませんでした</span>'; })
        .then(next);
    }
    next();
  })();
</script>
@endpush

@section('content')
<div class="sx-wrap">
  <p class="sx-lead">
    毎朝、スプレッドシートのアサイン表が<b>ひとりでにここへ届きます</b>（今月から2027年6月ぶんまで）。<br>
    <b>届いただけでは、ECSは何も変わりません。</b>「差分を見て取り込む」を押して、
    <b>変わったところを確かめてから</b>反映してください。
  </p>

  {{-- 拠点の切替（2026-12-16 小沼さん「下にあるとわかりづらい」→ほかの画面と同じボタンを上に）。
       受け取ったシートは拠点ごとに別物＝混ぜると取り違えるので「全拠点」は出さない。 --}}
  @include('partials.office_switch', ['osNoAll' => true, 'osActive' => $office,
    'osNoAllNote' => '受け取ったシートは拠点ごとに別物です。取り違えないように1拠点ずつ表示します'])

  {{-- 差分チェック（2026-12-17 小沼さん）。全部の月の差分を1枚の表で見て、チェックしたものをその場で取り込む。 --}}
  <p style="margin:0 0 14px;"><a class="btn primary" href="/diff-check?office={{ urlencode($office) }}">📋 差分チェック（見やすい表）</a></p>

  @if (! $ready)
    <div class="sx-flash warn">
      <b>まだ届きません（合言葉が設定されていません）。</b><br>
      サーバー側の設定ファイル（.env）に <code>ECS_SHEET_SYNC_TOKEN</code> を入れて、
      同じ合言葉をスプレッドシート側の仕掛けにも入れると届き始めます。
      <span class="sx-when">※ 合言葉を決めていないあいだは、外から何が送られてきても受け取りません（安全側に閉じてあります）。</span>
    </div>
  @endif

  <div class="sx-card">
    <h2 style="font-size:14px; margin:0 0 10px;">届いているアサイン表（{{ $office }}）</h2>

    @if ($rows->isEmpty())
      <p class="sx-empty">
        まだ何も届いていません。<br>
        <b>手で入れることもできます</b>：<a href="/past-import">アサイン表の取込</a> から、
        スプレッドシートを「カンマ区切り形式」で落としたCSVを読み込んでください（差分の出方は同じです）。
      </p>
    @else
      {{-- 取り込み済みの月は既定で隠す（2026-10-28 baba）。記録は消さない＝チェックを外せば出る。 --}}
      <label style="display:flex; align-items:center; gap:6px; font-size:13px; margin:0 0 8px;">
        <input type="checkbox" id="sxHideDone" checked> 差分なしの月を隠す
        <span class="sx-when" id="sxHideCount"></span>
      </label>
      <style>
        .sx-yearhead th { text-align: left; background: var(--panel-2, #f5f5f5); }
        .sx-yeartoggle { background: none; border: 0; padding: 4px 0; font: inherit; font-weight: 700; cursor: pointer; color: inherit; }
        tbody.sx-collapsed tr[data-applied] { display: none; }
      </style>
      <table class="sx-table">
        <thead>
          <tr>
            <th style="width:90px;">何月ぶん</th>
            <th style="width:70px;">案件数</th>
            <th style="width:190px;">差分（取り込むと変わる件数）</th>
            <th>状態</th>
            <th style="width:150px;">最後に届いた</th>
            <th style="width:130px;"></th>
          </tr>
        </thead>
        {{-- 年ごとに分ける（2026-10-29 小沼さん）。年のまとまりは tbody で分け、全部隠れたら年ごと隠す。 --}}
        @foreach ($rows->groupBy(fn ($r) => substr($r->period, 0, 4)) as $year => $yearRows)
        @php($open = (string) $year === now()->format('Y'))
        <tbody data-year="{{ $year }}" class="{{ $open ? '' : 'sx-collapsed' }}">
          <tr class="sx-yearhead"><th colspan="6">
            <button type="button" class="sx-yeartoggle" aria-expanded="{{ $open ? 'true' : 'false' }}">{{ $open ? '▼' : '▶' }} {{ $year }}年</button>
          </th></tr>
          @foreach ($yearRows as $row)
            {{-- 取り込み済み＝一度反映して、そのあとシートが変わっていないもの（data-applied="1"）。隠すのは差分なしの月だけ（下の script で data-nodiff）。 --}}
            <tr data-applied="{{ $row->applied_at !== null && ! $row->needsAttention() ? '1' : '0' }}">
              <td><b>{{ $row->period }}</b>
                @if ($row->tab)<br><span class="sx-when">タブ {{ $row->tab }}</span>@endif
              </td>
              <td>{{ $row->case_count }} 件</td>
              {{-- 差分の件数（2026-09-30 baba要望）。取込の下見と同じ判定を、画面を開いたあとに1か月ずつ数える
                   （ここで数え直さない＝下見と食い違わないように）。扱いは下見の初めの選び方と同じ（先月以前＝過去）。 --}}
              <td class="sx-diff" data-sync="{{ $row->id }}"
                  data-mode="{{ (string) $row->period < now()->format('Y-m') ? '過去' : 'これから' }}">
                <span class="sx-when">数えています…</span>
              </td>
              <td>
                @if ($row->needsAttention())
                  <span class="sx-need">
                    @if ($row->applied_at === null)
                      ⚠ まだ一度も反映していません
                    @else
                      ⚠ 反映したあとにシートが変わりました
                    @endif
                  </span>
                  @if ($row->changed_at)
                    <br><span class="sx-when">シートが変わったのは {{ $row->changed_at->format('n月j日 H:i') }}</span>
                  @endif
                @else
                  <span class="sx-done">✅ 反映済み（そのあとの変更はありません）</span>
                @endif
                @if ($row->applied_at)
                  <br><span class="sx-when">最後に反映したのは {{ $row->applied_at->format('n月j日 H:i') }}</span>
                @endif
              </td>
              <td><span class="sx-when">{{ $row->received_at ? $row->received_at->format('n月j日 H:i') : '—' }}</span></td>
              <td>
                <a class="btn {{ $row->needsAttention() ? 'primary' : '' }}"
                   href="/past-import?sync={{ $row->id }}">差分を見て取り込む</a>
              </td>
            </tr>
          @endforeach
        </tbody>
        @endforeach
      </table>

      <p class="sx-lead" style="margin:12px 2px 0;">
        ⚠ 「✅ 反映済み」でも、<b>ECS側で誰かが直していれば差分は出ます</b>。
        この印は「<b>届いた中身を反映したあと、シートが変わっていない</b>」という意味です。
      </p>
      <script>
        // 取り込み済みの月を隠す／出す（2026-10-28）。記録は消していないので、チェックを外せば出ます。
        (function () {
          var box = document.getElementById('sxHideDone');
          var count = document.getElementById('sxHideCount');
          function apply() {
            var on = box.checked, hidden = 0;
            document.querySelectorAll('tr[data-applied]').forEach(function (tr) {
              var h = on && tr.getAttribute('data-nodiff') === '1';
              tr.style.display = h ? 'none' : '';
              if (h) hidden++;
            });
            // 年の中の月が全部隠れたら、年の見出しも隠す
            document.querySelectorAll('tbody[data-year]').forEach(function (tb) {
              var months = tb.querySelectorAll('tr[data-applied]');
              var shown = Array.prototype.some.call(months, function (tr) { return tr.style.display !== 'none'; });
              tb.style.display = shown ? '' : 'none';
            });
            count.textContent = on && hidden ? '（' + hidden + ' 月を隠しています）' : '';
          }
          box.addEventListener('change', apply);
          // 年の見出しを押すと、その年の月を開いたり閉じたりする（2026-10-29 小沼さん）。
          document.querySelectorAll('tbody[data-year]').forEach(function (tb) {
            var btn = tb.querySelector('.sx-yeartoggle');
            btn.addEventListener('click', function () {
              var closed = tb.classList.toggle('sx-collapsed');
              btn.textContent = (closed ? '▶ ' : '▼ ') + tb.getAttribute('data-year') + '年';
              btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
            });
          });
          apply();
        })();
      </script>
    @endif
  </div>

</div>
@endsection
