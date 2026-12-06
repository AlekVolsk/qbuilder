# Running tests

Run commands from the repository root with development dependencies installed.

## Test suites

| Command | Suite | Database requirements |
|---|---|---|
| `composer test:unit` | Unit | No database connections required |
| `composer test:integration` | Integration | SQL execution on SQLite, MySQL and PostgreSQL |
| `composer test:security` | Security | Input rejection checks and live query isolation tests |
| `composer test` | All suites | The same connections as Integration and Security |

`Integration/` checks statement execution and database-specific semantics. `Security/` checks that values remain data, invalid input is rejected, and queries do not read or modify unrelated rows. Both suites use an in-memory SQLite database, which does not require a separate server.

## Connections for Integration and Security

A complete run requires the PHP extensions `pdo_sqlite`, `pdo_mysql` and `pdo_pgsql`, along with running MySQL and PostgreSQL servers. Use dedicated test databases, not production data or administrative accounts.

On each server, create a test database and a user with permission to connect, create temporary tables, and read and write test data. The examples below assume a database named `qb_test` and a user named `qb` with password `qb`. MySQL tests change `sql_mode`; PostgreSQL tests change `standard_conforming_strings`. These changes apply only to the test connection, not to global server settings.

Set the variables in the terminal that will run Composer (replace the example values with your connection details):

```bash
export QBUILDER_TEST_MYSQL_DSN='mysql:host=127.0.0.1;dbname=qb_test;charset=utf8mb4' QBUILDER_TEST_MYSQL_USER=qb QBUILDER_TEST_MYSQL_PASSWORD=qb
```

```bash
export QBUILDER_TEST_PGSQL_DSN='pgsql:host=127.0.0.1;dbname=qb_test' QBUILDER_TEST_PGSQL_USER=qb QBUILDER_TEST_PGSQL_PASSWORD=qb
```

Check SQL execution:

```bash
composer test:integration
```

Check security:

```bash
composer test:security
```

Run all tests:

```bash
composer test
```

The variables apply to the current terminal and its child processes. Configure them separately for another terminal or an IDE test runner. Starting the database servers does not set the connection variables.

## Skipped tests and connection errors

Without `QBUILDER_TEST_MYSQL_DSN` or `QBUILDER_TEST_PGSQL_DSN`, scenarios for the corresponding database are skipped. The `_USER` and `_PASSWORD` variables supply credentials. SQLite tests are skipped when `pdo_sqlite` is unavailable; Integration also checks for the MySQL or PostgreSQL PDO driver before connecting.

With all three PDO drivers, running servers and configured DSNs, both suites should complete without skips. A `passed` status with skipped tests does not mean a complete run. If a DSN is configured but the server is unreachable or the credentials are invalid, the test fails rather than being skipped.

Security tests MySQL with ordinary backslash escaping and with `NO_BACKSLASH_ESCAPES`, and PostgreSQL with `standard_conforming_strings=on/off`. Under MySQL's `NO_BACKSLASH_ESCAPES` mode, exact string round-trip checks exclude backslashes: the driver contract documents that they are doubled in this mode. A separate scenario verifies that such input stays inside the SQL literal.
