# Build plan — module «newsletter» (mailing step 4)

**Status:** `[PLAN]` — 2026-12-04; **stage 0 built 2026-12-04** (0a–0g, groups `mail` and `content`
green on the merged tree; the owner looked at the page editor after 0f, fine). **Stage 1 built 2026-12-04** (package `packages/module-newsletter`, seams as code per
contracts-v1, five entities + migration, `RecipientTokens` `{recipientId}.{base64url HMAC-SHA256 over purpose|id}`,
source `subscribers`; harness `module-newsletter` 84, group `mail` green). **Stage 2 built 2026-12-05**
(`Mail\NewsletterRenderer` + layout `emails/newsletter`, the six built-in
blocks, `MailRenderContext` filled, `Mail\ContentCheck`, preview + test mail `Mail\DraftMails`, content
photos `Mail\DmsImages`; test rows state `test` + migration `Version20261205100000` (`test_to`, unique
key widened); harness `module-newsletter` 146; groups `mail` and `content` green on the merged tree).
**Stage 3 built 2026-12-05** (`Sending\NewsletterSending` + `Sending\SendCheck`, job `newsletter`
`every:1m` with chunk pacing below `OutboxSettings::batchSize`, `Mail\Exclusions` shared by live list and
freeze, `Source\ChecksParameters`, `Newsletters::close()` / `draft()`, no migration; harness
`module-newsletter` 198; group `mail` green on the merged tree).
**Stage 4 built 2026-12-05** (`Newsletters::resolveToken()` / `find()` / `recipients()` over
`Tokens\RecipientResolver`; the unsubscribe page `GET /abmelden/<token>` (`#[Stateless]`) and its
capability POST `/abmelden/bestaetigen/<token>` — reserved routes of the module, guest,
`Ui\Controllers\Main\UnsubscribeController`, service `Unsubscribe\Unsubscriptions`, own public
skeleton `html-public-skeleton`; no migration; harness `module-newsletter` 231 incl. the real stack and
the reference capability page). **Stage 4 hardened 2026-12-05** (owner, after a critical review): the
POST carries the new kernel mark `#[CapabilityPost]` (session-free branch, cookies dropped, GET / HEAD /
POST, one token slug ≥ 32, form body; `docs/topics/security.md` «capability POST»), unsubscribes only
with the RFC 8058 body (else 400), `Referrer-Policy: no-referrer` as a header on both actions; F-15
(`ChecksParameters::problems(array, ?int $newsletterId)`) and F-16 (mails cancelled by `close()` end
«Newsletter abgeschlossen — nicht gesendet.») fixed; harness `module-newsletter` 236, `stateless-action`
63.
**Stage 5 built 2026-12-05** (the screens «Newsletter» and «Abonnenten», menu area «Newsletter», dashboard
entry, F-17 `Newsletters::windowUrl()` / `findBySource()`; migration `Version20261205160000` — the
suppression row's flag `unsubscribed`; harnesses `module-newsletter` 268 and `module-newsletter-subscribers`
81, group `mail` and `navigation-seeds` green on the merged tree). Owner's look at the screens open
(release point B).
**Stage 6 — docs done 2026-12-07** (covering this plan and `newsletter-sources-bauplan.md`):
[`docs/topics/newsletter.md`](../topics/newsletter.md) (now the single source of truth for the area — its
`## pending` carries what is still open), the topic trigger map, cross-references in `mail.md` / `mailing.md` /
`contact.md` / `member.md` / `debtor.md` / `creditor.md`, ADR-062 addendum 2026-12-07 (3); the area rows in
`css-backend.md` were already there. **Still open — the owner's release steps:** the GitHub repo and the
Packagist submission (packaging.md: split since 2026-12-04, no tag yet — confirm), the DKIM check of the
hoster for the list headers, F-18 (a docs tag so projects read ADR-062 and the topic).
Decisions in
[ADR-062](../02-decisions/adr-062-newsletter-module.md) (owner 2026-12-04; boards `Newsletter`,
`NewsletterVersand`, `NewsletterAbonnenten` on the developer canvas approved the same day).
**Date:** 2026-12-04
**Input:** the handoff of the first consuming client project (2026-12-04, its own repository),
the critical review of the draft (working papers in `docs/temp/newsletter/`, not in git).
**Binds to:** CLAUDE.md rules 1–10, ADR-003, ADR-018 (fragments + thin hosts), ADR-030
(`canonicalBaseUrl`), ADR-031 (jobs), ADR-047 (windows), ADR-049 (action row), ADR-050 (navigation
seeds), ADR-053 (outbox), `docs/01-handbook/backend-screen.md`, `docs/topics/security.md`
(stateless reads), `docs/topics/mail.md`, `docs/topics/mailing.md`.

