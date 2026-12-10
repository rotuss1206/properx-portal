# Agency wizard redesign: research and plan

Date: 2026-12-07. Research only: no code, settings or Stripe objects were changed.

Sources:

- Figma file "Properx-Membership" (`ht3ueRVXZrcNyT2x8Bff7s`), page "Agency Membership" (`1:31`); the other page,
  "Cover", has no screens.
- The portal on `main` (commit 4776a99): `/join/agency`, `/member/agency`, the agency emails.
- The earlier mockups in `docs/agency/screens/` and the gap analysis of 2026-11-18
  ([redesign-gap-analysis.md](redesign-gap-analysis.md)).

Hard rule for the whole redesign: it is a visual redesign of a live wizard. Pricing (two-member minimum, tiers,
partner rates, `AGENCY_BILL_EMPLOYEES`), the surcharge, the Stripe card and ACH flow, the license number and copy
rules, drafts, the handoff from /apply, invitations, emails and webhooks stay as they are. Livewire components and
services are reused; views and CSS change. Where the design implies a logic change, it is listed as a question
(section 8; decisions in section 7), not planned as work. Everything new sits behind `AGENCY_WIZARD_V2` (default `false`).

## Summary

- The Figma file holds the same 30 frames as the November exports in `docs/agency/screens/`. The only changes
  since then are the license fields for producers on screen 4 and in screen 5's "Add a person" form (license
  number, license type, license copy upload, NPN marked optional): nodes `144:*`. Everything else in the
  November analysis about the screens still applies; what changed is our side (two-member minimum, partner rates,
  license rules, `AGENCY_BILL_EMPLOYEES`, Stripe Link off, the handoff, the individual form on the site).
- The wizard design uses the visual language of the new properx.org (Home 2.0 in `docs/site-design/`): Geist,
  Geist Mono and Montserrat, navy `#163C6D`, yellow `#F5C02E`, light blue `#E8F1FA`, pill buttons. It is not the
  member area's look (Poppins / Open Sans, `public/portal/tokens.css`). The wizard is a public page with its own
  layout (`join/layout.blade.php`), so it can follow the site without touching the member area.
- The individual application on properx.org/apply is already built (plugin 2.3.x). Only remaining visual gaps
  are listed (section 4); no rebuild is planned.
- Most of the wizard design is restyle on top of existing behaviour. The design also implies some logic changes;
  they are listed as questions and left out of the core plan. Several design states contradict current business
  rules (empty roster blocks Continue, "1 person, $159 a year", live license verification, PDF only, one license
  type, a principal shown as "Account active"); the V2 views keep the current rules.
- Wizard (phases 0 to 4, views and CSS, plus the approved D3 payment change): phases 0–3 done (screens 1–6, processing, confirmation); phase 4 done locally (staging and switch-over open).
  The agency dashboard and emails (phase 6, D5) come last.

---

## 1. Frames in the Figma file

