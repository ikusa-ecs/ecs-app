@extends('layouts.app')
@section('title', 'Salesforce受信箱')
@section('h1', 'Salesforce受信箱')
@php($active = 'sf_inbox')

{{-- Salesforceの商談の受信箱（2026-11-16）。
     ⚠ 届いただけでは案件は1文字も変わらない。「案件として登録」を押したときだけ案件が1件できる。
     ⚠ 見送りは消さずに残す。下見の読み替えは App\Support\SfOpportunityMap（登録と同じもの）。
     ⚠ 画面で計算しない＝値はコントローラで作って渡す（Bladeの罠よけ）。 --}}

@push('head')
<style>
  .si-wrap { max-width: 1000px; }
  .si-lead { font-size: 13px; color: var(--muted); line-height: 1.8; margin: 0 0 14px; }
  .si-lead b { color: var(--ink); }
  .si-flash { border-radius: 10px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; line-height: 1.8; border: 1px solid var(--line); }
  .si-flash.ok { background: var(--ok-soft); color: var(--ok-ink); }
  .si-flash.err { background: var(--danger-soft); color: var(--danger-ink, #b91c1c); font-weight: 700; }
  .si-flash.warn { background: var(--warn-soft); color: var(--warn-ink); }
  .si-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px; }
  .si-tabs a { font-size: 12.5px; padding: 5px 11px; border: 1px solid var(--line); border-radius: 999px; color: var(--ink); text-decoration: none; background: var(--panel); }
  .si-tabs a.on { background: var(--brand-soft); border-color: var(--brand); font-weight: 700; }
  .si-card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; margin-bottom: 14px; }
  .si-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: baseline; margin-bottom: 8px; }
  .si-title { font-size: 14.5px; font-weight: 700; color: var(--ink); }
  .si-sub { font-size: 11.5px; color: var(--muted); }
  .si-badge { display: inline-block; font-size: 11.5px; padding: 2px 8px; border-radius: 999px; white-space: nowrap; background: var(--surface-2); color: var(--muted); }
  .si-badge.sample { background: var(--warn-soft); color: var(--warn-ink); font-weight: 700; }
  .si-badge.waiting { background: var(--brand-soft); color: var(--ink); font-weight: 700; }
  .si-badge.registered { background: var(--ok-soft); color: var(--ok-ink); }
  table.si-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 8px; }
  table.si-table th, table.si-table td { border: 1px solid var(--line); padding: 6px 9px; text-align: left; vertical-align: top; }
  table.si-table th { background: var(--surface-2); font-size: 12px; width: 120px; white-space: nowrap; }
  .si-red { color: var(--danger-ink, #b91c1c); font-weight: 700; }
  .si-dim { color: var(--muted); }
  .si-unmatched { display: inline-block; margin: 2px 4px 2px 0; padding: 2px 8px; border-radius: 6px; background: var(--danger-soft); color: var(--danger-ink, #b91c1c); font-weight: 700; font-size: 12.5px; }
  .si-content { display: inline-block; margin: 2px 4px 2px 0; padding: 2px 8px; border-radius: 6px; background: var(--ok-soft); color: var(--ok-ink); font-size: 12.5px; }
  .si-warn { background: var(--warn-soft); color: var(--warn-ink); border-radius: 8px; padding: 8px 10px; font-size: 12.5px; line-height: 1.7; margin-bottom: 8px; }
  .si-warn ul { margin: 0; padding-left: 18px; }
  .si-ops { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 13px; }
  .si-ops select { padding: 5px 8px; border: 1px solid var(--line); border-radius: 6px; background: var(--panel); color: var(--ink); }
  .si-search { margin: 0 0 12px; }
  .si-search input[type=search] { flex: 1 1 260px; max-width: 420px; padding: 7px 10px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-size: 13px; }
  .si-group { font-size: 14px; font-weight: 700; color: var(--ink); margin: 18px 0 8px; }
  .si-empty { font-size: 13px; color: var(--muted); line-height: 1.9; }
</style>
@endpush

@section('content')
<div class="si-wrap">
  <p class="si-lead">
    Salesforceの商談は、<b>まずこの受信箱に入ります。</b>入っただけでは、ECSの案件は何も変わりません。<br>
    1件ずつ「ECSに入れるとこうなる」を見て、<b>「案件として登録」</b>か<b>「見送り」</b>を選んでください。見送りにしても消えずに残ります。<br>
    {{-- 営業さん向けの案内（2026-12-04 小沼さん）。自分の商談はマイページにもまとまっていて、同じ登録・見送りができる。 --}}
    📌 <b>ご自身が担当の商談は、<a href="/mypage">マイページ</a>にまとまっています。</b>マイページでも同じ作業（案件として登録・見送り・カレンダーやドライブのフォルダ作成）ができます。<br>
    🙋 <b>Salesforceの所有者が自分になっていない商談も、ここから登録できます。</b>「✏ 編集」で営業担当を自分に変えて保存してから、「案件として登録」を押してください。<br>
    <span class="si-sub">※ Salesforceは5分おきに自動で読みに行きます（朝5時は全部読み直し）。</span>
  </p>

  {{-- 最後に自動で読んだときの結果（2026-12-01）。時刻が進んでいなければ、自動の読み取りが止まっている。 --}}
  @if ($lastRun === null)
    <div class="si-flash warn">Salesforceを最後に読んだ時刻が、まだありません。<b>ECSを更新（デプロイ）した直後は、5分ほどこの表示になることがあります。</b>届いている商談は消えていません。少し待ってから開き直してください。<br>10分以上たっても変わらないときは、自動の読み取りが止まっているか、鍵が未設定です。担当に知らせてください。</div>
  @elseif ($lastRun['status'] === 'ok')
    <div class="si-flash ok">最後に読んだ時刻：{{ $lastRun['at']->format('n/j H:i') }}　✅ {{ $lastRun['message'] }}</div>
  @else
    <div class="si-flash err">最後に読んだ時刻：{{ $lastRun['at']->format('n/j H:i') }}　❌ {{ $lastRun['message'] }}</div>
  @endif

  {{-- 項目を1つずつ確かめる（2026-12-02）。ふだんのエラーは1つ目の項目しか出ないので、読めない項目をまとめて出す。 --}}
  @if ($isManager && $lastRun !== null && $lastRun['status'] !== 'ok')
    <form method="post" action="/sf-inbox/check-fields" style="margin:-6px 0 14px;">
      @csrf
      <button type="submit" class="btn sm">読めない項目を全部しらべる</button>
      <span class="si-sub">　1項目ずつSalesforceに聞いて、読めない項目をまとめて出します（読むだけ・20秒ほど）。</span>
    </form>
  @endif
  @if (is_array(session('field_check')))
    @php($ng = collect(session('field_check'))->where('ok', false))
    @if ($ng->isEmpty())
      <div class="si-flash ok">✅ 項目は全部読めました（{{ count(session('field_check')) }}項目）。次の自動の読み取り（5分以内）で緑になるはずです。</div>
    @else
      <div class="si-flash err">
        読めない項目：{{ $ng->count() }}件（全{{ count(session('field_check')) }}項目中）<br>
        @foreach ($ng as $r)
          ・{{ $r['field'] }}　<span style="font-weight:400;">{{ $r['message'] }}</span><br>
        @endforeach
      </div>
    @endif
  @endif

  @if (session('status'))
    <div class="si-flash ok">{{ session('status') }}@if (session('folder_url')) @if (str_starts_with(session('folder_url'), '/project-form'))<a href="{{ session('folder_url') }}" style="font-weight:700; margin-left:6px;">📁 フォルダを作る</a>@else<a href="{{ session('folder_url') }}" target="_blank" rel="noopener noreferrer" style="font-weight:700; margin-left:6px;">📁 フォルダを開く</a>@endif @endif</div>
  @endif
  @if (session('error'))
    <div class="si-flash err">{{ session('error') }}</div>
  @endif
  @if ($pendingProducts > 0)
    <div class="si-flash warn">
      Salesforceの商品のうち <b>{{ $pendingProducts }}件</b> は、まだECSのどのコンテンツか決まっていません（赤く「未対応」と出ます）。
      @if ($isManager)<a href="/sf-products">Salesforce商品の対応表</a>@else 管理者が「Salesforce商品の対応表」@endif で決めると、ここにコンテンツ名で出るようになります。
    </div>
  @endif

  {{-- 拠点の切替（2026-11-20）。はじめは自分の拠点。拠点が分からない商談は、どの拠点を選んでも上にまとめて出る。 --}}
  @include('partials.office_switch')

  {{-- 案件名で探す（2026-12-22 小沼さん）。どのタブにあるか分からなくても見つかるように「ぜんぶ」のタブで探す。 --}}
  <form method="get" action="/sf-inbox" class="si-ops si-search" role="search">
    <input type="hidden" name="show" value="all"><input type="hidden" name="office" value="{{ $officeParam }}">
    <input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="案件名・企業名・コンテンツ名で探す" aria-label="案件名を探す">
    <button class="btn sm primary" type="submit">🔍 探す</button>
    @if ($q !== '')
      <a class="btn sm" href="/sf-inbox?office={{ urlencode($officeParam) }}">やめる</a>
      <span class="si-sub">「{{ $q }}」に合う商談：{{ $counts['all'] }}件（登録ずみ・見送りも入っています）</span>
    @endif
  </form>

  <div class="si-tabs">
    {{-- 取り込み待ちは「確定・Aヨミ」と「B・Cヨミ」に分ける（2026-12-04 小沼さん）。ヨミが分からない商談は B・C のほうに出る。 --}}
    @foreach (['waiting_a' => '取り込み待ち：確定・Aヨミ', 'waiting_bc' => '取り込み待ち：B・Cヨミ', 'registered' => '登録ずみ', 'skipped' => '見送り', 'all' => 'ぜんぶ'] as $key => $label)
      {{-- ⚠ タブを押しても見ている拠点が変わらないように office を付ける（全拠点は all）。 --}}
      <a class="{{ $show === $key ? 'on' : '' }}" href="/sf-inbox?show={{ $key }}&amp;office={{ urlencode($officeParam) }}{{ $q !== '' ? '&q='.urlencode($q) : '' }}">{{ $label }}（{{ $counts[$key] }}）</a>
    @endforeach
  </div>

  @if ($rows->isEmpty() && $unknownRows->isEmpty())
    <div class="si-card"><p class="si-empty">@if ($q !== '')「{{ $q }}」に合う商談は、ここにはありません。{{ $counts['all'] > 0 ? '上の「ぜんぶ」のタブを見てください。' : '言葉を短くして探してみてください（例：会社名の一部）。ほかの拠点の商談は出ません。' }}@else ここに出す商談はありません。@endif</p></div>
  @endif

  {{-- 選んだ商談をまとめて登録（2026-12-04 小沼さん）。カードの左のチェックがこのフォームに入る（form="sfBulk"）。
       1件ずつ「案件として登録」と同じ道を通す。拠点は各カードで選んでいる拠点をJSで付けて送る（partials/sf_inbox_js）。 --}}
  @if ($isManager && $rows->concat($unknownRows)->contains(fn ($r) => $r['item']->status === 'waiting' && $r['p']))
    <form method="POST" action="/sf-inbox/bulk-register" id="sfBulk" class="sfx-bulk" data-sfx-keep-scroll data-sfx-bulk>
      @csrf
      <input type="hidden" name="show" value="{{ $show }}"><input type="hidden" name="view_office" value="{{ $officeParam }}"><input type="hidden" name="q" value="{{ $q }}">
      <span class="sfx-confirm">
        <button class="btn sm primary" type="submit" data-sfx-ask data-sfx-bulk-btn>選んだものを案件として登録（<span data-sfx-bulk-count>0</span>件）</button>
        <span class="sfx-ask" hidden>選んだ商談を登録しますか？ <button class="btn sm primary" type="submit" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
      </span>
      {{-- 選んだものをまとめて見送り（控えめな見た目・その場で確認。送り先だけ formaction で変える）。 --}}
      <span class="sfx-confirm">
        <button class="btn sm sfx-skip" type="submit" formaction="/sf-inbox/bulk-skip" data-sfx-ask>選んだものを見送り（<span data-sfx-bulk-count>0</span>件）</button>
        <span class="sfx-ask" hidden>選んだ商談を見送りますか？ <button class="btn sm" type="submit" formaction="/sf-inbox/bulk-skip" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
      </span>
      @if ($gcal['calendar'] ?? false)
        <label><input type="checkbox" name="with_calendar" value="1" checked> 📅 カレンダーにも入れる</label>
      @endif
      @if ($gcal['drive'] ?? false)
        <label><input type="checkbox" name="with_folder" value="1" checked> 📁 ドライブのフォルダも作る</label><span style="font-size:11.5px;color:var(--muted);">（登録のあと、作る予定とフォルダを一覧で確かめてから作ります）</span>
      @endif
      <span class="si-sub">各カードの左のチェックで選びます。拠点は各カードで選んでいる拠点です（拠点が要確認の商談はできません）。</span>
    </form>
  @endif

  {{-- 拠点が分からない商談を先に、そのあと選んだ拠点の商談。 --}}
  @foreach ([['rows' => $unknownRows, 'unknown' => true], ['rows' => $rows, 'unknown' => false]] as $group)
  @if ($group['rows']->isNotEmpty())
    @if ($group['unknown'])
      <h3 class="si-group">拠点が分からない商談（{{ $group['rows']->count() }}件）<span class="si-sub">　Salesforceの担当拠点が空欄・読めない商談です。どの拠点を選んでいてもここに出ます。登録するときに拠点を選んでください。</span></h3>
    @else
      <h3 class="si-group">{{ $officeScope ?? '全拠点' }}の商談（{{ $group['rows']->count() }}件）</h3>
    @endif
  @endif
  @foreach ($group['rows'] as $row)
    @php($item = $row['item'])
    @php($p = $row['p'])
    <div class="si-card" id="sf-item-{{ $item->id }}">
      <div class="si-head">
        {{-- まとめて登録のチェック（取り込み待ちだけ・上の「選んだものを案件として登録」のフォームに入る）。 --}}
        @if ($isManager && $item->status === 'waiting' && $p)
          <input type="checkbox" class="sfx-pick" name="ids[]" value="{{ $item->id }}" form="sfBulk" title="まとめて登録するときにチェック" aria-label="まとめて登録に入れる">
        @endif
        <span class="si-badge {{ $item->status }}">{{ \App\Models\SfInboxItem::LABELS[$item->status] ?? $item->status }}</span>
        {{-- 仕組みが見送りにした商談（商品がアサインのいらないものだけ・2026-11-30）。人が押した見送りと見分ける。 --}}
        @if ($item->isAutoSkipped())<span class="si-badge" title="商品が「無視」のものだけなので、はじめから見送りに入れました。ちがっていたら「取り込み待ちに戻す」を押してください。">自動：アサイン不要の商品だけ</span>@endif
        @if ($item->is_sample)<span class="si-badge sample">見本</span>@endif
        @include('partials.sf_yomi_badge', ['yomi' => $p['yomi'] ?? null])
        @if (! empty($p['has_edits']))<span class="sfx-edited" title="「✏ 編集」で直した内容をとっておいてあります。登録するとこの内容で案件ができます。">✏ 直しあり</span>@endif
        <span class="si-title">{{ $p['sf_name'] ?? '（商談名なし）' }}</span>
        <span class="si-sub">商談Id {{ $item->sf_opportunity_id }}／受け取り {{ optional($item->received_at)->format('Y-m-d H:i') ?? '—' }}@if ($p && $p['stage'])／フェーズ {{ $p['stage'] }}@endif</span>
      </div>

      @if (! $p)
        <p class="si-red">この商談の中身が読めませんでした。Salesforceの担当に確認してください。</p>
      @else
        @if ($p['warnings'])
          <div class="si-warn">
            <ul>
              @foreach ($p['warnings'] as $w)
                <li>{{ $w }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        {{-- 直した欄の一覧（SFの値 → 直した値）と「直しを取り消す」（2026-12-04）。 --}}
        @include('partials.sf_edits_info', ['p' => $p, 'item' => $item, 'clearUrl' => '/sf-inbox/'.$item->id.'/clear-edits', 'hidden' => ['show' => $show, 'view_office' => $officeParam, 'q' => $q]])

        <table class="si-table">
          <tr><th>開催日</th><td>{!! $p['date'] ? e($p['date']) : '<span class="si-red">空欄（未定）</span>' !!}@if ($p['days'] && $p['days'] >= 2) <span class="si-red">（{{ $p['days'] }}日間）</span>@endif</td></tr>
          <tr><th>お客様名</th><td>{!! $p['client'] ? e(\App\Support\ClientName::withSama($p['client'])) : '<span class="si-dim">空欄</span>' !!}@if ($p['agency'])<span class="si-sub">（代理店：{{ \App\Support\ClientName::withSama($p['agency']) }}）</span>@endif</td></tr>
          <tr><th>拠点</th><td>
            @if ($p['office'])
              @if (! empty($p['office_from_sales']))
                {{ $p['office'] }} <span class="si-sub">（Salesforceの担当拠点が{{ $p['office_raw'] ? '「'.$p['office_raw'].'」で読めない' : '空欄' }}なので、営業担当の拠点にしました。登録するときに選び直せます）</span>
              @else
                {{ $p['office'] }} <span class="si-sub">（Salesforce：{{ $p['office_raw'] }}）</span>
              @endif
            @else
              <span class="si-red">要確認</span> <span class="si-sub">（Salesforce：{{ $p['office_raw'] ?? '空欄' }}）登録するときに拠点を選んでください。</span>
            @endif
          </td></tr>
          <tr><th>参加人数</th><td>{{ $p['guest_count'] !== null ? $p['guest_count'].'名' : '空欄' }}</td></tr>
          <tr><th>運営人数</th><td>{!! $p['staff_count'] !== null ? e($p['staff_count']).'名' : '<span class="si-dim">空欄（登録すると「人数は仮（未定）」になります）</span>' !!}</td></tr>
          <tr><th>コンテンツ</th><td>
            @foreach ($p['contents'] as $c)
              <span class="si-content">{{ $c['content_name'] }}</span>
            @endforeach
            @foreach ($p['unmatched'] as $u)
              <span class="si-unmatched" title="対応表でまだ決めていない商品">未対応：{{ $u['name'] }}</span>
            @endforeach
            @if (! $p['contents'] && ! $p['unmatched'])
              <span class="si-dim">なし</span>
            @endif
          </td></tr>
          <tr><th>会場</th><td>{{ $p['location'] ?? '—' }}</td></tr>
          <tr><th>その他</th><td class="si-sub">
            営業 {{ $p['sales_owner'] ?? ($p['owner_email'] ?? '—') }}@if ($p['yomi'])／確度 {{ $p['yomi'] }}@endif
          </td></tr>
          {{-- 時間（いつも出す）と残りの項目（ぜんぶ見る）は、マイページと同じ部品で出す（2026-11-20）。 --}}
          @include('partials.sf_opp_more', ['p' => $p])
        </table>
      @endif

      <div class="si-ops">
        @if ($item->status === 'waiting')
          {{-- 確認はボタンのその場で出す（partials/sf_inbox_js）。押したあとは押す前の縦の位置に戻す（data-sfx-keep-scroll）。 --}}
          <form method="POST" action="/sf-inbox/{{ $item->id }}/register" class="si-ops" data-sfx-keep-scroll>
            @csrf
            {{-- 押したあと、見ていたタブと拠点に戻すため（拠点の値はサーバー側で確かめ直す）。 --}}
            <input type="hidden" name="show" value="{{ $show }}"><input type="hidden" name="view_office" value="{{ $officeParam }}"><input type="hidden" name="q" value="{{ $q }}">
            <label>拠点
              <select name="office" @if (! ($p['office'] ?? null)) required @endif>
                @if (! ($p['office'] ?? null))<option value="">選んでください</option>@endif
                @foreach ($offices as $o)
                  <option value="{{ $o }}" @selected(($p['office'] ?? null) === $o)>{{ $o }}</option>
                @endforeach
              </select>
            </label>
            {{-- 登録と同時に、押した人の名義でカレンダー・ドライブのフォルダも作る（はじめからチェック・2026-12-04 小沼さん）。
                 連携していない人には📅を、ドライブを許可していない人には📁を出さない（作れないため）。 --}}
            @if ($gcal['calendar'] ?? false)
              <label title="登録のあと、作る予定を一覧で見せます。「OK・作成」を押したら、押した人のGoogle名義で拠点のイベントカレンダーに作ります"><input type="checkbox" name="with_calendar" value="1" checked> 📅 カレンダーにも入れる</label>
            @endif
            @if ($gcal['drive'] ?? false)
              <label title="登録のあと、作る場所と名前を一覧で見せます。「OK・作成」を押したら、押した人のGoogle名義で作ります"><input type="checkbox" name="with_folder" value="1" checked> 📁 ドライブのフォルダも作る</label><span style="font-size:11.5px;color:var(--muted);">（登録のあと、作る予定とフォルダを一覧で確かめてから作ります）</span>
            @elseif ($gcal['configured'] ?? false)
              <a class="si-dim" href="/google-calendar/connect?back={{ urlencode('/sf-inbox') }}">📁 フォルダも作るには、Googleと連携し直してください</a>
            @endif
            {{-- ボタン3つ（案件として登録／✏ 編集／見送り）を同じ行に並べる（2026-12-04 小沼さん）。
                 見送りは押し間違えないよう、少し離して控えめな見た目にする。見送りのボタンは下の別フォームを form= で押す。 --}}
            <span class="sfx-btns">
              <span class="sfx-confirm">
                <button class="btn sm primary" type="submit" data-sfx-ask>案件として登録</button>
                <span class="sfx-ask" hidden>{{ $row['others'] }}登録しますか？ <button class="btn sm primary" type="submit" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
              </span>
              {{-- 登録の前に、案件の編集画面で全部の欄を直す（2026-12-04 小沼さん）。保存しても案件はできず、直した内容をこの商談にとっておく
                   （正本＝App\Support\SfInboxDraft）。上で選んでいる拠点はJSで付けて渡す。 --}}
              <a class="btn sm" href="/project-form?sf_item={{ $item->id }}&amp;from=inbox" data-sfx-edit-link title="案件の編集画面で全部の欄を直します（保存しても案件はまだできません。登録は「案件として登録」で）">✏ 編集</a>
              {{-- ほかの人の商談を社員が見送るときだけ、その場で確認する（2026-12-22 小沼さん）。自分の商談・管理者は今までどおり1回で見送り。 --}}
              @if ($row['others'] && ! $isManager)
              <span class="sfx-confirm">
                <button class="btn sm sfx-skip" type="submit" form="sfSkip{{ $item->id }}" data-sfx-ask>見送り</button>
                <span class="sfx-ask" hidden>{{ $row['others'] }}見送りますか？ <button class="btn sm" type="submit" form="sfSkip{{ $item->id }}" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
              </span>
              @else
              <button class="btn sm sfx-skip" type="submit" form="sfSkip{{ $item->id }}">見送り</button>
              @endif
            </span>
          </form>
          <form method="POST" action="/sf-inbox/{{ $item->id }}/skip" id="sfSkip{{ $item->id }}" data-sfx-keep-scroll hidden>
            @csrf
            {{-- 押したあと、見ていたタブと拠点に戻すため（拠点の値はサーバー側で確かめ直す）。 --}}
            <input type="hidden" name="show" value="{{ $show }}"><input type="hidden" name="view_office" value="{{ $officeParam }}"><input type="hidden" name="q" value="{{ $q }}">
          </form>
        @elseif ($item->status === 'skipped')
          <form method="POST" action="/sf-inbox/{{ $item->id }}/reopen" data-sfx-keep-scroll>
            @csrf
            {{-- 押したあと、見ていたタブと拠点に戻すため（拠点の値はサーバー側で確かめ直す）。 --}}
            <input type="hidden" name="show" value="{{ $show }}"><input type="hidden" name="view_office" value="{{ $officeParam }}"><input type="hidden" name="q" value="{{ $q }}">
            <button class="btn sm" type="submit">取り込み待ちに戻す</button>
          </form>
        @elseif ($item->status === 'registered' && $item->project_id)
          <a class="btn sm" href="/project-form?project={{ urlencode($item->project_id) }}">登録した案件を開く（{{ $item->project_id }}）</a>
        @endif
      </div>
    </div>
  @endforeach
  @endforeach
</div>
{{-- ぜんぶ見る・その場の確認・押したあと元の位置に戻す（マイページと同じ部品）。 --}}
@include('partials.sf_inbox_js', ['scrollKey' => 'ecs_sf_inbox_scroll'])
@endsection
