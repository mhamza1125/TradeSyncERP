<?php

namespace App\Services\Reports;

/** How a report names its dates. */
final class Period
{
    public static function text(string $from, string $to): string
    {
        return date('d M Y', strtotime($from)).' to '.date('d M Y', strtotime($to));
    }
}
