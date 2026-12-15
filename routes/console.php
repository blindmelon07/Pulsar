<?php

use App\Models\AuditLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tenants:run model:prune', ['--option' => ['model='.AuditLog::class]])
    ->daily()
    ->description('Prune old audit log entries in every business database');

Schedule::command('pulsar:subscription-reminders')
    ->dailyAt('08:00')
    ->description('Email business owners about trials and subscriptions that are ending or have ended');
