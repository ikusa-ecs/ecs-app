@extends('layouts.app')
@section('title', '案件の編集履歴')
@section('h1', '案件の編集履歴')
@php($active = 'project_history')

@include('partials.history_style')

@section('content')

<p class="ph-intro">
  案件の内容を「いつ・誰が・何を・何から何に」変えたかの記録です。<br>
  案件登録画面・案件一覧・アサイン表・公開ボード・ディレクター決めのどこから変えても、ここに残ります。<br>
  ※ 見るだけの画面です。記録は消せません（消せると記録の意味が無くなるため）。
</p>

{{-- 拠点の切替（2026-11-25 小沼さん「拠点ごとに編集履歴もわかるように」）。管理者以上にだけ出る。 --}}
@include('partials.office_switch')

{{-- ページの切替：案件の情報が変わった記録／アサインの記録（2026-11-25 小沼さん）。
     選んでいる案件・人・期間・拠点はそのまま持ち越す（ページ番号だけ1に戻す）。 --}}
@include('partials.history_tabs', ['tab' => $kind, 'counts' => $kindCounts])

@if ($needsSetup)
  {{-- 履歴の保存先テーブルがまだ無いサーバー（`php artisan migrate` 未実行）。
       エラー画面にせず、何をすれば記録が始まるかだけ伝える。 --}}
  <div class="panel">
    <p class="hist-empty">
      まだ変更の記録はありません。<br>
      <small>※ このサーバーでは履歴の保存場所がまだ作られていません。サーバーで <code>php artisan migrate</code> を1回実行すると、そのあとの変更がここに残るようになります。</small>
    </p>
  </div>
@else

{{-- 絞り込み。選ぶとそのまま送信する（「表示」ボタンを押させない）。 --}}
<div class="panel">
  <form method="get" action="/project-history" class="ph-bar">
    {{-- 絞り込みを変えても、いまのページ（アサイン）と拠点を持ち越す。 --}}
    @if ($kind === 'assign')<input type="hidden" name="kind" value="assign">@endif
    @if (request()->filled('office'))<input type="hidden" name="office" value="{{ request()->query('office') }}">@endif
    <label for="ph-project">案件</label>
    <select name="project" id="ph-project" onchange="this.form.submit()">
      <option value="">すべての案件</option>
      @foreach ($projectOptions as $opt)
        <option value="{{ $opt->project_id }}" @selected($projectId === $opt->project_id)>
          {{ ! empty($projectInfo[$opt->project_id]) ? $projectInfo[$opt->project_id].'／' : '' }}{{ $opt->project_name ?: $opt->project_id }}
        </option>
      @endforeach
    </select>

    <label for="ph-person">変えた人</label>
    <select name="person" id="ph-person" onchange="this.form.submit()">
      <option value="">全員</option>
      @foreach ($peopleOptions as $opt)
        <option value="{{ $opt->person_id }}" @selected($personId === $opt->person_id)>
          {{ $opt->person_name ?: $opt->person_id }}
        </option>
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
  @if ($projectLabel)
    <div class="sec-title">{{ $projectLabel }} の編集履歴</div>
    @if (! empty($projectInfo[$projectId]))
      <div class="ph-info">{{ $projectInfo[$projectId] }}</div>
    @endif
  @endif

  @if ($histories->isEmpty())
    <p class="hist-empty">この条件に当てはまる記録はありません。期間を「すべて」にすると、もっと古いところまで見られます。@if ($kind === 'assign')<br><small>※ アサインの記録は 2026年11月25日 の更新より後のぶんから残ります。</small>@endif</p>
  @else
    <ul class="hist-list">
      @foreach ($histories as $h)
        <li class="hist-item">
          <div class="hist-meta">
            <span class="hist-when">{{ $h->created_at?->format('Y/m/d H:i') }}</span>
            <span class="hist-who">{{ $h->person_name ?: 'システム' }}</span>
            @if ($projectId === '')
              <span class="hist-project">
                @if (isset($projectInfo[$h->project_id]))
                  <a href="/project-form?project={{ urlencode($h->project_id) }}">{{ $h->project_name ?: $h->project_id }}</a>
                @else
                  {{ $h->project_name ?: $h->project_id }}（{{ $h->project_id }}・今は無い案件）
                @endif
              </span>
              @if (! empty($projectInfo[$h->project_id]))
                <span class="ph-info">{{ $projectInfo[$h->project_id] }}</span>
              @endif
            @endif
            {{-- どこから変えたか（2026-10-13）。それより前の記録には無い。 --}}
            @if (! empty($h->source))
              <span class="ph-src" title="どの画面の、どこから変えたか">📍 {{ $h->source }}</span>
            @endif
          </div>
          @if ($h->action === 'created')
            <div class="hist-body"><span class="hist-tag new">新規登録</span>この案件を登録しました。</div>
          @elseif ($h->action === 'deleted')
            <div class="hist-body"><span class="hist-tag del">削除</span>この案件を削除しました。@if ($h->old_value)（{{ $h->old_value }}・{{ $h->field_label }}）@endif</div>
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

    {{-- ページ送り。Laravel標準の見た目は他の画面と揃わないので、前後リンクだけ自分で置く。 --}}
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
