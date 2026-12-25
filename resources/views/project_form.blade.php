@extends('layouts.app')
@section('title', '案件登録 / 編集')
@section('h1', '案件の登録 / 編集')
@php($active = 'project_form')

@push('head')
@verbatim
<style>
    /* 案件登録/編集モック専用スタイル */

    /* セクション見出し */
    .sec-title {
      font-size: 13px; font-weight: 700; color: var(--brand-dark);
      margin: 4px 0 14px; padding-bottom: 6px; border-bottom: 2px solid var(--brand-soft);
    }
    .panel + .panel { margin-top: 20px; }

    /* 複数選べる欄（音響機材・移動車両）。2026-08-25 baba要望 */
    .multi-pick { display: flex; flex-wrap: wrap; gap: 6px 12px; padding: 8px 10px;
      border: 1px solid var(--line); border-radius: 8px; background: #fff; }
    .multi-pick label { display: inline-flex; align-items: center; gap: 5px;
      font-size: 13px; font-weight: 500; cursor: pointer; white-space: nowrap; }
    .multi-pick input { margin: 0; }
    .multi-pick .none { color: var(--muted); font-size: 12.5px; }

    /* フォームを2カラムに（共通の .form-grid を利用しつつ全幅指定を追加） */
    .form-grid { row-gap: 4px; }
    .form-grid .full { grid-column: 1 / -1; }

    /* 短い項目を横3列・4列に並べる */
    .triple { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 18px; align-items: start; }
    .quad { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 18px; align-items: start; }
    .triple .form-row, .quad .form-row { margin-bottom: 0; }

    /* 屋内外などの横並びラジオ */
    .radio-row { display: flex; gap: 18px; padding-top: 4px; }
    .radio-row label { font-weight: 400; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
    .check-row { display: flex; align-items: center; gap: 8px; padding-top: 6px; }
    .check-row label { font-weight: 400; cursor: pointer; }

    /* 現場種別の自動判定ヒント */
    .auto-hint {
      background: var(--brand-soft); border: 1px solid #e6cdb8; color: var(--brand-dark);
      border-radius: 8px; padding: 8px 12px; font-size: 12.5px; margin-top: 6px;
      display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    }
    .auto-hint b { font-weight: 700; }
    .auto-hint a { font-weight: 600; cursor: pointer; }

    /* 日程種別の展開ボックス */
    .sub-msg { font-size: 12.5px; color: var(--muted); padding-top: 8px; }
    .expand-box {
      display: none; margin-top: 12px; padding: 14px;
      background: #faf6ee; border: 1px dashed var(--line); border-radius: 10px;
    }
    .expand-box.open { display: block; }

    /* （ARENA時に欄を隠す機能は baba要望で廃止。欄は常に表示し、専用パネル arenaBox だけ追加で出す） */

    /* 退避中（いまは表示中。隠したいときは display: block を display: none に戻す） */
    .parked { display: block; }

    /* セールス担当（自動表示） */
    .readonly-field {
      padding: 9px 11px; background: #f3ece0; border: 1px solid var(--line);
      border-radius: 8px; font-size: 14px; color: var(--muted);
    }

    /* アサイン表からの貼り付け（2026-08-27） */
    .paste-panel { margin: 0 0 16px; }
    .paste-toggle {
      background: #fff; border: 1px solid var(--line); border-radius: 10px;
      padding: 10px 14px; font-size: 13px; cursor: pointer; font-family: inherit; color: var(--ink);
    }
    .paste-toggle:hover { background: #f7f4ee; }
    #pasteBox {
      margin-top: 10px; border: 1px solid var(--line); border-radius: 10px;
      padding: 14px 16px; background: #fbf8f3;
    }
    .paste-lead { font-size: 12.5px; color: #6b5c49; line-height: 1.8; margin: 0 0 10px; }
    .paste-lead b { color: var(--ink); }
    .paste-row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 8px; }
    .paste-row input[type="month"] {
      border: 1px solid var(--line); border-radius: 6px; padding: 5px 8px; font-family: inherit; font-size: 13px;
    }
    #pasteText {
      width: 100%; box-sizing: border-box; min-height: 130px; margin-top: 8px;
      border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px;
      font-family: ui-monospace, Consolas, monospace; font-size: 12px; line-height: 1.6;
    }
    #pasteMsg { font-size: 12.5px; line-height: 1.8; margin-top: 10px; }
    #pasteMsg .ok { color: #166534; }
    #pasteMsg .ng { color: #b91c1c; }
    #pasteMsg .warn { color: #8a5a10; }

    /* 「▼ 社員と同じ時間を入れる」ボタン（スタッフの集合・解散） */
    .btn-same-time {
      width: 100%; padding: 9px 11px; cursor: pointer;
      background: #fff; border: 1px solid var(--line); border-radius: 8px;
      font-size: 14px; color: var(--ink);
    }
    .btn-same-time:hover { background: #f7f4ee; }

    /* 下部アクションバー */
    .form-actions {
      position: sticky; bottom: 0;
      background: var(--panel); border: 1px solid var(--line); border-radius: 12px;
      box-shadow: 0 -2px 12px rgba(16,24,40,0.06);
      padding: 14px 20px; margin-top: 20px;
      display: flex; align-items: center; gap: 12px;
    }
    .form-actions .spacer { flex: 1; }

    /* 切替タブ（1件ずつ / CSV取込） */
    .mode-tabs { display: flex; gap: 6px; margin-bottom: 20px; }
    .mode-tabs a {
      padding: 9px 18px; border: 1px solid var(--line); border-radius: 8px;
      background: #fff; color: var(--muted); font-size: 13.5px; font-weight: 600;
    }
    .mode-tabs a:hover { background: #f3ece0; text-decoration: none; }
    .mode-tabs a.active { background: var(--brand-fill); border-color: var(--brand); color: #fff; }

    /* コンテンツのタグ入力（検索付き複数選択） */
    .tag-input { position: relative; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: #fff; }
    .tag-input .tag { background: var(--brand-soft); color: var(--brand-dark); border-radius: 999px; padding: 3px 10px; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; }
    .tag-input .tag b { cursor: pointer; }
    .tag-input input { border: none; outline: none; flex: 1; min-width: 140px; font-size: 14px; font-family: inherit; padding: 4px; }
    .suggest { display: none; position: absolute; left: 0; right: 0; top: 100%; z-index: 20; background: #fff; border: 1px solid var(--line); border-radius: 8px; box-shadow: var(--shadow); max-height: 220px; overflow-y: auto; margin-top: 4px; }
    .suggest.open { display: block; }
    .suggest .item { padding: 8px 12px; cursor: pointer; font-size: 13.5px; }
    .suggest .item:hover { background: var(--brand-soft); }
    .suggest .add-new { color: var(--brand-ink); font-weight: 600; }
    .suggest .add-new-note { display: block; color: #6b7280; font-weight: 400; font-size: 11.5px; margin-top: 2px; }
    /* 「この案件だけで使う」を選んだコンテンツ＝タグに小さく印を付けて区別する */
    .tag .oneoff-mark {
      display: inline-block; margin-left: 5px; padding: 0 4px; border-radius: 4px;
      background: #fde68a; color: #7a5200; border: 1px solid #e0b84a;
      font-size: 10px; font-weight: 700; vertical-align: 1px;
    }

    /* ===== M-2 入力必須の3段階色分け ===== */
    /* 凡例 */
    .req-legend {
      display: flex; gap: 18px; flex-wrap: wrap; align-items: center;
      background: #faf6ee; border: 1px solid var(--line); border-radius: 10px;
      padding: 10px 14px; margin-bottom: 18px; font-size: 12.5px; color: var(--brand-dark);
    }
    .req-legend .lg { display: inline-flex; align-items: center; gap: 7px; }
    .req-legend .sw { width: 16px; height: 16px; border-radius: 4px; border: 1px solid var(--line); }
    .req-legend .sw { border-width: 2px; }
    .req-legend .sw.red { background: #fcd6d6; border-color: var(--danger); }
    .req-legend .sw.yellow { background: #fbe3b6; border-color: var(--warn); }
    .req-legend .sw.white { background: #fff; border-color: var(--line); }

    /* フィールドの状態色（input/select/textarea/タグ枠に付与）＝目立つように強め */
    .need-red { border: 2px solid var(--danger) !important; background: #fcd6d6 !important; box-shadow: 0 0 0 3px rgba(220,38,38,.18) !important; }
    .need-yellow { border: 2px solid var(--warn) !important; background: #fbe3b6 !important; box-shadow: 0 0 0 3px rgba(217,119,6,.15) !important; }

    /* ラベル横の必須／後で必要マーク */
    .req-mark { font-size: 11px; font-weight: 700; padding: 1px 7px; border-radius: 999px; margin-left: 6px; vertical-align: middle; }
    .req-mark.red { background: var(--danger-soft); color: #b91c1c; }
    .req-mark.yellow { background: var(--warn-soft); color: #b45309; }

    /* 未定チェックの行 */
    .tbd-row { display: flex; align-items: center; gap: 6px; margin-top: 7px; font-size: 12.5px; color: var(--muted); }
    .tbd-row label { font-weight: 400; cursor: pointer; }
    /* 未定にした欄（休み中）を分かりやすく薄く */
    [data-need]:disabled { opacity: .6; }
    .contentBox-tbd { opacity: .6; }

    /* 運動会のときの注意（種目を備考へ）＝赤太文字で目立たせる */
    .undokai-note {
      color: var(--danger); font-weight: 800; font-size: 14px; line-height: 1.6;
      background: #fde8e8; border: 2px solid var(--danger); border-radius: 10px;
      padding: 10px 14px; margin-bottom: 14px;
    }
    .undokai-note u { text-underline-offset: 2px; }

    /* M-7 危険日ヒント（開催日の下） */
    .danger-hint { margin-top: 8px; font-size: 12.5px; line-height: 1.6; padding: 8px 11px; border-radius: 8px;
      background: var(--brand-soft); border: 1px solid var(--line); color: var(--muted); }
    .danger-hint.warn { background: #fde8e8; border-color: var(--danger); color: #b91c1c; font-weight: 600; }
    .danger-hint .dh-reasons { margin: 4px 0 0; padding-left: 18px; font-weight: 600; }
    /* 開催日の曜日（日付の右）。土＝青・日＝赤で、平日と一目で区別できるようにする。 */
    .dow-badge { font-size: 13px; font-weight: 700; padding: 3px 9px; border-radius: 999px;
                 background: #f1f0ee; color: #4b4540; white-space: nowrap; }
    .dow-badge.sat { background: #e6f0fb; color: #1d4ed8; }
    .dow-badge.sun { background: #fdeaea; color: #b91c1c; }

    /* ===== スマホ（狭い画面）で案件を登録できるようにする =====
       この画面はPC前提で作ってあり、入力欄が横2列・短い欄はさらに横3〜4列に
       並ぶため、スマホでは1つ1つの欄が細くなりすぎて入力できなかった。
       狭いときは全部を縦1列に落とし、下の操作バーも押しやすい形に変える。 */
    @media (max-width: 720px) {
      /* 入力欄はすべて縦1列に。横に細く並ぶより、縦に長いほうがスマホでは扱いやすい。 */
      .form-grid { grid-template-columns: 1fr; }
      .triple { grid-template-columns: 1fr; gap: 0; }
      /* 時刻・人数などの短い欄だけは2列。1列にすると縦に長くなりすぎるため。 */
      .quad { grid-template-columns: 1fr 1fr; gap: 0 12px; }
      .triple .form-row, .quad .form-row { margin-bottom: 16px; }

      /* iPhoneは文字が16px未満の入力欄をタップすると勝手に拡大するので、
         スマホのときだけ16pxにして拡大を止める（拡大されると位置がずれて操作しづらい）。 */
      .form-row input[type="text"],
      .form-row input[type="number"],
      .form-row input[type="date"],
      .form-row input[type="time"],
      .form-row input[type="email"],
      .form-row select,
      .form-row textarea,
      .tag-input input { font-size: 16px; }

      /* 下の操作バー：横一列だとボタンがはみ出すので、縦積みで全幅にする。
         スマホでは画面に貼り付け（sticky）をやめてフォームの最後に置く。
         ボタン3〜4個を縦に並べると画面の1/3が埋まり、入力欄が隠れてしまうため。
         並びは上から「キャンセル →（次の日程）→ 下書き → 確定」。
         画面の一番下＝指が当たりやすい位置に「確定」を置く。
         うっかり触っても、消えてしまうキャンセルより保存のほうが安全なため。 */
      .form-actions {
        position: static;
        flex-direction: column; align-items: stretch; gap: 8px;
        padding: 12px 14px;
      }
      .form-actions .spacer { display: none; }
      .form-actions .btn { width: 100%; text-align: center; padding: 13px 16px; }

      /* 切替タブ（1件ずつ / CSV取込）は2つで折り返せるように */
      .mode-tabs { flex-wrap: wrap; }
      .mode-tabs a { flex: 1; text-align: center; }

      /* 横並びのラジオ・凡例は折り返す */
      .radio-row { flex-wrap: wrap; gap: 10px 18px; }
      .req-legend { gap: 8px 14px; padding: 10px 12px; }
    }

    /* =========================================================================
       黒ベース（ダークモード）用の色の上書き。
       この画面は入力欄や説明の帯を白・生成りで直に書いているので、黒地だと読めない。
       共通の変数（--panel / --ink / --muted / --line）に読み替えるだけで、形は変えない。
       赤（必須）・黄（後で必要）などの意味の色は残したまま、暗い面＋明るい文字にする。
       ========================================================================= */
    /* 白い面の欄・帯 */
    html[data-theme="dark"] .multi-pick { background: var(--surface-2); }
    html[data-theme="dark"] .auto-hint { border-color: var(--warn-line); }
    html[data-theme="dark"] .expand-box { background: var(--surface-2); }
    html[data-theme="dark"] .readonly-field { background: var(--surface-2); }

    /* アサイン表からの貼り付け */
    html[data-theme="dark"] .paste-toggle { background: var(--surface-3); }
    html[data-theme="dark"] .paste-toggle:hover { background: var(--surface-hover); }
    html[data-theme="dark"] #pasteBox { background: var(--surface-2); }
    html[data-theme="dark"] .paste-lead { color: var(--muted); }
    html[data-theme="dark"] .paste-row input[type="month"],
    html[data-theme="dark"] #pasteText { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] #pasteMsg .ok { color: var(--ok-ink); }
    html[data-theme="dark"] #pasteMsg .ng { color: var(--danger-ink); }
    html[data-theme="dark"] #pasteMsg .warn { color: var(--warn-ink); }

    /* ボタン・タブ */
    html[data-theme="dark"] .btn-same-time { background: var(--surface-3); }
    html[data-theme="dark"] .btn-same-time:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .mode-tabs a { background: var(--panel); }
    html[data-theme="dark"] .mode-tabs a:hover { background: var(--surface-3); }
    html[data-theme="dark"] .mode-tabs a.active { color: #ffffff; }

    /* コンテンツのタグ入力と候補リスト */
    html[data-theme="dark"] .tag-input { background: var(--surface-2); }
    html[data-theme="dark"] .tag-input input { background: transparent; color: var(--ink); }
    html[data-theme="dark"] .suggest { background: var(--panel); }
    html[data-theme="dark"] .suggest .add-new-note { color: var(--muted); }
    html[data-theme="dark"] .tag .oneoff-mark { background: var(--warn-soft); color: var(--warn-ink); border-color: var(--warn-line); }

    /* 入力必須の3段階（赤＝いま必須／黄＝後で必要／白＝任意） */
    html[data-theme="dark"] .req-legend { background: var(--surface-2); }
    html[data-theme="dark"] .req-legend .sw.red { background: var(--danger-soft); }
    html[data-theme="dark"] .req-legend .sw.yellow { background: var(--warn-soft); }
    html[data-theme="dark"] .req-legend .sw.white { background: var(--panel); }
    html[data-theme="dark"] .need-red { background: var(--danger-soft) !important; }
    html[data-theme="dark"] .need-yellow { background: var(--warn-soft) !important; }
    html[data-theme="dark"] .req-mark.red { color: var(--danger-ink); }
    html[data-theme="dark"] .req-mark.yellow { color: var(--warn-ink); }

    /* 注意書き・危険日ヒント・曜日バッジ */
    html[data-theme="dark"] .undokai-note { background: var(--danger-soft); color: var(--danger-ink); }
    html[data-theme="dark"] .danger-hint.warn { background: var(--danger-soft); color: var(--danger-ink); }
    html[data-theme="dark"] .dow-badge { background: var(--chip-bg); color: var(--chip-ink); }
    html[data-theme="dark"] .dow-badge.sat { background: var(--info-soft); color: var(--info-ink); }
    html[data-theme="dark"] .dow-badge.sun { background: var(--danger-soft); color: var(--danger-ink); }

    /* HTMLに直接書かれた色（style="..."）は、ふつうのCSSでは上書きできないので
       「その色を含むもの」を名指しして !important で読み替える。
       黒のときだけに効かせるので、いまの明るい画面の見た目は変わらない。 */
    html[data-theme="dark"] [style*="#f0fdf4"] { background: var(--ok-soft) !important; border-color: var(--ok-line) !important; color: var(--ok-ink) !important; }  /* 保存できたときの緑の帯 */
    html[data-theme="dark"] [style*="#eef6ff"] { background: var(--info-soft) !important; border-color: #2b4b66 !important; color: var(--info-ink) !important; }  /* お知らせの青い帯 */
    html[data-theme="dark"] [style*="#fff7e6"] { background: var(--warn-soft) !important; border-color: var(--warn-line) !important; color: var(--warn-ink) !important; }  /* CSVから引き継いだときの黄色い帯 */
</style>
@endverbatim
@endpush

@section('content')
{{-- 保存を断られて戻ってきたとき（2026-12-14 小沼さん「確定を押したら画面が読み直されて入力が消えた」）。
     ⚠ これまでは理由を出さず、打ち込んだ内容も捨てて開き直していた＝黙って保存されない状態だった。
     理由をここに出し、打ち込んだ内容は下の restoreOldInput() で戻す。 --}}
@if ($errors->any())
<div id="saveErrorBox" class="mock-note" style="background:#fef2f2;border:2px solid #dc2626;color:#991b1b;font-weight:600;">
  ⚠ <b>まだ保存されていません。</b>次の理由で保存できませんでした。打ち込んだ内容は残してあるので、直してからもう一度「確定」を押してください。
  <ul style="margin:6px 0 0 18px;">
    @foreach ($errors->all() as $msg)
      <li>{{ $msg }}</li>
    @endforeach
  </ul>
</div>
@endif
@include('partials.sf_changes', ['sfcFrom' => 'form', 'sfcBackId' => $editProject['id'] ?? null])
<form id="projForm" method="POST" action="/project-form">
@csrf
@if (!empty($returnTo))
  {{-- 「カレンダーとフォルダの確認」から来たとき：保存したらその一覧に戻る（2026-12-21） --}}
  <input type="hidden" name="return_to" value="{{ $returnTo }}">
  <div style="background:#eef6ff;border:1px solid #bcd6f5;color:#1d4e89;border-radius:10px;padding:9px 14px;font-size:13px;margin:0 0 12px;">📋 直して「保存」を押すと、<b>カレンダーとフォルダの確認</b>の一覧に戻ります。<a href="{{ $returnTo }}">直さずに戻る</a></div>
@endif
<input type="hidden" name="content_names" id="contentNamesField">
{{-- 「この案件だけで使う」を選んだコンテンツ名。ここに入っている名前は台帳に登録しない。 --}}
<input type="hidden" name="oneoff_content_names" id="oneoffNamesField">
<input type="hidden" name="intent" id="intentField">
{{-- 編集モードのとき、対象の案件IDを一緒に送る（来ていれば store() は上書き更新する） --}}
<input type="hidden" name="project_id" id="projectIdField" value="{{ $editProject['id'] ?? '' }}">
{{-- 保存の知らせ（新しく登録した直後・「同じ内容で次の日程」のあと＝どちらもこの画面に戻る・2026-12-21）。 --}}
@if (session('status'))
<div class="mock-note" id="pfSavedNote" style="background:var(--ok-soft, #f0fdf4); border-color:var(--ok-line, #bbe7c8); color:var(--ok-ink, #166534);">✓ {{ session('status') }}</div>
@endif
@if(!empty($sfDraft))
{{-- SFの受信箱の「✏ 編集」で開いたとき（2026-12-04 小沼さん・正本＝App\Support\SfInboxDraft）。
     「保存」しても案件は作らない。直した内容を受信箱の商談にとっておくだけ（受信箱は「取り込み待ち」のまま）。
     案件ができるのは、受信箱で「案件として登録」を押したとき。やめて戻れば何も変わらない。 --}}
<input type="hidden" name="sf_item_id" value="{{ $sfDraft['item_id'] }}">
<input type="hidden" name="sf_from" value="{{ $sfDraft['from'] }}">
<div class="mock-note" id="sfDraftNote" style="background:#eef2ff;border-color:#c7d2fe;color:#3730a3;">
  📨 <b>Salesforceの商談『{{ $sfDraft['name'] !== '' ? $sfDraft['name'] : '（商談名なし）' }}』の下書きを直しています</b>（<b>保存しても案件はまだできません</b>）。<br>
  {{ !empty($sfDraft['has_edits']) ? '前に直して保存した内容' : 'Salesforceの値' }}が入っています。どの欄も直せます。「保存」を押すと直した内容を受信箱にとっておき、受信箱に戻ります。<br>
  そのあと受信箱で<b>「案件として登録」</b>を押すと、この内容で案件ができます（カレンダー・ドライブのフォルダも、チェックがあればこの内容で作ります）。保存せずに戻れば、何も変わりません。
  @if (!empty($sfDraft['warnings']))
    <ul style="margin:6px 0 0; padding-left:18px; font-size:12.5px;">
      @foreach ($sfDraft['warnings'] as $w)<li>{{ $w }}</li>@endforeach
    </ul>
  @endif
</div>
@elseif(!empty($copyFrom) && !empty($copyFrom['subType']))
{{-- 本番案件から「予備日・リハ日・前日設営」を作るとき（2026-09-28 baba要望）。
     何を引き継いで何を空にするかは App\Support\SubDateProject が正本。ここは案内文だけ。 --}}
<div class="mock-note" style="background:#fff7e6;border-color:#f0d9a8;color:#92400e;">
  🗓 本番案件「{{ $copyFrom['name'] }}」（{{ $copyFrom['id'] }}）の<b>{{ $copyFrom['subType'] }}</b>を作ります。元の本番案件は変わりません。<br>
  <b>顧客・会場・コンテンツはそのまま引き継いでいます。</b>
  <b>開催日・時間・人数は空</b>にしてあります（本番とは別ものなので、必ず入れ直してください）。
  アサインした人は引き継ぎません。<br>
  「{{ $copyFrom['subType'] }}として登録する」と「紐づく本番案件」は、すでに入った状態になっています。
</div>
@elseif(!empty($copyFrom))
{{-- 複製で開いたとき。project_id は空なので「確定」で新しい案件として登録される（元の案件は変わらない）。 --}}
<div class="mock-note" style="background:#f0fdf4;border-color:#bbe7c8;color:#166534;">
  ⧉ 案件「{{ $copyFrom['name'] }}」（{{ $copyFrom['id'] }}）をもとに<b>新しい案件を作ります</b>。元の案件は変わりません。<br>
  <b>開催日</b>は空にしてあります（同じ日で二重に登録しないため）。<b>運営シートURL</b>も空です。必要なところを直して「確定」を押してください。
</div>
@elseif(!empty($editProject))
<div class="mock-note" style="background:#eef6ff;border-color:#bcd8f0;color:#1d4ed8;">
  ✎ 既存案件「{{ $editProject['id'] }}」を編集しています。内容を直して「確定」を押すと、この案件に上書き保存されます。
  {{-- SFから登録した案件だけ、SFの商談へのボタン＋どの商談から来たかの一文（2026-11-20 小沼さん：目立たせる）。
       URL・商談名は App\Support\SfOpportunityLink で作る。つなぎ先（URL）が未設定なら、ボタンだけ出さない。 --}}
  @if (!empty($sfOpportunity))
    <div style="margin-top:8px; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
      @if (!empty($sfOpportunity['url']))
        <a href="{{ $sfOpportunity['url'] }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; padding:6px 14px; border:2px solid #1d4ed8; border-radius:8px; background:#fff; color:#1d4ed8; font-weight:700; text-decoration:none;">🔗 Salesforceの商談を開く</a>
      @endif
      <span>この案件はSalesforceの商談『{{ $sfOpportunity['name'] ?? '（商談名なし）' }}』から登録しました</span>
    </div>
  @endif
  {{-- 案件のドライブのフォルダ（2026-12-04 小沼さん・もとはGAS）。正本＝App\Support\ProjectDriveFolder。
       もう作ってあれば「開く」だけ（2つ作らない）。まだなら、押してよい人・ドライブを許可ずみの人にだけ「作る」を出す。
       ドライブを足す前にGoogleと連携した人には、連携し直す入口を出す（連携が済むとこの画面に戻る）。 --}}
  @if (!empty($driveFolder))
    <div style="margin-top:8px; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
      @if (!empty($driveFolder['url']))
        <a href="{{ $driveFolder['url'] }}" target="_blank" rel="noopener noreferrer" style="display:inline-block; padding:6px 14px; border:2px solid #15803d; border-radius:8px; background:#fff; color:#15803d; font-weight:700; text-decoration:none;">📁 ドライブのフォルダを開く</a>
        {{-- ゴミ箱に入った・消えたフォルダに気づく（2026-12-21 小沼さん）。開いたあとに1回だけ調べて、ここに出す（下の pfDriveCheck）。
             ⚠ ここも projForm の中＝「作り直す」のフォームは外（driveForgetForm）に置き、ボタンは form= で送る。 --}}
        @if (!empty($driveFolder['allowed']) && !empty($driveFolder['canCreate']))
          <span id="pfDriveCheck" style="display:none;"></span>
        @endif
      @elseif (!empty($driveFolder['allowed']) && !empty($driveFolder['canCreate']))
        {{-- ⚠ ここは案件フォーム（projForm）の中。<form> を入れ子にすると、ブラウザは内側の </form> で
             案件フォームまで閉じてしまい、これより下の欄（開催日・運営人数など）が「確定」で送られなくなる
             （2026-12-04〜12-14 に実際に起きた）。フォーム本体は projForm の外（下の driveFolderForm）に置き、
             ボタンは form="driveFolderForm" でそちらを送る。 --}}
        <button type="submit" form="driveFolderForm" class="btn" style="padding:6px 14px; border:2px solid #15803d; color:#15803d; font-weight:700;">📁 ドライブのフォルダを作る</button>
        <span style="font-size:12px;">あなたのGoogle名義で作ります（コンテンツの親フォルダの中に作り、ひな形をコピー）</span>
      @elseif (!empty($driveFolder['allowed']) && !empty($driveFolder['configured']))
        <a href="/google-calendar/connect?back={{ urlencode('/project-form?project='.$driveFolder['id']) }}" style="font-size:12px;">📁 フォルダも作るには、Googleと連携し直してください</a>
      @endif
      @if (session('drive_status'))
        <span style="color:#15803d; font-weight:700;">{{ session('drive_status') }}</span>
      @endif
      @if (session('drive_error'))
        <span style="color:#dc2626; font-weight:700;">{{ session('drive_error') }}</span>
      @endif
    </div>
  @endif
  {{-- 「📅 カレンダーに登録」（2026-12-21 小沼さん）。マイページと同じ部品（partials/project_calendar_js）を下で読み込み、ここに出す。
       登録できない理由（日付が無い・拠点のカレンダー未設定など）はボタンの代わりに一言で出る。 --}}
  @if (!empty($projectCal))
    <div style="margin-top:6px;" id="pfCalBox"></div>
  @endif
  {{-- 案件のキャンセル（2026-11-11 小沼さん要望）。ほかの画面から案件を開くとここに来るので、ここで完結させる。
       保存先は案件一覧の「✖ キャンセル」と同じ POST /projects/cancel（拠点チェック・編集履歴もそちらと同じ）。 --}}
  <div style="margin-top:6px;">
    @if (!empty($editProject['is_cancelled']))
      <b style="color:#dc2626;">この案件はキャンセルになっています。</b>
      <button type="button" class="btn" style="padding:2px 10px;" onclick="pfSetCancelled(false)">↩ 実施に戻す</button>
    @else
      <button type="button" class="btn" style="padding:2px 10px;color:#dc2626;border-color:#f3b4b4;" onclick="pfSetCancelled(true)"
              title="中止になった案件に印を付けます（記録は消しません）">✖ この案件をキャンセルにする</button>
    @endif
  </div>
  <script>
    function pfSetCancelled(next) {
      if (next && !confirm('この案件をキャンセルにします。\nイベント数に数えなくなり、アサインの画面とスタッフの画面からも見えなくなります。\n（記録は消えません。あとで戻せます）')) return;
      fetch('/projects/cancel', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ id: @json($editProject['id']), cancelled: next })
      })
      .then(r => r.json().catch(() => ({})).then(j => { if (!r.ok) throw new Error(j.message || 'save failed'); }))
      .then(() => location.reload())
      .catch(e => alert(e.message && e.message !== 'save failed' ? e.message : 'キャンセルの保存に失敗しました。もう一度お試しください。'));
    }
  </script>
  @if (($editProject['date_type'] ?? '本番') === '本番')
    {{-- 本番案件を編集しているときだけ、ここから枝分かれの日程を作れるようにする（2026-09-28 baba要望）。
         ⚠ 実際の作り方が「まず本番を登録 → あとから予備日を足す」なので、入口を本番案件の側に置く。 --}}
    <div style="margin-top:6px;">
      この本番案件から作る：
      @foreach (\App\Support\SubDateProject::TYPES as $t)
        <a class="btn" style="padding:2px 10px;margin-right:4px;"
           href="/project-form?copy={{ urlencode($editProject['id']) }}&sub={{ urlencode($t) }}"
           title="この本番案件の{{ $t }}を作ります（顧客・会場・コンテンツは引き継ぎ、開催日・時間・人数は空になります）">🗓 {{ $t }}</a>
      @endforeach
    </div>
  @endif
</div>
@endif
{{-- CSV取込のエラー行から来たときの案内（JSで表示）。 --}}
<div class="mock-note" id="csvPrefillNote" style="display:none;background:#fff7e6;border-color:#f0d9a8;color:#b45309;"></div>

{{-- アサイン表からコピーして貼り付け（2026-08-27 baba要望）。
     「アサイン表の一部だけをECSに足したい」ときの入口。ファイルに落とさなくてよい。
     ⚠ 読み取りはサーバー（POST /project-form/paste）にやらせる＝一括取込とまったく同じ道を通す。
       画面にもう1つ読み取りを書くと、片方だけ直して食い違う（この取込で何度も踏んでいる事故）。 --}}
<div class="paste-panel">
  <button type="button" class="paste-toggle" id="pasteToggle" onclick="togglePasteBox()">
    📋 アサイン表からコピーして貼り付ける（1件ぶん）
  </button>
  <div id="pasteBox" style="display:none;">
    <p class="paste-lead">
      スプレッドシートでアサイン表の<b>1案件ぶんのかたまり（縦1列ぶん）</b>を選んでコピーし、下に貼り付けて
      <b>「読み込む」</b>を押すと、下の各欄が埋まります。<br>
      <b>この時点では登録されません。</b>中身を見て直してから、いちばん下の「確定」を押してください。
    </p>
    <div class="paste-row">
      <label for="pasteMonth"><b>何年何月ぶんか</b></label>
      <input type="month" id="pasteMonth" value="{{ now()->format('Y-m') }}">
      <span class="muted" style="font-size:11.5px;">※ アサイン表の日程には<b>年が書かれていない</b>ので、ここで決めます。</span>
    </div>
    <textarea id="pasteText" placeholder="ここに貼り付け（Ctrl+V）"></textarea>
    <div class="paste-row">
      <button type="button" class="btn primary" onclick="pasteRead()">読み込む</button>
      <button type="button" class="btn" onclick="togglePasteBox()">閉じる</button>
    </div>
    <div id="pasteMsg"></div>
  </div>
</div>
@verbatim
      <!-- 1件ずつ / CSV取込 の切替タブ -->
      <div class="mode-tabs">
        <a class="active" href="/project-form">✎ 1件ずつ入力</a>
        <a href="/project-import">⬆ CSVで一括取込</a>
      </div>

      <div class="mock-note">このフォームは新規登録と既存案件の編集で共通です。「確定」または「下書きとして保存」を押すと、実際にデータベースへ保存されます。一覧の「編集」から開くと、登録済みの内容が各欄に入った状態で開きます。</div>

      <!-- サンプル入力（動きの確認用） -->
      <p class="muted" style="font-size:12.5px; margin:0 0 16px;">
        動きを確認したい場合は
        <a onclick="loadFormSample()" style="cursor:pointer; font-weight:600;">サンプルで入力してみる</a>
        を押すと、見本の内容が各欄に入ります（危険日になる日付を入れているので、保存時に警告が出ます）。
      </p>

      <!-- M-2 入力欄の色の意味（凡例） -->
      <div class="req-legend">
        <span style="font-weight:700;">入力欄の色：</span>
        <span class="lg"><span class="sw red"></span> 赤＝入力必須（まだ空）</span>
        <span class="lg"><span class="sw yellow"></span> 黄＝後で必要（今は未定でOK）</span>
        <span class="lg"><span class="sw white"></span> 白＝入力済み</span>
      </div>

      <!-- ===== 基本情報（アサイン表の並び順に合わせて再構成） ===== -->
      <div class="panel">
        <div class="sec-title">基本情報</div>
        <div class="form-grid">

          <!-- 1. 区分 -->
          <div class="form-row full">
            <label>区分</label>
            <div class="radio-row">
              <label><input type="radio" name="addtl" value="通常案件" onchange="onAddtlChange()"> 通常案件</label>
              <label><input type="radio" name="addtl" value="追加案件" onchange="onAddtlChange()"> 追加案件</label>
            </div>
            <div class="auto-hint" id="addtlNote"></div>
          </div>

          <!-- 1.5 toC ｜ リピート案件（横並び・2026-08-18 baba要望でリピートをここへ移した） -->
          <div class="form-row">
            <label>toC</label>
            <div class="check-row">
              <input type="checkbox" id="isToc" name="is_toc">
              <label for="isToc">toCの案件</label>
            </div>
            <div class="hint">toCの案件のときにチェックします。未チェック＝toB扱い。</div>
          </div>
          <div class="form-row non-arena">
            <label>リピート</label>
            <div class="check-row">
              <input type="checkbox" id="isRepeat" name="is_repeat">
              <label for="isRepeat">リピート案件（過去に実施したことがある）</label>
            </div>
            <div class="hint">過去に同じ内容を実施したことがある案件のときにチェックします。</div>
          </div>

          <!-- 2. 確度（ヨミ） ｜ スタッフ募集（横並び） -->
          <div class="form-row">
            <label>確度（ヨミ）</label>
            <div class="radio-row" style="flex-wrap:wrap;">
              <!-- 初期は「確定」。ほとんどの案件は確定してから登録するため（2026-08-21 baba）。 -->
              <label><input type="radio" name="yomi" value="確定" checked onchange="toggleYomi()"> 確定</label>
              <label><input type="radio" name="yomi" value="Aヨミ" onchange="toggleYomi()"> Aヨミ</label>
              <label><input type="radio" name="yomi" value="Bヨミ" onchange="toggleYomi()"> Bヨミ</label>
              <label><input type="radio" name="yomi" value="Cヨミ" onchange="toggleYomi()"> Cヨミ</label>
            </div>
            <div class="expand-box" id="yomiBox">
              <div class="form-row" style="margin-bottom:0;">
                <label>確定見込み時期（いつ頃決まりそうか）</label>
                <input type="text" name="yomi_expected" placeholder="例）7月上旬　／　7/15のMTGで決定　など">
              </div>
            </div>
          </div>
          <div class="form-row">
            <label>スタッフ募集</label>
            <div class="check-row">
              <input type="checkbox" id="noRecruit" name="noRecruit">
              <label for="noRecruit">募集しない（メンバー募集なし）</label>
            </div>
            <div class="hint">通常は募集します。すでにメンバーが決まっている等で募集が不要なときだけチェックを入れてください。</div>
          </div>

          <!-- 3. 開催日 ｜ 宿泊 -->
          <div class="form-row">
            <label>開催日<span class="req-mark red">必須</span></label>
            <!-- 曜日は日付の右に出す。土日かどうかで動き方が変わるため、選んだ瞬間に分かるように（2026-08-21 baba）。 -->
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
              <!-- ⚠ 欄のどこを押してもカレンダーが開くようにする（2026-07-24 八重さんのご要望
                   「開催日ボタン上、全て反応するようにしてほしい（現状📅マークのみ）」）。
                   ブラウザの既定では、日付の欄は右はしの📅マークを押したときしか開かない。
                   showPicker が無い古いブラウザでは、これまでどおり📅マークで開く（何も壊れない）。 -->
              <input type="date" id="startDate" name="start_date" data-need="req"
                     onclick="if (this.showPicker) { try { this.showPicker(); } catch (e) {} }">
              <span id="startDateDow" class="dow-badge" style="display:none;"></span>
            </div>
            <div class="tbd-row">
              <input type="checkbox" id="dateTbd" name="date_tbd" class="tbd-check" data-tbd-for="startDate" data-memo="dateMemo">
              <label for="dateTbd">日付未定（まだふわっとしている）</label>
            </div>
            <div class="form-row" id="dateMemo" style="display:none; margin-top:8px; margin-bottom:0;">
              <label>いつ頃？</label>
              <input type="text" placeholder="例）7月上旬　／　夏ごろ　／　7月のどこか">
            </div>
            <!-- M-7 危険日（高負荷日）のヒント。開催日を選ぶとその日の混み具合を表示 -->
            <div id="dangerHint" class="danger-hint" style="display:none;"></div>
          </div>
          <div class="form-row non-arena">
            <label>宿泊<span class="req-mark yellow">必須</span></label>
            <!-- 初期は「無」。宿泊ありは少数のため、毎回選び直さなくてよいように（2026-08-21 baba）。 -->
            <select name="lodging" id="lodgingSel" data-need="later" onchange="toggleStayPre()">
              <option value="">未定</option>
              <option selected>無</option>
              <option>前泊有</option>
              <option>一部前泊有</option>
              <option>後泊あり</option>
              <option>前後泊あり</option>
            </select>
          </div>

          <!-- 連日イベント（2026-09-15・FBシート No.16 桑江さん）。
               同じ案件を何日かに分けて開催するとき、ここで日程をまとめて足すと
               1件ずつ登録し直さなくてよい。足した日程は自動で「同じイベント」として結ばれ、
               スタッフ画面に「◯日目／全◯日」と出る。
               2026-10-16 baba要望で開催日のすぐ下へ（「日程種別」も一緒に日付の下へ集めた＝日付まわりの選択を1か所に）。
               ⚠ すぐ下の「日程種別（予備日・リハ日・前日設営）」とは別もの。あちらは本番に付属する日、
                  こちらは**本番そのものが複数日**という意味。
               ⚠ ここは「そのまま出す区間」の中なので、Blade のコメント記号は使えない。 -->
          <div class="form-row full non-arena" id="seriesRow">
            <label>連日イベント</label>
            <div class="check-row">
              <input type="checkbox" id="hasSeries" name="has_series" onchange="toggleSeries()">
              <label for="hasSeries">同じ案件を複数の日程で開催する（連日イベント・リハ日などもまとめて登録）</label>
            </div>
            <div class="sub-msg" id="seriesMsg">チェックしない場合、この案件は <b>1日だけ</b> の開催として登録されます。</div>

            <div class="expand-box" id="seriesBox">
              <div class="hint" style="margin-bottom:8px;">
                上の「開催日」が<b>本番1日目</b>です。ほかの日をここに足してください。<b>リハ日・前日設営・予備日も、種別を選べばここで一緒に登録できます。</b><br>
                集合・解散・人数は<b>空なら1日目と同じ</b>です。日によって違うときだけ入れてください。<br>
                保存すると<b>日程のぶんだけ案件ができ、同じイベントとして結ばれます</b>（コンテンツ・会場などの中身は1日目と同じ内容で入ります）。<br>
                ※ スタッフ画面には「連日イベント（全◯日）」の帯と「全◯日の詳細を見てエントリー」ボタンが出て、<b>全日程に出られる方を優先します</b>と案内します。
              </div>
              <div id="seriesDates"></div>
              <button type="button" class="btn ghost sm" onclick="addSeriesDate()">＋ 日程を足す</button>
            </div>

            <!-- すでにある案件どうしを結ぶ（2026-11-12 小沼さん）。編集で開いた本番の案件にだけ出す。
                 アサイン表の取込などで1日ずつ別々にできた案件を、あとから同じイベントにまとめるための欄。
                 ⚠ 押したその場で保存する（下の「保存」は押さなくてよい）。変わるのは結びつきだけ。 -->
            <div class="expand-box open" id="seriesLinkBox" style="display:none; margin-top:10px;">
              <div style="font-weight:700; margin-bottom:4px;">すでにある案件と結ぶ（連日イベントにまとめる）</div>
              <div class="hint" style="margin-bottom:8px;">
                別々に登録されている<b>同じイベントのほかの日</b>を選んで「＋ 追加」を押し、「結ぶ」を押すと、同じ連日イベントになります。<b>2日以上でも、まとめて選べます。</b><br>
                変わるのは結びつきだけです（時間・人数・アサイン・公開はそのまま）。<b>「結ぶ」を押したその場で保存されます。</b>
              </div>
              <div id="seriesLinkNow" class="sub-msg" style="margin-bottom:6px;"></div>
              <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <select id="seriesLinkSel" style="min-width:260px; max-width:100%;"></select>
                <button type="button" class="btn ghost sm" onclick="seriesPick()">＋ 追加</button>
              </div>
              <div id="seriesLinkPicked" style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px;"></div>
              <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center; margin-top:6px;">
                <button type="button" class="btn ghost sm" onclick="seriesLink(false)">結ぶ</button>
                <button type="button" class="btn ghost sm" id="seriesUnlinkBtn" style="display:none;" onclick="seriesLink(true)">この案件の結びつきを外す</button>
              </div>
              <div id="seriesLinkMsg" class="sub-msg" style="margin-top:6px;"></div>
            </div>
          </div>

          <!-- 日程種別（予備日・リハ日・前日設営）。2026-10-16 baba要望で開催日の下へ移した（もとは「複数案件・配信種別」の下）。 -->
          <div class="form-row full non-arena">
            <label>日程種別</label>
            <div class="check-row">
              <input type="checkbox" id="hasSub" name="has_sub" onchange="toggleSub()">
              <label for="hasSub">予備日・リハ日・前日設営として登録する（本番案件に紐づけます）</label>
            </div>
            <div class="sub-msg" id="subMsg">チェックしない場合、この案件は <b>「本番」</b> として登録されます。</div>

            <div class="expand-box" id="subBox">
              <div class="form-grid">
                <div class="form-row">
                  <label>種別</label>
                  <!-- ⚠ 「前日設営」を足した（2026-09-15・FBシート No.13 桑江さん）。
                       本番の前の日に会場を作りに行く日。人は出るが「回数」には数えない
                       ＝予備日・リハ日と同じ扱いになる。 -->
                  <select name="date_type_sub" id="dateTypeSub">
                    <option>予備日</option>
                    <option>リハ日</option>
                    <option>前日設営</option>
                  </select>
                </div>
                <div class="form-row">
                  <label>紐づく本番案件</label>
                  <!-- 2026-10-16 baba要望：打った文字で絞る・上で入れた企業名と同じ案件を先頭に・今日以降だけ。 -->
                  <input type="text" id="parentSearch" placeholder="企業名・案件名・日付（例 12/29）で探す" oninput="buildParentOptions()" style="margin-bottom:6px;">
                  <select name="parent_project_id" id="parentProject">
                    <option value="">（選択してください）</option>
                  </select>
                  <label style="display:inline-flex; gap:4px; align-items:center; font-weight:400; font-size:12px; margin-top:4px;">
                    <input type="checkbox" id="parentShowPast" onchange="buildParentOptions()"> 終わった案件も出す
                  </label>
                </div>
              </div>
              <div class="hint">※ 予備日・リハ日・前日設営は「回数」には数えませんが、連勤チェックには含めます（設計書 11章F）。チェックすると、保存後に同じ内容で次の日程を追加できます。</div>
            </div>
          </div>

          <!-- 前泊の集合時間（2026-09-15・FBシート No.14）。
               ⚠ 当日の集合時間とは別もの。前泊ありを選んだときだけ出す
                  （前泊なしの案件に空欄が並ぶと、入れ忘れなのか不要なのか分からなくなるため）。
               ⚠ ここは「そのまま出す区間」の中なので、Blade のコメント記号は使えない。 -->
          <div class="form-row non-arena" id="stayPreRow" style="display:none;">
            <label>前泊の集合時間</label>
            <input type="text" name="stay_pre_meet_time" id="stayPreMeetTime"
                   placeholder="例）前日 18:00　／　前日 東京駅 17:30">
            <div class="hint">※ <b>前の日</b>に集まる時間です。当日の集合時間は下の「当日の時間」で入れてください。</div>
          </div>

          <!-- 4. 案件名（コンテンツ） -->
          <div class="form-row full">
            <label>案件名（コンテンツ）<span class="req-mark red">必須</span></label>
            <div class="tag-input" id="contentBox" data-need="req">
              <span class="tags" id="contentTags"></span>
              <input type="text" id="contentSearch" placeholder="入力して検索（複数選べます）" autocomplete="off">
              <div class="suggest" id="contentSuggest"></div>
            </div>
            <div class="hint">複数のコンテンツを行う場合は続けて選べます。一覧にないものは入力して「＋追加」。選んだコンテンツが案件名になります。</div>
            <div class="tbd-row">
              <input type="checkbox" id="contentTbd" name="content_tbd" class="tbd-check" data-tbd-for="contentBox">
              <label for="contentTbd">コンテンツ未定（まだ決まっていない）</label>
            </div>
            <div class="auto-hint" id="catNote" style="display:none;"></div>
            <!-- コンテンツに「運動会」が含まれるときだけ出す注意（案件名のすぐ下にも表示） -->
            <div id="undokaiNoteTop" class="undokai-note" style="display:none;margin-top:8px;">⚠ 運動会が選ばれています。<u>種目を備考に入力してください。</u></div>
          </div>

          <!-- 5. 案件規模 ｜ 営業担当 -->
          <div class="form-row non-arena">
            <label>案件規模</label>
            <div class="radio-row" style="flex-wrap:wrap;">
              <label><input type="radio" name="scale" value="大型"> 大型</label>
              <label><input type="radio" name="scale" value="中型"> 中型</label>
              <label><input type="radio" name="scale" value="小型" checked> 小型</label>
              <label><input type="radio" name="scale" value="該当なし"> 該当なし</label>
            </div>
          </div>
          <!-- イベント数として数えるか（先人の要件定義 先-2）。集計ダッシュボード /stats の件数に効く -->
          <div class="form-row non-arena">
            <label>イベント数に数える</label>
            <div class="radio-row" style="flex-wrap:wrap;">
              <label><input type="radio" name="count_as_event" value="auto" checked> 自動</label>
              <label><input type="radio" name="count_as_event" value="yes"> 数える</label>
              <label><input type="radio" name="count_as_event" value="no"> 数えない</label>
            </div>
            <div class="hint" id="countAsEventHint">社内の数え方にあわせて、<b>体験会</b>・<b>案件名にEXPOを含む案件</b>・<b>リハ日／前日設営／予備日</b>は「自動」だと数えません（連日イベントの本番は日数ぶん数えます）。それ以外は数えます。ここで <b>数える／数えない</b> を選ぶと自動より優先されます。</div>
          </div>
          <div class="form-row">
            <label>営業担当<span class="req-mark red">必須</span></label>
<!-- 名前を打つと候補が絞り込まれる欄（2026-09-01 スタッフからのご意見）。
                 ⚠ それまではプルダウンだけで、社員が増えると目で探すしかなかった。
                 ⚠ プルダウンと「その他（直接入力）」の2つの欄を1つにまとめた＝
                   一覧に無い名前は、そのまま打てばよい（切り替えが要らない）。
                 ⚠ ここはBladeを解釈しない区間なので、コメントもHTMLの形で書くこと
                   （Bladeのコメントで書くと、その文字がそのまま画面に出る。今回それを踏んだ）。 -->
            <input type="text" id="salesOwnerSel" name="sales_owner" data-need="req" list="salesOwnerList"
                   autocomplete="off" oninput="onSalesChange()"
                   placeholder="名前を打つと候補が出ます">
            <datalist id="salesOwnerList"></datalist>
            <div class="hint">社員マスタ（社員）から探せます。<b>名字の一部を打つと候補が絞られます。</b>既定はログイン中の社員です。<b>一覧にない方は、そのまま名前を入力してください。</b></div>
          </div>

          <!-- 登録拠点：この案件がどの拠点のものか（全拠点運用・設計書19.2）。
               ここは @verbatim 区間なので中身はJSで入れる（window.ECS_OFFICES / ECS_DEFAULT_OFFICE）。 -->
          <div class="form-row">
            <label>登録拠点</label>
            <select id="officeSel" name="office"></select>
            <div class="hint">この案件を<b>取ってきた（担当する）拠点</b>です。既定はあなたの拠点になります。（拠点別の集計の基準になります）</div>
          </div>

          <!-- 他の拠点にお願いする（ヘルプ／巻き取り）。2026-08-28 baba要望。
               ⚠ これまでは案件一覧の「📥自拠点にコピー」からしか記録できず、しかも
                  「押した人の拠点」に固定だったため、東京の人が『福岡に巻き取ってもらう』を
                  登録できなかった。ここで拠点と区分の両方を選べるようにする。
               ⚠ 案件は複製しない。projects.office はそのままで、project_shares に印だけ残す。
               選択肢はJSで入れる（@verbatim 区間のため）。 -->
          <div class="form-row" id="shareRow">
            <label>他の拠点にお願いする</label>
            <!-- 2026-12-03 FB No.34（桑江さん）：お願いする拠点をいくつでも選べるように。
                 拠点ごとに「チェック＋巻き取り/ヘルプ」の1行。中身はJSで作る（buildShareOptions）。 -->
            <input type="hidden" name="share_multi" value="1">
            <div id="sharePick" style="display:flex; flex-direction:column; gap:4px;"></div>
            <div class="hint" id="shareHint">
              お願いする拠点に<b>いくつでも</b>チェックを付け、拠点ごとに「巻き取り（その拠点が実施する）」か「ヘルプ（人を出してもらう）」を選びます。<br>
              例：東京で取った案件を<b>福岡に巻き取ってもらう</b>ときは、登録拠点＝東京のまま、ここで「福岡」にチェック＋「巻き取り」を選びます。<br>
              ⚠ 案件は<b>コピーされません</b>。相手の拠点からもこの案件が見えるようになり、拠点別の集計に「関わった」として数えられます。
            </div>
          </div>

          <!-- 6. 実施形態 -->
          <div class="form-row full">
            <label>実施形態</label>
            <select id="format" name="format" onchange="onFormatChange()">
@endverbatim
              {{-- 実施形態の選択肢の正本＝App\Support\ProjectFormats::ALL。
                   ここに書き足さないこと（月シート取込・集計と食い違う）。
                   ⚠ この数行だけ「Bladeを解釈しない区間」の外に出している（区間の中では差し込みがそのまま文字で出る）。
                   ⚠ この説明に区間の開始・終了を表す字を書かないこと＝コメントの中でも命令として解釈され、
                     そこから区間が始まって画面の一部が消える（2026-08-27 に実際に踏んだ・既知の罠）。 --}}
              @foreach (App\Support\ProjectFormats::ALL as $fmt)
                <option>{{ $fmt }}</option>
              @endforeach
@verbatim
            </select>
            <div class="hint">案件の形態を選びます（拠点は上の「登録拠点」で持ちます）。「オンライン」を選ぶとツールが選べます。<b>リアルロング＝スタッフの集合〜解散の拘束が9時間を超える案件</b>（社員の拘束時間ではありません。スタッフの手当が変わります）。</div>
            <div class="expand-box" id="toolBox">
              <div class="form-row" style="margin-bottom:0;">
                <label>オンラインツール</label>
                <div class="radio-row" style="flex-wrap:wrap;">
                  <label><input type="radio" name="onlineTool" value="zoom" checked> zoom</label>
                  <label><input type="radio" name="onlineTool" value="Teams"> Teams</label>
                  <label><input type="radio" name="onlineTool" value="webex"> webex</label>
                  <label><input type="radio" name="onlineTool" value="meet"> meet</label>
                  <label><input type="radio" name="onlineTool" value="rebako"> rebako</label>
                  <!-- remo（2026-11-20 小沼さん）：SFの選択肢にあってECSに無かったため足した。SFからの取込の変換表（SfOpportunityMap）と同じ綴り。 -->
                  <label><input type="radio" name="onlineTool" value="remo"> remo</label>
                </div>
              </div>
            </div>
            <div class="expand-box" id="locationBox">
              <div class="form-row" style="margin-bottom:0;">
                <label>対象の拠点（複数選べます）</label>
                <div class="radio-row" style="flex-wrap:wrap;">
                  <label><input type="checkbox" name="baseLocation[]" value="東京"> 東京</label>
                  <label><input type="checkbox" name="baseLocation[]" value="大阪"> 大阪</label>
                  <label><input type="checkbox" name="baseLocation[]" value="名古屋"> 名古屋</label>
                  <label><input type="checkbox" name="baseLocation[]" value="福岡"> 福岡</label>
                  <label><input type="checkbox" name="baseLocation[]" value="札幌"> 札幌</label>
                </div>
                <div class="hint">「他拠点」がからむ案件で、どの拠点が対象かを選びます。</div>
              </div>
            </div>
            <div class="expand-box" id="arenaBox">
              <div class="hint" style="margin-top:0;">ARENA場所貸しのとき、IKUSA側で対応する項目を「あり／なし」で選びます。</div>
              <div class="form-row">
                <label>前日設営</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaSetupPrev" value="あり"> あり</label>
                  <label><input type="radio" name="arenaSetupPrev" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row">
                <label>照明設営</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaLightSetup" value="あり"> あり</label>
                  <label><input type="radio" name="arenaLightSetup" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row">
                <label>MCアサイン</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaMc" value="あり"> あり</label>
                  <label><input type="radio" name="arenaMc" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row">
                <label>当日音響照明スタッフ（IKUSA側）</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaAvStaff" value="あり"> あり</label>
                  <label><input type="radio" name="arenaAvStaff" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row">
                <label>レイアウト作成</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaLayout" value="あり"> あり</label>
                  <label><input type="radio" name="arenaLayout" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row">
                <label>配信・中継</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaBroadcast" value="あり"> あり</label>
                  <label><input type="radio" name="arenaBroadcast" value="なし" checked> なし</label>
                </div>
              </div>
              <div class="form-row" style="margin-bottom:0;">
                <label>食事</label>
                <div class="radio-row">
                  <label><input type="radio" name="arenaMeal" value="あり"> あり</label>
                  <label><input type="radio" name="arenaMeal" value="なし" checked> なし</label>
                </div>
              </div>
            </div>
          </div>

          <!-- 7. クライアント ｜ 代理店名 -->
          <div class="form-row">
            <label>クライアント（正式名称）<span class="req-mark yellow">必須</span></label>
            <!-- 欄の右に「様」を固定で出す（入力する値には入らない）。
                 「様」付きと無しが混ざると、システムは別のお客様として数えてしまい、
                 リピート判定や過去の履歴が分かれてしまうため（2026-08-21 baba）。 -->
            <div style="display:flex; align-items:center; gap:6px;">
              <input type="text" id="client" name="client" data-need="later" placeholder="例）〇〇株式会社" style="flex:1; min-width:0;">
              <span style="font-size:14px; font-weight:700; color:var(--muted,#8a7a6b); white-space:nowrap;">様</span>
            </div>
            <div class="hint">正式名称で記載ください。<b>「様」は入力しないでください</b>（画面側で付けています）。</div>
            <!-- リピート（常連）のお客様なら、ここに過去案件の履歴を控えめに出す（入力/フォーカスアウトで自動照会）。 -->
            <div class="hint repeat-note" id="clientRepeatNote" style="display:none;"></div>
          </div>
          <div class="form-row">
            <label>代理店名（任意）</label>
            <input type="text" name="agency" placeholder="例）□□広告 ※代理店を挟む場合">
            <div class="hint">代理店を挟む場合に入力します。直接取引なら空欄でOKです。</div>
          </div>

          <!-- 8. 複数案件 ｜ 配信種別（日程種別は 2026-10-16 に開催日の下へ移した） -->
          <div class="form-row">
            <label>複数案件（同じ企業で複数日程）</label>
            <div class="radio-row">
              <label><input type="radio" name="multi" value="あり" onchange="onMultiChange()"> あり</label>
              <label><input type="radio" name="multi" value="なし" checked onchange="onMultiChange()"> なし</label>
            </div>
            <div class="hint">「あり」にすると、保存後に同じ内容をコピーして次の日程を登録できます（違う所だけ直す）。<br>
              ※ <b>別々の案件</b>として登録されます（連日イベントとしては結ばれません）。同じイベントの複数日なら、開催日の下の「連日イベント」を使ってください。</div>
          </div>
          <div class="form-row non-arena">
            <label>配信種別</label>
            <div class="radio-row" style="flex-wrap:wrap;">
              <label><input type="radio" name="broadcast" value="なし" checked> なし</label>
              <label><input type="radio" name="broadcast" value="配信"> 配信</label>
              <label><input type="radio" name="broadcast" value="中継"> 中継</label>
            </div>
          </div>

          <!-- 9. 運営場所 -->
          <div class="form-row full non-arena">
            <label>運営場所</label>
            <!-- 「○○依頼」は拠点マスタから作る（拠点を足せばここにも出る・2026-08-21 baba）。
                 ここは Blade を解釈しない区間なので、選択肢は JS で入れる（window.ECS_OPERATION_PLACES）。 -->
            <select id="operationPlaceSel" name="operation_place"></select>
            <div class="hint">どこで運営／配信するか。オンライン時は配信場所（配信室など）、地方拠点に任せる場合は「○○依頼」。</div>
          </div>

        </div>
      </div>

      <!-- ===== 当日・手配情報（アサイン表の並び順） ===== -->
      <div class="panel">
        <div class="sec-title">当日・手配情報</div>
        <div class="form-grid">

          <!-- 担当体制 -->
          <div class="form-row full non-arena">
            <label>担当体制</label>
            <select name="staff_role">
              <option>イベプラD＋スタッフ</option>
              <option>営業D＋イベプラSD</option>
              <option>営業D＋イベプラサポート（要望を備考に記載）</option>
              <option>営業D＋スタッフ</option>
              <option>営業D＋営業SD</option>
            </select>
          </div>

          <!-- 集合 ｜ 解散 ｜ 拘束時間（横3列）
               ⚠ ここは「社員」の集合・解散（DBの start_time / end_time）。
               2026-08-27 まで欄名が「（スタッフ）」になっていたが、公開ボードもスタッフ画面も
               この値を「社員の時間」として扱っていた＝名前だけが違っていた。 -->
          <!-- 時間の欄の候補（2026-12-07 小沼さん「午前・午後も入れたい」）。時刻のほかに字も入れられる。 -->
          <datalist id="timeWords"><option value="午前"><option value="午後"><option value="終日"></datalist>
          <div class="full">
            <div class="triple">
              <div class="form-row">
                <label>集合時間（社員）<span class="req-mark yellow">必須</span></label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" id="startTime" name="start_time" data-need="later" onchange="updateDuration()">
                <div class="hint">移動時間を含む時間を記載ください。</div>
                <div class="tbd-row">
                  <input type="checkbox" id="startTimeTbd" class="tbd-check" data-tbd-for="startTime">
                  <label for="startTimeTbd">未定</label>
                </div>
              </div>
              <div class="form-row">
                <label>解散時間（社員）<span class="req-mark yellow">必須</span></label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" id="endTime" name="end_time" data-need="later" onchange="updateDuration()">
                <div class="tbd-row">
                  <input type="checkbox" id="endTimeTbd" class="tbd-check" data-tbd-for="endTime">
                  <label for="endTimeTbd">未定</label>
                </div>
              </div>
              <div class="form-row">
                <label>拘束時間（自動計算）</label>
                <div class="readonly-field" id="durationField">—</div>
                <div class="readonly-field" id="staffDurationField" style="margin-top:6px;">—</div>
              </div>
            </div>
          </div>

          <!-- スタッフの集合・解散（DBの staff_meet_time / staff_leave_time）。
               空のままなら社員の時間がそのままスタッフ画面に出る＝いつもと同じ案件は入れなくてよい。
               公開ボードでも直せる（保存先は同じ列なので食い違わない）。 -->
          <div class="full">
            <div class="triple">
              <div class="form-row">
                <label>集合時間（スタッフ）</label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" id="staffMeetTime" name="staff_meet_time" onchange="updateDuration()">
                <div class="hint">社員と同じなら空のままでOK（社員の時間がそのまま出ます）。</div>
              </div>
              <div class="form-row">
                <label>解散時間（スタッフ）</label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" id="staffLeaveTime" name="staff_leave_time" onchange="updateDuration()">
              </div>
              <div class="form-row">
                <label>社員と同じとき</label>
                <button type="button" class="btn-same-time" onclick="copyEmployeeTimeToStaff()">▼ 社員と同じ時間を入れる</button>
                <div class="hint">社員の集合・解散をそのままコピーします。</div>
              </div>
            </div>
          </div>

          <!-- 入場 ｜ 開始 ｜ 終了（横3列）
               data-need="later" ＝未入力のあいだ黄色セル（後で必要・今は未定でOK）。baba要望 2026-08-18 -->
          <div class="full">
            <div class="triple">
              <div class="form-row">
                <label>イベント入場</label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" name="event_enter_time" data-need="later">
              </div>
              <div class="form-row">
                <label>イベント開始</label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" name="event_start_time" data-need="later">
              </div>
              <div class="form-row">
                <label>イベント終了</label>
                <input type="text" class="time-in" list="timeWords" autocomplete="off" placeholder="12:30／午前" title="時刻（12:30・1230・9時 でもOK）か「午前」「午後」などの字" name="event_end_time" data-need="later">
              </div>
            </div>
            <!-- イベント時間がまだ決まっていないとき（2026-08-21 baba）。
                 チェックを入れると案件一覧・スタッフ画面に「本番時間未定」と出る＝
                 「入れ忘れ」ではなく「まだ決まっていない」ことが伝わる。 -->
            <div class="tbd-row" style="margin-top:6px;">
              <input type="checkbox" id="eventTimeTbd" name="event_time_tbd" class="tbd-check" onchange="onEventTimeTbd(this)">
              <label for="eventTimeTbd">イベント時間未定（入場・開始・終了がまだ決まっていない）</label>
            </div>
          </div>

          <!-- 運営人数 ｜ お客様人数 ｜ チーム数（横3列） -->
          <div class="full">
            <div class="triple">
              <div class="form-row">
                <label>運営人数（全体人数）<span class="req-mark yellow">必須</span></label>
                <!-- 「6〜8人」のような おおよその人数 も入れられる（2026-08-25 baba）。
                     ⚠ type="number" だと「6〜8」が入力できないので text にしている。
                        読み取りは App\Support\Headcount が正本。 -->
                <input type="text" id="requiredCount" name="required_count" data-need="later"
                       inputmode="numeric" placeholder="例）16 ／ 6〜8">
                <!-- 運営人数（IKUSA）＝そのうち自社で出す人数（2026-09-18 baba要望）。
                     ⚠ 覚えておくための数字。募集・残り◯名・自動アサイン・スタッフ画面の締切は
                        今までどおり上の「全体人数」で動く。 -->
                <label style="margin-top:10px;">運営人数（IKUSA）</label>
                <input type="text" id="ikusaCount" name="ikusa_count" data-need="later"
                       inputmode="numeric" placeholder="例）8 ／ 4〜6">
                <div class="check-row tbd-row" style="margin-top:8px;">
                  <input type="checkbox" id="countTentative" name="count_tentative" class="tbd-check" data-tbd-for="requiredCount,ikusaCount">
                  <label for="countTentative">人数は仮（未定）</label>
                </div>
                <!-- アサイン不要（2026-10-09 baba要望）。例：会場備え付けのBBQ＝IKUSAのアクティビティではない。
                     ⚠ チェックすると0名で登録でき、人を入れる画面（日別ボード・D決め・公開ボード・スタッフの募集・
                        自動アサイン）に出なくなる。案件一覧・アサイン表・収支には残る。正本＝Project::scopeNeedsAssign -->
                <div class="check-row" style="margin-top:4px;">
                  <input type="checkbox" id="noAssign" name="no_assign" value="1">
                  <label for="noAssign">アサイン不要（IKUSAは運営に入らない）</label>
                </div>
                <div class="hint"><b>全体人数</b>＝当日その現場に立つ全員（派遣や他社の方も含む）。
                  <b>IKUSA</b>＝そのうち自社で出す人数。<br>
                  <b>「6〜8」のように幅を持たせて書けます。</b>
                  募集・残り人数・自動アサインは<b>全体人数の多いほう（8名）</b>で計算します
                  （IKUSAの人数は記録用で、計算には使いません）。<br>
                  「人数は仮（未定）」のチェックは<b>2つまとめて</b>仮にします。</div>
              </div>
              <div class="form-row">
                <label>お客様（参加者）の人数<span class="req-mark yellow">必須</span></label>
                <input type="number" id="guestNum" name="guest_count" data-need="later" min="0" placeholder="例）120">
                <div class="radio-row" style="margin-top:8px;flex-wrap:wrap;">
                  <label><input type="radio" name="guestCount" value="確定" checked> 確定</label>
                  <label><input type="radio" name="guestCount" value="募集"> 募集</label>
                </div>
                <div class="check-row tbd-row" style="margin-top:6px;">
                  <input type="checkbox" id="guestTbd" class="tbd-check" data-tbd-for="guestNum">
                  <label for="guestTbd">人数は未定</label>
                </div>
                <div class="hint">当日参加されるお客様の人数。スタッフの運営人数とは別です。</div>
              </div>
              <div class="form-row non-arena">
                <label>チーム数<span class="req-mark yellow">必須</span></label>
                <input type="number" id="teamCount" name="team_count" data-need="later" min="0" placeholder="例）8">
                <div class="check-row tbd-row" style="margin-top:8px;">
                  <input type="checkbox" id="teamTentative" name="team_tentative" class="tbd-check" data-tbd-for="teamCount">
                  <label for="teamTentative">チーム数は仮（未定）</label>
                </div>
              </div>
            </div>
          </div>
          <!-- 場所（会場住所） ｜ 屋内/屋外 ｜ 集合形式（横3列）
               baba要望 2026-08-18＝人数の行のすぐ下に置く（当日の段取りをまとめて決められるように） -->
          <div class="full">
            <div class="triple">
              <div class="form-row">
                <label>会場住所<span class="req-mark yellow">必須</span></label>
                <input type="text" id="venue" name="location" data-need="later" placeholder="例）東京都江東区夢の島2-1-3 〇〇公園">
                <div class="tbd-row">
                  <input type="checkbox" id="venueTbd" class="tbd-check" data-tbd-for="venue">
                  <label for="venueTbd">未定</label>
                </div>
              </div>
              <div class="form-row non-arena">
                <label>屋内 / 屋外</label>
                <div class="radio-row">
                  <label><input type="radio" name="outdoor" value="屋内"> 屋内</label>
                  <!-- はじめはどちらも選ばない（2026-12-18 小沼さん「最初から屋外についていると、選んだのか分からない」）。未選択のまま保存＝未設定（null）。 -->
                  <label><input type="radio" name="outdoor" value="屋外"> 屋外</label>
                </div>
              </div>
              <div class="form-row non-arena">
                <label>集合形式<span class="req-mark yellow">必須</span></label>
<!-- 選択肢は拠点ごと（マスタ管理で編集）。中身はJSで入れる＝ここは Blade を解釈しない区間のため。 -->
                <select id="assemblyTypeSel" name="assembly_type" data-need="later"></select>
                <div class="hint">スタッフがどこに集合するか。スタッフ本人へ伝えたいこと（いつもと違う集合時間・前日設営など）は
                  <a href="/assign-publish">スタッフ公開ボード</a>の「📣 スタッフに伝えること」に書きます。</div>
              </div>
            </div>
          </div>

          <!-- お酒 ｜ ケータリング（横並び。移動・車両は音響機材の横へ移した・2026-08-18） -->
          <div class="form-row non-arena">
            <label>お酒</label>
            <div class="radio-row">
              <label><input type="radio" name="alcohol" value="あり"> あり</label>
              <label><input type="radio" name="alcohol" value="なし" checked> なし</label>
            </div>
          </div>
          <div class="form-row non-arena">
            <label>ケータリング</label>
            <select name="catering">
              <option>無</option>
              <option>ケータリング</option>
              <option>オードブル</option>
              <option>お弁当</option>
              <option>キッチンカー</option>
              <option>BBQ</option>
              <option>LH発注あり（格付け）</option>
              <option>LH発注あり（ゴチ）</option>
              <option>その他</option>
            </select>
          </div>

          <!-- 音響機材 ｜ 移動・車両（横並び・2026-08-18 baba要望）
               2026-08-25 baba要望で「複数選べる」形にした。
               選んだものは「電車+IKUSAカー」のようにつないで保存する
               ＝表示や書き出しは今までのまま動く（列の作り替えが要らない）。 -->
          <div class="form-row non-arena">
            <label>音響機材<span class="muted" style="font-weight:400;">（いくつでも選べます）</span></label>
            <!-- 選択肢は拠点ごと（マスタ管理で編集）。中身はJSで入れる。 -->
            <div class="multi-pick" id="audioPick"></div>
            <input type="hidden" id="audioSel" name="audio_equipment">
            <!-- 押さえている機材（カレンダーより）（2026-12-02 小沼さん）。既存の案件のときだけ、開いたあとにJSで読み込んで出す。
                 正本＝App\Support\GearCalendars。予約の正はGoogleカレンダー。 -->
            <div id="gearBox" class="gear-box" style="display:none;"></div>
          </div>
          <div class="form-row non-arena">
            <label>移動・車両<span class="muted" style="font-weight:400;">（いくつでも選べます）</span></label>
            <!-- 選択肢は拠点ごと（マスタ管理で編集）。中身はJSで入れる。 -->
            <div class="multi-pick" id="transportPick"></div>
            <input type="hidden" id="transportSel" name="transport">
            <!-- 押さえている車（カレンダーより）（2026-12-02 小沼さん）。音響の #gearBox と同じJSを種類つき（vehicle）で使う。 -->
            <div id="gearBoxVehicle" class="gear-box" style="display:none;"></div>
          </div>

          <!-- ロゴ ｜ カメラ ｜ 事例記事 ｜ 動画（横4列） -->
          <div class="full non-arena">
            <div class="quad">
              <div class="form-row">
                <label>ロゴ</label>
                <select name="pub_logo">
                  <option>不要</option>
                  <option>ほしい</option>
                  <option>OK</option>
                  <option>NG</option>
                  <option selected>-</option>
                </select>
              </div>
              <div class="form-row">
                <label>カメラ</label>
                <select name="pub_camera">
                  <option>不要</option>
                  <option>ほしい</option>
                  <option>OK</option>
                  <option>NG</option>
                  <option selected>-</option>
                </select>
              </div>
              <div class="form-row">
                <label>事例記事</label>
                <select name="pub_article">
                  <option>不要</option>
                  <option>ほしい</option>
                  <option>OK</option>
                  <option>NG</option>
                  <option selected>-</option>
                </select>
              </div>
              <div class="form-row">
                <label>動画</label>
                <select name="pub_video">
                  <option>不要</option>
                  <option>ほしい</option>
                  <option>OK</option>
                  <option>NG</option>
                  <option selected>-</option>
                </select>
              </div>
            </div>
          </div>

          <!-- 運営シートURL（運営用スプレッドシートのリンクを貼る） -->
          <div class="full">
            <div class="form-row">
              <label>運営シートURL</label>
              <input type="text" name="ops_sheet_url" placeholder="https://docs.google.com/spreadsheets/d/... を貼り付け">
            </div>
          </div>

        </div>
      </div>

      <!-- ===== 備考 ===== -->
      <div class="panel">
        <div class="sec-title">備考</div>
        <!-- コンテンツに「運動会」が含まれるときだけ出す注意（種目を備考に書いてもらう） -->
        <div id="undokaiNote" class="undokai-note" style="display:none;">⚠ 運動会が選ばれています。<u>種目を備考に入力してください。</u></div>
        <div class="form-row full" style="margin-bottom:0;">
          <label>備考（任意・社員だけが見ます）</label>
          <textarea rows="3" name="note" placeholder="例）持ち物：着替え・タオル　／　雨天時は△△へ変更"></textarea>
        </div>
      </div>

      <!-- ===== 下部アクション ===== -->
      <div class="form-actions">
        <a class="btn" href="/projects">← 保存せずに一覧へ戻る</a>
        <div class="spacer"></div>
        <button type="button" class="btn" id="addNextBtn" style="display:none;" onclick="saveAndNext()">＋ 同じ内容で次の日程を追加</button>
        <button type="button" class="btn" onclick="saveDraft()">下書きとして保存</button>
        <button type="button" class="btn primary" onclick="savePublish(this)">確定</button>
      </div>
@endverbatim
</form>
{{-- ゴミ箱に入った・消えたフォルダを忘れて作り直す（2026-12-21 小沼さん）。⚠ 案件フォームの外に置く。
     開いたあとに GET /project-drive-folder/{id}/check を1回だけ呼び、trashed / gone のときだけ「📁 作り直す」を出す。
     押すと POST …/forget（サーバーで調べ直してから忘れる）→ 編集画面の「この場所に、この名前で作ります」の確認へ。 --}}
@if (!empty($driveFolder) && !empty($driveFolder['url']) && !empty($driveFolder['allowed']) && !empty($driveFolder['canCreate']))
<form id="driveForgetForm" method="POST" action="/project-drive-folder/{{ urlencode($driveFolder['id']) }}/forget" style="display:none;">
  @csrf
</form>
<form id="driveMoveForm" method="POST" action="/project-drive-folder/{{ urlencode($driveFolder['id']) }}/move" style="display:none;">
  @csrf
</form>
<script>
(function () {
  var box = document.getElementById('pfDriveCheck');
  if (!box || !window.fetch) return;
  fetch(@json('/project-drive-folder/'.urlencode($driveFolder['id']).'/check'), {headers: {'Accept': 'application/json'}})
    .then(function (r) { return r.json(); })
    .then(function (j) {
      var msg = j && j.state === 'trashed' ? '⚠ このフォルダはゴミ箱に入っています。'
        : (j && j.state === 'gone' ? '⚠ このフォルダが見つかりません（完全に消えたか、あなたに見る権限がありません）。' : '');
      if (!msg && j && j.move) {   // コンテンツが変わって、フォルダが前の場所のまま（2026-12-22）
        box.innerHTML = '<span style="color:#b45309; font-weight:700;">⚠ コンテンツが変わりましたが、フォルダは前のコンテンツの場所のままです。</span> '
          + '<button type="submit" form="driveMoveForm" class="btn" style="padding:4px 12px; border:2px solid #15803d; color:#15803d; font-weight:700;">📁 今のコンテンツの場所へ移す</button>';
        box.style.display = '';
        return;
      }
      if (!msg) return;   // ある・調べられない＝何も出さない
      box.innerHTML = '<span style="color:#dc2626; font-weight:700;"></span> '
        + '<button type="submit" form="driveForgetForm" class="btn" style="padding:4px 12px; border:2px solid #15803d; color:#15803d; font-weight:700;">📁 作り直す</button>';
      box.firstChild.textContent = msg;
      box.style.display = '';
      var f = document.getElementById('driveForgetForm');
      if (f) f.onsubmit = function () {
        return confirm('新しいフォルダを作ります（ゴミ箱の古いフォルダはそのまま残ります）。\n'
          + (j.state === 'gone' ? '見る権限が無いだけのときは、作らずに作った人に聞いてください。\n' : 'ゴミ箱から戻すだけなら、ドライブで「復元」してください。\n')
          + '\nこのあと、作る場所と名前を確かめる画面が出ます。進めますか？');
      };
    })
    .catch(function () { /* 調べられなくても編集はできる */ });
})();
</script>
@endif
{{-- 「📁 ドライブのフォルダを作る」の送り先。⚠ 案件フォームの中に入れない（入れ子で案件フォームが途中で切れる）。 --}}
@if (!empty($driveFolder) && empty($driveFolder['url']) && !empty($driveFolder['allowed']) && !empty($driveFolder['canCreate']))
<form id="driveFolderForm" method="POST" action="/project-drive-folder/{{ urlencode($driveFolder['id']) }}/create" style="display:none;" onsubmit="return ecsDriveFolderAsk(this);">
  @csrf
</form>
<script>
{{-- 作る前に「この場所に、この名前で作ります」を見せて、OKを押したら作る（2026-12-15 小沼さん）。
     中身を調べるのは GET /project-drive-folder/{id}/preview（作らない）。 --}}
function ecsDriveFolderAsk(form) {
  if (form.dataset.asking === '1') return false;   // 調べている間に2回押しても1回だけ
  form.dataset.asking = '1';
  fetch(@json('/project-drive-folder/'.urlencode($driveFolder['id']).'/preview'), {headers: {'Accept': 'application/json'}})
    .then(function (r) { return r.json(); })
    .then(function (p) {
      if (p.already) { alert(p.message); location.reload(); return; }
      if (!p.ok) { alert('フォルダは作れません：' + p.message); return; }
      var msg = 'この場所に、この名前で作ります。\n\n'
        + '場所：' + p.parent_name + '\n'
        + '名前：' + p.name + '\n'
        + '（中に「' + p.photo + '」フォルダ'
        + ((p.days && p.days.length) ? '（その中に日ごとの ' + p.days.join('・') + '）' : '')
        + 'も作り、運営シートなどのひな形をコピーします）\n\n'
        + 'よろしいですか？';
      if (confirm(msg)) form.submit();   // submit() は onsubmit を通らない＝ここで作る
    })
    .catch(function () { alert('作る場所を調べられませんでした。少し待ってからもう一度押してください。'); })
    .finally(function () { form.dataset.asking = ''; });
  return false;   // 調べ終わるまで送らない
}
// Salesforceから登録した直後の「📁 フォルダを作る」（#drive-folder）で来たら、すぐ確認の窓を出す
if (location.hash === '#drive-folder') {
  document.addEventListener('DOMContentLoaded', function () {
    var f = document.getElementById('driveFolderForm');
    if (f) ecsDriveFolderAsk(f);
  });
}
</script>
@endif

{{-- ===== 編集履歴（先-1・2026-08-18）=====
     編集で開いたときだけ出す。複製で開いたときは「元の案件」の履歴になってしまうので出さない。
     ねらい＝9月から複数人で同じ案件を触るので「集合時間を変えたのは誰？」をここで追えるようにする。
     ※ 上のフォーム本体は「Bladeを解釈しない区間」なので、この履歴欄はその外側に置くこと
        （区間の中に入れると Blade の @if が動かない）。 --}}
@if (! empty($editProject) && empty($copyFrom) && empty($sfDraft))
  <div class="panel hist-panel">
    <div class="sec-title">編集履歴</div>

    @if ($histories->isEmpty())
      <p class="hist-empty">まだ変更の記録はありません。（この案件を保存すると、ここに「誰がいつ何を変えたか」が残ります）</p>
    @else
      <ul class="hist-list">
        @foreach ($histories as $h)
          <li class="hist-item">
            <div class="hist-meta">
              <span class="hist-when">{{ $h->created_at?->format('Y/m/d H:i') }}</span>
              <span class="hist-who">{{ $h->person_name ?: 'システム' }}</span>
              {{-- どこから変えたか（2026-10-13）。 --}}
              @if (! empty($h->source))
                <span style="font-size:11.5px;" title="どの画面の、どこから変えたか">📍 {{ $h->source }}</span>
              @endif
            </div>
            @if ($h->action === 'created')
              <div class="hist-body"><span class="hist-tag new">新規登録</span>この案件を登録しました。</div>
            @elseif ($h->action === 'deleted')
              <div class="hist-body"><span class="hist-tag del">削除</span>この案件を削除しました。</div>
            @else
              <div class="hist-body">
                <span class="hist-field">{{ $h->field_label ?: $h->field }}</span>
                <span class="hist-old">{{ $h->old_value }}</span>
                <span class="hist-arrow">→</span>
                <span class="hist-new">{{ $h->new_value }}</span>
              </div>
            @endif
          </li>
        @endforeach
      </ul>

      @if ($historyTotal > $historyLimit)
        <p class="hist-more">
          新しい順に{{ $historyLimit }}件を表示しています（全{{ $historyTotal }}件）。
          <a href="/project-history?project={{ urlencode($editProject['id']) }}">この案件の履歴をすべて見る</a>
        </p>
      @endif
    @endif
  </div>
@endif
@endsection

@push('scripts')
{{-- 編集モードの値（Bladeが直接埋め込む生出力。新規登録のときは null）。 --}}
<script>window.ECS_EDIT = @json($editProject ?? null);</script>
{{-- 保存を断られて戻ってきたときの「打ち込んだ内容」（2026-12-14）。ふだんは null。 --}}
<script>window.ECS_OLD = @json(session()->getOldInput() ?: null);</script>
{{-- SFの受信箱の「✏ 編集」で開いたとき（2026-12-04）。下のボタンを「保存」1つにして、戻る先を受信箱にする。
     ⚠ ボタンの欄は Blade を解釈しない区間なので、ここ（区間の外）からJSで変える。 --}}
<script>
  window.ECS_SF_DRAFT = @json(!empty($sfDraft) ? ['from' => $sfDraft['from']] : null);
  document.addEventListener('DOMContentLoaded', function () {
    try {
      if (!window.ECS_SF_DRAFT) return;
      // SFの下書きでは「他の拠点にお願いする」はとっておけない（選んでも捨てられていた・2026-12-21 見直しで発見）。
      // 欄を隠して、登録したあとに編集画面で付けるよう案内する。
      var shareRow = document.getElementById('shareRow');
      if (shareRow) {
        shareRow.querySelectorAll('input,select').forEach(function (el) { el.disabled = true; });
        var pick = document.getElementById('sharePick'); if (pick) pick.style.display = 'none';
        var sh = document.getElementById('shareHint');
        if (sh) sh.textContent = 'Salesforceの下書きでは選べません。「案件として登録」したあとに、案件の編集画面で付けてください。';
      }
      var box = document.querySelector('.form-actions');
      if (!box) return;
      var back = box.querySelector('a.btn');
      if (back) {
        back.href = window.ECS_SF_DRAFT.from === 'inbox' ? '/sf-inbox' : '/mypage';
        back.textContent = '← 保存せずに' + (window.ECS_SF_DRAFT.from === 'inbox' ? '受信箱' : 'マイページ') + 'へ戻る';
      }
      box.querySelectorAll('button').forEach(function (b) {
        var on = b.getAttribute('onclick') || '';
        if (on.indexOf('savePublish') >= 0) { b.textContent = '保存（直した内容をとっておく）'; }
        else { b.style.display = 'none'; }   // 下書き保存・次の日程は使わない
      });
    } catch (e) { console.error(e); }
  });
</script>
{{-- CSV取込のエラー行「クリックで直して登録」から来たとき（?fromcsv=1）：
     取込画面が localStorage に置いた行データを、編集用データ(window.ECS_EDIT)として流し込む。
     ＝新規登録扱い（project_id は空のまま）なので「確定」で新しい案件として登録される。
     既存案件の編集（サーバ側 editProject あり）のときは触らない。 --}}
<script>
  (function () {
    if (window.ECS_EDIT) return;                          // 既存案件の編集中は何もしない
    if (!/[?&]fromcsv=1/.test(location.search)) return;   // CSV由来でなければ何もしない
    try {
      const raw = localStorage.getItem('ecs_csv_prefill');
      if (raw) { window.ECS_EDIT = JSON.parse(raw); window.ECS_FROM_CSV = true; }
    } catch (e) {}
    localStorage.removeItem('ecs_csv_prefill');            // 一度使ったら消す（再読込で残らない）
  })();
</script>
{{-- 「紐づく本番案件」の選択肢＝本物の本番案件一覧（id と表示名）。 --}}
<script>window.ECS_PARENTS = @json($parentProjects ?? []);</script>
<script>window.ECS_SERIES_DAYS = @json($seriesDays ?? []);</script>
<script>window.ECS_TODAY_YMD = @json(now()->toDateString());</script>
{{-- 営業担当プルダウンの選択肢＝社員（role=employee）の名前一覧。 --}}
<script>window.ECS_SALES = @json($salesOwners ?? []);</script>
{{-- 新規登録のときの営業担当の初期値＝ログイン中の社員（2026-09-01）。
     ⚠ これまで画面に 'baba' と直書きしてあり、誰が登録しても baba さんが入っていた。 --}}
<script>window.ECS_ME_NAME = @json($meName ?? '');</script>
{{-- 登録拠点プルダウンの選択肢（拠点マスタ）と既定値（編集=既存/新規=ログイン者の拠点）。 --}}
<script>
  window.ECS_OFFICES = @json($offices ?? ['東京']);
  window.ECS_DEFAULT_OFFICE = @json($defaultOffice ?? '東京');
</script>
{{-- 案件名（コンテンツ）の候補＝コンテンツ台帳（有効なもの）。空ならJS側のベタ書きにフォールバック。 --}}
<script>window.ECS_CONTENT_OPTIONS = @json($contentOptions ?? []);</script>
{{-- 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）。正本＝App\Support\OfficeOptions。
     「登録拠点」を選び直すと、その拠点の内容にプルダウンを入れ替える。 --}}
<script>window.ECS_OFFICE_OPTIONS = @json($officeOptionMap ?? new stdClass);</script>
{{-- 直近のアサインMTG日（共通設定でDB保存）。「追加案件」自動判定に使う。未設定は null。
     ⚠ MTG日は拠点ごとに違うので「拠点 → 基準日」の対応で渡す（2026-08-26 baba要望）。
     画面で登録拠点を選び直すと、その拠点の基準日で判定し直す。 --}}
<script>window.ECS_ASSIGN_MTG_BY_OFFICE = @json($assignMtgByOffice ?? []);</script>
{{-- 危険日（高負荷日）の判定に使う「開催日 → その日の案件たち」（DBの実案件）。
     以前は凍結モック /ecs/data/cases.js を読んでいたため、実データでは警告が出なかった。 --}}
<script>window.ECS_DAY_LOAD = @json($dayLoad ?? null); window.ECS_OFFICE_INCLUDES = @json(\App\Support\OfficeScope::INCLUDES); window.ECS_ACTIVE_STAFF_BY_GROUP = @json(\App\Support\ActiveStaffCount::byGroup());</script>
<script src="/ecs/data/cases.js?v={{ \App\Support\Asset::ver('ecs/data/cases.js') }}"></script>
@verbatim
<script>
  // ===== 日程種別の展開 =====
  function toggleSub() {
    const on = document.getElementById('hasSub').checked;
    document.getElementById('subBox').classList.toggle('open', on);
    document.getElementById('subMsg').style.display = on ? 'none' : '';
    // ⚠ 連日イベントとは同時に使えない（2026-09-15）。あちらは本番そのものが複数日。
    if (on) {
      const ser = document.getElementById('hasSeries');
      if (ser && ser.checked) { ser.checked = false; toggleSeries(); }
    }
    onMultiChange(); // 日程種別チェックでも「次の日程を追加」ボタンの表示を更新
  }

  // ===== すでにある案件どうしを連日イベントとして結ぶ（2026-11-12 小沼さん）=====
  // 編集で開いた本番の案件にだけ出す。選択肢は「紐づく本番案件」と同じ一覧（window.ECS_PARENTS）。
  // 同じ企業名の案件を先頭に（★）。保存先は POST /projects/series-link（結びつきだけ変える）。
  // 2026-12-23 セールスさん「結び付けられるのが1日分しか反映できず」→ 相手を何件でも選べるようにし、
  //   いままとまっている日を全部出す（window.ECS_SERIES_DAYS・保存後はサーバーの list で出し直す）。
  let seriesPicked = [];
  function seriesLabelOf(id) {
    const hit = (window.ECS_PARENTS || []).find(function (p) { return p.id === id; });
    return hit ? hit.label : id;
  }
  function seriesShowNow() {
    const E = window.ECS_EDIT || {};
    const now = document.getElementById('seriesLinkNow');
    const days = Array.isArray(window.ECS_SERIES_DAYS) ? window.ECS_SERIES_DAYS : [];
    now.innerHTML = '';
    if (days.length >= 2) {
      const head = document.createElement('div');
      head.innerHTML = 'いま、この案件をふくめて <b>全' + days.length + '日</b> がまとまっています：';
      now.appendChild(head);
      const ul = document.createElement('ul');
      ul.style.margin = '4px 0 0'; ul.style.paddingLeft = '1.4em';
      days.forEach(function (d) {
        const li = document.createElement('li');
        li.textContent = d.label + (d.id === E.id ? '（この案件）' : '');
        if (d.id === E.id) li.style.fontWeight = '700';
        ul.appendChild(li);
      });
      now.appendChild(ul);
    } else {
      now.textContent = 'いまは、ほかの日と結ばれていません（1日だけの案件です）。';
    }
    document.getElementById('seriesUnlinkBtn').style.display = E.parent_project_id ? '' : 'none';
  }
  function seriesFillSelect() {
    const E = window.ECS_EDIT || {};
    const norm = function (t) { return String(t || '').replace(/[\s　]/g, '').replace(/(株式会社|（株）|\(株\)|有限会社|様)/g, ''); };
    const mine = norm(E.client);
    const same = function (p) { const c = norm(p.client); return mine !== '' && c !== '' && (c.indexOf(mine) >= 0 || mine.indexOf(c) >= 0); };
    const inGroup = (window.ECS_SERIES_DAYS || []).map(function (d) { return d.id; });
    const list = window.ECS_PARENTS.filter(function (p) { return p.id !== E.id && inGroup.indexOf(p.id) < 0 && seriesPicked.indexOf(p.id) < 0; });
    const first = list.filter(same), rest = list.filter(function (p) { return !same(p); });
    const sel = document.getElementById('seriesLinkSel');
    sel.innerHTML = '';
    const add = function (value, text) { const o = document.createElement('option'); o.value = value; o.textContent = text; sel.appendChild(o); };
    add('', '（結ぶ相手の案件を選ぶ）');
    first.forEach(function (p) { add(p.id, '★ ' + p.label); });
    rest.forEach(function (p) { add(p.id, p.label); });
  }
  function seriesShowPicked() {
    const box = document.getElementById('seriesLinkPicked');
    box.innerHTML = '';
    seriesPicked.forEach(function (id) {
      const chip = document.createElement('span');
      chip.className = 'sub-msg';
      chip.style.cssText = 'display:inline-flex; gap:6px; align-items:center; border:1px solid var(--line, #ccc); border-radius:999px; padding:2px 10px;';
      chip.textContent = seriesLabelOf(id);
      const x = document.createElement('button');
      x.type = 'button'; x.textContent = '×'; x.title = '選ぶのをやめる';
      x.style.cssText = 'border:none; background:none; cursor:pointer; font-size:14px; padding:0 2px;';
      x.onclick = function () { seriesPicked = seriesPicked.filter(function (v) { return v !== id; }); seriesShowPicked(); seriesFillSelect(); };
      chip.appendChild(x);
      box.appendChild(chip);
    });
  }
  function seriesPick() {
    const sel = document.getElementById('seriesLinkSel');
    const msg = document.getElementById('seriesLinkMsg');
    if (!sel.value) { msg.textContent = '結ぶ相手の案件を選んでから「＋ 追加」を押してください。'; return; }
    seriesPicked.push(sel.value);
    msg.textContent = '';
    seriesShowPicked(); seriesFillSelect();
  }
  function buildSeriesLink() {
    try {
      const E = window.ECS_EDIT;
      const box = document.getElementById('seriesLinkBox');
      if (!box || !E || !E.id || (E.date_type && E.date_type !== '本番')) return;
      if (!Array.isArray(window.ECS_PARENTS)) return;
      box.style.display = '';
      seriesFillSelect();
      seriesShowNow();
    } catch (e) { console.error(e); }
  }
  function seriesLink(unlink) {
    const E = window.ECS_EDIT || {};
    const msg = document.getElementById('seriesLinkMsg');
    const sel = document.getElementById('seriesLinkSel');
    // 「＋ 追加」を押し忘れて、選んだだけで「結ぶ」を押したときも、その1件を入れる。
    const ids = unlink ? [] : seriesPicked.concat(sel.value && seriesPicked.indexOf(sel.value) < 0 ? [sel.value] : []);
    if (!unlink && ids.length === 0) { msg.textContent = '結ぶ相手の案件を選んでください。'; return; }
    if (unlink && !confirm('この案件を連日イベントから外しますか？（この案件は1日だけの案件に戻ります。ほかの日どうしの結びつきはそのままです）')) return;
    const tokenEl = document.querySelector('#projForm input[name="_token"]');
    msg.textContent = '保存しています…';
    fetch('/projects/series-link', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': tokenEl ? tokenEl.value : '' },
      body: JSON.stringify({ id: E.id, parent_id: '', parent_ids: ids })
    }).then(function (r) { return r.json().catch(function () { return { ok: false, message: '保存できませんでした（' + r.status + '）。' }; }); })
      .then(function (j) {
        msg.textContent = (j && j.message) || (j && j.ok ? '保存しました。' : '保存できませんでした。');
        if (j && j.ok) {
          E.parent_project_id = (j.root && j.root !== E.id) ? j.root : null;
          if (Array.isArray(j.list)) window.ECS_SERIES_DAYS = j.list;
          seriesPicked = [];
          seriesShowPicked(); seriesFillSelect(); seriesShowNow();
        }
      }).catch(function (e) { console.error(e); msg.textContent = '保存できませんでした。通信を確かめて、もう一度押してください。'; });
  }
  document.addEventListener('DOMContentLoaded', buildSeriesLink);

  // ===== 連日イベント（2026-09-15・FBシート No.16）=====
  // ⚠ 上の「予備日・リハ日・前日設営」とは同時に使えない（あちらは本番に付属する日、
  //   こちらは本番そのものが複数日）。両方チェックされたら、あとから押したほうを残す。
  function toggleSeries() {
    const on = document.getElementById('hasSeries').checked;
    document.getElementById('seriesBox').classList.toggle('open', on);
    document.getElementById('seriesMsg').style.display = on ? 'none' : '';
    if (on) {
      const sub = document.getElementById('hasSub');
      if (sub && sub.checked) { sub.checked = false; toggleSub(); }
      if (!document.querySelector('#seriesDates input')) addSeriesDate();
    }
  }
  // 日程を1行足す。行は何行でも足せる（送るときは series_dates[] などの配列＝同じ順番で並ぶ）。
  // 2026-10-16 baba要望「1つの案件は1回の登録で完結させたい」：
  //   行ごとに 種別（本番／リハ日／前日設営／予備日）・集合／解散・運営人数 を入れられる。
  //   時間と人数は空なら1日目と同じ（サーバーの createSeriesDays が正）。
  function addSeriesDate() {
    const box = document.getElementById('seriesDates');
    if (!box) return;
    const row = document.createElement('div');
    row.className = 'series-row';
    row.style.cssText = 'display:flex; gap:6px 8px; align-items:center; flex-wrap:wrap; margin-bottom:8px; padding-bottom:8px; border-bottom:1px dashed var(--line, #e5ddd0);';
    const label = document.createElement('span');
    label.className = 'series-label';
    label.style.cssText = 'font-size:12.5px; font-weight:700; color:var(--ink, #6b5544); min-width:5.5em;';
    const input = document.createElement('input');
    input.type = 'date';
    input.name = 'series_dates[]';
    const type = document.createElement('select');
    type.name = 'series_types[]';
    ['本番', 'リハ日', '前日設営', '予備日'].forEach(function (t) {
      const o = document.createElement('option'); o.value = t; o.textContent = t; type.appendChild(o);
    });
    type.onchange = renumberSeries;
    const mk = function (tag, attrs) { const el = document.createElement(tag); Object.keys(attrs).forEach(function (k) { el[k] = attrs[k]; }); return el; };
    const st = mk('input', { type: 'time', name: 'series_start[]', title: '集合（空なら1日目と同じ）' });
    const en = mk('input', { type: 'time', name: 'series_end[]', title: '解散（空なら1日目と同じ）' });
    const cnt = mk('input', { type: 'number', name: 'series_count[]', min: '0', placeholder: '人数', title: '運営人数（空なら1日目と同じ）' });
    cnt.style.width = '5.5em';
    const small = function (t) { const sp = document.createElement('span'); sp.style.cssText = 'font-size:12px; color:var(--muted, #8a7a66);'; sp.textContent = t; return sp; };
    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'btn ghost sm';
    del.textContent = '消す';
    del.onclick = function () { row.remove(); renumberSeries(); updateDangerHint(); };
    [label, input, type, small('集合'), st, small('〜 解散'), en, small('人数'), cnt, del].forEach(function (el) { row.appendChild(el); });
    box.appendChild(row);
    renumberSeries();
  }
  // 行の呼び名を振り直す＝本番は「本番◯日目」（1日目は上の開催日なので2から）、それ以外は種別の名前。
  function renumberSeries() {
    const box = document.getElementById('seriesDates');
    if (!box) return;
    let n = 1;
    Array.prototype.forEach.call(box.children, function (row) {
      const sp = row.querySelector('.series-label');
      const sel = row.querySelector('select');
      if (!sp || !sel) return;
      if (sel.value === '本番') { n++; sp.textContent = '本番' + n + '日目'; }
      else { sp.textContent = sel.value; }
    });
  }

  // ===== 前泊の集合時間：前泊ありのときだけ出す（2026-09-15・FBシート No.14）=====
  // ⚠ 隠しても入力した値は消さない（選び直したときに書き直さなくてよいように）。
  function toggleStayPre() {
    const sel = document.getElementById('lodgingSel');
    const row = document.getElementById('stayPreRow');
    if (!sel || !row) return;
    // ⚠ 「前泊」だけを探すと「前後泊あり」で欄が開かない（2026-09-18 に直した）。
    //   数える言葉はサーバー側の正本 App\Support\Lodging::PRE_STAY_WORDS と合わせること。
    const v = sel.value || '';
    row.style.display = (v.indexOf('前泊') >= 0 || v.indexOf('前後泊') >= 0) ? '' : 'none';
  }

  // ===== 確度（ヨミ）：確定以外なら見込み時期欄を開く =====
  function toggleYomi() {
    const v = document.querySelector('input[name="yomi"]:checked');
    const open = v && v.value !== '確定';
    document.getElementById('yomiBox').classList.toggle('open', open);
  }
  // 新規登録のときは、開いた時点で必ず「確定」に選び直す（2026-10-05 baba報告「Aヨミで出る」）。
  // ⚠ HTMLでは最初から「確定」だが、ブラウザが再読み込みや「戻る」のときに、前に選んだラジオを
  //   覚えていて戻してしまう。編集・複製・CSVから来たとき（ECS_EDIT あり）は元の値を使うので触らない。
  function resetYomiForNew() {
    if (window.ECS_EDIT) return;
    const k = document.querySelector('input[name="yomi"][value="確定"]');
    if (k) k.checked = true;
    toggleYomi();
  }
  resetYomiForNew();
  // 「戻る」で開き直したとき（ページがそのまま残っていて、上のスクリプトが走らない場合）。
  window.addEventListener('pageshow', function (e) { if (e.persisted) resetYomiForNew(); });
  toggleYomi(); // 初期表示

  // ===== 実施形態：オンラインならツール選択欄を開く =====
  function onFormatChange() {
    const v = document.getElementById('format').value;
    const online = v.indexOf('オンライン') !== -1;
    document.getElementById('toolBox').classList.toggle('open', online);
    const multiBase = v.indexOf('他拠点') !== -1;
    document.getElementById('locationBox').classList.toggle('open', multiBase);
    const arena = v.indexOf('ARENA') !== -1;
    document.getElementById('arenaBox').classList.toggle('open', arena);
    // ARENAのとき：欄は隠さない（baba要望）。専用の選択パネル(arenaBox)だけ下に出し、場所が空なら「ARENA」を自動入力
    if (arena) {
      const venue = document.getElementById('venue');
      if (venue && !venue.value) venue.value = 'ARENA';
      // 音響はアリーナのものを使う＝音響機材が空なら「会場音響」にチェック（2026-12-18 小沼さん）。
      // 選んであるときは触らない。チェックの欄がまだ無いとき（最初の表示）は送る値だけ入れる＝あとで作る欄がそれを見てチェックする。
      const audio = document.getElementById('audioSel');
      if (audio && !audio.value) {
        audio.value = '会場音響';
        const cb = document.querySelector('#audioPick input[type="checkbox"][value="会場音響"]');
        if (cb) cb.checked = true;
      }
    }
    if (typeof refreshNeedById === 'function') refreshNeedById('venue'); // M-2 色更新
  }
  onFormatChange(); // 初期表示

  // ===== 集合〜解散の拘束時間を計算（9時間超でリアルロングの目安）=====
  // 拘束時間は「社員」と「スタッフ」の2つ出す（2026-08-27 baba）。
  // スタッフの欄が空のときは社員の時間がそのまま使われるので、同じ数字を出す。
  // judgeLong … この行で「9時間超＝リアルロング」の目安を出すか。
  // ⚠ 目安を出すのは【スタッフの時間】だけ（2026-08-27 baba）。
  //   社員は前泊・積み込み・撤収で長くなることがあり、社員が9時間を超えていても
  //   スタッフが9時間以内なら案件としては「リアル」。社員の時間で判定すると
  //   本来リアルの案件がリアルロングに見えてしまう。
  //   ⚠ ここは見た目の話ではない＝リアル／リアルロングは【スタッフの手当（当日スタッフ費）】が
  //   変わるところなので、間違えるとお金が変わる（App\Support\FinanceItems の staff / staff_long）。
  function fillDuration(fieldId, startVal, endVal, who, judgeLong) {
    const f = document.getElementById(fieldId);
    if (!f) return;
    if (!startVal || !endVal) { f.textContent = who + ' —'; f.style.color = ''; return; }
    // 「午前」「午後」など字で入れた時間は計算できない＝空と同じ扱い（2026-12-07）。
    if (!/^\d{1,2}:\d{2}$/.test(startVal) || !/^\d{1,2}:\d{2}$/.test(endVal)) { f.textContent = who + ' —（時刻でないので計算しません）'; f.style.color = ''; return; }
    const [sh, sm] = startVal.split(':').map(Number);
    const [eh, em] = endVal.split(':').map(Number);
    const mins = (eh * 60 + em) - (sh * 60 + sm);
    if (mins <= 0) { f.textContent = who + ' 時間の指定を確認してください'; f.style.color = 'var(--danger)'; return; }
    const h = Math.floor(mins / 60), m = mins % 60;
    let txt = who + ' ' + h + '時間' + (m ? m + '分' : '');
    if (judgeLong && mins > 9 * 60) {
      txt += '（9時間超 → リアルロングの目安）';
      f.style.color = 'var(--warn)';
    } else {
      f.style.color = '';
    }
    f.textContent = txt;
  }

  // 時間の欄（.time-in）：時刻らしい書き方は「09:30」の形にそろえる。字（午前・午後など）はそのまま（2026-12-07）。
  function normalizeTimeText(v) {
    let t = String(v || '').trim().replace(/[０-９：]/g, function (ch) { return String.fromCharCode(ch.charCodeAt(0) - 0xFEE0); });
    let m;
    if ((m = t.match(/^(\d{1,2}):(\d{2})$/)))            return m[1].padStart(2, '0') + ':' + m[2];
    if ((m = t.match(/^(\d{1,2})(\d{2})$/)))              return m[1].padStart(2, '0') + ':' + m[2];
    if ((m = t.match(/^(\d{1,2})時(?:(\d{1,2})分?)?$/))) return m[1].padStart(2, '0') + ':' + (m[2] || '0').padStart(2, '0');
    if ((m = t.match(/^(\d{1,2})時半$/)))                 return m[1].padStart(2, '0') + ':30';
    return t;
  }
  document.querySelectorAll('input.time-in').forEach(function (el) {
    el.addEventListener('change', function () {
      const v = normalizeTimeText(el.value);
      if (v !== el.value) { el.value = v; if (el.id === 'startTime' || el.id === 'endTime' || el.id === 'staffMeetTime' || el.id === 'staffLeaveTime') updateDuration(); }
    });
  });

  function updateDuration() {
    const s = document.getElementById('startTime').value;
    const e = document.getElementById('endTime').value;
    const sm = document.getElementById('staffMeetTime');
    const sl = document.getElementById('staffLeaveTime');
    fillDuration('durationField', s, e, '社員', false);
    // スタッフ欄が空＝社員と同じ時間が出るので、社員の値で計算する。
    fillDuration('staffDurationField', (sm && sm.value) || s, (sl && sl.value) || e, 'スタッフ', true);
  }
  updateDuration(); // 初期表示

  // 「▼ 社員と同じ時間を入れる」＝社員の集合・解散をスタッフ欄にコピーする。
  // ※ 空のままでも社員の時間が出るが、「見て確かめた」ことが残るように入れられるようにした（2026-08-27 baba要望）。
  function copyEmployeeTimeToStaff() {
    const s = document.getElementById('startTime').value;
    const e = document.getElementById('endTime').value;
    if (!s && !e) { alert('先に社員の集合・解散時間を入れてください。'); return; }
    const sm = document.getElementById('staffMeetTime');
    const sl = document.getElementById('staffLeaveTime');
    if (sm) sm.value = s;
    if (sl) sl.value = e;
    updateDuration();
  }

  // ===== アサイン表からコピーして貼り付け（2026-08-27 baba要望）=====
  // ⚠ 読み取りはサーバー（POST /project-form/paste）にやらせる＝一括取込とまったく同じ道を通す。
  //   画面にもう1つ読み取りを書くと、片方だけ直して食い違う（この取込で何度も踏んでいる事故）。
  function togglePasteBox() {
    var b = document.getElementById('pasteBox');
    var open = (b.style.display === 'none');
    b.style.display = open ? '' : 'none';
    if (open) document.getElementById('pasteText').focus();
  }

  function pasteMsg(html) { document.getElementById('pasteMsg').innerHTML = html; }

  function pasteRead() {
    var text = document.getElementById('pasteText').value;
    if (!text.trim()) { pasteMsg('<span class="ng">先に貼り付けてください。</span>'); return; }

    pasteMsg('読み込んでいます…');
    var token = document.querySelector('#projForm input[name="_token"]').value;
    var fd = new FormData();
    fd.append('paste', text);
    fd.append('period', document.getElementById('pasteMonth').value);
    fd.append('_token', token);

    fetch('/project-form/paste', {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token }
    }).then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) {
          pasteMsg('<span class="ng">' + escHtml((d && d.message) || '読み込めませんでした。') + '</span>');
          return;
        }
        pasteFill(d);
      })
      .catch(function () {
        pasteMsg('<span class="ng">読み込みに失敗しました。通信を確認して、もう一度お試しください。</span>');
      });
  }

  // 欄に値を入れる。入れられたら true。
  // ⚠ プルダウンは「その選択肢が無ければ入れない」＝知らない値を勝手に足すと、
  //   マスタに無いものが選ばれた状態になり、保存してから気づくことになる。
  function pasteSet(name, value) {
    var radios = document.querySelectorAll('#projForm input[type="radio"][name="' + name + '"]');
    if (radios.length) {
      for (var i = 0; i < radios.length; i++) {
        if (radios[i].value === value) { radios[i].checked = true; pasteFire(radios[i]); return true; }
      }
      return false;
    }
    var el = document.querySelector('#projForm [name="' + name + '"]');
    if (!el) return false;
    if (el.tagName === 'SELECT') {
      for (var j = 0; j < el.options.length; j++) {
        if (el.options[j].value === value || el.options[j].text === value) {
          el.value = el.options[j].value; pasteFire(el); return true;
        }
      }
      return false;
    }
    el.value = value;
    pasteFire(el);
    return true;
  }

  // 値を入れたあと、その欄の「変わったときの処理」を動かす（拘束時間の計算など）。
  function pasteFire(el) {
    try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}
  }

  function pasteFill(d) {
    var ok = [], ng = [];

    Object.keys(d.fields).forEach(function (name) {
      var v = String(d.fields[name]);
      if (name === 'content_names') {
        // コンテンツはタグで持っているので、手で足すときと同じ道（addContent）を通す。
        v.split(',').forEach(function (c) {
          c = c.trim();
          if (c) addContent(c, CONTENTS.indexOf(c) === -1);
        });
        ok.push('コンテンツ');
        return;
      }
      (pasteSet(name, v) ? ok : ng).push(name + (v.length > 12 ? '' : '＝' + v));
    });

    updateDuration();

    var out = [];
    out.push('<span class="ok"><b>' + ok.length + ' 項目を入れました。</b></span>'
             + ' <b>まだ登録されていません。</b>中身を見て直してから、いちばん下の「確定」を押してください。');

    if (d.errors && d.errors.length) {
      out.push('<span class="ng">⚠ ' + escHtml(d.errors.join('／')) + '</span>');
    }
    if (ng.length) {
      out.push('<span class="warn">⚠ 入れられなかった欄：' + escHtml(ng.join('、'))
               + '<br>（選択肢に無い書き方でした。手で選んでください）</span>');
    }
    if (d.unmapped && d.unmapped.length) {
      out.push('<span class="warn">⚠ ECSに置き場所が無い項目：' + escHtml(d.unmapped.join('、')) + '</span>');
    }
    if (d.people && d.people.length) {
      // ⚠ この画面は案件だけ。人（アサイン）は入らないので、はっきり伝える。
      out.push('<span class="warn">⚠ 貼り付けの中に <b>' + d.people.length + ' 名</b>の名前がありましたが、'
               + '<b>この画面では人は入りません</b>（' + escHtml(d.people.join('、')) + '）。<br>'
               + '人ごと入れたいときは <a href="/past-import">アサイン表の取込</a> をお使いください。</span>');
    }
    if (d.slots) {
      out.push('<span class="warn">※「メンバー」の空き枠が ' + d.slots + ' 件ありました（運営人数に数えています）。</span>');
    }
    if (d.more > 0) {
      out.push('<span class="warn">⚠ 貼り付けの中に案件が <b>' + (d.more + 1) + ' 件</b>ありました。'
               + '<b>この画面は先頭の1件だけ</b>を入れています。<br>'
               + 'まとめて入れたいときは <a href="/past-import">アサイン表の取込</a> をお使いください。</span>');
    }

    pasteMsg(out.join('<br>'));
  }

  // ===== 区分（通常／追加案件）：アサインMTG日を基準に自動判定＋手動修正 =====
  // アサインMTG日は共通設定（/settings）でDB保存された値を使う（window.ECS_ASSIGN_MTG_DATE）。
  // 未設定（null）のときは自動判定せず、手動で選んでもらう。
  // ⚠ MTG日は拠点ごとに違う（2026-08-26 baba要望）。いま選んでいる登録拠点の基準日を都度引く
  //   ＝1つに固定すると、拠点を変えても追加案件の判定が変わらない。
  const MTG_BY_OFFICE = window.ECS_ASSIGN_MTG_BY_OFFICE || {};
  function mtgDate() {
    const sel = document.getElementById('officeSel');
    const iso = MTG_BY_OFFICE[sel ? sel.value : ''] || null;
    return iso ? new Date(iso + 'T00:00:00') : null;
  }
  function mtgLabel() {
    const d = mtgDate();
    return d ? ((d.getMonth() + 1) + '/' + d.getDate()) : '';
  }
  // そのMTGで見る月＝MTGの月の2か月後（12/23のMTG → 2月。2026-12-17 小沼さん）。「YYYY-MM」で返す。
  // ⚠ 正本は AssignMtg::coveredMonth／isExtra（PHP）。変えるときは両方。
  function mtgCoveredMonth() {
    const d = mtgDate();
    if (!d) return '';
    const c = new Date(d.getFullYear(), d.getMonth() + 2, 1);
    return c.getFullYear() + '-' + String(c.getMonth() + 1).padStart(2, '0');
  }
  function coveredLabel() {
    const m = mtgCoveredMonth();
    return m ? (Number(m.slice(5)) + '月') : '';
  }
  // 開催日（YYYY-MM-DD）。未定にチェック・空なら ''。
  function eventDateValue() {
    const tbd = document.getElementById('dateTbd');
    const el = document.getElementById('startDate');
    if ((tbd && tbd.checked) || !el) return '';
    return el.value || '';
  }
  let manualAddtl = false;
  function initAddtl() {
    const MTG_DATE = mtgDate();
    if (MTG_DATE) {
      const today = new Date();
      // MTG日より後の登録 かつ 開催日がそのMTGで見た月まで → 追加案件。先の月・未定は通常案件（次のMTGで見る）。
      const ev = eventDateValue();
      const isAddtl = today > MTG_DATE && ev !== '' && ev.slice(0, 7) <= mtgCoveredMonth();
      const target = document.querySelector('input[name="addtl"][value="' + (isAddtl ? '追加案件' : '通常案件') + '"]');
      if (target) target.checked = true;
    }
    updateAddtlNote();
  }
  function onAddtlChange() { manualAddtl = true; updateAddtlNote(); }
  function updateAddtlNote() {
    const note = document.getElementById('addtlNote');
    if (!note) return;
    const officeSel = document.getElementById('officeSel');
    const officeName = escHtml(officeSel && officeSel.value ? officeSel.value : 'この拠点');   // 下でHTMLに入れるだけなので、ここで直しておく
    if (!mtgDate()) {
      note.innerHTML = '<b>' + officeName + '</b>のアサインMTG日が<b>未設定</b>です'
        + '（共通設定で拠点ごとに登録できます）。区分は手動で選んでください。';
      return;
    }
    const MTG_LABEL = mtgLabel();
    const sel = document.querySelector('input[name="addtl"]:checked');
    if (!sel) return;
    const v = sel.value;
    if (manualAddtl) {
      note.innerHTML = '手動で「<b>' + escHtml(v) + '</b>」に設定しています（既定は' + officeName
        + 'の直近アサインMTG ' + MTG_LABEL + ' 基準の自動判定）。';
    } else if (v === '追加案件') {
      note.innerHTML = officeName + 'の直近のアサインMTG（' + MTG_LABEL + '・' + coveredLabel()
        + 'まで見た回）より後の登録で、開催日が' + coveredLabel() + 'までのため、自動で<b>追加案件</b>にしました。手動で変更できます。';
    } else if (new Date() > mtgDate()) {
      note.innerHTML = '<b>通常案件</b>です（' + officeName + 'の直近のアサインMTG ' + MTG_LABEL + ' は'
        + coveredLabel() + 'までを見た回。開催日が未定・' + coveredLabel() + 'より先の月は、次のMTGで見るので通常案件）。';
    } else {
      note.innerHTML = officeName + 'の直近のアサインMTG（' + MTG_LABEL
        + '）までに登録された<b>通常案件</b>です。';
    }
  }
  // 開催日・未定を変えたら判定し直す（新しく登録するときだけ。編集・複製・CSVから来たときは元の区分のまま）。
  ['startDate', 'dateTbd'].forEach(function (id) {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', function () {
      if (window.ECS_EDIT) return;
      if (manualAddtl) { updateAddtlNote(); } else { initAddtl(); }
    });
  });
  // 登録拠点を選び直したら、その拠点のMTG日で判定し直す（手動で選んでいればそれを尊重）。
  function refreshAddtlForOffice() {
    if (manualAddtl) { updateAddtlNote(); } else { initAddtl(); }
  }
  initAddtl(); // 初期表示

  // ===== 案件名（コンテンツ）：検索して複数選択（タグ入力）=====
  // 候補はコンテンツ台帳（マスタ）から。並びは台帳の上からの順番（マスタ管理と同じ）。
  // ⚠ 以前は台帳が空のとき昔のベタ書き12件を出していたが、台帳に無いコンテンツが
  //   選べてしまい本物に見えるのでやめた（2026-08-24）。空なら空のまま＝
  //   「マスタ管理でコンテンツを登録してください」と気づける。
  const CONTENTS = window.ECS_CONTENT_OPTIONS || [];
  const selectedContents = [];
  // このうち「この案件だけで使う（台帳に登録しない）」を選んだ名前。単発コンテンツ。
  const oneOffContents = [];
  // 入力された名前をそのまま画面に出すと、記号（< > & など）で表示が崩れることがあるので置き換える。
  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (ch) {
      return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[ch];
    });
  }
  function isOneOff(c) { return oneOffContents.indexOf(c) !== -1; }
  function renderContentTags() {
    document.getElementById('contentTags').innerHTML = selectedContents.map(function(c, i) {
      var mark = isOneOff(c) ? '<span class="oneoff-mark" title="この案件だけで使います（コンテンツ台帳には登録しません）">単発</span>' : '';
      return '<span class="tag">' + escHtml(c) + mark + '<b onclick="removeContent(' + i + ')">×</b></span>';
    }).join('');
    if (typeof refreshNeedById === 'function') refreshNeedById('contentBox'); // M-2 色更新
    updateUndokaiNote(); // 「運動会」が含まれていれば備考の注意を出す
  }
  // コンテンツに「運動会」が含まれるとき、備考に「種目を入力」の注意を出す
  function updateUndokaiNote() {
    var hasUndokai = selectedContents.some(function (c) { return c.indexOf('運動会') !== -1; });
    ['undokaiNote', 'undokaiNoteTop'].forEach(function (id) {
      var note = document.getElementById(id);
      if (note) note.style.display = hasUndokai ? '' : 'none';
    });
  }
  function removeContent(i) {
    var c = selectedContents[i];
    selectedContents.splice(i, 1);
    var o = oneOffContents.indexOf(c);
    if (o !== -1) oneOffContents.splice(o, 1);
    renderContentTags(); renderContentSuggest();
  }
  function addContent(c, oneOff) {
    if (c && selectedContents.indexOf(c) === -1) {
      selectedContents.push(c);
      if (oneOff && !isOneOff(c)) oneOffContents.push(c);
      renderContentTags();
    }
    var s = document.getElementById('contentSearch');
    s.value = ''; renderContentSuggest(); s.focus();
  }
  // 入力中の名前をそのまま追加する。名前を onmousedown の中に書き込まずに済むので、
  // 「'」などの記号が入った名前でも壊れない。
  function addTypedContent(oneOff) {
    var s = document.getElementById('contentSearch');
    addContent(s.value.trim(), oneOff);
  }
  function renderContentSuggest() {
    var s = document.getElementById('contentSearch');
    var q = s.value.trim();
    var box = document.getElementById('contentSuggest');
    var items = CONTENTS.filter(function(c) { return selectedContents.indexOf(c) === -1; });
    if (q) items = items.filter(function(c) { return c.indexOf(q) !== -1; });
    var html = items.map(function(c) { return '<div class="item" data-name="' + escHtml(c) + '" onmousedown="addContent(this.dataset.name)">' + escHtml(c) + '</div>'; }).join('');
    if (q && CONTENTS.indexOf(q) === -1 && selectedContents.indexOf(q) === -1) {
      // 台帳に無い名前は、使い方が2通りあるので選べるようにする。
      // ①その案件限りの単発コンテンツ → 台帳を増やさない（既定として上に置く）
      // ②これから定番で使うコンテンツ → 台帳に登録して次から候補に出す
      var qs = escHtml(q);
      html += '<div class="item add-new" onmousedown="addTypedContent(true)">＋「' + qs + '」をこの案件だけで使う'
            + '<span class="add-new-note">コンテンツ台帳には登録しません（その案件限りのとき）</span></div>'
            + '<div class="item add-new" onmousedown="addTypedContent(false)">＋「' + qs + '」を新しいコンテンツとして台帳に登録する'
            + '<span class="add-new-note">次から候補に出ます。似た名前が上に無いか確認してください</span></div>';
    }
    box.innerHTML = html;
    box.classList.toggle('open', html !== '' && document.activeElement === s);
  }
  (function() {
    var s = document.getElementById('contentSearch');
    s.addEventListener('input', renderContentSuggest);
    s.addEventListener('focus', renderContentSuggest);
    s.addEventListener('blur', function() { setTimeout(function() { document.getElementById('contentSuggest').classList.remove('open'); }, 150); });
    renderContentTags();
  })();

  // ===== 複数案件：ありなら「次の日程を追加」ボタンを表示 =====
  function onMultiChange() {
    const sel = document.querySelector('input[name="multi"]:checked');
    const multiOn = sel && sel.value === 'あり';
    const subOn = document.getElementById('hasSub').checked;
    document.getElementById('addNextBtn').style.display = (multiOn || subOn) ? '' : 'none';
  }
  onMultiChange(); // 初期表示

  // ===== 保存（DBへ実際に送信）=====
  // 選んだコンテンツと「下書き/募集中」を隠しフィールドに入れてフォーム送信する。
  // 新しく登録する前に「同じ日・同じ会社の案件がもうありますが、登録しますか？」と聞く（🐞#21・2026-12-25）。
  // ⚠ 知らせるだけ。調べられない・時間がかかるときは、そのまま登録へ進む（登録を止めない）。
  //   直すとき（案件IDあり）と、Salesforce受信箱の「✏ 編集」では聞かない（受信箱はカードに注意が出る）。
  let dupBusy = false;
  function askDuplicate(go) {
    if (dupBusy) return;
    const f = document.getElementById('projForm');
    const client = document.getElementById('client').value.trim();
    const dates = [document.getElementById('startDate').value];
    const series = f.querySelector('[name="has_series"]');
    if (series && series.checked) f.querySelectorAll('input[name="series_dates[]"]').forEach(function (i) { dates.push(i.value); });
    const days = dates.filter(Boolean);
    if (document.getElementById('projectIdField').value || f.querySelector('[name="sf_item_id"]') || !client || !days.length) { go(); return; }
    const q = new URLSearchParams();
    q.set('client', client);
    days.forEach(function (d) { q.append('dates[]', d); });
    const sub = document.getElementById('hasSub'), parent = document.getElementById('parentProject');
    if (sub && sub.checked && parent && parent.value) q.set('parent', parent.value);
    dupBusy = true;
    const stop = new AbortController();
    const timer = setTimeout(function () { stop.abort(); }, 4000);
    fetch('/project-form/duplicates?' + q.toString(), { headers: { Accept: 'application/json' }, signal: stop.signal })
      .then(function (r) { return r.ok ? r.json() : { rows: [] }; })
      .catch(function () { return { rows: [] }; })
      .then(function (d) {
        clearTimeout(timer);
        dupBusy = false;
        const rows = d.rows || [];
        if (rows.length && !confirm('⚠ 同じ日・同じ会社の案件が、もうあります。\n\n・' + rows.slice(0, 5).join('\n・')
          + (rows.length > 5 ? '\n・ほか' + (rows.length - 5) + '件' : '')
          + '\n\n二重の登録でなければ「OK」、やめるときは「キャンセル」を押してください。')) return;
        go();
      });
  }
  function submitForm(intent) {
    if (!check()) return;
    if (!confirmDanger()) return;
    askDuplicate(function () { sendForm(intent); });
  }
  function sendForm(intent) {
    document.getElementById('contentNamesField').value = selectedContents.join(',');
    // 「この案件だけで使う」を選んだ名前も一緒に送る（この名前は台帳に登録されない）
    document.getElementById('oneoffNamesField').value = oneOffContents.join(',');
    document.getElementById('intentField').value = intent;
    markCsvDoneBeforeSubmit();
    document.getElementById('projForm').submit();
  }
  // CSV取込のエラー行から来て登録するとき、その行番号を localStorage に記録する。
  // → 取込タブがこれを受け取り、その行を「✓ 登録済み」に変える（登録できたと分かる）。
  function markCsvDoneBeforeSubmit() {
    if (!window.ECS_FROM_CSV) return;
    const line = window.ECS_EDIT && window.ECS_EDIT._csvLine;
    if (!line) return;
    try {
      const done = JSON.parse(localStorage.getItem('ecs_csv_done') || '[]');
      if (done.indexOf(line) === -1) done.push(line);
      localStorage.setItem('ecs_csv_done', JSON.stringify(done));
    } catch (e) {}
  }
  // 「同じ内容で次の日程を追加」＝保存したあと、同じ内容の新規フォームがもう一度開く
  // （開催日だけ空。サーバー側 store() が ?copy= 付きで開き直す・2026-08-21 baba）
  function saveAndNext() { submitForm('next'); }
  function saveDraft() { submitForm('draft'); }
  // 2026-12-03 小沼さん：確認の窓（confirm）は画面のいちばん上に出て目線が飛ぶので、
  //   ボタンの所で「2度押し」にした。1回目＝入力チェックをしてボタンが赤い「もう一度押すと確定」に変わる。
  //   3秒以内にもう1回押すと保存。押さなければ元の「確定」に戻る（押し間違いの保存は防ぐ）。
  // 2026-12-03 小沼さん：危険日の確認窓（上に出る）で「OK」を押したら、そのまま確定（保存）する。
  //   窓で一度確かめているので、もう一度押させない。危険日でないときだけ2度押しにする。
  // 2026-12-07 小沼さん：2度押しはやめて「1回で確定」に戻した（「大人だし。とっても重要じゃないし」）。
  //   2度押しだと、3秒以内に2回目を押さないと保存されず、ヨミなどを直したのに「戻った」ように見えていた。
  //   入力チェックと危険日の確認窓はそのまま（危険日のときだけ確認が出る）。
  function savePublish(btn) {
    if (!check()) return;
    if (!confirmDanger()) return;
    askDuplicate(function () {
      if (btn) { btn.disabled = true; btn.textContent = '保存しています…'; }
      sendForm('publish');
    });
  }

  // ===== M-7 危険日（高負荷日）の警告 =====
  // この案件の「規模・実施形態・運営人数」をフォームから読み取る
  function currentCaseInput() {
    const scaleEl = document.querySelector('input[name="scale"]:checked');
    const fmtText = document.getElementById('format').value;
    const need = parseInt(document.getElementById('requiredCount').value, 10) || 0;
    return { scale: scaleEl ? scaleEl.value : '', fmt: ECS_fmtCode(fmtText), need: need, name: 'この案件' };
  }
  // 同じ日に開催される既存案件を返す。DBから渡された ECS_DAY_LOAD を使う。
  // ⚠ 見本の ECS_casesOnDate（/ecs/data/cases.js＝凍結モック）は、DBのデータが
  //   渡されていないときの保険としてだけ残す（本番では ECS_DAY_LOAD が入る）。
  //   編集中の案件はサーバー側で除いてあるので、自分を二重に数えることはない。
  // 拠点のまとまり（東北→東京）。正本＝App\Support\OfficeScope::groupOf と同じ考え方。
  function officeGroupOf(o) {
    o = (o || '').trim() || '東京';
    const inc = window.ECS_OFFICE_INCLUDES || {};
    for (const parent in inc) { if ((inc[parent] || []).indexOf(o) >= 0) return parent; }
    return o;
  }
  // ⚠ 数えるのは「登録する拠点」の案件だけ（2026-12-21 小沼さん。前は全国の案件を全部数えていて、名古屋などで厳しすぎた）。
  function casesOnDate(iso, g) {
    if (window.ECS_DAY_LOAD) {
      return (window.ECS_DAY_LOAD[iso] || []).filter(function (it) { return !it.group || it.group === g; });
    }
    return (typeof ECS_casesOnDate === 'function') ? ECS_casesOnDate(iso) : [];
  }
  // 開催日に「既存案件＋この案件」を並べて危険判定する。日付未定なら null
  function dangerForForm() {
    const dateTbd = document.getElementById('dateTbd');
    const iso = document.getElementById('startDate').value;
    if (!iso || (dateTbd && dateTbd.checked)) return null;
    return dangerOn(iso, officeGroupOf((document.getElementById('officeSel') || {}).value));
  }
  // 1つの日×1つの拠点を判定する。need＝その日だけの運営人数（空なら1日目と同じ）
  function dangerOn(iso, group, need) {
    const mine = currentCaseInput();
    if (need) mine.need = need;
    const items = casesOnDate(iso, group).concat([mine]);
    // 7割の線も登録する拠点のスタッフ数で見る（直近3か月にエントリーした人・2026-12-22）
    const res = ECS_dangerCheck(items, (typeof window.ECS_activeStaffFor === 'function' ? window.ECS_activeStaffFor(group) : undefined));   // 古い cases.js がキャッシュに残っていても止まらない
    res.iso = iso; res.group = group; res.existing = items.length - 1;
    return res;
  }
  // 危険日に当たる「日×拠点」を全部返す（2026-12-25 説明会）。
  //  ・日＝開催日＋連日イベントで足した日（リハ・設営・予備日も）
  //  ・拠点＝登録拠点＋巻き取りをお願いする拠点（実施するのは相手なので、相手の拠点の忙しさも見る）
  function dangerAll() {
    const dateTbd = document.getElementById('dateTbd');
    const own = officeGroupOf((document.getElementById('officeSel') || {}).value);
    const groups = [own];
    document.querySelectorAll('#sharePick [data-share-office]').forEach(function (r) {
      const cb = r.querySelector('input[type=checkbox]');
      const kind = r.querySelector('select');
      const g = officeGroupOf(r.dataset.shareOffice);
      if (cb && cb.checked && kind && kind.value === '巻き取り' && groups.indexOf(g) < 0) groups.push(g);
    });
    const days = [];
    const iso = document.getElementById('startDate').value;
    if (iso && !(dateTbd && dateTbd.checked)) days.push({ iso: iso });
    const series = document.getElementById('hasSeries');
    if (series && series.checked) {
      document.querySelectorAll('#seriesDates .series-row').forEach(function (row) {
        const d = row.querySelector('input[type=date]');
        const n = row.querySelector('input[type=number]');
        if (d && d.value && !days.some(function (x) { return x.iso === d.value; })) days.push({ iso: d.value, need: parseInt(n && n.value, 10) || 0 });
      });
    }
    const out = [];
    days.forEach(function (d) {
      groups.forEach(function (g) {
        const res = dangerOn(d.iso, g, d.need);
        if (res.danger) out.push(res);
      });
    });
    return out;
  }
  // 開催日の下のヒントを更新
  function updateDangerHint() {
    const box = document.getElementById('dangerHint');
    const res = dangerForForm();
    // 開催日×登録拠点のほかに、危険日に当たるもの（連日の2日目以降・巻き取りをお願いする拠点）
    const others = dangerAll().filter(function (r) { return !res || r.iso !== res.iso || r.group !== res.group; });
    if (!res && !others.length) { box.style.display = 'none'; return; }
    box.style.display = '';
    box.classList.toggle('warn', !!(res && res.danger) || others.length > 0);
    const more = others.map(function (r) {
      return '<div>⚠ <b>' + escHtml(r.iso.slice(5).replace('-', '/')) + '（' + escHtml(r.group) + '）も危険日（高負荷日）かもしれません</b>'
        + '<ul class="dh-reasons"><li>' + r.reasons.map(escHtml).join('</li><li>') + '</li></ul></div>';
    }).join('') + (others.length && !(res && res.danger) ? '👉 アサイン担当に確認はしましたか？' : '');
    if (!res) { box.innerHTML = more; return; }
    let html = '📅 この日の' + escHtml(officeGroupOf((document.getElementById('officeSel') || {}).value)) + 'の案件は <b>' + res.count + '件</b>（既存' + res.existing + '件＋この案件）・必要スタッフ数の合計 <b>' + res.needSum + '名</b>';
    if (res.danger) {
      html = '⚠ <b>危険日（高負荷日）かもしれません</b><br>' + html
        + '<ul class="dh-reasons"><li>' + res.reasons.map(escHtml).join('</li><li>') + '</li></ul>'
        + '👉 アサイン担当に確認はしましたか？';
    }
    box.innerHTML = html + more;
  }
  // 保存前の確認ポップアップ。危険日でなければそのまま true
  function confirmDanger() {
    const list = dangerAll();
    if (!list.length) return true;
    const msg = '⚠ 「危険日（高負荷日）」かもしれない日があります。\n\n'
      + list.map(function (r) { return '【' + r.iso + '・' + r.group + '】\n・' + r.reasons.join('\n・'); }).join('\n\n') + '\n\n'
      + 'スタッフの手が足りなくなる恐れがあります。\n'
      + '👉 アサイン担当に確認はしましたか？\n\n'
      + 'このまま登録しますか？';
    return confirm(msg);
  }

  // ===== サンプルで入力してみる（動きの確認用）=====
  // わざと危険日（既存の大型案件が重なる日）に合わせ、保存時の警告が見えるようにしています
  function loadFormSample() {
    // 案件名（コンテンツ）
    selectedContents.length = 0;
    oneOffContents.length = 0;
    selectedContents.push('水合戦');
    if (document.getElementById('contentTbd').checked) { document.getElementById('contentTbd').checked = false; onTbd(document.getElementById('contentTbd')); }
    renderContentTags();
    // 開催日＝既存の大型案件が重なる日（今日から12日後）に合わせる
    const d = ECS_caseDate(12);
    const iso = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    if (document.getElementById('dateTbd').checked) { document.getElementById('dateTbd').checked = false; onTbd(document.getElementById('dateTbd')); }
    document.getElementById('startDate').value = iso;
    // 案件規模＝大型
    const big = document.querySelector('input[name="scale"][value="大型"]'); if (big) big.checked = true;
    // 実施形態＝リアル
    document.getElementById('format').value = 'イベント東(リアル)';
    onFormatChange();
    // 運営人数＝全体18名・うちIKUSA 12名（仮チェックは外す）
    if (document.getElementById('countTentative').checked) { document.getElementById('countTentative').checked = false; onTbd(document.getElementById('countTentative')); }
    document.getElementById('requiredCount').value = '18';
    document.getElementById('ikusaCount').value = '12';
    // その他の見本
    const setVal = function (id, v) { const el = document.getElementById(id); if (el) el.value = v; };
    setVal('client', 'サンプル株式会社');
    setVal('venue', '千葉県柏市柏の葉6-1 〇〇公園（屋外）');
    setVal('guestNum', '120');
    setVal('teamCount', '8');
    setVal('startTime', '08:00');
    setVal('endTime', '17:00');
    if (typeof updateDuration === 'function') updateDuration();
    // 色とヒントを更新
    refreshAllNeed();
    updateDangerHint();
    alert('✓ サンプルを入力しました。\nこの日は既存の大型案件と重なる「危険日」です。\n開催日の下の赤い表示と、保存時の警告を確認してみてください。');
    document.getElementById('startDate').scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  // 足りない項目は「1つずつ」ではなく「まとめて」出す（2026-08-21 baba要望）。
  // 1つ直すたびに押し直して次を言われる、を繰り返さずに済むようにするため。
  // サーバー側（ProjectController::store）は元々まとめて返している＝出し方をそろえた。
  function check() {
    const date = document.getElementById('startDate').value;
    // 「6〜8」のような範囲でも「入力あり」と数える（数字が1つでもあればOK）。
    // ⚠ parseInt だけだと全角や「6〜8」で 0 になり、入力済みなのに怒られる。
    // ⚠ 人数の欄は「全体人数」と「IKUSA」の2つある（2026-09-18）。読み方は同じなので1つにまとめる。
    const headcountOf = function (id) {
      const el = document.getElementById(id);
      const raw = String((el && el.value) || '')
        .replace(/[０-９]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 65248); });
      const nums = raw.match(/\d+/g) || [];
      return nums.length ? Math.max.apply(null, nums.map(Number)) : 0;
    };
    const count = headcountOf('requiredCount');
    const ikusa = headcountOf('ikusaCount');
    const missing = [];   // 足りないものの文章
    let firstEl = null;   // 最初に直してほしい欄（あとでそこへ移動する）

    function add(message, el) {
      missing.push(message);
      if (!firstEl) firstEl = el;
    }

    if (selectedContents.length === 0 && !document.getElementById('contentTbd').checked) {
      add('案件名（コンテンツ）を選ぶか、「コンテンツ未定」にチェックを入れてください。', document.getElementById('contentBox'));
    }
    if (!date && !document.getElementById('dateTbd').checked) {
      add('開催日を入力するか、「日付未定」にチェックを入れてください。', document.getElementById('startDate'));
    }
    // 「アサイン不要」なら0名でよい（2026-10-09・サーバーの判定と同じ）。
    const noAssign = document.getElementById('noAssign').checked;
    if (count < 1 && !document.getElementById('countTentative').checked && !noAssign) {
      add('運営人数（全体人数）を入力するか、「人数は仮（未定）」にチェックを入れてください。', document.getElementById('requiredCount'));
    }

    if (missing.length === 0) return true;

    const head = missing.length === 1
      ? '次の項目が足りません。'
      : '次の ' + missing.length + ' 件が足りません。';
    alert(head + '\n\n' + missing.map(function (m) { return '・' + m; }).join('\n'));

    // 赤い枠を付け直して、最初の欄まで画面を動かす（どこを直すか探さなくていいように）
    if (typeof refreshAllNeed === 'function') refreshAllNeed();
    if (firstEl && firstEl.scrollIntoView) {
      firstEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (firstEl.focus) { try { firstEl.focus({ preventScroll: true }); } catch (e) { firstEl.focus(); } }
    }
    return false;
  }

  // ===== M-2 入力欄の3段階色分け（赤＝必須が空／黄＝後で必要が空・未定／白＝入力済み）=====
  function isFilled(f) {
    if (f.id === 'contentBox') return selectedContents.length > 0;
    return (f.value || '').trim() !== '';
  }
  function refreshNeed(f) {
    const level = f.getAttribute('data-need'); // 'req'（赤） or 'later'（黄）
    if (!level) return;
    f.classList.remove('need-red', 'need-yellow');
    if (f.dataset.tbd === '1') { f.classList.add('need-yellow'); return; } // 未定にした欄は黄色
    if (isFilled(f)) return;                                                // 入力済み＝白（クラスなし）
    f.classList.add(level === 'req' ? 'need-red' : 'need-yellow');          // 空＝赤 or 黄
  }
  function refreshNeedById(id) { const f = document.getElementById(id); if (f) refreshNeed(f); }
  function refreshAllNeed() { document.querySelectorAll('[data-need]').forEach(refreshNeed); }

  // 「未定」チェックの動作＝欄を休みにして黄色に（開催日はメモ欄も開く）
  // ⚠ data-tbd-for は「,」でつないで複数の欄を指せる（2026-09-18）。
  //   運営人数は「全体人数」と「IKUSA」の2欄あるが、仮（未定）のチェックは1つでまとめて効かせる。
  function onTbd(cb) {
    const ids = (cb.getAttribute('data-tbd-for') || '').split(',')
      .map(function (s) { return s.trim(); }).filter(Boolean);
    let hit = false;
    ids.forEach(function (id) {
      const f = document.getElementById(id);
      if (!f) return;
      hit = true;
      f.dataset.tbd = cb.checked ? '1' : '';
      if (f.id === 'contentBox') {
        const s = document.getElementById('contentSearch');
        if (s) s.disabled = cb.checked;
        f.classList.toggle('contentBox-tbd', cb.checked);
      } else {
        f.disabled = cb.checked;
      }
      refreshNeed(f);
    });
    if (!hit) return;
    const memoId = cb.getAttribute('data-memo');
    if (memoId) { const memo = document.getElementById(memoId); if (memo) memo.style.display = cb.checked ? '' : 'none'; }
  }

  // イベント時間未定：入場・開始・終了の3つをまとめて「未定」にする（2026-08-21 baba）。
  // 未定のあいだは3つの欄を空にして触れないようにし、黄色（後で必要）の色付けもそろえる。
  function onEventTimeTbd(cb) {
    ['event_enter_time', 'event_start_time', 'event_end_time'].forEach(function (name) {
      const el = document.querySelector('[name="' + name + '"]');
      if (!el) return;
      if (cb.checked) el.value = '';
      el.disabled = cb.checked;
      el.dataset.tbd = cb.checked ? '1' : '';
      if (typeof refreshNeed === 'function') refreshNeed(el);
    });
  }

  // 入力・選択のたびに色を更新
  document.querySelectorAll('[data-need]').forEach(function (f) {
    const ev = (f.tagName === 'SELECT') ? 'change' : 'input';
    f.addEventListener(ev, function () { refreshNeed(f); });
  });
  document.querySelectorAll('.tbd-check').forEach(function (cb) {
    cb.addEventListener('change', function () { onTbd(cb); });
  });
  refreshAllNeed(); // 初期表示

  // ===== 開催日の曜日表示（日付の右）=====
  // 日付だけだと土日か平日か分からず、集合時間や人数の判断がしづらいため（2026-08-21 baba）。
  function updateDow() {
    const el    = document.getElementById('startDate');
    const badge = document.getElementById('startDateDow');
    if (!el || !badge) return;
    const iso = el.value;
    if (!iso) { badge.style.display = 'none'; badge.textContent = ''; return; }
    const parts = iso.split('-');
    const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    if (isNaN(d.getTime())) { badge.style.display = 'none'; return; }
    // 表示は案件一覧と同じ「2026/8/21（金）」の形にそろえる（2026-08-21 baba）。
    const names = ['日', '月', '火', '水', '木', '金', '土'];
    const w = d.getDay();
    badge.textContent = d.getFullYear() + '/' + (d.getMonth() + 1) + '/' + d.getDate() + '（' + names[w] + '）';
    badge.className = 'dow-badge' + (w === 0 ? ' sun' : (w === 6 ? ' sat' : ''));
    badge.style.display = '';
  }

  // ===== M-7 危険日ヒントの更新タイミング（開催日・規模・実施形態・運営人数の変更時）=====
  ['startDate', 'dateTbd', 'format', 'requiredCount', 'officeSel'].forEach(function (id) {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', updateDangerHint);
  });
  ['change', 'input'].forEach(function (ev) {
    const el = document.getElementById('startDate');
    if (el) el.addEventListener(ev, updateDow);
  });
  updateDow(); // 初期表示（編集・複製で開いたとき用）
  document.querySelectorAll('input[name="scale"]').forEach(function (r) {
    r.addEventListener('change', updateDangerHint);
  });
  // 連日の日付・人数、巻き取りをお願いする拠点を変えたとき（行はあとから増えるので、箱ごと見張る）
  ['seriesDates', 'sharePick', 'hasSeries'].forEach(function (id) {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', updateDangerHint);
  });
  updateDangerHint(); // 初期表示

  // ===== 編集モード：保存済みの値を各欄に流し込む =====
  // window.ECS_EDIT（Bladeが埋め込み）に案件データが入っていれば、その内容で上書きする。
  // 流し込むのは store() が実際に保存している項目だけ（ロゴ等のモック項目は対象外）。
  function applyEdit() {
    const E = window.ECS_EDIT;
    if (!E) return; // 新規登録のときは何もしない

    // --- コンテンツ（タグ入力）---
    if (Array.isArray(E.content_names)) {
      selectedContents.length = 0;
      oneOffContents.length = 0;
      E.content_names.forEach(function (n) { if (n) selectedContents.push(n); });
      // 台帳に無いもの＝単発コンテンツ。印を復元して、保存し直しても台帳に登録されないようにする。
      if (Array.isArray(E.oneoff_content_names)) {
        E.oneoff_content_names.forEach(function (n) { if (n) oneOffContents.push(n); });
      }
      renderContentTags();
    }

    // --- そのまま値を入れる欄（id指定）---
    const setVal = function (id, v) { const el = document.getElementById(id); if (el && v != null) el.value = v; };
    setVal('startDate', E.start_date);
    setVal('format', E.format);
    setVal('client', E.client);
    setVal('venue', E.location);
    setVal('startTime', E.start_time);
    setVal('endTime', E.end_time);
    // 0なしの「7:00」は時刻の欄に出せないので、「07:00」にそろえてから入れる（2026-10-28）。
    setVal('staffMeetTime', (E.staff_meet_time || '').replace(/^(\d):/, '0$1:'));
    setVal('staffLeaveTime', (E.staff_leave_time || '').replace(/^(\d):/, '0$1:'));
    setVal('requiredCount', E.required_count);
    setVal('ikusaCount', E.ikusa_count);   // 運営人数（IKUSA）。⚠ ここを忘れると編集で空に見える
    setVal('guestNum', E.guest_count);
    setVal('teamCount', E.team_count);

    // --- そのまま値を入れる欄（name指定）---
    const setByName = function (name, v) { const el = document.querySelector('[name="' + name + '"]'); if (el && v != null) el.value = v; };
    setByName('event_enter_time', E.event_enter_time);
    setByName('event_start_time', E.event_start_time);
    setByName('event_end_time', E.event_end_time);
    setByName('lodging', E.lodging);
    // 前泊の集合時間（2026-09-15）。⚠ 値を入れたあとに toggleStayPre() を呼ぶ＝
    //   宿泊を選び直さなくても、開いた時点で欄が出ているようにする。
    setByName('stay_pre_meet_time', E.stay_pre_meet_time);
    toggleStayPre();
    setByName('operation_place', E.operation_place);
    setByName('staff_role', E.staff_role);
    setByName('assembly_type', E.assembly_type);
    setByName('catering', E.catering);
    setByName('audio_equipment', E.audio_equipment);
    setByName('transport', E.transport);
    setByName('note', E.note);
    // 営業担当は buildSalesOptions で扱うのでここでは触らない（プルダウン＋手入力のため）。
    setByName('yomi_expected', E.yomi_expected);
    setByName('agency', E.agency);
    setByName('pub_logo', E.pub_logo);
    setByName('pub_camera', E.pub_camera);
    setByName('pub_article', E.pub_article);
    setByName('pub_video', E.pub_video);
    setByName('ops_sheet_url', E.ops_sheet_url);

    // --- ラジオ（値が一致するものを選ぶ）---
    const setRadio = function (name, v) {
      if (v == null || v === '') return;
      // ⚠ 値を選択子（querySelector の中）に書き込まない。" や \ が入った値だと、そこで画面のプログラムが止まる（2026-12-25）。
      const els = document.querySelectorAll('input[name="' + name + '"]');
      for (let i = 0; i < els.length; i++) {
        if (els[i].value === String(v)) { els[i].checked = true; break; }
      }
    };
    setRadio('addtl', E.category);
    setRadio('yomi', E.yomi);
    setRadio('scale', E.scale);
    setRadio('count_as_event', E.count_as_event || 'auto');   // 自動/数える/数えない（先-2）
    setRadio('broadcast', E.broadcast);
    setRadio('guestCount', E.guest_count_type);
    setRadio('multi', E.is_multi ? 'あり' : 'なし');
    if (E.is_outdoor === true) setRadio('outdoor', '屋外');
    else if (E.is_outdoor === false) setRadio('outdoor', '屋内');
    if (E.alcohol === true) setRadio('alcohol', 'あり');
    else if (E.alcohol === false) setRadio('alcohol', 'なし');
    setRadio('onlineTool', E.online_tool);
    // ARENA詳細（保存があれば各ラジオに反映）
    if (E.arena_options) {
      setRadio('arenaSetupPrev', E.arena_options.setup_prev);
      setRadio('arenaLightSetup', E.arena_options.light_setup);
      setRadio('arenaMc', E.arena_options.mc);
      setRadio('arenaAvStaff', E.arena_options.av_staff);
      setRadio('arenaLayout', E.arena_options.layout);
      setRadio('arenaBroadcast', E.arena_options.broadcast);
      setRadio('arenaMeal', E.arena_options.meal);
    }

    // --- チェックボックス ---
    const setCheck = function (id, on) { const el = document.getElementById(id); if (el) el.checked = !!on; };
    setCheck('noRecruit', !E.is_recruiting);   // 募集する＝noRecruit外す
    setCheck('isToc', E.is_toc);               // toC（一般消費者向け）
    setCheck('countTentative', E.count_tentative);
    setCheck('noAssign', E.no_assign);
    setCheck('teamTentative', E.team_tentative);
    setCheck('isRepeat', E.is_repeat);
    setCheck('eventTimeTbd', E.event_time_tbd);
    // チェックの見た目（3つの欄を触れなくする）も合わせる
    const evTbd = document.getElementById('eventTimeTbd');
    if (evTbd && evTbd.checked) onEventTimeTbd(evTbd);
    // 「日付未定」「コンテンツ未定」は保存する欄が無い（2026-12-22）。
    //   開催日・コンテンツが空のまま保存された案件＝未定で保存したもの、として開き直したときにチェックを戻す。
    //   ⚠ 戻さないと、開き直して「確定」を押しただけで「開催日を入力するか…」の赤いエラーになる。
    //   ⚠ 既存案件の編集（IDあり）のときだけ。複製・「次の日程を追加」は開催日をわざと空にして開くので、
    //     ここでチェックを入れると日付の欄が触れなくなる。SFの下書き・CSVから来たとき（IDなし）も触らない。
    if (E.id && !E.start_date) {
      const dTbd = document.getElementById('dateTbd');
      if (dTbd && !dTbd.checked) { dTbd.checked = true; onTbd(dTbd); }
    }
    const hasContent = (Array.isArray(E.content_names) && E.content_names.some(Boolean))
      || (Array.isArray(E.oneoff_content_names) && E.oneoff_content_names.some(Boolean));
    if (E.id && !hasContent) {
      const cTbd = document.getElementById('contentTbd');
      if (cTbd && !cTbd.checked) { cTbd.checked = true; onTbd(cTbd); }
    }

    // --- 対象拠点（複数チェック）---
    if (Array.isArray(E.base_locations)) {
      document.querySelectorAll('input[name="baseLocation[]"]').forEach(function (cb) {
        cb.checked = E.base_locations.indexOf(cb.value) !== -1;
      });
    }

    // --- 日程種別（本番以外＝予備日/リハとして登録されている）---
    if (E.date_type && E.date_type !== '本番') {
      const hasSub = document.getElementById('hasSub');
      if (hasSub) { hasSub.checked = true; toggleSub(); }
      setByName('date_type_sub', E.date_type);          // 種別（予備日/リハ日）
      setByName('parent_project_id', E.parent_project_id); // 紐づく本番案件（選択肢は下で先に作る）
    }

    // --- SFの受信箱の「✏ 編集」（2026-12-04）：2日目からの日程（SFの複数日・前に直した連日イベント）を「連日イベント」の行に入れておく ---
    // 登録すると、この行のぶんの案件が連日イベントとしてできる（行を消せば作らない）。
    try {
      if (Array.isArray(E.sf_series) && E.sf_series.length) {
        const hs = document.getElementById('hasSeries');
        if (hs && !hs.checked) { hs.checked = true; toggleSeries(); }   // 1行目はここで足される
        E.sf_series.forEach(function (r, i) {
          if (i > 0) addSeriesDate();
          const row = document.querySelectorAll('#seriesDates .series-row')[i];
          if (!row || !r) return;
          const put = function (sel, v) { const el = row.querySelector(sel); if (el && v != null && v !== '') el.value = v; };
          put('input[name="series_dates[]"]', r.date);
          put('select[name="series_types[]"]', r.type);
          put('input[name="series_start[]"]', (r.start || '').replace(/^(\d):/, '0$1:'));
          put('input[name="series_end[]"]', (r.end || '').replace(/^(\d):/, '0$1:'));
          put('input[name="series_count[]"]', r.count);
        });
        if (typeof renumberSeries === 'function') renumberSeries();
      }
    } catch (e) { console.error(e); }

    // --- 表示の追従処理を呼び直す（展開ボックス・色・拘束時間・危険日ヒント）---
    manualAddtl = true;                                        // 編集時は保存済みの区分を尊重（自動判定で上書きしない）
    if (typeof updateAddtlNote === 'function') updateAddtlNote();
    if (typeof onFormatChange === 'function') onFormatChange();
    if (typeof toggleYomi === 'function') toggleYomi();
    if (typeof onMultiChange === 'function') onMultiChange();
    if (typeof updateDuration === 'function') updateDuration();
    if (typeof refreshAllNeed === 'function') refreshAllNeed();
    if (typeof updateDangerHint === 'function') updateDangerHint();
  }
  // ===== 「紐づく本番案件」の選択肢を本物の案件一覧（window.ECS_PARENTS）から作る =====
  // 新規でも編集でも使うので、applyEdit より先に作っておく。
  // 2026-10-16 baba要望「8月からの案件が残っていて分かりにくい」：
  //   ・ふだんは**今日以降**の本番だけ（「終わった案件も出す」で過去も）。⚠ いま選んでいる案件は必ず残す。
  //   ・上で入れた**企業名と同じ案件を先頭**に（★を付ける）。
  //   ・探す欄に打った文字（企業名・案件名・日付）で絞る。
  function buildParentOptions() {
    const sel = document.getElementById('parentProject');
    if (!sel || !Array.isArray(window.ECS_PARENTS)) return;
    // いま選んでいる案件（編集・複製で開いたときは保存されている親）は、絞り込みで消さない。
    const keep = sel.value || ((window.ECS_EDIT || {}).parent_project_id || '');
    const q = window.ecsNoSama(((document.getElementById('parentSearch') || {}).value || '').trim());
    const past = !!(document.getElementById('parentShowPast') || {}).checked;
    const clientEl = document.getElementById('client');
    const norm = function (t) { return String(t || '').replace(/[\s　]/g, '').replace(/(株式会社|（株）|\(株\)|有限会社|様)/g, ''); };
    const myClient = norm(clientEl ? clientEl.value : '');
    const today = window.ECS_TODAY_YMD || new Date().toISOString().slice(0, 10);
    const same = function (p) { const c = norm(p.client); return myClient !== '' && c !== '' && (c.indexOf(myClient) >= 0 || myClient.indexOf(c) >= 0); };
    const list = window.ECS_PARENTS.filter(function (p) {
      if (p.id === keep) return true;
      if (!past && p.ymd && p.ymd < today) return false;
      return q === '' || p.label.indexOf(q) >= 0;
    }).sort(function (a, b) {
      const sa = same(a) ? 0 : 1, sb = same(b) ? 0 : 1;
      return sa !== sb ? sa - sb : String(a.ymd).localeCompare(String(b.ymd));
    });
    while (sel.options.length > 1) sel.remove(1);
    list.forEach(function (p) {
      const opt = document.createElement('option');
      opt.value = p.id;
      opt.textContent = (same(p) ? '★ ' : '') + p.label;
      sel.appendChild(opt);
    });
    sel.options[0].textContent = list.length ? '（選択してください：' + list.length + '件）' : '（見つかりません）';
    if (keep) sel.value = keep;
  }
  buildParentOptions();
  // 企業名を入れ直したら並びも直す（同じ企業を先頭に）。
  (function () { const c = document.getElementById('client'); if (c) c.addEventListener('input', buildParentOptions); })();

  // ===== 営業担当：名前を打つと候補が絞られる欄（2026-09-01 スタッフからのご意見）=====
  // ⚠ それまではプルダウンだけで、社員が増えると目で探すしかなかった。
  //   ふつうの入力欄＋候補一覧（datalist）にすると、打った文字でブラウザが勝手に絞ってくれる。
  // ⚠ 「その他（直接入力）」の欄は無くした＝一覧に無い名前はそのまま打てばよい
  //   （切り替えを忘れて保存できない、が起きなくなる）。送り先の名前（sales_owner）は変えていない。
  function onSalesChange() {
    if (typeof refreshAllNeed === 'function') refreshAllNeed();
  }
  // 候補一覧に社員を並べ、初期値（編集＝保存値／新規＝ログイン中の社員）を入れる。
  (function buildSalesOptions() {
    const input = document.getElementById('salesOwnerSel');
    const list = document.getElementById('salesOwnerList');
    if (!input || !list || !Array.isArray(window.ECS_SALES)) return;
    window.ECS_SALES.forEach(function (n) {
      const opt = document.createElement('option');
      opt.value = n;
      list.appendChild(opt);
    });
    // ⚠ 一覧に無い名前でもそのまま入れる（昔の案件に、辞めた方の名前が入っていることがある）。
    input.value = window.ECS_EDIT ? (window.ECS_EDIT.sales_owner || '') : (window.ECS_ME_NAME || '');
    onSalesChange();
  })();

  // 登録拠点プルダウン：拠点マスタを並べ、初期値（編集＝保存値／新規＝ログイン者の拠点）を選ぶ。
  (function buildOfficeOptions() {
    const sel = document.getElementById('officeSel');
    if (!sel || !Array.isArray(window.ECS_OFFICES)) return;
    sel.innerHTML = '';
    window.ECS_OFFICES.forEach(function (name) {
      const opt = document.createElement('option');
      opt.value = name; opt.textContent = name;
      sel.appendChild(opt);
    });
    const init = (window.ECS_EDIT && window.ECS_EDIT.office)
      ? window.ECS_EDIT.office
      : (window.ECS_DEFAULT_OFFICE || '東京');
    if (init && window.ECS_OFFICES.indexOf(init) !== -1) {
      sel.value = init;
    }
    // 拠点を変えたら、その拠点の選択肢に入れ替える＋その拠点のMTG日で区分を判定し直す
    sel.addEventListener('change', function () {
      fillOfficeOptions(sel.value);
      if (typeof refreshAddtlForOffice === 'function') refreshAddtlForOffice();
    });
    fillOfficeOptions(sel.value);
    buildShareOptions();
    sel.addEventListener('change', buildShareOptions);   // 登録拠点を変えたら相手の選択肢も入れ替える
  })();

  // ===== 他の拠点にお願いする（ヘルプ／巻き取り）＝2026-08-28 baba要望 =====
  // ⚠ 相手の拠点に「登録拠点そのもの」は出さない（自分に頼むことはないので）。
  //   拠点名は拠点マスタ（window.ECS_OFFICES）から作る＝画面に拠点名を直書きしない。
  // 2026-12-03 FB No.34：いくつでも選べる形に（拠点ごとに「チェック＋区分」の1行）。
  //   登録拠点を選び直して作り直すときは、いま画面で付けているチェックと区分を引き継ぐ。
  function buildShareOptions() {
    const box = document.getElementById('sharePick');
    const own = (document.getElementById('officeSel') || {}).value || '';
    if (!box || !Array.isArray(window.ECS_OFFICES)) return;
    // いまの状態：画面にすでに行があればそれ、無ければ（開いた直後）保存されている値。
    const cur = {};
    const rows = box.querySelectorAll('[data-share-office]');
    if (rows.length) {
      rows.forEach(function (r) {
        const cb = r.querySelector('input[type=checkbox]');
        if (cb && cb.checked) cur[r.dataset.shareOffice] = r.querySelector('select').value;
      });
    } else {
      ((window.ECS_EDIT && window.ECS_EDIT.shares) || []).forEach(function (s) { cur[s.office] = s.kind; });
    }
    let html = '';
    window.ECS_OFFICES.forEach(function (name) {
      if (name === own) return;   // 自分の拠点には頼まない
      const on = Object.prototype.hasOwnProperty.call(cur, name);
      const kind = cur[name] || '巻き取り';
      const nm = escHtml(name);
      html += '<div data-share-office="' + nm + '" style="display:flex; gap:8px; align-items:center;">'
        + '<label style="display:flex; gap:4px; align-items:center; min-width:6em; font-weight:normal;">'
        + '<input type="checkbox" name="share_offices[]" value="' + nm + '"' + (on ? ' checked' : '') + ' onchange="onShareChange()">' + nm + '</label>'
        + '<select name="share_kinds[' + nm + ']" style="width:auto;" onchange="onShareChange()">'
        + '<option value="巻き取り"' + (kind === '巻き取り' ? ' selected' : '') + '>巻き取り（実施する）</option>'
        + '<option value="ヘルプ"' + (kind === 'ヘルプ' ? ' selected' : '') + '>ヘルプ（人を出す）</option>'
        + '</select></div>';
    });
    box.innerHTML = html;
    onShareChange();
  }
  // チェックしていない拠点の区分は触れないようにする（意味のない組み合わせを作らない）。
  function onShareChange() {
    document.querySelectorAll('#sharePick [data-share-office]').forEach(function (r) {
      const cb = r.querySelector('input[type=checkbox]');
      const kind = r.querySelector('select');
      if (!cb || !kind) return;
      kind.disabled = !cb.checked;
      kind.style.opacity = kind.disabled ? '.5' : '';
    });
    // 車・音響は「運営する拠点」のものを出す＝巻き取りを付けた／外したら選択肢を入れ替える（2026-12-25 🐞#24）
    const own = (document.getElementById('officeSel') || {}).value || '';
    if (gearOfficeNow(own) !== lastGearOffice) fillOfficeOptions(own, true);
  }
  // 車・音響を出す拠点＝巻き取った拠点（あれば）・無ければ登録拠点。サーバー側の正本は GearCalendars::officeOf。
  var lastGearOffice;   // ⚠ ここで値を入れない（上の初期表示が先に入れた値を消してしまう）
  function gearOfficeNow(own) {
    let office = own;
    Array.prototype.some.call(document.querySelectorAll('#sharePick [data-share-office]'), function (r) {
      const cb = r.querySelector('input[type=checkbox]');
      const kind = r.querySelector('select');
      if (!cb || !cb.checked || !kind || kind.value !== '巻き取り') return false;
      office = r.dataset.shareOffice;
      return true;
    });
    return office;
  }

  // 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）をプルダウンに入れる。
  // ここは Blade を解釈しない区間なので、中身は JS で入れる（window.ECS_OFFICE_OPTIONS）。
  // 「登録拠点」を選び直すと、その拠点の内容に入れ替える（東京にしか無い「大住」「広宣」
  //  「IKUSAカー」が他拠点で出ないようにするため・2026-08-21 baba）。
  // gearOnly＝車・音響だけ入れ替える（巻き取りを付け外ししたとき）。
  function fillOfficeOptions(office, gearOnly) {
    // 対象のプルダウン。blank＝先頭に置く「未定」等（空文字なら置かない）。
    const targets = [
      { id: 'assemblyTypeSel',   kind: 'assembly_type',   blank: '未定' },
      // box が付いているものは「いくつでも選べる」欄（2026-08-25 baba）。
      { id: 'audioSel',          kind: 'audio_equipment', blank: '',   box: 'audioPick' },
      { id: 'transportSel',      kind: 'transport',       blank: 'ー', box: 'transportPick' },
      { id: 'operationPlaceSel', kind: 'operation_place', blank: '' },
    ];
    const all = window.ECS_OFFICE_OPTIONS || {};
    const setOf = function (o) { return all[o] || all[window.ECS_DEFAULT_OFFICE] || {}; };
    lastGearOffice = gearOfficeNow(office);
    const E   = window.ECS_EDIT || {};

    targets.forEach(function (t) {
      const sel = document.getElementById(t.id);
      if (!sel || (gearOnly && !t.box)) return;
      const set = setOf(t.box ? lastGearOffice : office);
      // いま選んでいる値／編集で開いた案件の保存値は、その拠点の一覧に無くても残す
      // （過去の案件を開いたときに値が消えないようにするため）。
      // 巻き取りの付け外しでは画面の今の値だけを見る（外したチェックが戻らないように）。
      const keep = gearOnly ? sel.value : (sel.value || (E[t.kind] || ''));
      const list = Array.isArray(set[t.kind]) ? set[t.kind] : [];

      // いくつでも選べる欄は、プルダウンではなくチェックボックスで作る。
      if (t.box) { fillMultiPick(t, list, keep); return; }

      sel.innerHTML = '';
      if (t.blank !== '') {
        const o = document.createElement('option');
        o.value = ''; o.textContent = t.blank;
        sel.appendChild(o);
      }
      list.forEach(function (name) {
        const o = document.createElement('option');
        o.value = name; o.textContent = name;
        sel.appendChild(o);
      });
      if (keep && list.indexOf(keep) === -1) {
        const o = document.createElement('option');
        o.value = keep; o.textContent = keep + '（この拠点の一覧にはありません）';
        sel.appendChild(o);
      }
      if (keep) sel.value = keep;
    });
  }

  // ===== いくつでも選べる欄（音響機材・移動車両）。2026-08-25 baba要望 =====
  // 保存の形は今までと同じ1つの文字。選んだものを「+」でつないで入れる
  // （例：電車+IKUSAカー）。マスタに元からある「電車+IKUSAカー」と同じ書き方なので、
  // 一覧・アサイン表・書き出しは何も変えずにそのまま動く。

  // 「電車+IKUSAカー」を ['電車','IKUSAカー'] にばらす。
  function splitPicks(value) {
    return String(value == null ? '' : value)
      .split('+')
      .map(function (s) { return s.trim(); })
      .filter(function (s) { return s !== '' && s !== 'ー'; });
  }

  function pickEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function fillMultiPick(t, list, keep) {
    const box = document.getElementById(t.box);
    const hidden = document.getElementById(t.id);
    if (!box || !hidden) return;

    const chosen = splitPicks(keep);

    // マスタの「電車+IKUSAカー」のような組み合わせは、ばらして1つずつの選択肢にする
    // ＝同じものが二重に並ばない（組み合わせは自分で選んで作れるようになったため）。
    const atoms = [];
    list.forEach(function (name) {
      splitPicks(name).forEach(function (a) { if (atoms.indexOf(a) === -1) atoms.push(a); });
    });
    // 保存されている値が、その拠点の一覧に無くても消さない（過去の案件を開いたとき用）。
    chosen.forEach(function (a) { if (atoms.indexOf(a) === -1) atoms.push(a); });

    if (atoms.length === 0) {
      box.innerHTML = '<span class="none">選択肢がありません（共通設定 → マスタ管理で追加できます）</span>';
      hidden.value = '';
      return;
    }

    box.innerHTML = atoms.map(function (a, i) {
      const id = t.box + '_' + i;
      const on = chosen.indexOf(a) !== -1 ? ' checked' : '';
      return '<label for="' + id + '"><input type="checkbox" id="' + id + '" value="'
        + pickEsc(a) + '"' + on + '>' + pickEsc(a) + '</label>';
    }).join('');

    Array.prototype.forEach.call(box.querySelectorAll('input[type="checkbox"]'), function (cb) {
      cb.addEventListener('change', function () { syncMultiPick(t); });
    });

    syncMultiPick(t);
  }

  // チェックの状態を、送信用の hidden（例：電車+IKUSAカー）に写す。
  function syncMultiPick(t) {
    const box = document.getElementById(t.box);
    const hidden = document.getElementById(t.id);
    if (!box || !hidden) return;
    const vals = [];
    Array.prototype.forEach.call(box.querySelectorAll('input[type="checkbox"]'), function (cb) {
      if (cb.checked) vals.push(cb.value);
    });
    hidden.value = vals.join('+');
  }

  // ===== リピート（常連）クライアントの照会 =====
  // クライアント欄の入力／フォーカスアウトで /clients/lookup を呼び、常連なら過去案件を控えめに出す。
  // 既存に同名クライアントがあれば「常連」（新規登録中の案件はまだ保存されていない前提）。GETなのでCSRF不要。
  (function setupClientRepeat() {
    const input = document.getElementById('client');
    const note  = document.getElementById('clientRepeatNote');
    if (!input || !note) return;

    let lastQueried = null;

    const esc = function (s) {
      return window.ecsEsc(s);
    };

    function render(data) {
      if (!data || !data.isRepeat) { note.style.display = 'none'; note.innerHTML = ''; return; }
      let html = '<div style="color:var(--brand-dark,#8a5a2b);font-weight:700;">🔁 リピートのお客様です（過去' + data.count + '件）</div>';
      if (Array.isArray(data.entries) && data.entries.length) {
        html += '<ul style="margin:4px 0 0;padding-left:18px;line-height:1.6;">';
        data.entries.forEach(function (e) {
          html += '<li>' + (esc(e.date) || '日付未定') + '　担当D：' + esc(e.director) + '</li>';
        });
        html += '</ul>';
      }
      note.innerHTML = html;
      note.style.display = '';
    }

    function query() {
      const c = input.value.trim();
      if (c === '') { render(null); lastQueried = ''; return; }
      if (c === lastQueried) return;   // 同じ値の二重問い合わせを避ける
      lastQueried = c;
      fetch('/clients/lookup?client=' + encodeURIComponent(c), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) { if (input.value.trim() === c) render(data); })
        .catch(function () { /* 照会失敗時は注釈を出さないだけ（入力の邪魔はしない） */ });
    }

    let t = null;
    input.addEventListener('input', function () { clearTimeout(t); t = setTimeout(query, 400); });
    input.addEventListener('blur', query);
    window._checkClientRepeat = query;   // 編集モードの初期表示用に外へ出す
  })();

  applyEdit(); // 編集モードなら値を流し込む（新規は素通り）
  // Salesforceの下書きで開いたとき：SFで空の欄に、画面のはじめの値（屋外・宿泊「無」・リアル・小型）を入れない。
  //   入れると、何も触らずに保存しても「直しあり」になってしまうため（2026-12-04 小沼さん）。1欄ずつ守る。
  (function clearSfDraftDefaults() {
    const E = window.ECS_EDIT;
    if (!window.ECS_SF_DRAFT || !E) return;
    const empty = function (v) { return v == null || v === ''; };
    try {
      if (E.is_outdoor == null) document.querySelectorAll('input[name="outdoor"]').forEach(function (r) { r.checked = false; });
    } catch (e) { console.error(e); }
    try {
      if (empty(E.scale)) document.querySelectorAll('input[name="scale"]').forEach(function (r) { r.checked = false; });
    } catch (e) { console.error(e); }
    try {
      const lod = document.getElementById('lodgingSel');
      if (lod && empty(E.lodging)) { lod.value = ''; toggleStayPre(); }
    } catch (e) { console.error(e); }
    try {
      const fmt = document.getElementById('format');
      if (fmt && empty(E.format)) {
        const o = document.createElement('option');
        o.value = ''; o.textContent = '（未選択）';
        fmt.insertBefore(o, fmt.firstChild);
        fmt.value = '';
        if (typeof onFormatChange === 'function') onFormatChange();
      }
    } catch (e) { console.error(e); }
  })();
  updateDow(); // 流し込んだ開催日の曜日を出す（編集・複製で開いたとき）
  if (window._checkClientRepeat) window._checkClientRepeat(); // 編集で既存クライアントが入っていれば履歴を表示

  // CSV取込のエラー行から来たときの案内を表示（applyEdit で値を入れたあと）。
  if (window.ECS_FROM_CSV) {
    const note = document.getElementById('csvPrefillNote');
    if (note) {
      const ln = (window.ECS_EDIT && window.ECS_EDIT._csvLine) ? '（CSVの' + window.ECS_EDIT._csvLine + '行目）' : '';
      note.textContent = '⬆ CSVの行から取り込みました' + ln + '。赤かった箇所（案件名・開催日・運営人数など）を直して「確定」で登録してください。登録後はこのタブを閉じ、取込画面で次のエラー行をクリックしてください。';
      note.style.display = '';
    }
  }

  // ===== 保存を断られて戻ってきたら、打ち込んだ内容を戻す（2026-12-14 小沼さん）=====
  // ⚠ 編集のときは applyEdit() がDBの値（＝直す前）を入れるので、そのあとで上書きする。
  //   戻さないと「確定を押したら入力が消えた」に見える（実際は保存されていない）。
  (function restoreOldInput() {
    const O = window.ECS_OLD;
    if (!O || typeof O !== 'object') return;
    const form = document.getElementById('projForm');
    const touched = [];
    Object.keys(O).forEach(function (key) {
      if (key === '_token') return;
      try {
        if (key === 'content_names' || key === 'oneoff_content_names') {
          const list = String(O[key] || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
          const target = key === 'content_names' ? selectedContents : oneOffContents;
          target.length = 0;
          list.forEach(function (n) { target.push(n); });
          return;
        }
        const val = O[key];
        const isArr = Array.isArray(val);
        const names = isArr ? [key + '[]'] : [key];
        // share_kinds[福岡] のような「名前つきの組」
        if (val && typeof val === 'object' && !isArr) {
          Object.keys(val).forEach(function (k) { setField(key + '[' + k + ']', val[k]); });
          return;
        }
        names.forEach(function (n) { setField(n, val); });
      } catch (e) { console.error(e); }
    });
    // 送られてこなかったチェック欄＝外していた（チェックは外すと送られない）
    form.querySelectorAll('input[type=checkbox][name]').forEach(function (el) {
      const base = el.name.replace(/\[.*$/, '');
      if (!(base in O) && el.checked) { el.checked = false; touched.push(el); }
    });
    function setField(name, val) {
      const els = form.querySelectorAll('[name="' + CSS.escape(name) + '"]');
      const vals = Array.isArray(val) ? val.map(String) : [val == null ? '' : String(val)];
      els.forEach(function (el) {
        if (el.type === 'radio') { el.checked = vals.indexOf(el.value) !== -1; }
        else if (el.type === 'checkbox') { el.checked = vals.indexOf(el.value) !== -1 || (vals[0] === 'on' && el.value === 'on'); }
        else if (el.type === 'hidden' || el.type === 'file') { return; }
        else { el.value = vals[0]; }
        touched.push(el);
      });
    }
    renderContentTags();
    touched.forEach(function (el) { el.dispatchEvent(new Event('change', { bubbles: true })); });
    if (typeof updateDow === 'function') updateDow();
    if (typeof refreshAllNeed === 'function') refreshAllNeed();
    const box = document.getElementById('saveErrorBox');
    if (box && box.scrollIntoView) box.scrollIntoView({ block: 'center' });
  })();

</script>
@endverbatim
{{-- 押さえている機材（カレンダーより）（2026-12-02 小沼さん）。正本＝App\Support\GearCalendars。
     画面を開くたびにGoogleを待たせないよう、表示したあとに別で読み込む。 --}}
<script>window.ECS_CSRF = @json(csrf_token());</script>
@if (!empty($projectCal))
{{-- 「📅 カレンダーに登録」（2026-12-21 小沼さん）。部品はマイページと同じ。1件で失敗しても画面は止めない。 --}}
<script>
  window.ECS_GCAL = @json($projectCal['gcal']);
  window.ECS_CAL_STATES = @json((object) $projectCal['states']);
</script>
@include('partials.project_calendar_js')
<script>
  (function () {
    try {
      var box = document.getElementById('pfCalBox');
      if (!box || !window.ECSCal) return;
      var html = window.ECSCal.cell(@json($projectCal['id']));
      if (html) box.innerHTML = html; else box.style.display = 'none';
    } catch (e) { /* ボタンが出せなくても編集はできる */ }
  })();
</script>
@endif
@verbatim
<style>
  .gear-box { margin-top: 8px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface-2); padding: 8px 12px; font-size: 12.5px; color: var(--ink); }
  .gear-box .gb-head { display: flex; justify-content: space-between; gap: 8px; font-weight: 700; margin-bottom: 4px; flex-wrap: wrap; }
  .gear-box .gb-head a { font-weight: 400; font-size: 12px; }
  .gear-box .gb-row { display: flex; align-items: center; gap: 8px; padding: 3px 0; flex-wrap: wrap; }
  .gear-box .gb-sub { color: var(--muted); font-size: 11.5px; }
  .gear-box .gb-opt { font-weight: 700; margin-top: 6px; }
  .gear-box .gb-free { color: var(--ok-ink); font-weight: 700; }
  .gear-box .gb-busy { color: var(--danger-ink); }
  .gear-box .gb-declined { color: var(--danger-ink); font-weight: 700; }
  .gear-box .gb-msg { color: var(--warn-ink); background: var(--warn-soft); border: 1px solid var(--warn-line); border-radius: 8px; padding: 6px 10px; }
  .gear-box button { padding: 2px 10px; font-size: 12px; }
  /* 車の号ごとのチェック（12/3）。付けられない号はグレー */
  .gear-box .gb-check { cursor: pointer; }
  .gear-box .gb-check input { margin: 0 2px 0 0; }
  .gear-box .gb-check.off { cursor: default; opacity: .55; }
</style>
<script>
  // 種類ごとに同じ形の箱を出す（2026-12-02 車両を足した）。T＝画面の言葉（音響／車両）。
  const ECS_GEAR_KINDS = [
    { boxId: 'gearBox', kind: 'audio', T: { head: '押さえている機材（カレンダーより）', list: '機材の空き一覧 ↗', none: 'まだ押さえている機材はありません。', field: '音響機材', thing: 'この機材' } },
    { boxId: 'gearBoxVehicle', kind: 'vehicle', T: { head: '押さえている車（カレンダーより）', list: '車の空き一覧 ↗', none: 'まだ押さえている車はありません。', field: '移動・車両', thing: 'この車' } }
  ];
  ECS_GEAR_KINDS.forEach(function (cfg) {
   try {
    const E = window.ECS_EDIT;
    const box = document.getElementById(cfg.boxId);
    if (!box || !E || !E.id || window.ECS_FROM_CSV) return;   // 新規・複製・CSVから のときは出さない
    const pid = String(E.id);
    const T = cfg.T;
    const esc = window.ecsEsc;   // 属性（data-gear-… や href）の中にも使うので、" と ' も直す共通の部品を使う

    // ===== 車（vehicle）だけ：号ごとのチェック一覧（2026-12-03 小沼さん「号まで選択できるように」「複数台」） =====
    const isCar = cfg.kind === 'vehicle';
    let heldNow = 0;        // いま押さえている台数（外すために、移動が IKUSAカー でなくても一覧を出す）
    // ⚠ 押さえた台数で「移動・車両」を自動で書き換えることはしない（12/3：号機名で持つ形にあとでまとめるため）。

    // 移動・車両で、いまチェックしている選択肢（例：['電車','IKUSAカー']）
    function transportChecked() {
      const pick = document.getElementById('transportPick');
      if (!pick) return [];
      return Array.prototype.filter.call(pick.querySelectorAll('input[type="checkbox"]'), function (c) { return c.checked; });
    }
    // 移動が IKUSAカー を含むときだけ、号の一覧を出す（押さえている車があるときは、外せるように出す）
    function applyVis() {
      if (!isCar) { box.style.display = ''; return; }
      const car = transportChecked().some(function (c) { return /IKUSAカー/.test(c.value); });
      box.style.display = (car || heldNow > 0) ? '' : 'none';
    }
    function renderChecks(j) {
      const checks = j.checks;
      let h = '';
      heldNow = checks.filter(function (g) { return g && g.held; }).length;
      if (!checks.length) h += '<div class="gb-sub">この拠点の台帳に車がありません（設定画面の台帳で足せます）。</div>';
      else h += '<div class="gb-sub">チェックを付けると、その号をカレンダーで押さえます（外すと外します）。何台でも選べます。' + (j.preStay ? '前泊の日の空きも見ています。' : '') + '</div>';
      checks.forEach(function (g) {
        try {
          const can = !!(j.canTouch && g.checkable);
          let st;
          if (g.held) st = '<span class="' + (g.status === 'declined' ? 'gb-declined' : 'gb-sub') + '">' + esc(g.statusText || '押さえ済み') + '</span>';
          else if (g.repair) st = '<span class="gb-busy">🔧' + esc(g.repair) + '</span>';
          else if (g.error) st = '<span class="gb-busy">⚠ ' + esc(g.error) + '</span>';
          else if (g.free) st = '<span class="gb-free">○ 空き</span>';
          else st = '<span class="gb-busy">× 埋まり：' + esc((g.busy || []).join('／')) + '</span>';
          h += '<label class="gb-row gb-check' + (can ? '' : ' off') + '"><input type="checkbox" data-gear-check="' + esc(g.gear_id) + '"'
            + (g.held ? ' checked' : '') + (can ? '' : ' disabled') + '><b>' + esc(g.label) + '</b>' + st + '</label>';
        } catch (e) { /* 1台の失敗で全体を止めない */ }
      });
      return h;
    }

    function load() {
      applyVis();
      box.innerHTML = '<div class="gb-head">' + esc(T.head) + '</div><div class="gb-sub">カレンダーを読んでいます…</div>';
      fetch('/gear/project/' + encodeURIComponent(pid) + '?kind=' + encodeURIComponent(cfg.kind), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: '読み込めませんでした（' + r.status + '）' }; }); })
        .then(render)
        .catch(function () { render({ ok: false, message: '読み込めませんでした（通信エラー）' }); });
    }

    // ① カレンダー → ECS（12/3）：箱を開いたときに、載っている号機名で欄が書き換わったら、上のチェックも同じ値に入れ替える
    // （古い値のまま「保存」して戻さないように）。中身は fillOfficeOptions（hidden の値を残して作り直す）。
    function applySynced(s) {
      const hid = document.getElementById(s.field === 'transport' ? 'transportSel' : 'audioSel');
      if (!hid) return;
      hid.value = String(s.value || '');
      if (window.ECS_EDIT) window.ECS_EDIT[s.field] = hid.value;
      const os = document.getElementById('officeSel');
      if (os && typeof fillOfficeOptions === 'function') fillOfficeOptions(os.value);
    }

    function render(j) {
      let h = '<div class="gb-head"><span>' + esc(T.head) + '</span>'
        + '<a href="' + esc((j && j.gearUrl) || '/gear') + '" target="_blank" rel="noopener">' + esc(T.list) + '</a></div>';
      if (j && j.ok && j.synced) {
        try {
          applySynced(j.synced);
          h += '<div class="gb-sub">カレンダーに載っている号機で「' + esc(T.field) + '」を「' + esc(j.synced.value) + '」にしました。</div>';
        } catch (e) { /* 書き戻しの表示に失敗しても箱は出す */ }
      }
      if (!j || !j.ok) {
        h += '<div class="gb-msg">' + esc((j && j.message) || '読み込めませんでした') + '</div>';
        if (j && j.needLink) h += '<div class="gb-row"><a href="' + esc('/google-calendar/connect?back=' + encodeURIComponent(location.pathname + location.search)) + '">🔗 Googleカレンダーと連携する（連携したらこの画面に戻ります）</a></div>';
        box.innerHTML = h;
        return;
      }
      if (j.state === 'unregistered' || j.state === 'manual' || j.state === 'nodate') {
        h += '<div class="gb-msg">' + esc(j.message) + '</div>';
        if (j.state !== 'nodate') {
          h += '<div class="gb-row"><a href="/calendar-unregistered">→ カレンダー未登録の案件（ここから登録・つなぐ）</a>'
            + '<span class="gb-sub">マイページの「📅 カレンダーに登録」からも登録できます</span></div>';
        }
        box.innerHTML = h;
        return;
      }
      if (isCar && Array.isArray(j.checks)) {
        h += renderChecks(j);
        if (!j.canTouch) h += '<div class="gb-sub" style="margin-top:6px;">※ 押さえる・外すは、この案件を直せる人だけです。</div>';
        box.innerHTML = h;
        applyVis();
        return;
      }
      const held = Array.isArray(j.held) ? j.held : [];
      if (!held.length) h += '<div class="gb-sub">' + esc(T.none) + '</div>';
      held.forEach(function (g) {
        try {
          const cls = g.status === 'declined' ? 'gb-declined' : '';
          h += '<div class="gb-row"><b>' + esc(g.label) + '</b><span class="' + cls + '">' + esc(g.statusText) + '</span>'
            + (j.canTouch ? '<button type="button" class="btn" data-gear-release="' + esc(g.gear_id) + '">外す</button>' : '') + '</div>';
        } catch (e) { /* 1件の失敗で全体を止めない */ }
      });
      const cands = Array.isArray(j.candidates) ? j.candidates : [];
      if (cands.length) h += '<div class="gb-sub" style="margin-top:6px;">押さえる候補（いま保存されている' + esc(T.field) + 'から。号機は選んでください）</div>';
      cands.forEach(function (c) {
        try {
          // 2台以上いるとき（IKUSAカー2台など）は、必要な台数と押さえた台数を並べて出す
          const need = Number(c.need || 1);
          const got = Number(c.heldCount || 0);
          h += '<div class="gb-opt">' + esc(c.option)
            + (need > 1 ? ' <span class="' + (got >= need ? 'gb-free' : 'gb-busy') + '">（' + need + '台必要・押さえ' + got + '台）</span>' : '') + '</div>';
          (c.gears || []).forEach(function (g) {
            try {
              let st;
              if (g.held) st = '<span class="gb-sub">押さえ中</span>';
              else if (g.error) st = '<span class="gb-busy">⚠ ' + esc(g.error) + '</span>';
              else if (g.free) st = '<span class="gb-free">○ 空き</span>'
                + (j.canTouch ? '<button type="button" class="btn primary" data-gear-hold="' + esc(g.gear_id) + '">押さえる</button>' : '');
              else st = '<span class="gb-busy">× 埋まり：' + esc((g.busy || []).join('／')) + '</span>';
              h += '<div class="gb-row">・' + esc(g.label) + ' ' + st + '</div>';
            } catch (e) { /* 1件の失敗で全体を止めない */ }
          });
        } catch (e) { /* 同上 */ }
      });
      if (!cands.length && Array.isArray(j.picks) && j.picks.length) {
        h += '<div class="gb-sub" style="margin-top:6px;">選んでいる' + esc(T.field) + '（' + esc(j.picks.join('・')) + '）には、この拠点の台帳で押さえるものがありません。</div>';
      }
      if (!j.canTouch) h += '<div class="gb-sub" style="margin-top:6px;">※ 押さえる・外すは、この案件を直せる人だけです。</div>';
      box.innerHTML = h;
    }

    function post(kind, gearId, btn) {
      if (kind === 'release' && !confirm(T.thing + 'をカレンダーの予定から外します。よろしいですか？')) return;
      if (btn) btn.disabled = true;
      fetch('/gear/project/' + encodeURIComponent(pid) + '/' + kind, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
        body: JSON.stringify({ gear_id: gearId, kind: cfg.kind })
      })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: '失敗しました（' + r.status + '）' }; }); })
        .then(function (j) {
          if (!j || !j.ok) alert((j && j.message) || '失敗しました');
          else if (kind === 'hold' && j.status === 'declined') alert('押さえましたが、カレンダー側で断られました（ほかの予定と重なっています）。');
          load();
        })
        .catch(function () { alert('通信に失敗しました。もう一度お試しください。'); load(); });
    }

    box.addEventListener('click', function (ev) {
      const h = ev.target.closest('[data-gear-hold]');
      const r = ev.target.closest('[data-gear-release]');
      if (h) post('hold', h.getAttribute('data-gear-hold'), h);
      if (r) post('release', r.getAttribute('data-gear-release'), r);
    });

    // 車のチェック：付けた瞬間に押さえる（hold）・外した瞬間に外す（release）。保存ボタンは待たない。
    // 失敗したらチェックを元に戻して理由を出す。終わったらカレンダーを読み直す（カレンダー側の変更もここに出る）。
    box.addEventListener('change', function (ev) {
      const cb = ev.target.closest('[data-gear-check]');
      if (!cb) return;
      const want = cb.checked;
      const gearId = cb.getAttribute('data-gear-check');
      if (!want && !confirm(T.thing + 'をカレンダーの予定から外します。よろしいですか？')) { cb.checked = true; return; }
      cb.disabled = true;
      fetch('/gear/project/' + encodeURIComponent(pid) + '/' + (want ? 'hold' : 'release'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.ECS_CSRF },
        body: JSON.stringify({ gear_id: gearId, kind: cfg.kind })
      })
        .then(function (r) { return r.json().catch(function () { return { ok: false, message: '失敗しました（' + r.status + '）' }; }); })
        .then(function (j) {
          if (!j || !j.ok) {
            cb.checked = !want;   // 元に戻す
            cb.disabled = false;
            alert((j && j.message) || '失敗しました');
            return;
          }
          if (want && j.status === 'declined') alert('押さえましたが、カレンダー側で断られました（ほかの予定と重なっています）。');
          load();
        })
        .catch(function () { cb.checked = !want; cb.disabled = false; alert('通信に失敗しました。もう一度お試しください。'); });
    });

    // 移動・車両のチェックを変えたら、号の一覧を出す／隠す（IKUSAカー を含むときだけ出す）
    if (isCar) {
      const pick = document.getElementById('transportPick');
      if (pick) pick.addEventListener('change', function () { try { applyVis(); } catch (e) { /* 画面を止めない */ } });
    }

    load();
   } catch (e) { /* 片方の箱の失敗で、もう片方や画面を止めない */ }
  });
</script>
@endverbatim
@endpush
