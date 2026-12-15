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
  .co-badge.goods-use { background: var(--panel); color: var(--ink); border: 1px solid var(--line); font-weight: 700; }
  .co-goods-all { display: inline; margin-left: 4px; }
  .co-goods-all summary { display: inline; cursor: pointer; color: var(--brand-dark, #7a4b23); text-decoration: underline; }
  .co-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--line); margin: 4px 0 14px; }
  .co-tabs button { font: inherit; font-size: 13.5px; padding: 7px 16px; border: 1px solid var(--line); border-bottom: none; border-radius: 8px 8px 0 0; background: var(--surface-2); color: var(--muted); cursor: pointer; }
  .co-tabs button.on { background: var(--panel); color: var(--ink); font-weight: 700; }
  .co-pane[hidden] { display: none; }
  .co-sec { margin: 0 0 18px; }
  .co-sec h3 { font-size: 14px; margin: 0 0 8px; color: var(--ink); }
  .co-empty { background: var(--panel); border: 1px dashed var(--line); border-radius: 10px; padding: 18px; font-size: 13px; color: var(--muted); }
  .co-card { background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-left: 5px solid var(--warn); border-radius: 10px; padding: 10px 12px; margin: 0 0 10px; }
  .co-card.is-cross { border-left-color: var(--info-line); }
  /* 物品のかぶり（別のコンテンツ・2026-12-14）：左の帯を点線にして、同じコンテンツのかぶりと見分ける */
  .co-card.is-goods { border-left-style: dashed; }
  .co-badge.goods { background: var(--brand-soft); color: var(--brand-ink); border-color: var(--brand); }
  .co-goods { font-size: 12.5px; margin-top: 6px; color: var(--ink); }
  .co-goods b { color: var(--muted); font-weight: 700; }
  .co-subh { font-size: 13px; margin: 14px 0 6px; color: var(--ink); }
  .co-subh small { font-weight: 400; color: var(--muted); }
  .co-chip.goods { font-style: italic; }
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
  /* 調整メモ（2026-12-10 小沼さん）：要調整＝目立たせる／調整済み＝薄く＋✓ */
  .co-badge.adj { background: var(--danger-soft); color: var(--danger-ink); border-color: var(--danger-line); }
  .co-badge.done { background: var(--ok-soft); color: var(--ok-ink); border-color: var(--ok-line); }
  .co-card.has-adj { box-shadow: 0 0 0 2px var(--danger-line) inset; }
  .co-items li.co-done > :not(.co-note):not(.co-st) { opacity: .55; }
  .co-note { flex: 1 0 100%; font-size: 12px; }
  .co-note-sum { color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .co-note-sum[hidden] { display: none; }
  .co-note-by { color: var(--muted); font-size: 11px; }
  .co-note-edit summary { cursor: pointer; color: var(--muted); font-size: 12px; width: max-content; }
  .co-note-form { display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: flex-start; padding: 6px 0 4px; }
  .co-note-form label { display: flex; flex-direction: column; gap: 2px; font-size: 11.5px; color: var(--muted); }
  .co-note-form input, .co-note-form textarea, .co-note-form select { font: inherit; font-size: 13px; color: var(--ink); background: var(--panel); border: 1px solid var(--line); border-radius: 6px; padding: 4px 6px; }
  .co-note-form input { width: 220px; max-width: 100%; }
  .co-note-form textarea { width: 300px; max-width: 100%; }
  .co-note-msg { font-size: 11.5px; align-self: center; color: var(--ok-ink); }
  .co-note-msg.err { color: var(--danger-ink); font-weight: 700; }
  .co-cell .adj { font-size: 10.5px; font-weight: 700; color: var(--danger-ink); background: var(--danger-soft); border: 1px solid var(--danger-line); border-radius: 4px; padding: 0 3px; width: max-content; max-width: 100%; white-space: nowrap; overflow: hidden; }
  @media (max-width: 640px) {
    .co-cell { min-height: 52px; padding: 2px; }
    .co-cell .adj { font-size: 9.5px; padding: 0 2px; }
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
    運動会・NEW運動会・戦国運動会・防災運動会は同じ道具なので1つにまとめて数えます。
    <span class="co-badge goods">同じ物品</span>＝コンテンツはちがうけれど、物品マスタで同じ物品（刀・のぼり・テントなど）を使う案件です（「同じ物品・別のコンテンツ」のタブに出ます）。椅子・机・音響などどこにでもある物は数えません。同じ会社の案件どうしだけなら出しません。各案件にD（SDがいればSDも）・人数・チーム数と、その案件のほかのコンテンツ（＋○○）も出ます。キャンセル・下書き・完了の案件と、<b>今日より前の案件</b>は出しません。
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

  @php
    // 一覧を「同じコンテンツ」と「同じ物品（別のコンテンツ）」のタブに分ける（2026-12-15 小沼さん「同じページでタブを分ける感じに」）。
    $coSplit = function (bool $goods) use ($sections) {
        $out = [];
        foreach ($sections as $s) {
            $gs = array_values(array_filter($s['groups'], fn ($g) => (($g['kind'] ?? '') === 'goods') === $goods));
            if ($gs) { $out[] = ['office' => $s['office'], 'groups' => $gs]; }
        }
        return $out;
    };
    $coPanes = [
        'list' => ['sections' => $coSplit(false), 'empty' => 'この月は、同じコンテンツのかぶりはありません。'],
        'goods' => ['sections' => $coSplit(true), 'empty' => 'この月は、同じ物品を使うかぶり（別のコンテンツ）はありません。'],
    ];
    $coCount = fn (string $k) => array_sum(array_map(fn ($s) => count($s['groups']), $coPanes[$k]['sections']));
  @endphp
  <div class="co-tabs" role="tablist">
    <button type="button" data-co-tab="list" class="{{ $view === 'list' ? 'on' : '' }}">同じコンテンツ（{{ $coCount('list') }}）</button>
    <button type="button" data-co-tab="goods" class="{{ $view === 'goods' ? 'on' : '' }}">同じ物品・別のコンテンツ（{{ $coCount('goods') }}）</button>
    <button type="button" data-co-tab="cal" class="{{ $view === 'cal' ? 'on' : '' }}">カレンダー</button>
  </div>

  {{-- 一覧：かぶりのまとまりだけを日付順に。全拠点のときは拠点ごと。同じコンテンツ／同じ物品（別のコンテンツ）でタブを分ける。 --}}
  @foreach ($coPanes as $coKey => $coPane)
  <div class="co-pane" id="{{ $coKey === 'list' ? 'coPaneList' : 'coPaneGoods' }}" @if ($view !== $coKey) hidden @endif>
    @if ($coKey === 'goods')
      <p class="co-intro" style="margin-top:0;">コンテンツはちがうけれど、物品マスタで同じ物品（刀・のぼり・テントなど）を使う案件です。</p>
    @endif
    @if (! $coPane['sections'])
      <div class="co-empty">{{ $coPane['empty'] }}</div>
    @endif
    @foreach ($coPane['sections'] as $s)
      <div class="co-sec">
        @if ($showOffice)<h3>{{ $s['office'] }}（{{ count($s['groups']) }}）</h3>@endif
        @foreach ($s['groups'] as $g)
          @include('partials.content_overlap_group', ['g' => $g, 'office' => $s['office'], 'showOffice' => false, 'canSeeAll' => $canSeeAll])
        @endforeach
      </div>
    @endforeach
  </div>
  @endforeach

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
            // その日に「要調整」の案件があるか（調整メモ・2026-12-10 小沼さん）。
            $coAdjDay = false;
            foreach ($coList as $coX) {
                $coInner = $coInner || $coX['group']['inner'];
                foreach ($coX['group']['items'] as $coI) {
                    if ($coI['ymd'] === $c['ymd'] && (($notes[$coI['id']]['status'] ?? '') === '要調整')) {
                        $coAdjDay = true;
                    }
                }
            }
          @endphp
          <div class="co-cell {{ $c['dow'] === 0 ? 'sun' : '' }} {{ $c['dow'] === 6 ? 'sat' : '' }} {{ $coList ? 'has' : '' }} {{ $coList && ! $coInner ? 'only-cross' : '' }}"
               @if ($coList) data-co-day="{{ $c['ymd'] }}" role="button" tabindex="0" @endif>
            <span class="n">{{ $c['day'] }}</span>
            @if ($coList)
              <span class="mark">⚠{{ count($coList) }}種</span>
              @if ($coAdjDay)<span class="adj" data-co-adj-day>要調整</span>@endif
              @foreach (array_slice($coList, 0, 3) as $x)
                {{-- ⚠ 件数は「その日の件数」と「まとまり全体（期間）の件数」を分けて書く。
                     全体の件数だけだと「1日に4件かぶってる！？」と読まれる（小沼さん 12/10）。 --}}
                @php
                  $coDayN = count(array_filter($x['group']['items'], fn ($i) => $i['ymd'] === $c['ymd']));
                  $coSpan = \Illuminate\Support\Carbon::parse($x['group']['from'])->format('n/j') . '〜' . \Illuminate\Support\Carbon::parse($x['group']['to'])->format('n/j');
                @endphp
                <span class="co-chip {{ $x['group']['inner'] ? 'inner' : 'cross' }} {{ ($x['group']['kind'] ?? '') === 'goods' ? 'goods' : '' }}" title="{{ ($x['group']['kind'] ?? '') === 'goods' ? '同じ物品：' : '' }}{{ $x['group']['label'] }}：この日{{ $coDayN }}件（{{ $coSpan }}で計{{ $x['group']['count'] }}件）">@if ($showOffice){{ $x['office'] }} @endif{{ ($x['group']['kind'] ?? '') === 'goods' ? '物品：' : '' }}{{ $x['group']['label'] }}</span>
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
  // 調整メモの保存先と CSRF（都度保存で使う）。
  window.ECS_CSRF = @json(csrf_token());

  // タブの切り替え。URL の ?view= と、月・幅のリンクにも今のタブを引き継ぐ（開き直しても同じタブ）。
  var tabs = document.querySelectorAll('[data-co-tab]');
  function showTab(name) {
    try {
      tabs.forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-co-tab') === name); });
      document.getElementById('coPaneList').hidden = name !== 'list';
      document.getElementById('coPaneGoods').hidden = name !== 'goods';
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

  // 調整メモ（案件ごと・2026-12-10 小沼さん）。保存ボタンは無く、入力をやめたら（change）その案件の3つをまとめて保存する。
  // 同じ案件は一覧とカレンダーの中身（や別のまとまり）に何回も出るので、保存できたら同じ案件の行を全部そろえる。
  // ⚠ カード見出しの「要調整N件」・カレンダーのマスの印は、開き直したときに出る（ここでは行だけ直す）。
  function coEsc(t) {
    return String(t == null ? '' : t).replace(/[&<>"']/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]; });
  }
  function coPaint(pid, n, from) {
    document.querySelectorAll('li[data-co-pid]').forEach(function (li) {
      try {
        if (li.getAttribute('data-co-pid') !== pid) return;
        var st = n ? (n.status || '') : '';
        li.classList.toggle('co-done', st === '調整済み');
        var stBox = li.querySelector('[data-co-st]');
        if (stBox) stBox.innerHTML = st === '要調整' ? '<span class="co-badge adj">要調整</span>' : (st === '調整済み' ? '<span class="co-badge done">✓調整済み</span>' : '');
        var sum = li.querySelector('[data-co-sum]');
        if (sum) {
          var h = '';
          if (n && n.items) h += '<b>物品：</b>' + coEsc(n.items) + '　';
          if (n && n.note) h += '<b>メモ：</b>' + coEsc(n.note);
          if (h && (n.by || n.at)) h += ' <span class="co-note-by">（' + coEsc(n.by) + ' ' + coEsc(n.at) + '）</span>';
          sum.innerHTML = h;
          sum.hidden = h === '';
        }
        // ほかの場所に出ている同じ案件の入力欄も同じ値に（自分が打っている欄はそのまま）。
        if (li !== from) {
          li.querySelectorAll('[data-co-f]').forEach(function (f) {
            var k = f.getAttribute('data-co-f');
            f.value = n ? (n[k] || '') : '';
          });
        }
      } catch (e) { console.error(e); }
    });
  }
  function coSave(li) {
    var msg = li.querySelector('[data-co-msg]');
    var body = { project_id: li.getAttribute('data-co-pid') };
    li.querySelectorAll('[data-co-f]').forEach(function (f) { body[f.getAttribute('data-co-f')] = f.value; });
    if (msg) { msg.classList.remove('err'); msg.textContent = '保存中…'; }
    fetch('/content-overlap/note', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF, 'Accept': 'application/json' },
      body: JSON.stringify(body)
    })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }).then(function (j) { j = j || {}; if (!r.ok && !j.message) j.message = r.status === 403 ? 'この案件のメモは書けません。' : (r.status === 422 ? '入力の形がちがいます。' : ''); if (!r.ok) j.ok = false; return j; }); })
      .then(function (res) {
        if (!(res && res.ok)) {
          if (msg) { msg.classList.add('err'); msg.textContent = '保存できませんでした。' + (res && res.message ? res.message : ''); }
          return;
        }
        coPaint(body.project_id, res.cleared ? null : res.note, li);
        if (msg) { msg.textContent = res.cleared ? '空にしました' : '保存しました'; setTimeout(function () { if (msg.textContent !== '保存中…') msg.textContent = ''; }, 2500); }
      })
      .catch(function () { if (msg) { msg.classList.add('err'); msg.textContent = '通信エラーで保存できませんでした。'; } });
  }
  document.querySelectorAll('li[data-co-pid] [data-co-f]').forEach(function (f) {
    try {
      f.addEventListener('change', function () {
        try { coSave(f.closest('li[data-co-pid]')); } catch (e) { console.error(e); }
      });
    } catch (e) { console.error(e); }
  });
})();
</script>
@endsection
