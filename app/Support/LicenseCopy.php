<?php

namespace App\Support;

use App\Enums\PersonType;

/**
 * The license copy (PDF, JPG or PNG, up to 10 MB) of an agency's licensed producers, in the
 * enrollment, Activate and "Add people". Optional since December 2026 (the client's decision): someone
 * enrolled without one is asked for it in the member area (LicenseCopyNotice). The one place the rule
 * lives: AGENCY_REQUIRE_LICENSE_COPY=true asks for every producer's copy before the agency pays again.
 */
final class LicenseCopy
{
    public const NEEDED = 'License copy needed';

    public static function required(): bool
    {
        return (bool) config('agency.require_license_copy');
    }

    /**
     * Whether this person (a PeopleForm row, or the principal's answers with type) still needs a copy.
     *
     * @param  array<string, mixed>  $person
     */
    public static function missing(array $person): bool
    {
        return self::required()
            && ($person['type'] ?? PersonType::LicensedProducer->value) === PersonType::LicensedProducer->value
            && trim((string) ($person['license_file'] ?? '')) === '';
    }
}
