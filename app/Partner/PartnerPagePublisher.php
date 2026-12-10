<?php

namespace App\Partner;

use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Services\Documents\DocumentVault;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a partner to properx.org, where the ProPerX Partner Pages plugin keeps partners as a
 * post type with a REST address (/wp-json/wp/v2/properx_partner). The partner arrives as
 * "Pending Review": someone approves it in WordPress, and the plugin then publishes the page,
 * the short link, the QR codes and the launch kit. The portal never approves.
 *
 * The plugin checks a partner when it moves to review and keeps an incomplete one in Draft (a
 * color logo is required), so the status WordPress answers with is what is stored and shown.
 * A partner whose code is already there (BOOST, made by hand) is linked, not changed. Over HTTPS
 * only. Each request is signed with the secret shared with the site (PartnerSiteSignature,
 * PARTNER_SITE_SIGNING_SECRET; plugin 1.4.0). Without a secret it signs in with a WordPress
 * application password instead, which needs a host that passes the Authorization header on.
 */
class PartnerPagePublisher
{
    /** The plugin's rule (PPX_Partner::CODE_PATTERN): the code is also the page's address. */
    public const CODE_PATTERN = '/^[A-Z0-9]{3,15}$/';

    /** The plugin's reserved words (PPX_Fields::RESERVED): the short link would clash. */
    private const RESERVED = [
        'apply', 'partners', 'partner', 'join', 'login', 'admin', 'wp', 'feed', 'blog',
        'about', 'contact', 'privacy', 'terms', 'members', 'member', 'portal', 'api',
        'cart', 'checkout', 'account', 'search', 'sitemap', 'home', 'news',
    ];

    /** WordPress status => the plugin's term. */
    public const STATUSES = [
        'draft' => 'Draft',
        'pending' => 'Pending Review',
        'publish' => 'Approved',
        'trash' => 'In the trash',
    ];

    public function __construct(private readonly DocumentVault $vault) {}

    public static function statusLabel(?string $status): string
    {
        return $status === null ? 'Not sent' : (self::STATUSES[$status] ?? Str::headline($status));
    }

    /**
     * Sends the partner, or, once it is there, reads its status again.
     *
     * @return array{ok: bool, message: string}
     */
    public function send(PartnerCode $partner): array
    {
        if (($problem = $this->problem($partner)) !== null) {
            return ['ok' => false, 'message' => $problem];
        }

        try {
            return $partner->site_post_id ? $this->refresh($partner) : $this->create($partner);
        } catch (ConnectionException) {
            return ['ok' => false, 'message' => 'properx.org did not answer. Nothing was changed there that this action knows of; try again in a minute.'];
        } catch (RequestException $e) {
            return ['ok' => false, 'message' => $this->refusal($e->response->status(), (string) $e->response->json('code'))];
        }
    }

