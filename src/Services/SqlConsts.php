<?php

declare(strict_types=1);

namespace QBuilder\Services;

use QBuilder\QbConsts;

/**
 * @internal
 */
final class SqlConsts
{
    /** Alias for the incoming row in MySQL ON DUPLICATE KEY UPDATE. */
    public const string MYSQL_INSERT_ROW_ALIAS = 'new';

    /** Closing delimiter for each opening quote or bracket. */
    public const array CLOSING_QUOTES = ["'" => "'", '"' => '"', '`' => '`', '[' => ']'];

    /** Keywords forbidden in conflict update expressions. */
    public const array FRAGMENT_FORBIDDEN_KEYWORDS = [
        'SELECT', 'UNION', 'INSERT', 'UPDATE', 'DELETE', 'DROP', 'MERGE', 'EXEC', 'EXECUTE', 'CALL', 'INTO', 'WHERE',
        'RETURNING', 'OUTPUT', 'CASE', 'WHEN', 'THEN', 'ELSE', 'END',
    ];

    /** Keywords forbidden at any depth in field expressions. */
    public const array FIELD_FORBIDDEN_KEYWORDS = [
        'SELECT', 'UNION', 'INTERSECT', 'EXCEPT', 'INTO', 'HAVING', 'JOIN',
        'LIMIT', 'OFFSET', 'FETCH', 'RETURNING', 'OUTPUT', 'INSERT', 'UPDATE', 'DELETE', 'DROP',
    ];

    /** Keywords forbidden only outside parentheses in field expressions. */
    public const array FIELD_TOP_LEVEL_KEYWORDS = ['FROM', 'WHERE'];

    /** Function names recognized in all SQL dialects. */
    public const array COMMON_FUNCTIONS = [
        'COUNT', 'SUM', 'AVG', 'MIN', 'MAX', 'COALESCE', 'NULLIF', 'CASE', 'CAST', 'UPPER', 'LOWER', 'LENGTH',
        'SUBSTRING', 'TRIM', 'LTRIM', 'RTRIM', 'REPLACE',
    ];

