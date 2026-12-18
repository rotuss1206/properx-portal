<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\PartnerCode;
use App\Support\PortalLook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesPortalUsers;
use Tests\TestCase;

/**
 * The new look's type (AGENCY_WIZARD_V2, App\Support\PortalLook): with the switch off no page carries the class or the
 * new stylesheets, so it looks exactly as before; on, the member area, the partner area, the 2FA set-up and the
 * certificate check do. Nova never takes it. The role tokens themselves live in public/portal/tokens.css.
 */
class PortalLookTest extends TestCase
{
    use CreatesPortalUsers, RefreshDatabase;

    private const CLASS_ATTRIBUTE = 'class="ppx-type-v2"';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        config(['portal.member_area.enabled' => true, 'portal.partner_area.enabled' => true]);
    }

    /** @return array<string, TestResponse> */
    private function pages(): array
    {
        $member = $this->member();
        $partner = $this->partnerLogin(PartnerCode::factory()->create(['code' => 'BOOST', 'partner_name' => 'Boost Marketing FMO']));
        $newcomer = $this->member(withTwoFactor: false);

        return [
            'member dashboard' => $this->actingAs($member)->get(route('member.dashboard')),
            'member profile' => $this->actingAs($member)->get(route('member.profile')),
            'partner dashboard' => $this->actingAs($partner)->get(route('partner.dashboard')),
            '2FA set-up' => $this->actingAs($newcomer)->get(route('security.two-factor')),
            'certificate check' => $this->get('/verify-certificate'),
        ];
    }

    public function test_switched_off_no_page_carries_the_class_or_the_new_stylesheets(): void
    {
        config(['portal.registration.wizard_v2' => false]);

        foreach ($this->pages() as $name => $response) {
            $page = $response->assertOk()->getContent();

            $this->assertStringContainsString('<html lang="en">', $page, $name);
            $this->assertStringNotContainsString('ppx-type-v2', $page, $name);
            $this->assertStringNotContainsString('type-v2.css', $page, $name);
            $this->assertStringNotContainsString('fonts-v2.css', $page, $name);
        }
    }

    public function test_switched_on_the_pages_carry_the_class_and_load_the_new_type_after_their_own_styles(): void
    {
        config(['portal.registration.wizard_v2' => true]);

        foreach ($this->pages() as $name => $response) {
            $page = $response->assertOk()->getContent();

            $this->assertStringContainsString('<html lang="en" '.self::CLASS_ATTRIBUTE.'>', $page, $name);
            $this->assertSame(1, substr_count($page, 'portal/type-v2.css?v='), $name);
            $this->assertSame(1, substr_count($page, 'portal/fonts-v2.css?v='), $name);
            $this->assertGreaterThan(strpos($page, 'portal/tokens.css'), strpos($page, 'portal/type-v2.css'), $name);
        }
    }

    public function test_nova_never_takes_the_new_type(): void
    {
        config(['portal.registration.wizard_v2' => true]);

        $page = $this->get('/nova/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('type-v2.css', $page);
        $this->assertStringNotContainsString('ppx-type-v2', $page);

        $staff = $this->staff(Role::ExecutiveDirector);
        $dashboard = $this->actingAs($staff)->get('/nova/dashboards/main')->assertOk()->getContent();
        $this->assertStringNotContainsString('type-v2.css', $dashboard);
    }

    public function test_the_helper_follows_the_switch(): void
    {
        config(['portal.registration.wizard_v2' => false]);
        $this->assertFalse(PortalLook::v2());
        $this->assertSame('', PortalLook::htmlClass());

        config(['portal.registration.wizard_v2' => true]);
        $this->assertTrue(PortalLook::v2());
        $this->assertSame('ppx-type-v2', PortalLook::htmlClass());
    }

    public function test_the_new_type_changes_only_tokens_and_only_under_the_class(): void
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', file_get_contents(public_path('portal/type-v2.css')));
        preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $rules, PREG_SET_ORDER);

        $this->assertNotEmpty($rules);
        foreach ($rules as [, $selector, $body]) {
            $selector = trim((string) preg_replace('~^@media[^{]*~', '', trim($selector)));
            $this->assertSame('html.ppx-type-v2', $selector);

            foreach (array_filter(array_map('trim', explode(';', $body))) as $declaration) {
                $this->assertStringStartsWith('--ppx-', $declaration);
            }
        }
    }

    public function test_every_type_token_the_portal_uses_is_defined_with_todays_value(): void
    {
        $tokens = file_get_contents(public_path('portal/tokens.css'));
        $v2 = file_get_contents(public_path('portal/type-v2.css'));
        $used = [];

        foreach (['components', 'member', 'notify', 'partner', 'setup-2fa', 'sidebar', 'header'] as $file) {
            preg_match_all('~var\((--ppx-(?:font|weight|text|lh|tracking|case)-[a-z0-9-]+)(,)?~', file_get_contents(public_path("portal/{$file}.css")), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $used[$match[1]] = ($used[$match[1]] ?? false) || isset($match[2]);
            }
        }

        $this->assertNotEmpty($used);
        foreach ($used as $token => $hasFallback) {
            // A token with a fallback (field sizes) is unset today and keeps the field's own size.
            if (! $hasFallback) {
                $this->assertStringContainsString("{$token}:", $tokens, $token);
            }
            $this->assertStringContainsString("{$token}:", $v2, $token);
        }
    }

    public function test_the_wizard_and_the_new_type_share_one_font_file(): void
    {
        $fonts = file_get_contents(public_path('portal/fonts-v2.css'));

        $this->assertSame(7, substr_count($fonts, '@font-face'));
        $this->assertStringNotContainsString('@font-face', file_get_contents(public_path('portal/join-v2.css')));
        $this->assertStringNotContainsString('@font-face', file_get_contents(public_path('portal/type-v2.css')));

        preg_match_all("/url\\('([^']+)'\\)/", $fonts, $urls);
        foreach ($urls[1] as $url) {
            $this->assertFileExists(public_path('portal/'.$url), $url);
        }
    }
}
