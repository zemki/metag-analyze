<?php

namespace Tests\Feature;

use App\Mart\MartProject;
use App\Mart\MartQuestion;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A jump may skip at most every item after its own but one: a jump over all
 * remaining items leaves the app on an empty page. Checked on store and on
 * update, by the question's place in the saved order.
 */
class MartJumpCapTest extends TestCase
{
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
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    /** @test */
    public function a_jump_over_all_remaining_items_but_one_is_accepted()
    {
        $this->storeQuestionnaire([$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()])
            ->assertOk();
    }

    /** @test */
    public function a_jump_over_all_remaining_items_is_rejected()
    {
        $this->storeQuestionnaire([$this->jumpingItem(3), $this->textItem(), $this->textItem(), $this->textItem()])
            ->assertStatus(422);
    }

    /** @test */
    public function the_rejected_jump_names_its_item()
    {
        $this->storeQuestionnaire([$this->textItem(), $this->jumpingItem(2), $this->textItem(), $this->textItem()])
            ->assertJsonValidationErrors(['questions.1']);
    }

    /** @test */
    public function the_second_to_last_item_cannot_jump()
    {
        $this->storeQuestionnaire([$this->textItem(), $this->jumpingItem(1), $this->textItem()])
            ->assertStatus(422);
    }

    /** @test */
    public function the_last_item_cannot_jump()
    {
        $this->storeQuestionnaire([$this->textItem(), $this->jumpingItem(1)])
            ->assertStatus(422);
    }

    /** @test */
    public function the_jump_of_a_display_item_is_not_checked()
    {
        $display = ['text' => 'Read this', 'type' => 'display', 'mandatory' => false, 'config' => ['jump' => ['jumpCondition' => '0', 'jumpOver' => 5]]];

        $this->storeQuestionnaire([$this->textItem(), $display])
            ->assertOk();
    }

    /** @test */
    public function an_update_keeps_a_jump_of_exactly_the_maximum()
    {
        $questions = $this->storedQuestions([$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()]);

        $this->updateQuestions($questions, [$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()])
            ->assertOk();
    }

    /** @test */
    public function an_update_rejects_a_jump_that_skips_all_remaining_items()
    {
        $questions = $this->storedQuestions([$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()]);

        $this->updateQuestions($questions, [$this->jumpingItem(3), $this->textItem(), $this->textItem(), $this->textItem()])
            ->assertStatus(422);
    }

    /** @test */
    public function an_update_rejects_a_jump_that_became_too_long_after_a_later_item_was_removed()
    {
        $questions = $this->storedQuestions([$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()]);

        $this->updateQuestions($questions, [$this->jumpingItem(2), $this->textItem(), $this->textItem()])
            ->assertStatus(422);
    }

    /** @test */
    public function an_update_rejects_a_jump_that_became_too_long_after_its_item_moved_down()
    {
        $questions = $this->storedQuestions([$this->jumpingItem(2), $this->textItem(), $this->textItem(), $this->textItem()]);

        $this->updateQuestions($questions, [$this->textItem(), $this->textItem(), $this->jumpingItem(2), $this->textItem()])
            ->assertStatus(422);
    }

    private function jumpingItem(int $jumpOver): array
    {
        return [
            'text' => 'Filter',
            'type' => 'one choice',
            'mandatory' => true,
            'config' => ['options' => ['Yes', 'No'], 'jump' => ['jumpCondition' => '0', 'jumpOver' => $jumpOver]],
        ];
    }

    private function textItem(): array
    {
        return ['text' => 'Question', 'type' => 'text', 'mandatory' => true];
    }

    private function storeQuestionnaire(array $questions): TestResponse
    {
        return $this->actingAs($this->user)
            ->postJson("/projects/{$this->project->id}/questionnaires", [
                'questionnaire_id' => random_int(100000, 999999),
                'name' => 'Jump cap ' . uniqid(),
                'type' => 'single',
                'start_date_time' => ['date' => '2025-01-01', 'time' => '09:00'],
                'show_progress_bar' => true,
                'show_notifications' => false,
                'questions' => $questions,
            ]);
    }

    /**
     * Saves the questions and returns the stored ones in their order, with the
     * schedule id.
     */
    private function storedQuestions(array $questions): array
    {
        $scheduleId = $this->storeQuestionnaire($questions)->assertOk()->json('schedule.id');

        return MartQuestion::where('schedule_id', $scheduleId)->orderBy('position')->get()->all();
    }

    /**
     * Sends the new questions to the questions route. The first ones keep the
     * stored questions' uuids, in the order given.
     */
    private function updateQuestions(array $stored, array $questions): TestResponse
    {
        foreach ($questions as $index => $question) {
            if (isset($stored[$index])) {
                $questions[$index]['uuid'] = $stored[$index]->uuid;
            }
        }

        return $this->actingAs($this->user)
            ->putJson("/questionnaires/{$stored[0]->schedule_id}/questions", ['questions' => $questions]);
    }
}
