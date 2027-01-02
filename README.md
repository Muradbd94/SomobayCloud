# SomobayCloud

Bilingual cooperative management application for Kalinagar Purbo Para Youth Cooperative Society. See [AGENTS.md](AGENTS.md) for the product specification, the [implementation plan](docs/IMPLEMENTATION_PLAN.md) for phase order, and [progress](docs/PROGRESS.md) for verification and pending work.

Open **Help** in the app for step-by-step instructions and troubleshooting. The same guides are available here in [বাংলা](docs/USER_GUIDE_BN.md) and [English](docs/USER_GUIDE_EN.md).

## Herd local development

Use Herd PHP 8.5, Composer 2, and Node 24. The project is linked locally as `http://somobaycloud.test`. On another machine, link the project in Herd and select PHP 8.5 for the site.

```powershell
$herdBin = Join-Path $env:USERPROFILE '.config\herd\bin'
$env:Path = (Join-Path $herdBin 'php85') + ';' + $env:Path
php (Join-Path $herdBin 'composer.phar') install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
npm.cmd install
npm.cmd run build
```

On a new checkout, create the MySQL database `somobaycloud` and configure your local MySQL credentials in `.env` before migrating. The example environment uses `127.0.0.1:3306` and `APP_URL=http://somobaycloud.test`.

For automated tests, create a separate MySQL database named `somobaycloud_test` and grant your test user access to that database. Tests rebuild its schema. Run `php artisan test` after building the frontend. Local tests use the MySQL host and credentials in `.env` unless overridden by `.env.testing` or environment variables. GitHub Actions starts its own MySQL 8.4 service.

Public account registration is disabled. To create an account for local development, run `php85 artisan somobay:local-account "Your Name" "you@example.test"` and enter a password at the hidden prompts. The command only runs in the local environment. The default seeder creates no accounts.

Add `--mobile=01700000000 --member-id=KPS-12` when creating a local account to test the alternate sign-in methods. The sign-in form also accepts the Bangladesh country code and Bangla digits.

For a local account without email, omit the email argument and supply at least one alternate identifier. For example, run `php85 artisan somobay:local-account "Local Member" --member-id=KPS-12`.

Add `--temporary-password` to exercise the first-login password change. The account must replace that password before opening the dashboard or settings.

Run `php85 artisan db:seed` after migrating to install the Kalinagar society record and ten cooperative role titles. The record starts unverified, and each role starts with no permission grants.

The member account access page is available to staff with the explicit `accounts.manage-member-access` permission. Staff must recently confirm their password, and they can act only on accounts with the Member role and no other role. Recovery and reactivation require the operator to verify the member’s identity before issuing a temporary password. Give that password directly to the verified member.

To exercise role administration locally, seed the database, create a local account with email, and run `php85 artisan somobay:local-role-admin "you@example.test"`. The interactive bootstrap is available only in the local environment and only while the Super Admin role is unused. The resulting account can open **Roles and permissions** to assign eligible roles to other accounts and delegate permissions it already holds.

Run the same command with `--enable-settings` for the existing local administrator to enable organization profile, registration, and contribution policy management. An independent reviewer must still approve submitted changes.

Use `--enable-membership` to enable membership intake and review for the local administrator. Use **Roles and permissions** to delegate those permissions to the appropriate staff roles. Final admission approval requires a reviewer who did not submit the application, upload its evidence, or verify its documents.

Staff with `accounts.provision` can open **Create an account** to issue a temporary password after verifying the account holder’s identity. Staff can assign only roles whose permissions they already hold. For a local administrator set up before provisioning was released, seed the permission and rerun the local bootstrap with `--enable-provisioning`.

Open **Settings → Language and sign-in history** to save an account language or review successful sign-ins. Times are displayed in Dhaka time. The history shows a masked network prefix.

## What the application does

- **Membership:** application intake, document verification, independent admission approval, nominees, signed undertakings, admission payment with activation, CSV import with a dry run.
- **Collections:** monthly dues generated daily, contribution collection with oldest-month-first allocation and advances, printable receipts (A5, 80 mm and A4) with the amount in words, receipt reversal, the daily collector register and cash handover, and the member passbook.
- **Accounting:** a double-entry ledger in integer paisa, a reviewed chart of accounts, monthly periods, opening balances, linked reversals, vouchers, bank statement reconciliation, the trial balance and balance sheet, profit and loss, year-end closing, appropriations, dividends, and investment funding and project results.
- **Governance:** meetings, attendance, minutes, resolutions and notices.
- **Member portal** (`/my`): the signed-in member's own dues, deposits, receipts, passbook, notices and meetings.
- **View As:** permitted administrators can preview the app with another account's permissions. The preview is read-only and audited. See [docs/SECURITY.md](docs/SECURITY.md).

Sensitive financial workflows use independent approval. Authorized routine collections can post when a receipt is issued. The seeder creates permissions without granting them, so grant them on the Role access page.

## Demo data

After `php artisan migrate:fresh --seed`, run `php artisan db:seed --class=DemoSeeder` for fictional data. It creates 30 members, six months of contributions and three projects, and prints one-time demo staff passwords. It refuses to run in production. See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Documentation

[Accounting rules](docs/ACCOUNTING_RULES.md) · [Security](docs/SECURITY.md) · [Deployment](docs/DEPLOYMENT.md) · [User guide (বাংলা)](docs/USER_GUIDE_BN.md) · [User guide (English)](docs/USER_GUIDE_EN.md) · [Progress](docs/PROGRESS.md)
