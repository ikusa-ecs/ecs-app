<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Models\ProjectHistory;
use App\Models\SfInboxItem;
use App\Support\GoogleCalendarSync;
use App\Support\ProjectContentName;
use App\Support\ProjectDriveFolder;
use App\Support\SfInboxSample;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 案件のドライブのフォルダを作る（2026-12-04 小沼さん・もとはGAS）。正本＝App\Support\ProjectDriveFolder。
 *   ・フォルダ名＝{yymmdd}_{サービス}_{企業名}様_{営業担当}／ひな形＝…様_{項目名}（運営シートだけ後ろに営業担当）
 *   ・ひな形がフォルダのURLなら飛ばす／表に無いコンテンツは作らない／もうあれば作らない
 *   ・ドライブを許可していない連携の人には出さない／フォルダが作れなくても案件の登録は残る
 */
class ProjectDriveFolderTest extends TestCase
{
    use RefreshDatabase;

    private const PARENT = 'https://drive.google.com/drive/folders/PARENTabc1234567';

    /** にせのGoogle。rows＝データベースタブの行（見出しの下）／sheet・folder＝返事の番号／calls＝送られた中身。 */
    private array $g = ['rows' => [], 'sheet' => 200, 'folder' => 200, 'calls' => [],
        // コピーした運営シート（IDは C+番号）の中身：タブ名 => [values, merges]／write＝書き込みの返事の番号
        'ops' => [], 'write' => 200];

