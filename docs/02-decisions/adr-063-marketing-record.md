# ADR-063 — The marketing record: one row per e-mail address decides what the newsletter may send

**Status:** `[APPROVED]` — built 2026-12-17 (stages 1–8 of the build plan); owner decisions of 2026-12-17 (the «Decided by the owner» list below),
worked out and reviewed against the code the same day; the owner's questions Q1–Q3 and Q5–Q9 of the
build plan, §3, answered the same day, all as recommended, marked **(owner, Qn)** here. Still open:
Q4 and Q10 (the recommendation is built) and Q11. Points marked **(settled here)** are technical
choices of this record. What differs from the text while building stands in the build plan, stage by
stage; this record and [`newsletter.md`](../topics/newsletter.md) describe the code.
**Date:** 2026-12-17
**Topic:** [`newsletter.md`](../topics/newsletter.md), [`contact.md`](../topics/contact.md).
**Builds on / changes:** [ADR-062](adr-062-newsletter-module.md) (the newsletter module — what is
superseded is listed under «What of ADR-062 is superseded»).
**Build plan:** [`marketing-record-bauplan.md`](../03-development/marketing-record-bauplan.md).

---

## Context

ADR-062 lets a newsletter take its recipients from several sources, and each source proves a
«basis» per person. Checked in the code on 2026-12-17:

- Three built-in sources (`newsletterSources`): `subscribers` (`Source\SubscriberSource`, the
  `active` rows of `newsletter_subscriber`, basis `opt_in`), `contacts` (`Source\ContactSource`:
  filters «Rolle» and «Gruppe», address chain `newsletter` → `main` → `contact.email`, basis from
  `contact.newsletter_consent_source` or from a role with `provesCustomer()`), `members`
  (`Source\MemberSource`, basis `none`).
- Three Arten per newsletter (`newsletter.basis`: `opt_in`, `customer`, `service`) and one rank
  comparison in `Mail\Exclusions::apply()`.
- A consent lives in THREE places: the subscriber row (`state`, `consent_source`, `consent_at`),
  the contact (`newsletter_consent_source`, `newsletter_consent_at`), and — as its refusal — the
  suppression list (`newsletter_suppression`: `reason` plus the flag `unsubscribed`). They do not
  agree: an unsubscribe (`Unsubscribe\Unsubscriptions`, `SubscriberList::unsubscribe()`) writes
  the suppression row and an `active` subscriber row and leaves the contact's consent standing.
  The suppression list hides the disagreement at send time; the contact dialog keeps showing a
  consent the person withdrew.
- «Werbung an Kunden» (`customer`) sends advertising without any answer of the person.
- A person cannot switch advertising on: there is no sign-up, and nothing lifts an unsubscribe
  (newsletter.md, rule «re-admit»).
