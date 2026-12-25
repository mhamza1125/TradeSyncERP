@php
    $r = request()->route()?->getName() ?? '';
    $is = fn(string|array $p) => collect((array) $p)->contains(fn($pat) => \Str::is($pat, $r));
    $user = auth()->user();

    // The navigation, grouped by module (docs/DESIGN.md §4). Each link names the SAME permission
    // its route's controller middleware requires (route:list), so a link is shown only to users
    // who can open it. Hiding is cosmetic: the server-side checks stay as they are.
    //   perm: permission name | role: role name | null = every signed-in user
    $groups = [
        ['key' => 'overview', 'label' => 'Overview', 'links' => [
            ['label' => 'Dashboard', 'icon' => 'feather-airplay', 'route' => 'dashboard', 'active' => 'dashboard', 'perm' => null],
            ['label' => 'Recent Activities', 'icon' => 'feather-activity', 'route' => 'activities.index', 'active' => 'activities.*', 'perm' => 'activities.view'],
        ]],
        ['key' => 'operations', 'label' => 'Operations', 'links' => [
            ['label' => 'Customer Orders', 'icon' => 'feather-clipboard', 'active' => 'customer-orders.*', 'perm' => 'customer-orders.index', 'children' => [
                ['label' => 'All Orders', 'route' => 'customer-orders.index', 'active' => 'customer-orders.index', 'perm' => 'customer-orders.index'],
                ['label' => 'New Order', 'route' => 'customer-orders.create', 'active' => 'customer-orders.create', 'perm' => 'customer-orders.create'],
            ]],
            ['label' => 'Samples', 'icon' => 'feather-package', 'active' => 'samples.*', 'perm' => 'samples.index', 'children' => [
                ['label' => 'All Samples', 'route' => 'samples.index', 'active' => 'samples.index', 'perm' => 'samples.index'],
                ['label' => 'New Sample', 'route' => 'samples.create', 'active' => 'samples.create', 'perm' => 'samples.create'],
            ]],
            ['label' => 'Sample Movements', 'icon' => 'feather-send', 'active' => ['movements.*', 'samples.movements.*'], 'perm' => 'sample-movements.index', 'children' => [
                ['label' => 'All Movements', 'route' => 'movements.index', 'active' => 'movements.index', 'perm' => 'sample-movements.index'],
                ['label' => 'Record Movement', 'route' => 'movements.create', 'active' => 'movements.create', 'perm' => 'sample-movements.create'],
            ]],
        ]],
        ['key' => 'quality', 'label' => 'Quality control', 'links' => [
            ['label' => 'Inspections', 'icon' => 'feather-search', 'active' => 'inspections.*', 'perm' => 'inspections.index', 'children' => [
                ['label' => 'All Inspections', 'route' => 'inspections.index', 'active' => 'inspections.index', 'perm' => 'inspections.index'],
                ['label' => 'New Inspection', 'route' => 'inspections.create', 'active' => 'inspections.create', 'perm' => 'inspections.create'],
            ]],
            ['label' => 'Inspection Types', 'icon' => 'feather-check-square', 'route' => 'masters.inspection-types.index', 'active' => 'masters.inspection-types.*', 'perm' => 'inspection-types.index'],
            ['label' => 'Inspection Sections', 'icon' => 'feather-layers', 'route' => 'inspection-sections.index', 'active' => 'inspection-sections.*', 'perm' => 'inspection-sections.index'],
            ['label' => 'Defects', 'icon' => 'feather-alert-triangle', 'route' => 'masters.defects.index', 'active' => 'masters.defects.*', 'perm' => 'defects.index'],
            ['label' => 'AQL Calculator', 'icon' => 'feather-cpu', 'route' => 'tools.aql-calculator.index', 'active' => 'tools.aql-calculator.*', 'perm' => 'aql-calculator.index'],
            ['label' => 'QC Image Test', 'icon' => 'feather-image', 'route' => 'tools.qc-test.index', 'active' => 'tools.qc-test.*', 'perm' => 'qc-test.index'],
        ]],
        ['key' => 'accounting', 'label' => 'Accounting', 'links' => [
            ['label' => 'Vouchers', 'icon' => 'feather-edit', 'route' => 'vouchers.index', 'active' => ['vouchers.*', 'expenses.*'], 'perm' => 'vouchers.index'],
            ['label' => 'Record Expense', 'icon' => 'feather-trending-down', 'href' => route('vouchers.create', ['type' => 'EXPENSE']), 'active' => '', 'perm' => 'vouchers.create'],
            ['label' => 'Journals', 'icon' => 'feather-book-open', 'route' => 'journals.index', 'active' => 'journals.*', 'perm' => 'journals.index'],
            ['label' => 'Chart of Accounts', 'icon' => 'feather-list', 'route' => 'ledger-accounts.index', 'active' => 'ledger-accounts.*', 'perm' => 'ledger-accounts.index'],
            ['label' => 'Cash & Bank Accounts', 'icon' => 'feather-book', 'route' => 'masters.accounts.index', 'active' => 'masters.accounts.*', 'perm' => 'accounts.index'],
            ['label' => 'Financial Years', 'icon' => 'feather-calendar', 'route' => 'fiscal-years.index', 'active' => ['fiscal-years.*', 'fiscal-periods.*'], 'perm' => 'fiscal-periods.index'],
            ['label' => 'Banks', 'icon' => 'feather-home', 'route' => 'masters.banks.index', 'active' => 'masters.banks.*', 'perm' => 'banks.index'],
            ['label' => 'Currencies', 'icon' => 'feather-dollar-sign', 'route' => 'masters.currencies.index', 'active' => 'masters.currencies.*', 'perm' => 'currencies.index'],
            ['label' => 'Accounting Settings', 'icon' => 'feather-sliders', 'route' => 'accounting-settings.edit', 'active' => 'accounting-settings.*', 'perm' => 'accounting-settings.edit'],
        ]],
        ['key' => 'sales', 'label' => 'Sales', 'links' => [
            ['label' => 'Customer Invoices', 'icon' => 'feather-file-text', 'route' => 'customer-invoices.index', 'active' => 'customer-invoices.*', 'perm' => 'customer-invoices.index'],
            ['label' => 'Credit Notes', 'icon' => 'feather-corner-up-left', 'route' => 'credit-notes.index', 'active' => 'credit-notes.*', 'perm' => 'credit-notes.index'],
            ['label' => 'Customer Receipts', 'icon' => 'feather-credit-card', 'route' => 'receipts.index', 'active' => ['receipts.*', 'customer-payments.*'], 'perm' => 'customer-payments.index'],
        ]],
        ['key' => 'purchases', 'label' => 'Purchases', 'links' => [
            ['label' => 'Purchase Orders', 'icon' => 'feather-shopping-cart', 'route' => 'purchase-orders.index', 'active' => 'purchase-orders.*', 'perm' => 'purchase-orders.index'],
            ['label' => 'Supplier Bills', 'icon' => 'feather-file-minus', 'route' => 'supplier-bills.index', 'active' => 'supplier-bills.*', 'perm' => 'supplier-bills.index'],
            ['label' => 'Supplier Payments', 'icon' => 'feather-send', 'route' => 'supplier-payments.index', 'active' => 'supplier-payments.*', 'perm' => 'supplier-payments.index'],
        ]],
        ['key' => 'hr', 'label' => 'HR & payroll', 'links' => [
            ['label' => 'Employees', 'icon' => 'feather-briefcase', 'route' => 'masters.employees.index', 'active' => 'masters.employees.*', 'perm' => 'employees.index'],
            ['label' => 'Attendance', 'icon' => 'feather-clock', 'route' => 'attendance.day', 'active' => 'attendance.*', 'perm' => 'attendance.index'],
            ['label' => 'Leave Requests', 'icon' => 'feather-sun', 'route' => 'leaves.index', 'active' => 'leaves.*', 'perm' => 'leaves.index'],
            ['label' => 'Payroll', 'icon' => 'feather-users', 'route' => 'payroll.index', 'active' => ['payroll.*', 'salary.*'], 'perm' => 'payroll.index'],
            ['label' => 'Loans & Advances', 'icon' => 'feather-repeat', 'route' => 'employee-loans.index', 'active' => 'employee-loans.*', 'perm' => 'employee-loans.index'],
            ['label' => 'Allowance Types', 'icon' => 'feather-gift', 'route' => 'allowance-types.index', 'active' => 'allowance-types.*', 'perm' => 'allowance-types.index'],
            ['label' => 'HR Setup', 'icon' => 'feather-sliders', 'href' => route('hr-lists.index', 'departments'), 'active' => ['hr-lists.*', 'payroll-rules.*'], 'perm' => 'hr-settings.edit'],
        ]],
        ['key' => 'reports', 'label' => 'Reports', 'links' => [
            ['label' => 'Financial Statements', 'icon' => 'feather-pie-chart', 'active' => ['reports.trial-balance', 'reports.profit-loss', 'reports.balance-sheet', 'reports.expenses'], 'perm' => 'finance-reports.index', 'children' => [
                ['label' => 'Trial Balance', 'route' => 'reports.trial-balance', 'active' => 'reports.trial-balance', 'perm' => 'finance-reports.index'],
                ['label' => 'Profit & Loss', 'route' => 'reports.profit-loss', 'active' => 'reports.profit-loss', 'perm' => 'finance-reports.index'],
                ['label' => 'Balance Sheet', 'route' => 'reports.balance-sheet', 'active' => 'reports.balance-sheet', 'perm' => 'finance-reports.index'],
                ['label' => 'Expenses by Account', 'route' => 'reports.expenses', 'active' => 'reports.expenses', 'perm' => 'finance-reports.index'],
            ]],
            ['label' => 'Books & Ledgers', 'icon' => 'feather-book-open', 'active' => ['reports.general-ledger', 'reports.cash-book', 'reports.day-book', 'reports.journals'], 'perm' => 'finance-reports.index', 'children' => [
                ['label' => 'General Ledger', 'route' => 'reports.general-ledger', 'active' => 'reports.general-ledger', 'perm' => 'finance-reports.index'],
                ['label' => 'Cash & Bank Book', 'route' => 'reports.cash-book', 'active' => 'reports.cash-book', 'perm' => 'finance-reports.index'],
                ['label' => 'Day Book', 'route' => 'reports.day-book', 'active' => 'reports.day-book', 'perm' => 'finance-reports.index'],
                ['label' => 'Journal Listing', 'route' => 'reports.journals', 'active' => 'reports.journals', 'perm' => 'finance-reports.index'],
            ]],
            ['label' => 'Payroll Reports', 'icon' => 'feather-users', 'active' => ['reports.salary-sheet', 'reports.department-cost', 'reports.loan-ledger'], 'perm' => 'payroll.index', 'children' => [
                ['label' => 'Salary Sheet', 'route' => 'reports.salary-sheet', 'active' => 'reports.salary-sheet', 'perm' => 'payroll.index'],
                ['label' => 'Department Cost', 'route' => 'reports.department-cost', 'active' => 'reports.department-cost', 'perm' => 'payroll.index'],
                ['label' => 'Loan & Advance Ledger', 'route' => 'reports.loan-ledger', 'active' => 'reports.loan-ledger', 'perm' => 'payroll.index'],
            ]],
            ['label' => 'Customers & Suppliers', 'icon' => 'feather-users', 'active' => ['reports.customer-ledger', 'reports.supplier-ledger', 'reports.*-ageing'], 'perm' => 'finance-reports.index', 'children' => [
                ['label' => 'Customer Ledger', 'route' => 'reports.customer-ledger', 'active' => 'reports.customer-ledger', 'perm' => 'finance-reports.index'],
                ['label' => 'Supplier Ledger', 'route' => 'reports.supplier-ledger', 'active' => 'reports.supplier-ledger', 'perm' => 'finance-reports.index'],
                ['label' => 'Receivables Ageing', 'route' => 'reports.receivables-ageing', 'active' => 'reports.receivables-ageing', 'perm' => 'finance-reports.index'],
                ['label' => 'Payables Ageing', 'route' => 'reports.payables-ageing', 'active' => 'reports.payables-ageing', 'perm' => 'finance-reports.index'],
            ]],
        ]],
        ['key' => 'masters', 'label' => 'Master data', 'links' => [
            ['label' => 'Customers', 'icon' => 'feather-user-check', 'route' => 'masters.customers.index', 'active' => 'masters.customers.*', 'perm' => 'customers.index'],
            ['label' => 'Suppliers', 'icon' => 'feather-truck', 'route' => 'masters.suppliers.index', 'active' => 'masters.suppliers.*', 'perm' => 'suppliers.index'],
            ['label' => 'Categories', 'icon' => 'feather-tag', 'route' => 'masters.categories.index', 'active' => 'masters.categories.*', 'perm' => 'categories.index'],
            ['label' => 'Colors', 'icon' => 'feather-droplet', 'route' => 'masters.colors.index', 'active' => 'masters.colors.*', 'perm' => 'colors.index'],
            ['label' => 'Sizes', 'icon' => 'feather-maximize-2', 'route' => 'masters.sizes.index', 'active' => 'masters.sizes.*', 'perm' => 'sizes.index'],
        ]],
        ['key' => 'admin', 'label' => 'Administration', 'links' => [
            ['label' => 'User Management', 'icon' => 'feather-settings', 'active' => ['admin.users.*', 'admin.roles.*'], 'role' => 'Admin', 'children' => [
                ['label' => 'Users', 'route' => 'admin.users.index', 'active' => 'admin.users.*', 'role' => 'Admin'],
                ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*', 'role' => 'Admin'],
            ]],
            ['label' => 'Company Settings', 'icon' => 'feather-briefcase', 'route' => 'admin.company-settings.edit', 'active' => 'admin.company-settings.*', 'role' => 'Admin'],
        ]],
    ];

    $allowed = function (array $item) use ($user): bool {
        if (! $user) {
            return false;
        }
        if (isset($item['role'])) {
            return $user->hasRole($item['role']);
        }

        return empty($item['perm']) || $user->can($item['perm']);
    };

    // Keep only what this user may open; drop empty groups.
    $visibleGroups = collect($groups)->map(function ($g) use ($allowed) {
        $g['links'] = collect($g['links'])->filter($allowed)->map(function ($link) use ($allowed) {
            if (isset($link['children'])) {
                $link['children'] = collect($link['children'])->filter($allowed)->values()->all();
            }

            return $link;
        })->filter(fn ($link) => ! isset($link['children']) || $link['children'] !== [])->values()->all();

        return $g;
    })->filter(fn ($g) => $g['links'] !== [])->values();
