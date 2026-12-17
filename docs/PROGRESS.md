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
- Added password sign-in by email, Bangladesh mobile number, or member ID. Bangla digits and Bangladesh country-code forms normalize before account lookup and rate limiting. The local account command can provision accounts without email using either alternate identifier. Adding an email requires verification, and password confirmation checks the signed-in account's own credentials.
- Added suspension enforcement for password and passkey sign-in, existing sessions, and remember tokens. The managed suspension and reactivation workflow and credential revocation on reactivation remain pending.
- Added the bilingual first-login password screen and route restriction for temporary passwords. Password changes rotate remember tokens and invalidate browser sessions already tied to the former password. The local account command can issue a temporary password for testing.
- Added a bilingual staff page for suspension, reactivation and assisted recovery of ordinary member accounts. It requires an explicit permission and recent password confirmation. Recovery and reactivation also require identity verification by the operator. Actions revoke credentials and record the actor, subject, action and time without recording the temporary password.
- Added bilingual role and permission administration with recent password confirmation and an audit trail. Administrators can delegate permissions they already hold, except role administration itself. Self-assignment and edits to one's own roles are blocked. An interactive local bootstrap grants the first administrator explicitly.
- Added bilingual staff-managed provisioning with an explicit permission, recent password confirmation, verified identity attestation and a delegable role. The workflow creates the user and role assignment atomically, audits both, and returns the temporary password without storing it in the audit log. Email addresses provided during provisioning remain unverified.
- Added per-account language preferences and a paginated sign-in history view. The selected language takes precedence over the browser cookie when signed in. History records successful web sign-ins and stores only a masked network prefix, timestamp and remembered-browser indicator.
- Pending production administrator bootstrap, remaining account lifecycle controls, remaining bilingual screens, organization settings and approval screens, and wiring registration and policy checks into live-operation workflows.
- Phases 2 through 8 are pending. Live operations require human-reviewed registration evidence and approved policies.

Added a bilingual registration review screen for PDF evidence. A second account with explicit registration access and recent password confirmation must approve a submission before it updates the active registration. Reverification revokes prior activity authorizations so they can be checked against the updated registration.

Collection and investment authorization evidence now uses the same independent review workflow. Each submission is tied to the verified registration in effect at submission, and a registration replacement prevents approval of evidence tied to the old registration.

Added bilingual contribution policy proposals and independent approval. Staff enter effective months, integer-paisa amounts, due dates, share allocations, share unit values, and a resolution reference. Live collections require both authorization and a valid approved policy.

Added organization profile proposals for bilingual names and addresses, contacts, and the fiscal year start. Independent approval applies the profile and makes the approved organization name visible on the landing page. Stale proposals cannot overwrite a newer profile.

Added independent policy rejection with a recorded reason. A rejected proposal stays in the audit history and releases its effective month for a corrected submission. MySQL still permits only one pending or approved proposal per month and society.

Added reviewed organization logo and default-language changes. Pending logos stay private, while the landing page shows the approved logo. Personal locale preferences and browser choices take precedence over the organization default.

Added approved date display styles to the organization profile. Sign-in history uses the approved display style, the viewer's selected language, and Dhaka time.

The interactive local administrator command can explicitly enable the three organization-settings permissions, with audited and idempotent grants. The normal role interface can delegate those permissions to a second staff account for review.

Reverting the policy rejection migration after replacements exist requires a reviewed data migration because the earlier schema cannot represent several proposals for the same month.

## Phase 2 started

- Added a bilingual staff membership intake form and pending application list. The workflow can accept applications before registration is approved. It creates neither a sign-in account nor a live financial record.
- National ID values are encrypted. A keyed digest detects duplicate IDs within the society. Neither value is sent to the application list, and validation excludes the submitted ID from session input. Coordinate digest regeneration with any future APP_KEY rotation to preserve duplicate detection.
- Added private PDF evidence and admitted/rejected decisions. Uploaded documents must exist before verification and approval. The final reviewer cannot be the submitter, an evidence uploader, or the person who verified the documents. The decision history is recorded separately from the application.
- Added numbered member records and a searchable register. Approval creates the record in the same transaction as the decision. Previously approved applications with an approval event are backfilled by the migration. A member number is assigned as `KPS-<application ID>` and points to the original application for identity data.
- Added staff member profiles and versioned nominee lists. Shares must total 100%, and another authorized staff member must approve a proposed list before it replaces the current one. Stale proposals cannot overwrite an approved list.
- Added private signed undertaking PDFs to the bilingual member profile. Staff record the template or resolution reference and signature date. Independent decisions retain rejected and superseded records, and the profile links directly to the current approved version.
- Undertaking evidence uses the existing membership permissions and recent password confirmation. Staff must use a society-approved template. The upload workflow records evidence and review, while template drafting and printable forms are pending.
- Added bilingual A4 print summaries for membership applications and approved member records. Both require staff view permission and recent password confirmation. The summaries omit National IDs, birth dates, email addresses, nominee details, and document paths.
- Next, continue the remaining membership profile fields, lifecycle and activation controls, and printable forms that require approved society wording. Admission alone leaves the member in approved status.

