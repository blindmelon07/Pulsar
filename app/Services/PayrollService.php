<?php

namespace App\Services;

use App\Enums\HolidayType;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\LoanStatus;
use App\Enums\PayBasis;
use App\Enums\PaymentMethod;
use App\Enums\PayrollFrequency;
use App\Enums\PayrollKind;
use App\Enums\PayrollStatus;
use App\Enums\PayslipAdjustmentKind;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipAdjustment;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payroll runs and payslip computation.
 *
 * Each day of the period counts as one of: not employed, rest day (worked or not), regular or special holiday
 * (worked or not), worked day, paid leave, or absence (no attendance and no approved paid leave; approved unpaid
 * leave is an absence too).
 *
 * Daily-paid: basic = daily rate × (days worked + paid leave days); unworked regular holidays are paid as holiday pay.
 * Monthly-paid: basic = monthly salary × share of the month; absences and days outside employment are deducted.
 * Both: worked holidays earn the holiday premium, worked rest days earn the rest-day rate, approved overtime earns
 * the overtime rate, late and undertime minutes are deducted, and agents earn commission on the period's collections.
 * Active loans and cash advances are then deducted from what is left of the net pay.
 *
 * @phpstan-type RunData array{frequency: string, period_start: string, period_end: string, pay_date: string, notes: string|null}
 * @phpstan-type AdjustmentData array{kind: string, description: string, amount: string, is_taxable: bool}
 * @phpstan-type PayData array{expense_category_id: int, method: string, reference: string|null}
 */
class PayrollService
{
    public function __construct(
        private DocumentNumber $numbers,
        private PayrollContributions $contributions,
        private AgentPerformance $agents,
        private ExpenseService $expenses,
        private ThirteenthMonthPay $thirteenthMonth,
        private FinalPay $finalPay,
    ) {}

    /**
     * @param  RunData  $data
     */
    public function create(array $data, User $user): PayrollRun
    {
        if (CarbonImmutable::parse($data['period_start'])->diffInDays(CarbonImmutable::parse($data['period_end'])) > 30) {
            throw ValidationException::withMessages(['period_end' => 'A pay period can be at most 31 days long.']);
        }

        $overlapping = PayrollRun::query()
            ->where('kind', PayrollKind::Regular)
            ->whereDate('period_start', '<=', $data['period_end'])
            ->whereDate('period_end', '>=', $data['period_start'])
            ->first();

        if ($overlapping !== null) {
            throw ValidationException::withMessages(['period_start' => "Payroll {$overlapping->number} already covers part of this period ({$overlapping->periodLabel()})."]);
        }

        return DB::transaction(function () use ($data, $user): PayrollRun {
            $run = PayrollRun::query()->create([
                ...$data,
                'kind' => PayrollKind::Regular,
                'number' => $this->numbers->next('payroll_run'),
                'status' => PayrollStatus::Draft,
                'user_id' => $user->id,
            ]);

            $this->generate($run);

            return $run;
        });
    }

    /**
     * Start a 13th month run for a calendar year. Only one draft 13th month run per year at a time, so two drafts
     * cannot both pay the same twelfth.
     *
     * @param  array{year: int, pay_date: string, notes: string|null}  $data
     */
    public function createThirteenthMonth(array $data, User $user): PayrollRun
    {
        $draft = PayrollRun::query()
            ->where('kind', PayrollKind::ThirteenthMonth)
            ->where('status', PayrollStatus::Draft)
            ->whereDate('period_start', "{$data['year']}-01-01")
            ->first();

        if ($draft !== null) {
            throw ValidationException::withMessages(['year' => "Draft {$draft->number} is already computing the {$data['year']} 13th month pay."]);
        }

        return DB::transaction(function () use ($data, $user): PayrollRun {
            $run = PayrollRun::query()->create([
                'number' => $this->numbers->next('payroll_run'),
                'kind' => PayrollKind::ThirteenthMonth,
                'frequency' => PayrollFrequency::Monthly,
                'period_start' => "{$data['year']}-01-01",
                'period_end' => "{$data['year']}-12-31",
                'pay_date' => $data['pay_date'],
                'notes' => $data['notes'],
                'status' => PayrollStatus::Draft,
                'user_id' => $user->id,
            ]);

            $this->generate($run);

            return $run;
        });
    }

