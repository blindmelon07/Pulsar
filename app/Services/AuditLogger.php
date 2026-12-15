<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Writes audit log entries, stamped with the signed-in user and the request's IP, browser and URL. Only a
 * business user (the web guard) is stamped: a super admin setting up a business has no row in its users table.
 */
class AuditLogger
{
    /**
     * Attributes never stored, or stored only as "(changed)".
     */
    private const SECRET = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Attributes left out because they change on every save.
     */
    private const IGNORED = ['created_at', 'updated_at', 'remember_token'];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(string $event, ?Model $subject = null, ?string $description = null, ?array $old = null, ?array $new = null, ?int $userId = null): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => $userId ?? Auth::guard('web')->id(),
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'description' => $description !== null ? mb_substr($description, 0, 255) : null,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 255) ?: null,
            'url' => mb_substr(Request::fullUrl(), 0, 255) ?: null,
        ]);
    }

    /**
     * Record a model's create, update or delete with the attributes that matter.
     *
     * @param  list<string>  $excluded
     */
    public function recordModel(string $event, Model $model, string $description, array $excluded = []): void
    {
        $skip = [...self::IGNORED, ...$excluded];

        [$old, $new] = match ($event) {
            'created' => [null, $this->clean($model->getAttributes(), $skip)],
            'deleted' => [$this->clean($model->getRawOriginal(), $skip), null],
            default => $this->changes($model, $skip),
        };

        if ($event === 'updated' && $new === []) {
            return;
        }

        $this->record($event, $model, $description, $old, $new);
    }

    /**
     * @param  list<string>  $skip
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changes(Model $model, array $skip): array
    {
        $new = $this->clean($model->getChanges(), $skip);
        $old = [];

        foreach (array_keys($new) as $key) {
            $old[$key] = in_array($key, self::SECRET, true) ? '(hidden)' : $model->getRawOriginal($key);
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $skip
     * @return array<string, mixed>
     */
    private function clean(array $attributes, array $skip): array
    {
        $clean = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, $skip, true)) {
                continue;
            }

            $clean[$key] = in_array($key, self::SECRET, true) ? '(changed)' : $value;
        }

        return $clean;
    }
}
