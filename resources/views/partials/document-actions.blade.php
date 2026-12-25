{{-- Workflow buttons of one document. Variables: $doc, $type (key of DocumentWorkflow::DOCUMENTS) --}}
@php
    $can = fn (string $a) => auth()->user()->can(\App\Http\Requests\Finance\DocumentActionRequest::permissionFor($type, $a));
    $url = fn (string $a) => route('documents.action', [$type, $doc->id, $a]);
    $mayApprove = $doc->isDraft() && $can('approve') && app(\App\Services\Accounting\DocumentWorkflow::class)->canApprove($doc, auth()->user());
@endphp
@if($mayApprove)
    <form method="POST" action="{{ $url('approve') }}" data-once>@csrf<button class="btn btn-light-brand">Approve</button></form>
    @if($can('post'))<form method="POST" action="{{ $url('approve-post') }}" data-once>@csrf<button class="btn btn-primary">Approve &amp; post</button></form>@endif
@elseif($doc->isDraft())
    <span class="text-muted fs-12">Waiting for approval{{ $can('approve') ? ' by a second person' : '' }}</span>
@endif
@if($doc->doc_status === 'Approved')
    @if($can('approve'))<form method="POST" action="{{ $url('unapprove') }}" data-once>@csrf<button class="btn btn-light-brand">Return to draft</button></form>@endif
    @if($can('post'))<form method="POST" action="{{ $url('post') }}" data-once>@csrf<button class="btn btn-primary">Post</button></form>@endif
@endif
@if(in_array($doc->doc_status, ['Draft', 'Approved'], true) && $can('cancel'))
    <button type="button" class="btn btn-outline-danger" data-reason-action="{{ $url('cancel') }}" data-reason-title="Cancel {{ $doc->documentLabel() }}" data-reason-help="Nothing has been posted. The document is kept, marked Cancelled.">Cancel</button>
@endif
@if($doc->isPosted() && $can('reverse'))
    <button type="button" class="btn btn-outline-danger" data-reason-action="{{ $url('reverse') }}" data-reason-date="{{ app(\App\Services\Accounting\AccountingSettings::class)->today() }}" data-reason-title="Reverse {{ $doc->documentLabel() }}" data-reason-help="An equal and opposite entry is posted on the date below. The original stays as it is.">Reverse</button>
@endif
