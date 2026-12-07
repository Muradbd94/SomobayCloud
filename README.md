# SomobayCloud

Bilingual cooperative management application for Kalinagar Purbo Para Youth Cooperative Society. See [AGENTS.md](AGENTS.md) for the product specification, the [implementation plan](docs/IMPLEMENTATION_PLAN.md) for phase order, and [progress](docs/PROGRESS.md) for verification and pending work.

## Herd local development

Use Herd PHP 8.5, Composer 2, and Node 24. The project is linked locally as `http://somobaycloud.test`. On another machine, link the project in Herd and select PHP 8.5 for the site.

```powershell
herd composer install
Copy-Item .env.example .env
herd php artisan key:generate
New-Item -ItemType File database/database.sqlite
herd php artisan migrate
npm.cmd install
npm.cmd run build
```

Create the environment file and SQLite database only on a new checkout. Set `APP_URL=http://somobaycloud.test` in the local environment. SQLite is for local bootstrap and automated tests. Use MySQL or MariaDB for finance concurrency verification.

Public account registration is disabled. Managed account provisioning is pending. The default seeder creates no accounts.
