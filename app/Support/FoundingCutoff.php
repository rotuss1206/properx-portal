<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * When the standard rates start (agency.founding_cutoff, in its time zone), for the words around a price:
 * "$179 from Jan 1". Which rate applies is still AgencyPricingService::rateTypeFor().
 */
final class FoundingCutoff
{
    public static function at(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) config('agency.founding_cutoff'), (string) config('agency.founding_cutoff_timezone'));
    }

    /** "Jan 1": the first day of the standard rates. */
    public static function shortDate(): string
    {
        return self::at()->format('M j');
    }
}
