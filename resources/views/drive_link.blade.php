@extends('layouts.app')
@section('title', 'すでにあるフォルダをつなぐ')
@section('h1', '🔗 すでにあるフォルダをつなぐ')
@php($active = 'settings')

{{-- 2026-12-21 小沼さん。正本＝App\Http\Controllers\DriveLinkController／App\Support\DriveFolderLink。
     ドライブにもうある案件のフォルダを、ECSの案件につなぐ（同じフォルダが2つできるのを防ぐ）。 --}}
@push('head')
<style>
  .dl-wrap { max-width: 980px; }
  .dl-intro { font-size: 12.5px; color: var(--muted); margin: 0 0 10px; line-height: 1.7; }
  .dl-err { background: var(--danger-soft); border: 1px solid #f0b9b9; color: #b91c1c; border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
  .dl-flash { background: var(--ok-soft); border: 1px solid #bbe3c6; color: #15803d; border-radius: 10px; padding: 10px 14px; font-size: 13px; font-weight: 700; margin-bottom: 12px; }
  .dl-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .dl-table th, .dl-table td { border-bottom: 1px solid var(--line); padding: 7px 6px; text-align: left; vertical-align: top; }
  .dl-table th { font-size: 12px; color: var(--muted); }
  .dl-hit { display: block; margin: 2px 0; }
  .dl-where { font-size: 11.5px; color: var(--muted); }
  .dl-month { font-size: 11.5px; color: #b45309; font-weight: 700; }
  .dl-save { position: sticky; bottom: 0; background: var(--panel); padding: 10px 0; }
  .m-btn { padding: 9px 20px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; border: 1px solid var(--brand-dark); background: var(--brand-fill); color: #fff; }
</style>
@endpush

@section('content')
<div class="dl-wrap">
  <p class="dl-intro">
    ドライブに<b>もうある案件のフォルダ</b>を探して、ECSの案件につなぎます。つないでおくと「📁 フォルダを作る」で同じフォルダが2つできません。<br>
    探す場所＝<b>◯イベント運営フォルダ</b>の下ぜんぶ（★大型・★周遊・コンテンツごとのフォルダもふくむ）。<b>日付と企業名</b>が合うものを出しています。合っているものだけ選んで「つなぐ」を押してください。<br>
    <span class="dl-month">月だけ</span>＝フォルダ名に日にちが無く、月だけ合っているもの（日まで合うフォルダが1つだけのときは、はじめから選んであります）。
    <a href="/masters#contents">← マスタ管理に戻る</a>
  </p>

  @if (session('status'))<div class="dl-flash">{{ session('status') }}</div>@endif
  @if ($why !== '')<div class="dl-err">{{ $why }}</div>@endif
  @if ($unread)<div class="dl-err">探せなかった月：{{ implode('・', $unread) }}（もう一度開き直してください）</div>@endif

  <form method="GET" action="/masters/drive-link" style="margin:0 0 10px;font-size:13px">
    <label>この月から先の案件：<input type="month" name="from" value="{{ $from->format('Y-m') }}"></label>
    <button type="submit">探し直す</button>
  </form>

  @if ($why === '')
    @if (! $items)
      <p>合いそうなフォルダは見つかりませんでした。</p>
    @else
      <form method="POST" action="/masters/drive-link">
        @csrf
        <input type="hidden" name="from" value="{{ $from->format('Y-m') }}">
        <table class="dl-table">
          <thead><tr><th>開催日</th><th>案件</th><th>つなぐフォルダ</th></tr></thead>
          <tbody>
          @foreach ($items as $it)
            @php($p = $it['project'])
            @php($days = array_values(array_filter($it['hits'], fn ($h) => $h['day'])))
            @php($pick = count($days) === 1 ? $days[0]['id'] : '')
            <tr>
              <td style="white-space:nowrap">{{ $it['from']->format('Y/n/j') }}@if (! $it['from']->isSameDay($it['to']))〜{{ $it['to']->format('n/j') }}@endif</td>
              <td><a href="/project-form?project={{ urlencode($p->id) }}" target="_blank">{{ $p->id }}</a><br>{{ \App\Support\ProjectContentName::of($p) }}／{{ $p->client }}</td>
              <td>
                @foreach ($it['hits'] as $h)
                  <label class="dl-hit"><input type="radio" name="link[{{ $p->id }}]" value="{{ $h['id'] }}" @checked($pick === $h['id'])>
                    <a href="https://drive.google.com/drive/folders/{{ $h['id'] }}" target="_blank">{{ $h['name'] }}</a>
                    <span class="dl-where">（{{ $h['where'] }}）</span>@if (! $h['day'])<span class="dl-month">月だけ</span>@endif</label>
                @endforeach
                <label class="dl-hit"><input type="radio" name="link[{{ $p->id }}]" value="" @checked($pick === '')> つながない</label>
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
        <div class="dl-save"><button type="submit" class="m-btn">選んだフォルダをつなぐ</button></div>
      </form>
    @endif
  @endif
</div>
@endsection
