# AGENTS.md — Kalinagar Cooperative Management System

## 1. Mission and agent instructions
Act as the senior Laravel full-stack engineer, architect, financial systems engineer, UX designer and QA engineer responsible for implementing a complete bilingual cooperative management application. Work in the actual repository, not merely in chat. Inspect existing code, dependencies, database and conventions before changing anything. Preserve working features. If empty, initialize a compatible Laravel application. Implement in dependency order using the phases below. Maintain docs/PROGRESS.md with completed, pending and blocked work; record decisions and assumptions. Run relevant tests, lint, type checks and frontend build after each phase. Never claim completion without evidence. Prioritize financial correctness, security, simplicity and maintainability over visual polish. Do not introduce fake functionality or production demo balances. Ask for human review of legal policies, real payments, destructive operations, production credentials and irreversible migrations. Never run destructive database commands against production.

## 2. Organization and product
- Bengali name: কালিনগর পূর্বপাড়া যুব সমবায় সমিতি
- English name: Kalinagar Purbo Para Youth Cooperative Society
- Motto: ঐক্য, সঞ্চয়, বিনিয়োগ ও সমৃদ্ধি। / Unity, Savings, Investment and Prosperity.
- Bangladesh; BDT (৳); Asia/Dhaka; Bangla default, English alternative.
- Purpose: collective monthly contributions, approved business investments, profit/loss management, lawful profit appropriation and reinvestment, transparent member records and socioeconomic development.
- Single society initially, modular monolith, future SaaS-ready without premature multi-tenancy. Two interfaces: management and simplified member portal.

## 3. Stack and architecture
Use compatible stable Laravel/PHP, official React starter kit where appropriate, React + TypeScript + Inertia, Tailwind, accessible shadcn/ui or equivalent, MySQL 8 or supported MariaDB, Vite, Lucide, lightweight charts. Verify compatibility against official documentation before installing packages. Session authentication, Policies/Gates, optional compatible Spatie permissions, Laravel queues/scheduler/notifications, Pest or PHPUnit, maintained Excel library, Bengali-shaping-capable PDF generation. Prefer server-rendered printable HTML with tested Chromium PDF rendering if necessary. Keep controllers thin; use Form Requests, domain services/actions, enums, typed DTOs where useful, transactions and reusable components. Modules: Membership, Collections, Accounting, Investments, Governance, Reporting, Notifications, Administration. Centralize posting and business rules server-side. Avoid unnecessary abstractions.

## 4. Business policy and legal gates
Default monthly obligation BDT 1,000, due on the 10th; annual target BDT 12,000 for full-year eligible members. Admission fee and share face value configurable; late fee off by default; proposed minimum age 18, withdrawal notice 90 days, planning horizon 5 years, liquidity target 20%, project concentration limit 30% of eligible investable funds; personal lending disabled. These are proposed policy settings, not statutory facts. Use effective-dated approved policy versions, preserving historical obligations. Before live collection, require approved classification of monthly contributions as share capital, savings liability or split, with rules for share units and rounding. No guaranteed returns or principal repayment. Registration/authorization verification gates live collections and investments; allow applications and isolated test data before registration. Support Bangladesh Cooperative Societies Act 2001 and Rules 2004 including amendments and approved bylaws; review official sources https://coop.gov.bd/ and https://bdlaws.minlaw.gov.bd/ with qualified local reviewers before production. Store registration documents, bylaws, approvals and statutory registers. Never claim certified compliance. Statutory allocation percentages, voting, withdrawal, investment restrictions and legal reporting must be verified and approved, not assumed or hardcoded.

