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

    public function test_探して選んだものだけつなぐ_つながっている案件は出さない_スタッフは保存できない(): void
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec',
            ]);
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

        // ROOT（◯イベント運営フォルダ）→ BIG（★大型）→ NTT など ／ ROOT → CAT → OPS（捜査型謎解き）→ KBC
        // OUTSIDE の下のコピーと、案件フォルダの中のフォルダ（親の名前が日付）は出さない
        $tree = ['BIGparent1234' => ['★大型・周年事業', 'ROOTfolder123'], 'CATfolder1234' => ['★リアル案件フォルダ', 'ROOTfolder123'],
            'OPSparent1234' => ['捜査型謎解き', 'CATfolder1234'], 'OUTSIDE123456' => ['だれかのマイドライブ', '']];
        $found = [
            ['id' => 'NTTfolder12345', 'name' => '【受注】270219_株式会社NTTデータ様_運動会_浅沼', 'parents' => ['BIGparent1234']],
            ['id' => 'NTTmonth12345', 'name' => '2702_NTTデータ様_下見', 'parents' => ['BIGparent1234']],
            ['id' => 'KBCfolder12345', 'name' => '270210_捜査型謎解き_KBC様_梅津', 'parents' => ['OPSparent1234']],
            ['id' => 'NTTcopy123456', 'name' => '270219_NTTデータ様_コピー', 'parents' => ['OUTSIDE123456']],
            ['id' => 'NTTinside1234', 'name' => '270219_NTTデータ様_運営マニュアル', 'parents' => ['NTTfolder12345']],
        ];
        config(['services.drive_folder.search_root' => 'ROOTfolder123']);
        Http::fake(function (HttpRequest $r) use ($tree, $found) {
            $url = rawurldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, "name contains '2702'")) {
                return Http::response(['files' => $found]);
            }
            if (str_contains($url, "name contains '202702'")) {
                return Http::response(['files' => [['id' => 'TOHOfolder1234', 'name' => '202702_東日本銀行従業員組合様_周年記念イベント_南', 'parents' => ['BIGparent1234']]]]);
            }
            if (str_contains($url, 'name contains')) {
                return Http::response(['files' => []]);
            }
            if (preg_match('#/drive/v3/files/([^/?]+)#', $url, $m)) {
                if (isset($tree[$m[1]])) {
                    return Http::response(['id' => $m[1], 'name' => $tree[$m[1]][0], 'parents' => array_filter([$tree[$m[1]][1]])]);
                }
                foreach ($found as $f) {
                    if ($f['id'] === $m[1]) {
                        return Http::response($f);
                    }
                }
            }

            return Http::response([], 500);
        });

        $html = $this->actingAsPerson($me)->get('/masters/drive-link?from=2027-01')->assertOk()
            ->assertSee('【受注】270219_株式会社NTTデータ様_運動会_浅沼')->assertSee('270210_捜査型謎解き_KBC様_梅津')
            ->assertSee('月だけ')->assertSee('（★大型・周年事業）')->assertSee('（捜査型謎解き）')
            ->assertDontSee('202702_東日本銀行従業員組合様')->assertDontSee('NTTデータ様_コピー')->assertDontSee('NTTデータ様_運営マニュアル')->getContent();
        $this->assertStringNotContainsString('link['.$old->id.']', $html);
        $this->assertStringNotContainsString('link['.$cxl->id.']', $html);
        $this->assertSame(1, substr_count($html, 'value="NTTfolder12345" checked'), '日まで合う1件ははじめから選ぶ');

        $emp = PersonFactory::new()->create(['name' => '社員', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        // スタッフは保存できない（社員から上はできる・2026-12-22）
        $staff = PersonFactory::new()->create(['name' => 'スタッフ', 'office' => '東京', 'permission' => 'staff', 'must_onboard' => false]);
        $this->actingAsPerson($staff)->post('/masters/drive-link', ['link' => [$ntt->id => 'NTTfolder12345']]);
        $this->assertNull($ntt->fresh()->drive_folder_id);

        $this->actingAsPerson($emp)->post('/masters/drive-link', ['from' => '2027-01',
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
