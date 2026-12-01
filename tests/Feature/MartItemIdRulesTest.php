<?php

namespace Tests\Feature;

use App\Mart\MartEntry;
use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The questions route saves the order the items arrive in and the item ID
 * each one carries (1 to 999, unique in the questionnaire). The app files
 * answers under the item ID, so moving items is always allowed, but once a
 * questionnaire has answers a saved item's ID can't change. The MART
 * connection is rolled back too, so nothing stays behind.
 */
class MartItemIdRulesTest extends TestCase
{
    private const LOCKED_MESSAGE = 'This questionnaire already has answers, so the IDs of its saved items can\'t change: the app files answers under them. You can still move items and add new ones.';

    private const REUSED_MESSAGE = 'This questionnaire already has answers, so a new item needs an ID above 2: a lower one may belong to a deleted item that has answers.';

    private const NO_ID_LEFT_MESSAGE = 'A new item would get an ID above 999. Give it a free ID from 1 to 999.';

    private MartSchedule $schedule;

    private MartQuestion $first;

    private MartQuestion $second;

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

        $this->schedule = MartSchedule::create([
            'mart_project_id' => MartProject::firstOrCreate(['main_project_id' => $this->project->id])->id,
            'questionnaire_id' => $this->project->id * 1000 + 600,
            'name' => 'Item IDs',
            'type' => 'single',
            'timing_config' => ['start_date_time' => ['date' => '2025-01-01', 'time' => '09:00']],
            'notification_config' => [],
        ]);

