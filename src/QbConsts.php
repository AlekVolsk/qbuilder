<?php

declare(strict_types=1);

namespace QBuilder;

/**
 * Constants for QueryBuilder and related classes.
 *
 * Centralized storage of all constants for query builder.
 *
 * @api
 */
class QbConsts
{
    public const string TRIM_CHARACTERS = " \f\n\r\t\v\x00";

    /** Default driver. */
    public const string DRIVER_PDO_MYSQL = 'pdomysql';
    public const string DRIVER_MYSQL = 'mysql';
    public const string DRIVER_MSSQL = 'dblib';
    public const string DRIVER_ORACLE = 'oci';
    public const string DRIVER_POSTGRESQL = 'pgsql';
    public const string DRIVER_PGSQL = 'pgsql';
    public const string DRIVER_SQLITE = 'sqlite';
    public const string DRIVER_CLICKHOUSE = 'clickhouse';

    public const string JOIN_INNER = 'INNER';
    public const string JOIN_LEFT = 'LEFT';
    public const string JOIN_RIGHT = 'RIGHT';
    public const string JOIN_FULL = 'FULL';
    public const string JOIN_CROSS = 'CROSS';

    public const string LIKE_FULL = 'full';
    public const string LIKE_LEFT = 'left';
    public const string LIKE_RIGHT = 'right';

    public const string ORDER_ASC = 'ASC';
    public const string ORDER_DESC = 'DESC';

    public const string TYPE_ORDER = 'ORDER';
    public const string TYPE_GROUP = 'GROUP';

    public const string INTERVAL_YEAR = 'YEAR';
    public const string INTERVAL_MONTH = 'MONTH';
    public const string INTERVAL_WEEK = 'WEEK';
    public const string INTERVAL_DAY = 'DAY';
    public const string INTERVAL_HOUR = 'HOUR';
    public const string INTERVAL_MINUTE = 'MINUTE';
    public const string INTERVAL_SECOND = 'SECOND';

    public const string INDEX_USE = 'USE';
    public const string INDEX_FORCE = 'FORCE';
    public const string INDEX_IGNORE = 'IGNORE';

    public const string INDEX_FOR_JOIN = 'JOIN';
    public const string INDEX_FOR_ORDER_BY = 'ORDER BY';
    public const string INDEX_FOR_GROUP_BY = 'GROUP BY';

    /**
     * Get list of supported drivers.
     *
     * @return array<string>
     */
    public static function getSupportedDrivers(): array
    {
        return [
            self::DRIVER_PDO_MYSQL,
            self::DRIVER_MYSQL,
            self::DRIVER_POSTGRESQL,
            self::DRIVER_PGSQL,
            self::DRIVER_SQLITE,
            self::DRIVER_MSSQL,
            self::DRIVER_ORACLE,
            self::DRIVER_CLICKHOUSE,
        ];
    }
}
