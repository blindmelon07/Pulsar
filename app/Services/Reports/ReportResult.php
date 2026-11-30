<?php

namespace App\Services\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What every report produces: headline figures, an optional chart and one or more tables.
 * Rendered by the generic reports/show page and exportable as CSV.
 *
 * @phpstan-type ColumnType 'text'|'money'|'number'|'percent'|'date'
 * @phpstan-type Column array{key: string, label: string, type: ColumnType}
 * @phpstan-type Row array<string, string|int|float|null>
 * @phpstan-type Table array{title: string|null, columns: list<Column>, rows: list<Row>, totals: Row|null}
 * @phpstan-type Stat array{label: string, value: string|int|float|null, type: ColumnType, hint?: string|null}
 * @phpstan-type ChartPoint array{label: string, values: list<float>}
 * @phpstan-type Chart array{type: 'bar'|'line', series: list<string>, value_type: ColumnType, points: list<ChartPoint>}
 */
final class ReportResult
{
    /** @var list<Stat> */
    private array $summary = [];

    /** @var Chart|null */
    private ?array $chart = null;

    /** @var list<Table> */
    private array $tables = [];

    public function __construct(
        public readonly string $title,
        public readonly string $description,
    ) {}

    /**
     * @param  ColumnType  $type
     * @return Column
     */
    public static function column(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    /**
     * @param  ColumnType  $type
     */
    public function stat(string $label, string|int|float|null $value, string $type = 'money', ?string $hint = null): self
    {
        $this->summary[] = ['label' => $label, 'value' => $value, 'type' => $type, 'hint' => $hint];

        return $this;
    }

    /**
     * @param  'bar'|'line'  $type
     * @param  list<string>  $series
     * @param  array<int, array{label: string, values: array<int, float>}>  $points  re-indexed here, so keyed arrays are fine
     * @param  ColumnType  $valueType
     */
    public function chart(string $type, array $series, array $points, string $valueType = 'money'): self
    {
        $this->chart = [
            'type' => $type,
            'series' => $series,
            'value_type' => $valueType,
            'points' => array_values(array_map(fn (array $point): array => ['label' => $point['label'], 'values' => array_values($point['values'])], $points)),
        ];

        return $this;
    }

    /**
     * @param  list<Column>  $columns
     * @param  array<int, Row>  $rows  re-indexed here, so keyed arrays are fine
     * @param  Row|null  $totals
     */
    public function table(array $columns, array $rows, ?array $totals = null, ?string $title = null): self
    {
        $this->tables[] = ['title' => $title, 'columns' => $columns, 'rows' => array_values($rows), 'totals' => $totals];

        return $this;
    }

    /**
     * @return array{title: string, description: string, summary: list<Stat>, chart: Chart|null, tables: list<Table>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'summary' => $this->summary,
            'chart' => $this->chart,
            'tables' => $this->tables,
        ];
    }

    /**
     * Every table, one after another, as a CSV download.
     */
    public function toCsv(string $filename): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            foreach ($this->tables as $index => $table) {
                if ($index > 0) {
                    fputcsv($handle, []);
                }

                if ($table['title'] !== null) {
                    fputcsv($handle, [$table['title']]);
                }

                fputcsv($handle, array_map(fn (array $column): string => $column['label'], $table['columns']));

                foreach ([...$table['rows'], ...($table['totals'] !== null ? [$table['totals']] : [])] as $row) {
                    fputcsv($handle, array_map(fn (array $column): string => (string) ($row[$column['key']] ?? ''), $table['columns']));
                }
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
