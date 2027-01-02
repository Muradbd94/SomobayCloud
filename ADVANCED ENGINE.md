# ADVANCED PROFIT, LOSS, TIME-WEIGHTED CAPITAL AND MEMBER PROFIT DISTRIBUTION ENGINE

## 01. ROLE AND RESPONSIBILITY

Act as a Senior Laravel Developer, Financial Accounting System Architect, Cooperative Society Management Expert, Database Architect, React Developer, UI/UX Designer, and Financial QA Engineer.

Implement a complete, accurate, transparent, and auditable Profit & Loss Calculation and Member Capital Management Engine within the existing Kalinagar Purbo Para Youth Cooperative Society Management System.

Organization:

Bangla: কালিনগর পূর্বপাড়া যুব সমবায় সমিতি

English: Kalinagar Purbo Para Youth Cooperative Society

Country: Bangladesh

Currency: BDT

Timezone: Asia/Dhaka

Default language: Bangla

Secondary language: English

## 02. EXISTING APPLICATION INSTRUCTIONS

Before implementation:

- Read the existing AGENTS.md file.
- Inspect the complete repository.
- Review existing database migrations and relationships.
- Review the Accounting Engine.
- Review Member Management.
- Review Collection Management.
- Review Investment and Project Management.
- Review existing profit and loss calculations.
- Review existing approval workflows.
- Review existing financial reports.
- Review existing member dashboards.
- Identify incorrect, duplicated, or incomplete financial calculations.

Preserve existing working functionality and the current design system.

Do not rebuild the application unnecessarily.

Do not create a separate conflicting accounting system.

The existing double-entry General Ledger must remain the authoritative financial source of truth.

Extend the existing architecture using compatible migrations, services, models, components, and automated tests.

## 03. PRIMARY BUSINESS OBJECTIVES

The society collects monthly contributions from members, creates collective capital, invests in multiple businesses, earns profit or incurs losses, and reinvests eligible profits to increase capital over time.

Members may:

- Join at different dates.
- Pay different amounts of eligible capital.
- Make regular contributions.
- Make partial contributions.
- Pay outstanding contributions later.
- Purchase additional shares.
- Reinvest declared dividends.
- Transfer shares.
- Withdraw membership.
- Pass away during an accounting period.

The software must calculate financial participation fairly according to the actual eligible capital amount and its effective holding period.

Implement the following integrated modules:

1. Society Profit and Loss.
2. Project-wise Profit and Loss.
3. Member Capital-Day Calculation.
4. Period-wise Member Profit Allocation.
5. Member Loss Exposure.
6. Annual Profit Appropriation.
7. Dividend Management.
8. Dividend Reinvestment.
9. Capital Growth.
10. New Member Capital Valuation.
11. Membership Withdrawal Settlement.
12. Deceased Member Settlement.
13. Financial Calculation Explanation.
14. Audit and Financial Reports.

## 04. NON-NEGOTIABLE ACCOUNTING RULES

The following must never be classified as revenue:

- Member share capital contributions.
- Member savings deposits.
- New share purchases.
- External loan receipts.
- Investment principal recovery.
- Internal transfers between cash and bank.
- Internal transfers between projects.
- Previously recognized profit reinvestment.
- Dividend-to-share conversion.

The following must never automatically be classified as operating expenses:

- External investment principal disbursement.
- Internal project funding.
- Loan principal repayment.
- Member savings withdrawal.
- Internal financial transfers.
- Dividend payment.
- Lawful share capital settlement.

Revenue, expenses, assets, liabilities, equity, reserves, and distributions must remain separate.

Never count the same income, expense, investment, capital, or loss twice.

Use balanced double-entry accounting for every posted financial event.

Do not use floating-point arithmetic for monetary calculations.

Use integer paisa or exact decimal arithmetic.

All monetary calculations must be executed on the backend.

## 05. SOCIETY PROFIT AND LOSS FORMULA

Calculate society-wide profit or loss from posted accounting journal lines.

Formula:

Total Revenue = Sum of All Recognized Income

Total Expenses = Sum of All Recognized Expenses

Net Result = Total Revenue − Total Expenses

Net Profit = MAX(Net Result, 0)

Net Loss = MAX(−Net Result, 0)

Alternative reconciliation formula:

Society Net Result = Sum of All Project Net Results + Non-Project Revenue − Non-Project Expenses

Project expenses included in project net results must not be deducted again at society level.

Support recognized income, operating expenses, investment impairment, inventory costs, depreciation, applicable tax expense, and other approved accounting adjustments.

Support:

- Daily Profit and Loss.
- Monthly Profit and Loss.
- Quarterly Profit and Loss.
- Annual Profit and Loss.
- Custom Date Range Profit and Loss.
- Project-wise Profit and Loss.
- Consolidated Profit and Loss.

Bangladesh cooperative financial year:

July 1 to June 30 of the following year.

Keep the reporting period configurable for other operational reports.

Example:

Project A Net Profit = 50,000

Project B Net Profit = 30,000

Project C Net Loss = 10,000

Other Income = 5,000

Central Administrative Expenses = 15,000

Expected Society Net Profit = 60,000 BDT.

## 06. SOCIETY CAPITAL CALCULATION

Calculate:

Total Assets = Cash + Bank + Mobile Wallet Balances + External Investment Assets + Inventory + Receivables + Fixed Assets + Other Recognized Assets

Total Liabilities = Member Savings Payable + External Loans + Accounts Payable + Dividend Payable + Other Recognized Liabilities

Net Equity = Total Assets − Total Liabilities

Capital Movement:

Closing Equity = Opening Equity + New Share Capital + Signed Net Result − Declared Dividends − Lawful Equity Reductions + Other Approved Equity Movements

