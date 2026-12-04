<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Device infos become a history: each row is a device state, dated when
     * the app detected it (`detected_at`, plus the app's raw milliseconds).
     * Submissions keep the app's raw start time in milliseconds, which
     * `started_at` rounds to the second. Existing rows leave the raw columns
     * empty.
     */
    public function up(): void
    {
        $schema = Schema::connection('mart');

        if ($schema->hasColumn('mart_device_info', 'last_updated')) {
            $schema->table('mart_device_info', function (Blueprint $table) {
                $table->renameColumn('last_updated', 'detected_at');
            });
        }

        if (! $schema->hasColumn('mart_device_info', 'detected_at_ms')) {
            $schema->table('mart_device_info', function (Blueprint $table) {
                $table->unsignedBigInteger('detected_at_ms')->nullable()->after('detected_at');
            });
        }

        if (! $schema->hasColumn('mart_entries', 'started_at_ms')) {
            $schema->table('mart_entries', function (Blueprint $table) {
                $table->unsignedBigInteger('started_at_ms')->nullable()->after('started_at');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('mart');

        $schema->table('mart_entries', function (Blueprint $table) {
            $table->dropColumn('started_at_ms');
        });
        $schema->table('mart_device_info', function (Blueprint $table) {
            $table->dropColumn('detected_at_ms');
            $table->renameColumn('detected_at', 'last_updated');
        });
    }
};
