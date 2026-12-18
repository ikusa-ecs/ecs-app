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
  /* 前後の月（3日ずつ）は薄く（12/3） */
  table.gr th.out, table.gr td.out { background: var(--surface-2); opacity: .75; }
  table.gr tr.gr-band th { position: static; border-top: 2px solid var(--line); }
  table.gr tr.gr-band th.gr-name { font-size: 13px; font-weight: 800; color: var(--ink); }
  table.gr td.gr-cell { min-width: 64px; max-width: 90px; }
  .gr-ev { display: block; background: var(--ok-soft); border: 1px solid var(--ok-line); color: var(--ok-ink); border-radius: 5px; padding: 1px 4px; margin: 0 0 2px;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 86px; text-decoration: none; }
  .gr-ev.declined { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink); text-decoration: line-through; }
  .gr-ev.multi { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
  /* 連日の予定は隣の日のマスまで帯を伸ばして1本に見せる（12/3）。題名は帯の頭だけ */
  .gr-ev.join-l, .gr-ev.join-lr { margin-left: -5px; border-left: 0; border-top-left-radius: 0; border-bottom-left-radius: 0; }
  .gr-ev.join-l, .gr-ev.join-lr { position: relative; z-index: 0; }
  .gr-ev.join-r, .gr-ev.join-lr { margin-right: -5px; border-right: 0; border-top-right-radius: 0; border-bottom-right-radius: 0; }
  /* 帯の頭の題名は、つながる次の日の帯の上まではみ出して読めるように */
  .gr-ev.join-r { max-width: none; overflow: visible; position: relative; z-index: 1; }
  table.gr td.gr-name { z-index: 3; }
  .gr-err { color: var(--danger-ink); font-size: 11px; }
  /* 故障中・修理中の機材はグレー（12/3） */
  /* 期間の日のマスだけ斜線のグレー（12/3「何日から何日」） */
  table.gr td.gr-cell.rep { background: repeating-linear-gradient(45deg, var(--surface-2) 0 6px, var(--line) 6px 8px); color: var(--muted); }
  table.gr td.gr-cell.rep .gr-ev { opacity: .5; }
  /* 車が全部出払っている日（12/3）：日付と列を赤っぽく */
  table.gr tr.gr-band th.full { background: var(--danger-soft); color: var(--danger-ink); }
  table.gr td.gr-cell.full:not(.rep) { background: var(--danger-soft); }
  .gr-full { display: inline-block; font-size: 10px; font-weight: 800; color: var(--danger-ink); }
  .gr-rep { display: block; font-size: 10.5px; font-weight: 700; color: var(--danger-ink); }
  .gr-issues { margin: 18px 0 0; }
  table.gi { width: 100%; border-collapse: collapse; font-size: 13px; background: var(--panel); color: var(--ink); }
  table.gi th, table.gi td { padding: 6px 9px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
  table.gi th { background: var(--surface-2); color: var(--muted); font-size: 11.5px; }
  .gi-type { display: inline-block; font-size: 11px; font-weight: 800; padding: 1px 8px; border-radius: 999px; background: var(--warn-soft); color: var(--warn-ink); white-space: nowrap; }
  .gi-type.t-b, .gi-type.t-d { background: var(--danger-soft); color: var(--danger-ink); }
  .gi-type.t-e { background: var(--info-soft); color: var(--info-ink); }   /* カレンダー未登録＝押さえたか分からない（注意の色にしない） */
  .gr-empty { background: var(--panel); border: 1px dashed var(--line); border-radius: 10px; padding: 16px; font-size: 13px; color: var(--muted); }
  /* 案件ごとの押さえ状況（12/3）：済み＝緑／まだ＝赤／未記入＝黄／未登録・読めず＝青／不要＝灰 */
  .gp-chip { display: inline-block; font-size: 11.5px; font-weight: 700; padding: 1px 8px; border-radius: 999px; margin: 0 4px 2px 0; white-space: nowrap; border: 1px solid transparent; }
  .gp-chip.ok { background: var(--ok-soft); border-color: var(--ok-line); color: var(--ok-ink); }
  .gp-chip.todo { background: var(--danger-soft); border-color: var(--danger-line); color: var(--danger-ink); }
  .gp-chip.blank { background: var(--warn-soft); border-color: var(--warn-line); color: var(--warn-ink); }
  .gp-chip.unlinked, .gp-chip.unknown { background: var(--info-soft); color: var(--info-ink); }
  .gp-chip.none { background: var(--surface-2); color: var(--muted); font-weight: 400; }
  #gpTable.only-open tr.gp-done { display: none; }
  /* 日付ごとに背景を交互に（12/3）。日が変わると色が切り替わる */
  #gpTable tr.gp-band td { background: var(--brand-soft); }
  #gpTable th { white-space: nowrap; }
  /* 音響＝紫・車＝青で色分け（12/3 小沼さん「ヘッダーってわかるように」）。見出しは濃く・中のマスは薄く。
     色は半透明で重ねる＝画面の色（ダーク含む）を選んでいても読める。月の表の見出しも同じ色。 */
  /* 見出しは動かないマス（sticky）なので、下に元の地の色を敷く＝スクロールした表が透けない */
  table.gi th.gk-audio, table.gr th.gk-audio { background: linear-gradient(rgba(124, 58, 237, .22), rgba(124, 58, 237, .22)), var(--surface-2); color: var(--ink); }
  table.gi th.gk-vehicle, table.gr th.gk-vehicle { background: linear-gradient(rgba(37, 99, 235, .22), rgba(37, 99, 235, .22)), var(--surface-2); color: var(--ink); }
  #gpTable td.gk-audio { background: rgba(124, 58, 237, .05); border-left: 3px solid rgba(124, 58, 237, .45); }
  #gpTable td.gk-vehicle { background: rgba(37, 99, 235, .05); border-left: 3px solid rgba(37, 99, 235, .45); }
  .gp-sub { color: var(--muted); font-size: 11px; }
  /* 実施形態のバッジ。色は案件一覧・アサイン画面と同じ（assign.blade.php の .fbadge と合わせる） */
  .fbadge { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 6px; }
  .fbadge.fmt-real   { background: #e7f0e9; color: #3f7d52; }
  .fbadge.fmt-long   { background: #fdecd9; color: #b4530a; }
  .fbadge.fmt-online { background: #e3edf7; color: #2c6ca0; }
  .fbadge.fmt-arena  { background: #efe6f6; color: var(--accent2-ink); }
  .fbadge.fmt-other  { background: #e1f1ee; color: #0f766e; }
  .fbadge.fmt-etc    { background: var(--chip-bg); color: #7a6a58; }
  td.gp-short { color: var(--danger-ink); font-weight: 700; }   /* アサインが運営人数に足りない */
  .gp-pick { display: inline-flex; gap: 4px; align-items: center; margin-top: 2px; }
  .gp-pick[hidden] { display: none; }
  .gp-edit { font-size: 11px; padding: 0 6px; margin-left: 2px; border: 1px solid var(--line); border-radius: 6px; background: var(--panel); color: var(--muted); cursor: pointer; }
  .gp-pick select { font-size: 12px; padding: 2px 4px; max-width: 130px; }
  .gp-pick .btn { font-size: 12px; padding: 2px 10px; white-space: nowrap; }
  /* この表から押さえる（12/3） */
  .gp-hold { font-size: 12px; padding: 2px 10px; white-space: nowrap; margin-top: 2px; }
  .gp-box { margin-top: 4px; font-size: 12px; background: var(--panel); border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; min-width: 200px; }
  .gp-box .gp-g { display: flex; align-items: center; gap: 6px; padding: 2px 0; white-space: nowrap; }
  .gp-box .free { color: var(--ok-ink); } .gp-box .busy { color: var(--danger-ink); white-space: normal; }
  .gp-box .btn { font-size: 11.5px; padding: 1px 8px; }
</style>
@endpush

{{-- 車・音響機材の空き一覧＋食い違い一覧（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
     予約の正はGoogleカレンダー（機材のリソースカレンダー）。ここは開いた人の鍵で読んで並べるだけ（数分とっておく）。 --}}
@section('content')
  {{-- 音響と車は1ページに上下で並べる（2026-12-03 小沼さん「同じページに出してほしい・上下で並べてすぐわかるように」）。
       日付の列がずれないよう表は1つ。種類ごとに見出しの帯（日付つき）を入れる。 --}}
  <p class="gr-intro">
    音響機材・車（IKUSAカーなど）ごとのGoogleカレンダー（リソースカレンダー）の予定を、月の表にしています。<b>上が音響機材・下が車</b>で、日付の列はそろっています。<b>予約の正はGoogleカレンダー</b>です（ECSは読むだけ）。<br>
    押さえる・外すは<b>案件編集の「押さえている機材（カレンダーより）」「押さえている車（カレンダーより）」</b>から。「IKUSAカー2台」なら2台押さえます。<br>
    下の<b>食い違い</b>は、週1回のアサイン表とカレンダーの見比べの代わりです（押さえ忘れ・台数不足・同じ日の重なり・中止なのに入ったまま・断られたまま・カレンダー未登録）。
    @if ($officeScope)
      <br>※ いまは <b>{{ $officeScope }}</b> の機材・車・案件だけを出しています。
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
    <div class="gr-note">機材のカレンダーを読むには、<a href="/google-calendar/connect?back=/gear"><b>🔗 Googleカレンダーと連携</b></a>してください（はじめに1回だけ・連携が済むとこの画面に戻ります）。</div>
  @elseif ($error !== '')
    <div class="gr-note">{{ $error }}</div>
  @endif

  @if (! $anyGear)
    <div class="gr-empty">この拠点の音響機材・車は、まだ台帳にありません（設定画面の「車・音響機材のカレンダー（台帳）」で足せます）。</div>
  @elseif ($days)
    <div class="gr-wrap">
      <table class="gr">
        @foreach ($sections as $sec)
          <tbody id="gear-{{ $sec['kind'] }}">
            {{-- 種類の帯（見出し）＋日付。下の段でも日付・曜日が読めるよう帯ごとに出す --}}
            <tr class="gr-band">
              <th class="gr-name gk-{{ $sec['kind'] === 'vehicle' ? 'vehicle' : 'audio' }}">{{ $sec['kind'] === 'vehicle' ? '🚐' : '🔊' }} {{ $sec['kindText'] }}</th>
              @foreach ($dayHeads as $dh)
                <th class="{{ $dh['cls'] }} {{ isset($sec['full'][$dh['date']]) ? 'full' : '' }}" @if (isset($sec['full'][$dh['date']])) title="車が全部出払い" @endif>{{ $dh['num'] }}<br>{{ $dh['wd'] }}@if (isset($sec['full'][$dh['date']]))<br><span class="gr-full">満車</span>@endif</th>
              @endforeach
            </tr>
            @if ($sec['gears']->isEmpty())
              <tr><td class="gr-name" style="color:var(--muted);">（台帳になし）</td><td colspan="{{ count($days) }}"></td></tr>
            @endif
            @foreach ($sec['gears'] as $g)
              <tr>
                <td class="gr-name">{{ $g->label }}
                  @if (isset($sec['repair'][$g->id]))<span class="gr-rep">🔧{{ $sec['repair'][$g->id]['text'] }}</span>@endif
                  @if (! $officeScope)<br><span style="color:var(--muted); font-size:10.5px;">{{ $g->office }}</span>@endif
                  @if (isset($sec['gearErrors'][$g->id]))<br><span class="gr-err" title="{{ $sec['gearErrors'][$g->id] }}">⚠ 読めませんでした</span>@endif
                </td>
                @foreach ($dayHeads as $dh)
                  <td class="gr-cell {{ $dh['out'] ? 'out' : '' }} {{ isset($sec['full'][$dh['date']]) ? 'full' : '' }} {{ isset($sec['repair'][$g->id]['days'][$dh['date']]) ? 'rep' : '' }}" @if (isset($sec['repair'][$g->id]['days'][$dh['date']])) title="🔧{{ $sec['repair'][$g->id]['text'] }}" @endif>
                    @foreach ($sec['cells'][$g->id][$dh['date']] ?? [] as $c)
                      @if ($c['project'])
                        <a class="gr-ev {{ $c['cls'] }}" href="/project-form?project={{ urlencode($c['project']) }}" title="{{ $c['title'] }}">{{ $c['head'] ? $c['short'] : "\u{00A0}" }}</a>
                      @else
                        <span class="gr-ev {{ $c['cls'] }}" title="{{ $c['title'] }}">{{ $c['head'] ? $c['short'] : "\u{00A0}" }}</span>
                      @endif
                    @endforeach
                  </td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        @endforeach
      </table>
    </div>
    <p class="gr-intro" style="margin-top:6px;">斜線のグレー＝🔧故障中・修理中の期間（設定画面の「車・音響機材のカレンダー（台帳）」で、いつから〜いつまでを入れます。その期間の案件では押さえられません）。日付が赤い「満車」＝その日は車が全部出払い（予定あり・故障・修理）。緑＝押さえ済み／黄＝同じ日に2件以上／赤の取り消し線＝断られた（重なり）。マスにマウスを乗せると題名が全部出ます。押すと案件を開きます（ECSの案件とつながっている予定だけ）。</p>
  @endif

  @if ($gcal['configured'] && $gcal['linked'] && $error === '')
    {{-- 案件ごとの押さえ状況（2026-12-03 小沼さん「不要なのか、まだ押さえていないのか分かるように」）。中身はコントローラ（GearCalendars::chips）で作る。 --}}
    <div class="gr-issues">
      <h2 style="font-size:16px; margin:0 0 4px;">案件ごとの押さえ状況（{{ $monthText }}）</h2>
      <p class="gr-intro" style="margin-bottom:6px;">
        <span class="gp-chip ok">✅ 押さえ済み</span><span class="gp-chip todo">⚠ まだ</span><span class="gp-chip blank">未記入</span>＝案件編集で選ばれていない（要るか要らないか未定）
        <span class="gp-chip none">不要（会場音響・電車など）</span><span class="gp-chip unlinked">🔗 カレンダー未登録</span>
        <label style="margin-left:8px; white-space:nowrap;"><input type="checkbox" id="gpOnlyOpen" checked> まだ・未記入がある案件だけ</label>
      </p>
      @if (! $projectRows)
        <div class="gr-empty">この月の案件はありません。</div>
      @else
        <table class="gi only-open" id="gpTable">
          <thead><tr><th>日</th><th>時間</th><th>形態</th><th>案件</th><th>D</th><th>お客様</th><th>アサイン</th><th class="gk-audio">🔊 音響機材</th><th class="gk-vehicle">🚐 車</th></tr></thead>
          <tbody>
            @foreach ($projectRows as $r)
              <tr class="{{ $r['open'] ? '' : 'gp-done' }} {{ $r['band'] ? 'gp-band' : '' }}">
                <td style="white-space:nowrap;">{{ $r['dayText'] }}</td>
                {{-- 時間＝スタッフの集合〜解散。下の小さい字＝イベントの開始〜終了（12/3） --}}
                <td style="white-space:nowrap;">
                  {{ $r['timeText'] !== '' ? $r['timeText'] : '—' }}
                  @if ($r['eventTimeText'] !== '')<br><span class="gp-sub">イベント {{ $r['eventTimeText'] }}</span>@endif
                </td>
                <td style="white-space:nowrap;">@if ($r['format'] !== '')<span class="fbadge {{ $r['formatCls'] }}">{{ $r['format'] }}</span>@else<span class="gp-sub">—</span>@endif</td>
                <td><a href="/project-form?project={{ urlencode($r['id']) }}">{{ $r['name'] }}</a></td>
                <td style="white-space:nowrap;">@if ($r['director'] !== ''){{ $r['director'] }}@else<span class="gp-sub">未定</span>@endif</td>
                <td style="white-space:nowrap;">{{ $r['guestText'] }}</td>
                <td style="white-space:nowrap;" class="{{ $r['assignShort'] ? 'gp-short' : '' }}">{{ $r['assignText'] }}</td>
                @foreach (['audio', 'vehicle'] as $k)
                  <td class="gk-{{ $k }}">
                    @foreach ($r[$k] as $c)<span class="gp-chip {{ $c['cls'] }}" title="{{ $c['title'] }}">{{ $c['text'] }}</span>@endforeach
                    {{-- 最後に変えた日と人（12/18 小沼さん）。くわしくは案件の編集履歴 --}}
                    @if (! empty($r['edited'][$k]))<div class="gp-sub gp-edited" title="{{ $r['edited'][$k]['title'] }}">✎ {{ $r['edited'][$k]['text'] }}</div>@endif
                    {{-- 未記入なら、ここで選んで決める（12/3）。選択肢は案件編集と同じ。複数を組み合わせるときは案件編集で。 --}}
                    {{-- 決まっている欄も「✏ 変える」で選び直せる（12/3）。押さえ済みの号機はカレンダーから外す（ここで変えても招待は外れない） --}}
                    @if ($r['choices'][$k] && ! $r['blank'][$k])
                      <button type="button" class="gp-edit" title="ここで選び直す（押さえてある号機は、カレンダーの招待はそのまま）">✏ 変える</button>
                    @endif
                    @if ($r['choices'][$k])
                      <span class="gp-pick" data-id="{{ $r['id'] }}" data-field="{{ $gearFields[$k] }}" @if (! $r['blank'][$k]) hidden @endif>
                        <select aria-label="選ぶ">
                          <option value="">選ぶ…</option>
                          @foreach ($r['choices'][$k] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                        </select>
                        <button type="button" class="btn" disabled>決める</button>
                      </span>
                    @endif
                    @if ($r['canHold'][$k])
                      <div><button type="button" class="btn gp-hold" data-id="{{ $r['id'] }}" data-kind="{{ $k }}">🔍 空きを見て押さえる</button></div>
                    @endif
                  </td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
        <script>
          (function () {
            var box = document.getElementById('gpOnlyOpen'), t = document.getElementById('gpTable');
            if (box && t) box.addEventListener('change', function () { t.classList.toggle('only-open', box.checked); });
            // 「✏ 変える」：隣の選ぶ欄を出す・隠す
            document.querySelectorAll('.gp-edit').forEach(function (b) {
              b.addEventListener('click', function () {
                var w = b.parentNode.querySelector('.gp-pick');
                if (w) w.hidden = !w.hidden;
              });
            });
            // 未記入を決める・選び直す：/projects/cells に1項目だけ送る（拠点チェック・編集履歴はそちらで効く）→ 画面を読み直す
            document.querySelectorAll('.gp-pick').forEach(function (w) {
              var sel = w.querySelector('select'), btn = w.querySelector('button');
              sel.addEventListener('change', function () { btn.disabled = sel.value === ''; });
              btn.addEventListener('click', function () {
                if (sel.value === '') return;
                var body = { id: w.dataset.id };
                body[w.dataset.field] = sel.value;
                btn.disabled = true; btn.textContent = '保存中…';
                fetch('/projects/cells', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}','Accept': 'application/json' },
                  body: JSON.stringify(body)
                })
                  .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
                  .then(function (res) {
                    // ② カレンダーにも反映したとき・できなかったときの知らせ（12/3）
                    if (res && res.gear && res.gear.length) alert(res.gear.join('\n'));
                    location.reload();
                  })
                  .catch(function (e) {
                    btn.disabled = false; btn.textContent = '決める';
                    alert('保存できませんでした（' + e + '）。案件編集から入れてください。');
                  });
              });
            });
            // この表から押さえる（12/3）：案件編集の「押さえている機材」と同じ中身（/gear/project/{id}）を出し、空いている号機の「押さえる」で招待 → 読み直す
            var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]; }); };
            var post = function (url, body) {
              return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }, body: JSON.stringify(body) })
                .then(function (r) { return r.json(); });
            };
            document.querySelectorAll('.gp-hold').forEach(function (b) {
              b.addEventListener('click', function () {
                var td = b.closest('td'), old = td.querySelector('.gp-box');
                if (old) { old.remove(); return; }
                var box = document.createElement('div');
                box.className = 'gp-box'; box.textContent = '空きを読んでいます…';
                td.appendChild(box);
                var id = b.dataset.id, kind = b.dataset.kind;
                fetch('/gear/project/' + encodeURIComponent(id) + '?kind=' + encodeURIComponent(kind), { headers: { 'Accept': 'application/json' } })
                  .then(function (r) { return r.json(); })
                  .then(function (j) {
                    if (!j || j.ok === false || (j.state && j.state !== 'ok')) { box.textContent = (j && j.message) || '読めませんでした'; return; }
                    var h = j.preStay ? '<div class="gp-sub">前泊の日も見ています</div>' : '';
                    (j.candidates || []).forEach(function (c) {
                      try {
                        h += '<div style="font-weight:700; margin-top:2px;">' + esc(c.option) + (Number(c.need) > 1 ? '（' + esc(c.need) + '台必要・押さえ' + esc(c.heldCount) + '台）' : '') + '</div>';
                        (c.gears || []).forEach(function (g) {
                          try {
                            var st;
                            // 押さえ中は「外す」で取り消せる（2026-12-18 小沼さん「おさえたけどやっぱりわからないから戻そう」）
                            if (g.held) st = '<span class="free">✅ 押さえ中</span>' + (j.canTouch ? ' <button type="button" class="btn gp-release" data-gear="' + esc(g.gear_id) + '" data-label="' + esc(g.label) + '" style="padding:1px 8px; font-size:11px;">外す</button>' : '');
                            else if (g.error) st = '<span class="busy">⚠ ' + esc(g.error) + '</span>';
                            else if (g.free) st = '<span class="free">○ 空き</span>';
                            else st = '<span class="busy">× ' + esc((g.busy || []).join('／')) + '</span>';
                            // 空いている号機はチェックで何台でも選べる（12/3 小沼さん「複数台選択できるように」）
                            var ck = (g.free && !g.held && !g.error && j.canTouch) ? '<input type="checkbox" data-gear="' + esc(g.gear_id) + '"> ' : '';
                            h += '<label class="gp-g">' + ck + esc(g.label) + ' ' + st + '</label>';
                          } catch (e) { /* 1台の失敗で全体を止めない */ }
                        });
                      } catch (e) { /* 同上 */ }
                    });
                    if (!j.canTouch) h += '<div class="gp-sub">※ 押さえるのは、この案件を直せる人だけです。</div>';
                    // もう押さえているのに表が「⚠ まだ」のまま＝表が古い。読み直せば直る（2026-12-18 水内さん）
                    if (/押さえ中/.test(h)) h += '<div class="gp-sub" style="margin-top:4px;">✅ 押さえ中のものがあります。表が「まだ」のままなら <button type="button" class="btn gp-reload" style="padding:1px 8px; font-size:11px;">↻ 表を読み直す</button></div>';
                    var any = /data-gear=/.test(h);
                    if (any) h += '<div style="margin-top:4px;"><button type="button" class="btn primary gp-go" disabled>チェックした号機を押さえる</button></div>';
                    box.innerHTML = h || '押さえる候補がありません';
                    var rl = box.querySelector('.gp-reload');
                    if (rl) rl.addEventListener('click', function () { location.reload(); });
                    box.querySelectorAll('.gp-release').forEach(function (x) {
                      x.addEventListener('click', function () {
                        if (!confirm('「' + x.dataset.label + '」をこの案件から外しますか？（カレンダーの招待を外し、案件の欄からもその号を消します）')) return;
                        x.disabled = true; x.textContent = '外し中…';
                        post('/gear/project/' + encodeURIComponent(id) + '/release', { gear_id: Number(x.dataset.gear), kind: kind, fix_field: 1 })
                          .then(function (r) { if (!(r && r.ok)) alert((r && r.message) || '外せませんでした'); location.reload(); })
                          .catch(function () { alert('外せませんでした（通信）'); location.reload(); });
                      });
                    });
                    var go = box.querySelector('.gp-go');
                    if (!go) return;
                    var checks = Array.prototype.slice.call(box.querySelectorAll('input[data-gear]'));
                    checks.forEach(function (c) {
                      c.addEventListener('change', function () {
                        var n = checks.filter(function (x) { return x.checked; }).length;
                        go.disabled = n === 0;
                        go.textContent = n ? 'チェックした' + n + '台を押さえる' : 'チェックした号機を押さえる';
                      });
                    });
                    // 1台ずつ順に押さえる（同時に送るとカレンダーの書き込みがぶつかるため）。失敗した号機は名前を出して残りは続ける
                    go.addEventListener('click', function () {
                      var ids = checks.filter(function (x) { return x.checked; }).map(function (x) { return Number(x.dataset.gear); });
                      if (!ids.length) return;
                      go.disabled = true; go.textContent = '押さえ中…';
                      var errs = [];
                      ids.reduce(function (p, gid) {
                        return p.then(function () {
                          return post('/gear/project/' + encodeURIComponent(id) + '/hold', { gear_id: gid, kind: kind })
                            .then(function (r) { if (!(r && r.ok)) errs.push((r && r.message) || '押さえられませんでした'); })
                            .catch(function () { errs.push('押さえられませんでした（通信）'); });
                        });
                      }, Promise.resolve()).then(function () {
                        if (errs.length) alert(errs.join('\n'));
                        location.reload();
                      });
                    });
                  })
                  .catch(function () { box.textContent = '読めませんでした（通信）'; });
              });
            });
          })();
        </script>
      @endif
    </div>

    <div class="gr-issues">
      <h2 style="font-size:16px; margin:0 0 8px;">食い違い（音響機材・車／{{ $monthText }}）</h2>
      @if (! $issues)
        <div class="gr-empty">食い違いはありません。</div>
      @else
        <table class="gi">
          <thead><tr><th>日</th><th>音響／車</th><th>種類</th><th>中身</th><th></th></tr></thead>
          <tbody>
            @foreach ($issues as $is)
              <tr>
                <td style="white-space:nowrap;">{{ $is['dayText'] }}</td>
                <td style="white-space:nowrap;">{{ $is['kindText'] }}</td>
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
