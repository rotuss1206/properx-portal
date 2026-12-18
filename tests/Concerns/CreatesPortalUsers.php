<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Agency;
use App\Models\LicenseDocument;
use App\Models\MemberProfile;
use App\Models\PartnerCode;
use App\Models\User;
use App\Services\ReferenceData;
use Database\Seeders\RolesAndPermissionsSeeder;

trait CreatesPortalUsers
{
    /**
     * Members come with a copy of their license on file (waiting for review), as the certificate
     * asks for; without it they are the members the "license copy needed" notice is for.
     */
    protected bool $licenseCopyOnFile = false;

    protected function seedRoles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    /**
     * Staff user with confirmed 2FA unless $withTwoFactor is false.
     */
    protected function staff(Role $role, bool $withTwoFactor = true): User
    {
        $factory = User::factory();

        if ($withTwoFactor) {
            $factory = $factory->withTwoFactor();
        }

        return $factory->create()->assignRole($role->value);
    }

    /**
     * Member with confirmed 2FA (mandatory for every Nova user) unless $withTwoFactor is false.
     */
    protected function member(string $licenseState = 'active', bool $withTwoFactor = true): User
    {
        $factory = $withTwoFactor ? User::factory()->withTwoFactor() : User::factory();
        $user = $factory->create()->assignRole(Role::Member->value);

        MemberProfile::factory()->{$licenseState}()->for($user)->create();

        if ($this->licenseCopyOnFile) {
            LicenseDocument::factory()->pending()->for($user)->create(['document_type' => 'resident']);
        }

        return $user->load('memberProfile');
    }

    /**
     * A partner login (role Partner) of $partner, a new partner when none is given, with
     * confirmed 2FA unless $withTwoFactor is false.
     */
    protected function partnerLogin(?PartnerCode $partner = null, bool $withTwoFactor = true): User
    {
        $factory = $withTwoFactor ? User::factory()->withTwoFactor() : User::factory();
        $user = $factory->create()->assignRole(Role::Partner->value);

        $user->partnerCode()->associate($partner ?? PartnerCode::factory()->create())->save();

        return $user->load('partnerCode');
    }

    /**
     * Agency of $people members; the first one is the principal.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function agency(int $people = 2, array $attributes = []): Agency
    {
        $agency = Agency::factory()->create($attributes);
        $agency->update(['principal_user_id' => $this->member()->id]);

        for ($person = 2; $person <= $people; $person++) {
            $this->member()->memberProfile->update(['agency_id' => $agency->id]);
        }

        return $agency->refresh();
    }

    /**
     * The API Service system account, created by the seed_reference_data migration.
     */
    protected function apiService(): User
    {
        return app(ReferenceData::class)->ensureServiceAccount();
    }
}
