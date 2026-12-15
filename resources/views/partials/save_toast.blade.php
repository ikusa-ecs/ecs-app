{{-- 保存の結果を画面の下に必ず出す（2026-12-15 小沼さん「ボタンを押したら、保存しましたか、エラー（理由）で保存できていませんにしてほしい」）。
     それまでは結果がページのいちばん上にだけ出ていて、下の方で押すと（#items などに戻ると）見えず「押せない」と思われていた。
     ・できた＝緑「✅ …」6秒で消える（session の ok / status）
     ・できない＝赤「⚠ 保存できませんでした」＋理由。✕ を押すまで残す（$errors）
     ・JSで保存する画面からも ecsToast('…', true/false) で同じ形で出せる。
     ⚠ 外枠（layouts/app）と、外枠を使わないスタッフの画面（請求書・スタッフ画面など）に入れる。画面ごとの上の知らせはそのまま（両方出る）。 --}}
@php
  $ecsToastOk = session('ok') ?? session('status');
  $ecsToastErr = isset($errors) && $errors->any() ? $errors->all() : [];
@endphp
<style>
  #ecsToast { position: fixed; left: 50%; bottom: 16px; transform: translateX(-50%); z-index: 3000; width: min(560px, calc(100vw - 24px));
    display: none; box-sizing: border-box; padding: 12px 40px 12px 14px; border-radius: 12px; font-size: 14px; line-height: 1.5;
    box-shadow: 0 6px 24px rgba(0,0,0,.25); color: #fff; font-family: inherit; }
  #ecsToast.ok { display: block; background: #15803d; }
  #ecsToast.err { display: block; background: #b91c1c; }
  #ecsToast b { display: block; font-size: 15px; }
  #ecsToast ul { margin: 4px 0 0; padding-left: 18px; }
  #ecsToast button { position: absolute; top: 6px; right: 6px; border: 0; background: transparent; color: #fff; font-size: 18px; cursor: pointer; padding: 4px 8px; }
</style>
<div id="ecsToast" role="status" aria-live="polite"><div id="ecsToastBody"></div><button type="button" aria-label="閉じる" onclick="ecsToastClose()">✕</button></div>
<script>
  (function () {
    var timer = null;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    // ok=true：緑で6秒。ok=false：赤で残す。msg は文字か、理由の並び（配列）。
    window.ecsToast = function (msg, ok) {
      try {
        var t = document.getElementById('ecsToast'), b = document.getElementById('ecsToastBody');
        if (!t) return;
        clearTimeout(timer);
        if (ok) {
          b.innerHTML = '<b>✅ ' + esc(Array.isArray(msg) ? msg.join(' ') : msg) + '</b>';
        } else {
          var list = Array.isArray(msg) ? msg : [msg];
          b.innerHTML = '<b>⚠ 保存できませんでした</b>' + (list.length ? '<ul>' + list.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>' : '');
        }
        t.className = ok ? 'ok' : 'err';
        if (ok) timer = setTimeout(window.ecsToastClose, 6000);
      } catch (e) { console.error(e); }
    };
    window.ecsToastClose = function () { var t = document.getElementById('ecsToast'); if (t) t.className = ''; };
    var ok = @json($ecsToastOk), err = @json($ecsToastErr);
    if (err && err.length) window.ecsToast(err, false);
    else if (ok) window.ecsToast(ok, true);
  })();
</script>
