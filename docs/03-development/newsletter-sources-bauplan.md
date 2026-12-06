# Newsletter — the consent basis per newsletter, sources «Kontakte» and «Members», a columns block — build plan

**Status:** `[PLAN]` — 2026-12-06, from the owner's discussion the same day (main session);
critically reviewed against the code the same day (§7). Stage 5 built 2026-12-06 (the link
hangs on the picture, without one on the heading; a new block starts with no rows — two clicks on
«+ Eintrag», pre-filled rows would change the shared block editor: owner's call, later). The owner questions in
§3 are decided (Q1–Q5, Q7, Q8 on 2026-12-06; Q2, Q7 and Q8 against the recommendation — they
change §4 and stages 1–3, see the question; Q6 later, no blocker). Stage 1 waits only for the
consuming project's answers (§4.4)., Q1 and Q2 block stage 2, Q4 blocks stage 3, Q3 blocks
stage 4. Stage 5 (the columns block) depends on no question and can be built first or in parallel.
Follows ADR-062 (module `z77/module-newsletter`, stages 0–5 built 2026-12-04..05,
`newsletter-bauplan.md`; its stage 6 — topic doc and release — is still open).
**Date:** 2026-12-06

## 0. Target (owner 2026-12-06)

A newsletter can be sent to customers, contacts, creditors, members or subscribers — the framework
offers every source. It has standard building blocks for heading, text, image, columns and the
company frame (logo on top, footer at the bottom — both from the layout). It works as soon as the
needed modules are installed and the e-mail addresses are recorded. Example: in the demo
installation demo.order-concept.ch anyone can write and send a newsletter; there it is set up so
that every mail reaches only the operator's own address (the mail redirect, mail.md «mail
redirect»).

