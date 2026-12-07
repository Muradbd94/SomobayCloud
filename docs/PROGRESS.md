# Progress

## Phase 1 in progress

- Inspected the new repository, which contained AGENTS.md and no application or database.
- Bootstrapped the official Laravel React starter kit and linked somobaycloud.test in Herd with site-specific PHP 8.5. Node 24.22.3 and npm 11.19.1 were detected.
- Disabled public account registration and removed the starter seeder account. Set Dhaka timezone, Bangla locale, and English fallback.
- Pending managed provisioning, member login identifiers, account lifecycle controls, roles and permissions, bilingual screens and locale preference, organization settings, policy versions, and live-operation gates.
- Phases 2 through 8 are pending. Live operations require human-reviewed registration evidence and approved policies.

## Verification

- `artisan migrate --no-interaction` applied the five starter migrations to the new local SQLite database. Feature tests use in-memory SQLite.
- `artisan test --compact` passed 41 tests with 146 assertions, including disabled public registration.
- `npm run build`, `npm run types:check`, and `npm run check` passed. Vite reported that the optional font fallback optimizer was unavailable.
- Herd HTTP checks returned 200 for the landing and login pages and 404 for the registration page.
- The landing page uses shared Bangla and English copy. Authentication and account settings still contain starter-kit English copy.
- `pint --test` and `phpstan analyse --memory-limit=512M --no-progress` passed. The PHPStan memory limit is scoped to the project command.
