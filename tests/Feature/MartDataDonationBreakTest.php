<?php

namespace Tests\Feature;

use App\Mart\MartProject;
use App\Mart\MartSchedule;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The minimum break between data donation questionnaires is set in the
 * questionnaire editor and stored in the MART config's projectOptions, where
 * the structure endpoint reads it. Project Settings no longer edit it, so a
 * settings save keeps the stored value.
 */
class MartDataDonationBreakTest extends TestCase
{
    private const KEY = 'minBreakBetweenDataDonationQuestionnaires';

    private MartProject $martProject;

    private MartSchedule $schedule;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->useOptions(['projectPassword' => 'study-password', self::KEY => 6]);
        $this->martProject = MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
        $this->schedule = MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => 1,
            'name' => 'Donation',
            'type' => 'single',
            'timing_config' => [],
            'notification_config' => [],
            'is_ios_data_donation' => true,
        ]);
    }

    /** @test */
    public function the_questionnaire_list_sends_the_break()
    {
        $this->assertSame(6, $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/questionnaires")->json('data_donation_break'));
    }

    /** @test */
    public function the_questionnaire_list_sends_null_without_a_break()
    {
        $this->useOptions(['projectPassword' => 'study-password']);

        $this->assertNull($this->actingAs($this->user)->getJson("/projects/{$this->project->id}/questionnaires")->json('data_donation_break'));
    }

    /** @test */
    public function saving_a_questionnaire_stores_the_break()
    {
        $this->saveQuestionnaire(['data_donation_break' => 1.5])->assertOk();

        $this->assertSame(1.5, $this->storedOptions()[self::KEY]);
    }

    /** @test */
    public function saving_a_questionnaire_with_an_empty_break_removes_it()
    {
        $this->saveQuestionnaire(['data_donation_break' => null])->assertOk();

        $this->assertArrayNotHasKey(self::KEY, $this->storedOptions());
    }

    /** @test */
    public function saving_a_questionnaire_without_the_field_keeps_the_break()
    {
        $this->saveQuestionnaire([])->assertOk();

        $this->assertSame(6, $this->storedOptions()[self::KEY]);
    }

    /** @test */
    public function a_negative_break_is_refused()
    {
        $this->saveQuestionnaire(['data_donation_break' => -1])->assertStatus(422)->assertJsonValidationErrors(['data_donation_break']);
    }

    /** @test */
    public function creating_a_questionnaire_stores_the_break()
    {
        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => 2,
            'name' => 'Android donation',
            'type' => 'single',
            'show_progress_bar' => true,
            'show_notifications' => false,
            'is_android_data_donation' => true,
            'data_donation_break' => 12,
            'questions' => [['text' => 'Hello', 'type' => 'text', 'mandatory' => false]],
        ])->assertOk();

        $this->assertSame(12, $this->storedOptions()[self::KEY]);
    }

    /** @test */
    public function the_stored_break_keeps_the_other_project_options()
    {
        $this->saveQuestionnaire(['data_donation_break' => 3])->assertOk();

        $this->assertSame('study-password', $this->storedOptions()['projectPassword']);
    }

    /** @test */
    public function a_project_settings_save_keeps_the_stored_break()
    {
        $this->saveSettings(['projectPassword' => 'study-password', self::KEY => 99]);

        $this->assertSame(6, $this->storedOptions()[self::KEY]);
    }

    /** @test */
    public function a_project_settings_save_does_not_add_a_break()
    {
        $this->useOptions(['projectPassword' => 'study-password']);

        $this->saveSettings(['projectPassword' => 'study-password', self::KEY => 99]);

        $this->assertArrayNotHasKey(self::KEY, $this->storedOptions());
    }

    private function useOptions(array $options): void
    {
        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => [], 'projectOptions' => $options]]),
        ]);
    }

    private function storedOptions(): array
    {
        $inputs = json_decode($this->project->fresh()->inputs, true);

        return collect($inputs)->firstWhere('type', 'mart')['projectOptions'];
    }

    private function saveQuestionnaire(array $fields): TestResponse
    {
        return $this->actingAs($this->user)->putJson("/questionnaires/{$this->schedule->id}/questions", [
            ...$fields,
            'questions' => [['text' => 'Hello', 'type' => 'text', 'mandatory' => false]],
        ]);
    }

    private function saveSettings(array $options): void
    {
        $this->actingAs($this->user)->patchJson('/projects/' . $this->project->id, [
            'name' => $this->project->name,
            'description' => $this->project->description,
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'projectOptions' => $options]]),
        ])->assertSuccessful();
    }
}
