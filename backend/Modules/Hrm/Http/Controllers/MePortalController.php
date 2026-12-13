<?php

namespace Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Hrm\Entities\HrmAttendanceRecord;
use Modules\Hrm\Entities\HrmDependent;
use Modules\Hrm\Entities\HrmEmployee;
use Modules\Hrm\Entities\HrmEmployeeProfile;
use Modules\Hrm\Entities\HrmEmploymentDecree;
use Modules\Hrm\Entities\HrmLoan;
use Modules\Hrm\Entities\HrmMissionOrder;
use Modules\Hrm\Entities\HrmNotice;
use Modules\Hrm\Entities\HrmOrgPosition;
use Modules\Hrm\Entities\HrmPayrollItem;
use Modules\Hrm\Entities\HrmPersonnelDocument;
use Modules\Hrm\Entities\HrmRequest;
use Modules\Hrm\Entities\HrmPayrollComponent;
use Modules\Hrm\Services\HrmCompensationRules;
use Modules\Hrm\Services\HrmApprovalWorkflow;
use Modules\Hrm\Support\HrmNotifier;

class MePortalController extends Controller
{
    protected function resolveEmployee(): ?HrmEmployee
    {
        $userId = auth()->id();
        if (! $userId) {
            return null;
        }

        $employee = HrmEmployee::query()->where('user_id', $userId)->first();
        if ($employee) {
            return $employee;
        }
        $email = auth()->user()?->email;
        if (! $email) {
            return null;
        }

        return HrmEmployee::query()->where('email', $email)->first();
    }

