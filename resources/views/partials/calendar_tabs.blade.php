{{-- 「カレンダー未登録の案件」と「カレンダー登録済みの案件」の切替（2026-12-01 小沼さん）。左メニューは増やさない。
     使う側で $cuTab（unregistered / registered）と $officeParam（いまの ?office=）を渡す。拠点の指定は持ち回る。 --}}
@php($cuQs = ($officeParam ?? '') !== '' ? '?office='.urlencode($officeParam) : '')
<style>
  .cu-tabs { display: flex; gap: 6px; margin: 0 0 14px; border-bottom: 1px solid var(--line); }
  .cu-tabs a { padding: 7px 16px; font-size: 13px; font-weight: 700; text-decoration: none; color: var(--muted);
    border: 1px solid transparent; border-bottom: none; border-radius: 8px 8px 0 0; }
  .cu-tabs a.on { color: var(--ink); background: var(--panel, #fff); border-color: var(--line); margin-bottom: -1px; }
</style>
<div class="cu-tabs">
  <a href="/calendar-unregistered{{ $cuQs }}" class="{{ ($cuTab ?? '') === 'unregistered' ? 'on' : '' }}">📅 未登録</a>
  <a href="/calendar-registered{{ $cuQs }}" class="{{ ($cuTab ?? '') === 'registered' ? 'on' : '' }}">✅ 登録済み</a>
</div>
