{{-- 「SFで更新されました」の知らせ（2026-12-23 小沼さん）。マイページと案件の編集画面で使う。中身の正本＝App\Support\SfChange。
     渡すもの：$sfChanges（SfChange::view の並び）・$sfcFrom（'mypage'／'form'）・$sfcBackId（編集画面で開いている案件ID）。
     ⚠ 案件フォーム（projForm）の外に置くこと（フォームの入れ子で下の欄が送られなくなるため）。JSなしで動く。 --}}
@if (count($sfChanges ?? []) > 0 || session('sfc_status') || session('sfc_error'))
<style>
  .sfc { border: 2px solid var(--brand, #2563eb); border-radius: 12px; margin: 0 0 12px; padding: 10px 14px; background: var(--panel, #fff); color: var(--ink, #2c2018); font-size: 13px; }
  .sfc h4 { margin: 0 0 2px; font-size: 14px; }
  .sfc-sub { font-size: 12px; color: var(--muted, #8a7a6b); line-height: 1.7; }
  .sfc-wrap { overflow-x: auto; }
  .sfc table { width: 100%; border-collapse: collapse; margin: 8px 0; }
  .sfc th, .sfc td { border: 1px solid var(--line, #e6d8c8); padding: 6px 8px; text-align: left; vertical-align: top; }
  .sfc th { width: 1%; white-space: nowrap; font-size: 12px; background: var(--surface-2, #faf7f1); }
  .sfc label { display: block; line-height: 1.8; cursor: pointer; }
  .sfc-new { font-weight: 700; }
  .sfc-hand { color: var(--warn-ink, #92600a); font-size: 11.5px; }
  .sfc-notes { margin: 6px 0; padding-left: 18px; line-height: 1.7; }
  .sfc-ops { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
  .sfc-flash { margin: 0 0 12px; border-radius: 8px; padding: 8px 12px; font-size: 13px; }
  .sfc-flash.ok { background: var(--ok-soft, #eaf5ea); color: var(--ok-ink, #166534); }
  .sfc-flash.err { background: var(--danger-soft, #fdecec); color: var(--danger-ink, #b91c1c); font-weight: 700; }
</style>
<div style="{{ ($sfcFrom ?? '') === 'mypage' ? 'margin:4px 14px 14px;' : '' }}" id="sfChanges">
  @if (session('sfc_status'))<div class="sfc-flash ok">{{ session('sfc_status') }}</div>@endif
  @if (session('sfc_error'))<div class="sfc-flash err">{{ session('sfc_error') }}</div>@endif
  @foreach (($sfChanges ?? []) as $c)
    <form class="sfc" method="POST" action="/sf-change/{{ $c['item']->id }}">
      @csrf
      <input type="hidden" name="token" value="{{ $c['token'] }}">
      <input type="hidden" name="from" value="{{ $sfcFrom ?? 'mypage' }}">
      @if (!empty($sfcBackId))<input type="hidden" name="back_id" value="{{ $sfcBackId }}">@endif
      <h4>🔄 Salesforceで更新されました。ECSの情報も更新しますか？</h4>
      <div class="sfc-sub"><a href="/project-form?project={{ urlencode($c['project']->id) }}"><b>{{ $c['name'] }}</b></a>（{{ $c['at'] }} に気づきました）</div>
      @if (count($c['rows']))
        <div class="sfc-wrap"><table>
          @foreach ($c['rows'] as $r)
            <tr>
              <th>{{ $r['label'] }}</th>
              <td>
                @foreach ($r['options'] as $k => $o)
                  <label><input type="radio" name="pick[{{ $r['field'] }}]" value="{{ $k }}" {{ $r['default'] === $k ? 'checked' : '' }}> <span class="sfc-new">{{ $o['text'] }}</span> <span class="sfc-sub">（{{ $o['from'] }}）</span></label>
                @endforeach
                <label><input type="radio" name="pick[{{ $r['field'] }}]" value="keep" {{ $r['default'] === 'keep' ? 'checked' : '' }}> 今のまま：{{ $r['now'] !== '' ? $r['now'] : '（空）' }}
                  @if ($r['touched'])<span class="sfc-hand">✏ ECSで直してある項目です</span>@elseif ($r['shorter'] ?? false)<span class="sfc-hand">📍 今のほうがくわしい住所です</span>@endif</label>
              </td>
            </tr>
          @endforeach
        </table></div>
      @endif
      @if (count($c['notes']))
        <ul class="sfc-notes">@foreach ($c['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul>
      @endif
      <div class="sfc-ops">
        @if (count($c['rows']))
          <button class="btn sm primary" type="submit" name="do" value="apply">OK・選んだ内容でECSを更新</button>
          <button class="btn sm" type="submit" name="do" value="keep">ECSはこのまま</button>
        @else
          <button class="btn sm primary" type="submit" name="do" value="keep">確認した</button>
        @endif
      </div>
    </form>
  @endforeach
</div>
@endif
