<?php

declare(strict_types=1);

namespace QBuilder\Drivers;

use QBuilder\Builder\NestedSelect;
use QBuilder\Condition\ConditionBuilder;
use QBuilder\Condition\ConditionJoin;
use QBuilder\Exceptions\MissingRequirementException;
use QBuilder\Exceptions\UnsupportedFeatureException;
use QBuilder\QueryBuilder;
use QBuilder\Services\SqlCompactor;
use QBuilder\Services\SqlSecurity;

/**
 * Abstract SQL builder with common logic for all database drivers.
 *
 * Provides base implementation for building SQL queries from QueryBuilder state.
 * Specific drivers can override methods to implement database-specific syntax.
 *
 * @internal
 */
abstract class AbstractSqlBuilder implements SqlBuilderInterface
{
    protected SqlCompactor $compactor;

    public function __construct(
        protected QueryBuilder $queryBuilder,
        protected DriverInterface $driver
    ) {
        $this->compactor = new SqlCompactor($driver->usesBackslashEscapes());
    }

    public function build(bool $compact = false): string
    {
        $this->assertStatementHasData();

        $sql = match ($this->queryBuilder->getType()) {
            'SELECT' => $this->buildSelect(),
            'INSERT' => $this->buildInsert(),
            'UPDATE' => $this->buildUpdate(),
            'DELETE' => $this->buildDelete(),
            'PROCEDURE' => $this->buildProcedure(),
            default => '',
        };

        if ($compact && '' !== $sql) {
            $sql = $this->compactor->compact($sql);
        }

        return $sql;
    }

    public function buildSelect(): string
    {
        $sql = 'SELECT ';

        if ($this->queryBuilder->getDistinctEnabled()) {
            $sql .= 'DISTINCT ';
        }

        $sql .= $this->buildSelectFields();
        $sql .= $this->buildFromClause();
        $sql .= $this->buildJoinClauses();
        $sql .= $this->buildWhereClause();
        $sql .= $this->buildGroupByClause();
        $sql .= $this->buildHavingClause();
        $sql .= $this->buildOrderByClause();
        $sql .= $this->buildLimitClause();

        if ($this->queryBuilder->isForUpdate()) {
            $sql .= $this->buildForUpdateClause();
        }

        return $sql;
    }

    public function buildInsert(): string
    {
        $fromTable = $this->queryBuilder->getFromTable();
        $sql = 'INSERT INTO ' . $this->driver->quoteName($fromTable);

        $insertData = $this->queryBuilder->getInsertData();
        $insertRows = $this->queryBuilder->getInsertRows();
        $insertFields = $this->queryBuilder->getInsertFields();

        if (($insertData['_subquery'] ?? null) instanceof QueryBuilder) {
            return $this->buildInsertFromSubquery($sql, $insertData['_subquery'], $insertData['_fields'] ?? []);
        }

        return $this->buildInsertRows($sql, $insertRows, $insertFields);
    }

    public function buildUpdate(): string
    {
        $fromTable = $this->queryBuilder->getFromTable();
        $sql = 'UPDATE' . $this->buildMutationTop() . ' ' . $this->driver->quoteName($fromTable);

        $sql .= "\nSET " . $this->buildUpdateSets();

        return $sql . $this->buildMutationWhereClause() . $this->buildMutationLimit();
    }

    public function buildDelete(): string
    {
        $fromTable = $this->queryBuilder->getFromTable();
        $sql = 'DELETE' . $this->buildMutationTop() . ' FROM ' . $this->driver->quoteName($fromTable);

        return $sql . $this->buildMutationWhereClause() . $this->buildMutationLimit();
    }

    abstract public function buildProcedure(): string;

    protected function buildMutationTop(): string
    {
        return '';
    }

    protected function buildMutationLimit(): string
    {
        if (null !== $this->queryBuilder->getLimitValue()) {
            throw new UnsupportedFeatureException(
                $this->queryBuilder->getDriver() . ' does not support LIMIT on UPDATE or DELETE in QBuilder'
            );
        }

        return '';
    }

    protected function buildForUpdateClause(): string
    {
        throw new UnsupportedFeatureException($this->queryBuilder->getDriver() . ' does not support FOR UPDATE');
    }

