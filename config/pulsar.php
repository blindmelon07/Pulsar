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
