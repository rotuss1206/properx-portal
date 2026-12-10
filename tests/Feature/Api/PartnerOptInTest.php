<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * POST /api/intake/partner-opt-in: "Yes, keep me in the loop" on a partner's page on properx.org
 * becomes an opt-in the partner sees (name and month; the email as a blind index only).
 */
class PartnerOptInTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const SECRET = 'test-intake-secret';

    private PartnerCode $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->apiService();
        config(['portal.intake.enabled' => true, 'portal.intake.secret' => self::SECRET]);

        $this->partner = PartnerCode::factory()->create(['code' => 'BOOST']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'entry_id' => '501',
            'partner_code' => 'boost',
            'email' => 'Maria.Alvarez@example.test',
            'first_name' => 'Maria',
            'last_name' => 'Alvarez',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>|string  $payload
     */
    private function send(array|string $payload, ?int $timestamp = null, string $secret = self::SECRET): TestResponse
    {
        $body = is_string($payload) ? $payload : json_encode($payload);
        $timestamp ??= now()->getTimestamp();

        return $this->call('POST', '/api/intake/partner-opt-in', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        ], $body);
    }

    public function test_an_opt_in_is_recorded_for_the_partner_without_keeping_the_email(): void
    {
        $this->send($this->payload())->assertOk()->assertExactJson(['outcome' => 'recorded']);

        $optIn = PartnerOptIn::sole();

        $this->assertSame($this->partner->id, $optIn->partner_code_id);
        $this->assertSame('Maria', $optIn->first_name);
        $this->assertSame('Alvarez', $optIn->last_name);
        $this->assertSame(PartnerOptIn::emailIndex('maria.alvarez@example.test'), $optIn->email_index);
        $this->assertStringNotContainsStringIgnoringCase('maria.alvarez@example.test', json_encode($optIn->getAttributes()));

        $audit = AuditLog::where('action', 'partner_opt_in_recorded')->sole();
        $this->assertSame($this->apiService()->id, $audit->user_id);
        $this->assertSame(['partner_code' => 'BOOST', 'entry_id' => '501'], $audit->details);
    }

    public function test_the_same_person_counts_once_per_partner(): void
    {
        $this->send($this->payload())->assertOk()->assertJsonPath('outcome', 'recorded');
        $this->send($this->payload())->assertOk()->assertJsonPath('outcome', 'duplicate');
        $this->send($this->payload(['entry_id' => '503', 'email' => 'MARIA.alvarez@example.test']))->assertOk()->assertJsonPath('outcome', 'duplicate');

        $this->assertSame(1, PartnerOptIn::count());

        // The same person with another partner is that partner's opt-in too.
        PartnerCode::factory()->create(['code' => 'ACME']);
        $this->send($this->payload(['entry_id' => '504', 'partner_code' => 'ACME']))->assertOk()->assertJsonPath('outcome', 'recorded');

        $this->assertSame(2, PartnerOptIn::count());
    }

    public function test_the_month_comes_from_the_site_but_never_from_the_future(): void
    {
        $this->send($this->payload(['opted_in_at' => '2026-10-05T14:00:00Z']))->assertOk();
        $this->assertSame('2026-10-05', PartnerOptIn::sole()->opted_in_at->toDateString());

        $this->send($this->payload(['entry_id' => '502', 'email' => 'tom@example.test', 'opted_in_at' => now()->addYear()->toIso8601String()]))->assertOk();
        $this->assertTrue(PartnerOptIn::latest('id')->first()->opted_in_at->lessThanOrEqualTo(now()));
    }

    public function test_a_code_that_is_no_partner_is_answered_and_not_stored(): void
    {
        $this->send($this->payload(['partner_code' => 'NOBODY']))->assertOk()->assertExactJson(['outcome' => 'unknown_partner']);

        $this->assertSame(0, PartnerOptIn::count());
    }

    public function test_a_paused_partner_still_gets_its_opt_ins(): void
    {
        $this->partner->update(['active' => false]);

        $this->send($this->payload())->assertOk()->assertJsonPath('outcome', 'recorded');
    }

    public function test_missing_fields_are_named_and_nothing_is_stored(): void
    {
        $this->send($this->payload(['email' => 'not-an-email', 'last_name' => '']))
            ->assertUnprocessable()
            ->assertJsonPath('fields', ['email', 'last_name']);

        $this->send('not json')->assertUnprocessable();

        $this->assertSame(0, PartnerOptIn::count());
    }

    public function test_a_wrong_signature_an_old_timestamp_and_a_closed_intake_are_refused(): void
    {
        $this->send($this->payload(), secret: 'wrong')->assertUnauthorized();
        $this->send($this->payload(), timestamp: now()->subMinutes(10)->getTimestamp())->assertUnauthorized();

        config(['portal.intake.enabled' => false]);
        $this->send($this->payload())->assertNotFound();

        $this->assertSame(0, PartnerOptIn::count());
    }
}