        $this->first = $this->savedQuestion(1, 'First question');
        $this->second = $this->savedQuestion(2, 'Second question');
    }

    /** @test */
    public function a_questionnaire_with_answers_takes_a_reorder_of_its_saved_questions()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->second), $this->sent($this->first)])->assertOk();

        $this->assertSame([$this->second->uuid, $this->first->uuid], $this->questionOrder());
    }

    /** @test */
    public function a_reorder_keeps_each_questions_item_id()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->second), $this->sent($this->first)])->assertOk();

        $this->assertSame([2, 1], $this->schedule->questions()->pluck('item_id')->all());
    }

    /** @test */
    public function a_saved_question_sent_without_an_item_id_keeps_its_own()
    {
        $this->putQuestions([$this->sent($this->second, ['item_id' => null]), $this->sent($this->first)])->assertOk();

        $this->assertSame(2, $this->second->fresh()->item_id);
    }

    /** @test */
    public function a_new_question_gets_the_highest_item_id_plus_one()
    {
        $this->addAnswers();

        $this->putQuestions([$this->newQuestion(), $this->sent($this->first), $this->sent($this->second)])->assertOk();

        $this->assertSame(3, $this->newQuestionSaved()->item_id);
    }

    /** @test */
    public function a_new_question_keeps_the_item_id_it_is_sent_with()
    {
        $this->putQuestions([$this->sent($this->first), $this->sent($this->second), $this->newQuestion(['item_id' => 40])])->assertOk();

        $this->assertSame(40, $this->newQuestionSaved()->item_id);
    }

    /** @test */
    public function a_questionnaire_with_answers_refuses_a_changed_item_id()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->first, ['item_id' => 5]), $this->sent($this->second)])
            ->assertStatus(422)
            ->assertJsonPath('message', self::LOCKED_MESSAGE);
    }

    /**
     * The check runs before anything is written, so the name and text sent
     * with the refused ID are not saved either.
     *
     * @test
     */
    public function a_refused_item_id_saves_none_of_the_other_changes_sent_with_it()
    {
        $this->addAnswers();

        $this->putQuestions(
            [$this->sent($this->first, ['item_id' => 5, 'text' => 'Changed text']), $this->sent($this->second)],
            ['name' => 'Renamed'],
        )->assertStatus(422);

        $this->assertSame(
            ['Item IDs', 'First question', 1],
            [$this->schedule->fresh()->name, $this->first->fresh()->text, $this->first->fresh()->item_id],
        );
    }

    /** @test */
    public function a_changed_item_id_sent_with_an_upper_case_uuid_is_refused_too()
    {
        $this->addAnswers();

        $this->putQuestions([
            $this->sent($this->first, ['uuid' => strtoupper($this->first->uuid), 'item_id' => 5]),
            $this->sent($this->second),
        ])->assertStatus(422)->assertJsonPath('message', self::LOCKED_MESSAGE);
    }

    /**
     * Without answers the IDs can change, swapped ones included: the old
     * numbers are cleared before the new ones are written.
     *
     * @test
     */
    public function a_questionnaire_without_answers_takes_swapped_item_ids()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 2]), $this->sent($this->second, ['item_id' => 1])])->assertOk();

        $this->assertSame([2, 1], [$this->first->fresh()->item_id, $this->second->fresh()->item_id]);
    }

    /** @test */
    public function two_questions_with_the_same_item_id_are_refused()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 1]), $this->sent($this->second, ['item_id' => 1])])
            ->assertStatus(422)
            ->assertJsonValidationErrors('questions.1.item_id');
    }

    /** @test */
    public function an_item_id_above_999_is_refused()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 1000]), $this->sent($this->second)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('questions.0.item_id');
    }

    /** @test */
    public function an_item_id_of_zero_is_refused()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 0]), $this->sent($this->second)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('questions.0.item_id');
    }

    /**
     * A new question may take the number of one deleted in the same save:
     * the deleted rows go first.
     *
     * @test
     */
    public function a_new_question_can_take_the_item_id_of_a_deleted_one()
    {
        $this->putQuestions([$this->sent($this->first), $this->newQuestion(['item_id' => 2])])->assertOk();

        $this->assertSame(2, $this->newQuestionSaved()->item_id);
    }

    /**
     * Once there are answers, a deleted item's number stays its own: an old
     * phone would still file answers under it.
     *
     * @test
     */
    public function a_questionnaire_with_answers_refuses_a_new_question_with_a_deleted_items_id()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->first), $this->newQuestion(['item_id' => 2])])
            ->assertStatus(422)
            ->assertJsonPath('message', self::REUSED_MESSAGE);
    }

    /** @test */
    public function a_questionnaire_with_answers_numbers_a_new_question_above_a_deleted_one()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->first), $this->newQuestion()])->assertOk();

        $this->assertSame(3, $this->newQuestionSaved()->item_id);
    }

    /**
     * scaleId is questionnaireId * 1000 + item ID, so an ID of 1000 would
     * collide with the next questionnaire's scales.
     *
     * @test
     */
    public function a_new_question_after_item_999_is_refused()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 999]), $this->sent($this->second), $this->newQuestion()])
            ->assertStatus(422)
            ->assertJsonPath('message', self::NO_ID_LEFT_MESSAGE);
    }

    /** @test */
    public function a_refused_question_after_item_999_saves_nothing()
    {
        $this->putQuestions([$this->sent($this->first, ['item_id' => 999]), $this->sent($this->second), $this->newQuestion()]);

        $this->assertSame([1, 2], $this->schedule->questions()->pluck('item_id')->all());
    }

    /** @test */
    public function creating_a_questionnaire_with_a_new_question_after_item_999_is_refused()
    {
        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => $this->schedule->questionnaire_id + 1,
            'name' => 'Full questionnaire',
            'type' => 'single',
            'start_date_time' => ['date' => '2025-01-01', 'time' => '09:00'],
            'questions' => [$this->newQuestion(['item_id' => 999]), $this->newQuestion()],
        ])->assertStatus(422)->assertJsonPath('message', self::NO_ID_LEFT_MESSAGE);
    }

    /**
     * Keys 1 then 0 make a JSON object, not a list. The positions follow the
     * order the questions arrive in.
     *
     * @test
     */
    public function questions_sent_as_an_object_are_saved_in_the_order_they_arrive()
    {
        $this->putQuestions([1 => $this->sent($this->first), 0 => $this->sent($this->second)])->assertOk();

        $this->assertSame(
            [$this->first->uuid => 1, $this->second->uuid => 2],
            $this->schedule->questions()->pluck('position', 'uuid')->all(),
        );
    }

    /** @test */
    public function a_questionnaire_with_answers_still_deletes_a_question()
    {
        $this->addAnswers();

        $this->putQuestions([$this->sent($this->second)])->assertOk();

        $this->assertSame([$this->second->uuid], $this->questionOrder());
    }

    /** @test */
    public function creating_a_questionnaire_keeps_the_item_ids_it_is_sent_with()
    {
        $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => $this->schedule->questionnaire_id + 1,
            'name' => 'New questionnaire',
            'type' => 'single',
            'start_date_time' => ['date' => '2025-01-01', 'time' => '09:00'],
            'questions' => [$this->newQuestion(['item_id' => 12])],
        ])->assertSuccessful();

        $this->assertSame([12], MartQuestion::whereHas('schedule', fn ($q) => $q->where('name', 'New questionnaire'))->pluck('item_id')->all());
    }

    /** @test */
    public function the_questionnaire_list_says_a_questionnaire_with_answers_has_entries()
    {
        $this->addAnswers();

        $this->assertTrue($this->listedSchedule()['has_entries']);
    }

    /** @test */
    public function the_questionnaire_list_says_a_questionnaire_without_answers_has_no_entries()
    {
        $this->assertFalse($this->listedSchedule()['has_entries']);
    }

    private function savedQuestion(int $position, string $text): MartQuestion
    {
        return MartQuestion::create([
            'schedule_id' => $this->schedule->id,
            'position' => $position,
            'text' => $text,
            'type' => 'text',
            'config' => [],
            'is_mandatory' => true,
            'version' => 1,
        ])->fresh();
    }

    /**
     * One submit from the test case, as the submit route writes it: a
     * mart_entries row without a main entry.
     */
    private function addAnswers(): void
    {
        MartEntry::create([
            'case_id' => $this->case->id,
            'schedule_id' => $this->schedule->id,
            'questionnaire_id' => $this->schedule->questionnaire_id,
            'participant_id' => $this->case->name,
            'user_id' => $this->user->email,
            'started_at' => '2026-05-01 10:00:00',
            'completed_at' => '2026-05-01 10:05:00',
            'duration_ms' => 300000,
            'timezone' => 'Europe/Berlin',
            'timestamp' => 1777629600000,
        ]);
    }

    /** A saved question as the editor sends it back. */
    private function sent(MartQuestion $question, array $changes = []): array
    {
        return [
            'uuid' => $question->uuid,
            'item_id' => $question->item_id,
            'text' => $question->text,
            'type' => $question->type,
            'mandatory' => $question->is_mandatory,
            'config' => $question->config,
            ...$changes,
        ];
    }

    private function newQuestion(array $changes = []): array
    {
        return ['text' => 'New question', 'type' => 'text', 'mandatory' => true, 'config' => [], ...$changes];
    }

    private function newQuestionSaved(): MartQuestion
    {
        return MartQuestion::where('schedule_id', $this->schedule->id)->where('text', 'New question')->firstOrFail();
    }

    private function putQuestions(array $questions, array $fields = []): TestResponse
    {
        return $this->actingAs($this->user)
            ->putJson("/questionnaires/{$this->schedule->id}/questions", [...$fields, 'questions' => $questions]);
    }

    /** The schedule's question uuids in position order. */
    private function questionOrder(): array
    {
        return $this->schedule->questions()->pluck('uuid')->all();
    }

    private function listedSchedule(): array
    {
        $questionnaires = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/questionnaires")
            ->assertOk()
            ->json('questionnaires');

        return collect($questionnaires)->firstWhere('id', $this->schedule->id);
    }
}
