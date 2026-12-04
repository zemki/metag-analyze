<?php

namespace Tests\Feature;

use App\Cases;
use App\Exports\Mart\MartProjectExport;
use App\Mart\MartDeviceInfo;
use App\Mart\MartProject;
use App\Project;
use Tests\TestCase;

/**
 * The export's Device Info sheet lists the device of each case of the
 * project, found by case, whether or not the participant has submitted.
 */
class MartDeviceInfoSheetTest extends TestCase
{
    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update(['inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]])]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
        $this->case->update(['name' => 'P000001']);
    }

    /** @test */
    public function a_participant_without_submissions_is_listed()
    {
        $this->device($this->case, 'P000001');

        $this->assertSame(['P000001'], $this->listedParticipants($this->project));
    }

    /** @test */
    public function another_projects_device_with_the_same_participant_id_is_left_out()
    {
        $otherProject = Project::factory()->create(['created_by' => $this->user->id, 'inputs' => '[]']);
        $otherCase = Cases::factory()->create(['project_id' => $otherProject->id, 'user_id' => $this->user->id, 'name' => 'P000001']);
        $this->device($otherCase, 'P000001');

        $this->assertSame([], $this->listedParticipants($this->project));
    }

    /** @test */
    public function a_single_case_export_lists_only_that_case()
    {
        $second = Cases::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->user->id, 'name' => 'P000002']);
        $this->device($this->case, 'P000001');
        $this->device($second, 'P000002');

        $this->assertSame(['P000002'], $this->listedParticipants($this->project, $second));
    }

    private function device(Cases $case, string $participantId): void
    {
        MartDeviceInfo::create(['case_id' => $case->id, 'participant_id' => $participantId, 'os' => 'android', 'os_version' => '16', 'model' => 'Pixel', 'manufacturer' => 'Google', 'last_updated' => now()]);
    }

    private function listedParticipants(Project $project, ?Cases $case = null): array
    {
        $sheet = (new MartProjectExport($project, $case))->sheets()[1];

        return $sheet->collection()->pluck('participant_id')->all();
    }
}
