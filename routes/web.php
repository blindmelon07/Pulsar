<?php

use App\Http\Controllers\Admin\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\SecurityController as AdminSecurityController;
use App\Http\Controllers\Admin\SignUpRequestController as AdminSignUpRequestController;
use App\Http\Controllers\Admin\TenantController as AdminTenantController;
use App\Http\Controllers\Admin\TwoFactorChallengeController as AdminTwoFactorChallengeController;
use App\Http\Controllers\Central\PayMongoWebhookController;
use App\Http\Controllers\Central\SignUpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Routes
|--------------------------------------------------------------------------
|
| The public site on the central domain(s) from CENTRAL_DOMAINS: sign-up, the PayMongo webhook and the
| super-admin panel at /admin. Each business's app is served on its own subdomain by routes/tenant.php.
| Route names are registered for the first central domain only.
|
*/

foreach (config('tenancy.central_domains') as $index => $domain) {
    Route::domain($domain)->group(function () use ($index): void {
        $name = fn (string $name): string => $index === 0 ? $name : "{$name}.{$index}";

        Route::get('/', [SignUpController::class, 'create'])->name($name('central.home'));
        Route::post('sign-up', [SignUpController::class, 'store'])->middleware('throttle:5,1')->name($name('central.sign-up'));
        Route::get('sign-up/sent', [SignUpController::class, 'sent'])->name($name('central.sign-up.sent'));
        Route::get('sign-up/confirm/{token}', [SignUpController::class, 'confirm'])->middleware('throttle:10,1')->name($name('central.sign-up.confirm'));
        Route::post('find-workspace', [SignUpController::class, 'find'])->middleware('throttle:20,1')->name($name('central.find'));
        Route::redirect('login', '/');
        Route::post('webhooks/paymongo', PayMongoWebhookController::class)->name($name('central.webhooks.paymongo'));

        Route::prefix('admin')->group(function () use ($name): void {
            Route::middleware('guest:super_admin')->group(function () use ($name): void {
                Route::get('login', [AdminLoginController::class, 'create'])->name($name('admin.login'));
                Route::post('login', [AdminLoginController::class, 'store'])->middleware('throttle:10,1')->name($name('admin.login.store'));
                Route::get('two-factor-challenge', [AdminTwoFactorChallengeController::class, 'create'])->name($name('admin.two-factor.challenge'));
                Route::post('two-factor-challenge', [AdminTwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name($name('admin.two-factor.challenge.store'));
            });

            Route::middleware('auth:super_admin')->group(function () use ($name): void {
                Route::post('logout', [AdminLoginController::class, 'destroy'])->name($name('admin.logout'));
                Route::get('security', [AdminSecurityController::class, 'show'])->name($name('admin.security'));
                Route::middleware('throttle:10,1')->group(function () use ($name): void {
                    Route::put('password', [AdminSecurityController::class, 'updatePassword'])->name($name('admin.password.update'));
                    Route::post('two-factor', [AdminSecurityController::class, 'enable'])->name($name('admin.two-factor.store'));
                    Route::post('two-factor/confirm', [AdminSecurityController::class, 'confirm'])->name($name('admin.two-factor.confirm'));
                    Route::delete('two-factor', [AdminSecurityController::class, 'disable'])->name($name('admin.two-factor.destroy'));
                    Route::post('two-factor/recovery-codes', [AdminSecurityController::class, 'regenerateRecoveryCodes'])->name($name('admin.two-factor.recovery-codes'));
                });
                Route::redirect('/', '/admin/tenants');
                Route::get('sign-up-requests', [AdminSignUpRequestController::class, 'index'])->name($name('admin.sign-up-requests.index'));
                Route::post('sign-up-requests/{pendingSignUp}/approve', [AdminSignUpRequestController::class, 'approve'])->name($name('admin.sign-up-requests.approve'));
                Route::delete('sign-up-requests/{pendingSignUp}', [AdminSignUpRequestController::class, 'destroy'])->name($name('admin.sign-up-requests.destroy'));
                Route::get('tenants', [AdminTenantController::class, 'index'])->name($name('admin.tenants.index'));
                Route::get('tenants/{tenant}', [AdminTenantController::class, 'show'])->name($name('admin.tenants.show'));
                Route::put('tenants/{tenant}', [AdminTenantController::class, 'update'])->name($name('admin.tenants.update'));
                Route::post('tenants/{tenant}/payments', [AdminTenantController::class, 'storePayment'])->name($name('admin.tenants.payments.store'));
                Route::post('tenants/{tenant}/suspend', [AdminTenantController::class, 'suspend'])->name($name('admin.tenants.suspend'));
                Route::post('tenants/{tenant}/unsuspend', [AdminTenantController::class, 'unsuspend'])->name($name('admin.tenants.unsuspend'));
                Route::post('tenants/{tenant}/backups', [AdminTenantController::class, 'backup'])->name($name('admin.tenants.backups.store'));
                Route::get('backups/{backup}/download', [AdminTenantController::class, 'downloadBackup'])->name($name('admin.backups.download'));
                Route::delete('tenants/{tenant}', [AdminTenantController::class, 'destroy'])->name($name('admin.tenants.destroy'));
            });
        });
    });
}