Ensure that dividend-to-share conversions and reserve transfers are accounted for correctly without counting the same equity movement twice.

Maintain the accounting equation:

Assets = Liabilities + Equity

Display separate values for:

- সদস্যদের মোট জমা
- পরিশোধিত শেয়ার মূলধন
- সদস্যদের সঞ্চয় আমানত
- সমিতির মোট সম্পদ
- সমিতির মোট দায়
- সমিতির নিট মূলধন
- বিনিয়োগে থাকা অর্থ
- নগদ ও ব্যাংক স্থিতি
- অবণ্টিত মুনাফা
- সংরক্ষিত তহবিল
- বণ্টনযোগ্য মুনাফা
- পুনর্বিনিয়োগকৃত মুনাফা
- বিনিয়োগযোগ্য তহবিল

Do not present member savings liabilities as society equity.

## 07. PROJECT PROFIT AND LOSS ENGINE

Support two distinct project accounting models.

### Model A: Directly Operated Business

Examples:

- Agricultural trading.
- Grocery business.
- Fisheries.
- Livestock.
- Equipment rental.
- Small manufacturing.
- Retail business.

Formulas:

Net Sales = Gross Sales − Sales Returns − Sales Discounts

Cost of Goods Sold = Opening Inventory + Net Purchases + Applicable Direct Procurement Costs − Closing Inventory

Gross Profit = Net Sales − Cost of Goods Sold

Project Net Result = Gross Profit + Other Project Income − Operating Expenses − Depreciation − Other Recognized Project Expenses

Track:

- Sales.
- Purchases.
- Inventory.
- Transportation.
- Labor.
- Operating expenses.
- Fixed assets.
- Receivables.
- Payables.
- Other income.
- Depreciation.
- Net profit or loss.

Do not deduct inventory purchases as expenses again if they are already included in Cost of Goods Sold.

Do not create an external investment asset for internal business funding if the underlying project assets are already recorded in the society's General Ledger.

### Model B: External Contractual Investment

Formulas:

Outstanding Investment Principal = Total Principal Disbursed − Principal Recovered − Recognized Principal Impairment + Approved Impairment Reversals

Project Net Result = Recognized Investment Income − Related Expenses − Recognized Investment Losses + Applicable Loss Reversals

Track:

- Approved investment amount.
- Actual invested principal.
- Recovered principal.
- Outstanding principal.
- Recognized investment income.
- Cash profit received.
- Project expenses.
- Recognized losses.
- Investment receivables.
- Expected completion date.
- Actual completion date.

Do not treat recovered principal as profit.

Do not recognize expected returns as actual earnings.

Example:

Investment Principal = 200,000

Principal Recovered = 100,000

Profit Received = 40,000

Related Expenses = 5,000

Expected Net Profit = 35,000

Expected Outstanding Principal = 100,000.

## 08. PROJECT ROI CALCULATION

Implement:

Simple ROI (%) = Project Net Profit or Loss ÷ Total Actual Invested Capital × 100

If invested capital is zero, return Not Applicable instead of dividing by zero.

Clearly distinguish:

- Expected ROI.
- Actual Recognized ROI.
- Cash Realized ROI.
- Period ROI.
- Lifetime Project ROI.
- Annualized ROI, only where a documented valid methodology is applicable.

Never label a lifetime ROI as an annual ROI unless the calculation supports it.

Display a Bengali explanation with every ROI calculation.

Example:

বিনিয়োগকৃত মূলধন: ২,০০,০০০ টাকা

নিট মুনাফা: ৩৫,০০০ টাকা

লাভের হার: ১৭.৫০%

## 09. MEMBER CAPITAL ELIGIBILITY

Before calculating member profit, identify the capital legally eligible for participation.

Eligible capital may include:

- Actual paid-up share capital.
- Approved additional share purchases.
- Legally effective share transfers received.
- Approved dividend-to-share conversions.
- Other capital categories explicitly authorized under the registered bylaws.

Do not automatically include:

- Unpaid monthly obligations.
- Outstanding contribution dues.
- Admission fees.
- Late fees.
- Pending payments.
- Unverified online payments.
- Member savings liabilities.
- Undeclared estimated profit.
- Unapproved share subscriptions.

Member savings must not automatically receive equity-based profit allocation.

Maintain a versioned eligibility policy.

All financial eligibility rules must be approved before production activation.

## 10. CAPITAL-DAYS METHOD

Implement a daily time-weighted eligible capital calculation.

This is the proposed Capital-Days Method.

It must remain configurable and must not be represented as a mandatory statutory dividend formula.

The primary calculation is:

Daily Eligible Capital = Eligible Capital Balance Effective on the Relevant Day

Member Capital-Days = Sum of Daily Eligible Capital Balances During the Calculation Period

Equivalent interval-based formula:

Member Capital-Days = Sum of Each Eligible Capital Balance × Number of Days That Balance Remained Effective

Calculate actual calendar days.

Support leap years.

Use Asia/Dhaka local dates for effective accounting dates.

Do not approximate every month as 30 days.

Use a documented and consistent date convention.

Default convention:

- Capital becomes eligible on its approved effective date.
- Include the effective date.
- Include the calculation period's final day.
- Stop the former owner's participation before the effective transfer date.
- The receiving owner becomes eligible on the effective transfer date.
- Do not count the same share capital for two members on the same day.

For efficient backend implementation, use half-open date intervals internally.

Convert an inclusive reporting end date into the following day's exclusive boundary.

Do not generate unnecessary daily database rows when capital movement intervals can produce identical results.

## 11. EFFECTIVE CAPITAL DATE RULES

