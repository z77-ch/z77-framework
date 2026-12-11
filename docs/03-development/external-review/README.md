# External review packs

**Status:** `[CURRENT]`
**Date:** 2026-12-11

z77 is developed AI-assisted by one developer. Our own reviews are done by the same kind of
assistant that wrote the code, so they share its blind spots. This folder prepares an
**independent review by an agent of a different vendor**, one area at a time.

Each pack is a self-contained brief: it tells the reviewer what to read, what was decided on
purpose, who the attacker is, what to check, what we already know, and how to report. The
reviewer needs no history of the project beyond the pack and the repository.

The framework is open source (MIT), so the packs and the findings are public too. They
contain no secrets, host names or client data.

---

## How to use a pack

1. Give the reviewing agent **one pack file** and **read access to the whole repository**
   (`z77-ch/z77-framework`, branch `main`, or a checkout of it).
2. Tell it: «Review the area described in this pack. Read the context files first, then the
   code in scope. Answer the questions, then report anything else you find in that area.
   Write the result as `docs/03-development/external-review/findings/<nn>-<area>.md` in the
   format the pack describes.»
3. The reviewer does **not** change code, tests or docs; it writes only its findings file, into
   `docs/03-development/external-review/findings/`, and follows the repository's root
   [`AGENTS.md`](../../../AGENTS.md) (read-only role, handoff rules).
   Findings fixed on 2026-12-11 are listed in each pack under «Already fixed — known, skip»:
   the reviewer may check that such a fix is complete but must not report the original finding again.
4. One pack per session. A fresh session per pack keeps the view on one area and the
   context small.
5. The owner triages the findings file: a confirmed finding goes into the matching topic
   doc's `## known issues` / `## pending` (single source of truth per area, see
   [`../../../CLAUDE.md`](../../../CLAUDE.md)), with the `EXT-…` ID kept as a reference. The
   findings file itself stays as the record of the review.

---

## Order of the areas

Highest exposure first: what an anonymous visitor reaches comes before what only a signed-in
backend user reaches.

| # | Pack | Area |
|---|---|---|
| 01 | [01-auth-sessions.md](01-auth-sessions.md) | Backend and member sign-in, sessions, 2FA, remembered devices, password reset, role and ACL gate |
| 02 | [02-api.md](02-api.md) | Stateless JSON API: bearer keys, app users with e-mail code login, device channel, scopes, idempotency |
| 03 | [03-kernel-request-response.md](03-kernel-request-response.md) | Front controller, routing, dispatcher, action constraints, CSRF, typed responses, security headers, error handling |
| 04 | [04-upload-dms-files.md](04-upload-dms-files.md) | Uploads, document management (DMS), ACL on folders and files, file and image delivery, ZIP |
| 05 | [05-rendering-escaping.md](05-rendering-escaping.md) | Templates, escaping, content blocks, frontend editing, client JavaScript (fetch regions, inserted HTML), CSP |
| 06 | [06-caching.md](06-caching.md) | Page cache, data cache, APCu, runtime state; leaks between sessions and stale authorization |
| 07 | [07-finance-posting.md](07-finance-posting.md) | Bookkeeping, posting, number ranges, transactions, period locks, invoices, receipts, bank, VAT |
| 08 | [08-mail-newsletter-public-forms.md](08-mail-newsletter-public-forms.md) | Public forms, mail sending, outbox, newsletter unsubscribe tokens, stats beacon, public chatbot |
| 09 | [09-install-cli-jobs-backup.md](09-install-cli-jobs-backup.md) | Installer and first-admin setup token, web-reachable folders, CLI, cron and job queue, backups, deploy scripts |

Packs 08 and 09 were added beyond the first seven areas: 08 because it holds the remaining
endpoints an anonymous visitor reaches (forms, unsubscribe links, beacon, chatbot), 09
because a weakness in setup, backups or the document root exposes everything at once.

---

## Findings files

The reviewer writes `findings/<nn>-<area>.md`, e.g. `findings/01-auth-sessions.md`. The
format is the same for every area (each pack repeats it):

```markdown
# Findings — <nn> <area>

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-<AREA>-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-<AREA>-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

`<AREA>` is the short code given in each pack (e.g. `AUTH`, `API`, `KERNEL`).

Severity guide:

| Severity | Meaning |
|---|---|
| critical | Anonymous attacker gets code execution, another account, all data, or can forge bookkeeping |
| high | A signed-in user exceeds their role; secret or personal data leaks; a ledger rule can be broken |
| medium | Needs an unusual precondition or a second weakness; denial of service with modest effort |
| low | Defence in depth missing; hard to exploit |
| info | Observation, no direct risk |