    /** Additional function names recognized by each driver. */
    public const array FUNCTIONS_BY_DRIVER = [
        QbConsts::DRIVER_MYSQL => [
            'GROUP_CONCAT', 'CONCAT', 'CONCAT_WS', 'IFNULL', 'IF', 'CONVERT', 'DATE', 'DATETIME', 'TIMESTAMP', 'NOW',
            'CURDATE', 'CURTIME', 'CURRENT_DATE', 'CURRENT_TIME', 'CURRENT_TIMESTAMP', 'YEAR', 'MONTH', 'DAY', 'HOUR',
            'MINUTE', 'SECOND', 'DATE_FORMAT', 'STR_TO_DATE', 'UNIX_TIMESTAMP', 'FROM_UNIXTIME', 'TIMESTAMPDIFF',
            'DATEDIFF', 'DATE_ADD', 'DATE_SUB', 'ADDDATE', 'SUBDATE', 'REGEXP', 'LIKE', 'FIND_IN_SET', 'FIELD', 'ELT',
            'CHAR_LENGTH', 'INSTR', 'LOCATE', 'POSITION', 'LEFT', 'RIGHT', 'LPAD', 'RPAD', 'REPEAT', 'REVERSE',
            'SPACE', 'STRCMP', 'SUBSTR', 'SUBSTRING_INDEX', 'ABS', 'CEIL', 'CEILING', 'FLOOR', 'ROUND', 'TRUNCATE',
            'MOD', 'POW', 'POWER', 'SQRT', 'RAND', 'SIGN', 'GREATEST', 'LEAST', 'MD5', 'SHA1', 'SHA2',
        ],
        QbConsts::DRIVER_PGSQL => [
            'STRING_AGG', 'ARRAY_AGG', 'CONCAT', 'CONCAT_WS', 'COALESCE', 'NULLIF', 'GREATEST', 'LEAST', 'NOW',
            'CURRENT_DATE', 'CURRENT_TIME', 'CURRENT_TIMESTAMP', 'DATE_PART', 'DATE_TRUNC', 'EXTRACT', 'AGE',
            'TO_CHAR', 'TO_DATE', 'TO_TIMESTAMP', 'INTERVAL', 'POSITION', 'STRPOS', 'SPLIT_PART', 'REGEXP_MATCH',
            'REGEXP_MATCHES', 'REGEXP_REPLACE', 'REGEXP_SPLIT_TO_ARRAY', 'REGEXP_SPLIT_TO_TABLE', 'SIMILAR', 'LIKE',
            'ILIKE', 'CHAR_LENGTH', 'CHARACTER_LENGTH', 'OCTET_LENGTH', 'BIT_LENGTH', 'OVERLAY', 'LPAD', 'RPAD',
            'REPEAT', 'REVERSE', 'TRANSLATE', 'INITCAP', 'ASCII', 'CHR', 'MD5', 'ENCODE', 'DECODE', 'GEN_RANDOM_UUID',
            'ABS', 'CEIL', 'CEILING', 'FLOOR', 'ROUND', 'TRUNC', 'MOD', 'POWER', 'SQRT', 'RANDOM', 'SIGN',
            'JSON_BUILD_OBJECT', 'JSON_BUILD_ARRAY', 'JSONB_BUILD_OBJECT', 'JSONB_BUILD_ARRAY', 'JSON_EXTRACT_PATH',
            'JSONB_EXTRACT_PATH', 'JSON_ARRAY_LENGTH', 'JSONB_ARRAY_LENGTH', 'ROW_NUMBER', 'RANK', 'DENSE_RANK',
            'LAG', 'LEAD',
        ],
        QbConsts::DRIVER_CLICKHOUSE => [
            'CONCAT', 'SUBSTRING', 'LENGTH', 'LOWER', 'UPPER', 'NOW', 'TODAY', 'YESTERDAY', 'TODATE', 'TODATETIME',
            'TOTIMESTAMP', 'FORMATDATETIME', 'PARSEDATETIME', 'TOYYYYMM', 'TOYYYYMMDD', 'TOMONDAY', 'TOSTARTOFMONTH',
            'TOSTARTOFQUARTER', 'TOSTARTOFYEAR', 'TOYEAR', 'TOMONTH', 'TODAYOFMONTH', 'TODAYOFWEEK', 'TOHOUR',
            'TOMINUTE', 'TOSECOND', 'ARRAYCONCAT', 'ARRAYCOUNT', 'ARRAYFILTER', 'ARRAYMAP', 'ARRAYREDUCE',
            'ARRAYREVERSE', 'ARRAYSORT', 'ARRAYUNIQ', 'GROUPARRAY', 'GROUPUNIQARRAY', 'GROUPBITAND', 'GROUPBITOR',
            'GROUPBITXOR', 'IF', 'MULTIIF', 'MATCH', 'EXTRACT', 'EXTRACTALL', 'LIKE', 'NOTLIKE', 'ILIKE', 'POSITION',
            'POSITIONUTF8',
        ],
        QbConsts::DRIVER_MSSQL => [
            'STRING_AGG', 'CONCAT', 'CONCAT_WS', 'ISNULL', 'IIF', 'CHOOSE', 'CONVERT', 'TRY_CONVERT', 'GETDATE',
            'GETUTCDATE', 'SYSDATETIME', 'SYSUTCDATETIME', 'CURRENT_TIMESTAMP', 'DATEPART', 'DATENAME', 'DATEADD',
            'DATEDIFF', 'DATEDIFF_BIG', 'DATEFROMPARTS', 'DATETIMEFROMPARTS', 'EOMONTH', 'YEAR', 'MONTH', 'DAY',
            'FORMAT', 'CHARINDEX', 'PATINDEX', 'LEN', 'DATALENGTH', 'LEFT', 'RIGHT', 'STUFF', 'REPLICATE', 'REVERSE',
            'SPACE', 'STR', 'QUOTENAME', 'SOUNDEX', 'DIFFERENCE', 'ABS', 'CEILING', 'FLOOR', 'ROUND', 'POWER', 'SQRT',
            'SQUARE', 'SIGN', 'RAND', 'CHECKSUM', 'HASHBYTES', 'NEWID', 'NEWSEQUENTIALID', 'ROW_NUMBER', 'RANK',
            'DENSE_RANK', 'NTILE', 'LAG', 'LEAD', 'FIRST_VALUE', 'LAST_VALUE',
        ],
        QbConsts::DRIVER_ORACLE => [
            'LISTAGG', 'CONCAT', 'NVL', 'NVL2', 'DECODE', 'TO_CHAR', 'TO_DATE', 'TO_TIMESTAMP', 'TO_NUMBER',
            'SYSDATE', 'SYSTIMESTAMP', 'CURRENT_DATE', 'CURRENT_TIMESTAMP', 'EXTRACT', 'ADD_MONTHS', 'MONTHS_BETWEEN',
            'NEXT_DAY', 'LAST_DAY', 'TRUNC', 'ROUND', 'INSTR', 'LENGTH', 'LENGTHB', 'SUBSTR', 'SUBSTRB', 'LPAD',
            'RPAD', 'TRANSLATE', 'INITCAP', 'ASCII', 'CHR', 'SOUNDEX', 'ABS', 'CEIL', 'FLOOR', 'MOD', 'POWER', 'SQRT',
            'SIGN', 'GREATEST', 'LEAST', 'DBMS_RANDOM', 'SYS_GUID', 'ROW_NUMBER', 'RANK', 'DENSE_RANK', 'LAG', 'LEAD',
            'FIRST_VALUE', 'LAST_VALUE',
        ],
        QbConsts::DRIVER_SQLITE => [
            'GROUP_CONCAT', 'CONCAT', 'IFNULL', 'NULLIF', 'DATE', 'TIME', 'DATETIME', 'JULIANDAY', 'STRFTIME',
            'SUBSTR', 'INSTR', 'LIKE', 'GLOB', 'REGEXP', 'QUOTE', 'UNICODE', 'ZEROBLOB', 'HEX', 'UNHEX', 'RANDOMBLOB',
            'ABS', 'ROUND', 'RANDOM', 'SIGN', 'TYPEOF', 'LAST_INSERT_ROWID', 'CHANGES', 'TOTAL_CHANGES',
        ],
    ];

