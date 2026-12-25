# TradeSyncERP — System Knowledge Base

This file is the persistent "project brain." It documents what the system is, what it knows, and how it works. Read it fully before any development task.

---

## 1. System Modules

| Module | Namespace | Description |
|---|---|---|
| Authentication | `Auth/` | Laravel Breeze login/register/password reset |
| User & Role Admin | `Admin/` | Manage users and Spatie permission roles |
| Master Data | `Masters/` | Customers, Employees, Suppliers, Currencies, Banks, Accounts, Expense Heads, Inspection Types, Defects, Colors, Sizes, Product Categories |
| Sample Management | `Operations/Samples` | Receive, store, and track physical product samples |
| Inspection Engine | `Operations/Inspections` | Run structured QC inspections with AQL sampling |
| Sample Movement | `Operations/Movements` | Track issuance and return of samples between parties |
| Customer Orders | `Operations/CustomerOrders` | Purchase orders linked to customers |
| Accounting | `Finance/` | Double-entry: chart of accounts, vouchers, invoices, bills, settlements, periods (`docs/FINANCE_RULES.md`) |
| Customer Invoicing | `Finance/CustomerInvoices` | Invoices with line items and multi-currency support |
| Customer Payments | `Finance/CustomerPayments` | Receipt tracking with FX gain/loss calculation |
| HR and Payroll | `Hr/`, `Payroll/` | Attendance, leave, salaries, loans, payroll runs (`docs/PAYROLL_RULES.md`) |
| Ledger Reports | `Reports/` | Cash, Bank, and Customer ledger views |
| Tools | `Tools/` | Standalone AQL calculator |
| Activity Log | (Spatie) | All model mutations tracked automatically |

---

## 2. Folder Structure

```
app/
├── Helpers/NumberToWords.php          — Numeric-to-words for financial docs
├── Http/
│   ├── Controllers/
│   │   ├── Admin/                     — UserController, RoleController
│   │   ├── Auth/                      — Breeze controllers
│   │   ├── Finance/                   — Vouchers, invoices, bills, settlements, ledger accounts, financial years; old records
│   │   ├── Hr/, Payroll/              — Attendance, leave, salaries, rules; payrolls and loans
│   │   ├── Masters/                   — All reference data controllers
│   │   ├── Operations/                — Sample, Inspection, InspectionRun, Movement, CustomerOrder
│   │   ├── Reports/                   — Financial, party and payroll reports
│   │   ├── Tools/AqlCalculatorController
│   │   ├── AttachmentController       — Polymorphic file upload/delete
│   │   ├── ActivityController
│   │   ├── DashboardController
│   │   └── ProfileController
│   └── Requests/
│       ├── Masters/                   — FormRequests for all master CRUD
│       ├── Operations/                — FormRequests for samples, inspections, movements
│       └── Finance/                   — FormRequests for vouchers, invoices, bills, receipts (also `Hr/`, `Payroll/`, `Reports/`)
├── Models/                            — Eloquent models (see §4)
└── Services/
    ├── Accounting/                    — Posting, balances, documents, vouchers, closing
    ├── Conversion/                    — One-time conversion of the old cash book
    ├── Hr/, Payroll/, Reports/
    └── Inspection/AqlCalculationService.php

database/
├── migrations/                        — All schema definitions (see §5)
└── seeders/                           — 15 seeders covering all reference data

resources/
└── views/
    ├── layouts/                       — App shell layout
    ├── components/                    — Reusable Blade components
    ├── auth/                          — Login, register, password flows
    ├── admin/                         — User & role views
    ├── masters/                       — CRUD views per master entity
    ├── operations/                    — Sample, inspection, movement views
    ├── finance/                       — Vouchers, invoices, bills, receipts; old expense and salary pages (also `hr/`, `payroll/`)
    ├── reports/                       — Ledger report views
    ├── exports/                       — DomPDF Blade templates
    ├── tools/                         — AQL calculator view
    └── partials/                      — Shared partials

routes/
├── web.php                            — All protected web routes
└── auth.php                           — Breeze auth routes
```

---

## 3. Key Business Workflows