    protected function validateLockableRows(): void
    {
        if (
            $this->queryBuilder->getDistinctEnabled()
            || [] !== $this->queryBuilder->getGroupBy()
            || true === $this->queryBuilder->getHavingBuilder()?->hasConditions()
        ) {
            throw new UnsupportedFeatureException(
                $this->queryBuilder->getDriver() . ' does not support FOR UPDATE with DISTINCT, GROUP BY or HAVING'
            );
        }
    }

    /**
     * Build SELECT fields clause.
     */
    protected function buildSelectFields(): string
    {
        $selectFields = $this->queryBuilder->getSelectFields();

        $fields = [];

        foreach ($selectFields as $field) {
            $fields[] = $this->formatField($field);
        }

        return implode(', ', $fields);
    }

    /**
     * Build FROM clause.
     */
    protected function buildFromClause(): string
    {
        $fromTable = $this->queryBuilder->getFromTable();

        if ('' === $fromTable || '0' === $fromTable) {
            return '';
        }

        $sql = "\nFROM ";

        if ($this->queryBuilder->isFromSubquery()) {
            $sql .= $fromTable;
        } else {
            $sql .= $this->driver->quoteName($fromTable);
        }

        $fromAlias = $this->queryBuilder->getFromAlias();

        if ('' !== $fromAlias && '0' !== $fromAlias) {
            $sql .= $this->getAliasKeyword() . $this->driver->quoteName($fromAlias);
        }

        return $sql . $this->driver->buildIndexHints(
            $this->queryBuilder->getFromIndexHints(),
            $this->queryBuilder->isForUpdate() && ! $this->queryBuilder->isFromSubquery()
        );
    }

    /**
     * Get alias keyword (AS or space).
     * Oracle doesn't use AS for table aliases.
     */
    protected function getAliasKeyword(): string
    {
        return ' AS ';
    }

    /**
     * Build JOIN clauses.
     */
    protected function buildJoinClauses(): string
    {
        $sql = '';

        foreach ($this->queryBuilder->getJoinClauses() as $position => $join) {
            $sql .= "\n" . $join['type'] . ' JOIN ' . $this->driver->quoteName($join['table']);

            if (! empty($join['alias']) && $join['alias'] !== $join['table']) {
                $sql .= $this->getAliasKeyword() . $this->driver->quoteName($join['alias']);
            }

            $sql .= $this->driver->buildIndexHints(
                $this->queryBuilder->getJoinIndexHints($position),
                $this->queryBuilder->isForUpdate()
            );

            if ('CROSS' !== $join['type'] && $join['conditions']->hasConditions()) {
                $tableOrAlias = ! empty($join['alias']) ? $join['alias'] : $join['table'];
                $join['conditions']->setJoinAlias($tableOrAlias);
                $sql .= ' ON' . $this->buildJoinConditions($join['conditions']);
            }
        }

        foreach ($this->queryBuilder->getJoinFromSelectClauses() as $join) {
            $source = NestedSelect::build($join['subQuery'], $this->queryBuilder);
            $sql .= "\n" . $join['type'] . ' JOIN (' . $source . ')';

            if (! empty($join['alias'])) {
                $sql .= $this->getAliasKeyword() . $this->driver->quoteName($join['alias']);
            }

            if ('CROSS' !== $join['type'] && $join['conditions']->hasConditions()) {
                $join['conditions']->setJoinAlias($join['alias']);
                $sql .= ' ON' . $this->buildJoinConditions($join['conditions']);
            }
        }

        return $sql;
    }

    /**
     * Build WHERE clause.
     */
    protected function buildWhereClause(): string
    {
        $whereBuilder = $this->queryBuilder->getWhereBuilder();

        if ($whereBuilder instanceof ConditionBuilder && $whereBuilder->hasConditions()) {
            return "\nWHERE" . $whereBuilder->build();
        }

        return '';
    }

