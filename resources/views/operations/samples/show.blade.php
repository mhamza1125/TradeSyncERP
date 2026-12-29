@extends('index')

@section('title', 'Sample: ' . $sample->sample_code . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$sample->sample_code" :status="$sample->computedStatus()" :crumbs="['Samples' => route('samples.index'), $sample->sample_code]">
    <x-slot:actions>
        @can('samples.edit')
        <a href="{{ route('samples.edit', $sample) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('samples.export-pdf', $sample) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @can('samples.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('samples.destroy', $sample) }}" method="POST" onsubmit="return confirm('Delete this sample?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete sample</button>
                </form></li>
                @endcan
            </ul>
        </div>
    </x-slot:actions>

    @php
        $galleryImages = $sample->attachments->where('attachment_type', 'gallery');
        $documents     = $sample->attachments->where('attachment_type', 'document');
        $totalQty      = $sample->variations->sum('quantity');
    @endphp

    <div class="row">
        <div class="col-xl-8">
            <div class="card stretch stretch-full"><div class="card-body">
                <x-ts.facts :wide="['Remarks']" :items="[
                    'Product name' => $sample->product_name,
                    'Article / style no' => $sample->article,
                    'Customer' => $sample->customer?->display_name,
                    'Brand' => $sample->customer?->brand,
                    'Category' => $sample->category?->category_name,
                    'Total quantity' => $totalQty,
                    'Receive date' => \Carbon\Carbon::parse($sample->receive_date)->format('d M Y'),
                    'Sample reference' => $sample->sample_reference,
                    'Company stripe no' => $sample->company_stripe_number,
                    'Customer stripe no' => $sample->customer_stripe_number,
                    'Alert days' => $sample->alert_days,
                    'Remarks' => $sample->remarks,
                ]" />
            </div></div>
        </div>
        <div class="col-xl-4">
            <div class="card stretch stretch-full">
                <div class="card-header"><h5 class="card-title">Images and documents</h5></div>
                <div class="card-body">
                    @if($sample->main_image)
                        <a href="{{ Storage::url($sample->main_image) }}" target="_blank">
                            <img src="{{ Storage::url($sample->main_image) }}" alt="{{ $sample->sample_code }}" class="img-fluid rounded border mb-3" style="max-height:220px;object-fit:cover;width:100%;">
                        </a>
                    @endif
                    @if($galleryImages->count())
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @foreach($galleryImages as $img)
                            <a href="{{ Storage::url($img->file_path) }}" target="_blank">
                                <img src="{{ Storage::url($img->file_path) }}" alt="{{ $img->title }}" class="img-thumbnail" style="max-height:80px;">
                            </a>
                            @endforeach
                        </div>
                    @endif
                    @if($documents->count())
                        <ul class="list-unstyled mb-0">
                            @foreach($documents as $doc)
                            <li class="d-flex align-items-center gap-2 mb-2">
                                <i class="feather-file text-muted"></i>
                                <a href="{{ Storage::url($doc->file_path) }}" target="_blank">{{ $doc->title }}</a>
                                <small class="text-muted">{{ $doc->humanFileSize() }}</small>
                            </li>
                            @endforeach
                        </ul>
                    @endif
                    @if(! $sample->main_image && ! $galleryImages->count() && ! $documents->count())
                        <p class="text-muted mb-0">No images or documents.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Color / size breakdown</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th style="width:48px">#</th><th>Color</th><th>Size</th><th class="text-end" style="width:120px">Qty</th></tr></thead>
                <tbody>
                @forelse($sample->variations as $i => $v)
                    <tr>
                        <td class="text-muted">{{ $i + 1 }}</td>
                        <td>{{ optional($v->color)->name ?? '—' }}</td>
                        <td>{{ optional($v->size)->name ?? '—' }}</td>
                        <td class="text-end fw-semibold">{{ $v->quantity }}</td>
                    </tr>
                @empty
                    <x-ts.empty :cols="4" text="No variations." />
                @endforelse
                </tbody>
                @if($sample->variations->count())
                <tfoot><tr><td colspan="3" class="fw-bold text-end">Total</td><td class="fw-bold text-end">{{ $totalQty }}</td></tr></tfoot>
                @endif
            </table>
        </div></div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">Movement history ({{ $sample->movements->count() }})</h5>
            @can('sample-movements.index')
            <a href="{{ route('samples.movements.index', $sample) }}" class="btn btn-sm btn-light-brand">View all</a>
            @endcan
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Issue date</th><th>Assigned to</th><th>Expected return</th><th>Status</th><th>Remarks</th><th class="text-end"></th></tr></thead>
                <tbody>
                @forelse($sample->movements->take(5) as $m)
                    <tr>
                        <td>{{ $m->issue_date->format('d M Y') }}</td>
                        <td>{{ $m->assigned_to_type }}</td>
                        <td>{{ $m->expected_return_date?->format('d M Y') ?? '—' }}</td>
                        <td><x-status-chip :status="$m->status" /></td>
                        <td class="text-muted">{{ Str::limit($m->remarks, 40) ?: '—' }}</td>
                        <td class="text-end">
                            @can('sample-movements.index')
                            <a href="{{ route('movements.show', $m) }}" class="text-primary" title="View"><i class="feather-eye"></i></a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-ts.empty :cols="6" text="No movements recorded for this sample." />
                @endforelse
                </tbody>
            </table>
        </div></div>
        @if($sample->movements->count() > 5)
        <div class="card-footer text-center"><a href="{{ route('samples.movements.index', $sample) }}" class="small">View all {{ $sample->movements->count() }} movements &rarr;</a></div>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">Inspection history ({{ $sample->inspections->count() }})</h5>
            @can('inspections.index')
            <a href="{{ route('inspections.index') }}" class="btn btn-sm btn-light-brand">View all</a>
            @endcan
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Report #</th><th>Date</th><th class="text-end">Runs</th><th>Status</th><th class="text-end"></th></tr></thead>
                <tbody>
                @forelse($sample->inspections->take(5) as $ins)
                    <tr>
                        <td class="fw-semibold">{{ $ins->report_number }}</td>
                        <td>{{ $ins->inspection_date->format('d M Y') }}</td>
                        <td class="text-end">{{ $ins->runs->count() }}</td>
                        <td><x-status-chip :status="$ins->overall_status" /></td>
                        <td class="text-end">
                            @can('inspections.index')
                            <a href="{{ route('inspections.show', $ins) }}" class="text-primary" title="View"><i class="feather-eye"></i></a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-ts.empty :cols="5" text="No inspections recorded for this sample." />
                @endforelse
                </tbody>
            </table>
        </div></div>
        @if($sample->inspections->count() > 5)
        <div class="card-footer text-center"><a href="{{ route('inspections.index') }}" class="small">View all {{ $sample->inspections->count() }} inspections &rarr;</a></div>
        @endif
    </div>
</x-ts.page>
@endsection
