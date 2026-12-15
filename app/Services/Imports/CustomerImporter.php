<?php

namespace App\Services\Imports;

use App\Models\Customer;

class CustomerImporter extends PartyImporter
{
    protected function modelClass(): string
    {
        return Customer::class;
    }

    protected function codePrefix(): string
    {
        return 'C-';
    }

    protected function extraColumns(): array
    {
        return [
            ['name' => 'credit_limit', 'required' => false, 'example' => '50000', 'help' => 'Most the customer may owe. Default: 0.'],
        ];
    }

    protected function normalize(array $row): array
    {
        return [...parent::normalize($row), 'credit_limit' => self::money($row['credit_limit'] ?? null)];
    }

    protected function rules(array $row): array
    {
        return [...parent::rules($row), 'credit_limit' => ['numeric', 'min:0', 'max:9999999999']];
    }
}
