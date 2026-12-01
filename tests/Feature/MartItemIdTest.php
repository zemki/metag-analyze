<?php

namespace Tests\Feature;

use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Each question stores its item number (`item_id`), which the app receives
 * as itemId. Questions saved before the column existed get the number the
 * app already knew them by: their place + 1. The MART connection is rolled
 * back too, so nothing stays behind.
 */
class MartItemIdTest extends TestCase
{
    private MartSchedule $schedule;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->schedule = MartSchedule::create([
            'mart_project_id' => MartProject::firstOrCreate(['main_project_id' => $this->project->id])->id,
            'questionnaire_id' => $this->project->id * 1000 + 800,
            'name' => 'Item IDs',
            'type' => 'single',
            'timing_config' => ['start_date_time' => ['date' => '2025-01-01', 'time' => '09:00']],
            'notification_config' => [],
        ]);
    }

    /** @test */
    public function a_first_question_gets_item_id_one()
    {
        $this->assertSame(1, $this->question(1)->item_id);
    }

    /** @test */
    public function a_new_question_gets_the_highest_item_id_plus_one()
    {
        $this->question(1, ['item_id' => 7]);

        $this->assertSame(8, $this->question(2)->item_id);
    }

    /** @test */
    public function a_question_keeps_an_item_id_it_is_given()
    {
        $this->assertSame(5, $this->question(1, ['item_id' => 5])->item_id);
    }

    /** @test */
    public function a_question_after_item_999_is_not_created()
    {
        $this->question(1, ['item_id' => 999]);

        $this->expectException(\RuntimeException::class);

        $this->question(2);
    }

    /** @test */
    public function item_ids_count_per_questionnaire()
    {
        $this->question(1, ['item_id' => 9]);
        $other = MartSchedule::create([...$this->schedule->only(['mart_project_id', 'name', 'type', 'timing_config', 'notification_config']), 'questionnaire_id' => $this->schedule->questionnaire_id + 1]);

        $this->assertSame(1, $this->question(1, ['schedule_id' => $other->id])->item_id);
    }

    /**
     * Rows from before the column: the backfill numbers them in position
     * order, display items included, as the app numbered them.
     *
     * @test
     */
    public function the_backfill_numbers_saved_questions_by_their_place()
    {
        foreach ([3 => 'third', 1 => 'first', 2 => 'second'] as $position => $text) {
            DB::connection('mart')->table('mart_questions')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'schedule_id' => $this->schedule->id,
                'position' => $position,
                'text' => $text,
                'type' => $position === 2 ? 'display' : 'text',
                'is_mandatory' => false,
                'version' => 1,
            ]);
        }

        $this->migration()->fillItemIds();

        $this->assertSame(
            ['first' => 1, 'second' => 2, 'third' => 3],
            MartQuestion::where('schedule_id', $this->schedule->id)->pluck('item_id', 'text')->all(),
        );
    }

    private function question(int $position, array $attributes = []): MartQuestion
    {
        return MartQuestion::create([
            'schedule_id' => $this->schedule->id,
            'position' => $position,
            'text' => "Question {$position}",
            'type' => 'text',
            'config' => [],
            'is_mandatory' => true,
            'version' => 1,
            ...$attributes,
        ])->fresh();
    }

    private function migration(): object
    {
        return require database_path('migrations/mart/2026_11_30_000001_add_item_id_to_mart_questions.php');
    }
}
