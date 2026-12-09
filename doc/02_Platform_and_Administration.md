# 02 — Platform and Administration

## Companies (Super Admin only)
Create, edit, delete (soft delete, recoverable), activate/deactivate, and choose enabled modules.

Company data: name, trade name, logo (image up to 2 MB), legal structure, registration and tax numbers, address, contact details, currency, **fiscal year start month**, **tax type** (corporate income tax or zakat), optional parent company (for groups).

## Subscription
- Enter a **start date** and a **duration in months** (1–120 by default). The **end date is calculated** (start + months, no overflow into a following month).
- Both fields are required together; leaving both empty means no subscription limit.
- **Expiring soon** = within 30 days of the end date (setting `SUBSCRIPTION_WARNING_DAYS`). A warning banner shows remaining days.
- **Expired** = end date has passed. The company is locked out with the message "Subscription expired. Please contact support." (configurable).

## Users
- Created by a Super Admin or a Company Admin (a Company Admin only inside their own company).
- Roles: Company Admin, Manager, Sales Manager, Analyst, Viewer.
- Rules: a maximum of **3 Company Admins per company**. A Company Admin can have a personal **user-creation limit** (`max_users`, set by Super Admin) counted over the company's non-super-admin users.
- Passwords: minimum 8 characters with confirmation. Email must be unique.
- A user can be activated/deactivated; a deactivated user cannot sign in.

## Sign-in and account
- Self-registration is **closed**; users are created by administrators.
- Repeated wrong passwords temporarily block sign-in.
- Password reset by email, email verification, password confirmation, change password, delete own account.
- The profile cannot be used to change your own role, company or super-admin flag.

## Interface
- Dark theme (Navy / Teal / Gold). English and Arabic labels are kept identical in structure.
- Alerts and personal tasks: personal tasks work; the alerts screen is not built (see file 08).
