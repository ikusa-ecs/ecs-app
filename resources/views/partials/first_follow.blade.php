{{-- 新人スタッフの初回フォロー所感（F-014・2026-12-22 小沼さん「所感の入力から作る」）。マイページの通知設定の上に出す。
     出るのは、自分が入っている（またはDの）案件で、新人スタッフが初めて確定で入った案件だけ（開催日が今日〜14日前）。
     「共有する」で保存し、ECS連絡のチャットワーク部屋へ知らせる（通知設定をオンにした人に To）。正本＝App\Support\FirstFollow。
     ⚠ 普通のフォーム（JSなし）。ほかのフォームの中に入れない（入れ子にすると送られない）。 --}}
      @if (!empty($firstFollow) || session('ff_status') || $errors->firstFollow->any())
      <div class="panel mp-wrap" id="firstFollow" style="margin-top:12px;">
        <div class="panel-head"><h2>🌱 新人スタッフの初回フォロー所感</h2></div>
        <p class="sec-count">新人スタッフが初めて入った案件です。当日の様子（よかったこと・気になったこと）を書いて「共有する」を押すと、ECS連絡のチャットワーク部屋に送ります。</p>
        @if (session('ff_status'))
          <p style="margin:6px 0; color:#166534; font-size:13px;">{{ session('ff_status') }}</p>
        @endif
        @if ($errors->firstFollow->any())
          <p style="margin:6px 0; color:#b91c1c; font-size:13px;">{{ $errors->firstFollow->first() }}</p>
        @endif
        @foreach ($firstFollow as $ff)
          <form method="POST" action="/mypage/first-follow" class="set-row" style="display:block;">
            @csrf
            <input type="hidden" name="project_id" value="{{ $ff['project']->id }}">
            <input type="hidden" name="staff_id" value="{{ $ff['staff']->id }}">
            <div style="font-size:13px; margin-bottom:6px;">
              <b>{{ $ff['staff']->name }}さん</b>
              <span class="muted">／ {{ optional($ff['project']->start_date)->format('n/j') }} {{ $ff['project']->project_name }}</span>
              @if ($ff['note'])
                <span class="muted" style="font-size:11.5px;">（共有ずみ {{ \Illuminate\Support\Carbon::parse($ff['note']->shared_at)->format('n/j H:i') }}）</span>
              @endif
            </div>
            <textarea name="note" rows="3" maxlength="2000" style="width:100%; max-width:640px; box-sizing:border-box;" placeholder="例）受付の声かけが明るくてよかった。道具の片付けの順番はもう一度伝えたい。">{{ $ff['note']->note ?? '' }}</textarea>
            <div style="margin-top:6px;">
              <button type="submit" class="btn primary sm">{{ $ff['note'] ? '書き直して共有する' : '共有する' }}</button>
            </div>
          </form>
        @endforeach
      </div>
      @endif

