<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    // Roles seeded by the application that cannot be deleted
    private const SYSTEM_ROLES = ['Admin', 'Lab Manager', 'Accountant', 'Employee'];

    public function __construct()
    {
        $this->middleware('role:Admin');
    }

    public function index()
    {
        $roles = Role::withCount('permissions')->with(['permissions:id,name', 'users:id,name'])->orderBy('name')->get();
        $all = Permission::pluck('name')->groupBy(fn ($p) => explode('.', $p)[0])->map(fn ($g) => $g->map(fn ($p) => explode('.', $p)[1] ?? '')->all());

        // One row per screen, grouped like the sidebar; one column per role, saying what that role may do there.
        $sections = [];
        foreach ($all as $module => $actions) {
            [$section, $label] = self::AREAS[$module] ?? ['Other', ucfirst(str_replace('-', ' ', $module))];
            $cells = [];
            foreach ($roles as $role) {
                $has = $role->permissions->pluck('name')->filter(fn ($p) => str_starts_with($p, $module.'.'))->map(fn ($p) => explode('.', $p)[1] ?? '')->all();
                $cells[$role->id] = self::describeAccess($has, $actions);
            }
            $sections[$section][$label] = $cells;
        }
        $order = array_unique(array_merge(array_column(self::AREAS, 0), ['Other']));
        $sections = collect($order)->filter(fn ($s) => isset($sections[$s]))->mapWithKeys(fn ($s) => [$s => collect($sections[$s])->sortKeys()->all()])->all();
        $areaCount = $all->count();
        $areasFor = $roles->mapWithKeys(fn ($r) => [$r->id => $r->permissions->map(fn ($p) => explode('.', $p->name)[0])->unique()->count()]);

        return view('admin.roles.index', ['roles' => $roles, 'sections' => $sections, 'areaCount' => $areaCount, 'areasFor' => $areasFor, 'systemRoles' => self::SYSTEM_ROLES]);
    }

    /** Permission prefix => [sidebar section, screen name]. */
    private const AREAS = [
        'customer-orders' => ['Operations', 'Customer orders'], 'samples' => ['Operations', 'Samples'], 'sample-movements' => ['Operations', 'Sample movements'],
        'inspections' => ['Quality control', 'Inspections'], 'aql-calculator' => ['Quality control', 'AQL calculator'], 'inspection-types' => ['Quality control', 'Inspection types'],
        'inspection-sections' => ['Quality control', 'Inspection sections'], 'defects' => ['Quality control', 'Defects'], 'qc-test' => ['Quality control', 'QC image test'],
        'vouchers' => ['Accounting', 'Vouchers'], 'ledger-accounts' => ['Accounting', 'Chart of accounts'], 'accounts' => ['Accounting', 'Cash & bank accounts'],
        'journals' => ['Accounting', 'Journals'], 'transfers' => ['Accounting', 'Transfers'], 'fiscal-years' => ['Accounting', 'Financial years'],
        'fiscal-periods' => ['Accounting', 'Month locks'], 'accounting-settings' => ['Accounting', 'Accounting settings'], 'banks' => ['Accounting', 'Banks'], 'currencies' => ['Accounting', 'Currencies'],
        'customers' => ['Sales & purchases', 'Customers'], 'customer-invoices' => ['Sales & purchases', 'Customer invoices'], 'credit-notes' => ['Sales & purchases', 'Credit notes'],
        'customer-payments' => ['Sales & purchases', 'Customer receipts'], 'suppliers' => ['Sales & purchases', 'Suppliers'], 'purchase-orders' => ['Sales & purchases', 'Purchase orders'],
        'supplier-bills' => ['Sales & purchases', 'Supplier bills'], 'supplier-payments' => ['Sales & purchases', 'Supplier payments'],
        'employees' => ['HR & payroll', 'Employees'], 'attendance' => ['HR & payroll', 'Attendance'], 'leaves' => ['HR & payroll', 'Leave requests'], 'payroll' => ['HR & payroll', 'Payroll'],
        'salary-figures' => ['HR & payroll', 'Salary figures'], 'employee-loans' => ['HR & payroll', 'Loans & advances'], 'allowance-types' => ['HR & payroll', 'Allowance types'], 'hr-settings' => ['HR & payroll', 'HR settings'],
        'finance-reports' => ['Reports', 'Financial reports'], 'reports' => ['Reports', 'Other reports'],
        'categories' => ['Product lists', 'Categories'], 'colors' => ['Product lists', 'Colors'], 'sizes' => ['Product lists', 'Sizes'], 'brands' => ['Product lists', 'Brands'],
        'activities' => ['Administration', 'Activity log'],
        'expenses' => ['Old records (read-only)', 'Old expenses'], 'expense-heads' => ['Old records (read-only)', 'Old expense heads'], 'salary' => ['Old records (read-only)', 'Old salary sheets'],
    ];

    /** "Full", "—", or the allowed actions in plain words, e.g. "View, add, edit". */
    private static function describeAccess(array $has, array $all): string
    {
        if (! $has) {
            return '—';
        }
        if (! array_diff($all, $has)) {
            return 'Full';
        }
        $words = ['index' => 'view', 'view' => 'view', 'create' => 'add', 'edit' => 'edit', 'delete' => 'delete', 'approve' => 'approve', 'post' => 'post',
            'reverse' => 'reverse', 'pay' => 'pay', 'lock' => 'lock', 'reopen' => 'reopen', 'close' => 'close'];
        $out = array_values(array_unique(array_map(fn ($a) => $words[$a] ?? $a, array_intersect(array_keys($words), $has))));

        return ucfirst(implode(', ', $out));
    }

    public function create()
    {
        $permissions = Permission::orderBy('name')->get()->groupBy(fn ($p) => explode('.', $p->name)[0]);
        $rolePermissions = [];

        return view('admin.roles.create', compact('permissions', 'rolePermissions'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:125', 'unique:roles,name'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions'] ?? []);

        return redirect()->route('admin.roles.index')
            ->with('success', "Role \"{$role->name}\" created.");
    }

    public function edit(Role $role)
    {
        $permissions = Permission::orderBy('name')->get()->groupBy(fn ($p) => explode('.', $p->name)[0]);
        $rolePermissions = $role->permissions->pluck('name')->toArray();

        return view('admin.roles.edit', compact('role', 'permissions', 'rolePermissions'));
    }

    public function update(Request $request, Role $role)
    {
        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:permissions,name'],
        ]);

        $role->syncPermissions($data['permissions'] ?? []);

        return redirect()->route('admin.roles.index')
            ->with('success', "Permissions for \"{$role->name}\" updated.");
    }

    public function destroy(Role $role)
    {
        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return back()->with('error', "\"{$role->name}\" is a system role and cannot be deleted.");
        }

        $role->delete();

        return redirect()->route('admin.roles.index')
            ->with('success', "Role \"{$role->name}\" deleted.");
    }
}