- The screen Newsletter › Abonnenten lists `active` rows only (the repository's `search()`); an
  unsubscribed address is visible on the tab «Sperrliste» only.

**Decided by the owner (2026-12-17):**

- Today's subscriber (`newsletter_subscriber`) IS the marketing record; one per e-mail address;
  it gains fields.
- Every contact with an e-mail address gets one automatically, state «never asked»; without an
  e-mail address none; two contacts with the same address share one. The contact carries it like
  an address.
- Fields: e-mail, advertising yes / no / never asked (with origin and time), periodicity, dates
  (one or more, each with a label), kinds of interest (several), and as today name, language,
  letter salutation.
- The newsletter takes its addresses from marketing records only — no longer from contacts and
  member accounts. Without a record it sends nothing, neither advertising nor a notice
  («Mitteilung»). Advertising strictly only with a yes. Notices also go to «no» and «never
  asked». A «no» does not delete the record.
- The Art «Werbung an Kunden» is dropped. Customers are asked through a notice and switch
  advertising on themselves (link in the mail, a page with a button; yes or no only).
- The contact's own consent field goes away.
- An unsubscribed address may sign up again through the public form, effective only with the
  click on the confirmation link; «undeliverable» stays blocked.
- The project defines the list of interests and the date labels, evaluates periodicity, dates
  and interests, decides whether a record is mandatory (and checks that itself), and may extend
  the page. The framework stores and passes on; only yes / no is enforced by the framework.
- Invoices, dunning, confirmations and login mails are not affected (they do not go through the
  newsletter).
- No data migration concern: the newsletter is in use on the owner's own installation only.

## Decision

### The record

1. **`newsletter_subscriber` is the marketing record** — one row per e-mail address (the unique
   index exists). Table and entity keep their names **(settled here)**: `next` and `current`
   share the database, a rename is not expand-only. Docs, screens and new code say «marketing
   record» / «Marketing-Datensatz»; the service is `Marketing\MarketingRecords`.
2. **The advertising answer is the column `state` with a third value (settled here):** `active`
   = yes, `unsubscribed` = no, new `never_asked`. Existing rows keep their meaning. No second
   column: an older release on the shared database takes only `active` rows as recipients
   (`NewsletterSubscriberRepository::activeRows()`), so a `never_asked` row is no recipient for
   it. Origin and time: a yes keeps `consent_source` / `consent_at` (as today), a no keeps
   `unsubscribed_at` plus a new `refused_source`. The record shows the last yes AND the last no;
   there is no history table.
3. **New fields, stored only:** `periodicity` (one key), dates (child table
   `newsletter_subscriber_date`: record, label key, date — one date per label) and interests
   (child table `newsletter_subscriber_interest`: record, interest key). Child tables, not JSON
   **(settled here)**: a project evaluates them with a query («every record with the date
   `birthday` today»). The framework never excludes anyone by these fields.
4. **The project defines the lists** in two registries of module-newsletter, each a config key
   plus the extension file `App/Config/<key>Config.inc.php` (the pattern of `newsletterLinks`):
   `marketingInterests` and `marketingDateLabels`, each key ⇒ German label. The framework ships
   both EMPTY; an empty list hides its field. A stored key that is no longer in the list is kept
   and shown as «— nicht mehr vorhanden —». The list of periodicities is
   the project's as well: `marketingPeriodicities` **(owner, Q8)**.

### Who gets a record

5. **Records are created by reconciliation, not by a hook in module-contact (settled here).**
   module-contact knows no other module and has no «contact saved» seam (its seams are
   `contactRoles`, `contactUsage`, `contactColumns`); the newsletter module is optional. So the
   newsletter module asks: a registry `marketingAddresses` lists classes implementing
   `Marketing\AddressProvider` (`addresses()`: e-mail, name, language, letter salutation).
   `MarketingRecords::reconcile()` creates a `never_asked` record for every provided address
   that has none; name, language and salutation are copied ONCE — afterwards the record is its
   own data, like an address of a contact.
6. **The guarantee: reconciliation runs inside the one computation of a recipient list.**
   `Mail\LiveList::candidates()` is the single path behind the live list of a draft, its counts,
   the preview, the test mail AND the freeze (a send now and a scheduled send alike). It
   reconciles first, then asks the source. A contact created a second before a send is therefore
   in the list; a reconciliation that fails stops the computation («Empfängerliste konnte nicht
   berechnet werden»), it never sends a shorter list. The screens that show records reconcile
   when they open. No job pass is needed. It is idempotent; its reads are the two contact
   queries `ContactSource` makes today plus the record look-up, writes only for what changed.
   Two processes at once are settled by the unique index (the second insert is a no-op).
7. **The built-in provider is `Marketing\ContactAddresses`** (optional, the
   `Source\OptionalSource::available()` pattern): every ACTIVE contact, its marketing address =
   today's chain (first link of type `newsletter` with an e-mail → first of type `main` →
   `contact.email`). ONE address per contact; two contacts with one address give one record (the
   lowest contact id names it). This covers, without code in module-contact: the contacts that
   exist when the module is installed, a contact created by any code path, and a changed e-mail
   address — the new address gets its own `never_asked` record.
8. **A `never_asked` record exists exactly while a provider lists its address (settled here).**
   The contact is deleted or deactivated, or its e-mail changes: the next reconciliation removes
   the unanswered record of the old address. A record with a yes or a no is the person's answer:
   it is never removed or moved by reconciliation. A yes stays valid after its contact was
   deleted or deactivated, until the address is unsubscribed **(owner, Q6)**; an answer does not
   follow a changed e-mail address, it stays on the old one **(owner, Q7)**.
9. **Member accounts get no record automatically** — the owner decided contacts only
   **(owner, Q9**; a provider is one class, should a project ask).

