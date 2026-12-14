<?php

namespace App\Http\Controllers;

use App\Services\AnnualCompensation;
use App\Services\CompanySettings;
use App\Services\Reports\ReportResult;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * BIR Form 2316 (certificate of compensation payment and tax withheld) per employee, and the year's alphalist.
 */
class TaxCertificateController extends Controller
{
    /**
     * Amount fields of a compensation row, converted from centavos for display.
     */
    private const MONEY = [
        'gross', 'thirteenth_month_non_taxable', 'de_minimis', 'contributions', 'non_taxable_total', 'basic_salary',
        'overtime_holiday_pay', 'commission', 'thirteenth_month_taxable', 'other_taxable', 'taxable_total', 'tax_due', 'tax_withheld', 'difference',
    ];

    public function __construct(private AnnualCompensation $compensation) {}

    public function index(Request $request): Response
    {
        $year = $this->year($request);
        $rows = $this->rows($year);

        return Inertia::render('tax-certificates/index', [
            'year' => $year,
            'employees' => $rows->values(),
            'totals' => collect(self::MONEY)->mapWithKeys(fn (string $key): array => [
                $key => Money::fromCents($rows->sum(fn (array $row): int => Money::toCents($row[$key]))),
            ]),
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    public function print(Request $request): Response
    {
        $year = $this->year($request);
        $employee = $request->validate(['employee' => ['nullable', 'integer']])['employee'] ?? null;

        return Inertia::render('print/bir-2316', [
            'year' => $year,
            'employees' => $this->rows($year, $employee !== null ? [(int) $employee] : null)->values(),
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $column = ReportResult::column(...);

        $result = (new ReportResult("Alphalist of employees {$year}", ''))->table(
            [
                $column('tin', 'TIN'), $column('last_name', 'Last name'), $column('first_name', 'First name'), $column('code', 'Employee code'),
                $column('period_from', 'From', 'date'), $column('period_to', 'To', 'date'), $column('gross', 'Gross compensation', 'money'),
                $column('thirteenth_month_non_taxable', 'Non-taxable 13th month and other benefits', 'money'), $column('de_minimis', 'De minimis', 'money'),
                $column('contributions', 'SSS/PhilHealth/Pag-IBIG (employee)', 'money'), $column('non_taxable_total', 'Total non-taxable', 'money'),
                $column('basic_salary', 'Taxable basic salary', 'money'), $column('overtime_holiday_pay', 'Overtime, holiday and rest-day pay', 'money'),
                $column('commission', 'Commission', 'money'), $column('thirteenth_month_taxable', 'Taxable 13th month and other benefits', 'money'),
                $column('other_taxable', 'Other taxable', 'money'), $column('taxable_total', 'Total taxable', 'money'),
                $column('tax_due', 'Tax due', 'money'), $column('tax_withheld', 'Tax withheld', 'money'), $column('difference', 'Under (over) withheld', 'money'),
            ],
            $this->rows($year)->values()->all(),
        );

        return $result->toCsv("alphalist-{$year}.csv");
    }

    /**
     * @param  list<int>|null  $employeeIds
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(int $year, ?array $employeeIds = null): Collection
    {
        return $this->compensation->forYear($year, $employeeIds)->map(fn (array $row): array => [
            ...$row,
            ...array_map(fn (int $cents): string => Money::fromCents($cents), array_intersect_key($row, array_flip(self::MONEY))),
        ]);
    }

    private function year(Request $request): int
    {
        $validated = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);

        return (int) ($validated['year'] ?? (now()->month === 12 ? now()->year : now()->year - 1));
    }
}