---

## 1. Summary

- New package **`z77/module-newsletter`** (`Z77\Module\Newsletter`) on top of module-mailing:
  newsletters built from blocks in one layout, templates by copy, a recipient list from a source,
  sending through the outbox by one job, an unsubscribe page, a subscriber list with import and a
  suppression list. Four seams for a project's domain: sources, blocks, links, listeners.
- **The seams ship first, as code** (stage 1), so the consuming project compiles against real
  classes while the rest is built. Their shape is fixed by ADR-062 and does not change in later
  stages.
- Prerequisites in kernel / module-mailing / module-backend are **own commits before the
  module** (stage 0): `List-Unsubscribe`, `cancelWaiting()`, the mail redirect, the 5xx
  classification, the shared placeholder replacement, the shared block-editor partial.
- Six stages after that; the first usable version for the consuming project is the end of
  stage 5. Roughly 80–95 h in total (rough; the screens are the uncertain part).

## 2. Package and dependencies

```text
module-newsletter ──→ module-mailing (OutboxService, OutboxDraft, deliveriesOf, cancelWaiting)
        ├──→ module-dms      (picked photo = DMS document; ModuleDrive for the derived public files)
        ├──→ module-mandator (MailCompany, the logo slot — already through the kernel registries)
        └──→ kernel          (Message, Mailer, InlineImages, BlockSchemaValidator, Jobs)
```

module-mailing learns nothing about the newsletter (it gains generic API only). Entities announced
in `newsletterConfig.inc.php` → `doctrineEntities`, migrations in `res/migrations/`. A new package
also needs (packaging.md rule): a `split.yml` matrix entry, the repo `z77-ch/module-newsletter`
with an initial commit, the Packagist submission after the first green split,
`extra.branch-alias` `dev-main → 2.x-dev`. **Owner steps:** create the GitHub repo, submit to
Packagist.

## 3. Stages

Every stage: build → the stage's harness → the area group once → owner look where a screen
changed → commit. Tests only after asking the owner (CLAUDE.md Working Method).

### Stage 0 — prerequisites (own commits, own packages)

| # | Change | Package | Notes |
|---|---|---|---|
| 0a | `Message::listUnsubscribe(string $url)` → `List-Unsubscribe` + `List-Unsubscribe-Post`; `MimeMessage` writes them; `OutboxDraft::withListUnsubscribe()`, column `list_unsubscribe` (migration), checked in `problems()`, set in `OutboxSender::message()` | kernel, module-mailing | https only, canonical host, no `<>` / whitespace / CR / LF |
| 0b | `OutboxService::cancelWaiting(list<string> $sources): int` — cancels `queued` rows of those sources | module-mailing | precedent `InvoiceMails::cancelWaiting()` |
| 0c | Mail redirect: `MailDoor` (request host ≠ host of `CANONICAL_BASE_URL`, `www.` ignored, or DEBUG → non-production door; CLI = production), shared key `redirectAllTo` in `config/client/mail.inc.php`; `OutboxDraft::withRedirect()`, column `intended_recipient`; `queueBatch()` redirects on a non-production door and REFUSES there without the key; the Postausgang shows the intended recipient | kernel, module-mailing | outbox mail only; in-request mail is not redirected |
| 0d | Permanent SMTP refusal fails at once: `SmtpTransport` throws a typed exception carrying the code; `OutboxSender` marks a 5xx `failed` without retries (MAILING-CLASSIFY-001) | kernel, module-mailing | changes every outbox mail — its own commit and test |
| 0e | Shared placeholder replacement extracted from `EmailService::documentMail()` (one pass, known names, «a line of only empty placeholders is dropped», subject flattened); `documentMail()` uses it, behaviour unchanged | kernel | the document-mail harness must stay byte-equal |
| 0f | The block-editor markup moves out of `Content/ContentController/edit.tpl.php` into a shared partial (schemas + blocks → `data-ce-*` markup for `editor.js`) | module-backend | content harnesses must stay green; no visible change |
| 0g | Docs: G8 cron path with `link_target: public` (`release-structure.md`, `jobs-and-cron.md`), G9 MAILING-CRON-OUT-001, `security.md` exception «capability POST», `mail.md` image exception + redirect | docs | |

