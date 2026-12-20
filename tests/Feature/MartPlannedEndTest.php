<?php

namespace Tests\Feature;

use App\Cases;
use App\Mart\MartCaseSchedule;
use App\Mart\MartProject;
use App\Mart\MartSchedule;
use App\Project;
use App\User;
use Tests\TestCase;

/**
 * A MART participant's planned end is the latest of the project's end and the
 * end of each repeating questionnaire for that participant: their own end
 * written at first login, else the questionnaire's.
 */
class MartPlannedEndTest extends TestCase
{
    private MartProject $martProject;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->martProject = MartProject::create(['main_project_id' => $this->project->id]);
        $this->projectEndsAt(null);
    }

    private function projectEndsAt(?array $end): void
    {
        $this->project->update(['inputs' => json_encode([[
            'type' => 'mart',
            'name' => 'MART Configuration',
            'answers' => [],
            'projectOptions' => ['projectPassword' => 'secret'] + ($end ? ['endDateAndTime' => $end] : []),
        ]])]);
    }

    private function schedule(string $type, ?array $end, array $timing = []): MartSchedule
    {
        static $questionnaireId = 0;

        return MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => ++$questionnaireId,
            'name' => "Questionnaire {$questionnaireId}",
            'type' => $type,
            'timing_config' => ['end_date_time' => $end] + $timing,
            'notification_config' => [],
        ]);
    }

    private function plannedEnd(): ?string
    {
        $project = Project::find($this->project->id);

        return Cases::plannedEnds($project, collect([$this->case]))[$this->case->id]?->format('Y-m-d H:i');
    }

    /** @test */
    public function the_project_end_counts_when_it_is_later_than_the_questionnaire_end()
    {
        $this->projectEndsAt(['date' => '2027-03-31', 'time' => '18:00']);
        $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);

        $this->assertSame('2027-03-31 18:00', $this->plannedEnd());
    }

    /** @test */
    public function the_questionnaire_end_counts_when_it_is_later_than_the_project_end()
    {
        $this->projectEndsAt(['date' => '2027-01-10', 'time' => '18:00']);
        $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);

        $this->assertSame('2027-01-15 21:00', $this->plannedEnd());
    }

    /** @test */
    public function a_participants_own_end_counts_when_it_is_later_than_the_project_end()
    {
        $this->projectEndsAt(['date' => '2027-01-31', 'time' => '18:00']);
        $schedule = $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);
        MartCaseSchedule::setForCase($this->case->id, $schedule->id, ['end_date_time' => ['date' => '2027-02-20', 'time' => '21:00']]);

        $this->assertSame('2027-02-20 21:00', $this->plannedEnd());
    }

    /** @test */
    public function a_participants_own_end_replaces_the_questionnaire_end()
    {
        $schedule = $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);
        MartCaseSchedule::setForCase($this->case->id, $schedule->id, ['end_date_time' => ['date' => '2027-01-05', 'time' => '21:00']]);

        $this->assertSame('2027-01-05 21:00', $this->plannedEnd());
    }

    /** @test */
    public function the_latest_of_several_repeating_questionnaires_counts()
    {
        $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);
        $this->schedule('repeating', ['date' => '2027-02-01', 'time' => '09:00']);

        $this->assertSame('2027-02-01 09:00', $this->plannedEnd());
    }

    /** @test */
    public function a_single_questionnaire_end_does_not_count()
    {
        $this->schedule('single', ['date' => '2027-06-01', 'time' => '21:00']);

        $this->assertNull($this->plannedEnd());
    }

    /** @test */
    public function another_participants_own_end_does_not_count()
    {
        $other = Cases::factory()->create(['project_id' => $this->project->id, 'user_id' => User::factory()->create()->id, 'duration' => 'startDay:01.01.2025|']);
        $schedule = $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00']);
        MartCaseSchedule::setForCase($other->id, $schedule->id, ['end_date_time' => ['date' => '2027-05-05', 'time' => '21:00']]);

        $this->assertSame('2027-01-15 21:00', $this->plannedEnd());
    }

    /** @test */
    public function a_dynamic_end_is_unknown_before_the_participants_first_login()
    {
        $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00'], ['use_dynamic_end_date' => true]);

        $this->assertNull($this->plannedEnd());
    }

    /** @test */
    public function a_dynamic_end_keeps_the_planned_end_unknown_even_with_a_project_end()
    {
        $this->projectEndsAt(['date' => '2026-12-21', 'time' => '18:00']);
        $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00'], ['use_dynamic_end_date' => true]);

        $this->assertNull($this->plannedEnd());
    }

    /** @test */
    public function a_dynamic_end_is_the_participants_own_end_after_the_first_login()
    {
        $schedule = $this->schedule('repeating', ['date' => '2027-01-15', 'time' => '21:00'], ['use_dynamic_end_date' => true]);
        MartCaseSchedule::setForCase($this->case->id, $schedule->id, ['end_date_time' => ['date' => '2027-01-09', 'time' => '21:00']]);

        $this->assertSame('2027-01-09 21:00', $this->plannedEnd());
    }

    /** @test */
    public function nothing_known_gives_no_planned_end()
    {
        $this->schedule('repeating', null);

        $this->assertNull($this->plannedEnd());
    }

    /** @test */
    public function a_date_in_the_german_format_is_read()
    {
        $this->assertSame('2027-03-31 18:00', MartSchedule::dateTimeFrom(['date' => '31.03.2027', 'time' => '18:00'])->format('Y-m-d H:i'));
    }

    /** @test */
    public function a_missing_time_is_the_end_of_the_day()
    {
        $this->assertSame('2027-03-31 23:59', MartSchedule::dateTimeFrom(['date' => '2027-03-31'])->format('Y-m-d H:i'));
    }

    /** @test */
    public function a_date_that_is_not_a_date_gives_nothing()
    {
        $this->assertNull(MartSchedule::dateTimeFrom(['date' => 'soon', 'time' => '18:00']));
    }
}
