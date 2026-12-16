<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\OverwrittenDates;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * @phpstan-import-type WrongDate from OverwrittenDates
 */
#[Signature('pulsar:repair-dates {--tenant=* : Only these businesses (default: all)} {--apply : Offer to correct the dates after listing them}')]
#[Description('List sale, payment and register dates that the database overwrote, and correct them with --apply')]
class RepairOverwrittenDates extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $tenantIds = (array) $this->option('tenant');
        $tenants = Tenant::query()
            ->when($tenantIds !== [], fn ($query) => $query->whereKey($tenantIds))
            ->orderBy('id')
            ->get();

        if ($tenants->isEmpty()) {
            $this->error('No such business.');

            return self::FAILURE;
        }

        $succeeded = true;

        foreach ($tenants as $tenant) {
            $succeeded = $tenant->run(fn (): bool => $this->check($tenant, app(OverwrittenDates::class))) && $succeeded;
        }

        return $succeeded ? self::SUCCESS : self::FAILURE;
    }

    private function check(Tenant $tenant, OverwrittenDates $dates): bool
    {
        $wrong = $dates->find();

        if ($wrong === []) {
            $this->info("{$tenant->id}: no wrong dates.");

            return true;
        }

        $timezone = (string) config('app.schedule_timezone');
        $repairable = count(array_filter($wrong, fn (array $date): bool => $date['correct'] !== null));
        $toCheck = count($wrong) - $repairable;

        $this->newLine();
        $this->info("{$tenant->id}: ".count($wrong)." wrong date(s), times in {$timezone}");
        $this->table(['Record', 'Date now', 'Correct date', 'Taken from'], array_map(fn (array $date): array => [
            $date['label'],
            $this->localTime($date['current'], $timezone),
            $date['correct'] === null ? '?' : $this->localTime($date['correct'], $timezone),
            $date['source'],
        ], $wrong));

        if ($toCheck > 0) {
            $this->warn("{$toCheck} have no reliable original date and will not be changed. Check them by hand.");
        }

        if (! $this->option('apply')) {
            $this->line('Nothing was changed. Add --apply to correct them.');

            return true;
        }

        if ($dates->stillHappening()) {
            $this->error("{$tenant->id}: the database still overwrites these dates. Run \"php artisan tenants:migrate\" first.");

            return false;
        }

        if ($repairable === 0 || ! $this->confirm("Correct {$repairable} date(s) of {$tenant->id}?")) {
            $this->line('Nothing was changed.');

            return true;
        }

        $this->info($dates->repair($wrong).' date(s) corrected.');

        return true;
    }

    private function localTime(string $date, string $timezone): string
    {
        return CarbonImmutable::parse($date)->setTimezone($timezone)->format('Y-m-d H:i:s');
    }
}
