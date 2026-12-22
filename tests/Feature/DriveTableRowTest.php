<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\GoogleCalendarLink;
use App\Support\GoogleCalendarSync;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * マスタでコンテンツを足したら、コンテンツの表にも行を足してつなぐ（2026-12-22 小沼さん）。正本＝App\Support\DriveTableRow。
 */
class DriveTableRowTest extends TestCase
{
    use RefreshDatabase;

    private array $appended = [];

    private function me(bool $drive = true)
    {
        config(['services.google_calendar.client_id' => 'cid', 'services.google_calendar.client_secret' => 'sec']);
        $me = PersonFactory::new()->create(['name' => '小沼', 'office' => '東京', 'permission' => 'employee', 'must_onboard' => false]);
        GoogleCalendarLink::create(['person_id' => $me->id, 'refresh_token' => 'RT',
            'scopes' => $drive ? 'openid '.GoogleCalendarSync::SCOPE.' '.GoogleCalendarSync::SCOPE_DRIVE.' '.GoogleCalendarSync::SCOPE_SHEETS : null]);

        return $me;
    }

    private function fake(array $rows): void
    {
        Http::fake(function (HttpRequest $r) use ($rows) {
            $url = rawurldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'AT']);
            }
            if (str_contains($url, ':append')) {
                $this->appended[] = $r->data()['values'][0];

                return Http::response(['updates' => ['updatedRows' => 1]]);
            }
            if (str_contains($url, "!A2:A")) {
                return Http::response(['values' => [['1'], ['104'], ['105'], ['']]]);
            }
            if (str_contains($url, 'sheets.googleapis.com')) {
                return Http::response(['values' => array_merge([['サービス', '略称', '運営ドライブ']], $rows)]);
            }

            return Http::response([], 500);
        });
    }

    public function test_追加すると表に行を足してつなぐ(): void
    {
        $me = $this->me();
        $this->fake([['謎パ', '謎パ', 'https://drive.google.com/drive/folders/X1234567890']]);

        $this->actingAsPerson($me)->post('/masters/contents', ['content_name' => '新しい謎解き', 'short_name' => '新謎', 'active' => '1',
            'drive_urls' => ['https://drive.google.com/drive/folders/PLACE1234567', 'https://docs.google.com/spreadsheets/d/OPS1234567/edit']])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'コンテンツの表にも行を足して、つなぎました'));

        $this->assertSame([['106', '新しい謎解き', '新謎', 'https://drive.google.com/drive/folders/PLACE1234567',
            'https://docs.google.com/spreadsheets/d/OPS1234567/edit', '', '', '', '', '', '', '']], $this->appended);
        $this->assertSame('新しい謎解き', Content::where('content_name', '新しい謎解き')->first()->drive_service);
    }

    public function test_表にもう同じ行があれば足さずにつなぐだけ_編集のときは何もしない(): void
    {
        $me = $this->me();
        $this->fake([['謎パ', '謎パ', '']]);
        $this->actingAsPerson($me)->post('/masters/contents', ['content_name' => '謎パ', 'active' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'その行とつなぎました'));
        $this->assertSame([], $this->appended);
        $c = Content::where('content_name', '謎パ')->first();
        $this->assertSame('謎パ', $c->drive_service);

        $this->actingAsPerson($me)->post('/masters/contents', ['id' => $c->id, 'content_name' => '謎パ2', 'active' => '1'])
            ->assertSessionHas('status', 'コンテンツを保存しました：謎パ2');
        $this->assertSame([], $this->appended);
    }

    public function test_ドライブ連携していなくてもコンテンツは足せて案内が出る(): void
    {
        $me = $this->me(false);
        Http::fake();
        $this->actingAsPerson($me)->post('/masters/contents', ['content_name' => '連携なし', 'active' => '1'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'コンテンツの表には足せませんでした'));
        $this->assertNotNull(Content::where('content_name', '連携なし')->first());
        Http::assertNothingSent();
    }
}
