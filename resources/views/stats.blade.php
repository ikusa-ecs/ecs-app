@extends('layouts.app')
@section('title', '集計ダッシュボード')
@section('h1', '集計ダッシュボード')
@php $active = 'stats'; @endphp

@push('head')
<style>
  /* ===== 集計ダッシュボード（/stats）専用スタイル ===== */

  /* 期間の粒度を選ぶタブ（案件一覧の下書き/アーカイブと同じ見た目のシート切替） */
  .st-tabs { display: flex; gap: 6px; margin: 0; }
  .st-tab {
    padding: 9px 18px; border: 1px solid var(--line); border-bottom: none; border-radius: 8px 8px 0 0;
    background: #fff; color: var(--muted); font-size: 13.5px; font-weight: 600; cursor: pointer; text-decoration: none;
  }
  .st-tab:hover { background: #f3ece0; text-decoration: none; }
  .st-tab.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }

  /* 表示範囲（全拠点／各拠点）を選ぶボタン列 */
  .st-scope { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin: 0 0 14px; }
  .st-scope .sc-label { font-size: 12.5px; color: #7a6a58; font-weight: 700; margin-right: 2px; }
  .st-scope a {
    padding: 6px 15px; border: 1px solid var(--line); border-radius: 999px;
    background: #fff; color: var(--muted); font-size: 12.5px; font-weight: 700; text-decoration: none;
  }
  .st-scope a:hover { background: #f3ece0; }
  .st-scope a.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }
  .st-scope a.all { border-style: dashed; }

  /* 上部の操作バー（選んだ粒度の中で期間を選ぶ）。タブの下にくっつける。 */
  .st-controls {
    display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
    background: var(--panel); border: 1px solid var(--line); border-radius: 0 12px 12px 12px;
    padding: 10px 14px; margin-bottom: 14px;
  }
  .st-controls select {
    padding: 7px 10px; border: 1px solid var(--line); border-radius: 8px;
    font-size: 14px; font-family: inherit; background: #fff; color: var(--ink); font-weight: 700;
  }
  .st-controls .lbl { font-size: 12.5px; color: #7a6a58; }
  .st-controls .spacer { flex: 1; }
  .st-controls .now { font-size: 15px; font-weight: 800; color: var(--ink); }

  /* KPIカード（大きな数字） */
  /* 5枚（合計・小型・中型・大型・のべ出勤数）。2026-09-09 に「リアル／オンライン」から入れ替え。 */
  .st-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 16px; }
  .st-kpi {
    background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px;
    box-shadow: 0 1px 2px rgba(60,45,30,.06);
  }
  .st-kpi .k-label { font-size: 12px; color: #8a7a66; font-weight: 700; }
  .st-kpi .k-num { font-size: 30px; font-weight: 800; color: var(--ink); line-height: 1.1; margin-top: 4px; }
  .st-kpi .k-num small { font-size: 14px; font-weight: 700; color: #a89680; margin-left: 3px; }
  .st-kpi.accent-total  { border-top: 3px solid #d9822b; }
  .st-kpi.accent-att    { border-top: 3px solid #7a52c9; }
  /* 規模＝小さいほど淡く、大きいほど濃い青（並びで大きさが分かるように） */
  .st-kpi.accent-s1     { border-top: 3px solid #8fb8dd; }
  .st-kpi.accent-s2     { border-top: 3px solid #5590c4; }
  .st-kpi.accent-s3     { border-top: 3px solid #2f6fb3; }
  /* 昨対比（前年同期との比較）。増＝緑／減＝赤／同じ・データなし＝灰 */
  .k-yoy { font-size: 11.5px; font-weight: 700; margin-top: 5px; color: #a08a73; }
  .k-yoy .up   { color: #2f7a4d; }
  .k-yoy .down { color: #b5432f; }
  .k-yoy .flat { color: #8a7a66; }
  .k-yoy .prev { color: #a08a73; font-weight: 600; }

  /* パネル（見出し付きの箱） */
  .st-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; margin-bottom: 16px; }
  .st-panel {
    background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px;
    box-shadow: 0 1px 2px rgba(60,45,30,.06);
  }
  .st-panel h3 { font-size: 14px; font-weight: 800; color: var(--ink); margin: 0 0 12px; }
  .st-panel .empty { color: #a08a73; font-size: 13px; padding: 10px 0; }

  /* 一覧（拠点別・社員別）＝名前＋数字だけ（棒グラフは使わない・baba 2026-07-24） */
  .st-row { display: flex; align-items: baseline; justify-content: space-between; gap: 10px;
    padding: 6px 2px; border-bottom: 1px dotted var(--line); font-size: 13px; }
  .st-row:last-child { border-bottom: none; }
  .st-row .r-name { color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .st-row .r-name .sub { font-size: 11px; color: #a89680; margin-left: 6px; }
  .st-row .r-num { font-weight: 800; color: var(--ink); white-space: nowrap; }
  .st-row .r-num small { font-size: 11px; font-weight: 700; color: #a89680; margin-left: 2px; }
  .st-row.zero .r-name, .st-row.zero .r-num { color: #c4b8a6; }

  /* 社員別を拠点ごとの「カード」に分ける（baba 2026-07-24） */
  .st-office-title { font-size: 14px; font-weight: 800; color: var(--ink); margin: 0 0 10px; }
  .st-office-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 14px; margin-bottom: 8px; }
  .st-office-cards .st-panel h3 { border-bottom: 2px solid var(--line); padding-bottom: 6px; }

  /* CSV出力ボタン */
  .st-csv {
    padding: 7px 14px; border: 1px solid var(--brand); border-radius: 8px;
    background: var(--brand-fill); color: #fff; font-size: 12.5px; font-weight: 700;
    text-decoration: none; white-space: nowrap;
  }
  .st-csv:hover { opacity: .9; text-decoration: none; }

  /* 社員別のディレクター内訳テーブル（社員・ディレクター集計と同じ列） */
  .st-emp-block { margin-bottom: 14px; }
  .st-emp-scroll { overflow-x: auto; }
  .st-emp-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
  .st-emp-table th, .st-emp-table td {
    padding: 5px 8px; text-align: right; border-bottom: 1px solid var(--line);
    white-space: nowrap; font-variant-numeric: tabular-nums;
  }
  .st-emp-table th { color: #8a7a66; font-weight: 700; font-size: 11px; }
  .st-emp-table th.l, .st-emp-table td.l { text-align: left; }
  .st-emp-table td.l { color: var(--ink); font-weight: 600; }
  .st-emp-table td.l .sub { font-size: 10.5px; color: #a89680; font-weight: 400; margin-left: 5px; }
  .st-emp-table tbody tr:hover { background: #faf6f0; }
  /* 見出しを押して並べ替え（2026-09-29）。いま並べている列は太字＋▼ */
  .st-emp-table th a.st-sort { color: inherit; text-decoration: none; cursor: pointer; }
  .st-emp-table th a.st-sort:hover { text-decoration: underline; }
  .st-emp-table th a.st-sort.on { color: var(--brand); }
  .st-emp-table td.on { font-weight: 800; }

  /* 部署別の合計カード */
  .st-depts { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
  .st-dept { border: 1px solid var(--line); border-radius: 10px; padding: 12px; text-align: center; }
  .st-dept.plan     { border-top: 3px solid #d97706; }
  .st-dept.sales    { border-top: 3px solid #3b5ba5; }
  .st-dept.creative { border-top: 3px solid #2e9e6b; }
  .st-dept.other    { border-top: 3px solid #6e5b49; }
  .st-dept .d-name { font-size: 12.5px; font-weight: 800; color: var(--ink); }
  .st-dept .d-num { font-size: 26px; font-weight: 800; color: var(--ink); line-height: 1.15; margin-top: 2px; }
  .st-dept .d-sub { font-size: 11px; color: #a89680; }

  /* メンバー別ランキング（縦スクロール） */
  .st-members { max-height: 460px; overflow: auto; padding-right: 4px; }
  .st-note { font-size: 11.5px; color: #a08a73; margin-top: 6px; }

  /* 規模別エントリー数（2026-10-22） */
  .es-cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 8px 0; }
  .es-card { border: 1px solid var(--line, #e6dccf); border-radius: 10px; padding: 8px 12px; }
  .es-card .es-num { font-size: 22px; font-weight: 800; color: var(--ink); }
  .es-card.big .es-num { color: #b5673a; }
  .es-label { font-size: 11px; color: #a89680; }
  .es-wrap { max-height: 460px; overflow: auto; }
  .es-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .es-table th, .es-table td { padding: 5px 8px; border-bottom: 1px solid var(--line, #e6dccf); text-align: right; white-space: nowrap; }
  .es-table th:nth-child(-n+2), .es-table td:nth-child(-n+2) { text-align: left; }
  .es-table th { position: sticky; top: 0; background: var(--panel); color: #a08a73; font-weight: 600; }
  .es-table th.es-sort { cursor: pointer; user-select: none; }
  .es-table th.es-sort:hover { color: var(--ink); }
  .es-arrow { font-size: 10px; margin-left: 2px; }
  /* アクティブスタッフ＝イベント日の半分以上にエントリー（2026-11-09 小沼さん）。大型0件は「大型」のマスだけ赤字。 */
  .es-table tr.active td { background: rgba(220, 38, 38, .16); }
  .es-table tr.semi td { background: rgba(245, 158, 11, .12); }
  .es-table td.zero { color: #dc2626; font-weight: 700; }
  @media (max-width: 600px) { .es-cards { grid-template-columns: 1fr; } }

  @media (max-width: 900px) {
    .st-kpis { grid-template-columns: repeat(2, 1fr); }
    .st-grid { grid-template-columns: 1fr; }
  }
  /* 数えなかった案件の注記（先-2）。既存の .st-note とは別のクラスにする（見た目を変えないため） */
  .st-excluded { font-size: 12.5px; color: var(--muted); line-height: 1.8; background: #faf7f1;
                 border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; margin: 0 0 16px; }
  .st-excluded-list { list-style: none; margin: -10px 0 16px; padding: 0 12px 10px; background: #faf7f1;
                      border: 1px solid var(--line); border-top: none; border-radius: 0 0 8px 8px; font-size: 12.5px; }
  .st-excluded-list li { padding: 3px 0; border-top: 1px dashed var(--line); color: var(--ink); }
  .st-excluded-list .why { color: var(--muted); font-size: 11.5px; }

  /* ===== 黒ベース（ダークモード）のときの読みやすさ調整 =====
     白い面と茶色系の細かい文字が黒地に残ると読めないので、暗い面＋明るい文字にする。
     増＝緑／減＝赤 の意味は変えない。 */
  html[data-theme="dark"] .st-tab { background: var(--panel); }
  html[data-theme="dark"] .st-tab:hover { background: var(--surface-3); }
  html[data-theme="dark"] .st-tab.active { color: #ffffff; }
  html[data-theme="dark"] .st-scope .sc-label { color: var(--muted); }
  html[data-theme="dark"] .st-scope a { background: var(--panel); }
  html[data-theme="dark"] .st-scope a:hover { background: var(--surface-3); }
  html[data-theme="dark"] .st-scope a.active { color: #ffffff; }
  html[data-theme="dark"] .st-controls select { background: var(--surface-2); border-color: var(--field-line); }
  html[data-theme="dark"] .st-controls .lbl { color: var(--muted); }
  html[data-theme="dark"] .st-kpi .k-label { color: var(--muted); }
  html[data-theme="dark"] .st-kpi .k-num small { color: var(--muted); }
  html[data-theme="dark"] .k-yoy { color: var(--muted); }
  html[data-theme="dark"] .k-yoy .up { color: var(--ok-ink); }
  html[data-theme="dark"] .k-yoy .down { color: var(--danger-ink); }
  html[data-theme="dark"] .k-yoy .flat,
  html[data-theme="dark"] .k-yoy .prev { color: var(--muted); }
  html[data-theme="dark"] .st-panel .empty { color: var(--muted); }
  html[data-theme="dark"] .st-row .r-name .sub,
  html[data-theme="dark"] .st-row .r-num small { color: var(--muted); }
  html[data-theme="dark"] .st-row.zero .r-name,
  html[data-theme="dark"] .st-row.zero .r-num { color: var(--muted-dim); }
  html[data-theme="dark"] .st-emp-table th { color: var(--muted); }
  html[data-theme="dark"] .st-emp-table td.l .sub { color: var(--muted); }
  html[data-theme="dark"] .st-emp-table tbody tr:hover { background: var(--surface-2); }
  html[data-theme="dark"] .st-dept .d-sub { color: var(--muted); }
  html[data-theme="dark"] .st-note { color: var(--muted); }
  html[data-theme="dark"] .st-excluded,
  html[data-theme="dark"] .st-excluded-list { background: var(--surface-2); }
  html[data-theme="dark"] .st-csv { color: #ffffff; }

  /* ===== 会社カラー（2026-09-09 デザイナー・アサイン担当の点検）=====
     白地×グレー×オレンジに合わせて、ベージュ・茶色をニュートラルグレーに置き換える。
     ⚠ 橙は「仮」だけに使う。⚠ 緑＝確定／赤＝注意 の意味は変えない。
     ⚠ 既定（ベージュ）の見た目は変えない。 */

  /* タブ・拠点ボタンのホバーと、その横の小さな茶文字。
     ⚠ :not(.active) を付ける＝選んでいるタブ・拠点（オレンジの面＋白文字）を
       灰色で塗りつぶして字が消えるのを防ぐため。 */
  html[data-theme="orange"] .st-tab:not(.active):hover,
  html[data-theme="orange"] .st-scope a:not(.active):hover { background: #f3f4f6; }
  html[data-theme="orange"] .st-scope .sc-label,
  html[data-theme="orange"] .st-controls .lbl { color: #4b5563; }

  /* KPIカード・パネルの影は茶色みを抜く */
  html[data-theme="orange"] .st-kpi,
  html[data-theme="orange"] .st-panel { box-shadow: 0 1px 2px rgba(16,24,40,.06); }
  /* 合計の上の線だけは会社のオレンジ（線・アイコンにはオレンジを使ってよい） */
  html[data-theme="orange"] .st-kpi.accent-total { border-top-color: #f07800; }
  html[data-theme="orange"] .st-kpi .k-label { color: #4b5563; }
  html[data-theme="orange"] .st-kpi .k-num small { color: #6b7280; }

  /* 昨対比の小さな文字。⚠ 増＝緑／減＝赤 はそのまま。 */
  html[data-theme="orange"] .k-yoy,
  html[data-theme="orange"] .k-yoy .flat,
  html[data-theme="orange"] .k-yoy .prev { color: #6b7280; }

  /* 一覧・表の細かい文字 */
  html[data-theme="orange"] .st-panel .empty,
  html[data-theme="orange"] .st-row .r-name .sub,
  html[data-theme="orange"] .st-row .r-num small,
  html[data-theme="orange"] .st-emp-table td.l .sub,
  html[data-theme="orange"] .st-dept .d-sub,
  html[data-theme="orange"] .st-note { color: #6b7280; }
  html[data-theme="orange"] .st-row.zero .r-name,
  html[data-theme="orange"] .st-row.zero .r-num { color: #6b7280; }
  html[data-theme="orange"] .st-emp-table th { color: #4b5563; }
  html[data-theme="orange"] .st-emp-table tbody tr:hover { background: #f9fafb; }

  /* 部署別カードの「その他」の茶い線 */
  html[data-theme="orange"] .st-dept.other { border-top-color: #6b7280; }

  /* 数えなかった案件の帯 */
  html[data-theme="orange"] .st-excluded,
  html[data-theme="orange"] .st-excluded-list { background: #f9fafb; }
</style>
@endpush

@section('content')

{{-- 期間の粒度をタブ（シート）で選ぶ。案件一覧の下書き/アーカイブと同じ切替方式。
     リンクは全部コントローラで作っている（拠点・所属・並び順を付け忘れないため）。 --}}
<div class="st-tabs">
  <a class="st-tab {{ $span === 'month' ? 'active' : '' }}" href="{{ $links['span']['month'] }}">月単位</a>
  <a class="st-tab {{ $span === 'quarter' ? 'active' : '' }}" href="{{ $links['span']['quarter'] }}">四半期</a>
  <a class="st-tab {{ $span === 'year' ? 'active' : '' }}" href="{{ $links['span']['year'] }}">年単位</a>
</div>

{{-- 選んだ粒度の中で、どの期間かを選ぶ。選ぶとGETで開き直す（拠点・所属・並び順も引き継ぐ）。 --}}
<form method="GET" action="/stats" class="st-controls" id="stForm">
  <input type="hidden" name="span" value="{{ $span }}">
  {{-- ⚠ 全拠点は空文字でなく 'all'。空にすると期間を選び直しただけで自拠点に戻ってしまう。 --}}
  <input type="hidden" name="office" value="{{ $query['office'] }}">
  <input type="hidden" name="dept" value="{{ $deptCode }}">
  <input type="hidden" name="sort" value="{{ $sort }}">
  <span class="lbl">
    @switch($span) @case('quarter') 四半期 @break @case('year') 年 @break @default 月 @endswitch
    を選ぶ
  </span>
  <select name="period" onchange="document.getElementById('stForm').submit()">
    {{-- 月・四半期は年ごとにまとめる（新しい年が上・年の中は古い順。2026-12-04 小沼さん「過去のはまとまっててほしい」）。年は1列のまま。 --}}
    @if (empty($spanOptions))
      <option value="">案件なし</option>
    @elseif ($span === 'year')
      @foreach (array_reverse($spanOptions) as $o)
        <option value="{{ $o['value'] }}" @selected($o['value'] === $selected)>{{ $o['label'] }}</option>
      @endforeach
    @else
      @foreach (collect($spanOptions)->groupBy(fn ($o) => substr($o['value'], 0, 4))->sortKeysDesc() as $yr => $opts)
        <optgroup label="{{ $yr }}年">
          @foreach ($opts as $o)
            <option value="{{ $o['value'] }}" @selected($o['value'] === $selected)>{{ $o['label'] }}</option>
          @endforeach
        </optgroup>
      @endforeach
    @endif
  </select>

  <span class="spacer"></span>
  <span class="now">{{ $selectedLabel !== '' ? $selectedLabel : '—' }}・{{ $scopeOffice !== '' ? $scopeOffice : '全拠点' }}@if ($scopeDept !== '')・{{ $scopeDept }}@endif の集計</span>
  <a class="st-csv" href="{{ $links['csv'] }}">⬇ CSVで出力</a>
</form>

{{-- 表示範囲＝全拠点／各拠点。選ぶと下の集計すべてがその拠点に切り替わる（baba 2026-07-27）。 --}}
<div class="st-scope">
  <span class="sc-label">表示範囲</span>
  <a class="all {{ $scopeOffice === '' ? 'active' : '' }}" href="{{ $links['office'][''] }}">全拠点</a>
  @foreach ($offices as $o)
    <a class="{{ $scopeOffice === $o ? 'active' : '' }}" href="{{ $links['office'][$o] }}">{{ $o }}</a>
  @endforeach
</div>

{{-- 所属（イベプラ／セールス／…）で絞る（FB No.10・baba 2026-09-03）。
     所属の一覧は画面に書かず App\Support\Departments から受け取る（増えてもここは直さない）。 --}}
<div class="st-scope">
  <span class="sc-label">所属</span>
  <a class="all {{ $deptCode === '' ? 'active' : '' }}" href="{{ $links['dept'][''] }}">すべて</a>
  @foreach ($deptOptions as $code => $name)
    <a class="{{ $deptCode === $code ? 'active' : '' }}" href="{{ $links['dept'][$code] }}">{{ $name }}</a>
  @endforeach
</div>

{{-- 並び順＝社歴順（既定）／出勤数・D系の列の多い順（FB No.11・2026-09-29 全部の列をボタンに）。
     ボタンの一覧はコントローラの SORTS が正本（表の見出しのリンクと同じ）。 --}}
<div class="st-scope">
  <span class="sc-label">並び替え</span>
  @foreach ($sortOptions as $key => $label)
    <a class="{{ $sort === $key ? 'active' : '' }}" href="{{ $links['sort'][$key] }}">{{ $label }}</a>
  @endforeach
  <span class="st-note" style="margin:0;">
    社歴順＝入社が古い人（先輩）が上。入社年月日を入れていない人はいちばん下にまとめます。
  </span>
</div>

{{-- 所属で絞っているときの注意書き。イベント数まで変わったように見える誤解を防ぐ（大事）。 --}}
@if ($scopeDept !== '')
  <p class="st-excluded">
    いまは所属「<b>{{ $scopeDept }}</b>」の人だけを表示しています。<br>
    ※ <b>イベント数は案件ごとの集計なので、所属では変わりません</b>（イベント数・規模別・他拠点依頼は、案件を数えているため所属という考えがありません）。<br>
    所属で変わるのは「のべ出勤数」「部署別」「社員別」です。スタッフ（アルバイト）には所属が無いので、絞っている間はスタッフ別の欄を出しません。
  </p>
@endif

{{-- KPI：イベント数（合計・小型・中型・大型）と のべ出勤数。それぞれの下に昨対比を添える。
     ⚠ 2026-09-09 上長要望で「リアル／オンライン」から「小型・中型・大型」に入れ替えた。
       （社員別の「リアルD／オンラインD」の列は今までどおり残している）
     ⚠ 規模の並び・空欄の扱いは App\Support\ProjectScale が正本。画面で数え直さない。 --}}
<div class="st-kpis">
  <div class="st-kpi accent-total">
    <div class="k-label">イベント数（合計）</div>
    <div class="k-num">{{ $totalEvents }}<small>件</small></div>
    @include('partials.yoy', ['y' => $yoyTotal])
  </div>
  @foreach ($byScale as $s)
    <div class="st-kpi accent-s{{ $loop->iteration }}">
      <div class="k-label">{{ $s['scale'] }}</div>
      <div class="k-num">{{ $s['count'] }}<small>件</small></div>
      @include('partials.yoy', ['y' => $s['yoy']])
    </div>
  @endforeach
  <div class="st-kpi accent-att">
    <div class="k-label">のべ出勤数（{{ $scopeDept !== '' ? $scopeDept : '全員' }}）</div>
    <div class="k-num">{{ $totalAttendance }}<small>回</small></div>
    @include('partials.yoy', ['y' => $yoyAttendance, 'unit' => '回'])
    {{-- 内訳（お水など全員に渡す物の数を前もって知るため・2026-10-08）。所属で絞ると社員だけの数になるので出さない。 --}}
    @if ($scopeDept === '')
      <div class="k-yoy" title="のべ人数＝1人が2日入れば2と数えます。仮のアサインも含みます（キャンセルは除く）。派遣は依頼中＋確定の人数。">
        スタッフ {{ $attendanceStaff }}／社員 {{ $attendanceEmployee }}／派遣 {{ $attendanceDispatch }}<br>
        <span class="prev">派遣を足した合計 {{ $attendanceStaff + $attendanceEmployee + $attendanceDispatch }}人</span>
      </div>
    @endif
  </div>
</div>

{{-- 昨対比が「いつと比べているか」と、規模が空の案件をどう数えているかを必ず出す。
     ⚠ 黙って混ぜると、小型が多いのか入力漏れが多いのか分からなくなる（大事）。 --}}
<p class="st-note" style="margin-top:-8px; margin-bottom:16px;">
  昨対比＝
  @if ($lastYear['hasData'])
    <b>{{ $lastYear['label'] }}</b>（1年前の同じ期間）と比べています。
  @else
    <b>{{ $lastYear['label'] }}</b>（1年前の同じ期間）の案件が ECS に入っていないため、比べられません。
  @endif
  @if ($scaleUnsetCount > 0)
    ／⚠ このうち <b>{{ $scaleUnsetCount }}件</b>は「案件規模」が未入力です（いまは<b>{{ $scaleUnsetGoesTo }}</b>に数えています）。
    案件登録の画面で規模を入れると、正しい規模に移ります。
  @endif
</p>

{{-- 数えなかった案件の注記（先-2）。社内の数え方＝体験会・EXPOはイベント数に入れない。
     「案件はあるのに件数が少ない」理由がこの画面で分かるようにする。 --}}
@if ($excludedCount > 0)
  <p class="st-excluded">
    この期間には、<b>イベント数に数えていない案件が {{ $excludedCount }} 件</b>あります（内訳：@foreach ($excludedReasons as $reason => $n){{ $reason }} {{ $n }}件@if (! $loop->last) ／ @endif @endforeach）。<br>
    社内の数え方にあわせて<b>体験会・EXPO は数えません</b>。案件ごとに変えたいときは、案件登録の画面で「イベント数に数える」を <b>数える／数えない</b> に切り替えてください。
  </p>
  <ul class="st-excluded-list">
    @foreach ($excludedList as $x)
      <li>{{ $x['date'] }}　{{ $x['name'] }}　<span class="why">{{ $x['why'] }}</span></li>
    @endforeach
    @if ($excludedCount > $excludedList->count())
      <li>…ほか {{ $excludedCount - $excludedList->count() }} 件</li>
    @endif
  </ul>
@endif

{{-- 規模別イベント数の欄は消した（2026-11-09 小沼さん：一番上の数字カードと同じ中身）。 --}}
{{-- 拠点（事務所）別イベント数。全拠点モードのみ表示（特定の拠点を選んだら他拠点は隠す・baba 2026-07-27）。 --}}
@if ($scopeOffice === '')
<div class="st-grid">
  <div class="st-panel">
    <h3>拠点別 イベント数</h3>
    @forelse ($byOffice as $b)
      <div class="st-row {{ $b['count'] === 0 ? 'zero' : '' }}">
        <span class="r-name">{{ $b['office'] }}</span>
        <span class="r-num">{{ $b['count'] }}件<small>（うち大型{{ $b['big'] }}件）</small></span>
      </div>
    @empty
      <div class="empty">この期間のイベントがありません。</div>
    @endforelse
    <p class="st-note">※ 現在は東京のみ運営のため、ほとんどが東京になります（他拠点は今後対応）。</p>
  </div>
</div>
@endif

<div class="st-grid">
  {{-- 他拠点依頼数（東→他拠点／他拠点→東／ヘルプを別々に） --}}
  <div class="st-panel">
    <h3>他拠点依頼数</h3>
    @foreach ($otherBase as $o)
      <div class="st-row {{ $o['count'] === 0 ? 'zero' : '' }}">
        <span class="r-name">{{ $o['label'] }}</span>
        <span class="r-num">{{ $o['count'] }}<small>件</small></span>
      </div>
    @endforeach
    <p class="st-note">実施形態から判定。東京のみ運営の間は少なめです。</p>
  </div>

  {{-- 部署別 合計出勤・ディレクター＋1人あたり平均 --}}
  <div class="st-panel">
    <h3>部署別 出勤・ディレクター</h3>
    <div class="st-depts">
      @foreach ($byDept as $d)
        {{-- 所属→色のコードは Departments が正本。画面に所属名を書き足さない。 --}}
        @php $cls = \App\Support\Departments::code($d['dept']); @endphp
        <div class="st-dept {{ $cls }}">
          <div class="d-name">{{ $d['dept'] }}</div>
          <div class="d-num">{{ $d['count'] }}</div>
          <div class="d-sub">のべ出勤・{{ $d['active'] }}名参加</div>
          <div class="d-sub">ディレクター {{ $d['director'] }}件</div>
          <div class="d-sub avg">1人平均：出勤{{ $d['avgEvents'] }}／D{{ $d['avgDirector'] }}</div>
        </div>
      @endforeach
    </div>
    <p class="st-note">平均＝部署の社員数で割った1人あたり（出勤＝のべ日数／D＝ディレクター担当案件数）。セールスの新人（見ている期間のはじまりの時点で入社して半年以内）はセールスではなく「その他」に数えています。</p>
  </div>
</div>

@php
  // 集計の主役は社員（スタッフは出さない）。
  // 全拠点モード＝拠点ごとにカード分け／特定の拠点を選んだとき＝部署ごとにカード分け（baba 2026-07-27）。
  $emp = $members->where('kind', '社員')->values();
  if ($scopeOffice !== '' || $scopeDept !== '') {
    $groupBy = '部署';
    // 所属の一覧・拠点の一覧はここに書かない（コントローラ＝正本から受け取る）。
    $groupOrder = $deptGroups;
    $empGrouped = $emp->groupBy(fn ($m) => ($m['deptGroup'] ?? '') !== '' ? $m['deptGroup'] : '（部署未設定）');
  } else {
    $groupBy = '拠点';
    $groupOrder = $offices;
    $empGrouped = $emp->groupBy(fn ($m) => ($m['office'] ?? '') !== '' ? $m['office'] : '（拠点未設定）');
  }
  // 表示順＝定番の順→それ以外（未設定など）は後ろ。
  $groupKeys = collect($groupOrder)->filter(fn ($k) => $empGrouped->has($k))
      ->merge($empGrouped->keys()->diff($groupOrder))->values();
  // 社員別の表の数字の列（キーはコントローラの並び順 SORTS と同じ）。
  $empCols = ['count' => 'イベント出勤', 'dTotal' => 'D＋SD合計', 'd' => 'D', 'realD' => 'リアルD',
              'bigD' => '大型D', 'bigSD' => '大型SD', 'onlineD' => 'オンラインD'];
@endphp

{{-- スプシ「2026イベント出陣数予測＆実数」に貼る15行（2026-12-04 小沼さん）。並びはスプシと同じ。
     「数字だけコピー」→スプシの「今期イベント数実績」の月のマスを選んで貼ると、下へ15行入る。所属で絞っているときは出さない（社員だけの数字になるため）。 --}}
@if (!empty($sheetRows) && $scopeDept === '')
<details class="st-panel" style="margin:14px 0;">
  <summary style="cursor:pointer; font-weight:bold;">📋 スプシ貼り付け用（イベント出陣数予測＆実数・{{ $scopeOffice !== '' ? $scopeOffice : '全拠点' }}）</summary>
  <table style="margin-top:8px; border-collapse:collapse; font-size:13px;">
    @foreach ($sheetRows as [$label, $num])
      <tr><td style="padding:2px 14px 2px 0;">{{ $label }}</td><td style="text-align:right; font-weight:bold;">{{ $num }}</td></tr>
    @endforeach
  </table>
  <button type="button" class="btn" style="margin-top:8px;" onclick="copySheetRows(this)">数字だけコピー（15行）</button>
  <p class="st-note">スプシの「今期イベント数実績」の、その月のマスを1つ選んで貼ると、下へ15行入ります。のべスタッフ数＝下の5つの合計（スプシの決まり）。その他社員＝その他＋クリエイティブ。他拠点から来た社員・スタッフの出勤は入れません（その拠点で出した数）。</p>
  <textarea id="sheetRowsText" readonly style="position:absolute; left:-9999px;">{{ implode("\n", array_column($sheetRows, 1)) }}</textarea>
</details>
<script>
  function copySheetRows(btn){
    const t = document.getElementById('sheetRowsText');
    const done = () => { const o = btn.textContent; btn.textContent = '✓ コピーしました'; setTimeout(() => { btn.textContent = o; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(t.value).then(done).catch(() => { t.select(); document.execCommand('copy'); done(); });
    } else { t.select(); document.execCommand('copy'); done(); }
  }
</script>
@endif

{{-- 社員別 出勤数＋ディレクター内訳（全拠点=拠点ごと／拠点や所属で絞ると部署ごと・
     各グループ内の並びは上の「並び替え」で決める＝既定は社歴順）。
     列は「社員・ディレクター集計」と同じ：出勤／D＋SD合計／D／リアルD／大型D／大型SD／オンラインD。 --}}
<div class="st-office-title">社員別 イベント出勤・ディレクター内訳（{{ $groupBy }}ごと・{{ $emp->count() }}名）</div>
@forelse ($groupKeys as $gk)
  <div class="st-panel st-emp-block">
    <h3>{{ $gk }}（{{ $empGrouped[$gk]->count() }}名）</h3>
    <div class="st-emp-scroll">
      <table class="st-emp-table">
        {{-- 見出しを押すと、その列の多い順に並べ直す（2026-09-29 baba要望）。氏名を押すと社歴順に戻る。
             リンクはコントローラで作ったもの（拠点・所属・期間を引き継ぐ）。 --}}
        <thead>
          <tr>
            <th class="l"><a class="st-sort {{ $sort === 'hire' ? 'on' : '' }}" href="{{ $links['sort']['hire'] }}" title="社歴順に並べる">氏名{{ $sort === 'hire' ? ' ▼' : '' }}</a></th>
            @foreach ($empCols as $key => $label)
              <th><a class="st-sort {{ $sort === $key ? 'on' : '' }}" href="{{ $links['sort'][$key] }}" title="{{ $label }}の多い順に並べる">{{ $label }}{{ $sort === $key ? ' ▼' : '' }}</a></th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          @foreach ($empGrouped[$gk] as $m)
            <tr>
              <td class="l">{{ $m['name'] }}@if ($scopeOffice !== '' && $m['office'] !== '')<span class="sub">{{ $m['office'] }}</span>@endif
                {{-- ⚠ 上の @endif とこの下の行をくっつけて書かないこと。Bladeが命令として読まず、画面が500になる。 --}}
                @if ($sort === 'hire')<span class="sub">{{ $m['hireLabel'] }}</span>@endif</td>
              @foreach ($empCols as $key => $label)
                <td class="{{ $sort === $key ? 'on' : '' }}">{{ $m[$key] }}</td>
              @endforeach
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
@empty
  <div class="st-panel"><div class="empty">この期間に出勤した社員がいません。</div></div>
@endforelse
<p class="st-note">全拠点＝拠点ごと／拠点や所属を選ぶと部署ごとに表示。並びは「{{ $sortLabel }}」（表の見出しを押すと、その列の多い順に並べ替え・「氏名」で社歴順に戻る）。出勤＝出勤日数。D＋SD合計〜オンラインDは「社員・ディレクター集計」と同じ数え方（同じ案件は1回）。</p>

{{-- スタッフ別 出勤数（上長要望で追加・baba 2026-07-27）。
     ⚠ 所属で絞っているときは出さない。スタッフ（アルバイト）に所属は無いので、
        絞ると全員消えて「この期間は誰も出勤していない」と読めてしまうため。 --}}
@if ($scopeDept === '')
{{-- 規模別エントリー数（2026-10-22 baba要望）。拠点で絞ったとき：案件数＝その拠点の案件／人＝本人の所属がその拠点。 --}}
@php $es = $entryScale; @endphp
<div class="st-panel" style="margin-top:16px;">
  <h3>規模別エントリー数（{{ count($es['rows']) }}名）</h3>
  <div class="es-cards">
    @foreach (['小型', '中型', '大型'] as $sc)
      <div class="es-card{{ $sc === '大型' ? ' big' : '' }}">
        <div class="es-label">{{ $sc }}・1案件あたり</div>
        <div class="es-num">{{ $es['projects'][$sc] > 0 ? number_format($es['entries'][$sc] / $es['projects'][$sc], 1) : '—' }} 人</div>
        <div class="es-label">エントリー {{ $es['entries'][$sc] }} ÷ 案件 {{ $es['projects'][$sc] }}</div>
      </div>
    @endforeach
  </div>
  <p class="st-note">うち規模未入力 {{ $es['unset'] }}件（小型に数えています）。
    @if (count($es['rows']) > 0)
      エントリーした <b>{{ count($es['rows']) }}人</b> のうち、大型に1件もエントリーしていない人 <b>{{ $es['zero'] }}人（{{ round($es['zero'] / count($es['rows']) * 100) }}%）</b>
    @endif
  </p>
  {{-- アクティブ／準アクティブの合計（2026-11-09 小沼さん）。イベント参加数＝実際に出勤した数（キャンセル以外）。 --}}
  <div class="es-cards">
    <div class="es-card big">
      <div class="es-label">アクティブスタッフ（{{ $es['activeLine'] }}日以上エントリー）</div>
      <div class="es-num">{{ $es['activeCount'] }} 人</div>
      <div class="es-label">イベント参加数 合計 {{ $es['activeAttend'] }} 回</div>
    </div>
    <div class="es-card">
      {{-- 2026-12-04 小沼さん：アクティブ以外の登録スタッフ全員（0件の人も）。参加数＝内訳のスタッフ−アクティブ。 --}}
      <div class="es-label" title="登録しているスタッフのうち、アクティブ以外の全員（この期間0件の人も数えます。ただし見ている期間の終わりまでの3か月、出勤もエントリーも0回の人は数えません）。イベント参加数＝のべ出勤数の内訳「スタッフ」からアクティブの分を引いた数（エントリーせずに出勤した人も入ります。拠点で絞ったときは、他拠点から来たスタッフの出勤は入れません）。">準アクティブスタッフ（アクティブ以外の登録スタッフ・3か月0件の人は除く）</div>
      <div class="es-num">{{ $es['semiCount'] }} 人</div>
      <div class="es-label">イベント参加数 合計 {{ $es['semiAttend'] }} 回</div>
    </div>
  </div>
  @if (count($es['rows']) > 0)
    <div class="es-wrap">
      {{-- 見出しを押すとその列で並べ替え（2026-11-09 小沼さん）。数字の列は多い順→もう一度で少ない順。画面の中だけで並べ替える（読み込み直さない）。 --}}
      <table class="es-table" id="esTable">
        <thead><tr>
          @foreach (['名前' => 'str', '拠点' => 'str', '小型' => 'num', '中型' => 'num', '大型' => 'num', '合計' => 'num', 'エントリー日数' => 'num', 'イベント参加数' => 'num', '大型の割合' => 'num'] as $label => $type)
            <th class="es-sort" data-type="{{ $type }}" @if ($label === '合計') data-dir="desc" @endif onclick="esSort(this)" title="押すとこの列で並べ替え">{{ $label }}<span class="es-arrow">{{ $label === '合計' ? '▼' : '' }}</span></th>
          @endforeach
        </tr></thead>
        <tbody>
          @foreach ($es['rows'] as $r)
            <tr class="{{ $r['active'] ? 'active' : ($r['semi'] ? 'semi' : '') }}">
              <td>{{ $r['name'] }}</td><td>{{ $r['office'] }}</td>
              <td>{{ $r['小型'] }}</td><td>{{ $r['中型'] }}</td><td class="{{ $r['大型'] === 0 ? 'zero' : '' }}">{{ $r['大型'] }}</td><td>{{ $r['total'] }}</td>
              <td>{{ $r['days'] }}日</td>
              <td>{{ $r['attend'] }}回</td>
              <td>{{ round($r['ratio'] * 100) }}%</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <script>
      // 規模別エントリー数の表の並べ替え。セルの文字から数字だけ取り出して比べる（「3日」「50%」も数字で）。
      function esSort(th) {
        var table = document.getElementById('esTable');
        var body = table.tBodies[0];
        var idx = Array.prototype.indexOf.call(th.parentNode.children, th);
        var isNum = th.getAttribute('data-type') === 'num';
        // 1回目＝数字は多い順・文字は五十音順。同じ列をもう一度押すと逆。
        var desc = th.getAttribute('data-dir') ? th.getAttribute('data-dir') !== 'desc' : isNum;
        th.parentNode.querySelectorAll('th').forEach(function (h) { h.removeAttribute('data-dir'); h.querySelector('.es-arrow').textContent = ''; });
        th.setAttribute('data-dir', desc ? 'desc' : 'asc');
        th.querySelector('.es-arrow').textContent = desc ? '▼' : '▲';
        var val = function (tr) {
          var t = tr.children[idx].textContent.trim();
          return isNum ? (parseFloat(t.replace(/[^0-9.\-]/g, '')) || 0) : t;
        };
        var rows = Array.prototype.slice.call(body.rows);
        rows.sort(function (a, b) {
          var x = val(a), y = val(b);
          var c = isNum ? x - y : String(x).localeCompare(String(y), 'ja');
          if (c === 0) { c = a.children[0].textContent.localeCompare(b.children[0].textContent, 'ja'); return c; }
          return desc ? -c : c;
        });
        rows.forEach(function (r) { body.appendChild(r); });
      }
    </script>
  @else
    <div class="empty">この期間にエントリーした人がいません。</div>
  @endif
  <p class="st-note">エントリー＝「エントリーする」を出した数（同じ案件は1回）。拠点で絞ると、案件数はその拠点の案件、人は本人の所属がその拠点の人（他拠点の案件へのエントリーも数えます）。並びははじめはエントリー数（合計）が多い順。<b>見出しを押すと、その列で並べ替え</b>（もう一度押すと逆順）。<b>赤い行＝アクティブスタッフ</b>（この期間のイベント日 {{ $es['eventDays'] }}日の半分以上＝{{ $es['activeLine'] }}日以上にエントリーした人・{{ $es['activeCount'] }}名）。<b>薄いオレンジの行＝準アクティブスタッフ</b>（1日以上〜半分未満）。イベント参加数＝実際に出勤した数（キャンセル以外のアサイン）。大型の数が赤字＝大型に1件もエントリーしていない人。</p>
</div>

{{-- 外部D＝スタッフ（アルバイト）でDをしている人（2026-11-09 小沼さん）。数え方は社員のD・SDと同じ（同じ案件は1回）。 --}}
@php $extD = $members->where('kind', 'スタッフ')->where('dTotal', '>', 0)->sortByDesc('dTotal')->values(); @endphp
<div class="st-panel" style="margin-top:16px;">
  <h3>外部D（スタッフのD）（{{ $extD->count() }}名・D {{ $extD->sum('d') }}件／SD {{ $extD->sum('sd') }}件）</h3>
  <div class="st-members">
    @forelse ($extD as $m)
      <div class="st-row">
        <span class="r-name">{{ $m['name'] }}</span>
        <span class="r-num">D {{ $m['d'] }}件・SD {{ $m['sd'] }}件<small>（うち大型D {{ $m['bigD'] }}件・オンラインD {{ $m['onlineD'] }}件）</small></span>
      </div>
    @empty
      <div class="empty">この期間にDをしたスタッフはいません。</div>
    @endforelse
  </div>
  <p class="st-note">スタッフ（アルバイト）でD・SDに入った人。数え方は社員のD・SDと同じ（同じ案件は1回）。並びはD＋SDが多い順。</p>
</div>

@php $stf = $members->where('kind', 'スタッフ')->values(); @endphp
<div class="st-panel" style="margin-top:16px;">
  <h3>スタッフ別 イベント出勤数（{{ $stf->count() }}名）</h3>
  <div class="st-members">
    @forelse ($stf as $m)
      <div class="st-row">
        <span class="r-name">{{ $m['name'] }}</span>
        <span class="r-num">{{ $m['count'] }}回<small>（うち大型{{ $m['big'] }}件）</small></span>      </div>
    @empty
      <div class="empty">この期間に出勤したスタッフがいません。</div>
    @endforelse
  </div>
  <p class="st-note">出勤＝キャンセル以外のアサイン。同じイベントで複数日ある場合は、その日数ぶん数えます。並びは「{{ $sort === 'hire' ? '社歴順（IKUSAで働き始めた年月が古い人が上・未入力は下）' : '出勤数が多い順' }}」。</p></div>
@endif

@endsection
