# mailing

2026-12-16

## entry

1. `packages/module-mailing/src/Outbox/OutboxService.php` — the ONE way into the outbox: `queue()` / `queueBatch()` (validate all, one transaction, one batch id, queue the job), `retry()`, `cancel()`, `counts()`
2. `packages/module-mailing/src/Jobs/MailOutboxJob.php` — the `mail-outbox` job: one slice = as many due mails as the sliding window has room for (at most `batchSize` sent in any `pauseSeconds`), then `again(…, notBefore: until the window frees / the next retry)` or `done`
3. `packages/module-mailing/src/Attachments/AttachmentProviders.php` — the attachment-provider registry (`mailAttachments`, type => class), resolved at send time

## file map

SOURCE=/packages/module-mailing/composer.json
SOURCE=/packages/module-mailing/README.md
SOURCE=/packages/module-mailing/src/App/Config/mailingConfig.inc.php
SOURCE=/packages/module-mailing/src/Entities/OutboxMail.php
SOURCE=/packages/module-mailing/src/Repositories/OutboxMailRepository.php
SOURCE=/packages/module-mailing/src/Repositories/OutboxSearch.php
SOURCE=/packages/module-mailing/src/Outbox/OutboxService.php
SOURCE=/packages/module-mailing/src/Outbox/OutboxDraft.php
SOURCE=/packages/module-mailing/src/Outbox/OutboxSender.php
SOURCE=/packages/module-mailing/src/Outbox/OutboxSettings.php
SOURCE=/packages/module-mailing/src/Outbox/InvalidOutboxMailException.php
SOURCE=/packages/module-mailing/src/Outbox/OutboxStateException.php
SOURCE=/packages/module-mailing/src/Outbox/RetryVeto.php
SOURCE=/packages/module-mailing/src/Outbox/RetryVetoes.php
SOURCE=/packages/module-mailing/src/Attachments/AttachmentProvider.php
SOURCE=/packages/module-mailing/src/Attachments/AttachmentProviders.php
SOURCE=/packages/module-mailing/src/Attachments/AttachmentReference.php
SOURCE=/packages/module-mailing/src/Jobs/MailOutboxJob.php
SOURCE=/packages/module-mailing/src/Dashboard/MailingDashboard.php
SOURCE=/packages/module-mailing/src/Ui/OutboxControllerTrait.php
SOURCE=/packages/module-mailing/src/Ui/OutboxListing.php
SOURCE=/packages/module-mailing/src/Ui/OutboxLayout.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/OutboxController/listAction.tpl.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/OutboxController/toolbar.tpl.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/OutboxController/actions.tpl.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/OutboxController/detail.tpl.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/OutboxController/list.help.tpl.php
SOURCE=/packages/module-mailing/res/view/templates/Backend/Guide/emailFlow.help.tpl.php
SOURCE=/packages/module-mailing/res/migrations/Version20261022170000.php
SOURCE=/packages/module-mailing/res/migrations/Version20261023100000.php
SOURCE=/packages/module-mailing/res/migrations/Version20261205100000.php
SOURCE=/packages/module-mailing/data/framework/routing/navigation.d/module-mailing.json
SOURCE=/packages/module-backend/src/Ui/Controllers/Service/OutboxController.php
SOURCE=/packages/module-backend/src/Ui/Config/Service/outboxControllerConfig.inc.php
SOURCE=/packages/kernel/shared/src/Mail/EmailService.php
SOURCE=/tests/module-mailing.php
SOURCE=/tests/support/TestPng.php
SOURCE=/docs/02-decisions/adr-053-mail-outbox-and-attachment-providers.md

## mental model

The outbox is the shared base for every mail that goes out in numbers (step 2 of the mail plan, owner 2026-10-22; ~500 mails a customer sends once a week): a caller hands `OutboxService` drafts, the service validates and stores them as rows of `mail_outbox` and queues the job; the `mail-outbox` job sends them in throttled batches through the kernel `Mailer` — 10, a minute's pause, the next 10, as the old system did. Nothing is sent in a request. The backend screen Service › Postausgang shows what waits, what went out and what failed, and lets the operator retry or cancel. The decisions are ADR-053.