### 3.1 Sample Lifecycle

1. Sample is received → `samples` record created (code, category, customer, supplier, storage location)
2. Variations recorded → `sample_variations` (color + size + quantity)
3. Gallery photos and documents uploaded → `attachments` (polymorphic, `attachable_type = App\Models\Sample`)
4. Sample status progresses: `Received` → `In Testing` → `Completed` / `Returned`
5. Overdue check: if `alert_days` elapsed since `receive_date` without status change, `isOverdue()` returns true

### 3.2 Inspection Lifecycle

1. **Inspection Type** defines the template: which `InspectionSection` records apply (via `inspection_type_section_defaults`), per product category if needed
2. **Inspection** record created: type, date, inspector(s) assigned, linked customer orders
3. **InspectionRun** created per sample: one run = one sample being inspected in one pass
4. For each run, **InspectionRunSection** records are created (one per section enabled by the type)
5. Each section has a `section_type` that controls the UI rendered and data format stored in the `data` JSON column:
   - `images` — photo gallery uploads
   - `aql` — links to `inspection_run_aql` record
   - `checklist` — array of checkbox items in JSON
   - `workmanship` — defect-by-defect recording
   - `container`, `verification`, `review`, `article_results`, `conclusion_section`, `general_info`, `checkpoint`, `production_stages` — structured JSON data
6. **AQL Section**: `AqlCalculationService` computes code letter, sample size, and AC/RE numbers from lot size and inspection level. Found defects (critical/major/minor) are compared to thresholds to produce a verdict
7. Run verdict recorded (`Pending`/`Pass`/`Fail`/`Conditional`/`Re-Inspection`); the run then becomes read-only until reopened — rules in `docs/QC_RULES.md`
8. **PDF Export**: `InspectionExportController::exportRun()` generates a DomPDF report using `resources/views/exports/inspection-run-pdf.blade.php`

### 3.3 Accounting Flow

A document is entered as a draft, approved (by a second person, a setting) and posted. Posting calls the document's poster, which hands a `JournalDraft` to `PostingService`. Accounts used per document: `docs/POSTING_MAP.md`. All rules: `docs/FINANCE_RULES.md`.

### 3.4 Receipts and Supplier Payments

`SettlementService` creates a `Settlement` (kind `money`, `apply_advance` or `refund`) with allocations to invoices or bills, and its voucher. An invoice is cleared at its own rate; the rest goes to withholding tax, bank charges, deductions, advances and exchange difference. The old `customer_payments` table is read-only.

### 3.5 Payroll Flow

1. Create a `PayrollRun` for a month: `PayrollCalculator` makes a line per employee from salary, attendance, leave, rules, loans and amounts brought forward
2. Adjust with a reason, recalculate while it is a draft
3. Approve and post: Dr Salaries and allowances, Cr Salaries payable, loans, advances
4. Pay by CPV or BPV, in full or in part, by person or department

### 3.6 Sample Movement Tracking

Two systems coexist:
- **Legacy**: `sample_movements` — one record per sample per move, direct FK to a single `assigned_to`
- **New grouped system**: `movements` (header) → `movement_items` (one per sample), with `movement_employees` pivot for the team receiving the samples. The new system is preferred for new work.

---

## 4. All Eloquent Models (main ones)

### Authentication
| Model | Key Traits/Interfaces |
|---|---|
| `User` | HasRoles (Spatie), LogsActivity, Notifiable |

### Accounting
| Model | Table | Notable |
|---|---|---|
| `LedgerAccount` | `ledger_accounts` | Chart of accounts tree; `is_group`, `party_type` marks a control account, `system_key` |
| `JournalEntry` / `JournalLine` | `journal_entries` / `journal_lines` | Immutable; `posting_key` unique; `is_converted` |
| `FiscalYear` / `FiscalPeriod` | `fiscal_years` / `fiscal_periods` | Lock and close |
| `AccountingSetting` | `accounting_settings` | Key/value; read through `AccountingSettings` |
| `Voucher` / `VoucherLine` | `vouchers` / `voucher_lines` | All money in and out; `legacy_ref` links old records |
| `Settlement` / `SettlementAllocation` | `settlements` / `settlement_allocations` | Receipts and supplier payments |
| `CustomerInvoice`, `CreditNote`, `SupplierBill` | same names | `HasWorkflow` + calculated status (`IsSettled`) |
| `Currency`, `Bank`, `Account` | `currencies`, `banks`, `accounts` | An `Account` is a cash or bank account with its own ledger account |
| `Transaction`, `Expense`, `ExpenseHead`, `CustomerPayment` | same names | Old cash book, read-only |

