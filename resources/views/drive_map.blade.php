@extends('layouts.app')
@section('title', 'ドライブの表とのつなぎ')
@section('h1', '📁 ドライブの表とのつなぎ')
@php($active = 'settings')

{{-- 2026-12-21 小沼さん。正本＝App\Http\Controllers\DriveMapController／ProjectDriveFolder::rowFor。
     ECSのコンテンツが「コンテンツの表（データベースタブ）」のどの行に当たるか＝フォルダをどこに作るか。 --}}
@push('head')
<style>
  .dm-wrap { max-width: 900px; }
  .dm-intro { font-size: 12.5px; color: var(--muted); margin: 0 0 10px; line-height: 1.7; }
  .dm-count { display: flex; gap: 10px; flex-wrap: wrap; margin: 0 0 10px; font-size: 13px; font-weight: 700; }
  .dm-count span { padding: 4px 12px; border-radius: 999px; border: 1px solid var(--line); background: var(--panel); }
  .dm-err { background: var(--danger-soft); border: 1px solid #f0b9b9; color: #b91c1c; border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 12px; }
  .dm-flash { background: var(--ok-soft); border: 1px solid #bbe3c6; color: #15803d; border-radius: 10px; padding: 10px 14px; font-size: 13px; font-weight: 700; margin-bottom: 12px; }
  .dm-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .dm-table th, .dm-table td { border-bottom: 1px solid var(--line); padding: 6px 6px; text-align: left; vertical-align: middle; }
  .dm-table th { font-size: 12px; color: var(--muted); }
  .dm-table select, .dm-table input[type=text] { width: 100%; max-width: 330px; font-size: 13px; }
  .dm-st { font-weight: 700; white-space: nowrap; }
  .dm-st.ok { color: #15803d; } .dm-st.noplace { color: #b45309; } .dm-st.none { color: #b91c1c; }
  .dm-off { color: var(--muted); }
  .dm-bar { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; margin: 8px 0 10px; font-size: 13px; }
  .dm-save { position: sticky; bottom: 0; background: var(--panel); padding: 10px 0; }
  .m-btn { padding: 9px 20px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; border: 1px solid var(--brand-dark); background: var(--brand-fill); color: #fff; }
</style>
@endpush

@section('content')
<div class="dm-wrap">
  <p class="dm-intro">
    案件の「📁 ドライブのフォルダを作る」は、<b>コンテンツの表（データベースタブ）</b>の行を見て、その行の「運営ドライブ」の下にフォルダを作ります。<br>
    名前や略称が表とずれていると「表に無いので作れません」になります。下で、コンテンツごとに<b>表のどの行か</b>を選んで保存してください。
    「（自動）」のままなら、今までどおり名前か略称が同じ行を探します。<br>
    <a href="/masters#contents">← マスタ管理に戻る</a>
  </p>

  @if (session('status'))<div class="dm-flash">{{ session('status') }}</div>@endif
  @if ($why !== '')<div class="dm-err">{{ $why }}</div>@endif
  @if (! $hasCol)<div class="dm-err">まだ準備中です（データベースの列がありません）。デプロイのあとに開き直してください。</div>@endif

  @if ($readable)
    <div class="dm-count">
      <span class="dm-st ok">✅ 作れる {{ $counts['ok'] }}</span>
      <span class="dm-st noplace">⚠ 行はあるが作る場所が無い {{ $counts['noplace'] }}</span>
      <span class="dm-st none">✖ 表の行が無い {{ $counts['none'] }}</span>
      <span class="dm-off">（使っているコンテンツだけ数えています）</span>
    </div>
  @endif

  <form method="POST" action="/masters/drive-map">
    @csrf
    <div class="dm-bar">
      <label><input type="checkbox" id="dmOnlyBad" checked> 作れないものだけ出す</label>
      <label><input type="checkbox" id="dmShowOff"> 使っていないコンテンツも出す</label>
    </div>
    <table class="dm-table">
      <thead><tr><th>ID</th><th>コンテンツ（略称）</th><th>いま</th><th>コンテンツの表のどの行か</th></tr></thead>
      <tbody>
      @foreach ($list as $c)
        <tr data-state="{{ $c['state'] }}" data-active="{{ $c['active'] ? '1' : '0' }}">
          <td class="dm-off">{{ $c['id'] }}</td>
          <td>{{ $c['name'] }}@if ($c['short'] !== '') <span class="dm-off">（{{ $c['short'] }}）</span>@endif @if (! $c['active'])<span class="dm-off">・使っていない</span>@endif</td>
          <td>
            @if ($c['state'] === 'ok')<span class="dm-st ok">✅ {{ $c['hit'] }}</span>
            @elseif ($c['state'] === 'noplace')<span class="dm-st noplace">⚠ {{ $c['hit'] }}（作る場所が無い）</span>
            @elseif ($c['state'] === 'none')<span class="dm-st none">✖ つながらない</span>
            @endif
          </td>
          <td>
            @if ($readable)
              <select name="rows[{{ $c['id'] }}]" @disabled(! $hasCol)>
                <option value="">（自動：名前・略称が同じ行）</option>
                @php($found = false)
                @foreach ($options as $o)
                  @php($sel = $c['service'] === $o['service'])
                  @php($found = $found || $sel)
                  <option value="{{ $o['service'] }}" @selected($sel)>{{ $o['service'] }}@if ($o['short'] !== '')（{{ $o['short'] }}）@endif{{ $o['place'] ? '' : '　※作る場所なし' }}</option>
                @endforeach
                @if ($c['service'] !== '' && ! $found)
                  <option value="{{ $c['service'] }}" selected>{{ $c['service'] }}　※表に見つからない</option>
                @endif
              </select>
            @else
              <input type="text" name="rows[{{ $c['id'] }}]" value="{{ $c['service'] }}" placeholder="表の「サービス」の名前" @disabled(! $hasCol)>
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    <div class="dm-save"><button type="submit" class="m-btn primary" @disabled(! $hasCol)>保存する</button></div>
  </form>
</div>

<script>
(function () {
  var bad = document.getElementById('dmOnlyBad'), off = document.getElementById('dmShowOff');
  function apply() {
    document.querySelectorAll('.dm-table tbody tr').forEach(function (tr) {
      var st = tr.getAttribute('data-state'), act = tr.getAttribute('data-active') === '1';
      var show = (off.checked || act) && (!bad.checked || st === '' || st !== 'ok');
      tr.style.display = show ? '' : 'none';
    });
  }
  bad.addEventListener('change', apply); off.addEventListener('change', apply); apply();
})();
</script>
@endsection