- **One row per recipient, written once** (`OutboxMail`). The content never changes after queueing; only the delivery columns move (`state`, `attempts`, `last_error`, `sent_at`, `next_attempt_at`).
- **States:** `queued` → `sending` → `sent`; after an error back to `queued` with `next_attempt_at` (backoff), `failed` after `maxAttempts`; `cancelled` by the operator. View «Wartend» = queued + sending; a cancelled mail shows only under «Alle». Every attempt counts (`attempts + 1` on sent, retry and failed); with the defaults a mail is tried at once, after 5 and after another 15 minutes, then `failed`. A mail `Message` refuses (an invalid address) fails at once («Nicht versendbar: …»).
- **Operator corrections:** «Erneut senden» (only `failed`) → `queued`, due now, `attempts` back to 0 — a full new round; the last error stays visible until the next attempt replaces it; the job is queued if no entry is open. «Abbrechen» (only `queued`, also one waiting for its retry) → `cancelled`, never sent; a mail the job has already claimed (`sending`) cannot be called back. A `cancelled` or `sent` mail cannot be re-sent from the screen. Before «Erneut senden» the module that queued the mail may refuse it: the registry `outboxRetryVetoes` (source prefix ⇒ class implementing `RetryVeto`, declared in a module's own config, a project's in `outboxRetryVetoesConfig.inc.php`; `RetryVetoes::fromModules()`) is asked with the mail's source prefix (before the first `:`); a refusal is an `OutboxStateException` with the veto's text (MAILING-RETRY-VETO-001). Mailing itself declares none and names no module.
- **Templates are rendered at QUEUE time** (`EmailService::renderBody()`, body template inside `emails/layout`, override-first) — the row holds what goes out; `template` keeps `Namespace:path` for traceability. A finished HTML (`OutboxDraft::html()`) is stored as given; a text-only draft stores no HTML. An empty `text_body` is derived with `HtmlToText` at SEND time.
- **The sending ACCOUNT is never in a draft** — the `Mailer` fills the From address from `config/client/mail.inc.php` (a file on the server — no screen edits it; Service › E-Mail holds recipients and texts only), as for the form mails. Reply-To is per mail (validated).
- **The person signs** (owner 2026-10-23): a mail a staff member triggers carries his SENDER IDENTITY — `OutboxDraft::withSender(SenderIdentity, userId)` (mail.md «sender identities»). The row keeps a SNAPSHOT: `sender_user_id` (the backend user, no foreign key — users are file records), `sender_name`, `sender_email`. At send time `OutboxSender` sets the From display name to `sender_name` (address still the account's) and Reply-To to «sender_name <sender_email>». `queueBatch()` checks the identity with `SenderIdentity::problems()` and refuses a draft that has an identity AND its own Reply-To. A row without identity (`''`) sends as before.
- **Attachments are references** `type:id` (`invoice-pdf:123`), resolved at send time by the provider a module registered for the type. The outbox knows no document module. Registered today (2026-11-13): debtor `invoice-pdf:<id>@<revision>` and `dunning-pdf:<notice id>`, order `order-pdf:<order id>@<kind>` (quote, order confirmation, delivery note — one provider for the three PDFs).
- **Inline images too are resolved at SEND time, not stored** (owner 2026-10-23, the e-mail logo): the queued HTML keeps the template's empty slot `data-z77-inline="logo"`; the kernel `Mailer::send()` fills it (`InlineImages`, mail.md «inline images») when `OutboxSender` hands the message over — so a logo changed after queueing is the one that goes out, a missing file sends the mail without it, and the row holds no path. The outbox itself names no image source (module-mandator registers `logo`). The window's HTML preview shows the slot empty (a `cid:` cannot load there).
- **`source`** (opaque, `invoice:123`, `newsletter:5`) and **`batch_id`** (one `queueBatch()` = one batch, 32 hex) group the rows for the screen and for steps 3 / 4.
- **What went out for a source** (`OutboxMailRepository::deliveriesOf(list<source>)`, step 3, 2026-10-22): plain rows (`to`, `state`, `created_at`, `sent_at`, `batch_id`, `created_by`, since 2026-10-23 `sender` / `sender_email`, since 2026-10-24 `attachments` — the references the mail was queued with, so a document module tells WHICH version went out: debtor's `invoice-pdf:<id>@<revision>`, ADR-054 decision 21) per source, one indexed query — how a document module shows «per E-Mail an … gesendet am …» without knowing the entity. Read-only; the state changes stay the transitions'.
- **State changes are conditional UPDATEs** (`OutboxMailRepository`): the row's state is the lock; a cancel and the job's claim cannot both win. Read a row again with `fresh()` after a transition.
- **The job is queued on write, not scheduled.** `OutboxService::ensureJobQueued()` after every write that adds work; no `defaultSchedule` (an idle schedule would print on every pass — cron mails output).
- **The throttle is a sliding window over what was SENT** (MAILING-THROTTLE-001, owner 2026-12-05 «gleitendes Fenster»): at most `batchSize` mails in ANY `pauseSeconds` — whoever queues, however often, however many job entries. A slice counts the mails `sent` within the last `pauseSeconds` (`OutboxMailRepository::sentSince()`, index `idx_mail_outbox_state_sent`) and sends at most the rest; a full window → `again(notBefore: until a place frees)`, never `done` while mails wait. A lone mail with room goes out at once; `pauseSeconds` 0 = no window (`batchSize` per pass). `sent_at` holds whole seconds and rounds up: a place frees at `sent_at` + `pauseSeconds` + 1.
- **Settings in ONE place:** module config `outbox` → `batchSize` 10, `pauseSeconds` 60, `maxAttempts` 3, `retryMinutes` [5, 15, 60]; a project's deviation in `override/z77/module/mailing/src/App/Config/outboxConfig.inc.php` (`OutboxSettings::fromModules()`, merged key by key, clamped).

## flow

```text
caller (step 3: a document send action; step 4: the newsletter)
  → OutboxDraft::html|template|text(to, subject, …)->withAttachments([...])->withSource('invoice:42')
  → OutboxService::queueBatch(drafts, actor)
       problems() per draft (Message rules, attachments: providers->refusal())  → InvalidOutboxMailException, nothing written
       render templates (EmailService::renderBody)
       transaction: persist rows (state queued, next_attempt_at = now, one batch_id)
       ensureJobQueued(actor) → JobQueue::enqueue('mail-outbox') unless an entry is open

cron → vendor/bin/z77-run → JobRunner → MailOutboxJob::run(context)   [job lock held]
  failInterrupted()            rows still 'sending' → failed («Versand unterbrochen …»)
  mailer not configured        → again(notBefore: 900), rows untouched
  room = batchSize − sentSince(now − pauseSeconds)      [the sliding window; pauseSeconds 0 → batchSize]
  room ≤ 0 → nothing sent
  dueIds(now, room) → per id, while hasTimeLeft():
       claim (queued → sending, conditional) → Message (to, from-name + reply-to of the identity | reply-to, subject, text|derived, html)
       → attachments: AttachmentProviders::resolve(type:id) → Mailer::send (From from config)
       → markSent | markRetry(next = now + retryMinutes[n]) | markFailed (maxAttempts, or never sendable)
  waiting = 0   → done
  else          → again(totals, notBefore: the longest of
                     window full → until a place frees (sent_at + pauseSeconds + 1, ≥ 1 s), room → 0
                     no mail due → until the next retry (≤ 300 s)
                     a «try later» in this slice → pauseSeconds)
```

## attachment-provider contract

```php
// module-debtor: debtorConfig.inc.php (step 3)
'mailAttachments' => ['invoice-pdf' => InvoicePdfAttachment::class],

final class InvoicePdfAttachment implements \Z77\Module\Mailing\Attachments\AttachmentProvider
{
    public function accepts(string $id): bool { /* queue time: does invoice $id exist? */ }
    public function resolve(string $id): \Z77\Shared\Mail\Attachment { /* send time: render the PDF */ }
}
```

| Rule | Detail |
|---|---|
| Registration | config key `mailAttachments` (type => class) or extension file `App/Config/mailAttachmentsConfig.inc.php`; type lower-case kebab; no-arg constructor; a type by two classes is refused |
| Queue time | `accepts($id)` false → the draft is refused («Anhang … nicht gefunden»), nothing written |
| Send time | `resolve($id)` returns the kernel `Attachment` (filename sanitised there); a throw = a retry of that mail with the message as `last_error` |

## screen — Service › Postausgang

| Piece | Detail |
|---|---|
| Route | `/backend/service/outbox/list` — host `module-backend` `Service/OutboxController` (`use OutboxControllerTrait`), layout `Service/outboxControllerConfig.inc.php` → `OutboxLayout::config()`; role ADMIN (module default, no deviation) |
| List | standard list `OutboxListing` (state icon → window · ⋮ · Erstellt · Empfänger · Betreff · Quelle · Status · Versuche · Fehler), tabs Wartend · Gesendet · Fehlgeschlagen · Alle (extra `view`), 50 per page, fetch region `outbox-find-list`; action cell empty. «Status» = the state badge, a sent mail with its time («gesendet 23.10. 08:05»); the queue time is «Erstellt», a failure's reason «Fehler». Nothing waiting: the empty list links to the sent mails (owner 2026-12-16 — a mail just sent is there). **«Spalten»** (table rule 7, list-columns-bauplan C4, 2026-12-09) at the header's left: «Empfänger» and «Betreff» fixed; Erstellt · Quelle · Status (`status`) · Versuche (`attempts`) · Fehler (`error`) choosable — one choice for every tab; the list action renders with `ColumnChoice::apply(OutboxListing::definition())` (no single-row render — retry / cancel reload the region) |
| One send run (owner 2026-10-23) | `?batch=<32 hex>` — the PATTERN extra `batch` (listing.md, `OutboxSearch::BATCH_PATTERN`, `m.batch_id = ?` on `idx_mail_outbox_batch`): exactly the mails of one `queueBatch()`. A send action links it as «Postausgang ansehen» through `OutboxListing::batchUrl($batch)` (`view=all`); the list shows the chip «Versand #<first 8 hex>» beside the title, its × a plain page link without the batch; the tabs keep the batch. A value off the pattern narrows nothing. The mount URL lives once: `OutboxListing::MOUNT` (the trait's `outboxBase()` default) |
| Pace text | `OutboxSettings::rateText()` — «10 pro Minute» (`batchSize` per `pauseSeconds`; «20 alle 5 Minuten», «5 alle 30 Sekunden», «50 je Durchgang»): what a send action says after queueing, read from the ONE setting; exact since the sliding window (2026-12-05) |
| Bands (in the region) | sending not configured · job not queued → green «Versand starten» (`start`, POST) · cron heartbeat older than 15 min |
| ⋮ menu | `actions?id=` → `.be-menu`: «Anzeigen» (window), «Erneut senden» (failed, POST `retry`), «Abbrechen» (queued, POST `cancel`); a mail being sent, sent or cancelled offers «Anzeigen» only; answers: flash («Erneut eingereiht: …», «Abgebrochen: …») + `refresh-region`; a state changed meanwhile → an error naming why |
| Window | `detail?id=` — read-only; headers as text («An», «Antwort an» = the identity when one signs; «Absender» = its name with the account's address; «Ausgelöst von» = `created_by` als «Name <email>» (Benutzer-Id n), 2026-10-23; «Betreff», «Sprache», «Quelle», «Vorlage», «Sendung» = the batch id, «Erstellt», «Versuche», «Nächster Versuch», «Gesendet»), attachments as references, the text half escaped in `<pre>`, the HTML half in `<iframe sandbox="" srcdoc>` |
| Navigation | seed `module-mailing.json`: key `outbox` «Postausgang» under `service`, sort 6 |
| Help | `Backend/OutboxController/list.help` (ADR-048, HELP-003: `toolbar: true`, page load only, not on a region fetch); the cross-screen guide «E-Mails: Absender, Beleg-Mails, Postausgang» is `Backend/Guide/emailFlow.help` (not attached, indexed by the KI-Assistent, ADR-055) |
| Dashboard | `MailingDashboard`: «E-Mails fehlgeschlagen» (urgent, `?view=failed`), «E-Mails warten seit über einer Stunde» (todo) |

## developer test path

`config/client/mail.inc.php` with `'transport' => 'file'` (mail.md): the job writes every mail as `.eml` into `data/framework/mail/outbox/` (or the configured `outbox`) instead of delivering it. Queue mails, run `php vendor/bin/z77-run` (repeat after a minute for the next batch, or `--enqueue=mail-outbox` when the screen says the job is not queued), open the `.eml` files. `tests/module-mailing.php` section L runs exactly this path.

## rules

- When code needs to send mail in numbers or later (documents, newsletter, notifications to many) → MUST queue drafts through `OutboxService::queue()` / `queueBatch()`; MUST NOT loop over `Mailer::send()` / `EmailService::send()` in a request.
- When building a draft → MUST leave the sending account out (it is the mail config's identity); a mail a person triggers MUST carry his identity via `withSender()` (resolved through `SenderIdentities`, mail.md) instead of a Reply-To; and pass user/data text through the template context or as escaped HTML; MUST NOT put CR/LF into subject or names (refused) or hand-assemble MIME.
- When a module needs files in outbox mails → MUST implement `AttachmentProvider` and register it under `mailAttachments` in its own config (a project: `mailAttachmentsConfig.inc.php`); MUST NOT store attachment bytes or paths in `mail_outbox`, and module-mailing MUST NOT import a document module.
- When changing a row's delivery state → MUST go through a conditional transition of `OutboxMailRepository` (`claim`, `markSent`, `markRetry`, `markFailed`, `cancel`, `requeue`, `failInterrupted`); MUST NOT persist a state change on a loaded entity (a racing writer would be overwritten). A new transition MUST call `refuseWhenRollbackOnly()` before its statement and `markTransactionRollbackOnly()` in its catch (MAILING-TX-001; `tests/module-mailing.php` P7 counts the guards).
- When the throttle must change → MUST set it in ONE place: module config `outbox`, a project's deviation in `outboxConfig.inc.php`; MUST NOT add a second key elsewhere or `sleep()` in the job.
- When the job decides how many mails a slice may send → MUST ask the sliding window (`sentSince()` over the last `pauseSeconds`, state `sent`) and send at most `batchSize` minus that; MUST NOT pace by the job entry (`notBefore` alone, a counter in the cursor) and MUST NOT return `done` while mails wait — a fresh entry from `ensureJobQueued()` carries no pause (MAILING-THROTTLE-001).
- When showing a stored mail in the backend → MUST render its HTML only inside `<iframe sandbox="" srcdoc>` (escaped) and everything else as escaped text; MUST NOT insert mail HTML into the page or add an `allow-*` token to the sandbox.
- When a mail is found `sending` at the start of a slice → MUST treat it as interrupted (`failed`, operator decides); MUST NOT re-send it automatically (it may have gone out).
- When a module must forbid a manual retry of its own mails (the address suppressed meanwhile) → MUST implement `RetryVeto` and declare it under `outboxRetryVetoes` (its source prefix) in its own config; MUST NOT teach `OutboxService` a module's rule or name a module in module-mailing (MAILING-RETRY-VETO-001).

## known issues

- **MAILING-FETCHPOST-001** — fixed 2026-12-17: «Erneut senden» and «Abbrechen» in the ⋮ of the Postausgang got the id 0. They are `data-fetch-post` forms, core.js sends their fields as a JSON body, `OutboxControllerTrait::outboxPostedId()` read `getPostParameters()`; it now reads `getJsonBody()`. Same fault as NEWSLETTER-FETCHPOST-001 ([`newsletter.md`](newsletter.md)). Found in the code, not seen in a browser; the corrected harness is red on the old code (I16, I18). Don't hand such fields in as POST in a test double: it now hands them in as JSON.

- **MAILING-RETRY-VETO-001** — built 2026-12-12 (owner decision, external review 08 EXT-PUBLIC-01, [`findings/08`](../03-development/external-review/findings/08-mail-newsletter-public-forms.md); ADR-062 addendum 2026-12-12 point 3). Don't assume «Erneut senden» re-checks anything: it re-queued a failed mail as it was — a newsletter mail to an address unsubscribed after the failure went out. Now `OutboxService::retry()` reads the row and, for a `failed` one, asks `RetryVetoes::refusal()`; a refusal throws `OutboxStateException` (the screen shows it as the error). The registry validates its declarations (prefix `[a-z][a-z0-9-]*`, an existing class implementing `RetryVeto`, a prefix declared twice refused). Newsletter declares `newsletter` ⇒ `SuppressionRetryVeto`. Don't assume the automatic retry after a temporary error asks the veto — it does not (the newsletter withdraws such rows at the unsubscribe, NEWSLETTER-UNSUB-CANCEL-001). Verified: `tests/module-mailing.php` section U (not run).
- **MAILING-CRON-OUT-001** — resolved 2026-11-15 (the runner's silent pass, `jobs-and-cron.md`), entry corrected 2026-12-04: a healthy `bin/z77-run` pass prints NOTHING, also while the outbox works; only a failed job, a schedule problem or a boot failure prints, on STDERR. A cron that mails its output mails only on trouble.
- **MAILING-THROTTLE-001** — fixed 2026-12-05 (F-14, reported by a client project): don't assume `notBefore` alone paces the outbox — before the fix the pause held only while mails kept waiting. A slice that emptied the outbox returned `done`; mails queued afterwards got a FRESH entry from `ensureJobQueued()` without `notBefore`, run at the next runner pass. A caller queueing in portions (the newsletter's chunk pacing keeps at most `batchSize` waiting and refills every minute) thus got one batch per MINUTE: measured `batchSize` 20 / `pauseSeconds` 180 → 20 at 14:04:08, the next 20 at 14:05:23, ≈ 1200/h instead of 400/h (their hoster caps the account at 500/h); document mails queued right after the outbox emptied too. Fix (owner «gleitendes Fenster»): the job counts the mails SENT within the last `pauseSeconds` (`sentSince()`, index `idx_mail_outbox_state_sent`, migration `Version20261205100000`) and sends at most `batchSize` minus that; a full window → `again(notBefore: until a place frees)`, also on a fresh entry (nothing sent, no failure, no output). `sent_at` follows the job's clock (`OutboxSender`'s optional clock seam). Verified: `tests/module-mailing.php` T1–T11, E1/E5/E7/E8 adjusted (notBefore = `pauseSeconds` + 1, the stored second rounds up; a slice out of time with room in the window → 0).
- **MAILING-NAME-001**: don't assume the recipient name reaches the header — the kernel `Message` takes bare addresses (`To: anna@…`); `recipient_name` is shown on the screen and kept for the newsletter.
- **MAILING-WAIT-001**: don't assume a mail queued while only retries wait goes out within a minute — the job then waits up to `MailOutboxJob::MAX_IDLE_WAIT` (300 s) between slices.
- **MAILING-PREVIEW-001**: don't assume the HTML preview loads nothing remote — the sandbox blocks scripts, forms and navigation, not images; a mail with a remote image fetches it when the window opens (`referrerpolicy="no-referrer"` keeps the backend URL out). Our own templates carry none.
- **MAILING-CLASSIFY-001** — resolved 2026-12-04 (ADR-062 decision 12): `SmtpTransport` throws `SmtpReplyException` (reply code + stage); only a 5xx to `RCPT TO` or to the end of `DATA` (this recipient / this message refused) marks the row `failed` at once («Vom Mailserver dauerhaft abgelehnt: …»). A 5xx at greeting, EHLO, STARTTLS, AUTH, MAIL FROM or the `DATA` command is the account's problem and keeps the retries. Harness `module-mailing` S.
- **MAILING-TX-001** (2026-11-20, fixed the same day): don't assume a transition runs after a swallowed failure inside a unit of work — once the unit of work is marked rollback-only (a failed `flush()`, a nested `run()` that threw, a failed transition, the exception caught), every transition of `OutboxMailRepository` (`claim`, `markSent`, `markRetry`, `markFailed`, `cancel`, `requeue`, `failInterrupted`) refuses with a `LogicException` naming DOCTRINE-TX-008 before any statement; nothing is written and the outer `run()` still rolls back. Why: on MariaDB 11.4 the statement after a swallowed deadlock runs in autocommit and would be committed outside the unit of work — e.g. debtor's replacement / deletion (`InvoiceMails::cancelWaiting()`, ADR-054 decision 21) rolling back while its predecessor's mail stays `cancelled` (persistence-doctrine.md DOCTRINE-TX-008). Outside a unit of work — the job, the screen's «Abbrechen» / «Erneut senden» — nothing changes. `cancelWaiting()` catching `OutboxStateException` is not affected: a transition that changed no row marks nothing. Verified: `tests/module-mailing.php` P1–P7.
- **MAILING-BAND-001** (2026-11-14): don't assume the band «E-Mail-Versand ist nicht eingerichtet» catches every reason mails cannot go — it asks `Mailer::isConfigured()` (file present, `enabled`), not an empty `fromAddress` (see pending). The account lives in `config/client/mail.inc.php` only — no screen edits it; the band, the Beleg-Mail editor and the help say so since 2026-11-14 (they used to point at «Service › E-Mail»).

## pending

- **Owner's look owed — MAILING-FETCHPOST-001 (2026-12-17):** harness green (module-mailing 162/0). Look in the Postausgang: «Erneut senden» in the ⋮ of a failed mail; «Abbrechen» in the ⋮ of a waiting mail.
- **Owner's look owed — `module-mailing` I22–I24 ran green 2026-12-09 (157/0)** (list-columns C4, 2026-12-09): the column chooser on the Postausgang — the ids, a hidden set (head and rows in the same six cells, the hidden «Quelle» search ends, the tab stays), the default render, the trait's `apply()` line, the help. The section's `$render` now registers a `CsrfService` double (the chooser's token). Owner's look: Service › Postausgang — «Spalten» left of «Zurücksetzen», hide «Quelle» and «Versuche», «Übernehmen», switch tabs: the choice holds in every tab.
- **MAILING-RETENTION-001** (reported by a client project 2026-12-05, owner decision open), privacy review — `mail_outbox` keeps every sent mail (recipient, body) forever; no retention job. Same for `logs/php-error.log` (kernel). Wanted: a cleanup job per table / log with a retention in config (deletes → no `defaultSchedule`, jobs.md rule).
- **Owner's look — e-mail logo and paragraphs** (committed `2b09a5d`): upload the logo in the window «Firmenlogo» (since 2026-11-20 no «Logo (E-Mail)» path field), send a document mail, `php vendor/bin/z77-run`, then the received mail in Outlook / Gmail: logo at the top (inline, not an attachment), the PDF attached, the text alternative with blank lines between paragraphs. Needs mandator `Version20261023120000`, still missing on `z77ch_initial` (mandator.md).
- **Owner's look — sender identity** (committed `c5ac58b`): System › Benutzer › «Absender für E-Mails» (add, ×, a bad address, save, reopen); «Senden als» on the result list (select with two identities, read-only with one, a user without identity sees no button); the `.eml` headers `From` / `Reply-To` and the greeting; Service › Postausgang › the window «Ausgelöst von», «Antwort an».
- **Owner's look — Postausgang screen**: tabs, bands, the ⋮ items by state, the window with the sandboxed preview, «Versand starten». (The run filter from the result list and «Alle per E-Mail senden …» were confirmed by the owner 2026-11-12.)
- **Owner's look — Faktura-Journal step 8** (committed `ca1d86e`): a replaced / deleted invoice cancels its `queued` mails; the successor goes out as `invoice-replacement` (Service › E-Mail › Beleg-Mails lists it).
- **Owner to confirm** (raised 2026-10-22): (1) the default subject «Rechnung {nummer} — {absender}» instead of «Rechnung {nummer}» (KAM_NUMSUBJECT, mail.md); (2) the booking print lands on the result list, the combined PDF is «Alle als ein PDF» there; (3) the confirm page's eye icon per order = `invoice-preview`.
- **Owner decision — empty `fromAddress`** (proposal, not built): today every outbox mail then fails with «Message has no From address.» and is retried until `maxAttempts`. Options: the confirm pages / the Postausgang band warn; the job pauses like an unconfigured mailer instead of burning attempts.
- **Owner's look — documents by e-mail beyond invoice / credit note** (built `abb8997`, 2026-11-13: the order's «Senden ▾» — offer, order confirmation, delivery note —, the dunning notice's ⋮ «Per E-Mail senden …»; the shared core `Mail\DocumentMailer` in module-debtor): order.md and debtor.md `## pending`. «Alle per E-Mail» for a dunning RUN is a board proposal (debtor.md).
- **Step 4 — newsletter** — built: module-newsletter ([ADR-062](../02-decisions/adr-062-newsletter-module.md), stages 0–5 2026-12-04..05, the Art per newsletter 2026-12-06, the marketing record as the gate 2026-12-17, [ADR-063](../02-decisions/adr-063-marketing-record.md)); the area's state, rules and pendenzen are in [`newsletter.md`](newsletter.md). The outbox side (stage 0, 2026-12-04): `OutboxDraft::withListUnsubscribe()` (column `list_unsubscribe`, https on the canonical host, `Message::listUnsubscribe()` writes `List-Unsubscribe` + `List-Unsubscribe-Post`), `OutboxService::cancelWaiting(list<string> $sources)`, `OutboxDraft::withRedirect()` + column `intended_recipient` (mail.md «mail redirect»), migrations `Version20261204100000` / `Version20261204110000`. Still open here: `deliveriesOf()` reports `to` = the test inbox for a redirected row, without `intended_recipient`.

## see also

- [`newsletter.md`](newsletter.md) — step 4, the biggest outbox caller: one source per recipient (`newsletter:<id>/<recipientId>`, a re-send `/<n>`), chunk pacing below `batchSize`, `withListUnsubscribe()`, `cancelWaiting()` on abort / close, `deliveriesOf()` to settle its rows
- [`mail.md`](mail.md) — the kernel mail stack the job sends through (`Message`, `Mailer`, the sender from `config/client/mail.inc.php`, `FileTransport` for development, `EmailService::renderBody()`)
- [`order.md`](order.md) — the order's documents by e-mail: provider `order-pdf`, «Senden ▾», sources `quote:<id>` / `order-confirmation:<id>` / `delivery-note:<id>`
- [`debtor.md`](debtor.md) — step 3: the provider `invoice-pdf`, the shared core `Mail\DocumentMailer` every document mail goes through (2026-11-13), the dunning notice (`dunning-pdf`, source `dunning:<id>`), the booking print's result list with «Alle per E-Mail senden …» (one batch per click, source `invoice:<id>`), the history read through `deliveriesOf()`
- [`jobs.md`](jobs.md) — the runner, `JobResult::again(cursor, notBefore)`, the job lock and the heartbeat the screen reads
- [`persistence-doctrine.md`](persistence-doctrine.md) — `doctrineEntities`, module migrations, the registry-by-config-key pattern `mailAttachments` follows
- [`backend.md`](backend.md) — the Service group and the dashboard registry (ADR-052) `MailingDashboard` contributes to
- [`listing.md`](listing.md) — the standard list `OutboxListing` is built on
- [`fetch.md`](fetch.md) — the row ⋮ context menu (MENU-001), windows, `refresh-region`
