<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

use Adruvo\EInvoice\Decimal;
use Brick\Math\BigDecimal;

/** Document totals. VAT is rounded once per rate, as EN 16931 requires, not per line. */
final class Totals
{
    /** @param list<VatSubtotal> $vat */
    private function __construct(
        public readonly string $lines,
        public readonly string $discounts,
        public readonly string $surcharges,
        public readonly string $withoutVat,
        public readonly string $vatTotal,
        public readonly string $withVat,
        public readonly string $payable,
        public readonly array $vat,
    ) {}

    public static function of(Invoice $invoice): self
    {
        $lines = $discounts = $surcharges = $vatTotal = Decimal::of('0.00');
        /** @var array<string, array{Vat, BigDecimal, list<string>}> $groups */
        $groups = [];

        $add = static function (Vat $vat, BigDecimal $amount) use (&$groups): void {
            $key = $vat->category->value . '|' . $vat->rate;
            $groups[$key] ??= [$vat, Decimal::of('0.00'), []];
            $groups[$key][1] = $groups[$key][1]->plus($amount);
            if ($vat->reason !== null && !in_array($vat->reason, $groups[$key][2], true)) {
                $groups[$key][2][] = $vat->reason;
            }
        };

        foreach ($invoice->lines as $line) {
            $lines = $lines->plus($line->net());
            $add($line->vat, $line->net());
        }

        foreach ($invoice->allowances as $item) {
            $amount = Decimal::round(Decimal::of($item->amount));
            if ($item->charge) {
                $surcharges = $surcharges->plus($amount);
            } else {
                $discounts = $discounts->plus($amount);
            }
            if ($item->vat !== null) {
                $add($item->vat, $item->charge ? $amount : $amount->negated());
            }
        }

        $subtotals = [];
        foreach ($groups as [$vat, $base, $reasons]) {
            $tax = Decimal::round($base->multipliedBy(Decimal::of($vat->rate))->multipliedBy(Decimal::of('0.01')));
            $vatTotal = $vatTotal->plus($tax);
            $reason = $reasons === [] ? null : implode('; ', $reasons);
            $subtotals[] = new VatSubtotal(new Vat($vat->category, $vat->rate, $reason, $vat->reasonCode), (string) $base, (string) $tax);
        }

        $withoutVat = $lines->minus($discounts)->plus($surcharges);
        $withVat = $withoutVat->plus($vatTotal);
        $payable = Decimal::round(
            $withVat->minus(Decimal::of($invoice->prepaid))->plus(Decimal::of($invoice->rounding)),
        );

        return new self(
            (string) $lines,
            (string) $discounts,
            (string) $surcharges,
            (string) $withoutVat,
            (string) $vatTotal,
            (string) $withVat,
            (string) $payable,
            $subtotals,
        );
    }
}
