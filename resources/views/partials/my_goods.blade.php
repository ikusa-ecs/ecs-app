{{-- マイページ：自分が物品担当の案件（2026-11-30 小沼さん）。正本＝App\Support\MyGoodsCases。
     ・はじめに出すのは今日から2週間。それより先は「一覧」を開くと出る（月の切替には関係なくいつも出す）。
     ・終わった案件・キャンセルの案件は出さない。
     ・自分がDではない／アサインされていない案件は「要注意」として色と札で目立たせ、上に並べる。
     ・物品担当の案件が1件も無い人には、枠ごと出さない（関係ない人の画面を増やさない）。 --}}
<?php
    $__gSoon = $myGoods['soon'] ?? [];
    $__gLater = $myGoods['later'] ?? [];
    $__gLaterWarn = count(array_filter($__gLater, fn ($r) => $r['caution'] !== ''));
    $__gWarn = $__gLaterWarn + count(array_filter($__gSoon, fn ($r) => $r['caution'] !== ''));
?>
@if (count($__gSoon) > 0 || count($__gLater) > 0)
<style>
  .mg-warn-row td { background: var(--warn-soft); }
  .mg-badge { display: inline-block; border-radius: 999px; padding: 1px 8px; font-size: 11.5px; font-weight: 700; background: var(--danger-soft); color: var(--danger-ink, #b91c1c); white-space: nowrap; }
  .mg-ok { color: var(--muted); font-size: 12px; }
  .mg-days { color: var(--muted); font-size: 11.5px; }
  .mg-more { margin: 8px 14px 12px; font-size: 13px; color: var(--ink); }
  .mg-more summary { cursor: pointer; color: var(--muted); }
</style>
<div class="panel mp-wrap" style="margin-top:12px;" id="myGoods">
  <div class="panel-head">
    <h2>物品担当の案件</h2>
    @if ($__gWarn > 0)<span class="mg-badge" style="margin-left:8px;">要注意 {{ $__gWarn }}件</span>@endif
  </div>
  <p class="sec-count">自分が物品担当になっている、これからの案件です（月の切替に関係なく出ます）。<b>自分がDではない案件・アサインされていない案件</b>は「要注意」として上に出します。</p>

  <p class="sec-count" style="font-weight:700; color:var(--ink);">今日から2週間（{{ count($__gSoon) }}件）</p>
  @if (count($__gSoon) > 0)
    @include('partials.my_goods_table', ['rows' => $__gSoon])
  @else
    <p class="empty-note">今日から2週間のあいだに、物品担当の案件はありません。</p>
  @endif

  @if (count($__gLater) > 0)
    <details class="mg-more">
      <summary>それより先の一覧を見る（{{ count($__gLater) }}件@if ($__gLaterWarn > 0)・うち要注意 {{ $__gLaterWarn }}件@endif）</summary>
      <div style="margin:8px -14px 0;">
        @include('partials.my_goods_table', ['rows' => $__gLater])
      </div>
    </details>
  @endif
</div>
@endif
