{{-- 全画面共通のサイドバー（左メニュー）。$active に画面名を渡すと、その項目が選択状態になる。 --}}
{{-- リンク先：Blade化が済んだ画面は「/dashboard」のようなきれいなURL、まだの画面は「/ecs/◯◯.html」（モックのまま動く）。 --}}
{{-- グループ見出し（案件／アサイン等）はクリックで開閉できる。開閉状態はブラウザに記憶（localStorage）。 --}}
<aside class="sidebar">
  <div class="logo">ECS<small>スタッフアサイン管理</small></div>
  <nav>
    {{-- ⚠ ここから下（社員向けのメニュー一覧）は「社員以上」にだけ出す。
         理由：マイプロフィール(/profile)・パスワード変更(/password)はスタッフも入れる画面で、
              この土台(layouts.app)を使うため、囲まないとスタッフに社員用メニューが丸ごと見えていた。
              中身は EnsureTier が守っているので押しても入れないが、メニュー名だけ読めていた（2026-09-07 指摘）。 --}}
    @if (in_array(optional(Auth::user())->permission, ['employee', 'manager', 'admin'], true))
    <a class="{{ ($active ?? '') === 'dashboard' ? 'active' : '' }}" href="/dashboard"><span class="nav-icon">{!! \App\Support\NavIcon::svg('dashboard') !!}</span> ダッシュボード</a>
    <a class="{{ ($active ?? '') === 'stats' ? 'active' : '' }}" href="/stats"><span class="nav-icon">{!! \App\Support\NavIcon::svg('trending') !!}</span> 集計ダッシュボード</a>
    <a class="{{ ($active ?? '') === 'mypage' ? 'active' : '' }}" href="/mypage"><span class="nav-icon">{!! \App\Support\NavIcon::svg('user') !!}</span> マイページ</a>
    <a class="{{ ($active ?? '') === 'employee_availability' ? 'active' : '' }}" href="/employee-availability"><span class="nav-icon">{!! \App\Support\NavIcon::svg('calendar') !!}</span> 社員の出勤可能日</a>
    <a class="{{ ($active ?? '') === 'mypage_finance' ? 'active' : '' }}" href="/mypage-finance"><span class="nav-icon">{!! \App\Support\NavIcon::svg('wallet') !!}</span> 収支入力</a>
    {{-- 収支一覧＝月ごとの売上・経費・利益と「入力済みか」。見るのは社員以上ぜんぶ・直すのは担当と管理者以上。 --}}
    <a class="{{ ($active ?? '') === 'finance_list' ? 'active' : '' }}" href="/finance-list"><span class="nav-icon">{!! \App\Support\NavIcon::svg('bars') !!}</span> 収支一覧</a>
    {{-- 使い方ガイド（社内向け）。別タブで開く＝作業を邪魔しない。機能が増えたら guide.blade.php を更新。 --}}
    <a href="/guide" target="_blank" rel="noopener"><span class="nav-icon">{!! \App\Support\NavIcon::svg('book') !!}</span> 使い方ガイド</a>
    {{-- 🐞 不具合を報告（2026-12-14）。中身は partials/error_watch_js。⚠ 画面に浮かせると確定ボタンにかぶる・右上だとスクロールで消える（2026-12-25）のでメニューに置く。
         マイメニューでは必須（正本 MyMenu::REQUIRED）＝絞っている人にも必ず出る。 --}}
    <a href="#" id="ecsBugBtn" data-menu-key="popup:bug-report" onclick="if (window.ecsOpenBugReport) { ecsOpenBugReport(); } return false;"><span class="nav-icon">{!! \App\Support\NavIcon::svg('shield') !!}</span> 🐞 不具合を報告</a>

    <div class="nav-group" data-group="案件">
      <div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> 案件</div>
      <div class="group-items">
        <a class="{{ ($active ?? '') === 'projects' ? 'active' : '' }}" href="/projects"><span class="nav-icon">{!! \App\Support\NavIcon::svg('list') !!}</span> 案件一覧</a>
        {{-- 年月フォルダ（案件一覧の画面だけJSで中身が入る。他画面では空のまま） --}}
        <div class="ym-tree" id="ymTree"></div>
        {{-- 過去案件（2026-10-09）＝終わった案件を年→月で見る。案件一覧を重くしないために分けた。 --}}
        <a class="{{ ($active ?? '') === 'past_projects' ? 'active' : '' }}" href="/past-projects"><span class="nav-icon">{!! \App\Support\NavIcon::svg('archive') !!}</span> 過去案件</a>
        {{-- アサイン表は「案件の分類」なので案件グループに置く（baba 2026-07-16）。 --}}
        <a class="{{ ($active ?? '') === 'assign_sheet' ? 'active' : '' }}" href="/assign-sheet"><span class="nav-icon">{!! \App\Support\NavIcon::svg('clipboard') !!}</span> アサイン表</a>
        <a class="{{ ($active ?? '') === 'project_form' ? 'active' : '' }}" href="/project-form"><span class="nav-icon">{!! \App\Support\NavIcon::svg('plus') !!}</span> 案件登録</a>
        {{-- Salesforce受信箱は社員も使える。場所は「カレンダー未登録の案件」の上（2026-12-22 小沼さん）。 --}}
        <a class="{{ ($active ?? '') === 'sf_inbox' ? 'active' : '' }}" href="/sf-inbox"><span class="nav-icon">{!! \App\Support\NavIcon::svg('archive') !!}</span> Salesforce受信箱</a>
        {{-- カレンダー未登録の案件＝拠点のイベントカレンダーにまだ入れていない案件（2026-12-01 小沼さん・FB No.33）。そこから代わりに登録もできる。
             車・音響機材の空き一覧＋食い違い（2026-12-02 小沼さん・正本＝App\Support\GearCalendars）。
             ⚠ 2つとも「管理」から「案件」へ移した（12/3 小沼さん）。門は社員以上（ルートが tier:employee）。 --}}
        <a class="{{ ($active ?? '') === 'calendar_unregistered' ? 'active' : '' }}" href="/calendar-unregistered"><span class="nav-icon">{!! \App\Support\NavIcon::svg('calendar') !!}</span> カレンダー未登録の案件</a>
        <a class="{{ ($active ?? '') === 'gear' ? 'active' : '' }}" href="/gear"><span class="nav-icon">{!! \App\Support\NavIcon::svg('radio') !!}</span> 車・音響機材の空き</a>
        {{-- コンテンツのかぶり（2026-12-10 小沼さん）＝同じコンテンツの案件が近い日に重なっていないか（道具の取り合い）。正本＝App\Support\ContentOverlap。 --}}
        <a class="{{ ($active ?? '') === 'content_overlap' ? 'active' : '' }}" href="/content-overlap"><span class="nav-icon">{!! \App\Support\NavIcon::svg('zap') !!}</span> コンテンツのかぶり</a>
        <a class="{{ ($active ?? '') === 'assign_publish' ? 'active' : '' }}" href="/assign-publish"><span class="nav-icon">{!! \App\Support\NavIcon::svg('megaphone') !!}</span> スタッフ公開ボード</a>
        {{-- 🧪お試しスタッフ（2026-12-17 小沼さん）。社員が開くと「お試しの子」になりかわってスタッフ画面を使う（正本＝App\Support\TrialStaff）。別タブ＝閉じれば社員の画面に戻る。 --}}
        <a href="/staff-portal" target="_blank" rel="noopener"><span class="nav-icon">{!! \App\Support\NavIcon::svg('user') !!}</span> 👁 スタッフ画面（お試し）</a>
        {{-- 編集履歴＝「誰がいつ何を変えたか」。複数人で同じ案件を触るときの言った言わないを防ぐ。 --}}
        <a class="{{ ($active ?? '') === 'project_history' ? 'active' : '' }}" href="/project-history"><span class="nav-icon">{!! \App\Support\NavIcon::svg('history') !!}</span> 編集履歴</a>
        <a class="{{ ($active ?? '') === 'count_reminder' ? 'active' : '' }}" href="/count-reminder"><span class="nav-icon">{!! \App\Support\NavIcon::svg('alarm') !!}</span> 人数確定リマインド</a>
        {{-- 収支未入力リマインド＝締切(イベント終了後3営業日)を過ぎて未入力の案件をDへタスク化。 --}}
        <a class="{{ ($active ?? '') === 'finance_reminder' ? 'active' : '' }}" href="/finance-reminder"><span class="nav-icon">{!! \App\Support\NavIcon::svg('bell') !!}</span> 収支未入力リマインド</a>
        <a href="#" data-menu-key="popup:projects-agg" onclick="(window.openAggWindow ? openAggWindow() : window.open('/projects-agg','ecs_agg','width=820,height=640')); return false;"><span class="nav-icon">{!! \App\Support\NavIcon::svg('pie') !!}</span> 社員・ディレクター集計</a>
        {{-- アクティブスタッフ増加計画（2026-09-17 baba要望）。
             ⚠ 2026-09-18：常時表示にし、設定もこの画面の中に移した。
             ⚠ 置き場所は「案件」のくくり（2026-09-18 baba指定）。 --}}
        <a class="{{ ($active ?? '') === 'active_bonus' ? 'active' : '' }}" href="/active-bonus"><span class="nav-icon">{!! \App\Support\NavIcon::svg('flame') !!}</span> アクティブスタッフ増加計画</a>
      </div>
    </div>

    <div class="nav-group" data-group="アサイン">
      <div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> アサイン</div>
      <div class="group-items">
        <a class="{{ ($active ?? '') === 'assign_dashboard' ? 'active' : '' }}" href="/assign-dashboard"><span class="nav-icon">{!! \App\Support\NavIcon::svg('grid') !!}</span> アサインダッシュボード</a>
        <a class="{{ ($active ?? '') === 'assign' ? 'active' : '' }}" href="/assign"><span class="nav-icon">{!! \App\Support\NavIcon::svg('columns') !!}</span> 日別ボード</a>
        <a class="{{ ($active ?? '') === 'assign_detail' ? 'active' : '' }}" href="/assign-detail"><span class="nav-icon">{!! \App\Support\NavIcon::svg('target') !!}</span> 案件別アサイン（案件を選ぶ）</a>
        <a class="{{ ($active ?? '') === 'pickup' ? 'active' : '' }}" href="/pickup"><span class="nav-icon">{!! \App\Support\NavIcon::svg('pin') !!}</span> ピックアップ</a>
        <a class="{{ ($active ?? '') === 'assign_director' ? 'active' : '' }}" href="/assign-director"><span class="nav-icon">{!! \App\Support\NavIcon::svg('video') !!}</span> D決め（ディレクター）</a>
        {{-- ⚠ 2026-09-10：「エントリー新着（来た順）」はこの一覧の**4つ目のタブ**になりました
             （メニューが長くなったため・baba要望）。`/entry-feed` を開くとそのタブへ転送します。 --}}
        <a class="{{ ($active ?? '') === 'entries' ? 'active' : '' }}" href="/entries"><span class="nav-icon">{!! \App\Support\NavIcon::svg('user-check') !!}</span> エントリー一覧</a>
        <a class="{{ ($active ?? '') === 'auto_assign_month' ? 'active' : '' }}" href="/auto-assign-month"><span class="nav-icon">{!! \App\Support\NavIcon::svg('zap') !!}</span> 月まとめ自動アサイン</a>
        {{-- 新人ページ（2026-10-09 baba要望）＝新人ごとの進み具合と、FCに入れる案（見るだけ）。 --}}
        <a class="{{ ($active ?? '') === 'rookies' ? 'active' : '' }}" href="/rookies"><span class="nav-icon">{!! \App\Support\NavIcon::svg('sprout') !!}</span> 新人</a>
        {{-- 派遣一覧＝どの案件にどこへ何名頼んだかのシート（2026-09-03 baba要望）。
             ⚠ 入れる場所は日別ボードの「＋派遣」。それまでDBに何も残っていなかった。 --}}
        <a class="{{ ($active ?? '') === 'dispatch_list' ? 'active' : '' }}" href="/dispatch-list"><span class="nav-icon">{!! \App\Support\NavIcon::svg('user-plus') !!}</span> 派遣一覧</a>
        {{-- 配信・中継案件一覧＝配信／中継のある案件だけを並べ、配信担当を決める画面
             （2026-09-18・FBシート No.21 馬場さん）。 --}}
        <a class="{{ ($active ?? '') === 'broadcast_list' ? 'active' : '' }}" href="/broadcast-list"><span class="nav-icon">{!! \App\Support\NavIcon::svg('radio') !!}</span> 配信・中継案件一覧</a>
        {{-- 経験回数＝「このコンテンツをやったことがある人は誰か」を探す画面。名簿の詳細から独立させた（2026-08-28）。 --}}
        <a class="{{ ($active ?? '') === 'experience' ? 'active' : '' }}" href="/experience"><span class="nav-icon">{!! \App\Support\NavIcon::svg('award') !!}</span> 経験回数</a>
        <a href="#" data-menu-key="popup:assign-wishlist" onclick="window.open('/assign-wishlist','ecs_wishlist','width=900,height=720'); return false;"><span class="nav-icon">{!! \App\Support\NavIcon::svg('pie') !!}</span> スタッフ集計</a>
      </div>
    </div>

    <div class="nav-group" data-group="その他">
      <div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> その他</div>
      <div class="group-items">
        <a class="{{ ($active ?? '') === 'paper_stock' ? 'active' : '' }}" href="/paper-stock"><span class="nav-icon">{!! \App\Support\NavIcon::svg('file') !!}</span> 謎解きの紙 在庫</a>
      </div>
    </div>

    <div class="nav-group" data-group="管理">
      <div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> 管理</div>
      <div class="group-items">
        <a class="{{ ($active ?? '') === 'staff' ? 'active' : '' }}" href="/staff"><span class="nav-icon">{!! \App\Support\NavIcon::svg('users') !!}</span> スタッフ（名簿・稼働状況）</a>
        {{-- スタッフ別アサイン（請求書チェック）（2026-10-13）。 --}}
        <a class="{{ ($active ?? '') === 'staff_invoice_check' ? 'active' : '' }}" href="/staff-invoice-check"><span class="nav-icon">{!! \App\Support\NavIcon::svg('receipt') !!}</span> 請求書チェック・手当管理表</a>
        <a class="{{ ($active ?? '') === 'employees' ? 'active' : '' }}" href="/employees"><span class="nav-icon">{!! \App\Support\NavIcon::svg('briefcase') !!}</span> 社員名簿</a>
        {{-- 社員別アサイン一覧（2026-10-13）。 --}}
        <a class="{{ ($active ?? '') === 'employee_assignments' ? 'active' : '' }}" href="/employee-assignments"><span class="nav-icon">{!! \App\Support\NavIcon::svg('users') !!}</span> 社員別アサイン一覧</a>
        {{-- サイズ一覧（靴・服・身長だけ・2026-11-02）。 --}}
        <a class="{{ ($active ?? '') === 'sizes' ? 'active' : '' }}" href="/sizes"><span class="nav-icon">{!! \App\Support\NavIcon::svg('shirt') !!}</span> サイズ一覧</a>
        @if (in_array(optional(Auth::user())->permission, ['manager', 'admin'], true))
        <a class="{{ ($active ?? '') === 'account_new' ? 'active' : '' }}" href="/account-new"><span class="nav-icon">{!! \App\Support\NavIcon::svg('key') !!}</span> アカウント発行</a>
        {{-- CSV取込は増やさず1項目に集約。ハブ画面から名簿・コンテンツ・案件の各取込へ。 --}}
        <a class="{{ in_array(($active ?? ''), ['imports', 'person_import', 'content_import', 'project_import'], true) ? 'active' : '' }}" href="/imports"><span class="nav-icon">{!! \App\Support\NavIcon::svg('upload') !!}</span> CSV一括取込</a>
        {{-- 差分チェック（2026-12-17）。アサイン表とECSの差分を表で見て、チェックしたものを取り込む。 --}}
        <a class="{{ ($active ?? '') === 'diff_check' ? 'active' : '' }}" href="/diff-check"><span class="nav-icon">{!! \App\Support\NavIcon::svg('clipboard') !!}</span> 差分チェック</a>
        {{-- Salesforce連携（2026-11-16）。受信箱＝SFの商談が入る場所（登録を押すまで案件は変わらない）。
             商品の対応表＝SFの商品をECSのコンテンツにつなぐ表。対応表は管理者以上だけ（門は routes の tier:manager）。受信箱は「案件」のグループ（社員以上）。 --}}
        <a class="{{ ($active ?? '') === 'sf_products' ? 'active' : '' }}" href="/sf-products"><span class="nav-icon">{!! \App\Support\NavIcon::svg('clipboard') !!}</span> Salesforce商品の対応表</a>
        @endif
        {{-- 共通設定＝マスタ管理・システム設定。MTG日などは社員も変更できるので社員以上に表示（マスタ削除だけAdministrator限定）。 --}}
        <a class="{{ ($active ?? '') === 'error_reports' ? 'active' : '' }}" href="/error-reports"><span class="nav-icon">{!! \App\Support\NavIcon::svg('shield') !!}</span> エラーの見張り</a>
        <a class="{{ ($active ?? '') === 'settings' ? 'active' : '' }}" href="/settings"><span class="nav-icon">{!! \App\Support\NavIcon::svg('sliders') !!}</span> 共通設定</a>
        {{-- Administrator（全権）専用コンソール。権限変更など「Administratorだけの作業」をここに集約。 --}}
        @if (optional(Auth::user())->permission === 'admin')
        <a class="{{ ($active ?? '') === 'admin_console' ? 'active' : '' }}" href="/admin-console"><span class="nav-icon">{!! \App\Support\NavIcon::svg('shield') !!}</span> Administrator（管理）</a>
        @endif
      </div>
    </div>
    @else
    {{-- スタッフはこちら（/profile・/password を開いたとき）。自分の画面へ戻る道だけ出す。 --}}
    <a href="/staff-portal"><span class="nav-icon">{!! \App\Support\NavIcon::svg('home') !!}</span> スタッフ画面へ戻る</a>
    @if (\App\Http\Controllers\SizeListController::canView(Auth::user()))
    <a class="{{ ($active ?? '') === 'sizes' ? 'active' : '' }}" href="/sizes"><span class="nav-icon">{!! \App\Support\NavIcon::svg('shirt') !!}</span> サイズ一覧</a>
    @endif
    <a href="/guide-staff" target="_blank" rel="noopener"><span class="nav-icon">{!! \App\Support\NavIcon::svg('book') !!}</span> 使い方ガイド</a>
    @endif
  </nav>
  <div class="userbox">
    @auth
      @php
        $permLabels = ['admin' => 'Administrator', 'manager' => '管理者', 'employee' => '社員', 'staff' => 'スタッフ'];
        $u = Auth::user();
      @endphp
      <strong>{{ $u->name }} さん</strong>
      {{ $permLabels[$u->permission] ?? '社員' }}
      <div style="margin-top:8px; display:flex; flex-direction:column; gap:4px; font-size:12px;">
        <a href="/profile" style="color:var(--muted); text-decoration:underline;">マイプロフィール</a>
        <a href="/password" style="color:var(--muted); text-decoration:underline;">パスワード変更</a>
        @if (in_array($u->permission, ['employee', 'manager', 'admin'], true))
        <a href="/my-menu" style="color:var(--muted); text-decoration:underline;">★ メニューの並べ替え</a>
        @endif
        <form method="POST" action="/logout" style="margin:2px 0 0;">
          @csrf
          <button type="submit" style="background:none; border:none; padding:0; color:var(--muted); cursor:pointer; font:inherit; text-decoration:underline;">ログアウト</button>
        </form>
      </div>
    @endauth

    {{-- 表示の切り替え（困ったとき用の逃げ道）。
         ふだんは画面の幅で自動的にスマホ表示／PC表示が決まるが、
         列の多い画面などは「スマホでもPC表示のまま拡大して見たい」ことがあるため、
         手動で上書きできるようにする。選んだ状態はその端末に記憶する。
         スマホ・タブレット（端末の実寸が狭いもの）でしか意味がないので、
         PCでは JS 側で丸ごと隠している。 --}}
    <button type="button" class="pc-mode-btn" id="pcModeBtn" onclick="ECStogglePcMode()" hidden></button>
  </div>
