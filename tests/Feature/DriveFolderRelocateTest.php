<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Support\GoogleCalendarSync;
use App\Support\ProjectDriveFolder;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** コンテンツが変わったら、フォルダを今のコンテンツの場所へ移し、名前も変える（2026-12-22 小沼さん）。正本＝ProjectDriveFolder::relocate */
class DriveFolderRelocateTest extends TestCase
{
    use RefreshDatabase;

    private array $patch = [];

    private function fake(): void
    {
        Http::fake(function (HttpRequest $r) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, 'sheets.googleapis.com')) {
                return Http::response(['values' => [['サービス', '略称', '運営ドライブ'],
                    ['コンセンサス', '', 'https://drive.google.com/drive/folders/PARENTcons12345'],
                    ['リアルコンセンサス_帰宅困難', '帰宅', 'https://drive.google.com/drive/folders/PARENTkitaku123']]]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['name' => '270115_コンセンサス_OFS様_八重', 'parents' => ['PARENTcons12345'], 'trashed' => false]);
            }
            if ($r->method() === 'PATCH') {
                $this->patch[] = [$url, $r->data()];

                return Http::response(['id' => 'F1']);
            }

            return Http::response([], 500);
        });
    }

    private function me(): Person
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create(['name' => '八重', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT',
            'scopes' => 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS]);

        return $me;
    }

    public function test_コンテンツが変わったら移して名前も変える_同じなら何もしない(): void
    {
        Content::firstOrCreate(['id' => 'CT-9101'], ['content_name' => 'コンセンサス', 'is_physical' => true, 'active' => true]);
        Content::firstOrCreate(['id' => 'CT-9102'], ['content_name' => 'リアル帰宅困難', 'short_name' => '帰宅', 'is_physical' => true, 'active' => true]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2027-01-15', 'content_names' => ['リアル帰宅困難'],
            'client' => 'OFS', 'drive_folder_id' => 'F1', 'drive_folder_url' => 'https://drive.google.com/drive/folders/F1', 'drive_folder_service' => 'コンセンサス']);
        $this->fake();
        $me = $this->me();

        $this->assertTrue(ProjectDriveFolder::needsMove($me, $p));
        $res = ProjectDriveFolder::relocate($me, $p);

        $this->assertTrue($res['moved']);
        $this->assertCount(1, $this->patch);
        $this->assertStringContainsString('addParents=PARENTkitaku123', $this->patch[0][0]);
        $this->assertStringContainsString('removeParents=PARENTcons12345', $this->patch[0][0]);
        $this->assertSame('270115_リアルコンセンサス_帰宅困難_OFS様_八重', $this->patch[0][1]['name']);
        $this->assertSame('リアルコンセンサス_帰宅困難', $p->fresh()->drive_folder_service);
        $this->assertSame('F1', $p->fresh()->drive_folder_id);   // リンクは同じ

        // もう一度＝同じ行なので何もしない
        $this->assertFalse(ProjectDriveFolder::relocate($me, $p->fresh())['moved']);
        $this->assertFalse(ProjectDriveFolder::needsMove($me, $p->fresh()));
        $this->assertCount(1, $this->patch);
    }

    public function test_名前の変え方(): void
    {
        $this->assertSame('270115_帰宅_OFS様_八重', ProjectDriveFolder::renamed('270115_コンセンサス_OFS様_八重', 'コンセンサス', '帰宅'));
        $this->assertSame('270115_帰宅_OFS様_八重', ProjectDriveFolder::renamed('270115_コンセンサス_OFS様_八重', '', '帰宅'));   // 作った行を覚えていない古いフォルダ
        $this->assertSame('OFS様のフォルダ', ProjectDriveFolder::renamed('OFS様のフォルダ', 'コンセンサス', '帰宅'));             // 形がちがえば変えない
    }

    public function test_保存でコンテンツを変えると移す_変えなければgoogleに行かない(): void
    {
        Content::firstOrCreate(['id' => 'CT-9101'], ['content_name' => 'コンセンサス', 'is_physical' => true, 'active' => true]);
        $p = ProjectFactory::new()->create(['office' => '東京', 'start_date' => '2027-01-15', 'content_names' => ['コンセンサス'],
            'client' => 'OFS', 'drive_folder_id' => 'F1', 'drive_folder_service' => 'コンセンサス']);
        $this->fake();
        $me = $this->me();
        // 変えていない＝relocate は呼ばれても同じ行なので PATCH しない
        $this->assertFalse(ProjectDriveFolder::relocate($me, $p)['moved']);
        $this->assertSame([], $this->patch);
    }

    public function test_移すボタンの送り先が画面に入っている(): void
    {
        $this->assertStringContainsString('driveMoveForm', file_get_contents(resource_path('views/project_form.blade.php')));
        $this->assertStringContainsString("'/project-drive-folder/{id}/move'", file_get_contents(base_path('routes/web.php')));
    }
}
