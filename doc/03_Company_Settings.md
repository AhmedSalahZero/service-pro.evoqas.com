# 03 — Company Settings (Master Data)

The Settings page holds the lists every analysis and plan depends on. Changes here flow into every module, so treat it as the foundation.

| Tab | What you keep | Used by |
|---|---|---|
| Customers | Customer list (manual or Excel import) | Plans by customer, Appraisal, analyses |
| Services | Service categories and service items (each item can belong to a Business Unit) | Revenue projections, Variable % expenses, BU P&L |
| Manpower | Departments (cost centre: cost of service, sales, admin; Business Unit) and job titles | Manpower projection, bonuses, BU P&L |
| Expenses | Expense categories and items | Expenses projection |
| Fixed Assets | Asset types (cost, life, depreciation) | Fixed assets projection |
| Customer Appraisal Factors | 20 scoring criteria, each with options and weights summing to 100% | Customer Appraisal |

Rules worth knowing:
- Deleting an item does not remove history already saved in plans (to verify per record type).
- The appraisal criteria can be switched active/inactive; the score is computed from the active ones.
- Permission feature: `settings`. By default an Analyst can only view.

> **Open security finding F1** (see the test audit): update and delete actions here must check that the record belongs to the company in the address. This is being treated as a priority fix.
