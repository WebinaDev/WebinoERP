<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use Modules\Core\Entities\SystemModule;
use Modules\Crm\Entities\CrmAccount;
use Modules\Projects\Entities\Contract;
use Modules\Projects\Entities\Project;
use Modules\Projects\Entities\ProjectTask;

/**
 * Deterministic fixtures for browser verification against the REAL backend
 * (isolated test sqlite only — never run this on production).
 *
 * Mirrors scripts/mock-pm-api.mjs so verify-pm.js assertions hold for both:
 * 11 tasks (todo 5 / in_progress 3 / review 1 / done 2), 3 projects
 * (active+logo / on_hold+customer-without-logo / draft+no-customer),
 * one contract on project 1, one site provision for its customer.
 *
 * Created-at ordering: project 1 is newest so `orderByDesc('created_at')`
 * puts the blue-cafe card first in the carousel (same as the mock).
 */
class BrowserVerifySeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('prj_projects')) {
            $this->command?->error('prj_projects missing — run migrations first');

            return;
        }

        // RBAC + licensed modules (same as Tests\Concerns\SeedsRbac).
        $this->call(RolesAndPermissionsSeeder::class);
        foreach (['crm', 'hrm', 'accounting', 'projects', 'scm', 'sales', 'docs', 'marketplace', 'integrations', 'mfg', 'org', 'workflow', 'bi', 'field_service', 'qm', 'assets', 'authz', 'procurement', 'device_gateway', 'ai_content'] as $slug) {
            SystemModule::firstOrCreate(
                ['slug' => $slug],
                ['name' => strtoupper($slug), 'is_active' => true]
            );
        }

        $admin = User::query()->where('email', 'admin@webina.local')->first();
        if (! $admin) {
            $admin = User::factory()->create([
                'email' => 'admin@webina.local',
                'name' => 'مدیر سیستم',
                'password' => Hash::make('password'),
                'is_active' => true,
            ]);
        }
        if (! $admin->hasRole('system_manager')) {
            $admin->assignRole('system_manager');
        }

        // Customers (business identity source) + real logo file on public disk.
        Storage::disk('public')->put('verify/logo.svg', <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="#2563eb"/><circle cx="32" cy="26" r="12" fill="#fff"/><rect x="14" y="42" width="36" height="10" rx="5" fill="#93c5fd"/></svg>
SVG);
        // Public disk has no absolute url() config in this repo — build the
        // bridge URL explicitly so the browser loads it from the API origin.
        $logoUrl = rtrim((string) config('app.url'), '/').'/storage/verify/logo.svg';

        $blueCafe = CrmAccount::query()->firstOrCreate(
            ['name' => 'آبی‌کافه'],
            ['type' => 'customer', 'logo_url' => $logoUrl]
        );
        if ($blueCafe->logo_url !== $logoUrl) {
            $blueCafe->forceFill(['logo_url' => $logoUrl])->save();
        }
        $sampleCo = CrmAccount::query()->firstOrCreate(
            ['name' => 'شرکت نمونه'],
            ['type' => 'customer', 'logo_url' => null]
        );

        // Projects: created_at DESC must yield blue-cafe → campaign → no-customer,
        // so the carousel's first card is the linked customer (as with the mock).
        $p1 = Project::query()->firstOrCreate(
            ['name' => 'سایت آبی‌کافه'],
            ['status' => 'active', 'customer_account_id' => $blueCafe->id, 'created_by' => $admin->id, 'description' => 'طراحی و پیاده‌سازی']
        );
        $p2 = Project::query()->firstOrCreate(
            ['name' => 'کمپین تبلیغاتی'],
            ['status' => 'on_hold', 'customer_account_id' => $sampleCo->id, 'created_by' => $admin->id, 'description' => '']
        );
        $p3 = Project::query()->firstOrCreate(
            ['name' => 'پروژه بدون مشتری'],
            ['status' => 'draft', 'customer_account_id' => null, 'created_by' => $admin->id, 'description' => 'بدون حساب مشتری']
        );
        foreach ([[$p1, '2026-12-12 08:00:00'], [$p2, '2026-11-11 08:00:00'], [$p3, '2026-10-01 08:00:00']] as [$p, $at]) {
            if ($p->created_at?->format('Y-m-d H:i:s') !== $at) {
                $p->forceFill(['created_at' => $at])->save();
            }
        }

        // One contract on project 1 (others stay contract-less → disabled icons).
        Contract::query()->firstOrCreate(
            ['project_id' => $p1->id],
            ['title' => 'قرارداد اصلی', 'status' => 'signed', 'amount' => 100, 'customer_account_id' => $blueCafe->id, 'created_by' => $admin->id]
        );

        // One site provision for the blue-cafe account → «سایت: ۱» on its card.
        if (Schema::hasTable('webino_site_provisions')) {
            $siteExists = DB::table('webino_site_provisions')->where('slug', 'bluecafe')->exists();
            if (! $siteExists) {
                DB::table('webino_site_provisions')->insert([
                    'crm_account_id' => $blueCafe->id,
                    'slug' => 'bluecafe',
                    'domain' => 'bluecafe.example.com',
                    'status' => 'ready',
                    'created_by' => $admin->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Kanban columns come from prj_workflow_statuses (seeded by migration).
        $col = DB::table('prj_workflow_statuses')->pluck('id', 'name');
        foreach (['todo', 'in_progress', 'review', 'done'] as $name) {
            if (! isset($col[$name])) {
                $this->command?->error("workflow status missing: {$name}");

                return;
            }
        }

        // Exact mock fixtures (titles/dates/priorities matter for assertions).
        $tasks = [
            ['بررسی نیازمندی‌ها', 'open', 'urgent', 'design', $p1->id, '2027-02-10 10:00:00', null, '2026-12-01 08:00:00', 'todo', null],
            ['Backlog task no priority', 'open', null, null, $p1->id, null, null, '2026-11-20 08:00:00', 'todo', null],
            ['پروژه وب سایت', 'open', 'low', null, $p2->id, null, null, '2026-12-05 08:00:00', 'todo', null],
            ['پیاده‌سازی کانبان', 'in_progress', 'high', 'dev', $p1->id, '2027-02-18 10:00:00', '2027-02-15 10:00:00', '2026-12-02 08:00:00', 'in_progress', [
                ['id' => 'c-1', 'text' => 'طراحی اولیه', 'checked' => true],
                ['id' => 'c-2', 'text' => 'بازبینی تیم', 'checked' => false],
                ['id' => 'c-3', 'text' => 'تحویل', 'checked' => false],
            ]],
            ['قدیمی‌ترین high', 'open', 'high', null, $p1->id, '2027-01-05 10:00:00', null, '2026-10-01 08:00:00', 'in_progress', null],
            ['طراحی رابط کاربری', 'open', 'normal', 'design', $p1->id, '2027-02-19 10:00:00', '2027-02-18 10:00:00', '2026-12-03 08:00:00', 'review', null],
            ['Migrated legacy row', 'done', 'low', null, $p2->id, '2026-12-01 10:00:00', null, '2026-09-01 08:00:00', 'done', null],
            ['انجام‌شده قدیمی', 'done', null, null, $p1->id, '2026-11-01 10:00:00', null, '2026-08-01 08:00:00', 'done', null],
            ['پیاده‌سازی چندروزه', 'in_progress', 'normal', 'dev', $p1->id, '2026-12-15 16:00:00', '2026-12-12 08:00:00', '2026-12-01 08:00:00', 'in_progress', null],
            ['تک‌روزه آذر', 'open', null, null, $p1->id, '2026-12-14 12:00:00', null, '2026-12-02 08:00:00', 'todo', null],
            ['شروع قبل از ماه', 'open', null, null, $p1->id, '2026-12-03 12:00:00', '2026-11-28 12:00:00', '2026-11-01 08:00:00', 'todo', null],
        ];

        foreach ($tasks as [$title, $status, $priority, $label, $projectId, $due, $starts, $created, $column, $checklist]) {
            $task = ProjectTask::query()->firstOrCreate(
                ['title' => $title, 'project_id' => $projectId],
                [
                    'status' => $status,
                    'priority' => $priority,
                    'label' => $label,
                    'due_at' => $due,
                    'starts_at' => $starts,
                    'checklist' => $checklist,
                    'content' => 'جزئیات وظیفه',
                    'assignee_id' => $admin->id,
                    'workflow_status_id' => $col[$column],
                    'created_by' => $admin->id,
                ]
            );
            if ($task->created_at?->format('Y-m-d H:i:s') !== $created) {
                $task->forceFill(['created_at' => $created])->save();
            }
        }

        $this->command?->info('BrowserVerifySeeder: fixtures ready (11 tasks, 3 projects, 1 contract, 1 site).');
    }
}