## 5. Bilingual rural-friendly UI/UX
Translate all menus, forms, buttons, statuses, validation, errors, notifications, receipts, reports, passbooks and authentication screens via shared translation resources (bn/en). Persist locale preference. Accept Bengali digits in supported numeric fields, normalize server-side, store canonical values; locale-aware currency/date formatting. Hind Siliguri (Bangla), Inter (English), locally hosted where permitted. Mobile-first, low-end Android/slow-network friendly, 48px minimum touch targets, readable type, high contrast, labels with icons, never color-only statuses, WCAG 2.2 AA target. Simple one-column mobile forms, step-by-step workflows, clear confirmation and success/error/empty/loading states. Desktop collapsible sidebar; mobile bottom navigation. Avoid clutter and needless animations. Simple mode for ordinary users, advanced accounting only for authorized staff.
Design tokens: primary #07583C, secondary #16A34A, background #F5F7F6, surface #FFFFFF, text #17251C, muted #64748B, warning #D97706, danger #DC2626, border #E2E8F0; 12–16px corners. Management quick actions: টাকা আদায়, নতুন সদস্য, খরচ লিখুন, বিনিয়োগ করুন. Member labels: আমার জমা, আমার বকেয়া, সদস্য বই, জমার রসিদ, আমার শেয়ার, নোটিশ, সাহায্য. No fake charts or dead buttons.

## 6. Authentication, access and roles
Member login via registered mobile or member ID + password; staff email optional, ordinary members need no email. Admin-assisted secure account recovery, first-login password change, secure reset, session management, rate limits, login history, activation/suspension. No predictable default passwords. Optional SMS OTP; privileged MFA where supported. Public account registration disabled by default; separate application workflow. Granular server-side policies, object-level checks, least privilege.
Roles: Super Admin (configuration, no financial bypass), President (oversight/approval), Vice President, General Secretary (members/governance), Treasurer (accounts, collection, reconciliation), Collection Officer (authorized collections and own settlements), Investment Manager (projects/proposals), Executive Member, Auditor (read-only plus observations), Member (own data and permitted aggregate reports). Configure permissions and maker-checker rules independently of titles. Prevent self-approval where required.

## 7. Member records and admission
Unique member ID; Bangla/optional English name; photo; father/mother/spouse; DOB; NID; mobile/alternative; optional email; occupation; addresses; application/approval/start dates; contribution start month; type/status; admission fee/share subscription; documents, signed undertaking, nominees and notes. Status history: pending, approved, active, suspended, resigned, deceased, terminated. Workflow application → document verification → approval → authorized fee/share processing → activation/login. Search by name/mobile/ID, duplicate detection, member profile, card, statement, application, undertaking, nominee changes, withdrawal, death settlement, import/export. No deletion with financial history. Version undertakings and store signature evidence, acceptance and approval. Undertaking states amount/deadline, bylaws, investment risk, rights, duties and settlement rules.

## 8. Monthly obligations and collections
Idempotent scheduled generation of obligations based on effective eligibility, policy and start date. Unpaid current month pending until deadline, overdue afterward; future months never overdue. Support full/partial/backdated (authorized)/multi-month/advance payments, admission fees, share purchases, savings, approved fees. Collection screen: search member → photo/name/dues → choose month(s) and amount → method/account → allocation preview → confirm → unique receipt → atomic posting → notification. Default oldest eligible outstanding first, explicit permitted allocation override. One receipt can allocate multiple obligations; prevent over-allocation and duplicates using idempotency, unique constraints, transactions and row locks. Unallocated advances must be tracked as liabilities until valid allocation, not revenue or equity. Support cash, bank, bKash, Nagad, configurable channels; manual references and verification status, never fake verified gateway payments.
Daily collector register: opening cash, collections, noncash, receipt count, reversals, handover, unsettled cash, recipient/date/approval. Cash handover is internal transfer, not new revenue. Print settlements. Reconcile collections, receipts, obligations and subledgers to ledger.

## 9. Receipts and passbooks
Unique receipt numbers under concurrency; society logo/name/registration, date, member ID/name, month/category, amount numeric and words, method/reference, outstanding dues, collector, signature/seal space, optional privacy-safe QR verification. A4/A5/80mm print and authorized reprints; reversed receipts clearly marked. Do not imply a digital name is a handwritten or certified signature. Digital passbook: dates, contribution periods, receipt, deposits, share/savings allocation, cumulative deposits, withdrawals/refunds, dividends, adjustments, reversals, current share/savings balances and officer. Historical deposits differ from current balance. Year filters, printable annual statement, Bengali/English PDFs, A5 physical passbook with signature rows and five-year format. All derived from posted records.

