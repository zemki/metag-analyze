<?php

namespace Tests\Feature;

use App\Http\Controllers\MartApiController;
use App\Mart\MartProject;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Once a researcher deletes a case, every call the app makes for it gets the
 * same `step` and a message the app can show the participant. The status
 * codes stay as they were.
 */
class MartCaseNotFoundTest extends TestCase
{
    private const TOKEN = 'case_gone_token_12345678901234567890';

    private int $caseId;

    private string $participantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->forceFill(['api_token' => hash('sha256', self::TOKEN)])->save();
        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]]),
        ]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);

        $this->participantId = 'P' . substr(uniqid(), -6);
        $this->case->update(['name' => $this->participantId]);
        $this->caseId = $this->case->id;

        // Deleted by the researcher, as from the project page.
        $this->actingAs($this->user);
        $this->case->delete();
        $this->app['auth']->forgetGuards();
    }

    private function fromApp(): static
    {
        return $this->withToken(self::TOKEN);
    }

    private function appFields(): array
    {
        return [
            'projectId' => $this->project->id,
            'userId' => $this->user->email,
            'participantId' => $this->participantId,
            'timestamp' => now()->timestamp * 1000,
            'timezone' => 'Europe/Berlin',
        ];
    }

    private function assertCaseNotFound(TestResponse $response, int $status): void
    {
        $response->assertStatus($status)->assertJson([
            'success' => false,
            'step' => 'case_not_found',
            'message' => MartApiController::CASE_NOT_FOUND_MESSAGE,
        ]);
    }

    /** @test */
    public function the_structure_without_a_participant_id_names_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->getJson("/api/mobile/projects/{$this->project->id}/structure"), 403);
    }

    /** @test */
    public function the_structure_for_the_deleted_participant_names_the_missing_case()
    {
        $this->assertCaseNotFound(
            $this->fromApp()->getJson("/api/mobile/projects/{$this->project->id}/structure?participant_id={$this->participantId}"),
            404,
        );
    }

    /** @test */
    public function a_submit_to_the_deleted_case_names_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->postJson("/api/mobile/cases/{$this->caseId}/submit", []), 404);
    }

    /** @test */
    public function a_submit_through_the_old_url_names_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->postJson("/mart-api/cases/{$this->caseId}/submit", []), 404);
    }

    /** @test */
    public function a_file_upload_to_the_deleted_case_names_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->postJson("/api/mobile/cases/{$this->caseId}/files", []), 404);
    }

    /** @test */
    public function device_info_for_the_deleted_case_names_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->postJson('/api/mobile/device-infos', [
            ...$this->appFields(), 'os' => 'android', 'osVersion' => '14', 'model' => 'Pixel 7', 'manufacturer' => 'Google',
        ]), 403);
    }

    /** @test */
    public function stats_for_the_deleted_case_name_the_missing_case()
    {
        $this->assertCaseNotFound($this->fromApp()->postJson('/api/mobile/stats', $this->appFields()), 403);
    }

    /** @test */
    public function another_missing_record_keeps_the_usual_not_found()
    {
        $this->fromApp()->getJson('/api/mobile/files/999999999')->assertNotFound()->assertJsonMissing(['step' => 'case_not_found']);
    }
}
