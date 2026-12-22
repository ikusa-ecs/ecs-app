{{-- SFの商談の画面（マイページ・受信箱）で使う小さな動き（2026-11-20 小沼さん）。1つの画面に1回だけ include する。
     1. 「▼ ぜんぶ見る」：残りの項目を開け閉めする（partials/sf_opp_more）。
     2. 「案件として登録」を押すと、その場で「登録しますか？［はい］［やめる］」に変わる。
        ブラウザの確認の窓（画面の上に出る）は、どの商談の話か分かりにくいので使わない。
        ⚠ このJSが動かなくても、ボタンは普通に送信できる（確認なしで登録になるだけ・画面が固まらない）。
     3. 登録・見送りを押したあと、画面がいちばん上に戻らないように、押す直前の縦の位置を覚えて戻す
        （マスタ画面 2026-11-18 と同じやり方・15分より古い位置は使わない＝あとで開いたときに勝手に飛ばないように）。
        覚えるのは data-sfx-keep-scroll の付いたフォームを送ったときだけ（ほかのボタンでは飛ばさない）。
     4. 「✏ 編集」（2026-12-04）：選んでいる拠点をリンクに付けて案件の編集画面を開く。
     5. まとめて登録・見送り（2026-12-04）：チェックした件数をボタンに出す／登録のときは各カードの拠点を office[ID] で送る。
     $scrollKey＝位置を覚える名前（画面ごとに別にする）。 --}}
