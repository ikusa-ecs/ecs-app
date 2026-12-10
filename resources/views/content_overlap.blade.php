@extends('layouts.app')
@section('title', 'コンテンツのかぶり')
@section('h1', 'コンテンツのかぶり')
{{-- ⚠ 下に @php〜@endphp のかたまりがあるので、ここも1行の @php(...) にしない（Blade が最初の @php から @endphp までを1つと読んで壊れる）。 --}}
@php
  $active = 'content_overlap';
@endphp

@push('head')
<style>
  .co-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 12px; }
  .co-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 12px; }
  .co-bar .co-month { font-size: 16px; font-weight: 700; color: var(--ink); }
  .co-btn { display: inline-block; text-decoration: none; font-size: 13px; padding: 5px 12px; border-radius: 8px; border: 1px solid var(--line); background: var(--panel); color: var(--ink); cursor: pointer; }
  .co-btn.on { background: var(--brand); border-color: var(--brand); color: #fff; }
  .co-seg { display: inline-flex; gap: 4px; flex-wrap: wrap; }
  .co-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--line); margin: 4px 0 14px; }
  .co-tabs button { font: inherit; font-size: 13.5px; padding: 7px 16px; border: 1px solid var(--line); border-bottom: none; border-radius: 8px 8px 0 0; background: var(--surface-2); color: var(--muted); cursor: pointer; }
  .co-tabs button.on { background: var(--panel); color: var(--ink); font-weight: 700; }
  .co-pane[hidden] { display: none; }
  .co-sec { margin: 0 0 18px; }
  .co-sec h3 { font-size: 14px; margin: 0 0 8px; color: var(--ink); }
  .co-empty { background: var(--panel); border: 1px dashed var(--line); border-radius: 10px; padding: 18px; font-size: 13px; color: var(--muted); }
  .co-card { background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-left: 5px solid var(--warn); border-radius: 10px; padding: 10px 12px; margin: 0 0 10px; }
  .co-card.is-cross { border-left-color: var(--info-line); }
  .co-head { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; font-size: 13.5px; }
  .co-when { font-weight: 700; }
  .co-count { font-weight: 700; color: var(--danger-ink); }
  .co-office { font-size: 11.5px; color: var(--muted); }
  .co-badge { font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 999px; border: 1px solid; white-space: nowrap; }
  .co-badge.inner { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
  .co-badge.cross { background: var(--info-soft); color: var(--info-ink); border-color: var(--info-line); }
  .co-badge.small { font-size: 10.5px; padding: 0 6px; }
  .co-items { list-style: none; margin: 8px 0 0; padding: 0; font-size: 13px; }
  .co-items li { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: baseline; padding: 3px 0; border-top: 1px dashed var(--line); }
  .co-items li.other { color: var(--muted); }
  .co-d { min-width: 74px; font-variant-numeric: tabular-nums; }
  .co-client { font-size: 12px; color: var(--muted); }
  .co-meta { font-size: 12px; color: var(--ink); white-space: nowrap; }
  .co-set { font-weight: 700; }
  /* カレンダー */
  .co-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 3px; }
  .co-cal .dow { font-size: 11.5px; text-align: center; color: var(--muted); padding: 2px 0; }
  .co-cell { min-height: 74px; background: var(--panel); border: 1px solid var(--line); border-radius: 6px; padding: 3px 4px; font-size: 11px; color: var(--ink); text-align: left; font: inherit; display: flex; flex-direction: column; gap: 2px; overflow: hidden; }
  .co-cell.blank { background: transparent; border-color: transparent; }
  .co-cell .n { font-size: 12px; font-weight: 700; }
  .co-cell.sun .n { color: var(--danger); }
  .co-cell.sat .n { color: var(--info-ink); }
  .co-cell.has { cursor: pointer; background: var(--warn-soft); border-color: var(--warn-line); }
  .co-cell.has.only-cross { background: var(--info-soft); border-color: var(--info-line); }
  .co-cell.sel { outline: 2px solid var(--brand); }
  .co-chip { font-size: 10.5px; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .co-chip.cross { color: var(--info-ink); }
  .co-chip.inner { color: var(--warn-ink); font-weight: 700; }
  .co-sub { font-size: 10px; line-height: 1.2; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .co-detail { margin-top: 14px; }
  .co-detail h3 { font-size: 14px; margin: 0 0 8px; }
  .co-detail-box[hidden] { display: none; }
  @media (max-width: 640px) {
    .co-cell { min-height: 52px; padding: 2px; }
    .co-chip, .co-sub { display: none; }
    .co-cell .mark { font-size: 10.5px; font-weight: 700; color: var(--danger-ink); }
  }
  @media (min-width: 641px) { .co-cell .mark { display: none; } }
</style>
@endpush

@section('content')
@php
  // リンクを作る（月・幅・タブ・拠点を引き継ぐ）。⚠ 拠点は URL の ?office= をそのまま（全拠点は all）。
  $coOffice = (string) request()->query('office', '');
  $coUrl = function (array $over = []) use ($ym, $days, $view, $coOffice) {
      $q = array_merge(['month' => $ym, 'span' => $days === \App\Support\ContentOverlap::SAME_DAY ? '1' : '5', 'view' => $view, 'office' => $coOffice], $over);

      return '/content-overlap?' . http_build_query(array_filter($q, fn ($v) => $v !== '' && $v !== null));
  };
  $coGap = $days - 1;
@endphp

  <p class="co-intro">
    <b>同じコンテンツ（道具）を使う案件が近い日に重なっていないか</b>を、月ごとに見る画面です。道具の取り合い・移動の準備に気づくために使います。<br>
    いまは<b>{{ $days === \App\Support\ContentOverlap::SAME_DAY ? '同じ日だけ' : '日付の差が'.$coGap.'日以内' }}</b>をかぶりとして出しています。
    <span class="co-badge inner">拠点内</span>＝同じ拠点の案件どうし／<span class="co-badge cross">他拠点とも</span>＝ほかの拠点にも同じコンテンツの案件があります。
    運動会・NEW運動会・戦国運動会・防災運動会は同じ道具なので1つにまとめて数えます。同じ会社の案件どうしだけなら出しません。各案件にD（SDがいればSDも）・人数・チーム数と、その案件のほかのコンテンツ（＋○○）も出ます。キャンセル・下書き・完了の案件は出しません。
  </p>

  @include('partials.office_switch')

  <div class="co-bar">
    <a class="co-btn co-nav" href="{{ $coUrl(['month' => $prevYm]) }}">◀ 前の月</a>
    <span class="co-month">{{ $ymLabel }}</span>
    <a class="co-btn co-nav" href="{{ $coUrl(['month' => $nextYm]) }}">次の月 ▶</a>
    <span class="co-seg">
      <a class="co-btn co-nav {{ $days !== \App\Support\ContentOverlap::SAME_DAY ? 'on' : '' }}" href="{{ $coUrl(['span' => '5']) }}">{{ \App\Support\ContentOverlap::DEFAULT_DAYS }}日以内（標準）</a>
      <a class="co-btn co-nav {{ $days === \App\Support\ContentOverlap::SAME_DAY ? 'on' : '' }}" href="{{ $coUrl(['span' => '1']) }}">同じ日だけ</a>
    </span>
  </div>

  <div class="co-tabs" role="tablist">
    <button type="button" data-co-tab="list" class="{{ $view === 'list' ? 'on' : '' }}">一覧（{{ $groupCount }}）</button>
    <button type="button" data-co-tab="cal" class="{{ $view === 'cal' ? 'on' : '' }}">カレンダー</button>
  </div>

  {{-- 一覧：かぶりのまとまりだけを日付順に。全拠点のときは拠点ごと。 --}}
  <div class="co-pane" id="coPaneList" @if ($view !== 'list') hidden @endif>
    @if (! $sections)
      <div class="co-empty">この月はコンテンツのかぶりはありません。</div>
    @endif
    @foreach ($sections as $s)
      <div class="co-sec">
        @if ($showOffice)<h3>{{ $s['office'] }}（{{ count($s['groups']) }}）</h3>@endif
        @foreach ($s['groups'] as $g)
          @include('partials.content_overlap_group', ['g' => $g, 'office' => $s['office'], 'showOffice' => false, 'canSeeAll' => $canSeeAll])
        @endforeach
      </div>
    @endforeach
  </div>

  {{-- カレンダー：かぶりに入っている案件の日に印。日を押すと下に中身が出る。 --}}
  <div class="co-pane" id="coPaneCal" @if ($view !== 'cal') hidden @endif>
    <div class="co-cal">
      @foreach (['月', '火', '水', '木', '金', '土', '日'] as $w)<div class="dow">{{ $w }}</div>@endforeach
      @foreach ($cells as $c)
        @if (! $c)
          <div class="co-cell blank"></div>
        @else
          @php
            $coList = $byDay[$c['ymd']] ?? [];
            $coInner = false;
            foreach ($coList as $coX) {
                $coInner = $coInner || $coX['group']['inner'];
            }
          @endphp
          <div class="co-cell {{ $c['dow'] === 0 ? 'sun' : '' }} {{ $c['dow'] === 6 ? 'sat' : '' }} {{ $coList ? 'has' : '' }} {{ $coList && ! $coInner ? 'only-cross' : '' }}"
               @if ($coList) data-co-day="{{ $c['ymd'] }}" role="button" tabindex="0" @endif>
            <span class="n">{{ $c['day'] }}</span>
            @if ($coList)
              <span class="mark">⚠{{ count($coList) }}種</span>
              @foreach (array_slice($coList, 0, 3) as $x)
                {{-- ⚠ 件数は「その日の件数」と「まとまり全体（期間）の件数」を分けて書く。
                     全体の件数だけだと「1日に4件かぶってる！？」と読まれる（小沼さん 12/10）。 --}}
                @php
                  $coDayN = count(array_filter($x['group']['items'], fn ($i) => $i['ymd'] === $c['ymd']));
                  $coSpan = \Illuminate\Support\Carbon::parse($x['group']['from'])->format('n/j') . '〜' . \Illuminate\Support\Carbon::parse($x['group']['to'])->format('n/j');
                @endphp
                <span class="co-chip {{ $x['group']['inner'] ? 'inner' : 'cross' }}" title="{{ $x['group']['label'] }}：この日{{ $coDayN }}件（{{ $coSpan }}で計{{ $x['group']['count'] }}件）">@if ($showOffice){{ $x['office'] }} @endif{{ $x['group']['label'] }}</span>
                <span class="co-sub"><b>この日{{ $coDayN }}件</b>・前後で計{{ $x['group']['count'] }}件</span>
              @endforeach
              @if (count($coList) > 3)<span class="co-chip">ほか{{ count($coList) - 3 }}</span>@endif
            @endif
          </div>
        @endif
      @endforeach
    </div>

    <div class="co-detail">
      <p class="co-intro" id="coDetailHint">印のある日を押すと、その日のかぶりがここに出ます。</p>
      @foreach ($byDay as $ymd => $list)
        <div class="co-detail-box" data-co-detail="{{ $ymd }}" hidden>
          <h3>{{ \App\Http\Controllers\ContentOverlapController::dayLabel($ymd) }} のかぶり</h3>
          @foreach ($list as $x)
            @include('partials.content_overlap_group', ['g' => $x['group'], 'office' => $x['office'], 'showOffice' => $showOffice, 'canSeeAll' => $canSeeAll])
          @endforeach
        </div>
      @endforeach
    </div>
  </div>

<script>
(function () {
  // タブの切り替え。URL の ?view= と、月・幅のリンクにも今のタブを引き継ぐ（開き直しても同じタブ）。
  var tabs = document.querySelectorAll('[data-co-tab]');
  function showTab(name) {
    try {
      tabs.forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-co-tab') === name); });
      document.getElementById('coPaneList').hidden = name !== 'list';
      document.getElementById('coPaneCal').hidden = name !== 'cal';
      var u = new URL(location.href);
      u.searchParams.set('view', name);
      history.replaceState(null, '', u.toString());
      document.querySelectorAll('a.co-nav, .office-switch a').forEach(function (a) {
        var v = new URL(a.href, location.href);
        v.searchParams.set('view', name);
        a.href = v.pathname + v.search;
      });
    } catch (e) { console.error(e); }
  }
  tabs.forEach(function (b) { b.addEventListener('click', function () { showTab(b.getAttribute('data-co-tab')); }); });

  // カレンダーの日を押す → その日の中身だけ出す。
  function showDay(ymd) {
    try {
      document.querySelectorAll('[data-co-day]').forEach(function (c) { c.classList.toggle('sel', c.getAttribute('data-co-day') === ymd); });
      document.querySelectorAll('[data-co-detail]').forEach(function (d) { d.hidden = d.getAttribute('data-co-detail') !== ymd; });
      var hint = document.getElementById('coDetailHint');
      if (hint) hint.hidden = true;
      var box = document.querySelector('[data-co-detail="' + ymd + '"]');
      if (box) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (e) { console.error(e); }
  }
  document.querySelectorAll('[data-co-day]').forEach(function (c) {
    c.addEventListener('click', function () { showDay(c.getAttribute('data-co-day')); });
    c.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); showDay(c.getAttribute('data-co-day')); } });
  });
})();
</script>
@endsection
