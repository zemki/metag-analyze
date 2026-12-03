<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BATCH_SIZE = 500;

    private const TABLES = ['mart_entries', 'mart_stats', 'mart_device_info'];

    /**
     * The MART tables know a participant by participant ID and case only.
     * Device infos have no project column, so they get the case: existing
     * rows find it through participant ID plus the owner's email, and rows
     * that match no case stay empty. Then the email columns go.
     */
    public function up(): void
    {
        $schema = Schema::connection('mart');

        if (! $schema->hasColumn('mart_device_info', 'case_id')) {
            $schema->table('mart_device_info', function (Blueprint $table) {
                $table->unsignedBigInteger('case_id')->nullable()->after('participant_id'); // References main.cases.id (no FK - cross-DB)
                $table->index('case_id');
            });
        }

        if ($schema->hasColumn('mart_device_info', 'user_id')) {
            $this->fillDeviceInfoCases();

            // Tables built before MART had its own migrations may lack it.
            if ($schema->hasIndex('mart_device_info', ['user_id'])) {
                $schema->table('mart_device_info', function (Blueprint $table) {
                    $table->dropIndex(['user_id']);
                });
            }
        }

        foreach (self::TABLES as $tableName) {
            if ($schema->hasColumn($tableName, 'user_id')) {
                $schema->table($tableName, function (Blueprint $table) {
                    $table->dropColumn('user_id');
                });
            }
        }
    }

    /**
     * Emails are compared without case, as login does. Should the same
     * person hold the same participant ID in two projects, the newest case
     * wins. Query builder, so `updated_at` keeps its value.
     */
    private function fillDeviceInfoCases(): void
    {
        DB::connection('mart')->table('mart_device_info')
            ->whereNull('case_id')
            ->select('id', 'participant_id', 'user_id')
            ->chunkById(self::BATCH_SIZE, function ($devices) {
                $caseIds = DB::connection('mysql')->table('cases')
                    ->join('users', 'users.id', '=', 'cases.user_id')
                    ->whereIn('cases.name', $devices->pluck('participant_id')->unique())
                    ->orderBy('cases.id')
                    ->get(['cases.id', 'cases.name', 'users.email'])
                    ->mapWithKeys(fn ($case) => [$this->key($case->name, $case->email) => $case->id]);

                foreach ($devices as $device) {
                    $caseId = $caseIds[$this->key($device->participant_id, $device->user_id)] ?? null;
                    if ($caseId !== null) {
                        DB::connection('mart')->table('mart_device_info')
                            ->where('id', $device->id)
                            ->update(['case_id' => $caseId]);
                    }
                }
            });
    }

    private function key(?string $participantId, ?string $email): string
    {
        return $participantId . '|' . mb_strtolower(trim((string) $email));
    }

    /**
     * The columns come back empty: the emails are gone.
     */
    public function down(): void
    {
        $schema = Schema::connection('mart');

        foreach (self::TABLES as $tableName) {
            if (! $schema->hasColumn($tableName, 'user_id')) {
                $schema->table($tableName, function (Blueprint $table) {
                    $table->string('user_id')->nullable()->after('participant_id');
                });
            }
        }

        $schema->table('mart_device_info', function (Blueprint $table) {
            $table->index('user_id');
            $table->dropIndex(['case_id']);
            $table->dropColumn('case_id');
        });
    }
};
