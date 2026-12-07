<?php

namespace Tests\Feature;

use App\Exports\Mart\MartProjectExport;
use App\Mart\MartDeviceInfo;
use App\Mart\MartProject;
use App\Mart\MartStat;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Device infos keep their history: a new row whenever OS, OS version, model
 * or manufacturer differ from the case's latest row, dated when the app
 * detected it.
 */
class MartDeviceInfoHistoryTest extends TestCase
{
    private const TOKEN = 'device_history_token_1234567890123456';

    private const DETECTED_MS = 1796380000123;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user->forceFill(['api_token' => hash('sha256', self::TOKEN)])->save();
        $this->project->update([
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => [], 'projectOptions' => ['collectDeviceInfos' => true]]]),
        ]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
        $this->case->update(['name' => 'PHIST01', 'duration' => 'startDay:01.01.2025|']);
    }

    private function sendDeviceInfo(array $fields = []): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/mobile/device-infos', [
            'projectId' => $this->project->id,
            'userId' => $this->user->email,
            'participantId' => 'PHIST01',
            'os' => 'android',
            'osVersion' => '27.1',
            'model' => 'Pixel 7',
            'manufacturer' => 'Google',
            'timestamp' => self::DETECTED_MS,
            'timezone' => 'Europe/Berlin',
            ...$fields,
        ]);
    }

    private function versions(): array
    {
        return MartDeviceInfo::forCase($this->case->id)->orderBy('id')->pluck('os_version')->all();
    }

    /** @test */
    public function the_same_device_sent_again_adds_no_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo();

        $this->assertSame(['27.1'], $this->versions());
    }

    /** @test */
    public function a_changed_os_version_adds_a_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo(['osVersion' => '27.2']);

        $this->assertSame(['27.1', '27.2'], $this->versions());
    }

    /** @test */
    public function going_back_to_an_earlier_version_adds_a_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo(['osVersion' => '27.2']);
        $this->sendDeviceInfo();

        $this->assertSame(['27.1', '27.2', '27.1'], $this->versions());
    }

    /** @test */
    public function a_changed_model_adds_a_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo(['model' => 'Pixel 8']);

        $this->assertSame(2, MartDeviceInfo::forCase($this->case->id)->count());
    }

    /** @test */
    public function the_row_is_dated_when_the_app_detected_it()
    {
        $this->sendDeviceInfo();

        $device = MartDeviceInfo::forCase($this->case->id)->first();
        $this->assertSame(intdiv(self::DETECTED_MS, 1000), $device->detected_at->getTimestamp());
    }

    /** @test */
    public function stats_link_the_latest_device()
    {
        $this->sendDeviceInfo();
        $latest = $this->sendDeviceInfo(['osVersion' => '27.2'])->json('device_info_id');

        $this->withToken(self::TOKEN)->postJson('/api/mobile/stats', [
            'projectId' => $this->project->id,
            'userId' => $this->user->email,
            'participantId' => 'PHIST01',
            'androidUsageStats' => [['packageName' => 'com.example']],
            'timestamp' => self::DETECTED_MS,
            'timezone' => 'Europe/Berlin',
        ])->assertSuccessful();

        $this->assertEquals($latest, MartStat::where('participant_id', 'PHIST01')->value('device_id'));
    }

    /** @test */
    public function the_export_lists_every_device_row()
    {
        $this->sendDeviceInfo();
        $this->sendDeviceInfo(['osVersion' => '27.2']);

        $this->assertCount(2, (new MartProjectExport($this->project))->sheets()[1]->collection());
    }

    /** @test */
    public function the_export_has_the_detection_time_in_milliseconds()
    {
        $this->sendDeviceInfo();

        $sheet = (new MartProjectExport($this->project))->sheets()[1];
        $row = array_combine($sheet->headings(), $sheet->map($sheet->collection()->first()));

        $this->assertSame(self::DETECTED_MS, $row['detected_at_ts']);
    }
}
