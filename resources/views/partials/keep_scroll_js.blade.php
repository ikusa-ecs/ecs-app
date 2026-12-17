{{-- 描き直しても画面の位置を動かさない共通の部品（layouts/app と、枠を使わない画面＝assign_wishlist が読む）（2026-12-17 小沼さん「入力したら画面がぐわんぐわん」）。
     表を一度空にしてから作り直すと、その一瞬ページが短くなってスクロールが上へ引っぱられる。
     ecsKeepScroll(描く関数, 入れ物) で包むと、描く前の位置へ戻す（入れ物を渡すと、描いている間の高さも保つ）。 --}}
<script>
  window.ecsKeepScroll = function (fn, el) {
    var y = window.scrollY, h = el ? el.offsetHeight : 0;
    if (el && h) el.style.minHeight = h + 'px';
    try { return fn(); }
    finally {
      if (el) el.style.minHeight = '';
      if (window.scrollY !== y) window.scrollTo(0, y);
    }
  };
</script>
