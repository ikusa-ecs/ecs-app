@extends('layouts.app')
@section('title', 'エラーの見張り')
@section('h1', 'エラーの見張り・🐞 不具合の報告')
@php($active = 'error_reports')

{{-- 2026-12-14 小沼さん。正本＝App\Support\ErrorWatch。
     本番で起きたエラー（画面が止まった・500・保存を断られた）と「🐞 おかしい」ボタンの報告の一覧。
     同じものは1行にまとめて「回数」を足す。直したら「直した」を押すと一覧から消える（「直したものも見る」で出る）。 --}}
@push('head')
<style>
  .er-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 12px; }
  .er-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
  .er-bar a { font-size: 13px; padding: 4px 10px; border-radius: 999px; border: 1px solid var(--line); text-decoration: none; color: var(--ink); }
  .er-bar a.on { background: var(--ink); color: var(--panel); }
  .er-card { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; background: var(--panel); }
  .er-card.resolved { opacity: .55; }
  .er-head { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; font-size: 12.5px; color: var(--muted); }
  .er-kind { font-weight: 700; padding: 1px 8px; border-radius: 999px; font-size: 12px; }
  .er-kind.js { background: #fef3c7; color: #92400e; }
  .er-kind.server { background: #fee2e2; color: #991b1b; }
  .er-kind.rejected { background: #e0e7ff; color: #3730a3; }
  .er-kind.report { background: #dcfce7; color: #166534; }
  .er-msg { margin: 6px 0; font-size: 14px; white-space: pre-wrap; word-break: break-word; }
  .er-url { font-size: 12px; word-break: break-all; }
  .er-card details { font-size: 12px; margin-top: 4px; }
  .er-card pre { white-space: pre-wrap; word-break: break-word; font-size: 11.5px; max-height: 260px; overflow: auto; background: var(--surface-2, #f6f6f6); padding: 8px; border-radius: 6px; }
  .er-sp { flex: 1; }
</style>
@endpush

@section('content')
<p class="er-intro">
  本番で起きたエラーと、「🐞 不具合を報告」（左メニュー／スタッフはマイページ）から届いた報告です。チャットワーク（設定画面の「エラーの見張り」「🐞 不具合を報告」の部屋）にも同じものが届きます。<br>
  同じものは1行にまとめて回数を数えます（知らせは30分に1回まで）。直したら「✅ 直した」を押してください。
</p>
@if (session('status'))<div class="mock-note">{{ session('status') }}</div>@endif

<div class="er-bar">
  <a href="/error-reports{{ $showResolved ? '?resolved=1' : '' }}" class="{{ $kind === '' ? 'on' : '' }}">すべて</a>
  @foreach (\App\Models\ErrorReport::KIND_LABELS as $k => $label)
    <a href="/error-reports?kind={{ $k }}{{ $showResolved ? '&resolved=1' : '' }}" class="{{ $kind === $k ? 'on' : '' }}">{{ $label }}（24時間 {{ $counts24h[$k] ?? 0 }}）</a>
  @endforeach
  <span class="er-sp"></span>
  <a href="/error-reports?{{ $kind !== '' ? 'kind='.$kind.'&' : '' }}resolved={{ $showResolved ? 0 : 1 }}">{{ $showResolved ? '直したものを隠す' : '直したものも見る' }}</a>
</div>

@forelse ($rows as $r)
  <div class="er-card {{ $r->resolved_at ? 'resolved' : '' }}" id="e{{ $r->id }}">
    <div class="er-head">
      <span class="er-kind {{ $r->kind }}">{{ \App\Models\ErrorReport::KIND_LABELS[$r->kind] ?? $r->kind }}</span>
      <span>{{ $r->created_at?->timezone('Asia/Tokyo')->format('Y/m/d H:i') }}</span>
      @if ($r->count > 1)<span>／ {{ $r->count }}回（最後 {{ $r->last_seen_at?->timezone('Asia/Tokyo')->format('m/d H:i') }}）</span>@endif
      <span>／ {{ $r->person_name ?: '不明' }}</span>
      @php($br = \App\Http\Controllers\ErrorReportController::browser($r->user_agent))
      @if ($br !== '')<span>／ {{ $br }}</span>@endif
      <span class="er-sp"></span>
      <form method="POST" action="/error-reports/{{ $r->id }}/resolve" style="margin:0;">
        @csrf
        <button type="submit" class="btn" style="padding:2px 10px; font-size:12px;">{{ $r->resolved_at ? '↩ 直したを外す' : '✅ 直した' }}</button>
      </form>
    </div>
    <div class="er-msg">{{ $r->message }}</div>
    {{-- ⚠ URLは画面から届いた文字なので、http(s) で始まるときだけリンクにする（javascript: などを踏ませない） --}}
    @if ($r->url)<div class="er-url">@if (preg_match('#^https?://#i', $r->url))<a href="{{ $r->url }}" target="_blank" rel="noopener">{{ $r->url }}</a>@else{{ $r->url }}@endif</div>@endif
    @if ($r->detail)
      <details><summary>くわしく（開発用）</summary><pre>{{ $r->detail }}</pre></details>
    @endif
  </div>
@empty
  <p class="er-intro">いまは何もありません。</p>
@endforelse
@endsection
