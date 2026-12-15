<?php

namespace App\Services\Imports;

use App\Models\Supplier;

class SupplierImporter extends PartyImporter
{
    protected function modelClass(): string
    {
        return Supplier::class;
    }

    protected function codePrefix(): string
    {
        return 'S-';
    }
}
