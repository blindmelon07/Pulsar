<?php

namespace App\Services\Imports;

use App\Enums\StockMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockLedger;
use Illuminate\Support\Collection;

/**
 * Products by SKU: new SKUs are created (with opening stock in the chosen warehouse), existing SKUs are updated
 * unless `update_existing` is off. Categories are created when missing; units must already exist.
 */
class ProductImporter extends Importer
{
    public function __construct(private StockLedger $ledger) {}

    public function columns(): array
    {
        return [
            ['name' => 'sku', 'required' => true, 'example' => 'PRD-0001', 'help' => 'Your item code. An existing SKU updates that product.'],
            ['name' => 'name', 'required' => true, 'example' => 'Coke 1.5L', 'help' => 'Product name.'],
            ['name' => 'barcode', 'required' => false, 'example' => '4801981116041', 'help' => 'Optional. Must be unique.'],
            ['name' => 'category', 'required' => false, 'example' => 'Beverages', 'help' => 'Category name. Created if it does not exist.'],
            ['name' => 'unit', 'required' => false, 'example' => 'pc', 'help' => 'Base unit name or abbreviation (from Units). Default: pc.'],
            ['name' => 'cost', 'required' => true, 'example' => '62.50', 'help' => 'Cost per base unit.'],
            ['name' => 'price', 'required' => true, 'example' => '75.00', 'help' => 'Selling price per base unit.'],
            ['name' => 'reorder_level', 'required' => false, 'example' => '24', 'help' => 'Low-stock warning level. Default: 0.'],
            ['name' => 'opening_stock', 'required' => false, 'example' => '120', 'help' => 'Starting quantity, for new products only.'],
            ['name' => 'is_active', 'required' => false, 'example' => 'yes', 'help' => 'yes or no. Default: yes.'],
            ['name' => 'description', 'required' => false, 'example' => '', 'help' => 'Optional notes.'],
        ];
    }

    protected function normalize(array $row): array
    {
        return [
            'sku' => trim($row['sku'] ?? ''),
            'name' => trim($row['name'] ?? ''),
            'barcode' => self::nullable($row['barcode'] ?? null),
            'category' => self::nullable($row['category'] ?? null),
            'unit' => strtolower(self::nullable($row['unit'] ?? null) ?? 'pc'),
            'cost' => self::money($row['cost'] ?? null, ''),
            'price' => self::money($row['price'] ?? null, ''),
            'reorder_level' => self::money($row['reorder_level'] ?? null),
            'opening_stock' => self::money($row['opening_stock'] ?? null),
            'is_active' => self::boolean($row['is_active'] ?? null),
            'description' => self::nullable($row['description'] ?? null),
        ];
    }

    protected function rules(array $row): array
    {
        return [
            'sku' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'category' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string'],
            'cost' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'reorder_level' => ['numeric', 'min:0'],
            'opening_stock' => ['numeric', 'min:0', 'max:999999999'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function crossCheck(array $rows, array $options): array
    {
        $problems = [];
        $units = $this->units();
        $skusSeen = [];
        $barcodesSeen = [];
        $barcodeOwners = Product::query()->whereNotNull('barcode')->pluck('sku', 'barcode');
        $existingSkus = Product::query()->pluck('sku')->flip();
        $needsWarehouse = false;

        foreach ($rows as $line => $row) {
            $sku = strtolower((string) $row['sku']);

            if ($sku !== '' && isset($skusSeen[$sku])) {
                $problems[$line][] = "SKU {$row['sku']} is also on line {$skusSeen[$sku]}.";
            }
            $skusSeen[$sku] ??= $line;

            if (! $units->has((string) $row['unit'])) {
                $problems[$line][] = "Unknown unit \"{$row['unit']}\". Use one of: ".$units->keys()->unique()->implode(', ').'.';
            }

            if ($row['barcode'] !== null) {
                $owner = $barcodeOwners[$row['barcode']] ?? null;
                if ($owner !== null && strcasecmp($owner, (string) $row['sku']) !== 0) {
                    $problems[$line][] = "Barcode {$row['barcode']} already belongs to SKU {$owner}.";
                }
                if (isset($barcodesSeen[$row['barcode']])) {
                    $problems[$line][] = "Barcode {$row['barcode']} is also on line {$barcodesSeen[$row['barcode']]}.";
                }
                $barcodesSeen[$row['barcode']] ??= $line;
            }

            if (is_numeric($row['opening_stock']) && (float) $row['opening_stock'] > 0 && ! $existingSkus->has($row['sku'])) {
                $needsWarehouse = true;
            }
        }

        if ($needsWarehouse && empty($options['warehouse_id'])) {
            $problems[1][] = 'Choose the warehouse that receives the opening stock.';
        }

        return $problems;
    }

    protected function save(array $rows, array $options, ?User $user): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $units = $this->units();
        $categories = Category::query()->get()->keyBy(fn (Category $category): string => mb_strtolower($category->name));
        $warehouse = empty($options['warehouse_id']) ? null : Warehouse::query()->findOrFail($options['warehouse_id']);
        $updateExisting = (bool) ($options['update_existing'] ?? true);

        foreach ($rows as $row) {
            $categoryId = null;
            if ($row['category'] !== null) {
                $key = mb_strtolower($row['category']);
                $categories[$key] ??= Category::query()->create(['name' => $row['category']]);
                $categoryId = $categories[$key]->id;
            }

            $attributes = [
                'name' => $row['name'],
                'barcode' => $row['barcode'],
                'category_id' => $categoryId,
                'unit_id' => $units[$row['unit']]->id,
                'cost' => $row['cost'],
                'price' => $row['price'],
                'reorder_level' => $row['reorder_level'],
                'is_active' => $row['is_active'],
                'description' => $row['description'],
            ];

            $product = Product::query()->where('sku', $row['sku'])->first();

            if ($product !== null) {
                if ($updateExisting) {
                    $product->update($attributes);
                    $counts['updated']++;
                } else {
                    $counts['skipped']++;
                }

                continue;
            }

            $product = Product::query()->create(['sku' => $row['sku'], ...$attributes]);
            $counts['created']++;

            if ($warehouse !== null && (float) $row['opening_stock'] > 0) {
                $this->ledger->record($warehouse, $product, StockMovementType::OpeningBalance, $row['opening_stock'], 'CSV import', $user, unitCost: $row['cost']);
            }
        }

        return $counts;
    }

    /**
     * Units by lower-case abbreviation and name.
     *
     * @return Collection<string, Unit>
     */
    private function units(): Collection
    {
        $units = Unit::query()->get();

        return $units->toBase()->keyBy(fn (Unit $unit): string => strtolower($unit->name))
            ->merge($units->toBase()->keyBy(fn (Unit $unit): string => strtolower($unit->abbreviation)));
    }
}
