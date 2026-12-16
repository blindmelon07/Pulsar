<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A table or bar seat. It holds at most one open order at a time.
 *
 * @property int $id
 * @property string $name
 * @property string|null $area e.g. Main hall, Terrace, Bar
 * @property int $seats
 * @property bool $is_active
 * @property-read DiningOrder|null $openOrder
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'area', 'seats', 'is_active'])]
class DiningTable extends Model
{
    use Auditable;

    /** @use HasFactory<DiningTableFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['seats' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<DiningOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(DiningOrder::class);
    }

    /**
     * @return HasOne<DiningOrder, $this>
     */
    public function openOrder(): HasOne
    {
        return $this->hasOne(DiningOrder::class)->where('status', 'open');
    }
}
