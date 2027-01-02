# UI/UX Upgrade Plan

**Project:** Kalinagar Purbo Para Youth Cooperative Society (কালিনগর পূর্বপাড়া যুব সমবায় সমিতি)
**Date:** 2 January 2027
**Status:** Proposal, awaiting client review
**Scope:** Frontend only (React + Inertia + Tailwind). The ledger, posting rules, permissions and server-side validation stay as they are.

---

## 1. Why we are doing this

The client is not happy with the current interface and is worried about how members and committee users will react to it. The system works: collections, receipts, passbooks, accounting, investments, governance and the member portal all function and are tested. The problem is how it *feels* to use. It reads like an accounting back office, while most of the people using it are:

- **Collection officers** taking money door to door on a low-end Android phone.
- **Members** checking "how much have I paid, how much do I owe", often with little experience of apps.
- **Committee members** (President, Secretary, Treasurer) who want a quick picture of the society and a list of things waiting for their approval.

This plan lists what is wrong today, with file references, and how to fix it in phases that each ship something usable.

> **Before Phase 1 starts:** collect the client's own complaints in writing (Section 9). The findings below come from a code review of the current UI. They are likely causes, not the client's words, so confirm them with the client before committing to the full scope.

---

## 2. Design principles for the upgrade

1. **Tasks first, modules second.** The first screen answers "what do I need to do now?", not "which accounting module do I open?".
2. **One main action per screen.** Each page has a single clear primary button. Secondary actions sit behind a "more" menu or on the detail page.
3. **Plain Bangla.** Labels use words people say out loud (টাকা জমা, বকেয়া, রসিদ). Accounting terms (জার্নাল, রিকনসিলিয়েশন, প্রিন্সিপাল মুভমেন্ট) only appear in the advanced staff area.
4. **Two separate apps.** Members get their own simple shell and navigation. They should never see the staff sidebar.
5. **Show money big and clear.** The most important figure on a screen (due, collected today, cash in hand) is the largest text on it, with a plain-language label.
6. **Never rely on color alone.** Every status has an icon, a word and a color.
7. **Nothing fake.** No placeholder charts or dead buttons. Every number comes from posted records (AGENTS.md §14).

---

## 3. Current state: findings

Severity: **High** means users will notice and struggle. **Medium** means friction or inconsistency. **Low** means polish.

### 3.1 Navigation and information architecture

| # | Finding | Where | Severity |
|---|---|---|---|
| N1 | The sidebar has **7 groups and about 32 items**, organized by system module (Membership, Collections, Finance, Investments, Reports, Governance, Administration). Daily tasks and one-time setup pages (opening balances, funding policy, year-end) sit side by side with the same visual weight. | `resources/js/hooks/use-workspace-navigation.ts` | High |
| N2 | Many labels are accountant language: "Funding controls", "Funding reconciliation", "Principal movements", "Journal reversals", "Opening balances". A Treasurer may understand them; a Collection Officer or Executive Member will not. | `lang/bn/*.php`, navigation hook | High |
| N3 | Icons repeat, so they do not help people find things: `BriefcaseBusiness` is used 3 times, `Shield` 3 times, `Undo2`, `Scale`, `CalendarCheck`, `PiggyBank` and `ChartNoAxesCombined` twice or more. For low-literacy users, icons are the main way to find things. | `use-workspace-navigation.ts` | Medium |
| N4 | **Collecting money (টাকা আদায়), the most frequent task, has no entry point of its own.** Today the path is Members → Member register → View member → member page → contributions, which is 4–5 taps plus a search. | `pages/membership/register.tsx`, `pages/membership/contributions.tsx` | High |
| N5 | The mobile bottom bar has only **Home · Members (or Profile) · More**. "More" opens the full 32-item drawer. Nothing shown is task-based. | `components/mobile-workspace-nav.tsx` | High |
| N6 | **Members use the same staff shell** (sidebar, workspace header, "More" drawer). The member labels required by AGENTS.md §5 (আমার জমা, আমার বকেয়া, সদস্য বই, জমার রসিদ, আমার শেয়ার, নোটিশ, সাহায্য) are not in the navigation. | `app.tsx` layout resolver, `pages/portal/home.tsx` | High |

