{{--
  アサイン表のブロックの「まだ人が決まっていない行」（2026-09-28 baba要望）。

  使い方：@include('partials.sheet_slot_row', ['c' => $c, 'no' => 3, 's' => $slot|null])
    ・$s が null ＝まだ何も書いていない空き行。書いた時点で枠（project_slots）ができる。
    ・$s があれば ＝すでに書いてある枠（ポジション／担当／巡回／備考／イベプラの印）。

  ⚠ 見るだけのときは、書いてある内容だけを出す（空き行は罫線だけ）。
    編集モード（カードに .editing）のときに入力欄が出る＝他の行と同じ考え方。
  ⚠ 名前の欄から社員もスタッフも入れられる（2026-12-10 小沼さん。それまでは社員だけ）。
    候補はそのカードの希望者（エントリー or その日〇）が上・ほかの人も下に出る（ecsSheetFillPick）。
    D枠だけは今までどおり社員（イベプラが上）。
  ⚠ 人を入れる保存先は assignments（/entries/assign）＝誰がアサインされているかの正本は1つ。
--}}
@php
  $slotId = $s['id'] ?? '';
  $sRole = $s['role'] ?? '';
  $sNote = $s['note'] ?? '';
  $sPatrol = $s['patrol'] ?? null;
  $sRemark = $s['remark'] ?? '';
  $sMark = $s['placeholder'] ?? '';
  $blank = ($sRole === '' && $sNote === '' && $sPatrol === null && $sRemark === '' && $sMark === '');
  // 運営人数が入っている案件で、その人数までの行に名前が無い＝まだ埋まっていない（2026-09-28 baba要望）。
  // 名前の欄を黄色くして気づけるようにする。⚠ 「6〜8」のように幅があるときは多いほう（need_i）まで。
  // ⚠ よその拠点が巻き取って、こちらから人を出さない案件（noStaffing）は黄色くしない（2026-12-03 小沼さん）。
  //   運営人数が仮（countTentative）のときも黄色くしない（2026-12-03 小沼さん「あたかも正になってるのやめて」）。
  $needEmpty = empty($c['noStaffing']) && empty($c['countTentative']) &&($c['need_i'] ?? 0) > 0 && $no <= ($c['need_i'] ?? 0);
  // 必要ポジションの自動の空き枠（2026-11-11・AssignSlots::autoSlots）。保存しない枠なので、名前だけ入れられる
  // （名前を入れると、この役割で入る）。役割・担当・備考を書きたいときは、ふつうの空き行を使う。
  $auto = !empty($s['auto']);
  if ($auto) { $blank = false; }
  // D枠（2026-11-30 小沼さん「日別ボードみたいにD枠があって選べるように」）。
  //   自動の「D未定」（AssignSlots::directorAutoSlot）と、手で作ったDの枠（イベプラ待ちなど）の両方。
  //   ✎編集 を押さなくても、ここで名前を選べる（Dで入る）。イベプラ待ちにするボタンは「D未定」のときだけ。
  $dAuto = !empty($s['dAuto']);
  $isD = ($sRole === 'D');
