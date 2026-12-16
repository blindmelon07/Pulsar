<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One choice of a modifier group. It can add to the price and use up an ingredient (e.g. extra shot = 0.030 L gin).
 *
 * @property int $id
 * @property int $modifier_group_id
 * @property string $name
 * @property string $price
 * @property int|null $ingredient_id
 * @property string|null $ingredient_quantity per item ordered, in the ingredient's base unit
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['modifier_group_id', 'name', 'price', 'ingredient_id', 'ingredient_quantity', 'position'])]
class ModifierOption extends Model
{
    use Auditable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'ingredient_quantity' => 'decimal:3', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<ModifierGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'ingredient_id')->withTrashed();
    }
}
