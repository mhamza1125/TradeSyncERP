<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\DocumentActionRequest;
use App\Services\Accounting\DocumentWorkflow;
use Illuminate\Http\Request;

/** Approve, return to draft, post, cancel and reverse, for every document type in DocumentWorkflow::DOCUMENTS. */
class DocumentActionController extends Controller
{
    public function __construct()
    {
        // Same check as the request, but before validation: no permission means 403, not form errors.
        $this->middleware(function (Request $request, $next) {
            abort_unless($request->user()->can(DocumentActionRequest::permissionFor($request->route('type'), $request->route('action'))), 403);

            return $next($request);
        });
    }

    public function __invoke(DocumentActionRequest $request, DocumentWorkflow $workflow, string $type, int $id, string $action)
    {
        $document = DocumentWorkflow::DOCUMENTS[$type]['model']::query()->findOrFail($id);
        abort_unless(! method_exists($document, 'visibleTo') || $document->visibleTo($request->user()), 403);
        $user = $request->user();

        match ($action) {
            'approve' => $workflow->approve($document, $user),
            'approve-post' => $workflow->approveAndPost($document, $user),
            'unapprove' => $workflow->unapprove($document),
            'post' => $workflow->post($document, $user),
            'cancel' => $workflow->cancel($document, $user, $request->validated('reason')),
            'reverse' => $workflow->reverse($document, $user, $request->validated('date'), $request->validated('reason')),
        };

        return back()->with('success', $document->documentLabel().' '.match ($action) {
            'approve' => 'approved.', 'unapprove' => 'returned to draft.', 'cancel' => 'cancelled.', 'reverse' => 'reversed.', default => 'posted.',
        });
    }
}
