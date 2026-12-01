@extends('layouts.app')
@section('title', 'カレンダー未登録の案件')
@section('h1', 'カレンダー未登録の案件')
@php($active = 'calendar_unregistered')

@push('head')
<style>
  .cu-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 14px; }
  .cu-wrap { overflow-x: auto; }
  table.cu { width: 100%; border-collapse: collapse; font-size: 13px; background: var(--panel, #fff); }
  table.cu th, table.cu td { padding: 7px 9px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
  table.cu th { background: var(--th-bg, #faf7f1); font-weight: 600; color: var(--muted); font-size: 11.5px; white-space: nowrap; }
  table.cu td.nw { white-space: nowrap; }
  .cu-title { font-size: 11.5px; color: var(--muted); }
  .cu-empty { background: var(--panel, #fff); border: 1px dashed var(--line); border-radius: 10px; padding: 20px; font-size: 13px; color: var(--muted); line-height: 1.9; }
  .cu-warn { background: var(--panel, #fff); border: 1px solid var(--line); border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
</style>
@endpush

@section('content')
  <p class="cu-intro">
    <b>拠点のイベントカレンダーに、まだ入れていない案件</b>を開催日の早い順に並べています（今日から先・キャンセルと下書きは出しません）。<br>
    対象は、<a href="/settings">設定</a>でイベントカレンダーを決めてある拠点（いまは <b>{{ implode('・', $targets) ?: 'なし' }}</b>）の、<b>その拠点で受けた案件</b>です。<br>
    「📅 カレンダーに登録」を押すと、<b>あなたの名義で代わりに登録</b>できます（ふだんは営業担当がマイページから入れます）。登録した案件はこの一覧から消えます。
    @if ($officeScope)
      <br>※ いまは <b>{{ $officeScope }}</b> の案件だけを出しています。
    @endif
  </p>

  @include('partials.office_switch')

  @if (! $gcal['configured'])
    <div class="cu-warn">Googleカレンダーとの連携は<b>準備中</b>です（管理者の設定待ち）。それまでは登録できません。</div>
  @elseif (! $gcal['linked'])
    <div class="cu-warn">登録するには、先に<a href="/google-calendar/connect"><b>🔗 Googleカレンダーと連携</b></a>してください（はじめに1回だけ・連携が済むとマイページに戻ります）。</div>
  @endif

  @if ($rows->isEmpty())
    <div class="cu-empty">カレンダー未登録の案件はありません。</div>
  @else
    <div class="cu-wrap">
      <table class="cu">
        <thead>
          <tr><th>開催日</th><th>拠点</th><th>案件</th><th>確度</th><th>営業担当</th><th>カレンダーの題名</th><th>登録</th></tr>
        </thead>
        <tbody>
          @foreach ($rows as $r)
            <tr>
              <td class="nw">{{ $r['day'] }}</td>
              <td class="nw">{{ $r['office'] }}</td>
              <td><a href="/project-form?project={{ urlencode($r['id']) }}"><b>{{ $r['content'] }}</b></a><br><span class="cu-title">{{ $r['client'] }}</span></td>
              <td class="nw">{{ $r['yomi'] }}</td>
              <td class="nw">{{ $r['sales'] }}</td>
              <td class="cu-title">{{ $r['title'] }}</td>
              <td class="nw"><span class="cu-cal" data-id="{{ $r['id'] }}"></span></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
@endsection

@push('scripts')
<script>
  window.ECS_CSRF = '{{ csrf_token() }}';
  window.ECS_GCAL = @json($gcal);
  window.ECS_CAL_STATES = @json((object) $rows->mapWithKeys(fn ($r) => [$r['id'] => $r['state']])->all());
</script>
@include('partials.project_calendar_js')
<script>
  // 行ごとにボタンを入れる。⚠ 1件で失敗しても、ほかの行は止めない。
  document.querySelectorAll('.cu-cal').forEach(function (el) {
    try {
      el.innerHTML = window.ECSCal.cell(el.getAttribute('data-id'));
    } catch (e) {
      el.textContent = '';
    }
  });
</script>
@endpush
