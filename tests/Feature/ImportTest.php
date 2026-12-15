<?php

use App\Enums\Plan;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\StockLedger;
use Illuminate\Http\UploadedFile;

function csvUpload(string $contents, string $name = 'import.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
    Unit::factory()->create(['name' => 'Piece', 'abbreviation' => 'pc']);
    $this->warehouse = Warehouse::factory()->create();
});

it('creates products with categories and opening stock, and updates existing SKUs', function () {
    $existing = Product::factory()->create(['sku' => 'OLD-1', 'name' => 'Old name']);
    $csv = "\u{FEFF}SKU,Name,Barcode,Category,Unit,Cost,Price,Opening Stock\n"
        ."NEW-1,Coke 1.5L,4801981116041,Beverages,pc,\"1,062.50\",₱75.00,120\n"
        ."\n"
        ."OLD-1,New name,,Beverages,Piece,10,12,50\n";

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'products'), ['file' => csvUpload($csv), 'warehouse_id' => $this->warehouse->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('products.index'));

    $product = Product::query()->where('sku', 'NEW-1')->firstOrFail();
    expect($product->name)->toBe('Coke 1.5L')
        ->and((float) $product->cost)->toBe(1062.5)
        ->and((float) $product->price)->toBe(75.0)
        ->and($product->category_id)->toBe(Category::query()->where('name', 'Beverages')->value('id'))
        ->and((float) app(StockLedger::class)->onHand($this->warehouse, $product))->toBe(120.0)
        ->and($existing->fresh()->name)->toBe('New name')
        ->and((float) app(StockLedger::class)->onHand($this->warehouse, $existing))->toBe(0.0)
        ->and(Category::query()->where('name', 'Beverages')->count())->toBe(1);
});

it('imports nothing and lists every problem by line when any row is invalid', function () {
    Product::factory()->create(['sku' => 'TAKEN', 'barcode' => '111']);
    $csv = "sku,name,unit,cost,price,barcode\n"
        ."A-1,Good row,pc,1,2,\n"
        ."A-2,Bad unit,box,1,2,\n"
        ."A-1,Duplicate,pc,1,2,\n"
        .",No sku,pc,abc,2,\n"
        ."A-3,Stolen barcode,pc,1,2,111\n";

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'products'), ['file' => csvUpload($csv)])
        ->assertSessionHasErrors(['file', 'rows.0', 'rows.1', 'rows.2', 'rows.3']);

    $errors = collect(session('errors')->getBag('default')->getMessages())->except('file')->flatten()->implode(' ');
    expect($errors)->toContain('Line 3', 'Unknown unit "box"', 'Line 4', 'also on line 2', 'Line 5', 'Line 6', 'already belongs to SKU TAKEN')
        ->and(Product::query()->count())->toBe(1);
});

it('requires a warehouse when new products have opening stock', function () {
    $this->actingAs($this->admin)
        ->post(route('imports.store', 'products'), ['file' => csvUpload("sku,name,cost,price,opening_stock\nA-1,Item,1,2,5\n")])
        ->assertSessionHasErrors('rows.0');

    expect(Product::query()->count())->toBe(0);
});

it('rejects files missing required columns', function () {
    $this->actingAs($this->admin)
        ->post(route('imports.store', 'products'), ['file' => csvUpload("sku;name\nA-1;Item\n")])
        ->assertSessionHasErrors('file');
});

it('skips existing records when updating is turned off', function () {
    Customer::factory()->create(['code' => 'C-0001', 'name' => 'Keep me']);

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'customers'), [
            'file' => csvUpload("code,name\nC-0001,Changed\n,Brand new\n"),
            'update_existing' => '0',
        ])
        ->assertSessionHasNoErrors();

    expect(Customer::query()->where('code', 'C-0001')->value('name'))->toBe('Keep me')
        ->and(Customer::query()->where('name', 'Brand new')->exists())->toBeTrue();
});

it('matches customers by code, then by name, and gives new ones the next code', function () {
    Customer::factory()->create(['code' => 'C-0007', 'name' => 'By code']);
    Customer::factory()->create(['code' => 'C-0008', 'name' => 'Same Name Store']);
    $csv = "code,name,phone,payment_terms_days,credit_limit,is_active\n"
        ."C-0007,Renamed,0917,30,\"50,000\",yes\n"
        .",Same Name Store,0918,,,no\n"
        .",New Store,,,,\n";

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'customers'), ['file' => csvUpload($csv)])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('customers.index'));

    expect(Customer::query()->count())->toBe(3)
        ->and(Customer::query()->where('code', 'C-0007')->first())
        ->name->toBe('Renamed')->payment_terms_days->toBe(30)
        ->and((float) Customer::query()->where('code', 'C-0007')->value('credit_limit'))->toBe(50_000.0)
        ->and(Customer::query()->where('code', 'C-0008')->value('is_active'))->toBeFalsy()
        ->and(Customer::query()->where('name', 'New Store')->value('code'))->toStartWith('C-');
});

it('imports suppliers only on plans with purchasing', function () {
    tenant()->update(['plan' => Plan::Basic, 'paid_until' => now()->addMonth()]);

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'suppliers'), ['file' => csvUpload("name\nAcme Trading\n")])
        ->assertForbidden();

    tenant()->update(['plan' => Plan::Business]);

    $this->actingAs($this->admin)
        ->post(route('imports.store', 'suppliers'), ['file' => csvUpload("name\nAcme Trading\n")])
        ->assertRedirect(route('suppliers.index'));

    expect(Supplier::query()->where('name', 'Acme Trading')->value('code'))->toStartWith('S-');
});

it('only offers the imports the user may manage', function () {
    $cashier = userWithRole(Role::Cashier);

    $this->actingAs($cashier)->get(route('imports.show', 'products'))->assertForbidden();
    $this->actingAs($cashier)->post(route('imports.store', 'products'), ['file' => csvUpload("sku\n")])->assertForbidden();
    $this->actingAs($cashier)->get(route('imports.show', 'customers'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('imports/show')
            ->where('types', [['value' => 'customers', 'label' => 'Customers']])
            ->where('warehouses', []));
});

it('downloads a template with the column headers', function () {
    $response = $this->actingAs($this->admin)->get(route('imports.template', 'products'))->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('pulsar-products-template.csv')
        ->and($response->getContent())->toStartWith("\u{FEFF}sku,name,barcode,category,unit,cost,price");
});
