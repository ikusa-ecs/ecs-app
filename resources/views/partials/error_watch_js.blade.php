{{-- エラーの見張り（画面のほう）＋「🐞 不具合を報告」ボタン（2026-12-14 小沼さん）。正本＝App\Support\ErrorWatch。
     ・画面のプログラムが止まったら、自動で /client-error に送る（同じものは1画面で1回・1画面で5件まで）。
     ・右下の「🐞 不具合を報告」を押すと、ひとことを書いて /bug-report に送る（画面のURL・直前のエラーも一緒に）。
     ⚠ 頭（layouts/app）とスタッフ画面（staff_portal）に入れている。ログインしている画面だけ。
     ⚠ 見張りのせいで画面が止まらないよう、全部 try で包む。 --}}
@auth
<style>
  #ecsBugBtn { position: fixed; right: 12px; bottom: 12px; z-index: 900; padding: 6px 10px; border-radius: 999px;
    border: 1px solid var(--line, #d6c7b5); background: var(--panel, #fff); color: var(--ink, #4a3a2a); font-size: 12px;
    opacity: .75; cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,.12); }
  #ecsBugBtn:hover { opacity: 1; }
  #ecsBugBg { position: fixed; inset: 0; z-index: 1100; background: rgba(0,0,0,.45); display: none; align-items: center; justify-content: center; padding: 12px; }
  #ecsBugBg.open { display: flex; }
  #ecsBugBox { background: var(--panel, #fff); color: var(--ink, #333); border-radius: 12px; padding: 16px; width: 100%; max-width: 460px; box-shadow: 0 8px 30px rgba(0,0,0,.25); }
  #ecsBugBox h3 { margin: 0 0 6px; font-size: 16px; }
  #ecsBugBox p { margin: 0 0 8px; font-size: 12px; opacity: .8; }
  #ecsBugText { width: 100%; min-height: 110px; box-sizing: border-box; font-size: 14px; padding: 8px; border-radius: 8px; border: 1px solid var(--line, #ccc); background: var(--surface, #fff); color: inherit; }
  #ecsBugBox .row { display: flex; gap: 8px; justify-content: flex-end; margin-top: 10px; }
  #ecsBugMsg { font-size: 13px; margin-top: 8px; }
  @media print { #ecsBugBtn, #ecsBugBg { display: none !important; } }
</style>
<button type="button" id="ecsBugBtn" title="不具合があれば押して、内容を書いてください（開発担当に届きます）">🐞 不具合を報告</button>
<div id="ecsBugBg" role="dialog" aria-modal="true" aria-labelledby="ecsBugTitle">
  <div id="ecsBugBox">
    <h3 id="ecsBugTitle">🐞 不具合があれば、内容を書いてください</h3>
    <p>この画面のURLと、直前に画面で起きたエラーも一緒に開発担当（チャットワーク）へ届きます。<br>
       「何をしたら」「どうなった」「本当はどうなってほしい」を書いてもらえると早く直せます。</p>
    <textarea id="ecsBugText" maxlength="2000" placeholder="例）開催日を1/22に変えて「確定」を押したら、画面が開き直して元に戻った"></textarea>
    <div id="ecsBugMsg"></div>
    <div class="row">
      <button type="button" class="btn" id="ecsBugCancel">やめる</button>
      <button type="button" class="btn primary" id="ecsBugSend">送る</button>
    </div>
  </div>
</div>
<script>
(function () {
  try {
    var TOKEN = @json(csrf_token());
    var recent = [];      // 直前のエラー（🐞で一緒に送る）
    var sentKeys = {};    // 同じエラーは1画面で1回だけ
    var sentCount = 0;    // 1画面で5件まで（エラーが続けて出る画面で送りすぎない）

    function post(url, body) {
      try {
        return fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': TOKEN },
          body: JSON.stringify(body),
          credentials: 'same-origin',
          keepalive: true
        });
      } catch (e) { return Promise.reject(e); }
    }

    // ほかの会社の部品（拡張機能・外の広告など）のエラーは見ない
    function ours(src) {
      if (!src) return true;
      return src.indexOf(location.origin) === 0;
    }
    function ignorable(msg) {
      msg = String(msg || '');
      return msg === 'Script error.' || msg.indexOf('ResizeObserver loop') !== -1;
    }

    function report(msg, src, line, col, stack) {
      try {
        if (ignorable(msg) || !ours(src)) return;
        var key = msg + '|' + src + '|' + line;
        recent.push(String(msg).slice(0, 200) + (src ? ' (' + String(src).replace(location.origin, '') + ':' + line + ')' : ''));
        if (recent.length > 5) recent.shift();
        if (sentKeys[key] || sentCount >= 5) return;
        sentKeys[key] = 1; sentCount++;
        post('/client-error', {
          message: String(msg).slice(0, 1900), source: src ? String(src).slice(0, 490) : '',
          line: line || null, col: col || null,
          stack: stack ? String(stack).slice(0, 5900) : '', url: location.href.slice(0, 990)
        }).catch(function () {});
      } catch (e) {}
    }

    window.addEventListener('error', function (ev) {
      // 画像が読めない等（ev.error が無く target が要素）は数えない
      if (ev && ev.target && ev.target !== window && !ev.error) return;
      report(ev.message, ev.filename, ev.lineno, ev.colno, ev.error && ev.error.stack);
    });
    window.addEventListener('unhandledrejection', function (ev) {
      var r = ev && ev.reason;
      if (!r) return;
      // 通信の失敗（電波が悪い等）は画面のプログラムの不具合ではないので送らない
      var m = (r && r.message) ? r.message : String(r);
      if (/Failed to fetch|NetworkError|Load failed|AbortError/i.test(m)) return;
      report('（約束の失敗）' + m, location.href, 0, 0, r && r.stack);
    });
    // ほかのJSから「ここで失敗した」と知らせたいとき用（try/catch で握りつぶしている所など）
    window.ecsReportError = function (msg, err) {
      report(String(msg) + (err && err.message ? '：' + err.message : ''), location.href, 0, 0, err && err.stack);
    };

    // ---- 🐞 おかしい ----
    var bg = document.getElementById('ecsBugBg');
    var text = document.getElementById('ecsBugText');
    var msgEl = document.getElementById('ecsBugMsg');
    var sendBtn = document.getElementById('ecsBugSend');
    function open() { bg.classList.add('open'); msgEl.textContent = ''; sendBtn.disabled = false; setTimeout(function () { text.focus(); }, 30); }
    function close() { bg.classList.remove('open'); }
    document.getElementById('ecsBugBtn').addEventListener('click', open);
    document.getElementById('ecsBugCancel').addEventListener('click', close);
    bg.addEventListener('click', function (e) { if (e.target === bg) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && bg.classList.contains('open')) close(); });
    sendBtn.addEventListener('click', function () {
      var t = text.value.trim();
      if (!t) { msgEl.textContent = 'ひとこと書いてください。'; text.focus(); return; }
      sendBtn.disabled = true; msgEl.textContent = '送っています…';
      post('/bug-report', {
        text: t, url: location.href.slice(0, 990), title: document.title.slice(0, 190),
        recent: recent.join('\n').slice(0, 3900), screen: window.innerWidth + '×' + window.innerHeight
      }).then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        text.value = '';
        msgEl.textContent = '✅ 届きました。ありがとうございます！';
        setTimeout(close, 1400);
      }).catch(function () {
        sendBtn.disabled = false;
        msgEl.textContent = '送れませんでした。お手数ですが、チャットワークで直接教えてください。';
      });
    });
  } catch (e) {}
})();
</script>
@endauth
