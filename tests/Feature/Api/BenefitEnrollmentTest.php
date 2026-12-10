<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\BenefitEnrollment;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use App\Partner\PartnerResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * POST /api/intake/benefit-enrollment: my-benefits.net reports that an email enrolled in group
 * health (nothing else), and the partner area counts the partner's members among them.
 */
class BenefitEnrollmentTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const SECRET = 'test-benefits-secret';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->apiService();
        config([
            'portal.intake.enabled' => true,
            'portal.intake.secret' => 'the-properx-org-secret',
            'portal.intake.benefits_secret' => self::SECRET,
            'portal.partner_area.health_enrollment' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload, string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = now()->getTimestamp();

        return $this->call('POST', '/api/intake/benefit-enrollment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        ], $body);
    }

    public function test_an_enrollment_is_recorded_once_without_keeping_the_email(): void
    {
        $payload = ['entry_id' => '77', 'email' => 'Maria.Alvarez@example.test', 'benefit' => 'health'];

        $this->send($payload)->assertOk()->assertExactJson(['outcome' => 'recorded']);
        $this->send(['entry_id' => '78'] + $payload)->assertOk()->assertExactJson(['outcome' => 'duplicate']);

        $enrollment = BenefitEnrollment::sole();

        $this->assertSame('health', $enrollment->benefit);
        $this->assertSame(PartnerOptIn::emailIndex('maria.alvarez@example.test'), $enrollment->email_index);
        $this->assertStringNotContainsStringIgnoringCase('maria.alvarez@example.test', json_encode($enrollment->getAttributes()));

        $audit = AuditLog::where('action', 'benefit_enrollment_recorded')->sole();
        $this->assertSame($this->apiService()->id, $audit->user_id);
        $this->assertSame(['benefit' => 'health', 'entry_id' => '77'], $audit->details);
    }

    public function test_it_takes_its_own_secret_only(): void
    {
        $payload = ['email' => 'maria@example.test', 'benefit' => 'health'];

        // The secret of properx.org does not open this door.
        $this->send($payload, 'the-properx-org-secret')->assertUnauthorized();
        $this->assertSame(0, BenefitEnrollment::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration_refused']);
    }

    public function test_it_is_off_without_a_secret_and_refuses_other_benefits(): void
    {
        $this->send(['email' => 'maria@example.test', 'benefit' => 'pet'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Validation failed.', 'fields' => ['benefit']]);

        config(['portal.intake.benefits_secret' => null]);

        $this->send(['email' => 'maria@example.test', 'benefit' => 'health'], '')->assertNotFound();
    }

    public function test_the_partner_counts_its_members_who_enrolled_and_nobody_else(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');

        $partner = PartnerCode::factory()->create(['code' => 'BOOST']);

        $maria = $this->member()->memberProfile;
        $maria->update(['first_name' => 'Maria', 'last_name' => 'Alvarez']);
        $maria->user->update(['email' => 'maria@example.test']);
        $maria->creditPartner($partner);

        $tom = $this->member()->memberProfile;
        $tom->user->update(['email' => 'tom@example.test']);
        $tom->creditPartner($partner);

        // Maria enrolled in October, a member of nobody's partner in November, Tom not at all.
        $this->send(['email' => 'MARIA@example.test', 'benefit' => 'health', 'enrolled_at' => '2026-10-12T15:00:00Z'])->assertOk();
        $this->send(['email' => 'stranger@example.test', 'benefit' => 'health'])->assertOk();

        $results = PartnerResults::for($partner);

        // One member enrolled: the partner must not be able to tell who, so never "1".
        $this->assertSame(['total' => 'Fewer than 5'], $results->counts['enrolled']);
        $this->assertArrayNotHasKey('enrolled', $results->months['2026-11']);

        config(['portal.partner_area.health_enrollment_min_count' => 1]);
        $this->assertSame('Fewer than 2', PartnerResults::enrolledLabel(1));
        config(['portal.partner_area.health_enrollment_min_count' => 5]);
        $this->assertSame(['Fewer than 5', 'Fewer than 5', '5', '1,200'], array_map(PartnerResults::enrolledLabel(...), [0, 4, 5, 1200]));
        // No month of its own for an enrollment: months could be subtracted from each other.
        $this->assertArrayNotHasKey('2026-10', $results->months);

        config(['portal.partner_area.health_enrollment' => false]);

        $this->assertSame(['total' => 'Fewer than 5'], PartnerResults::for($partner)->counts['enrolled']);
    }
}