    /**
     * Build GROUP BY clause.
     */
    protected function buildGroupByClause(): string
    {
        $groupBy = $this->queryBuilder->getGroupBy();

        if ([] === $groupBy) {
            return '';
        }

        $groups = [];

        foreach ($groupBy as $groupField) {
            if (! empty($groupField['table'])) {
                $groups[] = $this->driver->quoteName($groupField['table'] . '.' . $groupField['field']);
            } else {
                $groups[] = $this->driver->quoteName($groupField['field']);
            }
        }

        return "\nGROUP BY " . implode(', ', $groups);
    }

    /**
     * Build HAVING clause.
     */
    protected function buildHavingClause(): string
    {
        $havingBuilder = $this->queryBuilder->getHavingBuilder();

        if ($havingBuilder instanceof ConditionBuilder && $havingBuilder->hasConditions()) {
            return "\nHAVING" . $havingBuilder->build();
        }

        return '';
    }

    /**
     * Build ORDER BY clause.
     */
    protected function buildOrderByClause(): string
    {
        $orderBy = $this->queryBuilder->getOrderBy();

        if ([] === $orderBy) {
            return '';
        }

        $orders = [];

        foreach ($orderBy as $order) {
            if (! empty($order['table'])) {
                $fieldStr = $this->driver->quoteName($order['table'] . '.' . $order['field']);
            } else {
                $fieldStr = $this->driver->quoteName($order['field']);
            }
            $orders[] = $fieldStr . ' ' . $order['direction'];
        }

        return "\nORDER BY " . implode(', ', $orders);
    }

    /**
     * Build LIMIT clause.
     */
    protected function buildLimitClause(): string
    {
        $limitValue = $this->queryBuilder->getLimitValue();

        if (null !== $limitValue) {
            return $this->driver->getLimitSql(
                $limitValue,
                $this->queryBuilder->getOffsetValue(),
                $this->queryBuilder->isLimitWithTies()
            );
        }

        return '';
    }

    /**
     * Format field array for SELECT.
     *
     * @param array{
     *     field:string,
     *     table:string,
     *     alias:string,
     *     isExpression:?bool,
     *     isSubquery:?bool,
     *     subqueryObj:?QueryBuilder
     * } $field Field data
     *
     * @return string Formatted field
     */
    protected function formatField(array $field): string
    {
        if (($field['subqueryObj'] ?? null) instanceof QueryBuilder) {
            $subquerySql = '(' . NestedSelect::build($field['subqueryObj'], $this->queryBuilder) . ')';

            if (! empty($field['alias'])) {
                $subquerySql .= ' AS ' . $this->driver->quoteName($field['alias']);
            }

            return $subquerySql;
        }

        if (true === $field['isExpression']) {
            $fieldStr = SqlSecurity::escapeIdentifiersInExpression(
                $field['field'],
                $this->driver->getIdentifierQuote(),
                $this->queryBuilder->getDriver()
            );
        } else {
            if (! empty($field['table'])) {
                $fieldStr = $this->driver->quoteName($field['table'] . '.' . $field['field']);
            } else {
                $fieldStr = $this->driver->quoteName($field['field']);
            }
        }

        if (! empty($field['alias'])) {
            $fieldStr .= ' AS ' . $this->driver->quoteName($field['alias']);
        }

        return $fieldStr;
    }

    /**
     * Build JOIN conditions.
     *
     * @param ConditionJoin $conditions JOIN conditions
     *
     * @return string SQL for JOIN conditions
     */
    protected function buildJoinConditions(ConditionJoin $conditions): string
    {
        $conditions->assertDialect($this->queryBuilder->getDriver());

        return $conditions->build();
    }

    /**
     * Build INSERT ... SELECT.
     *
     * @param string $sql    Base INSERT SQL
     * @param mixed  $fields Target fields, empty for all
     */
    protected function buildInsertFromSubquery(string $sql, QueryBuilder $subQuery, mixed $fields): string
    {
        if (\is_array($fields) && [] !== $fields) {
            $validatedFields = array_map(
                fn (mixed $f): string => $this->driver->quoteName(
                    SqlSecurity::validateFieldName(\is_string($f) ? $f : '')
                ),
                $fields
            );
            $sql .= ' (' . implode(', ', $validatedFields) . ')';
        }

        return $sql . "\n" . NestedSelect::build($subQuery, $this->queryBuilder);
    }

