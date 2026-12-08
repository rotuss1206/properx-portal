# ProPerX Member Portal

Member self-service portal for ProPerX Alliance, a professional association of licensed
insurance agents. Members manage their profile, license data, documents, membership
certificate and notification preferences; staff run the association from the same Nova
panel; agencies enroll several people on one annual invoice.

The platform contract for this repository (pipelines, image, hygiene gate, settings) is in
the root `README.md`, owned by KEENEY. This file describes the application.

## Stack

| Area | Choice |
|---|---|
| Framework | Laravel 13, PHP 8.4 |
| Admin and member area | Laravel Nova 5 (`/nova`), Fortify TOTP two-factor, mandatory for every Nova user |
| Roles | spatie/laravel-permission: Executive Director, Membership Coordinator, Compliance Specialist, Member, Agency Principal, API Service |
| Database | MySQL 8 (TLS with a verified certificate when `MYSQL_ATTR_SSL_CA` is set) |
| Files | Private Azure Blob container (`azure-oss/storage-blob-laravel`), managed identity; Azurite locally |
| Mail | Azure Communication Services (`symfony/azure-mailer`); no PHI in bodies; ProPerX Alliance templates (`resources/views/vendor/mail`, `config portal.brand`) |
| PDF | barryvdh/laravel-dompdf, hardened (`config/dompdf.php`) |
| Public forms | Livewire 4 in CSP-safe mode (`config/livewire.php`), scripts from Livewire's own route with the CSP nonce; agency enrollment at `/join/agency` |
| Payments | Stripe (`stripe/stripe-php`): webhooks for membership status; the agency enrollment's yearly payment with Stripe's Payment Element (card or US bank account). Individual members still pay on properx.org |