Member capital participation must depend on both membership eligibility and actual financial effectiveness.

Eligibility Start Date = Later of:

- Membership Eligibility Start Date.
- Actual Approved Capital Effective Date.
- Applicable Calculation Period Start Date.

Eligibility End Date = Earlier of:

- Applicable Calculation Period End Boundary.
- Lawful Capital Transfer or Participation End Boundary.

Do not calculate participation before the member becomes legally eligible.

Do not backdate profit eligibility merely because a payment relates to an earlier contribution month.

Example:

February contribution due date: February 10.

Actual verified payment date: April 10.

The eligible capital starts participating from its approved April effective date, not automatically from February 10.

Store separately:

- Contribution month.
- Due date.
- Actual payment date.
- Accounting posting date.
- Approved capital effective date.

Any authorized correction to effective dates must require an auditable adjustment workflow.

## 12. CAPITAL-DAYS EXAMPLE

Member deposits:

January 10, 2027 = 1,000 BDT

February 10, 2027 = 1,000 BDT

March 10, 2027 = 1,000 BDT

Calculation end date: March 31, 2027.

Inclusive holding days:

January contribution = 81 days.

February contribution = 50 days.

March contribution = 22 days.

Capital-Days:

1,000 × 81 = 81,000

1,000 × 50 = 50,000

1,000 × 22 = 22,000

Expected Total Capital-Days = 153,000 BDT-days.

The Capital-Days value is a weighting measurement, not the member's monetary balance.

Display this calculation in understandable Bengali.

## 13. MEMBER WEIGHT CALCULATION

Formula:

Total Eligible Capital-Days = Sum of All Eligible Members' Capital-Days During the Relevant Period

Member Allocation Weight = Member Capital-Days ÷ Total Eligible Capital-Days

Member Participation Percentage = Member Allocation Weight × 100

If Total Eligible Capital-Days is zero:

- Do not allocate profit or loss.
- Do not divide by zero.
- Mark the result as unallocated.
- Require authorized accounting review.

Ensure the total participation weight equals 100% before monetary rounding whenever the denominator is positive.

## 14. PERIOD-BASED PROFIT ALLOCATION

Do not allocate the entire annual profit using only annual capital weights when members join at different times.

That approach may allow new members to participate in profit earned before their membership.

Implement period-based allocation.

Support calculation periods:

- Daily.
- Monthly.
- Quarterly.
- Custom approved accounting subperiods.

Use monthly provisional calculations as the default operational method.

However, a month must be divided into smaller calculation intervals when necessary to handle:

- New membership eligibility.
- Material capital changes.
- Share transfers.
- Member exits.
- Death-related ownership changes.
- Effective policy changes.
- Material discrete profit or loss recognition events.

Do not allocate profit recognized before a member becomes eligible to that member.

Use actual accounting recognition periods.

Do not arbitrarily spread a discrete project profit over earlier dates.

For profit economically earned across a period, use an approved accrual or period-allocation method supported by accounting records.

Do not fabricate historical profit dates.

If reliable intra-period financial data is unavailable, flag the limitation and require an approved allocation decision.

Formula:

Member Period Result = Society Period Net Result × Member Period Allocation Weight

Member Annual Provisional Result = Sum of All Eligible Subperiod Results

These are provisional economic participation calculations, not automatically declared dividends.

## 15. DIFFERENT JOINING DATE EXAMPLE

Assume:

January to June Profit = 50,000 BDT.

New Member joins July 1.

July to December Profit = 20,000 BDT.

Expected result:

The new member must receive zero allocation from the January-to-June profit pool.

The new member may participate in the July-to-December result according to actual eligible capital and holding time.

The same principle applies to historical losses.

Do not allocate pre-membership historical losses as a new member's personal loss exposure.

Historical accumulated losses and reserves may still affect the lawful valuation of society assets and shares.

## 16. SIMPLIFIED MONTHLY CALCULATION EXAMPLE

For educational demonstration only, assume members pay at the beginning of each equal-weight month.

Member A joins January and contributes for 12 months.

Member B joins April and contributes for 9 months.

Member C joins July and contributes for 6 months.

Member D joins October and contributes for 3 months.

Each contributes 1,000 BDT monthly.

Capital-Months:

A = 1,000 × (12 + 11 + ... + 1) = 78,000

B = 1,000 × (9 + 8 + ... + 1) = 45,000

C = 1,000 × (6 + 5 + ... + 1) = 21,000

D = 1,000 × (3 + 2 + 1) = 6,000

Total = 150,000

Weights:

A = 52%

B = 30%

C = 14%

D = 4%

If an approved illustrative profit pool of 6,000 BDT is eligible for allocation using these aggregate weights:

A = 3,120

B = 1,800

C = 840

D = 240

Total = 6,000 BDT.

This is a mathematical demonstration, not the default annual allocation algorithm.

Production calculations must use actual calendar dates and applicable subperiod profit pools.

## 17. IRREGULAR AND PARTIAL PAYMENT HANDLING

Example:

Member A:

January = 1,000

February = 1,000

March = 1,000

April = 1,000

Member B:

January = 1,000

February = 0

March = 0

April = 3,000

Both deposited 4,000 BDT by April.

Using simplified equal-weight months:

A Capital-Months = 10,000

B Capital-Months = 7,000

For an illustrative eligible profit pool of 1,700 BDT:

A = 1,000

B = 700

Implement actual daily calculation in production.

Support:

- Partial payments.
- Multiple payments on the same day.
- Advance payments.
- Late payments.
- Reversed payments.
- Additional shares.
- Approved dividend conversions.
- Effective share transfers.