### 3.2 Dashboard (management)

| # | Finding | Where | Severity |
|---|---|---|---|
| D1 | The "Quick actions" section renders **every navigation item** as a tile (`actions: groups.flatMap(...)`). A Super Admin gets about 30 identical green tiles, so it is a second copy of the sidebar, not a set of quick actions. The four specified actions (টাকা আদায়, নতুন সদস্য, খরচ লিখুন, বিনিয়োগ করুন) are lost among them. | `pages/dashboard.tsx`, `use-workspace-navigation.ts` | High |
| D2 | **11 finance figures all have the same weight**: cash, collections, expected, overdue, shares, savings, advances, earnings, assets, liabilities, equity. Nothing says which matter today, and none of them link anywhere. | `pages/dashboard.tsx` | High |
| D3 | There is no "waiting for you" list. Pending approvals (applications, vouchers, handovers, disbursements, reversals) are spread across module pages, and only membership counts appear on the dashboard. | `pages/dashboard.tsx` | High |
| D4 | There are **no charts**, although AGENTS.md §14 lists collection trend, income/expense, capital growth, investment allocation and cash flow. The ledger data to build them already exists. | — | Medium |
| D5 | There is only an "as of today" label. Figures for the current period (this month's collections) and point-in-time balances (cash, equity) are not marked apart. | `pages/dashboard.tsx` | Medium |

### 3.3 Member portal

| # | Finding | Where | Severity |
|---|---|---|---|
| P1 | Everything is on **one long scrolling page**: balances, 6 small tiles, meetings, notices, dues, passbook button, receipts and help. On a phone, the "what do I owe" answer can be three screens down. | `pages/portal/home.tsx` | High |
| P2 | Six tiles share one style (shares, savings, advance, monthly, next due, last payment), so the two things members care about most, **due now** and **paid so far**, do not stand out enough. | `pages/portal/home.tsx` | Medium |
| P3 | There is no "Pay / how to pay" guidance: no bKash/Nagad number, collector name or office hours. Members see a due amount but no next step. | `pages/portal/home.tsx` | Medium |
| P4 | Serial numbers (`RowSerial`) appear on every notice, meeting, due and receipt. They add noise and can be mistaken for amounts or IDs. | `components/row-serial.tsx`, portal home | Low |
| P5 | Reversed receipts are shown with `line-through` plus a plain border pill. Strikethrough is hard to read in Bengali script and gives no reason. | `pages/portal/home.tsx` | Medium |

### 3.4 Workflow screens

| # | Finding | Where | Severity |
|---|---|---|---|
| W1 | **Edit forms and approval forms are nested inside table cells** using `<details>`. Opening one stretches the table row, which is confusing on mobile and fragile on desktop. | `pages/membership/applications.tsx` (row actions), 6 `<details>` uses across pages | High |
| W2 | Destructive confirmations use the browser's `window.confirm()` (delete draft, withdraw). It looks different on every phone, cannot be styled, and its buttons show the browser's language ("OK / Cancel"), not the app's. | 3 files, e.g. `applications.tsx` | Medium |
| W3 | Long pages put several jobs in one place. For example, the contributions page is 585 lines covering dues, the payment form, advance allocation, preview and receipts, and the member profile is 537 lines. Users have to scroll to find the action. | `pages/membership/contributions.tsx`, `profile.tsx` | Medium |
| W4 | The payment flow has an allocation preview and a confirmation checkbox, which is good, but it is **one long form** rather than the step-by-step flow in AGENTS.md §8 (search → member → months → method → preview → confirm → receipt). | `pages/membership/contributions.tsx` | High |
| W5 | There is no clear success screen after posting a collection. The receipt number and a "Print / Share / Next member" choice should be the result, not a toast. | collections flow | Medium |

### 3.5 Visual design system

| # | Finding | Where | Severity |
|---|---|---|---|
| V1 | **Tokens differ from the approved palette** in AGENTS.md §5. Primary is `#064e3b` (spec: `#07583C`), text is `#0f172a` (spec: `#17251C`), and there is no secondary `#16A34A`, warning `#D97706` or danger `#DC2626` token. Danger is an `oklch()` value. | `resources/css/app.css` | Medium |
| V2 | Chart colors are the shadcn defaults (orange, teal, blue), not brand colors, and fail to form a coherent palette. | `resources/css/app.css` `--chart-*` | Low (until charts ship) |
| V3 | **There are 61 native `<select>` elements**, each styled with ad-hoc classes (`selectClass = 'min-h-12 rounded-xl border bg-background px-3'` is redefined per page), while `components/ui/select.tsx` exists. Dropdowns look inconsistent. | `pages/**` | Medium |
| V4 | The status badge (`WorkspaceStatus`) only knows `approved/active` (green) and `rejected/suspended` (red). Everything else (pending, overdue, draft, reversed, verified, locked) is the same grey, and overdue is not shown as a warning. The portal uses a second, different badge style. | `components/workspace-status.tsx`, `portal/home.tsx` | High |
| V5 | Some colors are hard-coded outside the tokens, for example `text-green-600` for the login status and `text-emerald-100` on the dashboard. | `pages/auth/login.tsx`, `dashboard.tsx` | Low |
| V6 | Page headers show only a title. There is no subtitle ("what this page is for"), no back link on mobile and no consistent action slot. Intro text is a loose `<p>` beneath. | `components/workspace-page-header.tsx` | Medium |
| V7 | Bangla font: the CSS asks for `Hind Siliguri` and falls back to `Nirmala UI` / `Noto Sans Bengali`, but no font files are bundled in `public/fonts`. On many Android phones it will fall back to the system font, so numbers and conjuncts look different from the print output. Check what `@fonts` in `app.blade.php` actually loads. | `resources/css/app.css`, `resources/views/app.blade.php` | Medium |
| V8 | Loading and empty states are thin. Only 4 pages use `Skeleton`/`Spinner`. Empty tables show one line of text with no next step ("No members yet. Add the first member"). | `pages/**`, `components/data-table.tsx` | Medium |

### 3.6 What already works (keep it)

- 48px touch targets (`min-h-12`) are used consistently on buttons and inputs.
- `bdi` wrapping for names and IDs, tabular numbers for money, and Bengali-digit formatting via `Intl` and `formatPaisa`.
- Tables turn into stacked cards on small screens (`data-table.tsx`).
- The collapsible sidebar, skip-friendly semantics, `aria-current` and the reduced-motion-aware page loader.
- The allocation preview and explicit confirmation before posting a payment.
- The branded page loader with the society logo.

The upgrade builds on these. It is not a rewrite.

---

## 4. Target experience

### 4.1 Staff: task-based home ("আজকের কাজ")

```
┌──────────────────────────────────────────┐
│  শুভ সকাল, রহিম ভাই          [লোগো]       │
│  কোষাধ্যক্ষ · ২ জানুয়ারি ২০২৭              │
├──────────────────────────────────────────┤
│ [৳ টাকা আদায়] [+ নতুন সদস্য]              │  ← 4 big actions, role-filtered
│ [✎ খরচ লিখুন] [↗ বিনিয়োগ করুন]             │
├──────────────────────────────────────────┤
│ ⏳ আপনার অনুমোদনের অপেক্ষায় (৫)             │  ← one list, all modules
│   • ৩টি সদস্য আবেদন            →           │
│   • ১টি খরচের ভাউচার ৳২,৫০০     →           │
│   • ১টি ক্যাশ হস্তান্তর ৳১২,০০০   →           │
├──────────────────────────────────────────┤
│ এই মাস (জানুয়ারি)                          │  ← period figures, labelled
│  আদায় ৳১৮,০০০ / প্রত্যাশিত ৳৩০,০০০  ▓▓▓▓░░ 60% │
│  বকেয়া সদস্য ১২ জন  →                      │
├──────────────────────────────────────────┤
│ আজ পর্যন্ত (as of today)                   │  ← point-in-time, labelled
│  নগদ ও ব্যাংক ৳৯৫,০০০ · মোট মূলধন ৳১,৯৫,০০০  │
│  [বিস্তারিত হিসাব দেখুন →]                   │
├──────────────────────────────────────────┤
│ [চার্ট: ৬ মাসের আদায়]                       │  ← ledger-derived only
└──────────────────────────────────────────┘
```

- The 4 quick actions are fixed and filtered by permission. A Collection Officer sees only টাকা আদায়.
- "Waiting for you" combines every pending item the user is allowed to act on. Items the user created are excluded, in line with the no-self-approval rule.
- Period figures and balance figures sit in separate, labelled blocks (fixes D5).
- The full finance grid moves to a "Society accounts at a glance" page under Reports.

### 4.2 Staff: simplified navigation

Reorganize by **how often** things are used, and hide setup behind a single "Settings & setup" area:

| Section (bn / en) | Items | Who sees it |
|---|---|---|
| হোম / Home | Today's tasks | All staff |
| টাকা আদায় / Collect | Collect payment, Today's register & handover, Receipts | Collectors, Treasurer |
| সদস্য / Members | Member list, Applications, New member | Secretary, President |
| হিসাব / Accounts | Income & expense, Bank & cash, Dividends | Treasurer |
| বিনিয়োগ / Projects | Projects, Disburse, Recoveries | Investment Manager |
| সভা ও নোটিশ / Meetings | Meetings, Notices | Secretary |
| রিপোর্ট / Reports | Accounts at a glance, Profit & loss, Balance sheet, Project results | Committee, Auditor |
| ⚙ সেটিংস ও সেটআপ / Settings | Society profile, policies, chart of accounts, opening balances, periods & year-end, funding policy/controls/reconciliation, journal reversals, imports, users & roles, view-as | Admin, Treasurer |

- No group has more than 4 daily items. Advanced accounting tools are still there, one level down ("Simple mode for ordinary users, advanced accounting only for authorized staff", AGENTS.md §5).
- Each item gets a **unique icon** and a **plain-Bangla label** with a short description shown in the Settings list.
- **Mobile bottom bar for staff:** হোম · টাকা আদায় · সদস্য · অনুমোদন (badge count) · আরও.

### 4.3 Staff: collection flow ("টাকা আদায়")

A dedicated route with one step per screen on mobile and a two-column layout on desktop:

1. **Find member:** one large search box (name, mobile or member ID, Bengali digits accepted) and recent members below it.
2. **Confirm member:** photo, name, ID and a big **"Due: ৳2,000 (2 months)"** figure.
3. **What is being paid:** months pre-selected oldest first, amount pre-filled, with quick chips (১ মাস / ২ মাস / সব বকেয়া / অন্য পরিমাণ).
4. **How:** large method buttons with icons (নগদ / bKash / Nagad / ব্যাংক) and a reference field only when needed.
5. **Check:** the existing allocation preview in plain sentences ("জানুয়ারি ৳১,০০০ পরিশোধ হবে, ফেব্রুয়ারি ৳১,০০০ পরিশোধ হবে"), then one **Confirm** button.
6. **Done:** a full success screen with a tick, receipt number, amount and the buttons **Print receipt**, **Share**, **Next member** (goes back to step 1 with focus in search).

The same idempotency key, server-side allocation and row locks are kept, so only the UI changes. A network error keeps the form filled and shows a clear Bengali retry message (AGENTS.md §20).

### 4.4 Member portal: separate, simple app

A dedicated `PortalLayout` with no sidebar: a society header, a large page title and a bottom bar.

**Bottom bar:** হোম · আমার জমা · বকেয়া · রসিদ · আরও (সদস্য বই, আমার শেয়ার, নোটিশ, সভা, প্রোফাইল, নমিনি, আবেদন, সাহায্য)

**Home screen:**

```
┌───────────────────────────────┐
│ [ছবি] মোঃ করিম · সদস্য নং ০২৩  │
├───────────────────────────────┤
│  এখন বকেয়া                     │
│  ৳২,০০০                        │  ← largest text on screen
│  ⚠ ১ মাস মেয়াদোত্তীর্ণ · পরের তারিখ ১০ ফেব্রুয়ারি │
│  [কীভাবে জমা দেবেন →]           │
├───────────────────────────────┤
│  মোট জমা ৳১২,০০০  │ শেয়ার ৳১০,০০০ │
│  শেষ জমা: ৳১,০০০, ৫ ডিসেম্বর    │
├───────────────────────────────┤
│ 📢 নতুন নোটিশ (১)  →            │
│ 📅 পরের সভা: ১৫ জানুয়ারি →       │
├───────────────────────────────┤
│ [📖 সদস্য বই দেখুন]               │
└───────────────────────────────┘
```

- Dues, receipts, passbook, shares and notices each get their **own page** instead of one long scroll.
- The due card state is shown with icon + word + color: ✓ পরিশোধিত (green), ⏳ বাকি আছে (amber), ⚠ মেয়াদোত্তীর্ণ (red), 📅 আগামী (grey).
- "How to pay" page: collector name and phone, office hours and bKash/Nagad instructions, taken from society settings. No in-app payment until a gateway is approved (AGENTS.md §16).
- A reversed receipt shows a clear "বাতিল" badge with its reason and date, and no strikethrough.

### 4.5 Workflow pattern: list → detail → action

Replace forms in table cells (W1) with one consistent pattern:

- **List page:** search, filters, rows with status badges and one "View" action.
- **Detail page:** header with status, a summary card, a timeline of status history, then **one primary action** for the current step (Verify / Approve / Reject) at the bottom. On mobile it is a sticky bar.
- **Edit:** its own page or a sheet (`components/ui/sheet.tsx`), never inline in a table row.
- **Confirmations:** a shared `ConfirmDialog` built on `ui/dialog.tsx`, translated, with the consequence spelled out ("এই খসড়া মুছে যাবে। এটি ফেরত আনা যাবে না।") and a red confirm button for destructive actions. This replaces every `window.confirm`.
- **Approval with reason:** reject and reverse actions always ask for a reason in the dialog.

---

## 5. Design system changes

### 5.1 Tokens (`resources/css/app.css`)

Align to AGENTS.md §5 and add the missing semantic tokens:

| Token | Current | New | Use |
|---|---|---|---|
| `--primary` | `#064e3b` | `#07583C` | Brand, primary buttons |
| `--secondary-brand` (new) | — | `#16A34A` | Success, "paid" |
| `--foreground` | `#0f172a` | `#17251C` | Body text |
| `--muted-foreground` | `#4c6357` | keep `#4c6357`* | Secondary text |
| `--warning` (new) | — | `#D97706` (text `#92400E` on `#FEF3C7`) | Pending, overdue soon |
| `--danger` | oklch | `#DC2626` (text `#B91C1C` on `#FEE2E2`) | Overdue, rejected, reversed |
| `--success` (new) | — | `#15803D` on `#DCFCE7` | Paid, approved, verified |
| `--info` (new) | — | `#1D4ED8` on `#DBEAFE` | Notices, upcoming |
| `--chart-1..5` | shadcn defaults | brand-derived series (green, amber, slate, teal, red) | Charts |

\* The spec's `#64748B` has only about 4.5:1 contrast on `#F5F7F6`, which is borderline for small Bengali text. The current `#4c6357` passes more comfortably. **Recommend keeping it. Needs client sign-off.**

Dark mode values must be updated to match. Each new token needs a dark pair.

### 5.2 Typography

- Bundle **Hind Siliguri** (400/500/600/700) and **Inter** as local `woff2` files in `public/fonts`, subset where the licence allows, with `font-display: swap`.
- Base size **16px** (17px for the portal), line height 1.6 for Bangla. Money figures use a `text-money` utility: tabular, semibold, with a larger size for hero numbers.
- Check that conjuncts (ক্ষ, ত্র, ন্দ্র, স্ব) render the same on screen and in PDF output.

### 5.3 Shared components to add or standardize

| Component | Purpose | Replaces |
|---|---|---|
| `StatusBadge` | One map of every status to icon + word + tone (success / warning / danger / info / neutral) | `WorkspaceStatus`, portal pills |
| `MoneyStat` | Label, big amount, optional "as of" or "this month" caption, optional link | Dashboard and portal tiles |
| `PageHeader` v2 | Title, one-line description, back link (mobile), primary action slot | `WorkspacePageHeader` + loose intro `<p>` |
| `ConfirmDialog` | Translated, consequence text, optional reason field | `window.confirm` |
| `SelectField` | Labelled wrapper around `ui/select` with error slot and 48px height | 61 native `<select>` + per-page `selectClass` |
| `EmptyState` | Icon, message and a next-step button | One-line empty text |
| `Stepper` | Step indicator for collection, admission and withdrawal flows | — |
| `ActionList` | "Waiting for you" rows with count, amount and link | — |
| `MemberCard` | Photo, name, ID, status, due, reused in collection and the profile header | Ad-hoc blocks |
| `SuccessPanel` | Full-page success with next actions | Toast-only success |

### 5.4 Charts

Add one lightweight chart library (for example Recharts, after checking React 19 compatibility), or plain SVG for simple bars. Rules:

- Only ledger-derived series: monthly collections vs expected, income vs expense, capital growth, investment allocation.
- Every chart gets a text or table alternative and a visible "as of / period" label.
- No chart is shown when there is no data. Use an empty state instead.

---

## 6. Implementation phases

Each phase can be released on its own, and each ends with `npm run types:check`, `npm run check` and `npm run build`, the Pest suite, and a manual check on a real low-end Android phone in Bangla.

| Phase | Deliverable | Fixes | Estimate |
|---|---|---|---|
| **0. Discovery** (before coding) | Client feedback session, top 10 complaints ranked, 3–5 users observed doing real tasks (collect, check dues, approve), baseline timings (Section 8) | — | 2–3 days |
| **1. Foundation** | Tokens, local fonts, `StatusBadge`, `MoneyStat`, `PageHeader` v2, `ConfirmDialog`, `SelectField`, `EmptyState`, with no page-flow changes yet | V1–V8, W2 | 4–5 days |
| **2. Navigation & staff home** | New navigation groups and labels, unique icons, Settings & setup area, staff bottom bar, task-based dashboard with the 4 fixed actions and "Waiting for you" | N1–N3, N5, D1–D3, D5 | 5–6 days |
| **3. Collection flow** | Dedicated টাকা আদায় route, stepper, success screen, "next member" loop | N4, W4, W5 | 5–7 days |
| **4. Member portal** | `PortalLayout`, member bottom bar, split pages (home, deposits, dues, receipts, passbook, shares, notices, help, how to pay) | N6, P1–P5 | 6–8 days |
| **5. Workflow pages** | List → detail → action for applications, vouchers, disbursements, reversals, withdrawals; remove forms in table cells; split long pages | W1, W3 | 6–8 days |
| **6. Charts & reports polish** | Ledger-based charts on the dashboard, report page headers, print preview consistency | D4 | 3–4 days |
| **7. Verification** | Accessibility pass (WCAG 2.2 AA), Bangla/English copy review, slow-3G test, usability re-test against the baseline | — | 3–4 days |

Estimates are for one full-stack developer and are indicative. Phases 3 and 4 give the client the most visible improvement, so they can be brought forward if the client wants results early, provided Phase 1 components are ready.

### Backend touchpoints (small, no accounting changes)

- A `pendingApprovals` aggregate prop for the dashboard, built from existing approval queries and filtered by policy, excluding self-created items.
- A portal route per member section (dues, receipts, shares), all reusing existing authorization checks on the member's own data.
- A dedicated collection route, or a member search endpoint, that reuses the current contribution store action and idempotency.
- A monthly collection series for the chart, from posted journal lines only.
- Society settings fields for "how to pay" (collector contact, office hours, wallet numbers), added with an audited change.

---

## 7. Copy and language guidelines

- Write Bangla first, then English. Use short sentences and active voice ("টাকা জমা হয়েছে", not "জমা সম্পন্ন করা হয়েছে").
- Use one word for one concept everywhere. Pick it once and record it in a glossary in `lang/bn/interface.php`:
  - জমা (deposit), বকেয়া (due), মেয়াদোত্তীর্ণ (overdue), অগ্রিম (advance), রসিদ (receipt), শেয়ার (share), সঞ্চয় (savings), অনুমোদন (approval), বাতিল (reversed/cancelled).
- Error messages say what happened and what to do next: "ইন্টারনেট সংযোগ নেই। টাকা এখনো জমা হয়নি। আবার চেষ্টা করুন।"
- Never show raw status keys (`pending_verification`) or English codes in the Bangla UI.
- Never promise returns or refunds in UI copy (AGENTS.md §4).

---

## 8. How we will measure success

Record these in Phase 0 and repeat them in Phase 7 with the same users:

| Task | User | Target |
|---|---|---|
| Collect one month's payment and print the receipt | Collection Officer | ≤ 60 seconds, ≤ 6 taps after login, no help needed |
| Find "how much do I owe and by when" | Member | ≤ 10 seconds from login, on the first screen |
| Find and approve a pending application | Secretary / President | ≤ 3 taps from home |
| Find last month's receipt and open it | Member | ≤ 3 taps |
| Understand what each main menu item does | New committee member | 80% correct without explanation |
| Overall satisfaction (simple 1–5 face scale, in Bangla) | All groups | ≥ 4 |

Technical checks: Lighthouse accessibility ≥ 95 and performance ≥ 80 on mobile emulation; first load under 3 seconds on slow 3G for the portal home; no horizontal scroll at 360px width.

---

## 9. Client feedback to collect (Phase 0)

The findings in Section 3 come from the code. Before building, confirm them with the client and fill in this table:

| # | What the client/user said (their words) | Screen | Who | Matches finding | Priority |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 3 | | | | | |

Questions to ask:

1. Which screen do you dislike most, and why?
2. Is the problem mainly **looks** (colors, fonts, "feels old or plain"), **finding things** (menus), or **doing things** (too many steps)?
3. Who will use the app most: collectors, members or committee? On what phones?
4. Show 2–3 apps your members already use comfortably (bKash, Nagad, a bank app). Which should ours feel like?
5. Is there a logo, color or style preference beyond the approved green palette?
6. Must any part work well on a shared office desktop or printer?

Then show the Section 4 mockups to the client and get approval on layout and navigation **before** Phase 2.

---

## 10. Out of scope and human decisions needed

**Out of scope:** changes to accounting rules, posting templates, permissions, legal policies or payment gateways. Offline posting is also out of scope (AGENTS.md §20).

**Decisions needed from the client or committee:**

1. Approve the new navigation grouping and Bangla labels (Section 4.2).
2. Approve the color adjustments, especially keeping the darker muted text for readability (Section 5.1).
3. Confirm the "how to pay" content and the contact numbers to show to members.
4. Decide whether members may see society-level figures (total fund, projects) on their home screen, and which ones (AGENTS.md §14, "authorized society summary").
5. Confirm the font licence for local hosting of Hind Siliguri and Inter (both are SIL OFL, so this should be fine, but confirm).
6. Choose the phase order: foundation first (recommended), or collection and portal first for quicker visible results.
