# Portal new look: type for the member and partner areas, set-up pages (same switch, off by default)

## Summary

- **Type tokens, no visual change.** The member area, partner area, two-factor set-up and certificate check CSS
  now take fonts, sizes, weights and line heights from role tokens in `public/portal/tokens.css`. The tokens hold
  today's values. Full-page screenshots before and after (36 pages, Nova included, and the enrollment, 1440 and 390 px) differ by 0
  pixels with the switch off.
- **New type behind `AGENCY_WIZARD_V2`.** With the switch on, `App\Support\PortalLook` adds
  `<html class="ppx-type-v2">`, and `public/portal/fonts-v2.css` + `type-v2.css` are loaded. These apply to the
  member area, partner area, 2FA set-up and certificate check. `type-v2.css` only redefines the type tokens under
  that class:
  - Montserrat titles, Geist text and Geist Mono eyebrows, matching the agency pages;
  - larger tables, labels and badges;
  - fields at 16 px on phones, so iOS does not zoom.

  Colours, spacing and layout are unchanged. With the switch off, neither the class nor the files appear on any
  page. Nova, the emails and the certificate sheet and PDF are never affected.
- **Layout guards for the larger type.**
  - License documents: the list asks for at least 680 px, so file names do not break at 1280 px.
  - The principal's people table turns into cards up to 1100 px, with a 3-column grid on tablets.
- **Agency page aligned with Figma.** Card titles, table heads and row buttons on `/member/agency` now use the
  Figma weights and sizes.
- **Pages opened from an emailed link, same switch.** These pages are rendered on the enrollment's layout:
  - agency invitation: choose a password, "Confirm your details", an unusable link;
  - an individual member's set-up link.

  The views, forms, fields, masks, validation, routes and the invitation logic are unchanged
  (`PortalLook::joinLayout()` only picks the layout). With the switch off they stay on the current layout.
- **Aligned with PRs 363, 370, 377, 388, 390, 391 and 393** (your versions are the base). With the switch on:
  - news, license banner, benefits and partner dates use the new type;
  - the People screen asks for a license copy only while `AGENCY_REQUIRE_LICENSE_COPY` is on;
  - on phones the connection message moves to the top, so it no longer covers the pinned Continue button.
- **Fonts in one file.** The `@font-face` rules moved from `join-v2.css` to `fonts-v2.css`, which the enrollment
  also links.
- **Tests.**
  - `PortalLookTest`: with the switch off, no class or file on any page; with it on, the class and one copy of
    each file; never in Nova; `type-v2.css` holds only token declarations; every token used is defined.
  - `AgencyInvitationV2Test` and `SendSetupLinkV2Test` rerun those suites with the switch on, checking the same
    form actions and masks.
  - The dashboard, announcements, license notice and partner suites also rerun with the switch on.
  - 1,503 tests, all passed. Pint clean.

## Migrations

None.

## Environment

Nothing new. This PR uses the existing `AGENCY_WIZARD_V2`; it now also turns on the new type for the portal
(agency pages, member area, partner area). The variable keeps its name.

## Deploy

1. `php artisan optimize:clear`

## Switching it on

1. Staging: set `AGENCY_WIZARD_V2=true`, then run `php artisan config:clear`.
2. Open these pages at desktop and phone widths: `/member`, `/member/profile`, `/member/license-documents`,
   `/partner`, `/security/setup-2fa` and `/verify-certificate`. Then open an invitation and a set-up link from
   their emails.
3. Production: set the same variable.

**Rollback:** empty `AGENCY_WIZARD_V2` (or set it to `false`), then run `php artisan config:clear`. There is
nothing to migrate or clean up, and links already emailed keep working.

Details: `docs/PORTAL.md`, "Portal new look (`AGENCY_WIZARD_V2`)".
