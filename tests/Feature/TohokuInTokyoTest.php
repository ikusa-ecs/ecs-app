<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\Project;
use App\Support\OfficeScope;
use Database\Factories\PersonFactory;
use Database\Factories\ProjectFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 東北は東京の一部（2026-12-18 小沼さん決定・正本 OfficeScope::INCLUDES）。
 * 名札（office＝東北）は残し、「東京」でしぼったら東北の案件・人も出す。「東北」でしぼれば東北だけ。
 */
class TohokuInTokyoTest extends TestCase
{
    use RefreshDatabase;

    public function test_東京でしぼると東北の案件と人も出る_東北でしぼると東北だけ(): void
    {
        $tokyo = ProjectFactory::new()->create(['office' => '東京']);
        $tohoku = ProjectFactory::new()->create(['office' => '東北']);
        $osaka = ProjectFactory::new()->create(['office' => '大阪']);

        $ids = fn (?string $o) => OfficeScope::applyToProjects(Project::query(), $o)->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$tokyo->id, $tohoku->id])->sort()->values()->all(), $ids('東京'));
        $this->assertSame([$tohoku->id], $ids('東北'));
        $this->assertNotContains($osaka->id, $ids('東京'));

        $this->assertTrue(OfficeScope::belongsTo($tohoku, '東京'));
        $this->assertFalse(OfficeScope::belongsTo($tokyo, '東北'));

        $pT = PersonFactory::new()->create(['office' => '東京']);
        $pH = PersonFactory::new()->create(['office' => '東北']);
        $people = OfficeScope::applyToPeople(Person::query(), '東京')->pluck('id')->all();
        $this->assertContains($pH->id, $people);
        $this->assertNotContains($pT->id, OfficeScope::applyToPeople(Person::query(), '東北')->pluck('id')->all());
        $this->assertTrue(OfficeScope::personIn($pH, '東京'));
        $this->assertFalse(OfficeScope::personIn($pT, '東北'));
        $this->assertSame('東京', OfficeScope::groupOf('東北'));
        $this->assertSame('大阪', OfficeScope::groupOf('大阪'));
    }

    public function test_東京の社員の日別ボードに東北の案件が出る(): void
    {
        $emp = PersonFactory::new()->create(['office' => '東京']);
        $day = Carbon::today()->addDays(3)->format('Y-m-d');
        $tohoku = ProjectFactory::new()->create(['office' => '東北', 'start_date' => $day]);

        $data = $this->actingAsPerson($emp)->get('/assign')->assertOk()->original->getData();
        $this->assertContains($tohoku->id, collect($data['boardCases'])->pluck('id')->all());
    }
}
