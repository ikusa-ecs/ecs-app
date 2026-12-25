<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 使い方ガイドの表の行（<tr>）は、必ず <table> の中に置く（2026-12-25 小沼さん）。
 *
 * 【なぜ】ブラウザは表の外の <tr>・<td> を捨てて、文字だけを続けて並べる。
 *   更新履歴の新しい行を <table> より上に足し続けて、12/3〜12/24 の190行が表になっていなかった。
 *
 * 【直し方】新しい行は、更新履歴の見出し行（日付／変わったこと）のすぐ下に足す。
 * ⚠ このテストを消さない。
 */
class GuideHistoryTableTest extends TestCase
{
    public function test_ガイドの表の行はすべて表の中にある(): void
    {
        foreach (['guide', 'guide_staff'] as $view) {
            $src = file_get_contents(resource_path("views/{$view}.blade.php"));
            $src = preg_replace('/\{\{--.*?--\}\}/s', '', $src);
            $src = preg_replace('/<!--.*?-->/s', '', $src);

            preg_match_all('/<table\b|<\/table>|<tr\b/i', $src, $m, PREG_OFFSET_CAPTURE);
            $this->assertNotEmpty($m[0], "{$view} に表が見つからない");

            $depth = 0;
            $outside = [];
            foreach ($m[0] as [$tag, $pos]) {
                $tag = strtolower($tag);
                if ($tag === '<table') {
                    $depth++;
                } elseif ($tag === '</table>') {
                    $depth--;
                    $this->assertGreaterThanOrEqual(0, $depth, "{$view}：</table> が多い（".(substr_count($src, "\n", 0, $pos) + 1).'行目あたり）');
                } elseif ($depth === 0) {
                    $outside[] = mb_substr(strip_tags(substr($src, $pos, 300)), 0, 40);
                }
            }

            $this->assertSame([], $outside, "{$view}：<table> の外に行がある");
            $this->assertSame(0, $depth, "{$view}：<table> が閉じていない");
        }
    }
}
