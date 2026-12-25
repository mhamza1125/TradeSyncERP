<?php

namespace App\Services\Conversion;

/** A record can't be converted now: a question about it is still open, or the owner chose to leave it out. */
final class Unresolved extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $skipped = false)
    {
        parent::__construct($message);
    }
}
