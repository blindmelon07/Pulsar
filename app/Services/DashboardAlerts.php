<?php

namespace App\Services;

use App\Enums\ChequeStatus;
use App\Enums\GovernmentAgency;
use App\Enums\LeaveStatus;
use App\Enums\PayrollStatus;
use App\Enums\Permission;
use App\Enums\PurchaseOrderStatus;
use App\Enums\QuotationStatus;
use App\Enums\StockCountStatus;
use App\Enums\TransferStatus;
use App\Enums\VoidRequestStatus;
use App\Models\AttendanceRecord;
use App\Models\Cheque;
use App\Models\DateChangeRequest;
use App\Models\Employee;
use App\Models\GovernmentRemittance;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VoidRequest;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Things that need someone's attention today, limited to what the user is allowed to act on.
 * Only non-empty alerts are returned, most urgent (red) first.
 *
 * @phpstan-type Alert array{key: string, tone: 'red'|'amber'|'blue', title: string, detail: string, count: int, href: string}
 */
class DashboardAlerts
{
    private const TONE_ORDER = ['red' => 0, 'amber' => 1, 'blue' => 2];

    public function __construct(
        private FleetMaintenanceService $fleet,
        private GovernmentRemittanceService $remittances,
    ) {}

    /**
     * @return list<Alert>
     */
    public function for(User $user, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->toDateString();

        $checks = [
            Permission::SalesView->value => fn (): array => $this->overdueReceivables($today, $user),
            Permission::SalesVoidApprove->value => fn (): array => [$this->count(
                'void_requests', 'amber', 'Void requests waiting for approval',
                VoidRequest::query()->where('status', VoidRequestStatus::Pending)->count(), 'void-requests.index',
            )],
            Permission::SalesDateApprove->value => fn (): array => [$this->count(
                'date_change_requests', 'amber', 'Sale date changes waiting for approval',
                DateChangeRequest::query()->where('status', VoidRequestStatus::Pending)->count(), 'date-change-requests.index',
            )],
            Permission::QuotationsApprove->value => fn (): array => [$this->count(
                'quotations', 'blue', 'Draft quotations to review',
                Quotation::query()->where('status', QuotationStatus::Draft)->count(), 'quotations.index',
            )],
            Permission::RegistersManage->value => fn (): array => [$this->count(
                'stale_sessions', 'amber', 'Register sessions still open from a previous day',
                RegisterSession::query()->whereNull('closed_at')->whereDate('opened_at', '<', $today)->count(), 'register-sessions.index',
            )],
            Permission::StockView->value => fn (): array => [$this->count(
                'low_stock', 'amber', 'Products at or below their reorder level',
                $this->lowStockCount(), 'stock.index',
            )],
            Permission::CountsApprove->value => fn (): array => [$this->count(
                'stock_counts', 'amber', 'Cycle counts waiting for variance approval',
                StockCount::query()->where('status', StockCountStatus::Submitted)->count(), 'stock-counts.index',
            )],
            Permission::TransfersManage->value => fn (): array => [$this->count(
                'transfers', 'blue', 'Stock transfers in transit',
                StockTransfer::query()->where('status', TransferStatus::InTransit)->count(), 'stock-transfers.index',
            )],
            Permission::PurchasesView->value => fn (): array => [$this->count(
                'late_purchase_orders', 'amber', 'Purchase orders past their expected delivery date',
                PurchaseOrder::query()->whereIn('status', [PurchaseOrderStatus::Ordered, PurchaseOrderStatus::PartiallyReceived])
                    ->whereDate('expected_date', '<', $today)->count(), 'purchase-orders.index',
            )],
            Permission::PurchasesPay->value => fn (): array => $this->overduePayables($today),
            Permission::RemittancesManage->value => fn (): array => $this->cheques($now),
            Permission::FleetManage->value => fn (): array => $this->fleetAlerts($now),
            Permission::HrManage->value => fn (): array => [
                $this->count('leaves', 'amber', 'Leave requests waiting for approval', LeaveRequest::query()->where('status', LeaveStatus::Pending)->count(), 'leaves.index'),
                $this->count('not_clocked_in', 'blue', 'Employees not clocked in yet today', $this->notClockedIn($now), 'attendance.index'),
            ],
            Permission::PayrollManage->value => fn (): array => [
                $this->count('payroll_unpaid', 'red', 'Finalized payrolls past their pay date and not yet paid',
                    PayrollRun::query()->where('status', PayrollStatus::Finalized)->whereDate('pay_date', '<=', $today)->count(), 'payroll-runs.index'),
                $this->count('payroll_draft', 'amber', 'Draft payrolls due within 3 days',
                    PayrollRun::query()->where('status', PayrollStatus::Draft)->whereDate('pay_date', '<=', $now->addDays(3)->toDateString())->count(), 'payroll-runs.index'),
                ...$this->remittanceAlerts($now),
            ],
        ];

        $alerts = [];

        foreach ($checks as $permission => $check) {
            if ($user->can($permission)) {
                array_push($alerts, ...array_filter($check(), fn (?array $alert): bool => $alert !== null && $alert['count'] > 0));
            }
        }

        usort($alerts, fn (array $a, array $b): int => self::TONE_ORDER[$a['tone']] <=> self::TONE_ORDER[$b['tone']]);

        return array_values($alerts);
    }

