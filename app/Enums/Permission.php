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
        };
    }

    public function group(): string
    {
        return ucfirst(explode('.', $this->value)[0]);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
