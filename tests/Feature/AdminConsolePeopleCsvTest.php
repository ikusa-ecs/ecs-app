<?php

namespace Tests\Feature;

use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 名簿のCSV書き出し（2026-12-02 小沼さん）。正本＝AdminConsoleController::exportPeopleCsv。
 *  ・Administratorだけ（管理者・社員・スタッフは見られない）
 *  ・先頭6列は駐車場アプリの「社員リスト」と同じ並び
 *  ・はじめは社員だけ・在籍だけ／スタッフ・全員も選べる
 */
class AdminConsolePeopleCsvTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $over): \App\Models\Person
    {
        return PersonFactory::new()->create($over + ['role' => 'employee', 'permission' => 'employee', 'office' => '東京', 'must_onboard' => false, 'active' => true]);
    }

    public function test_Administratorだけが書き出せる(): void
    {
        foreach (['manager', 'employee'] as $perm) {
            $res = $this->actingAsPerson($this->person(['permission' => $perm]))->get('/admin-console/people.csv');
            $this->assertNotSame(200, $res->getStatusCode(), $perm.' は書き出せない');
        }
        $staff = $this->person(['role' => 'staff', 'permission' => 'staff']);
        $this->assertNotSame(200, $this->actingAsPerson($staff)->get('/admin-console/people.csv')->getStatusCode());

        $this->actingAsPerson($this->person(['permission' => 'admin']))->get('/admin-console')->assertOk()->assertSee('/admin-console/people.csv', false);
    }

    public function test_社員リストと同じ並びで_はじめは在籍の社員だけ(): void
    {
        $me = $this->person(['id' => 'E-001', 'name' => '小沼 智絵美', 'email' => 'onuma@example.com', 'permission' => 'admin']);
        $this->person(['id' => 'E-002', 'name' => '退職 太郎', 'active' => false]);
        $this->person(['id' => 'S-001', 'name' => 'スタッフ 花子', 'role' => 'staff', 'permission' => 'staff']);

        $csv = $this->actingAsPerson($me)->get('/admin-console/people.csv')->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'Excelで化けないようBOM付き');
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)))));
        $this->assertSame(['名前', '名字', 'メール', 'LINEユーザーID', 'ECSの社員ID', '車両管理担当'], array_slice($lines[0], 0, 6));
        $this->assertCount(2, $lines, '見出し＋在籍の社員1人だけ');
        $this->assertSame(['小沼 智絵美', '小沼', 'onuma@example.com', '', 'E-001', ''], array_slice($lines[1], 0, 6));

        $all = $this->actingAsPerson($me)->get('/admin-console/people.csv?who=all&retired=1')->getContent();
        foreach (['E-002', 'S-001'] as $id) {
            $this->assertStringContainsString($id, $all);
        }
        $staffOnly = $this->actingAsPerson($me)->get('/admin-console/people.csv?who=staff')->getContent();
        $this->assertStringContainsString('S-001', $staffOnly);
        $this->assertStringNotContainsString('E-001', $staffOnly);
    }
}