Page "Agency Membership" (`1:31`), 38 top-level nodes: 30 frames (29 screens and one designer's note), 7 section
titles, one index frame ("All screens", `29:2`). The agency dashboard, pricing section and emails are included for completeness; the
wizard is the main work.

### 1.1 Agency wizard (`/join/agency`)

| Node | Frame | Width | What it shows |
|---|---|---|---|
| `10:320` | 1 · Who's joining? (start of the flow) | 1440 | Header without "Saved"; six-step progress, none done; two choice cards "Just me" / "My agency"; partner code card "(optional)"; Continue. |
| `10:705` | 1 · Mobile 390 · partner code prefilled from QR link | 390 | "Step 1 of 6 · Membership type"; code `OHAA-2026` filled, "✓ Applied from your partner link…". |
| `10:401` | 2 · Choose tier | 1440 | Three tier cards (Agency $159, Agency Plus $149, Agency Enterprise $129; "$179 from Jan 1 · Save 10%" etc.); "✓ Selected" pill / "Select" outline; info strip "Not sure? Pick the closest one…"; Continue, ← Back. Header shows "Saved" and "Finish later". |
| `10:496` | 3 · Your agency | 1440 | Legal name, DBA (optional), business phone, billing email, business address (street, city, state, ZIP), "Mailing address is the same" checkbox. "[Field list per developer requirements]". |
| `10:599` | 4 · Agency principal | 1440 | First/last name, email, mobile phone, "Your person type" pill radios, NPN (optional, "7 to 10 digits"), resident license state, license number, license type (single select), license copy (dashed box, file added, "Replace", "PDF only"), authority checkbox "Required. I'm the owner or an authorized officer of [agency]…", "Continue to add your people", ← Back. **Changed since November** (`144:*`). |
| `5:2` | 5 · Add your people · populated, founding | 1440 | Action bar (Add person, Upload a spreadsheet, Download the template (.xlsx)); roster table (name + email, person type select per row, NPN, state, license status, delete); tier notice "You've moved up to Agency Plus…"; navy price card with Continue inside. |
| `5:335` | 5 · Empty roster · principal only, Continue disabled | 1440 | Warning "Agency membership needs at least 2 people…"; price card "1 person, $159 a year"; Continue disabled "Add at least one more person to continue". |
| `7:2` | 5 · Errors · upload rows, duplicate member, NPN format, verifying | 1440 | Open "Add a person" panel (person type, names, email, NPN with red border and "NPN must be 7 to 10 digits, numbers only. You entered 5.", state, license number, license type, license copy "Choose a PDF file or drag it here"; **license fields changed since November**); red panel "3 rows in whitfield-roster.xlsx need fixing" with "Upload a corrected file"; duplicate member row in red "This person is already a ProPerX member. Contact ProPerX to add them."; disabled Continue "Fix the highlighted rows to continue." |
| `7:332` | 5 · Long roster (52) · Enterprise, standard rate, partner code | 1440 | "Welcome back, Dana. We saved your progress." banner; 52 rows (9 drawn); "Partner code OHAA-2026 entered. Your agency rate is lower than the partner rate, so we applied it." |
| `22:335` | 5 · Partner rate applied · partner code in price box | 1440 | Price card with placeholders "[Partner rate] each", "[Total] a year", "Partner note". |
| `8:2` | 5 · Mobile 390 · price bar pinned to bottom | 390 | Roster as cards (name, email, type select, "NPN … · state", status); pinned bar "12 people · Agency Plus · $149 each", total, founding line, Continue. |
| `8:301` | 6 · Review and pay · credit card, surcharge shown | 1440 | Summary card (agency, principal, people by type, tier; no Edit links); "Please confirm" with four checkboxes; "How would you like to pay?" Card / Bank account (ACH) cards; processor card fields; "We detected a credit card, so a 2.9% surcharge is added…"; navy "Due today" card with dues, surcharge, total, founding note, yellow "Pay $1,839.85 and enroll my agency". |
| `8:464` | 6 · Bank (ACH) · no surcharge | 1440 | Bank fields, "[Processor's ACH debit authorization text]", total without surcharge. |
| `8:625` | 6 · Processing | 1440 | Pay button replaced by "Processing payment · This can take a few seconds. Please don't close this page." |
| `10:2` | 6 · Payment failed | 1440 | Red banner "Your payment didn't go through. [Processor message…]". |
| `10:183` | 6 · Mobile 390 | 390 | Stacked: summary, confirmations, payment, "Due today", Pay. |
| `11:2` | Confirmation · agency joined, invites sent | 1440 | Header "Agency membership"; green tick, "Your agency has now joined the ProPerX Alliance."; agency, tier, "Paid today $1,839.85 · Visa ending 4242", "Renews [date] · founding rate"; "Go to agency dashboard"; "A receipt is on its way to …"; invitations list (principal "Account active", others "Invited"). |
| `11:158` | Confirmation · Mobile 390 | 390 | The same, stacked. |

### 1.2 Agency dashboard (principal, `/member/agency`)

| Node | Frame | What it shows |
|---|---|---|
| `12:2` | Agency dashboard · roster | Own navy sidebar "MY AGENCY" (People, Billing and profile); header with agency name and "Agency · Founding rate"; roster with invite and license status, Remove. |
| `12:232` | Dashboard · Add people modal · prorated charge, tier change | "Confirm and pay" modal: "1 person × $149, prorated for 6 of 12 months", surcharge, "Charged today to Visa ending 4242", "Pay $76.66 and add 1 person". |
| `12:499` | Dashboard · Remove person modal · effective at renewal, no refund | "Remove Tom Alvarez?", "There's no refund for the time remaining", headcount at renewal, "Keep Tom" / "Remove at renewal". |
| `13:2` | Dashboard · Billing panel and agency profile | Tier, rate, annual total, renews, payment method, "Update payment method", invoices, agency profile form. |

### 1.3 Site and emails

| Node | Frame | What it shows |
|---|---|---|
| `11:314`, `11:405`, `11:480` | Membership and Pricing page · agency section (founding, standard, mobile) | Individual strip and three agency cards (built as `[properx_pricing]` in plugin 2.2.0). |
| `23:2` | Individual application · Just me · founding rate, card | properx.org/apply, "Just me" (see section 4). |
| `23:167` | Individual application · My agency selected · partner code recognized | properx.org/apply, the agency block and "What happens next" (built: handoff, plugin 2.2.0). |
| `13:416` | Note · Individual form: what changed | Designer's note (superseded by the go-live requirements, section 4). |
| `13:221` | Email template frame · welcome and receipt (principal) | Navy band, receipt, roster with names, "Go to agency dashboard". |
| `13:294` | Email variable content blocks · all 8 | The eight agency emails (as in the November analysis, section 3). |

No other wizard exists in the file: there is no separate individual wizard in the portal, only the two
/apply frames.

---

## 2. Frame by frame against the current implementation

Legend: **restyle** = same content and behaviour, new look; **new UI** = new markup or browser script on
existing behaviour, no server change; **logic** = needs a change in PHP behaviour (listed as a question, not
planned); **keep ours** = the design contradicts a current rule, the V2 view keeps the rule.

### 2.1 Shell (all wizard screens)

| Design element | Today | Verdict | Notes |
|---|---|---|---|
| White header: logo, "Agency enrollment", "✓ Saved", "Finish later" | Logo and page title; "Save and continue later" link at the bottom of the card | new UI | "Finish later" opens the existing save-later panel (`openSaveLater`). Shown from screen 3 as today (Agency spec 5.6: the link exists for screens 3–6); the design shows it from screen 2 (question Q3). "Saved" only once a draft exists (`$draftId`), never on screen 1. |
| Progress card: six bars, green with ✓ for done, navy current, light todo | Six bars, done in navy-600, numbers | restyle | Done steps stay buttons (`goTo`). Mobile: "Step N of 6 · Name" (exists as `.progress-count`). |
| Page `#E8F1FA`, white cards radius 16–20, pill buttons | Grey page, card with a navy top border | restyle | New layout `join/layout-v2.blade.php`. |
| "← Back" link beside the primary button | "Back" secondary button | restyle | Same `back` action. |

### 2.2 Screens 1–4

| Frame | Verdict | Differences and notes |
|---|---|---|
| 1 · Who's joining? | restyle | Two equal cards and the partner code in its own card. Our "Just me" card exists while `INDIVIDUAL_MEMBERSHIP_URL` is set and leaves for /apply on Continue (built). |
| 1 · Mobile, code from QR link | restyle | "✓ Applied from your partner link" needs only the existing state (`?code=` / `?partner=` fill the code). Wording when the code is not valid: ours. |
| 2 · Choose tier | restyle, keep ours for partner | Three cards with "Selected" / "Select". With a valid partner code we show one card for 2–49 at $149 and one for 50+ at $129 (`tierCards`, client's rule); V2 draws the same cards in the new style. "$179 from Jan 1 · Save 10%": the price line exists; "Save N%" has no agreed basis (Q6). Our intro "An agency pays for at least 2 members" stays (the design's "Minimum 2 people, including you" says the same). |
| 3 · Your agency | restyle, keep ours | The design drops agency type (required today), agency NPN, FEIN, website and "How did you hear"; it says "Business address" where we have "Legal address" with the PO box rule. Dropping or relabelling fields changes validation and the duplicate checks (FEIN, agency NPN) → V2 keeps every field, grouped in the design's style (Q4). |
| 4 · Agency principal | restyle, keep ours in places | New in Figma: license number, license type, copy upload, NPN optional (matches our rules). Differences: we ask Title (required) and the SMS consent (design: none, Q5); the design has one **license type select**, we have the go-live checkboxes with "Other" and its text (keep ours, styled as pill checkboxes); the design says **"PDF only"**, we accept PDF, JPG or PNG up to 10 MB (keep ours, hint "PDF, JPG or PNG, up to 10 MB"); the design has **no person type choice for the principal in our sense**: it shows "Your person type" radios, but a principal must be a licensed producer (`Agency::principalProblem()`), so V2 leaves them out (Q5). Drag and drop on the copy box: new UI (a small script that hands the dropped file to the same Livewire upload). |

### 2.3 Screen 5 · Add your people

| Frame / element | Verdict | Differences and notes |
|---|---|---|
| Action bar: Add person, Upload a spreadsheet, Download the template (.xlsx) | restyle, keep ours | "Add person" opens the existing form (today it is always shown below the list). CSV stays (decision D4): the link reads "Download the template (CSV)". |
| Roster table: name + email, type, NPN (mono), state, license status, delete icon | new UI + keep ours | Table instead of our list. The **person type select in every row** would change a person without the edit form (producer → employee drops NPN and license, employee → producer needs the license): a new Livewire action (Q7). V2 shows the type as text and keeps "Edit" (pencil) and "Remove" (trash). |
| License status column: Verified / Verifying / Needs attention / Not applicable | keep ours | Licenses are verified by staff after enrollment; nothing is verified live (out of scope). V2 shows what is true at this point: "Ready" (producer with license copy), "License copy needed" (`LicenseCopy::NEEDED`), "Not applicable" (employee) (Q8). |
| Add a person panel (outlined navy card) | restyle | Same fields and rules as today (`savePerson`, Enter adds). License type as checkboxes, upload as in 2.2. "Add to roster" / "Cancel" = our "Add person" / "Cancel". |
| NPN error "… You entered 5." | restyle | Our message without the count; adding the count changes a validation message (text in PHP, `PeopleForm`) → wording change only if approved (Q12). |
| Red upload panel: "3 rows in whitfield-roster.xlsx need fixing. We added the 9 rows that were ready…", "Upload a corrected file" | restyle | Our "Rows to fix" with Fix / Skip / Skip all stays (behaviour). V2 draws it as the design's red panel: title with the count, the import message, the rows with Fix / Skip, "Upload a corrected file" (the same CSV input). |
| Duplicate member row in red | restyle | Our duplicate check is on add and on import (message "Please contact ProPerX"); a duplicate never reaches the roster, so it shows in the form or in Rows to fix, not as a red roster row. |
| Tier notice above the price card | restyle | `tierNotice` / `tierMovedUp`. |
| Navy price card with Continue inside, disabled with a reason | new UI | The card is outside the `<form>`: the button uses `form="…"` and the same `next` action. Reasons: "Fix the highlighted rows to continue" (row errors or Rows to fix), "License copy needed" (copy rule). |
| Empty roster: "needs at least 2 people", "1 person · $159 a year", Continue disabled | **keep ours** | Go-live rule: a principal alone may enroll and is billed for the minimum ("Minimum 2 members: $159 × 2", `minimumLine()`). V2 shows our "Add your W2 employees" note and the minimum line in the new style, Continue enabled. |
| Price card lines | restyle, keep ours | Our card also shows "Billed members" when it differs from people (`AGENCY_BILL_EMPLOYEES=false`, minimum) and the minimum line; they stay. |
| Long roster, partner text "Your agency rate is lower than the partner rate, so we applied it." at Enterprise standard $139 | keep ours | With `agency.partner_rates` the 50+ partner rate is $129, lower than $139, so the partner rate applies; our card says which rate applied from the quote (`partnerRateApplied`). |
| "Welcome back, Dana. We saved your progress." | logic (small) | Needs a one-time flag from `ContinueEnrollmentController` (Q10). |
| Partner rate frame with placeholders | restyle | Our texts: "Partner rate applied." / the lower agency rate. |
| Mobile: roster cards, pinned price bar | restyle | Our price block is already sticky at the bottom on small screens; V2 gives it the design's compact form. The bar must not cover the last row or the on-screen keyboard (`env(safe-area-inset-bottom)`). |

### 2.4 Screen 6 · Review and pay, processing, failure

| Frame / element | Verdict | Differences and notes |
|---|---|---|
| Summary card without Edit links | restyle, keep ours | Our review has a block per screen with "Edit". V2 draws the design's two-column summary and keeps a small "Edit" per item (removing them removes a way back; Q11). |
| Four confirmations | restyle, keep ours | Wording differs from `ReviewForm::CONSENTS` (version 1). New wording means `CONSENT_VERSION` 2 and drafts asking again: text change only with the client's final wording (Q12). |
| Card / Bank account (ACH) cards above the processor fields | new UI (JS), approved (D3) | Our own control drives the Payment Element (`paymentMethodTypes` per choice, Stripe's tabs hidden), as plugin 2.3.0 does on /apply. |
| "We detected a credit card…" and one "Pay $X and enroll my agency" button | approved change (D3) | Today: "Review payment" (confirmation token, `preparePayment` shows the surcharge from the server) then "Pay". V2: once the card is complete, the browser creates the confirmation token in the background and the server's `preparePayment` returns the funding and the total; the price card and the button label follow it ("Pay $X…"). One click pays; the server recomputes and checks at "Pay" as today, and a total that changed meanwhile is shown again, never charged. |
| Navy "Due today" card | restyle | Dues, surcharge (only after the review step, from the server), total; founding note only for founding quotes. |
| ACH mandate text | restyle | Stripe shows its own mandate. |
| Processing | restyle | Our `processing.blade.php` (ACH) and the in-page state for cards. |
| Payment failed banner | restyle | Our message from `CheckoutException::forCode`, never Stripe's raw text. |
| Payment Element styling | new UI | Stripe's `appearance` (colours, radius 10, Geist via `fonts: [{cssSrc}]` from our own origin). Check CSP for `font-src` inside Stripe's frame. |

### 2.5 Confirmation

| Element | Verdict | Notes |
|---|---|---|
| Header "Agency membership", tick, "Your agency has now joined the ProPerX Alliance." | restyle | Wording change from "enrolled" to "joined" (Q12). |
| Agency, tier and people, paid today, renews | restyle | Receipt data exist (`Wizard::PAYMENT_KEY`). "Visa ending 4242": shown only if the receipt already carries brand and last four; otherwise left out (adding it is a change in `AgencyEnrollment`, Q15). |
| "Go to agency dashboard" | restyle | Leads to sign-in; the principal sets a password from the email first. |
| Principal "Account active" | keep ours | The principal has no password yet; ours says the invitation was sent (Q16). |
| Invitations list with badges | restyle | Exists. |

### 2.6 Agency dashboard and emails

Not part of the wizard redesign and not behind `AGENCY_WIZARD_V2`. The November analysis (sections 1.6 and 3) still
applies; what is built since then: add people with Stripe proration (`/member/agency/people/add`), removal at
renewal with a reason, billing via Stripe's Customer Portal, receipts. Open points stay: a separate principal shell
(the design) versus the member area (today), names in emails versus the no-PHI rule (only the client's
`AgencyOwnerWelcome` greets the owner by first name). In scope, last (D5; section 6, phase 6).

### 2.7 Design versus business rules (summary)

| Design says | Current rule | V2 does |
|---|---|---|
| Empty roster blocks Continue; "1 person, $159 a year" | A principal alone may enroll; billed for at least 2 | Keeps the rule and shows the minimum line |
| Verified / Verifying during enrollment | Staff verify after enrollment | "Ready" / "License copy needed" / "Not applicable" |
| License copy "PDF only" | PDF, JPG or PNG up to 10 MB | Our hint |
| One license type (select) | Several types with "Other" (go-live requirement) | Checkboxes in the new style |
| NPN optional, 7–10 digits | Same | Same |
| Partner text at Enterprise standard ($139 vs partner) | Partner $129 for 50+ applies | Text from the quote |
| Principal "Account active" on confirmation | Invited until the password is set | "Invitation sent" |
| "Dues are non-refundable"; removal "no refund for the time remaining" | No refunds or credits at all | Consistent; nothing to change |
| Founding rates "from Jan 1" | Founding for payments before 2027-01-01 Eastern | Founding lines only while the quote is founding |
| No mention of a health enrollment deadline | Health plan enrollment closes December 20 on the site; founding still ends December 31 | Notice after the deadline (D2) |
| Header "Finish later" from screen 2 | Continue link from screen 3 (Agency spec 5.6) | From screen 3 |

---

## 3. Timing

Today is 2026-12-07. Founding rates apply to payments before **2027-01-01 00:00 Eastern**
(`agency.founding_cutoff`). The launch date of V2 is not known (decision D1), so V2 draws both the founding and the
standard states and picks them from the quote (`AgencyQuote::rateType`, which follows `agency.founding_cutoff`),
with no manual switch. The health plan notice follows its own date (decision D2). The current wizard stays live
meanwhile and needs nothing for the cutoff.

---

## 4. Individual application (properx.org/apply)

Already built on the site (plugin 2.3.x; `docs/wordpress/changes.md`, "Go-live application (plugin 2.3.0)" and
"/apply look (plugin 2.3.0)"). No rebuild is planned.

Deliberate, client-approved differences from frames `23:2` and `23:167`:

- three payment choices, Credit card / Debit card / Bank account (ACH), instead of Card / Bank account;
- license number required, NPN optional, license types with "Other" and its text, license copy upload
  (the designer's note `13:416` says "Kept: NPN and resident license state only", superseded);
- the health enrollment deadline of December 20 on the site (the frame says "Founding member rates end
  December 31, 2026").

Remaining visual gaps (from the frames against what the plugin's stylesheet sets; to be confirmed with
screenshots of the local copy at 1440 and 390 before anything is changed):

| Gap | Design | Notes |
|---|---|---|
| Type | Inter; labels 11 px uppercase with letter spacing; section titles 17 px semibold `#1D5A94` | `apply.css` sets no font: the form uses the theme's font. The frames use a third look, neither the theme's nor Home 2.0's. Worth asking whether /apply should follow Home 2.0 (Geist / Montserrat) like the agency wizard. |
| Order summary | A boxed summary right-aligned under the payment fields ("Individual membership, 1 year", surcharge, "Total today", note on debit and bank) | Check on the copy; the plugin drives the amounts. |
| Agreements | Each agreement in its own bordered box | Check on the copy. |
| Button | "Pay $173.90 and join ProPerX Alliance →", full width, navy | The amount follows the choice (item 9b); check the wording and width. |
| Title block | "Join ProPerX Alliance" with the founding line under it | The page heading and intro are Elementor content (by hand, step 2 of "/apply look"). |

None of these touches the form's fields, feeds or the portal.

---

## 5. Design tokens and assets

The file defines no Figma variables or styles (`get_variable_defs` is empty); the values below are read from the
layers. They match Home 2.0's palette (`docs/site-design/export/home-2.0.json`).

### 5.1 Type

| Use | Font | Size / line height |
|---|---|---|
| Page heading (H1) | Montserrat Bold | 32–34 / 37–39 |
| Card heading (H2) | Montserrat Bold | 18–19 / 27–28.5 |
| Price card figure | Montserrat Bold | 30 / 33 (tier prices on screen 2 also Montserrat) |
| Body | Geist Regular | 16 / 24 (lead), 15 / 22.5 (fields), 14 / 21 (table), 13 / 19.5 (hints, captions) |
| Labels, buttons, links | Geist SemiBold | 15 / 22.5 (labels), 16 / 24 (buttons), 14 (header links) |
| NPN, license number, eyebrow "YOUR AGENCY MEMBERSHIP" / "DUE TODAY" | Geist Mono Regular / Medium | 14–15; eyebrow 12 / 18, letter spacing 0.7 |

All three are under the SIL Open Font License. The portal has none of them (`public/portal/fonts` holds Poppins,
Open Sans, Lora). They must be self-hosted as woff2 (CSP `font-src 'self'`, no Google Fonts): Geist 400, 500,
600, 700; Geist Mono 400, 500; Montserrat 700 (latin subsets), with their OFL texts.

### 5.2 Colours

| Token (proposed) | Value | Use |
|---|---|---|
| `--jv2-navy` | `#163C6D` | Headings, primary buttons, price card, current step, selected radio |
| `--jv2-link` | `#1468B1` | Links ("Finish later", "← Back", "Replace") |
| `--jv2-page` | `#E8F1FA` | Page background, selected choice card, "Verifying" badge |
| `--jv2-soft` | `#F6F9FD` | Upload box, authority box, principal row |
| `--jv2-step-todo` | `#D5E3F2` | Progress bars still to do |
| `--jv2-green` | `#5F912E` | Done steps, confirmation tick |
| `--jv2-green-ink` / `--jv2-green-bg` | `#2F5A12` / `#EEF4E8` | "Saved", done step labels, success badges |
| `--jv2-yellow` | `#F5C02E` | Pay button, "Founding rate" in the price card |
| `--jv2-amber-ink` / `--jv2-amber-bg` | `#7A4A00` / `#FDF1D6` | Warning badges |
| `--jv2-danger` / `--jv2-danger-ink` / `--jv2-danger-bg` | `#C0392B` / `#A3231B` / `#FDECEC` | Error borders, messages, error rows |
| `--jv2-ink` | `#0E0F12` | Values, names |
| `--jv2-text` | `#3D4552` | Body, info strips |
| `--jv2-muted` | `#5B6472` | Hints, captions, table heads; borders as `rgba(91,100,114,.5)` (inputs), `.35` (outline radios), `.25` (boxes), `.2` (header line), `.15` (row lines) |
| `--jv2-grey-bg` | `#F6F7F9` | Info strip, "Not applicable" badge |
| `--jv2-on-navy` | `#E8F1FA`, `rgba(255,255,255,.1)`, `.2` | Text, notes and lines inside the price card |
| `--jv2-disabled` | `#8FA3BD` | Disabled Continue in the price card |

Kept separate from `public/portal/tokens.css`: the member area keeps its own values (CLAUDE.md, shared design
files). The V2 tokens live in a new `public/portal/join-v2.css`.

### 5.3 Shape and spacing

- Radius: inputs and selects 10; info boxes 12–14; progress card, sections 16; main card, price card 20; pill
  buttons 23–27 (half the height); badges 12.8; choice pills 24.
- Heights: inputs 46; buttons 46 (secondary), 54 (primary on screens 2–4); header 62.
- Spacing: content width 860 (screens 1–4) and 1200 (screens 5–6: 832 form + 340 price card); card padding 20–24;
  field gap 14 horizontal, 16 vertical; section gap 20; header padding 12 / 120.
- Borders: 1 px inputs; 2 px selected cards, outline buttons, error inputs.

### 5.4 Icons

Existing set: `docs/agency/screens/icons/` (21 files). Compared path by path with the SVGs exported from the
screens: plus, upload (spreadsheet and file), trash, select arrow, saved tick, radios, checkboxes, alert (16),
attention, verifying, people, billing, just me, my agency, agency joined, blue dot match.

Missing, exported to [docs/agency/figma-assets/](figma-assets/):

| File | From | Use |
|---|---|---|
| `license-file.svg` | `144:18` | Chosen license copy (screen 4, add-person form) |
| `alert-20.svg` | `7:134` | Heading of the red upload panel (20 px; `alert.svg` is the 16 px version) |
| `external-link.svg` | `13:2` | "Update payment method" (dashboard; opens Stripe's page) |
| `plus-16.svg` | `12:232` | "Add people" button on the dashboard |
| `check-20.svg` | `13:2` | White tick in a navy pill (dashboard "Paid" and selected states) |

Not exported:

- The logo in the frames is a raster PNG (181 × 39). The portal uses `public/portal/img/logo-color.svg` from the
  client's package (CLAUDE.md, branding), which is the same artwork.
- `mail.svg` in the existing set wraps a bitmap; the "Invited" badge can use it as is or a vector envelope drawn
  from the client's icon set later. The ✓, ! and i glyphs in badges are text in the design.

For the portal, the icons used by the wizard go into `public/portal/img/icons.svg` (one sprite, `currentColor`)
when they are used, not before.

---

## 6. Plan

### How V2 is switched

- `config('portal.registration.wizard_v2')` from `AGENCY_WIZARD_V2` (default `false`), in `.env.example` empty,
  pinned `false` in `phpunit.xml`.
- `Wizard::render()` picks the view prefix (`livewire.agency-registration` or `livewire.agency-registration-v2`)
  and the layout (`join.layout` or `join.layout-v2`) by the flag (`Wizard::page()`). This is the only PHP change
  outside D3: the same component, the same public properties, actions, rules and services. The `#[Layout]`
  attribute moved into `render()` (`->layout()`).
- The other public join pages (link unavailable, invitation, `/join/welcome`) keep the current layout until a
  later decision; the confirmation and processing views get V2 versions with the wizard.
- New files only: `resources/views/join/layout-v2.blade.php`, `resources/views/livewire/agency-registration-v2/*`,
  `resources/views/components/join-v2/*`, `public/portal/join-v2.css`, `public/portal/img/join/*`, fonts in
  `public/portal/fonts` (Geist, Geist Mono, Montserrat 700, woff2, OFL texts beside them), `join-*` symbols in
  `public/portal/img/icons.svg`. Drag and drop needs no script: the upload box's file input covers the box. `join-payment.js`, `join-csv.js` and `join-focus.js` are reused unchanged; their
  `data-*` hooks are kept in the V2 markup.
- Tests: the suite runs with V2 off, as today. A new `AgencyRegistrationWizardV2Test` runs the wizard's main
  scenarios with the flag on (render of every screen, add person, CSV import with problems, the copy rule,
  review and payment with `FakeStripe`, confirmation) and checks the V2 markup keeps the hooks the scripts need.
  Texts that change in V2 are asserted there, not in the existing tests (153 text assertions stay valid for V1).
- Design rule: screenshots at 1440 / 1100 / 390, also with classic scrollbars, side by side with the frames, for
  every phase; the report lists the paths and the remaining differences with reasons.
- CSP: no inline styles or scripts (nonce only); Livewire `csp_safe` means no `wire:` expressions beyond the
  existing ones; the upload script is a file.
- Switch-over: on staging with the flag on, an end-to-end enrollment in Stripe test mode (card, credit card with
  surcharge, ACH), a draft continued by link, a handoff from /apply; then `AGENCY_WIZARD_V2=true` in production.
  Rollback: the flag off. Drafts are the same in both versions.

### Phases

Each phase ships behind the flag with the full test suite green; production stays on V1 until phase 4 is done.
Revised after the client's decisions (section 7): D1 (founding and standard states by date) and D2 (health plan
notice after the deadline) join phases 1–3; D3 (Card / ACH choice, one Pay button) is part of phase 3; the .xlsx
upload is dropped (D4); the agency dashboard and emails (D5) are phase 6, last.

| Phase | Content |
|---|---|
| **0. Foundation** (done) | Flag, `render()` switch, layout V2 (header with "Saved" and "Finish later", progress card, page and card styles), fonts (woff2 + OFL), `join-v2.css` tokens, V2 Blade components (input, select, checkbox, pill radio, choice card, buttons, notice, badge, upload box), icons in the sprite, the current screens' markup styled inside the new shell (`.jv2-legacy`) so V2 works end to end from now on, `AgencyRegistrationWizardV2Test` (12 tests) |
| **1. Screens 1–4** (done) | Who's joining, tiers (incl. partner cards; founding and standard states by date, D1), the health plan notice on screens 1–2 after the deadline (D2: one config value, the client's text), agency (all current fields), principal (license fields, checkboxes, upload box), save-later panel; desktop and 390. Views `steps/1`–`4`, `App\Support\FoundingCutoff`, `App\Support\HealthEnrollment` (`AGENCY_HEALTH_ENROLLMENT_CLOSES_AT`) |
| **2. Screen 5** (done) | Action bar, add-person panel, roster table and mobile cards, license column per section 2.3, Rows to fix as the red panel, tier notice, navy price card with Continue and reasons (founding or standard line, D1; health plan notice, D2), pinned mobile bar, long roster check (500 rows: plain table, no per-row components). Business rules kept where the frames differ: a principal alone may continue, the person type changes through Edit (Q7), the license column shows the copy (no live verification), CSV template |
| **3. Screen 6, processing, confirmation** (done) | Summary (progress bar for Edit), consents (current wording), D3: Card / ACH choice above Stripe's Payment Element (one payment method type per choice), a complete card read at once (`Wizard::preparePayment(token, detecting: true)`: the server reads the funding, nothing is charged, the consents are checked only at Pay), the surcharge line, total and Pay label updated before Pay; Pay reads the fields again and pays only the total it showed; failure banner (kept while the card is read again), "Due today" card, busy Pay button, bank payment processing page, confirmation with invitations. Partner links preselect "My agency" (`Wizard::$partnerFromLink`, wording only). `public/portal/join-payment-v2.js`, views `steps/6`, `processing`, `enrolled`; `AgencyPaymentV2Test` (credit, debit, prepaid, unknown, ACH, exempt state, declined, 3D Secure, processing, confirmation, missing license copies) |
| **4. QA and switch-over** (done locally; staging and switch-over open) | Review fixes: "Edit" per summary item on screen 6 (the frame has none; Q11), screen 2 starts on the first card when nothing chose a tier (/apply's headcount and ?tier= still preselect), "(optional)" on the label's line and fields side by side aligned (`.jv2-grid` subgrid: label row, then input with hint and error), input masks (`public/portal/join-masks.js`: phone, ZIP, NPN, FEIN, website, email; the server's rules and normalisation unchanged; CSV NPNs with spaces or dashes read as digits). Screenshot pass at 1440 / 1100 / 390 with classic scrollbars against every frame: roster table fitted between 768 and 1279 px, no horizontal overflow at 390. Keyboard and screen reader: a new screen focuses its heading, Continue with errors focuses the first invalid field (`public/portal/join-steps.js`), alert summary, `aria-invalid` and `aria-describedby` on fields. Open: staging end-to-end in Stripe test mode, `docs/PORTAL.md` and switch-over notes |
| **6. Agency dashboard and emails** (D5, last; done locally) | Dashboard, behind `AGENCY_WIZARD_V2`, inside the member area's shell (option A): `/member/agency` (`member/agency-v2`) with the agency name and "tier · rate" badge, the People card (Figma 12:2: name with Principal badge and email, person type, invite status, license status with the Needs attention reason, Resend invitation / Remove / Keep; chips and search kept), Remove as a dialog (12:499: renewal date, "There's no refund for the time remaining", headcount and tier at renewal; the reason stays required, Q10), a Billing card from the portal's own records (13:2 left: tier, rate with Founding / Partner badge, annual total, renewal; payment method and invoices stay on `/member/billing`, the only page whose CSP lets a form go to Stripe's billing page) and the Agency profile form (13:2 right, every field of screen 3, FEIN read-only, mailing fields hidden by CSS while "Mailing address is the same" is ticked). Add people (`member/agency-add-v2`, `livewire/member/add-people-v2`): the enrollment's add form, list and red rows-to-fix panel; the cost as the "Confirm and pay" dialog (12:232) with Stripe's proration lines (Q9), the surcharge, "Charged today to Visa ending 4242", "Pay $X and add N people". Styles `public/portal/agency-v2.css` on top of `join-v2.css` (`x-member.layout` takes a page's own stylesheets). Same controller data, routes, rules and Stripe calls; `AgencyAreaV2Test` and `AgencyPeopleChangesV2Test` run every agency-page test again with the switch on. Emails: applied as below (no switch) |

### Phase 6 emails (applied after review, 2026-12-08)

Decisions: a separate frame for the agency emails only (`App\Notifications\AgencyMail`, theme `agency`); members'
other emails keep the portal frame. First-name greeting allowed (client-approved); other people never by name, only
as counts ("3 people added"); subjects unchanged, no personal data. Footer: phone 888-388-1720 (`portal.brand.phone`)
and the postal address from `MAIL_FOOTER_ADDRESS` (empty: line hidden). Applied as in the table below, with these
differences: the welcome greets "Your agency is enrolled, <first name>." and counts the people invited (no roster by
names); the people-added email counts the people; the renewal box shows renews on, people, tier, amount and payment
method; the client's welcome (`AgencyOwnerWelcome`) has no "Questions? Call" line (its own text and signature carry
the contact). Tests: `AgencyMailFrameTest`. The text below is the proposal as reviewed.

Emails have no switch: whatever changes goes live with the deployment. Figma: `13:221` (frame, welcome and receipt)
and "Variable content blocks · all 8".

**Frame (all agency emails).** Navy band (#163C6D) with the white logo (a PNG made from `logo-white.svg`, embedded
by CID like today's), a white card on the light blue page (#E8F1FA), navy headings (Montserrat is not reliable in
mail clients: Arial / Helvetica bold), the yellow pill button (#F5C02E, navy text) instead of today's blue, data in a
grey box (#F6F7F9), a hidden preheader line per email, footer "ProPerX Alliance · [mailing address]" and "You're
receiving this because …". Proposed as a separate mail theme used only by the agency emails, so members' emails
(reset, reminders, documents) keep today's frame; one theme for every email is the alternative.

**Per email** (left: Figma block; right: our class and what would change). Subjects keep the no-PHI rule.

| Figma block | Ours | Change |
|---|---|---|
| 1. Welcome and receipt, with roster | `AgencyWelcome` | Heading "Your agency is enrolled.", receipt as the grey box (tier · people × rate, surcharge, "Paid · Visa ending 4242", founding / renewal line, "Dues are non-refundable"). Kept: our subject, the one-time "Set up my account" link (the principal has no password yet, Q13). Roster by names and the first name in the heading only if names are allowed (Q12); otherwise counts by type. |
| (client's text) | `AgencyOwnerWelcome` | Frame only; the client's exact text stays. |
| 2. Agency invitation | `AgencyInvitationEmail` | Heading "Your agency added you to ProPerX Alliance." (Figma names the principal: Q12), "Your membership is already paid by your agency.", yellow "Set up my account". |
| 3. Invite reminder, day 3 and day 7 | `AgencyInvitationEmail` (reminder) | Heading "Your ProPerX membership is waiting.", "Your agency enrolled you N days ago…"; day 7 adds "We've let your agency's principal know." Subject unchanged. |
| 4. New agency enrolled | `AgencyEnrolledStaff` | Heading "A new agency just enrolled.", grey box tier · headcount · total, "View agency" (Nova). |
| 5. License needs attention | `LicenseNeedsAttention` (principal's version) | Heading "We couldn't verify a license on your roster." (no person name in mail), "Check their NPN and resident license state…", button "Fix details" to `/member/agency` instead of the dashboard. |
| 6. Person added or removed | `AgencyPeopleAdded` | Heading "Your roster changed.", grey box headcount · tier · amount charged. The removal side has no principal email today (only the person gets `AgencyRemovalScheduled`): adding one is new behaviour, not proposed. |
| 7. Renewal in 30 days | `RenewalReminder` | Heading "Your membership renews in N days.", grey box tier · people · rate (founding or standard) · total, "Review renewal" to `/member/billing`. Days stay 14 / 7 / 1 (Q11). |
| 8. Failed renewal, then deactivation | `AgencyPaymentFailed`, `AgencyMembershipEnded` | "We couldn't process your renewal.", "Update your payment method by <end of grace> …", yellow "Update payment" (Stripe's invoice page, as today). Each person's "ended" email: button "Continue individually" (`INDIVIDUAL_MEMBERSHIP_URL`) instead of "Open the member portal". |
| (no block) | `AgencyEnrollmentContinueLink`, `AgencyBankPaymentFailed`, `AgencyMembershipCanceled`, `AgencyEndingAtRenewal`, `AgencyInvitationNotice`, `MovedToAgency`, `AgencyRemovalScheduled` | Frame only, texts unchanged. |

Needed before applying: frame for agency emails only or for all (above); names in bodies (Q12); the footer's mailing
address (Q18) and whether the phone number in the frame (888-388-1720) is the one to use.

Still open (section 8); each is small and waits for an answer:

| Item | Content |
|---|---|
| 5c | Person type select per roster row (Q7) |
| 5d | Done: "Welcome back, <first name>" after a continue link (`ContinueEnrollmentController` flashes `Wizard::WELCOME_BACK_KEY` for the next page only; nothing stored) |
| 5e | Consent wording v2 and other copy changes in PHP (Q12) |
| 5f | Done: "Visa ending 4242" on the confirmation (phase 3) |
| — | /apply visual check and fixes (section 4) |

---

## 7. Decisions (client, 2026-12-07)

- **D1. Founding and standard states, by date.** The launch date is unknown, so V2 supports both states and picks
  them automatically: founding until 2026-12-31 23:59 America/New_York, standard from 2027-01-01. The source is the
  one the portal already uses (`agency.founding_cutoff` / `founding_cutoff_timezone` through
  `AgencyPricingService` and the quote's `rateType`). No manual switch. (Replaces Q1.)
- **D2. Health plan notice.** After 2026-12-20 23:59 America/New_York (one config value,
  `agency.health_enrollment_closes_at`), V2 shows a small notice on screens 1–2 and in the price card:
  "Enrollment for the 2027 group health plan has closed. You can still join now for all other benefits, and a
  qualifying life event may let you enroll mid-year." Before that moment, no notice. (Replaces Q2.)
- **D3. Payment as in the design.** A Card / Bank account (ACH) choice above the payment fields (our control drives
  the Payment Element; Stripe's tabs hidden) and **one** "Pay" button. The card type is found before charging
  (ConfirmationToken → `payment_method_preview.card.funding`): the 2.9% surcharge only for `credit`; debit, prepaid
  and unknown funding, and ACH, have none (the rule already in `AgencyPricingService::surcharge`). The total and the
  button label update before the person confirms ("Pay $X…"). Applies to the portal wizard only; properx.org's
  individual form keeps its own Credit / Debit / ACH choice. Server-side recalculation and validation as today.
  Tests: credit, debit, prepaid, ACH, declined card, 3D Secure. This is the only approved change of behaviour.
  (Replaces Q13 and Q14.)
- **D4. Spreadsheet: CSV stays.** No .xlsx. (Replaces Q9.)
- **D5. Agency dashboard and emails are in scope, last**, after the wizard. (Replaces Q18.)

## 8. Open questions for the client

Numbers kept from the first version of this plan, so the references above stay valid.

1. Decided: D1.
2. Decided: D2.
3. **"Finish later" on screen 2.** The design shows it from screen 2; we send the link from screen 3, once there is
   agency information to save. Keep it from screen 3?
4. **Screen 3 fields.** Keep agency type, agency NPN, FEIN, website and "How did you hear" (the design leaves them
   out), and "Legal address" (no PO boxes) instead of "Business address"?
5. **Screen 4.** Keep Title and the optional SMS consent? The design's "Your person type" for the principal: the
   principal must be a licensed producer today; leave the choice out?
6. **"Save 10% / 20% / 30%"** on the tier cards: compared with what?
7. **Person type in each roster row.** Allow switching a person's type directly in the table, or only through
   Edit?
8. **License status on screen 5.** Licenses are checked by ProPerX after enrollment, so nothing can show
   "Verified" yet. Is "Ready" / "License copy needed" / "Not applicable" acceptable?
9. Decided: D4.
10. **"Welcome back" banner** after opening a continue link: wanted?
11. **Edit links on the review screen.** The design has none; keep them?
12. **Wording.** Final text of the four confirmations (new wording asks drafts to confirm again), the NPN
    message with the digit count, "joined" instead of "enrolled" on the confirmation.
13. Decided: D3.
14. Decided: D3.
15. **"Visa ending 4242" on the confirmation**: wanted?
16. **Principal on the confirmation.** The principal sets a password from the email afterwards; "Invitation
    sent" rather than "Account active"?
17. **/apply look.** The individual frames use a third style (Inter). Should /apply follow the new site look
    (Home 2.0) like the agency wizard, or stay as it is?
18. Decided: D5.
