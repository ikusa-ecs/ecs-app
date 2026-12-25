@extends('layouts.app')
@section('title', 'ピックアップ')
@section('h1', 'ピックアップ')
@php($active = 'pickup')

@push('head')
@verbatim
<style>
    /* ===== ピックアップ 専用スタイル ===== */

    /* 絞り込みバー */
    .pk-filter {
      display:flex; flex-wrap:wrap; gap:10px; align-items:center;
      background:#fff; border:1px solid #e6dccf; border-radius:10px;
      padding:12px 14px; margin-bottom:14px;
    }
    .pk-filter input[type=text], .pk-filter input[type=date], .pk-filter select {
      padding:7px 10px; border:1px solid #d8c8b6; border-radius:7px; font-size:13px; color:#3a2d20;
    }
    .pk-filter .f-label { font-size:12px; color:#a08a73; }
    .pk-filter .f-tilde { color:#a08a73; font-size:13px; }

    /* セクション見出し */
    .pk-section-h {
      font-size:14px; font-weight:700; color:#3a2d20; margin:0 0 10px;
      display:flex; align-items:center; gap:8px;
    }
    .pk-section-h .step {
      display:inline-flex; align-items:center; justify-content:center;
      width:22px; height:22px; border-radius:50%; background:var(--brand,#b5673a);
      color:#fff; font-size:13px; font-weight:700;
    }

    /* 案件を選ぶリスト */
    .pk-pick-list { background:#fff; border:1px solid #e6dccf; border-radius:12px; padding:6px 4px; }
    .pk-row {
      display:flex; align-items:flex-start; gap:10px; padding:9px 12px;
      border-bottom:1px solid #f0e8dd; cursor:pointer;
    }
    .pk-row:last-child { border-bottom:none; }
    .pk-row:hover { background:#faf6ef; }
    .pk-row.on { background:#f6f1e9; }
    .pk-row.pk-row-head { background:#faf4ec; font-size:12.5px; font-weight:700; color:#6e5b49; align-items:center; }
    .pk-row.pk-row-head:hover { background:#f4ede1; }
    .pk-row input[type=checkbox] { width:17px; height:17px; margin-top:2px; accent-color:var(--brand,#b5673a); cursor:pointer; }
    .pk-row-head input[type=checkbox] { margin-top:0; }
    .pk-row-body { flex:1; min-width:0; }
    .pk-row-line1 { display:flex; flex-wrap:wrap; align-items:baseline; gap:8px; }
    .pk-row-date { font-size:12.5px; color:#6e5b49; min-width:78px; font-weight:600; }
    .pk-row-name { font-size:14px; font-weight:600; color:#3a2d20; }
    .pk-row-client { font-size:12px; color:#a08a73; }
    .pk-row-prog { font-size:12.5px; color:#6e5b49; white-space:nowrap; margin-left:auto; }
    .pk-row-prog b { color:#3a2d20; }
    .pk-row-prog.short b { color:#c0392b; }
    .pk-row-line2 { font-size:12px; color:#8a7355; margin-top:3px; }
    .pk-row-line2 span { margin-right:14px; white-space:nowrap; }
    .pk-row-parent { font-size:12px; color:#9c7a52; margin-top:3px; }

    .pk-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:12px 0 4px; }
    .pk-selcount { font-size:13px; color:#6e5b49; }
    .pk-selcount b { color: var(--brand-ink); font-size:15px; }

    /* バッジ類 */
    .e-badge { display:inline-block; font-size:11px; padding:2px 8px; border-radius:20px; font-weight:600; }
    .dt-badge { background:#f0e6d8; color:#8a6a45; border:1px solid #e0cdb4; }
    .dt-badge.yobi { background:#e7eef0; color:#3d6b7a; border-color:#c9dde2; }
    .dt-badge.reha { background:#efe7da; color:#8a7355; border-color:#ddccb3; }
    .dt-badge.setup{ background:#f6e0d6; color:#b5673a; border-color:#ecc7b3; }
    .day-badge { background:#ece0f0; color:#7a4d8f; border:1px solid #ddc8e6; }

    /* サマリー */
    .pk-summary { display:flex; flex-wrap:wrap; gap:12px; margin:18px 0; }
    .sum-card { background:#fff; border:1px solid #e6dccf; border-radius:10px; padding:12px 18px; min-width:150px; }
    .sum-card .num { font-size:24px; font-weight:700; color:#3a2d20; }
    .sum-card .num.warn { color:#c0392b; }
    .sum-card .lbl { font-size:12px; color:#a08a73; margin-top:2px; }

    /* 選んだ案件カード（横並び・折り返し） */
    #picked { display:grid; grid-template-columns:repeat(auto-fill, minmax(330px, 1fr)); gap:16px; align-items:start; }
    .pk-case { background:#fff; border:1px solid #e6dccf; border-radius:12px; padding:14px 16px; }
    .pk-case-head { display:flex; flex-wrap:wrap; align-items:baseline; gap:10px; margin-bottom:4px; }
    .pk-case-date { font-size:13px; color:#6e5b49; font-weight:700; min-width:78px; }
    .pk-case-name { font-size:16px; font-weight:700; color:#3a2d20; }
    .pk-case-client { font-size:12.5px; color:#a08a73; }
    .pk-case-parent { font-size:12.5px; color:#9c7a52; margin:2px 0 0; }
    .pk-case-meta { font-size:12.5px; color:#6e5b49; margin:8px 0 12px; }
    .pk-case-meta span { margin-right:16px; white-space:nowrap; display:inline-block; }
    .pk-case-meta b { color:#3a2d20; }

    .pk-block-h { font-size:12.5px; font-weight:700; color:#6e5b49; margin:12px 0 6px; }
    .pk-block-h .cnt { color:#a08a73; font-weight:500; }
    .pk-block-h .cnt.short { color:#c0392b; }

    /* メンバー行（横一列・区分なし） */
    .pk-mem {
      display:flex; align-items:center; gap:10px;
      padding:5px 8px; border-bottom:1px solid #f4ede3; font-size:13px;
    }
    .pk-mem:last-child { border-bottom:none; }
    .pk-mem .m-name { font-weight:600; color:#3a2d20; min-width:78px; }
    .pk-mem .e-pos { display:inline-block; font-size:11px; padding:1px 7px; border-radius:6px; background:#eee3d4; color:#6e5b49; }
    .pk-mem .e-pos.key { background:#d9e3ef; color:#3d5a8a; }
    .pk-mem .m-spacer { flex:1; }
    /* 複数の案件（複数日など）に入っている人＝色つき。1案件だけの人は白のまま */
    /* 選んだ案件のうち2件以上にエントリーしている人（2026-12-10 小沼さん）。
       希望者のまま＝青／メンバーに入れた＝緑。色の変数は黒テーマでも値がある（style.css）。 */
    .pk-mem.multi-entry { background:var(--info-soft); }
    .pk-mem.multi-entry .multi-flag { color:var(--info-ink); }
    .pk-mem.multi-done { background:var(--ok-soft); }
    .pk-mem.multi-done .multi-flag { color:var(--ok-ink); }
    .pk-mem .multi-flag { font-size:10.5px; font-weight:700; margin-left:6px; white-space:nowrap; }
    /* 本人がエントリーのときに書いた一言。行の下に折り返して出す（2026-08-28 baba指摘）。 */
    .pk-mem.has-note { flex-wrap:wrap; }
    .pk-mem .pk-entnote { flex-basis:100%; font-size:11px; color:#6b5544; margin-top:2px; line-height:1.5; overflow-wrap:anywhere; }

    /* 稼働バッジ（日別ボードと統一） */
    .cstat { font-size:10px; font-weight:700; padding:1px 7px; border-radius:999px; white-space:nowrap; }
    .cstat.cal1 { background:#e3edf7; color:#2c6ca0; }   /* 終日〇 */
    .cstat.only { background:#ece3d4; color:#7a6a58; }   /* この案件のみ */
    .cstat.done { background:#dcebdc; color:#15803d; border:1px solid #cfe0cf; } /* アサイン済み */

    /* ＋追加 / ×外す ボタン */
    .pk-btn {
      font-size:11.5px; font-weight:600; border:1px solid #d8c8b6; background:#fff;
      color:#6e5b49; border-radius:6px; padding:2px 9px; cursor:pointer; white-space:nowrap;
    }
    .pk-btn:hover { background:#f6f1e9; }
    .pk-btn.add { color:#3d7a45; border-color:#bcd9bc; }
    .pk-btn.add:hover { background:#eef6ee; }
    .pk-btn.remove { color:#a85a4a; border-color:#e0c3bb; }
    .pk-btn.remove:hover { background:#fbeeea; }

    .empty-note { color:#a08a73; padding:30px; text-align:center; font-size:13px; }

    /* メンバー行を編集できるように（役割・担当メモ・巡回を横並び／折り返し可） */
    .pk-mem.pk-mem-edit { flex-wrap:wrap; }
    .pk-mem-role, .pk-mem-role2, .pk-mem-note, .pk-mem-patrol, .pk-mem-remark {
      border:1px solid #d8c8b6; border-radius:6px; padding:2px 6px; font-size:12px; color:#3a2d20; background:#fff;
    }
    .pk-mem-role { min-width:74px; }
    .pk-mem-role2 { min-width:74px; color:#6d28d9; }
    .pk-mem-note { width:100px; }
    .pk-mem-patrol { width:54px; }
    .pk-mem-remark { width:130px; }

    /* 案件の備考の見た目は共通部品（partials/project_note）に移した＝ここには置かない。 */
    /* 案件名のリンク（押すと案件の詳細・編集へ） */
    .pk-case-name a { color:inherit; text-decoration:none; }
    .pk-case-name a:hover { text-decoration:underline; }

    /* 保存ボタン行（この案件をDBへ保存） */
    .pk-save-row {
      display:flex; align-items:center; gap:10px; flex-wrap:wrap;
      margin-top:12px; padding-top:10px; border-top:1px dashed #ece1d2;
    }
    .pk-save-msg { font-size:12px; }
    .pk-save-msg.ok  { color:#2f8a3d; }
    .pk-save-msg.err { color:#c0392b; }

    /* =========================================================================
       黒ベース（ダークモード）用の色の上書き。
       この画面は白い面・茶色の文字を直に書いているので、黒地だと読めない。
       共通の変数（--panel / --ink / --muted / --line）に読み替えるだけ。形は変えない。
       ========================================================================= */
    /* 絞り込みバー */
    html[data-theme="dark"] .pk-filter { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .pk-filter input[type=text],
    html[data-theme="dark"] .pk-filter input[type=date],
    html[data-theme="dark"] .pk-filter select { background:var(--surface-2); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .pk-filter .f-label,
    html[data-theme="dark"] .pk-filter .f-tilde { color:var(--muted); }

    /* 見出し・案件を選ぶリスト */
    html[data-theme="dark"] .pk-section-h { color:var(--ink); }
    html[data-theme="dark"] .pk-pick-list { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .pk-row { border-bottom-color:var(--line); }
    html[data-theme="dark"] .pk-row:hover { background:var(--surface-3); }
    html[data-theme="dark"] .pk-row.on { background:var(--surface-hover); }
    html[data-theme="dark"] .pk-row.pk-row-head { background:var(--surface-2); color:var(--muted); }
    html[data-theme="dark"] .pk-row.pk-row-head:hover { background:var(--surface-3); }
    html[data-theme="dark"] .pk-row-date,
    html[data-theme="dark"] .pk-row-prog,
    html[data-theme="dark"] .pk-row-client,
    html[data-theme="dark"] .pk-row-line2,
    html[data-theme="dark"] .pk-row-parent,
    html[data-theme="dark"] .pk-selcount { color:var(--muted); }
    html[data-theme="dark"] .pk-row-name,
    html[data-theme="dark"] .pk-row-prog b { color:var(--ink); }
    html[data-theme="dark"] .pk-row-prog.short b { color:var(--danger-ink); }

    /* バッジ（意味の色は残したまま、暗い面＋明るい文字にする） */
    html[data-theme="dark"] .dt-badge { background:var(--warn-soft); color:var(--warn-ink); border-color:var(--warn-line); }
    html[data-theme="dark"] .dt-badge.yobi { background:var(--info-soft); color:var(--info-ink); border-color:#2b4b66; }
    html[data-theme="dark"] .dt-badge.reha { background:var(--surface-3); color:var(--chip-ink); border-color:var(--field-line); }
    html[data-theme="dark"] .dt-badge.setup { background:#3a2a16; color:#ff9a3c; border-color:var(--warn-line); }
    html[data-theme="dark"] .day-badge { background:var(--accent2-soft); color:#b8a6f5; border-color:#3d3560; }

    /* サマリー・案件カード */
    html[data-theme="dark"] .sum-card { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .sum-card .num { color:var(--ink); }
    html[data-theme="dark"] .sum-card .num.warn { color:var(--danger-ink); }
    html[data-theme="dark"] .sum-card .lbl { color:var(--muted); }
    html[data-theme="dark"] .pk-case { background:var(--panel); border-color:var(--line); }
    html[data-theme="dark"] .pk-case-date,
    html[data-theme="dark"] .pk-case-client,
    html[data-theme="dark"] .pk-case-parent,
    html[data-theme="dark"] .pk-case-meta { color:var(--muted); }
    html[data-theme="dark"] .pk-case-name,
    html[data-theme="dark"] .pk-case-meta b { color:var(--ink); }
    html[data-theme="dark"] .pk-block-h { color:var(--ink); }
    html[data-theme="dark"] .pk-block-h .cnt { color:var(--muted); }
    html[data-theme="dark"] .pk-block-h .cnt.short { color:var(--danger-ink); }

    /* メンバー行 */
    html[data-theme="dark"] .pk-mem { border-bottom-color:var(--line); }
    html[data-theme="dark"] .pk-mem .m-name { color:var(--ink); }
    html[data-theme="dark"] .pk-mem .e-pos { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .pk-mem .e-pos.key { background:var(--info-soft); color:var(--info-ink); }
    html[data-theme="dark"] .pk-mem .pk-entnote { color:var(--muted); }

    /* 稼働バッジ */
    html[data-theme="dark"] .cstat.cal1 { background:var(--info-soft); color:var(--info-ink); }
    html[data-theme="dark"] .cstat.only { background:var(--chip-bg); color:var(--chip-ink); }
    html[data-theme="dark"] .cstat.done { background:var(--ok-soft); color:var(--ok-ink); border-color:var(--ok-line); }

    /* ＋追加 / ×外す ボタン */
    html[data-theme="dark"] .pk-btn { background:var(--surface-3); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .pk-btn:hover { background:var(--surface-hover); }
    html[data-theme="dark"] .pk-btn.add { color:var(--ok-ink); border-color:var(--ok-line); }
    html[data-theme="dark"] .pk-btn.add:hover { background:var(--ok-soft); }
    html[data-theme="dark"] .pk-btn.remove { color:var(--danger-ink); border-color:var(--danger-line); }
    html[data-theme="dark"] .pk-btn.remove:hover { background:var(--danger-soft); }
    html[data-theme="dark"] .empty-note { color:var(--muted); }

    /* メンバー行の入力欄 */
    html[data-theme="dark"] .pk-mem-role,
    html[data-theme="dark"] .pk-mem-role2,
    html[data-theme="dark"] .pk-mem-note,
    html[data-theme="dark"] .pk-mem-patrol,
    html[data-theme="dark"] .pk-mem-remark { background:var(--surface-2); color:var(--ink); border-color:var(--field-line); }
    html[data-theme="dark"] .pk-mem-role2 { color:#b8a6f5; }

    /* 保存ボタン行 */
    html[data-theme="dark"] .pk-save-row { border-top-color:var(--line); }
    html[data-theme="dark"] .pk-save-msg.ok { color:var(--ok-ink); }
    html[data-theme="dark"] .pk-save-msg.err { color:var(--danger-ink); }

    /* HTMLに直接書かれた色（style="..."）は、ふつうのCSSでは上書きできないので
       「その色を含むもの」を名指しして !important で読み替える。
       黒のときだけに効かせるので、いまの明るい画面の見た目は変わらない。 */
    html[data-theme="dark"] [style*="#fbf6ef"] { background:var(--warn-soft) !important; color:var(--warn-ink) !important; }  /* 拠点の絞り込み注記 */
    html[data-theme="dark"] [style*="#fbf1da"] { background:var(--warn-soft) !important; color:var(--warn-ink) !important; }  /* 凡例の「色つき」の見本 */
</style>
@endverbatim
@endpush

@section('content')
      {{-- 案件の備考（表示＋その場編集）の共通部品 --}}
      @include('partials.project_note')
      {{-- 拠点の切替（管理者以上だけ表示。一般社員は自拠点固定＝スイッチは出ない） --}}
      @include('partials.office_switch')
      @if ($officeScope)
        <p class="mock-note" style="background:#fbf6ef;">
          <b>{{ $officeScope }}</b>の案件だけを表示しています（{{ $officeScope }}に共有された他拠点の案件も含みます）。
        </p>
      @endif
@verbatim
      <div class="mock-note">
        案件・人数・メンバー・希望者は、登録済みのデータ（DB）を表示しています。<br>
        案件を選んで、メンバーと希望者をまとめて確認・編集できます。直したら各案件の「この案件を保存」で保存されます。
      </div>

      <!-- ① 案件を選ぶ -->
      <div class="pk-section-h"><span class="step">1</span> 案件を選ぶ</div>

      <div class="pk-filter">
        <span class="f-label">絞り込み：</span>
        <input type="text" id="fKeyword" placeholder="案件名・会社名で検索" oninput="renderList()">
        <select id="fFormat" onchange="renderList()">
          <option value="">実施形態：すべて</option>
          <option value="real">リアル</option>
          <option value="long">リアルロング</option>
          <option value="online">オンライン・他拠点</option>
        </select>
        <select id="fDayType" onchange="renderList()">
          <option value="">日程種別：すべて</option>
          <option value="本番">本番</option>
          <option value="予備日">予備日</option>
          <option value="リハ">リハ</option>
          <option value="前日設営">前日設営</option>
        </select>
        <span class="f-label">日付：</span>
        <input type="date" id="fFrom" onchange="renderList()" title="開始日">
        <span class="f-tilde">〜</span>
        <input type="date" id="fTo" onchange="renderList()" title="終了日">
      </div>

      <div class="pk-pick-list" id="pickList"></div>

      <div class="pk-actions">
        <span class="pk-selcount">選択中：<b id="selCount">0</b> 件</span>
        <button class="btn ghost sm" onclick="selectRelated()">関連（本番＋予備日＋リハ）もまとめて選ぶ</button>
        <button class="btn ghost sm" onclick="clearSel()">選択をクリア</button>
      </div>

      <!-- ② 選んだ案件の中身 -->
      <div class="pk-section-h" style="margin-top:22px;"><span class="step">2</span> 選んだ案件の中身（まとめて表示・編集）</div>

      <div class="pk-summary" id="summary"></div>
      <div id="dupAlert"></div>
      <div id="picked"></div>

      <p class="muted" style="font-size:11.5px; margin:14px 0 0;">
        ※ メンバー＝アサイン済みの人／希望者＝「エントリーする」を押した人です。<br>
        ※ <span class="cstat cal1">終日〇</span>＝その日は終日 稼働可（どの案件にも入れる）／<span class="cstat only">この案件のみ</span>＝この案件にだけ希望。<br>
        ※ <b>＋追加</b>でメンバーに入れる・<b>×外す</b>で外せます。役割・担当メモ・巡回数もその場で直せます。<br>
        ※ 直したら各案件の <b>「この案件を保存」</b> を押すとDBに保存されます（いま画面にいるメンバーで上書き＝外した人は消えます）。<br>
        ※ <b style="background:#fbf1da; padding:1px 7px; border-radius:4px;">色つき</b>＝選んだ案件のうち<b>複数（複数日など）に入っている人</b>。同じ人を継続してアサインしたいときの目印です（白＝その案件だけの人）。
      </p>
@endverbatim
@endsection

@push('scripts')
<!-- 共通の案件データ（全画面で同じものを読む） -->
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
<!-- 名前プールは DB（people のスタッフ）から渡す。NAME_POOL の単一ソース。 -->
<script>window.ECS_STAFF_POOL = @json($staffPool);</script>
<!-- DBの案件＋候補者（応募＋当日稼働可）＋現メンバー。空のときは見本cases.jsにフォールバック。 -->
<script>window.ECS_PICKUP_CASES = @json($pickupCases ?? []);</script>
<!-- DBに案件があるか（拠点で絞って0件になっても見本データに戻さないための旗）。 -->
<script>window.ECS_USINGDB = @json($usingDb ?? null);</script>
<!-- DB保存に必要な橋渡し（CSRF・保存先URL・役割/担当メモの選択肢）。
     ⚠ ここは「そのまま出す区間」の外で渡すこと。中で渡すと処理されず、文字のままJSに出て壊れる。
     ⚠⚠ この注意書きに Blade の命令の名前を、記号つきで書いてはいけない。
        コメントの中でも命令として読まれてしまう。
        2026-08-31 まで、ここに区間を始める命令の名前が書いてあったせいで、
        この下の値がどれも処理されずに出ていた＝この画面の保存が動かない状態だった。 -->
<script>
  window.ECS_CSRF = '{{ csrf_token() }}';
  window.ECS_PICKUP_SAVE = '/pickup/save';
  window.ECS_ROLE_OPTIONS = @json($roleOptions ?? []);
  window.ECS_NOTE_OPTIONS = @json($noteOptions ?? []);
</script>
@verbatim
<script>
  // ===== 仮データ生成（entries.html / assign.html と同じ作り） =====
  // 名前プールは DB（window.ECS_STAFF_POOL）を優先。空のときだけ下のベタ書きを使う（保険）。
  const NAME_POOL = (window.ECS_STAFF_POOL && window.ECS_STAFF_POOL.length) ? window.ECS_STAFF_POOL : [
    '高橋 由依','伊藤 健','渡辺 さくら','鈴木 美咲','山田 涼','松本 美優','井上 大輝','木村 拓海',
    '林 美月','清水 陽','森 結菜','佐藤 健太','池田 莉子','橋本 颯','石川 葵','近藤 樹',
    '山本 翔太','中村 彩','小林 蓮','加藤 結衣','吉田 大和','斎藤 楓','岡田 悠','前田 凛',
    '藤田 海','後藤 蓮','長谷川 葵','村上 陽菜','遠藤 樹','坂本 美羽','青木 駿','西村 杏',
    '福田 翼','太田 七海','三浦 一','藤井 結','金子 蒼','中島 心','原田 楓','和田 凪'
  ];
  const POS_PATTERN = ['D','MC','OP','FC','FC','FC','受付','CK','軍師・サポーター','FC','受付','FC','CK','FC','受付','FC','FC','FC','受付','CK'];
  const KEY_POS = ['D','OP','MC','軍師・サポーター'];   // 経験者向け（青タグ）
  const DOW = ['日','月','火','水','木','金','土'];

  function seedOf(id){ let s = 0; for (const ch of id) s += ch.charCodeAt(0); return s; }

  // その案件の候補者。DBの実データ（c.entrants）があればそれを使う。見本のときだけ下で合成。
  function entrantsOf(c){
    if (Array.isArray(c.entrants)) return c.entrants;
    const seed  = seedOf(c.id);
    const total = c.need + 4;
    const arr = [];
    for (let i = 0; i < total; i++){
      arr.push({
        no:   i + 1,
        name: NAME_POOL[(seed + i) % NAME_POOL.length],
        pos:  POS_PATTERN[i] || 'FC',
        cal:  ((seed + i) % 3 === 0)   // 終日〇 / この案件のみ
      });
    }
    return arr;
  }

  // 日付
  function caseDate(off){ return window.ECS_caseDate(off); }
  function dateLabel(off){ const d = caseDate(off); return (d.getMonth()+1) + '/' + d.getDate() + '（' + DOW[d.getDay()] + '）'; }

  function dtClass(dt){
    if (dt === '予備日') return 'yobi';
    if (dt === 'リハ') return 'reha';
    if (dt === '前日設営') return 'setup';
    return '';
  }

  // ID→案件（本番日の参照などに使う。アーカイブ含む全件から探す）
  // DBの案件リスト（ECS_PICKUP_CASES）があればそれを使い、空なら見本cases.jsにフォールバック。
  // ※ 旗（ECS_USINGDB）が立っていれば、DBの結果が0件でも見本には戻さない（拠点で絞った0件をそのまま見せる）。
  const USING_DB = (window.ECS_USINGDB !== undefined && window.ECS_USINGDB !== null)
    ? !!window.ECS_USINGDB
    : !!(window.ECS_PICKUP_CASES && window.ECS_PICKUP_CASES.length);
  const ALL = USING_DB ? (window.ECS_PICKUP_CASES || []) : (window.ECS_CASES || []);
  function getCase(id){ return ALL.find(c => c.id === id) || null; }

  // 備考をこの画面で直したときは、持っているデータにも書き戻す（再描画で古い備考に戻らないように）。
  window.ecsNoteApplied = function (id, note) {
    const c = getCase(id);
    if (c) c.note = note;
  };

  // 子案件（前日設営・リハ・予備日）の「本番はいつか」
  // ※複数日（連続日程の本番）は下の seriesBadge で「◯日目/全◯日」を表示する
  function parentInfo(c){
    if (!c.parentId) return '';
    if (c.dayType === '本番') return '';   // 複数日は seriesBadge に任せる
    const p = getCase(c.parentId);
    if (!p) return '';
    return '↳ 本番：' + dateLabel(p.off) + '（' + (p.content || p.name) + '）';
  }

  // 複数日（連続日程）案件：同じグループ(root)で dayType=本番 の日を並べ、何日目かを返す
  function rootOf(c){ return c.parentId || c.id; }
  function seriesInfo(c){
    if (c.dayType !== '本番') return null;
    const root = rootOf(c);
    const sibs = CASES.filter(x => x.dayType === '本番' && rootOf(x) === root).sort((a,b) => a.off - b.off);
    if (sibs.length <= 1) return null;   // 単発（1日だけ）はバッジ無し
    const idx = sibs.findIndex(x => x.id === c.id);
    return { idx: idx + 1, total: sibs.length };
  }
  function seriesBadge(c){
    const s = seriesInfo(c);
    return s ? `<span class="e-badge day-badge">${s.idx}日目/全${s.total}日</span>` : '';
  }

  // ピックアップ対象＝過去（アーカイブ）と下書きを除いた案件、開催日の早い順
  const CASES = ALL.filter(c => !c.archived && !c.draft).slice().sort((a,b) => a.off - b.off);

  // ===== アサイン状態（DB保存できる本物） =====
  // rosters[caseId] = その案件のメンバー配列。1人＝{ id, name, roleCode, note, patrol, status }。
  //   id＝staff_id なので、名前ではなく id を基準に追加/解除・保存する（同姓同名でも安全なため）。
  const rosters = {};

  // 候補者(entrants)・メンバー(members)の識別子。DBはid、見本はidが無いので名前で代用。
  function entId(x){ return String(x.id != null ? x.id : x.name); }

  function ensureRoster(c){
    if (!rosters[c.id]){
      if (Array.isArray(c.members)){
        // DBの案件＝現メンバー（役割・担当メモ・巡回・状態つき）をそのまま初期値に。
        rosters[c.id] = c.members.map(m => ({
          id: entId(m), name: m.name,
          roleCode: m.roleCode || '', roleCode2: m.roleCode2 || '', note: m.note || '',
          patrol: (m.patrol != null ? m.patrol : null),
          remark: m.remark || '',
          status: m.status || '仮',
        }));
      } else {
        // 見本（c.membersが無い）＝先頭 filled 名を仮メンバー化（保存対象外の飾り）。
        rosters[c.id] = entrantsOf(c).slice(0, c.filled).map(e => ({
          id: entId(e), name: e.name,
          roleCode: e.roleCode || e.pos || '', roleCode2: '', note: '',
          patrol: null, remark: '', status: '仮',
        }));
      }
    }
    return rosters[c.id];
  }
  function memberCount(c){ return ensureRoster(c).length; }
  function isMemberId(c, id){ return ensureRoster(c).some(m => m.id === String(id)); }
  function findMem(caseId, id){
    const c = getCase(caseId); if (!c) return null;
    return ensureRoster(c).find(m => m.id === String(id)) || null;
  }

  // 候補⇄メンバーの切替（id基準）。追加時の役割は空（自動で決めない・2026-12-25 FBシート No.36）、担当メモ空・巡回なし・仮。
  function toggleMember(caseId, id){
    const c = getCase(caseId); if (!c) return;
    const r = ensureRoster(c);
    const key = String(id);
    const i = r.findIndex(m => m.id === key);
    if (i >= 0){
      r.splice(i, 1);
    } else {
      const e = entrantsOf(c).find(x => entId(x) === key);
      r.push({
        id: key,
        name: e ? e.name : key,
        roleCode: '',
        roleCode2: '', note: '', patrol: null, remark: '', status: '仮',
      });
    }
    renderList();
    renderPicked();
  }

  // メンバー行の編集をrosterに反映（再描画しない＝入力中のフォーカスを保つため）。
  function setMemRole(caseId, id, val){ const m = findMem(caseId, id); if (m) m.roleCode = val; }
  function setMemRole2(caseId, id, val){ const m = findMem(caseId, id); if (m) m.roleCode2 = val; }
  function setMemNote(caseId, id, val){ const m = findMem(caseId, id); if (m) m.note = val; }
  function setMemRemark(caseId, id, val){ const m = findMem(caseId, id); if (m) m.remark = val; }
  function setMemPatrol(caseId, id, val){
    const m = findMem(caseId, id); if (!m) return;
    const n = parseInt(val, 10);
    m.patrol = (Number.isInteger(n) && n >= 0) ? n : null;
  }

  // HTML/属性エスケープ（担当メモ等に記号が入っても崩れないように）
  function esc(s){ return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
  function escAttr(s){ return esc(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }

  // 派遣依頼の行（2026-09-16 baba要望「派遣で入力したら派遣会社と今の状況を出してほしい」）。
  // ⚠ 派遣の方は名簿（people）に入らない＝メンバー（assignments）には絶対に出てこない。
  //   ここに出さないと「派遣で埋めたのに、まだ足りないように見える」。
  // ⚠ 文字（説明・状況）はサーバーで作ったものをそのまま使う＝正本は App\Support\DispatchRows。
  //   見た目は public/ecs/style.css の .ecs-dsp-*（派遣を出す4画面で同じ）。
  // ⚠ ここは見るだけ。直す・消すのは「派遣一覧」から（押し間違いで記録が消えないように）。
  function dispatchHtml(c){
    const list = (c.dispatches || []);
    if (!list.length) return '';
    return '<div class="ecs-dsp">' + list.map(function (d) {
      return '<div class="ecs-dsp-row ' + (d.cancelled ? 'off' : '') + '" title="' + escAttr(d.tip || '') + '">'
        + '<span class="ecs-dsp-mark">派</span>'
        + '<span class="ecs-dsp-agency">' + esc(window.ecsSama(d.agency)) + '</span>'
        + '<span class="ecs-dsp-count">派遣 ' + esc(d.count) + '名</span>'
        + (d.role ? '<span class="ecs-dsp-role">' + esc(d.role) + '</span>' : '')
        + '<span class="ecs-dsp-st ' + esc(d.cls || 'asked') + '">' + esc(d.status) + '</span>'
        + '</div>';
    }).join('') + '</div>';
  }

  // 役割セレクト（window.ECS_ROLE_OPTIONS からoption生成・初期選択=roleCode）
  function roleSelectHtml(caseId, m){
    const opts = Object.entries(window.ECS_ROLE_OPTIONS || {}).map(([code, label]) =>
      `<option value="${escAttr(code)}" ${code === m.roleCode ? 'selected' : ''}>${esc(label)}</option>`).join('');
    return `<select class="pk-mem-role" onchange="setMemRole('${escAttr(caseId)}','${escAttr(m.id)}',this.value)">`
      + `<option value="">役割</option>${opts}</select>`;
  }
  // 兼任（サブ役割）セレクト＝1人で2役こなす場合に選ぶ。
  function role2SelectHtml(caseId, m){
    const opts = Object.entries(window.ECS_ROLE_OPTIONS || {}).map(([code, label]) =>
      `<option value="${escAttr(code)}" ${code === m.roleCode2 ? 'selected' : ''}>兼${esc(label)}</option>`).join('');
    return `<select class="pk-mem-role2" title="兼任（サブ役割）" onchange="setMemRole2('${escAttr(caseId)}','${escAttr(m.id)}',this.value)">`
      + `<option value="">＋兼任なし</option>${opts}</select>`;
  }

  // 選択状態
  const selected = new Set();

  // ===== ① 案件を選ぶリスト =====
  // off → 'yyyy-mm-dd'（日付絞り込みの比較用）
  function isoOf(off){
    const d = caseDate(off);
    return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
  }

  function filteredList(){
    const kw = window.ecsNoSama((document.getElementById('fKeyword').value || '').trim());
    const ff = document.getElementById('fFormat').value;
    const fd = document.getElementById('fDayType').value;
    const from = document.getElementById('fFrom').value;
    const to   = document.getElementById('fTo').value;
    return CASES.filter(c => {
      if (kw && !((c.name||'').includes(kw) || (c.client||'').includes(kw))) return false;
      if (ff && c.fmt !== ff) return false;
      if (fd && c.dayType !== fd) return false;
      if (from || to){
        const ds = isoOf(c.off);
        if (from && ds < from) return false;
        if (to   && ds > to)   return false;
      }
      return true;
    });
  }

  function renderList(){
    const list = filteredList();
    const box  = document.getElementById('pickList');
    if (!list.length){ box.innerHTML = '<div class="empty-note">条件に合う案件がありません。</div>'; updateSel(); return; }
    const allOn = list.every(c => selected.has(c.id));
    const headRow = `
      <label class="pk-row pk-row-head">
        <input type="checkbox" ${allOn ? 'checked' : ''} onchange="toggleAll(this.checked)">
        <span class="pk-row-body">表示中をすべて選択 / 外す（${list.length}件）</span>
      </label>`;
    box.innerHTML = headRow + list.map(c => {
      const on     = selected.has(c.id);
      const filled = memberCount(c);
      const short  = filled < c.need;
      const dt     = c.dayType && c.dayType !== '本番'
        ? `<span class="e-badge dt-badge ${dtClass(c.dayType)}">${esc(c.dayType)}</span>` : '';
      const parent = parentInfo(c);
      const guests = (c.guests && c.guests !== '—') ? `<span>参加者 ${esc(c.guests)}名</span>` : '';
      const teams  = (c.teams  && c.teams  !== '—') ? `<span>${esc(c.teams)}チーム</span>` : '';
      return `
        <label class="pk-row ${on ? 'on' : ''}">
          <input type="checkbox" ${on ? 'checked' : ''} onchange="toggle('${c.id}')">
          <span class="pk-row-body">
            <span class="pk-row-line1">
              <span class="pk-row-date">${dateLabel(c.off)}</span>
              <span class="pk-row-name">${esc(c.content || c.name)}</span>
              <span class="pk-row-client">${esc(window.ecsSama(c.client || ''))}</span>
              ${dt}${seriesBadge(c)}
              <span class="pk-row-prog ${short ? 'short' : ''}">アサイン <b>${filled}</b>/${c.need}</span>
            </span>
            ${parent ? `<span class="pk-row-parent">${esc(parent)}</span>` : ''}
            <span class="pk-row-line2">
              <span>⏱ ${esc(c.meet || '—')}〜${esc(c.leave || '—')}</span>
              ${guests}${teams}
              <span>📍 ${esc(c.place || '—')}</span>
            </span>
          </span>
        </label>`;
    }).join('');
    updateSel();
  }

  function toggle(id){
    if (selected.has(id)) selected.delete(id); else selected.add(id);
    renderList();
    renderPicked();
  }

  function clearSel(){
    selected.clear();
    renderList();
    renderPicked();
  }

  // 表示中（絞り込み後）の案件をまとめてON/OFF
  function toggleAll(on){
    filteredList().forEach(c => { if (on) selected.add(c.id); else selected.delete(c.id); });
    renderList();
    renderPicked();
  }

  // 関連（本番＋予備日＋リハ＋前日設営）をまとめて選ぶ
  function selectRelated(){
    if (!selected.size){ alert('先に案件を1つ以上選んでください。'); return; }
    const roots = new Set();
    CASES.forEach(c => { if (selected.has(c.id)) roots.add(rootOf(c)); });
    CASES.forEach(c => { if (roots.has(rootOf(c))) selected.add(c.id); });
    renderList();
    renderPicked();
  }

  function updateSel(){ document.getElementById('selCount').textContent = selected.size; }

  // ===== ② 選んだ案件の中身 =====
  function selectedCases(){
    return CASES.filter(c => selected.has(c.id)).sort((a,b) => a.off - b.off);
  }

  // 選んだ案件のうち「2件以上にエントリーしている人」（2026-12-10 小沼さん）。人のID → エントリー件数。
  // アサインのかぶりではなく、エントリーで数える。エントリーせずに入れたメンバー（applied=false）は数えない。
  // ※見本（applied が無い）はエントリー扱い。色＝希望者のまま青／メンバーに入れたら緑。
  function entryMap(){
    const cnt = {};
    selectedCases().forEach(c => {
      entrantsOf(c).forEach(e => {
        if (e.applied === false) return;
        const k = entId(e);
        cnt[k] = (cnt[k] || 0) + 1;
      });
    });
    const rep = {};
    Object.keys(cnt).forEach(k => { if (cnt[k] >= 2) rep[k] = cnt[k]; });
    return rep;
  }

  function renderPicked(){
    const sel = selectedCases();
    const sumBox = document.getElementById('summary');
    const dupBox = document.getElementById('dupAlert');
    const box    = document.getElementById('picked');
    updateSel();

    if (!sel.length){
      sumBox.innerHTML = '';
      dupBox.innerHTML = '';
      box.innerHTML = '<div class="empty-note">上のリストから案件を選ぶと、ここにメンバーと希望者が並びます。</div>';
      return;
    }

    // 集計
    let memTotal = 0, wishTotal = 0;
    sel.forEach(c => {
      const total = entrantsOf(c).length;
      const mem   = memberCount(c);
      memTotal  += mem;
      wishTotal += (total - mem);
    });
    const rep = entryMap();
    const repNames = Object.keys(rep);

    sumBox.innerHTML = `
      <div class="sum-card"><div class="num">${sel.length}</div><div class="lbl">選択中の案件</div></div>
      <div class="sum-card"><div class="num">${memTotal}</div><div class="lbl">メンバー（アサイン済み・延べ）</div></div>
      <div class="sum-card"><div class="num">${wishTotal}</div><div class="lbl">希望者（未割当・延べ）</div></div>
      <div class="sum-card"><div class="num">${repNames.length}</div><div class="lbl">複数の案件にエントリーしている人</div></div>`;

    dupBox.innerHTML = '';

    // 担当メモ入力の候補（datalist）。全カード共通で1つあれば足りる。
    const noteDatalist = `<datalist id="pk-note-list">`
      + (window.ECS_NOTE_OPTIONS || []).map(o => `<option value="${escAttr(o)}">`).join('')
      + `</datalist>`;

    // 案件カード
    box.innerHTML = noteDatalist + sel.map(c => {
      const ents   = entrantsOf(c);
      const roster = ensureRoster(c);
      // メンバー＝rosterそのもの（役割/担当メモ/巡回を保持）。希望者＝rosterに居ない候補。
      const memberIds = new Set(roster.map(m => m.id));
      const wishers = ents.filter(e => !memberIds.has(entId(e)));
      const dt = c.dayType && c.dayType !== '本番'
        ? `<span class="e-badge dt-badge ${dtClass(c.dayType)}">${esc(c.dayType)}</span>` : '';
      const parent = parentInfo(c);
      const short  = roster.length < c.need;

      // メンバー行＝名前＋役割セレクト＋担当メモ（datalist）＋巡回数。変更でrosterに反映。
      const memRow = (m) => {
        const nEnt = rep[m.id] || 0;   // 2件以上エントリーしている人＝メンバーに入れたので緑
        return `
          <div class="pk-mem pk-mem-edit ${nEnt ? 'multi-done' : ''}">
            <span class="m-name">${esc(m.name)}${nEnt ? `<span class="multi-flag">エントリー${nEnt}件・アサイン済</span>` : ''}</span>
            ${roleSelectHtml(c.id, m)}
            ${role2SelectHtml(c.id, m)}
            <input type="text" class="pk-mem-note" list="pk-note-list" placeholder="担当メモ"
                   value="${escAttr(m.note)}"
                   onchange="setMemNote('${escAttr(c.id)}','${escAttr(m.id)}',this.value)">
            <input type="number" class="pk-mem-patrol" min="0" placeholder="巡回"
                   value="${m.patrol != null ? m.patrol : ''}"
                   onchange="setMemPatrol('${escAttr(c.id)}','${escAttr(m.id)}',this.value)">
            <input type="text" class="pk-mem-remark" placeholder="備考（一言）"
                   value="${escAttr(m.remark)}"
                   onchange="setMemRemark('${escAttr(c.id)}','${escAttr(m.id)}',this.value)">
            <span class="m-spacer"></span>
            <button class="pk-btn remove" onclick="toggleMember('${escAttr(c.id)}','${escAttr(m.id)}')">× 外す</button>
          </div>`;
      };

      const wishRow = (e) => {
        const posClass = KEY_POS.includes(e.pos) ? 'e-pos key' : 'e-pos';
        const avail = e.cal
          ? '<span class="cstat cal1">終日〇</span>'
          : '<span class="cstat only">この案件のみ</span>';
        // 本人がエントリーのときに書いた一言。⚠ 人を選ぶ画面なのに、ここだけ届いていなかった
        //   （2026-08-28 baba指摘）。判断材料なので必ず見せる。
        const note = (e.note || '').trim();
        const noteHtml = note ? `<div class="pk-entnote" title="本人からの一言">💬 ${esc(note)}</div>` : '';
        const nEnt = rep[entId(e)] || 0;   // 2件以上エントリーしている人＝まだ希望者なので青
        return `
          <div class="pk-mem${note ? ' has-note' : ''}${nEnt ? ' multi-entry' : ''}">
            <span class="m-name">${esc(e.name)}${nEnt ? `<span class="multi-flag">エントリー${nEnt}件</span>` : ''}</span>
            <span class="${posClass}">${esc(e.pos)}</span>
            <span class="m-spacer"></span>
            ${avail}
            <button class="pk-btn add" onclick="toggleMember('${escAttr(c.id)}','${escAttr(entId(e))}')">＋ 追加</button>
            ${noteHtml}
          </div>`;
      };

      const memHtml = roster.length
        ? roster.map(memRow).join('')
        : '<div class="muted" style="font-size:12px; padding:4px 8px;">（まだメンバーがいません）</div>';
      const wishHtml = wishers.length
        ? wishers.map(wishRow).join('')
        : '<div class="muted" style="font-size:12px; padding:4px 8px;">（希望者はいません）</div>';

      const guests = (c.guests && c.guests !== '—') ? `<span>参加者 <b>${esc(c.guests)}</b>名</span>` : '';
      const teams  = (c.teams  && c.teams  !== '—') ? `<span>チーム <b>${esc(c.teams)}</b></span>` : '';
      // 案件の備考＝必ず出す（見落とし防止）。この帯からその場で直せる（2026-08-21 baba）。
      const noteHtml = window.ecsNoteHtml(c.id, c.note, USING_DB);
      // 開催日が無い案件は保存できない（バックエンドが422で弾く）ので、その場で理由を出す。
      const saveHint = c.date ? '' : ' disabled title="開催日が未設定のため保存できません"';

      return `
        <div class="pk-case">
          <div class="pk-case-head">
            <span class="pk-case-date">${dateLabel(c.off)}</span>
            <span class="pk-case-name">${USING_DB
              ? `<a href="/project-form?project=${encodeURIComponent(c.id)}" title="案件の詳細・編集を開く">${esc(c.content || c.name)}</a>`
              : esc(c.content || c.name)}</span>
            <span class="pk-case-client">${esc(window.ecsSama(c.client || ''))}</span>
            ${dt}${seriesBadge(c)}
          </div>
          ${parent ? `<div class="pk-case-parent">${esc(parent)}</div>` : ''}
          ${noteHtml}
          <div class="pk-case-meta">
            <span>集合 <b>${esc(c.meet || '—')}</b> / 解散 <b>${esc(c.leave || '—')}</b></span>
            <span>会場 <b>${esc(c.place || '—')}</b></span>
            <span>D <b>${esc(c.dir || '—')}</b></span>
            ${guests}${teams}
          </div>
          <div class="pk-block-h">メンバー（アサイン済み） <span class="cnt ${short ? 'short' : ''}">${roster.length} / 必要 ${c.need}名</span>${c.needIkusaNote ? `<span class="cnt" style="font-weight:600;">${esc(c.needIkusaNote)}</span>` : ''}</div>
          ${memHtml}
          ${dispatchHtml(c)}
          <div class="pk-block-h">希望者（未割当・エントリー中） <span class="cnt">${wishers.length}名</span></div>
          ${wishHtml}
          <div class="pk-save-row">
            <button class="btn primary sm" onclick="savePickup('${escAttr(c.id)}', this)"${saveHint}>この案件を保存</button>
            <span class="pk-save-msg"></span>
          </div>
        </div>`;
    }).join('');
  }

  // ===== ③ DB保存 =====
  // 「いま画面にいるメンバー」でその案件×開催日を上書き保存する（外した人は消える）。
  function savePickup(caseId, btn){
    const c = getCase(caseId); if (!c) return;
    const msg = btn.parentElement.querySelector('.pk-save-msg');
    const setMsg = (text, cls) => { if (msg){ msg.textContent = text; msg.className = 'pk-save-msg ' + cls; } };

    if (!c.date){
      setMsg('開催日が未設定のため保存できません。', 'err');
      return;
    }

    const roster = ensureRoster(c);
    const payload = {
      project_id: c.id,
      members: roster.map(m => ({
        staff_id: m.id, role: m.roleCode, role2: m.roleCode2, note: m.note, patrol: m.patrol, remark: m.remark, status: m.status,
      })),
    };

    btn.disabled = true;
    setMsg('保存中…', '');
    fetch(window.ECS_PICKUP_SAVE, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
      body: JSON.stringify(payload),
    })
      .then(r => r.json().then(j => ({ ok: r.ok, j })))
      .then(({ j }) => {
        if (j && j.ok){
          setMsg(`保存しました（${j.count}名）`, 'ok');
        } else {
          setMsg((j && j.message) ? j.message : '保存に失敗しました。', 'err');
        }
      })
      .catch(() => setMsg('通信エラーで保存できませんでした。もう一度お試しください。', 'err'))
      .finally(() => { btn.disabled = false; });
  }

  // 初期描画
  renderList();
  renderPicked();
</script>
@endverbatim
@endpush
