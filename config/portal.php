<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Document storage
    |--------------------------------------------------------------------------
    |
    | Member documents (license, tax, library) live only in the private Azure Blob
    | container (KEENEY platform rule; Azurite locally). No local-disk option.
    |
    */

    'documents_disk' => 'azure',

    // When document storage (Azure Blob; Azurite locally) does not answer, downloads fail fast with
    // "temporarily unavailable" instead of hanging: a short reachability probe runs first
    // (App\Services\Documents\StorageHealth; its outcome is cached for a few seconds). The Blob
    // client's own timeouts are on the azure disk in config/filesystems.php.
    'storage' => [
        'timeout' => (int) (env('DOCUMENTS_STORAGE_TIMEOUT') ?: 20),
        'connect_timeout' => (int) (env('DOCUMENTS_STORAGE_CONNECT_TIMEOUT') ?: 5),
        'probe_timeout' => 3,
        'probe_retries' => 1,
        'probe_cache_seconds' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Brand (emails)
    |--------------------------------------------------------------------------
    |
    | Header, signature and footer of every email (resources/views/vendor/mail and
    | vendor/notifications). Fixed rather than APP_NAME, so mail never shows framework
    | branding when a server leaves APP_NAME unset. Colours match the Nova palette
    | (config/nova.php "brand": 800 navy, 600 for buttons).
    |
    */

    'brand' => [
        'name' => 'ProPerX Alliance',
        'tagline' => 'Member Portal',
        'navy' => '#1e3a5f',
        'button' => '#21579d',
        // A support address (https:// or mailto:): a "Contact support" entry in the help panel
        // and in the sign-in page's support dialog, next to the phone and email of 'help' below.
        'support_url' => env('PORTAL_SUPPORT_URL'),
        // Footer of the agency emails (resources/views/vendor/mail/html/agency.blade.php): the phone, and the
        // postal address when set (the line is left out while it is empty).
        'phone' => '888-388-1720',
        'mailing_address' => env('MAIL_FOOTER_ADDRESS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Nova sidebar (App\Nova\Menu\SidebarMenu)
    |--------------------------------------------------------------------------
    |
    | Billing has no page yet: the member menu shows it only once this Nova path
    | (e.g. "/billing") or URL is set.
    |
    */

    'menu' => [
        'billing_path' => env('PORTAL_BILLING_PATH'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Partner area (/partner)
    |--------------------------------------------------------------------------
    |
    | Where MGA/FMO partners sign in to see their results (opted in, joined), download the
    | monthly report and their share kit, and keep their contact details and logo. Off (404) by
    | default. Staff see the same results from the partner code in Nova, whatever this says.
    |
    */

    // The header's help panel in the member area, the partner area and Nova, and the dialog
    // behind "Contact support" on the sign-in page: who to call or write. brand.support_url (PORTAL_SUPPORT_URL) adds a "Contact support" link.
    'help' => [
        'phone' => '888-388-1720',
        'email' => 'info@properx.org',
    ],

    'partner_area' => [
        'enabled' => (bool) env('PARTNER_AREA_ENABLED', false),

        // The marketing site that serves /partners/{code}/ and /{code} (ProPerX Partner Pages plugin).
        'site_url' => env('PARTNER_SITE_URL') ?: 'https://properx.org',
        'utm_campaign' => 'partner-launch',

        // Dues in the share kit's wording: the partner rate and the public founding / standard rates.
        'rate' => 149,
        'public_rates' => [169, 199],

        // The "Opted in" counts on the dashboard, the monthly report and the partner code in Nova. Off
        // until SmartMode CRM, where opt-ins are kept, reports them (smartmode.secret): until then the
        // count would read 0 for every partner. Opt-ins that do arrive are recorded either way.
        'opt_ins' => (bool) env('PARTNER_OPT_INS_ENABLED', false),

        // Group health enrollments reported by my-benefits.net (POST /api/intake/benefit-enrollment,
        // see intake.benefits_secret). Off: the dashboard says when open enrollment ends instead of a count.
        'health_enrollment' => (bool) env('PARTNER_HEALTH_ENROLLMENT_ENABLED', false),
        // Who enrolled in health coverage is PHI, and the roster names the partner's members: below
        // this number the partner sees only "Fewer than N" (App\Partner\PartnerResults::enrolledLabel).
        'health_enrollment_min_count' => 5,

        // "Send to properx.org" on a partner code (App\Partner\PartnerPagePublisher). The partner
        // arrives as "Pending Review" and is approved there. signing_secret: the secret shared with the
        // ProPerX Partner Pages plugin (1.4.0, Partners > Portal connection), at least 32 characters;
        // every request is signed with it (App\Partner\PartnerSiteSignature) and no password travels.
        // Without it: user and password, a WordPress application password of a Partner Staff user,
        // which works only where the host passes the Authorization header on. Neither: not set up.
        'site_api' => [
            'signing_secret' => env('PARTNER_SITE_SIGNING_SECRET'),
            'user' => env('PARTNER_SITE_API_USER'),
            'password' => env('PARTNER_SITE_API_PASSWORD'),
            'timeout_seconds' => 20,
            // The plugin's own default; {display_name} is filled in by the plugin.
            'disclosure' => '{display_name} may receive compensation for referrals to ProPerX Alliance.',
        ],

        'support_email' => 'info@properx.org',
        'support_phone' => '888-388-1720',

        // Partner logos: PNG or JPG by content, never SVG (it can carry scripts).
        'logo' => [
            'max_kilobytes' => 2048,
            'mime_types' => ['image/png' => 'png', 'image/jpeg' => 'jpg'],
            'directory' => 'partner-logos',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Member area (/member)
    |--------------------------------------------------------------------------
    |
    | The Blade + Livewire area that replaces Nova for the Member role. Off by default;
    | members use Nova while it is off. Each default below is one line to change.
    |
    */

    'member_area' => [
        'enabled' => (bool) env('MEMBER_AREA_ENABLED', false),

        // Header search: own documents (license, tax, certificate) and the library (App\Member\MemberSearch).
        'header_search' => true,

        // "Founding member" badge for individual members: no data source yet (agency people
        // of a founding-rate agency show it).
        'founding_badge_individuals' => false,

        // Not portal data (CE tracking is out of scope; benefit enrollment is not recorded).
        'ce_credits' => false,
        'benefit_statuses' => false,

        // Benefits tab (dashboard): one card per benefit, in this order; no card left hides the
        // tab. 'icon' is a symbol of public/portal/img/icons.svg; 'hidden' => true leaves a card
        // out (kept here to bring it back); 'enroll_url' adds "Enroll" and 'plan_url' "View plan
        // options" (information only: enrolling is "Enroll"; links open in a new tab, each hidden while empty); 'url'
        // (optional) adds a "Learn more" link; 'note' (optional) says who the enrollment form is
        // for. Dental and vision share one form of their own (without health); with health they
        // are added on the health form. The plan options page on properx.org covers health, dental
        // and vision, so the three share it until one gets an address of its own. Every card says "Available" (enrollment is not
        // recorded, see benefit_statuses). The Overview tab lists the same cards' titles.
        'benefits' => [
            ['title' => 'Group health insurance', 'description' => 'Nationwide PPO group health plan — effective January 1, 2027.', 'icon' => 'benefit-health', 'url' => null,
                'enroll_url' => env('BENEFITS_HEALTH_ENROLL_URL') ?: 'https://my-benefits.net/2027-group-health-coverage-enrollment-form/', 'plan_url' => env('BENEFITS_HEALTH_PLAN_URL') ?: 'https://properx.org/benefits/2027-health-plan-options/',
                'note' => 'Dental and vision can be added on this form.'],
            ['title' => 'Group dental', 'description' => 'Annual coverage from $2,000 to $5,000 at group rates.', 'icon' => 'benefit-dental', 'url' => null,
                'enroll_url' => env('BENEFITS_DENTAL_VISION_ENROLL_URL') ?: 'https://my-benefits.net/properx-alliance-dental-vision-only-enrollment/', 'plan_url' => env('BENEFITS_DENTAL_PLAN_URL') ?: 'https://properx.org/benefits/2027-health-plan-options/',
                'note' => 'This form is for dental and vision without health coverage. To add them to health coverage, use the group health form.'],
            ['title' => 'Group vision', 'description' => 'Comprehensive vision benefit at negotiated group rates.', 'icon' => 'benefit-vision', 'url' => null,
                'enroll_url' => env('BENEFITS_DENTAL_VISION_ENROLL_URL') ?: 'https://my-benefits.net/properx-alliance-dental-vision-only-enrollment/', 'plan_url' => env('BENEFITS_VISION_PLAN_URL') ?: 'https://properx.org/benefits/2027-health-plan-options/',
                'note' => 'This form is for dental and vision without health coverage. To add them to health coverage, use the group health form.'],
            ['title' => 'Group pet insurance', 'description' => 'Save up to 40% on pet insurance for your whole family. Provided by PetPartners.', 'icon' => 'benefit-pet', 'url' => null,
                'enroll_url' => env('BENEFITS_PET_ENROLL_URL') ?: 'https://my-benefits.net/pet-insurance-enrollment-form/', 'plan_url' => env('BENEFITS_PET_PLAN_URL') ?: null],
            // Not offered yet (client, Nov 2026): remove 'hidden' to show them again.
            ['title' => 'CRM for agents', 'description' => 'A purpose-built CRM with a member discount, included.', 'icon' => 'benefit-crm', 'url' => null, 'hidden' => true],
            ['title' => 'Business discounts', 'description' => 'VOIP, payroll, office supply and print savings.', 'icon' => 'benefit-discounts', 'url' => null, 'hidden' => true],
        ],

        // "Scanned for malware" wording only once uploads are scanned.
        'malware_scan' => false,

        // Resident and non-resident are licenses (LicenseDocument::LICENSE_TYPES): the upload page
        // also asks for number, state and expiry, prefilled from the profile and kept with the document.
        'license_document_types' => [
            'resident' => 'Resident license',
            'non_resident' => 'Non-resident license',
            'other' => 'Other',
        ],

        // Larger license documents offer only Download: a preview decrypts the whole file in memory.
        'preview_max_kilobytes' => 5120,

        'agency_people' => [
            // The dashboard's upload panel stays the individual members'. Agencies' licensed producers
            // upload on the License documents page; agency employees hold no license.
            'license_upload' => false,
        ],

        'certificate' => [
            // "Membership valid through": paid_through ("paid_through_at", yearly from the
            // payment date) or license_expiry (today's rule). Falls back to the license
            // expiry while there is no Stripe date.
            'valid_through' => 'paid_through',
            // Optional first signature (bottom left), the name set in Lora. Empty in production: Anne
            // Glorioso's (the second) stands alone and the date of issue takes this place.
            'signatory' => env('CERTIFICATE_FIRST_SIGNATORY_NAME')
                ? ['name' => env('CERTIFICATE_FIRST_SIGNATORY_NAME'), 'title' => env('CERTIFICATE_FIRST_SIGNATORY_TITLE') ?: null]
                : null,
            // Optional second signature (bottom right). While empty, the date of issue stands in that place.
            'second_signatory' => env('CERTIFICATE_SECOND_SIGNATORY_NAME')
                ? ['name' => env('CERTIFICATE_SECOND_SIGNATORY_NAME'), 'title' => env('CERTIFICATE_SECOND_SIGNATORY_TITLE')]
                : null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Document encryption and uploads
    |--------------------------------------------------------------------------
    |
    | License and tax documents are encrypted by the application before they are
    | written to storage (on top of Azure server-side encryption). The key falls
    | back to APP_KEY; in production supply a dedicated key from Key Vault.
    | Format: "base64:..." as produced by `php artisan key:generate --show`.
    |
    */

    'documents_encryption_key' => env('DOCUMENTS_ENCRYPTION_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Blind index key
    |--------------------------------------------------------------------------
    |
    | HMAC key for blind indexes of encrypted, searchable fields (NPN, Member ID,
    | certificate number). Separate from APP_KEY; supplied by KEENEY via Key Vault.
    | Rotating it requires recomputing every index.
    |
    */

    'blind_index_key' => env('BLIND_INDEX_KEY'),

    'uploads' => [
        'max_kilobytes' => 10240,
        'mime_types' => [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ],
    ],

    // Lifetime of the signed download routes (URL::temporarySignedRoute) for documents and certificates.
    'temporary_url_minutes' => 5,

    /*
    |--------------------------------------------------------------------------
    | Two-factor authentication
    |--------------------------------------------------------------------------
    |
    | Mandatory for every Nova user, members included (KEENEY platform rule,
    | Spec 8). Setting NOVA_REQUIRE_2FA=false
    | only takes effect when APP_ENV=local, for development convenience.
    |
    | People choose their method (App\Enums\TwoFactorMethod): a passkey, an
    | authenticator app, or a code by email, and may set up several. Emailed
    | codes are the weakest of the three; TWO_FACTOR_EMAIL_CODES=false stops
    | offering and accepting them (people who had only that method set up
    | another one at their next sign-in).
    |
    */

    'require_two_factor' => env('NOVA_REQUIRE_2FA', true),

    'two_factor' => [
        'email_codes' => env('TWO_FACTOR_EMAIL_CODES', true),
        // An emailed code: how long it works, wrong tries before it is void, seconds between sends.
        'email_code_minutes' => 10,
        'email_code_attempts' => 5,
        'email_code_resend_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Membership certificates (Spec 3.6)
    |--------------------------------------------------------------------------
    */

    'certificates' => [
        // The PDF contains PHI: cached only in the private Blob container, never on local disk.
        'disk' => 'azure',
        'directory' => 'certificates',
        'cache_hours' => 24,

        // File name of a PNG of the second signatory's signature (CERTIFICATE_SECOND_SIGNATORY_NAME) in
        // resources/views/pdf/images, transparent, trimmed to the ink. Used only with a second signatory; without
        // it that name is set in Lora, as in the mockup. The first signature, when there is one, is the name set in Lora.
        'signature_image' => env('CERTIFICATE_SIGNATURE_IMAGE') ? resource_path('views/pdf/images/'.env('CERTIFICATE_SIGNATURE_IMAGE')) : null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Public certificate verification
    |--------------------------------------------------------------------------
    */

    'verification' => [
        'requests_per_minute' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Agency enrollment (/join/agency)
    |--------------------------------------------------------------------------
    |
    | Public six-step wizard. "Just me" sends visitors to the individual application
    | on the marketing site (a Gravity Form run by KEENEY, outside the portal). The
    | draft (encrypted) is kept for draft_days after its last save.
    |
    */

    'intake' => [
        // POST /api/intake/individual: paid applications from properx.org (Gravity Forms connector).
        // Off (404) unless enabled.
        'enabled' => (bool) env('INTAKE_ENABLED', false),
        'secret' => env('WP_INTAKE_SECRET'),
        // POST /api/intake/benefit-enrollment: my-benefits.net signs with a secret of its own
        // (another site, another secret). Empty: 404.
        'benefits_secret' => env('BENEFITS_INTAKE_SECRET'),
        // "Set your password" email to new members; off until the portal is announced to them.
        'send_invite' => (bool) env('INTAKE_SEND_INVITE', false),
        'timestamp_tolerance_seconds' => 300,
        'requests_per_minute' => 60,
    ],

    /*
     * Opt-ins from SmartMode CRM (POST /api/webhooks/smartmode/opt-in), authenticated by a shared
     * secret in the "Authorization: Bearer" or "X-Webhook-Secret" header. Empty secret: 404.
     * 'fields' lists, per value, the names it may have in SmartMode's payload (dot notation for
     * nested values; the first one present wins). 'name' is split when first and last are missing.
     */
    'smartmode' => [
        'secret' => env('SMARTMODE_WEBHOOK_SECRET'),
        'fields' => [
            'partner_code' => ['partner_code', 'partner', 'contact.partner_code', 'custom_fields.partner_code'],
            'email' => ['email', 'contact.email'],
            'first_name' => ['first_name', 'firstName', 'contact.first_name'],
            'last_name' => ['last_name', 'lastName', 'contact.last_name'],
            'name' => ['name', 'full_name', 'contact.name'],
            'opted_in_at' => ['opted_in_at', 'created_at', 'date_created'],
            'id' => ['id', 'contact_id', 'contact.id'],
        ],
    ],

    // The 24-month rule (client's answer): an individual membership canceled on properx.org may not
    // apply again, as an individual or through an agency, for this many months (staff can lift it).
    'rejoin' => [
        'wait_months' => max(0, (int) (env('MEMBERSHIP_REJOIN_WAIT_MONTHS') ?: 24)),
    ],

    'registration' => [
        // Off (404) unless enabled: the payment on screen 6 is still a placeholder.
        'enabled' => (bool) env('AGENCY_ENROLLMENT_ENABLED', false),
        // The wizard's new look (Figma "Properx-Membership", docs/agency/wizard-redesign-plan.md): the same
        // component, rules and payment flow with the views in livewire/agency-registration-v2. Off: the
        // current views.
        'wizard_v2' => (bool) env('AGENCY_WIZARD_V2', false),
        'individual_url' => env('INDIVIDUAL_MEMBERSHIP_URL'),
        'draft_days' => 30,
        // Linked from the first consent on screen 6; the pages of properx.org unless set.
        'terms_url' => env('PORTAL_TERMS_URL') ?: 'https://properx.org/terms-of-service/',
        'privacy_url' => env('PORTAL_PRIVACY_URL') ?: 'https://properx.org/privacy-policy/',
        // "Save and continue later": one email per draft in this many minutes, and per IP an hour.
        'continue_link_minutes_between' => 10,
        'continue_links_per_hour_per_ip' => 5,
        // Per IP: page loads, and Livewire round trips (every "Continue", "Back", blurred field).
        'page_requests_per_minute' => 30,
        'livewire_requests_per_minute' => 120,
        // Address suggestions while typing, per IP.
        'address_requests_per_minute' => 60,

        // "My agency" on properx.org/apply (POST /api/intake/agency-start, signed like the intake with
        // WP_INTAKE_SECRET): a new draft prefilled from the site's short block and a one-time link that
        // opens it on screen 2. Off (404) unless enabled; needs AGENCY_ENROLLMENT_ENABLED too.
        'handoff' => [
            'enabled' => (bool) env('AGENCY_HANDOFF_ENABLED', false),
            'link_minutes' => 30,
            'requests_per_minute' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Agency invitations (Agency spec 7)
    |--------------------------------------------------------------------------
    |
    | After an agency is enrolled everyone on it gets a one-time link (only its
    | hash is stored): password, two-factor setup, then (except the principal)
    | the profile check and these consents. Reminders go out on the days of
    | App\Enums\ReminderType::invitation(), the second one copied to the principal.
    |
    */

    // Staff's "Send set-up link" to individual members who have never signed in.
    'member_setup' => [
        'link_days' => 14,
        // Reminders to individual members who never signed in or have no two-factor method
        // (app:send-setup-reminders), three at most. Off until switched on: the first run also
        // reaches everyone who joined long ago.
        'reminders_enabled' => (bool) env('MEMBER_SETUP_REMINDERS_ENABLED', false),
        'reminder_after_days' => 3,
        'reminder_every_days' => 7,
    ],

    'invitations' => [
        'link_days' => 14,
        // Bump the version when the wording or the documents change; it is stored with each acceptance.
        'consent_version' => '2026-11-11',
        'consents' => [
            'terms' => ['label' => 'I agree to the ProPerX Alliance Terms of Service', 'url' => env('PORTAL_TERMS_URL') ?: 'https://properx.org/terms-of-service/'],
            'privacy' => ['label' => 'I have read the ProPerX Alliance Privacy Policy', 'url' => env('PORTAL_PRIVACY_URL') ?: 'https://properx.org/privacy-policy/'],
        ],
        // "New agency enrolled" by email as well as in Nova, when set.
        'staff_email' => env('AGENCY_STAFF_NOTIFICATION_EMAIL'),
        // "Ask for a new invitation": the principal hears of it at most once a day per invitation.
        'renewal_request_hours' => 24,
        'renewal_requests_per_hour_per_ip' => 10,
        // The principal's "Resend invitation" in /member/agency: once per person in this many
        // minutes, and at most this many a principal sends in an hour.
        'principal_resend_minutes' => 60,
        'principal_resends_per_hour' => 20,
    ],

    /*
    | The agency owner's welcome (go-live requirements, "Agency owner welcome"), sent as soon as the
    | enrollment is paid, next to the receipt with the account setup link. The client's text.
    */
    'agency_welcome' => [
        // [Portal Login Link]; the portal's own sign-in page when unset.
        'login_url' => env('AGENCY_WELCOME_LOGIN_URL'),
        // The small group health enrollment application. A path in the image (relative to the
        // application's root) or absolute; missing or unreadable: the email goes without it.
        'attachment' => env('AGENCY_WELCOME_ATTACHMENT'),
        // The email asks the owner to reply with the completed application.
        'reply_to' => env('AGENCY_WELCOME_REPLY_TO'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled jobs
    |--------------------------------------------------------------------------
    |
    | Timezone for "night-time" schedules such as the license expiry job.
    |
    */

    'schedule_timezone' => env('PORTAL_SCHEDULE_TIMEZONE', 'America/New_York'),

    // Database\Seeders\DemoSeeder (fictional people and documents) runs only when this is true.
    // Local development only. With APP_ENV=production (the platform) every demo seeder refuses
    // whatever this says (Database\Seeders\Support\DemoGuard).
    'demo_seed_allowed' => (bool) env('DEMO_SEED_ALLOWED', false),

    // Optional: a real inbox for demo logins. DemoSeeder then creates one account per role on its
    // plus addresses (name+director@, +coordinator@, +compliance@, +member@, +agency@) with random
    // passwords that are never shown: sign in via "Forgot your password?" or app:password-link.
    'demo_login_email' => env('DEMO_LOGIN_EMAIL'),

    // Database\Seeders\PurgeTestDataSeeder: app:purge-test-data run by the platform's seed step (the
    // container cannot run other artisan commands). Read here, not in the seeder: config is cached at
    // container start, so env() returns null there. A dry run unless force; remove the settings afterwards.
    'purge' => [
        // Comma-separated email addresses.
        'emails' => (string) env('PURGE_TEST_DATA_EMAILS', ''),
        // The accounts the demo seeders create (app:purge-test-data --demo).
        'demo' => (bool) env('PURGE_TEST_DATA_DEMO', false),
        'force' => (bool) env('PURGE_TEST_DATA_FORCE', false),
    ],

    // Database\Seeders\AssignExecutiveDirectorsSeeder: app:assign-executive-director run by the platform's
    // seed step, for the same reason as the purge above. "email:Full Name; email:Full Name"; the name is
    // needed only for an account that does not exist yet. Not set: the client's three Executive Directors
    // below. Set but empty: nobody (the run fails), which is what staging and local want, since a new
    // account is emailed its set-password link.
    'assign_executive_directors' => (string) env(
        'ASSIGN_EXECUTIVE_DIRECTORS',
        'aglorioso@shninc.org:Anne Glorioso; aszap@shninc.org:Allie Szczepaniak; agranchi@shninc.org:Angela Granchi',
    ),

    // Scheduled tasks must finish within 120 seconds (KEENEY platform rule). Jobs stop
    // cleanly once this budget is used and the next run continues where they left off.
    'scheduled_task_budget_seconds' => 100,

    /*
    |--------------------------------------------------------------------------
    | Membership payments (Spec 7)
    |--------------------------------------------------------------------------
    |
    | The portal never takes payments; it only mirrors the status sent by Stripe.
    | Past-due members keep full access for the grace period, then are treated
    | as canceled. Login is never blocked.
    |
    */

    'payments' => [
        // Where members settle their dues (e.g. the Stripe customer portal or the application site).
        'payment_url' => env('PAYMENT_PORTAL_URL'),
        // After a failed renewal payment: days of past due with full access, then inactive and the
        // "expired" email (individuals and agencies alike). 0 closes access at once. The older
        // PAYMENT_GRACE_DAYS still counts when MEMBERSHIP_GRACE_DAYS is not set.
        'grace_days' => max(0, (int) env('MEMBERSHIP_GRACE_DAYS', env('PAYMENT_GRACE_DAYS', 14))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Renewals (H1-H3)
    |--------------------------------------------------------------------------
    |
    | Reminders before an agency's or an individual member's paid period ends, by email and in the
    | bell (app:send-renewal-reminders), and while a renewal payment is overdue. Days must be among
    | App\Enums\ReminderType's cases: renewal 30, 14, 7, 3, 1; grace 7, 3, 1.
    |
    */

    // The staff's morning email at 08:00 (app:send-staff-summary): counts of what waits for each
    // person in the roles the Nova bell serves. Off until switched on.
    'staff_summary' => [
        'enabled' => (bool) env('STAFF_SUMMARY_ENABLED', false),
    ],

    'renewals' => [
        'reminder_days' => array_values(array_unique(array_filter(array_map('intval', explode(',', (string) env('AGENCY_RENEWAL_REMINDER_DAYS', '14,7,1')))))),
        // Renewal reminders to individual members (properx.org / Stripe may send their own): off until
        // switched on. Agencies' principals always get theirs.
        'individual_reminders_enabled' => (bool) env('RENEWAL_REMINDERS_INDIVIDUAL_ENABLED', false),
        'grace_reminder_days' => array_values(array_unique(array_filter(array_map('intval', explode(',', (string) env('MEMBERSHIP_GRACE_REMINDER_DAYS', '7,1')))))),
        // Overdue reminders, "expired" and "your agency's membership ended" are emailed only when
        // switched on (off by default, so a deployment never mails people long past due), and only
        // for memberships whose grace period or subscription ended after this moment: the date
        // below, or else the moment app:expire-memberships first ran with emails on (app_markers).
        // Older cases only get their status.
        'expiry_emails_enabled' => (bool) env('MEMBERSHIP_EXPIRY_EMAILS_ENABLED', false),
        'expiry_emails_since' => env('MEMBERSHIP_EXPIRY_EMAILS_SINCE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security (Spec 3.3, 8)
    |--------------------------------------------------------------------------
    |
    | Session settings (timeout, cookie, driver) are owned by the KEENEY platform
    | (15 minutes, database, encrypted, secure); they are not overridden here. In
    | production App\Support\ProductionSafeguards refuses anything weaker: a longer
    | timeout is cut to session_max_minutes, the cookie is always secure and encrypted,
    | and the database is reached over verified TLS or not at all.
    |
    */

    'security' => [
        'login_max_attempts' => 5,
        'login_decay_minutes' => 15,
        // Failed attempts on one account, from any address, within login_decay_minutes.
        'login_account_max_attempts' => 10,

        'password_min_length' => 12,
        // Automatic logoff (HIPAA 164.312(a)(2)(iii)): the longest idle time production allows.
        'session_max_minutes' => 15,
        // Files Livewire keeps while an upload is checked are deleted after this long.
        'temporary_upload_minutes' => 60,

        'hsts_max_age' => 31536000,

        // Content-Security-Policy; report-only mode helps when rolling out changes.
        'csp_enabled' => env('CSP_ENABLED', true),
        'csp_report_only' => env('CSP_REPORT_ONLY', false),
    ],

];
