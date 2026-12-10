@extends('layouts.app')
@section('title', 'CSV一括取込')
@section('h1', 'CSV一括取込')
@php $active = 'imports'; @endphp

@push('head')
<style>
  .im-wrap { max-width: 820px; }
  .im-lead { font-size: 13px; color: #6b5c49; line-height: 1.7; margin: 0 0 16px; }
  .im-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
  .im-card { display: flex; flex-direction: column; background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 18px; }
  .im-card .im-icon { font-size: 26px; margin-bottom: 8px; }
  .im-card h2 { font-size: 15px; margin: 0 0 6px; color: var(--ink); }
  .im-card p { font-size: 12.5px; color: #6b5c49; line-height: 1.7; margin: 0 0 14px; flex: 1; }
  .im-card .btn { align-self: flex-start; }

  /* 黒ベース（2026-09-09）。説明文が茶色のままだと黒地で読めないので薄いグレーにする。 */
  html[data-theme="dark"] .im-lead,
  html[data-theme="dark"] .im-card p { color: var(--muted); }
</style>
@endpush

@section('content')
<div class="im-wrap">
  <p class="im-lead">
    CSV（Excelで開ける表ファイル）を使って、まとめて登録できます。<br>
    どれも同じ操作です：テンプレートをダウンロード → Excelで記入 → 読み込み → プレビューで確認 → OK行だけ登録。
  </p>

  <div class="im-grid">
    <div class="im-card">
      <div class="im-icon">🧑‍🤝‍🧑</div>
      <h2>名簿（社員・スタッフ）</h2>
      <p>社員・スタッフをまとめて名簿に登録します。種別／氏名／メール／事務所／所属／入社日など。</p>
      <a class="btn primary" href="/person-import">開く</a>
      <a href="/people-email-bulk" style="font-size:12px; margin-top:6px;">名簿にいる人にメールをまとめて付けて案内を送る</a>
    </div>

    <div class="im-card">
      <div class="im-icon">🎪</div>
      <h2>コンテンツ</h2>
      <p>催し物の種類（水合戦・謎解きなど）をまとめて登録します。分類・体力系・紙が必要かなど。</p>
      <a class="btn primary" href="/content-import">開く</a>
    </div>

    <div class="im-card">
      <div class="im-icon">📋</div>
      <h2>案件</h2>
      <p>イベント案件をまとめて登録します。案件名・日付・拠点・実施形態など。</p>
      <a class="btn primary" href="/project-import">開く</a>
    </div>

    {{-- アサイン表の受信箱（2026-09-10 baba要望）。毎朝ひとりでに届いたぶんを見る入口。
         ⚠ 左メニューは増やさない（近いものは1つの画面にまとめる方針・2026-09-10 baba）。 --}}
    <div class="im-card">
      <div class="im-icon">📥</div>
      <h2>アサイン表の受信箱（毎朝届く）</h2>
      <p><b>毎朝ひとりでに届いた</b>アサイン表を月ごとに並べます。<b>まだ反映していない月・反映後にシートが変わった月</b>に印が付くので、<b>変わったところだけ</b>確かめて取り込めます。届いただけではECSは変わりません。</p>
      <a class="btn primary" href="/sheet-inbox">開く</a>
    </div>

    <div class="im-card">
      <div class="im-icon">🗂</div>
      <h2>アサイン表の取込（アサイン込み）</h2>
      <p><b>アサイン表をそのまま</b>、アサインごと登録します。<b>月ごとのシート・1行1案件のシート、どちらでもそのまま</b>入ります。<b>終わった案件</b>（確定・公開済み／アサインは確定）と<b>これからの案件</b>（調整中・未公開・募集する／アサインは仮）を選べます。</p>
      <a class="btn primary" href="/past-import">開く</a>
    </div>

    {{-- エントリーの点検（2026-10-02 baba）。取込で案件の番号がずれた件のあと片づけ。見るだけ。 --}}
    <div class="im-card">
      <div class="im-icon">🔍</div>
      <h2>エントリーの点検（見るだけ）</h2>
      <p>取込で案件の中身が書き換わったせいで、スタッフのエントリーが<b>押したときとは別の案件</b>を指していないかを探します。ここに出た人だけ本人に確かめれば足ります。データは変えません。</p>
      <a class="btn primary" href="/entry-check">開く</a>
    </div>

    {{-- エントリーの付け替え（2026-11-09 小沼さん）。点検で見つけた人を、押したときの案件へ戻す。 --}}
    <div class="im-card">
      <div class="im-icon">↪</div>
      <h2>エントリーの付け替え</h2>
      <p>取込で案件の中身が入れ替わったとき、スタッフのエントリーを<b>押したときに選んだ案件</b>へ移します。動くのはエントリーだけで、アサインは動きません。</p>
      <a class="btn primary" href="/entry-move">開く</a>
    </div>

    {{-- 出勤可能日の取込（2026-08-31 baba要望）。月別シートを待たずにまとめて入れる。 --}}
    <div class="im-card">
      <div class="im-icon">📅</div>
      <h2>社員の出勤可能日の取込</h2>
      <p><b>月別の出勤可能日シート</b>（〇×が並んだ表）を、そのまま流し込みます。本人が入れてくれるのを待たずに登録できます。<b>本人がすでに入れた日は残します。</b></p>
      <a class="btn primary" href="/availability-import">開く</a>
    </div>

    {{-- 必要アサイン人数の取込（2026-09-07 baba要望）。それまでコマンドしか入口が無かった。 --}}
    <div class="im-card">
      <div class="im-icon">🧮</div>
      <h2>必要アサイン人数</h2>
      <p><b>「必要アサイン人数リスト」</b>を、そのまま流し込みます。コンテンツごと・規模ごと（小型／中型／大型）に、どのポジションが何人必要かが入り、<b>アサイン画面のポジション枠</b>に出てきます。<b>CSVに無いコンテンツは変わりません。</b></p>
      <a class="btn primary" href="/role-requirement-import">開く</a>
    </div>
  </div>

  <p class="im-lead" style="margin-top:18px;">
    ※ 拠点（事務所）はそう頻繁に増えないため、CSVではなく<a href="/settings" style="color:#a08a73; text-decoration:underline;">共通設定</a>のマスタ管理から手入力で追加・並び替えができます。
  </p>
</div>
@endsection