Harnesses: `module-mailing` (0a–0d), `mail-standard` / document mails (0e), `content-*` (0f), a new
`mail-redirect` harness (0c). 0a–0f are independent: parallel builders in worktrees possible.
Estimate 14–18 h.

### Stage 1 — package skeleton and the seams as code

- Package files, `composer.json`, `newsletterConfig.inc.php` with the four registry keys (empty
  lists), the four registry readers (`AccountRemovedListeners::declared()` pattern), `split.yml`.
- Contract classes exactly as ADR-062: `Source\RecipientSource`, `Source\RecipientCandidate`,
  `Block\MailBlock`, `Block\AbstractMailBlock`, `Block\MailRenderContext`, `Block\MailImage`,
  `NewsletterView`, `RecipientView`, `RecipientAccess`, `NewsletterListener`, `NewsletterEvent`,
  `Newsletters` (public methods present; bodies filled in stages 3–4).
- Entities + migration: `newsletter` (title, subject, preheader, blocks JSON, sender identity,
  source key + parameters, state, `secret`, `links_until`, `scheduled_at`, `send_started_at`,
  `closed_at`, `redirect_to`, `is_template`, timestamps), `newsletter_recipient` (snapshot row,
  state, reason, outbox source), `newsletter_exclusion` (manual exclusions by e-mail + reference
  for a draft), `newsletter_subscriber` (e-mail, name, language, state, consent source + time),
  `newsletter_suppression` (e-mail, reason `unsubscribed` | `undeliverable`, time, origin).
- `RecipientTokens` (internal): HMAC derivation and constant-time check, purposes `link`,
  `unsubscribe`, `test`.
- Built-in source `subscribers` («Abonnenten», `marketing`).
- **Release point A:** a tagged dev version the consuming project can `composer require` to
  compile its source, blocks, link declaration and listener. Message to the project session.

Harness `module-newsletter` (new, registered in `tests/groups.php` group `mail`): registries,
value objects, token derivation and tamper refusal. Estimate 8–10 h.

### Stage 2 — rendering, preview, test mail

**Added 2026-12-04 (ADR-062 addendum, owner):** the field kinds `date` / `multiselect` in the shared
block schema + `select` checked against its options (kernel + content `editor.js`, content harnesses
must stay green); normalized parameter values (addendum 4); the preview's transient recipient (addendum 8).

**Open from stage 1:** a test mail from a draft has no frozen recipient row — decide which
recipient id its `test` token derives from (a test row or a pseudo-row); `MailRenderContext`
requires `recipient.newsletterId === newsletter.id`. **Decided 2026-12-05 (main session), built:** a
test row (state `test`, the candidate's snapshot, `test_to` = the test address), never queued or
counted; the preview's transient recipient (id 0) carries the inert token `vorschau`.

- The layout template (override-first): 600 px table, inline styles, `logo` slot, block area,
  foot = `MailCompany` + unsubscribe line (marketing) / fixed service line (service); brand values
  from config (`primary`, `text`, `background`).
- Six built-in blocks: `heading`, `text`, `image`, `image-text`, `button`, `divider`, each with
  its text half under the URL parity rule (`URI_COUNT_ODD`). `cards` later.
- `MailRenderContext` filled: `linkUrl()`, `text()` (mail-safe inline links), `image()` (derive
  once per newsletter into the module's public partition via `ModuleDrive`, max 1200 px, width /
  height / `?v=`), `brand()`.
- The render pipeline: blocks → layout → placeholders (0e) → HTML + text; a throw in a block →
  that recipient «nicht versendbar»; the preview through the SAME path (byte-identical body,
  logo slot filled as `data:` URI in the preview only).
- Placeholder validation over the block field data: unknown name = blocking error naming the
  block; a placeholder in a URL field refused; empty values counted for the warning.
- Test mail at once through `Mailer`, editable address, subject prefix, `test` tokens.

Harness: renderers (both halves, parity), preview = queued body, placeholder errors / warnings,
image derivation. Estimate 14–16 h.

### Stage 3 — sending and the job

**Built 2026-12-05** — status line above; the decisions where the brief was open are in ADR-062, addendum 2026-12-05.

**Added 2026-12-04 (ADR-062 addendum, owner):** `recipients-frozen` listeners before the first render
(addendum 1); `Source\ChecksParameters` shown as blocking (addendum 2); `Newsletters::draft()` (addendum 5).

**From stage 2 and the first consuming project's feedback (2026-12-05):**
- The stored source parameters are checked against the source's schema (`BlockSchemaValidator`,
  `select` / `multiselect` against `options`, `date`) where they are SAVED — `Newsletters::draft()`
  here, the recipient card in stage 5; `LiveList::parameters()` only normalizes (addendum 4).
