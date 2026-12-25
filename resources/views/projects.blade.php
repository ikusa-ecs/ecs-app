@extends('layouts.app')
@section('title', '案件一覧')
@section('h1', '案件一覧')
@php($active = 'projects')

@push('head')
{{-- 案件データは DB から（Controller が cases.js と同じ形に整えて渡す）。
     これまでの <script src="/ecs/data/cases.js"> の代わり。表示JSはそのまま動く。 --}}
<script>
  window.ECS_CASES = @json($cases);
  window.ECS_CSRF = '{{ csrf_token() }}';   // ケータリング等の保存に使う合言葉
  window.ECS_REPEAT_CLIENTS = @json($repeatClients ?? []);   // リピート（常連）クライアント名の集合（名前→true）
  window.ECS_EMPLOYEES = @json($employees ?? []);   // D／SDプルダウン用の社員一覧（id,name）
  window.ECS_GOODS_EMPLOYEES = @json($goodsEmployees ?? []);   // 物品担当の候補（在籍の社員ぜんぶ・id,name）。名前を打つと候補が出る欄で使う（2026-11-30）
  window.ECS_SHOW_OFFICE = @json($showOfficeBadge ?? false);   // 拠点バッジを出すか（全拠点表示のときだけ）
  window.ECS_CAN_SHARE = @json($canManageShare ?? false);      // コピー/巻き取り操作ができるか（管理者以上）
  window.ECS_OFFICE_LIST = @json($officeOptions ?? []);        // 絞り込み「拠点」の選択肢（拠点マスタの順）
  window.ECS_OFFICE_OPTIONS = @json($officeOptionMap ?? new stdClass);   // 拠点ごとの「移動・車両」「音響機材」の選択肢（正本＝OfficeOptions）
  window.ECS_OFFICE_OPTION_DEFAULTS = @json($officeOptionDefaults ?? new stdClass);   // 上に無いときの受け皿（同じく OfficeOptions から）
