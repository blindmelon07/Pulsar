<?php

namespace App\Exceptions;

use DomainException;

class InsufficientStockException extends DomainException
{
    public static function for(string $productName, string $available, string $requested): self
    {
        return new self("Not enough stock for {$productName}: {$available} on hand, {$requested} requested.");
    }
}
