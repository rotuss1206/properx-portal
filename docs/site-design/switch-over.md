# Home 2.0, Header 2.0, Footer 2.0: switch-over checklist

How to put the new home page, header and footer on staging, then on live. The new home page goes into the
**existing** home page, so the page, its URL, its Yoast SEO settings and its menu item stay as they are.
The whole route was rehearsed on the local copy on 2026-12-07 with the same clicks (see "Rehearsal on the local copy").

Do it on staging first, check it, then repeat it on live.

## Files

All files are in `docs/site-design/export/`:

| File | What it is | Where it goes |
|---|---|---|
| `home-2.0.json` | Home 2.0, Saved Template, type Page | Templates > Saved Templates > Import |
| `header-2.0.json` | Header 2.0, Theme Builder header | Templates > Saved Templates > Import |
| `footer-2.0.json` | Footer 2.0, Theme Builder footer | Templates > Saved Templates > Import |
| `home-before-2.0.json` | The local copy's home page before the change | Reference only. **Not** for a rollback on staging or live: each site backs up its own home page (step 4). |

The images are left out of the JSON files on purpose. Elementor would try to download them from the local copy,
which staging and live cannot reach, so they are chosen from the Media Library in step 3.

Images to upload (`docs/site-design/assets/`):

| File | Used for |
|---|---|
| `home-hero-photo.jpg` | Home 2.0, hero background |
| `home-pricing-photo.jpg` | Home 2.0, "Not sure yet?" card background (already cropped for the card) |
| `anthem_logo.png` | Home 2.0, Anthem logo in the "Group health (PPO)" card |
| `White.png` | Footer 2.0 logo. Already in the Media Library (uploaded July 2026): **do not** upload it again |

Both photos are Vecteezy stock: check the licence before going live.

## Before you start

- Elementor 4.3.6 and Elementor Pro 4.3.3 or newer, Pro licence active.
- Make a full site backup first (the site has All-in-One WP Migration).
- Do not change Elementor Site Settings (global colours and fonts). The new templates do not need them.

## 1. Upload the images

1. Media > Add New Media File.
2. Drop `home-hero-photo.jpg`, `home-pricing-photo.jpg` and `anthem_logo.png`.

## 2. Import the three templates

For each of `home-2.0.json`, `header-2.0.json`, `footer-2.0.json`:

1. Templates > Saved Templates.
2. **Import Templates** (button at the top).
3. Choose File > the JSON file > **Import Now**.

Afterwards:

- "Home 2.0" is in Saved Templates (type Page).
- "Header 2.0" and "Footer 2.0" are in Templates > Theme Builder.
- None of them is shown anywhere yet: imported templates have no display conditions.

## 3. Put the images and the booking link into the templates

**Home 2.0**

1. Templates > Saved Templates > "Home 2.0" > **Edit with Elementor**.
2. Open the Navigator (Structure icon at the top, or Ctrl+I).
3. **Hero** container:
   1. Style > Background > Image > Choose Image > `home-hero-photo.jpg`.
   2. Leave the other background settings as they are; the template's CSS sets size and position.
4. Everything your membership includes > 01 Insure > Plans > Group health card > **Anthem logo** (Image widget): Content > Choose Image > `anthem_logo.png`.
5. Simple, transparent membership > Cards > Side > **Book a call card** container: Style > Background > Image > `home-pricing-photo.jpg`.
6. **Publish**.

**Footer 2.0**

1. Templates > Theme Builder > Footer 2.0 > Edit.
2. Footer 2.0 > Columns > Brand > **Logo (white)**: Content > Choose Image > `White.png`.
3. **Publish**.

**Call buttons**

Since 2026-12-10 the former "Book a 20-minute call" buttons say "Call 888-388-1720" and dial `tel:+18883881720`:
nothing to set. The HTML widget "Book-a-call link (set it here)" at the end of Header 2.0 is no longer used
(no link points to `#book-a-call`); it can stay or be deleted.

## 4. Back up the current home page (on this site)

1. Pages > All Pages > **Home** (the page chosen in Settings > Reading > Homepage) > **Edit with Elementor**.
2. Click the arrow next to **Publish** (Save Options) > **Save as Template**.
3. Name: `Home — before 2.0`. Leave "Site Templates" ticked. Click **Save**.
4. Close the library window. Stay in the editor.

