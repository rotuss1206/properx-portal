<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Nova\Dashboards\Main;
use App\Nova\Dashboards\MyMembership;
use App\Nova\Menu\SidebarMenu;
use App\Support\MembershipBanner;
use App\Support\PortalHeader;
use App\Support\PortalSidebar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Laravel\Nova\Dashboard;
use Laravel\Nova\Events\ServingNova;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaApplicationServiceProvider;
use Laravel\Nova\Tool;

class NovaServiceProvider extends NovaApplicationServiceProvider
{
    /**
     * Roles allowed into Nova. The API service account is deliberately absent.
     */
    private const NOVA_ROLES = [
        Role::ExecutiveDirector,
        Role::MembershipCoordinator,
        Role::ComplianceSpecialist,
        Role::Member,
    ];

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        Nova::initialPath(fn (Request $request) => $request->user()?->isMember()
            ? '/dashboards/my-membership'
            : '/dashboards/main');

        // Branding: replaces the default "Powered by Laravel Nova" footer.
        Nova::footer(fn (Request $request) => view('nova.footer')->render());

        // Sidebar items per role; drawn by resources/js/nova/sidebar.js, Nova's own menu as fallback.
        Nova::mainMenu(fn (Request $request) => SidebarMenu::for($request));

        // Past-due / inactive membership banner for members (Spec 7).
        Nova::serving(function (ServingNova $event) {
            Nova::provideToScript(['membershipBanner' => MembershipBanner::for($event->request->user())]);
            Nova::script('membership-banner', resource_path('js/nova/membership-banner.js'));

            // Branded sidebar (signed-in pages only: Nova serves tool scripts to signed-in users).
            Nova::provideToScript(['portalSidebar' => PortalSidebar::for($event->request->user())]);
            Nova::script('portal-sidebar', resource_path('js/nova/sidebar.js'));
            Nova::style('portal-sidebar', resource_path('css/nova/sidebar.css'));

            // Shared header (same look as the member area); Nova's own header stays the fallback.
            if ($user = $event->request->user()) {
                Nova::provideToScript(['portalHeader' => PortalHeader::for($user, 'nova')]);
            }
            Nova::script('portal-header', resource_path('js/nova/header.js'));
            Nova::style('portal-header', resource_path('css/nova/header.css'));

            // Dashboard cards of our own (the "Pending verification" counter with its link).
            Nova::script('portal-cards', resource_path('js/nova/cards.js'));

            // The member area's look for the staff screens; without the script Nova keeps its own.
            Nova::script('portal-theme', resource_path('js/nova/theme.js'));
            Nova::style('portal-theme', resource_path('css/nova/theme.css'));

            // Branded sign-in page (public/portal, loaded by the vendor/nova/partials/meta view).
            Nova::provideToScript(['loginPage' => [
                // "Contact support" opens a dialog with the header's help panel: phone, email and,
                // when PORTAL_SUPPORT_URL is set, the support link.
                'help' => PortalHeader::help(),
                // "Sign in with a passkey" (public/portal/passkey.js, routes/security.php).
                'passkey' => ['options' => route('security.passkey.options'), 'login' => route('security.passkey.login')],
                'otherWaysUrl' => $this->otherWaysUrl($event->request),
            ]]);
        });
    }

    /**
     * On the code page at sign-in: the portal's own second step, when the person whose password
     * was just accepted also has a passkey or emailed codes. Null for everyone else.
     */
    private function otherWaysUrl(Request $request): ?string
    {
        $id = $request->hasSession() ? $request->session()->get('login.id') : null;
        $pending = $id === null ? null : User::find($id);

        return $pending !== null && ($pending->hasEmailCodes() || $pending->hasPasskey())
            ? route('security.sign-in')
            : null;
    }

    /**
     * Register the configurations for Laravel Fortify.
     */
    protected function fortify(): void
    {
        $features = [
            Features::updatePasswords(),
            Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
        ];

        // Nova syncs these into Fortify only while serving Nova; routes are
        // registered earlier, so set them up front too (keeps passkeys off).
        // Login attempts are limited by App\Auth\LoginRateLimiter; the 2FA
        // challenge uses the "two-factor" limiter from AppServiceProvider.
        config([
            'fortify.features' => $features,
            'fortify.limiters.two-factor' => 'two-factor',
        ]);

        Nova::fortify()
            ->features($features)
            ->register();
    }

    /**
     * Register the Nova routes.
     */
    protected function routes(): void
    {
        Nova::routes()
            ->withAuthenticationRoutes(default: true)
            ->withPasswordResetRoutes()
            ->withoutEmailVerificationRoutes()
            ->register();
    }

    /**
     * Use the viewNova gate in every environment, including local
     * (the parent lets everyone in when APP_ENV=local).
     */
    protected function authorization(): void
    {
        Nova::auth(static fn (Request $request) => Gate::check('viewNova', [Nova::user($request)]));
    }

    /**
     * Register the Nova gate.
     */
    protected function gate(): void
    {
        Gate::define('viewNova', function (User $user) {
            return $user->hasAnyRole(array_map(fn (Role $role) => $role->value, self::NOVA_ROLES));
        });
    }

    /**
     * Get the dashboards that should be listed in the Nova sidebar.
     *
     * @return array<int, Dashboard>
     */
    protected function dashboards(): array
    {
        return [
            Main::make()->canSee(fn (Request $request) => $request->user()?->isStaff() ?? false),
            MyMembership::make()->canSee(fn (Request $request) => $request->user()?->isMember() ?? false),
        ];
    }

    /**
     * Get the tools that should be listed in the Nova sidebar.
     *
     * @return array<int, Tool>
     */
    public function tools(): array
    {
        return [];
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        parent::register();

        //
    }
}