    public function me(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['data' => ['employee' => null]]);
        }

        $employee->load(['profile', 'shiftTemplate']);

        return response()->json([
            'data' => [
                'employee' => [
                    'id' => $employee->id,
                    'first_name' => $employee->first_name,
                    'last_name' => $employee->last_name,
                    'email' => $employee->email,
                    'phone' => $employee->phone,
                    'employee_code' => $employee->employee_code,
                    'department' => $employee->department,
                    'position' => $employee->position,
                    'hire_date' => optional($employee->hire_date)?->toDateString(),
                    'base_salary' => (float) $employee->base_salary,
                    'contract_type' => $employee->contract_type,
                    'engagement_type' => $employee->engagement_type,
                    'pay_basis' => $employee->pay_basis,
                    'status' => $employee->is_active ? 'active' : 'inactive',
                    'national_id' => $employee->profile?->national_id,
                    'iban' => $employee->profile?->sheba,
                    'avatar_url' => $employee->profile?->avatar_url,
                    'birth_date' => optional($employee->profile?->birth_date)?->toDateString(),
                    'gender' => $employee->profile?->gender,
                    'marital_status' => $employee->profile?->marital_status,
                    'children_count' => $employee->profile?->children_count,
                    'address' => $employee->profile?->address,
                    'emergency_contact' => $employee->profile?->emergency_contact,
                ],
            ],
        ]);
    }

    public function notices(): JsonResponse
    {
        if (! Schema::hasTable('hrm_notices')) {
            return response()->json(['data' => ['notices' => []]]);
        }

        $today = now()->toDateString();
        $notices = HrmNotice::query()
            ->where('is_active', true)
            ->where(function ($q) use ($today) {
                $q->whereNull('date_from')->orWhere('date_from', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('date_to')->orWhere('date_to', '>=', $today);
            })
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'title', 'body', 'date_from', 'date_to', 'created_at']);

        return response()->json(['data' => ['notices' => $notices]]);
    }

    public function attendanceIndex(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['data' => ['items' => [], 'total' => 0]]);
        }

        $query = HrmAttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('date');

        $fromDate = $request->string('from')->toString() ?: $request->string('date_from')->toString();
        $toDate = $request->string('to')->toString() ?: $request->string('date_to')->toString();

        if ($fromDate !== '') {
            $query->where('date', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->where('date', '<=', $toDate);
        }

        $items = $query->limit(62)->get()->map(fn (HrmAttendanceRecord $a) => [
            'id' => $a->id,
            'work_date' => optional($a->date)?->toDateString() ?? (string) $a->date,
            'check_in' => $a->check_in,
            'check_out' => $a->check_out,
            'status' => $a->status,
            'notes' => $a->notes,
        ])->values()->all();

        return response()->json(['data' => ['items' => $items, 'total' => count($items)]]);
    }

    public function attendancePunch(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'action' => 'nullable|string|max:32',
            'type' => 'nullable|string|max:32',
            'notes' => 'nullable|string|max:500',
        ]);

        $today = now()->toDateString();
        $time = now()->format('H:i:s');
        $record = HrmAttendanceRecord::query()->firstOrNew([
            'employee_id' => $employee->id,
            'date' => $today,
        ]);

        $action = $data['action'] ?? $data['type'] ?? ($record->check_in ? 'out' : 'in');
        if ($action === 'out' || ($record->check_in && ! $record->check_out)) {
            $record->check_out = $time;
            $message = 'خروج شما با موفقیت ثبت شد.';
        } else {
            $record->check_in = $time;
            $record->status = 'present';
            $message = 'ورود شما با موفقیت ثبت شد.';
        }

        if (! empty($data['notes'])) {
            $record->notes = $data['notes'];
        }
        $record->save();

        return response()->json([
            'data' => [
                'id' => $record->id,
                'work_date' => $today,
                'check_in' => $record->check_in,
                'check_out' => $record->check_out,
                'status' => $record->status,
            ],
            'message' => $message,
        ]);
    }

    public function decrees(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_employment_decrees')) {
            return response()->json(['data' => ['decrees' => []]]);
        }

        $decrees = HrmEmploymentDecree::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (HrmEmploymentDecree $d) => [
                'id' => $d->id,
                'decree_no' => $d->decree_no,
                'decree_type' => $d->decree_type,
                'status' => $d->status,
                'job_title' => $d->job_title ?: $employee->position,
                'department' => $d->department ?: ($employee->department?->name ?? 'عمومی'),
                'base_salary' => (float) $d->base_salary,
                'daily_wage' => (float) $d->daily_wage,
                'contract_type' => $d->contract_type,
                'engagement_type' => $d->engagement_type,
                'effective_from' => optional($d->effective_from)?->toDateString(),
                'effective_to' => optional($d->effective_to)?->toDateString(),
                'notes' => $d->notes,
            ])
            ->values()
            ->all();

        return response()->json(['data' => ['decrees' => $decrees]]);
    }

    public function dependentsIndex(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_dependents')) {
            return response()->json(['data' => ['dependents' => []]]);
        }

        $dependents = HrmDependent::query()
            ->where('employee_id', $employee->id)
            ->orderBy('id')
            ->get()
            ->map(fn (HrmDependent $d) => [
                'id' => $d->id,
                'full_name' => $d->full_name,
                'relation' => $d->relation,
                'national_id' => $d->national_id,
                'birth_date' => optional($d->birth_date)?->toDateString(),
            ])
            ->values()
            ->all();

        return response()->json(['data' => ['dependents' => $dependents]]);
    }

    public function dependentsStore(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'full_name' => 'required|string|max:150',
            'relation' => 'required|string|max:50',
            'national_id' => 'nullable|string|max:20',
            'birth_date' => 'nullable|date',
        ]);

        $dep = HrmDependent::query()->create(array_merge($data, ['employee_id' => $employee->id]));

        return response()->json(['data' => $dep, 'message' => __('messages.saved')], 201);
    }

    public function orgChart(): JsonResponse
    {
        if (! Schema::hasTable('hrm_org_positions')) {
            return response()->json(['data' => ['positions' => []]]);
        }

        $positions = HrmOrgPosition::query()
            ->with(['department:id,name', 'reportsTo:id,title'])
            ->orderBy('id')
            ->get()
            ->map(fn (HrmOrgPosition $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'department' => $p->department?->name,
                'reports_to_id' => $p->reports_to_id,
                'reports_to_title' => $p->reportsTo?->title,
                'job_grade' => $p->job_grade,
                'status' => $p->status,
            ]);

        return response()->json(['data' => ['positions' => $positions]]);
    }

    public function profileShow(): JsonResponse
    {
        $employee = $this->resolveEmployee();

        // The smoke contract (tests/fixtures/routes.manifest.json → hrm/my-profile)
        // expects a reachable profile for authenticated roles; a user without a
        // linked employee gets an empty profile payload instead of a 404 so the
        // My Profile page can render its empty state.
        return response()->json([
            'data' => [
                'employee' => $employee,
                'profile' => $employee?->profile,
            ],
        ]);
    }

    /**
     * GET /api/v1/hrm/payroll/decrees — organization-wide decree list for the
     * Payroll Decrees admin page ({ data: { decrees: [...] } }).
     */
    public function payrollDecreesIndex(): JsonResponse
    {
        if (! Schema::hasTable('hrm_employment_decrees')) {
            return response()->json(['data' => ['decrees' => []]]);
        }

        $decrees = HrmEmploymentDecree::query()
            ->with('employee:id,employee_code,first_name,last_name')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => ['decrees' => $decrees]]);
    }

    /**
     * POST /api/v1/hrm/payroll/decrees — issue a decree from the Payroll Decrees
     * page (employee_id + engagement/pay basis/money fields) and mirror the
     * change onto the personnel record, like StaffNestedController::decreesStore.
     */
    public function payrollDecreesStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:hrm_employees,id',
            'decree_no' => 'nullable|string|max:64',
            'decree_type' => 'required|string|max:40',
            'status' => 'nullable|string|max:30',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
            'job_title' => 'nullable|string|max:150',
            'job_code' => 'nullable|string|max:50',
            'department' => 'nullable|string|max:100',
            'contract_type' => 'nullable|string|max:50',
            'engagement_type' => 'nullable|in:full_time,part_time,contractor,freelance,project,remote',
            'pay_basis' => 'nullable|in:monthly,daily,hourly,project_fee',
            'base_salary' => 'nullable|numeric|min:0',
            'daily_wage' => 'nullable|numeric|min:0',
            'hourly_rate' => 'nullable|numeric|min:0',
            'project_fee' => 'nullable|numeric|min:0',
            'insurance_applicable' => 'nullable|boolean',
            'tax_applicable' => 'nullable|boolean',
            'benefits' => 'nullable|array',
            'signer_name' => 'nullable|string|max:100',
            'signer_role' => 'nullable|string|max:100',
        ]);

        $employee = HrmEmployee::query()->findOrFail($data['employee_id']);
        $data['user_id'] = $employee->user_id;
        $data['status'] = $data['status'] ?? 'issued';
        $data['job_title'] = $data['job_title'] ?? $employee->position;
        if (empty($data['decree_no'])) {
            $data['decree_no'] = 'DEC-'.$employee->employee_code.'-'.date('Ymd');
        }

        $decree = HrmEmploymentDecree::query()->create($data);

        $employee->update(array_filter([
            'position' => $data['job_title'] ?? null,
            'department' => $data['department'] ?? null,
            'contract_type' => $data['contract_type'] ?? null,
            'engagement_type' => $data['engagement_type'] ?? null,
            'pay_basis' => $data['pay_basis'] ?? null,
            'base_salary' => $data['base_salary'] ?? null,
            'daily_rate' => $data['daily_wage'] ?? null,
            'hourly_rate' => $data['hourly_rate'] ?? null,
            'project_fee' => $data['project_fee'] ?? null,
            'insurance_applicable' => $data['insurance_applicable'] ?? null,
            'tax_applicable' => $data['tax_applicable'] ?? null,
        ], fn ($v) => ! is_null($v)));

        return response()->json(['data' => $decree, 'message' => __('messages.decree_saved')], 201);
    }

    public function profileUpdate(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
            'emergency_contact' => 'nullable|string|max:100',
            'sheba' => 'nullable|string|max:34',
        ]);

        if (isset($data['phone'])) {
            $employee->update(['phone' => $data['phone']]);
        }

        $profileData = array_intersect_key($data, array_flip(['address', 'emergency_contact', 'sheba']));
        if (! empty($profileData)) {
            HrmEmployeeProfile::query()->updateOrCreate(
                ['employee_id' => $employee->id],
                $profileData
            );
        }

        return response()->json(['message' => __('messages.profile_updated')]);
    }

    public function myPayslips(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_payroll_items')) {
            return response()->json(['data' => ['payslips' => []]]);
        }

        $payslips = HrmPayrollItem::query()
            ->with('payrollRun')
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->limit(48)
            ->get()
            ->map(function (HrmPayrollItem $item) {
                $run = $item->payrollRun;
                $bd = is_array($item->breakdown) ? $item->breakdown : [];

                return [
                    'id' => $item->id,
                    'run_title' => $run?->title ?? '',
                    'jalali_year' => $run?->year ?? 0,
                    'jalali_month' => $run?->month ?? 0,
                    'gross' => (float) $item->gross,
                    'net' => (float) $item->net,
                    'deductions' => (float) $item->deductions,
                    'base_salary' => (float) ($bd['base'] ?? 0),
                    'overtime' => (float) ($bd['overtime'] ?? 0),
                    'night_allowance' => (float) ($bd['night_allowance'] ?? 0),
                    'holiday_allowance' => (float) ($bd['holiday_allowance'] ?? 0),
                    'shift_allowance' => (float) ($bd['shift_allowance'] ?? 0),
                    'mission' => (float) ($bd['mission'] ?? 0),
                    'retro_current_year' => (float) ($bd['retro_current_year'] ?? 0),
                    'retro_prior_years' => (float) ($bd['retro_prior_years'] ?? 0),
                    'employee_insurance' => (float) ($item->employee_insurance ?: ($bd['employee_insurance'] ?? 0)),
                    'employer_insurance' => (float) ($item->employer_insurance ?: ($bd['employer_insurance'] ?? 0)),
                    'tax' => (float) ($item->tax ?: ($bd['tax'] ?? 0)),
                    'loan_deduction' => (float) ($bd['loan_deduction'] ?? 0),
                    'advance_deduction' => (float) ($bd['advance_deduction'] ?? 0),
                    'breakdown' => $bd,
                ];
            })
            ->values()
            ->all();

        return response()->json(['data' => ['payslips' => $payslips]]);
    }

    public function myRequests(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_requests')) {
            return response()->json(['data' => ['requests' => []]]);
        }

        $rows = HrmRequest::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (HrmRequest $r) => $this->formatRequest($r));

        return response()->json(['data' => ['requests' => $rows]]);
    }

    public function myRequestsStore(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'type' => 'required|in:overtime,mission,remote_work,remote,loan,advance,leave',
            'notes' => 'nullable|string|max:2000',
            'payload' => 'nullable|array',
            'payload.hours' => 'nullable|numeric|min:0',
            'payload.days' => 'nullable|numeric|min:0',
            'payload.amount' => 'nullable|numeric|min:0',
            'payload.installments' => 'nullable|integer|min:1|max:60',
            'payload.date' => 'nullable|date',
            'payload.start_date' => 'nullable|date',
            'payload.end_date' => 'nullable|date',
            'payload.starts_at' => 'nullable|date',
            'payload.ends_at' => 'nullable|date',
            'payload.destination' => 'nullable|string|max:200',
            'payload.year' => 'nullable|integer',
            'payload.month' => 'nullable|integer|min:1|max:12',
            'payload.location' => 'nullable|string|max:200',
        ]);

        $wf = app(HrmApprovalWorkflow::class);
        $boot = Schema::hasColumn('hrm_requests', 'approval_step')
            ? $wf->bootstrapFields($data['type'])
            : ['status' => 'pending_manager'];

        $row = HrmRequest::query()->create(array_merge([
            'employee_id' => $employee->id,
            'user_id' => auth()->id(),
            'type' => $data['type'],
            'payload' => $data['payload'] ?? [],
            'notes' => $data['notes'] ?? null,
        ], $boot));

        // Real integration with Loans table if request is loan/advance and pre-approved or directly requested
        if (in_array($data['type'], ['loan', 'advance'], true) && Schema::hasTable('hrm_loans')) {
            $amount = (float) ($data['payload']['amount'] ?? 0);
            $installments = max(1, (int) ($data['payload']['installments'] ?? 10));
            if ($amount > 0) {
                HrmLoan::query()->create([
                    'employee_id' => $employee->id,
                    'type' => $data['type'] === 'advance' ? 'advance' : 'loan',
                    'title' => ($data['type'] === 'advance' ? 'مساعده حقوق' : 'وام پرسنلی') . ' - ثبت خودکار پرتال',
                    'principal' => $amount,
                    'installment_amount' => round($amount / $installments, 2),
                    'remaining_balance' => $amount,
                    'installments_total' => $installments,
                    'installments_paid' => 0,
                    'status' => 'active',
                ]);
            }
        }

        // Real integration with Mission Orders table if request is mission
        if ($data['type'] === 'mission' && Schema::hasTable('hrm_mission_orders')) {
            $startsAt = $data['payload']['starts_at'] ?? $data['payload']['date'] ?? now()->toDateTimeString();
            $endsAt = $data['payload']['ends_at'] ?? Carbon::parse($startsAt)->addDays(max(1, (int) ($data['payload']['days'] ?? 1)))->toDateTimeString();
            $dest = $data['payload']['destination'] ?? $data['payload']['location'] ?? 'ماموریت اداری';

            HrmMissionOrder::query()->create([
                'employee_id' => $employee->id,
                'mission_no' => 'MIS-REQ-' . $row->id . '-' . rand(100, 999),
                'mission_type' => 'daily',
                'destination' => $dest,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'per_diem_rate' => (float) ($data['payload']['amount'] ?? 0),
                'status' => 'hr_approved',
                'mission_report' => $data['notes'] ?? null,
            ]);
        }

        // Real integration with Leave Requests table if request is leave
        if ($data['type'] === 'leave' && Schema::hasTable('hrm_leave_requests')) {
            $startDate = $data['payload']['start_date'] ?? $data['payload']['date'] ?? now()->toDateString();
            $days = max(1, (int) ($data['payload']['days'] ?? 1));
            $endDate = $data['payload']['end_date'] ?? Carbon::parse($startDate)->addDays($days - 1)->toDateString();

            \Modules\Hrm\Entities\HrmLeaveRequest::query()->create(array_merge([
                'employee_id' => $employee->id,
                'leave_type_id' => $data['payload']['leave_type_id'] ?? null,
                'type' => $data['payload']['leave_type'] ?? 'daily',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'starts_at' => Carbon::parse($startDate)->startOfDay(),
                'ends_at' => Carbon::parse($endDate)->endOfDay(),
                'reason' => $data['notes'] ?? null,
            ], $boot));
        }

        return response()->json(['data' => $this->formatRequest($row), 'message' => __('messages.request_submitted')], 201);
    }

    /**
     * Dedicated ESS Leave Requests Index
     */
    public function leaveRequestsIndex(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_leave_requests')) {
            return response()->json(['data' => []]);
        }

        $items = \Modules\Hrm\Entities\HrmLeaveRequest::query()
            ->with('leaveType')
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (\Modules\Hrm\Entities\HrmLeaveRequest $r) => [
                'id' => $r->id,
                'leave_type_id' => $r->leave_type_id,
                'leave_type_name' => $r->leaveType?->name ?? $r->type,
                'type' => $r->type,
                'start_date' => optional($r->start_date)?->toDateString(),
                'end_date' => optional($r->end_date)?->toDateString(),
                'starts_at' => optional($r->starts_at)?->toDateTimeString(),
                'ends_at' => optional($r->ends_at)?->toDateTimeString(),
                'status' => $r->status,
                'approval_step' => $r->approval_step,
                'current_role' => $r->current_role,
                'reason' => $r->reason,
                'rejection_reason' => $r->rejection_reason,
                'created_at' => optional($r->created_at)?->toIso8601String(),
            ]);

        return response()->json(['data' => $items]);
    }

    /**
     * Dedicated ESS Leave Requests Store with date and overlap validation
     */
    public function leaveRequestsStore(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'leave_type_id' => 'nullable|integer|exists:hrm_leave_types,id',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after_or_equal:starts_at',
            'reason' => 'nullable|string|max:1000',
        ]);

        $startsAt = Carbon::parse($data['starts_at']);
        $endsAt = Carbon::parse($data['ends_at']);
        $startDate = $startsAt->toDateString();
        $endDate = $endsAt->toDateString();

        // Check for conflicting or overlapping leave requests
        $hasOverlap = \Modules\Hrm\Entities\HrmLeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'pending_manager', 'pending_hr', 'manager_approved', 'approved', 'hr_approved'])
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q2) use ($startDate, $endDate) {
                        $q2->where('start_date', '<=', $startDate)->where('end_date', '>=', $endDate);
                    });
            })
            ->exists();

        if ($hasOverlap) {
            return response()->json([
                'message' => 'تداخل تاریخ: شما قبلاً در این بازه زمانی درخواست مرخصی ثبت کرده‌اید.',
            ], 422);
        }

        $wf = app(HrmApprovalWorkflow::class);
        $boot = $wf->bootstrapFields('leave');

        $leave = \Modules\Hrm\Entities\HrmLeaveRequest::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => $data['leave_type_id'] ?? null,
            'type' => 'daily',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'reason' => $data['reason'] ?? null,
            'status' => 'pending',
            'approval_step' => 1,
            'current_role' => $wf->currentRoleForStep(1, 'leave') ?? 'direct_manager',
            'approval_log' => [],
        ]);

        // Keep unified hrm_requests synced for cartable inbox
        HrmRequest::query()->create([
            'employee_id' => $employee->id,
            'user_id' => auth()->id(),
            'type' => 'leave',
            'payload' => [
                'leave_id' => $leave->id,
                'leave_type_id' => $data['leave_type_id'] ?? null,
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $endsAt->toDateTimeString(),
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'notes' => $data['reason'] ?? null,
            'status' => 'pending',
            'approval_step' => 1,
            'current_role' => 'direct_manager',
            'approval_log' => [],
        ]);

        return response()->json([
            'data' => $leave->load('leaveType'),
            'message' => 'درخواست مرخصی با موفقیت ثبت شد و در انتظار تأیید مدیر مستقیم قرار گرفت.',
        ], 201);
    }

    /**
     * Dedicated ESS Loan Requests Store
     */
    public function loanRequestsStore(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'amount' => 'required|numeric|min:100000',
            'reason' => 'nullable|string|max:1000',
            'installments' => 'nullable|integer|min:1|max:60',
            'type' => 'nullable|in:loan,advance',
        ]);

        $amount = (float) $data['amount'];
        $installments = max(1, (int) ($data['installments'] ?? 10));
        $loanType = $data['type'] ?? 'loan';

        $wf = app(HrmApprovalWorkflow::class);
        $boot = $wf->bootstrapFields('loan');

        $hrmRequest = HrmRequest::query()->create([
            'employee_id' => $employee->id,
            'user_id' => auth()->id(),
            'type' => $loanType,
            'payload' => [
                'amount' => $amount,
                'installments' => $installments,
            ],
            'notes' => $data['reason'] ?? null,
            'status' => 'pending',
            'approval_step' => 1,
            'current_role' => 'direct_manager',
            'approval_log' => [],
        ]);

        if (Schema::hasTable('hrm_loans')) {
            HrmLoan::query()->create([
                'employee_id' => $employee->id,
                'type' => $loanType,
                'title' => ($loanType === 'advance' ? 'مساعده حقوق' : 'وام پرسنلی') . ' - ثبت خودکار پرتال',
                'principal' => $amount,
                'installment_amount' => round($amount / $installments, 2),
                'remaining_balance' => $amount,
                'installments_total' => $installments,
                'installments_paid' => 0,
                'status' => 'active',
            ]);
        }

        return response()->json([
            'data' => $this->formatRequest($hrmRequest),
            'message' => 'درخواست وام/مساعده با موفقیت ثبت شد.',
        ], 201);
    }

    public function requestApprove(Request $request, HrmRequest $hrmRequest): JsonResponse
    {
        $wf = app(HrmApprovalWorkflow::class);
        $status = $wf->approveModel($hrmRequest, $request->user());
        $hrmRequest->update(['reviewed_by' => $request->user()->id]);
        if ($status === HrmApprovalWorkflow::STATUS_APPROVED) {
            HrmNotifier::notify(
                $hrmRequest->employee_id,
                'request_approved',
                'تأیید درخواست',
                'درخواست '.$hrmRequest->type.' #'.$hrmRequest->id.' تأیید شد.'
            );
        }

        return response()->json([
            'data' => $this->formatRequest($hrmRequest->fresh('user')),
            'message' => $status === 'approved' ? 'Approved' : 'Advanced to '.$status,
        ]);
    }

    public function requestReject(Request $request, HrmRequest $hrmRequest): JsonResponse
    {
        $data = $request->validate(['notes' => 'nullable|string|max:2000']);
        $wf = app(HrmApprovalWorkflow::class);
        $wf->rejectModel($hrmRequest, $request->user(), $data['notes'] ?? null);
        $hrmRequest->update(['reviewed_by' => $request->user()->id]);
        HrmNotifier::notify(
            $hrmRequest->employee_id,
            'request_rejected',
            'رد درخواست',
            'درخواست '.$hrmRequest->type.' #'.$hrmRequest->id.' رد شد.'
        );

        return response()->json(['data' => $this->formatRequest($hrmRequest->fresh('user')), 'message' => __('messages.rejected')]);
    }

    public function requestsInbox(): JsonResponse
    {
        $wf = app(HrmApprovalWorkflow::class);
        $items = $wf->cartableFor(auth()->user());

        return response()->json(['data' => $items]);
    }

    public function myDocuments(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee || ! Schema::hasTable('hrm_personnel_documents')) {
            return response()->json(['data' => ['documents' => []]]);
        }

        $docs = HrmPersonnelDocument::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (HrmPersonnelDocument $d) => [
                'id' => $d->id,
                'title' => $d->title,
                'category' => $d->category,
                'document_type' => $d->document_type,
                'file_name' => $d->file_name,
                'created_at' => optional($d->created_at)?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json(['data' => ['documents' => $docs]]);
    }

    public function myDocumentsStore(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        if (! $employee) {
            return response()->json(['message' => __('messages.no_employee_profile_linked_to_this_user')], 404);
        }

        $data = $request->validate([
            'title' => 'required|string|max:200',
            'category' => 'nullable|string|max:100',
            'document_type' => 'nullable|string|max:100',
            'file' => 'required|file|max:10240',
        ]);

        $file = $request->file('file');
        $path = $file->store('hrm/personnel/' . $employee->id, 'public');

        $doc = HrmPersonnelDocument::query()->create([
            'employee_id' => $employee->id,
            'title' => $data['title'],
            'category' => $data['category'] ?? 'general',
            'document_type' => $data['document_type'] ?? 'user_upload',
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'mime_type' => $file->getClientMimeType(),
        ]);

        return response()->json(['data' => $doc, 'message' => __('messages.saved')], 201);
    }

    public function myDocumentDownload(HrmPersonnelDocument $document)
    {
        $employee = $this->resolveEmployee();
        if (! $employee || $document->employee_id !== $employee->id) {
            abort(403);
        }

        if (! Storage::disk('public')->exists($document->file_path)) {
            abort(404, 'File not found');
        }

        return Storage::disk('public')->download($document->file_path, $document->file_name);
    }

    protected function formatRequest(HrmRequest $r): array
    {
        return [
            'id' => $r->id,
            'type' => $r->type,
            'status' => $r->status,
            'approval_step' => $r->approval_step ?? null,
            'current_role' => $r->current_role ?? null,
            'approval_log' => $r->approval_log ?? [],
            'user_id' => $r->user_id,
            'employee_id' => $r->employee_id,
            'user_name' => $r->user?->name ?? $r->user?->email ?? (string) $r->user_id,
            'payload' => $r->payload,
            'notes' => $r->notes,
            'created_at' => optional($r->created_at)?->toIso8601String(),
        ];
    }
}
