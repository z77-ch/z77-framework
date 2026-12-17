# ADR-062 — Newsletter: an own module on top of the outbox, four seams for project domains

**Status:** `[APPROVED]` — addendum 2026-12-04 (questions of the first consuming project, owner); owner decisions of 2026-12-04 (D1, D2, the staging door, closing,
role, S5), the rest decided by the framework session the same day after a critical review. The
screens: three boards on the developer canvas (`Newsletter`, `NewsletterVersand`,
`NewsletterAbonnenten`, palette Schwarz-Weiss) approved by the owner on 2026-12-04, with the
board's proposals: an own menu area «Newsletter» (entries «Newsletter», «Abonnenten») after
«Kontakte»; the newsletter opens as a window over the list ([ADR-047](adr-047-controller-led-windows.md)) with the action row
«Speichern» · «Testmail …» · «Senden …» ([ADR-049](adr-049-form-action-bar.md)), the action cell belongs to the list; warnings
in the send dialog are shown, not ticked off; the suppression list is a tab of «Abonnenten».
**Date:** 2026-12-04
**Topic:** [`newsletter.md`](../topics/newsletter.md) (since 2026-12-07), [`mailing.md`](../topics/mailing.md) (step 4), [`mail.md`](../topics/mail.md).
**Changed by:** [ADR-063](adr-063-marketing-record.md) (2026-12-17, built) — who may get a newsletter: the marketing record of the
address decides; the sources «Kontakte» / «Members», the Art «Werbung an Kunden» and the basis a source proves are superseded.
**Builds on:** [ADR-053](adr-053-mail-outbox-and-attachment-providers.md) (the outbox; step 4 =
the newsletter), [ADR-030](adr-030-system-configuration.md) (`canonicalBaseUrl`),
[ADR-031](adr-031-job-queue-and-cron-runner.md) (jobs).

---

## Context

ADR-053 planned the newsletter as step 4 of the mail plan: drafts per recipient with
`withSource('newsletter:<id>')`, the unsubscribe link the newsletter's job. A client project (a
weekly mailing to 200–450 subscribers of a delivery subscription, every mail personal, with a link
to a page where the recipient changes or skips the delivery until the operator closes the round)
asked the framework for it on 2026-12-04, with a requirements list, four seams and a gap list. The
owner approved the split: the generic tool in the framework, the project's domain in its overrides
and a project module. His yardstick: **creating and sending a newsletter, including the job
handling, must be very simple for the operator** — one layout from blocks, templates by copy, no
marketing automation, no open / click tracking.

Code read for this record (gaps of the request confirmed): `Message` has no header API and
`MimeMessage` hard-codes its headers; no `List-Unsubscribe` anywhere; `OutboxSender` retries every
SMTP failure until `maxAttempts` (a permanent 5xx too); no mail redirect exists; `queueBatch()` is
one all-or-nothing transaction; the recipient name does not reach `To:`; the outbox picks by
`next_attempt_at, id` without a priority. `Request::getBaseUrl()` is the constant
`CANONICAL_BASE_URL`, defined in the CLI boot too.

## Decision

### Home and shape

1. **An own module `module-newsletter`** (package `z77/module-newsletter`, namespace
   `Z77\Module\Newsletter`) on top of module-mailing (owner). It brings entities (newsletter,
   recipient rows, subscribers, suppression list), a backend area, public pages and four
   registries — more than the outbox module holds, and an installation that sends only documents
   does not carry it. Kernel / mailing changes it needs are separate commits in their own
   packages (see 12).
2. **One layout** (override-first template: 600 px table layout, inline styles, the inline `logo`
   slot, the block area, a fixed foot = `MailCompany` + unsubscribe line), two or three brand
   values per installation by config. **Built-in blocks:** heading, text, image, image + text,
   button, divider (+ columns, addendum 2026-12-06); `cards` later. No «hide» in v1 (removing a block from a copy does the same).
3. **Copy is the one reuse mechanism:** «Als Vorlage speichern», «Neu aus Vorlage», «Neu aus
   Newsletter …» (default: the last one). A new newsletter of the screens — copied or empty — is written
   only by its first «Speichern» (addendum 2026-12-08 (2)).

### The operator's flow and the job

