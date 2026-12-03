<?php

namespace Tests\Feature;

use App\Cases;
use App\Mart\MartDeviceInfo;
use App\Mart\MartProject;
use App\Mart\MartStat;
use App\Project;
use App\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The MART tables know a participant by participant ID and case only. The app
 * still sends `userId`, which is checked against the bearer's account but
 * never stored.
 */
class MartStoresNoEmailTest extends TestCase
{
    private const TOKEN = 'no_email_token_123456789012345678901';

    private string $participantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->forceFill(['api_token' => hash('sha256', self::TOKEN)])->save();
        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => [], 'projectOptions' => ['collectDeviceInfos' => true]]]),
        ]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);

        $this->participantId = 'P' . substr(uniqid(), -6);
        $this->case->update(['name' => $this->participantId, 'duration' => 'startDay:01.01.2025|']);
    }

    private function sendDeviceInfo(array $fields = []): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/mobile/device-infos', [
            'projectId' => $this->project->id,
            'userId' => $this->user->email,
            'participantId' => $this->participantId,
            'os' => 'android',
            'osVersion' => '14',
            'model' => 'Pixel 7',
            'manufacturer' => 'Google',
            'timestamp' => now()->timestamp * 1000,
            'timezone' => 'Europe/Berlin',
            ...$fields,
        ]);
    }

    private function sendStats(): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/mobile/stats', [
            'projectId' => $this->project->id,
            'userId' => $this->user->email,
            'participantId' => $this->participantId,
            'androidUsageStats' => [['packageName' => 'com.example']],
            'timestamp' => now()->timestamp * 1000,
            'timezone' => 'Europe/Berlin',
        ]);
    }

    /** @test */
    public function mart_entries_have_no_email_column()
    {
        $this->assertFalse(Schema::connection('mart')->hasColumn('mart_entries', 'user_id'));
    }

    /** @test */
    public function mart_stats_have_no_email_column()
    {
        $this->assertFalse(Schema::connection('mart')->hasColumn('mart_stats', 'user_id'));
    }

    /** @test */
    public function mart_device_infos_have_no_email_column()
    {
        $this->assertFalse(Schema::connection('mart')->hasColumn('mart_device_info', 'user_id'));
    }

    /** @test */
    public function device_info_is_stored_for_the_case()
    {
        $this->sendDeviceInfo()->assertOk();

        $this->assertSame(['Pixel 7'], MartDeviceInfo::where('case_id', $this->case->id)->pluck('model')->all());
    }

    /** @test */
    public function sending_device_info_again_updates_the_cases_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo(['model' => 'Pixel 8']);

        $this->assertSame(['Pixel 8'], MartDeviceInfo::where('case_id', $this->case->id)->pluck('model')->all());
    }

    /** @test */
    public function device_info_still_refuses_another_accounts_email()
    {
        $other = User::factory()->create();

        $this->sendDeviceInfo(['userId' => $other->email])->assertForbidden();
    }

    /** @test */
    public function the_structure_sends_only_the_cases_own_device_infos()
    {
        $otherProject = Project::factory()->create(['created_by' => $this->user->id, 'inputs' => $this->project->inputs]);
        $otherCase = Cases::factory()->create([
            'project_id' => $otherProject->id,
            'user_id' => User::factory()->create()->id,
            'name' => $this->participantId,
        ]);
        MartDeviceInfo::create([
            'participant_id' => $this->participantId, 'case_id' => $otherCase->id,
            'os' => 'ios', 'os_version' => '18', 'model' => 'Other phone', 'manufacturer' => 'Apple', 'last_updated' => now(),
        ]);
        $this->sendDeviceInfo();

        $structure = $this->withToken(self::TOKEN)
            ->getJson("/api/mobile/projects/{$this->project->id}/structure?participant_id={$this->participantId}");

        $this->assertSame(['Pixel 7'], array_column($structure->json('data.deviceInfos'), 'model'));
    }

    /** @test */
    public function stats_link_the_cases_device()
    {
        $this->sendDeviceInfo();
        $this->sendStats()->assertSuccessful();

        $device = MartDeviceInfo::where('case_id', $this->case->id)->first();
        $this->assertEquals($device->id, MartStat::where('participant_id', $this->participantId)->value('device_id'));
    }
}