    private function fakeGoogle(): void
    {
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, 'api.chatwork.com')) {
                return Http::response(['message_id' => '1']);
            }
            if (preg_match('#sheets\.googleapis\.com/v4/spreadsheets/(C\d+)#', $url)) {
                return $this->fakeOpsSheet($r);
            }
            if (str_contains($url, 'sheets.googleapis.com')) {
                $this->g['calls'][] = ['sheet', $url];
                if ($this->g['rows'] === 'auto') {
                    $names = ProjectContentName::names(Project::firstOrFail());
                    $this->g['rows'] = [$this->row($names[0] ?? '（なし）', '')];
                }

                return Http::response(['values' => array_merge(
                    [['サービス', '略称', '運営ドライブ', '運営シート', '台本', '準備マニュアル', '運営マニュアル', 'ヒント集', '入力シート', '閲覧シート', 'その他']],
                    $this->g['rows'])], $this->g['sheet']);
            }
            if (preg_match('#/drive/v3/files/([^/?]+)/copy#', $url, $m)) {
                $this->g['calls'][] = ['copy', rawurldecode($m[1]), $r['name'], $r['parents']];

                return Http::response(['id' => 'C'.count($this->g['calls'])]);
            }
            if (str_contains($url, '/drive/v3/files') && $r->method() === 'GET') {
                $this->g['calls'][] = ['get', $url];

                return Http::response(['name' => '捜査型謎解き_運営']);
            }
            if (str_contains($url, '/drive/v3/files')) {
                $this->g['calls'][] = [$r['name'] === ProjectDriveFolder::PHOTO_FOLDER ? 'photo' : (preg_match('#^\d+/\d+$#', (string) $r['name']) ? 'day' : 'folder'), $r['name'], $r['parents'], $url];

                return Http::response(['id' => 'NEWFOLDER1', 'webViewLink' => 'https://drive.google.com/drive/folders/NEWFOLDER1'], $this->g['folder']);
            }

            return Http::response([], 500);
        });
    }

    /** コピーした運営シートへの読み書き（タブ一覧と結合／中身の一括読み／一括書き込み）。 */
    private function fakeOpsSheet(HttpRequest $r)
    {
        $url = rawurldecode($r->url());
        $this->g['prefill'][] = [$r->method(), $url, $r->method() === 'POST' ? $r->data() : null];
        if ($r->method() === 'POST') {
            return Http::response([], $this->g['write']);
        }
        if (str_contains($url, 'values:batchGet')) {
            preg_match_all("#ranges='(.+?)'!#u", $url, $m);

            return Http::response(['valueRanges' => array_map(fn ($t) => ['values' => $this->g['ops'][$t][0] ?? []], $m[1])]);
        }
        $sheets = [];
        foreach ($this->g['ops'] as $t => [$v, $mg]) {
            $sheets[] = ['properties' => ['title' => $t], 'merges' => $mg];
        }

        return Http::response(['sheets' => $sheets]);
    }

    /** 運営シートに送った一括書き込み（無ければ null）。 */
    private function written(): ?array
    {
        foreach ($this->g['prefill'] ?? [] as $c) {
            if ($c[0] === 'POST') {
                return $c[2];
            }
        }

        return null;
    }

    private function calls(string $kind): array
    {
        return array_values(array_filter($this->g['calls'], fn ($c) => $c[0] === $kind));
    }

    /** ドライブも許可した連携の人（scopes に drive と spreadsheets.readonly）。$drive=false＝カレンダーだけの古い連携。 */
    private function me(bool $drive = true, array $over = []): Person
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create($over + ['name' => '八重', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT',
            'scopes' => $drive ? 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS : null]);

        return $me;
    }

    private function project(array $over = []): Project
    {
        Content::firstOrCreate(['id' => 'CT-9001'], ['content_name' => '捜査型謎解き', 'short_name' => '捜査', 'is_physical' => false, 'active' => true]);

        return ProjectFactory::new()->create($over + [
            'office' => '東京', 'start_date' => '2027-01-29', 'content_names' => ['捜査型謎解き'],
            'client' => 'OFS', 'sales_owners' => ['八重'],
        ]);
    }

    /** データベースタブの1行（運営シート・台本・ヒント集（フォルダ）・入力シートと閲覧シート（同じファイルの別タブ））。 */
    private function row(string $service = '捜査型謎解き', string $short = '捜査'): array
    {
        return [$service, $short, self::PARENT,
            'https://docs.google.com/spreadsheets/d/OPSsheet1234567/edit#gid=0',
            'https://docs.google.com/presentation/d/SCRIPTslide12345/edit',
            '', '',
            'https://drive.google.com/drive/folders/HINTfolder123456',
            'https://docs.google.com/spreadsheets/d/INPUTsheet123456/edit#gid=1',
            'https://docs.google.com/spreadsheets/d/INPUTsheet123456/edit#gid=2',
            ''];
    }

    public function test_フォルダとひな形の名前がもとの仕組みと同じ_フォルダのひな形は飛ばす(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [['ほかのコンテンツ', 'ほか', self::PARENT], $this->row()];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertRedirect('/project-form?project='.urlencode($p->id))
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, 'ひな形4件') && str_contains($m, 'ヒント集（フォルダのURL'));

        $folder = $this->calls('folder');
        $this->assertCount(1, $folder);
        $this->assertSame('270129_捜査型謎解き_OFS様_八重', $folder[0][1]);
        $this->assertSame(['PARENTabc1234567'], $folder[0][2]);
        $this->assertStringContainsString('supportsAllDrives=true', $folder[0][3]);
        // 中に「写真」フォルダを1つ（親＝いま作った案件のフォルダ）
        $photo = $this->calls('photo');
        $this->assertCount(1, $photo);
        $this->assertSame(['NEWFOLDER1'], $photo[0][2]);

        $copies = array_map(fn ($c) => [$c[1], $c[2]], $this->calls('copy'));
        $this->assertSame([
            ['OPSsheet1234567', '270129_捜査型謎解き_OFS様_運営シート_八重'],
            ['SCRIPTslide12345', '270129_捜査型謎解き_OFS様_台本'],
            ['INPUTsheet123456', '270129_捜査型謎解き_OFS様_入力シート'],
            ['INPUTsheet123456', '270129_捜査型謎解き_OFS様_閲覧シート'],
        ], $copies);
        $this->assertSame(['NEWFOLDER1'], $this->calls('copy')[0][3]);

        $p->refresh();
        $this->assertSame('NEWFOLDER1', $p->drive_folder_id);
        $this->assertSame((string) $me->id, $p->drive_folder_by);
        $this->actingAsPerson($me)->get('/project-form?project='.urlencode($p->id))
            ->assertSee('ドライブのフォルダを開く')->assertDontSee('ドライブのフォルダを作る</button>', false);
    }

    public function test_コピーした運営シートのリンクを空の日にだけ入れる_貼ってあるリンクは変えない_履歴は押した人(): void
    {
        $me = $this->me();
        $parent = $this->project();
        $child = $this->project(['start_date' => '2027-01-30', 'parent_project_id' => $parent->id]);
        $kept = $this->project(['start_date' => '2027-01-31', 'parent_project_id' => $parent->id, 'ops_sheet_url' => 'https://example.com/hand']);
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$parent->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, '運営シートURLにも入れました'));

        $newId = 'C3';   // にせのGoogleの返す番号：シート読み→フォルダ→1つ目のコピー（運営シート）＝3番目
        $this->assertSame('https://docs.google.com/spreadsheets/d/'.$newId.'/edit', $parent->fresh()->ops_sheet_url);
        $this->assertSame('https://docs.google.com/spreadsheets/d/'.$newId.'/edit', $child->fresh()->ops_sheet_url);
        $this->assertSame('https://example.com/hand', $kept->fresh()->ops_sheet_url);
        $this->assertTrue(ProjectHistory::where('project_id', $child->id)->where('field', 'ops_sheet_url')
            ->where('person_id', $me->id)->exists());
    }

    public function test_運営シートのリンクがもう入っていれば変えずに知らせる(): void
    {
        $me = $this->me();
        $p = $this->project(['ops_sheet_url' => 'https://example.com/hand']);
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, '運営シートURLはもう入っていたので変えていません'));
        $this->assertSame('https://example.com/hand', $p->fresh()->ops_sheet_url);
    }

    public function test_親フォルダを開けない人には_どこを共有してもらうかを出す(): void
    {
        // 2026-12-21 エラーの見張り：格付け・リモリンピックの親フォルダに共有されていない人が押して「見つかりません」だけ出ていた。
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [$this->row()];
        $this->g['folder'] = 404;
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_error', fn ($m) => str_contains($m, '親フォルダ（データベースタブ「捜査型謎解き」の運営ドライブ）')
                && str_contains($m, '共有してもらってください：https://drive.google.com/drive/folders/PARENTabc1234567'));
        $this->assertNull($p->fresh()->drive_folder_id);
    }

    public function test_略称でも合う(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [$this->row('捜査型（表での名前）', '捜査')];
        $this->fakeGoogle();

        $res = ProjectDriveFolder::create($me, $p);
        $this->assertTrue($res['ok']);
        $this->assertSame('270129_捜査型（表での名前）_OFS様_八重', $this->calls('folder')[0][1]);
    }

    /**
     * マスタで「表のこの行」と決めておけば、名前も略称もちがう行でも作れる（2026-12-21 小沼さん・79個つながっていなかった）。
     * 決めた行が表に無ければ作らない（名前でたまたま合う別の行には行かない）。
     */
    public function test_マスタで表の行を決めておけば名前がちがっても作れる(): void
    {
        $me = $this->me();
        $p = $this->project();
        Content::whereKey('CT-9001')->update(['drive_service' => 'リアル探偵_捜査（表の名前）']);
        $this->g['rows'] = [$this->row('捜査型謎解き', 'ちがう'), $this->row('リアル探偵_捜査（表の名前）', '探偵')];
        $this->fakeGoogle();

        $res = ProjectDriveFolder::create($me, $p);
        $this->assertTrue($res['ok']);
        $this->assertSame('270129_リアル探偵_捜査（表の名前）_OFS様_八重', $this->calls('folder')[0][1], '名前が同じ行より、決めた行が先');

        $rows = [['サービス' => '捜査型謎解き', '略称' => '捜査']];
        $this->assertNull(ProjectDriveFolder::rowFor('捜査型謎解き', '捜査', '表に無い行', $rows), '決めた行が無ければ、名前で合う行にも行かない');
        $this->assertSame('捜査型謎解き', ProjectDriveFolder::rowFor('捜査型謎解き', '', '', $rows)['サービス'] ?? null, '決めていなければ今までどおり');
    }

    public function test_つなぎの画面_表を読んで状態を出し_管理者も社員も保存できる(): void
    {
        $me = $this->me(true, ['permission' => 'manager']);
        $this->project();
        Content::firstOrCreate(['id' => 'CT-9002'], ['content_name' => '消えた資料', 'short_name' => 'リア探', 'is_physical' => false, 'active' => true]);
        $this->g['rows'] = [$this->row(), $this->row('リアル探偵_消えた資料', '探偵')];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->get('/masters/drive-map')->assertOk()
            ->assertSee('✖ つながらない')->assertSee('✅ 捜査型謎解き')
            ->assertSee('<option value="リアル探偵_消えた資料"', false);

        $this->actingAsPerson($me)->post('/masters/drive-map', ['rows' => ['CT-9002' => 'リアル探偵_消えた資料', 'CT-9001' => '']])
            ->assertRedirect('/masters/drive-map');
        $this->assertSame('リアル探偵_消えた資料', Content::find('CT-9002')->drive_service);
        $this->assertNull(Content::find('CT-9001')->drive_service);
        $this->actingAsPerson($me)->get('/masters/drive-map')->assertSee('✅ リアル探偵_消えた資料');

        $emp = PersonFactory::new()->create(['name' => '社員', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        $this->actingAsPerson($emp)->post('/masters/drive-map', ['rows' => ['CT-9002' => '']])->assertRedirect('/masters/drive-map');
        $this->assertNull(Content::find('CT-9002')->drive_service, '社員も保存できる（2026-12-22）');
    }

    public function test_つなぎの画面_ドライブ連携していなければ表を読まずに案内を出す(): void
    {
        $me = $this->me(false, ['permission' => 'manager']);
        $this->project();
        Http::fake();
        $this->actingAsPerson($me)->get('/masters/drive-map')->assertOk()->assertSee('Googleと連携してください');
        Http::assertNothingSent();
    }

    public function test_表に無いコンテンツは作らない(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [$this->row('ちがうコンテンツ', 'ちがう')];
        $this->fakeGoogle();

        config(['services.chatwork.token' => 'dummy']);
        \App\Support\ChatworkRooms::save([\App\Support\ChatworkRooms::ERROR_WATCH => '555']);

        // 作る前の確認で断られる → エラー報告に残し、チャットワークにも知らせる（2026-12-21 小沼さん）
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/preview")->assertJson(['ok' => false]);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_error', fn ($m) => str_contains($m, 'データベースタブにこのコンテンツが無いので、フォルダは作れません'));
        $this->assertSame([], $this->calls('folder'));
        $this->assertNull($p->fresh()->drive_folder_id);

        $rows = \App\Models\ErrorReport::where('kind', 'drive')->get();
        $this->assertCount(1, $rows, '同じ案件・同じ理由は1行にまとめる');
        $this->assertSame(2, (int) $rows[0]->count);
        $this->assertStringContainsString($p->id, $rows[0]->message);
        $this->assertStringContainsString('データベースタブにこのコンテンツが無い', $rows[0]->message);
        $this->assertNotNull($rows[0]->notified_at, 'チャットワークに知らせた');
        $sent = collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn ($r) => str_contains($r->url(), 'api.chatwork.com'))->values();
        $this->assertCount(1, $sent, '知らせは1回だけ（2回目はまとめる）');
        $this->assertStringContainsString('ドライブのフォルダを作れなかった', urldecode($sent[0]->body()));
    }

    public function test_もうフォルダがあれば作らない(): void
    {
        $me = $this->me();
        $p = $this->project(['drive_folder_id' => 'OLD1234567890', 'drive_folder_url' => 'https://drive.google.com/drive/folders/OLD1234567890']);
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, 'もうあります'));
        Http::assertNothingSent();
        $this->assertSame('OLD1234567890', $p->fresh()->drive_folder_id);
    }

    /** にせのGoogle：フォルダ1つの状態だけ返す（trashed＝ゴミ箱／404＝見つからない）。途中で変えられるように、返事は $folderState から作る。 */
    private array $folderState = [200, false];

    private bool $folderFaked = false;

    private function fakeFolder(int $status, bool $trashed = false): void
    {
        $this->folderState = [$status, $trashed];
        if ($this->folderFaked) {
            return;
        }
        $this->folderFaked = true;
        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            [$status, $trashed] = $this->folderState;

            return $status === 200
                ? Http::response(['id' => 'OLD1234567890', 'trashed' => $trashed])
                : Http::response(['error' => ['code' => $status]], $status);
        });
    }

    /**
     * ゴミ箱に入った・消えたフォルダに気づいて作り直せる（2026-12-21 小沼さん「ドライブをごみ箱に入れた場合どうなる？」）。
     * 調べるのは読むだけ。忘れるのはサーバーで調べ直して trashed / gone のときだけ＝あるフォルダは忘れない（2つ作らない）。
     */
    public function test_ゴミ箱のフォルダに気づいて_忘れてから作り直せる(): void
    {
        $me = $this->me();
        $folder = ['drive_folder_id' => 'OLD1234567890', 'drive_folder_url' => 'https://drive.google.com/drive/folders/OLD1234567890',
            'drive_folder_by' => 'E-1', 'drive_folder_at' => now()];
        $p = $this->project($folder + ['ops_sheet_url' => 'https://docs.google.com/spreadsheets/d/OPS1']);

        // ある＝何もしない
        $this->fakeFolder(200, false);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/check")->assertOk()->assertJson(['state' => 'ok']);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/forget")
            ->assertRedirect('/project-form?project='.$p->id)
            ->assertSessionHas('drive_error', fn ($m) => str_contains($m, 'ドライブにあります'));
        $this->assertSame('OLD1234567890', $p->fresh()->drive_folder_id, 'あるフォルダは忘れない');

        // 調べられない（Googleのエラー）＝忘れない
        $this->fakeFolder(500);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/check")->assertJson(['state' => 'unknown']);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/forget");
        $this->assertSame('OLD1234567890', $p->fresh()->drive_folder_id);

        // 見つからない（404）＝gone
        $this->fakeFolder(404);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/check")->assertJson(['state' => 'gone']);

        // ゴミ箱＝忘れて、作る確認（#drive-folder）へ。運営シートURLは触らない
        $this->fakeFolder(200, true);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/check")->assertJson(['state' => 'trashed']);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/forget")
            ->assertRedirect('/project-form?project='.$p->id.'#drive-folder');
        $fresh = $p->fresh();
        $this->assertNull($fresh->drive_folder_id);
        $this->assertNull($fresh->drive_folder_url);
        $this->assertNull($fresh->drive_folder_at);
        $this->assertSame('https://docs.google.com/spreadsheets/d/OPS1', $fresh->ops_sheet_url);

        // ほかの拠点の案件で営業担当でもない人は、調べることも忘れることもできない
        $other = $this->project($folder + ['office' => '大阪', 'sales_owners' => ['だれか']]);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$other->id}/check")->assertForbidden();
        $this->actingAsPerson($me)->post("/project-drive-folder/{$other->id}/forget")->assertForbidden();
    }

    public function test_編集画面_フォルダがあれば状態を調べるしかけが入っている_無ければ入らない(): void
    {
        $me = $this->me();
        $with = $this->project(['drive_folder_id' => 'OLD1234567890', 'drive_folder_url' => 'https://drive.google.com/drive/folders/OLD1234567890']);
        Http::fake();
        $this->actingAsPerson($me)->get('/project-form?project='.$with->id)->assertOk()
            ->assertSee('id="pfDriveCheck"', false)->assertSee('id="driveForgetForm"', false)
            ->assertSee(json_encode('/project-drive-folder/'.$with->id.'/check'), false);
        Http::assertNothingSent();   // 画面を開くときはGoogleを待たせない（調べるのは開いたあと）

        $without = $this->project();
        $this->actingAsPerson($me)->get('/project-form?project='.$without->id)->assertOk()
            ->assertDontSee('id="pfDriveCheck"', false)->assertDontSee('id="driveForgetForm"', false);
    }

    public function test_作る前に場所と名前だけ見せる_作らない(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/preview")
            ->assertOk()
            ->assertJson(['ok' => true, 'parent_name' => '捜査型謎解き_運営', 'name' => '270129_捜査型謎解き_OFS様_八重', 'photo' => '写真',
                'parent_url' => 'https://drive.google.com/drive/folders/PARENTabc1234567']);
        $this->assertSame([], $this->calls('folder'));
        $this->assertSame([], $this->calls('photo'));
        $this->assertSame([], $this->calls('copy'));
        $this->assertNull($p->fresh()->drive_folder_id);
        $this->assertSame(0, \App\Models\ErrorReport::count(), '作れるときはエラー報告に残さない');
    }

    public function test_作る前の下調べ_もうあればそう返す_ほかの拠点は403(): void
    {
        $me = $this->me();
        $p = $this->project(['drive_folder_id' => 'OLD1234567890']);
        Http::fake();
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$p->id}/preview")->assertJson(['ok' => true, 'already' => true]);
        Http::assertNothingSent();

        $other = $this->project(['office' => '大阪', 'sales_owners' => ['だれか']]);
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$other->id}/preview")->assertForbidden();
    }

    public function test_お客様名にはかならず様が1つだけ付く_もとから様や御中があっても様様にしない(): void
    {
        $me = $this->me();
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();
        foreach (['OFS 様', 'OFS御中'] as $i => $client) {
            $p = $this->project(['client' => $client]);
            $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create");
            $this->assertSame('270129_捜査型謎解き_OFS様_八重', $this->calls('folder')[$i][1]);
        }
    }

    public function test_連日イベントは写真フォルダの中に日ごとのフォルダ_1日だけなら作らない_キャンセルの日は入れない(): void
    {
        $me = $this->me();
        $root = $this->project(['date_type' => '本番']);
        $this->project(['start_date' => '2027-01-31', 'parent_project_id' => $root->id, 'date_type' => '本番']);
        $this->project(['start_date' => '2027-01-30', 'parent_project_id' => $root->id, 'date_type' => '本番']);
        $this->project(['start_date' => '2027-02-01', 'parent_project_id' => $root->id, 'date_type' => '本番', 'is_cancelled' => true]);
        $this->project(['start_date' => '2027-01-28', 'parent_project_id' => $root->id, 'date_type' => '前日設営']);
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();

        $this->assertSame(['1/29', '1/30', '1/31'], ProjectDriveFolder::photoDays($root));
        $this->actingAsPerson($me)->getJson("/project-drive-folder/{$root->id}/preview")->assertJson(['days' => ['1/29', '1/30', '1/31']]);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$root->id}/create");
        $day = $this->calls('day');
        $this->assertSame(['1/29', '1/30', '1/31'], array_column($day, 1));
        $this->assertSame(['NEWFOLDER1'], $day[0][2]);   // 親＝写真フォルダ（見本では同じID）

        $single = $this->project(['client' => 'ひとつ']);
        $this->assertSame([], ProjectDriveFolder::photoDays($single));
    }

    public function test_連日イベントは根っこの案件に1つだけ_2日目は根っこのフォルダを見る(): void
    {
        $me = $this->me();
        $parent = $this->project();
        $child = $this->project(['start_date' => '2027-01-30', 'parent_project_id' => $parent->id]);
        $this->g['rows'] = [$this->row()];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$child->id}/create");
        $this->assertSame('270129_捜査型謎解き_OFS様_八重', $this->calls('folder')[0][1]);   // 日付は初日
        $this->assertSame('NEWFOLDER1', $parent->fresh()->drive_folder_id);
        $this->assertNull($child->fresh()->drive_folder_id);

        $this->actingAsPerson($me)->post("/project-drive-folder/{$parent->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, 'もうあります'));
        $this->assertCount(1, $this->calls('folder'));
        $this->actingAsPerson($me)->get('/project-form?project='.urlencode($child->id))->assertSee('NEWFOLDER1');
    }

    public function test_ボタンを押すと先に場所と名前を調べる_確認の窓のしかけが入っている(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->fakeGoogle();

        $html = $this->actingAsPerson($me)->get('/project-form?project='.urlencode($p->id))
            ->assertSee('ドライブのフォルダを作る</button>', false)
            ->assertSee('onsubmit="return ecsDriveFolderAsk(this);"', false)
            ->assertSee('この場所に、この名前で作ります。', false)
            ->getContent();
        $this->assertStringContainsString(json_encode('/project-drive-folder/'.urlencode($p->id).'/preview'), $html);
        $this->assertSame([], $this->calls('folder'));   // 画面を開いただけでは作らない
    }

    public function test_ドライブを許可していない人にはボタンを出さず_押しても_googleに行かない(): void
    {
        $me = $this->me(false);
        $p = $this->project();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->get('/project-form?project='.urlencode($p->id))
            ->assertSee('フォルダも作るには、Googleと連携し直してください')
            ->assertDontSee('ドライブのフォルダを作る</button>', false);
        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")->assertSessionHas('drive_error');
        Http::assertNothingSent();
        $this->assertFalse(GoogleCalendarSync::hasDrive($me));
    }

    public function test_ほかの拠点の案件で営業担当でもなければ作れない(): void
    {
        $me = $this->me(true, ['name' => '別の人', 'office' => '大阪']);
        $p = $this->project();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_連携するとき許可された範囲を覚える(): void
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create(['must_onboard' => false]);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'RT', 'access_token' => 'AT',
            'scope' => GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS.' openid'])]);

        GoogleCalendarSync::connect($me, 'code');
        $this->assertTrue(GoogleCalendarSync::hasDrive($me));
        $this->assertStringContainsString(urlencode(GoogleCalendarSync::SCOPE_DRIVE), GoogleCalendarSync::authUrl('st'));
    }

    // ── SF商談の「案件として登録」から ──

    private function sfOwner(bool $drive): Person
    {
        return $this->me($drive, ['email' => 'sample-sales@example.com']);
    }

    private function sfItem(): SfInboxItem
    {
        SfInboxSample::seed();

        return SfInboxItem::where('sf_opportunity_id', '006SAMPLE000000001')->firstOrFail();
    }

    public function test_マイページ_ドライブを許可した人にだけチェックボックスが出る(): void
    {
        $this->sfItem();
        $this->actingAsPerson($this->sfOwner(true))->get('/mypage')->assertSee('name="with_folder"', false);
    }

    public function test_マイページ_ドライブを許可していない人にはチェックボックスを出さない(): void
    {
        $this->sfItem();
        $this->actingAsPerson($this->sfOwner(false))->get('/mypage')
            ->assertDontSee('name="with_folder"', false)
            ->assertSee('フォルダも作るには、Googleと連携し直してください');
    }

    public function test_マイページ_登録ではフォルダを作らず_確認の一覧で場所と名前を見せてからOKで作る(): void
    {
        // 2026-12-21 小沼さん「一覧に並んで、あってるかを確認して、OKで作成にしたい」
        $owner = $this->sfOwner(true);
        $item = $this->sfItem();
        $this->g['rows'] = 'auto';
        $this->fakeGoogle();

        $res = $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京', 'with_folder' => '1']);
        $p = Project::firstOrFail();
        $url = \App\Support\SfCreateConfirm::url([$p->id], false, true, 'mypage');
        $res->assertRedirect($url);
        $this->assertSame([], $this->calls('folder'));
        $this->assertNull($p->drive_folder_id);
        $this->assertSame(SfInboxItem::REGISTERED, $item->fresh()->status);

        // 一覧：作る場所と名前が出る（まだ作らない）
        $this->actingAsPerson($owner)->get($url)->assertOk()
            ->assertSee('name="folder_ids[]"', false)->assertSee('✏ 直す')
            ->assertSee('/project-form?project='.urlencode($p->id).'&return_to=', false);
        $this->assertSame([], $this->calls('folder'));

        // 「OK・作成」で作る
        $this->actingAsPerson($owner)->post('/sf-create-confirm/run', ['self' => $url, 'folder_ids' => [$p->id]])
            ->assertRedirect($url)->assertSessionHas('done_lines');
        $this->assertCount(1, $this->calls('folder'));
        $this->assertNotNull($p->fresh()->drive_folder_id);
    }

    public function test_受信箱_登録と一緒にフォルダも作れる_チェックがなければ作らない(): void
    {
        $boss = $this->me(true, ['permission' => 'manager', 'email' => 'boss@example.com', 'name' => '上長']);
        $item = $this->sfItem();
        $this->g['folder'] = 500;
        $this->fakeGoogle();

        $this->actingAsPerson($boss)->get('/sf-inbox')->assertSee('name="with_folder"', false)->assertSee('name="with_calendar"', false);
        $this->actingAsPerson($boss)->post("/sf-inbox/{$item->id}/register", ['office' => '東京'])
            ->assertSessionHas('status', fn ($m) => ! str_contains($m, 'フォルダ'));
        Http::assertNothingSent();
        $this->assertSame(1, Project::count());
    }

    /** 運営シートのひな形（【新概要】＝見出しA列・値B列／概要マスト確認＝見出しがA:Bの結合で値はC列）。 */
    private function opsTemplate(): void
    {
        $this->g['ops'] = [
            '【新概要】' => [[
                [], ['概要', '', '', '', '環境'], ['基本情報', '', '', '', '会場'],
                ['日程'], ['集合～解散時間'], ['イベント開催時間', ''], ['参加人数'], ['チーム数', '◯チーム （チーム内○名）'],
                ['場所（都道府県）'], ['施設名'], ['施設（URL）'], ['クライアント名', '=A1'], ['ご担当者氏名'],
            ], []],
            '概要マスト確認' => [[
                [], ['項目', '', '値'], [' 日程 '], ['クライアント名'],
            ], [['startRowIndex' => 2, 'endRowIndex' => 3, 'startColumnIndex' => 0, 'endColumnIndex' => 2],
                ['startRowIndex' => 3, 'endRowIndex' => 4, 'startColumnIndex' => 0, 'endColumnIndex' => 2]]],
            '振り返り' => [[['日程']], []],
        ];
    }

    private function opsProject(array $over = []): Project
    {
        return $this->project($over + ['start_time' => '09:00', 'end_time' => '18:00', 'event_start_time' => '10:00',
            'event_end_time' => '12:30', 'event_time_tbd' => false, 'guest_count' => 30, 'team_count' => 5, 'team_tentative' => false,
            'location' => '東京都千代田区丸の内1-1 ○○ホール', 'date_type' => '本番', 'is_cancelled' => false]);
    }

    /** 送った書き込みを「タブ!セル => 値」にする。 */
    private function writtenMap(): array
    {
        $w = $this->written();
        $this->assertNotNull($w);
        $this->assertSame('RAW', $w['valueInputOption']);   // 文字のまま（会社名が「=」で始まっても式にしない）

        return collect($w['data'])->mapWithKeys(fn ($d) => [$d['range'] => $d['values'][0][0]])->all();
    }

    public function test_運営シート_見出しの右の空のセルに会社名や日程を入れる_入っているセルは変えない_結合も見る(): void
    {
        $me = $this->me();
        $p = $this->opsProject();
        $this->g['rows'] = [$this->row()];
        $this->opsTemplate();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, '運営シートに 日程・') && str_contains($m, 'の8か所を入れました'));

        $map = $this->writtenMap();
        $this->assertSame([
            "'【新概要】'!B4" => '2027/01/29（金）',
            "'【新概要】'!B5" => '9:00〜18:00',
            "'【新概要】'!B6" => '10:00〜12:30',
            "'【新概要】'!B7" => '30名',
            "'【新概要】'!B9" => '東京都',
            "'【新概要】'!B10" => '東京都千代田区丸の内1-1 ○○ホール',
            "'概要マスト確認'!C3" => '2027/01/29（金）',
            "'概要マスト確認'!C4" => 'OFS様',   // 会社名は様つき（2026-12-10）
        ], $map);   // ちょうどこの8か所（↓のセルは書かない）
        $this->assertArrayNotHasKey("'【新概要】'!B8", $map);    // チーム数はひな形の文字が入っている＝変えない
        $this->assertArrayNotHasKey("'【新概要】'!B12", $map);   // クライアント名は式が入っている＝変えない
        $this->assertArrayNotHasKey("'振り返り'!B1", $map);      // 概要のタブ以外には書かない
    }

    public function test_運営シート_連日イベントは初日から最終日まで_空の項目は書かない(): void
    {
        $me = $this->me();
        $parent = $this->opsProject(['guest_count' => null, 'team_count' => null]);
        $this->opsProject(['start_date' => '2027-01-31', 'parent_project_id' => $parent->id]);
        $this->opsProject(['start_date' => '2027-01-28', 'parent_project_id' => $parent->id, 'date_type' => '前日設営']);
        $this->g['rows'] = [$this->row()];
        $this->opsTemplate();
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$parent->id}/create");
        $map = $this->writtenMap();
        $this->assertSame('2027/01/29（金）〜2027/01/31（日）', $map["'【新概要】'!B4"]);
        $this->assertArrayNotHasKey("'【新概要】'!B7", $map);   // 参加人数が空
    }

    public function test_運営シート_見出しのタブが無ければ何も書かず_フォルダはできる(): void
    {
        $me = $this->me();
        $p = $this->opsProject();
        $this->g['rows'] = [$this->row()];
        $this->g['ops'] = ['振り返り' => [[['日程']], []]];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, 'フォルダを作りました') && ! str_contains($m, '運営シートに'));
        $this->assertNull($this->written());
        $this->assertSame('NEWFOLDER1', $p->fresh()->drive_folder_id);
    }

    public function test_運営シート_書き込みに失敗してもフォルダはでき_知らせに書く(): void
    {
        $me = $this->me();
        $p = $this->opsProject();
        $this->g['rows'] = [$this->row()];
        $this->opsTemplate();
        $this->g['write'] = 403;
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_status', fn ($m) => str_contains($m, 'フォルダを作りました') && str_contains($m, '運営シートには書き込めませんでした'));
        $this->assertSame('NEWFOLDER1', $p->fresh()->drive_folder_id);
        $this->assertNotNull($p->fresh()->ops_sheet_url);
    }

    public function test_運営シート_古いひな形は概要タブに書く(): void
    {
        $me = $this->me();
        $p = $this->opsProject();
        $this->g['rows'] = [$this->row()];
        $this->g['ops'] = ['概要' => [[[], [], [], ['日程', '']], []], '【旧概要】' => [[['日程']], []]];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create");
        $this->assertSame(["'概要'!B4" => '2027/01/29（金）'], $this->writtenMap());
    }
}
