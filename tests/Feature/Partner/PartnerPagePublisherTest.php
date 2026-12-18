<?php

namespace Tests\Feature\Partner;

use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Partner\PartnerPagePublisher;
use App\Partner\PartnerSiteSignature;
use App\Services\Documents\DocumentVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * App\Partner\PartnerPagePublisher ("Send to properx.org" on a partner code): the partner is
 * created in the ProPerX Partner Pages plugin over the WordPress REST API and moved to review;
 * the portal never approves, and a partner that is already there is linked, not changed.
 */
class PartnerPagePublisherTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const API = 'https://properx.test/wp-json/wp/v2/';

    private PartnerCode $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        Storage::fake('azure');
        Http::preventStrayRequests();

        config([
            'portal.partner_area.site_url' => 'https://properx.test',
            'portal.partner_area.site_api.user' => 'portal-bot',
            'portal.partner_area.site_api.password' => 'abcd efgh ijkl',
        ]);

        $this->partner = PartnerCode::factory()->create(['code' => 'SUMMIT', 'partner_name' => 'Summit Marketing', 'website' => 'https://summit.example']);
    }

    private function send(): array
    {
        return app(PartnerPagePublisher::class)->send($this->partner);
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    }

    public function test_a_partner_with_a_logo_is_created_and_submitted_for_review(): void
    {
        $this->partner->forceFill(['logo_path' => app(DocumentVault::class)->put('partner-logos', 'png', $this->png(), false)])->saveQuietly();

        Http::fake(function (Request $request) {
            $path = str_replace(self::API, '', strtok($request->url(), '?'));

            return match (true) {
                $request->method() === 'GET' => Http::response([['id' => 7, 'status' => 'publish', 'meta' => ['ppx_code' => 'BOOST']]]),
                $path === 'properx_partner' => Http::response(['id' => 41, 'status' => 'draft'], 201),
                $path === 'media' => Http::response(['id' => 90], 201),
                isset($request['status']) => Http::response(['id' => 41, 'status' => 'pending']),
                default => Http::response(['id' => 41, 'status' => 'draft']),
            };
        });

        $result = $this->send();

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('for review', $result['message']);
        $this->assertSame([41, 'pending'], [$this->partner->fresh()->site_post_id, $this->partner->fresh()->site_status]);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::API.'properx_partner'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('portal-bot:abcd efgh ijkl'))
            && $request['status'] === 'draft'
            && $request['title'] === 'Summit Marketing'
            && $request['meta'] === [
                'ppx_display_name' => 'Summit Marketing',
                'ppx_code' => 'SUMMIT',
                'ppx_rate' => '149',
                'ppx_website' => 'https://summit.example',
                'ppx_disclosure' => '{display_name} may receive compensation for referrals to ProPerX Alliance.',
            ]);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'media' && $request->hasHeader('Content-Type', 'image/png') && $request->body() === $this->png());
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'properx_partner/41' && $request->data() === ['meta' => ['ppx_logo_color' => 90]]);
        // Review, never approval.
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'properx_partner/41' && $request->data() === ['status' => 'pending']);
        Http::assertNotSent(fn (Request $request) => ($request['status'] ?? null) === 'publish');

        $audit = AuditLog::where('action', 'partner_page_sent')->sole();
        $this->assertSame($this->partner->id, $audit->resource_id);
        $this->assertSame(0, AuditLog::where('action', 'partner_code_updated')->count());
    }

    public function test_without_a_logo_wordpress_keeps_it_a_draft_and_staff_are_told(): void
    {
        Http::fake(fn (Request $request) => match (true) {
            $request->method() === 'GET' => Http::response([]),
            $request->url() === self::API.'properx_partner' => Http::response(['id' => 41, 'status' => 'draft'], 201),
            default => Http::response(['id' => 41, 'status' => 'draft']),
        });

        $result = $this->send();

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('no color logo', $result['message']);
        $this->assertSame('draft', $this->partner->fresh()->site_status);
        Http::assertNotSent(fn (Request $request) => $request->url() === self::API.'media');
    }

    public function test_a_code_that_is_already_there_is_linked_and_running_again_reads_the_status(): void
    {
        $this->partner->forceFill(['code' => 'BOOST'])->saveQuietly();

        Http::fake(fn (Request $request) => str_contains($request->url(), 'properx_partner/7')
            ? Http::response(['id' => 7, 'status' => 'publish'])
            : Http::response([['id' => 7, 'status' => 'pending', 'meta' => ['ppx_code' => 'boost']]]));

        $this->assertStringContainsString('already has a partner', $this->send()['message']);
        $this->assertSame([7, 'pending'], [$this->partner->fresh()->site_post_id, $this->partner->fresh()->site_status]);
        $this->assertSame(1, AuditLog::where('action', 'partner_page_linked')->count());

        $this->partner->refresh();

        $this->assertSame('On properx.org this partner is: Approved.', $this->send()['message']);
        $this->assertSame('publish', $this->partner->fresh()->site_status);
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_nothing_is_sent_when_it_is_not_set_up_or_the_code_cannot_be_an_address(): void
    {
        Http::fake();

        $this->partner->forceFill(['code' => 'SUMMIT-25'])->saveQuietly();
        $this->assertStringContainsString('3 to 15 letters or numbers', $this->send()['message']);

        $this->partner->forceFill(['code' => 'JOIN'])->saveQuietly();
        $this->assertStringContainsString('reserved word', $this->send()['message']);

        $this->partner->forceFill(['code' => 'SUMMIT'])->saveQuietly();
        config(['portal.partner_area.site_url' => 'http://properx.test']);
        $this->assertStringContainsString('https://', $this->send()['message']);

        config(['portal.partner_area.site_url' => 'https://properx.test', 'portal.partner_area.site_api.password' => null]);
        $this->assertFalse($this->send()['ok']);

        Http::assertNothingSent();
    }

    public function test_with_a_signing_secret_every_request_is_signed_and_no_password_travels(): void
    {
        $secret = str_repeat('s3cr3t-', 6);
        config(['portal.partner_area.site_api.signing_secret' => $secret, 'portal.partner_area.site_api.user' => null, 'portal.partner_area.site_api.password' => null]);
        $this->partner->forceFill(['logo_path' => app(DocumentVault::class)->put('partner-logos', 'png', $this->png(), false)])->saveQuietly();

        Http::fake(function (Request $request) {
            $path = str_replace(self::API, '', strtok($request->url(), '?'));

            return match (true) {
                $request->method() === 'GET' => Http::response([]),
                $path === 'properx_partner' => Http::response(['id' => 41, 'status' => 'draft'], 201),
                $path === 'media' => Http::response(['id' => 90], 201),
                isset($request['status']) => Http::response(['id' => 41, 'status' => 'pending']),
                default => Http::response(['id' => 41, 'status' => 'draft']),
            };
        });

        $this->assertTrue($this->send()['ok']);

        $nonces = [];

        // The lookup (with a query), the create, the logo (a binary body) and the two updates.
        Http::assertSentCount(5);
        Http::assertSent(function (Request $request) use ($secret, &$nonces) {
            $timestamp = $request->header('X-PPX-Timestamp')[0] ?? '';
            $nonce = $request->header('X-PPX-Nonce')[0] ?? '';
            $nonces[] = $nonce;
            $target = (string) parse_url($request->url(), PHP_URL_PATH).(parse_url($request->url(), PHP_URL_QUERY) === null ? '' : '?'.parse_url($request->url(), PHP_URL_QUERY));

            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertLessThanOrEqual(5, abs(time() - (int) $timestamp));
            $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $nonce);
            $this->assertSame(
                PartnerSiteSignature::signature($secret, $timestamp, $nonce, $request->method(), $target, $request->body()),
                $request->header('X-PPX-Signature')[0] ?? '',
            );

            return true;
        });

        $this->assertCount(5, array_unique($nonces));
    }

    public function test_the_signature_is_the_one_the_plugin_computes(): void
    {
        // The same inputs and result as the plugin's own check (PPX_Portal_Auth::signature).
        $this->assertSame(
            hash_hmac('sha256', "v1\n1700000000\n00112233445566778899aabbccddeeff\nPOST\n/wp-json/wp/v2/properx_partner\n".hash('sha256', '{"a":1}'), 'k'),
            PartnerSiteSignature::signature('k', '1700000000', '00112233445566778899aabbccddeeff', 'post', '/wp-json/wp/v2/properx_partner', '{"a":1}'),
        );

        // A proxy may re-encode or reorder the query: both forms sign the same.
        $this->assertSame('/p?_fields=id%2Cstatus&context=edit&status=publish%2Cdraft', PartnerSiteSignature::canonicalTarget('/p?status=publish,draft&context=edit&_fields=id%2Cstatus'));
        $this->assertSame(
            PartnerSiteSignature::canonicalTarget('/p?status=publish%2Cdraft&context=edit'),
            PartnerSiteSignature::canonicalTarget('/p?context=edit&status=publish,draft'),
        );
        $this->assertSame('/p', PartnerSiteSignature::canonicalTarget('/p'));
    }

    public function test_a_refused_signature_says_which_side_to_fix(): void
    {
        config(['portal.partner_area.site_api.signing_secret' => str_repeat('x', 40)]);

        foreach ([
            'ppx_signature_invalid' => 'PARTNER_SITE_SIGNING_SECRET differs',
            'ppx_signature_not_set_up' => 'Partners > Portal connection',
            'ppx_signature_expired' => '5 minutes apart',
            'rest_forbidden_context' => '1.4.0 or later',
        ] as $code => $words) {
            Http::swap(new Factory);
            Http::fake(['*' => Http::response(['code' => $code, 'message' => 'x', 'data' => ['status' => 401]], 401)]);

            $this->assertStringContainsString($words, $this->send()['message']);
        }
    }

    public function test_a_403_says_whether_the_host_or_wordpress_refused(): void
    {
        config(['portal.partner_area.site_api.signing_secret' => str_repeat('x', 40)]);

        Http::fake(['*' => Http::response('<html><title>Access Denied</title></html>', 403, ['Content-Type' => 'text/html'])]);
        $this->assertStringContainsString('before WordPress saw it', $this->send()['message']);

        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['code' => 'rest_cannot_update', 'message' => 'x', 'data' => ['status' => 403]], 403)]);
        $message = $this->send()['message'];
        $this->assertStringContainsString('403, rest_cannot_update', $message);
        $this->assertStringContainsString('Partner Staff', $message);
    }

    public function test_refused_drafts_say_whether_the_signature_reached_the_plugin(): void
    {
        config(['portal.partner_area.site_api.signing_secret' => str_repeat('x', 40)]);

        $refused = Http::response(['code' => 'rest_invalid_param', 'message' => 'x', 'data' => ['status' => 400, 'params' => ['status' => 'Status is forbidden.']]], 400);
        $probe = fn (string $code) => Http::response(['code' => $code, 'message' => 'x', 'data' => ['status' => 401]], 401);

        $cases = [
            'ppx_signature_route' => 'Update ProPerX Partner Pages there to 1.5.2 or later',
            'rest_not_logged_in' => 'signature did not reach the plugin',
            'ppx_signature_invalid' => 'PARTNER_SITE_SIGNING_SECRET differs',
            'something_else' => 'did not run as a user who may edit partners',
        ];

        foreach ($cases as $code => $expected) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake([self::API.'users/me*' => $probe($code), '*' => $refused]);

            $this->assertStringContainsString($expected, $this->send()['message'], $code);
            // The question to the plugin is signed like every other request.
            Http::assertSent(fn (Request $request) => str_contains($request->url(), 'users/me') && $request->hasHeader('X-PPX-Signature'));
        }

        // The site does not answer the question: still a plain message.
        Http::swap(new Factory);
        Http::fake(fn (Request $request) => str_contains($request->url(), 'users/me') ? throw new ConnectionException('timeout') : $refused);
        $this->assertStringContainsString('(400, status)', $this->send()['message']);

        // With an application password nothing more is asked.
        config(['portal.partner_area.site_api.signing_secret' => null]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::API.'properx_partner*' => $refused]);
        $this->assertStringContainsString('The host may remove the Authorization header', $this->send()['message']);
    }

    public function test_a_400_says_what_wordpress_refused(): void
    {
        config(['portal.partner_area.site_api.signing_secret' => str_repeat('x', 40)]);

        Http::fake(['*' => Http::response(['code' => 'rest_invalid_param', 'message' => 'x', 'data' => ['status' => 400, 'params' => ['meta' => 'x', 'title' => 'y']]], 400)]);
        $this->assertStringContainsString('(400, rest_invalid_param: meta, title)', $this->send()['message']);
    }

    public function test_refusals_and_an_unreachable_site_are_said_plainly(): void
    {
        Http::fake(['*' => Http::response('', 401)]);
        $this->assertStringContainsString('application password', $this->send()['message']);

        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $result = $this->send();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('did not answer', $result['message']);
        $this->assertNull($this->partner->fresh()->site_post_id);
    }
}
