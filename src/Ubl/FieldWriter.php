<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Ubl;

use Adruvo\EInvoice\Decimal;

/**
 * Adds fields by their official path, each at the place the UBL schema requires.
 *
 * @internal
 */
final class FieldWriter
{
    /** Calculated from the items, so they cannot be set by hand. */
    private const CALCULATED = ['TaxTotal', 'LegalMonetaryTotal'];

    /** @var array<string, mixed> */
    private readonly array $tree;

    public function __construct(private readonly \DOMElement $root)
    {
        /** @var array<string, array<string, mixed>> $trees */
        $trees = require __DIR__ . '/fields.php';
        $this->tree = $trees[$this->name($root)];
    }

    /**
     * @param \DOMElement|null $line the invoice line to which the path belongs
     *
     * @throws \InvalidArgumentException when Peppol has no such field or it is already filled
     */
    public function set(string $path, string $value, ?\DOMElement $line = null): void
    {
        if (trim($value) === '') {
            return; // Peppol forbids empty elements.
        }
        if (str_ends_with($path, 'Price/BaseQuantity') && Decimal::plain($value) !== '1') {
            throw new \InvalidArgumentException($path . ' changes the totals, use the base quantity of the item.');
        }
        $node = $line ?? $this->root;
        /** @var array<string, mixed> $tree */
        $tree = $line === null ? $this->tree : $this->tree[$this->name($line)];
        $parts = explode('/', $path);
        if (in_array(explode('[', $parts[0])[0], self::CALCULATED, true)) {
            throw new \InvalidArgumentException($path . ' is calculated from the items.');
        }
        foreach ($parts as $part) {
            if (preg_match('/^(@?\w+)(?:\[([1-9]\d{0,4})\])?$/D', $part, $match) !== 1 || !is_array($tree[$match[1]] ?? null)) {
                throw new \InvalidArgumentException($path . ' is not a field of Peppol BIS Billing 3.0.');
            }
            if ($part[0] === '@') {
                $node->setAttribute(substr($part, 1), trim($value));

                return;
            }
            $node = $this->child($node, $match[1], (int) ($match[2] ?? 1), $tree, $path);
            /** @var array<string, mixed> $tree */
            $tree = $tree[$match[1]];
        }
        if ($this->hasElements($tree) || $node->textContent !== '') {
            throw new \InvalidArgumentException($path . ($this->hasElements($tree) ? ' is a group of fields.' : ' is already set.'));
        }
        $node->appendChild($this->document()->createTextNode(trim($value)));
        if (isset($tree['@currencyID'])) {
            $node->setAttribute('currencyID', $this->currency());
        }
    }

    /** @param array<string, mixed> $tree */
    private function child(\DOMElement $parent, string $name, int $position, array $tree, string $path): \DOMElement
    {
        $order = array_flip(array_keys($tree));
        $before = null;
        $count = 0;
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $current = $this->name($child);
            if ($current === $name && ++$count === $position) {
                return $child;
            }
            if (($order[$current] ?? -1) > $order[$name]) {
                $before = $child;
                break;
            }
        }
        if ($count !== $position - 1) {
            throw new \InvalidArgumentException(sprintf('%s: %s[%d] does not exist.', $path, $name, $count + 1));
        }
        if (($name === 'AllowanceCharge' && $this->name($parent) !== 'Price') || str_ends_with($name, 'Line') && $parent === $this->root) {
            throw new \InvalidArgumentException($path . ' changes the totals, add it as an item, a discount or a surcharge.');
        }
        $group = is_array($tree[$name]) && $this->hasElements($tree[$name]);
        $node = $this->document()->createElement(($group ? 'cac:' : 'cbc:') . $name);
        $parent->insertBefore($node, $before);

        return $node;
    }

    /** @param array<mixed> $tree */
    private function hasElements(array $tree): bool
    {
        foreach (array_keys($tree) as $name) {
            if (!str_starts_with((string) $name, '@')) {
                return true;
            }
        }

        return false;
    }

    private function currency(): string
    {
        foreach ($this->root->childNodes as $child) {
            if ($child instanceof \DOMElement && $this->name($child) === 'DocumentCurrencyCode') {
                return trim($child->textContent);
            }
        }

        return '';
    }

    /** Name without the prefix. */
    private function name(\DOMElement $node): string
    {
        return substr((string) strrchr(':' . $node->nodeName, ':'), 1);
    }

    private function document(): \DOMDocument
    {
        return $this->root->ownerDocument ?? throw new \LogicException('Detached element.');
    }
}
