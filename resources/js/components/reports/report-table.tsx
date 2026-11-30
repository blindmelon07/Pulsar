import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import type { ValueType } from '@/lib/report-format';
import { formatValue, isNumericType } from '@/lib/report-format';
import { cn } from '@/lib/utils';

export type ReportColumn = { key: string; label: string; type: ValueType };
export type ReportRow = Record<string, string | number | null>;
export type ReportTableData = {
    title: string | null;
    columns: ReportColumn[];
    rows: ReportRow[];
    totals: ReportRow | null;
};

/**
 * Renders any report table. Numeric columns right-align with tabular figures; negative money shows in red.
 * Rows may carry a `kind` of subtotal/total to be emphasised (used by the profit and loss).
 */
export function ReportTable({ table }: { table: ReportTableData }) {
    if (table.rows.length === 0 && !table.totals) {
        return (
            <p className="p-6 text-center text-sm text-slate-500">
                Nothing to show for these filters.
            </p>
        );
    }

    function cell(row: ReportRow, column: ReportColumn) {
        const value = row[column.key];
        const negative =
            column.type === 'money' && typeof value === 'number' && value < 0;

        return (
            <TD
                key={column.key}
                className={cn(
                    isNumericType(column.type) && 'text-right tabular-nums',
                    negative && 'text-red-600',
                    column.type === 'text' && 'max-w-xs',
                )}
            >
                {formatValue(value, column.type)}
            </TD>
        );
    }

    return (
        <Table>
            <THead>
                <tr>
                    {table.columns.map((column) => (
                        <TH
                            key={column.key}
                            className={cn(
                                isNumericType(column.type) && 'text-right',
                            )}
                        >
                            {column.label}
                        </TH>
                    ))}
                </tr>
            </THead>
            <TBody>
                {table.rows.map((row, index) => (
                    <TR
                        key={index}
                        className={cn(
                            row.kind === 'subtotal' &&
                                'bg-slate-50 font-medium',
                            row.kind === 'total' &&
                                'bg-slate-100 font-semibold',
                        )}
                    >
                        {table.columns.map((column) => cell(row, column))}
                    </TR>
                ))}
                {table.totals && (
                    <TR className="border-t-2 border-slate-200 bg-slate-50 font-semibold">
                        {table.columns.map((column) =>
                            cell(table.totals as ReportRow, column),
                        )}
                    </TR>
                )}
            </TBody>
        </Table>
    );
}
