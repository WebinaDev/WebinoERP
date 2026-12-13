<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Incremental (non-destructive) follow-up for existing databases:
// hrm_attendance_punches.punched_at must be nullable so ZKTeco/CMS imports can
// keep punches whose timestamp could not be parsed (kept for auditing without a
// known time). The original roadmap-batch migration stays untouched (already
// applied in the wild); fresh databases run it (NOT NULL) and then this change
// brings them to the same end state as databases that migrate here for the first
// time. Idempotent on every path: an already-nullable column is skipped.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hrm_attendance_punches') || ! Schema::hasColumn('hrm_attendance_punches', 'punched_at')) {
            return;
        }
        if ($this->isNullable()) {
            return;
        }

        Schema::table('hrm_attendance_punches', function (Blueprint $t) {
            $t->dateTime('punched_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('hrm_attendance_punches') || ! Schema::hasColumn('hrm_attendance_punches', 'punched_at')) {
            return;
        }
        if (! $this->isNullable()) {
            return; // already at the rolled-back structure
        }
        // Read-only pre-flight: any NULL punch means NOT NULL cannot come back
        // without destroying audit rows. Fail loudly instead of silently
        // skipping: Migrator::runDown() only removes the repository record
        // AFTER down() returns, so throwing keeps migrations table == schema,
        // and nothing is deleted or modified here.
        $nulls = (int) DB::table('hrm_attendance_punches')->whereNull('punched_at')->count();
        if ($nulls > 0) {
            throw new RuntimeException(
                "Rollback refused: cannot restore NOT NULL on hrm_attendance_punches.punched_at ({$nulls} NULL row(s)). "
                .'No rows were deleted or modified. Repair or remove the NULL rows first, then run the rollback again.'
            );
        }

        Schema::table('hrm_attendance_punches', function (Blueprint $t) {
            $t->dateTime('punched_at')->change();
        });
    }

    private function isNullable(): bool
    {
        foreach (Schema::getColumns('hrm_attendance_punches') as $col) {
            if (($col['name'] ?? null) === 'punched_at') {
                return (bool) ($col['nullable'] ?? false);
            }
        }

        return false;
    }
};
