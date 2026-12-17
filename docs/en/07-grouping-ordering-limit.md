# 07 Grouping, Ordering and LIMIT

## GROUP BY and HAVING

Use `Field::set()` for aggregates in `SELECT` and `HAVING`. `Field::identifier()` accepts only a column name. PostgreSQL examples include `Field::set('SUM(amount) FILTER (WHERE active = 1)')` and `Field::set('MAX(EXTRACT(YEAR FROM sold_at))')`.

### Simple GROUP BY

```php
use QBuilder\Condition\ConditionBy;
use QBuilder\Condition\Field;

$qb->select('status', Field::set('COUNT(*)', '', 'total'))
    ->from('orders')
    ->groupBy(ConditionBy::groupBy()->add('status'));

// SELECT `status`, COUNT(*) AS `total` FROM `orders` GROUP BY `status`
```

### GROUP BY with Multiple Fields

```php
use QBuilder\Condition\ConditionBy;
use QBuilder\Condition\Field;

$qb->select('country', 'city', Field::set('COUNT(*)', '', 'total'))
    ->from('users')
    ->groupBy(
        ConditionBy::groupBy()
            ->add('country')
            ->add('city')
    );

// SELECT `country`, `city`, COUNT(*) AS `total` FROM `users` GROUP BY `country`, `city`
```

### GROUP BY with a Table

```php
use QBuilder\Condition\ConditionBy;

$qb->groupBy(
    ConditionBy::groupBy()
        ->add('status', 'orders')
        ->add('user_id', 'orders')
);

// GROUP BY `orders`.`status`, `orders`.`user_id`
```

### HAVING

```php
use QBuilder\Condition\ConditionBy;
use QBuilder\Condition\Field;

$qb->select('status', Field::set('COUNT(*)', '', 'total'))
    ->from('orders')
    ->groupBy(ConditionBy::groupBy()->add('status'))
    ->having()
        ->gt(Field::set('COUNT(*)'), 5)
        ->end();

// SELECT `status`, COUNT(*) AS `total`
// FROM `orders`
// GROUP BY `status`
// HAVING (COUNT(*) > 5)
```

### HAVING with Multiple Conditions

```php
use QBuilder\Condition\Field;

$qb->having()
    ->gt(Field::set('COUNT(*)'), 5)
    ->and()->lt(Field::set('SUM(total)'), 10000)
    ->end();

// HAVING (COUNT(*) > 5) AND (SUM(total) < 10000)
```

## ORDER BY and LIMIT

### ORDER BY

#### Ascending (ASC)

```php
use QBuilder\Condition\ConditionBy;

$qb->orderBy(ConditionBy::orderBy()->asc('name'));

// ORDER BY `name` ASC
```

#### Descending (DESC)

```php
use QBuilder\Condition\ConditionBy;

$qb->orderBy(ConditionBy::orderBy()->desc('created_at'));

// ORDER BY `created_at` DESC
```

#### Multiple Fields

```php
use QBuilder\Condition\ConditionBy;

$qb->orderBy(
    ConditionBy::orderBy()
        ->asc('country')
        ->desc('created_at')
        ->asc('name')
);

// ORDER BY `country` ASC, `created_at` DESC, `name` ASC
```

#### With a Table Specified

```php
use QBuilder\Condition\ConditionBy;

$qb->orderBy(
    ConditionBy::orderBy()
        ->asc('status', 'orders')
        ->desc('created_at', 'orders')
);

// ORDER BY `orders`.`status` ASC, `orders`.`created_at` DESC
```

### LIMIT

#### Count Only

```php
$qb->limit(10);

// LIMIT 10
```

#### With Offset (MySQL)

```php
$qb->limit(10, 20);

// LIMIT 20, 10  (skip 20, take 10)
```

### LIMIT WITH TIES (ClickHouse, PostgreSQL, MS SQL, Oracle)

```php
use QBuilder\Condition\ConditionBy;

$qb->select('*')
    ->from('users')
    ->orderBy(ConditionBy::orderBy()->desc('score'))
    ->limitWithTies(10);

// ClickHouse: SELECT * FROM `users` ORDER BY `score` DESC LIMIT 10 WITH TIES
// PostgreSQL: SELECT * FROM "users" ORDER BY "score" DESC FETCH FIRST 10 ROWS WITH TIES
// MS SQL: SELECT TOP 10 WITH TIES * FROM [users] ORDER BY [score] DESC
```

---

[← 06 Subqueries](06-subqueries.md) · [Contents](index.md) · [08 INSERT, UPDATE, DELETE →](08-insert-update-delete.md)