### HR and Payroll
| Model | Table | Notable |
|---|---|---|
| `Department`, `Designation`, `Shift`, `Holiday`, `LeaveType` | same names | Lists (HR Setup) |
| `EmployeeSalary` / `EmployeeSalaryAllowance` | `employee_salaries` / `employee_salary_allowances` | Dated, never edited |
| `AttendanceRecord`, `AttendanceSummary`, `LeaveRequest` | same names | `source` of each attendance row is stored |
| `PayrollRule` | `payroll_rules` | Company, department or employee level |
| `PayrollRun` / `PayrollLine` | `payroll_runs` / `payroll_lines` | Calculated and entered values are both kept |
| `EmployeeLoan` | `employee_loans` | Loans and advances with a schedule |
| `SalaryRun`, `SalaryRunLine`, `SalaryRunLineAllowance` | same names | Old salary sheets, read-only |

### Master Data
| Model | Table | Notable |
|---|---|---|
| `Customer` | `customers` | SoftDeletes; BelongsToMany Supplier |
| `Supplier` | `suppliers` | SoftDeletes; BelongsToMany Customer |
| `Employee` | `employees` | SoftDeletes; gender/marital status enums |
| `EmployeeExperience` | `employee_experiences` | FK to employee |
| `ProductCategory` | `product_categories` | Linked to samples |
| `Brand` | `brands` | FK to customer |

### Sample Domain
| Model | Table | Notable |
|---|---|---|
| `Sample` | `samples` | SoftDeletes; priority_level enum; `isOverdue()` |
| `SampleColor` | `sample_colors` | Lookup |
| `SampleSize` | `sample_sizes` | Lookup |
| `SampleVariation` | `sample_variations` | color + size + quantity per sample |
| `SampleMovement` | `sample_movements` | Legacy movement (prefer new Movement model) |

### Inspection Domain
| Model | Table | Notable |
|---|---|---|
| `InspectionType` | `inspection_types` | `resolvedSectionsForCategory()` — category-aware section resolution |
| `InspectionSection` | `inspection_sections` | Library of section templates; `default_data` JSON |
| `InspectionTypeSectionDefault` | `inspection_type_section_defaults` | Links types to sections, optionally scoped to product category |
| `Inspection` | `inspections` | Header; BelongsToMany employees, customer orders |
| `InspectionRun` | `inspection_runs` | One run per sample; `hasSectionEnabled()`, `getSectionData()` |
| `InspectionRunSection` | `inspection_run_sections` | `data` JSON varies by `section_type`; unique on (run_id, section_id) |
| `InspectionRunAql` | `inspection_run_aql` | AQL thresholds + found counts + verdict (verdict rules only in `AqlCalculationService::verdict()`) |
| `Defect` | `defects` | severity enum: critical/major/minor/functional |

### Customer Commerce
| Model | Table | Notable |
|---|---|---|
| `CustomerOrder` | `customer_orders` | SoftDeletes; BelongsToMany inspections |
| `CustomerOrderItem` | `customer_order_items` | FK to order and product category |
| `CustomerInvoice` | `customer_invoices` | SoftDeletes; FX fields; `isOverdue()` |
| `CustomerInvoiceItem` | `customer_invoice_items` | Line items with supplier/inspection type links |

### Movement (New System)
| Model | Table | Notable |
|---|---|---|
| `Movement` | `movements` | FK to inspection_run; BelongsToMany employees; `isOverdue()` |
| `MovementItem` | `movement_items` | FK to movement, sample, and variation; `effectiveStatus()` inherits from parent |

