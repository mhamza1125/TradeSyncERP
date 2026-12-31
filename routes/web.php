<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\CompanySettingController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\AccountingSettingController;
use App\Http\Controllers\Finance\AllowanceTypeController;
use App\Http\Controllers\Finance\CreditNoteController;
use App\Http\Controllers\Finance\CustomerInvoiceController;
use App\Http\Controllers\Finance\CustomerPaymentController;
use App\Http\Controllers\Finance\DocumentActionController;
use App\Http\Controllers\Finance\DocumentPreviewController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\FiscalYearController;
use App\Http\Controllers\Finance\JournalEntryController;
use App\Http\Controllers\Finance\LedgerAccountController;
use App\Http\Controllers\Finance\PurchaseOrderController;
use App\Http\Controllers\Finance\SalaryRunController;
use App\Http\Controllers\Finance\SettlementController;
use App\Http\Controllers\Finance\SupplierBillController;
use App\Http\Controllers\Finance\VoucherController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\AttendanceImportController;
use App\Http\Controllers\Hr\EmployeeDeductionController;
use App\Http\Controllers\Hr\EmployeeSalaryController;
use App\Http\Controllers\Hr\HrListController;
use App\Http\Controllers\Hr\LeaveRequestController;
use App\Http\Controllers\Hr\PayrollRuleController;
use App\Http\Controllers\Masters\AccountController;
use App\Http\Controllers\Masters\BankController;
use App\Http\Controllers\Masters\ColorController;
use App\Http\Controllers\Masters\CurrencyController;
use App\Http\Controllers\Masters\CustomerController;
use App\Http\Controllers\Masters\DefectController;
use App\Http\Controllers\Masters\EmployeeController;
use App\Http\Controllers\Masters\InspectionTypeController;
use App\Http\Controllers\Masters\ProductCategoryController;
use App\Http\Controllers\Masters\SizeController;
use App\Http\Controllers\Masters\SupplierController;
use App\Http\Controllers\Operations\CustomerOrderController;
use App\Http\Controllers\Operations\InspectionController;
use App\Http\Controllers\Operations\InspectionExportController;
use App\Http\Controllers\Operations\InspectionRunController;
use App\Http\Controllers\Operations\InspectionSectionController;
use App\Http\Controllers\Operations\MovementController;
use App\Http\Controllers\Operations\SampleController;
use App\Http\Controllers\Operations\SampleMovementController;
use App\Http\Controllers\Payroll\EmployeeLoanController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Reports\FinancialReportController;
use App\Http\Controllers\Reports\PayrollReportController;
use App\Http\Controllers\Reports\ReportIndexController;
use App\Http\Controllers\Tools\AqlCalculatorController;
use App\Http\Controllers\Tools\QcTestController;
use App\Services\Accounting\DocumentWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::middleware(['auth', 'verified'])->group(function () {

    // Dashboard
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Recent Activities
    Route::get('/activities', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // ─── Master Data ────────────────────────────────────────────────────────────
    Route::prefix('masters')->name('masters.')->group(function () {
        // PDF exports (must be before resource routes to avoid route-model binding conflicts)
        Route::get('customers/export-pdf', [CustomerController::class, 'exportPdf'])->name('customers.export-pdf');
        Route::get('customers/{customer}/export-pdf', [CustomerController::class, 'exportSinglePdf'])->name('customers.export-single-pdf');
        Route::get('suppliers/export-pdf', [SupplierController::class, 'exportPdf'])->name('suppliers.export-pdf');
        Route::get('suppliers/{supplier}/export-pdf', [SupplierController::class, 'exportSinglePdf'])->name('suppliers.export-single-pdf');
        Route::get('employees/export-pdf', [EmployeeController::class, 'exportPdf'])->name('employees.export-pdf');
        Route::get('employees/{employee}/export-pdf', [EmployeeController::class, 'exportSinglePdf'])->name('employees.export-single-pdf');
        Route::get('defects/export-pdf', [DefectController::class, 'exportPdf'])->name('defects.export-pdf');
        Route::get('categories/export-pdf', [ProductCategoryController::class, 'exportPdf'])->name('categories.export-pdf');
        Route::get('currencies/export-pdf', [CurrencyController::class, 'exportPdf'])->name('currencies.export-pdf');
        Route::get('accounts/export-pdf', [AccountController::class, 'exportPdf'])->name('accounts.export-pdf');
        Route::get('banks/export-pdf', [BankController::class, 'exportPdf'])->name('banks.export-pdf');
        Route::get('colors/export-pdf', [ColorController::class, 'exportPdf'])->name('colors.export-pdf');
        Route::get('sizes/export-pdf', [SizeController::class, 'exportPdf'])->name('sizes.export-pdf');

        Route::resource('customers', CustomerController::class);
        Route::resource('categories', ProductCategoryController::class);
        Route::resource('employees', EmployeeController::class);
        Route::resource('suppliers', SupplierController::class);
        Route::resource('inspection-types', InspectionTypeController::class)->parameters(['inspection-types' => 'inspectionType']);
        Route::get('inspection-types/{inspectionType}/sections', [InspectionTypeController::class, 'sections'])->name('inspection-types.sections');
        Route::post('inspection-types/{inspectionType}/sections', [InspectionTypeController::class, 'syncSections'])->name('inspection-types.sections.sync');
        Route::resource('accounts', AccountController::class);
        // Expense heads are expense accounts in the chart of accounts now; old links go there.
        Route::get('expense-heads/{any?}', fn () => redirect()->route('ledger-accounts.index'))->where('any', '.*')->name('expense-heads.index');
        Route::resource('currencies', CurrencyController::class);
        Route::resource('banks', BankController::class);
        Route::resource('colors', ColorController::class)->except('show');
        Route::resource('sizes', SizeController::class)->except('show');
        Route::resource('defects', DefectController::class);
    });

    // ─── Sample Operations ───────────────────────────────────────────────────────
    Route::get('customer-orders/export-pdf', [CustomerOrderController::class, 'exportListPdf'])->name('customer-orders.export-list-pdf');
    Route::get('customer-orders/{customerOrder}/export-pdf', [CustomerOrderController::class, 'exportPdf'])->name('customer-orders.export-pdf');
    Route::resource('customer-orders', CustomerOrderController::class)->parameters(['customer-orders' => 'customerOrder']);

    Route::get('samples/export-pdf', [SampleController::class, 'exportListPdf'])->name('samples.export-list-pdf');
    Route::get('samples/{sample}/export-pdf', [SampleController::class, 'exportPdf'])->name('samples.export-pdf');
    Route::resource('samples', SampleController::class);

    // Grouped movement system (new)
    Route::get('movements/export-pdf', [MovementController::class, 'exportListPdf'])->name('movements.export-list-pdf');
    Route::get('movements/{movement}/export-pdf', [MovementController::class, 'exportSinglePdf'])->name('movements.export-pdf');
    Route::get('movements', [MovementController::class, 'index'])->name('movements.index');
    Route::get('movements/create', [MovementController::class, 'create'])->name('movements.create');
    Route::post('movements', [MovementController::class, 'store'])->name('movements.store');
    Route::get('movements/{movement}', [MovementController::class, 'show'])->name('movements.show');
    Route::get('movements/{movement}/edit', [MovementController::class, 'edit'])->name('movements.edit');
    Route::put('movements/{movement}', [MovementController::class, 'update'])->name('movements.update');
    Route::delete('movements/{movement}', [MovementController::class, 'destroy'])->name('movements.destroy');

    // Legacy nested individual movements (index / create / store only)
    Route::resource('samples.movements', SampleMovementController::class)->only(['index', 'create', 'store']);

    // Inspection Sections library management
    Route::resource('inspection-sections', InspectionSectionController::class)
        ->parameters(['inspection-sections' => 'inspectionSection'])
        ->except(['show']);

    // Inspections (top-level) + run sub-pages
    Route::resource('inspections', InspectionController::class);
    // scopeBindings: {run} must belong to {inspection} and {runSection} to {run}, else 404 (audit F-11).
    Route::prefix('inspections/{inspection}/runs')->name('inspections.runs.')->scopeBindings()->group(function () {
        Route::get('create', [InspectionRunController::class, 'create'])->name('create');
        Route::post('', [InspectionRunController::class, 'store'])->name('store');
        Route::get('{run}/edit', [InspectionRunController::class, 'edit'])->name('edit');
        Route::put('{run}', [InspectionRunController::class, 'update'])->name('update');
        Route::delete('{run}', [InspectionRunController::class, 'destroy'])->name('destroy');
        // AJAX: section file upload / delete
        Route::post('{run}/sections/{runSection}/upload', [InspectionRunController::class, 'uploadAttachment'])->name('sections.upload');
        // Attachments hang off run sections, not runs, so these two check ownership in the controller.
        Route::delete('{run}/attachments/{attachment}', [InspectionRunController::class, 'deleteAttachment'])->name('attachments.delete')->withoutScopedBindings();
        Route::post('{run}/sections/{runSection}/attachments/reorder', [InspectionRunController::class, 'reorderAttachments'])->name('sections.attachments.reorder');
        Route::post('{run}/attachments/{attachment}/edit', [InspectionRunController::class, 'updateAttachmentImage'])->name('attachments.edit')->withoutScopedBindings();
        // AJAX: per-section (subsection) status + data persistence
        Route::post('{run}/sections/{runSection}/save', [InspectionRunController::class, 'saveSection'])->name('sections.save');
        // Reopen a finished run (own permission + reason, logged)
        Route::post('{run}/reopen', [InspectionRunController::class, 'reopen'])->name('reopen');
        // PDF export
        Route::get('{run}/export-pdf', [InspectionExportController::class, 'exportRun'])->name('export-pdf');
    });

    // Bulk PDF export for all/selected runs of an inspection
    Route::get('inspections/{inspection}/bulk-export-pdf', [InspectionExportController::class, 'bulkExport'])
        ->name('inspections.bulk-export-pdf');

    // AQL plan calculator (AJAX)
    Route::post('inspections/aql-calculate', [InspectionRunController::class, 'aqlCalculate'])
        ->name('inspections.aql.calculate');

    // ─── Accounting ──────────────────────────────────────────────────────────────
    Route::resource('ledger-accounts', LedgerAccountController::class)->parameters(['ledger-accounts' => 'ledgerAccount'])->except('show');
    Route::get('vouchers/{voucher}/print', [VoucherController::class, 'print'])->name('vouchers.print');
    Route::resource('vouchers', VoucherController::class)->except('destroy');
    // Approve, return to draft, post, cancel and reverse: the same for every kind of document.
    Route::get('documents/{type}/{id}/preview', DocumentPreviewController::class)->whereNumber('id')->whereIn('type', array_keys(DocumentWorkflow::DOCUMENTS))->name('documents.preview');
    Route::post('vouchers/post-selected', [VoucherController::class, 'postSelected'])->name('vouchers.post-selected');
    Route::delete('vouchers/delete-selected', [VoucherController::class, 'deleteSelected'])->name('vouchers.delete-selected'); // testing only
    Route::post('documents/{type}/{id}/{action}', DocumentActionController::class)->whereNumber('id')
        ->whereIn('action', ['approve', 'approve-post', 'unapprove', 'post', 'cancel', 'reverse'])->name('documents.action');
    Route::resource('journals', JournalEntryController::class)->parameters(['journals' => 'journalEntry'])->only(['index', 'show']);
    Route::resource('fiscal-years', FiscalYearController::class)->only(['index', 'store']);
    Route::get('fiscal-periods/{fiscalPeriod}/close', [FiscalYearController::class, 'checklist'])->name('fiscal-periods.checklist');
    Route::post('fiscal-years/{fiscalYear}/close', [FiscalYearController::class, 'closeYear'])->name('fiscal-years.close');
    Route::post('fiscal-years/{fiscalYear}/reopen', [FiscalYearController::class, 'reopenYear'])->name('fiscal-years.reopen');
    Route::post('fiscal-periods/{fiscalPeriod}/lock', [FiscalYearController::class, 'lock'])->name('fiscal-periods.lock');
    Route::post('fiscal-periods/{fiscalPeriod}/reopen', [FiscalYearController::class, 'reopen'])->name('fiscal-periods.reopen');
    Route::get('accounting-settings', [AccountingSettingController::class, 'edit'])->name('accounting-settings.edit');
    Route::put('accounting-settings', [AccountingSettingController::class, 'update'])->name('accounting-settings.update');

    // ─── Finance ─────────────────────────────────────────────────────────────────
    Route::get('customer-invoices/export-pdf', [CustomerInvoiceController::class, 'exportListPdf'])->name('customer-invoices.export-list-pdf');
    Route::get('customer-invoices/{customerInvoice}/export-pdf', [CustomerInvoiceController::class, 'exportPdf'])->name('customer-invoices.export-pdf');
    Route::resource('customer-invoices', CustomerInvoiceController::class)->parameters(['customer-invoices' => 'customerInvoice'])->except('destroy');
    Route::get('customer-invoices/{customerInvoice}/credit-notes/create', [CreditNoteController::class, 'create'])->name('credit-notes.create');
    Route::post('customer-invoices/{customerInvoice}/credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
    Route::get('credit-notes/{creditNote}/print', [CreditNoteController::class, 'print'])->name('credit-notes.print');

    // Receipts from customers and payments to suppliers share one controller; "side" tells it which.
    foreach (['receipts' => 'customer', 'supplier-payments' => 'supplier'] as $prefix => $side) {
        Route::get($prefix, [SettlementController::class, 'index'])->defaults('side', $side)->name("{$prefix}.index");
        Route::get("{$prefix}/create", [SettlementController::class, 'create'])->defaults('side', $side)->name("{$prefix}.create");
        Route::post($prefix, [SettlementController::class, 'store'])->defaults('side', $side)->name("{$prefix}.store");
    }
    Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
    Route::resource('supplier-bills', SupplierBillController::class)->parameters(['supplier-bills' => 'supplierBill'])->except('destroy');

    Route::get('expenses/export-pdf', [ExpenseController::class, 'exportPdf'])->name('expenses.export-pdf');
    Route::get('expenses/{expense}/export-pdf', [ExpenseController::class, 'exportSinglePdf'])->name('expenses.export-single-pdf');
    // Old expenses are kept to read. New ones are vouchers.
    Route::get('expenses/create', fn () => redirect()->route('vouchers.create', ['type' => 'EXPENSE']))->name('expenses.create');
    Route::resource('expenses', ExpenseController::class)->only(['index', 'show']);

    Route::get('purchase-orders/export-pdf', [PurchaseOrderController::class, 'exportListPdf'])->name('purchase-orders.export-list-pdf');
    Route::get('purchase-orders/{purchaseOrder}/export-pdf', [PurchaseOrderController::class, 'exportPdf'])->name('purchase-orders.export-pdf');
    Route::resource('purchase-orders', PurchaseOrderController::class)->parameters(['purchase-orders' => 'purchaseOrder']);

    Route::get('salary/export-pdf', [SalaryRunController::class, 'exportListPdf'])->name('salary.export-list-pdf');
    Route::get('salary/{salaryRun}/export-pdf', [SalaryRunController::class, 'exportPdf'])->name('salary.export-pdf');
    // ─── HR ──────────────────────────────────────────────────────────────────────
    Route::prefix('hr')->group(function () {
        Route::get('lists/{list}', [HrListController::class, 'index'])->name('hr-lists.index')->whereIn('list', array_keys(HrListController::LISTS));
        Route::post('lists/{list}', [HrListController::class, 'store'])->name('hr-lists.store')->whereIn('list', array_keys(HrListController::LISTS));
        Route::put('lists/{list}/{id}', [HrListController::class, 'update'])->name('hr-lists.update')->whereIn('list', array_keys(HrListController::LISTS))->whereNumber('id');
        Route::delete('lists/{list}/{id}', [HrListController::class, 'destroy'])->name('hr-lists.destroy')->whereIn('list', array_keys(HrListController::LISTS))->whereNumber('id');
        Route::get('payroll-rules', [PayrollRuleController::class, 'edit'])->name('payroll-rules.edit');
        Route::put('payroll-rules', [PayrollRuleController::class, 'update'])->name('payroll-rules.update');
        Route::get('leaves', [LeaveRequestController::class, 'index'])->name('leaves.index');
        Route::post('leaves', [LeaveRequestController::class, 'store'])->name('leaves.store');
        Route::get('leaves/balances', [LeaveRequestController::class, 'balances'])->name('leaves.balances');
        Route::post('leaves/adjust', [LeaveRequestController::class, 'adjust'])->name('leaves.adjust');
        Route::post('leaves/{leave}/decide', [LeaveRequestController::class, 'decide'])->name('leaves.decide');
        Route::get('attendance', [AttendanceController::class, 'day'])->name('attendance.day');
        Route::post('attendance', [AttendanceController::class, 'saveDay'])->name('attendance.day.save');
        Route::get('attendance/import', [AttendanceImportController::class, 'create'])->name('attendance.import');
        Route::post('attendance/import', [AttendanceImportController::class, 'store'])->name('attendance.import.store');
        Route::get('attendance/import/review', [AttendanceImportController::class, 'review'])->name('attendance.import.review');
        Route::post('attendance/import/save', [AttendanceImportController::class, 'save'])->name('attendance.import.save');
        Route::get('deductions', [EmployeeDeductionController::class, 'index'])->name('employee-deductions.index');
        Route::post('deductions', [EmployeeDeductionController::class, 'store'])->name('employee-deductions.store');
        Route::post('deductions/{deduction}/cancel', [EmployeeDeductionController::class, 'cancel'])->name('employee-deductions.cancel');
        Route::get('attendance/month', [AttendanceController::class, 'month'])->name('attendance.month');
        Route::post('attendance/month', [AttendanceController::class, 'saveMonth'])->name('attendance.month.save');
        Route::post('employees/{employee}/salaries', [EmployeeSalaryController::class, 'store'])->name('employee-salaries.store');
        Route::delete('employees/{employee}/salaries/{salary}', [EmployeeSalaryController::class, 'destroy'])->name('employee-salaries.destroy');
    });

    // ─── Payroll ─────────────────────────────────────────────────────────────────
    Route::prefix('payroll')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
        Route::get('create', [PayrollController::class, 'create'])->name('payroll.create');
        Route::post('/', [PayrollController::class, 'store'])->name('payroll.store');
        Route::get('lines/{line}', [PayrollController::class, 'line'])->name('payroll.lines.show');
        Route::put('lines/{line}', [PayrollController::class, 'adjust'])->name('payroll.lines.update');
        Route::delete('lines/{line}', [PayrollController::class, 'removeLine'])->name('payroll.lines.destroy');
        Route::get('{run}', [PayrollController::class, 'show'])->name('payroll.show')->whereNumber('run');
        Route::post('{run}/recalculate', [PayrollController::class, 'recalculate'])->name('payroll.recalculate');
        Route::post('{run}/employees', [PayrollController::class, 'addEmployees'])->name('payroll.employees.add');
        Route::post('{run}/pay', [PayrollController::class, 'pay'])->name('payroll.pay');
        Route::get('{run}/payslips', [PayrollController::class, 'payslips'])->name('payroll.payslips');
        Route::get('{run}/sheet', [PayrollController::class, 'sheet'])->name('payroll.sheet');
    });
    Route::get('employee-loans', [EmployeeLoanController::class, 'index'])->name('employee-loans.index');
    Route::get('employee-loans/create', [EmployeeLoanController::class, 'create'])->name('employee-loans.create');
    Route::post('employee-loans', [EmployeeLoanController::class, 'store'])->name('employee-loans.store');
    Route::get('employee-loans/{loan}', [EmployeeLoanController::class, 'show'])->name('employee-loans.show');
    Route::post('employee-loans/{loan}/repayments', [EmployeeLoanController::class, 'repay'])->name('employee-loans.repay');
    Route::post('loan-installments/{installment}/skip', [EmployeeLoanController::class, 'skip'])->name('employee-loans.skip');
    foreach (array_keys(PayrollReportController::REPORTS) as $report) {
        Route::get("reports/{$report}", PayrollReportController::class)->name("reports.{$report}");
    }

    // Old salary sheets are kept to read. New salaries are payroll runs.
    Route::get('salary/create', fn () => redirect()->route('payroll.create'))->name('salary.create');
    Route::resource('salary', SalaryRunController::class)->parameters(['salary' => 'salaryRun'])->only(['index', 'show']);

    // Old payments are kept to read. New ones are receipts.
    Route::get('customer-payments/create', fn () => redirect()->route('receipts.create'))->name('customer-payments.create');
    Route::get('customer-payments/export-pdf', [CustomerPaymentController::class, 'exportListPdf'])->name('customer-payments.export-list-pdf');
    Route::get('customer-payments/{customerPayment}/export-pdf', [CustomerPaymentController::class, 'exportPdf'])->name('customer-payments.export-pdf');
    Route::resource('customer-payments', CustomerPaymentController::class)->parameters(['customer-payments' => 'customerPayment'])
        ->only(['index', 'show']);

    Route::resource('allowance-types', AllowanceTypeController::class)
        ->parameters(['allowance-types' => 'allowanceType'])
        ->except(['show']);

    Route::get('transfers/create', fn () => redirect()->route('vouchers.create', ['type' => 'CONTRA']))->name('transfers.create');

    // ─── Attachments (polymorphic) ────────────────────────────────────────────────
    Route::post('attachments/{type}/{id}', [AttachmentController::class, 'store'])->name('attachments.store');
    Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

    // ─── Admin ───────────────────────────────────────────────────────────────────
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', AdminUserController::class)->except('show');
        Route::resource('roles', RoleController::class)->except(['show']);
        Route::get('company-settings', [CompanySettingController::class, 'edit'])->name('company-settings.edit');
        Route::put('company-settings', [CompanySettingController::class, 'update'])->name('company-settings.update');
    });

    // ─── Tools ───────────────────────────────────────────────────────────────────
    Route::prefix('tools')->name('tools.')->group(function () {
        Route::get('aql-calculator/{aql_calculation}/export-pdf', [AqlCalculatorController::class, 'exportPdf'])
            ->name('aql-calculator.export-pdf');
        Route::resource('aql-calculator', AqlCalculatorController::class)
            ->parameters(['aql-calculator' => 'aql_calculation']);

        // QC image TEST tool — no thresholds, no DB storage; see class doc-block.
        Route::get('qc-test', [QcTestController::class, 'index'])->name('qc-test.index');
        Route::post('qc-test', [QcTestController::class, 'process'])->name('qc-test.process');
        Route::delete('qc-test', [QcTestController::class, 'destroy'])->name('qc-test.destroy');
    });

    // ─── Ledgers & Reports ───────────────────────────────────────────────────────
    Route::get('reports', ReportIndexController::class)->name('reports.index');
    foreach (array_keys(FinancialReportController::REPORTS) as $report) {
        Route::get("reports/{$report}", FinancialReportController::class)->name("reports.{$report}");
    }
    // The ledgers of the old cash book.
    Route::get('ledger/{side}/{any?}', fn (Request $request, string $side, ?string $any = null) => redirect()->route($side === 'customers' ? 'reports.customer-ledger' : 'reports.cash-book', array_filter([
        'party_id' => $side === 'customers' ? (int) $any : null, 'account_id' => $request->query('account_id'), 'from' => $request->query('from_date'), 'to' => $request->query('to_date'),
    ])))->whereIn('side', ['cash', 'bank', 'customers'])->where('any', '.*');
});

require __DIR__.'/auth.php';