    private function problem(PartnerCode $partner): ?string
    {
        $api = config('portal.partner_area.site_api');

        return match (true) {
            blank($api['signing_secret'] ?? null) && (blank($api['user'] ?? null) || blank($api['password'] ?? null)) => 'Sending partners to properx.org is not set up (PARTNER_SITE_SIGNING_SECRET).',
            ! Str::startsWith($this->site(), 'https://') => 'The partner site address (PARTNER_SITE_URL) must start with https://.',
            ! preg_match(self::CODE_PATTERN, (string) $partner->code) => 'properx.org takes codes of 3 to 15 letters or numbers only, because the code is also the page address. Change the code first.',
            in_array(Str::lower((string) $partner->code), self::RESERVED, true) => 'This code is a reserved word on properx.org (its short link would clash with a page there).',
            default => null,
        };
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function create(PartnerCode $partner): array
    {
        $existing = $this->findByCode((string) $partner->code);

        if ($existing !== null) {
            $this->remember($partner, (int) $existing['id'], (string) $existing['status'], 'partner_page_linked');

            return ['ok' => true, 'message' => 'This code already has a partner on properx.org ('.self::statusLabel((string) $existing['status']).'). It is linked now; nothing was changed there.'];
        }

        $api = config('portal.partner_area.site_api');

        $id = (int) $this->client()->post('properx_partner', [
            'title' => $partner->partner_name,
            'status' => 'draft',
            'meta' => array_filter([
                'ppx_display_name' => $partner->partner_name,
                'ppx_code' => $partner->code,
                'ppx_rate' => (string) config('portal.partner_area.rate'),
                'ppx_website' => $partner->website,
                'ppx_disclosure' => $api['disclosure'],
            ], fn ($value) => filled($value)),
        ])->throw()->json('id');

        if ($id < 1) {
            return ['ok' => false, 'message' => 'properx.org answered without a partner record. Check Partners there before trying again.'];
        }

        // From here on the record exists there: remember it even if a later step fails.
        $this->remember($partner, $id, 'draft', 'partner_page_sent');

        $logoSent = $this->sendLogo($partner, $id);

        // The plugin checks the stored fields on this move and keeps an incomplete partner in Draft.
        $status = (string) $this->client()->post("properx_partner/{$id}", ['status' => 'pending'])->throw()->json('status');

        $this->remember($partner, $id, $status ?: 'draft');

        return match (true) {
            $status === 'pending' => ['ok' => true, 'message' => 'Sent to properx.org for review. Once it is approved in WordPress (Partners), the page, short link, QR codes and launch kit are published.'],
            ! $logoSent => ['ok' => true, 'message' => 'Saved on properx.org as a draft: it has no color logo yet. Add one in WordPress (Partners) and submit it for review there.'],
            default => ['ok' => true, 'message' => 'Saved on properx.org as a draft: WordPress did not accept it for review. Open it in WordPress (Partners) to see what is missing.'],
        };
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function refresh(PartnerCode $partner): array
    {
        $response = $this->client()->get("properx_partner/{$partner->site_post_id}", ['context' => 'edit', '_fields' => 'id,status']);

        if ($response->status() === 404) {
            $partner->forceFill(['site_post_id' => null, 'site_status' => null, 'site_synced_at' => now()])->saveQuietly();

            return ['ok' => false, 'message' => 'This partner is no longer on properx.org (deleted there). Run the action again to send it anew.'];
        }

        $status = (string) $response->throw()->json('status');
        $this->remember($partner, (int) $partner->site_post_id, $status);

        return ['ok' => true, 'message' => 'On properx.org this partner is: '.self::statusLabel($status).'.'];
    }

    /**
     * The partner there with this code, in any status. Few partners: one page of 100 is read
     * (the REST API cannot search by the code).
     *
     * @return array{id: int, status: string}|null
     */
    private function findByCode(string $code): ?array
    {
        $partners = $this->client()->get('properx_partner', [
            'context' => 'edit',
            'status' => 'publish,pending,draft,future,private',
            'per_page' => 100,
            '_fields' => 'id,status,meta',
        ])->throw()->json();

        foreach (is_array($partners) ? $partners : [] as $entry) {
            if (Str::upper((string) data_get($entry, 'meta.ppx_code')) === Str::upper($code)) {
                return ['id' => (int) data_get($entry, 'id'), 'status' => (string) data_get($entry, 'status')];
            }
        }

        return null;
    }

    /**
     * The partner's uploaded logo as the color logo there. The plugin takes PNG, SVG or WebP, so
     * a JPG is converted to PNG. False when there is no logo or it could not be sent: the partner
     * then stays a draft there, which is said to staff.
     */
    private function sendLogo(PartnerCode $partner, int $id): bool
    {
        if (blank($partner->logo_path)) {
            return false;
        }

        try {
            $contents = $this->vault->read($partner->logo_path);

            if (pathinfo($partner->logo_path, PATHINFO_EXTENSION) !== 'png') {
                $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($contents) : false;

                if ($image === false) {
                    return false;
                }

                ob_start();
                imagepng($image);
                $contents = (string) ob_get_clean();
            }

            $mediaId = (int) $this->client()
                ->withHeaders(['Content-Disposition' => 'attachment; filename="'.PartnerLinks::slug($partner).'-logo.png"'])
                ->withBody($contents, 'image/png')
                ->post('media')
                ->throw()
                ->json('id');

            if ($mediaId < 1) {
                return false;
            }

            $this->client()->post("properx_partner/{$id}", ['meta' => ['ppx_logo_color' => $mediaId]])->throw();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function remember(PartnerCode $partner, int $id, string $status, ?string $audit = null): void
    {
        // Quietly: this is not an edit of the partner code (no "partner_code_updated" entry).
        $partner->forceFill(['site_post_id' => $id, 'site_status' => Str::limit($status, 20, ''), 'site_synced_at' => now()])->saveQuietly();

        if ($audit !== null) {
            AuditLog::record($audit, $partner, details: ['site_post_id' => $id, 'status' => $status]);
        }
    }

    /**
     * @param  string  $code  WordPress's own error code, when it answered in JSON. The plugin's
     *                        ppx_signature_* codes say why a signed request was refused.
     */
    private function refusal(int $status, string $code = ''): string
    {
        $signed = filled(config('portal.partner_area.site_api.signing_secret'));

        return match (true) {
            $code === 'ppx_signature_not_set_up' => 'properx.org does not accept signed requests yet: set the secret and the user in WordPress (Partners > Portal connection).',
            $code === 'ppx_signature_invalid' => 'properx.org refused the signature: PARTNER_SITE_SIGNING_SECRET differs from the secret in WordPress (Partners > Portal connection).',
            $code === 'ppx_signature_expired' => 'properx.org refused the request: its clock and the portal\'s are more than 5 minutes apart.',
            $code === 'ppx_signature_replayed', $code === 'ppx_signature_route', $code === 'ppx_signature_needs_https' => "properx.org refused the signed request ({$code}).",
            $signed && in_array($code, ['rest_cannot_create', 'rest_forbidden_context', 'rest_not_logged_in'], true) => 'properx.org did not recognize the signed request: is ProPerX Partner Pages 1.4.0 or later active there?',
            $status === 401 => 'properx.org refused the sign-in (401). Check the application password (PARTNER_SITE_API_USER, PARTNER_SITE_API_PASSWORD).',
            $status === 403 => 'properx.org refused the request (403): the WordPress user may not manage partners, or the site\'s security check stopped the portal.',
            $status === 404 => 'properx.org has no partner address (404): is the ProPerX Partner Pages plugin active there?',
            default => "properx.org answered with an error ({$status}). Check Partners in WordPress before trying again.",
        };
    }

    private function client(): PendingRequest
    {
        $api = config('portal.partner_area.site_api');

        $client = Http::baseUrl($this->site().'/wp-json/wp/v2')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout((int) $api['timeout_seconds']);

        $secret = (string) ($api['signing_secret'] ?? '');

        // Signed last, as the request leaves: the signature covers the final address and body.
        return $secret !== ''
            ? $client->beforeSending(fn (Request $request) => PartnerSiteSignature::sign($request->toPsrRequest(), $secret))
            : $client->withBasicAuth((string) $api['user'], (string) $api['password']);
    }

    private function site(): string
    {
        return rtrim((string) config('portal.partner_area.site_url'), '/');
    }
}
