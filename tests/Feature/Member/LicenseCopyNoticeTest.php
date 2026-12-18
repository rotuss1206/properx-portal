<?php

namespace Tests\Feature\Member;

use App\Enums\AgencyStatus;
use App\Enums\LicenseVerification;
use App\Enums\PaymentStatus;
use App\Enums\PersonType;
use App\Enums\VerificationStatus;
use App\Exceptions\CertificateUnavailableException;
use App\Member\AgencyPage;
use App\Member\Overview;
use App\Models\LicenseDocument;
use App\Models\User;
use App\Services\Certificates\CertificateGeneratorService;
use App\Support\LicenseCopy;
use App\Support\LicenseCopyNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * The license copy is optional while enrolling; a licensed person without one is asked for it in
 * the member area until it is on file or staff verified the license.
 */
class LicenseCopyNoticeTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true]);
    }

    private function copy(User $user, VerificationStatus $status = VerificationStatus::Pending, ?string $type = 'resident'): LicenseDocument
    {
        return LicenseDocument::factory()->for($user)->create(['verification_status' => $status, 'document_type' => $type]);
    }

    public function test_the_copy_is_optional_in_the_agency_enrollment_unless_the_rule_is_turned_on(): void
    {
        $this->assertFalse(LicenseCopy::required());
        $this->assertFalse(LicenseCopy::missing(['type' => PersonType::LicensedProducer->value, 'license_file' => '']));

        config(['agency.require_license_copy' => true]);

        $this->assertTrue(LicenseCopy::missing(['type' => PersonType::LicensedProducer->value, 'license_file' => '']));
    }

    public function test_a_member_without_a_license_copy_is_asked_for_it_on_every_page(): void
    {
        $member = $this->member();

        $this->assertTrue($member->memberProfile->needsLicenseCopy());

        foreach (['/member', '/member/profile', '/member/license-documents'] as $page) {
            $this->actingAs($member)->get($page)->assertOk()
                ->assertSee(LicenseCopyNotice::MESSAGE)
                ->assertSee('href="'.route('member.license-documents.upload').'">Upload license', false);
        }

        // The upload page has the form: the notice stays, without its button.
        $this->actingAs($member)->get('/member/license-documents/upload')->assertOk()
            ->assertSee(LicenseCopyNotice::MESSAGE)
            ->assertDontSee('>Upload license<', false);

        $this->actingAs($member)->get('/member')->assertSee('No copy of your license on file.');
    }

    public function test_a_copy_on_file_or_a_verified_license_ends_the_notice(): void
    {
        $withCopy = $this->member();
        $this->copy($withCopy);

        $older = $this->member();
        $this->copy($older, VerificationStatus::Approved, null);

        $verified = $this->member();
        $verified->memberProfile->update(['license_verification' => LicenseVerification::Verified]);

        foreach ([$withCopy, $older, $verified] as $member) {
            $this->assertFalse($member->memberProfile->needsLicenseCopy());
            $this->actingAs($member)->get('/member')->assertOk()
                ->assertDontSee(LicenseCopyNotice::MESSAGE)
                ->assertDontSee('No copy of your license on file.');
        }
    }

    public function test_a_rejected_copy_or_a_supporting_file_does_not_count(): void
    {
        $rejected = $this->member();
        $this->copy($rejected, VerificationStatus::Rejected);

        $supporting = $this->member();
        $this->copy($supporting, VerificationStatus::Pending, 'other');

        foreach ([$rejected, $supporting] as $member) {
            $this->assertTrue($member->memberProfile->needsLicenseCopy());
            $this->actingAs($member)->get('/member')->assertSee(LicenseCopyNotice::MESSAGE);
        }
    }

    public function test_uploading_a_license_ends_the_notice(): void
    {
        $member = $this->member();
        $this->copy($member);

        $this->assertNull(LicenseCopyNotice::for($member->fresh()));
    }

    public function test_agency_producers_are_asked_and_agency_employees_never(): void
    {
        $agency = $this->agency(3, ['status' => AgencyStatus::Active, 'paid_through_at' => today()->addDays(40)]);
        $principal = $agency->principal()->first();
        [$producer, $employee] = $agency->members()->where('user_id', '!=', $principal->id)->get()->map->user->all();
        $employee->memberProfile->update(['person_type' => PersonType::AgencyEmployee]);

        $this->actingAs($producer)->get('/member')->assertOk()
            ->assertSee(LicenseCopyNotice::MESSAGE)
            ->assertSee(route('member.license-documents.upload'), false);

        $this->assertNull(LicenseCopyNotice::for($employee->fresh()));
        $this->actingAs($employee)->get('/member')->assertOk()->assertDontSee(LicenseCopyNotice::MESSAGE);
    }

    public function test_the_principal_sees_who_still_needs_a_copy(): void
    {
        $agency = $this->agency(3, ['status' => AgencyStatus::Active, 'paid_through_at' => today()->addDays(40)]);
        $principal = $agency->principal()->first();
        $others = $agency->members()->where('user_id', '!=', $principal->id)->get();
        $this->copy($principal);
        $this->copy($others[0]->user);

        $page = AgencyPage::for($principal->fresh());
        $people = $page->people();

        $this->assertSame(1, $page->counts($people)['license_copy']);
        $this->assertSame([$others[1]->getKey()], $page->people('license_copy')->pluck('id')->all());

        $this->actingAs($principal)->get('/member/agency')->assertOk()
            ->assertSee('License copy needed (1)')
            ->assertSee('License copy needed</span>', false);
    }

    public function test_the_certificate_waits_for_the_license_copy(): void
    {
        $member = $this->member();
        $profile = $member->memberProfile;
        $reason = CertificateUnavailableException::licenseCopyMissing()->getMessage();

        $certificate = Overview::for($member)->certificate();
        $this->assertFalse($certificate['ready']);
        $this->assertSame($reason, $certificate['reason']);
        $this->assertFalse($certificate['canRenew']);

        $this->actingAs($member)->get('/member/certificate')->assertOk()
            ->assertSee('Certificate unavailable')
            ->assertSee($reason);
        $this->actingAs($member)->get(route('certificates.open', $profile))->assertStatus(422)->assertSee($reason);
        $this->actingAs($member)->postJson(route('member.certificate.png'))->assertStatus(422)->assertJson(['message' => $reason]);
        $this->assertDatabaseCount('certificate_issues', 0);

        // Staff read the same reason, and cannot issue it for the member either.
        $this->expectExceptionMessage($reason);
        app(CertificateGeneratorService::class)->generate($profile);
    }

    public function test_the_certificate_is_ready_with_a_copy_on_file_or_a_verified_license(): void
    {
        $withCopy = $this->member();
        $this->copy($withCopy);

        $verified = $this->member();
        $verified->memberProfile->update(['license_verification' => LicenseVerification::Verified]);

        foreach ([$withCopy, $verified] as $member) {
            $this->assertTrue(Overview::for($member->fresh())->certificate()['ready']);
        }
    }

    public function test_an_agency_employee_gets_the_certificate_without_a_license_copy(): void
    {
        $agency = $this->agency(2, ['status' => AgencyStatus::Active, 'paid_through_at' => today()->addDays(40)]);
        $principal = $agency->principal()->first();
        $person = $agency->members()->where('user_id', '!=', $principal->id)->first();

        $this->assertFalse(Overview::for($person->user)->certificate()['ready']);

        $person->update(['person_type' => PersonType::AgencyEmployee]);

        $this->assertTrue(Overview::for($person->user->fresh())->certificate()['ready']);
    }

    public function test_no_notice_while_the_membership_is_restricted(): void
    {
        $member = $this->member();
        $member->memberProfile->forceFill(['payment_status' => PaymentStatus::Canceled, 'paid_through_at' => today()->subDay()])->save();

        $this->assertNull(LicenseCopyNotice::for($member->fresh()));
    }
}