    /**
     * Start the final pay of a separated employee. Draft regular payrolls that already include the employee's last
     * period are regenerated without them, since the final pay now pays that salary.
     *
     * @param  array{employee_id: int, frequency: string, pay_date: string, notes: string|null}  $data
     */
    public function createFinalPay(array $data, User $user): PayrollRun
    {
        $employee = Employee::query()->findOrFail($data['employee_id']);

        if ($employee->separated_on === null) {
            throw ValidationException::withMessages(['employee_id' => "Set {$employee->fullName()}'s separation date on the employee record first."]);
        }

        $existing = PayrollRun::query()->where('kind', PayrollKind::FinalPay)->where('employee_id', $employee->id)->first();

        if ($existing !== null) {
            throw ValidationException::withMessages(['employee_id' => "{$employee->fullName()} already has final pay {$existing->number}."]);
        }

        $period = FinalPay::periodFor(CarbonImmutable::parse($employee->separated_on), PayrollFrequency::from($data['frequency']));

        return DB::transaction(function () use ($data, $user, $employee, $period): PayrollRun {
            $run = PayrollRun::query()->create([
                'number' => $this->numbers->next('payroll_run'),
                'kind' => PayrollKind::FinalPay,
                'employee_id' => $employee->id,
                'frequency' => $data['frequency'],
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'pay_date' => $data['pay_date'],
                'notes' => $data['notes'],
                'status' => PayrollStatus::Draft,
                'user_id' => $user->id,
            ]);

            $this->generate($run);

            PayrollRun::query()
                ->where('kind', PayrollKind::Regular)
                ->where('status', PayrollStatus::Draft)
                ->whereHas('payslips', fn ($query) => $query->where('employee_id', $employee->id))
                ->whereDate('period_start', '<=', $period['end'])
                ->whereDate('period_end', '>=', $period['start'])
                ->get()
                ->each(fn (PayrollRun $regular) => $this->generate($regular));

            return $run;
        });
    }

    /**
     * (Re)compute every payslip of a draft run from current attendance, leaves and rates. Manual adjustments are kept.
     */
    public function generate(PayrollRun $run): void
    {
        $this->ensureStatus($run, PayrollStatus::Draft);

        if ($run->isThirteenthMonth()) {
            $this->generateThirteenthMonth($run);

            return;
        }

        if ($run->isFinalPay()) {
            DB::transaction(function () use ($run): void {
                $payslip = $run->payslips()->with('adjustments')->first();
                $employee = Employee::query()->with('agent')->findOrFail($run->employee_id);
                $this->savePayslip($run, $employee, $this->finalPayAttributes($run, $employee, $payslip !== null ? $payslip->adjustments : collect()), $payslip);
                $this->updateTotals($run);
            });

            return;
        }

        DB::transaction(function () use ($run): void {
            $employees = Employee::query()
                ->employedBetween($run->period_start->toDateString(), $run->period_end->toDateString())
                ->where(fn ($query) => $query->where('is_active', true)->orWhereNotNull('separated_on'))
                ->whereNotIn('id', $this->paidByFinalPay($run))
                ->with('agent')
                ->get();

            $run->payslips()->whereNotIn('employee_id', $employees->pluck('id'))->delete();

            $context = $this->context($run, $employees->pluck('id')->all());
            $existing = $run->payslips()->with('adjustments')->get()->keyBy('employee_id');

            foreach ($employees as $employee) {
                $payslip = $existing->get($employee->id);
                $adjustments = $payslip !== null ? $payslip->adjustments : collect();
                $this->savePayslip($run, $employee, $this->compute($run, $employee, $context, $adjustments), $payslip);
            }

            $this->updateTotals($run);
        });
    }

    /**
     * @param  AdjustmentData  $data
     */
    public function addAdjustment(Payslip $payslip, array $data): PayslipAdjustment
    {
        $this->ensureStatus($payslip->payrollRun, PayrollStatus::Draft);

        return DB::transaction(function () use ($payslip, $data): PayslipAdjustment {
            $adjustment = $payslip->adjustments()->create([
                'kind' => PayslipAdjustmentKind::from($data['kind']),
                'description' => $data['description'],
                'amount' => Money::fromCents(Money::toCents($data['amount'])),
                'is_taxable' => $data['kind'] === PayslipAdjustmentKind::Earning->value ? $data['is_taxable'] : true,
            ]);

            $this->recalculate($payslip);

            if (Money::toCents($payslip->net_pay) < 0) {
                throw ValidationException::withMessages(['amount' => 'This deduction would make the net pay negative.']);
            }

            return $adjustment;
        });
    }

