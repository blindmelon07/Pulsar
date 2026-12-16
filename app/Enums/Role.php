<?php

namespace App\Enums;

/**
 * Built-in roles seeded on install. Admin bypasses every permission check.
 */
enum Role: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Warehouse = 'warehouse';
    case Agent = 'agent';

    /**
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Manager => array_values(array_filter(
                Permission::cases(),
                fn (Permission $permission): bool => ! in_array($permission, [Permission::UsersManage, Permission::RolesManage, Permission::AuditView, Permission::SettingsManage, Permission::BillingManage], true),
            )),
            self::Cashier => [
                Permission::ProductsView, Permission::CustomersView, Permission::CustomersManage, Permission::StockView,
                Permission::PosUse, Permission::OrdersTake, Permission::KitchenUse, Permission::SalesView, Permission::SalesPayments, Permission::RemittancesManage,
                Permission::AttendanceClock,
            ],
            self::Warehouse => [
                Permission::ProductsView, Permission::SuppliersView, Permission::StockView, Permission::StockAdjust,
                Permission::PurchasesView, Permission::PurchasesReceive,
                Permission::TransfersManage, Permission::CountsManage, Permission::TripsManage, Permission::DeliveriesManage,
                Permission::AttendanceClock,
            ],
            self::Agent => [
                Permission::ProductsView, Permission::CustomersView, Permission::StockView, Permission::SalesView,
                Permission::QuotationsManage, Permission::StatementsView, Permission::FieldUse, Permission::AttendanceClock,
            ],
        };
    }
}