    /**
     * Build INSERT with multiple rows.
     *
     * @param string                             $sql          Base INSERT SQL
     * @param array<int, array<string, ?scalar>> $insertRows   Rows to insert
     * @param array<int, string>                 $insertFields Field names
     *
     * @return string Complete INSERT SQL
     */
    protected function buildInsertRows(string $sql, array $insertRows, array $insertFields): string
    {
        $validatedFields = array_map(
            fn ($f): string => $this->driver->quoteName(SqlSecurity::validateFieldName($f)),
            $insertFields
        );
        $sql .= ' (' . implode(', ', $validatedFields) . ')';
        $sql .= "\nVALUES ";

        $allRows = [];

        foreach ($insertRows as $row) {
            $valuePlaceholders = [];

            foreach ($insertFields as $field) {
                $value = $row[$field] ?? null;
                $valuePlaceholders[] = $this->driver->formatValue($value);
            }
            $allRows[] = '(' . implode(', ', $valuePlaceholders) . ')';
        }

        $sql .= implode(",\n", $allRows);

        $conflictData = $this->queryBuilder->getInsertConflictData();

        if ('' !== $conflictData && '0' !== $conflictData) {
            $sql .= $this->buildInsertConflictSuffix($conflictData);
        }

        return $sql;
    }

    protected function buildUpdateSets(): string
    {
        $sets = [];

        foreach ($this->queryBuilder->getUpdateData() as $field => $value) {
            $validatedField = SqlSecurity::validateFieldName($field);
            $quotedField = $this->driver->quoteName($validatedField);
            $sets[] = $quotedField . ' = ' . $this->driver->formatValue($value);
        }

        foreach ($this->queryBuilder->getUpdateExpressions() as $field => $expression) {
            $quotedField = $this->driver->quoteName($field);
            $sets[] = $quotedField . ' = ' . $expression->build($quotedField, $this->driver);
        }

        return implode(', ', $sets);
    }

    /**
     * Keep every branch of the outer WHERE within the IDs selected by the subquery.
     */
    protected function buildMutationWhereClause(): string
    {
        if (null !== $this->queryBuilder->getOffsetValue() || $this->queryBuilder->isLimitWithTies()) {
            throw new UnsupportedFeatureException('UPDATE and DELETE do not support OFFSET or WITH TIES');
        }

        $selection = $this->queryBuilder->getMutationSelection();

        if (null === $selection) {
            return $this->buildWhereClause();
        }

        $sql = "\nWHERE " . $this->driver->quoteName($selection['field'])
            . " IN (\n" . NestedSelect::build($selection['source'], $this->queryBuilder) . "\n)";
        $where = $this->queryBuilder->getWhereBuilder();

        if ($where instanceof ConditionBuilder && $where->hasConditions()) {
            $sql .= ' AND (' . ltrim($where->build(), ' ') . ')';
        }

        return $sql;
    }

    /**
     * Build conflict handling clause appended after INSERT ... VALUES rows.
     *
     * @param string $conflictData Clause built by the conflict builder
     *
     * @return string SQL fragment
     */
    protected function buildInsertConflictSuffix(string $conflictData): string
    {
        return "\n" . $conflictData;
    }

    /**
     * @throws MissingRequirementException If a required table or assignment is missing
     */
    private function assertStatementHasData(): void
    {
        $type = $this->queryBuilder->getType();

        if ($this->queryBuilder->isForUpdate() && \in_array($this->queryBuilder->getFromTable(), ['', '0'], true)) {
            throw new MissingRequirementException('FOR UPDATE needs a table: use from()');
        }

        if (
            'INSERT' === $type
            && ! ($this->queryBuilder->getInsertData()['_subquery'] ?? null) instanceof QueryBuilder
            && [] === $this->queryBuilder->getInsertFields()
        ) {
            throw new MissingRequirementException('INSERT needs at least one field: use insertRow() or insertFrom()');
        }

        if (
            'UPDATE' === $type
            && [] === $this->queryBuilder->getUpdateData()
            && [] === $this->queryBuilder->getUpdateExpressions()
        ) {
            throw new MissingRequirementException('UPDATE needs at least one field assignment');
        }
    }
}
