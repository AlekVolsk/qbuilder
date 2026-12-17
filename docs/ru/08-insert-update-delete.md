# INSERT, UPDATE, DELETE

## INSERT запросы

INSERT требует хотя бы одно поле (`insertRow()` с данными или `insertFrom()`), UPDATE — хотя бы одно присваивание значения или выражения; иначе `build()` бросает `MissingRequirementException`, а не собирает неполный запрос.

### Вставка одной записи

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

### Вставка нескольких записей

```php
$qb->insert('users')
    ->insertRow(['name' => 'John', 'age' => 30])
    ->insertRow(['name' => 'Jane', 'age' => 25])
    ->insertRow(['name' => 'Bob', 'age' => 35])
    ->build();

// INSERT INTO `users` (`name`, `age`)
// VALUES ('John', 30), ('Jane', 25), ('Bob', 35)
```

### INSERT с ON DUPLICATE KEY UPDATE (MySQL)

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

Обработчик конфликта собирается в момент передачи в `insertConflictHandler()`, поэтому сначала вызывайте `insertRow()`: MS SQL Server и Oracle строят `MERGE` из уже добавленных строк и бросают `MissingRequirementException` без строк или без `conflictTarget()`; PostgreSQL ссылается на таблицу INSERT в `increment()` / `decrement()`.

**Ссылка на вставляемое значение — `excluded()`.** Синтаксис зависит от сервера: в MySQL 8.0.20+ функция `VALUES(col)` объявлена устаревшей (предупреждение 1287), её замена — алиас строки `AS new` (MySQL 8.0.19+), которого нет в MariaDB. Билдер соединения не открывает, поэтому версию сервера передаёт вызывающий код:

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

// MariaDB, MySQL до 8.0.19 или версия не задана:
// INSERT INTO `users` (`email`, `name`)
// VALUES ('john@example.com', 'John')
// ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)
```

Без версии используется `VALUES()` — он работает на всех версиях MySQL и MariaDB. Версию наследуют подзапросы (`subQuery()`).

### INSERT из подзапроса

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

## UPDATE запросы

### Простой UPDATE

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

### Изменение чисел и дат

СУБД вычисляет выражение для каждой строки по хранимому значению поля. Предварительный `SELECT` для этого не нужен. Вычисляемые присваивания работают самостоятельно и вместе с `updateRow()`.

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

Для MySQL / MariaDB:

```sql
UPDATE `subscriptions`
SET `status` = 'active', `renewals` = `renewals` + 1, `credits` = `credits` - 2.5,
    `expires_at` = DATE_ADD(`expires_at`, INTERVAL 1 MONTH),
    `notify_at` = DATE_SUB(DATE_SUB(`notify_at`, INTERVAL 2 DAY), INTERVAL 3 HOUR)