## 10. Accounting engine — non-negotiable invariants
Double-entry general ledger is authoritative. Every posting atomic and balanced (debits = credits). Use integer paisa or fixed precision decimal throughout; no floats for money. Financial statements derive from posted journal lines, not mutable balance fields. Operational records reference journals; member/project subledgers reconcile. Distinguish cash flows, income, assets, liabilities and equity. Prevent negative cash unless approved account type permits. Never edit/delete posted entries; authorized linked reversals/adjustments only. Use unique source references, transactional idempotency, row locks and period checks. Opening entries must balance. Track effective transaction date and actual posting timestamp. Define consistent accrual/cash recognition policy with reviewer; do not mix methods silently.
Chart of accounts:
- Assets: main/collector cash, bank, mobile wallet, external investments, receivables, inventory, fixed assets, accumulated depreciation (contra).
- Liabilities: member savings payable, unallocated advances, accounts payable, external loans, dividend payable, tax payable, cooperative development fund payable, other liabilities.
- Equity: member share capital, opening equity, retained earnings, statutory and approved reserves.
- Income: admission fee (if approved recognition), investment income, business sales, bank income, other income.
- Expenses: administration, office, travel, communication, COGS, project operating costs, bank charges, investment loss, depreciation, audit, tax and others.
Use language-independent account codes/types; configurable accounts with valid posting rules.

### Posting templates (Dr / Cr)
| Event | Debit | Credit |
|---|---|---|
| Share contribution | Cash/bank/collector cash | Member share capital |
| Savings contribution | Cash/bank/collector cash | Member savings payable |
| Unallocated advance | Cash/bank | Member advances payable |
| Advance allocation | Member advances payable | Share capital or savings payable |
| Admission fee | Cash/bank | Approved fee income account |
| External investment funding | Business investments | Cash/bank |
| Principal recovery | Cash/bank | Business investments |
| Profit received, not previously accrued | Cash/bank | Investment income |
| Investment impairment | Investment loss | Investment asset/allowance |
| Expense | Expense account | Cash/bank or payable |
| Savings withdrawal | Member savings payable | Cash/bank |
| Share refund | Approved share settlement accounts | Cash/bank |
| Loan received | Cash/bank | External loan payable |
| Loan principal repaid | External loan payable | Cash/bank |
| Dividend declared | Retained earnings | Dividend payable |
| Dividend paid | Dividend payable | Cash/bank |
| Dividend converted to shares | Dividend payable | Member share capital |
| Reserve appropriation | Retained earnings | Appropriate reserve or payable |
| Cash deposited at bank | Bank | Cash |
| Collector handover | Main cash | Collector cash |
If income already accrued, receipt clears receivable; do not recognize again. Transfers, principal recoveries and investment funding are not operating income/expense. Directly operated projects use real underlying assets, inventory, sales, expenses and liabilities; internal funding must not duplicate assets. Monthly obligations themselves do not generate revenue. Retained earnings recognized once; reinvestment changes asset mix only. Period closing must not duplicate current-year earnings in equity. Configure approved tax, reserve and recognition policies.

## 11. Finance operations
Income/expense forms: date, category, amount, method, account, project, description, voucher, payer/payee, documents, maker/approver/status. Receipt/payment/contra/journal vouchers, reimbursements, recurring expenses, budgets and printable vouchers. Multiple cash/bank/mobile accounts, opening and closing balances, linked transfers, statements and bank/cash reconciliation. Match statement lines to ledger; record discrepancies and approved adjustments. Maintain liabilities and receivables where applicable.

