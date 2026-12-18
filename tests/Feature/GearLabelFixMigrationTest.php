<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 2026-12-18 水内さんの不具合報告：東京の台帳を戻したときに結ぶ名前が前の名前（SANWA・クラシックプロ）になり、
 * 「不要（サンワ）」と出る・書き戻しで「サンワ1号+SANWA1号」と二重になった。その片づけの migration を見る。
 */
class GearLabelFixMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_18_000003_fix_gear_option_labels_after_restore.php');
    }

    public function test_二重になった欄を片づける(): void
    {
        $m = $this->migration();
        $cases = [
            'サンワ1号+SANWA1号' => 'サンワ1号',
            'サンワ1号・3号・YAMAHA+SANWA1号・3号' => 'サンワ1号・3号・YAMAHA',
            'CLASSIC PRO小+クラシックプロ小・TOA' => 'CLASSIC PRO小・TOA',
            '会場音響+サンワ1号+SANWA1号' => '会場音響+サンワ1号',
            '会場音響+CLASSIC PRO中2号+クラシックプロ中2号' => '会場音響+CLASSIC PRO中2号',
            '不要+SANWA2号' => '不要+サンワ2号',
            'SANWA3号・CUBE' => 'サンワ3号・CUBE',
            'SANWA' => 'サンワ',
            'サンワ1号' => 'サンワ1号',
            '会場音響+TOA' => '会場音響+TOA',
        ];
        foreach ($cases as $in => $want) {
            $this->assertSame($want, $m::repair($in), $in);
        }
    }

    public function test_台帳の結ぶ名前と案件の欄を直す(): void
    {
        $rows = [
            ['【1号】東京サンワ', 'audio', 'SANWA', 'c1'],
            ['東京CLASSIC PRO小', 'audio', 'クラシックプロ小', 'c2'],
            ['東京YAMAHA', 'audio', null, 'c3'],
            ['【1号】東京IKUSAカー', 'vehicle', 'IKUSAカー', 'c4'],
        ];
        foreach ($rows as $i => [$label, $kind, $opt, $cal]) {
            DB::table('gear_calendars')->insert(['office' => '東京', 'kind' => $kind, 'label' => $label, 'option_label' => $opt,
                'calendar_id' => $cal, 'sort' => $i, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $p = \Database\Factories\ProjectFactory::new()->create(['audio_equipment' => 'サンワ1号+SANWA1号']);

        $this->migration()->up();

        $this->assertSame(['サンワ', 'CLASSIC PRO小', 'YAMAHA', 'IKUSAカー'],
            DB::table('gear_calendars')->whereIn('calendar_id', ['c1', 'c2', 'c3', 'c4'])->orderBy('sort')->pluck('option_label')->all());
        // 全部の migration のあと（＝本番と同じ順）でも、台帳に前の名前は残らない。
        $this->assertSame(0, DB::table('gear_calendars')->whereIn('option_label', ['SANWA', 'クラシックプロ大', 'クラシックプロ中', 'クラシックプロ小'])->count());
        $this->assertSame('サンワ1号', DB::table('projects')->where('id', $p->id)->value('audio_equipment'));
    }
}
