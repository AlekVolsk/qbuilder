<?php

declare(strict_types=1);

namespace QBuilder\Builder;

use QBuilder\Drivers\DriverInterface;
use QBuilder\Exceptions\InvalidQueryException;

/**
 * @internal
 */
final readonly class UpdateExpression
{
    /**
     * @param float|int|list<array{IntervalUnitEnum, int}> $value
     */
    private function __construct(private array|float|int $value, private bool $subtract) {}

    public static function numeric(float|int $value, bool $subtract): self
    {
        if (\is_float($value) && ! is_finite($value)) {
            throw new InvalidQueryException('Increment/decrement value must be a finite number');
        }

        return new self($value, $subtract);
    }

    public static function date(\DateInterval|int $value, ?string $unit, bool $subtract): self
    {
        if (\is_int($value)) {
            $part = IntervalUnitEnum::tryFrom($unit ?? '');

            if (null === $part) {
                throw new InvalidQueryException('An integer date shift requires a QbConsts::INTERVAL_* unit');
            }

            $parts = [[$part, $value]];
        } else {
            if (null !== $unit) {
                throw new InvalidQueryException('Do not pass a unit with DateInterval');
            }

            $properties = get_object_vars($value);

            if (false !== ($properties['from_string'] ?? null)) {
                throw new InvalidQueryException('DateInterval::createFromDateString() is not supported');
            }

            if (0.0 !== $value->f) {
                throw new InvalidQueryException('Fractional seconds are not supported in date shifts');
            }

            $subtract = $subtract !== (0 !== $value->invert);
            $parts = [
                [IntervalUnitEnum::Year, $value->y],
                [IntervalUnitEnum::Month, $value->m],
                [IntervalUnitEnum::Day, $value->d],
                [IntervalUnitEnum::Hour, $value->h],
                [IntervalUnitEnum::Minute, $value->i],
                [IntervalUnitEnum::Second, $value->s],
            ];
        }

        foreach ($parts as [, $amount]) {
            if (PHP_INT_MIN === $amount) {
                throw new InvalidQueryException('Date shift magnitude exceeds the integer range');
            }
        }

        return new self($parts, $subtract);
    }

    public function build(string $quotedField, DriverInterface $driver): string
    {
        if (! \is_array($this->value)) {
            return $quotedField . ($this->subtract ? ' - ' : ' + ') . $driver->formatValue($this->value);
        }

        $expression = $quotedField;

        foreach ($this->value as [$unit, $amount]) {
            if (0 !== $amount) {
                $expression = $driver->buildDateShift($expression, $this->subtract ? -$amount : $amount, $unit);
            }
        }

        return $expression;
    }
}
