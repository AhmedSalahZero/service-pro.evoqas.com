# 01 — Modules and Access

## Modules a company can be given

A Super Admin switches modules on or off per company. A module that is off is **closed**, not just hidden: its web addresses refuse access.

| Module | Key | State in the app |
|---|---|---|
| Contract Analysis | `contract_analysis` | Working |
| Sales Analysis | `sales_analysis` | Working |
| Expenses Analysis | `expenses_analysis` | Working |
| Profitability Analysis | `profitability` | Working |
| Financial Annual Plans | `financial_studies` | Working |
| Projects & Tasks | `projects_tasks` | Working |
| Statistica | `statistica` | Working |
| Loan Calculator | `loan_calculator` | Working |
| Customer Rating (shown in menus as **Customer Appraisal**) | `customer_rating` | Working |
| Business Plan & Valuation | `busniess_plan` (spelling as in code) | Offered in the list, **no screens** |
| Price Calculator | `price_calculator` | Offered in the list, **no screens** |
| KPI Dashboard, Financial Statements | — | Postponed, removed from the list |

## Roles

| Role | Who | Default access |
|---|---|---|
| Super Admin | ZAVERO staff | Everything, all companies |
| Company Admin (max 3 per company) | Client's owner / finance head | Everything in their company, plus users and the permission table |
| Manager | Senior user | Everything except user management and the permission table |
| Sales Manager | Commercial lead | Full on Contracts and Sales; view only elsewhere |
| Analyst | Working user | View, create, edit; no delete; Company Settings view only |
| Viewer | Read-only | View only |

## The permission table

Each company has a table: **role × feature × (view, create, edit, delete)**. Features: Contract Analysis, Sales Analysis, Expenses Analysis, Profitability, Financial Annual Plans, Projects & Tasks, Statistica, Customer Appraisal, Loan Calculator, Company Settings.

- Until a company changes the table, the defaults above apply.
- Only the Company Admin (or Super Admin) can change it; there is a reset-to-default button per role.
- Create, edit and delete are switched off automatically if View is off.
- What counts as what: a normal save is **edit**; adding something new (store, upload, import, create modified plan, save a new appraisal) is **create**; removing is **delete**. Report and calculation requests that only read data count as **view**.
- A screen that is not mapped to a feature is **Company Admin only** (the safe default).

## Three gates on every company screen

1. **Company wall** — you can only open your own company's data (Super Admin excepted).
2. **Module switch** — the module must be on for the company.
3. **Subscription** — the company's subscription must not be expired.

Deactivated users and deactivated companies are refused even in the middle of a session.