Gaps against this target: the sources for contacts (customers = debtors, creditors) and members
(stages 1–4 below), a columns block (stage 5). Logo and footer exist (layout `emails/newsletter`:
the e-mail logo, the E-Mail-Standard's company foot). The demo installation's setup (install the
module, switch the redirect on) is that project's step, not framework code.

What the target does NOT reach with this plan (stated so nobody expects it): members and creditors
have no consent record and no customer relationship, so they can receive a `service` newsletter
only (members: unless Q3 decides otherwise); advertising to them needs a consent that this plan
records for contacts only.

## 1. Why

A newsletter can go to subscribers, contacts or members. Today (checked in the code):

- the only built-in source is `subscribers` (`Source\SubscriberSource`: e-mail, name, language,
  consent source and time — no topic, no link to a contact or member);
- the KIND of a newsletter (`marketing` | `service`) is fixed in the SOURCE class
  (`RecipientSource::kind()`, ADR-062 decision 13) and stamped on the row (`newsletter.kind`) at
  `new Newsletter(...)`, `changeSource()` and the copy; the operator cannot choose it;
- a source «Kontakte» was deferred (ADR-062 decision 14, S4 «later»); none exists for members;
- a contact has no consent record; the address type `newsletter` (contact.md, seed since
  2026-10-22 — NEW installations only, CONTACT-SEED-001) exists but nothing reads it;
- `ContactRoleInterface` answers per contact only (`state(Contact)`, several queries each) — there
  is NO way to ask «which contacts hold this role» in one query;
- members are FILE entities (`framework/member/accounts.json`): e-mail, first / last name,
  `state`, `roles` (AuthRole values), `language` (nullable), `origin`, the terms version. No
  salutation, no newsletter consent, no «area»; tenant / membership data is the project's
  (ADR-038).

The owner wants newsletters to members, contacts and subscriptions, the basis chosen per
newsletter, and the newsletter deciding which recipients it accepts.

## 2. Decisions from the discussion (owner 2026-12-06)

- **D1 — the newsletter chooses its basis**, one of three (Swiss UWG Art. 3 para. 1 lit. o, DSG):
  - `opt_in` — «Werbung mit Einwilligung»: advertising to anyone who explicitly agreed;
  - `customer` — «Werbung an Kunden»: advertising for the operator's OWN SIMILAR goods or services
    to an existing customer whose address came from a sale, allowed without opt-in when every
    mail offers the refusal (the unsubscribe link);
  - `service` — «Mitteilung (keine Werbung)»: no consent needed (holidays, changed terms, a
    delivery date).
- **D2 — every recipient carries its basis.** A source delivers each candidate with the basis it
  can prove (`opt_in`, `customer` or `none`). The newsletter accepts a candidate whose basis covers
  its own:

  | newsletter ↓ / candidate → | `opt_in` | `customer` | `none` |
  |---|---|---|---|
  | `opt_in` | yes | «keine Einwilligung» | «keine Einwilligung» |
  | `customer` | yes | yes | «keine Kundenbeziehung» |
  | `service` | yes | yes | yes |

  A candidate that does not fit stays in the live list as excluded with its reason — the same
  mechanism as today's exclusions.
- **D3 — a flag per recipient, not per source**: in one source (e.g. contacts) one person agreed
  and another did not.
- **Example** (contacts): Muster AG is a customer (Q2) → `customer`; Frau Meier's consent is
  recorded on her contact → `opt_in`. An `opt_in` newsletter reaches Frau Meier, a `customer`
  newsletter both, a `service` newsletter all active contacts with an e-mail address.

This reverses ADR-062 decision 13 in part (the kind moves from the source to the newsletter) —
an addendum to ADR-062 records it at stage 1.

### Refinements from the review (binding for the builder unless the owner decides otherwise)

- **R1 — one stored value, one derived.** The newsletter stores `basis`; `kind` stays as a column
  and as `NewsletterView::$kind`, always DERIVED on write: `opt_in` → `marketing`, `customer` →
  `marketing`, `service` → `service`. Nothing reads `kind` for a decision any more.
- **R2 — precedence of the exclusion reasons** in `Mail\Exclusions::apply()`: the source's own
  reason → manual exclusion → suppression list → basis. One reason per candidate, as today.
- **R3 — the candidate's basis is frozen with the recipient** (`newsletter_recipient.basis`):
  what the send relied on for THIS person stays provable after the contact changed (until the
  row is anonymised, decision 15). The basis is NOT re-checked after the freeze — only the
  suppression list is, as today (`queueChunk()`); «Erneut senden» / «Versand fortsetzen» use the
  frozen row.
- **R4 — the legal texts are the operator's.** The framework offers the three bases, the wording
  and the records; whether a text is advertising is the operator's judgement. The help says so;
  the wording of the three labels, the two reasons and the foot lines is checked ONCE by the
  owner (and, his call, by a lawyer) before stage 1 ships.
- **R5 — one mail per address from the contact source.** Two contacts sharing one e-mail address
  (a company and its contact person) are ONE recipient: the source keeps the candidate with the
  strongest basis (`opt_in` > `customer` > `none`), then the lowest contact id. (The framework's
  dedupe key e-mail + reference would send two mails; the unsubscribe is per address anyway.)

## 3. Open questions (owner)

Each question: what is asked · recommendation · consequence. **[BLOCKER n]** = must be answered
before stage n.

- **Q1 — where a contact's opt-in lives. [DECIDED 2026-12-06: on the contact, as recommended]** On the contact (two fields: consent source
  and time) or on the address link of type «Newsletter»?
  *Recommendation: on the contact* — consent belongs to the person; a contact without a
  newsletter address can agree too.
  *Consequence:* module-contact gains two columns that name the newsletter CONCEPT (not the
  module); one consent per contact, no history — a changed or cleared consent overwrites the old
  proof (the frozen recipient row R3 keeps it per send).
- **Q2 — DECIDED 2026-12-06 (owner), AGAINST the recommendation below:** an ACTIVE debtor
  profile OR an active creditor profile makes the contact `customer`; no booked invoice needed
  (an offer may exist, the invoice comes later). No special rule for creditors — «it only makes
  it complicated». The legal concern (UWG lit. o speaks of a sale; a creditor is a supplier) was
  raised in the discussion and stays the operator's judgement (R4). Consequence for the builder:
  `ProvesCustomers::customerContactIds()` = the active profiles, implemented by BOTH
  `DebtorContactRole` and `CreditorContactRole` — one query each, no invoice join. Original
  question kept for the record:
- **Q2 — what makes a contact a «customer». [superseded]** Is an active debtor profile enough, or
  must there be at least one booked invoice?
  *Recommendation: active debtor profile AND at least one booked invoice.* UWG lit. o speaks of
  an address received «beim Verkauf»; a debtor profile is opened by a switch in the contact
  editor or by a first draft, without any sale.
  *Consequence:* one grouped query in module-debtor; a contact made a debtor for an offer only is
  not a customer. With «profile is enough»: simpler, but advertising reaches contacts that never
  bought. Creditors are never customers (they are suppliers): `none` unless opt-in.
