<?php

use App\Casts\CompressedJson;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COLUMNS = ['android_usage_stats', 'android_event_stats'];

    /**
     * The Android stats columns hold gzip bytes (App\Casts\CompressedJson), so
     * they are binary. Existing rows keep their plain JSON bytes, which the
     * cast still reads. LONGBLOB is needed because BLOB stops at 64 KB.
     * SQLite takes binary values in any column.
     */
    public function up(): void
    {
        $connection = DB::connection('mart');

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('ALTER TABLE mart_stats MODIFY android_usage_stats LONGBLOB NULL, MODIFY android_event_stats LONGBLOB NULL');
        }
    }

    public function down(): void
    {
        $connection = DB::connection('mart');

        // Fetch IDs only so one large JSON row is loaded at a time.
        $connection->table('mart_stats')
            ->select('id')
            ->chunkById(100, function ($idRows) use ($connection) {
                foreach ($idRows as $idRow) {
                    $row = $connection->table('mart_stats')
                        ->where('id', $idRow->id)
                        ->first(['id', ...self::COLUMNS]);
                    if ($row === null) {
                        continue;
                    }

                    $plain = [];

                    foreach (self::COLUMNS as $column) {
                        $value = $row->{$column};

                        if (is_string($value) && str_starts_with($value, CompressedJson::GZIP_MAGIC)) {
                            $json = @gzdecode($value);

                            if ($json === false) {
                                throw new RuntimeException("Failed to decompress {$column} on mart_stats row {$row->id}.");
                            }

                            $plain[$column] = $json;
                        }
                    }

                    if ($plain !== []) {
                        $connection->table('mart_stats')->where('id', $row->id)->update($plain);
                    }
                }
            });

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            // MySQL refuses to build JSON from binary bytes (error 3144), so the
            // columns become utf8mb4 text before they become JSON.
            $connection->statement('ALTER TABLE mart_stats MODIFY android_usage_stats LONGTEXT CHARACTER SET utf8mb4 NULL, MODIFY android_event_stats LONGTEXT CHARACTER SET utf8mb4 NULL');
            $connection->statement('ALTER TABLE mart_stats MODIFY android_usage_stats JSON NULL, MODIFY android_event_stats JSON NULL');
        }
    }
};
