<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each question stores the item number the app knows it by (itemId), so
     * moving a question no longer changes its number. Saved questions get
     * the number the app already used: their place in position order + 1,
     * display items included.
     */
    public function up(): void
    {
        $schema = Schema::connection('mart');

        if (! $schema->hasColumn('mart_questions', 'item_id')) {
            $schema->table('mart_questions', function (Blueprint $table) {
                $table->unsignedSmallInteger('item_id')->nullable()->after('schedule_id');
            });
        }

        // Numbers first: the unique index comes once every row has its own.
        $this->fillItemIds();

        if (! $schema->hasIndex('mart_questions', ['schedule_id', 'item_id'], 'unique')) {
            $schema->table('mart_questions', function (Blueprint $table) {
                $table->unique(['schedule_id', 'item_id']);
            });
        }
    }

    /**
     * Numbers every question without an item_id, per questionnaire, in
     * position order after the highest number already there. Query builder,
     * so `updated_at` keeps its value and no model hooks fire.
     */
    public function fillItemIds(): void
    {
        $db = DB::connection('mart');

        $scheduleIds = $db->table('mart_questions')->whereNull('item_id')->distinct()->pluck('schedule_id');

        foreach ($scheduleIds as $scheduleId) {
            $next = (int) $db->table('mart_questions')->where('schedule_id', $scheduleId)->max('item_id') + 1;

            $uuids = $db->table('mart_questions')
                ->where('schedule_id', $scheduleId)
                ->whereNull('item_id')
                ->orderBy('position')
                ->orderBy('created_at')
                ->orderBy('uuid')
                ->pluck('uuid');

            foreach ($uuids as $uuid) {
                $db->table('mart_questions')->where('uuid', $uuid)->update(['item_id' => $next++]);
            }
        }
    }

    public function down(): void
    {
        Schema::connection('mart')->table('mart_questions', function (Blueprint $table) {
            $table->dropUnique(['schedule_id', 'item_id']);
            $table->dropColumn('item_id');
        });
    }
};