- The freeze and every count skip test rows (`NewsletterRecipientRepository::ofNewsletter()` /
  `countOf()`); the live list and the empty-placeholder warning count do not yet apply manual
  exclusions and the suppression — both come with the freeze.
- `DraftMails::sendTest()` stores the test row before it sends; a failing send (no `From` address)
  leaves the row (harmless, it is reused). Check «mail configured» (the dialog's blocking error,
  decision 5) BEFORE the row is written, and show it in the test mail dialog too.

- Freeze at the send click (`recipients-frozen`): live computation, dedupe by e-mail + reference,
  manual exclusions applied, suppression applied (`undeliverable` every kind, `unsubscribed`
  marketing only), the redirect stamped (0c), state `sending` or `scheduled`.
- Job `newsletter`, `defaultSchedule: every:1m`: start due scheduled sends (freeze at due time);
  per `sending` newsletter render + `problems()` + queue the next chunk with source
  `newsletter:<id>/<recipientId>`, skipping sources `deliveriesOf()` already knows (idempotent);
  `List-Unsubscribe` on marketing; refused recipients marked with the reason; keep the outbox job
  queued; `queued` / `sent` (once, all rows terminal) events; close at `links_until`.
- `Newsletters::close()` (cancels waiting mails via 0b, idempotent, `closed` event); «Versand
  abbrechen» / «fortsetzen» (same content); «Planung aufheben».
- Per-recipient status from `deliveriesOf()`; re-send a failed recipient, also to a corrected
  address (new outbox row, same token); «Adresse sperren» (S3).
- Listener dispatch after commit, throws logged.

Harness: two newsletters `sending` at once, one invalid address of n, idempotent re-run after a
simulated crash between chunk and row update, suppression rule, close cancels waiting rows,
redirect = test send. Estimate 14–16 h.

### Stage 4 — public pages and the token API

**Built 2026-12-05** — status line above. Decided while building (the brief was open):
- `resolveToken()` accepts `link` + `test` tokens; the unsubscribe page `unsubscribe` + `test`
  (`Tokens\RecipientResolver`, one place). `isTest` = a test token, a test row or a send under a
  redirect; `isOpen` = not closed and `links_until` not passed, read from the database now. An
  anonymised row resolves to null.
- The unsubscribe link ignores `isOpen` (ADR-062: it lives as long as the recipient row). It writes
  the suppression row `unsubscribed` (an address on the list keeps its row — `undeliverable` is wider)
  and turns an ACTIVE subscriber row `unsubscribed`, for every kind alike (the suppression only keeps
  `marketing` away; a `service` mail carries no unsubscribe link). The `unsubscribed` event fires only
  when something changed — idempotent, one event.
- Answers: page 200 / 404 «Link ungültig»; POST 303 → page `?erledigt=1` (display only), 409 a test
  link (re-rendered), 404 unknown; GET on the POST 303; POST on the page 405. The test link's page
  shows the notice AND the button (the tester sees the whole flow; its POST answers 409).
- Layout: the module does not depend on module-frontend — an own lean skeleton
  (`html-public-skeleton`, brand mark, inline styles, no script; the member-area approach), a project
  overrides `Ui/Config/layoutConfig` or the templates `Main/UnsubscribeController/*`.
- The module config gained `groupDefaults` (`main`): the router admits a reserved route's target only
  into a declared group.

