<?php

declare(strict_types=1);

namespace QBuilder\Tests;

use QBuilder\Condition\ConditionBy;
use QBuilder\Condition\ConditionJoin;
use QBuilder\Condition\Field;
use QBuilder\Exceptions\InvalidQueryException;
use QBuilder\Exceptions\MissingRequirementException;
use QBuilder\Exceptions\UnsupportedFeatureException;
use QBuilder\QbConsts;
use QBuilder\QueryBuilder;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * @internal
 */
#[Test]
final class ForUpdateTest
{
    #[DataProvider('provideLockingSelects')]
    public function testForUpdateWithOrderAndLimit(string $driver, int $offset, string $expected): void
    {
        $sql = (new QueryBuilder($driver))->select('id')->forUpdate()->from('orders')
            ->where()->eq('id', 7)->end()
            ->orderBy(ConditionBy::orderBy()->asc('id'))->limit(3, $offset)->forUpdate()->build(true)
        ;

        Assert::same($sql, $expected);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function provideLockingSelects(): iterable
    {
        yield 'mysql' => [
            QbConsts::DRIVER_MYSQL, 2,
            'SELECT `id` FROM `orders` WHERE (`id` = 7) ORDER BY `id` ASC LIMIT 2, 3 FOR UPDATE',
        ];
        yield 'postgresql' => [
            QbConsts::DRIVER_PGSQL, 2,
            'SELECT "id" FROM "orders" WHERE ("id" = 7) ORDER BY "id" ASC LIMIT 3 OFFSET 2 FOR UPDATE',
        ];
        yield 'oracle without server version' => [
            QbConsts::DRIVER_ORACLE, 0,
            'SELECT "ID" FROM "ORDERS" WHERE ("ID" = 7) ORDER BY "ID" ASC FETCH FIRST 3 ROWS ONLY FOR UPDATE',
        ];
        yield 'mssql' => [
            QbConsts::DRIVER_MSSQL, 2,
            'SELECT [id] FROM [orders] WITH (UPDLOCK) WHERE ([id] = 7) ORDER BY [id] ASC '
                . 'OFFSET 2 ROWS FETCH NEXT 3 ROWS ONLY',
        ];
    }

    public function testMysqlKeepsIndexHintAndGrouping(): void
    {
        $sql = (new QueryBuilder())->select('id')->distinct()->from('orders')->useIndex('ix')
            ->groupBy(ConditionBy::groupBy()->add('id'))->having()->gt('id', 1)->end()->forUpdate()->build(true)
        ;

        Assert::same($sql, 'SELECT DISTINCT `id` FROM `orders` USE INDEX (`ix`) '
            . 'GROUP BY `id` HAVING (`id` > 1) FOR UPDATE');
    }

    public function testPgsqlAllowsInnerJoinAndWithTies(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_PGSQL);
        $sql = $qb->select(Field::set('id', 'o'))->from('orders', 'o')
            ->innerJoin('users', 'u', ConditionJoin::create($qb, 'id', 'user_id', 'o'))
            ->orderBy(ConditionBy::orderBy()->asc('id', 'o'))->limitWithTies(3)->forUpdate()->build(true)
        ;

        Assert::same($sql, 'SELECT "o"."id" FROM "orders" AS "o" INNER JOIN "users" AS "u" '
            . 'ON ("u"."id" = "o"."user_id") ORDER BY "o"."id" ASC FETCH FIRST 3 ROWS WITH TIES FOR UPDATE');
    }

    public function testMssqlCombinesTableHintsPerSource(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_MSSQL);
        $sql = $qb->select(Field::set('id', 'o'))->from('orders', 'o')->forceIndex('ix_a')->forceIndex('ix_b')
            ->innerJoin('users', 'u', ConditionJoin::create($qb, 'id', 'user_id', 'o'))->forceIndex('pk_users')
            ->crossJoin('items', 'i')->limit(2)->forUpdate()->build(true)
        ;

