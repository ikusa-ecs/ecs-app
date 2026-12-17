@extends('layouts.app')
@section('title', '人の情報の編集履歴')
@section('h1', '編集履歴（人の情報）')
@php($active = 'project_history')

@include('partials.history_style')

{{-- 人の情報の編集履歴（2026-12-17 小沼さん）。正本＝PersonHistoryController。記録を残す係＝PersonHistoryRecorder。 --}}
@section('content')

<p class="ph-intro">
  スタッフ・社員の情報を「いつ・誰が・何を・何から何に」変えたかの記録です。<br>
  はじめは<b>本人が自分で直したもの</b>（マイプロフィール・スタッフ画面など）だけを出しています。「だれが」を切り替えると、名簿から直したものも見られます。<br>
  ※ 見るだけの画面です。生年月日は「変更あり」だけで、値は残していません。
</p>

@include('partials.office_switch')
@include('partials.history_tabs', ['tab' => 'person', 'counts' => ['person' => $histories->total()]])

@if ($needsSetup)
  <div class="panel">
    <p class="hist-empty">まだ変更の記録はありません。<br>
      <small>※ このサーバーでは履歴の保存場所がまだ作られていません。サーバーで <code>php artisan migrate</code> を1回実行すると、そのあとの変更がここに残るようになります。</small></p>
  </div>
@else

<div class="panel">
  <form method="get" action="/person-history" class="ph-bar">
    @if (request()->filled('office'))<input type="hidden" name="office" value="{{ request()->query('office') }}">@endif
    <label for="ph-by">だれが</label>
    <select name="by" id="ph-by" onchange="this.form.submit()">
      @foreach ($byOptions as $value => $label)
        <option value="{{ $value }}" @selected($by === $value)>{{ $label }}</option>
      @endforeach
    </select>

    <label for="ph-target">だれの情報</label>
    <select name="target" id="ph-target" onchange="this.form.submit()">
      <option value="">全員</option>
      @foreach ($targetOptions as $opt)
        <option value="{{ $opt->target_id }}" @selected($target === $opt->target_id)>{{ $opt->target_name ?: $opt->target_id }}（{{ $opt->target_id }}）</option>
      @endforeach
    </select>

    <label for="ph-period">期間</label>
    <select name="period" id="ph-period" onchange="this.form.submit()">
      @foreach ($periods as $value => $label)
        <option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>
      @endforeach
    </select>

    <span class="ph-count">{{ number_format($histories->total()) }}件</span>
  </form>
</div>

<div class="panel">
  @if ($histories->isEmpty())
    <p class="hist-empty">この条件に当てはまる記録はありません。期間を「すべて」にしたり、「だれが」を切り替えたりすると、ほかの記録も見られます。<br>
      <small>※ 人の情報の記録は 2026年12月9日 の更新より後のぶんから残っています。</small></p>
  @else
    <ul class="hist-list">
      @foreach ($histories as $h)
        <li class="hist-item">
          <div class="hist-meta">
            <span class="hist-when">{{ $h->created_at?->timezone('Asia/Tokyo')->format('Y/m/d H:i') }}</span>
            <span class="hist-project"><b>{{ $h->target_name ?: $h->target_id }}</b> <span class="ph-info">{{ $h->target_id }}</span></span>
            <span class="hist-who">変えた人：{{ $h->person_id !== null && $h->person_id === $h->target_id ? '本人' : ($h->person_name ?: 'システム') }}</span>
            @if (! empty($h->source))
              <span class="ph-src" title="どの画面の、どこから変えたか">📍 {{ $h->source }}</span>
            @endif
          </div>
          @if ($h->action === 'created')
            <div class="hist-body"><span class="hist-tag new">新規登録</span>名簿に登録しました。</div>
          @elseif ($h->action === 'deleted')
            <div class="hist-body"><span class="hist-tag del">削除</span>名簿から削除しました。</div>
          @else
            <div class="hist-body">
              <span class="hist-field">{{ $h->field_label ?: $h->field }}</span>
              <span class="hist-old">{{ $h->old_value }}</span>
              <span class="hist-arrow">→</span>
              <span class="hist-new">{{ $h->new_value }}</span>
            </div>
          @endif
        </li>
      @endforeach
    </ul>

    @if ($histories->hasPages())
      <div class="ph-pager">
        @if ($histories->previousPageUrl())
          <a class="btn sm" href="{{ $histories->previousPageUrl() }}">← 新しい{{ $histories->perPage() }}件</a>
        @endif
        <span class="spacer"></span>
        <span class="ph-count">{{ $histories->currentPage() }} / {{ $histories->lastPage() }} ページ</span>
        <span class="spacer"></span>
        @if ($histories->nextPageUrl())
          <a class="btn sm" href="{{ $histories->nextPageUrl() }}">古い{{ $histories->perPage() }}件 →</a>
        @endif
      </div>
    @endif
  @endif
</div>

@endif

@endsection
