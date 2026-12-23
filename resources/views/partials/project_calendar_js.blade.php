{{-- 「📅 カレンダーに登録」ボタンの部品（2026-12-01 小沼さん・FB No.33）。マイページの「営業担当の案件」と「カレンダー未登録の案件」で使う。
     中身の正本＝App\Support\ProjectEventCalendar（サーバー）。ここは押す・結果を出すだけ。
     使う側で先に window.ECS_CAL_STATES（案件ID => 状態）・window.ECS_GCAL（configured, linked）・window.ECS_CSRF を置くこと。
     ⚠ このファイルのJSに、Bladeの命令になる「アットマーク」や二重の波かっこを書かないこと（画面が500になる）。 --}}
<style>
  .pcal { display: inline-block; margin-top: 4px; font-size: 12px; }
  .pcal-btn { padding: 3px 9px; border: 1px solid var(--brand-dark, #6b4423); border-radius: 7px; background: var(--panel, #fff);
    color: var(--brand-dark, #6b4423); font-size: 12px; font-weight: 700; font-family: inherit; cursor: pointer; white-space: nowrap; }
  .pcal-btn:disabled { opacity: .5; cursor: default; }
  .pcal-done { color: var(--ok-ink, #166534); font-weight: 700; white-space: nowrap; }
  .pcal-note { color: var(--muted, #8a7a6b); font-size: 11.5px; }
  .pcal-ask { display: block; margin-top: 6px; padding: 8px 10px; border: 1px solid var(--line, #e6d8c8); border-radius: 8px;
    background: var(--panel, #fff); color: var(--ink, #2c2018); font-size: 12px; line-height: 1.7; max-width: 420px; }
  .pcal-ask select { max-width: 100%; font-size: 12px; font-family: inherit; margin: 2px 0 6px; background: var(--panel, #fff); color: var(--ink, #2c2018); }
</style>
<script>
  window.ECSCal = (function () {
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function states() { return window.ECS_CAL_STATES || {}; }

    // ボタンの中身（案件1件ぶん）。⚠ 1件で失敗しても表全体を止めない＝呼ぶ側も try/catch で守る。
    function inner(id) {
      var g = window.ECS_GCAL || {};
      if (!g.configured) return '';   // 管理者の設定待ち＝ボタンを出さない
      var st = states()[id];
      if (!st) return '';
      var sid = esc(JSON.stringify(String(id)));
      // 手で「登録済み」の印を付けた案件（2026-12-01）は「手動」と出す。直すボタンは出さない（サーバーが state=done にしてくる）。
      // 「何が」登録ずみか分かるように「カレンダー」を付ける（2026-12-21 小沼さん。ドライブと並ぶため）。
      var done = st.label ? '<span class="pcal-done">✅ カレンダー登録' + (st.manual ? '済み（手動・' : (st.handLinked ? 'ずみ（手でつないだ・' : 'ずみ（')) + esc(st.label) + '）</span>' : '';
      if (st.state === 'blocked') {
        return (done ? done + ' ' : '') + '<span class="pcal-note">📅 ' + esc(st.reason) + '</span>';
      }
      if (st.state === 'done') return done;   // 登録ずみ（手動も）はボタンを出さない
      if (!g.linked) {
        return (done ? done + ' ' : '') + '<button type="button" class="pcal-btn" onclick="ECSCal.needLink()">📅 カレンダーに登録</button>';
      }
      if (st.state === 'stale') {
        return done + ' <button type="button" class="pcal-btn" onclick="ECSCal.register(' + sid + ')" title="案件の中身が変わっています。カレンダーの予定を今の中身で上書きします">↻ カレンダーも直す</button>';
      }
      return '<button type="button" class="pcal-btn" onclick="ECSCal.register(' + sid + ')" title="受けた拠点のイベントカレンダーに、あなたの名義で入れます">📅 カレンダーに登録</button>';
    }
    function cell(id) {
      try {
        return '<span class="pcal" data-pcal="' + esc(id) + '">' + inner(id) + '</span>';
      } catch (e) {
        return '';
      }
    }
    function box(id) {
      var all = document.querySelectorAll('[data-pcal]');
      for (var i = 0; i < all.length; i++) { if (all[i].getAttribute('data-pcal') === String(id)) return all[i]; }
      return null;
    }
    function refresh(id) { var b = box(id); if (b) b.innerHTML = inner(id); }

    function needLink() {
      if (confirm('先にGoogleカレンダーと連携してください。\n（はじめに1回だけ、Googleで「許可」を押します）\n\nいま連携しますか？')) {
        location.href = '/google-calendar/connect?back=' + encodeURIComponent(location.pathname + location.search);  // 連携が済んだらこの画面に戻る（2026-12-03）
      }
    }

    // 手作りの予定が見つかった＝つなぐか・新しく作るかを選んでもらう。
    function ask(id, cands) {
      var b = box(id);
      if (!b) return;
      var labels = { main: '拠点のイベントカレンダー', arena_allday: 'ARENAイベント（終日）', arena_timed: 'ARENAイベント（時刻つき）', office_copy: '拠点のイベントカレンダー（コピー）' };
      var html = '<span class="pcal-ask">🔎 同じ企業名の予定が、その日のカレンダーにすでにあります。つなぐと<b>新しく作らず、その予定を登録ずみ</b>にします（中身は書き換えません。あとで「↻ カレンダーも直す」で直せます）。<br>';
      Object.keys(cands).forEach(function (kind) {
        html += '<b>' + esc(labels[kind] || kind) + '</b><br><select data-kind="' + esc(kind) + '"><option value="">新しく作る</option>';
        (cands[kind] || []).forEach(function (c, i) {
          html += '<option value="' + esc(c.id) + '"' + (i === 0 ? ' selected' : '') + '>この予定とつなぐ：' + esc(c.when) + ' ' + esc(c.summary) + '</option>';
        });
        html += '</select><br>';
      });
      html += '<button type="button" class="pcal-btn" data-go="1">これで登録</button> <button type="button" class="pcal-btn" data-cancel="1">やめる</button></span>';
      b.innerHTML = html;
      b.querySelector('[data-go]').onclick = function () {
        var links = {};
        b.querySelectorAll('select[data-kind]').forEach(function (s) { links[s.getAttribute('data-kind')] = s.value; });
        register(id, true, links);
      };
      b.querySelector('[data-cancel]').onclick = function () { refresh(id); };
    }

    // 手で作った予定をはじめて上書きする＝今の題名と新しい題名を見せて聞く（2026-12-23）。
    function askOverwrite(changes) {
      return confirm('手で作った予定を上書きします。よろしいですか？\n（説明欄のメモは残して、ECSの案件ページのURLを足します）\n\n' + (changes || []).map(function (c) {
        return '■ ' + c.where + '\n今：' + c.before + ' ' + c.beforeWhen + '\n→ ' + c.after + ' ' + c.afterWhen;
      }).join('\n\n'));
    }

    function register(id, decided, links, confirmed) {
      var b = box(id);
      if (b) b.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
      if (b && !decided) b.insertAdjacentHTML('beforeend', ' <span class="pcal-note">登録中…</span>');
      fetch('/project-calendar/' + encodeURIComponent(id) + '/register', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.ECS_CSRF || '', 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ decided: !!decided, links: links || {}, confirmed: !!confirmed })
      })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          var j = res.j || {};
          if (!res.ok || !j.ok) {
            if (j.needLink) { refresh(id); needLink(); return; }
            throw new Error(j.message || '登録できませんでした');
          }
          if (j.ask) { ask(id, j.candidates || {}); return; }
          if (j.confirm) {
            refresh(id);
            if (askOverwrite(j.changes)) register(id, decided, links, true);
            return;
          }
          if (j.state) { states()[id] = j.state; }
          refresh(id);
          if (j.failed) {
            alert('⚠ 一部が入りませんでした。\n' + (j.errors || []).join('\n'));
          }
        })
        .catch(function (e) {
          refresh(id);
          alert('⚠ ' + (e && e.message ? e.message : '登録できませんでした'));
        });
    }

    return { cell: cell, register: register, needLink: needLink, refresh: refresh };
  })();
</script>
