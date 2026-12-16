<?php

namespace App\Models;

use App\Enums\KitchenStation;
use App\Models\Concerns\Auditable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sku
 * @property string|null $barcode
 * @property string $name
 * @property string|null $description
 * @property int|null $category_id
 * @property int $unit_id
 * @property string $cost
 * @property string $price
 * @property string $reorder_level
 * @property bool $is_active
 * @property bool $track_stock false for things that are never counted, e.g. a service or a dish without a recipe
 * @property bool $show_on_menu offered on the restaurant order screen
 * @property KitchenStation|null $kitchen_station
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['sku', 'barcode', 'name', 'description', 'category_id', 'unit_id', 'cost', 'price', 'reorder_level', 'is_active', 'track_stock', 'show_on_menu', 'kitchen_station'])]
class Product extends Model
{
    use Auditable;

    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'price' => 'decimal:2',
            'reorder_level' => 'decimal:3',
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
            'show_on_menu' => 'boolean',
            'kitchen_station' => KitchenStation::class,
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * The base unit that stock quantities are counted in.
     *
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Alternate selling units with their own price.
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /**
     * @return HasMany<WarehouseStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    /**
     * Ingredients of a product made to order. When set, selling it deducts these instead of the product itself.
     *
     * @return HasMany<RecipeItem, $this>
     */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    /**
     * @return BelongsToMany<ModifierGroup, $this>
     */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class)->orderBy('name');
    }

    /**
     * Last cost charged by each supplier.
     *
     * @return HasMany<SupplierProductPrice, $this>
     */
    public function supplierPrices(): HasMany
    {
        return $this->hasMany(SupplierProductPrice::class);
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $query->when($term, fn (Builder $query, string $term) => $query->where(
            fn (Builder $query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhere('barcode', $term),
        ));
    }
}
