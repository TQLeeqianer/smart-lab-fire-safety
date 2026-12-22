<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MySQL and MariaDB servers that run without explicit_defaults_for_timestamp give the first NOT NULL timestamp
 * column of a table "ON UPDATE CURRENT_TIMESTAMP". Then any change to a row moves that time to now: ending a roll
 * call overwrote when it started, and editing an invitation pushed its expiry forward. This takes the automatic
 * update off every such column (updated_at is left alone) and puts back the roll call start times it overwrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $columns = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, IS_NULLABLE AS n FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'timestamp' AND LOWER(EXTRA) LIKE '%on update%' AND COLUMN_NAME <> 'updated_at'"
        );
        foreach ($columns as $column) {
            $type = $column->n === 'YES' ? 'TIMESTAMP NULL DEFAULT NULL' : 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP';
            DB::statement("ALTER TABLE `{$column->t}` MODIFY `{$column->c}` {$type}");
        }

        // A roll call is created the moment it starts, so its created_at is the true start when ending it moved
        // started_at onto the end time.
        DB::table('roll_calls')->whereNotNull('ended_at')->whereColumn('started_at', 'ended_at')
            ->whereColumn('created_at', '<', 'started_at')
            ->update(['started_at' => DB::raw('created_at'), 'updated_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        // Nothing to undo: putting the automatic update back would only bring the bug back.
    }
};