Optional: keep a file copy too. Templates > Saved Templates > hover "Home — before 2.0" > **Export Template**.

## 5. Insert Home 2.0 into the home page

Still in the home page's editor:

1. Scroll to the bottom of the page. **Right-click** the grey "Drag widget here" area.
2. **Delete All Content**.
3. Confirm with **Delete**. The page is now empty, but nothing is saved yet.
4. Click the **folder** icon (Add Template) in the empty area.
5. Open the **Templates** tab and search for `Home 2.0`.
6. Click **Insert** on the "Home 2.0" row.
   - If Elementor asks whether to apply the template's page settings, either answer is fine: both pages only hide the title.
7. **Publish**.

The page, its URL `/`, its Yoast title and description, and the "Home" menu item stay unchanged.

## 6. Switch the header and footer

Add the new header first, then remove the old one, so the site is never without a header.

1. Templates > Theme Builder > **Header 2.0** > Edit.
2. Arrow next to **Publish** > **Display Conditions**.
3. **Add condition**. It shows "Include / Entire site", which is right.
   - A red note says Elementor Header #74 already has the same condition. That is expected.
4. **Save & Close**.
5. Templates > Theme Builder > **Elementor Header #74** > Edit.
6. Arrow next to **Publish** > **Display Conditions**.
7. Click the **X** at the end of the "Include / Entire site" row.
8. **Save & Close**.
9. Repeat steps 1–8 for **Footer 2.0** and **Elementor Footer #88**.

The old header and footer are not deleted, only no longer shown.

## 7. Check

1. Clear the page cache or CDN, if the site has one.
2. If styles look wrong anyway: Elementor > Tools > **Regenerate Files & Data**, then reload.
3. Check, logged out, at desktop width (1440) and on a phone (390):
   - **Home `/`**: new header, hero, countdown to Dec 20, every section, FAQ opens and closes, new footer.
   - **Benefits, Membership, About, Apply**: their own content under the new header and footer.
   - **Header**: every dropdown on desktop. On the phone: the menu button, then Benefits and Membership inside it.
   - **Anchors**: `/#how-it-works`, `/#faq`, `/#key-dates`, `/#for-agents`, `/#insure`, `/#run-your-agency`, `/#grow`, `/#compare`, `/#no-catch` scroll to their section.
   - **Links**: "Apply for membership" opens `/apply`, "Member login" opens https://portal.properx.org, the phone number dials.
   - **Search result**: the browser tab still shows "ProPerX Alliance | Group Benefits & Business Tools for Insurance Agents".
   - **Testimonial** under "What's the catch?": a real quote, or hidden (see "Open points before live"). Never the placeholder.

## Rollback

**Home page**

1. Pages > Home > **Edit with Elementor**.
2. Right-click "Drag widget here" > **Delete All Content** > **Delete**.
3. Folder icon > **Templates** tab > search `Home — before 2.0` > **Insert**.
4. **Publish**.

Alternative: in the editor, History (clock icon) > **Revisions** > the revision before the switch-over > **Apply** > **Publish**.

**Header and footer**

1. Templates > Theme Builder > **Elementor Header #74** > Edit > arrow next to Publish > Display Conditions > **Add condition** (Include / Entire site) > **Save & Close**.
2. **Header 2.0** > Edit > Display Conditions > **X** on its row > **Save & Close**.
3. The same for **Elementor Footer #88** and **Footer 2.0**.
4. Clear the page cache.

The imported templates and the images can stay: nothing shows them without display conditions.

## Open points before live

- **FAQ**: five answers are placeholders, marked "Answer (PLACEHOLDER)" in the Navigator. Only "Can I get a refund?" has its final text.
- **Membership page conflict**: the Membership page still says annual memberships "are non-refundable after 30 days", while the new FAQ answer says dues are non-refundable.
- **Before live: replace the testimonial with a real one or hide the block.** It is the block under "What's the catch?". It is shown, with a sample quote and the author line "[MEMBER NAME] · [License type] · [City, State] · Founding member". In the Navigator: "Testimonial (PLACEHOLDER — hide before live if no real quote)".
  - **To replace it**, edit "Quote (PLACEHOLDER)" and "Member (PLACEHOLDER)".
  - **To hide it**, click the Testimonial container > Advanced > Responsive > turn on Hide On Desktop, Hide On Tablet and Hide On Mobile > **Publish**.
  - Do this in the Home 2.0 template before step 5, or on the home page after it.
