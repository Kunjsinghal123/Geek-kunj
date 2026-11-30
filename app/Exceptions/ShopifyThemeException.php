<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class ShopifyThemeException extends RuntimeException
{
    public function __construct(
        public readonly string $injectionStatus,
        string $message,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
