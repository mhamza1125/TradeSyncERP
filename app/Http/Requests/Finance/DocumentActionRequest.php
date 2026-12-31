<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\DocumentWorkflow;

/** Approve, post, cancel or reverse a document. The permission depends on the document type and the action. */
class DocumentActionRequest extends PermissionRequest
{
    public static function permissionFor(string $type, string $action): string
    {
        $prefix = DocumentWorkflow::DOCUMENTS[$type]['permission'] ?? abort(404);

        return $prefix.'.'.match ($action) {
            'approve', 'unapprove' => 'approve',
            // With approval switched off, posting a draft needs no approver.
            'approve-post' => app(DocumentWorkflow::class)->needsApproval($type) ? 'approve' : 'post',
            'cancel' => 'edit',
            default => $action,
        };
    }

    protected function permission(): string
    {
        return self::permissionFor($this->route('type'), $this->route('action'));
    }

    public function authorize(): bool
    {
        $type = $this->route('type');

        return parent::authorize() && ($this->route('action') !== 'approve-post' || $this->user()->can(self::permissionFor($type, 'post')));
    }

    public function rules(): array
    {
        return match ($this->route('action')) {
            'cancel' => ['reason' => self::reason()],
            'reverse' => ['reason' => self::reason(), 'date' => ['required', 'date_format:Y-m-d']],
            default => [],
        };
    }
}
