{{--
  名簿（/staff）・社員名簿（/employees）の詳細パネルで、管理者以上が生年月日を見る・直すための部品（2026-12-09 小沼さん）。

  ⚠ なぜ「開いたときに1人ぶんだけ取りに行く」のか：
    名簿は一覧ぶんのデータを全部ページに埋めて作っている。そこに生年月日を混ぜると、
    一覧を開いただけで全員の生年月日がページの中身に入ってしまう（個人情報）。
    なので詳細を開いたときに GET /people/{id}/birth-date（管理者以上）で、その1人ぶんだけ受け取る。
  ⚠ 入力欄・注意書きは partials/birth_date_selects をそのまま使う（どの画面でも同じ見た目・同じ注意）。
    画面のJSで作る欄なので、<template> に1つだけ作っておき、詳細を開くたびに写して使う。
  ⚠ 読み込みが終わるまで欄は押せない＆保存にも混ぜない（data-loaded="1" になってから）。
    読み込み前に保存して、空の生年月日を送ってしまわないように（サーバー側も空なら消さないが、二重の歯止め）。

  使い方： @include('partials.birth_date_admin', ['canEdit' => $canManageOffice ?? false])
    JS：ecsBirthAdmin.html() で欄のHTML、ecsBirthAdmin.load(箱, 人のID) で読み込み、
        ecsBirthAdmin.append(箱, URLSearchParams) で保存の中身に足す（読み込めていないときは足さない）。
--}}
{{-- 「○歳」の仕掛け。⚠ template の中では script が動かないので、先にここで読み込んでおく。 --}}
@include('partials.birth_date_script')
@if (! empty($canEdit))
  <template id="birthDateAdminTpl">
    @include('partials.birth_date_selects', ['value' => null])
  </template>
  <script>
    window.ecsBirthAdmin = (function () {
      function selects(box) {
        return ['y', 'm', 'd'].map(function (k) { return box.querySelector('[name="birth_' + k + '"]'); });
      }
      function setStatus(box, text, bad) {
        var s = box.querySelector('.birth-admin-status');
        if (!s) return;
        s.textContent = text;
        s.style.color = bad ? 'var(--danger)' : 'var(--muted)';
      }
      return {
        // 欄のHTML（template の写し）。読み込みが終わるまで押せない状態で返す。
        html: function () {
          var t = document.getElementById('birthDateAdminTpl');
          if (!t) return '';
          return '<div class="birth-admin-status" style="font-size:12.5px; margin-bottom:4px;">読み込み中…</div>'
            + t.innerHTML.replace(/<select /g, '<select disabled ');
        },
        // その1人ぶんの生年月日を受け取って欄に入れる（何度呼んでも1回だけ取りに行く）。
        load: function (box, personId) {
          if (!box || box.dataset.loaded === '1' || box.dataset.loading === '1') return;
          box.dataset.loading = '1';
          fetch('/people/' + encodeURIComponent(personId) + '/birth-date', { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
            .then(function (j) {
              var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String((j && j.birth_date) || ''));
              var sel = selects(box);
              var vals = m ? [String(+m[1]), String(+m[2]), String(+m[3])] : ['', '', ''];
              sel.forEach(function (el, i) { if (el) { el.value = vals[i]; el.disabled = false; } });
              box.dataset.loaded = '1';
              setStatus(box, m ? 'いまの登録：' + (+m[1]) + '年' + (+m[2]) + '月' + (+m[3]) + '日' : 'いまの登録：まだありません', false);
              if (window.ecsBirthDateRefresh) window.ecsBirthDateRefresh();
            })
            .catch(function (err) {
              setStatus(box, '生年月日を読み込めませんでした（' + err + '）。開き直してください。', true);
            })
            .then(function () { box.dataset.loading = ''; });
        },
        // 保存の中身に生年月日を足す。⚠ 読み込めていないときは足さない（空で送らない）。
        append: function (box, body) {
          if (!box || box.dataset.loaded !== '1') return;
          selects(box).forEach(function (el, i) { if (el) body.append('birth_' + 'ymd'.charAt(i), el.value); });
        }
      };
    })();
  </script>
@endif
