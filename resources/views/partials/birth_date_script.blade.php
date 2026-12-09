@once
  <script>
    // 生年月日の「○歳」を出す（partials/birth_date_selects と対・2026-12-09 小沼さん）。
    //
    // ⚠ なぜ要るか：入社年月日の欄に生年月日を入れる事故が2回あった。逆の取り違えも起こりうるので、
    //   選んだ内容を「○歳」に言い換えて見せる。入社日を選ぶと「3歳」のように出て、ひと目でおかしいと分かる。
    // ⚠ 入れられる画面が6つあるので、この見せ方は**ここ1か所**にまとめる。
    //   JavaScript が動かなくても、案内が出なくなるだけで入力そのものはできる（保存の確かめはサーバー側）。
    (function () {
      function paint(box) {
        if (!box) return;
        var y = box.querySelector('[name="birth_y"]');
        var m = box.querySelector('[name="birth_m"]');
        var d = box.querySelector('[name="birth_d"]');
        var out = box.querySelector('.birth-date-echo');
        if (!y || !m || !d || !out) return;

        function say(text, bad) {
          out.textContent = text;
          // ⚠ 色を16進で書かない（黒ベースのテーマで沈む）。
          out.style.color = bad ? 'var(--danger)' : 'var(--muted)';
          out.style.fontWeight = bad ? '700' : 'normal';
        }

        if (!y.value && !m.value && !d.value) { say('', false); return; }
        if (!y.value || !m.value || !d.value) { say('年・月・日をすべて選んでください。', true); return; }

        var yy = Number(y.value), mm = Number(m.value), dd = Number(d.value);
        // 2月30日のような「無い日」は保存できない（サーバー側でも止める）。先に知らせる。
        var dt = new Date(yy, mm - 1, dd);
        if (dt.getFullYear() !== yy || dt.getMonth() !== mm - 1 || dt.getDate() !== dd) {
          say('⚠ ' + yy + '年' + mm + '月' + dd + '日はありません。日を選び直してください。', true);
          return;
        }

        var now = new Date();
        var age = now.getFullYear() - yy;
        if (now.getMonth() + 1 < mm || (now.getMonth() + 1 === mm && now.getDate() < dd)) age--;
        var when = yy + '年' + mm + '月' + dd + '日';

        if (age < 15) {
          say('⚠ ' + when + '＝' + Math.max(age, 0) + '歳になります。入社年月日を選んでいませんか？', true);
        } else {
          say('選んだ日：' + when + '（' + age + '歳）', false);
        }
      }

      // 名簿は詳細を開いたときに欄を作る＝あとから出てくる欄にも効くよう、まとめて受ける。
      document.addEventListener('change', function (e) {
        var t = e.target;
        if (!t || !t.name || t.name.indexOf('birth_') !== 0) return;
        paint(t.closest ? t.closest('.birth-date-field') : null);
      });

      function refresh() {
        Array.prototype.forEach.call(document.querySelectorAll('.birth-date-field'), paint);
      }

      window.ecsBirthDateRefresh = refresh;   // あとから欄を作った・値を入れた画面が呼ぶ
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refresh);
      } else {
        refresh();
      }
    })();
  </script>
@endonce