Main features: member profiles with encrypted identifiers (blind indexes for lookups),
license and tax documents (encrypted, streamed through short-lived signed routes after a
policy check), a compliance library, membership certificates with public verification,
license expiry reminders, agency membership (agencies, partner codes, pricing, public
enrollment wizard, invitations of the agency's people with one-time links at `/join/invitation/*`), Stripe
payment status, health probes and an audit log.

## Local setup

Requirements: PHP 8.4 with `pdo_mysql`, `gd`, `intl`, `zip`, `bcmath`; Composer 2; Node 22;
MySQL 8. Nova is installed from `nova.laravel.com`, so Composer needs your own Nova
credentials locally (`composer config http-basic.nova.laravel.com <email> <license-key>`,
stored in your user Composer config, never in the repository).

```bash
composer install
npm install
npm install -g azurite                           # Blob emulator, once (not a project dependency)
cp .env.example .env
php artisan key:generate                         # local .env only; never on the platform
npm run azurite                                  # starts the emulator, in its own terminal
php artisan app:storage:init                     # creates the local container
php artisan migrate:fresh --seeder=DemoSeeder    # fictional data, needs DEMO_SEED_ALLOWED=true
npm run build
```

Set in `.env` at least: `DB_*`, `AZURITE_CONNECTION_STRING` (the value in `.env.example`),
`BLIND_INDEX_KEY` (`php -r "echo 'base64:'.base64_encode(random_bytes(32));"`),
`MAIL_MAILER=log`, `DEMO_SEED_ALLOWED=true` and `DEMO_LOGIN_EMAIL` (below).

Demo data is fixed fictional data (no Faker, so it also seeds where dev dependencies are absent)
and the seeder is idempotent. Its `@properx.test` people (`director@`, `coordinator@`,
`compliance@`, `member01@` … `member30@`, agency principals `principal01@` … `principal03@`) have
the password `password` with `APP_ENV=local` only, and random unknown passwords anywhere else.

For a real inbox, set `DEMO_LOGIN_EMAIL=you@example.com` before seeding: the seeder adds one account
per role on its plus addresses (`you+director@`, `you+coordinator@`, `you+compliance@`,
`you+member@`, `you+agency@`, the last one leading a two-person "Demo Agency (you)" of its own) and lists only their email
addresses. No password is ever printed: set one with "Forgot your password?" on the login page, or,
if email is not delivered, print a one-time link with `php artisan app:password-link <email>`
(single use, 60 minutes, audited, never logged). Two-factor setup is asked on first login.

Background work, which the platform runs in production:

```bash
php artisan queue:work
php artisan schedule:work
```

Reference data (roles, permissions, the API Service system account) ships as migrations
(`seed_reference_data`, from `App\Services\ReferenceData`), because the pipeline runs only
`migrate --force`; new roles or permissions come with a new migration. `DatabaseSeeder` applies the
same data and is safe everywhere. `DemoSeeder` refuses to run unless `DEMO_SEED_ALLOWED=true`, which
is never set on the platform.

## Staff accounts and the Executive Director

The Executive Director creates the other staff accounts in Nova (Administration → Staff) with the
Membership Coordinator or Compliance Specialist role. Nobody types a password for them: the new
account gets an email with a single-use link to set its password (Nova's password reset page), then
sets up two-factor authentication on first login. If the email does not arrive, use "Forgot your
password?" or `php artisan app:password-link <email>`.

The Executive Director role is never assigned, changed or removed in Nova (the form does not offer it
and the server rejects it). It is managed on the server only:

```bash
php artisan app:assign-executive-director jane@example.com --name="Jane Doe"   # creates the account if needed
php artisan app:assign-executive-director jane@example.com --revoke            # takes the role away
```

- Without an account for the email, it is created with a random unknown password (`--name` required)
  and the set-password email is sent; an existing staff account is promoted (its other role is replaced).
  Member and API Service accounts are refused.
- `--revoke` leaves the account without a role, so it can no longer sign in; the last Executive Director
  cannot be revoked (assign another one first). Executive Director accounts cannot be deleted in Nova.

Test accounts are removed with `php artisan app:purge-test-data`: only the accounts listed by `--email`,
`--domain` (member accounts only), `--file` (one email per line) or `--demo` (the demo seeders' accounts),
with their profiles, documents and stored files, agencies left without people, drafts, invitations, intake
submissions and notifications. A dry run unless `--force`; never the API Service account or the last
Executive Director; Stripe is not called; one audit record with counts.
- It asks for confirmation; `--force` skips the question (for scripted use). Every run that changes
  something is audited (`executive_director_assigned` / `executive_director_revoked`, plus `role_changed`).
  No password is printed.

## Content Security Policy

`App\Http\Middleware\SecurityHeaders` sends a strict policy (scripts by nonce, no `unsafe-eval`, no third
parties). One page adds Stripe, as Stripe documents for Stripe.js and the Payment Element: the agency
enrollment, `/join/agency` (route `join.agency`) only:

| Directive | Added on `/join/agency` |
|---|---|
| `script-src` | `https://js.stripe.com https://*.js.stripe.com` |
| `frame-src` | `'self' https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com https://m.stripe.network` (card fields, 3D Secure, bank connection) |
| `connect-src` | `https://api.stripe.com https://m.stripe.network` |

The same page sends `Permissions-Policy: ... payment=(self "https://js.stripe.com")` (Stripe's guidance for the Payment Element); every other page keeps `payment=()`.

The member's billing page, `/member/billing` (route `member.billing`), adds one source to `form-action`:
`https://billing.stripe.com`. Its "Manage payment method" form is answered with a redirect to Stripe's
Customer Portal, and browsers check that redirect against `form-action`. The page loads nothing of Stripe's.

Nothing else changes: no `unsafe-*` sources, and every other page keeps the strict policy.
`Permissions-Policy` keeps `payment=()`, so wallets (Apple Pay, Google Pay) stay off; the browser logs a
harmless notice about it on that page.

## Agency pages, new look (`AGENCY_WIZARD_V2`)

One switch, off by default. It changes how pages look, never what they do.

**What it turns on**

- `/join/agency`, the six-step enrollment: new layout (header with "Saved" and "Finish later", progress, cards, a
  price card), field masks while typing (phone, ZIP, NPN, FEIN, website, email; the server checks the same rules as
  before), a Card / Bank account (ACH) choice above Stripe's payment fields, the credit card surcharge shown before
  Pay, "Welcome back" after a "Finish later" link, the confirmation with the card brand and last four.
- `/member/agency` for agencies' principals: the people table, Remove as a dialog, a billing summary and the agency
  profile form; "Add people" with the cost in a "Confirm and pay" dialog. Payment method and invoices stay on
  `/member/billing`.
- Assets: `public/portal/join-v2.css`, `agency-v2.css`, `join-masks.js`, `join-steps.js`, `join-payment-v2.js`, the
  self-hosted fonts Geist and Montserrat (`public/portal/fonts`, SIL Open Font License). No new third-party sources:
  the Content Security Policy is the same with the switch on or off.

Unchanged: routes, the enrollment draft and its continue links (a draft saved in one look opens in the other),
prices, Stripe calls, emails, Nova and the database (no migration).

**Testing it on production safely**

1. Before production, on staging with Stripe test keys: enroll an agency with a test credit card (surcharge line
   shown), a debit card (none), `4000 0000 0000 0002` (declined, message stays), `4000 0027 6000 3184` (3D Secure)
   and a test bank account (the processing page); "Finish later", then the emailed link ("Welcome back"); as the new
   principal, `/member/agency`: Remove → the dialog → "Keep", and "Add people" → "Review the cost" → the dialog
   without paying.
2. On production, set `AGENCY_WIZARD_V2=true` and restart, at a quiet time. It applies to every visitor at once
   (there is no per-user preview), so check right away: `/join/agency` steps 1 to 6 without paying; then as a
   principal of the team `/member/agency` and the Add people dialog without paying. A real enrollment is the go-live
   smoke test (`docs/go-live` step 9, agency): pay, cancel in Nova ("Cancel agency membership", now), refund in
   Stripe.
3. Browser console on these pages: no Content Security Policy errors.

**Rolling back**

Set `AGENCY_WIZARD_V2=false` (or empty) and restart. Nothing has to be undone: no data is stored for the new look
("Welcome back" is a one-time session flash), and enrollments in progress continue in the current look from where
they were.

## Tests

```bash
php artisan test
vendor/bin/pint --test
```

Tests use SQLite in memory and a fake Blob disk. `AzuriteIntegrationTest` runs only when
Azurite is up. The pipeline does not run the suite yet, so run it before every push.

## Settings

Production values are App Service settings and Key Vault references (root `README.md`,
"Settings you get"). Application settings beyond the platform's, all listed in
`.env.example` with empty values:

| Setting | Purpose |
|---|---|
| `BLIND_INDEX_KEY` | HMAC key for blind indexes of encrypted fields (separate from `APP_KEY`) |
| `DOCUMENTS_ENCRYPTION_KEY` | App-level encryption of license and tax documents (falls back to `APP_KEY`) |
| `API_SERVICE_KEY` | API key for external callers of `/api/service/*` (later `/api/intake/*`); `php artisan app:api-key:rotate`, quarterly. Not needed by the Stripe webhook |
| `STRIPE_WEBHOOK_SECRET`, `PAYMENT_PORTAL_URL` | Stripe membership payment status |
| `MEMBERSHIP_GRACE_DAYS` | Days a member or an agency keeps full access after a failed renewal payment (14); then the membership expires and the "expired" emails go. `0` closes access at once. The older `PAYMENT_GRACE_DAYS` still counts when this is not set |
| `AGENCY_RENEWAL_REMINDER_DAYS` | Renewal reminders before the paid period ends, for agencies and individual members with a Stripe subscription (`14,7,1`; allowed 30, 14, 7, 3, 1). Scheduled: `app:send-renewal-reminders`, hourly 07:00-09:00 |
| `MEMBERSHIP_GRACE_REMINDER_DAYS` | Reminders while a renewal payment is overdue, days before access ends (`7,1`; allowed 7, 3, 1). Scheduled with the expiry: `app:expire-memberships`, hourly |
| `RENEWAL_REMINDERS_INDIVIDUAL_ENABLED` | `false` by default: `app:send-renewal-reminders` reminds only agencies' principals. `true` also reminds individual members with an active Stripe subscription (14/7/1 days before, email and the bell); leave it off while properx.org or Stripe sends its own renewal emails |
| `MEMBERSHIP_REJOIN_WAIT_MONTHS` | The client's 24-month rule (empty = 24): after properx.org reports a canceled individual subscription (`POST /api/intake/cancellation`, plugin 2.1.0 "Send cancellations to the portal", same signature as the intake), the member keeps access until the paid period ends and may not apply again (properx.org, agency enrollment, "Move to an agency") for this many months. Staff lift it per member in Nova ("Lift rejoin wait", reason audited) |
| `STAFF_SUMMARY_ENABLED` | `true`: the staff's morning email at 08:00 (`app:send-staff-summary`): what waits for each Membership Coordinator and Executive Director, as counts, only when something does. Off by default |
| `MEMBERSHIP_EXPIRY_EMAILS_ENABLED` | `false` by default: `app:expire-memberships` changes statuses but sends no "expired" or overdue emails (it logs how many it kept back). Turn on in production once the texts are approved |
| `MEMBERSHIP_EXPIRY_EMAILS_SINCE` | Optional date. Only memberships whose grace period ends after it get an email; older cases change status silently. Empty: the first run with emails on records its own time (table `app_markers`), so the first run after a deployment never mails people who lapsed long ago |
| `STRIPE_SECRET` | Stripe secret (or restricted) key. Reads a new member's subscription; with agency enrollment on, also creates the agency's customer and subscription (Customers and Subscriptions write; Prices, Products, Invoices, PaymentIntents and ConfirmationTokens read) |
| `STRIPE_KEY` | Stripe publishable key of the same account: the payment form on `/join/agency` |
| `STRIPE_PORTAL_CONFIGURATION` | Optional Stripe Customer Portal configuration (`bpc_…`) for "Manage payment method" on `/member/billing`; empty uses the account's default (payment method and invoices only, no cancelling or plan changes). The restricted key also needs Customer portal write and PaymentMethods read |
| `STRIPE_PRICE_AGENCY_*` | Optional Stripe price IDs for agency membership (lookup keys otherwise). After deployment, `php artisan app:stripe:agency-prices` checks the six prices and the "Credit card surcharge" product |
| `AGENCY_ENROLLMENT_ENABLED` | `true` opens the public agency enrollment wizard at `/join/agency`; off (404) by default. Livewire's script and updates use the fixed paths `/livewire/livewire.min.js` and `/livewire/update` (`AppServiceProvider`: Livewire 4's default `/livewire-<hash of APP_KEY>/` paths broke under the build-time route cache); file uploads keep `/livewire-<hash>/upload-file`. The ingress must pass both through. The Stripe webhook needs the events `invoice.paid` and `invoice.payment_failed` (already sent for members) |
| `AGENCY_WIZARD_V2` | `true` shows the agency pages in their new look: the enrollment at `/join/agency` and the principal's `/member/agency` with "Add people". Same steps, rules, data and Stripe calls; views and styles only. Empty or `false`: the current look. See "Agency pages, new look" below |
| `AGENCY_HEALTH_ENROLLMENT_CLOSES_AT` | Optional moment (Eastern time) after which the enrollment says the 2027 group health plan takes no more enrollments; empty = 2026-12-20 23:59:59. Display only |
| `PORTAL_TERMS_URL`, `PORTAL_PRIVACY_URL` | Terms of Service and Privacy Policy linked from the enrollment's consents and from the last step of an agency invitation; properx.org's pages by default |
| `AGENCY_STAFF_NOTIFICATION_EMAIL` | Optional address that also gets "New agency enrolled" by email (staff always see it in Nova) |
| `AGENCY_SURCHARGE_EXEMPT_STATES` | Optional, comma-separated two-letter states (e.g. `CT,MA`): agencies whose legal address is there pay no credit card surcharge. Empty by default |
| `INDIVIDUAL_MEMBERSHIP_URL` | Individual application on the marketing site ("Just me" on `/join/agency`) |
| `AGENCY_HANDOFF_ENABLED` | "My agency" on properx.org/apply: `POST /api/intake/agency-start` (signed with `WP_INTAKE_SECRET`) opens a new, prefilled agency enrollment on its step 2 through a one-time link (30 minutes). Needs `AGENCY_ENROLLMENT_ENABLED`; off (404) while unset |
| `PORTAL_SUPPORT_URL` | "Contact support" on the sign-in page (`https://` or `mailto:`); a notice is shown without it |
| `PORTAL_BILLING_PATH` | Nova path of the future Billing page; the member sidebar hides "Billing" until it is set |
| `MEMBER_AREA_ENABLED` | `true` opens the new member area at `/member` and sends members there from Nova (User Security and sign-out stay in Nova). The profile with contact, business, license, security and notification sections is at `/member/profile`; license documents (list, upload, withdrawing a pending one) are at `/member/license-documents`; the certificate (options, live preview, PDF download) is at `/member/certificate`; the compliance library (categories, search, details, preview) is at `/member/library`; tax documents are on the dashboard's Documents tab; billing (plan, payment method, invoices from Stripe, "Manage payment method" through Stripe's Customer Portal) is at `/member/billing`; the agency principal's agency (summary, people, invitations, agency details) is at `/member/agency`. Off by default; members then use Nova |
| `CERTIFICATE_FIRST_SIGNATORY_NAME`, `CERTIFICATE_FIRST_SIGNATORY_TITLE` | Optional first signature on the certificate (bottom left, the name set in type, the title under a line). Production: empty, no first signature: the date of issue stands in its place |
| `CERTIFICATE_SECOND_SIGNATORY_NAME`, `CERTIFICATE_SECOND_SIGNATORY_TITLE` | Second signature on the certificate (bottom right, over a line with the name and title under it; with a first signature too, the date of issue moves to the bottom line). Production: `Anne Glorioso`, `Founder and CEO`. Empty: the date of issue stands in its place |
| `CERTIFICATE_SIGNATURE_IMAGE` | File name of the second signatory's signature (transparent PNG) in `resources/views/pdf/images`, used only with `CERTIFICATE_SECOND_SIGNATORY_NAME`. Production: `signature-anne-glorioso.png`. Empty: the name is set in type. The first signature, when set, is always set in type |
| `AZURE_CLIENT_ID` | Client ID of a user-assigned managed identity, if one is used |
| `NOVA_LICENSE_KEY` | Nova licence key |
