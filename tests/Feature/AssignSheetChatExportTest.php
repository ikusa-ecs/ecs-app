<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * アサイン表のカードごとに「💬 コピー」（その案件をチャットワーク用の文章でコピー・2026-12-07 小沼さん）。
 * カードに data-chat（文章のもと）を持たせ、画面の JS で文章にする。
 */
class AssignSheetChatExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_カードごとのコピーボタンと文章のもとが出る(): void
    {
        $date = Carbon::today()->addDays(10)->format('Y-m-d');
        $me = PersonFactory::new()->create(['permission' => 'manager', 'office' => '東京', 'must_onboard' => false]);
        ProjectFactory::new()->create(['office' => '東京', 'start_date' => $date, 'client' => 'テスト商事', 'note' => '駐車場なし', 'sales_owners' => ['営業太郎']]);

        $html = $this->actingAsPerson($me)
            ->get('/assign-sheet?month='.Carbon::parse($date)->format('Y-m'))
            ->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'onclick="ecsCardCopy(this)"'), 'カードごとにコピーのボタンが無い');
        $this->assertMatchesRegularExpression('/data-chat="\{[^"]*テスト商事[^"]*営業太郎[^"]*駐車場なし[^"]*\}"/u', $html);
    }
}
