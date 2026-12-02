@extends('layouts.app')
@section('title', '機材の空き一覧')
@section('h1', '車・音響機材の空き一覧')
@php($active = 'gear')

@push('head')
<style>
  .gr-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 12px; }
  .gr-nav { display: flex; gap: 8px; align-items: center; margin: 0 0 12px; flex-wrap: wrap; }
  .gr-nav b { font-size: 16px; }
  .gr-note { background: var(--warn-soft); border: 1px solid var(--warn-line); color: var(--warn-ink); border-radius: 10px; padding: 10px 14px; font-size: 13px; margin: 0 0 12px; }
  .gr-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 10px; background: var(--panel); }
  table.gr { border-collapse: collapse; font-size: 11px; background: var(--panel); color: var(--ink); }
  table.gr th, table.gr td { border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); padding: 3px 4px; vertical-align: top; }
  table.gr th { background: var(--surface-2); color: var(--muted); font-weight: 700; white-space: nowrap; position: sticky; top: 0; }
  table.gr th.gr-name, table.gr td.gr-name { position: sticky; left: 0; background: var(--surface-2); z-index: 1; white-space: nowrap; font-size: 12px; color: var(--ink); }
  table.gr th.sun { color: var(--danger-ink); }
  table.gr th.sat { color: var(--info-ink); }
  table.gr td.gr-cell { min-width: 64px; max-width: 90px; }
  .gr-ev { display: block; background: var(--ok-soft); border: 1px solid var(--ok-line); color: var(--ok-ink); border-radius: 5px; padding: 1px 4px; margin: 0 0 2px;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 86px; text-decoration: none; }
  .gr-ev.declined { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink); text-decoration: line-through; }
  .gr-ev.multi { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
  .gr-err { color: var(--danger-ink); font-size: 11px; }
  .gr-issues { margin: 18px 0 0; }
  table.gi { width: 100%; border-collapse: collapse; font-size: 13px; background: var(--panel); color: var(--ink); }
  table.gi th, table.gi td { padding: 6px 9px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
  table.gi th { background: var(--surface-2); color: var(--muted); font-size: 11.5px; }
  .gi-type { display: inline-block; font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: var(--warn-soft); color: var(--warn-ink); white-space: nowrap; }
  .gi-type.t-b, .gi-type.t-d { background: var(--danger-soft); color: var(--danger-ink); }
  .gi-type.t-e { background: var(--info-soft); color: var(--info-ink); }   /* カレンダー未登録＝押さえたか分からない（注意の色にしない） */
  .gr-empty { background: var(--panel); border: 1px dashed var(--line); border-radius: 10px; padding: 16px; font-size: 13px; color: var(--muted); }
</style>
@endpush

{{-- 車・音響機材の空き一覧＋食い違い一覧（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
     予約の正はGoogleカレンダー（機材のリソースカレンダー）。ここは開いた人の鍵で読んで並べるだけ（数分とっておく）。 --}}
@section('content')
  {{-- 音響／車両の切り替え（2026-12-02）。リンクはコントローラで作る（拠点・月を保つ）。 --}}
  <div class="gr-nav">
    @foreach ($kindTabs as $kt)
      <a class="btn {{ $kt['active'] ? 'primary' : '' }}" href="{{ $kt['href'] }}">{{ $kt['text'] }}</a>
    @endforeach
  </div>

  <p class="gr-intro">
    @if ($isVehicle)
      車（IKUSAカーなど）ごとのGoogleカレンダー（リソースカレンダー）の予定を、月の表にしています。<b>予約の正はGoogleカレンダー</b>です（ECSは読むだけ）。
      押さえる・外すは<b>案件編集の「移動・車両」の下の「押さえている車（カレンダーより）」</b>から。「IKUSAカー2台」なら2台押さえます。<br>
      下の<b>食い違い</b>は、週1回のアサイン表とカレンダーの見比べの代わりです（押さえ忘れ・台数不足・同じ日の重なり・中止なのに入ったまま・断られたまま・カレンダー未登録）。
    @else
      機材ごとのGoogleカレンダー（リソースカレンダー）の予定を、月の表にしています。<b>予約の正はGoogleカレンダー</b>です（ECSは読むだけ）。
      押さえる・外すは<b>案件編集の「押さえている機材（カレンダーより）」</b>から。<br>
      下の<b>食い違い</b>は、週1回のアサイン表とカレンダーの見比べの代わりです（押さえ忘れ・同じ日の重なり・中止なのに入ったまま・断られたまま・カレンダー未登録）。
    @endif
    @if ($officeScope)
      <br>※ いまは <b>{{ $officeScope }}</b> の機材・案件だけを出しています。
    @endif
  </p>

  @include('partials.office_switch')

  <div class="gr-nav">
    <a class="btn" href="/gear?ym={{ $prevYm }}{{ $officeQs }}">◀ 前の月</a>
    <b>{{ $monthText }}</b>
    <a class="btn" href="/gear?ym={{ $nextYm }}{{ $officeQs }}">次の月 ▶</a>
  </div>

  @if (! $gcal['configured'])
    <div class="gr-note">Googleカレンダーとの連携は、まだ準備中です（管理者の設定待ち）。</div>
  @elseif (! $gcal['linked'])
    <div class="gr-note">機材のカレンダーを読むには、<a href="/mypage">マイページでGoogle連携してください</a>（マイページの「🔗 Googleカレンダーと連携する」）。</div>
  @elseif ($error !== '')
    <div class="gr-note">{{ $error }}</div>
  @endif

  @if ($gears->isEmpty())
    <div class="gr-empty">この拠点の{{ $kindText }}は、まだ台帳にありません（設定画面の「車・音響機材のカレンダー（台帳）」で足せます）。</div>
  @elseif ($days)
    <div class="gr-wrap">
      <table class="gr">
        <thead>
          <tr>
            <th class="gr-name">{{ $gearHead }}</th>
            @foreach ($dayHeads as $dh)
              <th class="{{ $dh['cls'] }}">{{ $dh['num'] }}<br>{{ $dh['wd'] }}</th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          @foreach ($gears as $g)
            <tr>
              <td class="gr-name">{{ $g->label }}@if (! $officeScope)<br><span style="color:var(--muted); font-size:10.5px;">{{ $g->office }}</span>@endif
                @if (isset($gearErrors[$g->id]))<br><span class="gr-err" title="{{ $gearErrors[$g->id] }}">⚠ 読めませんでした</span>@endif
              </td>
              @foreach ($days as $d)
                <td class="gr-cell">
                  @foreach ($cells[$g->id][$d] ?? [] as $c)
                    @if ($c['project'])
                      <a class="gr-ev {{ $c['cls'] }}" href="/project-form?project={{ urlencode($c['project']) }}" title="{{ $c['title'] }}">{{ $c['short'] }}</a>
                    @else
                      <span class="gr-ev {{ $c['cls'] }}" title="{{ $c['title'] }}">{{ $c['short'] }}</span>
                    @endif
                  @endforeach
                </td>
              @endforeach
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <p class="gr-intro" style="margin-top:6px;">緑＝押さえ済み／黄＝同じ日に2件以上／赤の取り消し線＝断られた（重なり）。マスにマウスを乗せると題名が全部出ます。押すと案件を開きます（ECSの案件とつながっている予定だけ）。</p>
  @endif

  @if ($gcal['configured'] && $gcal['linked'] && $error === '')
    <div class="gr-issues">
      <h2 style="font-size:16px; margin:0 0 8px;">食い違い（{{ $kindText }}・{{ $monthText }}）</h2>
      @if (! $issues)
        <div class="gr-empty">食い違いはありません。</div>
      @else
        <table class="gi">
          <thead><tr><th>日</th><th>種類</th><th>中身</th><th></th></tr></thead>
          <tbody>
            @foreach ($issues as $is)
              <tr>
                <td style="white-space:nowrap;">{{ $is['dayText'] }}</td>
                <td><span class="gi-type t-{{ $is['type'] }}">{{ $is['typeText'] }}</span></td>
                <td>{{ $is['text'] }}</td>
                <td style="white-space:nowrap;">@if ($is['project_id'])<a href="/project-form?project={{ urlencode($is['project_id']) }}">案件を開く</a>@endif</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  @endif
@endsection
