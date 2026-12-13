<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use Modules\Crm\Entities\CrmAccount;
use Modules\Projects\Entities\Project;
use Modules\Projects\Entities\ProjectTask;
use Tests\Concerns\SeedsRbac;
use Tests\TestCase;

/**
 * /dashboard/pm/tasks + /dashboard/pm/projects contracts:
 * - calendar shows every scheduled task across its whole start..due span,
 * - kanban cards expose the fields the client needs for ordering,
 * - portal customers only see their own tasks/projects (tenant separation),
 * - project business identity is served from crm_accounts (single source).
 */
class PmKanbanCalendarAccessTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRbac();
        $this->seedLicensedModules();
    }

    private function makeTask(Project $project, array $attributes): ProjectTask
    {
        return ProjectTask::query()->create(array_merge([
            'project_id' => $project->id,
            'status' => 'open',
            'created_by' => $project->created_by,
        ], $attributes));
    }

    public function test_calendar_returns_multi_day_tasks_for_every_overlap_day_not_only_the_last(): void
    {
        $manager = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_PROJECT_MANAGER);
        Sanctum::actingAs($manager);

        $project = Project::query()->create([
            'name' => 'Schedule', 'status' => 'active', 'created_by' => $manager->id,
        ]);
        $spanning = $this->makeTask($project, [
            'title' => 'Template work',
            'starts_at' => '2027-02-18 00:00:00',
            'due_at' => '2027-02-20 00:00:00',
        ]);
        $startOnly = $this->makeTask($project, [
            'title' => 'Kickoff',
            'starts_at' => '2027-02-25 09:00:00',
        ]);
        $dueOnly = $this->makeTask($project, [
            'title' => 'Delivery',
            'due_at' => '2027-02-10 18:00:00',
        ]);
        $outside = $this->makeTask($project, [
            'title' => 'Later',
            'starts_at' => '2027-04-01 00:00:00',
            'due_at' => '2027-04-03 00:00:00',
        ]);
        $undated = $this->makeTask($project, ['title' => 'No dates']);

        // Window covers only the first two days of the spanning task (before its due date).
        $partial = $this->getJson('/api/v1/projects/tasks/calendar?start=2027-02-18&end=2027-02-19');
        $partial->assertOk();
        $ids = collect($partial->json('data'))->pluck('id')->all();
        $this->assertContains($spanning->id, $ids, 'spanning task must be visible before its due day');
        $this->assertNotContains($outside->id, $ids);
        $this->assertNotContains($undated->id, $ids, 'tasks without any date are not scheduled');

        // Full month window: start-only and due-only tasks are included too.
        $month = $this->getJson('/api/v1/projects/tasks/calendar?start=2027-02-01&end=2027-02-28');
        $month->assertOk();
        $ids = collect($month->json('data'))->pluck('id')->all();
        $this->assertContains($spanning->id, $ids);
        $this->assertContains($startOnly->id, $ids, 'starts_at-only tasks are scheduled tasks');
        $this->assertContains($dueOnly->id, $ids, 'due_at-only tasks are scheduled tasks');
        $this->assertNotContains($outside->id, $ids);
        $this->assertNotContains($undated->id, $ids);
    }

    public function test_calendar_and_gantt_and_kanban_are_scoped_to_portal_customers(): void
    {
        $manager = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_SYSTEM_MANAGER);
        $own = CrmAccount::query()->create(['name' => 'Own Co', 'type' => 'customer']);
        $other = CrmAccount::query()->create(['name' => 'Other Co', 'type' => 'customer']);

        Sanctum::actingAs($manager);
        $grant = $this->postJson('/api/v1/crm/accounts/'.$own->id.'/portal-access', [
            'email' => 'portal@example.com',
            'name' => 'Portal Customer',
            'password' => 'portal-pass-1',
        ]);
        $grant->assertCreated();
        $client = User::query()->findOrFail($grant->json('data.user_id'));

        $ownProject = Project::query()->create([
            'name' => 'Own', 'status' => 'active', 'customer_account_id' => $own->id, 'created_by' => $manager->id,
        ]);
        $foreignProject = Project::query()->create([
            'name' => 'Foreign', 'status' => 'active', 'customer_account_id' => $other->id, 'created_by' => $manager->id,
        ]);
        $ownTask = $this->makeTask($ownProject, [
            'title' => 'Mine', 'starts_at' => '2027-02-01 00:00:00', 'due_at' => '2027-02-05 00:00:00',
        ]);
        $foreignTask = $this->makeTask($foreignProject, [
            'title' => 'Theirs', 'starts_at' => '2027-02-01 00:00:00', 'due_at' => '2027-02-05 00:00:00',
        ]);

        Sanctum::actingAs($client);

        $calendar = $this->getJson('/api/v1/projects/tasks/calendar?start=2027-02-01&end=2027-02-28');
        $calendar->assertOk();
        $ids = collect($calendar->json('data'))->pluck('id')->all();
        $this->assertContains($ownTask->id, $ids);
        $this->assertNotContains($foreignTask->id, $ids);

        $gantt = $this->getJson('/api/v1/projects/tasks/gantt');
        $gantt->assertOk();
        $ids = collect($gantt->json('data'))->pluck('id')->all();
        $this->assertContains($ownTask->id, $ids);
        $this->assertNotContains($foreignTask->id, $ids);

        $kanban = $this->getJson('/api/v1/projects/kanban/data');
        $kanban->assertOk();
        $titles = collect($kanban->json('data.cards'))->pluck('title')->all();
        $this->assertContains('Mine', $titles);
        $this->assertNotContains('Theirs', $titles, 'portal kanban must not leak foreign tasks');

        // Portal logins are read-only: management stays permission-gated.
        $this->postJson('/api/v1/projects/tasks', [
            'project_id' => $ownProject->id,
            'title' => 'Portal write attempt',
        ])->assertForbidden();

        // Portal logins hold no manage permission at all, so any write is
        // refused by the permission layer before row visibility is considered.
        $this->postJson('/api/v1/projects/tasks/'.$foreignTask->id.'/checklist', [
            'checklist' => [['id' => 'c-1', 'text' => 'hijack', 'checked' => false]],
        ])->assertForbidden();
        $this->deleteJson('/api/v1/projects/tasks/'.$foreignTask->id)->assertForbidden();

        // Own task stays readable for the portal login; writes remain staff-only.
        $this->getJson('/api/v1/projects/tasks/'.$ownTask->id)->assertOk();
        $this->getJson('/api/v1/projects/tasks/'.$foreignTask->id)->assertNotFound();
    }

    public function test_kanban_cards_expose_ordering_fields_and_columns_are_real(): void
    {
        $manager = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_PROJECT_MANAGER);
        Sanctum::actingAs($manager);

        $project = Project::query()->create(['name' => 'Board', 'status' => 'active', 'created_by' => $manager->id]);
        $this->makeTask($project, ['title' => 'A', 'priority' => 'high', 'due_at' => '2027-02-01 00:00:00']);

        $res = $this->getJson('/api/v1/projects/kanban/data');
        $res->assertOk();
        $columns = $res->json('data.columns');
        $cards = $res->json('data.cards');
        $this->assertNotEmpty($columns);
        $this->assertCount(1, $cards);
        $this->assertArrayHasKey('created_at', $cards[0]);
        $this->assertArrayHasKey('starts_at', $cards[0]);
        $this->assertArrayHasKey('due_at', $cards[0]);
        // workflow column names are stored values, not localized copies
        $names = array_column($columns, 'name');
        $this->assertContains('todo', $names);
        $this->assertContains('review', $names);
    }

    public function test_project_identity_is_served_from_the_crm_account(): void
    {
        $manager = $this->actingAsRole(RolesAndPermissionsSeeder::ROLE_SYSTEM_MANAGER);
        Sanctum::actingAs($manager);

        $account = CrmAccount::query()->create([
            'name' => 'Blue Cafe',
            'type' => 'customer',
            'logo_url' => 'https://cdn.example.com/blue-v1.png',
        ]);
        Project::query()->create([
            'name' => 'Web shop', 'status' => 'active',
            'customer_account_id' => $account->id, 'created_by' => $manager->id,
        ]);

        $list = $this->getJson('/api/v1/projects/projects');
        $list->assertOk();
        $this->assertSame('Blue Cafe', $list->json('data.0.customer.name'));
        $this->assertSame('https://cdn.example.com/blue-v1.png', $list->json('data.0.customer.logo_url'));

        // Rename/re-logo in CRM is reflected in the project payload (no copied store).
        $this->patchJson('/api/v1/crm/accounts/'.$account->id, [
            'name' => 'Blue Cafe Co',
            'logo_url' => 'https://cdn.example.com/blue-v2.png',
        ])->assertOk();

        $again = $this->getJson('/api/v1/projects/projects');
        $again->assertOk();
        $this->assertSame('Blue Cafe Co', $again->json('data.0.customer.name'));
        $this->assertSame('https://cdn.example.com/blue-v2.png', $again->json('data.0.customer.logo_url'));
        $this->assertSame('Web shop', $again->json('data.0.name'), 'project name itself is untouched');
    }
}
