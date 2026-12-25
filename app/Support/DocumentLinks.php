<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/** Where the document behind a journal is shown. */
final class DocumentLinks
{
    private const ROUTES = [
        'App\Models\Voucher' => ['vouchers.show', 'vouchers.index'],
        'App\Models\CustomerInvoice' => ['customer-invoices.show', 'customer-invoices.index'],
        'App\Models\CreditNote' => ['credit-notes.show', 'credit-notes.index'],
        'App\Models\SupplierBill' => ['supplier-bills.show', 'supplier-bills.index'],
        'App\Models\Settlement' => ['settlements.show', ['customer-payments.index', 'supplier-payments.index']],
        'App\Models\PayrollRun' => ['payroll.show', 'payroll.index'],
        'App\Models\EmployeeLoan' => ['employee-loans.show', 'employee-loans.index'],
        'App\Models\FiscalYear' => ['fiscal-years.index', 'fiscal-periods.index'],
    ];

    /** The URL, or null when there is no document or this user may not open it. */
    public static function url(?string $type, ?int $id): ?string
    {
        [$route, $permission] = self::ROUTES[$type] ?? [null, null];
        if (! $route || ! $id || ! Route::has($route) || ! auth()->user()?->canAny((array) $permission)) {
            return null;
        }

        return $type === 'App\Models\FiscalYear' ? route($route) : route($route, $id);
    }
}
