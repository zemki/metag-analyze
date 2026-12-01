<?php

namespace Tests\Feature;

use App\Http\Controllers\MartApiController;
use App\Mart\MartAnswer;
use App\Mart\MartCodebook;
use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The app knows an item by its stored `item_id`, not by its place: the
 * structure sends it as itemId, the submit finds each answer's question by
 * it, and the codebook numbers items by it. Here the items are out of
 * number order: 3, then 1, then a display item with 2.
 */
class MartItemIdApiTest extends TestCase
{
    private const TOKEN = 'mart_item_id_api_test_token';

    private MartSchedule $schedule;

    private MartQuestion $three;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update(['inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]])]);
        $this->schedule = MartSchedule::create([
            'mart_project_id' => MartProject::firstOrCreate(['main_project_id' => $this->project->id])->id,
            'questionnaire_id' => 7,
            'name' => 'Moved items',
            'type' => 'repeating',
            'timing_config' => [],
            'notification_config' => [],
        ]);
        $this->three = $this->question(1, 3, 'Asked first', 'text', true);
        $this->question(2, 1, 'Asked second', 'text', false);
        $this->question(3, 2, 'Just text', 'display', false);
        $this->user->forceFill(['api_token' => hash('sha256', self::TOKEN)])->save();
    }

    /** @test */
    public function the_structure_sends_each_items_stored_id()
    {
        $this->assertSame([3, 1, null], array_column($this->items(), 'itemId'));
    }

    /** @test */
    public function a_scale_id_is_built_from_the_stored_item_id()
    {
        $this->assertSame(7003, $this->items()[0]['scaleId']);
    }

    /** @test */
    public function a_submit_stores_an_answer_on_the_question_with_that_item_id()
    {
        $this->submit(['3' => 'first answer', '1' => 'second answer'])->assertSuccessful();

        $this->assertSame('first answer', MartAnswer::where('question_uuid', $this->three->uuid)->value('answer_value'));
    }

    /** @test */
    public function a_submit_without_a_required_items_answer_is_refused()
    {
        $this->submit(['1' => 'second answer'])->assertStatus(422);
    }

    /** @test */
    public function a_submit_with_an_unknown_item_id_is_refused()
    {
        $this->submit(['3' => 'first answer', '9' => 'nobody asked'])->assertStatus(422);
    }

    /** @test */
    public function the_codebook_numbers_items_by_their_stored_id()
    {
        $codebook = MartCodebook::forSchedules(collect([$this->schedule->load('questions')]));

        $this->assertSame([3, 1, 2], array_column($codebook[0]['questions'], 'item'));
    }

    private function question(int $position, int $itemId, string $text, string $type, bool $mandatory): MartQuestion
    {
        return MartQuestion::create([
            'schedule_id' => $this->schedule->id,
            'item_id' => $itemId,
            'position' => $position,
            'text' => $text,
            'type' => $type,
            'config' => [],
            'is_mandatory' => $mandatory,
            'version' => 1,
        ]);
    }

    private function items(): array
    {
        $request = $this->structureRequest($this->project);
        $resource = (new MartApiController)->getProjectStructure($request, $this->project);
        $structure = json_decode(json_encode($resource->toArray($request)), true);

        return collect($structure['questionnaires'])->firstWhere('questionnaireId', 7)['items'];
    }

    private function submit(array $answers): TestResponse
    {
        $case = \App\Cases::where('project_id', $this->project->id)->where('user_id', $this->user->id)->firstOrFail();

        return $this->withToken(self::TOKEN)
            ->postJson("/api/mobile/cases/{$case->id}/submit", [
                'projectId' => $this->project->id,
                'questionnaireId' => 7,
                'userId' => $this->user->email,
                'participantId' => $case->name,
                'questionnaireStarted' => now()->timestamp * 1000,
                'questionnaireDuration' => 1000,
                'answers' => $answers,
                'timestamp' => now()->timestamp * 1000,
                'timezone' => 'Europe/Berlin',
            ]);
    }
}
