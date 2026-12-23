<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Person;
use App\Models\Project;
use App\Support\ChatworkMentions;
use App\Support\ChatworkRooms;
use App\Support\FirstFollow;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 新人スタッフの初回フォロー所感（F-014・2026-12-23 小沼さん「おすすめの形で作り直して」）。正本＝App\Support\FirstFollow。
 * ① 開催日の翌朝9時に D へお願い（1案件1回）→ ② /first-follow/{案件ID} で書く（社員以上）
 * → ③ スタッフ名簿の詳細に出る → ④ 設定画面で選んだアサイン担当へ知らせる。
 */
class FirstFollowFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatwork.token' => 'dummy', 'services.chatwork.room' => '111']);
        Http::fake(['api.chatwork.com/*' => Http::response(['message_id' => '1'], 200)]);
        Carbon::setTestNow(Carbon::parse('2027-01-21 09:00', 'Asia/Tokyo'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function messages(string $needle = '初回フォロー所感'): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), '/rooms/111/messages'))
            ->map(fn ($pair) => $pair[0]['body'])->filter(fn ($b) => str_contains($b, $needle))->values()->all();
    }

    private function assign(Project $p, Person $s, string $role = 'FC'): void
    {
        Assignment::create(['project_id' => $p->id, 'staff_id' => $s->id, 'role' => $role, 'status' => '確定', 'date' => $p->start_date]);
    }

    /** 昨日（1/20）が開催日・新人1人＋先輩1人・Dあり。 */
    private function scene(): array
    {
        $d = PersonFactory::new()->create(['name' => '田中D', 'chatwork_id' => '7001']);
        $p = ProjectFactory::new()->create(['start_date' => '2027-01-20', 'project_name' => '初回の案件', 'client' => '株式会社テスト', 'director_id' => $d->id]);
        $rookie = PersonFactory::new()->staff()->create(['name' => '新人さくら']);
        $vet = PersonFactory::new()->staff()->create(['name' => '先輩たろう']);
        $old = ProjectFactory::new()->create(['start_date' => '2026-12-01']);
        $this->assign($p, $rookie);
        $this->assign($p, $vet);
        $this->assign($old, $vet);

        return [$p, $d, $rookie, $vet];
    }

    public function test_開催日の翌朝にDへお願いが1回だけ届く(): void
    {
        [$p] = $this->scene();

        $this->assertSame(1, FirstFollow::sendRequests());
        $msgs = $this->messages();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('[To:7001]田中Dさん', $msgs[0]);
        $this->assertStringContainsString('新人の新人さくらさんが初めて入った案件です', $msgs[0]);
        $this->assertStringNotContainsString('先輩たろう', $msgs[0]);
        $this->assertStringContainsString('初回の案件', $msgs[0]);
        $this->assertStringContainsString('株式会社テスト様', $msgs[0]);
        $this->assertStringContainsString('/first-follow/'.$p->id, $msgs[0]);
        $this->assertStringNotContainsString('To なし', $msgs[0]);

        // 同じ朝にもう一度動いても送らない
        $this->assertSame(0, FirstFollow::sendRequests());
        $this->assertCount(1, $this->messages());
    }

    public function test_新人がいない・キャンセル・3日より前・今日の案件にはお願いしない(): void
    {
        $vet = PersonFactory::new()->staff()->create(['name' => '先輩じろう']);
        $old = ProjectFactory::new()->create(['start_date' => '2026-12-01']);
        $this->assign($old, $vet);
        // 先輩だけの昨日の案件
        $this->assign(ProjectFactory::new()->create(['start_date' => '2027-01-20']), $vet);
        // キャンセルの昨日の案件に新人
        $r1 = PersonFactory::new()->staff()->create();
        $this->assign(ProjectFactory::new()->create(['start_date' => '2027-01-20', 'is_cancelled' => true]), $r1);
        // 4日前の案件に新人（さかのぼるのは3日前まで）
        $r2 = PersonFactory::new()->staff()->create();
        $this->assign(ProjectFactory::new()->create(['start_date' => '2027-01-17']), $r2);
        // 今日の案件に新人（まだ終わっていない）
        $r3 = PersonFactory::new()->staff()->create();
        $this->assign(ProjectFactory::new()->create(['start_date' => '2027-01-21']), $r3);

        $this->assertSame(0, FirstFollow::sendRequests());
        $this->assertCount(0, $this->messages());
    }

    public function test_送れなかった日の分も3日前までなら翌日以降に拾う(): void
    {
        $p = ProjectFactory::new()->create(['start_date' => '2027-01-18', 'project_name' => '3日前の案件']);
        $this->assign($p, PersonFactory::new()->staff()->create(['name' => '新人もも']));

        $this->assertSame(1, FirstFollow::sendRequests());
        $this->assertSame(0, FirstFollow::sendRequests());
        $this->assertCount(1, $this->messages());
    }

    public function test_Dがいなくても_To_なしで送る(): void
    {
        $p = ProjectFactory::new()->create(['start_date' => '2027-01-20', 'project_name' => 'D未定の案件', 'director_id' => null]);
        $this->assign($p, PersonFactory::new()->staff()->create(['name' => '新人うめ']));

        $this->assertSame(1, FirstFollow::sendRequests());
        $msgs = $this->messages();
        $this->assertCount(1, $msgs);
        $this->assertStringNotContainsString('[To:', $msgs[0]);
        $this->assertStringContainsString('To なしで送っています', $msgs[0]);
    }

    public function test_入力画面で書くと保存され_選んだアサイン担当に届き_名簿に出る(): void
    {
        [$p, $d, $rookie, $vet] = $this->scene();
        $writer = PersonFactory::new()->create(['name' => '書く社員', 'chatwork_id' => '7100']);
        $tanto = PersonFactory::new()->create(['name' => 'アサイン担当', 'chatwork_id' => '7200']);
        ChatworkMentions::save(ChatworkRooms::FIRST_FOLLOW, [$tanto->id]);

        $page = $this->actingAsPerson($writer)->get('/first-follow/'.$p->id);
        $page->assertOk()->assertSee('新人さくらさん')->assertDontSee('先輩たろうさん')->assertSee('初回の案件');

        $this->actingAsPerson($writer)->post('/first-follow/'.$p->id, ['notes' => [
            $rookie->id => '声が明るくてよかった',
            $vet->id => '新人ではないので保存されない',
        ]])->assertRedirect('/first-follow/'.$p->id)->assertSessionHas('ff_status');

        $this->assertDatabaseHas('first_follow_notes', ['project_id' => $p->id, 'staff_id' => $rookie->id, 'note' => '声が明るくてよかった', 'written_by' => $writer->id]);
        $this->assertSame(1, DB::table('first_follow_notes')->count());
        $msgs = $this->messages('所感が届きました');
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('[To:7200]アサイン担当さん', $msgs[0]);
        $this->assertStringNotContainsString('7001', $msgs[0]);
        $this->assertStringContainsString('■ 新人さくらさん', $msgs[0]);
        $this->assertStringContainsString('声が明るくてよかった', $msgs[0]);
        $this->assertStringContainsString('書いた人：書く社員', $msgs[0]);

        // 同じ文でもう一度押しても送らない・書き直しは上書き
        $this->actingAsPerson($writer)->post('/first-follow/'.$p->id, ['notes' => [$rookie->id => '声が明るくてよかった']]);
        $this->assertCount(1, $this->messages('所感が届きました'));
        $this->actingAsPerson($d)->post('/first-follow/'.$p->id, ['notes' => [$rookie->id => '片付けも早かった']]);
        $this->assertSame(1, DB::table('first_follow_notes')->count());
        $this->assertDatabaseHas('first_follow_notes', ['staff_id' => $rookie->id, 'note' => '片付けも早かった', 'written_by' => $d->id]);
        $this->assertStringContainsString('（書き直し）', $this->messages('所感が届きました')[1]);

        // スタッフ名簿（/staff・社員以上）の詳細に出る
        // （名簿のデータは @json で埋めるので日本語が \uXXXX になる＝画面の文字ではなく渡したデータで見る）
        $this->actingAsPerson($writer)->get('/staff')->assertOk()
            ->assertViewHas('people', function ($people) use ($rookie, $d) {
                $row = collect($people)->firstWhere('id', $rookie->id);
                $ff = $row['firstFollow'][0] ?? [];

                return ($ff['note'] ?? '') === '片付けも早かった' && ($ff['project'] ?? '') === '初回の案件'
                    && ($ff['writer'] ?? '') === $d->name && ($ff['date'] ?? '') === '2027/1/20';
            })
            ->assertSee('function firstFollowHtml', false);
    }

    public function test_アサイン担当を選んでいなければ_To_なしで送る(): void
    {
        [$p, , $rookie] = $this->scene();
        $writer = PersonFactory::new()->create();
        $this->actingAsPerson($writer)->post('/first-follow/'.$p->id, ['notes' => [$rookie->id => 'メモ']]);
        $msgs = $this->messages('所感が届きました');
        $this->assertCount(1, $msgs);
        $this->assertStringNotContainsString('[To:', $msgs[0]);
    }

    public function test_スタッフは入力画面を開けない・保存できない(): void
    {
        [$p, , $rookie] = $this->scene();
        $staff = PersonFactory::new()->staff()->create();
        $this->actingAsPerson($staff)->get('/first-follow/'.$p->id)->assertRedirect('/staff-portal');
        $this->actingAsPerson($staff)->post('/first-follow/'.$p->id, ['notes' => [$rookie->id => 'x']])->assertRedirect('/staff-portal');
        $this->assertSame(0, DB::table('first_follow_notes')->count());
        $this->actingAsPerson($staff)->get('/staff')->assertRedirect('/staff-portal');
    }

    public function test_マイページにはまだ書いていない案件のリンクだけ出る(): void
    {
        [$p, $d, $rookie] = $this->scene();
        $this->actingAsPerson($d)->get('/mypage')->assertOk()
            ->assertSee('まだ書いていない案件')->assertSee('/first-follow/'.$p->id, false)->assertSee('新人さくらさん');

        $this->actingAsPerson($d)->post('/first-follow/'.$p->id, ['notes' => [$rookie->id => '書いた']]);
        $this->actingAsPerson($d)->get('/mypage')->assertOk()->assertDontSee('まだ書いていない案件');
    }
}
