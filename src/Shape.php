<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * The declared output fields of an endpoint. Anything not declared is dropped.
 */
final class Shape
{
    /**
     * @param array<string, string> $fields
     */
    private function __construct(private readonly array $fields) {}

    /**
     * Declares the fields as a map from name to type: int, string, bool or float.
     *
     * @param array<string, string> $fields the declared fields
     */
    public static function of(array $fields): self
    {
        if ([] === $fields) {
            throw new \InvalidArgumentException('a shape needs at least one field');
        }
        foreach ($fields as $name => $type) {
            if (!in_array($type, ['int', 'string', 'bool', 'float'], true)) {
                throw new \InvalidArgumentException('unknown field type for ' . substr((string) $name, 0, 64));
            }
        }

        return new self($fields);
    }

    /**
     * Keeps only the declared fields of an item, cast to their types; missing fields become null.
     *
     * @param array<array-key, mixed> $item the source item
     *
     * @return array<string, mixed>
     */
    public function apply(array $item): array
    {
        $out = [];
        foreach ($this->fields as $name => $type) {
            $value = $item[$name] ?? null;
            $out[$name] = null === $value ? null : self::cast($value, $type);
        }

        return $out;
    }

    private static function cast(mixed $value, string $type): int|string|bool|float
    {
        if (!is_scalar($value)) {
            throw new \UnexpectedValueException('a declared field is not a scalar');
        }

        return match ($type) {
            'int' => (int) $value,
            'string' => (string) $value,
            'bool' => (bool) $value,
            default => (float) $value,
        };
    }
}
