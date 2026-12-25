<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Master data
            'customers.index', 'customers.create', 'customers.edit', 'customers.delete', 'customers.view',
            'brands.index', 'brands.create', 'brands.edit', 'brands.delete', 'brands.view',
            'categories.index', 'categories.create', 'categories.edit', 'categories.delete', 'categories.view',
            'employees.index', 'employees.create', 'employees.edit', 'employees.delete', 'employees.view',
            'suppliers.index', 'suppliers.create', 'suppliers.edit', 'suppliers.delete', 'suppliers.view',
            'inspection-types.index', 'inspection-types.create', 'inspection-types.edit', 'inspection-types.delete', 'inspection-types.view',
            'accounts.index', 'accounts.create', 'accounts.edit', 'accounts.delete', 'accounts.view',
            'expense-heads.index', 'expense-heads.create', 'expense-heads.edit', 'expense-heads.delete', 'expense-heads.view',
            'currencies.index', 'currencies.create', 'currencies.edit', 'currencies.delete', 'currencies.view',
            'banks.index', 'banks.create', 'banks.edit', 'banks.delete', 'banks.view',
            'colors.index', 'colors.create', 'colors.edit', 'colors.delete', 'colors.view',
            'sizes.index', 'sizes.create', 'sizes.edit', 'sizes.delete', 'sizes.view',
            'defects.index', 'defects.create', 'defects.edit', 'defects.delete', 'defects.view',

            // Tools
            'aql-calculator.index', 'aql-calculator.create', 'aql-calculator.edit', 'aql-calculator.delete', 'aql-calculator.view',
            'qc-test.index',

            // Operations
            'samples.index', 'samples.create', 'samples.edit', 'samples.delete', 'samples.view',
            'sample-movements.index', 'sample-movements.create', 'sample-movements.edit', 'sample-movements.delete', 'sample-movements.view',
            'inspections.index', 'inspections.create', 'inspections.edit', 'inspections.delete', 'inspections.view',
            'inspections.reopen', // reopen a finished (read-only) run — Admin only unless granted
            'inspection-sections.index', 'inspection-sections.create', 'inspection-sections.edit', 'inspection-sections.delete',

            // Operations – customer orders
            'customer-orders.index', 'customer-orders.create', 'customer-orders.edit', 'customer-orders.delete', 'customer-orders.view',

            // Finance
            'expenses.index', 'expenses.create', 'expenses.edit', 'expenses.delete', 'expenses.view',
            'purchase-orders.index', 'purchase-orders.create', 'purchase-orders.edit', 'purchase-orders.delete', 'purchase-orders.pay', 'purchase-orders.view',
            'salary.index', 'salary.create', 'salary.edit', 'salary.delete', 'salary.pay', 'salary.view',
            'customer-payments.index', 'customer-payments.create', 'customer-payments.edit', 'customer-payments.delete', 'customer-payments.view',
            'customer-invoices.index', 'customer-invoices.create', 'customer-invoices.edit', 'customer-invoices.delete', 'customer-invoices.view',
            'allowance-types.index', 'allowance-types.create', 'allowance-types.edit', 'allowance-types.delete',
            'transfers.create',

            // Accounting
            'ledger-accounts.index', 'ledger-accounts.create', 'ledger-accounts.edit', 'ledger-accounts.delete',
            'journals.index',
            'customer-invoices.approve', 'customer-invoices.post', 'customer-invoices.reverse',
            'credit-notes.index', 'credit-notes.create', 'credit-notes.edit', 'credit-notes.approve', 'credit-notes.post', 'credit-notes.reverse',
            'supplier-bills.index', 'supplier-bills.create', 'supplier-bills.edit', 'supplier-bills.approve', 'supplier-bills.post', 'supplier-bills.reverse',
            'supplier-payments.index', 'supplier-payments.create', 'finance-reports.index',
            'vouchers.index', 'vouchers.create', 'vouchers.edit', 'vouchers.approve', 'vouchers.post', 'vouchers.reverse',
            'fiscal-periods.index', 'fiscal-periods.lock', 'fiscal-years.close', 'fiscal-periods.reopen',
            'accounting-settings.edit',
            'salary-figures.view', 'salary-figures.edit', // what a person earns, borrows or is paid
            'payroll.index', 'payroll.create', 'payroll.edit', 'payroll.approve', 'payroll.post', 'payroll.reverse', 'payroll.pay',
            'employee-loans.index', 'employee-loans.create',

            // HR
            'hr-settings.edit', 'leaves.index', 'leaves.create', 'leaves.approve', 'attendance.index', 'attendance.edit',

            // Reports
            'reports.view',

            // Audit log (Admin only: it shows old/new values of every audited record)
            'activities.view',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        // givePermissionTo (not syncPermissions) is additive, so permissions
        // customised through the Roles screen are never stripped on re-seed.

        // Admin — full access to everything
        $admin = Role::firstOrCreate(['name' => 'Admin']);
        $admin->givePermissionTo(Permission::all());

        // Lab Manager — full operations, read-only finance
        $labManager = Role::firstOrCreate(['name' => 'Lab Manager']);
        $labManager->givePermissionTo([
            'customers.index', 'customers.create', 'customers.edit', 'customers.view',
            'brands.index', 'brands.create', 'brands.edit', 'brands.view',
            'categories.index', 'categories.create', 'categories.edit', 'categories.view',
            'employees.index', 'employees.create', 'employees.edit', 'employees.view',
            'suppliers.index', 'suppliers.create', 'suppliers.edit', 'suppliers.view',
            'inspection-types.index', 'inspection-types.create', 'inspection-types.edit', 'inspection-types.view',
            'colors.index', 'colors.create', 'colors.edit', 'colors.view',
            'sizes.index', 'sizes.create', 'sizes.edit', 'sizes.view',
            'defects.index', 'defects.create', 'defects.edit', 'defects.delete', 'defects.view',
            'aql-calculator.index', 'aql-calculator.create', 'aql-calculator.edit', 'aql-calculator.delete', 'aql-calculator.view',
            'qc-test.index',
            'customer-orders.index', 'customer-orders.create', 'customer-orders.edit', 'customer-orders.delete', 'customer-orders.view',
            'samples.index', 'samples.create', 'samples.edit', 'samples.delete', 'samples.view',
            'sample-movements.index', 'sample-movements.create', 'sample-movements.edit', 'sample-movements.delete', 'sample-movements.view',
            'inspections.index', 'inspections.create', 'inspections.edit', 'inspections.delete', 'inspections.view',
            'inspection-sections.index', 'inspection-sections.create', 'inspection-sections.edit', 'inspection-sections.delete',
            'expenses.index', 'expenses.view', 'vouchers.index',
            'purchase-orders.index', 'purchase-orders.view',
            'salary.index', 'salary.view',
            'customer-payments.index', 'customer-payments.view',
            'customer-invoices.index', 'customer-invoices.view', 'credit-notes.index', 'supplier-bills.index', 'supplier-payments.index', 'finance-reports.index',
            'attendance.index', 'attendance.edit', 'leaves.index', 'leaves.create',
            'reports.view',
        ]);

        // Accountant — full finance, read-only operations
        $accountant = Role::firstOrCreate(['name' => 'Accountant']);
        $accountant->givePermissionTo([
            'customers.index', 'customers.create', 'customers.edit', 'customers.view',
            'suppliers.index', 'suppliers.create', 'suppliers.edit', 'suppliers.view',
            'accounts.index', 'accounts.create', 'accounts.edit', 'accounts.view',
            'expense-heads.index', 'expense-heads.create', 'expense-heads.edit', 'expense-heads.view',
            'currencies.index', 'currencies.create', 'currencies.edit', 'currencies.view',
            'banks.index', 'banks.create', 'banks.edit', 'banks.view',
            'defects.index', 'defects.view',
            'customer-orders.index', 'customer-orders.view',
            'samples.index', 'samples.view',
            'inspections.index', 'inspections.view',
            'inspection-sections.index',
            'expenses.index', 'expenses.create', 'expenses.edit', 'expenses.delete', 'expenses.view',
            'purchase-orders.index', 'purchase-orders.create', 'purchase-orders.edit', 'purchase-orders.delete', 'purchase-orders.pay', 'purchase-orders.view',
            'salary.index', 'salary.create', 'salary.edit', 'salary.delete', 'salary.pay', 'salary.view',
            'customer-payments.index', 'customer-payments.create', 'customer-payments.edit', 'customer-payments.delete', 'customer-payments.view',
            'customer-invoices.index', 'customer-invoices.create', 'customer-invoices.edit', 'customer-invoices.delete', 'customer-invoices.view',
            'allowance-types.index', 'allowance-types.create', 'allowance-types.edit',
            'transfers.create',
            'ledger-accounts.index', 'ledger-accounts.create', 'ledger-accounts.edit',
            'journals.index', 'fiscal-periods.index', 'fiscal-periods.lock', 'fiscal-years.close',
            'customer-invoices.approve', 'customer-invoices.post', 'customer-invoices.reverse',
            'credit-notes.index', 'credit-notes.create', 'credit-notes.edit', 'credit-notes.approve', 'credit-notes.post', 'credit-notes.reverse',
            'supplier-bills.index', 'supplier-bills.create', 'supplier-bills.edit', 'supplier-bills.approve', 'supplier-bills.post', 'supplier-bills.reverse',
            'supplier-payments.index', 'supplier-payments.create', 'finance-reports.index',
            'vouchers.index', 'vouchers.create', 'vouchers.edit', 'vouchers.approve', 'vouchers.post', 'vouchers.reverse',
            'payroll.index', 'payroll.create', 'payroll.edit', 'payroll.approve', 'payroll.post', 'payroll.reverse', 'payroll.pay',
            'employee-loans.index', 'employee-loans.create',
            'salary-figures.view', 'salary-figures.edit', 'employees.index', 'employees.view',
            'hr-settings.edit', 'leaves.index', 'leaves.create', 'leaves.approve', 'attendance.index', 'attendance.edit',
            'reports.view',
        ]);

        // Employee — read-only on assigned samples and own movements
        $employee = Role::firstOrCreate(['name' => 'Employee']);
        $employee->givePermissionTo([
            'samples.index', 'samples.view',
            'sample-movements.index', 'sample-movements.view',
            'inspections.index', 'inspections.view',
            'defects.index', 'defects.view',
        ]);
    }
}
