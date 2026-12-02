<?php

namespace Tests\Feature;

use App\Mart\MartEntry;
use App\Mart\MartProject;
use App\Mart\MartSchedule;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Questionnaire IDs: from 1 to 2,147,483 (scaleId is questionnaireId * 1000
 * + item ID), unique in the project, editable and reassignable 1..N until a
 * participant logs in: from then on phones file answers and notifications
 * under them. The MART connection is rolled back too.
 */
class MartQuestionnaireIdTest extends TestCase
{
    private const LOCKED_MESSAGE = 'Participants have already logged in to this project, so its questionnaire IDs can\'t change: their phones file answers under them.';

    private MartProject $martProject;

    private MartSchedule $first;

    private MartSchedule $second;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]]),
        ]);
        $this->martProject = MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
        $this->case->update(['first_login_at' => null]);

        $this->first = $this->schedule(5, 'First');
        $this->second = $this->schedule(9, 'Second', 'repeating');
    }

    /** @test */
    public function a_new_questionnaire_with_a_taken_id_is_refused()
    {
        $this->storeQuestionnaire(9)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['questionnaire_id']);
    }

    /** @test */
    public function a_new_questionnaire_id_above_the_maximum_is_refused()
    {
        $this->storeQuestionnaire(2147484)->assertStatus(422)->assertJsonValidationErrors(['questionnaire_id']);
    }

    /** @test */
    public function a_new_questionnaire_id_below_one_is_refused()
    {
        $this->storeQuestionnaire(0)->assertStatus(422)->assertJsonValidationErrors(['questionnaire_id']);
    }

    /** @test */
    public function a_new_questionnaire_keeps_a_free_id()
    {
        $this->storeQuestionnaire(12)->assertOk();

        $this->assertTrue(MartSchedule::forProject($this->martProject->id)->where('questionnaire_id', 12)->exists());
    }

    /** @test */
    public function the_same_id_is_allowed_in_another_project()
    {
        $other = MartProject::create(['main_project_id' => $this->project->id + 100000]);
        MartSchedule::create([...$this->first->only(['name', 'type', 'timing_config', 'notification_config']), 'mart_project_id' => $other->id, 'questionnaire_id' => 12]);

        $this->storeQuestionnaire(12)->assertOk();
    }

    /** @test */
    public function saving_a_questionnaire_changes_its_id()
    {
        $this->putSettings($this->first, ['questionnaire_id' => 7])->assertOk();

        $this->assertSame(7, $this->first->fresh()->questionnaire_id);
    }

    /** @test */
    public function saving_a_questionnaire_with_a_taken_id_is_refused()
    {
        $this->putSettings($this->first, ['questionnaire_id' => 9])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['questionnaire_id']);
    }

    /** @test */
    public function saving_a_questionnaire_with_its_own_id_is_fine()
    {
        $this->putSettings($this->first, ['questionnaire_id' => 5])->assertOk();
    }

    /** @test */
    public function a_questionnaire_keeps_saving_with_an_old_id_above_the_maximum()
    {
        $this->first->update(['questionnaire_id' => 30000001]);

        $this->putSettings($this->first, ['questionnaire_id' => 30000001])->assertOk();
    }

    /** @test */
    public function a_changed_id_moves_the_show_after_link_to_it()
    {
        $this->first->update(['timing_config' => [...$this->first->timing_config, 'show_after_repeating' => ['repeatingQuestId' => 9, 'showAfterAmount' => 2]]]);

        $this->putSettings($this->second, ['questionnaire_id' => 20])->assertOk();

        $this->assertSame(20, $this->first->fresh()->timing_config['show_after_repeating']['repeatingQuestId']);
    }

    /** @test */
    public function after_a_login_a_changed_id_is_refused()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->putSettings($this->first, ['questionnaire_id' => 7])
            ->assertStatus(422)
            ->assertJsonPath('message', self::LOCKED_MESSAGE);
    }

    /** @test */
    public function after_a_login_a_refused_id_saves_nothing_else()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->putSettings($this->first, ['questionnaire_id' => 7, 'name' => 'Renamed']);

        $this->assertSame('First', $this->first->fresh()->name);
    }

    /** @test */
    public function answers_lock_the_ids_too()
    {
        $this->addAnswers($this->first);

        $this->putSettings($this->first, ['questionnaire_id' => 7])->assertStatus(422);
    }

    /** @test */
    public function after_a_login_the_same_id_still_saves()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->putSettings($this->first, ['questionnaire_id' => 5, 'name' => 'Renamed'])->assertOk();
    }

    /** @test */
    public function the_list_says_whether_the_ids_are_locked()
    {
        $this->assertFalse($this->listed()['questionnaire_ids_locked']);
    }

    /** @test */
    public function the_list_says_the_ids_are_locked_after_a_login()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->assertTrue($this->listed()['questionnaire_ids_locked']);
    }

    /** @test */
    public function reassign_numbers_the_questionnaires_one_to_n_in_order()
    {
        $this->reassign()->assertOk();

        $this->assertSame(['First' => 1, 'Second' => 2], MartSchedule::forProject($this->martProject->id)->pluck('questionnaire_id', 'name')->all());
    }

    /** @test */
    public function reassign_moves_the_show_after_links()
    {
        $this->first->update(['timing_config' => [...$this->first->timing_config, 'show_after_repeating' => ['repeatingQuestId' => 9, 'showAfterAmount' => 2]]]);

        $this->reassign()->assertOk();

        $this->assertSame(2, $this->first->fresh()->timing_config['show_after_repeating']['repeatingQuestId']);
    }

    /** @test */
    public function reassign_works_when_the_new_numbers_overlap_the_old_ones()
    {
        $this->first->update(['questionnaire_id' => 2]);
        $this->second->update(['questionnaire_id' => 1]);

        $this->reassign()->assertOk();

        $this->assertSame(['Second' => 1, 'First' => 2], MartSchedule::forProject($this->martProject->id)->pluck('questionnaire_id', 'name')->all());
    }

    /** @test */
    public function after_a_login_reassign_is_refused()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->reassign()->assertStatus(422)->assertJsonPath('message', self::LOCKED_MESSAGE);
    }

    /** @test */
    public function after_a_login_reassign_changes_nothing()
    {
        $this->case->update(['first_login_at' => now()]);

        $this->reassign();

        $this->assertSame(5, $this->first->fresh()->questionnaire_id);
    }

    /** @test */
    public function only_researchers_who_can_edit_may_reassign()
    {
        $stranger = \App\User::factory()->researcher()->create();

        $this->actingAs($stranger)->postJson("/projects/{$this->project->id}/questionnaires/reassign-ids")->assertForbidden();
    }

    private function schedule(int $questionnaireId, string $name, string $type = 'single'): MartSchedule
    {
        return MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => $questionnaireId,
            'name' => $name,
            'type' => $type,
            'timing_config' => ['start_date_time' => ['date' => '2025-01-01', 'time' => '09:00']],
            'notification_config' => [],
        ]);
    }

    private function storeQuestionnaire(int $questionnaireId): TestResponse
    {
        return $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => $questionnaireId,
            'name' => 'New',
            'type' => 'single',
            'show_progress_bar' => true,
            'show_notifications' => false,
            'questions' => [['text' => 'Hello', 'type' => 'text', 'mandatory' => false]],
        ]);
    }

    private function putSettings(MartSchedule $schedule, array $fields): TestResponse
    {
        return $this->actingAs($this->user)->putJson("/questionnaires/{$schedule->id}/questions", [
            ...$fields,
            'questions' => [['text' => 'Hello', 'type' => 'text', 'mandatory' => false]],
        ]);
    }

    private function reassign(): TestResponse
    {
        return $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires/reassign-ids");
    }

    private function listed(): array
    {
        return $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/questionnaires")->assertOk()->json();
    }

    private function addAnswers(MartSchedule $schedule): void
    {
        MartEntry::create([
            'case_id' => $this->case->id,
            'schedule_id' => $schedule->id,
            'questionnaire_id' => $schedule->questionnaire_id,
            'participant_id' => $this->case->name,
            'user_id' => $this->user->email,
            'started_at' => '2026-05-01 10:00:00',
            'completed_at' => '2026-05-01 10:05:00',
            'duration_ms' => 300000,
            'timezone' => 'Europe/Berlin',
            'timestamp' => 1777629600000,
        ]);
    }
}