**Open after stage 4 (outside the module)** — both resolved 2026-12-05:
- ~~The capability POST passes the AccessGuard, which starts a PHP session~~ — `#[CapabilityPost]`
  (kernel): no session, no `Set-Cookie`, no cookie readable in the action; proved on the real stack
  (harness H). The ADR addendum is the main session's.
- ~~Fence F1 finds `UnsubscribeController`~~ — F1 is an allowlist naming the page (`#[Stateless]`) and
  the POST (`#[CapabilityPost]`); `security.md` updated.

- `GET /abmelden/<token>` (`#[Stateless]`, guest), `POST /abmelden/bestaetigen/<token>`
  (form + RFC 8058 one-click body, its GET → 303), idempotent, test token «nichts geändert»,
  `unsubscribed` event; subscriber state and suppression row written.
- `Newsletters::resolveToken()`, `find()`, `recipients()`.
- A fixture capability page in the harness (stateless GET + separate POST) as the reference for
  projects.

Harness: a GET on every link of a queued mail changes nothing and sets no cookie (criterion 8);
one-click POST without session; `isOpen` before / after `close()`; test token never writes.
Estimate 6–8 h.

### Stage 5 — backend screens (after the approved boards)

**Built 2026-12-05 (screen «Newsletter»; the screen «Abonnenten» by a second builder)** — mount
ADR-018 (`Ui\NewsletterControllerTrait`, host `module-backend/…/Controllers/Newsletter/`), group
`newsletter`, both screens `EDITOR`; menu area seed `module-newsletter.json` (sort 3, after
«Kontakte»). F-17: `Newsletters::windowUrl(int): string`, `Newsletters::findBySource(string $sourceKey,
string $parameter, string $value): list<NewsletterView>` (stored, normalized value; scalar by equality,
list by containment; newest first; templates never). Dashboard `Dashboard\NewsletterDashboard`
(urgent: a send should move and the runner has problems; todo: failed recipients of the last 14
days). Harness section Y (host double over the trait). Decided while building, deviating from the
boards — for the owner's look:
- placeholder chips copy to the clipboard (insert-at-cursor would need the shared editor script);
- the state pill stands in the action row, not in the title bar; the progress is a `<progress>`;
- the send dialog: «n E-Mails senden» (now) in the action row, «Später senden» = date + «n E-Mails
  planen» — instead of a «Jetzt | Am» switch relabelling one button;
- a new source's parameter fields appear after «Speichern»; «Vorschau für» re-renders the window
  (unsaved edits lost — the help says so);
- the live list and the send's recipient list are searched / paged in PHP; the list's status column
  is not searchable; only the window's status card updates itself while sending;
- the chooser («Aus Vorlage …» / «Aus Newsletter …») shows the newest 50, no search (until 2026-12-20 — a
  standard list since, newsletter.md `## screens`).

Open after stage 5: «Senden als» (sender identity) not selectable in the window (resolved 2026-12-07,
newsletter.md NEWSLETTER-SENDER-001); «Löschen …» only
from the list's ⋮; the tab count of «Empfänger» updates on a toggle only; the menu area has sort 3
(the board said 4, which «Finanzen» holds) — owner's look; the tie with «Kontakte» (3) is ordered
by id, so «Newsletter» shows right after it.

**From the consuming project's first real use on staging (8fafad57, 2026-12-05) — for release point B:**
- **F-22 — tab «Empfänger» after a source change:** `_params` renders the STORED source's
  parameters, so after picking another source the tab shows no parameter field, 0 recipients and
  «Die Empfängerliste ist leer.» as a red error — read as a failure of the source, not as «not saved
  yet» (owner there: «hier steht nix von job»). This is the accepted-for-review deviation «a new
  source's parameter fields appear after Speichern». Wanted: re-render the parameter part and the
  live list on the select's change (fetch), or at least a hint line under the select while the
  chosen source differs from the stored one, and no error tone for an empty list of an unsaved
  source. Follow-up the same day: a changed PARAMETER value keeps the list and count of the STORED
  parameters too (426 shown, the source answers 4 for the chosen group), and «Stand hh:mm ·
  Aktualisieren» re-reads the stored state, not the form. Relayed owner wish: «er müsste
  automatisch die Empfänger neu laden je nachdem was gewählt wird, sonst ist das verwirrend» — on a
  change of the source select or of any parameter field, fields, list and count follow the form's
  current values (fetch, debounced), the source's refusal text in place when the combination is not
  readable; minimum otherwise: the list marked «entspricht nicht den Feldern oben — speichern» while
  the form is dirty.
