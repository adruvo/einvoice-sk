<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

final class Result
{
    /** @param list<Violation> $violations */
    public function __construct(public readonly array $violations)
    {
    }

    public function isValid(): bool
    {
        return $this->errors() === [];
    }

    /** @return list<Violation> */
    public function errors(): array
    {
        return $this->only(Severity::Error);
    }

    /** @return list<Violation> */
    public function warnings(): array
    {
        return $this->only(Severity::Warning);
    }

    /** @return list<string> */
    public function messages(string $locale = 'sk'): array
    {
        return array_map(
            static fn (Violation $v): string => sprintf('[%s] %s: %s', $v->rule, $v->path, $v->message($locale)),
            $this->violations,
        );
    }

    /** @return list<Violation> */
    private function only(Severity $severity): array
    {
        return array_values(array_filter(
            $this->violations,
            static fn (Violation $v): bool => $v->severity === $severity,
        ));
    }
}
