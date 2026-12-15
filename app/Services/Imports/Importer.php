<?php

namespace App\Services\Imports;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Base for CSV imports. The whole file is checked first; if any row has a problem nothing is saved and every
 * problem is reported with its line number. Otherwise all rows are saved in one transaction.
 *
 * @phpstan-type Column array{name: string, required: bool, example: string, help: string}
 * @phpstan-type Counts array{created: int, updated: int, skipped: int}
 */
abstract class Importer
{
    /**
     * Problems reported back to the user at most.
     */
    public const MAX_ERRORS = 50;

    /**
     * @return list<Column>
     */
    abstract public function columns(): array;

    /**
     * Validation rules for one normalized row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    abstract protected function rules(array $row): array;

    /**
     * Turn raw cell text into typed values (money without commas or peso signs, yes/no as booleans, defaults).
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    abstract protected function normalize(array $row): array;

    /**
     * Checks across rows and against the database that the per-row rules cannot express.
     *
     * @param  array<int, array<string, mixed>>  $rows  keyed by line number
     * @param  array<string, mixed>  $options
     * @return array<int, list<string>> problems keyed by line number
     */
    abstract protected function crossCheck(array $rows, array $options): array;

    /**
     * Save the checked rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $options
     * @return Counts
     */
    abstract protected function save(array $rows, array $options, ?User $user): array;

    /**
     * @param  array<string, mixed>  $options
     * @return array{errors: list<string>, counts: Counts|null}
     */
    public function import(string $path, array $options = [], ?User $user = null): array
    {
        $csv = CsvFile::read($path);
        $missing = array_values(array_diff(
            array_column(array_filter($this->columns(), fn (array $column): bool => $column['required']), 'name'),
            $csv['headers'],
        ));

        if ($missing !== []) {
            return ['errors' => ['Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected columns.'], 'counts' => null];
        }

        if ($csv['rows'] === []) {
            return ['errors' => ['The file has no rows to import.'], 'counts' => null];
        }

        $rows = array_map($this->normalize(...), $csv['rows']);
        $problems = [];

        foreach ($rows as $line => $row) {
            $validator = Validator::make($row, $this->rules($row), [], $this->attributeNames());
            foreach ($validator->errors()->all() as $message) {
                $problems[$line][] = $message;
            }
        }

        foreach ($this->crossCheck($rows, $options) as $line => $messages) {
            foreach ($messages as $message) {
                $problems[$line][] = $message;
            }
        }

        if ($problems !== []) {
            ksort($problems);
            $errors = [];
            foreach ($problems as $line => $messages) {
                foreach (array_unique($messages) as $message) {
                    $errors[] = "Line {$line}: {$message}";
                }
            }

            return ['errors' => array_slice($errors, 0, self::MAX_ERRORS), 'counts' => null];
        }

        return ['errors' => [], 'counts' => DB::transaction(fn (): array => $this->save($rows, $options, $user))];
    }

    /**
     * CSV template: the header line and one example row, with a BOM so Excel opens it as UTF-8.
     */
    public function template(): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_column($this->columns(), 'name'), ',', '"', '');
        fputcsv($handle, array_column($this->columns(), 'example'), ',', '"', '');
        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /**
     * @return array<string, string>
     */
    protected function attributeNames(): array
    {
        return collect($this->columns())->mapWithKeys(fn (array $column): array => [$column['name'] => $column['name']])->all();
    }

    protected static function money(?string $value, string $default = '0'): string
    {
        $clean = str_replace([',', '₱', 'PHP', 'php', ' '], '', trim((string) $value));

        return $clean === '' ? $default : $clean;
    }

    protected static function boolean(?string $value, bool $default = true): bool|string
    {
        $value = strtolower(trim((string) $value));

        return match (true) {
            $value === '' => $default,
            in_array($value, ['1', 'yes', 'y', 'true', 'active', 'oo'], true) => true,
            in_array($value, ['0', 'no', 'n', 'false', 'inactive', 'hindi'], true) => false,
            default => $value,
        };
    }

    protected static function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
