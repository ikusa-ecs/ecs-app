{{--
  生年月日の入力欄（年・月・日の3つのプルダウン）。2026-12-09 小沼さん「飛行機の手配で生年月日が要る」。

  ⚠ どの画面から入れても**同じ見た目・同じ注意書き**にするため、注意書きもここに入れてある
    （呼ぶ側の説明文に書くと、画面ごとに言い方が変わって薄れる）。
  ⚠ 入社年月日の部品（partials/hire_date_selects）とは**わざと別**にしてある。
    入社年月日の欄に生年月日を入れる事故が2回あったので、決まり（日を必ず選ぶ・年の範囲）も見た目の色も分ける。
    こちらは青系・向こうは赤の注意。

  使い方： @include('partials.birth_date_selects', ['value' => $me->birth_date, 'required' => true])
    value    … 保存済みの値（Carbon でも 'Y-m-d' の文字列でも可・未入力なら null）
    required … 必ず選んでほしいとき true（省略時 false）。初回の初期設定だけ true。
    idPrefix … JavaScript から読み書きする画面用。'pfBirth' を渡すと id が pfBirthY/pfBirthM/pfBirthD になる

  送られる名前は birth_y / birth_m / birth_d。
  これを App\Http\Middleware\NormalizeBirthDate が birth_date に組み立て直す。決まりの正本＝App\Support\BirthDate。
--}}
@php
    $bdParts = \App\Support\BirthDate::parts($value ?? null);
    // 入力し直しのとき（エラーで戻ってきたとき）は、選び直さなくて済むように送った値を優先する。
    $bdY = (string) old('birth_y', $bdParts['y']);
    $bdM = (string) old('birth_m', $bdParts['m']);
    $bdD = (string) old('birth_d', $bdParts['d']);
    $bdReq = $required ?? false;
    $bdId = $idPrefix ?? '';
@endphp
<span class="birth-date-field" style="display:block;">
  {{-- ⚠ 注意書きは薄い文字にしない。違う日付だと飛行機・宿の手配ができない。 --}}
  <span class="birth-date-note" style="display:block; margin:0 0 8px; padding:8px 8px; border-radius:8px;
        background:#eef4fd; border:1px solid #bcd3f3; color:#1e4a8a; font-size:13px; line-height:1.6;">
    飛行機・宿泊の手配などで使います。<b>身分証と同じ、正しい生年月日</b>を選んでください（違う日付だと手配ができません）。<br>
    ※ 入社年月日（IKUSAで働き始めた日）ではありません。
  </span>
  <span class="birth-date-selects" style="display:inline-flex; align-items:center; gap:4px; flex-wrap:wrap;">
    <select name="birth_y" @if ($bdId) id="{{ $bdId }}Y" @endif style="width:auto; min-width:150px;" @if ($bdReq) required @endif>
      <option value="">— 年 —</option>
      @foreach (\App\Support\BirthDate::years($bdY) as $y)
        <option value="{{ $y }}" @selected($bdY === (string) $y)>{{ $y }}年（{{ \App\Support\BirthDate::wareki($y) }}）</option>
      @endforeach
    </select>
    <select name="birth_m" @if ($bdId) id="{{ $bdId }}M" @endif style="width:auto; min-width:76px;" @if ($bdReq) required @endif>
      <option value="">— 月 —</option>
      @for ($m = 1; $m <= 12; $m++)
        <option value="{{ $m }}" @selected($bdM === (string) $m)>{{ $m }}月</option>
      @endfor
    </select>
    {{-- ⚠ 入社年月日と違い、日は最初から1日にしない＝生年月日なので必ず選んでもらう。 --}}
    <select name="birth_d" @if ($bdId) id="{{ $bdId }}D" @endif style="width:auto; min-width:76px;" @if ($bdReq) required @endif>
      <option value="">— 日 —</option>
      @for ($d = 1; $d <= 31; $d++)
        <option value="{{ $d }}" @selected($bdD === (string) $d)>{{ $d }}日</option>
      @endfor
    </select>
  </span>
  {{-- 選んだ内容を「○歳」に言い換えて出す＝入社日を選んでしまったとき（「3歳」など）ひと目でおかしいと分かる。
       JavaScript が動かなくても、ここが空になるだけで入力そのものはできる。 --}}
  <span class="birth-date-echo" style="display:block; margin-top:4px; font-size:13px; color:var(--muted);"></span>
</span>
@include('partials.birth_date_script')
