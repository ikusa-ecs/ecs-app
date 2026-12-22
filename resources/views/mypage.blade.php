@extends('layouts.app')
@section('title', 'マイページ')
@section('h1', 'マイページ')
@php($active = 'mypage')

@push('head')
@verbatim
<style>
    .mp-wrap { max-width: 960px; }

    /* プロフィールの簡易カード */
    .prof-card { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
    .prof-avatar {
      width: 52px; height: 52px; border-radius: 50%; background: var(--brand-soft);
      color: var(--brand-dark); display: flex; align-items: center; justify-content: center;
      font-size: 22px; font-weight: 800; flex-shrink: 0;
    }
    .prof-main { flex: 1; min-width: 180px; }
    .prof-name { font-size: 17px; font-weight: 800; color: var(--ink); }
    .prof-sub { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
    .dept { display: inline-block; padding: 1px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 700; }
    .dept.plan { background: #e3edff; color: #2456b8; }
    .dept.sales { background: #e1f3e4; color: #2e7d32; }
    .dept.creative { background: #efe6fb; color: #7a3fb8; }
    .dept.other { background: #f0ebe3; color: #6e5b49; }   /* イベプラ/セールス/クリエイティブ以外 */
    .dept.none { background: #faf6ee; color: #a3968a; }    /* 所属が未設定 */

    /* 月絞り込みバー */
    .mp-filter { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 4px; }
    .mp-filter label { font-size: 13px; font-weight: 700; color: var(--ink); }
    .mp-filter select {
      padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px;
      font-size: 13.5px; font-family: inherit; background: var(--surface-3);
    }
    .mp-filter .note { font-size: 12px; color: var(--muted); }

    /* 案件テーブル */
    .role-tag {
      display: inline-block; padding: 1px 9px; border-radius: 6px; font-size: 11.5px; font-weight: 700;
      background: #e0f2fe; color: #0369a1; margin: 1px 2px 1px 0; white-space: nowrap;
    }
    .role-tag.sd { background: #ede9fe; color: #6d28d9; }
    .role-tag.mc { background: #fde9d9; color: #b4530a; }
    .sub-loc { font-size: 11.5px; color: var(--muted); }

    /* 案件の特徴バッジ（大型・前泊・予備日・リハ）＝リストでもひと目で分かるように */
    .mtag {
      display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 6px;
      border-radius: 999px; margin-left: 4px; vertical-align: middle; white-space: nowrap;
    }
    .mtag.big  { background: #fde2e2; color: #b91c1c; }  /* 大型 */
    .mtag.stay { background: #fdecd8; color: #b4530a; }  /* 前泊 */
    .mtag.yobi { background: #e5e7eb; color: #374151; }  /* 予備日 */
    .mtag.reha { background: #e0e7ff; color: #3730a3; }  /* リハ */
    .mtag.setup { background: #dcfce7; color: #166534; } /* 前日設営（2026-09-15） */

    /* 密度アップ（1画面に多く表示）：表の余白と見出し周りを詰める */
    .mp-wrap .tbl th, .mp-wrap .tbl td { padding: 5px 8px; font-size: 12.5px; }
    .mp-wrap.panel { padding: 12px 14px; }
    .sec-count { margin: 0 0 6px; }

    /* 収支入力ボタン（アーカイブ・営業担当の操作列） */
    .fin-btn {
      background: var(--surface-3); color: #b4530a; border: 1px solid #f0c9a0;
      border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 700; cursor: pointer;
      font-family: inherit; white-space: nowrap;
    }
    .fin-btn:hover { background: #fdf0e2; }
    /* 営業担当の案件の「📁 ドライブ」（2026-12-21）。開く＝緑の文字・作る＝📅カレンダーに登録と同じ形のボタン */
    .pdrv-link { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 700; color: var(--ok-ink, #166534); white-space: nowrap; }
    .pdrv-make { display: inline-block; margin-top: 4px; padding: 3px 9px; border: 1px solid #15803d; border-radius: 7px;
      background: var(--panel, #fff); color: #15803d; font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap; }
    .cal-btn {
      background: var(--surface-3); color: var(--brand-dark); border: 1px solid var(--line);
      border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 700; cursor: pointer;
      font-family: inherit; white-space: nowrap;
    }
    .cal-btn:hover { background: var(--surface-hover); }

    .sec-count { font-size: 12.5px; color: var(--muted); margin: 0 0 10px; }
    .empty-note { color: var(--muted); font-size: 12.5px; margin: 8px 2px; }

    /* リスト／カレンダー 切替トグル */
    .view-tabs { display: flex; gap: 8px; margin: 0 0 12px; flex-wrap: wrap; }
    .view-tab {
      padding: 7px 16px; border: 1px solid var(--line); border-radius: 999px;
      background: var(--surface-3); cursor: pointer; font-size: 13px; color: #6b5544; font-weight: 700;
      font-family: inherit;
    }
    .view-tab.active { background: var(--brand-fill); border-color: var(--brand-dark); color: #fff; }

    /* カレンダー表示（出勤可能日画面の作りを踏襲） */
    .mp-cal { display: none; }
    .mp-cal.show { display: block; }
    /* 月の移動ボタン（2026-12-16） */
    .mp-mon-btn {
      border: 1px solid var(--line); background: var(--panel); color: var(--ink); border-radius: 8px;
      padding: 5px 12px; font-size: 14px; font-weight: 700; cursor: pointer; line-height: 1.2;
    }
    .mp-mon-btn:hover { background: var(--brand-soft); }
    .mp-cal-nav { display: flex; align-items: center; justify-content: center; gap: 14px; margin-bottom: 8px; }
    .mp-cal-nav strong { font-size: 17px; min-width: 9em; text-align: center; color: var(--ink); }
    .mp-cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; }
    .mp-cal-grid .dow { text-align: center; font-size: 12px; color: var(--muted); padding-bottom: 4px; font-weight: 600; }
    .mp-cal-grid .dow.sat { color: var(--brand-ink); }
    .mp-cal-grid .dow.sun { color: var(--danger); }
    .mp-cell {
      min-height: 74px; border-radius: 10px; border: 1px solid var(--line);
      padding: 4px 4px 5px; font-size: 13px; background: var(--surface-3); display: flex; flex-direction: column; gap: 3px;
    }
    .mp-cell.empty { border: none; background: none; }
    .mp-cell.has { background: var(--brand-soft); border-color: #e3d3b6; }
    .mp-cell .dnum { font-size: 12px; color: #8a7a66; font-weight: 600; }
    .mp-cell.sat .dnum { color: var(--brand-ink); }
    .mp-cell.sun .dnum { color: var(--danger); }
    .mp-ev {
      background: var(--surface-3); border: 1px solid var(--line); border-radius: 6px;
      padding: 3px 4px 3px 5px; font-size: 10.5px; line-height: 1.25; cursor: pointer; text-align: left;
    }
    /* 案件の種別でカードを色分け（大型＝赤／オンライン＝青／リアル＝緑）。一覧バッジと同じ考え方で、カレンダーでもひと目で分かるように。 */
    .mp-ev.ev-big    { background: #fdf5f5; border-color: #efd6d6; border-left: 3px solid #e8a0a0; }
    .mp-ev.ev-online { background: #f4f8fd; border-color: #d6e2f0; border-left: 3px solid #9bb9e0; }
    .mp-ev.ev-real   { background: #f4faf6; border-color: #d5e7db; border-left: 3px solid #9ccbaa; }
    .mp-ev:hover { filter: brightness(0.96); }
    .mp-ev .ev-name { font-weight: 700; color: var(--ink); display: block; overflow-wrap: anywhere; }
    .mp-ev .ev-pos { color: var(--muted); }
    .mp-cal-empty { color: var(--muted); font-size: 12.5px; margin: 8px 2px; }

    /* カレンダーの色の凡例 */
    .mp-cal-legend { display: flex; gap: 14px; margin: 0 0 8px; font-size: 11.5px; flex-wrap: wrap; }
    .mp-cal-legend .lg { display: inline-flex; align-items: center; gap: 5px; color: var(--muted); }
    .mp-cal-legend .lg::before { content: ''; width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
    .mp-cal-legend .lg-big::before    { background: #e8a0a0; }
    .mp-cal-legend .lg-real::before   { background: #9ccbaa; }
    .mp-cal-legend .lg-online::before { background: #9bb9e0; }

    /* リスト行の種別色（左端に色帯・カレンダーと同じ配色） */
    tr.row-big    td:first-child { box-shadow: inset 4px 0 0 #e8a0a0; }
    tr.row-online td:first-child { box-shadow: inset 4px 0 0 #9bb9e0; }
    tr.row-real   td:first-child { box-shadow: inset 4px 0 0 #9ccbaa; }

    /* アーカイブ折りたたみ */
    .arch-toggle {
      margin-top: 16px; background: none; border: none; cursor: pointer; font-family: inherit;
      font-size: 13px; font-weight: 700; color: var(--brand-dark); padding: 4px 0;
    }
    .arch-toggle:hover { color: var(--brand-ink); }
    .arch-body { display: none; margin-top: 8px; }
    .arch-body.open { display: block; }
    .arch-body tr td { color: var(--muted); }

    /* アカウント欄 */
    .set-row {
      display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;
      padding: 14px 2px; border-bottom: 1px solid var(--line);
    }
    .set-row:last-child { border-bottom: none; }
    .set-row .set-label { font-size: 14px; font-weight: 700; color: var(--ink); }
    .set-row .set-note { display: block; font-size: 12px; font-weight: 400; color: var(--muted); margin-top: 3px; }
    .acct-value { font-size: 14px; color: var(--ink); font-weight: 600; overflow-wrap: anywhere; }
    .line-btn {
      background: var(--surface-3); color: var(--brand-dark); border: 1px solid var(--line);
      border-radius: 10px; padding: 11px 16px; font-size: 14px; font-weight: 700; cursor: pointer;
      font-family: inherit;
    }
    .line-btn:hover { background: var(--surface-hover); }
    .line-btn.danger { color: var(--danger); border-color: #f0b9b9; }
    .line-btn.danger:hover { background: var(--danger-soft); }

    /* 通知のオン・オフ トグル（設定画面から移設） */
    .set-row .set-control { flex-shrink: 0; }
    .switch { position: relative; width: 46px; height: 26px; flex-shrink: 0; display: inline-block; }
    .switch input { opacity: 0; width: 0; height: 0; }
    .switch .track {
      position: absolute; inset: 0; background: #d8cfc0; border-radius: 999px;
      transition: background .15s; cursor: pointer;
    }
    .switch .track::before {
      content: ''; position: absolute; left: 3px; top: 3px; width: 20px; height: 20px;
      background: #fff; border-radius: 50%; transition: transform .15s; box-shadow: 0 1px 2px rgba(0,0,0,.2);
    }
    .switch input:checked + .track { background: var(--brand-fill); }
    .switch input:checked + .track::before { transform: translateX(20px); }
    .save-bar { display: flex; align-items: center; gap: 14px; margin-top: 16px; }
    .saved-msg { display: none; color: #2e7d32; font-weight: 700; font-size: 13px; }

    /* カレンダー一括登録モーダル */
    .cal-modal-bg {
      position: fixed; inset: 0; background: rgba(0,0,0,.4);
      display: none; align-items: center; justify-content: center; z-index: 100; padding: 16px;
    }
    .cal-modal-bg.show { display: flex; }
    .cal-modal {
      background: var(--surface-3); border-radius: 12px; max-width: 560px; width: 100%;
      max-height: 80vh; display: flex; flex-direction: column; box-shadow: 0 10px 40px rgba(0,0,0,.2);
    }
    .cal-modal-head {
      display: flex; align-items: center; gap: 8px; padding: 16px 18px; border-bottom: 1px solid var(--line);
    }
    .cal-modal-head h2 { font-size: 16px; margin: 0; }
    .cal-modal-head .spacer { flex: 1; }
    .cal-modal-close {
      background: none; border: none; font-size: 20px; cursor: pointer; color: var(--muted); line-height: 1;
    }
    .cal-modal-body { padding: 12px 18px; overflow-y: auto; }
    .cal-modal-note { font-size: 12px; color: var(--muted); margin: 0 0 10px; }
    /* マイページの上の「Googleカレンダーとの連携」（2026-12-03） */
    .gcal-top-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .gcal-top .note { font-size: 12px; color: var(--muted); }
    .bulk-row {
      display: flex; align-items: center; gap: 12px; padding: 10px 2px; border-bottom: 1px solid var(--line);
    }
    .bulk-row:last-child { border-bottom: none; }
    .bulk-date { font-size: 12.5px; font-weight: 700; color: var(--ink); white-space: nowrap; min-width: 64px; }
    .bulk-name { flex: 1; font-size: 13px; color: var(--ink); }

    /* 「できること・やってみたいこと」＝項目名を左、入力を右に並べる2列。
       ⚠ 左の列は 180px 固定にせず max-content で詰める。項目名が長いので、
          固定にすると狭い画面で入力欄がつぶれる（マスタ管理で実際に潰れた）。 */
    .mp-prof-grid { display: grid; grid-template-columns: minmax(0, max-content) minmax(0, 1fr); gap: 12px 16px; align-items: start; }
    .mp-prof-key { font-size: 13px; font-weight: 700; color: var(--ink); padding-top: 7px; }
    .mp-prof-val { min-width: 0; }
    .mp-prof-val input[type="text"], .mp-prof-val select, .mp-prof-val textarea { width: 100%; max-width: 420px; }
    .mp-prof-hint { display: block; margin-top: 4px; font-size: 12px; color: var(--muted, #8a8a8a); }
    .mp-prof-checks { display: flex; flex-wrap: wrap; gap: 6px 16px; }
    .mp-prof-checks label { display: inline-flex; align-items: center; gap: 6px; font-size: 13.5px; font-weight: 400; }
    .mp-prof-checks input { width: auto; }

    /* =====================================================================
       スマホ表示（幅720px以下）だけに効く指定。ここから下しか触っていないので、
       PCの見た目は今までと1ピクセルも変わりません。
       共通の土台（/ecs/style.css の同じ幅の指定）で表・メニュー・入力欄などは
       すでに対応済みなので、ここでは「この画面だけが持っている作り」で
       375pxの画面からはみ出す・押しにくい所だけを直しています。
       ===================================================================== */
    @media (max-width: 720px) {

      /* パネルの左右の余白を2pxずつ削って、中身に使える幅を少しでも増やす */
      .mp-wrap.panel { padding: 12px; }

      /* 「できること・やってみたいこと」は、スマホでは2列にすると入力欄がつぶれるので縦に積む。
         ⚠ 入力欄の文字は16px以上（下回るとiPhoneが勝手に拡大して戻らない）。 */
      .mp-prof-grid { grid-template-columns: 1fr; gap: 4px 0; }
      .mp-prof-key { padding-top: 10px; }
      .mp-prof-val input[type="text"], .mp-prof-val select, .mp-prof-val textarea { max-width: none; font-size: 16px; }

      /* プロフィール欄：名前の枠が「最低180px」のままだと、丸アイコン＋余白と合わせて
         375pxの画面では横にはみ出すので、余った分だけ伸びる形に変える。 */
      .prof-card { gap: 10px; }
      .prof-main { flex: 1 1 120px; min-width: 0; overflow-wrap: anywhere; }
      .prof-name { font-size: 16px; }
      /* 2つのボタンは横幅を半分ずつ分け合って、指で押しやすい大きさにそろえる */
      .prof-card .line-btn { flex: 1 1 140px; padding: 11px 10px; font-size: 13px; }

      /* 月の絞り込み：選ぶ欄の文字が16px未満だと、iPhoneが押した瞬間に画面を勝手に
         拡大してしまう（そのあと元に戻らず操作しづらい）ので16pxにする。 */
      .mp-filter { gap: 8px; }
      .mp-filter select { flex: 1 1 150px; min-width: 0; font-size: 16px; padding: 10px 11px; }
      .mp-filter .note { flex: 1 1 100%; }   /* 説明文は折り返して次の行へ */

      /* リスト／カレンダーの切替は2つで1行を分け合う。高さも約40pxにして指で押せるように。 */
      .view-tab { flex: 1 1 0; padding: 10px 8px; }

      /* 表の中の小さなボタン（📅登録・💰収支入力）は高さ28pxほどしかなく指では押しにくいので大きくする。
         表は横になぞってスクロールできるので、少し広がってもページ自体ははみ出さない。 */
      .tbl .cal-btn,
      .tbl .fin-btn { padding: 9px 12px; font-size: 12.5px; }

      /* アーカイブの開閉は文字だけで当たり判定が薄いので、上下に余白を足して押しやすくする */
      .arch-toggle { padding: 10px 0; margin-top: 12px; }

      /* --- カレンダー表示 ---
         曜日がタテにそろって見えることがこの表の価値なので、7列は絶対に崩さない。
         そのかわりマス目の余白・文字を小さくして、375pxでも7列が収まるようにする。 */
      .mp-cal-grid { gap: 3px; }
      /* マス目は既定だと「中身の最小幅」より縮まない＝長い案件名があると7列が画面をはみ出す。
         それを止めるための指定（はみ出す代わりに中で折り返す）。 */
      .mp-cal-grid > * { min-width: 0; }
      .mp-cal-grid .dow { font-size: 10.5px; padding-bottom: 2px; }
      .mp-cell { min-height: 58px; padding: 2px; font-size: 11px; gap: 2px; border-radius: 7px; }
      .mp-cell .dnum { font-size: 10.5px; }
      /* 1マスが約43px幅しかないので案件カードは最小限に。ただし押せる高さ（26px）は残す。 */
      .mp-ev { font-size: 9px; line-height: 1.2; padding: 3px 2px 3px 3px; min-height: 26px; border-radius: 4px; overflow-wrap: anywhere; }
      .mp-ev .ev-pos { display: block; overflow-wrap: anywhere; }
      .mp-cal-legend { gap: 10px; }

      /* 通知設定・アカウントの行：説明文とボタンを横に並べると、375pxでは
         ボタンに押されて文字が3〜4行に折れて読みにくいので、上下に積む。 */
      .set-row { flex-direction: column; align-items: stretch; gap: 8px; padding: 12px 0; }
      .set-row .set-control { align-self: flex-start; }
      .set-row .line-btn { width: 100%; }   /* 端まで伸ばして押しやすく */

      /* --- 「今後をまとめて登録」の小窓（モーダル） --- */
      /* 中身が画面より縦に長くなっても、小窓ごと上下にスクロールして最後まで読めるようにする */
      .cal-modal-bg { padding: 10px; align-items: flex-start; overflow-y: auto; }
      .cal-modal { max-width: 100%; max-height: calc(100vh - 20px); border-radius: 10px; }
      .cal-modal-head { padding: 10px 12px; }
      .cal-modal-head h2 { font-size: 14px; }
      /* ×は文字だけだと当たり判定が小さくて閉じられないので、指で押せる四角にする */
      .cal-modal-close { width: 40px; height: 40px; font-size: 24px; flex-shrink: 0; }
      .cal-modal-body { padding: 10px 12px; }
      /* 日付・案件名・登録ボタンを1行に並べると横にはみ出すので、
         ボタンだけ下の行に回して幅いっぱいにする（押し間違いも減る）。 */
      .bulk-row { flex-wrap: wrap; gap: 6px 10px; padding: 10px 0; }
      .bulk-date { min-width: 0; }
      .bulk-name { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
      .bulk-row .cal-btn { flex: 0 0 100%; text-align: center; padding: 11px 12px; font-size: 13px; }
    }

    /* =====================================================================
       黒ベース（ダークモード）用の色の上書き。
       この画面は白い面・淡い色の帯を直に書いているので、黒地だと読めない。
       意味の色（大型＝赤／オンライン＝青／リアル＝緑）はそのままに、
       「暗い面＋明るい文字」へ置き換えるだけ。形・大きさは変えない。
       ===================================================================== */
    /* 所属バッジ */
    html[data-theme="dark"] .dept.plan { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .dept.sales { background: var(--ok-soft); color: var(--ok-ink); }
    html[data-theme="dark"] .dept.creative { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .dept.other { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .dept.none { background: var(--surface-2); color: var(--muted); }

    /* 月の絞り込み */
    html[data-theme="dark"] .mp-filter select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }

    /* 役割タグ・案件の特徴バッジ */
    html[data-theme="dark"] .role-tag { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .role-tag.sd { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .role-tag.mc { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .mtag.big { background: var(--danger-soft); color: var(--danger-ink); }
    html[data-theme="dark"] .mtag.stay { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .mtag.yobi { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .mtag.reha { background: var(--accent2-soft); color: #b8a6f5; }

    /* 表の中のボタン */
    html[data-theme="dark"] .fin-btn { background: var(--surface-3); color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .fin-btn:hover { background: var(--warn-soft); }
    html[data-theme="dark"] .cal-btn { background: var(--surface-3); }
    html[data-theme="dark"] .cal-btn:hover { background: var(--surface-hover); }

    /* リスト／カレンダー 切替 */
    html[data-theme="dark"] .view-tab { background: var(--panel); color: var(--ink); }
    html[data-theme="dark"] .view-tab.active { color: #ffffff; }

    /* カレンダー */
    html[data-theme="dark"] .mp-cell { background: var(--panel); }
    html[data-theme="dark"] .mp-cell.has { border-color: var(--warn-line); }
    html[data-theme="dark"] .mp-cell .dnum { color: var(--muted); }
    html[data-theme="dark"] .mp-ev { background: var(--surface-2); }
    /* 左の色帯（種別の目印）は明るいままにする＝ここで種別を見分けているため。 */
    html[data-theme="dark"] .mp-ev.ev-big { background: var(--danger-soft); border-color: var(--danger-line); border-left-color: #e8a0a0; }
    html[data-theme="dark"] .mp-ev.ev-online { background: var(--info-soft); border-color: var(--info-line); border-left-color: #9bb9e0; }
    html[data-theme="dark"] .mp-ev.ev-real { background: var(--ok-soft); border-color: var(--ok-line); border-left-color: #9ccbaa; }
    /* 黒地では「暗くする」ホバーだと変化が見えないので、明るくする向きにそろえる。 */
    html[data-theme="dark"] .mp-ev:hover { filter: brightness(1.3); }
    /* 前泊・後泊（本番の前の日・次の日）。スタッフ画面の jc-stay と同じく点線（2026-11-02）。 */
    .mp-ev.ev-stay { display: block; text-decoration: none; color: inherit; border-style: dashed; border-left-width: 1px; }

    /* アカウント欄・通知トグル */
    html[data-theme="dark"] .line-btn { background: var(--surface-3); }
    html[data-theme="dark"] .line-btn:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .line-btn.danger { border-color: var(--danger-line); }
    html[data-theme="dark"] .switch .track { background: var(--field-line); }
    /* 黒テーマでオン・オフの見分けがつかない（小沼さん 12/2）＝黒のときだけ、オフはつまみを暗い灰色に・オンは緑の地に白いつまみ＋文字「ON」「OFF」。 */
    html[data-theme="dark"] .switch .track::before { background: var(--muted-dim); }
    html[data-theme="dark"] .switch input:checked + .track { background: #2e9e6b; }
    html[data-theme="dark"] .switch input:checked + .track::before { background: #fff; }
    html[data-theme="dark"] .switch .track::after {
      content: 'OFF'; position: absolute; right: 5px; top: 0; line-height: 26px;
      font-size: 9px; font-weight: 700; color: var(--muted);
    }
    html[data-theme="dark"] .switch input:checked + .track::after { content: 'ON'; right: auto; left: 6px; color: #fff; }
    html[data-theme="dark"] .saved-msg { color: var(--ok-ink); }

    /* 「今後をまとめて登録」の小窓 */
    html[data-theme="dark"] .cal-modal { background: var(--panel); }

    /* HTMLに直接書かれた色（style="..."）は、ふつうのCSSでは上書きできないので
       「その色を含むもの」を名指しして !important で読み替える。
       黒のときだけに効かせるので、いまの明るい画面の見た目は変わらない。 */
    html[data-theme="dark"] [style*="#e7f6ec"] { background: var(--ok-soft) !important; color: var(--ok-ink) !important; border-color: var(--ok-line) !important; }  /* 登録できたときの緑の帯 */
    html[data-theme="dark"] [style*="#fdecec"] { background: var(--danger-soft) !important; color: var(--danger-ink) !important; border-color: var(--danger-line) !important; }  /* 未記入・エラーの赤い帯 */

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
       ⚠ 既定（ベージュ）の見た目は変えない。 */

    /* 名前の丸・所属バッジ＝意味のない橙・茶はグレーへ（イベプラ＝青／セールス＝緑／
       クリエイティブ＝紫は意味があるので残す） */
    html[data-theme="orange"] .prof-avatar { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .dept.other { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .dept.none { background: var(--surface-2); color: var(--muted-dim); }

    /* 役割タグ・特徴バッジ。⚠ 種別（大型＝赤／オンライン＝青／リアル＝緑）と
       予備日・リハの色は意味があるので変えない。 */
    html[data-theme="orange"] .role-tag.mc { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .mtag.stay { background: var(--chip-bg); color: var(--chip-ink); }

    /* 収支入力は「警告」ではなくふつうの操作なので、ふつうのボタンに戻す */
    html[data-theme="orange"] .fin-btn { color: var(--ink); border-color: var(--field-line); }
    html[data-theme="orange"] .fin-btn:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .cal-btn:hover { background: var(--surface-hover); }
    /* ⚠ :not(.danger) を付ける＝解除など赤いボタンのホバー（薄赤）を消さないため */
    html[data-theme="orange"] .line-btn:not(.danger):hover { background: var(--surface-hover); }

    /* リスト／カレンダーの切替。
       ⚠ :not(.active) を付ける＝選んでいる側（オレンジの面＋白文字）の字を消さないため */
    html[data-theme="orange"] .view-tab:not(.active) { color: var(--chip-ink); }

    /* カレンダー。土曜は青（橙の文字だと「仮」と読み違える。日曜の赤と対にする）。
       予定が入っているマスは、中の案件カードが種別の色を持っているので、
       マスの地はうっすらグレーで足りる（橙を広い面に敷かない）。 */
    html[data-theme="orange"] .mp-cal-grid .dow.sat,
    html[data-theme="orange"] .mp-cell.sat .dnum { color: #2f6fb3; }
    html[data-theme="orange"] .mp-cell.has { background: var(--surface-2); border-color: var(--field-line); }
    /* ⚠ 土曜・日曜のマスは除く（青・赤の日付が灰色になってしまうため） */
    html[data-theme="orange"] .mp-cell:not(.sat):not(.sun) .dnum { color: var(--muted-dim); }

    /* 通知のオン・オフ（切ってあるときの下地） */
    html[data-theme="orange"] .switch .track { background: #d1d5db; }
  </style>
@endverbatim
@endpush

@section('content')
@verbatim
      <div class="mock-note">この画面は登録済みのデータ（DB）から、<b>ログインしているあなたの案件</b>を表示しています。</div>

      <!-- プロフィール -->
      <div class="panel mp-wrap">
        <div class="prof-card">
          <!-- ⚠ 名前・メールは下のJS（fillProfile）が本人の値を入れる。ここに見本の値を書かない
               （「馬」「baba@…」が残っていて、開くたび一瞬 別の人に見えていた＝2026-10-15 FBシートNo.25）。 -->
          <div class="prof-avatar" id="profAvatar"></div>
          <div class="prof-main">
            <div class="prof-name"><span id="profName">—</span> さん <span class="dept none" id="profDept">未設定</span></div>
            <div class="prof-sub"><span id="profEmail"></span></div>
          </div>
          <button class="line-btn" onclick="location.href='/mypage-finance'">💰 収支を入力する</button>
          <a class="line-btn" href="/profile" style="text-decoration:none; display:inline-block;">氏名・所属などを編集</a>
        </div>
      </div>

      <!-- Googleカレンダーとの連携（2026-12-03 小沼さん「Google連携するところがわかりづらい」）。
           ⚠ 以前は「📅 今後をまとめて登録」を開いた中にしかボタンが無かった。ほかの画面の「マイページで連携して」もここを指す。
           中身は renderGcalTop() が状態（未連携／連携中／準備中）で切り替える。 -->
      <div class="panel mp-wrap gcal-top" id="gcalTop" style="margin-top:12px; display:none;"></div>

      <!-- 月の絞り込み -->
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="mp-filter">
          <label for="monthFilter">月で絞り込み：</label>
          <!-- 左右のボタンでも月を移動（2026-12-16 babaさん🐞「カレンダーアプリのように」）。正本 shiftMonth()。 -->
          <button type="button" class="mp-mon-btn" onclick="shiftMonth(-1)" title="前の月">‹</button>
          <select id="monthFilter" onchange="render()"></select>
          <button type="button" class="mp-mon-btn" onclick="shiftMonth(1)" title="次の月">›</button>
          <span class="note">「アサインされた案件」「営業担当の案件」の両方に効きます</span>
        </div>
      </div>

      <!-- ① アサインされた案件 -->
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head">
          <h2>アサインされた案件</h2>
          <div class="spacer"></div>
          <button class="btn primary sm" onclick="openBulkCal()">📅 今後をまとめて登録</button>
        </div>
        <p class="sec-count">自分が現場メンバー（ディレクター等）としてアサインされた案件です。<span id="asgCount"></span></p>

        <!-- リスト／カレンダー 切替 -->
        <div class="view-tabs">
          <button class="view-tab active" id="asgTabList" onclick="switchAsgView('list')">📋 リスト表示</button>
          <button class="view-tab" id="asgTabCal" onclick="switchAsgView('cal')">📅 カレンダー表示</button>
        </div>

        <!-- リスト表示 -->
        <div id="asgListView">
          <table class="tbl">
            <thead>
              <tr><th>日程</th><th>案件名</th><th>自分のポジション</th><th>集合・解散</th><th>会場</th><th>状況</th><th>操作</th></tr>
            </thead>
            <tbody id="asgBody"></tbody>
          </table>
          <p class="empty-note" id="asgEmpty" style="display:none;">この月にアサインされた案件はありません。</p>
        </div>

        <!-- カレンダー表示 -->
        <div class="mp-cal" id="asgCalView">
          <div class="mp-cal-nav">
            <button type="button" class="mp-mon-btn" onclick="shiftMonth(-1)">‹ 前の月</button>
            <strong id="asgCalTitle"></strong>
            <button type="button" class="mp-mon-btn" onclick="shiftMonth(1)">次の月 ›</button>
          </div>
          <div class="mp-cal-legend">
            <span class="lg lg-big">大型</span>
            <span class="lg lg-real">リアル</span>
            <span class="lg lg-online">オンライン</span>
          </div>
          <div class="mp-cal-grid" id="asgCalGrid"></div>
          <p class="mp-cal-empty" id="asgCalEmpty" style="display:none;">この月にアサインされた案件はありません。</p>
        </div>

        <button class="arch-toggle" id="asgArchBtn" onclick="toggleArch('asg')">▸ アーカイブ（終了した案件） <span id="asgArchCnt"></span></button>
        <div class="arch-body" id="asgArch">
          <table class="tbl">
            <thead>
              <tr><th>日程</th><th>案件名</th><th>自分のポジション</th><th>集合・解散</th><th>会場</th><th>状況</th><th>操作</th></tr>
            </thead>
            <tbody id="asgArchBody"></tbody>
          </table>
          <p class="empty-note" id="asgArchEmpty" style="display:none;">アーカイブはありません。</p>
        </div>
      </div>

@endverbatim
{{-- 自分が物品担当の案件（2026-11-30）。「アサインされた案件」と「営業担当の案件」のあいだに出す。0件の人には出ない。
     下のSFの商談と同じく、ここだけ区間をいったん閉じて開き直している。 --}}
@include('partials.my_goods')
@verbatim

      <!-- ② 営業担当の案件 -->
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>営業担当の案件</h2></div>
        <p class="sec-count">自分が営業担当（セールス）として登録した案件です。<span id="salCount"></span></p>
@endverbatim
{{-- SFから届いた自分あての商談（2026-11-20）。営業担当の案件の見出しのすぐ下・一覧の上に出す。
     ここだけ「verbatim区間」をいったん閉じている（区間の中だと Blade が動かないため）。前後で区間を閉じ・開き直している。
     ⚠ このコメントにアットマーク付きで verbatim と書かない（コメントの中でも区間の始まりと読まれて画面が消える）。 --}}
@include('partials.sf_my_inbox')
@verbatim

        <table class="tbl">
          <thead>
            <tr><th>日程</th><th>案件名</th><th>ディレクター</th><th>集合・解散</th><th>会場</th><th>状況</th><th>操作</th></tr>
          </thead>
          <tbody id="salBody"></tbody>
        </table>
        <p class="empty-note" id="salEmpty" style="display:none;">この月に営業担当の案件はありません。</p>

        <button class="arch-toggle" id="salArchBtn" onclick="toggleArch('sal')">▸ アーカイブ（終了した案件） <span id="salArchCnt"></span></button>
        <div class="arch-body" id="salArch">
          <table class="tbl">
            <thead>
              <tr><th>日程</th><th>案件名</th><th>ディレクター</th><th>集合・解散</th><th>会場</th><th>状況</th><th>操作</th></tr>
            </thead>
            <tbody id="salArchBody"></tbody>
          </table>
          <p class="empty-note" id="salArchEmpty" style="display:none;">アーカイブはありません。</p>
        </div>
      </div>

      <p class="muted" style="font-size:11.5px; margin:0 0 4px; max-width:960px;">
        ※ 「アサインされた案件」は、登録済みのアサイン（DB）から自動で表示しています（ログインしているあなたの分）。「営業担当」も案件の営業担当から自動で抽出しています。
      </p>

@endverbatim
{{-- 新人スタッフの初回フォロー所感（F-014・2026-12-22）。区間の中だと Blade が動かないので、前後で区間を閉じ・開き直している（中身は partials/first_follow）。 --}}
@include('partials.first_follow')
@verbatim

      <!-- 通知設定（個人ごと・設定画面から移設） -->
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>通知設定</h2></div>
        <p class="sec-count">あなたへの通知のオン・オフです（この設定はあなた個人に適用されます）。</p>

        <div class="set-row">
          <div>
            <span class="set-label">新人の初回フォロー所感が共有されたとき</span>
            <span class="set-note">新人スタッフが初めて入った案件で、社員がこのマイページの「🌱 新人スタッフの初回フォロー所感」に書いて共有したらお知らせします（F-014）。</span>
          </div>
          <div class="set-control">
            <label class="switch"><input type="checkbox" id="ntFollow"><span class="track"></span></label>
          </div>
        </div>

        <div class="set-row">
          <div>
            <span class="set-label">案件のアサインが確定したとき</span>
            <span class="set-note">あなたがD（ディレクター）の案件で、アサイン状況が「確定」になったらお知らせします。</span>
          </div>
          <div class="set-control">
            <label class="switch"><input type="checkbox" id="ntAssign"><span class="track"></span></label>
          </div>
        </div>

        <div class="set-row">
          <div>
            <span class="set-label">エントリー（応募）の締切が近いとき</span>
            <span class="set-note">あなたがDの追加案件で、エントリーの締切（公開日＋3日）の当日の朝9時に、まだ人が足りなければお知らせします。</span>
          </div>
          <div class="set-control">
            <label class="switch"><input type="checkbox" id="ntDeadline"><span class="track"></span></label>
          </div>
        </div>

        <div class="save-bar">
          <button class="btn primary sm" onclick="saveNotify()">この内容で保存する</button>
          <span class="saved-msg" id="ntSaved">✓ 保存しました</span>
        </div>
        <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
          ※ お知らせは、チャットワークの「ECS連絡」の部屋に届きます。オンにした人だけに To（メンション）が付きます（名簿にチャットワークIDが入っている人だけ）。オンの人がいなければ送りません。
        </p>
      </div>

@endverbatim

      {{-- ここから：本人の申告6項目を、この場で選んで保存できる欄（2026-08-31 baba要望）。

           なぜここに置くか＝6項目を足したものの、入れる場所が
           「マイページ →『プロフィールを編集』→ 下までスクロール」しか無く、**社員が気づけなかった**。
           いちばんよく開くマイページで、開いた瞬間に見えて、その場で直せるようにする。

           ⚠ この欄の保存先は `/profile/extras`（`/profile` ではない）。
             `/profile` は「フォームに出ている項目を全部書き換える」作りなので、
             ここから送ると**氏名や身長まで空で上書きされる**。
           ⚠ 保存のしかた・選択肢の正本は App\Support\ProfileExtras と ProfileOptions。
             ここに選択肢を直書きしない（画面ごとに増やすと必ず食い違う）。
           ⚠ この区間は「そのまま出す区間」の外に出してある。中に入れると差し込みの記号が
             そのまま画面に出てしまう（過去に4回踏んだ罠）。
           ⚠ このコメントの中にも、Blade の命令名や差し込みの記号を書かないこと
             （コメントの中でも先に解釈されて画面が真っ白になる。今まさに1回踏んだ）。 --}}
      @php($me = Auth::user())
      @php($extras = \App\Support\ProfileExtras::of($me))

      {{-- 画面の色（テーマ）＝人ごとに選べる（2026-09-09 baba要望）。
           ⚠ ふつうのフォームで送る（JavaScript を使わない）＝押した瞬間に保存され、画面もその色で開き直る。
           ⚠ 選択肢も説明も App\Support\Themes が正本。色そのものは public/ecs/style.css。
             どちらもここに書き写さない（2か所に分かれると必ず食い違う）。
           ⚠ この欄は「そのまま出す区間」の外に置くこと。中に入れると差し込みの記号がそのまま画面に出る
             （2026-09-09 に1回踏んだ。上のプロフィール欄と同じ罠）。 --}}
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>画面の色</h2></div>
        <p class="sec-count">好きな色を選べます（あなただけに適用されます。会社のPCでもスマホでも同じ色になります）。</p>
        <form method="POST" action="{{ route('theme.save') }}" style="padding:10px 14px 14px;">
          @csrf
          @foreach (\App\Support\Themes::OPTIONS as $value => $label)
            <label style="display:flex; align-items:flex-start; gap:8px; padding:7px 0; cursor:pointer;">
              <input type="radio" name="theme" value="{{ $value }}"
                     {{ \App\Support\Themes::of($me) === $value ? 'checked' : '' }}>
              <span>
                <b>{{ $label }}</b><br>
                <span class="muted" style="font-size:11.5px;">{{ \App\Support\Themes::NOTES[$value] ?? '' }}</span>
              </span>
            </label>
          @endforeach
          <button type="submit" class="btn primary" style="margin-top:8px;">この色にする</button>
        </form>
        {{-- 黒ベースは 2026-09-09 に全画面を整えて「選べる色」にした（baba「全画面進めてOK」）。
             ⚠ 見た目で気になるところがあれば直せる＝色を決めている場所は public/ecs/style.css の1か所。 --}}
        <div style="padding:0 14px 14px;">
          <p class="muted" style="font-size:11.5px; margin:0;">
            ※ 選んだ色は<b>あなたの画面だけ</b>変わります（他の方の画面は変わりません）。<br>
            ※ 見にくいところがあれば教えてください。色は1か所にまとめてあるので直せます。
          </p>
        </div>
      </div>

      {{-- カレンダーの「週のはじまり」＝人ごとに選べる（2026-09-15 baba要望）。
           画面の色と同じ作り（ふつうのフォームで送る＝押した瞬間に保存される）。
           ⚠ 選択肢も説明も App\Support\WeekStart が正本。ここに書き写さない。 --}}
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>カレンダーの並び</h2></div>
        <p class="sec-count">カレンダーを「日曜から」始めるか「月曜から」始めるかを選べます（あなたの画面だけ変わります）。</p>
        <form method="POST" action="{{ route('week-start.save') }}" style="padding:10px 14px 14px;">
          @csrf
          @foreach (\App\Support\WeekStart::OPTIONS as $value => $label)
            <label style="display:flex; align-items:flex-start; gap:8px; padding:7px 0; cursor:pointer;">
              <input type="radio" name="week_start" value="{{ $value }}"
                     {{ \App\Support\WeekStart::of($me) === $value ? 'checked' : '' }}>
              <span>
                <b>{{ $label }}</b><br>
                <span class="muted" style="font-size:11.5px;">{{ \App\Support\WeekStart::NOTES[$value] ?? '' }}</span>
              </span>
            </label>
          @endforeach
          <button type="submit" class="btn primary" style="margin-top:8px;">この並びにする</button>
        </form>
        <div style="padding:0 14px 14px;">
          <p class="muted" style="font-size:11.5px; margin:0;">
            ※ 効くのは<b>マイページのカレンダー・社員の出勤可能日・スタッフ画面の稼働希望</b>です。<br>
            ※ これまで画面によって並びが違っていました（社員の出勤可能日だけ月曜はじまり）。ここで1つにそろえられます。
          </p>
        </div>
      </div>

      @if (session('status'))
        <div class="panel mp-wrap" style="margin-top:12px; background:#e7f6ec; color:#166534; border-color:#b7e0c2; font-size:13px; padding:12px 14px;">
          {{ session('status') }}
        </div>
      @endif

      @if ($errors->any())
        <div class="panel mp-wrap" style="margin-top:12px; background:#fdecec; color:#b91c1c; border-color:#f3c0c0; font-size:13px; padding:12px 14px;">
          {{ $errors->first() }}
        </div>
      @endif

      {{-- 氏名・所属・身長など（2026-09-01 baba要望「本人の情報は本人がマイページから直せるように」）。

           ⚠ とくに入社年月日は、これまで初回の初期設定でしか入れられず、
             間違えても本人が直せなかった（生年月日を入れてしまった方が出た）。
           ⚠ 保存先は `/profile/basic`。`/profile` へ送ると、この画面に出していない欄
             （スタッフの一言アピール等）まで空で上書きされる。
           ⚠ 入力欄はマイプロフィールと**同じ共通部品**（書き写すと片方だけ直して食い違う）。 --}}
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>氏名・所属・身長など</h2></div>
        <p class="sec-count">名簿に出るあなたの情報です。当日の衣装の準備や、リマインドの宛先に使います。<b>いつでも直せます。</b></p>

        <form method="POST" action="/profile/basic" style="padding:4px 2px 2px; max-width:560px;">
          @csrf
          @include('partials.profile_basic_fields')
          <div style="margin-top:16px;">
            <button class="btn primary" type="submit">保存する</button>
          </div>
        </form>
      </div>

      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head">
          <h2>できること・やってみたいこと</h2>
          @if (\App\Support\ProfileExtras::isEmpty(Auth::user()))
            <span style="margin-left:8px; background:#fdecec; color:#b91c1c; border:1px solid #f3c0c0; border-radius:999px; padding:2px 10px; font-size:12px;">未記入</span>
          @endif
        </div>
        <p class="sec-count">
          アサインを決めるときの材料です。車を出せる人・英語で対応できる人を、その都度聞いて回らなくて済むようにします。
          <b>いつでも直せます。</b>
        </p>

        <form method="POST" action="/profile/extras" style="padding:4px 2px 2px;">
          @csrf

          <div class="mp-prof-grid">
            <label class="mp-prof-key" for="pxDriving">運転</label>
            <div class="mp-prof-val">
              <select id="pxDriving" name="driving_level">
                @foreach (\App\Support\ProfileOptions::drivingChoices() as $opt)
                  <option value="{{ $opt }}" @selected(($extras['driving_level'] ?: \App\Support\ProfileOptions::NONE) === $opt)>{{ $opt }}</option>
                @endforeach
              </select>
              <span class="mp-prof-hint">機材を積むハイエースを運転できるかどうかで、当日の車の手配が変わります。</span>
            </div>

            <label class="mp-prof-key" for="pxEnglish">英語</label>
            <div class="mp-prof-val">
              <select id="pxEnglish" name="english_level">
                @foreach (\App\Support\ProfileOptions::englishChoices() as $opt)
                  <option value="{{ $opt }}" @selected(($extras['english_level'] ?: \App\Support\ProfileOptions::NONE) === $opt)>{{ $opt }}</option>
                @endforeach
              </select>
              <span class="mp-prof-hint">英語で進行・対応する案件のときに参考にします。</span>
            </div>

            <label class="mp-prof-key" for="pxLang">その他話せる言語</label>
            <div class="mp-prof-val">
              <input type="text" id="pxLang" name="other_languages" value="{{ $extras['other_languages'] }}"
                     placeholder="例）中国語（日常会話）・韓国語（片言）">
            </div>

            <span class="mp-prof-key">チャレンジしたいポジション</span>
            <div class="mp-prof-val">
              {{-- ⚠ 「この欄を送りました」の印。チェックは選んだものしか送られないので、
                   印が無いと全部外した状態を保存できない（一度入れたら消せない画面になる）。 --}}
              <input type="hidden" name="challenge_positions_sent" value="1">
              <div class="mp-prof-checks">
                @foreach (\App\Support\ProfileOptions::CHALLENGE_POSITIONS as $opt)
                  <label><input type="checkbox" name="challenge_positions[]" value="{{ $opt }}"
                                @checked(in_array($opt, $extras['challenge_positions'], true))> {{ $opt }}</label>
                @endforeach
              </div>
              <span class="mp-prof-hint">今できるかどうかは気にせず、やってみたいものを選んでください。次に任せる役割を決めるときの参考にします。</span>
            </div>

            <span class="mp-prof-key">日常で使っているオンラインツール</span>
            <div class="mp-prof-val">
              <input type="hidden" name="online_tools_sent" value="1">
              <div class="mp-prof-checks">
                @foreach (\App\Support\ProfileOptions::ONLINE_TOOLS as $opt)
                  <label><input type="checkbox" name="online_tools[]" value="{{ $opt }}"
                                @checked(in_array($opt, $extras['online_tools'], true))> {{ $opt }}</label>
                @endforeach
              </div>
              <input type="text" name="online_tools_other" value="{{ $extras['online_tools_other'] }}"
                     placeholder="上に無いものがあれば（例）Miro・Figma" style="margin-top:6px;">
            </div>

            <label class="mp-prof-key" for="pxNote">その他備考</label>
            <div class="mp-prof-val">
              <textarea id="pxNote" name="profile_note" rows="2"
                        placeholder="例）運転練習中です。簡単な動画編集ができます。">{{ $extras['profile_note'] }}</textarea>
            </div>
          </div>

          <div style="margin-top:12px;">
            <button class="btn primary" type="submit">保存する</button>
            <span class="mp-prof-hint" style="margin-left:10px;">
              氏名・所属・身長などは、上のカードの「氏名・所属などを編集」から直せます。
            </span>
          </div>
        </form>
      </div>
@verbatim

      <!-- アカウント -->
      <div class="panel mp-wrap" style="margin-top:12px;">
        <div class="panel-head"><h2>アカウント</h2></div>

        <div class="set-row">
          <div>
            <span class="set-label">ログイン中のメールアドレス</span>
            <span class="set-note">ログインに使うメールアドレスです。</span>
          </div>
          <div><span class="acct-value" id="acctEmail"></span></div>
        </div>

        <div class="set-row">
          <div>
            <span class="set-label">パスワード</span>
            <span class="set-note">定期的な変更をおすすめします。</span>
          </div>
          <div><a class="line-btn" href="/password" style="text-decoration:none; display:inline-block;">パスワードを変更する</a></div>
        </div>
@endverbatim

        {{-- 2段階認証でおぼえた端末の解除（2026-09-03）。
             ログアウトしてもおぼえたままにする方針なので、自分で切り離せる道をここに置く。
             ⚠ この辺りは「そのまま出す区間」の中なので、いったん閉じて、
                この段落の終わりでまた開き直している（閉じ忘れるとボタンが動かない）。 --}}
        @if (session('status') === 'device-forgotten')
          <div style="background:#e7f6ec; color:#166534; border:1px solid #b7e0c2; border-radius:10px; padding:10px 13px; font-size:13px; margin:10px 0;">
            この端末の記憶を解除しました。次にログインしたときは、確認コードの入力が必要になります。
          </div>
        @endif

        <div class="set-row">
          <div>
            <span class="set-label">2段階認証（この端末の記憶）</span>
            <span class="set-note">コード入力のときに「次回から省略する」にチェックを入れた端末は、30日間コードを聞かれません。解除すると次回からまた聞かれます。</span>
          </div>
          <div>
            <form method="POST" action="/device/forget" style="margin:0;"
                  onsubmit="return confirm('この端末の記憶を解除します。次にログインしたときは確認コードの入力が必要になります。よろしいですか？');">
              @csrf
              <button class="line-btn" type="submit">この端末の記憶を解除する</button>
            </form>
          </div>
        </div>
@verbatim

        <div class="set-row">
          <div>
            <span class="set-label">ログアウト</span>
            <span class="set-note">この端末からサインアウトします。</span>
          </div>
          <div><button class="line-btn danger" onclick="doLogout()">ログアウト</button></div>
        </div>
      </div>

      <!-- カレンダー一括登録モーダル -->
      <div class="cal-modal-bg" id="bulkBg">
        <div class="cal-modal">
          <div class="cal-modal-head">
            <h2>📅 今後の案件をカレンダーに登録</h2>
            <div class="spacer"></div>
            <button class="cal-modal-close" onclick="closeBulkCal()" aria-label="閉じる">×</button>
          </div>
          <div class="cal-modal-body">
            <!-- 全部まとめて登録（2026-11-02）。Googleカレンダーに直接書く（baba決定）。中身は renderGcalBox() が状態で切り替える。
                 予定の組み立ての正本＝App\Support\MyCalendarEvents（サーバー）。 -->
            <div class="cal-bulk-all" id="gcalBox"></div>
            <p class="cal-modal-note" style="margin-top:8px;">
              案件ごとに「<b>移動</b>（集合の1時間前〜集合）」「<b>【役割】_コンテンツ_顧客</b>（集合〜解散）」「<b>移動</b>（解散〜1時間後）」の3つ、前泊・後泊がある案件はその日も入ります。集合・解散の時間が決まっていない案件は終日で入ります（移動は入りません）。
              何回押しても同じ予定は重なりません（上書きします）。アサインが外れた案件の予定は消します（自分で入れた予定には触りません）。
            </p>
            <p class="cal-modal-note">1件ずつ入れたいときは、各案件の「登録」を押してください。Googleカレンダーの予定追加画面が入力済みで開きます（時間は集合〜解散。移動は入りません）。</p>
            <div id="bulkList"></div>
          </div>
        </div>
      </div>
@endverbatim
@endsection

@push('scripts')
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
<script>
  // DB（MyPageController）から渡したデータ。ここが唯一の表示元＝見本には戻さない。
  // ・ECS_ME      … ログイン中の社員（名前・メール・部署）
  // ・MY_ASSIGN_DB … 自分のアサイン（案件ID→ポジション）。assignments 由来
  // ・ECS_CASES_DB … 全案件（projects 由来。cases.js と同じ形）
  window.ECS_ME = @json($me);
  window.MY_ASSIGN_DB = @json($myAssign);
  window.ECS_CASES_DB = @json($cases);
  // 通知設定（自分の people.notify_settings。無ければ全オフ）。ロード時のトグル復元に使う。
  window.ECS_NOTIFY = @json($notify);
  // 保存（POST /mypage/notify）で使う合言葉（CSRFトークン）。
  window.ECS_CSRF = '{{ csrf_token() }}';
  // 役割コード（D/SD/MC…）→ 表示ラベル（「D（ディレクター）」等）の正本。暗号表示を避けるため。
  window.ROLE_LABELS = @json(\App\Support\AssignmentRole::LABELS);
  // 前泊・後泊と数える言葉（正本＝App\Support\Lodging）。Googleカレンダーに前泊・後泊も登録する用（2026-11-02）。
  // Googleカレンダーとの連携の状態（2026-11-02）。{configured, linked, email, syncedAt}
  window.ECS_GCAL = @json($googleCal ?? ['configured' => false, 'linked' => false, 'email' => '', 'syncedAt' => null]);
  window.ECS_PRE_STAY_WORDS = @json(\App\Support\Lodging::PRE_STAY_WORDS);
  window.ECS_POST_STAY_WORDS = @json(\App\Support\Lodging::POST_STAY_WORDS);
  // 案件は必ずDBの内容にする。0件なら0件のまま（見本 cases.js の架空案件に戻さない）。
  window.ECS_CASES = window.ECS_CASES_DB || [];
  // 「営業担当の案件」の「📅 カレンダーに登録」の状態（2026-12-01 小沼さん・FB No.33）。案件ID => {state, reason, label}
  window.ECS_CAL_STATES = @json((object) ($calStates ?? []));
  // 「営業担当の案件」の「📁 ドライブ」（2026-12-21 小沼さん）。案件ID => {url}（null＝まだ作っていない）。無い案件は出さない。
  window.ECS_DRIVE_STATES = @json((object) ($driveStates ?? []));
</script>
@include('partials.project_calendar_js')
@verbatim
<script>
  // ===== ログイン中の本人（MyPageController が Auth から渡す）=====
  // DB（window.ECS_ME）の名前。⚠ 無いときに見本の名前（baba）を入れない＝別の人の担当案件が出てしまう。
  const ME = (window.ECS_ME && window.ECS_ME.name) ? window.ECS_ME.name : '';
  const WK = ['日','月','火','水','木','金','土'];

  // 自分のアサイン（案件ID→自分のポジション）。MyPageController が assignments から作る。
  // アサインが無ければ「無い」まま。架空のアサインを見せない（本人の予定に見えてしまうため）。
  const MY_ASSIGN = window.MY_ASSIGN_DB || {};

  // off → Date
  function dateOf(off) {
    return (window.ECS_caseDate ? window.ECS_caseDate(off)
      : (function(){ var d=new Date(); d.setHours(0,0,0,0); d.setDate(d.getDate()+off); return d; })());
  }
  // off → 「7/20(日)」
  function fmtDate(off) {
    const d = dateOf(off);
    return (d.getMonth() + 1) + '/' + d.getDate() + '(' + WK[d.getDay()] + ')';
  }
  // off → 月キー「2026-07」
  function monthKey(off) {
    const d = dateOf(off);
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
  }
  // 月キー → 「2026年7月」
  function monthLabel(key) {
    const [y, m] = key.split('-');
    return y + '年' + Number(m) + '月';
  }

  function statusBadge(status) {
    const cls = status === '確定' ? 'ok' : (status === '調整中' ? 'blue' : 'amber');
    return '<span class="badge ' + cls + '">' + (status || '—') + '</span>';
  }
  // 役割コード → 短い表示（「D（ディレクター）」→「D」）。括弧内の役割名は付けない（baba要望）。
  // 軍師・サポーター／受付 は括弧が無いのでそのまま出る。
  const ROLE_LABELS = window.ROLE_LABELS || {};
  function roleLabel(code) { return (ROLE_LABELS[code] || code).replace(/（.*?）/g, ''); }
  function posTag(pos) {
    const cls = pos === 'SD' ? ' sd' : (pos === 'MC' ? ' mc' : '');
    return '<span class="role-tag' + cls + '">' + roleLabel(pos) + '</span>';
  }
  function byId(id) { return (window.ECS_CASES || []).find(c => c.id === id); }

  // カレンダーのカード色クラス：大型＝赤／オンライン＝青／リアル(ロング含む)＝緑。
  // 大型を最優先（一番目立たせたいため）。fmt は PersonalCases が real/online/long で渡す。
  function evClass(c) {
    if (c.scale === '大型') return ' ev-big';
    if (c.fmt === 'online') return ' ev-online';
    return ' ev-real';
  }
  // リスト行用の色クラス（判定はカレンダーと同じ：大型＝赤／オンライン＝青／リアル＝緑）
  function rowClass(c) {
    if (c.scale === '大型') return ' row-big';
    if (c.fmt === 'online') return ' row-online';
    return ' row-real';
  }

  // 案件の特徴バッジ（大型・前泊・予備日・リハ）。リストの案件名の後ろに付ける。
  function caseTags(c) {
    let t = '';
    if (c.scale === '大型') t += '<span class="mtag big">大型</span>';
    // 確度（Aヨミ・Bヨミ・Cヨミ）。まだ確定していない案件だと分かるように出す。確定は出さない（2026-11-20 小沼さん）。
    // 色は文字と面を決め打ち（どの画面の色でも読めるように）。SFの商談の印と同じ色。
    if (c.yomi) {
      const yc = { 'Aヨミ': ['#dbeafe', '#1e40af'], 'Bヨミ': ['#fef3c7', '#92400e'], 'Cヨミ': ['#e5e7eb', '#374151'] }[c.yomi] || ['#e5e7eb', '#374151'];
      t += '<span class="mtag" style="background:' + yc[0] + '; color:' + yc[1] + ';">' + String(c.yomi).replace(/[&<>"]/g, '') + '</span>';
    }
    // ⚠ 2026-09-15 に直した：以前は 'リハ' と比べていたが、保存される値は 'リハ日' なので
    //   リハの印が一度も出ていなかった。本番以外はそのまま印を出す形にして、
    //   種別を増やしてもここを直さなくてよいようにした（前日設営を足したため）。
    const dt = (c.dateType || '本番');
    if (dt !== '本番') {
      const cls = dt.indexOf('予備') >= 0 ? 'yobi'
                : dt.indexOf('リハ') >= 0 ? 'reha'
                : dt.indexOf('設営') >= 0 ? 'setup' : 'yobi';
      t += '<span class="mtag ' + cls + '">' + dt + '</span>';
    }
    return t;
  }
  // 宿泊バッジ＝会社名の横に出す。前泊有／後泊あり／一部前泊有／前後泊あり など「無」以外はそのまま表示。
  function lodgingTag(c) {
    const lg = (c.lodging || '').trim();
    return (lg && lg !== '無') ? '<span class="mtag stay">' + lg + '</span>' : '';
  }
  // アーカイブ／営業担当の案件をクリック → 収支入力画面へ（その案件を選んだ状態で開く）
  function goFinance(id) { location.href = '/mypage-finance?case=' + encodeURIComponent(id); }

  // データの組み立て
  function assignedCases() {
    return Object.keys(MY_ASSIGN)
      .map(id => { const c = byId(id); return c ? Object.assign({ myPos: MY_ASSIGN[id] }, c) : null; })
      .filter(c => c && !c.draft);
  }
  function salesCases() {
    return (window.ECS_CASES || []).filter(c => c.sales === ME && !c.draft);
  }

  // 月セレクトの選択肢を作る（両セクションの案件に出てくる月）
  function buildMonthOptions() {
    const keys = new Set();
    assignedCases().forEach(c => keys.add(monthKey(c.off)));
    salesCases().forEach(c => keys.add(monthKey(c.off)));
    // 並び＝今月 → これからの月（近い順）→ 過去の月（新しい順）（2026-12-15 小沼さん「2023/1からになってる」）
    const now = monthKey(0);
    const all = Array.from(keys);
    const sorted = all.filter(k => k === now)
      .concat(all.filter(k => k > now).sort())
      .concat(all.filter(k => k < now).sort().reverse());
    const sel = document.getElementById('monthFilter');
    sel.innerHTML = '<option value="">すべての月</option>' +
      sorted.map(k => '<option value="' + k + '">' + monthLabel(k) + '</option>').join('');
  }

  // 行HTML（アサイン用：自分のポジション列あり）
  function asgRow(c, isArch) {
    // 操作列：これからの案件は「📅登録」、終了案件（アーカイブ）は「💰収支入力」
    const actBtn = isArch
      ? '<button class="fin-btn" onclick="goFinance(\'' + c.id + '\')">💰 収支入力</button>'
      : '<button class="cal-btn" onclick="addCal(\'' + c.id + '\')">📅 登録</button>' + stayCalLinks(c);
    return '<tr class="' + rowClass(c).trim() + '">' +
      '<td>' + fmtDate(c.off) + '</td>' +
      '<td><strong>' + c.name + '</strong>' + caseTags(c) + '<br><span class="sub-loc">' + window.ecsSama(c.client) + '</span>' + lodgingTag(c) + '</td>' +
      '<td>' + posTag(c.myPos) + '</td>' +
      '<td>' + (c.meet || '—') + '〜' + (c.leave || '—') + '</td>' +
      '<td>' + (c.placeShort || '—') + '</td>' +
      '<td>' + statusBadge(c.status) + '</td>' +
      '<td>' + actBtn + '</td>' +
    '</tr>';
  }
  // 行HTML（営業用：ディレクター列）。操作列に「収支入力」ボタン。
  function salRow(c) {
    return '<tr class="' + rowClass(c).trim() + '">' +
      '<td>' + fmtDate(c.off) + '</td>' +
      // 案件名を押すと編集画面へ（2026-11-20 小沼さん）。収支入力は右のボタンのまま。
      '<td><a href="/project-form?project=' + encodeURIComponent(c.id) + '" title="この案件の編集画面を開きます"><strong>' + c.name + '</strong></a>' + caseTags(c) + '<br><span class="sub-loc">' + window.ecsSama(c.client) + '</span>' + lodgingTag(c) + '</td>' +
      '<td>' + (c.dir || '—') + '</td>' +
      '<td>' + (c.meet || '—') + '〜' + (c.leave || '—') + '</td>' +
      '<td>' + (c.placeShort || '—') + '</td>' +
      '<td>' + statusBadge(c.status) + '</td>' +
      '<td><button class="fin-btn" onclick="goFinance(\'' + c.id + '\')">💰 収支入力</button>' + salCalCell(c) + salDriveCell(c) + '</td>' +
    '</tr>';
  }
  // 「📁 ドライブ」（2026-12-21 小沼さん）。作ってあれば開く・まだなら「作る」＝編集画面の確認の窓（#drive-folder）で場所と名前を見てから作る。
  // ⚠ 1件で失敗しても表全体を止めない（ボタンが出ないだけ）。
  function salDriveCell(c) {
    try {
      var st = (window.ECS_DRIVE_STATES || {})[c.id];
      if (c.archived || !st) return '';
      if (st.url) {
        return '<br><a class="pdrv-link" href="' + String(st.url).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" title="この案件のドライブのフォルダを開きます">📁 ドライブを開く</a>';
      }
      return '<br><a class="pdrv-make" href="/project-form?project=' + encodeURIComponent(c.id) + '#drive-folder" title="編集画面で、作る場所と名前を確かめてから作ります">📁 フォルダを作る</a>';
    } catch (e) {
      return '';
    }
  }
  // 「📅 カレンダーに登録」（拠点のイベントカレンダー・2026-12-01 小沼さん）。これからの案件だけ。
  // ⚠ 1件で失敗しても表全体を止めない（ボタンが出ないだけ）。
  function salCalCell(c) {
    try {
      return (!c.archived && window.ECSCal) ? '<br>' + window.ECSCal.cell(c.id) : '';
    } catch (e) {
      return '';
    }
  }

  // ===== E-1（A）：自分のアサイン案件 → Googleカレンダー（予定追加リンク方式・OAuth不要） =====
  // ボタンを押すと Googleカレンダーの「予定追加」画面がタイトル・日時・場所・メモ入りで開く。
  // 社員は内容を確認して「保存」を押すだけ（半自動）。クリック不要の完全自動版は認証連携後（MTG後）。

  function myCaseById(id) { return assignedCases().find(c => c.id === id); }

  function pad2(n) { return String(n).padStart(2, '0'); }
  // Date → "20260720T073000"（Googleカレンダーの時刻形式・ローカル時刻）
  function calStamp(d) {
    return d.getFullYear() + pad2(d.getMonth() + 1) + pad2(d.getDate()) +
      'T' + pad2(d.getHours()) + pad2(d.getMinutes()) + '00';
  }
  function calYmd(d) { return '' + d.getFullYear() + pad2(d.getMonth() + 1) + pad2(d.getDate()); }

  // 案件1件 → Googleカレンダー予定追加URL
  function gcalUrl(c) {
    const d = dateOf(c.off);
    const title = c.content + '（' + window.ecsSama(c.client) + '）｜' + roleLabel(c.myPos);
    const loc = (c.place && c.place !== '（未定）') ? c.place : (c.placeShort || '');
    const hasTime = c.meet && c.leave && c.meet !== '—' && c.leave !== '—';

    let dates;
    if (hasTime) {
      const [mh, mm] = c.meet.split(':').map(Number);
      const [lh, lm] = c.leave.split(':').map(Number);
      // 集合〜解散（拘束時間）だけ。移動の前後1時間は「全部まとめて登録」で別の予定にする（2026-11-02 小沼さん）。
      const s = new Date(d); s.setHours(mh, mm, 0, 0);
      const e = new Date(d); e.setHours(lh, lm, 0, 0);
      if (e <= s) e.setDate(e.getDate() + 1);                // 日をまたぐ解散
      dates = calStamp(s) + '/' + calStamp(e);
    } else {
      const e = new Date(d); e.setDate(e.getDate() + 1);
      dates = calYmd(d) + '/' + calYmd(e);                   // 時間未定は終日予定
    }

    const lines = [
      '顧客名：' + window.ecsSama(c.client),
      '営業担当：' + (c.sales || '—'),
      'ディレクター：' + (c.dir || '—'),
      '自分の役割：' + roleLabel(c.myPos),
      '集合〜解散：' + (c.meet || '—') + '〜' + (c.leave || '—') +
        (hasTime ? '' : '（時間未定のため終日で登録）')
    ];
    if (c.note) lines.push('メモ：' + c.note);

    const q = new URLSearchParams({
      action: 'TEMPLATE', text: title, dates: dates,
      details: lines.join('\n'), location: loc, ctz: 'Asia/Tokyo'
    });
    return 'https://calendar.google.com/calendar/render?' + q.toString();
  }

  // 前泊・後泊の予定（2026-11-02・FBフォーム 馬場さん）。前泊＝本番の前の日、後泊＝次の日の終日予定。
  // ⚠ 前泊かどうかの言葉は App\Support\Lodging から受け取る（「前後泊あり」は両方）。
  function stayKinds(c) {
    const lg = String(c.lodging || '');
    const out = [];
    if ((window.ECS_PRE_STAY_WORDS || []).some(w => lg.includes(w)))  out.push('前泊');
    if ((window.ECS_POST_STAY_WORDS || []).some(w => lg.includes(w))) out.push('後泊');
    return out;
  }
  function stayGcalUrl(c, kind) {
    const d = dateOf(c.off);
    const s = new Date(d); s.setDate(s.getDate() + (kind === '前泊' ? -1 : 1));
    const e = new Date(s); e.setDate(e.getDate() + 1);
    const loc = (c.place && c.place !== '（未定）') ? c.place : (c.placeShort || '');
    const lines = [
      (kind === '前泊' ? '次の日' : '前の日') + 'が本番：' + c.content + '（' + window.ecsSama(c.client) + '）' + fmtDate(c.off),
      '自分の役割：' + roleLabel(c.myPos)
    ];
    if (kind === '前泊' && c.stayPreMeet) lines.push('前泊の集合時間：' + c.stayPreMeet);
    if (String(c.lodging || '').includes('一部')) lines.push('※一部前泊＝自分が泊まるかは担当に確認してください');
    // 前泊の集合時間が入っていれば、その時間から前の日の終わり（23:59）まで。無ければ終日（2026-11-02 小沼さん）。
    let dates = calYmd(s) + '/' + calYmd(e);
    const tm = kind === '前泊' ? String(c.stayPreMeet || '').match(/(\d{1,2})\s*[:：時]\s*(\d{1,2})?/) : null;
    if (tm && Number(tm[1]) < 24) {
      const st = new Date(s); st.setHours(Number(tm[1]), Number(tm[2] || 0), 0, 0);
      const en = new Date(s); en.setHours(23, 59, 0, 0);
      dates = calStamp(st) + '/' + calStamp(en);
    }
    const q = new URLSearchParams({
      action: 'TEMPLATE', text: kind + '｜' + c.content + '（' + window.ecsSama(c.client) + '）',
      dates: dates, details: lines.join('\n'), location: loc, ctz: 'Asia/Tokyo'
    });
    return 'https://calendar.google.com/calendar/render?' + q.toString();
  }
  // 「前泊」「後泊」の登録リンク（無い案件は空）。
  function stayCalLinks(c) {
    return stayKinds(c).map(k =>
      '<a class="cal-btn" href="' + stayGcalUrl(c, k).replace(/&/g, '&amp;') + '" target="_blank" rel="noopener" title="' + k + 'の日をGoogleカレンダーに登録">' + k + '</a>'
    ).join('');
  }

  // 案件ごとの「📅 登録」
  function addCal(id) {
    const c = myCaseById(id);
    if (c) window.open(gcalUrl(c), '_blank', 'noopener');
  }

  // 「今後をまとめて登録」→ 一覧の小窓を出し、1件ずつリンク
  function openBulkCal() {
    const list = upcomingCases();
    renderGcalBox();
    document.getElementById('bulkList').innerHTML = list.length
      ? list.map(c =>
          '<div class="bulk-row">' +
            '<span class="bulk-date">' + fmtDate(c.off) + '</span>' +
            '<span class="bulk-name"><strong>' + c.content + '</strong>（' + window.ecsSama(c.client) + '）' +
              '<br><span class="sub-loc">' + roleLabel(c.myPos) + ' / ' + (c.placeShort || '—') + '</span></span>' +
            '<a class="cal-btn" href="' + gcalUrl(c).replace(/&/g, '&amp;') + '" target="_blank" rel="noopener">📅 登録</a>' +
            stayCalLinks(c) +
          '</div>'
        ).join('')
      : '<p class="empty-note">今後のアサイン案件はありません。</p>';
    document.getElementById('bulkBg').classList.add('show');
  }
  function closeBulkCal() { document.getElementById('bulkBg').classList.remove('show'); }

  // ===== 全部まとめてGoogleカレンダーに登録（2026-11-02 baba決定「ボタン1つでGoogleカレンダーに書き込む方式」）=====
  // ⚠ 予定の組み立てはサーバー（App\Support\MyCalendarEvents）。ここでは押す・結果を出すだけ。
  //   以前はここで .ics を組み立てていたが、Googleへの登録と2か所になるのでサーバーへ移した。
  function upcomingCases() { return assignedCases().filter(c => !c.archived).sort((a, b) => a.off - b.off); }
  // マイページの上の「Googleカレンダーとの連携」（2026-12-03）。準備中（管理者の設定待ち）のときは出さない。
  function renderGcalTop() {
    const box = document.getElementById('gcalTop');
    const g = window.ECS_GCAL || {};
    if (!box || !g.configured) return;
    box.style.display = '';
    box.innerHTML = g.linked
      ? '<div class="gcal-top-row"><b>✅ Googleカレンダーと連携中</b><span class="note">' + escHtmlG(g.email || '') + '</span>'
        + '<button type="button" class="btn sm" onclick="gcalDisconnect()">連携をやめる</button></div>'
      : '<div class="gcal-top-row"><b>🔗 Googleカレンダーとまだ連携していません</b>'
        + '<a class="btn primary sm" href="/google-calendar/connect">Googleカレンダーと連携する</a></div>'
        + '<p class="note" style="margin:4px 0 0;">連携すると、自分の予定の一括登録・案件のカレンダー登録・「手でつなぐ」・車/音響機材の空きが使えます（はじめに1回だけ）。</p>';
  }
  try { renderGcalTop(); } catch (e) { console.error(e); }

  function renderGcalBox() {
    const g = window.ECS_GCAL || {};
    const box = document.getElementById('gcalBox');
    if (!box) return;
    const n = upcomingCases().length;
    const ics = '<a href="/mypage/calendar.ics" style="font-size:12px;">予定のファイル（.ics）で落とす</a>';
    if (!g.configured) {
      box.innerHTML = '<p class="cal-modal-note">Googleカレンダーへの一括登録は<b>準備中</b>です（管理者の設定待ち）。それまでは各案件の「登録」を使うか、' + ics + 'してGoogleカレンダーの「⚙ 設定 → インポート」で入れてください。</p>';
      return;
    }
    if (!g.linked) {
      box.innerHTML = '<a class="btn primary" href="/google-calendar/connect">🔗 Googleカレンダーと連携する</a>'
        + '<p class="cal-modal-note" style="margin-top:8px;">最初に1回だけ、Googleで「許可」を押してください。そのあとはボタン1つで、今後の案件（' + n + '件）が自分のメインのカレンダーに入ります。</p>';
      return;
    }
    box.innerHTML = '<button type="button" class="btn primary" id="gcalSyncBtn" onclick="gcalSync()">📅 Googleカレンダーに登録する（' + n + '件）</button>'
      + ' <span id="gcalMsg" style="font-size:12.5px; margin-left:6px;"></span>'
      + '<p class="cal-modal-note" style="margin-top:8px;">連携中：' + escHtmlG(g.email || 'Googleアカウント')
      + (g.syncedAt ? '／前回の登録 ' + escHtmlG(g.syncedAt) : '')
      + '　<button type="button" class="btn sm" onclick="gcalDisconnect()" style="font-size:11px;">連携をやめる</button></p>';
  }
  function escHtmlG(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
  // dup＝同じ時刻の予定がすでにあるとき：なし（まず確かめて聞く）／'skip'（飛ばす）／'add'（かぶっても入れる）
  function gcalSync(dup) {
    const btn = document.getElementById('gcalSyncBtn');
    const msg = document.getElementById('gcalMsg');
    btn.disabled = true; msg.style.color = ''; msg.textContent = '登録中…（件数が多いと少しかかります）';
    fetch('/google-calendar/sync', { method: 'POST', headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ dup: dup === 'skip' || dup === 'add' ? dup : 'ask' }) })
      .then(r => r.json().then(j => ({ ok: r.ok, j: j })))
      .then(({ ok, j }) => {
        if (!ok || !j.ok) throw new Error(j.message || '登録できませんでした');
        if (j.ask) {
          // かぶりがあった＝まだ何も入れていない。飛ばすか・かぶっても入れるかを本人が選ぶ。
          msg.textContent = '';
          const p = document.createElement('div');
          p.textContent = '🔁 同じ時刻の予定が、すでにカレンダーにある案件が ' + j.overlaps + ' 件あります（'
            + (j.titles || []).join('／') + (j.overlaps > (j.titles || []).length ? ' ほか' : '') + '）。この分はどうしますか？';
          msg.appendChild(p);
          [['skip', 'かぶっている分は飛ばす', 'btn primary'], ['add', 'かぶっていても入れる（二重になります）', 'btn']].forEach(([d, label, cls]) => {
            const b = document.createElement('button');
            b.type = 'button'; b.className = cls; b.textContent = label; b.style.margin = '8px 8px 0 0';
            b.onclick = () => gcalSync(d);
            msg.appendChild(b);
          });
          return;
        }
        msg.style.color = 'var(--ok-ink, #166534)';
        msg.textContent = '✅ 登録しました（' + j.cases + '案件／新しく ' + j.created + '・上書き ' + j.updated + '・消した ' + j.deleted + '）'
          + (j.skipped ? '　🔁 ' + j.skipped + '案件は、同じ時刻の予定がすでにカレンダーにあるので入れていません' : '')
          + (j.failed ? '　⚠ ' + j.failed + '案件は入りませんでした。もう一度押してください' : '');
        if (window.ECS_GCAL) { const t = new Date(); window.ECS_GCAL.syncedAt = (t.getMonth() + 1) + '/' + t.getDate() + ' ' + pad2(t.getHours()) + ':' + pad2(t.getMinutes()); }
      })
      .catch(err => { msg.style.color = '#b91c1c'; msg.textContent = '⚠ ' + err.message; })
      .finally(() => { btn.disabled = false; });
  }
  function gcalDisconnect() {
    if (!confirm('Googleカレンダーとの連携をやめますか？（登録した予定はカレンダーに残ります）')) return;
    const f = document.createElement('form');
    f.method = 'POST'; f.action = '/google-calendar/disconnect';
    f.innerHTML = '<input type="hidden" name="_token" value="' + escHtmlG(window.ECS_CSRF || '') + '">';
    document.body.appendChild(f); f.submit();
  }

  // ===== カレンダー表示（アサイン案件をマス目に置く。出勤可能日画面の作りを踏襲）=====
  // 現在のリスト／カレンダーの表示状態。既定はリスト。
  let asgView = 'list';

  // 表示する月を決める：月セレクト選択中はその月、未選択なら直近（今日以降で一番早い）アサイン月、無ければ今月。
  function asgCalMonth() {
    const mf = document.getElementById('monthFilter').value;
    if (mf) { const [y, m] = mf.split('-').map(Number); return { y, m }; }
    // 未選択：今日以降のアサインのうち一番早い月。無ければ過去含め一番近い月。今も無ければ今月。
    const list = assignedCases();
    const upcoming = list.filter(c => c.off >= 0).sort((a, b) => a.off - b.off);
    const pick = upcoming.length ? upcoming[0] : (list.slice().sort((a, b) => a.off - b.off)[0] || null);
    if (pick) { const d = dateOf(pick.off); return { y: d.getFullYear(), m: d.getMonth() + 1 }; }
    const t = new Date(); return { y: t.getFullYear(), m: t.getMonth() + 1 };
  }

  // その月のアサイン案件を「日 → 案件配列」にまとめる
  function asgByDay(y, m) {
    const map = {};
    assignedCases().forEach(c => {
      const d = dateOf(c.off);
      if (d.getFullYear() === y && d.getMonth() + 1 === m) {
        (map[d.getDate()] = map[d.getDate()] || []).push(c);
      }
    });
    return map;
  }
  // 前泊・後泊の日（本番の前の日・次の日）を「日 → [{kind, c}]」に（スタッフ画面と同じ・2026-11-02）。月をまたいでも拾う。
  function asgStayByDay(y, m) {
    const map = {};
    assignedCases().forEach(c => {
      stayKinds(c).forEach(kind => {
        const d = dateOf(c.off);
        d.setDate(d.getDate() + (kind === '前泊' ? -1 : 1));
        if (d.getFullYear() === y && d.getMonth() + 1 === m) {
          (map[d.getDate()] = map[d.getDate()] || []).push({ kind: kind, c: c });
        }
      });
    });
    return map;
  }

  function renderAsgCalendar() {
    const { y, m } = asgCalMonth();
    document.getElementById('asgCalTitle').textContent = y + '年' + m + '月';
    const grid = document.getElementById('asgCalGrid');
    const dayMap = asgByDay(y, m);
    const stayMap = asgStayByDay(y, m);
    const hasAny = Object.keys(dayMap).length > 0 || Object.keys(stayMap).length > 0;
    document.getElementById('asgCalEmpty').style.display = hasAny ? 'none' : 'block';

    let html = '';
    // 曜日見出し。週のはじまりは**本人の設定**（2026-09-15）。
    ECS_WEEK_ORDER().forEach(function(dw){
      html += '<div class="dow' + (dw === 6 ? ' sat' : '') + (dw === 0 ? ' sun' : '') + '">' + WK[dw] + '</div>';
    });
    // 月初の空きセル
    const firstDow = new Date(y, m - 1, 1).getDay(); // 0=日..6=土
    const lead = ECS_WEEK_LEAD(firstDow);
    for (let i = 0; i < lead; i++) html += '<div class="mp-cell empty"></div>';

    const days = new Date(y, m, 0).getDate();
    for (let d = 1; d <= days; d++) {
      const dow = new Date(y, m - 1, d).getDay();
      const evs = dayMap[d] || [];
      const stays = stayMap[d] || [];
      const dowCls = (dow === 6 ? ' sat' : (dow === 0 ? ' sun' : ''));
      html += '<div class="mp-cell' + (evs.length || stays.length ? ' has' : '') + dowCls + '">' +
        '<div class="dnum">' + d + '</div>' +
        evs.map(c =>
          '<button class="mp-ev' + evClass(c) + '" onclick="addCal(\'' + c.id + '\')" title="クリックでGoogleカレンダー登録">' +
            '<span class="ev-name">' + (c.content || c.name) + '</span>' +
            '<span class="ev-pos">' + roleLabel(c.myPos) + (c.placeShort ? ' / ' + c.placeShort : '') + '</span>' +
          '</button>'
        ).join('') +
        // 前泊・後泊。押すとその日をGoogleカレンダーに登録（前泊は集合時間から・リストの前泊・後泊ボタンと同じ）。
        stays.map(s =>
          '<a class="mp-ev ev-stay' + evClass(s.c) + '" href="' + stayGcalUrl(s.c, s.kind).replace(/&/g, '&amp;') + '" target="_blank" rel="noopener"'
            + ' title="' + s.kind + '（' + (s.kind === '前泊' ? '次の日' : '前の日') + 'が本番）＝クリックでGoogleカレンダー登録">' +
            '<span class="ev-name">' + s.kind + '</span>' +
            '<span class="ev-pos">' + (s.c.content || s.c.name) +
              (s.kind === '前泊' && s.c.stayPreMeet ? ' / 集合 ' + s.c.stayPreMeet : '') + '</span>' +
          '</a>'
        ).join('') +
      '</div>';
    }
    grid.innerHTML = html;
  }

  // 左右のボタンで月を1つ前／次へ（2026-12-16 babaさん）。月のプルダウンと同じ値を動かす＝リスト・営業担当・カレンダーみな同じ月になる。
  // 「すべての月」のときは、いまカレンダーに出ている月から動かす。
  // 案件の無い月はプルダウンに無いので、そのときは選択肢を1つ足してから選ぶ（その月は「ありません」と出る）。
  function shiftMonth(delta) {
    const { y, m } = asgCalMonth();
    const d = new Date(y, m - 1 + delta, 1);
    const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    const sel = document.getElementById('monthFilter');
    if (!Array.from(sel.options).some(o => o.value === key)) {
      const opt = document.createElement('option');
      opt.value = key;
      opt.textContent = monthLabel(key);
      sel.appendChild(opt);
    }
    sel.value = key;
    render();
  }

  // リスト／カレンダーの表示切替
  function switchAsgView(view) {
    asgView = view;
    document.getElementById('asgTabList').classList.toggle('active', view === 'list');
    document.getElementById('asgTabCal').classList.toggle('active', view === 'cal');
    document.getElementById('asgListView').style.display = view === 'list' ? 'block' : 'none';
    document.getElementById('asgCalView').classList.toggle('show', view === 'cal');
    if (view === 'cal') renderAsgCalendar();
  }

  function render() {
    const mf = document.getElementById('monthFilter').value;
    const inMonth = c => !mf || monthKey(c.off) === mf;

    // ① アサイン
    const asg = assignedCases().filter(inMonth);
    const asgUp  = asg.filter(c => !c.archived).sort((a, b) => a.off - b.off);
    const asgArc = asg.filter(c => c.archived).sort((a, b) => b.off - a.off);
    document.getElementById('asgBody').innerHTML = asgUp.map(c => asgRow(c, false)).join('');
    document.getElementById('asgEmpty').style.display = asgUp.length ? 'none' : 'block';
    document.getElementById('asgArchBody').innerHTML = asgArc.map(c => asgRow(c, true)).join('');
    document.getElementById('asgArchEmpty').style.display = asgArc.length ? 'none' : 'block';
    document.getElementById('asgArchCnt').textContent = '（' + asgArc.length + '件）';
    document.getElementById('asgCount').textContent = '表示中 ' + asgUp.length + ' 件';

    // ② 営業担当
    const sal = salesCases().filter(inMonth);
    const salUp  = sal.filter(c => !c.archived).sort((a, b) => a.off - b.off);
    const salArc = sal.filter(c => c.archived).sort((a, b) => b.off - a.off);
    document.getElementById('salBody').innerHTML = salUp.map(salRow).join('');
    document.getElementById('salEmpty').style.display = salUp.length ? 'none' : 'block';
    document.getElementById('salArchBody').innerHTML = salArc.map(salRow).join('');
    document.getElementById('salArchEmpty').style.display = salArc.length ? 'none' : 'block';
    document.getElementById('salArchCnt').textContent = '（' + salArc.length + '件）';
    document.getElementById('salCount').textContent = '表示中 ' + salUp.length + ' 件';

    // カレンダー表示も月セレクトに連動して更新（表示中のときだけ描けば十分だが、常に最新にしておく）
    renderAsgCalendar();
  }

  function toggleArch(key) {
    const body = document.getElementById(key + 'Arch');
    const btn  = document.getElementById(key + 'ArchBtn');
    const open = body.classList.toggle('open');
    btn.innerHTML = (open ? '▾' : '▸') + ' アーカイブ（終了した案件） <span id="' + key + 'ArchCnt">' +
      document.getElementById(key + 'ArchCnt').textContent + '</span>';
  }

  // ⚠ 以前はここが location.href = '/' だけで、画面が移るだけでログアウトしていなかった
  //   （セッションが残る＝共用PCで次の人がそのまま入れる）。2026-08-24 修正。
  //   サイドバーやスタッフ画面と同じく POST /logout を送る。
  function doLogout() {
    if (!confirm('ログアウトします。よろしいですか？')) return;
    const f = document.createElement('form');
    f.method = 'POST';
    f.action = '/logout';
    const t = document.createElement('input');
    t.type = 'hidden';
    t.name = '_token';
    t.value = window.ECS_CSRF || '';
    f.appendChild(t);
    document.body.appendChild(f);
    f.submit();
  }

  // ログイン中の社員（ECS_ME）を画面に反映。認証前は MyPageController が固定した「自分」。
  function fillProfile() {
    const me = window.ECS_ME || {};
    const nm = me.name || '';
    const setText = (id, v) => { const el = document.getElementById(id); if (el && v != null && v !== '') el.textContent = v; };
    setText('profName', nm);
    // 所属＝DBの値。未設定なら「未設定」のまま。色クラスもサーバー（Departments）の判定に合わせる。
    setText('profDept', me.dept);
    const dEl = document.getElementById('profDept');
    if (dEl) dEl.className = 'dept ' + (me.deptCode || 'none');
    setText('profEmail', me.email);
    setText('acctEmail', me.email);
    const av = document.getElementById('profAvatar');
    if (av && nm) av.textContent = Array.from(nm)[0];
  }

  // 通知設定（個人ごと・サーバ（DB）に保存されます）。画面の3つのトグルと保存用のキー名を対応づける。
  // ntFollow=フォロー所感 / ntAssign=アサイン確定 / ntDeadline=締切間近。
  const NOTIFY_MAP = { ntFollow: 'follow', ntAssign: 'assign', ntDeadline: 'deadline' };
  function loadNotify() {
    // サーバから渡った自分の設定でトグルを復元。無ければ全オフ。
    const saved = window.ECS_NOTIFY || {};
    Object.keys(NOTIFY_MAP).forEach(id => {
      const el = document.getElementById(id);
      if (el) el.checked = !!saved[NOTIFY_MAP[id]];
    });
  }
  function saveNotify() {
    // 画面の状態を集めてサーバ（POST /mypage/notify）へ保存する。
    const payload = {};
    Object.keys(NOTIFY_MAP).forEach(id => {
      const el = document.getElementById(id);
      payload[NOTIFY_MAP[id]] = el ? el.checked : false;
    });
    fetch('/mypage/notify', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.ECS_CSRF || ''
      },
      body: JSON.stringify(payload)
    }).then(r => r.json()).then(() => {
      const msg = document.getElementById('ntSaved');
      if (msg) { msg.style.display = 'inline'; setTimeout(() => { msg.style.display = 'none'; }, 2500); }
    }).catch(() => { alert('保存に失敗しました。時間をおいて、もう一度お試しください。'); });
  }

  fillProfile();
  loadNotify();
  buildMonthOptions();
  render();
</script>
@endverbatim
@endpush
