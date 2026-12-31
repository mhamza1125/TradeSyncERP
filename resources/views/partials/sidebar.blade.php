@php
    $r = request()->route()?->getName() ?? '';
    $is = fn(string|array $p) => collect((array) $p)->contains(fn($pat) => \Str::is($pat, $r));
    $user = auth()->user();

    // The navigation, grouped by module (docs/DESIGN.md §4). Each link names the SAME permission
    // its route's controller middleware requires (route:list), so a link is shown only to users
    // who can open it. Hiding is cosmetic: the server-side checks stay as they are.
    //   perm: permission name, or a list (any of them) | role: role name | null = every signed-in user
    //   A link with children and no perm/role shows when at least one child does.
    //   Group label null: no header (always shown). 'collapsed' => true: starts collapsed until opened.
    // "New …" pages are opened from their list's button, so lists are single links.
    $groups = [
        ['key' => 'overview', 'label' => null, 'links' => [
            ['label' => 'Dashboard', 'icon' => 'feather-airplay', 'route' => 'dashboard', 'active' => 'dashboard', 'perm' => null],
            ['label' => 'Reports', 'icon' => 'feather-bar-chart-2', 'route' => 'reports.index', 'active' => 'reports.*', 'perm' => ['finance-reports.index', 'payroll.index']],
        ]],
        ['key' => 'operations', 'label' => 'Operations', 'links' => [
            ['label' => 'Customer Orders', 'icon' => 'feather-clipboard', 'route' => 'customer-orders.index', 'active' => 'customer-orders.*', 'perm' => 'customer-orders.index'],
            ['label' => 'Samples', 'icon' => 'feather-package', 'route' => 'samples.index', 'active' => 'samples.*', 'perm' => 'samples.index'],
            ['label' => 'Sample Movements', 'icon' => 'feather-send', 'route' => 'movements.index', 'active' => ['movements.*', 'samples.movements.*'], 'perm' => 'sample-movements.index'],
        ]],
        ['key' => 'quality', 'label' => 'Quality control', 'links' => [
            ['label' => 'Inspections', 'icon' => 'feather-search', 'route' => 'inspections.index', 'active' => 'inspections.*', 'perm' => 'inspections.index'],
            ['label' => 'AQL Calculator', 'icon' => 'feather-cpu', 'route' => 'tools.aql-calculator.index', 'active' => 'tools.aql-calculator.*', 'perm' => 'aql-calculator.index'],
        ]],
        ['key' => 'accounting', 'label' => 'Accounting', 'links' => [
            ['label' => 'Vouchers', 'icon' => 'feather-edit', 'route' => 'vouchers.index', 'active' => ['vouchers.*', 'expenses.*'], 'perm' => 'vouchers.index'],
            ['label' => 'Chart of Accounts', 'icon' => 'feather-list', 'route' => 'ledger-accounts.index', 'active' => ['ledger-accounts.*', 'journals.*'], 'perm' => 'ledger-accounts.index'],
            ['label' => 'Cash & Bank Accounts', 'icon' => 'feather-book', 'route' => 'masters.accounts.index', 'active' => 'masters.accounts.*', 'perm' => 'accounts.index'],
        ]],
        ['key' => 'trade', 'label' => 'Sales & purchases', 'links' => [
            ['label' => 'Customers', 'icon' => 'feather-user-check', 'route' => 'masters.customers.index', 'active' => 'masters.customers.*', 'perm' => 'customers.index'],
            ['label' => 'Customer Invoices', 'icon' => 'feather-file-text', 'route' => 'customer-invoices.index', 'active' => 'customer-invoices.*', 'perm' => 'customer-invoices.index'],
            ['label' => 'Credit Notes', 'icon' => 'feather-corner-up-left', 'route' => 'credit-notes.index', 'active' => 'credit-notes.*', 'perm' => 'credit-notes.index'],
            ['label' => 'Customer Receipts', 'icon' => 'feather-credit-card', 'route' => 'receipts.index', 'active' => ['receipts.*', 'customer-payments.*'], 'perm' => 'customer-payments.index'],
            ['label' => 'Suppliers', 'icon' => 'feather-truck', 'route' => 'masters.suppliers.index', 'active' => 'masters.suppliers.*', 'perm' => 'suppliers.index'],
            ['label' => 'Purchase Orders', 'icon' => 'feather-shopping-cart', 'route' => 'purchase-orders.index', 'active' => 'purchase-orders.*', 'perm' => 'purchase-orders.index'],
            ['label' => 'Supplier Bills', 'icon' => 'feather-file-minus', 'route' => 'supplier-bills.index', 'active' => 'supplier-bills.*', 'perm' => 'supplier-bills.index'],
            ['label' => 'Supplier Payments', 'icon' => 'feather-dollar-sign', 'route' => 'supplier-payments.index', 'active' => 'supplier-payments.*', 'perm' => 'supplier-payments.index'],
        ]],
        ['key' => 'hr', 'label' => 'HR & payroll', 'links' => [
            ['label' => 'Employees', 'icon' => 'feather-briefcase', 'route' => 'masters.employees.index', 'active' => 'masters.employees.*', 'perm' => 'employees.index'],
            ['label' => 'Attendance & Leave', 'icon' => 'feather-clock', 'active' => ['attendance.*', 'leaves.*', 'employee-deductions.*'], 'children' => [
                ['label' => 'Attendance', 'route' => 'attendance.day', 'active' => 'attendance.*', 'perm' => 'attendance.index'],
                ['label' => 'Leave Requests', 'route' => 'leaves.index', 'active' => 'leaves.*', 'perm' => 'leaves.index'],
                ['label' => 'Deductions', 'route' => 'employee-deductions.index', 'active' => 'employee-deductions.*', 'perm' => 'employee-deductions.index'],
            ]],
            ['label' => 'Payroll', 'icon' => 'feather-users', 'route' => 'payroll.index', 'active' => ['payroll.*', 'salary.*'], 'perm' => 'payroll.index'],
            ['label' => 'Loans & Advances', 'icon' => 'feather-repeat', 'route' => 'employee-loans.index', 'active' => 'employee-loans.*', 'perm' => 'employee-loans.index'],
        ]],
        ['key' => 'settings', 'label' => 'Settings', 'collapsed' => true, 'links' => [
            ['label' => 'Users & Roles', 'icon' => 'feather-user', 'route' => 'admin.users.index', 'active' => ['admin.users.*', 'admin.roles.*'], 'role' => 'Admin'],
            ['label' => 'Company Settings', 'icon' => 'feather-home', 'route' => 'admin.company-settings.edit', 'active' => 'admin.company-settings.*', 'role' => 'Admin'],
            ['label' => 'Accounting Setup', 'icon' => 'feather-sliders', 'active' => ['fiscal-years.*', 'fiscal-periods.*', 'masters.banks.*', 'masters.currencies.*', 'accounting-settings.*'], 'children' => [
                ['label' => 'Financial Years', 'route' => 'fiscal-years.index', 'active' => ['fiscal-years.*', 'fiscal-periods.*'], 'perm' => 'fiscal-periods.index'],
                ['label' => 'Banks', 'route' => 'masters.banks.index', 'active' => 'masters.banks.*', 'perm' => 'banks.index'],
                ['label' => 'Currencies', 'route' => 'masters.currencies.index', 'active' => 'masters.currencies.*', 'perm' => 'currencies.index'],
                ['label' => 'Accounting Settings', 'route' => 'accounting-settings.edit', 'active' => 'accounting-settings.*', 'perm' => 'accounting-settings.edit'],
            ]],
            ['label' => 'HR Setup', 'icon' => 'feather-settings', 'active' => ['hr-lists.*', 'payroll-rules.*', 'allowance-types.*'], 'children' => [
                ['label' => 'Departments & Lists', 'href' => route('hr-lists.index', 'departments'), 'active' => ['hr-lists.*', 'payroll-rules.*'], 'perm' => 'hr-settings.edit'],
                ['label' => 'Allowance Types', 'route' => 'allowance-types.index', 'active' => 'allowance-types.*', 'perm' => 'allowance-types.index'],
            ]],
            ['label' => 'QC Setup', 'icon' => 'feather-check-square', 'active' => ['masters.inspection-types.*', 'inspection-sections.*', 'masters.defects.*', 'tools.qc-test.*'], 'children' => [
                ['label' => 'Inspection Types', 'route' => 'masters.inspection-types.index', 'active' => 'masters.inspection-types.*', 'perm' => 'inspection-types.index'],
                ['label' => 'Inspection Sections', 'route' => 'inspection-sections.index', 'active' => 'inspection-sections.*', 'perm' => 'inspection-sections.index'],
                ['label' => 'Defects', 'route' => 'masters.defects.index', 'active' => 'masters.defects.*', 'perm' => 'defects.index'],
                ['label' => 'QC Image Test', 'route' => 'tools.qc-test.index', 'active' => 'tools.qc-test.*', 'perm' => 'qc-test.index'],
            ]],
            ['label' => 'Product Lists', 'icon' => 'feather-tag', 'active' => ['masters.categories.*', 'masters.colors.*', 'masters.sizes.*'], 'children' => [
                ['label' => 'Categories', 'route' => 'masters.categories.index', 'active' => 'masters.categories.*', 'perm' => 'categories.index'],
                ['label' => 'Colors', 'route' => 'masters.colors.index', 'active' => 'masters.colors.*', 'perm' => 'colors.index'],
                ['label' => 'Sizes', 'route' => 'masters.sizes.index', 'active' => 'masters.sizes.*', 'perm' => 'sizes.index'],
            ]],
            ['label' => 'Activity Log', 'icon' => 'feather-activity', 'route' => 'activities.index', 'active' => 'activities.*', 'perm' => 'activities.view'],
        ]],
    ];

    $allowed = function (array $item) use ($user): bool {
        if (! $user) {
            return false;
        }
        if (isset($item['role'])) {
            return $user->hasRole($item['role']);
        }

        if (isset($item['children']) && ! array_key_exists('perm', $item)) {
            return true; // shown when a child is (filtered below)
        }

        return empty($item['perm']) || collect((array) $item['perm'])->contains(fn ($p) => $user->can($p));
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
                    @if($group['label'])
                    <li class="nxl-item nxl-caption ts-nav-group" data-nav-group-header="{{ $group['key'] }}" @if($groupActive) data-nav-group-active @endif @if($group['collapsed'] ?? false) data-nav-group-default-collapsed @endif>
                        <button type="button" class="ts-nav-group-toggle" aria-expanded="true" aria-controls="{{ $itemIds }}">
                            <span>{{ $group['label'] }}</span>
                            <i class="feather-chevron-down ts-nav-chevron" aria-hidden="true"></i>
                        </button>
                    </li>
                    @endif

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
                                    <a class="nxl-link" href="{{ $child['href'] ?? route($child['route']) }}" @if($is($child['active'])) aria-current="page" @endif>{{ $child['label'] }}</a>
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