</aside>
<script>
  // --- 表示の切り替え（スマホ表示 ⇔ PC表示）---
  // 仕組み：PC表示を選ぶと「この画面は1200px幅として扱って」とブラウザに伝えるだけ。
  //         画面を作り分けているわけではないので、直す場所は今までどおり1か所で済む。
  // 切り替えは読み込み直して反映する（表示の指定を途中で変えると、機種によって効かないため）。
  function ECStogglePcMode(){
    var on = document.documentElement.classList.contains('force-pc');
    try { localStorage.setItem('ecs_force_pc', on ? '0' : '1'); } catch (e) {}
    location.reload();
  }
  (function(){
    var btn = document.getElementById('pcModeBtn');
    if (!btn) return;
    var forced = document.documentElement.classList.contains('force-pc');
    // screen.width＝端末そのものの横幅。PC表示に切り替えても変わらないので、
    // 「いまPC表示中でも、元はスマホ」を正しく見分けられる。
    var narrowDevice = (window.screen && window.screen.width <= 900);
    if (!narrowDevice && !forced) return;               // PCでは出さない
    btn.hidden = false;
    btn.textContent = forced ? '📱 スマホ表示に戻す' : '🖥 PC表示に切り替える';
  })();

  // --- マイメニュー（2026-12-02）---
  // 本人が /my-menu で選んだ項目を、選んだ順で一番上に「★ マイメニュー」として出し、
  // それ以外は「すべてのメニュー」にたたんで入れる（消さない＝いつでも開けば全部ある）。
  // ⚠ 拾うのは「いまこのメニューに出ている項目」だけ。権限で出ていない項目は合言葉が保存されていても出ない。
  // ⚠ 合言葉＝リンク先（href）。別窓で開く項目は href が "#" なので data-menu-key で見分ける。
  // ⚠ 何も選んでいない人は、いままでとまったく同じメニュー（ここは何もしない）。
  (function(){
    try {
      var keys = @json(in_array(optional(Auth::user())->permission, ['employee', 'manager', 'admin'], true) ? \App\Support\MyMenu::keysFor(Auth::user()) : []);
      if (!keys || !keys.length) return;
      var nav = document.querySelector('.sidebar nav');
      if (!nav || !nav.querySelector('.nav-group')) return;   // 社員用のメニューが無い（スタッフ）ときは何もしない
      var keyOf = function(a){ return a.getAttribute('data-menu-key') || a.getAttribute('href'); };
      var byKey = {};
      nav.querySelectorAll('a').forEach(function(a){
        var k = keyOf(a);
        if (k && k !== '#' && !byKey[k]) byKey[k] = a;
      });
      var picked = keys.filter(function(k){ return byKey[k]; });
      if (!picked.length) return;

      // ① いまのメニューを丸ごと「すべてのメニュー」の箱へ移す（最初はたたんでおく）。
      var all = document.createElement('div');
      all.className = 'nav-group all-menu collapsed';
      all.setAttribute('data-group', 'すべてのメニュー');
      all.innerHTML = '<div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> すべてのメニュー</div><div class="group-items"></div>';
      var allBox = all.querySelector('.group-items');
      while (nav.firstChild) allBox.appendChild(nav.firstChild);

      // ② 選んだ項目の写しを、選んだ順に「★ マイメニュー」へ並べる。
      var mine = document.createElement('div');
      mine.className = 'nav-group my-menu';
      mine.setAttribute('data-group', 'マイメニュー');
      mine.innerHTML = '<div class="group-label" onclick="ECStoggleGroup(this)"><span class="caret">▾</span> ★ マイメニュー</div><div class="group-items"></div>';
      var mineBox = mine.querySelector('.group-items');
      picked.forEach(function(k){
        var c = byKey[k].cloneNode(true);
        c.setAttribute('data-menu-clone', '1');
        c.removeAttribute('id');   // 同じ id が2つにならないように
        mineBox.appendChild(c);
      });
      var edit = document.createElement('a');
      edit.href = '/my-menu';
      edit.className = 'my-menu-edit';
      edit.style.cssText = 'font-size:11.5px; color:var(--muted);';
      edit.textContent = '✎ マイメニューを並べ替える';
      mineBox.appendChild(edit);

      nav.appendChild(mine);
      nav.appendChild(all);
    } catch (e) {}
  })();

  // グループ見出しをクリックすると、その下の項目を開閉する。
  function ECStoggleGroup(el){
    var g = el.closest('.nav-group');
    g.classList.toggle('collapsed');
    try {
      var key = 'ecs_nav_collapsed';
      var arr = JSON.parse(localStorage.getItem(key) || '[]');
      var name = g.getAttribute('data-group');
      var i = arr.indexOf(name);
      if (g.classList.contains('collapsed')) { if (i < 0) arr.push(name); }
      else { if (i >= 0) arr.splice(i, 1); }
      localStorage.setItem(key, JSON.stringify(arr));
    } catch (e) {}
  }
  // ページを開いたとき、前回たたんだグループを再現する。
  // ただし「いま開いているページ」が含まれるグループは必ず開く（迷子防止）。
  (function(){
    try {
      var arr = JSON.parse(localStorage.getItem('ecs_nav_collapsed') || '[]');
      document.querySelectorAll('.sidebar .nav-group').forEach(function(g){
        if (arr.indexOf(g.getAttribute('data-group')) >= 0) g.classList.add('collapsed');
        // ⚠ マイメニューに同じ項目が出ているなら、「すべてのメニュー」はたたんだままにする（同じ項目が2つ見えないように）。
        if (g.classList.contains('all-menu') && document.querySelector('.sidebar .my-menu a.active')) return;
        if (g.querySelector('a.active')) g.classList.remove('collapsed');
      });
    } catch (e) {}
  })();
</script>
