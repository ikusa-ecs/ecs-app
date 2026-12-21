<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GoogleCalendarLink;
use App\Models\Person;
use App\Models\Project;
use App\Support\DriveFolderLink;
use App\Support\GoogleCalendarSync;
use Carbon\Carbon;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * すでにあるフォルダをつなぐ（2026-12-21 小沼さん）。正本＝App\Support\DriveFolderLink。
 *   ・フォルダ名の頭の日付（日まで／月だけ）と企業名で探す・★大型と運営ドライブの両方
 *   ・選んだものだけつなぐ・もうつながっている案件は上書きしない・社員は保存できない
 */
class DriveFolderLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_フォルダ名の日付を読む(): void
    {
        $d = fn ($n) => ($w = DriveFolderLink::dateOf($n)) ? $w['date']->format('Y-m-d').($w['day'] ? '' : '月') : null;
        $this->assertSame('2027-02-19', $d('【受注】270219_株式会社NTTデータ様_運動会_浅沼'));
        $this->assertSame('2027-02-05', $d('【提案中】(中型)20270205_ベイカレント株式会社様_式典'));
        $this->assertSame('2027-03-21', $d('【提案中】270321-22_ボートレース大村'));
        $this->assertSame('2027-02-01月', $d('(中型)202702_サイオステクノロジー株式会社様'));
        $this->assertSame('2027-01-01月', $d('【提案中】2701～02_株式会社 アグレックス様'));
        $this->assertSame('2027-01-01月', $d('2701xx_烏山総合支所地域振興課様'));
        $this->assertNull($d('2027_株式会社エネコム様'));
        $this->assertNull($d('宝探しラリー'));
    }

    public function test_企業名の合わせ方(): void
    {
        $this->assertTrue(DriveFolderLink::clientMatches('東日本銀行従業員組合', '202702_東日本銀行従業員組合様_周年記念イベント_南'));
        $this->assertTrue(DriveFolderLink::clientMatches('株式会社ＮＴＴデータ', '270219_株式会社NTTデータ様_運動会'));
        $this->assertTrue(DriveFolderLink::clientMatches('NTTデータMSE', '270219_株式会社NTTデータ様_運動会'));
        $this->assertFalse(DriveFolderLink::clientMatches('タカラトミー', '270219_株式会社NTTデータ様_運動会'));
    }

    public function test_探して選んだものだけつなぐ_つながっている案件は出さない_社員は保存できない(): void
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec',
            'services.drive_folder.search_parents' => ['★大型・周年事業' => 'BIGparent1234']]);
        $me = PersonFactory::new()->create(['name' => '小沼', 'office' => '東京', 'permission' => 'manager', 'must_onboard' => false]);
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT',
            'scopes' => 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS]);
        Content::firstOrCreate(['id' => 'CT-9001'], ['content_name' => '捜査型謎解き', 'short_name' => '捜査', 'is_physical' => false, 'active' => true]);
        $mk = fn ($date, $client, $over = []) => ProjectFactory::new()->create($over + ['office' => '東京', 'start_date' => $date,
            'content_names' => ['捜査型謎解き'], 'client' => $client, 'sales_owners' => ['八重']]);
        $ntt = $mk('2027-02-19', 'NTTデータ');
        $kbc = $mk('2027-02-10', 'KBC');                         // 運営ドライブの中にある
        $done = $mk('2027-02-06', '東日本銀行従業員組合', ['drive_folder_id' => 'ALREADYlinked1']);
        $old = $mk('2026-12-10', 'NTTデータ');                    // 月より前は出さない
        $cxl = $mk('2027-02-19', 'NTTデータ', ['is_cancelled' => true]);

        Http::fake(function (HttpRequest $r) {
            $url = rawurldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, 'sheets.googleapis.com')) {
                return Http::response(['values' => [['サービス', '略称', '運営ドライブ'],
                    ['捜査型謎解き', '捜査', 'https://drive.google.com/drive/folders/OPSparent1234']]]);
            }
            if (str_contains($url, "'BIGparent1234' in parents")) {
                return Http::response(['files' => [
                    ['id' => 'NTTfolder12345', 'name' => '【受注】270219_株式会社NTTデータ様_運動会_浅沼'],
                    ['id' => 'TOHOfolder1234', 'name' => '202702_東日本銀行従業員組合様_周年記念イベント_南'],
                    ['id' => 'NTTmonth12345', 'name' => '2702_NTTデータ様_下見'],
                ]]);
            }
            if (str_contains($url, "'OPSparent1234' in parents")) {
                return Http::response(['files' => [['id' => 'KBCfolder12345', 'name' => '270210_捜査型謎解き_KBC様_梅津']]]);
            }

            return Http::response([], 500);
        });

        $html = $this->actingAsPerson($me)->get('/masters/drive-link?from=2027-01')->assertOk()
            ->assertSee('【受注】270219_株式会社NTTデータ様_運動会_浅沼')->assertSee('270210_捜査型謎解き_KBC様_梅津')
            ->assertSee('月だけ')->assertDontSee('202702_東日本銀行従業員組合様')->getContent();
        $this->assertStringNotContainsString('link['.$old->id.']', $html);
        $this->assertStringNotContainsString('link['.$cxl->id.']', $html);
        $this->assertSame(1, substr_count($html, 'value="NTTfolder12345" checked'), '日まで合う1件ははじめから選ぶ');

        $emp = PersonFactory::new()->create(['name' => '社員', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        $this->actingAsPerson($emp)->post('/masters/drive-link', ['link' => [$ntt->id => 'NTTfolder12345']])->assertForbidden();
        $this->assertNull($ntt->fresh()->drive_folder_id);

        $this->actingAsPerson($me)->post('/masters/drive-link', ['from' => '2027-01',
            'link' => [$ntt->id => 'NTTfolder12345', $kbc->id => '', $done->id => 'TOHOfolder1234']])
            ->assertRedirect('/masters/drive-link?from=2027-01')->assertSessionHas('status', '1件の案件にフォルダをつなぎました。');
        $this->assertSame('NTTfolder12345', $ntt->fresh()->drive_folder_id);
        $this->assertSame('https://drive.google.com/drive/folders/NTTfolder12345', $ntt->fresh()->drive_folder_url);
        $this->assertNull($kbc->fresh()->drive_folder_id);
        $this->assertSame('ALREADYlinked1', $done->fresh()->drive_folder_id, 'もうつながっている案件は上書きしない');
    }

    public function test_ドライブ連携していなければ探さずに案内を出す(): void
    {
        $me = PersonFactory::new()->create(['name' => '小沼', 'office' => '東京', 'permission' => 'manager', 'must_onboard' => false]);
        Http::fake();
        $this->actingAsPerson($me)->get('/masters/drive-link')->assertOk()->assertSee('Googleと連携してください');
        Http::assertNothingSent();
    }
}
