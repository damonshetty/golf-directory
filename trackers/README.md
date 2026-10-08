# Trackers

Plain CSV / Markdown files, one row per item. Keep them in git (they hold no secrets); never put personal data in them
(no private names, home addresses or personal phone numbers – official business contacts only).

| File | What goes in it |
|---|---|
| `manual-add-tracker.csv` | Listings held back or needing a person: no official site, CAPTCHA, phone-only, pin not confirmed, unclear status. `reason` = why held, `action_needed` = the exact next step, `status` = to_do / waiting / done / dropped. One file for every country; don't start side lists. |
| `leads.csv` | Facts or listings seen on other directories, aggregators or social media. They are LEADS ONLY: `status` = confirmed (with the `official_url` that confirms it) / contradicted / unconfirmed. Nothing goes on the site from a lead until the official source confirms it. Never copy their wording or photos. |
| `changes.csv` | Every field changed on a live listing: old value, new value, official source URL, date. Back up the DB first (`scripts/db/backup.sh`). |
| `launch-day-checklist.md` | Everything that must happen around go-live, in order. |
| `post-launch-ideas.md` | Ideas parked until after launch, with who asked and when. |
