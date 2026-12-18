<?php

namespace App\Enums;

/**
 * Agency employees have no NPN and can join only through an agency enrollment; they can be added only
 * while config agency.employees_enabled is on (offered()).
 */
enum PersonType: string
{
    case LicensedProducer = 'licensed_producer';
    case AgencyEmployee = 'agency_employee';

    /**
     * Whether agencies can add agency employees now (config agency.employees_enabled).
     */
    public static function employeesEnabled(): bool
    {
        return (bool) config('agency.employees_enabled');
    }

    /**
     * The types that can be added to an agency now: licensed producers only while agency employees
     * are switched off.
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        return self::employeesEnabled() ? self::cases() : [self::LicensedProducer];
    }

    /**
     * The types that can be added now, as value => label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::offered())->mapWithKeys(fn (self $type) => [$type->value => $type->label()])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::LicensedProducer => 'Licensed producer',
            self::AgencyEmployee => 'Agency employee',
        };
    }
}
