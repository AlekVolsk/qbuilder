# 08 INSERT, UPDATE, DELETE

## INSERT Queries

An INSERT needs at least one field (`insertRow()` with data or `insertFrom()`), an UPDATE needs at least one literal or computed assignment; otherwise `build()` throws `MissingRequirementException` instead of producing an incomplete statement.

### Inserting a Single Row

```php
$qb->insert('users')
    ->insertRow([
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'age' => 30,
        'status' => 'active'
    ])
    ->build();

// INSERT INTO `users` (`name`, `email`, `age`, `status`)
// VALUES ('John Doe', 'john@example.com', 30, 'active')
```

### Inserting Multiple Rows

```php
$qb->insert('users')
    ->insertRow(['name' => 'John', 'age' => 30])
    ->insertRow(['name' => 'Jane', 'age' => 25])
    ->insertRow(['name' => 'Bob', 'age' => 35])
    ->build();

// INSERT INTO `users` (`name`, `age`)
// VALUES ('John', 30), ('Jane', 25), ('Bob', 35)
```

### INSERT with ON DUPLICATE KEY UPDATE (MySQL)

```php
$qb->insert('users')
    ->insertRow(['email' => 'john@example.com', 'name' => 'John', 'visits' => 1])
    ->insertConflictHandler(
        $qb->conflictBuilder()
            ->set('name', 'John Updated')
            ->increment('visits')
    )
    ->build();

// INSERT INTO `users` (`email`, `name`, `visits`)
// VALUES ('john@example.com', 'John', 1)
// ON DUPLICATE KEY UPDATE `name` = 'John Updated', `visits` = `visits` + 1
```

The conflict handler is built when it is passed to `insertConflictHandler()`, so call `insertRow()` first: MS SQL Server and Oracle build `MERGE` from the rows added so far and throw `MissingRequirementException` without rows or without `conflictTarget()`; PostgreSQL references the INSERT table in `increment()` / `decrement()`.

**Referencing the inserted value — `excluded()`.** The syntax depends on the server: MySQL 8.0.20+ deprecates the `VALUES(col)` function (warning 1287) in favor of the `AS new` row alias (MySQL 8.0.19+), which MariaDB does not have. The builder opens no connection, so the calling code passes the server version:

```php
use QBuilder\QbConsts;
use QBuilder\QueryBuilder;

$qb = new QueryBuilder(QbConsts::DRIVER_PDO_MYSQL);
$qb->setServerVersion($pdo->getAttribute(PDO::ATTR_SERVER_VERSION));

$qb->insert('users')
    ->insertRow(['email' => 'john@example.com', 'name' => 'John'])
    ->insertConflictHandler($qb->conflictBuilder()->excluded('name'))
    ->build();

// MySQL 8.0.19+:
// INSERT INTO `users` (`email`, `name`)
// VALUES ('john@example.com', 'John') AS `new`
// ON DUPLICATE KEY UPDATE `name` = `new`.`name`

// MariaDB, MySQL before 8.0.19, or version not set:
// INSERT INTO `users` (`email`, `name`)
// VALUES ('john@example.com', 'John')
// ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)
```

Without a version `VALUES()` is used — it works on every MySQL and MariaDB version. Subqueries (`subQuery()`) inherit the version.

### INSERT from a Subquery

```php
$subQuery = $qb->subQuery()
    ->select('name', 'email', 'age')
    ->from('temp_users')
    ->where()
        ->eq('verified', 1)
        ->end();

$qb->insert('users')
    ->insertFrom($subQuery, ['name', 'email', 'age'])
    ->build();

// INSERT INTO `users` (`name`, `email`, `age`)
// SELECT `name`, `email`, `age` FROM `temp_users` WHERE (`verified` = 1)
```

## UPDATE Queries

### Simple UPDATE

```php
$qb->update('users')
    ->updateRow([
        'status' => 'inactive',
        'updated_at' => '2026-01-15 12:00:00'
    ])
    ->where()
        ->eq('id', 123)
        ->end()
    ->build();

// UPDATE `users` SET `status` = 'inactive', `updated_at` = '2026-01-15 12:00:00' WHERE (`id` = 123)
```

### Updating numbers and dates

The database evaluates each expression against the stored column value for each row. No preliminary `SELECT` is necessary. Computed assignments work on their own or alongside `updateRow()`.

```php
use QBuilder\QbConsts;

$data = ['status' => 'active', 'renewals' => 0];
$sql = $qb->update('subscriptions')
    ->updateRow($data)
    ->updateIncrement('renewals')
    ->updateDecrement('credits', 2.5)
    ->updateDateAdd('expires_at', 1, QbConsts::INTERVAL_MONTH)
    ->updateDateSub('notify_at', new DateInterval('P2DT3H'))
    ->where()->eq('id', 123)->end()
    ->build();
```

