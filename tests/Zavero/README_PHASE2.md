# ZAVERO Service Pro - Phase 2 tests

Modules covered: Manpower, Expenses, Fixed Assets (new assets and loans),
Other Revenues, Enter Actuals, Customer Appraisal, Loan Calculator.

## How to run
    php artisan test tests/Zavero/Phase2          (all of Phase 2)
    php artisan test tests/Zavero/Phase2/LoanCalculatorTest.php   (one module)

Expected result (whole project): php artisan test -> 406 passed, 0 incomplete, 0 failed.
Every EXPECTED test is now a real test; ZSP-008 to 027 (except 007 and 031 below) and ZSP-030 to 036 are FIXED.
Still only pinned (current behaviour recorded, no fix made): ZSP-007 (Manpower annual increase % ignored) and ZSP-031 (term rounded up to the interval). Both wait for a decision.

## What "incomplete" means
An incomplete test is marked EXPECTED. It describes how the app SHOULD behave,
and it is skipped because today's app behaves differently. Each one is tied to a
finding (ZSP-xxx). When you fix a finding, remove the markTestIncomplete line in
its EXPECTED test and it becomes a normal test that guards the fix.

A normal test next to an EXPECTED one is a "pinned" test: it records today's
behaviour, so it will fail the day you fix the finding. That is your signal to
swap it for the EXPECTED version.

## Findings (ZSP-009 to ZSP-036) - FIXED unless stated
Expenses:   009 pct_collection cannot be saved (DB enum) | 010 Modified plan loses
            payment terms of direct expenses | 036 "Annual Inc. %" box is ignored
Fixed Assets: 011 has_fixed_assets never set | 012 no interest in grace months |
            013 instalments past December pile into December | 014 start date before
            plan year breaks gross/net FA | 015 equity% + debt% not 100 unbalances BS |
            016 FIXED - other company's user was able to read/write | 017 FIXED - instalment
            purchases used to unbalance the BS
Other Revenues: 018 has_other_revenues column missing | 019 Modified plans ignore
            actual other revenue/cost | 020 FIXED - uncollected other revenue was missing from BS
Enter Actuals: 021 planned salary shown 8704 vs plan 10000 | 022 import writes
            quantity 0 | 023 template is blank, partial import wipes saved months
Customer Appraisal: 024 server trusts client points | 025 other company's customer
            can be attached | 026 FIXED - calculator visit used to reset custom weights/options |
            027 calculate route points to a missing method
Loan Calculator: 030 grace >= term never repays | 031 term not a multiple of the
            interval is rounded up silently | 032 "periods" counts the disbursement
            row | 033 export titled FINVERO | 034 wrong closing balance on capitalised
            grace (quarterly/semi-annual) | 035 total interest omits capitalised interest


Fixed Assets loan: now calculated by the Loan Calculator engine (grace - interest paid / principal deferred, payment at end of period, monthly, actual days / 360).
Installment interval (monthly / quarterly / semi-annual) is now a field on each asset loan. Quarterly and semi-annual loans expense interest every month (P&L) and pay it with the installment (cash flow); the unpaid part shows on the balance sheet as 'Accrued Interest on Asset Loans' under Other Creditors.
