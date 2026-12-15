import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BadgeDollarSign,
    Boxes,
    CalendarDays,
    ChartColumn,
    ChartPie,
    HandCoins,
    Landmark,
    PackageCheck,
    Route as RouteIcon,
    Scale,
    Table2,
    TrendingUp,
    Truck,
    Users,
} from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Card } from '@/components/ui/card';
import { useCan } from '@/hooks/use-can';
import { useModule } from '@/hooks/use-module';
import { index as remittancesIndex } from '@/routes/government-remittances';
import {
    builder,
    collections,
    daily,
    deliveries,
    financial,
    inventory,
    profitAndLoss,
    receivables,
    routes,
    sales,
    supplierPrices,
    vanStock,
} from '@/routes/reports';

type ReportLink = {
    title: string;
    description: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
    module?: string;
};

const groups: { title: string; reports: ReportLink[] }[] = [
    {
        title: 'Money',
        reports: [
            {
                title: 'Financial dashboard',
                description: 'Today and this month at a glance.',
                href: financial.url(),
                icon: ChartPie,
            },
            {
                title: 'Sales',
                description:
                    'Net sales and profit by day, product, customer and more.',
                href: sales.url(),
                icon: TrendingUp,
            },
            {
                title: 'Profit and loss',
                description:
                    'Sales, cost, expenses and net income against the previous period.',
                href: profitAndLoss.url(),
                icon: Scale,
            },
            {
                title: 'Receivables aging',
                description: 'Who owes what, and how late.',
                href: receivables.url(),
                icon: Users,
            },
            {
                title: 'Daily transactions',
                description: 'Everything that happened on one day.',
                href: daily.url(),
                icon: CalendarDays,
            },
        ],
    },
    {
        title: 'Stock and buying',
        reports: [
            {
                title: 'Inventory',
                description: 'Stock on hand, value, low stock and slow movers.',
                href: inventory.url(),
                icon: Boxes,
            },
            {
                title: 'Supplier prices',
                description: 'Cheapest and dearest supplier per product.',
                href: supplierPrices.url(),
                module: 'advanced_reports',
                icon: BadgeDollarSign,
            },
        ],
    },
    {
        title: 'Distribution',
        reports: [
            {
                title: 'Route performance',
                description:
                    'Visits, deliveries, sales and collections per route.',
                href: routes.url(),
                module: 'distribution',
                icon: RouteIcon,
            },
            {
                title: 'Delivery success',
                description: 'Delivered versus failed, by driver and by day.',
                href: deliveries.url(),
                module: 'distribution',
                icon: PackageCheck,
            },
            {
                title: 'Collection efficiency',
                description: 'How much of what fell due was collected.',
                href: collections.url(),
                module: 'distribution',
                icon: HandCoins,
            },
            {
                title: 'Van stock',
                description: 'What each van loaded, sold and brought back.',
                href: vanStock.url(),
                module: 'distribution',
                icon: Truck,
            },
        ],
    },
    {
        title: 'Payroll',
        reports: [
            {
                title: 'Government remittances',
                description:
                    'Monthly SSS, PhilHealth, Pag-IBIG and BIR withholding, per employee.',
                href: remittancesIndex.url(),
                icon: Landmark,
                permission: 'payroll.manage',
            },
        ],
    },
    {
        title: 'Build your own',
        reports: [
            {
                title: 'Report builder',
                description:
                    'Pick a dataset, group it up to two ways, choose the numbers.',
                href: builder.url(),
                module: 'advanced_reports',
                icon: Table2,
            },
        ],
    },
];

export default function ReportsIndex() {
    const can = useCan();
    const hasModule = useModule();
    const visibleGroups = groups
        .map((group) => ({
            ...group,
            reports: group.reports.filter(
                (report) =>
                    (!report.permission || can(report.permission)) &&
                    (!report.module || hasModule(report.module)),
            ),
        }))
        .filter((group) => group.reports.length > 0);

    return (
        <>
            <PageHeader
                title="Reports"
                description="Every report can be filtered and exported to CSV."
            />

            <div className="flex flex-col gap-8">
                {visibleGroups.map((group) => (
                    <section key={group.title}>
                        <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                            <ChartColumn className="size-4" />
                            {group.title}
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {group.reports.map((report) => (
                                <Link
                                    key={report.href}
                                    href={report.href}
                                    className="group"
                                >
                                    <Card className="flex h-full items-start gap-4 p-5 transition group-hover:border-primary/40 group-hover:shadow-md">
                                        <div className="rounded-lg bg-primary-soft p-2.5 text-primary">
                                            <report.icon className="size-5" />
                                        </div>
                                        <div>
                                            <p className="font-medium text-slate-900">
                                                {report.title}
                                            </p>
                                            <p className="mt-0.5 text-sm text-slate-500">
                                                {report.description}
                                            </p>
                                        </div>
                                    </Card>
                                </Link>
                            ))}
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}
