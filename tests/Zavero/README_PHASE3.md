# ZAVERO Service Pro - Phase 3 (Security)

Files: tests/Zavero/Phase3/SecurityTest.php (28 tests), InputSafetyTest.php (10 tests)
Whole suite: 444 passed.      Run: php artisan test tests/Zavero/Phase3

## Findings - all FIXED
ZSP-037  Company isolation missing                  -> EnsureCompanyAccess gate on every company route
ZSP-038  Viewer role not enforced                   -> role rules in the same gate
ZSP-039  Open self-registration                     -> register routes removed
ZSP-040  Deactivated user/company kept working      -> refused at login and on the next click
ZSP-041  Stored script injection in dashboard notes -> notes cleaned on save (App\Support\HtmlSanitizer)
         (run once on existing data:  php artisan zavero:clean-notes)
ZSP-042  SQL injection in Sales/Contracts reports   -> report fields limited to the known column names
ZSP-043  Module switched off was only hidden        -> EnsureModuleEnabled ('module:key') on every module
ZSP-044  Expense upload files on the PUBLIC disk    -> stored on the private disk (older files still read)

## Who may change data (reading is open to every user of the company)
company_admin, manager : everything | analyst : write, no delete, no Company Settings
sales_manager : Contracts and Sales only | viewer / unknown role : nothing
Super Admin : any company, never blocked by modules

## Not covered yet
Buttons shown to read-only roles (UI polish), live clicking of upload/notes/modified-plan flows.

## Permission matrix (replaces the fixed role rules)
- Company Admin and Super Admin: always everything (not editable).
- Manager, Sales Manager, Analyst, Viewer: each has View / Create / Edit / Delete per feature, set by the Company Admin on the **Permissions** screen (sidebar/top menu, next to Users). Saved per company.
- Standard (until changed) = the old rules: Manager all; Analyst view/create/edit (no delete, settings view only); Sales Manager all on Contracts + Sales, view only elsewhere; Viewer view only.
- No View = the screen is closed (403) and hidden from the menu.
- Users management and the Permissions screen are Company Admin only.
- Tests: tests/Zavero/Phase3/PermissionsMatrixTest.php (13).

## Modified plans: closed months on Expenses / Fixed Assets pages
Q1 = Jan-Mar, Q2 = Jan-Jun, Q3 = Jan-Sep are shown greyed out and read-only (result tables greyed, bonus payment months disabled, a banner explains). Master shows all months normally. Test: tests/Zavero/Phase3/LockedMonthsPagesTest.php (2).

## Round 3 additions
- ZSP-045 (FIXED): a Modified plan lost the bonus payment months chosen on the Master (`bonus_payment_config` was not saveable on the plan model). Test: ModifiedPlanBonusConfigTest.
- Refusal messages name the feature in plain words (no internal "_admin" label).
- Settings and Plans pages hide Add / Edit / Delete buttons the role may not use (fv-w-create/edit/delete classes, root classes fv-ro-*).
- A refused action (403) on any screen shows a short red message instead of a raw error page.
- Welcome.vue: removed the Register link (registration is switched off).
- Delete these unused files from the project: resources/js/Pages/Tools/CustomerCreditRating.vue and resources/js/Pages/Tools/CreditRating.vue (old pages pointing at routes that no longer exist).