- **Links still on `#`**:
  - Header: Cancellation, Our plan administrator, Leadership, PPO network lookup, Refer an agent.
  - Footer: Refer an agent, PPO network.
- **Founding rate card** in the Benefits mega menu says "$169/yr until Dec 31, then $199": update it in January.

## Fixes by hand (2026-12-10)

For a site that already has Home 2.0 and the client's own edits (staging): do these in the Elementor editor instead
of importing again. The JSON files in `export/` already contain them. Names below are the Navigator's.

### 1. Swoosh inside the "01 Insure" panel

The decoration at the top right of the navy panel must not show outside its rounded corners.

1. Pages > Home > **Edit with Elementor** > Navigator: Everything your membership includes > **01 Insure**
   (the navy panel; Advanced > CSS Classes shows `ppx2-insure`).
2. Advanced > **Custom CSS**, paste:

   ```css
   /* The swoosh layer takes the panel's own size and corners, so nothing shows outside them. */
   selector{position:relative;overflow:hidden;isolation:isolate}
   selector::before{inset:0!important;width:auto!important;height:auto!important;border-radius:inherit!important;clip-path:inset(0 round 28px)!important;background-position:right -40px top -60px!important;background-size:640px 318px!important}
   ```

3. **Update**.

### 2. The eye in "Group vision"

01 Insure > Plans > Other plans > Group vision > **Eye icon** is an empty container (CSS Classes
`ppx2-instile__value ppx2-instile__eye`); the eye was its CSS background. The editor shows an empty container as a
dashed box with "+". The eye now lives in the container as an inline SVG:

1. Drag an **HTML** widget from the panel onto the "+" in Eye icon.
2. HTML Code, paste:

   ```html
   <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M3.33 20C8.33 10 31.67 10 36.67 20C31.67 30 8.33 30 3.33 20" stroke="#F5C02E" stroke-width="3.33" stroke-linecap="round" stroke-linejoin="round"/><path d="M15 20a5 5 0 1 0 10 0a5 5 0 1 0-10 0" stroke="#F5C02E" stroke-width="3.33" stroke-linecap="round" stroke-linejoin="round"/></svg>
   ```

3. Click the **Eye icon** container > Advanced > **Custom CSS**, paste (removes the old background eye, so it is not
   drawn twice):

   ```css
   selector{background:none!important;justify-content:center}
   selector svg{display:block;width:40px;height:40px}
   ```

4. **Update**.

The same drawing is `assets/home-insure-eye.svg`. An Icon widget with Font Awesome "eye" (Regular) also works, but it
is a different, heavier eye than the design's.

### 3. "Book a 20-minute call" becomes "Call 888-388-1720"

Five places. Text, link and icon are the same everywhere:

- Text: `Call 888-388-1720`
- Link: `tel:+18883881720` ("Open in new window" off)
- Icon (buttons only): click the icon > Icon Library > search `phone` > **phone-alt** (Solid; the handset turned to the
  right) > Insert. Icon Position and Spacing stay.

**Home page** (Pages > Home > Edit with Elementor), each a Button widget named "Book a call button":

1. Hero > Text > Buttons > **Book a call button**.
2. Simple, transparent membership > Cards > Side > Book a call card > **Book a call button**. The card's title and
   text ("Not sure yet? Talk it through first." / "A free 20-minute call about plans, eligibility or pricing.") stay.
3. Stop fighting for benefits alone > Text > Buttons > **Book a call button**.
4. **Update**.

**Header 2.0** (Templates > Theme Builder > Header 2.0 > Edit):

1. Main bar > Menu and buttons > **Book a call button**: text, link, icon as above.
2. Main bar > Menu and buttons > **Menu** (Mega Menu widget) > Content > Menu Items > the 5th item,
   "Book a 20-minute call": Title `Call 888-388-1720`, Link `tel:+18883881720`. It shows only in the phone menu, as a
   button under Resources.
