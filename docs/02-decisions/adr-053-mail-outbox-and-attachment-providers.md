# ADR-053 — Mail outbox: queued mails, one throttled job, attachments by reference

**Status:** `[APPROVED]` — owner decisions 2026-10-22 (mail plan step 2); built the same day,
the owner's live look is open (`docs/topics/mailing.md` pending)
**Date:** 2026-10-22
**Builds on:** [ADR-031](adr-031-job-queue-and-cron-runner.md) (job queue and runner),
[ADR-039](adr-039-doctrine-driver-behind-unified-entity-manager.md) (Doctrine, module migrations,
registries by config key), [ADR-052](adr-052-backend-dashboard-registry.md) (dashboard registry),
the fragment mount («ADR-018 pattern» in the host controllers: logic and templates in the module, a thin host controller in module-backend)

---

## Context

Customers send about 500 e-mails, at most once a week. The old system sent them in batches —
10 mails, one minute's wait, the next 10 — and that worked with the providers (owner
2026-10-22: «Wir brauchen einen Job, der den E-Mail-Versand überwacht»). Two later steps need the
same base: (3) documents (offer, order confirmation, delivery note, invoice) by e-mail in batches
to the billing address, (4) a newsletter to selected contacts with an unsubscribe link.

The kernel mail stack sends ONE mail synchronously (`Mailer::send()`, `EmailService::send()`); its
known issues said «a bulk/queue sender is out of scope». 500 synchronous sends in a request time
out, hammer the SMTP server and leave no record of what went out or failed.

## Decision

1. **A module of its own, `z77/module-mailing`** (`Z77\Module\Mailing`, key `mailing`): Doctrine
   entity `OutboxMail` (table `mail_outbox`, migration `Version20261022170000`), the write side
   `OutboxService`, the job `mail-outbox`, the screen Service › Postausgang (fragment, host in
   module-backend), a dashboard contributor. Headless: no routes, no view area.
2. **One row per recipient, written once.** `OutboxService::queueBatch()` validates every draft
   first (the kernel `Message` rules through a throwaway `Message`), then writes all rows in ONE
   transaction under one `batch_id`; nothing of a refused batch is written. A body template is
   RENDERED AT QUEUE TIME (`EmailService::renderBody()`, new public method), so the row holds
   exactly what goes out and what the screen shows; `template` keeps the reference. The service
   never sends.
3. **The sender is the installation's identity** (`config/client/mail.inc.php`, filled in by the
   `Mailer`), as for the form mails. A draft has no From.
4. **One job, throttled by `JobResult::again()`.** `mail-outbox` sends up to `batchSize` due mails
   per slice and returns `again(cursor, notBefore: pauseSeconds)` while mails wait, `done` when the
   outbox is empty; it never sleeps. Per mail: success → `sent`; a row `Message` refuses →
   `failed` at once; any other error (transport, an attachment provider) → `queued` with
   `next_attempt_at` from `retryMinutes`, `failed` after `maxAttempts`. A row still `sending` at
   the start of a slice (the job lock is held, so its process died) becomes `failed` with a
   question — a second unasked delivery is worse than asking the operator.
5. **No schedule; the job is queued when there is work.** `OutboxService` enqueues the job after
   every write that adds work (unless an entry is open); the screen offers «Versand starten» when
   mails wait without one. An idle schedule would print on every pass, and cron mails output.
6. **State transitions are conditional UPDATEs.** `… SET state = ? WHERE id = ? AND state = ?`
   in `OutboxMailRepository`, the answer = «one row changed». The row's state is the lock: the
   job's claim (`queued → sending`) and the operator's cancel cannot both win. No version column
   (the content never changes).
7. **Attachments by reference, resolved at send time.** A row stores `type:id` references
   (`invoice-pdf:123`). A module registers an `AttachmentProvider` per type under its config key
   `mailAttachments` (type => class), or a project through the extension file
   `App/Config/mailAttachmentsConfig.inc.php` — the registry pattern of `dashboard` /
   `openWorkChecks`. `accepts(id)` is asked at queue time, `resolve(id): Attachment` at send time;
   a throw there is a retry. A type declared by two classes is refused. (Addendum 2026-12-12: a
   live-rendered document carries the version of its source in the reference and refuses at send
   time when the source changed — see the addendum at the end.)
8. **Settings at ONE place:** module config `outbox` (`batchSize` 10, `pauseSeconds` 60,
   `maxAttempts` 3, `retryMinutes` [5, 15, 60]); a project records only its deviation in
   `override/z77/module/mailing/src/App/Config/outboxConfig.inc.php`, merged key by key.
