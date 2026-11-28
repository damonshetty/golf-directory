# UK Golf Map trust / legal pages — 18 November 2026

Drafts only. Nothing was published. Index gate remains off.

## WordPress (test site, localhost:8083, golf_dir)

| Page | WP ID | Slug | Status |
|---|---|---|---|
| About | 18 | `about` | draft (updated) |
| Contact | 19 | `contact` | draft (updated) |
| Privacy Policy | 3 | `privacy-policy` | draft (updated) |
| Terms and Conditions | 6 | `terms-and-conditions` | draft (updated) |
| How we check | 22826 | `how-we-check` | draft (created) |

Plain HTML bodies (best for review) are in this folder:

- `about.html`
- `contact.html`
- `privacy.html`
- `terms.html`
- `how-we-check.html`

Pre-change backup: `/workspace/golf/export/golf_dir-20261118-1420-pre-trust-pages.sql.gz`.

## Footer — not changed

The live footer was **not** pointed at these pages. Footer Help links (`legal.pages` in `directory-config.php`) still list only About, Contact, Privacy and Terms, and `dirs_footer_link()` only turns those labels into links when the page is **published**. Unpublished drafts would 404 if the footer linked them now.

`How we check` is not in the footer list yet. Add `'how-we-check' => 'How we check'` to `legal.pages` when you publish, so the footer does not soft-launch with a missing page.

A matching block template, `templates/page-how-we-check.html`, was added so a preview uses the same document layout as the other legal pages. It includes the existing site footer block; it does not add new footer links.

## Still [TO CONFIRM] for Damon — do not invent

- Partners’ full legal names, or trading name (joint project / partnership; no limited company yet, same as Carp unless you say otherwise).
- Geographic postal address (not a home address; PO box or virtual office is fine). Needed on Contact, Privacy and Terms if the site is run as a business.
- ICO registration number (ZA…). Left blank. For Everything Carp you decided on 16 October 2026 that ICO registration was not needed yet. Same here unless you decide otherwise. Do not invent a ZA number.
- Hosting provider, server location, and host log retention — once hosting is chosen.
- How long we keep reports, suggestions and emails.
- Named data controller beyond “UK Golf Map” + hello@ukgolfmap.co.uk.
- Reply window: written as **5 working days** (Carp’s figure), marked so you can change it.
- Who has admin access, and whether two-step sign-in is on.
- Live map tile host: intended to be Stadia Maps (free plan). The **test site currently uses OpenStreetMap’s own tile server**. Update Privacy and Terms to name the live host before publishing.

## Honest to the current golf tech (theme 0.3.72)

Described as they are now, not as Carp’s live site:

- 28 Nov 2026 (theme 0.4.0): Google Analytics 4 (G-5NZRRLP5PY) runs only after Accept on a cookie banner (Consent Mode v2, nothing sent to Google before Accept). No Independent Analytics. The cookieless ukgm-stats counter still runs with no consent. Policy section `#analytics` has TO CONFIRM marks: Google's data processing terms, and GA data retention (2 or 14 months).
- Cookies: WordPress login cookies only, and only if you are signed in.
- Saved / Compare / “Played it” and quiz scores stay in the browser (local storage).
- Maps: browser loads tiles (OSM on the test site; Stadia planned for launch) → the tile host can see the visitor’s IP. Pins are in our database.
- Weather is off, so it is not described as a live service.
- No site contact form. hello@ukgolfmap.co.uk is shown; forwarding is not set up yet.
- Cloudflare Turnstile is off (no keys in wp-config).
- Reviews and ratings are off (undecided). The pages do not promise a review feature.
- Report a change and Suggest a course are real forms. Claims exist as a published page, but the pages do not promise a full owner-claim flow or outbound email (supply mail is currently logged, not sent).
- Accounts exist; the policy says 18+ and no date of birth. **Gap:** the registration form currently only ticks “I have read the privacy notice”. Suggest a course already has an “I am 18 or over” tick. Add the same tick to registration before launch so the form matches the policy.

## Other notes before publish

- WordPress site title is still “Fairway Friends”, and `brand.name` / `brand.domain` in config are still `[GOLF NAME TBC]` / `[DOMAIN TBC]`. These drafts are worded as **UK Golf Map** / **ukgolfmap.co.uk**. Rename the test site and fill the brand block when you are ready; that is a separate change.
- Delete the yellow draft-note box at the top of each page before publishing.
- Update Privacy again if you add analytics, a banner, Brevo/SMTP, a contact form, weather, or a different map host.
- Cross-links between the five pages are in place. `/privacy/` → `/privacy-policy/` and `/terms/` → `/terms-and-conditions/` can be tidied as one-hop redirects at launch, as Carp did.
- Adapted from Carp’s legal pages and the 18 November 2026 handover (lessons: visitor-facing How we check; official sources only; owners can correct or remove; free site “as is”; England & Wales law with local courts in Scotland/NI; don’t publish 404 trust pages; don’t invent names, address or an ICO number).
