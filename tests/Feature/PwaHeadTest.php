<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * スマホの「ホーム画面に追加」（2026-12-03 小沼さん）。
 * ⚠ <head> を持つ画面を足したら、ここの一覧にも足す（読み込み忘れ＝その画面から追加するとアイコンが出ない）。
 */
class PwaHeadTest extends TestCase
{
    /** ガイド2枚は頭全体が verbatim の中なので入れない（入れても Blade が読まない）。
     *  請求書PDFのひな形（pdf/staff_invoice_pdf・dompdf が読む＝画面ではない・2026-12-09 小沼さん）も入れない。 */
    private const NOT_HERE = ['guide.blade.php', 'guide_staff.blade.php', 'staff_invoice_pdf.blade.php'];

    public function test_every_page_with_head_includes_pwa_partial(): void
    {
        $missing = [];
        $dir = resource_path('views');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
        foreach ($it as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php') || in_array($file->getFilename(), self::NOT_HERE, true)) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            if (str_contains($src, '<head') && ! str_contains($src, "@include('partials.pwa_head')")) {
                $missing[] = str_replace($dir, '', $file->getPathname());
            }
        }
        $this->assertSame([], $missing, '<head> があるのにホーム画面用の読み込みが無い画面');
    }

    public function test_manifest_and_icons_exist(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/', $m['start_url']);
        foreach ($m['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('pwa/apple-touch-icon.png'));
    }

    public function test_login_page_has_manifest_link(): void
    {
        $this->get('/')->assertOk()->assertSee('rel="manifest"', false)->assertSee('apple-touch-icon', false);
    }
}