    /**
     * @return list<Alert>
     */
    private function overdueReceivables(string $today, User $user): array
    {
        $overdue = Sale::query()->outstanding()->whereDate('due_date', '<', $today)->get(['balance']);
        $total = $overdue->sum(fn (Sale $sale): int => Money::toCents($sale->balance));

        return [$this->count(
            'overdue_receivables', 'red', 'Customer invoices past due',
            $overdue->count(), $user->can(Permission::ReportsView->value) ? 'reports.receivables' : 'sales.index',
            'Total '.$this->peso($total),
        )];
    }

    /**
     * @return list<Alert>
     */
    private function overduePayables(string $today): array
    {
        $overdue = PurchaseOrder::query()->where('balance', '>', 0)->whereNot('status', PurchaseOrderStatus::Cancelled)
            ->whereDate('due_date', '<', $today)->get(['balance']);
        $total = $overdue->sum(fn (PurchaseOrder $order): int => Money::toCents($order->balance));

        return [$this->count('overdue_payables', 'red', 'Supplier bills past due', $overdue->count(), 'purchase-orders.index', 'Total '.$this->peso($total))];
    }

    /**
     * @return list<Alert>
     */
    private function cheques(CarbonImmutable $now): array
    {
        $due = Cheque::query()->where('status', ChequeStatus::Pending)->whereDate('cheque_date', '<=', $now->toDateString())->get(['amount']);
        $bounced = Cheque::query()->where('status', ChequeStatus::Bounced)->where('bounced_at', '>=', $now->subDays(30))->count();

        return [
            $this->count('cheques_due', 'amber', 'Cheques dated today or earlier, ready to deposit', $due->count(), 'cheques.index',
                'Total '.$this->peso($due->sum(fn (Cheque $cheque): int => Money::toCents($cheque->amount)))),
            $this->count('cheques_bounced', 'red', 'Cheques bounced in the last 30 days', $bounced, 'cheques.index'),
        ];
    }

    /**
     * @return list<Alert>
     */
    private function fleetAlerts(CarbonImmutable $now): array
    {
        $statuses = Vehicle::query()->where('is_active', true)->with('maintenanceSchedules')->get()
            ->map(fn (Vehicle $vehicle): array => array_column($this->fleet->alerts($vehicle, $now->startOfDay()), 'status'));

        return [
            $this->count('fleet_overdue', 'red', 'Vehicles with overdue maintenance or expired documents',
                $statuses->filter(fn (array $vehicle): bool => in_array('overdue', $vehicle, true))->count(), 'vehicles.index'),
            $this->count('fleet_due_soon', 'amber', 'Vehicles with maintenance or documents coming due',
                $statuses->filter(fn (array $vehicle): bool => ! in_array('overdue', $vehicle, true) && $vehicle !== [])->count(), 'vehicles.index'),
        ];
    }

