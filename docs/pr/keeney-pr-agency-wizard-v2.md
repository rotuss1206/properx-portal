# Agency pages, new look (off by default) and agency email frame

## Summary

- **Agency enrollment, new look, behind `AGENCY_WIZARD_V2` (off).** `/join/agency` in the Figma design: new
  layout, screens 1–6, a card's type read before Pay (credit surcharge shown in advance), Card / bank account
  choice, input masks (phone, ZIP, NPN, FEIN, website, email; server rules unchanged), focus and screen reader
  fixes. Same Livewire component, rules, data and Stripe calls; only views, CSS and JS differ.
- **Principal's agency pages, same switch.** `/member/agency` (People, Remove dialog, Billing card, Agency
  profile) and Add people ("Confirm and pay" dialog with Stripe's proration lines) inside the member area. Same
  controller data, routes and Stripe calls.
- **Kevin's PRs 328–353 kept.** Built on main at PR 353. The new look also has the "Have these ready" checklist on
  screen 1 and "Activate your agency" for a staff-created agency.
- **Agency emails, new frame (no switch, live on deploy).** Every agency-side email (receipts, invitations and
  reminders, staff notice, payment, renewal, roster, activation) uses its own frame. It has a navy band with the
  white logo embedded by CID, a yellow button and grey data boxes. The footer has "Questions? Call 888-388-1720"
  and an optional postal address. Members' other emails keep today's frame. Subjects are unchanged and carry no
  personal data. The principal is greeted by first name (client-approved). Other people appear only as counts
  ("3 people added").
- **Input masks on every portal form (no switch, live on deploy).** These fields are tidied as they are typed or
  pasted: phone, ZIP, NPN, FEIN, website and email. It covers the V1 enrollment, "Confirm your details" after an
  invitation, the member profile, the agency profile, Add people and the partner account. Display only: the server
  rules are unchanged, and Nova is not touched.
- **Support phone.** `config/portal.php` `help.phone` and `partner_area.support_phone` are now 888-388-1720, as
  on properx.org (they had 888-338-1720).
- **Tests.** V2 reruns the V1 suites with the switch on (`*V2Test`). `AgencyMailFrameTest` covers every agency
  email, and `FormMasksTest` covers the masks. 1,346 tests green, Pint clean.

## Migrations

None in this PR.

## Environment

New, all optional:

| Variable | Production | Meaning |
|---|---|---|
| `AGENCY_WIZARD_V2` | empty (off) | `true`: new look for `/join/agency` and `/member/agency` |
| `AGENCY_HEALTH_ENROLLMENT_CLOSES_AT` | empty | Eastern time after which the wizard says the 2027 group health plan is closed. Empty = 2026-12-20 23:59:59. Display only |
| `MAIL_FOOTER_ADDRESS` | empty until the client gives it | One-line postal address in the agency emails' footer. Empty hides the line |

## Deploy

1. `php artisan optimize:clear`
2. `php artisan queue:restart` (queued agency emails pick up the new frame)

## Switching the new look on

1. Staging first: set `AGENCY_WIZARD_V2=true`, then run `php artisan config:clear` (or redeploy).
2. Walk `/join/agency` in Stripe test mode: card (credit and debit), bank account, 3D Secure, decline. Then do the
   principal's `/member/agency`: Add people, Remove, Agency profile.
3. Production: the same variable. Drafts in progress continue in the new look: same data, same step.

**Rollback:** empty `AGENCY_WIZARD_V2` (or `false`), then `php artisan config:clear`. Nothing to migrate or
clean up; drafts, agencies and payments are untouched. The email frame has no switch. Reverting it means
reverting this PR.

Details: `docs/PORTAL.md`, "Agency pages, new look (`AGENCY_WIZARD_V2`)".
