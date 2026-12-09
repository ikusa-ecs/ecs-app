{{--
  名簿（/staff）・社員名簿（/employees）の詳細パネルに出す「🕘 編集履歴」（先人 #48／2026-12-09 小沼さん）。

  ⚠ 開いたときに1人ぶんだけ GET /people/{id}/history で取りに行く（一覧のデータには混ぜない＝ページを軽く保つ）。
  ⚠ 記録の入口は App\Support\PersonHistoryRecorder（人の保存イベント）。この部品は見せるだけ。

  使い方： @include('partials.person_history')
    JS：ecsPersonHistory.html(人のID) で折りたたみのHTMLを返す。開いたときに自動で読み込む。
--}}
<script>
  window.ecsPersonHistory = (function () {
    function esc(s) {
      return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }
    function rowHtml(r) {
      var what;
      if (r.action === 'created') what = '<b>登録</b>';
      else if (r.action === 'deleted') what = '<b>削除</b>';
      else what = '<b>' + esc(r.field || '') + '</b>：' + (r.old != null ? esc(r.old) + ' → ' : '') + esc(r.new);
      return '<tr>'
        + '<td style="white-space:nowrap; color:var(--muted);">' + esc(r.at) + '</td>'
        + '<td>' + what + '</td>'
        + '<td style="white-space:nowrap;">' + esc(r.by) + (r.source ? '<div style="font-size:11px; color:var(--muted);">' + esc(r.source) + '</div>' : '') + '</td>'
        + '</tr>';
    }
    return {
      html: function (personId) {
        return '<details class="person-history" data-person-id="' + esc(personId) + '" style="margin-top:14px;"'
          + ' ontoggle="if(this.open)window.ecsPersonHistory.load(this)">'
          + '<summary style="cursor:pointer; font-weight:600; font-size:13px;">🕘 編集履歴（だれが・いつ・何を変えたか）</summary>'
          + '<div class="person-history-body" style="font-size:12.5px; margin-top:6px;">読み込み中…</div>'
          + '</details>';
      },
      // 開くたびに取り直す（保存した直後に開いても、いまの履歴が見えるように）。
      load: function (box) {
        var body = box.querySelector('.person-history-body');
        fetch('/people/' + encodeURIComponent(box.dataset.personId) + '/history', { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
          .then(function (j) {
            var rows = (j && j.rows) || [];
            if (!rows.length) {
              body.innerHTML = '<span style="color:var(--muted);">まだ記録はありません（2026/12/9 から記録しています）。</span>';
              return;
            }
            var note = j.total > rows.length
              ? '<div style="color:var(--muted); margin-top:4px;">新しい順に' + rows.length + '件を表示しています（全' + j.total + '件）。</div>'
              : '';
            body.innerHTML = '<div style="max-height:260px; overflow:auto;"><table class="table" style="font-size:12.5px;">'
              + '<thead><tr><th>日時</th><th>変えたこと</th><th>だれが</th></tr></thead><tbody>'
              + rows.map(rowHtml).join('') + '</tbody></table></div>' + note;
          })
          .catch(function (err) {
            body.innerHTML = '<span style="color:var(--danger);">履歴を読み込めませんでした（' + esc(err) + '）。閉じて開き直してください。</span>';
          });
      }
    };
  })();
</script>