## Verification

- The initial bootstrap used SQLite. The local app, automated tests, and GitHub Actions now use MySQL. Automated tests rebuild the dedicated `somobaycloud_test` database and refuse the application schema.
- Switched the Herd development environment to the local MySQL database `somobaycloud`. All five starter migrations ran successfully on MySQL and were confirmed by `artisan migrate:status --database=mysql`.
- Applied the role and permission migration to local MySQL and seeded the ten role titles without accounts or grants.
- Applied the society registration migration to local MySQL and seeded the unverified society record. Verified that the `php85` launcher works for the local account command on Windows.
- Applied the contribution policy migration to local MySQL. No policy or approval records were seeded.
- Applied the login identifier migration to local MySQL. Existing email sign-in remains available.
- Applied the account suspension migration to local MySQL. Existing accounts remain active by default.
- Applied the first-login password migration to local MySQL and verified the Herd login page responds with HTTP 200.
- Applied the nullable-email migration to local MySQL.
- Applied the member account access audit migration to local MySQL, seeded its permission without granting it, and verified that the Herd route redirects unauthenticated visitors to sign in.
- Applied the role access audit migration to local MySQL and seeded its permission without granting it to an account.
- Applied the locale and login history migration to local MySQL and verified that the Herd preferences page requires sign-in.
- `artisan test --compact` passed 79 tests with 468 assertions, including precedence of the saved account language, access to only the current account's history, and network masking for IPv4 and IPv6.
- `npm run build`, `npm run types:check`, and `npm run check` passed. Vite reported that the optional font fallback optimizer was unavailable.
- Herd HTTP checks returned 200 for the landing and login pages and 404 for the registration page.
- The landing page and main login form use shared Bangla and English copy. Password recovery, two-factor challenges, account settings, and some validation messages still contain starter-kit English copy.
- `pint --test` and `phpstan analyse --memory-limit=512M --no-progress` passed. The PHPStan memory limit is scoped to the project command.
- Applied the registration review migration to local MySQL. The 80-test suite passed with 479 assertions, including private evidence access and independent approval.
- The MySQL suite passed 81 tests with 500 assertions, including policy submission with Bangla digits, rejection of invalid share units, duplicate dates, and independent approval.
- The organization profile review migration ran on local MySQL. The suite passed 82 tests with 530 assertions, including independent decisions, stale proposal protection, and use of the approved name on the landing page.
- The policy rejection migration ran on local MySQL. The suite passed 82 tests with 541 assertions, including rejection history, same-month replacement, and protection of approved versions.
- The branding migration ran on local MySQL. The suite passed 82 tests with 548 assertions, including private logo review, public display after approval, and the approved default language.
- The MySQL suite passed 83 tests with 573 assertions, including approved date display and explicit, idempotent local administrator settings grants.
- The MySQL suite passed 84 tests with 597 assertions, including authorized member intake, encrypted National IDs, duplicate detection, and exclusion of IDs from the application list and validation session data.
- The MySQL suite passed 85 tests with 610 assertions, including private evidence access, document verification, independent admission approval, and rejection of repeat decisions.
- The MySQL suite passed 85 tests with 658 assertions, including atomic numbered member creation, authorized register access, and search by Bangla name, normalized mobile number, and member ID.
- The MySQL suite passed 85 tests with 689 assertions, including profile authorization, nominee allocation totals, independent approval, and stale proposal protection.
- Refreshed the bilingual landing page, authentication layout, navigation, dashboard, and settings with responsive layouts and two persistent appearance choices. Dashboard shortcuts follow the account's existing permissions.
- Local Chrome verified Bangla and English rendering, mobile and desktop layout, sign-in rendering, and Light/Dark persistence. The MySQL suite passed 85 tests with 689 assertions. Frontend build, type checking, lint, Pint, and PHPStan passed.
- Applied the undertaking migration to local MySQL. The MySQL suite passed 85 tests with 740 assertions, including private downloads, independent decisions, stale submissions, preservation of older PDFs, and replacement of the current version. Build, type checking, lint, Pint, and PHPStan passed.
- Chrome exported a one-page PDF from a synthetic Bangla member summary. The MySQL suite passed 85 tests with 753 assertions, including print authorization, password confirmation, and National ID exclusion. Build, type checking, lint, Pint, and PHPStan passed for this slice.

