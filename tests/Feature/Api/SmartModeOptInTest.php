<?php

namespace Tests\Feature\Api;

use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * POST /api/webhooks/smartmode/opt-in: SmartMode CRM posts an opt-in with a shared secret in a
 * header; it becomes the same row as an opt-in reported by properx.org.
 */
class SmartModeOptInTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const SECRET = 'test-smartmode-secret';

    private const URL = '/api/webhooks/smartmode/opt-in';

    private PartnerCode $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->apiService();
        config(['portal.smartmode.secret' => self::SECRET]);

        $this->partner = PartnerCode::factory()->create(['code' => 'BOOST']);
    }

    public function test_an_opt_in_is_recorded_from_json_with_a_bearer_secret(): void
    {
        $this->withToken(self::SECRET)->postJson(self::URL, [
            'id' => 'c_9001',
            'partner_code' => 'boost',
            'email' => 'Maria.Alvarez@example.test',
            'first_name' => 'Maria',
            'last_name' => 'Alvarez',
            'created_at' => '2026-10-05T15:00:00Z',
        ])->assertOk()->assertExactJson(['outcome' => 'recorded']);

        $optIn = PartnerOptIn::sole();

        $this->assertSame($this->partner->id, $optIn->partner_code_id);
        $this->assertSame('Alvarez', $optIn->last_name);
        $this->assertSame('c_9001', $optIn->entry_id);
        $this->assertSame('2026-10-05', $optIn->opted_in_at->toDateString());
        $this->assertSame(PartnerOptIn::emailIndex('maria.alvarez@example.test'), $optIn->email_index);
    }

    public function test_form_fields_a_nested_contact_and_a_single_name_are_understood(): void
    {
        $this->withHeaders(['X-Webhook-Secret' => self::SECRET, 'Accept' => 'application/json'])->post(self::URL, [
            'partner' => 'BOOST',
            'contact' => ['email' => 'tom@example.test', 'name' => 'Tom J. Brennan'],
        ])->assertOk()->assertExactJson(['outcome' => 'recorded']);

        $optIn = PartnerOptIn::sole();

        $this->assertSame('Tom J.', $optIn->first_name);
        $this->assertSame('Brennan', $optIn->last_name);

        // The same person again, as properx.org would report it: still one row.
        $this->withToken(self::SECRET)->postJson(self::URL, ['partner_code' => 'BOOST', 'email' => 'TOM@example.test', 'first_name' => 'Tom', 'last_name' => 'Brennan'])
            ->assertOk()->assertExactJson(['outcome' => 'duplicate']);
    }

    public function test_a_wrong_or_missing_secret_is_refused_and_a_secret_in_the_address_does_not_count(): void
    {
        $payload = ['partner_code' => 'BOOST', 'email' => 'maria@example.test', 'first_name' => 'Maria', 'last_name' => 'Alvarez'];

        $this->postJson(self::URL, $payload)->assertUnauthorized();
        $this->withToken('wrong')->postJson(self::URL, $payload)->assertUnauthorized();
        $this->postJson(self::URL.'?secret='.self::SECRET, $payload)->assertUnauthorized();

        $this->assertSame(0, PartnerOptIn::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration_refused']);
    }

    public function test_missing_fields_are_named_and_an_unknown_partner_is_answered(): void
    {
        $this->withToken(self::SECRET)->postJson(self::URL, ['partner_code' => 'BOOST', 'first_name' => 'Maria'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Validation failed.', 'fields' => ['email']]);

        $this->withToken(self::SECRET)->postJson(self::URL, ['partner_code' => 'NOBODY', 'email' => 'maria@example.test', 'last_name' => 'Alvarez'])
            ->assertOk()->assertExactJson(['outcome' => 'unknown_partner']);
    }

    public function test_it_is_off_without_a_secret(): void
    {
        config(['portal.smartmode.secret' => null]);

        $this->withToken(self::SECRET)->postJson(self::URL, ['partner_code' => 'BOOST'])->assertNotFound();
    }
}
