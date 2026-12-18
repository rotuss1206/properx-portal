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
| Admin and member area | Laravel Nova 5 (`/nova`); two-factor authentication mandatory for every Nova user, by passkey (laravel/passkeys), authenticator app (Fortify TOTP) or emailed code |
| Roles | spatie/laravel-permission: Executive Director, Membership Coordinator, Compliance Specialist, Member, Agency Principal, Partner, API Service |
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
same data and is safe everywhere. `DemoSeeder` refuses to run unless `DEMO_SEED_ALLOWED=true`. With
`APP_ENV=production` (the platform's app and its staging slot, which share the production database)
`DemoSeeder` and every seeder it calls (staff, members, agencies, library, demo logins, demo files)
refuse even with `DEMO_SEED_ALLOWED=true`, also when run alone with `--class`
(`Database\Seeders\Support\DemoGuard`). The demo accounts were removed from production on
2026-11-27 with `PurgeTestDataSeeder`; this keeps them from coming back.

## Agencies created by staff

An agency created in Nova (Agencies → Create) starts **Pending**, with an existing individual member
as its principal and no Stripe subscription. Nothing is emailed and nobody is billed until staff run
**Send activation email** on it (Membership Coordinator or Executive Director; it can be sent again).
The principal then signs in and opens **Activate your agency** (`/member/agency/activate`, also linked
from My agency): they add the people joining (at least one more, as in the enrollment), see the first
year's dues (tier, rate type, partner code and the credit card surcharge priced as on `/join/agency`),
give the same four consents and pay by card or US bank account. The payment waits in
`agencies.activation` (encrypted); once Stripe confirms it, from the page or the `invoice.paid`
webhook (`properx_kind = agency_activation`), the agency becomes Active with its customer,
subscription and paid period, the people are created and invited, the principal gets the welcome and
the receipt (no setup link: their account exists), and staff get "Agency activated". The principal's
individual membership is **not** canceled by the portal: if they pay for one on properx.org, cancel
it there. A failed bank payment opens the page again and emails the principal.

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
- It asks for confirmation; `--force` skips the question (for scripted use). Every run that changes
  something is audited (`executive_director_assigned` / `executive_director_revoked`, plus `role_changed`).

On the platform (no artisan there), `Database\Seeders\AssignExecutiveDirectorsSeeder` assigns the role from the
seed step (`seed AssignExecutiveDirectorsSeeder <run-id>`). It reads `ASSIGN_EXECUTIVE_DIRECTORS`
(`portal.assign_executive_directors`): `email:Full Name; email:Full Name`, the name needed only for an account
that does not exist yet. With the setting absent it assigns the client's three Executive Directors (Anne
Glorioso, Allie Szczepaniak and Angela Granchi, the default in `config/portal.php`); set it empty wherever they
must not get an account and its set-password email (staging, local). It never revokes. A repeat (slot restart) leaves someone who already has the role as
they are and sends no second email. A non-zero exit (nobody listed, an invalid email, a missing name, a
member's account) fails the run; the people before the failing one are already done.
  No password is printed.

## Members who never set up their account

A member created from a paid application gets a password link that expires after an hour (with
`INTAKE_SEND_INVITE`). For individual members who missed it, staff use **Send set-up link** on the
member profile (also on several at once); the "Account: Individual, never signed in" filter lists them.
The email carries a one-time link valid for `portal.member_setup.link_days` (14) days to a page that
sets the password, then the two-factor setup. A newer link replaces the older one. It is offered only
for individual members whose account has never been signed in to; agency people use **Resend
invitation**. Audited as `member_setup_link_sent` and `member_setup_password_set`.

**Resend activation email** on Member Accounts does this for one or many accounts and picks the email: a new
invitation for agency people who have not accepted or never signed in, a new set-up link for individual members who never signed
in, the sign-in page for members without a two-factor method. Accounts already set up or disabled are skipped.
The "Account set-up" filter there lists who to select (all, or only those with a verified license).

**Reminders** (`app:send-setup-reminders`, hourly 10:00-12:00, off unless `MEMBER_SETUP_REMINDERS_ENABLED`)
go to individual members who never signed in (with a new set-up link, which replaces the older one) or who
signed in but have no two-factor method (with the sign-in page). The first goes 3 days after the account was
created, then one a week, three at most (`portal.member_setup`); none within a week of a link staff sent, and
none to disabled accounts or ended memberships. They are listed under Reminder History. The first run also
reaches members who joined long ago: count them first with `php artisan app:send-setup-reminders --dry-run`.

## Test accounts

Test accounts are removed with `php artisan app:purge-test-data`: only the accounts listed by `--email`,
`--domain` (member accounts only), `--file` (one email per line) or `--demo` (the demo seeders' accounts),
with their profiles, documents and stored files, agencies left without people, drafts, invitations, intake
submissions and notifications. A dry run unless `--force`; never the API Service account or the last
Executive Director; Stripe is not called; one audit record with counts.

On the platform (no artisan there), `Database\Seeders\PurgeTestDataSeeder` runs it from the seed step
(`seed PurgeTestDataSeeder <run-id>`). It reads `portal.purge` (config, cached at container start):
`PURGE_TEST_DATA_EMAILS` (comma-separated), `PURGE_TEST_DATA_DEMO` (`true` = `--demo`) and
`PURGE_TEST_DATA_FORCE` (`true` = `--force`; otherwise a dry run). Run it once without force and read the
log, then with force. A non-zero exit (nothing selected, an invalid email, every Executive Director)
fails the run. A repeat (slot restart) reports "Nothing to remove." Clear the three settings afterwards.

## Partner area

MGA/FMO partners of ProPerX Alliance (the partner codes, e.g. `properx.org/partners/boost/`) sign in at
`/partner` to see their results (Partner Pages build brief, "Page 3"). Off (404) until `PARTNER_AREA_ENABLED=true`.

| Page | What it has |
|---|---|
| `/partner` | Counts for this month, to date and month by month (joined as members; opted in once `PARTNER_OPT_INS_ENABLED=true`). Counts only: a partner never sees an agent's or member's name or any other detail of a person (client decision, December 2026); an agency owner sees their own people in the member area. Each month's report as a PDF (`/partner/report/{Y-m}`, built on request, audited `partner_report_downloaded`) |
| `/partner/share-kit` | The partner's links (the same addresses the ProPerX Partner Pages plugin publishes, with `utm_*` tags per channel), its QR code as PNG and SVG, a one-page flyer (PDF) and ready-to-send emails, posts and a text message |
| `/partner/account` | Contact details and logo (shared by the partner's logins), who can sign in, the person's own password |

- **Logins.** The Partner role: an account of its own (never a member or staff account), tied to one partner code
  (`users.partner_code_id`), several per partner. Staff with `partner-codes.manage` create them in Nova
  (Agencies → Partner Logins, or from the partner code). Nobody types a password: the person gets the "Set your
  password" email, then sets up two-factor authentication, which is mandatory as everywhere else. Nova and `/member`
  are closed to partner logins (`SendPartnersToPartnerArea`).
- **What counts** (`App\Partner\PartnerResults`). *Opted in* (hidden on the dashboard, the report and the partner
  code in Nova until `PARTNER_OPT_INS_ENABLED=true`, to be set once SmartMode CRM reports opt-ins): one row per partner and person, the email kept as a
  blind index only. Opt-ins are kept in SmartMode CRM, which posts each one to
  `POST /api/webhooks/smartmode/opt-in` (off until `SMARTMODE_WEBHOOK_SECRET` is set; the secret travels in
  `Authorization: Bearer ...` or `X-Webhook-Secret`, never in the address; JSON or form fields, mapped by
  `portal.smartmode.fields`: partner code, email, first and last name or one name, optional date and id). **The
  field names are a first guess: set them from a real SmartMode payload before turning it on.** properx.org can
  report the same thing with `POST /api/intake/partner-opt-in` (signed like the other intake calls). *Joined*:
  individual members whose application carried the partner's code (`member_profiles.partner_code_id`, set by the
  intake; the first partner stays; earlier applications were credited from the audit log by the migration) and the
  people of agencies enrolled with the code, once the agency has paid. *Enrolled in group health*: my-benefits.net
  reports each completed enrollment form with `POST /api/intake/benefit-enrollment` (`email`, `benefit` = `health`,
  optional `entry_id` and `enrolled_at`; signed like the intake calls with that site's own `BENEFITS_INTAKE_SECRET`;
  needs `INTAKE_ENABLED`). Only that the email enrolled and when is kept (`benefit_enrollments`, blind index); the
  partner's count is its members among them: one figure to date, never by month, and below
  `portal.partner_area.health_enrollment_min_count` (5) only "Fewer than 5", because a partner often knows which
  of its agents joined and a small count would say who enrolled. Shown
  once `PARTNER_HEALTH_ENROLLMENT_ENABLED=true`; until then the dashboard says when open enrollment ends (`App\Support\HealthEnrollment::forPartners`). **my-benefits.net
  does not send these yet: its connector is still to be built.**
- **The partner's page on properx.org.** "Send to properx.org" on a partner code (`partner-codes.manage`,
  `App\Partner\PartnerPagePublisher`) creates the partner in the ProPerX Partner Pages plugin over the WordPress
  REST API (`/wp-json/wp/v2/properx_partner`): name, code, the partner rate, website, the plugin's default
  disclosure and the uploaded logo (a JPG is converted to PNG). It arrives as "Pending Review" and is approved in
  WordPress, which publishes the page, short link, QR codes and launch kit; the portal never approves. Without a
  logo, WordPress keeps it a draft. A code that is already there (BOOST) is linked, not changed. Run again, the
  action reads the status ("On properx.org" on the partner code). Needs `PARTNER_SITE_SIGNING_SECRET`: the
  secret shared with the plugin (1.4.0 or later; WordPress: Partners > Portal connection, where the user the
  requests act as is chosen too). Every request is signed with it (`App\Partner\PartnerSiteSignature`:
  HMAC-SHA256 over the method, address, body, a timestamp and a single-use nonce, in `X-PPX-*` headers), so no
  password travels and a captured request can be neither replayed nor changed; the site lets a signed request
  only read and save partners and upload a logo. Without a secret it falls back to `PARTNER_SITE_API_USER` and
  `PARTNER_SITE_API_PASSWORD` (a WordPress application password of a Partner Staff user), which works only
  where the host passes the `Authorization` header on (properx.org's does not). When WordPress refuses the
  list of draft partners ("400, status": the request ran as nobody), the portal asks the plugin one signed
  question (`users/me`, an address the plugin never allows) and says which it is: the signature was accepted but
  the user was not applied (plugin older than 1.5.2), or the signature never reached the plugin. Codes must be 3 to 15
  letters or numbers there. Audited `partner_page_sent` / `partner_page_linked`.
- **Staff** see the same dashboard and reports from the partner code in Nova ("Open this partner's dashboard",
  `/partner-results/{id}`, policy `partner-codes.view`), also while the partner area is off. "Active" off pauses a
  partner: the code stops giving the rate; its logins keep their results and see a notice.
- **Not in it:** compensation (no terms yet; shown nowhere) and the monthly email on the 1st.
- **Share kit wording is a draft** (`App\Partner\ShareKit`, the flyer in `resources/views/pdf/partner-flyer.blade.php`):
  it restates the brief's facts, but the brief's "approved wording" section was not available. Have ProPerX approve it
  before turning the area on.
- **Logos** are PNG or JPG by content (never SVG), stored under a random name in the private Blob container and
  shown through `/partner-logo/{id}` to that partner's logins and to staff. The partner's page on properx.org keeps
  its own copy in WordPress, sent once by "Send to properx.org"; a logo changed later is replaced there by hand. An
  uploaded logo is never drawn into a PDF (platform rule for dompdf), so the flyer names the partner in type.

## License copy: optional while enrolling, asked for in the member area

Since December 2026 (the client's decision) nobody has to upload a license copy to join:

- **Individual members** apply on properx.org. The portal has always taken the application
  (`POST /api/intake/individual`) and the copy (`POST /api/intake/license-copy`) as two calls, so an
  application without a copy needs nothing here: make the upload field optional in the Gravity Form
  and the plugin simply sends no copy.
- **Agencies**: the copy is optional in the enrollment (both looks), Activate your agency and Add people
  (`App\Support\LicenseCopy`, `agency.require_license_copy`, off). `AGENCY_REQUIRE_LICENSE_COPY=true`
  brings back "every producer's copy before the agency pays".

A licensed person without a copy on file whom staff have not verified yet (`MemberProfile::needsLicenseCopy()`:
no resident or non-resident license document that is pending or approved; a rejected one and an "Other" file
do not count; agency employees never) sees **License copy needed** above every member-area page with
"Upload license" (`App\Support\LicenseCopyNotice`, `x-member.license-banner`), and the same on the
dashboard's License verification card. The upload sends the license to staff's verification queue as before;
the notice ends once a copy is on file or staff mark the license Verified. Meanwhile **no membership
certificate is issued** (`CertificateGeneratorService::assertEligible`, so the PDF, the PNG and staff's
download in Nova alike): the certificate page and the dashboard card say "A certificate cannot be issued until
a copy of the license is on file." A copy that waits for review is enough; a certificate issued earlier still
verifies at `/verify-certificate`. Nothing else is closed to the member, and no email is sent. The agency's principal sees "License copy needed" beside each such person on
`/member/agency`, with a filter of that name. Members who still use Nova (`MEMBER_AREA_ENABLED` off) do not
get the notice. Tests: `tests/Feature/Member/LicenseCopyNoticeTest.php`.

## Announcements

News for members (a new benefit, a deadline): Nova → News → Announcements, for the Membership Coordinator
and the Executive Director (`announcements.manage`, seeded by migration). An announcement has a title, a
plain-text body (line breaks kept, everything escaped), an optional `https://` link with its text, "Publish
at" (empty: a draft; a future time: scheduled) and an optional "Expires at". Every member sees the five
newest published ones as **News from ProPerX** at the top of the dashboard's Overview, marked "New" for 14
days (`App\Member\Announcements`). The same for every member: there is no audience choice, and nothing
about one person belongs in one. Not in it yet: an email or a bell notification when one is published (the
"General announcements" notification preference still has nothing behind it). Tests:
`tests/Feature/Member/AnnouncementsTest.php`.

## Header: help and notifications

Next to the bell, every header (member area, partner area, Nova) has a help button: a small panel with the
membership team's phone and email (`portal.help`) and, when `PORTAL_SUPPORT_URL` is an `https://` or `mailto:`
address, a "Contact support" link. The sign-in pages show the same in a dialog behind "Need help? Contact support"
(`public/portal/login-page.js`), for people who cannot get in. The notifications drawer has "Mark all read" and "Clear read": the latter
deletes the person's read notifications (member area: `POST /member/notifications/clear-read`; Nova: its own
notifications, one by one) and leaves unread ones.

## Access and accountability safeguards

Added after the HIPAA review of December 2026 (`tests/Feature/Security/AccountSafeguardsTest.php`):

- **Record views are audited.** Opening a member, profile, license document or tax document in Nova that is not
  your own writes `record_viewed` (`App\Nova\Resource::$auditsViews`). Lists and search results are not logged.
- **Accounts are disabled, not deleted.** "Disable account" / "Enable account" on Staff, Members and Partner
  logins (`App\Auth\AccountAccess`, `UserPolicy::disable`): the person is signed out everywhere and
  `RejectDisabledAccounts` answers any later sign-in with an "Account disabled" page. A staff account or partner login that
  has ever acted in the portal can no longer be deleted, and `audit_logs.actor_id` keeps the account number of
  anyone who is.
- **A changed password signs out every other session** of that person (`UserObserver`), whoever changed it.
- **Sign-in monitoring.** `login_failed`, `login_locked_out` and `mfa_challenge_failed` are audited without the
  address typed. Besides 5 failures per IP, one account locks after 10 failures from any address
  (`portal.security.login_account_max_attempts`). Passwords need 12 characters.
- **A deleted member's files go with the account**: license copies, tax documents and cached certificates.
- **Temporary uploads** are deleted after an hour (`app:prune-temporary-uploads`, every 30 minutes).
- **Production refuses weak settings** (`App\Support\ProductionSafeguards`): the session cookie is always secure
  and encrypted and idle time is at most 15 minutes, whatever `SESSION_*` say; and the database is reached over
  verified TLS or not at all. **Without `MYSQL_ATTR_SSL_CA` the production app does not connect to MySQL.**

Not covered here, by decision or because it is outside the code: a retention schedule, malware scanning of uploads,
and replay protection on the SmartMode webhook.

## Two-factor methods

Everyone must have at least one method and may have several (`App\Enums\TwoFactorMethod`, strongest first):

| Method | Shown as | At sign-in |
|---|---|---|
| Passkey | Strongest protection | "Sign in with a passkey" on the sign-in page: one step, no password and no code. The device always asks for fingerprint, face or PIN |
| Authenticator app | Strong protection | Password, then the app's 6-digit code (Fortify's page) |
| Emailed code | Basic protection | Password, then a 6-digit code sent to the account's address (10 minutes, 5 tries, one email a minute) |

- **Setup** (`/security/setup-2fa`, `TwoFactorSetupController`): the person picks a method from a list that says
  how secure each one is, follows its steps (the app and the passkey have illustrated guides,
  `public/portal/img/2fa`), and saves 8 recovery codes after the first method. The same address later lists their
  methods, adds another or removes one: never the last (`KeepRequiredTwoFactor`, `KeepLastPasskey`), and with the
  password again once it is no longer fresh. Members reach it from Profile > Security, partner logins from their
  account page, staff from the account menu ("Sign-in methods").
- **A password never signs in alone.** Someone without the app has no TOTP secret, so Fortify would let them in
  after the password; `App\Auth\RedirectToSecondStep` sends them, still signed out, to `/security/sign-in`
  (`SignInVerificationController`): the emailed code, a recovery code, or their passkey. Someone whose only method
  is a passkey gets no code to guess there.
- **Passkeys** use laravel/passkeys' own actions and login controller on the portal's routes
  (`routes/security.php`); Fortify's passkey feature stays off, so Nova shows no passkey screens of its own. A
  passkey is bound to the host of `APP_URL`: it works only on that address, over HTTPS (or `localhost`).
  Changing the portal's host name orphans every passkey; people then sign in with a recovery code or another method.
- **Emailed codes are the weakest method**: the mailbox that receives the code also receives password resets.
  People who have only this method see a notice asking them to add a stronger one.
  `TWO_FACTOR_EMAIL_CODES=false` stops offering and accepting them; people who had nothing else set up another
  method at their next sign-in.
- **Locked out** (no method left and no recovery code): an Executive Director runs **Reset two-factor** on the
  person's account in Nova (Staff, Members or Partner logins; `App\Nova\Actions\ResetTwoFactor`,
  `App\Auth\TwoFactorReset`, `UserPolicy::resetTwoFactor`). It removes every method and the recovery codes and signs
  the person out everywhere; the password stays. It runs on one account or on several ticked on a list (not
  with "Select all" matching); accounts with nothing to reset, and one's own, are skipped. They are emailed (`TwoFactorWasReset`), since the request may not
  have come from them, and set up a method again at their next sign-in. No other role has it, and nobody can run it
  on their own account. Confirm who is asking before running it: until the person signs in again, their password
  alone opens the account.