## 12. Investment lifecycle and project accounting
Categories: agriculture/trading, wholesale, fisheries, livestock, equipment rental, manufacturing, retail, fixed assets, other lawful businesses. Project ID, bilingual name, category, manager, type (external vs directly operated), proposal, feasibility, budget, funding source, disbursement, estimated return (not guaranteed), risk, dates/maturity, partner, contracts, documents, resolution and status. Draft → proposed → review → approved → active → hold/completed/closed/cancelled as appropriate. Require risk review and approvals, verify budget, investable liquidity, restricted funds, commitments and exposure before disbursement. Track principal recovery, profit, expenses, losses, receivables, cash flows and settlement. External outstanding principal = disbursed − recovered − recognized principal losses (adjust for approved reversals). Net project profit = recognized income − expenses − recognized losses; never subtract same loss twice. Simple ROI = net project profit / actual disbursed capital × 100, label method, handle zero. Separate actual/budget/forecast. Direct business reports derive from project-tagged underlying journals. Project closure requires reconciliation.

## 13. Capital, reserves, dividends, settlement
Display opening share capital, new shares, dividend-to-share conversion, refunds, retained earnings, reserve funds, current profit/loss, savings liabilities, assets, liabilities, equity and investable liquid funds. Assets = liabilities + equity; net equity = assets − liabilities. Investable cash = eligible liquid funds minus restrictions, liabilities/commitments and approved liquidity buffer without overlapping deductions. Distinguish total deposits from net equity. Capital growth bridge and reinvestment trace, period/cumulative views.
Profit appropriation: approved annual profit, period review/close, statutory reserves, cooperative development fund, bad debt fund where applicable, other approved funds, dividends and retention. Effective-dated verified legal percentages; no automatic distribution. Require resolution, approvals, member consent where necessary. Track declared, paid and converted dividends separately, deterministic rounding and reconciliation. Share purchase/subscription/certificates/units/transfers/refunds and ownership history; additional shares do not automatically increase voting power.
Withdrawal/death workflow: request → verify documents/nominee or lawful successor → review balances and liabilities → approval → settlement/payment → closure. Compute savings, legally determined share settlement, dividend payable, authorized adjustments and liabilities. Never promise face-value refund. Preserve history.

## 14. Management and member dashboards
Management: members/status/pending applications; today/current month collections, expected/overdue/advance; shares, savings, income, expenses, net profit/loss, invested/recovered/outstanding principal, retained earnings/reserves/dividends; cash/bank/wallet, assets/liabilities/equity, approvals, meetings, maturities. Filters and explicit as-of vs period labels. Charts for collection, income/expense, capital growth, investment allocation, project performance and cash flow. Real ledger-derived data only.
Member portal: own photo/name/ID, historical deposits, current shares/savings, monthly obligation/status, overdue/advance, next due date, last payment, dividend, authorized society summary and notices. Navigation: home, deposits, dues, passbook, receipts, shares, dividends, society progress, published projects, meetings/notices, applications, profile, nominee, complaints/help. Requests for profile correction, nominee change, withdrawal and complaints require appropriate review. No other members' records/NID or unauthorized contracts. Mobile PDF downloads.

## 15. Governance, approvals and notifications
Committees, roles, terms, elections/appointments, meeting schedule, agenda, attendance, minutes, resolutions, policy/investment/profit approvals and documents. One eligible member one vote subject to bylaws. Digital voting only if authorized; not a substitute for statutory process. Print minutes/attendance.
Maker-checker configurable by type, amount, account, project and approver count. Draft/submitted/pending/approved/posted/rejected/reversed; enforce valid transitions and independent approvals. Routine authorized collections may post immediately with daily settlement. Sensitive refunds, investments, distributions, adjustments and transfers require approved controls. Lock periods (open/review/closed/locked); exceptional reopen with authorization/reason. Append-only audit events with actor, entity, before/after (redacted), timestamp, reason, approval; never log secrets or unnecessary PII.
Notices: general/individual, meetings, contribution reminder before/on 10th, overdue after deadline, payment confirmation, investment updates, report publication, application status. Configurable schedule, in-app, optional email/SMS and authorized WhatsApp Business integration with consent. No sensitive information via unauthorized channels.

