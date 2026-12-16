<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Support\ImportContents;
use App\Support\PersonLookup;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 大阪のアサイン表の書き方に合わせた照合（2026-12-16 小沼さん）。
 *  ・社員の名前の頭に「【社】」→ 照合では外す（名簿の名前は変えない）。
 *  ・「塩崎」と「塩﨑」のような異体字は同じ人。
 *  ・コンテンツの頭の「【リアル】」「【オンライン】」は実施形態の印＝外して台帳と比べる。
 */
class OsakaSheetNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_shain_mark_and_variant_kanji_are_matched(): void
    {
        $yamada = PersonFactory::new()->create(['name' => '山田 桜']);
        $shio = PersonFactory::new()->create(['name' => '塩﨑 陽矢']);
        $index = PersonLookup::index();

        $this->assertSame([$yamada->id], PersonLookup::resolveNames('【社】山田 桜', $index)['ids']);
        $this->assertSame([$shio->id], PersonLookup::resolveNames('【社】塩崎 陽矢', $index)['ids']);
        $this->assertSame('山田 桜', PersonLookup::displayName('【社】山田 桜'), '登録する名前にも【社】は残さない');
    }

    public function test_nickname_in_sheet_is_matched(): void
    {
        $tamako = PersonFactory::new()->create(['name' => '小山内 潤子']);
        $index = PersonLookup::index();

        $ikeda = PersonFactory::new()->create(['name' => '池田昌広']);
        $index = PersonLookup::index();
        $this->assertSame([$tamako->id], PersonLookup::resolveNames('【社】たまこ', $index)['ids']);
        $this->assertSame([$tamako->id], PersonLookup::resolveNames('【社】JJ', $index)['ids']);
        $this->assertSame([$tamako->id], PersonLookup::resolveNames('ＪＪ', $index)['ids']);
        $this->assertSame([$ikeda->id], PersonLookup::resolveNames('池田 まさひろ', $index)['ids']);
        $this->assertSame([$ikeda->id], PersonLookup::resolveNames('池田まさひろ', $index)['ids']);

        $adachi = PersonFactory::new()->create(['name' => '足立 芽衣']);
        $index = PersonLookup::index();
        $this->assertSame([$adachi->id], PersonLookup::resolveNames('【社】足立 芽生', $index)['ids'], '表の書き違い（芽生）でも名簿の足立 芽衣さんになる');
    }

    public function test_format_mark_is_removed_before_matching_content(): void
    {
        Content::create(['id' => 'CT-1', 'content_name' => 'チャンバラ合戦', 'active' => true]);
        $c = new ImportContents;

        $this->assertSame(['CT-1'], $c->resolve('【リアル】チャンバラ合戦')['ids']);
        $this->assertSame(['CT-1'], $c->resolve('【オンライン】 チャンバラ合戦')['ids']);
        $this->assertSame(['【社内】チャンバラ'], $c->resolve('【社内】チャンバラ')['unknown'], '実施形態以外の【】は外さない');
    }
}
