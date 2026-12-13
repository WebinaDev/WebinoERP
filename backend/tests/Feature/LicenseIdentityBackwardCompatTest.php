<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Core\Entities\CoreLicense;
use Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\SeedsRbac;
use Tests\TestCase;

/**
 * Licenses carry their own stored identity (project_name/logo_url) — there is
 * no customer relation to guess from. Stored values must survive unrelated
 * updates, an absent logo must stay absent (frontend empty state), and no
 * customer identity may ever be invented for the payload.
 */
class LicenseIdentityBackwardCompatTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->seedLicensedModules();
    }

    private function actingAsSystemManager(): User
    {
        $user = User::factory()->create();
        if (! $user->hasRole(RolesAndPermissionsSeeder::ROLE_SYSTEM_MANAGER)) {
            $user->assignRole(RolesAndPermissionsSeeder::ROLE_SYSTEM_MANAGER);
        }
        Sanctum::actingAs($user);

        return $user;
    }

    private function licenseFromList(int $id): array
    {
        $res = $this->getJson('/api/v1/core/licenses');
        $res->assertOk();
        $row = collect($res->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($row, 'license row missing from list payload');

        return $row;
    }

    public function test_stored_license_identity_survives_unrelated_updates(): void
    {
        $this->actingAsSystemManager();

        $created = $this->postJson('/api/v1/core/licenses', [
            'project_name' => 'وبینا داشبورد',
            'domain' => 'dash.example.com',
            'product' => 'webinodashboard',
            'logo_url' => 'https://cdn.example.com/lic.png',
        ]);
        $created->assertCreated();
        $id = (int) $created->json('data.id');

        // Status-only update must not wipe name/logo (backward compatibility).
        $this->patchJson('/api/v1/core/licenses/'.$id, ['status' => 'inactive'])->assertOk();
        $row = $this->licenseFromList($id);
        $this->assertSame('وبینا داشبورد', $row['project_name']);
        $this->assertSame('https://cdn.example.com/lic.png', $row['logo_url']);

        // Explicitly clearing the logo stays cleared; nothing is guessed to
        // fill the gap and no customer identity appears in the payload.
        $this->patchJson('/api/v1/core/licenses/'.$id, ['logo_url' => null])->assertOk();
        $row2 = $this->licenseFromList($id);
        $this->assertNull($row2['logo_url']);
        $this->assertSame('وبینا داشبورد', $row2['project_name']);
        $this->assertArrayNotHasKey('crm_account', $row2);

        // A license created without a logo keeps a null logo end to end.
        $bare = $this->postJson('/api/v1/core/licenses', [
            'project_name' => 'بدون لوگو',
            'domain' => 'bare.example.com',
            'product' => 'webinodashboard',
        ]);
        $bare->assertCreated();
        $bareRow = $this->licenseFromList((int) $bare->json('data.id'));
        $this->assertNull($bareRow['logo_url'] ?? null);
        $this->assertSame('بدون لوگو', $bareRow['project_name']);
    }

    public function test_license_row_has_no_customer_link_columns_to_misuse(): void
    {
        // Guards the "never guess" contract: core_licenses must not grow an
        // implicit customer reference — identity stays explicitly stored.
        $this->actingAsSystemManager();
        $attrs = (new CoreLicense)->getAttributes();
        $this->assertArrayNotHasKey('customer_account_id', $attrs);
        $this->assertArrayNotHasKey('crm_account', $attrs);
    }
}
