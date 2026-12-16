<?php

declare(strict_types=1);

namespace QBuilder\Tests;

use QBuilder\Exceptions\InvalidIdentifierException;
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
final class UpdateExpressionTest
{
    #[DataProvider('provideDialects')]
    public function testComputedAssignments(string $driver, string $expected): void
    {
        $sql = (new QueryBuilder($driver))->update('items')
            ->updateIncrement('n')->updateDecrement('v', 2.5)
            ->updateDateAdd('since', new \DateInterval('P1M2D'))
            ->updateDateSub('until_at', 1, QbConsts::INTERVAL_WEEK)
            ->where()->eq('id', 7)->end()->build(true)
        ;

        Assert::same($sql, $expected);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDialects(): iterable
    {
        yield 'mysql' => [
            QbConsts::DRIVER_MYSQL,
            'UPDATE `items` SET `n` = `n` + 1, `v` = `v` - 2.5, '
                . '`since` = DATE_ADD(DATE_ADD(`since`, INTERVAL 1 MONTH), INTERVAL 2 DAY), '
                . '`until_at` = DATE_SUB(`until_at`, INTERVAL 1 WEEK) WHERE (`id` = 7)',
        ];
        yield 'postgresql' => [
            QbConsts::DRIVER_PGSQL,
            'UPDATE "items" SET "n" = "n" + 1, "v" = "v" - 2.5, '
                . '"since" = "since" + INTERVAL \'1 month\' + INTERVAL \'2 day\', '
                . '"until_at" = "until_at" - INTERVAL \'1 week\' WHERE ("id" = 7)',
        ];
        yield 'sqlite' => [
            QbConsts::DRIVER_SQLITE,
            'UPDATE "items" SET "n" = "n" + 1, "v" = "v" - 2.5, '
                . '"since" = datetime(datetime("since", \'+1 months\'), \'+2 days\'), '
                . '"until_at" = datetime("until_at", \'-7 days\') WHERE ("id" = 7)',
        ];
        yield 'mssql' => [
            QbConsts::DRIVER_MSSQL,
            'UPDATE [items] SET [n] = [n] + 1, [v] = [v] - 2.5, '
                . '[since] = DATEADD(DAY, 2, DATEADD(MONTH, 1, [since])), '
                . '[until_at] = DATEADD(WEEK, -1, [until_at]) WHERE ([id] = 7)',
        ];
        yield 'oracle' => [
            QbConsts::DRIVER_ORACLE,
            'UPDATE "ITEMS" SET "N" = "N" + 1, "V" = "V" - 2.5, '
                . '"SINCE" = "SINCE" + NUMTOYMINTERVAL(1, \'MONTH\') + NUMTODSINTERVAL(2, \'DAY\'), '
                . '"UNTIL_AT" = "UNTIL_AT" - NUMTODSINTERVAL(7, \'DAY\') WHERE ("ID" = 7)',
        ];
        yield 'clickhouse' => [
            QbConsts::DRIVER_CLICKHOUSE,
            'ALTER TABLE `items` UPDATE `n` = `n` + 1, `v` = `v` - 2.5, '
                . '`since` = addDays(addMonths(`since`, 1), 2), '
                . '`until_at` = subtractWeeks(`until_at`, 1) WHERE (`id` = 7)',
        ];
    }

    public function testLastAssignmentWinsAcrossMethods(): void
    {
        $sql = (new QueryBuilder())->update('items')
            ->updateRow(['state' => 'ok', 'n' => 100, 'v' => null, 'due' => '2025-01-01'])
            ->updateIncrement('n', 5)->updateDecrement('n')
            ->updateIncrement('v', -1.5)->updateDecrement('other', -3)
            ->updateDateAdd('due', 3, QbConsts::INTERVAL_DAY)->updateDateSub('due', new \DateInterval('P1Y'))
            ->updateRow(['other' => null, 'comment' => 'n + 1'])->limit(2)->build(true)
        ;

        Assert::same($sql, 'UPDATE `items` SET `state` = \'ok\', `other` = NULL, `comment` = \'n + 1\', '
            . '`n` = `n` - 1, `v` = `v` + -1.5, `due` = DATE_SUB(`due`, INTERVAL 1 YEAR) LIMIT 2');
    }

    public function testScalarReplacesDateAndNothingLeaksToTheNextUpdate(): void
    {
        $qb = (new QueryBuilder())->update('t')->updateDateAdd('due', 1, QbConsts::INTERVAL_DAY)
            ->updateRow(['due' => null])->updateIncrement('qty')
        ;
        Assert::same($qb->build(true), 'UPDATE `t` SET `due` = NULL, `qty` = `qty` + 1');
        Expect::exception(MissingRequirementException::class);
        $qb->update('other')->build();
    }

    public function testFromSelectAndChangingDriver(): void
    {
        $qb = new QueryBuilder();
        $source = $qb->subQuery()->select('id')->from('batch');
        $sql = $qb->updateFromSelect('items', $source, ['n' => 10])->updateDecrement('n')->build(true);
        Assert::same($sql, 'UPDATE `items` SET `n` = `n` - 1 WHERE `id` IN ( SELECT `id` FROM `batch` )');

        $qb->update('items')->updateDateAdd('since', -2, QbConsts::INTERVAL_MINUTE)->updateIncrement('order', 0);
        $qb->setDriver(QbConsts::DRIVER_MSSQL);
        Assert::same(
            $qb->build(true),
            'UPDATE [items] SET [since] = DATEADD(MINUTE, -2, [since]), [order] = [order] + 0'
        );
    }

    public function testIntervalIsCapturedAtCallTimeAndUsesCalendarComponents(): void
    {
        $later = new \DateTimeImmutable('2026-03-05 12:34:56 UTC');
        $diff = $later->diff(new \DateTimeImmutable('2025-01-02 08:29:50 UTC'));
        $qb = (new QueryBuilder())->update('t')->updateDateAdd('a', $diff)->updateDateSub('b', $diff);
        $diff->invert = 0;
        $diff->d = 99;
        $sql = $qb->setDriver(QbConsts::DRIVER_PGSQL)->build(true);

        Assert::same($sql, 'UPDATE "t" SET "a" = "a" - INTERVAL \'1 year\' - INTERVAL \'2 month\' '
            . '- INTERVAL \'3 day\' - INTERVAL \'4 hour\' - INTERVAL \'5 minute\' - INTERVAL \'6 second\', '
            . '"b" = "b" + INTERVAL \'1 year\' + INTERVAL \'2 month\' + INTERVAL \'3 day\' '
            . '+ INTERVAL \'4 hour\' + INTERVAL \'5 minute\' + INTERVAL \'6 second\'');
    }

    public function testZeroShiftPreservesTheOriginalValue(): void
    {
        $sql = (new QueryBuilder(QbConsts::DRIVER_SQLITE))->update('t')
            ->updateDateSub('d', 0, QbConsts::INTERVAL_MONTH)->updateDateAdd('t', new \DateInterval('PT0S'))
            ->build(true)
        ;
        Assert::same($sql, 'UPDATE "t" SET "d" = "d", "t" = "t"');
    }

    #[DataProvider('provideInvalidIntervals')]
    public function testInvalidInterval(\DateInterval|int $value, ?string $unit): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder())->update('t')->updateDateSub('d', $value, $unit);
    }

    /**
     * @return iterable<string, array{\DateInterval|int, ?string}>
     */
    public static function provideInvalidIntervals(): iterable
    {
        yield 'missing unit' => [1, null];
        yield 'unsupported unit' => [1, 'QUARTER'];
        yield 'unit is not SQL' => [1, 'DAY) WHERE 1=1'];
        yield 'interval and unit' => [new \DateInterval('P1D'), QbConsts::INTERVAL_DAY];
        yield 'relative' => [\DateInterval::createFromDateString('next monday +3 days'), null];
        yield 'relative numeric' => [\DateInterval::createFromDateString('3 days'), null];
        yield 'integer minimum' => [PHP_INT_MIN, QbConsts::INTERVAL_DAY];

        $fraction = new \DateInterval('PT1S');
        $fraction->f = 0.5;
        yield 'fractional seconds' => [$fraction, null];
    }

    public function testOverflowConvertingWeeksToDays(): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder(QbConsts::DRIVER_SQLITE))->update('t')
            ->updateDateAdd('d', PHP_INT_MAX, QbConsts::INTERVAL_WEEK)->build()
        ;
    }

    #[DataProvider('provideInvalidFields')]
    public function testInvalidField(string $field): void
    {
        Expect::exception(InvalidIdentifierException::class);
        (new QueryBuilder())->update('t')->updateIncrement($field);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidFields(): iterable
    {
        yield 'empty' => [''];
        yield 'wildcard' => ['*'];
        yield 'qualified' => ['t.n'];
        yield 'assignment' => ['n = 0, v'];
        yield 'trailing newline' => ["n\n"];
    }

    public function testOutsideUpdate(): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder())->select()->from('t')->updateDateAdd('d', new \DateInterval('P1D'));
    }

    public function testNonFiniteIncrement(): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder())->update('t')->updateIncrement('n', INF);
    }

    public function testNonFiniteDecrement(): void
    {
        Expect::exception(InvalidQueryException::class);
        (new QueryBuilder())->update('t')->updateDecrement('n', NAN);
    }

    public function testClickhouseStillRequiresWhere(): void
    {
        Expect::exception(UnsupportedFeatureException::class);
        (new QueryBuilder(QbConsts::DRIVER_CLICKHOUSE))->update('t')->updateIncrement('n')->build();
    }
}
