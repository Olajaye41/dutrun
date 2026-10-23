# Agent Instructions

## Database Safety

Before any database-related action, create and verify a backup first. This applies even when the work is intended to use a test database, sqlite, `:memory:`, a rollback transaction, a seed, a migration, a tinker script, a feature test, a smoke test, or a read/write diagnostic.

Required workflow:

1. Identify the exact database target and environment before running the command.
2. Create a fresh backup of the live/project database before any command that could create, update, delete, migrate, seed, truncate, reset, or test against database state.
3. Verify the backup file exists and is non-empty.
4. Record the backup path in the work log or final response.
5. Only then run the database-related command.
6. After the command, verify the intended state and check for unintended test artifacts.

For the Dutrun backend VM, prefer the project backup command:

```bash
cd /var/www/backend_dutrun && php artisan dutrun:backup
```

If the project backup command is unavailable, use a database-native dump without printing credentials, then verify the dump file size before proceeding.

Do not run Laravel tests, migrations, seeders, `tinker`, `migrate:fresh`, `db:wipe`, raw SQL, or ad hoc ORM scripts until the backup rule above has been satisfied. When running tests, explicitly set the test database environment in the command and still create the backup first.
