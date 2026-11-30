{{-- ブラウザのタブとスマホのホーム画面に出すアイコンの指定。<head> のある画面はぜんぶここを読む。
     ⚠ なぜ書くか：書かなくてもブラウザは /favicon.ico を見に行くが、前に「空の favicon.ico」を覚えたブラウザは
       ずっと地球儀のままになり、読み直しても直らなかった（2026-11-30 本番で発覚）。
       番号つきのURL（?v=）で指定すれば、ブラウザが「新しい絵だ」と分かって取り直す。
     ⚠ <head> を持つ画面を新しく作ったら、この1行（@include('partials.icons')）も入れる。 --}}
<link rel="icon" type="image/png" sizes="32x32" href="/ecs/icon/favicon-32.png?v={{ \App\Support\Asset::ver('ecs/icon/favicon-32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="/ecs/icon/favicon-16.png?v={{ \App\Support\Asset::ver('ecs/icon/favicon-16.png') }}">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ \App\Support\Asset::ver('apple-touch-icon.png') }}">
