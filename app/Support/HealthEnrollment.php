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

    /**
     * What a partner reads about the plan's enrollment while its members' enrollments are not
     * counted: open until the closing date, and by qualifying life event after it.
     *
     * @return array{status: string, note: string}
     */
    public static function forPartners(?CarbonInterface $at = null): array
    {
        $closes = self::closesAt()->format('F j, Y');
        $lifeEvent = 'a qualifying life event, such as losing other coverage';

        return self::closed($at)
            ? ['status' => 'Open enrollment ended', 'note' => "Open enrollment ended {$closes}. Coverage starts January 1, 2027. Members can still enroll after {$lifeEvent}."]
            : ['status' => 'Open now', 'note' => "Open enrollment runs through {$closes}. Coverage starts January 1, 2027. After that, members can enroll with {$lifeEvent}."];
    }

    public static function closed(?CarbonInterface $at = null): bool
    {
        return ($at ?? now())->gt(self::closesAt());
    }
}
