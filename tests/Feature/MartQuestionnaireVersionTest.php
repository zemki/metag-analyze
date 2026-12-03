<?php

namespace Tests\Feature;

use App\Exports\Mart\MartEntriesSheet;
use App\Mart\MartEntry;
use App\Mart\MartProject;
use App\Mart\MartSchedule;
use App\Project;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A questionnaire's version goes up with every save that changes what
 * participants see: its name, introductory text, or items (order, ID, text,
 * type, settings, required, media). Each submission keeps the version it was
 * answered under, and the export shows it.
 */
class MartQuestionnaireVersionTest extends TestCase
{
    private const TOKEN = 'version_token_1234567890123456789012';

    private MartProject $martProject;

    private MartSchedule $schedule;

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

        $this->storeQuestionnaire()->assertOk();
        $this->schedule = MartSchedule::forProject($this->martProject->id)->where('questionnaire_id', 4)->firstOrFail();
    }

    private function item(string $text, int $itemId = 1, array $fields = []): array
    {
        return ['text' => $text, 'type' => 'text', 'mandatory' => false, 'item_id' => $itemId, ...$fields];
    }

    private function storeQuestionnaire(): TestResponse
    {
        return $this->actingAs($this->user)->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => 4,
            'name' => 'Evening',
            'type' => 'single',
            'show_progress_bar' => true,
            'show_notifications' => false,
            'questions' => [$this->item('How was your day?'), $this->item('Anything else?', 2)],
        ]);
    }

    /** The items as saved, sent back with their uuids, as the editor does. */
    private function savedItems(): array
    {
        return $this->schedule->questions()->orderBy('position')->get()
            ->map(fn ($question) => [
                'uuid' => $question->uuid,
                'text' => $question->text,
                'type' => $question->type,
                'mandatory' => (bool) $question->is_mandatory,
                'item_id' => $question->item_id,
                'config' => $question->config ?? [],
            ])->all();
    }

    private function save(array $questions, array $fields = []): TestResponse
    {
        return $this->actingAs($this->user)->putJson("/questionnaires/{$this->schedule->id}/questions", [
            'name' => 'Evening',
            ...$fields,
            'questions' => $questions,
        ]);
    }

    private function version(): int
    {
        return $this->schedule->fresh()->version;
    }

    /** @test */
    public function a_new_questionnaire_starts_at_version_one()
    {
        $this->assertSame(1, $this->version());
    }

    /** @test */
    public function saving_without_a_change_keeps_the_version()
    {
        $this->save($this->savedItems())->assertOk();

        $this->assertSame(1, $this->version());
    }

    /** @test */
    public function changing_an_item_text_raises_the_version()
    {
        $items = $this->savedItems();
        $items[0]['text'] = 'How was your evening?';
        $this->save($items)->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function making_an_item_required_raises_the_version()
    {
        $items = $this->savedItems();
        $items[1]['mandatory'] = true;
        $this->save($items)->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function reordering_items_raises_the_version()
    {
        $this->save(array_reverse($this->savedItems()))->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function removing_an_item_raises_the_version()
    {
        $this->save([$this->savedItems()[0]])->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function adding_an_item_raises_the_version()
    {
        $this->save([...$this->savedItems(), $this->item('New one', 3)])->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function changing_the_introductory_text_raises_the_version()
    {
        $this->save($this->savedItems(), ['introductory_text' => 'Welcome back'])->assertOk();

        $this->assertSame(2, $this->version());
    }

    /** @test */
    public function changing_only_the_timing_keeps_the_version()
    {
        $this->save($this->savedItems(), ['start_date_time' => ['date' => '2026-06-01', 'time' => '10:00']])->assertOk();

        $this->assertSame(1, $this->version());
    }

    /** @test */
    public function two_changing_saves_reach_version_three()
    {
        $items = $this->savedItems();
        $items[0]['text'] = 'Second';
        $this->save($items);
        $items = $this->savedItems();
        $items[0]['text'] = 'Third';
        $this->save($items);

        $this->assertSame(3, $this->version());
    }

    /** @test */
    public function a_submission_keeps_the_version_it_was_answered_under()
    {
        $this->schedule->update(['version' => 3]);
        $this->user->forceFill(['api_token' => hash('sha256', self::TOKEN)])->save();
        $this->case->update([
            'name' => 'P' . substr(uniqid(), -6),
            'duration' => 'startDay:' . now()->subDay()->format('d.m.Y') . '|',
        ]);

        $this->withToken(self::TOKEN)->postJson("/api/mobile/cases/{$this->case->id}/submit", [
            'projectId' => $this->project->id,
            'questionnaireId' => 4,
            'userId' => $this->user->email,
            'participantId' => $this->case->name,
            'questionnaireStarted' => now()->timestamp * 1000,
            'questionnaireDuration' => 1000,
            'answers' => ['1' => 'Fine'],
            'timestamp' => now()->timestamp * 1000,
            'timezone' => 'Europe/Berlin',
        ])->assertSuccessful();

        $this->assertSame(3, MartEntry::where('case_id', $this->case->id)->value('questionnaire_version'));
    }

    /** @test */
    public function the_export_has_a_questionnaire_version_column_after_the_questionnaire()
    {
        $headings = (new MartEntriesSheet(collect([$this->schedule]), [$this->schedule->id]))->headings();

        $this->assertSame('questionnaire_version', $headings[array_search('questionnaire', $headings) + 1]);
    }

    /** @test */
    public function the_export_shows_each_submissions_version()
    {
        $entry = MartEntry::create([
            'case_id' => $this->case->id,
            'schedule_id' => $this->schedule->id,
            'questionnaire_id' => 4,
            'questionnaire_version' => 2,
            'participant_id' => 'P1',
            'started_at' => now(),
            'completed_at' => now(),
            'duration_ms' => 1000,
            'timezone' => 'Europe/Berlin',
            'timestamp' => now()->timestamp * 1000,
        ]);

        $row = (new MartEntriesSheet(collect([$this->schedule]), [$this->schedule->id]))->map($entry->load('answers'));

        $this->assertSame(2, $row[2]);
    }

    /** @test */
    public function a_duplicated_project_starts_its_questionnaires_at_version_one()
    {
        $this->schedule->update(['version' => 5]);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}/duplicate");

        $copy = Project::where('id', '!=', $this->project->id)->where('created_by', $this->user->id)->latest('id')->first();
        $this->assertSame([1], MartSchedule::forProject($copy->martProject()->id)->pluck('version')->all());
    }
}
