<?php

namespace App\Http\Controllers\Finance;

use App\Exceptions\AccountingException;
use App\Services\Accounting\DocumentWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** "Save & post" (partials/save-buttons): offered when documents of this kind need no second person. */
trait PostsAfterSaving
{
    /** The document is saved either way: if it can't be posted, the user sees why and corrects the draft. */
    private function saved(RedirectResponse $to, Model $document, string $message): RedirectResponse
    {
        $workflow = app(DocumentWorkflow::class);
        if (request()->input('then') !== 'post' || ! $workflow->mayPostDirectly(DocumentWorkflow::typeOf($document), auth()->user())) {
            return $to->with('success', $message);
        }
        try {
            $workflow->approveAndPost($document, auth()->user());
        } catch (AccountingException $e) {
            return $to->with('error', "{$document->documentLabel()} is saved as a draft, but it could not be posted. {$e->getMessage()}");
        }

        return $to->with('success', "{$document->documentLabel()} saved and posted.");
    }
}
