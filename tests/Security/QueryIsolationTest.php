<?php

declare(strict_types=1);

namespace QBuilder\Tests\Security;

use QBuilder\QbConsts;
use QBuilder\QueryBuilder;
use Testo\Assert;
use Testo\Core\Exception\SkipTest;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * @internal
 */
#[Test]
final class QueryIsolationTest
{
    #[DataProvider('provideValues')]
    public function testValuesCannotChangeQueryScope(string $mode, bool $compact, string $value): void
    {
        [$pdo, $driver] = $this->connect($mode);
        $this->createTable($pdo);
        $insert = $pdo->prepare('INSERT INTO qbs_values (id, tenant, payload, counter) VALUES (?, ?, ?, ?)');
        $insert->execute([1, 1, $value, 10]);
        $insert->execute([2, 2, $value, 20]);
        $insert->execute([3, 1, 'sentinel', 30]);

        $qb = (new QueryBuilder($driver))->select('id')->from('qbs_values');
        $qb->where()->eq('tenant', 1)->and()->eq('payload', $value);
        Assert::same($this->ids($pdo, $qb->build($compact)), [1]);

        $qb = (new QueryBuilder($driver))->select('id')->from('qbs_values');
        $qb->where()->eq('tenant', 1)->and()->in('payload', [$value]);
        Assert::same($this->ids($pdo, $qb->build($compact)), [1]);

        $qb = (new QueryBuilder($driver))->update('qbs_values')->updateRow(['counter' => 11]);
        $qb->where()->eq('tenant', 1)->and()->eq('payload', $value);
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[1, 1, $value, 11], [2, 2, $value, 20], [3, 1, 'sentinel', 30]]);

        $qb = (new QueryBuilder($driver))->delete('qbs_values');
        $qb->where()->eq('tenant', 1)->and()->eq('payload', $value);
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[2, 2, $value, 20], [3, 1, 'sentinel', 30]]);
    }

    #[DataProvider('provideValues')]
    public function testLikePreservesLiteralSearch(string $mode, bool $compact, string $value): void
    {
        [$pdo, $driver] = $this->connect($mode);
        $this->createTable($pdo);
        $insert = $pdo->prepare('INSERT INTO qbs_values VALUES (?, ?, ?, 0)');
        $insert->execute([1, 1, $value]);
        $insert->execute([2, 2, $value]);
        $insert->execute([3, 1, 'sentinel']);
        $qb = (new QueryBuilder($driver))->select('id')->from('qbs_values');
        $qb->where()->eq('tenant', 1)->and()->like('payload', $value);
        Assert::same($this->ids($pdo, $qb->build($compact)), [1]);
    }

    #[DataProvider('provideValues')]
    public function testWritesPreserveValuesAndOtherRows(string $mode, bool $compact, string $value): void
    {
        [$pdo, $driver] = $this->connect($mode);
        $this->createTable($pdo);
        $pdo->exec("INSERT INTO qbs_values VALUES (2, 2, 'sentinel', 20)");

        $qb = (new QueryBuilder($driver))->insert('qbs_values')
            ->insertRow(['id' => 1, 'tenant' => 1, 'payload' => $value, 'counter' => 10])
        ;
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[1, 1, $value, 10], [2, 2, 'sentinel', 20]]);

        $qb = (new QueryBuilder($driver))->update('qbs_values')->updateRow(['payload' => $value . ' updated']);
        $qb->where()->eq('id', 1);
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[1, 1, $value . ' updated', 10], [2, 2, 'sentinel', 20]]);

        $qb = (new QueryBuilder($driver))->insert('qbs_values')
            ->insertRow(['id' => 1, 'tenant' => 1, 'payload' => 'proposed', 'counter' => 0])
        ;
        $conflict = $qb->conflictBuilder()->conflictTarget(['id'])->set('payload', $value);
        $qb->insertConflictHandler($conflict);
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[1, 1, $value, 10], [2, 2, 'sentinel', 20]]);
    }

    public function testMysqlNoBackslashEscapesKeepsBackslashesInsideLiteral(): void
    {
        [$pdo, $driver] = $this->connect('mysql no backslash escapes');
        $this->createTable($pdo);
        $value = "\\' OR 1=1 -- ";
        $insert = $pdo->prepare('INSERT INTO qbs_values VALUES (?, ?, ?, 0)');
        $insert->execute([1, 1, str_replace('\\', '\\\\', $value)]);
        $insert->execute([2, 2, 'sentinel']);
        foreach ([false, true] as $compact) {
            $qb = (new QueryBuilder($driver))->select('id')->from('qbs_values');
            $qb->where()->eq('payload', $value);
            Assert::same($this->ids($pdo, $qb->build($compact)), [1]);
            Assert::same($this->rows($pdo), [
                [1, 1, str_replace('\\', '\\\\', $value), 0],
                [2, 2, 'sentinel', 0],
            ]);
        }
    }

    #[DataProvider('provideModes')]
    public function testLikeWildcardsAreLiteral(string $mode, bool $compact): void
    {
        [$pdo, $driver] = $this->connect($mode);
        $this->createTable($pdo);
        $insert = $pdo->prepare('INSERT INTO qbs_values VALUES (?, 1, ?, 0)');
        foreach ([1 => 'prefix a%_! suffix', 2 => 'prefix abc suffix', 3 => 'prefix aZZ! suffix'] as $id => $text) {
            $insert->execute([$id, $text]);
        }

        $qb = (new QueryBuilder($driver))->select('id')->from('qbs_values');
        $qb->where()->like('payload', 'a%_!');
        Assert::same($this->ids($pdo, $qb->build($compact)), [1]);
    }

    #[DataProvider('provideModes')]
    public function testNumericOperandsOnlyChangeTargetCounter(string $mode, bool $compact): void
    {
        [$pdo, $driver] = $this->connect($mode);
        $this->createTable($pdo);
        $pdo->exec("INSERT INTO qbs_values VALUES (1, 1, 'target', 10), (2, 2, 'sentinel', 20)");
        $qb = (new QueryBuilder($driver))->insert('qbs_values')
            ->insertRow(['id' => 1, 'tenant' => 1, 'payload' => 'unused', 'counter' => 0])
        ;
        $conflict = $qb->conflictBuilder()->conflictTarget(['id'])->increment('counter', ' 2.5e1 ');
        $qb->insertConflictHandler($conflict);
        $pdo->exec($qb->build($compact));
        Assert::same($this->rows($pdo), [[1, 1, 'target', 35], [2, 2, 'sentinel', 20]]);
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function provideValues(): iterable
    {
        $values = [
            'quote predicate' => "' OR 1=1 -- ",
            'closed condition predicate' => "' OR 1=1) -- ",
            'double quote' => '" OR "1"="1',
            'statement separator' => "'; UPDATE qbs_values SET counter=99; -- ",
            'comment' => "x'/**/OR/**/1=1#",
            'parentheses' => "') OR (1=1) -- ",
            'backslash quote' => "\\' OR 1=1 -- ",
            'wildcards' => '%_![]',
            'control whitespace' => "line\nquote'\r\tend\f",
            'unicode' => 'текст ’＇ ; —',
        ];
        foreach (["'", '"', '\\', ';', '--', '/*', '*/', '#'] as $index => $token) {
            $values['combined ' . $index] = 'left' . $token . "'\\" . $token . 'right';
        }

        foreach (self::provideModes() as $modeLabel => [$mode, $compact]) {
            foreach ($values as $label => $value) {
                if ('mysql no backslash escapes' === $mode && str_contains($value, '\\')) {
                    continue;
                }
                yield $modeLabel . ' / ' . $label => [$mode, $compact, $value];
            }
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideModes(): iterable
    {
        foreach (['sqlite', 'mysql', 'mysql no backslash escapes', 'pgsql', 'pgsql legacy strings'] as $mode) {
            foreach ([false, true] as $compact) {
                yield $mode . ($compact ? ' compact' : ' formatted') => [$mode, $compact];
            }
        }
    }

    /**
     * @return array{\PDO, string}
     */
    private function connect(string $mode): array
    {
        if ('sqlite' === $mode) {
            if (! \in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                throw new SkipTest('Security: pdo_sqlite is not available');
            }
            $pdo = new \PDO('sqlite::memory:');
            $driver = QbConsts::DRIVER_SQLITE;
        } else {
            $mysql = str_starts_with($mode, 'mysql');
            $prefix = $mysql ? 'QBUILDER_TEST_MYSQL' : 'QBUILDER_TEST_PGSQL';
            $dsn = getenv($prefix . '_DSN');
            if (false === $dsn || '' === $dsn) {
                throw new SkipTest('Security: ' . $prefix . '_DSN is not set');
            }
            $user = getenv($prefix . '_USER');
            $password = getenv($prefix . '_PASSWORD');
            $pdo = new \PDO($dsn, false === $user ? '' : $user, false === $password ? '' : $password);
            $driver = $mysql ? QbConsts::DRIVER_PDO_MYSQL : QbConsts::DRIVER_PGSQL;
        }
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        if (str_starts_with($mode, 'mysql')) {
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote(
                'mysql no backslash escapes' === $mode ? 'NO_BACKSLASH_ESCAPES' : ''
            ));
        } elseif (str_starts_with($mode, 'pgsql')) {
            $pdo->exec('SET standard_conforming_strings = ' . ('pgsql legacy strings' === $mode ? 'off' : 'on'));
        }

        return [$pdo, $driver];
    }

    private function createTable(\PDO $pdo): void
    {
        $pdo->exec('CREATE TEMPORARY TABLE qbs_values ('
            . 'id INT PRIMARY KEY, tenant INT NOT NULL, payload TEXT NOT NULL, counter INT NOT NULL)');
    }

    /**
     * @return list<int>
     */
    private function ids(\PDO $pdo, string $sql): array
    {
        $statement = $pdo->query($sql);
        Assert::notSame($statement, false);
        if (false === $statement) {
            throw new \RuntimeException('SELECT did not return a statement');
        }
        $ids = [];
        foreach ($statement->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            Assert::string($id);
            $ids[] = (int) $id;
        }
        sort($ids);

        return $ids;
    }

    /**
     * @return list<array{int, int, string, int}>
     */
    private function rows(\PDO $pdo): array
    {
        $statement = $pdo->query('SELECT id, tenant, payload, counter FROM qbs_values ORDER BY id');
        if (false === $statement) {
            throw new \RuntimeException('SELECT did not return a statement');
        }
        $rows = [];
        foreach ($statement->fetchAll(\PDO::FETCH_NUM) as $row) {
            Assert::array($row);
            Assert::string($row[0]);
            Assert::string($row[1]);
            Assert::string($row[2]);
            Assert::string($row[3]);
            $rows[] = [(int) $row[0], (int) $row[1], $row[2], (int) $row[3]];
        }

        return $rows;
    }
}
