<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BusinessTypeController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChequeController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DateChangeRequestController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryRouteController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeLoanController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\GovernmentRemittanceController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\OfflineSaleController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PayslipAdjustmentController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RegisterSessionController;
use App\Http\Controllers\RemittanceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Restaurant\DiningOrderController;
use App\Http\Controllers\Restaurant\DiningOrderItemController;
use App\Http\Controllers\Restaurant\DiningOrderPaymentController;
use App\Http\Controllers\Restaurant\DiningTableController;
use App\Http\Controllers\Restaurant\KitchenController;
use App\Http\Controllers\Restaurant\MenuController;
use App\Http\Controllers\Restaurant\ModifierGroupController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleExchangeController;
use App\Http\Controllers\SalePaymentController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SetupChecklistController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\TaxCertificateController;
use App\Http\Controllers\TerritoryController;
use App\Http\Controllers\TimeClockController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleMaintenanceController;
use App\Http\Controllers\VoidRequestController;
use App\Http\Controllers\WarehouseController;
use App\Http\Middleware\EnforceSubscription;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| The whole business app, served on each subscriber's subdomain (acme.example.com) against that business's
| own database. Central pages (sign-up) live in routes/web.php.
|
*/

Route::middleware([
    'web',
    InitializeTenancyBySubdomain::class,
    PreventAccessFromCentralDomains::class,
    EnforceSubscription::class,
])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::middleware('guest')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->name('login.store');
        Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
        Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.store');
        Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
        Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.challenge.store');
    });

    Route::middleware('auth')->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('account/security', [AccountSecurityController::class, 'show'])->name('account.security');
        Route::middleware('throttle:10,1')->group(function () {
            Route::put('account/password', [AccountSecurityController::class, 'updatePassword'])->name('account.password.update');
            Route::post('account/two-factor', [AccountSecurityController::class, 'enable'])->name('account.two-factor.store');
            Route::post('account/two-factor/confirm', [AccountSecurityController::class, 'confirm'])->name('account.two-factor.confirm');
            Route::delete('account/two-factor', [AccountSecurityController::class, 'disable'])->name('account.two-factor.destroy');
            Route::post('account/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerateRecoveryCodes'])->name('account.two-factor.recovery-codes');
        });

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::middleware('can:products.view')->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
        });

        Route::middleware('can:products.manage')->group(function () {
            Route::resource('products', ProductController::class)->except(['index', 'show']);
            Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::resource('units', UnitController::class)->only(['index', 'store', 'update', 'destroy']);
        });

        Route::get('customers', [CustomerController::class, 'index'])->middleware('can:customers.view')->name('customers.index');
        Route::resource('customers', CustomerController::class)->except(['index', 'show'])->middleware('can:customers.manage');

        Route::get('suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view')->name('suppliers.index');
        Route::resource('suppliers', SupplierController::class)->except(['index', 'show'])->middleware('can:suppliers.manage');

        Route::resource('warehouses', WarehouseController::class)->except(['show', 'destroy'])->middleware('can:warehouses.manage');

        Route::middleware('can:stock.view')->group(function () {
            Route::get('stock', [StockController::class, 'index'])->name('stock.index');
            Route::get('stock/movements', [StockMovementController::class, 'index'])->name('stock-movements.index');
        });

        Route::middleware('can:stock.adjust')->group(function () {
            Route::get('stock/adjust', [StockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
            Route::post('stock/adjust', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
        });

        Route::get('imports/{type}', [ImportController::class, 'show'])->whereIn('type', ImportController::TYPES)->name('imports.show');
        Route::get('imports/{type}/template', [ImportController::class, 'template'])->whereIn('type', ImportController::TYPES)->name('imports.template');
        Route::post('imports/{type}', [ImportController::class, 'store'])->whereIn('type', ImportController::TYPES)->middleware('throttle:20,1')->name('imports.store');

        Route::get('lookup/products', [LookupController::class, 'products'])->middleware('can:products.view')->name('lookup.products');
        Route::get('lookup/customers', [LookupController::class, 'customers'])->middleware('can:customers.view')->name('lookup.customers');

        Route::middleware('can:pos.use')->group(function () {
            Route::get('pos', [PosController::class, 'index'])->name('pos.index');
            Route::post('pos/sales', [PosController::class, 'store'])->name('pos.sales.store');
            Route::get('pos/catalog', [OfflineSaleController::class, 'catalog'])->middleware('throttle:30,1')->name('pos.catalog');
            Route::post('pos/offline-sales', [OfflineSaleController::class, 'store'])->middleware('throttle:240,1')->name('pos.offline-sales.store');

            Route::get('register-sessions', [RegisterSessionController::class, 'index'])->name('register-sessions.index');
            Route::post('register-sessions', [RegisterSessionController::class, 'store'])->name('register-sessions.store');
            Route::get('register-sessions/{session}', [RegisterSessionController::class, 'show'])->name('register-sessions.show');
            Route::post('register-sessions/{session}/close', [RegisterSessionController::class, 'close'])->name('register-sessions.close');
            Route::post('register-sessions/{session}/movements', [RegisterSessionController::class, 'storeMovement'])->name('register-sessions.movements.store');

            Route::post('sales/{sale}/void-requests', [VoidRequestController::class, 'store'])->name('sales.void-requests.store');
            Route::post('quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');
        });

        Route::middleware('restaurant')->group(function () {
            Route::middleware('can:orders.take')->group(function () {
                Route::get('orders', [DiningOrderController::class, 'index'])->name('orders.index');
                Route::post('orders', [DiningOrderController::class, 'store'])->name('orders.store');
                Route::get('orders/{order}', [DiningOrderController::class, 'show'])->name('orders.show');
                Route::put('orders/{order}', [DiningOrderController::class, 'update'])->name('orders.update');
                Route::post('orders/{order}/send', [DiningOrderController::class, 'send'])->name('orders.send');
                Route::post('orders/{order}/merge', [DiningOrderController::class, 'merge'])->name('orders.merge');
                Route::post('orders/{order}/cancel', [DiningOrderController::class, 'cancel'])->name('orders.cancel');
                Route::get('orders/{order}/bill', [DiningOrderController::class, 'bill'])->name('orders.bill');
                Route::get('orders/{order}/ticket', [DiningOrderController::class, 'ticket'])->name('orders.ticket');
                Route::post('orders/{order}/items', [DiningOrderItemController::class, 'store'])->name('orders.items.store');
                Route::put('order-items/{item}', [DiningOrderItemController::class, 'update'])->name('order-items.update');
                Route::post('order-items/{item}/cancel', [DiningOrderItemController::class, 'cancel'])->name('order-items.cancel');
                Route::post('order-items/{item}/serve', [DiningOrderItemController::class, 'serve'])->name('order-items.serve');
            });

            Route::post('orders/{order}/payments', [DiningOrderPaymentController::class, 'store'])->middleware(['can:orders.take', 'can:pos.use'])->name('orders.payments.store');

            Route::middleware('can:kitchen.use')->group(function () {
                Route::get('kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
                Route::post('kitchen/items/{item}/advance', [KitchenController::class, 'advance'])->name('kitchen.items.advance');
            });

            Route::resource('dining-tables', DiningTableController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:registers.manage');

            Route::middleware('can:products.manage')->group(function () {
                Route::get('menu', [MenuController::class, 'index'])->name('menu.index');
                Route::patch('menu/{product}', [MenuController::class, 'update'])->name('menu.update');
                Route::get('menu/{product}/recipe', [MenuController::class, 'editRecipe'])->name('menu.recipe.edit');
                Route::put('menu/{product}/recipe', [MenuController::class, 'updateRecipe'])->name('menu.recipe.update');
                Route::resource('modifier-groups', ModifierGroupController::class)->only(['index', 'store', 'update', 'destroy']);
            });
        });

        Route::resource('registers', CashRegisterController::class)->only(['index', 'store', 'update'])->middleware('can:registers.manage');
        Route::post('register-sessions/{session}/corrections', [RegisterSessionController::class, 'correct'])->middleware('can:registers.manage')->name('register-sessions.corrections.store');

        Route::middleware('can:sales.view')->group(function () {
            Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
            Route::get('sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
        });

        Route::post('sales/{sale}/payments', [SalePaymentController::class, 'store'])->middleware('can:sales.payments')->name('sales.payments.store');
        Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store'])->middleware('can:sales.return')->name('sales.returns.store');

        Route::post('sales/{sale}/date-change-requests', [DateChangeRequestController::class, 'store'])->middleware('can:sales.view')->name('sales.date-change-requests.store');
        Route::post('sales/{sale}/exchanges', [SaleExchangeController::class, 'store'])->middleware('can:sales.return')->name('sales.exchanges.store');
        Route::get('sales/{sale}/exchange', [SaleExchangeController::class, 'create'])->middleware('can:sales.return')->name('sales.exchanges.create');

        Route::middleware('can:sales.date.approve')->group(function () {
            Route::get('date-change-requests', [DateChangeRequestController::class, 'index'])->name('date-change-requests.index');
            Route::post('date-change-requests/{dateChangeRequest}/approve', [DateChangeRequestController::class, 'approve'])->name('date-change-requests.approve');
            Route::post('date-change-requests/{dateChangeRequest}/reject', [DateChangeRequestController::class, 'reject'])->name('date-change-requests.reject');
        });

        Route::middleware('can:sales.void.approve')->group(function () {
            Route::get('void-requests', [VoidRequestController::class, 'index'])->name('void-requests.index');
            Route::post('void-requests/{voidRequest}/approve', [VoidRequestController::class, 'approve'])->name('void-requests.approve');
            Route::post('void-requests/{voidRequest}/reject', [VoidRequestController::class, 'reject'])->name('void-requests.reject');
        });

        Route::middleware('can:quotations.manage')->group(function () {
            Route::resource('quotations', QuotationController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
        });

        Route::middleware('can:quotations.approve')->group(function () {
            Route::post('quotations/{quotation}/approve', [QuotationController::class, 'approve'])->name('quotations.approve');
            Route::post('quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
        });

        Route::post('quotations/{quotation}/payments', [QuotationController::class, 'storePayment'])->middleware('can:sales.payments')->name('quotations.payments.store');

        Route::get('lookup/purchase-products', [LookupController::class, 'purchaseProducts'])->middleware('can:purchases.manage')->name('lookup.purchase-products');

        Route::middleware('can:purchases.manage')->group(function () {
            Route::get('purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
            Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
            Route::get('purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
            Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
            Route::post('purchase-orders/{purchaseOrder}/place', [PurchaseOrderController::class, 'place'])->name('purchase-orders.place');
            Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
        });

        Route::middleware('can:purchases.view')->group(function () {
            Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
            Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        });

        Route::middleware('can:purchases.receive')->group(function () {
            Route::get('purchase-orders/{purchaseOrder}/receive', [GoodsReceiptController::class, 'create'])->name('purchase-orders.receipts.create');
            Route::post('purchase-orders/{purchaseOrder}/receive', [GoodsReceiptController::class, 'store'])->name('purchase-orders.receipts.store');
        });

        Route::post('purchase-orders/{purchaseOrder}/payments', [SupplierPaymentController::class, 'store'])->middleware('can:purchases.pay')->name('purchase-orders.payments.store');

        Route::middleware('can:expenses.manage')->group(function () {
            Route::resource('expenses', ExpenseController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::resource('expense-categories', ExpenseCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        });

        Route::middleware('can:statements.view')->group(function () {
            Route::get('customers/{customer}/statement', [StatementController::class, 'customer'])->name('customers.statement');
            Route::get('suppliers/{supplier}/statement', [StatementController::class, 'supplier'])->name('suppliers.statement');
        });

        Route::middleware('can:fleet.manage')->group(function () {
            Route::resource('vehicles', VehicleController::class)->only(['index', 'store', 'show', 'update']);
            Route::controller(VehicleMaintenanceController::class)->group(function () {
                Route::post('vehicles/{vehicle}/schedules', 'storeSchedule')->name('vehicles.schedules.store');
                Route::put('maintenance-schedules/{schedule}', 'updateSchedule')->name('maintenance-schedules.update');
                Route::delete('maintenance-schedules/{schedule}', 'destroySchedule')->name('maintenance-schedules.destroy');
                Route::post('vehicles/{vehicle}/services', 'storeService')->name('vehicles.services.store');
                Route::delete('vehicle-services/{log}', 'destroyService')->name('vehicle-services.destroy');
                Route::post('vehicles/{vehicle}/fuel', 'storeFuel')->name('vehicles.fuel.store');
                Route::delete('fuel-logs/{log}', 'destroyFuel')->name('fuel-logs.destroy');
            });
            Route::resource('territories', TerritoryController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::post('territories/{territory}/areas', [TerritoryController::class, 'storeArea'])->name('territories.areas.store');
            Route::delete('areas/{area}', [TerritoryController::class, 'destroyArea'])->name('areas.destroy');
            Route::resource('agents', AgentController::class)->only(['index', 'create', 'store', 'edit', 'update']);
            Route::post('agents/{agent}/targets', [AgentController::class, 'storeTarget'])->name('agents.targets.store');
            Route::resource('delivery-routes', DeliveryRouteController::class)->only(['index', 'store', 'show', 'update']);
            Route::put('delivery-routes/{deliveryRoute}/stops', [DeliveryRouteController::class, 'updateStops'])->name('delivery-routes.stops.update');
            Route::post('delivery-routes/{deliveryRoute}/optimize', [DeliveryRouteController::class, 'optimize'])->name('delivery-routes.optimize');
        });

        Route::middleware('can:trips.manage')->group(function () {
            Route::resource('trips', TripController::class)->only(['index', 'store', 'show', 'update']);
            Route::post('trips/{trip}/advance', [TripController::class, 'advance'])->name('trips.advance');
            Route::post('trips/{trip}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');
            Route::post('trips/{trip}/deliveries', [TripController::class, 'addDeliveries'])->name('trips.deliveries.store');
            Route::delete('trips/{trip}/deliveries/{delivery}', [TripController::class, 'removeDelivery'])->name('trips.deliveries.destroy');
            Route::put('trips/{trip}/stops', [TripController::class, 'reorderStops'])->name('trips.stops.reorder');
            Route::get('trips/{trip}/pick-list', [TripController::class, 'pickList'])->name('trips.pick-list');
            Route::get('trips/{trip}/loading-sheet', [TripController::class, 'loadingSheet'])->name('trips.loading-sheet');
            Route::get('trips/{trip}/collection-list', [TripController::class, 'collectionList'])->name('trips.collection-list');
        });

        Route::middleware('can:deliveries.manage')->group(function () {
            Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
            Route::post('sales/{sale}/deliveries', [DeliveryController::class, 'store'])->name('sales.deliveries.store');
            Route::get('deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
            Route::post('deliveries/{delivery}/complete', [DeliveryController::class, 'complete'])->name('deliveries.complete');
            Route::get('deliveries/{delivery}/proof/{type}', [DeliveryController::class, 'proof'])->whereIn('type', ['signature', 'photo'])->name('deliveries.proof');
        });

        Route::middleware('can:transfers.manage')->group(function () {
            Route::resource('stock-transfers', StockTransferController::class)->only(['index', 'create', 'store', 'show', 'update']);
            Route::post('stock-transfers/{stockTransfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('stock-transfers.dispatch');
            Route::post('stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive');
            Route::post('stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');
        });

        Route::middleware('can:counts.manage')->group(function () {
            Route::resource('stock-counts', StockCountController::class)->only(['index', 'store', 'show', 'update']);
        });

        Route::middleware('can:counts.approve')->group(function () {
            Route::post('stock-counts/{stockCount}/approve', [StockCountController::class, 'approve'])->name('stock-counts.approve');
            Route::post('stock-counts/{stockCount}/reject', [StockCountController::class, 'reject'])->name('stock-counts.reject');
        });

        Route::middleware('can:remittances.manage')->group(function () {
            Route::resource('remittances', RemittanceController::class)->only(['index', 'store']);
            Route::get('cheques', [ChequeController::class, 'index'])->name('cheques.index');
            Route::post('cheques/{cheque}/deposit', [ChequeController::class, 'deposit'])->name('cheques.deposit');
            Route::post('cheques/{cheque}/clear', [ChequeController::class, 'clear'])->name('cheques.clear');
            Route::post('cheques/{cheque}/bounce', [ChequeController::class, 'bounce'])->name('cheques.bounce');
        });

        Route::middleware('can:field.use')->prefix('field')->name('field.')->group(function () {
            Route::get('/', [FieldController::class, 'home'])->name('home');
            Route::get('trips/{trip}', [FieldController::class, 'trip'])->name('trips.show');
            Route::post('stops/{stop}/check-in', [FieldController::class, 'checkIn'])->name('stops.check-in');
            Route::get('deliveries/{delivery}', [FieldController::class, 'delivery'])->name('deliveries.show');
            Route::post('deliveries/{delivery}', [FieldController::class, 'completeDelivery'])->name('deliveries.complete');
            Route::get('customers/{customer}/collect', [FieldController::class, 'collect'])->name('collect');
            Route::post('customers/{customer}/collect', [FieldController::class, 'storeCollection'])->name('collect.store');
            Route::get('van-sale', [FieldController::class, 'vanSale'])->name('van-sale');
            Route::post('van-sale', [FieldController::class, 'storeVanSale'])->name('van-sale.store');
        });

        Route::middleware('can:reports.view')->prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('financial', 'financial')->name('financial');
            Route::get('sales', 'sales')->name('sales');
            Route::get('profit-and-loss', 'profitLoss')->name('profit-and-loss');
            Route::get('receivables', 'receivables')->name('receivables');
            Route::get('daily', 'daily')->name('daily');
            Route::get('inventory', 'inventory')->name('inventory');
            Route::get('supplier-prices', 'supplierPrices')->name('supplier-prices');
            Route::get('routes', 'routes')->name('routes');
            Route::get('deliveries', 'deliveries')->name('deliveries');
            Route::get('collections', 'collections')->name('collections');
            Route::get('van-stock', 'vanStock')->name('van-stock');
            Route::get('builder', 'builder')->name('builder');
        });

        Route::middleware('can:attendance.clock')->group(function () {
            Route::get('time-clock', [TimeClockController::class, 'show'])->name('time-clock.show');
            Route::post('time-clock/in', [TimeClockController::class, 'clockIn'])->name('time-clock.in');
            Route::post('time-clock/out', [TimeClockController::class, 'clockOut'])->name('time-clock.out');
        });

        Route::middleware('can:hr.manage')->group(function () {
            Route::resource('employees', EmployeeController::class)->only(['index', 'create', 'store', 'edit', 'update']);
            Route::get('employees/{employee}/certificate', [EmployeeController::class, 'certificate'])->name('employees.certificate');
            Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
            Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
            Route::delete('attendance/{record}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
            Route::get('leaves', [LeaveRequestController::class, 'index'])->name('leaves.index');
            Route::post('leaves', [LeaveRequestController::class, 'store'])->name('leaves.store');
            Route::post('leaves/{leave}/approve', [LeaveRequestController::class, 'approve'])->name('leaves.approve');
            Route::post('leaves/{leave}/reject', [LeaveRequestController::class, 'reject'])->name('leaves.reject');
            Route::post('leaves/{leave}/cancel', [LeaveRequestController::class, 'cancel'])->name('leaves.cancel');
            Route::resource('holidays', HolidayController::class)->only(['index', 'store', 'update', 'destroy']);
        });

        Route::middleware('can:payroll.manage')->group(function () {
            Route::resource('payroll-runs', PayrollRunController::class)->only(['index', 'store', 'show', 'destroy']);
            Route::post('payroll-runs/{payrollRun}/regenerate', [PayrollRunController::class, 'regenerate'])->name('payroll-runs.regenerate');
            Route::post('payroll-runs/{payrollRun}/finalize', [PayrollRunController::class, 'finalize'])->name('payroll-runs.finalize');
            Route::post('payroll-runs/{payrollRun}/reopen', [PayrollRunController::class, 'reopen'])->name('payroll-runs.reopen');
            Route::post('payroll-runs/{payrollRun}/pay', [PayrollRunController::class, 'pay'])->name('payroll-runs.pay');
            Route::get('payroll-runs/{payrollRun}/print', [PayrollRunController::class, 'print'])->name('payroll-runs.print');
            Route::resource('employee-loans', EmployeeLoanController::class)->only(['index', 'store', 'show']);
            Route::post('employee-loans/{employeeLoan}/repay', [EmployeeLoanController::class, 'repay'])->name('employee-loans.repay');
            Route::delete('employee-loans/{employeeLoan}/payments/{payment}', [EmployeeLoanController::class, 'destroyPayment'])->name('employee-loans.payments.destroy');
            Route::post('employee-loans/{employeeLoan}/cancel', [EmployeeLoanController::class, 'cancel'])->name('employee-loans.cancel');
            Route::get('government-remittances', [GovernmentRemittanceController::class, 'index'])->name('government-remittances.index');
            Route::get('tax-certificates', [TaxCertificateController::class, 'index'])->name('tax-certificates.index');
            Route::get('tax-certificates/print', [TaxCertificateController::class, 'print'])->name('tax-certificates.print');
            Route::get('tax-certificates/export', [TaxCertificateController::class, 'export'])->name('tax-certificates.export');
            Route::get('government-remittances/export', [GovernmentRemittanceController::class, 'export'])->name('government-remittances.export');
            Route::post('government-remittances', [GovernmentRemittanceController::class, 'store'])->name('government-remittances.store');
            Route::delete('government-remittances/{governmentRemittance}', [GovernmentRemittanceController::class, 'destroy'])->name('government-remittances.destroy');
            Route::post('payslips/{payslip}/adjustments', [PayslipAdjustmentController::class, 'store'])->name('payslips.adjustments.store');
            Route::delete('payslip-adjustments/{adjustment}', [PayslipAdjustmentController::class, 'destroy'])->name('payslip-adjustments.destroy');
        });

        Route::get('audit-log', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit-log.index');
        Route::get('company-logo', [CompanySettingsController::class, 'logo'])->name('company-logo');

        Route::middleware('can:billing.manage')->group(function () {
            Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
            Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
            Route::get('billing/payments/{payment}/return', [BillingController::class, 'return'])->whereNumber('payment')->name('billing.return');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings/company', [CompanySettingsController::class, 'edit'])->name('settings.company.edit');
            Route::post('settings/company', [CompanySettingsController::class, 'update'])->name('settings.company.update');
            Route::get('settings/business-type', [BusinessTypeController::class, 'edit'])->name('settings.business-type.edit');
            Route::put('settings/business-type', [BusinessTypeController::class, 'update'])->name('settings.business-type.update');
            Route::post('setup-checklist/dismiss', SetupChecklistController::class)->name('setup-checklist.dismiss');
        });

        Route::resource('users', UserController::class)->except(['show', 'destroy'])->middleware('can:users.manage');
        Route::delete('users/{user}/two-factor', [UserController::class, 'disableTwoFactor'])->middleware('can:users.manage')->name('users.two-factor.destroy');
        Route::resource('roles', RoleController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:roles.manage');
    });
});
