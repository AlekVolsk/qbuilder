<?php

declare(strict_types=1);

namespace QBuilder\Builder;

use QBuilder\Drivers\DriverFactory;
use QBuilder\Exceptions\InvalidQueryException;
use QBuilder\Exceptions\UnsupportedFeatureException;
use QBuilder\QbConsts;
use QBuilder\QueryBuilder;

/**
 * @internal
 */
final class NestedSelect
{
    public static function assertCompatible(QueryBuilder $query, QueryBuilder $parent): void
    {
        if ('SELECT' !== $query->getType()) {
            throw new InvalidQueryException('A nested query must be a SELECT');
        }

        if (! DriverFactory::sameDialect($query->getDriver(), $parent->getDriver())) {
            throw new InvalidQueryException('Nested queries must use the same SQL dialect');
        }
    }

    public static function build(QueryBuilder $query, QueryBuilder $parent): string
    {
        self::assertCompatible($query, $parent);

        if ($query->isForUpdate() && QbConsts::DRIVER_ORACLE === $query->getDriver()) {
            throw new UnsupportedFeatureException('Oracle supports FOR UPDATE only in a top-level SELECT');
        }

        return $query->build();
    }

    public static function lockedUnionOperand(string $sql, string $driver): string
    {
        return match ($driver) {
            QbConsts::DRIVER_MYSQL, QbConsts::DRIVER_PDO_MYSQL => '(' . $sql . ')',
            QbConsts::DRIVER_MSSQL => $sql,
            default => throw new UnsupportedFeatureException("{$driver} does not support FOR UPDATE in UNION"),
        };
    }
}
