<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Point of sale
    |--------------------------------------------------------------------------
    |
    | max_discount_percent: the largest total discount (line + order discounts,
    | as a percent of the subtotal) a cashier may give without a manager's
    | override approval.
    |
    */

    'pos' => [
        'max_discount_percent' => (float) env('POS_MAX_DISCOUNT_PERCENT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Document numbers
    |--------------------------------------------------------------------------
    |
    | Prefix and zero-padding for each numbered document type.
    |
    */

    'documents' => [
        'sale' => ['prefix' => 'SI-', 'padding' => 6],
        'sale_return' => ['prefix' => 'RT-', 'padding' => 6],
        'quotation' => ['prefix' => 'QT-', 'padding' => 6],
        'purchase_order' => ['prefix' => 'PO-', 'padding' => 6],
        'goods_receipt' => ['prefix' => 'GR-', 'padding' => 6],
        'supplier_payment' => ['prefix' => 'SP-', 'padding' => 6],
        'expense' => ['prefix' => 'EX-', 'padding' => 6],
        'trip' => ['prefix' => 'TP-', 'padding' => 6],
        'delivery' => ['prefix' => 'DR-', 'padding' => 6],
        'stock_transfer' => ['prefix' => 'TR-', 'padding' => 6],
        'stock_count' => ['prefix' => 'SC-', 'padding' => 6],
        'remittance' => ['prefix' => 'RM-', 'padding' => 6],
    ],

    /*
    |--------------------------------------------------------------------------
    | Expense report groups
    |--------------------------------------------------------------------------
    |
    | Every expense category belongs to one group; the profit and loss report
    | totals expenses by group.
    |
    */

    'expense_report_groups' => [
        'Operating',
        'Administrative',
        'Selling and delivery',
        'Utilities',
        'Salaries and benefits',
        'Taxes and licenses',
        'Miscellaneous',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cash denominations
    |--------------------------------------------------------------------------
    |
    | Bills and coins shown in the register closing count, largest first.
    |
    */

    'denominations' => [1000, 500, 200, 100, 50, 20, 10, 5, 1, 0.25],

];
