<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The poetry taxonomy seed migration must insert NOTHING on production,
 * must never modify or delete rows that already exist, and must still serve
 * fresh non-production installs and the test suite with the reference terms.
 *
 * Every test runs on phpunit's isolated in-memory sqlite connection.
 */
class PoetryTaxonomySeedMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_FILE = 'Modules/Poetry/Database/Migrations/2026_12_13_000000_seed_poetry_taxonomies.php';

    /** 6 occasions + 19 figures + 10 styles. */
    private const EXPECTED_TOTAL = 35;

    private function seedMigration(): object
    {
        return require base_path(self::MIGRATION_FILE);
    }

    private function clearTerms(): void
    {
        DB::table('poetry_terms')->delete();
    }

    public function test_testing_environment_seeds_the_reference_taxonomy(): void
    {
        $this->clearTerms();

        // Control: phpunit.xml forces APP_ENV=testing — assert it, so the
        // positive expectations can never silently run under another env.
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->environment('production'));

        $migration = $this->seedMigration();
        $migration->up();

        $this->assertSame(self::EXPECTED_TOTAL, DB::table('poetry_terms')->count());
        $this->assertSame(
            'محرم',
            DB::table('poetry_terms')->where('kind', 'occasion')->where('slug', 'muharram')->value('name')
        );

        // The migration object uses the trait, so its class exposes the
        // definition constants (trait constants are not reachable directly).
        $definitions = [
            'occasion' => $migration::OCCASIONS,
            'figure' => $migration::FIGURES,
            'style' => $migration::STYLES,
        ];
        foreach ($definitions as $kind => $terms) {
            foreach ($terms as $slug => $name) {
                $this->assertDatabaseHas('poetry_terms', ['kind' => $kind, 'slug' => $slug, 'name' => $name]);
            }
        }
    }

    public function test_production_environment_inserts_no_seed_data(): void
    {
        $this->clearTerms();

        $this->app->detectEnvironment(fn () => 'production');
        // Control: prove the environment really flipped before trusting "0 rows".
        $this->assertTrue(app()->environment('production'));

        $this->seedMigration()->up();

        $this->assertSame(0, DB::table('poetry_terms')->count());
    }

    public function test_production_never_touches_taxonomy_rows_that_already_exist(): void
    {
        $this->clearTerms();
        DB::table('poetry_terms')->insert([
            ['kind' => 'occasion', 'slug' => 'legacy-1', 'name' => 'موجود قدیمی', 'sort' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['kind' => 'style', 'slug' => 'legacy-2', 'name' => 'سبک قدیمی', 'sort' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue(app()->environment('production'));

        $this->seedMigration()->up();

        $this->assertSame(2, DB::table('poetry_terms')->count());
        $this->assertDatabaseHas('poetry_terms', ['kind' => 'occasion', 'slug' => 'legacy-1', 'name' => 'موجود قدیمی']);
        $this->assertDatabaseHas('poetry_terms', ['kind' => 'style', 'slug' => 'legacy-2', 'name' => 'سبک قدیمی']);
    }

    public function test_up_is_idempotent_and_never_overwrites_user_owned_rows(): void
    {
        $this->clearTerms();
        $migration = $this->seedMigration();
        $migration->up();
        $migration->up(); // a second run must not duplicate anything

        // User-owned data: a custom term plus an edited display name.
        DB::table('poetry_terms')->insert([
            'kind' => 'occasion',
            'slug' => 'custom-eid',
            'name' => 'عید نوروز',
            'sort' => 99,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('poetry_terms')->where('kind', 'occasion')->where('slug', 'muharram')->update(['name' => 'محرم (ویرایش‌شده)']);

        $migration->up();
        $migration->up();

        $this->assertSame(self::EXPECTED_TOTAL + 1, DB::table('poetry_terms')->count());
        $this->assertDatabaseHas('poetry_terms', ['kind' => 'occasion', 'slug' => 'custom-eid', 'name' => 'عید نوروز']);
        $this->assertSame(
            'محرم (ویرایش‌شده)',
            DB::table('poetry_terms')->where('kind', 'occasion')->where('slug', 'muharram')->value('name')
        );
        $this->assertSame(
            0,
            DB::table('poetry_terms')->groupBy('kind', 'slug')->havingRaw('COUNT(*) > 1')->count(),
            're-running up() must never create duplicate (kind, slug) rows'
        );
    }
}
