@extends('layouts.app')
@section('title', 'メールをまとめて付けて案内を送る')
@section('h1', 'メールをまとめて付けて、ログイン案内をまとめて送る')
@php $active = 'imports'; @endphp

@push('head')
<style>
  /* 色は画面の色（var(--panel)・var(--ink)・var(--ok-soft) など）を使う＝黒ベースの画面でもそのまま読めるように。 */
  .pb-wrap { max-width: 1100px; }
  .pb-card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; color: var(--ink); }
  .pb-card h2 { font-size: 14px; margin: 0 0 8px; }
  .pb-steps { font-size: 12.5px; color: var(--muted); line-height: 1.7; margin: 0 0 4px; padding-left: 1.1em; }
  .pb-steps b { color: var(--ink); }
  .pb-text { width: 100%; min-height: 160px; font-size: 12px; font-family: monospace; background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 8px; padding: 8px; box-sizing: border-box; }
  .pb-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 12px; }
  .pb-flash { border-radius: 10px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; }
  .pb-flash.ok { background: var(--ok-soft); color: var(--ok-ink, #166534); border: 1px solid var(--ok-line, #bfe6d2); }
  .pb-flash.err { background: var(--danger-soft); color: var(--danger-ink, #b91c1c); border: 1px solid var(--danger-line, #f3c0c0); }
  .pb-flash ul { margin: 6px 0 0; padding-left: 1.2em; }
  .pb-summary { font-size: 13px; margin: 0 2px 10px; }
  .pb-scroll { max-height: 60vh; overflow: auto; border: 1px solid var(--line); border-radius: 8px; }
  table.pb-table { width: 100%; border-collapse: collapse; font-size: 12px; }
  table.pb-table th, table.pb-table td { border: 1px solid var(--line); padding: 4px 7px; text-align: left; vertical-align: top; }
  table.pb-table th { background: var(--surface-2, #f6f1ea); color: var(--muted); position: sticky; top: 0; }
  table.pb-table tr.k-ok td { background: var(--ok-soft); }
  table.pb-table tr.k-info td { background: var(--info-soft, #e3edf7); }
  table.pb-table tr.k-warn td { background: var(--danger-soft); }
  .pb-sub { color: var(--muted); font-size: 11px; }
</style>
@endpush

@section('content')
<div class="pb-wrap">

  @if (session('bulk_error'))
    <div class="pb-flash err">{{ session('bulk_error') }}</div>
  @endif

  {{-- 送った結果。何人に送れたか／送らなかった人と理由。 --}}
  @if (session('bulk_result'))
    <div class="pb-flash ok">
      <b>ログイン案内を {{ session('bulk_result')['sent'] }} 名に送りました。</b>
      @if (count(session('bulk_result')['failed']) > 0)
        <div style="margin-top:6px;"><b>送らなかった方（{{ count(session('bulk_result')['failed']) }}人）</b>：
          <a href="/people-email-bulk/csv">理由をCSVで出す</a></div>
        <ul>
          @foreach (session('bulk_result')['failed'] as $f)
            <li>{{ $f['name'] !== '' ? $f['name'].' さん' : '（名前なし）' }}：{{ $f['reason'] }}</li>
          @endforeach
        </ul>
      @endif
    </div>
  @endif

  <div class="pb-card">
    <h2>使い方</h2>
    <ol class="pb-steps">
      <li>メールアドレスを集めたGoogleフォームの<b>回答シート</b>を開き、<b>見出しの行ごと</b>セルを選んでコピーします（「Colum」「タイムスタンプ」の列が入っていてもかまいません）。</li>
      <li>下の欄に貼り付けて「<b>下見する</b>」。CSVファイルを選んでもかまいません。</li>
      <li>名簿の人に当てはめた結果が出ます。<b>✅ の行だけ</b>最初からチェックが入っています。</li>
      <li>よければ「<b>メールを登録して案内を送る</b>」。チェックした人にメールを登録し、ログイン案内をまとめて送ります。</li>
    </ol>
    <div class="pb-steps" style="padding-left:0;">
      読む列＝<b>お名前／よみがな／メールアドレス／所属</b>。見出しが無いときは「名前・よみ・メール・所属」の順とみなします。<br>
      同じ人が2回回答しているときは、<b>あとの回答</b>を使います。<br>
      ⚠ <b>迷う行は送りません</b>（名簿にいない・同姓同名・名簿の拠点とちがう・すでに別のメールが入っている など）。理由を見て、スタッフ名簿から1人ずつ直してください。
    </div>
  </div>

  <div class="pb-card">
    <h2>① 貼り付け（またはCSV）</h2>
    <form method="POST" action="/people-email-bulk/preview" enctype="multipart/form-data">
      @csrf
      <textarea name="pasted" class="pb-text" placeholder="ここに回答シートを見出しの行ごと貼り付け">{{ $pasted }}</textarea>
      <div class="pb-actions">
        <label style="font-size:12.5px;">CSVファイル（任意）：<input type="file" name="csv" accept=".csv,text/csv,text/plain"></label>
        <button type="submit" class="btn primary">下見する</button>
      </div>
    </form>
  </div>

  @if ($rows)
    <div class="pb-card">
      <h2>② 下見（まだ何も保存していません）</h2>
      <p class="pb-summary">
        全{{ count($rows) }}行：
        ✅ 送れる {{ $counts['ok'] ?? 0 }} ／
        ℹ 送り直しできる {{ $counts['info'] ?? 0 }} ／
        ⚠ 送らない {{ $counts['warn'] ?? 0 }}
      </p>
      {{-- 送らない人を名前と理由で先に並べる（表の中から探さなくてよいように・2026-12-10 小沼さん要望）。 --}}
      @if (! empty($notSent))
        <div class="pb-flash err">
          <b>送らない方（{{ count($notSent) }}人）</b>：
          <a href="/people-email-bulk/csv">理由をCSVで出す</a>
          <ul>
            @foreach ($notSent as $f)
              <li>{{ $f['name'] !== '' ? $f['name'].' さん' : '（名前なし）' }}：{{ $f['reason'] }}</li>
            @endforeach
          </ul>
        </div>
      @endif
      <form method="POST" action="/people-email-bulk">
        @csrf
        <div class="pb-scroll">
          <table class="pb-table">
            <thead>
              <tr>
                <th>送る</th><th>判定</th><th>フォームの名前</th><th>よみ</th><th>メール</th><th>所属</th><th>名簿の人</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rows as $i => $row)
                <tr class="k-{{ \App\Support\PeopleEmailBulk::STATUSES[$row['status']]['kind'] }}">
                  <td style="text-align:center;">
                    {{-- ✅＝最初からチェック／ℹ＝選べるがチェックなし／⚠＝選べない。送るときはサーバーでもう一度判定する。 --}}
                    <input type="checkbox" name="pick[]" value="{{ $i }}"
                      @if ($row['status'] === 'ok') checked @endif
                      @if (! in_array($row['status'], ['ok', 'resend'], true)) disabled @endif>
                    <input type="hidden" name="rows[{{ $i }}][person_id]" value="{{ $row['person']?->id }}">
                    <input type="hidden" name="rows[{{ $i }}][name]" value="{{ $row['name'] }}">
                    <input type="hidden" name="rows[{{ $i }}][kana]" value="{{ $row['kana'] }}">
                    <input type="hidden" name="rows[{{ $i }}][email]" value="{{ $row['email'] }}">
                    <input type="hidden" name="rows[{{ $i }}][office]" value="{{ $row['office'] }}">
                  </td>
                  <td>
                    {{ \App\Support\PeopleEmailBulk::STATUSES[$row['status']]['label'] }}
                    @if ($row['merged'] > 0)
                      <div class="pb-sub">同じ人の回答が{{ $row['merged'] + 1 }}件 → いちばん後の回答を使います</div>
                    @endif
                  </td>
                  <td>{{ $row['name'] }}<div class="pb-sub">{{ $row['line'] }}行目</div></td>
                  <td>{{ $row['kana'] }}</td>
                  <td>{{ $row['email'] }}</td>
                  <td>{{ $row['office'] }}</td>
                  <td>
                    @if ($row['person'])
                      {{ $row['person']->name }}（{{ $row['person']->id }}）
                      <div class="pb-sub">{{ $row['person']->office ?: '拠点なし' }}・{{ $row['person']->name_kana ?: 'よみなし' }}</div>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="pb-actions">
          <button type="submit" class="btn primary" onclick="return confirm('チェックした人にメールを登録して、ログイン案内を送ります。よろしいですか？');">メールを登録して案内を送る</button>
          <span class="pb-sub">送るときにもう一度名簿と照らし合わせます（下見のあとに変わっていたら送りません）。</span>
        </div>
      </form>
    </div>
  @endif
</div>
@endsection
