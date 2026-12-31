@extends('index')
@section('title', $title.' - TradeSyncERP')
@section('content')
@php $hasActive = $list !== 'holidays'; @endphp
<x-ts.page :title="$title" :crumbs="['HR', 'HR setup', $title]">
    <ul class="nav nav-pills mb-3">
        @foreach(\App\Http\Controllers\Hr\HrListController::LISTS as $key => $l)
        <li class="nav-item"><a class="nav-link {{ $key === $list ? 'active' : '' }}" href="{{ route('hr-lists.index', $key) }}">{{ $l[0] }}</a></li>
        @endforeach
        <li class="nav-item"><a class="nav-link" href="{{ route('payroll-rules.edit') }}">Payroll rules</a></li>
    </ul>
    <form method="POST" action="{{ route('hr-lists.store', $list) }}" class="card" data-once>
        @csrf
        <div class="card-body"><div class="row">
            @foreach($fields as $name => $f)
                @php [$label, $type] = $f; $step = $name === 'default_value' ? '0.01' : '0.5'; @endphp
                @if($type === 'select')<x-ts.field :name="$name" :label="$label" type="select" :options="$f[3]" required col="col-md-3" id="new_{{ $name }}" />
                @elseif($type === 'check')<x-ts.field :name="$name" :label="$label" type="check" value="1" col="col-md-2" id="new_{{ $name }}" />
                @else<x-ts.field :name="$name" :label="$label" :type="$type" required col="col-md-3" id="new_{{ $name }}" :step="$type === 'number' ? $step : null" :min="$type === 'number' ? 0 : null" />@endif
            @endforeach
            <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-primary w-100">Add</button></div>
        </div></div>
    </form>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr>@foreach($fields as [$label])<th>{{ $label }}</th>@endforeach @if($hasActive)<th>Active</th>@endif @if(isset($rows->first()?->employees_count))<th>Employees</th>@endif<th class="text-end">Actions</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            @php $form = "row{$row->id}"; @endphp
            <tr>
                @foreach($fields as $name => $f)
                @php [$label, $type] = $f; $step = $name === 'default_value' ? '0.01' : '0.5'; @endphp
                <td>
                    @if($type === 'select')
                        <select name="{{ $name }}" form="{{ $form }}" class="form-select" data-native style="min-width:160px" aria-label="{{ $label }}">@foreach($f[3] as $k => $text)<option value="{{ $k }}" @selected($row->$name === $k)>{{ $text }}</option>@endforeach</select>
                    @elseif($type === 'check')
                        <input type="hidden" name="{{ $name }}" value="0" form="{{ $form }}"><input type="checkbox" class="form-check-input" name="{{ $name }}" value="1" form="{{ $form }}" @checked($row->$name) aria-label="{{ $label }}">
                    @else
                        <input type="{{ $type }}" name="{{ $name }}" form="{{ $form }}" class="form-control" style="min-width:130px" required aria-label="{{ $label }}" @if($type === 'number') step="{{ $step }}" min="0" @endif
                            value="{{ $row->$name instanceof \DateTimeInterface ? $row->$name->toDateString() : ($type === 'time' ? substr($row->$name, 0, 5) : $row->$name) }}">
                    @endif
                </td>
                @endforeach
                @if($hasActive)<td><input type="hidden" name="is_active" value="0" form="{{ $form }}"><input type="checkbox" class="form-check-input" name="is_active" value="1" form="{{ $form }}" @checked($row->is_active) aria-label="Active"></td>@endif
                @if(isset($row->employees_count))<td>{{ $row->employees_count }}</td>@endif
                <td class="text-end text-nowrap">
                    <form id="{{ $form }}" method="POST" action="{{ route('hr-lists.update', [$list, $row->id]) }}" class="d-inline" data-once>@csrf @method('PUT')<button class="btn btn-sm btn-outline-primary">Save</button></form>
                    <form method="POST" action="{{ route('hr-lists.destroy', [$list, $row->id]) }}" class="d-inline" data-once data-confirm="Delete {{ $row->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                </td>
            </tr>
        @empty <x-ts.empty :cols="6" text="Nothing here yet. Add the first one above." />
        @endforelse
        </tbody>
    </table></div></div>@if($rows->hasPages())<div class="card-footer">{{ $rows->links() }}</div>@endif</div>
</x-ts.page>
@endsection
