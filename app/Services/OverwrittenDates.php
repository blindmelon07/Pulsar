<?php

namespace App\Services;

use App\Enums\VoidRequestStatus;
use App\Models\AuditLog;
use App\Models\DateChangeRequest;
use App\Models\Payment;
use App\Models\RegisterSession;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds and repairs dates that MySQL/MariaDB overwrote whenever their row was edited (an implicit ON UPDATE
 * CURRENT_TIMESTAMP, removed by the stop_dates_changing_on_update migration).
 *
 * The audit log holds the date each record was created with and every deliberate change to it, so the last logged
 * value is the right one. Records without one fall back to their creation time, but only when that is safe: not
 * for offline sales or approved date changes, whose dates differ from it for good reason.
 *
 * @phpstan-type WrongDate array{model: class-string<Model>, id: int, label: string, column: string, current: string, correct: string|null, source: string}
 */
class OverwrittenDates
{
    /**
     * @var array<class-string<Model>, string>
     */
    private const COLUMNS = [
        Sale::class => 'sold_at',
        Payment::class => 'paid_at',
        RegisterSession::class => 'opened_at',
        DateChangeRequest::class => 'current_sold_at',
    ];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Whether the database still overwrites these dates, so a repair would not last.
     */
    public function stillHappening(): bool
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        foreach (self::COLUMNS as $model => $column) {
            $exists = DB::table('information_schema.columns')
                ->where('table_schema', $connection->getDatabaseName())
                ->where('table_name', (new $model)->getTable())
                ->where('column_name', $column)
                ->where('extra', 'like', '%on update%')
                ->exists();

            if ($exists) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every wrong date of the current business. A null "correct" means it looks wrong but has to be checked by hand.
     *
     * @return list<WrongDate>
     */
    public function find(): array
    {
        $wrong = [];

        foreach (self::COLUMNS as $model => $column) {
            $model::query()->toBase()->select($this->columnsToRead($model, $column))->chunkById(500, function (Collection $rows) use ($model, $column, &$wrong): void {
                $logged = $this->loggedDates($model, $column, $rows->pluck('id')->all());
                $unsafe = $this->withoutSafeFallback($model, $rows);

                foreach ($rows as $row) {
                    $current = CarbonImmutable::parse($row->{$column});
                    $original = $logged[$row->id] ?? null;

                    if ($original !== null) {
                        if ($current->equalTo($original)) {
                            continue;
                        }

                        $correct = $original->toDateTimeString();
                        $source = 'audit log';
                    } else {
                        $createdAt = $row->created_at === null ? null : CarbonImmutable::parse($row->created_at);

                        if ($createdAt === null || $current->lessThanOrEqualTo($createdAt->addMinutes(5))) {
                            continue;
                        }

                        $isUnsafe = isset($unsafe[$row->id]);
                        $correct = $isUnsafe ? null : $createdAt->toDateTimeString();
                        $source = $isUnsafe ? 'check by hand' : 'creation time';
                    }

                    $wrong[] = [
                        'model' => $model,
                        'id' => (int) $row->id,
                        'label' => $this->label($model, $row),
                        'column' => $column,
                        'current' => $current->toDateTimeString(),
                        'correct' => $correct,
                        'source' => $source,
                    ];
                }
            });
        }

        return $wrong;
    }

    /**
     * Put the right dates back, logging each one. A record changed since it was listed is left alone.
     *
     * @param  list<WrongDate>  $dates
     */
    public function repair(array $dates): int
    {
        return DB::transaction(function () use ($dates): int {
            $repaired = 0;

            foreach ($dates as $date) {
                if ($date['correct'] === null) {
                    continue;
                }

                $updated = $date['model']::query()->toBase()
                    ->where('id', $date['id'])
                    ->where($date['column'], $date['current'])
                    ->update([$date['column'] => $date['correct']]);

                if ($updated === 0) {
                    continue;
                }

                $this->audit->record(
                    'updated',
                    $date['model']::query()->findOrFail($date['id']),
                    "{$date['label']}: overwritten date repaired",
                    [$date['column'] => $date['current']],
                    [$date['column'] => $date['correct']],
                );
                $repaired++;
            }

            return $repaired;
        });
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<string>
     */
    private function columnsToRead(string $model, string $column): array
    {
        return ['id', $column, 'created_at', ...match ($model) {
            Sale::class => ['number', 'client_uuid'],
            Payment::class => ['payable_type', 'payable_id'],
            default => [],
        }];
    }

    /**
     * The last value of the date that the app itself saved, by record id.
     *
     * @param  class-string<Model>  $model
     * @param  array<int, int>  $ids
     * @return array<int, CarbonImmutable>
     */
    private function loggedDates(string $model, string $column, array $ids): array
    {
        $dates = [];

        AuditLog::query()
            ->where('auditable_type', (new $model)->getMorphClass())
            ->whereIn('auditable_id', $ids)
            ->whereIn('event', ['created', 'updated'])
            ->whereNotNull("new_values->{$column}")
            ->orderBy('id')
            ->get(['id', 'auditable_id', 'new_values'])
            ->each(function (AuditLog $log) use ($column, &$dates): void {
                $dates[(int) $log->auditable_id] = CarbonImmutable::parse($log->new_values[$column]);
            });

        return $dates;
    }

    /**
     * Records whose date can rightly differ from their creation time, keyed by id.
     *
     * @param  class-string<Model>  $model
     * @param  Collection<int, \stdClass>  $rows
     * @return array<int, int>
     */
    private function withoutSafeFallback(string $model, Collection $rows): array
    {
        $ids = match ($model) {
            Sale::class => [
                ...$rows->whereNotNull('client_uuid')->pluck('id'),
                ...DateChangeRequest::query()->whereIn('sale_id', $rows->pluck('id'))->where('status', VoidRequestStatus::Approved)->pluck('sale_id'),
            ],
            Payment::class => $this->paymentsOfOfflineSales($rows),
            DateChangeRequest::class => $rows->pluck('id')->all(),
            default => [],
        };

        return array_flip($ids);
    }

    /**
     * @param  Collection<int, \stdClass>  $payments
     * @return array<int, int>
     */
    private function paymentsOfOfflineSales(Collection $payments): array
    {
        $saleType = (new Sale)->getMorphClass();
        $offline = Sale::query()
            ->whereIn('id', $payments->where('payable_type', $saleType)->pluck('payable_id'))
            ->whereNotNull('client_uuid')
            ->pluck('id')
            ->all();

        return $payments->where('payable_type', $saleType)->whereIn('payable_id', $offline)->pluck('id')->all();
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function label(string $model, \stdClass $row): string
    {
        return match ($model) {
            Sale::class => "Sale {$row->number}",
            Payment::class => "Payment #{$row->id}",
            RegisterSession::class => "Register session #{$row->id}",
            default => "Date change request #{$row->id}",
        };
    }
}