Unallocated advance deposits must not become eligible share capital until legally classified and effective.

## 18. MEMBER LOSS EXPOSURE

Calculate recognized society and project losses accurately.

Formula:

Member Period Loss Exposure = Recognized Period Loss × Member Period Allocation Weight

Member Total Provisional Result = Sum of Positive Profit Allocations − Sum of Loss Exposure Allocations

Display:

- সময়ভিত্তিক হিসাবকৃত মুনাফা
- সময়ভিত্তিক লোকসানের অংশ
- প্রাথমিক নিট ফলাফল

This is an analytical economic exposure calculation.

Do not automatically:

- Deduct losses from member savings.
- Reduce registered share units.
- Create personal member debt.
- Create a withdrawal transaction.
- Deduct the same loss twice.
- Post a member-specific capital write-down without lawful authorization.

Recognized business losses must first be recorded in the society's financial statements.

Any subsequent reserve utilization, equity adjustment, or member liability must follow approved legal and accounting policies.

## 19. ANNUAL PROFIT APPROPRIATION

Implement a configurable and versioned profit appropriation engine.

Support:

- Statutory reserve fund.
- Cooperative development fund.
- Bad or doubtful debt fund, where applicable.
- Other authorized funds.
- Previous loss adjustment.
- Declared dividends.
- Retained earnings.
- Approved undistributed balances.

Provide initial reference settings for legal review:

- Statutory reserve: minimum 15%.
- Cooperative development fund: 3%.
- Other authorized funds: subject to the applicable legal limit.
- Bad or doubtful debt fund: applicable only to relevant society categories.

These are reference configuration values, not automatically verified production policies.

Require confirmation of current Bangladesh cooperative laws, applicable rules, society category, registered bylaws, and appropriation sequence.

Do not hardcode an unverified statutory calculation order.

Formula:

Distributable Profit = Approved Net Profit − Required Statutory Allocations − Applicable Previous Loss Adjustments − Other Required Appropriations

Prevent negative dividend pools.

If available distributable profit is zero or negative, no dividend may be declared.

Support effective-dated policies and percentage validation.

Display each calculation step and its legal or policy reference.

## 20. FINAL MEMBER DIVIDEND ALLOCATION

Separate the provisional member result from the final declared dividend.

The final dividend must be determined according to:

- Audited or appropriately verified financial statements.
- Approved profit appropriation.
- Applicable prior loss adjustments.
- Registered bylaws.
- Approved dividend eligibility.
- Lawful allocation methodology.
- General meeting or other required authorization.

Implement a configurable DividendAllocationStrategy interface.

Support:

1. Statutory share-based allocation.
2. Approved capital-days allocation.
3. Approved period-based capital-days allocation.
4. Other specifically authorized strategies.

Do not activate an unapproved allocation strategy for production dividend declaration.

For period-based allocation, preserve the original eligible member groups associated with each profit subperiod.

Apply annual appropriation and loss adjustments using an explicitly approved reconciliation policy.

The final allocation algorithm must ensure:

- No member receives a negative dividend.
- No historical period is silently reassigned to ineligible members.
- Previous losses are not deducted twice.
- Total member dividends equal the approved dividend pool.
- Unallocated or unresolved amounts are identified.
- Any residual amount is handled under approved policy.

Do not silently normalize negative provisional member results into positive dividend entitlements.

If the provisional allocation cannot be reconciled with the legally approved annual dividend pool, block finalization and request accounting review.

## 21. ROUNDING AND FINANCIAL PRECISION

Use integer paisa or exact decimal arithmetic.

Calculate allocation weights at sufficient precision.

Round only at the final monetary allocation stage.

Use a deterministic largest-remainder allocation method for rounding residuals, subject to approved policy.

Use stable member IDs as a tie-breaker.

Example:

Approved Dividend Pool = 1,000 BDT.

Three equally eligible members.

Expected allocations:

333.34

333.33

333.33

Total = 1,000.00 BDT.

Store:

- Unrounded calculated amount.
- Rounded amount.
- Rounding adjustment.
- Allocation method.
- Policy version.

Never allow rounding differences to create or destroy money.

## 22. DIVIDEND REINVESTMENT AND COMPOUND CAPITAL

Support approved dividend reinvestment.

Workflow:

Profit Calculation → Annual Appropriation → Dividend Declaration → Member Consent → Approved Share Subscription → Effective Share Capital Posting

Accounting entries:

Dividend Declaration:

Debit: Retained Earnings

Credit: Dividend Payable

Dividend Conversion:

Debit: Dividend Payable

Credit: Member Share Capital

Where shares cannot be issued for the entire amount because of face value, legal limits, or approved share pricing, handle the remaining balance separately according to policy.

Do not automatically convert every estimated profit amount into share capital.

Formula:

Closing Member Share Capital = Opening Member Share Capital + New Paid-up Shares + Approved Dividend-to-Share Conversions + Effective Shares Received − Effective Shares Transferred − Other Lawful Adjustments

Example:

Previous Share Capital = 12,000

Approved Dividend = 1,200

Approved Dividend-to-Share Conversion = 1,200

Expected Closing Share Capital = 13,200.

The additional capital participates in future calculations only from its effective date.

Reinvesting retained society profit into a project does not itself create additional member share capital.

The society's equity must not increase twice for the same profit.

## 23. NEW MEMBER CAPITAL VALUATION

Implement a separate Member Admission Capital Valuation module.

Calculate:

Net Asset Value = Total Recognized Assets − Total Recognized Liabilities

Indicative Book Value Per Share = Net Asset Value ÷ Total Outstanding Eligible Share Units

Example:

Total Assets = 600,000

Total Liabilities = 100,000

