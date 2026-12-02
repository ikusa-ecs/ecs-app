@extends('layouts.app')
@section('title', 'マイメニューの並べ替え')
@section('h1', '★ マイメニューの並べ替え')
@php($active = 'my_menu')

@push('head')
<style>
  .mm-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin: 0 0 14px; }
  .mm-flash { padding: 10px 12px; border-radius: 8px; background: var(--ok-soft); color: var(--ok-ink); margin-bottom: 12px; font-size: 13px; }
  .mm-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; align-items: start; }
  @media (max-width: 760px) { .mm-cols { grid-template-columns: 1fr; } }
  .mm-cols h2 { font-size: 14px; margin: 0 0 8px; }
  .mm-note { font-size: 12px; color: var(--muted); margin: 0 0 8px; }
  .mm-list { list-style: none; margin: 0; padding: 0; min-height: 48px; border: 1px dashed var(--line); border-radius: 8px; }
  .mm-list li { display: flex; align-items: center; gap: 8px; padding: 7px 8px; border-bottom: 1px solid var(--line); background: var(--panel); font-size: 13px; color: var(--ink); }
  .mm-list li:last-child { border-bottom: none; }
  .mm-list .mm-empty { color: var(--muted); justify-content: center; border: none; background: none; }
  .mm-handle { cursor: grab; color: var(--muted); user-select: none; padding: 0 2px; }
  .mm-name { flex: 1; display: flex; align-items: center; gap: 6px; }
  .mm-name svg { width: 16px; height: 16px; }
  .mm-mini { border: 1px solid var(--line); background: var(--panel); color: var(--ink); border-radius: 6px; padding: 2px 7px; font: inherit; font-size: 12px; cursor: pointer; }
  .mm-must { font-size: 11px; color: var(--muted); border: 1px solid var(--line); border-radius: 6px; padding: 1px 6px; }
  .mm-ghost { opacity: .4; }
  .mm-group { margin-bottom: 10px; }
  .mm-group-name { font-size: 11.5px; font-weight: 700; color: var(--muted); margin: 6px 0 4px; }
  .mm-add { display: flex; align-items: center; gap: 6px; width: 100%; text-align: left; border: 1px solid var(--line); background: var(--panel); color: var(--ink); border-radius: 6px; padding: 6px 8px; margin-bottom: 4px; font: inherit; font-size: 12.5px; cursor: pointer; }
  .mm-add svg { width: 15px; height: 15px; }
  .mm-add[disabled] { opacity: .45; cursor: default; }
  .mm-presets { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding: 10px 12px; margin-bottom: 16px; border: 1px solid var(--line); border-radius: 8px; background: var(--surface-2); }
  .mm-presets .mm-btn { padding: 6px 12px; font-size: 12.5px; }
  .mm-presets-label { font-size: 12.5px; font-weight: 700; }
  .mm-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
  .mm-btn { padding: 9px 18px; border: 1px solid var(--brand-fill); border-radius: 8px; font-size: 13.5px; font-weight: 700; font-family: inherit; background: var(--brand-fill); color: #fff; cursor: pointer; }
  .mm-btn.sub { background: var(--panel); color: var(--ink); border-color: var(--line); font-weight: 400; }
</style>
@endpush

@section('content')
{{-- マイメニュー（2026-12-02）。保存の正本＝App\Support\MyMenu／メニューの中身と権限の正本＝partials/sidebar.blade.php。
     ⚠ ここに「メニューの一覧」を書かない。左のメニューに出ている項目をそのまま拾って選べるようにしている
       （新しい画面を足しても、ここは直さなくてよい・権限で見えない項目は最初から選べない）。 --}}
@if (session('status'))
  <div class="mm-flash">{{ session('status') }}</div>
@endif

<div class="panel">
  <p class="mm-intro">
    よく使う画面を選んで並べると、左のメニューのいちばん上に<b>「★ マイメニュー」</b>として出ます。
    それ以外の画面は<b>「すべてのメニュー」</b>にたたんで入ります（消えません。開けばいつでも全部あります）。<br>
    設定は<b>あなたのアカウントに保存</b>されるので、会社のPCでもスマホでも同じメニューになります。ほかの人のメニューは変わりません。
  </p>

  {{-- はじめのセット（正本＝App\Support\MyMenu::PRESETS）。押すと左の一覧が入れ替わる（保存するまで決まらない）。 --}}
  <div class="mm-presets">
    <span class="mm-presets-label">セットから始める：</span>
    @foreach (\App\Support\MyMenu::PRESETS as $code => $preset)
      <button type="button" class="mm-btn sub" data-preset="{{ $code }}">{{ $preset['label'] }}</button>
    @endforeach
    <button type="button" class="mm-btn sub" data-preset="">全表示（いままでどおり）</button>
    <div class="mm-note" style="width:100%; margin:6px 0 0;">セットを選んだあと、要らないものを × で外したり、並べ替えたりしてから「保存する」を押してください。</div>
  </div>

  <div class="mm-cols">
    <div>
      <h2>★ マイメニュー（上から順に出ます）</h2>
      <p class="mm-note">⠿ をつかんで上下に動かせます（↑↓ でも動かせます）。× で外します。「必須」の項目（社員の出勤可能日・アサイン表・スタッフ名簿・社員名簿・車・音響機材の空き）は外せません（並べ替えはできます）。</p>
      <ul class="mm-list" id="mmMine"></ul>
    </div>
    <div>
      <h2>追加できるメニュー</h2>
      <p class="mm-note">押すと、マイメニューのいちばん下に入ります。</p>
      <div id="mmPool"></div>
    </div>
  </div>

  <form method="POST" action="/my-menu" id="mmForm" class="mm-actions">
    @csrf
    <input type="hidden" name="keys" id="mmKeys" value="[]">
    <button type="submit" class="mm-btn">保存する</button>
    <button type="button" class="mm-btn sub" id="mmClear">空にする（いままでのメニューに戻す）</button>
    {{-- この並びを文字でコピー（2026-12-02）。本番で組んだ並びを、開発側が「はじめのセット」に写すときに使う。 --}}
    <button type="button" class="mm-btn sub" id="mmCopy">この並びをコピー</button>
  </form>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js"></script>
<script>
(function(){
  // ① 左のメニューから「選べる項目」を集める（マイメニューの写し・並べ替えへのリンクは除く）。
  var saved = @json($savedKeys);
  // 必ず入れる項目（外せない・正本＝App\Support\MyMenu::REQUIRED）。
  var required = @json(\App\Support\MyMenu::REQUIRED);
  var items = [], byKey = {};
  document.querySelectorAll('.sidebar nav a').forEach(function(a){
    if (a.hasAttribute('data-menu-clone') || a.classList.contains('my-menu-edit')) return;
    var key = a.getAttribute('data-menu-key') || a.getAttribute('href');
    if (!key || key === '#' || byKey[key]) return;
    var g = a.closest('.nav-group:not(.all-menu)');
    var icon = a.querySelector('.nav-icon');
    var it = {
      key: key,
      label: a.textContent.replace(/\s+/g, ' ').trim(),
      icon: icon ? icon.innerHTML : '',
      group: g ? g.getAttribute('data-group') : 'はじめ'
    };
    items.push(it); byKey[key] = it;
  });

  // 保存ずみのうち、いま見えている項目だけを並べる（権限が変わって見えなくなった項目は自然に消える）。
  var mine = saved.filter(function(k){ return byKey[k]; });
  var mineEl = document.getElementById('mmMine');
  var poolEl = document.getElementById('mmPool');

  function esc(s){ var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

  function render(){
    // 1つでも選んだら、必ず入れる項目を足す（見えている項目だけ・入っていなければ先頭へ）。
    if (mine.length) {
      required.slice().reverse().forEach(function(k){ if (byKey[k] && mine.indexOf(k) < 0) mine.unshift(k); });
    }
    // マイメニュー側
    if (!mine.length) {
      mineEl.innerHTML = '<li class="mm-empty">まだ何も入っていません。右から選んでください。</li>';
    } else {
      mineEl.innerHTML = mine.map(function(k, i){
        var it = byKey[k];
        return '<li data-key="' + esc(k) + '">'
          + '<span class="mm-handle" title="つかんで動かす">⠿</span>'
          + '<span class="mm-name">' + it.icon + esc(it.label) + '</span>'
          + '<button type="button" class="mm-mini" data-up="' + i + '" title="上へ">↑</button>'
          + '<button type="button" class="mm-mini" data-down="' + i + '" title="下へ">↓</button>'
          + (required.indexOf(k) >= 0
              ? '<span class="mm-must" title="みんなが迷わないよう、必ず出す項目です">必須</span>'
              : '<button type="button" class="mm-mini" data-del="' + i + '" title="外す">×</button>')
          + '</li>';
      }).join('');
    }
    // 追加できる側（グループごと。入っているものは押せない）
    var groups = [], gmap = {};
    items.forEach(function(it){
      if (!gmap[it.group]) { gmap[it.group] = []; groups.push(it.group); }
      gmap[it.group].push(it);
    });
    poolEl.innerHTML = groups.map(function(g){
      return '<div class="mm-group"><div class="mm-group-name">' + esc(g) + '</div>'
        + gmap[g].map(function(it){
            var on = mine.indexOf(it.key) >= 0;
            return '<button type="button" class="mm-add" data-add="' + esc(it.key) + '"' + (on ? ' disabled' : '') + '>'
              + (on ? '✓ ' : '＋ ') + it.icon + esc(it.label) + '</button>';
          }).join('')
        + '</div>';
    }).join('');
  }

  mineEl.addEventListener('click', function(e){
    var b = e.target.closest('button'); if (!b) return;
    var i;
    if (b.hasAttribute('data-up'))   { i = +b.getAttribute('data-up');   if (i > 0) mine.splice(i - 1, 0, mine.splice(i, 1)[0]); }
    if (b.hasAttribute('data-down')) { i = +b.getAttribute('data-down'); if (i < mine.length - 1) mine.splice(i + 1, 0, mine.splice(i, 1)[0]); }
    if (b.hasAttribute('data-del'))  { i = +b.getAttribute('data-del');  mine.splice(i, 1); }
    render();
  });
  poolEl.addEventListener('click', function(e){
    var b = e.target.closest('button[data-add]'); if (!b || b.disabled) return;
    mine.push(b.getAttribute('data-add'));
    render();
  });

  // セットから始める：左の一覧をセットの中身に入れ替える（見えない項目は自動で外れる）。保存はまだしない。
  var presets = @json(collect(\App\Support\MyMenu::PRESETS)->map(fn ($p) => $p['keys']));
  document.querySelectorAll('[data-preset]').forEach(function(b){
    b.addEventListener('click', function(){
      var code = b.getAttribute('data-preset');
      if (mine.length && !confirm('いまの並びを「' + b.textContent.trim() + '」に入れ替えますか？（保存するまでは決まりません）')) return;
      mine = code ? (presets[code] || []).filter(function(k){ return byKey[k]; }) : [];
      render();
    });
  });

  // ② ドラッグで並べ替え（SortableJS）。読み込めなかったときも ↑↓ で並べ替えられる。
  if (window.Sortable) {
    Sortable.create(mineEl, {
      handle: '.mm-handle', animation: 150, ghostClass: 'mm-ghost',
      onEnd: function(){
        mine = Array.prototype.map.call(mineEl.querySelectorAll('li[data-key]'), function(li){ return li.getAttribute('data-key'); });
        render();
      }
    });
  }

  // ③ 保存（並びをJSONにして送る）。
  document.getElementById('mmForm').addEventListener('submit', function(){
    document.getElementById('mmKeys').value = JSON.stringify(mine);
  });
  // この並びをコピー：いま左に並んでいる順（保存前でもOK）を文字にしてコピーする。
  // コピーできない環境では、文字を出して手でコピーしてもらう。
  document.getElementById('mmCopy').addEventListener('click', function(){
    var text = JSON.stringify(mine);
    var b = this;
    var done = function(){ b.textContent = '✓ コピーしました'; setTimeout(function(){ b.textContent = 'この並びをコピー'; }, 2000); };
    var manual = function(){ window.prompt('この文字をコピーしてください（Ctrl+C）', text); };
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, manual);
      } else {
        manual();
      }
    } catch (e) { manual(); }
  });

  document.getElementById('mmClear').addEventListener('click', function(){
    if (!confirm('マイメニューを空にして、いままでのメニューに戻しますか？')) return;
    mine = [];
    document.getElementById('mmKeys').value = '[]';
    document.getElementById('mmForm').submit();
  });

  render();
})();
</script>
@endpush
