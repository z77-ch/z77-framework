# Newsletter — the marketing record as the only recipient — build plan

**Status:** `[PLAN]` — 2026-12-17, written with [ADR-063](../02-decisions/adr-063-marketing-record.md)
(approved) and reviewed against the code the same day. **Stages 1 to 3 are built (2026-12-17),
group `mail` green; stage 4 is built, the owner approved the look of the page; stages 5 to 7 are built (2026-12-17), the owner's look is owed;** stage 8 is open.
The owner's answers are in (§3); what a stage still waits for is a board or the owner's look.
Follows ADR-062 (`newsletter-bauplan.md`, `newsletter-sources-bauplan.md` — both built).
**Date:** 2026-12-17

## 0. Target (owner 2026-12-17)

One marketing record per e-mail address. Every contact with an e-mail address has one. The
newsletter sends only to addresses that have a record: a notice («Mitteilung») to all of them,
advertising only to those who said yes. A person says yes or no on a page reached from a mail.
The contact shows the record instead of keeping its own consent. The project defines interests
and date labels and evaluates them itself.

## 1. What exists (verified in the code 2026-12-17)

All paths below are under `packages/module-newsletter/` unless another package is named.

- `src/Entities/NewsletterSubscriber.php` (table `newsletter_subscriber`, unique index
  `uniq_newsletter_subscriber_email`, collation `utf8mb4_unicode_ci`): `state` VARCHAR(12)
  `active` | `unsubscribed`, `consent_source`, `consent_at`, `unsubscribed_at`, `name`,
  `language`, `letter_salutation`, `created_by`. No foreign keys anywhere in the module's tables.
- `src/Repositories/NewsletterSubscriberRepository.php`: `activeRows()`, `statesOf()` (chunks of
  1 000), `isActive()`, `unsubscribe()` (one conditional UPDATE, only an `active` row), and the
  list search, which shows `state = 'active'` rows ONLY.
- `src/Entities/NewsletterSuppression.php`: one row per address, `reason` (`unsubscribed` |
  `undeliverable`), `origin`, flag `unsubscribed` (the «no» survives a widening to
  `undeliverable`). `NewsletterSuppressionRepository::addUnsubscribed()` is one `INSERT … ON
  DUPLICATE KEY UPDATE` — the pattern for every concurrent write here. Readers:
  `Mail\Exclusions` (freeze, render re-check), `Unsubscribe\QueuedMails`,
  `Unsubscribe\SuppressionRetryVeto`.
- The same three steps (suppression row, subscriber row, withdraw queued mail) are written twice:
  `Unsubscribe\Unsubscriptions::unsubscribe()` and `Ui\Subscribers\SubscriberList::unsubscribe()`.
- `Ui\Subscribers\SubscriberList::add()` and `SubscriberImport::apply()` insert `active` rows;
  both refuse / skip an address on the suppression list or with an `unsubscribed` row. Neither
  knows a third state: `add()` would answer «Ist schon Abonnent.», the import would report
  «changed» forever.
- `Mail\LiveList::candidates()` is the ONE computation of a recipient list: the live list, counts,
  preview, test mail (`Mail\DraftMails`) and the freeze (`Sending\NewsletterSending::freeze()` →
  `DraftMails::listCheck()`), for a send now and for a scheduled send (`startDue()`).
- `Mail\Exclusions::apply()` holds the rank rule (`RANK`, `NEEDS`, `NO_CONSENT`, `NO_CUSTOMER`).
  `NewsletterView::BASES` and `RecipientCandidate::BASES` hold the three values;
  `Newsletter::setBasis()` / `changeSource()` keep `kind` derived;
  `Ui\NewsletterListing::BASIS_LABELS` are the labels of the select «Art».
- `Source\ContactSource` is the ONLY reader of `contact.newsletter_consent_source` outside
  module-contact. Inside module-contact: `Contact`, `ContactRepository::activeMailRows()` (it
  selects both consent columns), `ContactService::applyConsentRule()`, `ContactValidator`,
  `Ui\ContactForm`, `Ui\ContactControllerTrait`, `_contactFields.tpl.php`, `list.help.tpl.php`,
  migration `Version20261206140000`.
- module-contact's seams: `contactRoles`, `contactUsage` (deletion only), `contactColumns`. No
  «contact saved» seam, no seam for a section in the contact dialog.
- `Tokens\RecipientTokens`: purposes `link`, `unsubscribe`, `test`; `Tokens\RecipientResolver`
  accepts `link` or `unsubscribe` (a `test` token beside either) and throws for any other.
  `Block\MailRenderContext::linkUrl()` builds `link` tokens only. The target select of a button /
  image block is `Block\Builtin\BuiltinBlock::linkField()` / `target()` / `targetProblems()`; its
  options are the names in `NewsletterLinks`. `Ui\Controllers\Main\UnsubscribeController` is the
  reference pair (`#[Stateless]` GET, `#[CapabilityPost]` POST with a required body field).
- A stored `source_key` nobody provides is «unknown source»: blocking in the send dialog, the
  draft stays editable; a scheduled send does not start and shows overdue.
- Screens: host controllers in `packages/module-backend/src/Ui/Controllers/Newsletter/`, the menu
  entry in `data/framework/routing/navigation.d/module-newsletter.json` of module-newsletter.
- Harnesses: `tests/module-newsletter.php` (sections S … Z, CU, UC; NO `--from` checkpoints) and
  `tests/module-newsletter-subscribers.php`; both in the group `mail` (nine harnesses). Their run
  times are not recorded in `testing.md`.

**Assumed, not verified:** which sources and Arten the stored newsletters of the one live
installation use; that the consuming project's recipients are contacts and that its source uses
the address this plan calls the marketing address (§4); the run times above.

## 2. Decisions

All in ADR-063 (21 numbered decisions, the table of what ADR-062 loses). Where a stage says
«decision n», it is ADR-063's.

## 3. Questions to the owner

**Answered 2026-12-17: Q1, Q2, Q3, Q5, Q6, Q7, Q8 and Q9 — all as recommended.** A «Blocks stage n»
below no longer holds for them. Q4 and Q10 block nothing and were not put to the owner as questions;
the recommendation is built. Q11 is open.

- **Q1 — «Rolle» and «Gruppe» as filters of the one list.** Removing the source «Kontakte»
  removes the filters built on 2026-12-07 / -08. *Recommendation: keep both as filters of
  «Marketing-Datensätze» while module-contact is installed.* Without them a newsletter «to all
  debtors» needs a project source. **Blocks stage 6.**