9. **The screen never renders a mail's markup into the backend page.** Subject, addresses and
   errors are escaped text; the text half is escaped `<pre>`; the HTML half is an
   `<iframe sandbox="" srcdoc="…">` (escaped attribute, empty sandbox: opaque origin, no script,
   no form, no navigation of the backend; `referrerpolicy="no-referrer"`).

## Reasoning

- The job runner already owns locking, time budget, retries of a crashed slice and the
  heartbeat; `again(notBefore)` is exactly the old «10, wait a minute» without a sleep that would
  hold the lock and burn the pass (jobs.md rule).
- Rendering at queue time makes the outbox a record: what the screen shows is what was sent,
  even when a template changes later. A newsletter of 500 rows × a few KB is no storage concern.
- References instead of stored PDFs keep the outbox small and module-agnostic (Rule 9): the
  outbox never imports debtor or order, and the document is produced as it is at sending.
- Conditional UPDATEs are the smallest correct guard for a two-writer race (job vs. operator)
  on a status column; a lock table or optimistic versions would protect content that never
  changes.
- `srcdoc` + an empty `sandbox` shows the mail as the recipient sees it without letting its
  markup into the backend DOM (Rule 7); escaped-text-only would hide what the mail looks like.

## Consequences

- Step 3 (document mails) = a provider per document type in the document module + a send action
  that builds drafts (`withAttachments(['invoice-pdf:42'])`, `withSource('invoice:42')`) and calls
  `queueBatch()`. Step 4 (newsletter) = drafts per contact with `withSource('newsletter:<id>')`;
  the unsubscribe link is the newsletter's job (its template), not the outbox's.
- While the outbox sends, every runner pass executes a slice and prints a line (runner
  behaviour); a project whose cron mails its output sees one mail per pass — discard stdout in
  the cron line if that is unwanted (mailing.md known issues).
- An installation without the module keeps the synchronous kernel paths unchanged.
- Existing projects: add the PSR-4 entry, `composer update` (module + navigation entry),
  `php vendor/bin/z77-db migrate`.

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Send synchronously in the request, in a loop | Times out at a few hundred mails, no record, no retry |
| `sleep(60)` between batches inside one job run | Holds the job lock and burns the runner's pass; jobs.md forbids it |
| A `defaultSchedule` (`every:1m`) instead of queueing on write | Prints on every pass (cron mail per minute) and runs a slice even when nothing waits |
| Store the attachment bytes in the row | 500 × a PDF in the database; the document as of queueing, not of sending; couples the outbox to every document module |
| Render the template at send time | The screen could not show what went out; the context (objects) is not serialisable |
| Optimistic `version` column for the state | Protects content that never changes; a conditional UPDATE says the same in one statement |
| Show the HTML half by inserting it into the page | Injects foreign markup and styles into the backend (Rule 7) |

## Addendum 2026-10-22 — step 3: booked documents by e-mail (owner)

Owner, 2026-10-22: after the booking print show a LIST of the documents just booked — each PDF,
«Alle als ZIP», «Alle per E-Mail senden»; subject and text fixed in the e-mail service as their own
mail kind, the sender the configured account. Built the same day on this ADR without changing it:

1. **The first provider:** `invoice-pdf` = `Z77\Module\Debtor\Mail\InvoicePdfAttachment`, declared
   in `debtorConfig` → `mailAttachments`. `accepts()` a FINAL document only; `resolve()` renders the
   PDF from the snapshot at send time (decision 7 as written). module-debtor only SUGGESTS
   module-mailing; the provider class is loaded by the outbox's registry alone.
2. **One batch per send action, one row per document with an address:** «Alle per E-Mail senden»
   of the booking print's result list calls `queueBatch()` once (decision 2), source
   `invoice:<id>`; a document without an e-mail on its snapshot is skipped before the batch, never
   a failed row.