Net Assets = 500,000

Total Outstanding Shares = 4,000

Indicative Book Value Per Share = 125 BDT.

Clearly distinguish:

- Nominal Share Value.
- Paid-up Share Capital.
- Indicative Book Value.
- Approved Share Issue Price.
- Approved Share Transfer Price.

Book value is an analytical valuation indicator.

Do not automatically use book value as the legally enforceable share price.

Any new share issue or transfer price must be approved according to applicable law and bylaws.

Maintain share price history.

Do not modify historical share purchases when the approved share price changes.

Preserve accumulated historical reserves and retained earnings separately.

Prevent double counting of historical profit entitlements through both share pricing and dividend allocation.

## 24. MEMBER WITHDRAWAL AND SETTLEMENT

Integrate calculations into the existing withdrawal workflow.

Workflow:

Withdrawal Request → Balance Review → Eligibility Review → Share Ownership and Transfer Review → Authorized Approval → Lawful Settlement → Membership Closure

Show:

- Membership start date.
- Withdrawal application date.
- Effective membership end date.
- Historical total deposits.
- Current share units.
- Paid-up share capital.
- Savings balance.
- Provisional profit allocation.
- Declared unpaid dividend.
- Analytical loss exposure.
- Authorized outstanding liabilities.
- Previous settlements.
- Approved share transfer value.
- Final legally payable amount.

Formula:

Legally Payable Settlement = Refundable Savings + Declared Unpaid Dividend + Other Approved Payable Amounts − Legally Adjustable Outstanding Liabilities

Handle approved share transfer proceeds separately.

Do not automatically include original share capital as a refundable cash amount.

Do not automatically include undeclared profit in payable settlement.

Do not assume membership withdrawal automatically terminates all share-related financial rights.

Stop future monthly contribution obligations from the effective membership termination date according to approved rules.

Use actual lawful share ownership dates to determine participation rights.

Support proposed 90-day notice and 30-day review settings, subject to approval.

Preserve all historical financial records.

## 25. DECEASED MEMBER SETTLEMENT

When a member passes away:

- Record the verified death date.
- Stop future personal contribution obligations.
- Preserve existing financial history.
- Calculate provisional participation before death.
- Identify legally recognized share ownership after death.
- Verify nominee information.
- Verify death certificate.
- Verify applicable succession or nominee rights.
- Record required documents.
- Obtain authorized approval.
- Process lawful settlement or ownership transfer.

Do not automatically transfer all financial rights based only on a death date.

Do not assume death automatically extinguishes existing share-related rights.

Support eligible nominee and lawful successor workflows.

Prevent duplicate settlement claims.

Preserve pre-death and post-death ownership history.

Only authorized and legally payable amounts may be settled.

## 26. DATABASE ARCHITECTURE

Inspect existing tables before creating new ones.

Extend existing tables where appropriate.

Proposed additional entities:

- capital_eligibility_policies
- member_capital_movements
- share_ownership_intervals
- capital_calculation_periods
- profit_loss_periods
- member_capital_day_calculations
- member_period_allocations
- profit_appropriation_policies
- profit_appropriations
- profit_appropriation_lines
- dividend_calculation_batches
- dividend_allocations
- dividend_reinvestment_consents
- capital_valuation_snapshots
- share_price_histories
- member_settlement_calculations
- calculation_adjustments
- calculation_audit_logs

Important fields:

- member_id
- project_id
- accounting_period_id
- source_journal_entry_id
- membership_start_date
- membership_end_date
- effective_date
- transaction_date
- recognition_date
- period_start
- period_end
- eligible_capital
- capital_days
- participation_weight
- period_profit
- period_loss
- provisional_profit
- provisional_loss_exposure
- approved_dividend
- rounding_adjustment
- reinvested_dividend
- calculation_version
- policy_version_id
- calculation_status
- approved_by
- approved_at
- locked_at

Use appropriate foreign keys, indexes, unique constraints, and fixed-precision fields.

Do not create duplicate financial sources of truth.

Capital movement records must reconcile with the authoritative accounting and share ownership records.

## 27. BACKEND SERVICE ARCHITECTURE

Create or extend the following services:

- SocietyProfitLossService
- ProjectProfitLossService
- CapitalMovementService
- CapitalEligibilityService
- CapitalDaysCalculationService
- ProfitPeriodService
- MemberProfitAllocationService
- MemberLossExposureService
- ProfitAppropriationService
- DividendAllocationService
- DividendReinvestmentService
- CapitalGrowthService
- ShareValuationService
- MemberSettlementService
- FinancialCalculationAuditService

Use:

- Typed DTOs.
- PHP enums.
- Laravel Form Requests.
- Policies.
- Database transactions.
- Row-level locking where required.
- Idempotent operations.
- Exact decimal arithmetic.
- Queue jobs for large calculation batches.

Controllers must remain thin.

Do not place core financial calculations in React components, Blade templates, or JavaScript utilities.

## 28. PROFIT CALCULATION WORKFLOW

Implement the following workflow:

1. Select accounting period.
2. Validate accounting completeness.
3. Reconcile posted journal entries.
4. Calculate society-wide profit and loss.
5. Calculate project-wise profit and loss.
6. Generate eligible capital intervals.
7. Calculate member capital-days.
8. Calculate provisional period allocations.
9. Apply approved appropriation policy.
10. Preview member dividend allocations.
11. Validate totals and rounding.
12. Submit for independent approval.
13. Finalize dividend declaration.
14. Generate reports.
15. Lock the calculation batch.

Calculation statuses:

- Draft
- Calculating
- Provisional
- Needs Review
- Pending Approval
- Approved
- Posted
- Locked
- Superseded
- Reversed

