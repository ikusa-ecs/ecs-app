<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Person;
use App\Support\ContentGenre;
use App\Support\ContentOverlap;
use App\Support\GoodsMaster;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 物品マスタ（GoodsMaster）と、「コンテンツのかぶり」の「同じ物品を使う（別のコンテンツ）」（2026-12-14 小沼さん）。
 */
class GoodsOverlapTest extends TestCase
{
    use RefreshDatabase;

    private const YM = '2027-03';

    protected function setUp(): void
    {
        parent::setUp();
        Content::create(['id' => 'CT-900', 'content_name' => 'テスト合戦']);
        Content::create(['id' => 'CT-901', 'content_name' => 'べつの合戦']);
        Content::create(['id' => 'CT-902', 'content_name' => '物のない謎']);
    }

    protected function tearDown(): void
    {
        GoodsMaster::fake(null);
        parent::tearDown();
    }

    private function fakeGoods(): void
    {
        GoodsMaster::fake([
            'テスト合戦_東' => [['合戦', '刀', '固定'], ['音響', 'マイク', ''], ['大道具', '椅子', '']],
            'テスト合戦_西' => [['戦場', '陣羽織 赤', '']],
            'べつの合戦' => [['戦場', '刀', ''], ['戦場', '陣羽織赤', ''], ['音響', 'マイク', '']],
            '物のない謎' => [['音響', 'マイク', ''], ['大道具', '椅子', ''], ['謎', '【todo】あとで書く', '']],
        ]);
    }

    private function emp(): Person
    {
        return PersonFactory::new()->create(['permission' => 'employee', 'office' => '東京', 'must_onboard' => false]);
    }

    private function mk(string $client, string $date, array $ids, array $extra = [])
    {
        return ProjectFactory::new()->create(array_merge([
            'office' => '東京', 'client' => $client, 'project_name' => $client.'の案件',
            'content_ids' => $ids, 'start_date' => $date,
        ], $extra));
    }

    private function goodsGroups(Person $me, string $qs = ''): array
    {
        $s = $this->actingAsPerson($me)->get('/content-overlap?month='.self::YM.$qs)->assertOk()->original->getData()['sections'];
        $out = [];
        foreach ($s as $sec) {
            foreach ($sec['groups'] as $g) {
                if ($g['kind'] === 'goods') {
                    $out[] = $g;
                }
            }
        }

        return $out;
    }

    // ---- 物品マスタの読み込み・しぼり方 ----

    public function test_しぼり方_区分_どこにでもある物_todo_東西はまとめる(): void
    {
        $this->assertFalse(GoodsMaster::counts('音響', 'マイク'));
        $this->assertFalse(GoodsMaster::counts('D準備物', '刀'));          // 「D準備」で始まる区分
        $this->assertFalse(GoodsMaster::counts('大道具', '胡座椅子'));
        $this->assertFalse(GoodsMaster::counts('大道具', 'HDMIケーブル'));
        $this->assertFalse(GoodsMaster::counts('運営', 'Wクリップバインダー'));
        $this->assertFalse(GoodsMaster::counts('謎', '【todo】あとで書く'));
        $this->assertTrue(GoodsMaster::counts('合戦', '刀'));

        $this->fakeGoods();
        $g = GoodsMaster::goodsFor('テスト合戦');
        $this->assertSame(['刀', '陣羽織 赤'], array_values($g));   // 東の刀＋西の陣羽織（椅子・マイクは外す）
        $this->assertSame([], GoodsMaster::goodsFor('物のない謎'));
        $this->assertSame(GoodsMaster::key('のぼり土台'), GoodsMaster::key('のぼり　土台'));   // 空白は無視
    }

    public function test_本物のデータを読める_城攻めとチャンバラは刀がかぶる(): void
    {
        $tabs = GoodsMaster::tabs();
        $this->assertGreaterThanOrEqual(70, count($tabs));
        $this->assertGreaterThan(100, GoodsMaster::countedTotal());
        $shared = array_intersect_key(GoodsMaster::goodsFor('城攻め'), GoodsMaster::goodsFor('チャンバラ'));
        $this->assertArrayHasKey(GoodsMaster::key('刀'), $shared);
        // 音響・椅子は数えない
        foreach (GoodsMaster::byContent() as $goods) {
            foreach ($goods as $k => $name) {
                $this->assertStringNotContainsString('椅子', $name);
                $this->assertStringNotContainsString('バインダー', $name);
            }
        }
    }

    public function test_タブとコンテンツの対応_東西と別名を結ぶ_結べないタブは報告に出る(): void
    {
        $prod = array_map(fn ($v) => $v[0], ContentGenre::INITIAL);
        $r = GoodsMaster::linkReport($prod);
        $this->assertSame(['チャンバラ'], $r['linked']['チャンバラ合戦_企業_東'] ?? null);
        $this->assertSame(['城攻め'], $r['linked']['城攻め_西'] ?? null);
        $this->assertSame(['会議室'], $r['linked']['ある会議'] ?? null);
        $this->assertSame(['25HUNT'], $r['linked']['25hunt'] ?? null);   // 大文字小文字は無視
        $this->assertContains('PLAYBOSAI', $r['unlinked']);
    }