- **F-23 — a project block that needs a source parameter:** the block picker offers every block
  whatever the source; the test mail then refuses «nicht versendbar: Block 2 (…)» — correct, but
  late. Idea (low priority): a block declares the source (or parameter) it needs, the editor warns
  when it is added. The project's own fix: a button on its job page that creates the draft with
  source and parameter set (`draft()`, `findBySource()`, `windowUrl()`).
- **F-24 — `draft()` cannot name its content in practice:** `$copyOf` takes a template's id, but
  there is no public way to find a template (by title) nor to learn what `draft()` copies when
  `$copyOf` is null (`NewsletterRepository::lastIdOfSource()` is not API). And «the newest
  newsletter of the source» counts drafts too — a draft made by mistake or by a test becomes the
  content of the next one (observed there). Open for the owner: additive lookups
  (`Newsletters::templates()` and `Newsletters::lastOfSource()` returning `NewsletterView`) and
  whether «wie letzter Newsletter» should skip drafts (copy the last SENT one). A project deleting
  its own record leaves the draft's parameter pointing nowhere — the project's to guard (it refuses
  the delete while `findBySource()` finds one); no framework action.
- **F-22 / F-24 built 2026-12-05** (owner approved both; decisions in ADR-062 addendum 2026-12-05
  (4)): the tab «Empfänger» is one fetch region that follows the source and the parameter fields
  (core.js `data-fetch-region-follow`, a GET `recipients?…` that writes nothing; refusal in place of
  the list, an empty list quiet, switches disabled until «Speichern», `_psource` tells the save whose
  fields were posted); «wie letzter Newsletter» copies the newest newsletter whose send STARTED
  (`send_started_at` set), `Newsletters::templates()` / `lastOfSource()` added. Harness
  `module-newsletter` 277. Still open: the tab count «Empfänger n» follows only a save or a toggle.

**Screen «Abonnenten» (built 2026-12-05, `Ui\Subscribers\*`, host `NewsletterSubscribersController`,
harness `module-newsletter-subscribers`)** — deviations accepted by the owner the same day: the import
preview comes from a button «Prüfen» (no script), a bucket «doppelt» for addresses repeated in the
import, address and consent read-only after creation (name and language editable), an address on the
Sperrliste skipped in the import with its reason and refused by «+ Abonnent». Also: «Abmelden …» in
the backend fires `unsubscribed` without a newsletter (origin `backend`); «Löschen …» keeps a
suppression row; «Von der Sperrliste nehmen …» only on `undeliverable`; «Übernehmen» is bound to the
preview by a fingerprint (changed rows → nothing written, the new preview shown). «Herkunft» cannot
tell the unsubscribe link from the one-click (neither is stored).

**Suppression flag `unsubscribed` (owner 2026-12-05, found by the subscribers builder):** one row per
address carries one reason and `undeliverable` wins — an unsubscribe on an undeliverable address, or
«Adresse sperren» on an unsubscribed one, lost the recipient's «no»; «Von der Sperrliste nehmen …»
then freed the address once its subscriber row was deleted. The row now keeps the flag (set by
`addUnsubscribed()`, by the constructor for `unsubscribed`, kept by `widenToUndeliverable()`); the
release narrows a flagged row (or one whose subscriber is `unsubscribed`) back to `unsubscribed`.

**From the consuming project (F-17, 2026-12-05):** a project job page wants a button «Newsletter-Entwurf
anlegen» → `Newsletters::draft(<source>, [<its parameter>])` → open the newsletter window. Needs a
stable URL of a newsletter's window (a public helper, not a hard-coded path in the project) and a
lookup of newsletters by source key + parameter value (to show «Entwurf vorhanden» / link it). No
public `send()`: the operator always checks and sends in the dialog (ADR-062 addendum 5).

- Menu area «Newsletter» after «Kontakte» (navigation seed, ADR-050), role `EDITOR`.
- List «Newsletter»: tabs Entwürfe · Geplant/Versand · Gesendet · Vorlagen; action cell split
  «+ Wie letzter Newsletter | ▾» (Leer, Aus Vorlage …, Aus Newsletter …); status in words; row ⋮.
