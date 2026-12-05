<?php

declare(strict_types=1);

namespace Adruvo\EInvoice;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** @internal The only place that knows brick/math version differences. */
final class Decimal
{
    public static function of(int|float|string $value): BigDecimal
    {
        $text = is_float($value) ? self::floatToString($value) : trim((string) $value);

        // Strict on purpose: exponents would let a tiny document request gigabytes of digits.
        if (preg_match('/^[+-]?\d{1,18}(\.\d{1,12})?$/D', $text) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a decimal number.', substr($text, 0, 40)));
        }

        return BigDecimal::of($text);
    }

    public static function plain(int|float|string|BigDecimal $value): string
    {
        $text = (string) ($value instanceof BigDecimal ? $value : self::of($value));

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    public static function round(BigDecimal $value): BigDecimal
    {
        return $value->toScale(2, self::halfUp());
    }

    public static function divide(BigDecimal $value, BigDecimal $by): BigDecimal
    {
        return $value->dividedBy($by, 12, self::halfUp());
    }

    private static function halfUp(): RoundingMode
    {
        foreach (RoundingMode::cases() as $mode) {
            if (in_array($mode->name, ['HalfUp', 'HALF_UP'], true)) {
                return $mode;
            }
        }

        throw new \LogicException('Unsupported version of brick/math.');
    }

    private static function floatToString(float $value): string
    {
        $text = var_export($value, true);

        // 0.1 + 0.2 is 0.30000000000000004; 12 decimals are more than any price needs.
        return preg_match('/^-?\d+\.\d{1,12}$/D', $text) === 1 ? $text : sprintf('%.12F', $value);
    }
}
