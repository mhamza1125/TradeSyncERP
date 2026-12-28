@extends('index')
@section('title', 'Reports - TradeSyncERP')
@section('content')
<x-ts.page title="Reports" :crumbs="['Reports']">
    <div class="row g-3">
        @foreach($groups as [$title, $icon, $about, $reports])
        <div class="col-md-6 col-xl-3">
            <div class="card h-100 mb-0"><div class="card-body">
                <h6 class="mb-1"><i class="{{ $icon }} me-2 text-muted" aria-hidden="true"></i>{{ $title }}</h6>
                <p class="text-muted fs-12 mb-2">{{ $about }}</p>
                <ul class="list-unstyled mb-0">
                    @foreach($reports as $key => $label)
                    <li class="py-1 border-top"><a href="{{ route("reports.{$key}") }}">{{ $label }}</a></li>
                    @endforeach
                    @if($loop->index === 1 && $journals)<li class="py-1 border-top"><a href="{{ route('journals.index') }}">Journal entries</a> <span class="text-muted fs-12">(open, reverse)</span></li>@endif
                </ul>
            </div></div>
        </div>
        @endforeach
    </div>
    @if($old)
    <p class="text-muted fs-12 mt-3 mb-0"><i class="feather-archive me-1" aria-hidden="true"></i>Records from before double-entry (read-only):
        @foreach($old as $route => $label)<a href="{{ route($route) }}">{{ $label }}</a>@unless($loop->last) · @endunless @endforeach
    </p>
    @endif
</x-ts.page>
@endsection
