# SELECT запросы

## Выбор полей

### Простые поля

```php
$qb->select('id', 'name', 'email')
    ->from('users');

// SELECT `id`, `name`, `email` FROM `users`
```

### Динамические имена колонок

Для имени, выбранного во время исполнения, используйте `Field::identifier($name, $table = '', $alias = '')`. Метод не распознаёт SQL и не раскрывает `*`; выражение вместо имени вызывает `InvalidIdentifierException`. Передавайте имя таблицы отдельно. Проверка синтаксиса не заменяет список разрешённых колонок. Для выражений разработчика используется `Field::set()`, см. [границу доверия](11-security.md).

### Все поля

```php
$qb->select('*')
    ->from('users');

// SELECT * FROM `users`
```

### Поля с таблицами

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'users'),
    Field::set('name', 'users'),
    Field::set('email', 'users')
)->from('users');

// SELECT `users`.`id`, `users`.`name`, `users`.`email` FROM `users`
```

### Поля с алиасами

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'users'),
    Field::set('name', 'users', 'user_name'),
    Field::set('email', 'users', 'user_email')
)->from('users');

// SELECT `users`.`id`, `users`.`name` AS `user_name`, `users`.`email` AS `user_email` FROM `users`
```

### Все поля таблицы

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

### SQL функции

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('COUNT(*)', '', 'total'),
    Field::set('MAX(price)', '', 'max_price'),
    Field::set('MIN(created_at)', '', 'first_date')
)->from('orders');

// SELECT COUNT(*) AS total, MAX(`price`) AS max_price, MIN(`created_at`) AS first_date FROM `orders`
```

**Важно:** QueryBuilder автоматически экранирует идентификаторы внутри SQL-выражений:

- `SUM(amount)` → `SUM(`amount`)`
- `DATE_FORMAT(table.field, "%Y")` → `DATE_FORMAT(`table`.`field`, "%Y")`
- Уже экранированные идентификаторы не трогаются

### DATE_FORMAT и другие функции

```php
use QBuilder\Condition\Field;

$qb->select(
    Field::set('id', 'orders'),
    'DATE_FORMAT(`orders`.`created_at`, "%d-%m-%Y") AS created_date',
    'CONCAT(`users`.`first_name`, " ", `users`.`last_name`) AS full_name'
)->from('orders');
```

### Числовой литерал

Целое число без знака выбирается как литерал, без кавычек — например, для `EXISTS (SELECT 1 ...)`:

```php
use QBuilder\Condition\Field;

$qb->select('1')->from('orders');
// SELECT 1 FROM `orders`

$qb->select(Field::set('0', '', 'zero'));
// SELECT 0 AS `zero`
```

### Подсказки индексов

`useIndex()`, `forceIndex()`, `ignoreIndex()` ставятся в цепочке сразу после таблицы, к которой относятся: после `from()` или после join. Каждый метод принимает имя индекса или массив имён и необязательную область действия — `QbConsts::INDEX_FOR_JOIN`, `INDEX_FOR_ORDER_BY`, `INDEX_FOR_GROUP_BY`.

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

| СУБД | Поддержка |
|---|---|
| MySQL / MariaDB | все три хинта и области действия; `useIndex([])` → `USE INDEX ()` — не использовать индексы |
| MS SQL Server | только `forceIndex()` без области → `WITH (INDEX([ix_a], [ix_b]))`; `useIndex()`, `ignoreIndex()` и области бросают `UnsupportedFeatureException` — табличный хинт INDEX в MS SQL всегда принудительный |
| PostgreSQL, SQLite, Oracle, ClickHouse | хинты игнорируются: они не меняют результат запроса, поэтому один и тот же код работает на всех СУБД |

Ограничения: хинты допустимы только в SELECT и только для таблицы (не для подзапроса); `useIndex()` и `forceIndex()` нельзя сочетать для одной таблицы; вызов до `from()` бросает `InvalidQueryException`.

## DISTINCT

```php
$qb->select('country')
    ->distinct()
    ->from('users');

// SELECT DISTINCT `country` FROM `users`
```

## FOR UPDATE

`forUpdate()` запрашивает блокировку для последующего изменения выбранных строк. Выполняйте `SELECT` и последующий `UPDATE` в одной транзакции на одном соединении. Билдер только формирует SQL. При автокоммите блокировка не защитит следующий запрос.

```php
$sql = $qb->select('id', 'balance')
    ->from('accounts')
    ->where()->eq('id', 123)->end()
    ->forUpdate()
    ->build(true);

// MySQL: SELECT `id`, `balance` FROM `accounts` WHERE (`id` = 123) FOR UPDATE
```

| СУБД | SQL и ограничения |
|---|---|
| MySQL / MariaDB | `FOR UPDATE` после `LIMIT`. Для блокировки внутри подзапроса вызовите `forUpdate()` на самом подзапросе. В `UNION` билдер заключает в скобки каждую ветку с блокировкой. |
| PostgreSQL | `FOR UPDATE` после `LIMIT` / `OFFSET` или `FETCH`. Нельзя сочетать с `DISTINCT`, `GROUP BY`, `HAVING`, `LEFT` / `RIGHT` / `FULL JOIN` и применять к веткам `UNION`. |
| Oracle | `FOR UPDATE` только во внешнем `SELECT`, без `DISTINCT`, `GROUP BY`, `HAVING`, `UNION`, `OFFSET` и `WITH TIES`. `limit(n)` даёт `FETCH FIRST n ROWS ONLY FOR UPDATE` без проверки версии сервера. Это сочетание описано в документации [26ai](https://docs.oracle.com/en/database/oracle/oracle-database/26/sqlrf/SELECT.html), но запрещено в [19c](https://docs.oracle.com/en/database/oracle/oracle-database/19/sqlrf/SELECT.html). |
| MS SQL Server | `WITH (UPDLOCK)` после имени или алиаса каждой таблицы в `FROM` и `JOIN` текущего `SELECT`. С `forceIndex('ix')` получается `WITH (UPDLOCK, INDEX([ix]))`. Хинт не ставится на алиас подзапроса. Если источники — только подзапросы, вызовите `forUpdate()` внутри них. |
| SQLite, ClickHouse | Блокирующее чтение через `forUpdate()` не поддерживается. |

Вызов вне `SELECT` бросает `InvalidQueryException`, сборка без `FROM` — `MissingRequirementException`. Если диалект не поддерживает блокировку или её сочетание с другими конструкциями, билдер бросает `UnsupportedFeatureException`, а не убирает блокировку. Для веток рекурсивного CTE действуют правила `UNION ALL`.

Билдер проверяет структуру запроса, но не разбирает произвольные SQL-выражения и готовые строки в `union()->add()`. В частности, PostgreSQL и Oracle не допускают `FOR UPDATE` с агрегатами, PostgreSQL — также с оконными функциями. Область блокировки зависит от СУБД и плана выполнения: `forUpdate()` не гарантирует блокировку только одной таблицы или только возвращённых строк.

---

[← Введение и быстрый старт](01-getting-started.md) · [Содержание](index.md) · [WHERE условия →](03-where.md)