- Audit: `mfa_enrolled` and `mfa_disabled` carry `method` (`passkey`, `app`, `email`) in their details; `mfa_reset`
  carries the `methods` removed and the number of `passkeys`.

Tests: `tests/Feature/Security/TwoFactorSetupTest.php`, `TwoFactorMethodsTest.php` (the latter registers and uses
a real passkey with a software authenticator, `tests/Concerns/FakesPasskeys.php`).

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

## Address lookup (`AZURE_MAPS_KEY`)

On screen 3 of the enrollment's new look, the legal address is completed and checked with Azure Maps Search
(`App\Services\Addresses\AddressLookup`, API version 2026-01-01). Empty key: off, addresses are typed as before.

- While the street is typed, matching US addresses are listed; choosing one fills street, city, state and ZIP.
  The browser asks the portal (`POST /join/agency/addresses`, 60 a minute per IP) and the portal asks Azure Maps, so
  the key stays on the server and the Content Security Policy is unchanged.
- Continue checks the address. When it is not found, or found with another house number, state or ZIP, the page asks
  once, with "Use this address" if there is one; Continue again keeps the typed address. It confirms that an address
  exists, not that mail is delivered there.
- When Azure Maps fails or takes over 4 seconds, the address is accepted as typed; the log has a warning without the
  address. Only the typed address goes to Azure Maps, no names or other answers.

