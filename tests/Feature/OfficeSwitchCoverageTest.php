<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Person;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 「表示する拠点」のボタンが、拠点で見分ける画面すべてに付いていること。
 *
 * ⚠ 2026-09-15 baba指摘＝6つの画面だけ切替が無く、
 *   管理者でも自分の拠点に固定されたまま（URLに手で ?office=all と書くしかなかった）。
 *   画面を増やしたときに付け忘れると同じことが起きるので、ここで見張る。
 *
 * ⚠ 切替ボタンは管理者・Administrator にだけ出る（一般社員・スタッフは自拠点で固定）。
 *   これは以前からの決まりで、この見張りでは変えていない。
 */
class OfficeSwitchCoverageTest extends TestCase
{
    use RefreshDatabase;

    /** 拠点の切替が要る画面。⚠ 拠点で見分ける画面を足したら、ここにも1行足す。 */
    private const SCREENS = [
        '/projects',            // 案件一覧
        '/assign',              // 日別ボード
        '/assign-sheet',        // アサイン表
        '/assign-dashboard',    // アサインダッシュボード（2026-09-15 に追加）
        '/dispatch-list',       // 派遣一覧（2026-09-15 に追加）
        '/experience',          // 経験回数（2026-09-15 に追加）
        '/assign-wishlist',     // スタッフ集計＝希望まとめ（2026-09-15 に追加）
        '/paper-stock',         // 謎解きの紙 在庫（2026-09-15 に追加）
        '/active-bonus',        // アクティブスタッフ増加計画（2026-09-17 に追加）
        '/broadcast-list',      // 配信・中継案件一覧（2026-09-18 に追加・FB No.21）
        '/rookies',             // 新人（2026-10-09 に追加）
        '/past-projects',       // 過去案件（2026-10-09 に追加）
        '/staff-invoice-check', // スタッフ別アサイン（請求書チェック）（2026-10-13 に追加）
        '/employee-assignments', // 社員別アサイン一覧（2026-10-13 に追加）
        '/sizes',               // サイズ一覧（2026-11-02 に追加）
        '/sf-inbox',            // Salesforce受信箱（2026-11-20 に追加）
        '/assign-detail',       // 案件別アサイン（案件を選ぶ）（2026-11-25 に追加・FB No.32）
        '/project-history',     // 案件の編集履歴（2026-11-25 に追加・小沼さん「拠点ごとに編集履歴もわかるように」）
        '/person-history',      // 人の情報の編集履歴（2026-12-17 に追加）
        '/calendar-unregistered', // カレンダー未登録の案件（2026-12-01 に追加・FB No.33）
        '/calendar-registered',   // カレンダー登録済みの案件（2026-12-01 に追加）
        '/admin-console',         // Administrator（権限の変更）（2026-12-02 に追加・小沼さん「全拠点と拠点ごとを選べるように」）
        '/gear',                  // 車・音響機材の空き一覧（2026-12-02 に追加）
        '/content-overlap',       // コンテンツのかぶり（2026-12-10 に追加）
        '/diff-check',            // 差分チェック（2026-12-17 に追加）
    ];

    private function admin(): Person
    {
        return PersonFactory::new()->create([
            'id' => 'E-001', 'name' => '管理者', 'permission' => 'admin',
            'office' => '東京', 'must_onboard' => false,
        ]);
    }

    public function test_拠点の切替ボタンが出ている(): void
    {
        $me = $this->admin();

        foreach (self::SCREENS as $url) {
            $this->actingAsPerson($me)->get($url)
                ->assertOk()
                ->assertSee('表示する拠点', false, "{$url} に拠点の切替ボタンがありません");
        }
    }

    /**
     * 2026-09-15 に足した5画面は、絞った拠点を officeScope という名前で画面に渡す。
     * ⚠ 前からある画面（案件一覧・日別ボード・アサイン表）は渡し方の名前が違うので、ここでは見ない。
     */
    private const NEW_SCREENS = [
        '/assign-dashboard',
        '/dispatch-list',
        '/experience',
        '/assign-wishlist',
        '/paper-stock',
        '/broadcast-list',
        '/past-projects',
        '/sf-inbox',
    ];

    public function test_全拠点はoffice_allで指定する(): void
    {
        $me = $this->admin();

        foreach (self::NEW_SCREENS as $url) {
            // ⚠ 「全拠点」は空文字にしない（リンクを組み立てるときに消えて自拠点に戻るため）。
            $this->actingAsPerson($me)->get($url.'?office=all')
                ->assertOk()
                ->assertViewHas('officeScope', null, "{$url} が ?office=all を見ていません");
        }
    }

    public function test_はじめは自分の拠点で開く(): void
    {
        $me = $this->admin();

        foreach (self::NEW_SCREENS as $url) {
            $this->actingAsPerson($me)->get($url)
                ->assertOk()
                ->assertViewHas('officeScope', '東京', "{$url} が自分の拠点で開いていません");
        }
    }

    /**
     * 紙の在庫は拠点ごと（2026-10-15〜）。
     * 拠点を選ぶ＝その拠点の入庫数を直せる／全拠点＝コンテンツ×拠点を見比べるだけ（どの拠点の紙か決まらないので保存しない）。
     */
    public function test_紙の在庫は拠点を選ぶと入庫数を直せる_全拠点は見るだけ(): void
    {
        $me = $this->admin();
        // 紙が必要なコンテンツが1つも無いと表そのものが出ないので、1つ用意する。
        Content::create(['id' => 'CT-PAPER', 'content_name' => '謎解きテスト', 'needs_paper' => true]);

        $this->actingAsPerson($me)->get('/paper-stock')
            ->assertOk()
            ->assertViewHas('showStockCols', true)
            ->assertSee('入庫数を保存');

        $this->actingAsPerson($me)->get('/paper-stock?office=all')
            ->assertOk()
            ->assertViewHas('showStockCols', false)
            ->assertSee('コンテンツ × 拠点')
            ->assertDontSee('入庫数を保存');

        // 保存は選んだ拠点のぶんとして残る。空欄は保存しない（未入力と0部を分ける）。
        $this->actingAsPerson($me)->post('/paper-stock/receipts', [
            'office' => '名古屋', 'received' => ['CT-PAPER' => '250'],
        ])->assertRedirect('/paper-stock?office='.urlencode('名古屋'));
        $this->assertDatabaseHas('content_paper_stocks', ['content_id' => 'CT-PAPER', 'office' => '名古屋', 'received_count' => 250]);

        $this->actingAsPerson($me)->post('/paper-stock/receipts', ['office' => 'all', 'received' => ['CT-PAPER' => '9']]);
        $this->assertDatabaseCount('content_paper_stocks', 1);
    }
}
