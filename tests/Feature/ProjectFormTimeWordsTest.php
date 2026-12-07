<?php

namespace Tests\Feature;

use App\Models\Project;
use Database\Factories\PersonFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 案件登録・編集の時間の欄に「午前」「午後」などの字も入れられる（2026-12-07 小沼さん）。
 * 時計の形の欄（type=time）だと字が入らず、字の入った案件を開いて保存すると空になっていた。
 */
class ProjectFormTimeWordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_時間の欄は字も入れられる欄になっている(): void
    {
        $html = $this->actingAsPerson(PersonFactory::new()->create(['office' => '東京']))
            ->get('/project-form')->assertOk()->getContent();

        $this->assertStringNotContainsString('name="start_time" type="time"', $html);
        foreach (['start_time', 'end_time', 'staff_meet_time', 'staff_leave_time', 'event_enter_time', 'event_start_time', 'event_end_time'] as $name) {
            $this->assertMatchesRegularExpression('/<input type="text" class="time-in" list="timeWords"[^>]*name="'.$name.'"/u', $html, $name.' が字を入れられる欄になっていない');
        }
        $this->assertStringContainsString('<datalist id="timeWords"><option value="午前"><option value="午後">', $html);
    }

    public function test_午前と午後を保存できる(): void
    {
        $this->actingAsPerson(PersonFactory::new()->create())->post('/project-form', [
            'content_names'    => '水合戦',
            'start_date'       => '2026-09-01',
            'required_count'   => '10',
            'ikusa_count'      => '5',
            'start_time'       => '午前',
            'end_time'         => '17:45',
            'event_start_time' => '午後',
            'intent'           => 'publish',
        ]);

        $p = Project::where('project_name', '水合戦')->first();
        $this->assertSame('午前', $p->start_time);
        $this->assertSame('17:45', $p->end_time);
        $this->assertSame('午後', $p->event_start_time);
    }
}