3. The HTML widget "Book-a-call link (set it here)" is no longer needed: leave it or delete it.
4. **Update**.

Check, logged out, at 1440 and on a phone: the four buttons and the phone menu item say "Call 888-388-1720"; on the
phone they open the dialer; the navy panel's top right corner is round with the swoosh cut by it; "Group vision" shows
the gold eye. Screenshots of the copy after these fixes: `review/stage9/`.

### 4. Decorations as dim as in Figma

Figma fades every swoosh and star through a luminance mask whose white gradient (opacity 1 to 0) it applies with the
alpha squared; browsers apply it as is, so all of them looked brighter than the design. The fix is in each SVG: the
mask's two stops become eleven with stop-opacity (1 - t)^2. Checked against Figma within 1-2 units per colour channel.
The thin circles are corrected at the same time (1 px instead of 1.2, Figma's radii and centres), and the left swoosh
of the closing call to action gets Figma's 50% opacity. Positions, sizes and layer opacities already matched Figma.

One file per element in `staging-snippets/`; each starts with its Navigator path. Paste the rules (not the comment)
at the end of that element's Advanced > **Custom CSS**, keep what is there, **Update**. Every rule has `!important`,
so it wins over the section's own CSS.

| File | Navigator | What it changes |
|---|---|---|
| `01-home-hero.css` | Home 2.0 > Hero | swoosh and star at the top right; the circle at the bottom left |
| `02-home-01-insure.css` | Home 2.0 > Everything your membership includes > 01 Insure | replaces item 1's snippet: the same clipping to the corners plus the corrected SVG |
| `03-home-pricing-card.css` | Home 2.0 > Simple, transparent membership > Cards > Founding member card | swoosh and star of the $169 card |
| `04-home-final-cta.css` | Home 2.0 > Stop fighting for benefits alone | both circles; both swooshes (left one at 50%) |
| `05-header-key-dates-card.css` | Header 2.0 > Main bar > Menu and buttons > Menu > Benefits dropdown > Columns > Key dates card | swoosh of the Benefits menu card |
| `06-header-founding-card.css` | Header 2.0 > Main bar > Menu and buttons > Menu > Membership dropdown > Founding member card | swoosh of the Membership menu card |

The dropdowns open in the editor by clicking the menu item in the Mega Menu widget's Content > Menu Items. Figma,
before and after, 2x: `review/stage10/compare-*-2x.png` (the hero's Figma column is a 1x render, the largest the
Figma API returns for that frame). The footer has no decorations. The two 0.18-opacity "SVG" frames in the agents cards
are empty in Figma, so nothing is missing there. `export/home-2.0.json` and `export/header-2.0.json` contain all of it.

## Rehearsal on the local copy (2026-12-07)

Done with the clicks above, in the Elementor editor:

1. **Step 4.** Page 16 saved as "Home — before 2.0" (template 1180). Its content is identical to page 16's.
2. **Step 5.** On page 16: Delete All Content, then Insert "Home 2.0" (template 1183, saved from the draft page 1145), then Publish.
   - Page 16 now holds exactly the template's content.
   - URL, status, Yoast title, focus keyword and description, and the menu item are unchanged.
   - No page-settings question appeared.
3. **Step 6.**
   - Header 2.0 (1090) and Footer 2.0 (1093): Include / Entire site.
   - Header #74 and Footer #88: no conditions.
   - Other Theme Builder conditions (single, archive, 404, body end) are unchanged.
4. **Step 7.** Screenshots of Home, Benefits, Membership, About and Apply at 1440 and 390, logged out, are in `docs/site-design/review/stage4/site-*.png`. On every page: the new header and footer, no old ones, no sideways scrolling, no script errors.
5. **Step 2.** The three JSON files were imported on the copy as a test. Each made one template (Page, Header, Footer) without display conditions. The test copies were then deleted.

Not done on the copy: step 1 (the images were already there) and the rollback (the new design stays on).
A raw copy of page 16 before the change, with its settings, Yoast fields and the old conditions, is kept outside the repository: `D:\WORK\OSPanel6\backups\properx-org.local\home-2.0-switch-over\page16-raw-before.json`.
