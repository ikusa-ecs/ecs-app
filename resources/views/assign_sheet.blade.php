@extends('layouts.app')
@section('title', 'アサイン表')
@section('h1', 'アサイン表')
@php $active = 'assign_sheet'; @endphp

@push('head')
<style>
  /* ===== アサイン表（東京アサイン表そっくりの縦カード）専用スタイル ===== */

  /* 上部の操作バー（月切替・絞り込み・検索） */
  .month-step { display: inline-block; padding: 4px 8px; border: 1px solid var(--line); border-radius: 8px; font-size: 12px; color: var(--ink); background: var(--panel); text-decoration: none; white-space: nowrap; }
  .month-step:hover { text-decoration: none; filter: brightness(.97); }
  .month-step.off { opacity: .35; }
  .sheet-controls {
    display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
    background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
    padding: 9px 14px; margin-bottom: 8px;
  }
  .sheet-controls select, .sheet-controls input[type="search"] {
    padding: 7px 10px; border: 1px solid var(--line); border-radius: 8px;
    font-size: 13px; font-family: inherit; background: var(--surface-3); color: var(--ink);
  }
  .sheet-controls .month-sel { font-size: 15px; font-weight: 700; min-width: 130px; }
  .sheet-controls label.chk { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; color: var(--ink); cursor: pointer; }
  .sheet-controls .spacer { flex: 1; }
  .sheet-controls .count { font-size: 12.5px; color: #7a6a58; }

  /* 種別の色の見本（凡例） */
  .sheet-legend { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin: 0 2px 12px; font-size: 11.5px; color: #7a6a58; }
  .sheet-legend .lg { display: inline-flex; align-items: center; gap: 5px; }
  .sheet-legend .sw { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }

  /* 種別ごとの色（日付ヘッダー＆凡例で共通に使う） */
  .t-real   { background: #2f6fb3; }
  .t-long   { background: #244a86; }
  .t-online { background: #1f9d74; }
  .t-basho  { background: #7a52c9; }
  .t-tokyo  { background: #d9822b; }
  .t-tohoku { background: #5f8079; }
  .t-help   { background: #0891b2; }
  .t-taiken { background: #be185d; }
  .t-other  { background: #8a7a66; }

  /* カードを横に並べる帯。高さに上限を付けて“この枠の中で”縦横スクロールさせる。
     こうすると各カードの頭（下の .acard-sticky）を枠の上端に貼り付けられる＝
     下のスタッフ名を見ようと下へスクロールしても、案件名が消えない。 */
  .sheet-scroll { overflow: auto; max-height: calc(100vh - 172px); padding-bottom: 8px; }
  /* align-items:stretch＝全カードの高さを一番背の高いカードにそろえる。
     こうすると背の低いカードも下端まで伸び、下へスクロールしても頭（案件名）が最後まで上に残る。 */
  .sheet-row { display: flex; gap: 8px; align-items: stretch; min-width: min-content; }

  /* 1案件＝縦カード（できるだけ詰める）。
     ※ sticky を効かせるため overflow:hidden は使わない（角丸は頭側で付ける）。 */
  .acard {
    /* ⚠ 2026-09-28、メンバーを「NO／名前／P／巡回／備考」の5列ブロックにしたので幅を広げた
       （202px では5列が入らない）。横に並ぶ案件の数は減るが、現場のアサイン表と同じ形を優先。 */
    flex: 0 0 auto; width: 288px;
    border: 1px solid var(--line); border-radius: 10px; background: var(--surface-3);
    box-shadow: 0 1px 2px rgba(60,45,30,.06);
  }

  /* 頭（日付）＋案件名を1つにまとめ、スクロール枠の上端に貼り付ける（sticky）。 */
  .acard-sticky {
    position: sticky; top: 0; z-index: 3; background: var(--surface-3);
    border-radius: 10px 10px 0 0;
    box-shadow: 0 3px 4px -2px rgba(60,45,30,.12);
  }

  /* カード頭：日付（種別で色が変わる）・NO・種別・充足 */
  .acard-head { padding: 6px 9px; color: #fff; border-radius: 10px 10px 0 0; }
  .acard-head .top { display: flex; align-items: baseline; gap: 6px; }
  .acard-head .no { font-size: 10px; opacity: .8; }
  .acard-head .date { font-size: 16px; font-weight: 800; line-height: 1.15; }
  .acard-head .tlabel { font-size: 10px; font-weight: 700; margin-left: auto; background: rgba(255,255,255,.24); padding: 0 6px; border-radius: 999px; }
  .acard-head .head-tags { display: flex; gap: 4px; flex-wrap: wrap; margin-top: 4px; }
  .htag { font-size: 10px; font-weight: 700; padding: 0 6px; border-radius: 999px; background: rgba(255,255,255,.22); }
  /* 埋まっている（7/7名など）は目立たせない＝ふつうの札と同じ色（2026-12-21 小沼さん「埋まってるものはみどりでめだたなくてもいい」）。足りないものだけ橙で目立つ。 */
  .htag.fill-ok { background: rgba(255,255,255,.22); }
  .htag.fill-short { background: #e0692b; }
  /* 追加案件＝白地に濃いピンクの字（小沼さん 11/27「もっとわかりやすい色に」）。頭の色が何色でも浮く。
     ⚠ 橙＝仮・不足／黄＝ヨミ／緑＝充足／紫＝巻き取り と重ならない色にしてある。 */
  .htag.extra { background: var(--surface-3); color: #be185d; box-shadow: 0 0 0 1.5px #be185d inset; }
  /* 黒テーマでは暗い地に濃いピンクの字が読みにくい（小沼さん 12/2「追加案件が見ずらい」）＝黒のときだけピンクの地に白い字。 */
  html[data-theme="dark"] .htag.extra { background: #be185d; color: #fff; box-shadow: none; }
  .htag.takeover { background: #6d28d9; color: #fff; }
  /* 実施形態の選び直し（2026-12-09）。見た目は今までの印のまま、押すと一覧が開く。 */
  .htag.fmt-sel { border: 0; color: inherit; font-family: inherit; line-height: 1.6; cursor: pointer; -webkit-appearance: none; appearance: none; }
  .htag.fmt-sel option { color: #222; background: #fff; }
  /* 確度の選び直し（2026-12-25）。確定はふつうの札、確定以外は今までどおり黄色。幅は選んだ文字に合わせる。 */
  .htag.yomi-sel { field-sizing: content; }
  .htag.yomi { background: #fde68a; color: #7a4a00; }
  /* 前泊・後泊あり＝赤地に白い字（未入力の札と同じ色・2026-12-21 小沼さん）。見落とすと宿が無い。 */
  .htag.lodging { background: #dc2626; color: #fff; }
  .htag.dtype { background: rgba(0,0,0,.30); }

  /* 項目行：ラベル＋値（詰める） */
  .arow { display: flex; gap: 5px; padding: 1px 9px; font-size: 11.5px; line-height: 1.32; }
  .arow .lbl { flex: 0 0 52px; color: #a89680; font-size: 10.5px; padding-top: 1px; }
  .arow .val { flex: 1; color: var(--ink); word-break: break-word; min-width: 0; }
  .arow.hl { padding-top: 3px; }
  .arow.hl .val { font-weight: 700; }
  .arow.first { padding-top: 5px; }
  .arow a.val { color: #2f6fb3; text-decoration: underline; }

  .chips { display: flex; gap: 4px; flex-wrap: wrap; padding: 3px 9px 1px; }
  .chip-ck { display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; padding: 1px 6px;
    border-radius: 5px; border: 1px solid var(--line); color: #b0a595; cursor: pointer; user-select: none; }
  .chip-ck input { margin: 0; width: 12px; height: 12px; cursor: pointer; }
  /* チェックが入ったら緑に塗る＝色で「終わった」と分かる（2026-12-15）。 */
  .chip-ck.on { background: #2e9e6b; border-color: #2e9e6b; color: #fff; }

  /* メンバー表 */
  /* ▼ メンバーのブロック（2026-09-28 baba要望）＝現場のアサイン表と同じ
     「NO／名前／P／巡回／備考」の5列。行数は小型・中型＝15／大型＝30で固定し、
     空いている行も枠として出す（あと何人入るのかが一目で分かる）。
     ⚠ 行数の正本はサーバー側の 'blockRows'（画面に 15/30 と書かない）。 */
  .mblk { display: flex; font-size: 10.5px; line-height: 1.35; }
  .mblk > span { padding: 1px 3px; border-right: 1px solid #f2ece3; min-width: 0; overflow-wrap: anywhere; }
  .mblk > span:last-child { border-right: 0; }
  .mblk .c-no { flex: 0 0 20px; text-align: right; color: #b3a696; }
  .mblk .c-nm { flex: 1 1 78px; }
  .mblk .c-p  { flex: 0 0 40px; }
  .mblk .c-jn { flex: 0 0 54px; }
  .mblk .c-rm { flex: 1 1 74px; }
  /* 巡回の合計の行（2026-12-07）。スプシと同じくメンバー欄の一番下。 */
  .mblk.patrol-sum { border-top: 2px solid var(--line); background: #faf7f2; font-weight: 700; color: var(--ink); }
  .mblk.patrol-sum .ps-rest.under { color: #c0392b; }
  .mblk.patrol-sum .ps-rest.ok { color: #2e7d32; }
  html[data-theme="dark"] .mblk.patrol-sum { background: var(--panel); }
  .mblk-head { font-weight: 800; color: #a89680; font-size: 9.5px; background: #faf7f2;
    border-top: 2px solid var(--line); border-bottom: 1px solid var(--line); }
  /* ⚠ .mrow の既定（padding・font-size・align-items）を上書きする。
     クラス2つぶんの強さが要るので .mrow.mblk と書く（.mblk だけだと .mrow に負ける）。 */
  .mrow.mblk { padding: 0; font-size: 10.5px; align-items: stretch;
    border-top: 1px solid #f7f3ec; }
  .mblk .c-nm { color: var(--ink); }
  /* 移動・音響のチェック選択（2026-11-09）。その場で下に開く＝横スクロールの枠に切られないように。 */
  .pick-pop { display: block; width: 100%; }
  .pick-pop > summary { list-style: none; cursor: pointer; font-size: 12px; padding: 3px 8px; border: 1px solid var(--line); border-radius: 6px; background: var(--panel); color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .pick-pop > summary::-webkit-details-marker { display: none; }
  .pick-pop[open] > summary { border-color: var(--brand); }
  .pick-pop .pick-list { display: block; margin-top: 4px; max-height: 200px; overflow: auto; padding: 6px 8px; background: var(--panel); border: 1px solid var(--line); border-radius: 8px; }
  .pick-pop .pick-list label { display: flex; align-items: center; gap: 6px; font-size: 12px; padding: 2px 0; cursor: pointer; white-space: nowrap; }
  .pick-pop .pick-list input { margin: 0; }
  /* 人の名前で探したときの印。⚠ 黄色は「人数が足りない」の色なので使わない（2026-11-09 小沼さん）。 */
  .mblk .c-nm .m-nm-read.nm-hit { background: rgba(56, 189, 248, .35); outline: 2px solid #0ea5e9; border-radius: 3px; font-weight: 700; }
  .mblk .c-nm .emp { font-size: 9px; color: #b8875a; margin-left: 2px; }
  /* 本人メモの印＝紫の地に白い文字（絵文字の吹き出しは白い背景で見えにくい・2026-11-25 小沼さん）。 */
  .mblk .c-nm .m-enote { display: inline-block; font-size: 9px; font-weight: 700; margin-left: 2px; padding: 0 3px; border-radius: 5px; background: #7c3aed; color: #fff; line-height: 1.4; cursor: help; }
  /* 社員の名前は部署の色（2026-10-19 baba）。イベプラ＝オレンジ／セールス＝紺／クリエイティブ＝黄緑。
     その他・未設定・スタッフは色なし。部署の見分けの正本＝App\Support\Departments::code。 */
  .mblk .c-nm .nm-dep.dep-plan,
  .mblk .c-nm .nm-dep.dep-sales,
  .mblk .c-nm .nm-dep.dep-creative { font-weight: 700; }
  .mblk .c-nm .nm-dep.dep-plan     { color: #c2410c; }
  .mblk .c-nm .nm-dep.dep-sales    { color: #1e3a8a; }
  .mblk .c-nm .nm-dep.dep-creative { color: #4d7c0f; }
  html[data-theme="dark"] .mblk .c-nm .nm-dep.dep-plan     { color: #fb923c; }
  html[data-theme="dark"] .mblk .c-nm .nm-dep.dep-sales    { color: #93a5f5; }
  html[data-theme="dark"] .mblk .c-nm .nm-dep.dep-creative { color: #a3e635; }
  /* 空いている行＝うっすら。うるさくならないように罫線だけ見せる。 */
  .mrow.mblk.vacant { background: #fdfcfa; min-height: 15px; }
  .mrow.mblk.vacant .c-no { color: #d8cfc2; }
  /* 派遣は人数ぶんのNO（例：3〜12）を2段で小さく（2026-09-29） */
  .mblk .c-no .no-range { display: block; font-size: 8.5px; line-height: 1.1; white-space: nowrap; }
  /* 派遣の行（ブロックの中・2026-09-28 baba指定）。状況の色は .ecs-dsp-st が正本。 */
  .mrow.mblk.dsp .c-nm { color: var(--accent2-ink); font-weight: 700; }
  .mrow.mblk.dsp.off { opacity: .55; text-decoration: line-through; }
  /* まだ人が決まっていない枠（2026-09-28）。書いてあるものは薄い青で「予定」だと分かるようにする。 */
  .mrow.mblk.slot:not(.vacant) { background: #f7fbff; }
  .mrow.mblk.slot .pos-badge.slot-pos { background: #e3edf8; color: #4a6484; }
  /* 必要ポジションの自動の空き枠（2026-11-11）。「空き」の札で、手で作った枠と見分ける。 */
  .auto-mark { font-size: 9.5px; font-weight: 800; padding: 0 4px; border-radius: 4px; background: #e3edf8; color: #4a6484; }
  .acard.editing .mrow.mblk.auto-slot .auto-mark { display: none; }
  /* 運営人数までの行で、まだ名前が入っていない＝黄色（2026-09-28 baba要望）。判定は partials/sheet_slot_row。 */
  .mrow.mblk.slot.need-empty .c-nm { background: #fff1b8; }
  html[data-theme="dark"] .mrow.mblk.slot.need-empty .c-nm { background: var(--warn-soft); }
  .slot-mark { font-size: 9.5px; font-weight: 800; padding: 0 5px; border-radius: 4px;
    background: var(--warn-soft); color: #b45309; }
  /* 編集モードでないときは入力欄を出さない（他の行と同じ）。 */
  .mrow.mblk .m-addname { display: none; width: 100%; font-size: 10px; padding: 1px 2px;
    border: 1px solid var(--line); border-radius: 5px; background: var(--surface-3); font-family: inherit; }
  .acard.editing .mrow.mblk .m-addname { display: block; }
  .mrow.mblk .m-slotdel { display: none; font-size: 9.5px; padding: 0 4px; margin-bottom: 2px; border: 1px solid #f0b9b9; border-radius: 5px; background: var(--surface-3); color: var(--danger); cursor: pointer; }
  .acard.editing .mrow.mblk .m-slotdel { display: inline-block; }
  /* 名前の入れ替え・外す（2026-10-05）。編集モードだけ、名前の表示を選ぶ欄に差し替える。 */
  .mrow.mblk .m-swapname { display: none; width: 100%; }   /* 2026-11-11：中は候補つきの入力欄（.m-swapin）＋✕ */
  .acard.editing .mrow.mblk .m-swapname { display: flex; gap: 2px; align-items: center; }
  /* 入れ替えの名前の入力（候補つき）と「✕ 外す」（2026-11-11） */
  .mrow.mblk .m-swapin { flex: 1; min-width: 0; font-size: 10px; padding: 1px 2px; border: 1px solid var(--line); border-radius: 5px; background: var(--surface-3); font-family: inherit; }
  .mrow.mblk .m-out { font-size: 10px; padding: 0 4px; border: 1px solid #f0b9b9; border-radius: 5px; background: var(--surface-3); color: var(--danger); cursor: pointer; line-height: 1.4; }
  html[data-theme="dark"] .mrow.mblk .m-swapin { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  .acard.editing .mrow.mblk .m-swappable .m-nm-read { display: none; }
  .mblk-foot { display: none; padding: 3px 6px; border-bottom: 1px solid var(--line); }
  .acard.editing .mblk-foot { display: block; }
  .dslot-btn { font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 5px;
    border: 1px solid var(--warn-line); background: var(--warn-soft); color: #b45309; cursor: pointer;
    font-family: inherit; }
  /* D枠（2026-11-30）。✎編集 を押さなくても名前を選べる。「D未定」は赤い札（日別ボードの「空き D」と同じ色の考え方）。 */
  .mrow.mblk.slot.d-slot .d-pick { display: flex; gap: 3px; align-items: center; width: 100%; }
  .mrow.mblk.slot.d-slot .d-pick .m-addname { display: block; flex: 1; min-width: 0; }
  .mrow.mblk.slot.d-slot .d-pick .dslot-btn { flex: none; padding: 1px 6px; }
  html[data-theme="dark"] .mrow.mblk.slot.d-slot .d-pick .m-addname { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  /* 黒ベース：メンバーの行（.mblk・9月末〜11月に足した形）。白地の直書きが残っていた（2026-12-02 全画面チェックで発覚） */
  html[data-theme="dark"] .mblk > span { border-right-color: var(--line); }
  html[data-theme="dark"] .mblk .c-no { color: var(--muted); }
  html[data-theme="dark"] .mblk-head { background: var(--surface-2); color: var(--muted); }
  html[data-theme="dark"] .mrow.mblk { border-top-color: var(--line); }
  html[data-theme="dark"] .mrow.mblk.vacant { background: var(--panel); }
  html[data-theme="dark"] .mrow.mblk.vacant .c-no { color: var(--muted-dim); }
  html[data-theme="dark"] .mrow.mblk.slot:not(.vacant) { background: var(--surface-2); }
  html[data-theme="dark"] .mrow.mblk.slot .pos-badge.slot-pos,
  html[data-theme="dark"] .auto-mark { background: var(--info-soft); color: var(--info-ink); }
  html[data-theme="dark"] .mrow.mblk .m-slotdel,
  html[data-theme="dark"] .mrow.mblk .m-out { background: var(--surface-2); border-color: var(--danger-line); }
  html[data-theme="dark"] .dslot-btn { color: var(--warn-ink); }
  html[data-theme="dark"] .d-undecided { background: var(--danger-soft); color: var(--danger-ink); }
  html[data-theme="dark"] .unfilled { background: var(--chip-bg); color: var(--muted); }
  html[data-theme="dark"] .unfilled.req { color: var(--danger-ink); }
  html[data-theme="dark"] .unfilled.later { color: var(--warn-ink); }
  .d-undecided { font-size: 9.5px; font-weight: 800; padding: 0 5px; border-radius: 4px; background: #fde2e2; color: var(--danger); }
  .acard-members { margin-top: 4px; }
  .acard-members .mhead { display: flex; font-size: 10px; font-weight: 800; color: #a89680;
    background: #f6f1ea; padding: 3px 9px; }
  .acard-members .mhead .p { flex: 0 0 46px; }
  .mrow { display: flex; align-items: center; padding: 2px 9px; font-size: 11.5px; border-top: 1px solid #f2ece3; }
  .mrow .p { flex: 0 0 46px; }
  .mrow .pos-badge { font-size: 10px; font-weight: 800; padding: 0 6px; border-radius: 5px; background: #eef2f7; color: #4a6484; }
  .mrow .pos-badge.d { background: #f3e9ff; color: #6b3fc0; }
  .mrow .pos-badge.none { background: #f1ece4; color: #bcae9c; }
  .mrow .nm { flex: 1; color: var(--ink); }
  .mrow .nm .emp { font-size: 9.5px; color: #b8875a; margin-left: 3px; }
  .mrow .st { font-size: 9.5px; font-weight: 700; padding: 0 5px; border-radius: 999px; }
  .mrow .st.kari { background: #fff3e0; color: #d9822b; }
  /* 押せる「仮」（押すと確定）。押せると分かるように指の形と下線。 */
  .mrow .st.kari-btn { cursor: pointer; text-decoration: underline dotted; }
  .mrow .st.kari-btn:hover { filter: brightness(.93); outline: 1px solid currentColor; }
  .mrow .mempty { color: #c9bdae; font-size: 11px; padding: 6px 9px; }
  /* メンバー行の担当/巡回（読み取り表示） */
  .mrow .m-tag { font-size: 9.5px; color: #8a7a66; margin-left: 4px; white-space: nowrap; }

  /* ▼ 編集モード（カードに .editing が付くと入力欄を出す。日別ボードと同じ「選ぶと保存」） */
  .mhead .m-edit-btn,
  .mblk-head .m-edit-btn { margin-left: auto; font-size: 9.5px; font-weight: 700; color: #2f6fb3;
    cursor: pointer; background: #eaf1f8; border-radius: 5px; padding: 0 6px; border-right: 0; }
  .acard.editing .mhead .m-edit-btn,
  .acard.editing .mblk-head .m-edit-btn { background: #2f6fb3; color: #fff; }
  /* 編集モードの入力欄は、列の幅いっぱいに縦積みする（列が細いので横には並ばない）。 */
  .acard.editing .mblk .m-role,
  .acard.editing .mblk .m-note,
  .acard.editing .mblk .m-patrol,
  .acard.editing .mblk .m-remark { width: 100%; max-width: 100%; margin-left: 0; display: block; }
  .acard.editing .mblk .m-patrol { margin-top: 2px; }
  .mrow .m-edit { display: none; }
  .acard.editing .mrow .m-edit { display: inline-flex; }
  .acard.editing .mrow .pos-badge,
  .acard.editing .mrow .m-kenin,
  .acard.editing .mrow .m-tag { display: none; }
  /* 自動の空き枠（MC・FCなどの仮うめ）は選ぶ欄が無いので、✎編集でもポジションの札を残す（2026-12-10 小沼さん「表示されていない」）。 */
  .acard.editing .mrow.auto-slot .pos-badge.slot-pos { display: inline-block; }
  /* 兼任（サブ役割）のバッジ。役割バッジの下に小さく（2026-12-10）。 */
  .mrow .m-kenin { display: block; font-size: 9px; font-weight: 700; color: #6b4fa0; line-height: 1.3; white-space: nowrap; }
  .mrow .m-role2 { font-size: 10px; padding: 1px 2px; border: 1px solid var(--line); border-radius: 5px;
    background: var(--surface-3); max-width: 46px; font-family: inherit; margin-top: 2px; }
  .acard.editing .mblk .m-role2 { width: 100%; max-width: 100%; display: block; }
  /* ✎編集中はP列を広げる（2026-12-10 小沼さん「矢印かぶってて見えない」＝40pxだと「FC」「MC」が▼に隠れた）。
     見出しの列も同じ幅になる（どちらも .c-p）。中のプルダウンは右の余白を詰めて、文字と▼を並べる。 */
  .acard.editing .mblk .c-p { flex-basis: 58px; }
  .acard.editing .mblk .c-p select { padding: 1px 0 1px 2px; font-size: 10.5px; }
  /* 空き枠の「派遣」の印を選ぶ欄（2026-12-10）。名前の欄の下に、目立たない小さな文字で（小沼さん「そんなに主張されたらじゃま」）。
     枠のない薄い文字にして、マウスを乗せたときだけ枠を出す。 */
  .mrow .m-mark { font-size: 9px; padding: 0 1px; border: 1px solid transparent; border-radius: 4px;
    background: transparent; color: var(--muted, #9aa3ad); font-family: inherit; margin-top: 1px; opacity: .7; cursor: pointer; }
  .mrow .m-mark:hover, .mrow .m-mark:focus { border-color: var(--line); opacity: 1; }
  .mrow .m-role { font-size: 10px; padding: 1px 2px; border: 1px solid var(--line); border-radius: 5px;
    background: var(--surface-3); max-width: 46px; font-family: inherit; }
  .mrow .m-note { width: 70px; font-size: 10px; padding: 1px 4px; border: 1px solid var(--line);
    border-radius: 5px; font-family: inherit; margin-left: 4px; }
  .mrow .m-patrol { width: 34px; font-size: 10px; padding: 1px 3px; border: 1px solid var(--line);
    border-radius: 5px; font-family: inherit; margin-left: 3px; }
  /* メンバーごとの備考（一言・自由記述）。保存先は assignments.remark＝他のアサイン画面の「備考（一言）」と同じもの。
     名前の下に1行使う（役割・担当・巡回の横に入れるとカードからはみ出すため）。 */
  /* ⚠ 字は濃く・少し大きく（小沼さん 11/27「備考に書いた『確認中』が色が薄くてわかりづらい」）。
     色で目立たせない（橙＝仮・黄＝人数不足・赤＝注意 の意味を変えないため）。左の線と太字で区別する。 */
  .mrow .m-remark-tag { display: block; font-size: 11px; font-weight: 700; color: var(--ink); line-height: 1.45;
    margin-top: 2px; padding-left: 5px; border-left: 3px solid #9ca3af; overflow-wrap: anywhere; }
  .acard.editing .mrow .m-remark-tag { display: none; }
  /* 1行に2つの値を並べる行の、値の前の小さな見出し（規模／営業・物品／ケータ）。 */
  .arow .sub-lbl { display: inline-block; font-size: 9px; font-weight: 700; color: var(--muted);
    border: 1px solid currentColor; border-radius: 3px; padding: 0 3px; margin-right: 3px; line-height: 1.4; vertical-align: 1px; }
  .mrow .m-remark { width: 100%; margin-top: 3px; font-size: 10px; padding: 1px 4px;
    border: 1px solid var(--line); border-radius: 5px; font-family: inherit; }
  .acard.editing .mrow .m-remark { display: block; }

  /* ▼ 案件項目（時間・人数・備考）の編集。編集モードで読み取り表示を入力欄に差し替える。 */
  .pe-edit { display: none; }
  .acard.editing .pe-read { display: none; }
  .acard.editing .pe-edit { display: flex; align-items: center; gap: 3px; flex-wrap: wrap; }
  /* 値を押すと、その行だけ入力欄になる（2026-12-25 馬場さん「情報を押したら、そこを更新できるように」）。JS＝ecsSheetOneOpen。 */
  .pe-row.one .pe-read, .pe-row.one .note-more { display: none !important; }
  .pe-row.one .pe-edit { display: flex; align-items: center; gap: 3px; flex-wrap: wrap; }
  .acard[data-can="1"] .pe-row .pe-read { cursor: pointer; }
  /* メンバー・空き行の「P・巡回・備考」も、押したマスだけ入力欄になる（2026-12-25 小沼さん）。名前は今までどおりダブルクリック。 */
  .mrow.mblk > .one .m-edit { display: block; width: 100%; max-width: 100%; margin-left: 0; }
  .mrow.mblk > .one .m-patrol { margin-top: 2px; }
  .mrow.mblk > .one .pos-badge, .mrow.mblk > .one .m-kenin,
  .mrow.mblk > .one .m-tag, .mrow.mblk > .one .m-remark-tag { display: none; }
  .mrow.mblk > .c-p.one { flex-basis: 58px; }
  .acard[data-can="1"]:not(.editing) .mrow.mblk > :is(.c-p, .c-jn, .c-rm):not(.one):has(.m-edit) { cursor: pointer; }
  .acard[data-can="1"]:not(.editing) .mrow.mblk > :is(.c-p, .c-jn, .c-rm):not(.one):has(.m-edit):hover { outline: 1px dashed #2f6fb3; outline-offset: -1px; }
  .acard[data-can="1"] .pe-row .pe-read:hover { outline: 1px dashed #2f6fb3; outline-offset: 1px; border-radius: 3px; }
  /* ⚠ 2026-09-28、空の項目も**常に出す**ようにした（baba要望「空欄も未入力で表示してほしい」）。
     以前は .pe-empty を隠していたので、埋め忘れに気づけなかった。
     代わりに「未入力」の札を出す。色の意味は案件登録と同じ＝赤＝必須／黄＝後で必要／灰＝任意。
     色分けの正本＝App\Support\ProjectRequiredFields（画面に項目名を書き並べない）。 */
  .unfilled { font-size: 10px; font-weight: 700; padding: 0 5px; border-radius: 4px;
    background: #f1ece4; color: #b3a696; }
  .unfilled.req   { background: var(--danger-soft); color: #b91c1c; }
  .unfilled.later { background: var(--warn-soft);   color: #b45309; }
  /* 必須が空の行は、ラベルのほうにも色を付ける（列が長いので札だけだと埋もれる）。 */
  .arow.miss-req   .lbl { color: #b91c1c; font-weight: 700; }
  .arow.miss-later .lbl { color: #b45309; font-weight: 700; }
  /* アサインに要る項目（案件名・時間・会場住所・集合形式・移動・音響）が空＝濃い赤のベタ塗り
     （小沼さん 11/27「未記入の場合はもっと目立つ色に」）。うすい赤・黄より強い。 */
  .unfilled.strong { background: #dc2626; color: #fff; }
  .arow.miss-strong .lbl { color: #dc2626; font-weight: 800; }
  /* 案件の備考は長くなることがあるので、枠の中でスクロールさせる（カードが伸びない）。 */
  .arow.note-row .val.pe-read { max-height: 68px; overflow-y: auto; white-space: pre-wrap; }
  /* 長い備考は「▼開く」で全部見せる（小沼さん 11/27「備考が長い時開けられるように」）。
     ボタンは枠におさまらないときだけ出す（JS の ecsSheetNoteMoreInit が .on を付ける）。 */
  .arow.note-row .val.pe-read.open { max-height: none; overflow-y: visible; }
  .arow.note-row .note-more { display: none; margin-top: 2px; padding: 0 2px; font-size: 9px; font-weight: 700; line-height: 1.5;
    color: #2f6fb3; background: transparent; border: 1px solid currentColor; border-radius: 3px; cursor: pointer; white-space: nowrap; }
  .arow.note-row .note-more.on { display: inline-block; }
  .acard.editing .arow.note-row .note-more { display: none; }
  .pe-in { font-size: 10.5px; padding: 1px 4px; border: 1px solid var(--line); border-radius: 5px;
    background: var(--surface-3); font-family: inherit; width: 52px; color: var(--ink); }
  .pe-in.num { width: 42px; }
  .pe-in.wide { width: 100%; }
  .pe-sep { color: #a89680; font-size: 10px; }

  .sheet-empty { padding: 40px; text-align: center; color: #a08a73; }

  /* =========================================================================
     スマホ表示（画面の横幅が720px以下のときだけ効く）。PCの見た目は一切変えない。
     方針：カードの帯は「横スクロールでOK」（baba要望）なので横並びのまま残す。
     直すのはその周り＝操作バーと凡例を画面幅に収め、
     「横に伸びてよいのはカードの帯の中だけ」という状態にする。
     ========================================================================= */
  @media (max-width: 720px) {

    /* 操作バーは横1列に並べると375pxの画面からはみ出すので、上から順に積む。 */
    .sheet-controls { gap: 8px; padding: 10px 11px; }

    /* 月切替の選択欄は <form> で包まれている。中身だけ広げても包みが縮んだままなので、
       まず包みの form を1行いっぱいに広げる。 */
    .sheet-controls form { flex: 1 1 100%; }

    /* 月切替は固定130pxだと右に中途半端な余りが出るだけなので幅いっぱいに。
       文字を16pxにするのは、これより小さいとiPhoneが選んだ瞬間に画面を勝手に拡大するため。 */
    .sheet-controls .month-sel { width: 100%; min-width: 0; font-size: 16px; padding: 10px 11px; }

    /* 絞り込み欄はHTML側に min-width:190px が直接書いてあり、ふつうの指定では上書きできない。
       そこで !important で打ち消してから、1行いっぱいに広げる。 */
    .sheet-controls input[type="search"] {
      flex: 1 1 100%;
      width: 100%;
      min-width: 0 !important;
      font-size: 16px;
      padding: 10px 11px;
    }

    /* 「count を右端に寄せる」ためだけの隙間要素。縦積みでは1行まるごと無駄になるので消す。 */
    .sheet-controls .spacer { display: none; }

    /* チェックと件数は、消した隙間の代わりに左右へ振り分けて1行に収める。 */
    .sheet-controls label.chk { flex: 1 1 auto; }
    .sheet-controls .count { margin-left: auto; }

    /* 色の凡例は9個あって縦に伸びすぎるので、文字と隙間を少し詰める。 */
    .sheet-legend { gap: 6px 10px; margin-bottom: 8px; font-size: 11px; }

    /* カードの帯。ここだけ指で横になぞって見る（＝ページ全体は横に広がらない）。
       高さの引き算(100vh-172px)はPCの操作バーが1行前提の数字で、
       スマホでは操作バーが数行になるぶん枠が画面の下からはみ出す。
       そこで画面の高さに対する割合で決め直す。 */
    .sheet-scroll {
      max-height: 72vh;
      -webkit-overflow-scrolling: touch;   /* iPhoneで指を離しても滑って動く（ぬるっとしたスクロール） */
      overscroll-behavior: contain;        /* 端まで来たときにページごと動いてしまうのを防ぐ */
    }

    /* 202pxのままだと375pxの画面に1枚しか入らない。170pxなら2枚見えて隣の日と見比べられる。 */
    .acard { width: 170px; }

    /* カードが狭くなるぶん、左の項目名の欄も詰めて、右の中身に使える幅を確保する。 */
    .arow .lbl { flex: 0 0 46px; }

    /* 編集ボタンは指で押すには小さすぎるので、押せる大きさにする。 */
    .mhead .m-edit-btn { padding: 4px 10px; font-size: 11px; }
    .chips .chip-ck { padding: 4px 10px; }   /* 指で押せる大きさ */

    /* ▼ 編集モードの入力欄。10px前後のままだとタップのたびにiPhoneが画面を拡大してしまうので16pxにする。
       そのぶん横幅を取るので、案件項目は1行に1つずつ縦に積む。 */
    .acard.editing .pe-in,
    .pe-row.one .pe-in,
    .mrow.mblk > .one .m-edit,
    .acard.editing .m-role,
    .acard.editing .m-role2,
    .acard.editing .m-note,
    .acard.editing .m-remark,
    .acard.editing .m-swapin,
    .acard.editing .m-patrol { font-size: 16px; padding: 4px 6px; }
    /* 備考のマスは20pxほどしか無く打てない＝開いている間だけ、1段下にカードの幅いっぱいで出す（2026-12-25）。 */
    .mrow.mblk:has(> .c-rm.one) { flex-wrap: wrap; }
    .mrow.mblk > .c-rm.one { flex: 1 0 100%; }
    .acard.editing .pe-in, .pe-row.one .pe-in { width: 100%; }
    .acard.editing .pe-in.num, .pe-row.one .pe-in.num { width: 72px; }

    /* メンバー行は、役割・担当・巡回の幅をカード170pxに収まる値へ決め打ちする。
       割合(100%)にすると入れ物からはみ出してカードの外に飛び出すため。
       役割の欄は編集中だけ広がってよいので、左の固定46pxもここで解く。 */
    .acard.editing .mrow .p { flex: 0 0 auto; }
    .acard.editing .m-role { max-width: none; width: 60px; }
    .acard.editing .m-note { width: 84px; }
    .acard.editing .m-patrol { width: 52px; margin-left: 0; margin-top: 3px; }

    /* 案件が無いときの案内。40pxの余白は狭い画面では大きすぎる。 */
    .sheet-empty { padding: 24px 12px; font-size: 13px; }
  }

  /* =========================================================================
     黒ベース（ダークモード）用の色の上書き。
     カードの面が白・項目名が茶色のままだと黒地で読めないので、
     共通の変数（--panel / --ink / --muted / --line）に読み替える。
     日付ヘッダーの種別の色（青・緑・紫など）は意味を持つのでそのまま残す。
     ========================================================================= */
  html[data-theme="dark"] .sheet-controls select,
  html[data-theme="dark"] .sheet-controls input[type="search"] { background: var(--surface-2); border-color: var(--field-line); }
  html[data-theme="dark"] .sheet-controls .count,
  html[data-theme="dark"] .sheet-legend { color: var(--muted); }

  /* カードの面 */
  html[data-theme="dark"] .acard { background: var(--panel); }
  html[data-theme="dark"] .acard-sticky { background: var(--panel); }
  html[data-theme="dark"] .arow .lbl { color: var(--muted); }
  html[data-theme="dark"] .arow a.val { color: var(--info-ink); }
  html[data-theme="dark"] .chip-ck { color: var(--muted); }
  html[data-theme="dark"] .chip-ck.on { background: var(--ok-soft); border-color: var(--ok-line); color: var(--ok-ink); }

  /* メンバー表 */
  html[data-theme="dark"] .acard-members .mhead { background: var(--surface-2); color: var(--muted); }
  html[data-theme="dark"] .mrow { border-top-color: var(--line); }
  html[data-theme="dark"] .mrow .pos-badge { background: var(--info-soft); color: var(--info-ink); }
  html[data-theme="dark"] .mrow .pos-badge.d { background: var(--accent2-soft); color: #b8a6f5; }
  html[data-theme="dark"] .mrow .pos-badge.none { background: var(--chip-bg); color: var(--muted-dim); }
  html[data-theme="dark"] .mrow .nm .emp { color: var(--brand-dark); }
  html[data-theme="dark"] .mrow .st.kari { background: var(--warn-soft); color: var(--warn-ink); }
  html[data-theme="dark"] .mrow .mempty,
  html[data-theme="dark"] .mrow .m-tag { color: var(--muted); }
  html[data-theme="dark"] .mrow .m-remark-tag { color: var(--ink); }

  /* 編集モードの入力欄 */
  html[data-theme="dark"] .mhead .m-edit-btn { background: var(--info-soft); color: var(--info-ink); }
  html[data-theme="dark"] .mrow .m-role,
  html[data-theme="dark"] .mrow .m-note,
  html[data-theme="dark"] .mrow .m-patrol,
  html[data-theme="dark"] .mrow .m-remark,
  html[data-theme="dark"] .mrow .m-swapname,
  html[data-theme="dark"] .pe-in { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  html[data-theme="dark"] .pe-sep { color: var(--muted); }

  html[data-theme="dark"] .sheet-empty { color: var(--muted); }

  /* 未入力の札まわり（黒のときだけ）。濃い赤・赤・黄の文字が、黒地では暗くて読めなかった。
     いつもの色・会社カラーは変えない。 */
  html[data-theme="dark"] .unfilled.strong { background: #dc2626; color: #fff; }
  html[data-theme="dark"] .unfilled.req { background: var(--danger-soft); }
  html[data-theme="dark"] .unfilled.later { background: var(--warn-soft); }
  html[data-theme="dark"] .arow.miss-req .lbl,
  html[data-theme="dark"] .arow.miss-strong .lbl { color: var(--danger-ink); }
  html[data-theme="dark"] .arow.miss-later .lbl { color: var(--warn-ink); }
  html[data-theme="dark"] .arow.note-row .note-more { color: var(--info-ink); }
  html[data-theme="dark"] .slot-mark { color: var(--warn-ink); }

  /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
     白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
     ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
     ⚠ 既定（ベージュ）の見た目は変えない。 */

  /* 操作バー・凡例の薄い茶文字 */
  html[data-theme="orange"] .sheet-controls .count,
  html[data-theme="orange"] .sheet-legend { color: #4b5563; }

  /* 種別の色。東京の橙は「仮」に譲って落ち着いた青灰にする（日付ヘッダーは面積が広い＝
     ここが橙だと画面がオレンジだらけになり、仮バッジが埋もれる）。その他の茶はグレーへ。 */
  html[data-theme="orange"] .t-tokyo { background: #4a6484; }
  html[data-theme="orange"] .t-other { background: #6b7280; }

  /* 足りないタグは赤。橙の帯の上に橙を置くと読めないため。 */
  html[data-theme="orange"] .htag.fill-short { background: #b91c1c; color: #fff; }

  /* カードの影の茶色みを抜く */
  html[data-theme="orange"] .acard { box-shadow: 0 1px 2px rgba(16,24,40,.06); }
  html[data-theme="orange"] .acard-sticky { box-shadow: 0 3px 4px -2px rgba(16,24,40,.12); }

  /* 小さなラベル・薄い文字 */
  html[data-theme="orange"] .arow .lbl,
  html[data-theme="orange"] .pe-sep { color: #4b5563; }
  /* ⚠ :not(.on) を付ける＝チェック済み（緑）の色を消さないため */
  html[data-theme="orange"] .chip-ck:not(.on) { color: #6b7280; }
  html[data-theme="orange"] .sheet-empty { color: #6b7280; }

  /* メンバー表 */
  html[data-theme="orange"] .acard-members .mhead { background: #f3f4f6; color: #4b5563; }
  html[data-theme="orange"] .mrow { border-top-color: #e5e7eb; }
  html[data-theme="orange"] .mrow .pos-badge.none { background: #f3f4f6; color: #6b7280; }
  /* 社員の印は青（他の画面と同じ「社員＝青」にそろえる） */
  html[data-theme="orange"] .mrow .nm .emp { color: #1d4ed8; }
  /* 仮＝橙。この画面で橙を使うのはここだけ。 */
  html[data-theme="orange"] .mrow .st.kari { background: #fff3e6; color: #b45309; }
  html[data-theme="orange"] .mrow .mempty,
  html[data-theme="orange"] .mrow .m-tag { color: #6b7280; }
  html[data-theme="orange"] .mrow .m-remark-tag { color: #1f2937; }

  /* 拠点バッジ（この下の style ブロックで作っているもの）。
     ベタ塗りの茶・淡い橙は「仮」ではないのでグレーにする。自拠点・ヘルプの緑は残す。 */
  html[data-theme="orange"] .of-badge { background: #6b7280; }
  html[data-theme="orange"] .of-share { background: #f3f4f6; color: #4b5563; border-color: #e5e7eb; }
  /* カードごとの「💬 コピー」（この案件をチャットワーク用の文章でコピー・2026-12-07 小沼さん） */
  .acard-head .chat-copy { margin-left: auto; font: inherit; font-size: 10.5px; font-weight: 700; color: #fff; background: rgba(255,255,255,.22); border: 1px solid rgba(255,255,255,.45); border-radius: 999px; padding: 0 7px; cursor: pointer; line-height: 1.6; }
  .acard-head .chat-copy:hover { background: rgba(255,255,255,.38); }
</style>
@endpush

@section('content')

@include('partials.office_switch', ['osView' => true])
@include('partials.rich_note')

<style>
  /* 拠点まわり（全拠点運用・設計書19.2）のバッジ・コピー操作 */
  .acard .os-row .val { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
  .of-badge {
    font-size: 11px; font-weight: 800; color: #fff; background: var(--brand);
    border-radius: 6px; padding: 2px 8px;
  }
  .of-badge small { font-weight: 600; opacity: .85; }
  .of-share {
    font-size: 11px; font-weight: 700; color: var(--brand-dark);
    background: var(--brand-soft); border: 1px solid var(--line);
    border-radius: 6px; padding: 2px 8px;
  }
  .of-mine {
    font-size: 11px; font-weight: 800; color: #166534;
    background: #e6f5ec; border: 1px solid #b7e0c2; border-radius: 6px; padding: 2px 8px;
  }
  .os-copy-form { display: inline-flex; align-items: center; gap: 6px; margin: 0; }
  .os-copy-btn { padding: 5px 12px; font-size: 12.5px; }
  .m-help {
    font-size: 10px; font-weight: 800; color: #166534;
    background: #e6f5ec; border: 1px solid #b7e0c2; border-radius: 999px; padding: 1px 7px; margin-left: 6px;
  }

  /* 黒ベース（ダークモード）：自拠点・ヘルプの緑バッジは淡い緑のままだと黒地で読めないので、
     「暗い緑の面＋明るい緑の文字」に置き換える（緑＝自分たちの案件、という意味は変えない）。 */
  html[data-theme="dark"] .of-mine,
  html[data-theme="dark"] .m-help { background: var(--ok-soft); color: var(--ok-ink); border-color: var(--ok-line); }

  /* ⚠ 貼り付くカードの頭が、会社カラーでは面（#ffffff）と同色になり境目が消える。
     頭を一段だけ変えて、下の行が潜って見えないようにする（2026-09-09 エンジニア点検）。 */
  html[data-theme="orange"] .acard-sticky { background: var(--surface-2); border-bottom: 1px solid var(--line); }
</style>

@php
  // 未充足（メンバー数 < 必要人数）のカード数を数えて表示に使う。
  // ⚠ 人を出さない巻き取り案件（noStaffing）は数えない＝こちらが埋める案件ではない（2026-12-03）。
  //   運営人数が仮（countTentative）の案件も数えない＝決まっていない数で「不足」と言わない。
  $shortCount = collect($cards)->filter(fn ($c) => empty($c['noStaffing']) && empty($c['countTentative']) && $c['need_i'] > 0 && $c['filled'] < $c['need_i'])->count();
@endphp

<div class="sheet-controls">
  {{-- 月を選ぶと、その月の案件だけ表示（GETで開き直す＝確実で分かりやすい）。 --}}
  <form method="GET" action="/assign-sheet" style="margin:0; display:flex; align-items:center; gap:4px;">
    {{-- 選んでいる拠点（管理者のスイッチ）を月切替でも保つ。 --}}
    <input type="hidden" name="office" value="{{ request('office') }}">
    {{-- 月の選び方（2026-11-11 小沼さん「長くて探しにくい」）：年ごとのまとまり（新しい年が上）＋前月・翌月ボタン。 --}}
    @php
      $mVals = collect($months)->pluck('value')->all();
      $mPos = array_search($selectedMonth, $mVals, true);
      $mPrev = $mPos !== false && $mPos > 0 ? $mVals[$mPos - 1] : null;
      $mNext = $mPos !== false && $mPos < count($mVals) - 1 ? $mVals[$mPos + 1] : null;
      $mByYear = collect($months)->groupBy(fn ($m) => substr($m['value'], 0, 4))->sortKeysDesc();
    @endphp
    {{-- ⚠ ボタンにすると送る値が select と二重になり月が変わらない＝リンクにする。 --}}
    @if ($mPrev)<a class="month-step" href="/assign-sheet?{{ http_build_query(array_filter(['office' => request('office'), 'month' => $mPrev])) }}" title="前の月（案件のある月）">◀ 前月</a>@else<span class="month-step off">◀ 前月</span>@endif
    <select name="month" class="month-sel" onchange="this.form.submit()">
      @forelse ($mByYear as $y => $ms)
        <optgroup label="{{ $y }}年">
          @foreach ($ms as $m)
            <option value="{{ $m['value'] }}" @selected($m['value'] === $selectedMonth)>{{ $m['label'] }}</option>
          @endforeach
        </optgroup>
      @empty
        <option value="">案件なし</option>
      @endforelse
    </select>
    @if ($mNext)<a class="month-step" href="/assign-sheet?{{ http_build_query(array_filter(['office' => request('office'), 'month' => $mNext])) }}" title="次の月（案件のある月）">翌月 ▶</a>@else<span class="month-step off">翌月 ▶</span>@endif
  </form>

  {{-- 欄の中の案内は短く、何で探せるかは欄の下に常に出す（小沼さん 11/27「途中で切れていてわかりづらい」）。 --}}
  <span style="display:inline-flex; flex-direction:column; gap:2px; min-width:190px;">
  <input type="search" id="sheetSearch" placeholder="🔍 絞り込み" title="種別＝新人ページの難易度表の「種類」と「分類」。「新人」で、新人が経験したほうがいい（必修・推奨の）コンテンツの案件だけ残ります（「新人必修」「新人推奨」で片方だけ）" oninput="ecsSheetFilter()" style="min-width:190px;">
  <span style="font-size:10.5px; line-height:1.4; color:var(--muted);">コンテンツ・種別・顧客・人の名前・「新人」で探せます</span>
  </span>

  <label class="chk"><input type="checkbox" id="sheetShort" onchange="ecsSheetFilter()"> 人数が足りない案件だけ（<span id="sheetShortN">{{ $shortCount }}</span>）</label>

  <span class="spacer"></span>
  <span class="count"><b id="sheetShown">{{ count($cards) }}</b> / {{ count($cards) }} 件</span>
</div>

{{-- 日付ヘッダーの色の意味（種別）。 --}}
<div class="sheet-legend">
  <span class="lg"><span class="sw t-real"></span>リアル</span>
  <span class="lg"><span class="sw t-long"></span>リアルロング</span>
  <span class="lg"><span class="sw t-online"></span>オンライン</span>
  <span class="lg"><span class="sw t-basho"></span>場所貸し</span>
  <span class="lg"><span class="sw t-tokyo"></span>他拠点⇒東</span>
  <span class="lg"><span class="sw t-tohoku"></span>東北</span>
  <span class="lg"><span class="sw t-help"></span>ヘルプのみ</span>
  <span class="lg"><span class="sw t-taiken"></span>体験会</span>
  <span class="lg"><span class="sw t-other"></span>その他</span>
</div>

@if (count($cards) === 0)
  <div class="sheet-empty">この月に表示できる案件がありません。上のプルダウンで別の月を選んでください。</div>
@else
@php
  // 営業担当の候補・物品担当の選択肢（2026-11-09）。在籍の社員（他拠点も・いま見ている拠点が先）。
  $goodsOpts = [];
  foreach ($employeeGroups as $g) {
    foreach ($g['people'] as $e) {
      $goodsOpts[(string) $e['id']] = $e['name'];
    }
  }
@endphp
<datalist id="ecsSalesList">
  @foreach (array_unique(array_values($goodsOpts)) as $nm)
    <option value="{{ $nm }}"></option>
  @endforeach
</datalist>
<div class="sheet-scroll">
  <div class="sheet-row" id="sheetRow">
    @foreach ($cards as $c)
      @php
        $short = empty($c['noStaffing']) && empty($c['countTentative']) && $c['need_i'] > 0 && $c['filled'] < $c['need_i'];

        // 各項目を積む。編集できる項目は 'edit'=>true＋'inputs'（欄の指定）を持つ＝編集モードで入力欄に切り替わる。
        // 空でも常に積み、非編集時は .pe-empty で隠す（上に詰まる）。営業・物品担当もここで直せる（2026-11-09）。Dは下のメンバーの行で入れ替える（2026-11-17）。
        // 移動・音響の選択肢（2026-11-09 小沼さん要望＝選択式に）。案件一覧と同じく拠点ごとの設定（OfficeOptions）。
        // 「電車+IKUSAカー」のような組み合わせはばらして1つずつにし、今の値にしか無いものも足す（消えないように）。
        // 拠点は「運営する拠点」＝巻き取りがあれば巻き取った拠点（gearOffice・2026-12-25 🐞#24）。
        $pickAtoms = function (string $kind, string $cur) use ($c) {
          $office = $c['gearOffice'];
          $atoms = [];
          foreach (array_merge(\App\Support\OfficeOptions::get($office, $kind), [$cur]) as $v) {
            foreach (explode('+', (string) $v) as $a) {
              $a = trim($a);
              if ($a !== '' && $a !== 'ー' && ! in_array($a, $atoms, true)) $atoms[] = $a;
            }
          }
          return $atoms;
        };
        $jisseki = [];
        if ($c['logo'] !== '') $jisseki[] = 'ロゴ:' . $c['logo'];
        if ($c['camera'] !== '') $jisseki[] = 'カメ:' . $c['camera'];
        if ($c['article'] !== '') $jisseki[] = '記事:' . $c['article'];
        if ($c['video'] !== '') $jisseki[] = '動画:' . $c['video'];

        // 2つの値を1行に並べる行は、値の前に小さな見出しを付ける（小沼さん 11/27「規模/営業 だと、
        // どれが規模でどれが営業か分かりにくい」）。空のほうは「—」。値は必ず e() を通す（{!! !!} で出すため）。
        // ⚠ 集合/解散・入/開/終 は今のまま（小沼さん指定）。
        // $must＝空のとき「—」でなく赤い「未入力」を出す見出し（アサインに要る項目だけ）。
        $pair = fn (array $items, array $must = []) => implode('　', array_map(
          fn ($label, $value) => '<span class="sub-lbl">' . e($label) . '</span>'
            . ($value !== '' ? e($value) : (in_array($label, $must, true) ? '<span class="unfilled strong">未入力</span>' : '—')),
          array_keys($items), $items));

        // 時間が入っていればそのまま、空なら濃い赤の「未入力」（集合/解散・入/開/終で使う）。
        $timeOrMiss = fn ($v) => (string) $v !== '' ? e($v) : '<span class="unfilled strong">未入力</span>';

        $rows = [
          ['edit' => true, 'lbl' => '規模/営業',
            'read' => trim($c['scale'] . '　' . $c['sales']), 'empty' => ($c['scale'] === '' && $c['sales'] === ''),
            'html' => $pair(['規模' => (string) $c['scale'], '営業' => (string) $c['sales']]),
            'inputs' => [['f' => 'scale', 'v' => $c['scale'], 'ph' => '規模', 'w' => 'wide'],
                         // 営業担当（2026-11-09）。社員の名前が候補に出る・一覧に無い名前もそのまま打てる。2人以上は「・」区切り。
                         ['f' => 'sales_owner', 'v' => $c['sales'], 'ph' => '営業担当', 'w' => 'wide', 'list' => 'ecsSalesList']]],
          // ⚠ 顧客は 2026-09-28 に「頭」へ移した（baba要望）。ここには積まない。
          ['edit' => true, 'lbl' => '運営場所',
            'read' => $c['operationPlace'] . ($c['isMulti'] ? '（複数開催）' : ''), 'empty' => ($c['operationPlace'] === ''),
            'inputs' => [['f' => 'operation_place', 'v' => $c['operationPlace'], 'ph' => '運営場所', 'w' => 'wide'],
                         ['f' => 'is_multi', 'v' => ($c['isMulti'] ? '1' : '0'), 't' => 'select', 'opts' => ['0' => '単独', '1' => '複数開催']]]],
          ['edit' => true, 'lbl' => '配信', 'sep' => '／',
            'read' => trim($c['onlineTool'] . '　' . $c['broadcast']), 'empty' => ($c['onlineTool'] === '' && $c['broadcast'] === ''),
            'inputs' => [['f' => 'online_tool', 'v' => $c['onlineTool'], 'ph' => 'ツール'], ['f' => 'broadcast', 'v' => $c['broadcast'], 'ph' => '配信']]],
          // 拘束時間も出す（2026-09-28 baba要望）。計算の正本＝App\Support\WorkSpan。
          // ⚠ 時間の書き方が読めないときは拘束時間を出さない（推測で埋めない）。
          ['edit' => true, 'lbl' => '集合/解散', 'sep' => '〜', 'strong' => true,
            'read' => ($c['meet'] !== '' ? $c['meet'] : '—') . ' 〜 ' . ($c['leave'] !== '' ? $c['leave'] : '—')
                      . ($c['span'] !== '' ? '（拘束 ' . $c['span'] . '）' : ''),
            // 片方だけ空でも、空のほうを濃い赤の「未入力」にする（小沼さん 11/27「片方だけでも赤くしたい」）。
            'html' => $timeOrMiss($c['meet']) . ' 〜 ' . $timeOrMiss($c['leave'])
                      . ($c['span'] !== '' ? '（拘束 ' . e($c['span']) . '）' : ''),
            'anyEmpty' => ($c['meet'] === '' || $c['leave'] === ''),
            'empty' => ($c['meet'] === '' && $c['leave'] === ''),
            'inputs' => [['f' => 'start_time', 'v' => $c['meet'], 'ph' => '集合'], ['f' => 'end_time', 'v' => $c['leave'], 'ph' => '解散']]],
          ['edit' => true, 'lbl' => '入/開/終', 'sep' => '/', 'strong' => true,
            'read' => ($c['enter'] !== '' ? $c['enter'] : '—') . '/' . ($c['evStart'] !== '' ? $c['evStart'] : '—') . '/' . ($c['evEnd'] !== '' ? $c['evEnd'] : '—'),
            'html' => $timeOrMiss($c['enter']) . '/' . $timeOrMiss($c['evStart']) . '/' . $timeOrMiss($c['evEnd']),
            'anyEmpty' => ($c['enter'] === '' || $c['evStart'] === '' || $c['evEnd'] === ''),
            'empty' => ($c['enter'] === '' && $c['evStart'] === '' && $c['evEnd'] === ''),
            'inputs' => [['f' => 'event_enter_time', 'v' => $c['enter'], 'ph' => '入'], ['f' => 'event_start_time', 'v' => $c['evStart'], 'ph' => '開'], ['f' => 'event_end_time', 'v' => $c['evEnd'], 'ph' => '終']]],
          // ⚠ 2026-09-28、言い方を案件登録に合わせた（baba要望）＝「客数」→人数／「組数」→チーム数。
          ['edit' => true, 'lbl' => '人数/チーム',
            'read' => ($c['guests'] !== '' ? $c['guests'] . '名' : '') . ($c['teams'] !== '' ? ' ' . $c['teams'] . 'チーム' : ''), 'empty' => ($c['guests'] === '' && $c['teams'] === ''),
            'inputs' => [['f' => 'guest_count', 'v' => $c['guests'], 't' => 'number', 'w' => 'num', 'ph' => '人数', 'suf' => '名'], ['f' => 'team_count', 'v' => $c['teams'], 't' => 'number', 'w' => 'num', 'ph' => 'チーム', 'suf' => 'チーム']]],
          ['edit' => true, 'lbl' => '運営',
            // ⚠ 「（IKUSA ◯名）」は読むだけ（直すのは案件登録から）。文言＝Headcount::ikusaNote が正本。
            // 運営人数が仮（取込で空だったので仮で入れた数）なら「仮」と出す（2026-12-03 小沼さん「あたかも正になってるのやめて」）。
            'read' => ($c['need'] !== '' ? (! empty($c['countTentative']) ? '仮' : '') . $c['need'] . '名' . (! empty($c['countTentative']) ? '（未定）' : '') : '') . $c['needIkusaNote'],
            'empty' => ($c['need'] === '' && $c['needIkusaNote'] === ''),
            // ⚠ 「6〜8」のような範囲も入れられるので、数字だけの欄（number）にしないこと（2026-08-25 baba）。
            'inputs' => [['f' => 'required_count', 'v' => $c['need'], 't' => 'text', 'w' => 'num', 'ph' => '6〜8', 'suf' => '名']]],
          ['edit' => true, 'lbl' => '運営方式',
            'read' => $c['staffRole'], 'empty' => ($c['staffRole'] === ''),
            'inputs' => [['f' => 'staff_role', 'v' => $c['staffRole'], 'ph' => '運営方式', 'w' => 'wide']]],
          ['edit' => true, 'lbl' => '会場住所', 'strong' => true,
            'read' => $c['location'], 'empty' => ($c['location'] === ''),
            'inputs' => [['f' => 'location', 'v' => $c['location'], 'ph' => '会場住所', 'w' => 'wide']]],
          ['edit' => true, 'lbl' => '集合形式', 'sep' => ' ', 'strong' => true,
            'read' => $c['assembly'] . ($c['alcohol'] !== '' ? ' 酒:' . $c['alcohol'] : ''), 'empty' => ($c['assembly'] === '' && $c['alcohol'] === ''),
            // 集合形式が空だと「集合形式　酒:有」と読めてしまう（小沼さん 11/27・12/23 月島JFE）＝見出しを分ける。
            'html' => $pair(['形式' => (string) $c['assembly'], '酒' => (string) $c['alcohol']], ['形式']),
            // 集合形式は選ぶ欄（2026-11-30 小沼さん「選択式じゃなかった？」＝案件登録と同じ拠点ごとの選択肢・OfficeOptions）。
            // ⚠ 今の値が選択肢に無い（昔の取込など）ときも消えないように、その値も選択肢に足す。
            'inputs' => [['f' => 'assembly_type', 'v' => $c['assembly'], 't' => 'select', 'ph' => '集合形式',
                          'opts' => (function () use ($c) {
                            $office = $c['office'] !== '' ? $c['office'] : \App\Support\OfficeScope::DEFAULT_OFFICE;
                            $list = \App\Support\OfficeOptions::get($office, 'assembly_type');
                            if ($c['assembly'] !== '' && ! in_array($c['assembly'], $list, true)) { $list[] = $c['assembly']; }
                            return ['' => '形式—'] + array_combine($list, $list);
                          })()],
                         ['f' => 'alcohol', 'v' => $c['alcohol'], 't' => 'select', 'opts' => ['' => '酒—', '有' => '酒有', '無' => '酒無']]]],
          ['edit' => true, 'lbl' => '物品/ケータ',
            'read' => $c['goods'] . ($c['catering'] !== '' ? ' ' . $c['catering'] : ''), 'empty' => ($c['goods'] === '' && $c['catering'] === ''),
            'html' => $pair(['物品' => (string) $c['goods'], 'ケータ' => (string) $c['catering']]),
            // 物品担当（2026-11-09）。社員から選ぶ。今の担当が退職などで名簿に無くても、選び直すまでは残す。
            // 2026-11-30 小沼さん：プルダウンをやめ、メンバーの入れ替えと同じ「名前を少し打つと候補が出る欄」にした（'t' => 'emp'）。
            'inputs' => [['f' => 'goods_owner_id', 'v' => (string) $c['goods'], 't' => 'emp', 'ph' => '物品担当'],
                         ['f' => 'catering', 'v' => $c['catering'], 'ph' => 'ケータリング', 'w' => 'wide']]],
          ['edit' => true, 'lbl' => '移動', 'strong' => true, 'cls' => 'transport-row',   // transport-row＝車の押さえの印を付ける目印（2026-12-02）
            'read' => $c['transport'], 'empty' => ($c['transport'] === ''),
            'inputs' => [['f' => 'transport', 'v' => $c['transport'], 't' => 'pick', 'ph' => '移動', 'opts' => $pickAtoms('transport', $c['transport'])]]],
          // 音響は移動のすぐ下に並べる（小沼さん 11/27「音響は移動の横に」。それまでは運営方式の下）。
          ['edit' => true, 'lbl' => '音響', 'strong' => true, 'cls' => 'audio-row',   // audio-row＝カレンダーの押さえの印を付ける目印（2026-12-02）
            'read' => $c['audio'], 'empty' => ($c['audio'] === ''),
            'inputs' => [['f' => 'audio_equipment', 'v' => $c['audio'], 't' => 'pick', 'ph' => '音響', 'opts' => $pickAtoms('audio_equipment', $c['audio'])]]],
          ['edit' => true, 'lbl' => '実績公開', 'sep' => ' ',
            'read' => implode(' ', $jisseki), 'empty' => ($c['logo'] === '' && $c['camera'] === '' && $c['article'] === '' && $c['video'] === ''),
            'inputs' => [['f' => 'pub_logo', 'v' => $c['logo'], 'ph' => 'ロゴ'], ['f' => 'pub_camera', 'v' => $c['camera'], 'ph' => 'カメ'], ['f' => 'pub_article', 'v' => $c['article'], 'ph' => '記事'], ['f' => 'pub_video', 'v' => $c['video'], 'ph' => '動画']]],
          // 長い備考は枠の中でスクロールさせる（cls＝note-row・2026-09-28 baba要望）。
          // 赤・太字の印（[赤]…[/赤]／**…**）を色で出す（2026-09-28 baba要望）。正本＝App\Support\RichNote。
          ['edit' => true, 'lbl' => '備考', 'cls' => 'note-row',
            'read' => $c['note'], 'html' => \App\Support\RichNote::html($c['note']), 'empty' => ($c['note'] === ''),
            'inputs' => [['f' => 'note', 'v' => $c['note'], 'ph' => '備考', 'w' => 'wide', 't' => 'textarea']]],
        ];
        // ⚠ 担当内訳は 2026-09-28 に外した（baba「必要ないです」）。計算そのものは残してある。

        // 各行の「未入力」の段階を決める（赤＝必須／黄＝後で必要／灰＝任意）。
        // ⚠ どの項目がどの段階かは App\Support\ProjectRequiredFields が正本＝ここには書かない。
        //   1行に複数の欄があるときは、いちばん強い段階を採る。
        foreach ($rows as $i => $r) {
            if (! isset($r['edit'])) { continue; }
            $rows[$i]['miss'] = ($r['empty'] ?? false)
                ? \App\Support\ProjectRequiredFields::levelOfRow(array_column($r['inputs'], 'f'))
                : '';
            // アサインに要る項目（時間・会場住所・集合形式・移動・音響）が空なら、段階に関係なく
            // 濃い赤の「未入力」にする（小沼さん 11/27「もっと目立つ色に」）。この画面だけの見せ方＝
            // 案件登録の赤・黄の段階（ProjectRequiredFields）は変えない。
            $rows[$i]['strongMiss'] = ! empty($r['strong']) && ($r['empty'] ?? false);
            // 行の見出し（左の字）は、1つでも空があれば赤くする（時間の「片方だけ空」も拾う）。
            $rows[$i]['strongLbl'] = ! empty($r['strong']) && (($r['empty'] ?? false) || ! empty($r['anyEmpty']));
        }
      @endphp
      <div class="acard" @if ($c['canEdit']) data-can="1" @endif
           data-project="{{ $c['id'] }}"
           data-no="{{ $c['no'] }}"
           {{-- 名前の欄の候補の上に出す希望者（エントリー or その日〇のスタッフ・2026-12-10）。 --}}
           data-wish="{{ implode(',', $c['wishIds'] ?? []) }}"
           {{-- 人の名前でも探せる（2026-11-09）＝メンバー・営業・物品も入れる。空白は抜く（「西本 蓮太郎」も「西本蓮太郎」で当たるように）。 --}}
           data-search="{{ preg_replace('/[\s　]+/u', '', mb_strtolower($c['content'] . '|' . ($c['contentTags'] ?? '') . '|' . $c['client'] . '|' . $c['agency'] . '|' . $c['sales'] . '|' . $c['goods'] . '|' . implode('|', array_column($c['members'], 'name')))) }}"
           data-short="{{ $short ? '1' : '0' }}"
           {{-- チャットワーク用の書き出しで使う中身（開いた時点の内容・2026-12-07）。 --}}
           data-chat="{{ json_encode([
               'date' => $c['date'], 'content' => $c['content'], 'office' => $c['office'],
               'client' => $c['client'], 'agency' => $c['agency'],
               'place' => $c['location'], 'opPlace' => $c['operationPlace'],
               'meet' => $c['meet'], 'leave' => $c['leave'],
               // 拘束は「5:15」の形（チャットワークでいつも書いている形・2026-12-07 小沼さん）。計算の正本＝WorkSpan。
               'span' => (function ($m) { return $m === null ? '' : intdiv($m, 60) . ':' . sprintf('%02d', $m % 60); })(\App\Support\WorkSpan::minutes($c['meet'], $c['leave'])),
               'enter' => $c['enter'], 'evStart' => $c['evStart'], 'evEnd' => $c['evEnd'],
               'guests' => $c['guests'], 'teams' => $c['teams'], 'assembly' => $c['assembly'],
               'need' => $c['need'] !== '' ? ((! empty($c['countTentative']) ? '仮' : '') . $c['need'] . '名' . $c['needIkusaNote']) : '',
               'sales' => $c['sales'], 'note' => $c['note'],
               // 不足人数＝カードの「足りない」と同じ判定（巻き取り・仮の人数は出さない）。
               'lack' => $short ? ($c['need_i'] - $c['filled']) : 0,
               'members' => array_map(fn ($m) => ['name' => $m['name'], 'pos' => $m['pos'] === '—' ? '' : $m['pos'], 'kari' => $m['status'] === '仮'], $c['members']),
           ], JSON_UNESCAPED_UNICODE) }}">

        {{-- 頭＋案件名は sticky でスクロール枠の上端に残す（下のメンバーを見ても案件名が消えない）。 --}}
        <div class="acard-sticky">
        {{-- 頭：日付（種別で色が変わる）・NO・種別・充足 --}}
        <div class="acard-head t-{{ $c['typeKey'] }}">
          <div class="top">
            <span class="date">{{ $c['date'] !== '' ? $c['date'] : '日付未定' }}</span>
            <span class="no">No.{{ $c['no'] }}</span>
            <button type="button" class="chat-copy" onclick="ecsCardCopy(this)" title="この案件を、チャットワークにそのまま貼れる文章でコピーします（メンバーも入ります）">💬 コピー</button>
          </div>
          <div class="head-tags">
            {{-- 形式は入力したまま（イベント東(リアル)等）をバッジ表示。色は種別で自動（baba 2026-07-16）。 --}}
            {{-- 実施形態はこの印から選び直せる（2026-12-09 小沼さん「ロング→リアルロングにすぐ変えたい」）。
                 空の案件も「形態未設定」と出す＝オンラインなのに空のまま、に気づけるように（空だと請求書の目安ではリアル扱い）。 --}}
            <select class="htag fmt fmt-sel" title="実施形態（選ぶとすぐ保存）" onchange="ecsSheetSaveFormat(this)">
              <option value="" @selected($c['format'] === '')>形態未設定</option>
              @if ($c['format'] !== '' && ! in_array($c['format'], \App\Support\ProjectFormats::ALL, true))
                <option value="{{ $c['format'] }}" selected disabled>{{ $c['format'] }}</option>
              @endif
              @foreach (\App\Support\ProjectFormats::ALL as $f)
                <option value="{{ $f }}" @selected($c['format'] === $f)>{{ $f }}</option>
              @endforeach
            </select>
            @if ($c['dayType'] !== '本番')<span class="htag dtype">{{ $c['dayType'] }}</span>@endif
            @if ($c['category'] === '追加案件')<span class="htag extra">追加案件</span>@endif
            {{-- 巻き取り・ヨミも実施形態の横に出す（2026-11-12 小沼さん）。ヨミは「確定」以外のときだけ（確定が大半で、全部に出すと目立たなくなる）。 --}}
            @if (($c['takeoverTag'] ?? '') !== '')<span class="htag takeover" title="他拠点との巻き取り">{{ $c['takeoverTag'] }}</span>@endif
            {{-- 押すと確度を選び直せる（2026-12-25 小沼さん）。確定は目立たない札で出す＝ここからヨミにも変えられるように。 --}}
            @php $yomi = $c['yomi'] ?? ''; @endphp
            @if ($c['canEdit'])
            <select class="htag fmt-sel yomi-sel {{ in_array($yomi, ['', '確定'], true) ? '' : 'yomi' }}" title="確度＝受注の見込み（選ぶとすぐ保存）" onchange="ecsSheetSaveFormat(this,'yomi')">
              @if (! in_array($yomi, \App\Support\ProjectYomi::ALL, true))<option value="{{ $yomi }}" selected disabled>{{ $yomi === '' ? '確度未設定' : $yomi }}</option>@endif
              @foreach (\App\Support\ProjectYomi::ALL as $y)
                <option value="{{ $y }}" @selected($yomi === $y)>{{ $y === '確定' ? '確度：確定' : $y }}</option>
              @endforeach
            </select>
            @elseif ($yomi !== '' && $yomi !== '確定')<span class="htag yomi" title="ヨミ（受注の見込み）">{{ $c['yomi'] }}</span>@endif
            {{-- 前泊・後泊は見落とすと宿が無い＝赤地に白い字（2026-12-21 🐞 くわえさん「前泊有が見えにくい」→小沼さん「未入力のように赤に白文字」）。 --}}
            {{-- 「無」はいままでどおり目立たせない（ほとんどの案件が「無」＝全部に色が付くと逆に見落とす）。 --}}
            @if ($c['lodging'] === '無')<span class="htag">{{ $c['lodging'] }}</span>
            @elseif ($c['lodging'] !== '')<span class="htag lodging">{{ $c['lodging'] }}</span>@endif
            @if ($c['need_i'] > 0)
              @if (! empty($c['countTentative']))
                {{-- 運営人数が仮（未定）。緑・オレンジにしない＝決まった人数に見せない（2026-12-03 小沼さん）。 --}}
                <span class="htag" title="運営人数はまだ決まっていません（仮の{{ $c['need_i'] }}名）。案件登録かここの「運営」で直すと仮が外れます">{{ $c['filled'] }}/仮{{ $c['need_i'] }}名</span>
              @else
              <span class="htag {{ $short ? 'fill-short' : 'fill-ok' }}">{{ $c['filled'] }}/{{ $c['need_i'] }}名</span>
              @endif
            @else
              <span class="htag">{{ $c['filled'] }}名</span>
            @endif
          </div>
        </div>

        {{-- コンテンツ（見出し・常に出す）。見出しはコンテンツ名優先で表示、編集は案件名（project_name）を直す。 --}}
        <div class="arow hl first">
          <span class="lbl">案件</span>
          {{-- 案件名を押したら案件の詳細（編集画面）へ（2026-08-21 baba） --}}
          <span class="val pe-read">@if ($c['canEdit'])<a href="/project-form?project={{ urlencode($c['id']) }}" title="案件の詳細・編集を開く" style="color:inherit;">@endif @if (trim((string) $c['content']) !== ''){{ $c['content'] }}@else<span class="unfilled strong">未入力</span>@endif @if ($c['canEdit'])</a>@endif</span>
          <span class="val pe-edit"><input class="pe-in wide" type="text" value="{{ $c['projectName'] }}" placeholder="案件名" title="案件名（入れると保存）" onchange="ecsSheetSaveProject(this,'project_name',this.value)"></span>
        </div>

        {{-- 顧客（2026-09-28 baba要望で「頭」へ移動）。案件名の次に来るのがいちばん探しやすいため。
             ⚠ クライアントは案件登録では「黄（後で必要）」＝空なら黄色の「未入力」を出す。 --}}
        @php $cliMiss = ($c['client'] === '' && $c['agency'] === '') ? \App\Support\ProjectRequiredFields::levelOfRow(['client']) : ''; @endphp
        <div class="arow hl pe-row {{ $cliMiss !== '' ? 'miss-later' : '' }}">
          <span class="lbl">顧客</span>
          <span class="val pe-read">@if ($c['client'] !== '' || $c['agency'] !== ''){{ \App\Support\ClientName::withSama($c['client']) }}@if ($c['agency'] !== '')（{{ \App\Support\ClientName::withSama($c['agency']) }}）@endif @else<span class="unfilled later">未入力</span>@endif</span>
          <span class="val pe-edit">
            <input class="pe-in" type="text" value="{{ $c['client'] }}" placeholder="顧客" title="顧客（入れると保存）" onchange="ecsSheetSaveProject(this,'client',this.value)">
            <span class="pe-sep">／</span>
            <input class="pe-in" type="text" value="{{ $c['agency'] }}" placeholder="代理店" title="代理店（入れると保存）" onchange="ecsSheetSaveProject(this,'agency',this.value)">
          </span>
        </div>
        </div>{{-- /acard-sticky（ここまでが上に貼り付く部分） --}}

        {{-- 拠点まわり（全拠点運用・設計書19.2）：登録拠点／関わっている他拠点／自拠点にコピー。
             現状は全員が東京なので、他拠点の案件を見たときだけ「自拠点にコピー」が出る。 --}}
        @if (($showOfficeBadge ?? false) && $c['office'] !== '')
          <div class="arow os-row">
            <span class="lbl">拠点</span>
            <span class="val">
              <span class="of-badge">{{ $c['office'] }}@if ($c['isOwn'])<small>（自拠点）</small>@endif</span>
              @foreach ($c['sharedOffices'] as $so)
                <span class="of-share">{{ $so['office'] }}に{{ $so['kind'] }}</span>
              @endforeach
              @if ($c['sharedToMe'])<span class="of-mine">自拠点にコピー済（{{ $c['myKind'] }}）</span>@endif
            </span>
          </div>
        @endif

        {{-- コピー／巻き取りの操作は「案件一覧」に移設（baba 2026-07-29）。
             アサイン表では拠点バッジ（上）と、メンバーの「◯◯ヘルプ」表示だけを出す。 --}}

        {{-- 値のある項目だけ（編集できる項目は編集モードで入力欄に切り替わる） --}}
        @foreach ($rows as $r)
          @if (isset($r['edit']))
            {{-- ⚠ 空でも隠さない（2026-09-28 baba要望）。埋め忘れに気づけるよう「未入力」を出す。
                 miss-req／miss-later が付いた行はラベルにも色が付く。 --}}
            <div class="arow pe-row {{ $r['cls'] ?? '' }} {{ $r['miss'] !== '' ? 'miss-' . ($r['miss'] === 'req' ? 'req' : 'later') : '' }} {{ $r['strongLbl'] ? 'miss-strong' : '' }}">
              <span class="lbl">{{ $r['lbl'] }}@if (($r['cls'] ?? '') === 'note-row')<button type="button" class="note-more" title="長い備考を全部見る／たたむ" onclick="ecsSheetNoteToggle(this)">▼開く</button>@endif</span>
              <span class="val pe-read">@if ($r['read'] !== '')@if (isset($r['html'])){!! $r['html'] !!}@else{{ $r['read'] }}@endif @else<span class="unfilled {{ $r['miss'] === 'req' ? 'req' : ($r['miss'] === 'later' ? 'later' : '') }} {{ $r['strongMiss'] ? 'strong' : '' }}">未入力</span>@endif</span>
              <span class="val pe-edit">
                @foreach ($r['inputs'] as $ii => $in)
                  @if ($ii > 0 && ! empty($r['sep']))<span class="pe-sep">{{ $r['sep'] }}</span>@endif
                  @if (($in['t'] ?? 'text') === 'textarea')
                    {{-- 備考＝複数行。上のボタンで選んだ文字を赤・太字の印で挟む（正本＝partials/rich_note）。 --}}
                    <span class="rn-wrap" style="display:block; width:100%;">
                      <span class="rn-tools">
                        <button type="button" onclick="ecsRichWrap(this,'b')" title="選んだ文字を太字にします">B</button>
                        <button type="button" class="red" onclick="ecsRichWrap(this,'red')" title="選んだ文字を赤にします">赤</button>
                        <button type="button" onclick="ecsRichWrap(this,'clear')" title="選んだ文字の赤・太字の印を消します">印を消す</button>
                      </span>
                      <textarea class="pe-in {{ $in['w'] ?? '' }}" rows="3" placeholder="{{ $in['ph'] ?? '' }}" title="{{ $in['ph'] ?? $r['lbl'] }}（枠の外を押すと保存）" onchange="ecsSheetSaveProject(this,'{{ $in['f'] }}',this.value)" style="width:100%; box-sizing:border-box; resize:vertical; font-family:inherit;">{{ $in['v'] }}</textarea>
                    </span>
                  @elseif (($in['t'] ?? 'text') === 'pick')
                    {{-- いくつでも選べるチェック（移動・音響）。選んだものは「+」でつないで保存（案件一覧と同じ持ち方）。 --}}
                    @php $picked = array_values(array_filter(array_map('trim', explode('+', (string) $in['v'])), fn ($s) => $s !== '' && $s !== 'ー')); @endphp
                    <details class="pick-pop" data-none="{{ $in['ph'] }}を選ぶ">
                      <summary>{{ $picked !== [] ? implode('＋', $picked) : $in['ph'] . 'を選ぶ' }}</summary>
                      <span class="pick-list">
                        @foreach ($in['opts'] as $opt)
                          <label><input type="checkbox" value="{{ $opt }}" {{ in_array($opt, $picked, true) ? 'checked' : '' }} onchange="ecsSheetPick(this,'{{ $in['f'] }}')">{{ $opt }}</label>
                        @endforeach
                      </span>
                    </details>
                  @elseif (($in['t'] ?? 'text') === 'emp')
                    {{-- 社員を名前で選ぶ欄（物品担当）。少し打つと候補が出る（候補は画面に1つの #sheetEmpList）。空にすると担当なし。 --}}
                    <input class="pe-in {{ $in['w'] ?? '' }}" type="text" list="sheetEmpList" autocomplete="off" value="{{ $in['v'] }}" data-cur="{{ $in['v'] }}" placeholder="{{ $in['ph'] ?? '' }}（名前を打つ）" title="{{ $in['ph'] ?? $r['lbl'] }}：名前を少し打つと候補が出ます。空にすると担当なし（入れると保存）" onchange="ecsSheetSaveEmp(this,'{{ $in['f'] }}')">
                  @elseif (($in['t'] ?? 'text') === 'select')
                    <select class="pe-in {{ $in['w'] ?? '' }}" title="{{ $in['ph'] ?? $r['lbl'] }}（選ぶと保存）" onchange="ecsSheetSaveProject(this,'{{ $in['f'] }}',this.value)">
                      @foreach ($in['opts'] as $ov => $ol)
                        <option value="{{ $ov }}" {{ (string) $in['v'] === (string) $ov ? 'selected' : '' }}>{{ $ol }}</option>
                      @endforeach
                    </select>
                  @else
                    <input class="pe-in {{ $in['w'] ?? '' }}" type="{{ $in['t'] ?? 'text' }}" @if (($in['t'] ?? '') === 'number') min="0" @endif @if (! empty($in['list'])) list="{{ $in['list'] }}" autocomplete="off" @endif value="{{ $in['v'] }}" placeholder="{{ $in['ph'] ?? '' }}" title="{{ $in['ph'] ?? $r['lbl'] }}（入れると保存）" onchange="ecsSheetSaveProject(this,'{{ $in['f'] }}',this.value)">
                  @endif
                  @if (! empty($in['suf']))<span class="pe-sep">{{ $in['suf'] }}</span>@endif
                @endforeach
              </span>
            </div>
          @else
            <div class="arow"><span class="lbl">{{ $r[0] }}</span><span class="val">{{ $r[1] }}</span></div>
          @endif
        @endforeach

        {{-- 進行チェック（ダブチェ／概要／引継／台本・2026-12-15）。いつでも押せて、押したらすぐ保存＋色が変わる。
             ⚠ 「編集」を押さなくても押せる＝アサイン表だけで完結させるため（以前は案件一覧で押さないと光らなかった）。
             ⚠ ダブチェ・概要は日別ボードのLINE枠から移した。LINE作成・LINE招待は日別ボードに残る。
             ⚠ 保存先は案件一覧と同じ列（prep_*）＝どちらで押しても同じ。 --}}
        <div class="chips">
          @foreach ([['prep_line_double_check', 'lineDouble', 'ダブチェ'], ['prep_line_sent', 'lineSent', '概要'],
                     ['prep_handover', 'handover', '引継'], ['prep_script', 'script', '台本']] as [$f, $k, $lb])
            <label class="chip-ck {{ $c[$k] ? 'on' : '' }}"><input type="checkbox" {{ $c[$k] ? 'checked' : '' }} {{ $c['canEdit'] ? '' : 'disabled' }}
              onchange="ecsSheetToggleChip(this,'{{ $f }}')">{{ $lb }}</label>
          @endforeach
        </div>
        @if ($c['opsSheet'] !== '')
          <div class="arow"><span class="lbl">運営シート</span><a class="val" href="{{ $c['opsSheet'] }}" target="_blank" rel="noopener">開く</a></div>
        @endif

        {{-- メンバー＝現場のアサイン表と同じ「NO／名前／P／巡回／備考」の5列ブロック（2026-09-28 baba要望）。
             行数は小型・中型＝15／大型＝30。空いている行も枠として出す＝あと何人入るかが一目で分かる。
             ⚠ 行数の正本はサーバーの blockRows（ここに 15/30 と書かない）。
             ⚠ 担当メモ（軍師/サポ等）は baba 指定で「巡回」の列にまとめて出す。
             ⚠ 派遣も baba 指定でブロックの中に入れる＝NOを1つ使う（人ではないので名前欄に会社名を出す）。 --}}
        <div class="acard-members">
          <div class="mblk mblk-head">
            <span class="c-no">NO</span><span class="c-nm">名前</span><span class="c-p">P</span>
            <span class="c-jn">巡回</span><span class="c-rm">備考</span>
            @if ($c['canEdit'])
            <span class="m-edit-btn" onclick="ecsSheetToggleEdit(this)">✎編集</span>
            @else
            {{-- ほかの拠点の案件＝見るだけ（社員・2026-12-25）。保存の門は ProjectAccess。 --}}
            <span style="margin-left:auto; font-size:9.5px; color:var(--muted);" title="ほかの拠点の案件です。直せるのは、その拠点の人と管理者だけです">見るだけ</span>
            @endif
          </div>
          {{-- Dが決まっていない案件は、1番の行が「D未定」の枠になる（2026-11-30 小沼さん）。
               そこで名前を選ぶ（Dで入る）か、「イベプラ」を押してイベプラ待ちの枠にする。
               ⚠ 以前は見出しの下の「🎬 D枠を作る（イベプラ）」ボタン（✎編集 のときだけ）だった。行の中に移した。 --}}
          {{-- ⚠ 使ったNOの最後＝行の数ではない（派遣10名は1行で10個のNOを使う）。正本＝AssignSlots。 --}}
          @php $used = \App\Support\AssignSlots::lastNo($c['blockLines']); @endphp
          @foreach ($c['blockLines'] as $line)
          @if ($line['kind'] === 'member')
            @php $m = $line['m']; @endphp
            <div class="mrow mblk" data-project="{{ $c['id'] }}" data-staff="{{ $m['staffId'] }}" data-status="{{ $m['status'] ?: '仮' }}">
              <span class="c-no">{{ $line['no'] }}</span>
              {{-- Dの行も入れ替え・外すができる（2026-11-17 小沼さん）。出さないのは、アサインの行が無く案件側の写しだけで補ったDの行。 --}}
              @php $mSwap = empty($m['mirrorOnly']); @endphp
              <span class="c-nm {{ $mSwap ? 'm-swappable' : '' }}"><span class="m-nm-read"><span class="nm-dep dep-{{ $m['dept'] ?? '' }}">{{ $m['name'] }}</span>@if($m['type'] === 'emp')<span class="emp">社員</span>@endif
                @php $mHelp = (! empty($m['office']) && $c['office'] !== '' && $m['office'] !== $c['office']); @endphp
                @if ($mHelp)<span class="m-help">{{ $m['office'] }}ヘルプ</span>@endif
                {{-- 本人メモがあれば 💬。カーソルを乗せると読める（2026-11-25 FB No.31）。 --}}
                @if (! empty($m['entryNote']))<span class="m-enote" title="本人メモ：{{ $m['entryNote'] }}">メモ</span>@endif
                {{-- 「仮」を押すと確定にする（2026-12-17 小沼さん「仮をクリックしたら確定みたいな感じ」）。
                     アサインの行が無い補ったDの行（mirrorOnly）は保存できないので押せない札のまま。 --}}
                @if ($m['status'] === '仮')
                  @if ($mSwap && $c['canEdit'])<span class="st kari kari-btn" role="button" tabindex="0" title="押すと「確定」にします" onclick="ecsSheetConfirmKari(this)">仮</span>@else<span class="st kari">仮</span>@endif
                @endif
                </span>
                {{-- 編集モードでは名前も直せる（2026-10-05 baba要望「名前を入れたら変更できない」）。
                     別の社員を選ぶ＝入れ替え（役割・担当・巡回・備考は引き継ぐ）／「外す」＝この人を外す。
                     ⚠ 入れ替え先は空き行と同じく社員だけ（スタッフは日別ボードで希望を見ながら入れる）。
                     Dの行にも出す（2026-11-17 小沼さん）。以前は「ここで外すと案件側の写しから元のDが戻る」ので出していなかったが、
                     2026-11-12 から写しがアサインを追いかける（DirectorSync::queueRefresh）ので、その理由は無くなった。 --}}
                @if ($mSwap)
                {{-- 名前を少し打つと候補が出る（2026-11-11 小沼さん）。候補は #sheetEmpList（画面に1つ）。 --}}
                <span class="m-swapname"><input class="m-swapin" type="text" list="sheetPickList" placeholder="{{ $m['name'] }}" data-oldname="{{ $m['name'] }}" title="別の人に入れ替える（名前を打つと候補が出ます。この案件の希望者が上）" autocomplete="off" onfocus="ecsSheetFillPick(this)" onchange="ecsSheetSwapMember(this)"><button type="button" class="m-out" title="この人を外す" onclick="ecsSheetSwapMember(this, true)">✕</button></span>
                @endif
              </span>
              <span class="c-p">
                <span class="pos-badge {{ $m['roleCode'] === 'D' ? 'd' : ($m['pos'] === '—' ? 'none' : '') }}">{{ $m['pos'] }}</span>
                <select class="m-edit m-role" title="役割（選ぶと保存）" onchange="ecsSheetSave(this,'role',this.value)">
                  {{-- 決まった役割を空には戻せない（保存側が今の役割を残す決まり）＝選べないようにする。 --}}
                  <option value="" @disabled($m['roleCode'] !== '')>—</option>
                  @foreach ($roleOptions as $code => $label)
                    <option value="{{ $code }}" {{ $m['roleCode'] === $code ? 'selected' : '' }}>{{ $code }}</option>
                  @endforeach
                </select>
                {{-- 兼任（サブ役割）＝1人で2役（例：D兼OP）。人数は1人のまま。
                     保存先は assignments.role2＝日別ボード・案件別アサイン・ピックアップの「＋兼任」と同じ欄（2026-12-10 小沼さん）。
                     補ったD行（mirrorOnly）はアサインの行が無く保存できないので出さない。 --}}
                @if (($m['roleCode2'] ?? '') !== '')<span class="m-kenin">兼{{ $m['roleCode2'] }}</span>@endif
                @if (empty($m['mirrorOnly']))
                <select class="m-edit m-role2" title="兼任（1人で2役こなすときに選ぶ・選ぶと保存）" onchange="ecsSheetSave(this,'role2',this.value)">
                  <option value="">兼任なし</option>
                  @foreach ($roleOptions as $code => $label)
                    <option value="{{ $code }}" {{ ($m['roleCode2'] ?? '') === $code ? 'selected' : '' }}>兼{{ $code }}</option>
                  @endforeach
                </select>
                @endif
              </span>
              <span class="c-jn">
                @if ($m['note'] !== '' || $m['patrol'] !== null)<span class="m-tag">{{ $m['note'] }}@if ($m['patrol'] !== null) {{ $m['note'] !== '' ? ' ' : '' }}巡{{ $m['patrol'] }}@endif</span>@endif
                <input class="m-edit m-note" list="sheetNoteOpts" placeholder="担当" value="{{ $m['note'] }}" title="担当メモ（軍師/サポ等・入力で保存）" onchange="ecsSheetSave(this,'note',this.value)">
                <input class="m-edit m-patrol" type="number" min="0" placeholder="巡" value="{{ $m['patrol'] ?? '' }}" title="巡回数（入力で保存）" onchange="ecsSheetSave(this,'patrol',this.value)">
              </span>
              <span class="c-rm">
                {{-- この人ひとりへの備考（自由記述・2026-08-21 baba）。保存先は assignments.remark＝
                     日別ボード／ピックアップ／エントリー一覧の「備考（一言）」と同じ欄なので、どこで書いても同期する。 --}}
                @if ($m['remark'] !== '')<span class="m-remark-tag">{{ $m['remark'] }}</span>@endif
                <input class="m-edit m-remark" type="text" placeholder="備考" value="{{ $m['remark'] }}" title="この人への備考（入力すると保存されます）" onchange="ecsSheetSave(this,'remark',this.value)">
              </span>
            </div>
          @elseif ($line['kind'] === 'dispatch')
            @php $d = $line['d']; @endphp
            {{-- 派遣（会社への依頼）。⚠ 状況・色・説明文はサーバーで作ったものをそのまま使う
                 （正本＝App\Support\DispatchRows。画面ごとに組み立て直すと言葉が食い違う）。 --}}
            <div class="mrow mblk dsp {{ !empty($d['cancelled']) ? 'off' : '' }}" title="{{ $d['tip'] ?? '' }}">
              {{-- 派遣は人数ぶんのNO（例：3〜12）。キャンセルはNOを使わない＝「—」。 --}}
              <span class="c-no">@if ($line['no'] === null)—@elseif ($line['noEnd'] > $line['no'])<span class="no-range">{{ $line['no'] }}<br>〜{{ $line['noEnd'] }}</span>@else{{ $line['no'] }}@endif</span>
              <span class="c-nm">{{ $d['agency'] }}<span class="emp">派遣{{ $d['count'] }}名</span></span>
              <span class="c-p"><span class="pos-badge">{{ $d['role'] !== '' ? $d['role'] : '—' }}</span></span>
              <span class="c-jn"><span class="ecs-dsp-st {{ $d['cls'] ?? 'asked' }}">{{ $d['status'] }}</span></span>
              <span class="c-rm"></span>
            </div>
          @else
            @php $s = $line['s']; @endphp
            {{-- まだ人が決まっていない枠（2026-09-28 baba要望）。
                 「ここはOP」「IKUSAマスト」「派遣でOK」を、人を決める前に書いておく場所。
                 ⚠ 人を入れるのは名前の欄から（保存先は assignments＝今までどおり）。 --}}
            @include('partials.sheet_slot_row', ['c' => $c, 'no' => $line['no'], 's' => $s])
          @endif
          @endforeach
          {{-- 空いている行。編集モードでは、ここに書くと新しい枠になる。 --}}
          @for ($n = $used; $n < $c['blockRows']; $n++)
            @include('partials.sheet_slot_row', ['c' => $c, 'no' => $n + 1, 's' => null])
          @endfor
          {{-- 巡回の合計（2026-12-07 小沼さん「スプシのアサイン表みたいに」）。
               スプシと同じく、メンバー欄のすぐ下の行・巡回の列に合計を出す。チーム数があれば「/20 あと12不足」。
               数えるのは人が入っている行だけ（枠だけの行は入れない＝まだ誰も回っていないため）。巡回を直すとJSで数え直す。 --}}
          @php
            $pSum = 0;
            foreach ($c['blockLines'] as $line) {
                if ($line['kind'] === 'member') { $pSum += \App\Support\PatrolCount::of($line['m']['patrol'] ?? null, $line['m']['note'] ?? ''); }
            }
            $pTeams = (int) ($c['teams'] !== '' ? $c['teams'] : 0);
          @endphp
          <div class="mblk patrol-sum" data-teams="{{ $pTeams }}">
            <span class="c-no"></span><span class="c-nm">巡回 合計</span><span class="c-p"></span>
            <span class="c-jn"><b class="ps-num">{{ $pSum }}</b></span>
            <span class="c-rm ps-rest {{ $pTeams > 0 ? ($pSum < $pTeams ? 'under' : 'ok') : '' }}">@if ($pTeams > 0)/ {{ $pTeams }}チーム{{ $pSum < $pTeams ? '（あと'.($pTeams - $pSum).'不足）' : ($pSum > $pTeams ? '（'.($pSum - $pTeams).'多い）' : '（ちょうど）') }}@endif</span>
          </div>
        </div>

      </div>
    @endforeach
  </div>
</div>
@endif

{{-- 担当メモ入力の候補（軍師/サポ 等）。編集モードの入力欄が参照する。 --}}
<datalist id="sheetNoteOpts">
  @foreach ($noteOptions as $opt)<option value="{{ $opt }}">@endforeach
</datalist>

@endsection

@push('scripts')
<script>
  // 担当/巡回/役割の保存先（日別ボードと同じ quickToggle を再利用）とCSRFトークン。
  window.ECS_QUICK_URL = '/entries/assign';
  window.ECS_CSRF = @json(csrf_token());
</script>
{{-- 社員の名前の選択肢（拠点ごと・いま見ている拠点が上）。画面に1回だけ置き、✎編集 を押したカードの選択欄に写す（2026-11-11）。
     他拠点の社員も入れられる（新入社員の研修など・2026-09-28）。 --}}
@php
  // 同じ名前の人がいるときだけ「名前（拠点）」にして見分ける。
  $empAll = collect($employeeGroups)->flatMap(fn ($g) => collect($g['people'])->map(fn ($e) => $e + ['office' => $g['office']]));
  $dupNames = $empAll->countBy('name')->filter(fn ($k) => $k > 1)->keys()->all();
  $labelOf = fn ($e) => in_array($e['name'], $dupNames, true) ? $e['name'].'（'.$e['office'].'）' : $e['name'];
  $empLabel = $empAll->mapWithKeys(fn ($e) => [$labelOf($e) => $e['id']]);
  // D枠の候補（2026-11-30）＝いま見ている拠点のイベプラが上（その中は入社日の古い順）→ ほかの拠点のイベプラ → それ以外。
  // ⚠ 名前の表記は sheetEmpList と同じ（$labelOf）＝ID探し（ECS_SHEET_EMP）がそのまま使える。
  $firstOffice = $employeeGroups[0]['office'] ?? '';
  $dirLabels = $empAll->values()->map(fn ($e, $i) => $e + ['i' => $i])
    ->sortBy(fn ($e) => [
      ! empty($e['planner']) ? ($e['office'] === $firstOffice ? 0 : 1) : 2,
      ! empty($e['planner']) && $e['office'] === $firstOffice ? (($e['hire'] ?? '') !== '' ? $e['hire'] : '9999') : '',
      $e['i'],
    ])
    ->map($labelOf)->values();
@endphp
<datalist id="sheetEmpList">@foreach ($empLabel as $label => $id)<option value="{{ $label }}"></option>@endforeach</datalist>
{{-- メンバーの名前の欄（空き行・入れ替え）の候補＝社員＋スタッフ（2026-12-10 小沼さん）。
     中身は欄を押したときに JS（ecsSheetFillPick）が「そのカードの希望者 → 社員 → ほかのスタッフ」の順で入れる。 --}}
@php
  $staffAll = collect($staffGroups)->flatMap(fn ($g) => collect($g['people'])->map(fn ($e) => $e + ['office' => $g['office'], 'type' => 'staff']));
  $pickAll = $empAll->map(fn ($e) => $e + ['type' => 'emp'])->concat($staffAll)->values();
  $pickDup = $pickAll->countBy('name')->filter(fn ($k) => $k > 1)->keys()->all();
  $pickLabelOf = fn ($e) => in_array($e['name'], $pickDup, true) ? $e['name'].'（'.$e['office'].($e['type'] === 'emp' ? '・社員' : '').'）' : $e['name'];
  $pickRows = $pickAll->map(fn ($e) => [$e['id'], $pickLabelOf($e), $e['type'] === 'emp' ? 1 : 0])->values();
@endphp
<datalist id="sheetPickList"></datalist>
<script>window.ECS_SHEET_PICK = @json($pickRows);</script>
<datalist id="sheetDirList">@foreach ($dirLabels as $label)<option value="{{ $label }}"></option>@endforeach</datalist>
<script>window.ECS_SHEET_EMP = @json($empLabel);</script>
@verbatim
<script>
  // 打った名前 → 社員ID（候補 #sheetEmpList と同じ表記・window.ECS_SHEET_EMP）。見つからなければ空。
  function ecsSheetEmpId(name) {
    var map = window.ECS_SHEET_EMP || {};
    name = (name || '').trim();
    if (map[name]) return map[name];
    // 空白の有無の違いは同じ人とみなす（「西本 蓮太郎」と「西本蓮太郎」）
    var flat = name.replace(/[\s　]+/g, '');
    for (var k in map) { if (k.replace(/[\s　]+/g, '') === flat) return map[k]; }
    return '';
  }
  // メンバーの名前の欄（空き行・入れ替え）の候補を、押したカードに合わせて入れ直す（2026-12-10 小沼さん）。
  // 並び＝そのカードの希望者（エントリー or その日〇）→ 社員 → ほかのスタッフ。すでにこのカードに入っている人は出さない。
  // ⚠ 名前の表記は window.ECS_SHEET_PICK の2番目（同じ名前の人は「名前（拠点）」）＝ecsSheetPickId と同じ。
  function ecsSheetFillPick(inp) {
    var list = document.getElementById('sheetPickList');
    var rows = window.ECS_SHEET_PICK || [];
    if (!list) return;
    var card = inp.closest('.acard');
    var wish = {}, inCard = {};
    ((card && card.getAttribute('data-wish')) || '').split(',').forEach(function (id, i) { if (id) wish[id] = i + 1; });
    if (card) card.querySelectorAll('.mrow[data-staff]').forEach(function (r) { inCard[r.getAttribute('data-staff')] = 1; });
    var esc = window.ecsEsc;
    var top = [], emp = [], rest = [];
    rows.forEach(function (r) {
      var id = String(r[0]);
      if (inCard[id]) return;
      if (wish[id]) top.push(r);
      else if (r[2]) emp.push(r);
      else rest.push(r);
    });
    top.sort(function (a, b) { return wish[String(a[0])] - wish[String(b[0])]; });
    var opt = function (r, note) { return '<option value="' + esc(r[1]) + '" label="' + esc(note) + '"></option>'; };
    list.innerHTML = top.map(function (r) { return opt(r, '★希望'); }).join('')
      + emp.map(function (r) { return opt(r, '社員'); }).join('')
      + rest.map(function (r) { return opt(r, 'スタッフ'); }).join('');
  }
  // 打った名前 → 人のID（社員＋スタッフ・window.ECS_SHEET_PICK）。見つからなければ空。
  function ecsSheetPickId(name) {
    var rows = window.ECS_SHEET_PICK || [];
    name = (name || '').trim();
    var flat = name.replace(/[\s　]+/g, '');
    for (var i = 0; i < rows.length; i++) { if (rows[i][1] === name) return String(rows[i][0]); }
    for (var j = 0; j < rows.length; j++) { if (String(rows[j][1]).replace(/[\s　]+/g, '') === flat) return String(rows[j][0]); }
    return '';
  }
  // 案件カードを「編集モード」に切り替える（役割/担当/巡回の入力欄を出す）。
  function ecsSheetToggleEdit(btn) {
    var card = btn.closest('.acard');
    if (!card) return;
    card.classList.toggle('editing');
    btn.textContent = card.classList.contains('editing') ? '完了' : '✎編集';
    // 「完了」を押したとき、案件の項目（運営人数・時間など）を直していたら画面を読み直す
    // （2026-11-27 小沼さん「運営人数変えても保存されない」）。
    // ⚠ 保存はできていたが、ふつうの表示（数字・上の「◯/◯名」・黄色い空き枠）が古いまま残り、
    //   保存されていないように見えていた。読み直せば全部そろう。
    // ⚠ 保存の通信が終わる前に読み直すと保存が途中で切れるので、終わるまで待つ。
    if (!card.classList.contains('editing') && card.getAttribute('data-dirty') === '1') {
      btn.textContent = '保存中…';
      var tries = 0;
      (function wait() {
        if (ecsSheetPending > 0 && tries++ < 100) { setTimeout(wait, 100); return; }
        ecsSheetReload(btn);
      })();
    }
  }
  // いま走っている「案件の項目の保存」の数（0になるまで読み直しを待つ）。
  var ecsSheetPending = 0;
  // メンバー・枠の保存も「完了」で読み直す目印を付ける（2026-12-03 小沼さん「アサイン表に書いたやつ、更新しないとすぐに反映されない」）。
  // ⚠ 以前は案件の項目だけが目印を付けていて、担当・備考・空き枠に書いたものは「完了」しても古い表示のままだった。
  // 返り値＝保存が終わったら呼ぶ関数（読み直しを待つ数を減らす）。
  // finish(false)＝保存できなかった（書いた文字を残す目印を付ける）／finish(true)＝1マスだけ直しているときは「保存しました」を出す。
  function ecsSheetMarkSaving(row, inp) {
    var card = row && row.closest('.acard');
    if (card) card.setAttribute('data-dirty', '1');
    ecsSheetPending++;
    if (inp) inp.ecsUnsaved = false;
    var done = false;
    return function (ok) {
      if (done) return;
      done = true;
      ecsSheetPending = Math.max(0, ecsSheetPending - 1);
      if (ok === false) { if (inp) inp.ecsUnsaved = true; if (card) card.setAttribute('data-save-err', '1'); }
      else if (ok && inp && inp.closest('.one') && window.ecsToast) window.ecsToast('保存しました', true);
    };
  }
  // 変更したメンバーの役割/担当/巡回を assignments に保存する（送ったキーだけ更新）。
  function ecsSheetSave(inp, field, value, dirChecked) {
    var row = inp.closest('.mrow');
    if (!row) return;
    // ⚠ 役割（兼任も）をDにしたとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。
    //   キャンセルなら選ぶ前の役割に戻して、保存しない。正本＝App\Support\DirectorExperience。
    if ((field === 'role' || field === 'role2') && value === 'D' && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(row.getAttribute('data-staff'), row.getAttribute('data-project')).then(function (ok) {
        if (ok) { ecsSheetSave(inp, field, value, true); return; }
        var prev = inp.getAttribute('data-saved');
        if (prev === null) {   // まだこの画面で保存していない＝開いたときの値に戻す
          prev = '';
          for (var i = 0; i < inp.options.length; i++) { if (inp.options[i].defaultSelected) prev = inp.options[i].value; }
        }
        inp.value = prev;
      });
      return;
    }
    if (field === 'role' || field === 'role2') inp.setAttribute('data-saved', value);   // キャンセルで戻す先
    var finish = ecsSheetMarkSaving(row, inp);
    var body = {
      project_id: row.getAttribute('data-project'),
      staff_id: row.getAttribute('data-staff'),
      action: 'assign',
      status: row.getAttribute('data-status') || '仮'
    };
    body[field] = value;
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        finish(!!(res && res.ok));
        if (!(res && res.ok)) alert('保存に失敗しました。' + (res && res.message ? '\n' + res.message : ''));
        settle();
      })
      .catch(function () { finish(false); alert('通信エラーで保存できませんでした。'); settle(); });
    // Dの確認の窓で「はい」を押すと、その時点でマスは閉じている＝保存のあとにここから取り直す。
    function settle() { if (dirChecked) ecsSheetOneSettle(inp.closest('.mrow.mblk > span'), [inp]); }
  }

  // 「仮」を押す＝その人を確定にする（2026-12-17 小沼さん）。
  // ⚠ status だけ送る（役割は空で送ると今の役割のまま・担当/巡回/備考/兼任は送らないので消えない＝サーバー側の決まり）。
  function ecsSheetConfirmKari(badge) {
    var row = badge.closest('.mrow');
    if (!row || badge.getAttribute('data-busy')) return;
    var nm = row.querySelector('.nm-dep');
    if (!confirm((nm ? nm.textContent.trim() + ' さんを' : 'この人を') + '「確定」にします。よろしいですか？')) return;
    badge.setAttribute('data-busy', '1');
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: row.getAttribute('data-project'), staff_id: row.getAttribute('data-staff'), action: 'assign', status: '確定' })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        badge.removeAttribute('data-busy');
        if (!(res && res.ok)) { alert('確定にできませんでした。' + (res && res.message ? '\n' + res.message : '')); return; }
        row.setAttribute('data-status', '確定');   // このあと役割などを直しても仮に戻さないため
        badge.remove();
        try { if (window.ecsToast) window.ecsToast('確定にしました', true); } catch (e) {}
      })
      .catch(function () { badge.removeAttribute('data-busy'); alert('通信エラーで確定にできませんでした。'); });
  }

  // まだ人が決まっていない「枠」を保存する（2026-09-28 baba要望）。
  // ⚠ はじめて書いたときはサーバー側で枠が作られる。返ってきたIDを行に覚えさせて、
  //   2回目からは同じ枠を直す（覚えないと、1マスごとに別の枠ができてしまう）。
  // ⚠ 全部空にすると枠ごと消える（サーバー側）。そのときはIDも消す。
  // 枠ごと消す（イベプラの印・ポジション・担当・備考ごと・2026-11-11 小沼さん）。
  function ecsSheetDeleteSlot(btn) {
    var row = btn.closest('.mrow');
    if (!row || !confirm('この枠を消します（イベプラの印・ポジション・担当・備考ごと）。よろしいですか？')) return;
    btn.disabled = true;
    fetch('/assign-sheet/slot', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: row.getAttribute('data-project'), slot_id: row.getAttribute('data-slot'), field: 'delete', value: '' })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (!(res && res.ok)) { btn.disabled = false; alert('消せませんでした。' + (res && res.message ? '\n' + res.message : '')); return; } ecsSheetReload(btn); })
      .catch(function () { btn.disabled = false; alert('通信エラーで消せませんでした。'); });
  }
  function ecsSheetSaveSlot(inp, field, value) {
    var row = inp.closest('.mrow');
    if (!row) return;
    var finish = ecsSheetMarkSaving(row, inp);
    // ⚠ 前の保存の返事（枠のID）を待ってから送る。待たないと、続けて書いたときに枠が2つできる（2026-12-25）。
    row.ecsSlotJob = (row.ecsSlotJob || Promise.resolve()).then(function () {
    var slotId = row.getAttribute('data-slot') || null;
    return fetch('/assign-sheet/slot', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({
        project_id: row.getAttribute('data-project'),
        slot_id: slotId,
        field: field,
        value: value,
        // 自動の空き枠（「FC 空き」「D未定」）に備考を書いたら、その役割の枠として残す（2026-12-03 小沼さん）。
        role: slotId ? undefined : (row.getAttribute('data-role') || undefined)
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.ok) row.setAttribute('data-slot', res.slot_id || '');
        finish(!!(res && res.ok));
        if (!(res && res.ok)) alert('保存に失敗しました。' + (res && res.message ? '\n' + res.message : ''));
      })
      .catch(function () { finish(false); alert('通信エラーで保存できませんでした。'); });
    });
  }

  // 空いている行の「＋社員」から社員を入れる（2026-09-28 baba要望）。
  // ⚠ 保存先は今までどおり assignments（/entries/assign）＝誰がアサインされているかの正本は1つ。
  // ⚠ 入れると行の並びが変わる（ポジション順に並べ直す）ので、保存できたら画面を開き直す。
  function ecsSheetAddMember(sel, dirChecked) {
    var row = sel.closest('.mrow');
    if (!row || !sel.value.trim()) return;
    // D枠は社員だけ（sheetDirList）／ほかの空き行は社員＋スタッフ（sheetPickList・2026-12-10）。
    var isD = sel.classList.contains('d-addname');
    var id = isD ? ecsSheetEmpId(sel.value) : ecsSheetPickId(sel.value);
    if (!id) { alert('「' + sel.value + '」は' + (isD ? '社員' : '') + '名簿に見つかりません。候補から選んでください。'); sel.value = ''; return; }
    // ⚠ Dの枠に入れるとき、その人がこのコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。キャンセルなら入れない。
    if (row.getAttribute('data-role') === 'D' && !dirChecked && window.ecsConfirmDirector) {
      sel.disabled = true;
      window.ecsConfirmDirector(id, row.getAttribute('data-project')).then(function (ok) {
        sel.disabled = false;
        if (ok) ecsSheetAddMember(sel, true); else sel.value = '';
      });
      return;
    }
    sel.disabled = true;
    fetch(window.ECS_QUICK_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({
        project_id: row.getAttribute('data-project'),
        staff_id: id,
        action: 'assign',
        status: '仮',
        // 必要ポジションの自動の空き枠なら、その役割で入れる（2026-11-11）。ふつうの空き行は役割なし（今までどおり）。
        role: row.getAttribute('data-role') || undefined,
        // 書いてある枠（ポジション・担当・備考・イベプラの印）に入れたら、その中身を人に引き継いで枠を消す
        // （2026-12-03 小沼さん。サーバーがやる＝日別ボードから入れても同じになる）。
        slot_id: row.getAttribute('data-slot') || undefined
      })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!(res && res.ok)) {
          sel.disabled = false; sel.value = '';
          alert('入れられませんでした。' + (res && res.message ? '\n' + res.message : ''));
          return;
        }
        // 手で作った枠（Dのイベプラ待ち・備考を書いた枠など）は、サーバーが人に引き継いで消している（slot_id・2026-12-03）。
        // ⚠ 以前はDの枠だけ画面から消していた。消さないと「D決め」に「イベプラ待ち」が残る／同じ役の行が2つ並ぶ。
        ecsSheetReload(sel);
      })
      .catch(function () { sel.disabled = false; sel.value = ''; alert('通信エラーで入れられませんでした。'); });
  }

  // 名前の入れ替え・外す（2026-10-05 baba要望）。
  // ⚠ 入れ替えは「新しい人を入れる → 元の人を外す」の順（先に外すと、失敗したとき誰もいなくなる）。
  // ⚠ 役割・担当・巡回・備考は行の入力欄から引き継ぐ。新しい人は「仮」から始める（本人に確かめていないため）。
  // ⚠ 並び順が変わるので、保存できたら画面を開き直す。
  function ecsSheetSwapMember(el, remove) {
    var row = el.closest('.mrow');
    var wrap = el.closest('.m-swapname');
    var sel = wrap ? wrap.querySelector('.m-swapin') : el;   // 名前の入力欄（候補つき・2026-11-11）
    if (!row || !sel) return;
    var val = remove ? '__remove' : ecsSheetPickId(sel.value);   // 社員＋スタッフ（2026-12-10）
    if (!remove && !sel.value.trim()) return;
    if (!val) { alert('「' + sel.value + '」は名簿に見つかりません。候補から選んでください。'); sel.value = ''; return; }
    var pid = row.getAttribute('data-project');
    var oldId = row.getAttribute('data-staff');
    var oldName = sel.getAttribute('data-oldname') || '';
    if (val === oldId) { sel.value = ''; return; }
    var reset = function () { sel.disabled = false; sel.value = ''; };
    var post = function (body) {
      return fetch(window.ECS_QUICK_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
        body: JSON.stringify(body)
      }).then(function (r) { return r.json(); });
    };
    var unassignOld = function () {
      return post({ project_id: pid, staff_id: oldId, action: 'unassign' });
    };

    if (val === '__remove') {
      if (!confirm(oldName + ' さんをこの案件から外します。よろしいですか？')) { reset(); return; }
      sel.disabled = true;
      unassignOld()
        .then(function (res) {
          if (!(res && res.ok)) { reset(); alert('外せませんでした。' + (res && res.message ? '\n' + res.message : '')); return; }
          ecsSheetReload(row);
        })
        .catch(function () { reset(); alert('通信エラーで外せませんでした。'); });
      return;
    }

    var newName = sel.value.trim();
    // すでにこの案件に入っている人を選んだら止める（そのまま進むと、その人の役割が上書きされる）。
    var card = row.closest('.acard');
    if (card && card.querySelector('.mrow[data-staff="' + CSS.escape(val) + '"]')) {
      reset(); alert(newName + ' さんは、この案件にもう入っています。'); return;
    }
    if (!confirm(oldName + ' さん → ' + newName + ' さんに入れ替えます。よろしいですか？')) { reset(); return; }

    var pick = function (cls) { var el = row.querySelector(cls); return el ? el.value : ''; };
    sel.disabled = true;
    // ⚠ Dの行の入れ替え＝新しい人がDになる。このコンテンツ未経験なら先に確かめる（2026-12-15 小沼さん）。キャンセルなら入れ替えない。
    var needDirCheck = (pick('.m-role') === 'D' || pick('.m-role2') === 'D') && window.ecsConfirmDirector;
    (needDirCheck ? window.ecsConfirmDirector(val, pid) : Promise.resolve(true)).then(function (ok) {
    if (!ok) { reset(); return; }
    post({
      project_id: pid, staff_id: val, action: 'assign', status: '仮',
      role: pick('.m-role'), role2: pick('.m-role2'), note: pick('.m-note'), patrol: pick('.m-patrol'), remark: pick('.m-remark')
    })
      .then(function (res) {
        if (!(res && res.ok)) { reset(); alert('入れ替えられませんでした。' + (res && res.message ? '\n' + res.message : '')); return; }
        return unassignOld().then(function (res2) {
          if (!(res2 && res2.ok)) alert(newName + ' さんは入りましたが、' + oldName + ' さんを外せませんでした。画面を開き直して確かめてください。');
          ecsSheetReload(row);
        });
      })
      .catch(function () { reset(); alert('通信エラーで入れ替えられませんでした。画面を開き直して確かめてください。'); });
    });
  }

  // 「D枠を作る（イベプラ）」＝Dの枠だけ先に立てる。人はD決めの画面で決める。
  function ecsSheetAddDirectorSlot(btn) {
    var card = btn.closest('.acard');
    var pid = card && card.getAttribute('data-project');
    if (!pid) return;
    btn.disabled = true;
    fetch('/assign-sheet/director-slot', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: pid })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!(res && res.ok)) { btn.disabled = false; alert('作れませんでした。' + (res && res.message ? '\n' + res.message : '')); return; }
        ecsSheetReload(btn);
      })
      .catch(function () { btn.disabled = false; alert('通信エラーで作れませんでした。'); });
  }

  // 案件の各項目（時間・人数・文字・はい/いいえ）を projects に保存する（送ったキーだけ更新）。
  function ecsSheetSaveProject(inp, field, value) {
    var card = inp.closest('.acard');
    var pid = card && card.getAttribute('data-project');
    if (!pid) return;
    card.setAttribute('data-dirty', '1');   // 「完了」で読み直す目印
    inp.ecsUnsaved = false;
    ecsSheetPending++;
    var done = false;
    function finish() { if (!done) { done = true; ecsSheetPending = Math.max(0, ecsSheetPending - 1); } }
    fetch('/assign-sheet/project', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: pid, field: field, value: value })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!(res && res.ok)) { card.setAttribute('data-save-err', '1'); inp.ecsUnsaved = true; }   // 読み直しで「保存しました」を出さない目印
        else if (window.ecsGearForget) window.ecsGearForget(pid, field);   // 車・音響を変えた＝前の押さえの印はもう当てにならない
        finish();
        if (!(res && res.ok)) { alert('保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); return; }
        var oneRow = inp.closest('.pe-row.one');
        if (oneRow && window.ecsToast) window.ecsToast('保存しました', true);
        // 備考は、ふつうの表示も赤・太字つきで書き直す（開き直さなくても見た目が合うように）。
        if (field === 'note' && window.ecsRichNote) {
          var row = inp.closest('.pe-row');
          var read = row && row.querySelector('.pe-read');
          if (read) read.innerHTML = value.trim() !== '' ? window.ecsRichNote(value.trim()) : '<span class="unfilled">未入力</span>';
        }
        // 備考の長さが変わったら「▼開く」を出すかどうかも見直す。
        if (field === 'note' && window.ecsSheetNoteMoreInit) { try { ecsSheetNoteMoreInit(); } catch (e) {} }
      })
      .catch(function () { card.setAttribute('data-save-err', '1'); inp.ecsUnsaved = true; finish(); alert('通信エラーで保存できませんでした。'); });
  }

  // 実施形態を選び直したら保存して読み直す（2026-12-09）＝日付の色・請求書の目安まで新しい形態でそろえる。
  // field を渡すと確度（yomi）なども同じ動きで保存する（2026-12-25）。
  function ecsSheetSaveFormat(sel, field) {
    var card = sel.closest('.acard');
    var pid = card && card.getAttribute('data-project');
    if (!pid) return;
    sel.disabled = true;
    fetch('/assign-sheet/project', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: pid, field: field || 'format', value: sel.value })
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!(res && res.ok)) { back(); alert('保存に失敗しました。' + (res && res.message ? '\n' + res.message : '')); return; }
        ecsSheetReload(sel);
      })
      .catch(function () { back(); alert('通信エラーで保存できませんでした。'); });
    // 保存できなかったら、選ぶ前の表示に戻す（変わったように見せない）。
    function back() {
      sel.disabled = false;
      for (var i = 0; i < sel.options.length; i++) { if (sel.options[i].defaultSelected) sel.selectedIndex = i; }
    }
  }

  // 社員を名前で選ぶ欄（物品担当・2026-11-30）。打った名前を社員IDに直して保存する。
  // 空＝担当なし。名簿に無い名前は保存せず、元の名前に戻す。
  function ecsSheetSaveEmp(inp, field) {
    var typed = (inp.value || '').trim();
    var id = '';
    if (typed !== '') {
      id = ecsSheetEmpId(typed);
      if (!id) {
        alert('「' + typed + '」は社員名簿に見つかりません。候補から選んでください。');
        inp.value = inp.getAttribute('data-cur') || '';
        return;
      }
    }
    inp.setAttribute('data-cur', typed);
    ecsSheetSaveProject(inp, field, id);
  }

  // 移動・音響のチェックを付け外ししたら、選んでいるものを「+」でつないで保存する（2026-11-09）。
  function ecsSheetPick(cb, field) {
    var box = cb.closest('.pick-pop');
    if (!box) return;
    var vals = [];
    box.querySelectorAll('input[type="checkbox"]').forEach(function (c) { if (c.checked) vals.push(c.value); });
    var sum = box.querySelector('summary');
    if (sum) sum.textContent = vals.length ? vals.join('＋') : (box.getAttribute('data-none') || '選ぶ');
    ecsSheetSaveProject(cb, field, vals.join('+'));
  }

  // 進行チェック（ダブチェ／概要／引継／台本）。いつでも押せて、押したらすぐ保存＋色を変える（2026-12-15）。
  // ⚠ 保存できなかったらチェックと色を元に戻して知らせる＝押したつもりで残っていない、を防ぐ。
  function ecsSheetToggleChip(cb, field) {
    var chip = cb.closest('.chip-ck');
    var card = cb.closest('.acard');
    var pid = card && card.getAttribute('data-project');
    if (!pid) return;
    var on = cb.checked;
    chip.classList.toggle('on', on);
    function undo(msg) {
      cb.checked = !on; chip.classList.toggle('on', !on);
      alert('チェックを保存できませんでした。' + (msg ? '\n' + msg : '') + '\nもう一度押してください。');
    }
    fetch('/assign-sheet/project', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ project_id: pid, field: field, value: on ? '1' : '0' })
    })
      .then(function (r) { return r.json().catch(function () { return null; }); })
      .then(function (res) { if (!(res && res.ok)) undo(res && res.message); })
      .catch(function () { undo('通信エラー'); });
  }

  // ===== カードごとの「💬 コピー」（案件一覧のチャットワーク用書き出しと同じ書き方・2026-12-07 小沼さん）=====
  // カードの data-chat（開いた時点の内容）から文章を作る。
  // 1案件ぶんの文章。小沼さんがチャットワークで送っている形そのまま（2026-12-07）：
  //   見出し → ・の行 → メンバー： → ・備考。空の項目も行は残し「未定」と書く（備考だけ「特になし」）。
  function ecsChatLines(p) {
    var t = function (v) { return (v === null || v === undefined) ? '' : String(v).trim(); };
    var u = function (v) { return t(v) || '未定'; };   // 空なら「未定」
    var mem = (p.members || []).map(function (m) { return m.name + (m.pos ? '(' + m.pos + ')' : '') + (m.kari ? '[仮]' : ''); });
    var times = function (arr) { return arr.some(function (v) { return t(v); }) ? arr.map(u).join('～') : '未定'; };
    var people = (t(p.guests) ? t(p.guests) + '名' : '') + (t(p.teams) ? '（' + t(p.teams) + 'チーム）' : '');
    return [
      '【' + (t(p.date) || '日付未定') + '】' + (t(p.content) || '（案件名なし）'),
      '・集合/解散/拘束：' + times([p.meet, p.leave]) + (t(p.span) ? '（' + t(p.span) + '）' : ''),
      '・入場/開始/終了：' + times([p.enter, p.evStart, p.evEnd]),
      '・人数：' + u(people),
      '・運営人数：' + u(p.need) + (p.lack > 0 ? '（不足' + p.lack + '名）' : ''),
      '・会場：' + u(p.place),
      '・集合形式：' + u(p.assembly),
      '・営業：' + u(p.sales),
      '・メンバー：' + u(mem.join('、')),
      '・備考：' + (t(p.note) ? t(p.note).replace(/\s*\n\s*/g, ' ') : '特になし'),
    ];
  }
  // カードの「💬 コピー」：その案件1件を、詳しい版＋メンバーの文章にしてコピーする。
  // 巡回の合計を数え直す（2026-12-07）。人の入っている行（data-staff あり）の巡回欄だけ足す。
  // 1人ぶんの巡回の数（正本 App\Support\PatrolCount と同じ決め）：巡回欄が空なら、担当欄の「4」「巡4」も数える。
  function ecsPatrolOf(patrol, note) {
    if (String(patrol).trim() !== '') return Math.max(0, parseInt(patrol, 10) || 0);
    var n = String(note || '').replace(/[０-９]/g, function (d) { return String.fromCharCode(d.charCodeAt(0) - 0xFEE0); }).trim();
    var m = n.match(/^(巡回?)?\s*(\d+)\s*回?$/);
    return m ? parseInt(m[2], 10) : 0;
  }
  function ecsPatrolSum(card) {
    var row = card && card.querySelector('.patrol-sum');
    if (!row) return;
    var sum = 0;
    card.querySelectorAll('.mrow[data-staff]').forEach(function (r) {
      var p = r.querySelector('.m-patrol'), n = r.querySelector('.m-note');
      sum += ecsPatrolOf(p ? p.value : '', n ? n.value : '');
    });
    row.querySelector('.ps-num').textContent = sum;
    var teams = parseInt(row.dataset.teams || '0', 10) || 0;
    var rest = row.querySelector('.ps-rest');
    rest.classList.remove('under', 'ok');
    if (teams > 0) {
      rest.textContent = '/ ' + teams + 'チーム' + (sum < teams ? '（あと' + (teams - sum) + '不足）' : (sum > teams ? '（' + (sum - teams) + '多い）' : '（ちょうど）'));
      rest.classList.add(sum < teams ? 'under' : 'ok');
    }
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('.mrow[data-staff] .m-patrol, .mrow[data-staff] .m-note')) ecsPatrolSum(e.target.closest('.acard'));
  });

  function ecsCardCopy(btn) {
    var card = btn.closest('.acard');
    var text = '';
    try { text = ecsChatLines(JSON.parse(card.getAttribute('data-chat') || '{}')).join('\n'); } catch (e) { return; }
    var done = function () {
      var old = btn.textContent;
      btn.textContent = '✓ コピーしました';
      setTimeout(function () { btn.textContent = old; }, 1800);
    };
    var fallback = function () {
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      try { if (document.execCommand('copy')) done(); } catch (e) {}
      document.body.removeChild(ta);
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback);
    else fallback();
  }
  // 検索ボックス（コンテンツ・顧客）と「人数が足りない案件だけ」で、カードを出し分ける。
  // サーバーで作ったカードを画面側で見せ隠しするだけ（開き直し不要で軽い）。
  function ecsSheetFilter() {
    // 空白は抜いて比べる（人の名前の「姓 名」の間の空白を気にせず探せるように・2026-11-09）。
    var q = window.ecsNoSama(document.getElementById('sheetSearch').value || '').replace(/[\s　]+/g, '').toLowerCase();
    var shortOnly = document.getElementById('sheetShort').checked;
    var cards = document.querySelectorAll('#sheetRow .acard');
    var shown = 0;
    cards.forEach(function (el) {
      var okText = !q || (el.getAttribute('data-search') || '').indexOf(q) >= 0;
      var okShort = !shortOnly || el.getAttribute('data-short') === '1';
      var show = okText && okShort;
      el.style.display = show ? '' : 'none';
      if (show) shown++;
      // 探した人の名前に色を付ける（どこに入っているか一目で分かるように）。
      // ⚠ 見るのは名前の文字（.nm-dep）だけ。.c-nm の中には入れ替え用の社員プルダウンが隠れていて、
      //   textContent で見ると社員全員の名前が入る＝関係ない行まで当たっていた（2026-11-09 小沼さん指摘）。
      el.querySelectorAll('.mblk .c-nm .m-nm-read').forEach(function (nm) {
        var dep = nm.querySelector('.nm-dep');
        var t = ((dep ? dep.textContent : '') || '').replace(/[\s　]+/g, '').toLowerCase();
        nm.classList.toggle('nm-hit', !!q && t.indexOf(q) >= 0);
      });
    });
    var s = document.getElementById('sheetShown');
    if (s) s.textContent = shown;
  }
  // ===== 読み込み直しても、見ていた場所に戻す（2026-11-11 小沼さん「編集したら最初に戻る」） =====
  // 社員を入れる・入れ替える・D枠を足すと画面を読み込み直す。その前に「どこを見ていたか（縦・横のスクロール）」
  // 「✎編集中のカード」「検索の文字・人数不足だけ」を覚えておき、開き直したら元に戻す。
  // ⚠ 同じURL（同じ月・拠点）のときだけ戻す。覚えるのはこのタブの中だけ（sessionStorage）。
  var ECS_SHEET_POS = 'ecsSheetPos';
  function ecsSheetReload(el) {
    try {
      var box = document.querySelector('.sheet-scroll');
      var q = document.getElementById('sheetSearch');
      var sh = document.getElementById('sheetShort');
      sessionStorage.setItem(ECS_SHEET_POS, JSON.stringify({
        url: location.pathname + location.search,
        wy: window.scrollY,
        sx: box ? box.scrollLeft : 0,
        sy: box ? box.scrollTop : 0,
        editing: Array.prototype.map.call(document.querySelectorAll('.acard.editing'), function (c) { return c.getAttribute('data-project'); }),
        q: q ? q.value : '',
        short: sh ? sh.checked : false
      }));
    } catch (e) {}
    // ⚠ ページをまるごと読み直すと、一度いちばん上に戻ってから元の位置へ飛ぶので画面が大きく揺れる
    //   （2026-12-17 小沼さん「保存したら画面がぐわんぐわんうごく」）。
    //   → 裏で同じページを取ってきて、カードの並び（#sheetRow）だけ差し替える。スクロールの箱はそのまま＝位置が動かない。
    //   うまくいかないときだけ、今までどおり読み直す（下の location.reload）。
    // ⚠ 保存はもう終わっている（呼ぶのは保存できたあとだけ）。描き直しを待たずに、すぐ「保存しました」を出す
    //   （2026-12-17 小沼さん「閉じても保存されてるかわからない」）。
    var card = el && el.closest ? el.closest('.acard') : null;
    if (card) card.removeAttribute('data-dirty');   // ここから先に付いた目印＝取り直しを始めたあとの変更
    var failed = card && card.getAttribute('data-save-err') === '1';   // 保存できなかったものがある（理由はもう出している）
    try { if (!failed && window.ecsToast) window.ecsToast('保存しました', true); } catch (e) {}
    // 取り直すのは、さわったカード1枚だけ（月まるごとは重い・2026-12-17）。分からないときは月まるごと。
    var pid = card ? card.getAttribute('data-project') : '';
    (pid && !ecsSheetNeedAll ? ecsSheetSoftReloadOne(pid) : ecsSheetSoftReload()).catch(function () { location.reload(); });
  }
  // 裏で取ってきている間に、別の欄を押して入力を始めていたら差し替えない（打っている途中の文字が消えるため）。
  // 目印（data-dirty）を付けておき、その欄を閉じたとき・「完了」を押したときに取り直す。
  var ecsSheetNeedAll = false;
  var ECS_ONE = '.pe-row.one, .mrow.mblk > .one';   // いま1か所だけ開いている所（案件の項目の行／メンバー行のマス）
  function ecsSheetTyping(st) {
    var kept = (st && st.editing) || [], hit = false;
    document.querySelectorAll('#sheetRow .acard').forEach(function (c) {
      var changed = c.getAttribute('data-dirty') === '1' && !c.classList.contains('editing');
      if (!changed && !c.querySelector(ECS_ONE) && !(c.classList.contains('editing') && kept.indexOf(c.getAttribute('data-project')) < 0)) return;
      c.setAttribute('data-dirty', '1'); hit = true;
    });
    return hit;
  }
  // カード1枚だけ取り直して差し替える（サーバーの ?only=案件ID）。
  // その月から外れた（日付を別の月にした）・並び順が変わった（No.がずれた）ときは、月まるごとに切りかえる。
  function ecsSheetSoftReloadOne(pid) {
    var url = location.pathname + (location.search ? location.search + '&' : '?') + 'only=' + encodeURIComponent(pid);
    var sel = '#sheetRow .acard[data-project="' + pid + '"]';
    return fetch(url, { headers: { 'Accept': 'text/html' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var fresh = doc.querySelector(sel);
        var cur = document.querySelector(sel);
        if (!fresh || !cur || fresh.getAttribute('data-no') !== cur.getAttribute('data-no')) return ecsSheetSoftReload();
        var st = null;
        try { st = JSON.parse(sessionStorage.getItem(ECS_SHEET_POS) || 'null'); sessionStorage.removeItem(ECS_SHEET_POS); } catch (e) {}
        var box = document.querySelector('.sheet-scroll');
        var sx = box ? box.scrollLeft : 0, sy = box ? box.scrollTop : 0, wy = window.scrollY;
        // 取りに行ったあとに直したものがある＝取ってきた中身は古い。差し替えず、その変更のほうの取り直しに任せる。
        if (cur.getAttribute('data-dirty') === '1' || cur.querySelector(ECS_ONE) || (cur.classList.contains('editing') && ((st && st.editing) || []).indexOf(pid) < 0)) {
          cur.setAttribute('data-dirty', '1');
          return;
        }
        cur.outerHTML = fresh.outerHTML;
        if (window.ecsGearApply) window.ecsGearApply(pid);   // 車・音響の印は後から足しているので、付け直す
        // 上の「人数が足りない案件だけ（◯）」の数は、画面のカードを数え直す（1枚しか取ってきていないため）。
        var n2 = document.getElementById('sheetShortN');
        if (n2) n2.textContent = document.querySelectorAll('#sheetRow .acard[data-short="1"]').length;
        try {
          if (st && (st.editing || []).indexOf(pid) >= 0) {
            var card = document.querySelector(sel);
            var btn = card && card.querySelector('[onclick*="ecsSheetToggleEdit"]');
            if (btn && !card.classList.contains('editing')) ecsSheetToggleEdit(btn);
          }
        } catch (e) {}
        try { ecsSheetFilter(); } catch (e) {}
        try { ecsSheetNoteMoreInit(); } catch (e) {}
        if (box) { box.scrollLeft = sx; box.scrollTop = sy; }
        window.scrollTo(0, wy);
      });
  }
  function ecsSheetSoftReload() {
    return fetch(location.href, { headers: { 'Accept': 'text/html' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var fresh = doc.getElementById('sheetRow');
        var cur = document.getElementById('sheetRow');
        if (!fresh || !cur) throw new Error('no sheetRow');
        var st = null;
        try { st = JSON.parse(sessionStorage.getItem(ECS_SHEET_POS) || 'null'); sessionStorage.removeItem(ECS_SHEET_POS); } catch (e) {}
        var box = document.querySelector('.sheet-scroll');
        var sx = box ? box.scrollLeft : 0, sy = box ? box.scrollTop : 0, wy = window.scrollY;
        if (ecsSheetTyping(st)) { ecsSheetNeedAll = true; return; }
        ecsSheetNeedAll = false;
        cur.innerHTML = fresh.innerHTML;
        if (window.ecsGearApply) window.ecsGearApply();
        // 上の「人数が足りない案件だけ（◯）」の数も新しくする。
        var n1 = doc.getElementById('sheetShortN'), n2 = document.getElementById('sheetShortN');
        if (n1 && n2) n2.textContent = n1.textContent;
        // 入れ替え候補（この案件の希望者が上）も新しくする。
        var m = html.match(/window\.ECS_SHEET_PICK = ([\s\S]*?);<\/script>/);
        if (m) { try { window.ECS_SHEET_PICK = JSON.parse(m[1]); } catch (e) {} }
        // 編集中だったカードは編集のまま・絞り込みもそのまま。
        try {
          ((st && st.editing) || []).forEach(function (id) {
            var card = document.querySelector('.acard[data-project="' + CSS.escape(id) + '"]');
            var btn = card && card.querySelector('[onclick*="ecsSheetToggleEdit"]');
            if (btn && !card.classList.contains('editing')) ecsSheetToggleEdit(btn);
          });
        } catch (e) {}
        try { ecsSheetFilter(); } catch (e) {}
        try { ecsSheetNoteMoreInit(); } catch (e) {}
        if (box) { box.scrollLeft = sx; box.scrollTop = sy; }
        window.scrollTo(0, wy);
      });
  }
  // 更新・開き直しでも、同じ月・同じ拠点なら見ていた位置（横・縦のスクロール）と絞り込みに戻す（2026-12-17 小沼さん「開いてた画面にもどってほしい」）。
  // ⚠ ブラウザはページ全体の位置は覚えるが、表の枠（.sheet-scroll）の中の位置は覚えない＝自分で覚える。このタブの中だけ（sessionStorage）。
  var ECS_SHEET_KEEP = 'ecsSheetKeep';
  function ecsSheetViewKey() {
    var m = document.querySelector('.month-sel'), o = document.querySelector('input[name="office"]');
    return (m ? m.value : '') + '|' + (o ? o.value : '');
  }
  window.addEventListener('pagehide', function () {
    try {
      var box = document.querySelector('.sheet-scroll');
      var q = document.getElementById('sheetSearch');
      var sh = document.getElementById('sheetShort');
      sessionStorage.setItem(ECS_SHEET_KEEP, JSON.stringify({
        key: ecsSheetViewKey(), wy: window.scrollY,
        sx: box ? box.scrollLeft : 0, sy: box ? box.scrollTop : 0,
        q: q ? q.value : '', short: sh ? sh.checked : false
      }));
    } catch (e) {}
  });
  (function ecsSheetRestore() {
    var st = null, keep = null;
    try { st = JSON.parse(sessionStorage.getItem(ECS_SHEET_POS) || 'null'); sessionStorage.removeItem(ECS_SHEET_POS); } catch (e) {}
    try { keep = JSON.parse(sessionStorage.getItem(ECS_SHEET_KEEP) || 'null'); sessionStorage.removeItem(ECS_SHEET_KEEP); } catch (e) {}
    if (!st || st.url !== location.pathname + location.search) {
      // 保存のあとの読み直しではない＝ふつうの更新・開き直し。同じ月・拠点のときだけ戻す（編集中の状態は戻さない）。
      st = null;
      if (keep) {
        var useKeep = function () { if (keep.key === ecsSheetViewKey()) { st = keep; st.editing = []; return true; } return false; };
        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', function () { if (useKeep()) run(); });
        } else if (useKeep()) { run(); }
      }
      return;
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
    function run() {
      try {
        (st.editing || []).forEach(function (id) {
          var card = document.querySelector('.acard[data-project="' + CSS.escape(id) + '"]');
          var btn = card && card.querySelector('[onclick*="ecsSheetToggleEdit"]');
          if (btn && !card.classList.contains('editing')) ecsSheetToggleEdit(btn);
        });
      } catch (e) {}
      try {
        var q = document.getElementById('sheetSearch');
        var sh = document.getElementById('sheetShort');
        if (q && st.q) q.value = st.q;
        if (sh) sh.checked = !!st.short;
        if (st.q || st.short) ecsSheetFilter();
      } catch (e) {}
      try {
        var box = document.querySelector('.sheet-scroll');
        if (box) { box.scrollLeft = st.sx || 0; box.scrollTop = st.sy || 0; }
        window.scrollTo(0, st.wy || 0);
      } catch (e) {}
    }
  })();
  // ===== 長い備考を開く・たたむ（2026-11-27 小沼さん「備考が長い時開けられるようにしてほしい」） =====
  // 「▼開く」は、備考が枠（68px）におさまらない案件にだけ出す。1件でこけても他の案件は続ける。
  function ecsSheetNoteMoreInit() {
    document.querySelectorAll('.arow.note-row').forEach(function (row) {
      try {
        var read = row.querySelector('.pe-read');
        var btn = row.querySelector('.note-more');
        if (!read || !btn) return;
        if (read.classList.contains('open')) { btn.classList.add('on'); return; }
        btn.classList.toggle('on', read.scrollHeight > read.clientHeight + 2);
      } catch (e) {}
    });
  }
  function ecsSheetNoteToggle(btn) {
    var row = btn.closest('.pe-row');
    var read = row && row.querySelector('.pe-read');
    if (!read) return;
    var open = read.classList.toggle('open');
    btn.textContent = open ? '▲閉じる' : '▼開く';
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ecsSheetNoteMoreInit); else ecsSheetNoteMoreInit();
  // ===== 値を1回押すと、その欄だけ入力に変わる（2026-12-25 馬場さん・🐞28） =====
  // 顧客・時間・人数・会場・備考など、案件の項目の行（.pe-row）だけ。保存は「✎編集」と同じ入力欄・同じ関数。
  // ほかの所を押す・Enter（備考は改行）で閉じる。Esc は、いま打っている文字をやめて閉じる。
  // ⚠ 閉じるのは click のとき。mousedown で閉じると行の高さが変わり、次に押した欄がずれて押せない。
  // ⚠ 直せない案件（他拠点の見るだけなど）は data-can が無い＝何も起きない。
  function ecsSheetOneOpen(row) {
    row.classList.add('one');
    var pop = row.querySelector('.pe-edit details.pick-pop');
    if (pop) pop.open = true;
    var f = row.querySelector('.pe-edit .pe-in') || row.querySelector('.pe-edit summary') || row.querySelector('.m-edit');
    if (!f) return;
    f.focus();
    try { if (f.setSelectionRange) f.setSelectionRange(f.value.length, f.value.length); } catch (x) {}   // 末尾から続けて打てるように（数字の欄は対象外）
    if (f.tagName === 'SELECT' && f.showPicker) { try { f.showPicker(); } catch (x) {} }
  }
  function ecsSheetOneClose(row) {
    if (row.contains(document.activeElement)) document.activeElement.blur();   // 打った分をここで保存に回す
    var inputs = Array.prototype.slice.call(row.querySelectorAll('.pe-in, .pick-list input, .m-edit'));
    // 前に保存できなかった欄は、文字を変えていなくてももう一度保存する。
    inputs.forEach(function (f) { if (f.ecsUnsaved) f.dispatchEvent(new Event('change', { bubbles: true })); });
    row.classList.remove('one');
    ecsSheetOneSettle(row, inputs);
  }
  // 閉じたあと：保存が終わるのを待って、できていればカードを取り直す。できていなければ書いた文字を残す。
  function ecsSheetOneSettle(row, inputs) {
    var card = row && row.closest('.acard');
    if (!card || card.getAttribute('data-dirty') !== '1') return;
    var tries = 0;
    (function wait() {
      if (!card.isConnected || card.getAttribute('data-dirty') !== '1' || card.classList.contains('editing')) return;
      if (ecsSheetPending > 0 && tries++ < 100) { setTimeout(wait, 100); return; }
      // 保存できなかったら、書いた文字を黙って消さない。残すか、やめるかを選んでもらう。
      var bad = inputs.filter(function (f) { return f.ecsUnsaved; });
      if (bad.length && !row.classList.contains('one')) {
        if (confirm('保存できていません。書いた内容を残しますか？\n（OK＝残す。もう一度ほかの所を押すと保存し直します／キャンセル＝元に戻す）')) { row.classList.add('one'); return; }
        bad.forEach(function (f) { f.ecsUnsaved = false; });
      }
      // 続けて別の欄を直している間は待つだけ＝その欄を閉じたときに取り直す。
      if (card.querySelector(ECS_ONE)) return;
      ecsSheetReload(card);
    })();
  }
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t.closest) return;
    document.querySelectorAll(ECS_ONE).forEach(function (row) { if (!row.contains(t)) ecsSheetOneClose(row); });
    var read = t.closest('.acard[data-can="1"] .pe-row .pe-read');
    // メンバー・空き行の「P・巡回・備考」のマス（入力欄があるものだけ。派遣の行などは何も起きない）。
    var cell = read ? null : t.closest('.acard[data-can="1"]:not(.editing) .mrow.mblk > :is(.c-p, .c-jn, .c-rm):not(.one)');
    if (cell && cell.querySelector('.m-edit')) read = cell;
    if (!read || t.closest('a, button, input, select, textarea, label, [onclick]')) return;
    var sel = window.getSelection ? window.getSelection() : null;
    if (sel && !sel.isCollapsed && read.contains(sel.anchorNode)) return;   // 文字をなぞってコピーしているとき
    ecsSheetOneOpen(read === cell ? cell : read.closest('.pe-row'));
  }, true);
  document.addEventListener('focusin', function (e) {
    if (e.target.matches && e.target.matches('.pe-row.one .pe-in, .mrow.mblk > .one .m-edit')) e.target.ecsPrev = e.target.value;
  });
  document.addEventListener('keydown', function (e) {
    var row = e.target.closest ? e.target.closest(ECS_ONE) : null;
    if (!row || e.isComposing || e.keyCode === 229) return;   // 日本語の変換を決める Enter では閉じない
    if (e.key === 'Escape') {
      if (e.target.matches('.pe-in, .m-edit') && e.target.ecsPrev !== undefined) e.target.value = e.target.ecsPrev;
      row.querySelectorAll('.pe-in, .pick-list input, .m-edit').forEach(function (f) { f.ecsUnsaved = false; });   // やめる＝保存し直さない
      ecsSheetOneClose(row);
    } else if (e.key === 'Enter' && e.target.matches('input.pe-in, input.m-edit')) {
      e.preventDefault();
      ecsSheetOneClose(row);
    } else if (e.key === 'Tab') {
      setTimeout(function () { if (row.classList.contains('one') && !row.contains(document.activeElement)) ecsSheetOneClose(row); }, 0);
    }
  });
  // ===== スプシのようにダブルクリックで入力（2026-11-11 小沼さん「名前のところダブルクリックしたら入力できるように」） =====
  // メンバー・空き行をダブルクリックすると、そのカードを ✎編集 にして、押したところの入力欄（名前なら社員の選択欄）を開く。
  // D の行も同じ（2026-11-17）。⚠ アサインの行が無く写しだけで補ったDの行は名前の入力欄が無い＝編集の状態になるだけ。
  document.addEventListener('dblclick', function (e) {
    var row = e.target.closest ? e.target.closest('.acard .mrow.mblk') : null;
    if (!row || e.target.closest('select, input, textarea, button, a')) return;
    var card = row.closest('.acard');
    try {
      if (!card.classList.contains('editing')) {
        var btn = card.querySelector('[onclick*="ecsSheetToggleEdit"]');
        if (btn) ecsSheetToggleEdit(btn);
      }
      var cell = e.target.closest('.mrow.mblk > span') || row.querySelector('.c-nm');
      var field = cell && cell.querySelector('select, input:not([type="hidden"]):not([type="checkbox"]), textarea');
      if (!field) field = row.querySelector('.c-nm select');
      if (field) {
        field.focus();
        if (field.tagName === 'SELECT' && field.showPicker) { try { field.showPicker(); } catch (x) {} }
      }
      if (window.getSelection) window.getSelection().removeAllRanges();   // ダブルクリックで文字が選ばれたのを消す
    } catch (x) {}
  });
</script>
@endverbatim
{{-- 音響・移動（車）のマスの印（2026-12-02 小沼さん「アサイン表は印だけで」）。✅＝カレンダーで押さえ済み／⚠＝押さえていない・断られた。
     表を出したあとに月ぶんまとめて読む（開いた人の鍵）。未連携・読めないときは印を出さないだけ。正本＝App\Support\GearCalendars。 --}}
<script>window.ECS_GEAR_MARKS = { month: @json($selectedMonth), office: @json((string) request()->query('office', '')) };</script>
@verbatim
<style>
  .gear-mark { margin-left: 4px; font-size: 12px; cursor: help; }
</style>
<script>
  (function () {
    var cfg = window.ECS_GEAR_MARKS;
    if (!cfg || !cfg.month || !window.fetch) return;
    fetch('/gear/marks?month=' + encodeURIComponent(cfg.month) + '&office=' + encodeURIComponent(cfg.office || ''), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || !j.ok || !j.marks) return;
        // 音響＝audio-row／車（移動）＝transport-row の見出しに付ける（2026-12-02 車両を足した）
        var sets = [{ marks: (j.kinds && j.kinds.audio) || j.marks, row: '.audio-row', field: 'audio_equipment' }];
        if (j.kinds && j.kinds.vehicle) sets.push({ marks: j.kinds.vehicle, row: '.transport-row', field: 'transport' });
        // 印を付ける。カードを取り直して差し替えたときも呼ぶ（only＝その案件だけ・2026-12-25）。
        window.ecsGearApply = function (only) {
          sets.forEach(function (set) {
            Object.keys(set.marks).forEach(function (pid) {
              if (only && pid !== only) return;
              try {
                var list = set.marks[pid] || [];
                if (!list.length) return;
                var lbl = document.querySelector('.acard[data-project="' + CSS.escape(pid) + '"] ' + set.row + ' .lbl');
                if (!lbl || lbl.querySelector('.gear-mark')) return;
                var ok = list.every(function (m) { return m.ok; });
                // 🔗＝案件がカレンダーの予定とつながっていない（押さえたか分からない）。押さえ忘れの⚠️とは分ける
                var unlinked = list.some(function (m) { return m.unlinked; });
                var s = document.createElement('span');
                s.className = 'gear-mark';
                s.textContent = ok ? '✅' : (unlinked ? '🔗' : '⚠️');   // ⚠️＝色つきの絵文字で出す（⚠だけだと見出しの灰色になって目立たない）
                s.title = list.map(function (m) { return m.title; }).join('\n');
                lbl.appendChild(s);
              } catch (e) { /* 1件の失敗で表を壊さない */ }
            });
          });
        };
        // 車・音響そのものを選び直した案件は、読んだときの印が古い＝開き直すまで出さない（まちがった✅を残さない）。
        window.ecsGearForget = function (pid, field) {
          sets.forEach(function (set) { if (set.field === field) delete set.marks[pid]; });
        };
        window.ecsGearApply();
      })
      .catch(function () { /* 読めないときは印を出さないだけ */ });
  })();
</script>
@endverbatim
@endpush