    /** Keywords blocked in unquoted identifiers across all dialects. */
    public const array COMMON_DANGEROUS_KEYWORDS = [
        'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'DROP', 'CREATE', 'ALTER', 'TRUNCATE', 'EXEC', 'EXECUTE', 'UNION',
        'INTO', 'FROM', 'WHERE', 'HAVING', 'GROUP', 'ORDER', 'LIMIT', 'OFFSET', 'JOIN', 'LEFT', 'RIGHT', 'INNER',
        'OUTER', 'CROSS', 'FULL', 'ON', 'USING', 'AS', 'DISTINCT', 'ALL', 'AND', 'OR', 'NOT', 'NULL', 'IS', 'IN',
        'BETWEEN', 'LIKE', 'EXISTS', 'CASE', 'WHEN', 'THEN', 'ELSE', 'END',
    ];

    /** Additional keywords blocked in unquoted identifiers by each driver. */
    public const array DANGEROUS_KEYWORDS_BY_DRIVER = [
        QbConsts::DRIVER_MYSQL => [
            'LOAD_FILE', 'OUTFILE', 'DUMPFILE', 'INFORMATION_SCHEMA', 'LOAD', 'DATA', 'INFILE', 'FIELDS', 'LINES',
            'TERMINATED', 'ENCLOSED', 'ESCAPED', 'STARTING', 'IGNORE', 'REPLACE',
        ],
        QbConsts::DRIVER_PGSQL => [
            'COPY', 'PROGRAM', 'STDIN', 'STDOUT', 'PG_READ_FILE', 'PG_LS_DIR', 'PG_STAT_FILE', 'XMLPARSE',
            'XMLEXISTS', 'RETURNING', 'CONFLICT', 'NOTHING', 'EXCLUDED',
        ],
        QbConsts::DRIVER_CLICKHOUSE => [
            'FINAL', 'SAMPLE', 'PREWHERE', 'ARRAY', 'GLOBAL', 'LOCAL', 'SETTINGS', 'FORMAT', 'ENGINE', 'PARTITION',
            'OPTIMIZE', 'SYSTEM', 'KILL', 'ATTACH', 'DETACH', 'LIVE', 'MATERIALIZED',
        ],
        QbConsts::DRIVER_MSSQL => [
            'BULK', 'OPENROWSET', 'OPENDATASOURCE', 'OPENQUERY', 'OPENXML', 'XP_CMDSHELL', 'SP_EXECUTESQL',
            'RECONFIGURE', 'BACKUP', 'RESTORE', 'SHUTDOWN', 'SETUSER', 'DBCC', 'MERGE', 'OUTPUT',
        ],
        QbConsts::DRIVER_ORACLE => [
            'CONNECT', 'RESOURCE', 'DBA', 'SYSDBA', 'SYSOPER', 'DBMS_PIPE', 'DBMS_LOB', 'UTL_FILE', 'UTL_HTTP',
            'UTL_TCP', 'DBMS_SCHEDULER', 'DBMS_JOB', 'MERGE', 'DUAL', 'ROWNUM',
        ],
        QbConsts::DRIVER_SQLITE => [
            'ATTACH', 'DETACH', 'PRAGMA', 'VACUUM', 'REINDEX', 'ANALYZE', 'EXPLAIN',
            'AUTOINCREMENT', 'CONFLICT', 'ABORT',
        ],
    ];

