<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * A declared request parameter: its type, bounds and default.
 */
final class Param
{
    /**
     * @param list<string> $allowed
     */
    private function __construct(
        private readonly string $name,
        private readonly string $type,
        private readonly bool $required,
        private readonly int|string|bool|null $default,
        private readonly int $min,
        private readonly int $max,
        private readonly array $allowed,
    ) {}

    /**
     * Declares an integer parameter within an inclusive range.
     */
    public static function int(string $name, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX, ?int $default = null, bool $required = false): self
    {
        self::checkName($name);
        if ($min > $max) {
            throw new \InvalidArgumentException('min must not exceed max');
        }

        return new self($name, 'integer', $required, $default, $min, $max, []);
    }

    /**
     * Declares a boolean parameter.
     */
    public static function bool(string $name, ?bool $default = null, bool $required = false): self
    {
        self::checkName($name);

        return new self($name, 'boolean', $required, $default, 0, 0, []);
    }

    /**
     * Declares a string parameter with a maximum length and an optional list of allowed values.
     *
     * @param list<string> $allowed the allowed values, empty for any
     */
    public static function string(string $name, int $maxLength = 200, array $allowed = [], ?string $default = null, bool $required = false): self
    {
        self::checkName($name);
        if ($maxLength < 1) {
            throw new \InvalidArgumentException('maxLength must be at least 1');
        }

        return new self($name, 'string', $required, $default, 0, $maxLength, $allowed);
    }

    /**
     * Returns the parameter name.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Returns the WordPress type name: integer, boolean or string.
     */
    public function wpType(): string
    {
        return $this->type;
    }

    /**
     * Reads the parameter from the query and converts it to its type.
     *
     * @param array<array-key, mixed> $query the raw request parameters
     *
     * @throws InvalidParameterException when the value is missing, malformed or out of range
     */
    public function resolve(array $query): int|string|bool|null
    {
        $raw = $query[$this->name] ?? null;
        if (null === $raw) {
            if ($this->required) {
                throw new InvalidParameterException($this->name);
            }

            return $this->default;
        }

        return match ($this->type) {
            'integer' => $this->toInt($raw),
            'boolean' => $this->toBool($raw),
            default => $this->toString($raw),
        };
    }

    private static function checkName(string $name): void
    {
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}\z/', $name)) {
            throw new \InvalidArgumentException('invalid parameter name');
        }
    }

    private function toInt(mixed $raw): int
    {
        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_string($raw) && 1 === preg_match('/^(?:0|-?[1-9][0-9]{0,17})\z/', $raw)) {
            $value = (int) $raw;
        } else {
            throw new InvalidParameterException($this->name);
        }
        if ($value < $this->min || $value > $this->max) {
            throw new InvalidParameterException($this->name);
        }

        return $value;
    }

    private function toBool(mixed $raw): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_int($raw) && ($raw === 0 || $raw === 1)) {
            return 1 === $raw;
        }
        if (is_string($raw)) {
            $lower = strtolower($raw);
            if ('true' === $lower || '1' === $lower) {
                return true;
            }
            if ('false' === $lower || '0' === $lower) {
                return false;
            }
        }

        throw new InvalidParameterException($this->name);
    }

    private function toString(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > $this->max) {
            throw new InvalidParameterException($this->name);
        }
        if ([] !== $this->allowed && !in_array($raw, $this->allowed, true)) {
            throw new InvalidParameterException($this->name);
        }

        return $raw;
    }
}
