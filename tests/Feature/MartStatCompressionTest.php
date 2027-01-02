<?php

namespace Tests\Feature;

use App\Casts\CompressedJson;
use App\Exports\Mart\MartStatsSheet;
use App\Http\Controllers\MartApiController;
use App\Mart\MartProject;
use App\Mart\MartStat;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The Android stats columns of `mart_stats` hold gzip bytes, and rows with
 * plain JSON stay readable.
 */
class MartStatCompressionTest extends TestCase
{
    private MartProject $martProject;

    private string $participantId;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update([
            'inputs' => json_encode([
                ['type' => 'mart', 'projectOptions' => [
                    'startDateAndTime' => ['date' => '2025-01-01', 'time' => '00:00'],
                    'endDateAndTime' => ['date' => '2025-12-31', 'time' => '23:59'],
                ]],
            ]),
        ]);
        $this->martProject = MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
        $this->participantId = 'PGZ-' . uniqid();
    }

    private function usageStats(): array
    {
        return array_map(fn (int $i) => [
            'packageName' => 'com.example.app',
            'appName' => 'Notizen für Käfer / Beta',
            'totalTimeInForeground' => 1000 + $i,
        ], range(0, 1999));
    }

    private function eventStats(): array
    {
        return array_map(fn (int $i) => [
            'packageName' => 'com.example.app',
            'eventType' => 1,
            'timeStamp' => 1700000000000 + $i * 1000,
        ], range(0, 4999));
    }

    private function createStat(array $fields = []): MartStat
    {
        return MartStat::create([
            'mart_project_id' => $this->martProject->id,
            'participant_id' => $this->participantId,
            'timestamp' => 1700000100,
            'timezone' => 'Europe/Berlin',
            ...$fields,
        ]);
    }

    private function createLargeStat(): MartStat
    {
        return $this->createStat([
            'android_usage_stats' => $this->usageStats(),
            'android_event_stats' => $this->eventStats(),
        ]);
    }

    private function rawValue(int $id, string $column): ?string
    {
        return DB::connection('mart')->table('mart_stats')->where('id', $id)->value($column);
    }

    /** @test */
    public function usage_stats_are_stored_as_gzip()
    {
        $stat = $this->createLargeStat();

        $this->assertStringStartsWith(CompressedJson::GZIP_MAGIC, $this->rawValue($stat->id, 'android_usage_stats'));
    }

    /** @test */
    public function event_stats_are_stored_as_gzip()
    {
        $stat = $this->createLargeStat();

        $this->assertStringStartsWith(CompressedJson::GZIP_MAGIC, $this->rawValue($stat->id, 'android_event_stats'));
    }

    /** @test */
    public function stored_usage_stats_take_under_a_fifth_of_their_json()
    {
        $stat = $this->createLargeStat();

        $this->assertLessThan(
            strlen(json_encode($this->usageStats())) * 0.2,
            strlen($this->rawValue($stat->id, 'android_usage_stats')),
        );
    }

    /** @test */
    public function stored_event_stats_take_under_a_fifth_of_their_json()
    {
        $stat = $this->createLargeStat();

        $this->assertLessThan(
            strlen(json_encode($this->eventStats())) * 0.2,
            strlen($this->rawValue($stat->id, 'android_event_stats')),
        );
    }

    /** @test */
    public function usage_stats_read_back_unchanged()
    {
        $stat = $this->createLargeStat();

        $this->assertSame($this->usageStats(), MartStat::find($stat->id)->android_usage_stats);
    }

    /** @test */
    public function event_stats_read_back_unchanged()
    {
        $stat = $this->createLargeStat();

        $this->assertSame($this->eventStats(), MartStat::find($stat->id)->android_event_stats);
    }

    /** @test */
    public function the_export_row_holds_the_stats_as_json()
    {
        $stat = $this->createLargeStat();

        $row = (new MartStatsSheet($this->martProject->id))->map(MartStat::find($stat->id));

        $this->assertSame(
            [json_encode($this->usageStats()), json_encode($this->eventStats())],
            [$row[4], $row[5]],
        );
    }

    /** @test */
    public function missing_stats_stay_sql_null()
    {
        $stat = $this->createStat(['android_usage_stats' => null]);

        $this->assertNull($this->rawValue($stat->id, 'android_usage_stats'));
    }

    /** @test */
    public function where_not_null_finds_only_rows_with_usage_stats()
    {
        $this->createStat(['android_usage_stats' => null]);
        $withStats = $this->createStat(['android_usage_stats' => [['packageName' => 'com.example.app']]]);

        $found = MartStat::forParticipant($this->participantId)->whereNotNull('android_usage_stats')->pluck('id')->all();

        $this->assertSame([$withStats->id], $found);
    }

    /** @test */
    public function the_structure_dates_the_last_submit_that_has_usage_stats()
    {
        $this->case->update(['name' => $this->participantId]);
        $this->createStat(['android_usage_stats' => [['packageName' => 'com.example.app']], 'timestamp' => 1700000500]);
        $this->createStat(['android_usage_stats' => null, 'timestamp' => 1700000900]);

        $request = $this->structureRequest($this->project, ['participant_id' => $this->participantId]);
        $structure = (new MartApiController)->getProjectStructure($request, $this->project)->toArray($request);

        $this->assertSame(['timestamp' => 1700000500], $structure['lastAndroidStatsSubmit']);
    }

    /** @test */
    public function a_plain_json_row_still_reads()
    {
        $id = DB::connection('mart')->table('mart_stats')->insertGetId([
            'mart_project_id' => $this->martProject->id,
            'participant_id' => $this->participantId,
            'android_usage_stats' => json_encode([['packageName' => 'com.example.plain']]),
            'timestamp' => 1700000100,
            'timezone' => 'Europe/Berlin',
        ]);

        $this->assertSame([['packageName' => 'com.example.plain']], MartStat::find($id)->android_usage_stats);
    }

    /** @test */
    public function an_empty_list_reads_back_as_an_empty_list()
    {
        $stat = $this->createStat(['android_event_stats' => []]);

        $this->assertSame([], MartStat::find($stat->id)->android_event_stats);
    }

    /** @test */
    public function an_empty_list_is_stored_as_gzip()
    {
        $stat = $this->createStat(['android_event_stats' => []]);

        $this->assertStringStartsWith(CompressedJson::GZIP_MAGIC, $this->rawValue($stat->id, 'android_event_stats'));
    }

    /** @test */
    public function damaged_gzip_bytes_throw()
    {
        $stat = (new MartStat)->setRawAttributes(['android_event_stats' => CompressedJson::GZIP_MAGIC . 'not gzip']);

        $this->expectException(\RuntimeException::class);

        $stat->android_event_stats;
    }

    /**
     * `mart` is an in-memory SQLite database here: an ALTER TABLE on the MySQL
     * test database would commit the test's transaction and change its schema.
     *
     * @test
     */
    public function rolling_back_the_migration_restores_plain_json()
    {
        config(['database.connections.mart' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('mart');
        Schema::connection('mart')->create('mart_stats', function (Blueprint $table) {
            $table->id();
            $table->json('android_usage_stats')->nullable();
            $table->json('android_event_stats')->nullable();
        });

        $json = '[{"packageName":"com.example.app"}]';
        DB::connection('mart')->table('mart_stats')->insert([
            ['android_usage_stats' => gzencode($json), 'android_event_stats' => gzencode($json)],
            ['android_usage_stats' => $json, 'android_event_stats' => null],
        ]);

        (require database_path('migrations/mart/2027_01_02_000001_compress_mart_stats_blobs.php'))->down();

        $rows = DB::connection('mart')->table('mart_stats')->orderBy('id')->get(['android_usage_stats', 'android_event_stats']);

        $this->assertSame(
            [
                ['android_usage_stats' => $json, 'android_event_stats' => $json],
                ['android_usage_stats' => $json, 'android_event_stats' => null],
            ],
            $rows->map(fn ($row) => (array) $row)->all(),
        );
    }
}
