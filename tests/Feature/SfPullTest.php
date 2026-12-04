<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\SfInboxItem;
use App\Support\SfPull;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SFの商談を読んで受信箱に入れる部分（2026-11-20）。本物のSFにはつながず、にせものの返事で確かめる。
 */
class SfPullTest extends TestCase
{
    use RefreshDatabase;

    private const ID1 = '006AAAAAAAAAAAAAA1';

    private const ID2 = '006AAAAAAAAAAAAAA2';

    private function configure(): void
    {
        config([
            'services.salesforce.url' => 'https://example.my.salesforce.com',
            'services.salesforce.client_id' => 'test-id',
            'services.salesforce.client_secret' => 'test-secret',
        ]);
    }

    private function opp(string $id, string $stage = 'Aヨミ', array $more = []): array
    {
        return array_merge([
            'attributes' => ['type' => 'Opportunity'],
            'Id' => $id,
            'Name' => 'テスト商談',
            'StageName' => $stage,
            'Account' => ['attributes' => ['type' => 'Account'], 'Name' => 'テスト株式会社'],
            'Owner' => ['Email' => 'sales@example.com'],
            'kaisaibi__c' => '2027-02-10',
            'ninzu__c' => 50,
            'OpportunityLineItems' => null,
        ], $more);
    }