## Mobile-first redesign

- Applied the emerald palette and bundled Hind Siliguri and Inter. Added mobile bottom navigation for the routes available to each account and kept the desktop sidebar, Light, and Dark options.
- Updated member register cards, application forms and status labels, and member profile headings. Financial dashboard sections and member banking navigation depend on the corresponding modules.
- Chrome checked the landing page, sign-in, dashboard, appearance settings, register, and applications at 320, 360, 375, 390, 414, 768, 1024, and 1440 pixels. The mobile drawer and Dark mode passed. The build, TypeScript, Pint, and PHPStan passed. MySQL ran 85 tests with 753 assertions.
- Reused the Bangla and English language switch on the landing page, sign-in, signed-in header, and preferences. Header changes return to the current page when the referrer is same-origin. Added the approved society name and logo to the sign-in and workspace headers, a permission-gated desktop member search shortcut, and icon-led responsive settings navigation.
- Chrome verified the sign-in language change, signed-in header, and six responsive screens across all eight widths. MySQL passed 85 tests with 758 assertions, including same-page locale redirects and rejection of off-site redirect destinations. Build, type checking, lint, Pint, and PHPStan passed.
- Password sign-in now satisfies the existing recent-confirmation window by default. Account preferences can require a separate confirmation. Remember-cookie restoration never starts a confirmation window. Removed sidebar prefetching that could request confirmation-gated routes before navigation.
- Applied the account preference migration on local MySQL. The test suite passed 88 tests with 778 assertions, including protected navigation after sign-in, expiry, the separate-confirmation preference, and remembered cookies. Build, type checking, and PHPStan passed.
- Added an original 30-frame seedling-to-fruit-tree GIF for slow page loads. It appears after 200 ms, supports Bangla and English status announcements, and uses a still image for reduced motion. Chrome verified the GIF on a delayed navigation, dismissal when the page completes, and the still fallback. The build and type checks passed, and MySQL passed 88 tests with 778 assertions.
- Expanded Organization Profile review to cover the logo, browser favicon, home-screen icon, landing image, and loading GIF, with private previews and per-asset resets. The built-in icon and loader remain the defaults, and reduced-motion users continue to see a still image.
- Applied the new branding columns to local MySQL. All 88 tests passed with 800 assertions, including MIME validation, pending review privacy, publication after approval, and resetting one asset independently. The build, type checking, Pint, and PHPStan passed.
- Replaced the default tree GIF with the supplied cooperative emblem and a CSS progress ring. The optimized emblem is about 15 KB. Approved custom loader uploads still take precedence, and reduced-motion mode shows the static emblem. Chrome verified the animation and dismissal during a delayed visit. Build, types, Pint, and all 88 tests with 800 assertions passed.
- Applied the supplied mobile dashboard reference to the management overview. The dashboard shows real, permission-gated membership totals and review queues, two-column mobile shortcuts, and a member ID when present for ordinary accounts. The financial metrics and charts in the reference depend on production modules still pending.
- Chrome verified the signed-in dashboard at all eight widths and the two-column mobile shortcut grid. Build, type checking, Pint, and PHPStan passed. The MySQL suite passed 88 tests with 822 assertions.
- Added optional family names, occupation, alternate mobile number, and present and permanent addresses to bilingual intake and authorized member profiles. Older records can leave these fields blank. The application list and print summaries omit the private details. The optional alternate mobile is normalized and does not change sign-in eligibility.
- Applied the optional profile columns to local MySQL. All 88 tests passed with 846 assertions, including mobile normalization and private profile display. Build, types, lint, Pint, and PHPStan passed.
- Added a bilingual admission timeline to authorized member profiles. It shows submission, document verification, independent approval, the current member status, and links to evidence through the existing protected download route. Activation remains pending the authorized admission fee and share processing workflow.
- The MySQL suite passed 88 tests with 856 assertions. The final date serialization change was rechecked by both membership feature tests with 236 assertions. Build, type checking, Pint, lint, and PHPStan passed.

## Accounting foundation

