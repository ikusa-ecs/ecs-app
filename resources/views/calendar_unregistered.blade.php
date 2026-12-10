@extends('layouts.app')
@section('title', 'カレンダー未登録の案件')
@section('h1', 'カレンダー未登録の案件')
@php($active = 'calendar_unregistered')

@push('head')
<style>
  .cu-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 14px; }
  .cu-wrap { overflow-x: auto; }
  table.cu { width: 100%; border-collapse: collapse; font-size: 13px; background: var(--panel, #fff); }
  table.cu th, table.cu td { padding: 7px 9px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
  html[data-theme="dark"] table.cu th { background: var(--surface-2); }
  table.cu th { background: var(--th-bg, #faf7f1); font-weight: 600; color: var(--muted); font-size: 11.5px; white-space: nowrap; }
  table.cu td.nw { white-space: nowrap; }
  .cu-title { font-size: 11.5px; color: var(--muted); }
  .cu-empty { background: var(--panel, #fff); border: 1px dashed var(--line); border-radius: 10px; padding: 20px; font-size: 13px; color: var(--muted); line-height: 1.9; }
  .cu-hand-bg { position: fixed; inset: 0; background: rgba(0,0,0,.35); z-index: 1000; display: none; align-items: flex-start; justify-content: center; padding: 40px 16px; overflow-y: auto; }
  .cu-hand-bg.open { display: flex; }
  .cu-hand-box { background: var(--panel, #fff); color: var(--ink, #222); border-radius: 12px; padding: 16px 18px; width: 100%; max-width: 620px; font-size: 13px; line-height: 1.7; }
  .cu-hand-box h3 { margin: 0 0 8px; font-size: 15px; }
  .cu-slot { border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; margin: 8px 0; }
  .cu-slot label { display: block; cursor: pointer; padding: 2px 0; }
  .cu-match { font-size: 11px; font-weight: 800; color: #2f7a3a; }
  .cu-warn { background: var(--panel, #fff); border: 1px solid var(--line); border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
</style>
@endpush

@section('content')
  @include('partials.calendar_tabs', ['cuTab' => 'unregistered'])
  <p class="cu-intro">
    <b>拠点のイベントカレンダーに、まだ入れていない案件</b>を開催日の早い順に並べています（今日から先・キャンセルと下書きは出しません）。<br>
    対象は、<a href="/settings">設定</a>でイベントカレンダーを決めてある拠点（いまは <b>{{ implode('・', $targets) ?: 'なし' }}</b>）の、<b>その拠点で受けた案件</b>です。<br>
    「📅 カレンダーに登録」を押すと、<b>あなたの名義で代わりに登録</b>できます（ふだんは営業担当がマイページから入れます）。登録した案件はこの一覧から消えます。
    @if ($officeScope)
      <br>※ いまは <b>{{ $officeScope }}</b> の案件だけを出しています。
    @endif
  </p>

  @include('partials.office_switch')

  @if (! $gcal['configured'])
    <div class="cu-warn">Googleカレンダーとの連携は<b>準備中</b>です（管理者の設定待ち）。それまでは登録できません。</div>
  @elseif (! $gcal['linked'])
    <div class="cu-warn">登録するには、先に<a href="/google-calendar/connect?back=/calendar-unregistered"><b>🔗 Googleカレンダーと連携</b></a>してください（はじめに1回だけ・連携が済むとこの画面に戻ります）。</div>
  @endif

  {{-- まとめてつなぐ（2026-12-01 小沼さん）。ほとんどの案件はすでに手でカレンダーに予定があるので、
       「その日の登録先カレンダーに、同じ企業名の予定がちょうど1件」の案件だけまとめてつなぐ。中身は書き換えない。 --}}
  @if ($gcal['configured'] && $gcal['linked'])
    <div class="cu-warn">
      <button type="button" class="pcal-btn" id="cuLinkAll" onclick="cuLinkAll(0)">🔗 まとめてつなぐ</button>
      <span class="pcal-note">その日のカレンダーに<b>同じ企業名の予定がちょうど1件</b>ある案件だけ、その予定につなぎます（予定の中身は書き換えません・新しく作りません）。
        見つからない・2件以上ある案件はそのまま残るので、1件ずつ「📅 カレンダーに登録」で確かめてください。
        ARENAの案件は、作る予定（ARENA終日・ARENA時刻つき・拠点の終日コピー）が<b>全部1件ずつ</b>決まるときだけつなぎます。1回に{{ $linkAllLimit }}件まで見ます。</span>
      <div id="cuLinkMsg" style="margin-top:8px; line-height:1.7;"></div>
    </div>
  @endif

  @if ($rows->isEmpty())
    <div class="cu-empty">カレンダー未登録の案件はありません。</div>
  @else
    <div class="cu-wrap">
      <table class="cu">
        <thead>
          <tr><th>開催日</th><th>拠点</th><th>案件</th><th>確度</th><th>営業担当</th><th>カレンダーの題名</th><th>登録</th></tr>
        </thead>
        <tbody>
          @foreach ($rows as $r)
            <tr>
              <td class="nw">{{ $r['day'] }}</td>
              <td class="nw">{{ $r['office'] }}</td>
              <td><a href="/project-form?project={{ urlencode($r['id']) }}"><b>{{ $r['content'] }}</b></a><br><span class="cu-title">{{ \App\Support\ClientName::withSama($r['client']) }}</span></td>
              <td class="nw">{{ $r['yomi'] }}</td>
              <td class="nw">{{ $r['sales'] }}</td>
              <td class="cu-title">{{ $r['title'] }}</td>
              <td class="nw"><span class="cu-cal" data-id="{{ $r['id'] }}"></span>
                {{-- 手で作った連日の予定など、ECSが探せない予定を人が見て印を付ける（2026-12-01）。Googleは呼ばない＝未連携でも押せる。 --}}
                <br><button type="button" class="pcal-btn cu-mark" data-id="{{ $r['id'] }}" style="margin-top:4px;" title="カレンダーにもう予定があることを確かめた案件に、印を付けます（Googleには何もしません）">✔ 登録済みにする</button>
                {{-- 🔗 手でつなぐ（2026-12-01）：その日の予定を候補に出して、人が選んでつなぐ。Googleを読むので連携ずみの人だけ。 --}}
                @if ($gcal['configured'] && $gcal['linked'])
                  <br><button type="button" class="pcal-btn cu-hand" data-id="{{ $r['id'] }}" data-name="{{ $r['day'] }} {{ $r['content'] }}" style="margin-top:4px;" title="その日のカレンダーの予定から選んでつなぎます（予定の中身は書き換えません）">🔗 手でつなぐ</button>
                @endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif

  {{-- 🔗 手でつなぐ の選ぶ窓（1つだけ置いて、押した行の中身を入れる） --}}
  <div class="cu-hand-bg" id="cuHandBg">
    <div class="cu-hand-box">
      <h3>🔗 手でつなぐ：<span id="cuHandName"></span></h3>
      <div class="pcal-note">開催日のカレンダーの予定です（連日の終日予定も、その日にかかれば出ます）。つなぐ予定にチェックを付けてください（<b>1つの枠にいくつでも</b>付けられます）。
        <b>予定の中身は書き換えません。</b>ARENAは枠ごとに選べます（空の枠があってもよい・全部で1つ以上）。</div>
      <div id="cuHandBody">読んでいます…</div>
      <div style="margin-top:10px; text-align:right;">
        <button type="button" class="pcal-btn" id="cuHandCancel">やめる</button>
        <button type="button" class="pcal-btn" id="cuHandOk" disabled>この予定とつなぐ</button>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  window.ECS_CSRF = '{{ csrf_token() }}';
  window.ECS_GCAL = @json($gcal);
  window.ECS_CAL_STATES = @json((object) $rows->mapWithKeys(fn ($r) => [$r['id'] => $r['state']])->all());
  window.CU_OFFICE = @json($officeParam);
</script>
@include('partials.project_calendar_js')
<script>
  // 行ごとにボタンを入れる。⚠ 1件で失敗しても、ほかの行は止めない。
  document.querySelectorAll('.cu-cal').forEach(function (el) {
    try {
      el.innerHTML = window.ECSCal.cell(el.getAttribute('data-id'));
    } catch (e) {
      el.textContent = '';
    }
  });

  // ===== ✔ 登録済みにする（2026-12-01 小沼さん）=====
  // Googleには何もしない。押したら行を消す（登録済みのタブに移る）。⚠ 1件ずつ守る。
  document.querySelectorAll('.cu-mark').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        var id = btn.getAttribute('data-id');
        if (!confirm('この案件は、カレンダーに予定がもうあることを確かめましたか？' + String.fromCharCode(10) + '「登録済み」の印を付けます（Googleには何もしません・「登録済み」のタブで戻せます）。')) return;
        btn.disabled = true;
        fetch('/calendar-unregistered/' + encodeURIComponent(id) + '/mark', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json' }
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok || !res.j || !res.j.ok) throw new Error((res.j && res.j.message) || '印を付けられませんでした');
            var tr = btn.closest('tr');
            if (tr) tr.parentNode.removeChild(tr);
          })
          .catch(function (e) { btn.disabled = false; alert('⚠ ' + (e && e.message ? e.message : '印を付けられませんでした')); });
      } catch (e) {
        btn.disabled = false;
      }
    });
  });

  // ===== 🔗 手でつなぐ（2026-12-01 小沼さん）=====
  // 候補を読んで窓に出す → 枠ごとにチェック（いくつでも・12/3「アリーナは複数必要」）→ 確定で保存。⚠ 1件ずつ守る（失敗しても画面は止めない）。
  var cuHand = { id: '', btn: null };
  function cuHandClose() {
    try { document.getElementById('cuHandBg').classList.remove('open'); } catch (e) { /* 閉じられなくても続ける */ }
  }
  function cuHandPicks() {
    var picks = {};
    var n = 0;
    document.querySelectorAll('#cuHandBody input[type=checkbox]:checked').forEach(function (r) {
      try {
        var k = r.getAttribute('data-kind');
        if (!r.value) return;
        (picks[k] = picks[k] || []).push(r.value);   // 枠ごとに、選んだ予定IDを並べる
        n++;
      } catch (e) { /* 1つ読めなくても続ける */ }
    });
    return { picks: picks, n: n };
  }
  function cuHandRender(slots) {
    var h = '';
    Object.keys(slots || {}).forEach(function (kind) {
      try {
        var s = slots[kind] || {};
        h += '<div class="cu-slot"><b>' + cuEsc(s.label) + '</b>';
        if (s.error) h += '<div class="pcal-note">⚠ このカレンダーを読めませんでした（編集できる権限があるか確かめてください）</div>';
        (s.events || []).forEach(function (ev) {
          try {
            h += '<label><input type="checkbox" data-kind="' + cuEsc(kind) + '" value="' + cuEsc(ev.id) + '"> '
              + cuEsc(ev.when) + '　' + cuEsc(ev.summary || '（題名なし）')
              + (ev.match ? ' <span class="cu-match">同じ企業名</span>' : '')
              + (ev.office ? ' <span class="cu-match">' + cuEsc(ev.office) + 'のカレンダー（巻き取り先）</span>' : '') + '</label>';
          } catch (e) { /* 1件出せなくても続ける */ }
        });
        if (!(s.events || []).length && !s.error && !(s.hidden || []).length) h += '<div class="pcal-note">この日の予定は見つかりませんでした。</div>';
        // ほかの案件にもうつながっている予定（選べない）＝なぜ出ないかが分かるように見せる（12/3）
        (s.hidden || []).forEach(function (hd) {
          try {
            h += '<div class="pcal-note">🔒 ' + cuEsc(hd.when) + '　' + cuEsc(hd.summary || '（題名なし）')
              + ' … <b>' + cuEsc(hd.owner) + '</b> につながっているので選べません</div>';
          } catch (e) { /* 1件出せなくても続ける */ }
        });
        h += '</div>';
      } catch (e) { /* 1つの枠が壊れても続ける */ }
    });
    var body = document.getElementById('cuHandBody');
    body.innerHTML = h || '候補がありません。';
    body.querySelectorAll('input[type=checkbox]').forEach(function (r) {
      r.addEventListener('change', function () {
        try { document.getElementById('cuHandOk').disabled = cuHandPicks().n === 0; } catch (e) { /* 何もしない */ }
      });
    });
  }
  document.querySelectorAll('.cu-hand').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        cuHand.id = btn.getAttribute('data-id');
        cuHand.btn = btn;
        document.getElementById('cuHandName').textContent = btn.getAttribute('data-name') || '';
        document.getElementById('cuHandBody').textContent = 'カレンダーを読んでいます…';
        document.getElementById('cuHandOk').disabled = true;
        document.getElementById('cuHandBg').classList.add('open');
        fetch('/calendar-unregistered/' + encodeURIComponent(cuHand.id) + '/candidates', { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            var j = res.j || {};
            if (!res.ok || !j.ok) {
              if (j.needLink && window.ECSCal) { window.ECSCal.needLink(); }
              throw new Error(j.message || '候補を読めませんでした');
            }
            cuHandRender(j.slots);
          })
          .catch(function (e) {
            document.getElementById('cuHandBody').textContent = '⚠ ' + (e && e.message ? e.message : '候補を読めませんでした');
          });
      } catch (e) {
        alert('⚠ 開けませんでした');
      }
    });
  });
  try {
    document.getElementById('cuHandCancel').addEventListener('click', cuHandClose);
    document.getElementById('cuHandOk').addEventListener('click', function () {
      var ok = this;
      try {
        var p = cuHandPicks();
        if (p.n === 0) { alert('つなぐ予定を1つ以上選んでください'); return; }
        ok.disabled = true;
        fetch('/calendar-unregistered/' + encodeURIComponent(cuHand.id) + '/link', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/json' },
          body: JSON.stringify({ picks: p.picks })
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok || !res.j || !res.j.ok) throw new Error((res.j && res.j.message) || 'つなげませんでした');
            cuHandClose();
            var tr = cuHand.btn ? cuHand.btn.closest('tr') : null;
            if (tr) tr.parentNode.removeChild(tr);   // つないだ案件は「登録済み」のタブへ
          })
          .catch(function (e) { ok.disabled = false; alert('⚠ ' + (e && e.message ? e.message : 'つなげませんでした')); });
      } catch (e) {
        ok.disabled = false;
      }
    });
  } catch (e) { /* 窓が無い（一覧が空など）ときは何もしない */ }

  // ===== 🔗 まとめてつなぐ（2026-12-01 小沼さん）=====
  // 終わったら一覧を読み直す（つないだ案件は消える）。結果は読み直したあとも見えるよう、この画面のあいだだけ覚えておく。
  var CU_KEY = 'ecs_cu_linkall:' + (window.CU_OFFICE || '');
  function cuEsc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function cuNames(list) {
    try {
      return (list || []).length ? '（' + list.slice(0, 15).map(cuEsc).join('／') + (list.length > 15 ? ' ほか' : '') + '）' : '';
    } catch (e) {
      return '';
    }
  }
  function cuShow(j) {
    var box = document.getElementById('cuLinkMsg');
    if (!box || !j) return;
    var h = '✅ つないだ <b>' + (j.linked || []).length + '件</b>'
      + '／見つからない <b>' + (j.none || []).length + '件</b>'
      + '／候補が複数 <b>' + (j.multi || []).length + '件</b>' + cuNames(j.multi);
    if ((j.failed || []).length) h += '<br>⚠ つなげなかった <b>' + j.failed.length + '件</b>' + cuNames(j.failed);
    if (j.rest > 0) {
      h += '<br>まだ <b>' + j.rest + '件</b> 見ていません。 <button type="button" class="pcal-btn" onclick="cuLinkAll(' + Number(j.nextOffset || 0) + ')">🔗 続きをつなぐ</button>';
    }
    box.innerHTML = h;
  }
  function cuLinkAll(offset) {
    var btn = document.getElementById('cuLinkAll');
    var box = document.getElementById('cuLinkMsg');
    if (btn) btn.disabled = true;
    if (box) box.textContent = 'カレンダーを読んでいます…（件数が多いと少しかかります）';
    fetch('/calendar-unregistered/link-all', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ office: window.CU_OFFICE || '', offset: offset || 0 })
    })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        var j = res.j || {};
        if (!res.ok || !j.ok) {
          if (j.needLink && window.ECSCal) { window.ECSCal.needLink(); }
          throw new Error(j.message || 'つなげませんでした');
        }
        try { sessionStorage.setItem(CU_KEY, JSON.stringify(j)); } catch (e) { /* 覚えられなくても読み直しはする */ }
        cuShow(j);
        if ((j.linked || []).length) { location.reload(); }   // つないだ案件を一覧から消す
        else if (btn) { btn.disabled = false; }
      })
      .catch(function (e) {
        if (btn) btn.disabled = false;
        if (box) box.textContent = '⚠ ' + (e && e.message ? e.message : 'つなげませんでした');
      });
  }
  // 読み直したあと：前回の結果を出す（1回出したら忘れる）。
  try {
    var cuSaved = sessionStorage.getItem(CU_KEY);
    if (cuSaved) { sessionStorage.removeItem(CU_KEY); cuShow(JSON.parse(cuSaved)); }
  } catch (e) { /* 出せなくても画面は動かす */ }
</script>
@endpush