A provisional calculation must not create a financial journal entry.

Posted declarations must create appropriate balanced accounting entries.

A calculation batch must be reproducible from its original input records and policy version.

## 29. CALCULATION AUTOMATION

Implement scheduled Laravel commands for:

- Monthly provisional profit calculation.
- Member capital-days calculation.
- Project performance summary.
- Annual appropriation preparation.
- Calculation reconciliation.

Suggested commands:

php artisan finance:calculate-profit

php artisan finance:calculate-capital-days

php artisan finance:prepare-appropriation

php artisan finance:reconcile

Use explicit accounting periods as command parameters.

Prevent concurrent duplicate calculation batches.

Automatic calculations may generate drafts and provisional reports.

Do not automatically approve, declare, pay, or reinvest dividends.

## 30. HISTORICAL CORRECTIONS AND PERIOD LOCKING

Handle late-posted expenses, corrected payments, reversed receipts, and adjusted investment results.

For open periods:

- Recalculate affected provisional results.
- Preserve previous calculation versions.
- Record the reason for recalculation.

For locked periods:

- Do not silently modify previously approved results.
- Require authorized reopening or an approved adjustment workflow.
- Preserve original reports.
- Record all accounting and allocation differences.

Never delete approved historical calculation records.

## 31. MANAGEMENT DASHBOARD UI

Maintain the existing modern emerald-green fintech design system.

Create a new financial analytics section.

Primary dashboard cards:

- সমিতির মোট সম্পদ
- বর্তমান নিট মূলধন
- মোট আয়
- মোট ব্যয়
- নিট লাভ / লোকসান
- মোট বিনিয়োগ
- ফেরত পাওয়া মূলধন
- অবশিষ্ট বিনিয়োগ
- বণ্টনযোগ্য মুনাফা
- সংরক্ষিত তহবিল
- পুনর্বিনিয়োগকৃত মুনাফা

Add responsive charts:

- মাসভিত্তিক আয় ও ব্যয়
- মূলধন বৃদ্ধির গ্রাফ
- প্রকল্পভিত্তিক লাভ-লোকসান
- বিনিয়োগের বণ্টন
- সদস্যদের মূলধন অংশগ্রহণ
- বার্ষিক আর্থিক অগ্রগতি

Use actual backend data.

Distinguish provisional calculations from approved financial results.

Do not display fake profit or growth percentages.

## 32. PROFIT AND LOSS MANAGEMENT PAGE

Create a dedicated management page:

Bangla: লাভ-লোকসান হিসাব

English: Profit & Loss Management

Include tabs:

- সমিতির হিসাব
- প্রকল্পের হিসাব
- সদস্যভিত্তিক হিসাব
- মুনাফা বণ্টন
- পুনর্বিনিয়োগ
- পূর্ববর্তী হিসাব

Provide:

- Accounting period selector.
- Date range filter.
- Project filter.
- Member filter.
- Calculation status.
- Calculation version.
- Calculation preview.
- Reconciliation status.
- Authorized approval actions.
- PDF report.
- Excel export.
- Print.

Display a calculation breakdown instead of only showing a final number.

## 33. MEMBER PROFIT AND CAPITAL PAGE

Create a dedicated mobile-first member portal page:

Bangla: আমার মূলধন ও মুনাফা

English: My Capital & Profit

Display:

- সদস্যপদ গ্রহণের তারিখ
- আমার মোট জমা
- আমার বর্তমান শেয়ার মূলধন
- আমার সঞ্চয় আমানত
- চলতি সময়ের মূলধন-দিন
- আমার অংশগ্রহণের হার
- প্রাথমিক হিসাবকৃত মুনাফা
- প্রাথমিক লোকসানের অংশ
- অনুমোদিত লভ্যাংশ
- পুনর্বিনিয়োগকৃত লভ্যাংশ
- অপরিশোধিত ঘোষিত লভ্যাংশ
- বর্তমান শেয়ার স্থিতি

Clearly label the difference between:

- Estimated economic participation.
- Provisional profit.
- Approved dividend.
- Payable dividend.
- Reinvested dividend.
- Registered share capital.
- Refundable savings.

Do not present all of these as immediately withdrawable money.

Provide a prominent button:

আমার মুনাফা কীভাবে হিসাব হয়েছে?

English: How was my profit calculated?

When clicked, open a simple explanatory page or mobile bottom sheet showing:

1. কত টাকা যোগ্য মূলধন হিসেবে ছিল।
2. কতদিন মূলধন ছিল।
3. মোট মূলধন-দিন কত।
4. সংশ্লিষ্ট সময়ের সমিতির মূলধন-দিন কত।
5. সদস্যের অংশগ্রহণের হার কত।
6. সংশ্লিষ্ট সময়ের লাভ বা লোকসান কত।
7. সদস্যের প্রাথমিক হিসাব কত।
8. চূড়ান্ত অনুমোদিত লভ্যাংশ কত।

Use actual calculations and actual accounting dates.

Avoid exposing other members' private financial information.

## 34. BENGALI CALCULATION EXPLANATION

Every important financial result must include an understandable Bengali explanation.

Example:

আপনি ১০ জানুয়ারি ১,০০০ টাকা যোগ্য শেয়ার মূলধন হিসেবে জমা দিয়েছেন। ৩১ মার্চ পর্যন্ত এই টাকা ৮১ দিন সমিতিতে ছিল। তাই এই জমার মূলধন-দিন হয়েছে ৮১,০০০।

আপনার সকল যোগ্য জমার মূলধন-দিন যোগ করে সংশ্লিষ্ট সময়ের মোট মূলধন-দিনের অনুপাতে প্রাথমিক মুনাফার অংশ নির্ধারণ করা হয়েছে।

