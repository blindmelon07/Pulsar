<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Unit of measure, e.g. Piece (pc), Box (box), Kilogram (kg).
 *
 * @property int $id
 * @property string $name
 * @property string $abbreviation
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'abbreviation'])]
class Unit extends Model
{
    use Auditable;

    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /**
     * Products that use this as their base unit.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }
}
