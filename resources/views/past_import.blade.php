@extends('layouts.app')
@section('title', 'アサイン表の取込')
@section('h1', 'アサイン表の取込（アサイン込み）')
@php($active = 'past_import')

@push('head')
<style>
  .pj-wrap { max-width: 1040px; }
  .pj-card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; }
  .pj-card h2 { font-size: 14px; margin: 0 0 8px; }
  .pj-lead { font-size: 12.5px; color: #6b5c49; line-height: 1.8; }
  .pj-lead b { color: var(--ink); }
  .pj-flash { border-radius: 10px; padding: 12px 14px; font-size: 13px; margin-bottom: 14px; line-height: 1.8; }
  .pj-flash.ok { background: var(--ok-soft, #eef6f0); color: #166534; border: 1px solid #bfe6d2; }
  .pj-flash.err { background: #fdecec; color: #b91c1c; border: 1px solid #f3c0c0; }
  .pj-flash.warn { background: #fdf3e2; color: #8a5a10; border: 1px solid #ecd9b6; }
  .pj-drop { border: 2px dashed var(--line); border-radius: 10px; padding: 22px; text-align: center; color: #8a7a66; background: #fff; transition: .15s; }
  .pj-drop.drag { border-color: #4f8a63; background: #eef6f0; color: #2e7d4f; }
  .pj-file { font-size: 13px; color: #2e7d4f; font-weight: 700; margin-top: 10px; }
  /* 入れ方の切り替え（ファイルを選ぶ／貼り付ける）。2026-08-27 baba要望 */
  .pj-tabs { display: flex; gap: 6px; margin-bottom: 10px; }
  .pj-tab {
    border: 1px solid var(--line); background: #fff; color: #8a7a66;
    border-radius: 8px 8px 0 0; padding: 7px 14px; font-size: 13px; cursor: pointer; font-family: inherit;
  }
  .pj-tab.on { background: #f6f1ea; color: var(--ink); font-weight: 700; border-bottom-color: #f6f1ea; }
  #pjPaste {
    width: 100%; box-sizing: border-box; min-height: 150px; margin-top: 8px;
    border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px;
    font-family: ui-monospace, Consolas, monospace; font-size: 12px; line-height: 1.6;
  }
  .pj-period { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 13px; }
  .pj-period input[type="month"] {
    border: 1px solid var(--line); border-radius: 6px; padding: 5px 8px; font-family: inherit; font-size: 13px;
  }
  .pj-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: 12px; }
  .pj-names { margin: 8px 0 0; padding-left: 1.2em; font-size: 12.5px; }
  .pj-names li { margin: 2px 0; }
  /* 名簿に無かった人を、その場で名簿に足せるようにする（2026-08-27 baba要望） */
  #pjMissing li { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 5px 0; }
  .pj-miss-name {
    border: 1px solid #d7cec2; border-radius: 5px; padding: 3px 6px;
    font-size: 12.5px; font-family: inherit; min-width: 190px; background: #fff;
  }
  .pj-miss-add { font-size: 12px; padding: 4px 10px; }
  .pj-miss-msg { font-size: 12px; }
  .pj-miss-msg.ok { color: #166534; font-weight: 700; }
  .pj-miss-msg.ng { color: #b91c1c; }
  .pj-miss-foot { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 10px; }
  .pj-miss-foot select {
    border: 1px solid var(--line); border-radius: 6px; padding: 4px 8px; font-family: inherit; font-size: 12.5px;
  }
  .pj-summary { font-size: 13px; margin: 10px 2px; }
  .pj-summary .ok { color: #2e9e6b; font-weight: 700; }
  .pj-summary .ng { color: #d9534f; font-weight: 700; }
  .pj-scroll { max-height: 72vh; overflow: auto; border: 1px solid var(--line); border-radius: 8px; }
  table.pj-table { width: 100%; border-collapse: collapse; font-size: 12px; }
  table.pj-table th, table.pj-table td { border: 1px solid var(--line); padding: 4px 7px; text-align: left; white-space: nowrap; }
  table.pj-table th { background: #f6f1ea; position: sticky; top: 0; }
  table.pj-table tr.row-ng td { background: #fdecec; }
  table.pj-table tr.row-ok td { background: #f2faf5; }
  .pj-reason { color: #b91c1c; font-size: 11px; white-space: normal; }
  .pj-miss { color: #8a5a10; font-size: 11px; white-space: normal; }
  /* 表の中でそのまま直せるようにする（2026-08-25 baba要望）。 */
  table.pj-table input[type="text"], table.pj-table input[type="date"] {
    width: 100%; box-sizing: border-box; border: 1px solid #d7cec2; border-radius: 5px;
    padding: 3px 5px; font-size: 12px; background: #fff; font-family: inherit;
  }
  table.pj-table input.edited { border-color: #4f8a63; background: #f2faf5; font-weight: 700; }
  /* 運営人数が空＝入れてほしい欄（2026-08-28 baba要望：勝手に埋めずに聞く）。 */
  table.pj-table input.pj-need { border-color: #e0b84a; background: #fffaf0; }
  table.pj-table input.pj-need::placeholder { color: #b08a2a; }
  table.pj-table tr.row-skip td { background: #f1efec; color: #9a8f80; }
  table.pj-table tr.row-skip input { opacity: .55; }
  .pj-col-date { width: 140px; } .pj-col-name { width: 220px; }
  .pj-col-client { width: 180px; } .pj-col-count { width: 78px; }
  /* すでに入っている案件との重なり（2026-09-01 baba要望）。
     ⚠ 集合時間や運営人数を直して取り込み直すと、同じ案件が増えていた。
       「似ている」ときは黙って決めず、人に選んでもらう。 */
  .pj-col-dup { width: 230px; }
  .pj-dup-same { font-size: 11.5px; font-weight: 700; color: #2c6ca0; background: #e3edf7;
                 border-radius: 5px; padding: 1px 7px; white-space: nowrap; }
  .pj-dup-new  { font-size: 11.5px; color: #9a8f80; }
  .pj-dup-ask  { background: #fdf3e2; border: 1px solid #ecd9b6; border-radius: 6px; padding: 5px 6px; }
  .pj-dup-note { font-size: 11px; line-height: 1.5; color: #8a5a10; margin-bottom: 4px; }
  .pj-dup-ask select { width: 100%; font-size: 11.5px; padding: 3px 4px; font-family: inherit; }
  /* ECSとどう違うか（2026-09-10）。変化なしは目立たせない＝変わったものだけ目に入るように。 */
  .pj-diff-new    { font-size: 11.5px; font-weight: 700; color: #2c6ca0; }
  .pj-diff-same   { font-size: 11.5px; color: #9a8f80; }
  .pj-diff-changed { font-size: 11.5px; font-weight: 700; color: #8a5a10;
    background: #fdf3e2; border: 1px solid #ecd9b6; border-radius: 6px; padding: 5px 6px; }
  .pj-diff-list { margin: 4px 0 0; padding-left: 16px; font-weight: 400; line-height: 1.6; }
  .pj-diff-list li { margin: 0; }

  /* =========================================================================
     黒ベース（ダークモード）用の色の上書き。
     白い入力欄・淡い色の帯のままだと黒地で読めないので、
     共通の変数（--panel / --ink / --muted / --line）と暗い面に読み替える。
     緑＝取り込める／赤＝取り込めない／黄＝入れてほしい、という意味の色は変えない。
     ========================================================================= */
  html[data-theme="dark"] .pj-lead { color: var(--muted); }
  html[data-theme="dark"] .pj-flash.ok { color: var(--ok-ink); border-color: var(--ok-line); }
  html[data-theme="dark"] .pj-flash.err { background: var(--danger-soft); color: var(--danger-ink); border-color: var(--danger-line); }
  html[data-theme="dark"] .pj-flash.warn { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }

  /* ファイルの置き場・入れ方タブ・貼り付け欄 */
  html[data-theme="dark"] .pj-drop { background: var(--surface-2); color: var(--muted); }
  html[data-theme="dark"] .pj-drop.drag { background: var(--ok-soft); color: var(--ok-ink); border-color: var(--ok-line); }
  html[data-theme="dark"] .pj-file { color: var(--ok-ink); }
  html[data-theme="dark"] .pj-tab { background: var(--surface-3); color: var(--muted); }
  html[data-theme="dark"] .pj-tab.on { background: var(--panel); color: var(--ink); border-bottom-color: var(--panel); }
  html[data-theme="dark"] #pjPaste,
  html[data-theme="dark"] .pj-period input[type="month"],
  html[data-theme="dark"] .pj-miss-foot select,
  html[data-theme="dark"] .pj-dup-ask select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }

  /* 名簿に無かった人をその場で足す欄 */
  html[data-theme="dark"] .pj-miss-name { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  html[data-theme="dark"] .pj-miss-msg.ok { color: var(--ok-ink); }
  html[data-theme="dark"] .pj-miss-msg.ng { color: var(--danger-ink); }
  html[data-theme="dark"] .pj-summary .ok { color: var(--ok-ink); }
  html[data-theme="dark"] .pj-summary .ng { color: var(--danger-ink); }

  /* 取り込み内容の確認表 */
  html[data-theme="dark"] table.pj-table th { background: var(--surface-2); }
  html[data-theme="dark"] table.pj-table tr.row-ng td { background: var(--danger-soft); }
  html[data-theme="dark"] table.pj-table tr.row-ok td { background: var(--ok-soft); }
  html[data-theme="dark"] .pj-reason { color: var(--danger-ink); }
  html[data-theme="dark"] .pj-miss { color: var(--warn-ink); }
  html[data-theme="dark"] table.pj-table input[type="text"],
  html[data-theme="dark"] table.pj-table input[type="date"] { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  html[data-theme="dark"] table.pj-table input.edited { background: var(--ok-soft); border-color: var(--ok-line); }
  html[data-theme="dark"] table.pj-table input.pj-need { background: var(--warn-soft); border-color: var(--warn-line); }
  html[data-theme="dark"] table.pj-table input.pj-need::placeholder { color: #d9a94a; }
  html[data-theme="dark"] table.pj-table tr.row-skip td { background: var(--surface-2); color: var(--muted-dim); }

  /* すでに入っている案件との重なり */
  html[data-theme="dark"] .pj-dup-same { background: var(--info-soft); color: var(--info-ink); }
  html[data-theme="dark"] .pj-dup-new { color: var(--muted); }
  html[data-theme="dark"] .pj-dup-ask { background: var(--warn-soft); border-color: var(--warn-line); }
  html[data-theme="dark"] .pj-dup-note { color: var(--warn-ink); }
  html[data-theme="dark"] .pj-diff-new { color: var(--info-ink); }
  html[data-theme="dark"] .pj-diff-same { color: var(--muted); }
  html[data-theme="dark"] .pj-diff-changed { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }
</style>
@endpush

@section('content')
<div class="pj-wrap">

  @if (session('status'))
    <div class="pj-flash ok">{{ session('status') }}</div>
  @endif
  @if (session('import_error'))
    <div class="pj-flash err">{{ session('import_error') }}</div>
  @endif

  {{-- 名簿に無かった人・同姓同名で決められなかった人は、必ず一覧で知らせる
       （その人のアサインだけ入っていない＝黙って落とすと気づけないため）。 --}}
  @if (session('past_missing') && count(session('past_missing')))
    <div class="pj-flash warn">
      <b>⚠ 次の方は名簿に見つからなかったので、アサインを入れていません。</b><br>
      名簿に登録してから、<b>同じアサイン表をもう一度取り込む</b>と入ります（案件は上書きされ、二重にはなりません）。
      辞められた方の場合は、名簿に登録して「退職にする」を押しておくと履歴として残せます。
      {{-- その場で名簿に足せるようにする（2026-08-27 baba要望）。
           入口は臨時スタッフと同じ POST /people/spot ＝作り方を2つ持たない。
           ⚠ 名前の「★」「☆」は外した状態で出している（PersonLookup::displayName）。 --}}
      <ul class="pj-names" id="pjMissing">
        @foreach (session('past_missing') as $n)
          <li>
            <input type="text" class="pj-miss-name" value="{{ $n }}" data-orig="{{ $n }}">
            <button type="button" class="btn pj-miss-add" onclick="pjAddMissing(this)">＋ この名前で名簿に追加</button>
            <span class="pj-miss-msg"></span>
          </li>
        @endforeach
      </ul>
      <div class="pj-miss-foot">
        <label for="pjMissOffice"><b>どの拠点の人として追加しますか</b></label>
        <select id="pjMissOffice">
          @foreach ($offices as $o)
            <option value="{{ $o }}" @selected($o === $myOffice)>{{ $o }}</option>
          @endforeach
        </select>
        <span class="muted" style="font-size:11.5px;">
          ※ <b>ログイン無し・「臨時」の印つき</b>で名簿に入ります（メールアドレスは要りません）。
          あとから名簿でアカウントを発行できます。
        </span>
      </div>
    </div>
  @endif
  @if (session('past_ambiguous') && count(session('past_ambiguous')))
    <div class="pj-flash warn">
      <b>⚠ 次の方は名簿に同じ氏名が2人以上いるため、どちらか決められませんでした。</b><br>
      人の取り違えを防ぐため、あえて入れていません。名簿でどちらかの氏名を直すか、ご相談ください。
      <ul class="pj-names">
        @foreach (session('past_ambiguous') as $n)
          <li>{{ $n }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  {{-- コンテンツ台帳に無かった名前。過去の取込では台帳に足さないので、必ず一覧で知らせる
       （2026-09-16 baba決定。昔の表記ゆれで台帳が使いものにならなくなるのを防ぐため）。 --}}
  @if (session('past_new_contents') && count(session('past_new_contents')))
    <div class="pj-flash warn">
      <b>ℹ 次のコンテンツ名は、コンテンツ台帳にありませんでした。</b><br>
      案件は<b>入っています</b>。ただし台帳には<b>足していません</b>ので、
      その案件のコンテンツは<b>「単発」</b>あつかいになり、<b>コンテンツ別の集計には入りません</b>。<br>
      台帳に入れたいものがあれば <a href="/masters">マスタ管理 → コンテンツ</a> で足してから、
      <b>同じアサイン表をもう一度取り込む</b>とつながります（案件は上書きされ、二重にはなりません）。<br>
      <span class="muted" style="font-size:11.5px;">
        ※ 2026-09-29 から、<b>取込ではコンテンツ台帳を増やしません</b>（終わった案件もこれからの案件も）。<br>
        ※ 1つの欄に「謎パ・格付けバトル」のように<b>複数</b>書いてあれば、区切って1つずつ台帳につなぎます。
        全角と半角・空白の違いは同じ名前として扱います。略称など<b>名前そのものが違う</b>ものはつながりません（台帳側の名前に合わせて直すのが確実です）。
      </span>
      <ul class="pj-names">
        @foreach (session('past_new_contents') as $n)
          <li>{{ $n }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="pj-card">
    <h2>この画面は何をするもの？</h2>
    <p class="pj-lead">
      <b>アサイン表を、アサインごとまとめて登録する画面です。</b>終わった案件（過去の実績）でも、これからの案件でも入れられます。
      入れ方は2通り＝アサイン表のシートを <b>CSVで保存してアップロード</b>するか、
      <b>スプレッドシートでコピーして貼り付ける</b>かです（<b>何件ぶんでもOK</b>）。
      <b>列を並べ替える必要はありません。</b>Excelでそのまま保存した（Shift_JISの）CSVでも読めます。
    </p>
    <ul class="pj-lead" style="padding-left:1.2em;">
      <li><b>アサイン表の2つの形、どちらでも入ります（自動で見分けます）。</b>
        <ul style="padding-left:1.2em;">
          <li><b>1行に1案件のシート</b>（例：<code>202601_list</code>）… D・MC・OP・スタッフの列から人を読みます。</li>
          <li><b>月ごとのシート</b>（例：<code>202701</code>）… 1案件が横1ブロックに並んでいる、いつものアサイン表です。
            名前の横のポジション（D／MC／OP／FC など）をそのまま読みます。<br>
            <span class="muted">※ このシートは日程に年が書かれていないため、<b>ファイル名の「202701」から年を読みます</b>。
              スプレッドシートの「ファイル → ダウンロード → カンマ区切り形式」で落としたファイル名のままお使いください。</span></li>
        </ul>
      </li>
      <li><b>アサイン表に名前のある人は、アサインも一緒に入ります。</b>
        （ふつうの案件取込は、その時点でDが決まっていないので取り込みません）</li>
      <li><b>「終わった案件」と「これからの案件」を選べます。</b>入り方が正反対になるためです。
        <ul style="padding-left:1.2em;">
          <li><b>終わった案件（過去の実績）</b>… 案件は<b>「確定」・スタッフに公開済み・募集しない</b>、
            アサインは<b>「確定」</b>。＝本人が自分の過去の実績として見られます。</li>
          <li><b>これからの案件</b>… 案件は<b>「調整中」・未公開・募集する</b>、アサインは<b>「仮」</b>。
            ＝まだ入れ替えられます。<b>未公開なのでスタッフにはまだ見えません。</b>
            人数を整えてから<span class="menu">スタッフ公開ボード</span>で「公開する」を押すと出ます。</li>
        </ul>
      </li>
      <li><b>取り込む前に、この画面の表で直せます。</b>日程・コンテンツ・顧客名・運営人数はその場で書き換えられ、
        <b>「この件は取り込まない」</b>に印を付けた案件は飛ばせます。
        <span class="muted">＝CSVを作り直してアップロードし直す必要はありません（元のCSVは変わりません）。</span></li>
      <li><b>運営人数がシートに書かれていない案件は、空のまま（黄色い枠）で出します。</b>
        この画面では<b>勝手に埋めません</b>（メンバー欄に並んでいる人数は<b>目安として薄字</b>で出します）。
        空のまま取り込むと、<b>参加人数とコンテンツから「仮」の人数を入れます</b>（2026-09-09 変更。案件のCSV取込と同じやり方）。
        <span class="muted">⚠ 入るのは「仮」です＝案件一覧に「仮」と出るので、決まったら本当の人数に直してください。
        どの案件に何名を入れたかは、取り込んだあとのメッセージに出します。<br>
        ⚠ 「並んでいる人数」では埋めません（2026-08-28）。それは実際に入った人の数で、必要人数ではないためです。<br>
        ⚠ 0のままにしないのは、運営人数が0だと「必要◯名／あと◯名」がぜんぶ0になり、
        <b>足りているように見えて</b>自動アサインの対象からも外れるためです。</span></li>
      <li><b>同じ案件は上書き</b>します。同じかどうかは<b>「日程・コンテンツ・顧客名・集合時間」が全部同じか</b>で見ます。
        1つでも違えば別案件として新しく作ります（同じ日・同じコンテンツでも顧客が違えば別案件）。<br>
        <span class="muted">＝失敗しても、直してもう一度入れれば大丈夫です（案件が二重に増えません）。</span></li>
    </ul>
    <p class="pj-lead">
      <b>人の書き方</b>：氏名で照合します。<b>氏名の空白の有無は気にしなくて大丈夫</b>です。
      1行1案件のシートでは、複数いるときは<b>カンマ区切り</b>（例：<code>田中 健一, 鈴木彩</code>）。「スタッフ」列の人は<b>FC（巡回ファシリ）</b>として入ります。<br>
      <b>名簿に無い人・同姓同名の人は、取り違えを防ぐため入れません</b>（誰が入らなかったかは画面に出ます）。<br>
      <b>日程</b>は、1行1案件のシートでは<b>年から</b>入れてください（<code>2026/1/20</code>・<code>2026-01-20</code>・Excelの日付セルどれでもOK）。
      月ごとのシートは「<code>9月1日(火)</code>」のままでOKです（年はファイル名から補います）。<br>
      ECSに対応する項目が無い列（拘束・顧客担当名・シート期日 など）は無視し、取り込み後に「取り込まなかった列」として表示します。
    </p>
  </div>

  <div class="pj-card">
    <h2>① アサイン表を読み込む（ファイル または 貼り付け）</h2>
    {{-- 実登録はこのフォームでCSVファイルそのものをPOSTし、サーバーが読み直して登録する。 --}}
    <form id="pjForm" method="POST" action="/past-import" enctype="multipart/form-data">
      @csrf
      {{-- 表で直した内容（JSON）。CSVそのものはサーバーが読み直し、ここは「上書きする値」だけを送る
           ＝読み取りの決まりを画面側に増やさないため（2026-08-25）。 --}}
      <input type="hidden" name="edits" id="pjEdits" value="">
      {{-- ECSが正の日は「空欄だけ埋める」（2026-12-21 小沼さん）。人がこの画面で押した取込だけ送る＝毎朝の自動取込は送らない。
           下見（JSの送信）にも同じ印を付ける＝下見と取込を同じ判定にする。 --}}
      <input type="hidden" name="fill_blanks" id="pjFillBlanks" value="1">
      {{-- 受信箱の番号（毎朝スプレッドシートから届いたもの）。ふだんの取込では空。
           ⚠ 下のJSは「そのまま出す」区画の中なので、画面の書き方（Blade）が展開されない。
              だから値をここに入れてJSから読む。⚠ このコメントに命令名を書かないこと（画面が500になる）。 --}}
      <input type="hidden" name="sync" id="pjSyncId" value="{{ $sync->id ?? '' }}">
      @if ($sync)
        <div class="pj-flash ok" style="margin-bottom:12px;">
          <b>📥 受信箱から読み込みました。</b>
          {{ $sync->period }} ぶん（{{ $sync->office }}）／読めた案件 {{ $sync->case_count }} 件
          @if ($sync->book)<br><span class="muted" style="font-size:11.5px;">{{ $sync->book }}（タブ {{ $sync->tab }}）</span>@endif
          @if ($sync->received_at)<br><span class="muted" style="font-size:11.5px;">最後に届いたのは {{ $sync->received_at->format('n月j日 H:i') }}
            @if ($sync->applied_at)／最後に反映したのは {{ $sync->applied_at->format('n月j日 H:i') }}@else／<b>まだ一度も反映していません</b>@endif</span>@endif
        </div>
      @endif
      {{-- ⚠ どの拠点の案件として入れるか。他拠点のアサイン表を代わりに取り込むことがあるため、
           取り込んだ人の拠点で決め打ちにしない（2026-08-25 baba）。 --}}
      {{-- ⚠ この表は終わった案件か、これからの案件か。入り方（状態・公開・募集・アサイン）が
           正反対になるので必ず選ぶ。既定は今までどおり「終わった案件」（2026-08-26 baba）。 --}}
      <div style="margin-bottom:12px;">
        <div style="font-size:13px; margin-bottom:6px;"><b>この表は？</b></div>
        <label style="display:block; margin-bottom:4px; font-size:13.5px;">
          {{-- ⚠ 受信箱から開いたときは、そのシートの月で既定を決める（2026-09-16 baba要望）。
               先月以前＝実績なので「終わった案件」。今月以降＝これからの案件。
               2023年からの過去のアサイン表も受信箱に届くようになったため。 --}}
          <input type="radio" name="mode" value="{{ $modePast }}" @checked(! $sync || ($syncIsPast ?? false)) onchange="pjModeChanged()">
          <b>終わった案件（過去の実績）</b>
          <span class="muted" style="font-size:11.5px;">… 案件＝確定・公開済み・募集しない／アサイン＝確定</span>
        </label>
        <label style="display:block; font-size:13.5px;">
          <input type="radio" name="mode" id="pjModeFuture" value="{{ $modeFuture }}" @checked($sync && ! ($syncIsPast ?? false)) onchange="pjModeChanged()">
          <b>これからの案件</b>
          <span class="muted" style="font-size:11.5px;">… 案件＝調整中・<b>未公開</b>・募集する／アサイン＝<b>仮</b></span>
        </label>
        <div class="muted" id="pjModeNote" style="font-size:11.5px; margin-top:6px;"></div>
      </div>
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
        <label for="pjOffice" style="font-size:13px;"><b>どの拠点の案件として入れますか</b></label>
        <select name="office" id="pjOffice" onchange="pjOfficeChanged()"
                style="padding:8px 10px; border:1px solid #d1d5db; border-radius:8px; font-size:14px;">
          @foreach ($offices as $o)
            <option value="{{ $o }}" @selected($o === $myOffice)>{{ $o }}</option>
          @endforeach
        </select>
        <span class="muted" style="font-size:11.5px;">
          ※ 東北のアサイン表を東京の方が取り込むときは、ここを<b>東北</b>にしてください。
          ここが違うと、その拠点の案件一覧に出てきません。
        </span>
      </div>
      {{-- 巻き取り・ヘルプの相手の拠点（2026-08-28 baba要望）。
           ⚠ シートには「巻き取り」「ヘルプ」としか書かれておらず、**どの拠点からかが書かれていない**。
              勘で決めると拠点別の集計が狂うので、ここで選んでもらう。
              選ばなければ、これまでどおり備考に文字を残すだけ。 --}}
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
        <label for="pjShareOffice" style="font-size:13px;"><b>「巻き取り・ヘルプ」の相手の拠点</b></label>
        <select name="share_office" id="pjShareOffice"
                style="padding:8px 10px; border:1px solid #d1d5db; border-radius:8px; font-size:14px;">
          <option value="">（記録しない）</option>
          @foreach ($offices as $o)
            <option value="{{ $o }}">{{ $o }}</option>
          @endforeach
        </select>
        <span class="muted" style="font-size:11.5px;">
          ※ シートの日程の上に<b>「巻き取り」「ヘルプ」</b>と書かれた案件に、<b>どの拠点との関わりか</b>を記録します。<br>
          ※ シートには「どこから」が書かれていないので、ここで選んでください。<b>選ばなければ備考に文字が残るだけ</b>です（今までどおり）。
        </span>
      </div>
      {{-- 入れ方は2通り（2026-08-27 baba要望）。読み取りから先は同じ道を通る。 --}}
      <div class="pj-tabs">
        <button type="button" class="pj-tab on" id="pjTabFile" onclick="pjSetSource('file')">📄 ファイルを選ぶ</button>
        <button type="button" class="pj-tab" id="pjTabPaste" onclick="pjSetSource('paste')">📋 スプレッドシートから貼り付ける</button>
      </div>

      <div id="pjSrcFile">
        <div class="pj-drop" id="pjDrop">
          ここにCSVをドラッグ＆ドロップ、または<br>
          <input type="file" name="csv" id="pjFile" accept=".csv,text/csv" style="margin-top:8px;">
          <div class="pj-file" id="pjFileName"></div>
        </div>
      </div>

      <div id="pjSrcPaste" style="display:none;">
        <p class="pj-lead" style="margin:0 0 8px;">
          スプレッドシートで<b>案件のかたまり（縦1列ぶん）を選んでコピー</b>し、下に貼り付けてください
          （<b>何件ぶんでもOK</b>）。ファイルに落とさなくても取り込めます。
        </p>
        <div class="pj-period">
          <label for="pjPeriod"><b>何年何月ぶんか</b></label>
          <input type="month" name="period" id="pjPeriod" value="{{ now()->format('Y-m') }}">
          <span class="muted" style="font-size:11.5px;">
            ※ アサイン表の日程には<b>年が書かれていない</b>ので、ここで決めます（ファイルのときは名前から読んでいます）。
          </span>
        </div>
        <textarea name="paste" id="pjPaste" placeholder="ここに貼り付け（Ctrl+V）"></textarea>
        <div class="pj-actions" style="margin-top:8px;">
          <button type="button" class="btn" onclick="pjPasteRead()">① 貼り付けた内容を読む</button>
          <span class="muted" style="font-size:12px;">※ 読み込むと、下に確認の表が出ます。</span>
        </div>
      </div>
    </form>
  </div>

  {{-- ファイルを選ぶと、ここに中身が出る（他の取込画面と同じ動き）。 --}}
  <div class="pj-card" id="pjResult" style="display:none;">
    <h2>② 取り込む内容の確認</h2>
    <div class="pj-summary">
      読み込み：<b id="pjTotal">0</b> 件 ／ <span class="ok">OK <b id="pjOk">0</b></span> ／ <span class="ng">エラー <b id="pjNg">0</b></span>
      ／ 取り込まない <b id="pjSkip">0</b> 件 ／ アサインに入る人：<b id="pjPeople">0</b> 名
      <br>ECSとの違い：🆕 新しい案件 <b id="pjDiffNew">0</b> 件 ／ ✏️ 変わる案件 <b id="pjDiffChanged">0</b> 件
      ／ ✅ 変化なし <b id="pjDiffSame">0</b> 件
      ／ <label style="cursor:pointer;"><input type="checkbox" id="pjHideSame" checked onchange="pjApplyHideSame()"> 変化なしを隠す</label>
    </div>
    <div id="pjWarn"></div>
    <p class="pj-lead" style="margin:0 2px 8px;">
      <b>間違っているところは、この表の中でそのまま直せます。</b>直したところは<b>緑色</b>になります。
      入れたくない案件は<b>「取込」のチェックを外して</b>ください。<br>
      <span class="muted">直したら<b>「② 直した内容で確かめ直す」</b>を押すと、判定をやり直します（押さずに取り込んでも、直した内容で入ります）。
        <b>元のCSVファイルは変わりません。</b></span>
    </p>
    {{-- 少しずつ取り込むための「まとめてチェック」（2026-09-30 baba要望「全部1度に確認するのが難しい」）。
         ⚠ ここで変えるのは「取込」のチェックだけ。押しても何も保存されない（取り込むのは下の「この内容で取り込む」）。 --}}
    <div class="pj-bulk" style="display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin:0 2px 8px; font-size:12px;">
      <b>取込のチェックをまとめて：</b>
      <button type="button" class="btn" onclick="pjBulk('all')">☑ 全部つける</button>
      <button type="button" class="btn" onclick="pjBulk('none')">☐ 全部外す</button>
      <button type="button" class="btn" onclick="pjBulk('new')">🆕 新しい案件だけ</button>
      <button type="button" class="btn" onclick="pjBulk('changed')">✏️ 変わりますだけ</button>
      <select id="pjBulkDate" onchange="if (this.value) { pjBulk('date', this.value); }" style="font-size:12px;">
        <option value="">📅 この日だけ…</option>
      </select>
      <span id="pjBulkCount" class="muted"></span>
    </div>
    <div class="pj-scroll">
      <table class="pj-table">
        <thead>
          <tr>
            <th>件</th><th>取込</th><th>判定</th>
            <th class="pj-col-date">日程</th><th class="pj-col-name">コンテンツ</th>
            <th class="pj-col-client">顧客名</th><th class="pj-col-count">運営人数</th>
            <th class="pj-col-dup">ECSとどう違うか</th>
            <th>入る人</th><th>理由・注意</th>
          </tr>
        </thead>
        <tbody id="pjBody"></tbody>
      </table>
    </div>
    <div class="pj-actions">
      <button type="button" class="btn" id="pjRecheck" onclick="pjRecheck()">② 直した内容で確かめ直す</button>
      <button type="button" class="btn primary" id="pjBtn" onclick="pjSubmit()">③ この内容で取り込む</button>
      <span id="pjBtnWhy" class="muted" style="font-size:12px; display:none;"></span>
      <span class="muted" style="font-size:12px;">
        ※ 案件は「確定・公開済み」で入り、アサインは「確定」で入ります。取り込み直しても二重になりません。
      </span>
    </div>
  </div>

</div>
@endsection

@push('scripts')
@verbatim
<script>
  // ===== 過去案件の取込：ファイルを選んだらその場で中身を見せる =====
  // ⚠ 読み取り（列の読み替え・月シートの読み方・名簿との突き合わせ）は
  //   すべてサーバー（PastProjectImportController::preview）にやらせている。
  //   画面にも同じ読み取りを書くと、片方だけ直して食い違う事故が起きるため（2026-08-25）。
  //   ここがやるのは「送る」と「返ってきたものを表に並べる」だけ。

  // 表で直した内容をためておく（「確かめ直す」を押しても消えないように）。
  // 形： { "0": {date:'2027-09-01', name:'謎解き', skip:true}, ... }（鍵＝CSVの何件目か）
  // ⚠ 直した項目だけを持つ。全部送ると「日程が読めません（9月1日）」のような
  //   元の値を使った案内が出せなくなるため。
  var pjEdits = {};

  // 「取込」のチェックを人が自分で触った案件（鍵＝CSVの何件目か）。
  // ⚠ 変化なしの案件は自動でチェックを外すので、人が入れ直したものを
  //   確かめ直しのたびに外してしまわないように、触ったかどうかを覚えておく。
  var pjSkipDecided = {};

  /**
   * 受信箱から開いたかどうか（毎朝スプレッドシートから届いたものを読むとき）。
   * ⚠ このJSは verbatim の中なので Blade の書き方は展開されない（既知の罠）。
   *   値は hidden の入力欄（#pjSyncId）に入れてあるので、そこから読む。
   */
  function pjSyncValue() {
    var el = document.getElementById('pjSyncId');
    return (el && el.value) ? el.value : '';
  }

  function pjEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (ch) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
  }

  function pjClear() {
    document.getElementById('pjTotal').textContent = '0';
    document.getElementById('pjOk').textContent = '0';
    document.getElementById('pjNg').textContent = '0';
    document.getElementById('pjSkip').textContent = '0';
    document.getElementById('pjPeople').textContent = '0';
    document.getElementById('pjBody').innerHTML = '';
  }

  function pjShowError(message) {
    document.getElementById('pjResult').style.display = '';
    document.getElementById('pjResult').style.minHeight = '';
    pjKeepY = null;
    pjKeepTop = null;
    document.getElementById('pjWarn').innerHTML = '<div class="pj-flash err">' + pjEsc(message) + '</div>';
    pjClear();
    document.getElementById('pjBtn').disabled = true;
    var why = document.getElementById('pjBtnWhy');
    if (why) { why.style.display = 'none'; why.innerHTML = ''; }
  }

  // 変化なしの行を隠す（2026-10-28）。隠すだけで、取込のチェックや中身は変えない。
  function pjApplyHideSame() {
    var hide = document.getElementById('pjHideSame');
    var on = !!(hide && hide.checked);
    document.querySelectorAll('#pjBody tr[data-kind="same"]').forEach(function (tr) {
      tr.style.display = on ? 'none' : '';
    });
  }

  function pjRender(data) {
    if (!data || !data.ok) {
      pjShowError((data && data.message) || 'CSVを読み込めませんでした。');
      return;
    }

    var rows = data.rows || [];

    // ECSと中身が同じ案件は、はじめから「取り込まない」にしておく（2026-09-10 baba要望）。
    // ⚠ なぜ＝毎日読み込む使い方をするので、変わったものだけが目に入るようにするため。
    //    そのまま取り込むと、中身は同じでもアサインを消して入れ直すので
    //    「誰がいつ確定したか」の記録だけが毎日書き換わってしまう。
    // ⚠ 人がチェックを触った案件は、その判断を勝手に戻さない（pjSkipDecided に覚える）。
    // 前回「取り込まない」にした案件で、差分も前回と同じものも、はじめから外す（2026-10-21 baba
    // 「毎回すでにチェックしたことをチェック外すのめんどう」）。判定はサーバー（SheetSkipMemory）。
    rows.forEach(function (r) {
      var same = r.diff && r.diff.kind === 'same';
      var remembered = !!(r.skipMemo && r.skipMemo.remembered);
      // 日付しか合わないIDでつながっている案件も、はじめは外す（2026-11-02 P-2026-0269 がBBQで上書きされた）。
      r._skip = !!r.skip || ((same || remembered || !!r.idWeak) && !pjSkipDecided[r.index]);
    });
    var memoCount = rows.filter(function (r) { return r.skipMemo && r.skipMemo.remembered; }).length;
    var memoChanged = rows.filter(function (r) { return r.skipMemo && r.skipMemo.changedSince; }).length;

    var okCount = 0, ngCount = 0, skipCount = 0, peopleCount = 0, cxlCount = 0;
    var newCount = 0, chgCount = 0, sameCount = 0, othCount = 0, ambCount = 0, ecsmCount = 0;
    var ecsFillCount = 0, ecsFillReady = 0, staffOnlyCount = 0;
    rows.forEach(function (r) {
      // 他の拠点の案件（2026-11-16）。取り込まないので、ECSとの違いにも数えない。
      // ⚠ 判定はサーバー（otherOffice・取込と同じ）。ここで判定し直さない。
      var oth = r.otherOffice ? r.otherOffice.kind : '';
      if (oth === 'other' && !r.cancelled) { othCount++; return; }
      // ECSが正の日の案件（2026-12-16・正本＝サーバーの EcsMaster）。取り込まないので、ECSとの違いにも数えない。
      // ⚠ ECSにある案件は「空欄だけ埋める」（r.ecsFill・2026-12-21）＝ふつうの行と同じに数える
      //   （サーバーの diff はもう「埋まる欄＋足す人」だけ。何も無ければ same＝はじめから外れる）。
      if (r.ecsMaster && !r.ecsFill) { ecsmCount++; return; }
      if (r.staffOnly && !r._skip) { staffOnlyCount++; }   // 今日〜ECSが正の前の日（2026-12-21）
      if (r.ecsFill) {
        ecsFillCount++;
        if (r.diff && r.diff.kind === 'changed') { ecsFillReady++; }
      }
      if (oth === 'ambiguous' && r._skip) { ambCount++; }
      // ECSとの違いは、取り込む／取り込まないに関わらず数える（今の食い違いを知るため）。
      var kind = (r.diff && r.diff.kind) || 'new';
      if (!r.cancelled && !(r.errors && r.errors.length)) {
        if (kind === 'same') { sameCount++; } else if (kind === 'changed') { chgCount++; } else { newCount++; }
      }
      if (r._skip) { skipCount++; return; }   // 取り込まない件は数に入れない
      // キャンセルの印が付いた終わった案件は取り込まない（2026-09-01 baba要望）。
      // ⚠ 判定はサーバー（下見と取込で同じもの）が付けた印を使う。ここで判定し直さない。
      if (r.cancelled) { cxlCount++; return; }
      if (r.errors && r.errors.length) { ngCount++; } else { okCount++; peopleCount += (r.people || 0); }
    });

    document.getElementById('pjTotal').textContent = rows.length;
    document.getElementById('pjOk').textContent = okCount;
    document.getElementById('pjNg').textContent = ngCount;
    document.getElementById('pjSkip').textContent = skipCount;
    document.getElementById('pjPeople').textContent = peopleCount;
    document.getElementById('pjDiffNew').textContent = newCount;
    document.getElementById('pjDiffChanged').textContent = chgCount;
    document.getElementById('pjDiffSame').textContent = sameCount;

    var w = '';
    // ECSとの違いを、いちばん上に出す（2026-09-10 baba要望＝二重管理の解消）。
    // ⚠ 数え直しはしない。サーバー（SheetDiff）が付けた印をそのまま数えたもの。
    if (rows.length > 0) {
      if (newCount === 0 && chgCount === 0) {
        w += '<div class="pj-flash ok"><b>✅ ECSはこのシートと同じ中身です。</b>'
          + '取り込む必要はありません（変化なし ' + sameCount + '件）。</div>';
      } else {
        w += '<div class="pj-flash warn"><b>ECSに反映されていない案件が ' + (newCount + chgCount) + '件あります。</b>'
          + '<br>🆕 新しい案件 <b>' + newCount + '件</b>'
          + '／✏️ 中身が変わる案件 <b>' + chgCount + '件</b>'
          + (sameCount > 0
            ? '<br>✅ 変化のない ' + sameCount + '件は、はじめから<b>「取込」のチェックを外して</b>あります'
              + '（そのまま取り込んでも中身は変わらないため）。取り込みたいときはチェックを入れてください。'
            : '')
          + (memoCount > 0
            ? '<br>🔕 前回も「取り込まない」にした ' + memoCount + '件（アサイン表がそのときから変わっていないもの）も、はじめから外してあります。'
            : '')
          + (memoChanged > 0
            ? '<br>🔔 前回外したあとにアサイン表が変わった ' + memoChanged + '件は、チェックを入れて出しています。中身を見てください。'
            : '')
          + '</div>';
      }
    }
    if (data.isMonthly) {
      w += '<div class="pj-flash">月ごとのアサイン表（1案件＝横1ブロック）として読みました。'
        + '日程の年は、ファイル名の「202701」のような数字から補っています。</div>';
    }
    if (rows.length === 0) {
      w += '<div class="pj-flash err">取り込める案件が見つかりませんでした。'
        + 'アサイン表のシートをそのまま「カンマ区切り形式」で保存したCSVか確認してください。</div>';
    }
    if (data.missing && data.missing.length) {
      w += '<div class="pj-flash warn"><b>名簿に無い人：</b>' + pjEsc(data.missing.join('・'))
        + '<br>この方のアサインは入りません。名簿に登録してから、同じCSVをもう一度入れてください（案件は上書きされ二重になりません）。</div>';
    }
    if (data.ambiguous && data.ambiguous.length) {
      w += '<div class="pj-flash warn"><b>同姓同名で決められない人：</b>' + pjEsc(data.ambiguous.join('・'))
        + '<br>取り違えを防ぐため入れません。名簿でどちらかの氏名を直してください。</div>';
    }
    if (data.unknownRoles && data.unknownRoles.length) {
      w += '<div class="pj-flash warn"><b>知らないポジションの書き方：</b>' + pjEsc(data.unknownRoles.join('・'))
        + '<br>この人たちは<b>FCとして入れて、書いてあったとおりを担当メモに残します</b>（人は落としません）。決まったポジションとして数えたい書き方があれば教えてください。</div>';
    }
    // 「似た案件があるので選んでほしい」件数。
    var askCount = rows.filter(function (r) { return r.dup && r.dup.kind === 'similar'; }).length;
    if (askCount > 0) {
      w += '<div class="pj-flash warn"><b>すでに入っている案件と似たものが ' + askCount + '件あります。</b>'
        + '<br>開催日・コンテンツ・顧客名は同じですが、<b>集合時間が違います</b>。'
        + '表の「すでにある案件」の欄で、<b>同じ案件（上書き）</b>か<b>別の案件（新しく登録）</b>かを選んでください。'
        + '<br>そのままだと<b>「同じ案件（上書き）」</b>で取り込みます。'
        + '午前・午後の2本立てなど、本当に別の案件のときは「別の案件」に変えてください。</div>';
    }
    if (cxlCount > 0) {
      w += '<div class="pj-flash warn"><b>キャンセルの印が付いた ' + cxlCount + '件は取り込みません。</b>'
        + '<br>実施していない案件なので、履歴にもアサインにも入れません（2026-09-01 の決まり）。'
        + '入れたい場合は、シートのキャンセルの印を外してから読み込み直してください。</div>';
    }
    // 他の拠点の案件（2026-11-16 小沼さん決定）。
    if (othCount > 0) {
      w += '<div class="pj-flash warn"><b>他の拠点の案件 ' + othCount + '件は取り込みません。</b>'
        + '<br>この表に載っている、ヘルプ・巻き取りで関わった他の拠点の案件です（日程の上の「イベント東（ヘルプ）」などの印で見ています）。'
        + 'その拠点で登録するので、ここでは入れません（二重登録や、その拠点のアサインを消してしまうのを防ぐため）。</div>';
    }
    // ECSが正の日の案件（2026-12-16 小沼さん決定）。
    var ecsmLabel = data.ecsMasterLabel || 'ECSが正の日';
    if (ecsmCount > 0) {
      w += '<div class="pj-flash warn"><b>ECSが正の日（' + pjEsc(ecsmLabel) + '）の案件 ' + ecsmCount + '件は取り込みません。</b>'
        + '<br>セールスもECSに案件を入れるようになったので、表の古い値でECSを上書きしないためです。中身はECSの画面で直してください。'
        + '表にだけある案件は、マイページから案件を登録してもらってください。</div>';
    }
    // ECSが正の日で、ECSにある案件＝「空欄だけ埋める」（2026-12-21 小沼さん決定）。
    if (ecsFillCount > 0) {
      w += '<div class="pj-flash"><b>ECSが正の日（' + pjEsc(ecsmLabel) + '）の案件 ' + ecsFillCount + '件は「空欄だけ埋める」で取り込めます。</b>'
        + '<br>ECSの欄が空のところだけ表の値を入れます（ECSに入っている値は変えません・消しません）。'
        + 'スタッフは、ECSにまだいない人だけ足します（外さない・役割も変えない）。'
        + (ecsFillReady > 0 ? '' : '<br>いまは埋める欄も足す人もありません。')
        + '</div>';
    }
    // 今日〜ECSが正の前の日（2026-12-21 小沼さん「取込側もスタッフは止めてECSを正に」）。案件の欄は今までどおり入る。
    if (staffOnlyCount > 0) {
      w += '<div class="pj-flash"><b>スタッフはECSが正（表からは入れない）の案件 ' + staffOnlyCount + '件</b>'
        + '<br>今日からECSが正の日の前までの、ECSにある案件は、スタッフを表から入れません（ECSの人をそのまま使う）。案件の項目は今までどおり入ります。</div>';
    }
    if (ambCount > 0) {
      w += '<div class="pj-flash warn"><b>どの拠点の案件か決められない ' + ambCount + '件があります。</b>'
        + '<br>「イベント阪名福（巻き取り）」のように拠点が複数書かれた案件です。はじめは<b>取り込まない</b>ようにしてあります。'
        + '「どの拠点の案件として入れますか」で選んだ拠点の案件だと分かったら、その行の「取込」にチェックを入れてください。</div>';
    }
    if (data.unmapped && data.unmapped.length) {
      w += '<div class="pj-flash">取り込まなかった項目：' + pjEsc(data.unmapped.join('・'))
        + '<br>ECSに入れる場所がまだ無い項目です（案件は入ります）。</div>';
    }
    document.getElementById('pjWarn').innerHTML = w;

    // ⚠ 1行ずつ try/catch＝おかしな行が1つあっても、表ぜんたいが出なくなる（ボタンも押せなくなる）のを防ぐ（2026-12-21）。
    document.getElementById('pjBody').innerHTML = rows.map(function (r) {
      try { return pjRowHtml(r); } catch (e) {
        return '<tr class="row-ng"><td>' + pjEsc(r && r.label) + '</td><td colspan="9" class="pj-reason">この行を表示できませんでした（取込には影響しません）</td></tr>';
      }
    }).join('');

    pjMarkEdited();
    pjBulkSetup(rows);
    pjApplyHideSame();

    var result = document.getElementById('pjResult');
    result.style.display = '';
    document.getElementById('pjBtn').disabled = (okCount === 0);
    // 押せないときは、すぐ横に理由を出す（2026-12-21 飯島さん「2月の『この内容で取り込む』が押せません」）。
    var why = document.getElementById('pjBtnWhy');
    if (why) {
      var whyText = '';
      if (okCount === 0 && (ecsmCount > 0 || ecsFillCount > 0)) {
        whyText = pjEsc(ecsmLabel) + 'はECSが正です。ECSの欄が空のところと、まだいない人だけ取り込めます。'
          + (ecsFillReady > 0 ? '取り込みたい行の「取込」にチェックを入れてください。' : 'いまは取り込むものがありません。');
      } else if (okCount === 0 && rows.length > 0) {
        whyText = '取り込む案件がありません（「取込」にチェックの入った行がありません）。';
      }
      why.innerHTML = whyText;
      why.style.display = whyText ? '' : 'none';
    }
    pjAfterRender(result);
  }

  // 1行ぶんの表のHTML（pjRender から1行ずつ呼ぶ）。
  function pjRowHtml(r) {
      var ok = !(r.errors && r.errors.length);
      var notes = (r.errors || []).slice();
      if (r.missing && r.missing.length) { notes.push('名簿に無い：' + r.missing.join('・')); }
      if (r.ambiguous && r.ambiguous.length) { notes.push('同姓同名：' + r.ambiguous.join('・')); }
      if (r.cancelled) { notes.unshift('キャンセルの印が付いているので取り込みません'); }
      // 他の拠点の案件・どの拠点か決められない案件（2026-11-16）。文言はサーバー（otherOffice）が作る。
      var oth = r.otherOffice ? r.otherOffice.kind : '';
      var othOut = oth === 'other' && !r.cancelled;
      // ECSが正の日の案件（2026-12-16）。他の拠点の案件と同じく、チェックできない。
      // ⚠ ECSにある案件は「空欄だけ埋める」で取り込める（r.ecsFill・2026-12-21）＝チェックできる。
      var ecsmOut = !!r.ecsMaster && !r.ecsFill;
      if (r.ecsFill) {
        notes.unshift('ECSが正：空欄だけ埋める（ECSに入っている値は変えません・人はまだいない人だけ足します）'
          + ((r.diff && r.diff.kind) === 'same' ? '。いまは埋める欄も足す人もありません' : ''));
      }
      if (ecsmOut) { notes.unshift('ECSが正の日の案件なので取り込みません（' + ((r.diff && r.diff.kind) === 'new' ? 'ECSに無い＝マイページから登録してもらう' : '中身はECSの画面で直す') + '）'); }
      if (r.otherOffice && !r.cancelled) { notes.unshift(r.otherOffice.note || ''); }
      // これからの案件：シートのキャンセルの印で、ECSの案件もキャンセルになる（2026-11-16）。
      if (r.willCancel) { notes.unshift('🚫 シートにキャンセルの印＝取り込むとECSの案件もキャンセルになります（アサインは残ります）'); }
      // 100行目のIDが別の案件を指していた（ブロックの並べ替えなどでずれた）。正しい案件は右の「IDでつなぐ」で選べる。
      if (r.idMismatch) { notes.unshift(r.idMismatch); }
      // 日付しか合わないIDでつながっている（2026-11-02 P-2026-0269）。はじめは取り込まない（下の _skip）。
      if (r.idWeak) { notes.unshift(r.idWeak); }
      var cls = (r._skip || r.cancelled || othOut || ecsmOut) ? 'row-skip' : (ok ? 'row-ok' : 'row-ng');
      // data-kind / data-date＝上の「まとめてチェック」で使う（new／changed／same・日程）。
      // data-memo-*＝外して取り込んだら覚えるための鍵（案件IDと差分の指紋・2026-10-21）。
      var memo = r.skipMemo || {};
      return '<tr class="' + cls + '" data-index="' + pjEsc(r.index) + '"'
        + ' data-kind="' + pjEsc((r.diff && r.diff.kind) || '') + '" data-date="' + pjEsc(r.date || '') + '"'
        + ' data-memo-target="' + pjEsc(memo.target || '') + '" data-memo-fp="' + pjEsc(memo.fp || '') + '"'
        + ' data-other="' + pjEsc(oth) + '">'
        + '<td>' + pjEsc(r.label) + '</td>'
        + '<td style="text-align:center;">'
          // 他の拠点の案件はチェックできない（取り込まない決まり・2026-11-16）。
          + '<input type="checkbox" data-f="skip" onchange="pjToggleSkip(this)"'
          + (ecsmOut ? ' disabled title="ECSが正の日の案件なので取り込みません"'
            : othOut ? ' disabled title="他の拠点の案件なので取り込みません"'
            : ' title="チェックを外すと、この案件は取り込みません"' + (r._skip ? '' : ' checked')) + '></td>'
        + '<td>' + (ecsmOut ? 'ECSが正' : othOut ? '他の拠点' : (r._skip ? (oth === 'ambiguous' ? '要確認' : '—') : (r.cancelled ? 'キャンセル' : (ok ? (r.ecsFill ? 'ECSが正：空欄だけ埋める' : 'OK') : 'エラー')))) + '</td>'
        + '<td>' + pjInput('date', r.date, 'date') + '</td>'
        + '<td>' + pjInput('name', r.name, 'text') + '</td>'
        + '<td>' + pjInput('client', r.client, 'text') + '</td>'
        + '<td>' + pjCountInput(r) + '</td>'
        + '<td>' + pjDiffCell(r) + '</td>'
        + '<td>' + pjEsc(r.people) + ' 名</td>'
        + '<td class="' + (ok ? 'pj-miss' : 'pj-reason') + '">' + pjEsc(notes.join(' / ')) + '</td>'
        + '</tr>';
  }

  // 表を描いたあとの位置合わせ（pjRender の最後）。
  function pjAfterRender(result) {
    // 「② 確かめ直す」のときは、押した場所のまま（2026-10-09 baba「差分のところも上にもどらないようにしてほしい」）。
    // はじめて読んだときだけ、結果の表の頭まで動かす。
    result.style.minHeight = '';
    // 表の中のスクロールも、描き直す前の位置へ戻す（2026-10-28）。描き直すと表の中は先頭に戻ってしまうため。
    var scrollBox = document.querySelector('#pjResult .pj-scroll');
    if (scrollBox && pjKeepTop !== null) { scrollBox.scrollTop = pjKeepTop; }
    pjKeepTop = null;
    if (pjKeepY !== null) {
      window.scrollTo(0, pjKeepY);
      pjKeepY = null;
    } else {
      result.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  // 表の中の入力欄。data-orig にはサーバーが読んだ値を入れておき、
  // それと違えば「直した」と分かるようにする。
  /**
   * 運営人数の欄。
   * ⚠ シートに書かれていないときに**勝手に埋めない**（2026-08-28 baba）。
   *   前は「並んでいる人数」で黙って埋めていたので、書いてある案件と書いていない案件が
   *   混ざったときに気づけなかった。ここでは空のままにして、目安を薄字で見せる。
   */
  function pjCountInput(r) {
    var v = pjEsc(r.count == null ? '' : r.count);
    var guess = pjEsc(r.countGuess == null ? '' : r.countGuess);
    var ph = guess ? ('例：' + guess) : '例：5';
    var title = (guess
      ? 'シートに運営人数が書かれていません。メンバー欄には ' + guess + '名ぶん並んでいます。'
      : 'シートに運営人数が書かれていません。')
      + '空のまま取り込むと、参加人数とコンテンツから「仮」の人数が入ります（あとで直せます）。';
    return '<input type="text" data-f="count" value="' + v + '" data-orig="' + v + '"'
      + ' placeholder="' + ph + '"'
      + (v === '' ? ' class="pj-need" title="' + title + '"' : '')
      + ' oninput="pjMarkEdited()" onchange="pjMarkEdited()">';
  }

  function pjInput(field, value, type) {
    var v = pjEsc(value == null ? '' : value);

    return '<input type="' + type + '" data-f="' + field + '" value="' + v + '" data-orig="' + v + '"'
      + ' oninput="pjMarkEdited()" onchange="pjMarkEdited()">';
  }

  // 直したところを緑にする（どこを触ったか見て分かるように）。
  function pjMarkEdited() {
    var list = document.querySelectorAll('#pjBody input[data-orig]');
    Array.prototype.forEach.call(list, function (el) {
      if (el.value !== el.dataset.orig) { el.classList.add('edited'); } else { el.classList.remove('edited'); }
    });
  }

  // すでに入っている案件との重なり（2026-09-01 baba要望）。
  // ⚠ 判定はサーバー（下見と取込で同じもの）。ここでは出すだけ・判定し直さない。
  //   ・same    … 開催日・コンテンツ・顧客名・集合時間まで同じ → 黙って上書き（今までどおり）
  //   ・similar … 集合時間だけ違う → **同じ案件か人に選んでもらう**
  //     以前は「集合時間が違う＝別案件」で黙って新しく作っていたため、
  //     シートで時間や人数を直して取り込み直すと同じ案件が増えていた（babaの報告）。
  function pjDupCell(r) {
    var d = r.dup || {};
    // 新規・上書きの言葉は「ECSとどう違うか」（pjDiffCell）が出すので、ここは
    // **人に選んでもらうときだけ**中身を返す（同じことを2か所に書かない）。
    if (d.kind !== 'similar') {
      return '';
    }
    var more = (d.count > 1) ? ('<div class="pj-dup-note">似た案件が' + d.count + '件あります</div>') : '';
    return '<div class="pj-dup-ask">'
      + '<div class="pj-dup-note"><b>似た案件があります</b><br>いま入っている：' + pjEsc(d.was)
      + '<br>これから入れる：' + pjEsc(d.now) + '</div>' + more
      + '<select data-f="asNew" onchange="pjSyncEdits()">'
      + '<option value=""' + (d.asNew ? '' : ' selected') + '>同じ案件（上書きする）</option>'
      + '<option value="1"' + (d.asNew ? ' selected' : '') + '>別の案件（新しく登録する）</option>'
      + '</select></div>';
  }

  /**
   * 取り込むとECSの中身がどう変わるか（2026-09-10 baba要望）。
   *
   * 【なぜ要るか】ECSとアサイン表の二重管理をしていて、どこまで反映したか分からなかった。
   *   「上書き」と出ていても、中身がECSと同じなのか違うのかが分からなかったため。
   *
   * ⚠ 判定はサーバーが1か所でやっている（差分＝App\Support\SheetDiff／
   *   似た案件＝findExisting）。ここでは出すだけ・判定し直さない。
   */
  function pjDiffCell(r) {
    var d = r.diff || {};
    var head;
    if (d.kind === 'same') {
      head = '<div class="pj-diff-same" title="取り込んでもECSの中身は変わりません">✅ 変化なし</div>';
    } else if (d.kind === 'changed') {
      var m = r.skipMemo || {};
      var memoNote = m.remembered
        ? '<div class="pj-dup-note" title="前回この案件を「取り込まない」にしました。アサイン表はそのときから変わっていません。取り込みたいときはチェックを入れてください。">🔕 前回も外した（そのときから変わっていません）</div>'
        : (m.changedSince
          ? '<div class="pj-dup-note"><b>🔔 前回外したあと、アサイン表が変わりました</b></div>'
          : '');
      head = memoNote + '<div class="pj-diff-changed">✏️ 変わります' + pjDiffList(d) + '</div>';
    } else {
      head = '<div class="pj-diff-new">🆕 新しい案件</div>';
    }

    // 似た案件があるときは、この下に「同じ案件か別の案件か」の選択が続く。
    return head + pjDupCell(r) + pjLinkCell(r);
  }

  // ECSの案件IDでつなぐ（2026-09-29 baba「IDで紐づけを手動でも行えるように」）。
  // ・シートの100行目にIDがあれば、それでつながっている（どれだけ中身が違っても同じ案件）。
  // ・無いとき・違う案件につながっているときは、ここにECSの案件IDを入れて「② 確かめ直す」→ その案件に上書き。
  //   取り込んだあと、次の朝そのIDがシートの100行目に書き戻される＝次からは自動でつながる。
  // ⚠ 判定はサーバー（linkIdFor / findExisting）。ここは出すだけ。
  function pjLinkCell(r) {
    var l = r.link || {};
    var now = '';
    if (l.by === 'sheet') {
      now = '<div class="pj-dup-note">🔗 シートのIDでつながっています：' + pjEsc(l.project) + '</div>';
    } else if (l.by === 'manual' && l.project) {
      now = '<div class="pj-dup-note">🔗 手でつなぎます：' + pjEsc(l.project) + '</div>';
    } else if (l.by === 'name' && l.project) {
      // 名前（コンテンツ・顧客名）で見つけた案件。取り込むと、次の朝このIDがシートの100行目に書かれる。
      now = '<div class="pj-dup-note">🔎 名前で見つけた案件：' + pjEsc(l.project)
        + '<br><span style="font-size:10.5px;">取り込むと、次の朝このIDがシートに書かれて、以後はIDでつながります。違う案件なら下にIDを入れてください。</span></div>';
    }
    // つながった案件が別物のとき「ECSに無い＝新しく登録する」を選べる（2026-10-09 baba
    // 「10/25 鷹狩のリハが 10/26 謎パにシートのIDでつながっている」）。選んだら ② で確かめ直す。
    // 取り込むと新しい案件ができ、次の朝そのIDがシートの100行目に上書きされる。
    if (l.base) {
      now += '<div class="pj-dup-note" style="margin-top:4px;">'
        + '<select data-f="forceNew" onchange="pjSyncEdits()" style="max-width:260px; font-size:11px;">'
        + '<option value=""' + (l.forceNew ? '' : ' selected') + '>この案件に上書きする（' + pjEsc(l.base) + '）</option>'
        + '<option value="1"' + (l.forceNew ? ' selected' : '') + '>別の案件＝ECSに無いので新しく登録する</option>'
        + '</select></div>';
      if (l.forceNew) {
        now += '<div class="pj-dup-note">🆕 新しく登録します（つながっていた ' + pjEsc(l.base) + ' は書き換えません）</div>';
      }
    }
    var v = pjEsc(l.id || '');
    // 「🆕 新しい案件」のときは、同じ日にECSにある案件を選ぶだけでつなげる（2026-09-30 baba要望）。
    // 選ぶと下のID欄に入り、そのまま確かめ直す＝どの案件に上書きされるかがすぐ出る。
    var pick = '';
    var d = r.diff || {};
    if ((d.kind === 'new' || l.by === 'manual') && r.sameDay && r.sameDay.length) {
      pick = '<div class="pj-dup-note" style="margin-top:4px;">'
        + '<select onchange="pjPickSameDay(this)" style="max-width:260px; font-size:11px;">'
        + '<option value="">📋 同じ日のECSの案件から選ぶ（' + r.sameDay.length + '件）</option>'
        + r.sameDay.map(function (s) {
            return '<option value="' + pjEsc(s.id) + '"' + (s.id === l.id ? ' selected' : '') + '>' + pjEsc(s.label) + '</option>';
          }).join('')
        + '</select></div>';
    }
    return now + pick + '<div class="pj-dup-note" style="margin-top:4px;">'
      + '<input type="text" data-f="linkId" value="' + v + '" placeholder="例 P-2026-0315" style="width:120px;"'
      + ' title="すでにECSにある案件につなぐときは、その案件IDを入れて「② 直した内容で確かめ直す」を押してください">'
      + ' <span style="font-size:11px;">← ECSの案件IDでつなぐ</span></div>';
  }

  // 変わる項目・人の一覧。多いときは4件だけ出して残りは件数にする（表がのびないように）。
  function pjDiffList(d) {
    var items = (d.changes || []).map(function (c) {
      return '<li>' + pjEsc(c.label) + '：' + pjEsc(c.was) + ' → <b>' + pjEsc(c.now) + '</b></li>';
    });
    // 人の変化は別にして、打ち切らずに全部出す（2026-10-08 baba要望）。
    // 項目の変化と同じ列に並べて4件で切ると、人の変化が「ほか◯件」に隠れていた。
    var p = d.people || {};
    var who = [];
    (p.swap || []).forEach(function (n) { who.push('<li>👤 入れ替わり：<b>' + pjEsc(n) + '</b></li>'); });
    (p.add || []).forEach(function (n) { who.push('<li>👤 増える：<b>' + pjEsc(n) + '</b></li>'); });
    (p.remove || []).forEach(function (n) { who.push('<li>👤 外れる：<b>' + pjEsc(n) + '</b></li>'); });
    (p.role || []).forEach(function (n) { who.push('<li>👤 ポジション変更：<b>' + pjEsc(n) + '</b></li>'); });
    // 人ごとの備考が変わる人（2026-11-30 小沼さん）。シートの備考が空の人は出ない（ECSの備考を残すため）。
    (p.remark || []).forEach(function (n) { who.push('<li>👤 <b>' + pjEsc(n) + '</b></li>'); });  // n＝「名前：備考 旧 → 新」
    if (!items.length && !who.length) { return ''; }

    var rest = items.length - 4;
    return '<ul class="pj-diff-list">' + who.join('') + items.slice(0, 4).join('')
      + (rest > 0 ? '<li>ほか ' + rest + '件</li>' : '') + '</ul>';
  }

  // 「取込」のチェックを外した行は、その場で灰色にする（判定のやり直しを待たずに分かるように）。
  function pjToggleSkip(el) {
    var tr = el.closest('tr');
    if (!tr) return;
    // 人が自分で決めた案件は、確かめ直しても勝手に戻さない
    //（変化なしの自動チェック外しが、人の判断を上書きしないように）。
    pjSkipDecided[tr.dataset.index] = true;
    tr.classList.toggle('row-skip', !el.checked);
    pjBulkCount();
  }

  // ===== 取込のチェックをまとめて変える（2026-09-30 baba要望「少しずつ取り込みたい」）=====
  // ⚠ チェックを変えるだけ。人が決めたものとして覚える（確かめ直しても勝手に戻さない）。
  function pjBulk(mode, val) {
    var trs = document.querySelectorAll('#pjBody tr[data-index]');
    Array.prototype.forEach.call(trs, function (tr) {
      var cb = tr.querySelector('[data-f="skip"]');
      if (!cb) return;
      // 他の拠点の案件・どの拠点か決められない案件は、まとめてチェックでは変えない（1件ずつ人が見る・2026-11-16）。
      if (tr.dataset.other) return;
      var on;
      if (mode === 'all') { on = true; }
      else if (mode === 'none') { on = false; }
      else if (mode === 'new') { on = tr.dataset.kind === 'new'; }
      else if (mode === 'changed') { on = tr.dataset.kind === 'changed'; }
      else if (mode === 'date') { on = tr.dataset.date === val; }
      else { return; }
      cb.checked = on;
      pjSkipDecided[tr.dataset.index] = true;
      tr.classList.toggle('row-skip', !on);
    });
    pjSyncEdits();
    pjBulkCount();
  }
  // 日付の選択肢を、表にある日程から作る。
  function pjBulkSetup(rows) {
    var sel = document.getElementById('pjBulkDate');
    if (sel) {
      var dates = [];
      rows.forEach(function (r) { if (r.date && dates.indexOf(r.date) < 0) { dates.push(r.date); } });
      dates.sort();
      sel.innerHTML = '<option value="">📅 この日だけ…</option>' + dates.map(function (d) {
        var n = rows.filter(function (r) { return r.date === d; }).length;
        return '<option value="' + pjEsc(d) + '">' + pjEsc(d) + '（' + n + '件）</option>';
      }).join('');
    }
    pjBulkCount();
  }
  function pjBulkCount() {
    var el = document.getElementById('pjBulkCount');
    if (!el) return;
    var all = document.querySelectorAll('#pjBody tr[data-index] [data-f="skip"]');
    var on = Array.prototype.filter.call(all, function (cb) { return cb.checked; }).length;
    el.textContent = 'いま取り込む：' + on + '件 ／ ' + all.length + '件';
  }

  // 同じ日のECSの案件を選んだ → その行のID欄に入れて、すぐ確かめ直す（2026-09-30）。
  function pjPickSameDay(sel) {
    var tr = sel.closest('tr');
    var inp = tr && tr.querySelector('[data-f="linkId"]');
    if (!inp) return;
    inp.value = sel.value;
    pjRecheck();
  }

  // いま表に入っている「直した内容」を pjEdits にためる。
  function pjSyncEdits() {
    var trs = document.querySelectorAll('#pjBody tr[data-index]');
    Array.prototype.forEach.call(trs, function (tr) {
      var idx = tr.dataset.index;
      var cur = pjEdits[idx] || {};
      ['date', 'name', 'client', 'count'].forEach(function (k) {
        var el = tr.querySelector('[data-f="' + k + '"]');
        if (el && el.value !== el.dataset.orig) { cur[k] = el.value; }
      });
      var sk = tr.querySelector('[data-f="skip"]');
      // チェックが外れている＝取り込まない。
      if (sk) { if (sk.checked) { delete cur.skip; } else { cur.skip = true; } }
      // どの拠点の案件か決められない案件に、人がチェックを入れた＝取り込むと決めた（2026-11-16）。
      // ⚠ これが無いとサーバーは取り込まない（判定の正本＝サーバーの otherOffice）。
      if (sk && tr.dataset.other === 'ambiguous' && sk.checked) { cur.takeOther = true; } else { delete cur.takeOther; }
      // 「変わります」の案件を外したら、そのときの差分を覚えてもらう（次も同じなら最初から外す・2026-10-21）。
      if (cur.skip && tr.dataset.memoTarget && tr.dataset.memoFp) {
        cur.keepTarget = tr.dataset.memoTarget;
        cur.keepFp = tr.dataset.memoFp;
      } else {
        delete cur.keepTarget;
        delete cur.keepFp;
      }
      // 似た案件のとき「別の案件として登録する」を選んだか。
      var an = tr.querySelector('[data-f="asNew"]');
      if (an) { if (an.value === '1') { cur.asNew = true; } else { delete cur.asNew; } }
      // つながった案件は別物＝ECSに無いので新しく登録する（2026-10-09）。
      var fn = tr.querySelector('[data-f="forceNew"]');
      if (fn) { if (fn.value === '1') { cur.forceNew = true; } else { delete cur.forceNew; } }
      // 手でつなぐECSの案件ID（空なら外す）。
      var li = tr.querySelector('[data-f="linkId"]');
      if (li) { var lv = li.value.trim(); if (lv) { cur.linkId = lv; } else { delete cur.linkId; } }
      if (Object.keys(cur).length) { pjEdits[idx] = cur; } else { delete pjEdits[idx]; }
    });

    var json = JSON.stringify(pjEdits);
    document.getElementById('pjEdits').value = (json === '{}') ? '' : json;

    return document.getElementById('pjEdits').value;
  }

  // ===== 名簿に無かった人を、その場で名簿に足す（2026-08-27 baba要望）=====
  // ⚠ 作り方は臨時スタッフと同じ入口（POST /people/spot）を使う＝人の作り方を2つ持たない。
  //   足したあとは「同じアサイン表をもう一度取り込む」とアサインが入る（案件は上書きなので二重にならない）。
  function pjAddMissing(btn) {
    var li = btn.closest('li');
    var input = li.querySelector('.pj-miss-name');
    var msg = li.querySelector('.pj-miss-msg');
    var name = input.value.trim();
    if (!name) { msg.className = 'pj-miss-msg ng'; msg.textContent = '名前を入れてください。'; return; }

    btn.disabled = true;
    msg.className = 'pj-miss-msg';
    msg.textContent = '登録しています…';

    var token = document.querySelector('#pjForm input[name="_token"]').value;
    var fd = new FormData();
    fd.append('name', name);
    fd.append('office', document.getElementById('pjMissOffice').value);
    fd.append('_token', token);

    fetch('/people/spot', {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token }
    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok || !res.d.ok) {
          btn.disabled = false;
          msg.className = 'pj-miss-msg ng';
          msg.textContent = res.d.message || '登録できませんでした。';
          return;
        }
        input.disabled = true;
        btn.style.display = 'none';
        msg.className = 'pj-miss-msg ok';
        msg.textContent = '✓ 名簿に追加しました（' + res.d.id + '）';
      })
      .catch(function () {
        btn.disabled = false;
        msg.className = 'pj-miss-msg ng';
        msg.textContent = '登録に失敗しました。通信を確認して、もう一度お試しください。';
      });
  }

  // 入れ方＝'file'（ファイルを選ぶ）か 'paste'（スプレッドシートから貼り付け）。
  var pjSource = 'file';

  function pjSetSource(mode) {
    pjSource = mode;
    // ⚠ 自分でファイルを選ぶ／貼り付けるほうに切り替えたら、受信箱の番号は外す。
    //   残したままだと、選んだファイルではなく受信箱の中身を取り込んでしまう。
    var sy = document.getElementById('pjSyncId');
    if (sy) { sy.value = ''; }
    var isFile = (mode === 'file');
    document.getElementById('pjSrcFile').style.display = isFile ? '' : 'none';
    document.getElementById('pjSrcPaste').style.display = isFile ? 'none' : '';
    document.getElementById('pjTabFile').className = 'pj-tab' + (isFile ? ' on' : '');
    document.getElementById('pjTabPaste').className = 'pj-tab' + (isFile ? '' : ' on');

    // ⚠ 使わないほうは空にする。両方に中身が残っていると、どちらを取り込んだのか分からなくなる。
    if (isFile) {
      document.getElementById('pjPaste').value = '';
    } else {
      document.getElementById('pjFile').value = '';
      document.getElementById('pjFileName').textContent = '';
    }
    // 入れ方を変えたら、前の読み込み結果と直しは持ち越さない。
    pjEdits = {};
    pjSkipDecided = {};
    document.getElementById('pjEdits').value = '';
    document.getElementById('pjResult').style.display = 'none';
  }

  // いま選ばれている入れ方に中身があるか。
  function pjHasSource() {
    if (pjSyncValue() !== '') { return true; }   // 受信箱から開いた＝中身はサーバーにある
    return (pjSource === 'file')
      ? !!document.getElementById('pjFile').files[0]
      : document.getElementById('pjPaste').value.trim() !== '';
  }

  function pjNeedSourceMessage() {
    return (pjSource === 'file')
      ? '先にCSVファイルを選んでください。'
      : 'スプレッドシートからコピーした中身を貼り付けてください。';
  }

  // 直した内容で、判定だけやり直す（登録はしない）。
  // ⚠ 判定はサーバーにやらせる＝画面にもう1つ同じ判定を書かないため。
  // 確かめ直す前の画面の位置（表を描き直したあと、ここへ戻す）。null＝戻さない（はじめて読んだとき）。
  var pjKeepY = null;
  // 表の中（.pj-scroll）の位置。描き直す前に覚えて、描き直したあと戻す（2026-10-28）。
  var pjKeepTop = null;

  function pjRecheck() {
    if (!pjHasSource()) { alert(pjNeedSourceMessage()); return; }
    pjKeepY = window.scrollY;
    var table = document.querySelector('#pjResult .pj-scroll');
    pjKeepTop = table ? table.scrollTop : null;
    // 描き直すあいだ表が空になって高さが縮み、位置がずれないように、いまの高さを押さえておく。
    var box = document.getElementById('pjResult');
    if (box) { box.style.minHeight = box.offsetHeight + 'px'; }
    pjSyncEdits();
    pjPost(document.getElementById('pjEdits').value);
  }

  // 貼り付けた中身を読む。
  function pjPasteRead() {
    if (!pjHasSource()) { alert(pjNeedSourceMessage()); return; }
    pjEdits = {};
    pjSkipDecided = {};
    document.getElementById('pjEdits').value = '';
    pjPost('');
  }

  function pjReadAndPreview(file) {
    if (!file) return;
    // 別のファイルを選び直したら、前のファイルへの直しは持ち越さない。
    pjEdits = {};
    pjSkipDecided = {};
    document.getElementById('pjEdits').value = '';
    document.getElementById('pjFileName').textContent = '選んだファイル：' + file.name;
    pjPost('');
  }

  function pjPost(editsJson) {
    document.getElementById('pjResult').style.display = '';
    document.getElementById('pjWarn').innerHTML = '<div class="pj-flash">読み込んでいます…</div>';
    pjClear();
    document.getElementById('pjBtn').disabled = true;

    var form = document.getElementById('pjForm');
    var token = form.querySelector('input[name="_token"]').value;
    var fd = new FormData();
    var syncId = pjSyncValue();
    if (syncId !== '') {
      // 受信箱から … 中身はサーバーが持っているので、番号だけ送る
      //（同じものを画面から送り直さない＝読み取りの決まりを1か所にするため）。
      fd.append('sync', syncId);
    } else if (pjSource === 'file') {
      fd.append('csv', document.getElementById('pjFile').files[0]);
    } else {
      // 貼り付けは「中身」と「何年何月ぶんか」を送る（日程に年が書かれていないため）。
      fd.append('paste', document.getElementById('pjPaste').value);
      fd.append('period', document.getElementById('pjPeriod').value);
    }
    fd.append('_token', token);
    fd.append('edits', editsJson || '');
    // ECSが正の日は「空欄だけ埋める」で下見する（取込のフォームと同じ印・2026-12-21）。
    fd.append('fill_blanks', '1');
    // 終わった案件か、これからの案件か（2026-11-16）。取込と同じ扱いで下見する
    //（送らないと下見だけ「終わった案件」扱いになり、キャンセルの印の案件が「取り込みません」と出ていた）。
    var modeEl = form.querySelector('input[name="mode"]:checked');
    if (modeEl) { fd.append('mode', modeEl.value); }
    // どの拠点の案件として入れるか（2026-11-16）。他の拠点の案件を「取り込みません」と出すのに使う（取込と同じ判定）。
    var officeEl = document.getElementById('pjOffice');
    if (officeEl) { fd.append('office', officeEl.value); }

    fetch('/past-import/preview', {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token }
    }).then(function (res) {
      if (!res.ok) { throw new Error(String(res.status)); }
      return res.json();
    }).then(pjRender).catch(function () {
      pjShowError('CSVを読み込めませんでした。CSV（カンマ区切り）のファイルか確認してください。'
        + '直らないときは、いったんこの画面を開き直してからもう一度お試しください。');
    });
  }

  // 「これからの案件」が選ばれているか。
  // ⚠ このJSは verbatim の中なので Blade の書き方は展開されない（既知の罠）。
  //   値を埋め込まず、ラジオのidで見る。
  function pjIsFuture() {
    var el = document.getElementById('pjModeFuture');
    return !!el && el.checked;
  }

  // 選んだ扱いの補足を出す（押す前に「スタッフに見えるのか」が分かるように）。
  function pjModeChanged() {
    document.getElementById('pjModeNote').innerHTML = pjIsFuture()
      ? '※ <b>未公開</b>で入ります＝この取込だけではスタッフに見えません。人数を整えてから'
        + '「スタッフ公開ボード」で公開してください。アサインは「仮」なので、あとで入れ替えられます。'
      : '※ <b>公開済み</b>で入ります＝アサインされた本人が、自分の過去の実績としてすぐ見られます。';
  }
  pjModeChanged();

  // 拠点を選び直したら、読み込み済みの表を確かめ直す（他の拠点の案件かどうかが変わるため・2026-11-16）。
  function pjOfficeChanged() {
    var box = document.getElementById('pjResult');
    if (box && box.style.display !== 'none' && pjHasSource()) { pjRecheck(); }
  }

  function pjSubmit() {
    if (!pjHasSource()) { alert(pjNeedSourceMessage()); return; }
    var office = document.getElementById('pjOffice').value;
    // ⚠ 押す直前に集め直す。表を直したまま「確かめ直す」を押していない人がいるため。
    pjSyncEdits();
    // 「中身を直した件数」と「取り込まないにした件数」は分けて数える（意味が違うため）。
    var edited = 0, skipped = 0;
    Object.keys(pjEdits).forEach(function (k) {
      var e = pjEdits[k];
      if (e.skip) { skipped++; }
      var touched = ['date', 'name', 'client', 'count'].some(function (f) {
        return Object.prototype.hasOwnProperty.call(e, f);
      });
      if (touched) { edited++; }
    });

    var future = pjIsFuture();
    var lines = [(future ? 'これからの案件' : '過去案件')
                 + 'を「' + office + '」の案件として取り込みます。', ''];
    lines.push(edited ? '・この画面で直した ' + edited + ' 件は、直した内容で入ります'
                      : '・この画面では中身を直していません');
    if (skipped) { lines.push('・「取り込まない」にした ' + skipped + ' 件は入れません'); }
    if (future) {
      lines.push('・案件は「調整中」・未公開・募集するで入ります（スタッフにはまだ見えません）');
      lines.push('・アサイン表に名前のある人は「仮」のアサインで入ります');
    } else {
      lines.push('・案件は「確定」・スタッフに公開済みで入ります');
      lines.push('・アサイン表に名前のある人は「確定」のアサインで入ります');
    }
    lines.push('・同じ案件（日程・コンテンツ・顧客名・集合時間が同じ）は上書きします');
    lines.push('', 'よろしいですか？');
    var msg = lines.join(String.fromCharCode(10));
    if (!confirm(msg)) return;

    // ⚠ 運営人数が空のまま取り込もうとしたら、必ず聞く（2026-08-28 baba要望）。
    //   前は「並んでいる人数」で黙って埋めていたので、書いてある案件と書いていない案件が
    //   混ざったときに気づけなかった。空のまま入れることもできるが、必ず一度確認する。
    if (!pjConfirmEmptyCounts()) return;

    document.getElementById('pjForm').submit();
  }

  /**
   * 運営人数が空の案件があれば知らせる。true＝そのまま進めてよい。
   * ⚠ 空のまま入れると、サーバー側で「仮」の人数が入る（2026-09-09 baba決定）。
   *   出し方の正本＝App\Support\RequiredCountEstimate。ここに計算を書き写さない。
   */
  function pjConfirmEmptyCounts() {
    var empty = [];
    document.querySelectorAll('#pjBody tr').forEach(function (tr) {
      var skip = tr.querySelector('[data-f="skip"]');
      if (skip && !skip.checked) return;                    // 取り込まない件は数えない
      if (tr.classList.contains('row-ng')) return;           // エラーの件はもともと入らない
      var count = tr.querySelector('[data-f="count"]');
      if (count && count.value.trim() === '') {
        var name = tr.querySelector('[data-f="name"]');
        empty.push((name ? name.value : '') || tr.cells[0].textContent);
      }
    });
    if (empty.length === 0) return true;

    var head = empty.slice(0, 10).map(function (n) { return '・' + n; });
    if (empty.length > 10) { head.push('・ほか ' + (empty.length - 10) + ' 件'); }
    return confirm([
      '⚠ 運営人数が空の案件が ' + empty.length + ' 件あります。',
      '',
      head.join(String.fromCharCode(10)),
      '',
      'このまま取り込むと、参加人数とコンテンツから「仮」の人数を入れます',
      '（案件一覧に「仮」と出ます。決まったら本当の人数に直してください）。',
      '入れた人数は、取り込んだあとのメッセージに出します。',
      '',
      '表の「運営人数」に入れてから取り込むこともできます。',
      'このまま取り込みますか？',
    ].join(String.fromCharCode(10)));
  }

  // ファイルを選んだら、その場で中身を出す。
  document.getElementById('pjFile').addEventListener('change', function () {
    pjReadAndPreview(this.files[0]);
  });

  // ドラッグ＆ドロップ
  (function () {
    var drop = document.getElementById('pjDrop');
    var input = document.getElementById('pjFile');
    if (!drop || !input) return;
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag'); });
    });
    drop.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        pjReadAndPreview(input.files[0]);
      }
    });
  })();

  // 受信箱から開いたときは、押さなくてもすぐ差分を出す（毎朝ひと目で見られるように）。
  if (pjSyncValue() !== '') { pjPost(''); }
</script>
@endverbatim
@endpush
