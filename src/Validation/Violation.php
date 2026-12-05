<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

final class Violation
{
    /**
     * @param string $rule official rule identifier, or EISK-* for a check of this library
     * @param string $path place in the model, for example lines.0.price
     */
    public function __construct(
        public readonly string $rule,
        public readonly string $path,
        public readonly string $sk,
        public readonly string $en,
        public readonly Severity $severity = Severity::Error,
    ) {
    }

    public function message(string $locale = 'sk'): string
    {
        return $locale === 'sk' ? $this->sk : $this->en;
    }
}
