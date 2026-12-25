<?php

namespace App\Services\Accounting;

use App\Models\Voucher;

/** The document behind a generated voucher (customer receipt, loan, salary payment …). */
interface VoucherSource
{
    /** Before posting, with the voucher locked: re-check that the document still allows it, and rebuild the lines if needed. */
    public function prepare(Voucher $voucher): void;

    public function posted(Voucher $voucher): void;

    /** Refuse, by throwing, when undoing this voucher would leave something else wrong. */
    public function reversing(Voucher $voucher, string $date): void;

    public function reversed(Voucher $voucher, string $date): void;

    public function cancelled(Voucher $voucher): void;
}
