<?php

namespace Modules\Hrm\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Hrm\Entities\HrmAttendanceRecord;
use Modules\Hrm\Entities\HrmCompensationPackage;
use Modules\Hrm\Entities\HrmEmployee;
use Modules\Hrm\Entities\HrmEmploymentDecree;
use Modules\Hrm\Entities\HrmLoan;
use Modules\Hrm\Entities\HrmLoanInstallment;
use Modules\Hrm\Entities\HrmMissionOrder;
use Modules\Hrm\Entities\HrmPayrollItem;
use Modules\Hrm\Entities\HrmPayrollRetroAdjustment;
use Modules\Hrm\Entities\HrmPayrollRun;
use Modules\Hrm\Entities\HrmPayrollSetting;
use Modules\Hrm\Entities\HrmSalaryStructure;
use Modules\Hrm\Entities\HrmTimesheet;

class IranianPayrollCalculator
{
    /**
     * Canonical statutory defaults (قانون کار ۱۴۰۵). Spec: tests/Unit/HrmIranianPayroll1405Test.php,
     * tests/Feature/HrmApiTest.php and the 1405-law migration seed. Stored settings
     * (hrm_payroll_settings) override these per-key in settings().
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'law_year' => 1405,
            'law_year_label' => '۱۴۰۵',
            'law_year_note' => 'مقادیر پیش‌فرض مصوبه مزد / بودجه ۱۴۰۵ (ریال). قابل ویرایش در تنظیمات حقوق.',
            'housing_allowance' => 14000000,
            'bon_allowance' => 18000000,
            'child_allowance_per_child' => 7166184,
            'marriage_allowance' => 5000000,
            'monthly_hours' => 220,
            'working_days_per_month' => 30,
            'overtime_multiplier' => 1.4,
            'night_shift_multiplier' => 1.35,
            'holiday_shift_multiplier' => 1.40,
            'mission_daily_allowance' => 1500000,
            'employee_insurance_percent' => 7,
            'employer_insurance_percent' => 20,
            'unemployment_insurance_percent' => 3,
            'insurance_ceiling' => 221550000,
            'minimum_monthly_wage' => 166255500,
            'minimum_daily_wage' => 5541850,
            'minimum_hourly_wage' => 756050,
            'seniority_daily_rate' => 166667,
            'seniority_monthly_amount' => 5000000,
            'min_wage_engagements' => ['full_time'],
            'apply_benefits_engagements' => ['full_time', 'part_time', 'remote'],
            // SSO / workshop identity (insurance list exports).
            'workshop_code' => '',
            'workshop_name' => '',
            'workshop_address' => '',
            'employer_name' => '',
            'sso_list_no' => '',
            'sso_contract_row' => '',
            'sso_list_description' => '',
            // HR notification channels (HrmNotifier) — tokens are write-only
            // and stripped from settingsGet responses.
            'external_notifications_enabled' => true,
            'notify_channels' => [],
            'notify_events' => [],
            'telegram_bot_token' => '',
            'bale_bot_token' => '',
            'eydi_month' => 12,
            'eydi_months_factor' => 2,
            'eydi_min_wage_months' => 2,
            'eydi_cap_min_wage_months' => 3,
            'eydi_prorate' => true,
            'severance_months_per_year' => 1,
            'severance_prorate' => true,
            'insurance_deductible_fraction' => 2 / 7,
            'tax_brackets' => [
                ['limit' => 400000000, 'rate' => 0.0],
                ['limit' => 700000000, 'rate' => 0.10],
                ['limit' => 1000000000, 'rate' => 0.15],
                ['limit' => 1400000000, 'rate' => 0.20],
                ['limit' => null, 'rate' => 0.30],
            ],
        ];
    }

    /**
     * Stored settings merged over the canonical defaults. Keys missing from the
     * defaults are ignored (stored values only apply to known keys).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $defaults = $this->defaults();

        if (Schema::hasTable('hrm_payroll_settings')) {
            $rows = HrmPayrollSetting::all()->pluck('value', 'key')->toArray();
            foreach ($rows as $k => $v) {
                if (isset($defaults[$k])) {
                    $defaults[$k] = is_numeric($v) ? (float) $v : $v;
                }
            }
        }

        return $defaults;
    }

    /**
     * عیدی (year-end bonus): 2× monthly wage, capped at 3× the statutory minimum
     * monthly wage, prorated by service months when eydi_prorate is enabled.
     */
    public function eydiAmount(float $base, array $settings, ?HrmEmployee $employee = null): float
    {
        $factor = (float) ($settings['eydi_months_factor'] ?? $settings['eydi_min_wage_months'] ?? 2);
        $capMonths = (float) ($settings['eydi_cap_min_wage_months'] ?? 3);
        $minWage = (float) ($settings['minimum_monthly_wage'] ?? 0);

        $amount = $base * $factor;
        if ($minWage > 0 && $capMonths > 0) {
            $amount = min($amount, $minWage * $capMonths);
        }

        if (! empty($settings['eydi_prorate']) && $employee !== null && $employee->hire_date !== null) {
            $months = (int) floor(now()->diffInMonths(Carbon::parse($employee->hire_date)));
            if ($months > 0) {
                $months = min(12, $months);
                $amount *= $months / 12;
            }
        }

        return round($amount, 2);
    }