<style>
  .sfx-toggle-cell { padding: 2px 8px !important; background: transparent; }
  .sfx-toggle { border: 0; background: none; color: var(--brand, #2563eb); font-size: 12px; cursor: pointer; padding: 2px 0; }
  .sfx-dim { color: var(--muted); font-size: 11.5px; margin-left: 4px; }
  .sfx-ask { display: inline-flex; gap: 6px; align-items: center; font-weight: 700; }
  /* ボタン（.btn）は display を持っているので、hidden を確実に効かせる */
  .sfx-confirm [hidden], .sfx-ask[hidden] { display: none !important; }
  /* 登録・✏ 編集・見送りの3つを1行に（狭いと折り返す）。見送りは離して控えめに（2026-12-04） */
  .sfx-btns { display: inline-flex; flex-wrap: wrap; gap: 8px; align-items: center; }
  .sfx-skip { background: transparent !important; color: var(--muted) !important; border-style: dashed !important; font-weight: 400 !important; }
  .sfx-btns .sfx-skip { margin-left: 18px; }
  /* 「✏ 直しあり」の札・直した欄の一覧・まとめて登録（2026-12-04） */
  .sfx-edited { display: inline-block; padding: 1px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; vertical-align: middle; background: #fde68a; color: #7c2d12; border: 1px solid #f59e0b; }
  .sfx-pick { width: 17px; height: 17px; vertical-align: middle; cursor: pointer; margin: 0 2px 0 0; }
  .sfx-bulk { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; margin: 0 0 12px; padding: 8px 10px; border: 1px dashed var(--line); border-radius: 10px; font-size: 13px; }
  .sfx-diff { border: 1px solid #f59e0b; background: #fffbeb; color: #78350f; border-radius: 8px; padding: 8px 10px; margin: 6px 0 8px; font-size: 12.5px; }
  .sfx-diff-title { font-weight: 700; margin-bottom: 4px; }
  .sfx-diff-tbl { border-collapse: collapse; }
  .sfx-diff-tbl th, .sfx-diff-tbl td { padding: 2px 8px 2px 0; text-align: left; vertical-align: top; border: 0; background: transparent; }
  .sfx-diff-tbl th { font-weight: 700; white-space: nowrap; }
  .sfx-diff-from { color: #92400e; text-decoration: line-through; white-space: pre-wrap; }
  .sfx-diff-arrow { color: #92400e; }
  .sfx-diff-to { font-weight: 700; white-space: pre-wrap; }
</style>
<script>
(function () {
  var KEY = @json($scrollKey ?? 'ecs_sf_scroll');
  function remember() {
    try { sessionStorage.setItem(KEY, JSON.stringify({ y: window.scrollY || window.pageYOffset || 0, t: Date.now() })); } catch (e) {}
  }
  function restore() {
    var saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) {}
    if (!saved || typeof saved.y !== 'number' || Date.now() - saved.t > 15 * 60 * 1000) return;
    // 一覧をJSで描く画面（マイページ）は、描き終わってから高さが決まるので、読み込み後にも何回か戻す
    var go = function () { window.scrollTo(0, saved.y); };
    go();
    window.addEventListener('load', function () { go(); setTimeout(go, 50); setTimeout(go, 300); });
  }
  function closest(el, sel) {
    return el && el.closest ? el.closest(sel) : null;
  }
  try {
    document.addEventListener('submit', function (ev) {
      if (closest(ev.target, 'form[data-sfx-keep-scroll]')) remember();
      // まとめて登録：選んだ商談それぞれのカードで選んでいる拠点を office[ID] として一緒に送る
      try {
        var bf = ev.target;
        if (bf && bf.hasAttribute && bf.hasAttribute('data-sfx-bulk') && bf.id) {
          Array.prototype.forEach.call(bf.querySelectorAll('input[data-sfx-office]'), function (h) { h.parentNode.removeChild(h); });
          Array.prototype.forEach.call(document.querySelectorAll('input.sfx-pick[form="' + bf.id + '"]:checked'), function (cb) {
            var card = closest(cb, '.si-card, .sfm-card');
            var sel = card ? card.querySelector('select[name="office"]') : null;
            if (!sel || !sel.value) return;
            var h = document.createElement('input');
            h.type = 'hidden'; h.name = 'office[' + cb.value + ']'; h.value = sel.value; h.setAttribute('data-sfx-office', '');
            bf.appendChild(h);
          });
        }
      } catch (e) {}
    }, true);
    // まとめて登録・見送りのボタンの件数（チェックした数）
    function bulkCount() {
      try {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-sfx-bulk]'), function (bf) {
          var n = document.querySelectorAll('input.sfx-pick[form="' + bf.id + '"]:checked').length;
          Array.prototype.forEach.call(bf.querySelectorAll('[data-sfx-bulk-count]'), function (s) { s.textContent = String(n); });
        });
      } catch (e) {}
    }
    document.addEventListener('change', function (ev) {
      if (ev.target && ev.target.classList && ev.target.classList.contains('sfx-pick')) bulkCount();
    });
    bulkCount();
    document.addEventListener('DOMContentLoaded', bulkCount);   // マイページは部品が先に読まれるので、出来上がってからも数え直す

    document.addEventListener('click', function (ev) {
      var t = ev.target;
      // 0. 「✏ 編集」：同じフォームで選んでいる拠点を付けて開く（JSが動かなければ拠点なしで開く＝既定の拠点）
      var el = closest(t, '[data-sfx-edit-link]');
      if (el) {
        try {
          var ef = closest(el, 'form');
          var sel = ef ? ef.querySelector('select[name="office"]') : null;
          if (sel && sel.value) {
            ev.preventDefault();
            window.location.href = el.getAttribute('href') + '&office=' + encodeURIComponent(sel.value);
          }
        } catch (e) {}
        return;
      }
      // 1. ぜんぶ見る／閉じる
      var tg = closest(t, '[data-sfx-toggle]');
      if (tg) {
        var table = closest(tg, 'table');
        var more = table ? table.querySelector('.sfx-more') : null;
        if (more) {
          more.hidden = !more.hidden;
          tg.textContent = more.hidden ? '▼ ぜんぶ見る' : '▲ 閉じる';
          tg.setAttribute('aria-expanded', more.hidden ? 'false' : 'true');
        }
        return;
      }
      // 2. 登録の確認をその場で
      var ask = closest(t, '[data-sfx-ask]');
      if (ask) {
        ev.preventDefault();
        // ⚠ 見送りのボタンは別のフォームを form= で押すので、置いてある場所ではなく、押す先のフォームを見る
        var form = ask.form || closest(ask, 'form');
        // 拠点が未選択なら、ここでブラウザの「選んでください」を出して止める
        if (form && form.reportValidity && !form.reportValidity()) return;
        var box = ask.parentNode.querySelector('.sfx-ask');
        if (!box) { if (form) { remember(); form.submit(); } return; }
        ask.hidden = true;
        box.hidden = false;
        var yes = box.querySelector('[data-sfx-yes]');
        if (yes) yes.focus();
        return;
      }
      var no = closest(t, '[data-sfx-no]');
      if (no) {
        var wrap = closest(no, '.sfx-confirm');
        if (wrap) {
          var b = wrap.querySelector('.sfx-ask');
          var a = wrap.querySelector('[data-sfx-ask]');
          if (b) b.hidden = true;
          if (a) { a.hidden = false; a.focus(); }
        }
      }
    });
    restore();
  } catch (e) {}
})();
</script>
