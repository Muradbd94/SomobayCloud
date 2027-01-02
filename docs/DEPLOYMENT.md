# Deployment

## Requirements

- PHP 8.5 with the `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `openssl` and `fileinfo` extensions, plus Composer.
- MySQL 8 (or a supported MariaDB) with the `utf8mb4` charset.
- Node 24 and npm, to build the frontend. The build runs `php artisan wayfinder:generate`, so the `php` on PATH must be PHP 8.5. On the local Windows/Herd machine, put `C:\Users\<user>\.config\herd\bin\php85` first on PATH.

## First installation

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env            # set APP_URL, DB_*, mail and APP_ENV=production, APP_DEBUG=false
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force     # roles, permissions and the unverified society record only: no accounts, grants or balances
npm ci && npm run build:ssr
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Create the first administrator interactively. Do this in a local or staging environment, then review the grants before production:

```bash
php artisan somobay:local-account
php artisan somobay:local-role-admin admin@example.org [--enable-settings] [--enable-membership] [--enable-view-as]
```

Grant every other permission through the Role access page. Grant `accounts.view-as` only to a small number of trusted people. See docs/SECURITY.md.

Run `php artisan inertia:start-ssr` under a supervisor to serve initial HTML for Inertia pages. The renderer listens on the loopback address configured in `config/inertia.php`. Restart it after deploying a new SSR bundle and check it with `php artisan inertia:check-ssr`.

## Scheduler and queue

Run the scheduler every minute. It generates monthly contribution obligations daily at 00:30 Asia/Dhaka, and the command is idempotent.

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Run a queue worker under a supervisor (`php artisan queue:work --tries=3`) for future queued exports and notifications.

## HTTPS and the environment

- Serve only over HTTPS. Set `APP_URL` to the `https://` address and `SESSION_SECURE_COOKIE=true`.
- Keep `APP_TUNNEL_URL` empty in production. It is honoured only outside production.
- Keep the storage directory private. Evidence uploads are served only through authorized routes.

## Backups and restore

- Run a nightly encrypted `mysqldump --single-transaction` and a nightly archive of `storage/app/private`, and keep both off-site.
- Test a restore into a non-production environment at least every quarter, then run `php artisan test` and the trial balance there.
- Never restore over production from the web interface.

## Rollback

Deploy each release into its own directory and switch a symlink. To roll back, switch the symlink back. Roll back migrations only after reviewing them: financial tables are append-only, and destructive commands are blocked in production.

## Demo data (local or staging only)

```bash
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoSeeder
```

This creates 30 fictional members with linked accounts for View As, six months of contributions (full, partial, advance and overdue), three projects with tagged income and expenses, a reversed receipt, a cash handover, and sample notices and a meeting. Financial entries are posted through the real workflows. It prints one-time random passwords for two demo staff accounts. Run it only in a local or testing environment on a society without members or journals.

## Historical contribution preview

Run the preview from a trusted workstation with application database access. Use one row per historical contribution allocation and a unique source reference for each allocation. Save the input as UTF-8 CSV with this header.

```csv
source_reference,member_number,paid_on,period,share_taka,savings_taka
```

```shell
php artisan contributions:preview-history historical.csv --cutover=2026-12-01
```

The cutover argument is a proposed first live date. The preview checks that payments precede it and contribution months precede its calendar month. It reports row errors and whole-paisa totals for valid rows. An existing allocation in a member and month is flagged for review, including reversed activity. Reconcile these totals against opening balances and obtain approval for the actual cutover before any financial import. The preview writes no journal, receipt, or balance records.