4. **No «Empfänger berechnen» step.** In a draft the recipient list is computed live («Stand
   10:42 · Aktualisieren»); manual exclusions are kept by e-mail + reference. The list is FROZEN
   at the send click (a scheduled send: at its due time). Suppression is re-checked per recipient
   at render. (Addendum 2026-12-12: an unsubscribe also withdraws mails already queued, and the
   outbox's manual «Erneut senden» re-checks the list — see the addendum at the end.)
5. **One confirm dialog** shows the count, the duration (`OutboxSettings::rateText()`), the
   warnings (a placeholder empty for n recipients), the blocking errors (unknown placeholder
   naming the block, no recipients, mail not configured, empty `fromAddress`, empty
   `CANONICAL_BASE_URL`, automatic sending not running) and «Jetzt | Am …». That click is the
   whole job handling the operator does.
6. **States** `draft → scheduled → sending → sent`, plus `closed`. Content is frozen from
   `scheduled`. «Planung aufheben» returns a scheduled one to `draft`. «Versand abbrechen»
   cancels the newsletter's waiting outbox rows; «Versand fortsetzen» re-queues the not-sent
   recipients with the SAME content (a corrected text for the rest would be a second send, which
   v1 does not have).
7. **One job `newsletter`, `defaultSchedule: every:1m`**: starts due sends; renders, pre-checks
   (`OutboxService::problems()`) and queues the next chunk (a refused recipient is marked with the
   reason, the send goes on — `queueBatch()` stays all-or-nothing per chunk); keeps the outbox job
   queued; marks a newsletter `sent` when every outbox row is terminal; closes at `linksUntil`.
   Queueing is idempotent per recipient (source `newsletter:<id>/<recipientId>`, existing sources
   skipped via `deliveriesOf()`), because the recipient row and the outbox row are two
   transactions. The operator never sees cron, job, slice, queue or outbox: one status card in
   plain words, with a heartbeat threshold of 3 minutes while work waits. Links to Postausgang /
   Jobs for ADMIN only.
8. **Test mail** at once in the request through `Mailer` (one mail is not «mail in numbers»),
   address prefilled and editable, subject prefixed, links resolving as test.
9. **Role** of the screens: `AuthRole::EDITOR` (owner).

### The seams (contract sent to the requesting project 2026-12-04)

Four registries, each a module config key plus the extension file
`App/Config/<key>Config.inc.php`, merged over all modules (the `AccountRemovedListeners::declared()`
pattern) — a project registers without overriding a framework file.

| Key | Holds | Interface |
|---|---|---|
| `newsletterSources` | key ⇒ class | `Source\RecipientSource`: `label()`, `kind()` (`marketing` \| `service`, fixed in code), `parameters()` (block schema format), `placeholders()`, `recipients(array): iterable<RecipientCandidate>` |
| `newsletterBlocks` | list of classes | `Block\MailBlock`: `type()`, `label()`, `schema()`, `render(array, MailRenderContext): string`, `renderText(…): ?string`, `problems(array, NewsletterView): list<string>`; `AbstractMailBlock` |
| `newsletterLinks` | name ⇒ `['path' => '/…/{token}', 'label' => …]` | — (`MailRenderContext::linkUrl($name)`) |
| `newsletterListeners` | list of classes | `NewsletterListener::handle(NewsletterEvent)`; events `recipients-frozen`, `queued`, `sent` (once), `closed`, `unsubscribed` |

- `RecipientCandidate`: `email`, `name`, `language`, `reference` (opaque, ≤ 128), `values`
  (placeholder values; `vorname`, `briefanrede` are values the source supplies), `excludedReason`.
  Dedupe key = lower-cased e-mail + reference: one address with two subscriptions gets two mails.
- `MailRenderContext`: `recipient`, `newsletter`, `linkUrl()`, `text()` (bold / italic / link,
  mail-safe), `image()` (decision 11), `brand()`. Blocks, sources and listeners run in the cron
  process and in session-less requests: no session, no request, no current user. A throw in a
  block fails that recipient («nicht versendbar: …»), not the newsletter.
- **Placeholders** are replaced by the framework after render, in ONE pass, known names only,
  HTML-escaped in the HTML half, the subject flattened (the replacement of
  `EmailService::documentMail()` extracted into one shared class). A placeholder inside a URL
  field is refused; recipient links are a target select on button and image, never typed text.
- `Newsletters` (the service a project calls): `create()`, `resolveToken()`, `find()`,
  `recipients()`, `close()` (idempotent; cancels waiting mails — owner). `RecipientAccess`:
  `recipient`, `newsletter`, `isOpen`, `isTest`, `mayChange()` (= open and not test).

### Links, tokens, security

10. **Capability links (D3).** A recipient link is a capability for ONE recipient of ONE
    newsletter. Its page is TWO actions: a `#[Stateless]` GET (role guest) that shows and changes
    nothing, and a separate action for a classic form POST, authorised by the token in its path,
    which resolves the token again and asks `mayChange()`. No session CSRF on that POST — CSRF
    protects ambient authority, and here the only authority is the unguessable token; this is
    written into `security.md` as the exception «capability POST». A token never starts a session
    and grants no role and no device key (the member rule on mail links holds). Forwarding a mail
    forwards the capability — accepted, stated in the help. No per-IP throttle (256-bit tokens;
    RFC 8058 one-click POSTs come from shared provider addresses).
    **Tokens are derived, not stored:** `HMAC-SHA256(newsletter secret, purpose | recipientId)`,
    purposes `link`, `unsubscribe`, `test`; constant-time compare. The rendered body sits in the
    outbox in clear text anyway, so a stored hash would protect nothing and would break the
    byte-identical preview and the re-send with the same link. Recipient links live until
    `close()` / `linksUntil`; the unsubscribe link as long as the recipient row exists.
    **Unsubscribe:** `GET /abmelden/<token>` (stateless page with a button) and
    `POST /abmelden/bestaetigen/<token>` (the button and the one-click body; its GET answers 303 to
    the page). `List-Unsubscribe` carries the POST URL. Idempotent.
11. **Images (D2, owner option C).** The logo stays the inline slot. A content photo is a REMOTE
    image: a derived file (max 1200 px wide) in module-newsletter's own public partition
    (`ModuleDrive::saveGenerated()` / `publicUrl()`, the `LogoDrive` pattern), derived once per
    newsletter from the picked DMS document. Exception to the mail rule «MUST NOT link a remote
    image», worded for `mail.md`: *a newsletter content image MAY be a remote `<img>` on the
    installation's canonical host, a derived file of the newsletter's own public partition; alt,
    width and height required; no recipient identifier in the URL (the `?v=` token is allowed).*
    The preview fills the logo slot as a `data:` URI.

### Kernel and mailing changes (own commits, before the module)

12. - `Message::listUnsubscribe(string $url)` (https, canonical host, no `<>` / whitespace /
      CR / LF) → `List-Unsubscribe` + `List-Unsubscribe-Post: List-Unsubscribe=One-Click`;
      `OutboxDraft::withListUnsubscribe()`, column `list_unsubscribe`. No general header API
      until a second header is needed (D5).
    - `OutboxService::cancelWaiting(list<string> $sources)`.
    - **Mail redirect (D9).** `MailDoor`: a request whose host differs from the host of
      `CANONICAL_BASE_URL` (leading `www.` ignored), or DEBUG on, is a non-production door. There
      every OUTBOX mail goes to `redirectAllTo` (shared `config/client/mail.inc.php`); without that
      key the queueing refuses. Decided at the click and stamped on the newsletter (`redirect_to`)
      and the outbox row (`intended_recipient`, shown on the screen); the job passes the stamp on
      and never asks the door. In-request mail (a login code) is not redirected. A send under a
      redirect is a **test send** (owner): `isTestSend`, its tokens resolve with `isTest`.
    - Permanent SMTP refusal (5xx) fails at once (S2, MAILING-CLASSIFY-001) — its own commit, it
      changes every outbox mail.
    - The block-editor markup moves out of `ContentController/edit.tpl.php` into a shared partial
      (schemas + blocks → the `data-ce-*` markup `editor.js` works on); `BlockSchemaValidator` is
      reused as it is.
13. **Suppression (D6).** `undeliverable` applies to every kind, `unsubscribed` to `marketing`
    only. `kind` is fixed in the source class, never chosen by the operator; in doubt `marketing`.
    `List-Unsubscribe` on every `marketing` mail. *(Reversed in part by addendum 2026-12-06 (2):
    the operator chooses the Art per newsletter, `kind` is derived from it.)*
14. **Scope v1 (D7):** S1 «Senden am» yes; S2 yes (12); S3 «Adresse sperren» from a failed
    recipient yes; S4 source «Kontakte» later; S5: paste / CSV import into the subscriber list
    (with consent source and time) yes, public sign-up with double opt-in later (owner).
15. **Retention:** recipient rows anonymised 12 months after sending, by a job that ships without
    a schedule (the operator switches it on). Default, the owner may change it.

## Reasoning

- **Own module:** the outbox is a transport queue with one screen; the newsletter is a domain
  with entities, public pages and registries. Opt-in by `composer require`, no weight for an
  installation that sends only documents (Rule 9).
- **Live list, one dialog, one job:** an explicit «berechnen» step is a step to forget, and a list
  computed on Monday is wrong on Thursday. Everything the operator must know before sending —
  count, duration, what is wrong, whether sending works at all — fits one dialog; everything after
  the click is the job's. The outbox screens are ADMIN screens in job vocabulary; the newsletter
  screen must not send the operator there.
- **Derived tokens:** the outbox stores every rendered body, links included; a hash table would
  be a second copy of a secret already in the database, at the cost of the byte-identical preview
  and of a stable link on a re-send.
- **Two actions per capability page:** a `#[Stateless]` action may not write
  (`StatelessAction`), and a stateless GET is what keeps a link scanner from starting a session.
- **Remote content images in a derived partition:** inline photos make 300–500 KB per mail × every
  recipient × every retry; `/media` slug URLs break when a folder is renamed after the send, and
  the framework ships no image profile a mail variant could rely on.
- **The door is the host:** `next` and `current` share config and data, and the cron runs only
  through `current`; a release-local flag would be fail-open and travel with the release. The host
  is intrinsic, needs no setup, and the only thing a forged Host can cause is a redirect to the
  configured test address. The reverse direction is not covered by the code (precision 2026-12-12,
  external review 08): a `next` docroot that ALSO answers the canonical host would classify its
  web-triggered queues as production. Name-based virtual hosts route the canonical host to
  `current`; the hosting MUST NOT map the canonical host to `next` — a deploy rule, not a code check.

## Consequences

- The requesting project builds its source, blocks, links, listener and its order page against the
  seams in parallel; the seams are stable from this record on.
- A full send from a staging door is a real send in the shared database, marked as a test send.
  Links in redirected mails open the canonical host (`current`'s code), and the `newsletter` job
  runs from `current`: a full-send test on `next` works only once `current` contains the module.
- `security.md` gains the written exception «capability POST»; `mail.md` gains the image exception
  and the redirect; `mailing.md` step 4 points here.
- The boards are approved (status line); the screens are built after them (Rule 8). Short hint
  texts drawn on the boards (placeholder chips, CSV columns, «gleicher Inhalt») go into the help,
  not onto the screen.

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Step 4 inside module-mailing | Entities, public pages and four registries in the transport module; every document-only installation would carry them |
| Explicit «Empfänger berechnen» snapshot | A forgotten step and a stale list; the live list frozen at the click does the same with nothing to forget |
| Random token per recipient, only the hash stored | Protects nothing (the body with the link is in the outbox in clear text); breaks the byte-identical preview and the re-send |
| One URL for GET and POST of a capability page | A `#[Stateless]` action answers POST with 405; a stateful GET would start a session for every link scanner |
| Per-IP throttle on token pages and one-click | Buys nothing at 256 bit; one-click POSTs come from shared provider IPs, a valid link would look dead behind a NAT |
| Inline photos (option A) | Mail weight × recipients × retries |
| `/media` URLs in a project image profile | The framework ships no profile; slug URLs break when folders change after the send |
| General `Message::header()` with a deny list | More API surface than the one need; a deny list always misses a header |
| `mail.redirectAllTo` as DEBUG only, or a release-local flag | Shared config makes DEBUG the same on both doors; a release flag is fail-open and moves with the release |
| Disable «Senden» on a staging door | Simpler, but no full-send test before go-live (owner chose the redirected test send) |
| Five-method listener interface | Every new event breaks implementers; one `handle(NewsletterEvent)` and unknown names ignored |

## Addendum 2026-12-04 — questions of the first consuming project (approved by the owner)

Asked by the first consuming project after building its own source against the stage-1 package.
Everything here is ADDITIVE: no contract of v1 changes its signature.

1. **`recipients-frozen` runs before the first render — guaranteed.** The freeze commits the
   recipient rows, then every listener on `recipients-frozen` is called (same process, in
   declaration order), and only THEN does the newsletter move to `sending` — no chunk is rendered
   before the listeners returned. A listener still cannot stop a send (a throw is logged and
   changes nothing); a recipient whose project data is missing is stopped by the project's BLOCK
   throwing for that recipient («nicht versendbar: …»).
2. **A source may check its parameters** — an optional second interface
   `Source\ChecksParameters::problems(array $parameters): list<string>` (German sentences). The
   draft's recipient card and the send dialog show them as BLOCKING errors. A source without it
   keeps working; a throw from `recipients()` is shown the same way («Empfängerliste konnte nicht
   berechnet werden: …») and blocks the send.
3. **Two more field kinds in the shared block schema** (kernel `BlockSchemaValidator` and the
   content `editor.js` — content blocks gain them too): `date` (stored `Y-m-d`) and `multiselect`
   (stored `list<string>`, each value checked against `options`). For both kinds the server
   checks the value; a plain `select` is checked against its options from now on as well.
4. **Parameter values reach `recipients(array)` / `problems(array)` normalized**, as the schema
   stores them after validation: `text` / `url` / `select` / `date` → `string` (`''` when empty),
   `bool` → `bool`, `document` → `int` or `null`, `list` / `multiselect` → `list`; a key the
   stored row lacks gets the field's default. A source never parses form input.
5. **A draft can be created from project code** — `Newsletters::draft(...)` (a project job such as a
   weekly mailing: a new draft from a template or the last newsletter, with source key and
   parameters; actor named by the caller); the exact signature is fixed in stage 3. The operator
   still checks and sends it — no automatic send.
6. **Not built: re-including a recipient the source excluded** (owner) — the source's
   `excludedReason` is final (for a marketing source it is the consent).
7. **Feedback after a capability POST** (pattern, no new API): on success the POST answers 303 to
   its stateless GET page, which shows the state from the database (the saved order, «abgemeldet»);
   a display-only query flag such as `?gespeichert=1` may choose the sentence — it authorises
   nothing. On a validation error the POST re-renders the form with the errors (422), no redirect;
   a refusal of the project's service (deadline passed, sold out, a test link) re-renders the page
   with the reason (409). No session, no flash message. The stateless GET carries `#[Stateless]`
   WITHOUT `#[HttpMethod]`: the attribute alone answers a POST with 405 (`StatelessGuard`), while
   `#[HttpMethod('GET')]` makes the Dispatcher answer it 404 before the guard (both refuse; 405 is
   the documented answer).
8. **The preview of a draft renders for a TRANSIENT recipient** from the live list («Vorschau als …»,
   the first one by default): a `RecipientView` with the candidate's e-mail, name, language,
   reference and values, `id` 0 and the draft's `newsletterId`. A block must not rely on the id;
   the test token for it is fixed in stage 2 (bauplan, open from stage 1).

## Addendum 2026-12-05 — fixed while building stage 3 (main session)

1. **`Newsletters::draft()` signature** (addendum 5):
   `draft(string $sourceKey, array $parameters, string $actor, ?int $copyOf = null, string $title = ''): NewsletterView`.
   `$copyOf` names a template or a newsletter; `null` copies the newest non-template newsletter of
   the same source («wie letzter Newsletter»), none → an empty draft; `$title` `''` → «<source
   label> <date>». The parameters are validated against the source's schema (unknown source or a
   refused value → `InvalidArgumentException`; an unknown `$copyOf` → `OutOfBoundsException`);
   `ChecksParameters` problems do not refuse the draft — they block the send.
2. **Outbox source of a re-send** (refines decision 7): the first attempt is
   `newsletter:<id>/<recipientId>`; «Erneut senden» and «Versand fortsetzen» queue a NEW outbox row
   with `newsletter:<id>/<recipientId>/2`, `/3` … — with the same source the idempotency rule would
   skip the re-send. Recipient id and token stay the same.
3. **«Versand abbrechen»** (decision 6) cancels the waiting outbox rows and marks the recipients not
   yet queued `failed` («Versand abgebrochen — nicht gesendet.»); the newsletter ends `sent`.
   «Versand fortsetzen» takes exactly those recipients up again. `close()` on a scheduled newsletter
   closes it unsent; on a draft it refuses.
4. **Chunk pacing** (decision 7): the job queues a newsletter's next chunk only up to
   `OutboxSettings::batchSize` minus its mails still waiting — per newsletter never more than one
   outbox batch waits, so mails other callers queue meanwhile (document mails) wait about one
   batch at most. An outbox priority stays «later» (bauplan §5).
5. **«Automatic sending not running»** (decision 5) blocks when the runner's heartbeat is missing or
   older than 180 s, or the schedule `newsletter` is switched off. A scheduled send the source
   refuses at its due time stays `scheduled` and is tried again every pass (one job-log line).

## Addendum 2026-12-05 (2) — stage 4: the unsubscribe POST without a session (owner)

A critical review found the confirm action of the unsubscribe page on the stateful path: the
AccessGuard synced the member bridge (device cookie read), a session started and a cookie was set on
every button click, every RFC 8058 one-click and every scanner GET of the `List-Unsubscribe` URL —
against the «capability POST» rule (security.md). Owner decision after the review:

1. **The POST carries `#[CapabilityPost]`** (new kernel attribute, security.md «capability POST») —
   this replaces «the POST carries no mark» of decision 10 and of addendum 2026-12-04 point 7. The
   kernel guarantees on that branch: no session, the request's cookies emptied before the action,
   only GET / HEAD / POST, exactly one token slug of at least 32 characters, a form body only;
   `no-store` on HTML and redirects; errors answer as the JSON envelope (accepted). The stateless
   GET page keeps `#[Stateless]`. A project's capability page follows the same pair (GET
   `#[Stateless]`, POST `#[CapabilityPost]`); the harness's reference page does.