3. **Subject and text are not the caller's:** a module declares its DOCUMENT MAIL KINDS under
   `documentMails` (kernel `DocumentMailKinds`, the registry pattern of decision 7); the operator
   edits them under Service › E-Mail › «Beleg-Mails» (`EmailDocumentSetting`, the form mails'
   two-layer model); `EmailService::documentMail()` is the one resolution (record if active, else
   the declaration; the document's language, else German). The body is rendered at queue time
   (decision 2) through `emails/documentMail`. Reply-To = the mandator's e-mail when saved — the
   sender stays the installation's (decision 3).
4. **«What went out» is read from `source`:** `OutboxMailRepository::deliveriesOf()` answers plain
   rows per source; the document stores nothing about its mails (the outbox is the record).

Rejected: a «sent» column on `invoice` (a second record of what the outbox already holds, and a
write into an immutable document); the mail texts in `emailConfig` (a project override replaces
that file whole — the kinds would vanish; the module that owns the document owns its text,
Rule 9); one draft per batch with all PDFs attached (one customer, one mail, one document).

## Addendum 2026-10-23 — the sender identity of a staff member (owner)

Owner, 2026-10-23: a mail is triggered by a staff member, a backend user — he must be able to send
in his own name. Decision 3 («the sender is the installation's identity») stays for the ADDRESS;
the person is added beside it:

1. **The account sends, the person signs.** Envelope sender and the From ADDRESS remain
   `config/client/mail.inc.php` `fromAddress` (SPF / DKIM / DMARC). The From DISPLAY NAME is the
   chosen identity's name, Reply-To is «name <email>» of the identity. The identity's address
   never becomes the From address (DMARC alignment).
2. **The identities belong to the user** (`BackendUser::$senderIdentities`, 0..n, the first the
   default) and are resolved in ONE kernel place, `Z77\Shared\Mail\SenderIdentities` (Rule 9 — the
   later offer / order confirmation / newsletter actions reuse it). A send page offers them («Senden
   als»), the POST carries the index, the server re-checks it against the current user (Rule 7). No
   identity — no sending.
3. **The outbox row changes shape** (expand only, `Version20261023100000`): `sender_user_id` INT
   NULL, `sender_name` VARCHAR(190), `sender_email` VARCHAR(254) (both NOT NULL DEFAULT '') — a
   snapshot of who triggered the mail and in which name, read by the job at send time and shown
   as «Ausgelöst von» in the window. `OutboxDraft::withSender()`; a draft with an identity AND its
   own Reply-To is refused (the identity is the answer address).
4. **Step 3's Reply-To rule is replaced**: the mandator's e-mail is no longer the Reply-To of a
   document mail; the text gets `{anzeigename}`, `{absender}` stays the company.

Rejected: the identity as the From address (fails DMARC at the receiver, MAIL-SPAM-001); the
identities in a settings store of their own (they are the person's, like his name and initials);
an identity typed per send (no record of what the user may sign with; the server could not check
it).

## Addendum 2026-12-05 — the throttle is a sliding window (owner)

A client project measured about 1200 mails per hour against a configured 20 per 180 s (its hoster
caps the account at 500 per hour). Decision 4 throttled only between slices of ONE job entry: the
job ended `done` as soon as the outbox was empty, and the next write queued a fresh entry
(`ensureJobQueued()`) without `notBefore`, which ran at the next runner pass. A caller that queues
in portions (the newsletter, ADR-062) or document mails queued right after the outbox emptied got
one batch per runner pass.

1. **At most `batchSize` mails are sent in ANY window of `pauseSeconds`**, counted over the mails
   actually sent (`state` `sent`, `sent_at`; index `idx_mail_outbox_state_sent`). A slice sends at
   most `batchSize` minus the mails of the window; a full window sends nothing.
2. While mails wait the job never ends `done`: `again(notBefore)` until a place in the window frees
   (whole-second `sent_at` → the window counts inclusively, plus one second), or until the next
   retry (at most `MAX_IDLE_WAIT`), or `pauseSeconds` after a temporary refusal in the slice.
3. A fresh entry finding the window full sends nothing and re-schedules itself — the guarantee lives
   in the job, not in the callers; `ensureJobQueued()` is unchanged.
4. A lone mail with room in the window goes out at once. `pauseSeconds` 0 keeps «no window».
   `OutboxSettings::rateText()` («20 alle 3 Minuten») is now exact.

Rejected: a fixed pause after the last sent mail (also delays a lone invoice by up to `pauseSeconds`);
a `notBefore` computed by every caller (each caller would have to know the window).

## Addendum 2026-12-12 — a live-rendered attachment is bound to its source's version (owner)

External review 08 (challenge to decision 7 / ORDER-MAIL-001,
`docs/03-development/external-review/findings/08-mail-newsletter-public-forms.md`): the order's PDFs
(`order-pdf:<id>@<kind>`) are rendered at SEND time from the order as it then stands, while the
recipient and the body are taken at the click. An order changed between queueing and sending — another
customer, another billing address or e-mail — sent the NEW document to the OLD recipient. Owner decision
2026-12-12 (ORDER-MAIL-002):

1. **The reference carries the source's version:** `order-pdf:12@quote~v7` — the order's optimistic-lock
   version at the click (`OrderPdfAttachment::reference()`; every write of an order moves it).
2. **`resolve()` refuses a changed source:** when the order's version differs, the provider throws
   «Order changed after queuing — send again (…)». Decision 7's contract applies unchanged: the outbox
   records it as `last_error`, retries, and after `maxAttempts` the mail is `failed`. The operator sends
   the document again from the order window (a new reference, the current recipient).
3. **Old rows:** a reference without a version (queued before this release) resolves as before (live).
4. **Revision-bound attachments are untouched:** the invoice's `invoice-pdf:<id>@<revision>` already reads
   the archived bytes of that revision (ADR-054 decision 21).