</script>
@verbatim
<style>
    /* 案件一覧モック専用スタイル */

    /* 絞り込みバー */
    .filter-bar {
      display: flex; align-items: flex-end; gap: 14px; flex-wrap: wrap;
    }
    .filter-bar .f-item { display: flex; flex-direction: column; gap: 5px; }
    .filter-bar .f-item label { font-size: 12px; font-weight: 600; color: var(--muted); }
    .filter-bar .f-item input,
    .filter-bar .f-item select {
      padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px;
      font-size: 13.5px; font-family: inherit; background: #fff; min-width: 130px;
    }
    .filter-bar .f-item input:focus,
    .filter-bar .f-item select:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }
    .filter-bar .spacer { flex: 1; }

    /* 件数表示 */
    .count-line { font-size: 13px; color: var(--muted); margin: 16px 0 8px; }
    .count-line b { color: var(--ink); }

    /* 見出しは折り返さない */
    table.tbl th { white-space: nowrap; }
    table.tbl td { vertical-align: middle; }

    /* 日程グループの見出し行 */
    tr.group-row td {
      background: var(--brand-soft); color: var(--brand-dark);
      font-weight: 700; font-size: 13px; padding: 9px 12px;
      border-bottom: 1px solid var(--line);
    }
    tr.group-row .g-count { color: var(--muted); font-weight: 600; margin-left: 8px; font-size: 12px; }
    tr.group-row.past td { background: #f1ece3; color: var(--muted); }
    /* 見出しはクリックでその月を開閉できる */
    tr.group-row { cursor: pointer; }
    tr.group-row td:hover { filter: brightness(0.97); }
    .gcaret { display: inline-block; width: 14px; font-size: 11px; }

    /* クリックで開く案件行 */
    tr.main-row { cursor: pointer; }
    tr.main-row:hover { background: #f7f1e6; }
    td.caret-cell { width: 24px; text-align: center; color: var(--muted); }
    td.caret-cell .caret { font-size: 11px; }

    /* 日付セル */
    td.date-cell { white-space: nowrap; font-variant-numeric: tabular-nums; }
    td.date-cell .dow { font-size: 11.5px; color: var(--muted); margin-left: 3px; }
    td.date-cell .dow.sun { color: var(--danger); }
    td.date-cell .dow.sat { color: var(--brand-ink); }

    /* 確度（ヨミ）の小マーク（日程の横）。確定は表示しない */
    .ymk { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; }
    .ymk.a { background: var(--brand-soft); color: var(--brand-dark); }
    .ymk.b { background: var(--warn-soft);  color: var(--warn-ink); }
    .ymk.c { background: var(--chip-bg);    color: #7a6a58; }
    /* 大型マーク（日程のヨミの横） */
    .big-mark { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; background: var(--brand-fill); color: #fff; }

    /* 案件名セル（3行：コンテンツ名／実施形態／会社名） */
    td.proj-cell { min-width: 190px; }
    td.proj-cell strong { font-size: 14px; display: inline-block; margin-bottom: 3px; }
    .sub-info { font-size: 11.5px; color: var(--muted); margin-top: 3px; line-height: 1.45; }

    /* 案件名の横の小タグ */
    .tag-mini { font-size: 10.5px; padding: 1px 6px; border-radius: 999px; font-weight: 700; margin-left: 5px; }
    .tag-mini.add   { background: var(--danger-soft); color: var(--danger-ink); }
    .tag-mini.multi { background: var(--brand-soft);  color: var(--brand-dark); }
    .tag-mini.yobi  { background: var(--warn-soft);   color: var(--warn-ink); }
    .tag-mini.reha  { background: var(--chip-bg);     color: #7a6a58; }
    /* 区分の札（2026-09-28 baba要望）。本番は数が多いので、いちばん目立たない灰色にする。 */
    .tag-mini.setup { background: #e6eef7;            color: #40587a; }
    .tag-mini.honban{ background: #f1ece4;            color: #a8998a; }
    .tag-mini.stay  { background: #e8833a;            color: #fff; }
    .tag-mini.draft { background: #6b5544;            color: #fff; }
    .tag-mini.repeat{ background: var(--brand-fill);       color: #fff; }  /* リピート（常連）クライアント */

    /* 下書きの行（準備中とわかるよう薄い色＋左に印） */
    tr.main-row.draft { background: #f3eee4; }
    tr.main-row.draft:hover { background: #ede5d6; }
    tr.main-row.draft td.caret-cell { box-shadow: inset 3px 0 0 #6b5544; }

    /* 日程の下に出すタグ（追加案件・前泊） */
    td.date-cell .date-tags { margin-top: 5px; white-space: normal; }
    td.date-cell .date-tags .tag-mini { margin-left: 0; margin-right: 4px; }

    /* 実施形態の色分けバッジ */
    .fbadge { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; }
    .fbadge.fmt-real   { background: #e7f0e9; color: #3f7d52; }  /* リアル */
    .fbadge.fmt-long   { background: #fdecd9; color: #b4530a; }  /* リアルロング */
    .fbadge.fmt-online { background: var(--info-soft); color: var(--info-ink); }  /* オンライン */
    .fbadge.fmt-arena  { background: var(--accent2-soft); color: var(--accent2-ink); }  /* ARENA場所貸し */
    .fbadge.fmt-other  { background: #e1f1ee; color: #0f766e; }  /* 他拠点 */
    .fbadge.fmt-etc    { background: var(--chip-bg); color: #7a6a58; }  /* その他 */
    /* キャンセル（2026-08-26）。実施形態のかわりにこれを出す。 */
    .fbadge.fmt-cancel { background: #fbe4e4; color: #b42318; }
    .fmt-was { font-size: 10.5px; color: #a89684; margin-left: 6px; }
    /* キャンセルの行は薄く見せる（一覧に出しているときに見分けだすため）。 */
    tr.main-row.row-cancelled .proj-cell strong { text-decoration: line-through; color: #a89684; }
    tr.main-row.row-cancelled { background: #fdf7f6; }

    /* 集合・解散時間（＋下に小さく 入場/開始/終了） */
    td.time-cell { white-space: nowrap; font-variant-numeric: tabular-nums; font-size: 13px; }
    td.time-cell .ev { font-size: 11px; color: var(--muted); margin-top: 2px; white-space: nowrap; }
    /* 本番時間未定＝「入れ忘れ」ではなく「まだ決まっていない」ことが分かるように色を付ける */
    td.time-cell .ev.tbd { color: #8a5a10; font-weight: 700; }

    /* 参加者 / チーム数 */
    td.pt-cell { white-space: nowrap; font-variant-numeric: tabular-nums; }
    td.pt-cell .sep { color: var(--muted); margin: 0 2px; }

    /* 担当（営業＋ディレクターを上下2段に） */
    td.person { white-space: nowrap; }
    td.person .dir-line { font-size: 11.5px; color: var(--muted); margin-top: 2px; }

    /* 状況（募集＋アサインを上下2段に） */
    td.status-cell .st-asgn { margin-top: 4px; }

    /* 状況 */
    td.status-cell { white-space: nowrap; }
    td.status-cell .na, td.recruit-cell .na { color: var(--muted); }

    /* 募集状態 */
    td.recruit-cell { white-space: nowrap; }
    .recruit-badge { font-size: 11.5px; font-weight: 700; padding: 2px 9px; border-radius: 999px; }
    .recruit-badge.open   { background: #16a34a; color: #fff; }            /* 募集中＝目立つ緑 */
    .recruit-badge.closed { background: var(--chip-bg); color: #7a6a58; }  /* 締切 */
    .recruit-badge.pre    { background: var(--warn-soft); color: var(--warn-ink); }/* 募集前 */
    .recruit-badge.draft  { background: #6b5544; color: #fff; }            /* 下書き＝準備中 */
    .recruit-badge.unpub  { background: #f3ece4; color: #8a5a10; border: 1px solid #e6d8c8; } /* 未公開＝スタッフにまだ見えていない */

    /* 操作リンク */
    td.ops a { font-size: 12.5px; margin-right: 10px; white-space: nowrap; }
    /* 削除は目立たせすぎない補助的な赤リンク（キャンセル案件を消す用・元に戻せない） */
    td.ops a.del-link { color: var(--danger); }

    /* ===== 詳細（折りたたみ）行 ===== */
    tr.detail-row > td { background: #faf6ee; padding: 10px 16px 11px; border-bottom: 1px solid var(--line); }
    .detail-panel { display: flex; flex-wrap: wrap; gap: 10px 22px; align-items: flex-start; }
    .detail-panel .d-item { display: flex; flex-direction: column; gap: 4px; min-width: 120px; }
    .detail-panel .d-label { font-size: 11px; font-weight: 700; color: var(--muted); }
    .detail-panel .checks { display: flex; gap: 12px; align-items: center; padding-top: 3px; }
    .detail-panel .checks label { font-size: 12.5px; display: inline-flex; align-items: center; gap: 4px; cursor: pointer; }
    .detail-panel .checks span { font-size: 12.5px; display: inline-flex; align-items: center; gap: 4px; }

    /* 準備チェックの横に制作・記録（ロゴ/カメラ/事例記事/動画）を並べる */
    .detail-panel .prep-pub { display: flex; gap: 14px 28px; align-items: flex-start; flex-wrap: wrap; padding-top: 3px; }
    .detail-panel .pub-inline { display: flex; gap: 6px 16px; align-items: center; flex-wrap: wrap; }
    .detail-panel .pub-inline .pub-cap { font-size: 11px; font-weight: 700; color: var(--muted); }
    .detail-panel .pub-inline .pub-item { font-size: 12.5px; }
    .detail-panel .pub-inline .pub-item .pub-k { color: var(--muted); margin-right: 4px; }

    /* ケータリング：選べるプルダウン＋「無」以外のとき出るメモ欄 */
    .detail-panel .pub-inline .cat-ctl { display: inline-flex; align-items: center; gap: 6px; }
    .detail-panel .cat-select {
      border: 1px solid var(--line); background: #fff; border-radius: 8px;
      padding: 4px 6px; font-family: inherit; font-size: 12.5px; color: var(--ink); cursor: pointer;
    }
    .detail-panel .cat-note {
      border: 1px solid var(--line); border-radius: 8px; padding: 5px 8px;
      font-family: inherit; font-size: 12.5px; min-width: 220px;
    }
    .detail-panel .cat-select:focus, .detail-panel .cat-note:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }

    /* 運営シート（スプレッドシート）リンク */
    .sheet-link {
      display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px;
      padding: 6px 10px; border: 1px solid var(--line); border-radius: 8px;
      background: var(--surface-3); white-space: nowrap; color: var(--ink);
    }
    .sheet-link:hover { background: var(--surface-hover); text-decoration: none; }
    .sheet-link.create { color: var(--brand-dark); }

    /* セル内インライン編集プルダウン（コンパクト） */
    .cell-edit {
      min-width: 92px; border: 1px solid var(--line); background: #fff;
      border-radius: 8px; padding: 5px 7px; font-family: inherit; font-size: 12.5px;
      color: var(--ink); cursor: pointer; appearance: auto;
    }
    .cell-edit:focus { outline: 2px solid var(--brand-soft); border-color: var(--brand); }

    /* 移動・音響を縦に並べる小項目 */
    .mini-field { display: flex; align-items: center; gap: 5px; }
    .mini-field + .mini-field { margin-top: 5px; }
    .mini-field .mini-label { font-size: 11px; color: var(--muted); white-space: nowrap; width: 28px; }

    /* 移動・音響を「いくつでも選べる」形にした（2026-08-25 baba要望）。
       狭いセルに収めるため、いま選んでいるものを押すとチェックが開く。 */
    .pick-pop { flex: 1; min-width: 0; }
    .pick-pop > summary {
      list-style: none; cursor: pointer; font-size: 12px; padding: 3px 8px;
      border: 1px solid var(--line); border-radius: 6px; background: var(--surface-3);
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .pick-pop > summary::-webkit-details-marker { display: none; }
    .pick-pop > summary:hover { background: #f6f1ea; }
    .pick-pop[open] > summary { border-color: var(--brand); }
    /* ⚠ その場で下に開く（浮かせない）。表が横スクロールする枠の中にあるので、
       浮かせると枠に切られて見えなくなることがあるため。 */
    .pick-pop .pick-list {
      margin-top: 4px; max-height: 220px; overflow: auto; padding: 8px 10px;
      background: #fff; border: 1px solid var(--line); border-radius: 8px;
    }
    .pick-pop .pick-list label {
      display: flex; align-items: center; gap: 6px; font-size: 12.5px;
      padding: 3px 0; cursor: pointer; white-space: nowrap;
    }
    .pick-pop .pick-list input { margin: 0; }

    /* 備考の📝マーク（案件名の横） */
    .note-flag { font-size: 13px; margin-left: 5px; cursor: pointer; }

    /* 詳細内の備考テキスト */
    .note-text {
      font-size: 12.5px; color: var(--ink); line-height: 1.5;
      background: #fff; border: 1px solid var(--line); border-radius: 8px;
      padding: 7px 10px; max-width: 640px; white-space: pre-wrap;
    }

    /* 該当なし表示 */
    .empty-row td { text-align: center; color: var(--muted); padding: 28px 0; }

    /* 一覧 / 下書き の切替タブ */
    .list-tabs { display: flex; gap: 6px; margin: 0 0 14px; }
    .list-tab {
      padding: 9px 18px; border: 1px solid var(--line); border-radius: 8px 8px 0 0;
      background: var(--surface-3); color: var(--muted); font-size: 13.5px; font-weight: 600; cursor: pointer;
    }
    .list-tab:hover { background: var(--surface-hover); text-decoration: none; }
    .list-tab.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
    .tab-badge {
      display: inline-block; min-width: 18px; padding: 0 6px; margin-left: 4px;
      border-radius: 999px; background: #6b5544; color: #fff;
      font-size: 11.5px; font-weight: 700; text-align: center;
    }
    .list-tab.active .tab-badge { background: rgba(255,255,255,.35); }

    /* 社員・ディレクター集計（ボタンで開くパネル） */
    .agg-bg {
      display: none; position: fixed; inset: 0; background: rgba(15,23,42,.5);
      z-index: 60; align-items: flex-start; justify-content: center; padding: 40px 16px; overflow: auto;
    }
    .agg-bg.show { display: flex; }
    .agg-modal { background: #fff; border-radius: 14px; width: 920px; max-width: 96vw; box-shadow: 0 24px 60px rgba(0,0,0,.4); }
    .agg-head { display: flex; align-items: center; gap: 12px; padding: 16px 22px; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
    .agg-head h2 { margin: 0; font-size: 17px; }
    .agg-head .month-nav { display: flex; align-items: center; gap: 8px; }
    .agg-head .month-nav button { border: 1px solid var(--line); background: var(--surface-3); border-radius: 8px; width: 30px; height: 30px; font-size: 15px; cursor: pointer; font-family: inherit; }
    .agg-head .month-nav .mon { font-size: 14px; font-weight: 700; min-width: 96px; text-align: center; }
    .agg-head .spacer { flex: 1; }
    .agg-close { border: 1px solid var(--line); background: var(--surface-3); border-radius: 8px; width: 34px; height: 34px; font-size: 18px; cursor: pointer; font-family: inherit; }
    .agg-body { padding: 16px 22px 24px; }
    .agg-body .note { font-size: 12.5px; color: var(--muted); margin: 0 0 12px; line-height: 1.6; }
    .agg-body table.tbl th.num, .agg-body table.tbl td.num { text-align: right; font-variant-numeric: tabular-nums; }
    .agg-body table.tbl td.nm { font-weight: 600; }
    .agg-body tr.agg-total td { font-weight: 700; background: var(--brand-soft); color: var(--brand-dark); }
    .agg-body .col-grp { color: var(--muted); font-size: 11px; font-weight: 600; }

    /* ===== サイドバーの年月フォルダ ===== */
    .ym-tree { margin: 2px 0 2px 8px; display: flex; flex-direction: column; gap: 1px; }
    .ym-year-btn, .ym-month-btn {
      display: flex; align-items: center; gap: 6px; width: 100%;
      border: none; background: none; cursor: pointer; font-family: inherit;
      color: #6e5b49; text-align: left; border-radius: 8px;
    }
    .ym-year-btn  { padding: 6px 10px; font-size: 12.5px; font-weight: 700; }
    .ym-month-btn { padding: 5px 10px 5px 26px; font-size: 12.5px; }
    .ym-year-btn:hover, .ym-month-btn:hover { background: #dccbb1; color: var(--ink); }
    .ym-month-btn.active { background: var(--brand-fill); color: #fff; font-weight: 700; }
    .ym-caret { width: 12px; font-size: 10px; color: #a08a73; flex-shrink: 0; }
    .ym-year-btn .ym-ycount, .ym-month-btn .ym-mcount {
      margin-left: auto; font-size: 11px; color: #a08a73; font-weight: 600;
    }
    .ym-month-btn.active .ym-mcount { color: rgba(255,255,255,.85); }
    .ym-months { display: flex; flex-direction: column; gap: 1px; }
    .ym-months.collapsed { display: none; }

    /* 月へジャンプしたときの見出し点滅 */
    @keyframes groupFlash {
      0%   { background: var(--brand-fill); color: #fff; }
      100% { background: var(--brand-soft); color: var(--brand-dark); }
    }
    tr.group-row.flash td { animation: groupFlash 1.4s ease-out; }

    /* ===== アサイン表へ書き出し モーダル ===== */
    .exp-bg {
      display: none; position: fixed; inset: 0; background: rgba(15,23,42,.5);
      z-index: 70; align-items: flex-start; justify-content: center; padding: 40px 16px; overflow: auto;
    }
    .exp-bg.show { display: flex; }
    .exp-modal { background: #fff; border-radius: 14px; width: 780px; max-width: 96vw; box-shadow: 0 24px 60px rgba(0,0,0,.4); }
    .exp-head { display: flex; align-items: center; gap: 12px; padding: 16px 22px; border-bottom: 1px solid var(--line); }
    .exp-head h2 { margin: 0; font-size: 17px; }
    .exp-head .spacer { flex: 1; }
    .exp-body { padding: 16px 22px 22px; }
    .exp-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
    .exp-row label { font-size: 13px; font-weight: 600; color: var(--muted); }
    .exp-row select { padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px; font-size: 13.5px; font-family: inherit; background: #fff; }
    .exp-count { font-size: 13px; color: var(--muted); }
    .exp-count b { color: var(--ink); }
    .exp-ta {
      width: 100%; height: 200px; box-sizing: border-box; font-family: Consolas, "Courier New", monospace;
      font-size: 12px; border: 1px solid var(--line); border-radius: 8px; padding: 10px;
      white-space: pre; overflow: auto; background: #faf6ee; color: var(--ink);
    }
    .exp-steps { font-size: 12.5px; color: var(--ink); line-height: 1.8; background: #f3ece0; border-radius: 8px; padding: 11px 14px; margin-top: 12px; }
    .exp-steps b { color: var(--brand-dark); }
    .copied-msg { color: var(--ok); font-weight: 700; font-size: 13px; margin-left: 8px; display: none; }
    .copied-msg.show { display: inline; }

    /* ===== 表示の切替（📋 一覧 / 📅 カレンダー） ===== */
    .view-tabs { display: flex; gap: 6px; margin: 0 0 10px; }
    .view-tab {
      padding: 8px 16px; border: 1px solid var(--line); border-radius: 999px;
      background: var(--surface-3); color: var(--muted); font-size: 13.5px; font-weight: 700;
      cursor: pointer; font-family: inherit;
    }
    .view-tab:hover { background: var(--surface-hover); }
    .view-tab.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }

    /* ===== カレンダー表示（ダッシュボードの危険日カレンダーと同じ見た目にそろえる） ===== */
    .cal-head { display: flex; align-items: center; gap: 10px; }
    .cal-head .mlabel { font-size: 15px; font-weight: 700; min-width: 120px; text-align: center; }
    .cal-nav { border: 1px solid var(--line); background: var(--surface-3); border-radius: 8px; width: 32px; height: 32px; cursor: pointer; font-size: 16px; line-height: 1; font-family: inherit; }
    .cal-nav:hover { background: var(--brand-soft); }
    .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; margin-top: 8px; }
    .cal-dow { text-align: center; font-size: 11.5px; font-weight: 700; color: var(--muted); padding: 2px 0; }
    .cal-dow.sat { color: #3b6db5; }
    .cal-dow.sun { color: var(--danger); }
    .cal-cell { min-height: 92px; border: 1px solid var(--line); border-radius: 6px; padding: 3px 4px 5px; background: #fff; }
    .cal-cell.empty { background: transparent; border: none; }
    .cal-cell.today { outline: 2px solid var(--brand); outline-offset: -2px; }
    .cal-cell.has { background: #fbf8f2; }
    .cal-cell .cal-day { display: flex; align-items: baseline; gap: 5px; }
    .cal-cell .dnum { font-size: 12.5px; font-weight: 700; color: var(--ink); }
    .cal-cell.sat .dnum { color: #3b6db5; }
    .cal-cell.sun .dnum { color: var(--danger); }
    .cal-cell .cnum { font-size: 10.5px; font-weight: 700; color: var(--brand-dark); }

    /* マスの中に並べる案件（クリックで一覧のその行へ） */
    .cal-ev {
      display: block; width: 100%; box-sizing: border-box; text-align: left;
      border: none; border-radius: 5px; padding: 2px 5px; margin-top: 3px;
      font-family: inherit; font-size: 10.5px; font-weight: 600; line-height: 1.45;
      color: #fff; background: var(--brand-fill); cursor: pointer;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .cal-ev:hover { filter: brightness(1.12); }
    /* 拠点ごとの色（一覧の拠点バッジと同じ色にそろえる） */
    .cal-ev.of-tokyo    { background: #8a5a33; }
    .cal-ev.of-osaka    { background: #a14b3c; }
    .cal-ev.of-nagoya   { background: #c2410c; }
    .cal-ev.of-fukuoka  { background: #7c5aa6; }
    .cal-ev.of-tohoku   { background: #5f8079; }
    .cal-ev.of-sapporo { background: #3f6fa3; }
    .cal-ev.of-etc      { background: #6b7280; }
    .cal-ev.draft       { background: #6b5544; }
    .cal-legend { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 10px; font-size: 11.5px; color: var(--muted); }
    .cal-legend .lg { display: inline-flex; align-items: center; gap: 5px; }
    .cal-legend .sw { width: 14px; height: 14px; border-radius: 4px; border: 1px solid var(--line); display: inline-block; }
    .cal-none { font-size: 12.5px; color: var(--muted); text-align: center; padding: 18px 0 4px; }

    /* カレンダーから飛んできた行を少しだけ光らせる（どこに来たか分かるように） */
    @keyframes rowFlash {
      0%   { background: var(--brand-soft); }
      100% { background: transparent; }
    }
    tr.main-row.flash td { animation: rowFlash 1.8s ease-out; }

    /* ===== スマホ（720px以下）=====
       この画面は絞り込み欄が min-width:130px、日付欄が140px×2、書き出しボタンが4つ横並びで、
       合計するとスマホの幅（375px）を大きく超えていた＝ページごと横に伸びて読めなかった。
       狭いときだけ「1列に積む・欄を幅いっぱいに・ボタンは2つずつ折り返す」に切り替える。 */
    @media (max-width: 720px) {
      .filter-bar { gap: 10px; }
      /* 絞り込みは1項目＝1行。欄は幅いっぱいに伸ばす（固定130pxをやめる）。 */
      .filter-bar .f-item { flex: 1 1 100%; min-width: 0; }
      .filter-bar .f-item input,
      .filter-bar .f-item select { width: 100%; min-width: 0; font-size: 16px; }
      .filter-bar .spacer { display: none; }

      /* 開催日の「〜」は縦に折り返さず、2つの日付欄で幅を分け合う。 */
      .f-dates { flex-wrap: wrap; }
      .f-dates input[type="date"] { width: auto !important; flex: 1 1 40%; }

      /* 書き出し・登録ボタンは2つずつ折り返して、指で押せる大きさにする。 */
      .f-actions { flex-wrap: wrap; }
      .f-actions .btn { flex: 1 1 calc(50% - 4px); justify-content: center; text-align: center; font-size: 12.5px; padding: 10px 8px; }

      /* 表示切替・一覧/下書きタブは折り返す */
      .view-tabs, .list-tabs { flex-wrap: wrap; }
      .view-tab, .list-tab { flex: 1 1 auto; text-align: center; }

      /* 案件を開いたときの詳細も1列に積む */
      .detail-panel { gap: 10px 14px; }
      .detail-panel .d-item { flex: 1 1 100%; min-width: 0; }
      .detail-panel .cat-select,
      .detail-panel .cat-note { max-width: 100%; min-width: 0; }
      .mini-field input, .mini-field select { min-width: 0; }

      /* カレンダー表示は7列のまま（曜日が縦に揃っていないと意味がないため）、マス目を小さくする */
      .cal-head .mlabel { min-width: 0; flex: 1; font-size: 14px; }
      .cal-grid { gap: 2px; }
      .cal-cell { min-height: 58px; padding: 2px 2px 3px; }
      .cal-cell .dnum { font-size: 11px; }
      .cal-ev { font-size: 9px; padding: 1px 3px; }
    }

    /* ===== 黒ベース（2026-09-09）=====
       白い面と茶色の文字を、黒地でも読める色に置き換える。
       ⚠ 色の意味（緑＝募集中／赤＝キャンセル・注意／橙＝未公開／拠点ごとの色）は変えない。
       ⚠ 変数（--panel など）の定義は public/ecs/style.css にある。
       ⚠ カレンダーの「案件あり」の色は凡例の見本がHTMLに直書きなので、
          --pj-has-bg という入れ物にして、本体と凡例が必ず同じ色になるようにしてある。 */
    :root { --pj-has-bg: #fbf8f2; }
    html[data-theme="dark"] { --pj-has-bg: #2a2f38; }
    /* 絞り込み・行の色 */
    html[data-theme="dark"] .filter-bar .f-item input,
    html[data-theme="dark"] .filter-bar .f-item select { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] tr.group-row.past td { background: var(--surface-2); }
    html[data-theme="dark"] tr.main-row:hover { background: var(--surface-3); }
    html[data-theme="dark"] tr.main-row.draft { background: #22252b; }
    html[data-theme="dark"] tr.main-row.draft:hover { background: #2a2e35; }
    /* 確度・大型・小タグ */
    html[data-theme="dark"] .ymk.b { color: var(--warn-ink); }
    html[data-theme="dark"] .ymk.c { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .big-mark { color: #ffffff; }
    html[data-theme="dark"] .tag-mini.add    { color: var(--danger-ink); }
    html[data-theme="dark"] .tag-mini.yobi   { color: var(--warn-ink); }
    html[data-theme="dark"] .tag-mini.reha   { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .tag-mini.setup  { background: var(--accent-soft, var(--chip-bg)); color: var(--ink); }
    html[data-theme="dark"] .tag-mini.honban { background: var(--chip-bg); color: var(--muted); }
    html[data-theme="dark"] .tag-mini.repeat { color: #ffffff; }
    /* 実施形態のバッジ */
    html[data-theme="dark"] .fbadge.fmt-real   { background: var(--ok-soft); color: var(--ok-ink); }
    html[data-theme="dark"] .fbadge.fmt-long   { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .fbadge.fmt-online { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .fbadge.fmt-arena  { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .fbadge.fmt-other  { background: #12302c; color: #7ed8c6; }
    html[data-theme="dark"] .fbadge.fmt-etc    { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .fbadge.fmt-cancel { background: var(--danger-soft); color: var(--danger-ink); }
    html[data-theme="dark"] .fmt-was { color: var(--muted); }
    html[data-theme="dark"] tr.main-row.row-cancelled { background: #2a2022; }
    html[data-theme="dark"] tr.main-row.row-cancelled .proj-cell strong { color: var(--muted); }
    html[data-theme="dark"] td.time-cell .ev.tbd { color: var(--warn-ink); }
    /* 募集状態 */
    html[data-theme="dark"] .recruit-badge.closed { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .recruit-badge.pre    { color: var(--warn-ink); }
    html[data-theme="dark"] .recruit-badge.unpub  { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
    /* 詳細（折りたたみ）行と入力欄 */
    html[data-theme="dark"] tr.detail-row > td { background: var(--surface-2); }
    html[data-theme="dark"] .detail-panel .cat-select,
    html[data-theme="dark"] .detail-panel .cat-note { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .sheet-link { background: var(--surface-3); }
    html[data-theme="dark"] .sheet-link:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .cell-edit { background: var(--surface-2); }
    html[data-theme="dark"] .pick-pop > summary { background: var(--surface-3); }
    html[data-theme="dark"] .pick-pop > summary:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .pick-pop .pick-list { background: var(--panel); }
    html[data-theme="dark"] .note-text { background: var(--surface-2); }
    /* 一覧 / 下書き のタブ */
    html[data-theme="dark"] .list-tab { background: var(--surface-3); }
    html[data-theme="dark"] .list-tab:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .list-tab.active { color: #ffffff; }
    /* 集計・書き出しのモーダル */
    html[data-theme="dark"] .agg-modal { background: var(--panel); }
    html[data-theme="dark"] .agg-head .month-nav button { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .agg-close { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .exp-modal { background: var(--panel); }
    html[data-theme="dark"] .exp-row select { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .exp-ta { background: var(--surface-2); }
    html[data-theme="dark"] .exp-steps { background: var(--surface-2); }
    html[data-theme="dark"] .copied-msg { color: var(--ok-ink); }
    /* サイドバーの年月フォルダ（ふだんの色は共通CSS側で黒に切り替わる） */
    /* 表示の切替とカレンダー */
    html[data-theme="dark"] .view-tab { background: var(--surface-3); }
    html[data-theme="dark"] .view-tab:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .view-tab.active { color: #ffffff; }
    html[data-theme="dark"] .cal-nav { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .cal-dow.sat { color: var(--info-ink); }
    html[data-theme="dark"] .cal-cell { background: var(--panel); }
    html[data-theme="dark"] .cal-cell.empty { background: transparent; }
    html[data-theme="dark"] .cal-cell.has { background: var(--pj-has-bg); }
    html[data-theme="dark"] .cal-cell.sat .dnum { color: var(--info-ink); }
    /* 拠点まわり（下の2つ目の <style> にある指定を、黒地向けに上書きする） */
    html[data-theme="dark"] .of-mine { color: var(--ok-ink); background: var(--ok-soft); border-color: var(--ok-line); }
    html[data-theme="dark"] .of-share.takeover { color: var(--warn-ink); background: var(--warn-soft); border-color: var(--warn-line); }

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
       ⚠ 既定（ベージュ）の見た目は変えない。 */

    /* カレンダーの「案件あり」＝薄い青（茶系の面をやめる）。凡例の見本も同じ入れ物を見ている。 */
    html[data-theme="orange"] { --pj-has-bg: #eff6ff; }

    /* 行の面（見出し・ホバー・下書き・開いた行） */
    html[data-theme="orange"] tr.group-row.past td { background: #f3f4f6; }
    html[data-theme="orange"] tr.main-row:hover { background: #f3f4f6; }
    html[data-theme="orange"] tr.main-row.draft { background: #f9fafb; }
    html[data-theme="orange"] tr.main-row.draft:hover { background: #f3f4f6; }
    html[data-theme="orange"] tr.detail-row > td { background: #f9fafb; }

    /* 下書き＝「準備中」。色（茶）ではなく濃いグレーで伝える。 */
    html[data-theme="orange"] tr.main-row.draft td.caret-cell { box-shadow: inset 3px 0 0 #4b5563; }
    html[data-theme="orange"] .tag-mini.draft { background: #4b5563; color: #fff; }
    html[data-theme="orange"] .recruit-badge.draft { background: #4b5563; color: #fff; }
    html[data-theme="orange"] .tab-badge { background: #4b5563; }
    html[data-theme="orange"] .cal-ev.draft { background: #4b5563; }

    /* 確度（ヨミ）Cと小タグ＝意味の薄い茶バッジは灰へ */
    html[data-theme="orange"] .ymk.c { background: #f3f4f6; color: #4b5563; }
    html[data-theme="orange"] .tag-mini.reha { background: #f3f4f6; color: #4b5563; }
    html[data-theme="orange"] .tag-mini.setup { background: #f3f4f6; color: #4b5563; }
    html[data-theme="orange"] .tag-mini.honban { background: #f3f4f6; color: #9ca3af; }

    /* 実施形態バッジ＝面はグレーにそろえ、意味は文字色で出す（淡い面＋中間色の文字は白地で読みにくい）。
       ⚠ キャンセル（赤）はそのまま＝注意の色を弱めない。 */
    html[data-theme="orange"] .fbadge.fmt-real   { background: #f3f4f6; color: #166534; }
    html[data-theme="orange"] .fbadge.fmt-long   { background: #f3f4f6; color: #92400e; }
    html[data-theme="orange"] .fbadge.fmt-online { background: #f3f4f6; color: #1d4ed8; }
    html[data-theme="orange"] .fbadge.fmt-arena  { background: #f3f4f6; color: #6d28d9; }
    html[data-theme="orange"] .fbadge.fmt-other  { background: #f3f4f6; color: #0f766e; }
    html[data-theme="orange"] .fbadge.fmt-etc    { background: #f3f4f6; color: #4b5563; }
    html[data-theme="orange"] .fmt-was { color: #6b7280; }
    html[data-theme="orange"] tr.main-row.row-cancelled .proj-cell strong { color: #6b7280; }

    /* 募集状態。⚠ 未公開＝スタッフにまだ見えていない＝放置に気づけるように赤にする。 */
    html[data-theme="orange"] .recruit-badge.closed { background: #f3f4f6; color: #4b5563; }
    html[data-theme="orange"] .recruit-badge.unpub  { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }

    /* 時間が未定＝まだ決まっていない（仮）なので橙のまま。白地で読める濃さにする。 */
    html[data-theme="orange"] td.time-cell .ev.tbd { color: #b45309; }

    /* ホバー・押せる面 */
    html[data-theme="orange"] .sheet-link:hover { background: #f3f4f6; }
    html[data-theme="orange"] .list-tab:hover { background: #f3f4f6; }
    html[data-theme="orange"] .view-tab:hover { background: #f3f4f6; }
    html[data-theme="orange"] .pick-pop > summary:hover { background: #f3f4f6; }

    /* 書き出しモーダル（貼り付け用の文章・手順） */
    html[data-theme="orange"] .exp-ta { background: #f9fafb; }
    html[data-theme="orange"] .exp-steps { background: #f9fafb; }

    /* 左メニューの年月フォルダ（この画面から出している指定） */
    html[data-theme="orange"] .ym-year-btn,
    html[data-theme="orange"] .ym-month-btn { color: #4b5563; }
    html[data-theme="orange"] .ym-year-btn:hover,
    html[data-theme="orange"] .ym-month-btn:hover { background: #f3f4f6; color: #1f2328; }
    html[data-theme="orange"] .ym-caret { color: #6b7280; }
    html[data-theme="orange"] .ym-year-btn .ym-ycount,
    html[data-theme="orange"] .ym-month-btn .ym-mcount { color: #6b7280; }

    /* 土曜＝青（橙にする意味がないため。日曜の赤はそのまま） */
    html[data-theme="orange"] td.date-cell .dow.sat { color: #1d4ed8; }

    /* 拠点の色。東京は茶色なので濃いグレーへ、名古屋は橙と混ざるので紫へ。
       ⚠ 拠点名は文字でも出ているので、色を変えても情報は消えない。 */
    html[data-theme="orange"] .cal-ev.of-tokyo   { background: #374151; }
    html[data-theme="orange"] .cal-ev.of-nagoya  { background: #7c3aed; }
    html[data-theme="orange"] .of-badge.of-tokyo  { background: #374151; }
    html[data-theme="orange"] .of-badge.of-nagoya { background: #7c3aed; }
    /* 凡例の見本だけは HTML の style="" に茶色が直書きされているので、ここで上から塗る。 */
    html[data-theme="orange"] .cal-legend .lg:nth-of-type(2) .sw { background: #374151 !important; border-color: #374151 !important; }
</style>
@endverbatim
@endpush

@section('content')
@if (session('status'))
<div class="mock-note" style="background:var(--ok-soft); border-color:var(--ok-line); color:var(--ok-ink);">✓ {{ session('status') }}</div>
@endif
@include('partials.office_switch')
@include('partials.rich_note')
<style>
  /* 拠点まわり（全拠点運用・設計書19.2）：一覧の拠点バッジ・コピー操作 */
  .proj-cell .os-line { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 3px; }
  .of-badge { font-size: 10.5px; font-weight: 800; color: #fff; background: var(--brand); border-radius: 6px; padding: 2px 8px; }
  .of-badge small { font-weight: 600; opacity: .85; }
  /* 拠点ごとの色（ひと目でどこの案件か分かるように）。東北はアサイン表の日付ヘッダーと同じオリーブ。 */
  .of-badge.of-tokyo    { background: #8a5a33; }
  .of-badge.of-osaka    { background: #a14b3c; }
  .of-badge.of-nagoya   { background: #c2410c; }
  .of-badge.of-fukuoka  { background: #7c5aa6; }
  .of-badge.of-tohoku   { background: #5f8079; }
  .of-badge.of-sapporo { background: #3f6fa3; }
  .of-badge.of-etc      { background: #6b7280; }
  .of-share { font-size: 10.5px; font-weight: 700; color: var(--brand-dark); background: var(--brand-soft); border: 1px solid var(--line); border-radius: 6px; padding: 2px 8px; }
  /* 巻き取り＝相手の拠点が運営する。うちは手を出さない案件なので、ヘルプより目立たせる。 */
  .of-share.takeover { color: #9a3412; background: #ffedd5; border-color: #fdba74; font-weight: 800; }
  /* 「自拠点からも人を出す」（2026-09-30） */
  .of-help { font-size: 10.5px; font-weight: 700; color: var(--ink); display: inline-flex; align-items: center; gap: 3px; margin-left: 4px; cursor: pointer; }
  .of-mine { font-size: 10.5px; font-weight: 800; color: #166534; background: #e6f5ec; border: 1px solid var(--ok-line); border-radius: 6px; padding: 2px 8px; }
  .ops .copy-ctl { display: inline-flex; align-items: center; gap: 4px; }
  .ops .copy-ctl select { font-size: 11px; padding: 1px 4px; }

  /* ⚠ 前泊のべた塗り橙は「仮」と紛れる（橙は仮だけに使う決まり）。
     移動・宿泊の情報は藍にそろえる（他画面の宿泊タグと同じ考え方）。 */
  html[data-theme="orange"] .tag-mini.stay { background: #4338ca; color: #fff; }
</style>
@verbatim
      <div class="mock-note">ここに出ている案件は<b>登録された本物のデータ</b>です。<b>各行をクリックすると下に開き</b>、内容を確認できます。案件の中身を直すときは各行の「編集」からどうぞ。<b>リピート（常連）のクライアントは、クライアント名を押すと過去のアサインをさかのぼれます。</b><br><b>開催日が過ぎた案件は自動で「🗄 アーカイブ」タブに移ります。</b>各行の「🗄 アーカイブ」で手動でも隠せ、アーカイブタブの「↩ 戻す」で元に戻せます。<b>アーカイブに出るのは3か月前まで</b>で、それより前は左メニューの「🗂 過去案件」で見られます。<br>※ 詳細を開いたときのプルダウン（ディレクター・SD・物品担当・移動・音響）と、手動での「🗄 アーカイブ／↩ 戻す」は、<b>その場で保存されます</b>（読み込み直しても残ります）。<b>準備チェック（LINE作成・LINE招待・LINE概要送付・LINEダブチェ・引き継ぎ・台本）も、その場で保存されます。</b></div>

      <!-- 絞り込みバー -->
      <div class="panel">
        <div class="filter-bar">
          <!-- 並び順（2026-09-01 baba要望）。スタッフ公開ボードと同じ2つを出す。
               登録順＝いま登録した案件がいちばん上に来る＝入れた直後に確認しやすい。 -->
          <div class="f-item">
            <label>並び順</label>
            <select id="sortMode" onchange="applySort()" title="並び順を切り替えます">
              <option value="calendar">カレンダー順（日付・月ごと）</option>
              <option value="registered">登録順（新しい順・登録したてが上）</option>
            </select>
          </div>
          <div class="f-item">
            <label>キーワード（案件名・会場）</label>
            <input type="text" id="kw" placeholder="例）水合戦、〇〇公園" oninput="applyFilter()">
          </div>
          <div class="f-item">
            <label>確度（ヨミ）</label>
            <select id="yomi" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="確定">確定</option>
              <option value="Aヨミ">Aヨミ</option>
              <option value="Bヨミ">Bヨミ</option>
              <option value="Cヨミ">Cヨミ</option>
            </select>
          </div>
          <div class="f-item">
            <label>実施形態</label>
            <select id="format" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="リアル">リアル系</option>
              <option value="オンライン">オンライン</option>
              <option value="ARENA">ARENA場所貸し</option>
            </select>
          </div>
          <!-- 拠点（全拠点運用・設計書19.2）。選択肢はJSで入れ、「全拠点」表示のときだけ表示する。 -->
          <div class="f-item" id="fOfficeItem" style="display:none;">
            <label>拠点</label>
            <select id="office" onchange="applyFilter()">
              <option value="">すべて</option>
            </select>
          </div>
          <div class="f-item">
            <label>toC / toB</label>
            <select id="toc" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="toc">toC</option>
              <option value="tob">toB</option>
            </select>
          </div>
          <div class="f-item">
            <label>ケータリング</label>
            <select id="catering" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="あり">あり</option>
              <option value="なし">なし</option>
            </select>
          </div>
          <div class="f-item">
            <label>LINE招待</label>
            <select id="linemade" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="1">済（チェックあり）</option>
              <option value="0">未（チェックなし）</option>
            </select>
          </div>
          <div class="f-item">
            <label>日程種別</label>
            <select id="kbn" onchange="applyFilter()">
              <option value="">すべて</option>
              <option value="本番">本番</option>
              <option value="予備日">予備日</option>
              <option value="リハ">リハ</option>
            </select>
          </div>
          <!-- キャンセルになった案件を隠す（2026-08-26 baba要望・既定は隠す）。
               隠している件数を横に出す＝「消えたのかと思わない」ように。 -->
          <div class="f-item">
            <label>キャンセル</label>
            <label class="f-chk" style="display:flex; align-items:center; gap:6px; font-size:13px; padding:6px 0;">
              <input type="checkbox" id="hideCancelled" checked onchange="applyFilter()">
              <span>キャンセルは非表示にする<span id="cancelledHint" class="muted"></span></span>
            </label>
          </div>
          <!-- 開催日でしぼる。左だけ＝その日以降／右だけ＝その日まで／両方同じ日＝その1日だけ。 -->
          <div class="f-item">
            <label>開催日（この日から〜この日まで）</label>
            <div class="f-dates" style="display:flex; gap:5px; align-items:center;">
              <input type="date" id="dFrom" onchange="applyFilter()" style="width:140px;">
              <span style="color:var(--muted);">〜</span>
              <input type="date" id="dTo" onchange="applyFilter()" style="width:140px;">
              <button class="btn" type="button" onclick="clearDateFilter()" title="日付の絞り込みを外す" style="padding:5px 9px;">×</button>
            </div>
          </div>
          <div class="spacer"></div>
          <div class="f-item">
            <label>&nbsp;</label>
            <div class="f-actions" style="display:flex; gap:8px;">
              <button class="btn" type="button" onclick="openChat()">💬 チャットワーク用に書き出し</button>
              <button class="btn" type="button" onclick="openExport()">📤 アサイン表へ書き出し</button>
              <a class="btn" href="/project-import">⬆ CSVで取込</a>
              <a class="btn primary" href="/project-form">＋ 案件を登録</a>
            </div>
          </div>
        </div>
      </div>

      <!-- 表示の切替（表で見るか、カレンダーで見るか）。絞り込みはどちらにも効きます。 -->
@endverbatim
      <!-- サイドバーの年月フォルダに渡す月の一覧（押すと、その月の一覧を開く）。画面には出さない -->
      <div id="ymSource" hidden data-tree="{{ json_encode($ymTree, JSON_UNESCAPED_UNICODE) }}" data-current="{{ $monthNav['ym'] }}"></div>
      <!-- 月の切替（1か月ずつ見る・2026-10-28）。重いので、開くのは1か月ぶんだけ -->
      <div class="month-nav" style="display:flex;align-items:center;gap:8px;margin:0 0 10px;flex-wrap:wrap;">
        <a class="view-tab" href="{{ url('/projects?ym='.$monthNav['prev']) }}">‹ 前月</a>
        <strong style="font-size:16px;min-width:110px;text-align:center;">{{ $monthNav['label'] }}</strong>
        <a class="view-tab" href="{{ url('/projects?ym='.$monthNav['next']) }}">翌月 ›</a>
        @unless($monthNav['isThisMonth'])
          <a class="view-tab" href="{{ url('/projects') }}">今月へ</a>
        @endunless
        <form method="GET" action="{{ url('/projects') }}" style="margin:0;">
          <input type="month" name="ym" value="{{ $monthNav['ym'] }}" onchange="this.form.submit()" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;">
        </form>
        <form method="GET" action="{{ url('/projects') }}" style="margin:0;display:flex;gap:6px;align-items:center;">
          <input type="search" name="q" value="{{ $searchQ }}" placeholder="全期間から探す（案件名・会社名）" style="padding:5px 8px;border:1px solid var(--line);border-radius:6px;min-width:220px;">
          <button type="submit" class="view-tab">🔍 探す</button>
        </form>
      </div>
      @if($searchQ !== '')
        <div style="margin:0 0 10px;font-size:14px;">
          「{{ $searchQ }}」の検索結果（全期間）：{{ $cases->count() }}件
          @if($searchTruncated)<span style="color:var(--warn-ink);">（新しい順に{{ $searchLimit }}件まで。もっと絞ってください）</span>@endif
          <a href="{{ url('/projects?ym='.$monthNav['ym']) }}" style="margin-left:8px;">月の一覧に戻る</a>
        </div>
      @endif
@verbatim

      <div class="view-tabs">
        <button type="button" class="view-tab active" id="vtab-list" onclick="switchView('list')">📋 一覧</button>
        <button type="button" class="view-tab" id="vtab-cal" onclick="switchView('cal')">📅 カレンダー</button>
      </div>

      <!-- 案件一覧 / 下書き の切替タブ -->
      <div class="list-tabs">
        <a class="list-tab active" id="tab-list" onclick="switchTab('list')">案件一覧</a>
        <a class="list-tab" id="tab-draft" onclick="switchTab('draft')">下書き <span class="tab-badge" id="draftCount">0</span></a>
        <a class="list-tab" id="tab-archived" onclick="switchTab('archived')">🗄 アーカイブ <span class="tab-badge" id="archivedCount">0</span></a>
        <!-- 2026-10-09：この一覧は3か月より前の案件を読まない（重くしないため）。それより前は過去案件の画面で見る。 -->
        <a class="list-tab" href="/past-projects" style="margin-left:auto;" title="3か月より前に終わった案件は、年→月のフォルダで見られます">🗂 3か月より前は「過去案件」へ</a>
      </div>

      <!-- ===== 一覧（表）表示 ===== -->
      <div id="viewList">

      <div class="count-line">全 <b id="totalCount">0</b> 件中 <b id="shownCount">0</b> 件を表示（日程の近い順）</div>

      <!-- 案件テーブル（日程グループごと・クリックで詳細展開） -->
      <div class="panel">
        <table class="tbl">
          <thead>
            <tr>
              <th></th>
              <th>日程</th>
              <th>案件名</th>
              <th>担当</th>
              <th>集合・解散</th>
              <th>状況</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody id="projBody">
            <!-- 行はJSで生成 -->
          </tbody>
        </table>
      </div>

      <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
        ※ 日程の横の「A／B／C」は営業の受注確度（ヨミ）です。「確定」は表示していません。<br>
        ※ 集合・解散の下の小さい数字は「入場 / 開始 / 終了」です。<br>
        ※「状況」はアサインの進み具合です。スタッフ募集をしない案件（会場貸し等）は「—」になります。
      </p>

      </div><!-- /#viewList -->

      <!-- ===== カレンダー表示（上の絞り込みで残った案件だけを月のマスに置く） ===== -->
      <div id="viewCal" style="display:none;">
        <div class="panel">
          <div class="panel-head">
            <h2>📅 カレンダー</h2>
            <div class="spacer"></div>
            <div class="cal-head">
              <button class="cal-nav" type="button" id="calPrev" title="前の月" onclick="calMove(-1)">‹</button>
              <span class="mlabel" id="calLabel">—</span>
              <button class="cal-nav" type="button" id="calNext" title="次の月" onclick="calMove(1)">›</button>
              <button class="btn" type="button" onclick="calToday()">今月へ</button>
            </div>
          </div>
          <p class="muted" style="font-size:12px; margin:0 0 4px;">
            上の絞り込み（拠点・開催日・キーワード・toC・ケータリングなど）で残った案件だけを置いています。
            この月に出ているのは <b id="calCount">0</b> 件（絞り込み後の全体は <b id="calTotal">0</b> 件）。
            <b>案件名を押すと一覧に戻り、その案件の詳細が開きます。</b>
          </p>
          <div class="cal-grid" id="calDow"></div>
          <div class="cal-grid" id="calGrid"></div>
          <div class="cal-none" id="calNone" style="display:none;">
            この月には、絞り込みに合う案件がありません。「‹ ›」で前後の月へ移動するか、上の絞り込みを外してみてください。
          </div>
          <div class="cal-legend">
            <span class="lg"><span class="sw" style="background:var(--pj-has-bg);"></span>案件あり</span>
            <span class="lg"><span class="sw" style="background:#8a5a33;border-color:#8a5a33;"></span>拠点ごとに色分け（下書きは茶色）</span>
            <span class="lg">マスの右の数字＝その日の件数</span>
            <span class="lg">案件名の前＝集合時間</span>
          </div>
        </div>
      </div>

      <!-- ===== チャットワーク用に書き出し モーダル =====
           いま絞り込んでいる案件だけを、そのまま貼れる文章にする（表・罫線の記号は使わない）。 -->
      <div class="exp-bg" id="chatBg" onclick="if(event.target===this) closeChat()">
        <div class="exp-modal">
          <div class="exp-head">
            <h2>💬 チャットワーク用に書き出し</h2>
            <div class="spacer"></div>
            <button class="agg-close" type="button" onclick="closeChat()">×</button>
          </div>
          <div class="exp-body">
            <div class="exp-row">
              <label>書き方</label>
              <select id="chatStyle" onchange="renderChat()">
                <option value="short">短い版（1案件1行）</option>
                <option value="long">詳しい版（1案件2〜3行）</option>
              </select>
              <span class="exp-count">いま絞り込んでいる案件：<b id="chatCount">0</b> 件</span>
              <div class="spacer" style="flex:1;"></div>
              <button class="btn primary" type="button" onclick="copyChat()">全選択してコピー</button>
              <span class="copied-msg" id="chatCopied">✓ コピーしました</span>
            </div>
            <textarea class="exp-ta" id="chatTa" readonly onclick="this.select()"></textarea>
            <div class="exp-steps">
              <b>使い方：</b><br>
              ① 先に一覧で絞り込む（拠点・開催日・キーワードなど）。<b>いま絞り込んでいる案件だけ</b>が文章になります<br>
              ② 「全選択してコピー」を押して、チャットワークの入力欄に貼り付け（Ctrl+V）<br>
              ※ 表や罫線の記号は使っていないので、貼っても崩れません。未定・空欄の項目は出しません。
            </div>
          </div>
        </div>
      </div>

      <!-- ===== アサイン表へ書き出し モーダル ===== -->
      <div class="exp-bg" id="expBg" onclick="if(event.target===this) closeExport()">
        <div class="exp-modal">
          <div class="exp-head">
            <h2>📤 アサイン表へ書き出し</h2>
            <div class="spacer"></div>
            <button class="agg-close" type="button" onclick="closeExport()">×</button>
          </div>
          <div class="exp-body">
            <div class="exp-row">
              <label>対象月</label>
              <select id="expMonth" onchange="renderExport()"></select>
              <span class="exp-count">この月の案件：<b id="expCount">0</b> 件</span>
              <div class="spacer" style="flex:1;"></div>
              <button class="btn primary" type="button" onclick="copyExport()">全選択してコピー</button>
              <span class="copied-msg" id="expCopied">✓ コピーしました</span>
            </div>
            <textarea class="exp-ta" id="expTa" readonly onclick="this.select()"></textarea>
            <div class="exp-steps">
              <b>使い方：</b><br>
              ① 上の「全選択してコピー」を押す（下の表がコピーされます）<br>
              ② アサイン表（スプレッドシート）の <b>「ECS取込」シート</b> を開き、<b>A1のセル</b>を選んで貼り付け（Ctrl+V）<br>
              ③ メニュー「拡張機能 → Apps Script」を開き、関数 <b>ECS反映</b> を実行<br>
              → 日付から行き先の月シート（例 <b>202607</b>）を自動で判断して流し込みます。
            </div>
          </div>
        </div>
      </div>
@endverbatim
@endsection

@push('scripts')
@verbatim
<script>
  // ===== 選択肢（プルダウン） =====
  // ディレクター／SD／物品担当は「本物の社員一覧」（window.ECS_EMPLOYEES＝id,name）から作る。
  const EMPLOYEES = Array.isArray(window.ECS_EMPLOYEES) ? window.ECS_EMPLOYEES : [];
  // 移動・車両／音響機材の選択肢は「拠点ごと」＝マスタ管理で拠点別に変えられる（正本＝App\Support\OfficeOptions）。
  // ここに直書きすると、東京にしか無い「IKUSAカー」が他拠点でも出てしまう（案件登録画面では2026-08-21 に解消済み）。
  // 案件ごとに拠点が違うので、その案件を運営する拠点（gearOffice＝巻き取りがあれば巻き取った拠点）で引く。拠点が空・拠点マスタが未登録のときは
  // 既定の一覧（ECS_OFFICE_OPTION_DEFAULTS）で代用する＝選べる物がゼロになって直せなくなるのを防ぐ。
  function officeOptsFor(office, kind) {
    const all = window.ECS_OFFICE_OPTIONS || {};
    const byOffice = all[office];
    if (byOffice && Array.isArray(byOffice[kind])) return byOffice[kind];
    const def = window.ECS_OFFICE_OPTION_DEFAULTS || {};
    return Array.isArray(def[kind]) ? def[kind] : [];
  }
  // ケータリングの選択肢（案件登録フォームと同じ並び）。詳細で選べる。
  // 制作・記録（ロゴ／カメラ／事例記事／動画）の選択肢。案件登録画面と同じ並び。
  const PUB_OPTS = ['不要', 'ほしい', 'OK', 'NG'];
  const CATERING_OPTS = ['無', 'ケータリング', 'オードブル', 'お弁当', 'キッチンカー', 'BBQ', 'LH発注あり（格付け）', 'LH発注あり（ゴチ）', 'その他'];
  // ケータリングが「あり」（＝無・空・なし系ではない）か
  function isCateringOn(v) { return !!v && !['', '-', '−', '無', '無し', 'なし'].includes(String(v).trim()); }

  // ===== 案件一覧（共通リスト data/cases.js から作る）=====
  // 案件一覧は全案件を表示（過去・下書きも含む）。月グループ／フォルダで月またぎを見せる。
  const projects = ECS_CASES.map(c => {
    const isParent = ECS_CASES.some(x => x.parentId === c.id);   // 予備日/リハの親（＝複数日案件）か
    return {
      content:c.content, client:c.client, place:c.placeShort || c.place, dayType:c.dayType,
      category:c.category, yomi:c.yomi, format:c.format, sales:c.sales, director:c.dir,
      meet:c.meet, leave:c.leave, enter:c.enter, evStart:c.evStart, evEnd:c.evEnd,
      guests:c.guests, teams:c.teams, goods:c.goods, transport:c.transport, sound:c.sound,
      lodging:c.lodging, recruit:c.recruit, published:!!c.published, status:c.status,
      evTbd:!!c.evTbd, repeat:!!c.repeat, lineSent:c.lineSent, lineMade:c.lineMade, lineBox:!!c.lineBox, lineDouble:c.lineDouble,
      handover:c.handover, script:c.script, opSheet:c.opSheet,
      offset:c.off, multi:(c.parentId != null) || isParent, tentative:!!c.tentative,
      area:c.area, catering:c.catering, agency:c.agency,
      logo:c.logo, camera:c.camera, article:c.article, video:c.video,
      note:c.note || undefined, draft:!!c.draft, archived:!!c.archived, cancelled:!!c.cancelled, scale:c.scale, sd:c.sd, id:c.id,
      toc:!!c.toc, cateringNote:c.cateringNote, need:c.need,
      // 運営人数のうちIKUSAが出す人数（2026-09-18）。⚠ 詰め替えを忘れると画面に出ない。
      needIkusa:c.needIkusa || '', needIkusaNote:c.needIkusaNote || '',
      // 拠点まわり（全拠点運用・設計書19.2）。ここに書き写さないと画面側では空になり、
      // 拠点の札も「自拠点にコピー」も出なくなる（ケータリングで同じ抜けをやった＝注意）。
      office:c.office || '', gearOffice:c.gearOffice || c.office || '', sharedOffices:c.sharedOffices || [], isOwn:!!c.isOwn,
      sharedToMe:!!c.sharedToMe, myKind:c.myKind || 'ヘルプ', canCopy:!!c.canCopy,
      // 巻き取ってもらった自拠点の案件＝「自拠点からも人を出す」（2026-09-30）。⚠ ここで詰め替えないと画面に出ない。
      takenOverBy:c.takenOverBy || '', originHelps:!!c.originHelps,
      // 「名古屋巻き取り」の札。⚠ ここに書き写さないと画面側では空になる（詰め替え漏れ）。
      shareTags:c.shareTags || [],
      // アサイン不要（IKUSAは運営に入らない・2026-10-09）。⚠ ここに書き写さないと札が出ない。
      noAssign:!!c.noAssign,
      // 詳細プルダウンの現在値（社員ID）。担当なしは null。音響(sound)は上で設定済み。
      directorId:c.director_id, sdId:c.sd_id, goodsId:c.goods_owner_id,
      // 登録日（今日から何日前か。マイナス＝過去に登録）。「登録順」の並べ替えに使う。
      // ⚠ ここに書き写さないと画面側では空になる（上の拠点・ケータリングと同じ抜け方をする）。
      added:(typeof c.added === 'number') ? c.added : 0
    };
  });
  projects.forEach((p, i) => { p._i = i; });   // 編集・展開用に番号を保持
  // 規模(scale)・SD(sd) は共通データ（data/cases.js）側で持っているのでここでは設定しない。

  // 区分の札の色。⚠ キーは kbnKey() が返す言葉（日程種別そのものではない）。
  const kbnClass    = { '予備日':'yobi', 'リハ':'reha', '前日設営':'setup', '本番':'honban' };
  const yomiMark    = { 'Aヨミ':{ t:'A', c:'a' }, 'Bヨミ':{ t:'B', c:'b' }, 'Cヨミ':{ t:'C', c:'c' } };
  const statusBadge = { '未着手':'amber', '調整中':'blue', '確定':'green' };
  const rsClass     = { '募集中':'open', '締切':'closed', '募集前':'pre', '下書き':'draft', '未公開':'unpub' };
  const DOW = ['日','月','火','水','木','金','土'];

  // 募集状態：下書き＝準備中／募集しない案件＝なし／予備日＝募集前／
  //   スタッフ公開ボードで公開していない＝未公開（スタッフにはまだ見えていない）／
  //   充足（確定）＝締切／それ以外＝募集中。
  // ⚠「未公開」を入れた理由（2026-08-21 baba）：
  //   以前は登録時の「募集する」だけを見ていたため、公開ボードで公開していない案件まで
  //   「募集中」と出ていた。実際にはスタッフの画面に出ておらず、応募も来ない。
  function recruitStateOf(p) {
    if (p.draft)               return '下書き';
    if (!p.recruit)            return 'なし';
    if (p.dayType === '予備日') return '募集前';
    if (!p.published)          return '未公開';
    if (p.status === '確定')   return '締切';
    return '募集中';
  }

  // ===== 日付ユーティリティ =====
  function atMidnight(d) { const x = new Date(d); x.setHours(0,0,0,0); return x; }
  function addDays(d, n) { const x = new Date(d); x.setDate(x.getDate() + n); return x; }
  function fmtMD(d) { return (d.getMonth()+1) + '/' + d.getDate(); }
  // 日付 → "2026-08-01"（日付での絞り込みは、この形の文字列同士の比較でできる）
  function isoOf(d) {
    const m = String(d.getMonth()+1).padStart(2,'0'), day = String(d.getDate()).padStart(2,'0');
    return d.getFullYear() + '-' + m + '-' + day;
  }
  // "2026-08-01" → "8/1"（チャットワーク用の見出しに使う）
  function isoToMD(s) {
    const a = String(s).split('-');
    return a.length === 3 ? (Number(a[1]) + '/' + Number(a[2])) : s;
  }
  // 拠点 → 札の色クラス（拠点ごとに色を変えて、一覧をスクロールしただけで分かるように）
  const OFFICE_CLASS = { '東京':'of-tokyo', '大阪':'of-osaka', '名古屋':'of-nagoya', '福岡':'of-fukuoka', '東北':'of-tohoku', '札幌':'of-sapporo' };
  function officeClass(name) { return OFFICE_CLASS[name] || 'of-etc'; }
  // 絞り込みの「拠点」の値（プルダウンを出していないときは常に空＝絞らない）
  function officeFilterValue() {
    const el = document.getElementById('office');
    return (el && window.ECS_SHOW_OFFICE) ? el.value : '';
  }

  const today = atMidnight(new Date());
  const todayY = today.getFullYear();
  const todayM = today.getMonth() + 1;   // 1〜12

  // 各案件に実際の日付と「年月グループ」を割り当て（キー＝"2026-7" のような年月）
  projects.forEach(p => {
    p.date = addDays(today, p.offset);
    p.gy = p.date.getFullYear();
    p.gm = p.date.getMonth() + 1;
    p.group = p.gy + '-' + p.gm;
    // アーカイブ状態はサーバ（実効アーカイブ判定）から受け取った c.archived をそのまま使う。
    // ＝ is_archived が未設定なら「開催日<今日」で自動、手動で隠す/戻すをしていればそれを優先。
  });

  // 案件のある年月を、日付の早い順に並べてグループ一覧をつくる
  const GROUPS = [];
  {
    const seen = {};
    projects.slice().sort((a, b) => a.date - b.date).forEach(p => {
      if (seen[p.group]) return;
      seen[p.group] = true;
      const past = (p.gy < todayY) || (p.gy === todayY && p.gm < todayM);
      GROUPS.push({ key: p.group, label: p.gy + '年 ' + p.gm + '月', year: p.gy, month: p.gm, past });
    });
  }

  function formatMatches(fmt, sel) {
    if (!sel) return true;
    if (sel === 'リアル')    return fmt.indexOf('リアル') !== -1;
    if (sel === 'オンライン') return fmt.indexOf('オンライン') !== -1;
    if (sel === 'ARENA')     return fmt.indexOf('ARENA') !== -1;
    if (sel === '他拠点')    return fmt.indexOf('他拠点') !== -1;
    return true;
  }
  // 日程種別のまとめ方（区分の絞り込みと、案件名の横の札で使う）。
  // ⚠ 2026-09-28、「前日設営」が抜けていて**本番あつかいになっていた**（札も出ていなかった）。
  //   baba「案件一覧で予備日か本番かわからない」。本番以外は必ず札を出す。
  function kbnKey(dayType) {
    const t = String(dayType || '本番');
    if (t === '予備日') return '予備日';
    if (t.indexOf('リハ') !== -1) return 'リハ';
    if (t.indexOf('設営') !== -1) return '前日設営';
    return '本番';
  }

  // 実施形態 → 色分けクラス。
  // ⚠ 判定はサーバーが済ませて p.fmtCls で渡している（正本＝App\Support\ProjectFormats::badgeCode）。
  //   ここに同じ判定を書くと、実施形態を増やしたときに片方だけ直して色が食い違う。
  function formatClass(p) {
    return p.fmtCls || 'fmt-etc';
  }

  // 実施形態のバッジ。キャンセルの案件は「キャンセル」に差し替えて出す（2026-08-26 baba要望）。
  // ⚠ 実施形態の値自体は消していないので、キャンセルを戻すともとの表示に戻る。
  //   もとの実施形態は小さく横に添える（何の案件だったか分からなくなるのを防ぐ）。
  function fmtBadge(p) {
    if (p.cancelled) {
      const was = p.format ? '<span class="fmt-was">' + escHtml(p.format) + '</span>' : '';
      return '<span class="fbadge fmt-cancel">キャンセル</span>' + was;
    }
    return '<span class="fbadge ' + formatClass(p) + '">' + escHtml(p.format) + '</span>';
  }

  // 社員ID → 名前（EMPLOYEES から引く）。無ければ空文字。
  function empName(id) {
    const e = EMPLOYEES.find(x => x.id === id);
    return e ? e.name : '';
  }

  // 担当（D／SD／物品）プルダウンHTML。先頭に「担当なし」（空）、続けて社員一覧。現在値を選択状態に。
  function employeeSelectHtml(idx, id, field, currentId, emptyLabel) {
    let opts = `<option value=""${!currentId ? ' selected' : ''}>${emptyLabel}</option>`;
    EMPLOYEES.forEach(e => {
      opts += `<option value="${escAttr(e.id)}"${e.id === currentId ? ' selected' : ''}>${escHtml(e.name)}</option>`;
    });
    return `<select class="cell-edit" onchange="onCellSaveEmployee(${idx}, '${id}', '${field}', this)">${opts}</select>`;
  }

  // ===== 物品担当＝名前を少し打つと候補が出る欄（2026-11-30 小沼さん）=====
  // 候補は「在籍の社員ぜんぶ」（window.ECS_GOODS_EMPLOYEES）。D・SDのプルダウンとは別の一覧。
  // 候補の置き場（datalist）は画面に1つだけ作って、どの案件の欄からも同じものを使う。
  const GOODS_EMPLOYEES = Array.isArray(window.ECS_GOODS_EMPLOYEES) ? window.ECS_GOODS_EMPLOYEES : [];
  function goodsEmpName(id) {
    const e = GOODS_EMPLOYEES.find(x => x.id === id);
    return e ? e.name : '';
  }
  // 打った名前 → 社員ID。空白の有無の違いは同じ人とみなす。見つからなければ空。
  function goodsEmpId(name) {
    const flat = String(name || '').replace(/[\s　]+/g, '');
    if (!flat) return '';
    const e = GOODS_EMPLOYEES.find(x => String(x.name).replace(/[\s　]+/g, '') === flat);
    return e ? e.id : '';
  }
  function ensureGoodsList() {
    if (document.getElementById('goodsEmpList')) return;
    const dl = document.createElement('datalist');
    dl.id = 'goodsEmpList';
    GOODS_EMPLOYEES.forEach(e => {
      const o = document.createElement('option');
      o.value = e.name;
      dl.appendChild(o);
    });
    document.body.appendChild(dl);
  }
  function goodsInputHtml(idx, id, currentId, currentName) {
    try { ensureGoodsList(); } catch (e) {}
    // いまの担当の名前。候補に無い人（名簿から外れた人など）は、一覧が持っている名前をそのまま出す。
    const shown = currentId ? (goodsEmpName(currentId) || (currentName && currentName !== '未定' ? currentName : '')) : '';
    return `<input class="cell-edit" type="text" list="goodsEmpList" autocomplete="off" value="${escAttr(shown)}"`
         + ` data-cur="${escAttr(shown)}" placeholder="未定（名前を打つと候補が出ます）" title="名前を少し打つと候補が出ます。空にすると「未定」に戻ります（入れると保存）"`
         + ` onchange="onCellSaveGoods(${idx}, '${id}', this)">`;
  }
  // 物品担当を入れたとき：名前を社員IDに直して保存。名簿に無い名前は保存せず、元の表示に戻す。
  function onCellSaveGoods(idx, id, inp) {
    const typed = inp.value.trim();
    let val = '';
    if (typed !== '') {
      val = goodsEmpId(typed);
      if (!val) {
        alert('「' + typed + '」は社員名簿に見つかりません。候補から選んでください。');
        inp.value = inp.getAttribute('data-cur') || '';
        return;
      }
    }
    saveCell(id, 'goods_owner_id', val);
    const name = val ? goodsEmpName(val) : '';
    inp.value = name;
    inp.setAttribute('data-cur', name);
    if (projects[idx]) {
      projects[idx].goods = name || '未定';
      projects[idx].goodsId = val || null;
    }
  }

  // 移動・音響プルダウンHTML（自由記述の候補一覧）。現在値が一覧に無ければ先頭に足して選択。空＝未設定。
  function textSelectHtml(idx, id, field, options, currentVal, noneLabel) {
    const cur = (currentVal && currentVal !== 'ー') ? String(currentVal) : '';
    let list = options.slice();
    if (cur && list.indexOf(cur) === -1) list = [cur].concat(list);
    let opts = `<option value=""${cur === '' ? ' selected' : ''}>${noneLabel}</option>`;
    opts += list.map(o => `<option${o === cur ? ' selected' : ''}>${escHtml(o)}</option>`).join('');
    return `<select class="cell-edit" onchange="onCellSaveText(${idx}, '${id}', '${field}', this)">${opts}</select>`;
  }

  // ===== 移動・音響を「いくつでも選べる」形にする（2026-08-25 baba要望）=====
  // 保存の形は今までと同じ1つの文字。選んだものを「+」でつないで入れる（例：電車+IKUSAカー）。
  // ⚠ 一覧の表示・書き出しはこの文字をそのまま出しているので、何も変えずに動く。
  // 見た目は「いま選んでいるもの」を押すと下にチェックが開く形（狭いセルに収めるため）。

  // 画面に出す文字をそのまま埋め込まないための下ごしらえ。
  function escHtml(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function escAttr(v) { return escHtml(v); }

  // 「電車+IKUSAカー」を ['電車','IKUSAカー'] にばらす。
  function splitPicks(value) {
    return String(value == null ? '' : value)
      .split('+')
      .map(function (s) { return s.trim(); })
      .filter(function (s) { return s !== '' && s !== 'ー'; });
  }

  function multiPickHtml(idx, id, field, options, currentVal, noneLabel) {
    const chosen = splitPicks(currentVal);

    // 一覧に元からある「電車+IKUSAカー」のような組み合わせは、ばらして1つずつにする
    // ＝同じものが二重に並ばない（組み合わせは自分で選んで作れるようになったため）。
    const atoms = [];
    options.forEach(function (name) {
      splitPicks(name).forEach(function (a) { if (atoms.indexOf(a) === -1) atoms.push(a); });
    });
    chosen.forEach(function (a) { if (atoms.indexOf(a) === -1) atoms.push(a); });

    const boxId = 'pick_' + field + '_' + idx;
    const label = chosen.length ? chosen.join('＋') : noneLabel;
    const items = atoms.map(function (a, i) {
      const on = chosen.indexOf(a) !== -1 ? ' checked' : '';
      return '<label><input type="checkbox" value="' + escAttr(a) + '"' + on
        + ' onchange="onMultiPickSave(' + idx + ', \'' + id + '\', \'' + field + '\', this)">'
        + escHtml(a) + '</label>';
    }).join('');

    return '<details class="pick-pop" id="' + boxId + '">'
      + '<summary>' + escHtml(label) + '</summary>'
      + '<div class="pick-list">' + items + '</div>'
      + '</details>';
  }

  // チェックを付け外しした瞬間にDBへ保存する（他の欄と同じ「変えたら保存」）。
  function onMultiPickSave(idx, id, field, cb) {
    const box = cb.closest('.pick-pop');
    if (!box) return;
    const vals = [];
    Array.prototype.forEach.call(box.querySelectorAll('input[type="checkbox"]'), function (c) {
      if (c.checked) vals.push(c.value);
    });
    const val = vals.join('+');

    saveCell(id, field, val);

    // 見出し（いま選んでいるもの）と手元のデータも更新する。
    const sum = box.querySelector('summary');
    if (sum) {
      sum.textContent = vals.length
        ? vals.join('＋')
        : (field === 'transport' ? 'ー（未設定）' : '（未設定）');
    }
    if (field === 'transport')       projects[idx].transport = val || 'ー';
    if (field === 'audio_equipment') projects[idx].sound = val;
  }

  // 詳細セルをDBに保存（POST /projects/cells）。変えたキーだけ送る（他項目は消さない）。
  function saveCell(id, field, value) {
    const payload = { id: id };
    payload[field] = value;
    fetch('/projects/cells', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify(payload)
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); return r.json().catch(() => null); })
    // ② 移動・音響で号を書き換えたとき、カレンダーにも反映した／できなかった知らせ（12/3）
    .then(res => { if (res && res.gear && res.gear.length) alert(res.gear.join('\n')); })
    .catch(() => alert('保存に失敗しました。もう一度お試しください。'));
  }

  // 準備チェック（LINE作成／LINE概要送付／LINEダブチェ／引き継ぎ／台本）。
  // 押した瞬間にDBへ保存する（2026-08-21 baba。以前は見るだけで押せなかった）。
  // 行そのものをクリックすると詳細が閉じてしまうので、チェックの上では stopPropagation する。
  const PREP_KEYS = {
    prep_line_box: 'lineBox', prep_line_created: 'lineMade', prep_line_sent: 'lineSent', prep_line_double_check: 'lineDouble',
    prep_handover: 'handover', prep_script: 'script'
  };
  function prepCheckHtml(idx, id, field, label, on) {
    return `<label onclick="event.stopPropagation()"><input type="checkbox" ${on ? 'checked' : ''}`
         + ` onchange="onPrepToggle(${idx}, '${id}', '${field}', this)"> ${label}</label>`;
  }
  function onPrepToggle(idx, id, field, cb) {
    saveCell(id, field, cb.checked);
    const key = PREP_KEYS[field];
    if (key && projects[idx]) projects[idx][key] = cb.checked;   // 絞り込みが次に効くように手元の値も更新
    if (field === 'prep_line_created') {
      // 「LINE招待」（prep_line_created）は絞り込みに使うので、行が持っている印もその場で書き換える
      const row = document.querySelector('#projBody tr.main-row[data-idx="' + idx + '"]');
      if (row) row.dataset.linemade = cb.checked ? '1' : '0';
    }
  }

  // 担当（D／SD／物品）を選んだとき：DB保存＋画面表示・集計を更新。
  function onCellSaveEmployee(idx, id, field, sel, dirChecked) {
    const val = sel.value;                       // 社員ID or ''（担当なし）
    // ⚠ Dを選んだとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。
    //   キャンセルなら保存せず、選ぶ前の担当に戻す。正本＝App\Support\DirectorExperience。
    if (field === 'director_id' && val && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(val, id).then(ok => {
        if (ok) { onCellSaveEmployee(idx, id, field, sel, true); return; }
        sel.value = (projects[idx] && projects[idx].directorId) || '';
      });
      return;
    }
    if (field === 'director_id' && projects[idx]) projects[idx].directorId = val;   // キャンセルで戻す先
    saveCell(id, field, val);
    const name = val ? (empName(val) || '未定') : (field === 'sd_id' ? '未設定' : '未定');
    if (field === 'director_id') {
      projects[idx].director = name;
      const el = document.getElementById('dir-' + idx);
      if (el) el.textContent = name;             // 一覧行のD表示も更新
      pushAgg();
    } else if (field === 'sd_id') {
      projects[idx].sd = name;
      pushAgg();
    } else if (field === 'goods_owner_id') {
      projects[idx].goods = name;
    }
  }

  // 移動・音響を選んだとき：DB保存＋手元データを更新。
  function onCellSaveText(idx, id, field, sel) {
    const val = sel.value;
    saveCell(id, field, val);
    if (field === 'transport')       projects[idx].transport = val || 'ー';
    if (field === 'audio_equipment') projects[idx].sound = val;
    // 制作・記録は画面の手元の値も更新（開き直したときに選んだ内容が残るように）
    if (field === 'pub_logo')    projects[idx].logo    = val || '-';
    if (field === 'pub_camera')  projects[idx].camera  = val || '-';
    if (field === 'pub_article') projects[idx].article = val || '-';
    if (field === 'pub_video')   projects[idx].video   = val || '-';
  }

  // ===== ケータリング（選択＋メモ）をDBに保存 =====
  // 「無」以外を選ぶと横にメモ欄を出す。プルダウン・メモを変えるたびに保存する。
  function onCateringPick(id, sel) {
    const wrap = sel.closest('.cat-ctl');
    const note = wrap ? wrap.querySelector('.cat-note') : null;
    if (note) note.style.display = isCateringOn(sel.value) ? '' : 'none';
    saveCatering({ id: id, catering: sel.value });
  }
  function onCateringNote(id, inp) {
    saveCatering({ id: id, catering_note: inp.value });
  }
  // 他拠点の案件などで断られた（403）ときは、サーバーが返した理由をそのまま見せる。
  function saveRefused(r) {
    return r.json().catch(() => ({})).then(d => {
      const err = new Error('save failed');
      if (r.status === 403 && d.message) err.reason = d.message;
      throw err;
    });
  }
  function saveCatering(payload) {
    fetch('/projects/catering', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify(payload)
    })
    .then(r => { if (!r.ok) return saveRefused(r); })
    .catch(e => alert(e.reason || 'ケータリングの保存に失敗しました。もう一度お試しください。'));
  }

  // 運営シート（スプシ）の作成（モック）：押すと「作成済」になり「シートを開く」に切り替わる
  // ★連携ポイント：本番では、ここで「コンテンツごとの雛型ドライブを作成する既存スクリプト」を呼び出して
  //   作られたスプレッドシートのURLを opSheet に入れる（いまbabaさんが動かしているスクリプトと後でがっちゃんこする）。
  function createSheet(idx, el) {
    const content = projects[idx].content;   // コンテンツ名（雛型の出し分けに使う）
    // TODO（連携）: createTemplateDrive(content) → 返ってきたURLを projects[idx].opSheet にセット
    projects[idx].opSheet = 'created';        // モックでは作成済み扱いにするだけ
    window.open('https://docs.google.com/spreadsheets/create', '_blank');
    el.className = 'sheet-link';
    el.textContent = '📄 シートを開く';
    el.setAttribute('href', 'https://docs.google.com/spreadsheets/');
    el.setAttribute('target', '_blank');
    el.onclick = function (e) { e.stopPropagation(); };
  }

  // ===== テーブル描画 =====
  const COLSPAN = 7;
  const tbody = document.getElementById('projBody');

  GROUPS.forEach(g => {
    const items = projects.filter(p => p.group === g.key).sort((a,b) => a.date - b.date);
    if (items.length === 0) return;

    // グループ見出し行
    const gr = document.createElement('tr');
    gr.className = 'group-row' + (g.past ? ' past' : '');
    gr.dataset.group = g.key;
    gr.id = 'group-' + g.key;
    gr.setAttribute('onclick', `toggleGroup('${g.key}')`);
    gr.innerHTML = `<td colspan="${COLSPAN}"><span class="gcaret">▼</span>${g.label}${g.past ? '（終了）' : ''}<span class="g-count">${items.length}件</span></td>`;
    tbody.appendChild(gr);

    items.forEach(p => {
      const dow = DOW[p.date.getDay()];
      const dowCls = p.date.getDay() === 0 ? 'sun' : (p.date.getDay() === 6 ? 'sat' : '');
      const kk = kbnKey(p.dayType);

      // 確度マーク（確定は出さない）
      const ym = yomiMark[p.yomi];
      const ymHtml = ym ? `<span class="ymk ${ym.c}">${ym.t}</span>` : '';

      // 日程の下のタグ（追加案件・前泊）
      let dateTags = '';
      if (p.category === '追加案件')       dateTags += '<span class="tag-mini add">追加</span>';
      if (p.lodging && p.lodging !== '無') dateTags += `<span class="tag-mini stay">${escHtml(p.lodging)}</span>`;
      const dateTagsHtml = dateTags ? `<div class="date-tags">${dateTags}</div>` : '';

      // 案件名の横タグ（下書き・予備日/リハ・複数案件）
      let tags = '';
      if (p.draft)       tags += '<span class="tag-mini draft">下書き</span>';
      // 札は本番以外（予備日・リハ・前日設営）だけに出す（2026-09-28 baba「本番は無くていい・特殊な場合のみ」）。
      //   ⚠ 一度は本番にも札を出したが、数が多くてうるさいため戻した。前日設営が本番あつかいになる直しはそのまま。
      if (kk !== '本番') tags += `<span class="tag-mini ${kbnClass[kk] || 'reha'}">${kk}</span>`;
      if (p.multi)       tags += '<span class="tag-mini multi">複数</span>';

      // 備考があれば📝マーク（一覧でひと目で気づけるように）
      const hasNote = p.note && p.note.trim();
      const noteFlag = hasNote ? '<span class="note-flag" title="備考あり（クリックで開く）">📝</span>' : '';

      // 集合・解散の下の入場/開始/終了（無いものは出さない）
      const evHtml = p.evTbd
        ? '<div class="ev tbd">本番時間未定</div>'
        : ((p.enter && p.enter !== '—')
            ? `<div class="ev">${escHtml(p.enter)}/${escHtml(p.evStart)}/${escHtml(p.evEnd)}</div>` : '');

      // 募集状態
      const rs = recruitStateOf(p);
      const recruitHtml = rs === 'なし'
        ? '<span class="na">—</span>'
        : `<span class="recruit-badge ${rsClass[rs]}">${rs}</span>`;

      // 状況（下書き・スタッフ募集しない案件は「—」）
      const statusHtml = (p.recruit && !p.draft)
        ? `<span class="badge ${statusBadge[p.status]}">${escHtml(p.status)}</span>`
        : '<span class="na">—</span>';

      // 拠点まわり（全拠点運用・設計書19.2）：拠点バッジ（全拠点表示のときだけ）とコピー/巻き取り操作。
      // 「名古屋巻き取り」などの札は、自拠点だけを見ているときも出す（2026-09-18 baba要望）。
      // 巻き取り＝相手の拠点が運営する案件。ふつうの案件と同じ見た目で並ぶと取り違えるため。
      let extra = '';
      (p.shareTags || []).forEach(function (t) {
        extra += `<span class="of-share${t.kind === '巻き取り' ? ' takeover' : ''}">${escHtml(t.label)}</span>`;
      });
      if (p.sharedToMe) extra += `<span class="of-mine">自拠点にコピー済(${escHtml(p.myKind)})</span>`;
      // アサイン不要の札（2026-10-09）。日別ボード・D決め・公開ボードに出ない理由が分かるように。
      if (p.noAssign) extra += `<span class="of-share" title="IKUSAは運営に入らない案件です。日別ボード・D決め・公開ボード・スタッフの募集には出ません。">アサイン不要</span>`;
      // 巻き取ってもらった自拠点の案件＝「自拠点からも人を出す」（2026-09-30 baba要望）。
      // 付けると、この拠点の日別ボードにもこの案件が出る（あと◯名を見ながら自拠点のスタッフを詰められる）。
      if (window.ECS_CAN_SHARE && p.isOwn && p.takenOverBy) {
        extra += `<label class="of-help" onclick="event.stopPropagation()" title="付けると、この拠点の日別ボードにもこの案件が出ます（公開・非公開は${escHtml(p.takenOverBy)}が決めます）">`
          + `<input type="checkbox"${p.originHelps ? ' checked' : ''} onchange="ecsOriginHelps('${p.id}', this)"> 自拠点からも人を出す</label>`;
      }

      let officeBadge = '';
      if (window.ECS_SHOW_OFFICE && p.office) {
        officeBadge = `<div class="sub-info os-line"><span class="of-badge ${officeClass(p.office)}">${escHtml(p.office)}${p.isOwn ? '<small>（自拠点）</small>' : ''}</span>${extra}</div>`;
      } else if (extra) {
        officeBadge = `<div class="sub-info os-line">${extra}</div>`;
      }
      let copyCtl = '';
      if (window.ECS_CAN_SHARE && p.canCopy) {
        copyCtl = `<span class="copy-ctl" onclick="event.stopPropagation()">`
          + `<select id="ck-${p._i}"><option value="ヘルプ">ヘルプ</option><option value="巻き取り">巻き取り</option></select>`
          + `<a href="#" onclick="event.preventDefault();event.stopPropagation();ecsProjCopy('${p.id}',document.getElementById('ck-${p._i}').value)">📥自拠点にコピー</a></span>`;
      } else if (window.ECS_CAN_SHARE && p.sharedToMe) {
        copyCtl = `<span class="copy-ctl" onclick="event.stopPropagation()">`
          + `<select onchange="ecsProjCopy('${p.id}',this.value)" title="関わり方（選ぶと保存）">`
          + `<option value="ヘルプ"${p.myKind === 'ヘルプ' ? ' selected' : ''}>ヘルプ</option>`
          + `<option value="巻き取り"${p.myKind === '巻き取り' ? ' selected' : ''}>巻き取り</option></select>`
          + `<a href="#" onclick="event.preventDefault();event.stopPropagation();ecsProjRemoveShare('${p.id}')">解除</a></span>`;
      }

      // ----- 案件行（クリックで詳細展開） -----
      const tr = document.createElement('tr');
      tr.className = 'main-row' + (p.draft ? ' draft' : '');
      tr.dataset.group  = g.key;
      tr.dataset.idx    = p._i;
      tr.dataset.name   = p.content + ' ' + p.place + ' ' + p.client;
      tr.dataset.status = p.status;
      tr.dataset.yomi   = p.yomi;
      tr.dataset.format = p.format;
      tr.dataset.kbn    = kk;
      tr.dataset.recruit = rs;
      tr.dataset.toc     = p.toc ? '1' : '0';
      tr.dataset.office  = p.office || '';        // 拠点での絞り込み用
      tr.dataset.date    = isoOf(p.date);         // 開催日（2026-08-01の形）＝日付での絞り込み用
      tr.dataset.catering = isCateringOn(p.catering) ? 'あり' : 'なし';
      tr.dataset.linemade = p.lineMade ? '1' : '0';   // 「LINE招待」の済／未での絞り込み用（2026-12-15 名前だけ「LINE作成」から変更）
      tr.dataset.draft  = p.draft ? '1' : '0';
      tr.dataset.archived = p.archived ? '1' : '0';
      tr.dataset.cancelled = p.cancelled ? '1' : '0';
      if (p.cancelled) tr.classList.add('row-cancelled');
      tr.setAttribute('onclick', `toggleDetail(${p._i})`);

      // リピート（常連）クライアントなら、クライアント名を履歴（/assign-history）へのリンクにし「リピート」バッジを付ける。
      const clientTrim = (p.client || '').trim();
      const isRepeatClient = !!(window.ECS_REPEAT_CLIENTS && clientTrim && window.ECS_REPEAT_CLIENTS[clientTrim]);
      const clientNameHtml = isRepeatClient
        ? `<a href="/assign-history?client=${encodeURIComponent(clientTrim)}" onclick="event.stopPropagation()">${escHtml(window.ecsSama(p.client))}</a>`
        : escHtml(window.ecsSama(p.client || ''));
      // リピートの印は「同じ企業名の案件が2件以上ある」か「登録時にリピートへチェックした」かのどちらか。
      // 以前は企業名だけで判定しており、チェックを入れてもバッジが出ず食い違っていた（2026-08-21 baba）。
      const repeatBadge = (isRepeatClient || p.repeat) ? '<span class="tag-mini repeat">リピート</span>' : '';
      const clientLine = (p.agency ? `${clientNameHtml}（${escHtml(window.ecsSama(p.agency))}）` : clientNameHtml) + repeatBadge;

      tr.innerHTML = `
        <td class="caret-cell"><span class="caret" id="caret-${p._i}">▸</span></td>
        <td class="date-cell">${fmtMD(p.date)}<span class="dow ${dowCls}">(${dow})</span>${ymHtml}<span class="big-mark" id="big-${p._i}"${p.scale === '大型' ? '' : ' style="display:none;"'}>大型</span>${dateTagsHtml}</td>
        <td class="proj-cell">
          <strong>${escHtml(p.content)}</strong>${tags}${noteFlag}
          <div class="sub-info">${fmtBadge(p)}</div>
          <div class="sub-info">${clientLine}</div>
          ${officeBadge}
        </td>
        <td class="person">
          <div>${escHtml(p.sales)}</div>
          <div class="dir-line">D：<span id="dir-${p._i}">${escHtml(p.director)}</span></div>
        </td>
        <td class="time-cell">${escHtml(p.meet)}〜${escHtml(p.leave)}${evHtml}</td>
        <td class="status-cell">${recruitHtml}<div class="st-asgn">${statusHtml}</div></td>
        <td class="ops" onclick="event.stopPropagation()">
          <a href="/project-assign?project=${encodeURIComponent(p.id)}">アサイン</a>
          <a href="/project-form?project=${encodeURIComponent(p.id)}">編集</a>
          <a href="/project-form?copy=${encodeURIComponent(p.id)}" title="この案件をもとに新しい案件を作ります（元の案件は変わりません）">⧉ 複製</a>
          ${copyCtl}
          <a href="#" id="arc-${p._i}" onclick="event.preventDefault(); toggleArchive(${p._i});">${p.archived ? '↩ 戻す' : '🗄 アーカイブ'}</a>
          <a href="#" id="cxl-${p._i}" onclick="event.preventDefault(); toggleCancelled(${p._i});" title="中止になった案件に印を付けます（記録は消しません）">${p.cancelled ? '↩ 実施に戻す' : '✖ キャンセル'}</a>
          <a href="#" class="del-link" onclick="event.preventDefault(); deleteProject('${p.id}');">削除</a>
        </td>`;
      tbody.appendChild(tr);

      // ----- 詳細（折りたたみ）行 -----
      const dr = document.createElement('tr');
      dr.className = 'detail-row';
      dr.id = 'detail-' + p._i;
      dr.dataset.group = g.key;
      dr.style.display = 'none';
      // 第1弾：詳細に条件表示する項目を組み立てる
      // 制作・記録（ロゴ/カメラ/事例記事/動画）を横並びで出す。
      // 制作・記録は「見るだけ」ではなく、その場で選んで保存できる（2026-08-21 baba）。
      // 指定なし（-）のものも必ず出す＝あとから決まったときに押せるようにするため。
      const PUB = [
        ['ロゴ', 'pub_logo', p.logo], ['カメラ', 'pub_camera', p.camera],
        ['事例記事', 'pub_article', p.article], ['動画', 'pub_video', p.video],
      ];
      const pubInline = PUB
        .map(([k, field, v]) => {
          const cur = (v && v !== '-' && v !== '−') ? v : '';   // 「-」＝指定なし
          return `<span class="pub-item"><span class="pub-k">${k}</span>`
               + `${textSelectHtml(p._i, p.id, field, PUB_OPTS, cur, '-')}</span>`;
        })
        .join('');
      // ケータリングは動画の横に「選べるプルダウン」で出す。「無」以外を選ぶとメモ欄が現れる。変更はDB保存。
      const catCur = (p.catering && p.catering !== '−' && p.catering !== '-') ? p.catering : '無';
      const catOpts = CATERING_OPTS.map(o => `<option${o === catCur ? ' selected' : ''}>${o}</option>`).join('');
      const catNoteVal = escAttr(p.cateringNote || '');
      const cateringCtl = `<span class="pub-item cat-ctl">
        <span class="pub-k">ケータリング</span>
        <select class="cat-select" onchange="onCateringPick('${p.id}', this)">${catOpts}</select>
        <input type="text" class="cat-note" placeholder="メモ（内容・時間・食数など）" value="${catNoteVal}" onchange="onCateringNote('${p.id}', this)"${isCateringOn(catCur) ? '' : ' style="display:none;"'}>
      </span>`;
      dr.innerHTML = `
        <td colspan="${COLSPAN}" onclick="event.stopPropagation()">
          <div class="detail-panel">
            <div class="d-item">
              <span class="d-label">ディレクター</span>
              ${employeeSelectHtml(p._i, p.id, 'director_id', p.directorId, '未定')}
            </div>
            <div class="d-item">
              <span class="d-label">規模・SD担当</span>
              <div class="mini-field"><span class="mini-label">規模</span><span style="font-weight:600;">${escHtml(p.scale)}</span><span style="color:var(--muted);font-size:11px;margin-left:6px;">（案件登録で設定）</span></div>
              <div class="mini-field"><span class="mini-label">SD</span>${employeeSelectHtml(p._i, p.id, 'sd_id', p.sdId, '未設定')}</div>
            </div>
            <div class="d-item">
              <span class="d-label">物品担当</span>
              ${goodsInputHtml(p._i, p.id, p.goodsId, p.goods)}
            </div>
            <div class="d-item">
              <span class="d-label">運営場所</span>
              <span style="font-weight:600;">${p.area ? escHtml(p.area) : '<span style=\"color:var(--muted);font-weight:400;\">（未設定）</span>'}</span>
            </div>
            <div class="d-item">
              <span class="d-label">運営人数</span>
              <span style="font-weight:600;">${p.need ? (p.tentative ? '仮' : '') + escHtml(p.need) + '名' + (p.tentative ? '（未定）' : '') : '<span style=\"color:var(--muted);font-weight:400;\">（未設定）</span>'}<span style="color:var(--muted);font-weight:400;font-size:11.5px;margin-left:4px;">${escHtml(p.needIkusaNote)}</span></span>
            </div>
            <div class="d-item">
              <span class="d-label">お客様人数・チーム数</span>
              <span style="font-weight:600;">${escHtml(p.guests)}名<span style="color:var(--muted);margin:0 5px;">/</span>${escHtml(p.teams)}チーム</span>
            </div>
            <div class="d-item">
              <span class="d-label">移動・音響</span>
              <div class="mini-field"><span class="mini-label">移動</span>${multiPickHtml(p._i, p.id, 'transport', officeOptsFor(p.gearOffice, 'transport'), p.transport, 'ー（未設定）')}</div>
              <div class="mini-field"><span class="mini-label">音響</span>${multiPickHtml(p._i, p.id, 'audio_equipment', officeOptsFor(p.gearOffice, 'audio_equipment'), p.sound, '（未設定）')}</div>
            </div>
            <div class="d-item" style="flex-basis:100%;">
              <span class="d-label">準備チェック・制作記録</span>
              <div class="prep-pub">
                <div class="checks">
                  ${prepCheckHtml(p._i, p.id, 'prep_line_box', 'LINE作成', p.lineBox)}
                  ${prepCheckHtml(p._i, p.id, 'prep_line_created', 'LINE招待', p.lineMade)}
                  ${prepCheckHtml(p._i, p.id, 'prep_line_sent', 'LINE概要送付', p.lineSent)}
                  ${prepCheckHtml(p._i, p.id, 'prep_line_double_check', 'LINEダブチェ', p.lineDouble)}
                  ${prepCheckHtml(p._i, p.id, 'prep_handover', '引き継ぎ', p.handover)}
                  ${prepCheckHtml(p._i, p.id, 'prep_script', '台本', p.script)}
                </div>
                <div class="pub-inline"><span class="pub-cap">制作・記録</span>${pubInline}${cateringCtl}</div>
              </div>
            </div>
            <div class="d-item" style="flex-basis:100%;">
              <span class="d-label">備考</span>
              <div class="note-text">${hasNote ? (window.ecsRichNote ? window.ecsRichNote(p.note) : escHtml(p.note)) : '<span style="color:var(--muted);">（なし）</span>'}</div>
            </div>
            <div class="d-item">
              <span class="d-label">運営シート</span>
              ${/^https?:\/\//i.test(String(p.opSheet || '').trim())
                ? `<a class="sheet-link" href="${escAttr(String(p.opSheet).trim())}" target="_blank" rel="noopener" onclick="event.stopPropagation()">📄 シートを開く</a>`
                : `<a class="sheet-link" href="/project-form?project=${encodeURIComponent(p.id)}" onclick="event.stopPropagation()" style="color:var(--muted);">＋ 編集画面でURLを登録</a>`}
            </div>
            <div class="d-item" style="flex-basis:100%;">
              <span style="font-size:11.5px;color:var(--muted);">※ <b>ディレクター・SD・物品担当・移動・音響・ケータリング</b>は、この詳細で選ぶ／入力するとその場で保存されます（自動保存）。<b>準備チェックのチェックボックス</b>も、押した時点で保存されます。案件の他の内容を直すときは上の「編集」からどうぞ。</span>
            </div>
          </div>
        </td>`;
      tbody.appendChild(dr);
    });
  });

  // 該当なし行
  const emptyRow = document.createElement('tr');
  emptyRow.className = 'empty-row';
  emptyRow.style.display = 'none';
  emptyRow.innerHTML = `<td colspan="${COLSPAN}">条件に合う案件がありません。</td>`;
  tbody.appendChild(emptyRow);

  // ===== 並び順（カレンダー順／登録順）2026-09-01 baba要望 =====
  // ⚠ 行を作り直さない。**すでにある行を並べ替えるだけ**にしている。
  //   作り直すと、同じ行の作り方が2つになって片方だけ直す事故になる（この画面は行がとても長い）。
  //   詳細行（detail-◯）は案件行のすぐ下に置く決まりなので、2行を1組として動かす。
  let ORIGINAL_ORDER = null;   // 最初に描いた並び（＝カレンダー順）を覚えておく

  function sortModeValue() {
    const s = document.getElementById('sortMode');
    return s ? s.value : 'calendar';
  }

  function applySort() {
    if (!ORIGINAL_ORDER) ORIGINAL_ORDER = Array.prototype.slice.call(tbody.children);

    if (sortModeValue() === 'registered') {
      // 登録順＝月の見出しなしの1本のリスト。新しく登録したものが上。
      const pairs = [];
      ORIGINAL_ORDER.forEach(tr => {
        if (!tr.classList || !tr.classList.contains('main-row')) return;
        const detail = document.getElementById('detail-' + tr.dataset.idx);
        const p = projects[Number(tr.dataset.idx)];
        pairs.push({
          rows: detail ? [tr, detail] : [tr],
          added: p ? (p.added || 0) : 0,
          date: p ? p.date : 0,
        });
      });
      // 登録が新しい順。同じ日に登録したものは開催日が早い順（毎回同じ並びになるように）。
      pairs.sort((a, b) => (b.added - a.added) || (a.date - b.date));
      // 見出し行は隠したまま末尾へ寄せる（消さない＝カレンダー順に戻せるようにするため）。
      ORIGINAL_ORDER.forEach(tr => {
        if (tr.classList && tr.classList.contains('group-row')) tbody.appendChild(tr);
      });
      pairs.forEach(pr => pr.rows.forEach(r => tbody.appendChild(r)));
    } else {
      // カレンダー順＝最初の並びに戻す。
      ORIGINAL_ORDER.forEach(tr => tbody.appendChild(tr));
    }
    tbody.appendChild(emptyRow);   // 「該当なし」は必ずいちばん下
    applyFilter();
  }

  // ===== 詳細行の開閉 =====
  function toggleDetail(idx) {
    const d = document.getElementById('detail-' + idx);
    const c = document.getElementById('caret-' + idx);
    if (!d) return;
    const isOpen = d.style.display !== 'none';
    d.style.display = isOpen ? 'none' : 'table-row';
    if (c) c.textContent = isOpen ? '▸' : '▾';
  }

  // ===== 一覧 / 下書き / アーカイブ タブの切替 =====
  let currentTab = 'list';   // 'list'＝通常／'draft'＝下書きだけ／'archived'＝アーカイブだけ
  function switchTab(tab) {
    currentTab = tab;
    ['list', 'draft', 'archived'].forEach(t =>
      document.getElementById('tab-' + t).classList.toggle('active', tab === t));
    applyFilter();
  }

  // ===== アーカイブ（手動の隠す／戻す） =====
  // DB（POST /projects/archive）に保存してから、ボタン表記とタブ表示を切り替える。
  // 保存できたときだけ画面を反映する（失敗時は元のまま知らせる）。
  function toggleArchive(idx) {
    const p = projects[idx];
    const next = !p.archived;
    fetch('/projects/archive', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: p.id, archived: next })
    })
    .then(r => r.ok ? r.json() : saveRefused(r))
    .then(() => {
      p.archived = next;
      const tr = document.querySelector('tr.main-row[data-idx="' + idx + '"]');
      if (tr) tr.dataset.archived = p.archived ? '1' : '0';
      const a = document.getElementById('arc-' + idx);
      if (a) a.textContent = p.archived ? '↩ 戻す' : '🗄 アーカイブ';
      applyFilter();   // 表示中タブから消える／現タブに現れるのを反映
    })
    .catch(e => alert(e.reason || 'アーカイブの保存に失敗しました。もう一度お試しください。'));
  }

  // ===== キャンセルの印（中止になった案件） =====
  // 削除とは別。記録・アサイン・実施形態はそのまま残る。
  // ・実施形態のバッジが「キャンセル」に変わる
  // ・イベント数に数えなくなる（サーバー側で判定）
  // ・アサイン系の画面・スタッフ画面から外れる（サーバー側で除外）
  function toggleCancelled(idx) {
    const p = projects[idx];
    const next = !p.cancelled;
    if (next && !confirm('この案件をキャンセルにします。\nイベント数に数えなくなり、アサインの画面とスタッフの画面からも見えなくなります。\n（記録は消えません。あとで戻せます）')) return;
    fetch('/projects/cancel', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify({ id: p.id, cancelled: next })
    })
    .then(r => { if (!r.ok) throw new Error('save failed'); return r.json(); })
    .then(() => {
      p.cancelled = next;
      const tr = document.querySelector('tr.main-row[data-idx="' + idx + '"]');
      if (tr) {
        tr.dataset.cancelled = p.cancelled ? '1' : '0';
        tr.classList.toggle('row-cancelled', p.cancelled);
        const badge = tr.querySelector('.proj-cell .sub-info');
        if (badge) badge.innerHTML = fmtBadge(p);
      }
      const a = document.getElementById('cxl-' + idx);
      if (a) a.textContent = p.cancelled ? '↩ 実施に戻す' : '✖ キャンセル';
      applyFilter();   // 「キャンセルは非表示」にしていればここで消える
    })
    .catch(() => alert('キャンセルの保存に失敗しました。もう一度お試しください。'));
  }

  // ===== 案件の削除（キャンセルになった案件を消す） =====
  // 確認ダイアログでOKのときだけ POST /projects/{id}/delete を送る（元に戻せないため一度確認する）。
  // CSRFトークンは画面上部で用意した window.ECS_CSRF を使う。
  function deleteProject(id) {
    if (!confirm('この案件を削除します。よろしいですか？（元に戻せません）')) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/projects/' + encodeURIComponent(id) + '/delete';
    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = window.ECS_CSRF;
    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
  }

  // ===== 月見出しの開閉（アコーディオン） =====
  // 畳んだ月のキーをためておく。見出しクリックでその月だけ開閉する。
  const collapsedMonths = new Set();
  function toggleGroup(key) {
    if (collapsedMonths.has(key)) collapsedMonths.delete(key);
    else collapsedMonths.add(key);
    applyFilter();   // 表示を反映（畳んだ月の行は隠す）
  }

  // ===== 絞り込み =====
  function applyFilter() {
    const kw      = document.getElementById('kw').value.trim();
    const yomi    = document.getElementById('yomi').value;
    const format  = document.getElementById('format').value;
    const toc      = document.getElementById('toc').value;         // ''=すべて / 'toc' / 'tob'
    const catering = document.getElementById('catering').value;    // ''=すべて / 'あり' / 'なし'
    const linemade = document.getElementById('linemade').value;    // ''=すべて / '1'=済 / '0'=未
    const kbn     = document.getElementById('kbn').value;
    const office  = officeFilterValue();                           // ''=すべての拠点
    const dFrom   = document.getElementById('dFrom').value;        // ''か '2026-08-01'
    const dTo     = document.getElementById('dTo').value;

    // 並び順が「登録順」か（＝月の見出しを使わない1本のリスト）。
    const flatOrder = sortModeValue() === 'registered';
    // キャンセルを隠すか（既定は隠す）。隠した件数はチェックボックスの横に出す。
    const hideCxl = document.getElementById('hideCancelled').checked;
    let cancelledHidden = 0;
    let shown = 0, total = 0, draftTotal = 0, archivedTotal = 0;
    const groupShown = {};
    // 絞り込みを通った案件をここにためる（表とカレンダーで同じものを使うため）。
    // 月を畳んでいても「絞り込みに一致した案件」は入れる＝カレンダーには畳みは関係ない。
    const matchedList = [];

    document.querySelectorAll('#projBody tr.main-row').forEach(tr => {
      const isDraft = tr.dataset.draft === '1';
      const isArch  = tr.dataset.archived === '1';
      const isCxl   = tr.dataset.cancelled === '1';
      if (isDraft) draftTotal++;
      if (isArch && !isDraft) archivedTotal++;
      // タブで表示を切り替える（下書き＞アーカイブ＞通常の優先で振り分け／件数は表示中タブのぶんだけ）
      let okTab;
      if (currentTab === 'draft')         okTab = isDraft;
      else if (currentTab === 'archived') okTab = isArch && !isDraft;
      else                                okTab = !isDraft && !isArch;
      if (okTab) total++;
      const okCxl = !(hideCxl && isCxl);
      if (okTab && !okCxl) cancelledHidden++;
      const okKw  = !kw     || tr.dataset.name.includes(window.ecsNoSama(kw));
      const okYo  = !yomi   || tr.dataset.yomi === yomi;
      const okFmt = formatMatches(tr.dataset.format, format);
      const okToc = !toc    || (toc === 'toc' ? tr.dataset.toc === '1' : tr.dataset.toc === '0');
      const okCat = !catering || tr.dataset.catering === catering;
      const okLine = !linemade || tr.dataset.linemade === linemade;
      const okKbn = !kbn     || tr.dataset.kbn === kbn;
      const okOf  = !office  || tr.dataset.office === office;
      // 開催日は "2026-08-01" の形なので、文字列のまま大小を比べれば日付の前後になる。
      const okDate = (!dFrom || tr.dataset.date >= dFrom) && (!dTo || tr.dataset.date <= dTo);
      // 絞り込みに一致するか（matched）と、その月が畳まれているか（collapsed）は別。
      const matched = okTab && okCxl && okKw && okYo && okFmt && okToc && okCat && okLine && okKbn && okOf && okDate;
      // チャットワーク用の書き出しは「月を畳んでいても、絞り込みに一致した案件」を対象にする。
      tr.dataset.matched = matched ? '1' : '0';
      // ⚠ 登録順のときは月の見出しを出さないので、「月を畳んでいる」も効かせない
      //   （畳んだまま登録順にすると、案件が1件も出なくなってしまう）。
      const collapsed = !flatOrder && collapsedMonths.has(tr.dataset.group);
      tr.style.display = (matched && !collapsed) ? '' : 'none';
      // 詳細はいったん閉じる
      const d = document.getElementById('detail-' + tr.dataset.idx);
      const c = document.getElementById('caret-' + tr.dataset.idx);
      if (d) d.style.display = 'none';
      if (c) c.textContent = '▸';
      if (matched) {
        groupShown[tr.dataset.group] = (groupShown[tr.dataset.group] || 0) + 1;
        if (!collapsed) shown++;   // 表示中の件数は、畳んでいない月のぶんだけ
        const mp = projects[Number(tr.dataset.idx)];
        if (mp) matchedList.push(mp);
      }
    });

    // グループ見出しは、その月に一致行が1件もなければ隠す。件数・開閉マークを更新。
    // ⚠ 登録順のときは月でまとめないので、見出しは全部隠す。
    document.querySelectorAll('#projBody tr.group-row').forEach(gr => {
      const n = groupShown[gr.dataset.group] || 0;
      gr.style.display = (flatOrder || n === 0) ? 'none' : '';
      const c = gr.querySelector('.g-count');
      if (c) c.textContent = n + '件';
      const car = gr.querySelector('.gcaret');
      if (car) car.textContent = collapsedMonths.has(gr.dataset.group) ? '▶' : '▼';
    });

    document.getElementById('totalCount').textContent = total;
    document.getElementById('shownCount').textContent = shown;
    document.getElementById('draftCount').textContent = draftTotal;
    document.getElementById('archivedCount').textContent = archivedTotal;
    // キャンセルを何件隠しているかを出す（黄でなく文字で。消えたと思わないため）。
    const cxlHint = document.getElementById('cancelledHint');
    if (cxlHint) cxlHint.textContent = cancelledHidden ? '（' + cancelledHidden + '件を隠しています）' : '';
    emptyRow.style.display = shown === 0 ? '' : 'none';

    // 絞り込み結果を共通の置き場に入れ替える。カレンダーを見ているときは描き直す。
    matchedNow = matchedList;
    if (currentView === 'cal') renderCalendar();
  }

  // ===== 表示の切替（📋 一覧 / 📅 カレンダー） =====
  // 考え方：絞り込みは applyFilter が1か所で行い、その結果（matchedNow）を
  // 表とカレンダーの両方が使う。だから絞り込みはどちらの表示でも同じように効く。
  let currentView = 'list';   // 'list'＝表 ／ 'cal'＝カレンダー（既定は今までどおり表）
  let matchedNow  = [];       // 絞り込みを通った案件（applyFilter が毎回入れ替える）
  // 曜日の文字（0=日 … 6=土）。並べる順は本人の設定＝ECS_WEEK_ORDER() が決める。
  // ⚠ 2026-09-15 まではここに月曜はじまりで固定して書いていた（画面ごとに並びが違う原因）。
  const CAL_DOW   = ['日','月','火','水','木','金','土'];
  const calCursor = new Date(todayY, todayM - 1, 1);   // カレンダーで見ている月の1日

  function switchView(view) {
    currentView = view;
    document.getElementById('vtab-list').classList.toggle('active', view === 'list');
    document.getElementById('vtab-cal').classList.toggle('active', view === 'cal');
    document.getElementById('viewList').style.display = (view === 'list') ? '' : 'none';
    document.getElementById('viewCal').style.display  = (view === 'cal')  ? '' : 'none';
    if (view !== 'cal') return;
    // 絞り込んだ結果がいま見ている月に1件も無いときは、案件のある一番早い月へ自動で移動する
    // （例：開催日で来月だけに絞ったのに、カレンダーが今月のままで空、という迷いを防ぐ）。
    const hit = matchedNow.some(p => p.date.getFullYear() === calCursor.getFullYear()
                                 && p.date.getMonth()    === calCursor.getMonth());
    if (!hit && matchedNow.length) {
      const first = matchedNow.slice().sort((a, b) => a.date - b.date)[0];
      calCursor.setFullYear(first.date.getFullYear(), first.date.getMonth(), 1);
    }
    renderCalendar();
  }
  function calMove(n)  { calCursor.setDate(1); calCursor.setMonth(calCursor.getMonth() + n); renderCalendar(); }
  function calToday()  { calCursor.setFullYear(todayY, todayM - 1, 1); renderCalendar(); }

  // カレンダーを描く（月曜始まり・その日のマスに案件名を並べる）
  function renderCalendar() {
    const grid = document.getElementById('calGrid');
    if (!grid) return;
    const y = calCursor.getFullYear(), m = calCursor.getMonth();
    document.getElementById('calLabel').textContent = y + '年' + (m + 1) + '月';

    // 曜日の見出しは最初の1回だけ作る
    const dowEl = document.getElementById('calDow');
    if (dowEl && !dowEl.childNodes.length) {
      ECS_WEEK_ORDER().forEach((dw) => {
        const c = document.createElement('div');
        c.className = 'cal-dow' + (dw === 6 ? ' sat' : '') + (dw === 0 ? ' sun' : '');
        c.textContent = CAL_DOW[dw];
        dowEl.appendChild(c);
      });
    }

    // 絞り込みに残った案件を、その月の「日」ごとに仕分ける
    const byDay = {};
    let monthCount = 0;
    matchedNow.forEach(p => {
      if (p.date.getFullYear() !== y || p.date.getMonth() !== m) return;
      const day = p.date.getDate();
      (byDay[day] = byDay[day] || []).push(p);
      monthCount++;
    });

    const lead = ECS_WEEK_LEAD(new Date(y, m, 1).getDay());   // 先頭の空きマス（週のはじまりは本人の設定）
    const days = new Date(y, m + 1, 0).getDate();        // その月の日数
    grid.innerHTML = '';
    for (let i = 0; i < lead; i++) {
      const e = document.createElement('div');
      e.className = 'cal-cell empty';
      grid.appendChild(e);
    }

    for (let day = 1; day <= days; day++) {
      const dow  = new Date(y, m, day).getDay();
      const cell = document.createElement('div');
      cell.className = 'cal-cell' + (dow === 6 ? ' sat' : '') + (dow === 0 ? ' sun' : '');
      if (y === todayY && (m + 1) === todayM && day === today.getDate()) cell.className += ' today';

      const items = (byDay[day] || []).slice()
        .sort((a, b) => String(a.meet || '').localeCompare(String(b.meet || '')));

      const head = document.createElement('div');
      head.className = 'cal-day';
      const num = document.createElement('span');
      num.className = 'dnum';
      num.textContent = day;
      head.appendChild(num);
      if (items.length) {
        cell.className += ' has';
        const cnt = document.createElement('span');
        cnt.className = 'cnum';
        cnt.textContent = items.length + '件';
        head.appendChild(cnt);
      }
      cell.appendChild(head);

      // 案件名（長いものは…で省略／カーソルを当てると中身が出る）。押すと一覧のその行へ。
      items.forEach(p => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'cal-ev'
          + (p.office ? ' ' + officeClass(p.office) : '')
          + (p.draft ? ' draft' : '');
        const tm = (p.meet && p.meet !== '—') ? p.meet + ' ' : '';
        b.textContent = tm + (p.content || '（案件名なし）');   // textContent＝記号もそのまま安全に出る
        const tip = [
          fmtMD(p.date) + '(' + DOW[p.date.getDay()] + ') ' + (p.content || '（案件名なし）'),
          p.office  ? '拠点：' + p.office : '',
          p.client  ? 'クライアント：' + window.ecsSama(p.client) : '',
          p.place   ? '会場：' + p.place : '',
          (p.meet && p.meet !== '—') ? '集合' + p.meet + '〜解散' + (p.leave || '—') : '時間未定',
          p.need    ? '運営' + (p.tentative ? '仮' : '') + p.need + '名' + (p.needIkusaNote || '') : '',
          p.director && p.director !== '未定' ? 'D：' + p.director : '',
          p.draft   ? '※下書き' : ''
        ].filter(Boolean).join('\n');
        b.title = tip;
        b.addEventListener('click', () => jumpToProject(p._i));
        cell.appendChild(b);
      });

      grid.appendChild(cell);
    }

    document.getElementById('calCount').textContent = monthCount;
    document.getElementById('calTotal').textContent = matchedNow.length;
    const none = document.getElementById('calNone');
    if (none) none.style.display = monthCount ? 'none' : '';
  }

  // カレンダーの案件名を押したとき：一覧に戻り、その行までスクロールして詳細を開く（少し光らせる）
  let rowFlashTimer = null;
  function jumpToProject(idx) {
    const p = projects[idx];
    if (p && collapsedMonths.has(p.group)) collapsedMonths.delete(p.group);   // 畳んでいる月なら開く
    switchView('list');
    applyFilter();                 // 畳みを解いたぶんを反映（このとき詳細はいったん全部閉じる）
    const tr = document.querySelector('#projBody tr.main-row[data-idx="' + idx + '"]');
    if (!tr) return;
    tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
    toggleDetail(idx);             // その案件の詳細を開く
    tr.classList.remove('flash');
    void tr.offsetWidth;           // 同じ案件を続けて押しても光り直すための再描画
    tr.classList.add('flash');
    if (rowFlashTimer) clearTimeout(rowFlashTimer);
    rowFlashTimer = setTimeout(() => tr.classList.remove('flash'), 1800);
  }

  // ===== サイドバーの年月フォルダ =====
  // GROUPS（案件のある年月）を「年→月」のツリーにして左メニューに出す。
  // 月をクリックすると、一覧はそのまま全部表示で、その月の見出しまでスクロールする。
  function buildYmTree() {
    const tree = document.getElementById('ymTree');
    if (!tree) return;

    // 2026-10-28：一覧は1か月ずつなので、月を押したら「その月の一覧」を開く（サーバーが渡した月の一覧を使う）。
    const src = document.getElementById('ymSource');
    if (src) {
      let months = [];
      try { months = JSON.parse(src.dataset.tree || '[]'); } catch (e) { months = []; }
      const current = src.dataset.current || '';
      const todayYear = new Date().getFullYear();
      const yearsSeen = {};
      const yearList = [];
      months.forEach(m => { if (!yearsSeen[m.year]) { yearsSeen[m.year] = []; yearList.push(m.year); } yearsSeen[m.year].push(m); });
      let treeHtml = '';
      yearList.forEach(y => {
        const open = (y === todayYear);
        const total = yearsSeen[y].reduce((s, m) => s + m.count, 0);
        treeHtml += '<div class="ym-year">'
          + '<button class="ym-year-btn" onclick="toggleYear(' + y + ')">'
          +   '<span class="ym-caret" id="ymcaret-' + y + '">' + (open ? '▾' : '▸') + '</span>'
          +   y + '年<span class="ym-ycount">' + total + '</span></button>'
          + '<div class="ym-months' + (open ? '' : ' collapsed') + '" id="ymmonths-' + y + '">';
        yearsSeen[y].forEach(m => {
          const on = m.key === current ? ' style="font-weight:700;"' : '';
          treeHtml += '<button class="ym-month-btn"' + on + ' onclick="location.href=\'/projects?ym=' + m.key + '\'">'
            + m.month + '月<span class="ym-mcount">' + m.count + '</span></button>';
        });
        treeHtml += '</div></div>';
      });
      tree.innerHTML = treeHtml;
      return;
    }

    const byYear = {};
    const yearOrder = [];
    GROUPS.forEach(g => {
      if (!byYear[g.year]) { byYear[g.year] = []; yearOrder.push(g.year); }
      const count = projects.filter(p => p.group === g.key && !p.draft && !p.archived).length;  // 件数は下書き・アーカイブ以外
      byYear[g.year].push({ key: g.key, month: g.month, count });
    });

    let html = '';
    yearOrder.forEach(y => {
      const months = byYear[y];
      const total = months.reduce((s, m) => s + m.count, 0);
      const open = (y === todayY);   // 今年だけ最初から開いておく
      html += '<div class="ym-year">'
        + '<button class="ym-year-btn" onclick="toggleYear(' + y + ')">'
        +   '<span class="ym-caret" id="ymcaret-' + y + '">' + (open ? '▾' : '▸') + '</span>'
        +   y + '年<span class="ym-ycount">' + total + '</span></button>'
        + '<div class="ym-months' + (open ? '' : ' collapsed') + '" id="ymmonths-' + y + '">';
      months.forEach(m => {
        html += '<button class="ym-month-btn" id="ymbtn-' + m.key + '" onclick="jumpToMonth(\'' + m.key + '\')">'
          + m.month + '月<span class="ym-mcount">' + m.count + '</span></button>';
      });
      html += '</div></div>';
    });
    tree.innerHTML = html;
  }

  // 年フォルダの開閉
  function toggleYear(y) {
    const box = document.getElementById('ymmonths-' + y);
    const car = document.getElementById('ymcaret-' + y);
    if (!box) return;
    const collapsed = box.classList.toggle('collapsed');
    if (car) car.textContent = collapsed ? '▸' : '▾';
  }

  // 月をクリック → その月の見出しへスクロール＋点滅（全部表示のまま移動）
  let flashTimer = null;
  function jumpToMonth(key) {
    document.querySelectorAll('.ym-month-btn').forEach(b => b.classList.remove('active'));
    const btn = document.getElementById('ymbtn-' + key);
    if (btn) btn.classList.add('active');

    // カレンダー表示のときは、スクロールではなくカレンダーをその月へ動かす（見えている物が変わる方が自然）
    if (currentView === 'cal') {
      const ym = String(key).split('-');
      if (ym.length === 2) {
        calCursor.setFullYear(Number(ym[0]), Number(ym[1]) - 1, 1);
        renderCalendar();
      }
      return;
    }

    // ⚠ 登録順で見ているときは月の見出しが無いので、カレンダー順に戻してから飛ぶ
    //   （そうしないと左メニューの年月を押しても何も起きない）。
    if (sortModeValue() === 'registered') {
      const s = document.getElementById('sortMode');
      if (s) { s.value = 'calendar'; applySort(); }
    }

    const gr = document.getElementById('group-' + key);
    if (!gr) return;
    gr.scrollIntoView({ behavior: 'smooth', block: 'start' });
    gr.classList.remove('flash');
    void gr.offsetWidth;            // 同じ月を続けて押しても点滅をやり直すための再描画
    gr.classList.add('flash');
    if (flashTimer) clearTimeout(flashTimer);
    flashTimer = setTimeout(() => gr.classList.remove('flash'), 1500);
  }

  // 日付の絞り込みを外す（「×」ボタン）。
  function clearDateFilter() {
    document.getElementById('dFrom').value = '';
    document.getElementById('dTo').value = '';
    applyFilter();
  }

  // 絞り込みの「拠点」プルダウンを作る。「全拠点」表示のときだけ出す
  // （1拠点だけ見ているときは全部同じ拠点なので、あっても意味がない）。
  function buildOfficeFilter() {
    const item = document.getElementById('fOfficeItem');
    const sel  = document.getElementById('office');
    if (!item || !sel) return;
    if (!window.ECS_SHOW_OFFICE) return;      // 非表示のまま（値も空なので絞られない）
    (window.ECS_OFFICE_LIST || []).forEach(function (name) {
      const o = document.createElement('option');
      o.value = name; o.textContent = name;
      sel.appendChild(o);
    });
    item.style.display = '';
  }

  buildOfficeFilter();
  buildYmTree();
  applyFilter();

  // 他画面（スタッフ公開ボードの案件名など）から ?focus=2026-7 で来たら、その月へ移動して点滅
  (function(){
    const m = location.search.match(/[?&]focus=([^&]+)/);
    if (!m) return;
    const key = decodeURIComponent(m[1]);
    setTimeout(() => jumpToMonth(key), 120);
  })();
</script>

<!-- ===== 社員・ディレクター集計：別ウィンドウへライブ送信 ===== -->
<script>
  // 案件データから、ディレクター/SDの担当回数を実施形態・規模別に集計する
  function computeAgg() {
    const map = {};
    function ensure(name) {
      if (!map[name]) map[name] = { name, d:0, realD:0, bigD:0, bigSD:0, onlineD:0 };
      return map[name];
    }
    projects.forEach(p => {
      if (p.draft) return;                                   // 下書きは数えない
      const isReal   = p.format.indexOf('リアル') !== -1;
      const isOnline = p.format.indexOf('オンライン') !== -1;
      const isBig    = p.scale === '大型';
      if (p.director && p.director !== '未定') {
        const r = ensure(p.director);
        r.d++;
        if (isReal)          r.realD++;
        if (isOnline)        r.onlineD++;
        if (isReal && isBig) r.bigD++;
      }
      if (p.sd && p.sd !== 'なし' && p.sd !== '未定' && p.sd !== '未設定') {
        if (isReal && isBig) ensure(p.sd).bigSD++;
      }
    });
    return Object.values(map).sort((a, b) => (b.d - a.d) || (b.bigD - a.bigD));
  }

  // 別ウィンドウ（集計画面）へ最新の集計を送る
  let aggWin = null;
  function pushAgg() {
    if (aggWin && !aggWin.closed) {
      aggWin.postMessage({ type:'agg-data', month:'2026年 7月', rows: computeAgg() }, '*');
    }
  }
  // ボタン：集計を別ウィンドウで開く（開いたままにできる）
  function openAggWindow() {
    aggWin = window.open('/projects-agg', 'ecs_agg', 'width=780,height=620');
    if (!aggWin) { alert('ポップアップがブロックされたようです。ブラウザのポップアップ許可を確認してください。'); return; }
    aggWin.focus();
    setTimeout(pushAgg, 400);   // 集計画面の読み込み完了後にも届くよう、少し遅れて1回送る
  }
  // 集計画面からの「データちょうだい」要求に応える
  window.addEventListener('message', function (e) {
    if (e.data && e.data.type === 'agg-request') pushAgg();
  });
</script>

<!-- ===== アサイン表へ書き出し（GAS取込用の表をつくる） ===== -->
<script>
  // 書き出す項目と並び（1行目の見出し）。GAS側はこの見出し名で読むので、並びを変えても動く。
  const EXPORT_COLS = ['日付','コンテンツ','日程種別','種別','規模','営業','顧客名','エリア','会場住所','集合形式','集合','解散','入場','開始','終了','人数','チーム','運営人数','運営人数(IKUSA)','宿泊','音響','物品','移動','備考','D'];

  // セル値を整える（タブ・改行はスペースに、「—」など実体のない記号は空欄に）
  function expCell(v) {
    if (v === null || v === undefined) return '';
    let s = String(v).trim();
    if (s === '—' || s === 'ー' || s === '-' || s === '（未定）') return '';
    return s.replace(/[\t\r\n]+/g, ' ');
  }

  // 対象月（key="2026-7"）の案件をタブ区切りの表にする。下書き・アーカイブ（終了）は除く。
  function buildExportTSV(key) {
    const rows = [EXPORT_COLS.join('\t')];
    const list = ECS_CASES
      .filter(c => !c.draft && !c.archived)
      .map(c => ({ c, date: addDays(today, c.off) }))
      .filter(o => (o.date.getFullYear() + '-' + (o.date.getMonth() + 1)) === key)
      .sort((a, b) => a.date - b.date);
    list.forEach(o => {
      const c = o.c, d = o.date;
      const ymd = d.getFullYear() + '/' + (d.getMonth() + 1) + '/' + d.getDate();
      rows.push([
        ymd, expCell(c.content), expCell(c.dayType), expCell(c.format), expCell(c.scale),
        expCell(c.sales), expCell(c.client), expCell(c.area), expCell(c.place), expCell(c.meetPlace),
        expCell(c.meet), expCell(c.leave), expCell(c.enter), expCell(c.evStart), expCell(c.evEnd),
        expCell(c.guests), expCell(c.teams), expCell(c.need), expCell(c.needIkusa), expCell(c.lodging), expCell(c.sound),
        expCell(c.goods), expCell(c.transport), expCell(c.note), expCell(c.dir)
      ].join('\t'));
    });
    return { tsv: rows.join('\n'), n: list.length };
  }

  // モーダルを開く（初回に月の選択肢をつくる）
  function openExport() {
    const sel = document.getElementById('expMonth');
    if (!sel.options.length) {
      GROUPS.forEach(g => {
        const o = document.createElement('option');
        o.value = g.key;
        o.textContent = g.label + (g.past ? '（終了）' : '');
        sel.appendChild(o);
      });
      const upcoming = GROUPS.find(g => !g.past);   // 既定＝これから来る最初の月
      sel.value = upcoming ? upcoming.key : (GROUPS[0] ? GROUPS[0].key : '');
    }
    renderExport();
    document.getElementById('expBg').classList.add('show');
  }
  function closeExport() { document.getElementById('expBg').classList.remove('show'); }

  // 選んだ月の表を作って画面に出す
  function renderExport() {
    const key = document.getElementById('expMonth').value;
    const { tsv, n } = buildExportTSV(key);
    document.getElementById('expTa').value = tsv;
    document.getElementById('expCount').textContent = n;
    document.getElementById('expCopied').classList.remove('show');
  }

  // 表を全選択してコピー
  function copyExport() {
    const ta = document.getElementById('expTa');
    ta.focus();
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    if (navigator.clipboard) { navigator.clipboard.writeText(ta.value).then(()=>{}, ()=>{}); ok = true; }
    if (ok) {
      const m = document.getElementById('expCopied');
      m.classList.add('show');
      setTimeout(() => m.classList.remove('show'), 2500);
    }
  }

  // ===== チャットワーク用に書き出し =====
  // いま絞り込んでいる案件（月を畳んでいても対象）を、そのまま貼れる文章にする。

  // 絞り込みを通った案件を、一覧の並び（日程順）のまま集める。
  function matchedProjects() {
    const out = [];
    document.querySelectorAll('#projBody tr.main-row').forEach(tr => {
      if (tr.dataset.matched !== '1') return;
      const p = projects[Number(tr.dataset.idx)];
      if (p) out.push(p);
    });
    return out;
  }

  // 見出し行（何を絞り込んでいるかが分かるように、条件から自動で作る）。
  function chatHeader(n) {
    const dFrom = document.getElementById('dFrom').value;
    const dTo   = document.getElementById('dTo').value;
    const kw    = document.getElementById('kw').value.trim();
    const office = officeFilterValue();

    let when = '';
    if (dFrom && dTo) when = (dFrom === dTo) ? isoToMD(dFrom) : isoToMD(dFrom) + '〜' + isoToMD(dTo);
    else if (dFrom)   when = isoToMD(dFrom) + '以降';
    else if (dTo)     when = isoToMD(dTo) + 'まで';

    const bits = [];
    if (office) bits.push(office);
    if (when)   bits.push(when);
    if (kw)     bits.push('「' + kw + '」');
    if (currentTab === 'draft')         bits.push('下書き');
    else if (currentTab === 'archived') bits.push('終了ぶん');

    return '■ ' + (bits.length ? bits.join(' ') + ' の案件' : '案件一覧') + '（' + n + '件）';
  }

  // 1案件ぶんの文章。style='short'＝1行／'long'＝2〜3行。空・未定の項目は出さない。
  function chatLines(p, style, withOffice) {
    const d = fmtMD(p.date) + '(' + DOW[p.date.getDay()] + ')';
    const of = (withOffice && p.office) ? '【' + p.office + '】' : '';
    const place  = expCell(p.place);
    const client = expCell(p.client);
    const dir    = expCell(p.director) === '未定' ? '' : expCell(p.director);
    const sales  = expCell(p.sales);
    const need   = expCell(p.need);
    const meet   = expCell(p.meet);
    const leave  = expCell(p.leave);
    const note   = expCell(p.note);

    if (style === 'short') {
      const parts = [d + ' ' + expCell(p.content) + of];
      if (place) parts.push(place);
      if (dir)   parts.push('D:' + dir);
      if (need)  parts.push('運営' + need + '名' + (p.needIkusaNote || ''));
      return [parts.join(' ／ ')];
    }

    // 詳しい版
    const lines = ['【' + d + '】' + expCell(p.content) + of];
    const l2 = [];
    if (place)  l2.push('会場：' + place);
    if (client) l2.push('クライアント：' + window.ecsSama(client));
    if (l2.length) lines.push('　' + l2.join('／'));
    const l3 = [];
    if (meet && leave) l3.push('集合' + meet + '〜解散' + leave);
    if (need)  l3.push('運営' + need + '名' + (p.needIkusaNote || ''));
    if (dir)   l3.push('D:' + dir);
    if (sales) l3.push('営業:' + sales);
    if (l3.length) lines.push('　' + l3.join('／'));
    if (note) lines.push('　備考：' + note);
    return lines;
  }

  function buildChatText() {
    const style = document.getElementById('chatStyle').value;
    const list  = matchedProjects();
    // 1拠点に絞っているときは見出しに拠点が入るので、各行には付けない（くり返しを避ける）。
    const withOffice = !!window.ECS_SHOW_OFFICE && !officeFilterValue();

    const body = [];
    list.forEach(p => {
      body.push(chatLines(p, style, withOffice).join('\n'));
    });
    const text = chatHeader(list.length) + '\n\n'
      + (list.length ? body.join(style === 'long' ? '\n\n' : '\n') : '（該当する案件がありません）');
    return { text, n: list.length };
  }

  function openChat() {
    renderChat();
    document.getElementById('chatBg').classList.add('show');
  }
  function closeChat() { document.getElementById('chatBg').classList.remove('show'); }

  function renderChat() {
    const { text, n } = buildChatText();
    document.getElementById('chatTa').value = text;
    document.getElementById('chatCount').textContent = n;
    document.getElementById('chatCopied').classList.remove('show');
  }

  function copyChat() {
    const ta = document.getElementById('chatTa');
    ta.focus();
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (e) {}
    if (navigator.clipboard) { navigator.clipboard.writeText(ta.value).then(()=>{}, ()=>{}); ok = true; }
    if (ok) {
      const m = document.getElementById('chatCopied');
      m.classList.add('show');
      setTimeout(() => m.classList.remove('show'), 2500);
    }
  }

  // 拠点まわり（全拠点運用・設計書19.2）：他拠点の案件を自拠点にコピー／解除する。
  // フォームを組み立ててPOSTする（サーバーが back() で戻し、緑の完了メッセージが出る）。
  function ecsProjPost(action, id, kind) {
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = action;
    let html = `<input type="hidden" name="_token" value="${window.ECS_CSRF}"><input type="hidden" name="project_id">`;
    if (kind) html += `<input type="hidden" name="kind">`;
    f.innerHTML = html;
    f.querySelector('input[name="project_id"]').value = id;   // 値はDOM経由で入れる（引用符の事故防止）
    if (kind) f.querySelector('input[name="kind"]').value = kind;
    document.body.appendChild(f);
    f.submit();
  }
  // 「自拠点からも人を出す」の付け外し（2026-09-30）。⚠ 失敗したらチェックを元に戻して知らせる。
  function ecsOriginHelps(id, cb) {
    fetch('/projects/origin-helps', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: id, on: cb.checked })
    })
      .then(r => r.json().then(j => ({ ok: r.ok && j && j.ok, j })))
      .then(({ ok, j }) => {
        if (!ok) { cb.checked = !cb.checked; alert((j && j.message) || '保存できませんでした。'); return; }
        const p = (typeof projects !== 'undefined' ? projects : []).find(x => x.id === id);   // 描き直しで元に戻らないように
        if (p) p.originHelps = cb.checked;
      })
      .catch(() => { cb.checked = !cb.checked; alert('通信エラーで保存できませんでした。'); });
  }
  function ecsProjCopy(id, kind) { ecsProjPost('/assign-sheet/share', id, kind || 'ヘルプ'); }
  function ecsProjRemoveShare(id) {
    if (confirm('自拠点へのコピーを解除しますか？')) ecsProjPost('/assign-sheet/share/remove', id, null);
  }
</script>
@endverbatim
@endpush
