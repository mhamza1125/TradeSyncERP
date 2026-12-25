<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\Request;

/** An accounting or payroll rule refused the action. The message is written for the user. */
class AccountingException extends DomainException
{
    public function render(Request $request)
    {
        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $this->getMessage(), 'errors' => []], 422)
            : back()->withInput()->with('error', $this->getMessage());
    }

    /** Handled here: a refused action is not a server fault, so it is not written to the error log. */
    public function report(): void {}
}