        Assert::same($sql, 'SELECT TOP 2 [o].[id] FROM [orders] AS [o] WITH (UPDLOCK, INDEX([ix_a], [ix_b])) '
            . 'INNER JOIN [users] AS [u] WITH (UPDLOCK, INDEX([pk_users])) ON ([u].[id] = [o].[user_id]) '
            . 'CROSS JOIN [items] AS [i] WITH (UPDLOCK)');
    }

    public function testMssqlDoesNotAttachHintsToDerivedTables(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_MSSQL);
        $sub = $qb->subQuery()->select('id')->from('items')->forUpdate();
        $sql = $qb->select(Field::set('id', 's'))->from($sub, 's')->crossJoin('orders', 'o')->forUpdate()->build(true);

        Assert::same($sql, 'SELECT [s].[id] FROM (SELECT [id] FROM [items] WITH (UPDLOCK)) AS [s] '
            . 'CROSS JOIN [orders] AS [o] WITH (UPDLOCK)');
    }

    public function testResetClearsLockAndIncompatibleClauses(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_ORACLE);
        $qb->select('id')->from('items')->limitWithTies(1)->having()->gt('id', 0);
        $sql = $qb->select('id')->from('orders')->forUpdate()->build();
        Assert::same($sql, "SELECT \"ID\"\nFROM \"ORDERS\"\nFOR UPDATE");
        Assert::same($qb->select('id')->from('users')->build(true), 'SELECT "ID" FROM "USERS"');
    }

    public function testOutsideSelectIsInvalid(): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder())->update('orders')->forUpdate();
    }

    public function testMissingTableIsRejectedAtBuild(): void
    {
        $qb = (new QueryBuilder())->select('1')->forUpdate();
        Expect::exception(MissingRequirementException::class);
        $qb->build();
    }

    /**
     * @param \Closure(QueryBuilder): QueryBuilder $configure
     */
    #[DataProvider('provideUnsupportedCases')]
    public function testUnsupportedCombination(string $driver, \Closure $configure): void
    {
        $qb = (new QueryBuilder($driver))->select('id')->from('orders')->forUpdate();
        $configure($qb);
        Expect::exception(UnsupportedFeatureException::class);
        $qb->build();
    }

    /**
     * @return iterable<string, array{string, \Closure(QueryBuilder): QueryBuilder}>
     */
    public static function provideUnsupportedCases(): iterable
    {
        foreach ([QbConsts::DRIVER_SQLITE, QbConsts::DRIVER_CLICKHOUSE] as $driver) {
            yield $driver => [$driver, static fn (QueryBuilder $qb): QueryBuilder => $qb];
        }

        foreach ([QbConsts::DRIVER_PGSQL, QbConsts::DRIVER_ORACLE] as $driver) {
            yield $driver . ' distinct' => [$driver, static fn (QueryBuilder $qb): QueryBuilder => $qb->distinct()];
            yield $driver . ' group by' => [
                $driver,
                static fn (QueryBuilder $qb): QueryBuilder => $qb->groupBy(ConditionBy::groupBy()->add('id')),
            ];
            yield $driver . ' having' => [
                $driver, static fn (QueryBuilder $qb): QueryBuilder => $qb->having()->gt('id', 1)->end(),
            ];
        }

        yield 'oracle offset' => [
            QbConsts::DRIVER_ORACLE, static fn (QueryBuilder $qb): QueryBuilder => $qb->limit(2, 1),
        ];
        yield 'oracle with ties' => [
            QbConsts::DRIVER_ORACLE, static fn (QueryBuilder $qb): QueryBuilder => $qb->limitWithTies(2),
        ];
        yield 'postgresql left' => [
            QbConsts::DRIVER_PGSQL,
            static fn (QueryBuilder $qb): QueryBuilder => $qb->leftJoin('items', 'i', ConditionJoin::create($qb)),
        ];
        yield 'postgresql right' => [
            QbConsts::DRIVER_PGSQL,
            static fn (QueryBuilder $qb): QueryBuilder => $qb->rightJoin('items', 'i', ConditionJoin::create($qb)),
        ];
        yield 'postgresql full derived' => [
            QbConsts::DRIVER_PGSQL,
            static fn (QueryBuilder $qb): QueryBuilder => $qb->fullJoinFromSelect(
                $qb->subQuery()->select('id')->from('items'),
                'i',
                ConditionJoin::create($qb)
            ),
        ];
        yield 'mssql derived only' => [
            QbConsts::DRIVER_MSSQL,
            static fn (QueryBuilder $qb): QueryBuilder => $qb->from($qb->subQuery()->select('id')->from('items'), 'i'),
        ];
    }

    public function testOracleRejectsLockInFromSubquery(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_ORACLE);
        $sub = $qb->subQuery()->select('id')->from('orders')->forUpdate();
        Expect::exception(UnsupportedFeatureException::class);
        $qb->select('id')->from($sub, 's')->build();
    }

    public function testOracleRejectsLockInCondition(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_ORACLE);
        $sub = $qb->subQuery()->select('id')->from('orders')->forUpdate();
        Expect::exception(UnsupportedFeatureException::class);
        $qb->select('id')->from('items')->where()->exists($sub)->end()->build();
    }

    public function testOracleChecksScalarSubqueryAtBuild(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_ORACLE);
        $sub = $qb->subQuery()->select('id')->from('orders');
        $qb->select(Field::subquery($sub, 'order_id'))->from('items');
        $sub->forUpdate();
        Expect::exception(UnsupportedFeatureException::class);
        $qb->build();
    }

    public function testMysqlLocksOnlyTheRequestedBlock(): void
    {
        $qb = new QueryBuilder();
        $sub = $qb->subQuery()->select('id')->from('orders')->forUpdate();
        $sql = $qb->select('id')->from('items')->where()->inSubquery('order_id', $sub)->end()->build(true);

        Assert::same($sql, 'SELECT `id` FROM `items` WHERE (`order_id` IN (SELECT `id` FROM `orders` FOR UPDATE))');
    }

    public function testMysqlUnionRemembersWhichOperandWasLocked(): void
    {
        $qb = new QueryBuilder();
        $union = $qb->union()->all()->add($qb->select('id')->from('items')->forUpdate());
        Assert::same($union->build(), "SELECT `id`\nFROM `items`\nFOR UPDATE");
        $union->add($qb->select('id')->from('sales'));
        Assert::same($union->build(true), '(SELECT `id` FROM `items` FOR UPDATE) UNION ALL SELECT `id` FROM `sales`');
        $union->reset()->add($qb->select('id')->from('items'))->add($qb->select('id')->from('sales'));
        Assert::same($union->build(true), 'SELECT `id` FROM `items` UNION SELECT `id` FROM `sales`');
    }

    #[DataProvider('provideRestrictedUnionDrivers')]
    public function testUnionRejectsLockedOperand(string $driver): void
    {
        $qb = new QueryBuilder($driver);
        $union = $qb->union()->add($qb->select('id')->from('items'))
            ->add($qb->select('id')->from('sales')->forUpdate())
        ;
        Expect::exception(UnsupportedFeatureException::class);
        $union->build();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRestrictedUnionDrivers(): iterable
    {
        yield 'pgsql' => [QbConsts::DRIVER_PGSQL];
        yield 'oracle' => [QbConsts::DRIVER_ORACLE];
    }

    public function testMssqlUnionKeepsTableHint(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_MSSQL);
        $sql = $qb->union()->add($qb->select('id')->from('items'))
            ->add($qb->select('id')->from('sales')->forUpdate())->build(true)
        ;

        Assert::same($sql, 'SELECT [id] FROM [items] UNION SELECT [id] FROM [sales] WITH (UPDLOCK)');
    }

    public function testPgsqlRejectsLockedRecursiveCteMember(): void
    {
        $qb = new QueryBuilder(QbConsts::DRIVER_PGSQL);
        $cte = $qb->recursiveCte('tree')->baseQuery($qb->subQuery()->select('id')->from('items')->forUpdate())
            ->recursiveQuery($qb->subQuery()->select('id')->from('tree'))
            ->finalSelect($qb->subQuery()->select('id')->from('tree'))
        ;
        Expect::exception(UnsupportedFeatureException::class);
        $cte->build();
    }
}
