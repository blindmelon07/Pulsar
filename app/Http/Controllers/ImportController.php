<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Imports\CustomerImporter;
use App\Services\Imports\Importer;
use App\Services\Imports\ProductImporter;
use App\Services\Imports\SupplierImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Bulk import of products, customers and suppliers from CSV files (Excel: "Save as" > "CSV UTF-8").
 */
class ImportController extends Controller
{
    public const TYPES = ['products', 'customers', 'suppliers'];

    /**
     * @var array<string, array{importer: class-string<Importer>, permission: string, module: Module|null, label: string, index: string}>
     */
    private const DEFINITIONS = [
        'products' => ['importer' => ProductImporter::class, 'permission' => 'products.manage', 'module' => null, 'label' => 'Products', 'index' => 'products.index'],
        'customers' => ['importer' => CustomerImporter::class, 'permission' => 'customers.manage', 'module' => null, 'label' => 'Customers', 'index' => 'customers.index'],
        'suppliers' => ['importer' => SupplierImporter::class, 'permission' => 'suppliers.manage', 'module' => Module::Purchasing, 'label' => 'Suppliers', 'index' => 'suppliers.index'],
    ];

    public function show(Request $request, string $type): Response
    {
        $definition = $this->authorizeType($type);

        return Inertia::render('imports/show', [
            'type' => $type,
            'label' => $definition['label'],
            'columns' => app($definition['importer'])->columns(),
            'types' => collect(self::TYPES)
                ->filter(fn (string $candidate): bool => $this->allows($request, $candidate))
                ->map(fn (string $candidate): array => ['value' => $candidate, 'label' => self::DEFINITIONS[$candidate]['label']])
                ->values(),
            'warehouses' => $type === 'products'
                ? Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                : [],
            'indexUrl' => route($definition['index']),
        ]);
    }

    public function template(string $type): HttpResponse
    {
        $definition = $this->authorizeType($type);

        return response(app($definition['importer'])->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"pulsar-{$type}-template.csv\"",
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $definition = $this->authorizeType($type);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,txt', 'mimetypes:text/plain,text/csv,application/csv'],
            'update_existing' => ['boolean'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
        ], ['file.extensions' => 'Upload a .csv file. In Excel, use "Save as" and choose "CSV UTF-8".']);

        try {
            $result = app($definition['importer'])->import(
                $request->file('file')->getRealPath(),
                ['update_existing' => $request->boolean('update_existing', true), 'warehouse_id' => $validated['warehouse_id'] ?? null],
                $request->user(),
            );
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        if ($result['counts'] === null) {
            $count = count($result['errors']);

            throw ValidationException::withMessages([
                'file' => 'Nothing was imported. Fix the problem'.($count === 1 ? '' : 's').' below and upload the file again.',
                ...collect($result['errors'])->mapWithKeys(fn (string $error, int $index): array => ["rows.{$index}" => $error])->all(),
            ]);
        }

        $counts = $result['counts'];
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$definition['label']} imported: {$counts['created']} added, {$counts['updated']} updated"
            .($counts['skipped'] > 0 ? ", {$counts['skipped']} skipped" : '').'.']);

        return redirect()->route($definition['index']);
    }

    /**
     * @return array{importer: class-string<Importer>, permission: string, module: Module|null, label: string, index: string}
     */
    private function authorizeType(string $type): array
    {
        $definition = self::DEFINITIONS[$type] ?? abort(404);
        Gate::authorize($definition['permission']);

        /** @var Tenant $tenant */
        $tenant = tenant();
        abort_if($definition['module'] !== null && ! $tenant->hasModule($definition['module']), 403, "{$definition['module']?->label()} is not included in your plan.");

        return $definition;
    }

    private function allows(Request $request, string $type): bool
    {
        $definition = self::DEFINITIONS[$type];
        /** @var Tenant $tenant */
        $tenant = tenant();

        return $request->user()?->can($definition['permission']) === true
            && ($definition['module'] === null || $tenant->hasModule($definition['module']));
    }
}
