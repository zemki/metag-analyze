<?php

namespace Tests\Feature;

use App\Mart\MartCaseSchedule;
use App\Mart\MartProject;
use App\Mart\MartSchedule;
use Carbon\Carbon;
use Tests\TestCase;

class MartStartOnFirstLoginTest extends TestCase
{
    protected $martProject;

    protected function setUp(): void
    {
        parent::setUp();

        // Update existing project with MART configuration
        $this->project->update([
            'name' => 'Test MART Project',
            'inputs' => json_encode([
                ['type' => 'mart', 'name' => 'MART Configuration'],
            ]),
        ]);

        // Get or create MART project (MART DB doesn't rollback between tests)
        $this->martProject = MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    /** @test */
    public function it_allows_start_on_first_login_for_repeating_questionnaire()
    {
        $this->actingAs($this->user);

        $questionnaireId = time() % 100000 + 5000;

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => $questionnaireId,
            'name' => 'Repeating with Start on Login',
            'type' => 'repeating',
            'start_on_first_login' => true,
            'start_hours_after_login' => 3,
            'use_dynamic_end_date' => true,
            'daily_start_time' => '09:00',
            'daily_end_time' => '21:00',
            'daily_interval_duration' => 2,
            'max_daily_submits' => 3,
            'max_total_submits' => 21,
            'show_progress_bar' => true,
            'show_notifications' => false,
            'questions' => [
                [
                    'text' => 'Test question',
                    'type' => 'text',
                    'mandatory' => true,
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $schedule = MartSchedule::find($response->json('schedule.id'));

        $this->assertTrue($schedule->timing_config['start_on_first_login']);
        $this->assertSame(3, $schedule->timing_config['start_hours_after_login']);
    }

    /** @test */
    public function it_allows_start_on_first_login_for_single_questionnaire()
    {
        $this->actingAs($this->user);

        $questionnaireId = time() % 100000 + 6000;

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => $questionnaireId,
            'name' => 'Single with Start on Login',
            'type' => 'single',
            'start_on_first_login' => true,
            'show_progress_bar' => true,
            'show_notifications' => false,
            'questions' => [
                [
                    'text' => 'Test question',
                    'type' => 'text',
                    'mandatory' => true,
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        // Verify the flag was saved
        $responseData = $response->json();
        $schedule = MartSchedule::find($responseData['schedule']['id']);

        $this->assertTrue($schedule->timing_config['start_on_first_login']);
    }

    /** @test */
    public function it_allows_updating_repeating_questionnaire_with_start_on_first_login()
    {
        $this->actingAs($this->user);

        $schedule = MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => time() % 100000 + 7000,
            'name' => 'Repeating Questionnaire',
            'type' => 'repeating',
            'timing_config' => [
                'start_date_time' => ['date' => '2025-01-01', 'time' => '09:00'],
                'end_date_time' => ['date' => '2025-12-31', 'time' => '21:00'],
                'start_on_first_login' => false,
            ],
            'notification_config' => [
                'show_notifications' => false,
            ],
        ]);

        $response = $this->putJson("/questionnaires/{$schedule->id}/questions", [
            'start_on_first_login' => true,
            'start_hours_after_login' => 2,
            'questions' => [
                [
                    'text' => 'Test question',
                    'type' => 'text',
                    'mandatory' => true,
                ],
            ],
        ]);

        $response->assertStatus(200);

        $timing = $schedule->fresh()->timing_config;
        $this->assertTrue($timing['start_on_first_login']);
        $this->assertSame(2, $timing['start_hours_after_login']);
    }

    /** @test */
    public function it_keeps_start_on_first_login_when_changing_single_to_repeating()
    {
        $this->actingAs($this->user);

        $schedule = MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => time() % 100000 + 8000,
            'name' => 'Single Questionnaire',
            'type' => 'single',
            'timing_config' => [
                'start_on_first_login' => true,
            ],
            'notification_config' => [
                'show_notifications' => false,
            ],
        ]);

        $response = $this->putJson("/questionnaires/{$schedule->id}/questions", [
            'type' => 'repeating',
            'questions' => [
                [
                    'text' => 'Test question',
                    'type' => 'text',
                    'mandatory' => true,
                ],
            ],
        ]);

        $response->assertStatus(200);

        $schedule->refresh();
        $this->assertSame('repeating', $schedule->type);
        $this->assertTrue($schedule->timing_config['start_on_first_login']);
    }

    private function firstLoginSchedule(array $timing, string $type = 'single'): MartSchedule
    {
        return MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => $this->project->id * 1000 + ($type === 'single' ? 1 : 2),
            'name' => $type === 'single' ? 'Intro questionnaire' : 'Daily questionnaire',
            'type' => $type,
            'timing_config' => array_merge(['start_on_first_login' => true, 'daily_start_time' => '09:00'], $timing),
            'notification_config' => [],
        ]);
    }

    private function overridesAfterFirstLoginAt(string $firstLoginAt, MartSchedule $schedule): array
    {
        $this->case->update(['first_login_at' => Carbon::parse($firstLoginAt)]);
        MartCaseSchedule::calculateForCase($this->case->fresh());

        return MartCaseSchedule::getForCase($this->case->id, $schedule->id)->timing_overrides;
    }

    /** @test */
    public function it_starts_the_questionnaire_the_configured_hours_after_first_login()
    {
        $schedule = $this->firstLoginSchedule(['start_hours_after_login' => 24]);

        $overrides = $this->overridesAfterFirstLoginAt('2026-03-10 14:30:00', $schedule);

        $this->assertSame(['date' => '2026-03-11', 'time' => '14:30'], $overrides['start_date_time']);
    }

    /** @test */
    public function a_zero_hour_delay_starts_the_questionnaire_at_first_login()
    {
        $schedule = $this->firstLoginSchedule(['start_hours_after_login' => 0]);

        $overrides = $this->overridesAfterFirstLoginAt('2026-03-10 07:15:00', $schedule);

        $this->assertSame(['date' => '2026-03-10', 'time' => '07:15'], $overrides['start_date_time']);
    }

    /** @test */
    public function the_dynamic_end_date_counts_from_the_delayed_start()
    {
        $schedule = $this->firstLoginSchedule([
            'start_hours_after_login' => 24,
            'use_dynamic_end_date' => true,
            'max_total_submits' => 30,
            'max_daily_submits' => 6,
            'daily_end_time' => '20:00',
        ]);

        $overrides = $this->overridesAfterFirstLoginAt('2026-03-10 14:30:00', $schedule);

        $this->assertSame(['date' => '2026-03-16', 'time' => '20:00'], $overrides['end_date_time']);
    }

    private function repeatingTiming(array $timing = []): array
    {
        return array_merge([
            'daily_start_time' => '09:00',
            'daily_end_time' => '21:00',
            'daily_interval_duration' => 2,
            'max_daily_submits' => 3,
        ], $timing);
    }

    /** @test */
    public function a_repeating_questionnaire_starts_the_configured_hours_after_first_login()
    {
        $schedule = $this->firstLoginSchedule($this->repeatingTiming([
            'start_hours_after_login' => 3,
            'use_dynamic_end_date' => true,
            'max_total_submits' => 21,
        ]), 'repeating');

        $overrides = $this->overridesAfterFirstLoginAt('2026-03-10 10:25:00', $schedule);

        $this->assertSame(['date' => '2026-03-10', 'time' => '13:25'], $overrides['start_date_time']);
        // 21 opportunities / 3 per day = 7 days from the delayed start
        $this->assertSame(['date' => '2026-03-17', 'time' => '21:00'], $overrides['end_date_time']);
    }

    /** @test */
    public function a_repeating_questionnaire_with_a_fixed_end_date_keeps_it_as_a_cutoff()
    {
        $schedule = $this->firstLoginSchedule($this->repeatingTiming([
            'start_hours_after_login' => 0,
            'end_date_time' => ['date' => '2026-04-30', 'time' => '21:00'],
        ]), 'repeating');

        $overrides = $this->overridesAfterFirstLoginAt('2026-03-10 10:25:00', $schedule);

        $this->assertSame(['date' => '2026-03-10', 'time' => '10:25'], $overrides['start_date_time']);
        $this->assertArrayNotHasKey('end_date_time', $overrides);

        $mobile = $schedule->toMobileFormat($this->case->id);
        $this->assertSame(['date' => '10.03.2026', 'time' => '10:25'], $mobile['startDateAndTime']);
        $this->assertSame(['date' => '30.04.2026', 'time' => '21:00'], $mobile['endDateAndTime']);
    }
}
