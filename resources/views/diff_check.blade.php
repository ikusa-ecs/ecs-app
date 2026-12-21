@extends('layouts.app')
@section('title', '差分チェック')
@section('h1', '差分チェック（アサイン表とECS）')
@php($active = 'diff_check')

{{-- 差分チェック（2026-12-17 小沼さん「差分チェックのシートを見たほうがわかりよい」）。
     受信箱に届いたアサイン表とECSの違いを、スプレッドシートの差分タブと同じ並びで見て、チェックしたものをその場で取り込む。
     分け方（A〜F）の正本＝App\Support\SheetDiffCheck。下見と取込は既存の取込をそのまま通る。
     表は月ごとに少しずつ読む（一度に全部たのむとサーバーが重くなる＝受信箱の画面と同じ）。
     ⚠ フォームは下の「取り込む」1つだけ（入れ子にしない）。チェック欄はフォームの外にあり、押したときに JS が集めて送る。 --}}

@push('head')
<style>
  .dc-wrap { max-width: 1180px; }
  .dc-lead { font-size: 13px; color: var(--muted); line-height: 1.8; margin: 0 0 12px; }
  .dc-lead b { color: var(--ink); }
  .dc-card { background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; margin-bottom: 14px; }
  .dc-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
  .dc-when { font-size: 11.5px; color: var(--muted); }
  .dc-flash { border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-bottom: 12px; line-height: 1.8; border: 1px solid var(--line); }
  .dc-flash.ok { background: var(--ok-soft); }
  .dc-flash.warn { background: var(--warn-soft); }
  .dc-scroll { overflow-x: auto; }
  table.dc-table { width: 100%; border-collapse: collapse; font-size: 12.5px; min-width: 860px; }
  table.dc-table th, table.dc-table td { border: 1px solid var(--line); padding: 6px 8px; text-align: left; vertical-align: top; }
  table.dc-table th { background: var(--surface-2, #f6f1ea); font-size: 12px; white-space: nowrap; position: sticky; top: 0; }
  table.dc-table td.dc-chk { text-align: center; width: 64px; }
  table.dc-table td.dc-kind { white-space: nowrap; font-weight: 700; border-left-width: 5px; }
  table.dc-table td.dc-date { white-space: nowrap; }
  table.dc-table tr.dc-first td { border-top: 2px solid var(--line); }
  .dc-g-A { border-left-color: var(--ok, #16a34a) !important; }
  .dc-g-B { border-left-color: var(--warn, #d97706) !important; }
  .dc-g-C { border-left-color: var(--info-ink, #2c6ca0) !important; }
  .dc-g-D, .dc-g-F, .dc-g-E { border-left-color: var(--muted) !important; }
  .dc-note { display: block; font-size: 11px; color: var(--warn, #d97706); font-weight: 400; }
  .dc-note.dc-block { color: var(--danger, #dc2626); font-weight: 700; }
  .dc-empty { font-size: 13px; color: var(--muted); padding: 10px 2px; }
  .dc-foot { position: sticky; bottom: 0; background: var(--panel); border-top: 1px solid var(--line); padding: 10px 0 4px; margin-top: 10px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
</style>
@endpush

@section('content')
<div class="dc-wrap">
  <p class="dc-lead">
    受信箱に届いた<b>アサイン表</b>と<b>ECS</b>の違いを、区分ごとに並べています（スプレッドシートの差分タブと同じ並び）。<br>
    <b>取り込みたい行にチェック</b>を入れて、いちばん下の「チェックしたものを取り込む」を押すとECSに入ります。取り込んだ行は、次に開いたときには消えます。<br>
    A＝そのまま入れてよさそう（チェックしたときだけ入る。ECSのほうが正しいこともあるので、見てから）／B＝人が見る／C＝ECSにまだ無い／D＝日程が読めない（表を直す）／F＝ECSが正の日なので取り込めない／🔕＝前回も外した。
  </p>

  {{-- 拠点の切替。受け取ったシートは拠点ごとに別物＝混ぜると取り違えるので「全拠点」は出さない。 --}}
  @include('partials.office_switch', ['osNoAll' => true, 'osActive' => $office,
    'osNoAllNote' => '受け取ったシートは拠点ごとに別物です。取り違えないように1拠点ずつ表示します'])

  @if (session('diff_done'))
    <div class="dc-flash ok">
      <b>取り込みました。</b><br>
      @foreach (session('diff_done') as $line)
        {!! nl2br(e($line)) !!}<br>
      @endforeach
    </div>
  @endif
  @if (session('diff_errors'))
    <div class="dc-flash warn">
      @foreach (session('diff_errors') as $line)
        {{ $line }}<br>
      @endforeach
    </div>
  @endif

  <div class="dc-card">
    <div class="dc-bar">
      <div>
        <b>最終受信（{{ $office }}）：</b>{{ $latest['label'] !== '' ? $latest['label'] : 'まだ届いていません' }}
      </div>
      @if ($gasReady)
        <button type="button" class="btn primary" id="dcRefresh">🔄 表から読み直す</button>
      @else
        <button type="button" class="btn" disabled title="共通設定で登録してください">🔄 表から読み直す</button>
        <span class="dc-when">{{ $office }}のアサイン表GASのURLが未登録です。<a href="/settings">共通設定</a>で登録してください。</span>
      @endif
      <a class="btn" href="/sheet-inbox?office={{ urlencode($office) }}">📥 受信箱</a>
      @if ($withPast)
        <a class="btn" href="/diff-check?office={{ urlencode($office) }}">これからの月だけにする</a>
      @else
        <a class="btn" href="/diff-check?office={{ urlencode($office) }}&amp;past=1">過去の月も見る</a>
      @endif
    </div>
    <div class="dc-when" id="dcRefreshMsg" style="margin-top:6px;"></div>
    @if ($months !== [])
      <div class="dc-when" style="margin-top:6px; line-height:1.8;">
        月ごとの最終受信：
        @foreach ($months as $m)
          <span style="white-space:nowrap;">{{ $m['period'] }}（{{ $m['received'] !== '' ? $m['received'] : '—' }}）</span>@if (! $loop->last) ・ @endif
        @endforeach
      </div>
    @endif
  </div>

  <div class="dc-card">
    @if ($months === [])
      <p class="dc-empty">この拠点（{{ $office }}）の受信箱に、見る月がありません。{{ $withPast ? '' : '過去の月は「過去の月も見る」で出ます。' }}</p>
    @else
      <div class="dc-when" id="dcProgress">読み込んでいます…（0 / {{ count($months) }} か月）</div>
      <div class="dc-scroll">
        <table class="dc-table">
          <thead>
            <tr>
              <th>区分</th><th>日付</th><th>案件</th><th>項目</th><th>変わった内容</th><th>取り込む</th><th>案件まるごと</th>
            </tr>
          </thead>
          <tbody id="dcBody"></tbody>
        </table>
      </div>
      <p class="dc-empty" id="dcNone" style="display:none;">差分はありません。</p>

      <form method="POST" action="/diff-check/import" id="dcForm" class="dc-foot">
        @csrf
        <input type="hidden" name="office" value="{{ $office }}">
        <input type="hidden" name="past" value="{{ $withPast ? '1' : '' }}">
        <input type="hidden" name="picks" id="dcPicks" value="">
        <button type="submit" class="btn primary" id="dcSubmit">チェックしたものを取り込む</button>
        <span class="dc-when" id="dcCount">チェック 0 件</span>
      </form>
    @endif
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  var months = @json($months);
  var office = @json($office);
  var token = @json(csrf_token());
  var latest = @json($latest);
  var groupLabels = @json(\App\Support\SheetDiffCheck::GROUP_LABELS);
  var order = ['A', 'B', 'C', 'D', 'F'];
  var stamps = {};
  var items = [];

  // ── 表から読み直す（GASに「いま送って」と頼む → 届いたら自動で読み直す） ──
  var refreshBtn = document.getElementById('dcRefresh');
  var refreshMsg = document.getElementById('dcRefreshMsg');
  if (refreshBtn) {
    refreshBtn.addEventListener('click', function () {
      refreshBtn.disabled = true;
      refreshMsg.textContent = '送っています…（表がECSに届くまで少しかかります。最大3分）';
      var fd = new FormData();
      fd.append('office', office);
      fetch('/diff-check/refresh', {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.ok) {
            refreshMsg.textContent = (d && d.message) || '頼めませんでした。';
            refreshBtn.disabled = false;
            return;
          }
          waitForArrival(Math.max(d.since || 0, latest.ts || 0));
        })
        .catch(function () { refreshMsg.textContent = '頼めませんでした（通信エラー）。'; refreshBtn.disabled = false; });
    });
  }

  // 届いたかを数秒おきに見る。いくつかの月が順に届くので、新しく届いたあと10秒ほど増えなくなったら読み直す。
  function waitForArrival(since) {
    var started = Date.now();
    var seen = 0, quiet = 0;
    var timer = setInterval(function () {
      if (Date.now() - started > 180000) {
        clearInterval(timer);
        refreshMsg.textContent = 'まだ届いていません。少し待ってから、このページを再読み込みしてください。';
        refreshBtn.disabled = false;
        return;
      }
      fetch('/diff-check/status?office=' + encodeURIComponent(office), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          var ts = (d && d.latest && d.latest.ts) || 0;
          if (ts <= since) return;
          if (ts !== seen) { seen = ts; quiet = 0; refreshMsg.textContent = '届きはじめました（' + d.latest.label + '）…'; return; }
          quiet++;
          if (quiet >= 2) { clearInterval(timer); location.reload(); }
        })
        .catch(function () {});
    }, 5000);
  }

  // ── 表を月ごとに読む ──
  var body = document.getElementById('dcBody');
  if (!body) return;
  var progress = document.getElementById('dcProgress');
  var queue = months.slice();
  var loaded = 0, failed = [];

  function nextMonth() {
    var m = queue.shift();
    if (!m) { finish(); return; }
    fetch('/diff-check/month?office=' + encodeURIComponent(office) + '&sync=' + m.id, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { failed.push(m.period + '（' + ((d && d.message) || '読めませんでした') + '）'); return; }
        stamps[m.id] = d.stamp;
        items = items.concat(d.items || []);
      })
      .catch(function () { failed.push(m.period + '（通信エラー）'); })
      .then(function () {
        loaded++;
        progress.textContent = '読み込んでいます…（' + loaded + ' / ' + months.length + ' か月）';
        render();
        nextMonth();
      });
  }

  function finish() {
    progress.textContent = '読み込み終わりました（' + months.length + ' か月）'
      + (failed.length ? '。読めなかった月：' + failed.join('、') : '');
    document.getElementById('dcNone').style.display = items.length ? 'none' : '';
  }

  function td(text, cls) {
    var el = document.createElement('td');
    if (cls) el.className = cls;
    if (text !== undefined && text !== null) el.textContent = text;
    return el;
  }
  // locked＝「⚠ 別の案件かも」の行（IDが別の案件を指す・似た案件がECSにある）。チェックできない＝取り込めない（12/18 小沼さん）。
  function box(attrs, checked, locked) {
    var c = document.createElement('input');
    c.type = 'checkbox';
    Object.keys(attrs).forEach(function (k) { c.setAttribute(k, attrs[k]); });
    c.checked = locked ? false : !!checked;
    if (locked) { c.disabled = true; c.title = '別の案件かもしれないので取り込めません。アサイン表の日付・案件名を直してください'; }
    c.addEventListener('change', count);
    return c;
  }
  function isLocked(it) { return !!(it.block && it.block.length); }
  function nameCell(it) {
    var el = td(it.name);
    // ECSが正の日の「空欄だけ埋める」案件（2026-12-21 小沼さん）。ECSにある値は変えない・人は足すだけ。
    if (it.ecsFill) { var f = document.createElement('span'); f.className = 'dc-note'; f.textContent = 'ECSが正：空欄だけ埋める（ECSの値は変えない・人は足すだけ）'; el.appendChild(f); }
    // 今日〜ECSが正の前の日（2026-12-21 小沼さん）。案件の欄は入る・スタッフは表からは入れない。
    if (it.staffOnly && !it.ecsFill) { var so = document.createElement('span'); so.className = 'dc-note'; so.textContent = 'スタッフはECSが正（表からは入れない）'; el.appendChild(so); }
    if (it.bell) { var b = document.createElement('span'); b.className = 'dc-note'; b.textContent = '🔔 前に外したあと変わった'; el.appendChild(b); }
    if (it.block && it.block.length) { var k = document.createElement('span'); k.className = 'dc-note dc-block'; k.textContent = '⚠ 別の案件かも（取り込めません）：' + it.block.join('・') + '。アサイン表の日付・案件名を直すと、次から正しく出ます'; el.appendChild(k); }
    if (it.doubt && it.doubt.length) { var n = document.createElement('span'); n.className = 'dc-note'; n.textContent = '⚠ ' + it.doubt.join('・'); el.appendChild(n); }
    return el;
  }

  // 前に付けたチェックを、表を描き直しても残す（月が読み終わるたびに描き直すため）。
  function keepChecks() {
    var on = {};
    body.querySelectorAll('input[type=checkbox]').forEach(function (c) {
      on[c.getAttribute('data-k')] = c.checked;
    });
    return on;
  }

  function render() {
    var was = keepChecks();
    body.innerHTML = '';
    var byDate = function (a, b) { return a.date < b.date ? -1 : (a.date > b.date ? 1 : 0); };
    order.forEach(function (g) {
      items.filter(function (it) { return it.group === g; }).sort(byDate).forEach(function (it) {
        var key = it.sync + ':' + it.index;
        var kindCls = 'dc-kind dc-g-' + g;
        if (g === 'A') {
          var tr = document.createElement('tr');
          tr.className = 'dc-first';
          tr.appendChild(td(groupLabels.A, kindCls));
          tr.appendChild(td(it.date, 'dc-date'));
          tr.appendChild(nameCell(it));
          tr.appendChild(td('（チェックするとまるごと入る）'));
          tr.appendChild(td(it.lines.map(function (l) { return l.label + (l.text ? ' ' + l.text : ''); }).join(' ／ ')));
          tr.appendChild(td('', 'dc-chk'));
          var c1 = td('', 'dc-chk');
          var k1 = key + ':all';
          c1.appendChild(box({ 'data-k': k1, 'data-key': key, 'data-all': '1' }, k1 in was ? was[k1] : false, isLocked(it)));   // 12/18 小沼さん：Aもはじめはチェックしない（ECSのほうが正しいこと＝人数など がある）
          tr.appendChild(c1);
          body.appendChild(tr);
          return;
        }
        if (g === 'B' || g === 'C') {
          it.lines.forEach(function (l, i) {
            var tr = document.createElement('tr');
            if (i === 0) tr.className = 'dc-first';
            tr.appendChild(td(i === 0 ? groupLabels[g] : '', kindCls));
            tr.appendChild(td(it.date, 'dc-date'));
            tr.appendChild(i === 0 ? nameCell(it) : td(it.name));
            tr.appendChild(td(l.label));
            tr.appendChild(td(l.text));
            var c = td('', 'dc-chk');
            var kf = key + ':f:' + l.label;
            c.appendChild(box({ 'data-k': kf, 'data-key': key, 'data-field': l.label }, !!was[kf], isLocked(it)));
            tr.appendChild(c);
            var ca = td('', 'dc-chk');
            if (i === 0) {
              var ka = key + ':all';
              ca.appendChild(box({ 'data-k': ka, 'data-key': key, 'data-all': '1' }, !!was[ka], isLocked(it)));
            }
            tr.appendChild(ca);
            body.appendChild(tr);
          });
          return;
        }
        // D・F はチェック欄なし（取り込めない）
        var tr2 = document.createElement('tr');
        tr2.className = 'dc-first';
        tr2.appendChild(td(groupLabels[g], kindCls));
        tr2.appendChild(td(it.date || it.period, 'dc-date'));
        tr2.appendChild(td(it.name));
        tr2.appendChild(td(''));
        tr2.appendChild(td(g === 'F'
          ? 'ECSが正の日なので取り込みません。セールスにマイページから登録してもらう'
          : (it.errors || []).join(' ／ ')));
        tr2.appendChild(td('', 'dc-chk'));
        tr2.appendChild(td('', 'dc-chk'));
        body.appendChild(tr2);
      });
    });
    // 🔕 前回も外した案件は、いちばん下に1行だけ（件数と案件名）。
    var muted = items.filter(function (it) { return it.group === 'E'; }).sort(byDate);
    if (muted.length) {
      var tr3 = document.createElement('tr');
      tr3.className = 'dc-first';
      tr3.appendChild(td(groupLabels.E, 'dc-kind dc-g-E'));
      tr3.appendChild(td(''));
      tr3.appendChild(td(muted.length + '件（中身が変わったら、またBに出ます）'));
      tr3.appendChild(td(''));
      tr3.appendChild(td(muted.map(function (it) { return it.date + ' ' + it.name; }).join(' ／ ')));
      tr3.appendChild(td('', 'dc-chk'));
      tr3.appendChild(td('', 'dc-chk'));
      body.appendChild(tr3);
    }
    count();
  }

  // チェックを案件ごとにまとめる（まるごと／項目だけ）。
  function collect() {
    var picks = {};
    body.querySelectorAll('input[type=checkbox]').forEach(function (c) {
      if (!c.checked) return;
      var key = c.getAttribute('data-key');
      var it = null;
      for (var i = 0; i < items.length; i++) {
        if (items[i].sync + ':' + items[i].index === key) { it = items[i]; break; }
      }
      if (!it) return;
      var p = picks[key] || (picks[key] = { sync: it.sync, index: it.index, date: it.date, name: it.name, stamp: stamps[it.sync] || '', all: false, fields: [] });
      if (c.getAttribute('data-all')) p.all = true;
      else if (c.getAttribute('data-field')) p.fields.push(c.getAttribute('data-field'));
    });
    return Object.keys(picks).map(function (k) { return picks[k]; });
  }

  function count() {
    var n = collect().length;
    var el = document.getElementById('dcCount');
    if (el) el.textContent = 'チェック ' + n + ' 件の案件';
  }

  document.getElementById('dcForm').addEventListener('submit', function (e) {
    if (queue.length || loaded < months.length) {
      e.preventDefault();
      alert('まだ表を読み込んでいます。読み込み終わってから押してください。');
      return;
    }
    var picks = collect();
    if (!picks.length) {
      e.preventDefault();
      alert('チェックが1つもありません。');
      return;
    }
    if (!confirm(picks.length + ' 件の案件をECSに取り込みます。ECSの案件が書き換わります。よろしいですか？')) {
      e.preventDefault();
      return;
    }
    document.getElementById('dcPicks').value = JSON.stringify(picks);
    document.getElementById('dcSubmit').disabled = true;
  });

  nextMonth();
})();
</script>
@endpush
