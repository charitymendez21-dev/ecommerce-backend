<?php

namespace App\Exceptions;

use RuntimeException;

class CheckoutInventoryException extends RuntimeException
{
    /**
     * @param  list<array{product_id: int, product_name: string, requested: int, available: int, reason: string}>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Some cart items are no longer available in the requested quantities.');
    }
}