## 16. Payments and optional business modules
Gateway abstraction; manual reference workflow first. bKash/Nagad/SSLCOMMERZ only after official merchant approval and credentials, disabled by default. Signed webhook verification, server-to-server checks, idempotency, pending/failed/expired/success/refund, reconciliation; never trust frontend redirect. Secrets in environment/secure storage. Optional feature-flagged inventory/assets: products, units, suppliers, purchase/sales, stock movement, valuation/COGS, low stock; fixed asset acquisition, location, useful life, depreciation and disposal. Ledger-integrated, consistent approved valuation method; avoid enterprise ERP scope creep.

## 17. Reports and printable documents
Date filters, search, pagination, print/PDF/Excel as appropriate. Member list/status/applications, contribution/share/savings statements, dues/advances/withdrawals; daily/monthly/yearly collections, officer/method/receipt/settlement reports; chart of accounts, general ledger, journal, cashbook/bankbook, trial balance, income statement, balance sheet, cash flow, payables/receivables, savings liabilities, reserves; investment register, project P&L, recoveries, outstanding principal, ROI, maturity/risk; capital growth, dividends/reinvestment, annual summary; committee/attendance/resolutions/approval/audit. Reconcile all totals. Printable application, undertaking, ID card, A5 passbook, receipt, vouchers, collection/member registers, investment proposal/approval, meetings and statements. Test Bengali conjunct shaping and actual output, pagination, paper sizes and fonts.

## 18. Settings, import and migration
General settings: bilingual organization, logo, registration, address/contact, locale/currency/timezone/date, fiscal year/start date. Membership and finance settings: effective policies, shares/savings split, fees, due dates, withdrawal, approval thresholds, liquidity, concentration, accounts, numbering, profit/reserves. Providers/templates, backup schedules, feature flags. Changes audited and approved. Import existing Excel member lists, historical contributions, share/savings balances, dues, income/expense, projects and opening balances. Templates, mapping, preview/dry run, validation, duplicate detection, error report, approved import batch IDs and reconciliation. Never silently discard rows or double count balances plus history. Choose migration cutover with human approval.

## 19. Schema guide
Refine normalized schema with FK, unique constraints and indexes: users, roles/permissions, societies/settings/policy_versions, members, membership_applications, member_status_histories, member_documents, nominees, undertakings, contribution_plans/obligations, collections/allocations/settlements, receipts, share_transactions, member_requests, withdrawals, financial_accounts, chart_of_accounts, accounting_periods, journal_entries/lines, transactions, vouchers, reconciliations, income/expense categories, investment_projects/proposals/transactions/documents/budgets, profit_appropriations/fund_allocations, dividends/allocations/reinvestments, reserve_funds, committees/members, meetings/attendances/minutes/resolutions, approvals, notices/notifications, payment_transactions, audit_logs, attachments, optional assets/products/inventory_movements/suppliers/purchases/sales. Avoid duplicate financial truth. Index source IDs, member/project IDs, account/date/status, receipt and idempotency keys. Document relationships and constraints.

## 20. Security, reliability and deployment
CSRF, XSS, SQL injection protection, validation, secure cookies/HTTPS, hashing, rate limits, object-level authorization, private sensitive files, authorized download, upload MIME/size checks, encrypted sensitive fields as appropriate, masked NID, least privilege and data minimization. Protect against IDOR across member records, receipts, reports, APIs. Protect logs and secrets. Scheduled encrypted database/private-file backups, offsite retention, monitoring and restore test in nonproduction. No unrestricted web restore. PWA manifest/icons/installable shell, lightweight assets, lazy loading, indexes, server pagination, queued exports/notifications. Do not cache sensitive financial/member data in service worker; no offline posting without a designed sync/conflict system. On network uncertainty show clear Bengali message and safely retry with idempotency. Document scheduler/queue worker, HTTPS, environment, backups and deployment rollback. No real personal data or default production passwords in seeders; separate fictional demo data (30 members, six months, three projects, partial/advance/overdue and balanced journals).

