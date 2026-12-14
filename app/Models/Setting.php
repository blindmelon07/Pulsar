<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One application setting edited in the app, such as a company detail. Read through App\Services\CompanySettings.
 *
 * @property int $id
 * @property string $key dot-separated, e.g. company.tin
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use Auditable;

    public function auditLabel(): string
    {
        return (string) $this->getAttribute('key');
    }
}
