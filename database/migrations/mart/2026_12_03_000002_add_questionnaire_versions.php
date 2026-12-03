<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A questionnaire's version, raised by every save that changes what
     * participants see, and the version each submission was answered under.
     * Existing questionnaires start at 1; existing submissions stay empty,
     * since their version can't be known.
     */
    public function up(): void
    {
        $schema = Schema::connection('mart');

        if (! $schema->hasColumn('mart_schedules', 'version')) {
            $schema->table('mart_schedules', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1)->after('questionnaire_id');
            });
        }

        if (! $schema->hasColumn('mart_entries', 'questionnaire_version')) {
            $schema->table('mart_entries', function (Blueprint $table) {
                $table->unsignedInteger('questionnaire_version')->nullable()->after('questionnaire_id');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('mart')->table('mart_entries', function (Blueprint $table) {
            $table->dropColumn('questionnaire_version');
        });
        Schema::connection('mart')->table('mart_schedules', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};
