<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\Agent;
use App\Models\AgentTarget;
use App\Models\AttendanceRecord;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\DateChangeRequest;
use App\Models\Delivery;
use App\Models\DeliveryRoute;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FuelLog;
use App\Models\GoodsReceipt;
use App\Models\GovernmentRemittance;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\MaintenanceSchedule;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\PayslipAdjustment;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\RecipeItem;
use App\Models\RegisterCashMovement;
use App\Models\RegisterSession;
use App\Models\RegisterSessionCorrection;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierProductPrice;
use App\Models\Tenant;
use App\Models\Territory;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleServiceLog;
use App\Models\VoidRequest;
use App\Models\Warehouse;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role as SpatieRole;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuditing();
    }

    /**
     * Sign-ins, failed sign-ins and sign-outs go to the audit log; model changes are logged by the Auditable trait.
     */
    protected function configureAuditing(): void
    {
        // Only business users (web guard) are audited; super admins sign in on the central domain.
        Event::listen(Login::class, fn (Login $event) => $event->guard === 'web'
            ? app(AuditLogger::class)->record('login', $event->user instanceof Model ? $event->user : null, 'Signed in', userId: (int) $event->user->getAuthIdentifier())
            : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->guard === 'web' && $event->user !== null
            ? app(AuditLogger::class)->record('logout', $event->user instanceof Model ? $event->user : null, 'Signed out', userId: (int) $event->user->getAuthIdentifier())
            : null);
        Event::listen(Failed::class, fn (Failed $event) => $event->guard === 'web'
            ? app(AuditLogger::class)->record(
                'login_failed',
                null,
                'Failed sign-in for '.mb_substr((string) ($event->credentials['email'] ?? 'unknown'), 0, 200),
                userId: $event->user !== null ? (int) $event->user->getAuthIdentifier() : null,
            )
            : null);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            if (! $model instanceof Tenant) {
                throw new LazyLoadingViolationException($model, $relation);
            }
        });

        Relation::enforceMorphMap([
            'user' => User::class,
            'sale' => Sale::class,
            'sale_return' => SaleReturn::class,
            'quotation' => Quotation::class,
            'purchase_order' => PurchaseOrder::class,
            'goods_receipt' => GoodsReceipt::class,
            'stock_transfer' => StockTransfer::class,
            'stock_count' => StockCount::class,
            'delivery' => Delivery::class,
            'payment' => Payment::class,
            'void_request' => VoidRequest::class,
            'date_change_request' => DateChangeRequest::class,
            'register_session_correction' => RegisterSessionCorrection::class,
            'product' => Product::class,
            'product_unit' => ProductUnit::class,
            'category' => Category::class,
            'unit' => Unit::class,
            'customer' => Customer::class,
            'supplier' => Supplier::class,
            'supplier_payment' => SupplierPayment::class,
            'supplier_product_price' => SupplierProductPrice::class,
            'warehouse' => Warehouse::class,
            'expense' => Expense::class,
            'expense_category' => ExpenseCategory::class,
            'cash_register' => CashRegister::class,
            'register_session' => RegisterSession::class,
            'register_cash_movement' => RegisterCashMovement::class,
            'cheque' => Cheque::class,
            'remittance' => Remittance::class,
            'trip' => Trip::class,
            'agent' => Agent::class,
            'agent_target' => AgentTarget::class,
            'territory' => Territory::class,
            'delivery_route' => DeliveryRoute::class,
            'vehicle' => Vehicle::class,
            'maintenance_schedule' => MaintenanceSchedule::class,
            'vehicle_service_log' => VehicleServiceLog::class,
            'fuel_log' => FuelLog::class,
            'employee' => Employee::class,
            'attendance_record' => AttendanceRecord::class,
            'leave_request' => LeaveRequest::class,
            'holiday' => Holiday::class,
            'payroll_run' => PayrollRun::class,
            'payslip_adjustment' => PayslipAdjustment::class,
            'employee_loan' => EmployeeLoan::class,
            'employee_loan_payment' => EmployeeLoanPayment::class,
            'government_remittance' => GovernmentRemittance::class,
            'recipe_item' => RecipeItem::class,
            'modifier_group' => ModifierGroup::class,
            'modifier_option' => ModifierOption::class,
            'dining_table' => DiningTable::class,
            'dining_order' => DiningOrder::class,
            'setting' => Setting::class,
            'role' => SpatieRole::class,
        ]);

        Gate::before(fn (User $user): ?bool => $user->hasRole(Role::Admin->value) ? true : null);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
