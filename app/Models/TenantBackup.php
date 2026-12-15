<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A zipped backup of one business (central database). Kept by tenant id without a foreign key, so the final
 * backup survives the business being deleted.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $tenant_name
 * @property string $kind scheduled|manual|final
 * @property string $disk
 * @property string $path
 * @property int $size bytes
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'tenant_name', 'kind', 'disk', 'path', 'size'])]
class TenantBackup extends Model
{
    use CentralConnection;

    public const KIND_SCHEDULED = 'scheduled';

    public const KIND_MANUAL = 'manual';

    public const KIND_FINAL = 'final';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function fileName(): string
    {
        return basename($this->path);
    }
}
