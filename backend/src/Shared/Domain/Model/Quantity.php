<?php

declare(strict_types=1);

namespace App\Shared\Domain\Model;

/**
 * A non-negative amount of a product, stored as an integer in thousandths of its unit (2.5 kg is 2500).
 */
final readonly class Quantity
{
    private const SCALE = 1000;
    private const DECIMALS = 3;

    private function __construct(private int $milli)
    {
        if ($milli < 0) {
            throw new InvalidQuantity('Quantity cannot be negative.');
        }
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromMilli(int $milli): self
    {
        return new self($milli);
    }

    /**
     * Accepts "3", "2.5" or "2,5" with at most three decimal places. Never goes through float.
     */
    public static function fromString(string $value): self
    {
        if (1 !== preg_match('/^(\d{1,12})(?:[.,](\d{1,3}))?$/', trim($value), $matches)) {
            throw new InvalidQuantity(\sprintf('"%s" is not a valid quantity.', $value));
        }

        $whole = (int) $matches[1];
        $fraction = (int) str_pad($matches[2] ?? '', self::DECIMALS, '0');

        return new self($whole * self::SCALE + $fraction);
    }

    public function milli(): int
    {
        return $this->milli;
    }

    public function isZero(): bool
    {
        return 0 === $this->milli;
    }

    public function isWhole(): bool
    {
        return 0 === $this->milli % self::SCALE;
    }

    public function add(self $other): self
    {
        return new self($this->milli + $other->milli);
    }

    public function subtract(self $other): self
    {
        if ($other->milli > $this->milli) {
            throw new InvalidQuantity('Result of subtraction cannot be negative.');
        }

        return new self($this->milli - $other->milli);
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->milli > $other->milli;
    }

    public function equals(self $other): bool
    {
        return $this->milli === $other->milli;
    }

    /** "2.5", "3", "0.001" */
    public function toString(): string
    {
        $whole = intdiv($this->milli, self::SCALE);
        $fraction = $this->milli % self::SCALE;

        if (0 === $fraction) {
            return (string) $whole;
        }

        return $whole.'.'.rtrim(str_pad((string) $fraction, self::DECIMALS, '0', \STR_PAD_LEFT), '0');
    }
}
