{{-- コンテンツのかぶり：まとまり1つぶんのカード（一覧とカレンダーの「日を押したとき」で共通）。
     $g＝ContentOverlap::compute のまとまり、$office＝いま見ている拠点の名前、$showOffice＝見出しに拠点を出すか、$canSeeAll＝他拠点の案件にもリンクを付けるか。
     調整メモ（2026-12-10 小沼さん）：$notes＝project_id→メモ、$myOffice＝自分の拠点、$canWrite＝書き込めるアカウントか。
     書けるのは管理者以上（どれでも）か、自拠点が運営する案件（$it['office'] は運営する拠点）。ほかは読むだけ。
     ⚠ このファイルは PHP の「かたまり」の書き方だけを使う（1行の書き方を混ぜない。コメントの中にもその記号を書かない＝Blade がコメントより先に読んで壊れる）。 --}}
@php
  $coNotes = $notes ?? [];
  $coAdjN = count(array_filter($g['items'], fn ($i) => (($coNotes[$i['id']]['status'] ?? '') === '要調整')));
@endphp
<div class="co-card {{ $g['inner'] ? 'is-inner' : 'is-cross' }} {{ ($g['kind'] ?? '') === 'goods' ? 'is-goods' : '' }} {{ $coAdjN ? 'has-adj' : '' }}">
  <div class="co-head">
    <span class="co-when">{{ \App\Http\Controllers\ContentOverlapController::dayLabel($g['from']) }}@if ($g['to'] !== $g['from'])〜{{ \App\Http\Controllers\ContentOverlapController::dayLabel($g['to']) }}@endif</span>
    @if (($g['kind'] ?? '') === 'goods')<span class="co-badge goods">同じ物品</span>@endif
    <b class="co-name">{{ $g['label'] }}</b>
    <span class="co-count">{{ $g['count'] }}件</span>
    @if ($g['inner'])<span class="co-badge inner">拠点内</span>@endif
    @if ($g['cross'])<span class="co-badge cross">他拠点とも</span>@endif
    @if ($coAdjN)<span class="co-badge adj">要調整{{ $coAdjN > 1 ? ' '.$coAdjN.'件' : '' }}</span>@endif
    @if ($showOffice)<span class="co-office">{{ $office }}</span>@endif
  </div>
  @if (($g['kind'] ?? '') === 'goods' && ! empty($g['goods']))
    @php
      $coShowN = \App\Support\ContentOverlap::GOODS_SHOW;
      $coRest = count($g['goods']) - $coShowN;
      $coPair = explode(' × ', $g['label']);
    @endphp
    {{-- どこが何とかぶるかを言葉で（2026-12-15 小沼さん「わかりにくい」）。残りの物品は「すべて見る」で開く。 --}}
    <div class="co-goods">
      <div>「<b>{{ $coPair[0] }}</b>」と「<b>{{ $coPair[1] ?? '' }}</b>」は、同じ物品を使います。近い日にあるので、物品の取り合いに気をつけてください。</div>
      <div><b>かぶる物品（{{ count($g['goods']) }}点）：</b>{{ implode('・', array_slice($g['goods'], 0, $coShowN)) }}
        @if ($coRest > 0)
          <details class="co-goods-all"><summary>ほか{{ $coRest }}点をすべて見る</summary>{{ implode('・', array_slice($g['goods'], $coShowN)) }}</details>
        @endif
      </div>
    </div>
  @endif
  <ul class="co-items">
    @foreach ($g['items'] as $it)
      @php
        $coN = $coNotes[$it['id']] ?? null;
        $coSt = $coN['status'] ?? '';
        $coEdit = ($canWrite ?? false) && (($canSeeAll ?? false) || $it['office'] === ($myOffice ?? ''));
      @endphp
      <li class="{{ $it['own'] ? '' : 'other' }} {{ $coSt === '調整済み' ? 'co-done' : '' }}" data-co-pid="{{ $it['id'] }}">
        <span class="co-d">{{ \App\Http\Controllers\ContentOverlapController::dayLabel($it['ymd']) }}</span>
        @if (! empty($it['uses']))
          <span class="co-badge goods-use">{{ implode('・', $it['uses']) }}</span>
        @endif
        @if ($it['own'] || $canSeeAll)
          <a href="/project-form?project={{ urlencode($it['id']) }}">{{ $it['name'] }}</a>
        @else
          <span>{{ $it['name'] }}</span>
        @endif
        @if (! empty($it['others']))<span class="co-meta co-set">＋{{ implode('・', $it['others']) }}</span>@endif
        <span class="co-client">{{ \App\Support\ClientName::withSama($it['client']) }}</span>
        @if (($it['guests'] ?? '') !== '' || ($it['teams'] ?? '') !== '')<span class="co-meta">{{ ($it['guests'] ?? '') !== '' ? $it['guests'].'名' : '' }}{{ ($it['guests'] ?? '') !== '' && ($it['teams'] ?? '') !== '' ? '・' : '' }}{{ ($it['teams'] ?? '') !== '' ? $it['teams'].'チーム' : '' }}</span>@endif
        <span class="co-meta">D：{{ ($it['director'] ?? '') !== '' ? $it['director'] : '未定' }}</span>
        @if (($it['sd'] ?? '') !== '')<span class="co-meta">SD：{{ $it['sd'] }}</span>@endif
        @unless ($it['own'])<span class="co-badge cross small">{{ $it['office'] }}</span>@endunless
        <span class="co-st" data-co-st>@if ($coSt === '要調整')<span class="co-badge adj">要調整</span>@elseif ($coSt === '調整済み')<span class="co-badge done">✓調整済み</span>@endif</span>
        {{-- 調整メモ：中身があれば1行で見せる。書ける人には「✎ 調整メモ」で開く入力欄（都度保存＝JS）。 --}}
        <div class="co-note">
          <div class="co-note-sum" data-co-sum @if (! $coN || ($coN['items'] === '' && $coN['note'] === '')) hidden @endif>@if ($coN)@if ($coN['items'] !== '')<b>物品：</b>{{ $coN['items'] }}　@endif @if ($coN['note'] !== '')<b>メモ：</b>{{ $coN['note'] }}@endif @if ($coN['by'] !== '' || $coN['at'] !== '')<span class="co-note-by">（{{ $coN['by'] }} {{ $coN['at'] }}）</span>@endif @endif</div>
          @if ($coEdit)
            <details class="co-note-edit">
              <summary>✎ 調整メモ</summary>
              <div class="co-note-form">
                <label>かぶっている物品<input type="text" data-co-f="items_manual" value="{{ $coN['items_manual'] ?? '' }}" placeholder="例：チャンバラ刀・玉入れ" maxlength="2000"></label>
                <label>調整メモ<textarea data-co-f="note" rows="2" placeholder="例：東北から20本借りる" maxlength="2000">{{ $coN['note'] ?? '' }}</textarea></label>
                <label>状態
                  <select data-co-f="status">
                    <option value="" @if ($coSt === '') selected @endif>（なし）</option>
                    @foreach (\App\Models\ProjectOverlapNote::STATUSES as $coOpt)
                      <option value="{{ $coOpt }}" @if ($coSt === $coOpt) selected @endif>{{ $coOpt }}</option>
                    @endforeach
                  </select>
                </label>
                <span class="co-note-msg" data-co-msg></span>
              </div>
            </details>
          @endif
        </div>
      </li>
    @endforeach
  </ul>
</div>
