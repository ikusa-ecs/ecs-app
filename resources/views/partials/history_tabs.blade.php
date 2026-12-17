{{-- 編集履歴のタブ：案件の情報／アサイン／人の情報（2026-11-25・人の情報は 2026-12-17 小沼さん）。
     $tab＝いまのタブ（project / assign / person）。$counts＝件数（あるタブだけ出す）。
     案件の2つの間は、選んでいる案件・人・期間・拠点を持ち越す。人の情報との行き来は拠点だけ持ち越す（絞り込みの中身が違うため）。 --}}
@php($__office = request()->filled('office') ? ['office' => request()->query('office')] : [])
<div class="ph-tabs">
  <a class="ph-tab {{ $tab === 'project' ? 'active' : '' }}"
     href="{{ $tab === 'person' ? url('/project-history').'?'.http_build_query($__office) : request()->fullUrlWithQuery(['kind' => null, 'page' => null]) }}">案件の情報@isset($counts['project'])<span class="n">{{ number_format($counts['project']) }}</span>@endisset</a>
  <a class="ph-tab {{ $tab === 'assign' ? 'active' : '' }}"
     href="{{ $tab === 'person' ? url('/project-history').'?'.http_build_query(['kind' => 'assign'] + $__office) : request()->fullUrlWithQuery(['kind' => 'assign', 'page' => null]) }}">アサイン@isset($counts['assign'])<span class="n">{{ number_format($counts['assign']) }}</span>@endisset</a>
  <a class="ph-tab {{ $tab === 'person' ? 'active' : '' }}"
     href="{{ url('/person-history').($__office ? '?'.http_build_query($__office) : '') }}">人の情報@isset($counts['person'])<span class="n">{{ number_format($counts['person']) }}</span>@endisset</a>
</div>
