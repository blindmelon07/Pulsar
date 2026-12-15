<?php

namespace App\Enums;

/**
 * Paid add-on areas of the app. Everything not listed here (POS, sales, customers, products, stock, one warehouse,
 * expenses, basic reports, users, roles, settings, billing and the dashboard) is part of every plan.
 */
enum Module: string
{
    case Purchasing = 'purchasing';
    case Warehousing = 'warehousing';
    case AdvancedReports = 'advanced_reports';
    case Distribution = 'distribution';
    case HumanResources = 'human_resources';

    /**
     * Route name prefixes that belong to each module.
     *
     * @var array<string, list<string>>
     */
    private const ROUTES = [
        'purchasing' => ['purchase-orders.', 'suppliers.', 'lookup.purchase-products'],
        'warehousing' => ['stock-transfers.', 'stock-counts.'],
        'advanced_reports' => ['reports.builder', 'reports.supplier-prices'],
        'distribution' => [
            'vehicles.', 'maintenance-schedules.', 'vehicle-services.', 'fuel-logs.', 'territories.', 'areas.', 'agents.',
            'delivery-routes.', 'trips.', 'deliveries.', 'sales.deliveries.', 'remittances.', 'cheques.', 'field.',
            'reports.routes', 'reports.deliveries', 'reports.collections', 'reports.van-stock',
        ],
        'human_resources' => [
            'employees.', 'attendance.', 'leaves.', 'holidays.', 'time-clock.', 'payroll-runs.', 'employee-loans.',
            'government-remittances.', 'tax-certificates.', 'payslips.', 'payslip-adjustments.',
        ],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Purchasing => 'Purchasing and suppliers',
            self::Warehousing => 'Multiple warehouses, transfers and cycle counts',
            self::AdvancedReports => 'Report builder and supplier price reports',
            self::Distribution => 'Distribution: routes, trips, field app, collections and fleet',
            self::HumanResources => 'HR and payroll',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Purchasing => [Permission::SuppliersView, Permission::SuppliersManage, Permission::PurchasesView, Permission::PurchasesManage, Permission::PurchasesReceive, Permission::PurchasesPay],
            self::Warehousing => [Permission::TransfersManage, Permission::CountsManage, Permission::CountsApprove],
            self::AdvancedReports => [],
            self::Distribution => [Permission::FleetManage, Permission::TripsManage, Permission::DeliveriesManage, Permission::FieldUse, Permission::RemittancesManage],
            self::HumanResources => [Permission::HrManage, Permission::AttendanceClock, Permission::PayrollManage],
        };
    }

    public static function forRoute(?string $routeName): ?self
    {
        if ($routeName === null) {
            return null;
        }

        foreach (self::ROUTES as $module => $prefixes) {
            foreach ($prefixes as $prefix) {
                if ($routeName === rtrim($prefix, '.') || str_starts_with($routeName, $prefix)) {
                    return self::from($module);
                }
            }
        }

        return null;
    }

    public static function forPermission(string $permission): ?self
    {
        foreach (self::cases() as $module) {
            foreach ($module->permissions() as $modulePermission) {
                if ($modulePermission->value === $permission) {
                    return $module;
                }
            }
        }

        return null;
    }
}
