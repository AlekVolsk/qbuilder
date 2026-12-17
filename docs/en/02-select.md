# SELECT Queries

## Selecting Fields

### Simple Fields

```php
$qb->select('id', 'name', 'email')
    ->from('users');

// SELECT `id`, `name`, `email` FROM `users`
```

### Dynamic column names

For a name selected at runtime use `Field::identifier($name, $table = '', $alias = '')`. It does not interpret SQL or expand `*`; an expression instead of a name throws `InvalidIdentifierException`. Supply the table name separately. Syntax validation does not replace a column allowlist. Developer-written expressions use `Field::set()`; see the [trust boundary](11-security.md).

### All Fields

```php
$qb->select('*')
    ->from('users');

// SELECT * FROM `users`
```

### Fields with Tables

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'users'),
    Field::set('name', 'users'),
    Field::set('email', 'users')
)->from('users');

// SELECT `users`.`id`, `users`.`name`, `users`.`email` FROM `users`
```

### Fields with Aliases

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'users'),
    Field::set('name', 'users', 'user_name'),
    Field::set('email', 'users', 'user_email')
)->from('users');

// SELECT `users`.`id`, `users`.`name` AS `user_name`, `users`.`email` AS `user_email` FROM `users`
```

### All Fields of a Table

```php
use QBuilder\Condition\ConditionJoin;
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'users'),
    Field::set('*', 'orders')
)->from('users')
->leftJoin('orders', '', ConditionJoin::create($qb, 'user_id', 'id', 'users'));

// SELECT `users`.`id`, `orders`.* FROM `users` LEFT JOIN `orders` ON (...)
```

### SQL Functions

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('COUNT(*)', '', 'total'),
    Field::set('MAX(price)', '', 'max_price'),
    Field::set('MIN(created_at)', '', 'first_date')
)->from('orders');

// SELECT COUNT(*) AS total, MAX(`price`) AS max_price, MIN(`created_at`) AS first_date FROM `orders`
```

**Important:** QueryBuilder automatically escapes identifiers inside SQL expressions:

- `SUM(amount)` → `SUM(`amount`)`
- `DATE_FORMAT(table.field, "%Y")` → `DATE_FORMAT(`table`.`field`, "%Y")`
- Already escaped identifiers are left untouched

### DATE_FORMAT and Other Functions

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'orders'),
    'DATE_FORMAT(`orders`.`created_at`, "%d-%m-%Y") AS created_date',
    'CONCAT(`users`.`first_name`, " ", `users`.`last_name`) AS full_name'
)->from('orders');
```

### Numeric Literal

An unsigned integer is selected as a literal, unquoted — e.g. for `EXISTS (SELECT 1 ...)`:

```php
use QBuilder\Condition\Field;

$qb->select('1')->from('orders');
// SELECT 1 FROM `orders`

$qb->select(Field::set('0', '', 'zero'));
// SELECT 0 AS `zero`
```

### Index Hints

`useIndex()`, `forceIndex()` and `ignoreIndex()` go in the chain right after the table they apply to: after `from()` or after a join. Each takes an index name or an array of names and an optional scope — `QbConsts::INDEX_FOR_JOIN`, `INDEX_FOR_ORDER_BY`, `INDEX_FOR_GROUP_BY`.

```php
use QBuilder\QbConsts;

$qb->select('id')
    ->from('orders', 'o')->forceIndex('idx_created')
    ->ignoreIndex(['idx_a', 'idx_b'], QbConsts::INDEX_FOR_ORDER_BY)
    ->leftJoin('users', 'u', $condition)->useIndex('PRIMARY')
    ->build();

// MySQL:
// SELECT `o`.`id` FROM `orders` AS `o` FORCE INDEX (`idx_created`) IGNORE INDEX FOR ORDER BY (`idx_a`, `idx_b`)
// LEFT JOIN `users` AS `u` USE INDEX (`PRIMARY`) ON (...)
```

