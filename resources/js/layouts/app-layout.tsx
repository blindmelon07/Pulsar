import { Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowLeftRight,
    Ban,
    Boxes,
    Building2,
    CalendarClock,
    ClipboardList,
    Clock,
    FileText,
    LayoutDashboard,
    LogOut,
    Menu,
    Monitor,
    Package,
    Receipt,
    Ruler,
    ShieldCheck,
    ShoppingCart,
    Tags,
    Truck,
    Users,
    UserCog,
    Wallet,
    Warehouse,
    FolderTree,
    PackagePlus,
    X,
    ArrowRightLeft,
    ClipboardCheck,
    Car,
    HandCoins,
    Landmark,
    Map,
    PackageCheck,
    Route as RouteIcon,
    Smartphone,
    UserRound,
    Navigation,
    ChartColumn,
    ChartPie,
    Table2,
    Banknote,
    CalendarDays,
    CalendarOff,
    ClockArrowUp,
    IdCard,
    UserCheck,
    History,
    Settings,
    CreditCard,
    Armchair,
    BookOpen,
    ChefHat,
    ListPlus,
    Store,
    Utensils,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { SubscriptionBanner } from '@/components/billing/subscription-banner';
import { InstallAppButton } from '@/components/install-app-button';
import { Toaster } from '@/components/toaster';
import { useCan } from '@/hooks/use-can';
import { useModule } from '@/hooks/use-module';
import { cn } from '@/lib/utils';
import { index as categoriesIndex } from '@/routes/categories';
import { index as customersIndex } from '@/routes/customers';
import { dashboard, logout } from '@/routes';
import { security as accountSecurity } from '@/routes/account';
import { index as posIndex } from '@/routes/pos';
import { index as productsIndex } from '@/routes/products';
import { index as quotationsIndex } from '@/routes/quotations';
import { index as registerSessionsIndex } from '@/routes/register-sessions';
import { index as registersIndex } from '@/routes/registers';
import { index as salesIndex } from '@/routes/sales';
import { index as voidRequestsIndex } from '@/routes/void-requests';
import { index as dateChangeRequestsIndex } from '@/routes/date-change-requests';
import { index as rolesIndex } from '@/routes/roles';
import { index as stockIndex } from '@/routes/stock';
import { create as stockAdjustCreate } from '@/routes/stock-adjustments';
import { index as stockMovementsIndex } from '@/routes/stock-movements';
import { index as suppliersIndex } from '@/routes/suppliers';
import { index as unitsIndex } from '@/routes/units';
import { index as usersIndex } from '@/routes/users';
import { index as warehousesIndex } from '@/routes/warehouses';
import { index as expenseCategoriesIndex } from '@/routes/expense-categories';
import { index as expensesIndex } from '@/routes/expenses';
import { index as purchaseOrdersIndex } from '@/routes/purchase-orders';
import { index as agentsIndex } from '@/routes/agents';
import { index as chequesIndex } from '@/routes/cheques';
import { index as deliveriesIndex } from '@/routes/deliveries';
import { index as deliveryRoutesIndex } from '@/routes/delivery-routes';
import { home as fieldHome } from '@/routes/field';
import { index as remittancesIndex } from '@/routes/remittances';
import { index as stockCountsIndex } from '@/routes/stock-counts';
import { index as stockTransfersIndex } from '@/routes/stock-transfers';
import { index as territoriesIndex } from '@/routes/territories';
import { index as tripsIndex } from '@/routes/trips';
import { index as vehiclesIndex } from '@/routes/vehicles';
import { index as attendanceIndex } from '@/routes/attendance';
import { index as employeesIndex } from '@/routes/employees';
import { index as holidaysIndex } from '@/routes/holidays';
import { index as leavesIndex } from '@/routes/leaves';
import { index as payrollIndex } from '@/routes/payroll-runs';
import { index as employeeLoansIndex } from '@/routes/employee-loans';
import { edit as companySettingsEdit } from '@/routes/settings/company';
import { edit as businessTypeEdit } from '@/routes/settings/business-type';
import { index as diningTablesIndex } from '@/routes/dining-tables';
import { index as kitchenIndex } from '@/routes/kitchen';
import { index as menuIndex } from '@/routes/menu';
import { index as modifierGroupsIndex } from '@/routes/modifier-groups';
import { index as ordersIndex } from '@/routes/orders';
import { index as taxCertificatesIndex } from '@/routes/tax-certificates';
import { index as governmentRemittancesIndex } from '@/routes/government-remittances';
import { show as timeClock } from '@/routes/time-clock';
import { index as auditLogIndex } from '@/routes/audit-log';
import { index as billingIndex } from '@/routes/billing';
import {
    builder as reportBuilder,
    financial as financialDashboard,
    index as reportsIndex,
} from '@/routes/reports';

type NavItem = {
    label: string;
    href: string;
    icon: LucideIcon;
    permission?: string;
    module?: string;
};

type NavSection = { title: string; items: NavItem[]; restaurant?: boolean };

const sections: NavSection[] = [
    {
        title: 'Overview',
        items: [
            {
                label: 'Dashboard',
                href: dashboard.url(),
                icon: LayoutDashboard,
            },
            {
                label: 'Field app',
                href: fieldHome.url(),
                icon: Smartphone,
                permission: 'field.use',
            },
            {
                label: 'Time clock',
                href: timeClock.url(),
                icon: ClockArrowUp,
                permission: 'attendance.clock',
            },
        ],
    },
    {
        title: 'Restaurant',
        restaurant: true,
        items: [
            {
                label: 'Tables & orders',
                href: ordersIndex.url(),
                icon: Utensils,
                permission: 'orders.take',
            },
            {
                label: 'Kitchen & bar',
                href: kitchenIndex.url(),
                icon: ChefHat,
                permission: 'kitchen.use',
            },
            {
                label: 'Menu & recipes',
                href: menuIndex.url(),
                icon: BookOpen,
                permission: 'products.manage',
            },
            {
                label: 'Modifiers',
                href: modifierGroupsIndex.url(),
                icon: ListPlus,
                permission: 'products.manage',
            },
            {
                label: 'Table setup',
                href: diningTablesIndex.url(),
                icon: Armchair,
                permission: 'registers.manage',
            },
        ],
    },
    {
        title: 'Sales',
        items: [
            {
                label: 'POS',
                href: posIndex.url(),
                icon: ShoppingCart,
                permission: 'pos.use',
            },
            {
                label: 'Sales',
                href: salesIndex.url(),
                icon: Receipt,
                permission: 'sales.view',
            },
            {
                label: 'Quotations',
                href: quotationsIndex.url(),
                icon: FileText,
                permission: 'quotations.manage',
            },
            {
                label: 'Void requests',
                href: voidRequestsIndex.url(),
                icon: Ban,
                permission: 'sales.void.approve',
            },
            {
                label: 'Date changes',
                href: dateChangeRequestsIndex.url(),
                icon: CalendarClock,
                permission: 'sales.date.approve',
            },
            {
                label: 'Register sessions',
                href: registerSessionsIndex.url(),
                icon: Clock,
                permission: 'pos.use',
            },
            {
                label: 'Registers',
                href: registersIndex.url(),
                icon: Monitor,
                permission: 'registers.manage',
            },
        ],
    },
    {
        title: 'Catalog',
        items: [
            {
                label: 'Products',
                href: productsIndex.url(),
                icon: Package,
                permission: 'products.view',
            },
            {
                label: 'Categories',
                href: categoriesIndex.url(),
                icon: Tags,
                permission: 'products.manage',
            },
            {
                label: 'Units',
                href: unitsIndex.url(),
                icon: Ruler,
                permission: 'products.manage',
            },
        ],
    },
    {
        title: 'Inventory',
        items: [
            {
                label: 'Stock levels',
                href: stockIndex.url(),
                icon: Boxes,
                permission: 'stock.view',
            },
            {
                label: 'Adjust stock',
                href: stockAdjustCreate.url(),
                icon: ClipboardList,
                permission: 'stock.adjust',
            },
            {
                label: 'Movements',
                href: stockMovementsIndex.url(),
                icon: ArrowLeftRight,
                permission: 'stock.view',
            },
            {
                label: 'Warehouses',
                href: warehousesIndex.url(),
                icon: Warehouse,
                permission: 'warehouses.manage',
            },
            {
                label: 'Transfers',
                href: stockTransfersIndex.url(),
                icon: ArrowRightLeft,
                permission: 'transfers.manage',
            },
            {
                label: 'Cycle counts',
                href: stockCountsIndex.url(),
                icon: ClipboardCheck,
                permission: 'counts.manage',
            },
        ],
    },
    {
        title: 'Distribution',
        items: [
            {
                label: 'Trips',
                href: tripsIndex.url(),
                icon: Navigation,
                permission: 'trips.manage',
            },
            {
                label: 'Deliveries',
                href: deliveriesIndex.url(),
                icon: PackageCheck,
                permission: 'deliveries.manage',
            },
            {
                label: 'Routes',
                href: deliveryRoutesIndex.url(),
                icon: RouteIcon,
                permission: 'fleet.manage',
            },
            {
                label: 'Remittances',
                href: remittancesIndex.url(),
                icon: HandCoins,
                permission: 'remittances.manage',
            },
            {
                label: 'Cheques',
                href: chequesIndex.url(),
                icon: Landmark,
                permission: 'remittances.manage',
            },
            {
                label: 'Agents',
                href: agentsIndex.url(),
                icon: UserRound,
                permission: 'fleet.manage',
            },
            {
                label: 'Vehicles',
                href: vehiclesIndex.url(),
                icon: Car,
                permission: 'fleet.manage',
            },
            {
                label: 'Territories',
                href: territoriesIndex.url(),
                icon: Map,
                permission: 'fleet.manage',
            },
        ],
    },
    {
        title: 'Purchasing & money',
        items: [
            {
                label: 'Purchase orders',
                href: purchaseOrdersIndex.url(),
                icon: PackagePlus,
                permission: 'purchases.view',
            },
            {
                label: 'Expenses',
                href: expensesIndex.url(),
                icon: Wallet,
                permission: 'expenses.manage',
            },
            {
                label: 'Expense categories',
                href: expenseCategoriesIndex.url(),
                icon: FolderTree,
                permission: 'expenses.manage',
            },
        ],
    },
    {
        title: 'HR & payroll',
        items: [
            {
                label: 'Employees',
                href: employeesIndex.url(),
                icon: IdCard,
                permission: 'hr.manage',
            },
            {
                label: 'Attendance',
                href: attendanceIndex.url(),
                icon: UserCheck,
                permission: 'hr.manage',
            },
            {
                label: 'Leaves',
                href: leavesIndex.url(),
                icon: CalendarOff,
                permission: 'hr.manage',
            },
            {
                label: 'Holidays',
                href: holidaysIndex.url(),
                icon: CalendarDays,
                permission: 'hr.manage',
            },
            {
                label: 'Payroll',
                href: payrollIndex.url(),
                icon: Banknote,
                permission: 'payroll.manage',
            },
            {
                label: 'Cash advances',
                href: employeeLoansIndex.url(),
                icon: Wallet,
                permission: 'payroll.manage',
            },
            {
                label: 'BIR 2316',
                href: taxCertificatesIndex.url(),
                icon: FileText,
                permission: 'payroll.manage',
            },
            {
                label: 'Gov. remittances',
                href: governmentRemittancesIndex.url(),
                icon: Landmark,
                permission: 'payroll.manage',
            },
        ],
    },
    {
        title: 'Reports',
        items: [
            {
                label: 'All reports',
                href: reportsIndex.url(),
                icon: ChartColumn,
                permission: 'reports.view',
            },
            {
                label: 'Financial dashboard',
                href: financialDashboard.url(),
                icon: ChartPie,
                permission: 'reports.view',
            },
            {
                label: 'Report builder',
                href: reportBuilder.url(),
                icon: Table2,
                permission: 'reports.view',
                module: 'advanced_reports',
            },
        ],
    },
    {
        title: 'Parties',
        items: [
            {
                label: 'Customers',
                href: customersIndex.url(),
                icon: Building2,
                permission: 'customers.view',
            },
            {
                label: 'Suppliers',
                href: suppliersIndex.url(),
                icon: Truck,
                permission: 'suppliers.view',
            },
        ],
    },
    {
        title: 'Administration',
        items: [
            {
                label: 'Users',
                href: usersIndex.url(),
                icon: Users,
                permission: 'users.manage',
            },
            {
                label: 'Roles',
                href: rolesIndex.url(),
                icon: ShieldCheck,
                permission: 'roles.manage',
            },
            {
                label: 'Audit log',
                href: auditLogIndex.url(),
                icon: History,
                permission: 'audit.view',
            },
            {
                label: 'Company settings',
                href: companySettingsEdit.url(),
                icon: Settings,
                permission: 'settings.manage',
            },
            {
                label: 'Business type',
                href: businessTypeEdit.url(),
                icon: Store,
                permission: 'settings.manage',
            },
            {
                label: 'Billing',
                href: billingIndex.url(),
                icon: CreditCard,
                permission: 'billing.manage',
            },
        ],
    },
];

function isActive(currentUrl: string, href: string): boolean {
    const path = currentUrl.split('?')[0];

    return path === href || path.startsWith(`${href}/`);
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const page = usePage();
    const { auth, name, restaurant } = page.props;
    const can = useCan();
    const hasModule = useModule();
    const [mobileOpen, setMobileOpen] = useState(false);

    const visibleSections = sections
        .filter((section) => !section.restaurant || restaurant)
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) =>
                    (!item.permission || can(item.permission)) &&
                    (!item.module || hasModule(item.module)),
            ),
        }))
        .filter((section) => section.items.length > 0);

    // The most specific matching link wins, so /stock/movements does not also highlight /stock.
    const activeHref = visibleSections
        .flatMap((section) => section.items)
        .filter((item) => isActive(page.url, item.href))
        .sort((a, b) => b.href.length - a.href.length)[0]?.href;

    const sidebar = (
        <div className="flex h-full flex-col bg-sidebar text-slate-300">
            <div className="flex h-16 items-center gap-2.5 px-5">
                <div className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white p-1">
                    <img
                        src="/images/pulsar-mark.png"
                        alt=""
                        className="size-full object-contain"
                    />
                </div>
                <span className="text-base font-semibold text-white">
                    {name}
                </span>
            </div>
            <nav className="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                {visibleSections.map((section) => (
                    <div key={section.title}>
                        <p className="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-slate-500 uppercase">
                            {section.title}
                        </p>
                        <ul className="space-y-0.5">
                            {section.items.map((item) => (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        prefetch
                                        onClick={() => setMobileOpen(false)}
                                        className={cn(
                                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors',
                                            item.href === activeHref
                                                ? 'bg-sidebar-active font-medium text-white'
                                                : 'hover:bg-sidebar-hover hover:text-white',
                                        )}
                                    >
                                        <item.icon className="size-4 shrink-0" />
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </nav>
            <div className="border-t border-white/10 p-3">
                <InstallAppButton />
                <div className="flex items-center gap-3 rounded-lg px-3 py-2">
                    <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-sidebar-active text-white">
                        <UserCog className="size-4" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-white">
                            {auth.user?.name}
                        </p>
                        <p className="truncate text-xs text-slate-400 capitalize">
                            {auth.roles.join(', ') || 'No role'}
                        </p>
                    </div>
                    <Link
                        href={accountSecurity.url()}
                        aria-label="Security"
                        title="Security"
                        className="rounded-md p-1.5 text-slate-400 hover:bg-sidebar-hover hover:text-white"
                    >
                        <ShieldCheck className="size-4" />
                    </Link>
                    <Link
                        href={logout.url()}
                        method="post"
                        as="button"
                        aria-label="Sign out"
                        className="rounded-md p-1.5 text-slate-400 hover:bg-sidebar-hover hover:text-white"
                    >
                        <LogOut className="size-4" />
                    </Link>
                </div>
            </div>
        </div>
    );

    return (
        <div className="min-h-screen">
            <aside className="fixed inset-y-0 left-0 z-30 hidden w-64 lg:block print:hidden">
                {sidebar}
            </aside>

            {mobileOpen && (
                <div className="fixed inset-0 z-40 lg:hidden">
                    <div
                        className="absolute inset-0 bg-slate-900/50"
                        onClick={() => setMobileOpen(false)}
                    />
                    <aside className="absolute inset-y-0 left-0 w-64">
                        {sidebar}
                        <button
                            type="button"
                            aria-label="Close menu"
                            onClick={() => setMobileOpen(false)}
                            className="absolute top-4 -right-11 rounded-md bg-white p-1.5 text-slate-700"
                        >
                            <X className="size-5" />
                        </button>
                    </aside>
                </div>
            )}

            <div className="lg:pl-64 print:pl-0">
                <SubscriptionBanner />
                <header className="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur lg:hidden print:hidden">
                    <button
                        type="button"
                        aria-label="Open menu"
                        onClick={() => setMobileOpen(true)}
                        className="rounded-md p-1.5 text-slate-600 hover:bg-slate-100"
                    >
                        <Menu className="size-5" />
                    </button>
                    <img
                        src="/images/pulsar-mark.png"
                        alt=""
                        className="size-7 object-contain"
                    />
                    <span className="font-semibold">{name}</span>
                </header>
                <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    {children}
                </main>
            </div>
            <Toaster />
        </div>
    );
}
