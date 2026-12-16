<?php

declare(strict_types=1);

namespace QBuilder\Builder;

use QBuilder\Exceptions\UnsupportedFeatureException;
use QBuilder\QbConsts;
use QBuilder\QueryBuilder;

/**
 * @internal
 */
final class NestedSelect
{
    public static function build(QueryBuilder $query): string
    {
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
