@extends('layouts.app')
@section('title', 'エントリー一覧')
@section('h1', 'エントリー一覧')
@php($active = 'entries')

@push('head')
@verbatim
  <style>
    /* ===== エントリー一覧 専用スタイル ===== */

    /* タブ（案件ごと／月ごと） */
    .ent-tabs { display:flex; gap:8px; margin:0 0 16px; border-bottom:2px solid #e6dccf; }
    .ent-tab {
      background:none; border:none; padding:10px 18px; cursor:pointer;
      font-size:14px; color:#6e5b49; font-weight:600; border-bottom:3px solid transparent;
      margin-bottom:-2px;
    }
    .ent-tab:hover { color:#3a2d20; }
    .ent-tab.active { color: var(--brand-ink); border-bottom-color:var(--brand,#b5673a); }

    /* 絞り込みバー */
    .ent-filter {
      display:flex; flex-wrap:wrap; gap:8px; align-items:center;
      background:#fff; border:1px solid #e6dccf; border-radius:10px;
      padding:8px 12px; margin-bottom:12px;
    }
    .ent-filter input[type=date] { padding:6px 8px; border:1px solid #d8c8b6; border-radius:7px; font-size:13px; color:#3a2d20; }
    .ent-filter .f-today { padding:6px 10px; border:1px solid #d8c8b6; border-radius:7px; background:#f4ede3; color:#6e5b49; font-size:12px; cursor:pointer; }
    .ent-filter .f-today:hover { background:#eee3d4; }
    .ent-filter input[type=text], .ent-filter select {
      padding:7px 10px; border:1px solid #d8c8b6; border-radius:7px; font-size:13px; color:#3a2d20;
    }
    .ent-filter .f-label { font-size:12px; color:#a08a73; }
    .ent-filter .f-check { font-size:12.5px; color:#6e5b49; display:inline-flex; align-items:center; gap:5px; cursor:pointer; }
    .ent-filter .f-check input { width:15px; height:15px; accent-color:var(--brand,#b5673a); cursor:pointer; }

    /* 日付を押すだけで1日ずつ絞る並び（2026-09-07）。案件がある日だけを出す。 */
    .day-chips { display:flex; flex-wrap:wrap; gap:5px; align-items:center; margin:0 0 12px; }
    .day-chip {
      font-family:inherit; font-size:12.5px; line-height:1.2; cursor:pointer;
      background:#fff; border:1px solid #d8c8b6; border-radius:8px; padding:5px 8px; color:#3a2d20;
      display:inline-flex; align-items:center; gap:4px;
    }
    .day-chip:hover { background:#f7f1e8; border-color:var(--brand,#b5673a); }
    .day-chip.on { background:var(--brand,#b5673a); border-color:var(--brand,#b5673a); color:#fff; }
    .day-chip .dw { font-size:10.5px; opacity:.8; }
    .day-chip .cn { font-size:10.5px; font-weight:700; background:#f0e6d8; color:#6e5b49; border-radius:999px; padding:0 5px; }
    .day-chip.on .cn { background:rgba(255,255,255,.28); color:#fff; }
    .day-chip.sun { color:#c05a5a; }
    .day-chip.sat { color:#4a6ea8; }
    .day-chip.on.sun, .day-chip.on.sat { color:#fff; }
    .day-chip.nav { font-weight:700; padding:5px 9px; }
    .day-chip.clear { background:#f4ede3; color:#6e5b49; }
    .day-chip.around { background:#eef2ff; border-color:#c7d2fe; color:#4338ca; font-weight:700; }

    /* サマリー（数値カード） */
    .ent-summary { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:12px; }
    .sum-card {
      background:#fff; border:1px solid #e6dccf; border-radius:10px;
      padding:8px 14px; min-width:118px;
    }
    .sum-card .num { font-size:20px; font-weight:700; color:#3a2d20; }
    .sum-card .num.warn { color:#c0392b; }
    .sum-card .lbl { font-size:12px; color:#a08a73; margin-top:2px; }
    .sum-card .num .num-of { font-size:14px; color:#a08a73; }   /* 「/必要人数」（元は JS の style 直書き） */

    /* 案件ごと：案件カード */
    .ecase {
      background:#fff; border:1px solid #e6dccf; border-radius:12px;
      padding:10px 12px; margin-bottom:10px;
    }
    .ecase-head { display:flex; flex-wrap:wrap; align-items:baseline; gap:8px; margin-bottom:3px; }
    .ecase-date { font-size:13px; color:#6e5b49; font-weight:600; min-width:70px; }
    .ecase-name { font-size:16px; font-weight:700; color:#3a2d20; }
    .ecase-client { font-size:12.5px; color:#a08a73; }
    .ecase-counts { display:flex; gap:16px; margin:5px 0 6px; flex-wrap:wrap; }
    .ecase-counts .c { font-size:13px; color:#6e5b49; }
    .ecase-counts .c b { font-size:16px; color:#3a2d20; }
    .ecase-counts .c.short b { color:#c0392b; }

    /* バッジ類 */
    .e-badge { display:inline-block; font-size:11px; padding:2px 8px; border-radius:20px; font-weight:600; }
    .cat-通常 { background:#eee3d4; color:#6e5b49; }
    .cat-体力 { background:#f6ddd0; color:#b5673a; }
    .cat-安定重視 { background:#dde7e3; color:#3d6b5a; }
    .cat-育成 { background:#e3e0ef; color:#5b4d8a; }
    .dt-badge { background:#f0e6d8; color:#8a6a45; border:1px solid #e0cdb4; }
    .st-badge.todo { background:#efe7da; color:#8a7355; }
    .st-badge.adj  { background:#fcefd6; color:#b5824a; }
    .st-badge.fix  { background:#dcebdc; color:#3d7a45; }
    .st-badge.pub  { background:#d5e8e5; color:#2f8a7a; }
    .rec-badge.open  { background:#dcebdc; color:#3d7a45; }
    .rec-badge.close { background:#ece4da; color:#988168; }

    /* エントリー者テーブル */
    .ent-table { width:100%; border-collapse:collapse; font-size:13px; }
    .ent-table th, .ent-table td { padding:3px 7px; text-align:left; border-bottom:1px solid #f0e8dd; }
    .ent-table th { font-size:11.5px; color:#a08a73; font-weight:600; }
    .ent-table tr.assigned { background:#f6f1e9; }
    /* 空いている人カレンダー（2026-09-03 baba要望）。
       カレンダーを見れば、その日「終日〇」を出しているスタッフの名前が並ぶ。 */
    .wc-bar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0 0 10px; }
    .wc-grid { display:grid; grid-template-columns:repeat(7,1fr); gap:4px; }
    .wc-dow { text-align:center; font-size:11.5px; font-weight:700; color:#a08a73; padding:2px 0; }
    .wc-dow.wc-sun { color:#c05a5a; }
    .wc-dow.wc-sat { color:#4a6ea8; }
    .wc-cell { min-height:92px; border:1px solid #ece2d4; border-radius:8px; background:#fff; padding:4px 5px; }
    .wc-cell.wc-blank { border:none; background:transparent; }
    .wc-cell.wc-today { border-color:var(--brand,#b5673a); box-shadow:inset 0 0 0 1px var(--brand,#b5673a); }
    .wc-cell.wc-sun { background:#fdf7f6; }
    .wc-cell.wc-sat { background:#f7f9fd; }
    .wc-head { display:flex; align-items:center; justify-content:space-between; }
    .wc-d { font-size:12px; font-weight:700; color:#6e5b49; }
    .wc-n { font-size:10px; font-weight:700; color:var(--ok-ink); background:var(--ok-soft); border-radius:999px; padding:0 6px; }
    .wc-cases { margin:2px 0 3px; }
    .wc-cases a { display:block; font-size:10px; color:#8a5a33; background:#f6ede2; border-radius:4px;
      padding:1px 4px; margin-bottom:2px; text-decoration:none; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .wc-names { display:flex; flex-wrap:wrap; gap:2px 4px; }
    .wc-p { font-size:11px; color:#3a2d20; }
    .wc-p.ent { color:#b5824a; font-weight:700; }        /* エントリー済み */
    .wc-p.asg { color:#b9b0a4; text-decoration:line-through; }   /* もうアサイン済み */
    .wc-none { font-size:11px; color:#d8cbb8; }
    @media (max-width:720px){
      .wc-grid { grid-template-columns:repeat(7,1fr); gap:2px; }
      .wc-cell { min-height:64px; padding:2px 3px; }
      .wc-p { font-size:10px; }
    }

    /* その日の稼働希望（2026-09-03 baba要望）。⚠ NG は食い違いなので赤く目立たせる。 */
    .e-wish { font-size:11px; font-weight:700; padding:1px 7px; border-radius:20px; white-space:nowrap; }
    .e-wish.ok { background:var(--ok-soft); color:#166534; }
    .e-wish.ng { background:#fdecec; color:var(--danger-ink); }
    .e-lv { font-size:11px; padding:1px 7px; border-radius:20px; }
    .e-lv.new { background:#e3e0ef; color:#5b4d8a; }
    .e-lv.mid { background:#eee3d4; color:#6e5b49; }
    .e-lv.vet { background:#f6ddd0; color:#b5673a; }
    .e-pos { display:inline-block; font-size:11px; padding:1px 7px; border-radius:6px; background:#eee3d4; color:#6e5b49; margin:1px; }
    .e-pos.key { background:#d9e3ef; color:#3d5a8a; }
    .e-stat { font-size:11.5px; font-weight:600; }
    .e-stat.assigned { color:#3d7a45; }
    .e-stat.waiting  { color:#a08a73; }
    /* 出どころの印（2026-09-07）。エントリー＝手を挙げてくれた人／空いてる＝その日〇なだけ。 */
    .e-src { font-size:11px; font-weight:700; padding:1px 7px; border-radius:999px; white-space:nowrap; }
    .e-src.ent { background:var(--ok-soft); color:var(--ok-ink); }
    .e-src.cal { background:#eef2ff; color:#4338ca; }
    /* 連日イベント（2026-10-16）：全日エントリーか、何日だけか */
    .e-series { display:inline-block; margin-top:2px; font-size:11px; font-weight:700; padding:1px 7px; border-radius:999px; white-space:nowrap; }
    .e-series.all  { background:#15803d; color:#fff; }
    .e-series.part { background:#fff4e0; color:var(--warn-ink); border:1px solid #f0d3a6; }
    .e-badge.series-badge { background:#1d4e89; color:#fff; }
    /* 月ごとの表：見出しの「🗓 1/4日目・全日◯名」とマスの「全」「1/4」 */
    table.mtx .colseries { font-size:10px; font-weight:700; color:#1d4e89; white-space:nowrap; }
    table.mtx .m-sr { display:inline-block; margin-left:2px; padding:0 4px; border-radius:6px; font-size:9.5px; font-weight:700; line-height:1.5; vertical-align:middle; }
    table.mtx .m-prev { margin-left:2px; font-size:10px; vertical-align:middle; }
    /* 本人メモの印。絵文字の吹き出しは白くて、白い背景だと見えにくい（2026-11-25 小沼さん）→ 紫の地に白い文字。
       ⚠ 黄色は人数不足・水色は検索の色なので使わない。 */
    table.mtx .m-note { display:inline-block; margin-left:2px; padding:0 4px; border-radius:6px; background:#7c3aed; color:#fff; font-size:9.5px; font-weight:700; line-height:1.5; vertical-align:middle; cursor:help; }
    .e-badge.prev-badge { background:#e7f0e9; color:#3f7d52; }
    .e-badge.prev-badge.past { background:#f1f3f1; color:#6b7f70; }
    table.mtx .m-prev.past { opacity:.45; }
    table.mtx .m-sr.all  { background:#15803d; color:#fff; }
    table.mtx .m-sr.part { background:#fff4e0; color:var(--warn-ink); border:1px solid #f0d3a6; }
    html[data-theme="dark"] table.mtx .colseries { color:var(--info-ink); }
    /* カレンダーの〇だけの人の行は、少し薄くして「まだ応募はしていない」と分かるようにする。 */
    .ent-table tr.fromcal td { background:#fbfbfd; }
    .ecase-counts .c.filtered { color:var(--warn-ink); font-weight:700; }
    .ent-note { font-size:12px; color:#6b5a48; max-width:180px; }
    .ent-withdraw { font-family:inherit; font-size:11px; padding:2px 8px; border:1px solid #d9a0a0; border-radius:6px; background:#fff; color:#b03a3a; cursor:pointer; }
    .ent-withdraw:hover { background:#fbeaea; }
    .ent-remark { font-family:inherit; font-size:12px; padding:2px 6px; border:1px solid #d8c8b6; border-radius:6px; width:150px; background:#fff; }
    .ent-remark:focus { outline:2px solid var(--brand-soft); border-color:var(--brand); }

    /* 月ごと */
    .month-group { margin-bottom:24px; }
    .month-head {
      font-size:15px; font-weight:700; color:#3a2d20;
      border-left:4px solid var(--brand,#b5673a); padding:4px 0 4px 10px; margin-bottom:10px;
    }
    .month-head .cnt { font-size:12px; color:#a08a73; font-weight:500; margin-left:6px; }
    .month-head.past { border-left-color:#cbb89f; color:#a08a73; }
    .mrow {
      background:#fff; border:1px solid #e6dccf; border-radius:10px;
      padding:10px 14px; margin-bottom:8px;
    }
    .mrow-head { display:flex; flex-wrap:wrap; align-items:center; gap:10px; cursor:pointer; }
    .mrow-date { font-size:12.5px; color:#6e5b49; min-width:60px; }
    .mrow-name { font-size:14px; font-weight:600; color:#3a2d20; }
    .mrow-spacer { flex:1; }
    .mrow-mini { font-size:12px; color:#6e5b49; }
    .mrow-mini b { color:#3a2d20; }
    .mrow-toggle { font-size:12px; color: var(--brand-ink); user-select:none; }
    .mrow-ent { display:none; margin-top:8px; padding-top:8px; border-top:1px dashed #e6dccf; }
    .mrow-ent.open { display:block; }
    .ent-chip {
      display:inline-block; font-size:12px; padding:3px 9px; border-radius:20px;
      background:#f4ede3; color:#6e5b49; margin:2px;
    }
    .ent-chip.assigned { background:#dcebdc; color:#3d7a45; }

    /* 月ごと：スタッフ（縦）×案件（横）の一覧表 */
    .mtx-legend { font-size:12px; color:#6e5b49; margin:0 0 10px; display:flex; gap:16px; flex-wrap:wrap; }
    .mtx-legend b { font-size:13px; }
    .mtx-wrap { overflow-x:auto; border:1px solid #e6dccf; border-radius:10px; background:#fff; margin-bottom:6px; }
    table.mtx { border-collapse:separate; border-spacing:0; font-size:12px; }
    table.mtx th, table.mtx td { border-bottom:1px solid #f0e8dd; border-right:1px solid #f0e8dd; padding:3px 6px; white-space:nowrap; }
    table.mtx thead th { position:sticky; top:0; background:#f3ece2; color:#5a4a38; z-index:2; font-weight:700; text-align:center; vertical-align:bottom; }
    table.mtx th.staffcol, table.mtx td.staffcol { position:sticky; left:0; background:#fff; text-align:left; z-index:1; font-weight:600; min-width:140px; }
    table.mtx th.entcol, table.mtx td.entcol { background:#faf7f1; text-align:center; min-width:42px; font-weight:700; }
    table.mtx thead th.staffcol { z-index:3; background:#f3ece2; }
    table.mtx td.cell { text-align:center; }
    table.mtx .coldate { font-size:11px; color:#6e5b49; }
    table.mtx .colname { font-size:11px; max-width:96px; overflow:hidden; text-overflow:ellipsis; display:inline-block; vertical-align:bottom; }
    /* 企業名（お客様）＝どの案件かを見分ける主役なので、案件名より濃く・太く出す（2026-09-09 baba要望） */
    table.mtx .colclient { font-size:11px; font-weight:700; color:#5a4a38; max-width:96px; overflow:hidden; text-overflow:ellipsis; display:inline-block; vertical-align:bottom; }
    table.mtx .colmeta { font-size:10px; color:#a08a73; font-weight:600; }
    table.mtx td.totcol, table.mtx th.totcol { background:#faf7f1; text-align:center; }
    table.mtx .m-asg  { color:#3d7a45; font-weight:700; }
    table.mtx .m-tmp  { color:#b5824a; font-weight:700; font-size:11px; border:1px solid #e0cdb4; border-radius:4px; padding:0 4px; background:#fcefd6; }
    table.mtx .m-ent  { color:#b5824a; font-weight:700; }
    table.mtx .m-none { color:#d8cbb8; }
    /* 「空」＝その日は終日〇だが、この案件には応募していない人（2026-09-07）。
       ⚠ エントリー（〇）と同じ色にしないこと。応募してくれた人と見分けが付かなくなる。 */
    table.mtx .m-cal  { color:#4338ca; font-weight:700; font-size:11px; border:1px solid #c7d2fe; border-radius:4px; padding:0 4px; background:#eef2ff; }
    /* ✕＝エントリーはあるが、その日は本人がNG（希望休）。行き違いなので赤く出す（2026-09-07）。 */
    table.mtx .m-ng   { color:var(--danger-ink); font-weight:800; }
    /* クリックで 未→仮→確定→未 と切り替えできるセル */
    table.mtx td.assignable { cursor:pointer; }
    table.mtx td.assignable:hover { outline:2px solid var(--brand,#b5673a); outline-offset:-2px; background:#fff7ec; }
    table.mtx td.is-tmp { background:#fdf6e7; }         /* 仮アサイン */
    table.mtx td.is-fix { background:#eaf3ea; }         /* 確定 */
    table.mtx td.is-cal { background:#f8f9ff; }         /* その日空いているだけ（未応募） */
    table.mtx td.is-ng  { background:#fdf3f3; }         /* エントリーはあるがNG＝行き違いの注意 */
    table.mtx td.is-pub { background:#dceee9; }         /* 確定＋公開済み＝解除に確認が要る */
    table.mtx .m-lock { font-size:10px; margin-left:1px; }
    /* 「×」＝このアサインを外すボタン（本体クリックでは解除されない） */
    table.mtx .m-x { color:#c99; font-weight:700; font-size:12px; margin-left:3px; cursor:pointer; }
    table.mtx .m-x:hover { color:#c0392b; }
    table.mtx tbody tr:hover td { background:#faf5ee; }
    table.mtx tbody tr:hover td.staffcol { background:#fff7ec; }
    table.mtx tfoot td { background:#faf5ee; font-weight:700; text-align:center; color:#5a4a38; }
    table.mtx tfoot td.staffcol { text-align:right; }

    .empty-note { color:#a08a73; padding:30px; text-align:center; font-size:13px; }
    .view { display:none; }
    .view.active { display:block; }

    /* ===== 黒ベース（2026-09-09）=====
       白い面と茶色の文字を、黒地でも読める色に置き換える。
       ⚠ 色の意味（緑＝OK／赤＝注意／黄＝仮／青＝空いてるだけ）は変えない。
       ⚠ 変数（--panel など）の定義は public/ecs/style.css にある。 */
    /* タブ */
    html[data-theme="dark"] .ent-tabs { border-bottom-color:var(--line); }
    html[data-theme="dark"] .ent-tab { color:var(--muted); }
    html[data-theme="dark"] .ent-tab:hover { color:var(--ink); }
    /* 絞り込みバー */
    html[data-theme="dark"] .ent-filter { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .ent-filter input[type=date],
    html[data-theme="dark"] .ent-filter input[type=text],
    html[data-theme="dark"] .ent-filter select { background:var(--surface-2); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .ent-filter .f-today { background:var(--surface-3); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .ent-filter .f-today:hover { background:var(--surface-hover); }
    html[data-theme="dark"] .ent-filter .f-label { color:var(--muted); }
    html[data-theme="dark"] .ent-filter .f-check { color:var(--ink); }
    /* 日付チップ */
    html[data-theme="dark"] .day-chip { background:var(--panel); border-color:var(--line); color:var(--ink); }
    html[data-theme="dark"] .day-chip:hover { background:var(--surface-3); }
    html[data-theme="dark"] .day-chip .cn { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .day-chip.sun { color:#f08a8a; }
    html[data-theme="dark"] .day-chip.sat { color:var(--info-ink); }
    html[data-theme="dark"] .day-chip.clear { background:var(--surface-3); color:var(--ink); }
    html[data-theme="dark"] .day-chip.around { background:var(--info-soft); border-color:#2c5070; color:var(--info-ink); }
    html[data-theme="dark"] .day-chip.on { color:#ffffff; }
    html[data-theme="dark"] .day-chip.on.sun,
    html[data-theme="dark"] .day-chip.on.sat { color:#ffffff; }
    html[data-theme="dark"] .day-chip.on .cn { background:rgba(0,0,0,.25); color:#ffffff; }
    /* 数値カード */
    html[data-theme="dark"] .sum-card { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .sum-card .num { color:var(--ink); }
    html[data-theme="dark"] .sum-card .num.warn { color:var(--danger-ink); }
    html[data-theme="dark"] .sum-card .lbl { color:var(--muted); }
    html[data-theme="dark"] .sum-card .num .num-of { color:var(--muted); }
    /* 案件カード */
    html[data-theme="dark"] .ecase { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .ecase-date { color:var(--muted); }
    html[data-theme="dark"] .ecase-name { color:var(--ink); }
    html[data-theme="dark"] .ecase-client { color:var(--muted); }
    html[data-theme="dark"] .ecase-counts .c { color:var(--muted); }
    html[data-theme="dark"] .ecase-counts .c b { color:var(--ink); }
    html[data-theme="dark"] .ecase-counts .c.short b { color:var(--danger-ink); }
    html[data-theme="dark"] .ecase-counts .c.filtered { color:var(--warn-ink); }
    /* バッジ類（意味の色は保つ） */
    html[data-theme="dark"] .dt-badge { background:var(--chip-bg); color:var(--chip-ink); border-color:var(--field-line); }
    html[data-theme="dark"] .st-badge.todo { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .st-badge.adj  { background:var(--warn-soft); color:var(--warn-ink); }
    html[data-theme="dark"] .st-badge.fix  { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .st-badge.pub  { background:#12302c; color:#7ed8c6; }
    html[data-theme="dark"] .rec-badge.open  { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .rec-badge.close { background:var(--chip-bg); color:var(--muted); }
    /* エントリー者テーブル */
    html[data-theme="dark"] .ent-table th,
    html[data-theme="dark"] .ent-table td { border-bottom-color:var(--line); }
    html[data-theme="dark"] .ent-table th { color:var(--muted); }
    html[data-theme="dark"] .ent-table tr.assigned { background:var(--surface-2); }
    html[data-theme="dark"] .ent-table tr.fromcal td { background:#1a1d23; }
    /* 空いている人カレンダー */
    html[data-theme="dark"] .wc-dow { color:var(--muted); }
    html[data-theme="dark"] .wc-dow.wc-sun { color:#f08a8a; }
    html[data-theme="dark"] .wc-dow.wc-sat { color:var(--info-ink); }
    html[data-theme="dark"] .wc-cell { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .wc-cell.wc-blank { background:transparent; }
    html[data-theme="dark"] .wc-cell.wc-sun { background:#2a2022; }
    html[data-theme="dark"] .wc-cell.wc-sat { background:#1f242c; }
    html[data-theme="dark"] .wc-d { color:var(--ink); }
    html[data-theme="dark"] .wc-n { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .wc-cases a { background:var(--warn-soft); color:var(--warn-ink); }
    html[data-theme="dark"] .wc-p { color:var(--ink); }
    html[data-theme="dark"] .wc-p.ent { color:var(--warn-ink); }
    html[data-theme="dark"] .wc-p.asg { color:var(--muted-dim); }
    html[data-theme="dark"] .wc-none { color:var(--muted-dim); }
    /* その日の稼働希望・レベル・ポジション */
    html[data-theme="dark"] .e-wish.ok { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .e-wish.ng { background:var(--danger-soft); color:var(--danger-ink); }
    html[data-theme="dark"] .e-lv.new { background:var(--accent2-soft); color:#b8a6f5; }
    html[data-theme="dark"] .e-lv.mid { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .e-lv.vet { background:#3a2a16; color:#f0a860; }
    html[data-theme="dark"] .e-pos { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .e-pos.key { background:var(--info-soft); color:var(--info-ink); }
    html[data-theme="dark"] .e-stat.assigned { color:var(--ok-ink); }
    html[data-theme="dark"] .e-stat.waiting { color:var(--muted); }
    html[data-theme="dark"] .e-src.ent { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .e-src.cal { background:var(--info-soft); color:var(--info-ink); }
    /* 連日イベントの「何日だけ」・リピートの印（2026-12-02 黒地で白い面が残っていた分） */
    html[data-theme="dark"] .e-series.part,
    html[data-theme="dark"] table.mtx .m-sr.part { background:var(--warn-soft); color:var(--warn-ink); border-color:var(--warn-line); }
    html[data-theme="dark"] .e-badge.prev-badge { background:var(--ok-soft); color:var(--ok-ink); }
    html[data-theme="dark"] .e-badge.prev-badge.past { background:var(--chip-bg); color:var(--chip-ink); }
    /* 「空いている人」の「◀ 前の月／次の月 ▶」（絞り込みバーの外にあるので上の .ent-filter が効かない） */
    html[data-theme="dark"] .wc-bar .f-today { background:var(--surface-3); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .wc-bar .f-today:hover { background:var(--surface-hover); }
    html[data-theme="dark"] .ent-note { color:var(--muted); }
    html[data-theme="dark"] .ent-remark { background:var(--surface-2); color:var(--ink); border-color:var(--field-line); }
    /* 月ごと */
    html[data-theme="dark"] .month-head { color:var(--ink); }
    html[data-theme="dark"] .month-head .cnt { color:var(--muted); }
    html[data-theme="dark"] .month-head.past { border-left-color:#4a5058; color:var(--muted); }
    html[data-theme="dark"] .mrow { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .mrow-date { color:var(--muted); }
    html[data-theme="dark"] .mrow-name { color:var(--ink); }
    html[data-theme="dark"] .mrow-mini { color:var(--muted); }
    html[data-theme="dark"] .mrow-mini b { color:var(--ink); }
    html[data-theme="dark"] .mrow-ent { border-top-color:var(--line); }
    html[data-theme="dark"] .ent-chip { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .ent-chip.assigned { background:var(--ok-soft); color:var(--ok-ink); }
    /* 月ごとの一覧表（スタッフ×案件） */
    html[data-theme="dark"] .mtx-legend { color:var(--muted); }
    html[data-theme="dark"] .mtx-wrap { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] table.mtx th,
    html[data-theme="dark"] table.mtx td { border-bottom-color:var(--line); border-right-color:var(--line); }
    html[data-theme="dark"] table.mtx thead th { background:var(--surface-2); color:var(--muted); }
    html[data-theme="dark"] table.mtx th.staffcol,
    html[data-theme="dark"] table.mtx td.staffcol { background:var(--panel); color:var(--ink); }
    html[data-theme="dark"] table.mtx th.entcol,
    html[data-theme="dark"] table.mtx td.entcol { background:var(--surface-2); }
    html[data-theme="dark"] table.mtx thead th.staffcol { background:var(--surface-2); color:var(--muted); }
    html[data-theme="dark"] table.mtx .coldate { color:var(--muted); }
    html[data-theme="dark"] table.mtx .colclient { color:var(--ink); }
    html[data-theme="dark"] table.mtx .colmeta { color:var(--muted); }
    html[data-theme="dark"] table.mtx td.totcol,
    html[data-theme="dark"] table.mtx th.totcol { background:var(--surface-2); }
    html[data-theme="dark"] table.mtx .m-asg { color:var(--ok-ink); }
    html[data-theme="dark"] table.mtx .m-tmp { background:var(--warn-soft); color:var(--warn-ink); border-color:var(--warn-line); }
    html[data-theme="dark"] table.mtx .m-ent { color:var(--warn-ink); }
    html[data-theme="dark"] table.mtx .m-none { color:var(--muted-dim); }
    html[data-theme="dark"] table.mtx .m-cal { background:var(--info-soft); color:var(--info-ink); border-color:#2c5070; }
    html[data-theme="dark"] table.mtx .m-ng { color:var(--danger-ink); }
    html[data-theme="dark"] table.mtx td.assignable:hover { background:var(--surface-hover); }
    html[data-theme="dark"] table.mtx td.is-tmp { background:var(--warn-soft); }
    html[data-theme="dark"] table.mtx td.is-fix { background:var(--ok-soft); }
    html[data-theme="dark"] table.mtx td.is-cal { background:var(--info-soft); }
    html[data-theme="dark"] table.mtx td.is-ng  { background:var(--danger-soft); }
    html[data-theme="dark"] table.mtx td.is-pub { background:#12302c; }
    html[data-theme="dark"] table.mtx .m-x { color:#c9a0a0; }
    html[data-theme="dark"] table.mtx .m-x:hover { color:var(--danger-ink); }
    html[data-theme="dark"] table.mtx tbody tr:hover td { background:var(--surface-3); }
    html[data-theme="dark"] table.mtx tbody tr:hover td.staffcol { background:var(--surface-hover); }
    html[data-theme="dark"] table.mtx tfoot td { background:var(--surface-2); color:var(--ink); }
    html[data-theme="dark"] .empty-note { color:var(--muted); }
    /* 「見本です」の帯（背景はHTMLに直書きなので、文字色だけ黒地向けに戻す） */
    html[data-theme="dark"] .mock-note { color:var(--ink); border-color:var(--line); }

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う（選択中・ポジション・ヨミ等の橙は灰へ）。
       ⚠ 緑＝確定／赤＝注意 の意味は変えない。⚠ 既定（ベージュ）の見た目は変えない。 */
    /* タブ */
    html[data-theme="orange"] .ent-tabs { border-bottom-color:var(--line); }
    html[data-theme="orange"] .ent-tab { color:#4b5563; }
    html[data-theme="orange"] .ent-tab:hover { color:var(--ink); }
    /* 絞り込みバー */
    html[data-theme="orange"] .ent-filter { border-color:var(--line); }
    html[data-theme="orange"] .ent-filter input[type=date],
    html[data-theme="orange"] .ent-filter input[type=text],
    html[data-theme="orange"] .ent-filter select { border-color:var(--field-line); color:var(--ink); }
    html[data-theme="orange"] .ent-filter .f-today { background:#f3f4f6; border-color:var(--field-line); color:#4b5563; }
    html[data-theme="orange"] .ent-filter .f-today:hover { background:#e5e7eb; }
    html[data-theme="orange"] .ent-filter .f-label { color:var(--muted); }
    html[data-theme="orange"] .ent-filter .f-check { color:#4b5563; }
    /* 日付チップ。押している日は「灰のべた塗り」＝橙は「仮」に取っておく */
    html[data-theme="orange"] .day-chip { border-color:var(--line); color:var(--ink); }
    html[data-theme="orange"] .day-chip:hover { background:var(--surface-hover); }
    html[data-theme="orange"] .day-chip .cn { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="orange"] .day-chip.clear { background:#f3f4f6; color:#4b5563; }
    html[data-theme="orange"] .day-chip.on { background:#6b7280; border-color:#6b7280; }
    /* 数値カード */
    html[data-theme="orange"] .sum-card { border-color:var(--line); }
    html[data-theme="orange"] .sum-card .num { color:var(--ink); }
    html[data-theme="orange"] .sum-card .num.warn { color:#b91c1c; }
    html[data-theme="orange"] .sum-card .lbl { color:var(--muted); }
    html[data-theme="orange"] .sum-card .num .num-of { color:var(--muted); }
    /* 案件カード */
    html[data-theme="orange"] .ecase { border-color:var(--line); }
    html[data-theme="orange"] .ecase-date { color:#4b5563; }
    html[data-theme="orange"] .ecase-name { color:var(--ink); }
    html[data-theme="orange"] .ecase-client { color:var(--muted); }
    html[data-theme="orange"] .ecase-counts .c { color:#4b5563; }
    html[data-theme="orange"] .ecase-counts .c b { color:var(--ink); }
    html[data-theme="orange"] .ecase-counts .c.short b { color:#b91c1c; }
    /* バッジ類。緑＝確定・赤＝注意はそのまま。茶色は灰へ／調整中＝まだ決まっていない＝橙 */
    html[data-theme="orange"] .cat-体力 { background:#e5e7eb; color:#4b5563; }
    html[data-theme="orange"] .dt-badge { background:var(--chip-bg); color:var(--chip-ink); border-color:var(--line); }
    html[data-theme="orange"] .st-badge.todo { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="orange"] .st-badge.adj { background:#fff3e6; color:#b45309; }
    html[data-theme="orange"] .rec-badge.close { background:var(--chip-bg); color:var(--chip-ink); }
    /* エントリー者テーブル */
    html[data-theme="orange"] .ent-table th,
    html[data-theme="orange"] .ent-table td { border-bottom-color:var(--line); }
    html[data-theme="orange"] .ent-table th { color:var(--muted); }
    html[data-theme="orange"] .ent-table tr.assigned { background:var(--surface-2); }
    html[data-theme="orange"] .ent-table tr.fromcal td { background:var(--surface-2); }
    /* 空いている人カレンダー */
    html[data-theme="orange"] .wc-dow { color:var(--muted); }
    html[data-theme="orange"] .wc-cell { border-color:var(--line); }
    html[data-theme="orange"] .wc-d { color:#4b5563; }
    html[data-theme="orange"] .wc-cases a { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="orange"] .wc-p { color:var(--ink); }
    /* エントリー済み＝藍（下の表の「空」と同じ藍にそろえる） */
    html[data-theme="orange"] .wc-p.ent { color:#4338ca; }
    html[data-theme="orange"] .wc-p.asg { color:var(--muted); }
    html[data-theme="orange"] .wc-none { color:var(--muted); }
    /* レベル・ポジション・状態（意味のない橙・茶は灰へ） */
    html[data-theme="orange"] .e-lv.mid { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="orange"] .e-lv.vet { background:#e5e7eb; color:#4b5563; }
    html[data-theme="orange"] .e-pos { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="orange"] .e-stat.waiting { color:var(--muted); }
    html[data-theme="orange"] .ent-note { color:#4b5563; }
    html[data-theme="orange"] .ent-remark { border-color:var(--field-line); }
    /* 月ごと */
    html[data-theme="orange"] .month-head { color:var(--ink); }
    html[data-theme="orange"] .month-head .cnt { color:var(--muted); }
    html[data-theme="orange"] .month-head.past { border-left-color:#d1d5db; color:var(--muted); }
    html[data-theme="orange"] .mrow { border-color:var(--line); }
    html[data-theme="orange"] .mrow-date { color:#4b5563; }
    html[data-theme="orange"] .mrow-name { color:var(--ink); }
    html[data-theme="orange"] .mrow-mini { color:#4b5563; }
    html[data-theme="orange"] .mrow-mini b { color:var(--ink); }
    html[data-theme="orange"] .mrow-ent { border-top-color:var(--line); }
    html[data-theme="orange"] .ent-chip { background:var(--chip-bg); color:var(--chip-ink); }
    /* 月ごとの一覧表（スタッフ×案件）。見出し・貼り付く列・集計列・合計行 */
    html[data-theme="orange"] .mtx-legend { color:#4b5563; }
    html[data-theme="orange"] .mtx-wrap { border-color:var(--line); }
    html[data-theme="orange"] table.mtx th,
    html[data-theme="orange"] table.mtx td { border-bottom-color:var(--line); border-right-color:var(--line); }
    html[data-theme="orange"] table.mtx thead th { background:#f3f4f6; color:#4b5563; }
    html[data-theme="orange"] table.mtx thead th.staffcol { background:#f3f4f6; }
    html[data-theme="orange"] table.mtx th.entcol,
    html[data-theme="orange"] table.mtx td.entcol { background:var(--surface-2); }
    html[data-theme="orange"] table.mtx td.totcol,
    html[data-theme="orange"] table.mtx th.totcol { background:var(--surface-2); }
    html[data-theme="orange"] table.mtx .coldate { color:#4b5563; }
    html[data-theme="orange"] table.mtx .colclient { color:var(--ink); }
    html[data-theme="orange"] table.mtx .colmeta { color:var(--muted); }
    /* 仮＝橙／エントリー中＝藍。同じ色だと「もう置いた人」か「応募してくれた人」か読み取れない */
    html[data-theme="orange"] table.mtx .m-tmp { background:#fff3e6; color:#b45309; border-color:#f0c98a; }
    html[data-theme="orange"] table.mtx .m-ent { color:#4338ca; }
    html[data-theme="orange"] table.mtx .m-none { color:var(--muted); }
    html[data-theme="orange"] table.mtx td.is-tmp { background:#fff3e6; }
    /* マウスを乗せただけの印は「面」ではなく「枠」で出す（面だと仮を置いたように見える）。
       枠だけにすると、そのマスがいま何色か（仮・確定・空・NG・公開済み）が消えるので、下で戻す。 */
    html[data-theme="orange"] table.mtx td.assignable:hover { background:transparent; outline:2px solid var(--brand); }
    html[data-theme="orange"] table.mtx td.assignable.is-tmp:hover { background:#fff3e6; }
    html[data-theme="orange"] table.mtx td.assignable.is-fix:hover { background:#eaf3ea; }
    html[data-theme="orange"] table.mtx td.assignable.is-cal:hover { background:#f8f9ff; }
    html[data-theme="orange"] table.mtx td.assignable.is-ng:hover  { background:#fdf3f3; }
    html[data-theme="orange"] table.mtx td.assignable.is-pub:hover { background:#dceee9; }
    html[data-theme="orange"] table.mtx .m-x { color:var(--muted); }
    html[data-theme="orange"] table.mtx .m-x:hover { color:#b91c1c; }
    html[data-theme="orange"] table.mtx tbody tr:hover td { background:var(--surface-2); }
    html[data-theme="orange"] table.mtx tbody tr:hover td.staffcol { background:#f3f4f6; }
    html[data-theme="orange"] table.mtx tfoot td { background:var(--surface-2); color:var(--ink); }
    html[data-theme="orange"] .empty-note { color:var(--muted); }
  
  /* ⚠ 左に貼り付く氏名列が、会社カラーでは面と同色になって境目が消える。
     面を一段変え、右に境界線を足す（2026-09-09 エンジニア点検）。 */
  html[data-theme="orange"] table.mtx th.staffcol,
  html[data-theme="orange"] table.mtx td.staffcol { background: var(--panel); border-right: 1px solid var(--line); }
  html[data-theme="orange"] table.mtx thead th.staffcol { background: var(--surface-2); }
  html[data-theme="orange"] table.mtx tbody tr:hover td.staffcol { background: var(--surface-hover); }
</style>
@endverbatim
@endpush

@section('content')
      {{-- 拠点の切替（管理者以上だけ表示。一般社員は自拠点固定＝スイッチは出ない） --}}
      @include('partials.office_switch')
      @if ($officeScope)
        <p class="mock-note" style="background:var(--panel);">
          <b>{{ $officeScope }}</b>の案件だけを表示しています（{{ $officeScope }}に共有された他拠点の案件も含みます）。
        </p>
      @endif
      {{-- エントリー一覧をCSVで落とす（2026-10-21 baba要望）。拠点は画面と同じものを渡す。1行＝案件×エントリーした人。 --}}
      <p style="margin:6px 0 10px; font-size:13px;">
        <a href="/entries/export.csv{{ request()->filled('office') ? '?office='.urlencode((string) request()->query('office')) : '' }}">⬇ エントリー一覧をCSVでダウンロード</a>
        <span style="color:var(--muted); font-size:12px;">（1行＝案件 × エントリーした人。Excelで開けます）</span>
      </p>
@verbatim
      <div class="mock-note">
        <b>どの案件に、誰がエントリー（希望）してくれているか</b>を確認する画面です（DBの本物データ）。<br>
        上の「この日から」で表示開始日を選べます。<b>日付のボタンは、いくつでも選べます</b>（前後の日も一緒に見ながらアサインできます）。<b>「案件ごと」</b>＝案件単位の候補者一覧／<b>「月ごと」</b>＝スタッフ（縦）×案件（横）の一覧表／<b>「空いている人」</b>＝カレンダーの日付に、その日<b>終日〇</b>を出しているスタッフの名前が並びます。<br>
        ⚠ <b>「案件ごと」には2種類の人が並びます。</b><span class="e-src ent">🙋 エントリー</span>＝その案件に手を挙げてくれた人／<span class="e-src cal">📅 空いてる</span>＝その案件には応募していないが、<b>その日を「終日〇」にしている</b>人（声を掛ける候補）。
        <b>先に「エントリー」の人が並びます。</b>「出どころ」「スタッフ名」でも絞れます。
      </div>

      <!-- 見方の切替タブ -->
      <div class="ent-tabs">
        <button class="ent-tab active" id="tab-bycase"  onclick="switchView('bycase')">📋 案件ごと</button>
        <button class="ent-tab"        id="tab-bymonth" onclick="switchView('bymonth')">🗓 月ごと</button>
        <button class="ent-tab"        id="tab-wishcal" onclick="switchView('wishcal')">📅 空いている人</button>
        <button class="ent-tab"        id="tab-feed"    onclick="switchView('feed')">🆕 新着（来た順）</button>
      </div>

      <!-- 絞り込み -->
      <div class="ent-filter">
        <span class="f-label">この日から：</span>
        <input type="date" id="fFromDate" onchange="render()">
        <button type="button" class="f-today" onclick="resetFromToday()">今日から</button>
        <!-- 日ごとに調べるための絞り込み（2026-09-07 baba要望）。
             「この日から」は開始日を決めるだけなので、1日だけを見たいときに使えなかった。 -->
        <span class="f-label" style="margin-left:6px;">この日だけ：</span>
        <input type="date" id="fOnDate" onchange="onDateBoxChanged()">
        <button type="button" class="f-today" onclick="pickDay('')">解除</button>
        <span class="f-label" style="margin-left:6px;">絞り込み：</span>
        <input type="text" id="fKeyword" placeholder="案件名・会社名で検索" oninput="render()">
        <input type="text" id="fStaff" placeholder="スタッフ名で検索" oninput="render()">
        <select id="fSrc" onchange="render()">
          <option value="">出どころ：すべて</option>
          <option value="entry">エントリーした人だけ</option>
          <option value="cal">その日 空いている人だけ</option>
        </select>
        <!-- 月ごとの表で、関係のない人の行をまとめて隠す（2026-09-07 baba要望）。
             ⚠ 「この日だけ」と組み合わせると、その日に関係する人だけの表になる。 -->
        <label class="f-check" title="月ごとの表で「・（何もなし）」と「✕（NG）」しかない人の行を隠します。「この日だけ」と一緒に使うと、その日の関係者だけになります。">
          <input type="checkbox" id="fOnlyRelated" onchange="render()"> 関係者だけ（月ごと）
        </label>
        <select id="fRecruit" onchange="render()">
          <option value="">募集状態：すべて</option>
          <option value="open">募集中のみ</option>
          <option value="close">締切のみ</option>
        </select>
        <select id="fPos" onchange="render()">
          <option value="">できるポジション：すべて</option>
          <option value="D">D（ディレクター）</option>
          <option value="OP">OP（音響）</option>
          <option value="MC">MC（司会）</option>
          <option value="FC">FC（巡回）</option>
          <option value="CK">CK（チェッカー）</option>
          <option value="軍師・サポーター">軍師・サポーター</option>
          <option value="受付">受付</option>
        </select>
      </div>

      <!-- 日付を押すだけで1日ずつ絞れる並び（2026-09-07 baba要望）。
           「この日だけ」に日付を打ち込むのは手間なので、案件がある日をボタンで出す。 -->
      <div class="day-chips" id="dayChips"></div>

      <!-- サマリー -->
      <div class="ent-summary" id="summary"></div>

      <!-- 案件ごと -->
      <div class="view active" id="view-bycase"></div>

      <!-- 月ごと -->
      <div class="view" id="view-bymonth"></div>

      <!-- 空いている人（カレンダー） -->
      <div class="view" id="view-wishcal"></div>
@endverbatim

      {{-- 新着（来た順）。2026-09-10 に独立画面 `/entry-feed` からこのタブへ引っ越した。
           ⚠ この中身はサーバーで作る（他の3つのタブは画面のJSが作る）。期間や絞り込みを押すと
              `?view=feed` を付けて開き直す＝押した先でもこのタブのままになる。 --}}
      <div class="view" id="view-feed">
        @include('partials.entry_feed_panel')
      </div>
@verbatim

      <p class="muted" style="font-size:11.5px; margin:14px 0 0;">
        ※ <b>アサイン済み</b>＝すでにその案件のメンバーに入れた人。<b>エントリー中</b>＝希望はくれたがまだ未割当の人。<br>
        ※ 募集状態は「確定／必要人数を満たした」案件を<b>締切</b>、それ以外を<b>募集中</b>として表示しています。
      </p>
@endverbatim
@endsection

@push('scripts')
<!-- 共通の案件データ（全画面で同じものを読む） -->
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
<!-- 名前プールは DB（people のスタッフ）から渡す。NAME_POOL の単一ソース。 -->
<script>window.ECS_STAFF_POOL = @json($staffPool);</script>
<!-- DBの案件＋応募者（実データ）。空のときは見本cases.jsにフォールバック。 -->
<script>window.ECS_ENTRIES_CASES = @json($entriesCases ?? []);</script>
{{-- 日付ごとの「終日〇を出しているスタッフ」（2026-09-03 baba要望）。
     ⚠ 出す人の決まりは日別ボードの希望者カラムとそろえてある（スタッフだけ・在籍中・自拠点）。
     正本は App\Support\ShiftWish と AssignBoardController::wishCalendar。 --}}
<script>window.ECS_WISH_CAL = @json($wishCalendar ?? []);</script>
<!-- DBに案件があるか（拠点で絞って0件になっても見本データに戻さないための旗）。 -->
<script>window.ECS_USINGDB = @json($usingDb ?? null);</script>
<!-- エントリー一覧「月ごと」からのアサイン保存（A案）用。 -->
<script>
  window.ECS_ASSIGN_URL = '/entries/assign';
  window.ECS_CSRF = '{{ csrf_token() }}';
</script>
@verbatim
<script>
  // ===== 仮データ生成（assign.html と同じ作り） =====
  // 名前プールは DB（window.ECS_STAFF_POOL）を優先。空のときだけ下のベタ書きを使う（保険）。
  const NAME_POOL = (window.ECS_STAFF_POOL && window.ECS_STAFF_POOL.length) ? window.ECS_STAFF_POOL : [
    '高橋 由依','伊藤 健','渡辺 さくら','鈴木 美咲','山田 涼','松本 美優','井上 大輝','木村 拓海',
    '林 美月','清水 陽','森 結菜','佐藤 健太','池田 莉子','橋本 颯','石川 葵','近藤 樹',
    '山本 翔太','中村 彩','小林 蓮','加藤 結衣','吉田 大和','斎藤 楓','岡田 悠','前田 凛',
    '藤田 海','後藤 蓮','長谷川 葵','村上 陽菜','遠藤 樹','坂本 美羽','青木 駿','西村 杏',
    '福田 翼','太田 七海','三浦 一','藤井 結','金子 蒼','中島 心','原田 楓','和田 凪'
  ];
  const POS_PATTERN = ['D','MC','OP','FC','FC','FC','受付','CK','軍師・サポーター','FC','受付','FC','CK','FC','受付','FC','FC','FC','受付','CK'];
  const LVS = ['vet','mid','mid','new','mid','vet','new','mid','new','vet','mid','new'];
  const lvLabel = { new:'新人', mid:'中堅', vet:'ベテラン' };
  const KEY_POS = ['D','OP','MC','軍師・サポーター'];   // 経験者向け（青タグ）
  const DOW = ['日','月','火','水','木','金','土'];

  function seedOf(id){ let s = 0; for (const ch of id) s += ch.charCodeAt(0); return s; }

  // その案件にエントリー（希望）してくれた人たち（必要数より少し多め）
  // 先頭 filled 名は「アサイン済み」、それ以降は「エントリー中（未割当）」
  function entrantsOf(c){
    // DBの案件（応募者の実データ）があればそれを使う。見本のときだけ下で合成する。
    if (Array.isArray(c.entrants)) return c.entrants;
    const seed  = seedOf(c.id);
    const total = c.need + 4;
    const arr = [];
    for (let i = 0; i < total; i++){
      arr.push({
        no: i + 1,
        name: NAME_POOL[(seed + i) % NAME_POOL.length],
        lv:   LVS[i % LVS.length],
        pos:  POS_PATTERN[i] || 'FC',
        assigned: i < c.filled
      });
    }
    return arr;
  }

  // 日付関連
  function caseDate(off){ return window.ECS_caseDate(off); }
  function isoOf(d){ const m=String(d.getMonth()+1).padStart(2,'0'), dd=String(d.getDate()).padStart(2,'0'); return d.getFullYear()+'-'+m+'-'+dd; }
  function dateLabel(off){ const d = caseDate(off); return (d.getMonth()+1) + '/' + d.getDate() + '（' + DOW[d.getDay()] + '）'; }
  function ymKey(off){ const d = caseDate(off); return d.getFullYear() + '-' + (d.getMonth()+1); }
  function ymLabel(off){ const d = caseDate(off); return d.getFullYear() + '年 ' + (d.getMonth()+1) + '月'; }

  // 案件の呼び名＝「企業名／案件名」（2026-09-09 baba要望）。
  // ⚠ 案件名だけだと同じコンテンツ名が並んで、どのお客様の案件か分からない
  //   （「謎解き」が何本も横に並ぶ）。企業名を必ず添えて見分けられるようにする。
  function caseLabel(c){ return (c.client ? window.ecsSama(c.client) + '／' : '') + (c.name || ''); }

  // 募集状態（モック簡易ルール）：確定 or 必要人数を満たした → 締切／それ以外 → 募集中
  function recruitState(c){
    if (c.status === '確定' || c.filled >= c.need) return 'close';
    return 'open';
  }

  // 募集対象の案件だけ（募集する・下書きでない）。過去/未来の絞りは「この日から」で行う（passFilter）。
  // DBの案件リスト（ECS_ENTRIES_CASES）があればそれを使い、空なら見本cases.jsにフォールバック。
  function targetCases(){
    // ※ 旗（ECS_USINGDB）が立っていれば、DBの結果が0件でも見本には戻さない（拠点で絞った0件をそのまま見せる）。
    const usingDb = (window.ECS_USINGDB !== undefined && window.ECS_USINGDB !== null)
      ? !!window.ECS_USINGDB
      : !!(window.ECS_ENTRIES_CASES && window.ECS_ENTRIES_CASES.length);
    const src = usingDb ? (window.ECS_ENTRIES_CASES || []) : window.ECS_CASES;
    return src
      .filter(c => c.recruit && !c.draft)
      .sort((a,b) => a.off - b.off);
  }

  let currentView = 'bycase';
  function switchView(v){
    currentView = v;
    ['bycase', 'bymonth', 'wishcal', 'feed'].forEach(k => {
      document.getElementById('tab-' + k).classList.toggle('active', v === k);
      document.getElementById('view-' + k).classList.toggle('active', v === k);
    });
    // 開いているタブをURLにも残す（2026-09-10）。
    // ⚠ 新着タブの期間ボタンは「いまのURL＋days」で開き直すので、ここでURLを直しておかないと
    //    タブを押しただけの状態から期間を押したときに「案件ごと」へ戻ってしまう。
    try {
      const u = new URL(window.location.href);
      if (v === 'bycase') { u.searchParams.delete('view'); } else { u.searchParams.set('view', v); }
      history.replaceState(null, '', u.toString());
    } catch (e) {}
    // 新着タブの中身はサーバーが作って置いてあるので、画面のJSで作り直す必要はない。
    if (v !== 'feed') render();
    else { try { filterFeed(); } catch (e) {} }   // 行を隠すだけ（上の絞り込みを新着にも効かせる）
  }

  function esc(s){ return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function escAttr(s){ return esc(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }

  // 絞り込みを通すか
  function passFilter(c){
    const from = document.getElementById('fFromDate').value;   // "YYYY-MM-DD"（空なら制限なし）
    const days = daysFilter();                                  // 見たい日（複数・空なら制限なし）
    const kw  = window.ecsNoSama(document.getElementById('fKeyword').value);   // 「〇〇様」と打っても見つかる（2026-12-10）
    const rec = document.getElementById('fRecruit').value;
    const pos = document.getElementById('fPos').value;
    const iso = isoOf(caseDate(c.off));
    // 日を選んでいるときは、そちらが優先（「この日から」は無視する）。
    // ⚠ 2つとも効かせると、選んだ日なのに何も出ないことがあって壊れて見える。
    if (days.size) { if (!days.has(iso)) return false; }
    else if (from && iso < from) return false;                  // 選んだ日より前は出さない
    if (kw && !((c.name || '').includes(kw) || (c.client || '').includes(kw))) return false;
    if (rec && recruitState(c) !== rec) return false;
    if (pos && !entrantsOf(c).some(e => e.pos === pos)) return false;
    // スタッフ名・出どころの絞り込みは「その人が居る案件だけ出す」形で効かせる。
    if (!visibleEntrants(c).length && (staffFilter() || srcFilter())) return false;
    return true;
  }
  // 「今日から」ボタン：表示開始日を今日に戻す
  function resetFromToday(){
    document.getElementById('fFromDate').value = isoOf(caseDate(0));
    pickedDays.clear();
    syncOnDateBox();
    render();
  }

  // ===== スタッフ名・出どころの絞り込み（2026-09-07 baba要望）=====
  // ⚠ 表に出す人だけを絞る。元のデータ（c.entrants）は減らさない
  //   （減らすと「エントリー◯名」の数まで変わって、実際の応募数が分からなくなる）。
  // ===== 見たい日（複数）=====
  // ⚠ 日付の絞り込みの**正本はこの1つ**。日付ボタンも「この日だけ」の欄も、ここに入れるだけにする。
  //   2か所で別々に絞ると必ず食い違う。
  // ⚠ 前後の日を見ながらアサインしたい（連勤・移動を見る）ので、**いくつでも選べる**
  //   （2026-09-07 baba要望）。空＝すべての日。
  const pickedDays = new Set();

  function daysFilter(){ return pickedDays; }
  // 「この日だけ」の欄には1日しか入らないので、1日だけ選んでいるときだけ表示をそろえる。
  function syncOnDateBox(){
    const el = document.getElementById('fOnDate');
    el.value = (pickedDays.size === 1) ? Array.from(pickedDays)[0] : '';
  }

  function staffFilter(){ return (document.getElementById('fStaff').value || '').trim(); }
  function srcFilter(){ return document.getElementById('fSrc').value || ''; }
  // 月ごとの表に出す人。⚠ エントリーした人だけでなく「その日 空いている人」も出す
  //   （2026-09-07 baba要望）。マスの印で見分けられるようにしてある：
  //     〇＝エントリー中／空＝カレンダーで終日〇なだけ（まだ応募していない）／仮・✓＝アサイン済み。
  //   絞り込み（スタッフ名・出どころ）は「案件ごと」と同じものを効かせる。
  function monthEntrants(c){ return visibleEntrants(c); }
  function visibleEntrants(c){
    const nm = staffFilter(), src = srcFilter();
    return entrantsOf(c).filter(e =>
      (!nm  || (e.name || '').includes(nm)) &&
      (!src || (e.src || 'entry') === src));
  }
  // 出どころの印。⚠ エントリー（案件に手を挙げた）と、カレンダーの〇（その日は働ける）は別の入力。
  //   混ぜて出すと、声を掛ける優先度を取り違える。
  function srcTag(e){
    return (e.src === 'cal')
      ? '<span class="e-src cal" title="この案件には応募していませんが、稼働希望カレンダーでその日を「終日〇」にしています">📅 空いてる</span>'
      : '<span class="e-src ent" title="この案件に「エントリーする」を押してくれた人です">🙋 エントリー</span>';
  }
  // 連日イベントで、その人が何日エントリーしているか（2026-10-16 baba要望）。
  // 全日＝緑「🗓 全4日」／一部＝橙「🗓 4日中2日（11/5・11/6）」／1日もなし＝出さない。
  // ⚠ 「全日」はリハ日・前日設営・予備日も含めた全部の日（c.groupDays）で数える＝スタッフ画面と同じ。
  //   本番だけで数えると、リハに来ない人まで「全日」に見える（2026-10-16 baba）。
  function groupTotal(c){ return (c.groupDays || []).length; }
  // 日の並び（リハ 11/24・1日目 12/29 …）。見出しの title に出す。
  // この案件が同じイベントの中で何と呼ばれるか（「1日目」「本番」「リハ」など）。
  // ⚠ c.series はリハ日の行では空なので、groupDays から数える。
  function groupLabelOf(c){
    let n = 0, out = '';
    const mains = (c.groupDays || []).filter(g => (g.type || '本番') === '本番').length;
    (c.groupDays || []).forEach(g => {
      const isMain = (g.type || '本番') === '本番';
      if (isMain) n++;
      if (g.id === c.id) out = isMain ? (mains > 1 ? n + '日目' : '本番') : g.type;
    });
    return out;
  }
  function groupDaysText(c){
    let n = 0;
    const mains = (c.groupDays || []).filter(g => (g.type || '本番') === '本番').length;
    return (c.groupDays || []).map(g => {
      const isMain = (g.type || '本番') === '本番';
      if (isMain) n++;
      return (isMain ? (mains > 1 ? n + '日目' : '本番') : g.type) + ' ' + g.md;
    }).join('・');
  }
  // 見出しの札：連日（本番が複数日）なら「🗓 連日 1日目／本番2日＋リハ」、本番1日＋リハ日などなら「🗓 本番1日＋リハ（全2日）」。
  function groupBadge(c){
    if (!c.groupDays) return '';
    const subs = Array.from(new Set(c.groupDays.filter(g => (g.type || '本番') !== '本番').map(g => g.type)));
    // 例：「🗓 連日 1日目／本番2日＋リハ」「🗓 連日 リハ／本番2日＋リハ」「🗓 前日設営／本番1日＋前日設営」
    const mains = c.groupDays.filter(g => (g.type || '本番') === '本番').length;
    const text = '🗓 ' + (mains > 1 ? '連日 ' : '') + groupLabelOf(c) + '／本番' + mains + '日'
      + (subs.length ? '＋' + subs.join('・') : '');
    return `<span class="e-badge series-badge" title="同じイベントの日：${escAttr(groupDaysText(c))}">${esc(text)}</span>`;
  }
  // リピート（2026-11-16 小沼さん）：同じお客様の前回の案件があるときの札と、前回も入った人の印。
  // ⚠ 前回かどうかはサーバーが決める（正本＝App\Support\RepeatHistory）。ここで判定しない。
  function repeatBadge(c){
    if (!c.repeatPrev) return '';
    // 何回目のリピートかも出す（2026-11-25 小沼さん）。回数は月で数える（同じ月の2案件・連日は1回）。
    const nth = c.repeatCount ? ` ${c.repeatCount}回目` : '';
    // 前回のD・MC（2026-11-25 小沼さん）。文はサーバーが作る（正本＝RepeatHistory::roleText）。
    const rr = c.repeatRoles || {};
    return `<span class="e-badge prev-badge" title="リピート：同じお客様の案件が今回で${escAttr(String(c.repeatCount || ''))}回目です。「🔁」が付いている人は、このお客様の案件に入ったことがあります${rr.all ? '&#10;これまでのD・MC：&#10;' + escAttr(rr.all).replace(/\n/g, '&#10;') : ''}">🔁 リピート${nth}（前回 ${esc(c.repeatPrev)}${rr.prev ? '・' + esc(rr.prev) : ''}）</span>`;
  }
  // 人ごとの印（2026-11-25 小沼さん）：このお客様の案件に入ったことがある人ぜんぶに出す。
  // 前回も入った人＝「🔁 前回も」（2回以上なら「・計○回」）／前回は入っていないが前に入った人＝「🔁 過去○回」。
  function prevTag(c, e){
    const n = e.prevCount || 0;
    if (e.prev) {
      return ` <span class="e-badge prev-badge" title="前回（${escAttr(c.repeatPrev || '')}）もこのお客様の案件に入りました。これまでに${n || 1}回">🔁 前回も${n > 1 ? '・計' + n + '回' : ''}</span>`;
    }
    if (n > 0) {
      return ` <span class="e-badge prev-badge past" title="前回（${escAttr(c.repeatPrev || '')}）は入っていませんが、このお客様の案件にこれまで${n}回入りました">🔁 過去${n}回</span>`;
    }
    return '';
  }
  function seriesTag(c, e){
    if (!c.groupDays) return '';
    const on = e.seriesOn || [];
    if (!on.length) return '';
    const total = groupTotal(c);
    return on.length >= total
      ? `<br><span class="e-series all" title="連日イベントの全日程にエントリーしています">🗓 全${total}日</span>`
      : `<br><span class="e-series part" title="連日イベントのうち、エントリーしている日">🗓 ${total}日中${on.length}日（${esc(on.join('・'))}）</span>`;
  }

  // 状態バッジ
  function stateBadge(c){
    const map = { todo:['todo','未着手'], adj:['adj','調整中'], fix:['fix','確定'], pub:['pub','公開済'] };
    const m = map[c.state] || ['todo','未着手'];
    return `<span class="e-badge st-badge ${m[0]}">${m[1]}</span>`;
  }
  function recBadge(c){
    return recruitState(c) === 'open'
      ? '<span class="e-badge rec-badge open">募集中</span>'
      : '<span class="e-badge rec-badge close">締切</span>';
  }
  function posTag(p){
    const key = KEY_POS.includes(p) ? ' key' : '';
    return `<span class="e-pos${key}">${esc(p)}</span>`;
  }

  // ===== 描画 =====
  // ===== 日付を押すだけで1日ずつ絞る（2026-09-07 baba要望）=====
  // ⚠ ここに出すのは「案件がある日」だけ。案件が無い日を並べても押す意味がない。
  // ⚠ 日付の絞り込みそのものは「この日だけ」（fOnDate）が正本。このボタンはその値を入れるだけ
  //   ＝2か所で別々に絞ると必ず食い違う。
  function dayChipsSource(){
    const from = document.getElementById('fFromDate').value;
    const days = {};
    targetCases().forEach(c => {
      if (c.archived) return;
      const iso = isoOf(caseDate(c.off));
      if (from && iso < from) return;          // 「この日から」より前は出さない
      days[iso] = (days[iso] || 0) + 1;
    });
    // ⚠ 多すぎると押しにくいので、近い日から60日ぶんまで。
    return Object.keys(days).sort().slice(0, 60).map(iso => ({ iso: iso, count: days[iso] }));
  }

  function renderDayChips(){
    const box = document.getElementById('dayChips');
    if (!box) return;
    const list = dayChipsSource();
    if (!list.length){ box.innerHTML = ''; return; }
    box.innerHTML = '<span class="f-label">見たい日（いくつでも選べます）：</span>'
      + '<button type="button" class="day-chip nav" onclick="stepDay(-1)" title="1つ前の（案件がある）日へ">◀</button>'
      + list.map(function (d) {
          const dt = new Date(d.iso.slice(0,4), Number(d.iso.slice(5,7)) - 1, Number(d.iso.slice(8,10)));
          const dow = DOW[dt.getDay()];
          const cls = 'day-chip' + (pickedDays.has(d.iso) ? ' on' : '')
            + (dt.getDay() === 0 ? ' sun' : (dt.getDay() === 6 ? ' sat' : ''));
          return '<button type="button" class="' + cls + '" onclick="pickDay(\'' + d.iso + '\')"'
            + ' title="' + d.iso + ' を見たい日に足します（もう一度押すと外します）。いくつでも選べます">'
            + (dt.getMonth()+1) + '/' + dt.getDate() + '<span class="dw">' + dow + '</span>'
            + '<span class="cn">' + d.count + '</span></button>';
        }).join('')
      + '<button type="button" class="day-chip nav" onclick="stepDay(1)" title="1つ次の（案件がある）日へ">▶</button>'
      + (pickedDays.size
          ? '<button type="button" class="day-chip around" onclick="addAroundDays()" title="いま選んでいる日の前後（案件がある日）も一緒に出します。連勤や移動を見ながらアサインするときに使います">＋前後の日も見る</button>'
            + '<button type="button" class="day-chip clear" onclick="pickDay(\'\')">すべての日に戻す（' + pickedDays.size + '日 選択中）</button>'
          : '');
  }

  // 日付を押す＝その日を「見たい日」に足す／もう一度押すと外す（いくつでも選べる）。
  function pickDay(iso){
    if (iso === '') { pickedDays.clear(); }
    else if (pickedDays.has(iso)) { pickedDays.delete(iso); }
    else { pickedDays.add(iso); }
    syncOnDateBox();
    render();
  }
  // 「この日だけ」の欄で日付を選んだとき＝その1日だけにする。
  function onDateBoxChanged(){
    const v = document.getElementById('fOnDate').value;
    pickedDays.clear();
    if (v) pickedDays.add(v);
    render();
  }
  // ◀ ▶ ＝「案件がある日」だけを1つずつ動く（何も無い日を素通りする）。
  // ⚠ 複数選んでいるときは、端の日を基準にして1日だけに戻す。
  function stepDay(n){
    const list = dayChipsSource().map(d => d.iso);
    if (!list.length) return;
    const sorted = Array.from(pickedDays).sort();
    const now = sorted.length ? sorted[n > 0 ? sorted.length - 1 : 0] : '';
    let i = list.indexOf(now);
    if (i < 0) { i = (n > 0) ? -1 : list.length; }
    const next = list[Math.min(list.length - 1, Math.max(0, i + n))];
    pickedDays.clear();
    pickedDays.add(next);
    syncOnDateBox();
    render();
  }
  // 選んでいる日の「前後1日（案件がある日）」も一緒に出す。
  // ⚠ 連勤・移動を見ながらアサインしたい、というご要望のためのもの（2026-09-07 baba）。
  function addAroundDays(){
    const list = dayChipsSource().map(d => d.iso);
    if (!list.length || !pickedDays.size) { alert('先に日付を1つ選んでください。'); return; }
    Array.from(pickedDays).forEach(function (iso) {
      const i = list.indexOf(iso);
      if (i < 0) return;
      if (i > 0) pickedDays.add(list[i - 1]);
      if (i < list.length - 1) pickedDays.add(list[i + 1]);
    });
    syncOnDateBox();
    render();
  }

  // ===== 新着タブにも、上の絞り込みを効かせる（2026-11-25 小沼さん「見たい日でしぼっても新着がしぼれない」）=====
  // ⚠ 新着の表はサーバーが作って置いてある＝作り直さず、合わない行を隠すだけ。
  //    効かせるのは「見たい日（開催日）」「案件名・会社名」「スタッフ名」の3つ。
  //    「この日から」は効かせない（はじめから今日が入っているので、何もしていないのに行が減って見えるため）。
  function filterFeed(){
    const rows = document.querySelectorAll('#view-feed tr.ef-row');
    if (!rows.length) return;
    const days = daysFilter();
    const kw = window.ecsNoSama(document.getElementById('fKeyword').value);
    const st = staffFilter();
    let shown = 0;
    rows.forEach(tr => {
      let ok = true;
      if (days.size && !days.has(tr.dataset.iso || '')) ok = false;
      if (ok && kw && !(tr.dataset.kw || '').includes(kw)) ok = false;
      if (ok && st && !(tr.dataset.staff || '').includes(st)) ok = false;
      tr.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    const filtering = days.size > 0 || !!kw || !!st;
    const empty = document.getElementById('efFilteredEmpty');
    if (empty) empty.style.display = (filtering && shown === 0) ? '' : 'none';
    const note = document.getElementById('efFilteredNote');
    if (note) {
      note.style.display = filtering ? '' : 'none';
      note.textContent = filtering
        ? '上の絞り込みで ' + rows.length + ' 件のうち ' + shown + ' 件を出しています（上の件数は絞る前の数です）。'
        : '';
    }
  }

  function render(){
    renderDayChips();
    try { filterFeed(); } catch (e) {}
    const list = targetCases().filter(passFilter);
    renderSummary(list);
    if (currentView === 'bycase') renderByCase(list);
    else if (currentView === 'wishcal') renderWishCal();
    else renderByMonth(list);
  }

  // ===== ③ 空いている人（カレンダー） =====
  // 2026-09-03 baba要望「カレンダーを見れば終日〇の人の名前が載っている、が理想」。
  // ⚠ 出す人の決まりはサーバー側（AssignBoardController::wishCalendar）が持つ。
  //   ここに条件を書き足さないこと（日別ボードの希望者カラムと食い違う）。
  let WISH_MONTH = null;   // 表示中の月（Date・1日）

  function wishMonthStart(){
    if (!WISH_MONTH) { const t = new Date(); WISH_MONTH = new Date(t.getFullYear(), t.getMonth(), 1); }
    return WISH_MONTH;
  }
  function wishMoveMonth(n){
    const m = wishMonthStart();
    WISH_MONTH = new Date(m.getFullYear(), m.getMonth() + n, 1);
    renderWishCal();
  }
  function wishIso(d){
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  // その日の案件名（カレンダーのマスの上に小さく出す＝誰を探しているのかが分かる）
  function wishCasesOn(iso){
    return targetCases().filter(c => !c.archived && isoOf(caseDate(c.off)) === iso);
  }

  // 曜日の見出し。並びは本人の設定（日曜はじまり／月曜はじまり）。
  // ⚠ 2026-09-15 まで「日月火水木金土」と直書きしていた＝ほかの画面と並びが食い違っていた。
  function wishDowHead(){
    return ECS_WEEK_ORDER().map(function(dw){
      const cls = 'wc-dow' + (dw === 0 ? ' wc-sun' : (dw === 6 ? ' wc-sat' : ''));
      return '<div class="' + cls + '">' + '日月火水木金土'[dw] + '</div>';
    }).join('');
  }

  function renderWishCal(){
    const box = document.getElementById('view-wishcal');
    if (!box) return;
    const cal = window.ECS_WISH_CAL || {};
    const m = wishMonthStart();
    const y = m.getFullYear(), mo = m.getMonth();
    const first = new Date(y, mo, 1);
    const last = new Date(y, mo + 1, 0);
    const todayIso = wishIso(new Date());

    let cells = '';
    // 先頭の空きマス（週のはじまりは本人の設定）。
    const lead = ECS_WEEK_LEAD(first.getDay());
    for (let i = 0; i < lead; i++) cells += '<div class="wc-cell wc-blank"></div>';
    for (let d = 1; d <= last.getDate(); d++) {
      const date = new Date(y, mo, d);
      const iso = wishIso(date);
      const people = cal[iso] || [];
      const dow = date.getDay();
      const free = people.filter(p => p.st === '').length;

      const cs = wishCasesOn(iso);
      const caseHtml = cs.length
        ? `<div class="wc-cases">${cs.map(c => `<a href="#ent-${c.id}" onclick="switchView('bycase')" title="${escAttr(c.name)}">${esc(c.name)}</a>`).join('')}</div>`
        : '';

      const names = people.length
        ? `<div class="wc-names">${people.map(p =>
            `<span class="wc-p ${p.st}" title="${escAttr(p.name + '（' + (lvLabel[p.lv] || '') + '／' + (p.pos || '—') + '）' + (p.st === 'asg' ? '・この日はもうアサイン済み' : (p.st === 'ent' ? '・この日の案件にエントリー済み' : '')))}">${esc(p.name)}</span>`
          ).join('')}</div>`
        : '<div class="wc-none">—</div>';

      cells += `<div class="wc-cell${iso === todayIso ? ' wc-today' : ''}${dow === 0 ? ' wc-sun' : ''}${dow === 6 ? ' wc-sat' : ''}">
          <div class="wc-head"><span class="wc-d">${d}</span>${people.length ? `<span class="wc-n" title="終日〇 ${people.length}名／まだ何も決まっていない人 ${free}名">${free}/${people.length}</span>` : ''}</div>
          ${caseHtml}${names}
        </div>`;
    }

    const total = Object.keys(cal).reduce((s, k) => s + cal[k].length, 0);
    box.innerHTML = `
      <div class="wc-bar">
        <button type="button" class="f-today" onclick="wishMoveMonth(-1)">◀ 前の月</button>
        <b>${y}年${mo + 1}月</b>
        <button type="button" class="f-today" onclick="wishMoveMonth(1)">次の月 ▶</button>
        <span class="muted" style="font-size:11.5px; margin-left:8px;">
          その日 <b>終日〇</b> を出しているスタッフの名前です。
          <span class="wc-p" style="margin:0 2px;">黒</span>＝まだ何も決まっていない／
          <span class="wc-p ent" style="margin:0 2px;">オレンジ</span>＝エントリー済み／
          <span class="wc-p asg" style="margin:0 2px;">グレー</span>＝もうアサイン済み。
          マスの右上は「声を掛けられる人数／終日〇の人数」。
        </span>
      </div>
      <div class="wc-grid">
        ${wishDowHead()}
        ${cells}
      </div>
      ${total ? '' : '<div class="empty-note">この先の稼働希望がまだ登録されていません。スタッフの方が「稼働希望」を出すと、ここに名前が並びます。</div>'}`;
  }


  function renderSummary(list){
    const totalEnt = list.reduce((s,c) => s + entrantsOf(c).length, 0);
    const totalAsg = list.reduce((s,c) => s + Math.min(c.filled, c.need), 0);
    const totalNeed = list.reduce((s,c) => s + c.need, 0);
    const shortCases = list.filter(c => recruitState(c) === 'open').length;
    document.getElementById('summary').innerHTML = `
      <div class="sum-card"><div class="num">${list.length}</div><div class="lbl">募集中・調整中の案件</div></div>
      <div class="sum-card"><div class="num">${totalEnt}</div><div class="lbl">エントリー総数（のべ）</div></div>
      <div class="sum-card"><div class="num">${totalAsg}<span class="num-of">/${totalNeed}</span></div><div class="lbl">アサイン済み／必要人数</div></div>
      <div class="sum-card"><div class="num ${shortCases?'warn':''}">${shortCases}</div><div class="lbl">まだ募集中の案件</div></div>`;
  }

  // その日の稼働希望（2026-09-03 baba要望）。'ok'＝終日〇／'ng'＝NG・希望休／その他＝出していない。
  // ⚠ エントリー（応募）と稼働希望カレンダーは**別の入力**。両方見ないと、
  //   手は挙げてくれたのにカレンダーはNG、という食い違いに気づけない。
  function wishTag(w){
    if (w === 'ok') return '<span class="e-wish ok" title="稼働希望カレンダーで、この日を終日〇にしています">終日〇</span>';
    if (w === 'ng') return '<span class="e-wish ng" title="⚠ エントリーはありますが、稼働希望カレンダーではこの日をNG（または希望休）にしています。本人に確かめてください">⚠ NG</span>';
    return '<span class="muted" title="この日の稼働希望を出していません（未定・未提出）">—</span>';
  }

  // ① 案件ごと
  function renderByCase(list){
    const box = document.getElementById('view-bycase');
    if (!list.length){ box.innerHTML = '<div class="empty-note">条件に合う案件がありません。</div>'; return; }
    box.innerHTML = list.map(c => {
      const all = entrantsOf(c);
      const ents = visibleEntrants(c);            // 絞り込み後（表に出す人）
      const entryCount = all.filter(e => (e.src || 'entry') === 'entry').length;
      const calCount = all.length - entryCount;
      const dt = (c.dayType && c.dayType !== '本番') ? `<span class="e-badge dt-badge">${esc(c.dayType)}</span>` : '';
      const sr = groupBadge(c);
      const fullCount = c.groupDays ? all.filter(e => (e.seriesOn || []).length >= groupTotal(c)).length : 0;
      const shortCls = c.filled < c.need ? ' short' : '';
      const rows = ents.map((e, i) => `
        <tr class="${e.assigned?'assigned':''}${(e.src === 'cal') ? ' fromcal' : ''}">
          <td>${i + 1}</td>
          <td>${esc(e.name)}${prevTag(c, e)}${seriesTag(c, e)}</td>
          <td>${srcTag(e)}</td>
          <td>${wishTag(e.wish)}</td>
          <td><span class="e-lv ${e.lv}">${lvLabel[e.lv]}</span></td>
          <td>${posTag(e.pos)}</td>
          <td><span class="e-stat ${e.assigned?'assigned':'waiting'}">${
            e.assigned ? '✓ アサイン済み'
                       : (e.src === 'cal' ? '未エントリー' : 'エントリー中')
          }</span></td>
          <td class="ent-note">${e.entryNote ? esc(e.entryNote) : '<span class="muted">—</span>'}</td>
          <td>${e.assigned
            ? `<input class="ent-remark" value="${escAttr(e.remark||'')}" placeholder="担当メモ" title="アサインの備考と同じ（他のアサイン画面と同期します）" onchange="saveEntryMemo('${c.id}','${e.id}', this.value)">`
            : '<span class="muted" style="font-size:11px;">アサインすると記入</span>'}</td>
          <td>${((e.src || 'entry') === 'entry' && e.id)
            ? `<button type="button" class="ent-withdraw" title="この人のエントリーを外します（アサインはそのまま）" onclick="withdrawEntry('${c.id}','${e.id}')">外す</button>`
            : ''}</td>
        </tr>`).join('');
      return `
        <div class="ecase" id="ent-${c.id}">
          <div class="ecase-head">
            <span class="ecase-date">${dateLabel(c.off)}</span>
            <span class="ecase-name">${esc(c.name)}</span>
            <span class="ecase-client">${esc(window.ecsSama(c.client))}</span>
            <span class="e-badge cat-${escAttr(c.cat)}">${esc(c.cat)}</span>
            ${dt} ${sr} ${repeatBadge(c)} ${recBadge(c)} ${stateBadge(c)}
          </div>
          <div class="ecase-counts">
            <span class="c">必要 <b>${c.need}</b>名</span>
            <span class="c">🙋 エントリー <b>${entryCount}</b>名</span>
            ${c.groupDays ? `<span class="c" title="${escAttr(groupDaysText(c))}">🗓 全${groupTotal(c)}日エントリー <b>${fullCount}</b>名</span>` : ''}
            <span class="c">📅 その日空いている <b>${calCount}</b>名</span>
            <span class="c${shortCls}">アサイン済み <b>${Math.min(c.filled,c.need)}</b>名</span>
            ${ents.length !== all.length ? `<span class="c filtered">絞り込み中：<b>${ents.length}</b>名を表示</span>` : ''}
          </div>
          <table class="ent-table">
            <thead><tr><th>No</th><th>名前</th><th>出どころ</th><th>その日の希望</th><th>区分</th><th>できるポジション</th><th>状態</th><th>本人メモ</th><th>担当メモ</th><th>エントリー</th></tr></thead>
            <tbody>${rows || '<tr><td colspan="10" class="muted" style="text-align:center;padding:14px 0;">絞り込みに合う人がいません。</td></tr>'}</tbody>
          </table>
        </div>`;
    }).join('');
  }

  // ② 月ごと ＝ スタッフ（縦）× 案件（横）の一覧表
  function renderByMonth(list){
    const box = document.getElementById('view-bymonth');
    if (!list.length){ box.innerHTML = '<div class="empty-note">条件に合う案件がありません。</div>'; return; }
    // 年月ごとにまとめる（日付順）
    const groups = [];
    const map = {};
    list.forEach(c => {
      const k = ymKey(c.off);
      if (!map[k]){ map[k] = { key:k, label:ymLabel(c.off), off:c.off, items:[] }; groups.push(map[k]); }
      map[k].items.push(c);
    });
    groups.sort((a,b) => a.off - b.off);
    const todayKey = caseDate(0).getFullYear() + '-' + (caseDate(0).getMonth()+1);

    const legend = '<div class="mtx-legend">見方：<span class="m-ent">〇</span> エントリー中'
      + '　<span class="m-tmp">仮</span> 仮アサイン　<span class="m-asg">✓</span> 確定'
      + '　<span class="m-none">・</span> 応募なし　<span class="m-lock">🔒</span> 確定＋公開済み（解除に確認）'
      + '　｜　縦＝スタッフ／横＝案件　｜　<b>クリックで 未→仮→確定（前に進むだけ）／外すのは「×」</b>'
      + '　｜　<span class="m-cal">空</span> その日「終日〇」（この案件には応募していない）'
      + '　<span class="m-ng">✕</span> ⚠ エントリーはあるが、その日はNG（希望休）</div>';

    box.innerHTML = legend + groups.map(g => {
      const past = caseDate(g.off) < caseDate(0) && g.key !== todayKey;
      const cases = g.items.slice().sort((a,b) => a.off - b.off);

      // この月の案件に関わるスタッフ（応募＋アサイン）を縦に並べる。名前をキーに集約。
      const staffMap = {}; let staffOrder = [];
      // ⚠ この表は「エントリーした人」だけ（2026-09-07）。カレンダーで〇なだけの人まで並べると
      //   ほとんど空っぽの行が大量に増えて、誰が応募してくれたのか読めなくなる。
      //   〇だけの人は「案件ごと」と「📅 空いている人」で見る。
      cases.forEach(c => monthEntrants(c).forEach(e => {
        if (!staffMap[e.name]){ staffMap[e.name] = { name:e.name, lv:e.lv, ent:0, cal:0, asg:0 }; staffOrder.push(e.name); }
        // ⚠ 「応募数」に数えるのはエントリーした人だけ。〇なだけの人まで数えると
        //   「何件応募してくれたか」が読めなくなる（空きの日数は別の列に出す）。
        if ((e.src || 'entry') === 'entry') staffMap[e.name].ent++; else staffMap[e.name].cal++;
        if (e.assigned) staffMap[e.name].asg++;
      }));

      // ⚠ 「関係者だけ」＝その月（この日だけを選んでいればその日）に、
      //   〇・空・仮・✓ が1つも無い人の行を隠す。「・」と「✕（NG）」しかない人が対象。
      //   ⚠ 隠すのは**行の表示だけ**。上の「応募数」などの数え方は変えない。
      if (document.getElementById('fOnlyRelated').checked) {
        const keep = {};
        cases.forEach(c => monthEntrants(c).forEach(e => {
          const live = (e.status === '確定') || (e.status === '仮') || (e.wish !== 'ng');
          if (live) keep[e.name] = true;
        }));
        staffOrder = staffOrder.filter(n => keep[n]);
      }

      if (!staffOrder.length){
        return `<div class="month-group"><div class="month-head ${past?'past':''}">${g.label}`
          + `<span class="cnt">（${cases.length}件）${past?' ・終了':''}</span></div>`
          + '<div class="empty-note" style="padding:16px;">'
          + (document.getElementById('fOnlyRelated').checked
              ? 'この条件に当てはまる人がいません。（「関係者だけ」を外すと、NGの人や関係のない人も出ます）'
              : 'この月はまだエントリーがありません。')
          + '</div></div>';
      }
      // その月まるごとの応募数（2026-10-07 baba要望）。日付で絞っていると上の「応募数」は
      // 選んだ日の分だけになるので、**その月ぜんぶでいくつエントリーしてくれたか**も並べて出す。
      // ⚠ 日付以外の絞り込み（キーワード・募集状態など）も外して、その月の案件ぜんぶで数える。
      // ⚠ 日付で絞っていないときは「応募数」とほぼ同じになるので、列は出さない。
      const showMonthAll = daysFilter().size > 0;
      const monthAll = {};
      if (showMonthAll) {
        targetCases().filter(c => ymKey(c.off) === g.key).forEach(c => entrantsOf(c).forEach(e => {
          if ((e.src || 'entry') === 'entry') monthAll[e.name] = (monthAll[e.name] || 0) + 1;
        }));
      }

      // 応募数の多い順（同数はアサイン数の多い順）
      staffOrder.sort((a,b) => staffMap[b].ent - staffMap[a].ent || staffMap[b].asg - staffMap[a].asg || staffMap[b].cal - staffMap[a].cal);

      // 案件ごとに「名前→エントリー情報（状態・スタッフID・役割）」の対応表を作る
      // st： 'fix'=確定 / 'tmp'=仮 / 'ent'=エントリー中（未アサイン）
      const caseStatus = cases.map(c => {
        const m = {};
        monthEntrants(c).forEach(e => {
          // ⚠ アサインが先。まだアサインされていない人を「✕（NG）／〇（エントリー）／空（〇なだけ）」に分ける。
          // ⚠ NG＝エントリーはくれたが、稼働希望カレンダーではその日を「NG・希望休」にしている人。
          //   これまで〇（エントリー中）と同じ見た目だったので、**気づかずアサインしていた**（2026-09-07）。
          const st = (e.status === '確定') ? 'fix'
                   : (e.status === '仮' ? 'tmp'
                   : (e.wish === 'ng' ? 'ng'
                   : ((e.src === 'cal') ? 'cal' : 'ent')));
          m[e.name] = { st: st, id: e.id, name: e.name, seriesOn: e.seriesOn || [], prev: !!e.prev, prevCount: e.prevCount || 0, entryNote: e.entryNote || '' };
        });
        return m;
      });

      // ヘッダー（案件を横に）
      let head = '<thead><tr><th class="staffcol">スタッフ</th>'
        + (showMonthAll
            ? '<th class="entcol" title="選んだ日の応募数">選んだ日<br>の応募</th><th class="entcol" title="その月ぜんぶの案件への応募数（日付の絞り込みに関係なく数えます）">月の<br>応募</th>'
            : '<th class="entcol">応募<br>数</th>');
      cases.forEach(c => {
        const all = entrantsOf(c);
        const entCnt = all.filter(e => (e.src || 'entry') === 'entry').length;
        const calCnt = all.length - entCnt;
        // ⚠ 企業名（お客様）を必ず出す。案件名だけだと同じコンテンツ名が横に並んで
        //   どの案件か分からない（2026-09-09 baba要望）。企業名が空のときだけ省く。
        head += `<th title="${escAttr(caseLabel(c))}"><span class="coldate">${dateLabel(c.off)}</span><br>`
          + (c.client ? `<span class="colclient" title="${escAttr(window.ecsSama(c.client))}">${esc(window.ecsSama(c.client))}</span><br>` : '')
          + `<span class="colname">${esc(c.name)}</span><br>`
          + (c.groupDays
              ? `<span class="colseries" title="同じイベントの日：${escAttr(groupDaysText(c))}／全日＝全部の日にエントリーしている人数">🗓 ${esc(groupLabelOf(c))}・全日${all.filter(e => (e.seriesOn || []).length >= groupTotal(c)).length}名</span><br>`
              : '')
          + (c.repeatPrev
              ? `<span class="colseries" title="リピート：同じお客様の前回の案件（${escAttr(c.repeatPrev)}）。濃い🔁＝前回も入った人／うすい🔁＝前に入ったことがある人${(c.repeatRoles || {}).all ? '&#10;これまでのD・MC：&#10;' + escAttr(c.repeatRoles.all).replace(/\n/g, '&#10;') : ''}">🔁 ${c.repeatCount ? c.repeatCount + '回目・' : ''}前回 ${esc(c.repeatPrev)}</span><br>`
              + ((c.repeatRoles || {}).prev ? `<span class="colseries">${esc(c.repeatRoles.prev)}</span><br>` : '')
              : '')
          + `<span class="colmeta">必${c.need}/応${entCnt}/空${calCnt}</span></th>`;
      });
      head += '</tr></thead>';

      // 本体（スタッフを縦に）
      let body = '<tbody>';
      staffOrder.forEach(name => {
        const s = staffMap[name];
        body += `<tr><td class="staffcol">${esc(name)} <span class="e-lv ${s.lv}">${lvLabel[s.lv]}</span></td>`
          + `<td class="cell entcol"><b>${s.ent}</b></td>`
          + (showMonthAll ? `<td class="cell entcol"><b>${monthAll[name] || 0}</b></td>` : '');
        caseStatus.forEach((m, ci) => {
          const c = cases[ci];
          const e = m[name];
          if (!e){ body += '<td class="cell"><span class="m-none">・</span></td>'; return; }
          const st = e.st;                 // 'fix'=確定 / 'tmp'=仮 / 'ent'=エントリー中
          const pub = c.state === 'pub';   // スタッフに公開済みの案件か
          // 状態ごとのマーク
          const mark = st === 'fix' ? '<span class="m-asg">✓</span>'
                     : st === 'tmp' ? '<span class="m-tmp">仮</span>'
                     : st === 'ng'  ? '<span class="m-ng">✕</span>'
                     : st === 'cal' ? '<span class="m-cal">空</span>'
                     : '<span class="m-ent">〇</span>';
          const lock = (st === 'fix' && pub) ? '<span class="m-lock" title="確定＋公開済み">🔒</span>' : '';
          // 連日イベント：全日エントリーなら「全」、一部なら「1/4」（2026-10-16 baba要望）。
          const srOn = c.groupDays ? e.seriesOn.length : 0;
          const srTotal = groupTotal(c);
          const sr = !srOn ? ''
            : (srOn >= srTotal
                ? `<span class="m-sr all" title="同じイベントの全${srTotal}日（リハ日なども含む）にエントリー">全</span>`
                : `<span class="m-sr part" title="同じイベント${srTotal}日のうち ${srOn}日だけエントリー（${escAttr(e.seriesOn.join('・'))}）">${srOn}/${srTotal}</span>`);
          // 前回も入った人（リピート・2026-11-16 小沼さん）。
          // 前回は入っていなくても、前に入ったことがある人にはうすい🔁（2026-11-25 小沼さん）。
          const pv = e.prev ? `<span class="m-prev" title="前回（${escAttr(c.repeatPrev || '')}）もこのお客様の案件に入りました（これまでに${e.prevCount || 1}回）">🔁</span>`
                   : (e.prevCount > 0 ? `<span class="m-prev past" title="前回は入っていませんが、このお客様の案件にこれまで${e.prevCount}回入りました">🔁</span>` : '');
          // 本人メモ（エントリーのときに本人が書いたひとこと）があれば 💬 を出す。カーソルを乗せると読める（2026-11-25 FB No.31）。
          const nt = e.entryNote ? `<span class="m-note" title="本人メモ：${escAttr(e.entryNote)}">メモ</span>` : '';
          const rmBtn = (st === 'fix' || st === 'tmp') ? ' <span class="m-x" title="このアサインを外す">×</span>' : '';
          const tip = st === 'fix' ? (pub ? '確定＋公開済み（×で解除・確認あり）' : '確定（外すには×）')
                    : st === 'tmp' ? 'クリックで確定／×で外す'
                    : st === 'cal' ? 'この案件には応募していませんが、その日は「終日〇」です。クリックで仮アサイン'
                    : st === 'ng' ? '⚠ エントリーはありますが、稼働希望カレンダーではこの日をNG（希望休）にしています。入れる前に本人に確かめてください'
                    : 'クリックで仮アサイン';
          // スタッフID がある（DBの本物データ）ならクリックで保存できるようにする
          if (e.id){
            const cls = st === 'fix' ? 'is-fix' : (st === 'tmp' ? 'is-tmp' : (st === 'ng' ? 'is-ng' : (st === 'cal' ? 'is-cal' : 'is-ent')));
            body += `<td class="cell assignable ${cls}${(st==='fix'&&pub)?' is-pub':''}"`
              + ` data-pid="${escAttr(c.id)}" data-sid="${escAttr(e.id)}" data-state="${st}"`
              + ` data-pub="${pub?'1':''}" data-sname="${escAttr(name)}" data-cname="${escAttr(caseLabel(c))}"`
              + ` title="${tip}">` + mark + pv + nt + sr + lock + rmBtn + '</td>';
          } else {
            body += `<td class="cell">${mark}${pv}${nt}${sr}</td>`;
          }
        });
        body += `</tr>`;
      });
      body += '</tbody>';

      // フッター（案件ごとの アサイン/応募 数）
      let foot = '<tfoot><tr><td class="staffcol">アサイン / 応募</td><td class="cell entcol"></td>'
        + (showMonthAll ? '<td class="cell entcol"></td>' : '');
      cases.forEach(c => {
        const ents = entrantsOf(c);
        const asg = ents.filter(e => e.assigned).length;
        foot += `<td class="cell">${asg}/${ents.length}</td>`;
      });
      foot += '</tr></tfoot>';

      return `<div class="month-group">`
        + `<div class="month-head ${past?'past':''}">${g.label}`
        + `<span class="cnt">（案件${cases.length}件・スタッフ${staffOrder.length}名）${past?' ・終了':''}</span></div>`
        + `<div class="mtx-wrap"><table class="mtx">${head}${body}${foot}</table></div>`
        + `</div>`;
    }).join('');
  }

  // 案件ごとタブの「担当メモ」＝アサインの備考(remark)と同じもの。/entries/assign(quickToggle)で remark だけ更新。
  // これで日別ボード・ピックアップ・アサイン画面の備考と同期する（アサイン済みの人だけ記入可）。
  function saveEntryMemo(pid, sid, val){
    const src = (window.ECS_ENTRIES_CASES && window.ECS_ENTRIES_CASES.length) ? window.ECS_ENTRIES_CASES : window.ECS_CASES;
    const c = src.find(x => String(x.id) === String(pid));
    const e = c && Array.isArray(c.entrants) ? c.entrants.find(x => String(x.id) === String(sid)) : null;
    const status = (e && e.status) ? e.status : '確定';
    fetch(window.ECS_ASSIGN_URL, {
      method: 'POST',
      headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept':'application/json' },
      body: JSON.stringify({ project_id: pid, staff_id: sid, action: 'assign', remark: val, status: status })
    })
    .then(r => r.json())
    .then(res => { if (res && res.ok){ if (e) e.remark = val; } else { alert((res && res.message) || '担当メモの保存に失敗しました。'); } })
    .catch(() => alert('通信エラーで担当メモを保存できませんでした。'));
  }

  // スタッフのエントリーを社員が外す（2026-12-10 小沼さん）。applications の1行だけ消す＝アサインはそのまま。
  // 外したら表からその人を消して描き直す。アサイン済みの人はメンバーとして残るので、読み直して正しい形で出す。
  function withdrawEntry(pid, sid){
    const src = (window.ECS_ENTRIES_CASES && window.ECS_ENTRIES_CASES.length) ? window.ECS_ENTRIES_CASES : window.ECS_CASES;
    const c = src.find(x => String(x.id) === String(pid));
    const e = c && Array.isArray(c.entrants) ? c.entrants.find(x => String(x.id) === String(sid)) : null;
    const who = e ? e.name + 'さん' : 'この人';
    const msg = who + 'のエントリーを外しますか？\n（スタッフ画面でも「エントリーしていない」状態に戻ります）'
      + (e && e.assigned ? '\n※アサインはそのままです。メンバーから外すときは別に外してください。' : '');
    if (!confirm(msg)) return;
    fetch('/entries/withdraw', {
      method: 'POST',
      headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept':'application/json' },
      body: JSON.stringify({ project_id: pid, staff_id: sid })
    })
    .then(r => r.json())
    .then(res => {
      if (!res || !res.ok){ alert((res && res.message) || 'エントリーを外せませんでした。'); return; }
      if (e && e.assigned){ location.reload(); return; }
      if (c && Array.isArray(c.entrants)) c.entrants = c.entrants.filter(x => String(x.id) !== String(sid));
      render();
    })
    .catch(() => alert('通信エラーでエントリーを外せませんでした。'));
  }

  // ===== 月ごとの表：セルをクリックしてアサイン↔解除（A案・即保存） =====
  let toggling = false; // 二重クリック防止
  function onMatrixClick(ev){
    const cell = ev.target.closest('td.assignable');
    if (!cell || toggling) return;
    const pid = cell.dataset.pid, sid = cell.dataset.sid;
    const state = cell.dataset.state; // 'ent'=未 / 'tmp'=仮 / 'fix'=確定
    const isRemove = !!ev.target.closest('.m-x'); // 「×」を押したか
    // クリックは前に進むだけ：未→仮→確定。確定は押しても戻らない。外すのは「×」だけ。
    let action, status = null;
    if (isRemove){
      action = 'unassign';
    } else if (state === 'ent' || state === 'cal'){
      action = 'assign'; status = '仮';
    } else if (state === 'ng'){
      // ⚠ NG（希望休）の人を入れるときは必ず確認する。
      //   エントリーはくれていても「その日は入れません」と言っている人なので、
      //   黙って入れると当日になって断られる（2026-09-07）。
      // ⚠ 改行は String.fromCharCode(10) で作る。「\」＋「n」と書くと、置換のときに
      //   本物の改行に化けて、この画面のJavaScriptが丸ごと死ぬ（過去に何度も起きている）。
      const NL = String.fromCharCode(10);
      const sn = cell.dataset.sname || 'この人';
      if (!confirm(sn + ' さんは、稼働希望カレンダーでこの日を「NG（希望休）」にしています。' + NL
        + 'エントリーはいただいていますが、行き違いの可能性があります。' + NL + NL
        + '本人に確かめたうえで、仮アサインしますか？')) return;
      action = 'assign'; status = '仮';
    } else if (state === 'tmp'){
      action = 'assign'; status = '確定';
    } else {
      return; // 確定セルの本体クリックは何もしない（うっかり解除を防ぐ）
    }
    // 確定＋公開済みを外すのは重大＝確認を挟む
    if (action === 'unassign' && state === 'fix' && cell.dataset.pub){
      const sn = cell.dataset.sname || 'この人', cn = cell.dataset.cname || 'この案件';
      if (!confirm('「' + cn + '」はスタッフに公開済みの案件です。\n' + sn + ' さんの確定アサインを外します。よろしいですか？\n（公開中の案件なので、誤操作を防ぐため確認しています）')) return;
    }
    toggling = true;
    cell.style.opacity = '.4';
    fetch(window.ECS_ASSIGN_URL, {
      method: 'POST',
      headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept':'application/json' },
      // ⚠ 役割は送らない＝新しく入れる人は「未定」・もう入っている人の役割はそのまま（2026-12-25 小沼さん・FBシート No.36）。
      body: JSON.stringify({ project_id: pid, staff_id: sid, action: action, status: status })
    })
    .then(r => r.json())
    .then(res => {
      toggling = false;
      if (!res || !res.ok){ alert((res && res.message) || '保存に失敗しました。'); cell.style.opacity=''; return; }
      applyToggleToData(pid, sid, res.assigned, res.status); // 手元のデータも更新
      // 表を作り直すと横スクロールが左端に戻ってしまうので、位置を覚えて戻す
      const wraps = Array.from(document.querySelectorAll('#view-bymonth .mtx-wrap'));
      const scrolls = wraps.map(w => w.scrollLeft);
      render();                                              // 表・フッター・サマリーを作り直し
      document.querySelectorAll('#view-bymonth .mtx-wrap').forEach((w, i) => { if (scrolls[i] != null) w.scrollLeft = scrolls[i]; });
    })
    .catch(() => { toggling = false; cell.style.opacity=''; alert('保存に失敗しました（通信エラー）。'); });
  }
  // 保存結果を画面のデータ（ECS_ENTRIES_CASES）に反映して、集計もそろえる
  function applyToggleToData(pid, sid, assigned, status){
    const src = (window.ECS_ENTRIES_CASES && window.ECS_ENTRIES_CASES.length) ? window.ECS_ENTRIES_CASES : window.ECS_CASES;
    const c = src.find(x => String(x.id) === String(pid));
    if (!c || !Array.isArray(c.entrants)) return;
    const e = c.entrants.find(x => String(x.id) === String(sid));
    if (!e) return;
    const wasAssigned = !!e.assigned;
    e.assigned = assigned;
    e.status = assigned ? status : null;
    // アサイン済み数（サマリー用）＝仮＋確定。仮↔確定の切替では増減しない。
    if (assigned && !wasAssigned)      c.filled = (c.filled || 0) + 1;
    else if (!assigned && wasAssigned) c.filled = Math.max(0, (c.filled || 0) - 1);
  }

  function toggleMonthRow(id, head){
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.toggle('open');
    const t = head.querySelector('.mrow-toggle');
    if (t) t.textContent = el.classList.contains('open') ? '▾ エントリー者' : '▸ エントリー者';
  }

  // ダッシュボード「アサインが必要な案件」などから ?focus=<案件ID> で来たら、その案件カードへ
  // スクロールして一時的に強調する（受け取り側）。月ごとビューにはカードが無いので案件ごとに切替。
  function applyFocus(){
    const id = new URLSearchParams(location.search).get('focus');
    if (!id) return;
    if (currentView !== 'bycase') switchView('bycase');   // switchView内でrenderされる
    const el = document.getElementById('ent-' + id);
    if (!el) return;
    el.scrollIntoView({ behavior:'smooth', block:'center' });
    el.style.transition = 'box-shadow .3s';
    el.style.boxShadow = '0 0 0 3px #e8833a, 0 8px 24px rgba(0,0,0,.14)';
    setTimeout(() => { el.style.boxShadow = ''; }, 4000);
  }

  // 初期描画（表示開始日は既定＝今日）
  document.getElementById('fFromDate').value = isoOf(caseDate(0));
  // 月ごとの表のクリックを1回だけ登録（innerHTML を作り直しても親要素は残るので有効）
  document.getElementById('view-bymonth').addEventListener('click', onMatrixClick);
  render();
  applyFocus();

  // URLで開くタブを指定できる（2026-09-10）。
  // ⚠ `/entry-feed` を開いた人は `/entries?view=feed` に転送されてくる＝ここで新着タブを開く。
  (function(){
    const v = new URLSearchParams(location.search).get('view');
    if (v && v !== 'bycase' && document.getElementById('tab-' + v)) switchView(v);
  })();
</script>
@endverbatim
@endpush