- **Q3 — members. [DECIDED 2026-12-06: `none` by default, the config switch, as recommended]** Which basis does an active member account carry?
  *Recommendation: `none`* — a member source serves `service` newsletters only in this plan; a
  config switch `memberSource.basis` (`none` | `customer`, default `none`, module-newsletter
  config) lets a project whose members ARE its paying customers set `customer`.
  *Consequence:* no advertising to members by default. A consent checkbox at registration
  (→ `opt_in`) is its own plan (§6).
- **Q4 — where the two new sources live. [DECIDED 2026-12-06: in module-newsletter, as
  recommended]** In module-newsletter (optional, guarded),
  or in module-contact / module-member?
  *Recommendation: in module-newsletter* (`Source\ContactSource`, `Source\MemberSource`), each
  with a static `available()`; `RecipientSources` skips a source that is not available.
  module-contact and module-member never depend on module-newsletter; module-newsletter gains
  `suggest` entries, no `require`.
  *Consequence:* the read API a source needs (stage 2) is public API of module-contact from then
  on. Mechanism and why not `class_exists` in the config: §4.3.
- **Q5 — unsubscribe. [DECIDED 2026-12-06: yes, as recommended]** Does an unsubscribe keep
  `customer` newsletters away too?
  *Recommendation: yes* — `unsubscribed` keeps `opt_in` AND `customer` newsletters away (both are
  advertising; the UWG refusal applies to both), never `service`; `undeliverable` keeps every
  newsletter away (as today); `List-Unsubscribe` and the foot link on `opt_in` and `customer`
  mails, none on `service`.
  *Consequence:* ONE refusal per address for all advertising — no «only this list». A person who
  unsubscribed cannot be taken back by the operator (addendum (3) point 1: only by a new sign-up,
  which does not exist yet, §6) — a later consent recorded on the contact does NOT lift it; the
  live list shows «abgemeldet».
- **Q6 — topics for subscribers** («Abonnent für Produkt X / Thema Y»): not part of this plan —
  a subscriber has no topic today. *Recommendation:* decide separately, after the first real use
  of the contact source. No blocker.
- **Q7 — DECIDED 2026-12-06 (owner), AGAINST the recommendation below:** the newsletter always
  states what it is — one of the three bases — on EVERY source; the source never restricts the
  choice, it only reports per candidate what it can prove (`opt_in` | `customer` | `none`). Why:
  whether a mail is advertising depends on its content, not on where the addresses come from.
  The review's bypass does not hold for `subscribers`: `SubscriberSource` delivers ACTIVE rows
  only, an unsubscribed subscriber is not in the list at all. Consequence for the builder:
  `Source\OffersBases` is dropped; the select «Art» shows on every newsletter; a new draft's
  default is the mapping of the source's `kind()`; the consuming project sees the select too
  (default `service`, its behaviour unchanged). Q8 becomes the safeguard for every source.
  Original question and recommendation, kept for the record:
- **Q7 — which sources let the operator choose. [superseded]** (new, from the review) May the
  operator change the basis on EVERY source, or only where the source allows it?
  *Recommendation: only where the source offers it* (optional interface `Source\OffersBases`).
  A v1 source offers exactly the basis of its `kind()`; `subscribers` offers `opt_in` only;
  `contacts` offers all three.
  *Consequence:* the select «Art» appears only for a source with more than one basis. Without
  this rule an operator could set a subscriber newsletter to «Mitteilung» and mail everyone who
  unsubscribed, without an unsubscribe link — the door decision 13 closed. For the consuming
  project nothing changes on the screen.
- **Q8 — DECIDED 2026-12-06 (owner), AGAINST the recommendation below:** no tick. Choosing the
  basis on the newsletter IS the operator's statement; ADR-062 «warnings are shown, not ticked
  off» stands. Consequence for the builder: no checkbox, no `newsletter.sent_by` column; the send
  dialog shows the fact line «Art: …» only. Original question kept for the record:
