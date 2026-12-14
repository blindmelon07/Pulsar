<?php

use App\Http\Controllers\Central\SignUpController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Routes
|--------------------------------------------------------------------------
|
| The public site on the central domain(s) from CENTRAL_DOMAINS. Each business's app is served on its own
| subdomain by routes/tenant.php. Route names are registered for the first central domain only.
|
*/

foreach (config('tenancy.central_domains') as $index => $domain) {
    Route::domain($domain)->group(function () use ($index): void {
        $name = fn (string $name): string => $index === 0 ? $name : "{$name}.{$index}";

        Route::get('/', [SignUpController::class, 'create'])->name($name('central.home'));
        Route::post('sign-up', [SignUpController::class, 'store'])->middleware('throttle:5,1')->name($name('central.sign-up'));
        Route::post('find-workspace', [SignUpController::class, 'find'])->middleware('throttle:20,1')->name($name('central.find'));
    });
}