    /** @param  list<array<string, mixed>>  $records */
    private function fakeSf(array $records): void
    {
        // 2回目に呼んだとき、前のにせものの返事が残らないように入れ替える
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => Http::response(['done' => true, 'totalSize' => count($records), 'records' => $records]),
        ]);
    }

    public function test_鍵が無いあいだは何もしない(): void
    {
        Http::fake();
        $r = SfPull::run();
        $this->assertSame('off', $r['status']);
        Http::assertNothingSent();
    }

    public function test_読んだ商談は受信箱に入るだけで案件は増えない(): void
    {
        $this->configure();
        $this->fakeSf([$this->opp(self::ID1), $this->opp(self::ID2, '受注')]);
        $before = Project::count();

        $r = SfPull::run();

        $this->assertSame('ok', $r['status']);
        $this->assertSame(2, $r['created']);
        $this->assertSame($before, Project::count());
        $item = SfInboxItem::where('sf_opportunity_id', self::ID1)->firstOrFail();
        $this->assertSame(SfInboxItem::WAITING, $item->status);
        $this->assertSame('sales@example.com', $item->owner_email);
        $this->assertFalse($item->is_sample);
        // SFの管理用の印は持たない
        $this->assertArrayNotHasKey('attributes', $item->payload);
        $this->assertArrayNotHasKey('attributes', $item->payload['Account']);
    }

    public function test_失注などのフェーズは新しく入れない(): void
    {
        $this->configure();
        $this->fakeSf([$this->opp(self::ID1, '失注')]);

        $r = SfPull::run();

        $this->assertSame(0, $r['created']);
        $this->assertSame(0, SfInboxItem::count());
    }

    public function test_同じ商談は1行だけで_取り込み待ちなら中身を新しくする(): void
    {
        $this->configure();
        $this->fakeSf([$this->opp(self::ID1)]);
        SfPull::run();

        $this->fakeSf([$this->opp(self::ID1, 'Aヨミ', ['ninzu__c' => 80])]);
        $r = SfPull::run();

        $this->assertSame(1, SfInboxItem::count());
        $this->assertSame(1, $r['updated']);
        $this->assertSame(80, SfInboxItem::first()->payload['ninzu__c']);
    }

    /** 商品の明細つきの商談（商品は名前で対応表を引く）。 */
    private function oppWith(string $id, array $productNames, array $more = []): array
    {
        $lines = array_map(fn ($n) => ['PricebookEntry' => ['Product2' => ['Name' => $n]]], $productNames);

        return $this->opp($id, 'Aヨミ', array_merge(['OpportunityLineItems' => ['records' => $lines]], $more));
    }

    private function product(string $name, string $handling): void
    {
        \App\Models\SfProduct::create(['sf_product_id' => '01t'.substr(md5($name), 0, 15), 'name' => $name, 'handling' => $handling]);
    }

    public function test_商品がアサイン不要のものだけの商談は_はじめから見送りに入る(): void
    {
        $this->configure();
        $this->product('WEBサイト制作（デジマ）', \App\Models\SfProduct::IGNORE);
        $this->product('ギフト手配（ビジパ）', \App\Models\SfProduct::IGNORE);
        $this->product('チャンバラ合戦（合戦・運動）', \App\Models\SfProduct::PENDING);

        $this->fakeSf([
            $this->oppWith(self::ID1, ['WEBサイト制作（デジマ）', 'ギフト手配（ビジパ）']),   // 無視だけ → 見送り
            $this->oppWith(self::ID2, ['ギフト手配（ビジパ）', 'チャンバラ合戦（合戦・運動）']), // イベントの商品と一緒 → 届く
            $this->opp('006AAAAAAAAAAAAAA3'),                                                  // 商品なし → 届く
        ]);
        SfPull::run();

        $one = SfInboxItem::where('sf_opportunity_id', self::ID1)->first();
        $this->assertSame(SfInboxItem::SKIPPED, $one->status);
        $this->assertTrue($one->isAutoSkipped());
        $this->assertSame(SfInboxItem::WAITING, SfInboxItem::where('sf_opportunity_id', self::ID2)->first()->status);
        $this->assertSame(SfInboxItem::WAITING, SfInboxItem::where('sf_opportunity_id', '006AAAAAAAAAAAAAA3')->first()->status);
    }

    public function test_自動の見送りは_受信箱の見送りに札つきで出て_取り込み待ちには出ない(): void
    {
        $this->configure();
        $this->product('WEBサイト制作（デジマ）', \App\Models\SfProduct::IGNORE);
        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）'], ['Name' => 'サイト制作だけの商談'])]);
        SfPull::run();
        $me = \Database\Factories\PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($me)->get('/sf-inbox?office=all&show=skipped')
            ->assertOk()->assertSee('サイト制作だけの商談')->assertSee('自動：アサイン不要の商品だけ');
        $this->actingAsPerson($me)->get('/sf-inbox?office=all&show=waiting')
            ->assertOk()->assertDontSee('サイト制作だけの商談');
    }

    public function test_自動の見送りは_イベントの商品が足されたら取り込み待ちに戻る(): void
    {
        $this->configure();
        $this->product('WEBサイト制作（デジマ）', \App\Models\SfProduct::IGNORE);
        $this->product('チャンバラ合戦（合戦・運動）', \App\Models\SfProduct::PENDING);
        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）'])]);
        SfPull::run();
        $this->assertTrue(SfInboxItem::first()->isAutoSkipped());

        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）', 'チャンバラ合戦（合戦・運動）'])]);
        SfPull::run();

        $item = SfInboxItem::first();
        $this->assertSame(SfInboxItem::WAITING, $item->status);
        $this->assertNull($item->decided_by);
    }

    public function test_人が取り込み待ちに戻した商談は_もう自動では隠さない(): void
    {
        $this->configure();
        $this->product('WEBサイト制作（デジマ）', \App\Models\SfProduct::IGNORE);
        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）'])]);
        SfPull::run();
        // 人が「取り込み待ちに戻す」を押した形（decided_by にその人が入る）
        SfInboxItem::first()->update(['status' => SfInboxItem::WAITING, 'decided_by' => 'E001', 'decided_at' => now()]);

        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）'], ['ninzu__c' => 80])]);
        SfPull::run();

        $item = SfInboxItem::first();
        $this->assertSame(SfInboxItem::WAITING, $item->status);
        $this->assertSame(80, $item->payload['ninzu__c']);
    }

    public function test_届いたあとで商品が無視になったら_次に読んだとき見送りへ(): void
    {
        $this->configure();
        $this->product('WEBサイト制作（デジマ）', \App\Models\SfProduct::PENDING);
        $this->fakeSf([$this->oppWith(self::ID1, ['WEBサイト制作（デジマ）'])]);
        SfPull::run();
        $this->assertSame(SfInboxItem::WAITING, SfInboxItem::first()->status);

        \App\Models\SfProduct::query()->update(['handling' => \App\Models\SfProduct::IGNORE]);
        SfPull::run(true);

        $this->assertTrue(SfInboxItem::first()->isAutoSkipped());
    }

    public function test_登録ずみと見送りは中身を書き換えない(): void
    {
        $this->configure();
        $this->fakeSf([$this->opp(self::ID1), $this->opp(self::ID2)]);
        SfPull::run();
        SfInboxItem::where('sf_opportunity_id', self::ID1)->update(['status' => SfInboxItem::REGISTERED]);
        SfInboxItem::where('sf_opportunity_id', self::ID2)->update(['status' => SfInboxItem::SKIPPED]);

        $this->fakeSf([$this->opp(self::ID1, 'Aヨミ', ['ninzu__c' => 80]), $this->opp(self::ID2, 'Aヨミ', ['ninzu__c' => 80])]);
        $r = SfPull::run();

        $this->assertSame(0, $r['updated']);
        $this->assertSame(50, SfInboxItem::where('sf_opportunity_id', self::ID1)->first()->payload['ninzu__c']);
        $this->assertSame(SfInboxItem::SKIPPED, SfInboxItem::where('sf_opportunity_id', self::ID2)->first()->status);
    }

    public function test_検索文は2月分以降だけ_SFに無い屋内屋外は読まない_商品の番号も取る(): void
    {
        $soql = SfPull::soql(null);
        $this->assertStringContainsString('kaisaibi__c >= 2027-02-01', $soql);
        $this->assertStringNotContainsString('Indoor_Outdoor__c', $soql);
        $this->assertStringContainsString('Product2Id', $soql);
        $this->assertStringContainsString('Owner.Email', $soql);
        $this->assertStringNotContainsString('LastModifiedDate >=', $soql);
    }

    public function test_2回目からは前に読んだ時刻より後だけ_時刻はUTCで比べる(): void
    {
        // 日本時間 11/20 18:00 ＝ UTC 09:00。10分前から読み直す＝08:50Z
        $soql = SfPull::soql(Carbon::parse('2026-11-20 18:00:00', 'Asia/Tokyo')->subMinutes(10));
        $this->assertStringContainsString('LastModifiedDate >= 2026-11-20T08:50:00Z', $soql);

        $this->configure();
        $this->fakeSf([]);
        SfPull::run();
        $this->assertNotNull(Cache::get('sf_pull.last_ok'));
        SfPull::run();
        Http::assertSent(fn ($req) => str_contains($req->url(), '/query') && str_contains(urldecode($req->url()), 'LastModifiedDate >='));
    }

    public function test_SFに入れなかったら失敗と分かり_前に読んだ時刻は進めない(): void
    {
        $this->configure();
        Http::fake(['*/services/oauth2/token' => Http::response(['error' => 'invalid_client'], 400)]);

        $r = SfPull::run();

        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('invalid_client', $r['message']);
        $this->assertStringNotContainsString('test-secret', $r['message']);
        $this->assertNull(Cache::get('sf_pull.last_ok'));
    }

    public function test_続きのページがあれば続きも読む(): void
    {
        $this->configure();
        Http::fake([
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/query/next-1' => Http::response(['done' => true, 'records' => [$this->opp(self::ID2)]]),
            '*/services/data/*/query?*' => Http::response(['done' => false, 'nextRecordsUrl' => '/services/data/v62.0/query/next-1', 'records' => [$this->opp(self::ID1)]]),
        ]);

        $r = SfPull::run();

        $this->assertSame(2, $r['created']);
    }

    public function test_読み取りのエラーには_どの項目が読めないかも出す(): void
    {
        $this->configure();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => Http::response([[
                'errorCode' => 'INVALID_FIELD',
                'message' => "\nSELECT Id, dairiten__r.Name FROM Opportunity\n ^\nERROR at Row:1:Column:12\nDidn't understand relationship 'dairiten__r' in field path. If you are attempting to use a custom relationship, be sure to append the '__r'",
            ]], 400),
        ]);

        $r = SfPull::run(true);
        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('INVALID_FIELD', $r['message']);
        $this->assertStringContainsString("Didn't understand relationship 'dairiten__r'", $r['message']);
        $this->assertStringNotContainsString('SELECT', $r['message']);
    }

    public function test_読めない項目を全部しらべる_1項目ずつ聞いて読めないものをまとめて出す(): void
    {
        $this->configure();
        Http::fake(function (\Illuminate\Http\Client\Request $req) {
            if (str_contains($req->url(), '/oauth2/token')) {
                return Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']);
            }
            $q = urldecode($req->url());
            foreach (['Account.Name' => 'Account', 'dairiten__r.Name' => 'dairiten__r'] as $f => $rel) {
                if (str_contains($q, 'SELECT Id, '.$f.' FROM')) {
                    return Http::response([['errorCode' => 'INVALID_FIELD', 'message' => "Didn't understand relationship '{$rel}' in field path."]], 400);
                }
            }

            return Http::response(['done' => true, 'totalSize' => 0, 'records' => []]);
        });

        $r = collect(SfPull::checkFields());
        $this->assertSame(['Account.Name', 'dairiten__r.Name'], $r->where('ok', false)->pluck('field')->values()->all());
        $this->assertTrue($r->firstWhere('field', 'kaisaibi__c')['ok']);
        $this->assertTrue($r->contains('field', 'OpportunityLineItems.Product2Id'));
        $this->assertSame(0, SfInboxItem::count());   // 読むだけ

        $me = \Database\Factories\PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);
        $this->actingAsPerson($me)->post('/sf-inbox/check-fields')->assertRedirect('/sf-inbox');
        $this->actingAsPerson($me)->get('/sf-inbox')->assertSee('読めない項目：2件')->assertSee('dairiten__r.Name');
    }

    public function test_商談が空なら申込情報から時間_会場_参加人数を埋める_商談にあれば商談が優先(): void
    {
        $apply = ['apply_info__r' => [
            'event_start_time__c' => '13:00:00.000Z', 'event_finish_time__c' => '17時',
            'event_place_name__c' => '大崎ホール', 'event_place_address__c' => '東京都品川区大崎1-1',
            'participants_number__c' => 80,
        ]];
        $p = \App\Support\SfOpportunityMap::preview($this->opp(self::ID1, 'Aヨミ', $apply + ['ninzu__c' => null]));
        $this->assertSame('13:00', $p['event_start_time']);
        $this->assertSame('17:00', $p['event_end_time']);
        $this->assertSame('大崎ホール　東京都品川区大崎1-1', $p['location']);
        $this->assertSame(80, $p['guest_count']);
        $this->assertTrue(collect($p['warnings'])->contains(fn ($w) => str_contains($w, '申込情報から入れました')));

        // 商談に入っていれば商談のまま
        $p = \App\Support\SfOpportunityMap::preview($this->opp(self::ID1, 'Aヨミ', $apply + ['Event_Start_Time__c' => '10:00']));
        $this->assertSame('10:00', $p['event_start_time']);
        $this->assertSame(50, $p['guest_count']);
    }

    public function test_取り込み待ちは確定_AヨミとB_Cヨミのタブに分かれる_はじめは確定_A(): void
    {
        $this->configure();
        $this->fakeSf([
            $this->opp(self::ID1, '受注', ['Name' => '受注の商談']),
            $this->opp(self::ID2, 'Bヨミ', ['Name' => 'Bヨミの商談']),
            $this->opp('006AAAAAAAAAAAAAA3', 'Aヨミ', ['Name' => 'Aヨミの商談']),
        ]);
        SfPull::run();
        $me = \Database\Factories\PersonFactory::new()->manager()->create(['office' => '東京', 'must_onboard' => false]);

        $this->actingAsPerson($me)->get('/sf-inbox?office=all')->assertOk()
            ->assertSee('受注の商談')->assertSee('Aヨミの商談')->assertDontSee('Bヨミの商談')
            ->assertSee('取り込み待ち：確定・Aヨミ（2）', false)->assertSee('取り込み待ち：B・Cヨミ（1）', false);
        $this->actingAsPerson($me)->get('/sf-inbox?office=all&show=waiting_bc')
            ->assertSee('Bヨミの商談')->assertDontSee('受注の商談');
    }

    public function test_並び順は開催日が近い順_空はいちばん下(): void
    {
        $rows = collect([
            ['p' => ['date' => null], 'k' => 'none'],
            ['p' => ['date' => '2027-03-01'], 'k' => 'mar'],
            ['p' => null, 'k' => 'broken'],
            ['p' => ['date' => '2027-02-05'], 'k' => 'feb'],
        ]);
        $this->assertSame(['feb', 'mar', 'none', 'broken'], \App\Support\SfOpportunityMap::sortByEventDate($rows)->pluck('k')->all());
    }

    public function test_SFの担当拠点が空なら営業担当の拠点を使う_担当拠点があればそちら(): void
    {
        \Database\Factories\PersonFactory::new()->create(['email' => 'sales@example.com', 'office' => '名古屋', 'must_onboard' => false]);

        $p = \App\Support\SfOpportunityMap::preview($this->opp(self::ID1));
        $this->assertSame('名古屋', $p['office']);
        $this->assertTrue($p['office_from_sales']);

        $p = \App\Support\SfOpportunityMap::preview($this->opp(self::ID1, 'Aヨミ', ['tantokyoten__c' => '東京オフィス']));
        $this->assertSame('東京', $p['office']);
        $this->assertFalse($p['office_from_sales']);

        // 名簿に無い営業なら今までどおり要確認
        $p = \App\Support\SfOpportunityMap::preview($this->opp(self::ID1, 'Aヨミ', ['Owner' => ['Email' => 'nobody@example.com']]));
        $this->assertNull($p['office']);
    }

    public function test_検索文に申込情報を入れる_権限が無くて失敗したら申込情報なしで読み直す(): void
    {
        $this->assertStringContainsString('apply_info__r.event_start_time__c', SfPull::soql(null));
        $this->assertStringNotContainsString('apply_info__r', SfPull::soql(null, false));

        $this->configure();
        Http::fake([
            '*/services/oauth2/token' => Http::response(['access_token' => 'tok', 'instance_url' => 'https://example.my.salesforce.com']),
            '*/services/data/*' => function ($req) {
                return str_contains(urldecode($req->url()), 'apply_info__r')
                    ? Http::response([['errorCode' => 'INVALID_FIELD', 'message' => "Didn't understand relationship 'apply_info__r'"]], 400)
                    : Http::response(['done' => true, 'totalSize' => 1, 'records' => [$this->opp(self::ID1)]]);
            },
        ]);

        $r = SfPull::run();
        $this->assertSame('ok', $r['status']);
        $this->assertSame(1, $r['created']);
        $this->assertStringContainsString('申込情報は読めませんでした', $r['message']);
    }
}
