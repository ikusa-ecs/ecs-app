@extends('layouts.app')
@section('title', '新人の初回フォロー所感')
@section('h1', '🌱 新人スタッフの初回フォロー所感')
@php($active = 'mypage')

{{-- 2026-12-23 小沼さん（F-014・Googleフォームのような形）。正本＝App\Support\FirstFollow／App\Http\Controllers\FirstFollowController。
     開催日の翌朝9時に、ECS連絡の部屋へ D あてに「様子を教えてください」とこの画面のURLが届く。
     書いて保存すると、スタッフ名簿の詳細に残り、設定画面で選んだアサイン担当へ知らせる。
     ⚠ JSなしの普通のフォーム。ほかのフォームの中に入れない（入れ子にすると送られない）。 --}}
@push('head')
<style>
  .ff-wrap { max-width: 760px; }
  .ff-case { background: var(--panel); border: 1px solid var(--line); border-radius: 10px; padding: 12px 16px; font-size: 13.5px; line-height: 1.9; margin-bottom: 14px; }
  .ff-case b { font-weight: 700; }
  .ff-intro { font-size: 13px; color: var(--muted); margin: 0 0 12px; line-height: 1.8; }
  .ff-flash { background: var(--ok-soft); border: 1px solid #bbe3c6; color: #15803d; border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-bottom: 12px; }
  .ff-err { background: var(--danger-soft); border: 1px solid #f0b9b9; color: #b91c1c; border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
  .ff-item { margin-bottom: 16px; }
  .ff-name { font-weight: 700; font-size: 14px; margin-bottom: 4px; }
  .ff-meta { font-size: 11.5px; color: var(--muted); margin-left: 6px; font-weight: 400; }
  .ff-item textarea { width: 100%; box-sizing: border-box; font-family: inherit; font-size: 13.5px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; line-height: 1.7; }
  .ff-btn { padding: 10px 26px; border-radius: 8px; font-size: 14px; font-weight: 700; cursor: pointer; font-family: inherit; border: 1px solid var(--brand-dark); background: var(--brand-fill); color: #fff; }
</style>
@endpush

@section('content')
<div class="ff-wrap">
  @if (session('ff_status'))
    <div class="ff-flash">{{ session('ff_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="ff-err">{{ $errors->first() }}</div>
  @endif

  <div class="ff-case">
    開催日：<b>{{ \App\Support\MyNotify::dateText($project->start_date) }}</b><br>
    案件名：<b>{{ $project->project_name ?: '（未入力）' }}</b>
    @if ($project->is_cancelled) <span style="color:#b91c1c;">（キャンセル）</span> @endif
    @php($__client = \App\Support\ProjectFieldLabels::display('client', $project->client))
    @if ($__client !== '（空）')<br>クライアント：{{ \App\Support\ClientName::withSama($__client) }}@endif
    <br><a href="/project-form?project={{ urlencode((string) $project->id) }}" style="font-size:12.5px;">案件の編集画面を開く</a>
  </div>

  @if (empty($rookies))
    <p class="ff-intro">この案件には、初めて入った新人スタッフ（確定のアサイン）がいません。</p>
  @else
    <p class="ff-intro">
      新人スタッフが初めて入った案件です。当日の様子（よかったこと・気になったこと・次に伝えたいこと）を1人ずつ書いて「保存する」を押してください。<br>
      保存すると、その人のスタッフ名簿の詳細に残り、チャットワークの「ECS連絡」の部屋でアサイン担当に知らせます。書き直しもできます（空の欄は保存しません）。
    </p>
    <form method="POST" action="/first-follow/{{ rawurlencode((string) $project->id) }}">
      @csrf
      @foreach ($rookies as $__s)
        @php($__n = $notes[(string) $__s->id] ?? null)
        <div class="ff-item">
          <div class="ff-name">{{ $__s->name }}さん
            @if ($__n)
              <span class="ff-meta">（保存ずみ {{ \Illuminate\Support\Carbon::parse($__n->shared_at)->format('n/j H:i') }}・{{ $writers[$__n->written_by] ?? '' }}）</span>
            @else
              <span class="ff-meta">（まだ書いていません）</span>
            @endif
          </div>
          <textarea name="notes[{{ $__s->id }}]" rows="4" maxlength="2000" placeholder="例）受付の声かけが明るくてよかった。道具の片付けの順番はもう一度伝えたい。">{{ old('notes.'.$__s->id, $__n->note ?? '') }}</textarea>
        </div>
      @endforeach
      <button type="submit" class="ff-btn">保存する</button>
    </form>
  @endif
</div>
@endsection