    /**
     * سنوات پایان خدمت (severance): one month of the last wage per year of
     * service, prorated by months when severance_prorate is enabled.
     */
    public function severanceAmount(HrmEmployee $employee, float $base, array $settings): float
    {
        $monthsPerYear = max(0, (float) ($settings['severance_months_per_year'] ?? 1));
        if ($employee->hire_date === null) {
            return 0.0;
        }

        $months = (int) floor(now()->diffInMonths(Carbon::parse($employee->hire_date)));
        if ($months <= 0) {
            return 0.0;
        }

        $amount = ($base * $monthsPerYear) * ($months / 12);
        if (empty($settings['severance_prorate'])) {
            $amount = ($base * $monthsPerYear) * floor($months / 12);
        }

        return round($amount, 2);
    }

    /**
     * Clear every payroll artifact of a run so it can be recalculated safely
     * (idempotent calculate / payslip re-issue).
     */
    public function resetRun(int $runId): void
    {
        HrmPayrollItem::query()->where('payroll_run_id', $runId)->delete();

        if (Schema::hasTable('hrm_loan_installments') && Schema::hasColumn('hrm_loan_installments', 'payroll_run_id')) {
            HrmLoanInstallment::query()->where('payroll_run_id', $runId)->delete();
        }
    }

    /**
     * breakdown.lines as the code => amount map the payslip template and the
     * issue-payslip page expect (e.g. lines.bon). Rows without an explicit code
     * fall back to a slug of their title.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, float>
     */
    private function lineTotals(array $lines): array
    {
        $totals = [];
        foreach ($lines as $i => $row) {
            $code = (string) ($row['code'] ?? '');
            if ($code === '') {
                $code = str_replace('-', '_', mb_strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', (string) ($row['title'] ?? '')) ?: ''));
                if ($code === '') {
                    $code = 'line_'.$i;
                }
            }
            $totals[$code] = round((float) ($row['amount'] ?? 0), 2);
        }

        return $totals;
    }

    public function forEmployee(HrmEmployee $employee, int $year, int $month, ?int $runId = null, bool $includeRetro = true): array
    {
        $settings = $this->settings();
        $engagement = $employee->engagement_type ?? 'full_time';

        // 1. Resolve Effective Base Salary:
        // Automatically check for approved employment decrees (احکام کارگزینی) effective for this month
        $base = (float) $employee->base_salary;
        $targetMonthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        if (Schema::hasTable('hrm_employment_decrees')) {
            $effectiveDecree = HrmEmploymentDecree::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'approved')
                ->where('effective_from', '<=', $targetMonthEnd)
                ->where(function ($q) use ($targetMonthEnd) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $targetMonthEnd);
                })
                ->latest('effective_from')
                ->first();

