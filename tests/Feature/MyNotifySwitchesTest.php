<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Support\EntryDeadlineNotice;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * マイページの通知設定スイッチ3つ → ECS連絡の部屋（2026-12-22 小沼さん）。
 * 正本＝App\Support\MyNotify / AssignConfirmNotice / EntryDeadlineNotice / FirstFollow。
 */
class MyNotifySwitchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function messages(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/rooms/111/messages'))
            ->map(fn ($pair) => $pair[0]['body'])->values()->all();
    }

    private function employee(string $name, string $cw, array $notify): Person
    {
        return PersonFactory::new()->create([
            'role' => 'employee', 'name' => $name, 'chatwork_id' => $cw,
            'notify_settings' => $notify + ['follow' => false, 'assign' => false, 'deadline' => false],
        ]);
    }

    // ── ① アサイン確定 ──────────────────────────────

    public function test_確定になったらスイッチがオンのDにだけ届く(): void
    {
        $on = $this->employee('松永佳子', '9001', ['assign' => true]);
        $off = $this->employee('切太郎', '9002', ['assign' => false]);
        $p = ProjectFactory::new()->create([
            'start_date' => Carbon::today()->addDays(10)->format('Y-m-d'),
            'director_id' => $on->id, 'status' => '調整中', 'project_name' => '確定テスト案件', 'client' => '株式会社テスト',
        ]);
        // D決め（assignments）で D が2人。オフの人には To を付けない。
        Assignment::create(['project_id' => $p->id, 'staff_id' => $on->id, 'role' => 'D', 'status' => '確定', 'date' => $p->start_date]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $off->id, 'role' => 'D', 'status' => '確定', 'date' => $p->start_date]);
        $p->refresh();

        $p->update(['status' => '確定']);
        $msgs = $this->messages();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('[To:9001]松永佳子さん', $msgs[0]);
        $this->assertStringNotContainsString('9002', $msgs[0]);
        $this->assertStringContainsString('アサインが確定しました', $msgs[0]);
        $this->assertStringContainsString('確定テスト案件', $msgs[0]);
        $this->assertStringContainsString('株式会社テスト様', $msgs[0]);
        $this->assertStringContainsString('/project-form?project='.$p->id, $msgs[0]);

        // 確定のまま別の欄を直しても送らない
        $p->update(['project_name' => '名前だけ']);
        $this->assertCount(1, $this->messages());
    }

    public function test_確定でもDがだれもオンでなければ送らない_過去やキャンセルも送らない(): void
    {
        $off = $this->employee('切次郎', '9003', ['assign' => false]);
        $on = $this->employee('入花子', '9004', ['assign' => true]);
        ProjectFactory::new()->create(['start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'director_id' => $off->id, 'status' => '調整中'])
            ->update(['status' => '確定']);
        ProjectFactory::new()->create(['start_date' => Carbon::yesterday()->format('Y-m-d'), 'director_id' => $on->id, 'status' => '調整中'])
            ->update(['status' => '確定']);
        ProjectFactory::new()->create(['start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'director_id' => $on->id, 'status' => '調整中', 'is_cancelled' => true])
            ->update(['status' => '確定']);
        // 最初から確定で作った案件（取込など）も送らない
        ProjectFactory::new()->create(['start_date' => Carbon::today()->addDays(5)->format('Y-m-d'), 'director_id' => $on->id, 'status' => '確定']);
        $this->assertCount(0, $this->messages());
    }

    // ── ② 締切の当日の朝 ──────────────────────────────

    public function test_締切当日で人が足りない追加案件をDに知らせる_同じ日は1回だけ(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-20 09:00', 'Asia/Tokyo'));   // 水曜
        $d = $this->employee('締切D子', '9101', ['deadline' => true]);
        $other = $this->employee('締切オフ', '9102', ['deadline' => false]);
        $base = ['category' => '追加案件', 'is_recruiting' => true, 'staff_published' => true, 'status' => '調整中',
            'start_date' => '2027-02-01', 'required_count' => 3];
        // 公開日 1/17 ＋3日＝1/20（今日）・0/3名 → 知らせる
        $due = ProjectFactory::new()->create(array_merge($base, ['director_id' => $d->id, 'project_name' => '足りない追加', 'extra_published_at' => '2027-01-17']));
        // 今日が締切だが人が足りている → 知らせない
        $full = ProjectFactory::new()->create(array_merge($base, ['director_id' => $d->id, 'project_name' => '足りてる追加', 'extra_published_at' => '2027-01-17', 'required_count' => 1]));
        $staff = PersonFactory::new()->create(['role' => 'staff']);
        Assignment::create(['project_id' => $full->id, 'staff_id' => $staff->id, 'role' => 'FC', 'status' => '確定', 'date' => '2027-02-01']);
        // 締切が明日 → 知らせない
        ProjectFactory::new()->create(array_merge($base, ['director_id' => $d->id, 'project_name' => '明日締切', 'extra_published_at' => '2027-01-18']));
        // Dがオフ → 知らせない
        ProjectFactory::new()->create(array_merge($base, ['director_id' => $other->id, 'project_name' => 'オフのD', 'extra_published_at' => '2027-01-17']));

        $this->assertSame(1, EntryDeadlineNotice::run());
        $msgs = $this->messages();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('[To:9101]締切D子さん', $msgs[0]);
        $this->assertStringNotContainsString('9102', $msgs[0]);
        $this->assertStringContainsString('足りない追加', $msgs[0]);
        $this->assertStringContainsString('人数：0／3名（あと3名）', $msgs[0]);
        $this->assertStringNotContainsString('足りてる追加', $msgs[0]);
        $this->assertStringNotContainsString('明日締切', $msgs[0]);
        $this->assertStringNotContainsString('オフのD', $msgs[0]);
        $this->assertStringContainsString('/project-form?project='.$due->id, $msgs[0]);

        // 同じ日にもう一度動いても送らない
        $this->assertSame(0, EntryDeadlineNotice::run());
        $this->assertCount(1, $this->messages());
    }

    public function test_締切が土曜なら月曜の朝に知らせる(): void
    {
        $d = $this->employee('月曜D', '9103', ['deadline' => true]);
        ProjectFactory::new()->create(['category' => '追加案件', 'is_recruiting' => true, 'staff_published' => true, 'status' => '調整中',
            'start_date' => '2027-02-10', 'required_count' => 2, 'director_id' => $d->id, 'extra_published_at' => '2027-01-20']);   // ＋3＝1/23（土）→ 1/25（月）
        Carbon::setTestNow(Carbon::parse('2027-01-23 09:00', 'Asia/Tokyo'));
        $this->assertSame(0, EntryDeadlineNotice::run());
        Carbon::setTestNow(Carbon::parse('2027-01-25 09:00', 'Asia/Tokyo'));
        $this->assertSame(1, EntryDeadlineNotice::run());
        $this->assertCount(1, $this->messages());
    }

    // ── ③ 新人の初回フォロー所感 ──────────────────────────────

    public function test_新人スタッフの初回の案件で所感を書くとオンの人みんなに届く(): void
    {
        $me = $this->employee('書く社員', '9201', ['follow' => false]);
        $sub1 = $this->employee('受け一郎', '9202', ['follow' => true]);
        $sub2 = $this->employee('受け二郎', '9203', ['follow' => true]);
        $today = Carbon::today()->format('Y-m-d');
        $p = ProjectFactory::new()->create(['start_date' => $today, 'project_name' => '初回の案件']);
        $rookie = PersonFactory::new()->create(['role' => 'staff', 'name' => '新人さくら']);
        $veteran = PersonFactory::new()->create(['role' => 'staff', 'name' => '先輩たろう']);
        $old = ProjectFactory::new()->create(['start_date' => Carbon::today()->subMonth()->format('Y-m-d')]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $me->id, 'role' => 'D', 'status' => '確定', 'date' => $today]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $rookie->id, 'role' => 'FC', 'status' => '確定', 'date' => $today]);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $veteran->id, 'role' => 'FC', 'status' => '確定', 'date' => $today]);
        Assignment::create(['project_id' => $old->id, 'staff_id' => $veteran->id, 'role' => 'FC', 'status' => '確定', 'date' => $old->start_date]);

        $page = $this->actingAsPerson($me)->get('/mypage');
        $page->assertOk();
        $page->assertSee('新人スタッフの初回フォロー所感');
        $page->assertSee('新人さくらさん');
        $page->assertDontSee('先輩たろうさん');

        $this->actingAsPerson($me)->post('/mypage/first-follow', [
            'project_id' => $p->id, 'staff_id' => $rookie->id, 'note' => '声が明るくてよかった',
        ])->assertRedirect('/mypage#firstFollow');

        $this->assertDatabaseHas('first_follow_notes', ['project_id' => $p->id, 'staff_id' => $rookie->id, 'note' => '声が明るくてよかった', 'written_by' => $me->id]);
        $msgs = $this->messages();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('[To:9202]受け一郎さん', $msgs[0]);
        $this->assertStringContainsString('[To:9203]受け二郎さん', $msgs[0]);
        $this->assertStringNotContainsString('9201', $msgs[0]);
        $this->assertStringContainsString('新人さくらさん', $msgs[0]);
        $this->assertStringContainsString('声が明るくてよかった', $msgs[0]);
        $this->assertStringContainsString('書いた人：書く社員', $msgs[0]);

        // 初回でない人・入っていない案件には書けない
        $this->actingAsPerson($me)->post('/mypage/first-follow', [
            'project_id' => $p->id, 'staff_id' => $veteran->id, 'note' => 'x',
        ])->assertRedirect('/mypage#firstFollow');
        $this->assertSame(1, DB::table('first_follow_notes')->count());
        // ⚠ 断った保存はエラーの見張り（ErrorWatch）が別に知らせることがあるので、所感の知らせだけ数える。
        $this->assertCount(1, array_filter($this->messages(), fn ($b) => str_contains($b, '初回フォロー所感')));
    }

    public function test_所感はオンの人がいなければ保存だけ(): void
    {
        $me = $this->employee('書く三郎', '9301', []);
        $today = Carbon::today()->format('Y-m-d');
        $p = ProjectFactory::new()->create(['start_date' => $today, 'director_id' => $me->id]);
        $rookie = PersonFactory::new()->create(['role' => 'staff']);
        Assignment::create(['project_id' => $p->id, 'staff_id' => $rookie->id, 'role' => 'FC', 'status' => '確定', 'date' => $today]);

        $this->actingAsPerson($me)->post('/mypage/first-follow', ['project_id' => $p->id, 'staff_id' => $rookie->id, 'note' => 'メモ'])
            ->assertSessionHas('ff_status');
        $this->assertSame(1, DB::table('first_follow_notes')->count());
        $this->assertCount(0, $this->messages());
    }
}
