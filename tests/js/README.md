# Screen tests (JavaScript)

Run them all:  `npm test`

First time only, install the test tools:  `npm install`

What is covered

| File | What it protects |
|------|------------------|
| `vuePages.test.js` | Every Vue file compiles, every import points at a real file, every page a controller shows exists, every screen has the standard layout, every `route('...')` a screen uses exists |
| `i18n.test.js` | English and Arabic files have the same labels, none empty |
| `subscriptionStore.test.js` | The subscription warning store |
| `allocationsStore.test.js` | The Business Unit allocation store (right addresses, errors, reload after save) |
| `planNav.test.js` | The plan navigation bar: addresses, highlighted tab, saved dots, Fixed Assets menu |
| `customerAppraisalPage.test.js` | The Customer Appraisal screen by really clicking: live score, thresholds, rating bands (same as server), save data, history |
| `layoutPermissions.test.js` | The real menu bar: modules and Settings / Permissions links hide by role, 403 and flash toasts |
| `permissionsPage.test.js` | Roles & Permissions screen: tabs per role, View clears the rest, row/column shortcuts, Save payload, Reset asks first |
| `dashboardPage.test.js` | Company Dashboard: month/year picker request, tabs, K/M/B figures, growth badges, variance table, plan links |
| `expenseDashboardPage.test.js` | Expenses dashboard: loads with default dates, Apply, KPI/category/top-item figures, Chart/Table, notes save/edit/delete |
| `profitabilityDashboardPage.test.js` | Profitability dashboard: Apply request, KPI colours, waterfall brackets, trend switch, manual inputs Save / Save All, errors, notes |
| `contractsSalesDashboardPage.test.js` | Contracts and Sales dashboards (same checks on both): date change, KPIs, breakdown + Excel export, takeaway drill-down, client nature pop-up, notes |
| `profitabilityMappingPage.test.js` | P&L Mapping screen: pill per line, All → X, Save payload, success message only on success, D&A label |
| `fieldMappingPages.test.js` | Contracts and Sales Field Mapping: toggle, Select / Deselect All, Key badges, Save payload and address, busy text |
| `uploadPages.test.js` | Contracts, Sales and Expenses Upload: choose / drop file, Excel-only rule, Upload payload, busy text, delete question, row removal, failed delete |
| `editDataPages.test.js` | Contracts, Sales and Expenses Edit Data grids: change tracking, undo, Escape, Save only changed fields, server row, errors, filter and paging |
| `reportsPages.test.js` | Contracts and Sales Reports: controls per type, Ranking fields, Run payload, every result type, pop-ups, Export |
| `expenseReportsBreakevenPages.test.js` | Expenses Reports (6 types, trend growth, outliers, export) and Breakeven (status bands, N/A, Fixed / Variable filter) |
| `planIndexPage.test.js` | Financial Plans list: setup checklist, years, links by basis, active toggle, delete word, Modified plans (names, locked months, max 3), allocation pop-ups, role hiding |
| `planStatusPages.test.js` | Customer and Service Item planning status: progress, Start / Edit labels, expand / collapse, new-customer slots, empty and complete states |
| `planCreatePage.test.js` | New / Edit Plan form: defaults, end month, basis cards, by-service and by-customer pickers, customer search, incomplete rows dropped, edit loads saved values, delete-data warning, PUT / POST |
| `fixedAssetsPerEmployeePage.test.js` | Per-employee assets: rows, department → titles, cost × headcount, Save / Calculate / Save & Next, results, locked months |
| `fixedAssetsGeneralPage.test.js` | General assets: equity + debt = 100, loan box, payment pop-up (installment / customize), Save / Calculate / Next, four result lines, locked months |
| `manpowerProjectionPage.test.js` | Manpower: tabs, gross pay, 12-month headcount grid and copy-right, totals, Save / Calculate, results total and by department |
| `expensesProjectionPage.test.js` | Expenses: five tabs, year-1 and amortisation figures, pick lists, bonus setup, payment-terms and allocation pop-ups, Save / Calculate, results, locked months |
| `otherRevenuesPage.test.js` | Other Revenues: summary by business unit, items picked as the base, % × base = amount, Fill All / copy-right, collection terms and tranches, costs and payment pop-up, totals, Save |
| `customerProjectionPage.test.js` | Customer Projection: header and new-customer slots, retainer fill and renewal, locked months, Upon Completion, collection terms, direct costs (% and fixed), payment pop-up, Save and results |
| `serviceItemProjectionPage.test.js` | Service Item Projection: Delivery (qty × price) and Contract (count × value, execution rates) modes, VAT / WHT, collection terms, locked months, Save & Back / Next / Finish |
| `enterActualsPage.test.js` | Enter Actuals: tabs, Monthly / Annual, revenue by service and by customer, P&L chain, cash and balance-sheet totals, Balanced check, Save payload, template download and import |
| `financialResultsPage.test.js` | Financial Results: KPI cards, P&L / Cash Flow / Balance Sheet / ODA tabs, conditional lines, cash policy engine, Save & Recalculate |
| `varianceReportPage.test.js` | Variance Report: summary cards, Monthly / Accumulated / Annual layouts, P&L / Cash / Balance Sheet rows, notes modal and Save, failure handling |
| `businessUnitPages.test.js` | Business Unit P&L (tabs, groups, allocation total must be 100 %, Save Allocation) and BU Variance (plan / actual / variance, cards) |
| `openingBalancesPage.test.js` | Opening Balances: every section, add / remove rows, totals and balance check, schedule window, Save and Save & Next |
| `usersPages.test.js` | Users list (search, 3 filters, role badges, toggle active, delete question), Add User (company lock, role help, user-limit bar, errors) and Edit User |
| `loanEnginePage.test.js` | Loan Calculator: five modes, periods, step-group preview, corridor changes, Calculate payload per mode, results table, errors, Export to Excel |
| `statisticaIndexComparePages.test.js` | Statistica list (category tabs, cards, change badge, sparkline, who may edit, New / Edit / Delete series) and Compare (pick series, dual-axis warning, ranges, stats, tooltip) |
| `statisticaShowPage.test.js` | One Statistica series: KPI cards, forecast toggle and legend, quick and custom ranges, tooltip, entries table, bulk delete, add / edit / delete entry, import CSV / Excel |
| `projectsIndexPage.test.js` | Projects list: cards, progress, cost, New / Edit / Delete project, Team Cost Rates |
| `projectsShowPage.test.js` | One project: KPIs, progress, task list and Kanban, overdue, add / edit task, log time, delete task and log, external expenses |
| `companySettingsPage.test.js` | Company Settings: six tabs, Customers (add, edit, import), Services, Manpower (business unit picker), Expenses, Fixed Assets, Appraisal weights (100 % check, Distribute Evenly, Save), role hiding |
| `noteEditorToolbar.test.js` | The note-writing toolbar on the Contracts, Sales, Expenses and Profitability dashboards: every formatting button, lit-up state, Tab key, table Insert / +Row / +Col / Delete |
| `companyFormComponent.test.js` | The real Company form: every box, tax choice, module tick-boxes + Select All, subscription end date (31st of the month, Cairo time zone), errors, Save / Cancel |
| `loginPage.test.js` | Sign In: typing, eye button, Remember me, what is sent, password cleared after, Forgot link, status / error messages, busy state, module showcase |
| `expenseEditDataColumns.test.js` | Expenses Edit Data: all five columns (date, category, sub-category, name, amount): change, Escape, Enter, Save one field, several fields |
| `layoutControls.test.js` | Top-bar controls: Light / Dark switch, English / Arabic (right-to-left), sidebar collapse, phone menu, My Tasks counter |
| `openingBalancesTyping.test.js` | Opening Balances: a name and amount typed into every list and single box and saved; hover on ✕; balance check |
| `expensesProjectionRows.test.js` | Expenses Projection: a new row on the Fixed, Variable %, One-Time and Per Employee tabs with every box filled and saved |

`_helpers.js` and `_pageHelpers.js` are shared support code, not tests.

Known findings pinned in the tests
- ZSP-006: `AlertController` shows the page `Alerts/Index`, which was never built (nothing links to it).
  Listed in `KNOWN_MISSING` inside `vuePages.test.js`; delete the line when the page exists.

Stage 4 covers Settings, Users, Permissions (permissionsPage / layoutPermissions), Projects, Statistica, Loan Calculator and role hiding.
Every page listed in the test plan now has its own test file.