    public function removeAdjustment(PayslipAdjustment $adjustment): void
    {
        $payslip = $adjustment->payslip;
        $this->ensureStatus($payslip->payrollRun, PayrollStatus::Draft);

        DB::transaction(function () use ($adjustment, $payslip): void {
            $adjustment->delete();
            $this->recalculate($payslip);
        });
    }

    public function finalize(PayrollRun $run): void
    {
        $this->ensureStatus($run, PayrollStatus::Draft);

        if (! $run->payslips()->exists()) {
            throw ValidationException::withMessages(['run' => 'This payroll has no payslips. Add employees, then regenerate it.']);
        }

        $run->update(['status' => PayrollStatus::Finalized, 'finalized_at' => now()]);
    }

    public function reopen(PayrollRun $run): void
    {
        $this->ensureStatus($run, PayrollStatus::Finalized);
        $run->update(['status' => PayrollStatus::Draft, 'finalized_at' => null]);
    }

    /**
     * Mark a finalized run paid and post its gross pay as one expense.
     *
     * @param  PayData  $data
     */
    public function pay(PayrollRun $run, array $data, User $user): void
    {
        $this->ensureStatus($run, PayrollStatus::Finalized);

        DB::transaction(function () use ($run, $data, $user): void {
            $withheld = Money::fromCents(Money::toCents($run->gross_total) - Money::toCents($run->net_total));
            $expense = $this->expenses->create([
                'expense_category_id' => $data['expense_category_id'],
                'expense_date' => now()->toDateString(),
                'payee' => 'Employees',
                'description' => mb_substr("Payroll {$run->number} ({$run->periodLabel()}): net {$run->net_total}, withheld {$withheld}", 0, 255),
                'amount' => $run->gross_total,
                'method' => PaymentMethod::from($data['method'])->value,
                'reference' => $data['reference'],
                'from_register' => false,
            ], $user);

            $run->update(['status' => PayrollStatus::Paid, 'paid_at' => now(), 'expense_id' => $expense->id]);
        });
    }

    public function delete(PayrollRun $run): void
    {
        $this->ensureStatus($run, PayrollStatus::Draft);
        $run->delete();
    }

    /**
     * One payslip per employee who earned basic pay in the run's year (separated employees included).
     */
    private function generateThirteenthMonth(PayrollRun $run): void
    {
        DB::transaction(function () use ($run): void {
            $basis = $this->thirteenthMonth->basis($run)->filter(fn (array $basis): bool => (int) round($basis['basic'] / 12) > $basis['paid_before']);
            $employees = Employee::query()->whereKey($basis->keys())->get();

            $run->payslips()->whereNotIn('employee_id', $employees->pluck('id'))->delete();
            $existing = $run->payslips()->with('adjustments')->get()->keyBy('employee_id');

            foreach ($employees as $employee) {
                $payslip = $existing->get($employee->id);
                $adjustments = $payslip !== null ? $payslip->adjustments : collect();
                $this->savePayslip($run, $employee, $this->thirteenthMonth->compute($employee, $basis->get($employee->id), $adjustments), $payslip);
            }

            $this->updateTotals($run);
        });
    }

    private function recalculate(Payslip $payslip): void
    {
        $run = $payslip->payrollRun;
        $employee = $payslip->employee()->with('agent')->firstOrFail();
        $adjustments = $payslip->adjustments()->get();

        $attributes = match (true) {
            $run->isThirteenthMonth() => $this->thirteenthMonth->compute($employee, $this->thirteenthMonth->basis($run)->get($employee->id, ['basic' => 0, 'taxable' => 0, 'paid_before' => 0, 'withheld' => 0]), $adjustments),
            $run->isFinalPay() => $this->finalPayAttributes($run, $employee, $adjustments),
            default => $this->compute($run, $employee, $this->context($run, [$employee->id]), $adjustments),
        };

        $this->savePayslip($run, $employee, $attributes, $payslip);
        $payslip->refresh();
        $this->updateTotals($run);
    }

