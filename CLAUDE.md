# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> **Deep references**: [`claude-memory.md`](claude-memory.md) has the full model inventory, DB schema, enum values, and all business workflows. [`claude-rules.md`](claude-rules.md) has exhaustive engineering rules. Read both before any non-trivial task.

---

## Commands

```bash
# Full setup from scratch
composer run setup          # install deps, key:generate, migrate, npm install & build

# Dev server (runs all four concurrently: Laravel, queue, pail log viewer, Vite HMR)
composer run dev

# Individual processes
php artisan serve
npm run dev                 # Vite HMR only

# Assets
npm run build               # production build → public/build/

# Testing
composer run test           # config:clear then php artisan test (MySQL database `trade_test` only — tests/TestCase.php refuses any other DB)
php artisan test --filter=ExampleTest   # single test
php artisan test tests/Feature/Finance/ # single folder

# Code style
./vendor/bin/pint           # Laravel Pint (PSR-12)

# Database
php artisan migrate
php artisan migrate:fresh --seed   # full reset with all seeders
php artisan db:seed --class=TestDataSeeder   # realistic test data only

# Storage link (required after fresh install)
php artisan storage:link
```

---

## Architecture

### Controller Namespaces (strict)

| Namespace | Manages |
|---|---|
| `Masters\` | Reference/lookup data — Customers, Suppliers, Employees, Banks, Accounts, Currencies, Colors, Sizes, Product Categories, Defects, Inspection Types |
| `Operations\` | Core business objects — Samples, Inspections, InspectionRuns, InspectionSections, Movements, CustomerOrders |
| `Finance\\` | Accounting documents — ledger accounts, vouchers, invoices, credit notes, receipts and supplier payments (settlements), supplier bills, purchase orders, financial years, settings; old records (read-only) |
| `Hr\\` | Departments, designations, shifts, holidays, leave types and requests, attendance, dated salaries, payroll rules |
| `Payroll\\` | Payrolls, salary payments, employee loans and advances |
| `Reports\\` | Financial, party and payroll reports (screen, PDF, CSV from one `Report` object) |
| `Admin\` | Users and roles |
| `Tools\` | Standalone utilities (AQL calculator) |
| *(root)* | Singletons only: Dashboard, Profile, Activity, Attachment |

### Request Lifecycle

1. Route hits `auth` + `verified` + `EnsureUserIsActive` middleware → Spatie permission middleware declared in each **controller constructor** (`$this->middleware('permission:…')`), not on route groups
2. `store()`/`update()` actions always use a **`FormRequest`** in `app/Http/Requests/{Namespace}/`
3. Business logic beyond simple CRUD lives in `app/Services/` (plain PHP classes)
4. Blade views in `resources/views/{namespace}/{entity}/`; PDF exports in `resources/views/exports/`
5. File uploads → `AttachmentController` → `public` disk → `attachments` table (polymorphic)

### Accounting model (double-entry; see `docs/FINANCE_RULES.md`)

Books are in PKR. `App\Services\Accounting\PostingService` is the **only** code that creates journals (`journal_entries` / `journal_lines`); `BalanceService` calculates every balance from them. Documents (invoice, credit note, supplier bill, voucher, payroll) move `Draft → Approved → Posted → Reversed` only through `DocumentWorkflow`, which calls the document's poster (`*Poster`). Posted documents and journals are immutable: correct them with a dated reversal and a reason.

Money comes in and goes out only through a `Voucher` (CPV, BPV, CRV, BRV, JV, Contra). Receipts, supplier payments, loans and salary payments create theirs with `VoucherService::generate()`; the service behind it implements `VoucherSource`. Which accounts are used is a setting (`AccountingSettings::account('receivables')`), never a hard-coded code. Amounts are strings handled with `Money` (bcmath).

`accounts` are the cash/bank accounts; each has its own `ledger_account_id`. `transactions`, `expenses`, `customer_payments` and `salary_runs` are the **old cash book**: read-only, converted by `php artisan finance:convert` (`docs/GO-LIVE.md`).

### Inspection Hierarchy

```
InspectionType  →  defines template sections (via inspection_type_section_defaults)
  └── Inspection        (job/assignment; BelongsToMany employees + customer_orders)
        └── InspectionRun     (one sample, one pass)
              └── InspectionRunSection   (one per section; data JSON keyed by section_type)
                    └── Attachment        (photos per section)