    /**
     * Active employees scheduled to work today whose shift has started, with no time in and no approved leave.
     */
    private function notClockedIn(CarbonImmutable $now): int
    {
        $today = $now->toDateString();

        if (Holiday::query()->whereDate('date', $today)->exists()) {
            return 0;
        }

        $clockedIn = AttendanceRecord::query()->whereDate('work_date', $today)->whereNotNull('time_in')->pluck('employee_id')->all();
        $onLeave = LeaveRequest::query()->where('status', LeaveStatus::Approved)
            ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->pluck('employee_id')->all();

        return Employee::query()->where('is_active', true)->employedBetween($today, $today)
            ->whereNotIn('id', [...$clockedIn, ...$onLeave])
            ->get()
            ->filter(fn (Employee $employee): bool => ! $employee->isRestDay($now)
                && $now->gte($now->setTimeFromTimeString($employee->shift_start)))
            ->count();
    }

    private function lowStockCount(): int
    {
        return Product::query()
            ->where('is_active', true)
            ->where('reorder_level', '>', 0)
            ->withSum('stocks as on_hand', 'quantity')
            ->get(['id', 'reorder_level'])
            ->filter(fn (Product $product): bool => (float) $product->getAttribute('on_hand') <= (float) $product->reorder_level)
            ->count();
    }

    /**
     * @param  'red'|'amber'|'blue'  $tone
     * @return Alert
     */
    private function count(string $key, string $tone, string $title, int $count, string $route, string $detail = ''): array
    {
        return ['key' => $key, 'tone' => $tone, 'title' => $title, 'detail' => $detail, 'count' => $count, 'href' => route($route, absolute: false)];
    }

    /**
     * Government remittances for the last three months that have something to remit but are not recorded yet:
     * red once past their due date, amber within the warning window.
     *
     * @return list<Alert|null>
     */
    private function remittanceAlerts(CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $warnUntil = $today->addDays((int) config('pulsar.remittances.warn_days'));
        $found = ['overdue' => [], 'due_soon' => []];

        for ($monthsAgo = 3; $monthsAgo >= 1; $monthsAgo--) {
            $month = $now->startOfMonth()->subMonthsNoOverflow($monthsAgo);
            $totals = $this->remittances->report($month)['agencies'];
            $recorded = GovernmentRemittance::query()->whereDate('month', $month->toDateString())->get()
                ->map(fn (GovernmentRemittance $remittance): string => $remittance->agency->value)
                ->all();

            foreach (GovernmentAgency::cases() as $agency) {
                if ($totals[$agency->value]['total'] === 0 || in_array($agency->value, $recorded, true)) {
                    continue;
                }

                $due = $this->remittances->dueDate($month, $agency);
                $bucket = $due->lt($today) ? 'overdue' : ($due->lte($warnUntil) ? 'due_soon' : null);

                if ($bucket !== null) {
                    $found[$bucket][] = ['month' => $month, 'text' => "{$agency->shortLabel()} {$month->format('M Y')} (due {$due->format('M j')})"];
                }
            }
        }

        $alert = function (string $key, string $tone, string $title, array $items): ?array {
            if ($items === []) {
                return null;
            }

            return [
                'key' => $key,
                'tone' => $tone,
                'title' => $title,
                'detail' => implode(', ', array_column($items, 'text')),
                'count' => count($items),
                'href' => route('government-remittances.index', ['month' => $items[0]['month']->format('Y-m')], absolute: false),
            ];
        };

        return [
            $alert('remittances_overdue', 'red', 'Government remittances past due', $found['overdue']),
            $alert('remittances_due_soon', 'amber', 'Government remittances due soon', $found['due_soon']),
        ];
    }

    private function peso(int $cents): string
    {
        return '₱'.number_format($cents / 100, 2);
    }
}
