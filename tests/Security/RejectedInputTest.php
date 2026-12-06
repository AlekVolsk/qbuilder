<?php

declare(strict_types=1);

namespace QBuilder\Tests\Security;

use QBuilder\Condition\ConditionBy;
use QBuilder\Exceptions\InvalidIdentifierException;
use QBuilder\Exceptions\InvalidQueryException;
use QBuilder\QueryBuilder;
use Testo\Assert\ExpectException;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * @internal
 */
#[Test]
final class RejectedInputTest
{
    #[DataProvider('provideIdentifiers')]
    #[ExpectException(InvalidIdentifierException::class)]
    public function testIdentifierCannotIntroduceSql(string $driver, string $entry, string $input): void
    {
        $qb = new QueryBuilder($driver);
        match ($entry) {
            'table' => $qb->select('id')->from($input)->build(),
            'alias' => $qb->select('id')->from('qbs_values', $input)->build(),
            'condition' => $qb->select('id')->from('qbs_values')->where()->eq($input, 1)->end()->build(),
            'update field' => $qb->update('qbs_values')->updateRow([$input => 1])->build(),
            'insert field' => $qb->insert('qbs_values')->insertRow([$input => 1])->build(),
            'direction' => $qb->select('id')->from('qbs_values')
                ->orderBy(ConditionBy::orderBy()->add('id', '', $input))->build(),
            default => throw new \RuntimeException('Unknown identifier entry: ' . $entry),
        };
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideIdentifiers(): iterable
    {
        foreach (['pdomysql', 'pgsql', 'sqlite', 'dblib', 'oci', 'clickhouse'] as $driver) {
            foreach (['table', 'alias', 'condition', 'update field', 'insert field', 'direction'] as $entry) {
                foreach (["id' OR 1=1 -- ", 'id; SELECT 1', 'id/*comment*/', 'id`"[]', "id\0suffix"] as $i => $input) {
                    yield $driver . ' / ' . $entry . ' / ' . $i => [$driver, $entry, $input];
                }
            }
        }
    }

    #[DataProvider('provideFragments')]
    #[ExpectException(InvalidIdentifierException::class)]
    public function testFragmentCannotLeaveAssignment(string $driver, string $method, string $input): void
    {
        $qb = (new QueryBuilder($driver))->insert('qbs_values')->insertRow(['id' => 1, 'counter' => 0]);
        $conflict = $qb->conflictBuilder();
        match ($method) {
            'expression' => $conflict->expression('counter', $input),
            'sqlFunction' => $conflict->sqlFunction('counter', $input),
            'caseExpression' => $conflict->caseExpression('counter', [$input]),
            default => throw new \RuntimeException('Unknown fragment method: ' . $method),
        };
        $qb->insertConflictHandler($conflict)->build();
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideFragments(): iterable
    {
        $inputs = [
            '1, tenant = 2',
            '1); SELECT 1; -- ',
            '(SELECT counter FROM qbs_values)',
            '1 /* comment */',
            "1\0",
            '1) + (2',
        ];
        foreach (['pdomysql', 'pgsql', 'sqlite', 'dblib', 'oci'] as $driver) {
            foreach (['expression', 'sqlFunction', 'caseExpression'] as $method) {
                foreach ($inputs as $i => $input) {
                    $fragment = 'caseExpression' === $method ? 'WHEN 1=1 THEN ' . $input : $input;
                    yield $driver . ' / ' . $method . ' / ' . $i => [$driver, $method, $fragment];
                }
            }
        }
    }

    #[DataProvider('provideInvalidOperands')]
    #[ExpectException(InvalidQueryException::class)]
    public function testNumericOperandRejectsSql(string $driver, string $method, float|string $value): void
    {
        $conflict = (new QueryBuilder($driver))->conflictBuilder();
        if ('increment' === $method) {
            // @phpstan-ignore argument.type (deliberately invalid runtime input)
            $conflict->increment('counter', $value);
        } else {
            // @phpstan-ignore argument.type (deliberately invalid runtime input)
            $conflict->decrement('counter', $value);
        }
    }

    /**
     * @return iterable<string, array{string, string, float|string}>
     */
    public static function provideInvalidOperands(): iterable
    {
        foreach (['pdomysql', 'pgsql', 'sqlite', 'dblib', 'oci'] as $driver) {
            foreach (['increment', 'decrement'] as $method) {
                foreach (['1 OR 1=1', '1, tenant=2', '1; SELECT 1', '', INF, NAN] as $i => $value) {
                    yield $driver . ' / ' . $method . ' / ' . $i => [$driver, $method, $value];
                }
            }
        }
    }
}
