{{-- SFの商談の「✏ 編集」で直した欄の一覧（SFの値 → 直した値）と「直しを取り消す」（2026-12-04 小沼さん）。
     受信箱（sf_inbox）とマイページ（partials/sf_my_inbox）のカードの中で include する。直しが無ければ何も出さない。
     値の作り方の正本＝App\Support\SfInboxDraft::previewFor（edit_diffs）。
     渡すもの：$p（下見）・$item・$clearUrl（取り消しの送り先）・$hidden（一緒に送る隠し値。無くてよい）。 --}}
@if (! empty($p['has_edits']))
  <div class="sfx-diff">
    <div class="sfx-diff-title">✏ 直した内容（登録するとこの内容で案件ができます）</div>
    @if (! empty($p['edit_diffs']))
      <table class="sfx-diff-tbl">
        @foreach ($p['edit_diffs'] as $d)
          <tr><th>{{ $d['label'] }}</th><td class="sfx-diff-from">{{ $d['from'] }}</td><td class="sfx-diff-arrow">→</td><td class="sfx-diff-to">{{ $d['to'] }}</td></tr>
        @endforeach
      </table>
    @else
      <div class="sfx-dim">（保存はしてありますが、Salesforceの値から変わった欄はありません）</div>
    @endif
    @if ($item->status === 'waiting')
      <form method="POST" action="{{ $clearUrl }}" data-sfx-keep-scroll style="margin:6px 0 0;">
        @csrf
        @foreach (($hidden ?? []) as $hk => $hv)<input type="hidden" name="{{ $hk }}" value="{{ $hv }}">@endforeach
        <button class="btn sm" type="submit" onclick="return confirm('直した内容を捨てて、Salesforceの値に戻します。よろしいですか？');">直しを取り消す（Salesforceの値に戻す）</button>
      </form>
    @endif
  </div>
@endif
