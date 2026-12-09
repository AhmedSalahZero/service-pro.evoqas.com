# 05 — Financial Annual Plan

The core module: a 12-month plan, its actuals, the resulting P&L, Cash Flow and Balance Sheet, and variance reports.

## Plan types
| Plan | Meaning |
|---|---|
| Master | Full 12-month forecast, always editable |
| Modified Q1 | Jan–Mar are locked to actuals; Apr–Dec editable |
| Modified Q2 | Jan–Jun locked; Jul–Dec editable |
| Modified Q3 | Jan–Sep locked; Oct–Dec editable |
| Adjusted | Computed only (actuals + remaining forecast), never stored |

Rules: at most 3 modified plans per master; each is seeded from the previous stage and **copies all inputs** (revenue, other revenue, manpower, expenses, fixed assets). Actuals are always entered once, against the master plan. One plan per company is the **active** plan (feeds the Company Dashboard).

## Plan basis
- **By Service:** revenue = service items; one collection term per service item.
- **By Customer:** revenue = customer × service item; one collection term per pair; the user declares how many **new customers** are expected (numbered slots, named when actuals arrive).

## Plan pages (tabs)
1. **Customer / Service status** — which inputs are done (dots light up when a projection is saved).
2. **Revenue projection** — monthly grid.
   - *Delivery base:* quantity × unit price per month.
   - *Contract base:* contracts signed per month, value, execution duration, execution rate % per signing month (each set totals 100%); revenue lands in the months of execution inside the 12-month window.
   - VAT %, WHT %, advance %, direct customer expenses, collection terms (cash, quarterly, semi-annual, annual, custom tranches; contract mode: cash or custom with advance at signing).
3. **Other Revenues** — extra income items with their own costs and collection/payment terms.
4. **Manpower** — headcount per title and department, salary and benefits; 12-month cost saved.
5. **Expenses** — five tabs: fixed recurring, variable % (of a service item, a category or total revenue / cash collected), one-time, employee bonus (fixed months of salary, or % of a company or Business Unit metric spread over chosen months), direct to customer.
6. **Fixed Assets** — general assets (cost, depreciation, equity/debt split, loan and payments) and per-employee assets.
7. **Opening Balances** — starting balance sheet: assets (including fixed assets with accumulated depreciation, long-term investments, right-of-use assets, notes receivable), liabilities (including lease liabilities under IFRS 16, notes payable), equity.
8. **Enter Actuals** — monthly quantity and revenue (by customer or service), manpower, expenses; Excel template import.
9. **Financial Results** — P&L, Cash Flow, Balance Sheet, Overdraft (ODA); always 12 months, blending actuals for locked months with forecast for the rest; Excel export; minimum cash policy inputs.
10. **BU P&L** — Income statement per Business Unit (depreciation allocated by your %, summing to 100%; finance cost by revenue share; tax per BU in December).
11. **Variance** — plan vs actual vs variance and %, for P&L, Cash Flow and Balance Sheet, with a note per row; BU variance and cost allocation screens.

## Projection pages for modified plans
Only the remaining months are editable; locked months come from actuals.