2. **The POST unsubscribes only with the RFC 8058 body** `List-Unsubscribe=One-Click` (the page's
   form sends it as a hidden field); without it → 400 with the page, nothing written. A fetch-mode
   one-click (webmail script) unsubscribes.
3. **`Referrer-Policy: no-referrer` as a response header** on both actions (not only the skeleton's
   `<meta>`, which a project override could lose).
4. **The unsubscribe link ignores `isOpen`** — it lives as long as the recipient row; it writes a
   suppression row `unsubscribed` (origin `newsletter:<id>`) and sets an active subscriber
   `unsubscribed`, for both kinds; a test token answers 409 and writes nothing.
5. **`Source\ChecksParameters::problems(array $parameters, ?int $newsletterId)`** (contract change
   agreed with the only consumer, F-15): the newsletter id, `null` before a draft exists — a source
   can tell its own newsletter from another one.
6. Mails cancelled by `Newsletters::close()` end with «Newsletter abgeschlossen — nicht gesendet.»
   (F-16), «Versand abbrechen» keeps «Versand abgebrochen — nicht gesendet.».

## Addendum 2026-12-05 (3) — stage 5: the screens (owner)

1. **The suppression row remembers an unsubscribe** (decision 13 refined). One row per address keeps
   the wider reason `undeliverable`, and a flag `unsubscribed` keeps the recipient's «no» beside it
   (migration `Version20261205160000`). «Von der Sperrliste nehmen …» (only on `undeliverable`)
   narrows a flagged row back to `unsubscribed` instead of freeing the address — also when the
   subscriber row was deleted. An unsubscribe is taken back only by the recipient, with a new
   sign-up.