For MySQL / MariaDB:

```sql
UPDATE `subscriptions`
SET `status` = 'active', `renewals` = `renewals` + 1, `credits` = `credits` - 2.5,
    `expires_at` = DATE_ADD(`expires_at`, INTERVAL 1 MONTH),
    `notify_at` = DATE_SUB(DATE_SUB(`notify_at`, INTERVAL 2 DAY), INTERVAL 3 HOUR)
WHERE (`id` = 123)
```

**The last assignment to a given field name wins.** The example increments the stored value of `renewals`, not the `0` in `$data`. A subsequent `updateRow(['renewals' => 0])` would replace the increment with `SET renewals = 0`. Two increments on the same field do not accumulate. Use a single `DateInterval` for a compound shift. Spell the name consistently, including case. `getUpdateData()` returns only the remaining literal assignments.

All four methods require a simple column name without a table qualifier, quotes, `*` or expressions. An invalid name throws `InvalidIdentifierException`; calling a method outside `UPDATE` throws `InvalidQueryException`. Strings in `updateRow()` are always literals: neither `'n + 1'` nor `'NOW()'` runs as SQL.

#### Numeric arithmetic

`updateIncrement($field, $value = 1)` and `updateDecrement($field, $value = 1)` accept `int` and finite `float` values. Zero is valid; a negative number reverses the operation. `INF` and `NAN` throw `InvalidQueryException`. With `declare(strict_types=1)` in the calling file, even `'5'` throws `TypeError`. Without strict typing, PHP may convert a string or `bool` to a number before the call.

> **Warning.** The engineer using the library is responsible for choosing the column, range and precision. The builder does not inspect the schema. Check for overflow, `UNSIGNED` underflow and rounding. PHP `float` does not guarantee exact decimal amounts. `NULL` is not replaced with zero. The database may implicitly convert strings and booleans to numbers or reject the statement.

**Do not use numeric methods for dates or times.** A successful `UPDATE` does not guarantee a correct result:

- MySQL / MariaDB can treat dates as numbers: adding one to `2026-01-31` produces `20260132`, and adding one to `12:34:59` produces `123460`. MySQL rejects the write in strict mode but may store a zero date or time with a warning otherwise.
- In SQLite, the text expression `'2026-01-31' + 1` yields `2027`, and `'12:34:59' + 1` yields `13`. For numeric values the unit depends on the storage format.
- In PostgreSQL `DATE + 1` adds a day, but `TIME + 1` and `TIMESTAMP + 1` are unsupported. In ClickHouse an integer represents days for `Date` and seconds for `DateTime`.
- Oracle interprets numbers as days; converting `TIMESTAMP` to `DATE` can lose fractional seconds and time zone information. In SQL Server `datetime + 1` adds a day, `date`, `time` and `datetime2` do not support this operation, and `timestamp` is a `rowversion`, not a date.

#### Calendar shifts

`updateDateAdd($field, $value, $unit = null)` and `updateDateSub($field, $value, $unit = null)` accept:

- An integer with a required unit: `QbConsts::INTERVAL_YEAR`, `INTERVAL_MONTH`, `INTERVAL_WEEK`, `INTERVAL_DAY`, `INTERVAL_HOUR`, `INTERVAL_MINUTE` or `INTERVAL_SECOND`. A negative number reverses the direction. A zero shift generates `field = field`.
- A `DateInterval` without a separate unit, including the result of `$start->diff($end)`. The builder captures the components at call time, not an object reference or the total `days` count. It applies nonzero components in order: years, months, days, hours, minutes, seconds. `invert` reverses the entire shift. A `DateTimeImmutable` represents a point in time, not an interval.

`InvalidQueryException` is thrown for a missing or unknown unit with an integer, a unit with an object, nonzero fractional seconds `f`, `PHP_INT_MIN` or overflow when converting weeks to days. All intervals from `DateInterval::createFromDateString()` are rejected, including `'3 days'`: `'next monday +3 days'` has the same numeric components but depends on the starting date.

