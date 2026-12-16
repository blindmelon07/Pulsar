<?php

namespace App\Enums;

/**
 * Application permissions. Names are stored in spatie's permissions table and checked through the Gate.
 */
enum Permission: string
{
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case ProductsView = 'products.view';
    case ProductsManage = 'products.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case SuppliersView = 'suppliers.view';
    case SuppliersManage = 'suppliers.manage';
    case WarehousesManage = 'warehouses.manage';
    case StockView = 'stock.view';
    case StockAdjust = 'stock.adjust';
    case PosUse = 'pos.use';
    case RegistersManage = 'registers.manage';
    case OrdersTake = 'orders.take';
    case KitchenUse = 'kitchen.use';
    case SalesView = 'sales.view';
    case SalesPayments = 'sales.payments';
    case SalesReturn = 'sales.return';
    case SalesVoidApprove = 'sales.void.approve';
    case SalesDateApprove = 'sales.date.approve';
    case SalesDiscountOverride = 'sales.discount.override';
    case QuotationsManage = 'quotations.manage';
    case QuotationsApprove = 'quotations.approve';
    case PurchasesView = 'purchases.view';
    case PurchasesManage = 'purchases.manage';
    case PurchasesReceive = 'purchases.receive';
    case PurchasesPay = 'purchases.pay';
    case ExpensesManage = 'expenses.manage';
    case StatementsView = 'statements.view';
    case FleetManage = 'fleet.manage';
    case TripsManage = 'trips.manage';
    case DeliveriesManage = 'deliveries.manage';
    case TransfersManage = 'transfers.manage';
    case CountsManage = 'counts.manage';
    case CountsApprove = 'counts.approve';
    case FieldUse = 'field.use';
    case RemittancesManage = 'remittances.manage';
    case ReportsView = 'reports.view';
    case HrManage = 'hr.manage';
    case AttendanceClock = 'attendance.clock';
    case PayrollManage = 'payroll.manage';
    case AuditView = 'audit.view';
    case SettingsManage = 'settings.manage';
    case BillingManage = 'billing.manage';

    public function label(): string
    {
        return match ($this) {
            self::UsersManage => 'Manage users',
            self::RolesManage => 'Manage roles and permissions',
            self::ProductsView => 'View products',
            self::ProductsManage => 'Manage products, categories and units',
            self::CustomersView => 'View customers',
            self::CustomersManage => 'Manage customers',
            self::SuppliersView => 'View suppliers',
            self::SuppliersManage => 'Manage suppliers',
            self::WarehousesManage => 'Manage warehouses',
            self::StockView => 'View stock and movements',
            self::StockAdjust => 'Adjust stock',
            self::PosUse => 'Use the POS, open and close own register session, request voids',
            self::RegistersManage => 'Manage registers and review all sessions',
            self::OrdersTake => 'Restaurant: take table, tab and takeout orders',
            self::KitchenUse => 'Restaurant: use the kitchen and bar screens',
            self::SalesView => 'View sales',
            self::SalesPayments => 'Record payments on sales',
            self::SalesReturn => 'Process returns and refunds',
            self::SalesVoidApprove => 'Approve void requests',
            self::SalesDateApprove => 'Approve sale date changes',
            self::SalesDiscountOverride => 'Approve discounts above the cashier limit',
            self::QuotationsManage => 'Create and edit quotations',
            self::QuotationsApprove => 'Approve quotations',
            self::PurchasesView => 'View purchase orders',
            self::PurchasesManage => 'Create, place and cancel purchase orders',
            self::PurchasesReceive => 'Receive goods against purchase orders',
            self::PurchasesPay => 'Record supplier payments',
            self::ExpensesManage => 'Record and manage expenses',
            self::StatementsView => 'View customer and supplier statements',
            self::FleetManage => 'Manage vehicles and their maintenance and fuel logs, agents, territories, routes and targets',
            self::TripsManage => 'Plan and run delivery trips, print pick lists',
            self::DeliveriesManage => 'Create and track deliveries',
            self::TransfersManage => 'Transfer stock between warehouses',
            self::CountsManage => 'Run cycle counts',
            self::CountsApprove => 'Approve cycle count variances',
            self::FieldUse => 'Use the field app (deliver, collect, van sales)',
            self::RemittancesManage => 'Receive agent remittances and manage cheques',
            self::ReportsView => 'View reports, the financial dashboard and the report builder',
            self::HrManage => 'Manage employees, attendance, leaves and holidays',
            self::AttendanceClock => 'Clock in and out on the time clock',
            self::PayrollManage => 'Run, finalize and pay payroll; view payslips',
            self::AuditView => 'View the audit log of changes and sign-ins',
            self::SettingsManage => 'Edit company details and settings',
            self::BillingManage => 'View and pay for the subscription',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PosUse, self::RegistersManage => 'POS',
            self::OrdersTake, self::KitchenUse => 'Restaurant',
            self::SalesView, self::SalesPayments, self::SalesReturn, self::SalesVoidApprove, self::SalesDateApprove, self::SalesDiscountOverride => 'Sales',
            self::FleetManage, self::TripsManage, self::DeliveriesManage, self::FieldUse, self::RemittancesManage => 'Distribution',
            self::TransfersManage, self::CountsManage, self::CountsApprove => 'Stock',
            self::HrManage, self::AttendanceClock, self::PayrollManage => 'HR and payroll',
            self::AuditView, self::SettingsManage, self::BillingManage => 'Administration',
            default => ucfirst(explode('.', $this->value)[0]),
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