- **Q8 — the safeguard on «Mitteilung (keine Werbung)». [superseded]** (new, from the review) Must
  the operator tick a confirmation in the send dialog?
  *Recommendation: yes, one required checkbox for `service` on a source that offers more than one
  basis:* «Diese Mitteilung enthält keine Werbung.» — and for `customer`: «Die Mitteilung bewirbt
  nur eigene, ähnliche Angebote.» The click is recorded (who: new column `sent_by`; when:
  `send_started_at` / `scheduled_at`, which exist).
  *Consequence:* deviates from ADR-062 «warnings in the send dialog are shown, not ticked off» —
  an owner decision, so his to change; recorded in the addendum. Without it: one sentence in the
  dialog naming the basis, no tick — less friction, no recorded assertion. A source with one
  fixed basis (the consuming project's) never shows the tick.

## 4. Contract change (consumer: chaesgschichten.ch)

Source contract v1 → v1.1, additive, agreed with the consuming project before stage 1. The
consumer's own source returns `kind()` = `service` and keeps its consent in a field of its own
(`newsletter_consent`, applied through `excludedReason`) — it keeps working UNCHANGED: its
candidates carry no basis → `none`; its newsletters are `service`; `service` takes everyone its
source did not exclude; no select «Art», no tick (Q7, Q8).

### 4.1 Classes

- `RecipientCandidate` gains a LAST constructor argument `public readonly ?string $basis = null`
  (`opt_in` | `customer` | `none`, constants `BASIS_OPT_IN` / `BASIS_CUSTOMER` / `BASIS_NONE`;
  another string → `InvalidArgumentException`). `null` = the source's old `kind()`:
  `marketing` → `opt_in`, `service` → `none`. `Mail\Exclusions::apply()` rebuilds a candidate
  when it adds a reason — it MUST pass `basis` on (today it copies six named arguments).
- New optional interface `Source\OffersBases` — `bases(): list<string>` (non-empty, of `opt_in` |
  `customer` | `service`, the FIRST is the default of a new draft). A source without it offers
  exactly the mapping of its `kind()` (`marketing` → `['opt_in']`, `service` → `['service']`).
  Checked where `kind()` is checked today (`RecipientSources::get()`).
- `RecipientSource::kind()` stays (interface unchanged — a new method would break the v1
  implementer); docblock: deprecated for new sources, removed only in a major version.
- `NewsletterView` gains a LAST constructor argument `?string $basis = null` (`null` → derived
  from `$kind`: `marketing` → `opt_in`, `service` → `service`); `$kind` keeps its two values
  (R1). `RecipientView` gains `basis` the same way if it is built from the frozen row.
- `Newsletters::draft()` gains a LAST argument `?string $basis = null` — `null` = the copied
  newsletter's basis when the source still offers it, else the source's default; a basis the
  source does not offer → `InvalidArgumentException`.
- Internal (`@internal`, no contract): `Exclusions::suppressionReasons(array $emails, string
  $basis)`, `NewsletterSuppression::suppresses(string $basis)`, `Newsletter::__construct()` /
  `changeSource()` take the basis; `Newsletter::getKind()` stays (derived).

### 4.2 Data (expand only — `next` and `current` share the database)

- `newsletter.basis` VARCHAR(12) NOT NULL DEFAULT '' — the migration fills EVERY row
  (`marketing` → `opt_in`, `service` → `service`), drafts, templates, scheduled, sending and sent
  alike. `Newsletter::getBasis()` reads `''` as the mapping of `kind` (a row an older release
  inserted after the migration). `kind` stays NOT NULL and is written with every basis change
  (R1), so an older release and a rollback keep reading a valid row.
- `newsletter_recipient.basis` VARCHAR(12) NOT NULL DEFAULT '' (R3) — `''` on rows frozen before
  v1.1; no backfill, nothing reads it for a decision.
- `newsletter.sent_by` VARCHAR(80) NOT NULL DEFAULT '' — only with Q8 «yes»; written by
  `schedule()` and `claimFreeze()` from a draft (`updated_by` is overwritten by abort / resume).
- A newsletter that is `scheduled` or `sending` at migration time: its basis is the mapping of
  its kind, its frozen rows are untouched, the job's suppression re-check asks with that basis —
  the same answer as before (`marketing` ≙ `opt_in`). No behaviour change in flight.

### 4.3 The optional sources (Q4)

- The config stays a literal: `'newsletterSources' => ['subscribers' => …, 'contacts' =>
  ContactSource::class, 'members' => MemberSource::class]`. NO `class_exists()` in the config —
  `class_exists` is true for a package that is installed but not registered (see
  `BankEntryLinkService`, `LogoDrive::available()`), and the deploy check reads config keys
  without running code.
- New optional interface `Source\OptionalSource` — `public static function available(): bool`
  (`class_exists(<a class of the other package>) && DI::getModuleManager()->getModuleConfig(
  '<key>') !== null`, the `LogoDrive` pattern). `RecipientSources::add()` asks it BEFORE
  `assertInstantiable()` and skips the entry when false. The class file itself loads without the
  other package: `use` and parameter types do not autoload; the other package's classes are
  touched only inside methods.
- A stored `source_key` whose source is not available (the package was removed) is today's
  «unknown source»: blocking in the send dialog, the draft stays editable.
- `composer.json` of module-newsletter: `suggest` `z77/module-contact` («the recipient source
  Kontakte …») and `z77/module-member` («the recipient source Members …») — the convention of
  module-debtor / module-mandator. No `require`.
- The harness runs in the monorepo, where every package exists: the «not available» branch is
  tested with a fake `OptionalSource` class, not by removing a package.

### 4.4 To confirm with the consuming project before stage 1

1. Does it override the layout `emails/newsletter`? (It keeps receiving `$kind`; `$basis` is
   new. An override that prints the marketing line would print «… abonniert haben» on a
   `customer` mail — irrelevant while its only source is `service`.)
2. Does it construct `NewsletterView`, `RecipientCandidate` or `Newsletter` positionally, or call
   an `@internal` class (`Exclusions`, `LiveList`)? New arguments are last and optional.
3. It is told: `basis` exists; its source needs no change; setting `basis` per candidate and
   implementing `OffersBases` is its option later.

## 5. Stages

Every stage: the builder asks before each test run (CLAUDE.md) and reports the manual check list
for the deploy. Release points: **A** = stage 1 (consumer informed, v1.1), **B** = stages 2 + 3,
**C** = stage 4, **D** = stage 5 (independent).

### Stage 1 — the basis per newsletter (module-newsletter) — needs Q5, Q7, Q8

- **Data:** migration per §4.2; entity `Newsletter` (`basis`, `getBasis()`, derived `kind`),
  `NewsletterRecipient` (`basis` from the candidate, resolved — never null in the row).
- **Contract:** §4.1 — `RecipientCandidate::$basis`, `Source\OffersBases`, `NewsletterView`,
  `Newsletters::draft()`; `RecipientSources::get()` validates `bases()`.
- **Rule:** one place answers «does this candidate fit» (D2 table) and «which bases does this
  source offer» — used by `Exclusions::apply()` (reasons «keine Einwilligung», «keine
  Kundenbeziehung», precedence R2), by the live list, the counts and the freeze (all go through
  `LiveList::candidates()` already).
- **Suppression per Q5:** `unsubscribed` keeps `opt_in` and `customer` away, `undeliverable`
  every basis — `Exclusions::suppressionReasons()`, `NewsletterSuppression::suppresses()`, the
  job's re-check in `NewsletterSending::queueChunk()`.
- **Mail:** `NewsletterRenderer` — unsubscribe URLs and `List-Unsubscribe` for `opt_in` and
  `customer` (today: `kind === marketing`, which the derived kind still answers — switch to the
  basis anyway). Layout `emails/newsletter`: new variable `$basis`, `$kind` stays; the foot line
  per basis (neutral, no «Sie» / «du»; wording R4):
  - `opt_in`: as today («Dieser Newsletter geht an alle, die ihn abonniert haben.» + link);
  - `customer`: «Diese Nachricht geht an Kundinnen und Kunden.» + «Keine weiteren Nachrichten
    dieser Art erhalten» (the unsubscribe link);
  - `service`: as today.
- **Drafts:** `NewsletterDrafts` — a new draft takes the source's default basis; `copyOf()` keeps
  the original's basis when the source still offers it (today it re-reads `kind()`);
  `saveRecipients()` takes the posted basis, refuses one the source does not offer, and on a
  source change falls back to the new source's default; the basis is editable in `draft` only
  (it is part of what `scheduled` freezes).
- **Screen, tab «Empfänger»** (`_recipients.tpl.php`, `NewsletterControllerTrait`): a select
  «Art» BELOW «Quelle» (its options depend on the source), shown only when
  the source offers more than one basis; options «Werbung mit Einwilligung», «Werbung an Kunden»,
  «Mitteilung (keine Werbung)». It is a field of the follow region (F-22): the probe GET
  `recipients?…&basis=` computes the unsaved combination on the detached clone; a basis the
  source does not offer is the quiet refusal in place of the list. No hint text on the screen;
  the explanation (the three bases, who is a customer, what an unsubscribe does, R4) goes into
  `edit.help.tpl.php` as a field section (backend-screen.md).
- **Send dialog** (`send.tpl.php`, `SendCheck`): a fact line «Art: …» for every newsletter; the
  required tick per Q8 (checked again on the server — a missing tick is a `SendRefused` problem);
  `sent_by`. The excluded count is already shown; no breakdown by reason (the live list has it).
- **Not touched:** the list screen (no column «Art»), the dashboard, the subscriber screens.
- **Tests** (harness `module-newsletter`, group `mail`): the D2 matrix (3 × 3) with reasons and
  R2 precedence; the v1 fallback (a source without `basis` / `OffersBases`, both kinds); a basis
  the source does not offer (save, `draft()`, probe GET); suppression × basis (Q5); render per
  basis (`List-Unsubscribe`, foot line, text half); copy and source change; the migration mapping
  and the `''` fallback; a newsletter frozen before the migration keeps sending; `RecipientView`
  / `NewsletterView` built without the new argument.
- **Docs:** ADR-062 addendum (decision 13 reversed in part, D1–D3, R1–R5, Q5 / Q7 / Q8 as
  decided), README of the module (contract v1.1), `Source\RecipientSource` docblocks.

### Stage 2 — consent and read API on the contact (module-contact, module-debtor, module-creditor) — needs Q1, Q2

- **Consent (Q1):** `Contact::$newsletterConsentSource` (`newsletter_consent_source`
  VARCHAR(190) NOT NULL DEFAULT '', `#[Clean('text')]`) and `$newsletterConsentAt`
  (`newsletter_consent_at` DATETIME NULL); consent is given = source not empty. Migration
  (expand). `ContactValidator`: source ≤ 190, the time not in the future; `ContactService`: a
  source without a time gets now, clearing the source clears the time. Contact editor: a section
  «Newsletter» with «Einwilligung (woher)» and «Einwilligung am»; help text as a field section
  (what counts as consent, that an unsubscribe is stronger, Q5). The stale sentences «Noch nicht
  verfügbar: der Newsletter» in `ContactController/list.help.tpl.php` and
  `AddressTypeController/list.help.tpl.php` are corrected at stage 3.
- **Roles, listable** (the gap of §1): two OPTIONAL interfaces in `Z77\Module\Contact\Roles`,
  module-contact still names no module:
  - `ListsContacts::contactIds(): list<int>` — the contacts holding the role now (an ACTIVE
    profile), ONE query;
  - `ProvesCustomers::customerContactIds(): list<int>` — the contacts this role proves an
    existing customer relationship for, ONE query.

  `DebtorContactRole` implements both (`customerContactIds()` per Q2), `CreditorContactRole`
  implements `ListsContacts` only. A project's role without them is simply not offered as a
  filter.
- **Read API for a mailing** (scalar rows, no entities, no N+1):
  `ContactRepository::activeMailRows(): list<array>` (id, kind, company, first / last name,
  language, e-mail, the two consent fields; `active = 1` only) and
  `ContactAddressRepository::mailRowsByType(list<string> $typeCodes): array<int, list<array>>`
  (contact id ⇒ links of those types in link-id order with the address's salutation, title,
  first name, name, e-mail, letter salutation).
- **Tests:** harness `module-contact` (group `sales`): consent round trip and validation, the two
  repository methods (including a contact with two `newsletter` links and one without any
  address), the query count; the debtor / creditor harnesses for the two interface methods.
- **Docs:** `contact.md` (rules, the pending line «Newsletter … NOT built» removed at stage 3),
  `debtor.md`.

### Stage 3 — source «Kontakte» (module-newsletter, optional) — needs Q4

- `Source\ContactSource implements RecipientSource, OffersBases, OptionalSource`, key
  `contacts`, label «Kontakte»; `bases()` = `opt_in`, `customer`, `service`; `kind()` =
  `marketing`.
- **Parameter:** ONE select «Rolle» — «Alle Kontakte» plus every registered `contactRoles` entry
  whose class implements `ListsContacts` (label from the role: «Debitor», «Kreditor»). Inactive
  contacts are never delivered (a rule, not a parameter).
- **Address** of a contact, first that has an e-mail: the first link of type `newsletter` → the
  first link of type `main` → `contact.email` (mail.md / contact.md say «the Newsletter address,
  else the main one»; the plan's first draft skipped `main`). None → the candidate stays in the
  list with `excludedReason` «keine E-Mail-Adresse».
- **Basis per candidate:** consent source set → `opt_in`; else contact id in any role's
  `customerContactIds()` → `customer`; else `none`. Independent of the role filter (a creditor
  that is also a customer is `customer`).
- **Values:** `name` = the chosen address's first name + name, else the person's first + last
  name, else the company; `language` = `contact.language`; placeholders `vorname` (address first
  name, else contact first name) and `briefanrede` (`LetterSalutation::resolve()` with the chosen
  address's fields; with `contact.email` as the fallback the main address's fields if there is
  one, else the greeting alone). Reference `contact:<id>`. One mail per address (R5).
- **Cost:** 2 queries + 1 per listing role, for any number of contacts; candidates are yielded
  from arrays. Target: 5 000 contacts in well under a second on the live list.
- **Tests:** harness section with a contact fixture: the address chain, the three bases, the role
  filter, R5, inactive contacts, no e-mail, the `available()` skip (fake source), the query
  count.
- **Docs / help:** the recipient help names the source; the two stale help sentences (stage 2).

### Stage 4 — source «Members» (module-newsletter, optional) — needs Q3

- `Source\MemberSource implements RecipientSource, OffersBases, OptionalSource`, key `members`,
  label «Members»; reads `MemberAccounts::all()` (file storage — one read), delivers accounts in
  state `active` only.
- **No parameters in v1.** «Area» does not exist in module-member; `roles` are access roles and
  `origin` is a registration slug — a filter is added when a project asks for one.
- **Basis** per Q3: `none`, or `customer` with the config switch; `bases()` = `service` (plus
  `customer` with the switch). No `opt_in` until a member consent exists (§6).
- **Values:** `name` = first + last name; `language` = the account's or `''`; `vorname`;
  `briefanrede` = the greeting of the language (`LetterSalutation::resolve('', '', '', '',
  $language)` — an account has no salutation). Reference `member:<id>`.
- A project's suspension of a membership (ADR-038, the project's data) is NOT known here — a
  project that needs it writes its own source. Stated in `member.md`.
- **Tests:** harness section (file fixture): states, language, the switch. **Docs:** `member.md`.

### Stage 5 — block «Spalten» (module-newsletter) — independent

- A seventh built-in block `columns` («Spalten») extending `Builtin\BuiltinBlock`, registered in
  `newsletterBlocks`. Schema (ADR-011 format, all existing field kinds): one `list` field
  `columns`, `min` 2, `max` 2, `item` = `document` (optional, `accept` image), `alt`, `heading`
  (text), `text` (textarea, inline bold / italic / link / break), `link` (recipient link),
  `url`. `problems()`: an image without alt text; link and address both set (`targetProblems()`).
- **Render:** one table row, two cells of 258 px (536 − 20 gap) with `valign="top"`, the
  `ImageTextBlock` technique: fixed cells, inline styles, images `width:100%`. **The columns stay
  side by side in every client and get narrower on a phone — they do NOT stack.** Stacking needs
  a `<style>` media query (the layout forbids `<style>`, and Gmail apps drop it in part) or the
  fluid-hybrid technique with Outlook conditional comments — not built, §6. For the same reason
  no third column in v1 (on a phone ≈ 65 px each); `max` 3 is a one-line change after a look at
  real clients.
- **Text part:** `renderText()` lists the columns one after another (heading, text, link).
- `Mail\ContentCheck` needs no change: it walks `list` fields with object items already
  (placeholders, addresses, pictures). The block editor renders `list` with object items for
  content blocks (`CardsRenderer`); verify the `document` picker inside a list row in the
  newsletter editor first — if it does not work there, the fallback is flat fields (`left_*`,
  `right_*`).
- **Tests:** render HTML + text, an empty optional image, the check (placeholder in a column
  text, a placeholder in an address), the schema limits. **Docs:** README, ADR-062 addendum
  (decision 2: seven blocks).

### Stage 6 — docs

- `docs/topics/newsletter.md` does not exist yet (stage 6 of `newsletter-bauplan.md` is open):
  written once, covering both plans; `npm run docs:check` green.
- `contact.md`, `member.md`, `debtor.md`, `mail.md` / `mailing.md` (the «not built» lines),
  ADR-062 addendum final; the consuming project informed with the version.

**Estimate** (the first draft was too low for stages 1 and 2): stage 1 ≈ 2 days (entity,
migration, exclusions, renderer, layout, drafts, the follow region, the send dialog, help,
harness), stage 2 ≈ 1 day (three packages), stage 3 ≈ 1 day, stage 4 ≈ ½ day, stage 5 ≈ ½–1 day,
stage 6 ≈ ½ day.

## 6. Not in this plan

- Topics / lists for subscribers (Q6).
- A public sign-up with double opt-in (ADR-062 decision 14, «later») — until it exists, an
  unsubscribe cannot be taken back by anyone (Q5 consequence).
- A consent history (who changed a consent when); R3 gives the proof per send only.
- A member consent (checkbox at registration → `opt_in`).
- Writing an unsubscribe back onto the contact (the consent fields stay; the suppression list is
  the truth and the live list shows «abgemeldet»).
- Columns that stack on a phone, a third column.
- A technical check whether a text is advertising — not possible; Q8 is the safeguard.
- A column «Art» on the newsletter list, a dashboard entry.

## 7. Review 2026-12-06 (critical review)

Read for this review: ADR-062 with all addenda, the module's `Source/*`, `Mail/Exclusions`,
`Mail/LiveList`, `Mail/NewsletterRenderer`, `Sending/NewsletterSending` + `SendCheck`,
`Editing/NewsletterDrafts`, the entities, the layout and the recipient / send templates;
module-contact (entities, repositories, `Roles/*`), the debtor / creditor roles; module-member
(`MemberAccount`, `MemberAccounts`); `LetterSalutation`; `BlockSchemaValidator`, `ContentCheck`.
The consuming project's code was not read (another repository) — §4.4 lists what it must confirm.

**What changed and why**

1. **Operator-chosen basis was a consent bypass** (Q7, new, blocker). With the basis free on
   every source, a subscriber newsletter set to «Mitteilung» would mail every unsubscribed
   address without a link. Now a source offers its bases (`Source\OffersBases`); v1 sources and
   `subscribers` are fixed. This also makes v1.1 truly additive for the consumer.
2. **`kind` is kept and derived** (R1) instead of «becomes `basis`»: `next` / `current` share the
   database, an older release inserts rows without `basis` and reads `kind`. Column defaults and
   the `''` fallback are spelled out (§4.2); in-flight newsletters are covered.
3. **`Exclusions::apply()` drops unknown fields** when it rebuilds a candidate — it must pass
   `basis` on; the suppression check and the renderer branch on `kind === marketing` in four
   places (listed in stage 1).
4. **The role filter had no API.** `ContactRoleInterface` answers per contact with several
   queries; «the source asks the role registry» was not buildable without N+1. Two optional
   interfaces in module-contact, implemented by debtor / creditor (stage 2).
5. **«Customer» ≠ «has a debtor profile»** (Q2 sharpened): a profile is opened by a switch; the
   UWG exception needs a sale. Recommendation changed to profile + booked invoice.
6. **The address chain** was wrong against mail.md / contact.md (the main address was skipped);
   several `newsletter` links per contact are possible (the unique key includes the address).
7. **Optional sources:** `class_exists` in the config replaced by `OptionalSource::available()`
   (installed AND registered; config stays a literal) — §4.3.
8. **Members:** file storage, no area, no salutation, no consent — the parameter set of the first
   draft did not exist; v1 has none, and the source is `service`-only by default (§0 says so).
9. **Legal safeguards added:** the basis frozen per recipient (R3), `sent_by` and the tick for
   `service` / `customer` (Q8, deviates from an ADR-062 owner decision — hence a question), foot
   line per basis, `customer` worded «own similar offers», R4 (wording checked once).
10. **One mail per address** from contacts (R5) — the framework dedupe would send two.
11. **Columns:** the «stacks on a narrow screen» claim removed — the layout has no `<style>` and
    `ImageTextBlock` documents the same limit; two columns, fixed cells; three columns and
    stacking moved to §6. `ContentCheck` needs no change.
12. Stage 2 grew (read API, role interfaces, three packages), the estimates were raised, tests
    and docs are listed per stage, release points A–D named, stage 5 marked independent.

**Risks**

- **Legal:** this is a tool, not legal advice. `customer` and `service` rest on the operator's
  judgement; the wording (R4) and Q2 / Q5 / Q8 should be looked at by a lawyer once. A wrong
  `service` label remains possible — Q8 records who asserted it, it cannot prevent it.
- **Unsubscribe is final** until a double-opt-in sign-up exists; operators will ask to «re-add»
  a customer. The help must say it.
- **Consent proof** is one overwritable pair of fields on the contact; the per-send proof (R3)
  is anonymised after 12 months.
- **A project's layout override** prints its own marketing line for `customer` mails until it
  reads `$basis`.
- **module-contact gains API** for a module it does not know (`ListsContacts`,
  `ProvesCustomers`, two repository methods) — kept neutral in name, but it is surface to
  maintain.
- **The `document` picker inside a list row** of the newsletter editor is unverified (stage 5
  names the fallback).
- **Installations without the address type `newsletter`** (CONTACT-SEED-001) fall back to the
  main address silently — correct, but the operator may look for the type; the help names it.
