{{-- 物品担当の案件の表（my_goods から2回使う＝2週間ぶん／それより先）。$rows＝MyGoodsCases の1行ずつ。 --}}
<table class="tbl">
  <thead>
    <tr><th>日程</th><th>案件名</th><th>ディレクター</th><th>自分のアサイン</th><th>集合・解散</th><th>会場</th><th>注意</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $r)
      <tr @if ($r['caution'] !== '') class="mg-warn-row" @endif>
        <td style="white-space:nowrap;">{{ $r['date']->format('n/j') }}（{{ ['日', '月', '火', '水', '木', '金', '土'][$r['date']->dayOfWeek] }}）<br><span class="mg-days">{{ $r['days_left'] === 0 ? '今日' : 'あと'.$r['days_left'].'日' }}</span></td>
        <td><a href="/project-form?project={{ urlencode($r['id']) }}" style="font-weight:700;">{{ $r['name'] }}</a>@if ($r['client'] !== '')<br><span class="mg-days">{{ \App\Support\ClientName::withSama($r['client']) }}</span>@endif</td>
        <td>{{ $r['director'] }}</td>
        <td>{{ $r['my_role'] !== '' ? $r['my_role'] : 'なし' }}</td>
        <td style="white-space:nowrap;">{{ $r['meet'] !== '' ? $r['meet'] : '—' }}〜{{ $r['leave'] !== '' ? $r['leave'] : '—' }}</td>
        <td>{{ $r['place'] !== '' ? $r['place'] : '—' }}</td>
        <td>@if ($r['caution'] !== '')<span class="mg-badge">要注意：{{ $r['caution'] }}</span>@else<span class="mg-ok">自分がD</span>@endif</td>
      </tr>
    @endforeach
  </tbody>
</table>
