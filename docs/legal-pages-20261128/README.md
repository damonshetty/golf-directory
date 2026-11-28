# Legal pages on the TEST copy — 28 November 2026

Published on the test site (localhost:8083, golf_dir) only, at Damon's request (FSR retest steering, 28 Nov). Nothing
went to ukgolfmap.co.uk or IONOS. Backup before the change: `/workspace/golf/export/golf_dir-20261128-2336-pre-fsr-legal-pages.sql.gz`
(previous page bodies: `/workspace/golf/export/privacy-page3-before-20261128.html`, `contact-page19-before-20261128.html`).

| Page | WP ID | Slug | Source here | Status (test only) |
|---|---|---|---|---|
| Privacy Policy | 3 | `privacy-policy` | `privacy.html` (from `../legal-pages-20261118/privacy.html`) | published |
| Cookie policy | 23062 | `cookie-policy` | `cookie-policy.html` (new; same facts as the privacy draft's cookie section) | published |
| Contact | 19 | `contact` | `contact.html` (from `../legal-pages-20261118/contact.html`) | published |

- Every operator detail is a placeholder marked **[TO CONFIRM BY DAMON: …]**: legal names, postal address, ICO number, host
  and retention periods, Google DPA entity and GA retention, reply time, admin access. Nothing was invented.
- The contact email is a placeholder too (hello@ukgolfmap.co.uk is planned, forwarding not set up): no `mailto:` links.
- Contact has **no form and sends no email**: the placeholder plus a link to `/report-a-change/`.
- Footer (theme 0.4.9): About · Contact · Privacy · Cookie policy · Terms. Unpublished pages (About, Terms) stay plain
  text, never a link to a 404. "Cookie settings" reopens the banner and its `href` is the published Cookie policy page
  (`dirs_cookie_policy_url()`, falling back to the Privacy Policy's `#analytics`). The banner's "Read our cookie policy"
  link goes to the same page.
- Each page carries a yellow "Test copy" box. Delete it, and fill every placeholder, before anything goes live.