    /**
     * Final pay payslip attributes. The last period's salary is left out when a finalized or paid regular payroll
     * already paid the employee for the separation date.
     *
     * @param  Collection<int, PayslipAdjustment>  $adjustments
     * @return array<string, mixed>
     */
    private function finalPayAttributes(PayrollRun $run, Employee $employee, Collection $adjustments): array
    {
        $separatedOn = CarbonImmutable::parse($employee->separated_on ?? $run->period_end)->toDateString();

        $alreadyPaid = Payslip::query()
            ->where('employee_id', $employee->id)
            ->whereHas('payrollRun', fn ($query) => $query
                ->where('kind', PayrollKind::Regular)
                ->whereIn('status', [PayrollStatus::Finalized, PayrollStatus::Paid])
                ->whereDate('period_start', '<=', $separatedOn)
                ->whereDate('period_end', '>=', $separatedOn))
            ->exists();

        $salary = $alreadyPaid ? null : $this->compute($run, $employee, $this->context($run, [$employee->id]), $adjustments);

        return $this->finalPay->compute($run, $employee, $salary, $adjustments);
    }

    /**
     * Employees whose salary for part of this regular run's period is paid by their final pay instead.
     *
     * @return list<int>
     */
    private function paidByFinalPay(PayrollRun $run): array
    {
        return PayrollRun::query()
            ->where('kind', PayrollKind::FinalPay)
            ->whereDate('period_start', '<=', $run->period_end->toDateString())
            ->whereDate('period_end', '>=', $run->period_start->toDateString())
            ->whereHas('payslips', fn ($query) => $query->where('basic_pay', '>', 0))
            ->pluck('employee_id')
            ->all();
    }

    /**
     * Save a computed payslip and plan its loan deductions: each active loan that has started by the end of the
     * period takes its per-period deduction, capped at its balance and at what is left of the net pay.
     * 13th month runs deduct no loans; a final pay deducts every remaining balance.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function savePayslip(PayrollRun $run, Employee $employee, array $attributes, ?Payslip $payslip): Payslip
    {
        $payslip ??= Payslip::query()->firstOrNew(['payroll_run_id' => $run->id, 'employee_id' => $employee->id]);

        $remaining = Money::toCents($attributes['net_pay']);
        $planned = [];

        $loans = $run->isThirteenthMonth() ? collect() : EmployeeLoan::query()
            ->where('employee_id', $employee->id)
            ->where('status', LoanStatus::Active)
            ->when(! $run->isFinalPay(), fn ($query) => $query->whereDate('starts_on', '<=', $run->period_end->toDateString()))
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        foreach ($loans as $loan) {
            $perPeriod = $run->isFinalPay() ? PHP_INT_MAX : Money::toCents($loan->deduction_per_period);
            $amount = min($perPeriod, $loan->balanceCents($payslip->id), max(0, $remaining));

            if ($amount > 0) {
                $planned[$loan->id] = $amount;
                $remaining -= $amount;
            }
        }

        $payslip->fill([
            ...$attributes,
            'loan_deductions' => Money::fromCents(array_sum($planned)),
            'net_pay' => Money::fromCents($remaining),
        ])->save();

        $payslip->loanPayments()->delete();

        foreach ($planned as $loanId => $amount) {
            $payslip->loanPayments()->create([
                'employee_loan_id' => $loanId,
                'amount' => Money::fromCents($amount),
                'paid_on' => $run->pay_date->toDateString(),
                'notes' => "Payroll {$run->number}",
            ]);
        }

        return $payslip;
    }

    private function updateTotals(PayrollRun $run): void
    {
        $payslips = $run->payslips()->get(['gross_pay', 'net_pay']);
        $gross = $payslips->sum(fn (Payslip $payslip): int => Money::toCents($payslip->gross_pay));
        $net = $payslips->sum(fn (Payslip $payslip): int => Money::toCents($payslip->net_pay));

        $run->update([
            'gross_total' => Money::fromCents($gross),
            'deductions_total' => Money::fromCents($gross - $net),
            'net_total' => Money::fromCents($net),
        ]);
    }

    /**
     * Attendance, approved leaves and holidays in the run's period for the given employees.
     *
     * @param  list<int>  $employeeIds
     * @return array{attendance: Collection<int, Collection<string, AttendanceRecord>>, leaves: Collection<int, Collection<int, LeaveRequest>>, holidays: Collection<string, HolidayType>}
     */
    private function context(PayrollRun $run, array $employeeIds): array
    {
        [$start, $end] = [$run->period_start->toDateString(), $run->period_end->toDateString()];

        return [
            'attendance' => AttendanceRecord::query()
                ->whereIn('employee_id', $employeeIds)
                ->whereDate('work_date', '>=', $start)
                ->whereDate('work_date', '<=', $end)
                ->get()
                ->groupBy('employee_id')
                ->map(fn (Collection $records): Collection => $records->keyBy(fn (AttendanceRecord $record): string => $record->work_date->toDateString())),
            'leaves' => LeaveRequest::query()
                ->whereIn('employee_id', $employeeIds)
                ->where('status', LeaveStatus::Approved)
                ->where('type', '!=', LeaveType::Unpaid)
                ->whereDate('starts_on', '<=', $end)
                ->whereDate('ends_on', '>=', $start)
                ->get()
                ->groupBy('employee_id'),
            'holidays' => Holiday::query()
                ->whereDate('date', '>=', $start)
                ->whereDate('date', '<=', $end)
                ->get()
                ->mapWithKeys(fn (Holiday $holiday): array => [$holiday->date->toDateString() => $holiday->type]),
        ];
    }

