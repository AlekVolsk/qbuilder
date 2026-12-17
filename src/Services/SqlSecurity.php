<?php

declare(strict_types=1);

namespace QBuilder\Services;

use QBuilder\Exceptions\InvalidIdentifierException;
use QBuilder\Exceptions\UnsupportedFeatureException;
use QBuilder\QbConsts;

/**
 * Service for safe SQL operations.
 * Protection against SQL injections for identifiers (tables, fields, aliases).
 *
 * @internal
 */
final class SqlSecurity
{
    /**
     * Validate identifier name (table, field, alias).
     * Only letters, numbers, underscores and dots are allowed.
     *
     * @param string $identifier    Name to validate
     * @param string $type          Identifier type (for error message)
     * @param string $driver        Database driver (mysql, pgsql, etc.)
     * @param bool   $willBeEscaped Whether identifier will be escaped with quotes (backticks, etc.)
     *
     * @return string Validated identifier
     *
     * @throws InvalidIdentifierException If identifier contains invalid characters
     */
    public static function validateIdentifier(
        string $identifier,
        string $type = 'identifier',
        string $driver = QbConsts::DRIVER_PDO_MYSQL,
        bool $willBeEscaped = true
    ): string {
        if ('' === $identifier || '0' === $identifier) {
            throw new InvalidIdentifierException("Empty {$type} is not allowed");
        }

        if (! $willBeEscaped) {
            $dangerousKeywords = self::getDangerousKeywords($driver);
            $upperIdentifier = strtoupper($identifier);

            foreach ($dangerousKeywords as $keyword) {
                if ($upperIdentifier === $keyword || str_starts_with($upperIdentifier, $keyword . ' ')) {
                    throw new InvalidIdentifierException(
                        "Invalid {$type}: '{$identifier}'. SQL keyword detected for driver '{$driver}'"
                    );
                }
            }
        }

        if (1 !== preg_match('/^[a-zA-Z0-9_.]+$/', $identifier)) {
            throw new InvalidIdentifierException(
                "Invalid {$type}: '{$identifier}'. Only alphanumeric characters, underscores, and dots are allowed"
            );
        }

        return $identifier;
    }

    /**
     * Validate table name.
     *
     * @param string $tableName     Table name
     * @param string $driver        Database driver
     * @param bool   $willBeEscaped Whether table name will be escaped with quotes
     *
     * @return string Validated table name
     *
     * @throws InvalidIdentifierException If table name contains invalid characters
     */
    public static function validateTableName(
        string $tableName,
        string $driver = QbConsts::DRIVER_PDO_MYSQL,
        bool $willBeEscaped = true
    ): string {
        return self::validateIdentifier($tableName, 'table name', $driver, $willBeEscaped);
    }

    /**
     * Validate field name.
     *
     * @param string $fieldName     Field name
     * @param string $driver        Database driver
     * @param bool   $willBeEscaped Whether field name will be escaped with quotes
     *
     * @return string Validated field name
     *
     * @throws InvalidIdentifierException If field name contains invalid characters
     */
    public static function validateFieldName(
        string $fieldName,
        string $driver = QbConsts::DRIVER_PDO_MYSQL,
        bool $willBeEscaped = true
    ): string {
        if ('*' === $fieldName) {
            return $fieldName;
        }

        return self::validateIdentifier($fieldName, 'field name', $driver, $willBeEscaped);
    }

    /**
     * Validate alias name.
     *
     * @param string $aliasName     Alias name
     * @param string $driver        Database driver
     * @param bool   $willBeEscaped Whether alias name will be escaped with quotes
     *
     * @return string Validated alias name
     *
     * @throws InvalidIdentifierException If alias name contains invalid characters
     */
    public static function validateAliasName(
        string $aliasName,
        string $driver = QbConsts::DRIVER_PDO_MYSQL,
        bool $willBeEscaped = true
    ): string {
        return self::validateIdentifier($aliasName, 'alias name', $driver, $willBeEscaped);
    }

    /**
     * Validate sort direction.
     *
     * @param string $direction Direction (ASC or DESC)
     *
     * @return string Validated direction
     *
     * @throws InvalidIdentifierException If direction is invalid
     */
    public static function validateOrderDirection(string $direction): string
    {
        $upper = strtoupper($direction);

        if ('ASC' !== $upper && 'DESC' !== $upper) {
            throw new InvalidIdentifierException(
                "Invalid order direction: '{$direction}'. Only ASC or DESC are allowed"
            );
        }

        return $upper;
    }

