@extends('layouts.app')
@section('title', 'アサインボード（日別）')
@section('h1', 'アサインボード')
@php($active = 'assign')

@push('head')
@verbatim
<style>
    /* ===== アサインボード（日別）専用スタイル ===== */

    /* 上部の操作バー（月切替・絞り込み） */
    .board-controls {
      display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
      background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
      padding: 12px 16px; margin-bottom: 18px;
    }
    .month-nav { display: flex; align-items: center; gap: 10px; }
    .month-nav button {
      border: 1px solid var(--line); background: var(--surface-3); color: var(--ink);
      border-radius: 8px; width: 32px; height: 32px; font-size: 16px; cursor: pointer; font-family: inherit;
    }
    .month-nav .mon { font-size: 16px; font-weight: 700; min-width: 110px; text-align: center; }
    .board-controls .spacer { flex: 1; }
    .board-controls select {
      padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px;
      font-size: 13.5px; font-family: inherit; background: #fff;
    }
    .board-controls label.chk { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--ink); cursor: pointer; }
    /* リストの高さ切替ボタン（全カードまとめて） */
    .lh-bar { display: flex; align-items: center; flex-wrap: wrap; gap: 6px;
      background: var(--panel); border: 1px solid var(--line); border-radius: 10px;
      padding: 8px 12px; margin-bottom: 10px; }
    .lh-bar .lh-lbl { font-weight: 700; font-size: 12.5px; color: var(--ink); margin-right: 4px; }
    .lh-btn { border: 1px solid var(--line); background: var(--surface-3); color: var(--ink); border-radius: 8px;
      padding: 7px 11px; font-size: 12.5px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .lh-btn:hover { background: var(--brand-soft); }
    .lh-btn.active { background: var(--brand-fill); color: #fff; border-color: var(--brand); }

    /* 1日のかたまり */
    .day-block { margin-bottom: 12px; }
    .day-head {
      display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
      padding: 5px 10px; border-radius: 10px;
      background: var(--brand-soft); color: var(--brand-dark);
      font-weight: 700; margin-bottom: 7px;
      /* 日付の帯を画面の上に貼り付ける（2026-09-01 スタッフからのご意見）。
         ⚠ 同じ日に案件が何件もあると、下へスクロールしたときに日付が画面の外へ出てしまい
           「いま何日を見ているんだっけ？」になる。JSは使わずブラウザ標準の sticky。
         ⚠ 上に重ねるので背景色は必ず付いたままにする（透けると下の文字と重なって読めない）。 */
      position: sticky;
      top: 0;
      z-index: 20;
      /* 貼り付いたときに、下のカードとの境目が分かるように薄く影を落とす。 */
      box-shadow: 0 2px 6px rgba(110, 95, 79, .12);
    }
    /* スマホは上のバーが貼り付いているので、その下に来るようにずらす（バーの高さ52px）。 */
    @media (max-width: 720px) {
      .day-head { top: 52px; }
    }
    .day-head .d-date { font-size: 15px; font-variant-numeric: tabular-nums; }
    .day-head .d-date .sun { color: var(--danger); } .day-head .d-date .sat { color: var(--brand-ink); }
    .day-head .d-pool { font-size: 12.5px; font-weight: 600; color: var(--ink); display: flex; gap: 12px; flex-wrap: wrap; }
    .day-head .d-pool b { font-variant-numeric: tabular-nums; }
    .day-head .d-pool .remain.ok  { color: #15803d; }
    .day-head .d-pool .remain.bad { color: var(--danger); }
    .day-head .d-warn { font-size: 12px; font-weight: 700; color: #fff; background: var(--danger); padding: 2px 9px; border-radius: 999px; }
    /* その日をまとめて確定・まとめて公開（2026-08-28 baba要望）。1件ずつ押す手間をなくす。
       ⚠ 「候補◯名」のすぐ横に置く（baba指摘：右端に離すと見つけられない）。
          確定（白）と公開（緑）で色を分けて、押し間違いを防ぐ。 */
    .day-head .day-bulk {
      font-size: 12px; font-weight: 700; cursor: pointer;
      border: 1px solid var(--line); background: var(--surface-3); color: #6b5544;
      padding: 3px 11px; border-radius: 999px; white-space: nowrap;
    }
    .day-head .day-bulk + .day-bulk { margin-left: 6px; }
    .day-head .day-bulk:hover { background: #f7f1e8; }
    .day-head .day-bulk.pub { background: var(--ok); border-color: #15803d; color: #fff; }
    .day-head .day-bulk.pub:hover { background: #15803d; }
    /* まとめて自動アサイン（2026-09-07）。確定・公開と取り違えないよう別の色にする。 */
    .day-head .day-bulk.auto { background: #fff7e6; border-color: #d8b070; color: #92400e; }
    .day-head .day-bulk.auto:hover { background: #fdeccd; }

    /* 実施形態のバッジ（2026-09-01 baba要望）。
       ⚠ 色は案件一覧・スタッフ画面と同じにそろえる（画面ごとに色が違うと見間違える）。
       ⚠ どの色にするかの判定はサーバー（ProjectFormats::badgeCode）が決めて fmtCls で渡す。 */
    .fbadge { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; }
    .fbadge.fmt-real   { background: #e7f0e9; color: #3f7d52; }  /* リアル */
    .fbadge.fmt-long   { background: #fdecd9; color: #b4530a; }  /* リアルロング */
    .fbadge.fmt-online { background: #e3edf7; color: #2c6ca0; }  /* オンライン */
    .fbadge.fmt-arena  { background: #efe6f6; color: var(--accent2-ink); }  /* ARENA場所貸し */
    .fbadge.fmt-other  { background: #e1f1ee; color: #0f766e; }  /* 他拠点 */
    .fbadge.fmt-etc    { background: var(--chip-bg); color: #7a6a58; }  /* その他 */

    /* その日の案件カードを横に並べる */
    .case-row { display: flex; gap: 10px; flex-wrap: wrap; }

    .case-card {
      flex: 1 1 360px; max-width: 460px;
      background: #fff; border: 1px solid var(--line); border-radius: 12px;
      box-shadow: var(--shadow); padding: 9px 11px; display: flex; flex-direction: column; gap: 6px;
    }
    /* メンバー｜希望者 を横並び（ノートPC1画面でアサインしやすく） */
    .cc-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 0; }
    @media (max-width: 560px) { .cc-cols { grid-template-columns: 1fr; } }
    /* グリッドの子は既定で min-width:auto ＝中身の最小幅で膨らみ、カードからはみ出す。0にして縮めるように。 */
    .cc-col { min-width: 0; }
    .cc-col .col-h { font-size: 12px; font-weight: 700; color: var(--brand-dark); margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
    .cc-col .col-h .cl-toggle { cursor: pointer; user-select: none; }
    .cc-col .col-h .cl-toggle:hover { text-decoration: underline; }
    /* 列見出しクリックで開閉。高さは上の「リストの高さ」で全カードまとめて切替（1つずつドラッグ不要）。 */
    .col-list { display: flex; flex-direction: column; gap: 2px; height: 220px; min-height: 48px; overflow: auto;
      border-top: 1px dashed var(--line); padding-top: 4px; }
    .col-list.hide { display: none; }
    /* 全カードのリスト高さをまとめて切替（#boardBody のクラスで一括指定） */
    #boardBody.lh-compact .col-list { height: 120px; }
    #boardBody.lh-normal  .col-list { height: 240px; }
    #boardBody.lh-all     .col-list { height: auto; overflow: visible; }

    /* メンバーが他に出ている案件の小タグ（同日=赤＝かぶり／別日=緑＝連続起用OK）＝旧方式。今は未使用 */
    .xcase { font-size: 9.5px; font-weight: 700; padding: 0 5px; border-radius: 999px; margin-left: 3px; white-space: nowrap; }
    .xcase.same { background: var(--danger-soft); color: #b91c1c; }
    .xcase.cont { background: var(--ok-soft);     color: #15803d; }
    /* 連勤まとめバッジ（この期間に何日ぶん出ているか）。2〜3日=控えめ／4日以上=赤（働きすぎ注意）。 */
    .renkin-badge { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; white-space: nowrap;
      background: var(--chip-bg); color: #7a6a58; }
    .renkin-badge.hi { background: var(--danger-soft); color: #b91c1c; }
    .case-card.todo { border-left: 4px solid var(--warn); }
    .case-card.adj  { border-left: 4px solid #2c6ca0; }
    .case-card.fix  { border-left: 4px solid var(--ok); }
    .case-card.pub  { border-left: 4px solid var(--ok); }
    /* カードを作れなかった案件の札（2026-09-28）。⚠ 黙って消さないための最後の受け皿。
       面と文字はテーマの変数で書く（黒ベースでも読めるように）。 */
    .case-card.broken { border-left: 4px solid #b91c1c; background: var(--panel); color: var(--ink); }
    .case-card.broken .cc-head { color: #b91c1c; }
    .cc-broken-body { font-size: 12px; display: flex; flex-direction: column; gap: 3px; }
    .cc-broken-id, .cc-broken-help { color: var(--muted); font-size: 11px; }
    .cc-broken-msg { font-family: ui-monospace, monospace; font-size: 11px; word-break: break-all;
      background: var(--danger-soft); color: #b91c1c; border-radius: 6px; padding: 3px 6px; }

    .cc-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    /* 長い備考は、アサイン表と同じ高さ（68px）で止めて、中だけスクロールする（2026-10-05 baba要望）。
       ⚠ 備考の帯は他の画面と共通の部品（partials/project_note）なので、日別ボードの中だけに効かせる。 */
    #boardBody .pnote .pn-body { max-height: 68px; overflow-y: auto; }
    /* 🗑 まとめて削除（2026-10-05・一時的）。共通設定で出しているときだけ描かれる。 */
    .bulk-del-chk { flex: 0 0 auto; font-size: 12px; font-weight: 700; color: var(--danger); cursor: pointer;
      padding: 2px 6px; border: 1px solid var(--danger-line); border-radius: 6px; background: var(--danger-soft); }
    .bulk-del-bar { margin: 8px 0; padding: 8px 12px; border: 1px solid var(--danger-line); border-radius: 8px;
      background: var(--danger-soft); color: var(--ink); font-size: 12.5px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .bulk-del-btn { font-weight: 700; padding: 5px 12px; border-radius: 6px; border: 1px solid #b91c1c;
      background: #b91c1c; color: #fff; cursor: pointer; font-family: inherit; }
    .bulk-del-btn[disabled] { opacity: .45; cursor: default; }
    .cc-headmain { flex: 1 1 auto; min-width: 0; }
    /* コンテンツ名の横に、実施形態（リアル／ロング／オンライン）と札（前泊など）を並べる（2026-09-18 baba要望）。
       ⚠ 名前だけを縮めて「…」にし、札は縮めない（札が切れると付いている意味がなくなる）。 */
    .cc-name { display: flex; align-items: center; flex-wrap: wrap; gap: 6px;
      font-size: 15px; font-weight: 700; line-height: 1.35; }
    /* 長い案件名は「…」。全文はマウスを乗せると出る（title属性）。カードが横長にならないように。 */
    .cc-name .nm { min-width: 0; flex: 0 1 auto;
      white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cc-name .fbadge, .cc-name .ctag, .cc-name .ymk, .cc-name .cc-nocontent { flex: none; }
    /* コンテンツ未登録の印（案件名で仮表示していることを一目で示す） */
    .cc-nocontent { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 6px;
      background: var(--warn-soft); color: #b45309; white-space: nowrap; }
    .cc-client { font-size: 12px; color: var(--muted); font-weight: 400; }
    /* 時間・開催場所（日別ボードのアサイン作業用） */
    .cc-meta { font-size: 11.5px; color: var(--ink); margin-top: 3px; display: flex; flex-wrap: wrap; gap: 2px 12px; }
    .cc-meta .ic { color: var(--muted); }
    .cc-meta .venue { font-weight: 600; }
    .cc-head .sb { flex-shrink: 0; }
    /* 案件名の欄にまとめた操作ボタン（手動編集・自動アサイン・確定/公開・詳細） */
    .cc-actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; width: 100%;
      padding-top: 6px; border-top: 1px dashed var(--line); }
    .cc-actions .open-btn { margin-left: auto; }

    /* 状態バッジ */
    .sb { font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 999px; white-space: nowrap; }
    .sb.todo { background: var(--warn-soft);  color: #b45309; }
    .sb.adj  { background: #e3edf7;            color: #2c6ca0; }
    .sb.fix  { background: var(--ok-soft);     color: #15803d; }
    .sb.pub  { background: var(--ok);            color: #fff; }
    /* 締切＝人数が埋まってスタッフ画面では「締切・満員」になっている（2026-08-28 baba指摘）。
       ⚠ 募集中（緑）と見間違えないよう灰色にする。 */
    .sb.full { background: #8a7a66;            color: #fff; }

    /* 充足バー */
    .cc-fill { display: flex; align-items: center; gap: 9px; }
    .cc-fill .fbar { flex: 1; height: 9px; background: var(--chip-bg); border-radius: 999px; overflow: hidden; }
    .cc-fill .fbar > i { display: block; height: 100%; }
    .cc-fill .fbar > i.full { background: var(--ok); }
    .cc-fill .fbar > i.mid  { background: var(--brand-fill); }
    .cc-fill .fbar > i.low  { background: var(--warn); }
    .cc-fill .fnum { font-size: 12.5px; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cc-fill .fnum .need { color: var(--muted); font-weight: 400; }
    /* 運営人数を直すボタン（2026-09-08）。人数の右にそっと置く＝バーを押し縮めない。 */
    .cc-fill .need-edit { padding: 2px 7px; font-size: 11px; white-space: nowrap; flex: none; }
    /* 拠点ごとの必要人数（2026-10-09）。ヘルプ・巻き取りで2拠点以上が関わる案件だけに出る。 */
    .osplit { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; font-size: 11.5px; color: var(--muted); margin: 2px 0 4px; }
    .osplit-h { font-weight: 700; }
    .osplit-cell { display: inline-flex; align-items: center; gap: 2px; color: var(--ink); }
    .osplit-cell.cur { font-weight: 700; }
    .osplit-cell input { width: 42px; padding: 1px 3px; font-size: 11.5px; background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 4px; }
    .osplit-hint { color: var(--warn); }
    .m-office { font-size: 10.5px; color: var(--muted); border: 1px solid var(--line); border-radius: 3px; padding: 0 3px; margin-left: 2px; white-space: nowrap; }
    .mem-row.away .m-name { opacity: .6; }

    /* ポジション充足ランプ */
    .cc-pos { display: flex; flex-wrap: wrap; gap: 6px; }
    .plamp { font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; }
    .plamp.ok    { background: var(--ok-soft);     color: #15803d; }
    .plamp.short { background: var(--danger-soft); color: #b91c1c; }
    .plamp.none  { background: var(--chip-bg);            color: #7a6a58; }

    /* 案件カードのタグ（前日設営・連勤・前泊・◯日目）。
       ⚠ 2026-09-18 から、置く場所は**コンテンツ名の横**（.cc-name の中）。専用の行は無くした。 */
    .ctag { font-size: 10.5px; font-weight: 700; padding: 1px 7px; border-radius: 6px; }
    .ctag.setup  { background: var(--chip-bg);            color: #7a6a58; }
    .ctag.renkin { background: var(--danger-soft); color: #b91c1c; }
    .ctag.stay   { background: #fdecd9;            color: #b4530a; }
    .ctag.day    { background: var(--brand-soft);  color: var(--brand-dark); }
    .ctag.big    { background: #fde68a;            color: #92600a; }
    /* 拠点間の関わり。巻き取り＝相手の拠点が運営する＝ヘルプより目立たせる。 */
    .ctag.share    { background: #e1f1ee; color: #0f766e; }
    .ctag.share.takeover { background: #ffedd5; color: #9a3412; }

    /* 詳細ボタン（案件名の欄に配置） */
    .open-btn {
      border: none; border-radius: 8px; padding: 7px 14px;
      font-size: 12.5px; font-weight: 700; cursor: pointer; font-family: inherit;
      background: var(--brand-fill); color: #fff; text-decoration: none;
    }
    .open-btn:hover { background: var(--brand-fill-hover); }

    .empty-note { text-align: center; color: var(--muted); font-size: 13px; padding: 26px 0; }

    /* 案件の備考の見た目は共通部品（partials/project_note）に移した＝ここには置かない。 */
    /* 案件名のリンク（押すと案件の詳細・編集へ）。色は見出しのまま、マウスを乗せたときだけ下線。 */
    .cc-name a { color: inherit; text-decoration: none; }
    .cc-name a:hover { text-decoration: underline; }
    /* メンバーの「仮／確定」。押すと入れ替わる。仮＝橙で目立たせる（スタッフに見えないので気づきたい）。 */
    .m-st { flex: 0 0 auto; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px;
      white-space: nowrap; cursor: pointer; border: 1px solid transparent; }
    .m-st.kari { background: #fdecd9; color: var(--warn-ink); border-color: #f0d5b0; }
    .m-st.fix  { background: var(--ok-soft); color: #15803d; border-color: #cdeccf; }
    .m-st:hover { filter: brightness(.96); text-decoration: underline; }
    /* メンバー欄の見出しに出す「仮 ◯名」（仮の人はスタッフに見えない＝公開前に気づくため） */
    .kari-warn { margin-left: 6px; font-size: 10px; font-weight: 700; color: var(--warn-ink);
      background: #fdecd9; border-radius: 999px; padding: 1px 7px; cursor: help; }
    /* メンバー行の担当メモ・巡回（小さく控えめに） */
    .m-note  { font-size: 10.5px; font-weight: 700; color: var(--accent2-ink); white-space: nowrap; }
    .m-patrol{ font-size: 10.5px; font-weight: 700; padding: 1px 6px; border-radius: 999px;
      background: #e3edf7; color: #2c6ca0; white-space: nowrap; }
    /* 手動編集中の担当メモ入力・巡回数入力 */
    .m-note-inp { flex: 0 0 auto; font-family: inherit; font-size: 10.5px; padding: 1px 4px;
      border: 1px solid var(--brand); border-radius: 6px; width: 66px; }
    .m-patrol-inp { flex: 0 0 auto; font-family: inherit; font-size: 10.5px; padding: 1px 4px;
      border: 1px solid var(--brand); border-radius: 6px; width: 42px; }
    /* メンバー行の兼任（サブ役割）バッジ */
    .m-kenin { font-size: 10.5px; font-weight: 700; padding: 1px 6px; border-radius: 999px;
      background: #efe7fb; color: var(--accent2-ink); white-space: nowrap; }
    /* メンバー行の備考（一言）。控えめなグレーで表示・編集中は入力 */
    .m-remark { font-size: 10.5px; color: #6b7280; white-space: nowrap; overflow: hidden;
      text-overflow: ellipsis; max-width: 150px; }
    .m-remark-inp { flex: 0 0 auto; font-family: inherit; font-size: 10.5px; padding: 1px 4px;
      border: 1px solid var(--brand); border-radius: 6px; width: 100px; }

    /* カード内：割当メンバー／希望者の折りたたみ（雛形の「名前／P」に対応） */
    .cc-members { margin-top: 2px; }
    .mem-toggle {
      border: none; background: none; color: var(--brand-dark); cursor: pointer;
      font-family: inherit; font-size: 12.5px; font-weight: 700; padding: 2px 0; text-align: left;
    }
    .mem-toggle:hover { text-decoration: underline; }
    /* ↓ display:none を既定にし、.open のときだけ開く（hidden属性はflexに負けるため使わない） */
    .mem-list { display: none; margin-top: 6px; border-top: 1px dashed var(--line); padding-top: 6px; flex-direction: column; gap: 3px; }
    .mem-list.open { display: flex; }
    /* 要素が多いので、入り切らない分は下の行へ回す（flex-wrap）＝名前が潰れて縦書きになるのを防ぐ */
    .mem-row { display: flex; align-items: center; gap: 6px; font-size: 11.5px; flex-wrap: wrap; }
    .mem-row .m-no { flex: 0 0 auto; width: 18px; text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; }
    /* 名前は最低幅を確保し、はみ出す分は「…」で省略（1文字ずつ縦に折り返さない） */
    .mem-row .m-name { flex: 1 1 60px; min-width: 60px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mem-row .m-pos { font-size: 10.5px; font-weight: 700; padding: 1px 7px; border-radius: 6px; background: var(--brand-soft); color: var(--brand-dark); white-space: nowrap; }
    /* 手動編集中のポジション選択プルダウン（選ぶと保存） */
    .mem-row .m-pos-sel { flex: 0 0 auto; font-family: inherit; font-size: 10.5px; font-weight: 700;
      padding: 1px 4px; border: 1px solid var(--brand); border-radius: 6px; background: #fff; color: var(--brand-dark); max-width: 110px; }
    .mem-row .m-lv { font-size: 10.5px; font-weight: 700; padding: 1px 6px; border-radius: 999px; }
    .mem-row .m-lv.new { background: var(--brand-soft); color: var(--brand-dark); }
    .mem-row .m-lv.mid { background: var(--chip-bg); color: #7a6a58; }
    .mem-row .m-lv.vet { background: var(--ok-soft); color: #15803d; }
    .mem-none { font-size: 12px; color: var(--muted); margin-top: 2px; }
    /* 必要ポジションの空き枠（2026-11-12・アサイン表と同じもの）。点線で「まだ人がいない枠」と分かるようにする。 */
    .mem-row.auto-slot { border: 1px dashed var(--line); border-radius: 6px; padding: 1px 4px; margin-top: 2px; color: var(--muted); }
    .mem-row.auto-slot .as-name { font-weight: 700; }
    .mem-row.auto-slot .mini { font-size: 10.5px; padding: 0 6px; }
    .mem-row.auto-slot { cursor: pointer; user-select: none; }
    /* アサイン表で書いた枠（声かけ中など・2026-12-03）。備考が読めるよう字を濃く・枠を黄色に。 */
    .mem-row.auto-slot.memo-slot { border-style: solid; border-color: #f59e0b; background: #fffbeb; color: var(--ink); }
    .mem-row.auto-slot.memo-slot .as-name { white-space: normal; }
    html[data-theme="dark"] .mem-row.auto-slot.memo-slot { background: rgba(245,158,11,.15); }
    /* Dが決まっていない案件の「空き D」＝赤で目立たせる（2026-11-12 小沼さん） */
    .mem-row.auto-slot.need-d { border: 1.5px solid var(--danger); background: #fef2f2; color: #b91c1c; }
    .mem-row.auto-slot.need-d .m-no, .mem-row.auto-slot.need-d .as-name { color: #b91c1c; font-weight: 800; }
    html[data-theme="dark"] .mem-row.auto-slot.need-d { background: rgba(220,38,38,.18); color: #fca5a5; }
    html[data-theme="dark"] .mem-row.auto-slot.need-d .m-no, html[data-theme="dark"] .mem-row.auto-slot.need-d .as-name { color: #fca5a5; }
    .cand-toggle { color: #b4530a; }   /* 希望者トグルは少し色を変える */

    /* 自動アサインボタン */
    .auto-btn {
      border: 1px solid var(--brand); background: var(--surface-3); color: var(--brand-dark);
      border-radius: 8px; padding: 7px 13px; font-size: 12.5px; font-weight: 700;
      cursor: pointer; font-family: inherit;
    }
    .auto-btn:hover { background: var(--brand-soft); }
    .cc-foot { gap: 8px; flex-wrap: wrap; }

    /* メンバーの種別バッジ（社員・派遣） */
    .m-type { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; white-space: nowrap; }
    .m-type.emp   { background: #e3edf7; color: #2c6ca0; }   /* 社員 */
    .m-type.haken { background: #efe6f6; color: var(--accent2-ink); }   /* 派遣 */
    /* 確度（Aヨミ/Bヨミ/Cヨミ）の印。⚠ 案件一覧と同じ見た目にそろえる（画面ごとに変えない）。 */
    /* 連日イベント・リハ日つきの札（2026-10-16） */
    .grp-badge { display: inline-block; font-size: 10.5px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px;
                 background: #1d4e89; color: #fff; white-space: nowrap; vertical-align: middle; }
    html[data-theme="dark"] .grp-badge { background: var(--info-soft); color: var(--info-ink); }
    .ctag.repeat { background: #e7f0e9; color: #3f7d52; }
    .prev-mark.past { background: #f1f3f1; color: #6b7f70; }
    .prev-mark { flex: none; margin-left: 3px; padding: 0 4px; border-radius: 6px; background: #e7f0e9; color: #3f7d52; font-size: 9.5px; font-weight: 700; white-space: nowrap; }
    .dchg { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; background: var(--warn-soft); color: var(--warn-ink); white-space: nowrap; }
    .ymk { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 999px; margin-left: 6px; }
    .ymk.a { background: var(--brand-soft); color: var(--brand-dark); }
    .ymk.b { background: var(--warn-soft);  color: var(--warn-ink); }
    .ymk.c { background: var(--chip-bg);           color: #7a6a58; }

    /* 社員は名前も色を変える（2026-08-28 baba要望）＝ぱっと見でスタッフと見分けられるように。
       色は横に出るバッジと同じにそろえる（社員＝青／派遣＝紫）。 */
    .m-name.emp   { color: #2c6ca0; font-weight: 700; }
    .m-name.haken { color: var(--accent2-ink); font-weight: 700; }
    /* 社員だけまとめて確定にするボタン（2026-09-03 baba要望）。 */
    .fix-emp { margin-left: 6px; border: 1px solid #2c6ca0; background: #eef4fb; color: #2c6ca0;
      border-radius: 999px; padding: 1px 9px; font-size: 10.5px; font-weight: 700;
      cursor: pointer; font-family: inherit; white-space: nowrap; }
    .fix-emp:hover { background: #2c6ca0; color: #fff; }
    /* 保存済みの派遣依頼（2026-09-03）。直す・消すのは派遣一覧から＝ここは見るだけ。 */
    .hk-row { background: #f8f4fd; border-radius: 6px; padding: 2px 4px; }
    .hk-row.off { opacity: .5; }
    .hk-row.off .m-name { text-decoration: line-through; }
    .hk-st { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; white-space: nowrap; }
    .hk-st.asked { background: var(--warn-soft); color: #8a5a10; }
    .hk-st.fixed { background: var(--ok-soft); color: #15803d; }
    .hk-st.cancelled { background: var(--chip-bg); color: #7a6a58; }
    /* メンバーを外す × ／ 希望者を入れる ＋追加 */
    /* 同じ日に複数案件でかぶっている人＝赤文字。
       ⚠ 社員の青より後ろに書く＝かぶりの赤を優先する（気づかないと事故になるため）。 */
    .m-name.dup { color: var(--danger); font-weight: 700; }
    .m-x   { color: var(--danger); font-weight: 700; cursor: pointer; padding: 0 4px; }
    .m-x:hover { background: var(--danger-soft); border-radius: 6px; }
    .c-add { color: var(--brand-ink);  font-weight: 700; cursor: pointer; padding: 0 4px; white-space: nowrap; }
    .c-add:hover { text-decoration: underline; }

    /* 希望者の色分け（複数案件希望／カレンダー〇／複数〇） */
    .cand-row.multi-apply { background: #fdecd9; border-radius: 6px; padding: 2px 4px; }  /* 同じ日の複数案件に希望＝取り合い */
    .cand-row.multi-cal   { background: #efe6f6; border-radius: 6px; padding: 2px 4px; }  /* カレンダー〇が複数 */
    .cand-row.cal-one     { background: #e3edf7; border-radius: 6px; padding: 2px 4px; }  /* カレンダー〇 */
    /* 本人からの一言（エントリー時のコメント）。行の下に小さく出す。 */
    .cand-row .cand-note { flex-basis: 100%; font-size: 11px; color: #6b5544; margin-top: 2px; line-height: 1.5; overflow-wrap: anywhere; }
    .cstat { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; white-space: nowrap; }
    .cstat.apply2 { background: var(--danger-soft); color: #b91c1c; }
    .cstat.cal2   { background: #efe6f6; color: var(--accent2-ink); }
    .cstat.cal1   { background: #e3edf7; color: #2c6ca0; }
    .cstat.only   { background: var(--chip-bg); color: #7a6a58; }
    .cstat.done   { background: var(--ok-soft); color: #15803d; }
    /* 月間アサイン上限（過重労働防止・一律20件）バッジ */
    .capb { font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 999px; white-space: nowrap; }
    .capb.over { background: var(--danger-soft); color: #b91c1c; }   /* 上限到達・超過 */
    .capb.near { background: #fdecd2; color: #b45309; }              /* 残りわずか */
    /* すでにこの案件のメンバーに入れた希望者＝グレーアウト（二重アサイン防止・残りの人を探しやすく） */
    .cand-row.picked { opacity: 0.45; background: #f1ece4; border-radius: 6px; padding: 2px 4px; }
    .cand-row.picked .m-name { text-decoration: line-through; }
    /* ⚠ その日、**別の案件**にもう入っている人（2026-09-03 baba要望）。
       これまでは押したあとの確認ダイアログでしか分からず、押してから気づいていた。
       赤い枠で囲って、どの案件に入っているかを名前のとなりに出す。 */
    .cand-row.busy { background: #fdecec; border: 1px solid #f3b7b7; border-radius: 6px; padding: 2px 4px; }
    /* ⚠ 印は ⛔ だけ（2026-09-03 baba「幅を取るのでストップマークだけでいい」）。
       どの案件に入っているかは、マウスを乗せたとき（title）に出す。 */
    .cstat.busy { background: var(--danger-soft); color: #b91c1c; padding: 1px 5px; }
    /* 社員はふだんイベントに出ないので、希望者カラムではたたんでおく（2026-09-03 baba要望）。 */
    .cand-emp { margin-top: 6px; border-top: 1px dashed var(--line); padding-top: 4px; }
    .cand-emp > summary { cursor: pointer; font-size: 11px; color: var(--muted); list-style: none; padding: 2px 0; }
    .cand-emp > summary::-webkit-details-marker { display: none; }
    .cand-emp > summary::before { content: 'b8 '; }
    .cand-emp[open] > summary::before { content: 'be '; }
    .cand-emp > summary:hover { color: var(--brand-dark); }
    /* 拠点がちがうので出していない人数（2026-09-03）。黙って消えると原因が分からないため。 */
    .cand-hidden { margin-top: 6px; font-size: 11px; color: var(--muted); cursor: help; }

    /* 手動編集の操作 */
    .edit-btn { border: 1px solid var(--line); background: var(--surface-3); color: var(--ink);
      border-radius: 8px; padding: 7px 12px; font-size: 12.5px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .edit-btn.on { background: var(--brand-fill); color: #fff; border-color: var(--brand); }
    .add-row { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .add-row .mini { border: 1px dashed var(--brand); background: var(--surface-3); color: var(--brand-dark);
      border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .add-row .mini:hover { background: var(--brand-soft); }
    /* メンバーの追加パネル（2026-08-26 baba要望）。
       長いプルダウンをやめ、名前でしぼって**チェックした人をまとめて入れる**形にした。 */
    .pick-box { border: 1px solid var(--brand); border-radius: 10px; background: #fff; padding: 8px; margin-top: 6px; }
    .pick-box .pk-head { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: var(--brand-dark); margin-bottom: 6px; }
    .pick-box .pk-head .sp { flex: 1; }
    .pick-box .pk-q { width: 100%; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; font-size: 12.5px; font-family: inherit; }
    .pick-box .pk-list { max-height: 190px; overflow-y: auto; margin: 6px 0; border: 1px solid var(--line); border-radius: 8px; }
    .pick-box .pk-item { display: flex; align-items: center; gap: 7px; padding: 4px 8px; font-size: 12.5px; cursor: pointer; }
    .pick-box .pk-item:nth-child(even) { background: #fbf9f6; }
    .pick-box .pk-item:hover { background: var(--brand-soft); }
    .pick-box .pk-item input { width: auto; margin: 0; }
    .pick-box .pk-item .lv { color: var(--muted); font-size: 11px; }
    /* ⚠ その日、別の案件にもう入っている人（2026-09-03 baba要望）。一覧の下へ回して赤く出す。 */
    .pick-box .pk-item.busy { background: #fdecec; }
    .pick-box .pk-item.busy:hover { background: #fbdcdc; }
    .pick-box .pk-item .busy-tag { color: #b91c1c; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .pick-box .pk-sep { padding: 4px 8px; font-size: 11px; font-weight: 700; color: #b91c1c; background: #fdecec; border-top: 1px solid #f3b7b7; }
    /* 希望者と、希望を出していない人の境目（赤ではなく落ち着いた色） */
    .pick-box .pk-sep.plain { color: var(--muted); background: var(--panel); border-top: 1px solid var(--line); }
    .pick-box .pk-item .wish-tag { font-size: 10.5px; font-weight: 700; white-space: nowrap; border-radius: 999px; padding: 0 7px; }
    .pick-box .pk-item .wish-tag.apply { background: #fde7c8; color: #9a4a00; }
    /* 空き枠のすぐ下に開いたとき（プルダウンの形） */
    .pick-box.pk-drop { margin: 2px 0 6px; border: 1.5px solid var(--brand); border-radius: 8px; box-shadow: 0 6px 16px rgba(0,0,0,.14); }
    .col-list.pk-open { max-height: none !important; height: auto !important; overflow: visible !important; }
    .pick-box .pk-close { white-space: nowrap; flex: 0 0 auto; }
    .pick-box.pk-drop .pk-head { font-weight: 700; font-size: 12px; }
    .pick-box.pk-drop .pk-list { max-height: 240px; }
    .pick-box .pk-item > span { white-space: nowrap; }
    .pick-box .pk-item { flex-wrap: wrap; row-gap: 0; }
    /* 空き枠の行：＋ボタンをいつも出すので、1行に収まるよう詰める */
    .mem-row.auto-slot { flex-wrap: wrap; row-gap: 2px; }
    .mem-row.auto-slot .mini { white-space: nowrap; padding: 0 5px; }
    /* ワンクリックで入る人（希望者） */
    .pick-box .pk-item.one { font-weight: 700; }
    .pick-box .pk-item .one-mark { color: var(--brand); font-size: 10px; width: 13px; text-align: center; }
    .pick-box .pk-item .wish-tag.cal { background: #dcf3e2; color: #1c6b38; }
    .pick-box .pk-none { padding: 10px 8px; font-size: 12px; color: var(--muted); }
    /* ⚠ 枠が細いと「1人を選んでいます」が1文字幅に押しつぶされて縦書きに見えた（2026-11-04 小沼さん）。
       文字は折り返さない＋入りきらなければボタンを次の行へ回す。 */
    .pick-box .pk-foot { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .pick-box .pk-foot .sp { flex: 1 0 auto; white-space: nowrap; font-size: 12px; }
    .pick-box .pk-foot .mini { white-space: nowrap; }
    .pick-box .pk-already { padding: 4px 8px; font-size: 11.5px; color: var(--muted); }
    .pick-box .pk-spot { margin-top: 6px; padding: 8px; background: #fbf6ef; border: 1px dashed var(--brand); border-radius: 8px; font-size: 12px; }

    /* 希望者の色の凡例 */
    .legend { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; font-size: 11.5px; color: var(--ink);
      background: var(--panel); border: 1px solid var(--line); border-radius: 10px; padding: 6px 12px; margin-bottom: 10px; }
    .legend .lg { display: inline-flex; align-items: center; gap: 6px; }
    .legend .sw { width: 14px; height: 14px; border-radius: 4px; display: inline-block; border: 1px solid var(--line); }
    .legend .sw.a { background: #fdecd9; } .legend .sw.c1 { background: #e3edf7; } .legend .sw.c2 { background: #efe6f6; } .legend .sw.only { background: var(--chip-bg); }

    /* ===== 黒ベース（2026-09-09）=====
       白い面と茶色の文字を、黒地でも読める色に置き換える。
       ⚠ 色の意味（緑＝OK／赤＝かぶり注意／橙＝仮／青＝社員／紫＝派遣）は変えない。
       ⚠ 変数（--panel など）の定義は public/ecs/style.css にある。
       ⚠ 書く順番は上のふつうの指定と同じにそろえる（同じ強さの指定は「あとに書いた方」が勝つため）。 */
    /* 上部の操作バー */
    html[data-theme="dark"] .month-nav button { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .month-nav button:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .board-controls select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .lh-btn { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .lh-btn.active { color: #ffffff; }
    /* 日付の帯 */
    html[data-theme="dark"] .day-head { box-shadow: 0 2px 6px rgba(0, 0, 0, .5); }
    html[data-theme="dark"] .day-head .d-pool .remain.ok { color: var(--ok-ink); }
    html[data-theme="dark"] .day-head .day-bulk { background: var(--surface-3); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .day-head .day-bulk:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .day-head .day-bulk.auto { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
    html[data-theme="dark"] .day-head .day-bulk.auto:hover { background: #43350f; }
    /* 実施形態のバッジ */
    html[data-theme="dark"] .fbadge.fmt-real   { background: var(--ok-soft); color: var(--ok-ink); }
    html[data-theme="dark"] .fbadge.fmt-long   { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .fbadge.fmt-online { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .fbadge.fmt-arena  { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .fbadge.fmt-other  { background: #12302c; color: #7ed8c6; }
    html[data-theme="dark"] .fbadge.fmt-etc    { background: var(--chip-bg); color: var(--chip-ink); }
    /* 案件カード */
    html[data-theme="dark"] .case-card { background: var(--panel); }
    html[data-theme="dark"] .xcase.same { color: var(--danger-ink); }
    html[data-theme="dark"] .xcase.cont { color: var(--ok-ink); }
    html[data-theme="dark"] .renkin-badge { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .renkin-badge.hi { color: var(--danger-ink); }
    html[data-theme="dark"] .cc-nocontent { color: var(--warn-ink); }
    /* 状態バッジ */
    html[data-theme="dark"] .sb.todo { color: var(--warn-ink); }
    html[data-theme="dark"] .sb.adj  { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .sb.fix  { color: var(--ok-ink); }
    /* 充足バー・ポジションランプ・タグ */
    html[data-theme="dark"] .cc-fill .fbar { background: var(--chip-bg); }
    html[data-theme="dark"] .plamp.ok    { color: var(--ok-ink); }
    html[data-theme="dark"] .plamp.short { color: var(--danger-ink); }
    html[data-theme="dark"] .plamp.none  { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .ctag.setup  { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .ctag.renkin { color: var(--danger-ink); }
    html[data-theme="dark"] .ctag.stay   { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .ctag.big    { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .ctag.share    { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .ctag.share.takeover { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .open-btn { color: #ffffff; }
    /* メンバー行 */
    html[data-theme="dark"] .m-st.kari { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .m-st.fix  { color: var(--ok-ink); border-color: var(--ok-line); }
    html[data-theme="dark"] .kari-warn { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .m-note { color: #b8a6f5; }
    html[data-theme="dark"] .m-patrol { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .m-kenin { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .m-remark { color: var(--muted); }
    html[data-theme="dark"] .mem-row .m-pos-sel { background: var(--surface-2); }
    html[data-theme="dark"] .mem-row .m-lv.mid { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .mem-row .m-lv.vet { color: var(--ok-ink); }
    html[data-theme="dark"] .cand-toggle { color: var(--warn-ink); }
    html[data-theme="dark"] .auto-btn { background: var(--surface-3); }
    /* 社員・派遣・確度 */
    html[data-theme="dark"] .m-type.emp   { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .m-type.haken { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .ymk.b { color: var(--warn-ink); }
    html[data-theme="dark"] .ymk.c { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .m-name.emp   { color: var(--info-ink); }
    html[data-theme="dark"] .m-name.haken { color: #b8a6f5; }
    html[data-theme="dark"] .fix-emp { background: var(--info-soft); color: var(--info-ink); border-color: #2c5070; }
    html[data-theme="dark"] .hk-row { background: var(--accent2-soft); }
    html[data-theme="dark"] .hk-st.asked { color: var(--warn-ink); }
    html[data-theme="dark"] .hk-st.fixed { color: var(--ok-ink); }
    html[data-theme="dark"] .hk-st.cancelled { background: var(--chip-bg); color: var(--chip-ink); }
    /* ⚠ かぶりの赤は社員の青より「あと」に書く（ふつうの指定と同じ順番）。 */
    html[data-theme="dark"] .m-name.dup { color: var(--danger-ink); }
    /* 希望者の色分け */
    html[data-theme="dark"] .cand-row.multi-apply { background: var(--warn-soft); }
    html[data-theme="dark"] .cand-row.multi-cal   { background: var(--accent2-soft); }
    html[data-theme="dark"] .cand-row.cal-one     { background: var(--info-soft); }
    html[data-theme="dark"] .cand-row .cand-note { color: var(--muted); }
    html[data-theme="dark"] .cstat.apply2 { color: var(--danger-ink); }
    html[data-theme="dark"] .cstat.cal2   { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .cstat.cal1   { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .cstat.only   { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .cstat.done   { color: var(--ok-ink); }
    html[data-theme="dark"] .capb.over { color: var(--danger-ink); }
    html[data-theme="dark"] .capb.near { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .cand-row.picked { background: var(--surface-3); }
    html[data-theme="dark"] .cand-row.busy { background: var(--danger-soft); border-color: var(--danger-line); }
    html[data-theme="dark"] .cstat.busy { color: var(--danger-ink); }
    /* 手動編集の操作・メンバー追加パネル */
    html[data-theme="dark"] .edit-btn { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .edit-btn.on { color: #ffffff; }
    html[data-theme="dark"] .add-row .mini { background: var(--surface-3); }
    html[data-theme="dark"] .pick-box { background: var(--panel); }
    html[data-theme="dark"] .pick-box .pk-q { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .pick-box .pk-item:nth-child(even) { background: var(--surface-2); }
    html[data-theme="dark"] .pick-box .pk-item:hover { background: var(--brand-soft); }
    html[data-theme="dark"] .pick-box .pk-item.busy { background: var(--danger-soft); }
    html[data-theme="dark"] .pick-box .pk-item.busy:hover { background: #4a2424; }
    html[data-theme="dark"] .pick-box .pk-item .busy-tag { color: var(--danger-ink); }
    html[data-theme="dark"] .pick-box .pk-sep { background: var(--danger-soft); color: var(--danger-ink); border-top-color: var(--danger-line); }
    html[data-theme="dark"] .pick-box .pk-spot { background: var(--surface-2); }
    /* 凡例の色見本（上の色分けと同じ色にそろえる） */
    html[data-theme="dark"] .legend .sw.a { background: var(--warn-soft); }
    html[data-theme="dark"] .legend .sw.c1 { background: var(--info-soft); }
    html[data-theme="dark"] .legend .sw.c2 { background: var(--accent2-soft); }
    html[data-theme="dark"] .legend .sw.only { background: var(--chip-bg); }
    /* 黒地で白く浮いていた札・読めなかった赤（2026-12-02 直書きの色を変数へ寄せたときの点検） */
    html[data-theme="dark"] .cc-broken-msg { color: var(--danger-ink); }
    html[data-theme="dark"] .ctag.repeat, html[data-theme="dark"] .prev-mark { background: var(--ok-soft); color: var(--ok-ink); }
    html[data-theme="dark"] .prev-mark.past { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .pick-box .pk-item .wish-tag.apply { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .pick-box .pk-item .wish-tag.cal { background: var(--ok-soft); color: var(--ok-ink); }
    html[data-theme="dark"] .pick-box .pk-close { background: var(--surface-3); color: var(--ink); border: 1px solid var(--field-line); }
    /* 「見本です」の帯（背景はHTMLに直書きなので、文字色だけ黒地向けに戻す） */
    html[data-theme="dark"] .mock-note { color: var(--ink); border-color: var(--line); }

      /* 日付の帯＝この画面でいちばん面積の大きい橙。会社カラーでは「仮」と同じ面色になるので灰にする
     （橙は「仮」だけに使う、の決まりに合わせる。日のリズムは太字と罫線で出す）。 */
  html[data-theme="orange"] .day-head { background: #f3f4f6; color: var(--ink); }
  html[data-theme="orange"] .day-head .d-date .sat { color: #1d4ed8; }   /* 土曜＝他画面と同じ青にそろえる */

  /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う（選択中・ポジション・ヨミ等の橙は灰へ）。
       ⚠ 緑＝確定／赤＝注意 の意味は変えない。⚠ 既定（ベージュ）の見た目は変えない。 */
    /* 日付の帯のボタン */
    html[data-theme="orange"] .day-head .day-bulk { color: #4b5563; }
    html[data-theme="orange"] .day-head .day-bulk:hover { background: var(--surface-hover); }
    /* まとめて自動アサインは「仮」を置く操作なので、仮と同じ橙にそろえる */
    html[data-theme="orange"] .day-head .day-bulk.auto { background: #fff3e6; border-color: #f0c98a; color: #b45309; }
    html[data-theme="orange"] .day-head .day-bulk.auto:hover { background: #ffe8cc; }
    /* 実施形態のバッジ（茶色の「その他」だけ灰へ） */
    html[data-theme="orange"] .fbadge.fmt-etc { background: var(--chip-bg); color: var(--chip-ink); }
    /* 連勤まとめバッジ */
    html[data-theme="orange"] .renkin-badge { background: var(--chip-bg); color: var(--chip-ink); }
    /* 締切・満員＝べた塗りの茶をやめて、灰のべた塗りに */
    html[data-theme="orange"] .sb.full { background: #6b7280; color: #fff; }
    /* 人数バー。途中＝灰／足りない＝赤（いまは両方とも橙で見分けられない） */
    html[data-theme="orange"] .cc-fill .fbar { background: #e5e7eb; }
    html[data-theme="orange"] .cc-fill .fbar > i.mid { background: #9ca3af; }
    html[data-theme="orange"] .cc-fill .fbar > i.low { background: var(--danger); }
    /* ポジションランプ・案件タグ（宿泊は藍、日帰りは灰＝意味のない橙をやめる） */
    html[data-theme="orange"] .plamp.none { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .ctag.setup { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .ctag.stay  { background: #eef2ff; color: #4338ca; }
    html[data-theme="orange"] .ctag.day   { background: var(--chip-bg); color: var(--chip-ink); }
    /* 仮＝橙。この画面で橙を使うのはここだけ */
    html[data-theme="orange"] .m-st.kari { background: #fff3e6; color: #b45309; border-color: #f0c98a; }
    html[data-theme="orange"] .kari-warn { background: #fff3e6; color: #b45309; }
    /* メンバー行のポジション・レベル */
    html[data-theme="orange"] .mem-row .m-pos { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .mem-row .m-lv.new { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .mem-row .m-lv.mid { background: var(--chip-bg); color: var(--chip-ink); }
    /* 確度（ヨミ）は「分類」なので3つとも灰。A・B・C の文字で見分ける */
    html[data-theme="orange"] .ymk.a { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .ymk.b { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .ymk.c { background: var(--chip-bg); color: var(--chip-ink); }
    /* 派遣依頼の取り消し */
    html[data-theme="orange"] .hk-st.cancelled { background: var(--chip-bg); color: var(--chip-ink); }
    /* 希望者の色分け。取り合い（同じ日に複数の案件へ希望）は印が赤なので、面も薄い赤にそろえる */
    html[data-theme="orange"] .cand-row.multi-apply { background: var(--danger-soft); }
    html[data-theme="orange"] .cand-row .cand-note { color: #4b5563; }
    html[data-theme="orange"] .cstat.only { background: var(--chip-bg); color: var(--chip-ink); }
    /* もう手を付けた行 */
    html[data-theme="orange"] .cand-row.picked { background: #f3f4f6; }
    /* メンバーの追加パネル（一覧の行は灰。橙にすると「仮」と見間違える） */
    html[data-theme="orange"] .pick-box .pk-item:nth-child(even) { background: var(--surface-2); }
    html[data-theme="orange"] .pick-box .pk-item:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .pick-box .pk-spot { background: var(--surface-2); }
    /* 凡例の色見本（上の色分けと同じ色にそろえる） */
    html[data-theme="orange"] .legend .sw.a { background: var(--danger-soft); }
    html[data-theme="orange"] .legend .sw.only { background: var(--chip-bg); }

    /* ===== LINEグループを作るときのコピー（2026-09-16 baba要望）=====
       ⚠ 色は必ず変数で書く（面=--panel／文字=--ink）。
          直に色を書くと、画面の色を切り替えたときにここだけ取り残される。 */
    .line-box {
      border: 1px solid var(--line); border-radius: 10px;
      background: var(--panel); padding: 10px 12px; margin: 8px 0 4px;
    }
    .line-box .lb-lead { font-size: 12.5px; color: var(--muted); margin-bottom: 8px; line-height: 1.6; }
    .line-box .lb-item { margin-bottom: 10px; }
    .line-box .lb-h {
      display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
      font-size: 12.5px; font-weight: 700; color: var(--ink); margin-bottom: 4px;
    }
    .line-box .lb-hint { font-weight: 400; font-size: 11.5px; color: var(--muted); }
    .line-box textarea {
      width: 100%; box-sizing: border-box; resize: vertical;
      border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink);
      padding: 7px 9px; font-size: 12.5px; line-height: 1.7; font-family: inherit;
    }
    .line-copy {
      border: 1px solid var(--brand); background: var(--brand-fill); color: #fff;
      border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 700;
      cursor: pointer; font-family: inherit; white-space: nowrap;
    }
    .line-copy:hover { filter: brightness(1.07); }
    /* 準備チェック（LINE作成／LINE招待）。保存先は案件一覧とまったく同じ列。 */
    .line-checks {
      display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
      border-top: 1px dashed var(--line); padding-top: 9px; margin-top: 2px;
    }
    /* 上（閉じるの下・アイコン用の3行の上）にも同じチェックを出す（2026-12-15）。 */
    .line-checks.line-checks-top { border-top: none; border-bottom: 1px dashed var(--line); padding: 0 0 9px; margin: 0; }
    .line-checks .lc { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; color: var(--ink); cursor: pointer; }
    .line-checks .lc-note { font-size: 11.5px; color: var(--muted); }
    /* パネルの「閉じる」。⚠ 上と下の両方に置く（長い概要文の下まで読んだあと、
       上のLINEボタンまで戻るのが手間だったため・2026-09-18 baba）。 */
    .line-close { margin-left: 8px; padding: 2px 10px; border: 1px solid var(--line); border-radius: 999px;
      background: var(--panel); color: var(--ink); font-size: 11.5px; font-weight: 700;
      font-family: inherit; cursor: pointer; white-space: nowrap; }
    .line-close:hover { background: var(--brand-soft); }
    .line-foot { display: flex; align-items: center; gap: 8px; margin-top: 10px;
      padding-top: 8px; border-top: 1px dashed var(--line); }
    .line-foot .lc-note { font-size: 11.5px; color: var(--muted); }
    /* カード上の「📱 LINE」ボタン。作成ずみのときだけ色を変えて、押さなくても分かるようにする。 */
    /* ⚠ 名前を .line-btn にしないこと。他の画面（マイページ・共通設定）では
       .line-btn は「枠線のふつうのボタン」という別の意味で使っている。 */
    .linegrp-btn.done { background: var(--ok-soft); border-color: var(--ok-line); color: var(--ok-ink); }
    /* その日のキャンセル案件（カードの下・見るだけ）。グレーで沈めて、ふつうの案件と見分ける（2026-10-21）。
       ⚠ 文字は var(--muted)＝黒ベースでも読める濃さ（#98a0aaより暗くしない決まり）。 */
    .day-cancelled { margin-top: 8px; padding: 6px 12px; border: 1px dashed var(--line); border-radius: 8px;
      background: var(--panel); color: var(--muted); font-size: 12px; }
    .day-cancelled .dc-head { font-weight: 700; margin-bottom: 2px; }
    .day-cancelled .dc-row { display: flex; flex-wrap: wrap; gap: 4px 12px; padding: 3px 0; border-top: 1px solid var(--line); }
    .day-cancelled .dc-name { color: var(--muted); font-weight: 700; text-decoration: line-through; }
    .day-cancelled .dc-client::before { content: '／'; }
  </style>
@endverbatim
@endpush

@section('content')
      {{-- 案件の備考（表示＋その場編集）の共通部品。見た目と保存先はこの1か所にまとめている --}}
      @include('partials.project_note')
      {{-- 拠点の切替（管理者以上だけ表示。一般社員は自拠点固定＝スイッチは出ない） --}}
      @include('partials.office_switch')
      @if ($officeScope)
        <p class="mock-note" style="background:var(--panel);">
          <b>{{ $officeScope }}</b>の案件と、{{ $officeScope }}のスタッフ（希望者）だけを表示しています（{{ $officeScope }}に共有された他拠点の案件も含みます）。
        </p>
      @endif
@verbatim
      <div class="mock-note">
        案件・割当メンバー・希望者・その日の稼働可・件数バッジは、登録済みのデータ（DB）を表示しています。<br>
        <b>※この画面での操作（メンバーの追加・⚡自動アサイン・仮／確定の切替・✓確定にする・📣スタッフに公開・備考の編集）は、押した時点で保存されます。</b>
        追加した人は<b>「仮」で入ります</b>。<b>「✓確定にする」を押すと、そのカードのメンバーは全員「確定」になります</b>（2026-08-26）。<br>
        <b>そのあとで足した人は また「仮」から始まります</b>ので、<b>「✓ 仮の◯名を確定にする」</b>（1人だけなら名前の横の<b>「仮」</b>）を押してください。
        <span style="display:inline-block;">※ 本人の画面に出るのは「確定」の人だけです。</span><br>
        <b>「募集中」の印は「スタッフ公開ボードでエントリーを募っている」という意味</b>で、アサインとは別のことです。
        <b>募集中でも「✓確定にする」は押せます</b>（募集して人が集まってから確定にするのが普通の流れです）。<br>
        <b>「確定」の人数が運営人数に達すると、印は「締切」に変わります</b>＝スタッフの画面でも「締切・満員」になってエントリーできません。
        <b>「仮」の人は数えません</b>（まだ決まっていないので募集を続けます）。<br>
        <b>運営人数が埋まっていなくても「これで足りている」ときは、カードの「🔒 この人数で足りている」を押してください</b>
        （2026-09-01 追加）。募集が締まって<b>「募集中 あと◯名」が消え</b>、
        <b>人数のバーも緑（足りている）になり</b>、その日の<b>「あと◯名」からも外れます</b>＝もう人を足さなくてよいことが、ひと目で分かります。
        数字は「<b>6名（この人数で確定・予定8名）</b>」と出るので、<b>運営人数（セールスが入れた数）も残ります。</b>
        ⚠ <b>「✓確定にする」では募集は締まりません</b>（本当に人が足りなくて、確定にしても募集を続けたい案件があるため）。<br>
        また募集したいときは<b>「＋ 追加募集する」</b>を押してください（<b>公開し直す必要はありません</b>）。<br>
        <b>日付の横のボタンから、その日をまとめて確定・まとめて公開できます</b>（対象がある日だけ出ます。押す前に案件名を出して確認します）。<br>
        <b>日ごとに、その日の案件を横に並べて表示します。</b>同じ日のスタッフは取り合いになるため、各日の「稼働可／割当済／残り」を見ながら割り当てます。
        カードの<b>「📄 案件の詳細 →」</b>で案件の登録・編集画面（時間・会場・運営人数・備考など）、<b>「アサイン画面 →」</b>でその案件のアサイン画面に進みます（案件名を押しても詳細が開きます）。
        <span style="display:inline-block; margin-top:4px;">全体の状況（募集中・要注意スタッフ・確定履歴）は <a href="/assign-dashboard">▣ アサインダッシュボード</a> にまとめています。</span>
      </div>

      <!-- 操作バー -->
      <div class="board-controls">
        <div class="month-nav">
          <label for="fromDate" style="font-size:12.5px; font-weight:600; white-space:nowrap;">表示開始日</label>
          <button type="button" onclick="shiftAnchor(-7)" title="1週間前へ">◀</button>
          <input type="date" id="fromDate" onchange="jumpToDate(this.value)"
                 style="padding:5px 8px; border:1px solid var(--line); border-radius:8px; font-family:inherit; font-size:13px;">
          <button type="button" onclick="shiftAnchor(7)" title="1週間後へ">▶</button>
          <button type="button" class="btn sm" onclick="jumpToDate('')" style="margin-left:4px; width:auto; height:auto; padding:6px 12px; white-space:nowrap; flex:0 0 auto;">今日に戻る</button>
        </div>
        <div class="spacer"></div>
        <select id="stateFilter" onchange="render()">
          <option value="">状態：すべて</option>
          <option value="todo">未着手のみ</option>
          <option value="adj">調整中のみ</option>
          <option value="fix">確定のみ</option>
          <option value="pub">募集中のみ（スタッフに公開ずみ）</option>
          <option value="short">まだ足りない募集中のみ（再募集の文章と同じ）</option>
          <option value="unpub">まだ募集していないもののみ</option>
        </select>
        <label class="chk"><input type="checkbox" id="mineOnly" onchange="render()"> 自分の担当のみ</label>
        <button class="btn" onclick="openWishlist()" style="margin-left:8px;">👥 スタッフ一覧（別ウィンドウ）</button>
        <button class="btn" id="recruitBtn" onclick="toggleRecruit()" style="margin-left:8px;"
                title="まだ人が足りない案件（スタッフに公開ずみ・募集中）を、LINEに1回で貼れる文章にまとめます">📣 再募集の文章</button>
      </div>
      <!-- 再募集の文章（2026-09-28 baba要望）。中身はJSの recruitBoxHtml が作る。 -->
      <div id="recruitBox"></div>
      <!-- 🗑 まとめて削除（2026-10-05・一時的）。共通設定で出しているときだけ、JSの renderBulkBar が中身を作る。 -->
      <div id="bulkDelBar"></div>

      <!-- 希望者の色の凡例 -->
      <div class="legend">
        <span style="font-weight:700;">希望者の色：</span>
        <span class="lg"><span class="sw a"></span> <b>複数〇</b>＝同じ日の複数案件に希望（取り合い）</span>
        <span class="lg"><span class="sw c1"></span> <b>終日〇</b>＝カレンダー〇（その日は稼働可＝どの案件にも入れる）</span>
        <span class="lg"><span class="sw only"></span> <b>この案件</b>＝この案件だけに希望</span>
        <span class="lg"><span class="cstat done" style="border:1px solid var(--line);">✓ アサイン済み</span>＝すでにメンバーに入れた人（グレー表示）</span>
        <span class="muted" style="font-size:11.5px;">※左「メンバー」｜右「希望者」を横並び。列の見出しクリックで各列を開閉。高さは上の「リストの高さ」で全カードまとめて変えられます。メンバー名の右タグ＝他に出ている案件（<span style="color:#b91c1c; font-weight:700;">赤=同日かぶり</span>／<span style="color:#15803d; font-weight:700;">緑=別日（連続起用OK）</span>）。同日かぶりは⚠赤文字。操作ボタン（✎手動編集／⚡自動アサイン／✓確定／📣公開／詳細）は案件名の欄にまとめています。</span>
      </div>

      <!-- リストの高さ切替（案件カードのすぐ上・全カードまとめて） -->
      <div class="lh-bar">
        <span class="lh-lbl">メンバー／希望者リストの高さ：</span>
        <button type="button" class="lh-btn" data-h="compact" onclick="setListHeight('compact')">たたむ</button>
        <button type="button" class="lh-btn active" data-h="normal" onclick="setListHeight('normal')">標準</button>
        <button type="button" class="lh-btn" data-h="all" onclick="setListHeight('all')">ぜんぶ表示</button>
      </div>

      <div id="boardBody" class="lh-normal"></div>
      <div class="empty-note" id="boardEmpty" style="display:none;">条件に合う案件がありません。</div>
@endverbatim
@endsection

@push('scripts')
<!-- 共通の案件データ（全画面で同じ1つのリストを読む） -->
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
{{-- 凍結モック /ecs/data/people.js の読み込みはやめた（2026-08-24）。
     「名簿から追加…」が架空の名簿（ECS_PEOPLE）を並べていて、選ぶと
     その架空の人のIDで本物のアサインが保存される＝人の取り違えが起きる状態だった。
     いまは下の ECS_ROSTER（DBの名簿）を使う。 --}}
<!-- DBのスタッフ名一覧（NAME_POOL の単一ソース）。空のときは下のべた書きにフォールバック。 -->
<script>window.ECS_STAFF_POOL = @json($staffPool);</script>
<!-- 「＋社員を追加」「＋スタッフを追加」に出す人（DBが元・五十音順・退職者は除く） -->
<script>window.ECS_ROSTER = @json($roster ?? []);</script>
<!-- DBのボード用案件＋割当メンバー（実データ）。空のときは見本cases.jsにフォールバック。 -->
<script>window.ECS_BOARD_CASES = @json($boardCases ?? []);</script>
<!-- DBに案件があるか（拠点で絞って0件になっても見本データに戻さないための旗）。 -->
<script>window.ECS_USINGDB = @json($usingDb ?? null);</script>
<!-- 希望者カラム用：その日に稼働可/希望のスタッフ（off→一覧）と、今月のアサイン件数（名前→件数）。 -->
<script>window.ECS_BOARD_AVAIL = @json($boardAvail ?? []);</script>
{{-- 拠点がちがうので希望者に出していない人数（off → 人数）。
     ⚠ 黙って消すと「終日〇を出したのに出てこない」になるので、理由を画面に出す（2026-09-03）。 --}}
<script>window.ECS_BOARD_AVAIL_HIDDEN = @json($boardAvailHidden ?? []);</script>
<script>window.ECS_BOARD_MONTH = @json($boardMonth ?? []);</script>
<!-- 表示の基準日（先頭の日）。日付計算の起点・日付ピッカーの初期値に使う。 -->
<script>window.ECS_BOARD_ANCHOR = @json($anchor ?? null);</script>
<!-- キャンセルになった案件と入っていた人（2026-10-21）。その日の欄の下にグレーで見るだけ出す。 -->
<script>window.ECS_BOARD_CANCELLED = @json($boardCancelled ?? []);</script>
<!-- ポジション編集：選択肢（役割コードの正本）＋保存先＋CSRF。メンバーのポジションをDB(assignments)に保存する。 -->
<script>
  window.ECS_ROLE_OPTIONS = @json($roleOptions ?? []);
  {{-- 「登録が無くても、みんなできる」役割（2026-09-09 baba＝FC・CK）。
       ⚠ ここに役割名を書かない。正本は App\Support\AssignmentRole::ANYONE_CAN（月まとめ自動アサインも同じ）。 --}}
  window.ECS_ANYONE_ROLES = @json($anyoneRoles ?? []);
  {{-- 規模の並び（小さい順）と、案件規模が空のときにどれとして数えるか。
       ⚠ 画面に規模名を書かない。正本＝App\Support\RoleRequirementCsv::SCALES と App\Support\ProjectScale。 --}}
  window.ECS_SCALE_ORDER = @json($scaleOrder ?? []);
  window.ECS_SCALE_WHEN_BLANK = @json($scaleWhenBlank ?? '');
  // 担当メモ（軍師・サポ等）の入力候補。datalist に流し込む。
  window.ECS_NOTE_OPTIONS = @json($noteOptions ?? []);
  window.ECS_QUICK_URL = '/entries/assign';
  {{-- 運営人数（必要人数）の保存先（2026-09-08 baba要望「日別ボードで運営人数を変更できるように」）。
       ⚠ 公開ボード・アサイン表と**同じ入口**を使う＝保存先は projects.required_count の1か所。
          新しい入口を作ると、画面によって違う数が入る。 --}}
  window.ECS_COUNT_URL = '/assign-publish/count';
  // 今この画面が見ている拠点（管理者が全拠点で見ているときは空）。公開のときに「違う拠点は触らない」保険として送る。
  window.ECS_OFFICE_SCOPE = @json($officeScope ?? null);
  {{-- ボードに並べる日数（今日から何日先まで）。正本＝AssignBoardController::BOARD_DAYS。
       ⚠ ここに数字を書かないこと。サーバーが案件・希望を集める範囲と食い違うと、
          「案件は出るのにその日の希望者が出ない」になる。 --}}
  window.ECS_BOARD_DAYS = @json($boardDays ?? 42);
  {{-- 再募集の文章の見出しと締め（2026-09-28）。正本＝App\Support\RecruitAgainText。 --}}
  window.ECS_RECRUIT_HEADER = @json($recruitHeader ?? '');
  window.ECS_RECRUIT_FOOTER = @json($recruitFooter ?? '');
  {{-- 「🗑 まとめて削除」を出すか（2026-10-05・一時的）。正本＝App\Support\BoardBulkDelete。 --}}
  window.ECS_BULK_DELETE = @json($bulkDelete ?? false);
  window.ECS_CSRF = '{{ csrf_token() }}';
</script>
@verbatim
<script>
  // ===== 案件データ（共通リスト data/cases.js から作る）=====
  // off    … 今日から何日後に開催か／cat … 現場種別／need … 必要人数／filled … 割当済み
  // state  … todo(未着手) / adj(調整中) / fix(確定) / pub(公開済)
  // pos    … 主要ポジションの充足ランプ ／ mine … 自分(baba)担当か
  // ※ボードは「近い日（今日〜6週間先）の本番・予備日」を日ごとに並べる。過去・下書き・
  //   遠い月の案件は出さない（それらは案件一覧／スタッフ画面で見る）。同じ1つのデータから作る。
  // ⚠ 日数はサーバーから受け取る（正本＝AssignBoardController::BOARD_DAYS）。
  //   ここに数字を書き直すと、サーバーが案件・希望を集める範囲と食い違って
  //   「案件は出るのにその日の希望者が出ない」状態になる（2026-09-07に21→42へ変更）。
  const BOARD_DAYS = (typeof window.ECS_BOARD_DAYS === 'number') ? window.ECS_BOARD_DAYS : 42;
  // DBのボードデータ（割当メンバー込み）があればそれを使う。空なら見本cases.jsで動かす（フォールバック）。
  // ※ 旗（ECS_USINGDB）が立っていれば、DBの結果が0件でも見本には戻さない（拠点で絞った結果を正しく「0件」と見せる）。
  const USING_DB = (window.ECS_USINGDB !== undefined && window.ECS_USINGDB !== null)
    ? !!window.ECS_USINGDB
    : !!(window.ECS_BOARD_CASES && window.ECS_BOARD_CASES.length);
  const ECS_BOARD = USING_DB ? (window.ECS_BOARD_CASES || []) : null;
  const cases = (ECS_BOARD || ECS_CASES)
    .filter(c => !c.archived && !c.draft && c.off >= 0 && c.off <= BOARD_DAYS)
    .map(c => ({
      id:c.id, off:c.off, name:c.name, contentMissing:c.contentMissing, client:c.client, cat:c.cat,
      need:c.need, filled:c.filled, state:c.state, mine:c.mine,
      // ⚠ 「案件の進み具合(stat)」と「募集中か(pubOn)」は別のこと。
      //   ここで詰め替えを忘れると、ボタンの出し分けが効かなくなる。
      stat:c.stat, pubOn:c.pubOn,
      // ⚠ 「🔒 この人数で足りている」で募集を締めたか（2026-09-10 修正）。
      //   ここで詰め替えを忘れていたため、**締めても画面を開き直すと「募集中 あと◯名」に戻って見えた**
      //   （保存はできていた。bRecruit() が「無ければ募集中」とみなすため）。
      recruit:c.recruit,
      yomi:c.yomi,   // 確度（Aヨミ/Bヨミ/Cヨミ）。詰め替え忘れるとカードに出ない。
      dateChange:c.dateChange,   // 日付が変わった印（旧→新・7日間）。詰め替え忘れると札が出ない。
      repeatPrev:c.repeatPrev,   // リピートの前回（日付・案件名・人）。詰め替え忘れると前回が見えない。
      // 同じイベントの全部の日（連日イベント・リハ日つき・2026-10-16）。⚠ 詰め替え忘れると札が出ない。
      groupDays:c.groupDays || null,
      needStaff:c.needStaff,   // スタッフ画面で使っている必要人数（未入力なら既定）。締切の判定に使う。
      meet:c.meet, leave:c.leave, enter:c.enter, evStart:c.evStart, evEnd:c.evEnd,
      place:c.place, placeShort:c.placeShort, meetPlace:c.meetPlace,
      // 営業担当（2026-09-18 baba要望。LINEグループに営業担当も招待するため）。
      // ⚠ 詰め替えを忘れるとカードに出ない（この画面でよくある事故）。
      sales:c.sales,
      // 運営人数の表示（「6〜8」の形）と、IKUSAの添え書き「（IKUSA 10名）」（2026-09-18）。
      // ⚠ 詰め替えを忘れるとカードに出ない。
      needLabel:c.needLabel || '', needIkusaNote:c.needIkusaNote || '',
      // 運営人数が仮（未定）か。⚠ 詰め替えを忘れると「仮」が出ず、決まった人数に見える（2026-12-03）。
      needTentative:!!c.needTentative,
      // 案件規模（小型／中型／大型）。⚠ 2026-09-18 まで**ここに書き写していなかった**＝
      //   カードに大型の札が出ないだけでなく、**MCの規模上限の判定（scaleOf）も効いていなかった**。
      scale:c.scale || '',
      // 拠点間の関わりの札（「名古屋からヘルプ」「名古屋に巻き取り」）。2026-09-18。
      // ⚠ 詰め替えを忘れるとカードに出ない。
      shareTags:(c.shareTags || []).slice(),
      // 実施形態（リアル／リアルロング／オンライン／ARENA場所貸し／体験会）とバッジの色。
      // ⚠ 2026-09-18 まで**ここに書き写していなかった**＝サーバーは渡していたのに、
      //   カードの実施形態バッジ（fmtBadgeHtml）が**ずっと空**だった（baba指摘）。
      format:c.format || '', fmtCls:c.fmtCls || '',
      // お客様（参加者）の人数・チーム数（2026-09-07 baba要望）。
      // ⚠ 詰め替えを忘れるとカードに出ない（この画面でよくある事故）。
      guest:c.guest, guestType:c.guestType, teams:c.teams, teamsTbd:c.teamsTbd,
      // 必要ポジション（コンテンツ×規模）。⚠ 自動アサインがこれを見て枠を作る。
      //   詰め替えを忘れると、また「MCが2人」「謎解きなのに軍師」に戻る。
      template:(c.template || {}),
      // 必要ポジションの空き枠（役割コードの並び・2026-11-12）。⚠ 判定はサーバー（正本＝AssignSlots::autoSlots）。
      //   詰め替えを忘れるとメンバー欄に「空き」が出ない。メンバーを足す・外すと refreshAutoSlots で取り直す。
      autoSlots:(c.autoSlots || []).slice(),
      // アサイン表で書いた枠（「○○さんに声かけ中」など・2026-12-03）。⚠ 詰め替えを忘れると日別ボードに出ない。
      memoSlots:(c.memoSlots || []).slice(),
      // 前泊の前日・後泊の翌日が×の人＝{本人ID: '前日10/24が×（前泊）'}（2026-10-14・FBシート No.23）。
      // 希望者に札を出し、⚡自動アサインでは選ばない。
      stayNg:(c.stayNg || {}),
      note:c.note,   // 案件の備考（見落とすと事故るのでカードに出す）
      // LINEグループを作るときの文章と準備チェック（2026-09-16）。
      // ⚠ ここで詰め替えを忘れると、「📱 LINE」のパネルは開くのに**枠の中が空**になる
      //   （2026-09-16 baba報告「ボタンはあるけど肝心の文字が表示されてない」＝まさにこれ）。
      //   この画面は**サーバーから来たカードを作り直している**ので、
      //   サーバー側（AssignBoardController）に足しただけでは画面に出ない。
      lineIcon:c.lineIcon, lineName:c.lineName, lineText:c.lineText,
      lineMade:c.lineMade, lineBox:c.lineBox, lineSent:c.lineSent, lineDouble:c.lineDouble,
      // 再募集の文章（1件ぶん・2026-09-28）。⚠ 詰め替えを忘れると「📣 再募集の文章」が空になる。
      recruitText:c.recruitText || '',
      // ⚠ 応募者（エントリー）。ここで詰め替え忘れると「希望者」欄に誰も出ない
      //   （2026-08-21 baba指摘。/entries と /pickup では出るのにこの画面だけ出なかった）。
      //   ⚠ 2026-09-15 追記＝**emp（社員か）と mcMax（MCで入れる上限の規模）も必ず持ってくる**。
      //     落とすと、①社員を自動アサインから外す決まり（2026-09-09 ea4991e）が応募者にだけ効かず
      //     社員が現場に入ってしまう ②MCの規模の上限も応募者だけ素通りする。
      applicants:(c.applicants||[]).map(a => ({ id:a.id, name:a.name, lv:a.lv, pos:a.pos, roleCode:a.roleCode, roles:(a.roles||[]), note:a.note, emp:a.emp, mcMax:a.mcMax })),
      // ⚠ 派遣依頼（2026-09-16 追加／2026-09-17 詰め替え漏れを修正）。
      //   ここで詰め替えを忘れていたため、**「＋派遣」で入れたのにメンバー欄に出なかった**
      //   （アサイン表・案件別アサイン・ピックアップには出るのに、この画面だけ出ない）。
      //   サーバー（AssignBoardController）が渡していても、ここに書かないと画面には届かない。
      dispatches:(c.dispatches||[]).map(d => ({
        id:d.id, agency:d.agency, count:d.count, role:d.role,
        status:d.status, cls:d.cls, cancelled:d.cancelled, note:d.note, tip:d.tip
      })),
      tags:(c.tags||[]).slice(), pos:(c.pos||[]).map(p => p.slice()),
      // 割当メンバー：DBボードならその実データ、見本なら後で candPool から作る（下の forEach）。
      // note＝担当メモ（軍師/サポ等）・patrol＝巡回数。マップで捨てると表示できないので保持する。
      // here＝見ている拠点の人か（拠点ごとに人数を分けた案件だけ false がある）／office＝その人の拠点（2026-10-09）。
      assigned:(c.assigned||[]).map(m => ({ name:m.name, lv:m.lv, pos:m.pos, type:m.type, id:m.id, roleCode:m.roleCode, roleCode2:m.roleCode2, status:m.status, note:m.note, patrol:m.patrol, remark:m.remark, here:m.here, office:m.office || '' })),
      // 拠点ごとの必要人数（2026-10-09 baba要望「東1 名9」）。正本＝App\Support\OfficeCounts。
      // ⚠ 詰め替えを忘れると欄が出ない・数え方が全体に戻る（この画面でよくある事故）。
      split:(c.split || {}), splitOffices:(c.splitOffices || []).slice(), splitOn:!!c.splitOn,
      dispatchHere:(c.dispatchHere !== false), needTotal:c.needTotal
    }));

  // 備考をこの画面で直したときは、持っているデータにも書き戻す（再描画で古い備考に戻らないように）。
  window.ecsNoteApplied = function (id, note) {
    const c = cases.find(z => z.id === id);
    if (c) c.note = note;
  };

  // 各日の「稼働可スタッフ数」（仮）。off → その日に稼働可と出している人数。
  // ※off12は「運動会3日目＋水合戦＋縁日」で割当済が稼働可を超える＝重複警告が出る例。
  //   ボードに出る日のうち未設定の日は既定(26名)を使う。
  const dayAvailMap = { 9:20, 10:30, 11:28, 12:30, 14:28, 16:26, 17:30, 18:24, 19:22 };
  const dayAvail = new Proxy(dayAvailMap, { get:(t,k)=> (k in t ? t[k] : 26) });

  // 案件の短縮名（メンバーが「他にどの案件に出ているか」を小さく表示するのに使う）
  const SHORT = { undo_setup:'設営', undo_d1:'運1', undo_d2:'運2', undo_d3:'運3', mizu:'水', enni1:'縁日',
                  shinkan:'新歓', shinkan_yobi:'新歓予', konshin:'懇親', hyosho:'表彰',
                  fes_reha:'リハ', mizu_yobi:'水予' };
  function shortOf(id){ return SHORT[id] || id; }
  // 名前 → その人が割り当てられている案件idの一覧（同日かぶり／複数日の連続起用の把握に使う）
  function assignmentMap(){
    const m = {};
    cases.forEach(x => x.assigned.forEach(mem => { (m[mem.name] = m[mem.name] || []).push(x.id); }));
    return m;
  }

  // ===== 割当メンバーの仮データ生成 =====
  // 雛形（東京アサイン表）の「NO／名前／P（ポジション）」に合わせ、
  // 各案件カードに割り当て済みメンバーの名前＋ポジションを出せるようにする。
  // 割当メンバーの名前プール。DB（people のスタッフ）から渡された一覧を優先し、
  // 空のとき（未シード等）だけ下のべた書きにフォールバックする＝名簿の単一ソース化。
  const NAME_POOL = (window.ECS_STAFF_POOL && window.ECS_STAFF_POOL.length) ? window.ECS_STAFF_POOL : [
    '高橋 由依','伊藤 健','渡辺 さくら','鈴木 美咲','山田 涼','松本 美優','井上 大輝','木村 拓海',
    '林 美月','清水 陽','森 結菜','佐藤 健太','池田 莉子','橋本 颯','石川 葵','近藤 樹',
    '山本 翔太','中村 彩','小林 蓮','加藤 結衣','吉田 大和','斎藤 楓','岡田 悠','前田 凛',
    '藤田 海','後藤 蓮','長谷川 葵','村上 陽菜','遠藤 樹','坂本 美羽','青木 駿','西村 杏',
    '福田 翼','太田 七海','三浦 一','藤井 結','金子 蒼','中島 心','原田 楓','和田 凪'
  ];
  // ポジションの並び（雛形の P 列に近い順：D→MC→OP→FC…）
  const POS_PATTERN = ['D','MC','OP','FC','FC','FC','受付','CK','軍師・サポーター','FC','受付','FC','CK','FC','受付','FC','FC','FC','受付','CK'];
  // 案件IDから安定した開始位置を作る（同じ案件はいつ開いても同じ名前になる）
  function seedOf(id){ let s = 0; for (const ch of id) s += ch.charCodeAt(0); return s; }

  // その案件の「希望者プール」（必要数より少し多め）。割当メンバーはこの先頭から取る＝
  // 自動アサインで選ばれる人と、カードに出す希望者が食い違わないようにする。
  const LVS = ['vet','mid','mid','new','mid','vet','new','mid','new','vet','mid','new'];
  const lvLabel = { new:'新人', mid:'中堅', vet:'ベテラン' };
  function candPool(c){
    const seed  = seedOf(c.id);
    const total = c.need + 5;
    const arr = [];
    for (let i = 0; i < total; i++){
      arr.push({ no:i+1, name: NAME_POOL[(seed + i) % NAME_POOL.length], lv: LVS[i % LVS.length], pos: POS_PATTERN[i] || 'FC' });
    }
    return arr;
  }
  // 各案件の「割当メンバー」を実体（配列）で持つ。
  // DBボード（ECS_BOARD）のときは上のmapで実データ（assignments由来）を入れ済み＝そのまま使う。
  // 見本(cases.js)フォールバック時だけ、希望者プールの先頭 filled 名で合成する。
  // type: 'staff'(スタッフ) / 'emp'(社員) / 'haken'(派遣)
  if (!ECS_BOARD) {
    cases.forEach(c => {
      c.assigned = candPool(c).slice(0, c.filled).map(m => ({ name:m.name, lv:m.lv, pos:m.pos, type:'staff' }));
    });
  }
  // 派遣で埋まっている人数＝キャンセル以外（依頼中＋確定）の合計。派遣10名＝10名（2026-09-29 baba決定）。
  // ⚠ サーバーの正本＝App\Support\DispatchRows::liveCount と同じ数え方にする。
  function dispatchLiveOf(c){
    return (c.dispatches || []).reduce((s, d) => s + (d.cancelled ? 0 : Math.max(0, parseInt(d.count, 10) || 0)), 0);
  }
  // ⚠ 拠点ごとに人数を分けた案件では、見ている拠点の人だけ数える（here===false は数えない）。
  //   派遣は登録した拠点の分（dispatchHere）。サーバーの filled と同じ決まり（正本＝App\Support\OfficeCounts）。
  function hereOf(c){ return c.assigned.filter(m => m.here !== false); }
  function dispatchHereOf(c){ return (c.dispatchHere === false) ? 0 : dispatchLiveOf(c); }
  function filledOf(c){ return hereOf(c).length + dispatchHereOf(c); }
  // メンバーの並び順＝上から D → (SD) → MC → OP → FC → CK → 軍師/サポ → 受付 → その他。
  const ECS_ROLE_RANK = { D:0, SD:1, MC:2, OP:3, FC:4, CK:5, SP:6, GUN:6, RP:7, UKE:7 };
  function roleRank(code){ return (code && (code in ECS_ROLE_RANK)) ? ECS_ROLE_RANK[code] : 99; }
  // 集合時間を分にする（"9:00"・"09：30"・"9時" など）。未定・読めないときは最後に回す。
  function boardMeetMin(c){
    const m = String(c.meet || '').match(/(\d{1,2})\s*[:：時]\s*(\d{1,2})?/);
    return m ? Number(m[1]) * 60 + Number(m[2] || 0) : 99999;
  }
  // 表示用にソートしたコピーを返す（c.assigned 自体は触らない＝削除は id で行う）。
  function buildMembers(c){
    return c.assigned.slice().sort((a, b) => {
      const d = roleRank(a.roleCode) - roleRank(b.roleCode);
      if (d !== 0) return d;
      return roleRank(a.roleCode2) - roleRank(b.roleCode2);   // 主役割が同じなら兼任で並べる
    });
  }
  function typeBadge(type){
    if (type === 'emp')   return '<span class="m-type emp">社員</span>';
    if (type === 'haken') return '<span class="m-type haken">派遣</span>';
    return '';
  }

  // ===== 月間アサイン上限（過重労働防止・一律20件／設計書11章F・実装仕様書8章）=====
  // モックなので「今月の件数」＝(ボード外で既にアサイン済みの下敷き)＋(このボード上で割当済みの件数)。
  // 下敷きは一部の名前を高めに置き、上限まわりの挙動が見えるようにしている。
  const MONTH_CAP = 20;
  const MONTH_BASE = { '高橋 由依':19, '伊藤 健':18, '渡辺 さくら':17, '清水 陽':16, '松本 美優':15 };
  function baseCountOf(name){
    // DBボードのとき：今月のアサイン件数は実データ（ECS_BOARD_MONTH）から。
    if (ECS_BOARD) return (window.ECS_BOARD_MONTH && window.ECS_BOARD_MONTH[name]) || 0;
    if (name in MONTH_BASE) return MONTH_BASE[name];
    return seedOf(name) % 13;   // それ以外は名前から決まる 0〜12
  }
  // amap（名前→出ている案件id配列）があれば渡す。無ければその場で集計。
  function monthCountOf(name, amap){
    // DBは ECS_BOARD_MONTH にボード期間の件数が入っている＝二重に足さない。
    if (ECS_BOARD) return baseCountOf(name);
    const board = ((amap || assignmentMap())[name] || []).length;
    return baseCountOf(name) + board;
  }
  // 行に付ける上限バッジ（上限到達=赤／残り2以内=橙／それ以外は出さない）
  function capBadge(name, amap){
    const n = monthCountOf(name, amap);
    if (n >= MONTH_CAP)     return `<span class="capb over" title="今月のアサインが上限(${MONTH_CAP}件)に達しています">今月${n}/${MONTH_CAP} 上限</span>`;
    if (n >= MONTH_CAP - 2) return `<span class="capb near" title="今月のアサインが上限(${MONTH_CAP}件)に近づいています">今月${n}/${MONTH_CAP}</span>`;
    return '';
  }

  // ===== その日の希望者（カレンダー〇・案件応募）=====
  // applied: その日のどの案件に応募(希望)したか ／ cal: カレンダーの〇の数(0/1/2)
  function dayPeople(off, dayCases){
    // DBボードのとき：その日の各案件への応募者（c.applicants）＋その日の稼働可スタッフ（ECS_BOARD_AVAIL）を
    // 名前で集約する。applied＝その日のどの案件に応募したか／cal＝その日に稼働可〇を出しているか。
    if (ECS_BOARD) {
      const byName = {};
      dayCases.forEach(c => (c.applicants || []).forEach(a => {
        const e = byName[a.name] || (byName[a.name] = { id:a.id, name:a.name, lv:a.lv, pos:a.pos, roleCode:a.roleCode, roles:(a.roles||[]), emp:!!a.emp, mcMax:(a.mcMax||''), applied:[], cal:false, notes:{} });
        if (a.id && !e.id) e.id = a.id;                 // id を取りこぼさない（DB保存に必要）
        if (a.roleCode && !e.roleCode) e.roleCode = a.roleCode;
        if (a.roles && a.roles.length && !(e.roles||[]).length) e.roles = a.roles;
        if (a.emp) e.emp = true;                        // 社員の印（希望者カラムでたたむのに使う）
        if (!e.applied.includes(c.id)) e.applied.push(c.id);
        if (!e.notes) e.notes = {};
        if (a.note) e.notes[c.id] = a.note;             // 本人が応募時に書いた一言（案件ごと）
      }));
      ((window.ECS_BOARD_AVAIL && window.ECS_BOARD_AVAIL[off]) || []).forEach(a => {
        const e = byName[a.name] || (byName[a.name] = { id:a.id, name:a.name, lv:a.lv, pos:a.pos, roleCode:a.roleCode, roles:(a.roles||[]), emp:!!a.emp, mcMax:(a.mcMax||''), applied:[], cal:false, notes:{} });
        if (a.id && !e.id) e.id = a.id;
        if (a.roleCode && !e.roleCode) e.roleCode = a.roleCode;
        if (a.roles && a.roles.length && !(e.roles||[]).length) e.roles = a.roles;
        if (a.emp) e.emp = true;
        e.cal = true;
      });
      return Object.values(byName);
    }
    const ids = dayCases.map(c => c.id);
    const totalNeed = dayCases.reduce((s,c) => s + c.need, 0);
    const count = Math.min(NAME_POOL.length, totalNeed + 6);
    const seed  = (off * 7) % NAME_POOL.length;
    const arr = [];
    for (let i = 0; i < count; i++){
      const applied = [ ids[i % ids.length] ];
      if (ids.length > 1 && i % 4 === 0) applied.push(ids[(i + 1) % ids.length]); // 4人に1人は同日の別案件にも希望
      const cal = (i % 3 === 0);   // カレンダーで〇（その日の稼働可）を出している人
      arr.push({
        name: NAME_POOL[(seed + i) % NAME_POOL.length],
        lv:   LVS[i % LVS.length],
        pos:  POS_PATTERN[i] || 'FC',
        applied: [...new Set(applied)],
        cal
      });
    }
    return arr;
  }
  // 希望者1人の色分け（短いタグ）
  //  複数〇＝同じ日の複数案件に希望（取り合い）／終日〇＝カレンダー〇（その日は稼働可＝どの案件にも入れる）
  //  この案件＝この案件だけに希望
  function candStatus(p){
    if (p.applied.length >= 2) return { cls:'multi-apply', tag:'<span class="cstat apply2">複数〇</span>' };
    if (p.cal)                 return { cls:'cal-one',     tag:'<span class="cstat cal1">終日〇</span>' };
    return { cls:'', tag:'<span class="cstat only">この案件</span>' };
  }
  // 列（メンバー／希望者）の開閉
  function toggleCol(el){
    const col = el.closest('.cc-col');
    const list = col.querySelector('.col-list');
    list.classList.toggle('hide');
    const ar = el.querySelector('.cl-arrow');
    if (ar) ar.textContent = list.classList.contains('hide') ? '▸' : '▾';
  }

  // 折りたたみ開閉（.open クラスで切替。hidden属性はCSSのdisplay:flexに負けるため使わない）
  function toggleList(elId, btn){
    const el = document.getElementById(elId);
    if (!el) return;
    el.classList.toggle('open');
    const open = el.classList.contains('open');
    btn.textContent = open ? btn.textContent.replace('▸','▾') : btn.textContent.replace('▾','▸');
  }
  function toggleMem(id, btn){ toggleList('mem-'  + id, btn); }
  function toggleCand(id, btn){ toggleList('cand-' + id, btn); }

  // ===== 自動アサイン／手動編集 =====
  const editing = new Set();   // 手動編集モードにしている案件id
  function toggleEdit(id){ editing.has(id) ? editing.delete(id) : editing.add(id); render(); }

  // 同じ日の「他の案件」で割当済みの名前（＝かぶり防止に使う）
  function takenSameDay(c){
    return new Set(
      cases.filter(x => x.off === c.off && x.id !== c.id)
           .flatMap(x => x.assigned.map(m => m.name))
    );
  }

  // 同じ日の「他の案件」に入っている人 → 入っている案件名の一覧。
  // ⚠ 2026-09-03 baba要望「すでにアサインされてる人はもっとわかりやすく」。
  //   これまでは追加を押したあとの確認ダイアログでしか分からず、**押してから気づいて**いた。
  //   選ぶ前に「⛔ 別案件」と、どの案件かを出すために使う。
  function takenSameDayWhere(c){
    const m = new Map();
    cases.filter(x => x.off === c.off && x.id !== c.id).forEach(x => {
      x.assigned.forEach(a => {
        if (!m.has(a.name)) m.set(a.name, []);
        const arr = m.get(a.name);
        if (arr.indexOf(x.name) === -1) arr.push(x.name);
      });
    });
    return m;
  }

  // 「⛔ 別案件」の見せ方（希望者カラムと追加パネルで同じ文言にする）。
  function busyTitle(name, where){
    return name + ' さんは、この日すでに「' + where.join('」「') + '」に入っています。';
  }

  // ===== 運営人数（必要人数）をこの画面から直す（2026-09-08 baba要望）=====
  // 【なぜ日別ボードから直せるようにしたか】
  //   人数はお客様と話して当日近くまで動く。ボードを見ながら「あと◯名」を判断する場所なので、
  //   ここで直せないと、公開ボードや案件登録まで行って戻ってくることになる。
  // ⚠ 保存先は projects.required_count＝**案件登録・アサイン表・公開ボードと同じ欄**。
  //   ここで別の場所に書くと、画面によって違う人数が出る。
  // ⚠ 「未定」に戻したいときは空のままOKを押す（スタッフ画面では既定5名で見せる）。
  //   その既定の数はサーバー（RecruitStatus）が持っているので、ここには書かない。
  function editNeed(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    const now = (c.need > 0) ? String(c.need) : '';
    const answer = prompt(
      '「' + c.name + '」の運営人数（必要人数）を入れてください。' + String.fromCharCode(10)
      + '※ 空のままOKを押すと「未定」に戻ります。',
      now
    );
    if (answer === null) return;   // キャンセル

    const trimmed = String(answer).trim();
    // 数字だけ受ける。「6〜8」のような範囲はこの欄では受けない（範囲は案件登録・アサイン表から）。
    if (trimmed !== '' && !/^[0-9]+$/.test(trimmed)) {
      alert('数字で入れてください（例 12）。' + String.fromCharCode(10)
        + '「6〜8」のような範囲は、案件登録またはアサイン表から入れてください。');
      return;
    }

    fetch(window.ECS_COUNT_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: id, count: trimmed === '' ? null : Number(trimmed) })
    })
      .then(r => r.json().then(j => ({ ok: r.ok, j })))
      .then(({ ok, j }) => {
        if (!ok || !(j && j.ok)) { alert((j && j.message) || '運営人数を保存できませんでした。'); return; }
        // ⚠ 画面のあちこち（その日の「必要◯名／あと◯名」・募集の残り・バーの色）が
        //   この数を見ているので、読み込み直してそろえる＝一部だけ古いまま残るのを防ぐ。
        location.reload();
      })
      .catch(() => alert('通信に失敗しました。もう一度お試しください。'));
  }

  // ===== 拠点ごとの必要人数（2026-10-09 baba要望「東1 名9 のように変えられたら最高」）=====
  // ヘルプ・巻き取りで2つ以上の拠点が関わる案件だけに出す。どちらの拠点からでも直せる（baba決定）。
  // ⚠ 数えるのも拠点ごと＝この拠点の人だけで「あと◯名」を出す。正本＝App\Support\OfficeCounts。
  // ⚠ 空にした拠点は「分けない」に戻る（運営人数で動く）。
  function splitHtml(c){
    if (!USING_DB || (c.splitOffices || []).length < 2) return '';
    const split = c.split || {};
    const cells = c.splitOffices.map(o => {
      const v = (split[o] !== undefined && split[o] !== null) ? split[o] : '';
      const cur = (o === window.ECS_OFFICE_SCOPE) ? ' cur' : '';
      return `<label class="osplit-cell${cur}">${escHtml(o)}<input type="number" min="0" max="999" value="${v}" data-office="${escAttr(o)}" onchange="saveSplit('${c.id}')"></label>`;
    }).join('');
    const keys = Object.keys(split);
    const sum = keys.reduce((s, k) => s + (parseInt(split[k], 10) || 0), 0);
    const hint = (keys.length && sum !== (c.needTotal || 0))
      ? `<span class="osplit-hint">合計 ${sum}名（運営人数 ${c.needTotal || 0}名）</span>` : '';
    return `<div class="osplit" id="osplit-${c.id}" title="拠点ごとの必要人数。入れた拠点では、その拠点の人だけで「あと◯名」を数えます。空にすると運営人数で動きます。"><span class="osplit-h">拠点ごと</span>${cells}${hint}</div>`;
  }
  function saveSplit(id){
    const box = document.getElementById('osplit-' + id);
    if (!box) return;
    const counts = {};
    let bad = false;
    box.querySelectorAll('input[data-office]').forEach(inp => {
      const v = String(inp.value).trim();
      if (v !== '' && !/^[0-9]+$/.test(v)) bad = true;
      counts[inp.dataset.office] = (v === '') ? null : Number(v);
    });
    if (bad) { alert('数字で入れてください（例 3）。'); return; }
    fetch('/assign-publish/office-counts', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: id, counts: counts })
    })
      .then(r => r.json().then(j => ({ ok: r.ok, j })))
      .then(({ ok, j }) => {
        if (!ok || !(j && j.ok)) { alert((j && j.message) || '拠点ごとの人数を保存できませんでした。'); return; }
        // 「あと◯名」・バー・その日の合計がこの数を見ているので、読み込み直してそろえる（editNeed と同じ）。
        location.reload();
      })
      .catch(() => alert('通信に失敗しました。もう一度お試しください。'));
  }

  // ===== 必要ポジションの枠（2026-09-07 baba指摘で追加）=====
  // ⚠ 必要ポジションに無い役割の枠は作らない。作ると「謎解きなのに軍師」が起きる。
  // ⚠ すでに入っている人の役割は差し引く。引かないと「MCがもう1人いるのに、また入れる」になる。
  // ⚠ 必要ポジションの合計より運営人数のほうが多いときは、余りを空（''）の枠にする。
  //    空＝担当はあとで人が決める。ここで勝手に役割を付けない。
  // ⚠ コンテンツ・規模が未入力で必要ポジションが分からない案件は、全部 空の枠にする。
  const SLOT_ORDER = ['D','SD','MC','OP','SP','FC','RP','CK'];
  function openSlotsOf(c, room){
    const tpl = c.template || {};
    const filled = {};
    c.assigned.forEach(m => { const k = m.roleCode || ''; filled[k] = (filled[k] || 0) + 1; });
    const slots = [];
    SLOT_ORDER.forEach(role => {
      const rest = (tpl[role] || 0) - (filled[role] || 0);
      for (let i = 0; i < rest; i++) slots.push(role);
    });
    // 運営人数より多いぶんは切る。足りないぶんは役割の決まっていない枠。
    const out = slots.slice(0, room);
    while (out.length < room) out.push('');
    return out;
  }
  // その人がその役割をできるか（名簿の「できるポジション」）。空の枠は誰でも入れる。
  // ⚠ FC・CK は「みんなできる」扱い（2026-09-09 baba「みんなFCとCKはできる認識をもってほしい。
  //   特別扱いしてほしいのは MC, OP, 軍師、サポーター」）。
  //   ⚠ 役割名をここに書かない。一覧は window.ECS_ANYONE_ROLES（正本＝App\Support\AssignmentRole::ANYONE_CAN）。
  //     書き写すと、月まとめ自動アサインと食い違って「日別では入るのに月まとめでは入らない」になる。
  // ⚠ できる役割の一覧が届いていない古いデータのときは、主ポジションで見る（何も入らないより良い）。
  function canDoRole(cand, role, c){
    if (role === '') return true;
    if ((window.ECS_ANYONE_ROLES || []).indexOf(role) >= 0) return true;
    const list = (cand.roles && cand.roles.length) ? cand.roles : (cand.roleCode ? [cand.roleCode] : []);
    if (list.indexOf(role) < 0) return false;
    // ⚠ MC は「どの規模までできるか」も見る（2026-09-09 baba要望
    //   「このMCさんは最近MCオーディション合格したから少人数の案件でMCにしたい」）。
    //   空＝制限なし＝今までどおり。⚠ 規模の並びをここに書かない（サーバーから受け取る）。
    if (role === 'MC' && c && (cand.mcMax || '')) {
      const order = window.ECS_SCALE_ORDER || [];
      const need = order.indexOf(scaleOf(c));
      const can  = order.indexOf(cand.mcMax);
      if (need >= 0 && can >= 0 && need > can) return false;
    }
    return true;
  }
  // 案件の規模。⚠ 空のときの扱いはサーバー（App\Support\ProjectScale）と同じにそろえる。
  function scaleOf(c){
    const order = window.ECS_SCALE_ORDER || [];
    const s = (c && c.scale) ? String(c.scale) : '';
    return order.indexOf(s) >= 0 ? s : (window.ECS_SCALE_WHEN_BLANK || '');
  }

  /**
   * 他拠点の人を入れたときのお知らせ（2026-09-09 baba
   * 「日別ボードで他拠点の社員さんを自拠点にアサインするときはヘルプ扱いに自動でしてほしい」）。
   *
   * ⚠ 記録そのものはサーバー側（App\Support\CrossOfficeHelp）が付ける。画面はお知らせを出すだけ。
   * ⚠ 黙って記録しない＝拠点間のやり取りが、本人の知らないところで残るのを避ける。
   *   出るのは**新しく記録したときだけ**（同じ拠点から2人目以降は出ない）。
   */
  function noticeHelpRecorded(res){
    if (!(res && res.help_recorded)) return;
    alert('他拠点の方が入ったので、この案件を「ヘルプ」として記録しました。' + String.fromCharCode(10)
      + '（拠点別の集計に「手伝ってもらった案件」として出ます。案件そのものは元の拠点のままです）');
  }

  /**
   * 「なぜ入らなかったか」を日本語にする（2026-09-09 baba
   * 「まだえらばれていないスタッフさんがいるのに、もうアサインできる人がいないになる」）。
   *
   * ⚠ いちばん多い理由は **「この案件が必要としている役割ができる登録が、その人に無い」**。
   *   2026-09-07 から、自動アサインは案件の必要ポジション（コンテンツ×規模）の枠に入れる作りなので、
   *   枠に合う人が1人もいないと、候補が何人いても0名になる。
   *   これを書かずに「メンバー／同日かぶり／今月上限」とだけ出していたので、原因を探せなかった。
   * ⚠ 数えるだけ。ここでアサインの中身を変えない（何が起きたかを正しく伝えるのが仕事）。
   */
  function autoWhyText(c, pool, why){
    const NL = String.fromCharCode(10);
    const lines = [];
    const outCount = why.emp + why.member + why.busy + why.cap + why.noid + (why.stay || 0);
    if (outCount > 0) {
      const parts = [];
      if (why.stay)   parts.push('前泊の前日・後泊の翌日が× ' + why.stay + '名');
      if (why.member) parts.push('すでにメンバー ' + why.member + '名');
      if (why.busy)   parts.push('同じ日に別の案件 ' + why.busy + '名');
      if (why.cap)    parts.push('今月の上限（' + MONTH_CAP + '件）' + why.cap + '名');
      if (why.emp)    parts.push('社員 ' + why.emp + '名（自動アサインでは入れません）');
      if (why.noid)   parts.push('名簿とつながっていない ' + why.noid + '名');
      lines.push('・外れた人：' + parts.join(' ／ '));
    }
    if (pool.length > 0) {
      // ここまで残ったのに入らなかった＝役割が合わなかった人。
      const tpl = c.template || {};
      const names = Object.keys(tpl).filter(k => (tpl[k] || 0) > 0)
        .map(k => (window.ECS_ROLE_OPTIONS || {})[k] || k);
      lines.push('・残り ' + pool.length + '名は、この案件が必要としている役割'
        + (names.length ? '（' + names.join('・') + '）' : '')
        + 'が「できる役割」に登録されていません。');
      lines.push('　→ 名簿のその人の「できるポジション」に足すか、「手動編集」で直接入れてください。');
    }
    if (lines.length === 0) {
      lines.push('・この案件に希望を出している人がいません（エントリーも、その日の稼働可も無し）。');
    }
    lines.push('');
    lines.push('※ 自動アサインが選ぶのはスタッフだけです（社員は入れません）。');
    lines.push('→「手動編集」で名簿・社員・派遣から足せます。');

    return lines.join(NL);
  }

  // 自動アサイン＝希望者から、同じ日にかぶらない人を必要数ぶん埋める。
  // DBボード（ECS_BOARD）＝この案件の実際の希望者（id付き）から選び、1人ずつ本物のアサインとして保存する
  //   ＝追加後すぐ担当/巡回/備考を編集できる。見本フォールバックのときだけ従来の合成プールを使う。
  // silent＝true のときは、お知らせ（alert）を出さずに結果だけ返す。
  // 「この日をまとめて自動アサイン」（bulkAutoDay）が案件ごとに呼ぶため
  //   ＝1件ずつお知らせが出ると、案件の数だけ「OK」を押すことになる（2026-09-07 baba要望）。
  // 返り値＝{ name, picked, need, total, skipped } ／ 見つからなければ null。
  function autoAssign(id, silent){
    const c = cases.find(x => x.id === id);
    if (!c) return null;
    // ⚠ まだスタッフに公開していない案件は自動で埋めない（2026-09-09 baba要望）。
    //   公開していない＝募集を出していない＝エントリー（手を挙げた人）が集まっていないため、
    //   機械が先に埋めると、本人が知らないうちに予定を押さえたことになる。
    //   判定は canAuto の1か所（ボタンの出し分け・まとめて自動アサインと同じものを使う）。
    if (!canAuto(c)) {
      if (silent) return { name: c.name, picked: 0, need: c.need, total: filledOf(c), skipped: true };
      alert('「' + c.name + '」はまだスタッフに公開していません。' + String.fromCharCode(10)
        + '公開していない案件は、自動アサインでは埋めません（エントリーがまだ集まっていないためです）。' + String.fromCharCode(10)
        + '→「📣 公開する」を押してから、もう一度お試しください。');
      return null;
    }
    if (filledOf(c) >= c.need) {
      if (silent) return { name: c.name, picked: 0, need: c.need, total: filledOf(c), skipped: true };
      alert('この案件はすでに必要人数を満たしています。'); return null;
    }
    const taken  = takenSameDay(c);
    const amap   = assignmentMap();
    const already = new Set(c.assigned.map(m => m.name));
    const room = c.need - filledOf(c);   // 追加できる残り枠

    if (ECS_BOARD) {
      // この案件の希望者（応募＋当日稼働可）＝id付き。すでにメンバー・同日かぶり・今月上限は除く。
      // 重複防止は「id」でも見る（同姓同名や表記ゆれでも二重アサインしないため）。
      const assignedIds = new Set(c.assigned.map(m => m.id).filter(Boolean));
      const dayCases = cases.filter(z => z.off === c.off);
      const seenPick = new Set();   // このクリック内で同じ人を2回入れない
      // ⚠ 「希望者はいるのに1人も入らない」の理由を数えておく（2026-09-09 baba
      //   「まだえらばれていないスタッフさんがいるのに、もうアサインできる人がいないになる」）。
      //   数えていないと、お知らせに書いてある理由（メンバー／同日かぶり／今月上限）と
      //   本当の理由（役割ができる登録がない）が食い違い、原因を探せない。
      const why = { emp: 0, member: 0, busy: 0, cap: 0, noid: 0, stay: 0 };
      const pool = dayPeople(c.off, dayCases)
        .filter(p => p.applied.includes(c.id) || p.cal)
        // ⚠ 社員は自動アサインで選ばない（2026-09-09 baba「日別ボードで自動アサインを押したら
        //   社員も選ばれるから社員は外してほしい」）。
        //   社員の出勤可能日も希望者と同じ表（shift_preferences）に入るので、印を付けて外す。
        //   社員を入れるかどうかは人が決めること＝「手動編集」から足せる（機械が勝手に入れない）。
        //   ⚠ 月まとめ自動アサインは、はじめからスタッフだけを見ている（MonthAutoAssign::candidatePeople）。
        .filter(p => { if (p.emp) { why.emp++; return false; } return true; })
        .filter(p => {
          if (!p.id) { why.noid++; return false; }
          if (assignedIds.has(p.id) || already.has(p.name)) { why.member++; return false; }
          if (taken.has(p.name)) { why.busy++; return false; }
          if (monthCountOf(p.name, amap) >= MONTH_CAP) { why.cap++; return false; }
          // 前泊の前日・後泊の翌日が×（2026-10-14・FBシート No.23）。候補には札つきで残し、自動では選ばない。
          if ((c.stayNg || {})[p.id]) { why.stay++; return false; }
          return true;
        })
        .filter(p => { if (seenPick.has(p.id)) return false; seenPick.add(p.id); return true; });
      // ⚠⚠ ここが「必要ポジションを見て入れる」ところ（2026-09-07 baba指摘で作り直し）。
      //   前は**その人の主ポジションをそのまま付けていた**ので、
      //   「MCが2人いる」「謎解きなのに軍師がいる」が起きていた。
      //   これからは**案件が必要としている枠**（コンテンツ×規模）を作って、そこへ入れる。
      const slots = openSlotsOf(c, room);
      const picked = [];
      const usedIds = {};
      // 1枠ぶん埋める。入れられたら true。
      function fillOneSlot(role){
        for (let i = 0; i < pool.length; i++) {
          const cand = pool[i];
          if (usedIds[cand.id]) continue;
          // ⚠ 役割の決まった枠には「その役割ができる人」だけ（FC・CK はみんなできる扱い）。
          if (role !== '' && !canDoRole(cand, role, c)) continue;
          usedIds[cand.id] = true;
          picked.push({ p: cand, role: role });
          return true;
        }
        return false;
      }
      // ⚠ 先に「役割の決まった枠」を回す。順番を変えると、MCができる人が
      //   未定の枠に取られてMCが埋まらなくなる。
      slots.forEach(role => { fillOneSlot(role); });
      // ⚠ 2026-09-15 baba「自動アサインの空き枠は空き枠でいい」。
      //   役割ができる人がいない枠は、人を入れずに空けたままにする（月まとめの自動アサインと同じ）。
      //   人だけ入れると「埋まっている」と見えて、アサイン担当が見落とすため。
      if (c.state === 'todo') c.state = 'adj';
      if ((c.stat || c.state) === 'todo') c.stat = 'adj';
      picked.forEach(sel => {
        const p = sel.p;
        // ⚠ 入れる役割は**枠の役割**。その人の主ポジションではない。
        //   空（''）＝必要ポジションの外の枠＝担当はあとで人が決める。
        const rc = sel.role;
        const posLabel = (window.ECS_ROLE_OPTIONS || {})[rc] || (rc === '' ? '未定' : rc);
        c.assigned.push({ id: p.id, name: p.name, lv: (p.lv || '-'), pos: posLabel, roleCode: rc, roleCode2: '', note: '', patrol: null, remark: '', status: '仮', type: 'staff' });
        fetch(window.ECS_QUICK_URL, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
          body: JSON.stringify({ project_id: c.id, staff_id: p.id, action: 'assign', role: rc, status: '仮' })
        }).then(r => r.json()).then(res => { if (!(res && res.ok)) { render(); return; } refreshAutoSlots(c.id); }).catch(() => render());
      });
      const total = filledOf(c);
      // まとめて実行のときは、ここで描き直さない・お知らせも出さない（呼び出し元が最後に1回やる）。
      if (silent) return { name: c.name, picked: picked.length, need: c.need, total: total, skipped: false };
      render();
      if (picked.length === 0) {
        alert('⚡ 自動で足せるスタッフがいませんでした。' + String.fromCharCode(10) + String.fromCharCode(10)
          + autoWhyText(c, pool, why));
      } else if (total < c.need) {
        alert('⚡ 自動アサインしました（希望者から ' + picked.length + '名）。\n必要 ' + c.need + '名に ' + (c.need - total) + '名 不足しています。\n→「手動編集」で名簿・社員・派遣を足して補ってください。');
      } else {
        alert('⚡ 自動アサインしました（希望者から ' + picked.length + '名）。\n「' + c.name + '」の必要人数を満たしました。担当や備考はこのあと手動編集で入れられます。');
      }
      return null;
    }

    // 見本フォールバック（DBでない）＝従来の合成プールから（保存はしない飾り）。
    const picked = candPool(c)
      .filter(m => !taken.has(m.name) && monthCountOf(m.name, amap) < MONTH_CAP)
      .slice(0, c.need);
    c.assigned = picked.map(m => ({ name:m.name, lv:m.lv, pos:m.pos, type:'staff' }));
    if (c.state === 'todo') c.state = 'adj';
    if ((c.stat || c.state) === 'todo') c.stat = 'adj';
    if (silent) return { name: c.name, picked: picked.length, need: c.need, total: picked.length, skipped: false };
    render();
    if (picked.length < c.need) {
      alert('⚡ 自動アサインしました（モック）。\n「' + c.name + '」に ' + picked.length + '名を割り当てました（必要 ' + c.need + '名に ' + (c.need - picked.length) + '名 不足）。');
    } else {
      alert('⚡ 自動アサインしました（モック）。\n「' + c.name + '」に希望者から ' + c.need + '名を割り当てました。');
    }
  }
  // メンバーを外す（id基準＝並び替えの影響を受けない）。本物のアサイン（id有）はDBからも外す。
  function removeMember(caseId, key){
    const c = cases.find(x => x.id === caseId);
    if (!c) return;
    key = decodeURIComponent(key || '');
    const i = c.assigned.findIndex(m => String(m.id || m.name) === key);
    if (i < 0) return;
    const m = c.assigned[i];
    c.assigned.splice(i, 1);
    render();
    if (m.id) {   // DBに保存済みのメンバーは assignments からも削除する
      fetch(window.ECS_QUICK_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
        body: JSON.stringify({ project_id: caseId, staff_id: m.id, action: 'unassign' })
      }).then(r => r.json()).then(res => { if (!(res && res.ok)) { render(); return; } refreshAutoSlots(caseId); }).catch(() => render());
    }
  }
  // 必要ポジションの空き枠を取り直す（メンバーを足す・外す・ポジションを変えたあと・2026-11-12）。
  // ⚠ 数え方は画面に書かない（正本＝サーバーの AssignSlots::autoSlots）。失敗しても何もしない（読み直せば正しく出る）。
  // ⚠ 何人かまとめて入れると取り直しが重なる。遅れて返ってきた古い答えで上書きしないよう、最後に頼んだ分だけ使う。
  const autoSlotSeq = {};
  function refreshAutoSlots(caseId){
    if (!USING_DB) return;
    const seq = (autoSlotSeq[caseId] || 0) + 1;
    autoSlotSeq[caseId] = seq;
    fetch('/assign/auto-slots?id=' + encodeURIComponent(caseId), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json())
      .then(res => {
        if (!(res && res.ok) || autoSlotSeq[caseId] !== seq) return;
        const c = cases.find(x => x.id === caseId);
        if (!c) return;
        c.autoSlots = (res.roles || []).slice();
        c.memoSlots = (res.memoSlots || []).slice();
        render();
        // 描き直すと開いていた追加パネルが消えるので、開き直す（打ちかけの文字も戻す）。
        if (PICK.caseId) {
          renderPicker();
          const q = document.querySelector('#pick-' + PICK.caseId + ' .pk-q');
          if (q && PICK.q) { q.value = PICK.q; renderPickList(); }
        }
      })
      .catch(() => {});
  }
  // 希望者をメンバーに入れる（同じ日に他案件とかぶる場合は確認）。
  // id があれば（DBボード）＝本物のアサインとして quickToggle で保存し、担当/巡回/備考も編集できる形で足す。
  // id が無いとき（見本フォールバック）は従来どおり簡易表示のまま。
  function addCandidate(caseId, id, name, lv, pos, roleCode, dirChecked){
    // ⚠ Dで入れるとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。キャンセルなら入れない。
    //   名前などはまだ「%」で包まれたまま（decode の前）なので、そのまま渡し直せる。
    if (roleCode === 'D' && id && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(id, caseId).then(ok => { if (ok) addCandidate(caseId, id, name, lv, pos, roleCode, true); });
      return;
    }
    name = decodeURIComponent(name || '');
    pos = decodeURIComponent(pos || '');
    const c = cases.find(x => x.id === caseId);
    if (!c) return;
    if (c.assigned.some(m => m.name === name)) { alert(name + ' さんはすでにこの案件のメンバーに入っています。'); return; }
    if (takenSameDay(c).has(name)) {
      if (!confirm(name + ' さんは同じ日の別の案件にすでに割り当てられています。\nそれでも追加しますか？（かぶりは赤文字で表示されます）')) return;
    }
    // 月間アサイン上限（過重労働防止・一律20件）のチェック
    const mc = monthCountOf(name);
    if (mc >= MONTH_CAP) {
      if (!confirm(name + ' さんは今月のアサインがすでに上限の ' + MONTH_CAP + '件 に達しています（現在 ' + mc + '件）。\n過重労働防止のための上限を超えます。それでも追加しますか？')) return;
    }

    if (!id) {   // 見本フォールバック（id なし）＝従来どおり簡易表示
      c.assigned.push({ name, lv, pos, type:'staff' });
      render();
      return;
    }

    // 本物のアサイン：id・roleCode・status を持たせる＝追加直後から担当/巡回/備考を編集・保存できる。
    // ⚠ 役割は自動で決めない（2026-12-25 小沼さん・FBシート No.36）。その人の得意な役割（MC・軍師など）を勝手に入れると、直す手間になる。
    const rc = roleCode || '';
    const posLabel = rc === '' ? '未定' : ((window.ECS_ROLE_OPTIONS || {})[rc] || rc);
    const m = { id: id, name: name, lv: (lv || '-'), pos: posLabel, roleCode: rc, roleCode2: '', note: '', patrol: null, remark: '', status: '仮', type: 'staff' };
    c.assigned.push(m);
    if (c.state === 'todo') c.state = 'adj';
    if ((c.stat || c.state) === 'todo') c.stat = 'adj';
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: id, action: 'assign', role: rc, status: '仮' })
    })
      .then(r => r.json())
      .then(res => { if (!(res && res.ok)) { alert('メンバー追加の保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); return; } noticeHelpRecorded(res); refreshAutoSlots(caseId); })
      .catch(() => { alert('通信エラーでメンバー追加を保存できませんでした。'); });
    render();
  }
  // ===== ボード上で完結：確定・公開 =====
  // ⚠ 2026-08-21 まで、この2つは「画面の色が変わるだけ」で何も保存していなかった（見せかけのまま残っていた）。
  //   いまは本物：確定＝案件のアサイン状況を保存／公開＝スタッフ公開ボードと同じ処理を呼ぶ。
  function markFix(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    if (filledOf(c) < c.need
      && !confirm('必要人数（' + c.need + '名）に対して ' + filledOf(c) + '名です。\nこのまま確定にしますか？')) return;
    // ⚠ 確定にするだけ。公開（staff_published）は触らない＝「確定」と「公開」は別の操作。
    //   すでに募集中の案件は 'pub' のままにする（上書きすると募集中の印が消えてしまう）。
    if (!USING_DB){ c.stat = 'fix'; if (!c.pubOn) c.state = 'fix'; render(); return; }   // 見本データのときは画面だけ
    fetch('/projects/cells', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: id, status: '確定' })
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      // メンバーも全員「確定」にする（2026-08-26 baba要望）。
      // ⚠ 案件だけ確定にしても、メンバーが「仮」のままではスタッフの画面に出ない。
      .then(() => confirmAllMembers(c))
      .then(() => { c.stat = 'fix'; if (!c.pubOn) c.state = 'fix'; render(); })
      .catch(e => alert('確定にできませんでした（' + e + '）。もう一度お試しください。'));
  }

  // この案件のメンバー（仮の人）を全員「確定」にする。保存はサーバーで1回だけ（1人ずつ通信しない）。
  // すでに確定の人は触らない＝確定した日時の記録を上書きしないため。
  // 公開したあとで足した人は「仮」から始まるので、名前の横の「仮」を押して確定にする。
  function confirmAllMembers(c){
    const kari = c.assigned.filter(m => m.status === '仮' && m.id);
    if (!kari.length) return Promise.resolve(0);
    return fetch('/projects/confirm-members', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: c.id })
    })
      .then(r => r.json())
      .then(res => {
        if (!res || !res.ok) {
          alert('メンバーを確定にできませんでした。' + (res && res.message ? '\n' + res.message : ''));
          return 0;
        }
        kari.forEach(m => { m.status = '確定'; });
        return res.confirmed || kari.length;
      })
      .catch(() => { alert('通信エラーでメンバーを確定にできませんでした。'); return 0; });
  }
  // 社員だけまとめて確定にする（2026-09-03 baba要望）。
  // ⚠ 社員はスタッフ画面への公開に関係ないので、先に確定にしてしまいたい、が背景。
  //   スタッフは触らない＝公開の段取りを崩さないため。入口は confirm-members と同じ1つ（only=employee）。
  function fixEmployees(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    const kari = c.assigned.filter(m => m.status === '仮' && m.type === 'emp' && m.id);
    if (!kari.length) { alert('「仮」の社員はいません。'); return; }
    // ⚠ 確認文の改行は String.fromCharCode(10) で作る。
    //   「\」＋「n」で書くと、置換の途中で本物の改行に化けてこの画面のJSが丸ごと死ぬことがある
    //   （2026-09-03 にここで実際にやった。過去にも本番で同じ事故がある）。
    const NL = String.fromCharCode(10);
    if (!confirm('「' + c.name + '」の社員 ' + kari.length + '名を「確定」にします。' + NL
      + '（' + kari.map(m => m.name).join('・') + '）' + NL + NL
      + 'スタッフは変わりません。よろしいですか？')) return;
    if (!USING_DB){ kari.forEach(m => { m.status = '確定'; }); render(); return; }   // 見本データのときは画面だけ

    fetch('/projects/confirm-members', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: c.id, only: 'employee' })
    })
      .then(r => r.json())
      .then(res => {
        // ⚠ 失敗をだまって流さない。「確定にしたつもりで仮のまま」がいちばん困る。
        if (!res || !res.ok) { alert('社員を確定にできませんでした。' + (res && res.message ? NL + res.message : '')); return; }
        kari.forEach(m => { m.status = '確定'; });
        render();
        alert('✓ 社員 ' + (res.confirmed || kari.length) + '名を「確定」にしました。');
      })
      .catch(() => alert('通信エラーで社員を確定にできませんでした。'));
  }

  // 公開ずみの案件で、あとから足した「仮」の人をまとめて確定にする（2026-08-28 baba指摘）。
  // ⚠ スタッフの画面に出るのは「確定」の人だけ。仮のままだと本人に伝わらない。
  //   公開のときと同じ入口（confirmAllMembers）を使う＝確定のやり方を2つ作らない。
  function fixMembers(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    const kari = c.assigned.filter(m => m.status === '仮');
    if (!kari.length) { alert('「仮」の人はいません。'); return; }
    if (!confirm('「' + c.name + '」の「仮」の ' + kari.length + '名を「確定」にします。\n'
      + '確定にすると、その人の画面にこの案件が出ます。\n\nよろしいですか？')) return;
    if (!USING_DB){ kari.forEach(m => { m.status = '確定'; }); render(); return; }  // 見本データのときは画面だけ
    confirmAllMembers(c).then(n => {
      render();
      if (n) alert('✓ メンバー ' + n + '名を「確定」にしました（本人の画面に出ます）。');
    });
  }
  function markPub(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    // ⚠ 案件が確定ずみのときだけ、公開と同時にメンバーを確定にする（2026-08-26の決めごと）。
    //   確定にする前の公開（2026-10-05〜）は募集を出すだけ＝仮の人は仮のまま（確定は「✓ 確定にする」で）。
    const isFix = (c.stat || c.state) === 'fix';
    const kari = isFix ? c.assigned.filter(m => m.status === '仮').length : 0;
    const short = filledOf(c) < c.need
      ? '\n（必要 ' + c.need + '名に対して ' + filledOf(c) + '名です。人数が足りなくても公開できます）' : '';
    if (!confirm('「' + c.name + '」をスタッフに公開します。' + short
      + '\n\n公開すると、この案件が募集としてスタッフ画面に出ます。'
      + (kari ? '\nいま「仮」の ' + kari + '名も、あわせて「確定」にします（確定にしないと本人の画面に出ません）。' : '')
      + '\n公開してよろしいですか？')) return;
    if (!USING_DB){ c.state = 'pub'; c.pubOn = true; render(); return; }   // 見本データのときは画面だけ
    // 公開の処理はスタッフ公開ボードと同じ入口を使う（staff_published を立てる＝編集履歴にも残る）。
    const body = { ids: [id], publish: true };
    if (window.ECS_OFFICE_SCOPE) body.office = window.ECS_OFFICE_SCOPE;
    fetch('/assign-publish/set', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(res => {
        if (!res || !res.updated){ alert('公開できませんでした（他の拠点の案件か、すでに公開済みです）。'); return; }
        // 公開と同時にメンバーも全員「確定」にする（2026-08-26 baba要望）。
        // ⚠ 公開しても仮の人は本人の画面に出ないため、ここで揃える。
        (isFix ? confirmAllMembers(c) : Promise.resolve(0)).then(n => {
          if (!isFix) { c.pubOn = true; render(); alert('📣 スタッフに公開しました（募集として出ています）。\nメンバーはまだ「仮」のままです。決まったら「✓ 確定にする」を押してください。'); return; }
          c.state = 'pub';
          c.pubOn = true;
          render();
          alert('📣 スタッフに公開しました。'
            + (n ? '\nメンバー ' + n + '名を「確定」にしました（本人の画面に出ます）。' : '')
            + '\n\nこのあとで足した人は「仮」から始まります。名前の横の「仮」を押すと確定になります。');
        });
      })
      .catch(e => alert('公開できませんでした（' + e + '）。もう一度お試しください。'));
  }
  // 社員を足す（人手不足時）
  function addEmployee(caseId){
    const c = cases.find(x => x.id === caseId);
    if (!c) return;
    const name = prompt('追加する社員の名前を入力してください（モック）', '');
    if (!name) return;
    c.assigned.push({ name: name.trim(), lv:'-', pos:'FC', type:'emp' });
    render();
  }
  // 派遣を足す（人手不足時）
  // ＋派遣（2026-09-03 baba要望でDB保存に変えた）。
  // ⚠ それまでは画面の配列に足すだけで**保存していなかった**＝読み込み直すと消え、
  //   「どの案件に派遣を頼んだか」の記録がどこにも無かった。一覧は /dispatch-list。
  function addHaken(caseId){
    const c = cases.find(x => x.id === caseId);
    if (!c) return;
    const name = prompt('派遣先（派遣会社名など）を入れてください。', '');
    if (!name || !name.trim()) return;
    const n = prompt('何名お願いしますか。（数字）', '1');
    if (n === null) return;
    const role = prompt('役割があれば入れてください（例：受付）。無ければ空のままでOKです。', '');
    if (role === null) return;

    const body = new URLSearchParams();
    body.append('project_id', caseId);
    body.append('agency', name.trim());
    body.append('count', String(Math.max(1, parseInt(n, 10) || 1)));
    if (role.trim()) body.append('role', role.trim());

    fetch('/dispatches', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: body.toString()
    })
    .then(r => r.json().then(j => ({ ok: r.ok, j })))
    .then(({ ok, j }) => {
      // ⚠ 失敗をだまって流さない。「入れたつもりで残っていない」がいちばん困る。
      if (!ok) { alert((j && j.message) || '派遣依頼を保存できませんでした。'); return; }
      location.reload();   // 一覧・メンバー欄をそろえるため読み直す
    })
    .catch(() => alert('保存に失敗しました。通信を確認して、もう一度お試しください。'));
  }

  // 必要ポジションの空き枠（「空き：OP」）をメンバー欄の下に出す（2026-11-12 小沼さん「アサイン表の空き枠を日別ボードにも」）。
  // ⚠ どの役割が何枠空いているかはサーバーが決める（正本＝AssignSlots::autoSlots）。ここでは並べるだけ。
  // 手動編集中は「＋スタッフ」「＋社員」から入れると、その役割で入る（保存しない枠＝入れた人が assignments に入る）。
  function autoSlotRowsHtml(c, editMode){
    if (!USING_DB) return '';
    let slotNo = 0;
    return memoSlotRowsHtml(c) + (c.autoSlots || []).map(role => {
      try { return slotRowHtml(c, editMode, role, false, 'a' + (slotNo++)); } catch (e) { console.error(e); return ''; }
    }).join('');
  }
  // アサイン表で書いた枠（「○○さんに声かけ中」「当日MCをお願いする」など・2026-12-03 小沼さん）。
  // 備考を太字で出し、「＋スタッフ」「＋社員」かダブルクリックで人を入れる＝その役割で入り、備考はその人に引き継がれる（サーバー）。
  // ⚠ slotKey は 'm' + 枠のID（入れるときに枠のIDとして送る）。
  function memoSlotRowsHtml(c){
    return (c.memoSlots || []).map(s => {
      try {
        const role = s.role || 'FC';   // ポジションが書いていなければいったん FC（2026-12-03 小沼さん）
        const label = role ? ((window.ECS_ROLE_OPTIONS || {})[role] || role) : '';
        const key = 'm' + s.id;
        const kind = role === 'D' ? 'employee' : 'staff';
        const tip = 'アサイン表に書いた枠です。「＋スタッフ」「＋社員」かダブルクリックで人を入れると、'
          + (label ? label + 'で入り、' : '') + '備考はその人に引き継がれます';
        const memo = [s.mark ? '【' + s.mark + '】' : '', s.note, s.patrol !== null && s.patrol !== undefined && s.patrol !== '' ? '巡' + s.patrol : '', s.remark].filter(Boolean).join(' ');
        return `<div class="mem-row auto-slot memo-slot" data-role="${escAttr(role)}" data-slot="${c.id}|${key}" title="${escAttr(tip)}" ondblclick="slotOpen('${c.id}','${kind}',this.dataset.role,'${key}', true)">`
          + `<span class="m-no">空</span><span class="m-name as-name">${escHtml(memo || '空き')}</span>`
          + (label ? `<span class="m-pos">${escHtml(label)}</span>` : '')
          + `<button class="mini" data-role="${escAttr(role)}" onclick="slotOpen('${c.id}','staff',this.dataset.role,'${key}')" title="${escAttr(tip)}">＋スタッフ</button>`
          + `<button class="mini" data-role="${escAttr(role)}" onclick="slotOpen('${c.id}','employee',this.dataset.role,'${key}')" title="${escAttr(tip)}">＋社員</button></div>`;
      } catch (e) { console.error(e); return ''; }
    }).join('');
  }
  // 空き枠1行。ダブルクリックで、その枠に入れる人を選ぶパネルが開く（2026-11-12 小沼さん・手動編集を押さなくてよい）。
  // needD＝Dがまだ決まっていない案件の「空き D」（赤で目立たせる）。
  // slotKey＝カードの中で何番目の空き枠か（'d'＝D未定・'a0','a1'…）。人を選ぶ一覧をこの行のすぐ下に開くための目印。
  // ⚠ 「＋スタッフ」「＋社員」は手動編集でなくても出す（押すとその場で一覧が開く＝さくさく入れる・2026-11-12 小沼さん）。
  function slotRowHtml(c, editMode, role, needD, slotKey){
    const label = (window.ECS_ROLE_OPTIONS || {})[role] || role;
    const tip = (needD
      ? 'ディレクター（D）がまだ決まっていません。'
      : 'このコンテンツ・規模で必要な' + label + 'の空き（マスタの必要人数から自動）。')
      + '「＋スタッフ」「＋社員」かダブルクリックで、すぐ下に一覧が開きます（' + label + 'で入ります）';
    const btns = `<button class="mini" data-role="${escAttr(role)}" onclick="slotOpen('${c.id}','staff',this.dataset.role,'${slotKey}')" title="${escAttr(tip)}">＋スタッフ</button>`
        + `<button class="mini" data-role="${escAttr(role)}" onclick="slotOpen('${c.id}','employee',this.dataset.role,'${slotKey}')" title="${escAttr(tip)}">＋社員</button>`;
    return `<div class="mem-row auto-slot${needD ? ' need-d' : ''}" data-role="${escAttr(role)}" data-slot="${c.id}|${slotKey}" title="${escAttr(tip)}" ondblclick="slotOpen('${c.id}','${role === 'D' ? 'employee' : 'staff'}',this.dataset.role,'${slotKey}', true)"><span class="m-no">空</span><span class="m-name as-name">${needD ? 'D未定' : '空き'}</span><span class="m-pos">${escHtml(label)}</span>${btns}</div>`;
  }
  // Dが決まっていない案件は、メンバー欄のいちばん上に赤い「空き D」を出す（2026-11-12 小沼さん）。
  // 決まっている＝メンバーに役割 D の人がいる（兼任のDも含む）。
  function dSlotRowHtml(c, editMode){
    if (!USING_DB) return '';
    try {
      const hasD = (c.assigned || []).some(m => m.roleCode === 'D' || m.roleCode2 === 'D')
        || (c.memoSlots || []).some(s => s.role === 'D');   // 備考を書いたDの枠があればそちらがD枠（2つ並べない）
      return hasD ? '' : slotRowHtml(c, editMode, 'D', true, 'd');
    } catch (e) { console.error(e); return ''; }
  }
  // 空き枠をダブルクリック＝その案件を手動編集にして、人を選ぶパネルをその役割で開く。
  // D は社員から、ほかはスタッフから選ぶ（社員を入れたいときは行の「＋社員」）。
  // 空き枠の「＋スタッフ」「＋社員」・ダブルクリック＝その行のすぐ下に、人を選ぶ一覧を開く（プルダウンのように）。
  // 同じボタンをもう一度押したら閉じる（ダブルクリックは閉じない＝2回目のクリックで消えないように）。
  function slotOpen(caseId, kind, role, slotKey, keepOpen){
    const same = PICK.caseId === caseId && PICK.kind === kind && PICK.role === role && PICK.slot === slotKey;
    if (same) { if (!keepOpen) closePicker(); return; }
    closePicker();
    // 一覧の入れ物は手動編集のときだけカードにある＝先に手動編集にする。
    if (!editing.has(caseId)) { editing.add(caseId); render(); }
    PICK = { caseId: caseId, kind: kind, q: '', checked: new Set(), role: role, slot: slotKey };
    renderPicker();
  }

  // 保存済みの派遣依頼を、メンバー欄の下に出す（2026-09-03）。
  // ⚠ 消すのは派遣一覧（/dispatch-list）から。ここでは見るだけ＝押し間違いで記録が消えないように。
  function dispatchRowsHtml(c){
    const list = (c.dispatches || []);
    if (!list.length) return '';
    return list.map(d => {
      // ⚠ 「キャンセルか」「状況の色」「説明の文」は**サーバーで作ったものをそのまま使う**
      //   （2026-09-16。正本＝App\Support\DispatchRows）。
      //   画面ごとに組み立て直すと、アサイン表とここで言葉や色が食い違う。
      const cancelled = !!d.cancelled;
      return `<div class="mem-row hk-row${cancelled ? ' off' : ''}">`
        + `<span class="m-no">派</span>`
        + `<span class="m-name haken" title="${escAttr(d.tip || '')}">${escHtml(d.agency)}</span>`
        + `<span class="m-type haken">派遣 ${d.count}名</span>`
        + (d.role ? `<span class="m-pos">${escHtml(d.role)}</span>` : '')
        + `<span class="hk-st ${d.cls || 'asked'}">${escHtml(d.status)}</span>`
        + `</div>`;
    }).join('');
  }

  // ===== M-9：名簿（people.js）から選んで追加（社員・スタッフ）=====
  // people.js の pos:{...} から、できる役割の先頭をその人の担当ポジションにする
  function firstPosOf(pos){
    const order = [['D','D'],['OP','OP'],['MC','MC'],['FC','FC'],['CK','CK'],['SP','軍師・サポーター'],['RP','受付']];
    for (const [k, label] of order) { if (pos && pos[k]) return label; }
    return 'FC';
  }
  // ===== メンバーの追加パネル（2026-08-26 baba要望）=====
  // 以前は「名簿から追加…」の長いプルダウン1つに社員とスタッフが全部入っていて使いにくかった。
  //  ・「＋社員を追加」「＋スタッフを追加」に分ける
  //  ・名前でしぼって、**チェックした人をまとめて**入れる
  //  ・スタッフ側で1人も見つからないときだけ「臨時スタッフとして名簿に追加」を出す
  //    （名簿にいない人を入れる道。アサイン画面と同じやり方＝入れ口を増やしていない）
  // role＝必要ポジションの空き枠（「空き：OP」の＋）から開いたときの役割（2026-11-12）。空＝ふつうの追加。
  let PICK = { caseId: null, kind: 'staff', q: '', checked: new Set(), role: '' };

  function openPicker(caseId, kind, role){
    role = role || '';
    // 同じボタンをもう一度押したら閉じる。
    if (PICK.caseId === caseId && PICK.kind === kind && PICK.role === role && !PICK.slot) { closePicker(); return; }
    closePicker();
    PICK = { caseId: caseId, kind: kind, q: '', checked: new Set(), role: role, slot: '' };
    renderPicker();
  }
  function closePicker(){
    const el = PICK.caseId ? document.getElementById('pick-' + PICK.caseId) : null;
    if (el) {
      el.style.display = 'none'; el.innerHTML = ''; el.classList.remove('pk-drop');
      document.querySelectorAll('.col-list.pk-open').forEach(x => x.classList.remove('pk-open'));
      // 空き枠の下へ動かしていたら、元の場所（カードの下）へ戻す。
      if (el._home && el._home.isConnected) el._home.appendChild(el);
    }
    PICK = { caseId: null, kind: 'staff', q: '', checked: new Set(), role: '', slot: '' };
  }
  // しぼり込みの入力。リストだけ書き直す（入力欄を作り直すと文字が消える）。
  function pickerQuery(v){ PICK.q = v; renderPickList(); }
  function pickToggle(id, on){ if (on) PICK.checked.add(id); else PICK.checked.delete(id); renderPickFoot(); }

  function pickCandidates(){
    const roster = window.ECS_ROSTER || [];
    const c = cases.find(x => x.id === PICK.caseId);
    const taken = new Set(c ? c.assigned.map(m => m.name) : []);
    const q = PICK.q.trim();
    const list = roster.filter(pp => pp.role === PICK.kind && !taken.has(pp.name)
      && (!q || String(pp.name).indexOf(q) !== -1));
    // 社員は「イベプラが上・その中は歴順（入社日の古い順・未入力は最後）」、ほかの部署はこれまでどおり五十音順（2026-11-04 小沼さん）。
    // ⚠ 名簿はもとから五十音順＝sort は同じ順位なら元の並びを保つので、イベプラ以外は五十音のまま。
    if (PICK.kind === 'employee') {
      list.sort((a, b) => {
        if (!!a.planner !== !!b.planner) return a.planner ? -1 : 1;
        if (!a.planner) return 0;
        const ha = a.hire || '9999', hb = b.hire || '9999';
        return ha < hb ? -1 : ha > hb ? 1 : 0;
      });
    }

    // ⚠ その日、別の案件にもう入っている人は**下へ回す**（2026-09-03 baba要望）。
    //   これまでは名簿の五十音順に混ざっていて、押して確認が出てはじめて気づいていた。
    //   消してしまうと「事情があって重ねたい」ときに困るので、消さずに下げて赤くする。
    const busyWhere = c ? takenSameDayWhere(c) : new Map();
    const free = [], busy = [];
    list.forEach(pp => {
      const where = busyWhere.get(pp.name);
      (where ? busy : free).push(Object.assign({}, pp, { busyWhere: where || null }));
    });
    // 他拠点の社員（研修など・2026-09-29）は、それぞれの中で下へ回す＝いつもの人が上。
    const mineFirst = arr => arr.filter(pp => !pp.otherOffice).concat(arr.filter(pp => pp.otherOffice));
    // 空き枠から開いたときは、**希望者を先頭に**並べる（2026-11-12 小沼さん）。
    //   apply＝この案件にエントリーした人 → cal＝その日に〇（稼働可・出勤可）を出している人 → それ以外。
    //   ⚠ 希望者の出どころは希望者カラムと同じ（c.applicants と ECS_BOARD_AVAIL）＝ここで別の判定を作らない。
    const wishOf = pickWishMap(c);
    const wishFirst = arr => {
      if (!PICK.role) return arr;
      const tag = arr.map(pp => Object.assign(pp, { wish: wishOf(pp) }));
      return tag.filter(pp => pp.wish === 'apply').concat(tag.filter(pp => pp.wish === 'cal'), tag.filter(pp => !pp.wish));
    };
    return wishFirst(mineFirst(free)).concat(wishFirst(mineFirst(busy)));
  }

  // 名簿の1人が「この案件にエントリーした（apply）／その日に〇を出している（cal）／どちらでもない（''）」を返す関数を作る。
  function pickWishMap(c){
    const applyIds = new Set(), applyNames = new Set(), calIds = new Set(), calNames = new Set();
    try {
      ((c && c.applicants) || []).forEach(a => { if (a.id) applyIds.add(a.id); if (a.name) applyNames.add(a.name); });
      ((c && window.ECS_BOARD_AVAIL && window.ECS_BOARD_AVAIL[c.off]) || []).forEach(a => { if (a.id) calIds.add(a.id); if (a.name) calNames.add(a.name); });
    } catch (e) { console.error(e); }
    return pp => (applyIds.has(pp.id) || applyNames.has(pp.name)) ? 'apply'
      : ((calIds.has(pp.id) || calNames.has(pp.name)) ? 'cal' : '');
  }
  // 希望者の名前を押したとき＝その人がその役割ですぐ入る（一覧は閉じる）。
  function pickOne(id){
    const caseId = PICK.caseId, role = PICK.role || '', memoId = memoSlotIdOf(PICK.slot);
    closePicker();
    try { addRosterMember(caseId, id, role, memoId); } catch (e) { console.error(e); }
  }

  function renderPicker(){
    const el = document.getElementById('pick-' + PICK.caseId);
    if (!el) return;
    // 空き枠から開いたときは、その行のすぐ下へ入れ物を動かす（プルダウンのように押した場所で開く）。
    // 行が見つからないとき（空きが埋まって番号がずれた等）は、カードの下のいつもの場所のまま。
    if (PICK.slot) {
      let row = null;
      try { row = document.querySelector('.auto-slot[data-slot="' + PICK.caseId + '|' + PICK.slot + '"]'); } catch (e) { console.error(e); }
      if (row) {
        if (!el._home) el._home = el.parentElement;
        row.after(el);
        el.classList.add('pk-drop');
        // メンバー欄は高さが決まっていて中でスクロールする＝そのままだと一覧が欄の中に隠れる。
        // 開いている間だけ欄を広げて、一覧を全部見せる（閉じたら戻す）。
        const listBox = row.closest('.col-list');
        if (listBox) listBox.classList.add('pk-open');
      }
    }
    const label = PICK.kind === 'employee' ? '社員' : 'スタッフ';
    // 空き枠から開いたときは「空き：OP に入れます」と出す（チェックした人はその役割で入る）。
    const roleName = PICK.role ? ((window.ECS_ROLE_OPTIONS || {})[PICK.role] || PICK.role) : '';
    // 空き枠の下に開いたときは幅がせまいので、見出しは短く（「OP に入れるスタッフ」）。
    const shortRole = String(roleName).replace(/（.*$/, '');
    const head = PICK.role ? (escHtml(shortRole) + ' に入れる' + label) : (label + 'を追加');
    el.style.display = 'block';
    el.innerHTML =
      '<div class="pk-head"><span>' + head + '</span><span class="sp"></span>'
      + '<button class="mini pk-close" onclick="closePicker()" title="閉じる">✕ 閉じる</button></div>'
      + '<input class="pk-q" type="text" placeholder="名前でしぼる（例）山田" oninput="pickerQuery(this.value)">'
      + '<div class="pk-list" id="pkList"></div>'
      + '<div class="pk-foot" id="pkFoot"></div>'
      + '<div id="pkSpot"></div>';
    renderPickList();
    const q = el.querySelector('.pk-q');
    if (q) q.focus();
  }

  function renderPickList(){
    const box = document.getElementById('pkList');
    if (!box) return;
    const list = pickCandidates();
    const already = pickAlreadyIn();
    if (!list.length) {
      // 探した名前の人がもうこの案件に入っているときは「名簿にいません」ではなく「アサイン済み」と出す（2026-11-04 小沼さん）。
      box.innerHTML = already.length
        ? '<div class="pk-none">' + already.map(escHtml).join('、') + ' さんは、すでにアサイン済みです。</div>'
        : (PICK.q.trim()
          ? '<div class="pk-none">この名前の' + (PICK.kind === 'employee' ? '社員' : 'スタッフ') + 'は名簿にいません。</div>'
          : '<div class="pk-none">追加できる人がいません。</div>');
    } else {
      // ⚠ 別案件に入っている人は下にまとまる（pickCandidates で並べ替え済み）。
      //   その境目に見出しを1本入れて、どこから先が「その日もう埋まっている人」か分かるようにする。
      let sepDone = false;
      // 希望者が先頭に来ているとき、希望を出していない人との境目にも見出しを1本入れる。
      const hasWish = list.some(pp => !pp.busyWhere && pp.wish);
      let wishSepDone = false;
      box.innerHTML = list.map(pp => {
        const where = pp.busyWhere;
        let head = '';
        if (where && !sepDone) {
          sepDone = true;
          head = '<div class="pk-sep">⛔ ここから下は、この日すでに別の案件に入っている人です</div>';
        }
        if (hasWish && !where && !pp.wish && !wishSepDone) {
          wishSepDone = true;
          head += '<div class="pk-sep plain">ここから下は、希望を出していない人です</div>';
        }
        const tip = where ? busyTitle(pp.name, where) : '';
        const wishTag = pp.wish === 'apply' ? '<span class="wish-tag apply">🙋 希望</span>'
          : (pp.wish === 'cal' ? '<span class="wish-tag cal">〇 この日OK</span>' : '');
        const body = '<span>' + escHtml(pp.name) + '</span>'
          + '<span class="lv">' + escHtml(pp.lvLabel || '') + '</span>'
          + (pp.otherOffice ? '<span class="lv">' + escHtml(pp.office || '') + '</span>' : '')
          + wishTag
          + (where ? '<span class="busy-tag">⛔</span>' : '');
        // 希望者（🙋 希望・〇 この日OK）＝チェックなし。名前を押すとすぐ入る。
        // 希望を出していない人・別案件に入っている人＝今までどおりチェックして「チェックした人を追加」。
        if (PICK.role && pp.wish && !where) {
          return head
            + '<div class="pk-item one" title="押すとすぐ入ります" onclick="pickOne(\'' + pp.id + '\')">'
            + '<span class="one-mark">▶</span>' + body + '</div>';
        }
        return head
          + '<label class="pk-item' + (where ? ' busy' : '') + '"'
          + (tip ? ' title="' + escHtml(tip) + '"' : '') + '>'
          + '<input type="checkbox" ' + (PICK.checked.has(pp.id) ? 'checked' : '')
          + ' onchange="pickToggle(\'' + pp.id + '\', this.checked)">'
          + body
          + '</label>';
      }).join('')
        // 名前でしぼったとき、同じ名前でもうこの案件に入っている人も一言出す（一覧には出さない＝二重に入れない）。
        + (already.length ? '<div class="pk-already">すでにアサイン済み：' + already.map(escHtml).join('、') + '</div>' : '');
    }
    renderPickFoot();
  }

  // 名前でしぼったとき、その名前でもうこの案件に入っている人（名前だけ）。何も入れていないときは出さない。
  function pickAlreadyIn(){
    const q = PICK.q.trim();
    if (!q) return [];
    const c = cases.find(x => x.id === PICK.caseId);
    const roster = window.ECS_ROSTER || [];
    const kindOf = new Map(roster.map(pp => [pp.name, pp.role]));
    return (c ? c.assigned : [])
      .map(m => m.name)
      .filter(n => n && String(n).indexOf(q) !== -1 && (!kindOf.has(n) || kindOf.get(n) === PICK.kind))
      .filter((n, i, a) => a.indexOf(n) === i);
  }

  function renderPickFoot(){
    const foot = document.getElementById('pkFoot');
    if (!foot) return;
    const n = PICK.checked.size;
    foot.innerHTML = '<span class="sp">' + (n ? n + '人を選んでいます' : (PICK.role ? '▶の人は、名前を押すとすぐ入ります' : '')) + '</span>'
      + '<button class="mini" ' + (n ? '' : 'disabled style="opacity:.5; cursor:default;"')
      + ' onclick="addPicked()">チェックした人を追加</button>';

    // 名簿にいない方（インターン・助っ人）を入れる道。
    // ⚠ 社員はここから作らない（社員の登録はアカウント発行から）。
    const spot = document.getElementById('pkSpot');
    if (!spot) return;
    const q = PICK.q.trim();
    const none = pickCandidates().length === 0 && pickAlreadyIn().length === 0;   // アサイン済みの人なら臨時スタッフの道は出さない
    spot.innerHTML = (PICK.kind === 'staff' && q && none)
      ? '<div class="pk-spot">「<b>' + escHtml(q) + '</b>」は名簿にいません。<br>'
        + '<button class="mini" style="margin-top:6px;" onclick="addSpotFromPicker()">'
        + '＋ 臨時スタッフとして名簿に追加して、この案件に入れる</button>'
        + '<div style="margin-top:4px; color:#8a7a6b;">ログインは付きません。'
        + '出勤数・稼働状況には、ふつうのスタッフと同じように数えます。</div></div>'
      : '';
  }

  // チェックした人をまとめて入れる（入れ方は今までと同じ addRosterMember）。
  function addPicked(){
    const caseId = PICK.caseId;
    const ids = Array.from(PICK.checked);
    const role = PICK.role || '';
    let memoId = memoSlotIdOf(PICK.slot);
    closePicker();
    // 書いた枠は1つなので、引き継ぐのは最初の1人だけ。
    ids.forEach(id => { try { addRosterMember(caseId, id, role, memoId); memoId = null; } catch (e) { console.error(e); } });
  }

  // 名簿にいない方を臨時スタッフとして追加し、そのままこの案件に入れる。
  function addSpotFromPicker(){
    const name = PICK.q.trim();
    const caseId = PICK.caseId;
    if (!name || !caseId) return;
    if (!confirm('「' + name + '」さんを臨時スタッフとして名簿に追加し、この案件に入れます。\n\n'
      + '・ログインは付きません（メール・パスワードなし）\n'
      + '・出勤数や稼働状況には、ふつうのスタッフと同じように数えます\n\nよろしいですか？')) return;
    fetch('/people/spot', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': window.ECS_CSRF },
      // いま見ている拠点の人として追加する（空のときは自分の拠点になる）。
      body: JSON.stringify({ name: name, office: window.ECS_OFFICE_SCOPE || '' })
    })
      .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
      .then(r => {
        if (!r.ok || !r.data.ok) {
          alert(r.data && r.data.message ? r.data.message : '臨時スタッフの追加に失敗しました。');
          return;
        }
        // 画面が持っている名簿にも足す（開き直さなくても使えるように）。
        window.ECS_ROSTER = (window.ECS_ROSTER || []).concat([
          { id: r.data.id, name: name, role: 'staff', lv: '-', lvLabel: '臨時', pos: {} }
        ]);
        closePicker();
        addRosterMember(caseId, r.data.id);
      })
      .catch(() => alert('通信エラーで臨時スタッフを追加できませんでした。'));
  }
  // プルダウンで選んだ人をこの案件のメンバーに追加（かぶり・月上限のチェックは addCandidate と同じ）
  // slotRole＝必要ポジションの空き枠から入れたときの役割（2026-11-12）。あれば、その人のいつもの役割ではなくこの役割で入れる。
  // 一覧を開いた行が「アサイン表で書いた枠」（slotKey＝'m'+ID）なら、その枠のID。ほかは null。
  function memoSlotIdOf(slotKey){
    return (typeof slotKey === 'string' && /^m\d+$/.test(slotKey)) ? parseInt(slotKey.slice(1), 10) : null;
  }
  // memoId＝アサイン表で書いた枠から入れたときの枠ID（2026-12-03）。備考などはサーバーが人に引き継いで枠を消す。
  function addRosterMember(caseId, id, slotRole, memoId, dirChecked){
    if (!id) return;
    const c = cases.find(x => x.id === caseId);
    if (!c) return;
    const pp = (window.ECS_ROSTER || []).find(x => x.id === id);
    if (!pp) return;
    if (c.assigned.some(m => m.name === pp.name)) { alert(pp.name + ' さんはすでにこの案件のメンバーに入っています。'); return; }
    // ⚠ Dで入れるとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。キャンセルなら入れない。
    //   正本＝App\Support\DirectorExperience。
    if (slotRole === 'D' && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(id, caseId).then(ok => { if (ok) addRosterMember(caseId, id, slotRole, memoId, true); });
      return;
    }
    if (takenSameDay(c).has(pp.name)) {
      if (!confirm(pp.name + ' さんは同じ日の別の案件にすでに割り当てられています。\nそれでも追加しますか？（かぶりは赤文字で表示されます）')) return;
    }
    const mc = monthCountOf(pp.name);
    if (mc >= MONTH_CAP) {
      if (!confirm(pp.name + ' さんは今月のアサインがすでに上限の ' + MONTH_CAP + '件 に達しています（現在 ' + mc + '件）。\n過重労働防止のための上限を超えます。それでも追加しますか？')) return;
    }
    const isEmp = pp.role === 'employee';
    // 役割は「コード」で持つ（保存に必要）。表示ラベルは ECS_ROLE_OPTIONS から引く。
    // 書いた枠から入れたとき：その枠を画面からすぐ消し、中身（担当・巡回・備考）を見た目にも引き継ぐ。
    let memo = null;
    if (memoId && Array.isArray(c.memoSlots)) {
      const k = c.memoSlots.findIndex(s => s.id === memoId);
      if (k >= 0) { memo = c.memoSlots[k]; c.memoSlots.splice(k, 1); }
    }
    // ⚠ 役割が付くのは、役割の決まった枠から入れたときだけ。ふつうの追加は「未定」（2026-12-25 小沼さん・FBシート No.36）。
    const roleCode = slotRole || '';
    // 空き枠から入れたときは、その枠をすぐ1つ消す（見た目だけ。保存のあとサーバーから取り直す）。
    if (slotRole && !memo && Array.isArray(c.autoSlots)) {
      const k = c.autoSlots.indexOf(slotRole);
      if (k >= 0) c.autoSlots.splice(k, 1);
    }
    const posLabel = roleCode === '' ? '未定' : ((window.ECS_ROLE_OPTIONS || {})[roleCode] || roleCode);
    // id・roleCode・status を持たせる＝追加直後から担当/巡回を編集・保存できる（id が無いと入力欄が出ない）。
    const m = { id: pp.id, name: pp.name, lv: (isEmp ? '-' : (pp.lv || '-')), pos: posLabel, roleCode: roleCode, roleCode2: '',
      note: memo ? (memo.note || '') : '', patrol: memo ? (memo.patrol ?? null) : null, remark: memo ? (memo.remark || '') : '',
      status: '仮', type: (isEmp ? 'emp' : 'staff') };
    c.assigned.push(m);
    // 追加した時点で assignments に「仮」で保存する（見本ではなく本物のアサインにする）。
    const body = { project_id: caseId, staff_id: pp.id, action: 'assign', role: roleCode, status: '仮' };
    if (memo) body.slot_id = memo.id;   // サーバーが枠の中身を引き継いで枠を消す
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(r => r.json())
      .then(res => {
        if (!(res && res.ok)) { alert('メンバー追加の保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); if (memo) refreshAutoSlots(caseId); return; }
        noticeHelpRecorded(res);
        if (memo) refreshAutoSlots(caseId);   // 枠が消えたので空き枠を取り直す
      })
      .catch(() => { alert('通信エラーでメンバー追加を保存できませんでした。'); });
    render();
  }

  // リストの高さを全カードまとめて切替（たたむ／標準／ぜんぶ表示）
  function setListHeight(v){
    const b = document.getElementById('boardBody');
    b.classList.remove('lh-compact', 'lh-normal', 'lh-all');
    b.classList.add('lh-' + v);
    // 押したボタンを目立たせる
    document.querySelectorAll('.lh-btn').forEach(btn => btn.classList.toggle('active', btn.dataset.h === v));
  }

  // 顧客名に「様」を付けて見せる（2026-11-16 小沼さん「日別ボードの顧客名は様をつけてほしい」）。
  // ⚠ 保存している名前は変えない（敬称は保存しない決まり＝正本 ClientName）。ここは見せ方だけ。
  // すでに「様」「御中」が入っている名前（「A様（B様）」など・古いデータ）はそのまま＝「様様」にしない。
  // 「顧客名なし」「未定」「？？」のように会社名ではないものにも付けない。
  function clientSama(name){
    const s = String(name == null ? '' : name).trim();
    if (!s) return '';
    if (/様|御中|さま$|サマ$/.test(s)) return s;
    if (/^(顧客名なし|未定|不明|なし|[?？\s]+)$/.test(s)) return s;
    return s + '様';
  }
  // 文字列をHTMLに安全に埋め込む（備考・担当メモにタグ文字が入っても崩れないように）
  function escHtml(s){
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  // title="..." のような属性の中に入れる用。escHtml が引用符まで逃がしているので中身は同じ。
  // ⚠ 名前を分けているのは、呼ぶ側で「ここは属性の中だ」と分かるようにするため
  //   （ピックアップ・エントリー一覧・社員名簿も同じ2本立て）。
  // ⚠ 2026-09-28、この1本が**この画面にだけ無かった**ため、派遣依頼のある案件のカードを
  //   作るところで画面が止まり、**その案件から後ろの案件が全部消えていた**（baba報告）。
  //   見張り＝tests/Feature/ViewJsEscHelpersTest.php（呼んでいるのに定義が無い画面があると落ちる）。
  function escAttr(s){ return escHtml(s); }

  // 案件カードのタイトル部分のHTML。タイトルは1行省略（長い分は「…」・ホバーで全文）。
  // コンテンツ未登録の案件は先頭に小さな「⚠」の印を付け（乗せると説明が出る・2026-11-16 から記号だけ）、案件名で仮表示する。
  // 確度（Aヨミ/Bヨミ/Cヨミ）の印。⚠ 印も色も案件一覧と同じにそろえる（画面ごとに変えない）。
  //   「確定」は数が多いので印を出さない＝印が付いている＝まだ確定していない、と読める。
  const yomiMark = { 'Aヨミ':{ t:'A', c:'a' }, 'Bヨミ':{ t:'B', c:'b' }, 'Cヨミ':{ t:'C', c:'c' } };
  function yomiHtml(c){
    const y = yomiMark[c.yomi];
    if (!y) return '';
    return `<span class="ymk ${y.c}" title="確度：${escAttr(c.yomi)}（まだ確定していない案件です）">${y.t}</span>`;
  }
  // 日付が変わった案件の印（7日間）。旧→新を出す。画面の判定は正本（AppSupportDateChange）の答えをそのまま使う。
  function dateChangeHtml(c){
    const d = c.dateChange;
    if (!d) return '';
    return `<span class="dchg" title="日付が変わりました（${escAttr(d.from)} → ${escAttr(d.to)}）。変わってから7日間の表示です">📅 ${escHtml(d.from)}→${escHtml(d.to)}</span>`;
  }

  // リピート案件の「前回」の札（2026-10-26 baba要望）。押すと前回アサインされた人が出る。
  // ⚠ 名前は社員・管理者の画面だけ（この画面）。前回が無いリピートは札を出さない。
  function repeatPrevHtml(c){
    const r = c.repeatPrev;
    if (!r) return '';
    // カーソルを乗せると、前回のD・MCが読める（押すと、これまでのぶんも出る）。
    const h0 = (r.roleHistory || [])[0];
    const tip = h0 ? '前回のD：' + roleNames(h0.D) + '／MC：' + roleNames(h0.MC) + '（押すと、これまでのD・MCも出ます）' : 'リピート：前回の案件を見る';
    return `<span class="ctag repeat" title="${escHtml(tip)}" onclick="event.stopPropagation(); showRepeatPrev('${c.id}')" style="cursor:pointer;">🔁 ${r.count ? r.count + '回目・' : ''}前回 ${escHtml(r.date)}</span>`;
  }
  // 前回も入った人の印（2026-11-16 小沼さん）。メンバーの行と候補の行の名前の横に出す。
  // ⚠ 前回かどうかはサーバーが決める（正本＝App\Support\RepeatHistory）。ここは照らし合わせるだけ。
  function wasPrev(c, p){
    const r = c && c.repeatPrev;
    if (!r || !p) return false;
    if (p.id && (r.staffIds || []).indexOf(String(p.id)) >= 0) return true;
    return !p.id && !!p.name && (r.staffNames || []).indexOf(p.name) >= 0;
  }
  // このお客様の案件に過去何回入ったか（前回に入っていない人も数える・2026-11-25 小沼さん）。
  // ⚠ 回数はサーバーが数える（正本＝App\Support\RepeatHistory・月で数える）。
  function pastCount(c, p){
    const r = c && c.repeatPrev;
    if (!r || !p) return 0;
    if (p.id) return (r.staffCounts || {})[String(p.id)] || 0;
    return p.name ? ((r.nameCounts || {})[p.name] || 0) : 0;
  }
  // 人ごとの印：前回も入った人＝「🔁前回」（2回以上なら回数も）／前回は入っていないが前に入った人＝「🔁過去○回」。
  function prevMarkHtml(c, p){
    const n = pastCount(c, p);
    if (wasPrev(c, p)) {
      return `<span class="prev-mark" title="前回（${escHtml(c.repeatPrev.date)}）もこのお客様の案件に入りました。これまでに${n || 1}回">🔁前回${n > 1 ? '・計' + n + '回' : ''}</span>`;
    }
    if (n > 0) {
      return `<span class="prev-mark past" title="前回（${escHtml(c.repeatPrev.date)}）は入っていませんが、このお客様の案件にこれまで${n}回入りました">🔁過去${n}回</span>`;
    }
    return '';
  }
  function showRepeatPrev(id){
    const c = (window.ECS_BOARD_CASES || []).find(x => x.id === id);
    const r = c && c.repeatPrev;
    if (!r) return;
    const who = (r.staffNames || []).length ? r.staffNames.join('、') : '（記録なし）';
    // これまでに入ったことがある人（回数の多い順）。
    const nc = r.nameCounts || {};
    const ever = Object.keys(nc).sort((a, b) => nc[b] - nc[a]).map(n => n + '（' + nc[n] + '回）');
    // だれがD・MCだったか（2026-11-25 小沼さん）。先頭が前回、2件目からは「これまで」。
    const hist = r.roleHistory || [];
    const h0 = hist[0];
    const older = hist.slice(1).map(h => h.date + '　D：' + roleNames(h.D) + '　MC：' + roleNames(h.MC));
    alert('🔁 リピート：今回で' + (r.count || '?') + '回目\n前回の案件：' + r.date + '「' + r.name + '」'
      + (h0 ? '\n前回のD：' + roleNames(h0.D) + '\n前回のMC：' + roleNames(h0.MC) : '')
      + '\n前回アサインされた人：\n' + who
      + (older.length ? '\n\nその前のD・MC：\n' + older.join('\n') : '')
      + (ever.length ? '\n\nこれまでに入ったことがある人：\n' + ever.join('、') : ''));
  }
  function roleNames(list){ return (list || []).length ? list.join('、') : '（記録なし）'; }

  // 実施形態のバッジ（2026-09-01 baba要望）。現地かオンラインかで声を掛ける人が変わるため、
  // アサインを詰めるこの画面にも出す。
  // ⚠ ここで実施形態を判定しない。色の振り分けはサーバーが済ませて fmtCls で渡している
  //   （正本＝App\Support\ProjectFormats::badgeCode）。画面ごとに書くと必ず食い違う。
  // ⚠ 未設定の案件には何も出さない（「リアル」と決めつけない）。
  // お客様（参加者）の人数とチーム数（2026-09-07 baba要望）。
  // ⚠ スタッフの運営人数（need）とは**別のもの**。取り違えないよう「お客様」と書く。
  // ⚠ 空欄＝未定。0名と未定は意味が違うので、空欄のときは「未定」と出す
  //   （何も出さないと「入れ忘れ」なのか「0名」なのか分からない）。
  function guestTeamHtml(c){
    const parts = [];
    const guest = (c.guest === null || c.guest === undefined) ? null : c.guest;
    const type  = (c.guestType || '').trim();
    // 「募集」＝まだ集めている途中の見込み人数。確定と区別が付かないと当日の規模を読み違える。
    parts.push('<span><span class="ic">👥</span> お客様 '
      + (guest === null ? '未定' : (guest + '名'))
      + (type === '募集' ? '<b style="color:#b45309;">（募集中）</b>' : '') + '</span>');
    if (c.teams !== null && c.teams !== undefined) {
      parts.push('<span><span class="ic">🚩</span> ' + c.teams + 'チーム'
        + (c.teamsTbd ? '<b style="color:#b45309;">（仮）</b>' : '') + '</span>');
    } else {
      parts.push('<span><span class="ic">🚩</span> チーム数 未定</span>');
    }
    return parts.join('');
  }

  // 拠点間の関わりの札（例：「名古屋からヘルプ」）。2026-09-18 baba要望。
  // ⚠ 案件は複製しない作りなので、札が無いと自拠点の案件と見分けが付かない。
  // ⚠ 文言はサーバー（App\Support\ShareTags）が作る。ここで文字をつなげない。
  function shareTagsHtml(c){
    return (c.shareTags || []).map(function (t) {
      const cls = (t.kind === '巻き取り') ? ' takeover' : '';
      return `<span class="ctag share${cls}" title="拠点間の関わり">${escHtml(t.label)}</span>`;
    }).join('');
  }

  // 案件規模の札。⚠ 出すのは**大型だけ**（2026-09-18 baba要望）。
  //   小型・中型はふつうなので札にすると埋もれる。判定は scaleOf（サーバーと同じ決まり）。
  function scaleBadgeHtml(c){
    return scaleOf(c) === '大型' ? '<span class="ctag big" title="案件規模">大型</span>' : '';
  }

  function fmtBadgeHtml(c){
    const text = (c.format || '').trim();
    if (!text) return '';
    return `<span class="fbadge ${c.fmtCls || 'fmt-etc'}" title="実施形態">${escHtml(text)}</span>`;
  }

  // 案件の詳細（登録・編集画面）へ行くボタン（2026-09-01 baba要望）。
  // ⚠ 案件名を押しても同じところへ行けるが、**リンクだと気づけない**というご意見。
  //   他のボタンと同じ並びに置いて、押せることが分かるようにする。
  // ⚠ 見本データのときは出さない（開いても中身が無い案件のため）。
  function detailBtnHtml(c){
    if (!USING_DB) return '';
    return `<a class="open-btn" href="/project-form?project=${encodeURIComponent(c.id)}"`
      + ` title="この案件の詳細（登録・編集画面）を開きます。時間・会場・運営人数・備考などはそこで直せます。">📄 案件の詳細 →</a>`;
  }

  // 連日イベント・リハ日つきの札（2026-10-16 baba要望＝日別ボードでも複数日程だと分かるように）。
  // 例：「🗓 連日 1日目／本番2日＋リハ日」「🗓 前日設営／本番1日＋前日設営」。マウスを乗せると全部の日が出る。
  // ⚠ 日の一覧の正本＝サーバーの groupDays（ProjectSeries::daysFor）。ここで数え直さない。
  function groupBadgeHtml(c){
    const days = c.groupDays;
    if (!days || days.length < 2) return '';
    const isMain = g => (g.type || '本番') === '本番';
    const mains = days.filter(isMain).length;
    let n = 0, me = '';
    const list = days.map(g => {
      if (isMain(g)) n++;
      const label = isMain(g) ? (mains > 1 ? n + '日目' : '本番') : g.type;
      if (g.id === c.id) me = label;
      return label + ' ' + g.md;
    });
    const subs = Array.from(new Set(days.filter(g => !isMain(g)).map(g => g.type)));
    const text = '🗓 ' + (mains > 1 ? '連日 ' : '') + me + '／本番' + mains + '日' + (subs.length ? '＋' + subs.join('・') : '');
    return `<span class="grp-badge" title="同じイベントの日：${escAttr(list.join('・'))}">${escAttr(text)}</span>`;
  }

  // 案件名（コンテンツ）のブロック。
  // ⚠ 実施形態（リアル／ロング／オンライン）と札（前泊・前日設営など）は
  //   **コンテンツ名の横**に出す（2026-09-18 baba要望）。カードの下のほうに離して置くと、
  //   横に並んだカードを目で追うときに見落とすため。
  function titleBlockHtml(c, extraHtml){
    const name = escAttr(c.name || '');   // HTMLに入れるだけに使う（title の中と、見える文字の両方）
    // 印は「⚠」だけ（2026-11-16 小沼さん：「⚠未登録」だと「なにが未登録？」＝アサインのことに読める。
    //   「コンテンツ未登録」と書くと札が長くてぶかっこう → 記号だけにして、説明は乗せたときに出す）。
    const badge = c.contentMissing ? '<span class="cc-nocontent" title="コンテンツ未登録：この案件はコンテンツ（マスタ）につながっていません。案件名で仮に表示しています。案件名を押して、コンテンツを選ぶと消えます。（アサインとは関係ありません）">⚠</span> ' : '';
    // 案件名を押したら案件の詳細（編集画面）へ。アサインしながら中身を確認できる（2026-08-21 baba）。
    const inner = USING_DB
      ? `<a href="/project-form?project=${encodeURIComponent(c.id)}" title="案件の詳細・編集を開く">${badge}${name}</a>`
      : `${badge}${name}`;
    return `<div class="cc-name" title="${name}"><span class="nm">${inner}</span>${yomiHtml(c)}${dateChangeHtml(c)}${repeatPrevHtml(c)}${extraHtml || ''}</div>`;
  }

  // メンバーのポジション欄。手動編集中でスタッフIDがあればプルダウン（選ぶとDB保存）、それ以外は表示のみ。
  function posCellHtml(c, m){
    const label = escHtml(m.pos || '—');
    if (!editing.has(c.id) || !m.id) return `<span class="m-pos">${label}</span>`;
    const opts = window.ECS_ROLE_OPTIONS || {};
    // 役割が未設定のときは「未定」を選んだ状態にする（FCに見せない＝決めたと勘違いするため・2026-12-25）。
    const current = m.roleCode || '';
    let html = current === '' ? '<option value="" selected>未定</option>' : '';
    let found = false;
    for (const code in opts){
      const sel = code === current ? ' selected' : '';
      if (code === current) found = true;
      html += `<option value="${escAttr(code)}"${sel}>${escHtml(opts[code])}</option>`;
    }
    // 今のコードが選択肢に無い場合（旧コード等）は、消えないよう先頭に足して選択済みにする
    if (!found && current) html = `<option value="${escAttr(current)}" selected>${opts[current] ? escHtml(opts[current]) : label}</option>` + html;
    return `<select class="m-pos-sel" title="ポジションを変更（選ぶと保存されます）" onchange="changeMemberPos('${c.id}','${m.id}', this.value)">${html}</select>`;
  }
  // メンバーの兼任（サブ役割）欄。1人が2役こなす場合に選ぶ。手動編集中で id があればプルダウン、それ以外はバッジ表示。
  function role2CellHtml(c, m){
    const opts = window.ECS_ROLE_OPTIONS || {};
    if (!editing.has(c.id) || !m.id){
      return (m.roleCode2) ? `<span class="m-kenin" title="兼任">兼${escHtml(opts[m.roleCode2] || m.roleCode2)}</span>` : '';
    }
    const cur = m.roleCode2 || '';
    let html = `<option value="">＋兼任なし</option>`;
    for (const code in opts){
      html += `<option value="${escAttr(code)}"${code === cur ? ' selected' : ''}>兼${escHtml(opts[code])}</option>`;
    }
    return `<select class="m-pos-sel m-kenin-sel" title="兼任（サブ役割）＝1人で2役こなす場合に選ぶ（選ぶと保存されます）" onchange="changeMemberRole2('${c.id}','${m.id}', this.value)">${html}</select>`;
  }

  // メンバーの担当メモ欄。手動編集中でスタッフIDがあれば入力（datalistで候補）、それ以外は表示のみ。
  function noteCellHtml(c, m){
    if (!editing.has(c.id) || !m.id) {
      return (m.note && String(m.note).trim()) ? `<span class="m-note" title="担当メモ">· ${escHtml(m.note)}</span>` : '';
    }
    const v = m.note ? escHtml(m.note) : '';
    return `<input class="m-note-inp" list="ecsNoteList" placeholder="担当" value="${v}" title="担当メモ（軍師・サポ等。入力すると保存されます）" onchange="changeMemberNote('${c.id}','${m.id}', this.value)">`;
  }
  // メンバーの巡回数欄。手動編集中でスタッフIDがあれば数値入力、それ以外は数値があれば表示。
  function patrolCellHtml(c, m){
    if (!editing.has(c.id) || !m.id) {
      return (m.patrol != null && m.patrol !== '') ? `<span class="m-patrol" title="巡回数">巡回${escHtml(m.patrol)}</span>` : '';
    }
    const v = (m.patrol != null && m.patrol !== '') ? escAttr(m.patrol) : '';
    return `<input class="m-patrol-inp" type="number" min="0" placeholder="巡回" value="${v}" title="巡回数（入力すると保存されます）" onchange="changeMemberPatrol('${c.id}','${m.id}', this.value)">`;
  }
  // メンバーの備考（一言）欄。手動編集中でスタッフIDがあれば入力、それ以外は一言があれば表示。
  function remarkCellHtml(c, m){
    if (!editing.has(c.id) || !m.id) {
      return (m.remark && String(m.remark).trim()) ? `<span class="m-remark" title="備考：${escHtml(m.remark)}">✎ ${escHtml(m.remark)}</span>` : '';
    }
    const v = m.remark ? escHtml(m.remark) : '';
    return `<input class="m-remark-inp" placeholder="一言" value="${v}" title="備考（一言・入力すると保存されます）" onchange="changeMemberRemark('${c.id}','${m.id}', this.value)">`;
  }

  // メンバーの「仮／確定」。押すと入れ替わる（2026-08-21 baba要望）。
  // なぜ要るか＝スタッフの画面に出るのは「確定」の人だけ。追加でアサインした人は「仮」で入るので、
  // ここで確定にしないと本人に見えない。これまで日別ボードには仮か確定かの表示すら無かった。
  function statusCellHtml(c, m){
    const st = m.status || '確定';
    // 見本データ・スタッフIDが無い行（派遣など）は押せないので、仮のときだけ印を出す。
    if (!USING_DB || !m.id) return st === '仮' ? '<span class="m-st kari">仮</span>' : '';
    const next = st === '仮' ? '確定' : '仮';
    const cls  = st === '仮' ? 'kari' : 'fix';
    const tip  = st === '仮'
      ? 'いまは仮＝スタッフに見えません。押すと確定になります。'
      : '確定です（公開済みならスタッフに見えています）。押すと仮に戻します。';
    return `<span class="m-st ${cls}" title="${tip}" onclick="changeMemberStatus('${c.id}','${m.id}','${next}')">${escHtml(st)}</span>`;
  }
  function changeMemberStatus(caseId, staffId, next){
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    if (!c || !m) return;
    // 確定 → 仮 は「公開済みならスタッフの画面から消える」＝重い操作なので確認を挟む。
    if (next === '仮' && !confirm(m.name + ' さんを「仮」に戻します。\n公開済みの案件では、スタッフの画面から消えます。\nよろしいですか？')) return;
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', status: next })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){ m.status = res.status || next; render(); }
        else { alert('保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); }
      })
      .catch(() => alert('通信エラーで保存できませんでした。'));
  }

  // ポジション変更を assignments に保存（エントリー一覧と同じ quickToggle を再利用）。状態(仮/確定)は維持する。
  function changeMemberPos(caseId, staffId, roleCode, dirChecked){
    // ⚠ Dに変えるとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。
    //   キャンセルなら保存せず、描き直して元のポジションに戻す。
    if (roleCode === 'D' && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(staffId, caseId).then(ok => { if (ok) changeMemberPos(caseId, staffId, roleCode, true); else render(); });
      return;
    }
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    const status = (m && m.status) ? m.status : '確定';
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', role: roleCode, status: status })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){
          if (m){ m.roleCode = roleCode; m.pos = (window.ECS_ROLE_OPTIONS || {})[roleCode] || roleCode; }
          refreshAutoSlots(caseId);   // ポジションを変えると、空き枠の数も変わる
        } else {
          alert('ポジションの保存に失敗しました。' + (res && res.message ? '\n' + res.message : ''));
          render();
        }
      })
      .catch(() => { alert('通信エラーでポジションを保存できませんでした。'); render(); });
  }

  // 兼任（サブ役割）を assignments に保存。空欄なら解除（null）。状態は維持。
  function changeMemberRole2(caseId, staffId, roleCode2, dirChecked){
    // ⚠ 兼任をDにするときも同じく確かめる（2026-12-15）。キャンセルなら描き直して元に戻す。
    if (roleCode2 === 'D' && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(staffId, caseId).then(ok => { if (ok) changeMemberRole2(caseId, staffId, roleCode2, true); else render(); });
      return;
    }
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    const status = (m && m.status) ? m.status : '確定';
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', role2: roleCode2, status: status })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){ if (m) m.roleCode2 = roleCode2; }
        else { alert('兼任の保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); render(); }
      })
      .catch(() => { alert('通信エラーで兼任を保存できませんでした。'); render(); });
  }

  // 担当メモ（軍師・サポ等）を assignments に保存。役割変更(changeMemberPos)と同じ quickToggle を使う。状態は維持。
  function changeMemberNote(caseId, staffId, note){
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    const status = (m && m.status) ? m.status : '確定';
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', note: note, status: status })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){ if (m) m.note = note; }
        else { alert('担当メモの保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); render(); }
      })
      .catch(() => { alert('通信エラーで担当メモを保存できませんでした。'); render(); });
  }

  // 巡回数を assignments に保存。空欄なら null（未設定）として送る。状態は維持。
  function changeMemberPatrol(caseId, staffId, patrol){
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    const status = (m && m.status) ? m.status : '確定';
    const val = (patrol === '' || patrol == null) ? null : Number(patrol);
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', patrol: val, status: status })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){ if (m) m.patrol = val; }
        else { alert('巡回数の保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); render(); }
      })
      .catch(() => { alert('通信エラーで巡回数を保存できませんでした。'); render(); });
  }

  // 備考（一言）を assignments に保存。他と同じ quickToggle を使う。状態は維持。
  function changeMemberRemark(caseId, staffId, remark){
    const c = cases.find(z => z.id === caseId);
    const m = c && c.assigned.find(x => x.id === staffId);
    const status = (m && m.status) ? m.status : '確定';
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: caseId, staff_id: staffId, action: 'assign', remark: remark, status: status })
    })
      .then(r => r.json())
      .then(res => {
        if (res && res.ok){ if (m) m.remark = remark; }
        else { alert('備考の保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); render(); }
      })
      .catch(() => { alert('通信エラーで備考を保存できませんでした。'); render(); });
  }

  // 希望者一覧を別ウィンドウで開く
  function openWishlist(){
    const w = window.open('/assign-wishlist', 'ecs_wishlist', 'width=880,height=700');
    if (!w) { alert('ポップアップがブロックされたようです。ブラウザのポップアップ許可を確認してください。'); return; }
    w.focus();
  }

  // ===== 日付ユーティリティ =====
  const DOW = ['日','月','火','水','木','金','土'];
  // 表示の基準日（先頭の日）。?from で来た日。無ければ今日。off はこの日からの日数。
  function boardAnchorDate(){
    const s = window.ECS_BOARD_ANCHOR;
    if (s && /^\d{4}-\d{2}-\d{2}$/.test(s)) {
      const p = s.split('-').map(Number);
      return new Date(p[0], p[1]-1, p[2]);
    }
    return new Date();
  }
  function addDays(n){ const x = boardAnchorDate(); x.setHours(0,0,0,0); x.setDate(x.getDate()+n); return x; }
  function ymd(d){ const m = String(d.getMonth()+1).padStart(2,'0'), day = String(d.getDate()).padStart(2,'0'); return d.getFullYear()+'-'+m+'-'+day; }

  // 基準日を変えてボードを開き直す（空文字＝今日に戻る）。focus 等の他パラメータは引き継がない。
  // ⚠ 「表示する拠点」だけは引き継ぐ（2026-09-10）。落とすと、日付を動かしただけで
  //    選んでいた拠点が自分の拠点に戻ってしまう。
  function jumpToDate(v){
    const office = new URLSearchParams(location.search).get('office');
    const q = [];
    if (v && /^\d{4}-\d{2}-\d{2}$/.test(v)) { q.push('from=' + encodeURIComponent(v)); }
    if (office) { q.push('office=' + encodeURIComponent(office)); }
    location.href = q.length ? ('/assign?' + q.join('&')) : '/assign';
  }
  // 今の基準日から n 日ずらして開き直す（◀▶ボタン用）。
  function shiftAnchor(n){
    const d = boardAnchorDate(); d.setHours(0,0,0,0); d.setDate(d.getDate()+n);
    jumpToDate(ymd(d));
  }

  const stateLabel = { todo:'未着手', adj:'調整中', fix:'確定', pub:'公開済' };

  const body  = document.getElementById('boardBody');
  const empty = document.getElementById('boardEmpty');

  // 描き直しても画面の位置を動かさない（2026-12-17 小沼さん「入力したら画面がぐわんぐわん」）。
  // ⚠ 下の renderBoard は一度ボードを空にしてから作り直す＝その一瞬ページが短くなり、スクロールが上へ引っぱられていた。
  //   空にする前の高さを「最低の高さ」として残し、描き終わったら元の位置へ戻す。
  //   共通の部品 ecsKeepScroll（layouts/app）。
  function render(){ return window.ecsKeepScroll(renderBoard, body); }
  function renderBoard(){
    const sf   = document.getElementById('stateFilter').value;
    const mine = document.getElementById('mineOnly').checked;

    // 絞り込み
    const list = cases.filter(c => {
      if (mine && !c.mine) return false;
      if (!sf) return true;
      // ⚠ 「募集中か」と「案件の進み具合」は別々に見る。
      //   前は1つの状態にまとめていたので、公開ずみの案件は「確定のみ」で絞っても出てこなかった。
      const pubOn = (c.pubOn !== undefined) ? !!c.pubOn : (c.state === 'pub');
      if (sf === 'short') return isShortRecruiting(c);   // 公開ずみ・募集中・あと◯名あり・今日以降（2026-09-30）
      if (sf === 'pub')   return pubOn;
      if (sf === 'unpub') return !pubOn;
      return (c.stat || c.state) === sf;
    });

    // キャンセルになった案件（2026-10-21）。絞り込みをしていないときだけ、その日の欄の下に出す。
    // ⚠ 絞り込み中に出すと「確定のみ」なのに中止の案件が並んでしまうため。
    const cancelled = (!sf && !mine) ? (window.ECS_BOARD_CANCELLED || []) : [];

    // 開催日（off）ごとにまとめる。キャンセル案件しかない日も欄を作る（その日に何があったか分かるように）。
    const offs = [...new Set(list.map(c => c.off).concat(cancelled.map(c => c.off)))].sort((a,b) => a - b);

    body.innerHTML = '';
    empty.style.display = offs.length === 0 ? '' : 'none';

    offs.forEach(off => {
      // 同じ日の中は集合時間の早い順（未定は最後・同じなら案件ID順）（2026-11-02 小沼さん）。
      const dayCases = list.filter(c => c.off === off)
        .sort((a, b) => (boardMeetMin(a) - boardMeetMin(b)) || String(a.id).localeCompare(String(b.id)));
      const date = addDays(off);
      const dy   = date.getDay();
      const dowC = dy === 0 ? 'sun' : (dy === 6 ? 'sat' : '');

      // その日に複数案件でかぶっている人（＝ほんとうの重複）。ヘッダーの注意にも使う。
      const nameCount = {};
      dayCases.forEach(dc => dc.assigned.forEach(m => { nameCount[m.name] = (nameCount[m.name] || 0) + 1; }));
      const dupNames = new Set(Object.keys(nameCount).filter(n => nameCount[n] >= 2));

      // その日の数字（2026-08-21 baba指摘で作り直し）。
      //  ・必要   ＝その日の全案件の運営人数の合計（Dも含む）
      //  ・割当済 ＝その日の全案件に入っている人の合計
      //  ・あと   ＝必要−割当済（マイナスなら「超過」）
      //  ・候補   ＝稼働希望〇＋その日の案件へのエントリー（すでに入っている人は除く）
      // 以前は「稼働可−割当済」を『残り』と出していたため、希望カレンダーが空の日は
      // 必ず「残り −1名／稼働可を超過（重複の可能性）」と出て、意味が分からなかった。
      // ⚠ 「🔒 この人数で足りている」で締めた案件は、いま入っている人数を「必要」として数える
      //   （2026-09-01 baba指摘）。運営人数のまま数えると、もう足さなくてよいのに
      //   その日の「あと◯名」が減らず、まだ人が要るように見えてしまう。
      //   運営人数（セールスが書いた予定）そのものは変えていない。
      const needOf = (c) => (bPubOn(c) && !bRecruit(c)) ? filledOf(c) : (c.need || 0);
      const needTotal = dayCases.reduce((s,c) => s + needOf(c), 0);
      const assigned  = dayCases.reduce((s,c) => s + filledOf(c), 0);
      const remain    = needTotal - assigned;
      const assignedNames = new Set();
      dayCases.forEach(dc => dc.assigned.forEach(m => assignedNames.add(m.name)));
      const candNames = new Set();
      if (ECS_BOARD) {
        dayPeople(off, dayCases).forEach(p => { if (!assignedNames.has(p.name)) candNames.add(p.name); });
      }
      const cand = ECS_BOARD ? candNames.size : (dayAvail[off] || 0);

      const block = document.createElement('div');
      block.className = 'day-block';

      const warnHtml = dupNames.size > 0
        ? `<span class="d-warn">⚠ 同じ人が2件以上に入っています（${escHtml(Array.from(dupNames).join('・'))}）</span>`
        : '';

      block.innerHTML = `
        <div class="day-head">
          <span class="d-date">${date.getMonth()+1}/${date.getDate()}<span class="${dowC}">（${DOW[dy]}）</span></span>
          <span class="d-pool">
            <span>必要 <b>${needTotal}</b>名</span>
            <span>割当済 <b>${assigned}</b>名</span>
            <span class="remain ${remain > 0 ? 'bad' : 'ok'}">${remain >= 0 ? 'あと' : '超過'} <b>${Math.abs(remain)}</b>名</span>
            <span title="稼働希望で〇を出した人＋この日の案件にエントリーした人（すでに入っている人は除く）">候補 <b>${cand}</b>名</span>
          </span>
          ${dayBulkHtml(off, dayCases)}
          ${warnHtml}
        </div>
        <div class="case-row" id="row-${off}"></div>`;
      body.appendChild(block);

      const amap = assignmentMap();   // 名前→出ている案件id（メンバーに「他にどこに出ているか」を出す）
      const row = block.querySelector('.case-row');
      // ⚠ 1枚ずつ囲む（2026-09-28）。囲む前は、カード1枚を作るところで止まると
      //   **その案件から後ろの案件が全部消えて**いた（日別ボードで「案件一覧にはあるのに出ない」）。
      //   しかも画面には何も出ないので、消えたことに気づけなかった。
      //   失敗した案件だけ札を出して、残りは今までどおり並べる。
      dayCases.forEach(c => {
        try {
          row.appendChild(buildCard(c, dayCases, dupNames, amap));
        } catch (e) {
          console.error('案件カードを作れませんでした', c && c.id, e);
          row.appendChild(brokenCard(c, e));
        }
      });

      // その日のキャンセル案件（見るだけ・グレー）。⚠ ここで止まってもカードは描き終わっているので囲んでおく。
      try {
        const dayCancelled = cancelled.filter(c => c.off === off);
        if (dayCancelled.length) block.appendChild(cancelledStrip(dayCancelled));
      } catch (e) {
        console.error('キャンセル案件の欄を作れませんでした', off, e);
      }
    });
    renderBulkBar();
  }

  // キャンセルになった案件の欄（2026-10-21 baba「同じ日に出して」）。
  // 入っていた人は記録に残してある＝別の案件へお願いするときの参考に見るだけ。ボタンは出さない。
  function cancelledStrip(items){
    const el = document.createElement('div');
    el.className = 'day-cancelled';
    el.innerHTML = '<div class="dc-head">🚫 この日のキャンセル案件（見るだけ・人数には数えません）</div>'
      + items.map(c => '<div class="dc-row">'
        + `<a class="dc-name" href="/project-form?project=${encodeURIComponent(c.id)}" title="案件の詳細を開きます">${escHtml(c.name)}</a>`
        + (c.client ? `<span class="dc-client">${escHtml(clientSama(c.client))}</span>` : '')
        + `<span class="dc-mem">入っていた人：${c.members && c.members.length ? c.members.map(escHtml).join('、') : 'なし'}</span>`
        + '</div>').join('');
    return el;
  }

  // ===== 🗑 まとめて削除（2026-10-05 baba要望・一時的）=====
  // アサイン表の取込でIDがずれ、ダブった案件を片づけるためのもの。共通設定で出しているときだけ動く。
  // ⚠ 消す前に必ずサーバーへ「下見」（preview）を頼み、入っている人・エントリーの件数を見せて確認する。
  // ⚠ 消し方は案件一覧の1件削除と同じ（子案件・アサインも一緒に消える／エントリーは残る）。
  const BULK_SEL = new Set();
  function bulkDelBoxHtml(c){
    if (!window.ECS_BULK_DELETE) return '';
    return `<label class="bulk-del-chk" title="まとめて削除の対象にする"><input type="checkbox" ${BULK_SEL.has(c.id) ? 'checked' : ''}
              onchange="toggleBulkSel('${c.id}', this.checked)"> 🗑</label>`;
  }
  function toggleBulkSel(id, on){
    if (on) BULK_SEL.add(id); else BULK_SEL.delete(id);
    renderBulkBar();
  }
  function renderBulkBar(){
    const bar = document.getElementById('bulkDelBar');
    if (!bar || !window.ECS_BULK_DELETE) return;
    const n = BULK_SEL.size;
    bar.innerHTML = `<div class="bulk-del-bar">
        <b>🗑 まとめて削除</b>（一時的・Administratorだけ）：案件カードの左上の 🗑 にチェックを入れて選びます。
        <button type="button" class="bulk-del-btn" ${n ? '' : 'disabled'} onclick="doBulkDelete()">選んだ ${n} 件を削除…</button>
        ${n ? `<button type="button" class="btn sm" onclick="BULK_SEL.clear(); render();">選択を外す</button>` : ''}
      </div>`;
  }
  function doBulkDelete(){
    const ids = Array.from(BULK_SEL);
    if (!ids.length) return;
    const post = (body) => fetch('/projects/bulk-delete', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    }).then(r => r.json());

    post({ ids: ids, preview: true })
      .then(res => {
        if (!(res && res.ok)) { alert('確認できませんでした。' + (res && res.message ? '\n' + res.message : '')); return; }
        const rows = res.rows || [];
        if (!rows.length) { alert('消せる案件がありませんでした（他の拠点の案件は消せません）。'); return; }
        const lines = rows.map(r => '・' + (r.date || '日付なし') + ' ' + r.name
          + '（入っている人 ' + r.members + '名／エントリー ' + r.entries + '件'
          + (r.children ? '／予備日など ' + r.children + '件も一緒に消えます' : '') + '）');
        const withPeople = rows.filter(r => r.members > 0 || r.entries > 0).length;
        const msg = '次の ' + rows.length + ' 件を削除します。元に戻せません。\n\n' + lines.join('\n')
          + (withPeople ? '\n\n⚠ 人が入っている／エントリーがある案件が ' + withPeople + ' 件あります。残すほうの案件とまちがえていないか確かめてください。' : '')
          + (res.blocked ? '\n\n※ 他の拠点の案件 ' + res.blocked + ' 件は消しません。' : '')
          + '\n\n削除してよいですか？';
        if (!confirm(msg)) return;
        return post({ ids: rows.map(r => r.id) }).then(res2 => {
          if (!(res2 && res2.ok)) { alert('削除できませんでした。' + (res2 && res2.message ? '\n' + res2.message : '')); return; }
          alert(res2.deleted + ' 件を削除しました。' + (res2.children ? '（予備日など ' + res2.children + ' 件も）' : ''));
          location.reload();
        });
      })
      .catch(() => alert('通信エラーで削除できませんでした。画面を開き直して確かめてください。'));
  }

  /** カードを作れなかった案件の代わりに出す札。⚠ 黙って消さない（消えると誰も気づけない）。 */
  function brokenCard(c, e){
    const el = document.createElement('div');
    el.className = 'case-card broken';
    el.id = 'case-' + ((c && c.id) || 'unknown');
    el.innerHTML = `<div class="cc-head"><b>⚠ この案件は表示できませんでした</b></div>
      <div class="cc-broken-body">
        <div>${escHtml((c && c.name) || '（案件名不明）')}</div>
        <div class="cc-broken-id">案件ID：${escHtml((c && c.id) || '—')}</div>
        <div class="cc-broken-msg">${escHtml(String((e && e.message) || e || ''))}</div>
        <div class="cc-broken-help">案件一覧からは開けます。この文言を小沼さんに伝えてください。</div>
      </div>`;
    return el;
  }

  // ===== その日をまとめて確定・まとめて公開（2026-08-28 baba要望）=====
  // ⚠ 1件ずつ押すのが手間なので、日付の横から一括でできるようにする。
  //   ただし「まとめて」は取り返しがつきにくいので、必ず**件数と案件名を見せて確認**する。
  //   確定と公開は別のボタンにする（1回で公開まで進めない＝いまの2段階のままにする）。
  function dayBulkHtml(off, dayCases){
    const toFix = dayCases.filter(c => (c.stat || c.state) !== 'fix');
    const toPub = dayCases.filter(c => (c.stat || c.state) === 'fix' && !bPubOn(c));
    // まだ人数が足りていない案件（確定・公開ずみで締めたものは除く）＝まとめて自動アサインの対象。
    // ⚠ 公開していない案件は入れない（canAuto が正本・2026-09-09 baba要望）。
    const toAuto = dayCases.filter(c => canAuto(c) && filledOf(c) < c.need);
    let html = '';
    if (toAuto.length) {
      html += `<button class="day-bulk auto" onclick="bulkAutoDay(${off})" title="この日の「まだ人数が足りない・スタッフに公開ずみ」の案件に、まとめて自動アサインします（希望を出している人から、同じ日にかぶらないように「仮」で入れます）。公開していない案件は埋めません">⚡ この日の${toAuto.length}件を自動アサイン</button>`;
    }
    if (toFix.length) {
      html += `<button class="day-bulk" onclick="bulkFixDay(${off})" title="この日の「未着手・調整中」の案件を、まとめて確定にします（メンバーも全員「確定」になります）">✓ この日の${toFix.length}件を確定にする</button>`;
    }
    if (toPub.length) {
      html += `<button class="day-bulk pub" onclick="bulkPubDay(${off})" title="この日の「確定・まだ募集していない」案件を、まとめてスタッフに公開します">📣 この日の${toPub.length}件を公開する</button>`;
    }
    return html;
  }
  // 募集中か（古いデータには pubOn が無いので state からも読めるようにする）。
  function bPubOn(c){ return (c.pubOn !== undefined) ? !!c.pubOn : (c.state === 'pub'); }

  // ===== スタッフの画面でどう見えているか（2026-08-28 baba指摘）=====
  // ⚠ 公開しているだけで「募集中」と出していたが、**スタッフの画面では人数が埋まると
  //   「締切・満員」になっていてエントリーできない**。同じ案件なのに社員とスタッフで
  //   言うことが違っていた。ここは必ずスタッフ画面と同じ数で判定する。
  // ⚠ 判定の数（運営人数が未入力のときの既定）はサーバー（App\Support\RecruitStatus）から
  //   needStaff で受け取る。ここに数字を書かないこと（片方だけ直すと必ず食い違う）。
  function needStaffOf(c){ return (c.needStaff && c.needStaff > 0) ? c.needStaff : (c.need || 0); }
  // ⚠ 締切の判定に数えるのは「確定」の人だけ（2026-08-28 baba決定）。
  //   「仮」＝まだ声掛け中で決まっていないので、その枠は募集を続ける。
  //   （取込でシートのメンバーが仮で入った瞬間に締切になり、スタッフがエントリー
  //     できなくなっていたため。カードの「割当済」は今までどおり仮も入れて数える）。
  // ⚠ 派遣（依頼中＋確定）も足す＝会社に頼んだ枠にスタッフを重ねて募集しない（2026-09-29）。
  function confirmedOf(c){ return hereOf(c).filter(m => m.status === '確定').length + dispatchHereOf(c); }
  function isFullForStaff(c){ return confirmedOf(c) >= needStaffOf(c); }
  function remainForStaff(c){ return Math.max(0, needStaffOf(c) - confirmedOf(c)); }

  // 募集を続けているか（古いデータには recruit が無いので、無ければ「募集中」とみなす）。
  function bRecruit(c){ return (c.recruit !== undefined) ? !!c.recruit : true; }
  // 「🔒 この人数で足りている」で募集を締めた案件（＝公開ずみ・募集オフ）。
  // ⚠ カードの充足バーと同じ判定。まとめて自動アサインのときも、ここは触らない
  //   （足りていると決めた案件に、あとから勝手に人を足さないため）。
  function bSettled(c){ return bPubOn(c) && !bRecruit(c); }

  // 自動アサインしてよい案件か（2026-09-09 baba要望「スタッフに公開してない案件は埋めないでそのままに」）。
  // ⚠ 公開していない＝まだ募集を出していない＝**エントリー（手を挙げた人）が集まっていない**。
  //   そこを機械が先に埋めると、本人が知らないうちに予定を押さえたことになり、
  //   公開したときには枠が埋まっていて、希望を出す意味が無くなる。
  // ⚠ 判定はこの1か所だけ。ボタンの出し分け・1件ずつ・この日をまとめて、の3か所で同じものを使う
  //   （書き写すと片方だけ直して「押せるのに何も起きない」ことになる）。
  // ⚠ サーバー側（月まとめ自動アサイン＝App\Support\MonthAutoAssign）も同じ決まりにそろえている。
  function canAuto(c){ return bPubOn(c) && !bSettled(c); }

  // カードに出す「いまスタッフからどう見えているか」の印。公開していない案件には出さない。
  // ⚠ 募集を締めた案件には何も出さない（2026-09-01 スタッフからのご意見）。
  //   運営人数より少なくても「これでOK」と確定にしたとき、「募集中 あと◯名」が残っていると
  //   まだ人を足すのか・もう要らないのかが分からなかった。
  //   確定にすると募集は締まる（正本＝App\Support\RecruitStatus）。足したくなったら「＋ 追加募集する」。
  function recruitBadge(c){
    if (!bPubOn(c) || !bRecruit(c)) return '';
    if (isFullForStaff(c)) {
      return '<span class="sb full" title="「確定」の人数が運営人数に達しているので、スタッフの画面では「締切・満員」に見えています。'
        + '運営人数を増やすと、その場でまた募集中に戻ります（公開し直す必要はありません）。">締切</span>';
    }
    return '<span class="sb pub" title="スタッフの画面に募集として出ています。'
      + '「仮」の人は数えていません（まだ決まっていないので募集を続けます）。やめるのは公開ボードから。">募集中 あと'
      + remainForStaff(c) + '名</span>';
  }

  // 案件名を確認の文にする（何をまとめて変えるのか必ず見せる）。
  function bulkNames(list){
    return list.map(c => '・' + c.name).join('\n');
  }

  function bulkFixDay(off){
    const list = cases.filter(c => c.off === off && (c.stat || c.state) !== 'fix');
    if (!list.length) { alert('この日に確定にできる案件はありません。'); return; }
    // 人数が足りない案件は先に知らせる（1件ずつのときと同じ気づきを残す）。
    const short = list.filter(c => filledOf(c) < c.need);
    const shortMsg = short.length
      ? '\n\n⚠ 人数が足りない案件が ' + short.length + '件あります：\n' + bulkNames(short) : '';
    if (!confirm('この日の ' + list.length + '件を「確定」にします。\n' + bulkNames(list)
      + '\n\nメンバーの「仮」も全員「確定」になります（確定にしないと本人の画面に出ません）。'
      + shortMsg + '\n\nよろしいですか？')) return;
    bulkRun(list, c => oneFix(c), '確定にしました');
  }

  // その日の案件をまとめて自動アサインする（2026-09-07 baba要望
  // 「日毎の自動アサインのボタンで一気にできたら理想」）。
  //
  // ⚠ 1件ずつ順に流す。autoAssign は「同じ日の他の案件にもう入っている人」を除くので、
  //   順に流せば**同じ人が同じ日に2つの案件へ入ることはない**（並行に流すと重複する）。
  // ⚠ 確定・公開ずみの案件には触らない（決まったものを後から動かさない）。
  // ⚠ お知らせは最後に1回だけ。案件ごとに出すと、件数ぶん「OK」を押すことになる。
  function bulkAutoDay(off){
    // ⚠ 公開していない案件は入れない（canAuto が正本・2026-09-09 baba要望）。
    const list = cases.filter(c => c.off === off && canAuto(c) && filledOf(c) < c.need);
    if (!list.length) { alert('この日に自動アサインできる案件はありません。\n（すでに必要人数を満たしている／募集を締めた／まだスタッフに公開していない、のいずれかです）'); return; }
    if (!confirm('この日の ' + list.length + '件に、まとめて自動アサインします。\n' + bulkNames(list)
      + '\n\n希望を出している人の中から、同じ日にかぶらないように「仮」で入れます。'
      + '\n（まだスタッフに公開していない案件と、募集を締めた案件には触りません。あとから手動で直せます）\n\nよろしいですか？')) return;

    const results = [];
    list.forEach(c => { const r = autoAssign(c.id, true); if (r) results.push(r); });
    render();

    const added = results.reduce((n, r) => n + r.picked, 0);
    const short = results.filter(r => r.total < r.need);
    let msg = '⚡ この日の ' + list.length + '件に、あわせて ' + added + '名を入れました（「仮」）。';
    if (added === 0) {
      // ⚠ ここに「できる役割の登録がない」を必ず書く（2026-09-09）。
      //   自動アサインは案件の必要ポジションの枠に入れるので、枠に合う人がいないと0名になる。
      //   これを書かないと、希望者が並んで見えているのに理由が分からない。
      msg += '\n\n入れられるスタッフがいませんでした。よくある理由は次の4つです。'
           + '\n・その案件が必要としている役割が、その人の「できるポジション」に登録されていない'
           + '\n・すでにその案件のメンバーになっている'
           + '\n・同じ日に別の案件へ入っている'
           + '\n・今月の上限（' + MONTH_CAP + '件）に達している'
           + '\n※ 1件ずつ ⚡ を押すと、その案件で何名がどの理由で外れたかが出ます。';
    }
    if (short.length) {
      msg += '\n\n⚠ まだ人数が足りない案件が ' + short.length + '件あります：\n'
           + short.map(r => '・' + r.name + '（あと' + (r.need - r.total) + '名）').join('\n')
           + '\n→「手動編集」で名簿・社員・派遣から足してください。';
    }
    alert(msg);
  }

  function bulkPubDay(off){
    const list = cases.filter(c => c.off === off && (c.stat || c.state) === 'fix' && !bPubOn(c));
    if (!list.length) { alert('この日に公開できる案件はありません（確定していないか、すでに募集中です）。'); return; }
    if (!confirm('この日の ' + list.length + '件をスタッフに公開します。\n' + bulkNames(list)
      + '\n\n公開すると、この案件が募集としてスタッフ画面に出ます。'
      + '\nいま「仮」の人も、あわせて「確定」にします。\n\nよろしいですか？')) return;
    bulkRun(list, c => onePub(c), '公開しました');
  }

  // まとめて実行する共通部分。⚠ 1件ずつ順に流す（同時に送るとサーバーが取りこぼす）。
  //   途中で失敗しても止めず、最後に「◯件できた／◯件できなかった」を出す。
  function bulkRun(list, fn, doneWord){
    let ok = 0; const ng = [];
    const step = (i) => {
      if (i >= list.length){
        render();
        alert(ok + '件を' + doneWord + '。'
          + (ng.length ? '\n\n⚠ 次の ' + ng.length + '件はできませんでした：\n' + ng.map(n => '・' + n).join('\n') : ''));
        return;
      }
      const c = list[i];
      Promise.resolve(fn(c))
        .then(() => { ok++; })
        .catch(() => { ng.push(c.name); })
        .then(() => step(i + 1));
    };
    step(0);
  }

  // 1件を確定にする（確認は出さない＝まとめての確認で済ませているため）。
  // ⚠ 保存の中身は markFix と同じ道を通す（確定のやり方を2つ作らない）。
  function oneFix(c){
    if (!USING_DB){ c.stat = 'fix'; if (!c.pubOn) c.state = 'fix'; return Promise.resolve(); }
    return fetch('/projects/cells', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: c.id, status: '確定' })
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(() => confirmAllMembers(c))
      .then(() => { c.stat = 'fix'; if (!c.pubOn) c.state = 'fix'; });
  }

  // 1件を公開する。公開の入口は公開ボードと同じ（staff_published を立てる＝編集履歴に残る）。
  function onePub(c){
    if (!USING_DB){ c.state = 'pub'; c.pubOn = true; return Promise.resolve(); }
    const body = { ids: [c.id], publish: true };
    if (window.ECS_OFFICE_SCOPE) body.office = window.ECS_OFFICE_SCOPE;
    return fetch('/assign-publish/set', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(res => {
        if (!res || !res.updated) return Promise.reject('公開できませんでした');
        return confirmAllMembers(c);
      })
      .then(() => { c.state = 'pub'; c.pubOn = true; });
  }

  // 追加募集＝運営人数を増やす（2026-08-28 baba要望）。
  // ⚠ 公開の状態は触らない。スタッフ画面の「締切・満員」は人数から毎回決まるので、
  //   人数を増やせばそれだけでまた募集中に戻る。
  // ⚠ 保存はアサイン表と同じ入口（/assign-sheet/project）を使う＝運営人数の直し方を2つ作らない。
  //   「6〜8」のような範囲もそのまま入れられる（Headcount が読む）。
  // 「🔒 この人数で足りている」＝募集を締める（2026-09-01 baba要望）。
  // ⚠ 運営人数（セールスが書いた数）は変えない。変えるとセールスの予定が消えてしまう。
  // ⚠ バッジを消すだけにしない＝スタッフ画面の募集も止める（社員とスタッフで言うことを合わせる）。
  function closeRecruit(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    if (!confirm('「' + c.name + '」の募集を締めます。\n'
      + '運営人数 ' + needStaffOf(c) + '名 に対して、いま確定は ' + confirmedOf(c) + '名です。\n\n'
      + '・スタッフの画面から、この案件の募集が消えます（確定した方の予定には残ります）\n'
      + '・運営人数は ' + needStaffOf(c) + '名 のままです（変えません）\n'
      + '・あとで足したくなったら「＋ 追加募集する」で戻せます\n\n'
      + 'この人数で足りていますか？')) return;
    if (!USING_DB){ c.recruit = false; render(); return; }
    fetch('/projects/cells', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ id: id, recruit: false })
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(() => { c.recruit = false; render(); })
      .catch(e => alert('募集を締められませんでした（' + e + '）。もう一度お試しください。'));
  }

  // 「＋ 追加募集する」＝運営人数を増やす／締めた募集を再開する。
  // ⚠ 締めた案件は、人数を増やしただけではスタッフの画面に出ない＝ここで募集も開け直す。
  function addRecruit(id){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    const now = needStaffOf(c);
    const closed = !bRecruit(c);
    const head = closed
      ? '「' + c.name + '」の募集を再開します（「この人数で足りている」で締めていました）。\n'
        + 'いまの運営人数：' + now + '名（確定 ' + confirmedOf(c) + '名）\n\n'
        + '運営人数はこのままでも再開できます。増やすときだけ数字を変えてください（「6〜8」のような範囲も可）。'
      : '「' + c.name + '」の運営人数を増やします。\n'
        + 'いまの運営人数：' + now + '名（確定 ' + confirmedOf(c) + '名で満員です）\n\n'
        + '新しい運営人数を入れてください（「6〜8」のような範囲でも入れられます）。';
    const input = prompt(head, closed ? String(now) : String(now + 1));
    if (input === null) return;
    const value = input.trim();
    if (value === '') return;
    if (!USING_DB){ c.need = parseInt(value, 10) || c.need; c.needStaff = c.need; c.recruit = true; render(); return; }
    fetch('/assign-sheet/project', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: id, field: 'required_count', value: value })
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(res => {
        if (!res || !res.ok) return Promise.reject((res && res.message) || '運営人数を変えられませんでした。');
        // ⚠ 募集を締めていたら、ここで開け直す（保存の入口は案件一覧のセルと同じ）。
        return fetch('/projects/cells', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
          body: JSON.stringify({ id: id, recruit: true })
        }).then(r => r.ok ? r.json() : Promise.reject(r.status));
      })
      .then(() => {
        // 画面を開き直さなくても分かるように、その場で数字と募集の印を入れ替える。
        const max = Math.max.apply(null, (value.match(/\d+/g) || ['0']).map(Number));
        if (max > 0) { c.need = max; c.needStaff = max; }
        c.recruit = true;
        render();
        alert('運営人数を「' + value + '」にして、募集を再開しました。\nスタッフの画面にまた募集として出ます。');
      })
      .catch(e => alert('募集を再開できませんでした（' + e + '）。もう一度お試しください。'));
  }

  // ===== LINEグループを作るときのコピー（2026-09-16 baba要望）=====
  //
  // 【なぜここ（日別ボード）なのか】
  // LINEの概要には「ポジションごとに何人いるか」を書く。案件一覧では誰がアサインされているか
  // 分からないので、メンバーが見えているこの画面に置いた（2026-09-16 baba）。
  //
  // ⚠ 文章はサーバーが作ったものをそのまま出す（c.lineIcon / c.lineName / c.lineText）。
  //   ここで組み立て直さない＝正本は App\Support\LineGroupText の1か所。
  // ⚠ 「@」のあとの名前は出していない。LINEのメンションは手で打たないと有効にならず、
  //   さらに打ちながら「その人がグループに入っているか」を確かめる作業も兼ねているため。

  // どのカードのパネルを開いているか（render() で作り直しても開いたままにする）。
  const lineOpen = new Set();

  function toggleLine(id){
    if (lineOpen.has(id)) lineOpen.delete(id); else lineOpen.add(id);
    render();
  }

  // パネルを閉じる（2026-09-18 baba「下まで行った後、また上のボタンを押しに戻るのが面倒」）。
  // ⚠ 閉じたあとは**その案件のLINEボタンまで画面を戻す**。閉じるとカードが縮むので、
  //   戻さないと「いまどの案件を見ていたのか」が分からなくなる。
  function closeLine(id){
    lineOpen.delete(id);
    render();
    const btn = document.getElementById('linegrp-btn-' + id);
    if (btn && btn.scrollIntoView) {
      btn.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  // Escキーでも閉じる（開いているパネルを全部）。⚠ 枠の中で文字を打っている最中は閉じない。
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || lineOpen.size === 0) return;
    const t = e.target;
    if (t && (t.tagName === 'TEXTAREA' || t.tagName === 'INPUT')) { t.blur(); return; }
    const first = lineOpen.values().next().value;
    lineOpen.clear();
    render();
    const btn = first ? document.getElementById('linegrp-btn-' + first) : null;
    if (btn && btn.scrollIntoView) { btn.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  });

  // 枠の中身をクリップボードへ写す。
  // ⚠ navigator.clipboard は https か 127.0.0.1 でしか使えないので、古いやり方を控えに用意する。
  //   どちらも駄目なときは黙って終わらせず、手でコピーしてもらうよう伝える。
  function copyLineBox(btn, boxId){
    const el = document.getElementById(boxId);
    if (!el) return;
    const label = btn.textContent;
    const done = function(){
      btn.textContent = '✓ コピーしました';
      setTimeout(function(){ btn.textContent = label; }, 1600);
    };
    const fallback = function(){
      try {
        el.focus();
        el.select();
        if (document.execCommand('copy')) { done(); return; }
      } catch (e) { /* 下のお知らせへ */ }
      alert('コピーできませんでした。枠の中を選んで、手でコピーしてください。');
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(el.value).then(done).catch(fallback);
    } else {
      fallback();
    }
  }

  // パネルの中身。開いていないカードでは何も出さない（画面が重くなるため）。
  function lineBoxHtml(c){
    if (!lineOpen.has(c.id)) return '';

    // ⚠ 文章が空＝サーバーから来ていない。黙って空の枠を出すと原因が分からないので理由を出す
    //   （2026-09-16 の「枠は開くのに中身が空」を二度と無言にしない）。
    if (!c.lineText) {
      return `<div class="line-box"><div class="lb-lead">
        この案件の文章を作れませんでした。見本データを表示しているか、画面が古いままの可能性があります。
        <b>いちど再読み込み（F5）してください。</b>それでも出ないときは知らせてください。
        </div></div>`;
    }

    const items = [
      ['icon', c.lineIcon || '', '① アイコン用（3行）',
       'LINEの「テキストプロフィールを作成」に貼ります。文字数がきついので、ここだけ会社名の「様」を外しています。', 3],
      ['name', c.lineName || '', '② グループ名',
       'グループ名に貼ります。会社名には「様」が付きます。', 1],
      ['text', c.lineText || '', '③ 概要文',
       'グループに投稿する文章です。「@」のあとの名前は手で打ってください（手打ちでないとメンションになりません）。', 18],
    ];

    const boxes = items.map(function(it){
      const key = it[0], val = it[1], head = it[2], hint = it[3], rows = it[4];
      const boxId = 'lb-' + key + '-' + c.id;
      return `<div class="lb-item">
          <div class="lb-h">${head}
            <button class="line-copy" onclick="copyLineBox(this,'${boxId}')">コピー</button>
            <span class="lb-hint">${escHtml(hint)}</span>
          </div>
          <textarea id="${boxId}" rows="${rows}" spellcheck="false">${escHtml(val)}</textarea>
        </div>`;
    }).join('');

    // LINE枠のチェックは「LINE作成（箱を作った）」「LINE招待」の2つだけ（2026-12-15）。
    // ⚠ 概要送付・ダブチェはアサイン表（/assign-sheet）へ移した。
    // ⚠ LINE招待＝prep_line_created（アサイン表の✅を取り込んでいた列）。箱＝prep_line_box。
    // ⚠ 同じチェックを上（閉じるの下）と下の2か所に出す＝どちらで押しても、もう片方もそろえる（data-lc）。
    const checks = [
      ['lineBox', 'prep_line_box', 'LINE作成'],
      ['lineMade', 'prep_line_created', 'LINE招待'],
    ].map(function(t){
      const key = t[0], field = t[1], label = t[2];
      return `<label class="lc"><input type="checkbox" data-lc="${c.id}-${key}" ${c[key] ? 'checked' : ''}
        onchange="saveLineCheck('${c.id}','${key}','${field}',this.checked,this)"> ${label}</label>`;
    }).join('');

    // ⚠ 「閉じる」は**上と下の両方**に置く（2026-09-18 baba要望）。
    //   概要文が長いので、下まで読んだあとに上まで戻るのが手間だった。Escでも閉じられる。
    const closeBtn = `<button class="line-close" onclick="closeLine('${c.id}')" title="この枠を閉じます（Escキーでも閉じられます）">✕ 閉じる</button>`;

    return `<div class="line-box">
        <div class="lb-lead">LINEグループを作るときに貼る文章です。<b>枠の中は直してからコピーできます</b>（直した内容は案件には保存されません）。${closeBtn}</div>
        <div class="line-checks line-checks-top">${checks}</div>
        ${boxes}
        <div class="line-checks">${checks}
          <span class="lc-note">案件一覧の同じチェックと中身は1つです（どちらで押しても同じ）。概要送付・ダブチェはアサイン表で押せます。</span>
        </div>
        <div class="line-foot">${closeBtn}<span class="lc-note">Escキーでも閉じられます。</span></div>
      </div>`;
  }

  // 準備チェックの保存。
  // ⚠ 保存先は案件一覧とまったく同じ（POST /projects/cells → projects の同じ列）。
  //   画面ごとに別の場所へ保存すると「片方は押されているのに片方は押されていない」になる。
  // ⚠ 保存に失敗したらチェックを元に戻して知らせる＝押したつもりで残っていない、を防ぐ。
  function saveLineCheck(id, key, field, on, el){
    const c = cases.find(x => x.id === id);
    if (!c) return;
    c[key] = on;
    // 上と下の同じチェックをそろえる。
    const twins = () => document.querySelectorAll('input[data-lc="' + id + '-' + key + '"]');
    twins().forEach(x => { x.checked = on; });
    // ボタンの色（招待ずみの印）をその場で合わせる。開いたパネルは閉じない。
    const btn = document.getElementById('linegrp-btn-' + id);
    if (btn && key === 'lineMade') btn.className = 'edit-btn linegrp-btn' + (on ? ' done' : '');
    if (!USING_DB) return;

    const body = { id: id };
    body[field] = on;
    fetch('/projects/cells', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .catch(e => {
        c[key] = !on;
        twins().forEach(x => { x.checked = !on; });
        if (btn && key === 'lineMade') btn.className = 'edit-btn linegrp-btn' + (c.lineMade ? ' done' : '');
        alert('チェックを保存できませんでした（' + e + '）。もう一度押してください。');
      });
  }

  // ===== 再募集の文章（2026-09-28 baba要望）=====
  // まだ人が足りない案件を、スタッフ全体のLINEグループに1回で貼れる文章にまとめる。
  // 対象＝スタッフに公開ずみ・募集中（🔒で締めていない）・スタッフ画面で「あと◯名」が出ている・今日以降。
  //   未公開の案件はスタッフがエントリーできないので入れない（baba決定）。
  //   「自分の担当のみ」にチェックがあれば、それにも合わせる。
  // ⚠ 1件ぶんの文章はサーバーが作ったもの（c.recruitText）をそのまま使う。
  //   ここでするのは「番号をふる」「あと◯名を足す」「見出しと締めでくるむ」だけ。
  //   正本＝App\Support\RecruitAgainText。
  // ⚠ 「あと◯名」はスタッフ画面と同じ数（remainForStaff＝確定の人だけ数える）。
  let recruitOpen = false;

  // 「まだ足りない募集中」＝公開ずみ・募集中・あと◯名がある・今日以降（2026-09-30）。
  // ⚠ 再募集の文章と、状態の絞り込み「まだ足りない募集中のみ」の両方がこれを使う（条件を2か所に書かない）。
  function isShortRecruiting(c){
    const today = new Date(); today.setHours(0,0,0,0);
    return bPubOn(c) && bRecruit(c) && remainForStaff(c) > 0 && addDays(c.off) >= today;
  }
  function recruitTargets(){
    const mine = document.getElementById('mineOnly').checked;
    return cases
      .filter(c => !mine || c.mine)
      .filter(c => isShortRecruiting(c))
      .sort((a,b) => a.off - b.off);
  }

  function recruitMark(i){
    const marks = '①②③④⑤⑥⑦⑧⑨⑩⑪⑫⑬⑭⑮⑯⑰⑱⑲⑳';
    return i < marks.length ? marks[i] : '(' + (i + 1) + ')';
  }

  function recruitTextOf(list){
    const parts = [];
    if (window.ECS_RECRUIT_HEADER) parts.push(window.ECS_RECRUIT_HEADER);
    list.forEach(function(c, i){
      const body = c.recruitText || c.name || '';
      parts.push(recruitMark(i) + ' ' + body + '\nあと' + remainForStaff(c) + '名');
    });
    if (window.ECS_RECRUIT_FOOTER) parts.push(window.ECS_RECRUIT_FOOTER);
    return parts.join('\n\n');
  }

  function toggleRecruit(){
    recruitOpen = !recruitOpen;
    drawRecruit();
  }

  // 作るのは「開いたとき」と「作り直す」を押したときだけ。
  // ⚠ 画面を描き直すたびに作り直すと、枠の中で直した文字が消えてしまうため。
  function drawRecruit(){
    const box = document.getElementById('recruitBox');
    if (!box) return;
    if (!recruitOpen) { box.innerHTML = ''; return; }

    const list = recruitTargets();
    const closeBtn = `<button class="line-close" onclick="toggleRecruit()" title="この枠を閉じます">✕ 閉じる</button>`;
    if (list.length === 0) {
      box.innerHTML = `<div class="line-box"><div class="lb-lead">
          いま表示している期間に、<b>まだ人が足りない募集中の案件はありません</b>
          （対象＝スタッフに公開ずみ・🔒で締めていない・今日以降）。${closeBtn}</div></div>`;
      return;
    }
    const names = list.map(c => escHtml(c.name)).join('／');
    box.innerHTML = `<div class="line-box">
        <div class="lb-lead"><b>${list.length}件</b>の案件をまとめました（スタッフに公開ずみ・募集中・「あと◯名」はスタッフ画面と同じ数）。
          <b>枠の中は直してからコピーできます</b>（直した内容は保存されません）。${closeBtn}<br>
          <span class="lb-hint">対象：${names}</span></div>
        <div class="lb-item">
          <div class="lb-h">📣 再募集の文章
            <button class="line-copy" onclick="copyLineBox(this,'recruit-text')">コピー</button>
            <button class="line-close" onclick="drawRecruit()" title="アサインを動かしたあと、いまの人数で作り直します（枠の中で直した文字は消えます）">↻ いまの人数で作り直す</button>
          </div>
          <textarea id="recruit-text" rows="16" spellcheck="false">${escHtml(recruitTextOf(list))}</textarea>
        </div>
      </div>`;
  }

  function buildCard(c, dayCases, dupNames, amap){
    dupNames = dupNames || new Set();
    amap = amap || {};
    const card = document.createElement('div');
    card.className = 'case-card ' + c.state;
    card.id = 'case-' + c.id;   // 本物の案件ID。ダッシュボードからの ?focus=案件ID で狙い撃ちできる
    const editMode = editing.has(c.id);
    const filled = filledOf(c);

    // 充足バー
    // ⚠ 「🔒 この人数で足りている」で募集を締めた案件は、人数が運営人数に届いていなくても
    //   バーを満たして緑にする（2026-09-01 baba指摘）。
    //   締めたのにバーが「足りていない」ままだと、まだ人を足すのかどうかが分からない。
    //   運営人数（セールスが書いた予定）は消さず、数字の横に「予定◯名」として残す。
    const settled = bSettled(c);
    const ratio = settled ? 1 : (c.need ? Math.min(1, filled / c.need) : 0);
    const barCls = (settled || filled >= c.need) ? 'full' : (ratio >= 0.7 ? 'mid' : 'low');

    // ポジション充足ランプ
    const posHtml = c.pos.map(p => {
      const cls = p[1];
      const mark = cls === 'ok' ? '✓' : (cls === 'short' ? '△不足' : '未');
      return `<span class="plamp ${escAttr(cls)}">${escHtml(p[0])} ${mark}</span>`;
    }).join('');

    // タグ（前日設営・連勤・前泊・◯日目）
    const tagHtml = (c.tags || []).map(t => {
      let cls = 'day';
      if (t.includes('連勤'))      cls = 'renkin';
      else if (t.includes('設営')) cls = 'setup';
      else if (t.includes('前泊')) cls = 'stay';
      else if (t.includes('日目')) cls = 'day';
      return `<span class="ctag ${cls}">${escHtml(t)}</span>`;
    }).join('');

    // 案件の備考（見落とし＝事故を防ぐため必ず出す）。この帯からその場で直せる（2026-08-21 baba）。
    // 未記入でも「📌 備考 未記入 ✎直す」を出す＝ここが入力の入口になる。
    const noteHtml = window.ecsNoteHtml(c.id, c.note, USING_DB);

    // 割当メンバー（スタッフ＋社員＋派遣）。同じ日にかぶる人は赤文字。
    // 各メンバーの右に「他にどの案件に出ているか」を小タグで表示（同日=赤／別日=緑＝連続起用OK）。
    const members = buildMembers(c);
    const memRows = members.map((m, i) => {
      const dup = dupNames.has(m.name) ? 'dup' : '';
      const x = editMode ? `<span class="m-x" title="外す" data-key="${escAttr(m.id||m.name)}" onclick="removeMember('${c.id}', encodeURIComponent(this.dataset.key))">×</span>` : '';
      // 連勤（この期間に何日ぶん出ているか）を1個のまとめバッジで表示。
      // 案件ごとの細かいタグ（旧xcase）はやめて、行を短く保つ。同日かぶりは名前の⚠(dup)で警告する。
      // バッジにカーソルを合わせると「どの日・どの案件か」の内訳が出る（title属性）。
      const myCases = (amap[m.name] || [])
        .map(id => cases.find(z => z.id === id))
        .filter(Boolean)
        .sort((a, b) => a.off - b.off);
      const myOffs = new Set(myCases.map(oc => oc.off));
      const dayN = myOffs.size;
      const renkinList = myCases.map(oc => {
        const d = addDays(oc.off);
        return `・${d.getMonth() + 1}/${d.getDate()} ${oc.name}`;
      }).join('\n');
      const renkinTag = dayN >= 2
        ? `<span class="renkin-badge ${dayN >= 4 ? 'hi' : ''}" title="連勤の内訳（この期間に ${dayN}日ぶん）：\n${escAttr(renkinList)}">連${dayN}日</span>`
        : '';
      const capb = m.type === 'staff' ? capBadge(m.name, amap) : '';
      // 名前の色でも区別する（2026-08-28 baba要望）＝社員は青・派遣は紫。横に出るバッジと同じ色。
      // ⚠ かぶり(dup)の赤が勝つようにCSS側で書く順番を決めている。
      const kindCls = m.type === 'emp' ? ' emp' : (m.type === 'haken' ? ' haken' : '');
      // 拠点ごとに人数を分けた案件で、ほかの拠点の人（この拠点の人数には数えない・2026-10-09）。
      const away = m.here === false;
      const awayTag = away ? `<span class="m-office" title="${escAttr(m.office)}の人です。この拠点の人数には数えません">${escHtml(m.office)}</span>` : '';
      return `<div class="mem-row${away ? ' away' : ''}"><span class="m-no">${i+1}</span><span class="m-name ${dup}${kindCls}" title="${escAttr(m.name)}">${dup ? '⚠' : ''}${escHtml(m.name)}</span>${prevMarkHtml(c, m)}${awayTag}${typeBadge(m.type)}${statusCellHtml(c, m)}${posCellHtml(c, m)}${role2CellHtml(c, m)}${noteCellHtml(c, m)}${patrolCellHtml(c, m)}${remarkCellHtml(c, m)}${capb}${renkinTag}${x}</div>`;
    }).join('');
    // 「仮」の人数（この人たちはスタッフの画面に出ないので、見出しで気づけるようにする・2026-08-21 baba）
    const kariN = members.filter(m => m.status === '仮').length;
    // 「仮」の社員の人数（2026-09-03 baba要望）。社員だけ先にまとめて確定にできるようにする。
    const kariEmpN = members.filter(m => m.status === '仮' && m.type === 'emp' && m.id).length;
    const fixEmpBtn = kariEmpN
      ? `<button class="fix-emp" title="この案件の「仮」の社員 ${kariEmpN}名を、まとめて「確定」にします（スタッフは変わりません）。" onclick="fixEmployees('${c.id}')">社員${kariEmpN}名を確定</button>`
      : '';
    const memCol =
      `<div class="cc-col">
         <div class="col-h"><span class="cl-toggle" onclick="toggleCol(this)"><span class="cl-arrow">▾</span> メンバー（${filled}/${c.needTentative ? '仮' : ''}${c.need}名）</span>${kariN ? `<span class="kari-warn" title="「仮」の人はスタッフの画面に出ません。名前の横の「仮」を押すと確定にできます。">仮 ${kariN}名</span>` : ''}${fixEmpBtn}</div>
         <div class="col-list">${dSlotRowHtml(c, editMode)}${memRows || '<div class="mem-none">メンバー未割当</div>'}${dispatchRowsHtml(c)}${autoSlotRowsHtml(c, editMode)}</div>
         ${editMode ? `<div class="add-row">
             <button class="mini" onclick="openPicker('${c.id}','employee')" title="社員を名前でしぼって、チェックした人をまとめて入れます">＋社員を追加</button>
             <button class="mini" onclick="openPicker('${c.id}','staff')" title="スタッフを名前でしぼって、チェックした人をまとめて入れます。LINEで入れると言われた方もここから。">＋スタッフを追加</button>
             <button class="mini" onclick="addHaken('${c.id}')" title="派遣先・人数・役割を入れて保存します。あとから直すのは「派遣一覧」から。">＋派遣</button>
           </div>
           <div class="pick-box" id="pick-${c.id}" style="display:none;"></div>` : ''}
       </div>`;

    // この日の希望者（応募＋カレンダー〇）＝色分け。手動編集中は ＋ でメンバーへ。
    const dp = dayPeople(c.off, dayCases).filter(p => p.applied.includes(c.id) || p.cal);
    // ⚠ その日、別の案件にもう入っている人（2026-09-03 baba要望）。
    //   希望を出していても、その日はもう埋まっている＝声を掛けても入れない。
    //   ⚠ 案件名まで出すと横幅を取ると言われたので、印は ⛔ だけにする（2026-09-03）。
    //     どの案件に入っているかは、マウスを乗せたとき（title）に出す。
    const busyWhere = takenSameDayWhere(c);

    // すでに埋まっている度合い。0＝空いている／1＝その日の別案件／2＝この案件のメンバー。
    // ⚠ これで「下へ回す」並べ替えをする（2026-09-03 baba要望）。
    //   上から順に見れば、まだ声を掛けられる人だけになる。
    function busyRank(p){
      if (c.assigned.some(m => m.name === p.name)) return 2;
      if (busyWhere.has(p.name)) return 1;
      return 0;
    }
    // 空いている人を先に。同じ組の中の並びは元のまま（勝手に入れ替えない）。
    function sortFreeFirst(list){
      return list.map((p, i) => ({ p: p, i: i }))
                 // 空いている人の中では、前回も入った人を先に（リピート・2026-11-16 小沼さん）。
                 .sort((a, b) => (busyRank(a.p) - busyRank(b.p)) || ((wasPrev(c, b.p) ? 1 : 0) - (wasPrev(c, a.p) ? 1 : 0)) || (a.i - b.i))
                 .map(x => x.p);
    }

    // 1行ぶんの HTML。
    function candRowHtml(p){
      // すでにこの案件のメンバーに入っている人＝アサイン済み（グレーアウト・＋ボタン無し）
      const picked = c.assigned.some(m => m.name === p.name);
      const where  = (!picked && busyWhere.get(p.name)) || null;
      const st = candStatus(p);
      const busyTag = where ? `<span class="cstat busy" title="${escHtml(busyTitle(p.name, where))}">⛔</span>` : '';
      // 前泊の前日・後泊の翌日が×（2026-10-14・FBシート No.23）。候補には残す＝事情を聞いて頼むこともある。
      const stayMsg = (c.stayNg || {})[p.id] || '';
      const stayTag = stayMsg ? `<span class="cstat busy" title="${escHtml(stayMsg)}（⚡自動アサインでは選びません）">⚠ ${escHtml(stayMsg.replace(/（.*$/, ''))}</span>` : '';
      const statTag = picked ? '<span class="cstat done">✓ アサイン済み</span>' : st.tag;
      const rowCls  = picked ? 'picked' : (where ? 'busy' : st.cls);
      const addTitle = where ? busyTitle(p.name, where) + ' それでも入れるときは押してください。' : 'メンバーに入れる';
      const addBtn = (editMode && !picked) ? `<span class="c-add" title="${escHtml(addTitle)}" data-sid="${escAttr(p.id||'')}" data-name="${escAttr(p.name)}" data-lv="${escAttr(p.lv)}" data-pos="${escAttr(p.pos||'')}" onclick="addCandidate('${c.id}', this.dataset.sid, encodeURIComponent(this.dataset.name), this.dataset.lv, encodeURIComponent(this.dataset.pos), '')">＋</span>` : '';
      // 本人が応募時に書いた一言。アサインの判断材料なので必ず見せる（2026-08-21 baba）。
      const cmt = (p.notes && p.notes[c.id]) ? p.notes[c.id] : '';
      const cmtHtml = cmt ? `<div class="cand-note" title="本人からの一言">💬 ${escHtml(cmt)}</div>` : '';
      return `<div class="mem-row cand-row ${rowCls}"><span class="m-name">${escHtml(p.name)}</span>${prevMarkHtml(c, p)}<span class="m-lv ${escAttr(p.lv)}">${lvLabel[p.lv]}</span><span class="m-pos">${escHtml(p.pos)}</span>${capBadge(p.name, amap)}${busyTag}${stayTag}${statTag}${addBtn}${cmtHtml}</div>`;
    }

    // ⚠ 社員は「基本イベントには出ない」ので、たたんでおく（2026-09-03 baba要望）。
    //   社員の出勤可能日もスタッフと同じ表（shift_preferences）に入るため、
    //   混ぜて並べると、声を掛ける相手を探すのに邪魔になる。
    const dpStaff = sortFreeFirst(dp.filter(p => !p.emp));
    const dpEmp   = sortFreeFirst(dp.filter(p => p.emp));
    const freeCount = dpStaff.filter(p => busyRank(p) === 0).length;

    const staffRows = dpStaff.map(candRowHtml).join('');
    const empRows = dpEmp.length
      ? `<details class="cand-emp"><summary>社員 ${dpEmp.length}名（ふだんイベントには出ません）</summary>${dpEmp.map(candRowHtml).join('')}</details>`
      : '';
    // 見出しは「まだ声を掛けられる人が何人か」を先に出す。
    const candHead = (dpStaff.length && freeCount < dpStaff.length)
      ? `希望者（${dpStaff.length}名 <span style="color:#15803d;">空き${freeCount}名</span>）`
      : `希望者（${dpStaff.length}名）`;
    // ⚠ 拠点がちがうので出していない人がいるときは、その人数と理由を出す（2026-09-03）。
    //   黙って消すと「終日〇を出したのに希望者に出てこない」になり、原因にたどり着けない。
    const hiddenN = (window.ECS_BOARD_AVAIL_HIDDEN || {})[c.off] || 0;
    const hiddenHtml = hiddenN
      ? `<div class="cand-hidden" title="この画面はいまの拠点で絞って見ています。ほかの拠点の方を出すには、上の拠点の選び方を変えるか、その方の事務所を直してください。">ほかの拠点のため ${hiddenN}名を出していません</div>`
      : '';
    const candCol =
      `<div class="cc-col">
         <div class="col-h"><span class="cl-toggle" onclick="toggleCol(this)"><span class="cl-arrow">▾</span> ${candHead}</span></div>
         <div class="col-list">${staffRows || '<div class="mem-none">希望者はいません。</div>'}${empRows}${hiddenHtml}</div>
       </div>`;

    // ===== 状態を進めるボタン =====
    // ⚠ 「公開（＝募集をかける）」と「案件の進み具合（未着手→調整中→確定）」は**別のこと**。
    //   以前は公開ずみを最優先の状態にしていたため、**募集をかけた瞬間に
    //   「✓ 確定にする」（＝メンバーを確定にする）ボタンが消えて**いた。
    //   実際は 公開して募集 → エントリーが集まる → アサイン → **そこで確定**、なので
    //   いちばん必要なときにボタンが無かった（2026-08-28 baba指摘）。
    //   いまは公開していても、案件が確定になるまで「✓ 確定にする」を出し続ける。
    const stat  = c.stat  || c.state;              // 案件の進み具合だけ（todo/adj/fix）
    const pubOn = (c.pubOn !== undefined) ? !!c.pubOn : (c.state === 'pub');  // 募集中か
    const kari  = c.assigned.filter(m => m.status === '仮').length;

    let stateBtn = '';
    if (stat === 'todo' || stat === 'adj') {
      stateBtn += `<button class="edit-btn" onclick="markFix('${c.id}')" title="案件を確定にし、あわせてメンバー全員を「確定」にします">✓ 確定にする</button>`;
    }
    // まだ募集をかけていない＝ここから公開できる。
    // ⚠ 2026-10-05 baba要望で、確定にする前でも出すようにした（前は確定ずみのときだけ＝
    //   公開ボードへ行かないと公開できなかった）。確定前の公開ではメンバーを確定にしない（markPub）。
    if (!pubOn) {
      stateBtn += `<button class="auto-btn" onclick="markPub('${c.id}')">📣 スタッフに公開</button>`;
    }
    // 確定ずみでも、あとから足した人は「仮」で入る。まとめて確定にできるようにする。
    // ⚠ スタッフの画面に出るのは「確定」の人だけ＝仮のままだと本人に伝わらない。
    if (stat === 'fix' && kari) {
      stateBtn += `<button class="edit-btn" onclick="fixMembers('${c.id}')" title="あとから足した人は「仮」で入ります。押すと全員「確定」になり、本人の画面に出ます。">✓ 仮の${kari}名を確定にする</button>`;
    }
    // 公開をやめる・締切や伝えることを直すのは公開ボードに任せる
    // （公開のON/OFFの入口を増やすと、どこで切ったか分からなくなるため）。
    // 締切（満員）のときは「追加募集する」＝運営人数を増やす道を出す（2026-08-28 baba要望）。
    // ⚠ 公開し直す必要はない。人数を増やせば、その場でまたスタッフ画面に「募集中」で出る。
    // 「🔒 この人数で足りている」＝運営人数は埋まっていないが、これで決まりにする（2026-09-01 baba要望）。
    // ⚠ 「確定にする」とは別の意思表示。確定にしても**本当に人が足りなくて募集を続けたい**案件があるため。
    //   押すと募集が締まり、「募集中 あと◯名」が消える。運営人数（セールスが書いた数）は変えない。
    if (pubOn && bRecruit(c) && !isFullForStaff(c)) {
      stateBtn += `<button class="edit-btn" onclick="closeRecruit('${c.id}')" title="運営人数は埋まっていませんが、この人数で決まりにします。スタッフの募集を締めて「募集中 あと◯名」を消します（運営人数は変えません）。あとで足したくなったら「＋ 追加募集する」で戻せます。">🔒 この人数で足りている</button>`;
    }
    // ⚠ 募集を締めたあとにも出す（2026-09-01 baba「確定のあとに追加募集することはある」）。
    //   ここを満員のときだけにしていると、締めた案件に人を足せなくなる。
    if (pubOn && (isFullForStaff(c) || !bRecruit(c))) {
      stateBtn += `<button class="edit-btn" onclick="addRecruit('${c.id}')" title="スタッフの画面にまた募集として出します（公開し直す必要はありません）">＋ 追加募集する</button>`;
    }
    // ⚠ 「?project=案件ID」を付けて、公開ボードの**その案件の行**まで飛ばす（2026-08-28 baba要望）。
    //   前はただ公開ボードを開くだけで、どの案件だったか探し直す必要があった。
    if (pubOn) {
      stateBtn += `<a class="open-btn" href="/assign-publish?project=${encodeURIComponent(c.id)}" title="この案件の行を公開ボードで開きます（公開をやめる・締切や伝えることを直すのはそこから）">公開ボードで開く →</a>`;
    }

    card.innerHTML = `
      <div class="cc-head">
        ${bulkDelBoxHtml(c)}
        <div class="cc-headmain">
          ${titleBlockHtml(c, groupBadgeHtml(c) + scaleBadgeHtml(c) + fmtBadgeHtml(c) + shareTagsHtml(c) + tagHtml)}
          <div class="cc-client">${escHtml(clientSama(c.client))}</div>
          <div class="cc-meta">
            <span><span class="ic">🕘</span> 集合 ${escHtml(c.meet || '—')}〜解散 ${escHtml(c.leave || '—')}</span>
            <span><span class="ic">📍</span> <span class="venue" title="${escAttr(c.place || '')}">${escHtml(c.placeShort || c.place || '—')}</span></span>
            ${c.meetPlace ? `<span><span class="ic">🚩</span> 集合場所：${escHtml(c.meetPlace)}</span>` : ''}
            ${c.sales ? `<span><span class="ic">💼</span> 営業：${escHtml(c.sales)}</span>` : ''}
            ${(c.needLabel || c.needIkusaNote) ? `<span><span class="ic">👥</span> 運営 ${c.needLabel ? (c.needTentative ? '仮' : '') + escHtml(c.needLabel) + '名' : '—'}${escHtml(c.needIkusaNote || '')}</span>` : ''}
            ${guestTeamHtml(c)}
          </div>
        </div>
        <!-- ⚠ 案件の進み具合と「募集中（公開）」は別のことなので、印も分けて出す。
             前は公開すると進み具合が「公開済」で隠れ、確定なのか調整中なのか分からなかった。 -->
        <span class="sb ${stat}" title="案件の進み具合">${stateLabel[stat] || ''}</span>${recruitBadge(c)}
        <div class="cc-actions">
          <button class="edit-btn ${editMode ? 'on' : ''}" onclick="toggleEdit('${c.id}')">✎ ${editMode ? '編集を終える' : '手動編集'}</button>
          <button id="linegrp-btn-${c.id}" class="edit-btn linegrp-btn${c.lineMade ? ' done' : ''}" onclick="toggleLine('${c.id}')"
                  title="LINEグループのアイコン・グループ名・概要文をまとめて出します。コピーして貼るだけで作れます。">📱 LINE${c.lineMade ? ' ✓' : ''}</button>
          ${(filled < c.need && canAuto(c)) ? `<button class="auto-btn" onclick="autoAssign('${c.id}')">⚡ 自動アサイン</button>` : ''}
          ${stateBtn}
          ${detailBtnHtml(c)}
          <a class="open-btn" href="/project-assign?project=${c.id}">アサイン画面 →</a>
        </div>
      </div>
      ${noteHtml}
      ${lineBoxHtml(c)}
      <div class="cc-pos"><span class="badge cat-${escAttr(c.cat)}">${escHtml(c.cat)}</span>${posHtml}</div>
      <div class="cc-fill">
        <div class="fbar"><i class="${barCls}" style="width:${Math.round(ratio*100)}%;"></i></div>
        <span class="fnum">${filled}${settled
          ? `<span class="need">名（この人数で確定・予定${c.need}名）</span>`
          : (c.needTentative
            ? `<span class="need" title="運営人数はまだ決まっていません（仮の${c.need}名）。「✎ 人数」で直すと仮が外れます"> / 仮${c.need}名（未定）</span>`
            : `<span class="need"> / ${c.need}名</span>`)}</span>
        <button class="edit-btn need-edit" onclick="editNeed('${c.id}')"
                title="運営人数（必要人数）を直します。案件登録・アサイン表・公開ボードと同じ欄に保存されます">✎ 人数</button>
      </div>
      ${splitHtml(c)}
      <div class="cc-cols">
        ${memCol}
        ${candCol}
      </div>`;
    return card;
  }

  // アサインダッシュボード「アサインが必要な案件」などから ?focus=<案件ID> で来たら、
  // その案件カードまでスクロールして一時的に強調する（受け取り側）。
  // 絞り込みで対象が隠れていると見つからないので、先にフィルタを解除してから描画し直す。
  function applyFocus(){
    const id = new URLSearchParams(location.search).get('focus');
    if (!id) return;
    const sf = document.getElementById('stateFilter');
    const mine = document.getElementById('mineOnly');
    if (sf) sf.value = '';
    if (mine) mine.checked = false;
    render();
    const el = document.getElementById('case-' + id);
    if (!el) return;
    el.scrollIntoView({ behavior:'smooth', block:'center' });
    el.style.transition = 'box-shadow .3s';
    el.style.boxShadow = '0 0 0 3px #e8833a, 0 8px 24px rgba(0,0,0,.14)';
    setTimeout(() => { el.style.boxShadow = ''; }, 4000);
  }

  // 担当メモ入力の候補（datalist）を1度だけ用意する。各入力は list="ecsNoteList" で参照する。
  (function initNoteDatalist(){
    if (document.getElementById('ecsNoteList')) return;
    const dl = document.createElement('datalist');
    dl.id = 'ecsNoteList';
    (window.ECS_NOTE_OPTIONS || []).forEach(v => {
      const op = document.createElement('option');
      op.value = v;
      dl.appendChild(op);
    });
    document.body.appendChild(dl);
  })();

  // 日付ピッカーに現在の基準日を表示（空なら今日）。
  (function initFromDate(){
    const el = document.getElementById('fromDate');
    if (el) el.value = (window.ECS_BOARD_ANCHOR && /^\d{4}-\d{2}-\d{2}$/.test(window.ECS_BOARD_ANCHOR))
      ? window.ECS_BOARD_ANCHOR : ymd(new Date());
  })();

  // 初期描画
  render();
  applyFocus();
</script>
@endverbatim
@endpush
