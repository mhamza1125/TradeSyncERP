@extends('index')
@section('title', 'Preview '.$document->documentLabel().' - TradeSyncERP')
@section('content')
@php use App\Services\Accounting\Money; $month = substr($date, 0, 7).'-01'; @endphp
<x-ts.page :title="'Preview: '.$document->documentLabel()" :crumbs="[$document->documentLabel() => $back, 'Preview']" :status="$document->doc_status">
    <x-slot:actions>
        <a class="btn btn-light-brand" href="{{ $back }}">Back</a>
        @unless($problem) @include('partials.document-actions', ['doc' => $document, 'type' => $type, 'preview' => true]) @endunless
    </x-slot:actions>
    @if($problem)
    <div class="alert alert-danger">It can't be posted as it is. {{ $problem }}</div>
    @else
    <div class="alert alert-light border">Nothing has been posted. This is what the books would show if {{ $document->documentLabel() }} were posted now.</div>
    <div class="card"><div class="card-header"><h5 class="card-title">Ledger and trial balance</h5><span class="text-muted fs-12">Balances today, in PKR</span></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>Account</th><th class="text-end">Balance now</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance after</th></tr></thead>
            <tbody>
            @foreach($effects as $e)
                <tr><td>@if(auth()->user()->can('finance-reports.index'))<a href="{{ route('reports.general-ledger', ['ledger_account_id' => $e['account']->id, 'from' => $month, 'drafts' => 1]) }}">{{ $e['account']->label }}</a>@else{{ $e['account']->label }}@endif</td>
                    <td class="text-end">{{ Money::drCr($e['before']) }}</td><td class="text-end">{{ Money::isZero($e['debit']) ? '' : Money::format($e['debit']) }}</td>
                    <td class="text-end">{{ Money::isZero($e['credit']) ? '' : Money::format($e['credit']) }}</td><td class="text-end fw-bold">{{ Money::drCr($e['after']) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr class="fw-bold"><td colspan="2">Total</td><td class="text-end">@money(Money::sum($effects->pluck('debit')))</td><td class="text-end">@money(Money::sum($effects->pluck('credit')))</td><td></td></tr></tfoot>
        </table></div></div></div>
    <div class="card"><div class="card-header"><h5 class="card-title">Day book, {{ date('d M Y', strtotime($date)) }}</h5></div>
        <div class="card-body"><div class="row g-3">
            <div class="col-6 col-md-3"><span class="text-muted d-block">Money in</span>PKR @money($in)</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Money out</span>PKR @money($out)</div>
        </div></div></div>
    <div class="card"><div class="card-header"><h5 class="card-title">Journal entry</h5></div><div class="card-body p-0">@include('finance.journals._lines', ['lines' => $lines, 'names' => $names])</div></div>
    @endif
    @can('finance-reports.index')
    <p class="text-muted">See the full reports with every draft included:
        <a href="{{ route('reports.trial-balance', ['drafts' => 1]) }}">Trial balance</a> ·
        <a href="{{ route('reports.day-book', ['from' => $date, 'to' => $date, 'drafts' => 1]) }}">Day book</a></p>
    @endcan
</x-ts.page>
@endsection
