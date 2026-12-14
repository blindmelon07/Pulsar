<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Logs every create, update and delete of the model to the audit log.
 * Bulk query-builder updates do not fire model events and are not logged.
 *
 * Override auditLabel() to describe the record, and auditExclude() to leave noisy columns out.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::registerModelEvent($event, function (Model $model) use ($event): void {
                /** @var Model&Auditable $model */
                app(AuditLogger::class)->recordModel($event, $model, $model->auditLabel(), $model->auditExclude());
            });
        }
    }

    /**
     * A human-readable name for the record: its document number, code or name.
     */
    public function auditLabel(): string
    {
        $attributes = $this->getAttributes();

        foreach (['number', 'code', 'plate_number', 'sku', 'name', 'email'] as $attribute) {
            $value = $attributes[$attribute] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '#'.$this->getKey();
    }

    /**
     * Columns not worth logging for this model.
     *
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return [];
    }
}