| Database | Expression and behavior |
|---|---|
| MySQL / MariaDB | `DATE_ADD` / `DATE_SUB` with `INTERVAL`. |
| PostgreSQL | `+ INTERVAL` / `- INTERVAL`. An expression on a `DATE` can return a `timestamp`; writing it back to `DATE` discards the time. |
| MS SQL Server | `DATEADD` with a signed number. Valid units and ranges depend on the column type and server version. |
| Oracle | `NUMTOYMINTERVAL` for years and months, `NUMTODSINTERVAL` for other units. Weeks are converted to days. A nonexistent date can cause an error. |
| ClickHouse | `addDays`, `subtractHours` and related functions. `ALTER TABLE … UPDATE` requires `WHERE`, can run asynchronously and is not designed for frequent counter updates. |
| SQLite | `datetime()` with modifiers; weeks are converted to days. A nonzero shift returns `YYYY-MM-DD HH:MM:SS` text, not the original `DATE` or `TIME` format. Fractional seconds and the original time zone offset are not preserved. Unix timestamps are not detected automatically; invalid inputs may yield `NULL`. |

> **Warning.** The engineer must check that the interval matches the column type and storage format, server version and time zone. The database applies its own calendar rules, not PHP's. For example, adding a month to `2026-01-31` gives February 28 in MySQL and PostgreSQL, March 3 in SQLite, and can raise an interval error in Oracle. Reversing a shift does not always restore the original value. In a zone with daylight saving time, `P1D` and `PT24H` can produce different local times. `NULL` remains `NULL`.

### UPDATE with Multiple Conditions

```php
$qb->update('users')
    ->updateRow(['status' => 'verified'])
    ->where()
        ->eq('email_verified', 1)
        ->and()->isNull('verified_at')
        ->end()
    ->build();

// UPDATE `users` SET `status` = 'verified'
// WHERE (`email_verified` = 1) AND (`verified_at` IS NULL)
```

### Limiting the number of affected rows

For UPDATE and DELETE, `limit(n)` is supported on MySQL/MariaDB (`LIMIT n`) and MS SQL Server (`TOP (n)`). Other dialects throw `UnsupportedFeatureException` for a positive limit; SQLite support is not assumed because it depends on server build options. Mutation offsets and `WITH TIES` are rejected on every dialect. `limit(0)` removes the restriction. A limit does not define row order: to select particular rows, put ORDER BY and LIMIT inside a SELECT passed to `updateFromSelect()` or `deleteFromSelect()`.

### UPDATE with LIMIT (MySQL)

```php
$qb->update('users')
    ->updateRow(['status' => 'inactive'])
    ->where()
        ->lt('last_login', '2020-01-01')
        ->end()
    ->limit(100)
    ->build();

// UPDATE `users` SET `status` = 'inactive'
// WHERE (`last_login` < '2020-01-01')
// LIMIT 100
```

### UPDATE from a Subquery

`updateFromSelect()` restricts the target rows with `idField IN (subquery)`. `idField` defaults to `id`. An additional `where()` is joined with `AND` as a single group, so even an `OR` cannot include rows whose keys are absent from the subquery.

```php
$subQuery = $qb->subQuery()
    ->select('user_id')
    ->from('temp_updates')
    ->where()
        ->eq('status', 1)
        ->end();

$qb->updateFromSelect('users', $subQuery, ['status' => 'verified'], 'id')
    ->build();

// UPDATE `users` SET `status` = 'verified'
// WHERE `id` IN (SELECT `user_id` FROM `temp_updates` WHERE (`status` = 1))
```

## DELETE Queries

### Simple DELETE

```php
$qb->delete('users')
    ->where()
        ->eq('id', 123)
        ->end()
    ->build();

// DELETE FROM `users` WHERE (`id` = 123)
```

### DELETE with Multiple Conditions

```php
$qb->delete('users')
    ->where()
        ->eq('status', 'deleted')
        ->and()->lt('created_at', '2020-01-01')
        ->end()
    ->build();

// DELETE FROM `users` WHERE (`status` = 'deleted') AND (`created_at` < '2020-01-01')
```

### DELETE with LIMIT (MySQL)

```php
$qb->delete('users')
    ->where()
        ->eq('status', 'spam')
        ->end()
    ->limit(1000)
    ->build();

// DELETE FROM `users` WHERE (`status` = 'spam') LIMIT 1000
```

### DELETE from a Subquery

```php
$subQuery = $qb->subQuery()
    ->select('user_id')
    ->from('temp_deletions')
    ->where()
        ->eq('status', 'deleted')
        ->end();

$qb->deleteFromSelect('users', $subQuery, 'id')
    ->where()->eq('active', 0)->or()->eq('blocked', 1)->end()
    ->build();

// DELETE FROM `users`
// WHERE `id` IN (SELECT `user_id` FROM `temp_deletions` WHERE (`status` = 'deleted'))
// AND ((`active` = 0) OR (`blocked` = 1))
```

---

[← 07 Grouping, Ordering and LIMIT](07-grouping-ordering-limit.md) · [Contents](index.md) · [09 Recursive Queries (CTE) →](09-recursive-cte.md)
