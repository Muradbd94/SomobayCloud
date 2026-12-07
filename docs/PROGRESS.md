# Progress

## Phase 1 in progress

- Inspected the new repository, which contained AGENTS.md and no application or database.
- Bootstrapped the official Laravel React starter kit and linked somobaycloud.test in Herd with site-specific PHP 8.5. Node 24.22.3 and npm 11.19.1 were detected.
- Disabled public account registration and removed the starter seeder account. Set Dhaka timezone, Bangla locale, and English fallback.
- Added a Bangla and English switch on the landing page. An encrypted browser cookie stores the preference across visits. The selected language applies to the login page and its standard authentication messages.
- Added an interactive local account command with hidden password entry, confirmation, hashing, duplicate email checks, and local-environment enforcement.
- Added role and permission tables and a server-side gate. Permissions require explicit grants even for users with an administrator role. Role assignment and grant administration remain pending.
- Added the society and activity authorization records. Checks require verified registration evidence and current, unrevoked evidence for the specific activity. The seed creates the organization without registration or live authorizations.
- Added effective-dated contribution policy records for the monthly amount in paisa, due day, and share-versus-savings classification. The live contribution check requires both verified collection authorization and an approved policy effective for the contribution period.
- Added password sign-in by email, Bangladesh mobile number, or member ID. Bangla digits and Bangladesh country-code forms normalize before account lookup and rate limiting. The local account command can assign both identifiers. Accounts currently still require an email address.
- Added suspension enforcement for password and passkey sign-in, existing sessions, and remember tokens. The managed suspension and reactivation workflow and credential revocation on reactivation remain pending.
- Pending managed production provisioning, accounts without email, first-login password setup, remaining account lifecycle controls, role administration, account-level locale preference, remaining bilingual screens, organization settings and approval screens, and wiring registration and policy checks into live-operation workflows.
- Phases 2 through 8 are pending. Live operations require human-reviewed registration evidence and approved policies.

Next, add the managed account lifecycle, starting with the first-login password change and session revocation. Preserve the existing email sign-in and verification flow when enabling accounts without email.

## Verification

- `artisan migrate --no-interaction` applied the five starter migrations to the new local SQLite database. Feature tests use in-memory SQLite.
- Switched the Herd development environment to the local MySQL database `somobaycloud`. All five starter migrations ran successfully on MySQL and were confirmed by `artisan migrate:status --database=mysql`.
- Applied the role and permission migration to local MySQL and seeded the ten role titles without accounts or grants.
- Applied the society registration migration to local MySQL and seeded the unverified society record. Verified that the `php85` launcher works for the local account command on Windows.
- Applied the contribution policy migration to local MySQL. No policy or approval records were seeded.
- Applied the login identifier migration to local MySQL. Existing email sign-in remains available.
- Applied the account suspension migration to local MySQL. Existing accounts remain active by default.
- `artisan test --compact` passed 60 tests with 269 assertions, including historical policy lookup, alternate sign-in, rate limiting, two-factor enforcement, and suspension checks across authentication methods.
- `npm run build`, `npm run types:check`, and `npm run check` passed. Vite reported that the optional font fallback optimizer was unavailable.
- Herd HTTP checks returned 200 for the landing and login pages and 404 for the registration page.
- The landing page and main login form use shared Bangla and English copy. Password recovery, two-factor challenges, account settings, and some validation messages still contain starter-kit English copy.
- `pint --test` and `phpstan analyse --memory-limit=512M --no-progress` passed. The PHPStan memory limit is scoped to the project command.
