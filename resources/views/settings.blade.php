@extends('layouts.app')
@section('title', '共通設定')
@section('h1', '共通設定')
@php($active = 'settings')

@push('head')
@verbatim
<style>
    .settings-wrap { max-width: 640px; }

    /* 設定の1項目（ラベル＋説明） */
    .set-row {
      display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;
      padding: 14px 2px; border-bottom: 1px solid var(--line);
    }
    .set-row:last-child { border-bottom: none; }
    .set-row .set-label { font-size: 14px; font-weight: 700; color: var(--ink); }
    .set-row .set-note { display: block; font-size: 12px; font-weight: 400; color: var(--muted); margin-top: 3px; }
    .set-row .set-control { flex-shrink: 0; }

    /* アカウント欄 */
    .acct-value { font-size: 14px; color: var(--ink); font-weight: 600; overflow-wrap: anywhere; }
    .line-btn {
      background: #fff; color: var(--brand-dark); border: 1px solid var(--line);
      border-radius: 10px; padding: 11px 16px; font-size: 14px; font-weight: 700; cursor: pointer;
      font-family: inherit;
    }
    .line-btn:hover { background: #f3ece0; }
    .line-btn.danger { color: var(--danger); border-color: #f0b9b9; }
    .line-btn.danger:hover { background: var(--danger-soft); }

    /* 日付入力 */
    .date-input {
      padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px;
      font-size: 15px; font-family: inherit; background: #fff;
    }

    /* ON/OFFスイッチ（見た目だけのトグル） */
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

    /* 保存ボタンと「保存しました」 */
    .save-bar { display: flex; align-items: center; gap: 14px; margin-top: 16px; }
    .saved-msg { display: none; color: #2e7d32; font-weight: 700; font-size: 13px; }

    /* ① アサインMTG日の予定表 */
    .mtg-current { font-size: 13px; color: var(--ink); margin: 4px 0 12px; }
    .mtg-list { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0 12px; }
    .mtg-empty { font-size: 12.5px; color: var(--muted); margin: 4px 0 12px; }
    .mtg-chip {
      display: inline-flex; align-items: center; gap: 8px;
      background: #f3ece0; border: 1px solid var(--line); border-radius: 999px;
      padding: 6px 10px 6px 12px; font-size: 13px; font-weight: 600; color: var(--ink);
    }
    .mtg-chip.is-current { background: var(--brand-fill); color: #fff; border-color: var(--brand); }
    .mtg-chip b.rm { cursor: pointer; font-weight: 700; opacity: .8; }
    .mtg-chip b.rm:hover { opacity: 1; }
    /* 危険日（手動）：大型案件日の一覧 */
    .danger-current { font-size: 13px; font-weight: 700; color: var(--ink); margin: 4px 0 6px; }
    .big-list { display: flex; flex-direction: column; gap: 6px; max-height: 220px; overflow: auto;
      border: 1px solid var(--line); border-radius: 10px; padding: 8px; background: #fff; }
    .big-list .empty { color: var(--muted); font-size: 12.5px; padding: 4px; }
    .big-row { display: flex; align-items: center; gap: 10px; font-size: 13px; }
    .big-row .bdate { font-weight: 700; min-width: 70px; }
    .big-row .bname { flex: 1; color: var(--ink); word-break: break-word; }
    /* 企業名・拠点（2026-08-26）。どの案件か見分けるための控えめな表示。 */
    .big-row .bclient { color: #6b5c49; word-break: break-word; max-width: 34%; }
    .big-row .boffice {
      font-size: 11px; color: #6b5c49; background: #f3ece2; border: 1px solid var(--line);
      border-radius: 999px; padding: 1px 8px; white-space: nowrap;
    }
    .big-row .badd { font-size: 12px; padding: 3px 10px; white-space: nowrap; }
    .big-row .badd.done { opacity: .6; }
    .mtg-chip.danger { background: #fdecec; border-color: #f1b5b5; color: #b91c1c; }

    /* ①-3 スタッフ画面の便利リンク集（1行＝1リンク。名前・URL・ひとこと） */
    .lk-list { display: flex; flex-direction: column; gap: 8px; margin: 4px 0 12px; }
    .lk-empty { font-size: 12.5px; color: var(--muted); margin: 4px 0 12px; }
    .lk-row {
      display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
      border: 1px solid var(--line); border-radius: 10px; padding: 8px; background: #fff;
    }
    .lk-row .lk-ord { display: flex; flex-direction: column; gap: 2px; }
    .lk-row .lk-ord button {
      border: 1px solid var(--line); background: #fff; border-radius: 6px; cursor: pointer;
      font-size: 10px; line-height: 1; padding: 3px 5px; font-family: inherit; color: var(--muted);
    }
    .lk-row .lk-ord button:disabled { opacity: .3; cursor: default; }
    .lk-row .lk-fields { flex: 1; display: flex; flex-direction: column; gap: 6px; min-width: 200px; }
    .lk-row input {
      width: 100%; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px;
      font-size: 13.5px; font-family: inherit; background: #fff; box-sizing: border-box;
    }
    .lk-row input.bad { border-color: #e08a8a; background: #fdf4f4; }
    .lk-row .lk-rm {
      border: 1px solid #f0b9b9; background: #fff; color: var(--danger); border-radius: 8px;
      padding: 7px 11px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit;
    }

    /* ===== 黒ベース（ダークモード）のときの読みやすさ調整 =====
       白いボタン・白い入力欄・生成りのチップを、暗い面＋明るい文字に置き換える。
       赤（消す）・オレンジ（今の基準日）の意味は変えない。 */
    html[data-theme="dark"] .line-btn { background: var(--panel); border-color: var(--field-line); }
    html[data-theme="dark"] .line-btn:hover { background: var(--surface-3); }
    html[data-theme="dark"] .line-btn.danger { color: var(--danger-ink); border-color: var(--danger-line); }
    html[data-theme="dark"] .date-input { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .switch .track { background: var(--field-line); }
    html[data-theme="dark"] .switch .track::before { background: #e6e8ea; }
    html[data-theme="dark"] .saved-msg { color: var(--ok-ink); }
    html[data-theme="dark"] .mtg-chip { background: var(--chip-bg); border-color: var(--field-line); }
    html[data-theme="dark"] .mtg-chip.is-current { background: var(--brand-fill); color: #ffffff; }
    html[data-theme="dark"] .mtg-chip.danger { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink); }
    html[data-theme="dark"] .big-list { background: var(--surface-2); }
    html[data-theme="dark"] .big-row .bclient { color: var(--muted); }
    html[data-theme="dark"] .big-row .boffice { color: var(--muted); background: var(--chip-bg); border-color: var(--field-line); }
    html[data-theme="dark"] .lk-row { background: var(--surface-2); }
    html[data-theme="dark"] .lk-row .lk-ord button { background: var(--chip-bg); border-color: var(--field-line); }
    html[data-theme="dark"] .lk-row input { background: #1e2128; color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .lk-row input.bad { background: var(--danger-soft); border-color: #8a4a4a; }
    html[data-theme="dark"] .lk-row .lk-rm { background: var(--panel); color: var(--danger-ink); border-color: var(--danger-line); }

    /* ===== チャットワークの「メンションする人」（2026-09-17 baba要望）=====
       ⚠ 色は変数で書く（面=--panel／文字=--ink）。直に色を書くと、画面の色を切り替えたとき取り残される。 */
    .cw-ment { margin-top: 10px; border-top: 1px dashed var(--line); padding-top: 9px; }
    .cw-ment-h { font-size: 12.5px; font-weight: 700; color: var(--ink); margin-bottom: 6px; }
    .cw-ment-n { font-weight: 400; font-size: 11.5px; color: var(--muted); margin-left: 8px; }
    .cw-ment-list { display: flex; flex-wrap: wrap; gap: 6px 14px; }
    .cw-ment-p {
      display: inline-flex; align-items: center; gap: 5px;
      font-size: 12.5px; color: var(--ink); cursor: pointer;
    }
    /* チャットワークIDが名簿に無い人＝選べない。薄くして理由を添える。 */
    .cw-ment-p.noid { color: var(--muted); cursor: not-allowed; }
    .cw-ment-warn {
      font-size: 10.5px; color: var(--muted); background: var(--chip-bg);
      border-radius: 999px; padding: 1px 7px; margin-left: 4px;
    }
    /* メンションする人＝選んだ人だけ札で並べ、名前を入力して足す（2026-11-16 小沼さん）。 */
    .cw-chips { display: flex; flex-wrap: wrap; gap: 6px; min-height: 4px; }
    .cw-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 6px 3px 11px; border: 1px solid var(--line); border-radius: 999px; background: var(--chip-bg); color: var(--ink); font-size: 12.5px; }
    .cw-chip .rm { cursor: pointer; color: var(--muted); font-weight: 700; padding: 0 5px; border-radius: 999px; }
    .cw-chip .rm:hover { color: var(--danger); }
    .cw-add { display: flex; gap: 6px; align-items: center; margin-top: 7px; }
    .cw-add-input { width: 220px; padding: 6px 9px; border: 1px solid var(--line); border-radius: 7px; font-size: 13px; font-family: inherit; background: var(--panel); color: var(--ink); }
    .cw-ment-alert { font-size: 11.5px; color: var(--danger); margin-top: 7px; line-height: 1.6; }
    html[data-theme="dark"] .cw-ment-alert { color: var(--danger-ink); }

    /* 設定のかたまりは、ふだんは見出しだけに畳む（2026-11-16 小沼さん「長いので、必要なところだけ開きたい」）。
       見出しを押すと開く。開いたかたまりはこのブラウザが覚える（拠点を切り替えて読み直しても開いたまま）。
       ⚠ はじめの1行は、JSが動く前に中身が一瞬ぜんぶ見えるのを防ぐためのもの。 */
    body:not(.set-ready) .settings-wrap:has(> .panel-head) > :not(.panel-head) { display: none; }
    .settings-wrap.is-collapsed > :not(.panel-head) { display: none; }
    .settings-wrap.is-collapsed { padding-bottom: 0; }
    .settings-wrap.is-collapsed > .panel-head { margin-bottom: 0; border-bottom: none; }
    .settings-wrap.can-fold > .panel-head { cursor: pointer; user-select: none; }
    .settings-wrap.can-fold > .panel-head h2::before { content: '▾'; display: inline-block; width: 1.2em; color: var(--muted); }
    .settings-wrap.can-fold.is-collapsed > .panel-head h2::before { content: '▸'; }
    /* 見出しの横の札：この拠点の設定か、全拠点共通か（2026-12-18 小沼さん「設定は拠点ごとに画面が切り替わるように」） */
    .set-scope { display: inline-block; margin-left: 8px; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; vertical-align: middle; background: var(--panel); border: 1px solid var(--line); color: var(--muted); }
    .set-scope.is-office { background: var(--accent-soft, #fdf0e6); border-color: var(--accent, #a15c2e); color: var(--accent, #a15c2e); }

    /* ［全拠点共通］［東京］［大阪］…のボタン（2026-12-21 小沼さん・集計ダッシュボードと同じ形）。 */
    .set-scope-btns { display: flex; flex-wrap: wrap; gap: 6px; }
    .set-scope-btns a { padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; font-size: 13px; font-weight: 600;
                        color: var(--ink); background: var(--panel); text-decoration: none; }
    .set-scope-btns a:hover { border-color: var(--accent, #a15c2e); }
    .set-scope-btns a.active { background: var(--accent, #a15c2e); border-color: var(--accent, #a15c2e); color: #fff; }
    .set-scope-btns a.all { margin-right: 6px; }

    /* どちらの欄かは見出しの札で決める：札が「拠点」だけ＝拠点の欄／「全拠点共通」だけ＝共通の欄／両方＝両方に出す（中を data-set-part で分ける）。
       ⚠ 見出しに札の無い欄は両方に出る。欄を足したら見出しに札を付けること。MTG日は見出しに拠点名（#mtgOfficeName）があるので拠点の欄。 */
    html[data-set-mode="common"] .settings-wrap:has(> .panel-head h2 > .set-scope.is-office):not(:has(> .panel-head h2 > .set-scope:not(.is-office))),
    html[data-set-mode="common"] .settings-wrap:has(#mtgOfficeName),
    html[data-set-mode="common"] [data-set-part="office"],
    html[data-set-mode="common"] h2 > .set-scope.is-office,
    html[data-set-mode="office"] .settings-wrap:has(> .panel-head h2 > .set-scope:not(.is-office)):not(:has(> .panel-head h2 > .set-scope.is-office)),
    html[data-set-mode="office"] [data-set-part="common"],
    html[data-set-mode="office"] h2 > .set-scope:not(.is-office) { display: none !important; }
    .settings-wrap.can-fold > .panel-head:hover h2 { text-decoration: underline; }
    .fold-bar { display: flex; gap: 8px; align-items: center; margin: 0 0 12px; font-size: 12.5px; color: var(--muted); }
    .fold-bar button { padding: 4px 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-size: 12.5px; cursor: pointer; }
  </style>
@endverbatim
@endpush

@section('content')
@verbatim
      <div class="mock-note">ここはアサイン担当が触る「全員に効く設定」です。この画面の設定・マスタ件数はサーバ（DB）に保存され、全員・全画面に反映されます。</div>

      <!-- 拠点の切り替え。MTG日と「その拠点だけの危険日」は拠点ごとに持つので、
           どの拠点の設定を触っているかを必ず出す（選択肢は拠点マスタから作る）。 -->
      <div class="panel settings-wrap" style="margin-bottom:16px;">
        <!-- 2026-12-21 小沼さん「集計ダッシュボードみたいに、全拠点共通・各拠点のボタンで押したら変わる」。
             ［全拠点共通］＝全拠点共通の欄だけ／［拠点］＝その拠点の欄だけを出す（どちらの欄かは見出しの札で決まる＝CSS）。
             ボタンはJSで拠点マスタから作る（buildSetOffice）。下の select は今の拠点を持つためだけに残す（見えない）。 -->
        <script>
          document.documentElement.setAttribute('data-set-mode',
            new URLSearchParams(location.search).get('scope') === 'common' ? 'common' : 'office');
        </script>
        <div class="set-row" style="border-bottom:none; display:block;">
          <div style="margin-bottom:8px;">
            <span class="set-label">どの設定を編集しますか</span>
            <span class="set-note">ボタンを押すと、画面が入れ替わります。<b>［全拠点共通］</b>＝どの拠点にも効く設定（リンク集・LINEの定型文・チャットワークの部屋 など）。<b>［拠点の名前］</b>＝その拠点だけの設定（MTG日・危険日・メンション・イベントカレンダー・出社先・アサイン表GAS・案件の選択肢・機材の台帳）。</span>
          </div>
          <div id="setOfficeBtns" class="set-scope-btns"></div>
          <select id="setOffice" hidden></select>
        </div>
      </div>

      <div class="fold-bar">
        <span>見出しを押すと開きます。</span>
        <button type="button" onclick="setFoldAll(false)">すべて開く</button>
        <button type="button" onclick="setFoldAll(true)">すべて閉じる</button>
      </div>

      <!-- ① アサインMTG日の予定表 -->
      <div class="panel settings-wrap">
        <div class="panel-head"><h2>アサインMTG日の予定表（<span id="mtgOfficeName">—</span>）</h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          毎月のアサインMTGの日を、先の月ぶんもまとめて登録できます。システムは自動で
          <strong>「今日までで一番新しいMTG日」</strong>を基準に使い、その日より後に登録された案件のうち、<strong>開催日がそのMTGで見た月まで</strong>のものを「追加案件」として扱います（毎月手で直す必要はありません）。<br>
          <strong>MTGで見る月は、MTGの月の2か月後</strong>です（12/23のMTGなら2月まで＝そのあと登録した1月・2月の案件が追加案件。3月の案件と開催日が未定の案件は、次のMTGで見るので通常案件）。<br>
          <strong>MTGの日は拠点ごとに登録します。</strong>上の拠点のボタン（［東京］［大阪］…）で切り替えてください。
          案件登録の「追加案件」の自動判定は、その案件の<strong>登録拠点</strong>のMTG日で行います。
        </p>

        <div class="mtg-current">現在の基準日：<b id="mtgCurrent">—</b></div>

        <div id="mtgList" class="mtg-empty"><!-- JSで日付チップを描画 --></div>

        <div class="set-row" style="border-bottom:none;">
          <div>
            <span class="set-label">MTG日を追加</span>
            <span class="set-note">日付を選んで「追加」。来月・再来月ぶんも入れておけます。</span>
          </div>
          <div class="set-control" style="display:flex; gap:8px;">
            <input type="date" id="mtgAddDate" class="date-input">
            <button class="line-btn" onclick="addMtgDate()">追加</button>
          </div>
        </div>

        <div class="save-bar">
          <button class="btn primary" onclick="saveMtgDates()">この予定表を保存する</button>
          <span class="saved-msg" id="mtgSaved">✓ 保存しました</span>
        </div>
        <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
          ※ 案件登録画面の「追加案件」自動判定に使われます。登録が無い／まだ最初のMTGが来ていないときは自動判定せず、登録時に手動で選びます。「追加」を押しただけでは保存されません。最後に「この予定表を保存する」を押してください。
        </p>
      </div>

      <!-- ①-2 危険日（手動指定） -->
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>危険日（手動指定）<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span><span class="set-scope">全拠点の危険日</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 8px;">
          ダッシュボードの危険日カレンダーは自動でも判定しますが、<strong>「大型が1件でも人手的に危険」「全拠点を合わせると危険」</strong>など自動で拾えない日は、ここで手動で足せます。足した日はカレンダーで赤くなります。
        </p>

        <!-- ［拠点］のときは①だけ、［全拠点共通］のときは②だけ（2026-12-21） -->
        <div data-set-part="office">
        <div class="danger-current">大型案件の開催日（これから）— 押すと危険日に追加できます</div>
        <div id="bigList" class="big-list"><!-- JSで大型案件日を描画 --></div>

        <div style="font-size:12.5px; font-weight:700; color:var(--ink); margin:14px 0 4px;">
          ① この拠点だけの危険日（<span id="dangerOfficeName">—</span>）
        </div>
        <div id="dangerList" class="mtg-empty"><!-- JSで危険日チップを描画 --></div>

        <div class="set-row" style="border-bottom:none;">
          <div>
            <span class="set-label">この拠点の危険日を追加</span>
            <span class="set-note">日付を選んで「追加」。上の大型案件日の「危険日にする」からも足せます。</span>
          </div>
          <div class="set-control" style="display:flex; gap:8px;">
            <input type="date" id="dangerAddDate" class="date-input">
            <button class="line-btn" onclick="addDangerDate()">追加</button>
          </div>
        </div>

        <div class="save-bar">
          <button class="btn primary" onclick="saveDangerDates()">この拠点の危険日を保存する</button>
          <span class="saved-msg" id="dangerSaved">✓ 保存しました</span>
        </div>
        </div>

        <div data-set-part="common">
        <div style="font-size:12.5px; font-weight:700; color:var(--ink); margin:22px 0 4px;">
          ② 全拠点の危険日（どの拠点の画面にも出ます）
        </div>
        <p class="muted" style="font-size:11.5px; margin:0 0 6px;">
          全社的に人手が足りない日（大型連休・全拠点でイベントが重なる日 など）はこちらに入れてください。
        </p>
        <div id="dangerAllList" class="mtg-empty"><!-- JSで危険日チップを描画 --></div>

        <div class="set-row" style="border-bottom:none;">
          <div>
            <span class="set-label">全拠点の危険日を追加</span>
            <span class="set-note">日付を選んで「追加」。どの拠点の画面にも赤く出ます。</span>
          </div>
          <div class="set-control" style="display:flex; gap:8px;">
            <input type="date" id="dangerAllAddDate" class="date-input">
            <button class="line-btn" onclick="addDangerAllDate()">追加</button>
          </div>
        </div>

        <div class="save-bar">
          <button class="btn primary" onclick="saveDangerAllDates()">全拠点の危険日を保存する</button>
          <span class="saved-msg" id="dangerAllSaved">✓ 保存しました</span>
        </div>
        </div>
        <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
          ※「追加」だけでは保存されません。最後に保存ボタンを押してください。保存するとダッシュボードのカレンダーに反映されます。<br>
          ※ ダッシュボードのカレンダーには「<b>全拠点の危険日 ＋ その拠点の危険日</b>」がまとめて出ます。<br>
          ※ 以前に登録してあった危険日は、そのまま<b>全拠点の危険日</b>として残っています。
        </p>
      </div>

      <!-- ①-3 スタッフ画面の便利リンク集 -->
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>スタッフ画面のリンク集<span class="set-scope">全拠点共通</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 8px;">
          スタッフNotion・アンケートフォームなど、<strong>スタッフによく開いてもらいたい外部ページ</strong>をここに登録します。
          登録するとスタッフ画面の「設定」タブに一覧で出て、1タップで開けます。URLが変わったらここを直すだけでOKです。
        </p>

        <div id="linkList" class="lk-empty"><!-- JSでリンク行を描画 --></div>

        <div class="save-bar" style="margin-top:4px;">
          <button class="line-btn" onclick="addStaffLink()">＋ リンクを追加</button>
        </div>

        <div class="save-bar">
          <button class="btn primary" onclick="saveStaffLinks()">リンク集を保存する</button>
          <span class="saved-msg" id="linkSaved">✓ 保存しました</span>
        </div>
@endverbatim
        {{-- 文字数の上限はコントローラから受け取るので、Bladeを解釈する区間に置く。--}}
        <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
          ※ URLは <code>https://</code> から始まるものだけ登録できます（安全のため）。「追加」だけでは保存されません。最後に「リンク集を保存する」を押してください。<br>
          ※ 文字数は<strong>名前 {{ $staffLinkLimits['title'] }}文字・ひとこと説明 {{ $staffLinkLimits['memo'] }}文字</strong>まで（スタッフのスマホ画面で折り返して崩れないようにするため）。それ以上は入力できません。
        </p>
@verbatim
      </div>

      <!-- ② 通知設定は「個人ごとの設定」なので マイページ へ移動（2026-07-01 baba） -->
@endverbatim

      {{-- チャットワークの送り先（2026-09-15 baba要望「それぞれ贈る場所が違うから設定できるようにしてほしい」）。
           ⚠ ふつうのフォームで送る（JavaScriptを使わない）＝押した瞬間に保存され、結果が画面に出る。
           ⚠ 選択肢も既定値も App\Support\ChatworkRooms が正本。ここに部屋番号を書かない。
           ⚠ この欄は「そのまま出す区間」の外に置くこと（中に入れると差し込みの記号がそのまま出る）。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>チャットワークの送り先<span class="set-scope">送り先は全拠点共通</span><span class="set-scope is-office">メンションは<span class="js-set-office"></span>の分</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          知らせごとに、<b>送る部屋</b>と<b>メンションする人</b>を分けられます。<b>部屋を空のままにすると「共通」の部屋へ送ります。</b><br>
          部屋の番号は、チャットワークでその部屋を開いたときのURLの <b>rid</b> のうしろの数字です
          （例：<code>https://www.chatwork.com/#!rid320609834</code> → <b>320609834</b>）。
          <b>URLを丸ごと貼っても大丈夫です。</b>
        </p>

        @if (session('chatwork_rooms_status'))
          <div class="flash" style="margin:8px 0;">{{ session('chatwork_rooms_status') }}</div>
        @endif
        @foreach (session('chatwork_rooms_rejected', []) as $__msg)
          <div class="flash" style="margin:8px 0; background:#fdecec; color:#b91c1c; border-color:#f3c0c0;">{{ $__msg }}</div>
        @endforeach

        {{-- 名前の候補（入力すると下に出る）。チャットワークIDが名簿にある人だけ。 --}}
        <datalist id="cwPeopleList">
          @foreach ($mentionPeople as $__p)
            @if ($__p['hasId'])<option value="{{ $__p['name'] }}"></option>@endif
          @endforeach
        </datalist>
        <form method="POST" action="/settings/chatwork-rooms">
          @csrf
          @foreach (\App\Support\ChatworkRooms::KINDS as $__kind => $__info)
            @php($__chosen = \App\Support\ChatworkMentions::ids($__kind))
            @php($__missing = \App\Support\ChatworkMentions::missingIdNames($__kind))
            {{-- ［全拠点共通］＝部屋と共通のメンション／［拠点］＝拠点ごとのメンションの行だけ（2026-12-21）。
                 見えない欄も今までどおり一緒に送られる＝どちらで保存しても、もう片方の値は変わらない。 --}}
            <div class="set-row" style="display:block;" @if (! in_array($__kind, \App\Support\ChatworkMentions::OFFICE_SPLIT_KINDS, true)) data-set-part="common" @endif>
              <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:16px;">
                <div>
                  <span class="set-label">{{ $__info[0] }}</span>
                  <span class="set-note">{{ $__info[1] }}</span>
                </div>
                <div class="set-control" data-set-part="common">
                  <input type="text" name="rooms[{{ $__kind }}]" inputmode="numeric"
                         value="{{ \App\Support\ChatworkRooms::stored($__kind) }}"
                         placeholder="{{ \App\Support\ChatworkRooms::for($__kind) ?: '未設定' }}"
                         style="width:200px; padding:7px 9px; border:1px solid var(--line); border-radius:7px; font-size:13px; font-family:inherit;">
                </div>
              </div>

              {{-- メンションする人（2026-09-17 baba要望）。
                   ⚠ 覚えるのは名簿の人であって、チャットワークIDの数字ではない。
                   ⚠ チャットワークIDが名簿に無い人は選べない（選んでも [To:] を作れないため）。 --}}
              {{-- 拠点ごとにメンションを分ける知らせ（2026-12-16 小沼さん「拠点ごとにアサイン担当が違う」）。
                   共通の行のあとに拠点の行を並べる。拠点の行が空なら共通の人にメンション。
                   ⚠ 保存の名前は mentions[new_project@大阪][]。正本＝ChatworkMentions::kindFor --}}
              @php($__mentRows = in_array($__kind, \App\Support\ChatworkRooms::NO_MENTION_KINDS, true) ? [] : [[$__kind, 'メンションする人', $__chosen]])
              @if (in_array($__kind, \App\Support\ChatworkMentions::OFFICE_SPLIT_KINDS, true))
                @php($__mentRows[0][1] = 'メンションする人（共通：拠点の行が空のとき）')
                @foreach (\App\Support\OfficeScope::options() as $__of)
                  @php($__ok = \App\Support\ChatworkMentions::officeKey($__kind, $__of))
                  @php($__mentRows[] = [$__ok, 'メンションする人（'.$__of.'の案件）', \App\Support\ChatworkMentions::ids($__ok)])
                @endforeach
              @endif
              @foreach ($__mentRows as [$__mk, $__mlabel, $__chosen])
              @php($__missing = \App\Support\ChatworkMentions::missingIdNames($__mk))
              <div class="cw-ment" data-set-part="{{ str_contains($__mk, '@') ? 'office' : 'common' }}" @if (str_contains($__mk, '@') && ! str_ends_with($__mk, '@'.$settingsOffice)) hidden @endif>
                <div class="cw-ment-h">{{ $__mlabel }}<span class="cw-ment-n">{{ $__chosen ? count($__chosen).'名' : '選んでいません' }}</span></div>
                {{-- 2026-11-16 小沼さん「全員が並んでいて使いにくい。名前を入力して増やす形に」。
                     選んだ人だけを札で並べ、名前を入力して足す。保存で送る中身（mentions[知らせ][]＝名簿のID）は今までと同じ。
                     ⚠ 札の中の hidden が保存される本体。札を消す＝その人を外す。 --}}
                <div class="cw-chips" data-kind="{{ $__mk }}">
                  @foreach ($mentionPeople as $__p)
                    @if (in_array($__p['id'], $__chosen, true))
                      <span class="cw-chip" data-id="{{ $__p['id'] }}"><input type="hidden" name="mentions[{{ $__mk }}][]" value="{{ $__p['id'] }}">{{ $__p['name'] }}<b class="rm" title="外す" onclick="cwRemove(this)">×</b></span>
                    @endif
                  @endforeach
                </div>
                <div class="cw-add">
                  <input type="text" class="cw-add-input" list="cwPeopleList" placeholder="名前を入力して追加" autocomplete="off"
                         onkeydown="if (event.key === 'Enter') { event.preventDefault(); cwAdd(this); }" onchange="cwAdd(this, true)">
                  <button type="button" class="line-btn" onclick="cwAdd(this.previousElementSibling)">追加</button>
                </div>
                @if ($__missing)
                  <div class="cw-ment-alert">⚠ {{ implode('・', $__missing) }} さんはチャットワークIDが登録されていないので、メンションされません。アカウント管理で登録してください。</div>
                @endif
              </div>
              @endforeach
            </div>
          @endforeach

          {{-- 毎朝の「届きました」にメンションを付けるか。既定＝付けない。
               ⚠ 毎日鳴らすと見なくなって、本命の「届いていません」に気づけなくなるため。 --}}
          <div class="set-row" data-set-part="common">
            <div>
              <span class="set-label">毎朝の「届きました」にもメンションする</span>
              <span class="set-note">アサイン表の知らせは2通あります。<b>①毎朝の「届きました」</b>と<b>②届かなかった日の警告</b>です。
                ②には必ずメンションが付きます。<b>①は毎日鳴るので、既定では付けません</b>（毎日鳴ると見なくなり、②に気づけなくなるためです）。</span>
            </div>
            <div class="set-control">
              <label class="switch">
                <input type="checkbox" name="mention_daily_report" value="1" @checked($mentionDailyReport)>
                <span class="track"></span>
              </label>
            </div>
          </div>

          {{-- 人数確定・収支未入力を平日10時に自動で送るか（2026-12-09 小沼さん・既定＝切）。正本＝AutoReminders。
               ⚠ 営業さん・Dを部屋に招待し終えてから入れる。 --}}
          <div class="set-row" data-set-part="common">
            <div>
              <span class="set-label">人数確定・収支未入力のリマインドを自動で送る（平日10時）</span>
              <span class="set-note">切っているあいだは、それぞれの画面でボタンを押したときだけ送ります。
                <b>営業さん・Dを送り先の部屋に招待してから入れてください。</b>
                入れたとき、2週間前を過ぎてたまっている人数確定の案件は「送ったことに」します（最初の朝に一気に飛ばないため）。</span>
            </div>
            <div class="set-control">
              <input type="hidden" name="auto_reminders_shown" value="1">
              <label class="switch">
                <input type="checkbox" name="auto_reminders" value="1" @checked($autoReminders ?? false)>
                <span class="track"></span>
              </label>
            </div>
          </div>

          <div style="padding:10px 0 2px;">
            <button type="submit" class="btn primary">この送り先・メンションにする</button>
          </div>
        </form>

        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ 薄い文字で出ている番号は「いま実際に送っている先」です（空欄なら、そこへ送ります）。<br>
          ※ <b>メンションは1つの知らせにつき{{ \App\Support\ChatworkMentions::MAX_PEOPLE }}名まで</b>です（宛名だらけで本文が読めなくならないように）。<br>
          ※ <b>人数確定リマインド・収支未入力リマインドは、もともと案件の担当者（営業・D）にメンションとタスクが付きます。</b>
          ここで選んだ人は、それに<b>足す</b>形です（毎回かならず見てほしい人を入れてください）。<br>
          ※ <b>知らせを送るには、別途チャットワークのトークンが必要です</b>（.env の CHATWORK_TOKEN・エンジニア依頼）。
          トークンが無いあいだは、ここを設定しても送信されません。
        </p>
      </div>

      {{-- LINEの概要に付ける定型文（2026-09-16 baba要望）。
           ⚠ アサインボード（日別）の「📱 LINE」で出る概要文の、いちばん下に付く文章。
           ⚠ URLが変わるのでDBに持たせる（コードを直さなくても自分で変えられるように）。
           ⚠ ふつうのフォームで送る（JavaScriptを使わない）＝押した瞬間に保存され、結果が画面に出る。
           ⚠ この欄は「そのまま出す区間」の外に置くこと（中に入れると差し込みの記号がそのまま出る）。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。書くと、そこから先が画面に出なくなる。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>LINEの概要に付ける定型文<span class="set-scope">全拠点共通</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          <b>アサインボード（日別）の「📱 LINE」</b>で出る概要文の、いちばん下に付く文章です。
          動画チェックのフォルダ・レクチャー要否のスプレッドシート・レクチャーフォームなど、
          <b>毎回同じことを書いている部分</b>をここに入れておきます。<b>URLが変わったらここを直すだけ</b>でOKです。<br>
          空にすると、概要文には何も付きません。
        </p>

        @if (session('line_notice_status'))
          <div class="flash" style="margin:8px 0;">{{ session('line_notice_status') }}</div>
        @endif

        <form method="POST" action="/settings/line-notice">
          @csrf
          <textarea name="notice" rows="14" maxlength="{{ $lineNoticeMax }}"
                    style="width:100%; box-sizing:border-box; padding:9px 11px; border:1px solid var(--line);
                           border-radius:8px; font-size:13px; line-height:1.8; font-family:inherit;
                           background:var(--panel); color:var(--ink); resize:vertical;">{{ $lineNotice }}</textarea>
          <div style="padding:10px 0 2px;">
            <button type="submit" class="btn primary">この文章にする</button>
          </div>
        </form>

        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ {{ number_format($lineNoticeMax) }}文字までです。<br>
          ※ 上の日程・コンテンツ・集合時間・ポジションなどは<b>案件ごとに自動で入ります</b>ので、ここには書かないでください。
        </p>
      </div>

      {{-- 危険日をカレンダーに入れるときの文面（2026-09-16 baba要望）。
           ⚠ 実際にカレンダーへ入れるのはGAS。ECSは「どの日か」と「何と書くか」を渡すだけ。
           ⚠ 文面をGASの中に書かない＝直すたびにGASを開くことになるため、ここ（画面）を正本にする。
           ⚠ この欄は「そのまま出す区間」の外に置くこと。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>危険日をカレンダーに入れるときの文面<span class="set-scope">全拠点共通</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          危険日ができたら、<b>イベプラのGoogleカレンダーに予定を入れて先に枠を押さえます</b>
          （{{ $dangerCalStart }}〜{{ $dangerCalEnd }}・土日も入れます）。そのときの<b>タイトルと説明</b>をここで決めます。<br>
          予定の説明のいちばん下には、<b>危険日と判定した理由</b>と、ECSが入れた予定だという<b>目印</b>が自動で付きます。
        </p>

        @if (session('danger_cal_status'))
          <div class="flash" style="margin:8px 0;">{{ session('danger_cal_status') }}</div>
        @endif

        <form method="POST" action="/settings/danger-calendar">
          @csrf
          <label style="display:block; font-size:12.5px; margin:6px 0 4px;"><b>予定のタイトル</b></label>
          <input type="text" name="title" maxlength="{{ $dangerCalTitleMax }}" value="{{ $dangerCalTitle }}"
                 style="width:100%; box-sizing:border-box; padding:9px 11px; border:1px solid var(--line);
                        border-radius:8px; font-size:13px; font-family:inherit;
                        background:var(--panel); color:var(--ink);">
          <label style="display:block; font-size:12.5px; margin:12px 0 4px;"><b>予定の説明</b></label>
          <textarea name="body" rows="6" maxlength="{{ $dangerCalBodyMax }}"
                    style="width:100%; box-sizing:border-box; padding:9px 11px; border:1px solid var(--line);
                           border-radius:8px; font-size:13px; line-height:1.8; font-family:inherit;
                           background:var(--panel); color:var(--ink); resize:vertical;">{{ $dangerCalBody }}</textarea>
          <div style="padding:10px 0 2px;">
            <button type="submit" class="btn primary">この文面にする</button>
          </div>
        </form>

        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ タイトルを空にすると「{{ $dangerCalTitleDefault }}」に戻ります（名前のない予定を作らないためです）。<br>
          ※ ⚠ <b>目印の行は消さないでください。</b>この目印が付いた予定だけを、危険日でなくなったときにECSが消します。
          目印が無い予定（自分で入れた予定）には触りません。<br>
          ※ 入れるのは<b>{{ $dangerCalMonths }}か月先まで</b>／対象は<b>自動で赤くなる危険日と、上で手で足した危険日の両方</b>です。
        </p>
      </div>

      {{-- 案件の登録先＝拠点のイベントカレンダー（2026-12-01 小沼さん・FB No.33）。正本＝App\Support\EventCalendars。
           ⚠ ふつうのフォームで送る（押した瞬間に保存され、結果が画面に出る）。直せるのは管理者以上。
           ⚠ この欄は「そのまま出す区間」の外に置くこと。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>案件を登録するイベントカレンダー<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          マイページの「営業担当の案件」などにある<b>「📅 カレンダーに登録」</b>で、案件を入れる先のGoogleカレンダーです。
          入れる先は<b>案件を受けた拠点（案件の登録拠点）</b>のカレンダーです。<b>空の拠点は、ボタンが押せません</b>（「この拠点のカレンダーが未設定です」と出ます）。<b>東北だけは、空なら東京のカレンダーに入ります</b>。<br>
          ARENAの案件（コンテンツ名が「ARENA」で始まるもの）は、下の<b>ARENA用</b>にも入ります。
        </p>

        @if (session('event_calendars_status'))
          <div class="flash" style="margin:8px 0;">{{ session('event_calendars_status') }}</div>
        @endif

        <form method="POST" action="/settings/event-calendars">
          @csrf
          <table style="width:100%; border-collapse:collapse; font-size:13px;">
            @foreach ($eventCalendars as $ecOffice => $ecId)
              <tr data-set-office="{{ $ecOffice }}" @if ($ecOffice !== $settingsOffice) hidden @endif>
                <td style="padding:6px 8px 6px 0; white-space:nowrap; width:110px;"><b>{{ $ecOffice }}</b></td>
                <td style="padding:6px 0;">
                  <input type="text" name="calendars[{{ $ecOffice }}]" value="{{ $ecId }}" maxlength="255"
                         placeholder="{{ \App\Support\OfficeScope::groupOf($ecOffice) === $ecOffice ? '（未設定）' : '（空なら'.\App\Support\OfficeScope::groupOf($ecOffice).'のカレンダーに入ります）' }}" {{ $canEditEventCalendars ? '' : 'readonly' }}
                         style="width:100%; box-sizing:border-box; padding:7px 10px; border:1px solid var(--line);
                                border-radius:8px; font-size:12.5px; font-family:inherit; background:var(--panel); color:var(--ink);">
                </td>
              </tr>
            @endforeach
            <tr>
              <td style="padding:6px 8px 6px 0; white-space:nowrap;"><b>ARENA用</b></td>
              <td style="padding:6px 0;">
                <input type="text" name="arena" value="{{ $eventCalendarArena }}" maxlength="255"
                       placeholder="（未設定）" {{ $canEditEventCalendars ? '' : 'readonly' }}
                       style="width:100%; box-sizing:border-box; padding:7px 10px; border:1px solid var(--line);
                              border-radius:8px; font-size:12.5px; font-family:inherit; background:var(--panel); color:var(--ink);">
              </td>
            </tr>
          </table>
          @if ($canEditEventCalendars)
            <div style="padding:10px 0 2px;">
              <button type="submit" class="btn primary">このカレンダーにする</button>
            </div>
          @endif
        </form>

        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ 入れるのは<b>カレンダーID</b>です（Googleカレンダーの「設定と共有」→「カレンダーの統合」にある「カレンダーID」。例：c_xxxx@group.calendar.google.com）。<br>
          ※ 予定は<b>ボタンを押した人の名義</b>で入ります。その人がGoogle側でこのカレンダーの「予定の変更」権限を持っている必要があります。<br>
          @if (! $canEditEventCalendars)
            ※ 直せるのは管理者・Administratorだけです（違うカレンダーに入る事故を防ぐため）。
          @endif
        </p>
      </div>

      {{-- 常勤さんの出社先（通勤交通費・2026-12-15 小沼さん「設定画面で変えれるように」）。正本＝App\Support\CommuteFare。
           スタッフの請求書「📋 出勤簿から入れる」で、日ごとに「在宅／（ここの出社先）／その他」を選ぶ。
           ⚠ ふつうのフォームで送る。直せるのは管理者以上（上のイベントカレンダーと同じ門）。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>常勤さんの出社先（通勤交通費）<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          スタッフの請求書の<b>「📋 出勤簿から入れる」</b>で、常勤さんが日ごとに選ぶ出社先です。<b>1行に1つ</b>書いてください（最大{{ \App\Support\CommuteFare::MAX_PLACES }}つ）。
          どの拠点でも「在宅」と「その他（区間と金額を書く）」は必ず出ます。<b>空にすると、はじめの値</b>（東京＝Arena・One-Ikebukuro／ほかの拠点＝事務所）に戻ります。
        </p>
        <form method="POST" action="/settings/commute-places">
          @csrf
          <table style="width:100%; border-collapse:collapse; font-size:13px;">
            @foreach ($commutePlaces as $cpOffice => $cpNames)
              <tr data-set-office="{{ $cpOffice }}" @if ($cpOffice !== $settingsOffice) hidden @endif>
                <td style="padding:6px 8px 6px 0; white-space:nowrap; width:110px; vertical-align:top;"><b>{{ $cpOffice }}</b></td>
                <td style="padding:6px 0;">
                  <textarea name="places[{{ $cpOffice }}]" rows="2" {{ $canEditEventCalendars ? '' : 'readonly' }}
                            style="width:100%; box-sizing:border-box; padding:7px 10px; border:1px solid var(--line);
                                   border-radius:8px; font-size:12.5px; font-family:inherit; background:var(--panel); color:var(--ink);">{{ $cpNames }}</textarea>
                </td>
              </tr>
            @endforeach
          </table>
          @if ($canEditEventCalendars)
            <div style="padding:10px 0 2px;"><button type="submit" class="btn primary">出社先を保存</button></div>
          @endif
        </form>
        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ 区間と往復の運賃は、スタッフごと・出社先の名前ごとに覚えます。<b>名前を変えると、その出社先は初めて扱い</b>（運賃が空）になります。<br>
          @if (! $canEditEventCalendars)
            ※ 直せるのは管理者・Administratorだけです。
          @endif
        </p>
      </div>

      {{-- アサイン表GASのURL（拠点ごと・2026-12-17 小沼さん）。正本＝App\Support\SheetDiffCheck。
           差分チェックの「表から読み直す」で、ECSがこのURLに「いま送って」と頼む（合言葉は受信箱と同じもの）。
           ⚠ ふつうのフォームで送る。直せるのは管理者以上（上のイベントカレンダーと同じ門）。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>アサイン表GASのURL<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          <a href="/diff-check">差分チェック</a>の<b>「🔄 表から読み直す」</b>で呼ぶ、アサイン表のGAS（ウェブアプリ）のURLです。
          <b>https://script.google.com/ で始まるURL</b>だけ保存できます。空にした拠点はボタンが押せなくなります。
        </p>
        @if (session('sheet_gas_status'))
          <div class="muted" style="font-size:12.5px; margin:0 0 6px;"><b>{{ session('sheet_gas_status') }}</b></div>
        @endif
        <form method="POST" action="/settings/sheet-gas-urls">
          @csrf
          <table style="width:100%; border-collapse:collapse; font-size:13px;">
            @foreach ($sheetGasUrls as $sgOffice => $sgUrl)
              <tr data-set-office="{{ $sgOffice }}" @if ($sgOffice !== $settingsOffice) hidden @endif>
                <td style="padding:6px 8px 6px 0; white-space:nowrap; width:110px;"><b>{{ $sgOffice }}</b></td>
                <td style="padding:6px 0;">
                  <input type="text" name="urls[{{ $sgOffice }}]" value="{{ $sgUrl }}" maxlength="500"
                         placeholder="（未設定）" {{ $canEditEventCalendars ? '' : 'readonly' }}
                         style="width:100%; box-sizing:border-box; padding:6px 10px; border:1px solid var(--line);
                                border-radius:8px; font-size:12px; font-family:inherit; background:var(--panel); color:var(--ink);">
                </td>
              </tr>
            @endforeach
          </table>
          @if ($canEditEventCalendars)
            <div style="padding:10px 0 2px;"><button type="submit" class="btn primary">GASのURLを保存</button></div>
          @endif
        </form>
        @if (! $canEditEventCalendars)
          <p class="muted" style="font-size:11.5px; margin:8px 0 0;">※ 直せるのは管理者・Administratorだけです。</p>
        @endif
      </div>

      {{-- 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）。正本＝App\Support\OfficeOptions。
           2026-12-21 小沼さん「ほかのページみたいに拠点ごとの仕組みに」＝マスタ管理から移した。上の拠点の切り替えの拠点だけ出す。
           保存先はこれまでと同じ /masters/office-options（保存したらここへ戻る）。直せるのは社員以上（これまでと同じ門）。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" id="office-options" style="margin-top:20px;">
        <div class="panel-head"><h2>案件の選択肢（集合形式・音響機材・移動車両・運営場所）<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          案件登録・案件編集のプルダウンに出るものです。<b>1行に1つ</b>書いてください。並べた順に出ます。<br>
          <b>まだ設定していない拠点は、東京と同じ内容（既定）が出ます。</b>「運営場所」には、ほかの拠点への<b>「○○依頼」</b>が自動で足されます（書かなくてOK）。<br>
          ⚠ 移動車両・音響機材は、下の<b>車・音響機材の台帳</b>の「案件の選択肢と結ぶ名前」と同じ書き方にすると、車・機材の空きの表とつながります（「+」は半角）。
        </p>
        @if (session('office_options_status'))
          <div class="muted" style="font-size:12.5px; margin:0 0 6px;"><b>{{ session('office_options_status') }}</b></div>
        @endif
        <form method="POST" action="/masters/office-options">
          @csrf
          <input type="hidden" name="office" value="{{ $settingsOffice }}">
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
            @foreach (\App\Support\OfficeOptions::KINDS as $ooKind => $ooLabel)
              <div>
                <label style="display:block; font-size:13px; font-weight:700; margin-bottom:4px;">{{ $ooLabel }}</label>
                <textarea name="kinds[{{ $ooKind }}]" rows="10"
                          style="width:100%; box-sizing:border-box; font-family:inherit; font-size:13px; padding:8px; border:1px solid var(--line); border-radius:8px; background:var(--panel); color:var(--ink);">{{ \App\Support\OfficeOptions::text($settingsOffice, $ooKind) }}</textarea>
              </div>
            @endforeach
          </div>
          <div style="padding:10px 0 2px;"><button type="submit" class="btn primary"><span class="js-set-office"></span>の選択肢を保存</button></div>
        </form>
      </div>

      {{-- 車・音響機材の台帳（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
           機材1つ＝Googleのリソースカレンダー1つ。予約そのものはGoogleカレンダーが正（ECSは台帳だけ持つ）。
           ⚠ ふつうのフォームで送る。直せるのは管理者以上（上のイベントカレンダーと同じ門）。
           ⚠ この欄は「そのまま出す区間」の外に置くこと。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>車・音響機材のカレンダー（台帳）<span class="set-scope is-office"><span class="js-set-office"></span>の設定</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          案件編集の<b>「押さえている機材（カレンダーより）」</b>と<a href="/gear">機材の空き一覧</a>で使う、機材ごとのGoogleリソースカレンダーです。<br>
          <b>案件の選択肢と結ぶ名前</b>＝案件の音響機材の選択肢（例 サンワ）。同じ名前の機材が、その案件の「押さえる候補」に出ます。<b>空</b>の機材は候補に出ません（空き一覧には出ます）。<br>
          使わなくなった機材は<b>「使う」のチェックを外す</b>と止まります（消しません）。<br>
          <b>故障・修理</b>：「🔧故障中」「🔧修理中」と<b>いつから〜いつまで</b>を入れると、その期間は空き一覧のマスがグレーになり、案件で押さえられなくなります（日付が空＝ずっと。直ったら「使える」に戻す）。
        </p>

        @if (session('gear_calendars_status'))
          <div class="flash" style="margin:8px 0;">{{ session('gear_calendars_status') }}</div>
        @endif

        <form method="POST" action="/settings/gear-calendars">
          @csrf
          <div style="overflow-x:auto;">
          <table style="width:100%; border-collapse:collapse; font-size:12.5px;">
            <tr style="color:var(--muted); font-size:11.5px; text-align:left;">
              <th style="padding:4px 6px 4px 0;">拠点</th><th style="padding:4px 6px;">種類</th><th style="padding:4px 6px;">表示名</th>
              <th style="padding:4px 6px;">案件の選択肢と結ぶ名前</th><th style="padding:4px 6px;">カレンダーID</th><th style="padding:4px 6px;">並び</th><th style="padding:4px 6px;">使う</th>
              <th style="padding:4px 6px;">故障・修理</th><th style="padding:4px 6px;">いつから</th><th style="padding:4px 6px;">いつまで</th>
            </tr>
            @foreach ($gearCalendars as $gc)
              <tr data-set-office="{{ $gc->office }}" @if ($gc->office !== $settingsOffice) hidden @endif>
                <td style="padding:4px 6px 4px 0;">
                  <select name="rows[{{ $gc->id }}][office]" {{ $canEditEventCalendars && optional(auth()->user())->permission === 'admin' ? '' : 'disabled' }} title="拠点を付け替えられるのは Administrator だけです" style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:5px;">
                    @foreach (array_unique(array_merge($gearOffices, [$gc->office])) as $go)
                      <option value="{{ $go }}" {{ $go === $gc->office ? 'selected' : '' }}>{{ $go }}</option>
                    @endforeach
                  </select>
                </td>
                <td style="padding:4px 6px;">
                  <select name="rows[{{ $gc->id }}][kind]" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'disabled' }} style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:5px;">
                    @foreach ($gearKinds as $gk => $gkLabel)
                      <option value="{{ $gk }}" {{ $gk === $gc->kind ? 'selected' : '' }}>{{ $gkLabel }}</option>
                    @endforeach
                  </select>
                </td>
                <td style="padding:4px 6px;"><input type="text" name="rows[{{ $gc->id }}][label]" value="{{ $gc->label }}" maxlength="255" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="width:100%; min-width:150px; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit;"></td>
                <td style="padding:4px 6px;"><input type="text" name="rows[{{ $gc->id }}][option_label]" value="{{ $gc->option_label }}" maxlength="255" placeholder="（候補に出さない）" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="width:100%; min-width:110px; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit;"></td>
                <td style="padding:4px 6px;"><input type="text" name="rows[{{ $gc->id }}][calendar_id]" value="{{ $gc->calendar_id }}" maxlength="255" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="width:100%; min-width:220px; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit; font-size:11.5px;"></td>
                <td style="padding:4px 6px;"><input type="number" name="rows[{{ $gc->id }}][sort]" value="{{ $gc->sort }}" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="width:60px; padding:5px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink);"></td>
                <td style="padding:4px 6px; text-align:center;"><input type="checkbox" name="rows[{{ $gc->id }}][active]" value="1" {{ $gc->active ? 'checked' : '' }} {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'disabled' }}></td>
                {{-- 故障中・修理中と期間（空＝決めない＝ずっと）。期間の日は空き一覧でグレー・押さえられない（12/3） --}}
                <td style="padding:4px 6px;">
                  <select name="rows[{{ $gc->id }}][repair_status]" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'disabled' }} style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:4px;">
                    <option value="">使える</option>
                    @foreach ($gearRepairStatuses as $rs)
                      <option value="{{ $rs }}" {{ $gc->repair_status === $rs ? 'selected' : '' }}>🔧{{ $rs }}</option>
                    @endforeach
                  </select>
                </td>
                <td style="padding:4px 6px;"><input type="date" name="rows[{{ $gc->id }}][repair_from]" value="{{ $gc->repair_from?->format('Y-m-d') }}" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:4px;"></td>
                <td style="padding:4px 6px;"><input type="date" name="rows[{{ $gc->id }}][repair_until]" value="{{ $gc->repair_until?->format('Y-m-d') }}" {{ $canEditEventCalendars && \App\Support\GearCalendars::canEditRow($gc, auth()->user()) ? '' : 'readonly' }} style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:4px;"></td>
              </tr>
            @endforeach
            @if ($canEditEventCalendars)
              {{-- 足す行は5つ（空の行は保存しない・2026-12-18 大阪「全て入りきらず」）。拠点は開いた人の拠点を先に選んでおく --}}
              @for ($ni = 0; $ni < 5; $ni++)
              <tr>
                <td style="padding:8px 6px 4px 0;">
                  <select name="news[{{ $ni }}][office]" style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:5px;">
                    @foreach ($gearOffices as $go)
                      <option value="{{ $go }}" {{ $go === $settingsOffice ? 'selected' : '' }}>{{ $go }}</option>
                    @endforeach
                  </select>
                </td>
                <td style="padding:8px 6px 4px;">
                  <select name="news[{{ $ni }}][kind]" style="background:var(--panel); color:var(--ink); border:1px solid var(--line); border-radius:6px; padding:5px;">
                    @foreach ($gearKinds as $gk => $gkLabel)
                      <option value="{{ $gk }}">{{ $gkLabel }}</option>
                    @endforeach
                  </select>
                </td>
                <td style="padding:8px 6px 4px;"><input type="text" name="news[{{ $ni }}][label]" maxlength="255" placeholder="＋ 足す機材の名前（{{ $ni + 1 }}）" style="width:100%; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit;"></td>
                <td style="padding:8px 6px 4px;"><input type="text" name="news[{{ $ni }}][option_label]" maxlength="255" placeholder="例 サンワ" style="width:100%; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit;"></td>
                <td style="padding:8px 6px 4px;"><input type="text" name="news[{{ $ni }}][calendar_id]" maxlength="255" placeholder="c_xxxx@resource.calendar.google.com" style="width:100%; box-sizing:border-box; padding:5px 8px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink); font-family:inherit; font-size:11.5px;"></td>
                <td style="padding:8px 6px 4px;"><input type="number" name="news[{{ $ni }}][sort]" value="{{ (int) ($gearCalendars->max('sort') ?? 0) + 10 * ($ni + 1) }}" style="width:60px; padding:5px; border:1px solid var(--line); border-radius:6px; background:var(--panel); color:var(--ink);"></td>
                <td></td>
              </tr>
              @endfor
            @endif
          </table>
          </div>
          @if ($canEditEventCalendars)
            <div style="padding:10px 0 2px;">
              <button type="submit" class="btn primary">機材の台帳を保存</button>
            </div>
          @endif
        </form>
        <p class="muted" style="font-size:11.5px; margin:8px 0 0; line-height:1.7;">
          ※ カレンダーIDは、Googleカレンダーの機材（リソース）の「設定」にある「カレンダーID」（例：c_xxxx@resource.calendar.google.com）です。<br>
          @if (! $canEditEventCalendars)
            ※ 直せるのは管理者・Administratorだけです（違う機材を押さえる事故を防ぐため）。
          @endif
        </p>
      </div>

      {{-- アクティブスタッフ増加計画。
           ⚠ 2026-09-18 に設定の欄そのものを「アクティブスタッフ増加計画」画面へ移した（baba要望
             「1つの画面に設定画面も集約して、常時表示にする」）。ここは行き先の案内だけ。
           ⚠ このコメントにBladeの命令名（＠から始まる語）を書かないこと。 --}}
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>アクティブスタッフ増加計画<span class="set-scope">全拠点共通</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0;">
          <b>設定はこの画面から移りました。</b>階層・1回あたりの時間・タイミーの費用・
          <b>スタッフに見せるかどうか</b>は、<a href="/active-bonus">アクティブスタッフ増加計画</a> の画面の下にある
          「⚙ 決まりの設定」で変えられます（数字を見ながら直せるように1つの画面にまとめました）。
        </p>
      </div>

@verbatim

      <!-- ③ マスタ管理 -->
      <div class="panel settings-wrap" style="margin-top:20px;">
        <div class="panel-head"><h2>マスタ管理<span class="set-scope">全拠点共通</span></h2></div>
        <p class="muted" style="font-size:12.5px; margin:0 0 6px;">
          案件登録やアサインで使う「選択肢の元データ」をまとめて管理します。ここを直すと、全画面の選択肢に反映されます。
        </p>

        <div class="set-row">
          <div>
            <span class="set-label">拠点（事務所）</span>
            <span class="set-note"><span id="mcOfficeEx">東京／大阪 など</span>（現在 <span id="mcOffice">-</span>件）</span>
          </div>
          <div class="set-control"><button class="line-btn" onclick="location.href='/masters#offices'">管理する</button></div>
        </div>

        <div class="set-row">
          <div>
            <span class="set-label">コンテンツ</span>
            <span class="set-note">水合戦／運動会／縁日 など、案件名に使うコンテンツ（現在 <span id="mcContent">-</span>件）</span>
          </div>
          <div class="set-control"><button class="line-btn" onclick="location.href='/masters#contents'">管理する</button></div>
        </div>

        <div class="set-row">
          <div>
            <span class="set-label">ポジション（役割）</span>
            <span class="set-note"><span id="mcPosEx">D／SD／OP／MC／FC／CK／軍師・サポーター／受付</span>（現在 <span id="mcPos">-</span>件）</span>
          </div>
          <div class="set-control"><button class="line-btn" onclick="location.href='/masters#positions'">一覧を見る</button></div>
        </div>

        <p class="muted" style="font-size:11.5px; margin:12px 0 0;">
          ※ コンテンツ・拠点は「管理する」から追加・編集・削除できます。ポジション（役割）はシステムの土台のため一覧表示のみです。
        </p>
      </div>
@endverbatim
@endsection

@push('scripts')
<script>
  // マスタ件数（SettingsController が DB から数えた実データ）。
  window.ECS_SETTINGS_COUNTS = @json($masterCounts ?? null);
  // アサインMTG日の予定表（DB保存の一覧・昇順）。案件登録の「追加案件」自動判定に使う。
  window.ECS_MTG_DATES = @json($assignMtgDates ?? []);
  // 今日までで一番新しいMTG日＝現在の基準日（無ければ null）。
  window.ECS_MTG_CURRENT = @json($assignMtgCurrent ?? null);
  // 危険日（手動指定）。この拠点だけの分と、全拠点共通の分を分けて渡す（2026-08-26）。
  window.ECS_DANGER_DATES = @json($dangerDatesOffice ?? []);
  window.ECS_DANGER_ALL_DATES = @json($dangerDatesAll ?? []);
  // どの拠点の設定を編集しているか＋拠点の選択肢（正本＝拠点マスタ）。
  window.ECS_SETTINGS_OFFICE = @json($settingsOffice ?? '');
  window.ECS_OFFICES = @json($offices ?? []);
  // 大型案件の開催日一覧（これから）＝危険日にワンクリックで足す候補。
  window.ECS_BIG_EVENTS = @json($bigEventDates ?? []);
  // スタッフ画面の便利リンク集（[{title,url,memo}, ...]）。
  window.ECS_STAFF_LINKS = @json($staffLinks ?? []);
  // 各入力欄の文字数上限（正本は App\Support\StaffLinks の定数）。
  window.ECS_STAFF_LINK_LIMITS = @json($staffLinkLimits ?? ['title' => 40, 'memo' => 60, 'url' => 500]);
  // 保存POST用のCSRFトークン。
  window.ECS_CSRF = @json(csrf_token());

  // ===== チャットワークの「メンションする人」：名前を入力して足す（2026-11-16 小沼さん）=====
  // 名簿の人（id・名前・チャットワークIDがあるか）。保存するのは名簿のID（今までと同じ）。
  window.ECS_CW_PEOPLE = @json($mentionPeople ?? []);
  window.ECS_CW_MAX = @json(\App\Support\ChatworkMentions::MAX_PEOPLE);
  function cwCount(box){
    var n = box.querySelectorAll('.cw-chip').length;
    var lab = box.parentNode.querySelector('.cw-ment-n');
    if (lab) lab.textContent = n ? n + '名（「この送り先・メンションにする」で保存）' : '選んでいません（「この送り先・メンションにする」で保存）';
  }
  function cwRemove(x){ var chip = x.closest('.cw-chip'), box = chip.parentNode; chip.remove(); cwCount(box); }
  // quiet＝候補を選んだだけのとき（見つからなくても文句を言わない＝入力の途中かもしれない）。
  function cwAdd(input, quiet){
    var name = String(input.value || '').replace(/[\s　]+/g, '');
    if (!name) return;
    var norm = function(s){ return String(s || '').replace(/[\s　]+/g, ''); };
    var all = window.ECS_CW_PEOPLE || [];
    var hit = all.filter(function(p){ return norm(p.name) === name; });
    if (!hit.length) hit = all.filter(function(p){ return norm(p.name).indexOf(name) >= 0; });
    if (hit.length !== 1) {
      if (!quiet) alert(hit.length ? '「' + input.value + '」に当てはまる人が ' + hit.length + ' 名います。候補から選ぶか、もう少し長く入力してください。' : '「' + input.value + '」さんは名簿に見つかりません。');
      return;
    }
    var p = hit[0];
    if (!p.hasId) { alert(p.name + ' さんはチャットワークIDが名簿に登録されていないので、メンションできません。アカウント管理で登録してください。'); return; }
    var box = input.closest('.cw-ment').querySelector('.cw-chips');
    var ids = Array.prototype.map.call(box.querySelectorAll('.cw-chip'), function(c){ return c.dataset.id; });
    if (ids.indexOf(String(p.id)) >= 0) { input.value = ''; return; }
    if (ids.length >= window.ECS_CW_MAX) { alert('メンションは1つの知らせにつき ' + window.ECS_CW_MAX + ' 名までです。'); return; }
    var chip = document.createElement('span');
    chip.className = 'cw-chip'; chip.dataset.id = p.id;
    var hid = document.createElement('input');
    hid.type = 'hidden'; hid.name = 'mentions[' + box.dataset.kind + '][]'; hid.value = p.id;
    var rm = document.createElement('b');
    rm.className = 'rm'; rm.title = '外す'; rm.textContent = '×'; rm.onclick = function(){ cwRemove(rm); };
    chip.appendChild(hid); chip.appendChild(document.createTextNode(p.name)); chip.appendChild(rm);
    box.appendChild(chip);
    input.value = '';
    cwCount(box);
  }

  // ===== 設定のかたまりを畳む（2026-11-16 小沼さん）=====
  // ふだんは見出しだけ。見出しを押すと開く。開いたかたまりは、このブラウザが覚える。
  // ⚠ 覚えられないブラウザ（プライベートウィンドウ等）でも動くように、読み書きは必ず try で囲む。
  (function(){
    var KEY = 'ecs_settings_open';
    function load(){ try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } }
    function save(o){ try { localStorage.setItem(KEY, JSON.stringify(o)); } catch (e) {} }
    function panels(){ return Array.prototype.slice.call(document.querySelectorAll('.settings-wrap')).filter(function(p){ return p.querySelector(':scope > .panel-head'); }); }
    // 見出しの文字をかたまりの名前にする（「（東京）」のような拠点名は外す＝拠点を変えても同じかたまり）。
    function keyOf(p){ var h = p.querySelector(':scope > .panel-head h2'); return h ? h.textContent.replace(/（.*?）/g, '').trim() : ''; }
    function apply(){
      var open = load();
      panels().forEach(function(p){
        p.classList.add('can-fold');
        p.classList.toggle('is-collapsed', !open[keyOf(p)]);
        var head = p.querySelector(':scope > .panel-head');
        if (head.dataset.foldBound) return;
        head.dataset.foldBound = '1';
        head.setAttribute('title', '押すと開く／閉じる');
        head.addEventListener('click', function(ev){
          // 見出しの中のボタン・リンク・入力を押したときは畳まない。
          if (ev.target.closest('button, a, input, select, textarea, label')) return;
          var o = load(), k = keyOf(p), nowCollapsed = !p.classList.contains('is-collapsed');
          p.classList.toggle('is-collapsed', nowCollapsed);
          if (nowCollapsed) delete o[k]; else o[k] = 1;
          save(o);
        });
      });
      document.body.classList.add('set-ready');
    }
    window.setFoldAll = function(collapse){
      var o = {};
      panels().forEach(function(p){ p.classList.toggle('is-collapsed', collapse); if (!collapse) o[keyOf(p)] = 1; });
      save(o);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', apply); else apply();
  })();
</script>
@verbatim
<script>
  // --- 「保存しました」を一定時間だけ表示 ---
  function flashSaved(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'inline';
    setTimeout(() => { el.style.display = 'none'; }, 2500);
  }

  // --- 保存POSTの共通処理 ---
  // 以前は失敗すると何が起きても「通信環境を確認して」と出していたので、原因が分からなかった。
  // いちばん多いのは 419＝ログインの有効期限切れ（画面を開きっぱなしにしていた）で、
  // これは通信ではなく「再読み込みすれば直る」問題なので、そう言葉で出す。
  function postSave(url, payload) {
    return fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': window.ECS_CSRF,
        'Accept': 'application/json',
      },
      body: JSON.stringify(payload),
    }).then(function (r) {
      if (r.ok) return r.json();
      return r.text().then(function (body) {
        let msg = '';
        try { msg = (JSON.parse(body) || {}).message || ''; } catch (e) { /* HTMLが返ってきた等 */ }
        let text;
        if (r.status === 419)      text = 'ログインの有効期限が切れました。\nこの画面を再読み込み（F5）してから、もう一度入力して保存してください。';
        else if (r.status === 401) text = 'ログアウトされています。もう一度ログインしてください。';
        else if (r.status === 403) text = 'この操作をする権限がありません。管理者に連絡してください。';
        else if (r.status === 422) text = msg || '入力した内容に問題があります。もう一度確認してください。';
        else if (r.status === 404) text = '保存先が見つかりません（コード404）。アプリの更新が反映されていない可能性があります。';
        else                       text = '保存中にエラーが出ました（コード ' + r.status + '）。' + (msg ? '\n' + msg : '');
        const err = new Error(text);
        err.ecsShown = true;   // 下の saveFailed でそのまま出してよい印
        throw err;
      });
    });
  }

  // 保存に失敗したときの案内。fetch そのものが失敗したときだけ「通信」の話をする。
  function saveFailed(e) {
    alert(e && e.ecsShown
      ? e.message
      : 'サーバーに繋がりませんでした。電波やネットワークを確認して、もう一度お試しください。');
  }

  // --- 拠点の切り替え（この画面のMTG日・その拠点の危険日はここで決まる）---
  function setEsc(x){
    return String(x == null ? '' : x)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }
  function settingsOffice(){
    const sel = document.getElementById('setOffice');
    return (sel && sel.value) ? sel.value : (window.ECS_SETTINGS_OFFICE || '');
  }
  function buildSetOffice(){
    const sel = document.getElementById('setOffice');
    if (!sel) return;
    const mine = window.ECS_SETTINGS_OFFICE || '';
    sel.innerHTML = (window.ECS_OFFICES || []).map(function(o){
      return '<option value="' + setEsc(o) + '"' + (o === mine ? ' selected' : '') + '>'
           + setEsc(o) + '</option>';
    }).join('');
    // ［全拠点共通］［東京］［大阪］…のボタン（2026-12-21 小沼さん）。押すと画面を開き直す＝未保存分と混ざらない。
    const btns = document.getElementById('setOfficeBtns');
    if (btns) {
      const common = document.documentElement.getAttribute('data-set-mode') === 'common';
      btns.innerHTML = '<a class="all' + (common ? ' active' : '') + '" href="/settings?scope=common">全拠点共通</a>'
        + (window.ECS_OFFICES || []).map(function(o){
            return '<a class="' + (!common && o === mine ? 'active' : '') + '"'
                 + ' href="/settings?office=' + encodeURIComponent(o) + '">' + setEsc(o) + '</a>';
          }).join('');
    }
    // 見出しにも拠点名を出す（どの拠点を触っているか取り違えないように）。
    const name = settingsOffice() || '—';
    ['mtgOfficeName', 'dangerOfficeName'].forEach(function(id){
      const el = document.getElementById(id);
      if (el) el.textContent = name;
    });
    document.querySelectorAll('.js-set-office').forEach(function(el){ el.textContent = name; });
  }
  // 拠点を変えたら、その拠点の内容を読み直す（画面を開き直す＝作業中の未保存分と混ざらない）。
  function onSetOfficeChange(){
    const v = settingsOffice();
    location.href = '/settings?office=' + encodeURIComponent(v);
  }

  // --- ① アサインMTG日の予定表（拠点ごとにDB保存）---
  // 画面上の作業コピー。DB由来の一覧をコピーして持ち、追加/削除→最後にまとめて保存する。
  let MTG_DATES = Array.isArray(window.ECS_MTG_DATES) ? window.ECS_MTG_DATES.slice() : [];

  function todayStr() {                          // 端末の今日を 'YYYY-MM-DD' で
    const d = new Date(), p = n => String(n).padStart(2, '0');
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }
  function mdLabel(iso) {                         // 'YYYY-MM-DD' → 'M/D'
    const a = String(iso).split('-');
    return a.length === 3 ? (Number(a[1]) + '/' + Number(a[2])) : iso;
  }
  function currentBase() {                        // 今日までで一番新しいMTG日（過ぎた中で最新）
    const t = todayStr();
    const past = MTG_DATES.filter(d => d <= t);
    return past.length ? past[past.length - 1] : null;
  }
  // そのMTGで見る月＝MTGの月の2か月後（12/23 → 2月。正本 AssignMtg::coveredMonth・2026-12-17 小沼さん）。
  function coveredMonthLabel(d) {
    const m = (Number(d.slice(5, 7)) + 1) % 12 + 1;
    return m + '月';
  }
  function renderMtg() {
    MTG_DATES.sort();
    const cur = currentBase();
    const curEl = document.getElementById('mtgCurrent');
    if (curEl) curEl.textContent = cur
      ? (mdLabel(cur) + '（' + coveredMonthLabel(cur) + 'まで見た回。この日より後に登録した、開催日が' + coveredMonthLabel(cur) + 'までの案件が追加案件）')
      : '未設定（自動判定なし）';

    const list = document.getElementById('mtgList');
    if (!list) return;
    if (!MTG_DATES.length) {
      list.className = 'mtg-empty';
      list.textContent = 'まだ登録がありません。下の欄から追加してください。';
      return;
    }
    list.className = 'mtg-list';
    list.innerHTML = MTG_DATES.map(function (d, i) {
      const isCur = (d === cur);
      return '<span class="mtg-chip' + (isCur ? ' is-current' : '') + '">' +
             setEsc(mdLabel(d)) + '（' + coveredMonthLabel(d) + 'まで）' + (isCur ? '（基準）' : '') +
             ' <b class="rm" onclick="removeMtgDate(' + i + ')">×</b></span>';
    }).join('');
  }
  function addMtgDate() {
    const el = document.getElementById('mtgAddDate');
    const v = el.value;
    if (!v) { alert('日付を選んでください。'); return; }
    if (MTG_DATES.indexOf(v) === -1) MTG_DATES.push(v);
    el.value = '';
    renderMtg();
  }
  function removeMtgDate(i) {
    MTG_DATES.splice(i, 1);
    renderMtg();
  }
  function saveMtgDates() {
    // 第2引数に失敗処理を渡す＝保存成功後の画面更新でつまずいても「保存失敗」と誤表示しない。
    postSave('/settings/mtg-dates', { dates: MTG_DATES, office: settingsOffice() }).then(
      res => { if (Array.isArray(res.dates)) MTG_DATES = res.dates; renderMtg(); flashSaved('mtgSaved'); },
      saveFailed
    );
  }

  // --- ①-2 危険日（手動指定）（DBに保存＝ダッシュボードのカレンダーに効く）---
  let DANGER_DATES = Array.isArray(window.ECS_DANGER_DATES) ? window.ECS_DANGER_DATES.slice() : [];
  const BIG_EVENTS = Array.isArray(window.ECS_BIG_EVENTS) ? window.ECS_BIG_EVENTS.slice() : [];

  // 大型案件の開催日一覧を描く。すでに危険日にした日はボタンを「追加済み」にする。
  function renderBigEvents() {
    const box = document.getElementById('bigList');
    if (!box) return;
    if (!BIG_EVENTS.length) {
      box.innerHTML = '<div class="empty">これから開催の大型案件はありません。</div>';
      return;
    }
    box.innerHTML = BIG_EVENTS.map(function (e) {
      // どちらか（この拠点／全拠点）に入っていれば「追加済み」にする。
      const done = DANGER_DATES.indexOf(e.date) !== -1
                || (typeof DANGER_ALL !== 'undefined' && DANGER_ALL.indexOf(e.date) !== -1);
      // 企業名（クライアント）と拠点も出す＝同じコンテンツが並ぶとどの案件か分からないため
      // （2026-08-26 baba要望）。未入力なら出さない。
      const client = e.client ? ('<span class="bclient">' + setEsc(window.ecsSama(e.client)) + '</span>') : '';
      const office = e.office ? ('<span class="boffice">' + setEsc(e.office) + '</span>') : '';
      return '<div class="big-row">' +
        '<span class="bdate">' + setEsc(e.label) + '</span>' +
        '<span class="bname">' + setEsc(e.name) + '</span>' + client + office +
        '<button class="line-btn badd' + (done ? ' done' : '') + '" data-date="' + setEsc(e.date) + '" onclick="addDangerFromBig(this.dataset.date)">' +
        (done ? '追加済み' : '危険日にする') + '</button>' +
        '</div>';
    }).join('');
  }
  // きょうより前の日か（"2026-11-16" の形どうしを文字で比べる）。
  function isPastDay(d) {
    const t = new Date();
    const today = t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0');
    return String(d) < today;
  }
  function renderDanger() {
    DANGER_DATES.sort();
    const list = document.getElementById('dangerList');
    if (!list) return;
    // 過ぎた日は並べない（2026-11-16 小沼さん「過去の日程は消えていってほしい」）。
    // ⚠ 見せないだけ＝データは消さない（過去のカレンダーの印はそのまま残る）。番号 i は元の並びのまま使う。
    const past = DANGER_DATES.filter(isPastDay).length;
    const pastNote = past ? '<span class="muted" style="font-size:11.5px; margin-left:6px;">（過ぎた日 ' + past + '件は表示していません）</span>' : '';
    if (DANGER_DATES.length === past) {
      list.className = 'mtg-empty';
      list.innerHTML = 'まだ手動の危険日はありません。上の大型案件日か、下の欄から追加してください。' + pastNote;
    } else {
      list.className = 'mtg-list';
      list.innerHTML = DANGER_DATES.map(function (d, i) {
        if (isPastDay(d)) return '';
        return '<span class="mtg-chip danger">' + setEsc(mdLabel(d)) +
               ' <b class="rm" onclick="removeDangerDate(' + i + ')">×</b></span>';
      }).join('') + pastNote;
    }
    renderBigEvents();   // ボタンの「追加済み」表示を更新
  }
  function addDangerDate() {
    const el = document.getElementById('dangerAddDate');
    const v = el.value;
    if (!v) { alert('日付を選んでください。'); return; }
    if (DANGER_DATES.indexOf(v) === -1) DANGER_DATES.push(v);
    el.value = '';
    renderDanger();
  }
  function addDangerFromBig(date) {
    if (DANGER_DATES.indexOf(date) === -1) DANGER_DATES.push(date);
    renderDanger();
  }
  function removeDangerDate(i) {
    DANGER_DATES.splice(i, 1);
    renderDanger();
  }
  function saveDangerDates() {
    postSave('/settings/danger-dates',
             { dates: DANGER_DATES, scope: 'office', office: settingsOffice() }).then(
      res => { if (Array.isArray(res.dates)) DANGER_DATES = res.dates; renderDanger(); flashSaved('dangerSaved'); },
      saveFailed
    );
  }

  // --- ①-2b 全拠点の危険日（どの拠点の画面にも出る）---
  // ⚠ 保存先は今までのキーそのまま＝昔から登録してあった危険日はこちらに残っている。
  let DANGER_ALL = Array.isArray(window.ECS_DANGER_ALL_DATES) ? window.ECS_DANGER_ALL_DATES.slice() : [];

  function renderDangerAll() {
    DANGER_ALL.sort();
    const list = document.getElementById('dangerAllList');
    if (!list) return;
    // 過ぎた日は並べない（2026-11-16 小沼さん「過去の日程は消えていってほしい」）。
    // ⚠ 見せないだけ＝データは消さない（過去のカレンダーの印はそのまま残る）。番号 i は元の並びのまま使う。
    const past = DANGER_ALL.filter(isPastDay).length;
    const pastNote = past ? '<span class="muted" style="font-size:11.5px; margin-left:6px;">（過ぎた日 ' + past + '件は表示していません）</span>' : '';
    if (DANGER_ALL.length === past) {
      list.className = 'mtg-empty';
      list.innerHTML = 'まだ全拠点の危険日はありません。下の欄から追加してください。' + pastNote;
    } else {
      list.className = 'mtg-list';
      list.innerHTML = DANGER_ALL.map(function (d, i) {
        if (isPastDay(d)) return '';
        return '<span class="mtg-chip danger">' + setEsc(mdLabel(d)) +
               ' <b class="rm" onclick="removeDangerAllDate(' + i + ')">×</b></span>';
      }).join('') + pastNote;
    }
    renderBigEvents();   // ボタンの「追加済み」表示を更新
  }
  function addDangerAllDate() {
    const el = document.getElementById('dangerAllAddDate');
    const v = el.value;
    if (!v) { alert('日付を選んでください。'); return; }
    if (DANGER_ALL.indexOf(v) === -1) DANGER_ALL.push(v);
    el.value = '';
    renderDangerAll();
  }
  function removeDangerAllDate(i) {
    DANGER_ALL.splice(i, 1);
    renderDangerAll();
  }
  function saveDangerAllDates() {
    postSave('/settings/danger-dates', { dates: DANGER_ALL, scope: 'all' }).then(
      res => { if (Array.isArray(res.dates)) DANGER_ALL = res.dates; renderDangerAll(); flashSaved('dangerAllSaved'); },
      saveFailed
    );
  }

  // --- ①-3 スタッフ画面のリンク集（DBに保存＝全スタッフの画面に効く）---
  // 画面上の作業コピー。追加/並べ替え/削除→最後にまとめて保存する（他の設定と同じ流儀）。
  let STAFF_LINKS = Array.isArray(window.ECS_STAFF_LINKS) ? window.ECS_STAFF_LINKS.map(l => ({
    title: l.title || '', url: l.url || '', memo: l.memo || '',
  })) : [];

  // 入力欄の文字数上限。超えると保存が弾かれるので、そもそも入力できないようにする。
  const LK_MAX = window.ECS_STAFF_LINK_LIMITS || { title: 40, memo: 60, url: 500 };

  function escAttrS(s) {   // input の value に安全に入れるためのエスケープ
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/"/g, '&quot;')
      .replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/'/g, '&#39;');
  }

  function renderStaffLinks() {
    const box = document.getElementById('linkList');
    if (!box) return;
    if (!STAFF_LINKS.length) {
      box.className = 'lk-empty';
      box.textContent = 'まだ登録がありません。「＋ リンクを追加」から足してください。';
      return;
    }
    box.className = 'lk-list';
    box.innerHTML = STAFF_LINKS.map(function (l, i) {
      // URLが https:// で始まっていない行は赤枠にして、保存前に気づけるようにする。
      const badUrl = l.url !== '' && !/^https?:\/\//i.test(l.url);
      return '<div class="lk-row">' +
        '<div class="lk-ord">' +
          '<button onclick="moveStaffLink(' + i + ',-1)"' + (i === 0 ? ' disabled' : '') + ' title="上へ">▲</button>' +
          '<button onclick="moveStaffLink(' + i + ',1)"' + (i === STAFF_LINKS.length - 1 ? ' disabled' : '') + ' title="下へ">▼</button>' +
        '</div>' +
        '<div class="lk-fields">' +
          '<input type="text" maxlength="' + LK_MAX.title + '" placeholder="表示する名前（' + LK_MAX.title + '文字まで・例：スタッフNotion）" value="' + escAttrS(l.title) + '" oninput="editStaffLink(' + i + ',\'title\',this.value)">' +
          '<input type="url" maxlength="' + LK_MAX.url + '" class="' + (badUrl ? 'bad' : '') + '" placeholder="https://..." value="' + escAttrS(l.url) + '" oninput="editStaffLink(' + i + ',\'url\',this.value)">' +
          '<input type="text" maxlength="' + LK_MAX.memo + '" placeholder="ひとこと説明（任意・' + LK_MAX.memo + '文字まで）" value="' + escAttrS(l.memo) + '" oninput="editStaffLink(' + i + ',\'memo\',this.value)">' +
        '</div>' +
        '<button class="lk-rm" onclick="removeStaffLink(' + i + ')">削除</button>' +
      '</div>';
    }).join('');
  }
  function addStaffLink() {
    STAFF_LINKS.push({ title: '', url: '', memo: '' });
    renderStaffLinks();
  }
  // 入力中は再描画しない（カーソルが飛ぶため）。値だけ控えておく。
  function editStaffLink(i, key, val) {
    if (STAFF_LINKS[i]) STAFF_LINKS[i][key] = val;
  }
  function removeStaffLink(i) {
    if (!confirm('このリンクを削除します。よろしいですか？')) return;
    STAFF_LINKS.splice(i, 1);
    renderStaffLinks();
  }
  function moveStaffLink(i, dir) {
    const j = i + dir;
    if (j < 0 || j >= STAFF_LINKS.length) return;
    const tmp = STAFF_LINKS[i];
    STAFF_LINKS[i] = STAFF_LINKS[j];
    STAFF_LINKS[j] = tmp;
    renderStaffLinks();
  }
  function saveStaffLinks() {
    // NotionなどからURLを貼ると、前後に空白や改行が付いてくることがある。
    // 見た目では気づけないのに保存だけ弾かれる（サーバー側のURLチェックに落ちる）ので、
    // 送る前にここで取り除いてしまう。
    const trimmed = STAFF_LINKS.map(l => ({
      title: (l.title || '').trim(),
      url:   (l.url   || '').replace(/[\s　]+/g, '').trim(),   // 全角スペースも除去
      memo:  (l.memo  || '').trim(),
    }));

    // 名前もURLも空の行（追加しただけの行）は、そのまま捨てて保存する。
    const links = trimmed.filter(l => l.title !== '' || l.url !== '');

    const ng = links.find(l => l.title === '' || !/^https?:\/\//i.test(l.url));
    if (ng) {
      alert('名前と、https:// から始まるURLの両方を入れてください。（赤枠の行を確認してください）');
      STAFF_LINKS = links;
      renderStaffLinks();
      return;
    }

    // 長さオーバーはサーバーに弾かれる。どの行のどこが長いのかを、送る前に名指しで伝える。
    const tooLong = links.find(l => l.title.length > LK_MAX.title || l.memo.length > LK_MAX.memo || l.url.length > LK_MAX.url);
    if (tooLong) {
      const where = tooLong.title.length > LK_MAX.title ? '「表示する名前」（' + LK_MAX.title + '文字まで）'
                  : tooLong.memo.length  > LK_MAX.memo  ? '「ひとこと説明」（' + LK_MAX.memo + '文字まで）'
                  :                                       'URL（' + LK_MAX.url + '文字まで）';
      alert('「' + (tooLong.title || tooLong.url) + '」の行の ' + where + ' が長すぎます。短くしてから保存してください。');
      STAFF_LINKS = links;
      renderStaffLinks();
      return;
    }

    postSave('/settings/staff-links', { links: links }).then(
      res => { if (Array.isArray(res.links)) STAFF_LINKS = res.links; renderStaffLinks(); flashSaved('linkSaved'); },
      saveFailed
    );
  }

  // --- マスタ件数を DB の実データで表示（嘘の固定件数を置き換え）---
  function fillMasterCounts() {
    const mc = window.ECS_SETTINGS_COUNTS;
    if (!mc) return;
    const setText = (id, v) => { const el = document.getElementById(id); if (el && v != null && v !== '') el.textContent = v; };
    if (mc.offices)   { setText('mcOffice', mc.offices.count);   setText('mcOfficeEx', mc.offices.examples); }
    if (mc.contents)  { setText('mcContent', mc.contents.count); }
    if (mc.positions) { setText('mcPos', mc.positions.count);    setText('mcPosEx', mc.positions.examples); }
  }

  // 初期表示
  buildSetOffice();   // 拠点の切り替え（見出しの拠点名もここで入れる）
  renderMtg();
  renderDanger();
  renderDangerAll();
  renderStaffLinks();
  fillMasterCounts();
</script>
@endverbatim
@endpush
