@extends('layouts.app')
@section('title', 'マスタ管理')
@section('h1', 'マスタ管理')
@php($active = 'settings')

@push('head')
<style>
    .m-wrap { max-width: 860px; }
    .m-intro { font-size: 12.5px; color: var(--muted); margin: 0 0 10px; }
    .m-nav { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
    .m-nav a {
      padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px;
      background: #fff; font-size: 13px; font-weight: 700; color: var(--brand-dark); text-decoration: none;
    }
    .m-nav a:hover { background: #f3ece0; }

    .flash {
      background: var(--ok-soft); border: 1px solid #bbe3c6; color: #15803d;
      border-radius: 10px; padding: 10px 14px; font-size: 13px; font-weight: 700; margin-bottom: 14px;
    }
    .m-err {
      background: var(--danger-soft); border: 1px solid #f0b9b9; color: #b91c1c;
      border-radius: 10px; padding: 10px 14px; font-size: 12.5px; margin-bottom: 14px;
    }

    /* コンテンツの表は列が多いので、パネルを広めにする。
       ⚠ ここを狭くすると「コンテンツ名」の列（残り全部＝1fr）が真っ先に潰れて
         **名前の欄が空に見える**（2026-08-27に略称の列を足したとき実際に起きた）。
         固定幅の合計＋すき間が、パネルの中で使える幅を超えないこと。
         見張りのテスト＝MastersGridWidthTest。 */
    .m-wrap.m-wide { max-width: 1140px; }
    /* 画面が狭いときは縦に潰さず横スクロールにする（潰れると気づけないため）。 */
    .m-scroll { overflow-x: auto; }

    .m-head {
      display: grid; grid-template-columns: 46px 66px minmax(150px, 1fr) 100px 170px 40px 52px 44px 118px 60px 160px; gap: 8px;
      font-size: 11.5px; font-weight: 700; color: var(--muted); padding: 2px 4px 6px; align-items: end;
    }
    .m-head.off { grid-template-columns: 56px 1fr 96px 52px 150px; }
    .m-row {
      display: grid; grid-template-columns: 46px 66px minmax(150px, 1fr) 100px 170px 40px 52px 44px 118px 60px 160px; gap: 8px;
      align-items: center; padding: 6px 4px; border-top: 1px solid var(--line);
    }
    .m-row.off { grid-template-columns: 56px 1fr 96px 52px 150px; }
    /* 削除のチェック欄。使われているコンテンツは選べないので、かわりに件数を出す。 */
    .m-del { display: flex; align-items: center; justify-content: center; }
    .m-used { font-size: 10.5px; color: var(--muted); text-align: center; line-height: 1.3; }
    .m-row.add { border-top: 2px solid #e3d3b6; margin-top: 4px; }
    /* 種類・分類ごとの見出し（2026-11-11 小沼さん：スプシのように分類ごとに並べる） */
    .m-group { margin: 14px 0 0; padding: 6px 8px; font-size: 13px; font-weight: 800; color: var(--brand-dark); background: var(--surface-2, #f7f1e6); border-radius: 8px; }
    .m-group .cnt { font-weight: 400; font-size: 11.5px; color: var(--muted); margin-left: 6px; }
    .m-kg { display: flex; gap: 4px; }
    .m-kg select { padding: 6px 4px; border: 1px solid var(--line); border-radius: 7px; font-size: 12px; font-family: inherit; width: 74px; background: #fff; }
    html[data-theme="dark"] .m-kg select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    /* まとめて保存バー */
    .m-save-bar { display: flex; justify-content: flex-end; align-items: center; gap: 12px; padding: 12px 4px 2px; }
    .m-save-bar .m-btn { padding: 9px 20px; font-size: 13px; }
    /* 上下の並び替えボタン */
    /* 必要人数（規模別の合計）。一覧でそのまま読めるように小さめ・折り返さない。 */
    .m-req { display: flex; align-items: center; font-size: 12px; color: #4b4540; white-space: nowrap; }
    .m-req-none { color: var(--muted, #8a8178); }
    .m-move { display: flex; gap: 4px; justify-content: center; }
    .m-move button { padding: 4px 9px; font-size: 13px; line-height: 1; }
    .m-move button[disabled] { opacity: .35; cursor: default; }
    .m-id { font-size: 12px; color: #8a7a66; font-weight: 700; }
    /* SFの商品（2026-11-20 小沼さん）。ふだんは畳んでおき、IDの横の「▼」で行の下に開く。
       行は格子（grid）なので、開いた中身は1列目〜最後の列までぶち抜きで出す。 */
    .m-sf-btn { margin-left: 3px; padding: 0 4px; font-size: 10px; line-height: 1.6; border: 1px solid var(--line); border-radius: 5px; background: transparent; color: var(--muted); cursor: pointer; font-family: inherit; }
    .m-sf { grid-column: 1 / -1; margin: 0 0 2px 112px; padding: 6px 10px; font-size: 12px; background: var(--surface-2, #f7f1e6); border-radius: 7px; }
    .m-sf .m-sf-t { font-weight: 700; color: var(--muted); margin-right: 6px; }
    .m-sf ul { margin: 2px 0 0; padding-left: 18px; }
    .m-sf code { font-size: 11.5px; color: var(--muted); margin-left: 8px; user-select: all; }
    .m-row input[type=text], .m-row input[type=number] {
      padding: 6px 8px; border: 1px solid var(--line); border-radius: 7px;
      font-size: 13px; font-family: inherit; width: 100%; box-sizing: border-box; background: #fff;
    }
    .m-chk { font-size: 12px; color: var(--ink); display: inline-flex; align-items: center; gap: 4px; justify-content: center; }
    .m-acts { display: flex; gap: 6px; }
    .m-btn {
      padding: 6px 10px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer;
      font-family: inherit; border: 1px solid var(--line); background: #fff; color: var(--brand-dark);
    }
    .m-btn.primary { background: var(--brand-fill); border-color: var(--brand-dark); color: #fff; }
    .m-btn.danger { color: var(--danger); border-color: #f0b9b9; }
    .m-btn:hover { filter: brightness(.97); }
    a.m-btn { text-decoration: none; display: inline-flex; align-items: center; white-space: nowrap; }

    .m-fixed { display: grid; grid-template-columns: 90px 1fr; gap: 6px 12px; font-size: 13px; }
    .m-fixed .code { font-weight: 800; color: var(--brand-dark); }
    .m-note { font-size: 11.5px; color: var(--muted); margin: 10px 0 0; }

    /* ここから下は「黒ベース（ダークモード）」のときだけ効く上書き。
       上の色は白地むけに直接書いてあるので、黒地だと白いボタン・白い入力欄・
       茶色の文字が読みにくい。緑＝完了／赤＝エラーの意味はそのまま残す。 */
    html[data-theme="dark"] .m-nav a { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .m-nav a:hover { background: var(--surface-hover); }
    html[data-theme="dark"] .flash { border-color: var(--ok-line); color: var(--ok-ink); }
    html[data-theme="dark"] .m-err { border-color: var(--danger-line); color: var(--danger-ink); }
    html[data-theme="dark"] .m-row.add { border-top-color: var(--line); }
    html[data-theme="dark"] .m-req { color: var(--ink); }
    html[data-theme="dark"] .m-id { color: var(--muted); }
    html[data-theme="dark"] .m-row input[type=text],
    html[data-theme="dark"] .m-row input[type=number] { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
    html[data-theme="dark"] .m-btn { background: var(--surface-3); border-color: var(--field-line); }
    html[data-theme="dark"] .m-btn.primary { background: var(--brand-fill); border-color: var(--brand); color: #ffffff; }
    html[data-theme="dark"] .m-btn.danger { color: var(--danger-ink); border-color: var(--danger-line); background: var(--surface-3); }
</style>
@endpush

@section('content')
  @if (session('status'))
    <div class="flash">✓ {{ session('status') }}</div>
  @endif
  @if ($errors->any())
    <div class="m-err">入力を確認してください：{{ $errors->first() }}</div>
  @endif

  <div class="m-nav">
    <a href="#contents">コンテンツ</a>
    <a href="#offices">拠点（事務所）</a>
    <a href="#office-options">拠点ごとの選択肢</a>
    <a href="#positions">ポジション（役割）</a>
    <a href="/masters/drive-map">📁 ドライブの表とのつなぎ</a>
    <a href="/settings">← 設定に戻る</a>
  </div>

  {{-- 削除権限の注釈（1か所にまとめて記載）。Administrator以外には削除ボタンを出さない。 --}}
  @if (optional(Auth::user())->permission !== 'admin')
    <p class="m-note" style="margin:0 0 14px;">※ コンテンツ・拠点の<b>削除</b>は Administrator のみ行えます（追加・編集はどなたでも可能です）。</p>
  @endif

  {{-- ── コンテンツ ── --}}
  <div class="panel m-wrap m-wide" id="contents">
    <div class="panel-head"><h2>コンテンツ</h2></div>
    <p class="m-intro">案件名に使うコンテンツ（水合戦・運動会 など）。ここを直すと案件登録の選択肢に反映されます。<br>
      <b>種類・分類</b>＝スプシ「リアル／オンラインイベント関連資料」の分類です。この分類ごとにまとめて並びます（▲▼はまとまりの中で動きます）。<br>
      「紙」＝謎解きシートが必要なコンテンツ。オンにすると <a href="/paper-stock">謎解きの紙 在庫</a> で集計されます（枚/組＝1チームあたりの必要枚数・基本1）。<br>
      <b>「略称」</b>＝カレンダーの予定名などで、正式名のかわりに使う短い名前です（例「先が見えない防災訓練」→「防災訓練」）。
      <b>空のままなら正式名を使います</b>ので、略称が無いコンテンツは空でOKです。</p>

    {{-- 画面が狭いときは、列を縮めずに横スクロールにする。
         ⚠ 縮めると「コンテンツ名」の欄が先に潰れて、名前が消えたように見える（実際に起きた）。 --}}
    <div class="m-scroll">
    <form method="POST" action="/masters/contents/bulk">
      @csrf
      <div class="m-head">
        <span>削除</span><span>ID</span><span>コンテンツ名</span><span>略称</span><span>種類・分類</span><span>紙</span><span>枚/組</span><span>有効</span><span>必要人数</span><span>並び替え</span><span>操作</span>
      </div>
      <datalist id="genreOptions">@foreach ($genreOptions as $g)<option value="{{ $g }}">@endforeach</datalist>
      @foreach ($contentGroups as $grp)
        <div class="m-group">{{ $grp['kind'] !== '' ? $grp['kind'].' › '.($grp['genre'] !== '' ? $grp['genre'] : '分類なし') : '未分類（種類・分類を選んで「すべて保存」）' }}<span class="cnt">{{ $grp['items']->count() }}件</span></div>
      @foreach ($grp['items'] as $c)
        <div class="m-row">
          {{-- まとめて削除のチェック（2026-08-31 baba要望）。案件CSVの取込で台帳に増えた
               いらないコンテンツを一度に片づけるためのもの。
               ⚠ 案件で使われているコンテンツは選べない＝消すと、その案件のコンテンツ名が
                 行方不明になるため。かわりに「案件で使われている件数」を出す。 --}}
          <div class="m-del">
            @if (($usedCounts[$c->id] ?? 0) > 0)
              <span class="m-used" title="{{ $usedCounts[$c->id] }}件の案件で使われているため削除できません">案件<br>{{ $usedCounts[$c->id] }}件</span>
              {{-- 単発にする（2026-10-09 baba要望）＝台帳から消すが、使っている案件の名前は残す。 --}}
              @if ($canDelete)
                <button type="submit" class="m-btn" formaction="/masters/contents/{{ $c->id }}/oneoff" formnovalidate
                        title="台帳から消して、使っている案件には名前だけ残します（単発のコンテンツ名になります）"
                        onclick="return confirm('{{ $c->id }} を単発にします。台帳から消えて、使っている{{ $usedCounts[$c->id] }}件の案件には名前だけ残ります。よろしいですか？')">単発に</button>
              @endif
            @elseif ($canDelete)
              <input type="checkbox" name="del[]" value="{{ $c->id }}" form="contentBulkDelete"
                     title="このコンテンツを削除する（下の「選んだものを削除」を押すと消えます）">
            @else
              <span class="m-used" title="削除は Administrator のみ">—</span>
            @endif
          </div>
          {{-- IDの横の「▼」＝つながっているSFの商品を行の下に開く（2026-11-20 小沼さん）。
               常に出すとじゃまなので畳んでおく。SFの商品が無いコンテンツには▼を出さない（押しても空なので）。
               type="button" ＝フォームの中なので、付けないと押したとき「すべて保存」が走ってしまう。 --}}
          <span class="m-id">{{ $c->id }}@if ($sfProductsByContent->has($c->id))<button type="button" class="m-sf-btn" aria-expanded="false"
                  title="つながっているSalesforceの商品（{{ $sfProductsByContent[$c->id]->count() }}件）を見る"
                  onclick="var p=this.closest('.m-row').querySelector('.m-sf');p.hidden=!p.hidden;this.textContent=p.hidden?'▼':'▲';this.setAttribute('aria-expanded',p.hidden?'false':'true');">▼</button>@endif</span>
          <input type="text" name="rows[{{ $c->id }}][content_name]" value="{{ $c->content_name }}" required>
          {{-- 略称（2026-08-27 baba要望）。カレンダーの予定名などで正式名のかわりに使う。
               空でよい＝空のときは正式名を使う。 --}}
          <input type="text" name="rows[{{ $c->id }}][short_name]" value="{{ $c->short_name }}" placeholder="略称（任意）">
          {{-- 種類・分類（スプシ「リアル／オンラインイベント関連資料」の分類・2026-11-11 小沼さん）。正本＝ContentGenre。
               ⚠ もとの「分類」（盛り上げ系・真面目系）は画面から外した＝DBには残る（どこでも使っていなかった）。 --}}
          <div class="m-kg">
            <select name="rows[{{ $c->id }}][kind]"><option value="">—</option>@foreach (\App\Support\ContentGenre::KINDS as $k)<option @selected($c->kind === $k)>{{ $k }}</option>@endforeach</select>
            <input type="text" name="rows[{{ $c->id }}][genre]" value="{{ $c->genre }}" placeholder="分類" list="genreOptions">
          </div>
          <label class="m-chk"><input type="checkbox" name="rows[{{ $c->id }}][needs_paper]" value="1" @checked($c->needs_paper)></label>
          <input type="number" name="rows[{{ $c->id }}][sheets_per_team]" value="{{ $c->sheets_per_team ?? 1 }}" min="1" max="99" title="1チームあたりの必要枚数">
          <label class="m-chk"><input type="checkbox" name="rows[{{ $c->id }}][active]" value="1" @checked($c->active)></label>
          {{-- 今その コンテンツに何人ぶん登録されているか（規模別の合計）。毎回「必要人数」画面を開かなくて済むように。 --}}
          <div class="m-req">
            @if (empty($reqTotals[$c->id]))
              <span class="m-req-none" title="規模ごとの必要人数がまだ設定されていません">未設定</span>
            @else
              <span title="小型 {{ $reqTotals[$c->id]['小型'] ?? 0 }}人／中型 {{ $reqTotals[$c->id]['中型'] ?? 0 }}人／大型 {{ $reqTotals[$c->id]['大型'] ?? 0 }}人">小{{ $reqTotals[$c->id]['小型'] ?? 0 }}・中{{ $reqTotals[$c->id]['中型'] ?? 0 }}・大{{ $reqTotals[$c->id]['大型'] ?? 0 }}</span>
            @endif
          </div>
          <div class="m-move">
            <button type="submit" class="m-btn" formaction="/masters/contents/{{ $c->id }}/up/move" formnovalidate title="上へ" @disabled($loop->first)>▲</button>
            <button type="submit" class="m-btn" formaction="/masters/contents/{{ $c->id }}/down/move" formnovalidate title="下へ" @disabled($loop->last)>▼</button>
          </div>
          <div class="m-acts">
            <a class="m-btn" href="/masters/contents/{{ $c->id }}/requirements" title="規模ごとの必要人数を設定">必要人数</a>
            {{-- 削除は Administrator のみ（サーバー側も tier:admin で保護）。他の役割にはボタンを出さない（注釈は画面上部にまとめて記載）。 --}}
            @if (optional(Auth::user())->permission === 'admin')
            <button type="submit" class="m-btn danger" formaction="/masters/contents/{{ $c->id }}/delete"
                    formnovalidate onclick="return confirm('「{{ $c->content_name }}」を削除しますか？')">削除</button>
            @endif
          </div>
          {{-- ▼で開く中身＝SFの商品名と18桁の番号。2つ以上つながっていれば全部並べる。
               ECSの番号（CT-001 など）はそのまま＝ここは見るだけ。 --}}
          @if ($sfProductsByContent->has($c->id))
            <div class="m-sf" hidden>
              <span class="m-sf-t">Salesforceの商品（{{ $sfProductsByContent[$c->id]->count() }}件）</span>
              <ul>
                @foreach ($sfProductsByContent[$c->id] as $sp)
                  <li>{{ $sp->name }}<code>{{ $sp->sf_product_id }}</code></li>
                @endforeach
              </ul>
            </div>
          @endif
        </div>
      @endforeach
      @endforeach
      <div class="m-save-bar">
        <span class="m-note" style="margin:0;">編集した内容をまとめて保存します。</span>
        <button type="submit" class="m-btn primary">すべて保存</button>
      </div>
    </form>

    {{-- まとめて削除（2026-08-31 baba要望・Administratorのみ）。
         上の一覧の「削除」欄のチェックは form="contentBulkDelete" でこちらへ送られる
         （フォームの中にフォームは入れられないため、HTMLの form 属性でつなぐ）。 --}}
    @if ($canDelete)
      <form id="contentBulkDelete" method="POST" action="/masters/contents/bulk-delete"
            onsubmit="return confirm('チェックしたコンテンツを削除します。よろしいですか？（元に戻せません）');">
        @csrf
        <div class="m-save-bar" style="border-top:1px solid var(--line); margin-top:4px;">
          <span class="m-note" style="margin:0;">
            案件CSVの取込などで増えた、いらないコンテンツを片づけられます。<br>
            ⚠ <b>案件で使われているコンテンツは選べません</b>（消すと、その案件のコンテンツ名が分からなくなるため）。<br>
            案件で使われている「謎パ・格付けバトル」のような<b>まとめの名前</b>や、書き方だけ違う<b>同じ名前</b>は
            <a href="/masters/content-cleanup">🧹 コンテンツの片づけ</a> から、案件をつなぎ直してから消せます。<br>
            2026-10-09 に決めた台帳の整理は <a href="/masters/content-reorg">🗂 コンテンツ台帳の整理</a> から一気に直せます。
          </span>
          <button type="submit" class="m-btn danger">選んだものを削除</button>
        </div>
      </form>
    @endif

    <form class="m-row add" method="POST" action="/masters/contents">
      @csrf
      <div class="m-del"></div>
      <span class="m-id">新規</span>
      <input type="text" name="content_name" placeholder="コンテンツ名" required>
      <input type="text" name="short_name" placeholder="略称（任意）">
      <div class="m-kg">
        <select name="kind"><option value="">—</option>@foreach (\App\Support\ContentGenre::KINDS as $k)<option>{{ $k }}</option>@endforeach</select>
        <input type="text" name="genre" placeholder="分類" list="genreOptions">
      </div>
      <label class="m-chk"><input type="checkbox" name="needs_paper" value="1"></label>
      <input type="number" name="sheets_per_team" value="1" min="1" max="99" title="1チームあたりの必要枚数">
      <label class="m-chk"><input type="checkbox" name="active" value="1" checked></label>
      <div class="m-req"><span class="m-req-none">追加後に設定</span></div>
      <div class="m-move" style="color:var(--muted); font-size:11px; align-items:center;">末尾に追加</div>
      <div class="m-acts"><button type="submit" class="m-btn primary">＋ 追加</button></div>
    </form>
    </div>
  </div>

  {{-- ── 拠点（事務所）── --}}
  <div class="panel m-wrap" id="offices" style="margin-top:16px;">
    <div class="panel-head"><h2>拠点（事務所）</h2></div>
    <p class="m-intro">社員・スタッフの所属事務所（東京・大阪 など）。登録画面の「事務所」の選択肢の元になります。▲▼ボタンで並び順を変えられます。</p>

    <form method="POST" action="/masters/offices/bulk">
      @csrf
      <div class="m-head off">
        <span>ID</span><span>拠点名</span><span>並び替え</span><span>有効</span><span>操作</span>
      </div>
      @foreach ($offices as $o)
        <div class="m-row off">
          <span class="m-id">{{ $o->id }}</span>
          <input type="text" name="rows[{{ $o->id }}][name]" value="{{ $o->name }}" required>
          <div class="m-move">
            <button type="submit" class="m-btn" formaction="/masters/offices/{{ $o->id }}/up/move" formnovalidate title="上へ" @disabled($loop->first)>▲</button>
            <button type="submit" class="m-btn" formaction="/masters/offices/{{ $o->id }}/down/move" formnovalidate title="下へ" @disabled($loop->last)>▼</button>
          </div>
          <label class="m-chk"><input type="checkbox" name="rows[{{ $o->id }}][active]" value="1" @checked($o->active)></label>
          <div class="m-acts">
            {{-- 削除は Administrator のみ（サーバー側も tier:admin で保護）。他の役割にはボタンを出さない（注釈は画面上部にまとめて記載）。 --}}
            @if (optional(Auth::user())->permission === 'admin')
            <button type="submit" class="m-btn danger" formaction="/masters/offices/{{ $o->id }}/delete"
                    formnovalidate onclick="return confirm('拠点「{{ $o->name }}」を削除しますか？')">削除</button>
            @endif
          </div>
        </div>
      @endforeach
      <div class="m-save-bar">
        <span class="m-note" style="margin:0;">拠点名・有効をまとめて保存します（並び順は▲▼で即反映）。</span>
        <button type="submit" class="m-btn primary">すべて保存</button>
      </div>
    </form>

    <form class="m-row off add" method="POST" action="/masters/offices">
      @csrf
      <span class="m-id">新規</span>
      <input type="text" name="name" placeholder="拠点名" required>
      <div class="m-move" style="color:var(--muted); font-size:11px; align-items:center;">末尾に追加</div>
      <label class="m-chk"><input type="checkbox" name="active" value="1" checked></label>
      <div class="m-acts"><button type="submit" class="m-btn primary">＋ 追加</button></div>
    </form>
  </div>

  {{-- ── 拠点ごとの選択肢（集合形式・音響機材・移動車両・運営場所）── --}}
  <div class="panel m-wrap" id="office-options" style="margin-top:16px;">
    <div class="panel-head"><h2>拠点ごとの選択肢</h2></div>
    <p class="m-intro">
      案件登録の<b>集合形式・音響機材・移動車両・運営場所</b>で選べるものを、<b>拠点ごとに</b>決められます。<br>
      東京にしか無いもの（大住・広宣・IKUSAカー など）が、他の拠点で出ないようにするための設定です。<br>
      <b>1行に1つ</b>書いてください。並べた順にプルダウンへ出ます。<b>まだ設定していない拠点は、東京と同じ内容（既定）が出ます。</b>
    </p>

    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
      <span style="font-size:13px; font-weight:700;">編集する拠点</span>
      @foreach ($optionOffices as $o)
        <a class="m-btn {{ $o === $optionOffice ? 'primary' : '' }}"
           href="/masters?office={{ urlencode($o) }}#office-options">{{ $o }}</a>
      @endforeach
    </div>

    <form method="POST" action="/masters/office-options">
      @csrf
      <input type="hidden" name="office" value="{{ $optionOffice }}">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
        @foreach ($optionKinds as $kind => $label)
          <div>
            <label style="display:block; font-size:13px; font-weight:700; margin-bottom:4px;">{{ $label }}</label>
            <textarea name="kinds[{{ $kind }}]" rows="9"
                      style="width:100%; font-family:inherit; font-size:13px; padding:8px; border:1px solid var(--line); border-radius:8px;">{{ $optionTexts[$kind] }}</textarea>
          </div>
        @endforeach
      </div>
      <div class="m-save-bar">
        <span class="m-note" style="margin:0;">
          <b>{{ $optionOffice }}</b> の選択肢を保存します。※「運営場所」には、ほかの拠点への<b>「○○依頼」</b>が自動で足されます（ここに書く必要はありません）。
        </span>
        <button type="submit" class="m-btn primary">保存</button>
      </div>
    </form>
  </div>

  {{-- ── ポジション（役割）＝表示のみ ── --}}
  <div class="panel m-wrap" id="positions" style="margin-top:16px;">
    <div class="panel-head"><h2>ポジション（役割）</h2></div>
    <p class="m-intro">アサインで使う役割の一覧です。</p>
    <div class="m-fixed">
      @foreach ($positions as $code => $label)
        <span class="code">{{ $code }}</span><span>{{ $label }}</span>
      @endforeach
    </div>
    <p class="m-note">
      ※ 役割コード（D／SD／OP…）は、アサインや実績集計など多くの画面で共通して使う「システムの土台」です。
      取り違えを防ぐため、ここでは追加・変更できません（変更が必要なときは開発で対応します）。
    </p>
  </div>

  {{-- 保存・追加・並び替えのたびに画面がいちばん上（#contents の見出し）へ戻るのを防ぐ（2026-11-18 小沼さん）。
       押す直前の縦の位置をこのブラウザに覚えておき、読み込み直したあと同じ位置へ戻す。
       ⚠ 覚えるのは位置だけ（保存の中身には関係しない）。15分より古い位置は使わない＝あとで開いたときに勝手に飛ばないように。 --}}
  <script>
  (function () {
    var KEY = 'ecs_masters_scroll';
    function remember() {
      try { sessionStorage.setItem(KEY, JSON.stringify({ y: window.scrollY || window.pageYOffset || 0, t: Date.now() })); } catch (e) {}
    }
    function restore() {
      var saved = null;
      try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) {}
      if (!saved || typeof saved.y !== 'number' || Date.now() - saved.t > 15 * 60 * 1000) return;
      // #contents などの見出しへ飛ぶ動きのあとに戻す（先に戻すと、見出しの位置で上書きされる）
      var go = function () { window.scrollTo(0, saved.y); };
      go();
      window.addEventListener('load', function () { go(); setTimeout(go, 50); });
    }
    try {
      // 保存・追加・並び替え・削除＝どのフォームを送るときも、今の位置を覚える
      document.addEventListener('submit', remember, true);
      // 「必要人数」などマスタの別ページへ行くときも覚える（戻ってきたときに同じ行が見えるように）
      document.addEventListener('click', function (ev) {
        var a = ev.target && ev.target.closest ? ev.target.closest('a[href^="/masters/"]') : null;
        if (a) remember();
      }, true);
      restore();
    } catch (e) {}
  })();
  </script>
@endsection
