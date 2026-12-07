<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Whether enrollment in the 2027 group health plan has closed (agency.health_enrollment_closes_at, in the
 * founding cutoff's time zone). Only changes what the enrollment wizard says; nothing is priced or
 * refused by it.
 */
final class HealthEnrollment
{
    public const CLOSED_NOTICE = 'Enrollment for the 2027 group health plan has closed. You can still join now for all other benefits, and a qualifying life event may let you enroll mid-year.';

    public static function closesAt(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) config('agency.health_enrollment_closes_at'), (string) config('agency.founding_cutoff_timezone'));
    }

    public static function closed(?CarbonInterface $at = null): bool
    {
        return ($at ?? now())->gt(self::closesAt());
    }
}
