<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Cash advances and company loans are money the company lent; SSS and Pag-IBIG salary loans are collected
 * through payroll and passed on to the agency with the monthly remittance.
 */
enum LoanType: string
{
    use HasOptions;

    case CashAdvance = 'cash_advance';
    case CompanyLoan = 'company_loan';
    case SssLoan = 'sss_loan';
    case PagibigLoan = 'pagibig_loan';

    public function label(): string
    {
        return match ($this) {
            self::CashAdvance => 'Cash advance',
            self::CompanyLoan => 'Company loan',
            self::SssLoan => 'SSS salary loan',
            self::PagibigLoan => 'Pag-IBIG loan',
        };
    }

    /**
     * Whether the company hands over the money (so it can come out of a register drawer).
     */
    public function isDisbursedByCompany(): bool
    {
        return in_array($this, [self::CashAdvance, self::CompanyLoan], true);
    }
}