    /**
     * Validate comparison operator for specific driver.
     *
     * @param string $operator Comparison operator
     * @param string $driver   Database driver
     *
     * @return string Validated and normalized operator (uppercase)
     *
     * @throws InvalidIdentifierException If operator is invalid for the driver
     */
    public static function validateComparisonOperator(
        string $operator,
        string $driver = QbConsts::DRIVER_PDO_MYSQL
    ): string {
        $operatorUpper = strtoupper(trim($operator, QbConsts::TRIM_CHARACTERS));
        $validOperators = self::getValidComparisonOperators($driver);

        if (! \in_array($operatorUpper, $validOperators, true)) {
            throw new InvalidIdentifierException(
                "Invalid comparison operator: '{$operator}' for driver '{$driver}'. "
                    . 'Common operators: =, !=, <>, >, <, >=, <=, LIKE, NOT LIKE, IS, IS NOT, IN, NOT IN, BETWEEN'
            );
        }

        return $operatorUpper;
    }

    /**
     * Validate a field expression or the right-hand side of an assignment.
     *
     * The fragment must stay a single self-contained expression. Single- and double-quoted parts and
     * identifiers quoted with the driver quotes are skipped; the remaining code may not contain backslashes,
     * control characters, other quote characters, comments, statement separators, unbalanced
     * parentheses, a comma outside parentheses or any of the forbidden keywords.
     *
     * @param string       $fragment          SQL fragment
     * @param string       $openQuote         Opening identifier quote of the driver
     * @param string       $closeQuote        Closing identifier quote of the driver
     * @param list<string> $forbiddenKeywords Keywords not allowed outside literals and quoted identifiers
     * @param string       $type              Fragment type (for error message)
     * @param list<string> $topLevelKeywords  Keywords forbidden only outside parentheses
     *
     * @return string Validated fragment
     *
     * @throws InvalidIdentifierException If the fragment can leave its expression
     */
    public static function validateSqlFragment(
        string $fragment,
        string $openQuote,
        string $closeQuote,
        array $forbiddenKeywords,
        string $type = 'expression',
        array $topLevelKeywords = []
    ): string {
        if (0 !== preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\\\]/', $fragment)) {
            throw new InvalidIdentifierException("Invalid {$type}: backslashes and control characters are not allowed");
        }

        $code = self::stripQuotedParts($fragment, $openQuote, $closeQuote, $type);

        if (0 !== preg_match('/[\'"`\[\]{}$#;@]|--|\/\*|\*\//', $code)) {
            throw new InvalidIdentifierException(
                "Invalid {$type}: '{$fragment}'. Quotes, comments and statement separators are not allowed"
            );
        }

        $depth = 0;
        $topLevelCode = '';

        foreach (str_split($code) as $char) {
            if ('(' === $char) {
                ++$depth;
            } elseif (')' === $char) {
                --$depth;
            }

            if (0 === $depth && [] !== $topLevelKeywords) {
                $topLevelCode .= $char;
            }

            if ($depth < 0 || (',' === $char && 0 === $depth)) {
                throw new InvalidIdentifierException(
                    "Invalid {$type}: '{$fragment}'. The expression must not leave its own parentheses"
                );
            }
        }

        if (0 !== $depth) {
            throw new InvalidIdentifierException("Invalid {$type}: '{$fragment}'. Unbalanced parentheses");
        }

        foreach ([[$code, $forbiddenKeywords], [$topLevelCode, $topLevelKeywords]] as [$scope, $keywords]) {
            if ([] === $keywords) {
                continue;
            }

            $words = array_map(static fn (string $keyword): string => preg_quote($keyword, '/'), $keywords);
            if (0 !== preg_match('/\b(?:' . implode('|', $words) . ')\b/i', $scope)) {
                throw new InvalidIdentifierException("Invalid {$type}: '{$fragment}'. Forbidden SQL keyword");
            }
        }

