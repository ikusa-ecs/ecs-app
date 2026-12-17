{{-- 編集履歴（案件の情報／アサイン／人の情報）の共通の見た目。2026-12-17 project_history から切り出し。 --}}
@push('head')
@verbatim
<style>
  .ph-intro { font-size: 13px; color: var(--muted); line-height: 1.8; margin-bottom: 14px; }
  .ph-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
  .ph-bar label { font-size: 12.5px; color: var(--muted); font-weight: 600; }
  .ph-bar select {
    padding: 8px 11px; border: 1px solid var(--line); border-radius: 8px;
    font-size: 13.5px; font-family: inherit; background: #fff; max-width: 320px;
  }
  .ph-count { font-size: 12.5px; color: var(--muted); margin-left: auto; }
  /* 案件名の横に「10月26日(月)・企業名」（2026-10-13）。案件名より控えめに。 */
  .ph-info { font-size: 12px; color: var(--muted); }
  .sec-title + .ph-info { margin: -6px 0 12px; }
  /* どこから変えたか（2026-10-13）。 */
  .ph-src { font-size: 11.5px; color: var(--ink); background: var(--surface-2, #f3f4f6); border: 1px solid var(--line); border-radius: 999px; padding: 1px 8px; }
  /* 黒ベース（2026-09-09）。白いプルダウンのままだと黒地で浮く。 */
  html[data-theme="dark"] .ph-bar select { background: var(--surface-2); color: var(--ink); border-color: var(--field-line); }
  .ph-pager { display: flex; gap: 10px; align-items: center; margin-top: 16px; font-size: 13px; }
  .ph-pager .spacer { flex: 1; }
  /* スマホでは絞り込みを縦に積む（横並びだと1行に収まらず押しにくいため） */
  @media (max-width: 720px) {
    .ph-bar { flex-direction: column; align-items: stretch; }
    .ph-bar select { max-width: none; }
    .ph-count { margin-left: 0; }
  }
  /* ページの切替（案件の情報／アサイン・2026-11-25）。 */
  .ph-tabs { display: flex; gap: 8px; margin: 0 0 16px; border-bottom: 2px solid var(--line, #e6dccf); }
  .ph-tab {
    text-decoration: none; font-size: 14px; font-weight: 700; color: var(--muted, #8a7a6b);
    padding: 8px 16px; border-bottom: 3px solid transparent; margin-bottom: -2px;
  }
  .ph-tab:hover { color: var(--ink, #2c2018); }
  .ph-tab.active { color: var(--brand-ink, #8a5a33); border-bottom-color: var(--brand, #b5673a); }
  .ph-tab .n { font-size: 12px; font-weight: 600; margin-left: 4px; }
</style>
@endverbatim
@endpush
