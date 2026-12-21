{{-- マイページ：自分が担当営業の、Salesforceから届いた「取り込み待ち」の商談（2026-11-20 小沼さん）。
     置き場所＝「営業担当の案件」のパネルの中（見出し・説明のすぐ下、一覧の上）。
     ⚠ 月の切替には関係なくいつも出す（営業担当の案件の一覧は月ごとだが、届いた商談は月を変えても見落とさないように）。
     ⚠ どのヨミ（確度）も自動では登録しない。本人が中身を見て「案件として登録」か「見送り」を押したときだけ動く。
     ⚠ 押した先（/mypage/sf-inbox/…）でも本人あてかをサーバー側で確かめ直す（ここでボタンを出すだけでは門にしない）。
     ⚠ 登録の中身は受信箱と同じ App\Support\SfInboxRegister（二重に登録しない）。
     ⚠ 拠点のはじめの値は「押す本人の拠点」（$sfMyOffice・コントローラで決める）。SFの担当拠点は表に参考として出すだけ。
     取り込み待ちが0件で、押したあとの知らせも無いときは、何も出さない（関係ない人の画面を増やさない）。 --}}
@php($__sfRows = $sfMine ?? [])
@php($__myOffice = $sfMyOffice ?? null)
@include('partials.sf_inbox_js', ['scrollKey' => 'ecs_mypage_sf_scroll'])
@php($__sfSkipped = $sfSkipped ?? [])
@php($__sfLost = $sfLost ?? [])
@if (count($__sfRows) > 0 || count($__sfSkipped) > 0 || count($__sfLost) > 0 || session('sf_status') || session('sf_error'))
<style>
  .sfm-box { border: 2px solid var(--brand, #2563eb); border-radius: 12px; margin: 4px 14px 14px; padding: 10px 0 2px; background: var(--brand-soft, transparent); }
  .sfm-box h3 { font-size: 14.5px; margin: 0 14px 4px; color: var(--ink); }
  .sfm-lead { font-size: 12px; color: var(--muted); margin: 0 14px 8px; line-height: 1.7; }
  .sfm-card { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; margin: 0 14px 10px; background: var(--panel); color: var(--ink); }
  .sfm-title { font-weight: 700; font-size: 14px; margin-top: 8px; }
  /* 閉じたときの1行（2026-12-04） */
  .sfm-sum { cursor: pointer; display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: baseline; font-size: 13px; list-style: none; }
  .sfm-sum::-webkit-details-marker { display: none; }
  .sfm-sum::before { content: '▶'; font-size: 10px; color: var(--muted); }
  details.sfm-card[open] > .sfm-sum::before { content: '▼'; }
  .sfm-sum-date { font-weight: 700; }
  .sfm-sum-ct { color: var(--ok-ink); font-weight: 700; }
  details.sfm-card[open] > .sfm-sum { border-bottom: 1px dashed var(--line); padding-bottom: 6px; }
  .sfm-sub { font-size: 11.5px; color: var(--muted); }
  .sfm-tbl { width: 100%; border-collapse: collapse; font-size: 12.5px; margin: 6px 0; }
  .sfm-tbl th, .sfm-tbl td { border: 1px solid var(--line); padding: 4px 8px; text-align: left; vertical-align: top; }
  .sfm-tbl th { background: var(--surface-2); width: 110px; white-space: nowrap; font-size: 12px; }
  .sfm-red { color: var(--danger-ink, #b91c1c); font-weight: 700; }
  .sfm-warn { background: var(--warn-soft); color: var(--warn-ink); border-radius: 8px; padding: 6px 10px; font-size: 12px; margin: 6px 0; }
  .sfm-warn ul { margin: 0; padding-left: 18px; }
  .sfm-ops { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 13px; }
  .sfm-ops select { padding: 4px 8px; border: 1px solid var(--line); border-radius: 6px; background: var(--panel); color: var(--ink); }
  .sfm-flash { margin: 0 14px 10px; border-radius: 8px; padding: 8px 12px; font-size: 13px; border: 1px solid var(--line); }
  .sfm-flash.ok { background: var(--ok-soft); color: var(--ok-ink); }
  .sfm-flash.err { background: var(--danger-soft); color: var(--danger-ink, #b91c1c); font-weight: 700; }
</style>
<div class="sfm-box" id="sfMine">
  <h3>Salesforceから届いた商談（{{ count($__sfRows) }}件）</h3>
  <p class="sfm-lead">あなたが担当営業の商談です（月の切替に関係なく出ます）。中身を見て、ECSの案件にするなら<b>「案件として登録」</b>、登録しないなら<b>「見送り」</b>を押してください。押すまでECSの案件は変わりません。見送った商談は消えずに下に残り、あとで戻せます。<br>商談は1行ずつ閉じてあります。<b>押すと開いて</b>、中身とボタンが出ます。中身を直したいときは<b>「✏ 編集」</b>（案件の編集画面で直して保存すると、直した内容がここにとっておかれ「✏ 直しあり」になります。案件ができるのは「案件として登録」を押したとき）。左のチェックで選んで、まとめて登録もできます。</p>

  @if (session('sf_status'))
    <div class="sfm-flash ok">{{ session('sf_status') }}@if (session('sf_project_id')) <a href="/project-form?project={{ urlencode(session('sf_project_id')) }}" style="font-weight:700; margin-left:6px;">→ 編集画面を開く</a>@endif @if (session('sf_folder_url')) @if (str_starts_with(session('sf_folder_url'), '/project-form'))<a href="{{ session('sf_folder_url') }}" style="font-weight:700; margin-left:6px;">📁 フォルダを作る</a>@else<a href="{{ session('sf_folder_url') }}" target="_blank" rel="noopener noreferrer" style="font-weight:700; margin-left:6px;">📁 フォルダを開く</a>@endif @endif</div>
  @endif
  @if (session('sf_error'))
    <div class="sfm-flash err">{{ session('sf_error') }}</div>
  @endif

  {{-- SFで失注になって、案件を自動でキャンセルにした知らせ（2026-12-14 小沼さん）。「確認した」を押すと消える。正本 App\Support\SfLostCancel。 --}}
  @foreach ($__sfLost as $l)
    <div class="sfm-card" style="border:2px solid var(--danger-ink, #b91c1c);">
      <div class="sfm-red">🔴 失注のため、案件をキャンセルにしました（{{ optional($l['item']->lost_at)->format('n/j H:i') }}）</div>
      <div class="sfm-sub" style="margin:2px 0 6px;">SFの商談：{{ $l['name'] }}</div>
      <div style="font-size:12.5px; line-height:1.7; white-space:pre-line;">{{ $l['item']->lost_note }}</div>
      <div class="sfm-ops" style="margin-top:6px;">
        @if ($l['item']->project_id)
          <a class="btn sm" href="/project-form?project={{ urlencode($l['item']->project_id) }}">案件を開く</a>
        @endif
        <form method="POST" action="/mypage/sf-inbox/{{ $l['item']->id }}/seen-lost" style="margin:0;">
          @csrf
          <button class="btn sm primary" type="submit">確認した</button>
        </form>
      </div>
    </div>
  @endforeach

  {{-- カードは最初は閉じておく（たくさん並ぶと邪魔なため・2026-12-04 小沼さん）。閉じていても1行で「開催日・お客様名・商談名・コンテンツ」が見える。
       押すと開いて、下見・直す欄・登録／見送りが出る。<details> なのでJSが動かなくても開ける。
       登録・見送りがうまくいかずに戻ってきたときは、その商談（sf_open_item）だけ開いた状態で出す。 --}}
  {{-- 選んだ商談をまとめて登録（2026-12-04 小沼さん）。カードの1行目のチェックがこのフォームに入る（form="sfmBulk"）。
       1件ずつ「案件として登録」と同じ道を通す（本人あてかもサーバーで1件ずつ確かめる）。拠点は各カードで選んでいる拠点をJSで付けて送る。 --}}
  @if (count($__sfRows) > 0)
    <form method="POST" action="/mypage/sf-inbox/bulk-register" id="sfmBulk" class="sfx-bulk" style="margin:0 14px 10px;" data-sfx-keep-scroll data-sfx-bulk>
      @csrf
      <span class="sfx-confirm">
        <button class="btn sm primary" type="submit" data-sfx-ask data-sfx-bulk-btn>選んだものを案件として登録（<span data-sfx-bulk-count>0</span>件）</button>
        <span class="sfx-ask" hidden>選んだ商談を登録しますか？ <button class="btn sm primary" type="submit" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
      </span>
      {{-- 選んだものをまとめて見送り（控えめな見た目・その場で確認。送り先だけ formaction で変える）。 --}}
      <span class="sfx-confirm">
        <button class="btn sm sfx-skip" type="submit" formaction="/mypage/sf-inbox/bulk-skip" data-sfx-ask>選んだものを見送り（<span data-sfx-bulk-count>0</span>件）</button>
        <span class="sfx-ask" hidden>選んだ商談を見送りますか？ <button class="btn sm" type="submit" formaction="/mypage/sf-inbox/bulk-skip" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
      </span>
      @if (($googleCal['configured'] ?? false) && ($googleCal['linked'] ?? false))
        <label style="font-size:12.5px;"><input type="checkbox" name="with_calendar" value="1" checked> 📅 カレンダーにも入れる</label>
      @endif
      @if ($googleCal['drive'] ?? false)
        <label style="font-size:12.5px;"><input type="checkbox" name="with_folder" value="1" checked> 📁 ドライブのフォルダも作る</label><span style="font-size:11.5px;color:var(--muted);">（登録のあと、作る予定とフォルダを一覧で確かめてから作ります）</span>
      @endif
    </form>
  @endif

  @foreach ($__sfRows as $row)
    @php($item = $row['item'])
    @php($p = $row['p'])
    <details class="sfm-card" id="sf-item-{{ $item->id }}" data-sf-item="{{ $item->id }}" @if ((string) session('sf_open_item') === (string) $item->id) open @endif>
      <summary class="sfm-sum">
        @if ($p)<input type="checkbox" class="sfx-pick" name="ids[]" value="{{ $item->id }}" form="sfmBulk" title="まとめて登録するときにチェック" aria-label="まとめて登録に入れる">@endif
        <span class="sfm-sum-date">{{ $p['date'] ?? '開催日未定' }}</span>
        {{-- ヨミ（確度）の札。カードの中・受信箱と同じ部品（値が無ければ何も出さない）。 --}}
        @if (! empty($p['yomi']))<span class="sfm-sum-yomi">@include('partials.sf_yomi_badge', ['yomi' => $p['yomi']])</span>@endif
        @if (! empty($p['has_edits']))<span class="sfx-edited" title="「✏ 編集」で直した内容をとっておいてあります">✏ 直しあり</span>@endif
        <span>{{ ($p['client'] ?? '') !== '' ? \App\Support\ClientName::withSama($p['client']) : 'お客様名なし' }}</span>
        <span class="sfm-sub">{{ $p['sf_name'] ?? '（商談名なし）' }}</span>
        <span class="sfm-sum-ct">@if ($p){{ collect($p['contents'] ?? [])->pluck('content_name')->unique()->merge(collect($p['unmatched'] ?? [])->pluck('name'))->implode('・') ?: 'コンテンツなし' }}@endif</span>
      </summary>
      <div class="sfm-title">@include('partials.sf_yomi_badge', ['yomi' => $p['yomi'] ?? null]) {{ $p['sf_name'] ?? '（商談名なし）' }}</div>
      <div class="sfm-sub">商談Id {{ $item->sf_opportunity_id }}／受け取り {{ optional($item->received_at)->format('Y-m-d H:i') ?? '—' }}@if ($p && $p['stage'])／フェーズ {{ $p['stage'] }}@endif @if ($p && $p['yomi'])／確度 {{ $p['yomi'] }}@endif</div>

      @if (! $p)
        <p class="sfm-red">この商談の中身が読めませんでした。Salesforceの担当に確認してください。</p>
      @else
        @if ($p['warnings'])
          <div class="sfm-warn"><ul>
            @foreach ($p['warnings'] as $w)<li>{{ $w }}</li>@endforeach
          </ul></div>
        @endif
        {{-- 直した欄の一覧（SFの値 → 直した値）と「直しを取り消す」（2026-12-04）。 --}}
        @include('partials.sf_edits_info', ['p' => $p, 'item' => $item, 'clearUrl' => '/mypage/sf-inbox/'.$item->id.'/clear-edits'])
        <table class="sfm-tbl">
          <tr><th>開催日</th><td>{!! $p['date'] ? e($p['date']) : '<span class="sfm-red">空欄（未定）</span>' !!}@if ($p['days'] && $p['days'] >= 2) <span class="sfm-red">（{{ $p['days'] }}日間）</span>@endif</td></tr>
          <tr><th>お客様名</th><td>{{ ($p['client'] ?? '') !== '' ? \App\Support\ClientName::withSama($p['client']) : '空欄' }}@if ($p['agency'])<span class="sfm-sub">（代理店：{{ \App\Support\ClientName::withSama($p['agency']) }}）</span>@endif</td></tr>
          <tr><th>拠点</th><td>
            @if ($p['office'])
              {{ $p['office'] }} <span class="sfm-sub">（{{ ! empty($p['office_from_sales']) ? 'Salesforceの担当拠点が無いので営業担当の拠点・参考' : 'Salesforceの担当拠点・参考' }}）</span>
            @else
              <span class="sfm-red">要確認</span> <span class="sfm-sub">（Salesforce：{{ $p['office_raw'] ?? '空欄' }}）</span>
            @endif
          </td></tr>
          <tr><th>参加人数</th><td>{{ $p['guest_count'] !== null ? $p['guest_count'].'名' : '空欄' }}</td></tr>
          <tr><th>運営人数</th><td>{{ $p['staff_count'] !== null ? $p['staff_count'].'名' : '空欄（登録すると「人数は仮（未定）」になります）' }}</td></tr>
          <tr><th>コンテンツ</th><td>
            @foreach ($p['contents'] as $c){{ $c['content_name'] }}　@endforeach
            @foreach ($p['unmatched'] as $u)<span class="sfm-red">未対応：{{ $u['name'] }}</span>　@endforeach
            @if (! $p['contents'] && ! $p['unmatched'])なし@endif
          </td></tr>
          <tr><th>会場</th><td>{{ $p['location'] ?? '—' }}</td></tr>
          @include('partials.sf_opp_more', ['p' => $p])
        </table>
      @endif

      <div class="sfm-ops">
        <form method="POST" action="/mypage/sf-inbox/{{ $item->id }}/register" class="sfm-ops" data-sfx-keep-scroll>
          @csrf
          {{-- はじめは押す本人の拠点。選び直せる。本人の拠点が分からないときだけ「選んでください」＋必須。 --}}
          <label>拠点
            <select name="office" @if (! $__myOffice) required @endif>
              @if (! $__myOffice)<option value="">選んでください</option>@endif
              @foreach (($sfOffices ?? []) as $o)
                <option value="{{ $o }}" @selected($__myOffice === $o)>{{ $o }}</option>
              @endforeach
            </select>
          </label>
          {{-- 登録と同時にカレンダーにも予定を作る（はじめからチェック・外せば作らない＝2026-12-04 小沼さん）。
               Googleカレンダーと連携していない人には出さない（作れないため）。 --}}
          @if (($googleCal['configured'] ?? false) && ($googleCal['linked'] ?? false))
            <label title="登録のあと、作る予定を一覧で見せます。「OK・作成」を押したら、押した人のGoogle名義で拠点のイベントカレンダーに作ります"><input type="checkbox" name="with_calendar" value="1" checked> 📅 カレンダーにも入れる</label>
          @endif
          {{-- 登録と同時にドライブのフォルダも作る（はじめからチェック・2026-12-04 小沼さん）。ドライブを許可した連携の人だけ。
               ドライブを足す前に連携した人には、連携し直す入口を出す（押すとGoogleの「許可」→ マイページに戻る）。 --}}
          @if ($googleCal['drive'] ?? false)
            <label title="登録のあと、作る場所と名前を一覧で見せます。「OK・作成」を押したら、押した人のGoogle名義で作ります"><input type="checkbox" name="with_folder" value="1" checked> 📁 ドライブのフォルダも作る</label><span style="font-size:11.5px;color:var(--muted);">（登録のあと、作る予定とフォルダを一覧で確かめてから作ります）</span>
          @elseif ($googleCal['configured'] ?? false)
            <a href="/google-calendar/connect?back={{ urlencode('/mypage') }}" style="font-size:12px;">📁 フォルダも作るには、Googleと連携し直してください</a>
          @endif
          {{-- ボタン3つ（案件として登録／✏ 編集／見送り）を同じ行に並べる（2026-12-04 小沼さん）。
               見送りは押し間違えないよう、少し離して控えめな見た目にする。見送りのボタンは下の別フォームを form= で押す。 --}}
          <span class="sfx-btns">
            <span class="sfx-confirm">
              <button class="btn sm primary" type="submit" data-sfx-ask>案件として登録</button>
              <span class="sfx-ask" hidden>登録しますか？ <button class="btn sm primary" type="submit" data-sfx-yes>はい</button><button class="btn sm" type="button" data-sfx-no>やめる</button></span>
            </span>
            {{-- 登録の前に、案件の編集画面で全部の欄を直す（2026-12-04 小沼さん）。保存しても案件はできず、直した内容をこの商談にとっておく
                 （正本＝App\Support\SfInboxDraft）。上で選んでいる拠点はJSで付けて渡す。 --}}
            <a class="btn sm" href="/project-form?sf_item={{ $item->id }}&amp;from=mypage" data-sfx-edit-link title="案件の編集画面で全部の欄を直します（保存しても案件はまだできません。登録は「案件として登録」で）">✏ 編集</a>
            <button class="btn sm sfx-skip" type="submit" form="sfmSkip{{ $item->id }}">見送り</button>
          </span>
        </form>
        <form method="POST" action="/mypage/sf-inbox/{{ $item->id }}/skip" id="sfmSkip{{ $item->id }}" data-sfx-keep-scroll hidden>
          @csrf
        </form>
      </div>
    </details>
  @endforeach

  {{-- 本人が見送った商談（2026-11-20 小沼さん）。ふだんは畳んでおき、開くと「戻す」が押せる。
       戻すと上の「取り込み待ち」にまた出る。登録ずみは出さない（戻すと案件が2つできるため）。 --}}
  @if (count($__sfSkipped) > 0)
    <details style="margin:0 14px 10px; font-size:12.5px; color:var(--ink);">
      <summary style="cursor:pointer; color:var(--muted);">見送った商談（{{ count($__sfSkipped) }}件）</summary>
      @foreach ($__sfSkipped as $s)
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:6px 0; border-bottom:1px solid var(--line);">
          <span style="flex:1; min-width:180px;">{{ $s['name'] }}<span class="sfm-sub">　開催日 {{ $s['date'] ?? '未定' }}@if ($s['item']->isAutoSkipped())　（自動：アサイン不要の商品だけ）@endif</span></span>
          <form method="POST" action="/mypage/sf-inbox/{{ $s['item']->id }}/reopen" style="margin:0;">
            @csrf
            <button class="btn sm" type="submit">取り込み待ちに戻す</button>
          </form>
        </div>
      @endforeach
    </details>
  @endif
</div>
@endif
