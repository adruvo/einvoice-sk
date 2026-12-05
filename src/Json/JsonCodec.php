<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Json;

use Adruvo\EInvoice\Exception\InvalidJson;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Line;

/** JSON keys are the constructor parameters of the model classes. Amounts are strings. */
final class JsonCodec
{
    private const LISTS = ['lines' => Line::class, 'allowances' => AllowanceCharge::class, 'attachments' => Attachment::class];

    public function encode(Invoice $invoice): string
    {
        return json_encode(
            $this->normalize($invoice),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    public function decode(string $json): Invoice
    {
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidJson('Invalid JSON: ' . $e->getMessage(), 0, $e);
        }

        return $this->hydrate(Invoice::class, $data, '');
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof \BackedEnum => $value->value,
            is_object($value) => array_filter(
                array_map($this->normalize(...), get_object_vars($value)),
                static fn(mixed $item, string $key): bool => $item !== null && ($item !== [] || $key === 'lines'),
                ARRAY_FILTER_USE_BOTH,
            ),
            is_array($value) => array_map($this->normalize(...), $value),
            default => $value,
        };
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function hydrate(string $class, mixed $data, string $path): object
    {
        if (!is_array($data)) {
            throw new InvalidJson(sprintf('%s must be an object.', $path === '' ? 'The document' : $path));
        }
        $arguments = [];
        foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $at = ltrim($path . '.' . $name, '.');
            if (array_key_exists($name, $data)) {
                $arguments[$name] = $this->convert($parameter, $data[$name], $at);
                unset($data[$name]);
            } elseif (!$parameter->isOptional()) {
                throw new InvalidJson(sprintf('%s is missing.', $at));
            }
        }
        if ($data !== []) {
            throw new InvalidJson(sprintf('Unknown key %s.', ltrim($path . '.' . array_key_first($data), '.')));
        }
        try {
            return new $class(...$arguments);
        } catch (\TypeError | \InvalidArgumentException $e) {
            throw new InvalidJson(sprintf('%s has an invalid value.', $path === '' ? 'The document' : $path), 0, $e);
        }
    }

    private function convert(\ReflectionParameter $parameter, mixed $value, string $path): mixed
    {
        if ($value === null) {
            return null;
        }
        $type = $parameter->getType();
        $name = $type instanceof \ReflectionNamedType ? $type->getName() : '';

        if ($name === \DateTimeImmutable::class) {
            $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw new InvalidJson(sprintf('%s must be a date such as 2027-01-30.', $path));
            }

            return $date;
        }
        if (is_subclass_of($name, \BackedEnum::class)) {
            return (is_string($value) ? $name::tryFrom($value) : null)
                ?? throw new InvalidJson(sprintf('%s has an unknown value.', $path));
        }
        if (class_exists($name)) {
            return $this->hydrate($name, $value, $path);
        }

        if ($parameter->getName() === 'fields') {
            if (!is_array($value) || $value !== array_filter($value, 'is_string')) {
                throw new InvalidJson(sprintf('%s must be an object with strings.', $path));
            }

            return $value;
        }

        return $name === 'array' ? $this->list($parameter->getName(), $value, $path) : $value;
    }

    /** @return list<mixed> */
    private function list(string $name, mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidJson(sprintf('%s must be a list.', $path));
        }
        $class = self::LISTS[$name] ?? null;
        $result = [];
        foreach ($value as $index => $entry) {
            if ($class === null && !is_string($entry)) {
                throw new InvalidJson(sprintf('%s.%d must be a string.', $path, $index));
            }
            $result[] = $class === null ? $entry : $this->hydrate($class, $entry, $path . '.' . $index);
        }

        return $result;
    }
}
