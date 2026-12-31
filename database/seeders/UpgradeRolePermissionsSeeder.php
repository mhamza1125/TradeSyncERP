<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Brings the roles and users of a live database up to the double-entry release, by name only:
 *   php artisan db:seed --class=UpgradeRolePermissionsSeeder --force
 * (not called from DatabaseSeeder). Run after RolesAndPermissionsSeeder.
 *
 * Every role that could do something in the old cash book gets the permission that does it now
 * (record an expense → vouchers, pay salaries → payroll, pay a purchase order → supplier bills and
 * payments, expense heads → ledger accounts). Roles keep everything they had.
 *
 * No extra roles or logins: a small team gives one person several roles instead (the Accountant
 * also does HR). Only adds: never deletes a user or role, never removes a permission.
 */
class UpgradeRolePermissionsSeeder extends Seeder
{
    /** Old permission (any of) => what does the same job in the new system. */
    private const UPGRADES = [
        [['expenses.create', 'expenses.edit', 'transfers.create'], ['vouchers.index', 'vouchers.create', 'vouchers.edit', 'vouchers.approve', 'vouchers.post']],
        [['expenses.delete'], ['vouchers.reverse']],
        [['expense-heads.create', 'expense-heads.edit'], ['ledger-accounts.index', 'ledger-accounts.create', 'ledger-accounts.edit']],
        [['salary.create', 'salary.edit', 'salary.pay'], ['payroll.index', 'payroll.create', 'payroll.edit', 'payroll.approve', 'payroll.post', 'payroll.pay',
            'salary-figures.view', 'salary-figures.edit', 'employee-loans.index', 'employee-loans.create',
            'attendance.index', 'attendance.edit', 'leaves.index', 'leaves.create', 'leaves.approve', 'hr-settings.edit']],
        [['payroll.edit'], ['employee-deductions.index', 'employee-deductions.edit']],
        [['salary.delete'], ['payroll.reverse']],
        [['purchase-orders.pay'], ['supplier-bills.index', 'supplier-bills.create', 'supplier-bills.edit', 'supplier-bills.approve', 'supplier-bills.post',
            'supplier-payments.index', 'supplier-payments.create']],
        [['customer-payments.create'], ['customer-invoices.index', 'customer-invoices.view']],
        [['reports.view'], ['finance-reports.index']],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $exists = fn (array $names) => array_values(array_intersect($names, Permission::query()->pluck('name')->all()));

            foreach (Role::query()->with('permissions')->get() as $role) {
                $has = $role->permissions->pluck('name')->all();
                foreach (self::UPGRADES as [$old, $new]) {
                    $missing = array_diff($exists($new), $has);
                    if (array_intersect($old, $has) && $missing) {
                        $role->givePermissionTo($missing);
                        $has = array_merge($has, $missing);
                        $this->command?->line("  {$role->name}: + ".implode(', ', $missing));
                    }
                }
            }
            Role::findByName('Admin')->givePermissionTo(Permission::all());

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}