| Database | Support |
|---|---|
| MySQL / MariaDB | all three hints and scopes; `useIndex([])` → `USE INDEX ()` — use no indexes |
| MS SQL Server | only `forceIndex()` without scope → `WITH (INDEX([ix_a], [ix_b]))`; `useIndex()`, `ignoreIndex()` and scopes throw `UnsupportedFeatureException` — the MS SQL INDEX table hint always forces the index |
| PostgreSQL, SQLite, Oracle, ClickHouse | hints are ignored: they do not change the query result, so the same code runs on every database |

Restrictions: hints are allowed only in SELECT and only on a table (not on a subquery); `useIndex()` and `forceIndex()` cannot be combined for one table; calling a hint before `from()` throws `InvalidQueryException`.

## DISTINCT

```php
$qb->select('country')
    ->distinct()
    ->from('users');

// SELECT DISTINCT `country` FROM `users`
```

## FOR UPDATE

`forUpdate()` requests locks on the selected rows for a subsequent update. Execute the `SELECT` and the `UPDATE` in the same transaction on the same connection. The builder only generates SQL. With autocommit, the lock will not protect the next statement.

```php
$sql = $qb->select('id', 'balance')
    ->from('accounts')
    ->where()->eq('id', 123)->end()
    ->forUpdate()
    ->build(true);

// MySQL: SELECT `id`, `balance` FROM `accounts` WHERE (`id` = 123) FOR UPDATE
```

| Database | SQL and restrictions |
|---|---|
| MySQL / MariaDB | `FOR UPDATE` follows `LIMIT`. To lock rows inside a subquery, call `forUpdate()` on the subquery itself. In a `UNION`, the builder wraps each locking operand in parentheses. |
| PostgreSQL | `FOR UPDATE` follows `LIMIT` / `OFFSET` or `FETCH`. It cannot be combined with `DISTINCT`, `GROUP BY`, `HAVING` or `LEFT` / `RIGHT` / `FULL JOIN`, or applied to `UNION` operands. |
| Oracle | `FOR UPDATE` is restricted to the top-level `SELECT`, without `DISTINCT`, `GROUP BY`, `HAVING`, `UNION`, `OFFSET` or `WITH TIES`. `limit(n)` emits `FETCH FIRST n ROWS ONLY FOR UPDATE` without checking the server version. This combination is documented for [26ai](https://docs.oracle.com/en/database/oracle/oracle-database/26/sqlrf/SELECT.html) but prohibited in [19c](https://docs.oracle.com/en/database/oracle/oracle-database/19/sqlrf/SELECT.html). |
| MS SQL Server | `WITH (UPDLOCK)` follows each table name or alias in the current `SELECT`'s `FROM` and `JOIN` clauses. With `forceIndex('ix')` this becomes `WITH (UPDLOCK, INDEX([ix]))`. The hint is not applied to derived table aliases. If all sources are subqueries, call `forUpdate()` inside them. |
| SQLite, ClickHouse | Locking reads via `forUpdate()` are not supported. |

Calling `forUpdate()` outside a `SELECT` throws `InvalidQueryException`. Building it without `FROM` throws `MissingRequirementException`. If the dialect does not support the lock or its combination with other clauses, the builder throws `UnsupportedFeatureException` rather than dropping the lock. The `UNION ALL` rules apply to recursive CTE members.

The builder checks the query structure but does not parse arbitrary SQL expressions or SQL strings passed to `union()->add()`. In particular, PostgreSQL and Oracle prohibit `FOR UPDATE` with aggregates, and PostgreSQL also prohibits it with window functions. Lock scope depends on the database and execution plan: `forUpdate()` does not guarantee that only one table or only the returned rows will be locked.

---

[← Introduction and Quick Start](01-getting-started.md) · [Contents](index.md) · [WHERE Conditions →](03-where.md)
