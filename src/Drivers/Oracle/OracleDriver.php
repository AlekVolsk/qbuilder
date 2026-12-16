<?php

declare(strict_types=1);

namespace QBuilder\Drivers\Oracle;

use QBuilder\Builder\ConflictBuilderInterface;
use QBuilder\Builder\IntervalUnit;
use QBuilder\Drivers\AbstractDriver;
use QBuilder\Drivers\SqlBuilderInterface;
use QBuilder\QueryBuilder;

/**
 * Oracle driver for QueryBuilder.
 *
 * Implements specific SQL query building logic for Oracle Database.
 *
 * @internal
 */
final class OracleDriver extends AbstractDriver
{
    public function getSqlBuilder(QueryBuilder $queryBuilder): SqlBuilderInterface
    {
        return new OracleSqlBuilder($queryBuilder, $this);
    }

    public function getIdentifierQuote(): string
    {
        return '"';
    }

    public function getIdentifierCloseQuote(): string
    {
        return '"';
    }

    public function getValueQuote(): string
    {
        return "'";
    }

    public function escapeValue(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    public function buildDateShift(string $expression, int $amount, IntervalUnit $unit): string
    {
        if (IntervalUnit::Week === $unit) {
            $amount = IntervalUnit::weeksToDays($amount);
            $unit = IntervalUnit::Day;
        }

        $function = match ($unit) {
            IntervalUnit::Year, IntervalUnit::Month => 'NUMTOYMINTERVAL',
            default => 'NUMTODSINTERVAL',
        };

        return $expression . ($amount < 0 ? ' - ' : ' + ') . $function
            . '(' . $this->formatValue(abs($amount)) . ', ' . $this->formatValue($unit->value) . ')';
    }

    public function getLimitSql(int $limit, ?int $offset = null, bool $withTies = false): string
    {
        $rowsClause = $withTies ? ' ROWS WITH TIES' : ' ROWS ONLY';

        if (null !== $offset && $offset > 0) {
            return "\nOFFSET " . $offset . " ROWS\nFETCH NEXT " . $limit . $rowsClause;
        }

        return "\nFETCH FIRST " . $limit . $rowsClause;
    }

    /**
     * Create MERGE builder for handling INSERT conflicts.
     *
     * @param QueryBuilder $queryBuilder Parent QueryBuilder
     */
    public function createMergeBuilder(QueryBuilder $queryBuilder): OracleMergeBuilder
    {
        return new OracleMergeBuilder($queryBuilder, $this);
    }

    public function createConflictBuilder(QueryBuilder $queryBuilder): ConflictBuilderInterface
    {
        return $this->createMergeBuilder($queryBuilder);
    }

    protected function transformIdentifier(string $identifier): string
    {
        return strtoupper($identifier);
    }
}
