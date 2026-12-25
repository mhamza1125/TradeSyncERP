{{-- $transaction: the old transaction behind this read-only page. --}}
@php $converted = $transaction?->convertedVoucher(); @endphp
<div class="alert alert-info">Old record, kept to read.
    @if($converted) It is in the new books as @can('vouchers.index')<a href="{{ route('vouchers.show', $converted) }}">{{ $converted->number }}</a>@else{{ $converted->number }}@endcan.
    @else It is not in the new books yet.
    @endif
</div>