@endphp
<div class="mrow mblk slot {{ $auto ? 'auto-slot' : '' }} {{ $isD ? 'd-slot' : '' }} {{ $blank ? 'vacant' : '' }} {{ $needEmpty ? 'need-empty' : '' }}"
     data-project="{{ $c['id'] }}" data-slot="{{ $slotId }}"
     @if ($dAuto) data-role="D" title="ディレクター（D）がまだ決まっていません。名前を選ぶとDで入ります（仮）。「イベプラ」を押すと、イベプラで決める枠にします"
     @elseif ($isD) data-role="D" title="Dの枠です。名前を選ぶとDで入ります（仮）"
     @elseif ($auto) data-role="{{ $sRole }}" title="このコンテンツ・規模で必要な{{ $sRole }}の空き（マスタの必要人数から自動）。名前を入れると{{ $sRole }}で入ります" @endif>
  <span class="c-no">{{ $no }}</span>
  <span class="c-nm">
    @if ($sMark !== '')<span class="slot-mark">{{ $sMark }}</span>@endif
    @if ($dAuto)<span class="d-undecided">D未定</span>@elseif ($auto)<span class="auto-mark">空き</span>@endif
    {{-- 書いてある枠（イベプラ・ポジション・備考など）を枠ごと消す（2026-11-11 小沼さん）。✎編集 のときだけ出る。 --}}
    @if ($slotId !== '')<button type="button" class="m-edit m-slotdel" title="この枠を消す（イベプラの印・ポジション・担当・備考ごと）" onclick="ecsSheetDeleteSlot(this)">✕ 枠を消す</button>@endif
    {{-- 社員をここから入れる。選ぶと assignments に「仮」で入り、この行は人の行に変わる。 --}}
    {{-- 名前を少し打つと候補が出る（2026-11-11 小沼さん）。候補は画面に1つの #sheetEmpList（全社員を空き行ごとに書かない＝軽さはそのまま）。 --}}
    @if ($isD)
      {{-- Dの候補はイベプラが上（#sheetDirList）。 --}}
      <span class="d-pick">
        <input class="m-addname d-addname" type="text" list="sheetDirList" placeholder="Dを選ぶ（名前を打つ）" autocomplete="off" title="Dを入れます（仮で入ります）。名前を少し打つと候補が出ます（イベプラが上）" onchange="ecsSheetAddMember(this)">
        @if ($dAuto)<button type="button" class="dslot-btn" onclick="ecsSheetAddDirectorSlot(this)" title="人はまだ決めず、「イベプラで決める」枠にします（D決めの画面にも目印が出ます）">イベプラ</button>@endif
      </span>
    @else
    {{-- 「派遣」の印（2026-12-10 小沼さん）＝この枠は派遣で埋める、の目印。会社・人数はまだ決めない。
         頼むときは今までどおり日別ボード・派遣一覧から（そこで頼んだ分が「派遣○名」の行になる）。 --}}
    <input class="m-edit m-addname" type="text" list="sheetPickList" placeholder="＋名前を打つ" autocomplete="off" title="社員・スタッフを入れます（仮で入ります）。名前を少し打つと候補が出ます（この案件の希望者が上）" onfocus="ecsSheetFillPick(this)" onchange="ecsSheetAddMember(this)">
    {{-- 印は名前の下に小さく（2026-12-10 小沼さん「そんなに主張されたらじゃま」）。 --}}
    <select class="m-edit m-mark" title="この枠の印（選ぶと保存）" onchange="ecsSheetSaveSlot(this,'placeholder',this.value)">
      <option value="">派遣の印</option>
      <option value="{{ \App\Support\AssignSlots::DISPATCH }}" {{ $sMark === \App\Support\AssignSlots::DISPATCH ? 'selected' : '' }}>{{ \App\Support\AssignSlots::DISPATCH }}</option>
    </select>
    @endif
  </span>
  <span class="c-p">
    @if ($sRole !== '')<span class="pos-badge slot-pos">{{ $sRole }}</span>@endif
    @unless ($auto)
    <select class="m-edit m-role" title="ポジション（選ぶと保存）" onchange="ecsSheetSaveSlot(this,'role',this.value)">
      <option value="">—</option>
      @foreach ($roleOptions as $code => $label)
        <option value="{{ $code }}" {{ $sRole === $code ? 'selected' : '' }}>{{ $code }}</option>
      @endforeach
    </select>
    @endunless
  </span>
  <span class="c-jn">
    @if ($sNote !== '' || $sPatrol !== null)<span class="m-tag">{{ $sNote }}@if ($sPatrol !== null) {{ $sNote !== '' ? ' ' : '' }}巡{{ $sPatrol }}@endif</span>@endif
    @unless ($auto)<input class="m-edit m-note" list="sheetNoteOpts" placeholder="担当" value="{{ $sNote }}" title="担当メモ（軍師/サポ等・入力で保存）" onchange="ecsSheetSaveSlot(this,'note',this.value)">
    <input class="m-edit m-patrol" type="number" min="0" placeholder="巡" value="{{ $sPatrol ?? '' }}" title="巡回数（入力で保存）" onchange="ecsSheetSaveSlot(this,'patrol',this.value)">@endunless
  </span>
  <span class="c-rm">
    @if ($sRemark !== '')<span class="m-remark-tag">{{ $sRemark }}</span>@endif
    {{-- 自動の空き枠（「FC 空き」「D未定」）にも書ける（2026-12-03 小沼さん「名前は決まってないけど先に備考に入れたい」）。
         書くと、その役割の枠として残る（日別ボードにも出る）。人を入れると、備考はその人に引き継がれて枠は消える。 --}}
    <input class="m-edit m-remark" type="text" placeholder="{{ $auto ? '声かけ中など' : 'IKUSAマスト等' }}" value="{{ $sRemark }}" title="この枠への備考（例：○○さんに声かけ中／当日MCをお願いする予定／IKUSAマスト）。入力すると保存されます" onchange="ecsSheetSaveSlot(this,'remark',this.value)">
  </span>
</div>
