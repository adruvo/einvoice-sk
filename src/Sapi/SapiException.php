<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

final class SapiException extends \RuntimeException
{
    /**
     * @param int                         $status    HTTP status, 0 when there was no response
     * @param string|null                 $errorCode for example SAPI-VAL-001
     * @param list<array<string, mixed>>  $details
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $errorCode = null,
        public readonly bool $retryable = false,
        public readonly array $details = [],
        public readonly ?string $correlationId = null,
    ) {
        parent::__construct($message, $status);
    }
}
