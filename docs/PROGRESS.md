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
- Pending managed production provisioning, member login identifiers, account lifecycle controls, role administration, account-level locale preference, remaining bilingual screens, organization settings and approval screens, and wiring registration and policy checks into live-operation workflows.
- Phases 2 through 8 are pending. Live operations require human-reviewed registration evidence and approved policies.

## Verification

- `artisan migrate --no-interaction` applied the five starter migrations to the new local SQLite database. Feature tests use in-memory SQLite.
- Switched the Herd development environment to the local MySQL database `somobaycloud`. All five starter migrations ran successfully on MySQL and were confirmed by `artisan migrate:status --database=mysql`.
- Applied the role and permission migration to local MySQL and seeded the ten role titles without accounts or grants.
- Applied the society registration migration to local MySQL and seeded the unverified society record. Verified that the `php85` launcher works for the local account command on Windows.
- Applied the contribution policy migration to local MySQL. No policy or approval records were seeded.
- `artisan test --compact` passed 53 tests with 227 assertions, including historical policy lookup and the live contribution registration and policy checks.
- `npm run build`, `npm run types:check`, and `npm run check` passed. Vite reported that the optional font fallback optimizer was unavailable.
- Herd HTTP checks returned 200 for the landing and login pages and 404 for the registration page.
- The landing page and main login form use shared Bangla and English copy. Password recovery, two-factor challenges, account settings, and some validation messages still contain starter-kit English copy.
- `pint --test` and `phpstan analyse --memory-limit=512M --no-progress` passed. The PHPStan memory limit is scoped to the project command.
