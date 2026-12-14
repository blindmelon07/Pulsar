<?php

namespace App\Http\Controllers;

use App\Enums\EmploymentType;
use App\Enums\PayBasis;
use App\Enums\PayrollFrequency;
use App\Enums\PayrollKind;
use App\Http\Requests\EmployeeRequest;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CodeGenerator;
use App\Services\CompanySettings;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request, LeaveService $leaves): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);
        $filters = ['search' => $validated['search'] ?? '', 'status' => $validated['status'] ?? 'active'];

        $employees = Employee::query()
            ->with(['user:id,name,email', 'agent:id,user_id,code'])
            ->when($filters['search'], fn ($query, string $search) => $query->where(
                fn ($query) => $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%"),
            ))
            ->when($filters['status'] !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        $balances = $leaves->balancesFor(collect($employees->items()), now()->year);
        $finalPays = PayrollRun::query()->where('kind', PayrollKind::FinalPay)->whereIn('employee_id', $employees->pluck('id'))->get(['id', 'number', 'employee_id', 'status'])->keyBy('employee_id');

        return Inertia::render('employees/index', [
            'employees' => $employees->through(fn (Employee $employee): array => [
                'id' => $employee->id,
                'code' => $employee->code,
                'name' => $employee->fullName(),
                'position' => $employee->position,
                'department' => $employee->department,
                'employment_type' => $employee->employment_type->label(),
                'pay_basis' => $employee->pay_basis->value,
                'rate' => $employee->rate,
                'hired_on' => $employee->hired_on->toDateString(),
                'user' => $employee->user?->name,
                'agent_code' => $employee->agent?->code,
                'is_active' => $employee->is_active,
                'separated_on' => $employee->separated_on?->toDateString(),
                'final_pay' => $finalPays->has($employee->id) ? [
                    'id' => $finalPays[$employee->id]->id,
                    'number' => $finalPays[$employee->id]->number,
                    'status_label' => $finalPays[$employee->id]->status->label(),
                ] : null,
                'leave' => $balances[$employee->id],
            ]),
            'filters' => $filters,
            'frequencies' => PayrollFrequency::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('employees/form', ['employee' => null, ...$this->formOptions(null)]);
    }

    public function store(EmployeeRequest $request, CodeGenerator $codes): RedirectResponse
    {
        $data = $request->employeeData();
        $data['code'] = ($data['code'] ?? null) ?: $codes->next(Employee::class, 'EMP-');
        $employee = Employee::query()->create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Employee {$employee->code} added."]);

        return to_route('employees.index');
    }

    /**
     * Printable certificate of employment. Issuing one is recorded in the audit log.
     */
    public function certificate(Request $request, Employee $employee, AuditLogger $audit): Response
    {
        $validated = $request->validate([
            'purpose' => ['nullable', 'string', 'max:255'],
            'compensation' => ['boolean'],
        ]);
        $purpose = $validated['purpose'] ?? null;

        $audit->record('certificate_issued', $employee, 'Certificate of employment issued'.($purpose ? " for {$purpose}" : ''));

        return Inertia::render('print/certificate-of-employment', [
            'company' => app(CompanySettings::class)->all(),
            'employee' => [
                'name' => $employee->fullName(),
                'last_name' => $employee->last_name,
                'position' => $employee->position,
                'department' => $employee->department,
                'employment_type' => $employee->employment_type->label(),
                'hired_on' => $employee->hired_on->toDateString(),
                'separated_on' => $employee->separated_on?->toDateString(),
                'pay_basis' => $employee->pay_basis->value,
                'rate' => $employee->rate,
            ],
            'purpose' => $purpose,
            'show_compensation' => $request->boolean('compensation'),
            'issued_on' => now()->toDateString(),
        ]);
    }

    public function edit(Employee $employee): Response
    {
        return Inertia::render('employees/form', [
            'employee' => [
                ...$employee->only([
                    'id', 'user_id', 'code', 'first_name', 'last_name', 'position', 'department', 'rate', 'rest_days',
                    'vacation_leave_days', 'sick_leave_days', 'has_government_deductions', 'tin', 'sss_number',
                    'philhealth_number', 'pagibig_number', 'phone', 'address', 'is_active',
                ]),
                'employment_type' => $employee->employment_type->value,
                'pay_basis' => $employee->pay_basis->value,
                'hired_on' => $employee->hired_on->toDateString(),
                'separated_on' => $employee->separated_on?->toDateString(),
                'shift_start' => substr($employee->shift_start, 0, 5),
                'shift_end' => substr($employee->shift_end, 0, 5),
            ],
            ...$this->formOptions($employee),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $data = $request->employeeData();
        $data['code'] = ($data['code'] ?? null) ?: $employee->code;
        $employee->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Employee updated.']);

        return to_route('employees.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?Employee $employee): array
    {
        return [
            'users' => User::query()
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereDoesntHave('employee')->when($employee?->user_id, fn ($query, int $userId) => $query->orWhere('id', $userId)))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'employmentTypes' => EmploymentType::options(),
            'payBases' => PayBasis::options(),
            'daysPerMonth' => (int) config('pulsar.payroll.days_per_month'),
        ];
    }
}
