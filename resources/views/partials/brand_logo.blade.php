{{-- ログイン前後の小さな画面（ログイン・確認コード・パスワード再設定・初回設定）の上に出すロゴ。
     ECSの文字の絵だけ（ひし形パズルのマークは 2026-12-01 に外した＝小沼さん）。5画面ともここを読む。
     ⚠ 絵は背景が透明。大きさ・並びの指定は public/ecs/style.css の .brand-logo-text。 --}}
<div class="brand">
  <img class="brand-logo-text" src="/ecs/icon/logo-text.png?v={{ \App\Support\Asset::ver('ecs/icon/logo-text.png') }}" alt="ECS" width="108" height="28">
  <small>スタッフアサイン管理</small>
</div>