### What the newsletter may send

10. **No record, no mail — for every source.** `Mail\Exclusions::apply()` looks up the record of
    every candidate by its address. One reason per candidate, in this order: the source's own
    reason → manual exclusion → suppression list (as today) → «kein Marketing-Datensatz» → for
    advertising: «Werbung nicht eingeschaltet» (`never_asked`) / «abgemeldet» (`no`). The
    candidate stays visible with its reason, as today.
11. **Two Arten:** «Werbung» (`opt_in`) reaches only records with a yes; «Mitteilung (keine
    Werbung)» (`service`) reaches every record. `customer` is no longer offered; a stored row
    with `customer` is advertising (its `kind` is `marketing`) and needs the yes.
12. **The record proves, not the source.** `RecipientCandidate::$basis` is ignored (the argument
    stays, deprecated); `RecipientSource::kind()` keeps its one job, the Art of a new draft.
13. **One built-in recipient list «Marketing-Datensätze»** (key `subscribers`, kept so stored
    newsletters keep resolving): every record, with name, language and `{briefanrede}` from the
    record — never from the contact. `Source\ContactSource` and `Source\MemberSource` are
    removed. «Rolle» and «Gruppe» stay as FILTERS of this list **(owner, Q1)**; the record gains a
    first name so that `{vorname}` keeps working **(owner, Q2)**.
14. **The source seam stays** (`newsletterSources`, `RecipientSource`, dedupe by e-mail +
    reference). A project source still decides WHO and how often — several mails to one address,
    each with its own link — and the gate (10) applies to each candidate by its address: all
    candidates of one address pass or fail together. A project whose source uses addresses that
    are not a contact's marketing address (decision 7) registers a provider. This is where «the
    project decides whether a record is mandatory» lives: the framework never refuses to save a
    contact or a contract for a missing record.

### One answer, two stores

15. **The suppression list by address stays, and a «no» in either store is a no (settled here;
    the alternative is open Q4).** `undeliverable` keeps every mail away, `unsubscribed` every
    advertising mail; re-checked at render; queued mail withdrawn; the retry veto — all unchanged
    (ADR-062 decision 13 with addenda 2026-12-05 (3) and 2026-12-12). It is the veto that
    outlives a deleted record. Advertising needs BOTH: the record's yes and no «no» on the list.
    They cannot drift apart for long: every reconciliation sets a record whose address carries a
    «no» on the list (`reason` `unsubscribed` or the flag `unsubscribed`) to `unsubscribed` with
    the list's origin, and a new record of such an address starts as «no». The operator sees ONE
    answer per record, computed by one method.
16. **One writer:** every yes and every no goes through `MarketingRecords`.
    - A **no** (unsubscribe link, one-click, the page of decision 17, «Abmelden …» in the backend)
      sets the record to `unsubscribed` with origin and time and writes the suppression row in
      the same unit of work, then withdraws queued advertising mail — today's flow, in one place.
    - A **yes by the person** (the page of decision 17, later the confirmed sign-up) sets `active`
      with origin and time and removes an `unsubscribed` suppression row. An `undeliverable`
      address stays blocked and gets no yes.
    - A **yes recorded by the operator** (manual entry, import) needs an origin, never overrides
      a «no» and never touches the suppression list — today's rule, which stays
      **(owner, Q3)**.

### The person's page

17. **The person switches advertising on or off on a page of the framework:** `GET
    /mail-einstellungen/<token>` (`#[Stateless]`: shows the masked address, the current answer and two
    buttons, changes nothing — a mail scanner that follows the link starts nothing) and `POST
    /mail-einstellungen/bestaetigen/<token>` (`#[CapabilityPost]`, body field `answer` = `yes` | `no`; any
    other body writes nothing) — the pair of the unsubscribe page (ADR-062 decision 10).
    - The token is a derived recipient token with its own purpose `advertising`: an unsubscribe
      token (it also travels in the `List-Unsubscribe` header) and a project's link token cannot
      switch advertising on.
    - A **no** is accepted as long as the recipient row exists. A **yes** only while the
      newsletter's links are open (`RecipientAccess::mayChange()`: not closed, `links_until` not
      passed, no test link) and within 60 days after the send started **(owner, Q5)**.
    - A forwarded mail lets its reader answer for the address, as with the unsubscribe link. The
      page names the (masked) address; the yes is stored with origin `newsletter:<id>` and time;
      every advertising mail carries the unsubscribe link. No confirmation mail, as the
      owner decided for the sign-up button on 2026-12-09.
    - A yes on this page lifts an earlier unsubscribe, as on the sign-up form **(owner, Q5)**.
    - The operator places the link as the target «Werbung ein- / ausschalten» of a button or
      image block — no new block.
    - **Address changed by the owner 2026-12-17**, before anything shipped: it was decided as «werbung»,
      now `/mail-einstellungen/` — a project may call its advertising something else.
