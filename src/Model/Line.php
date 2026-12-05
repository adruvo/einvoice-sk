<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

use Adruvo\EInvoice\Decimal;
use Brick\Math\BigDecimal;

final class Line
{
    public readonly string $quantity;
    public readonly string $price;
    public readonly string $baseQuantity;
    /** @var array<string, string> */
    public readonly array $fields;

    /**
     * @param int|float|string      $price        net price per $baseQuantity units
     * @param string                $unit         UN/ECE code: C62 piece, HUR hour, KGM kilogram
     * @param list<AllowanceCharge> $allowances
     * @param array<string, string> $fields       see {@see Fields}, for example Item/SellersItemIdentification/ID
     */
    public function __construct(
        public readonly string $name,
        int|float|string $quantity,
        int|float|string $price,
        public readonly Vat $vat,
        public readonly string $unit = 'C62',
        public readonly ?string $description = null,
        public readonly array $allowances = [],
        int|float|string $baseQuantity = 1,
        public readonly ?string $id = null,
        array $fields = [],
    ) {
        $this->fields = Fields::normalize($fields);
        $this->quantity = Decimal::plain($quantity);
        $this->price = Decimal::plain($price);
        $this->baseQuantity = Decimal::plain($baseQuantity);

        if (!Decimal::of($this->baseQuantity)->isPositive()) {
            throw new \InvalidArgumentException('The base quantity must be greater than zero.');
        }
    }

    public function netAmount(): string
    {
        return (string) $this->net();
    }

    /** @internal */
    public function net(): BigDecimal
    {
        $gross = Decimal::of($this->quantity)->multipliedBy(Decimal::of($this->price));
        $net = Decimal::round(Decimal::divide($gross, Decimal::of($this->baseQuantity)));

        foreach ($this->allowances as $item) {
            $amount = Decimal::round(Decimal::of($item->amount));
            $net = $item->charge ? $net->plus($amount) : $net->minus($amount);
        }

        return $net;
    }
}
