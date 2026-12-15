<!DOCTYPE html>
{{-- スタッフ本人の「請求元・振込先の登録」（2026-12-09 小沼さん）。コントローラ＝StaffInvoiceController::profile／saveProfile。
     ⚠ 個人情報。口座番号まで全部出すのは、本人のこの入力欄だけ（ほかの画面は下4けた）。値はJSに渡さない。
     保存すると暗号化してDBに入る（StaffBillingProfile）。直した記録（項目の名前だけ）を残す。 --}}
<html lang="ja" data-theme="{{ \App\Support\Themes::current() }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @include('partials.pwa_head')
  <title>請求元・振込先の登録｜ECS スタッフ画面</title>
  <link rel="stylesheet" href="/ecs/style.css?v={{ \App\Support\Asset::ver('ecs/style.css') }}">
  @verbatim
  <style>
    body { background: var(--bg); color: var(--ink); }
    .bp-shell { max-width: 640px; margin: 0 auto; padding: 0 0 60px; }
    .bp-head { background: var(--brand-fill); color: #fff; padding: 14px 16px 12px; }
    .bp-head a { color: #fff; font-size: 13px; text-decoration: none; opacity: .9; }
    .bp-head h1 { font-size: 19px; margin: 4px 0 0; }
    .bp-body { padding: 12px; }
    .bp-card { background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
    .bp-card h2 { font-size: 15px; margin: 0 0 8px; }
    .bp-sub { font-size: 12.5px; color: var(--muted); line-height: 1.7; margin: 0 0 8px; }
    .bp-card label { display: grid; gap: 3px; font-size: 13px; margin-bottom: 10px; }
    .bp-card input, .bp-card select { font-size: 16px; padding: 8px 9px; border: 1px solid var(--line); border-radius: 8px; background: var(--panel); color: var(--ink); font-family: inherit; }
    .bp-req { color: var(--warn); font-size: 11px; margin-left: 4px; }
    .bp-flash { border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; font-size: 13.5px; line-height: 1.6; }
    .bp-flash.ok { background: var(--brand-soft); border: 1px solid var(--line); }
    .bp-flash.err { background: var(--warn-soft); border: 1px solid var(--warn); }
    .bp-btn { font-size: 15px; padding: 10px 16px; border-radius: 10px; border: 0; background: var(--brand-fill); color: #fff; cursor: pointer; font-family: inherit; font-weight: 700; }
  </style>
  @endverbatim
</head>
<body>
<div class="bp-shell">
  <div class="bp-head">
    <a href="{{ $back }}">← 請求書にもどる</a>
    <h1>🏠 請求元・振込先の登録</h1>
  </div>
  <div class="bp-body">
    @if (session('ok'))<div class="bp-flash ok">{{ session('ok') }}</div>@endif
    @if ($errors->any())
      <div class="bp-flash err">@foreach ($errors->all() as $e)<div>⚠ {{ $e }}</div>@endforeach</div>
    @endif

    <p class="bp-sub">一度登録すると、毎月の請求書に使います（変わったときだけ直してください）。
      入れた内容は<b>暗号化して</b>保管し、会社でも見られるのは管理の担当だけです。</p>

    <form method="POST" action="/staff/invoice/profile" autocomplete="on">@csrf
      <div class="bp-card">
        <h2>請求元（あなた）</h2>
        <label>氏名<span class="bp-req">必須</span><input type="text" name="name" required maxlength="60" value="{{ old('name', $name) }}" autocomplete="name"></label>
        <label>郵便番号<span class="bp-req">必須</span><input type="text" name="postal" required maxlength="10" inputmode="numeric" placeholder="例 123-4567" value="{{ old('postal', $p?->postal) }}" autocomplete="postal-code"></label>
        <label>住所<span class="bp-req">必須</span><input type="text" name="address" required maxlength="200" placeholder="例 東京都千代田区丸の内1-1-1" value="{{ old('address', $p?->address) }}" autocomplete="street-address"></label>
        <label>ビル名・部屋番号など<input type="text" name="building" maxlength="200" value="{{ old('building', $p?->building) }}"></label>
        <label>電話番号<span class="bp-req">必須</span><input type="tel" name="tel" required maxlength="20" placeholder="例 090-1234-5678" value="{{ old('tel', $p?->tel) }}" autocomplete="tel"></label>
        <label>メールアドレス<span class="bp-req">必須</span><input type="email" name="email" required maxlength="200" value="{{ old('email', $p?->email) }}" autocomplete="email"></label>
        <label>登録番号（インボイス・持っている人だけ）<input type="text" name="reg_no" maxlength="20" placeholder="例 T1234567890123" value="{{ old('reg_no', $p?->reg_no) }}"></label>
      </div>
      <div class="bp-card">
        <h2>振込先</h2>
        <label>金融機関名<span class="bp-req">必須</span><input type="text" name="bank_name" required maxlength="60" placeholder="例 みずほ銀行" value="{{ old('bank_name', $p?->bank_name) }}"></label>
        <label>支店名<span class="bp-req">必須</span><input type="text" name="bank_branch" required maxlength="60" placeholder="例 渋谷支店" value="{{ old('bank_branch', $p?->bank_branch) }}"></label>
        <label>預金種別<span class="bp-req">必須</span>
          <select name="bank_type" required>
            @foreach (['普通', '当座'] as $t)<option value="{{ $t }}" @selected(old('bank_type', $p?->bank_type ?: '普通') === $t)>{{ $t }}</option>@endforeach
          </select>
        </label>
        <label>口座番号<span class="bp-req">必須</span><input type="text" name="bank_number" required maxlength="10" inputmode="numeric" placeholder="例 1234567" value="{{ old('bank_number', $p?->bank_number) }}" autocomplete="off"></label>
        <label>口座名義（カナ）<span class="bp-req">必須</span><input type="text" name="bank_holder" required maxlength="60" placeholder="例 ヤマダ タロウ" value="{{ old('bank_holder', $p?->bank_holder) }}" autocomplete="off"></label>
      </div>
      <button type="submit" class="bp-btn">保存する</button>
    </form>
  </div>
</div>
@include('partials.save_toast')
</body>
</html>
