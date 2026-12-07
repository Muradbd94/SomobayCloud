# Implementation plan

1. Bootstrap the official Laravel React starter kit under Herd and verify PHP, Composer, Node, and the database connection. Configure Bangla as the default locale, English as the fallback, Asia/Dhaka time, and BDT.
2. Replace public account registration with managed provisioning. Add mobile and member ID login, activation and first-login password changes, server-side permissions, and bilingual authentication and navigation.
3. Add organization settings, effective-dated policy versions, and default-deny authorization for live collections and investments. Verify Phase 1 with migrations, feature tests, lint, type checks, and the production build.
4. Implement membership next, then verify double-entry ledger invariants before building collections. Follow the remaining phases in AGENTS.md in order.

Use a disposable local database for automated tests. Use MySQL or MariaDB to verify finance-related locking and concurrency before relying on those workflows.