    /** Comparison operators supported by all drivers. */
    public const array COMMON_COMPARISON_OPERATORS = [
        '=', '!=', '<>', '>', '<', '>=', '<=',
        'LIKE', 'NOT LIKE', 'IS', 'IS NOT', 'IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN',
    ];

    /** Additional comparison operators supported by each driver. */
    public const array COMPARISON_OPERATORS_BY_DRIVER = [
        QbConsts::DRIVER_MYSQL => [
            'REGEXP', 'NOT REGEXP', 'RLIKE', 'NOT RLIKE', 'SOUNDS LIKE', '&', '|', '^', '<<', '>>', 'DIV', 'MOD', '<=>',
        ],
        QbConsts::DRIVER_PGSQL => [
            'ILIKE', 'NOT ILIKE', 'SIMILAR TO', 'NOT SIMILAR TO', 'IS DISTINCT FROM', 'IS NOT DISTINCT FROM',
            '~', '~*', '!~', '!~*', '@>', '<@', '?', '?|', '?&', '->', '->>', '#>', '#>>', '&&', '||', '@?', '@@',
        ],
        QbConsts::DRIVER_CLICKHOUSE => [
            'GLOBAL IN', 'GLOBAL NOT IN', 'LIKE', 'NOT LIKE', 'ILIKE', 'NOT ILIKE', '=~', '!~',
        ],
        QbConsts::DRIVER_MSSQL => ['!<', '!>'],
        QbConsts::DRIVER_ORACLE => ['IS DISTINCT FROM', 'IS NOT DISTINCT FROM'],
        QbConsts::DRIVER_SQLITE => ['GLOB', 'NOT GLOB', 'MATCH', 'NOT MATCH', 'REGEXP', 'NOT REGEXP'],
    ];

    private function __construct() {}
}
