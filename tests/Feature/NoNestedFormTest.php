<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 画面のHTMLで <form> を入れ子にしない（2026-12-14 小沼さん）。
 *
 * 【なぜ】ブラウザは入れ子の内側の <form> を無視し、内側の </form> で外側のフォームを閉じてしまう。
 *   すると、それより下の欄は「確定」で送られない。
 *   12/4 に案件編集へ「📁 ドライブのフォルダを作る」（小さなフォーム）を足したら、
 *   開催日・運営人数などが送られず「確定しても保存されない・入力が消える」が 12/14 まで続いた
 *   （ボタンが出る人＝Google連携ずみ・フォルダ未作成の人だけに起きたので気づきにくかった）。
 *
 * 【直し方】中のボタンに form="別フォームのid" を付け、フォーム本体は外に置く。
 * ⚠ このテストを消さない。
 */
class NoNestedFormTest extends TestCase
{
    public function test_no_blade_view_nests_a_form_inside_another(): void
    {
        $bad = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($it as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            // Bladeのコメントと <script> の中（JSの文字列で組み立てるHTML）は数えない
            $src = preg_replace('/\{\{--.*?--\}\}/s', '', $src);
            $src = preg_replace('/<script\b.*?<\/script>/is', '', $src);
            $src = preg_replace('/<style\b.*?<\/style>/is', '', $src);
            $src = preg_replace('/<!--.*?-->/s', '', $src);

            preg_match_all('/<form\b|<\/form>/i', $src, $m, PREG_OFFSET_CAPTURE);
            $depth = 0;
            foreach ($m[0] as [$tag, $pos]) {
                if (strtolower($tag) === '</form>') {
                    $depth = max(0, $depth - 1);
                    continue;
                }
                $depth++;
                if ($depth > 1) {
                    $line = substr_count(substr($src, 0, $pos), "\n") + 1;
                    $bad[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $file->getPathname()).' (コメント・script除去後の '.$line.' 行目あたり)';
                }
            }
        }

        $this->assertSame([], $bad, "フォームの中にフォームがあります（下の欄が送られなくなる）:\n".implode("\n", $bad));
    }
}