    public function test_かぶり確認で外すになった物は数えず_ケルヒャーとテントは数える(): void
    {
        foreach (['コーン', '空コンテナ', 'ブロワー（電池式）', 'うちわキット', '色のぼり'] as $item) {
            $this->assertFalse(GoodsMaster::counts('大道具', $item), $item);
        }
        foreach (['ケルヒャー', 'テント', 'IKUSAテント', '刀'] as $item) {
            $this->assertTrue(GoodsMaster::counts('大道具', $item), $item);
        }
    }

    public function test_消耗品とのぼり棒・土台は数えない(): void
    {
        foreach (['延長コード', 'ドラムリール', '複数電源タップ（orタコ足）', 'のぼり棒', 'のぼり土台', 'のぼり棒（防災H用）', 'プラスチックスプーン', '割り箸', 'プラスチックコップ', 'ノンアルコールウェットティッシュ', '電池セット（単1、単2、単3）', '氷', 'のり'] as $item) {
            $this->assertFalse(GoodsMaster::counts('大道具', $item), $item);
        }
        // 言葉が似ていても道具は数える（懐中電灯・色のぼり・シール入れのケース）
        foreach (['命バンド', 'シール入れのケース', '刀'] as $item) {
            $this->assertTrue(GoodsMaster::counts('大道具', $item), $item);
        }
    }

    // ---- 別のコンテンツの物品かぶり ----

    public function test_別のコンテンツでも同じ物品なら出る_物品名を並べる(): void
    {
        $this->fakeGoods();
        $this->mk('刀A社', '2027-03-14', ['CT-900']);
        $this->mk('刀B社', '2027-03-16', ['CT-901']);

        $gs = $this->goodsGroups($this->emp());
        $this->assertCount(1, $gs);
        $this->assertSame('べつの合戦 × テスト合戦', $gs[0]['label']);   // 名前の順
        $this->assertSame(['刀', '陣羽織 赤'], $gs[0]['goods']);
        $this->assertSame(2, $gs[0]['count']);
        $this->assertTrue($gs[0]['inner']);

        $html = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->getContent();
        // 2026-12-15：同じページの別タブ「同じ物品・別のコンテンツ」に出す。どれとどれがかぶるかを言葉で出す。
        $this->assertStringContainsString('同じ物品・別のコンテンツ（', $html);
        $this->assertStringContainsString('は、同じ物品を使います', $html);
        $this->assertStringContainsString('かぶる物品（2点）：', $html);
        $this->assertStringContainsString('刀・陣羽織 赤', $html);
    }

    public function test_数えない物品だけ同じならかぶらない_幅の外もかぶらない(): void
    {
        $this->fakeGoods();
        $this->mk('マイクA社', '2027-03-14', ['CT-900']);
        $this->mk('マイクB社', '2027-03-14', ['CT-902']);   // マイク・椅子だけ同じ
        $this->mk('遠いC社', '2027-03-25', ['CT-901']);      // 刀は同じだが11日差
        $this->assertSame([], $this->goodsGroups($this->emp()));
    }

    public function test_同じ会社どうし_同じコンテンツを使う案件どうしは物品のほうに出さない(): void
    {
        $this->fakeGoods();
        $this->mk('同じ社', '2027-03-14', ['CT-900']);
        $this->mk('同じ社', '2027-03-15', ['CT-901']);
        $this->assertSame([], $this->goodsGroups($this->emp()));

        // 両方のコンテンツを使う案件と、片方を使う案件＝同じコンテンツのかぶりで出るので物品のほうには出さない
        $this->mk('両方社', '2027-03-20', ['CT-900', 'CT-901']);
        $this->mk('片方社', '2027-03-21', ['CT-900']);
        $this->assertSame([], $this->goodsGroups($this->emp()));
    }

    public function test_同じ日だけに切り替えると2日差は出ない(): void
    {
        $this->fakeGoods();
        $this->mk('刀A社', '2027-03-14', ['CT-900']);
        $this->mk('刀B社', '2027-03-16', ['CT-901']);
        $this->assertSame([], $this->goodsGroups($this->emp(), '&span=1'));
    }

    // ---- なかま（GROUPS）は名前で ----

    public function test_なかまは名前で決める_IDの中身がちがっても大丈夫(): void
    {
        $this->assertSame('運動会', ContentOverlap::groupOf('戦国運動会'));
        $this->assertSame('運動会', ContentOverlap::groupOf('NEW 運動会'));
        $this->assertNull(ContentOverlap::groupOf('会議室'));

        // 本番のように CT-001 が「会議室」でも、運動会のなかまにはならない
        Content::create(['id' => 'CT-001', 'content_name' => '会議室']);
        Content::create(['id' => 'CT-112', 'content_name' => '運動会']);
        $this->mk('会議A社', '2027-03-14', ['CT-001']);
        $this->mk('運動B社', '2027-03-14', ['CT-112']);
        $s = $this->actingAsPerson($this->emp())->get('/content-overlap?month='.self::YM)->original->getData()['sections'];
        $this->assertSame([], array_values(array_filter($s[0]['groups'] ?? [], fn ($g) => $g['kind'] === 'content')));
    }
}