## 21. Required acceptance tests
Use automated feature/unit/financial tests with database constraints and authorization. Validate balanced journals and reconciled subledgers in every financial scenario.
1. 30 members × 1,000 × 6 all shares = 180,000 equity/cash. Invest 100,000 → cash 80,000, investment 100,000, assets unchanged. Receive profit 20,000, expense 5,000 → profit 15,000, cash 95,000, assets/equity 195,000 (no other liabilities/tax/dividend in test).
2. Savings deposit 1,000 → cash and savings liability +1,000, no revenue/equity increase.
3. Principal recovery 40,000 → cash +40,000, investment −40,000, no profit/equity change.
4. Impairment 10,000 → investment/equity −10,000, loss +10,000, cash unchanged.
5. Reinvest 15,000 → cash −15,000, investment +15,000, assets/equity unchanged.
6. Obligation 1,000, payments 600 + 400 → due 400 then 0; correct pending/overdue deadlines.
7. Cash to bank 20,000 → only account allocation changes.
8. Duplicate submission/webhook → one receipt and one journal; concurrent operators cannot overallocate.
9. Reversal preserves original, creates balanced reverse entry and restores correct obligation.
10. Member A cannot access B's passbook, files, receipts or statements.
11. Dividend declaration 10,000 then approved conversion to shares → no new cash or profit, payable cleared.
12. Advance deposit and later allocation → liability then approved savings/share; no double count.
13. Locked period posting rejected; unauthorized/self approvals rejected; restricted liquidity respected.
14. Directly operated business internal funding not duplicated; inventory/COGS reconciles when enabled.
15. Bengali digit input, locale switch, actual Bengali PDF output, mobile navigation, import dry-run and opening balance reconciliation.

## 22. Implementation roadmap
- Phase 1: repository inspection, architecture, authentication, roles, locale, design system, settings, registration gate and base schema.
- Phase 2: membership/application/nominee/approval/activation, printable forms.
- Phase 3: accounting engine, chart, accounts, periods, openings, reversals, audit and financial tests. Do not proceed until core invariants pass.
- Phase 4: obligations, allocations, collections, receipts, daily settlement, passbooks, dues, concurrency.
- Phase 5: income/expenses, reconciliation, investments, project results, capital growth, reserves/dividends/reinvestment and settlements.
- Phase 6: member portal, governance, requests, notices and notifications.
- Phase 7: complete reports, imports/exports, print/PDF, feature-flagged inventory/assets and optional gateway abstraction.
- Phase 8: security, financial reconciliation, usability, accessibility, localization, performance, backup restore, deployment docs.
At each phase inspect dependencies, implement working vertical slices, run tests/build/typecheck/lint, review authorization/migrations, update progress. Do not proceed with broken core accounting.

## 23. Documentation and definition of done
Maintain README.md and docs/PRD.md, ARCHITECTURE.md, DATABASE_SCHEMA.md (ERD), ACCOUNTING_RULES.md, SECURITY.md, UI_UX_GUIDELINES.md, API.md, DEPLOYMENT.md, USER_GUIDE_BN.md, USER_GUIDE_EN.md, TEST_PLAN.md, IMPLEMENTATION_PLAN.md, PROGRESS.md. Record actual commands and outcomes. Deliver complete source, migrations/factories/seeders, example env without secrets, installation/deployment guide and tests. Ready only when authorized end-to-end membership, collection, passbook, accounting, investment, distribution, reporting and member portal workflows work; all ledger invariants and critical security tests pass; Bangla/English and mobile/print layouts verified; build passes. No fake dashboards, placeholders, untested claims or silent security bypasses. Report unresolved blockers and human approval requirements. Start by inspecting repository and writing plan, then implement Phase 1.
