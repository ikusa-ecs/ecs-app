@extends('layouts.app')
@section('title', '経験回数')
@section('h1', '経験回数（誰が・何を・何回）')
@php($active = 'experience')

@push('head')
@verbatim
<style>
    /* ===== 経験回数 専用スタイル ===== */
    .ex-tabs { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
    .ex-tab {
      padding: 9px 18px; border: 1px solid var(--line); border-radius: 999px;
      background: #fff; cursor: pointer; font-size: 14px; color: #6b5544; font-weight: 600;
    }
    .ex-tab.active { background: var(--brand-fill); border-color: var(--brand-dark); color: #fff; }
    .ex-pane { display: none; }
    .ex-pane.show { display: block; }

    .ex-card { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 18px; margin-bottom: 16px; }
    .ex-card h3 { margin: 0 0 4px; font-size: 15px; }
    .ex-card .sub { font-size: 12px; color: var(--muted); margin: 0 0 14px; line-height: 1.7; }

    /* 絞り込みの行 */
    .ex-filters { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
    .ex-filters select, .ex-filters input[type=search] {
      padding: 7px 9px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 13px; font-family: inherit;
    }
    .ex-filters input[type=search] { min-width: 180px; }
    .ex-filters label { font-size: 12.5px; color: #5a4a38; display: inline-flex; align-items: center; gap: 5px; }
    .ex-hint { font-size: 12px; color: var(--muted); }

    /* 表 */
    .ex-wrap { overflow-x: auto; }
    table.ex-tbl { border-collapse: collapse; font-size: 13px; width: 100%; min-width: 720px; }
    table.ex-tbl th, table.ex-tbl td { border-bottom: 1px solid var(--line); padding: 7px 8px; text-align: left; vertical-align: top; }
    table.ex-tbl thead th { background: #f3ece2; color: #5a4a38; font-weight: 700; white-space: nowrap; border-bottom: 1px solid #e2d6c3; }
    table.ex-tbl thead th.sortable { cursor: pointer; }
    table.ex-tbl thead th.sortable:hover { background: #ece2d3; }
    table.ex-tbl td.num, table.ex-tbl th.num { text-align: right; white-space: nowrap; }
    table.ex-tbl tbody tr.person { cursor: pointer; }
    table.ex-tbl tbody tr.person:hover { background: #fbf7f1; }
    table.ex-tbl tbody tr.zero td { color: #b3a795; }
    .ex-rank { color: #8a7a66; font-size: 12px; width: 34px; }
    .ex-name { font-weight: 700; }
    .ex-sub { color: #8a7a66; font-size: 11.5px; }
    .ex-badge {
      display: inline-block; margin: 0 5px 3px 0; padding: 1px 7px; border-radius: 999px;
      font-size: 11.5px; background: #f3ece2; color: #6b5544; border: 1px solid #e2d6c3; white-space: nowrap;
    }
    .ex-badge.gone { background: #f0efee; color: #9a9186; }
    .ex-chip {
      display: inline-block; margin: 0 5px 3px 0; padding: 1px 7px; border-radius: 4px;
      font-size: 11.5px; background: #eef5fd; color: #1d4e89; border: 1px solid #cfe0f5; white-space: nowrap;
    }
    /* 開いた詳細 */
    tr.detail td { background: #fbf8f3; padding: 12px 14px; }
    table.ex-inner { border-collapse: collapse; font-size: 12px; }
    table.ex-inner td { border-bottom: 1px solid #efe8dd; padding: 3px 10px 3px 0; }
    table.ex-inner td.num { text-align: right; white-space: nowrap; font-weight: 700; }
    table.ex-inner td.muted2 { color: #8a7a66; white-space: nowrap; }

    /* 表で見る（コンテンツ×人・2026-12-04 小沼さん）。見出しと左端のコンテンツ名はスクロールしても残す。 */
    .ex-mx-wrap { overflow: auto; max-height: 75vh; }
    table.ex-mx { border-collapse: collapse; font-size: 12px; }
    table.ex-mx th, table.ex-mx td { border-bottom: 1px solid var(--line); padding: 4px 6px; white-space: nowrap; }
    table.ex-mx th { position: sticky; top: 0; z-index: 2; background: var(--panel); box-shadow: 0 1px 0 var(--line); font-size: 11.5px; }
    table.ex-mx td.nm, table.ex-mx th.nm { position: sticky; left: 0; z-index: 1; background: var(--panel); text-align: left; }
    table.ex-mx th.nm { z-index: 3; }
    table.ex-mx td.c { text-align: center; }
    table.ex-mx td.c b { background: var(--ok-soft); color: var(--ink); border-radius: 3px; padding: 0 4px; }
    table.ex-mx td.c .d { background: var(--brand-fill); color: #fff; font-weight: 700; border-radius: 3px; padding: 0 4px; margin-left: 2px; }
    .ex-empty { padding: 26px 10px; text-align: center; color: var(--muted); font-size: 13px; line-height: 1.8; }
    .ex-dl { font-size: 12.5px; }
    .ex-dl a { color: #6b5544; }

    @media (max-width: 720px) {
      .ex-filters select, .ex-filters input[type=search] { flex: 1 1 46%; min-width: 0; }
      table.ex-tbl { min-width: 620px; }
    }

    /* ===== 黒ベース（ダークモード）のときの読みやすさ調整 =====
       白い面・生成りの見出し・茶色の文字を、暗い面＋明るい文字に置き換える。
       青いチップ（コンテンツ）は色の意味を残したまま暗い青にする。 */
    html[data-theme="dark"] .ex-tab { background: var(--panel); color: var(--ink); }
    html[data-theme="dark"] .ex-tab.active { color: #ffffff; }
    html[data-theme="dark"] .ex-card { background: var(--panel); }
    html[data-theme="dark"] .ex-filters select,
    html[data-theme="dark"] .ex-filters input[type=search] { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .ex-filters label { color: var(--muted); }
    html[data-theme="dark"] table.ex-tbl thead th { background: var(--surface-2); color: var(--muted); border-bottom-color: var(--line); }
    html[data-theme="dark"] table.ex-tbl thead th.sortable:hover { background: var(--surface-hover); }
    html[data-theme="dark"] table.ex-tbl tbody tr.person:hover { background: var(--surface-2); }
    html[data-theme="dark"] table.ex-tbl tbody tr.zero td { color: var(--muted-dim); }
    html[data-theme="dark"] .ex-rank,
    html[data-theme="dark"] .ex-sub { color: var(--muted); }
    html[data-theme="dark"] .ex-badge { background: var(--chip-bg); color: var(--chip-ink); border-color: var(--field-line); }
    html[data-theme="dark"] .ex-badge.gone { background: var(--surface-2); color: var(--muted-dim); }
    html[data-theme="dark"] .ex-chip { background: var(--info-soft); color: var(--info-ink); border-color: #2b4a63; }
    html[data-theme="dark"] tr.detail td { background: var(--surface-2); }
    html[data-theme="dark"] table.ex-inner td { border-bottom-color: var(--line); }
    html[data-theme="dark"] table.ex-inner td.muted2 { color: var(--muted); }
    html[data-theme="dark"] .ex-dl a { color: var(--brand-dark); }
</style>
@endverbatim
@endpush

@section('content')
@verbatim
      <div class="mock-note">
        <b>誰が、どのコンテンツ・どのポジションを、何回やったかの一覧です。</b>
        アサインを決めるときに「このコンテンツをやったことがある人は誰か」「このポジションに慣れている人は誰か」を探すための画面です。<br>
        ⚠ 数えているのは <b>アサインが「確定」で、開催日がもう過ぎた案件</b>だけです。
        仮のアサイン・これからの案件・キャンセルになった案件は数えません。<br>
        ⚠ この数は<b>保存していません。画面を開くたびに数え直します</b>ので、アサインを直せばここも自動で直ります。
      </div>

      <div class="ex-tabs">
        <button class="ex-tab active" data-pane="people" onclick="exTab('people')">🧑 人ごと</button>
        <button class="ex-tab" data-pane="content" onclick="exTab('content')">🎯 コンテンツから探す</button>
        <button class="ex-tab" data-pane="role" onclick="exTab('role')">🎬 ポジションから探す</button>
        <button class="ex-tab" data-pane="matrix" onclick="exTab('matrix')">📚 表で見る</button>
      </div>

@endverbatim
      {{-- 拠点の切替（2026-09-15 baba要望）。
           ⚠ 以前はこの下の絞り込み欄に画面だけのプルダウンがあったが、
              ①URLに残らないので人に送れない ②権限に関係なく「すべて」が選べた、
              の2点でほかの画面と食い違っていた。いまはサーバーで絞る（正本＝OfficeScope）。
           ⚠ ここは @ verbatim（そのまま出す区間）の外に出してある。中に書くと
              「＠include(」が文字のまま画面に出て、この画面のJSが丸ごと死ぬ。 --}}
      @include('partials.office_switch')
@verbatim

      <!-- 共通の絞り込み -->
      <div class="ex-card">
        <div class="ex-filters">
          <select id="fKind" onchange="exRender()">
            <option value="">区分：すべて</option>
            <option value="employee">社員だけ</option>
            <option value="staff">スタッフだけ</option>
          </select>
          <input type="search" id="fKw" placeholder="名前・番号でしぼる" oninput="exRender()">
          <label><input type="checkbox" id="fGone" onchange="exRender()"> 退職・停止の人も出す</label>
          <span class="ex-hint" id="fHint"></span>
          <span class="ex-dl" style="margin-left:auto;">
            {{-- ⚠ URLはコントローラで作って渡す（拠点を持ち回るため）。 --}}
            <a href="{{ $csvContent }}">⬇ コンテンツ別CSV</a> ／
            <a href="{{ $csvRole }}">⬇ ポジション別CSV</a>
          </span>
        </div>
      </div>

      <!-- ===== タブ①：人ごと ===== -->
      <div class="ex-pane show" id="pane-people">
        <div class="ex-card">
          <h3>🧑 人ごとの経験</h3>
          <p class="sub">
            <b>行をクリックすると、その人のコンテンツごとの回数が開きます。</b>
            見出しの「通算」「出勤日数」を押すと並べ替えられます。
          </p>
          <div id="tblPeople"></div>
        </div>
      </div>

      <!-- ===== タブ②：コンテンツから探す ===== -->
      <div class="ex-pane" id="pane-content">
        <div class="ex-card">
          <h3>🎯 コンテンツから探す</h3>
          <p class="sub">コンテンツを選ぶと、<b>そのコンテンツをやったことがある人</b>を回数の多い順に並べます。</p>
          <!-- 少し打つと候補が出る（2026-12-04 小沼さん）。途中までの文字でも、名前にその文字を含む最初のコンテンツで探す。 -->
          <div class="ex-filters"><input type="search" id="fContent" list="fContentList" placeholder="コンテンツ名を少し入力（例：謎解き）" style="min-width:260px;" oninput="exRender()"><datalist id="fContentList"></datalist>
            <span class="ex-hint" id="fContentHit"></span></div>
          <div id="tblContent"></div>
        </div>
      </div>

      <!-- ===== タブ③：ポジションから探す ===== -->
      <div class="ex-pane" id="pane-role">
        <div class="ex-card">
          <h3>🎬 ポジションから探す</h3>
          <p class="sub">ポジションを選ぶと、<b>そのポジションをやったことがある人</b>を回数の多い順に並べます。</p>
          <div class="ex-filters"><select id="fRole" onchange="exRender()"></select></div>
          <div id="tblRole"></div>
        </div>
      </div>

      <!-- ===== タブ④：表で見る（2026-12-04 小沼さん「経験回数の画面に表を足す」）===== -->
      <div class="ex-pane" id="pane-matrix">
        <div class="ex-card">
          <h3>📚 表で見る（コンテンツ × 人）</h3>
          <p class="sub">行＝コンテンツ、列＝人です。数字はやった回数、<span style="background:var(--brand-fill); color:#fff; border-radius:3px; padding:0 4px; font-weight:700;">D</span> はそのうちDでやった回数。
            表は<b>社員（イベプラ）・社員（セールス）・社員（そのほか）・スタッフ</b>に分かれていて、人は<b>入社の古い順</b>に並びます。</p>
          <div class="ex-filters">
            <input type="search" id="fMxQ" placeholder="コンテンツ名でしぼる（例：謎解き）" oninput="exRender()">
            <label><input type="checkbox" id="fMxDid" checked onchange="exRender()"> やった人だけ（しぼったコンテンツを1つでもやった人）</label>
          </div>
          <div id="mxBox"></div>
        </div>
      </div>
@endverbatim
@endsection

@push('scripts')
{{-- 経験回数は保存された数ではなく、開くたびに assignments から数え直したもの（正本＝App\Support\ExperienceCount）。
     ⚠ 数え方をこのJSに書かないこと。書くとサーバー側と食い違う。 --}}
<script>
  window.ECS_PEOPLE     = @json($people ?? []);
  window.ECS_EXPERIENCE = @json($experience ?? []);
  window.ECS_CONTENTS   = @json($contentOptions ?? []);
  window.ECS_ROLES      = @json($roleOptions ?? []);
  {{-- いま絞っている拠点（null＝全拠点）。切替は画面上の「表示する拠点」＝サーバー側で絞る。 --}}
  window.ECS_OFFICE_SCOPE = @json($officeScope ?? '');
</script>
@verbatim
<script>
  const PEOPLE = window.ECS_PEOPLE || [];
  const EXP    = window.ECS_EXPERIENCE || {};

  function esc(s){
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }
  function expOf(id){
    return EXP[id] || { projects:0, days:0, byContent:[], byRole:[], byContentRole:{} };
  }

  // ===== 選択肢を作る =====
  // ⚠ 拠点はここで作らない（2026-09-15）。画面の上の「表示する拠点」で切り替え、
  //   サーバー側（OfficeScope）で絞ってから渡ってくる。
  function buildFilters(){
    let ch = '';
    (window.ECS_CONTENTS || []).forEach(function(c){
      ch += '<option value="' + esc(c) + '"></option>';
    });
    document.getElementById('fContentList').innerHTML = ch;
    // はじめは今までどおり最初のコンテンツを入れておく。
    document.getElementById('fContent').value = (window.ECS_CONTENTS || [])[0] || '';

    let rh = '';
    (window.ECS_ROLES || []).forEach(function(r, i){
      rh += '<option value="' + esc(r.code) + '"' + (i === 0 ? ' selected' : '') + '>' + esc(r.label) + '</option>';
    });
    document.getElementById('fRole').innerHTML = rh || '<option value="">（まだ実績がありません）</option>';
  }

  // ===== 絞り込み =====
  function filtered(){
    const kind   = document.getElementById('fKind').value;
    const kw     = document.getElementById('fKw').value.trim();
    const gone   = document.getElementById('fGone').checked;

    return PEOPLE.filter(function(p){
      // ⚠ 拠点はサーバー側で絞り済み（ここでは見ない）。
      if (kind && p.role !== kind) return false;
      if (!gone && !p.active) return false;
      if (kw && p.name.indexOf(kw) < 0 && p.id.indexOf(kw) < 0 && (p.kana || '').indexOf(kw) < 0) return false;
      return true;
    });
  }
  function hint(list){
    // 拠点はサーバー側で絞ってから渡ってくる（画面上の「表示する拠点」で切り替える）。
    const office = (window.ECS_OFFICE_SCOPE || '').trim();
    document.getElementById('fHint').innerHTML = list.length + '名を表示中'
      + (office ? '（<b>' + esc(office) + '</b>の人だけ）' : '（すべての拠点）');
  }

  // ===== タブ①：人ごと =====
  let sortKey = 'projects';   // projects / days / kana
  function exSort(key){
    sortKey = key;
    exRender();
  }
  function peopleRows(list){
    const rows = list.map(function(p){ return { p: p, e: expOf(p.id) }; });
    rows.sort(function(a, b){
      if (sortKey === 'kana'){
        const ak = (a.p.kana || '').trim(), bk = (b.p.kana || '').trim();
        // ⚠ ふりがなが無い人は名前で比べる（無い人だけ先頭に固まらないように）。
        if (ak && bk) return ak.localeCompare(bk, 'ja') || String(a.p.name).localeCompare(String(b.p.name), 'ja');
        return String(a.p.name).localeCompare(String(b.p.name), 'ja');
      }
      const av = sortKey === 'days' ? a.e.days : a.e.projects;
      const bv = sortKey === 'days' ? b.e.days : b.e.projects;
      // 多い順。同じなら名前順（毎回同じ並びになるように）。
      return (bv - av) || String(a.p.name).localeCompare(String(b.p.name), 'ja');
    });
    return rows;
  }
  // 人の一覧を「表で見る」と同じ区分（社員（イベプラ）・社員（セールス）・社員（そのほか）・スタッフ）に分けて出す
  // （2026-12-15 小沼さん「社員とスタッフが分かれてない」）。番号（#）は区分ごとに1から。
  function renderGrouped(boxId, list, tableOf, emptyMsg){
    let html = '';
    MX_GROUPS.forEach(function(g){
      const part = tableOf(list.filter(g.hit));
      if (!part) return;
      html += '<h4 style="margin:14px 0 6px;">' + esc(g.label) + '（' + part.n + '人）</h4>'
        + '<div class="ex-wrap"><table class="ex-tbl">' + part.html + '</table></div>';
    });
    document.getElementById(boxId).innerHTML = html
      || '<div class="ex-wrap"><table class="ex-tbl"><tbody><tr><td class="ex-empty">' + emptyMsg + '</td></tr></tbody></table></div>';
  }
  function renderPeople(list){
    renderGrouped('tblPeople', list, peopleTable, 'この条件に合う人がいません。'
      + '<br>拠点を「すべて」にするか、しぼり込みを消してみてください。');
  }
  function peopleTable(list){
    if (list.length === 0) return null;
    let html = '<thead><tr>'
      + '<th class="ex-rank">#</th>'
      + '<th class="sortable" onclick="exSort(\'kana\')">氏名 ▾</th>'
      + '<th>区分・拠点</th>'
      + '<th class="num sortable" onclick="exSort(\'projects\')">通算 ▾</th>'
      + '<th class="num sortable" onclick="exSort(\'days\')">出勤日数 ▾</th>'
      + '<th>ポジションごと</th>'
      + '<th>よくやったコンテンツ</th>'
      + '</tr></thead><tbody>';

    peopleRows(list).forEach(function(row, i){
      const p = row.p, e = row.e;
      // ポジションのバッジ（決まった並びで来る）。
      let roles = e.byRole.map(function(r){
        return '<span class="ex-badge">' + esc(r.label) + ' ' + r.count + '</span>';
      }).join('');
      if (!roles) roles = '<span class="ex-sub">—</span>';
      // コンテンツは上位3つだけ。全部は行を開くと出る。
      const top = e.byContent.slice(0, 3).map(function(c){
        return '<span class="ex-chip">' + esc(c.name) + ' ' + c.count + '</span>';
      }).join('');
      const more = e.byContent.length > 3
        ? '<span class="ex-sub">ほか' + (e.byContent.length - 3) + '種類</span>' : '';

      html += '<tr class="person' + (e.projects ? '' : ' zero') + '" onclick="exToggle(this)">'
        + '<td class="ex-rank">' + (i + 1) + '</td>'
        + '<td><span class="ex-name">' + esc(p.name) + '</span>'
          + (p.active ? '' : ' <span class="ex-badge gone">退職・停止</span>')
          + '<br><span class="ex-sub">' + esc(p.id) + '</span></td>'
        + '<td>' + esc(p.roleLabel) + '<br><span class="ex-sub">' + esc(p.office) + '</span></td>'
        + '<td class="num"><b>' + e.projects + '</b> 件</td>'
        + '<td class="num">' + e.days + ' 日</td>'
        + '<td>' + roles + '</td>'
        + '<td>' + (top || '<span class="ex-sub">—</span>') + ' ' + more + '</td>'
        + '</tr>'
        + '<tr class="detail" style="display:none;"><td colspan="7">' + detailHtml(e) + '</td></tr>';
    });
    return { n: list.length, html: html + '</tbody>' };
  }
  // 行を開く／閉じる（その人のコンテンツごとの回数）。
  function exToggle(tr){
    const d = tr.nextElementSibling;
    if (d && d.classList.contains('detail')) d.style.display = (d.style.display === 'none') ? '' : 'none';
  }
  function detailHtml(e){
    if (!e.byContent.length){
      return '<span class="ex-sub">まだ実績がありません'
        + '（確定のアサインで、開催日が過ぎたものを数えます）。</span>';
    }
    let html = '<div style="font-size:12.5px; margin-bottom:6px;"><b>コンテンツごと</b>'
      + '<span class="ex-sub">（多い順／そのコンテンツでやったポジション／最後にやった日）</span></div>'
      + '<table class="ex-inner">';
    e.byContent.forEach(function(c){
      const cr = (e.byContentRole || {})[c.name] || {};
      const parts = Object.keys(cr).map(function(k){ return k + ' ' + cr[k]; });
      html += '<tr><td>' + esc(c.name) + '</td>'
        + '<td class="num">' + c.count + '回</td>'
        + '<td class="muted2">' + esc(parts.join(' / ')) + '</td>'
        + '<td class="muted2">' + esc(c.last || '') + '</td></tr>';
    });
    return html + '</table>';
  }

  // ===== タブ②③：コンテンツ／ポジションから探す =====
  // どちらも「その人の集計の中から1つ取り出して、多い順に並べる」だけ＝作りは同じ。
  function renderPick(tblId, list, pick, headLabel, emptyLabel){
    renderGrouped(tblId, list, function(sub){ return pickTable(sub, pick, headLabel); }, esc(emptyLabel));
  }
  function pickTable(list, pick, headLabel){
    const rows = [];
    list.forEach(function(p){
      const hit = pick(expOf(p.id));
      if (hit && hit.count > 0) rows.push({ p: p, hit: hit });
    });
    rows.sort(function(a, b){
      return (b.hit.count - a.hit.count)
        || String(b.hit.last || '').localeCompare(String(a.hit.last || ''))
        || String(a.p.name).localeCompare(String(b.p.name), 'ja');
    });

    if (rows.length === 0) return null;
    let html = '<thead><tr><th class="ex-rank">#</th><th>氏名</th><th>区分・拠点</th>'
      + '<th class="num">' + esc(headLabel) + '</th><th class="num">通算</th>'
      + '<th>最後にやった日</th><th>そのときのポジション</th></tr></thead><tbody>';
    rows.forEach(function(r, i){
      const e = expOf(r.p.id);
      html += '<tr><td class="ex-rank">' + (i + 1) + '</td>'
        + '<td><span class="ex-name">' + esc(r.p.name) + '</span>'
          + (r.p.active ? '' : ' <span class="ex-badge gone">退職・停止</span>')
          + '<br><span class="ex-sub">' + esc(r.p.id) + '</span></td>'
        + '<td>' + esc(r.p.roleLabel) + '<br><span class="ex-sub">' + esc(r.p.office) + '</span></td>'
        + '<td class="num"><b>' + r.hit.count + '</b> 回</td>'
        + '<td class="num">' + e.projects + ' 件</td>'
        + '<td>' + esc(r.hit.last || '') + '</td>'
        + '<td>' + esc(r.hit.roles || '') + '</td></tr>';
    });
    return { n: rows.length, html: html + '</tbody>' };
  }

  // ===== タブ④：表で見る（コンテンツ × 人）=====
  // 数はサーバーで数えた byContent / byContentRole をそのまま使う（ここでは数え直さない）。
  // 表は 社員（イベプラ）・社員（セールス）・社員（そのほか）・スタッフ に分け、列は入社順（2026-12-04 小沼さん）。
  const MX_GROUPS = [
    { label: '社員（イベプラ）', hit: function(p){ return p.role !== 'staff' && (p.dept || '').indexOf('イベプラ') !== -1; } },
    { label: '社員（セールス）', hit: function(p){ return p.role !== 'staff' && (p.dept || '').indexOf('セールス') !== -1 && (p.dept || '').indexOf('イベプラ') === -1; } },
    { label: '社員（そのほか）', hit: function(p){ return p.role !== 'staff' && (p.dept || '').indexOf('イベプラ') === -1 && (p.dept || '').indexOf('セールス') === -1; } },
    { label: 'スタッフ', hit: function(p){ return p.role === 'staff'; } },
  ];
  function renderMatrix(list){
    const box = document.getElementById('mxBox');
    const norm = function(v){ return String(v || '').replace(/[\s　]+/g, '').toLowerCase(); };
    const key = norm(document.getElementById('fMxQ').value);
    const did = document.getElementById('fMxDid').checked;
    const cnt = function(p, name){
      const c = expOf(p.id).byContent.find(function(x){ return x.name === name; });
      return c ? c.count : 0;
    };
    // 入社日の古い順（入社日が無い人は最後・同じなら名前順）。
    const byHire = function(a, b){
      return ((a.hire || '9999') < (b.hire || '9999') ? -1 : (a.hire || '9999') > (b.hire || '9999') ? 1 : 0)
        || String(a.name).localeCompare(String(b.name), 'ja');
    };
    let html = '';
    MX_GROUPS.forEach(function(g){
      const people = list.filter(g.hit).sort(byHire);
      if (people.length === 0) return;
      // 行＝名前に合い、このグループのだれかがやったコンテンツ。
      const rows = (window.ECS_CONTENTS || []).filter(function(name){
        return (!key || norm(name).indexOf(key) !== -1) && people.some(function(p){ return cnt(p, name) > 0; });
      });
      const cols = people.filter(function(p){
        return !did || rows.some(function(name){ return cnt(p, name) > 0; });
      });
      html += '<h4 style="margin:14px 0 6px;">' + esc(g.label) + '（' + cols.length + '人）</h4>';
      if (rows.length === 0 || cols.length === 0){
        html += '<p class="ex-sub">いまの条件では、やった人が見つかりませんでした。</p>';
        return;
      }
      html += '<div class="ex-mx-wrap"><table class="ex-mx"><thead><tr><th class="nm">コンテンツ（' + rows.length + '）</th>';
      cols.forEach(function(p){
        html += '<th title="' + esc(p.id + ' ' + (p.dept || p.roleLabel || '') + ' ' + (p.office || '')) + '">' + esc(p.name)
          + '<div class="ex-sub" style="font-weight:400;">' + esc(p.hire ? p.hire.slice(0, 7).replace('-', '/') + '入社' : '') + '</div></th>';
      });
      html += '</tr></thead><tbody>';
      rows.forEach(function(name){
        html += '<tr><td class="nm">' + esc(name) + '</td>';
        cols.forEach(function(p){
          const n = cnt(p, name);
          const d = ((expOf(p.id).byContentRole || {})[name] || {}).D || 0;
          html += '<td class="c">' + (n > 0 ? '<b>' + n + '</b>' : '') + (d > 0 ? '<span class="d">D' + (d > 1 ? d : '') + '</span>' : '') + '</td>';
        });
        html += '</tr>';
      });
      html += '</tbody></table></div>';
    });
    box.innerHTML = html || '<p class="ex-empty">いまの条件では、やった人が見つかりませんでした。</p>';
  }

  // ===== まとめて描き直す =====
  function exRender(){
    const list = filtered();
    hint(list);
    renderPeople(list);
    try { renderMatrix(list); } catch (e) { console.error(e); }

    // 打った文字と同じ名前があればそれ、なければ名前にその文字を含む最初のコンテンツ（空白・大文字小文字は見ない）。
    const cNorm = function(v){ return String(v || '').replace(/[\s　]+/g, '').toLowerCase(); };
    const typed = cNorm(document.getElementById('fContent').value);
    const allC = window.ECS_CONTENTS || [];
    const cName = typed === '' ? '' : (allC.find(function(c){ return cNorm(c) === typed; })
      || allC.find(function(c){ return cNorm(c).indexOf(typed) !== -1; }) || '');
    document.getElementById('fContentHit').textContent = typed === '' ? '' : (cName ? '→ ' + cName : '→ 合うコンテンツがありません');
    renderPick('tblContent', list, function(e){
      const c = e.byContent.find(function(x){ return x.name === cName; });
      if (!c) return null;
      const cr = (e.byContentRole || {})[cName] || {};
      const parts = Object.keys(cr).map(function(k){ return k + ' ' + cr[k]; });
      return { count: c.count, last: c.last, roles: parts.join(' / ') };
    }, '回数', 'このコンテンツをやったことがある人は、いまの条件では見つかりませんでした。');

    const rCode = document.getElementById('fRole').value;
    renderPick('tblRole', list, function(e){
      const r = e.byRole.find(function(x){ return x.role === rCode; });
      return r ? { count: r.count, last: r.last, roles: '' } : null;
    }, '回数', 'このポジションをやったことがある人は、いまの条件では見つかりませんでした。');
  }

  function exTab(pane){
    document.querySelectorAll('.ex-tab').forEach(function(t){ t.classList.toggle('active', t.dataset.pane === pane); });
    ['people','content','role','matrix'].forEach(function(n){
      document.getElementById('pane-' + n).classList.toggle('show', n === pane);
    });
  }

  buildFilters();
  exRender();
</script>
@endverbatim
@endpush
