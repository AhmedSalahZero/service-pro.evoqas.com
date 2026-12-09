# ZAVERO Service Pro — Application Documentation

**For:** the founder, new team members, and support staff. It explains what each part of the app does, in business language. It is not a programming manual.
**Date:** 7 December 2026 · **Source:** the project code (the code wins), with the project status report as the guide to intent.

## How the files are organised

| File | What it explains |
|---|---|
| `01_Modules_and_Access.md` | The modules, who can open them, roles, the permission table, subscriptions |
| `02_Platform_and_Administration.md` | Companies, users, limits, sign-in, subscription expiry |
| `03_Company_Settings.md` | The master data every analysis and plan is built on |
| `04_Analysis_Modules.md` | Contract, Sales, Expenses and Profitability analysis |
| `05_Financial_Annual_Plan.md` | The plan: projections, actuals, results, modified plans, variance, Business Unit P&L |
| `06_Other_Modules.md` | Projects and Tasks, Statistica, Loan Calculator, Customer Appraisal, Company Dashboard, personal tasks |
| `07_Accounting_Rules.md` | The locked accounting rules (VAT, WHT, tax, overdraft, minimum cash) |
| `08_Not_Built_Yet.md` | What the module list offers but is not in the app today |
| `09_Glossary.md` | Business terms in plain words |

## Corrections to the project status report

| Status report says | The code shows |
|---|---|
| KPIs: done | No KPI screens or controller are reachable; the module is commented out of the module list |
| Statistica: pending | Built and tested (series, import, compare, forecast) |
| Price Calculator: next | Listed as a module a Super Admin can switch on, but no screens exist |
| Roles: viewer, analyst, manager … fixed access | Access is a per-company permission table (see file 01), with defaults |

## Conventions
- "Company Admin" = a user with role `company_admin`. "Super Admin" = ZAVERO staff who manage all companies.
- Amounts follow the company's currency setting.
- Items marked **(to verify)** come from the project status report and were not re-checked in code for this edition.
