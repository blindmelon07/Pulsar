<?php

namespace App\Services\Imports;

use RuntimeException;
use SplFileObject;

/**
 * Reads a spreadsheet saved as CSV (comma, semicolon or tab separated, with or without Excel's UTF-8 BOM) into
 * rows keyed by normalized header ("Opening Stock" becomes opening_stock). Blank lines are skipped.
 */
class CsvFile
{
    public const MAX_ROWS = 5000;

    /**
     * @return array{headers: list<string>, rows: array<int, array<string, string>>} rows keyed by line number
     */
    public static function read(string $path): array
    {
        $file = new SplFileObject($path, 'r');
        $firstLine = (string) $file->fgets();
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;

        if (! mb_check_encoding($firstLine, 'UTF-8')) {
            throw new RuntimeException('The file is not UTF-8 text. In Excel, use "Save as" and choose "CSV UTF-8".');
        }

        $delimiter = self::detectDelimiter($firstLine);
        $headers = array_map(self::normalizeHeader(...), str_getcsv($firstLine, $delimiter, '"', ''));

        if (array_filter($headers) === []) {
            throw new RuntimeException('The first line must hold the column names.');
        }

        $rows = [];
        $lineNumber = 1;
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl($delimiter, '"', '');

        while (! $file->eof()) {
            $values = $file->fgetcsv($delimiter, '"', '');
            $lineNumber++;

            if (! is_array($values) || array_filter($values, fn (?string $value): bool => trim((string) $value) !== '') === []) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new RuntimeException('The file has more than '.self::MAX_ROWS.' rows. Please split it into smaller files.');
            }

            $row = [];
            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $row[$header] = trim((string) ($values[$index] ?? ''));
                }
            }
            $rows[$lineNumber] = $row;
        }

        return ['headers' => array_values(array_filter($headers)), 'rows' => $rows];
    }

    public static function normalizeHeader(string $header): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($header))), '_');
    }

    private static function detectDelimiter(string $line): string
    {
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
