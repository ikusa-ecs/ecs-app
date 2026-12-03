{{-- スマホの「ホーム画面に追加」でECSをアプリのように開けるようにする（2026-12-03 小沼さん）。
     ⚠ 頭（head タグ）を持つ画面には全部これを入れる（layouts.app ＋ 独立ページ）。画面を足したら PwaHeadTest も見る。
     ⚠ public/manifest.webmanifest と public/pwa/*.png はログイン前でも誰でも見える場所＝個人情報は置かない。
       アイコンは仮（茶色に「ECS」）。ロゴが届いたら public/pwa の画像を差し替えるだけ。 --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#a15c2e">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="ECS">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