    /**
     * @param  array{attendance: Collection<int, Collection<string, AttendanceRecord>>, leaves: Collection<int, Collection<int, LeaveRequest>>, holidays: Collection<string, HolidayType>}  $context
     * @param  Collection<int, PayslipAdjustment>  $adjustments
     * @return array<string, mixed>
     */
    private function compute(PayrollRun $run, Employee $employee, array $context, Collection $adjustments): array
    {
        /** @var array{days_per_month: int, hours_per_day: int, overtime_multiplier: float, rest_day_multiplier: float, regular_holiday_multiplier: float, special_holiday_multiplier: float} $config */
        $config = config('pulsar.payroll');
        $frequency = $run->frequency;
        $isMonthly = $employee->pay_basis === PayBasis::Monthly;

        $rateCents = Money::toCents($employee->rate);
        $monthlyCents = $isMonthly ? $rateCents : $rateCents * $config['days_per_month'];
        $daily = $isMonthly ? $rateCents / $config['days_per_month'] : (float) $rateCents;
        $perMinute = $daily / ($config['hours_per_day'] * 60);

        /** @var Collection<string, AttendanceRecord> $attendance */
        $attendance = $context['attendance']->get($employee->id, collect());
        /** @var Collection<int, LeaveRequest> $leaves */
        $leaves = $context['leaves']->get($employee->id, collect());

        $days = ['worked' => 0, 'paid_leave' => 0, 'absent' => 0, 'holiday' => 0, 'rest_worked' => 0];
        $minutes = ['late' => 0, 'undertime' => 0, 'overtime' => 0];
        $holidayPremium = 0.0;

        foreach (CarbonPeriod::create($run->period_start, $run->period_end) as $date) {
            $key = $date->toDateString();

            if (! $employee->isEmployedOn($date)) {
                $days['absent'] += $isMonthly ? 1 : 0;

                continue;
            }

            $record = $attendance->get($key);
            $present = $record?->time_in !== null;

            if ($present) {
                $minutes['late'] += $record->minutes_late;
                $minutes['undertime'] += $record->minutes_undertime;
                $minutes['overtime'] += $record->overtime_minutes;
            }

            $holiday = $context['holidays']->get($key);

            if ($employee->isRestDay($date)) {
                $days['rest_worked'] += $present ? 1 : 0;
            } elseif ($holiday !== null) {
                $multiplier = $holiday === HolidayType::Regular ? $config['regular_holiday_multiplier'] : $config['special_holiday_multiplier'];

                if ($present) {
                    $days['worked']++;
                    $holidayPremium += $daily * ($multiplier - 1);
                } elseif ($holiday === HolidayType::Regular && ! $isMonthly) {
                    $days['holiday']++;
                }
            } elseif ($present) {
                $days['worked']++;
            } elseif ($leaves->contains(fn (LeaveRequest $leave): bool => $date->between($leave->starts_on, $leave->ends_on))) {
                $days['paid_leave']++;
            } else {
                $days['absent']++;
            }
        }

        $basic = $isMonthly
            ? (int) round($monthlyCents * $frequency->shareOfMonth())
            : (int) round($daily * ($days['worked'] + $days['paid_leave']));
        $holidayPay = (int) round($holidayPremium + ($isMonthly ? 0 : $daily * $days['holiday']));
        $restDayPay = (int) round($daily * $config['rest_day_multiplier'] * $days['rest_worked']);
        $overtimePay = (int) round($perMinute * $config['overtime_multiplier'] * $minutes['overtime']);
        $absence = $isMonthly ? min($basic, (int) round($daily * $days['absent'])) : 0;
        $tardiness = (int) round($perMinute * ($minutes['late'] + $minutes['undertime']));
        $commission = $this->commission($employee, $run);

        $earnings = $adjustments->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Earning);
        $otherEarnings = $earnings->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $nonTaxable = $earnings->reject(fn (PayslipAdjustment $adjustment): bool => $adjustment->is_taxable)->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $otherDeductions = $adjustments->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Deduction)
            ->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));

        $gross = max(0, $basic + $overtimePay + $holidayPay + $restDayPay + $commission + $otherEarnings - $absence - $tardiness);

        [$sss, $philhealth, $pagibig, $tax] = [0, 0, 0, 0];
        [$sssEmployer, $sssEc, $pagibigEmployer] = [0, 0, 0];

        if ($employee->has_government_deductions) {
            $share = $frequency->shareOfMonth();
            $sss = (int) round($this->contributions->sss($monthlyCents) * $share);
            $philhealth = (int) round($this->contributions->philhealth($monthlyCents) * $share);
            $pagibig = (int) round($this->contributions->pagibig($monthlyCents) * $share);
            $sssEmployer = (int) round($this->contributions->sssEmployer($monthlyCents) * $share);
            $sssEc = (int) round($this->contributions->sssEc($monthlyCents) * $share);
            $pagibigEmployer = (int) round($this->contributions->pagibigEmployer($monthlyCents) * $share);
            $taxable = max(0, $gross - $nonTaxable - $sss - $philhealth - $pagibig);
            $tax = $this->contributions->withholdingTax($taxable, $frequency->periodsPerYear());
        }

        return [
            'pay_basis' => $employee->pay_basis,
            'rate' => $employee->rate,
            'daily_rate' => Money::fromCents((int) round($daily)),
            'days_worked' => $days['worked'],
            'paid_leave_days' => $days['paid_leave'],
            'absent_days' => $days['absent'],
            'holiday_days' => $days['holiday'],
            'rest_days_worked' => $days['rest_worked'],
            'late_minutes' => $minutes['late'],
            'undertime_minutes' => $minutes['undertime'],
            'overtime_minutes' => $minutes['overtime'],
            'basic_pay' => Money::fromCents($basic),
            'overtime_pay' => Money::fromCents($overtimePay),
            'holiday_pay' => Money::fromCents($holidayPay),
            'rest_day_pay' => Money::fromCents($restDayPay),
            'commission' => Money::fromCents($commission),
            'other_earnings' => Money::fromCents($otherEarnings),
            'thirteenth_month_pay' => Money::fromCents(0),
            'leave_conversion_days' => 0,
            'leave_conversion_pay' => Money::fromCents(0),
            'absence_deduction' => Money::fromCents($absence),
            'tardiness_deduction' => Money::fromCents($tardiness),
            'gross_pay' => Money::fromCents($gross),
            'sss' => Money::fromCents($sss),
            'philhealth' => Money::fromCents($philhealth),
            'pagibig' => Money::fromCents($pagibig),
            'withholding_tax' => Money::fromCents($tax),
            'other_deductions' => Money::fromCents($otherDeductions),
            'net_pay' => Money::fromCents($gross - $sss - $philhealth - $pagibig - $tax - $otherDeductions),
            'sss_employer' => Money::fromCents($sssEmployer),
            'sss_ec' => Money::fromCents($sssEc),
            'philhealth_employer' => Money::fromCents($philhealth),
            'pagibig_employer' => Money::fromCents($pagibigEmployer),
        ];
    }

    /**
     * Commission on the field collections the employee's agent profile recorded during the period.
     */
    private function commission(Employee $employee, PayrollRun $run): int
    {
        $agent = $employee->agent;

        if ($agent === null || (float) $agent->commission_rate <= 0) {
            return 0;
        }

        $collections = $this->agents->collectionsBetween(
            $agent,
            CarbonImmutable::parse($run->period_start)->startOfDay(),
            CarbonImmutable::parse($run->period_end)->endOfDay(),
        );

        return $this->agents->commissionOn($agent, $collections);
    }

    private function ensureStatus(PayrollRun $run, PayrollStatus $status): void
    {
        if ($run->status !== $status) {
            throw ValidationException::withMessages(['run' => "Payroll {$run->number} is {$run->status->label()}; this needs it to be {$status->label()}."]);
        }
    }
}
