<!DOCTYPE html>
{{-- 画面の色（テーマ）＝人ごとに選べる（2026-09-09 baba要望）。設定タブで変えられる。
     ⚠ 色そのものは public/ecs/style.css の html[data-theme="…"]。ここには色を書かない。 --}}
<html lang="ja" data-theme="{{ \App\Support\Themes::current() }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @include('partials.pwa_head')
  <title>ECS スタッフ画面（エントリー・希望・アサイン／スマホ・PC両対応）</title>
  <link rel="stylesheet" href="/ecs/style.css?v={{ \App\Support\Asset::ver('ecs/style.css') }}">
  {{-- カレンダーの「週のはじまり」（2026-09-15 baba要望）。社員側の骨組みと同じものを入れる
       （この画面は layouts.app を使わない独立ページなので、ここにも書く必要がある）。 --}}
  <script>window.ECS_WEEK_START = @json(\App\Support\WeekStart::current());</script>
  @include('partials.week_start_js')
  @include('partials.client_sama_js')
  @verbatim
  <style>
    /* ===== スタッフ用ポータル（スマホ・PC両対応＝レスポンシブ） ===== */
    /* 画面の幅にあわせて自動で並びが変わります。
       狭い（スマホ）→ 1列・縦並び ／ 広い（PC）→ 案件の行が横に2列。 */

    body { background: var(--bg); }

    .staff-shell {
      max-width: 1100px; margin: 0 auto; min-height: 100vh;
      background: var(--bg); display: flex; flex-direction: column;
    }

    /* 上部ヘッダー（誰でログインしているか） */
    .s-header {
      background: var(--brand-fill); color: #fff;
      padding: 14px 18px 12px; position: sticky; top: 0; z-index: 10;
    }
    .s-header .app-name { font-size: 12px; opacity: .85; letter-spacing: 1px; }
    /* 請求書へのボタン（2026-12-09 小沼さん）。ヘッダーの右上＝どのタブからでも押せる。 */
    /* 12/9 小沼さん「わかりづらい」→ 白地のボタンにして、押せるものだと分かるように。 */
    .s-header .s-inv-link { display: inline-block; margin-top: 8px; color: #1f3a68; font-size: 14px; font-weight: 800; text-decoration: none;
      background: #fff; padding: 8px 14px; border-radius: 999px; box-shadow: 0 2px 6px rgba(0,0,0,.18); }
    .s-header .s-inv-link:active { transform: translateY(1px); }
    /* 請求書の案内（月はじめ・差し戻し）。 */
    .s-inv-notice { margin: 8px 12px 0; padding: 10px 12px; border-radius: 8px; font-size: 14px; line-height: 1.6;
      background: #fff6e0; border: 1px solid #f0c36d; color: #5a3d00; }
    .s-inv-notice.returned { background: #fdecec; border-color: #e7a1a1; color: #7a1c1c; }
    .s-inv-notice a { display: inline-block; margin-top: 4px; font-weight: 800; }
    .s-header .who { font-size: 19px; font-weight: 700; margin-top: 2px; display: flex; align-items: center; gap: 8px; }
    .s-header .who .role {
      font-size: 11px; font-weight: 600; background: rgba(255,255,255,.22);
      padding: 2px 9px; border-radius: 999px;
    }

    /* タブ（上に固定）
       スマホでは4つが1行に収まらず、以前は横スクロールにしていたため
       「募集中の案件」の件数バッジが画面の外に出て見切れていた。
       折り返して2段（2×2）にすることで、狭い画面でも数字まで必ず見えるようにする。 */
    .s-tabs {
      display: flex; gap: 6px; flex-wrap: wrap; background: var(--panel);
      padding: 8px 12px; border-bottom: 1px solid var(--line);
      position: sticky; top: 56px; z-index: 9;
    }
    .s-tabs button {
      /* タブ5つを狭い画面では3＋2の2段に折り返す（1段に5つは入らないため）。 */
      flex: 1 1 calc(33.333% - 4px); min-width: 0; border: 1px solid var(--line); background: var(--surface-3);
      color: var(--muted); border-radius: 999px; padding: 9px 5px;
      font-size: 12.5px; font-weight: 700; cursor: pointer; font-family: inherit;
      display: flex; align-items: center; justify-content: center; gap: 4px; white-space: nowrap;
    }
    /* タブ名の長短の出し分け。既定（スマホ）は短いほうを見せる。 */
    .s-tabs button .lb-l { display: none; }
    .s-tabs button .lb-s { display: inline; }
    .s-tabs button .ti { font-size: 15px; flex: 0 0 auto; }
    .s-tabs button.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
    .s-tabs button .pill {
      font-size: 11px; background: var(--danger); color: #fff;
      border-radius: 999px; padding: 0 6px; font-weight: 700;
      flex: 0 0 auto;   /* 件数バッジは絶対に縮ませない（見切れの原因だったため） */
    }
    .s-tabs button.active .pill { background: #fff; color: var(--brand-dark); }

    .s-body { flex: 1; padding: 16px 14px 32px; }
    .tab-panel { display: none; }
    .tab-panel.active { display: block; }

    /* お知らせバナー */
    /* 稼働希望の月切り替え */
    .pref-month-nav { display:flex; align-items:center; justify-content:center; gap:10px; margin:10px 0 6px; }
    .pref-month-nav .pm-btn {
      display:inline-block; padding:6px 14px; border-radius:999px; text-decoration:none;
      font-size:13px; font-weight:700; color:#7a4a00; background:var(--surface-3); border:1px solid #e6d8c8;
    }
    .pref-month-nav .pm-btn:hover { background:#fdf3e2; }
    .pref-month-nav .pm-btn.off { color:#bbb; background:#f6f4f1; border-color:#eee; }
    .pref-month-nav .pm-now { font-size:15px; font-weight:800; }
    .pref-month-nav .pm-sel {
      font-size:15px; font-weight:800; padding:5px 10px; border-radius:8px;
      border:1px solid #e6d8c8; background:var(--surface-3); font-family:inherit; color:#2c2018;
    }

    .notice {
      background: var(--warn-soft); color: #92400e; border: 1px solid #f6d9a7;
      border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-bottom: 14px;
      line-height: 1.6;
    }
    .notice b { color: #7a4a00; }
    /* 追加募集のお知らせ（赤系で強調） */
    .extra-notice {
      background: var(--danger-soft); border-color: #f4c2c2; color: #b91c1c;
    }
    .extra-notice b { color: #991b1b; }

    /* 🔥 アクティブスタッフ増加計画（2026-09-17）。色は変数で書く＝黒ベースのテーマでも読めるようにするため。 */
    .bonus-box {
      background: var(--panel); border: 1px solid var(--line); border-left: 4px solid var(--warn);
      border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; line-height: 1.7;
    }
    .bonus-head { font-size: 13.5px; font-weight: 800; color: var(--ink); }
    .bonus-now { font-size: 14px; color: var(--ink); margin-top: 4px; }
    .bonus-now b { font-size: 17px; }
    .bonus-got {
      display: inline-block; font-size: 11.5px; font-weight: 700; padding: 1px 9px;
      border-radius: 999px; background: var(--ok-soft); color: var(--ok-ink); margin-left: 6px;
    }
    .bonus-next { font-size: 13.5px; color: var(--ink); margin-top: 2px; }
    .bonus-next b { color: var(--warn-ink); font-size: 15px; }
    .bonus-rule { font-size: 11.5px; color: var(--muted); margin-top: 6px; line-height: 1.8; }
    .bonus-rule b { color: var(--ink); }

    /* 🔔 最近の変更（あなたに関係するもの）＝2026-09-09。たたんだ状態で置く。 */
    .news-box {
      background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
      padding: 10px 13px; margin: 0 0 12px; font-size: 13px;
    }
    .news-box > summary { cursor: pointer; font-weight: 700; color: var(--ink); }
    .news-hint { color: var(--muted); font-size: 11.5px; font-weight: 400; margin-left: 6px; }
    /* ⚠ 枠は伸ばさず、中だけスクロールする（2026-09-18 baba要望）。
       たくさん登録した月があると、お知らせが長くなって下のタブまで遠くなるため。
       -webkit-overflow-scrolling＝iPhoneで指の滑りを自然にする。 */
    .news-list { list-style: none; margin: 8px 0 0; padding: 0 4px 0 0;
      max-height: 320px; overflow-y: auto; -webkit-overflow-scrolling: touch; }
    /* スマホは画面が狭いので少し低くする（半分くらいが見える高さ）。 */
    @media (max-width: 720px) { .news-list { max-height: 260px; } }
    .news-list li {
      padding: 7px 0; border-top: 1px solid var(--line); display: flex; flex-wrap: wrap;
      gap: 4px 8px; align-items: baseline; font-size: 12.5px;
    }
    .news-at { color: var(--muted); font-size: 11px; min-width: 92px; }
    .news-name { font-weight: 700; }
    .news-mine {
      font-size: 10.5px; font-weight: 700; color: #15803d;
      background: var(--ok-soft); border-radius: 999px; padding: 1px 8px;
    }
    .news-what { color: var(--brand-ink); font-weight: 700; }
    .news-diff { color: var(--muted); }
    .news-diff b { color: var(--ink); }
    /* 企業名（お客様）。同じ日に同じコンテンツが2件あっても見分けられるように必ず出す。 */
    .news-client { color: var(--muted); font-weight: 700; margin-right: 4px; }
    /* 🆕 新しい募集＝行ごと目立たせる（2026-09-09 baba要望）。変更のお知らせに埋もれさせない。 */
    .news-list li.is-new { background: var(--brand-soft); border-radius: 8px; padding: 8px 8px; }
    .news-new {
      font-size: 12px; font-weight: 800; color: #fff; background: var(--brand-fill);
      border-radius: 999px; padding: 2px 10px;
    }
    html[data-theme="dark"] .news-new { color: #ffffff; }

    .sec-title { font-size: 14px; font-weight: 700; margin: 4px 2px 8px; }

    /* かんたん絞り込み */
    .job-filter { display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
    .job-filter input, .job-filter select {
      padding: 8px 11px; border: 1px solid var(--line); border-radius: 10px;
      font-size: 14px; font-family: inherit; background: var(--surface-3);
    }
    .job-filter input { flex: 1; min-width: 150px; }
    .job-filter input[type="date"] { flex: 0 0 auto; min-width: 0; }
    .job-filter .jf-today {
      padding: 8px 12px; border: 1px solid var(--line); border-radius: 10px;
      font-size: 14px; font-family: inherit; background: var(--surface-3); color: var(--ink);
      cursor: pointer; white-space: nowrap;
    }
    .job-filter .jf-today:active { background: var(--brand-soft); }
    /* 絞り込みボタンの並び。スマホでも押しやすいよう、プルダウンではなくボタンにしている。
       押すと色が変わるので「いま何で絞っているか」が一目で分かる。 */
    .job-toggles { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
    .job-toggles .jf-tg {
      flex: 1 1 auto; border: 1px solid var(--line); background: var(--surface-3);
      color: var(--muted); border-radius: 999px; padding: 9px 14px;
      font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit;
      white-space: nowrap;
    }
    .job-toggles .jf-tg.on { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
    /* 追加案件は「急ぎ」なので赤で区別する（案件カードの赤枠と揃える）。 */
    .job-toggles .jf-tg.extra { border-color: var(--danger); color: var(--danger); }
    .job-toggles .jf-tg.extra.on { background: var(--danger); border-color: var(--danger); color: #fff; }
    /* 「東北の案件のみ」はチェックボックス（2026-11-20）。ほかのボタンと同じ丸い形にして、押したら色が変わる。 */
    .job-toggles .jf-chk { display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
    .job-toggles .jf-chk input { margin: 0; width: 16px; height: 16px; accent-color: #fff; }

    /* 募集案件の並び（広い画面では自動で2列に／狭い画面では幅に合わせて1列に縮む） */
    .job-grid {
      display: grid; gap: 8px;
      grid-template-columns: repeat(auto-fill, minmax(min(460px, 100%), 1fr));
    }

    /* 1件＝コンパクトな行 */
    .job-row {
      background: var(--surface-3); border: 1px solid var(--line); border-radius: 10px;
      padding: 9px 12px 10px; display: flex; flex-direction: column; gap: 5px;
    }
    .job-row.applied { border-color: #bbe3c6; background: #f6fbf7; }
    .job-row.closed  { opacity: .55; }
    /* 追加案件は左に赤いライン＋赤枠で強調 */
    .job-row.extra { box-shadow: inset 3px 0 0 var(--danger); border-color: #f0b9b9; }

    /* 1段目：日付・案件名・状態 */
    .jr-head { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
    .jr-date { font-weight: 700; font-size: 14px; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .jr-date .sun { color: var(--danger); }
    .jr-date .sat { color: var(--brand-ink); }
    .jr-title { font-weight: 700; font-size: 14px; }
    .jr-client { font-weight: 400; font-size: 12px; color: var(--muted); margin-left: 4px; }
    .jr-head .j-badge { margin-left: auto; }

    /* 募集の状態の色は、ここ1か所で決める（2026-09-01）。
       ⚠ リストのバッジとカレンダーのチップで**必ず同じ色**にする。
         別々に書いていたため、カレンダーの「募集中」がリストの「エントリー中」と
         同じ薄い緑になっていて、同じ画面で色の意味が食い違っていた（baba指摘）。 */
    :root {
      --job-open-bg: #16a34a;  --job-open-fg: #ffffff;   /* 募集中＝濃い緑に白文字 */
      --job-applied-bg: var(--ok-soft); --job-applied-fg: var(--ok-ink); --job-applied-bd: #bbe3c6;  /* エントリー中＝薄い緑 */
      --job-closed-bg: var(--chip-bg); --job-closed-fg: #7a6a58; /* 締切・満員＝薄い茶 */
    }

    /* 募集状態バッジ */
    .j-badge { font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 999px; white-space: nowrap; }
    .j-badge.open    { background: var(--job-open-bg); color: var(--job-open-fg); }
    .j-badge.applied { background: var(--job-applied-bg); color: var(--job-applied-fg); border: 1px solid var(--job-applied-bd); }
    .j-badge.closed  { background: var(--job-closed-bg); color: var(--job-closed-fg); }

    /* 2段目：実施形態・大型・リピートのタグ */
    .jr-tags { display: flex; flex-wrap: wrap; gap: 5px; }
    .fbadge { display: inline-block; font-size: 10.5px; font-weight: 700; padding: 1px 7px; border-radius: 6px; }
    /* 実施形態バッジ＝マイページと同じやわらかい配色（リアル＝緑／オンライン＝青）。リアルロングは独自の橙で区別。 */
    .fbadge.fmt-real   { background: #eef6f0; color: #4f8a63; }
    .fbadge.fmt-long   { background: #fdecd9; color: #b4530a; }
    .fbadge.fmt-online { background: #eef3fb; color: #4f74ad; }
    /* ⚠ 実施形態が増えても崩れないように、残りの種類にも色を用意しておく。
       色が無いと文字だけになって「バッジが消えた」ように見えるため。 */
    .fbadge.fmt-arena  { background: #f3eefb; color: #6b4fad; }
    .fbadge.fmt-other  { background: #eef7f9; color: #3f7f8a; }
    .fbadge.fmt-etc    { background: #f1efec; color: #7a6a56; }
    .tag-mini { font-size: 10px; padding: 1px 7px; border-radius: 999px; font-weight: 700; }
    /* 強調（注目してほしい）：追加・宿泊 */
    .tag-mini.add  { background: #b91c1c;            color: #fff; }
    .tag-mini.repeat { background: #e7f0e9; color: #3f7d52; }
    .tag-mini.stay { background: #e8833a;            color: #fff; }
    /* 自分の拠点ではない拠点の案件の印（東北の案件が東京のスタッフにも出るため・2026-11-20） */
    .tag-mini.office { background: #ede9fe;          color: #5b21b6; }
    /* 中間：予備日・リハ */
    .tag-mini.yobi { background: var(--warn-soft);   color: #b45309; }
    .tag-mini.reha { background: var(--chip-bg);            color: #7a6a58; }
    .tag-mini.setup { background: #dcfce7;           color: #166534; } /* 前日設営（2026-09-15） */
    /* 連日イベントの「◯日目／全◯日」（2026-09-15）。
       ⚠ 目立たせる＝「今日だけの仕事」と思って応募されるのを防ぐため。 */
    .tag-mini.series { background: #1d4e89;          color: #fff; }
    /* 控えめ（参考情報）：大型・リピート */
    .tag-mini.size { background: var(--chip-bg);            color: #7a6a58; }
    .tag-mini.rep  { background: #f1ece2;            color: var(--chip-ink); }

    /* 3段目：会場（住所）／集合／時間 */
    .jr-meta { display: flex; flex-wrap: wrap; gap: 2px 14px; font-size: 12px; color: var(--ink); line-height: 1.5; overflow-wrap: anywhere; }
    .jr-meta .ic { color: var(--muted); margin-right: 2px; }
    .jr-meta .ev { color: var(--muted); }

    /* 担当からの伝達（募集カードの備考）。応募の判断に要る情報なので目に留まる色にする。 */
    .jr-note { display: flex; gap: 6px; align-items: flex-start; margin-top: 6px; padding: 7px 10px;
               background: var(--warn-soft); border: 1px solid #ecd9b6; border-radius: 8px;
               font-size: 12px; line-height: 1.6; color: #6b4e17; overflow-wrap: anywhere; }
    .jr-note .ic { flex: none; }

    /* 締切・残り人数のチップ */
    .jr-sub { display: flex; flex-wrap: wrap; gap: 6px; }
    /* エントリーが保存できなかったときの表示。⚠ 消えるお知らせだけだと
       「エントリーできたつもり」になるので、カードに残す（2026-08-28 baba報告）。 */
    .jr-error {
      margin-top: 6px; padding: 6px 9px; border-radius: 8px; font-size: 12px; line-height: 1.6;
      background: #fdeaea; border: 1px solid #f0b9b9; color: #b91c1c; font-weight: 700;
    }
    .chip { font-size: 11px; font-weight: 700; padding: 2px 9px; border-radius: 999px; white-space: nowrap; }
    .chip.deadline { background: var(--warn-soft); color: #b45309; }
    .chip.slots    { background: var(--ok-soft);   color: #15803d; }
    .chip.slots.few{ background: var(--danger-soft); color: #b91c1c; } /* 残りわずか */
    .chip.full     { background: var(--chip-bg);          color: #7a6a58; }

    /* 4段目：コメント（ふだん隠す）＋エントリーボタン */
    .jr-foot { display: flex; gap: 8px; align-items: center; margin-top: 1px; }
    .cmt-toggle {
      border: 1px solid var(--line); background: var(--surface-3); color: var(--muted);
      border-radius: 8px; padding: 6px 11px; font-size: 12.5px; cursor: pointer;
      font-family: inherit; white-space: nowrap;
    }
    .cmt-toggle:hover { background: var(--surface-hover); }
    .cmt-toggle.on { color: var(--brand-dark); border-color: #e6cdb8; background: var(--brand-soft); }
    .jr-foot .apply-btn-sm { margin-left: auto; }
    .jr-comment-wrap { margin-top: 1px; }
    .jr-comment-row { display: flex; gap: 6px; align-items: center; }
    .jr-cmt-save {
      flex: none; border: none; border-radius: 8px; padding: 8px 14px; cursor: pointer;
      font-family: inherit; font-size: 13px; font-weight: 700; background: #a15c2e; color: #fff;
    }
    .jr-cmt-save:hover { background: #8a4d24; }
    .jr-cmt-ok { flex: none; font-size: 12px; font-weight: 700; color: #15803d; opacity: 0; transition: opacity .2s; }
    .jr-cmt-ok.show { opacity: 1; }
    .jr-cmt-hint { font-size: 11px; color: #8a7a6b; margin-top: 4px; }
    .jr-comment {
      width: 100%; padding: 7px 10px; border: 1px solid var(--line);
      border-radius: 8px; font-size: 12.5px; font-family: inherit; background: var(--surface-3);
    }
    .apply-btn-sm {
      border: none; border-radius: 8px; padding: 7px 16px; font-size: 13px; font-weight: 700;
      cursor: pointer; font-family: inherit; background: var(--brand-fill); color: #fff; white-space: nowrap;
    }
    .apply-btn-sm:active { background: var(--brand-fill-hover); }
    .apply-btn-sm.cancel { background: var(--surface-3); color: var(--brand-dark); border: 1px solid #bbe3c6; }
    .apply-btn-sm.disabled { background: var(--chip-bg); color: var(--chip-ink); cursor: default; }
    /* 誤タップ防止の「もう一度押すと…」（2026-09-07）。
       赤くして点滅させる＝ふだんのボタンと明らかに違う見た目にする。 */
    .apply-btn-sm.confirm { background: var(--danger); color: #fff; border: none; animation: applyPulse 1s ease-in-out infinite; }
    @keyframes applyPulse { 0%, 100% { opacity: 1; } 50% { opacity: .6; } }
    /* エントリー済みの案件を、一覧に残したまま見分けられるようにする（2026-09-07）。
       ⚠ 消さずに残す＝どれに応募したか見返しながら選べるようにするため。 */
    .job-row.applied { box-shadow: inset 4px 0 0 var(--ok-ink); }
    .applied-mark { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px;
                    background: #15803d; color: #fff; font-size: 11px; font-weight: 700; }

    /* ===== 連日イベント（2026-10-16 baba要望）=====
       ・カードの上に青い帯＝1日だけの仕事と見分けがつくように。
       ・日ごとのエントリー状況（✅/―/満員/募集前）を並べる＝全日なのか1日だけなのか分かるように。
       ・まとめてエントリーは、全日程の詳細を出してから聞き直す（下の .sr-modal）。 */
    .job-row.series { border-top: 4px solid var(--info-ink); }
    .sr-ribbon { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin: -2px 0 6px;
                 font-size: 12px; font-weight: 700; color: var(--info-ink); }
    .sr-box { margin-top: 6px; padding: 8px 10px; border: 1px solid var(--info-line); border-radius: 8px;
              background: var(--info-soft); color: var(--ink); font-size: 12px; line-height: 1.6; }
    .sr-days { display: flex; flex-wrap: wrap; gap: 4px; margin: 4px 0; }
    .sr-day { padding: 1px 8px; border-radius: 999px; font-size: 11.5px; border: 1px solid var(--line);
              background: var(--panel); color: var(--muted); white-space: nowrap; }
    .sr-day.on { background: #15803d; border-color: #15803d; color: #fff; font-weight: 700; }
    .sr-day.me { outline: 2px solid var(--info-ink); outline-offset: 1px; }
    .sr-sum { font-weight: 700; }
    .sr-sum.all { color: #15803d; }
    .sr-sum.part { color: #b45309; }
    .sr-modal-bg { position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,.45);
                   display: flex; align-items: center; justify-content: center; padding: 16px; }
    .sr-modal { background: var(--panel); color: var(--ink); border-radius: 14px; width: 100%; max-width: 460px;
                max-height: 85vh; overflow: auto; padding: 16px; box-shadow: 0 10px 30px rgba(0,0,0,.25); }
    .sr-modal h3 { margin: 0 0 4px; font-size: 16px; }
    .sr-modal .sr-lead { font-size: 12.5px; color: var(--muted); margin-bottom: 10px; }
    .sr-item { display: block; border: 1px solid var(--line); border-radius: 10px; padding: 8px 10px; margin-bottom: 8px; font-size: 12.5px; line-height: 1.6; }
    .sr-item.can { cursor: pointer; }
    .sr-item.can:has(.sr-pick:checked) { border-color: #15803d; background: var(--ok-soft); }
    .sr-item .sr-pick { width: 18px; height: 18px; vertical-align: -3px; margin: 0 4px 0 0; }
    .sr-item .sr-h { display: flex; justify-content: space-between; gap: 8px; font-weight: 700; font-size: 13.5px; }
    .sr-item .sr-st { font-size: 11.5px; font-weight: 700; white-space: nowrap; }
    .sr-item .sr-st.go { color: var(--info-ink); }
    .sr-item .sr-st.done { color: #15803d; }
    .sr-item .sr-st.ng { color: var(--danger-ink); }
    .sr-item.ng { opacity: .65; }
    .sr-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; flex-wrap: wrap; }

    /* ===== 稼働希望カレンダー（既存スマホ画面から移植） ===== */
    .pref-wrap { max-width: 460px; margin: 0 auto; }
    .m-card { background: var(--surface-3); border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
    .m-card h3 { margin: 0 0 4px; font-size: 15px; }
    .m-card .sub { font-size: 12px; color: var(--muted); margin: 0 0 12px; }
    /* 募集中の案件：リスト／カレンダーの切替（2026-09-01 baba要望）。
       稼働希望のカレンダーと同じ見た目の土台（.cal-head / .cal-grid / .dow）を使い、
       マスの中に案件を並べるぶんだけ専用の指定を足す。 */
    .job-views { display: flex; gap: 8px; margin: 4px 0 10px; }
    .jv-tab {
      padding: 7px 16px; border: 1px solid var(--line); border-radius: 999px;
      background: var(--surface-3); cursor: pointer; font-size: 13px; font-weight: 700; color: #6b5544;
      font-family: inherit;
    }
    .jv-tab.active { background: var(--brand-fill); border-color: var(--brand-dark); color: #fff; }
    .jc-nav {
      border: 1px solid var(--line); background: var(--surface-3); border-radius: 8px;
      width: 34px; height: 34px; font-size: 18px; cursor: pointer; font-family: inherit; color: var(--brand-dark);
    }
    .jc-nav:hover { background: var(--surface-hover); }
    /* ⚠ マスは正方形にしない（.cell と違う）。案件のチップが入るので高さが要る。
       ⚠ 集合〜解散と場所も出すので、さらに高さが要る（2026-09-02 baba要望）。 */
    .jc-cell {
      min-height: 92px; border-radius: 9px; border: 1px solid var(--line); background: var(--surface-3);
      padding: 3px; display: flex; flex-direction: column; gap: 2px; overflow: hidden;
    }
    .jc-cell.empty { border: none; background: none; }
    .jc-cell .dnum { font-size: 11px; color: var(--muted); font-weight: 700; }
    .jc-cell.sun .dnum { color: var(--danger); }
    .jc-cell.sat .dnum { color: var(--brand-ink); }
    .jc-cell.today { border-color: var(--brand); box-shadow: inset 0 0 0 1px var(--brand); }
    .jc-job {
      border: 1px solid var(--line); border-radius: 6px; background: var(--surface-3);
      padding: 2px 4px; font-size: 10px; line-height: 1.3; cursor: pointer;
      text-align: left; font-family: inherit; color: var(--ink); width: 100%;
      overflow: hidden;
    }
    /* 1行目＝コンテンツ名。2行目＝集合〜解散。3行目＝場所（2026-09-02 baba要望）。
       ⚠ どれも1行に収める（はみ出すとマスが崩れる）。入りきらないときは「…」にする。 */
    .jc-job .jc-nm, .jc-job .jc-sub {
      display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    .jc-job .jc-nm { font-weight: 700; }
    .jc-job .jc-sub { font-size: 9px; font-weight: 400; opacity: .85; }
    /* ⚠ 色はリストのバッジ（.j-badge）とまったく同じにする。上の :root で1か所に決めてある。
       別々に書いていたため、カレンダーの「募集中」がリストの「エントリー中」と同じ薄い緑になり、
       同じ画面で色の意味が食い違っていた（2026-09-01 baba指摘）。 */
    .jc-job.open    { background: var(--job-open-bg);    color: var(--job-open-fg); border-color: var(--job-open-bg); font-weight: 700; }
    .jc-job.applied { background: var(--job-applied-bg); color: var(--job-applied-fg); border-color: var(--job-applied-bd); font-weight: 700; }
    .jc-job.closed  { background: var(--job-closed-bg);  color: var(--job-closed-fg); border-color: var(--job-closed-bg); }
    .jc-job.extra   { box-shadow: inset 3px 0 0 var(--danger); }
    /* 確定アサイン（2026-09-07）。カレンダーで「その日はもう入っている」が分かるようにする。
       ⚠ 募集の3色（募集中＝薄橙／エントリー中＝薄緑／締切＝灰）と混ざらないよう青にする。 */
    .jc-job.confirmed { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; font-weight: 700; }
    /* 前泊・後泊の帯（2026-11-02）。確定の色のまま点線にして「本番の日ではない」と分かるように。 */
    .jc-job.jc-stay { border-style: dashed; border-width: 1px; font-weight: 600; }
    .jc-hint { font-size: 11.5px; color: var(--muted); margin: 8px 2px 0; }
    /* PCでは列の見出しに曜日が出ているので、マスの中の曜日は隠す。 */
    .jc-dow { display: none; }
    /* スマホのときだけ出す案内。 */
    .jc-only-sp { display: none; }

    /* ⚠ スマホは7列のままカレンダーの形にする（2026-09-02 baba指示）。
       いちど「日付ごとの縦並び」にしたが、**リストとほぼ同じになってしまった**のでやめた。
       ⚠ ただし1マスが50pxほどしかないので、**集合〜解散と場所はスマホでは出さない**
         （入れると文字が潰れて読めない）。押すと下の一覧に全部出る。
       ⚠ 小さい帯は指で押しにくいので、**マスごと押せる**ようにしてある（JS側）。 */
    @media (max-width: 720px) {
      #jobCalGrid { gap: 3px; }
      .jc-cell { min-height: 58px; padding: 2px; cursor: pointer; }
      .jc-cell.empty { cursor: default; }
      /* ⚠ 案件が無い日のマスも出す＝カレンダーの形（並び）を崩さないため。 */
      .jc-cell .dnum { font-size: 10px; }
      .jc-job { font-size: 9.5px; padding: 1px 3px; line-height: 1.25; }
      /* 集合〜解散・場所はスマホでは隠す（マスに入りきらない）。押すと下の一覧で見られる。 */
      .jc-job .jc-sub { display: none; }
      .jc-legend .jc-job { font-size: 11px; padding: 3px 8px; }
      .jc-legend .jc-job .jc-sub { display: none; }
      .jc-only-sp { display: inline; }
      /* 1日に案件が多いときは、はみ出さずに「＋◯件」でまとめる。 */
      .jc-more { font-size: 9px; color: var(--muted); text-align: center; }
    }
    /* PCでは全部そのまま出す（「＋◯件」も4件目以降の折りたたみも使わない）。 */
    .jc-more { display: none; }
    @media (max-width: 720px) {
      .jc-more { display: block; }
      .jc-job.jc-over { display: none; }   /* スマホは3件まで。残りは「＋◯件」でまとめる */
    }
    /* いま開いている日のマス。どの日を見ているかが分かるようにする。 */
    .jc-cell.picked-day { border-color: var(--brand); box-shadow: 0 0 0 2px rgba(161, 92, 46, .18); }
    /* 色の凡例。見本のチップは本物と同じ class なので、色を変えればここも一緒に変わる。 */
    .jc-legend { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 2px 0; }
    .jc-legend .jc-job { width: auto; cursor: default; padding: 2px 8px; }
    /* タップした案件を、カレンダーのすぐ下に開く（2026-09-01 baba指摘）。
       ⚠ リストへ飛ばすと、カレンダーに戻るのに上までスクロールし直しになって面倒だった。 */
    .jc-detail { margin-top: 12px; border-top: 2px solid var(--line); padding-top: 10px; }
    .jc-detail-head {
      display: flex; align-items: center; justify-content: space-between;
      font-size: 12px; font-weight: 700; color: var(--muted); margin-bottom: 6px;
    }
    .jc-detail-close {
      border: 1px solid var(--line); background: var(--surface-3); border-radius: 999px;
      padding: 3px 12px; font-size: 12px; cursor: pointer; font-family: inherit; color: #6b5544;
    }
    .jc-detail-close:hover { background: var(--surface-hover); }
    /* いま開いている案件が、カレンダーのどれか分かるようにする。
       ⚠ 押しても見た目が変わらないと「反応しない」と思われる（2026-09-01 baba報告）。
         枠だけだと細いので、影も付けてはっきり分かるようにする。 */
    .jc-job.picked {
      outline: 2px solid var(--brand); outline-offset: 1px;
      box-shadow: 0 0 0 3px rgba(161, 92, 46, .18);
    }
    /* 開いた中身が「いま開いたもの」だと分かるように、少しだけ光らせる */
    @keyframes jcOpen { from { background: var(--brand-soft); } to { background: transparent; } }
    .jc-detail.just-opened, .job-row.just-opened { animation: jcOpen 1.8s ease-out; }

    .cal-head { display: flex; align-items: center; justify-content: center; gap: 14px; margin-bottom: 10px; }
    .cal-head .mon { font-size: 16px; font-weight: 700; }
    .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; }
    .cal-grid .dow { text-align: center; font-size: 11px; color: var(--muted); padding-bottom: 2px; }
    .cal-grid .dow.sun { color: var(--danger); }
    .cal-grid .dow.sat { color: var(--brand-ink); }
    .cell {
      aspect-ratio: 1/1; border-radius: 9px; border: 1px solid var(--line);
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      font-size: 13px; cursor: pointer; user-select: none; background: var(--surface-3);
    }
    .cell.empty { border: none; background: none; cursor: default; }
    /* その日のイベント件数（2026-10-07 スタッフ要望）。右上の小さな札。
       ⚠ 位置を浮かせているのは、NGの日の取り消し線が件数にまでかからないようにするため。 */
    .cell { position: relative; }
    .cell .cnt { position: absolute; top: 2px; right: 3px; font-size: 8.5px; font-weight: 700; line-height: 1;
      color: var(--muted); text-decoration: none; }
    .cell.s-event .cnt { color: #fff; opacity: .85; }
    .cell .st { font-size: 9px; margin-top: 1px; }
    .cell.s-ok   { background: var(--ok-soft);    border-color: #bbe3c6; color: #15803d; }
    .cell.s-ng   { background: var(--danger-soft); border-color: #f4c2c2; color: #b91c1c; text-decoration: line-through; }
    .cell.s-event { background: var(--brand-fill); border-color: var(--brand-dark); color: #fff; font-weight: 700; cursor: default; }
    .cell.s-event .st { font-size: 8px; }
    /* エントリー中の案件がある日（★） */
    .cell.s-entry { background: var(--brand-soft); border-color: var(--brand); color: var(--brand-dark); font-weight: 700; cursor: default; }
    .cell.s-entry .st { font-size: 8px; }
    .legend { display: flex; gap: 14px; justify-content: center; margin: 12px 0 4px; font-size: 11.5px; flex-wrap: wrap; }
    .legend span { display: inline-flex; align-items: center; gap: 5px; }
    .dot { width: 12px; height: 12px; border-radius: 4px; display: inline-block; border: 1px solid var(--line); }
    .dot.ok { background: var(--ok-soft); border-color: #bbe3c6; }
    .dot.ng { background: var(--danger-soft); border-color: #f4c2c2; }
    .dot.event { background: var(--brand-fill); border-color: var(--brand-dark); }
    .dot.entry { background: var(--brand-soft); border-color: var(--brand); }
    .field { margin-bottom: 14px; }
    .field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; }
    .field input, .field textarea {
      width: 100%; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px;
      font-size: 15px; font-family: inherit; background: var(--surface-3);
    }
    .submit-btn {
      width: 100%; background: var(--brand-fill); color: #fff; border: none; border-radius: 12px;
      padding: 14px; font-size: 15px; font-weight: 700; cursor: pointer; font-family: inherit;
    }
    .submit-btn:active { background: var(--brand-fill-hover); }
    .saved-msg { display: none; text-align: center; color: #15803d; font-size: 13px; margin-top: 10px; }

    /* ===== 確定アサイン（既存スマホ画面から移植） ===== */
    .assign-wrap { max-width: 620px; margin: 0 auto; }
    .assign-item { display: flex; gap: 12px; align-items: center; padding: 12px 4px; border-bottom: 1px solid var(--line); color: var(--ink); cursor: pointer; }
    .assign-item:last-child { border-bottom: none; }
    .assign-item:hover { background: #faf6ee; text-decoration: none; border-radius: 8px; }
    .assign-date { background: var(--brand-fill); color: #fff; border-radius: 10px; text-align: center; padding: 6px 0 5px; width: 54px; flex-shrink: 0; line-height: 1.15; }
    .assign-date .d { font-size: 15px; font-weight: 700; }
    .assign-date .dow { font-size: 11px; }
    .assign-info { flex: 1; min-width: 0; }
    .assign-info .t { font-weight: 700; font-size: 14px; }
    .assign-info .meta { font-size: 12px; color: var(--muted); margin-top: 2px; }
    /* 確定アサインの行の中の小さな色文字（JSで作る。2026-12-02 直書きからクラスへ＝黒で色を変えられるように） */
    .assign-info .ai-pub { font-size: 11px; color: #15803d; font-weight: 700; }
    .assign-info .ai-role { color: #b45309; font-weight: 700; }
    .assign-info .ai-tap { color: #2563eb; font-weight: 700; }
    .assign-info .ai-role-past { color: #6b7280; font-weight: 700; }
    .pos-item .pos-sel { background: var(--surface-3); }
    .assign-arrow { color: var(--muted); font-size: 20px; flex-shrink: 0; }
    /* 確定アサインの詳細（タップで開く）。当日必要な情報＝持ち物・服装・注意事項・集合場所の詳細 */
    .assign-detail { padding: 0 4px 12px; }
    .ad-box { background: #faf6ee; border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; }
    .ad-row { display: flex; gap: 10px; padding: 5px 0; border-bottom: 1px dashed var(--line); font-size: 13px; }
    .ad-row:last-of-type { border-bottom: none; }
    .ad-l { flex: 0 0 108px; color: var(--muted); font-weight: 700; }
    .ad-v { flex: 1; min-width: 0; word-break: break-word; }
    .ad-note { margin-top: 8px; font-size: 11.5px; color: var(--muted); line-height: 1.6; }
    @media (max-width: 720px) {
      .ad-row { flex-direction: column; gap: 2px; }
      .ad-l { flex: none; }
    }

    .empty-note { text-align: center; color: var(--muted); font-size: 13px; padding: 24px 0; }

    /* 終わった案件（2026-09-07）。これからの予定と見分けが付くよう、日付の色を落として灰色にする。 */
    .pastToggle { width: 100%; padding: 10px; border: 1px solid var(--line); background: #f8f8f6; color: var(--ink);
                  border-radius: 10px; font-size: 14px; font-weight: 700; cursor: pointer; }
    .pastToggle:hover { background: #f1efe9; }
    .assign-item.past .assign-date { background: #9ca3af; }
    .assign-item.past .assign-info .t { color: #4b5563; }
    .pastMonth { margin: 14px 0 2px; font-size: 13px; font-weight: 700; color: var(--muted);
                 border-bottom: 1px dashed var(--line); padding-bottom: 4px; }

    /* ===== 設定タブ ===== */
    .settings-wrap { max-width: 560px; margin: 0 auto; }
    /* 便利リンク集（Notion・アンケートフォーム等）。1行まるごとタップできる大きさにする。 */
    .lk-items { display: flex; flex-direction: column; gap: 8px; }
    .lk-item {
      display: flex; align-items: center; gap: 12px; text-decoration: none;
      border: 1px solid var(--line); border-radius: 12px; padding: 13px 14px; background: var(--surface-3);
    }
    .lk-item:active { background: var(--brand-soft); }
    .lk-item .lk-txt { flex: 1; min-width: 0; }
    .lk-item .lk-name { font-size: 14.5px; font-weight: 700; color: var(--ink); overflow-wrap: anywhere; }
    .lk-item .lk-memo { font-size: 12px; color: var(--muted); margin-top: 2px; overflow-wrap: anywhere; }
    .lk-item .lk-go { flex: 0 0 auto; font-size: 13px; color: var(--muted); }
    .lk-none { font-size: 13px; color: var(--muted); margin: 0; line-height: 1.7; }
    /* プロフィール：身長・靴・服サイズを横3列に */
    .field-row3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
    .field-row2 { display: grid; grid-template-columns: 1fr 1.4fr; gap: 10px; }
    .field select {
      width: 100%; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px;
      font-size: 15px; font-family: inherit; background: var(--surface-3);
    }
    /* ポジションのスイッチ一覧 */
    .pos-list { display: flex; flex-direction: column; gap: 2px; margin-bottom: 14px; }
    .pos-item {
      display: flex; align-items: center; gap: 12px; padding: 11px 4px;
      border-bottom: 1px solid var(--line); cursor: pointer; user-select: none;
    }
    .pos-item:last-child { border-bottom: none; }
    .pos-name { flex: 1; font-size: 14px; font-weight: 600; color: var(--ink); }
    .pos-name .note { display: block; font-size: 11.5px; font-weight: 400; color: var(--muted); margin-top: 1px; }
    /* ON/OFFスイッチ（見た目だけのトグル） */
    .switch { position: relative; width: 46px; height: 26px; flex-shrink: 0; }
    .switch input { opacity: 0; width: 0; height: 0; }
    .switch .track {
      position: absolute; inset: 0; background: #d8cfc0; border-radius: 999px;
      transition: background .15s;
    }
    .switch .track::before {
      content: ''; position: absolute; left: 3px; top: 3px; width: 20px; height: 20px;
      background: #fff; border-radius: 50%; transition: transform .15s; box-shadow: 0 1px 2px rgba(0,0,0,.2);
    }
    .switch input:checked + .track { background: var(--brand-fill); }
    .switch input:checked + .track::before { transform: translateX(20px); }

    /* アカウント欄 */
    .acct-row {
      display: flex; justify-content: space-between; align-items: baseline; gap: 10px;
      padding: 10px 2px; border-bottom: 1px solid var(--line); margin-bottom: 14px; flex-wrap: wrap;
    }
    .acct-label { font-size: 13px; color: var(--muted); font-weight: 600; }
    .acct-value { font-size: 14px; color: var(--ink); font-weight: 600; overflow-wrap: anywhere; }
    .line-btn {
      width: 100%; background: var(--surface-3); color: var(--brand-dark); border: 1px solid var(--line);
      border-radius: 12px; padding: 13px; font-size: 14px; font-weight: 700; cursor: pointer;
      font-family: inherit; margin-bottom: 10px;
    }
    .line-btn:active { background: var(--surface-hover); }
    .line-btn.danger { color: var(--danger); border-color: #f0b9b9; }
    .line-btn.danger:active { background: var(--danger-soft); }

    /* ===== 広い画面（PC）向けの微調整 ===== */
    @media (min-width: 720px) {
      .s-header { padding: 16px 26px 14px; }
      .s-tabs { padding: 10px 22px; top: 60px; }
      /* PCは5つとも1段に収まるので、長いタブ名に戻す。 */
      .s-tabs button { flex: 1 1 auto; min-width: 110px; font-size: 13px; padding: 9px 12px; gap: 5px; }
      .s-tabs button .lb-l { display: inline; }
      .s-tabs button .lb-s { display: none; }
      .s-body { padding: 22px 24px 40px; }
    }

    /* ===== 黒ベース（2026-09-09）=====
       白い面と茶色の文字を、黒地でも読める色に置き換える。
       ⚠ 色の意味（緑＝OK・エントリー中／赤＝NG・注意／橙＝締切／青＝確定）は変えない。
       ⚠ 変数（--panel など）の定義は public/ecs/style.css にある。
       ⚠ 黒のときのアクセントはまぶしいオレンジなので、オレンジで塗ったボタンの文字は
          白ではなく濃い色にする（共通CSSの .btn.primary と同じ考え方）。 */
    /* タブ */
    html[data-theme="dark"] .s-tabs button { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .s-tabs button.active { color: #ffffff; }
    /* 稼働希望の月切り替え */
    html[data-theme="dark"] .pref-month-nav .pm-btn { background: var(--surface-3); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .pref-month-nav .pm-btn:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .pref-month-nav .pm-btn.off { color: var(--muted); background: #20242b; border-color: #2f343d; }
    html[data-theme="dark"] .pref-month-nav .pm-sel { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    /* お知らせ */
    html[data-theme="dark"] .notice { color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .notice b { color: var(--warn-ink); }
    html[data-theme="dark"] .extra-notice { color: var(--danger-ink); border-color: var(--danger-line); }
    html[data-theme="dark"] .extra-notice b { color: var(--danger-ink); }
    html[data-theme="dark"] .news-mine { color: var(--ink); }
    /* 絞り込み */
    html[data-theme="dark"] .job-filter input,
    html[data-theme="dark"] .job-filter select { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .job-filter .jf-today { background: var(--surface-3); }
    html[data-theme="dark"] .job-toggles .jf-tg { background: var(--surface-3); }
    html[data-theme="dark"] .job-toggles .jf-tg.on { color: #ffffff; }
    /* 「🔥 追加案件のみ」は黒地だと赤が強すぎて主張が激しい（2026-09-09 baba指摘）。
       意味（赤＝追加案件）は変えず、押していないときは落ち着いた赤、押したときだけ濃い赤にする。 */
    html[data-theme="dark"] .job-toggles .jf-tg.extra { border-color: #7a3b3b; color: var(--danger-ink); }
    html[data-theme="dark"] .job-toggles .jf-tg.extra.on { background: #8f3a3a; border-color: #8f3a3a; color: #fff; }
    /* 募集案件の行 */
    html[data-theme="dark"] .job-row { background: var(--panel); }
    html[data-theme="dark"] .job-row.applied { background: #1b2a20; border-color: var(--ok-line); }
    html[data-theme="dark"] .job-row.extra { border-color: var(--danger-line); }
    /* 募集の状態の色（リストのバッジとカレンダーのチップで共通。上の :root と同じ役割） */
    html[data-theme="dark"] {
      --job-applied-fg: var(--ink); --job-applied-bd: var(--ok-line);
      --job-closed-bg: var(--chip-bg); --job-closed-fg: var(--muted);
    }
    /* 実施形態のバッジ */
    html[data-theme="dark"] .fbadge.fmt-real   { background: var(--ok-soft); color: var(--ink); }
    html[data-theme="dark"] .fbadge.fmt-long   { background: var(--warn-soft); color: var(--ink); }
    html[data-theme="dark"] .fbadge.fmt-online { background: var(--info-soft); color: var(--ink); }
    html[data-theme="dark"] .fbadge.fmt-arena  { background: var(--accent2-soft); color: var(--ink); }
    html[data-theme="dark"] .fbadge.fmt-other  { background: #12302c; color: var(--ink); }
    html[data-theme="dark"] .fbadge.fmt-etc    { background: var(--chip-bg); color: var(--muted); }
    /* 小さなタグ（追加・宿泊は元から濃い色なのでそのまま） */
    html[data-theme="dark"] .tag-mini.yobi { color: var(--warn-ink); }
    html[data-theme="dark"] .tag-mini.reha { background: var(--chip-bg); color: var(--muted); }
    html[data-theme="dark"] .tag-mini.setup { background: var(--ok-soft); color: var(--ink); }
    html[data-theme="dark"] .tag-mini.series { background: var(--info-soft); color: var(--ink); }
    html[data-theme="dark"] .tag-mini.size { background: var(--chip-bg); color: var(--muted); }
    html[data-theme="dark"] .tag-mini.rep  { background: var(--chip-bg); color: var(--muted); }
    html[data-theme="dark"] .tag-mini.repeat { background: var(--ok-soft); color: var(--ink); }
    html[data-theme="dark"] .tag-mini.office { background: var(--accent2-soft); color: var(--ink); }
    /* 担当からの伝達・エラー表示 */
    html[data-theme="dark"] .jr-note { color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .jr-error { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink); }
    /* 締切・残り人数のチップ */
    html[data-theme="dark"] .chip.deadline { color: var(--warn-ink); }
    html[data-theme="dark"] .chip.slots    { color: var(--ink); }
    html[data-theme="dark"] .chip.slots.few{ color: var(--danger-ink); }
    html[data-theme="dark"] .chip.full     { background: var(--chip-bg); color: var(--muted); }
    /* コメント欄・エントリーボタン */
    html[data-theme="dark"] .cmt-toggle { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .cmt-toggle:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .cmt-toggle.on { border-color: var(--warn-line); color: var(--ink); }
    html[data-theme="dark"] .jr-cmt-ok { color: var(--ink); }
    html[data-theme="dark"] .jr-cmt-hint { color: var(--muted); }
    html[data-theme="dark"] .jr-comment { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .apply-btn-sm { color: #ffffff; }
    html[data-theme="dark"] .apply-btn-sm.cancel { background: var(--surface-3); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .apply-btn-sm.disabled { background: var(--chip-bg); color: var(--muted); }
    html[data-theme="dark"] .apply-btn-sm.confirm { color: #fff; }
    /* 稼働希望・募集カレンダー */
    html[data-theme="dark"] .m-card { background: var(--panel); }
    html[data-theme="dark"] .jv-tab { background: var(--surface-3); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .jv-tab.active { color: #ffffff; }
    html[data-theme="dark"] .jc-nav { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .jc-nav:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .jc-cell { background: var(--panel); }
    html[data-theme="dark"] .jc-cell.empty { background: none; }
    html[data-theme="dark"] .jc-job { background: var(--surface-3); }
    html[data-theme="dark"] .jc-job.confirmed { background: var(--info-soft); color: var(--ink); border-color: #2c5070; }
    html[data-theme="dark"] .jc-detail-close { background: var(--surface-3); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .jc-detail-close:hover { background: var(--surface-hover); }
    /* 稼働希望のマス */
    html[data-theme="dark"] .cell { background: var(--panel); }
    html[data-theme="dark"] .cell.empty { background: none; }
    /* ⚠ タブの中の件数バッジ＝白い面に明るいオレンジの文字だと読めない（1.9:1・2026-09-09 デザイナー指摘）。
       黒のときは「暗い茶の面＋明るい琥珀の文字」にする。 */
    html[data-theme="dark"] .s-tabs button.active .pill { background: var(--brand-soft); color: var(--warn-ink); }
    /* ⚠ 稼働希望カレンダーの ○ と × は、面の色の差が小さすぎて見分けられなかった。
       小さい印（.dot）は面そのものを色にし、マスは左に色の帯を足す（面の濃さに頼らない）。
       ⚠ スタッフが自分の出られる日を間違える場所なので、ここは弱くしない。 */
    html[data-theme="dark"] .dot.ok { background: #3f8f63; border-color: #5cbf8a; }
    html[data-theme="dark"] .dot.ng { background: #a04f4f; border-color: var(--danger-ink); }
    html[data-theme="dark"] .cell.s-ok { box-shadow: inset 3px 0 0 var(--ok-ink); }
    html[data-theme="dark"] .cell.s-ng { box-shadow: inset 3px 0 0 var(--danger-ink); }
    html[data-theme="dark"] .cell.s-ok { border-color: var(--ok-line); color: var(--ink); }
    html[data-theme="dark"] .cell.s-ng { border-color: var(--danger-line); color: var(--ink); }
    html[data-theme="dark"] .cell.s-event { color: #ffffff; }
    html[data-theme="dark"] .dot.ok { border-color: var(--ok-line); }
    html[data-theme="dark"] .dot.ng { border-color: var(--danger-line); }
    /* 入力欄・保存ボタン */
    html[data-theme="dark"] .field input,
    html[data-theme="dark"] .field textarea,
    html[data-theme="dark"] .field select { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .submit-btn { color: #ffffff; }
    html[data-theme="dark"] .saved-msg { color: var(--ink); }
    /* 確定アサイン */
    html[data-theme="dark"] .assign-item:hover { background: var(--surface-3); }
    html[data-theme="dark"] .assign-date { color: #ffffff; }
    html[data-theme="dark"] .ad-box { background: var(--surface-2); }
    html[data-theme="dark"] .pastToggle { background: var(--surface-3); }
    html[data-theme="dark"] .pastToggle:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .assign-item.past .assign-info .t { color: var(--muted); }
    /* 設定タブ */
    html[data-theme="dark"] .lk-item { background: var(--panel); }
    html[data-theme="dark"] .line-btn { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .line-btn:active { background: var(--surface-hover); }
    html[data-theme="dark"] .line-btn.danger { border-color: var(--danger-line); }
    html[data-theme="dark"] .switch .track { background: var(--field-line); }
    /* 黒地で沈んでいた色文字・白く浮いていた選択欄（2026-12-02 直書きの色を変数へ寄せたときの点検） */
    html[data-theme="dark"] .pos-item .pos-sel { background: var(--surface-2); color: var(--ink); }
    html[data-theme="dark"] .assign-info .ai-pub { color: var(--ink); }
    html[data-theme="dark"] .assign-info .ai-role { color: var(--ink); }
    html[data-theme="dark"] .assign-info .ai-tap { color: var(--muted); }
    html[data-theme="dark"] .assign-info .ai-role-past { color: var(--muted); }
    html[data-theme="dark"] .sr-sum.all, html[data-theme="dark"] .sr-item .sr-st.done { color: var(--ink); }
    html[data-theme="dark"] .sr-sum.part { color: var(--warn-ink); }

    /* ===== 黒テーマの文字色は「赤＝大事」「黄＝注意」の2色だけ（2026-12-02 小沼さん・案A）=====
       それ以外の色つき文字（緑・青・紫・橙）は ふつうの文字色(--ink)か控えめ(--muted)にそろえる。
       札・バッジの淡い背景は残して種類の見分けに使い、文字だけ --ink にする。
       ⚠ 黒（dark）のときだけ。いつもの色・会社カラー（orange）は変えない。 */
    html[data-theme="dark"] .bonus-got { color: var(--ink); }
    html[data-theme="dark"] .bonus-next b { color: var(--ink); }
    html[data-theme="dark"] .news-what { color: var(--ink); }
    html[data-theme="dark"] .sr-item .sr-st.go { color: var(--muted); }
    html[data-theme="dark"] .cell.s-entry { color: var(--ink); }
    html[data-theme="dark"] .jc-nav,
    html[data-theme="dark"] .line-btn { color: var(--ink); }
    html[data-theme="dark"] .line-btn.danger { color: var(--danger-ink); }
    html[data-theme="dark"] .jr-date .sat,
    html[data-theme="dark"] .jc-cell.sat .dnum,
    html[data-theme="dark"] .cal-grid .dow.sat { color: var(--ink); }
    html[data-theme="dark"] .jc-job.closed { color: var(--muted); }
    html[data-theme="dark"] .jr-date .sun,
    html[data-theme="dark"] .jc-cell.sun .dnum,
    html[data-theme="dark"] .cal-grid .dow.sun { color: var(--danger-ink); }

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
       ⚠ 既定（ベージュ）の見た目は変えない。 */

    /* 募集の状態の色（リストのバッジとカレンダーのチップが同じ入れ物を見ている）。
       募集中＝探す対象なので面のまま濃い緑＋白文字（白地で 5.0:1）。
       エントリー中＝まだ決まっていない＝藍。締切・満員＝薄茶をやめて灰。 */
    html[data-theme="orange"] {
      --job-open-bg: #15803d;    --job-open-fg: #ffffff;
      --job-applied-bg: #eef2ff; --job-applied-fg: #4338ca; --job-applied-bd: #c7d2fe;
      --job-closed-bg: var(--chip-bg);  --job-closed-fg: var(--chip-ink);
    }
    /* エントリー済みのカード・印も藍にそろえる（緑＝確定と取り違えないようにする）。 */
    html[data-theme="orange"] .job-row.applied { border-color: #c7d2fe; background: #f7f8ff; box-shadow: inset 4px 0 0 #4338ca; }
    html[data-theme="orange"] .applied-mark { background: #4338ca; }
    html[data-theme="orange"] .apply-btn-sm.cancel { color: #4338ca; border-color: #c7d2fe; }
    html[data-theme="orange"] .apply-btn-sm.disabled { background: var(--chip-bg); color: var(--muted); }
    /* 確定アサインは「面をべた塗りの青」にする＝薄い藍（エントリー中）と見間違えないようにする。 */
    html[data-theme="orange"] .jc-job.confirmed { background: #1d4ed8; color: #ffffff; border-color: #1d4ed8; }

    /* 実施形態バッジ＝面はグレーにそろえ、意味は文字色で出す
       （淡い面＋中間色の文字は白地で 3.7〜4.3:1 しかなく読みにくい）。 */
    html[data-theme="orange"] .fbadge.fmt-real   { background: var(--chip-bg); color: var(--ok-ink); }
    html[data-theme="orange"] .fbadge.fmt-long   { background: var(--chip-bg); color: var(--warn-ink); }
    html[data-theme="orange"] .fbadge.fmt-online { background: var(--chip-bg); color: var(--info-ink); }
    html[data-theme="orange"] .fbadge.fmt-arena  { background: var(--chip-bg); color: var(--accent2-ink); }
    html[data-theme="orange"] .fbadge.fmt-other  { background: var(--chip-bg); color: #0f766e; }
    html[data-theme="orange"] .fbadge.fmt-etc    { background: var(--chip-bg); color: var(--chip-ink); }

    /* 参考情報の小タグ・チップ＝薄茶をやめて灰 */
    html[data-theme="orange"] .tag-mini.reha { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .tag-mini.size { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .tag-mini.rep  { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .chip.full     { background: var(--chip-bg); color: var(--chip-ink); }

    /* 押せる面・ホバー */
    html[data-theme="orange"] .cmt-toggle:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .jc-nav:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .jc-detail-close { color: #4b5563; }
    html[data-theme="orange"] .jc-detail-close:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .jv-tab { color: #4b5563; }
    html[data-theme="orange"] .line-btn:active { background: var(--surface-hover); }
    html[data-theme="orange"] .pastToggle { background: var(--surface-2); }
    html[data-theme="orange"] .pastToggle:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .jc-job.picked { box-shadow: 0 0 0 3px rgba(31, 35, 40, .14); }

    /* 稼働希望の月切り替え（茶の枠・茶の文字をやめる） */
    html[data-theme="orange"] .pref-month-nav .pm-btn { color: #4b5563; border-color: var(--field-line); }
    html[data-theme="orange"] .pref-month-nav .pm-btn:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .pref-month-nav .pm-btn.off { color: var(--muted-dim); background: var(--surface-2); border-color: var(--field-line); }
    html[data-theme="orange"] .pref-month-nav .pm-sel { color: var(--ink); border-color: var(--field-line); }

    /* 稼働希望カレンダー。⚠ ○（緑）×（赤）はそのまま＝白地で読めている。
       確定アサインの日は橙のべた塗りをやめて青（確定＝青。橙は「仮」だけに使う）。
       エントリー中の日は薄い藍＝まだ決まっていない、を面の濃さで区別する。 */
    html[data-theme="orange"] .cell.s-event { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    html[data-theme="orange"] .dot.event { background: #1d4ed8; border-color: #1d4ed8; }
    html[data-theme="orange"] .cell.s-entry { background: #eef2ff; border-color: #c7d2fe; color: #4338ca; }
    html[data-theme="orange"] .dot.entry { background: #eef2ff; border-color: #c7d2fe; }

    /* 確定アサインの一覧・詳細 */
    html[data-theme="orange"] .assign-item:hover { background: var(--surface-2); }
    html[data-theme="orange"] .ad-box { background: var(--surface-2); }

    /* 土曜＝青（橙にする意味がないため。日曜の赤はそのまま） */
    html[data-theme="orange"] .jr-date .sat { color: #1d4ed8; }
    html[data-theme="orange"] .jc-cell.sat .dnum { color: #1d4ed8; }
    html[data-theme="orange"] .cal-grid .dow.sat { color: #1d4ed8; }
  
  /* ⚠ 前泊のべた塗り橙は「仮」と紛れる（橙は仮だけに使う決まり）。
     移動・宿泊の情報は藍にそろえる（他画面の宿泊タグと同じ考え方）。 */
  html[data-theme="orange"] .tag-mini.stay { background: #4338ca; color: #fff; }
</style>
  @endverbatim
</head>
<body>
  <div class="staff-shell">

    <!-- ヘッダー -->
    <div class="s-header">
      <div class="app-name">ECS スタッフ画面</div>
      <div class="who">{{ Auth::user()->name ?? 'スタッフ' }} さん <span class="role">スタッフ</span></div>
      {{-- 請求書（第1歩・下書き・2026-12-09 小沼さん）。ECSのアサインから明細を出し、交通費・立替を入れて保存する。 --}}
      <a class="s-inv-link" href="/staff/invoice">🧾 請求書をつくる</a>
    </div>

    {{-- 請求書の案内（2026-12-09 小沼さん「ボタンがわかりづらい」）。差し戻し中／1〜5日で未提出のときだけ出る。 --}}
    @if (! empty($invoiceNotice))
      <div class="s-inv-notice {{ $invoiceNotice['kind'] === 'returned' ? 'returned' : '' }}">
        🧾 {{ $invoiceNotice['text'] }}<br>
        <a href="/staff/invoice?ym={{ $invoiceNotice['ym'] }}">→ 請求書をひらく</a>
      </div>
    @endif

    {{-- 生年月日がまだの人だけに出す、控えめな案内（2026-12-09 小沼さん）。
         ⚠ 必須にはしない（入れなくても画面は使える）。入れたら出なくなる。
         「プロフィールへ」は設定タブを開いて、生年月日の欄まで送る。JSが動かなくても #tab-settings で設定タブが開く。 --}}
    @if (! empty($needBirthDate))
      <div id="birthNotice" style="margin:8px 12px 0; padding:8px 12px; border-radius:8px; background:var(--surface-2, #f4f6fa);
           border:1px solid var(--line, #dde3ec); font-size:13px; line-height:1.6;">
        生年月日の登録をお願いします（飛行機・宿の手配に使います）→
        <a href="#tab-settings" onclick="return goBirthField();" style="font-weight:700;">プロフィールへ</a>
      </div>
    @endif

    <!-- タブ -->
    <div class="s-tabs">
      {{-- タブ名は画面幅で長短を出し分ける（lb-l＝PC用の長い名前／lb-s＝スマホ用の短い名前）。
           スマホは5つを2段（3＋2）に並べるため、長いままだと1マスに収まらない。 --}}
      <button class="active" data-tab="tab-jobs" onclick="switchTab(this)">
        <span class="ti">📋</span><span class="lb-l">募集中の案件</span><span class="lb-s">募集中</span> <span class="pill" id="openCount">0</span>
      </button>
      <button data-tab="tab-pref" onclick="switchTab(this)"><span class="ti">📅</span><span class="lb-l">稼働希望</span><span class="lb-s">稼働希望</span></button>
      <button data-tab="tab-assign" onclick="switchTab(this)"><span class="ti">✓</span><span class="lb-l">確定アサイン</span><span class="lb-s">アサイン</span></button>
      <button data-tab="tab-links" onclick="switchTab(this)"><span class="ti">🔗</span><span class="lb-l">リンク集</span><span class="lb-s">リンク</span></button>
      <button data-tab="tab-settings" onclick="switchTab(this)"><span class="ti">⚙️</span><span class="lb-l">設定</span><span class="lb-s">設定</span></button>
    </div>

    <div class="s-body">

      <!-- ===== タブ1：募集中の案件（エントリーできる） ===== -->
      <div class="tab-panel active" id="tab-jobs">
        {{-- 体験用アカウントのときの注意。応募・希望が保存されないので、押す前に分かるようにする。 --}}
        @if (!empty($mockOnly))
          <div class="notice" style="background:var(--danger-soft);border-color:var(--danger);">
            ⚠ <b>これは体験用のアカウントです。</b>エントリー（応募）や稼働希望を押しても<b>保存されません</b>（見本）。
            実際に試すときは、発行されたスタッフのアカウントでログインしてください。
          </div>
        @endif
        {{-- 🧪お試しスタッフになりかわっているとき（2026-12-17 小沼さん）。正本＝App\Support\TrialStaff・門＝ActAsTrialStaff。
             社員がスタッフ画面を開くと、いつも「お試しの子」として動く。エントリー→確定→請求書まで本物と同じに試せる。 --}}
        @if (!empty($trialBy))
          <div class="notice" style="background:var(--warn-soft, #fff7e0);border-color:var(--warn, #e0a800);">
            🧪 <b>お試しスタッフとして動いています</b>（{{ $myOffice !== '' ? $myOffice.'・' : '' }}{{ $trialBy->name }}さんが操作中）。<br>
            {{ $myOffice !== '' ? $myOffice.'の' : '' }}スタッフと同じ案件が出ます。エントリー・確定・請求書まで、本物と同じように試せます。
            人数や集計には数えず、チャットワークなど外への知らせも送りません。<br>
            <span style="font-size:12px;">社員の画面に戻るときは、このタブを閉じてください。お試しスタッフは1人だけなので、ほかの社員が同時に試すと混ざります。</span>
            {{-- ほかの拠点で試す（2026-12-18 小沼さん「東京の画面しか見れない」）。選んだ拠点はこのログインのあいだ覚える。 --}}
            <form method="POST" action="/staff-trial/office" style="margin-top:6px;">
              @csrf
              <label style="font-size:13px;">見る拠点：
                <select name="office" onchange="this.form.submit()">
                  @foreach (\App\Support\OfficeScope::options() as $o)
                    <option value="{{ $o }}" @selected($o === $myOffice)>{{ $o }}{{ $o === ($trialBy->office ?? '') ? '（自分の拠点）' : '' }}</option>
                  @endforeach
                </select>
              </label>
              <span style="font-size:12px;">選ぶと、その拠点のスタッフと同じ案件に切り替わります。</span>
            </form>
            <form method="POST" action="/staff-trial/reset" style="margin-top:6px;"
                  onsubmit="return confirm('お試しスタッフのエントリー・アサイン・稼働希望・請求書などを、ぜんぶ消します。よいですか？');">
              @csrf
              <button type="submit" class="btn sm">🧹 お試しの記録をぜんぶ消す</button>
            </form>
          </div>
        @endif
        @if (session('trial_status'))
          <div class="notice">{{ session('trial_status') }}</div>
        @endif
        {{-- お知らせ文は DB（settings.staff_notice）から。担当が公開ボードで保存すると全スタッフに反映される。
             空のときの既定文は、募集が0件のときに「募集が出ています」と出ないように出し分ける
             （2026-08-24＝案件を登録する前に開くと嘘になるため）。 --}}
        <div class="notice" id="staffNotice">
          📣 @if(!empty($notice)){{ $notice }}
          @elseif (!empty($recruitJobs) && count($recruitJobs))募集が出ています。気になる案件は「エントリーする」を押してください。<b>押し間違い防止のため、2回押すと決まります</b>（1回目は赤い「⚠ もう一度押すとエントリー」に変わるだけです）。担当が確認して、確定したら「確定アサイン」タブに入ります。（エントリー締切は案件ごとに表示しています）
          @else いまは募集中の案件はありません。募集が始まると、ここに案件が並びます。@endif
        </div>

        {{-- アクティブスタッフ増加計画（2026-09-17 baba要望）。本人の今月の回数と「あと◯回」だけを出す。
             ⚠ 会社のコスト・削減額・ほかの人の順位は出さない（あれは社員が見るもの）。
             ⚠ 共通設定で「実施中」にしていないあいだは、丸ごと出さない
               （やっていないのに「あと1回でボーナス」と出ると、約束していないお金の話になる）。
             ⚠ JavaScript を使わない＝画面のJSが壊れていても読める。
             ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
        @if (!empty($bonus))
          <div class="bonus-box">
            <div class="bonus-head">🔥 アクティブスタッフ増加計画</div>
            <div class="bonus-now">今月のアサイン <b>{{ $bonus['count'] }}回</b>
              @if ($bonus['rate'] > 0)
                <span class="bonus-got">＋{{ number_format($bonus['rate']) }}円/h 達成中</span>
              @endif
            </div>
            @if ($bonus['next'])
              <div class="bonus-next">
                @if ($bonus['next']['remain'] === 1)
                  <b>あと1回</b>で {{ $bonus['next']['count'] }}回に届きます（＋{{ number_format($bonus['next']['rate']) }}円/h）
                @else
                  あと<b>{{ $bonus['next']['remain'] }}回</b>で {{ $bonus['next']['count'] }}回に届きます（＋{{ number_format($bonus['next']['rate']) }}円/h）
                @endif
              </div>
            @else
              <div class="bonus-next">いちばん上の階層に届いています。ありがとうございます！</div>
            @endif
            <div class="bonus-rule">
              {{-- ⚠ 「h」のような**文字のすぐ後ろ**にBladeの命令を書くと命令として読まれず、
                   対になる終わりの命令だけが残って画面が真っ白（500）になる。
                   かならず タグ（</span>）や }} をはさんでから書くこと。 --}}
              @foreach ($bonusTiers as $t)<span>{{ $t['count'] }}回で＋{{ number_format($t['rate']) }}円/h</span>@if (! $loop->last)　/　@endif @endforeach<br>
              上がった時給は<b>その月の全部の回にさかのぼって</b>付きます（1回{{ $bonus['hours'] }}時間で計算）。数えるのは<b>確定したアサイン</b>だけです。
            </div>
          </div>
        @endif

        <div class="notice extra-notice" id="extraNotice" style="display:none;"></div>

        {{-- 🔔 最近の変更（あなたに関係するもの）＝社員側の編集履歴のうち、スタッフに関係するものだけ
             （2026-09-09 baba要望）。中身の選び方の正本＝App\Support\StaffProjectNews。
             ⚠ たたんだ状態で置く（開いたままだと、案件の一覧が下へ押し出されて探しにくい）。
             ⚠ JavaScript を使わない（details タグ）＝画面のJSが壊れても開ける。 --}}
        @if (!empty($news))
          <details class="news-box" id="newsBox">
            <summary>🔔 最近の変更（{{ count($news) }}件）<span id="newsUnread" class="news-new" style="display:none; margin-left:6px;"></span><span class="news-hint">集合時間や会場が変わったとき・新しい募集が出たときに出ます（枠の中をスクロールできます）</span></summary>
            <ul class="news-list">
              @foreach ($news as $n)
                {{-- ⚠ 「新しい募集が出ました」は行ごと目立たせる（2026-09-09 baba要望）。
                     変更のお知らせに埋もれると、いちばん見てほしいものが流れてしまう。 --}}
                <li class="{{ $n['action'] === 'created' ? 'is-new' : '' }}">
                  <span class="news-at">{{ $n['at'] }}</span>
                  {{-- ⚠ 企業名（お客様）も出す（baba「同じコンテンツが同日にあるかもしれないから」）。
                       案件名だけだと、同じ日に同じコンテンツが2件あると見分けられない。 --}}
                  <span class="news-name">
                    @if ($n['client'])<span class="news-client">{{ \App\Support\ClientName::withSama($n['client']) }}</span>@endif{{ $n['name'] }}@if ($n['date'])（{{ \Illuminate\Support\Carbon::parse($n['date'])->format('n/j') }}）@endif
                  </span>
                  @if ($n['mine'])<span class="news-mine">あなたの案件</span>@endif
                  @if ($n['action'] === 'created')
                    <span class="news-new">🆕 新しい募集が出ました</span>
                  @else
                    <span class="news-what">{{ $n['label'] }}が変わりました</span>
                    <span class="news-diff">{{ $n['from'] !== '' ? $n['from'] : '（空）' }} → <b>{{ $n['to'] !== '' ? $n['to'] : '（空）' }}</b></span>
                  @endif
                </li>
              @endforeach
            </ul>
            <p class="news-hint" style="margin:6px 0 0;">
              ※ ここに出るのは、<b>あなたが関わる案件</b>と<b>いま募集中の案件</b>の、
              スタッフに関係する変更（開催日・集合/解散時間・集合場所・会場・実施形態など）だけです。
              過去の案件の変更は出ません。
            </p>
            <p id="badgeAsk" class="news-hint" style="display:none; margin:6px 0 0;">
              📱 ホーム画面のECSのアイコンに、まだ見ていない件数を数字で出せます。
              <button type="button" onclick="askBadgePermission()">数字を出す</button>
            </p>
          </details>
          <script>
            // 🔢 ホーム画面のアイコンに「まだ見ていない最近の変更」の件数を出す（2026-12-09 小沼さん・案A）。
            // ⚠ アプリを開いたときに数字を付け直すだけ（閉じている間は増えない＝それはプッシュ通知＝案B）。
            // ⚠ 「見た」の記録はこの端末の中（localStorage）。どこまで見たかを履歴の番号（id）で覚える。
            // ⚠ はじめて開いた端末は、今ある分を「見た」にする（いきなり60のような数字を出さない）。
            // ⚠ iPhone は「通知を許可」した人だけ数字が出る（Appleの決まり）。下の「数字を出す」ボタンで許可を聞く。
            (function () { try {
              const ids = @json(array_column($news, 'id'));
              const KEY = 'ecsNewsSeenId';
              const maxId = ids.length ? Math.max(...ids) : 0;
              if (localStorage.getItem(KEY) === null) localStorage.setItem(KEY, String(maxId));
              const seen = Number(localStorage.getItem(KEY) || 0);
              const unread = ids.filter(id => id > seen).length;
              const mark = document.getElementById('newsUnread');
              const setBadge = n => { try {
                if (!('setAppBadge' in navigator)) return;
                n > 0 ? navigator.setAppBadge(n) : navigator.clearAppBadge();
              } catch (e) {} };
              if (unread > 0) { mark.textContent = '🆕 まだ見ていない ' + unread + '件'; mark.style.display = ''; }
              setBadge(unread);
              document.getElementById('newsBox').addEventListener('toggle', function () {
                if (!this.open) return;
                localStorage.setItem(KEY, String(maxId));
                mark.style.display = 'none';
                setBadge(0);
              });
              const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
              if (standalone && 'setAppBadge' in navigator && 'Notification' in window && Notification.permission === 'default') {
                document.getElementById('badgeAsk').style.display = '';
              }
            } catch (e) {} })();
            function askBadgePermission() { try {
              Notification.requestPermission().then(() => { document.getElementById('badgeAsk').style.display = 'none'; });
            } catch (e) {} }
          </script>
        @else
          {{-- 変更が0件のときは、前に付いた数字を消す（残ったままにしない）。 --}}
          <script>try { if ('clearAppBadge' in navigator) navigator.clearAppBadge(); } catch (e) {}</script>
        @endif

        <div class="job-filter">
          <input type="text" id="jobKw" placeholder="🔍 案件名・会場で探す" oninput="renderJobs()">
          <select id="jobArea" onchange="renderJobs()">
            <option value="">エリアすべて</option>
            <option value="千葉">千葉</option>
            <option value="東京">東京</option>
            <option value="オンライン">オンライン</option>
          </select>
          <input type="date" id="jobFrom" onchange="renderJobs()" title="この日以降の案件を表示します">
          <button type="button" class="jf-today" onclick="setJobToday()">今日から</button>
        </div>

        {{-- 絞り込みボタン。以前「状態」はプルダウンだったが、スマホでは押しにくく
             選んでいることも分かりにくかったので、押すと色が変わるボタンにした。
             「募集中」「エントリー中」はどちらか片方だけ（もう一度押すと解除）。
             「追加案件」はそれとは別に、重ねて絞り込める。 --}}
        <div class="job-toggles">
          <button type="button" class="jf-tg" id="jfOpen" onclick="setJobState('open')"
                  title="まだ入れる案件だけにしぼります。エントリー済みの案件も残るので、どれに応募したか見返しながら選べます（締切・満員は出ません）。">📋 募集中のみ</button>
          <button type="button" class="jf-tg" id="jfApplied" onclick="setJobState('applied')"
                  title="自分がエントリーした案件だけにしぼります。">★ エントリー中のみ</button>
          <button type="button" class="jf-tg extra" id="jfExtra" onclick="toggleExtraOnly()">🔥 追加案件のみ</button>
          {{-- 「東北の案件のみ」（2026-11-20 小沼さん）。東北の案件を東京のスタッフにも出す運用にしたので、
               東北にチェックして東北の案件だけに絞ってからエントリーできるようにする。
               見分け方＝案件の拠点（office）が「東北」か、会場住所が東北6県（12/2：東北は東京管轄で拠点が東京のこともある・正本 TohokuArea）。ほかの絞り込みと重ねて使える。
               ⚠ 一覧に東北の案件と、それ以外の拠点の案件が両方あるときだけ出す（東北だけ／東北なしなら押す意味が無いので隠す）。 --}}
          <label class="jf-tg jf-chk" id="jfTohokuWrap" style="display:none;"
                 title="東北の拠点の案件だけにしぼります。">
            <input type="checkbox" id="jfTohoku" onchange="toggleTohokuOnly()"> 東北の案件のみ
          </label>
        </div>

        {{-- 表示の切替（リスト／カレンダー）。2026-09-01 baba要望。
             上の絞り込みは、どちらの表示にも同じように効く。 --}}
        <div class="job-views">
          <button type="button" class="jv-tab active" id="jvList" onclick="switchJobView('list')">📋 リスト</button>
          <button type="button" class="jv-tab" id="jvCal" onclick="switchJobView('cal')">📅 カレンダー</button>
        </div>

        <div class="sec-title" id="jobSecTitle">募集中の案件</div>
        <div class="job-grid" id="jobGrid"></div>

        {{-- カレンダー表示。日付のマスに、その日の募集案件を並べる。 --}}
        <div id="jobCal" style="display:none;">
          <div class="cal-head">
            <button type="button" class="jc-nav" onclick="shiftJobMonth(-1)" title="前の月へ">‹</button>
            <div class="mon" id="jobCalMon">—</div>
            <button type="button" class="jc-nav" onclick="shiftJobMonth(1)" title="次の月へ">›</button>
          </div>
          <div class="cal-grid" id="jobCalGrid">
            @foreach (\App\Support\WeekStart::order() as $__dw)<div class="dow{{ $__dw === 0 ? ' sun' : ($__dw === 6 ? ' sat' : '') }}">{{ ['日','月','火','水','木','金','土'][$__dw] }}</div>@endforeach
          </div>
          {{-- 色の意味は画面にも出す。文章だけで説明すると、色を変えたときに食い違うため。
               ⚠ 見本のチップは本物と同じ class を使う＝色が変わればここも自動でそろう。 --}}
          <div class="jc-legend">
            <span class="jc-job open">募集中</span>
            <span class="jc-job applied">エントリー中</span>
            <span class="jc-job closed">締切・満員</span>
            <span class="jc-job open extra">追加案件</span>
            <span class="jc-job confirmed">確定（あなたの担当）</span>
          </div>
          <p class="jc-hint">
            案件をタップすると、<b>すぐ下に一覧が開いて、その案件のところまで動きます</b>。ほかの案件もそのまま見られて、エントリーもできます。<br>
            青い<b>「確定」</b>は、あなたの担当が決まっている日です。タップすると「確定アサイン」タブが開いて、持ち物や集合場所が見られます。<br>
            <span class="jc-only-sp">スマホでは幅が足りないので、マスの中には<b>案件名だけ</b>を出しています。<b>集合〜解散と場所は、押すと下の一覧に出ます</b>（日付のマスのどこを押しても開きます）。</span>
          </p>
          <div class="empty-note" id="jobCalEmpty" style="display:none;">この月には、条件に合う案件がありません。「‹ ›」で前後の月を見てください。</div>
          {{-- タップした案件の中身。リストとまったく同じカードをここに出す（作り方は buildJobRow の1つだけ）。 --}}
          <div id="jobCalDetail" class="jc-detail" style="display:none;">
            <div class="jc-detail-head">
              <span id="jobCalDetailDay">押した日の案件</span>
              <button type="button" class="jc-detail-close" onclick="closeJobDetail()">✕ 閉じる</button>
            </div>
            <div class="job-grid" id="jobCalDetailBody"></div>
          </div>
        </div>

        <div class="empty-note" id="jobEmpty" style="display:none;">条件に合う案件がありません。</div>
      </div>

      <!-- ===== タブ2：稼働希望 ===== -->
      <div class="tab-panel" id="tab-pref">
        <div class="pref-wrap">
          {{-- 見出しは対象月から計算（当月）。以前は2026年7月が直書きで、保存対象月とズレていた。
               ⚠ 締切の表示はやめた（2026-08-25 baba）。「前月25日」を自動計算して出していたが、
                 実際の運用の締切と合っておらず、過ぎた日付が出て混乱のもとになるため。
                 締切の連絡はLINEで行う（ECS＝見せる・記録する／LINE＝連絡する、の分担どおり）。 --}}
          <div class="notice"><b>{{ $prefMeta['label'] }}分</b>の希望を入力中</div>

          {{-- 月の切り替え（2026-08-21 baba要望）。当月〜3か月先を行き来できる。 --}}
          <div class="pref-month-nav">
            @if ($prefMeta['prev'])
              <a class="pm-btn" href="/staff-portal?period={{ $prefMeta['prev'] }}#tab-pref">‹ {{ $prefMeta['prevLabel'] }}</a>
            @else
              <span class="pm-btn off">‹ 前の月</span>
            @endif
            <select class="pm-sel" onchange="if(this.value)location.href='/staff-portal?period='+this.value+'#tab-pref';"
                    aria-label="表示する月">
              @foreach ($prefMeta['months'] as $m)
                <option value="{{ $m['value'] }}" @selected($m['value'] === $prefMeta['value'])>{{ $m['label'] }}</option>
              @endforeach
            </select>
            @if ($prefMeta['next'])
              <a class="pm-btn" href="/staff-portal?period={{ $prefMeta['next'] }}#tab-pref">{{ $prefMeta['nextLabel'] }} ›</a>
            @else
              <span class="pm-btn off">次の月 ›</span>
            @endif
          </div>
          @if (!empty($prefMeta['isPast']))
            <div class="notice" style="background:var(--danger-soft);border-color:var(--danger);">
              ⚠ これは<b>過ぎた月</b>です。入力しても募集には反映されません（見るだけにしてください）。
            </div>
          @endif

          <div class="m-card">
            <h3>稼働できる日を選んでください</h3>
            <p class="sub">日付をタップ（クリック）するたびに「終日〇 → NG → 未定」と切り替わります。「終日〇」はその日は一日じゅう稼働できる（どの案件にも入れる）という意味です。「★エントリー中」はエントリーした案件がある日、「イベント」は確定アサインが入っている日です（どちらもタップでは変えられません）。マスの右上の「◯件」は、その日に予定されているイベントの数です（まだ募集していないものも含みます）。お休みの調整の目安にしてください。</p>
            <div class="cal-head"><div class="mon">{{ $prefMeta['year'] }}年 {{ $prefMeta['month'] }}月</div></div>
            <div class="cal-grid" id="calGrid">
              @foreach (\App\Support\WeekStart::order() as $__dw)<div class="dow{{ $__dw === 0 ? ' sun' : ($__dw === 6 ? ' sat' : '') }}">{{ ['日','月','火','水','木','金','土'][$__dw] }}</div>@endforeach
              {{-- 1日までの空きマスは対象月の曜日から作る（以前は「7/1は火曜」で2つ固定だった） --}}
            </div>
            <div class="legend">
              <span><i class="dot ok"></i>終日〇</span>
              <span><i class="dot ng"></i>NG</span>
              <span><i class="dot"></i>未定</span>
              <span><i class="dot entry"></i>★エントリー中</span>
              <span><i class="dot event"></i>イベント（確定）</span>
              <span>右上の「◯件」＝その日のイベント数</span>
            </div>
          </div>

          <div class="m-card">
            <div class="field">
              <label>コメント（任意）</label>
              <textarea id="prefMemo" rows="2" placeholder="例）後半は予定が入りやすいです／土日を希望します"></textarea>
            </div>
            <button class="submit-btn" onclick="submitPref()">この内容で希望を提出する</button>
            <div class="saved-msg" id="savedMsg">✓ 希望を保存しました</div>
          </div>
        </div>
      </div>

      <!-- ===== タブ3：確定アサイン ===== -->
      <div class="tab-panel" id="tab-assign">
        <div class="assign-wrap">
          <div class="m-card">
            <h3>確定したアサイン</h3>
            <p class="sub">担当が「<b>スタッフに公開</b>」して、あなたのアサインを<b>確定</b>にした案件だけが表示されます（エントリーしただけ・調整中のものは出ません）。公開後にメンバーや内容が変わったときも、最新の内容が表示されます。<b>タップすると持ち物・服装・注意事項が見られます。</b></p>

            <!-- 公開スイッチがONの案件だけ、共通データから自動表示（集合時間は公開ボードの編集を反映） -->
            <div id="confirmList"></div>
          </div>
          <p class="empty-note">これ以降のアサインはまだ確定していません。</p>

          {{-- 終わった案件（2026-09-07）。
               請求書を作るときに、自分がいつどこに入ったかを見返せるようにするためのもの
               （2026-09-04 まーみさんのご意見）。ふだんは閉じておく＝これからの予定の邪魔をしない。 --}}
          {{-- 請求書（2026-12-09 小沼さん）。終わった案件を見返す流れのまま、請求書を作れるように。 --}}
          <div class="m-card">
            <h3>🧾 請求書をつくる</h3>
            <p class="sub">確定したアサインから、明細と金額を自動で出します。交通費と立替を入れて下書き保存できます。</p>
            <a class="pastToggle" href="/staff/invoice" style="display:block; box-sizing:border-box; text-align:center; text-decoration:none;">🧾 請求書をひらく</a>
          </div>
          <div class="m-card" id="pastCard" style="display:none;">
            <h3>終わった案件</h3>
            <p class="sub">昨日までに終わった、あなたの確定アサインです（新しい順・約13か月ぶん）。<b>請求書を作るときの確認にお使いください。</b>タップすると当日の内容が見られます。</p>
            <button type="button" class="pastToggle" id="pastToggle" onclick="togglePastList()">▼ 終わった案件を見る</button>
            <div id="pastList" style="display:none;"></div>
          </div>
        </div>
      </div>

      {{-- ===== タブ4：リンク集 =====
           中身は共通設定（/settings の「スタッフ画面のリンク集」）で社員が登録する（settings.staff_links）。
           最初は設定タブの中に置いていたが「どこにあるか分からない」との声があり、専用タブに独立させた。 --}}
      <div class="tab-panel" id="tab-links">
        <div class="settings-wrap">
          <div class="m-card">
            <h3>🔗 リンク集</h3>
            <p class="sub">よく使うページをまとめています。タップすると別のタブで開きます。</p>
            @if(!empty($staffLinks))
            <div class="lk-items">
              @foreach($staffLinks as $link)
              <a class="lk-item" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer">
                <span class="lk-txt">
                  <span class="lk-name">{{ $link['title'] }}</span>
                  @if(!empty($link['memo']))<span class="lk-memo">{{ $link['memo'] }}</span>@endif
                </span>
                <span class="lk-go">開く ↗</span>
              </a>
              @endforeach
            </div>
            @else
            {{-- 空っぽのまま黙って出すと「壊れている」と思われるので、理由を書いておく。 --}}
            <p class="lk-none">まだリンクが登録されていません。担当者が登録すると、ここに並びます。</p>
            @endif
          </div>
        </div>
      </div>

      <!-- ===== タブ5：設定 ===== -->
      <div class="tab-panel" id="tab-settings">
        <div class="settings-wrap">

          <!-- ① プロフィール（自分の情報） -->
          <div class="m-card">
            <h3>プロフィール</h3>
            <p class="sub">あなたの基本情報です。担当が当日の準備やメンバー決めの参考にします。</p>
            <div class="field-row3">
              <div class="field"><label>身長</label><input id="pfHeight" type="number" inputmode="numeric" placeholder="cm"></div>
              <div class="field"><label>靴（足袋）のサイズ</label><input id="pfShoe" type="number" inputmode="decimal" placeholder="cm"></div>
              <div class="field"><label>服のサイズ</label>
                <select id="pfWear">
                  <option value="">選択</option>
                  <option>SS</option><option>S</option><option>M</option><option>L</option><option>LL</option><option>3L</option>
                </select>
              </div>
            </div>
            <div class="field-row2">
              <div class="field"><label>都道府県</label>
                <select id="pfPref">
                  <option value="">選択</option>
                  <option>北海道</option><option>青森県</option><option>岩手県</option><option>宮城県</option><option>秋田県</option><option>山形県</option><option>福島県</option>
                  <option>茨城県</option><option>栃木県</option><option>群馬県</option><option>埼玉県</option><option>千葉県</option><option>東京都</option><option>神奈川県</option>
                  <option>新潟県</option><option>富山県</option><option>石川県</option><option>福井県</option><option>山梨県</option><option>長野県</option>
                  <option>岐阜県</option><option>静岡県</option><option>愛知県</option><option>三重県</option>
                  <option>滋賀県</option><option>京都府</option><option>大阪府</option><option>兵庫県</option><option>奈良県</option><option>和歌山県</option>
                  <option>鳥取県</option><option>島根県</option><option>岡山県</option><option>広島県</option><option>山口県</option>
                  <option>徳島県</option><option>香川県</option><option>愛媛県</option><option>高知県</option>
                  <option>福岡県</option><option>佐賀県</option><option>長崎県</option><option>熊本県</option><option>大分県</option><option>宮崎県</option><option>鹿児島県</option><option>沖縄県</option>
                </select>
              </div>
              <div class="field"><label>最寄り駅</label><input id="pfStation" type="text" placeholder="例）JR千葉駅"></div>
            </div>
            <!-- IKUSAで働き始めた年月（2026-09-01 baba要望「本人の情報は本人が直せるように」）。
                 ⚠ これまで初回の初期設定でしか入れられず、間違えても本人が直せなかった
                   （入社年月日のつもりで生年月日を入れてしまった方が出た）。
                 ⚠ 名簿の並び順と区分（新人／中堅／ベテラン）の計算に使う値。 -->
            <div class="field">
              <label>IKUSAで働き始めた年月</label>
              {{-- 2026-09-03「入力しにくい」＝カレンダーが今月から開くので何年も戻すのが大変だった。
                   年・月・日のプルダウンに変えた。中身の正本は partials/hire_date_selects。
                   ⚠ 選ばれている値を入れるのは下の loadProfile（保存済みの値はJSで受け取っているため）。 --}}
              @include('partials.hire_date_selects', ['value' => null, 'idPrefix' => 'pfHire'])
              <span class="sub" style="display:block; margin-top:4px;">
                名簿の並び順と、区分（新人／中堅／ベテラン）の計算に使います。日にちが分からなければ1日のままで構いません。
              </span>
            </div>
            <!-- 生年月日（2026-12-09 小沼さん「飛行機の手配で要る」）。ここでは任意。
                 ⚠ 個人情報＝この画面（本人だけが見る）とマイプロフィールにだけ出す。
                 ⚠ 空のまま保存しても、入っている生年月日は消さない（正本＝App\Support\BirthDate::apply）。 -->
            <div class="field" id="pfBirthField">
              <label>生年月日</label>
              {{-- 入力欄・注意書きの正本は partials/birth_date_selects（入社年月日の部品とは別＝取り違え防止）。
                   ⚠ 選ばれている値を入れるのは下の loadProfile（保存済みの値はJSで受け取っているため）。 --}}
              @include('partials.birth_date_selects', ['value' => null, 'idPrefix' => 'pfBirth'])
              {{-- 欄のすぐ下に保存ボタン（2026-12-09 小沼さん「保存ってボタンがあるほうが人間は安心する」）。
                   ⚠ 下の「この内容で保存する」は欄から遠く、選んだだけで開き直して消えたと思われた。
                   ここは生年月日だけを送る（ほかの欄は送らない＝サーバーは送られた項目だけ直す）。 --}}
              <div style="margin-top:8px;">
                <button type="button" class="submit-btn" style="width:auto; padding:8px 18px; margin:0;" onclick="saveBirthDate()">生年月日を保存</button>
                <div class="saved-msg" id="pfBirthSavedMsg">✓ 保存しました</div>
              </div>
            </div>
            <div class="field"><label>一言アピール</label><textarea id="pfAppeal" rows="2" placeholder="例）元気な進行が得意です！"></textarea></div>
            <div class="field"><label>好きなコンテンツ</label><input id="pfLike" type="text" placeholder="例）運動会・水合戦"></div>
            <div class="field"><label>苦手なコンテンツ</label><input id="pfDislike" type="text" placeholder="例）オンライン配信"></div>
            <div class="field"><label>得意なポジション</label><textarea id="pfStrongPosFree" rows="2" placeholder="例）大人数の前での進行が得意。盛り上げ役が好きです。／裏方作業やサポートをするのが得意です。"></textarea></div>
            <div class="field"><label>苦手なポジション</label><textarea id="pfWeakPosFree" rows="2" placeholder="例）細かい受付業務はやや苦手です。／オンラインなどPC操作が発生する業務が苦手です。"></textarea></div>

            {{-- できること・やってみたいこと（2026-08-31 baba要望）。社員の「マイプロフィール」と同じ項目。
                 選択肢はサーバー側（App\Support\ProfileOptions）から出す＝画面に直書きしない。
                 ⚠ 運転・英語はこの下の「できるポジション・スキル」にすでにあるので、ここには置かない（二重入力になる）。 --}}
            <div class="field">
              <label>その他話せる言語</label>
              <input id="pfOtherLang" type="text" placeholder="例）中国語（日常会話）・韓国語（片言）">
            </div>

            <div class="field">
              <label>チャレンジしたいポジション</label>
              <div id="pfChallengeList" style="display:flex;flex-wrap:wrap;gap:8px 16px;padding:4px 2px;">
                @foreach (\App\Support\ProfileOptions::CHALLENGE_POSITIONS as $opt)
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:400;">
                    <input type="checkbox" data-val="{{ $opt }}" style="width:auto;">{{ $opt }}
                  </label>
                @endforeach
              </div>
              <span style="font-size:12px;color:var(--muted);">今できるかどうかは気にせず、やってみたいものを選んでください。</span>
            </div>

            <div class="field">
              <label>日常で使っているオンラインツール</label>
              <div id="pfToolList" style="display:flex;flex-wrap:wrap;gap:8px 16px;padding:4px 2px;">
                @foreach (\App\Support\ProfileOptions::ONLINE_TOOLS as $opt)
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:400;">
                    <input type="checkbox" data-val="{{ $opt }}" style="width:auto;">{{ $opt }}
                  </label>
                @endforeach
              </div>
              <span style="font-size:12px;color:var(--muted);">ひととおり使えるものを選んでください。</span>
            </div>

            <div class="field">
              <label>その他のオンラインツール</label>
              <input id="pfToolOther" type="text" placeholder="例）Miro・Figma">
            </div>

            <div class="field">
              <label>その他備考</label>
              <textarea id="pfNote" rows="2" placeholder="例）運転練習中です。簡単な動画編集ができます。"></textarea>
            </div>

            <div style="font-size:12.5px;line-height:1.7;color:var(--muted);background:var(--brand-soft);border:1px dashed var(--line);border-radius:8px;padding:9px 12px;margin:4px 0 10px;">
              💡 ここに入力した内容は、メンバーを決めるときの<b>参考</b>にさせてもらうものです。できるだけ希望や得意を活かしたいと思っていますが、現場の状況やチームのバランスもあるため、<b>必ずしも好きなコンテンツや得意なポジションばかりにアサインされるわけではありません</b>。あらかじめご了承ください。
            </div>
            <button class="submit-btn" onclick="saveProfile()">この内容で保存する</button>
            <div class="saved-msg" id="pfSavedMsg">✓ 保存しました</div>
          </div>

          <!-- ② できるポジション・スキル -->
          <div class="m-card">
            <h3>できるポジション・スキル</h3>
            <p class="sub">あなたが対応できる役割をONにしてください。ここで選んだ内容は、担当が案件のメンバーを決めるときの参考になります。</p>
            <div class="pos-list" id="posList"></div>
            <button class="submit-btn" style="margin-top:6px;" onclick="savePositions()">この内容で保存する</button>
            <div class="saved-msg" id="posSavedMsg">✓ 保存しました</div>
          </div>

          <!-- ③ アカウント（ログイン関連） -->
          <div class="m-card">
            <h3>アカウント</h3>
            <p class="sub">ログイン情報の確認・変更ができます。</p>
            <div class="acct-row">
              <span class="acct-label">ログイン中のメール</span>
              <span class="acct-value">{{ Auth::user()->email ?? '—' }}</span>
            </div>
            <button class="line-btn" onclick="location.href='/profile'">マイプロフィールを編集する</button>
            <button class="line-btn" onclick="location.href='/password'">パスワードを変更する</button>
            <button class="line-btn" onclick="window.open('/guide-staff','_blank','noopener')">📋 使い方ガイドを見る</button>
            {{-- サイズ一覧（2026-11-02）。スタッフ名簿で「常勤」にチェックされた人と社員以上だけ。 --}}
            @if (\App\Http\Controllers\SizeListController::canView(Auth::user()))
            <button class="line-btn" onclick="location.href='/sizes'">👕 サイズ一覧（みんなの靴・服・身長）を見る</button>
            @endif

            {{-- 2段階認証でおぼえた端末の解除（2026-09-03）。
                 ログアウトしてもおぼえたままにする方針なので、自分で切り離せる道をここに置く。
                 ⚠ マイページは社員用でスタッフには出ない。スタッフはここが唯一の解除口。 --}}
            @if (session('status') === 'device-forgotten')
              <p style="background:var(--ok-soft); color:var(--ink); border:1px solid var(--line); border-radius:10px; padding:10px 13px; font-size:12.5px; margin:10px 0;">
                この端末の記憶を解除しました。次にログインしたときは、確認コードの入力が必要になります。
              </p>
            @endif
            <form method="POST" action="/device/forget" style="margin:0;"
                  onsubmit="return confirm('この端末の記憶を解除します。次にログインしたときは確認コードの入力が必要になります。よろしいですか？');">
              @csrf
              <button class="line-btn" type="submit" style="width:100%;">この端末の記憶を解除する（2段階認証）</button>
            </form>

            {{-- 🐞 不具合を報告（2026-12-14）。中身は partials/error_watch_js。 --}}
            <button class="line-btn" type="button" id="ecsBugBtn" onclick="if (window.ecsOpenBugReport) { ecsOpenBugReport(); }" style="width:100%;">🐞 不具合を報告（おかしいと思ったら）</button>
            <button class="line-btn danger" onclick="doLogout()">ログアウト</button>
          </div>

          {{-- 画面の色（テーマ）＝人ごとに選べる（2026-09-09 baba要望）。
               ⚠ ふつうのフォームで送る（JavaScriptを使わない）＝押した瞬間に保存され、その色で開き直る。
               ⚠ 選択肢も説明も App\Support\Themes が正本。色そのものは public/ecs/style.css。 --}}
          <div class="m-card">
            <h3>画面の色</h3>
            <p class="sub">好きな色を選べます（あなただけに適用されます。スマホでもパソコンでも同じ色になります）。</p>
            <form method="POST" action="{{ route('theme.save') }}" style="margin:0;">
              @csrf
              @foreach (\App\Support\Themes::OPTIONS as $value => $label)
                <label style="display:flex; align-items:flex-start; gap:8px; padding:8px 2px; cursor:pointer;">
                  <input type="radio" name="theme" value="{{ $value }}"
                         {{ \App\Support\Themes::of(Auth::user()) === $value ? 'checked' : '' }}>
                  <span>
                    <b>{{ $label }}</b><br>
                    <span class="sub" style="margin:0;">{{ \App\Support\Themes::NOTES[$value] ?? '' }}</span>
                  </span>
                </label>
              @endforeach
              <button class="line-btn" type="submit" style="width:100%;">この色にする</button>
            </form>
          </div>

          {{-- カレンダーの「週のはじまり」（2026-09-15 baba要望）。画面の色と同じ作り。
               ⚠ 選択肢も説明も App\Support\WeekStart が正本。 --}}
          <div class="m-card">
            <h3>カレンダーの並び</h3>
            <p class="sub">稼働希望カレンダーを「日曜から」始めるか「月曜から」始めるかを選べます。</p>
            <form method="POST" action="{{ route('week-start.save') }}" style="margin:0;">
              @csrf
              @foreach (\App\Support\WeekStart::OPTIONS as $value => $label)
                <label style="display:flex; align-items:flex-start; gap:8px; padding:8px 2px; cursor:pointer;">
                  <input type="radio" name="week_start" value="{{ $value }}"
                         {{ \App\Support\WeekStart::of(Auth::user()) === $value ? 'checked' : '' }}>
                  <span>
                    <b>{{ $label }}</b><br>
                    <span class="sub" style="margin:0;">{{ \App\Support\WeekStart::NOTES[$value] ?? '' }}</span>
                  </span>
                </label>
              @endforeach
              <button class="line-btn" type="submit" style="width:100%;">この並びにする</button>
            </form>
          </div>

        </div>
      </div>

    </div>
  </div>

  {{-- 凍結モック /ecs/data/cases.js の読み込みはやめた（2026-08-24）。
       案件が0件のとき、架空の案件19件がスタッフ全員に見えてしまっていた。
       スタッフに配るアカウントを増やすので、見本に戻る道をなくす（baba要望）。
       この画面が使っていたのは日付計算の関数だけなので、下で定義する。 --}}
  <script>
    // 日付の基準＝このページを作ったときのサーバーの今日（2026-10-15 FBシートNo.24）。
    // ⚠ スマホの今日（new Date()）を使わない。off は「サーバーの今日から何日後」なので、
    //   数日前に開いたページが再表示されると、その日数ぶん日付がずれる（11/1が11/3に見えた）。
    window.ECS_TODAY = @json($serverToday);
    window.ECS_baseToday = function () {
      var p = String(window.ECS_TODAY || '').split('-');
      var x = p.length === 3 ? new Date(+p[0], +p[1] - 1, +p[2]) : new Date();
      x.setHours(0, 0, 0, 0);
      return x;
    };
    // 今日から off 日後の日付。凍結モックにあった ECS_caseDate と同じ動き。
    window.ECS_caseDate = function (off) {
      var x = window.ECS_baseToday();
      x.setDate(x.getDate() + (off || 0));
      return x;
    };
    // 古いページを開き直さずに見ている（戻るボタン・タブを開いたまま日をまたいだ）ときは、読み込み直す。
    // ⚠ 開いた直後には読み込み直さない＝スマホの時計がずれていても、何度も読み込み直す輪にならない。
    (function () {
      function localYmd() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
      }
      window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && localYmd() !== window.ECS_TODAY) location.reload();
      });
    })();
  </script>
  <!-- DBから渡された、本人が「確定」の案件（2026-10-05から非公開でも出す）。確定アサイン表示の元データ。 -->
  <script>window.ECS_PUBLISHED = @json($published);</script>
  {{-- 前泊・後泊と数える言葉（正本＝App\Support\Lodging）。カレンダーの前泊・後泊の帯で使う（2026-11-02）。 --}}
  <script>const ECS_PRE_STAY_WORDS = @json(\App\Support\Lodging::PRE_STAY_WORDS); const ECS_POST_STAY_WORDS = @json(\App\Support\Lodging::POST_STAY_WORDS);</script>
  {{-- 終わった案件（新しい順・約13か月ぶん）。請求書を作るときに見返すためのもの。 --}}
  <script>window.ECS_PAST_JOBS = @json($pastJobs ?? []);</script>
  <!-- 募集中タブの案件リスト（DB）。 -->
  <script>window.ECS_RECRUIT_JOBS = @json($recruitJobs ?? []);</script>
  <script>window.ECS_MY_OFFICE = @json($myOffice ?? '');</script>
  <!-- 設定タブの初期値（本人のDB値）＋保存用のCSRFトークン。test/未ログインは null。 -->
  <script>
    window.ECS_MY_PROFILE = @json($myProfile ?? null);
    window.ECS_CSRF = '{{ csrf_token() }}';
    {{-- 体験用（見本）アカウントか。⚠ true のときはエントリー・稼働希望が保存されない。
         押したあとに知らせるだけだと「エントリーしたのに担当の一覧に無い」に見えるので、
         ボタンの文字でも先に知らせる（2026-08-28 baba報告）。 --}}
    window.ECS_MOCK_ONLY = @json(! empty($mockOnly));
    window.ECS_MY_PREFS = @json($myPrefs ?? []);
    window.ECS_PREF_PERIOD = @json($prefPeriod ?? '');
    window.ECS_MY_PREF_MEMO = @json($myPrefMemo ?? '');
    window.ECS_PREF_META = @json($prefMeta ?? null);
    window.ECS_DAY_EVENT_COUNTS = @json((object) ($dayEventCounts ?? []));
    {{-- プロフィールの選択肢（運転・英語）。正本＝App\Support\ProfileOptions。
         ⚠ 必ずここ（下の「そのまま出す」区間の外）で渡すこと。
           下の script はその区間の中なので、Blade の書き方をしても処理されず、
           書いた文字がそのまま JavaScript に出て文法エラーになる
           ＝ スタッフ画面が丸ごと動かなくなる（2026-08-31 に本番で起こした。タブも押せない）。 --}}
    window.ECS_PROFILE_OPTIONS = @json([
        'driving' => \App\Support\ProfileOptions::drivingChoices(),
        'english' => \App\Support\ProfileOptions::englishChoices(),
    ]);
  </script>
  @verbatim
  <script>
    // ===== 募集中の案件 =====
    // 中身はDB（ECS_RECRUIT_JOBS＝StaffPortalController の recruitJobs）がすべて。
    // スタッフ画面には「募集する・過去でない・下書きでない」案件だけ出す。
    // 0件なら0件のまま出す。
    // ⚠ 以前は「案件が1件も無ければ見本 /ecs/data/cases.js を出す」作りで、案件を登録する前は
    //   架空の案件19件がスタッフ全員に見えていた（2026-08-24 baba指摘で撤去）。
    //   スタッフにアカウントを配るので、見本に戻る道は残さない。
    //   以前ここにあった見本の配列（_jobsSample）と列の説明も一緒に消した。
    // ※応募（エントリー）は本物保存です（DB=applicationsへ）。「エントリーする／取り消す」を押すと保存されます。
    const _jobSrc = window.ECS_RECRUIT_JOBS || [];
    const jobs = _jobSrc.filter(c => c.recruit && !c.archived && !c.draft).map(c => {
      const _dl = ECS_caseDate(c.off - 4);
      return {
        id:c.id, content:c.content, client:c.client, place:c.place, meetPlace:c.meetPlace,
        area:c.area, office:(c.office || ''), format:c.fmt, fmtText:c.fmtText, size:(c.scale === '大型' ? '大型' : ''), repeat:!!c.repeat,
        lodging:c.lodging, dayType:c.dayType, parentId:c.parentId,
        // 連日イベント（◯日目／全◯日）。1日だけの案件は null。
        // ⚠ ここで詰め替え忘れると、サーバーが送っていても画面に出ない。
        series:c.series || null, seriesRoot:c.seriesRoot || '', groupDays:c.groupDays || null,
        // 日付が変わった印（旧→新・7日間）。⚠ 詰め替え忘れると、サーバーが送っていても画面に出ない。
        dateChange:c.dateChange || null,
        // リピートの前回（前回の開催日・自分も前回入ったか）。名前は出さない。
        repeatPrev:c.repeatPrev || null,
        // 締切はサーバー計算（通常=一斉締切日／追加=公開日+3日・土日は月曜）。
        // 万一サーバーから来なかったときだけ「開催日の4日前」で出す（空欄にしないための保険）。
        deadline:(c.deadline || ((_dl.getMonth()+1) + '/' + _dl.getDate())),
        need:c.need, filled:c.filled, meet:c.meet, leave:c.leave,
        enter:c.enter, evStart:c.evStart, evEnd:c.evEnd, evTbd:!!c.evTbd, offset:c.off,
        staffNotes:(c.staffNotes || ''),
        // ⚠ 状態の決め方は calcState（下）に1か所だけ置く。ここでは材料だけ持つ。
        //   full＝満員（人数が埋まった）／adj＝担当が調整中／applied＝自分が応募済み。
        full:(c.filled >= c.need), adj:(c.state === 'adj'),
        applied:!!c.applied, myNote:(c.myNote || ''), myIntent:(c.myIntent || '希望'),
        // ⚠ 「追加」は区分ではなくスタッフ画面用の印で決める（2026-10-07・正本＝StaffExtra）。
        //   公開ボードで「追加解除」した案件は、区分が追加案件のままでも上に出さない。
        extra:!!c.staffExtra
      };
    });

    // ===== 日付ユーティリティ =====
    const DOW_CIRCLE = ['㈰','㈪','㈫','㈬','㈭','㈮','㈯'];
    function atMidnight(d){ const x = new Date(d); x.setHours(0,0,0,0); return x; }
    function addDays(d,n){ const x = new Date(d); x.setDate(x.getDate()+n); return x; }
    const today = ECS_baseToday();   // ⚠ new Date() にしない（上の ECS_TODAY の説明）
    jobs.forEach((j,i) => { j._i = i; j.date = addDays(today, j.offset); j.state = calcState(j); });
    const jobById = {};
    jobs.forEach(j => { jobById[j.id] = j; });
    // 予備日・リハは親の本番に合わせて並べるためのアンカー（本番＝自分、予備日/リハ＝親の本番）
    function anchorJob(j) {
      if ((j.dayType === '予備日' || j.dayType === 'リハ') && j.parentId && jobById[j.parentId]) return jobById[j.parentId];
      return j;
    }

    const stateBadge = { open:{c:'open', t:'募集中'}, applied:{c:'applied', t:'エントリー中'}, closed:{c:'closed', t:'締切・満員'} };

    /**
     * 案件のバッジに出す状態を決める（2026-09-07 baba指示）。
     * ⚠ **「締切・満員」が最優先。**エントリー済みでも、埋まったら「締切・満員」と出す。
     *   （前は「エントリー中」が最優先で、満員になっても募集中の一覧に残っていた）
     * ⚠ ただし「自分が応募したかどうか」は state で判断しないこと。必ず **j.applied** を見る。
     *   満員でも取り消せる必要があるし、稼働希望カレンダーの★も出し続ける必要がある。
     */
    function calcState(j) {
      if (j.full) return 'closed';
      if (j.applied || j.adj) return 'applied';
      return 'open';
    }
    // 実施形態のバッジ。⚠ ここに実施形態の一覧を書かない。
    //   前は { real:…, long:…, online:… } の対応表を引いていたため、
    //   ARENA場所貸し・体験会・未入力（＝表に無い値）で undefined になり、
    //   **そこで募集一覧の描画が丸ごと止まっていた**（お知らせだけ出て一覧が空になる）。
    //   いまは色の手がかり（fmt）と名前（fmtText）をサーバーから受け取るだけなので、
    //   実施形態が増えても画面を直す必要が無い。
    function fmtBadge(j){
      return { c: j.format || 'fmt-etc', t: (j.fmtText || '').trim() || 'その他' };
    }

    // 絞り込みボタンの状態。
    // jobStateFilter … ''＝すべて / 'open'＝募集中のみ / 'applied'＝エントリー中のみ（どちらか片方）
    // ⚠ 'open'（募集中のみ）は【エントリー済みも残す】＝まだ入れる案件と、自分が応募済みの案件。
    //   絞り込みの本体は renderJobs の中。詳しい理由はそこに書いてある。
    // extraOnly      … 追加案件だけに絞るか（上とは別に重ねられる）
    let jobStateFilter = '';
    let extraOnly = false;
    // tohokuOnly     … 東北の拠点の案件だけに絞るか（2026-11-20・上とは別に重ねられる）
    let tohokuOnly = false;
    // いま画面で押した案件（エントリーした／取り消した）。絞り込みから外れても一覧に残す。
    // ⚠ 押した瞬間に消えると、できたのかどうか分からない（2026-09-01 baba指摘）。
    //   絞り込みを選び直したときは消す＝ふつうの絞り込みに戻す。
    const keepVisible = new Set();

    // ===== エントリーの誤タップ防止（2026-09-07）=====
    // 「一回タップしただけでエントリー済みになってしまう。気づいたらエントリーしてた、に
    //   なりそう」というご意見（2026-09-02 佐賀熙さん）を受けて、2回押しに変えた。
    // 1回目＝ボタンが赤い「⚠ もう一度押すと…」に変わるだけ（保存しない）。
    // 2回目＝本当に保存する（toggleApply を呼ぶ）。
    // ⚠ 5秒で自動的に元に戻す。戻さないと、赤いボタンを押したつもりが無いのに
    //   ずっと赤いままになり、次に触ったときに1回で保存されてしまう。
    let applyArmed = null;        // いま「もう一度押すと…」になっている案件のID（1件だけ）
    let applyArmedTimer = null;

    function disarmApply() {
      applyArmed = null;
      if (applyArmedTimer) { clearTimeout(applyArmedTimer); applyArmedTimer = null; }
    }

    function armApply(i) {
      const j = jobs[i];
      if (!j) return;
      if (applyArmed === j.id) {   // 2回目＝本当に実行
        disarmApply();
        toggleApply(i);
        return;
      }
      disarmApply();
      applyArmed = j.id;
      // ⚠ 押した案件は絞り込みから外れても一覧に残す（赤いボタンごと消えると押しようがない）。
      keepVisible.add(j.id);
      applyArmedTimer = setTimeout(function () { applyArmed = null; applyArmedTimer = null; renderJobs(); }, 5000);
      renderJobs();
    }

    // ── 連日イベント・リハ日つきの案件を「1枚のカードから日を選んで」エントリーする（2026-10-16 baba要望） ──
    // ・4日間出られる人を募集したい → 全日程の詳細を出してから聞き直す。
    // ・1日だけでも、その日のカードを探すのは大変 → 同じ画面で日を選べる（外すと取り消し）。
    // ・リハ日 11/24・本番 12/29・12/30 のように離れていることがある → リハ日・前日設営・予備日も一緒に並べる。
    // ⚠ 日の並びの正＝サーバーの groupDays（ProjectSeries::daysFor・募集していない日も入る）。
    // ⚠ どの日に入れるかは最後にサーバーが決める（非公開・満員の日は飛ばして返ってくる）。
    function groupJobs(j) {
      return jobs.filter(x => x.seriesRoot === j.seriesRoot);
    }
    function mdOf(d) { return (d.getMonth() + 1) + '/' + d.getDate(); }
    /**
     * 同じイベントの日ごとの状況。
     * st … on＝エントリー済み / go＝これから入れる / full＝満員 / none＝募集していない（非公開・他拠点など）
     * label … 本番は「◯日目」、それ以外は「リハ」「前日設営」「予備日」
     */
    function groupDaysOf(j) {
      const mine = groupJobs(j);
      const mains = mainDayCount(j);
      let n = 0;
      return (j.groupDays || []).map(g => {
        const x = mine.find(s => s.id === g.id) || null;
        let st = 'none';
        if (x && x.applied) st = 'on';
        else if (x && x.state === 'closed') st = 'full';
        else if (x) st = 'go';
        const isMain = (g.type || '本番') === '本番';
        if (isMain) n++;
        // 本番が1日だけ（前日設営・リハ日つき）なら「1日目」ではなく「本番」と出す。
        const label = isMain ? (mains > 1 ? n + '日目' : '本番') : g.type;
        return { id: g.id, md: g.md, ymd: g.ymd, type: g.type, label: label, job: x, st: st };
      });
    }
    function dowOfYmd(ymd) {
      const p = String(ymd || '').split('-');
      if (p.length !== 3) return '';
      return '（' + '日月火水木金土'[new Date(+p[0], +p[1] - 1, +p[2]).getDay()] + '）';
    }
    // 本番が何日あるか。⚠ j.series はリハ日のカードでは空なので、groupDays から数える。
    function mainDayCount(j) {
      return (j.groupDays || []).filter(g => (g.type || '本番') === '本番').length;
    }
    // カードの上の帯の文言。
    function groupTitle(j) {
      const days = j.groupDays || [];
      const subs = days.filter(g => (g.type || '本番') !== '本番').map(g => g.type);
      const mains = mainDayCount(j);
      if (mains > 1) {
        return '🗓 連日イベント（本番' + mains + '日' + (subs.length ? '＋' + Array.from(new Set(subs)).join('・') : '') + '）';
      }
      return '🗓 ' + Array.from(new Set(subs)).join('・') + 'つきの案件（全' + days.length + '日）';
    }
    function seriesBox(j) {
      const days = groupDaysOf(j);
      const on = days.filter(d => d.st === 'on');
      const go = days.filter(d => d.st === 'go');
      let sum;
      if (on.length === days.length) {
        sum = '<span class="sr-sum all">✅ 全' + days.length + '日にエントリー済み</span>';
      } else if (on.length > 0 && go.length === 0) {
        // 残りは満員・募集前だけ＝本人がやれることはやってある。
        sum = '<span class="sr-sum all">✅ 募集中の日はすべてエントリー済み（' + days.length + '日のうち ' + on.length + '日）</span>';
      } else if (on.length > 0) {
        sum = '<span class="sr-sum part">⚠ ' + days.length + '日のうち ' + on.length + '日だけエントリー中（' + on.map(d => d.md).join('・') + '）</span>';
      } else {
        sum = '<span class="sr-sum">まだエントリーしていません</span>';
      }
      const chips = days.map(d => {
        const mark = d.st === 'on' ? '✅' : d.st === 'full' ? '満員' : d.st === 'none' ? '募集前' : '―';
        return '<span class="sr-day' + (d.st === 'on' ? ' on' : '') + (d.id === j.id ? ' me' : '') + '">'
          + escAttr(d.label) + ' ' + escAttr(d.md) + ' ' + mark + '</span>';
      }).join('');
      const canEdit = go.length > 0 || on.length > 0;
      const btn = canEdit
        ? '<button type="button" class="apply-btn-sm" style="margin-top:6px;" onclick="openSeriesModal(' + j._i + ')">🗓 日程を見てエントリー（全' + days.length + '日）</button>'
        : '';
      const lead = mainDayCount(j) > 1
        ? '<b>全日程に出られる方を優先します。</b>下のボタンから、出られる日を選んでエントリーできます（このカードだけで全部の日を選べます）。'
        : '<b>リハ日などがある案件です。</b>下のボタンから、出られる日を選んでエントリーできます。';
      return '<div class="sr-box">'
        + '<div>' + lead + '</div>'
        + '<div class="sr-days">' + chips + '</div>'
        + sum + (btn ? '<br>' + btn : '')
        + '</div>';
    }
    // 全部の日の詳細を出して、出られる日を選んでもらう画面。
    // ⚠ はじめは「いまエントリーしている日」だけにチェック＝何も触らずに保存しても何も変わらない。
    function openSeriesModal(i) {
      const j = jobs[i];
      if (!j || !j.groupDays) return;
      closeSeriesModal();
      disarmApply();
      const days = groupDaysOf(j);
      const items = days.map(d => {
        const x = d.job;
        const can = d.st === 'go' || d.st === 'on';
        const st = d.st === 'on' ? '<span class="sr-st done">✅ エントリー済み</span>'
          : d.st === 'full' ? '<span class="sr-st ng">満員のため入れません</span>'
          : d.st === 'none' ? '<span class="sr-st ng">まだ募集していません</span>'
          : '';
        const body = x
          ? '⏰ 集合〜解散 ' + escAttr(staffMeetOf(x.id, x.meet)) + '〜' + escAttr(x.leave)
            + (x.evTbd ? '（本番時間未定）' : '（本番 ' + escAttr(x.evStart) + '〜' + escAttr(x.evEnd) + '）')
            + '<br>📍 ' + escAttr(x.place) + '<br>🚩 集合 ' + escAttr(x.meetPlace)
          : '<span style="color:var(--muted);">この日の詳細は、募集が始まると出ます。</span>';
        return '<label class="sr-item' + (can ? ' can' : ' ng') + '">'
          + '<div class="sr-h"><span>'
          + (can ? '<input type="checkbox" class="sr-pick" data-id="' + escAttr(d.id) + '" data-was="' + (d.st === 'on' ? '1' : '') + '"' + (d.st === 'on' ? ' checked' : '') + '> ' : '')
          + escAttr(d.label) + '　' + escAttr(d.md) + dowOfYmd(d.ymd) + '</span>' + st + '</div>'
          + body + '</label>';
      }).join('');
      const canCount = days.filter(d => d.st === 'go' || d.st === 'on').length;
      const bg = document.createElement('div');
      bg.className = 'sr-modal-bg';
      bg.id = 'srModal';
      bg.onclick = function (e) { if (e.target === bg) closeSeriesModal(); };
      bg.innerHTML = '<div class="sr-modal" role="dialog" aria-modal="true">'
        + '<h3>🗓 ' + escAttr(j.content) + '（全' + days.length + '日）</h3>'
        + '<div class="sr-lead">' + escAttr(window.ecsSama(j.client)) + '　出られる日にチェックを入れて「保存する」を押してください。'
        + (mainDayCount(j) > 1 ? '<br><b>全日程に出られる方を優先します。</b>' : '')
        + '<br>チェックを外すと、その日のエントリーを取り消します。</div>'
        + (canCount > 1 ? '<div style="margin-bottom:8px;"><button type="button" class="apply-btn-sm cancel" onclick="srPickAll(true)">すべて選ぶ</button> <button type="button" class="apply-btn-sm cancel" onclick="srPickAll(false)">すべて外す</button></div>' : '')
        + items
        + '<div class="sr-actions">'
        + '<button type="button" class="apply-btn-sm cancel" onclick="closeSeriesModal()">やめる</button>'
        + '<button type="button" class="apply-btn-sm" id="srModalOk" disabled>変更はありません</button>'
        + '</div></div>';
      document.body.appendChild(bg);
      bg.querySelectorAll('.sr-pick').forEach(cb => cb.addEventListener('change', srUpdateOk));
      document.getElementById('srModalOk').onclick = function () {
        const ch = srChanges();
        if (!ch.apply.length && !ch.cancel.length) return;
        this.disabled = true;
        closeSeriesModal();
        groupJobs(j).forEach(x => keepVisible.add(x.id));
        applySeries(j, ch.apply, ch.cancel);
      };
    }
    // チェックの付け外しから「エントリーする日」「取り消す日」を出す。
    function srChanges() {
      const apply = [], cancel = [];
      document.querySelectorAll('#srModal .sr-pick').forEach(cb => {
        const was = cb.dataset.was === '1';
        if (cb.checked && !was) apply.push(cb.dataset.id);
        if (!cb.checked && was) cancel.push(cb.dataset.id);
      });
      return { apply: apply, cancel: cancel };
    }
    function srUpdateOk() {
      const ok = document.getElementById('srModalOk');
      if (!ok) return;
      const ch = srChanges();
      const parts = [];
      if (ch.apply.length) parts.push('エントリー ' + ch.apply.length + '日');
      if (ch.cancel.length) parts.push('取り消し ' + ch.cancel.length + '日');
      ok.disabled = parts.length === 0;
      ok.textContent = parts.length ? '保存する（' + parts.join('・') + '）' : '変更はありません';
    }
    function srPickAll(on) {
      document.querySelectorAll('#srModal .sr-pick').forEach(cb => { cb.checked = on; });
      srUpdateOk();
    }
    function closeSeriesModal() {
      const m = document.getElementById('srModal');
      if (m) m.remove();
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeSeriesModal(); });
    function applySeries(j, applyIds, cancelIds) {
      const body = new URLSearchParams();
      body.append('project_id', j.id);
      (applyIds || []).forEach(id => body.append('apply_ids[]', id));
      (cancelIds || []).forEach(id => body.append('cancel_ids[]', id));
      fetch('/staff-portal/entry-series', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
      .then(readJson)
      .then(res => {
        if (!res || !res.ok) { alert((res && res.message) || '保存できませんでした。もう一度お試しください。'); return; }
        if (res.saved === false) {
          alert(res.message || 'このアカウントは体験用のため、エントリーは保存されません（見本）。');
          return;
        }
        const mark = (id, on) => {
          const x = jobs.find(y => y.id === id);
          if (!x || x.applied === on) return;
          x.applied = on;
          x.saveError = '';
          x.state = calcState(x);
          keepVisible.add(x.id);
          if (typeof refreshEntryDay === 'function') refreshEntryDay(x, on);
        };
        (res.applied || []).forEach(id => mark(id, true));
        (res.cancelled || []).forEach(id => mark(id, false));
        renderJobs();
        const skipped = (res.skipped || []).length;
        if (skipped > 0) {
          alert('保存しました。ただし ' + skipped + '日分は満員または募集していないため、エントリーできませんでした。');
        }
      })
      .catch(err => alert(saveErrorMessage(err)));
    }

    // カレンダーの青い「確定」を押したとき＝「確定アサイン」タブへ移る（2026-09-07）。
    // ⚠ 中身をここで作らない。持ち物・集合場所は確定アサインタブが正なので、そこへ送るだけ。
    function goToAssignTab() {
      const btn = document.querySelector('.s-tabs button[data-tab="tab-assign"]');
      if (btn) switchTab(btn);
    }

    function syncToggleButtons() {
      document.getElementById('jfOpen').classList.toggle('on', jobStateFilter === 'open');
      document.getElementById('jfApplied').classList.toggle('on', jobStateFilter === 'applied');
      document.getElementById('jfExtra').classList.toggle('on', extraOnly);
      const tw = document.getElementById('jfTohokuWrap');
      if (tw) tw.classList.toggle('on', tohokuOnly);
    }
    // 東北の案件か。予備日・リハは本番（親）の拠点で見る（追加案件のみと同じ考え方）。
    // 2026-12-02 小沼さん：東北は東京の管轄なので登録拠点が「東京」のこともある（SF連携の案件も）→
    //   会場住所が東北6県なら東北の案件と見なす（判定はサーバーの j.tohoku＝正本 TohokuArea）。
    function isTohokuOne(j) {
      return !!j && (j.office === '東北' || j.tohoku === true);
    }
    function isTohokuJob(j) {
      return isTohokuOne(j) || isTohokuOne(anchorJob(j));
    }
    function toggleTohokuOnly() {
      const cb = document.getElementById('jfTohoku');
      tohokuOnly = !!(cb && cb.checked);
      syncToggleButtons();
      renderJobs();
    }
    // 「東北の案件のみ」は、一覧に東北の案件とそれ以外の案件が両方あるときだけ出す。
    // ⚠ 1回だけ判定すればよい（案件の一覧は画面を開いたときに決まり、あとから増えない）。
    (function () {
      try {
        const tw = document.getElementById('jfTohokuWrap');
        if (!tw) return;
        const hasTohoku = jobs.some(j => isTohokuJob(j));
        const hasOther  = jobs.some(j => !isTohokuJob(j));
        if (hasTohoku && hasOther) tw.style.display = '';
      } catch (e) { /* 出せなくても一覧は止めない */ }
    })();
    // 同じボタンをもう一度押したら解除（＝すべて表示に戻る）。
    function setJobState(v) {
      jobStateFilter = (jobStateFilter === v) ? '' : v;
      keepVisible.clear();   // 絞り込みを選び直したら、ふつうの絞り込みに戻す
      disarmApply();         // 「もう一度押すと…」も解除（別の案件を押すつもりの取り違えを防ぐ）
      syncToggleButtons();
      renderJobs();
    }
    function toggleExtraOnly() {
      extraOnly = !extraOnly;
      syncToggleButtons();
      renderJobs();
    }

    // ===== 募集案件の行を描画 =====
    // カードを1枚つくる（2026-09-01 に切り出し）。
    // ⚠ リストとカレンダーの両方で**この1つ**を使う。
    //   カレンダー側に別のカードを作ると、エントリーボタンやコメント欄が2つになり、
    //   片方だけ直して食い違う。描けなかったときは null を返す（黙って消さない）。
    function buildJobRow(j) {
      try {
        const dy   = j.date.getDay();
        const dowC = dy === 0 ? 'sun' : (dy === 6 ? 'sat' : '');
        // 状態のバッジも、知らない状態が来たら「募集中」で描き続ける。
        const sb   = stateBadge[j.state] || stateBadge.open;
        const fb   = fmtBadge(j);

        // 日付（7/5㈰）
        const dateStr = `${j.date.getMonth()+1}/${j.date.getDate()}<span class="${dowC}">${DOW_CIRCLE[dy]}</span>`;

        // タグ（追加・予備日/リハ・実施形態・大型・リピート・宿泊）
        let tags = '';
        // 日付が変わった印（7日間・2026-10-26）。旧→新を出す。全員に見える。
        // リピートの前回（2026-10-26）。前回アサインされた案件だと分かるように出す。
        if (j.repeatPrev)           tags += '<span class="tag-mini repeat">🔁 リピート案件</span>';
        if (j.dateChange)           tags +='<span class="tag-mini dchg">📅 日付が変わりました（' + escAttr(j.dateChange.from) + '→' + escAttr(j.dateChange.to) + '）</span>';
        if (j.extra)                tags += '<span class="tag-mini add">追加</span>';
        // 自分の拠点ではない拠点の案件にだけ、その拠点名を出す（全部に付けるとじゃまなので）。
        // 予備日・リハは本番（親）の拠点で見る。拠点名は決め打ちせず案件の office をそのまま出す。
        // 拠点名はHTMLに埋め込むので、念のため記号をエスケープする。
        const _of = anchorJob(j).office || j.office;
        if (_of && window.ECS_MY_OFFICE && _of !== window.ECS_MY_OFFICE) tags += '<span class="tag-mini office" title="自分の拠点ではない拠点の案件です">' + escAttr(_of) + '</span>';
        if (j.dayType === '予備日')  tags += '<span class="tag-mini yobi">予備日</span>';
        else if (j.dayType === 'リハ' || j.dayType === 'リハ日') tags += '<span class="tag-mini reha">リハ</span>';
        else if (j.dayType === '前日設営') tags += '<span class="tag-mini setup">前日設営</span>';
        // 連日イベントの印（2026-09-15・FBシート No.16）。
        if (j.series) tags += '<span class="tag-mini series" title="連日イベントです。複数の日に出られる方を優先します。">'
                            + j.series.idx + '日目／全' + j.series.total + '日</span>';
        tags += `<span class="fbadge ${escAttr(fb.c)}">${escAttr(fb.t)}</span>`;
        if (j.size === '大型')      tags += '<span class="tag-mini size">大型</span>';
        if (j.repeat)               tags += '<span class="tag-mini rep">リピート</span>';
        if (j.lodging && j.lodging !== '無') tags += `<span class="tag-mini stay">${escAttr(j.lodging)}</span>`;

        // 締切・残り人数のチップ
        const remain = (typeof j.need === 'number') ? Math.max(0, j.need - (j.filled || 0)) : null;
        let slotChip = '';
        if (j.state === 'closed' || remain === 0) slotChip = '<span class="chip full">満員</span>';
        else if (remain !== null)                 slotChip = `<span class="chip slots${remain <= 2 ? ' few' : ''}">あと${remain}名</span>`;
        const deadlineChip = j.deadline ? `<span class="chip deadline" title="締切を過ぎても応募は受け付けます（目安の日付です）">📅 締切 ${escAttr(j.deadline)}</span>` : '';

        // コメントの保存内容（再描画でも消えないように保持）
        const cmt = commentState[j.id] || { text: '', open: false };

        // エントリーボタン（状態で見た目が変わる）
        // ⚠ 押すのは armApply（2段階）。いきなり toggleApply を呼ばないこと
        //   ＝1回のタップで決まってしまい、誤タップでエントリーされる（2026-09-02 佐賀熙さん）。
        // ⚠ 満員でも、自分が応募していれば「取り消す」を出す（押せないと取り消せなくなる）。
        //   出せないのは「満員で、まだ応募していない」ときだけ。
        let btn;
        if (j.state === 'closed' && !j.applied) {
          btn = `<button class="apply-btn-sm disabled" disabled>締切・満員</button>`;
        } else if (applyArmed === j.id) {
          // 1回目を押したあと（5秒だけこの状態）。もう一度押すと本当に保存する。
          btn = j.applied
            ? `<button class="apply-btn-sm confirm" onclick="armApply(${j._i})">⚠ もう一度押すと取り消し</button>`
            : `<button class="apply-btn-sm confirm" onclick="armApply(${j._i})">⚠ もう一度押すとエントリー</button>`;
        } else if (j.applied) {
          btn = `<button class="apply-btn-sm cancel" onclick="armApply(${j._i})">エントリーを取り消す</button>`;
        } else if (window.ECS_MOCK_ONLY) {
          // ⚠ 体験用（見本）アカウントはエントリーが保存されない。押したあとに注意を出すだけだと
          //   「エントリーしたのに担当の一覧に無い」に見えるので、押す前にボタンで分かるようにする
          //   （2026-08-28 baba報告）。上の赤い注意と合わせて二重に知らせる。
          btn = `<button class="apply-btn-sm" onclick="armApply(${j._i})" title="体験用アカウントのため保存されません。実際に応募するときは、発行されたスタッフのアカウントでログインしてください。">エントリーする（体験用・保存されません）</button>`;
        } else {
          btn = `<button class="apply-btn-sm" onclick="armApply(${j._i})">エントリーする</button>`;
        }

        const row = document.createElement('div');
        // どの案件のカードか分かるように印を付けておく。
        // ⚠ 同じ案件を2か所に出さない決まりなので id が重ならない
        //   （カレンダー表示のときはリストを作らない）。
        row.id = 'job-' + j.id;
        // ⚠ 緑の印は「自分が応募したか」なので j.applied で付ける（満員でも付く）。
        row.className = 'job-row' + (j.extra ? ' extra' : '') + (j.applied ? ' applied' : '') + (j.state === 'closed' ? ' closed' : '') + (j.groupDays ? ' series' : '');
        row.innerHTML = `
          ${j.groupDays ? `<div class="sr-ribbon">${escAttr(groupTitle(j))}<span>この日は ${escAttr((groupDaysOf(j).find(d => d.id === j.id) || {}).label || '')}</span></div>` : ''}
          <div class="jr-head">
            <span class="jr-date">${dateStr}</span>
            <span class="jr-title">${(j.dayType === '予備日' || j.dayType === 'リハ') ? '<span style="color:var(--muted);">↳ </span>' : ''}${escAttr(j.content)}<span class="jr-client">${escAttr(window.ecsSama(j.client))}</span>${j.applied ? '<span class="applied-mark">✅ ' + (j.groupDays ? 'この日' : '') + 'エントリー済み</span>' : ''}</span>
            <span class="j-badge ${sb.c}">${sb.t}</span>
          </div>
          <div class="jr-tags">${tags}</div>
          <div class="jr-meta">
            <span><span class="ic">📍</span>${escAttr(j.place)}</span>
            <span><span class="ic">🚩</span>集合 ${escAttr(j.meetPlace)}</span>
            <span><span class="ic">⏰</span>${escAttr(staffMeetOf(j.id, j.meet))}〜${escAttr(j.leave)}<span class="ev">${j.evTbd ? '（本番時間未定）' : `（入場${escAttr(j.enter)}/開始${escAttr(j.evStart)}/終了${escAttr(j.evEnd)}）`}</span></span>
          </div>
          ${String(j.staffNotes || '').trim() !== ''
            ? `<div class="jr-note"><span class="ic">📣</span><span>${escLines(j.staffNotes)}</span></div>` : ''}
          ${j.groupDays ? seriesBox(j) : ''}
          <div class="jr-sub">${deadlineChip}${slotChip}</div>
          ${j.saveError ? `<div class="jr-error">⚠ ${escAttr(j.saveError)}</div>` : ''}
          <div class="jr-foot">
            <button class="cmt-toggle${cmt.open ? ' on' : ''}" onclick="toggleComment(this, '${j.id}')">💬 コメント</button>
            ${btn}
          </div>
          <div class="jr-comment-wrap" style="display:${cmt.open ? 'block' : 'none'};">
            <div class="jr-comment-row">
              <input class="jr-comment" type="text" placeholder="担当へ伝えたいこと（任意）" value="${escAttr(cmt.text)}"
                     oninput="saveComment('${j.id}', this.value)"
                     onkeydown="if(event.key==='Enter'){event.preventDefault();sendComment('${j.id}');}">
              <button type="button" class="jr-cmt-save" onclick="sendComment('${j.id}')">保存</button>
              <span class="jr-cmt-ok" id="cmtok-${j.id}">✓ 保存しました</span>
            </div>
            <div class="jr-cmt-hint">担当（アサインする人）の画面に表示されます。エントリーしたあとでも直せます。</div>
          </div>`;
        return row;
      } catch (e) {
        console.error('募集案件を表示できませんでした', j && j.id, e);
        return null;
      }
    }

    function renderJobs() {
      const kw    = window.ecsNoSama(document.getElementById('jobKw').value.trim());
      const area  = document.getElementById('jobArea').value;
      const state = jobStateFilter;
      const fromStr = document.getElementById('jobFrom').value;
      const fromDate = fromStr ? (function(){ const p = fromStr.split('-'); return new Date(+p[0], (+p[1]) - 1, +p[2]); })() : null;
      const grid  = document.getElementById('jobGrid');
      grid.innerHTML = '';

      const list = jobs
        .filter(j => !kw    || (j.content + j.client + j.place).includes(kw))
        .filter(j => !area  || j.area === area)
        // ⚠⚠ 絞り込みの決まり（2026-09-07 baba指示）。ここを変えるときは3つとも見ること。
        //   「📋 募集中のみ」＝まだ入れる案件 ＋ 自分がエントリー済みの案件。
        //     エントリーすると状態が「エントリー中」に変わるので、素直に絞ると押した案件が
        //     一覧から消えてしまい、応募できたのか分からない。どれに応募したか見返しながら
        //     選びたいので残す（緑の「✅ エントリー済み」が付くので見分けられる）。
        //     ⚠ ただし**満員になったら外す**＝「締切・満員」が最優先（もう入れないため）。
        //   「★ エントリー中のみ」＝自分がエントリーした案件**すべて**。
        //     ⚠ 満員のものも必ず出す。ここから外すと、満員になった案件を取り消せなくなる。
        //   ⚠ 状態（state）ではなく **j.applied** で判断する。満員だと state は 'closed' になる。
        .filter(j => {
          if (!state) return true;                       // すべて
          if (keepVisible.has(j.id)) return true;        // いま押した案件は残す
          if (state === 'applied') return j.applied || j.state === 'applied';
          // state === 'open'
          return j.state === 'open' || (j.applied && j.state !== 'closed');
        })
        .filter(j => !fromDate || j.date >= fromDate)   // 「この日から」以降の案件だけ表示
        // 「🔥 追加案件のみ」。予備日・リハは本番（親）が追加案件なら一緒に残す。
        .filter(j => !extraOnly || j.extra || anchorJob(j).extra)
        // 「東北の案件のみ」（2026-11-20）。案件の拠点が東北のものだけ。
        .filter(j => !tohokuOnly || isTohokuJob(j))
        .sort((a,b) => {
          const pa = anchorJob(a), pb = anchorJob(b);
          // 追加案件を先頭に。⚠ ただし募集が終わった（締切・満員）追加案件は先頭にしない＝日付の位置に並べる
          //   （2026-09-30 baba要望）。もうエントリーできないのに一番上に居座ると、募集中の案件が埋もれるため。
          const ax = (pa.extra && pa.state !== 'closed') ? 1 : 0, bx = (pb.extra && pb.state !== 'closed') ? 1 : 0;
          if (ax !== bx) return bx - ax;
          // 本番の日付の近い順（予備日・リハは親の本番に合わせて並ぶ）
          if (pa.date - pb.date !== 0) return pa.date - pb.date;
          // 同じ本番グループ内：本番 → 予備日・リハ の順
          const sa = (a.dayType === '予備日' || a.dayType === 'リハ') ? 1 : 0;
          const sb = (b.dayType === '予備日' || b.dayType === 'リハ') ? 1 : 0;
          return sa - sb;
        });

      // 追加募集のお知らせバナー（表示中の追加案件の件数）
      // ⚠ 募集が終わった追加案件は数えない（2026-09-30）＝「急ぎでエントリーを」と呼びかける件数なので。
      const extraCount = list.filter(j => j.extra && j.state !== 'closed').length;
      const en = document.getElementById('extraNotice');
      if (extraCount > 0) {
        en.style.display = '';
        en.innerHTML = `📣 <b>追加募集が${extraCount}件</b>出ています。急ぎの募集が多いので、参加できる方はお早めにエントリーをお願いします。`;
      } else {
        en.style.display = 'none';
      }

      // ⚠ 1件でも描けない案件があっても、そこで止めない。
      //   前は途中で止まると**残り全部が消える**のに画面は真っ白にならなかったので、
      //   「公開したのに出てこない」に気づけなかった（2026-08-28 baba報告）。
      // ⚠ カレンダー表示のときはリストを作らない。
      //   作ってしまうと、同じ案件のカードが2つになり（リストとカレンダーの下）、
      //   同じ id が2つできて「コメント保存しました」の表示などが片方にしか出なくなる。
      let skipped = 0;
      if (jobView === 'list') {
        list.forEach(j => {
          const row = buildJobRow(j);
          if (row) grid.appendChild(row); else skipped++;
        });
      }

      if (skipped > 0) {
        const warn = document.createElement('div');
        warn.className = 'extra-notice';
        warn.innerHTML = `⚠ ${skipped}件は表示できませんでした。お手数ですが担当へお知らせください。`;
        grid.appendChild(warn);
      }

      document.getElementById('jobEmpty').style.display = list.length === 0 ? '' : 'none';
      document.getElementById('jobSecTitle').textContent = `募集中の案件（${list.length}件）`;
      updateOpenCount();

      // カレンダー表示のときは、同じ「絞り込みを通った案件」でカレンダーも描き直す。
      // ⚠ 絞り込みは renderJobs の1か所だけで行う＝リストとカレンダーで結果が食い違わない。
      jobsShown = list;
      if (jobView === 'cal') renderJobCal(list);
    }

    // ===== 募集中の案件：カレンダー表示（2026-09-01 baba要望）=====
    // ⚠ 絞り込みはここでは行わない。renderJobs が絞り込んだ結果をそのまま受け取る。
    let jobView = 'list';                                             // 'list' か 'cal'
    // いま絞り込みを通っている案件（カレンダーの下に出す一覧で使い回す）。
    // ⚠ 絞り込みは renderJobs の1か所だけ＝リストとカレンダーで出るものが食い違わない。
    let jobsShown = [];
    const jobCalCursor = new Date(today.getFullYear(), today.getMonth(), 1);   // 見ている月の1日

    function switchJobView(view) {
      jobView = view;
      document.getElementById('jvList').classList.toggle('active', view === 'list');
      document.getElementById('jvCal').classList.toggle('active', view === 'cal');
      document.getElementById('jobGrid').style.display = (view === 'list') ? '' : 'none';
      document.getElementById('jobCal').style.display  = (view === 'cal')  ? '' : 'none';
      // 「条件に合う案件がありません」はリストのときだけ（カレンダーは月ごとに別の案内を出す）。
      if (view === 'cal') document.getElementById('jobEmpty').style.display = 'none';
      // リストに戻るときは、カレンダーの下に開いていた案件を閉じる（同じカードが2つ出ないように）。
      if (view === 'list') { openJobId = null; renderJobDetail(); }
      renderJobs();
    }

    function shiftJobMonth(n) {
      jobCalCursor.setMonth(jobCalCursor.getMonth() + n);
      renderJobs();
    }

    function renderJobCal(list) {
      const y = jobCalCursor.getFullYear();
      const m = jobCalCursor.getMonth();          // 0始まり
      document.getElementById('jobCalMon').textContent = y + '年 ' + (m + 1) + '月';

      const grid = document.getElementById('jobCalGrid');
      // 曜日の見出し（先頭7つ）は残して、日付のマスだけ作り直す。
      while (grid.children.length > 7) grid.removeChild(grid.lastChild);

      // その月の案件を日ごとにまとめる。
      const byDay = {};
      let monthCount = 0;
      list.forEach(j => {
        if (j.date.getFullYear() !== y || j.date.getMonth() !== m) return;
        (byDay[j.date.getDate()] = byDay[j.date.getDate()] || []).push(j);
        monthCount++;
      });

      // 確定アサインも同じカレンダーに出す（2026-09-07）。
      // 「カレンダーの画面で、日付を押すとエントリーや確定済みの案件が出てほしい」というご意見
      // （2026-09-02 スタッフのフォーム回答）。募集の案件だけだと、自分がもう入っている日が分からない。
      // ⚠ 中身は「確定アサイン」タブが正。ここでは日付に印を出して、押したらそのタブへ送るだけにする
      //   （同じ中身を2か所で作ると、片方だけ直して食い違う）。
      const confirmedByDay = {};
      let confirmedCount = 0;
      (window.ECS_PUBLISHED || []).forEach(c => {
        const cd = addDays(today, c.off);
        if (cd.getFullYear() !== y || cd.getMonth() !== m) return;
        (confirmedByDay[cd.getDate()] = confirmedByDay[cd.getDate()] || []).push(c);
        confirmedCount++;
      });

      // 確定アサインの前泊・後泊を、前の日・次の日のマスに出す（2026-11-02・FBフォーム 馬場さん）。
      // ⚠ 前泊かどうかの言葉の正本＝App\Support\Lodging（「前後泊あり」も前泊・後泊の両方）。
      const stayByDay = {};
      (window.ECS_PUBLISHED || []).forEach(c => {
        try {
          const lg = String(c.lodging || '');
          const put = (off, kind) => {
            const sd = addDays(today, off);
            if (sd.getFullYear() !== y || sd.getMonth() !== m) return;
            (stayByDay[sd.getDate()] = stayByDay[sd.getDate()] || []).push({ kind: kind, c: c });
          };
          if (ECS_PRE_STAY_WORDS.some(w => lg.includes(w)))  put(c.off - 1, '前泊');
          if (ECS_POST_STAY_WORDS.some(w => lg.includes(w))) put(c.off + 1, '後泊');
        } catch (e) { console.error('前泊・後泊の印', c && c.id, e); }
      });

      const first = new Date(y, m, 1);
      const days = new Date(y, m + 1, 0).getDate();
      // 1日までの空きマス。週のはじまりは**本人の設定**（2026-09-15）。
      const _lead = ECS_WEEK_LEAD(first.getDay());
      for (let i = 0; i < _lead; i++) {
        const e = document.createElement('div');
        e.className = 'jc-cell empty';
        grid.appendChild(e);
      }

      for (let d = 1; d <= days; d++) {
        const cell = document.createElement('div');
        const dow = new Date(y, m, d).getDay();
        cell.className = 'jc-cell' + (dow === 0 ? ' sun' : (dow === 6 ? ' sat' : ''))
          + ((y === today.getFullYear() && m === today.getMonth() && d === today.getDate()) ? ' today' : '');
        const dayKey = y + '-' + m + '-' + d;
        const ofDay = byDay[d] || [];
        if (openDayKey === dayKey && ofDay.length) cell.classList.add('picked-day');

        const num = document.createElement('div');
        num.className = 'dnum';
        num.innerHTML = d + '<span class="jc-dow">（' + '日月火水木金土'[dow] + '）</span>';
        cell.appendChild(num);

        // ⚠ 案件の帯は小さくて指で押しにくいので、**マスのどこを押しても**その日の一覧が開く。
        if (ofDay.length) {
          cell.onclick = function () { openDayDetail(dayKey); };
        }

        // ⚠ スマホは1マスが50pxほどしかないので、並べるのは3件まで。
        //   残りは「＋◯件」でまとめる（はみ出すとマスが崩れて、下の日が見えなくなる）。
        //   PCでは全部そのまま出す（CSSで「＋◯件」を隠している）。
        const LIMIT = 3;
        ofDay.forEach((j, k) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'jc-job ' + j.state + (j.extra ? ' extra' : '')
            + (openJobId === j.id ? ' picked' : '') + (k >= LIMIT ? ' jc-over' : '');
          // 案件名のほかに、集合〜解散と場所も出す（2026-09-02 baba要望）。
          // ⚠ スマホでは幅が足りないので、時間と場所はCSSで隠して案件名だけにする。
          // ⚠ 集合時間はスタッフ向けの時間を使う（担当が公開ボードで別に入れていればそちら）。
          //   リストのカードと同じ関数（staffMeetOf）を通す＝2つの時間を持たない。
          const jcTime = staffMeetOf(j.id, j.meet) + '〜' + (j.leave || '—');
          // ⚠ 満員になると色は「締切・満員」になるので、自分が応募済みかどうかが色では分からない。
          //   応募済みには ✅ を付けて見分けられるようにする（2026-09-07）。
          b.innerHTML = '<span class="jc-nm">' + (j.applied ? '✅ ' : '') + escAttr(j.content) + '</span>'
            + '<span class="jc-sub">🕘 ' + escAttr(jcTime) + '</span>'
            + (j.place ? '<span class="jc-sub">📍 ' + escAttr(j.place) + '</span>' : '');
          b.title = j.content + '／' + window.ecsSama(j.client) + '／' + jcTime + '／' + (j.place || '場所未定')
            + '（' + (stateBadge[j.state] || stateBadge.open).t + (j.applied ? '・エントリー済み' : '') + '）';
          b.onclick = function (ev) { ev.stopPropagation(); openJobDetail(j.id); };
          cell.appendChild(b);
        });
        if (ofDay.length > LIMIT) {
          const more = document.createElement('div');
          more.className = 'jc-more';
          more.textContent = '＋' + (ofDay.length - LIMIT) + '件';
          cell.appendChild(more);
        }

        // その日の確定アサイン（青い帯）。押すと「確定アサイン」タブへ移る。
        (confirmedByDay[d] || []).forEach(c => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'jc-job confirmed';
          b.innerHTML = '<span class="jc-nm">✅ ' + escAttr(c.content) + '</span>'
            + '<span class="jc-sub">確定</span>';
          b.title = '確定アサイン：' + c.content + '／' + window.ecsSama(c.client)
            + '（押すと「確定アサイン」タブが開いて、持ち物や集合場所が見られます）';
          b.onclick = function (ev) { ev.stopPropagation(); goToAssignTab(); };
          cell.appendChild(b);
        });

        // その日の前泊・後泊（確定アサインの前の日・次の日）。押すと「確定アサイン」タブへ。
        (stayByDay[d] || []).forEach(s => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'jc-job confirmed jc-stay';
          b.innerHTML = '<span class="jc-nm">' + s.kind + '</span>'
            + '<span class="jc-sub">' + escAttr(s.c.content) + '</span>'
            + (s.kind === '前泊' && s.c.stayPreMeet ? '<span class="jc-sub">🕘 集合 ' + escAttr(s.c.stayPreMeet) + '</span>' : '');
          b.title = s.kind + '：' + s.c.content + '／' + window.ecsSama(s.c.client)
            + (s.kind === '前泊' ? '（次の日が本番です）' : '（前の日が本番です）')
            + (String(s.c.lodging || '').includes('一部') ? '※一部前泊＝泊まるかは担当に確認してください' : '');
          b.onclick = function (ev) { ev.stopPropagation(); goToAssignTab(); };
          cell.appendChild(b);
        });

        grid.appendChild(cell);
      }

      // ⚠ 確定アサインだけがある月に「案件がありません」と出さない（confirmedCount も数える）。
      document.getElementById('jobCalEmpty').style.display = (monthCount + confirmedCount) === 0 ? '' : 'none';

      // 開いている日が、いま見ている月・絞り込みから外れたら閉じる（中身だけ残らないように）。
      if (openDayKey && !list.some(j => jobDayKey(j) === openDayKey)) {
        openDayKey = null;
        openJobId = null;
      }
      renderJobDetail();
    }

    // カレンダーの案件をタップ → **カレンダーはそのまま**、すぐ下に中身を開く（2026-09-01 baba指摘）。
    // ⚠ 前はリスト表示へ飛ばしていたが、カレンダーに戻るのに上までスクロールし直しで面倒だった。
    // ⚠ 出すカードは buildJobRow で作る＝リストとまったく同じもの。
    //   カレンダー用に別のカードを作ると、エントリーボタンやコメント欄が2種類になって食い違う。
    // 開いているのは「日」（2026-09-02 baba指示）。
    // ⚠ はじめ「押した1件だけ」→ 次に「全部の一覧」と作ったが、どちらも違った。
    //   正しくは**押した日の一覧**。カレンダーなので、その日に何があるかが知りたい。
    let openDayKey = null;   // 'Y-M-D'
    let openJobId = null;    // その中で押した案件（そこまで動かして光らせる）

    function jobDayKey(j) {
      return j.date.getFullYear() + '-' + j.date.getMonth() + '-' + j.date.getDate();
    }

    // 日付のマスを押した（案件の帯そのものでなくてもよい＝指で押しやすいように）。
    function openDayDetail(dayKey) {
      openDayKey = dayKey;
      openJobId = null;
      renderJobs();
      const wrap = document.getElementById('jobCalDetail');
      if (wrap && wrap.style.display !== 'none') {
        wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    function openJobDetail(id) {
      const j = jobById[id];
      openDayKey = j ? jobDayKey(j) : null;
      openJobId = id;
      // ⚠ カレンダーも描き直す。そうしないと、押した案件に印（枠）が付かず
      //   「押しても何も起きない」ように見える（2026-09-01 baba報告）。
      renderJobs();
      // ⚠ 開いた中身はカレンダーの下に出るので、そのままだと画面の外にあって気づけない。
      //   押したらそこまで動かす。これが無かったのが「反応しない」の正体。
      // 押した案件のカードまで動かして、そこを光らせる。
      // ⚠ 一覧は全部出しているので、動かさないと「どれを押したのか」が分からない。
      const row = document.getElementById('job-' + id);
      const wrap = document.getElementById('jobCalDetail');
      const target = row || wrap;
      if (target && wrap && wrap.style.display !== 'none') {
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (row) {
          row.classList.remove('just-opened');
          void row.offsetWidth;   // 同じ案件を続けて押しても光らせ直すための再描画
          row.classList.add('just-opened');
        }
      }
    }

    function closeJobDetail() {
      openDayKey = null;
      openJobId = null;
      renderJobs();
      // 閉じたらカレンダーへ戻す（下に取り残されないように）。
      const cal = document.getElementById('jobCal');
      if (cal) cal.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // カレンダーの下に出す一覧。
    // ⚠ 押した1件だけでなく**絞り込みを通った案件を全部**出す（2026-09-02 baba要望）。
    //   1件だけだと、ほかの案件を見るのにいちいちカレンダーへ戻ることになる。
    //   押した案件のところまで動かして、その1件を光らせる。
    // ⚠ カードは buildJobRow（リストとまったく同じもの）で作る。
    function renderJobDetail() {
      const wrap = document.getElementById('jobCalDetail');
      const body = document.getElementById('jobCalDetailBody');
      if (!wrap || !body) return;
      body.innerHTML = '';

      if (!openDayKey) { wrap.style.display = 'none'; return; }

      // ⚠ 出すのは**押した日の案件だけ**（2026-09-02 baba指示）。
      const ofDay = jobsShown.filter(j => jobDayKey(j) === openDayKey);
      ofDay.forEach(j => {
        const row = buildJobRow(j);
        if (row) body.appendChild(row);
      });
      if (!body.children.length) { openDayKey = null; wrap.style.display = 'none'; return; }

      // 見出しに「何日ぶんか」を出す（一覧だけ見ても、どの日か分かるように）。
      const d0 = ofDay[0].date;
      const head = document.getElementById('jobCalDetailDay');
      if (head) {
        head.textContent = (d0.getMonth() + 1) + '月' + d0.getDate() + '日（'
          + '日月火水木金土'[d0.getDay()] + '）の案件 ' + ofDay.length + '件';
      }
      wrap.style.display = '';
    }

    // コメントの保存（案件IDごとに本文と開閉状態を覚えておく＝再描画で消えない）
    const commentState = {};
    // 応募済み案件は、DBに保存済みの一言コメント（myNote）を初期表示に復元する。
    jobs.forEach(j => { if (j.myNote) commentState[j.id] = { text: j.myNote, open: false }; });
    // 画面に文字を差し込むときの共通エスケープ。案件名・会場名などはDBの自由入力なので
    // < > も必ず落とす（以前は & と " だけで、案件名にタグを入れると本人画面でスクリプトが動いた）。
    function escAttr(s) {
      return String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    // 改行を <br> にして差し込む（持ち物・注意事項のように複数行の項目用）。
    function escLines(s) { return escAttr(s).split(/[\r\n]+/).join('<br>'); }
    function saveComment(id, val) {
      commentState[id] = commentState[id] || { text: '', open: true };
      commentState[id].text = val;
    }

    // コメントを保存する（2026-08-21 baba要望）。
    // ⚠ これまではコメントを「エントリーする」を押したときにだけ送っていたため、
    //   エントリーしたあとに書いたコメントは**どこにも保存されていなかった**。
    //   保存ボタンで、その場でDB（applications.note）へ入れる。
    function sendComment(id) {
      const j = jobs.find(x => x.id === id);
      if (!j) return;
      // ⚠ state ではなく applied を見る（満員でも、応募していればコメントは残せる）。
      if (!j.applied) {
        alert('先に「エントリーする」を押してください。エントリーした案件にだけコメントを残せます。');
        return;
      }
      const note = (commentState[id] && commentState[id].text) || '';
      const body = new URLSearchParams();
      body.append('project_id', id);
      body.append('action', 'apply');     // 応募のまま、コメントだけ書き換える
      body.append('intent', '希望');
      body.append('note', note);

      fetch('/staff-portal/entry', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
      .then(readJson)
      .then(res => {
        if (!res || !res.ok) { alert((res && res.message) || '保存できませんでした。もう一度お試しください。'); return; }
        if (res.saved === false) {
          alert(res.message || 'このアカウントは体験用のため、コメントは保存されません（見本）。');
          return;
        }
        const ok = document.getElementById('cmtok-' + id);
        if (ok) { ok.classList.add('show'); setTimeout(() => ok.classList.remove('show'), 2000); }
      })
      .catch(err => alert(saveErrorMessage(err)));
    }

    // コメント欄の開け閉め（ふだんは隠し、押したら開いて入力できる）
    function toggleComment(btn, id) {
      const wrap = btn.closest('.job-row').querySelector('.jr-comment-wrap');
      const open = wrap.style.display === 'none';
      wrap.style.display = open ? 'block' : 'none';
      btn.classList.toggle('on', open);
      commentState[id] = commentState[id] || { text: '', open: false };
      commentState[id].open = open;
      if (open) wrap.querySelector('.jr-comment').focus();
    }

    // エントリーする／取り消す → DB(applications)へ本物保存する。
    //  applied 以外 → apply（応募・コメントも note として送る）／ applied → cancel（取り消し）。
    // 画面は先に切り替えて体感を軽くし、保存に失敗したら元に戻して知らせる。
    function toggleApply(i) {
      const j = jobs[i];
      // ⚠ 応募したかどうかは applied で判断する。満員だと state は 'closed' になるので、
      //   state を見ると「満員の案件を取り消したいのに、もう一度応募してしまう」ことになる。
      const willApply = ! j.applied;
      const before = j.applied;          // 失敗したときに戻す値（状態ではなく応募の有無）
      const note = (commentState[j.id] && commentState[j.id].text) || '';

      const body = new URLSearchParams();
      body.append('project_id', j.id);
      body.append('action', willApply ? 'apply' : 'cancel');
      if (willApply) { body.append('intent', '希望'); body.append('note', note); }

      // ⚠ 絞り込み中でも、押した案件は一覧に残す（消えると押せたのか分からない・2026-09-01 baba指摘）。
      keepVisible.add(j.id);
      // 先に画面を反映。エントリーした瞬間にメモ（コメント）欄を開いて、その場で一言添えられるようにする。
      j.applied = willApply;
      j.state = calcState(j);
      if (willApply) {
        commentState[j.id] = commentState[j.id] || { text: '', open: false };
        commentState[j.id].open = true;
      }
      renderJobs();
      // 稼働希望カレンダーの「★エントリー中」も、リロードを待たずその場で反映する。
      if (typeof refreshEntryDay === 'function') refreshEntryDay(j, willApply);

      fetch('/staff-portal/entry', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
      // ⚠ 中身が JSON でないときは「ログインの画面（HTML）に飛ばされた」＝有効期限切れ。
      //   そのまま読もうとすると SyntaxError になり、意味の分からないお知らせになる。
      .then(readJson)
      .then(res => {
        if (!res || !res.ok) { entryFailed(j, before, (res && res.message) || '保存できませんでした。'); return; }
        j.saveError = '';   // 前に失敗していたら消す
        // ⚠ 体験用（見本）アカウントは保存されない。これまでは画面だけ「エントリー済み」に
        //   変わってしまい、担当の画面には出ないので「エントリーしたのに出ない」と見えた
        //   （2026-08-21 baba指摘）。保存されていないことをはっきり知らせて元に戻す。
        if (res.saved === false) {
          j.applied = before;
          j.state = calcState(j);
          renderJobs();
          if (typeof refreshEntryDay === 'function') refreshEntryDay(j, false);
          alert(res.message || 'このアカウントは体験用のため、エントリーは保存されません（見本）。実際に試すときは、発行されたスタッフのアカウントでログインしてください。');
        }
      })
      .catch(err => entryFailed(j, before, saveErrorMessage(err)));
    }

    /**
     * サーバーの返事を JSON として読む。
     * ⚠ ログインの有効期限が切れていると、保存の宛先ではなく**ログインの画面（HTML）**が返る。
     *   そのまま JSON として読むと「SyntaxError: Unexpected token '<' …」という
     *   意味の分からないお知らせになる（2026-08-28 baba報告）。ここで見分けて言い換える。
     */
    function readJson(r) {
      const type = (r.headers.get('content-type') || '');
      if (type.indexOf('application/json') < 0) {
        return Promise.reject(r.status === 200 ? 'session' : r.status);
      }
      return r.json().then(j => {
        // サーバーが「ログインし直して」と言っている場合（401/409）。
        if (!r.ok && j && j.reauth) return { ok: false, message: j.message };
        if (!r.ok) return Promise.reject(r.status);
        return j;
      });
    }

    /** 失敗の中身を、何をすればよいかが分かる日本語にする。 */
    function saveErrorMessage(err) {
      const code = String(err);
      if (code === 'session' || code === '401' || code === '419' || code === '409') {
        return 'ログインの有効期限が切れています。画面を読み込み直して、ログインし直してから、もう一度押してください。';
      }
      return '保存に失敗しました（' + code + '）。通信を確認して、もう一度押してください。';
    }

    // エントリーが保存できなかったとき。
    // ⚠ これまでは消えるお知らせ（alert）だけだったので、閉じてしまうと
    //   「エントリーできたつもり」になっていた（2026-08-28 baba報告）。
    //   案件のカードに赤い文字で残して、押し直すまで消えないようにする。
    function entryFailed(j, before, message) {
      j.applied = before;          // before は「押す前に応募していたか」（true/false）
      j.state = calcState(j);
      j.saveError = message;
      renderJobs();
      alert(message);
    }

    // タブの「募集中」の数字バッジ（まだエントリーしていない＝募集中の件数）
    function updateOpenCount() {
      const n = jobs.filter(j => j.state === 'open').length;
      const el = document.getElementById('openCount');
      el.textContent = n;
      el.style.display = n === 0 ? 'none' : '';
    }

    // ===== 確定アサインの「公開」連動（公開ボード／assign.html の「スタッフに公開」と同じキー）=====
    // 同じブラウザで公開をON/OFFすると、この画面に反映されます（案件ごとに連動）。
    function pubKey(id){ return id === 'mizu' ? 'ecs_publish_mizu0720' : 'ecs_publish_' + id; }
    function isPublished(id){ try { return localStorage.getItem(pubKey(id)) === '1'; } catch(e){ return false; } }
    // 公開ボードで編集した「スタッフ集合時間」があればそれを優先（無ければ既定の集合時間）
    function staffMeetOf(id, fallback){ try { return localStorage.getItem('ecs_staff_meet_' + id) || fallback; } catch(e){ return fallback; } }

    // 確定アサイン＝DBから渡された「公開ON」の案件（window.ECS_PUBLISHED）を表示する。
    // これまでは同じブラウザの localStorage を見ていたが、担当が公開ボードで保存した
    // 状態を DB（staff_published）から読むので、他PC・他ブラウザでも同じ内容が出る。
    function renderConfirmed(){
      const wrap = document.getElementById('confirmList');
      if (!wrap) return;
      const pub = (window.ECS_PUBLISHED || []).slice().sort((a, b) => a.off - b.off);
      if (!pub.length){
        wrap.innerHTML = '<p class="empty-note" style="margin:6px 0 0;">あなたが確定アサインされた公開案件はまだありません。（担当があなたをアサインして「スタッフに公開」すると、ここにあなたの担当が出ます）</p>';
        return;
      }
      // ⚠ 案件名・会場・持ち物などはDBの自由入力なので、必ず escAttr / escLines を通してから差し込む。
      wrap.innerHTML = pub.map((j, i) => {
        const d = addDays(today, j.off);
        const key = 'ad-' + i;
        const roleText = j.myRole ? escAttr(j.myRole) + (j.myRole2 ? '（兼任：' + escAttr(j.myRole2) + '）' : '') : '';
        return `<div class="assign-item" onclick="toggleAssignDetail('${key}')">
          <div class="assign-date"><div class="d">${(d.getMonth()+1)}/${d.getDate()}</div><div class="dow">${DOW_CIRCLE[d.getDay()]}</div></div>
          <div class="assign-info">
            <div class="t">${escAttr(j.content)} ${escAttr(window.ecsSama(j.client))} <span class="ai-pub">★公開されました</span>${roleText ? ' ／ <span class="ai-role">あなたの担当：'+roleText+'</span>' : ''}</div>
            <div class="meta">集合 ${escAttr(j.meet)}〜${escAttr(j.leave)}　／　${escAttr(j.meetPlace)}　／　${escAttr(j.place)}</div>
            <div class="meta ai-tap">タップすると持ち物・注意事項が見られます</div>
          </div>
          <div class="assign-arrow">›</div>
        </div>
        <div class="assign-detail" id="${key}" style="display:none;">
          ${assignDetailHtml(j, d)}
        </div>`;
      }).join('');
    }

    // 確定アサインの詳細（開閉）。当日必要な情報をここにまとめて出す。
    function toggleAssignDetail(key){
      const el = document.getElementById(key);
      if (el) el.style.display = (el.style.display === 'none' || !el.style.display) ? '' : 'none';
    }

    // 詳細の中身。空の項目は行ごと出さない（「—」ばかりにならないように）。
    function assignDetailHtml(j, d){
      const rows = [];
      const add = (label, val, multiline) => {
        const v = (val === null || val === undefined) ? '' : String(val).trim();
        if (v === '' || v === '—') return;
        rows.push('<div class="ad-row"><span class="ad-l">' + label + '</span><span class="ad-v">'
          + (multiline ? escLines(v) : escAttr(v)) + '</span></div>');
      };
      const ymd = d.getFullYear() + '年' + (d.getMonth()+1) + '月' + d.getDate() + '日'
        + '（' + '日月火水木金土'[d.getDay()] + '）';
      add('日付', ymd);
      add('あなたの担当', j.myRole ? (j.myRole + (j.myRole2 ? '（兼任：' + j.myRole2 + '）' : '')) : '');
      add('集合〜解散', (j.meet || '—') + ' 〜 ' + (j.leave || '—'));
      add('イベント', j.evTbd
        ? '本番時間未定（決まりしだいお知らせします）'
        : [j.enter && ('入場 ' + j.enter), j.evStart && ('開始 ' + j.evStart), j.evEnd && ('終了 ' + j.evEnd)].filter(Boolean).join('　'));
      add('集合場所', j.meetPlace);
      add('会場', j.place);
      add('屋内 / 屋外', j.outdoor ? '屋外' : '');
      add('宿泊', (j.lodging && j.lodging !== '無') ? j.lodging : '');
      // 前泊の集合時間（2026-09-15・FBシート No.14）。⚠ 上の「集合〜解散」は当日の時間。
      //   前の日に集まる案件は、その時間をここに出す（これまではチャットで別に伝えていた）。
      add('前泊の集合時間', j.stayPreMeet);
      // スタッフに伝えること＝集合場所の詳細・服装・持ち物・注意事項をまとめた1欄
      // （2026-08-21 baba。書く側が備考のように自由に書けるようにしたため）。
      // 空欄でも「特になし」と出す＝聞き忘れに見えないようにする。
      rows.push('<div class="ad-row"><span class="ad-l">スタッフに伝えること</span><span class="ad-v">'
        + (String(j.staffNotes || '').trim() !== '' ? escLines(j.staffNotes) : '特になし') + '</span></div>');
      // 社内の担当メモ（assignments.remark）はここに出さない（2026-12-25 小沼さん・連絡はLINEで行う）。
      // 下は**あなたが応募のときに書いた一言**。
      //   確定になると見返せなくなっていたので出すようにした（2026-08-28 baba要望）。
      add('応募のときに書いた一言', j.entryNote, true);
      return '<div class="ad-box">' + rows.join('')
        + '<div class="ad-note">当日の連絡・集合の合図は、これまでどおり LINE・チャットワークで行います。'
        + '内容に変更があると、この画面の表示も自動で新しくなります。</div></div>';
    }
    // 終わった案件（2026-09-07）。請求書を作るときに見返すためのもの。
    // ⚠ 中身の作り方は確定アサインと同じ assignDetailHtml を使う。
    //   ここに別の詳細を書くと、片方だけ直して食い違う。
    function renderPast(){
      const card = document.getElementById('pastCard');
      const wrap = document.getElementById('pastList');
      if (!card || !wrap) return;
      // 新しい順（off はマイナス。-1＝昨日）。サーバーで並べてあるが、念のためここでも並べる。
      const past = (window.ECS_PAST_JOBS || []).slice().sort((a, b) => b.off - a.off);
      if (!past.length){
        card.style.display = 'none';   // 1件も無いときはカードごと出さない
        return;
      }
      card.style.display = '';
      document.getElementById('pastToggle').textContent = '▼ 終わった案件を見る（' + past.length + '件）';

      let lastMonth = '';
      wrap.innerHTML = past.map((j, i) => {
        const d = addDays(today, j.off);
        const key = 'pd-' + i;
        const monthLabel = d.getFullYear() + '年' + (d.getMonth() + 1) + '月';
        // 月が変わったら見出しを差し込む＝請求書は月ごとに作るので区切りがあると数えやすい。
        const head = (monthLabel !== lastMonth) ? '<div class="pastMonth">' + monthLabel + '</div>' : '';
        lastMonth = monthLabel;
        const roleText = j.myRole ? escAttr(j.myRole) + (j.myRole2 ? '（兼任：' + escAttr(j.myRole2) + '）' : '') : '';
        return head + `<div class="assign-item past" onclick="toggleAssignDetail('${key}')">
          <div class="assign-date"><div class="d">${(d.getMonth()+1)}/${d.getDate()}</div><div class="dow">${DOW_CIRCLE[d.getDay()]}</div></div>
          <div class="assign-info">
            <div class="t">${escAttr(j.content)} ${escAttr(window.ecsSama(j.client))}${roleText ? ' ／ <span class="ai-role-past">担当：'+roleText+'</span>' : ''}</div>
            <div class="meta">集合 ${escAttr(j.meet)}〜${escAttr(j.leave)}　／　${escAttr(j.place)}</div>
          </div>
          <div class="assign-arrow">›</div>
        </div>
        <div class="assign-detail" id="${key}" style="display:none;">
          ${assignDetailHtml(j, d)}
        </div>`;
      }).join('');
    }

    // 終わった案件の開閉。ふだんは閉じておく（これからの予定を先に見せたいため）。
    function togglePastList(){
      const wrap = document.getElementById('pastList');
      const btn = document.getElementById('pastToggle');
      if (!wrap || !btn) return;
      const willOpen = (wrap.style.display === 'none' || !wrap.style.display);
      wrap.style.display = willOpen ? '' : 'none';
      const n = (window.ECS_PAST_JOBS || []).length;
      btn.textContent = (willOpen ? '▲ 終わった案件を閉じる（' : '▼ 終わった案件を見る（') + n + '件）';
    }

    renderConfirmed();
    renderPast();
    // 公開や集合時間を切り替えたら、この画面に戻ったとき／別タブ更新時に反映
    window.addEventListener('focus', renderConfirmed);
    window.addEventListener('storage', renderConfirmed);

    // ===== 稼働希望カレンダー（既存スマホ画面から移植） =====
    const grid = document.getElementById('calGrid');
    // 確定アサイン（公開済み）の日＝「イベント」、エントリー中の日＝「★」。すべて共通データから作る。
    // 対象月（DB保存・読込にも使う）。サーバーが渡す当月（ECS_PREF_META）を正とする。
    // 以前は画面が「2026年7月」固定だったため、月が変わると表示と保存対象月がズレていた。
    const _meta = window.ECS_PREF_META || null;
    const _pp = (window.ECS_PREF_PERIOD || '').split('-');
    const PREF_Y = _meta ? _meta.year  : (parseInt(_pp[0], 10) || today.getFullYear());
    const PREF_M = _meta ? _meta.month : (parseInt(_pp[1], 10) || (today.getMonth() + 1));
    const PREF_DAYS = _meta ? _meta.days : new Date(PREF_Y, PREF_M, 0).getDate();
    const PREF_FIRST_DOW = _meta ? _meta.firstDow : new Date(PREF_Y, PREF_M - 1, 1).getDay();

    const eventDays = {};
    const entryDays = {};
    // 確定（イベント）＝DBの公開済み案件。エントリー中＝募集タブの応募中案件。
    // ⚠ 表示中の月の日だけ拾う（inPrefMonth）。以前は日番号だけで入れていたため、
    //    別の月の確定アサインが同じ日番号のマスに「イベント」として出ていた。
    (window.ECS_PUBLISHED || []).forEach(j => {
      const d = addDays(today, j.off);
      if (inPrefMonth(d)) eventDays[d.getDate()] = j.content + ' ' + window.ecsSama(j.client);
    });
    // ⚠ ★は「自分が応募した日」なので applied で拾う（満員になっても★は消さない）。
    jobs.filter(j => j.applied).forEach(j => {
      const d = ECS_caseDate(j.offset);
      if (inPrefMonth(d) && !eventDays[d.getDate()]) entryDays[d.getDate()] = j.content + ' ' + window.ecsSama(j.client);
    });
    // 本人がDBに保存済みの希望（date "Y-M-D" => ok/ng/maybe）。無ければ空＝全部「未定」で開く。
    const savedPrefs = window.ECS_MY_PREFS || {};
    // その日のイベント件数（2026-10-07 スタッフ要望）。未公開の案件も数える・件数だけ（正本＝StaffDayEventCount）。
    // ⚠ 最初の div には入れない＝dayCellByNum が最初の div の数字で日を探しているため。
    const dayEventCounts = window.ECS_DAY_EVENT_COUNTS || {};
    function dayCountHtml(d) {
      const n = dayEventCounts[d] || 0;
      return n > 0 ? '<span class="cnt" title="この日のイベント ' + n + '件">' + n + '件</span>' : '';
    }
    // 1つの日セルを「編集可（終日〇→NG→未定を切替）」に描く。保存済み希望を初期状態に。
    function paintEditable(cell, d) {
      cell.className = 'cell';
      let s = 0; // 0=未定,1=稼働可,2=NG
      const pv = savedPrefs[PREF_Y + '-' + PREF_M + '-' + d];
      if (pv === 'ok') s = 1; else if (pv === 'ng') s = 2;
      cell.dataset.state = s;
      cell.innerHTML = '<div>' + d + '</div><div class="st"></div>' + dayCountHtml(d);
      applyCellState(cell);
      cell.onclick = () => {
        cell.dataset.state = (parseInt(cell.dataset.state) + 1) % 3;
        applyCellState(cell);
      };
    }
    // 確定アサインのある日＝イベント（押して変更できない）。
    function paintEvent(cell, d, title) {
      cell.className = 'cell s-event';
      delete cell.dataset.state; cell.onclick = null;
      cell.title = '確定アサイン：' + title;
      cell.innerHTML = '<div>' + d + '</div><div class="st">イベント</div>' + dayCountHtml(d);
    }
    // エントリー中の案件がある日＝★（押して変更できない）。
    function paintEntry(cell, d, title) {
      cell.className = 'cell s-entry';
      delete cell.dataset.state; cell.onclick = null;
      cell.title = 'エントリー中：' + title;
      cell.innerHTML = '<div>' + d + ' ★</div><div class="st">エントリー</div>' + dayCountHtml(d);
    }
    // 1日の前の空きマス（曜日合わせ）を対象月から作る。
    for (let i = 0; i < ECS_WEEK_LEAD(PREF_FIRST_DOW); i++) {
      const pad = document.createElement('div');
      pad.className = 'cell empty';
      grid.appendChild(pad);
    }
    // 確定アサインの前泊・後泊の日（2026-11-02 小沼さん「前泊アリの案件なのにカレンダーにはイベントとしか出ない」）。
    // ⚠ その日の〇×は今までどおり付けられる（前泊の日でも昼は動けることがある）＝印を足すだけ。
    // ⚠ 前泊と数える言葉の正本＝App\Support\Lodging（ECS_PRE_STAY_WORDS／ECS_POST_STAY_WORDS）。
    const stayDays = {};
    (window.ECS_PUBLISHED || []).forEach(j => {
      try {
        const lg = String(j.lodging || '');
        const put = (off, kind) => {
          const d = addDays(today, off);
          if (inPrefMonth(d)) (stayDays[d.getDate()] = stayDays[d.getDate()] || []).push(kind + '：' + j.content + ' ' + window.ecsSama(j.client)
            + (kind === '前泊' && j.stayPreMeet ? '（集合 ' + j.stayPreMeet + '）' : ''));
        };
        if (ECS_PRE_STAY_WORDS.some(w => lg.includes(w)))  put(j.off - 1, '前泊');
        if (ECS_POST_STAY_WORDS.some(w => lg.includes(w))) put(j.off + 1, '後泊');
      } catch (e) { console.error('前泊・後泊の印', j && j.id, e); }
    });
    for (let d = 1; d <= PREF_DAYS; d++) {
      const cell = document.createElement('div');
      if (eventDays[d]) paintEvent(cell, d, eventDays[d]);
      else if (entryDays[d]) paintEntry(cell, d, entryDays[d]);
      else paintEditable(cell, d);
      // ⚠ 最初の div（日の数字）は触らない＝dayCellByNum がそこで日を探している。印は後ろに足す。
      if (stayDays[d]) {
        const kinds = Array.from(new Set(stayDays[d].map(s => s.slice(0, 2))));
        const m = document.createElement('span');
        m.className = 'stay-mark';
        m.style.cssText = 'display:block; font-size:10px; font-weight:700; line-height:1.2;';
        m.textContent = kinds.join('・');
        cell.appendChild(m);
        cell.title = (cell.title ? cell.title + '\n' : '') + stayDays[d].join('\n');
      }
      grid.appendChild(cell);
    }
    // 保存済みのコメントを反映
    const _memoEl = document.getElementById('prefMemo');
    if (_memoEl && window.ECS_MY_PREF_MEMO) _memoEl.value = window.ECS_MY_PREF_MEMO;
    function applyCellState(cell) {
      const s = parseInt(cell.dataset.state);
      cell.classList.remove('s-ok','s-ng');
      const label = cell.querySelector('.st');
      if (s === 1) { cell.classList.add('s-ok'); label.textContent = '終日〇'; }
      else if (s === 2) { cell.classList.add('s-ng'); label.textContent = 'NG'; }
      else { label.textContent = ''; }
    }
    // 日番号から該当セルを探す（先頭の空セルは除く）。
    function dayCellByNum(n) {
      let found = null;
      document.querySelectorAll('#calGrid .cell').forEach(cell => {
        if (cell.classList.contains('empty')) return;
        const dv = cell.querySelector('div');
        if (dv && parseInt(dv.textContent, 10) === n) found = cell;
      });
      return found;
    }
    // エントリーのオン/オフを、リロードを待たずカレンダーへ即反映する（★エントリー中）。
    function inPrefMonth(dt) { return dt.getFullYear() === PREF_Y && (dt.getMonth() + 1) === PREF_M; }
    function refreshEntryDay(j, applied) {
      const dt = ECS_caseDate(j.offset);
      if (!inPrefMonth(dt)) return;                 // 表示中の月の日だけ
      const d = dt.getDate();
      const cell = dayCellByNum(d);
      if (!cell || cell.classList.contains('s-event')) return;   // 確定アサイン日は触らない
      if (applied) {
        entryDays[d] = j.content + ' ' + window.ecsSama(j.client);
        paintEntry(cell, d, entryDays[d]);
      } else {
        // 同じ日にまだ別のエントリーが残っていれば★は消さない
        const other = jobs.find(x => x !== j && x.applied
          && (() => { const od = ECS_caseDate(x.offset); return inPrefMonth(od) && od.getDate() === d; })());
        if (other) { entryDays[d] = other.content + ' ' + window.ecsSama(other.client); paintEntry(cell, d, entryDays[d]); }
        else { delete entryDays[d]; paintEditable(cell, d); }
      }
    }

    // ※ 以前ここにあった openAssign()（「モックのためダミーです」のアラート）は撤去した。
    //   確定アサインをタップすると、その場で詳細（持ち物・注意事項など）が開くようになったため
    //   ＝ toggleAssignDetail / assignDetailHtml（この上の確定アサインの描画部分）。

    // 「この内容で希望を提出する」→ その月の希望をDB(shift_preferences)へ保存。
    // タップで変えられるセル（dataset.state を持つ日）だけを集める。イベント/エントリー日は対象外。
    function submitPref() {
      const state = {};
      document.querySelectorAll('#calGrid .cell').forEach(cell => {
        if (cell.dataset.state === undefined) return;
        const day = parseInt((cell.querySelector('div') || {}).textContent, 10);
        if (!day) return;
        const s = parseInt(cell.dataset.state, 10);
        state[PREF_Y + '-' + PREF_M + '-' + day] = (s === 1 ? 'ok' : (s === 2 ? 'ng' : 'maybe'));
      });
      const body = new URLSearchParams();
      body.append('period', window.ECS_PREF_PERIOD || '');
      Object.keys(state).forEach(k => body.append('state[' + k + ']', state[k]));
      const memoEl = document.getElementById('prefMemo');
      if (memoEl) body.append('memo', memoEl.value);
      const msg = document.getElementById('savedMsg');
      fetch('/staff-portal/availability', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      })
      .then(readJson)
      .then(res => {
        if (!msg) return;
        msg.textContent = (res && res.ok) ? '✓ 希望を保存しました' : ('⚠ ' + ((res && res.message) || '保存できませんでした'));
        msg.style.display = 'block';
      })
      .catch(err => { if (msg) { msg.textContent = '⚠ ' + saveErrorMessage(err); msg.style.display = 'block'; } });
    }

    // ===== タブ切り替え =====
    function switchTab(btn) {
      document.querySelectorAll('.s-tabs button').forEach(b => b.classList.remove('active'));
      document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById(btn.dataset.tab).classList.add('active');
      // URLの末尾にタブ名を残す＝月を切り替えて開き直しても同じタブに戻れる（2026-08-21）。
      try { history.replaceState(null, '', '#' + btn.dataset.tab); } catch (e) {}
    }
    // 画面上の案内の「プロフィールへ」：設定タブを開き、生年月日の欄まで送る（2026-12-09）。
    function goBirthField() {
      const btn = document.querySelector('.s-tabs button[data-tab="tab-settings"]');
      if (btn) switchTab(btn);
      const field = document.getElementById('pfBirthField');
      if (field && field.scrollIntoView) field.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return false;   // リンク本来の飛び先（#tab-settings）へは飛ばない＝ここで開いたので十分
    }
    // 開いたとき、URLの末尾（#tab-pref など）で指定されたタブを開く。
    (function openTabFromHash(){
      const h = (location.hash || '').replace('#', '');
      if (!h) return;
      // #birth＝設定タブを開いて生年月日の欄まで送る（2026-12-10 小沼さん「URLを押したら登録の画面に飛ぶ」＝チャットで配るURL）。
      // ⚠ 開いた直後はなめらかスクロールが効かないことがある＝欄が画面の下に隠れる。少し待ってから一気に送る。
      if (h === 'birth') {
        goBirthField();
        setTimeout(function () { const f = document.getElementById('pfBirthField'); if (f) f.scrollIntoView({ block: 'center' }); }, 600);
        return;
      }
      const btn = document.querySelector('.s-tabs button[data-tab="' + CSS.escape(h) + '"]');
      if (btn) switchTab(btn);
    })();

    // ===== 設定タブ：DB保存の共通処理 =====
    // 入力内容を本物のDB（people）へ保存する。localStorage はやめてサーバに送る。
    // onOk … 保存できたあとに呼ぶ処理（省略可）。
    function postSettings(url, body, msgId, onOk) {
      const msg = document.getElementById(msgId);
      fetch(url, {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': window.ECS_CSRF || '',
          'Accept': 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: body.toString()
      })
      .then(r => {
        if (r.ok) return r.json();
        // 入力の不備（422）は、サーバーの日本語の説明をそのまま見せる（2026-12-09）。
        // ⚠ 「保存に失敗しました（422）」だけだと、生年月日の選び間違いなど何を直せばよいか分からない。
        if (r.status === 422) {
          return r.json().then(j => {
            const errs = (j && j.errors) ? Object.values(j.errors) : [];
            const first = (errs.length && errs[0] && errs[0][0]) ? errs[0][0] : ((j && j.message) || '入力内容を確かめてください。');
            return Promise.reject(first);
          }, () => Promise.reject(r.status));
        }
        return Promise.reject(r.status);
      })
      .then(res => {
        if (res && res.ok && typeof onOk === 'function') onOk();
        if (!msg) return;
        msg.textContent = (res && res.ok ? '✓ ' : '⚠ ') + ((res && res.message) || '保存しました');
        msg.style.display = 'block';
        msg.style.color = '';
        // ⚠ 保存できたときだけ3秒で消す。できなかった知らせは残す（2026-12-09 小沼さん「生年月日が開き直すと消える」＝
        //   日を選ばずに保存して断られた知らせが3秒で消え、保存できたと思って開き直していた）。
        if (res && res.ok) setTimeout(() => { msg.style.display = 'none'; }, 3000);
      })
      .catch(err => {
        if (msg) {
          msg.textContent = (typeof err === 'string') ? '⚠ ' + err : '保存に失敗しました（' + err + '）';
          msg.style.display = 'block';
        }
      });
    }

    // ===== 設定タブ：プロフィール（自分の情報） =====
    // 入力欄のID ↔ people 列名の対応
    const PF_MAP = {
      pfHeight:'height', pfShoe:'shoe_size', pfWear:'shirt_size', pfPref:'prefecture', pfStation:'nearest_station',
      pfAppeal:'appeal', pfLike:'liked_contents', pfDislike:'disliked_contents',
      pfStrongPosFree:'strong_positions', pfWeakPosFree:'weak_positions',
      pfOtherLang:'other_languages', pfToolOther:'online_tools_other', pfNote:'profile_note'
    };

    // 複数チェックの欄 ↔ people 列名の対応（選択肢そのものは Blade がサーバーから出している）
    const PF_CHECKS = { pfChallengeList:'challenge_positions', pfToolList:'online_tools' };

    // 入社年月日（年・月・日の3つのプルダウン）を読み書きする。
    // ⚠ 1本の日付に組み立て直すのはサーバー側（NormalizeHireDate）。ここでは3つのまま送る。
    function hireSetFromDate(date) {
      const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(date || ''));
      const y = document.getElementById('pfHireY');
      const mo = document.getElementById('pfHireM');
      const d = document.getElementById('pfHireD');
      if (y) y.value = m ? String(+m[1]) : '';
      if (mo) mo.value = m ? String(+m[2]) : '';
      if (d) d.value = m ? String(+m[3]) : '1';
    }

    // 生年月日（年・月・日の3つのプルダウン）を読み書きする（2026-12-09 小沼さん）。
    // ⚠ 入社年月日と違い、日は空のまま＝必ず本人に選んでもらう。組み立てはサーバー側（NormalizeBirthDate）。
    function birthSetFromDate(date) {
      const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(date || ''));
      const y = document.getElementById('pfBirthY');
      const mo = document.getElementById('pfBirthM');
      const d = document.getElementById('pfBirthD');
      if (y) y.value = m ? String(+m[1]) : '';
      if (mo) mo.value = m ? String(+m[2]) : '';
      if (d) d.value = m ? String(+m[3]) : '';
      if (window.ecsBirthDateRefresh) window.ecsBirthDateRefresh();   // 「○歳」の表示を合わせる
    }

    // 生年月日を入れたら、画面上の「登録をお願いします」の案内を消す（読み込み直さなくても分かるように）。
    function birthHideNoticeIfFilled() {
      const ids = ['pfBirthY', 'pfBirthM', 'pfBirthD'];
      const filled = ids.every(id => { const el = document.getElementById(id); return el && el.value; });
      const box = document.getElementById('birthNotice');
      if (filled && box) box.style.display = 'none';
    }

    // DBに保存済みの本人プロフィールを各欄に入れる
    function loadProfile() {
      const d = window.ECS_MY_PROFILE || {};
      Object.keys(PF_MAP).forEach(id => {
        const el = document.getElementById(id);
        if (el && d[PF_MAP[id]] != null) el.value = d[PF_MAP[id]];
      });
      hireSetFromDate(d.hire_date);
      birthSetFromDate(d.birth_date);
      // チェックボックス（保存済みの値と同じものにチェックを入れる）
      Object.keys(PF_CHECKS).forEach(id => {
        const box = document.getElementById(id);
        if (!box) return;
        const saved = d[PF_CHECKS[id]] || [];
        box.querySelectorAll('input[type="checkbox"]').forEach(cb => {
          cb.checked = saved.indexOf(cb.dataset.val) >= 0;
        });
      });
    }

    // 「生年月日を保存」＝生年月日だけを送る（欄のすぐ下のボタン・2026-12-09 小沼さん）。
    // ⚠ 3つとも選んでいないときは送らずに知らせる（日を選び忘れて保存できなかった、を防ぐ）。
    function saveBirthDate() {
      const vals = ['Y', 'M', 'D'].map(s => (document.getElementById('pfBirth' + s) || {}).value || '');
      const msg = document.getElementById('pfBirthSavedMsg');
      if (vals.some(v => !v)) {
        if (msg) { msg.textContent = '⚠ 年・月・日をすべて選んでから保存してください。'; msg.style.display = 'block'; }
        return;
      }
      const body = new URLSearchParams();
      ['y', 'm', 'd'].forEach((k, i) => body.append('birth_' + k, vals[i]));
      postSettings('/staff-portal/profile', body, 'pfBirthSavedMsg', birthHideNoticeIfFilled);
    }

    // 「この内容で保存する」→ DB（people）へ保存
    function saveProfile() {
      const body = new URLSearchParams();
      Object.keys(PF_MAP).forEach(id => {
        const el = document.getElementById(id);
        if (el) body.append(PF_MAP[id], el.value);
      });
      // 入社年月日は年・月・日の3つで送る（組み立てはサーバー側）。
      ['Y', 'M', 'D'].forEach((s, i) => {
        const el = document.getElementById('pfHire' + s);
        if (el) body.append('hire_' + 'ymd'.charAt(i), el.value);
      });
      // 生年月日も年・月・日の3つで送る（組み立てと確かめはサーバー側）。
      // ⚠ 空のまま送っても、サーバーは入っている生年月日を消さない（BirthDate::apply）。
      ['Y', 'M', 'D'].forEach((s, i) => {
        const el = document.getElementById('pfBirth' + s);
        if (el) body.append('birth_' + 'ymd'.charAt(i), el.value);
      });
      // チェックが入っているものだけ送る。1つも無いときは「空で送った」と伝えるため印を付ける
      // （何も送らないと「欄ごと無かった」ことになり、前の内容が消せなくなる）。
      Object.keys(PF_CHECKS).forEach(id => {
        const box = document.getElementById(id);
        if (!box) return;
        const name = PF_CHECKS[id];
        body.append(name + '_sent', '1');
        box.querySelectorAll('input[type="checkbox"]').forEach(cb => {
          if (cb.checked) body.append(name + '[]', cb.dataset.val);
        });
      });
      postSettings('/staff-portal/profile', body, 'pfSavedMsg', birthHideNoticeIfFilled);
    }

    // ===== 設定タブ：できるポジション・スキル =====
    // 選べるポジションの一覧（label=表示名／note=補足／key=保存用のID）
    // ON/OFFで答えるもの（MCと同じトグル）
    const POSITIONS = [
      { key:'mc',      label:'MC（司会）',       note:'IKUSA MCオーディションに合格した' },
      { key:'op',      label:'OP（音響）',        note:'音響・PA機材の操作ができる' },
      { key:'gunshi',  label:'軍師・サポーター',   note:'チームを束ねて現場を回せる' },
      { key:'kigurumi',label:'着ぐるみOK',       note:'着ぐるみの中に入る役ができる' },
      { key:'stay',    label:'前泊・後泊OK',      note:'宿泊を伴う遠方の現場に対応できる' },
    ];
    // レベルを選ぶもの（プルダウン）。options[0]＝未選択（なし）
    // ⚠ options は画面に直書きしない＝正本は App\Support\ProfileOptions（社員のマイプロフィールと共通）。
    //   ここに書き写すと、片方だけ直して食い違う。
    // ⚠⚠ ここは @verbatim の中なので **Blade の書き方（@json など）は使えない**。
    //   書いてもそのままの文字が出て、JavaScript の文法エラーになり
    //   **この画面が丸ごと動かなくなる**（2026-08-31 に本番でやった）。
    //   サーバーの値は上の window.ECS_… で受け取る。
    const _po = window.ECS_PROFILE_OPTIONS || { driving: [], english: [] };
    const POS_SELECTS = [
      { key:'drive',   label:'車（運転）', note:'運転できる車のサイズ',
        options:_po.driving },
      { key:'english', label:'英語力',     note:'英語での対応レベル',
        options:_po.english },
    ];
    // DBに保存済みの「できるポジション・スキル」を読む（無ければ既定OFF）
    function loadPositions() {
      const d = window.ECS_MY_PROFILE || {};
      return {
        mc: !!d.mcPass, op: !!d.op, gunshi: !!d.gunshi, kigurumi: !!d.kigurumi, stay: !!d.stay,
        drive: d.drive || '（なし）', english: d.english || '（なし）'
      };
    }

    // ポジションのスイッチ一覧を描画
    function renderPositions() {
      const sel = loadPositions();
      const list = document.getElementById('posList');
      list.innerHTML = '';
      POSITIONS.forEach(p => {
        const on = !!sel[p.key];
        const item = document.createElement('label');
        item.className = 'pos-item';
        item.innerHTML = `
          <span class="pos-name">${p.label}<span class="note">${p.note}</span></span>
          <span class="switch">
            <input type="checkbox" data-key="${p.key}" ${on ? 'checked' : ''}>
            <span class="track"></span>
          </span>`;
        list.appendChild(item);
      });
      // レベルを選ぶもの（プルダウン）
      POS_SELECTS.forEach(s => {
        const cur = sel[s.key] != null ? sel[s.key] : s.options[0];
        const item = document.createElement('div');
        item.className = 'pos-item';
        const opts = s.options.map(o => `<option ${o === cur ? 'selected' : ''}>${escAttr(o)}</option>`).join('');
        item.innerHTML = `
          <span class="pos-name">${s.label}<span class="note">${s.note}</span></span>
          <select class="pos-sel" data-key="${s.key}" style="padding:7px 10px;border:1px solid var(--line);border-radius:8px;font-family:inherit;font-size:13px;flex-shrink:0;max-width:62%;">${opts}</select>`;
        list.appendChild(item);
      });
    }

    // 「この内容で保存する」→ DBへ保存（ON項目だけ送る＝未チェックはOFF扱い）
    function savePositions() {
      const body = new URLSearchParams();
      document.querySelectorAll('#posList input[type="checkbox"]').forEach(cb => {
        if (cb.checked) body.append(cb.dataset.key, '1');
      });
      document.querySelectorAll('#posList select[data-key]').forEach(s => {
        body.append(s.dataset.key, s.value);
      });
      postSettings('/staff-portal/skills', body, 'posSavedMsg');
    }
  </script>
  @endverbatim
  <script>
    // ログアウト → 本物のログアウト（POST /logout）。CSRFトークン付きでフォーム送信する。
    function doLogout() {
      if (confirm('ログアウトします。よろしいですか？')) {
        var f = document.createElement('form');
        f.method = 'POST';
        f.action = '/logout';
        var t = document.createElement('input');
        t.type = 'hidden'; t.name = '_token'; t.value = '{{ csrf_token() }}';
        f.appendChild(t);
        document.body.appendChild(f);
        f.submit();
      }
    }

    loadProfile();
    renderPositions();

    // 募集の「この日から」＝既定は今日。ボタンで今日に戻せる。
    function ymd(d){ return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function setJobToday(){ document.getElementById('jobFrom').value = ymd(today); renderJobs(); }
    document.getElementById('jobFrom').value = ymd(today);

    // 初期描画
    renderJobs();
  </script>
@include('partials.error_watch_js')
@include('partials.save_toast')
</body>
</html>