WHERE (`id` = 123)
```

**Для одного имени поля действует последнее присваивание.** В примере `renewals` увеличивается от значения в БД, а не от `0` из `$data`. Последующий `updateRow(['renewals' => 0])` заменит инкремент на `SET renewals = 0`. Два инкремента одного поля не суммируются. Для составного сдвига передайте один `DateInterval`. Используйте одинаковое написание имени, включая регистр. `getUpdateData()` возвращает только оставшиеся обычные присваивания.

Четыре метода принимают простое имя колонки без таблицы, кавычек, `*` и выражений. Недопустимое имя вызывает `InvalidIdentifierException`, вызов вне `UPDATE` — `InvalidQueryException`. Строки в `updateRow()` всегда остаются литералами: ни `'n + 1'`, ни `'NOW()'` не исполняются как SQL.

#### Числовая арифметика

`updateIncrement($field, $value = 1)` и `updateDecrement($field, $value = 1)` принимают `int` и конечные `float`. Ноль допустим, отрицательное число меняет направление операции. `INF` и `NAN` вызывают `InvalidQueryException`. При `declare(strict_types=1)` в вызывающем файле строка, даже `'5'`, вызовет `TypeError`. Без строгой типизации PHP может преобразовать строку или `bool` в число до вызова метода.

> **Предупреждение.** За выбор колонки, диапазон и точность отвечает инженер, использующий библиотеку. Билдер не читает схему. Проверяйте переполнение, выход за пределы `UNSIGNED` и округление дробей. PHP `float` не гарантирует точность десятичных сумм. `NULL` не заменяется нулём. Строки и логические значения СУБД может неявно преобразовать в числа либо отклонить запрос.

**Не используйте числовые методы для дат и времени.** Успешный `UPDATE` не означает, что результат корректен:

- MySQL / MariaDB могут считать дату числом: `2026-01-31 + 1` даёт `20260132`, а `12:34:59 + 1` — `123460`. При записи MySQL в строгом режиме выдаёт ошибку, а без него может записать нулевую дату или время с предупреждением.
- В SQLite текст `'2026-01-31' + 1` превращается в `2027`, а `'12:34:59' + 1` — в `13`. Для числовых значений единица зависит от формата хранения.
- В PostgreSQL `DATE + 1` сдвигает дату на день, а `TIME + 1` и `TIMESTAMP + 1` не поддерживаются. В ClickHouse целое число означает дни для `Date` и секунды для `DateTime`.
- В Oracle число означает дни, а приведение `TIMESTAMP` к `DATE` может потерять доли секунды и сведения о часовом поясе. В SQL Server `datetime + 1` означает один день, `date`, `time` и `datetime2` такой операции не поддерживают, а `timestamp` — это `rowversion`, не дата.

#### Календарные сдвиги

`updateDateAdd($field, $value, $unit = null)` и `updateDateSub($field, $value, $unit = null)` принимают:

- Целое число и обязательную единицу `QbConsts::INTERVAL_YEAR`, `INTERVAL_MONTH`, `INTERVAL_WEEK`, `INTERVAL_DAY`, `INTERVAL_HOUR`, `INTERVAL_MINUTE` или `INTERVAL_SECOND`. Отрицательное число меняет направление. Нулевой сдвиг даёт `field = field`.
- `DateInterval` без отдельной единицы, в том числе результат `$start->diff($end)`. Билдер при вызове сохраняет компоненты, а не ссылку на объект и не общее число дней `days`. Ненулевые компоненты применяются по порядку: годы, месяцы, дни, часы, минуты, секунды. `invert` меняет направление всего сдвига. `DateTimeImmutable` обозначает момент времени, а не интервал.

`InvalidQueryException` вызывают отсутствующая или неизвестная единица для числа, единица вместе с объектом, ненулевые доли секунды `f`, `PHP_INT_MIN` и переполнение при переводе недель в дни. Все интервалы из `DateInterval::createFromDateString()` отклоняются, включая `'3 days'`: у `'next monday +3 days'` те же числовые компоненты, но результат зависит от исходной даты.

| СУБД | Выражение и особенности |
|---|---|
| MySQL / MariaDB | `DATE_ADD` / `DATE_SUB` с `INTERVAL`. |
| PostgreSQL | `+ INTERVAL` / `- INTERVAL`. Выражение с `DATE` может вернуть `timestamp`; при записи в `DATE` время теряется. |
| MS SQL Server | `DATEADD` со знаковым числом. Допустимые единицы и диапазон зависят от типа колонки и версии сервера. |
| Oracle | `NUMTOYMINTERVAL` для лет и месяцев, `NUMTODSINTERVAL` для остальных единиц. Недели переводятся в дни. Несуществующая дата может вызвать ошибку. |
| ClickHouse | `addDays`, `subtractHours` и аналогичные функции. `ALTER TABLE … UPDATE` требует `WHERE`, может выполняться асинхронно и не предназначен для частых изменений счётчиков. |
| SQLite | `datetime()` с модификаторами, недели переводятся в дни. Ненулевой сдвиг возвращает текст `YYYY-MM-DD HH:MM:SS`, а не исходный формат `DATE` или `TIME`. Доли секунды и исходное смещение часового пояса не сохраняются. Unix timestamp автоматически не распознаётся; некорректное значение может дать `NULL`. |

> **Предупреждение.** Инженер отвечает за совместимость интервала с типом и форматом колонки, версией сервера и часовым поясом. СУБД применяет свои календарные правила, а не правила PHP. Например, `2026-01-31` плюс месяц даёт 28 февраля в MySQL и PostgreSQL, 3 марта в SQLite, а в Oracle операция с интервалом может завершиться ошибкой. Обратный сдвиг не всегда восстанавливает исходное значение. В зоне с переводом часов `P1D` и `PT24H` могут дать разное местное время. `NULL` остаётся `NULL`.

### UPDATE с несколькими условиями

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

### Ограничение количества изменяемых строк

Для UPDATE и DELETE `limit(n)` поддерживается в MySQL/MariaDB (`LIMIT n`) и MS SQL Server (`TOP (n)`). На остальных диалектах положительный лимит вызывает `UnsupportedFeatureException`; поддержка SQLite не предполагается, поскольку зависит от опций сборки сервера. Смещение и `WITH TIES` для мутаций отклоняются на всех диалектах. `limit(0)` снимает ограничение. Лимит не гарантирует порядок выбора строк: для определённой выборки задайте ORDER BY и LIMIT внутри SELECT, переданного в `updateFromSelect()` или `deleteFromSelect()`.

### UPDATE с LIMIT (MySQL)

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

### UPDATE из подзапроса

`updateFromSelect()` ограничивает выборку условием `idField IN (подзапрос)`. По умолчанию `idField` — `id`. Дополнительный `where()` применяется через `AND` ко всей группе условий: даже при `OR` обновляются только строки с ключами из подзапроса.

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

## DELETE запросы

### Простой DELETE

```php
$qb->delete('users')
    ->where()
        ->eq('id', 123)
        ->end()
    ->build();

// DELETE FROM `users` WHERE (`id` = 123)
```

### DELETE с несколькими условиями

```php
$qb->delete('users')
    ->where()
        ->eq('status', 'deleted')
        ->and()->lt('created_at', '2020-01-01')
        ->end()
    ->build();

// DELETE FROM `users` WHERE (`status` = 'deleted') AND (`created_at` < '2020-01-01')
```

### DELETE с LIMIT (MySQL)

```php
$qb->delete('users')
    ->where()
        ->eq('status', 'spam')
        ->end()
    ->limit(1000)
    ->build();

// DELETE FROM `users` WHERE (`status` = 'spam') LIMIT 1000
```

### DELETE из подзапроса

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

[← Группировка, сортировка и LIMIT](07-grouping-ordering-limit.md) · [Содержание](index.md) · [Рекурсивные запросы (CTE) →](09-recursive-cte.md)