চূড়ান্ত লভ্যাংশ সমিতির নিরীক্ষা, আইনানুগ তহবিল বরাদ্দ এবং অনুমোদিত সিদ্ধান্তের পর নির্ধারিত হবে।

Provide English equivalents.

Generate explanations from actual calculation data using translation templates.

Do not use hardcoded example values in production screens.

## 35. MOBILE-FIRST UI/UX

Most members use low-cost Android smartphones.

Use:

- Premium financial summary cards.
- Large Bengali numbers.
- Simple labels.
- Large touch targets.
- Clear visual hierarchy.
- Responsive charts.
- Expandable calculation details.
- Mobile-friendly transaction lists.
- Status labels with icons and text.
- Bottom-sheet calculation explanations.
- Clear loading and error states.

Minimum supported mobile width: 320px.

Ensure:

- No horizontal page overflow.
- No clipped Bengali text.
- No overlapping cards.
- No inaccessible buttons.
- No tiny financial labels.
- No confusing accounting terminology for ordinary members.

Retain detailed accounting information for authorized administrators and auditors.

## 36. REPORTS

Create the following reports:

1. Society Consolidated Profit and Loss.
2. Project-wise Profit and Loss.
3. Project ROI Report.
4. Investment Principal Recovery Report.
5. Member Capital Movement Report.
6. Member Capital-Days Report.
7. Period-wise Profit Allocation Report.
8. Member Provisional Profit and Loss Report.
9. Annual Profit Appropriation Report.
10. Approved Dividend Distribution Report.
11. Dividend Reinvestment Report.
12. Capital Growth Report.
13. New Member Share Valuation Report.
14. Member Withdrawal Settlement Report.
15. Deceased Member Settlement Report.
16. Financial Calculation Reconciliation Report.

Support Bangla and English.

Support PDF, Excel, and print.

Every report must include:

- Society name.
- Accounting period.
- Calculation date.
- Calculation version.
- Applicable policy version.
- Calculation status.
- Approved by, where applicable.
- Financial totals.
- Relevant calculation methodology.

Ensure Bengali PDF fonts render correctly.

## 37. PERMISSIONS AND SECURITY

Create or extend permissions:

- view_society_profit_loss
- view_project_profit_loss
- calculate_member_capital_days
- calculate_member_profit
- view_member_profit
- prepare_profit_appropriation
- approve_profit_appropriation
- declare_dividend
- approve_dividend
- process_dividend_reinvestment
- approve_share_valuation
- calculate_member_settlement
- approve_member_settlement
- reopen_financial_period
- view_calculation_audit
- export_financial_reports

Use Laravel Policies and server-side authorization.

A member must only access their own individual calculations and permitted aggregate society information.

Prevent IDOR vulnerabilities.

Require independent approvals for high-risk financial operations.

Do not allow the person preparing a sensitive dividend batch to bypass required maker-checker approval.

## 38. REQUIRED AUTOMATED TESTS

Implement comprehensive unit, feature, and financial integration tests.

Test 1: Society Profit and Loss

Project results: +50,000, +30,000, −10,000.

Other income: 5,000.

Central expenses: 15,000.

Expected net profit: 60,000.

Test 2: External Investment

Principal: 200,000.

Principal recovered: 100,000.

Profit received: 40,000.

Expenses: 5,000.

Expected profit: 35,000.

Expected outstanding principal: 100,000.

Expected simple ROI: 17.50%.

Test 3: Daily Capital-Days

January 10, February 10 and March 10, 2027.

Three eligible contributions of 1,000 each.

Calculation end: March 31.

Expected Capital-Days: 153,000.

Test 4: New Member Eligibility

Profit before membership: 50,000.

Profit after membership: 20,000.

Expected new member allocation from pre-membership profit: zero.

Test 5: Mid-Month Membership

Member joins on January 20.

A discrete profit is recognized January 10.

Expected allocation from that profit event: zero.

Test 6: Late Payment

February obligation is paid in April.

Expected capital eligibility: approved April effective date, not February.

Test 7: Partial Payment

Member pays 400 and later 600.

Each amount must participate from its own effective date.

Test 8: Member Savings

Member pays 1,000 into savings.

Expected eligible equity capital increase: zero unless a lawful approved conversion occurs.

Test 9: Profit Reinvestment

Previously recognized profit is invested in a project.

Expected additional equity from the investment transaction: zero.

Test 10: Dividend Conversion

Declared dividend of 1,200 converts into eligible share capital.

Expected share capital increase: 1,200.

Expected new cash or revenue: zero.

Test 11: Loss Recognition

Recognize investment impairment of 10,000.

Expected investment asset and society equity decrease: 10,000.

Expected automatic member savings deduction: zero.

Test 12: Share Transfer

Transfer shares from Member A to Member B on an effective date.

Ensure no duplicate daily capital participation.

Test 13: Withdrawal

Calculate lawful settlement.

Ensure undeclared profit and non-refundable share capital are not automatically included in cash payable.

Test 14: Member Death

Stop new personal contribution obligations.

Preserve lawful share ownership and succession-related entitlement history.

Test 15: Rounding

Distribute 1,000 among three equally eligible members.

Expected total allocations: exactly 1,000.00.

Test 16: Zero Eligible Capital

No division-by-zero errors.

Profit remains unallocated and flagged for review.

Test 17: Negative Annual Result

No dividend declaration allowed from a negative distributable profit pool.

Test 18: Leap Year

Verify actual calendar-day calculations for February 29.

Test 19: Locked Period

Unauthorized recalculation must not overwrite finalized records.

