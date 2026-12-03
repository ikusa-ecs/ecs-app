<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @include('partials.pwa_head')
  <title>ECS 2段階認証</title>
  <link rel="stylesheet" href="/ecs/style.css?v={{ \App\Support\Asset::ver('ecs/style.css') }}">
  <style>
    body { display: flex; align-items: center; justify-content: center; min-height: 100vh; background: #3a2d20; }
    .login-card {
      background: #fff; width: 380px; max-width: 92vw; border-radius: 16px;
      padding: 36px 34px; box-shadow: 0 20px 50px rgba(0,0,0,0.35);
    }
    .login-card .brand { font-size: 30px; font-weight: 800; letter-spacing: 2px; color: var(--brand-ink); text-align: center; }
    .login-card .brand small { display:block; font-size: 12px; font-weight: 400; color: var(--muted); letter-spacing: 0; margin-top: 4px; }
    .login-card h1 { font-size: 17px; text-align: center; margin: 22px 0 6px; }
    .login-card p.lead { text-align: center; color: var(--muted); font-size: 13px; margin: 0 0 22px; }
    .code-input { text-align:center; letter-spacing: 8px; font-size: 22px; font-family: monospace; }
    .alt { margin-top: 14px; text-align:center; }

    /* ここから下は「黒ベース（ダークモード）」のときだけ効く上書き。
       この画面はログイン前なので、いまは今までどおりの色で出ます（テーマは分からないため）。
       将来ログイン前にもテーマを付けられるようになったときのために、書き方だけそろえておく。 */
    html[data-theme="dark"] body { background: var(--bg); }
    html[data-theme="dark"] .login-card { background: var(--panel); }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="brand">ECS<small>スタッフアサイン管理</small></div>
    <h1>2段階認証</h1>
    <p class="lead">
      登録メールアドレス宛に確認コードを送りました。<br>
      メールに届いた6桁のコードを入力してください。
    </p>

    @if (session('status') === 'confirmation-code-sent')
      <div style="background:var(--ok-soft, #e7f6ec); color:#166534; border:1px solid #b7e0c2; border-radius:10px; padding:12px 14px; font-size:13px; margin-bottom:16px;">
        新しい確認コードをメールで送りました。
      </div>
    @endif

    @if ($errors->any())
      <div style="background:#fdecec; color:#b91c1c; border:1px solid #f3c0c0; border-radius:10px; padding:12px 14px; font-size:13px; margin-bottom:16px;">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="/otp">
      @csrf
      <div class="form-row">
        <label>確認コード（6桁）</label>
        {{-- ⚠ maxlength は 6 にしない。メールから「 123456」のように前に空白ごとコピーすると、
             6文字で切られて静かに5桁になり、正しく写しているのに弾かれる（2026-09-01 に判明）。
             余分な文字はサーバー側で落とすので、ここでは長めに許す。 --}}
        <input class="code-input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" placeholder="______" required autofocus>
        <span style="display:block; margin-top:6px; font-size:12px; color:var(--muted); text-align:center;">
          全角で入っていても大丈夫です。空白が混ざっていても読み取ります。
        </span>
      </div>

      {{-- この端末をおぼえる（2026-09-03）。
           ⚠ checked を付けない＝初期はOFF。共用パソコンでうっかりおぼえさせないため。 --}}
      <label style="display:flex; align-items:flex-start; gap:7px; font-size:12.5px; color:var(--ink); margin:12px 0 4px; cursor:pointer;">
        <input type="checkbox" name="remember_device" value="1" style="margin-top:2px; flex-shrink:0;">
        <span>
          この端末では次回からコードを省略する（30日間）
          <span style="display:block; color:var(--muted); font-size:11.5px; margin-top:2px;">
            自分のパソコン・スマホのときだけ入れてください。共用の端末では入れないでください。
          </span>
        </span>
      </label>

      <button class="btn primary" type="submit" style="width:100%; justify-content:center; margin-top:6px;">ログイン</button>
    </form>

    <div class="alt">
      <form method="POST" action="/otp/resend" style="margin:0;">
        @csrf
        <button type="submit" style="background:none; border:none; padding:0; color:var(--muted); font-size:12px; cursor:pointer; text-decoration:underline;">コードが届かない場合は再送する</button>
      </form>
    </div>

    <div class="alt" style="margin-top:10px;">
      <form method="POST" action="/logout" style="margin:0;">
        @csrf
        <button type="submit" style="background:none; border:none; padding:0; color:var(--muted); font-size:12px; cursor:pointer; text-decoration:underline;">ログインし直す</button>
      </form>
    </div>

    <p class="muted" style="text-align:center; font-size:11px; margin-top:16px; color:var(--muted);">
      送信先：{{ $email }}
    </p>
  </div>
</body>
</html>
