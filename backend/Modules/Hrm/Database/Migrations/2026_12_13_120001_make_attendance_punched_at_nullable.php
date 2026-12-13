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
            return;
        }
        // Non-destructive rollback: restoring NOT NULL would fail (MySQL) or
        // require deleting punches without a parsed time when any NULL exists —
        // keep the column nullable instead of losing audit rows.
        if (DB::table('hrm_attendance_punches')->whereNull('punched_at')->exists()) {
            return;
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
