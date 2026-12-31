{{-- Workflow buttons of one document. Variables: $doc, $type (key of DocumentWorkflow::DOCUMENTS), $preview (true on the preview page itself) --}}
@php
    $workflow = app(\App\Services\Accounting\DocumentWorkflow::class);
    $can = fn (string $a) => auth()->user()->can(\App\Http\Requests\Finance\DocumentActionRequest::permissionFor($type, $a));
    $url = fn (string $a) => route('documents.action', [$type, $doc->id, $a]);
    $direct = ! $workflow->needsApproval($type);
    $mayApprove = ! $direct && $doc->isDraft() && $can('approve') && $workflow->canApprove($doc, auth()->user());
@endphp
@if(in_array($doc->doc_status, ['Draft', 'Approved'], true) && empty($preview))
    <a class="btn btn-light-brand" href="{{ route('documents.preview', [$type, $doc->id]) }}"><i class="feather-eye me-2"></i>Preview posting</a>
@endif
@if($doc->isDraft() && $direct && $can('post'))
    <form method="POST" action="{{ $url('approve-post') }}" data-once>@csrf<button class="btn btn-primary">Post</button></form>
@elseif($mayApprove)
    <form method="POST" action="{{ $url('approve') }}" data-once>@csrf<button class="btn btn-light-brand">Approve</button></form>
    @if($can('post'))<form method="POST" action="{{ $url('approve-post') }}" data-once>@csrf<button class="btn btn-primary">Approve &amp; post</button></form>@endif
@elseif($doc->isDraft())
    <span class="text-muted fs-12">{{ $direct ? 'Waiting to be posted' : 'Waiting for approval'.($can('approve') ? ' by a second person' : '') }}</span>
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
