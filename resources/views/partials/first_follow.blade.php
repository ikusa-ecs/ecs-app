{{-- 新人スタッフの初回フォロー所感（F-014）。マイページの通知設定の上に出す。
     2026-12-23 小沼さん：書く場所は /first-follow/{案件ID} の画面に移した。ここは「まだ書いていない案件」の一覧とリンクだけ。
     出るのは、自分が入っている（またはDの）案件で、新人スタッフが初めて確定で入った案件のうち、まだ書いていない人がいるもの（開催日が今日〜14日前）。
     正本＝App\Support\FirstFollow::pendingFor。 --}}
      @if (!empty($firstFollow))
      <div class="panel mp-wrap" id="firstFollow" style="margin-top:12px;">
        <div class="panel-head"><h2>🌱 新人スタッフの初回フォロー所感（まだ書いていない案件）</h2></div>
        <p class="sec-count">新人スタッフが初めて入った案件です。開いて当日の様子を書いてください（保存すると名簿に残り、アサイン担当に知らせます）。</p>
        @foreach ($firstFollow as $ff)
          <div class="set-row" style="display:block; font-size:13px;">
            <a href="/first-follow/{{ rawurlencode((string) $ff['project']->id) }}"><b>{{ optional($ff['project']->start_date)->format('n/j') }} {{ $ff['project']->project_name }}</b></a>
            <span class="muted">／ 新人：{{ collect($ff['rookies'])->map(fn ($s) => $s->name.'さん')->implode('・') }}（{{ $ff['written'] }}／{{ count($ff['rookies']) }}人 記入ずみ）</span>
          </div>
        @endforeach
      </div>
      @endif