- Window (ADR-047) with action row «Speichern» · «Testmail …» · «Senden …» (ADR-049); tabs
  «Inhalt» (block editor via the shared partial 0f, placeholder chips, preview for a chosen
  recipient), «Empfänger» (source + parameters, live list, exclusion checkboxes, count line),
  «Versand» (status card in its states, recipient list with state and ⋮, «n fehlgeschlagene
  erneut senden», «Abschliessen …» only with recipient links).
- Dialogs: «Testmail», «Senden» (count, duration, warnings, blocking errors, pre-flight,
  «Jetzt | Am …», test-door band), the danger confirmations.
- List «Abonnenten» with tab «Sperrliste»; action cell split «+ Abonnent | ▾» with «Adressen
  einfügen / CSV importieren …»; the import dialog (paste or CSV, consent source, preview count).
- Help texts (the hints drawn on the boards go here), KI-Assistent entries; a dashboard entry for
  a send that needs attention (failed recipients, sending not running).

Harness: controller-level checks where the area has them; the rest by the owner's look (manual
check list with the deploy). Estimate 20–24 h.

**Release point B — first usable version** for the consuming project: stages 0–5 committed, the
group `mail` green, the owner's look at the screens done. Message to the project session with the
version and the tests that ran.

### Stage 6 — topic doc and release

**Docs done 2026-12-07** (status line above); the owner steps below stay open.

**F-18 (consuming project, 2026-12-05):** projects read `vendor/z77/docs` — the tagged 2.0.0 docs;
ADR-062 and its addenda reach them only with a new tag (owner decides the timing; until then the
ADR is on GitHub `main`).

- `docs/topics/newsletter.md` (entry, file map, mental model, flow, rules, known issues, pending,
  see also), `npm run docs:check` green; README of the package; `mail.md` / `mailing.md` /
  `contact.md` updated; the area row in `css-backend.md` → action cell per area.
- Owner steps: GitHub repo, Packagist; DKIM check of the hoster for the list headers (deploy
  check, not code).

Estimate 4–6 h.

## 4. Acceptance criteria of the handoff → stage

| # | Criterion | Stage |
|---|---|---|
| 1 | New from template / last newsletter, independent copies; sent = read-only | 3, 5 |
| 2 | Without project code: subscriber list + built-in blocks send a newsletter with photos, button, unsubscribe line | 1–5 |
| 3 | Preview body byte-identical to the queued body | 2 |
| 4 | One invalid address of n → n−1 sent, the refused one with its reason | 3 |
| 5 | Sent / waiting / failed per recipient; re-send, also to a corrected address | 3, 5 |
| 6 | List headers on marketing mail; GET changes nothing; POST suppresses + event; next newsletter skips with reason | 0a, 3, 4 |
| 7 | Project source, block, link registered without overriding a framework file; `isOpen` before / after `close()` | 1, 4 |
| 8 | GET on every link changes nothing and starts no session | 4 |
| 9 | Unknown placeholder blocks naming the block; empty placeholder warns with count | 2 |
| 10 | Redirect on: only the redirect address receives, the outbox shows the intended recipients | 0c, 3 |
| 11 | Text halves pass URL parity; tests cover renderers, token lifecycle, suppression | 2–4 |
| 12 | Two newsletters `sending` at once | 3 |

## 5. Later (not v1)

`cards` block; source «Kontakte» (S4); public sign-up with double opt-in (S5 second half); the
retention job's schedule (ships unscheduled); bounce mailbox; outbox priority; name in `To:` (G7);
a general header API; language variants; several sends of one newsletter.

## 6. Risks

- **Shared block-editor partial (0f)** touches the content editor every page uses — the content
  harnesses and an owner look at the page editor gate it.
- **Redirect (0c)** changes the queueing of every outbox mail on a non-production door — a door
  without `redirectAllTo` can no longer queue document mails either. Intended (fail-closed), but
  to announce with the deploy.
- **The job runs from `current`:** a full send queued on `next` before go-live of the module is
  not picked up; the consuming project tests full sends only after go-live (ADR-062 consequences).
- **Hoster limits** (messages per hour, size) unknown; the outbox rate (`OutboxSettings`) is the
  lever.
