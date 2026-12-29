{{-- Page frame: header (title, breadcrumb, actions), flash messages, content. Finance and HR screens use it.
     <x-slot:filters> (lists): the filter form sits behind a Filter button in the header, like the
     Masters/Operations lists. It opens by itself when a filter is in use, and the button shows how
     many are. Reports keep their filters on the page instead: there they define the figures. --}}
@props(['title', 'crumbs' => [], 'status' => null])
@php
    // The title already names this page: the breadcrumb lists only the pages above it, so an unlinked last crumb is dropped.
    if ($crumbs && is_int(array_key_last($crumbs))) { array_pop($crumbs); }
    $activeFilters = isset($filters) ? collect(request()->query())->except(['page', 'per_page', 'sort', 'direction'])->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->count() : 0;
@endphp
<div class="nxl-content">
    <div class="page-header">
        <div class="page-header-left d-flex align-items-center">
            <div class="page-header-title"><h5 class="m-b-10">{{ $title }}@if($status) <x-status-chip :status="$status" class="ms-2 align-middle fs-12 fw-semibold" />@endif</h5></div>
            @if($crumbs)
            <ul class="breadcrumb">
                @foreach($crumbs as $label => $url)
                    <li class="breadcrumb-item">@if(is_int($label)){{ $url }}@else<a href="{{ $url }}">{{ $label }}</a>@endif</li>
                @endforeach
            </ul>
            @endif
        </div>
        @if(isset($actions) || isset($filters))
        <div class="page-header-right ms-auto">
            <div class="d-flex align-items-center flex-wrap gap-2">
                @isset($filters)
                <button type="button" class="btn btn-light-brand position-relative" data-bs-toggle="collapse" data-bs-target="#pageFilters" aria-expanded="{{ $activeFilters ? 'true' : 'false' }}" aria-controls="pageFilters">
                    <i class="feather-filter me-2" aria-hidden="true"></i>Filter
                    @if($activeFilters)<span class="badge bg-primary ms-2" title="Filters in use">{{ $activeFilters }}</span>@endif
                </button>
                @endisset
                {{ $actions ?? '' }}
            </div>
        </div>
        @endif
    </div>
    <div class="main-content">
        @include('partials.flash-messages')
        @isset($filters)
        <div id="pageFilters" class="collapse {{ $activeFilters ? 'show' : '' }}">
            {{ $filters }}
            @if($activeFilters)<div class="text-end mt-n2 mb-3"><a href="{{ url()->current() }}" class="fs-12">Clear filters</a></div>@endif
        </div>
        @endisset
        {{ $slot }}
    </div>
</div>
@once
    @push('modals')
    <div class="modal fade" id="reasonModal" tabindex="-1" aria-labelledby="reasonModalTitle" aria-hidden="true">
        <div class="modal-dialog"><form method="POST" class="modal-content" data-once>
            @csrf
            <div class="modal-header"><h5 class="modal-title" id="reasonModalTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="text-muted" data-reason-help></p>
                <div class="mb-3" data-reason-date>
                    <label class="form-label" for="reasonDate">Date</label>
                    <input type="date" class="form-control" id="reasonDate" name="date">
                </div>
                <label class="form-label" for="reasonText">Reason <span class="text-danger">*</span></label>
                <textarea class="form-control" id="reasonText" name="reason" rows="3" minlength="3" maxlength="500" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light-brand" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-danger">Confirm</button>
            </div>
        </form></div>
    </div>
    @endpush
    @push('scripts')
    <script src="{{ asset('assets/js/finance.js') }}?v={{ @filemtime(public_path('assets/js/finance.js')) }}"></script>
    @endpush
@endonce