### Polymorphic
| Model | Table | Notable |
|---|---|---|
| `Attachment` | `attachments` | MorphTo `attachable`; `attachment_type` enum; `getUrlAttribute()` |

---

## 5. Database Schema Summary

### Enum Values Reference

| Field | Valid Values |
|---|---|
| `accounts.account_type` | `Cash`, `Bank` |
| `samples.priority_level` | `Low`, `Medium`, `High`, `Urgent` |
| `samples.status` | `Received`, `In Testing`, `Completed`, `Returned` |
| `customer_orders.status` | `Draft`, `Confirmed`, `Processing`, `Dispatched`, `Cancelled` |
| `customer_invoices.status` | `Draft`, `Sent`, `Partial`, `Paid`, `Overdue`, `Cancelled` |
| `salary_runs.status` | `Draft`, `Paid` |
| `movements.status` / `sample_movements.status` | `Issued`, `Returned`, `Overdue` |
| `inspections.overall_status` | `Pass`, `Fail`, `Pending`, `N/A`, `Conditional`, `Re-Inspection` (derived from runs) |
| `inspection_runs.verdict` | `Pending`, `Pass`, `Fail`, `Conditional`, `Re-Inspection` |
| `inspection_run_sections.status` | `pending`, `complete`, `na` |
| `inspection_sections.section_type` | `images`, `workmanship`, `aql`, `checklist`, `container`, `verification`, `review`, `article_results`, `conclusion_section`, `general_info`, `checkpoint`, `production_stages` |
| `employees.gender` | `Male`, `Female`, `Other` |
| `employees.marital_status` | `Single`, `Married`, `Divorced`, `Widowed` |
| `transactions.transaction_type` | `Expense`, `Salary`, `VendorPayment`, `CustomerReceipt`, `JournalEntry` |
| `defects.severity` | `critical`, `major`, `minor`, `functional` |
| `attachments.attachment_type` | `main_image`, `gallery`, `document`, `receipt`, `invoice`, `other` |

### Key Foreign Key Relationships

- `brands.customer_id` → `customers.id` (cascade delete)
- `accounts.bank_id` → `banks.id`
- `samples.category_id` → `product_categories.id`
- `samples.customer_id` / `supplier_id` → respective tables
- `sample_variations.sample_id` → `samples.id` (cascade delete)
- `inspection_type_section_defaults.(inspection_type_id, inspection_section_id)` → respective tables (cascade delete)
- `inspection_run_sections.(inspection_run_id, inspection_section_id)` → unique constraint
- `inspection_run_aql.inspection_run_id` → `inspection_runs.id`
- `transactions.(debit_account_id, credit_account_id)` → `accounts.id`
- `expenses.transaction_id` → `transactions.id`
- `vouchers.journal_entry_id` / `reversal_entry_id` → `journal_entries.id` (the same on every document)
- `accounts.ledger_account_id` → `ledger_accounts.id`

### Pivot Tables

| Table | Links |
|---|---|
| `customer_supplier` | customers ↔ suppliers |
| `employee_inspection` | inspections ↔ employees |
| `inspection_customer_orders` | inspections ↔ customer_orders |
| `movement_employees` | movements ↔ employees |

---

## 6. AQL Calculation Service

File: `app/Services/Inspection/AqlCalculationService.php`

Implements ISO 2859-1 (ANSI/ASQ Z1.4) standard:

- **Input**: lot size, inspection level (I, II, III, S1–S4), AQL thresholds for critical/major/minor
- **Processing**: lot size → code letter → sample size → AC/RE numbers per AQL level
- **Output**: `code_letter`, `sample_size` (units to inspect), per-severity `ac`/`re`/`sample_size`/`code_letter`, `full_inspection`; `verdict()` gives Pass/Fail/Pending
- Supported AQL levels: `0.065, 0.10, 0.15, 0.25, 0.40, 0.65, 1.0, 1.5, 2.5, 4.0, 6.5` (all verified cell by cell, see `docs/AQL_SOURCES.md`)
- `tableForJs()` exports resolved plans for the run AQL section and the AQL calculator tool (read via `public/assets/js/aql-plan.js`)
- Rules: `docs/QC_RULES.md` §1–2. Read-only re-check of stored verdicts: `php artisan qc:aql-reevaluate`