- Added the minimum ledger foundation ahead of admission fee and share processing. MySQL now has ledger accounts, monthly periods, journal entries, and journal lines. The posting action enforces authorization, balanced whole-paisa amounts, society and period checks, idempotent source references, and nonnegative effective-day cash balances.
- Applied the empty tables and registered the ungranted ledger permission in local MySQL. The MySQL suite passed 92 tests with 868 assertions. Pint and PHPStan passed.
- Approved chart setup, period management, linked reversals, and reconciliation remain pending. No live operation uses the posting action yet.
- Reviewed the advanced engine specification and recorded the accounting gaps and implementation sequence in the plan. Added the bilingual, date-filtered society profit and loss report. It reads exact paisa totals from posted income and expense lines and requires explicit report access and recent password confirmation.
- Confirmed the existing ledger migration on local MySQL and seeded the read-only report permission without grants. MySQL passed 93 tests with 885 assertions, covering exact results, dates, balance-sheet exclusions, and report access. Build, type checking, lint, Pint, and PHPStan passed. Project results still require project associations on posted lines.
- Added optional, same-society project attribution on posted journals and a separate permission for the project filter on the profit and loss report. Reconciliation, changed attribution on retry, and cross-society posting are covered by the ledger tests. Project registration and investment workflows remain pending.
- Applied the attribution migration and seeded the ungranted project reporting permission in local MySQL. The full suite passed 94 tests with 904 assertions. Build, type checking, Pint, and PHPStan passed.
- Added a bilingual investment project register for ledger attribution. Registration requires explicit project-management permission and recent password confirmation, checks for duplicate names within a society, and records the operator and timestamp. Registration creates a project record only. Investment approval and disbursement workflows remain pending.
- Applied the project audit migration in local MySQL and seeded the permission without role grants. All 95 tests passed with 922 assertions. Production build, type checking, Pint, and PHPStan passed.
- Added investment proposals with a whole-paisa budget, a required risk assessment, and independently recorded decisions. Rejected proposals can be revised through a new submission. Approval records the reviewer and resolution or reason and has no ledger effect. Disbursement remains dependent on approved funding, restricted cash, liquidity, concentration, and posting controls.
- Applied the proposal migration and seeded the ungranted reviewer permission in local MySQL. All 96 tests passed with 929 assertions, along with the build, TypeScript, Pint, and PHPStan.
- Added and tested the disbursement capacity calculation for approved budget, eligible cash, and remaining project exposure. It returns whole-paisa limits, floors the concentration cap, and has no posting side effects. Policy approval and reconciled funding inputs must exist before using it to post disbursements. All 99 tests passed with 937 assertions.
- Added a bilingual investment funding policy workflow with a fixed liquidity reserve and concentration cap, distinct proposal and review permissions, independent decisions, and effective-date selection as known at evaluation time. The local migration and permission seeding ran, and all 100 tests passed with 960 assertions. Live posting still requires reconciled balances and commitment data.
- Added the backend funding balance reconciliation workflow. Independent reviewers can approve a statement balance only when it matches posted entries through the exact statement date. A changed balance after a backdated posting invalidates the result. Applied the local migration and seeded proposal and review permissions without granting them. All 101 tests passed with 965 assertions, and PHPStan passed. Staff-facing reconciliation and disbursement integration remain pending.
- Exposed funding reconciliation through a bilingual staff page with scoped ledger account selection, statement reference and balance submission, independent decisions, and feedback for mismatched balances. Separate proposal and review permissions and recent password confirmation protect write routes. The page shows historical approval status, while the backend rechecks balances before returning a verified result.
- Verified staff submission, mismatch handling, and independent approval through the web routes. All 101 tests passed with 981 assertions, and the production build, type checks, and PHPStan passed.
- Connected approved project proposals, effective funding policy, reconciled cash, and independent review to investment disbursement posting. Staff supply a referenced assessment for restrictions, commitments, and exposure. Posting records a completed external payment, rejects stale ledger assessments, and writes an atomic project-tagged journal. Applied the local database migration and seeded both ungranted permissions. The build, type checks, and 102 tests with 999 assertions passed.
- Disbursement now uses posted project principal as a minimum exposure for the concentration check. A funding assessment can raise that exposure but cannot lower it. Tested rejection above the remaining cap and acceptance at the exact cap. All 102 tests passed with 1,001 assertions. Linked recoveries and impairment, and authoritative restriction and commitment records, remain pending.
- Added bilingual submission and independent posting for principal recoveries and impairment linked to a posted investment disbursement. The ledger and concentration checks now use posted principal movements as of their effective date. Replays return the original journal and cumulative movements cannot exceed principal. Applied the local migration and seeded both permissions without granting them. All 102 tests passed with 1,020 assertions, and the build, types, Pint, and PHPStan passed. Approved records for restricted funds and commitments remain pending.
