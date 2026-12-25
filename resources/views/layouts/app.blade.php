{{-- 社員側の画面で共通して使う骨組み（土台）。各画面はこれを @extends して中身だけ書く。 --}}
<!DOCTYPE html>
{{-- 画面の色（テーマ）＝人ごとに選べる（2026-09-09 baba要望）。マイページで変えられる。
     ⚠ 色そのものは public/ecs/style.css の html[data-theme="…"] に書いてある。
       ここには色を書かない（2か所に分かれると必ず食い違う）。 --}}
<html lang="ja" data-theme="{{ \App\Support\Themes::current() }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0" id="ecsViewport">
  @include('partials.pwa_head')
  {{-- 「PC表示に切り替える」を選んでいる端末では、画面の幅を1200pxとして扱わせる。
       ＝スマホでも今までのPCの見た目のまま（指で拡大・移動して見る形）になる。
       画面が表示される前にここで差し替えるので、切り替わりのチラつきが起きない。 --}}
  <script>
    try {
      if (localStorage.getItem('ecs_force_pc') === '1') {
        document.getElementById('ecsViewport').setAttribute('content', 'width=1200');
        document.documentElement.classList.add('force-pc');
      }
    } catch (e) {}
  </script>
  <title>ECS @yield('title')</title>
  {{-- カレンダーの「週のはじまり」（2026-09-15 baba要望）。'sun'＝日曜はじまり／'mon'＝月曜はじまり。
       ⚠ カレンダーを描く画面は、必ずこの値を見る（画面ごとに固定で書かない）。
         もとは画面ごとにバラバラで、社員の出勤可能日だけ月曜はじまりだった。 --}}
  <script>window.ECS_WEEK_START = @json(\App\Support\WeekStart::current());</script>
  @include('partials.client_sama_js')
  @include('partials.week_start_js')
  {{-- 共通CSS。末尾の ?v= はファイルの更新日時。中身を直すたびに数字が変わるので、
       スマホやPCが古いCSSを覚えたまま「直したのに変わらない」となるのを防ぐ。 --}}
  <link rel="stylesheet" href="/ecs/style.css?v={{ \App\Support\Asset::ver('ecs/style.css') }}">
  {{-- 前回「メニューをたたんだ」状態を、画面が表示される前に復元する（一瞬メニューが見えてから消える"チラつき"を防ぐ）。 --}}
  @include('partials.keep_scroll_js')
  <script>
    try { if (localStorage.getItem('ecs_nav_hidden') === '1') document.documentElement.classList.add('nav-collapsed'); } catch (e) {}
  </script>
  {{-- 各画面が追加するCSSや読み込みは @push('head') でここに入る --}}
  @stack('head')
