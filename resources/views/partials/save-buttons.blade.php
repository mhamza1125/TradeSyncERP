{{-- Save buttons of a document form. Variables: $type (DocumentWorkflow::DOCUMENTS key of what gets posted), $cancel (URL).
     Optional: $draftLabel, $class.
     "Save as draft" comes first, so pressing Enter in a field never posts anything. --}}
@php $workflow = app(\App\Services\Accounting\DocumentWorkflow::class); $direct = $workflow->mayPostDirectly($type, auth()->user()); @endphp
<div class="d-flex flex-wrap align-items-center gap-2 {{ $class ?? 'mb-4' }}">
    <button type="submit" @class(['btn', 'btn-light-brand' => $direct, 'btn-primary' => ! $direct])>{{ $draftLabel ?? 'Save as draft' }}</button>
    @if($direct)<button type="submit" name="then" value="post" class="btn btn-primary">Save &amp; post</button>@endif
    @isset($cancel)<a class="btn btn-link" href="{{ $cancel }}">Cancel</a>@endisset
    <span class="text-muted fs-12">{{ match (true) { $direct => 'A draft is not in the ledger or reports until it is posted.', $workflow->needsApproval($type) => 'It reaches the ledger after a second person approves and posts it.', default => 'It reaches the ledger after someone with the permission posts it.' } }}</span>
</div>