        return $fragment;
    }

    /**
     * Get list of SQL functions for expression detection.
     *
     * @param string $driver Database driver
     *
     * @return array<string> List of SQL function names
     */
    public static function getSqlFunctions(string $driver = QbConsts::DRIVER_PDO_MYSQL): array
    {
        return array_merge(
            SqlConsts::COMMON_FUNCTIONS,
            self::forDriver(SqlConsts::FUNCTIONS_BY_DRIVER, $driver)
        );
    }

    /**
     * Escape identifiers in SQL expression.
     * Converts: DATE_FORMAT(table.field, "%Y") AS alias
     * To: DATE_FORMAT(`table`.`field`, "%Y") AS `alias`.
     *
     * @param string $expression SQL expression
     * @param string $quote      Quote character (backtick, double quote, etc.)
     * @param string $driver     Database driver
     *
     * @return string Expression with escaped identifiers
     */
    public static function escapeIdentifiersInExpression(
        string $expression,
        string $quote = '`',
        string $driver = QbConsts::DRIVER_PDO_MYSQL
    ): string {
        $sqlKeywords = self::getDangerousKeywords($driver, true);
        $result = '';
        $start = 0;
        $length = \strlen($expression);

        for ($position = 0; $position < $length; ++$position) {
            $char = $expression[$position];

            if (! isset(SqlConsts::CLOSING_QUOTES[$char])) {
                continue;
            }

            $result .= self::quoteExpressionCode(substr($expression, $start, $position - $start), $quote, $sqlKeywords);
            $closing = SqlConsts::CLOSING_QUOTES[$char];
            $end = self::findClosingQuote($expression, $position + 1, $closing, 'field expression');
            $result .= substr($expression, $position, $end - $position + 1);
            $position = $end;
            $start = $end + 1;
        }

        return $result . self::quoteExpressionCode(substr($expression, $start), $quote, $sqlKeywords);
    }

    /**
     * @param array<string> $sqlKeywords
     */
    private static function quoteExpressionCode(string $expression, string $quote, array $sqlKeywords): string
    {
        $closeQuote = '[' === $quote ? ']' : $quote;
        $quotedPattern = preg_quote($quote, '/');

        $pattern = '/(?<!' . $quotedPattern . ')\b([a-zA-Z_][a-zA-Z0-9_]*)\.([a-zA-Z_][a-zA-Z0-9_]*)\b(?!'
            . $quotedPattern . ')/';

        $expression = (string) preg_replace_callback(
            $pattern,
            static function ($matches) use ($quote, $closeQuote, $sqlKeywords) {
                $table = $matches[1];
                $field = $matches[2];

                if (\in_array(strtoupper($table), $sqlKeywords, true)) {
                    return $matches[0];
                }

                return $quote . $table . $closeQuote . '.' . $quote . $field . $closeQuote;
            },
            $expression
        );

        $singleFieldPattern = '/\b([A-Z_]+)\s*\(\s*(?<!' . $quotedPattern . ')([a-zA-Z_][a-zA-Z0-9_]*)(?!'
            . $quotedPattern . ')\s*\)/';

        return (string) preg_replace_callback(
            $singleFieldPattern,
            static function ($matches) use ($quote, $closeQuote, $sqlKeywords) {
                $func = $matches[1];
                $field = $matches[2];

                if (\in_array(strtoupper($field), $sqlKeywords, true) || is_numeric($field)) {
                    return $matches[0];
                }

                return $func . '(' . $quote . $field . $closeQuote . ')';
            },
            $expression
        );
    }

    /**
     * Get dangerous keywords and SQL functions for specific driver.
     *
     * @param string $driver           Driver name (mysql, pgsql, clickhouse, etc.)
     * @param bool   $includeFunctions Include SQL functions in the list
     *
     * @return array<string> List of dangerous keywords and optionally functions
     */
    private static function getDangerousKeywords(string $driver, bool $includeFunctions = false): array
    {
        return array_merge(
            SqlConsts::COMMON_DANGEROUS_KEYWORDS,
            self::forDriver(SqlConsts::DANGEROUS_KEYWORDS_BY_DRIVER, $driver),
            $includeFunctions ? self::getSqlFunctions($driver) : []
        );
    }

    /**
     * Get valid comparison operators for specific driver.
     *
     * @param string $driver Database driver
     *
     * @return array<string> List of valid operators
     */
    private static function getValidComparisonOperators(string $driver): array
    {
        return array_merge(
            SqlConsts::COMMON_COMPARISON_OPERATORS,
            self::forDriver(SqlConsts::COMPARISON_OPERATORS_BY_DRIVER, $driver)
        );
    }

    /**
     * @param array<string, list<string>> $byDriver
     *
     * @return list<string>
     */
    private static function forDriver(array $byDriver, string $driver): array
    {
        $dialect = QbConsts::DRIVER_PDO_MYSQL === $driver ? QbConsts::DRIVER_MYSQL : $driver;

        return $byDriver[$dialect] ?? throw new UnsupportedFeatureException("Unsupported database driver: '{$driver}'");
    }

    /**
     * Replace quoted parts with neutral tokens.
     *
     * @throws InvalidIdentifierException If a literal or an identifier is not closed
     */
    private static function stripQuotedParts(
        string $fragment,
        string $openQuote,
        string $closeQuote,
        string $type
    ): string {
        $code = '';
        $length = \strlen($fragment);
        $position = 0;

        while ($position < $length) {
            $char = $fragment[$position];

            if ("'" === $char || '"' === $char) {
                $position = self::findClosingQuote($fragment, $position + 1, $char, $type);
                $code .= ' 0 ';
            } elseif ($openQuote === $char) {
                $position = self::findClosingQuote($fragment, $position + 1, $closeQuote, $type);
                $code .= ' q ';
            } else {
                $code .= $char;
            }

            ++$position;
        }

        return $code;
    }

    /**
     * Find the closing quote, a doubled quote is an escaped one.
     *
     * @throws InvalidIdentifierException If the quote is not closed
     */
    private static function findClosingQuote(string $fragment, int $offset, string $quote, string $type): int
    {
        while (true) {
            $position = strpos($fragment, $quote, $offset);

            if (false === $position) {
                throw new InvalidIdentifierException("Invalid {$type}: '{$fragment}'. Unterminated quote");
            }

            if (($fragment[$position + 1] ?? '') !== $quote) {
                return $position;
            }

            $offset = $position + 2;
        }
    }
}
