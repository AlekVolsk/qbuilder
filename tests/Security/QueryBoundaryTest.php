<?php

declare(strict_types=1);

namespace QBuilder\Tests\Security;

use QBuilder\Condition\ConditionBy;
use QBuilder\Condition\ConditionJoin;
use QBuilder\Condition\Field;
use QBuilder\Exceptions\InvalidIdentifierException;
use QBuilder\Exceptions\InvalidQueryException;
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
final class QueryBoundaryTest
{
    #[DataProvider('provideFieldBoundaries')]
    public function testFieldCannotLeaveItsExpression(string $driver, string $entry, string $input): void
    {
        $qb = new QueryBuilder($driver);
        Expect::exception(InvalidIdentifierException::class);
        $field = Field::set($input);
        match ($entry) {
            'select' => $qb->select($field)->from('items')->build(),
            'where' => $qb->delete('items')->where()->eq($field, 1)->end()->build(),
            'having' => $qb->select('id')->from('items')->having()->gt($field, 1)->end()->build(),
            'join' => $qb->select('id')->from('items')->innerJoin(
                'other',
                'o',
                ConditionJoin::create($qb)->eq($field, 1)
            )->build(),
            default => throw new \LogicException('Unknown field entry'),
        };
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideFieldBoundaries(): iterable
    {
        foreach (array_unique(QbConsts::getSupportedDrivers()) as $driver) {
            foreach (['select', 'where', 'having', 'join'] as $entry) {
                $inputs = [
                    'id + 0, secret', 'id + 0) OR (1 = 1', 'COUNT(*) FROM other', 'SUM(amount) WHERE active = 1',
                    '(SELECT secret FROM other)', 'id + 0 -- comment',
                ];
                foreach ($inputs as $index => $input) {
                    yield $driver . '/' . $entry . '/' . $index => [$driver, $entry, $input];
                }
            }
        }
    }

    #[DataProvider('provideDynamicNames')]
    public function testIdentifierDoesNotAcceptExpressions(string $input): void
    {
        Expect::exception(InvalidIdentifierException::class);
        (new QueryBuilder())->select(Field::identifier($input))->from('items')->build();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDynamicNames(): iterable
    {
        foreach (['*', '1', 'price * qty', 'COUNT(*)', 'a.id', "id\n", 'CASE WHEN a > 0 THEN a END'] as $input) {
            yield $input => [$input];
        }
    }

    public function testIdentifiersAndTrustedExpressionsHaveSeparatePaths(): void
    {
        $sql = (new QueryBuilder())->select(
            Field::identifier('order', 'i', 'column_name'),
            Field::set('SUM(price * qty)', '', 'total')
        )->from('items', 'i')
            ->where()->gt(Field::set('price * qty'), 5)->end()->build(true)
        ;
        Assert::same($sql, 'SELECT `i`.`order` AS `column_name`, SUM(price * qty) AS `total` '
            . 'FROM `items` AS `i` WHERE (price * qty > 5)');
    }

    public function testMssqlExpressionFormattingKeepsLiteralsAndClosesIdentifierQuotes(): void
    {
        $sql = (new QueryBuilder(QbConsts::DRIVER_MSSQL))->select(
            Field::set("COALESCE(NULL, 'u.id MAX(price)')", '', 'literal_value'),
            Field::set('MAX(i.price)', '', 'maximum')
        )->from('items', 'i')->build(true);
        Assert::same($sql, "SELECT COALESCE(NULL, 'u.id MAX(price)') AS [literal_value], "
            . 'MAX([i].[price]) AS [maximum] FROM [items] AS [i]');
    }

    public function testAliasMutationIsValidated(): void
    {
        $field = Field::identifier('id');
        Expect::exception(InvalidIdentifierException::class);
        $field->setFieldAlias('a, b');
    }

    public function testInsertFromCannotEraseMutationSelection(): void
    {
        $qb = new QueryBuilder();
        $source = $qb->subQuery()->select('id')->from('batch');
        foreach ([false, true] as $delete) {
            $delete ? $qb->deleteFromSelect('items', $source) : $qb->updateFromSelect('items', $source, ['v' => 1]);

            try {
                $qb->insertFrom($source);
                Assert::fail('insertFrom() accepted a mutation');
            } catch (InvalidQueryException) {
                Assert::same($qb->build(true), $delete
                    ? 'DELETE FROM `items` WHERE `id` IN ( SELECT `id` FROM `batch` )'
                    : 'UPDATE `items` SET `v` = 1 WHERE `id` IN ( SELECT `id` FROM `batch` )');
            }
        }
    }

    public function testNonSelectSourceIsRejectedWithoutReplacingTheInsert(): void
    {
        $qb = (new QueryBuilder())->insert('items')->insertRow(['id' => 1]);

        try {
            $qb->insertFrom((new QueryBuilder())->delete('other'));
            Assert::fail('insertFrom() accepted DELETE as a source');
        } catch (InvalidQueryException) {
            Assert::same($qb->build(true), 'INSERT INTO `items` (`id`) VALUES (1)');
        }
    }

    public function testDriverChangeIsRejectedBeforeDamagingExistingConditions(): void
    {
        $qb = (new QueryBuilder())->delete('items')->where()->eq('tenant', 1)->end();

        try {
            $qb->setDriver(QbConsts::DRIVER_PGSQL);
            Assert::fail('Changed dialect of an existing condition');
        } catch (InvalidQueryException) {
            Assert::same($qb->build(true), 'DELETE FROM `items` WHERE (`tenant` = 1)');
        }
    }

    public function testMysqlAliasesAndUnformattedAssignmentsAllowDriverSelection(): void
    {
        $qb = (new QueryBuilder())->select('id')->from('items')->where()->eq('tenant', 1)->end();
        $qb->setDriver(QbConsts::DRIVER_MYSQL);
        Assert::same($qb->build(true), 'SELECT `id` FROM `items` WHERE (`tenant` = 1)');
        $qb->update('items')->updateIncrement('v')->setDriver(QbConsts::DRIVER_PGSQL);
        Assert::same($qb->build(true), 'UPDATE "items" SET "v" = "v" + 1');
    }

    public function testDetachedJoinCannotCarryAnotherDialect(): void
    {
        $qb = new QueryBuilder();
        $join = ConditionJoin::create($qb, 'id', 'id', 'items');
        $qb->setDriver(QbConsts::DRIVER_PGSQL);
        Expect::exception(InvalidQueryException::class);
        $qb->select('id')->from('items')->innerJoin('other', 'o', $join)->build();
    }

    public function testUnionRemembersTheDialectOfItsStoredSql(): void
    {
        $qb = new QueryBuilder();
        $union = $qb->union()->add('SELECT 1');
        $qb->setDriver(QbConsts::DRIVER_PGSQL);
        Expect::exception(InvalidQueryException::class);
        $union->build();
    }

    #[DataProvider('provideNestedEntries')]
    public function testNestedQueryCannotUseAnotherDialect(string $entry): void
    {
        $qb = new QueryBuilder();
        $source = (new QueryBuilder(QbConsts::DRIVER_PGSQL))->select('id')->from('other');
        Expect::exception(InvalidQueryException::class);
        match ($entry) {
            'from' => $qb->select('id')->from($source, 's')->build(),
            'condition' => $qb->delete('items')->where()->inSubquery('id', $source)->end()->build(),
            'scalar' => $qb->select(Field::subquery($source, 'v'))->from('items')->build(),
            'insert' => $qb->insert('items')->insertFrom($source)->build(),
            'update' => $qb->updateFromSelect('items', $source, ['v' => 1])->build(),
            'union' => $qb->union()->add($source)->build(),
            default => throw new \LogicException('Unknown nested query entry'),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNestedEntries(): iterable
    {
        foreach (['from', 'condition', 'scalar', 'insert', 'update', 'union'] as $entry) {
            yield $entry => [$entry];
        }
    }

    public function testConflictHandlerCannotUseAnotherDialect(): void
    {
        $conflict = (new QueryBuilder())->conflictBuilder()->set('v', 1);
        $qb = (new QueryBuilder(QbConsts::DRIVER_PGSQL))->insert('items')->insertRow(['id' => 1]);
        Expect::exception(InvalidQueryException::class);
        $qb->insertConflictHandler($conflict)->build();
    }

    public function testRemovingTheLimitDoesNotLeaveAMutationRestriction(): void
    {
        $qb = (new QueryBuilder(QbConsts::DRIVER_PGSQL))->update('items')->updateRow(['v' => 1])
            ->where()->eq('tenant', 1)->end()->limit(2)->limit(0)
        ;
        Assert::same($qb->build(true), 'UPDATE "items" SET "v" = 1 WHERE ("tenant" = 1)');
    }

    public function testQuotedNamesAreNotInterpretedAsFunctionsOrAccessControl(): void
    {
        $qb = new QueryBuilder();
        Assert::same($qb->select('id')->from('LOAD_FILE')->build(true), 'SELECT `id` FROM `LOAD_FILE`');
        $sql = $qb->select('id')->from('INFORMATION_SCHEMA')->build(true);
        Assert::same($sql, 'SELECT `id` FROM `INFORMATION_SCHEMA`');
    }

    #[DataProvider('provideMutationLimits')]
    public function testSupportedMutationLimit(string $driver, string $update, string $delete): void
    {
        $qb = new QueryBuilder($driver);
        $sql = $qb->update('items')->updateRow(['v' => 1])->where()->eq('active', 1)->end()->limit(2)->build(true);
        Assert::same($sql, $update);
        Assert::same($qb->delete('items')->where()->eq('active', 1)->end()->limit(2)->build(true), $delete);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideMutationLimits(): iterable
    {
        yield 'mysql' => [QbConsts::DRIVER_MYSQL,
            'UPDATE `items` SET `v` = 1 WHERE (`active` = 1) LIMIT 2',
            'DELETE FROM `items` WHERE (`active` = 1) LIMIT 2'];
        yield 'mssql' => [QbConsts::DRIVER_MSSQL,
            'UPDATE TOP (2) [items] SET [v] = 1 WHERE ([active] = 1)',
            'DELETE TOP (2) FROM [items] WHERE ([active] = 1)'];
    }

    #[DataProvider('provideUnsupportedLimits')]
    public function testUnsupportedMutationLimitIsNotIgnored(
        string $driver,
        bool $delete,
        int $offset,
        bool $ties
    ): void {
        $qb = new QueryBuilder($driver);
        $delete ? $qb->delete('items') : $qb->update('items')->updateRow(['v' => 1]);
        $qb->where()->eq('active', 1)->end()->orderBy(ConditionBy::orderBy()->asc('id'));
        $ties ? $qb->limitWithTies(2) : $qb->limit(2, $offset);
        Expect::exception(UnsupportedFeatureException::class);
        $qb->build();
    }

    /**
     * @return iterable<string, array{string, bool, int, bool}>
     */
    public static function provideUnsupportedLimits(): iterable
    {
        foreach (array_unique(QbConsts::getSupportedDrivers()) as $driver) {
            foreach ([false, true] as $delete) {
                yield $driver . '/' . (int) $delete . '/offset' => [$driver, $delete, 1, false];
                yield $driver . '/' . (int) $delete . '/ties' => [$driver, $delete, 0, true];
                $supported = [QbConsts::DRIVER_MYSQL, QbConsts::DRIVER_PDO_MYSQL, QbConsts::DRIVER_MSSQL];
                if (! \in_array($driver, $supported, true)) {
                    yield $driver . '/' . (int) $delete . '/limit' => [$driver, $delete, 0, false];
                }
            }
        }
    }
}
