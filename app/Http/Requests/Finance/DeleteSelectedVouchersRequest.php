<?php

namespace App\Http\Requests\Finance;

use App\Services\Accounting\VoucherCleanup;

/** Only while the testing switch is on, and only for administrators. */
class DeleteSelectedVouchersRequest extends PostSelectedVouchersRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && app(VoucherCleanup::class)->allowedFor($this->user());
    }
}