@endphp

<nav class="nxl-navigation" aria-label="Main navigation" id="app-sidebar">
    <div class="navbar-wrapper">
        <div class="m-header">
            <a href="{{ route('dashboard') }}" class="b-brand" aria-label="TradeSyncERP — Dashboard">
                <img src="{{ asset('assets/images/logo-trade.png') }}" alt="Trade Solutions" class="logo logo-lg" style="height: 40px;" />
                <img src="{{ asset('assets/images/logo-abbr.png') }}" alt="" class="logo logo-sm" />
            </a>
        </div>

        <div class="navbar-content">
            <ul class="nxl-navbar pb-5">
                @foreach($visibleGroups as $group)
                    @php
                        $groupActive = collect($group['links'])->contains(fn ($l) => $is($l['active']));
                        $itemIds = collect($group['links'])->keys()->map(fn ($i) => "nav-{$group['key']}-{$i}")->implode(' ');
                    @endphp
                    <li class="nxl-item nxl-caption ts-nav-group" data-nav-group-header="{{ $group['key'] }}" @if($groupActive) data-nav-group-active @endif>
                        <button type="button" class="ts-nav-group-toggle" aria-expanded="true" aria-controls="{{ $itemIds }}">
                            <span>{{ $group['label'] }}</span>
                            <i class="feather-chevron-down ts-nav-chevron" aria-hidden="true"></i>
                        </button>
                    </li>

                    @foreach($group['links'] as $i => $link)
                        @php $active = $is($link['active']); @endphp
                        @if(isset($link['children']))
                        <li class="nxl-item nxl-hasmenu {{ $active ? 'active' : '' }}" data-nav-group="{{ $group['key'] }}" id="nav-{{ $group['key'] }}-{{ $i }}">
                            <a href="javascript:void(0);" class="nxl-link" role="button" aria-haspopup="true">
                                <span class="nxl-micon"><i class="{{ $link['icon'] }}" aria-hidden="true"></i></span>
                                <span class="nxl-mtext">{{ $link['label'] }}</span>
                                <span class="nxl-arrow"><i class="feather-chevron-right" aria-hidden="true"></i></span>
                            </a>
                            <ul class="nxl-submenu">
                                @foreach($link['children'] as $child)
                                <li class="nxl-item {{ $is($child['active']) ? 'active' : '' }}">
                                    <a class="nxl-link" href="{{ route($child['route']) }}" @if($is($child['active'])) aria-current="page" @endif>{{ $child['label'] }}</a>
                                </li>
                                @endforeach
                            </ul>
                        </li>
                        @else
                        <li class="nxl-item {{ $active ? 'active' : '' }}" data-nav-group="{{ $group['key'] }}" id="nav-{{ $group['key'] }}-{{ $i }}">
                            <a href="{{ $link['href'] ?? route($link['route']) }}" class="nxl-link" @if($active) aria-current="page" @endif>
                                <span class="nxl-micon"><i class="{{ $link['icon'] }}" aria-hidden="true"></i></span>
                                <span class="nxl-mtext">{{ $link['label'] }}</span>
                            </a>
                        </li>
                        @endif
                    @endforeach
                @endforeach
            </ul>
        </div>
    </div>
</nav>