## Portal new look (`AGENCY_WIZARD_V2`)

The new look for the portal (agency pages, member area, partner area). One switch, off by default; the variable keeps
its first name. It changes how pages look, never what they do.

**What it turns on**

- `/join/agency`, the six-step enrollment: new layout (header with "Saved" and "Finish later", progress, cards, a
  price card), field masks while typing (phone, ZIP, NPN, FEIN, website, email; the server checks the same rules as
  before), a Card / Bank account (ACH) choice above Stripe's payment fields, the credit card surcharge shown before
  Pay, "Welcome back" after a "Finish later" link, the confirmation with the card brand and last four.
- `/member/agency` for agencies' principals: the people table, Remove as a dialog, a billing summary and the agency
  profile form; "Add people" with the cost in a "Confirm and pay" dialog. Payment method and invoices stay on
  `/member/billing`.
- The member area, the partner area, the two-factor set-up pages and the public certificate check: the new type
  (Montserrat titles, Geist text, Geist Mono eyebrows; larger tables, labels and badges; fields at 16px on phones so
  they do not zoom). The pages carry `<html class="ppx-type-v2">` and load `public/portal/fonts-v2.css` and
  `type-v2.css`, which change only the type tokens of `tokens.css`; colours, spacing and layout stay. With the switch
  off neither the class nor the files are on any page. Not affected: Nova, the emails, the certificate sheet and PDF.
