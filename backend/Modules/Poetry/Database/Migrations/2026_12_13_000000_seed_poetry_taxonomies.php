<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Modules\Poetry\Support\Initialization\PoetryTaxonomyDefinitions;

/**
 * Seed the poetry taxonomy (occasions / figures / styles) so a fresh database
 * matches the catalog the public API and tests expect. Idempotent — the trait
 * only inserts terms that are missing.
 */
return new class extends Migration
{
    use PoetryTaxonomyDefinitions;

    public function up(): void
    {
        // Rule: no initial data may be inserted on production from this path.
        // The guard is checked before anything else, so a production migrate
        // (fresh install or upgrade) writes zero taxonomy rows here. Existing
        // rows are never modified or deleted: the trait only inserts missing
        // terms and down() is a deliberate no-op. Non-production fresh installs
        // and the test suite still receive the reference taxonomy below.
        if (app()->environment('production')) {
            return;
        }

        if (Schema::hasTable('poetry_terms')) {
            $this->run();
        }
    }

    public function down(): void
    {
        // Taxonomy rows are shared reference data; keep them on rollback.
    }
};
