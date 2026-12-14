<?php

namespace App\Services;

/**
 * Employee shares of the Philippine statutory contributions and the TRAIN withholding tax, all in centavos.
 * Rates and brackets come from config('pulsar.payroll') so a new government schedule is a config change.
 */
class PayrollContributions
{
    /**
     * Monthly SSS employee share: rate × monthly salary credit. The credit is the compensation rounded to the
     * nearest step (₱500), clamped to the minimum and maximum credit.
     */
    public function sss(int $monthlyCompensationCents): int
    {
        return (int) round($this->sssSalaryCredit($monthlyCompensationCents) * (float) config('pulsar.payroll.sss.employee_rate'));
    }

    /**
     * Monthly SSS employer share: employer rate × monthly salary credit.
     */
    public function sssEmployer(int $monthlyCompensationCents): int
    {
        return (int) round($this->sssSalaryCredit($monthlyCompensationCents) * (float) config('pulsar.payroll.sss.employer_rate'));
    }

    /**
     * Monthly Employees' Compensation premium, paid by the employer.
     */
    public function sssEc(int $monthlyCompensationCents): int
    {
        /** @var array{ec_low: int, ec_high: int, ec_threshold: int} $sss */
        $sss = config('pulsar.payroll.sss');

        return ($this->sssSalaryCredit($monthlyCompensationCents) < $sss['ec_threshold'] ? $sss['ec_low'] : $sss['ec_high']) * 100;
    }

    /**
     * Monthly Pag-IBIG employer share on pay up to the maximum fund salary.
     */
    public function pagibigEmployer(int $monthlyCompensationCents): int
    {
        /** @var array{employer_rate: float, max_fund_salary: int} $pagibig */
        $pagibig = config('pulsar.payroll.pagibig');

        return (int) round(min($monthlyCompensationCents, $pagibig['max_fund_salary'] * 100) * $pagibig['employer_rate'] / 100);
    }

    /**
     * The compensation rounded to the nearest credit step, clamped to the minimum and maximum credit, in pesos.
     */
    private function sssSalaryCredit(int $monthlyCompensationCents): int
    {
        /** @var array{min_salary_credit: int, max_salary_credit: int, salary_credit_step: int} $sss */
        $sss = config('pulsar.payroll.sss');
        $step = $sss['salary_credit_step'];
        $credit = (int) floor(($monthlyCompensationCents / 100 + $step / 2) / $step) * $step;

        return max($sss['min_salary_credit'], min($sss['max_salary_credit'], $credit));
    }

    /**
     * Monthly PhilHealth employee share: the premium rate on the basic salary (between the floor and ceiling), halved.
     */
    public function philhealth(int $monthlyBasicCents): int
    {
        /** @var array{rate: float, employee_share: float, floor: int, ceiling: int} $philhealth */
        $philhealth = config('pulsar.payroll.philhealth');
        $base = max($philhealth['floor'] * 100, min($philhealth['ceiling'] * 100, $monthlyBasicCents));

        return (int) round($base * $philhealth['rate'] / 100 * $philhealth['employee_share']);
    }

    /**
     * Monthly Pag-IBIG employee share: 1% at or below the low-income threshold, otherwise 2%, on pay up to the maximum fund salary.
     */
    public function pagibig(int $monthlyCompensationCents): int
    {
        /** @var array{employee_rate: float, low_income_rate: float, low_income_threshold: int, max_fund_salary: int} $pagibig */
        $pagibig = config('pulsar.payroll.pagibig');
        $rate = $monthlyCompensationCents <= $pagibig['low_income_threshold'] * 100 ? $pagibig['low_income_rate'] : $pagibig['employee_rate'];

        return (int) round(min($monthlyCompensationCents, $pagibig['max_fund_salary'] * 100) * $rate / 100);
    }

    /**
     * Annual income tax on annual taxable income, from the graduated table.
     */
    public function annualTax(int $annualTaxableCents): int
    {
        /** @var list<array{0: int, 1: int, 2: float}> $brackets */
        $brackets = config('pulsar.payroll.tax_brackets');
        $tax = 0;

        foreach ($brackets as [$over, $baseTax, $rate]) {
            if ($annualTaxableCents > $over * 100) {
                $tax = (int) round($baseTax * 100 + ($annualTaxableCents - $over * 100) * $rate / 100);
            }
        }

        return $tax;
    }

    /**
     * Withholding tax for one pay period: annualize the period's taxable pay, apply the table, and divide back.
     */
    public function withholdingTax(int $periodTaxableCents, int $periodsPerYear): int
    {
        return (int) round($this->annualTax($periodTaxableCents * $periodsPerYear) / $periodsPerYear);
    }
}
