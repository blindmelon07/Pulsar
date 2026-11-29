<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Hands out gap-free, never-repeating document numbers (SI-000001, QT-000001...) per document type.
 * Call inside the transaction that saves the document so a rollback also gives the number back.
 */
class DocumentNumber
{
    public function next(string $type): string
    {
        /** @var array{prefix: string, padding: int} $format */
        $format = config("pulsar.documents.{$type}");

        $sequence = DB::table('document_sequences')->where('key', $type)->lockForUpdate()->first();

        if ($sequence === null) {
            DB::table('document_sequences')->insertOrIgnore([
                'key' => $type,
                'next_number' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('document_sequences')->where('key', $type)->lockForUpdate()->first();
        }

        $number = (int) $sequence->next_number;

        DB::table('document_sequences')->where('key', $type)->update([
            'next_number' => $number + 1,
            'updated_at' => now(),
        ]);

        return $format['prefix'].str_pad((string) $number, $format['padding'], '0', STR_PAD_LEFT);
    }
}
