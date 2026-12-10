{{-- コンテンツのかぶり：まとまり1つぶんのカード（一覧とカレンダーの「日を押したとき」で共通）。
     $g＝ContentOverlap::compute のまとまり、$office＝いま見ている拠点の名前、$showOffice＝見出しに拠点を出すか、$canSeeAll＝他拠点の案件にもリンクを付けるか。 --}}
<div class="co-card {{ $g['inner'] ? 'is-inner' : 'is-cross' }}">
  <div class="co-head">
    <span class="co-when">{{ \App\Http\Controllers\ContentOverlapController::dayLabel($g['from']) }}@if ($g['to'] !== $g['from'])〜{{ \App\Http\Controllers\ContentOverlapController::dayLabel($g['to']) }}@endif</span>
    <b class="co-name">{{ $g['label'] }}</b>
    <span class="co-count">{{ $g['count'] }}件</span>
    @if ($g['inner'])<span class="co-badge inner">拠点内</span>@endif
    @if ($g['cross'])<span class="co-badge cross">他拠点とも</span>@endif
    @if ($showOffice)<span class="co-office">{{ $office }}</span>@endif
  </div>
  <ul class="co-items">
    @foreach ($g['items'] as $it)
      <li class="{{ $it['own'] ? '' : 'other' }}">
        <span class="co-d">{{ \App\Http\Controllers\ContentOverlapController::dayLabel($it['ymd']) }}</span>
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
      </li>
    @endforeach
  </ul>
</div>
