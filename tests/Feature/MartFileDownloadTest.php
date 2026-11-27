<?php

namespace Tests\Feature;

use App\Cases;
use App\Exports\Mart\MartFilesSheet;
use App\Mart\MartAnswer;
use App\Mart\MartEntry;
use App\Mart\MartFile;
use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use App\Project;
use App\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Researchers open the files participants upload through a web route behind
 * the project's view permission; participants read only their own case's.
 */
class MartFileDownloadTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private MartFile $file;

    private MartEntry $entry;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]]),
        ]);
        $this->case->update(['duration' => 'startDay:01.01.2025|lastDay:02.01.2025|']);

        $schedule = MartSchedule::create([
            'mart_project_id' => MartProject::firstOrCreate(['main_project_id' => $this->project->id])->id,
            'questionnaire_id' => $this->project->id * 1000 + 900,
            'name' => 'Photo diary',
            'type' => 'single',
            'timing_config' => ['start_date_time' => ['date' => '2025-01-01', 'time' => '09:00']],
            'notification_config' => [],
        ]);
        $question = MartQuestion::create([
            'schedule_id' => $schedule->id,
            'position' => 1,
            'text' => 'Show us your desk',
            'type' => 'photo',
            'config' => [],
            'is_mandatory' => false,
            'version' => 1,
        ]);
        $this->entry = MartEntry::create([
            'case_id' => $this->case->id,
            'schedule_id' => $schedule->id,
            'questionnaire_id' => $schedule->questionnaire_id,
            'participant_id' => $this->case->name,
            'user_id' => $this->user->email,
            'started_at' => '2025-01-01 10:00:00',
            'completed_at' => '2025-01-01 10:01:00',
            'duration_ms' => 60000,
            'timezone' => 'Europe/Berlin',
            'timestamp' => 1735722060000,
        ]);

        $this->file = $this->storedFile($this->project->id, $this->case->id);
        $this->file->linkToEntry($this->entry->id, $question->uuid);

        MartAnswer::create([
            'entry_id' => $this->entry->id,
            'question_uuid' => $question->uuid,
            'question_version' => 1,
            'answer_value' => json_encode(["/api/mobile/files/{$this->file->id}", $this->file->id]),
        ]);
    }

    /** @test */
    public function a_researcher_of_the_project_gets_the_file_content()
    {
        $this->actingAs($this->user)->get($this->downloadPath())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    /** @test */
    public function the_download_is_the_decrypted_file()
    {
        $response = $this->actingAs($this->user)->get($this->downloadPath());

        $this->assertSame(base64_decode(self::PNG), $response->getContent());
    }

    /** @test */
    public function a_researcher_of_another_project_is_refused()
    {
        $this->actingAs(User::factory()->researcher()->create(['email_verified_at' => now()]))
            ->get($this->downloadPath())
            ->assertForbidden();
    }

    /** @test */
    public function a_file_of_another_project_is_not_found_under_this_project()
    {
        $otherProject = Project::factory()->create(['created_by' => $this->user->id, 'inputs' => '[]']);

        $this->actingAs($this->user)
            ->get("/projects/{$otherProject->id}/mart-files/{$this->file->id}")
            ->assertNotFound();
    }

    /** @test */
    public function the_case_page_links_a_file_answer_to_its_download()
    {
        $answer = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases")
            ->json('data.0.entries.0.mart_answers.0');

        $this->assertSame([['name' => 'desk.png', 'url' => url($this->downloadPath())]], $answer['files']);
    }

    /** @test */
    public function the_files_sheet_carries_the_download_url()
    {
        $sheet = new MartFilesSheet($this->project->id);

        $this->assertSame(url($this->downloadPath()), $sheet->map($this->file)[8]);
    }

    /** @test */
    public function the_case_owner_reads_the_file_through_the_app_route()
    {
        $this->actingAs($this->user, 'api')
            ->get("/api/mobile/files/{$this->file->id}")
            ->assertOk();
    }

    /** @test */
    public function another_participant_of_the_same_project_cannot_read_the_file()
    {
        $participant = User::factory()->create();
        Cases::factory()->create([
            'project_id' => $this->project->id,
            'user_id' => $participant->id,
            'duration' => 'startDay:01.01.2025|',
        ]);

        $this->actingAs($participant, 'api')
            ->getJson("/api/mobile/files/{$this->file->id}")
            ->assertForbidden();
    }

    private function downloadPath(): string
    {
        return "/projects/{$this->project->id}/mart-files/{$this->file->id}";
    }

    private function storedFile(int $projectId, int $caseId): MartFile
    {
        $content = base64_decode(self::PNG);
        $id = (string) \Illuminate\Support\Str::uuid();
        $file = new MartFile([
            'id' => $id,
            'case_id' => $caseId,
            'project_id' => $projectId,
            'file_type' => 'photo',
            'mime_type' => 'image/png',
            'original_name' => 'desk.png',
            'storage_path' => MartFile::generateStoragePath($projectId, $caseId, $id),
            'size' => strlen($content),
            'metadata' => [],
        ]);
        $file->storeEncrypted($content);
        $file->save();

        return $file;
    }
}
