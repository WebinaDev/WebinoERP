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
        if (Schema::hasTable('poetry_terms')) {
            $this->run();
        }
    }

    public function down(): void
    {
        // Taxonomy rows are shared reference data; keep them on rollback.
    }
};