```

`section_type` has **19 fixed values** (DB enum, `inspection_sections.section_type`): `images`, `workmanship`, `aql`, `checklist`, `container`, `verification`, `review`, `task_list`, `quantity_sampling`, `cartons`, `cover_photo`, `files_review`, `defects`, `finish`, `article_results`, `conclusion`, `general_info`, `checkpoint`, `production_stages`. Every `switch`/`match` on `section_type` in Blade and controllers must handle all of them. Adding a new one requires a migration and updating all dispatch sites.

AQL calculations flow exclusively through `app/Services/Inspection/AqlCalculationService.php` (ISO 2859-1). Never replicate the lookup tables — browser previews read `tableForJs()` via `public/assets/js/aql-plan.js`. Table sources: `docs/AQL_SOURCES.md`. Verdict, roll-up, run lock/reopen and section skip rules: **`docs/QC_RULES.md`** (the one place they are written down).

### Payroll (see `docs/PAYROLL_RULES.md`)

`PayrollService` calculates a draft `PayrollRun` from dated salaries, attendance, leave, rules (company → department → employee, `PayrollRules`), loans and carried-forward amounts. Posting it credits Salaries payable; a separate voucher pays it. An employee's loan balance comes from the journals, never from a typed number. Everything that shows what a person earns needs `salary-figures.view`.

### Movement System

Two coexisting systems: `sample_movements` (legacy, direct FK) and `movements`/`movement_items` (new, grouped with `movement_employees` pivot). Prefer the new system for any new work.

---

## Non-Negotiable Rules

**Models**
- Always declare `$fillable` — never `$guarded = []`
- Cast JSON columns to `array`, decimals to `decimal:N`, booleans to `boolean`
- Financial decimal columns: `decimal(15,2)` minimum; exchange rates: `decimal(15,6)`

**Controllers**
- No inline `$request->validate()` — always use a FormRequest class
- Index actions must paginate (`->paginate()`), never `->get()` on unbounded tables
- No `dd()` or `dump()` in committed code
- No financial amount calculation in Blade views
- No journal, voucher status or balance changed outside the accounting services; no floats for money

**Migrations**
- Always implement `down()`; never modify existing migrations — create a new one
- Pivot tables: no `id()`, no `timestamps()`, define composite PK explicitly

**Frontend**
- The app UI is the **Bootstrap 5** theme (`btn-*`, `badge`, `d-none`; `Paginator::useBootstrapFive()`); Tailwind appears only in the Breeze auth views (confirm/forgot/reset password, verify email). Use the theme's classes; the only custom stylesheet is the brand layer `public/assets/css/brand.css` (tokens + components, see `docs/DESIGN.md`) — no other new CSS files
- Alpine.js for reactive UI — no Vue/React
- AJAX via Axios (globally configured) — not `fetch()`. Known drift: the run edit page and its section partials (`operations/inspections/runs/`) still use `fetch()`; the run form's Save run / Finish must use `fetch()` with `redirect: 'manual'` (Axios can't stop at the redirect)
- JS longer than ~10 lines in Blade → `@push('scripts')` or dedicated JS file
- Every `<select>` is made searchable automatically by Tom Select (`public/assets/js/searchable-select.js`, loaded in the layout) — don't include tom-select per page; opt out with `data-native`

**Seeders / data safety**
- Seeders never delete, truncate or overwrite existing data (use `firstOrCreate`, not `updateOrCreate`/`truncate`/`forceDelete`); remove data through a migration
- Demo/test seeders must only run when `APP_ENV` is `local` or `testing`

**Routes**
- Protected routes in `routes/web.php` inside `auth` middleware group
- Use `Route::resource()` for CRUD; AJAX endpoints use `POST` + return JSON
- No `routes/api.php` routes for Blade-driven features

**PDF exports**
- Use absolute filesystem paths (`storage_path()`) in DomPDF Blade templates, not `Storage::url()`

**AJAX JSON responses**
```json
{ "success": true,  "message": "...", "data": {} }
{ "success": false, "message": "...", "errors": {} }
```

---

## Naming Conventions

| Thing | Convention | Example |
|---|---|---|
| Controllers | `{Entity}Controller` | `CustomerInvoiceController` |
| FormRequests | `Store{Entity}Request`, `Update{Entity}Request` | `StoreExpenseRequest` |
| Services | `{Domain}{Concept}Service` | `AqlCalculationService` |
| Route prefixes | kebab-case | `customer-orders`, `expense-heads` |
| Route names | dot-notation matching prefix | `customer-orders.index` |
| Blade views | mirror controller namespace | `finance/salary/show.blade.php` |
| Blade partials | underscore prefix | `_form.blade.php` |
| Export templates | `exports/{entity}-{format}.blade.php` | `exports/inspection-run-pdf.blade.php` |
| Blade variables | camelCase singular / plural | `$salaryRun`, `$salaryRuns` |

---

## Key Debugging Pointers

- **Who changed what**: query `activity_log` table (Spatie) or `GET /activities`
- **Wrong balance**: open the account in the General Ledger report and follow the line to its document; Financial Years → month checklist shows whether control accounts agree with party ledgers
- **AQL issues**: all logic is in `AqlCalculationService` — check the ISO lookup tables there
- **Missing files in browser**: run `php artisan storage:link`
- **PDF image not rendering**: template is using `Storage::url()` instead of `storage_path()`
