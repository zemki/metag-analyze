<?php

namespace Tests\Feature;

use App\Cases;
use App\Exports\Mart\MartDeviceInfoSheet;
use App\Exports\Mart\MartEntriesSheet;
use App\Exports\Mart\MartStatsSheet;
use App\Mart\MartProject;
use App\User;
use Tests\TestCase;

/**
 * Researchers never see a MART participant's email: the case list, its
 * search, the Notification Center and the export know the participant ID
 * only. MeTag projects keep showing emails.
 */
class MartParticipantEmailTest extends TestCase
{
    private const EMAIL = 'participant@example.org';

    private Cases $participantCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => []]]),
        ]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);

        $this->participantCase = Cases::factory()->create([
            'project_id' => $this->project->id,
            'user_id' => User::factory()->create(['email' => self::EMAIL])->id,
            'name' => 'P1A2B3C',
            'duration' => 'startDay:01.01.2025|',
        ]);
    }

    /** @test */
    public function the_case_list_sends_no_email_for_a_mart_participant()
    {
        $case = collect($this->cases()->json('data'))->firstWhere('name', 'P1A2B3C');

        $this->assertArrayNotHasKey('email', $case['user']);
    }

    /** @test */
    public function the_case_list_sends_no_profile_name_for_a_mart_participant()
    {
        $case = collect($this->cases()->json('data'))->firstWhere('name', 'P1A2B3C');

        $this->assertArrayNotHasKey('profile', $case['user']);
    }

    /** @test */
    public function a_mart_case_is_not_found_by_its_email()
    {
        $this->assertSame([], $this->cases(['search' => 'participant@'])->json('data'));
    }

    /** @test */
    public function a_mart_case_is_still_found_by_its_participant_id()
    {
        $this->assertSame(['P1A2B3C'], array_column($this->cases(['search' => 'P1A2'])->json('data'), 'name'));
    }

    /** @test */
    public function a_metag_case_list_still_sends_the_email()
    {
        $this->project->update(['inputs' => '[]']);
        $case = collect($this->cases()->json('data'))->firstWhere('name', 'P1A2B3C');

        $this->assertSame(self::EMAIL, $case['user']['email']);
    }

    /** @test */
    public function the_notification_center_shows_no_mart_participant_email()
    {
        $this->actingAs($this->user)
            ->get("/projects/{$this->project->id}/notifications")
            ->assertOk()
            ->assertDontSee(self::EMAIL);
    }

    /** @test */
    public function the_notification_center_sends_no_tokens()
    {
        $this->participantCase->user->forceFill(['api_token' => hash('sha256', 'secret-token')])->save();

        $this->actingAs($this->user)
            ->get("/projects/{$this->project->id}/notifications")
            ->assertDontSee(hash('sha256', 'secret-token'));
    }

    /** @test */
    public function the_notification_center_sends_no_device_tokens()
    {
        $this->participantCase->user->forceFill(['deviceID' => ['fcm-secret-device-token']])->save();

        $this->actingAs($this->user)
            ->get("/projects/{$this->project->id}/notifications")
            ->assertDontSee('fcm-secret-device-token');
    }

    /** @test */
    public function the_notification_center_sends_the_device_count()
    {
        $this->participantCase->user->forceFill(['deviceID' => ['token-a', 'token-b']])->save();

        $this->actingAs($this->user)
            ->get("/projects/{$this->project->id}/notifications")
            ->assertSee('&quot;device_count&quot;:2', false);
    }

    /** @test */
    public function the_entries_sheet_has_no_user_column()
    {
        $this->assertNotContains('user_id', (new MartEntriesSheet(collect(), []))->headings());
    }

    /** @test */
    public function the_device_info_sheet_has_no_user_column()
    {
        $this->assertNotContains('user_id', (new MartDeviceInfoSheet([]))->headings());
    }

    /** @test */
    public function the_stats_sheet_has_no_user_column()
    {
        $this->assertNotContains('user_id', (new MartStatsSheet(MartProject::where('main_project_id', $this->project->id)->value('id')))->headings());
    }

    private function cases(array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases?".http_build_query($query))
            ->assertOk();
    }
}