- **Q2 — `{vorname}`.** A record has one name field; the placeholder came from the contact.
  Without a decision a newsletter that uses it cannot be sent (unknown placeholder).
  *Recommendation: the record gains a first name* (filled from the contact when the record is
  created, from the column «Vorname» of an import, editable in the record's window); an empty
  one is the existing warning «Platzhalter {vorname} ist bei n Empfängern leer», not a block.
  This adds a field to the owner's list. **Blocks stage 6.**
- **Q3 — a yes recorded by the operator.** «+ Abonnent» and the paste / CSV import record a yes
  with origin and time today (paper form, a list from a fair). «Strictly only with a yes» can be
  read as «only the person's own click». *Recommendation: keep it, origin mandatory, never over
  a «no».* Dropping it means every existing list is asked again by a notice. **Blocks stage 5.**
- **Q4 — the «no» in two stores.** The record holds the answer; the suppression list still holds
  the «no» as well. *Recommendation: keep the list (it remembers a «no» after a record is
  deleted; three readers use it), with the rule «a no in either store is a no» and the alignment
  of decision 15.* The alternative — the record as the only store — rebuilds the render
  re-check, the withdrawal and the retry veto and forbids deleting a record with a «no»; about
  one more stage. **Blocks nothing; a different answer adds a stage after stage 6.**
- **Q5 — the page.** (a) Does a yes on the page lift an earlier unsubscribe? Decided for the
  sign-up form, open for this page since 2026-12-09. *Recommendation: yes — the person clicked
  it in a mail to that address; a page with two buttons that refuses one is not explainable.*
  (b) How long may the yes be given? *Recommendation: 60 days after the send, shorter when the
  newsletter is closed or its links end; a no always.* **Blocks stage 4.**
- **Q6 — a contact is deleted or deactivated, its record holds a yes.** *Recommendation: the
  record stays and keeps receiving — it is the person's answer for that address; the operator
  unsubscribes or deletes it on the record; the help says so.* The alternative («Kontakt
  inaktiv» excludes the address) needs the contact behind every record at every list.
  **Blocks stage 6.**
- **Q7 — a contact's e-mail address changes.** *Recommendation: no automatic move — the new
  address is «never asked», the yes stays on the old address until someone unsubscribes it; the
  contact section (stage 7) shows the record of the current address, so the operator sees it.*
  A move would need a stored link between record and contact and a rule for shared addresses and
  for a target that already holds a «no». **Blocks nothing (stage 3 builds the recommendation).**
- **Q8 — the list of periodicities.** Not named in the decision. *Recommendation: defined by the
  project like interests and date labels (a third registry `marketingPeriodicities`).*
  **Blocks stage 5.** Answered as recommended; the registry is built with stage 2.
- **Q9 — member accounts.** The decision names contacts. *Recommendation: nothing for members
  until a project asks; the source «Members» goes with stage 6.* **Blocks nothing.**
- **Q10 — when the contact's consent columns are dropped.** Off the screen and unread from stage
  6 on. *Recommendation: columns and accessors dropped with 3.0* (published packages; the shared
  database forbids dropping in the same release). **Blocks nothing.**
- **Q11 — is the request itself advertising?** (open since 2026-12-09) *Recommendation: the
  owner's lawyer; the framework does not block it (ADR-062 R4).* Blocks the first real request
  mail, not the build.
  - Open with it (2026-12-17): a project may word the page «Produktinformationen» instead of
    «Werbung» — does that yes cover advertising? Until it is answered, the project's text must say
    plainly what the yes is for.

**Boards 1–3 approved 2026-12-17** («Marketing-Datensatz · 1–3» on the developer canvas), with four
answers, all as drawn:

- **B1** — a yes for a «nie gefragt» record is recorded on it: «Einwilligung erfassen …» in the ⋮ and
  in its window, a window of its own that asks «Herkunft» and «Zeitpunkt» only (stage 5).
- **B2** — a «nie gefragt» record has no «Löschen …»: it would come back at once (stage 5).
- **B3** — the column «Hinweis» of the recipient list is searchable (stage 6).
- **B4** — after a changed e-mail address the contact does not show that the yes stayed on the old
  one; the help says it (stage 7).

Consequences for the build, from drawing them: the words are «Werbung» (ja / nein / nie gefragt),
«Herkunft», «Zeitpunkt» on every screen; the e-mail of a record is text, not a field; a name left
empty when a yes is recorded must not blank the name the record has (stage 5); sent newsletters of
the removed sources keep the labels «Kontakte» / «Members», and a copy of one starts on
«Marketing-Datensätze» with «Werbung mit Einwilligung» (stage 6); the contact's section works like
the address card — `data-window-open`, the answer `replaceRow()` and `close-window` — so typed input
in the contact dialog stays (stage 7).

Settled in ADR-063 without the owner (technical; he may overrule): table and entity keep their
names, the answer is `state` with a third value, child tables, records by reconciliation inside
the list computation, an unanswered record goes with its address, an own token purpose, the
contact seam `contactSections`, sign-up and hand-over as ADR-064, the carry-over of consents
recorded on contacts.

## 4. Contract change (consumer: the client project with its own source)

Source contract v1.1 → v1.2, with stage 6. To be told before stage 6 is deployed.

- **New rule:** a candidate whose address has no marketing record is excluded («kein
  Marketing-Datensatz»). Advertising needs the record's yes; a `service` newsletter reaches every
  record. Several candidates on one address (one mail per contract) pass or fail together.
- Records exist for the marketing address of every active contact: first `newsletter` address
  with an e-mail → first `main` address → `contact.email`. A source that mails another address
  registers a provider: `marketingAddresses`, key ⇒ class implementing `Marketing\AddressProvider`.
- `RecipientCandidate::$basis` — still accepted, ignored, deprecated. `BASIS_CUSTOMER` (both
  classes) stays as a constant for stored rows. `Newsletters::draft(…, 'customer')` creates
  `opt_in`.
- New public service `Marketing\MarketingRecords` (§5, stages 1–4).
- Unchanged: `RecipientSource`, `ChecksParameters`, dedupe by e-mail + reference, blocks, links,
  listeners, `Newsletters`.

## 5. Stages

**Every stage is one commit that is safe to deploy on its own** — the owner deploys the last
commit of `main`. The order makes that true: nothing is taken off a screen before the code that
read it is gone (the contact's switch leaves WITH the gate, stage 6), and no stage relies on a
later one. Every migration is expand-only and idempotent in what it updates.

Rules for the builder: the owner released the newsletter, mail and contact harnesses for this build
(2026-12-17); ask before any other harness; report the manual check list with each commit; code and comments
in English; values written with conditional statements on the DBAL connection where two requests
can meet (the pattern of `addUnsubscribed()`); the entity mapping must match the migration
(`z77-db diff` after `migrate` reports no change — harness section A checks it).

| Stage | What | Waits for |
|---|---|---|
| 1 | The answer: third state, one writer of the «no» | **built 2026-12-17, tests green** |
| 2 | The project's fields: periodicity, dates, interests | **built 2026-12-17, tests green** |
| 3 | Every contact has a record | **built 2026-12-17, tests green** |
| 4 | The person's page `/mail-einstellungen/<token>` | **built 2026-12-17, tests green** — look approved by the owner |
| 5 | Screen «Marketing-Datensätze» | **built 2026-12-17, tests green** |
| 6 | The gate, two Arten, one list; the contact's switch leaves | **built 2026-12-17, tests green** — the consuming project informed BEFORE the deploy |
| 7 | Contact dialog, section «Marketing» | **built 2026-12-17, tests green** |
| 8 | Docs and release | stages 1–7 |

### Stage 1 — the answer: third state, one writer of the «no»

**Built 2026-12-17 — group `mail` green.** Two points differ from
the text below:

- The back-fill takes the origin only from a suppression row whose `reason` is `unsubscribed`. An
  `undeliverable` row carries the origin of «Adresse sperren» (`widenToUndeliverable()` overwrites
  it), not of the «no»; those records keep `refused_source` `''` = not recorded. Stage 3
  (`reconcile()`) takes the same rule.
- `answer()` asks the suppression list through a new
  `NewsletterSuppressionRepository::holdsRefusal()`. An address without a record answers null,
  whatever the suppression list says.

No behaviour change: no `never_asked` row exists yet, every screen and mail behaves as before.

- **Migration** `res/migrations/Version<timestamp>.php` (expand-only):
  - `ALTER TABLE newsletter_subscriber ADD refused_source VARCHAR(128) DEFAULT '' NOT NULL`
  - `UPDATE newsletter_subscriber s JOIN newsletter_suppression p ON p.email = s.email SET
    s.refused_source = p.origin WHERE s.state = 'unsubscribed' AND s.refused_source = ''`
  - `down()`: drop the column (development only).
- **Entity `NewsletterSubscriber`:** `STATE_NEVER_ASKED = 'never_asked'` (in `STATES`);
  `REFUSED_LENGTH = 128`; property `refusedSource` (`refused_source`, string, default `''`) with
  getter; `unsubscribe(\DateTimeImmutable $now, string $origin = '')` stores the origin with the
  first «no»; class doc rewritten: the row is the marketing record, the three states.
- **Repository `NewsletterSubscriberRepository`:** `refuse(string $email, string $origin,
  \DateTimeImmutable $now): bool` replaces `unsubscribe()` — ONE conditional UPDATE: `state`,
  `unsubscribed_at`, `refused_source`, `updated_at` of the row of that address `WHERE state <>
  'unsubscribed'` (so a later `never_asked` row is covered too); the rollback-only guard kept.
  `statesOf()` documents the third value.
- **New `src/Marketing/MarketingRecords.php`** (final; `create()` like `Unsubscriptions`):
  - `refuse(string $email, string $origin, ?\DateTimeImmutable $now = null): bool` — in one unit
    of work `addUnsubscribed()` and `refuse()`; after the commit
    `QueuedMails::withdraw($email, RecipientSource::MARKETING, QueuedMails::UNSUBSCRIBED)`;
    returns whether a row changed. Announces nothing — the caller owns the event (one has a
    newsletter and a recipient, the other none).
  - `answer(string $email): ?string` — `yes` | `no` | `never_asked` | null (no record). «no»
    when the record is `unsubscribed` OR the suppression row of the address has `reason`
    `unsubscribed` or the flag `unsubscribed` (decision 15). Constants `YES`, `NO`,
    `NEVER_ASKED`.
- **Callers:** `Unsubscriptions::unsubscribe()` and `SubscriberList::unsubscribe()` call
  `MarketingRecords::refuse()` (origin `newsletter:<id>` / `backend`) and keep their events and
  return values. `Unsubscriptions::isUnsubscribed()` is NOT changed (it also answers for an
  address without a record).
- **Checks** — `tests/module-newsletter.php`: section A (the column, the back-fill), E (the third
  state, the origin of a «no»), W / H / UC unchanged and green (same results as before), a new
  check that `answer()` is «no» for each of: record `unsubscribed`; record `active` + suppression
  `unsubscribed`; record `active` + suppression `undeliverable` with the flag; and «yes» for
  record `active` + suppression `undeliverable` without the flag.
  `tests/module-newsletter-subscribers.php`: section S (unsubscribe stores `refused_source`
  `backend`, idempotent, one event).
- **Harnesses to ask for:** while building `module-newsletter-subscribers` and `module-newsletter`
  (whole — it has no checkpoints); before the commit the group `mail` once.
- **Acceptance:** both harnesses green with unchanged counts plus the new checks; an unsubscribe
  by link and by «Abmelden …» gives the same rows as before plus `refused_source`; `z77-db diff`
  clean.
- **Manual check (deploy):** Newsletter › Abonnenten → «Abmelden …» on a test subscriber → gone
  from the list, on the «Sperrliste» as before.

### Stage 2 — the project's fields: periodicity, dates, interests

**Built 2026-12-17** — group `mail` green (module-newsletter 389/0,
module-newsletter-subscribers 89/0). `Version20261217150000`. Points settled while building:

- No `setPeriodicity()` on the entity and no constructor on the two child entities: they are read
  only, `setFields()` is the one writer (a setter would be a way past the lists).
- `setFields()` takes the record's row first (`SELECT … FOR UPDATE`), so two writers of one record,
  or a writer and a deletion, wait for each other; a record that does not exist throws
  `\OutOfBoundsException` (`fields()` too), so no child row is written without its record.
- A date whose label left the list is «unchanged» only with the same day; an interest passed twice
  is stored once; `updated_at` moves only when something changed.
- The lists are read in `setFields()`, not in `MarketingRecords::create()`: a broken list of a
  project must not stop an unsubscribe.
- For stage 3: `removeOf()` of the two child repositories takes ONE record; `reconcile()` step 3
  needs it for many.

Storage and service only; no screen. Safe alone: nothing reads the fields yet.

- **Migration** (expand-only):
  - `ALTER TABLE newsletter_subscriber ADD periodicity VARCHAR(32) DEFAULT '' NOT NULL`
  - `CREATE TABLE newsletter_subscriber_date (id INT AUTO_INCREMENT NOT NULL, subscriber_id INT
    NOT NULL, label_key VARCHAR(32) NOT NULL, date_value DATE NOT NULL, UNIQUE INDEX
    uniq_newsletter_subscriber_date (subscriber_id, label_key), INDEX
    idx_newsletter_subscriber_date_key (label_key, date_value), PRIMARY KEY (id))` — charset and
    collation as the module's other tables.
  - `CREATE TABLE newsletter_subscriber_interest (id INT AUTO_INCREMENT NOT NULL, subscriber_id
    INT NOT NULL, interest_key VARCHAR(32) NOT NULL, UNIQUE INDEX
    uniq_newsletter_subscriber_interest (subscriber_id, interest_key), INDEX
    idx_newsletter_subscriber_interest_key (interest_key), PRIMARY KEY (id))`.
  - No foreign keys (as everywhere in the module): deleting a record deletes its child rows in
    code — `SubscriberList::delete()` in this stage.
- **Entities:** `NewsletterSubscriber::$periodicity` (getter);
  `Entities\NewsletterSubscriberDate` (`subscriberId` int, `labelKey` string 32, `date`
  `DATE_IMMUTABLE`); `Entities\NewsletterSubscriberInterest` (`subscriberId` int, `interestKey`
  string 32); both added to `doctrineEntities` in `src/App/Config/newsletterConfig.inc.php`.
- **Registries** — `src/Marketing/MarketingLists.php`, read through
  `Registry\ModuleDeclarations::collect()`: config keys `marketingInterests`,
  `marketingDateLabels` and `marketingPeriodicities` (Q8), each `key ⇒ label`, shipped `[]`, with
  the extension file `App/Config/<key>Config.inc.php`. A key matches `NewsletterLinks::NAME_PATTERN` and is at most
  32 characters; a bad key or a key declared twice with another label fails at registration
  naming its origin. Methods `interests()`, `dateLabels()`, `periodicities()`, each
  `array<string,string>`.
- **`MarketingRecords`:** `fields(int $recordId): array{periodicity: string, dates:
  array<string, \DateTimeImmutable>, interests: list<string>}`; `setFields(int $recordId, string
  $periodicity, array $dates, array $interests, \DateTimeImmutable $now): void` — replaces the
  record's rows in one unit of work; a periodicity, a date label or an interest that is not in its
  list throws `\InvalidArgumentException`; a stored key that left the list is kept when it is passed
  again unchanged. The periodicity `''` (not set) is always allowed.
- **Checks** — `tests/module-newsletter.php`: section A (column, two tables, `diff` clean), R
  (the three registries: empty by default, an extension file, a bad key, a duplicate), E (round
  trip of `setFields()` / `fields()`, an unknown key refused, a key that left the list kept).
  `tests/module-newsletter-subscribers.php`: S (delete removes the child rows, in one unit of work).
- **Harnesses to ask for:** `module-newsletter`; `module-newsletter-subscribers` (delete); before
  the commit the group `mail` once.
- **Acceptance:** a project file `marketingInterestsConfig.inc.php` makes its keys writable; the
  framework's own lists are empty; nothing on any screen changed.
- **Manual check (deploy):** none visible; `php vendor/bin/z77-db migrate` runs clean.

### Stage 3 — every contact has a record

**Built 2026-12-17** — group `mail` green (module-newsletter 409/0, module-newsletter-subscribers
94/0). `Version20261217180000`. The text below is the plan, corrected in two points (the origin of
a «no» taken over; `first_name` moved here from stage 6). Settled while building:

- **Order: insert, take over the «no», delete** (the plan deleted before). An unanswered record
  whose address has a «no» on the list is answered, so it is never deleted. A new address with a
  «no» is inserted `never_asked` and set by the next statement of the same call — one place for
  the rule.
- **Deleted is only a record a provider asked in THIS call had created** (`created_by`
  `marketing:<key>`). With two providers of which one is missing, the missing one's records stay.
- **The records are read before the providers are asked**, so a record another process creates
  meanwhile is never taken for one that nobody lists.
- **No unit of work.** A list is also computed in a GET; `run()` would write every entity the
  request has changed and not saved (DOCTRINE-TX-007). Each step is one statement that checks its
  condition again, and the next call finishes what a broken one left. Inside a caller's unit of
  work the steps belong to it.
- **One writer at a time.** The check with real processes (MR16) found deadlocks: a reconciliation
  inserting many addresses against one consent recorded in the same milliseconds — with two causes
  found one after the other: a DELETE by id that walked the index of `state` (the e-mail index is
  forced now), and a second one whose exact lock cycle was not determined (the test user may not
  read the server's deadlock report). There is no automatic retry (ADR-039 decision 10), so
  `MarketingRecords::exclusively()` queues the writers of yes, no and reconciliation behind a named
  database lock (`GET_LOCK`, per schema): after it 30 of 30 rounds clean, before 27 of 30. A
  reconciliation takes it only when it has something to write; the import holds it for its whole
  unit of work; not free within 10 s → the work goes on without it (it only prevents deadlocks, the
  statements check themselves).
- **The database decides whether two addresses are one** (§7): what PHP does not find is compared
  once more in SQL. No endless insert, no delete and insert in turns for `é` / `e`. The built-in
  provider cannot list such an address (`SubscriberImport::isEmail()` refuses it), a project's can.
- **`recordConsent()` returns bool** (the plan: void): false = the address has an answer already. «+
  Abonnent» refuses then with its reason, the import rolls back and shows the new preview. On a
  `never_asked` record it takes the name, language and Briefanrede given, also empty ones, so the
  screen shows what the operator typed; `first_name` and `created_by` stay. Stage 5 decides
  whether its window should keep the contact's name instead.
- **`ContactSource` reads a contact through `ContactAddresses::of()`** — one computation of address,
  name, `{vorname}` and Briefanrede for the list and the record.
- A greeting over 120 characters is stored as `''`. Values of a project's provider that are too long
  are cut; an address that is empty or over 254 characters is left out.
- **Visible in one case only:** an `active` subscriber whose address carries a «no» on the suppression
  list alone (old or foreign data; every «no» since stage 1 writes both) becomes `unsubscribed` and
  leaves «Abonnenten» at the first list. It got no advertising before either.

**Measured** (harness MR17, the maintainer's machine, MariaDB on the same host; half of the contacts
with a main address):

| Contacts | First call | Nothing changed | One address changed |
|---|---|---|---|
| 2 000 | 14 statements, 80 to 100 ms | 4 statements (reads only), about 12 ms | 9 statements, about 15 ms |
| 10 000 | 46 statements, 210 to 280 ms | 4 statements (reads only), about 65 ms | 9 statements, about 72 ms |

Below the 100 ms of §7 for every usual call, so it runs at every list, not once per request. Only the
first call reaches or passes it, and that comes once per installation.

Invisible on the screens (the list shows `active` rows only) and in what is sent
(`SubscriberSource` reads `active` rows only).

- **Migration** (expand-only; Q2): `ALTER TABLE newsletter_subscriber ADD first_name VARCHAR(190)
  DEFAULT '' NOT NULL`, property `firstName` with getter. Records are created from contacts here,
  so the first name is filled here (as `ContactSource` computes `{vorname}`); nothing reads it
  before stage 6. `name` stays the full name.
- **New in `src/Marketing/`:**
  - `MarketingAddress` — value object: `email`, `name = ''`, `firstName = ''`, `language = ''`,
    `letterSalutation = ''`.
  - `AddressProvider` — `addresses(): iterable<MarketingAddress>`.
  - `MarketingProviders` — the registry `marketingAddresses` (key ⇒ class, through
    `ModuleDeclarations`; a class that implements `Source\OptionalSource` and answers
    `available()` false is skipped; `assertInstantiable()` for the rest).
  - `ContactAddresses implements AddressProvider, OptionalSource` — `available()` as
    `ContactSource`; reads `ContactRepository::activeMailRows()` and
    `ContactAddressRepository::mailRowsByType(['newsletter', 'main'])`; per contact the chain,
    the name and the greeting exactly as `ContactSource::candidate()` computes them today (the
    salutation stored is `LetterSalutation::resolve()`'s result, `''` when that is the bare
    greeting of the language); a contact without an e-mail or with an invalid one
    (`SubscriberImport::isEmail()`) yields nothing; one entry per lower-cased address, the lowest
    contact id wins. Registered in `newsletterConfig` → `marketingAddresses` → `'contacts'`.
- **`MarketingRecords::reconcile(?\DateTimeImmutable $now = null): void`** (decisions 5–8, 15):
  1. Collect every provider's addresses, keyed by lower-cased e-mail (first wins). A provider
     that throws aborts the whole call — nothing is written.
  2. Insert the missing ones in chunks: `INSERT … ON DUPLICATE KEY UPDATE id = id` with `state`
     `never_asked`, `consent_source` `''`, `consent_at` NULL, `created_by` `marketing:<provider
     key>`. An address whose suppression row carries a «no» (`reason` `unsubscribed` or the flag)
     is inserted as `unsubscribed` with `unsubscribed_at` = the row's `created_at` and
     `refused_source` = its `origin` when its `reason` is `unsubscribed`, else `''` (the origin of
     an `undeliverable` row is the blocking's — as the back-fill of stage 1).
  3. Delete the `never_asked` records whose address no provider listed (`DELETE … WHERE id IN (…)
     AND state = 'never_asked'`, then their child rows) — skipped when no provider is available.
  4. Align: one `UPDATE newsletter_subscriber s JOIN newsletter_suppression p ON p.email =
     s.email` setting `state` `unsubscribed`, `unsubscribed_at`, `refused_source` (the rule of step
     2) where the list carries a «no» and `s.state <> 'unsubscribed'`.
- **The guarantee (decision 6):** `Mail\LiveList` gets an optional third constructor argument
  `?MarketingRecords`; `candidates()` calls `reconcile()` before it asks the source;
  `DraftMails` passes it. A harness that builds a `LiveList` without a database passes none.
- **The two inserts learn the third state** (otherwise the stage is not deployable alone):
  `MarketingRecords::recordConsent(string $email, string $name, string $language, string
  $consentSource, \DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now, string
  $letterSalutation = ''): bool` — inserts an `active` row, or turns the `never_asked` row of that
  address into `active` with that origin and time (one statement); never touches an
  `unsubscribed` or `active` row. `SubscriberList::add()` and `SubscriberImport` (check: a
  `never_asked` address counts as «new»; apply) write through it. Their refusals are unchanged.
- **Checks** — `tests/module-newsletter.php`, a new section after Z (the installation with
  module-contact registered): the first reconciliation of existing contacts; a new contact; a
  contact created AFTER a newsletter was scheduled is in its frozen list; a changed address (old
  unanswered record gone, new one there; an answered old record stays); two contacts with one
  address (one record, the lower id's name); no address; an invalid address; an inactive and a
  deleted contact; an address with a «no» on the suppression list (starts as «no»); a record
  `active` whose address gets a suppression «no» from outside (aligned); idempotence (a second
  call writes nothing); two calls at once (no error — simulated by inserting between step 1 and
  2); a provider that throws (nothing written, the list computation fails with its sentence);
  the statements counted for 2 000 contacts; module-contact not registered (no provider, nothing
  deleted). `tests/module-newsletter-subscribers.php`: S and M — «+ Abonnent» and the import on a
  `never_asked` address record the yes on the existing row.
- **Harnesses to ask for:** `module-newsletter`, `module-newsletter-subscribers`; before the
  commit the group `mail` once. module-contact is not changed.
- **Acceptance:** after opening any draft's tab «Empfänger», `newsletter_subscriber` holds one
  `never_asked` row per marketing address of an active contact; Newsletter › Abonnenten and
  every live list show what they showed before.
- **Manual check (deploy):** open a draft → tab «Empfänger» lists as before; Abonnenten
  unchanged. The new rows are visible in the database only.
- **Mixed operation:** an older release on the same database does not know `never_asked`: its
  «+ Abonnent» answers «Ist schon Abonnent.» for such an address, its import refuses the file
  («changed»). Nothing wrong is written; switch the older release over soon.

### Stage 4 — the person's page `/mail-einstellungen/<token>`

**Built 2026-12-17** — group `mail` green (module-newsletter 438/0, module-newsletter-subscribers 94/0). No migration. Settled while building:

- **Owner 2026-12-17, after seeing the page:** the look is approved, the button of the answer given stays
  visible and grey. The address is `/mail-einstellungen/…` instead of the planned «werbung» (nothing had
  shipped: no redirect, no alias); the link name in the target select follows it. Every text of the page is in
  `Marketing\AdvertisingTexts::DEFAULTS`; a project replaces single sentences with `advertisingTexts`. The backend
  keeps the word «Werbung».
- **An expired link tells neither the address nor the answer.** Its no is answered with 200 and the result
  at once, not with the 303 of the text below: the page it would lead to could not say what was stored.
- **A refused yes is 409** (expired, blocked address, test link), the page again.
- **The button of the answer already given is disabled**, so the two buttons of ADR-063 stay in every state.
- **The token logic sits in `Marketing\AdvertisingAnswers`**, as `Unsubscriptions` beside its controller; the
  template gets the address masked only.
- **`consentByPerson()` keeps the name, language and Briefanrede of an existing record;** those of the mail go
  into a new one. A yes given before keeps its origin and time, unless the suppression list held a «no»
  beside it. The last «no» stays in `refused_source` / `unsubscribed_at`. The constants are `DONE`,
  `ALREADY`, `BLOCKED`; there is no `REFUSED` (Q5a = yes).
- **«Adresse sperren» waits for the writers' lock too** (`NewsletterSending::blockAddress()`): since a yes deletes
  a suppression row, a block that had read that row would have been written to nothing.
- The target is offered wherever the shared select is: button, image, image + text, «Spalten».
- Left for stages 5 and 6: the raw origin `newsletter:<id>` in the column «Einwilligung»; the help texts and
  refusals «mit einer neuen Anmeldung».
- `stateless-action`, whose fence names the two new actions, ran green 2026-12-17 (79/0).

Safe alone: a yes makes an `active` record (a recipient of «Abonnenten», as a manual entry
would), a no is today's unsubscribe.

- **Token:** `RecipientTokens::PURPOSE_ADVERTISING = 'advertising'` (in `PURPOSES`);
  `RecipientResolver::resolve()` accepts it as a third route purpose (a `test` token beside it);
  `MailRenderContext::advertisingUrl(): string` (path constant
  `NewsletterRenderer::ADVERTISING_PAGE = '/mail-einstellungen/{token}'`, `ADVERTISING_POST =
  '/mail-einstellungen/bestaetigen/{token}'`); the preview carries the inert `PREVIEW_TOKEN` as for every
  link.
- **Button / image target:** `BuiltinBlock::linkField()` adds the fixed option `mail-einstellungen` ⇒
  «Werbung ein- / ausschalten»; `target()` maps it to `advertisingUrl()`; `targetProblems()`
  accepts it; `NewsletterLinks` refuses a project link named `mail-einstellungen` at registration.
- **`MarketingRecords::consentByPerson(string $email, string $origin, string $name = '', string
  $language = '', ?\DateTimeImmutable $now = null): string`** — `BLOCKED` when the suppression
  row is `undeliverable` (nothing written); else in one unit of work: delete the suppression row
  of the address when its `reason` is `unsubscribed` (only if Q5a = yes; otherwise `REFUSED`
  when the address carries a «no»), and upsert the record to `active` with `consent_source` =
  origin and `consent_at` = now (`INSERT … ON DUPLICATE KEY UPDATE`, so a record deleted a
  moment ago is created again); `DONE` | `ALREADY`.
- **Controller** `src/Ui/Controllers/Main/AdvertisingController.php`, the shape of
  `UnsubscribeController`: `pageAction()` `#[Stateless]` — masked address, the current answer,
  two buttons, changes nothing; `confirmAction()` `#[CapabilityPost]` — resolves the token
  again; body field `answer` must be `yes` or `no`, anything else 400 and the page, nothing
  written; a test link 409; unknown 404; `no` → `MarketingRecords::refuse()` + the `unsubscribed`
  event, always while the recipient row exists; `yes` → only when `mayChange()` and now ≤
  `sendStartedAt` + `YES_DAYS` (constant, 60), else the page says the link has
  expired; 303 back to the page; `Referrer-Policy: no-referrer` and `X-Robots-Tag` on every
  answer. The URL is never put into a `List-Unsubscribe` header.
- **Config:** `reservedRoutes` `/mail-einstellungen` and `/mail-einstellungen/bestaetigen`; `controllers.main.
  AdvertisingController` → `controllerRole` GUEST.
- **Templates** `res/view/templates/Main/AdvertisingController/` in the module's public skeleton; no text in
  them, see `AdvertisingTexts` above.
- **Checks** — `tests/module-newsletter.php`: T (the new purpose: an `unsubscribe` and a `link`
  token do not resolve for it, and the reverse); a new section beside H on the real stack: GET
  changes nothing (also when fetched twice); POST yes / no; POST without `answer` 400, nothing
  written; idempotence; a test token; an anonymised row; a closed newsletter and an expired link
  (yes refused, no accepted); an `undeliverable` address; an unsubscribed address per Q5a; the
  withdrawal of queued advertising mail after a no; the button block renders the URL and the
  content check accepts the target.
- **Harnesses to ask for:** `module-newsletter`; before the commit the group `mail` once.
- **Acceptance:** a notice with the button, sent to a test recipient: the link opens the page, a
  page load changes no row, «Ja» makes the record `active` with origin `newsletter:<id>`, «Nein»
  makes it `unsubscribed` and adds the suppression row.
- **Owner's look:** the page as a rendered picture before the commit (no backend screen, no
  board). Docs: `security.md` needs no new exception (the same pair); the newsletter.md pending
  item «Sign-up button `/anmelden/<token>`» is closed as replaced.

### Stage 5 — screen «Marketing-Datensätze»

**Built 2026-12-17** — group `mail` green (module-newsletter 438/0, module-newsletter-subscribers 119/0). No migration. Settled while building:

- **«Herkunft» is words, in SQL.** Search and sort work on what the column shows; the stored
  `newsletter:<id>` finds nothing. A «no» over a newsletter reads «Newsletter «…»», also when
  it came from the page: the two are stored alike (NEWSLETTER-ORIGIN-001).
- **Two name fields, one stored full name.** The contact's record has `name` (full) and `first_name`; the
  window shows «Vorname» and «Name» (the full name without the first name in front) and puts them together
  again; untouched, the stored name stays («Muster Anna»).
- **What the operator leaves empty stays** on a record never asked (the question stage 3 left open): name,
  Briefanrede, and the project's fields come on top of the stored ones.
- **NEWSLETTER-RECORD-LOCK-001 is closed:** the operator's steps and `setFields()` queue behind the writers' lock.
- **«Einwilligung erfassen …» is not offered for an undeliverable address**; «Löschen …» of a «no» whose
  contact still has the address comes back as «nein», not as «nie gefragt» — the question says which.
- **The menu name changes in new installations only** (the seed is add-only, ADR-050 §3); an existing one is
  renamed by hand. The controller, the URL and the source's label «Abonnenten» keep their names; the source goes in stage 6.
- **A provider that throws** stops no one from reaching the records: message, the list as it was.
- `listing` (46/0) and `stateless-action` (79/0) ran green 2026-12-17.

- **Board 1** on the developer canvas, checked against `backend-screen.md` and the board
  `NewsletterAbonnenten` before the owner sees it: the name of the menu entry and the screen, the
  filter by answer (ja / nein / nie gefragt), the columns, the tab «Sperrliste» unchanged; the
  record's window: answer with origin and time (read-only), periodicity, one date field per
  label, interests, name, language, Briefanrede; what «Löschen …» says for a record a contact
  still holds (it comes back as «nie gefragt»).
- **Code:** `SubscriberSearch` / `NewsletterSubscriberRepository::search()` — all states, the
  filter by answer (the answer per decision 15); `SubscriberListing`, `SubscribersLayout`,
  `SubscribersControllerTrait` (the list reconciles when it opens), the templates under
  `res/view/templates/Backend/SubscribersController/` and their help; the window writes the
  fields through `MarketingRecords::setFields()` (a field whose list is empty is not shown);
  «+» and the import per Q3; «Abmelden …» for every record that is not a «no»; the menu name in `data/framework/routing/navigation.d/module-newsletter.json`
  and the host titles in module-backend if the board renames them.
- **Harnesses to ask for:** `module-newsletter-subscribers`, `module-newsletter`; group `mail`.
- **Manual check (deploy):** the list with each filter; a record's window; a contact's record is
  there as «nie gefragt».

### Stage 6 — the gate, two Arten, one list; the contact's switch leaves 

**Built 2026-12-17** — group `mail` green (module-newsletter 460/0, module-newsletter-subscribers 120/0), module-contact 274/0.
One migration, data only (`Version20261217210000`). Where it differs from the text below:

- **The gate is asked again in full, not the suppression list alone** (the plan: «unchanged»): at the render of every recipient —
  after one `reconcile()` per pass —, before a mail is sent again to a corrected address and before the outbox retries one
  (`Exclusions::refusals()` replaces `suppressionReasons()`). An answer given after the send click counts. Price: the
  waiting rows of a send from a removed source («Members») read «kein Marketing-Datensatz» after the deploy — let running sends finish first.
- **A scheduled newsletter of a removed source is BLOCKED, not empty.** Without it the freeze would have found no recipients and
  marked the newsletter «versendet»; now it stays «Geplant», overdue, with the sentence «Die Empfängerquelle «…» gibt es nicht (mehr).».
- **A consent is carried over only with origin AND time, and each origin + time once** — so a yes does not follow a contact to its new
  address (Q7), also when a project changes the column itself. `ContactService` clears the old consent when the e-mail changes.
- **Deleting the record of a contact with a recorded consent** brings the yes back; «Löschen …» says so (`answerAfterDelete()`, it replaces `listedBy()`).
- **Copies of sent newsletters of removed sources:** «Kontakte» → the one list with its filters and the Art of the original; «Members» → the
  one list as «Werbung mit Einwilligung» (its «all accounts» would otherwise have become a notice to every record).
- **Role AND group must hold on ONE contact** — two contacts sharing an address do not add up.
- **The list shows `{vorname}` too** (one column per placeholder, the rule of the list; the board draws `{briefanrede}` only). The reasons
  of the count line stand by number, the largest first, as on the board. «Hinweis» is searchable (owner, B3), «Alle auswählen» follows it.
- **`ContactValidator` keeps its two consent rules** for code that still writes the deprecated columns; `applyConsentRule()` is gone.
- **The contact dialog without roles and groups has no right column** until stage 7 puts the section «Marketing» there (built, see there).
- `module-debtor --from=CN` (23/0), `module-creditor` (248/0) and group `sales` ran green 2026-12-17: they render the contact dialog
  and the «+ Kontakt» form.
- **Between migrate and the switch of the release nobody sends:** the release before reads a migrated draft of «Kontakte» as «Abonnenten»
  and ignores its Rolle and Gruppe — only people who said yes, but all of them.

The behaviour change. One commit across module-newsletter and module-contact so that no screen
shows a consent nobody reads.

- **Board 2** — newsletter window, tab «Empfänger»: «Art» with two options, the one list and its
  filters (Q1), the wording of the reasons, many excluded rows in an advertising newsletter, the
  fact line of the send dialog, a sent row that still says «Werbung an Kunden».
- **The gate — `Mail\Exclusions::apply()`:** `RANK`, `NEEDS`, `NO_CONSENT`, `NO_CUSTOMER` and the
  basis logic go. After the suppression look-up: `statesOf()` of the candidates' addresses; no
  row → `NO_RECORD = 'kein Marketing-Datensatz'`; a `marketing` newsletter (`getKind()`):
  `never_asked` → `NOT_ASKED = 'Werbung nicht eingeschaltet'`, `unsubscribed` → the existing
  `UNSUBSCRIBED`. Order: source's reason → manual → suppression → record. The render re-check
  (`suppressionReasons()`) is unchanged.
- **Two Arten:** `NewsletterView::SELECTABLE_BASES = [opt_in, service]`; `BASES` keeps `customer`
  so stored rows load; every WRITE (`Newsletter::__construct()`, `setBasis()`, `changeSource()`,
  `Newsletters::draft()`, a copy of a sent `customer` newsletter) stores `opt_in` for
  `customer`; `NewsletterListing::BASIS_LABELS` keeps the label for history.
- **One list:** `Source\SubscriberSource` — label «Marketing-Datensätze», every record (new
  `NewsletterSubscriberRepository::allRows()`), reference `''`, `kind()` marketing, values
  `briefanrede` and `vorname` (Q2: the column `first_name` exists and is filled since stage 3; here
  the placeholder, the import's «Vorname», the record's window); filters «Rolle»
  / «Gruppe» per Q1 (`ChecksParameters`, the rule «a deleted group is refused», the selection
  logic moved from `ContactSource` into `ContactAddresses`); Q6 as decided.
  `Source\ContactSource`, `Source\MemberSource` and their `newsletterSources` entries are
  removed; `Usage\NewsletterContactUsage` keeps working with the reference string `contact:<id>`
  as a local constant; composer `suggest` texts and the README reworded.
- **Carry-over of consents recorded on contacts (decision 19):** `MarketingAddress` gains
  `consentSource = ''` and `?consentAt = null`; `ContactAddresses` fills them from
  `activeMailRows()`; `reconcile()` creates such an address as `active`, and turns its
  `never_asked` record into `active`, with that origin and time — never when the address carries
  a «no». Marked for removal with the columns (Q10).
- **Migration** (data only, safe for both releases — both know `subscribers` and `opt_in`):
  `UPDATE newsletter SET basis = 'opt_in' WHERE basis = 'customer' AND state = 'draft'`; for
  drafts (templates included) of `source_key = 'contacts'`: their `newsletter_exclusion` rows
  get the reference `''` (`UPDATE IGNORE`, then the remaining `contact:%` rows of those drafts
  are deleted), then `source_key = 'subscribers'`. Scheduled rows are NOT touched: a scheduled
  newsletter of `contacts` does not start and shows overdue («unknown source») — the deploy
  check list says to take scheduled newsletters back first.
- **module-contact:** the switch «Einwilligung» with «woher» / «am» leaves
  `_contactFields.tpl.php`, `Ui\ContactForm`, `Ui\ContactControllerTrait`, `ContactValidator`,
  `ContactService::applyConsentRule()`; columns, accessors and the two columns in
  `activeMailRows()` stay, marked deprecated; `list.help.tpl.php` corrected.
- **Contract v1.2** (§4): README, the docblocks of `RecipientSource` / `RecipientCandidate`; the
  consuming project informed BEFORE the deploy.
- **Checks** — `tests/module-newsletter.php`: Q rewritten (no record / never asked / no / yes ×
  two Arten; the order of the reasons; a stored `customer` row needs the yes), a project-style
  source with two candidates on one address and one on an address without a record, the one
  list and its filters, the carry-over (a consent → yes; with a «no» on the list → no; an
  answered record untouched), the migration mappings, `draft()` with `customer`, a copy of a
  sent `customer` newsletter, a scheduled `contacts` newsletter does not start; sections O and Z
  removed or rewritten. `tests/module-contact.php`: the dialog without the switch, the service
  still accepts the deprecated fields. `tests/module-newsletter-subscribers.php`.
- **Harnesses to ask for:** `module-newsletter`, `module-newsletter-subscribers`,
  `module-contact`; `module-debtor` and `module-creditor` render the contact dialog — name their
  contact checkpoint when asking (`module-debtor --from=CN`; `module-creditor` has none and runs
  about 24 minutes); before the commit the groups `mail` and `sales` once.
- **Manual check (deploy):** no scheduled newsletter waiting; a contact with and without e-mail;
  a notice and an advertising newsletter to the same list with the reasons in the live list; an
  old draft of «Kontakte»; the contact dialog without the switch.

### Stage 7 — contact dialog, section «Marketing» 

- **Board 3:** what the section shows (address, answer with origin and time), the link into the
  record's window, a contact without e-mail, two contacts with one record, a changed address
  (Q7).
- **Code:** module-contact — registry `contactSections` (class ⇒ interface
  `Sections\ContactSection`: label, rows, optional window address), rendered in the contact
  dialog, documented in contact.md; module-newsletter — `Marketing\ContactMarketingSection`,
  registered under `contactSections`, reconciles before it shows.
- **Harnesses to ask for:** `module-contact`, `module-newsletter`; the contact checkpoints of
  `module-debtor` / `module-creditor` as in stage 6.

**Built 2026-12-17. Settled while building:**

- **What a section answers** is a small object, `Sections\ContactSectionState`: rows, and beside the plan's «rows, optional window
  address» a title and badges — the board draws the address as the card's head and the answer as a badge. No title = plain sentences, no card.
- **The contact id travels in the address** (`&contact=<id>`) of the record's window and of everything opened from it. A question opened
  from that window knows only the window as its origin, not the dialog beneath.
- **The section is replaced like the address cards** (`replaceRow('contactSections', …)`), also after an address was saved in its window.
  A fetch region would have written the address bar and left the page on an error — with the typed input.
- **A failure never keeps the contact closed:** a section that throws says «Kann im Moment nicht angezeigt werden.», a reconciliation that
  fails leaves the last state with «Abgleich mit den Kontakten fehlgeschlagen — letzter Stand.», a broken registry is a message. Not on the board.
- **The fresh section goes only to a user who may open the contact dialog:** the newsletter's role (`EDITOR`) is below the contacts' (`ADMIN`).
- **The origin reads as in the list of stage 5:** a «no» from a mail is «Newsletter «…»»; the board wrote «Abmeldelink · Newsletter «…»».
- **«Gilt auch für»** names ACTIVE contacts only, as the contact list writes them (last name first; the board: first name first), at most five, then «und n weitere».
- **A long address breaks inside the card** (one SCSS rule for a card title beside its action); the board had only short ones.
- **The cost:** opening the dialog of a contact runs the reconciliation (4 reads when nothing changed) and two more contact queries.
- No migration. The dialogs of `module-debtor`, `module-creditor` and `module-order` render the shared partials, not this dialog.

### Stage 8 — docs and release

- `docs/topics/newsletter.md` (mental model, flow, screens, rules — «re-admit» among them — and
  the pending items this plan closes), `contact.md` (the consent section replaced, the
  deprecated columns, the new seam), `member.md`, the `see also` lines of `debtor.md` /
  `creditor.md`; an addendum line in ADR-062 pointing to ADR-063; ADR-063 status; `CHANGELOG.md`
  with an upgrade note (the gate, the dropped Art, the deprecated contact fields, the dropped
  sources, contract v1.2); `npm run docs:check`.
- Harnesses: none beyond what the stages ran.

## 6. Not in this plan

- **Sign-up with confirmation and the hand-over registry** — ADR-064 and its own plan, after
  ADR-063 is approved: interim storage of the request, the confirmation link with expiry, the
  operator's own release when the click is missed, two requests of one person shortly after each
  other, the default hand-over (`MarketingRecords::consentByPerson()`) and a project's own.
- Dropping the contact's consent columns and accessors (Q10).
- Records for member accounts (Q9), a filter by interest, a history of answers, an event for a
  yes, a confirmation mail after a yes, periodicity or dates evaluated by the framework, moving
  an answer with a changed address (Q7).
- Renaming the table or the entity.

## 7. Check at build

- **Cost of `reconcile()`**, the first call, the collation and concurrent processes — answered in
  stage 3: measured there, harness checks MR11 (accents), MR12, MR15 to MR16a (writes in between,
  real processes).
- **Open: the cost on the installation's host.** The numbers of stage 3 are the maintainer's
  machine; a shared host is slower. Above about 100 ms per call → once per request, not per list.

Not verified by running:

- The retention job and the frozen recipient rows are not touched by any stage.

Verified at stage 6: templates (`is_template = 1`) are rows in state `draft`; the migration moves them
(harness A19).
