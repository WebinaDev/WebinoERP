<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Crm\Entities\CrmAccount;
use Modules\Projects\Entities\Contract;
use Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\SeedsRbac;
use Tests\TestCase;

/**
 * Contract identity (name/logo) must come from the linked CRM account only —
 * never copied onto the contract row, never guessed from other customers.
 * Connecting/changing/disconnecting that link is a staff-only operation.
 */
class ContractCustomerLinkIdentityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->seedLicensedModules();
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        if (! $user->hasRole($role)) {
            $user->assignRole($role);
        }
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_contract_identity_is_served_from_linked_crm_account_only(): void
    {
        $staff = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_PROJECT_MANAGER);
        $account = CrmAccount::query()->create([
            'name' => 'هویت قرارداد',
            'type' => 'customer',
            'logo_url' => 'https://cdn.example.com/c-logo.png',
        ]);
        $contract = Contract::query()->create([
            'title' => 'قرارداد هویت',
            'status' => 'draft',
            'created_by' => $staff->id,
            'customer_account_id' => $account->id,
        ]);

        $details = $this->getJson('/api/v1/projects/contracts/'.$contract->id.'/details');
        $details->assertOk();
        $this->assertSame($account->id, $details->json('data.crm_account.id'));
        $this->assertSame('هویت قرارداد', $details->json('data.crm_account.name'));
        $this->assertSame('https://cdn.example.com/c-logo.png', $details->json('data.crm_account.logo_url'));

        // The list carries the same linked identity for the row.
        $list = $this->getJson('/api/v1/projects/contracts');
        $list->assertOk();
        $row = collect($list->json('data'))->firstWhere('id', $contract->id);
        $this->assertNotNull($row);
        $this->assertSame('هویت قرارداد', data_get($row, 'crm_account.name'));

        // Renaming the CRM account flows through immediately (single source).
        $account->update(['name' => 'هویت قرارداد تازه']);
        $again = $this->getJson('/api/v1/projects/contracts/'.$contract->id.'/details');
        $this->assertSame('هویت قرارداد تازه', $again->json('data.crm_account.name'));
    }

    public function test_contract_customer_can_be_connected_changed_and_disconnected(): void
    {
        $staff = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_PROJECT_MANAGER);
        $first = CrmAccount::query()->create(['name' => 'مشتری اول', 'type' => 'customer']);
        $second = CrmAccount::query()->create(['name' => 'مشتری دوم', 'type' => 'customer']);
        $contract = Contract::query()->create([
            'title' => 'قرارداد پیوند',
            'status' => 'draft',
            'created_by' => $staff->id,
            'customer_account_id' => $first->id,
        ]);

        // Change the linked account.
        $this->patchJson('/api/v1/projects/contracts/'.$contract->id, [
            'customer_account_id' => $second->id,
        ])->assertOk();
        $details = $this->getJson('/api/v1/projects/contracts/'.$contract->id.'/details');
        $this->assertSame('مشتری دوم', $details->json('data.crm_account.name'));

        // Unknown account is rejected, not silently applied.
        $this->patchJson('/api/v1/projects/contracts/'.$contract->id, [
            'customer_account_id' => 9999999,
        ])->assertUnprocessable();
        $still = $this->getJson('/api/v1/projects/contracts/'.$contract->id.'/details');
        $this->assertSame('مشتری دوم', $still->json('data.crm_account.name'));

        // Disconnect (null) → empty identity, no fallback to another customer.
        $this->patchJson('/api/v1/projects/contracts/'.$contract->id, [
            'customer_account_id' => null,
        ])->assertOk();
        $cleared = $this->getJson('/api/v1/projects/contracts/'.$contract->id.'/details');
        $cleared->assertOk();
        $this->assertNull($cleared->json('data.crm_account'));

        // A portal (customer) login may never change the link.
        $portal = User::factory()->create();
        if (! $portal->hasRole('client')) {
            $portal->assignRole('client');
        }
        Sanctum::actingAs($portal);
        $this->patchJson('/api/v1/projects/contracts/'.$contract->id, [
            'customer_account_id' => $first->id,
        ])->assertForbidden();
    }
}