            if ($effectiveDecree && (float) $effectiveDecree->base_salary > 0) {
                $base = (float) $effectiveDecree->base_salary;
            }
        }

        $lines = [];

        // Engagement rules: statutory benefits
        $housing = (float) ($settings['housing_allowance'] ?? 0);
        $bon = (float) ($settings['bon_allowance'] ?? 0);

        if (in_array($engagement, ['freelance', 'project'], true)) {
            $housing = 0.0;
            $bon = 0.0;
        } elseif ($engagement === 'part_time' || $engagement === 'remote') {
            $ratio = $this->prorationRatio($employee->id, $year, $month, (float) ($settings['monthly_hours'] ?? 220));
            $housing = round($housing * $ratio, 2);
            $bon = round($bon * $ratio, 2);
        }

        /**
         * Earning lines keyed by component code (bon, housing, child, …).
         * When the organization component catalogue (hrm_payroll_components,
         * seeded by the 1405-law migration) is present it supersedes the
         * settings-based statutory amounts; otherwise the statutory fallback below
         * applies. Freelance/project engagements receive no benefit lines.
         */
        $benefitRows = [];
        $orgComponents = collect();
        if (! in_array($engagement, ['freelance', 'project'], true) && Schema::hasTable('hrm_payroll_components')) {
            $orgComponents = \Illuminate\Support\Facades\DB::table('hrm_payroll_components')
                ->where('is_active', true)
                ->where('type', 'earning')
                ->get();
        }

        if ($orgComponents->isNotEmpty()) {
            $insuredDependents = (int) $employee->dependents()->where('is_insured', true)->count();
            $isMarried = ($employee->marital_status ?? 'single') === 'married';
            $eydiMonth = (int) ($settings['eydi_month'] ?? 12);

            foreach ($orgComponents as $component) {
                $defaultAmount = (float) $component->default_amount;
                $amount = match ((string) $component->calculation) {
                    'per_insured_dependent' => $defaultAmount * $insuredDependents,
                    'marital' => $isMarried ? $defaultAmount : 0.0,
                    // عیدی فقط در ماه اعیاد؛ سنوات در پیش‌نمایش/انهای خدمت لحاظ می‌شود.
                    'eydi' => ((int) $month === $eydiMonth) ? $this->eydiAmount($base, $settings, $employee) : 0.0,
                    'severance' => 0.0,
                    default => $defaultAmount,
                };

                $benefitRows[(string) $component->code] = [
                    'code' => (string) $component->code,
                    'title' => (string) $component->name,
                    'amount' => round($amount, 2),
                    'is_insurable' => (bool) ($component->is_insurable ?? true),
                    'is_taxable' => (bool) ($component->is_taxable ?? true),
                ];
            }
        } else {
            if ($housing > 0) {
                $benefitRows['housing'] = ['code' => 'housing', 'title' => 'حق مسکن', 'amount' => $housing, 'is_insurable' => true, 'is_taxable' => true];
            }
            if ($bon > 0) {
                $benefitRows['bon'] = ['code' => 'bon', 'title' => 'بن و خواربار', 'amount' => $bon, 'is_insurable' => true, 'is_taxable' => true];
            }

            // Child allowance (اولاد)
            $children = (int) ($employee->profile?->children_count ?? 0);
            if ($children > 0 && ! in_array($engagement, ['freelance', 'project'], true)) {
                $childRate = (float) ($settings['child_allowance_per_child'] ?? 0);
                $childTotal = round($childRate * $children, 2);
                $benefitRows['child'] = ['code' => 'child', 'title' => "حق اولاد ({$children} فرزند)", 'amount' => $childTotal, 'is_insurable' => false, 'is_taxable' => false];
            }

            // Marriage allowance (تأهل)
            $marital = $employee->marital_status ?? 'single';
            if ($marital === 'married' && ! in_array($engagement, ['freelance', 'project'], true)) {
                $marriage = (float) ($settings['marriage_allowance'] ?? 0);
                if ($marriage > 0) {
                    $benefitRows['marital'] = ['code' => 'marital', 'title' => 'حق تأهل', 'amount' => $marriage, 'is_insurable' => true, 'is_taxable' => true];
                }
            }
        }

        $lines = array_values($benefitRows);

        // Active Compensation Package or Custom Salary Structure Components
        $insuranceOn = ! in_array($engagement, ['freelance', 'project'], true);
        $taxOn = $employee->tax_exempt ? false : true;

        if (Schema::hasTable('hrm_compensation_packages')) {
            $package = HrmCompensationPackage::query()
                ->where('employee_id', $employee->id)
                ->where('is_active', true)
                ->where('effective_from', '<=', Carbon::create($year, $month, 1)->endOfMonth()->toDateString())
                ->latest('effective_from')
                ->first();

            if ($package) {
                $structure = HrmSalaryStructure::query()->where('package_id', $package->id)->first();
                if ($structure && is_array($structure->components)) {
                    foreach ($structure->components as $c) {
                        $amt = (float) ($c['amount'] ?? 0);
                        if ($amt > 0) {
                            $lines[] = [
                                'title' => $c['title'] ?? 'مزایای مستمر',
                                'amount' => $amt,
                                'is_insurable' => (bool) ($c['is_insurable'] ?? true),
                                'is_taxable' => (bool) ($c['is_taxable'] ?? true),
                            ];
                        }
                    }
                }
            }
        }

        // Dynamic lookup from hrm_salary_components (if configured)
        if (Schema::hasTable('hrm_salary_components') && Schema::hasTable('hrm_employee_salary_components')) {
            $assignedComponents = $employee->salaryComponents()
                ->where('is_active', true)
                ->get();

            foreach ($assignedComponents as $component) {
                $amount = (float) $component->pivot->amount;
                $row = [
                    'code' => (string) ($component->code ?? ''),
                    'title' => $component->name,
                    'amount' => $amount,
                    'is_insurable' => (bool) $component->is_insurable,
                    'is_taxable' => (bool) ($component->is_taxable ?? true),
                ];

                // An employee-assigned component overrides the organization-wide
                // line with the same code instead of double-counting it.
                $replaced = false;
                if ($row['code'] !== '') {
                    foreach ($lines as $i => $existing) {
                        if (($existing['code'] ?? null) === $row['code']) {
                            $lines[$i] = $row;
                            $replaced = true;
                            break;
                        }
                    }
                }
                if (! $replaced) {
                    $lines[] = $row;
                }
            }
        }

        // Compute insurable & taxable base from lines
        $insurable = $insuranceOn ? $base : 0.0;
        $taxableEarnings = $taxOn ? $base : 0.0;

        foreach ($lines as $ln) {
            $amount = (float) $ln['amount'];
            if ($insuranceOn && ($ln['is_insurable'] ?? true)) {
                $insurable += $amount;
            }
            if ($taxOn && ($ln['is_taxable'] ?? true)) {
                $taxableEarnings += $amount;
            }
        }

        // Direct integration with Attendance Work Rule Engine & approved hours
        $workRuleEngine = app(HrmAttendanceWorkRuleEngine::class);
        $attendanceFactors = $workRuleEngine->evaluateMonthlyAttendanceFactors($employee, $year, $month);

        $monthlyHours = max(1, (float) ($settings['monthly_hours'] ?? 220));
        $hourly = $base > 0 ? $base / $monthlyHours : 0;

        // Overtime: max of timesheets approved overtime vs physical attendance records
        $overtimeHours = max($this->approvedHours($employee->id, 'overtime', $year, $month), (float) ($attendanceFactors['overtime_hours'] ?? 0));
        $overtimeMultiplier = (float) ($settings['overtime_multiplier'] ?? 1.4);
        $overtime = round($overtimeHours * $hourly * $overtimeMultiplier, 2);

        // Night work allowance (فوق‌العاده شب‌کاری ماده ۵۸ - ۳۵٪)
        $nightHours = max($this->approvedHours($employee->id, 'night', $year, $month), (float) ($attendanceFactors['night_hours'] ?? 0));
        $nightMultiplier = (float) ($settings['night_shift_multiplier'] ?? 1.35) - 1.0; // differential extra (35%)
        $nightAllowance = round($nightHours * $hourly * $nightMultiplier, 2);

        // Holiday work allowance (فوق‌العاده تعطیل‌کاری ماده ۶۲ - ۴۰٪)
        $holidayHours = max($this->approvedHours($employee->id, 'holiday', $year, $month), (float) ($attendanceFactors['holiday_hours'] ?? 0));
        $holidayMultiplier = (float) ($settings['holiday_shift_multiplier'] ?? 1.40) - 1.0; // differential extra (40%)
        $holidayAllowance = round($holidayHours * $hourly * $holidayMultiplier, 2);

        // Shift rotation allowance (فوق‌العاده نوبت‌کاری مواد ۵۵ و ۵۶ بر اساس درصد پایه)
        $shiftPercent = (float) ($attendanceFactors['shift_allowance_percent'] ?? 0);
        $shiftAllowance = round($base * ($shiftPercent / 100.0), 2);

        // Mission Allowance (ماده ۴۶ قانون کار)
        $missionDays = max($this->approvedHours($employee->id, 'mission', $year, $month, 'days'), (float) ($attendanceFactors['mission_days'] ?? 0));
        $missionAmountFromOrders = (float) ($attendanceFactors['mission_pay'] ?? 0);
        $missionAmountFromCalc = $this->approvedHours($employee->id, 'mission', $year, $month, 'amount');
        $missionAmount = max($missionAmountFromOrders, $missionAmountFromCalc);

        $dailyAllowanceConfig = (float) ($settings['mission_daily_allowance'] ?? 0);
        $statutoryMissionAllowance = $missionDays > 0 ? max($missionAmount, round($missionDays * $dailyAllowanceConfig, 2)) : $missionAmount;
        $mission = round($statutoryMissionAllowance, 2);

        // Segregate retroactive differentials (معوقات سال جاری و سنوات قبل)
        $retroCurrentYear = 0.0;
        $retroPriorYears = 0.0;
        $retroEmployeeIns = 0.0;
        $retroTax = 0.0;

        if ($includeRetro && Schema::hasTable('hrm_payroll_retro_adjustments')) {
            $retroQuery = HrmPayrollRetroAdjustment::query()
                ->where('employee_id', $employee->id)
                ->where(function ($q) use ($runId) {
                    if ($runId) {
                        $q->where('payroll_run_id', $runId)->orWhere(function ($q2) {
                            $q2->whereNull('payroll_run_id')->whereIn('status', ['pending', 'approved']);
                        });
                    } else {
                        $q->whereNull('payroll_run_id')->whereIn('status', ['pending', 'approved']);
                    }
                });

            $retroList = $retroQuery->get();

            foreach ($retroList as $r) {
                $diffAmt = (float) $r->differential_amount;
                $diffIns = (float) $r->differential_insurance;
                $diffTx = (float) $r->differential_tax;

                if ((int) $r->target_year === (int) $year) {
                    $retroCurrentYear += $diffAmt;
                } else {
                    $retroPriorYears += $diffAmt;
                }

                $retroEmployeeIns += $diffIns;
                $retroTax += $diffTx;

                // If executing within an actual run, link and transition to applied
                if ($runId && $r->payroll_run_id !== $runId) {
                    $r->update([
                        'payroll_run_id' => $runId,
                        'status' => 'applied',
                    ]);
                }
            }
        }

        $totalRetro = round($retroCurrentYear + $retroPriorYears, 2);

        $shiftTotal = round($nightAllowance + $holidayAllowance + $shiftAllowance, 2);
        $earnings = round(array_sum(array_column($lines, 'amount')) + $overtime + $shiftTotal + $mission + $totalRetro, 2);

        if ((string) ($employee->pay_basis ?? '') === 'project_fee') {
            // حق‌الزحمه پروژه: the agreed fee IS the gross for the period.
            $gross = round((float) ($employee->project_fee ?? 0), 2);
        } else {
            $gross = round($base + $earnings, 2);
        }

        if ($insuranceOn) {
            $insurable += $overtime + $shiftTotal + $mission;
        }
        if ($taxOn) {
            $taxableEarnings += $overtime + $shiftTotal + $mission;
        }

        $ceiling = (float) ($settings['insurance_ceiling'] ?? 0);
        $insurableBase = $ceiling > 0 ? min($insurable, $ceiling) : $insurable;
        $employeeIns = $insuranceOn ? round(($insurableBase * ((float) ($settings['employee_insurance_percent'] ?? 7)) / 100) + $retroEmployeeIns, 2) : 0.0;
        $employerIns = $insuranceOn ? round($insurableBase * ((float) ($settings['employer_insurance_percent'] ?? 20)) / 100, 2) : 0.0;
        $unemployment = $insuranceOn ? round($insurableBase * ((float) ($settings['unemployment_insurance_percent'] ?? 3)) / 100, 2) : 0.0;

        $fraction = (float) ($settings['insurance_deductible_fraction'] ?? (2 / 7));
        $taxable = $taxOn ? max(0, $taxableEarnings - (($employeeIns - $retroEmployeeIns) * $fraction)) : 0.0;
        $regularTax = $taxOn ? $this->calculateTax($taxable, $settings['tax_brackets'] ?? []) : 0.0;
        $tax = round($regularTax + $retroTax, 2);

        // Apply real loan deductions
        $loanDeduction = 0.0;
        $advanceDeduction = 0.0;
        if ($runId) {
            [$loanDeduction, $advanceDeduction] = $this->applyLoanInstallments($employee->id, $runId);
        } else {
            // Preview loan installments without saving
            $activeLoans = HrmLoan::query()
                ->where('employee_id', $employee->id)
                ->where('status', 'active')
                ->where('remaining_balance', '>', 0)
                ->get();

            foreach ($activeLoans as $l) {
                $ded = min((float) $l->remaining_balance, (float) $l->installment_amount);
                if ($l->type === 'advance') {
                    $advanceDeduction += $ded;
                } else {
                    $loanDeduction += $ded;
                }
            }
        }

        $otherDeductions = round($loanDeduction + $advanceDeduction, 2);
        $deductions = round($employeeIns + $tax + $otherDeductions, 2);
        $net = round($gross - $deductions, 2);

        return [
            'gross' => $gross,
            'deductions' => $deductions,
            'net' => $net,
            'breakdown' => [
                'base' => $base,
                'lines' => $this->lineTotals($lines),
                'overtime' => $overtime,
                'night_allowance' => $nightAllowance,
                'holiday_allowance' => $holidayAllowance,
                'shift_allowance' => $shiftAllowance,
                'shift_pattern' => (string) ($attendanceFactors['shift_pattern'] ?? 'standard'),
                'mission' => $mission,
                'retro_current_year' => $retroCurrentYear,
                'retro_prior_years' => $retroPriorYears,
                'retro_total' => $totalRetro,
                'gross' => $gross,
                'insurance_applicable' => $insuranceOn,
                'tax_applicable' => $taxOn,
                'earnings_total' => $earnings,
                'insurable' => round($insurableBase, 2),
                'employee_insurance' => $employeeIns,
                'employer_insurance' => $employerIns,
                'unemployment_insurance' => $unemployment,
                'taxable' => round($taxable, 2),
                'tax' => $tax,
                'loan_deduction' => $loanDeduction,
                'advance_deduction' => $advanceDeduction,
                'other_deductions' => round($otherDeductions, 2),
            ],
        ];
    }

    public function calculateTax(float $taxable, array $brackets): float
    {
        if ($taxable <= 0) {
            return 0.0;
        }

        $tax = 0.0;
        $prevLimit = 0.0;

        foreach ($brackets as $b) {
            // Supports both bracket shapes: {limit, rate-fraction} (calculator
            // defaults) and {up_to, rate-percent} (1405-law settings seed).
            if (array_key_exists('up_to', $b)) {
                $limit = $b['up_to'] !== null ? (float) $b['up_to'] : null;
                $rate = (float) $b['rate'] / 100;
            } else {
                $limit = $b['limit'] !== null ? (float) $b['limit'] : null;
                $rate = (float) $b['rate'];
            }

            if ($limit === null) {
                if ($taxable > $prevLimit) {
                    $tax += ($taxable - $prevLimit) * $rate;
                }
                break;
            }

            if ($taxable > $limit) {
                $tax += ($limit - $prevLimit) * $rate;
                $prevLimit = $limit;
            } else {
                if ($taxable > $prevLimit) {
                    $tax += ($taxable - $prevLimit) * $rate;
                }
                break;
            }
        }

        return round($tax, 2);
    }

    public function prorationRatio(int $employeeId, int $year, int $month, float $monthlyHours = 220.0): float
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = Carbon::create($year, $month, 1)->endOfMonth();

        $workedHours = 0.0;

        if (Schema::hasTable('hrm_timesheets')) {
            $workedHours = (float) HrmTimesheet::query()
                ->where('employee_id', $employeeId)
                ->where('status', 'approved')
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->sum('hours');
        }

        if ($workedHours <= 0 && Schema::hasTable('hrm_attendance_records')) {
            $records = HrmAttendanceRecord::query()
                ->where('employee_id', $employeeId)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->get();

            foreach ($records as $r) {
                $workedHours += (float) ($r->worked_hours ?: 0);
            }
        }

        if ($workedHours <= 0) {
            return 1.0; // fallback full
        }

        return min(1.0, round($workedHours / max(1.0, $monthlyHours), 4));
    }

    /**
     * Real calculation of approved overtime, night, holiday, or mission hours.
     * Dynamic lookup supporting hour_type on timesheet, fallback to WorkRuleEngine, and settings['monthly_hours'].
     */
    public function approvedHours(int $employeeId, string $type, int $year, int $month, string $mode = 'hours'): float
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = Carbon::create($year, $month, 1)->endOfMonth();

        if ($type === 'mission') {
            if (! Schema::hasTable('hrm_mission_orders')) {
                return 0.0;
            }

            $orders = HrmMissionOrder::query()
                ->where('employee_id', $employeeId)
                ->whereIn('status', ['hr_approved', 'settled', 'manager_approved'])
                ->whereBetween('starts_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->get();

            if ($mode === 'days') {
                $days = 0.0;
                foreach ($orders as $order) {
                    $s = Carbon::parse($order->starts_at);
                    $e = Carbon::parse($order->ends_at);
                    $days += max(1.0, round($e->diffInHours($s) / 24.0, 1));
                }
                return $days;
            }

            if ($mode === 'amount') {
                $sum = 0.0;
                foreach ($orders as $order) {
                    $amt = (float) $order->per_diem_rate;
                    if ($amt <= 0) {
                        $amt = (float) $order->total_allowance;
                    }
                    $sum += $amt;
                }
                return $sum;
            }

            return 0.0;
        }

        if (Schema::hasTable('hrm_timesheets')) {
            $hasHourType = Schema::hasColumn('hrm_timesheets', 'hour_type');

            if ($hasHourType) {
                $explicitHours = (float) HrmTimesheet::query()
                    ->where('employee_id', $employeeId)
                    ->where('status', 'approved')
                    ->where('hour_type', $type)
                    ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                    ->sum('hours');

                if ($explicitHours > 0) {
                    return $explicitHours;
                }
            }

            // 1. Fallback for Overtime: if timesheets logged standard/null hours exceeding standard monthly hours
            if ($type === 'overtime') {
                $timesheetHours = (float) HrmTimesheet::query()
                    ->where('employee_id', $employeeId)
                    ->where('status', 'approved')
                    ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                    ->sum('hours');

                $settings = $this->settings();
                $standardMonthlyHours = (float) ($settings['monthly_hours'] ?? 220);

                if ($timesheetHours > $standardMonthlyHours) {
                    return round($timesheetHours - $standardMonthlyHours, 2);
                }
            }

            // 2. Fallback for Night & Holiday: evaluate from physical work records or WorkRuleEngine
            if ($type === 'night' || $type === 'holiday') {
                $employee = HrmEmployee::query()->find($employeeId);
                if ($employee) {
                    $workRuleEngine = app(HrmAttendanceWorkRuleEngine::class);
                    $factors = $workRuleEngine->evaluateMonthlyAttendanceFactors($employee, $year, $month);
                    return $type === 'night'
                        ? (float) ($factors['night_hours'] ?? 0.0)
                        : (float) ($factors['holiday_hours'] ?? 0.0);
                }
            }
        }

        return 0.0;
    }

    /**
     * Real loan and salary advance installment deduction:
     * - Finds active loans with remaining_balance > 0
     * - Creates or updates real installment records in hrm_loan_installments
     * - Syncs loan remaining balance and increments installments_paid
     */
    public function applyLoanInstallments(int $employeeId, int $runId): array
    {
        if (! Schema::hasTable('hrm_loans') || ! Schema::hasTable('hrm_loan_installments')) {
            return [0.0, 0.0];
        }

        $activeLoans = HrmLoan::query()
            ->where('employee_id', $employeeId)
            ->where('status', 'active')
            ->where('remaining_balance', '>', 0)
            ->get();

        $loanTotal = 0.0;
        $advanceTotal = 0.0;

        foreach ($activeLoans as $loan) {
            $deduction = min((float) $loan->remaining_balance, (float) $loan->installment_amount);
            if ($deduction <= 0) {
                continue;
            }

            // Record installment
            HrmLoanInstallment::query()->updateOrCreate(
                [
                    'loan_id' => $loan->id,
                    'payroll_run_id' => $runId,
                ],
                [
                    'amount' => $deduction,
                    'paid_at' => now(),
                    'is_settled' => true,
                ]
            );

            // Sync balance and installments count
            $this->syncLoanBalance($loan->id, $deduction, $runId);

            if ($loan->type === 'advance') {
                $advanceTotal += $deduction;
            } else {
                $loanTotal += $deduction;
            }
        }

        return [round($loanTotal, 2), round($advanceTotal, 2)];
    }

    /**
     * Synchronize loan balance after installment deduction and mark settled if fully repaid.
     */
    public function syncLoanBalance(int $loanId, float $installmentAmount, ?int $runId = null): void
    {
        if (! Schema::hasTable('hrm_loans')) {
            return;
        }

        $loan = HrmLoan::query()->find($loanId);
        if (! $loan) {
            return;
        }

        $newBalance = max(0.0, round((float) $loan->remaining_balance - $installmentAmount, 2));
        $paidCount = (int) $loan->installments_paid + 1;

        $updates = [
            'remaining_balance' => $newBalance,
            'installments_paid' => $paidCount,
        ];

        if ($newBalance <= 0) {
            $updates['status'] = 'settled';
        }

        $loan->update($updates);
    }
}
