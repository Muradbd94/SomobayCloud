# Security

## Authentication and sessions

- Session authentication. Sign-in works with an email address, a Bangladesh mobile number or a member ID. Public registration is disabled.
- Accounts are created only by authorized staff, receive a temporary password, and must change it at first sign-in. Suspension revokes sessions and remember tokens.
- Sign-in is rate limited. Sign-in history stores only a masked network prefix.
- Sensitive pages require recent password confirmation (10 minutes). Each account can require a separate confirmation in its preferences.

## Authorization

- Every action checks an explicit, server-side permission. Roles carry no implicit power, so even a Super Admin needs explicit grants. The seeder creates permissions without granting any.
- Financial workflows use maker-checker review. The person who submits a request cannot approve it, and approvals that post to the ledger also require `accounting.post`.
- Object-level checks: the member portal resolves the member only from the signed-in account. Receipt lookups are scoped to that member, and staff routes stay behind their own permissions.
- Member equity, savings and advance accounts, investment accounts and dividend payable accounts cannot be posted through generic vouchers. Workflow-owned journals cannot be reversed generically.

## View as

`accounts.view-as` lets an authorized administrator see the application as another account sees it, for support and for checking permissions.

- Read-only. While viewing, every non-GET request is refused except "Stop viewing", sign-out and language change. An administrator therefore cannot use View As to approve their own requests or act as two people.
- Starting a view requires the permission, recent password confirmation and a written reason. It is rate limited.
- Excluded targets: the administrator's own account, suspended accounts, accounts waiting for a first password change, and other accounts that hold `accounts.view-as`.
- The real session stays the administrator's. The viewed account is applied only for the duration of each request and is always restored afterward.
- The view ends automatically if the administrator loses the permission or is suspended, or if the target is suspended or must change its password.
- Every view is recorded in `view_as_sessions` with the actor, target, reason, start time and end time. A banner is shown on every page while viewing.

## Data protection

- National IDs are encrypted, with a keyed digest for duplicate detection. They are never sent to list pages or kept in session input.
- Uploaded evidence is stored privately and downloaded only through authorized routes. Print views and financial pages send `Cache-Control: private, no-store`.
- Money is stored in integer paisa. Amount input accepts Bangla digits and is converted on the server without floating point.

## Pending

Backups and restore testing, security headers and HTTPS deployment configuration, MFA for privileged accounts, and a full audit log viewer are still to do.
