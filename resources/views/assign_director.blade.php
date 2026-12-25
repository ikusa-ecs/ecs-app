@extends('layouts.app')
@section('title', 'D決め（ディレクター・カレンダー）')
@section('h1', 'D決め（ディレクター）')
@php($active = 'assign_director')

@push('head')
@verbatim
<style>
    /* ===== D決め（ディレクター・カレンダー）専用スタイル ===== */

    /* 上部の操作バー（月切替） */
    /* ノートPCでも1画面に収めるため、この画面だけ本文の余白を詰める */
    .content { padding: 12px 16px; }
    /* 使い方バナー＝折りたたみ（初期は閉じて縦を節約） */
    .help-note {
      background: var(--warn-soft); border: 1px solid #f6d9a7; color: #8a5a00;
      border-radius: 8px; padding: 6px 12px; margin-bottom: 10px; font-size: 12px; line-height: 1.6;
    }
    .help-note > summary { cursor: pointer; font-weight: 700; list-style: none; }
    .help-note > summary::-webkit-details-marker { display: none; }
    .help-note .help-body { margin-top: 6px; }

    .dir-controls {
      display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
      background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
      padding: 8px 12px; margin-bottom: 10px;
    }
    .month-nav { display: flex; align-items: center; gap: 10px; }
    .month-nav button {
      border: 1px solid var(--line); background: var(--surface-3); color: var(--ink);
      border-radius: 8px; width: 32px; height: 32px; font-size: 16px; cursor: pointer; font-family: inherit;
    }
    .month-nav .mon { font-size: 16px; font-weight: 700; min-width: 110px; text-align: center; }
    .dir-controls .spacer { flex: 1; }
    .dir-controls label.chk { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--ink); cursor: pointer; }
    .btn-save-dir {
      border: 1px solid var(--brand); background: var(--brand-fill); color: #fff;
      border-radius: 8px; padding: 8px 16px; font-size: 13.5px; font-weight: 700;
      cursor: pointer; font-family: inherit;
    }
    .btn-save-dir:hover { filter: brightness(1.05); }
    /* その月ぶんの社員をまとめて確定にするボタン（2026-09-03 baba要望）。
       保存ボタンと見分けがつくよう、青系にしてある。 */
    .btn-fix-month {
      border: 1px solid #2c6ca0; background: #eef4fb; color: #2c6ca0;
      border-radius: 8px; padding: 8px 14px; font-size: 13px; font-weight: 700;
      cursor: pointer; font-family: inherit; white-space: nowrap;
    }
    .btn-fix-month:hover { background: #2c6ca0; color: #fff; }
    .btn-fix-month:disabled { opacity: .5; cursor: default; }

    /* 都度保存の状態表示（2026-09-02）。⚠ 失敗を見落とすと「消えた」に戻るので、失敗だけ赤く強く出す。 */
    .save-state {
      display: inline-flex; align-items: center; gap: 5px;
      border-radius: 999px; padding: 5px 12px; font-size: 12.5px; font-weight: 700;
      border: 1px solid transparent; white-space: nowrap;
    }
    .save-state.ok     { background: #eef7f0; border-color: #cfe6d6; color: #15803d; }
    .save-state.saving { background: #fff7e8; border-color: #f2dcb4; color: #92600a; }
    .save-state.ng     { background: #fdecec; border-color: #f3c0c0; color: #b91c1c; }
    .save-state.ng     { animation: saveBlink 1s steps(1) infinite; }
    @keyframes saveBlink { 50% { background: #fff; } }

    /* 全体：カレンダー（左・広め）＋ 担当バランス集計（右・固定幅） */
    .dir-layout { display: grid; grid-template-columns: 1fr 300px; gap: 16px; align-items: start; }
    @media (max-width: 1080px) { .dir-layout { grid-template-columns: 1fr; } }

    /* ===== カレンダー本体 ===== */
    .cal { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 6px; }
    .cal-dow { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; margin-bottom: 4px; }
    .cal-dow > div { text-align: center; font-size: 12px; font-weight: 700; color: var(--muted); padding: 2px 0; }
    .cal-dow > div.sun { color: var(--danger); }
    .cal-dow > div.sat { color: var(--brand-ink); }
    .cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }

    .cal-cell {
      background: var(--surface-3); border: 1px solid var(--line); border-radius: 10px;
      min-height: 76px; padding: 4px; display: flex; flex-direction: column; gap: 4px;
    }
    .cal-cell.other { background: #f6f1e8; }                 /* 当月外の日は薄く */
    .cal-cell.today { border-color: var(--brand); box-shadow: 0 0 0 2px var(--brand-soft) inset; }
    .cal-cell .c-date { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--ink); }
    .cal-cell.other .c-date { color: var(--muted); }
    .cal-cell .c-date .sun { color: var(--danger); }
    .cal-cell .c-date .sat { color: var(--brand-ink); }
    /* その日の希望休（ディレクター） */
    /* その日の希望休（ディレクター）。⚠ 名前も出すので、折り返せるようにする
       （nowrap のままだとマスからはみ出して、カレンダーの並びが崩れる）。 */
    .c-dayoff { font-size: 9.5px; font-weight: 700; color: #b4530a; background: #fdecd9; border-radius: 5px;
                padding: 1px 5px; line-height: 1.4; overflow-wrap: anywhere; }

    /* 1日の中の案件カード（小） */
    .dcase {
      border: 1px solid var(--line); border-radius: 8px; padding: 4px 5px;
      background: var(--surface-3); display: flex; flex-direction: column; gap: 3px; position: relative;
    }
    .dcase.undecided { border-left: 4px solid var(--warn); background: #fff8ee; }  /* D未定＝決めるべき */
    .dcase.decided   { border-left: 4px solid var(--ok); }                           /* D決定済み */
    /* 大型案件＝金の太枠＋うすい背景で目立たせる */
    .dcase.big { border: 2px solid #e0a800; background: #fffdf2; box-shadow: 0 1px 4px rgba(224,168,0,.18); }
    .dcase.big.undecided { border-left: 5px solid var(--warn); }
    .dcase.big.decided   { border-left: 5px solid var(--ok); }

    .dc-name { font-size: 12px; font-weight: 700; line-height: 1.3; }
    .dcase.big .dc-name { font-size: 13px; }
    .dc-star { color: #e0a800; }
    .dc-content { font-size: 10.5px; font-weight: 700; color: var(--brand-dark); }
    .dc-badges { display: flex; gap: 3px; flex-wrap: wrap; }
    .mini-badge { font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 5px; white-space: nowrap; }
    .mini-badge.big   { background: #fde68a; color: #92600a; }              /* 大型 */
    .mini-badge.real  { background: var(--info-soft); color: var(--info-ink); }
    .mini-badge.long  { background: #fdecd9; color: #b4530a; }
    .mini-badge.online{ background: var(--accent2-soft); color: var(--accent2-ink); }
    .mini-badge.daytype { background: var(--chip-bg); color: #7a6a58; }            /* 予備日/リハ/前日設営 */
    .mini-badge.repeat { background: var(--ok-soft); color: #15803d; }      /* リピート案件 */

    /* 案件の数値情報（参加者・チーム・時間など） */
    .dc-info { font-size: 10px; color: var(--ink); display: flex; flex-wrap: wrap; gap: 2px 8px; }
    .dc-info .need { color: var(--muted); }

    /* メンバー充足のポジションランプ（FC・OPなどのアサイン状況） */
    .dc-pos { display: flex; flex-wrap: wrap; gap: 3px; }
    .plamp { font-size: 9.5px; font-weight: 700; padding: 0 5px; border-radius: 5px; line-height: 1.7; }
    .plamp.ok    { background: var(--ok-soft);     color: #15803d; }
    .plamp.short { background: var(--danger-soft); color: #b91c1c; }
    .plamp.none  { background: var(--chip-bg);            color: #7a6a58; }

    /* D・SD のプルダウン（Dは大きく・色つき／SDは控えめ） */
    .dc-pick { display: flex; flex-direction: column; gap: 3px; margin-top: 1px; }
    .dc-pick .pk { display: flex; align-items: center; gap: 4px; }
    .dc-pick .pk .lbl { font-weight: 700; text-align: center; border-radius: 5px; }
    /* D行＝主役（大きめ・ブランド色） */
    .dc-pick .pk.d-row .lbl { font-size: 11px; width: 26px; color: #fff; background: var(--brand-fill); padding: 2px 0; }
    .dc-pick .pk.d-row select { flex: 1; padding: 4px 6px; border: 1.5px solid var(--brand); border-radius: 6px; font-size: 12px; font-weight: 700; color: var(--brand-dark); font-family: inherit; background: var(--surface-3); min-width: 0; }
    .dc-pick .pk.d-row select.undef { border-color: var(--warn); background: #fffbf3; color: var(--warn-ink); }
    /* SD行＝控えめ（小さめ・グレー） */
    .dc-pick .pk.sd-row .lbl { font-size: 9.5px; width: 26px; color: var(--muted); background: var(--chip-bg); padding: 1px 0; }
    .dc-pick .pk.sd-row select { flex: 1; padding: 2px 5px; border: 1px solid var(--line); border-radius: 6px; font-size: 10.5px; color: var(--muted); font-family: inherit; background: #fbf8f2; min-width: 0; }

    /* 人ごと・その日ごとのメモ（2026-09-02 baba要望／2026-09-03「その日だけ」に変更）。
       社員名を押したときのふきだしに、押した日のメモを出す。 */
    .dp-note {
      display: flex; align-items: flex-start; gap: 6px;
      background: #fdf3e2; border: 1px solid #ecd9b6; border-radius: 8px;
      padding: 6px 8px; margin: 0 0 8px; font-size: 11.5px; line-height: 1.5; color: #8a5a10;
    }
    .dp-note .pn-txt { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .dp-note .pn-empty { color: var(--muted); }
    .dp-note .pn-by { color: var(--muted); font-size: 10.5px; margin-left: 4px; }
    .dp-note .pn-edit {
      border: 1px solid var(--line); background: var(--surface-3); border-radius: 6px;
      padding: 1px 7px; font-size: 12px; cursor: pointer; font-family: inherit; flex-shrink: 0;
    }
    .dp-note .pn-edit:hover { background: var(--surface-hover); }
    /* メモがある人の印（カレンダーのチップ）。押さないと気づけないので小さく出す。 */
    .emp-chip .e-memo { font-size: 9px; flex-shrink: 0; }

    .dc-offwarn { font-size: 9.5px; font-weight: 700; color: #b91c1c; background: var(--danger-soft); border-radius: 5px; padding: 1px 5px; }

    /* ===== 確定案件＝休みタグのように名前だけのチップ。クリックで詳細が開く ===== */
    .dcase.locked-chip {
      display: inline-flex; align-items: center; gap: 4px; width: fit-content; max-width: 100%;
      background: var(--ok-soft); color: #15803d; border: 1px solid #cdeccf; border-radius: 999px;
      padding: 2px 9px; cursor: pointer; position: relative;
    }
    .dcase.locked-chip.big { background: #fbf3d6; color: #92600a; border: 1px solid #ecd9a0; box-shadow: none; }
    .dcase.locked-chip .chip-name { font-size: 11px; font-weight: 700; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dcase.locked-chip .chip-arrow { font-size: 9px; transition: transform .12s; }
    .dcase.locked-chip.open .chip-arrow { transform: rotate(90deg); }
    /* クリックで開く詳細ふきだし */
    .dc-tip {
      display: none; position: absolute; top: 100%; left: 0; z-index: 60;
      width: 230px; margin-top: 4px; background: var(--surface-3); border: 1px solid var(--line);
      border-radius: 10px; box-shadow: 0 8px 24px rgba(60,40,20,.18); padding: 10px 12px;
      font-size: 11.5px; line-height: 1.6; color: var(--ink); cursor: default; text-align: left;
    }
    .dcase.locked-chip.open .dc-tip { display: block; }
    .dc-tip .t-name { font-weight: 700; font-size: 12.5px; margin-bottom: 4px; }
    .dc-tip .t-row { display: flex; gap: 6px; }
    .dc-tip .t-row .k { color: var(--muted); width: 56px; flex-shrink: 0; }
    .dc-tip .t-row .v { font-weight: 600; }
    .dc-tip .t-d  { color: var(--brand-dark); font-weight: 700; }
    .dc-tip .t-sd { color: var(--muted); }
    .dc-tip .t-pos { margin-top: 5px; }

    .cell-empty { font-size: 10px; color: #cbbfae; text-align: center; padding-top: 6px; }

    .agg-note { font-size: 11px; color: var(--muted); margin: 4px 0 6px; line-height: 1.5; }
    /* 合計の行（2026-09-02 baba要望）。人の行と見分けが付くように上に線を引く。 */
    .agg-tbl tr.agg-total td { border-top: 2px solid var(--line); font-weight: 700; background: #faf6ee; }

    /* ===== 担当バランス集計（右パネル・ライブ） ===== */
    .agg-panel { position: sticky; top: 14px; background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; }
    .agg-panel h3 { margin: 0 0 4px; font-size: 14px; }
    .agg-panel .live { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: var(--ok-soft); color: #15803d; margin-bottom: 8px; }
    .agg-panel .live .dot { width: 8px; height: 8px; border-radius: 999px; background: currentColor; }
    table.agg-tbl { width: 100%; border-collapse: collapse; font-size: 12px; }
    table.agg-tbl th, table.agg-tbl td { padding: 5px 4px; border-bottom: 1px solid var(--line); }
    table.agg-tbl th { font-size: 10.5px; color: var(--muted); font-weight: 700; text-align: right; white-space: nowrap; }
    table.agg-tbl th.nm, table.agg-tbl td.nm { text-align: left; font-weight: 600; }
    table.agg-tbl td.num { text-align: right; font-variant-numeric: tabular-nums; }
    table.agg-tbl td.dcnt { font-weight: 700; }
    table.agg-tbl tr.most td.dcnt { color: #b91c1c; }   /* 一番多い人＝偏りに注意 */
    .agg-panel .agg-note { font-size: 11px; color: var(--muted); line-height: 1.6; margin-top: 8px; }
    .agg-bar { height: 5px; background: var(--chip-bg); border-radius: 999px; overflow: hidden; margin-top: 2px; }
    .agg-bar > i { display: block; height: 100%; background: var(--brand-fill); }

    /* ===== 社員主役レイアウト（件数バッジ＋社員チップ＋担当ピッカー）===== */
    .cal-cell .c-date { position: relative; justify-content: space-between; }
    /* 日付の横の件数バッジ（カーソルでその日の案件一覧） */
    .c-count { font-size: 10px; font-weight: 700; color: #fff; background: var(--brand-fill); border-radius: 999px; padding: 0 7px; cursor: default; }
    .c-count.has-undecided { background: var(--warn); }   /* D未定の案件がある日＝橙で注意 */
    /* 「イベプラ待ち」＝アサイン表でD枠だけ立ててある案件の数（2026-09-28 baba要望）。
       D未定のうち「先に決めたいもの」が分かるようにする。 */
    .c-wait { font-size: 10px; font-weight: 700; margin-left: 3px; padding: 0 5px; border-radius: 999px;
      background: var(--warn-soft); color: #b45309; cursor: default; }
    .dt-wait { font-size: 10px; font-weight: 700; margin-left: 5px; padding: 0 5px; border-radius: 4px;
      background: var(--warn-soft); color: #b45309; }
    /* ふきだしの「D未定」（元は JS の style 直書き。黒で色を差し替えられるように札にした・2026-12-02） */
    .day-tip .dt-undef { color: #b45309; }
    /* 巻き取り・ヨミの札（アサイン表の .htag と同じ色・2026-11-17）。D未定でも「巻き取ってもらう案件」「Bヨミ」と分かるように。 */
    .ctag { display: inline-block; font-size: 10px; font-weight: 700; margin-left: 5px; padding: 0 5px; border-radius: 4px; white-space: nowrap; }
    .ctag.takeover { background: #6d28d9; color: #fff; }
    .ctag.yomi { background: #fde68a; color: #7a4a00; }
    /* 件数ふきだし */
    .day-tip {
      /* 件数バッジとの間に余白を入れない＝ふきだしの中の案件名リンクまでカーソルを動かせるようにする
         （4pxでも空くと途中で hover が切れて、ふきだしが消えてしまう・2026-08-21）。 */
      display: none; position: absolute; top: 100%; right: 0; z-index: 70; width: 244px; margin-top: 0;
      background: var(--surface-3); border: 1px solid var(--line); border-radius: 10px; box-shadow: 0 8px 24px rgba(60,40,20,.18);
      padding: 8px 10px; font-size: 11px; line-height: 1.5; color: var(--ink); text-align: left;
    }
    .c-count:hover + .day-tip, .day-tip:hover { display: block; }
    .day-tip .dt-row { padding: 4px 0; border-bottom: 1px dashed var(--line); }
    .day-tip .dt-row:last-child { border-bottom: none; }
    .day-tip .dt-name { font-weight: 700; }
    .day-tip .dt-meta { color: var(--muted); font-size: 10px; }
    .day-tip .dt-dir { color: var(--brand-dark); font-weight: 700; font-size: 10px; }

    /* 社員チップ */
    .emp-list { display: flex; flex-direction: column; gap: 3px; }
    .emp-chip {
      display: flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700;
      padding: 2px 7px; border-radius: 7px; border: 1px solid var(--line); background: var(--surface-3); cursor: pointer;
    }
    .emp-chip:hover { background: var(--brand-soft); }
    .emp-chip.assigned { color: #15803d; border-color: #cdeccf; background: var(--ok-soft); }  /* D/SD担当＝緑 */
    .emp-chip.busy { color: #2c6ca0; border-color: #cfe0f0; background: #eef4fb; }             /* 他ロール(FC等)でアサイン済＝青 */
    .emp-chip.free { color: var(--muted); }                                                         /* 未アサイン＝グレー */
    .emp-chip .e-dot { width: 7px; height: 7px; border-radius: 999px; background: currentColor; flex-shrink: 0; }
    .emp-chip .e-nm { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .emp-chip .e-star { font-size: 10px; flex-shrink: 0; }                                      /* 大型のD/SD/FC＝⭐だけ */
    .emp-chip .e-role { font-size: 9px; font-weight: 700; padding: 0 4px; border-radius: 5px; background: #e3edf7; color: #2c6ca0; flex-shrink: 0; }
    .emp-chip .e-multi { font-size: 9px; font-weight: 700; padding: 0 4px; border-radius: 5px; background: var(--chip-bg); color: #7a6a58; flex-shrink: 0; }
    .emp-chip .e-newbie { font-size: 9px; font-weight: 700; padding: 0 4px; border-radius: 5px; background: #efe6f6; color: var(--accent2-ink); flex-shrink: 0; }
    /* 名前の文字色＝部署（背景＝担当状況、文字色＝部署、で役割を分ける）
       ⚠ カレンダーの社員チップ・「📊 担当バランス」の表・凡例の3か所で同じ色を使う
         （2026-09-16・FBシート No.20）。別々に書くと「同じ人なのに場所で色が違う」になるので、
         `dep-◯◯` を付けた要素の中の `.e-nm` を色づける、という1つの決まりにしてある。
         色を足す・変えるときは、この5行と下の dark の5行だけを直す。 */
    .dep-plan     .e-nm { color: var(--dirlg-orange); }   /* イベプラ＝オレンジ */
    .dep-sales    .e-nm { color: var(--dirlg-indigo); }   /* セールス＝藍 */
    .dep-creative .e-nm { color: var(--dirlg-cre); }      /* クリエイティブ＝緑 */
    .dep-other    .e-nm { color: var(--dirlg-brown2); }   /* その他＝茶（3つ以外をまとめた色） */
    .dep-none     .e-nm { color: var(--dirlg-none); }     /* 所属が未設定 */

    /* 凡例バー（色とマークの意味を常時表示） */
    .dir-legend {
      display: flex; flex-wrap: wrap; gap: 5px 14px; align-items: center;
      background: var(--panel); border: 1px solid var(--line); border-radius: 10px;
      padding: 7px 12px; margin-bottom: 10px; font-size: 11px; color: var(--ink);
    }
    .dir-legend b { color: var(--muted); font-size: 10.5px; }
    .dir-legend > span { display: inline-flex; align-items: center; gap: 4px; }
    .dir-legend .lg-dot { width: 9px; height: 9px; border-radius: 999px; display: inline-block; }
    .dir-legend .lg-dot.green { background: #15803d; }
    .dir-legend .lg-dot.blue  { background: #2c6ca0; }
    .dir-legend .lg-dot.gray  { background: var(--muted); }
    .dir-legend .lg-tag { font-size: 9px; font-weight: 700; padding: 0 4px; border-radius: 5px; }
    .dir-legend .lg-tag.newb  { background: #efe6f6; color: var(--accent2-ink); }
    .dir-legend .lg-tag.multi { background: var(--chip-bg); color: #7a6a58; }
    .dir-legend .lg-tag.role  { background: #e3edf7; color: #2c6ca0; }
    .dir-legend .lg-cnt { font-size: 10px; font-weight: 700; color: #fff; background: var(--brand-fill); border-radius: 999px; padding: 0 6px; }

    /* 担当ピッカー（社員名クリックで開く小窓） */
    .dpick-pop {
      position: fixed; z-index: 200; width: 300px; max-width: calc(100vw - 16px); background: var(--surface-3); border: 1px solid var(--line);
      border-radius: 12px; box-shadow: 0 12px 34px rgba(60,40,20,.24); padding: 11px 12px; font-size: 12px;
      /* 案件が多い日に、小窓が画面の下にはみ出して下の案件が押せなかった（2026-10-02 FB）。
         画面の高さに収めて、中でスクロールさせる。 */
      max-height: calc(100vh - 16px); overflow-y: auto; overscroll-behavior: contain;
    }
    .dpick-pop .dp-count { font-size: 10.5px; color: var(--muted); font-weight: 700; margin: -4px 0 4px; }
    .dpick-pop h4 { margin: 0 0 8px; font-size: 13px; }
    /* 押す直前に「この人の所属」が見えるようにする（2026-09-16・FBシート No.20）。
       ⚠ 名前の文字色は上の dep-◯◯ と同じ決まり。ここに色を書かない。 */
    .dpick-pop h4 .dp-dept { font-size: 10px; font-weight: 700; padding: 1px 5px; border-radius: 5px; background: var(--chip-bg); color: var(--chip-ink); margin-left: 5px; }
    .dpick-pop .dp-case { display: flex; align-items: center; gap: 7px; padding: 6px 0; border-bottom: 1px solid var(--line); }
    .dpick-pop .dp-case:last-of-type { border-bottom: none; }
    .dpick-pop .dp-info { flex: 1; min-width: 0; }
    /* 案件名は「…」で切らずに折り返して全部見せる（2026-10-02 FB「見切れていて、続きがあるのか分からない」）。 */
    .dpick-pop .dp-nm { font-weight: 700; overflow-wrap: anywhere; line-height: 1.35; }
    .dpick-pop .dp-ct { font-size: 10px; color: var(--brand-dark); }
    .dpick-pop .dp-btns { display: flex; gap: 5px; flex-shrink: 0; }
    .dpick-pop .dp-btn { border: 1px solid var(--line); background: #fbf8f2; color: var(--ink); border-radius: 7px; padding: 4px 9px; font-size: 11px; font-weight: 700; cursor: pointer; font-family: inherit; }
    .dpick-pop .dp-btn.d.on { background: var(--brand-fill); color: #fff; border-color: var(--brand); }
    .dpick-pop .dp-btn.sd.on { background: #7a6a58; color: #fff; border-color: #7a6a58; }
    .dpick-pop .dp-btn.fc.on { background: #2c6ca0; color: #fff; border-color: #2c6ca0; }
    .dpick-pop .dp-btn .who { font-size: 8.5px; font-weight: 600; opacity: .85; }
    .dpick-pop .dp-empty { color: var(--muted); padding: 6px 0; }
    .dpick-pop .dp-warn { font-size: 10.5px; color: #b91c1c; font-weight: 700; margin-top: 7px; }
    .dpick-pop .dp-close { margin-top: 9px; text-align: right; }
    .dpick-pop .dp-close button { border: none; background: none; color: var(--brand-ink); cursor: pointer; font-size: 12px; font-family: inherit; }
    /* ===== 黒ベース（2026-09-09）=====
       白い面と茶色の文字を、黒地でも読める色に置き換える。
       ⚠ 色の意味（緑＝D/SD担当／青＝FC等／赤＝注意／金＝大型）は変えない。
       ⚠ 変数（--panel など）の定義は public/ecs/style.css にある。
       ⚠ 凡例の文字色は HTML の style="" に直書きされていて CSS から上書きできないので、
          下の --dirlg-○○ という入れ物を使って、白地と黒地で中身だけ差し替えている。 */
    :root {
      --dirlg-green: #15803d; --dirlg-blue: #2c6ca0; --dirlg-gray: var(--muted);
      --dirlg-gold: #92600a; --dirlg-brown: #7a6a58; --dirlg-purple: var(--accent2-ink);
      --dirlg-orange: #c2410c; --dirlg-indigo: #4338ca; --dirlg-cre: #16a34a;
      --dirlg-brown2: #6e5b49; --dirlg-red: #b91c1c; --dirlg-none: #a3968a;
    }
    html[data-theme="dark"] {
      --dirlg-green: var(--ok-ink); --dirlg-blue: var(--info-ink); --dirlg-gray: var(--muted);
      --dirlg-gold: var(--warn-ink); --dirlg-brown: var(--chip-ink); --dirlg-purple: #b8a6f5;
      --dirlg-orange: #f0913c; --dirlg-indigo: #9db0f5; --dirlg-cre: var(--ok-ink);
      --dirlg-brown2: #c3b3a0; --dirlg-red: var(--danger-ink); --dirlg-none: var(--muted);
    }
    /* 使い方バナー・上部の操作バー */
    html[data-theme="dark"] .help-note { color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .month-nav button { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .month-nav button:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .btn-save-dir { color: #ffffff; }
    html[data-theme="dark"] .btn-fix-month { background: var(--info-soft); color: var(--info-ink); border-color: #2c5070; }
    /* 保存の状態表示（⚠ 失敗の赤い点滅は消さない） */
    html[data-theme="dark"] .save-state.ok     { background: var(--ok-soft); border-color: var(--ok-line); color: var(--ok-ink); }
    html[data-theme="dark"] .save-state.saving { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
    html[data-theme="dark"] .save-state.ng     { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink);
      animation: saveBlinkDark 1s steps(1) infinite; }
    @keyframes saveBlinkDark { 50% { background: var(--danger-line); } }
    /* カレンダーのマス */
    html[data-theme="dark"] .cal-cell { background: var(--panel); }
    html[data-theme="dark"] .cal-cell.other { background: #191c21; }
    html[data-theme="dark"] .c-dayoff { background: var(--warn-soft); color: var(--warn-ink); }
    /* 1日の中の案件カード */
    html[data-theme="dark"] .dcase { background: var(--surface-3); }
    html[data-theme="dark"] .dcase.undecided { background: #2d2716; }
    html[data-theme="dark"] .dcase.big { background: #2e2a1c; box-shadow: 0 1px 4px rgba(224, 168, 0, .25); }
    html[data-theme="dark"] .mini-badge.big    { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .mini-badge.real   { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .mini-badge.long   { background: var(--warn-soft); color: var(--warn-ink); }
    html[data-theme="dark"] .mini-badge.online { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .mini-badge.daytype{ background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .mini-badge.repeat { color: var(--ok-ink); }
    html[data-theme="dark"] .plamp.ok    { color: var(--ok-ink); }
    html[data-theme="dark"] .plamp.short { color: var(--danger-ink); }
    html[data-theme="dark"] .plamp.none  { background: var(--chip-bg); color: var(--chip-ink); }
    /* D・SD のプルダウン */
    html[data-theme="dark"] .dc-pick .pk.d-row .lbl { color: #ffffff; }
    html[data-theme="dark"] .dc-pick .pk.d-row select { background: var(--surface-2); }
    html[data-theme="dark"] .dc-pick .pk.d-row select.undef { background: #2d2716; color: var(--warn-ink); }
    html[data-theme="dark"] .dc-pick .pk.sd-row .lbl { background: var(--chip-bg); }
    html[data-theme="dark"] .dc-pick .pk.sd-row select { background: var(--surface-2); }
    /* その日のメモ */
    html[data-theme="dark"] .dp-note { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
    html[data-theme="dark"] .dp-note .pn-edit { background: var(--surface-3); border-color: var(--field-line); color: var(--ink); }   /* ✎が黒のままだった（2026-12-02） */
    html[data-theme="dark"] .dp-note .pn-edit:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .dc-offwarn { color: var(--danger-ink); }
    /* 確定案件のチップとふきだし */
    html[data-theme="dark"] .dcase.locked-chip { color: var(--ok-ink); border-color: var(--ok-line); }
    html[data-theme="dark"] .dcase.locked-chip.big { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
    html[data-theme="dark"] .dc-tip { background: var(--panel); box-shadow: 0 8px 24px rgba(0, 0, 0, .55); }
    html[data-theme="dark"] .cell-empty { color: var(--muted-dim); }
    /* 日付で見る（2026-10-14）。イベプラ×その月の日付。 */
    .dist-panel { margin-top: 14px; background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; }
    .dist-panel h3 { margin: 0 0 4px; font-size: 14px; }
    .dist-wrap { overflow-x: auto; }
    table.dist { border-collapse: collapse; font-size: 11px; }
    table.dist th, table.dist td { border: 1px solid var(--line); padding: 2px 3px; text-align: center; min-width: 22px; white-space: nowrap; }
    table.dist th.nm, table.dist td.nm { text-align: left; min-width: 80px; position: sticky; left: 0; background: var(--panel); }
    table.dist .we { color: var(--warn); }
    table.dist th.half, table.dist td.half { border-left: 2px solid var(--muted); }
    table.dist th.today { background: var(--brand-fill); color: #fff; }
    /* 前後1週間（2026-10-15）＝いま見ている月の外の日。薄く出す（前半・後半・計には数えない）。 */
    table.dist th.adj, table.dist td.adj { background: var(--surface-2, #f4f1ec); opacity: .75; }
    .dd-d, .dd-sd, .dd-f, .dd-o, .dd-off { display: inline-block; border-radius: 3px; padding: 0 3px; font-weight: 700; font-size: 10.5px; }
    .dd-d { background: var(--brand-fill); color: #fff; }
    .dd-sd { background: var(--brand-soft, var(--ok-soft)); color: var(--ink); border: 1px solid var(--brand); }
    .dd-f { background: var(--ok-soft); color: var(--ink); }
    .dd-o { background: var(--line); color: var(--ink); }
    /* お休み＝「お休み ◯名」と同じ色（2026-10-17 baba「お休みもわかるように」＝薄い灰色の点線では気づけなかった） */
    .dd-off { background: #fdecd9; color: #b4530a; }
    html[data-theme="dark"] .dd-off { background: var(--warn-soft); color: var(--warn-ink); }
    /* 前半・後半・計・Dを名前の横に（2026-10-17 baba「前後半と合計の数字は名前の横に」） */
    table.dist .cnt { font-size: 10.5px; color: var(--muted); font-weight: 400; margin-left: 4px; }
    table.dist .cnt b { color: var(--ink); }
    /* しましま＋マウスの乗った行を色づけ（2026-12-18 小沼さん「一人ひとりの行がわかりにくい」）。
       背景色ではなく内側の影で重ねる＝薄い列（前後の月）・今日の色を消さないため。 */
    table.dist tbody tr:nth-child(even) td { box-shadow: inset 0 0 0 9999px rgba(0,0,0,.05); }
    table.dist tbody tr:hover td { box-shadow: inset 0 0 0 9999px rgba(234,179,8,.22); }
    table.dist tbody tr:hover td.nm { font-weight: 700; }
    table.dist tbody td.nm { cursor: pointer; }
    table.dist tbody tr.sel td { box-shadow: inset 0 0 0 9999px rgba(37,99,235,.20); border-top: 2px solid #2563eb; border-bottom: 2px solid #2563eb; }
    table.dist tbody tr.sel td.nm { font-weight: 700; }
    html[data-theme="dark"] table.dist tbody tr:nth-child(even) td { box-shadow: inset 0 0 0 9999px rgba(255,255,255,.06); }
    html[data-theme="dark"] table.dist tbody tr:hover td { box-shadow: inset 0 0 0 9999px rgba(234,179,8,.25); }
    html[data-theme="dark"] table.dist tbody tr.sel td { box-shadow: inset 0 0 0 9999px rgba(96,165,250,.28); border-top-color: #60a5fa; border-bottom-color: #60a5fa; }
    /* 担当バランス集計（右パネル） */
    html[data-theme="dark"] .agg-tbl tr.agg-total td { background: var(--surface-2); }
    html[data-theme="dark"] .agg-panel .live { color: var(--ok-ink); }
    html[data-theme="dark"] table.agg-tbl tr.most td.dcnt { color: var(--danger-ink); }
    html[data-theme="dark"] .agg-bar { background: var(--chip-bg); }
    /* 件数バッジとふきだし */
    html[data-theme="dark"] .c-count { color: #ffffff; }
    html[data-theme="dark"] .c-count.has-undecided { color: #1b1e24; }   /* 黄土色の地に白は読めない（2026-12-02） */
    html[data-theme="dark"] .day-tip { background: var(--panel); box-shadow: 0 8px 24px rgba(0, 0, 0, .55); }
    /* イベプラ待ち・D未定・ヨミの札（2026-12-02 黒地で濃い橙の文字が沈む／ヨミの黄色い面が浮く分） */
    html[data-theme="dark"] .c-wait,
    html[data-theme="dark"] .dt-wait,
    html[data-theme="dark"] .day-tip .dt-undef { color: var(--warn-ink); }
    html[data-theme="dark"] .ctag.yomi { background: var(--warn-soft); color: var(--warn-ink); }
    /* 社員チップ */
    html[data-theme="dark"] .emp-chip { background: var(--surface-3); }
    html[data-theme="dark"] .emp-chip.assigned { color: var(--ok-ink); border-color: var(--ok-line); }
    html[data-theme="dark"] .emp-chip.busy { color: var(--info-ink); border-color: #2c5070; background: var(--info-soft); }
    html[data-theme="dark"] .emp-chip.free { color: var(--muted); }
    html[data-theme="dark"] .emp-chip .e-role   { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .emp-chip .e-multi  { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .emp-chip .e-newbie { background: var(--accent2-soft); color: #b8a6f5; }
    /* 部署の文字色は --dirlg-◯◯ を見るので、黒地用の上書きは要らない
       （値は上の html[data-theme="dark"] の入れ物で差し替わる・2026-09-16）。 */
    /* 凡例バー */
    html[data-theme="dark"] .dir-legend .lg-dot.green { background: var(--ok-ink); }
    html[data-theme="dark"] .dir-legend .lg-dot.blue  { background: var(--info-ink); }
    html[data-theme="dark"] .dir-legend .lg-dot.gray  { background: var(--muted); }
    html[data-theme="dark"] .dir-legend .lg-tag.newb  { background: var(--accent2-soft); color: #b8a6f5; }
    html[data-theme="dark"] .dir-legend .lg-tag.multi { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .dir-legend .lg-tag.role  { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .dir-legend .lg-cnt { color: #ffffff; }
    /* 担当ピッカー（社員名を押すと開く小窓） */
    html[data-theme="dark"] .dpick-pop { background: var(--panel); box-shadow: 0 12px 34px rgba(0, 0, 0, .6); }
    html[data-theme="dark"] .dpick-pop .dp-btn { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .dpick-pop .dp-btn.d.on { color: #ffffff; }
    html[data-theme="dark"] .dpick-pop .dp-warn { color: var(--danger-ink); }

    /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
       白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
       ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
       ⚠ 既定（ベージュ）の見た目は変えない。 */

    /* 凡例の入れ物（HTML の style="" に直書きされている色）。
       ⚠ 茶色系だけ灰に寄せる。緑・青・赤・紫はそのまま＝意味を消さない。 */
    html[data-theme="orange"] {
      --dirlg-gray: var(--muted);    /* グレー＝未アサイン（茶色みを抜く） */
      --dirlg-gold: var(--ink);    /* ⭐＝大型。金色をやめて、大型の黒枠と同じ濃さにそろえる */
      --dirlg-brown: var(--chip-ink);   /* 掛N＝同日の掛け持ち */
      --dirlg-brown2: #4b5563;  /* その他の部署 */
    }

    /* 件数バッジ＝ふだんは灰、D未定がある日だけ赤。
       ⚠ 前はどちらも橙で、警告になっていなかった。 */
    html[data-theme="orange"] .c-count { background: #6b7280; color: #fff; }
    html[data-theme="orange"] .c-count.has-undecided { background: var(--danger); color: #fff; }
    html[data-theme="orange"] .dir-legend .lg-cnt { background: #6b7280; }

    /* 使い方バナー＝ただの説明なので橙をやめる（橙は「仮」だけに使う） */
    html[data-theme="orange"] .help-note { background: var(--surface-2); border-color: var(--line); color: #4b5563; }

    /* カレンダーの面 */
    html[data-theme="orange"] .cal-cell.other { background: var(--surface-2); }
    html[data-theme="orange"] .cell-empty { color: var(--muted); }
    html[data-theme="orange"] .agg-bar { background: var(--line); }
    html[data-theme="orange"] .agg-tbl tr.agg-total td { background: var(--surface-2); }
    html[data-theme="orange"] .cal-dow > div.sat { color: var(--info-ink); }
    html[data-theme="orange"] .cal-cell .c-date .sat { color: var(--info-ink); }

    /* 大型案件＝金色をやめて黒い太枠で目立たせる（⭐はそのまま残す） */
    html[data-theme="orange"] .dcase.big { border: 2px solid #1f2328; background: var(--surface-3); box-shadow: none; }
    html[data-theme="orange"] .dc-star { color: var(--ink); }
    html[data-theme="orange"] .mini-badge.big { background: #1f2328; color: #fff; }
    /* 確定＋大型のチップ＝面は緑（確定）のまま、枠だけ黒くして大型を示す */
    html[data-theme="orange"] .dcase.locked-chip.big { background: var(--ok-soft); color: var(--ok-ink); border: 1px solid #1f2328; }

    /* 案件の小バッジ＝面はグレーにそろえ、意味は文字色で出す */
    html[data-theme="orange"] .mini-badge.real    { background: var(--chip-bg); color: var(--info-ink); }
    html[data-theme="orange"] .mini-badge.long    { background: var(--chip-bg); color: var(--warn-ink); }
    html[data-theme="orange"] .mini-badge.online  { background: var(--chip-bg); color: var(--accent2-ink); }
    html[data-theme="orange"] .mini-badge.daytype { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .plamp.none         { background: var(--chip-bg); color: var(--chip-ink); }

    /* D未定＝まだ決めていない（仮）なので橙のまま。白地で読める濃さにそろえる。 */
    html[data-theme="orange"] .dcase.undecided { background: #fff3e6; }
    html[data-theme="orange"] .dc-pick .pk.d-row select.undef { background: #fff3e6; color: #b45309; border-color: #f0c98a; }

    /* SD行・ピッカー＝べた塗りの茶をやめて灰 */
    html[data-theme="orange"] .dc-pick .pk.sd-row .lbl { background: var(--chip-bg); }
    html[data-theme="orange"] .dc-pick .pk.sd-row select { background: var(--surface-2); }
    html[data-theme="orange"] .dpick-pop .dp-btn { background: var(--surface-2); }
    html[data-theme="orange"] .dpick-pop .dp-btn.sd.on { background: #6b7280; color: #fff; border-color: #6b7280; }

    /* 社員チップ（未アサイン・掛け持ち・所属未設定の茶色を抜く） */
    html[data-theme="orange"] .emp-chip:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .emp-chip.free { color: var(--muted); }
    html[data-theme="orange"] .emp-chip .e-multi { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="orange"] .emp-chip.dep-other .e-nm { color: #4b5563; }
    html[data-theme="orange"] .emp-chip.dep-none  .e-nm { color: var(--muted); }
    html[data-theme="orange"] .dir-legend .lg-dot.gray { background: var(--muted); }
    html[data-theme="orange"] .dir-legend .lg-tag.multi { background: var(--chip-bg); color: var(--chip-ink); }

    /* メモ欄のホバー・影（茶色みを抜く） */
    html[data-theme="orange"] .dp-note .pn-edit:hover { background: var(--surface-hover); }
    html[data-theme="orange"] .day-tip { box-shadow: 0 8px 24px rgba(31, 35, 40, .15); }
    html[data-theme="orange"] .dc-tip { box-shadow: 0 8px 24px rgba(31, 35, 40, .15); }
    html[data-theme="orange"] .dpick-pop { box-shadow: 0 12px 34px rgba(31, 35, 40, .18); }
</style>
@endverbatim
@endpush

@section('content')
      @if (session('status'))
        <div class="mock-note" style="background:var(--ok-soft); border-color:var(--ok); color:var(--dirlg-green);">{{ session('status') }}</div>
      @endif

      {{-- 拠点の切替（管理者以上だけ表示。一般社員は自拠点固定＝スイッチは出ない） --}}
      @include('partials.office_switch')
      @if ($officeScope)
        <p class="mock-note" style="background:var(--panel); border-color:var(--line); color:var(--muted);">
          <b>{{ $officeScope }}</b>の案件と社員だけを表示しています（{{ $officeScope }}に共有された他拠点の案件も含みます）。
        </p>
      @endif
@verbatim
      <details class="help-note">
        <summary>📖 この画面の使い方（クリックで開く）</summary>
        <div class="help-body">
          <b>各日に「イベプラの社員」を並べ、名前をクリックして担当（D／SD）を決める画面です。</b>
          日付の横の<b>●件数</b>にカーソルを当てると、その日の案件一覧が出ます。
          社員名をクリック → その日の案件を選び → <b>D</b>／<b>SD</b>／<b>FC</b>を押すと割当（もう一度押すと外せます）。同じ人を同日に複数案件へ兼任もできます。<br>
          <b>SD と FC は何人でも付けられます</b>（2026-09-02 追加。大型案件はコンテンツごとにSDが2名いたりするため）。<b>D は1案件1名</b>です。<br>
          <span style="color:var(--dirlg-green); font-weight:700;">緑＝D/SD担当</span>／<span style="color:var(--dirlg-blue); font-weight:700;">青＝FC等で稼働</span>／<span style="color:var(--dirlg-gray); font-weight:700;">グレー＝未アサイン</span>／<span style="color:var(--dirlg-gold); font-weight:700;">⭐＝大型のD/SD/FC</span>／<span style="color:var(--dirlg-brown); font-weight:700;">掛N＝同日N件の掛け持ち</span>／<span style="color:var(--dirlg-purple); font-weight:700;">新＝新人</span>。
          名前の<b>文字色は部署</b>（<span style="color:var(--dirlg-orange);font-weight:700;">イベプラ</span>・<span style="color:var(--dirlg-indigo);font-weight:700;">セールス</span>・<span style="color:var(--dirlg-cre);font-weight:700;">クリエイティブ</span>・<span style="color:var(--dirlg-brown2);font-weight:700;">その他</span>）＝この文字の色そのものです。
          右上の<b>「＋全社員を表示」</b>を押すと、セールスなど<b>全部の社員</b>が並びます（既定は<b>イベプラだけ</b>）。<br>
          <b>保存ボタンはありません。押したその場で保存されます</b>（2026-09-02 変更。保存の押し忘れで決めた担当が消えていたため）。
          右上に<b>「保存しました ○:○○」</b>と出ていれば保存できています。
          <span style="color:var(--dirlg-red);font-weight:700;">赤い「⚠ 保存できていません」</span>が出たときだけ、<b>「保存し直す」</b>を押してください（保存先＝アサイン台帳）。<br>
          <b>2026-09-01 に変えたところ</b>＝
          ① <b>その日「×」「希望休」を出している方は並べません</b>（マスの下に「お休み ◯名」と出ます）。
          ② <b>他の拠点の方は並べません</b>（以前は、一度この拠点の案件で担当に入ると全部の日に出ていました）。
          ③ <b>すでに担当に入っている方でも、イベプラでなければ並べません</b>。
          変えたいときは<b>「＋全社員を表示」</b>を押してください。担当が外れることはありません（誰が担当かは案件カードの「D:」に出ています）。
          ④ <b>お休みの日なのに担当に入っている方には、赤い「休」の印</b>を出します（いちばん気づきたい間違いなので隠しません）。<br>
          <b>メモ</b>＝社員名を押したふきだしの下に、<b>その日のメモ</b>を書けます（例：10/3 に「大型入ってるからアサインしない」）。
          <b>書いた日にだけ</b>出ます（2026-09-03 変更。以前は全部の日に出ていました）。メモのある日は名前に📝が付きます。<br>
          <b>2026-09-02 に変えたところ</b>＝カレンダーに<b>前の月の終わりと、次の月の最初1週間</b>も出します（前後の予定を見ながら決められるように）。
          薄い色のマスが当月外です。<b>「📊 担当バランス」の数は、いま見ている月ぶんだけ</b>を数えています。
        </div>
      </details>

      <!-- 操作バー -->
      <div class="dir-controls">
        <div class="month-nav">
          <button type="button" onclick="shiftMonth(-1)" title="前の月へ">◀</button>
          <span class="mon" id="monLabel">2026年 7月</span>
          <button type="button" onclick="shiftMonth(1)" title="次の月へ">▶</button>
        </div>
        <div class="spacer"></div>
        <label class="chk"><input type="checkbox" id="showAllEmp" onchange="render()"> ＋全社員を表示（既定はイベプラだけ）</label>
        <!-- 都度保存（2026-09-02 baba要望）。押した瞬間に保存するので、保存ボタンは無い。
             ここは「いま保存できているか」を出すだけの表示。失敗したときだけ再送ボタンを出す。 -->
        <span id="dirSaveState" class="save-state ok">自動保存</span>
        <button type="button" id="dirRetryBtn" class="btn-save-dir" style="display:none;">保存し直す</button>
        <!-- その月ぶんの社員をまとめて確定にする（2026-09-03 baba要望）。
             使う場面＝D決めが終わってOKが出て、セールスにも共有した → その月ぶんを確定にする。
             ⚠ スタッフは触らない（まだ声を掛けていない人の画面に案件が出てしまう）。 -->
        <button type="button" id="fixMonthBtn" class="btn-fix-month"
                title="いま見ている月の「仮」の社員を、まとめて「確定」にします。スタッフは変わりません。">この月の社員を確定</button>
        <!-- この月のDをカレンダーに招待（2026-12-01 小沼さん）。拠点のイベントカレンダーに登録ずみの予定に、Dをゲストで足す（通知なし）。
             正本＝App\Support\DirectorCalendarInvite。押し心地は「この月の社員を確定」と同じ（確認→結果の件数）。 -->
        <button type="button" id="inviteMonthBtn" class="btn-fix-month"
                title="いま見ている月で、カレンダーに登録ずみの案件の予定に、Dをゲストとして足します（Dに通知メールは届きません）。">この月のDをカレンダーに招待</button>
      </div>

      <!-- 凡例（色とマークの意味） -->
      <div class="dir-legend">
        <b>凡例</b>
        <span><span class="lg-dot green"></span>緑＝D/SD担当</span>
        <span><span class="lg-dot blue"></span>青＝他ロール(FC等)でアサイン済</span>
        <span><span class="lg-dot gray"></span>灰＝空き</span>
        <span>⭐＝大型のD/SD/FC</span>
        <span><span class="lg-tag role">FC</span>＝その日の別ロール</span>
        <span><span class="lg-tag newb">新</span>＝新人</span>
        <span><span class="lg-tag multi">掛N</span>＝同日N件の掛け持ち</span>
        <span><span class="lg-cnt">N件（数）</span>＝その日の案件数（カッコ内＝<span style="color:var(--warn);font-weight:700;">D未定の数</span>）</span>
        <b>文字色＝部署</b>
        <span style="color:var(--dirlg-orange);font-weight:700;">イベプラ</span>
        <span style="color:var(--dirlg-indigo);font-weight:700;">セールス</span>
        <span style="color:var(--dirlg-cre);font-weight:700;">クリエイティブ</span>
      </div>
@endverbatim
      <!-- 保存フォーム（JSが dir[案件ID]/sd[案件ID] の hidden を作って送る） -->
      <form id="dirSaveForm" method="POST" action="/assign-director/save" style="display:none;">
        {{-- ⚠ 保存したあと、見ていた月・拠点に戻ってくるための持ち回し（2026-09-02 baba報告）。
             これが無いと、保存のたびに既定の月へ飛ばされる。 --}}
        <input type="hidden" name="ym" id="dirYm" value="">
        {{-- ⚠ 「この月の社員を確定」も同じ拠点で動かすので、JSから読めるようidを付けてある。 --}}
        <input type="hidden" name="office" id="dirOfficeVal" value="{{ $officeScope ?? '' }}">
        @csrf
        {{--
          状態（仮／確定）はこの画面では送らない。
          以前は「仮」を固定で送っていたため、確定済みのD・SD・FCがこの画面で保存し直すたびに
          「仮」へ落ちていた（＝確定が壊れる経路）。送らなければ、既にある行は今の状態を保ち、
          新しく決めた担当だけ「仮」から始まる（サーバー側 AssignDirectorController::save）。
        --}}
        <div id="dirSaveInputs"></div>
      </form>
@verbatim

      <!-- 日付で見る（2026-10-14 baba「新人ページの日付で見るがいい感じだからD決めでもイベプラだけで表で見たい」）。
           イベプラの社員×いま見ている月の日付。D・SD・FC・ほかの役割・お休みを1マスずつ。中身は renderDist() が作る＝押して決めるとすぐ動く。
           2026-10-15 baba要望＝カレンダーの上へ移した＋月の前後1週間も並べる（薄い列・数には入れない）。
           ⚠ この区間は「そのまま出す」ので、Blade のコメント記号は使えない。 -->
      <div class="dist-panel" style="margin:0 0 14px;">
        <h3>🗓 日付で見る（イベプラ）</h3>
        <p class="agg-note"><span class="dd-d">D</span>ディレクター　<span class="dd-sd">SD</span>　<span class="dd-f">FC</span>　<span class="dd-o">他</span>＝OP・MCなど　<span class="dd-off">休</span>＝出勤可能日が×・希望休　数字＝その日の件数　名前の横＝前半（1〜15日）・後半（16日〜）・計・Dの件数（数えるのはD・SD・FC・他。<b>本番の日だけ</b>＝前日設営・リハ日・予備日は、マスに印は出ますが件数には入れません）。<b>薄い列＝前後の月の1週間</b>（前半・後半・計・Dには数えません）</p>
        <div class="dist-wrap" id="distBox"></div>
      </div>

      <div class="dir-layout">
        <!-- カレンダー -->
        <div class="cal">
          <!-- 曜日の見出しは JavaScript で作る（並びが本人の設定＝日曜はじまり／月曜はじまりで変わるため）。
               ⚠ 2026-09-15 まで「月火水木金土日」と直書きしていた＝ほかの画面と並びが食い違っていた。
               ⚠ この区間は「そのまま出す」ので、Blade のコメント記号は使えない。 -->
          <div class="cal-dow" id="calDow"></div>
          <div class="cal-grid" id="calGrid"></div>
        </div>

        <!-- 担当バランス集計（ライブ） -->
        <div class="agg-panel">
          <h3>📊 担当バランス</h3>
          <span class="live"><span class="dot"></span>この画面と連動中</span>
          <!-- ⚠ カレンダーには前後の月の日も出るので、数え方をはっきり書いておく（2026-09-02 baba指示）。 -->
          <p class="agg-note">並べているのは<b>社員だけ</b>です。数えているのは <b>いま見ている月ぶんだけ</b>です（カレンダーに出ている前後の月の日は数えません）。</p>
          <table class="agg-tbl">
            <thead>
              <tr>
                <th class="nm">社員</th>
                <th>D計</th>
                <th title="D・SD・FC・OP・MCなど、この月に担当する全部の数">合計</th>
                <th>大型D</th>
                <th>大型SD</th>
              </tr>
            </thead>
            <tbody id="aggBody"></tbody>
            <!-- 合計（2026-09-02 baba要望）。この月に何件のDが決まっているかが分かる。
                 ⚠ ここはBladeを解釈しない区間なので、コメントもHTMLの形で書くこと
                   （Bladeのコメントで書くと、その文字がそのまま画面に出る。今回それを踏んだ）。 -->
            <tfoot id="aggFoot"></tfoot>
          </table>
          <p class="agg-note">
            この月の担当数です。<b>D計</b>が多い人ほど色が濃く、一番多い人は<span style="color:var(--dirlg-red);font-weight:700;">赤字</span>＝偏りに注意。<br>
            <b>合計</b>＝D・SD・FC に <b>OP・MCなども足した数</b>です（この画面で選べない役割も含みます）。<br>
            ※ <b>合計・D計・大型D・大型SDは、どれも本番の日だけ</b>数えます（前日設営・リハ日・予備日は数えません。合計は 2026-11-20 から）。<br>
            ※ <b>同じ日・同じ会場・同じお客様</b>の案件をかけもちしたときは、<b>1件</b>に数えます（2026-11-20 から。お客様名か会場が空の案件はまとめません）。<br>
            ※ 並べているのは<b>社員だけ</b>です（FCに入っているスタッフは混ぜません）。<br>
            ※ <b>名前の文字色＝所属</b>です（<span class="dep-plan"><b class="e-nm">イベプラ</b></span>／<span class="dep-sales"><b class="e-nm">セールス</b></span>／<span class="dep-creative"><b class="e-nm">クリエイティブ</b></span>／<span class="dep-other"><b class="e-nm">その他</b></span>）。カレンダーの名前と同じ色です。<br>
            ※ 「リアルD」「オンラインD」を含む詳しい集計は <a href="/projects-agg">社員・ディレクター集計</a> にあります。
          </p>
        </div>
      </div>
@endverbatim
@endsection

@push('scripts')
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
<!-- D決めは DB（projects＋people＋assignments）から渡す。DBが空なら下の見本(cases.js)にフォールバック。 -->
<script>
  window.ECS_DIR_CASES   = @json($cases);        // 本物の案件（D/SDは assignments から・ID基準）
  window.ECS_EMPLOYEES   = @json($employees);    // 社員一覧（id・氏名・姓・部署・新人/イベプラ判定）
  window.ECS_DIR_OTHERS  = @json($others ?? []);  // 社員一覧に居ない人（スタッフ等）の名前
  window.ECS_EMP_BUSY    = @json($empBusy);      // 他ロール(FC等)のアサイン状況: {Y-m-d:{社員ID:[role]}}
  window.ECS_EMP_BUSY_MAIN = @json($empBusyMain ?? []); // 上と同じ並びで「本番日の案件か」: {Y-m-d:{社員ID:[true/false]}}
  window.ECS_EMP_BUSY_KEY = @json($empBusyKey ?? []); // 上と同じ並びで「同じ日・同じ会場・同じお客様」の合言葉（無ければ null）
  window.ECS_DIR_USINGDB = @json($usingDb);    // true＝DBの実データを使う（拠点で絞って0件でも見本に戻さない）
  window.ECS_DIR_OFFICE  = @json($officeScope);  // いま絞っている拠点（null＝全拠点）
  window.ECS_DIR_DAYOFF  = @json($dayOff ?? []); // その日お休みの社員 {社員ID:{"Y-M-D":true}}
  {{-- ⚠ メモは「社員ID → 日付 → 中身」の2段（2026-09-03）。1段に戻すと全部の日に同じメモが出る。 --}}
  window.ECS_DIR_NOTES   = @json($personNotes ?? []); // {社員ID:{'2026-10-03':{note,by,at}}}
  window.ECS_CSRF        = '{{ csrf_token() }}';
</script>
@verbatim
<script>
  // ===== 社員一覧（DB優先：id・氏名・姓・部署・新人/イベプラ判定。無ければ見本）=====
  // すべて社員ID基準で扱う（同姓の取り違え防止）。
  // DBの実データを使うかどうか。旗（ECS_DIR_USINGDB）が来ていればそれに従う。
  // ※ 拠点で絞った結果が0人/0件のときに見本データへ戻ってしまうのを防ぐため（見本の名前が出ると誤解を招く）。
  const USING_DB = (window.ECS_DIR_USINGDB !== undefined)
    ? !!window.ECS_DIR_USINGDB
    : !!(window.ECS_EMPLOYEES && window.ECS_EMPLOYEES.length);
  const EMP = USING_DB ? window.ECS_EMPLOYEES : [
    { id:'田中', name:'田中 健一', surname:'田中', department:'イベプラ',     planner:true,  newbie:false },
    { id:'佐藤', name:'佐藤 大輔', surname:'佐藤', department:'イベプラ',     planner:true,  newbie:false },
    { id:'中村', name:'中村 蓮',   surname:'中村', department:'イベプラ',     planner:true,  newbie:true  },
    { id:'山本', name:'山本 萌',   surname:'山本', department:'セールス',     planner:false, newbie:true  },
    { id:'鈴木', name:'鈴木 彩花', surname:'鈴木', department:'セールス',     planner:false, newbie:false },
    { id:'高橋', name:'高橋 直樹', surname:'高橋', department:'クリエイティブ', planner:false, newbie:false },
  ];
  const empById = {};
  EMP.forEach(e => empById[e.id] = e);
  // 名前の引き方。社員一覧 → それ以外の人（スタッフ等）の順に探す。
  // ⚠ ここで見つからないと、S-015 のような番号がそのまま画面に出る。
  const OTHERS = window.ECS_DIR_OTHERS || {};
  function empName(id){
    if (empById[id]) return empById[id].surname;
    if (OTHERS[id]) return OTHERS[id].surname + '（' + OTHERS[id].kind + '）';
    return id || '';
  }

  // 他ロール(FC等)のアサイン状況 {Y-m-d:{社員ID:[role]}}。DBのassignments由来（D/SDは除外済み）。
  const EMP_BUSY = window.ECS_EMP_BUSY || {};
  // その役割（EMP_BUSY の i 番目）が本番日の案件か。印が無いとき（見本データ）は本番あつかい。
  // ⚠ 件数（合計・前半・後半・計）は本番日だけ数える（2026-11-20 小沼さん決定）。マスの印は全部の日に出す。
  const EMP_BUSY_MAIN = window.ECS_EMP_BUSY_MAIN || {};
  function busyIsMain(dateKey, id, i){
    const a = (EMP_BUSY_MAIN[dateKey] || {})[id];
    return !a || a[i] === undefined ? true : !!a[i];
  }
  // 同じ日・同じ会場・同じお客様の合言葉（2026-11-20 小沼さん決定：同じ人がかけもちしても件数は1件）。
  // 正本＝サーバーの App\Support\SameVenueKey。合言葉が無い（お客様名か会場が空）ものは、まとめない。
  const EMP_BUSY_KEY = window.ECS_EMP_BUSY_KEY || {};
  function busySameKey(dateKey, id, i){
    const a = (EMP_BUSY_KEY[dateKey] || {})[id];
    return (a && a[i]) || null;
  }
  // 「この人の、この数え方で、この合言葉は初めてか」を答える箱を作る。
  // 合言葉が無いときはいつも true（＝1件ずつ数える）。kind＝'t'合計・'d'D計 など、数え方ごとに分ける。
  function sameOnce(){
    const seen = {};
    return (id, kind, key) => {
      if (!key) return true;
      const k = id + '|' + kind + '|' + key;
      if (seen[k]) return false;
      seen[k] = true;
      return true;
    };
  }

  // ===== 作業用の案件リスト（DB優先・無ければ見本 cases.js）。dirId/sdId をこの場で書き換える =====
  // 見本(cases.js)は姓文字列でD/SDを持つので、見本IDも姓に揃える（empById のキーも姓）。
  const SRC = USING_DB
    ? window.ECS_DIR_CASES
    : ECS_CASES.filter(c => !c.archived && !c.draft).map(c => ({
        ...c,
        dirId: (c.dir && c.dir !== '未定') ? c.dir : null,
        sdIds: (c.sd  && c.sd  !== 'なし') ? [c.sd] : [],
      }));
  const cases = SRC.map(c => ({
      id:c.id, off:c.off, name:c.name, client:c.client, content:c.content,
      scale:c.scale, format:c.format||'', fmt:c.fmt,
      dirId:c.dirId || null, sdIds: Array.isArray(c.sdIds) ? c.sdIds.slice() : (c.sdId ? [c.sdId] : []),
      fcIds: Array.isArray(c.fcIds) ? c.fcIds.slice() : [],   // FC（複数可・この画面で増減）
      dayType:c.dayType, status:c.status,
      // 2行目に出す札（2026-11-17 小沼さん）。ヨミ＝確定以外だけ／巻き取り＝「大阪が巻き取り」など。見本データには無い＝空。
      yomi:c.yomi || '', takeoverTag:c.takeoverTag || '',
      // 本番日か（2026-11-16 小沼さん決定：人ごとの D・SD の件数は本番日だけ数える）。
      // ⚠ サーバーの印（isMain・正本 EventCount::isMainDay）が無い見本データは日程種別から決める（空＝本番）。
      isMain: (c.isMain !== undefined) ? !!c.isMain : ['', '本番'].includes(String(c.dayType || '').trim()),
      // 同じ日・同じ会場・同じお客様の合言葉（かけもちは件数1件・2026-11-20）。⚠ 詰め替え忘れるとまとまらない。
      sameKey: c.sameKey || null,
      // アサイン表で「D枠を作る（イベプラ）」を押した案件＝イベプラ待ち（2026-09-28）。
      // ⚠ 詰め替えを忘れるとサーバーが渡していても画面に出ない（この画面で何度もやらかしている）。
      plannerWait: !!c.plannerWait,
      guests:c.guests, teams:c.teams, repeat:c.repeat,
      evStart:c.evStart, evEnd:c.evEnd, meet:c.meet, leave:c.leave,
      date:c.date || null,
    }));

  // ===== 日付ユーティリティ =====
  function addDays(n){ const x = new Date(); x.setHours(0,0,0,0); x.setDate(x.getDate()+n); return x; }
  function ymd(d){ return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate(); }
  // 実日付キー（DBの 'Y-m-d' と突き合わせる用。月は1始まり・ゼロ埋め）
  function pad2(n){ return (n < 10 ? '0' : '') + n; }
  function realYmd(d){ return d.getFullYear() + '-' + pad2(d.getMonth()+1) + '-' + pad2(d.getDate()); }

  // ===== 対象の月を決める（案件が一番多い月＝メインの月を自動で選ぶ）=====
  // 最初に出す月。
  // ⚠ 以前は「案件が一番多い月」にしていたが、実データが入ると**過去の月**になり、
  //   画面を開くたび・保存するたびに**8月へ戻ってしまう**（2026-09-02 baba報告）。
  //   ふつうに使うときに見たいのは「今月」なので、既定は今月にする。
  // ⚠ URL に ?ym=2026-10 が付いていればその月（保存したあとに戻ってこられるように）。
  function pickTargetMonth(){
    const q = new URLSearchParams(location.search).get('ym') || '';
    const mm = q.match(/^(\d{4})-(\d{1,2})$/);
    if (mm) {
      const y = Number(mm[1]), m = Number(mm[2]) - 1;
      if (m >= 0 && m <= 11) return { y, m };
    }
    const t = addDays(0);
    return { y: t.getFullYear(), m: t.getMonth() };
  }
  let TARGET = pickTargetMonth();

  // いま見ている月を URL に残す（画面を読み込み直しても同じ月に戻る）。
  // ⚠ 履歴は増やさない（replaceState）＝「戻る」で月が1つずつ戻ると使いにくい。
  function rememberMonth(){
    const p = new URLSearchParams(location.search);
    p.set('ym', TARGET.y + '-' + String(TARGET.m + 1).padStart(2, '0'));
    history.replaceState(null, '', location.pathname + '?' + p.toString());
    const box = document.getElementById('dirYm');
    if (box) box.value = TARGET.y + '-' + String(TARGET.m + 1).padStart(2, '0');
  }
  function monthLabel(){
    const n = cases.filter(inTarget).length;
    document.getElementById('monLabel').textContent =
      TARGET.y + '年 ' + (TARGET.m + 1) + '月' + (n ? '（' + n + '件）' : '（案件なし）');
  }
  // 前後の月へ。案件は全期間ぶん読み込んであるので、通信せずその場で切り替わる。
  function shiftMonth(n){
    const d = new Date(TARGET.y, TARGET.m + n, 1);
    TARGET = { y: d.getFullYear(), m: d.getMonth() };
    rememberMonth();
    monthLabel();
    render();       // カレンダー（中で renderAgg も呼ばれる）
    renderPick();   // 下の「案件を選ぶ」パネル
  }

  // この月の案件だけ対象にしているか
  function inTarget(c){ const d = addDays(c.off); return d.getFullYear() === TARGET.y && d.getMonth() === TARGET.m; }
  // 日付キー(y-m-d) → その日の案件
  // ⚠ ここで当月に絞らない（2026-09-02 baba要望）。カレンダーには前の月の終わりと
  //   **次の月の最初1週間**も出すので、その日の案件も出す必要がある
  //   （9/30のDを決めるとき、10/1が見えないと前後の予定が分からない）。
  // ⚠ **集計（担当バランス）は月単位のまま**（baba指示）。そちらは inTarget で絞っている。
  function dayCases(key){ return cases.filter(c => ymd(addDays(c.off)) === key); }

  // 時間（本番の開始〜終了。無ければ集合〜解散）
  function timeOf(c){
    if (c.evStart && c.evStart !== '—' && c.evEnd && c.evEnd !== '—') return c.evStart + '–' + c.evEnd;
    if (c.meet && c.meet !== '—') return c.meet + '–' + (c.leave && c.leave !== '—' ? c.leave : '');
    return '';
  }

  // ===== その社員のその日の担当状況（色・バッジ用）=====
  // ⚠ ⭐（大型）は D・SD だけでなく **FC でも付ける**（2026-09-18 baba要望）。
  //   大型の日はFCも手が空かないので、⭐が無いと「空いている人」に見えてしまう。
  // ⚠ 掛N（count）はこれまでどおり D・SD だけ。FCまで数えると意味が変わる。
  function empDayInfo(empId, dcs){
    let count = 0, big = false;
    dcs.forEach(c => {
      const isBig = c.scale === '大型';
      if (c.dirId === empId) { count++; if (isBig) big = true; }
      if ((c.sdIds || []).includes(empId)) { count++; if (isBig) big = true; }
      if ((c.fcIds || []).includes(empId) && isBig) big = true;
    });
    return { count, big };
  }

  // その日にマスへ並べる社員。既定は **イベプラだけ**（2026-08-26 baba要望。
  // 以前は「新人」も部署に関係なく並んでいた）。「＋全社員を表示」を押したときだけ全員。
  // ⚠ ただし その日すでに D/SD/FC に入っている人と、他の役割で稼動中の人は消さない。
  //   消すと「担当に入っているのに画面に居ない」状態になり、外すこともできなくなる。
  // いま絞っている拠点（null／空＝全拠点）。
  const DIR_OFFICE = (window.ECS_DIR_OFFICE || '');
  // その社員が「いま見ている拠点の人」か。
  // ⚠ 事務所が空の人は東京として扱う（名簿・案件と同じ決まり。サーバー側の OfficeScope と同じ）。
  function sameOffice(e){
    if (!DIR_OFFICE) return true;                       // 全拠点表示なら全員が対象
    const o = (e.office || '').trim();
    if (o === DIR_OFFICE) return true;
    return o === '' && DIR_OFFICE === '東京';           // 未設定は東京あつかい
  }
  // その日お休み（×／希望休）の社員か。
  // ⚠ この画面はこれまで出勤可能日をまったく見ていなかった（休みの人がふつうに並んでいた）。
  const DAYOFF = window.ECS_DIR_DAYOFF || {};
  function isDayOff(id, y, m, d){
    const k = y + '-' + (m + 1) + '-' + d;
    return !!(DAYOFF[id] && DAYOFF[id][k]);
  }

  function shownEmployees(dcs, busyMap, showAll, y, m, d){
    const inUse = new Set();
    dcs.forEach(c => {
      if (c.dirId) inUse.add(c.dirId);
      (c.sdIds || []).forEach(id => inUse.add(id));
      (c.fcIds || []).forEach(id => inUse.add(id));
    });
    return EMP.filter(e => {
      // ⚠ 他拠点の人は出さない（2026-09-01 baba報告）。
      //   一度でもこの拠点の案件で担当に入ると、その人は拠点の絞り込みを飛び越えて
      //   社員一覧に残る（サーバー側 keepIds。名前を出すために要る）。そこへ
      //   「イベプラなら毎日出す」が重なって、**福岡のイベプラが東京の全部の日に並んでいた**。
      if (!sameOffice(e)) return false;

      // ⚠ 「＋全社員を表示」を押していないときは**イベプラだけ**。
      //   すでに担当に入っている人も出さない（2026-09-01 baba要望）。
      //   担当が外れる心配はない＝保存は案件が持っているD/SD/FCから作るので、
      //   画面のチップとは関係がない。誰が担当かは案件カードに「D: 名前」と出ている。
      //   その人を変えたいときは「＋全社員を表示」を押す。
      if (!showAll && !e.planner) return false;

      // その日お休み（×／希望休）の人は出さない（2026-09-01 baba要望）。件数だけ下に出す。
      // ⚠ ただし **その日すでに担当に入っている人は、お休みでも出す**（赤い「休」印つき）。
      //   お休みの人を担当にしてしまっているのは、いちばん気づきたい間違いなので隠さない。
      if (y !== undefined && isDayOff(e.id, y, m, d) && !inUse.has(e.id) && !busyMap[e.id]) return false;

      return true;
    });
  }

  // その日お休みで、一覧から外した人（「お休み 1名（関根）」と出すため）。
  // ⚠ 黙って消すと「あの人が居ない」と探すことになるので、必ず出す。
  // ⚠ 数だけだと誰が休みか分からず、結局この画面を離れて調べることになる
  //   （2026-09-02 baba要望で名前も出すようにした）。名前は苗字だけ（マスが狭いため）。
  function dayOffPeople(dcs, busyMap, showAll, y, m, d){
    const shownIds = new Set(shownEmployees(dcs, busyMap, showAll, y, m, d).map(e => e.id));
    return EMP.filter(e => !shownIds.has(e.id) && sameOffice(e) && (showAll || e.planner)
      && isDayOff(e.id, y, m, d));
  }

  // 案件カードの2行目（2026-09-10 baba要望）。
  // ⚠ 案件名には**コンテンツ名がそのまま入っていることが多い**ので、そこにコンテンツを出すと
  //    同じ言葉が2回並んで見える（「コンテンツが2回出ている」というご指摘の正体）。
  //    そこで2行目は「🏢 企業名（お客様）」にする。企業名が無い案件だけコンテンツを出す。
  // ⚠ 出し方を増やすときはこの1か所だけ直す（ふきだしと担当を決めるパネルで食い違わないように）。
  // ⚠ 巻き取り・ヨミの札もここで足す（2026-11-17 小沼さん「D未定のままだとどきっとする。
  //    他拠点に巻き取ってもらう案件・Bヨミの案件だと分かるように」）。色はアサイン表の札と同じ。
  function caseTags(c){
    let h = '';
    if (c.takeoverTag) h += `<span class="ctag takeover" title="他拠点との巻き取り">${escHtml(c.takeoverTag)}</span>`;
    if (c.yomi) h += `<span class="ctag yomi" title="ヨミ（受注の見込み）">${escHtml(c.yomi)}</span>`;
    return h;
  }
  // ⚠ 返すのはHTML（中で escHtml を通してある）。呼ぶ側でもう一度 escHtml を通さない。
  function caseSub(c){
    const base = c.client ? ('🏢' + escHtml(window.ecsSama(c.client))) : (c.content ? ('🎯' + escHtml(c.content)) : '');
    return base + caseTags(c);
  }

  // ===== 件数ふきだし（その日の案件一覧）=====
  function dayTip(dcs){
    const rows = dcs.map(c => {
      const t = escHtml(timeOf(c));
      // ⚠ 「イベプラ待ち」＝アサイン表でD枠だけ立ててある案件。ここで先に決めてしまう（2026-09-28 baba要望）。
      const wait = (!c.dirId && c.plannerWait) ? '<span class="dt-wait">🎬 イベプラ待ち</span>' : '';
      const dTxt = c.dirId ? ('D: ' + escHtml(empName(c.dirId))) : ('<span class="dt-undef">D未定</span>' + wait);
      const sTxt = (c.sdIds || []).length ? ('｜SD: ' + escHtml(c.sdIds.map(empName).join('・'))) : '';
      const meta = [caseSub(c), t].filter(Boolean).join(' / ');
      // 案件名を押したら案件の詳細（編集画面）へ。見本データのときは飛べる先が無いのでそのまま（2026-08-21 baba）。
      const nameHtml = USING_DB
        ? `<a href="/project-form?project=${encodeURIComponent(c.id)}" title="案件の詳細・編集を開く" style="color:inherit;">${escHtml(c.name)}</a>`
        : escHtml(c.name);
      return `<div class="dt-row"><div class="dt-name">${c.scale==='大型'?'⭐':''}${nameHtml}</div>`
           + `<div class="dt-meta">${meta}</div><div class="dt-dir">${dTxt}${sTxt}</div></div>`;
    }).join('');
    return `<div class="day-tip">${rows}</div>`;
  }

  // ===== カレンダー描画 =====
  const grid = document.getElementById('calGrid');

  // 曜日の見出し（1回だけ作る）。並びは本人の設定（日曜はじまり／月曜はじまり）。
  (function(){
    const dowEl = document.getElementById('calDow');
    if (!dowEl || dowEl.childNodes.length) return;
    ECS_WEEK_ORDER().forEach(function(dw){
      const c = document.createElement('div');
      c.className = (dw === 0 ? 'sun' : (dw === 6 ? 'sat' : ''));
      c.textContent = '日月火水木金土'[dw];
      dowEl.appendChild(c);
    });
  })();

  // 描き直しても画面の位置を動かさない（2026-12-17 小沼さん「入力したら画面がぐわんぐわん」・共通の部品 ecsKeepScroll は layouts/app）。
  function render(){ return window.ecsKeepScroll(renderNow); }
  function renderNow(){
    const showAll = document.getElementById('showAllEmp').checked;

    const first = new Date(TARGET.y, TARGET.m, 1);
    // 先頭の空きマスの数（週のはじまりは本人の設定）。
    const startDow = ECS_WEEK_LEAD(first.getDay());
    const gridStart = new Date(TARGET.y, TARGET.m, 1 - startDow);
    const last = new Date(TARGET.y, TARGET.m + 1, 0);
    // ⚠ 月の最後の週のあとに、**もう1週間ぶん**出す（2026-09-02 baba要望）。
    //   「9/30までしか出ていないので10月の最初1週間も見たい」＝前後の予定を見ながら決めるため。
    const weeks = Math.ceil((startDow + last.getDate()) / 7) + 1;
    const todayKey = ymd(addDays(0));

    grid.innerHTML = '';
    for (let i = 0; i < weeks * 7; i++){
      const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
      const inMonth = d.getMonth() === TARGET.m;
      const dy = d.getDay();
      const dowC = dy === 0 ? 'sun' : (dy === 6 ? 'sat' : '');
      const key = ymd(d);

      const cell = document.createElement('div');
      cell.className = 'cal-cell' + (inMonth ? '' : ' other') + (key === todayKey ? ' today' : '');

      // ⚠ 当月外の日（前の月の終わり・次の月の始め）も中身を出す（2026-09-02 baba要望）。
      //   それまでは空にしていたので、**9/30のDを決めるときに10/1が見えなかった**。
      //   前後の予定（連勤・前日設営・翌日の大型）を見ながら決められるようにする。
      //   背景は薄いまま＝当月かどうかはひと目で分かる。
      const dcs = dayCases(key);
      const cnt = dcs.length;
      const undec = dcs.filter(c => !c.dirId).length;   // この日の「D未定」の数
      // そのうち「イベプラ待ち」（アサイン表でD枠だけ立てた案件）の数＝先に決めるべきもの（2026-09-28）。
      const waiting = dcs.filter(c => !c.dirId && c.plannerWait).length;
      const waitHtml = waiting ? `<span class="c-wait" title="アサイン表でD枠だけ立ててある案件（先に決めたいもの）">🎬${waiting}</span>` : '';
      const countHtml = cnt
        ? `<span class="c-count ${undec ? 'has-undecided' : ''}">${cnt}件${undec ? '（' + undec + '）' : ''}</span>${waitHtml}${dayTip(dcs)}`
        : '';
      // 当月外の日は「10/1」のように月から出す（数字だけだと何月か分からない）。
      const dLabel = inMonth ? d.getDate() : ((d.getMonth() + 1) + '/' + d.getDate());
      let inner = `<div class="c-date"><span class="${dowC}">${dLabel}</span>${countHtml}</div>`;

      if (cnt) {
        const busyMap = EMP_BUSY[realYmd(d)] || {};   // その日にFC等でアサイン済みの社員→[role]
        const emps = shownEmployees(dcs, busyMap, showAll, d.getFullYear(), d.getMonth(), d.getDate());
        inner += '<div class="emp-list">' + emps.map(e => {
          const info = empDayInfo(e.id, dcs);
          const isFc = dcs.some(c => (c.fcIds || []).includes(e.id));   // この日FC担当（ライブ）
          const otherRoles = busyMap[e.id] ? [...new Set(busyMap[e.id])] : [];
          // 色：D/SD担当=緑 ＞ FC・他ロール=青 ＞ 空き=灰
          const cls = info.count > 0 ? 'assigned' : ((isFc || otherRoles.length) ? 'busy' : 'free');
          const star = info.big ? '<span class="e-star">⭐</span>' : '';       // 大型のD/SD/FCは⭐だけ
          const roleTags = (isFc ? '<span class="e-role">FC</span>' : '')
                         + otherRoles.map(r => `<span class="e-role">${escHtml(r)}</span>`).join('');
          const multi = info.count >= 2 ? `<span class="e-multi">掛${info.count}</span>` : '';
          const newb = e.newbie ? '<span class="e-newbie">新</span>' : '';
          // ⚠ メモは**その日のぶんだけ**（2026-09-03 baba報告）。印もその日だけ出す。
          const dayNote = noteOf(e.id, realYmd(d));
          const memo = dayNote
            ? `<span class="e-memo" title="${escAttrText(dayNote.note)}">📝</span>` : '';
          // ⚠ お休みの日なのに担当に入っている人。いちばん気づきたい間違いなので赤で出す。
          const offMark = isDayOff(e.id, d.getFullYear(), d.getMonth(), d.getDate())
            ? '<span class="dc-offwarn" title="この日は「×」または「希望休」を出しています">休</span>' : '';
          // 名前の文字色＝部署（イベプラ/セールス/クリエイティブ）
          // 色分けのコードはサーバー（App\Support\Departments）が付ける。
          // イベプラ／セールス／クリエイティブ以外は 'other' にまとまる。ここに部署名を書かない。
          const depCls = 'dep-' + (e.deptCode || 'none');
          return `<div class="emp-chip ${cls} ${depCls}" onclick="openPick(event,'${e.id}','${key}','${realYmd(d)}')">`
               + `<span class="e-dot"></span><span class="e-nm">${escHtml(e.surname)}</span>${star}${roleTags}${multi}${newb}${memo}${offMark}</div>`;
        }).join('') + '</div>';

        // お休みで一覧から外した人。⚠ 黙って消すと「あの人が居ない」と探すことになる。
        // ⚠ 名前も出す（2026-09-02 baba要望）。数だけだと誰が休みか分からない。
        //   多い日は名前が長くなるので、3人までにして残りは「ほか◯名」。
        const offList = dayOffPeople(dcs, busyMap, showAll, d.getFullYear(), d.getMonth(), d.getDate());
        if (offList.length > 0) {
          const names = escHtml(offList.slice(0, 3).map(e => e.surname).join('・'))   // ここで文字にしてある（下でもう一度通さない）
            + (offList.length > 3 ? '　ほか' + (offList.length - 3) + '名' : '');
          const allNames = offList.map(e => e.name).join('・');
          inner += `<div class="c-dayoff" title="この日「×」または「希望休」を出している方です（${escAttrText(allNames)}）。「＋全社員を表示」でも出てきません。">`
                 + `お休み ${offList.length}名（${names}）</div>`;
        }
      } else if (inMonth) {
        inner += `<div class="cell-empty">—</div>`;
      }

      cell.innerHTML = inner;
      grid.appendChild(cell);
    }

    renderAgg();
    renderDist();
  }

  // ===== 日付で見る（2026-10-14 baba「D決めでもイベプラだけで表で見たい」）=====
  // イベプラの社員 × いま見ている月の日付。この画面の案件（D・SD・FC＝押すとその場で変わる）と、
  // ほかの役割（EMP_BUSY＝OP・MCなど）、お休み（出勤可能日の×・希望休）を1マスずつ出す。
  // ⚠ render() のたびに作り直す＝担当を決める・外す・月を移るとすぐ反映される。
  // 名前を押した人の行に色をつける（2026-12-18 小沼さん「選択したひとの行がいろかわるとか」）。もう一度押すと消える。
  // 作り直し（render）のあとも同じ人に色が残るよう、IDを覚えておく。
  let DIST_SEL = null;
  document.addEventListener('click', ev => {
    const nm = ev.target.closest && ev.target.closest('#distBox tbody td.nm');
    const tr = nm && nm.closest('tr[data-emp]');
    if (!tr) return;
    DIST_SEL = (DIST_SEL === tr.dataset.emp) ? null : tr.dataset.emp;
    document.querySelectorAll('#distBox tbody tr').forEach(r => r.classList.toggle('sel', r.dataset.emp === DIST_SEL));
  });
  function renderDist(){
    const box = document.getElementById('distBox');
    if (!box) return;
    const y = TARGET.y, m = TARGET.m;
    const last = new Date(y, m + 1, 0).getDate();
    const wd = ['日','月','火','水','木','金','土'];
    // 並びは社歴の長い順＝入社日の古い順（2026-10-17 baba「名前順じゃなくて歴順」）。入社日が未入力の人はいちばん下（その中は今までの並び）。
    const people = EMP.filter(e => e.planner && sameOffice(e))
      .map((e, i) => ({ e, i }))
      .sort((a, b) => ((a.e.hire || '9999') < (b.e.hire || '9999') ? -1 : (a.e.hire || '9999') > (b.e.hire || '9999') ? 1 : a.i - b.i))
      .map(x => x.e);
    if (!people.length) { box.innerHTML = '<p class="agg-note">イベプラの社員がいません。</p>'; return; }
    // 並べる日＝その月の前後1週間も（2026-10-15 baba要望）。前後の日は薄く出し、前半・後半・計・Dには数えない。
    const ADJ = 7;
    const days = [];
    for (let i = -ADJ; i < last + ADJ; i++) {
      const dt = new Date(y, m, 1 + i);
      days.push({ dt, key: realYmd(dt), inMonth: dt.getMonth() === m, d: dt.getDate() });
    }
    // 社員ID → 実日付(Y-m-d) → [{k, label}]
    const cell = {};
    // main＝本番日の案件か（名前横の「D◯」を本番日だけ数えるのに使う・2026-11-16 小沼さん決定）。
    // same＝同じ日・同じ会場・同じお客様の合言葉（かけもちは件数1件・2026-11-20）。無ければ null。
    const add = (id, key, k, label, main, same) => { ((cell[id] = cell[id] || {})[key] = cell[id][key] || []).push({ k, label, main: !!main, same: same || null }); };
    const shown = new Set(days.map(x => x.key));
    cases.forEach(c => {
      const key = realYmd(addDays(c.off));
      if (!shown.has(key)) return;
      const nm = c.content || c.name || '';
      if (c.dirId) add(c.dirId, key, 'd', nm + '（D）', c.isMain, c.sameKey);
      (c.sdIds || []).forEach(id => add(id, key, 'sd', nm + '（SD）', c.isMain, c.sameKey));
      (c.fcIds || []).forEach(id => add(id, key, 'f', nm + '（FC）', c.isMain, c.sameKey));
    });
    days.forEach(x => {
      const busy = EMP_BUSY[x.key] || {};
      Object.keys(busy).forEach(id => (busy[id] || []).forEach((r, i) => add(id, x.key, 'o', r, busyIsMain(x.key, id, i), busySameKey(x.key, id, i))));
    });
    // 本番日のものだけ・同じ会場のかけもちは1件にまとめて数える。
    const countMain = list => { const s = new Set(); let n = 0; list.forEach(i => { if (!i.main) return; if (i.same) { if (s.has(i.same)) return; s.add(i.same); } n++; }); return n; };
    const todayKey = realYmd(addDays(0));
    // 区切りの線＝月のはじめ・16日・翌月のはじめ
    const sep = x => (x.inMonth && (x.d === 1 || x.d === 16)) || (!x.inMonth && x.d === 1 && x.dt > new Date(y, m, 1));
    let head = '<tr><th class="nm">社員</th>';
    days.forEach(x => {
      const w = x.dt.getDay();
      const cls = [(w === 0 || w === 6) ? 'we' : '', sep(x) ? 'half' : '', x.inMonth ? '' : 'adj', x.key === todayKey ? 'today' : ''].join(' ');
      const label = x.inMonth ? x.d : (x.dt.getMonth() + 1) + '/' + x.d;
      head += `<th class="${cls}">${label}<br>${wd[w]}</th>`;
    });
    head += '</tr>';
    let body = '';
    people.forEach(e => {
      let first = 0, second = 0, dN = 0;
      let row = '';
      days.forEach(x => {
        const items = ((cell[e.id] || {})[x.key]) || [];
        let mark = '';
        if (items.length) {
          if (x.inMonth) {
            // ⚠ 件数は本番日だけ数える（前日設営・リハ日・予備日は数えない）。
            //   「D◯」＝2026-11-16、前半・後半・計＝2026-11-20 小沼さん決定（アサイン表と同じ数え方にそろえる）。
            //   マスの印（D・SD・F・他）は今までどおり全部の日に出す＝その日ふさがっているのが分かるように。
            //   同じ日・同じ会場・同じお客様のかけもちは1件（2026-11-20 小沼さん決定・正本 SameVenueKey）。
            const mainN = countMain(items);
            if (x.d <= 15) first += mainN; else second += mainN;
            dN += countMain(items.filter(i => i.k === 'd'));
          }
          const order = ['d', 'sd', 'f', 'o'];
          const k = order.find(z => items.some(i => i.k === z));
          const txt = { d: 'D', sd: 'SD', f: 'F', o: '他' }[k];
          mark = `<span class="dd-${k}" title="${escAttrText(items.map(i => i.label).join(' / '))}">${txt}${items.length > 1 ? items.length : ''}</span>`;
        }
        // お休み（×・希望休）。⚠ 入っている日でも出す（2026-10-17）＝休みの日に入れてしまったのに気づけるように。
        if (isDayOff(e.id, x.dt.getFullYear(), x.dt.getMonth(), x.d)) {
          mark += '<span class="dd-off" title="出勤可能日が×・希望休">休</span>';
        }
        const cls = [sep(x) ? 'half' : '', x.inMonth ? '' : 'adj'].join(' ').trim();
        row += `<td${cls ? ` class="${cls}"` : ''}>${mark}</td>`;
      });
      // 前半・後半・計・Dは名前の横（2026-10-17 baba）。右端だと横にスクロールしないと見えないため。
      body += `<tr class="dep-${e.deptCode || 'plan'}${String(e.id) === DIST_SEL ? ' sel' : ''}" data-emp="${escAttrText(String(e.id))}"><td class="nm"><b class="e-nm">${escHtml(e.surname || e.name)}</b>`
        + `<span class="cnt">前${first}・後${second}・計<b>${first + second}</b>・D<b>${dN}</b></span></td>` + row + '</tr>';
    });
    box.innerHTML = '<table class="dist"><thead>' + head + '</thead><tbody>' + body + '</tbody></table>';
  }

  // ===== 担当ピッカー（社員名クリック→その日の案件を選んで D/SD 確定）=====
  let PICK = null;   // { empId, dateKey, x, y }
  function openPick(ev, empId, dateKey, realKey){
    ev.stopPropagation();
    PICK = { empId, dateKey, realKey, x: ev.clientX, y: ev.clientY };
    renderPick();
  }
  function closePick(){ PICK = null; const el = document.getElementById('dpickPop'); if (el) el.style.display = 'none'; }
  // dirChecked＝「未経験でもDにする」をもう確かめ終わった人のID（確かめたあとにもう一度呼ぶときだけ渡す）。
  function toggleRole(caseId, role, dirChecked){
    if (!PICK && !dirChecked) return;
    const c = cases.find(x => x.id === caseId); if (!c) return;
    const id = dirChecked || PICK.empId;
    // ⚠ 未経験の人をDにしようとしたら、先に確かめる（2026-12-15 小沼さん）。正本＝App\Support\DirectorExperience。
    //   確かめている間に吹き出しが閉じても困らないよう、人のIDを渡してもう一度呼ぶ。キャンセルなら何も変えない。
    if (role === 'D' && c.dirId !== id && !dirChecked && window.ecsConfirmDirector) {
      window.ecsConfirmDirector(id, caseId).then(ok => { if (ok) toggleRole(caseId, role, id); });
      return;
    }
    c.fcIds = c.fcIds || [];
    c.sdIds = c.sdIds || [];

    // ⚠ SDは**複数可**（2026-09-02 baba要望）。大型案件はコンテンツごとにSDが2名いたりする。
    //   Dは1案件1名のまま（複数にすると「誰が責任者か」が分からなくなる）。
    // ⚠ 同じ案件で同じ人が2つの役割に就くことはない（D↔SD↔FCは入れ替え）。
    const dropFrom = (except) => {
      if (except !== 'D' && c.dirId === id) c.dirId = null;
      if (except !== 'SD') c.sdIds = c.sdIds.filter(x => x !== id);
      if (except !== 'FC') c.fcIds = c.fcIds.filter(x => x !== id);
    };

    if (role === 'FC') {
      if (c.fcIds.includes(id)) {
        c.fcIds = c.fcIds.filter(x => x !== id);   // 再クリックで解除
      } else {
        dropFrom('FC');
        c.fcIds.push(id);
      }
    } else if (role === 'SD') {
      if (c.sdIds.includes(id)) {
        c.sdIds = c.sdIds.filter(x => x !== id);   // 再クリックで解除
      } else {
        dropFrom('SD');
        c.sdIds.push(id);                          // 何人でも付けられる
      }
    } else {
      if (c.dirId === id) {
        c.dirId = null;                            // 再クリックで解除
      } else {
        dropFrom('D');
        c.dirId = id;
      }
    }
    render();
    renderPick();
    // ⚠ 押したその場で保存する（2026-09-02）。保存ボタンは無い＝押し忘れで消えないように。
    autoSave(caseId);
  }
  // ===== 人ごと・その日ごとのメモ（2026-09-02 baba要望／2026-09-03「その日だけ」に変更）=====
  // 10/3 のところに「大型入ってるからアサインしない」。社員名を押したときのふきだしに出す。
  // ⚠ メモは**押した日のもの**（PNOTES[社員ID][日付]）。
  //   最初は1人1行で持っていたため、**カレンダーの全部の日に同じメモが出て**しまい、
  //   かえって分からなくなった（2026-09-03 baba報告）。日付を外さないこと。
  // ⚠ 保存の正本はサーバー（App\Support\PersonNotes）。ここは出すだけ・持ち方を増やさない。
  // ⚠ これは「その人の個人情報」ではなく**アサインを決めるための業務のメモ**なので、
  //   できるポジション・NGペアと同じく社員以上が書ける。
  const PNOTES = window.ECS_DIR_NOTES || {};

  /** その人のその日のメモを取り出す（無ければ null）。日付は 'Y-m-d'。 */
  function noteOf(empId, realKey){
    return (PNOTES[empId] && PNOTES[empId][realKey]) || null;
  }

  // ⚠ メモは自由に書ける文字なので、必ずエスケープしてから画面に出す。
  //   これが無いと < や " を書いただけで画面が崩れる（この画面には部品が無かったので用意した）。
  function escHtml(t){
    return String(t == null ? '' : t)
      .split('&').join('&amp;')
      .split('<').join('&lt;')
      .split('>').join('&gt;')
      .split('"').join('&quot;')
      .split("'").join('&#39;');
  }
  // title="" の中に入れる用（改行はスペースにする）。
  // ⚠ 改行を書くときは String.fromCharCode を使う。
  //   「バックスラッシュ＋n」をシェル経由で書き込むと**本物の改行に化けて**、
  //   その行で文字列が閉じずJavaScriptが丸ごと止まる（この画面でも実際に踏んだ）。
  function escAttrText(t){
    const LF = String.fromCharCode(10), CR = String.fromCharCode(13);
    return escHtml(String(t == null ? '' : t).split(CR).join(LF).split(LF).join(' '));
  }

  /** 'Y-m-d' → '10/3'（画面に出す用）。 */
  function mdOf(realKey){
    const p = String(realKey || '').split('-');
    return p.length === 3 ? (Number(p[1]) + '/' + Number(p[2])) : String(realKey || '');
  }

  function personNoteHtml(empId, realKey){
    const n = noteOf(empId, realKey);
    const has = n && n.note;
    const body = has
      ? escHtml(n.note) + (n.by ? `<span class="pn-by">（${escHtml(n.by)} ${escHtml(n.at)}）</span>` : '')
      : '<span class="pn-empty">この日のメモはありません</span>';
    return `<div class="dp-note ${has ? 'has' : ''}">
        <span class="pn-txt">📝 <b>${mdOf(realKey)}</b> ${body}</span>
        <button class="pn-edit" onclick="editPersonNote('${empId}','${realKey}')" title="この日のメモを書く・直す">✎</button>
      </div>`;
  }

  function editPersonNote(empId, realKey){
    const before = noteOf(empId, realKey);
    const cur = (before && before.note) || '';
    const emp = empById[empId];
    // ⚠ 改行は String.fromCharCode(10) で作る（上の escAttrText と同じ理由）。
    const LF = String.fromCharCode(10);
    const input = prompt(
      (emp ? emp.name : empId) + ' さん ／ ' + mdOf(realKey) + ' のメモ' + LF
      + '例）大型入ってるからアサインしない' + LF + LF
      + '※ このメモは ' + mdOf(realKey) + ' にだけ出ます。空にすると消えます。ほかの社員にも見えます。', cur);
    if (input === null) return;                 // キャンセル
    const note = input.trim();

    // 先に画面へ出す（保存を待たない）。失敗したら元に戻す。
    if (!PNOTES[empId]) PNOTES[empId] = {};
    if (note) { PNOTES[empId][realKey] = { note: note, by: '', at: '' }; } else { delete PNOTES[empId][realKey]; }
    renderPick(); render();

    fetch('/assign-director/person-note', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify({ person_id: empId, date: realKey, note: note })
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .catch(e => {
        if (!PNOTES[empId]) PNOTES[empId] = {};
        if (before) { PNOTES[empId][realKey] = before; } else { delete PNOTES[empId][realKey]; }
        renderPick(); render();
        alert('メモを保存できませんでした（' + e + '）。もう一度お試しください。');
      });
  }

  function renderPick(){
    let el = document.getElementById('dpickPop');
    if (!el) {
      el = document.createElement('div');
      el.id = 'dpickPop'; el.className = 'dpick-pop';
      el.addEventListener('click', e => e.stopPropagation());
      document.body.appendChild(el);
    }
    if (!PICK) { el.style.display = 'none'; el.dataset.key = ''; el.dataset.scroll = ''; return; }
    const emp = empById[PICK.empId];
    const dcs = dayCases(PICK.dateKey);
    const mine = dcs.filter(c => c.dirId === PICK.empId || (c.sdIds || []).includes(PICK.empId) || (c.fcIds || []).includes(PICK.empId)).length;
    const rows = dcs.length ? dcs.map(c => {
      const dOn = c.dirId === PICK.empId, sOn = (c.sdIds || []).includes(PICK.empId), fcOn = (c.fcIds || []).includes(PICK.empId);
      // ⚠ SDは複数可（2026-09-02 baba要望）なので「他の人に取られている」は無い。
      //   すでに入っている人がいれば名前を並べて出すだけ。
      const dTaken = c.dirId && !dOn;
      const sNames = (c.sdIds || []).filter(id => id !== PICK.empId).map(empName).join('・');
      return `<div class="dp-case">
          <div class="dp-info"><div class="dp-nm">${c.scale==='大型'?'⭐':''}${escHtml(c.name)}</div><div class="dp-ct">${caseSub(c)}</div></div>
          <div class="dp-btns">
            <button class="dp-btn d ${dOn?'on':''} ${dTaken?'taken':''}" onclick="toggleRole('${c.id}','D')">D${dTaken?`<span class="who"> ${escHtml(empName(c.dirId))}</span>`:''}</button>
            <button class="dp-btn sd ${sOn?'on':''}" onclick="toggleRole('${c.id}','SD')" title="SDは何人でも付けられます">SD${sNames?`<span class="who"> ${escHtml(sNames)}</span>`:''}</button>
            <button class="dp-btn fc ${fcOn?'on':''}" onclick="toggleRole('${c.id}','FC')">FC</button>
          </div>
        </div>`;
    }).join('') : '<div class="dp-empty">この日に案件はありません</div>';
    // 担当に入れる直前の見出し。名前の色＝所属＋所属名の札を出す（2026-09-16・FBシート No.20）。
    // ⚠ 「間違えてセールスの人をアサインしそうになった」ので、押す直前にも分かるようにしてある。
    const pickDep = 'dep-' + ((emp && emp.deptCode) || 'none');
    const pickDepTag = (emp && emp.department) ? `<span class="dp-dept">${escHtml(emp.department)}</span>` : '';
    el.innerHTML = `<h4 class="${pickDep}"><span class="e-nm">${escHtml(emp ? emp.name : PICK.empId)}</span> を担当に${pickDepTag}</h4>`
      + personNoteHtml(PICK.empId, PICK.realKey)
      + (dcs.length ? `<div class="dp-count">この日の案件 ${dcs.length}件${dcs.length >= 6 ? '（下へスクロールできます）' : ''}</div>` : '')
      + rows
      + (mine >= 2 ? `<div class="dp-warn">⚠ この日 ${mine} 件の掛け持ちです</div>` : '')
      + `<div class="dp-close"><button onclick="closePick()">閉じる</button></div>`;
    el.style.display = 'block';
    el.style.left = Math.max(8, Math.min(PICK.x, window.innerWidth  - el.offsetWidth - 8)) + 'px';
    // 高さは中身しだい（案件が多い日は高い）。実際の高さを測って、画面の下にはみ出さない位置に置く。
    // ⚠ D・SD・FCを押すと描き直しになる。同じ人×同じ日のままならスクロール位置を保つ（押すたびに上へ戻らない）。
    const pickKey = PICK.empId + '|' + PICK.dateKey;
    const keepScroll = el.dataset.key === pickKey ? el.dataset.scroll : null;
    el.dataset.key = pickKey;
    el.style.top = '8px';
    el.style.top  = Math.max(8, Math.min(PICK.y, window.innerHeight - el.offsetHeight - 8)) + 'px';
    el.scrollTop = keepScroll ? Number(keepScroll) : 0;
    el.onscroll = () => { el.dataset.scroll = String(el.scrollTop); };
  }
  document.addEventListener('click', closePick);   // 外側クリックで閉じる

  // ===== 担当バランス集計（この月の案件から、社員ID基準で数える）=====
  // 既定で表に並べるのは **イベプラだけ**（2026-08-26 baba要望。カレンダーのマスと同じ考え方）。
  // 「＋全社員を表示」を押しているときは全員。
  // ⚠ いずれにしても**実際にD/SD/FCに入っている人は必ず出す**（下のループで ensure される）。
  //   数字を持っている人を隠すと、合計が合わない表になる。
  // 担当バランス＝「Dの偏りを見る」ための表（2026-09-02 baba指示で作り直し）。
  // ⚠ **Dに入っている人だけ**を並べる。FCの列は出さない。
  //   ここはDを誰に振るかを決める画面なので、FCの件数やスタッフが混ざると
  //   「Dが偏っていないか」が読み取りにくくなる。
  // ⚠ **数えるのはいま見ている月ぶんだけ**（inTarget）。カレンダーには前後の月の日も
  //   出しているが、それは数えない（baba指示）。
  // ⚠ 大型SDは、Dに入っている人の行にだけ出る（SDだけの人は並べない）。
  function computeAgg(){
    const map = {};
    // 部署のコード（plan/sales/creative/other・未設定は none）＝名前の文字色に使う。
    // ⚠ ここに部署名を書かない。色分けのコードはサーバー（App\Support\Departments）が付ける。
    function deptOf(id){ return (empById[id] && empById[id].deptCode) || 'none'; }
    function ensure(id){ if (!map[id]) map[id] = { id, name: empName(id), dept: deptOf(id), d:0, total:0, bigD:0, bigSD:0 }; return map[id]; }

    // ⚠ 行に出すのは**社員だけ**（2026-09-01 baba）。FCに入っているスタッフを混ぜない
    //   ＝Dの偏りを見る表なので、名簿の人が全員並ぶと読み取れなくなる。
    const isEmp = id => !!empById[id];
    const once = sameOnce();   // 同じ会場のかけもちを1件にまとめる箱（この集計1回ぶん）

    cases.forEach(c => {
      if (!inTarget(c)) return;
      const isBig = c.scale === '大型';
      // ⚠ 「D計」は本番日だけ数える（2026-11-16 小沼さん決定：本番日のDがそのイベント全部の日のDなので、
      //   前日設営・リハ日・予備日まで数えると件数がふくらむ）。「大型D」「大型SD」も本番日だけ
      //   （同日の追加決定：D計より大型Dが大きくならないように・社員・ディレクター集計と同じ数え方にそろえる）。
      //   「合計」も本番日だけ（2026-11-20 小沼さん決定：アサイン表と同じく当日運営だけ数える。
      //   それまでは全部の日を数えていて、設営・リハの多い人の合計がふくらんでいた）。
      //   ⚠ 設営・リハ日だけの人も行には出す（ensure は先に呼ぶ）＝担当に入っているのが分かるように。
      //   同じ日・同じ会場・同じお客様のかけもちは、どの数も1件（2026-11-20 小沼さん決定・正本 SameVenueKey）。
      //   例：ビッグサイトで「チャンバラ」と「防災ヒーロー」の両方のD＝D計1・合計1。
      const k = c.sameKey || null;
      if (c.dirId && isEmp(c.dirId)) { const r = ensure(c.dirId); if (c.isMain) { if (once(c.dirId, 'd', k)) r.d++; if (once(c.dirId, 't', k)) r.total++; if (isBig && once(c.dirId, 'bd', k)) r.bigD++; } }
      (c.sdIds || []).forEach(id => { if (!isEmp(id)) return; const r = ensure(id); if (c.isMain) { if (once(id, 't', k)) r.total++; if (isBig && once(id, 'bs', k)) r.bigSD++; } });
      (c.fcIds || []).forEach(id => { if (!isEmp(id)) return; const r = ensure(id); if (c.isMain && once(id, 't', k)) r.total++; });
    });

    // ⚠ 合計には **D・SD・FC 以外（OP・MCなど）も入れる**（2026-09-02 baba要望）。
    //   「合計数をみてアサインを考える」ので、この画面で選べない役割も数に入れないと意味がない。
    //   元は EMP_BUSY（その日その人が入っている D/SD/FC 以外の役割）。
    //   ⚠ 数えるのは**いま見ている月ぶんだけ**（カレンダーに出ている前後の月は数えない）。
    Object.keys(EMP_BUSY).forEach(dateKey => {
      const p = dateKey.split('-').map(Number);
      if (p[0] !== TARGET.y || (p[1] - 1) !== TARGET.m) return;
      Object.keys(EMP_BUSY[dateKey]).forEach(id => {
        if (!isEmp(id)) return;
        // 本番日の案件の役割だけ足す（設営・リハ日は数えない・2026-11-20）。
        const r = ensure(id);
        EMP_BUSY[dateKey][id].forEach((role, i) => { if (busyIsMain(dateKey, id, i) && once(id, 't', busySameKey(dateKey, id, i))) r.total++; });
      });
    });

    // 合計の多い順 → D計の多い順（偏りを見る表なので、まず合計）。
    return Object.values(map).sort((a, b) => (b.total - a.total) || (b.d - a.d));
  }
  function renderAgg(){ return window.ecsKeepScroll(renderAggNow); }
  function renderAggNow(){
    const rows = computeAgg();
    const maxD = Math.max(1, ...rows.map(r => r.d));
    const body = document.getElementById('aggBody');
    body.innerHTML = '';
    const foot = document.getElementById('aggFoot');
    if (foot) foot.innerHTML = '';
    if (!rows.length) {
      body.innerHTML = '<tr><td colspan="5" style="color:var(--muted); font-size:11.5px; padding:8px 4px;">'
        + 'この月は、まだDが決まっている案件がありません。</td></tr>';
      return;
    }
    rows.forEach(r => {
      const most = r.d === maxD && r.d > 0;
      const tr = document.createElement('tr');
      // ⚠ 部署のクラスは必ず付ける（most と両方）。片方で上書きすると色が消える。
      //   名前の文字色＝部署＝カレンダーの社員チップと同じ色（2026-09-16・FBシート No.20）。
      tr.className = (most ? 'most ' : '') + 'dep-' + r.dept;
      tr.innerHTML = `
        <td class="nm"><span class="e-nm">${escHtml(r.name)}</span>
          <div class="agg-bar"><i style="width:${Math.round(r.d / maxD * 100)}%;"></i></div>
        </td>
        <td class="num dcnt">${r.d}</td>
        <td class="num total">${r.total}</td>
        <td class="num">${r.bigD}</td>
        <td class="num">${r.bigSD}</td>`;
      body.appendChild(tr);
    });

    // 合計（2026-09-02 baba要望）。
    // ⚠ 「この月に何件のDが決まっているか」が分かると、一人あたりの多い少ないが読める。
    //   ⚠ 数えるのは、いま見ている月ぶんだけ（上の computeAgg と同じ範囲）。
    if (foot) {
      const sum = k => rows.reduce((n, r) => n + r[k], 0);
      foot.innerHTML = `<tr class="agg-total">
        <td class="nm">合計（${rows.length}名）</td>
        <td class="num dcnt">${sum('d')}</td>
        <td class="num total">${sum('total')}</td>
        <td class="num">${sum('bigD')}</td>
        <td class="num">${sum('bigSD')}</td></tr>`;
    }
  }

  // ===== 都度保存（2026-09-02 baba要望）=====
  // ⚠ もともとは「D／SDを保存」ボタンを押すまで何も保存していなかったため、
  //   押し忘れたまま画面を離れて**決めた担当が消える事故が2回**起きた。
  //   そこで、D/SD/FCを押した**その瞬間に、その案件1件ぶんだけ**サーバーへ送る形にした。
  // ⚠ 送るのは「押した案件のいまの状態まるごと」（D・SD全員・FC全員）。
  //   差分ではなく丸ごとなので、通信が前後しても最後に送ったものが正しく残る。
  // ⚠ 失敗をだまって流すと結局「消えた」になる。失敗したら赤く点滅させ、
  //   ページを閉じようとしたら引き止め、「保存し直す」で送り直せるようにしてある。
  const SAVE = {
    waiting: new Map(),   // 案件ID => true（まだ送れていない案件）
    busy: false,
    stopped: false,       // 失敗したら止める（同じ失敗を延々くり返さないため）
    warned: false,
  };
  const saveState = document.getElementById('dirSaveState');
  const retryBtn  = document.getElementById('dirRetryBtn');

  function setSaveState(kind, text){
    if (!saveState) return;
    saveState.className = 'save-state ' + kind;
    saveState.textContent = text;
    if (retryBtn) retryBtn.style.display = (kind === 'ng') ? '' : 'none';
  }

  /** 1案件ぶんの送信内容を作る（保存フォームと同じ形＝サーバー側は1つの入口のまま）。 */
  function caseFormData(c){
    const form = document.getElementById('dirSaveForm');
    const fd = new FormData();
    fd.append('_token', window.ECS_CSRF || '');
    fd.append('ym', (document.getElementById('dirYm') || {}).value || '');
    const off = form ? form.querySelector('input[name="office"]') : null;
    fd.append('office', off ? off.value : '');
    fd.append('dir[' + c.id + ']', c.dirId || '');
    (c.sdIds || []).forEach(id => fd.append('sd[' + c.id + '][]', id));
    (c.fcIds || []).forEach(id => fd.append('fc[' + c.id + '][]', id));
    return fd;
  }

  /** 押されたら呼ぶ。すぐ送る（順番に1件ずつ）。 */
  function autoSave(caseId){
    if (!USING_DB) {
      if (!SAVE.warned) {
        SAVE.warned = true;
        alert('いまは見本データのため保存されません。DBに案件・社員が登録されると自動で保存されるようになります。');
      }
      setSaveState('ng', '見本データ＝保存されません');
      if (retryBtn) retryBtn.style.display = 'none';
      return;
    }
    SAVE.waiting.set(caseId, true);
    SAVE.stopped = false;
    pumpSave();
  }

  function pumpSave(){
    if (SAVE.busy || SAVE.stopped) return;
    const next = SAVE.waiting.keys().next();
    if (next.done) return;

    const caseId = next.value;
    SAVE.waiting.delete(caseId);
    const c = cases.find(x => x.id === caseId);
    if (!c) { pumpSave(); return; }

    SAVE.busy = true;
    setSaveState('saving', '保存中…');

    fetch('/assign-director/save', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: caseFormData(c),
      credentials: 'same-origin',
    })
      .then(r => r.ok ? r.json() : Promise.reject(new Error('通信エラー ' + r.status)))
      .then(j => {
        if (!j || !j.ok) throw new Error((j && j.message) || '保存できませんでした');
        SAVE.busy = false;
        // ⚠ 続けてクリックすると、警告が出る返事のあとに別の返事が来て警告が消える。
        //   警告は覚えておき、最後の返事のときにまとめて出す。
        if (j.skipped > 0) SAVE.warnSkipped = true;
        if (j.blocked > 0) SAVE.warnBlocked = true;
        if (SAVE.waiting.size === 0) {
          const wSkipped = SAVE.warnSkipped, wBlocked = SAVE.warnBlocked;
          SAVE.warnSkipped = false; SAVE.warnBlocked = false;
          // ⚠ 開催日が未設定の案件は台帳に書けない（assignmentsは日付が必須）。
          //   だまって消えると事故なので、そのときだけ知らせる。
          if (wSkipped) {
            setSaveState('ng', '開催日が未設定のため保存できません');
            SAVE.stopped = true;
            alert('この案件は開催日が入っていないため、担当を保存できませんでした。\n案件の詳細で開催日を入れてから決めてください。');
            return;
          }
          if (wBlocked) {
            setSaveState('ng', '他の拠点の案件は保存できません');
            SAVE.stopped = true;
            return;
          }
          setSaveState('ok', '保存しました ' + (j.at || ''));
        }
        pumpSave();
      })
      .catch(e => {
        SAVE.busy = false;
        SAVE.stopped = true;
        SAVE.waiting.set(caseId, true);   // 送れなかったぶんは残す（保存し直すで再送）
        setSaveState('ng', '⚠ 保存できていません');
        alert('担当を保存できませんでした（' + e.message + '）。\n\n' +
              '画面の上の「保存し直す」を押してください。\n' +
              'それでも直らないときは、いったん画面を開き直してから決め直してください。');
      });
  }

  if (retryBtn) {
    retryBtn.addEventListener('click', function(){
      SAVE.stopped = false;
      // 念のため、いま画面にある案件を全部送り直す（どれが送れていないか分からなくなったとき用）。
      cases.forEach(c => SAVE.waiting.set(c.id, true));
      pumpSave();
    });
  }

  // ===== この月の社員をまとめて確定にする（2026-09-03 baba要望）=====
  // 使う場面＝D決めが終わってOKが出て、セールスにも共有した → その月ぶんを確定にする。
  // ⚠ スタッフは触らない（まだ声を掛けていない人の画面に案件が出てしまう）。
  // ⚠ 押す前に「誰が確定になるか」を必ず見せる（dry=1 で先に数と名前をもらう）。
  //   まとめて動く操作なので、black box にしない。
  const fixMonthBtn = document.getElementById('fixMonthBtn');
  if (fixMonthBtn) {
    fixMonthBtn.addEventListener('click', function(){
      const NL = String.fromCharCode(10);
      const ym = (document.getElementById('dirYm') || {}).value || '';
      if (!ym) { alert('対象の月が分かりません。画面を開き直してからもう一度お試しください。'); return; }
      const office = (document.getElementById('dirOfficeVal') || {}).value || '';
      const label = ym.replace('-', '年') + '月';

      function post(dry){
        const body = new URLSearchParams();
        body.append('ym', ym);
        body.append('only', 'employee');
        if (office) body.append('office', office);
        if (dry) body.append('dry', '1');
        return fetch('/assignments/confirm-month', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF || '' },
          body: body.toString()
        }).then(r => r.json().then(j => ({ ok: r.ok, j })));
      }

      fixMonthBtn.disabled = true;
      post(true)
        .then(({ ok, j }) => {
          if (!ok || !j || !j.ok) { alert((j && j.message) || '調べられませんでした。'); return; }
          if (!j.confirmed) { alert(label + 'に「仮」の社員はいません。'); return; }
          const names = (j.names || []).join('・');
          if (!confirm(label + 'の社員 ' + j.confirmed + '名を「確定」にします。' + NL
            + '（' + names + '）' + NL + NL
            + 'スタッフは変わりません。よろしいですか？')) return;
          return post(false).then(({ ok, j }) => {
            // ⚠ 失敗をだまって流さない。「確定にしたつもりで仮のまま」がいちばん困る。
            if (!ok || !j || !j.ok) { alert((j && j.message) || '確定にできませんでした。'); return; }
            alert('✓ ' + label + 'の社員 ' + j.confirmed + '名を「確定」にしました。');
            location.reload();
          });
        })
        .catch(() => alert('通信に失敗しました。もう一度お試しください。'))
        .then(() => { fixMonthBtn.disabled = false; });
    });
  }

  // ===== この月のDをカレンダーに招待（2026-12-01 小沼さん）=====
  // 拠点のイベントカレンダーに登録ずみの予定に、Dをゲストで足す（通知なし）。正本＝App\Support\DirectorCalendarInvite。
  // ⚠ 件数が多いときはサーバーが一度に60件まで見る。残りは「続けますか？」で続きを送る。
  const inviteMonthBtn = document.getElementById('inviteMonthBtn');
  if (inviteMonthBtn) {
    inviteMonthBtn.addEventListener('click', function(){
      try {
        const NL = String.fromCharCode(10);
        const ym = (document.getElementById('dirYm') || {}).value || '';
        if (!ym) { alert('対象の月が分かりません。画面を開き直してからもう一度お試しください。'); return; }
        const office = (document.getElementById('dirOfficeVal') || {}).value || '';
        const label = ym.replace('-', '年') + '月';
        if (!confirm(label + 'の案件で、カレンダーに登録ずみの予定に D をゲストとして足します。' + NL
          + '（Dに通知メールは届きません。手で足したゲストは消しません）' + NL + NL + 'よろしいですか？')) return;

        const sum = { invited: 0, already: 0, unregistered: 0, noD: 0, noEmail: [], failed: [], manual: [] };
        function names(list) { return list.length ? '（' + list.slice(0, 10).join('・') + (list.length > 10 ? ' ほか' : '') + '）' : ''; }
        function post(offset){
          const body = new URLSearchParams();
          body.append('ym', ym);
          if (office) body.append('office', office);
          body.append('offset', String(offset || 0));
          return fetch('/assign-director/invite-calendar', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF || '' },
            body: body.toString()
          }).then(r => r.json().then(j => ({ ok: r.ok, j })));
        }
        function step(offset){
          return post(offset).then(({ ok, j }) => {
            if (!ok || !j || !j.ok) {
              alert((j && j.message) || '招待できませんでした。');
              if (j && j.needLink && confirm('いまGoogleカレンダーと連携しますか？')) location.href = '/google-calendar/connect?back=' + encodeURIComponent(location.pathname + location.search);  // 連携が済んだらこの画面に戻る（2026-12-03）
              return;
            }
            sum.invited += (j.invited || []).length;
            sum.already += (j.already || []).length;
            sum.unregistered += (j.unregistered || []).length;
            sum.noD += (j.noD || []).length;
            (j.noEmail || []).forEach(n => { if (sum.noEmail.indexOf(n) < 0) sum.noEmail.push(n); });
            sum.failed = sum.failed.concat(j.failed || []);
            sum.manual = sum.manual.concat(j.manual || []);   // 手で登録済み＝予定IDが無く招待できない（2026-12-01）
            if (j.rest > 0 && confirm('まだ ' + j.rest + '件 残っています。続けますか？')) return step(j.nextOffset);
            alert('✓ ' + label + '：招待した ' + sum.invited + '件／もう招待ずみ ' + sum.already + '件'
              + '／カレンダー未登録 ' + sum.unregistered + '件／Dのメールが無い ' + sum.noEmail.length + '件' + names(sum.noEmail)
              + '／手で登録済み（招待できない） ' + sum.manual.length + '件' + names(sum.manual)
              + '／失敗 ' + sum.failed.length + '件' + names(sum.failed)
              + (sum.noD ? NL + '（D未定・枠だけの案件 ' + sum.noD + '件は飛ばしました）' : '')
              + (j.rest > 0 ? NL + '（残り ' + j.rest + '件は見ていません）' : ''));
            if (sum.unregistered > 0 && confirm('カレンダーに未登録の案件が ' + sum.unregistered + '件あります（先にカレンダーに登録が要ります）。' + NL + '「カレンダー未登録の案件」のページを開きますか？')) {
              location.href = '/calendar-unregistered' + (office ? '?office=' + encodeURIComponent(office) : '');
            }
          });
        }
        inviteMonthBtn.disabled = true;
        step(0)
          .catch(() => alert('通信に失敗しました。もう一度お試しください。'))
          .then(() => { inviteMonthBtn.disabled = false; });
      } catch (e) {
        inviteMonthBtn.disabled = false;
        alert('招待できませんでした（画面を開き直してください）。');
      }
    });
  }

  // ⚠ 送れていないものが残ったまま閉じられると、また「消えた」になる。ブラウザに引き止めてもらう。
  window.addEventListener('beforeunload', function(ev){
    if (SAVE.waiting.size > 0 || SAVE.busy) {
      ev.preventDefault();
      ev.returnValue = '';
    }
  });

  // 初期描画
  rememberMonth();
  monthLabel();
  render();
</script>
@endverbatim
@endpush
