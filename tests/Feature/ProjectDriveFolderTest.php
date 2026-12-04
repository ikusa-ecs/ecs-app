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
    private array $g = ['rows' => [], 'sheet' => 200, 'folder' => 200, 'calls' => []];

    private function fakeGoogle(): void
    {
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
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
            if (str_contains($url, '/drive/v3/files')) {
                $this->g['calls'][] = ['folder', $r['name'], $r['parents'], $url];

                return Http::response(['id' => 'NEWFOLDER1', 'webViewLink' => 'https://drive.google.com/drive/folders/NEWFOLDER1'], $this->g['folder']);
            }

            return Http::response([], 500);
        });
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

    public function test_表に無いコンテンツは作らない(): void
    {
        $me = $this->me();
        $p = $this->project();
        $this->g['rows'] = [$this->row('ちがうコンテンツ', 'ちがう')];
        $this->fakeGoogle();

        $this->actingAsPerson($me)->post("/project-drive-folder/{$p->id}/create")
            ->assertSessionHas('drive_error', fn ($m) => str_contains($m, 'データベースタブにこのコンテンツが無いので、フォルダは作れません'));
        $this->assertSame([], $this->calls('folder'));
        $this->assertNull($p->fresh()->drive_folder_id);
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

    public function test_マイページ_フォルダが作れなくても案件の登録は残る(): void
    {
        $owner = $this->sfOwner(true);
        $item = $this->sfItem();
        $this->g['sheet'] = 500;
        $this->fakeGoogle();

        $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京', 'with_folder' => '1'])
            ->assertRedirect('/mypage')
            ->assertSessionHas('sf_status', fn ($m) => str_contains($m, 'フォルダは作れませんでした'));
        $this->assertSame(1, Project::count());
        $this->assertSame(SfInboxItem::REGISTERED, $item->fresh()->status);
    }

    public function test_マイページ_チェックがあれば登録と一緒にフォルダを作る(): void
    {
        $owner = $this->sfOwner(true);
        $item = $this->sfItem();
        // 表の行は、登録された案件のコンテンツ名に合わせる（見本の商談の中身に左右されないように、その場で作る）
        $this->g['rows'] = 'auto';
        $this->fakeGoogle();

        $res = $this->actingAsPerson($owner)->post("/mypage/sf-inbox/{$item->id}/register", ['office' => '東京', 'with_folder' => '1']);
        $p = Project::firstOrFail();
        if (ProjectContentName::names($p) === []) {
            $this->markTestSkipped('見本の商談にコンテンツが入らなかった');
        }
        $res->assertSessionHas('sf_status', fn ($m) => str_contains($m, 'ドライブのフォルダを作りました'))
            ->assertSessionHas('sf_folder_url');
        $this->assertSame('NEWFOLDER1', $p->drive_folder_id);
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
}
