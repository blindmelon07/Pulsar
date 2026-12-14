<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestController extends Controller
{
    public function __construct(private LeaveService $leaves) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(LeaveStatus::class)],
            'employee' => ['nullable', 'integer'],
        ]);
        $filters = ['status' => $validated['status'] ?? null, 'employee' => isset($validated['employee']) ? (int) $validated['employee'] : null];

        $employees = Employee::query()->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get();
        $balances = $this->leaves->balancesFor($employees, now()->year);

        return Inertia::render('leaves/index', [
            'leaves' => LeaveRequest::query()
                ->with(['employee:id,code,first_name,last_name', 'user:id,name', 'reviewer:id,name'])
                ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['employee'], fn ($query, int $employee) => $query->where('employee_id', $employee))
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [LeaveStatus::Pending->value])
                ->latest('starts_on')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (LeaveRequest $leave): array => [
                    'id' => $leave->id,
                    'employee' => "{$leave->employee->code} {$leave->employee->fullName()}",
                    'type' => $leave->type->value,
                    'type_label' => $leave->type->label(),
                    'starts_on' => $leave->starts_on->toDateString(),
                    'ends_on' => $leave->ends_on->toDateString(),
                    'days' => $leave->days,
                    'reason' => $leave->reason,
                    'status' => $leave->status->value,
                    'status_label' => $leave->status->label(),
                    'filed_by' => $leave->user->name,
                    'reviewed_by' => $leave->reviewer?->name,
                ]),
            'employees' => $employees->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => "{$employee->code} {$employee->fullName()}",
                'vacation_remaining' => $balances[$employee->id]['vacation']['remaining'],
                'sick_remaining' => $balances[$employee->id]['sick']['remaining'],
            ]),
            'types' => LeaveType::options(),
            'statuses' => LeaveStatus::options(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'type' => ['required', Rule::enum(LeaveType::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $leave = $this->leaves->file([
            'employee_id' => (int) $validated['employee_id'],
            'type' => $validated['type'],
            'starts_on' => $validated['starts_on'],
            'ends_on' => $validated['ends_on'],
            'reason' => $validated['reason'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Leave filed for {$leave->days} day(s)."]);

        return back();
    }

    public function approve(Request $request, LeaveRequest $leave): RedirectResponse
    {
        return $this->review($request, $leave, 'approve', 'Leave approved.');
    }

    public function reject(Request $request, LeaveRequest $leave): RedirectResponse
    {
        return $this->review($request, $leave, 'reject', 'Leave rejected.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        return $this->review($request, $leave, 'cancel', 'Leave cancelled.');
    }

    private function review(Request $request, LeaveRequest $leave, string $action, string $message): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        match ($action) {
            'approve' => $this->leaves->approve($leave, $user),
            'reject' => $this->leaves->reject($leave, $user),
            'cancel' => $this->leaves->cancel($leave, $user),
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