---

## 7. Permissions & Roles

- Managed by Spatie Laravel Permission v6
- `User` model uses `HasRoles` trait
- Roles and permissions seeded by `RolesAndPermissionsSeeder`
- Enforcement via Spatie middleware declared in each controller's constructor (not in `web.php` route groups)
- Admin-only by default: `activities.view` (audit log), `inspections.reopen` (reopen a finished run), `fiscal-periods.reopen` (reopen a month or year)
- `salary-figures.view` / `salary-figures.edit` protect everything that shows what a person earns
- No self-registration: users are created by an Admin. Inactive users (`status = false`) cannot log in and are signed out
- Initial admin user created by `AdminUserSeeder`

---

## 8. File Storage & Attachments

- All files stored on the `public` disk: `storage/app/public/`
- `php artisan storage:link` required for public access via `storage/` URL
- `Attachment` model is polymorphic. Generic uploads (`AttachmentController`) reach: customers, suppliers, employees, transactions, samples, customer-invoices, customer-orders, movements, purchase-orders — each needs that type's `.edit` permission (transactions: `accounts.edit`, movements: `sample-movements.edit`). Run-section photos (`InspectionRunSection`) go only through `InspectionRunController`
- Allowed file types (both upload paths): jpg, jpeg, png, gif, webp, pdf, doc, docx, xls, xlsx — never HTML/SVG
- `Attachment::getUrlAttribute()` returns the public URL via `Storage::url($file_path)`
- DomPDF exports use embedded images — absolute storage paths required in PDF templates

---

## 9. PDF Export System

- Controller: `Operations\InspectionExportController`
  - `exportRun()` — single inspection run PDF
  - `bulkExport()` — multiple runs merged into one PDF
- Template: `resources/views/exports/inspection-run-pdf.blade.php`
- Finance export: `Finance\ExpenseController::exportPdf()` with its own Blade template
- DomPDF config: `config/dompdf.php` (or inline options in controller)
- Known constraint: image paths in PDF templates must use absolute filesystem paths (not public URLs)

---

## 10. Activity Logging

Models with `LogsActivity` trait: `User`, `Customer`, `Supplier`, `Employee`, `Sample`, `SampleMovement`, `Inspection`, `InspectionType`, `Movement`, `CustomerOrder`, `CustomerInvoice`, `Transaction`

- Logs are stored in `activity_log` table (Spatie)
- Accessible via `GET /activities` → `ActivityController::index()`
- By default logs `updated` and `created` events on the `fillable` attributes

---

## 11. Seeded Reference Data

| Seeder | What It Creates |
|---|---|
| `AdminUserSeeder` | One admin user |
| `RolesAndPermissionsSeeder` | All roles and permissions |
| `CurrenciesSeeder` | PKR (default), USD, and other currencies |
| `AccountsSeeder` | Default cash and bank accounts |
| `ExpenseHeadsSeeder` | Hierarchical expense categories |
| `SampleColorsSeeder` | Common color names |
| `SampleSizesSeeder` | Common size names |
| `AllowanceTypeSeeder` | HRA, DA, and other allowance types |
| `InspectionTypeSeeder` | Default inspection types (e.g., Pre-Production, Final) |
| `InspectionSectionSeeder` | Full section library with `default_data` JSON |
| `InspectionTypeSectionDefaultSeeder` | Wires types to their default sections |
| `DefectsSeeder` | Defect catalog with categories |
| `TestDataSeeder` | Realistic test data (customers, employees, samples, etc.) |

---

## 12. Frontend Stack

- **Blade** templating with component system (`resources/views/components/`)
- **Bootstrap 5** admin theme for the app UI (Tailwind only in the Breeze auth views)
- **Alpine.js** for reactive UI (modals, dropdowns, dynamic form rows)
- **Vite** as the build tool; assets compiled to `public/build/`
- **Axios** for AJAX calls (section saves, AQL calculations, file uploads)
- No Vue, React, or Inertia — this is a classic server-rendered Blade app with sprinkled Alpine interactivity