18. **A project extends the page** by its own wording — it declares only the sentences that differ
    (`advertisingTexts`, owner 2026-12-17) —, by overriding its template (layout) or by its own
    recipient-link page (`newsletterLinks`) that calls `MarketingRecords` — for example to ask
    the interests with the yes. The framework's page knows yes and no only.

### The contact

19. **The contact shows its record, it does not store a consent.** The switch «Einwilligung»
    with «woher» / «am» leaves the contact dialog in the same commit that stops reading it (the
    gate). `contact.newsletter_consent_source` / `_at` and their accessors stay as deprecated,
    unread columns — a release never drops what the running release reads (ADR-039 decision
    14); when they are dropped is **open (Q10)**. A consent recorded there is carried over by
    reconciliation: a record that is still `never_asked` becomes a yes with that origin and
    time, never over a «no».
20. **The dialog section is a new seam of module-contact (settled here):** a registry
    `contactSections`, rendered by module-contact, filled by module-newsletter — module-contact
    still names no module. The record itself is edited in the newsletter module's own window. A
    board comes first (Rule 8).

### Sign-up and hand-over

21. **Not in this record — a separate ADR-064 (settled here).** Interim storage of a request, the
    confirmation link with expiry and the registry of hand-overs are a building block beside
    `Z77\Shared\Forms\PublicFormHandler`. This record fixes only what the default hand-over
    does: `MarketingRecords` «yes by the person» (decision 16). ADR-064 is written after this
    one is approved.

## What of ADR-062 is superseded

| ADR-062 | State under this record |
|---|---|
| Decision 13 with addendum 2026-12-05 (3) point 1 (suppression by address, the flag `unsubscribed`) | **Stays.** One change: «taken back only by the recipient, with a new sign-up» now exists — the later sign-up lifts it, and so does the page of decision 17 (Q5) |
| Addendum 2026-12-12 (withdraw queued mail, retry veto) | **Stays** unchanged |
| Decision 14 S5 (paste / CSV import with consent source and time) | **Stays** as «yes recorded by the operator» (Q3) |
| The four seams, `RecipientCandidate` dedupe key, decisions 1–12, 15 | **Stay** |
| Addendum 2026-12-06 (2) point 1 — three Arten | **Superseded:** two Arten, `customer` dropped |
| Addendum 2026-12-06 (2) point 3 — the candidate carries its basis, the rank rule | **Superseded:** the record decides (decisions 10–12) |
| Addendum 2026-12-06 (2) point 4, last sentence — «a later consent does not lift it» | **Superseded** for a yes by the person; still true for a yes recorded by the operator |
| Addendum 2026-12-06 (2) point 7 — contract v1.1 | **Changed:** `$basis` of a candidate ignored; `draft()` reads `customer` as `opt_in` |
| Addendum 2026-12-06 (2) point 9, R5 (two contacts, one address) | **Superseded** by one record per address |
| Addendum 2026-12-07 — source «Kontakte» (basis per contact, `provesCustomer()`) | **Superseded.** The address chain lives on in `ContactAddresses`; `ListsContacts::provesCustomer()` stays in the interface, unread |
| Addendum 2026-12-07 (2) — source «Members» | **Superseded** (removed) |
| Addendum 2026-12-08 — parameter «Gruppe» of «Kontakte» | **Moves** to the one list as a filter (Q1), with its rule «a deleted group is refused, never widened» |
| newsletter.md `## pending` «Sign-up button `/anmelden/<token>`» (consent set on the contact) | **Replaced** by decision 17; its point (a) is answered by Q5, its point (b) is Q11 |

