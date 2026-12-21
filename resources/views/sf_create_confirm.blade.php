@extends('layouts.app')
@section('title', 'カレンダーとフォルダの確認')
@section('h1', '📋 カレンダーとフォルダの確認')
@php($active = 'mypage')

{{-- 2026-12-21 小沼さん。正本＝App\Support\SfCreateConfirm／App\Http\Controllers\SfCreateConfirmController。
     SFの商談を登録したあと、作る予定とフォルダを並べて確かめてから「OK・作成」で作る。
     違っていたら「✏ 直す」＝案件の編集画面（保存するとこの一覧に戻る）。 --}}
@push('head')
<style>
  .cf-wrap { max-width: 1100px; }
  .cf-intro { font-size: 13px; color: var(--muted); margin: 0 0 12px; line-height: 1.8; }
  .cf-err { background: var(--danger-soft); border: 1px solid #f0b9b9; color: #b91c1c; border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
  .cf-flash { background: var(--ok-soft); border: 1px solid #bbe3c6; color: #15803d; border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-bottom: 12px; line-height: 1.8; }
  .cf-flash b { font-weight: 700; }
  .cf-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .cf-table th, .cf-table td { border-bottom: 1px solid var(--line); padding: 9px 8px; text-align: left; vertical-align: top; }
  .cf-table th { font-size: 12px; color: var(--muted); white-space: nowrap; }
  .cf-name { font-weight: 700; }
  .cf-sub { font-size: 12px; color: var(--muted); line-height: 1.7; }
  .cf-item { margin: 2px 0 6px; line-height: 1.6; }
  .cf-label { font-size: 11.5px; color: var(--muted); }
  .cf-ok { color: #15803d; font-weight: 700; }
  .cf-ng { color: #b91c1c; font-size: 12.5px; }
  .cf-stale { color: #b45309; font-size: 12px; font-weight: 700; }
  .cf-pick { display: inline-flex; gap: 4px; align-items: center; font-weight: 700; cursor: pointer; }
  .cf-edit { display: inline-block; padding: 5px 12px; border: 1px solid var(--line); border-radius: 8px; font-size: 12.5px; text-decoration: none; color: var(--ink); background: var(--panel); white-space: nowrap; }
  .cf-save { position: sticky; bottom: 0; background: var(--panel); padding: 12px 0; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
  .cf-btn { padding: 10px 26px; border-radius: 8px; font-size: 14px; font-weight: 700; cursor: pointer; font-family: inherit; border: 1px solid var(--brand-dark); background: var(--brand-fill); color: #fff; }
  .cf-btn[disabled] { opacity: .45; cursor: not-allowed; }
</style>
@endpush

@section('content')
<div class="cf-wrap">
  <p class="cf-intro">
    案件を登録しました。<b>まだカレンダーの予定とドライブのフォルダは作っていません。</b><br>
    下の一覧で、作る予定（カレンダー・予定名・日）とフォルダ（場所・名前）が合っているか確かめてください。
    違っていたら「<b>✏ 直す</b>」で案件の中身を直します（予定名・フォルダ名は案件の中身から決まります。「確定」を押すとこの一覧に戻ります）。
    合っていたら下の「<b>OK・作成</b>」を押してください。チェックを外したものは作りません。
  </p>

  @if (session('error'))<div class="cf-err">{{ session('error') }}</div>@endif
  @if (session('status'))<div class="cf-flash">{{ session('status') }}</div>@endif
  @if (session('done_lines'))
    <div class="cf-flash"><b>作成しました。</b><br>@foreach ((array) session('done_lines') as $line){{ $line }}<br>@endforeach</div>
  @endif

  @php($canMake = false)
  <form method="POST" action="/sf-create-confirm/run" id="cfForm">
    @csrf
    <input type="hidden" name="self" value="{{ $self }}">
    <table class="cf-table">
      <thead>
        <tr>
          <th>案件</th>
          @if ($cal)<th>📅 カレンダー</th>@endif
          @if ($folder)<th>📁 ドライブのフォルダ</th>@endif
          <th></th>
        </tr>
      </thead>
      <tbody>
      @forelse ($rows as $r)
        @if ($r['missing'])
          <tr><td colspan="4" class="cf-ng">案件 {{ $r['id'] }} が見つかりません（消されたかもしれません）。</td></tr>
          @continue
        @endif
        @php($i = $r['info'])
        <tr>
          <td>
            <div class="cf-name">{{ $i['date'] }}　{{ $i['name'] !== '' ? $i['name'] : '（案件名なし）' }}</div>
            <div class="cf-sub">
              クライアント：{{ $i['client'] !== '' ? $i['client'] : '（空）' }}<br>
              コンテンツ：{{ $i['content'] !== '' ? $i['content'] : '（空）' }}／拠点：{{ $i['office'] !== '' ? $i['office'] : '（空）' }}<br>
              時間：{{ $i['time'] !== '' ? $i['time'] : '（空）' }}／会場：{{ $i['location'] !== '' ? $i['location'] : '（空）' }}<br>
              営業担当：{{ $i['sales'] !== '' ? $i['sales'] : '（空）' }}
            </div>
          </td>
          @if (! $r['allowed'])
            <td colspan="{{ ($cal ? 1 : 0) + ($folder ? 1 : 0) }}" class="cf-ng">この案件は作れません（ほかの拠点の案件です）。</td>
          @else
            @if ($cal)
              <td>
                @php($c = $r['cal'])
                @if ($c['state'] === 'done')
                  <span class="cf-ok">✅ カレンダー登録ずみ</span>
                @elseif ($c['state'] === 'blocked')
                  <span class="cf-ng">作れません：{{ $c['reason'] }}</span>
                @else
                  @php($canMake = true)
                  <label class="cf-pick"><input type="checkbox" name="cal_ids[]" value="{{ $r['id'] }}" checked> 作る</label>
                  @if ($c['state'] === 'stale')<div class="cf-stale">前に入れた予定と中身が変わっています（作成で直します）</div>@endif
                  @foreach ($c['items'] as $it)
                    <div class="cf-item"><span class="cf-label">{{ $it['label'] }}</span><br>{{ $it['when'] }}　<b>{{ $it['summary'] }}</b></div>
                  @endforeach
                @endif
              </td>
            @endif
            @if ($folder)
              <td>
                @php($f = $r['folder'])
                @if ($f['state'] === 'done')
                  <span class="cf-ok">✅ フォルダはもうあります</span>
                  @if (! empty($f['url']))<a href="{{ $f['url'] }}" target="_blank" rel="noopener noreferrer">開く</a>@endif
                @elseif ($f['state'] === 'blocked')
                  <span class="cf-ng">作れません：{{ $f['reason'] }}</span>
                @else
                  @php($canMake = true)
                  <label class="cf-pick"><input type="checkbox" name="folder_ids[]" value="{{ $r['id'] }}" checked> 作る</label>
                  <div class="cf-item"><span class="cf-label">場所</span><br><a href="{{ $f['parent_url'] }}" target="_blank" rel="noopener noreferrer">{{ $f['parent_name'] }}</a></div>
                  <div class="cf-item"><span class="cf-label">名前</span><br><b>{{ $f['name'] }}</b></div>
                @endif
              </td>
            @endif
          @endif
          <td>
            @if ($r['allowed'])
              <a class="cf-edit" href="/project-form?project={{ urlencode($r['id']) }}&return_to={{ urlencode($self) }}">✏ 直す</a>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="4" class="cf-sub">確かめる案件がありません。</td></tr>
      @endforelse
      </tbody>
    </table>
    <div class="cf-save">
      <button type="submit" class="cf-btn" @if (! $canMake) disabled @endif>OK・作成</button>
      <a href="{{ $back }}">作らずに{{ $backLabel }}へ戻る</a>
      <span class="cf-sub">あとからでも、案件の編集画面の「📁 ドライブのフォルダを作る」「📅 カレンダーに登録」で作れます。</span>
    </div>
  </form>
</div>
<script>
  // 作るのに数秒かかるので、待っているあいだに2回押されないようにする（同じ予定・フォルダが2つできるのを防ぐ）。
  document.getElementById('cfForm').addEventListener('submit', function (e) {
    var picked = this.querySelectorAll('input[name="cal_ids[]"]:checked, input[name="folder_ids[]"]:checked').length;
    if (!picked) { e.preventDefault(); alert('作るものにチェックがありません。'); return; }
    var b = this.querySelector('.cf-btn');
    b.disabled = true;
    b.textContent = '作成中…（そのままお待ちください）';
  });
</script>
@endsection
