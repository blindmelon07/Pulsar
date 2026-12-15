<?php

namespace App\Services\Imports;

use App\Models\User;
use App\Services\CodeGenerator;
use Illuminate\Database\Eloquent\Model;

/**
 * Customers or suppliers. A row with a known code updates that record; a row without a code updates the record
 * with the same name, if any; everything else is created (with the next code when none is given).
 */
abstract class PartyImporter extends Importer
{
    public function __construct(protected CodeGenerator $codes) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    abstract protected function codePrefix(): string;

    /**
     * Extra columns for this kind of party.
     *
     * @return list<array{name: string, required: bool, example: string, help: string}>
     */
    protected function extraColumns(): array
    {
        return [];
    }

    public function columns(): array
    {
        return [
            ['name' => 'code', 'required' => false, 'example' => '', 'help' => 'Optional. An existing code updates that record; blank creates a new code.'],
            ['name' => 'name', 'required' => true, 'example' => 'Dela Cruz Sari-Sari Store', 'help' => 'Without a code, an existing record with the same name is updated.'],
            ['name' => 'contact_person', 'required' => false, 'example' => 'Juan Dela Cruz', 'help' => ''],
            ['name' => 'phone', 'required' => false, 'example' => '0917 123 4567', 'help' => ''],
            ['name' => 'email', 'required' => false, 'example' => '', 'help' => ''],
            ['name' => 'address', 'required' => false, 'example' => '12 Rizal St., Quezon City', 'help' => ''],
            ['name' => 'tin', 'required' => false, 'example' => '', 'help' => ''],
            ['name' => 'payment_terms_days', 'required' => false, 'example' => '30', 'help' => 'Days to pay. Default: 0 (cash).'],
            ...$this->extraColumns(),
            ['name' => 'notes', 'required' => false, 'example' => '', 'help' => ''],
            ['name' => 'is_active', 'required' => false, 'example' => 'yes', 'help' => 'yes or no. Default: yes.'],
        ];
    }

    protected function normalize(array $row): array
    {
        return [
            'code' => self::nullable($row['code'] ?? null),
            'name' => trim($row['name'] ?? ''),
            'contact_person' => self::nullable($row['contact_person'] ?? null),
            'phone' => self::nullable($row['phone'] ?? null),
            'email' => self::nullable($row['email'] ?? null),
            'address' => self::nullable($row['address'] ?? null),
            'tin' => self::nullable($row['tin'] ?? null),
            'payment_terms_days' => self::nullable($row['payment_terms_days'] ?? null) ?? '0',
            'notes' => self::nullable($row['notes'] ?? null),
            'is_active' => self::boolean($row['is_active'] ?? null),
        ];
    }

    protected function rules(array $row): array
    {
        return [
            'code' => ['nullable', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tin' => ['nullable', 'string', 'max:32'],
            'payment_terms_days' => ['integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
    }

    protected function crossCheck(array $rows, array $options): array
    {
        $problems = [];
        $codesSeen = [];

        foreach ($rows as $line => $row) {
            if ($row['code'] === null) {
                continue;
            }

            $code = strtolower((string) $row['code']);
            if (isset($codesSeen[$code])) {
                $problems[$line][] = "Code {$row['code']} is also on line {$codesSeen[$code]}.";
            }
            $codesSeen[$code] ??= $line;
        }

        return $problems;
    }

    protected function save(array $rows, array $options, ?User $user): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $modelClass = $this->modelClass();
        $updateExisting = (bool) ($options['update_existing'] ?? true);

        foreach ($rows as $row) {
            $attributes = collect($row)->except('code')->all();
            $existing = $row['code'] !== null
                ? $modelClass::query()->where('code', $row['code'])->first()
                : $modelClass::query()->where('name', $row['name'])->first();

            if ($existing !== null) {
                if ($updateExisting) {
                    $existing->update($attributes);
                    $counts['updated']++;
                } else {
                    $counts['skipped']++;
                }

                continue;
            }

            $modelClass::query()->create([
                'code' => $row['code'] ?? $this->codes->next($modelClass, $this->codePrefix()),
                ...$attributes,
            ]);
            $counts['created']++;
        }

        return $counts;
    }
}