Test 20: Duplicate Calculation

Repeated calculation requests must not create duplicate posted dividends.

Test 21: Access Control

Member A cannot access Member B's private calculation.

Test 22: Accounting Reconciliation

Total Debits = Total Credits.

Total Assets = Total Liabilities + Total Equity.

Member and project subledgers reconcile with General Ledger balances.

Test 23: Historical Loss

New member must not receive direct personal allocation of a loss recognized before membership eligibility.

Test 24: Annual Appropriation Reconciliation

Approved dividend allocations must exactly equal the approved dividend pool.

Unresolved conflicts between period participation and annual allocation must block final posting.

Test 25: Same-Day Capital Changes

Multiple contributions, reversals, or transfers on the same effective date must calculate correctly without duplicate participation.

## 39. FINANCIAL INVARIANTS

The following conditions must always hold:

- Total Debit = Total Credit.
- Assets = Liabilities + Equity.
- Member capital balances reconcile with share records.
- Member savings balances reconcile with liability records.
- Project investment balances reconcile with the General Ledger.
- Principal recovery is not profit.
- Internal transfers are not revenue.
- Reinvestment does not duplicate recognized profit.
- Provisional results are not declared dividends.
- Member losses are not automatically collectible personal debts.
- No participation before legal eligibility.
- No duplicate share ownership participation.
- No negative dividend allocations.
- No dividend allocation above the approved pool.
- No unauthorized modification of posted records.
- Every finalized allocation is reproducible and auditable.

Block financial finalization if any mandatory invariant fails.

## 40. LEGAL AND CONFIGURATION REQUIREMENTS

The Capital-Days Method is a proposed internal financial participation methodology.

Do not claim that Bangladesh cooperative law mandates this method.

Make the following configurable and versioned:

- Capital eligibility.
- Effective date convention.
- Accounting subperiods.
- Dividend allocation method.
- Profit appropriation sequence.
- Statutory reserve requirements.
- Cooperative development fund.
- Applicable bad debt fund.
- Other fund allocations.
- Dividend limits.
- Share valuation policies.
- Withdrawal policies.
- Nominee and deceased member settlement rules.

Reference current applicable Bangladesh cooperative laws, rules, registered bylaws, and authorized accounting policies.

Require human approval from the society's authorized management and appropriate cooperative or accounting professionals before activating statutory financial policies.

Until approved, allow provisional calculation and simulation but block actual dividend declaration and settlement posting under unapproved policies.

## 41. DOCUMENTATION

Update AGENTS.md and create or update:

docs/ACCOUNTING_RULES.md

docs/PROFIT_LOSS_ENGINE.md

docs/CAPITAL_DAYS_METHOD.md

docs/DIVIDEND_ALLOCATION.md

docs/MEMBER_SETTLEMENT.md

docs/FINANCIAL_ACCEPTANCE_TESTS.md

docs/USER_GUIDE_BN.md

docs/USER_GUIDE_EN.md

docs/PROGRESS.md

Document:

- Every formula.
- Formula assumptions.
- Accounting examples.
- Date conventions.
- Database relationships.
- Allocation policies.
- Approval requirements.
- Rounding rules.
- Known limitations.
- Financial reconciliation procedures.

Provide simple Bengali explanations for administrators and ordinary members.

## 42. IMPLEMENTATION SEQUENCE

Phase 1:

Audit existing accounting architecture and correct any identified calculation inconsistencies.

Phase 2:

Implement society and project profit-loss services.

Phase 3:

Implement eligible capital movements and Capital-Days Engine.

Phase 4:

Implement period-based member profit and loss exposure calculation.

Phase 5:

Implement annual appropriation and configurable dividend allocation.

Phase 6:

Implement dividend reinvestment and capital growth.

Phase 7:

Implement share valuation, withdrawal, and deceased member settlement integration.

Phase 8:

Implement management dashboard, member portal, calculation explanations, and reports.

Phase 9:

Perform financial testing, reconciliation, security testing, mobile responsiveness testing, and Bengali localization testing.

At the end of each phase:

- Run relevant automated tests.
- Run database migration checks.
- Run frontend type checks.
- Run frontend production build.
- Review financial invariants.
- Fix identified errors.
- Update docs/PROGRESS.md.

## 43. FINAL DEFINITION OF DONE

The implementation is complete only when:

- Society profit and loss is accurate.
- Project profit and loss is accurate.
- Different joining dates are handled correctly.
- Partial and irregular deposits are handled correctly.
- Actual capital holding days are calculated correctly.
- Historical profit is not assigned to ineligible new members.
- Historical loss exposure is not incorrectly assigned.
- Statutory appropriations are configurable and approval-controlled.
- Approved member dividends reconcile exactly.
- Reinvestment does not duplicate profit.
- Withdrawal and death settlements preserve lawful rights.
- Member dashboards explain every financial result clearly.
- Both Bangla and English interfaces work.
- All important screens are mobile responsive.
- Financial calculations are auditable.
- All critical automated tests pass.
- No existing working functionality is broken.

## 44. EXECUTION COMMAND

Begin by inspecting the existing repository and AGENTS.md.

Create a gap analysis of the current financial implementation.

Prepare a detailed implementation plan.

Then implement the required functionality in the actual application files.

Do not merely explain the formulas.

Do not create mock financial data in production.

Do not create nonfunctional screens.

Do not replace the existing accounting system unnecessarily.

Prioritize financial accuracy, fair time-based participation, accounting reconciliation, security, legal configurability, bilingual explanations, and rural-friendly mobile usability.

Continue implementation according to the defined phases and record genuine blockers.

Never claim completion unless the implemented financial workflows and automated tests have been verified.