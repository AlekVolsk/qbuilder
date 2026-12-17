<?php

declare(strict_types=1);

namespace QBuilder;

/**
 * Constants for QueryBuilder and related classes.
 * Public constants for building queries.
 *
 * @api
 */
class QbConsts
{
    /** Whitespace and NUL characters stripped by the builder's trim operations. */
    public const string TRIM_CHARACTERS = " \f\n\r\t\v\x00";

    /** Default driver for MySQL and MariaDB. */
    public const string DRIVER_PDO_MYSQL = 'pdomysql';
    /** Alternative driver name for the MySQL and MariaDB dialect. */
    public const string DRIVER_MYSQL = 'mysql';
    /** Microsoft SQL Server driver. */
    public const string DRIVER_MSSQL = 'dblib';
    /** Oracle Database driver. */
    public const string DRIVER_ORACLE = 'oci';
    /** PostgreSQL driver. */
    public const string DRIVER_POSTGRESQL = 'pgsql';
    /** Alias for DRIVER_POSTGRESQL. */
    public const string DRIVER_PGSQL = 'pgsql';
    /** SQLite driver. */
    public const string DRIVER_SQLITE = 'sqlite';
    /** ClickHouse driver. */
    public const string DRIVER_CLICKHOUSE = 'clickhouse';

    /** Return only matching rows from both sides. */
    public const string JOIN_INNER = 'INNER';
    /** Keep all rows from the left side, including unmatched rows. */
    public const string JOIN_LEFT = 'LEFT';
    /** Keep all rows from the right side, including unmatched rows. */
    public const string JOIN_RIGHT = 'RIGHT';
    /** Keep matched and unmatched rows from both sides. */
    public const string JOIN_FULL = 'FULL';
    /** Pair every row on the left with every row on the right. */
    public const string JOIN_CROSS = 'CROSS';

    /** Match the search string anywhere in the value (%text%). */
    public const string LIKE_FULL = 'full';
    /** Match the end of the value (%text). */
    public const string LIKE_LEFT = 'left';
    /** Match the start of the value (text%). */
    public const string LIKE_RIGHT = 'right';

    /** Sort in ascending order. */
    public const string ORDER_ASC = 'ASC';
    /** Sort in descending order. */
    public const string ORDER_DESC = 'DESC';

    /** Build an ORDER BY field list. */
    public const string TYPE_ORDER = 'ORDER';
    /** Build a GROUP BY field list. */
    public const string TYPE_GROUP = 'GROUP';

    /** Shift a date by calendar years. */
    public const string INTERVAL_YEAR = 'YEAR';
    /** Shift a date by calendar months. */
    public const string INTERVAL_MONTH = 'MONTH';
    /** Shift a date by weeks. */
    public const string INTERVAL_WEEK = 'WEEK';
    /** Shift a date by days. */
    public const string INTERVAL_DAY = 'DAY';
    /** Shift a date or time by hours. */
    public const string INTERVAL_HOUR = 'HOUR';
    /** Shift a date or time by minutes. */
    public const string INTERVAL_MINUTE = 'MINUTE';
    /** Shift a date or time by seconds. */
    public const string INTERVAL_SECOND = 'SECOND';

    /** Restrict the optimizer's index choices to the listed indexes. */
    public const string INDEX_USE = 'USE';
    /** Force an index hint for the listed indexes. */
    public const string INDEX_FORCE = 'FORCE';
    /** Exclude the listed indexes from consideration. */
    public const string INDEX_IGNORE = 'IGNORE';

    /** Apply the index hint to row lookup and joins. */
    public const string INDEX_FOR_JOIN = 'JOIN';
    /** Apply the index hint to sorting. */
    public const string INDEX_FOR_ORDER_BY = 'ORDER BY';
    /** Apply the index hint to grouping. */
    public const string INDEX_FOR_GROUP_BY = 'GROUP BY';

    /**
     * Get list of supported drivers.
     *
     * @return list<string>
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
