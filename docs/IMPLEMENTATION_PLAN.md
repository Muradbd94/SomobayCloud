# Implementation plan

1. Bootstrap the official Laravel React starter kit under Herd and verify PHP, Composer, Node, and the database connection. Configure Bangla as the default locale, English as the fallback, Asia/Dhaka time, and BDT.
2. Replace public account registration with managed provisioning. Add mobile and member ID login, activation and first-login password changes, server-side permissions, and bilingual authentication and navigation.
3. Add organization settings, effective-dated policy versions, and default-deny authorization for live collections and investments. Verify Phase 1 with migrations, feature tests, lint, type checks, and the production build.
4. Implement membership next, then verify double-entry ledger invariants before building collections. Follow the remaining phases in AGENTS.md in order.

Use a disposable local database for automated tests. Use MySQL or MariaDB to verify finance-related locking and concurrency before relying on those workflows.

## Advanced financial engine

The journal currently supports authorization, balanced posting, period checks, retry protection, and cash constraints. Membership has reviewed admissions and signed undertaking evidence. Project records, project-linked journal lines, eligible member capital movements, period close, reversals, and live contributions are pending. The society report can be built from existing account types while those workflow dependencies are addressed.

1. Reconcile society income and expenses from the same posted journal used by the rest of the app. Verify inclusive date ranges, corrections, losses, and exclusion of balances and internal transfers. Add permission-gated reporting.
2. Add approved chart and period controls and linked reversals. Persist project associations on the posting side before calculating project results. Reconcile project and non-project amounts to the society report.
3. Persist immutable, member-linked eligible capital movements alongside their journal entries. Build capital-days from opening capital and dated changes, including transfers and backdated corrections. Verify leap days, mid-period admission, and zero eligibility.
4. Calculate draft profit shares and loss exposure from reconciled period results and eligible capital-days. Keep drafts separate from posted dividends. Record the exact data and policy version for reproducibility.
5. Add versioned appropriation rules and independent approval. Allocate whole paisa with deterministic remainder handling and reconcile all approved allocations to the declared amount.
6. Post approved dividend payments and elections to reinvest using linked journal entries. Add settlement and valuation workflows after their effective rules and evidence requirements have been reviewed.
7. Extend bilingual staff and member reports with scoped access, calculation explanations, and exports. Verify project consolidation, capital-day totals, reversal behavior, privacy, and responsive display before enabling the corresponding live workflows.
