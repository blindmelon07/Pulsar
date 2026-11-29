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
    case SalesView = 'sales.view';
    case SalesPayments = 'sales.payments';
    case SalesReturn = 'sales.return';
    case SalesVoidApprove = 'sales.void.approve';
    case SalesDiscountOverride = 'sales.discount.override';
    case QuotationsManage = 'quotations.manage';
    case QuotationsApprove = 'quotations.approve';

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
            self::SalesView => 'View sales',
            self::SalesPayments => 'Record payments on sales',
            self::SalesReturn => 'Process returns and refunds',
            self::SalesVoidApprove => 'Approve void requests',
            self::SalesDiscountOverride => 'Approve discounts above the cashier limit',
            self::QuotationsManage => 'Create and edit quotations',
            self::QuotationsApprove => 'Approve quotations',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::PosUse, self::RegistersManage => 'POS',
            self::SalesView, self::SalesPayments, self::SalesReturn, self::SalesVoidApprove, self::SalesDiscountOverride => 'Sales',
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
