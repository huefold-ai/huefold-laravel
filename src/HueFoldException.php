<?php

namespace HueFold\Laravel;

use RuntimeException;

/** Any refusal from HueFold: the HTTP status, HueFold's error code and its details. */
class HueFoldException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = 'http_error',
        public readonly array $details = [],
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $status);
    }
}
