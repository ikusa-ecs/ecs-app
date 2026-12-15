{{-- 未経験の人をDにしようとしたら確かめる窓（2026-12-15 小沼さん「未経験Dをアサインしようとした場合は注意！」）。
     正本（経験ありの決め）＝App\Support\DirectorExperience。ここはサーバーに聞いて、窓を出すだけ。
     ・使い方：Dを保存する直前に ecsConfirmDirector(人のID, 案件のID).then(function (ok) { if (ok) { 保存 } else { 元に戻す } })
     ・経験あり／コンテンツ未定 → 窓を出さずに true。未経験 → 「それでもDにしますか？」で OK=true・キャンセル=false。
     ⚠ 聞きに行くのに失敗したとき（通信エラーなど）は true＝今までどおり保存させる（確かめられないことで仕事を止めない）。
     ⚠ 頭（layouts/app）に入れている＝D決め・アサイン表・日別ボード・案件一覧・案件別アサインのどこからでも同じ窓になる。 --}}
@auth
<script>
  window.ecsConfirmDirector = function (personId, projectId) {
    try {
      if (!personId || !projectId) return Promise.resolve(true);
      var url = '/director-experience?person=' + encodeURIComponent(personId) + '&project=' + encodeURIComponent(projectId);
      return fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(function (j) {
          if (!j || !j.inexperienced) return true;
          var who = (j.name || 'この人') + 'さん';
          var what = (j.contents || []).join('・');
          return confirm('⚠ ' + who + 'は「' + what + '」が未経験です（どの役割でも入ったことがありません）。\nそれでもDにしますか？');
        })
        .catch(function (e) {
          console.warn('D未経験チェックができませんでした（保存は止めません）', e);
          return true;
        });
    } catch (e) {
      console.warn('D未経験チェックができませんでした（保存は止めません）', e);
      return Promise.resolve(true);
    }
  };
</script>
@endauth
