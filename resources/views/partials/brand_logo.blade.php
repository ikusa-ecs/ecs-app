{{-- ログイン前後の小さな画面（ログイン・確認コード・パスワード再設定・初回設定）の上に出すロゴ。
     仮アイコン（ひし形パズル）＋ECSの文字。5画面ともここを読むので、正式版ができたら絵を差し替えるだけでよい。
     ⚠ 絵は2枚とも背景が透明。黒ベースの画面でも白い四角が出ないようにするため、1枚にまとめた絵は使わない。
     ⚠ 大きさ・並びの指定は public/ecs/style.css の .brand-logo-mark／.brand-logo-text。 --}}
<div class="brand">
  <img class="brand-logo-mark" src="/ecs/icon/mark.png?v={{ \App\Support\Asset::ver('ecs/icon/mark.png') }}" alt="" width="132" height="132">
  <img class="brand-logo-text" src="/ecs/icon/logo-text.png?v={{ \App\Support\Asset::ver('ecs/icon/logo-text.png') }}" alt="ECS" width="108" height="28">
  <small>スタッフアサイン管理</small>
</div>
