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

    /*
    |--------------------------------------------------------------------------
    | Company (employer) details
    |--------------------------------------------------------------------------
    |
    | Printed on BIR Form 2316 and certificates of employment. The signatory signs
    | certificates of employment and is the authorized agent on BIR Form 2316.
    |
    */

    'company' => [
        'name' => env('COMPANY_NAME', env('APP_NAME', 'Pulsar')),
        'tin' => env('COMPANY_TIN'),
        'rdo' => env('COMPANY_RDO'),
        'address' => env('COMPANY_ADDRESS'),
        'zip' => env('COMPANY_ZIP'),
        'phone' => env('COMPANY_PHONE'),
        'email' => env('COMPANY_EMAIL'),
        'signatory_name' => env('COMPANY_SIGNATORY_NAME'),
        'signatory_title' => env('COMPANY_SIGNATORY_TITLE', 'HR Manager'),
    ],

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
        'payroll_run' => ['prefix' => 'PR-', 'padding' => 6],
        'dining_order' => ['prefix' => 'ORD-', 'padding' => 6],
        'employee_loan' => ['prefix' => 'LN-', 'padding' => 6],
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

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Entries older than this many days are deleted by the scheduled
    | `model:prune` command.
    |
    */

    'audit' => [
        'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 730),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fleet maintenance
    |--------------------------------------------------------------------------
    |
    | A maintenance item or vehicle document shows as "due soon" this many
    | kilometres or days before it falls due.
    |
    */

    'fleet' => [
        'due_soon_km' => 500,
        'due_soon_days' => 14,
    ],

    /*
    |--------------------------------------------------------------------------
    | Attendance and payroll
    |--------------------------------------------------------------------------
    |
    | days_per_month converts a monthly salary to a daily rate (and a daily rate
    | to a monthly equivalent for contributions). Multipliers apply to the daily
    | or hourly rate. Holiday and overtime premiums follow the Labor Code basics.
    |
    | Contribution and tax tables change by government circular: review the SSS,
    | PhilHealth, Pag-IBIG and BIR values below whenever a new schedule takes
    | effect. Contributions are computed on the monthly equivalent of the rate
    | and split evenly across the pay periods of the month. Withholding tax is
    | computed by annualizing the period's taxable pay against the TRAIN table.
    |
    */

    'payroll' => [
        'days_per_month' => 26,
        'hours_per_day' => 8,
        'break_minutes' => 60,
        'grace_minutes' => 0,
        'overtime_multiplier' => 1.25,
        'rest_day_multiplier' => 1.30,
        'regular_holiday_multiplier' => 2.00,
        'special_holiday_multiplier' => 1.30,

        'sss' => [
            'employee_rate' => 5.0,
            'employer_rate' => 10.0,
            // Employees' Compensation, paid by the employer: low amount below the credit threshold, high amount from it.
            'ec_low' => 10,
            'ec_high' => 30,
            'ec_threshold' => 15000,
            'min_salary_credit' => 5000,
            'max_salary_credit' => 35000,
            'salary_credit_step' => 500,
        ],

        'philhealth' => [
            'rate' => 5.0,
            'employee_share' => 0.5,
            'floor' => 10000,
            'ceiling' => 100000,
        ],

        'pagibig' => [
            'employee_rate' => 2.0,
            'employer_rate' => 2.0,
            'low_income_rate' => 1.0,
            'low_income_threshold' => 1500,
            'max_fund_salary' => 10000,
        ],

        // Annual taxable income brackets: [over, tax on the "over" amount, rate on the excess in percent].
        'tax_brackets' => [
            [0, 0, 0],
            [250000, 0, 15],
            [400000, 22500, 20],
            [800000, 102500, 25],
            [2000000, 402500, 30],
            [8000000, 2202500, 35],
        ],

        // 13th month pay and other benefits are tax-free up to this amount a year (pesos); only the excess is taxed.
        'thirteenth_month_tax_exempt' => 90000,

        // Final pay: which unused leave credits are paid out in cash, whether this year's credits are prorated to
        // the part of the year worked, and how many converted vacation days are tax-free (de minimis).
        'final_pay' => [
            'convert_leave' => ['vacation' => true, 'sick' => false],
            'prorate_leave_credits' => true,
            'tax_free_vacation_days' => 10,
        ],
    ],

    /*
    | Government remittance due dates, as the day of the month after the covered month ('last' = last day).
    | They depend on the employer's registration, so check them against your own SSS, PhilHealth, Pag-IBIG
    | and BIR schedules. The dashboard warns this many days before a due date.
    */
    'remittances' => [
        'due_days' => [
            'sss' => 'last',
            'philhealth' => 'last',
            'pagibig' => 15,
            'bir' => 10,
        ],
        'warn_days' => 7,
    ],

    /*
    | Subscriptions. Prices are pesos per month; a 12-month period is charged as `yearly_months_charged` months.
    | New businesses get `trial_days` of the top plan. After the paid or trial period ends the business keeps
    | full use for `grace_days`, then turns read-only until it pays (the billing page always works).
    */
    /*
    | How each business gets its own database:
    |  - automatic: created and dropped by the app (needs a database user allowed to CREATE/DROP DATABASE, e.g. a VPS).
    |  - manual: for shared hosting (e.g. Hostinger hPanel), where only the control panel can create databases. A
    |    confirmed sign-up waits in the super-admin panel; the super admin creates an empty database there, then
    |    approves the request with its name, user and password. Deleting a business never drops its database.
    */
    'tenant_databases' => env('TENANT_DATABASES', 'automatic'),

    /*
    | Sign-ups are confirmed by email before a business and its database are created.
    */
    'sign_up' => [
        'link_hours' => 24,
    ],

    'billing' => [
        'prices' => [
            'basic' => env('PLAN_PRICE_BASIC', 999),
            'business' => env('PLAN_PRICE_BUSINESS', 1999),
            'enterprise' => env('PLAN_PRICE_ENTERPRISE', 3999),
        ],
        'yearly_months_charged' => 10,
        // Most active user accounts per plan (null = no limit).
        'user_limits' => [
            'basic' => 3,
            'business' => 15,
            'enterprise' => null,
        ],
        'trial_days' => 14,
        'grace_days' => 7,
        'warn_days' => 7,
    ],

    /*
    | Nightly backups of every business: its database dump plus its uploaded files, zipped, on `disk` (set
    | BACKUP_DISK to an S3 disk to keep copies off the server). Scheduled and manual backups are kept for
    | `keep_days`; the final backup taken when a business is deleted is kept for `keep_final_days`.
    */
    'backups' => [
        'disk' => env('BACKUP_DISK', 'backups'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        'keep_final_days' => (int) env('BACKUP_KEEP_FINAL_DAYS', 90),
        'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
    ],

];
