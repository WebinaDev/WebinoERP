<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Incremental (non-destructive) follow-up for existing databases:
// platform_metric_snapshots.server_id and platform_metric_rollups_hourly.server_id
// must be nullable because project/resource/service-scope snapshots carry no server.
// The original create migration stays untouched (already applied in the wild);
// fresh databases run it (NOT NULL) and then this change brings them to the same
// end state as databases that migrate here for the first time. Idempotent on
// every path: columns that are already nullable (or missing) are skipped.
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['platform_metric_snapshots', 'platform_metric_rollups_hourly'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'server_id')) {
                continue;
            }
            if ($this->isNullable($table, 'server_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('server_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'server_id')) {
                continue;
            }
            if (! $this->isNullable($table, 'server_id')) {
                continue;
            }
            // Non-destructive rollback: restoring NOT NULL would fail (MySQL) or
            // require deleting scope-less rows when any NULL exists — keep the
            // column nullable instead of losing data.
            if (DB::table($table)->whereNull('server_id')->exists()) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('server_id')->change();
            });
        }
    }

    private function isNullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $col) {
            if (($col['name'] ?? null) === $column) {
                return (bool) ($col['nullable'] ?? false);
            }
        }

        return false;
    }
};
