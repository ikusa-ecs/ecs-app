@extends('layouts.app')
@section('title', 'カレンダー登録済みの案件')
@section('h1', 'カレンダー登録済みの案件')
@php($active = 'calendar_unregistered')

@push('head')
<style>
  .cu-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 14px; }
  .cu-wrap { overflow-x: auto; }
  table.cu { width: 100%; border-collapse: collapse; font-size: 13px; background: var(--panel, #fff); }
  table.cu th, table.cu td { padding: 7px 9px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
  table.cu th { background: var(--th-bg, #faf7f1); font-weight: 600; color: var(--muted); font-size: 11.5px; white-space: nowrap; }
  table.cu td.nw { white-space: nowrap; }
  .cu-sub { font-size: 11.5px; color: var(--muted); }
  .cu-how { display: inline-block; font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: #e3edf7; color: #2c6ca0; }
  .cu-how.manual { background: #fdf3e3; color: #92600a; }
  .cu-how.hand { background: #eaf5ea; color: #2f7a3a; }
  .cu-empty { background: var(--panel, #fff); border: 1px dashed var(--line); border-radius: 10px; padding: 20px; font-size: 13px; color: var(--muted); }
  .cu-btn { padding: 3px 9px; border: 1px solid var(--brand-dark, #6b4423); border-radius: 7px; background: var(--panel, #fff);
    color: var(--brand-dark, #6b4423); font-size: 12px; font-weight: 700; font-family: inherit; cursor: pointer; }
</style>
@endpush

{{-- カレンダー登録済みの案件（2026-12-01 小沼さん）。未登録の一覧と同じ条件の「登録済み」側。
     どうやって登録済みになったか（作った／つないだ／手で登録済み）と、だれがいつ、を出す。手で付けた印だけ「未登録に戻す」で消せる。 --}}
@section('content')
  @include('partials.calendar_tabs', ['cuTab' => 'registered'])
  <p class="cu-intro">
    拠点のイベントカレンダーに<b>登録済み</b>の、今日から先の案件です（対象の拠点：<b>{{ implode('・', $targets) ?: 'なし' }}</b>）。<br>
    「作った」＝ECSが予定を作った／「つないだ」＝手で作ってあった予定につないだ／「手でつないだ」＝人が「🔗 手でつなぐ」で予定を選んでつないだ／「手で登録済み」＝人が見て印を付けた（Googleには何もしていません）。<br>
    「手でつないだ」「手で登録済み」は<b>「未登録に戻す」</b>で取り消せます（Googleのカレンダーの予定は消えません・変わりません）。<br>
    「作った」「つないだ」は<b>「外す」</b>で未登録に戻せます（ECSが作った予定はGoogleからも消します・手で消してあっても大丈夫・Google連携が必要）。<br>
    <b>「↻ カレンダーも直す」</b>を押すと、カレンダーの予定を今の案件の中身で上書きします。手で作った予定は、はじめの1回だけ確認が出ます（説明欄のメモは残ります）。
    @if ($officeScope)
      <br>※ いまは <b>{{ $officeScope }}</b> の案件だけを出しています。
    @endif
  </p>

  @include('partials.office_switch')

  @if ($rows->isEmpty())
    <div class="cu-empty">カレンダー登録済みの案件はありません。</div>
  @else
    <div class="cu-wrap">
      <table class="cu">
        <thead>
          <tr><th>開催日</th><th>拠点</th><th>案件</th><th>営業担当</th><th>どうやって</th><th>だれが・いつ</th><th></th></tr>
        </thead>
        <tbody>
          @foreach ($rows as $r)
            <tr>
              <td class="nw">{{ $r['day'] }}</td>
              <td class="nw">{{ $r['office'] }}</td>
              <td><a href="/project-form?project={{ urlencode($r['id']) }}"><b>{{ $r['content'] }}</b></a><br><span class="cu-sub">{{ \App\Support\ClientName::withSama($r['client']) }}</span></td>
              <td class="nw">{{ $r['sales'] }}</td>
              <td class="nw"><span class="cu-how {{ $r['manual'] ? 'manual' : ($r['hand'] ?? false ? 'hand' : '') }}">{{ $r['how'] }}</span></td>
              <td class="nw">{{ $r['who'] }}<br><span class="cu-sub">{{ $r['when'] }}</span></td>
              <td class="nw">
                @if ($r['manual'] || ($r['hand'] ?? false))
                  <button type="button" class="cu-btn cu-unmark" data-id="{{ $r['id'] }}">未登録に戻す</button>
                @else
                  <button type="button" class="cu-btn cu-remove" data-id="{{ $r['id'] }}">外す</button>
                @endif
                <span class="cu-cal" data-id="{{ $r['id'] }}"></span>
              </td>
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
  window.ECS_CAL_STATES = @json((object) $calStates);
</script>
@include('partials.project_calendar_js')
<script>
  // 「↻ カレンダーも直す」（直すものがある案件だけ）。⚠ 1件で失敗しても、ほかの行は止めない。
  document.querySelectorAll('.cu-cal').forEach(function (el) {
    try { el.innerHTML = window.ECSCal.cell(el.getAttribute('data-id')); } catch (e) { /* この行だけ出さない */ }
  });
  // 「外す」＝作った・つないだ予定を外して未登録に戻す（2026-12-03）。ECSが作った予定はGoogleからも消す。⚠ 1件ずつ守る。
  document.querySelectorAll('.cu-remove').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        if (!confirm('この案件のカレンダー登録を外して、未登録に戻しますか？\nECSが作った予定は、Googleカレンダーからも消します（手で作ってつないだ予定は消しません）。\nもう手で消してある予定は、そのまま記録だけ外します。')) return;
        btn.disabled = true;
        fetch('/calendar-registered/' + encodeURIComponent(btn.getAttribute('data-id')) + '/remove', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json' }
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (res.j && res.j.needLink) {
              if (confirm((res.j.message || '') + '\n今から連携しますか？')) location.href = '/google-calendar/connect?back=' + encodeURIComponent(location.pathname + location.search);
              btn.disabled = false;
              return;
            }
            if (!res.ok || !res.j || !res.j.ok) throw new Error((res.j && res.j.message) || '外せませんでした');
            var tr = btn.closest('tr');
            if (tr) tr.parentNode.removeChild(tr);
          })
          .catch(function (e) { btn.disabled = false; alert('⚠ ' + (e && e.message ? e.message : '外せませんでした')); });
      } catch (e) {
        btn.disabled = false;
      }
    });
  });
  // 「未登録に戻す」＝手で付けた印だけ消す。押したら行を消す。⚠ 1件ずつ守る。
  document.querySelectorAll('.cu-unmark').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        if (!confirm('「登録済み」の印・手でつないだ記録を外して、未登録に戻しますか？（Googleのカレンダーの予定は何も変わりません）')) return;
        btn.disabled = true;
        fetch('/calendar-registered/' + encodeURIComponent(btn.getAttribute('data-id')) + '/unmark', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json' }
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok || !res.j || !res.j.ok) throw new Error((res.j && res.j.message) || '戻せませんでした');
            var tr = btn.closest('tr');
            if (tr) tr.parentNode.removeChild(tr);
          })
          .catch(function (e) { btn.disabled = false; alert('⚠ ' + (e && e.message ? e.message : '戻せませんでした')); });
      } catch (e) {
        btn.disabled = false;
      }
    });
  });
</script>
@endpush