</head>
<body>
<div class="app">

  {{-- 左メニュー（共通） --}}
  @include('partials.sidebar')

  {{-- スマホでメニューを開いている間だけ出る「後ろの暗い幕」。押すと閉じる。
       PCでは常に非表示（CSSで狭い画面のときだけ表示している）。 --}}
  <button type="button" class="nav-backdrop" onclick="ECScloseNav()" aria-label="メニューを閉じる" tabindex="-1"></button>

  {{-- 本文 --}}
  <div class="main">
    <div class="topbar">
      {{-- ☰＝左メニューの開閉ボタン。押すたびにメニューをたたむ／戻す。 --}}
      <button type="button" class="nav-toggle" onclick="ECStoggleNav()" aria-label="メニューを開く／閉じる" title="メニューを開く／閉じる">☰</button>
      <h1>@yield('h1')</h1>
      <div class="spacer"></div>
      {{-- ログイン中の本人の権限を表示（Administrator／管理者／社員／スタッフ）。以前は「社員」固定だった。 --}}
      @auth
        @php
          $__permLabels = ['admin' => 'Administrator', 'manager' => '管理者', 'employee' => '社員', 'staff' => 'スタッフ'];
        @endphp
        {{-- 🐞 不具合を報告（2026-12-14）。中身は partials/error_watch_js。
             左メニューに置くと、マイメニューを使ったとき「すべてのメニュー」の中に隠れるので右上へ（2026-12-25 🐞#27）。
             ⚠ 画面に浮かせない（確定ボタンにかぶる）。出す人は前と同じ「社員以上」。スタッフはマイページにボタンがある。 --}}
        @if (in_array(Auth::user()->permission, ['employee', 'manager', 'admin'], true))
          <button type="button" class="bug-btn" id="ecsBugBtn" onclick="if (window.ecsOpenBugReport) { ecsOpenBugReport(); }" title="不具合を報告" aria-label="不具合を報告">🐞<span class="bug-btn-text"> 不具合を報告</span></button>
        @endif
        <span class="role-pill">{{ $__permLabels[Auth::user()->permission] ?? '社員' }}</span>
      @endauth
    </div>
    {{-- 「いま見本の色で見ています」の帯（2026-09-09）。
         ⚠ 見本は保存されていないので、必ずそれと分かるようにする。
           分からないと「色を変えたつもりが、次に開いたら戻っている」となる。 --}}
    @if (\App\Support\Themes::previewLabel())
      <div class="theme-preview-bar">
        <span>🎨 いま「{{ \App\Support\Themes::previewLabel() }}」の見本を表示しています（保存はされていません）。</span>
        <a href="{{ request()->url() }}">いつもの色に戻す</a>
      </div>
    @endif
    <div class="content">
      @yield('content')
    </div>
  </div>
</div>

{{-- ☰ボタンで左メニューを開閉する。
     PC   ＝メニューを丸ごと消して本文をフル幅に。たたんだ状態はブラウザに記憶する。
     スマホ＝本文の上に重ねてスライドで出す。こちらは記憶しない（毎回、閉じた状態で始まる）。
             横に並べたままだと375pxの画面で本文が143pxしか残らないため、作りを分けている。 --}}
<script>
  function ECSisNarrow(){
    return window.matchMedia('(max-width: 720px)').matches;
  }
  function ECStoggleNav(){
    var root = document.documentElement;
    if (ECSisNarrow()) { root.classList.toggle('nav-open'); return; }
    var hidden = root.classList.toggle('nav-collapsed');
    try { localStorage.setItem('ecs_nav_hidden', hidden ? '1' : '0'); } catch (e) {}
  }
  function ECScloseNav(){
    document.documentElement.classList.remove('nav-open');
  }

  {{-- メニュー内のリンクを押したら閉じる（そのページへ移動するので開けっぱなしにしない）。 --}}
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('.sidebar nav a') : null;
    if (a) ECScloseNav();
  });
  {{-- Escキーでも閉じる。画面を広げたとき（横向き・PC表示）に開いたままにならないようにもする。 --}}
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') ECScloseNav(); });
  window.addEventListener('resize', function () { if (!ECSisNarrow()) ECScloseNav(); });
</script>

{{-- 日付の入力欄は、右端のカレンダーマークだけでなく「どこを押しても」カレンダーが開くようにする。
     ブラウザの既定はマークの上だけなので、社内FBで「押しても反応しない」と指摘があった。 --}}
<script>
  document.addEventListener('click', function (e) {
    var el = e.target;
    if (!el || el.tagName !== 'INPUT' || el.type !== 'date') return;
    if (el.readOnly || el.disabled) return;
    if (typeof el.showPicker !== 'function') return;   // 古いブラウザは今まで通り
    try { el.showPicker(); } catch (err) {}            // 既に開いている等は無視
  });
</script>

{{-- 各画面のJavaScriptは @push('scripts') でここに入る --}}
@include('partials.error_watch_js')
{{-- 未経験の人をDにしようとしたら確かめる窓（ecsConfirmDirector・2026-12-15）。各画面のJSより先に読む。 --}}
@include('partials.director_experience_js')
@stack('scripts')
@include('partials.save_toast')
</body>
</html>
