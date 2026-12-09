# ZAVERO Service Pro - Business Tests

These tests check that the **numbers** are right, not just that pages open.
Each test builds a small company where every figure is known, runs the real
calculation engine (the same one the Financial Results page uses), and compares
the result with a figure **worked out by hand inside the test**.

They run on their **own database** (`zavero_service_pro_test`). Your real data
is never touched. If the tests ever find themselves connected to a database whose
name does not contain the word "test", they stop immediately.

## One-time setup (once per computer)

1. Make sure MySQL is running (Herd).
2. Double-click **`setup-test-database.bat`** in the project folder.
   It creates the test database and builds the tables. If building the tables
   from empty fails, it automatically copies the *structure* (no data) of your
   real database instead.

## Every time (after Claude changes anything)

Double-click **`run-all-tests.bat`**  (or: `vendor\bin\phpunit --testdox`).
It takes a few seconds.

- Green / "ALL TESTS PASSED" = nothing broke.
- A failure shows the test name, the month, the expected number and the number
  the app gave. Copy the red text and send it to Claude.
- Lines marked **incomplete (I)** are known issues waiting for a decision - see
  "Findings" below. They are not failures.

Do not run two copies at the same time - the second one stops with a message.

## What is covered (Phase 1 - Financial Annual Plan and Financial Results)

| File | What it proves |
| --- | --- |
| `RevenueRulesTest` | Gross revenue is the forecast; **Net Revenue = Gross Revenue**; VAT and WHT are memo only and never change the P&L; by-service and by-customer trees add up |
| `CashCollectionRulesTest` | Invoice = revenue + VAT; **WHT reduces cash, not revenue**; cash / monthly / quarterly / semi-annual / annual / custom terms collect in the right month; collecting ahead becomes **Deferred Revenue**; each customer follows its own term |
| `CorporateTaxRulesTest` | Tax = plan rate x annual profit (rate always read from the plan); no tax on a loss year; tax is not paid in cash inside the year; tax payable net of WHT on the Balance Sheet |
| `BalanceSheetIdentityTest` | **Assets = Liabilities + Equity in all 12 months** (stricter than the app's own 1.00 tolerance) across cash, VAT, in-advance terms, by-customer, overdraft and every opening-balance item |
| `CashFlowStatementTest` | The Cash Flow tab reconciles: beginning + inflows - outflows = ending; ending = Balance Sheet cash; cash never negative |
| `CashPolicyAndOdaTest` | The 5-step Minimum Cash policy; overdraft (ODA) funds any gap automatically, charges rate/12 on the opening balance, is repaid first from cash; manual extra equity |
| `ModifiedPlanLockedMonthsTest` | Modified Q1/Q2/Q3: locked months = actuals, open months = forecast; a locked month with no actual is 0; master untouched; opening balance inherited |
| `ModifiedPlanSeedingTest` | The real **Create Modified Plan** button: Q1 from Master, Q2 from Q1, Q3 from Q2; edits carry through; max 3; only a master can create; name required; settings copied |
| `OpeningBalanceFlowsTest` | Existing fixed assets depreciation; receivables / payables schedules; other debtors / creditors; LT investment dividends and settlement; ROU amortisation; lease interest and rent |
| `VarianceReportTest` | Plan column = Financial Results; actual column = what was entered; missing months = 0; modified plans read the master's actuals; notes save / update / reload; bad input refused; other companies locked out |

## How I know these tests really work

I deliberately broke the app **22 different ways** (for example: hard-code the tax
rate, take WHT off revenue, double the overdraft interest, forget the VAT payment
in the Cash Flow, stop locking March in Modified Q1, let notes duplicate) and the
tests caught **all 22**. One break was missed at first (WHT on the *by-customer*
cash path), so a test was added for it.

## Findings (things the tests discovered)

Nothing in the app was changed. Each finding below needs a decision from you.

| ID | What | Where it shows |
| --- | --- | --- |
| **ZSP-001** | **Corporate tax is spread across all 12 months** (rate x each month's profit) instead of being booked **in December only**, which is the locked rule. The annual total is correct. In a year with early losses, the loss months show a **negative tax** (a credit). | `CorporateTaxRulesTest` - one test pins today's behaviour, one test states the rule and is marked *incomplete* |
| **ZSP-005** | **Create Modified Plan does not copy** the overdraft **credit limit**, the "has overdraft facility" flag or the **Business Unit depreciation allocation**. A Modified plan shows a credit limit of 0 and no BU allocation. | `ModifiedPlanSeedingTest` - same pinned + incomplete pair |
| ZSP-002 | The engine and the model list collection terms **net30 / net60 / net90 / advance**, but the database column only accepts cash, monthly, quarterly, semi-annually, annually, custom. Those four can never be saved, so that engine code is unused. | Note in `CashCollectionRulesTest` |
| ZSP-003 | The comment at the top of `CashCollectionsBuilder.php` says quarterly = "collected 3 months after". The code (correctly, matching the Deferred Revenue handling) collects **in advance**, in the first month of each period. Comment only. | `CashCollectionRulesTest` follows the code |
| ZSP-004 | Running all migrations on a completely **empty** database stopped at `2026_03_30_000013_restructure_forecast_tables...` on the MariaDB I tested with (it drops a column that is part of a key). Your MySQL may behave differently; the setup script falls back to copying your real database structure. | `setup-test-database.bat` |

When you decide to fix ZSP-001 or ZSP-005, ask Claude: the app is fixed, the
"pinned" test is deleted and the "incomplete" line removed, so the rule becomes
a normal test.

## Not covered yet (suggested next phases)

- **Phase 2:** manpower, expenses (5 tabs), new fixed assets and loans, other
  revenues, contract-based projections, Business Unit P&L and BU variance, Enter
  Actuals saving, Customer Appraisal scoring, Loan Calculator.
- **Phase 3:** screen tests (every Vue page compiles, imports exist), role /
  permission checks, company isolation on every page, Excel exports.

## Technical notes (for Claude)

- Base class `ZaveroTestCase`: every test in a rolled-back DB transaction; hard
  stop unless the database name contains `test`.
- `Support/PlanScenario`: builds company, user, service items, customers, plans
  (master / modified), forecasts, collection terms, opening balance, actuals;
  `results($plan)` runs `FinancialResultsAggregator::build()`.
- Opening-balance schedules use the screen's real format
  (`{"month":"2026-03","amount":..}`); `schedByIndex()` covers `month_index`.
- `phpunit.xml` replaces the stock sqlite config; it only runs `tests/Zavero`
  (the stock Breeze tests use `RefreshDatabase`, which would wipe the test DB).