2. **F-17, for a project's own button:** `Newsletters::windowUrl(int $newsletterId): string` (the
   window's stable address) and `Newsletters::findBySource(string $sourceKey, string $parameter,
   string $value): list<NewsletterView>` (the stored, normalized parameter: a scalar by equality, a
   list by containment; newest first; templates never). Still no public `send()`.
3. The board deviations the owner accepted are listed in the build plan under stage 5.

## Addendum 2026-12-05 (4) — F-22 / F-24 (owner)

Reported by the consuming project from its first real use on staging (build plan, stage 5); both
fixes approved by the owner the same day.

1. **F-22 — the tab «Empfänger» follows the form, live.** Source, parameter fields, count line and
   live list are ONE fetch region (`_recipients`) that follows its fields (core.js
   `data-fetch-region-follow`, fetch.md): a change of the source or of a parameter (typing after
   400 ms) reloads it through `recipients?id=…&source=…&_psource=…&p[…]` — a **GET that writes
   nothing**. The unsaved combination is computed on a detached copy of the newsletter (`clone`, never
   flushed): the schema first (`BlockSchemaValidator`, the save's check), then the source's
   `ChecksParameters::problems()`; a refusal (or an unknown source) stands **in place of the list**,
   quiet, and the source is not asked for recipients. An empty list of a readable combination is no
   error («Die Quelle liefert keine Empfänger.»; the send dialog still blocks it). The list's own
   links («Aktualisieren», search, sort, page) carry the form's values. «Speichern» stays the only
   save and checks again.
2. **The save knows which source the fields were rendered for** (hidden `_psource`):
   `NewsletterDrafts::saveRecipients(…, ?string $parametersOf)` stores parameters rendered FOR a new
   source with it (checked first — refused: nothing changes, the window shows the error and the typed
   values); fields of another source (no script) keep the old rule — a new source starts with its
   defaults. The multiselect's hidden '' is dropped from posted lists (it made every ticked
   multiselect parameter fail the schema).
3. **The «Senden» switches of an unsaved combination are disabled** («Erst nach «Speichern»», one
   hint line «Nicht gespeichert — …» under the fields): an exclusion belongs to the saved list. With
   the stored values they work as before (manual exclusions apply in the preview too). The preview
   on tab «Inhalt» keeps rendering the stored newsletter. The tab count «Empfänger n» stays the
   stored list's until the save.
4. **F-24 — «wie letzter Newsletter» copies the newest newsletter whose send has STARTED** — in
   `Newsletters::draft()` without `$copyOf` (`NewsletterRepository::lastIdOfSource()`) and in the
   list's «+ Wie letzter Newsletter» (`lastId()`). «Started» = `send_started_at` set (the freeze
   claimed; never reset): sending, sent, aborted, closed after a send. Drafts — also one taken back
   from «geplant» — and templates never count; «newest» = the highest id (order of creation). None:
   an empty draft, as before.
5. **F-24 — two lookups, additive to contract v1:** `Newsletters::templates(): list<NewsletterView>`
   (every template, the newest first — a project picks one by `title` and hands its `id` to
   `draft()`), `Newsletters::lastOfSource(string $sourceKey): ?NewsletterView` (exactly what
   `draft()` copies without `$copyOf`).

## Addendum 2026-12-06 — a seventh built-in block «Spalten» (owner)

From the owner's target of 2026-12-06 (standard blocks for heading, text, image, columns and the
company frame); build plan `newsletter-sources-bauplan.md`, stage 5. Refines decision 2.

1. **Seven built-in blocks:** heading, text, image, image + text, **columns**, button, divider
   (registry order; `cards` stays «later»). `Block\Builtin\ColumnsBlock`, type `columns`,
   label «Spalten».
2. **The schema uses existing field kinds only:** one `list` field `columns` with `min` = `max` = 2,
   each row an object of `document` (optional, `accept` image), `alt`, `heading`, `text` (inline
   bold / italic / link / break, like the Text block), `link` (the recipient-link select) and
   `url`. The block editor renders it as an object list — the media field inside a row is the one
   the content editor's `media-gallery` uses; `Mail\ContentCheck` walks list rows already
   (placeholders, addresses, pictures) and needed no change. `problems()`: a photo without alt
   text, link and address both set (and the other target problems of `targetProblems()`), a target
   with neither photo nor heading to hang on.
3. **The target of a column** links its photo; without a photo, its heading — one link per column,
   so the text half carries exactly as many addresses as the HTML half has links (`URI_COUNT_ODD`).
4. **No stacking, two columns only.** One table row, two fixed cells of 258 px (536 − 20 px gap),
   `valign="top"`, inline styles, the photo `width:100%` — the `image-text` technique. The columns
   stay side by side in every client and get narrower on a phone. Stacking would need a `<style>`
   media query (the layout has no `<style>`, Gmail apps drop it in part) or the fluid-hybrid
   technique with Outlook conditional comments — not built. A third column would be ≈ 65 px wide
   on a phone; `max` 3 is a one-line change after a look at real clients.

## Addendum 2026-12-06 (2) — the Art per newsletter (owner)

From the owner's discussion of 2026-12-06 and his decisions Q5, Q7, Q8 the same day; build plan
`newsletter-sources-bauplan.md` §2 (D1–D3, R1–R5), §3, §4 (contract v1.1) and the simplicity
review §8, stage 1. **Reverses decision 13 in part:** the kind moves from the source to the
newsletter.

1. **The newsletter states its Art (D1)**, one of three, on EVERY source (Q7 — the source never
   restricts the choice; whether a mail is advertising depends on its content, not on where the
   addresses come from): «Werbung mit Einwilligung» (`opt_in`), «Werbung an Kunden» (`customer`,
   the operator's own similar offers to existing customers — allowed without opt-in when every mail
   offers the refusal), «Mitteilung (keine Werbung)» (`service`). A select «Art» below «Quelle» on
   the tab «Empfänger», always the same three options, part of the follow region (F-22: the probe
   GET computes the unsaved Art on the detached copy). The explanation is the help's (one field
   section), not the screen's.
2. **One stored value, one derived (R1).** `newsletter.basis` is stored; `kind` stays a column and
   `NewsletterView::$kind`, written with every change: `opt_in` / `customer` → `marketing`,
   `service` → `service`. `kind` keeps ONE meaning — «advertising or not» — and everything that
   reads it for the unsubscribe (the suppression, the job's re-check, `List-Unsubscribe`, the foot
   link) is unchanged; `basis` is read at one place, the accept rule.
3. **Every recipient carries its basis (D2, D3)** — what the source can PROVE for that person:
   `RecipientCandidate::$basis` `opt_in` | `customer` | `none`, per candidate, not per source. `null`
   (a source of contract v1) = the mapping of the source's `kind()`: `marketing` → `opt_in`,
   `service` → `none`. **The accept rule is one rank comparison** in `Mail\Exclusions::apply()`: a
   candidate ranks `none` 0 < `customer` 1 < `opt_in` 2, the newsletter needs 2 (`opt_in`), 1
   (`customer`) or 0 (`service`); below it → «keine Einwilligung» (an `opt_in` newsletter) or «keine
   Kundenbeziehung» (`customer`). One reason per candidate, precedence **R2**: the source's own
   reason → manual → suppression → basis. A source that proves nothing under an advertising Art
   needs no special case: everyone excluded with the reason, the send blocked as an empty list.
   The basis is NOT re-checked after the freeze and not stored per recipient (R3 dropped by §8 —
   the frozen row with its `excluded_reason` plus `newsletter.basis` say what the send relied on).
4. **Unsubscribe (Q5):** `unsubscribed` keeps BOTH advertising Arten away, never a `service` mail;
   `undeliverable` every mail — through the derived `kind`, no code change. One refusal per address
   for all advertising; a later consent does not lift it (only a new sign-up by the person,
   addendum (3) point 1). `List-Unsubscribe` and the foot link on `opt_in` and `customer` mails.
   **One** advertising foot line, true for both: «Keine weiteren Nachrichten dieser Art erhalten:
   Abmelden» (the link; owner, §8.3 question 3); the service line as before. The layout gets no new
   variable — a project's override keeps working.
5. **No tick (Q8):** choosing the Art IS the operator's statement; the send dialog shows the fact
   line «Art: …» only. «Warnings are shown, not ticked off» stands; no `newsletter.sent_by`.
6. **A draft's Art:** a new draft starts with the mapping of its source's `kind()` (`marketing` →
   «Werbung mit Einwilligung», the safe side; `service` → «Mitteilung»); a copy keeps the
   original's; a source change without fitting fields resets it to the new source's default (the
   save's `_psource` rule of addendum (4)); editable in `draft` only (part of what `scheduled`
   freezes). `Newsletters::draft()`: an explicit `$basis` beats the copied newsletter's, which beats
   the source's default; another string → `InvalidArgumentException`.
7. **Contract v1.1 (additive; the consuming project's answers §4.4a):** `RecipientCandidate` gains a
   LAST argument `?string $basis = null`; `NewsletterView` a LAST argument `?string $basis = null`
   (null → derived from `$kind`); `Newsletters::draft()` a LAST argument `?string $basis = null`.
   `RecipientSource` is unchanged — `kind()` keeps a job (the Art of a new draft, the basis of a
   candidate without one) and is not deprecated. **Not built:** `Source\OffersBases` (Q7), a
   `Source\ChecksBasis` with the source's own refusal sentence (deferred, §8.3 question 1 — the
   accept rule refuses already; additive later). The consuming project (a `service` source) works
   unchanged: its newsletters start as «Mitteilung», it sees the select.
8. **Data, expand only** (`next` and `current` share the database): `newsletter.basis` VARCHAR(12)
   NOT NULL DEFAULT '' (migration `Version20261206120000`), every row filled from its kind. A row
   with '' (inserted by an older release) — or whose `kind` an older release changed alone — reads
   as the mapping of `kind`: `kind` and the Art always agree. Nothing the send reads changed, so a
   newsletter in flight behaves as before.
9. **R4 — the legal texts are the operator's.** The framework offers the three Arten, the wording
   and the records; whether a text is advertising is the operator's judgement (the help says so).
   The wording of the three labels, the two reasons and the foot line is checked once by the owner
   (his call: by a lawyer) before stage 1 ships. **R5** (for the contact source, stage 3): two
   contacts sharing one address are ONE recipient — the strongest basis, then the lowest id.

## Addendum 2026-12-07 — the source «Kontakte» (owner decisions Q2, Q4 of 2026-12-06)

Stage 3 of `newsletter-sources-bauplan.md`. **Decision 14 S4 («Kontakte» later) is built:**
`Source\ContactSource` (key `contacts`) lives in this module, optional — module-contact is a
composer `suggest`, never a `require`, and never depends on this module (Q4). The config entry is a
literal; the internal interface `Source\OptionalSource::available()` (installed AND registered, the
`LogoDrive` pattern) is asked by `RecipientSources` BEFORE the entry's checks, and an unavailable
source is skipped (a stored `source_key` then reads as an unknown source). One parameter «Rolle»
(«Alle Kontakte» or a registered `contactRoles` entry implementing `ListsContacts`); inactive
contacts never; the address chain «Newsletter» → main → `contact.email`, none → excluded «keine
E-Mail-Adresse»; the basis per contact: a recorded consent → `opt_in`, else a role whose
`provesCustomer()` is true (Q2: an active debtor OR creditor profile) → `customer`, else `none`;
**R5** (addendum (2) point 9) applied in the source. A new draft starts as «Werbung mit
Einwilligung» (`kind()` = marketing). Cost: 2 queries + at most one per listing role.

## Addendum 2026-12-07 (2) — the source «Members» (owner decision Q3 of 2026-12-06)

Stage 4 of `newsletter-sources-bauplan.md`. `Source\MemberSource` (key `members`, label «Members»)
lives in this module, optional like `contacts` — module-member is a composer `suggest`, the entry a
literal behind `OptionalSource::available()`. It delivers the ACTIVE accounts of module-member (one
read of the file store), no parameters. **Q3:** every candidate's basis is `none` — an account
records no consent and no customer relationship; with an advertising Art the accept rule excludes
everyone, no special case. A new draft starts as «Mitteilung» (`kind()` = service). The config
switch `memberSource.basis` is deferred (bauplan §8.3 question 2). A project's pause of a membership
(ADR-038, the project's rows) is not known to this source — a project that needs it registers its own.

## Addendum 2026-12-07 (3) — topic doc

Stage 6 of both build plans: the area's current state, rules, known issues and pendenzen are in
[`newsletter.md`](../topics/newsletter.md) from now on; this record keeps the decisions. Nothing
decided here changes.

## Addendum 2026-12-07 (4) — decision 15 built: the job `newsletter-retention`

NEWSLETTER-RETENTION-001 (framework session; details the decision left open, simplest safe choice
each — the owner may change them):

1. **The job** `newsletter-retention` («Newsletter-Empfänger anonymisieren»,
   `Jobs\NewsletterRetentionJob`) ships WITHOUT a schedule, as decided; the operator switches it on.
2. **«12 months after sending»** is measured from `sent_at` (every outbox row terminal the first
   time; a re-send never moves it), else `closed_at` for a newsletter closed before it was ever
   `sent`. Only newsletters `sent` or `closed`; a newsletter `sending` (a re-send or «Versand
   fortsetzen» in flight) and a `pending` row are never touched. The window is a constant
   (`RETENTION_MONTHS` = 12), not a config key.
3. **What goes, what stays:** every row of the newsletter, test rows included, gets the e-mail
   filler `anonymized-<id>@invalid` and loses name, reference, values, `reason` (it can quote the
   address) and `test_to`; state, `excluded_reason`, language, outbox source and `created_at` stay —
   the counts per state stay. The suppression list, the subscribers, a draft's manual exclusions
   and the outbox rows are not touched (the outbox's own retention is MAILING-RETENTION-001).
4. **An anonymised row** opens no token (as decided in stage 4: the unsubscribe page answers «Link
   ungültig»), is never queued again (`requeue()` refuses it in the UPDATE) — «Erneut senden» and
   «Adresse sperren» refuse it with a sentence.

## Addendum 2026-12-07 (5) — «Senden als» (owner)

NEWSLETTER-SENDER-001 (owner decision 2026-12-07; the rest the framework session's simplest
consistent choice): the From ADDRESS stays the installation's no-reply account
(`config/client/mail.inc.php`), never changed; the newsletter is signed by a sender identity of the
user who sends it — From display name + Reply-To (mail.md «sender identities»), exactly as the
debtor documents:

1. **The send dialog** («Senden …», both «senden» and «planen») offers the shared picker
   `partials/senderIdentityField`, the user's first identity preselected; the POST is resolved again
   with `SenderIdentities::choose()` for the CURRENT user. No identity → the hint, no button, the POST
   refused; a forged index refused.
2. **Stored with the transition that wins** (`NewsletterRepository::schedule()` / `claimFreeze()`,
   the same UPDATE): a refused or lost click writes nothing. A scheduled send keeps the identity
   chosen at «planen» for its due freeze; «Erneut senden» and «Versand fortsetzen» keep the one
   stored at the click.
3. **The test mail** carries the same picker and is signed by the chosen identity (not by a stored
   one); no identity → no test mail.
4. **A copy carries no identity** — «Kopieren», «Wie letzter Newsletter», «Aus Vorlage …» and
   `Newsletters::draft()` (contract v1.1: the documented «Senden als» of the copied content is
   dropped; no signature change). Whoever sends signs. There is no public send API, so no
   project path sends without the dialog.

## Addendum 2026-12-08 — the parameter «Gruppe» of the source «Kontakte» (owner)

contact-groups-bauplan.md §7 / stage 2, built as ui-patterns K8 (owner question 2026-12-08, the
recommendations accepted): `ContactSource` gains a second parameter after «Rolle», `group`
(«Gruppe», a required select): «Alle Gruppen» (default `all`) or ONE contact group, labelled with
its path in tree order («Kunden › Schweiz › Deutsch»). A group includes its sub-groups and is ANDed
with the role. The field is offered whenever module-contact has contact groups, also with an empty
tree — a field that vanished would let `normalize()` turn a stored group into «all». A draft saved
before has no `group` and reads «all». A stored group that was deleted is refused, never widened:
`ContactSource` now implements `ChecksParameters` («Die gewählte Gruppe gibt es nicht mehr — bitte
eine andere wählen.» — blocking in the recipient card, the send dialog and for a scheduled send),
and the window's select keeps the stale value as «— nicht mehr vorhanden —» so a save refuses it.
Additive: a second parameter of a built-in source; contract v1 / v1.1 and every signature unchanged.

## Addendum 2026-12-08 (2) — a new newsletter is written only on «Speichern» («Weg 1», owner)

Owner, 2026-12-08: «wenn ich +neuer newsletter klicke dann wird sofort ein newsletter angelegt
obwohl ich noch gar nicht speichern geklickt habe» — and on the recommendation «ja, Weg 1
starten». Until then every entry point (`create`, `copy`) wrote the draft at the click and opened it
for editing; an untouched window left a draft in «Entwürfe».

1. **Decision 3 refined:** a copy (or an empty newsletter) is BUILT in memory and opens in the
   newsletter window UNSAVED; its first «Speichern» writes it — content and recipients checked
   first, then one write (`NewsletterDrafts::buildBlank()` / `buildCopy()` / `createFrom()`). A
   refused first save writes nothing. The order window's recipe (`OrderControllerTrait::addAction()`):
   one action `add` — GET renders, POST creates, the saved newsletter replaces the new window
   (`open-window` with `replace`). Every entry point opens unsaved: «+ Wie letzter Newsletter»
   (`from=last`, resolved at the GET to `from=copy&copy=<id>&fresh=1` so the POST names the same
   original), «Leer», the chooser's «Übernehmen» (loads into the chooser window), «Kopieren» (⋮ and
   the action row), «Neuer Newsletter aus Vorlage».
2. **The button stays «Speichern»** — the newsletter is a draft after it as before (no «Erstellen»).
   It carries no `data-dirty-submit`: an untouched prefilled copy is savable as it is. The form
   starts `data-dirty="clean"`, so × on an untouched new window closes without a question.
3. **What needs a stored newsletter waits:** «Testmail …» and «Senden …» are disabled with the title
   «Erst nach dem ersten Speichern»; the tab «Versand» is left out; the live list's «Senden» switches
   (manual exclusions keyed by the newsletter id) are disabled. What works unsaved: the content, the
   block editor, the placeholders, the recipients (source, Art, parameters, count, list — F-22 already
   computes on a detached copy). The preview leaves out the blocks with a picture (a content photo is
   derived into the newsletter's own DMS folder, which needs its id) and says «Blöcke mit Bild
   erscheinen in der Vorschau erst nach dem Speichern.».
4. **The window's build travels with it:** hidden `_from` / `_copy` / `_fresh`; the POST builds the
   same draft again, so the documents a copy already references are not re-checked by the store
   (a photo the user may no longer pick is no new pick). A new window has no `data-window-entity` —
   it is no record yet — and keys every id on `new-<8 hex>`, fresh per render (two new windows never
   collide; the tab's region carries the key: `recipients?new=<key>&from=…`).
5. **Project code is unchanged:** `Newsletters::draft()` (and `findBySource()` reading what it made)
   still creates at once — a project's own button that prepares a newsletter for the operator wants
   it in the list. Only the screens follow «Weg 1». The former POSTs `create` / `copy` remain and
   write nothing: they answer by opening the unsaved window (a page loaded before the update).

## Addendum 2026-12-12 — an unsubscribe withdraws queued marketing mail; a manual retry re-checks (owner)

External review 08 (EXT-PUBLIC-01, `docs/03-development/external-review/findings/08-mail-newsletter-public-forms.md`):
decision 4 re-checks the suppression list only when the job RENDERS a recipient — a mail already
queued in the outbox, or waiting for an automatic retry, went out after the unsubscribe committed.
Owner decision 2026-12-12 (NEWSLETTER-UNSUB-CANCEL-001):

1. **Decision 4 extended — the unsubscribe withdraws.** After the commit of every writer of the
   suppression list — the unsubscribe link (`Unsubscriptions::unsubscribe()`), «Abmelden …» on the
   subscribers screen (`SubscriberList::unsubscribe()`) and «Adresse sperren»
   (`NewsletterSending::blockAddress()`) — the outbox sources of the address's `queued` recipient
   rows are looked up (`NewsletterRecipientRepository::queuedSourcesOf()`) and their waiting rows
   cancelled (`OutboxService::cancelWaiting()`); each recipient whose outbox row is cancelled settles
   `failed` with its own reason «Abgemeldet — nicht gesendet.» («Adresse gesperrt — nicht gesendet.»
   for the block) — never «Versand abgebrochen», so «Versand fortsetzen» does not take it up. One unit
   of work (`Unsubscribe\QueuedMails`). The unsubscribe withdraws only newsletters of kind `marketing`
   (`unsubscribed` keeps service mail, decision 13 / Q5); «Adresse sperren» withdraws every kind
   (`undeliverable` keeps every mail away — the same rule the render-time re-check applies). A mail the
   outbox job has already claimed (`sending`) cannot be called back; the job settles it as before.
2. **A manual retry re-checks.** The outbox's «Erneut senden» (`OutboxService::retry()`) of a failed
   mail whose source starts with `newsletter:` asks the suppression list (`Exclusions::suppressionReasons()`
   for the newsletter's kind, the address the mail was meant for) and refuses with «Nicht erneut
   gesendet: «…» steht auf der Sperrliste des Newsletters (…).». Module-agnostic (Rule 9): module-mailing
   exposes a veto registry `outboxRetryVetoes` (source prefix ⇒ `Outbox\RetryVeto`, MAILING-RETRY-VETO-001);
   newsletter registers `newsletter` ⇒ `Unsubscribe\SuppressionRetryVeto`. Mailing names no newsletter class.
3. **Not changed:** the outbox row carries no marketing flag of its own (the newsletter's kind is read
   through the source); the job's automatic retries of a waiting row are covered by point 1 (the row is
   `queued` until its next attempt, so the withdrawal cancels it).