- The pages of an emailed link: an agency invitation (choose a password, "Confirm your details", an unusable
  link) and an individual member's set-up link: the enrollment's header and card. Same forms, fields, masks, rules
  and addresses.
- Assets: `public/portal/join-v2.css`, `agency-v2.css`, `join-masks.js`, `join-steps.js`, `join-payment-v2.js`,
  `fonts-v2.css`, `type-v2.css`, the self-hosted fonts Geist and Montserrat (`public/portal/fonts`, SIL Open Font
  License). No new third-party sources: the Content Security Policy is the same with the switch on or off.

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
   Stripe. Then open `/member`, `/member/profile`, `/member/license-documents` and, as a partner, `/partner`.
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
| `TWO_FACTOR_EMAIL_CODES` | `false` stops offering emailed sign-in codes, the weakest two-factor method (default `true`) |
| `BLIND_INDEX_KEY` | HMAC key for blind indexes of encrypted fields (separate from `APP_KEY`) |
| `DOCUMENTS_ENCRYPTION_KEY` | App-level encryption of license and tax documents (falls back to `APP_KEY`) |
| `API_SERVICE_KEY` | API key for external callers of `/api/service/*` (later `/api/intake/*`); `php artisan app:api-key:rotate`, quarterly. Not needed by the Stripe webhook |
| `STRIPE_WEBHOOK_SECRET`, `PAYMENT_PORTAL_URL` | Stripe membership payment status |
| `MEMBERSHIP_GRACE_DAYS` | Days a member or an agency keeps full access after a failed renewal payment (14); then the membership expires and the "expired" emails go. `0` closes access at once. The older `PAYMENT_GRACE_DAYS` still counts when this is not set |
| `AGENCY_RENEWAL_REMINDER_DAYS` | Renewal reminders before the paid period ends, for agencies and individual members with a Stripe subscription (`14,7,1`; allowed 30, 14, 7, 3, 1). Scheduled: `app:send-renewal-reminders`, hourly 07:00-09:00 |
| `MEMBERSHIP_GRACE_REMINDER_DAYS` | Reminders while a renewal payment is overdue, days before access ends (`7,1`; allowed 7, 3, 1). Scheduled with the expiry: `app:expire-memberships`, hourly |
| `RENEWAL_REMINDERS_INDIVIDUAL_ENABLED` | `false` by default: `app:send-renewal-reminders` reminds only agencies' principals. `true` also reminds individual members with an active Stripe subscription (14/7/1 days before, email and the bell); leave it off while properx.org or Stripe sends its own renewal emails |
| `MEMBERSHIP_REJOIN_WAIT_MONTHS` | The client's 24-month rule (empty = 24): after properx.org reports a canceled individual subscription (`POST /api/intake/cancellation`, plugin 2.1.0 "Send cancellations to the portal", same signature as the intake), the member keeps access until the paid period ends and may not apply again (properx.org, agency enrollment, "Move to an agency") for this many months. Staff lift it per member in Nova ("Lift rejoin wait", reason audited) |
| `MEMBER_SETUP_REMINDERS_ENABLED` | `true`: emails individual members who never signed in or have no two-factor method, three times at most, a week apart (`app:send-setup-reminders`). Off by default |
| `STAFF_SUMMARY_ENABLED` | `true`: the staff's morning email at 08:00 (`app:send-staff-summary`): what waits for each Membership Coordinator and Executive Director, as counts, only when something does. Off by default |
| `MEMBERSHIP_EXPIRY_EMAILS_ENABLED` | `false` by default: `app:expire-memberships` changes statuses but sends no "expired" or overdue emails (it logs how many it kept back). Turn on in production once the texts are approved |
| `MEMBERSHIP_EXPIRY_EMAILS_SINCE` | Optional date. Only memberships whose grace period ends after it get an email; older cases change status silently. Empty: the first run with emails on records its own time (table `app_markers`), so the first run after a deployment never mails people who lapsed long ago |
| `STRIPE_SECRET` | Stripe secret (or restricted) key. Reads a new member's subscription; with agency enrollment on, also creates the agency's customer and subscription (Customers and Subscriptions write; Prices, Products, Invoices, PaymentIntents and ConfirmationTokens read) |
| `STRIPE_KEY` | Stripe publishable key of the same account: the payment form on `/join/agency` |
| `STRIPE_PORTAL_CONFIGURATION` | Optional Stripe Customer Portal configuration (`bpc_…`) for "Manage payment method" on `/member/billing`; empty uses the account's default (payment method and invoices only, no cancelling or plan changes). The restricted key also needs Customer portal write and PaymentMethods read |
| `STRIPE_PRICE_AGENCY_*` | Optional Stripe price IDs for agency membership (lookup keys otherwise). After deployment, `php artisan app:stripe:agency-prices` checks the six prices and the "Credit card surcharge" product |
| `AGENCY_ENROLLMENT_ENABLED` | `true` opens the public agency enrollment wizard at `/join/agency`; off (404) by default. Livewire's script and updates use the fixed paths `/livewire/livewire.min.js` and `/livewire/update` (`AppServiceProvider`: Livewire 4's default `/livewire-<hash of APP_KEY>/` paths broke under the build-time route cache); file uploads keep `/livewire-<hash>/upload-file`. The ingress must pass both through. The Stripe webhook needs the events `invoice.paid` and `invoice.payment_failed` (already sent for members) |
| `AGENCY_WIZARD_V2` | `true` shows the new look for the portal (agency pages, member area, partner area): the enrollment at `/join/agency`, the principal's `/member/agency` with "Add people", and the new type in the member and partner areas, the 2FA set-up and the certificate check, and the invitation and set-up link pages. Same steps, rules, data and Stripe calls; views and styles only. Empty or `false`: the current look. See "Portal new look" above |
| `AZURE_MAPS_KEY` | A key of the Azure Maps account: address suggestions and the address check on the enrollment's agency screen (new look only). Empty: off. A secret (Key Vault). See "Address lookup" above |
| `AGENCY_EMPLOYEES_ENABLED` | `true` lets agencies add agency employees (W2, no license). Empty or `false` (the default, until the trust covers W2 employees): only licensed producers can be added, in the enrollment (both looks), Activate your agency, Add people, CSV uploads (an employee row waits in "Rows to fix"; the template has no employee sample) and staff's "Move to agency". The person-type choice is hidden and the pages and the activation email mention producers only. People already enrolled as employees stay as they are. The enrollment's roster consent and the agency welcome email keep their approved wording |
| `AGENCY_REQUIRE_LICENSE_COPY` | `true`: every licensed producer needs a license copy before the agency pays (enrollment, Activate your agency, Add people). Empty or `false` (the default since December 2026): the copy is optional there, and the member area asks for it. See "License copy" above |
| `AGENCY_HEALTH_ENROLLMENT_CLOSES_AT` | Optional moment (Eastern time) after which the enrollment says the 2027 group health plan takes no more enrollments; empty = 2026-12-20 23:59:59. Display only |
| `MAIL_FOOTER_ADDRESS` | Optional postal address (one line) in the footer of the agency emails ("ProPerX Alliance · <address>"); empty hides the address, the footer keeps the name |
| `PORTAL_TERMS_URL`, `PORTAL_PRIVACY_URL` | Terms of Service and Privacy Policy linked from the enrollment's consents and from the last step of an agency invitation; properx.org's pages by default |
| `AGENCY_STAFF_NOTIFICATION_EMAIL` | Optional address that also gets "New agency enrolled" by email (staff always see it in Nova) |
| `AGENCY_SURCHARGE_EXEMPT_STATES` | Optional, comma-separated two-letter states (e.g. `CT,MA`): agencies whose legal address is there pay no credit card surcharge. Empty by default |
| `INDIVIDUAL_MEMBERSHIP_URL` | Individual application on the marketing site ("Just me" on `/join/agency`) |
| `AGENCY_HANDOFF_ENABLED` | "My agency" on properx.org/apply: `POST /api/intake/agency-start` (signed with `WP_INTAKE_SECRET`) opens a new, prefilled agency enrollment on its step 2 through a one-time link (30 minutes). Needs `AGENCY_ENROLLMENT_ENABLED`; off (404) while unset |
| `PORTAL_SUPPORT_URL` | A support address (`https://` or `mailto:`), added as "Contact support" to the help panel and to the sign-in page's support dialog; without it both show the phone and email only |
| `PORTAL_BILLING_PATH` | Nova path of the future Billing page; the member sidebar hides "Billing" until it is set |
| `MEMBER_AREA_ENABLED` | `true` opens the new member area at `/member` and sends members there from Nova (User Security and sign-out stay in Nova). The profile with contact, business, license, security and notification sections is at `/member/profile`; license documents (list, upload, withdrawing a pending one) are at `/member/license-documents`; the certificate (options, live preview, PDF download) is at `/member/certificate`; the compliance library (categories, search, details, preview) is at `/member/library`; tax documents are on the dashboard's Documents tab; billing (plan, payment method, invoices from Stripe, "Manage payment method" through Stripe's Customer Portal) is at `/member/billing`; the agency principal's agency (summary, people, invitations, agency details) is at `/member/agency`. Off by default; members then use Nova |
| `PARTNER_AREA_ENABLED` | `true` opens the partner area at `/partner` for partner logins ("Partner area" above). Off (404) by default; staff's view of a partner's results in Nova works either way |
| `PARTNER_SITE_URL` | The marketing site in the share kit's links and QR code (`https://properx.org` when empty) |
| `CERTIFICATE_FIRST_SIGNATORY_NAME`, `CERTIFICATE_FIRST_SIGNATORY_TITLE` | Optional first signature on the certificate (bottom left, the name set in type, the title under a line). Production: empty, no first signature: the date of issue stands in its place |
| `CERTIFICATE_SECOND_SIGNATORY_NAME`, `CERTIFICATE_SECOND_SIGNATORY_TITLE` | Second signature on the certificate (bottom right, over a line with the name and title under it; with a first signature too, the date of issue moves to the bottom line). Production: `Anne Glorioso`, `Founder and CEO`. Empty: the date of issue stands in its place |
| `CERTIFICATE_SIGNATURE_IMAGE` | File name of the second signatory's signature (transparent PNG) in `resources/views/pdf/images`, used only with `CERTIFICATE_SECOND_SIGNATORY_NAME`. Production: `signature-anne-glorioso.png`. Empty: the name is set in type. The first signature, when set, is always set in type |
| `AZURE_CLIENT_ID` | Client ID of a user-assigned managed identity, if one is used |
| `NOVA_LICENSE_KEY` | Nova licence key |
