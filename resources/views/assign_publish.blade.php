@extends('layouts.app')
@section('title', 'スタッフ公開ボード')
@section('h1', 'スタッフ公開ボード')
@php($active = 'assign_publish')

@push('head')
@verbatim
<style>
    /* ===== スタッフ公開ボード（表）専用スタイル ===== */

    /* スタッフ画面のお知らせ文の編集パネル */
    .notice-edit { margin-bottom: 18px; }
    .notice-edit .panel-head h2 { font-size: 15px; }
    .notice-edit textarea {
      width: 100%; box-sizing: border-box; min-height: 56px; resize: vertical;
      border: 1px solid var(--line); border-radius: 8px; padding: 9px 11px;
      font-family: inherit; font-size: 13.5px; color: var(--ink); background: #fffdf9;
    }
    .notice-edit textarea:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
    .notice-edit .row { display: flex; align-items: center; gap: 12px; margin-top: 8px; flex-wrap: wrap; }
    .notice-edit .saved { font-size: 12px; color: #15803d; opacity: 0; transition: opacity .2s; }
    .notice-edit .saved.show { opacity: 1; }

    /* 上部のサマリー＋一括操作バー */
    .pub-bar {
      display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
      background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
      padding: 12px 16px; margin-bottom: 16px;
      /* 表と同じ幅で止める（幅がちぐはぐに見えないように）。2026-08-26 */
      max-width: 1180px;
    }
    .pub-bar .stat-mini { display: flex; align-items: baseline; gap: 6px; }
    .pub-bar .stat-mini .n { font-size: 20px; font-weight: 700; font-variant-numeric: tabular-nums; }
    .pub-bar .stat-mini .n.on  { color: #15803d; }
    .pub-bar .stat-mini .n.off { color: #b45309; }
    .pub-bar .stat-mini .lbl { font-size: 12px; color: var(--muted); }
    .pub-bar .spacer { flex: 1; }
    .pub-bar select { padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px; font-size: 13.5px; font-family: inherit; background: #fff; }
    .bulk-info { font-size: 12.5px; color: var(--muted); }
    .bulk-info b { color: var(--ink); }

    /* 表：ノートPCの画面に収まるようにする（2026-08-21 baba）。
       ・横スクロールは「どうしても入りきらないとき」の保険。ふだんは出さない
       ・そのために、見出しもセルも折り返しを許して幅を詰める */
    .tbl-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    /* 大きい画面（デスクトップ）で、案件名と会場の欄が伸びすぎるのを止める（2026-08-26 baba要望）。
       ⚠ 幅いっぱいに広げると、案件名と会場のあいだの空白がとても広くなって読みにくい。
       ノートPCで見たときとほぼ同じ幅（1180px）で止める。狭い画面では今までどおり幅いっぱい。
       幅を変えたいときはこの数字だけ直す。 */
    .tbl-scroll > table.tbl { width: 100%; max-width: 1180px; table-layout: fixed; }
    /* 表を入れている箱も同じ幅で止める（枠だけが右まで伸びて見えるのを防ぐ） */
    .panel.panel-table { max-width: 1180px; }
    /* 会場・集合場所は長くなりがちなので折り返す */
    table.tbl td.place-cell { white-space: normal; word-break: break-all; }
    /* 見出しも折り返す（「会場（住所）／集合場所」のような長い見出しで幅が広がらないように） */
    table.tbl th { white-space: normal; font-size: 12px; line-height: 1.35; }
    table.tbl td { font-size: 13px; }
    /* 列の幅を決め打ちして、合計が画面に収まるようにする */
    table.tbl col.c-chk   { width: 30px; }
    table.tbl col.c-date  { width: 86px; }
    table.tbl col.c-proj  { width: auto; }
    table.tbl col.c-place { width: 22%; }
    table.tbl col.c-meet  { width: 132px; }
    table.tbl col.c-need  { width: 74px; }
    table.tbl col.c-pub   { width: 78px; }
    table.tbl col.c-ops   { width: 150px; }
    table.tbl td { vertical-align: middle; }
    td.chk, th.chk { width: 34px; text-align: center; }
    table.tbl input[type="checkbox"] { width: 16px; height: 16px; accent-color: var(--brand); cursor: pointer; }

    /* 月グループ見出し（クリックで開閉） */
    tr.group-row { cursor: pointer; }
    tr.group-row td {
      background: var(--brand-soft); color: var(--brand-dark);
      font-weight: 700; font-size: 13px; padding: 9px 12px; border-bottom: 1px solid var(--line);
    }
    tr.group-row td:hover { filter: brightness(0.97); }
    tr.group-row.past td { background: #f1ece3; color: var(--muted); }
    tr.group-row .gcaret { display: inline-block; width: 14px; font-size: 11px; }
    tr.group-row .g-count { color: var(--muted); font-weight: 600; margin-left: 8px; font-size: 12px; }

    td.date-cell { white-space: nowrap; font-variant-numeric: tabular-nums; }
    td.date-cell .dow { font-size: 11.5px; color: var(--muted); margin-left: 2px; }
    td.date-cell .dow.sun { color: var(--danger); } td.date-cell .dow.sat { color: var(--brand-ink); }

    td.proj-cell { min-width: 0; word-break: break-all; }
    td.proj-cell strong { font-size: 14px; }
    td.proj-cell .client { font-size: 11.5px; color: var(--muted); margin-top: 2px; }
    td.proj-cell a.proj-link { color: var(--ink); text-decoration: none; }
    td.proj-cell a.proj-link:hover strong { color: var(--brand-dark); text-decoration: underline; }

    /* 会場（住所）／集合場所 */
    td.place-cell { font-size: 12px; }
    td.place-cell .mp { font-size: 11px; color: var(--muted); margin-top: 2px; }
    /* 集合〜解散 */
    td.meet-cell .leave { font-size: 12px; color: var(--muted); }

    /* 集合（社員／スタッフ）セル */
    td.meet-cell { white-space: normal; }
    td.meet-cell .emp { font-size: 12px; color: var(--muted); }
    td.meet-cell .emp b { color: var(--ink); font-weight: 600; }
    td.meet-cell .staff-row { display: flex; align-items: center; gap: 4px; margin-top: 4px; }
    td.meet-cell .staff-row .lab { font-size: 11px; color: var(--muted); }
    td.meet-cell .staff-row .leave { color: var(--muted); }
    td.meet-cell input.smeet {
      width: 46px; border: 1px solid var(--line); border-radius: 7px; padding: 3px 2px;
      font-family: inherit; font-size: 12px; text-align: center;
    }
    td.meet-cell input.smeet:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
    td.meet-cell .diff { font-size: 10.5px; font-weight: 700; color: #b45309; background: var(--warn-soft); padding: 1px 6px; border-radius: 999px; }

    /* 公開状態バッジ */
    .pub-badge { font-size: 11.5px; font-weight: 700; padding: 2px 10px; border-radius: 999px; white-space: nowrap; display: inline-flex; align-items: center; gap: 5px; }
    .pub-badge .dot { width: 8px; height: 8px; border-radius: 999px; display: inline-block; }
    .pub-badge.on  { background: var(--ok-soft);  color: #15803d; } .pub-badge.on .dot  { background: #16a34a; }
    .pub-badge.off { background: var(--warn-soft); color: #b45309; } .pub-badge.off .dot { background: #d97706; }

    /* 操作セル */
    td.need-cell { white-space: nowrap; font-size: 12px; }
    .need-input { width: 46px; padding: 4px 6px; border: 1px solid var(--line); border-radius: 6px;
                  font-size: 13px; font-family: inherit; text-align: right; }
    td.ops-cell { white-space: normal; }
    /* 操作の各ボタンは折り返して縦に並ぶ＝横幅を取らない（2026-08-21 baba） */
    td.ops-cell > * { margin: 2px 3px 2px 0 !important; }
    .pub-toggle { border: none; border-radius: 8px; padding: 6px 10px; font-size: 12px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .pub-toggle.go   { background: var(--brand-fill); color: #fff; }
    .pub-toggle.go:hover { background: var(--brand-fill-hover); }
    .pub-toggle.undo { background: #fff; color: #15803d; border: 1px solid #bbe3c6; }
    .pub-toggle.undo:hover { background: var(--ok-soft); }
    td.ops-cell a.detail-link { font-size: 11.5px; white-space: nowrap; }
    td.ops-cell .note-btn { border: 1px solid var(--line); background: #fff; border-radius: 8px; padding: 5px 7px; font-size: 11.5px; cursor: pointer; font-family: inherit; color: var(--ink); }
    td.ops-cell .note-btn:hover { background: #f3ece0; }
    /* 記載があるボタンはひと目で分かるようにする（2026-08-21 baba。案件一覧の📝と同じ考え方） */
    td.ops-cell .note-btn.has { background: var(--warn-soft, #fdf3e2); border-color: #e6c98f; font-weight: 700; }
    td.ops-cell .note-btn .dot-mark { color: var(--brand-ink); margin-left: 3px; font-size: 10px; vertical-align: 1px; }
    td.ops-cell .cat-toggle { border: 1px solid #d1d5db; background: #fff; border-radius: 8px; padding: 5px 7px; font-size: 11.5px; cursor: pointer; font-family: inherit; color: var(--ink); }
    td.ops-cell .cat-toggle:hover { background: #f3ece0; }
    td.ops-cell .cat-toggle.is-extra { background: #fde8e8; color: #b91c1c; border-color: var(--danger); font-weight: 700; }

    /* 備考（折りたたみ行） */
    tr.note-row > td { background: #faf6ee; padding: 10px 16px 12px; border-bottom: 1px solid var(--line); }
    tr.note-row label { font-size: 11.5px; font-weight: 700; color: var(--muted); display: block; margin-bottom: 5px; }
    tr.note-row textarea {
      width: 100%; box-sizing: border-box; min-height: 44px; resize: vertical; max-width: 720px;
      border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px;
      font-family: inherit; font-size: 13px; color: var(--ink); background: #fff;
    }
    tr.note-row textarea:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
    tr.note-row .saved { font-size: 11px; color: #15803d; margin-left: 8px; opacity: 0; transition: opacity .2s; }
    tr.note-row .saved.show { opacity: 1; }

    .empty-note { text-align: center; color: var(--muted); font-size: 13px; padding: 26px 0; }

    /* サイドバーの年月ツリー（案件一覧と同じ） */
    .ym-tree { margin: 2px 0 2px 8px; display: flex; flex-direction: column; gap: 1px; }
    .ym-year-btn, .ym-month-btn {
      display: flex; align-items: center; width: 100%; text-align: left; border: none;
      background: none; color: #6e5b49; cursor: pointer; font-family: inherit; border-radius: 7px;
    }
    .ym-year-btn  { padding: 6px 10px; font-size: 12.5px; font-weight: 700; }
    .ym-month-btn { padding: 5px 10px 5px 26px; font-size: 12.5px; }
    .ym-year-btn:hover, .ym-month-btn:hover { background: #dccbb1; color: #4f4338; }
    .ym-month-btn.active { background: var(--brand-fill); color: #fff; font-weight: 700; }
    .ym-caret { width: 14px; display: inline-block; font-size: 10px; }
    .ym-year-btn .ym-ycount, .ym-month-btn .ym-mcount { margin-left: auto; font-size: 11px; color: #a08a73; }
    .ym-month-btn.active .ym-mcount { color: rgba(255,255,255,.85); }
    .ym-months { display: flex; flex-direction: column; gap: 1px; }
    .ym-months.collapsed { display: none; }

    /* 公開ボード / アーカイブ タブ */
    .view-tabs { display: flex; gap: 6px; margin-bottom: 14px; }
    .view-tab { padding: 8px 16px; border: 1px solid var(--line); border-radius: 8px; background: #fff;
      color: var(--muted); font-size: 13.5px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .view-tab:hover { background: #f3ece0; }
    .view-tab.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
    .view-tab .vt-count { font-weight: 600; opacity: .85; margin-left: 4px; }

    /* 登録日（いつ追加したか） */
    td.proj-cell .added { font-size: 11px; color: var(--muted); margin-top: 2px; }
    td.proj-cell .added b { color: var(--brand-dark); font-weight: 700; }

    /* 追加案件（MTG後に入った案件）を目立たせる */
    .badge.extra { background: #fde8e8; color: #b91c1c; border: 1px solid var(--danger); font-weight: 700; }
    /* 確度の印（A/B/Cヨミ）。日別ボードと同じ色・文字にそろえる。 */
    .ymk { display: inline-block; font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; }
    .ymk.a { background: var(--brand-soft); color: var(--brand-dark); }
    .ymk.b { background: var(--warn-soft); color: #b45309; }
    .ymk.c { background: #ece3d4; color: #7a6a58; }
    /* 案件一覧と同じ札（大型・オンライン・前泊）。 */
    .big-mark { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; background: var(--brand-fill); color: #fff; }
    .fbadge { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; margin-left: 6px; }
    .fbadge.fmt-online { background: #e3edf7; color: #2c6ca0; }
    .tag-mini.repeat { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; margin-left: 6px; background: #e7f0e9; color: #3f7d52; }
    .tag-mini.stay { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; margin-left: 6px; background: #4338ca; color: #fff; }
    tr.extra-row td:first-child { box-shadow: inset 3px 0 0 var(--danger); }

    /* 日付を押してその日へ飛ぶ並び（2026-09-08 baba要望）。
       ⚠ 見た目はエントリー一覧の日付チップと同じにそろえる（別の画面で違う見え方にしない）。 */
    .day-chips { display: flex; flex-wrap: wrap; gap: 5px; align-items: center; margin: 0 0 12px; }
    .day-chips .dc-label { font-size: 12px; color: var(--muted); margin-right: 2px; }
    /* 日付をカレンダーから選んで飛ぶ（2026-09-18 baba要望）。
       ⚠ 下の日付チップは「案件がある日」しか並ばないので、こちらは常に出しておく。 */
    .day-pick { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin: 0 0 8px; }
    .day-pick .dc-label { font-size: 12px; color: var(--muted); }
    .day-pick input[type="date"] { padding: 5px 8px; border: 1px solid var(--line); border-radius: 8px;
      font-size: 13px; font-family: inherit; background: var(--panel); color: var(--ink); }
    .day-pick .day-today { padding: 5px 12px; border: 1px solid var(--line); border-radius: 999px;
      font-size: 12px; font-weight: 700; font-family: inherit; background: var(--panel); color: var(--ink); cursor: pointer; }
    .day-pick .dp-miss { font-size: 12px; font-weight: 700; color: var(--danger-ink, #b91c1c); }
    .day-chip {
      font-family: inherit; font-size: 12.5px; line-height: 1.2; cursor: pointer;
      background: #fff; border: 1px solid #d8c8b6; border-radius: 8px; padding: 5px 8px; color: #3a2d20;
      display: inline-flex; align-items: center; gap: 4px;
    }
    .day-chip:hover { background: #f7f1e8; border-color: var(--brand); }
    .day-chip.on { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
    .day-chip .dw { font-size: 10.5px; opacity: .8; }
    .day-chip .cn { font-size: 10.5px; font-weight: 700; background: #f0e6d8; color: #6e5b49; border-radius: 999px; padding: 0 5px; }
    .day-chip.on .cn { background: rgba(255,255,255,.28); color: #fff; }
    .day-chip.sun { color: #c05a5a; }
    .day-chip.sat { color: #4a6ea8; }
    .day-chip.today { box-shadow: 0 0 0 2px var(--brand-soft); }

    /* 月見出しジャンプの点滅 */
    @keyframes pubFlash { 0% { background: var(--warn-soft); } 100% { background: var(--brand-soft); } }
    tr.group-row.flash td { animation: pubFlash 1.4s ease-out; }
    /* 他の画面から名指しで開いた案件の行を光らせる（どれのことか分かるように）。 */
    tr.flash td { animation: pubFlash 1.4s ease-out; }

    /* =========================================================================
       黒ベース（ダークモード）用の色の上書き。
       白い入力欄・淡い色の帯をそのままにすると黒地で読めないので、
       共通の変数（--panel / --ink / --muted / --line）と暗い面に読み替える。
       公開＝緑・未公開＝オレンジ・追加案件＝赤、という意味の色は変えない。
       ========================================================================= */
    /* お知らせ文の編集 */
    html[data-theme="dark"] .notice-edit textarea { background: var(--surface-2); border-color: var(--field-line); }
    html[data-theme="dark"] .notice-edit .saved { color: var(--ok-ink); }
    html[data-theme="dark"] .badge.series-pub-part { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .ymk.b { color: var(--warn-ink); }

    /* 上のサマリー・一括操作バー */
    html[data-theme="dark"] .pub-bar .stat-mini .n.on { color: var(--ok-ink); }
    html[data-theme="dark"] .pub-bar .stat-mini .n.off { color: var(--warn-ink); }
    html[data-theme="dark"] .pub-bar select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }

    /* 月グループ見出し */
    html[data-theme="dark"] tr.group-row.past td { background: var(--surface-2); }
    /* 黒地では「暗くする」ホバーだと変化が見えないので、明るくする向きにそろえる。 */
    html[data-theme="dark"] tr.group-row td:hover { filter: brightness(1.35); }

    /* 集合時刻・必要人数の入力欄 */
    html[data-theme="dark"] td.meet-cell input.smeet,
    html[data-theme="dark"] .need-input { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] td.meet-cell .diff { color: var(--warn-ink); }

    /* 公開状態バッジ */
    html[data-theme="dark"] .pub-badge.on { color: var(--ok-ink); }
    html[data-theme="dark"] .pub-badge.off { color: var(--warn-ink); }

    /* 操作ボタン */
    html[data-theme="dark"] .pub-toggle.go { color: #ffffff; }
    html[data-theme="dark"] .pub-toggle.undo { background: var(--surface-3); color: var(--ok-ink); border-color: var(--ok-line); }
    html[data-theme="dark"] td.ops-cell .note-btn,
    html[data-theme="dark"] td.ops-cell .cat-toggle { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] td.ops-cell .note-btn:hover,
    html[data-theme="dark"] td.ops-cell .cat-toggle:hover { background: var(--surface-hover); }
    html[data-theme="dark"] td.ops-cell .note-btn.has { border-color: var(--warn-line); color: var(--warn-ink); }
    html[data-theme="dark"] td.ops-cell .cat-toggle.is-extra { background: var(--danger-soft); color: var(--danger-ink); }

    /* 備考の折りたたみ行 */
    html[data-theme="dark"] tr.note-row > td { background: var(--surface-2); }
    html[data-theme="dark"] tr.note-row textarea { background: var(--surface-2); border-color: var(--field-line); }
    html[data-theme="dark"] tr.note-row .saved { color: var(--ok-ink); }

    /* 公開ボード / アーカイブ タブ */
    html[data-theme="dark"] .view-tab { background: var(--panel); }
    html[data-theme="dark"] .view-tab:hover { background: var(--surface-3); }
    html[data-theme="dark"] .view-tab.active { color: #ffffff; }

    /* 追加案件のバッジ */
    html[data-theme="dark"] .badge.extra { background: var(--danger-soft); color: var(--danger-ink); }

    /* 日付を押してその日へ飛ぶ並び */
    html[data-theme="dark"] .day-chip { background: var(--surface-3); border-color: var(--field-line); color: var(--ink); }
    html[data-theme="dark"] .day-chip:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .day-chip.on { color: #ffffff; }
    html[data-theme="dark"] .day-chip .cn { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .day-chip.on .cn { background: rgba(0,0,0,.28); color: #ffffff; }
    html[data-theme="dark"] .day-chip.sun { color: var(--danger-ink); }
    html[data-theme="dark"] .day-chip.sat { color: var(--info-ink); }

    /* HTMLに直接書かれた色（style="..."）は、ふつうのCSSでは上書きできないので
       「その色を含むもの」を名指しして !important で読み替える。
       黒のときだけに効かせるので、いまの明るい画面の見た目は変わらない。 */
    html[data-theme="dark"] [style*="#fbf6ef"] { background: var(--warn-soft) !important; color: var(--warn-ink) !important; }  /* 拠点の絞り込み注記 */

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
       ⚠ 既定（ベージュ）の見た目は変えない。 */

    /* お知らせ文の入力欄＝クリーム色の白を、まっさらな白に */
    html[data-theme="orange"] .notice-edit textarea { background: #fff; }

    /* 未公開の数は、下の未公開バッジと同じ赤にそろえる（同じ状態が2色に見えないように） */
    html[data-theme="orange"] .pub-bar .stat-mini .n.off { color: #b91c1c; }

    /* 月グループの見出し＝ただの区切りなので、橙の帯ではなくグレーの帯にする */
    html[data-theme="orange"] tr.group-row td { background: #f3f4f6; color: #1f2328; }
    html[data-theme="orange"] tr.group-row.past td { background: #f9fafb; color: #6b7280; }

    /* 土曜は青（橙の文字だと「仮」と読み違える。日曜の赤と対にする） */
    html[data-theme="orange"] td.date-cell .dow.sat { color: #2f6fb3; }

    /* 募集なし＝案件登録で「募集しない」にした案件（2026-09-18）。
       ⚠ 灰色にする＝「状態のお知らせ」であって、直してほしい注意ではないため。 */
    .badge.norec { background: var(--chip-bg, #ece3d4); color: var(--chip-ink, #7a6a58); }
    /* 他拠点の案件（2026-09-18）。⚠ 気づいてほしい情報なので、募集なしより色を付ける。 */
    .badge.other-office { background: #e1f1ee; color: #0f766e; }
    html[data-theme="dark"] .badge.other-office { background: var(--info-soft); color: var(--info-ink); }
    /* 連日イベント（2026-10-16）：「◯日目／全◯日」と、何日公開したか */
    .badge.series { background: #1d4e89; color: #fff; }
    .badge.series-pub-all  { background: #e7f6ec; color: #15803d; }
    .badge.series-pub-part { background: #fff4e0; color: #b45309; border: 1px solid #f0d3a6; }
    html[data-theme="dark"] .badge.series { background: var(--info-soft); color: var(--info-ink); }

    /* 未公開＝赤。⚠ いままで公開ボタンと同じ橙で、状態（未公開）と操作（公開する）の
       区別が付かなかった。橙は公開ボタン側に残し、状態は赤で見せる。 */
    html[data-theme="orange"] .pub-badge.off { background: #fef2f2; color: #b91c1c; }
    html[data-theme="orange"] .pub-badge.off .dot { background: #dc2626; }

    /* 「取り消す」は目立たせる必要がないので、灰の枠線ボタンにする */
    html[data-theme="orange"] .pub-toggle.undo { background: #fff; color: #1f2328; border-color: #e5e7eb; }
    html[data-theme="orange"] .pub-toggle.undo:hover { background: #f3f4f6; }

    /* 操作ボタンのホバー・備考行のベージュ */
    html[data-theme="orange"] td.ops-cell .note-btn:hover,
    html[data-theme="orange"] td.ops-cell .cat-toggle:hover { background: #f3f4f6; }
    html[data-theme="orange"] td.ops-cell .note-btn.has { background: #fffbeb; border-color: #fcd34d; }
    html[data-theme="orange"] tr.note-row > td { background: #f9fafb; }

    /* 登録日の強調は茶ではなく黒に近い文字で */
    html[data-theme="orange"] td.proj-cell .added b { color: #1f2328; }

    /* タブ・日付チップのベージュ。
       ⚠ :not(.active) / :not(.on) を付ける＝選んでいるタブ・チップ（オレンジの面＋白文字）を
         灰色で塗りつぶして字が消えるのを防ぐため。日曜の赤・土曜の青も残す。 */
    html[data-theme="orange"] .view-tab:not(.active):hover { background: #f3f4f6; }
    html[data-theme="orange"] .day-chip:not(.on) { border-color: #e5e7eb; }
    html[data-theme="orange"] .day-chip:not(.on):not(.sun):not(.sat) { color: #1f2328; }
    html[data-theme="orange"] .day-chip:not(.on):hover { background: #f3f4f6; border-color: #d1d5db; }
    html[data-theme="orange"] .day-chip:not(.on) .cn { background: #f3f4f6; color: #4b5563; }

    /* HTMLに直接書かれた色（style="..."）は、ふつうのCSSでは上書きできないので
       「その色を含むもの」を名指しして !important で読み替える。
       会社カラーのときだけに効かせるので、既定（ベージュ）の見た目は変わらない。 */
    html[data-theme="orange"] [style*="#fbf6ef"] { background: #f9fafb !important; }  /* 拠点の絞り込み注記 */
  </style>
@endverbatim
@endpush

@section('content')
      {{-- 拠点の切替（管理者以上だけ表示。一般社員は自拠点固定＝スイッチは出ない） --}}
      @include('partials.office_switch', ['osNoAll' => true, 'osActive' => $officeScope])
      @if ($officeScope)
        <p class="mock-note" style="background:#fbf6ef;">
          <b>{{ $officeScope }}</b>の案件だけを表示しています（{{ $officeScope }}に共有された他拠点の案件も含みます）。
        </p>
      @endif
@verbatim
      <div class="mock-note">
        この公開ボードは<b>案件データ・公開状態とも実際のDBにつながっています</b>（公開ボタンを押すとDBに保存され、閉じても・他のPCでも残ります）。<br>
        <b>調整中は非公開のまま、固まったら「スタッフに公開」</b>してください。チェックを付けて<b>まとめて公開／非公開</b>もできます。<br>
        <b>「募集なし」の札</b>＝案件登録で<b>「募集しない」</b>にした案件です。<b>スタッフの募集一覧には出ません</b>が、
        公開すると<b>入っている人の「確定アサイン」には出ます</b>（だからこの一覧からは消していません）。
        並べたくないときは右上の<b>「募集なしを隠す」</b>を選んでください。<br>
        <b>「名古屋の案件（名古屋からヘルプ）」の札</b>＝<b>他の拠点が登録した案件</b>です。
        自分の拠点が<b>ヘルプ／巻き取りで関わっている</b>ので、この一覧にも出ます
        （⚠ <b>他拠点の社員を1人アサインしただけでも、自動でヘルプが記録されます</b>）。
        関わりを外すのは<b>案件一覧の「解除」</b>です。並べたくないときは<b>「自拠点の案件だけ」</b>を選んでください。<br>
        ※ 公開した案件は、スタッフ画面の「確定アサイン」に表示されます（集合・解散時間やお知らせ文の変更も、保存すればスタッフ画面に反映されます）。
      </div>
@endverbatim

      {{-- この2つのパネルは拠点名（officeScope）を出すので、Bladeを解釈する区間に置く。
          ⚠ 解釈しない区間の中に置くと、拠点名のかわりに記号がそのまま画面に出る（2026-08-26 に発生）。--}}
      <!-- スタッフ画面のお知らせ文の編集 -->
      <div class="panel notice-edit">
        <div class="panel-head">
          <h2>📣 スタッフ画面の上のお知らせ文（{{ $officeScope }}）</h2>
          <div class="spacer"></div>
          <span class="muted" style="font-size:12px;">{{ $officeScope }}のスタッフの画面（募集タブ）の一番上に出る文です</span>
        </div>
        <textarea id="noticeInput" placeholder="例）7月分の募集が出ています。気になる案件は「エントリーする」を押してください。"></textarea>
        <div class="row">
          <button class="btn primary" onclick="saveNotice()">この文を保存</button>
          <button class="btn" onclick="resetNotice()">既定の文に戻す</button>
          <span class="saved" id="noticeSaved">✓ 保存しました（スタッフ画面に反映されます）</span>
        </div>
        <p class="muted" style="font-size:11.5px; margin:8px 0 0;">
          ※ この文は<b>{{ $officeScope }}のスタッフにだけ</b>出ます（拠点ごとに別の文にできます・2026-08-25）。
          他の拠点の文を直すときは、上の拠点スイッチで切り替えてください。
        </p>
      </div>

      <!-- 通常案件の一斉締切日（拠点ごとに1つ） -->
      <div class="panel notice-edit">
        <div class="panel-head">
          <h2>🗓 通常案件の締切日（一斉・{{ $officeScope }}）</h2>
          <div class="spacer"></div>
          <span class="muted" style="font-size:12px;">月まとめで公開した通常案件の締切として、{{ $officeScope }}のスタッフの画面に表示されます</span>
        </div>
        <div class="row">
          <input id="deadlineInput" type="date" style="padding:8px 10px; border:1px solid #d1d5db; border-radius:8px; font-size:14px;">
          <button class="btn primary" onclick="saveDeadline()">締切日を保存</button>
          <button class="btn" onclick="clearDeadline()">未設定に戻す</button>
          <span class="saved" id="deadlineSaved">✓ 保存しました（スタッフ画面に反映されます）</span>
        </div>
        <p class="muted" style="font-size:11.5px; margin:8px 0 0;">
          ※ この締切は<b>{{ $officeScope }}のスタッフにだけ</b>出ます（拠点ごとに別の日にできます・2026-08-25）。<br>
          ※ 締切は<b>表示だけ</b>です（過ぎても応募は受け付けます）。<br>
          ※「追加」にした案件は、この日付ではなく<b>公開した日＋3日（土日なら月曜）</b>が自動で締切になります。<br>
          ※ ここの「＋追加／追加解除」は<b>スタッフ画面の見え方だけ</b>を変えます。案件一覧の区分（追加案件）は変わらないので、集計の追加案件の数は減りません（2026-10-07）。
        </p>
      </div>
@verbatim

      <!-- サマリー＋一括操作 -->
      <div class="pub-bar">
        <div class="stat-mini"><span class="n on"  id="cntOn">0</span><span class="lbl">件 公開中</span></div>
        <div class="stat-mini"><span class="n off" id="cntOff">0</span><span class="lbl">件 非公開</span></div>
        <div class="spacer"></div>
        <span class="bulk-info">選択 <b id="checkCount">0</b> 件：</span>
        <button class="btn primary" onclick="bulkPublish(true)">まとめて公開</button>
        <button class="btn" onclick="bulkPublish(false)">まとめて非公開</button>
        <button class="btn" onclick="bulkCategory(false)" title="チェックした案件の「追加」をまとめて外します">追加をまとめて外す</button>
        <select id="sortMode" onchange="render()" title="並び順を切り替えます">
          <option value="calendar">並び：カレンダー順（日付）</option>
          <option value="registered">並び：登録順（新しい順・追加が上）</option>
        </select>
        <select id="filter" onchange="render()">
          <option value="">表示：すべて</option>
          <option value="on">公開中のみ</option>
          <option value="off">非公開のみ</option>
          <!-- 募集しない案件を隠す（2026-09-18 baba指摘）。⚠ 既定では隠さない＝
               募集なしでも「確定アサイン」をスタッフに見せるために公開する場面があるため。
               ⚠ ここは「そのまま出す区間」の中なので、Bladeのコメントは使えない（画面に出てしまう）。 -->
          <option value="norec">募集なしを隠す</option>
          <option value="mine">自拠点の案件だけ</option>
        </select>
        <button class="btn" onclick="openStaffView()">👁 スタッフ画面を見る</button>
      </div>

      <!-- 公開ボード / アーカイブ（過去）の切替 -->
      <div class="view-tabs">
        <button class="view-tab active" id="tab-active"  onclick="setView('active')">スタッフ公開ボード<span class="vt-count" id="cntActive"></span></button>
        <button class="view-tab"        id="tab-archive" onclick="setView('archive')">🗄 アーカイブ（過去）<span class="vt-count" id="cntArchive"></span></button>
        <!-- 2026-10-09：アーカイブは3か月前まで。それより前は過去案件の画面で見る（この画面を重くしないため）。 -->
        <a class="view-tab" href="/past-projects" style="margin-left:auto; text-decoration:none;">🗂 3か月より前は「過去案件」へ</a>
      </div>

      <!-- 日付を押すとその日の案件へ飛ぶ（2026-09-08 baba要望「公開ボードも日付で飛べるように」）。
           ⚠ 左メニューの年月フォルダは「月」までしか飛べず、月に案件が多いと探し直しになる。
           ⚠ 出すのは「いま表示しているぶん」の日だけ（タブ・絞り込みに合わせる）。
              押しても案件が無い日が並ぶと、押して何も起きない＝壊れて見えるため。 -->
      <div class="day-pick">
        <span class="dc-label">日付で飛ぶ：</span>
        <input type="date" id="dayPick" onchange="jumpToDay(this.value)"
               title="この日の案件へ移動します">
        <button class="day-today" onclick="jumpToDay(todayKeyStr())" title="今日の案件へ移動します">今日へ</button>
        <span class="dp-miss" id="dayPickMiss"></span>
      </div>
      <div class="day-chips" id="dayChips"></div>

      <!-- 表 -->
      <div class="panel panel-table">
        <!-- ノートPCの画面幅からはみ出さないように、表だけを横スクロールできる箱に入れる
             （2026-08-21 baba。ページ全体が横に伸びると操作しづらいため）。 -->
        <div class="tbl-scroll">
        <table class="tbl">
          <colgroup>
            <col class="c-chk"><col class="c-date"><col class="c-proj"><col class="c-place">
            <col class="c-meet"><col class="c-need"><col class="c-pub"><col class="c-ops">
          </colgroup>
          <thead>
            <tr>
              <th class="chk"><input type="checkbox" id="selAll" onclick="toggleAll(this.checked)" title="表示中をすべて選択"></th>
              <th>日程</th>
              <th>案件名</th>
              <th>会場（住所）／集合場所</th>
              <th>集合〜解散（スタッフ）</th>
              <th>必要</th>
              <th>公開</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody id="pubBody"></tbody>
        </table>
        </div>
        <div class="empty-note" id="pubEmpty" style="display:none;">条件に合う案件がありません。</div>
      </div>

      <p class="muted" style="font-size:11.5px; margin:14px 0 0;">
        ※ 表示している<b>会場（住所）・集合場所・集合〜解散</b>は、スタッフ画面に出る情報と同じものです。<b>案件名をクリック</b>すると、その案件の編集画面が開きます。<br>
        ※「集合〜解散（スタッフ）」は、スタッフに見せる集合・解散時間です。社員と違うときは入力して直せます（直すと「別」マークが付き、スタッフ画面にも反映されます）。<br>
        ※「詳細 →」で案件詳細（アサイン画面）に飛びます。時間・場所など細かい変更はそちらでもできます。<br>
        ※ 公開状態はDB（projects の staff_published）に保存され、案件詳細（アサイン画面）とも同じ列で連動します。<br>
        ※ <b>必要人数</b>はここで直せます（運営人数＝<b>Dを含む</b>人数。案件登録・アサイン表と同じ数字です）。<br>
        ※ 「💬 備考」は<b>案件登録の備考と同じ欄</b>です（どちらで直しても同じ内容になります）。<b>社員だけが見ます</b>＝スタッフ画面には出ません。<br>
        ※ <b>スタッフに見せたいこと</b>は「📣 スタッフに伝えること」に書いてください。
      </p>
@endverbatim
@endsection

@push('scripts')
<!-- 案件データと公開状態は DB（projects）から渡される -->
<script>
  window.ECS_PUBLISH_CASES = @json($cases);
  window.ECS_STAFF_NOTICE = @json($notice);
  window.ECS_ENTRY_DEADLINE = @json($entryDeadline ?? '');
  window.ECS_CSRF = '{{ csrf_token() }}';
  // いま見ている拠点。一括公開のときサーバーへ一緒に送り、違う拠点の案件は触らせない。
  window.ECS_OFFICE_SCOPE = @json($officeScope ?? '');
</script>
@verbatim
<script>
  // ===== 案件データ（サーバ＝DBの projects から渡される）=====
  // off … 今日から何日後の開催か／meet … 社員の集合時間／leave … 解散／place … 会場（住所）／meetPlace … 集合場所
  // added … 今日から何日前に登録したか（マイナス）。published … 公開状態（DBの staff_published）。
  const CASES = (window.ECS_PUBLISH_CASES || []).map(function(c){
    return {
      id: c.id, name: c.name, client: c.client, cat: c.cat, category: c.category, need: c.need, off: c.off,
      // スタッフ画面の「追加」（区分とは別・2026-10-07）。⚠ 書き写さないと「追加」札が全部消える。
      staffExtra: !!c.staffExtra,
      added: c.added, meet: c.meet, leave: c.leave, place: c.place, meetPlace: c.meetPlace, published: c.published,
      // スタッフ募集をするか（2026-09-18）。⚠ ここに書き写さないと画面では undefined になり、
      //   「募集なし」の札も「募集なしを隠す」も効かない（この画面もカードを作り直すつくり）。
      recruit: c.recruit,
      // 登録拠点と、その案件への関わりの札（2026-09-18）。
      // ⚠ 書き写さないと「他拠点の案件」と見分けが付かない（混じって見える元）。
      office: c.office || '', otherOffice: !!c.otherOffice, shareTags: (c.shareTags || []).slice(),
      // 連日イベント（2026-10-16）。⚠ 書き写さないと札が出ない（この画面はカードを作り直すつくり）。
      series: c.series || null, seriesRoot: c.seriesRoot || '', groupDays: c.groupDays || null,
      // 確度・札（大型・オンライン・前泊・リピート）。⚠ 書き写さないと印が出ない（この画面はカードを作り直すつくり）。
      yomi: c.yomi, big: c.big, online: c.online, stay: c.stay, lodging: c.lodging,
      repeat: c.repeat, repeatPrev: c.repeatPrev, repeatCount: c.repeatCount, repeatRoles: c.repeatRoles || {},
      staffMeet: c.staffMeet, staffLeave: c.staffLeave, memo: c.memo,
      // スタッフ本人に伝えること（本人の「確定アサイン」の詳細にそのまま出る）
      meetDetail: c.meetDetail || '', belongings: c.belongings || '',
      dresscode: c.dresscode || '', staffNotes: c.staffNotes || ''
    };
  });

  const DEFAULT_NOTICE = '7月分の募集が出ています。気になる案件は「エントリーする」を押してください。';

  // ===== 公開状態（DBの staff_published）=====
  // サーバから渡された published を画面内の pubState に持ち、変更はサーバ（DB）へ保存する。
  const pubState = {};
  CASES.forEach(c => { pubState[c.id] = !!c.published; });
  function isPublished(id){ return !!pubState[id]; }

  // 公開ON/OFF をサーバ（DB）に保存する。先に画面を更新し、失敗したら元に戻す。
  function persistPublish(ids, publish){
    ids.forEach(id => { pubState[id] = publish; });
    render();
    fetch('/assign-publish/set', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ ids: ids, publish: publish, office: (window.ECS_OFFICE_SCOPE || '') })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); })
    .catch(() => {
      alert('保存に失敗しました。通信状態を確認して、もう一度お試しください。');
      ids.forEach(id => { pubState[id] = !publish; });
      render();
    });
  }

  // ===== 備考（担当メモ・DB保存＝全員で共有）=====
  // サーバから渡された memo を初期表示に使い、変更はサーバ（DB）の projects.note へ保存する
  // （案件登録の備考と同じ欄・2026-08-21 baba）。
  function getNote(id){ const c = CASES.find(x => x.id === id); return c ? (c.memo || '') : ''; }
  // 「記載あり」の印を付け直す（保存した直後に、開き直さなくても分かるように）。
  function refreshNoteMark(id){
    const c = CASES.find(x => x.id === id);
    if (!c) return;
    [['notebtn-', c.memo, '💬 備考'], ['sibtn-', c.staffNotes, '📣 スタッフに伝えること']].forEach(function (pair) {
      const btn = document.getElementById(pair[0] + id);
      if (!btn) return;
      const has = String(pair[1] || '').trim() !== '';
      btn.classList.toggle('has', has);
      btn.innerHTML = pair[2] + (has ? '<span class="dot-mark">●</span>' : '');
    });
  }
  // 入力欄からフォーカスが外れたら（onblur）保存する。連打を避けるためボタン連打ではなく1回で送る。
  function saveNote(id, el){
    const c = CASES.find(x => x.id === id);
    if (!c) return;
    const val = el.value;
    if (val === (c.memo || '')) return;   // 変更が無ければ送らない
    const prev = c.memo;
    c.memo = val;
    fetch('/assign-publish/memo', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: id, memo: val })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); flash('nsaved-' + id); refreshNoteMark(id); })
    .catch(() => { c.memo = prev; refreshNoteMark(id); alert('備考の保存に失敗しました。通信を確認してもう一度お試しください。'); });
  }

  // ===== スタッフに伝えること（集合場所の詳細・持ち物・服装・注意事項／DB保存）=====
  // 本人の「確定アサイン」の詳細にそのまま出る。案件登録でも入れられるが、
  // 公開する直前にここで書き足せるようにしている。入力欄から離れたら保存する。
  // 必要人数（運営人数）。募集をかける直前に直したい場面が多いので公開ボードでも直せる（2026-08-21 baba）。
  // 保存先は案件登録・アサイン表と同じ projects.required_count（食い違いが起きない）。
  function saveNeed(id){
    const c = CASES.find(x => x.id === id);
    const el = document.getElementById('need-' + id);
    if (!c || !el) return;
    const raw = el.value.trim();
    const next = raw === '' ? '—' : String(parseInt(raw, 10) || 0);
    if (next === String(c.need)) return;   // 変更なし
    const prev = c.need;
    c.need = next;
    fetch('/assign-publish/count', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: id, count: raw === '' ? null : parseInt(raw, 10) })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); flash('needsaved-' + id); })
    .catch(() => { c.need = prev; el.value = (prev === '—' ? '' : prev);
                   alert('必要人数の保存に失敗しました。もう一度お試しください。'); });
  }

  // スタッフに伝えること＝備考のような自由記入の1欄（2026-08-21 baba。以前は4欄に分かれていた）。
  function saveStaffInfo(id){
    const c = CASES.find(x => x.id === id);
    if (!c) return;
    const el = document.getElementById('si-notes-' + id);
    const next = el ? el.value : '';
    if (next === c.staffNotes) return;   // 変更なし
    const prev = c.staffNotes;
    c.staffNotes = next;
    fetch('/assign-publish/staff-info', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: id, notes: next })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); flash('sisaved-' + id); refreshNoteMark(id); })
    .catch(() => { c.staffNotes = prev; refreshNoteMark(id); alert('スタッフに伝えることの保存に失敗しました。通信を確認してもう一度お試しください。'); });
  }
  function toggleStaffInfo(id){
    const el = document.getElementById('sinfo-' + id);
    if (el) el.style.display = (el.style.display === 'none' || !el.style.display) ? '' : 'none';
  }

  // ===== スタッフ集合・解散時間（DB保存）。既定は社員の時間と同じ =====
  // staffMeet/staffLeave に値が入っていれば担当が直した時間、無ければ社員の時間を使う。
  function getStaffMeet(c){ return c.staffMeet || c.meet; }
  function getStaffLeave(c){ return c.staffLeave || c.leave; }
  // 直した時間を DB に保存する（kind='meet' か 'leave'）。先に画面を更新し、失敗したら元に戻す。
  function saveStaffTime(id, kind, val){
    const c = CASES.find(x => x.id === id);
    if (!c) return;
    const prev = (kind === 'meet') ? c.staffMeet : c.staffLeave;
    if (kind === 'meet') c.staffMeet = val; else c.staffLeave = val;
    render();
    const body = { id: id };
    body[kind === 'meet' ? 'staff_meet' : 'staff_leave'] = val;
    fetch('/assign-publish/time', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify(body)
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); })
    .catch(() => {
      alert('保存に失敗しました。通信状態を確認して、もう一度お試しください。');
      if (kind === 'meet') c.staffMeet = prev; else c.staffLeave = prev;
      render();
    });
  }

  // ===== スタッフ画面のお知らせ文（DB保存）=====
  // サーバから渡された文（window.ECS_STAFF_NOTICE）を出し、保存はサーバ（DB）へ。
  function loadNotice(){
    const t = (window.ECS_STAFF_NOTICE || '').trim();
    document.getElementById('noticeInput').value = t || DEFAULT_NOTICE;
  }
  function loadDeadline(){
    document.getElementById('deadlineInput').value = (window.ECS_ENTRY_DEADLINE || '').trim();
  }
  function saveNotice(){
    persistNotice(document.getElementById('noticeInput').value.trim());
  }
  function resetNotice(){
    document.getElementById('noticeInput').value = DEFAULT_NOTICE;
    persistNotice('');   // 空＝既定文に戻す（スタッフ画面では既定文が出る）
  }
  // お知らせ文を DB に保存する。
  function persistNotice(v){
    fetch('/assign-publish/notice', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      // どの拠点のお知らせ文かを一緒に送る（拠点ごとに持つため・2026-08-25）。
      body: JSON.stringify({ notice: v, office: window.ECS_OFFICE_SCOPE || '' })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); flash('noticeSaved'); })
    .catch(() => alert('お知らせ文の保存に失敗しました。もう一度お試しください。'));
  }

  // 「✓保存しました」を一瞬出す
  function flash(elId){
    const el = document.getElementById(elId);
    if (!el) return;
    el.classList.add('show');
    setTimeout(() => el.classList.remove('show'), 1300);
  }

  // ===== 日付・月グループ =====
  const DOW = ['日','月','火','水','木','金','土'];
  const today = (function(){ const x = new Date(); x.setHours(0,0,0,0); return x; })();
  const todayY = today.getFullYear(), todayM = today.getMonth() + 1;
  function dateOf(off){ const x = new Date(today); x.setDate(x.getDate() + off); return x; }
  // 日付の印（'2026-09-20'）。⚠ toISOString は時差でズレるので使わない（前日になることがある）。
  function dayKey(d){
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return d.getFullYear() + '-' + m + '-' + day;
  }

  CASES.forEach(c => {
    c.date = dateOf(c.off);
    c.gy = c.date.getFullYear();
    c.gm = c.date.getMonth() + 1;
    c.gkey = c.gy + '-' + c.gm;
    c.archived = c.date < today;               // 開催日が過ぎた＝アーカイブ
    c.addedDate = dateOf(c.added || 0);        // 登録（追加）した日
  });
  // 案件のある年月を日付順に
  const GROUPS = [];
  (function(){
    const seen = {};
    CASES.slice().sort((a,b) => a.date - b.date).forEach(c => {
      if (seen[c.gkey]) return;
      seen[c.gkey] = true;
      const past = (c.gy < todayY) || (c.gy === todayY && c.gm < todayM);
      GROUPS.push({ key:c.gkey, label:c.gy + '年 ' + c.gm + '月', year:c.gy, month:c.gm, past });
    });
  })();

  // ===== 状態（畳んだ月・選択中の案件）=====
  const collapsedMonths = new Set();
  const checkedIds = new Set();
  let currentView = 'active';   // 'active'=スタッフ公開ボード（未来）/ 'archive'=過去
  function toggleGroup(key){
    if (collapsedMonths.has(key)) collapsedMonths.delete(key); else collapsedMonths.add(key);
    render();
  }

  const tbody = document.getElementById('pubBody');
  const empty = document.getElementById('pubEmpty');

  function dateCell(c){
    const dy = c.date.getDay();
    const cls = dy === 0 ? 'sun' : (dy === 6 ? 'sat' : '');
    return `${c.gm}/${c.date.getDate()}<span class="dow ${cls}">(${DOW[dy]})</span>`;
  }

  // ===== スタッフ画面の「追加」の手動オン/オフ（DBの staff_extra と extra_published_at を更新）=====
  // 追加にすると「追加」バッジが付き、スタッフ画面で上に出て、締切が「公開日＋3日（土日は月曜）」になる。
  // ⚠ 2026-10-07 から**案件の区分（通常案件／追加案件）は変えない**＝集計の追加案件の数は減らない。
  function toggleCategory(id){
    const c = CASES.find(x => x.id === id);
    if (!c) return;
    const makeExtra = !c.staffExtra;
    const prev = c.staffExtra;
    c.staffExtra = makeExtra;
    render();
    fetch('/assign-publish/category', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: id, is_extra: makeExtra })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); })
    .catch(() => { c.staffExtra = prev; render(); alert('保存に失敗しました。通信を確認してもう一度お試しください。'); });
  }

  // ===== 追加案件バッジを「まとめて」外す（チェックした案件が対象）=====
  function bulkCategory(makeExtra){
    if (checkedIds.size === 0){ alert('チェックボックスで案件を選んでください。'); return; }
    const word = makeExtra ? 'スタッフ画面の「追加」に' : 'スタッフ画面の「追加」を';
    if (!confirm(`選んだ ${checkedIds.size} 件の${word}まとめて${makeExtra ? 'します' : '外します'}。\n（案件一覧の区分＝追加案件は変わりません）\n\nよろしいですか？`)) return;
    const ids = Array.from(checkedIds);
    const prev = {};
    ids.forEach(id => { const c = CASES.find(x => x.id === id); if (c){ prev[id] = c.staffExtra; c.staffExtra = makeExtra; } });
    checkedIds.clear();
    render();
    fetch('/assign-publish/category-bulk', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ ids: ids, is_extra: makeExtra })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); })
    .catch(() => { ids.forEach(id => { const c = CASES.find(x => x.id === id); if (c) c.staffExtra = prev[id]; }); render(); alert('保存に失敗しました。通信を確認してもう一度お試しください。'); });
  }

  // ===== 通常案件の一斉締切日（拠点ごとに1つ・DBの settings に保存）=====
  function saveDeadline(){
    const v = (document.getElementById('deadlineInput').value || '').trim();
    fetch('/assign-publish/deadline', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ date: v || null, office: window.ECS_OFFICE_SCOPE || '' })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); flash('deadlineSaved'); })
    .catch(() => alert('保存に失敗しました。通信を確認してもう一度お試しください。'));
  }
  function clearDeadline(){
    document.getElementById('deadlineInput').value = '';
    saveDeadline();
  }

  // 他の拠点の案件だと分かる札（2026-09-18 baba指摘「名古屋の案件が混じってた」）。
  // ⚠ 混ざるのは決まりどおり＝その案件に自分の拠点がヘルプ／巻き取りで関わっているため。
  //   関わりの文言はサーバー（App\Support\ShareTags）が作る。ここで文字をつなげない。
  // ===== 連日イベント（2026-10-16 baba要望）=====
  // 「🗓 連日 1日目／全4日」と「公開 3/4日」を出す。
  // ⚠ 公開は1日ずつ＝公開し忘れた日はスタッフの「まとめてエントリー」に入らない。だから何日公開したかを見せる。
  // ⚠ 「全日」はリハ日・前日設営・予備日も含めた全部の日（groupDays）で数える（2026-10-16 baba）。
  //   本番だけで数えると、リハ日を公開し忘れても「✅ 全日公開」に見える。
  function seriesMates(c){
    return c.groupDays ? CASES.filter(x => x.groupDays && x.seriesRoot === c.seriesRoot) : [];
  }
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
  function seriesHtml(c){
    if (!c.groupDays) return '';
    const total = c.groupDays.length;
    const pub = seriesMates(c).filter(x => isPublished(x.id)).length;
    const all = pub >= total;
    const subs = Array.from(new Set(c.groupDays.filter(g => (g.type || '本番') !== '本番').map(g => g.type)));
    // 例：「🗓 連日 1日目／本番2日＋リハ」「🗓 連日 リハ／本番2日＋リハ」「🗓 前日設営／本番1日＋前日設営」
    const mains = c.groupDays.filter(g => (g.type || '本番') === '本番').length;
    const label = '🗓 ' + (mains > 1 ? '連日 ' : '') + groupLabelOf(c) + '／本番' + mains + '日'
      + (subs.length ? '＋' + subs.join('・') : '');
    return '<span class="badge series" title="同じイベントの日：' + escapeHtml(groupDaysText(c)) + '">' + escapeHtml(label) + '</span> '
      + '<span class="badge ' + (all ? 'series-pub-all' : 'series-pub-part') + '" title="この連日イベントのうち、この拠点のスタッフに公開している日数">'
      + (all ? '✅ 全日公開' : '公開 ' + pub + '/' + total + '日') + '</span> ';
  }
  function otherOfficeHtml(c){
    if (!c.otherOffice) return '';
    const how = (c.shareTags || []).map(t => t.label).join('・');
    const text = c.office + 'の案件' + (how ? '（' + how + '）' : '');
    return '<span class="badge other-office" title="この案件の登録拠点です。自分の拠点が関わっているので、この一覧にも出ます">'
      + escapeHtml(text) + '</span> ';
  }

  // ===== 1案件の行（＋備考の折りたたみ行）を表に追加。カレンダー順・登録順の両方で使う =====
  function appendCaseRow(c){
    const pub = isPublished(c.id);
    const sm = getStaffMeet(c);
    const sl = getStaffLeave(c);
    const diffM = (sm !== c.meet);
    const diffL = (sl !== c.leave);
    const extra = !!c.staffExtra;   // スタッフ画面の「追加」（区分とは別）

    const tr = document.createElement('tr');
    // 他の画面から「この案件」を名指しで開けるようにする（2026-08-28 baba要望）。
    // ⚠ 日別ボードの「公開ボード →」は、前はただ公開ボードを開くだけで、
    //   どの案件だったか探し直す必要があった。
    tr.id = 'case-' + c.id;
    // 日付で飛ぶための印（2026-09-08）。⚠ これが無いと日付チップから行を見つけられない。
    tr.dataset.date = dayKey(c.date);
    if (extra) tr.className = 'extra-row';
    tr.innerHTML = `
      <td class="chk"><input type="checkbox" ${checkedIds.has(c.id) ? 'checked' : ''} onchange="onCheck('${c.id}', this.checked)"></td>
      <td class="date-cell">${dateCell(c)}</td>
      <td class="proj-cell"><a class="proj-link" href="/project-form?project=${encodeURIComponent(c.id)}" title="この案件の編集画面を開きます"><strong>${escapeHtml(c.name)}</strong></a>${yomiHtmlP(c)}${sizeHtmlP(c)} ${extra ? '<span class="badge extra">追加</span> ' : ''}${c.recruit === false ? '<span class="badge norec" title="案件登録で「募集しない」にしています。スタッフの募集一覧には出ません">募集なし</span> ' : ''}${otherOfficeHtml(c)}${seriesHtml(c)}<div class="client">${escapeHtml(window.ecsSama(c.client))}</div><div class="added">登録 <b>${fmtAdded(c.addedDate)}</b></div></td>
      <td class="place-cell">${escapeHtml(c.place)}<div class="mp">集合場所：${escapeHtml(c.meetPlace)}</div></td>
      <td class="meet-cell">
        <div class="staff-row" style="flex-wrap:wrap;"><span class="lab">スタッフ</span>
          <input class="smeet" type="text" value="${escapeHtml(sm)}" onchange="saveStaffTime('${c.id}', 'meet', this.value)" title="スタッフに見せる集合時間">
          <span class="leave">〜</span>
          <input class="smeet" type="text" value="${escapeHtml(sl)}" onchange="saveStaffTime('${c.id}', 'leave', this.value)" title="スタッフに見せる解散時間">
          ${(diffM || diffL) ? '<span class="diff">別</span>' : ''}
        </div>
        <div class="emp">社員 <b>${escapeHtml(c.meet)}</b> 〜 <b>${escapeHtml(c.leave)}</b></div>
      </td>
      <td class="need-cell">
        <input type="number" min="0" max="999" class="need-input" id="need-${c.id}" value="${c.need === '—' ? '' : escapeHtml(c.need)}"
               onblur="saveNeed('${c.id}')" onkeydown="if(event.key==='Enter'){this.blur();}" placeholder="—" title="運営人数（Dも含む）">名
        <span class="saved" id="needsaved-${c.id}">✓</span>
      </td>
      <td>${pub ? '<span class="pub-badge on"><span class="dot"></span>公開中</span>' : '<span class="pub-badge off"><span class="dot"></span>非公開</span>'}</td>
      <td class="ops-cell">
        ${pub
          ? `<button class="pub-toggle undo" onclick="toggle('${c.id}')" title="スタッフ画面から外します（案件は消えません）">非公開にする</button>`
          : `<button class="pub-toggle go" onclick="toggle('${c.id}')">公開する</button>`}
        <button class="cat-toggle ${extra ? 'is-extra' : ''}" onclick="toggleCategory('${c.id}')" title="スタッフ画面に「追加」バッジを付けます／外します（案件一覧の区分は変わりません）">${extra ? '追加解除' : '＋追加'}</button>
        <a class="detail-link" href="/project-assign?project=${encodeURIComponent(c.id)}">アサイン画面 →</a>
        <button class="note-btn${String(c.memo || '').trim() !== '' ? ' has' : ''}" id="notebtn-${c.id}"
                onclick="toggleNote('${c.id}')"
                title="社員用の備考（案件登録の備考と同じ欄）">💬 備考${String(c.memo || '').trim() !== '' ? '<span class="dot-mark">●</span>' : ''}</button>
        <button class="note-btn${String(c.staffNotes || '').trim() !== '' ? ' has' : ''}" id="sibtn-${c.id}"
                onclick="toggleStaffInfo('${c.id}')"
                title="スタッフ本人に見える欄（募集中の備考＋確定アサインの詳細）">📣 スタッフに伝えること${String(c.staffNotes || '').trim() !== '' ? '<span class="dot-mark">●</span>' : ''}</button>
      </td>`;
    tbody.appendChild(tr);

    // 備考（折りたたみ行）
    const nr = document.createElement('tr');
    nr.className = 'note-row';
    nr.id = 'note-' + c.id;
    nr.style.display = 'none';
    nr.innerHTML = `
      <td colspan="8">
        <label>備考（<b>案件登録の備考と同じ欄</b>です・社員だけが見ます／入力欄から離れると自動で保存されます）<span class="saved" id="nsaved-${c.id}">✓ 保存しました</span></label>
        <textarea placeholder="例）前泊あり。〇〇さんに声かけ済み。集合場所は南口。（入力欄から離れると自動で保存されます）" onblur="saveNote('${c.id}', this)">${escapeHtml(getNote(c.id))}</textarea>
      </td>`;
    tbody.appendChild(nr);

    // スタッフに伝えること（折りたたみ行）。ここに書いた内容は本人の「確定アサイン」に出る。
    const sr = document.createElement('tr');
    sr.className = 'note-row';
    sr.id = 'sinfo-' + c.id;
    sr.style.display = 'none';
    sr.innerHTML = `
      <td colspan="8">
        <label>📣 スタッフに伝えること（<b>本人の「確定アサイン」にそのまま出ます</b>／入力欄から離れると自動で保存されます）<span class="saved" id="sisaved-${c.id}">✓ 保存しました</span></label>
        <div style="font-size:11.5px;color:var(--muted);margin:0 0 5px;">
          ここに書いた内容は、<b>募集中（案件カードの備考）</b>と<b>確定後（確定アサインの詳細）</b>の
          どちらでも<b>スタッフの画面に表示されます</b>。
        </div>
        <textarea id="si-notes-${c.id}" rows="4" style="width:100%;" onblur="saveStaffInfo('${c.id}')"
          placeholder="例）前日設営があるため、8/29(土)15時集合です。帰宅予定は21時ごろです。大型の運動会です。">${escapeHtml(c.staffNotes)}</textarea>
      </td>`;
    tbody.appendChild(sr);
  }

  // ===== 描画 =====
  // 描き直しても画面の位置を動かさない（2026-12-17 小沼さん「入力したら画面がぐわんぐわん」・共通の部品 ecsKeepScroll は layouts/app）。
  function render(){ return window.ecsKeepScroll(renderNow); }
  function renderNow(){
    const f = document.getElementById('filter').value;

    // 今のビューに属するか（公開ボード＝未来 / アーカイブ＝過去）
    function inView(c){ return currentView === 'archive' ? c.archived : !c.archived; }

    // タブの件数
    document.getElementById('cntActive').textContent  = '（' + CASES.filter(c => !c.archived).length + '）';
    document.getElementById('cntArchive').textContent = '（' + CASES.filter(c =>  c.archived).length + '）';

    // サマリー（今のビューの件数）
    let on = 0, off = 0;
    CASES.filter(inView).forEach(c => { isPublished(c.id) ? on++ : off++; });
    document.getElementById('cntOn').textContent  = on;
    document.getElementById('cntOff').textContent = off;

    function pass(c){
      if (!inView(c)) return false;
      const pub = isPublished(c.id);
      if (f === 'on')  return pub;
      if (f === 'off') return !pub;
      // 「募集なしを隠す」＝案件登録で「募集しない」にした案件を並べない（2026-09-18 baba）。
      if (f === 'norec') return c.recruit !== false;
      // 「自拠点の案件だけ」＝他拠点が登録した案件（ヘルプ等で混ざるもの）を並べない（2026-09-18）。
      if (f === 'mine') return !c.otherOffice;
      return true;
    }

    tbody.innerHTML = '';
    let shownTotal = 0;
    const sortMode = document.getElementById('sortMode').value;

    if (sortMode === 'registered') {
      // 登録順＝月フォルダなしの1本リスト。新しく登録した順（追加案件は登録が遅いので自然に上に来る）
      const items = CASES.filter(pass).sort((a,b) => b.addedDate - a.addedDate);
      items.forEach(appendCaseRow);
      shownTotal = items.length;
    } else {
      // カレンダー順＝月フォルダ＋各月の中を日付順（従来）
      GROUPS.forEach(g => {
        const items = CASES.filter(c => c.gkey === g.key && pass(c)).sort((a,b) => a.date - b.date);
        if (items.length === 0) return;
        shownTotal += items.length;
        const collapsed = collapsedMonths.has(g.key);

        // 月見出し
        const gr = document.createElement('tr');
        gr.className = 'group-row' + (g.past ? ' past' : '');
        gr.id = 'group-' + g.key;
        gr.setAttribute('onclick', `toggleGroup('${g.key}')`);
        gr.innerHTML = `<td colspan="8"><span class="gcaret">${collapsed ? '▶' : '▼'}</span>${g.label}${g.past ? '（終了）' : ''}<span class="g-count">${items.length}件</span></td>`;
        tbody.appendChild(gr);
        if (collapsed) return;   // 畳んでいる月は案件行を出さない

        items.forEach(appendCaseRow);
      });
    }

    empty.style.display = shownTotal === 0 ? '' : 'none';
    document.getElementById('checkCount').textContent = checkedIds.size;
    syncSelAll();
    // ⚠ 日付チップは表を描いたあとに作る（表に出ている行から日を拾うため＝表と必ず一致する）。
    buildDayChips();
  }

  // 5文字（& < > " '）を直す。title="" や value="" の中にも使うので、" と ' も要る（2026-12-25）。
  function escapeHtml(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // 確度（Aヨミ/Bヨミ/Cヨミ）の印。日別ボードと同じ（「確定」は印を出さない）。
  const yomiMarkP = { 'Aヨミ':{ t:'A', c:'a' }, 'Bヨミ':{ t:'B', c:'b' }, 'Cヨミ':{ t:'C', c:'c' } };
  function yomiHtmlP(c){
    const y = yomiMarkP[c.yomi];
    if (!y) return '';
    return `<span class="ymk ${y.c}" title="確度：${escapeHtml(c.yomi)}（まだ確定していない案件です）">${y.t}</span>`;
  }
  // 大型・オンライン・前泊の札（案件一覧と同じ見た目）。
  function sizeHtmlP(c){
    let h = '';
    if (c.big)    h += '<span class="big-mark">大型</span>';
    if (c.online) h += '<span class="fbadge fmt-online">オンライン</span>';
    if (c.stay)   h += `<span class="tag-mini stay">${escapeHtml(c.lodging || '前泊')}</span>`;
    if (c.repeat) h += `<span class="tag-mini repeat" title="リピート案件です${(c.repeatRoles || {}).all ? '&#10;これまでのD・MC：&#10;' + escapeHtml(c.repeatRoles.all).replace(/\n/g, '&#10;') : ''}">🔁 リピート${c.repeatCount ? ' ' + escapeHtml(c.repeatCount) + '回目' : ''}${c.repeatPrev ? '（前回 ' + escapeHtml(c.repeatPrev) + ((c.repeatRoles || {}).prev ? '・' + escapeHtml(c.repeatRoles.prev) : '') + '）' : ''}</span>`;
    return h;
  }

  // 備考の開閉
  function toggleNote(id){
    const nr = document.getElementById('note-' + id);
    if (!nr) return;
    nr.style.display = nr.style.display === 'none' ? 'table-row' : 'none';
  }

  // ===== チェック（個別・全選択）=====
  function onCheck(id, checked){
    if (checked) checkedIds.add(id); else checkedIds.delete(id);
    document.getElementById('checkCount').textContent = checkedIds.size;
    syncSelAll();
  }
  function toggleAll(checked){
    // 表示中の行だけを対象に全選択／解除
    document.querySelectorAll('#pubBody input[type="checkbox"]').forEach(cb => {
      const tr = cb.closest('tr');
      const onchange = cb.getAttribute('onchange') || '';
      const m = onchange.match(/onCheck\('([^']+)'/);
      if (!m) return;
      cb.checked = checked;
      if (checked) checkedIds.add(m[1]); else checkedIds.delete(m[1]);
    });
    document.getElementById('checkCount').textContent = checkedIds.size;
  }
  function syncSelAll(){
    const boxes = Array.from(document.querySelectorAll('#pubBody input[type="checkbox"]'));
    const all = boxes.length > 0 && boxes.every(cb => cb.checked);
    const sa = document.getElementById('selAll');
    if (sa) sa.checked = all;
  }

  // ===== 公開ON/OFF（1件）=====
  function toggle(id){
    const c = CASES.find(x => x.id === id);
    const willPublish = !isPublished(id);
    if (willPublish){
      if (!confirm(`「${c.name}」をスタッフに公開します。\nスタッフの「確定アサイン」に表示されます。\n\n公開してよろしいですか？`)) return;
    } else {
      if (!confirm(`「${c.name}」の公開を取り消します。\nスタッフの画面から見えなくなります。\n\n取り消してよろしいですか？`)) return;
    }
    // 連日イベントは、ほかの日もそろえるか聞く（2026-10-16）。
    // ⚠ 公開し忘れた日があると、スタッフの「まとめてエントリー」でその日だけ入らない。
    const others = seriesMates(c).filter(x => x.id !== id && isPublished(x.id) !== willPublish);
    if (others.length > 0) {
      const days = others.map(x => (x.date.getMonth() + 1) + '/' + x.date.getDate()).join('・');
      if (confirm(`この案件は同じイベントの日が全${c.groupDays.length}日あります（リハ日なども含む）。\nほかの ${others.length}日（${days}）も一緒に${willPublish ? '公開' : '非公開に'}しますか？\n\n［OK］＝全日まとめて\n［キャンセル］＝この日だけ`)) {
        persistPublish([id].concat(others.map(x => x.id)), willPublish);
        return;
      }
    }
    persistPublish([id], willPublish);
  }

  // ===== まとめて公開／非公開（チェックしたもの）=====
  function bulkPublish(toPublish){
    if (checkedIds.size === 0){ alert('チェックボックスで案件を選んでください。'); return; }
    const word = toPublish ? '公開' : '非公開に';
    if (!confirm(`選んだ ${checkedIds.size} 件をまとめて${word}します。\n\nよろしいですか？`)) return;
    const ids = Array.from(checkedIds);
    checkedIds.clear();
    persistPublish(ids, toPublish);
  }

  // ===== スタッフ画面を見る =====
  function openStaffView(){
    const w = window.open('/staff-portal', 'ecs_staff_view', 'width=900,height=760');
    if (!w){ alert('ポップアップがブロックされたようです。ブラウザのポップアップ許可を確認してください。'); return; }
    w.focus();
  }

  // ===== 登録日の表示 =====
  function fmtAdded(d){ return (d.getMonth() + 1) + '/' + d.getDate(); }

  // ===== 公開ボード / アーカイブ の切替 =====
  function setView(v){
    currentView = v;
    document.getElementById('tab-active').classList.toggle('active', v === 'active');
    document.getElementById('tab-archive').classList.toggle('active', v === 'archive');
    buildYmTree();
    render();
  }

  // ===== サイドバーの年月ツリー（今のビューの案件のある年月）=====
  function buildYmTree(){
    const tree = document.getElementById('ymTree');
    if (!tree) return;
    const list = CASES.filter(c => currentView === 'archive' ? c.archived : !c.archived);
    const byYear = {}; const yearOrder = [];
    GROUPS.forEach(g => {
      const count = list.filter(c => c.gkey === g.key).length;
      if (count === 0) return;
      if (!byYear[g.year]) { byYear[g.year] = []; yearOrder.push(g.year); }
      byYear[g.year].push({ key:g.key, month:g.month, count });
    });
    let html = '';
    yearOrder.forEach(y => {
      const months = byYear[y];
      const total = months.reduce((s,m) => s + m.count, 0);
      const open = (y === todayY);
      html += '<div class="ym-year"><button class="ym-year-btn" onclick="toggleYear(' + y + ')">'
        + '<span class="ym-caret" id="ymcaret-' + y + '">' + (open ? '▾' : '▸') + '</span>'
        + y + '年<span class="ym-ycount">' + total + '</span></button>'
        + '<div class="ym-months' + (open ? '' : ' collapsed') + '" id="ymmonths-' + y + '">';
      months.forEach(m => {
        html += '<button class="ym-month-btn" id="ymbtn-' + m.key + '" onclick="jumpToMonth(\'' + m.key + '\')">'
          + m.month + '月<span class="ym-mcount">' + m.count + '</span></button>';
      });
      html += '</div></div>';
    });
    tree.innerHTML = html || '<div class="muted" style="font-size:11.5px; padding:4px 10px;">案件がありません</div>';
  }
  function toggleYear(y){
    const box = document.getElementById('ymmonths-' + y);
    const car = document.getElementById('ymcaret-' + y);
    if (!box) return;
    const collapsed = box.classList.toggle('collapsed');
    if (car) car.textContent = collapsed ? '▸' : '▾';
  }
  // ===== 日付を押してその日の案件へ飛ぶ（2026-09-08 baba要望）=====
  // 【なぜ要るか】左メニューの年月フォルダは「月」までしか飛べない。
  //   月に案件が20件も並ぶと、そこから目で探し直すことになる。
  // ⚠ 並べるのは「いま表示しているぶん」の日だけ（タブ＝公開ボード/アーカイブ、
  //   絞り込み＝公開中/非公開 に合わせる）。案件の無い日を押して何も起きないと壊れて見える。
  // ⚠ 日の判定・件数はこの1か所で作る（表と別に数えると食い違う）。
  let pickedDay = '';   // いま光らせている日（チップの色を付けるためだけに持つ）
  function buildDayChips(){
    const box = document.getElementById('dayChips');
    if (!box) return;

    // 表に出ている行の日付を、そのまま拾う＝表と必ず同じ日になる。
    const counts = new Map();
    tbody.querySelectorAll('tr[data-date]').forEach(tr => {
      const k = tr.dataset.date;
      counts.set(k, (counts.get(k) || 0) + 1);
    });

    if (counts.size === 0) { box.innerHTML = ''; return; }

    const todayKey = dayKey(today);
    let html = '<span class="dc-label">日付で飛ぶ：</span>';
    Array.from(counts.keys()).sort().forEach(k => {
      const [y, m, d] = k.split('-').map(Number);
      const dt = new Date(y, m - 1, d);
      const dw = dt.getDay();
      const cls = 'day-chip'
        + (k === pickedDay ? ' on' : '')
        + (dw === 0 ? ' sun' : (dw === 6 ? ' sat' : ''))
        + (k === todayKey ? ' today' : '');
      html += '<button class="' + cls + '" onclick="jumpToDay(\'' + k + '\')"'
        + ' title="' + y + '年' + m + '月' + d + '日の案件へ移動します">'
        + m + '/' + d + '<span class="dw">（' + DOW[dw] + '）</span>'
        + '<span class="cn">' + counts.get(k) + '</span></button>';
    });
    box.innerHTML = html;
  }

  // その日の最初の案件まで移動して光らせる。
  // ⚠ 畳んである月にある日を押しても届くように、見つからなければ全部開いて描き直す
  //   （押して何も起きないのが、いちばん困るため）。
  function jumpToDay(key){
    pickedDay = key;
    let row = tbody.querySelector('tr[data-date="' + key + '"]');
    if (!row){
      collapsedMonths.clear();
      render();
      row = tbody.querySelector('tr[data-date="' + key + '"]');
    } else {
      buildDayChips();   // 押した日に色を付け直す
    }
    // ⚠ その日に案件が無いときは黙って終わらせない（押して何も起きないと壊れて見える）。
    const miss = document.getElementById('dayPickMiss');
    if (!row){
      if (miss) {
        miss.textContent = 'この日の案件はありません';
        setTimeout(function(){ miss.textContent = ''; }, 2500);
      }
      return;
    }
    if (miss) miss.textContent = '';

    row.scrollIntoView({ behavior:'smooth', block:'center' });
    row.classList.remove('flash'); void row.offsetWidth; row.classList.add('flash');
    setTimeout(() => row.classList.remove('flash'), 1600);
  }

  /** 今日の日付キー（「今日へ」ボタン用）。 */
  function todayKeyStr(){ return dayKey(today); }

  let flashTimer = null;
  function jumpToMonth(key){
    document.querySelectorAll('.ym-month-btn').forEach(b => b.classList.remove('active'));
    const btn = document.getElementById('ymbtn-' + key);
    if (btn) btn.classList.add('active');
    collapsedMonths.delete(key);   // 畳んでいたら開く
    render();
    const gr = document.getElementById('group-' + key);
    if (!gr) return;
    gr.scrollIntoView({ behavior:'smooth', block:'start' });
    gr.classList.remove('flash'); void gr.offsetWidth; gr.classList.add('flash');
    if (flashTimer) clearTimeout(flashTimer);
    flashTimer = setTimeout(() => gr.classList.remove('flash'), 1500);
  }

  // 他タブで公開状態が変わったら反映
  window.addEventListener('storage', render);
  window.addEventListener('focus', render);

  /**
   * 他の画面から「?project=案件ID」で開かれたら、その案件の行まで移動して光らせる。
   * ⚠ 畳んである月・過去（アーカイブ）タブに入っている案件でも見つかるようにする
   *   ＝見つからないまま「何も起きない」のがいちばん困るため。
   */
  function jumpToCaseFromUrl(){
    const want = new URLSearchParams(location.search).get('project');
    if (!want) return;

    const tryFind = () => document.getElementById('case-' + want);
    let row = tryFind();
    if (!row){
      // 畳んでいる月があるかもしれないので、ぜんぶ開いて描き直す。
      collapsedMonths.clear();
      render();
      row = tryFind();
    }
    if (!row && currentView !== 'archive'){
      // 過去の案件はアーカイブのタブにいる。そちらも探す。
      setView('archive');
      collapsedMonths.clear();
      render();
      row = tryFind();
    }
    if (!row){
      alert('この案件は公開ボードに出ていません（過去の案件・キャンセル・他の拠点の可能性があります）。');
      return;
    }
    row.scrollIntoView({ behavior:'smooth', block:'center' });
    row.classList.remove('flash'); void row.offsetWidth; row.classList.add('flash');
    setTimeout(() => row.classList.remove('flash'), 1600);
  }

  loadNotice();
  loadDeadline();
  buildYmTree();
  render();
  jumpToCaseFromUrl();   // 他の画面から「この案件」を名指しで開かれたとき
</script>
@endverbatim
@endpush
