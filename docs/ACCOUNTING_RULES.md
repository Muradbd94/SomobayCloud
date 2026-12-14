# Accounting rules

Journal lines are the source of truth for posted balances. Positive integer paisa values carry either a debit or a credit. Each entry balances, records its effective date separately from its posting timestamp, and belongs to one society and one explicitly opened accounting month.

An entry uses one line per account. Workflow services combine amounts for the same account before posting. A line can hold up to 1,000,000,000,000 paisa, and an entry can hold up to 1,000 lines. The source reference is a case-insensitive identifier scoped to the society. A retry with the same date and lines returns the existing entry, while a changed payload under the same reference is rejected.

Posting requires the explicit `accounting.post` permission. The seeder creates the permission without granting it. Posts for a society are serialized and cash accounts flagged for nonnegative balances are checked at every affected effective date, including dates after a backdated posting. A missing period, review period, closed period, or locked period rejects a new post.

The posting action currently has no public route or live collection integration. Approved chart configuration, period administration, linked reversals, admission fee and share posting, and reconciliation remain pending. Workflow-specific authorization, approved recognition rules, and independent review are required before connecting a live financial workflow.

The society profit and loss report covers an inclusive range of effective dates. It sums net credits to income accounts and net debits to expense accounts, returning exact decimal strings in paisa. Account classifications must remain immutable after posting so historical reports retain their meaning. Opening balances and principal movements belong in balance-sheet accounts. A future period-close workflow must identify closing entries explicitly so closing transfers cannot distort this report.

A journal entry can be attributed to one project in the same society. Use separate balanced entries for activity attributed to different projects. Project attribution is included in the retry fingerprint, and preexisting entries remain valid without attribution. The project report uses the same income and expense calculation as the society report. Society totals include all project entries and unattributed activity.

Disbursement capacity is the least of unused approved budget, eligible cash after restrictions and commitments and the approved liquidity reserve, and the approved project concentration cap after existing exposure. The concentration base is supplied by the applicable approved policy and the cap is rounded down to whole paisa. Restricted and committed amounts must be reconciled without overlap before calling the calculator. The calculator executes no posting and requires no database change.

Funding policies store a fixed liquidity reserve in paisa and a concentration cap in basis points. Policy proposals are independently decided and retain their decision reference. The applicable version is the latest approved effective date on or before the posting date, limited to approvals known at the evaluation time. No threshold is seeded by default. Funding reconciliation and the approved concentration base still need to be supplied before posting.