## Reasoning

- **One place for one answer.** Three stores of a consent that an unsubscribe updates only in
  part is the defect; the record per address is where the person's answer already ends up today
  for subscribers. Extending it costs one state value and one column.
- **Strict yes.** «Customer» as a basis let the operator's bookkeeping answer for the person. A
  yes the person gave by a click is provable (origin, time) and the same rule for everyone.
- **Reconciliation instead of a hook.** A hook would be a new seam in module-contact that every
  writer of a contact must pass and that does nothing for the contacts already there.
  Reconciling inside the list computation needs no cooperation and cannot be forgotten: there is
  no other way to a frozen list.
- **The suppression list stays** because it remembers a «no» after the record is deleted, and
  three readers depend on it (render re-check, withdrawal, retry veto). The price is a second
  store of the «no»; the rule «a no in either store is a no» plus the alignment in every
  reconciliation keeps the two from contradicting each other in what is sent and in what the
  operator sees.
- **Sources stay as selection.** «Who gets this mail, how often, with which personal link» is a
  project's domain; «may this address get it» is the framework's.
- **An own token purpose for the page.** A consent is the sensitive act; the link that grants it
  must not be derivable from a link that travels elsewhere (the header, a project page's URL).

## Consequences

- **Behaviour change for a project source (contract v1.2):** a candidate whose address has no
  record is excluded. The consuming project must be told before that stage ships.
- A notice reaches people who said no to advertising — intended. Whether a mail is a notice stays
  the operator's judgement (ADR-062 R4); the help says so.
- Name, language and salutation of a record are copied once and then maintained on the record; a
  contact renamed later does not rename the record. This is what «like an address» means.
- A changed e-mail address of a contact starts as «never asked»; a yes given for the old address
  keeps sending to the old address until someone unsubscribes it (Q7).
- Dates, interests and periodicity set on an unanswered record go with it when its contact is
  deleted, deactivated or gets another address.
- Stored newsletters: a draft with `customer` becomes `opt_in`; a sent row keeps `customer` as
  history, readable, not selectable. A draft of the source `contacts` becomes one of
  `subscribers`; a scheduled one is NOT converted and does not start (unknown source, shown
  overdue). A draft of `members` shows «unknown source» until the operator picks the list.
- Records multiply: every contact with an address is a row. The list needs a filter by answer
  and the screen a new name — both on the board.
- module-contact gains a seam (`contactSections`) and loses a switch; module-debtor and
  module-creditor are untouched.
- Data: expand-only in module-newsletter (one state value, two columns, two tables). The contact
  columns are not dropped in the same release.
- While an older release still runs on the shared database, its import does not know
  `never_asked`: an import that contains such an address is refused there (nothing written).
- Done with stage 8 (2026-12-18): the line «Changed by» in ADR-062 points here; newsletter.md, contact.md,
  member.md and the see-also lines of debtor.md / creditor.md follow the code.

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| A source «Alle mit Einwilligung» that merges contacts and subscribers | Keeps three stores of the consent and their disagreement; replaced by the owner's decision |
| A new table `marketing_record`, `newsletter_subscriber` migrated into it | Not expand-only on a shared database; the table is the record already |
| A separate column `advertising` beside `state` | Two columns for one fact to keep in step; an older release reads `state` |
| A «contact saved» hook in module-contact that creates the record | A new seam every writer must pass; does nothing for existing contacts |
| Reconciliation in the job every minute | Leaves a gap between a new contact and the next pass, and costs a full comparison 1 440 times a day for nothing; inside the list computation there is no gap |
| A marker on the record for «created automatically» | Not needed: only a provider creates a `never_asked` record, so «unanswered and no longer provided» is enough to remove it |
| A record for every e-mail address of a contact (invoice, delivery …) | Rows nobody would ever mail; «like an address» means one marketing address |
| Interests and dates as JSON columns | Not searchable by a project's query |
| The page as an ordinary recipient link with the shared `link` token | A project page's URL, passed on, would also open the consent page |
| A built-in block «Werbung einschalten» | The button block already has the target select |
| A filter by interest on the built-in list | The owner decided the framework only stores; a project writes its source |
| Sign-up and hand-over inside this record | A separate building block; it needs the record decided first |
