{{-- Page frame: header (title, breadcrumb, actions), flash messages, content. Finance and HR screens use it. --}}
@props(['title', 'crumbs' => []])
<div class="nxl-content">
    <div class="page-header">
        <div class="page-header-left d-flex align-items-center">
            <div class="page-header-title"><h5 class="m-b-10">{{ $title }}</h5></div>
            <ul class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                @foreach($crumbs as $label => $url)
                    <li class="breadcrumb-item">@if(is_int($label)){{ $url }}@else<a href="{{ $url }}">{{ $label }}</a>@endif</li>
                @endforeach
            </ul>
        </div>
        @isset($actions)
        <div class="page-header-right ms-auto">
            <div class="d-flex align-items-center flex-wrap gap-2">{{ $actions }}</div>
        </div>
        @endisset
    </div>
    <div class="main-content">
        @include('partials.flash-messages')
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
