@extends('index')

@section('title', 'Roles & Permissions - TradeSyncERP')

@section('content')
<div class="nxl-content">
    <div class="page-header">
        <div class="page-header-left d-flex align-items-center">
            <div class="page-header-title"><h5 class="m-b-10">Roles &amp; permissions</h5></div>
            <ul class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('admin.users.index') }}">Users</a></li>
            </ul>
        </div>
        <div class="page-header-right ms-auto">
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('admin.users.index') }}" class="btn btn-light-brand"><i class="feather-arrow-left me-2"></i><span>Users</span></a>
                <a href="{{ route('admin.roles.create') }}" class="btn btn-primary"><i class="feather-plus me-2"></i><span>New role</span></a>
            </div>
        </div>
    </div>

    <div class="main-content">
        @include('partials.flash-messages')

        {{-- Roles: who has each one and how much of the software it opens. --}}
        <div class="card">
            <div class="card-header"><h5 class="card-title">Roles</h5><span class="text-muted fs-12">A user can hold more than one role; they get everything each role allows.</span></div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
                <thead><tr><th>Role</th><th>Users</th><th>Access</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                @foreach($roles as $role)
                    @php $isSystem = in_array($role->name, $systemRoles); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $role->name }}@if($isSystem) <span class="badge bg-light text-muted fs-10 ms-1" title="Built-in role: it can be changed but not deleted">Built-in</span>@endif</td>
                        <td class="text-wrap">@forelse($role->users as $u){{ $u->name }}@if(! $loop->last), @endif @empty<span class="text-muted">Nobody</span>@endforelse</td>
                        <td class="text-nowrap">@if($role->name === 'Admin')Everything @else{{ $areasFor[$role->id] }} of {{ $areaCount }} areas <span class="text-muted">· {{ $role->permissions_count }} permissions</span>@endif</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-sm btn-light-brand"><i class="feather-edit-2 me-1"></i>Edit</a>
                            @unless($isSystem)
                            <form action="{{ route('admin.roles.destroy', $role) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete role \'{{ addslashes($role->name) }}\'? Users with this role will lose it.')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light-danger" title="Delete role" aria-label="Delete role {{ $role->name }}"><i class="feather-trash-2"></i></button>
                            </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div></div>
        </div>

        {{-- What each role may do, screen by screen, grouped like the sidebar. --}}
        <div class="card">
            <div class="card-header"><h5 class="card-title">Who can do what</h5><span class="text-muted fs-12">Full = every action on that screen · — = no access</span></div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-sm mb-0 ts-access-grid">
                <thead><tr><th>Screen</th>@foreach($roles as $role)<th>{{ $role->name }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach($sections as $section => $rows)
                    <tr class="table-light"><td colspan="{{ $roles->count() + 1 }}" class="fw-semibold text-uppercase fs-11">{{ $section }}</td></tr>
                    @foreach($rows as $label => $cells)
                    <tr>
                        <td>{{ $label }}</td>
                        @foreach($roles as $role)
                            @php $c = $cells[$role->id]; @endphp
                            <td class="@if($c === 'Full') fw-semibold @elseif($c === '—') text-muted @endif">{{ $c }}</td>
                        @endforeach
                    </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table></div></div>
        </div>
    </div>
</div>
@endsection
