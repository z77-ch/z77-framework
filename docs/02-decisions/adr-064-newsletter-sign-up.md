# ADR-064 — Public sign-up: a request, a confirmation link, a hand-over registry

**Status:** `[APPROVED]` — owner 2026-12-18: the twelve questions answered (see «Questions for the owner»); built, all eight stages of the build plan (2026-12-18 to 2026-12-20). Open: the lawyer's question (Q11/R4), before the first real form.
**Addenda 2026-12-19:** how the default form wears the website's layout; an identical submit of an open request sends its
mail again (decisions 2, 8 and 19) — see the two addenda at the end.
Changed 2026-12-18 (owner, on the build plan's questions Q1–Q3): the default form uses the blur
check like every public form and stands in the website's skeleton; it gets NO reserved route — a
project reaches it through a navigation entry with its own alias; only the confirmation pair stays
reserved; who may release, resend, repeat or discard is the config's role per controller action, not
a declaration of the hand-over. Decisions 7, 9, 12, 21, 22, 23 and the answers to Q8 and Q9 carry the
change; the earlier wording stays readable beside it.
The marks show where a point came from: **(owner)** decided by him 2026-12-16 / -17, **(proposed)** the
draft's proposal, **(Qn)** tied to a question of the section «Questions for the owner». All of them are
approved since 2026-12-18 and built; where the build settled a detail, the build plan names it.
**Date:** 2026-12-18
**Topic:** [`newsletter.md`](../topics/newsletter.md), [`forms.md`](../topics/forms.md),
[`security.md`](../topics/security.md) («stateless reads», «capability POST»).
**Builds on:** [ADR-063](adr-063-marketing-record.md) (the marketing record; its decision 21 names
this record, its decision 16 fixes what the default hand-over does),
[ADR-062](adr-062-newsletter-module.md) (decision 10: the page pair of a token link, the
registries), [ADR-053](adr-053-mail-outbox-and-attachment-providers.md) (the outbox).

---

## Context

**The need.** Two kinds of project ask for the same thing:

- a project wants a public newsletter sign-up: a visitor types an e-mail address and gets
  advertising after confirming it;
- a subscription shop wants to conclude a subscription on a public form: after the confirmation
  the person is a contact, a debtor and the holder of a contract — and, if ticked, a recipient of
  advertising.

The owner's direction (2026-12-16): the framework provides it, with a hand-over — «someone becomes
a subscriber, or directly a contact and a customer».

**What exists** (read in the code on 2026-12-18):

- `Z77\Shared\Forms\PublicFormHandler` with `FormDefinition` and `FormGuard`: CSRF, honeypot, time
  trap, optional country rule with a form log, validation, a session limit (3 sends per hour by
  default, `withRateLimit()`, optionally silent) and an address limit per client address and form
  (20 per hour, 100 per day, `withIpLimit()`, FORM-IP-001), then PRG. A valid submit runs the
  callback of `process($onValid)`. The handler stores nothing and knows no confirmation.
- The page pair of a token link: a `#[Stateless]` GET that changes nothing and a
  `#[CapabilityPost]` POST whose only authority is the token in its path (at least 32 characters,
  cookies dropped, no session, no current user). Built twice in module-newsletter: `/abmelden/…`
  (`UnsubscribeController`) and `/mail-einstellungen/…` (`AdvertisingController` with
  `Marketing\AdvertisingAnswers`). Both tokens are DERIVED from a newsletter's secret and a
  recipient row (`Tokens\RecipientTokens`) — a sign-up has neither.
- `Marketing\MarketingRecords` (ADR-063 decision 16), the one writer of the advertising answer:
  - `consentByPerson($email, $origin, $name, $language)` — the yes of the PERSON: lifts an
    `unsubscribed` suppression row, sets the record to `active` with origin and time, creates the
    record when there is none; an existing record keeps its name, first name, language and letter
    salutation; an `undeliverable` address returns `BLOCKED` and nothing is written. It takes no
    first name and no letter salutation for a new record.
  - `recordConsent(…)` — the yes the OPERATOR records: needs an origin, leaves a record with an
    answer alone (never over a «no»), never touches the suppression list.
  - newsletter.md, rule: `consentByPerson()` MUST be called only where the person acted on a link
    sent to that address, never from a backend screen.
- Registries of module-newsletter (`Registry\ModuleDeclarations`): a config key plus the extension
  file `App/Config/<key>Config.inc.php` of any module, merged over all modules; a class entry needs
  a no-arg constructor and fails at registration naming its origin (`newsletterSources`,
  `marketingAddresses`; module-contact's `contactUsage` and `contactSections` follow the same
  pattern). `advertisingTexts` is the pattern for texts: defaults in code, a project declares only
  the sentences that differ.
- module-member's `RegistrationFlow` has form → mail → click, but it is bound to ONE account per
  e-mail address: a submit for a known address creates nothing and sends the «you already have an
  account» mail; a new confirmation token deletes the open one of the same account. Two requests of
  one person cannot exist side by side, and it creates the account BEFORE the click. It does not
  fit and is not extended.

**Decided by the owner so far:**

- Flow: form → confirmation mail → click on a page with a button (POST) → hand-over. Nothing is
  created before the click (2026-12-16).
- A known address: the yes goes to the existing record, no data is overwritten, the form never
  reveals that the address is known (2026-12-16).
- An unsubscribed address may sign up again through the form, effective only with the click;
  «unzustellbar» stays blocked (2026-12-17; ADR-063).
- The default hand-over is the marketing record: `MarketingRecords` «yes by the person»
  (ADR-063 decisions 16 and 21).
- From the subscription shop: the operator can release a request himself when the person missed
  the click; the same person can conclude two gift subscriptions shortly after each other.

## Decision

### The request

1. **A valid submit stores a REQUEST and nothing else (owner; shape proposed).** One row per
   submit: the hand-over key, the e-mail address, the language, the validated field values of the
   form (the payload, JSON), state, created / expires / confirmed times, who confirmed, the result
   of the hand-over. No record, no contact, no suppression row is read for the visitor's answer or
   written before the click.
2. **Each submit is its own request (owner, for the two gift subscriptions).** There is no unique
   index on the address. Two requests of one address live side by side, each with its own link,
   each confirmed and handed over on its own. Exception **(proposed)**: an IDENTICAL submit (same
   hand-over, same address, same payload) while its request is still open creates no second row
   and no second mail — a double click on «Senden» is one request.
   *Changed 2026-12-19 (owner):* after 24 hours its mail goes again — second addendum at the end.
3. **States (proposed):** `pending` → `confirmed` (the click, or the operator's release) →
   `handed_over` | `failed`; `pending` → `expired` is computed from `expires_at`, never written by
   a job. A request is handed over ONCE: the transition out of `pending` is taken under a row lock,
   a second POST of the same link finds the request no longer pending and shows the result.
4. **The token (proposed):** `{requestId}.{43 characters}`, derived like a recipient token —
   `HMAC-SHA256(request secret, purpose | requestId)` with a random secret per request row, purpose
   `signup`. Not stored; compared in constant time; 45 characters or more, so the kernel's
   capability guard accepts it. A request token opens nothing else, and no other token opens a
   request.

### Mail and pages

5. **The confirmation mail carries the link and fixed text only (proposed).** Subject and body come
   from a text list (decision 16) and from the hand-over's declaration — NEVER a value the visitor
   typed (a name, a message, a gift text). The form is open to everyone and the mail goes to an
   address the sender may not own: a typed text in it would make the form a way to mail a stranger
   one's own words. What was typed is shown on the confirmation PAGE, to the holder of the link.
6. **The mail goes through the outbox (proposed; Q10).** `OutboxService::queue()` with its own
   source prefix: retries, the entry on Service › Postausgang, the installation's mail redirect and
   the sending throttle apply. The price is a delay of up to the outbox job's next pass.
7. **Two fixed pages of the framework (proposed, the pair of ADR-062 decision 10; path names Q9):**
   - `GET /<path>/<token>` — `#[Stateless]`: the masked address, what is being confirmed (the
     hand-over's title and, if it declares them, the payload's summary lines), ONE button. Changes
     nothing: a mail scanner that follows the link confirms nothing.
   - `POST /<path>/bestaetigen/<token>` — `#[CapabilityPost]`: resolves the token again, takes the
     transition of decision 3, runs the hand-over, 303 to the page, which now shows the result.
   - An unknown, malformed or deleted link: one page «Link ungültig» (404). An expired one: «Link
     abgelaufen», without address and without payload. Every answer carries `Referrer-Policy:
     no-referrer` and `X-Robots-Tag: noindex, nofollow`.
   - **Changed 2026-12-18 (owner):** the paths are `/bestaetigung/<token>` and
     `/bestaetigung/bestaetigen/<token>` (Q9), and they are the ONLY reserved routes of the sign-up:
     a link in a mail must work on every installation whatever its website calls its pages, like
     `/abmelden`. The form, its thank-you step and its blur check are ordinary actions (decision 21).
8. **Expiry (Q2):** the link is valid for a fixed time after the submit — proposed 7 days, the
   value module-member uses. After it the POST is refused; only the operator can still release the
   request (decision 12).

### The known address

9. **The form answers every valid submit the same way (owner).** The same PRG target and the same
   text, whether the address is unknown, has a record, said «no» before, is `undeliverable`, or hit
   the address cap of decision 14. `request()` takes the same path for all of them: store the
   request, decide about the mail, return. The decision about the mail is not visible to the
   visitor. The hand-over runs in the POST of the link, where only the holder of the address is.
   *Changed 2026-12-18 (owner):* for the default form the PRG target is its thank-you action, an
   action of the same controller (no reserved `/newsletter/danke`); the blur check answers a field's
   format only and never looks the address up (decision 23).
10. **What the default hand-over does at the click (owner; verified against `consentByPerson()`):**
    - no record → a new `active` record with origin `signup:<request id>` and the time;
    - a `never_asked` record → `active`; its name, first name, language and letter salutation stay;
    - an `unsubscribed` record → `active`, the suppression row `unsubscribed` is removed; the last
      «no» stays readable on the record (`refused_source`, `unsubscribed_at`);
    - an `active` record → nothing changes (`ALREADY`); the page says the same as for a new yes;
    - an `undeliverable` address → `BLOCKED`, nothing written; the page says so, as the advertising
      page does (`blockedText`).
11. **«Unzustellbar» at the form (Q5):** proposed — the request is stored, NO confirmation mail is
    queued (the installation itself marked the address as not reachable), the form answers as
    always; the operator sees the request with the reason.

### The operator's release

12. **The operator can release a request whose click is missing (owner; rules proposed).** A list
    of the requests in the backend (a board comes first, Rule 8). «Freigeben …» asks the ORIGIN of
    the release (mandatory, free text: «Telefon vom 18.12.») and runs the hand-over with
    `confirmedBy = operator`. A hand-over is told who confirmed and must respect it:
    - the default hand-over then uses `MarketingRecords::recordConsent()`, not
      `consentByPerson()`: a record with a «no» is left alone and the release is refused with the
      reason, the suppression list is not touched, an `undeliverable` address is refused
      (ADR-063 decision 16, the operator's yes);
    - a project's hand-over may create its contact and contract on the operator's word, but the
      advertising yes inside it follows the same rule — it goes through `MarketingRecords` with the
      method that matches who confirmed.
    Whether a hand-over offers a release at all is its declaration (Q6). The operator may also
    queue the confirmation mail once more (Q6).
    **Who may (owner 2026-12-18):** the role is config, as everywhere — `controllerRole` and
    `actions` per controller action of the operator's list in the config of the module that hosts
    it (module-backend, group `newsletter`; build plan S11). Default ADMIN; a
    project that wants another role changes its config. The hand-over declares no role. The role is
    therefore per action and the same for every hand-over of an installation.

### Abuse

13. **The form uses the existing handler unchanged (proposed):** CSRF, honeypot and time trap,
    validation, the session limit and the address limit per client address, the country rule where
    the project switches it on. The session limit runs SILENT (`withRateLimit(silent: true)`): a
    refused submit looks like an accepted one. No installation-wide cap (forms.md, owner
    2026-12-12).
14. **The mail is no amplifier (proposed; numbers Q4):** confirmation mails are counted per TARGET
    address, across client addresses and sessions. Above the cap the request is still stored, no
    mail is queued, the form answers as always. The cap belongs to the hand-over: the default
    hand-over allows ONE mail per address in the window (a second newsletter sign-up of the same
    address adds nothing); a project's hand-over declares its own, higher cap (two gift
    subscriptions in ten minutes are two mails). Together with decision 5 a stranger's address gets
    a bounded number of mails, none of them carrying foreign text.
15. **No request without a registered hand-over (proposed).** `request()` refuses an unknown key —
    a form cannot fill the table with rows nobody will hand over.

### The hand-over registry

16. **A registry `signUpHandOvers`, key ⇒ class (proposed)** — the rules of `marketingAddresses` /
    `newsletterSources`: the config key plus the extension file
    `App/Config/signUpHandOversConfig.inc.php` of any module, a kebab key, a class implementing the
    hand-over interface with a no-arg constructor, a bad entry fails at registration naming its
    origin, a class of a missing optional package is skipped. Built in: one key for the marketing
    record. The interface (names open until the build plan) gives the hand-over the request — id,
    address, language, payload, who confirmed, origin, time — and takes back a result: done with a
    reference for the operator's list, or refused with a reason for the page. Declarations beside
    it: the title for page and mail, the mail cap of decision 14, whether the operator may release,
    the summary lines of the payload. A second list `signUpTexts` holds the framework's sentences
    of page and mail, replaced sentence by sentence like `advertisingTexts`.
17. **A hand-over runs without a session (proposed).** It is called from a capability POST: no
    current user, no flash, no cookie, no CSRF service (security.md «capability POST»), and from the
    backend when the operator releases. It must not depend on either. It is called at most once per
    request by the framework (decision 3) and MUST still be safe to call again for the same
    request id (decision 18).
18. **A hand-over that fails does not lose the click (proposed; Q7).** The click is recorded first
    (`confirmed`, time, who), the hand-over runs second. It throws or reports an error → the
    request is `failed` with the error for the operator, the person's page says «Bestätigt — wir
    melden uns», the backend dashboard shows it, the operator repeats the hand-over from the list.
    The person is not asked to click again and never sees an exception (a capability action
    answers an uncaught exception as JSON — the action catches it). A hand-over that REFUSES (the
    blocked address, the operator's release over a «no») is not a failure: the request ends with
    that reason.

### Retention

19. **Requests are short-lived (proposed; times Q3).** A request holds the data of a person who has
    not confirmed anything — possibly typed by someone else.
    - not confirmed: deleted a fixed time after the submit, long enough for the operator's release;
    - handed over: the payload is emptied at once (the data now lives where the hand-over put it);
      the row — address, hand-over key, submit time, confirm time, who confirmed, the origin of a
      release, the hand-over's reference — stays as the proof of the confirmation for a fixed time;
    - failed: kept until the operator repeats or discards it.
    Deleting is a pass of a job; a job that deletes ships without a schedule (jobs.md). So that the
    table stays clean while the job is off, every new request sweeps the overdue ones as well — the
    pattern of the password-reset entries.

### Where it lives, and who writes what

20. **In module-newsletter, cut so that it can move (proposed; Q1).** The request store, the token,
    the two pages, the registry and the operator's list sit in their own namespace and know no
    newsletter; only the default hand-over and the default form do. Tables in the module's
    migrations, expand-only.
21. **The framework provides:** the request store and its service (`request()`, confirm, release,
    repeat), the token, the two pages with their texts, the confirmation mail, the registry, the
    default hand-over «marketing record», the caps, the operator's list with release, the cleanup,
    and a default newsletter sign-up form (Q8).
    *Changed 2026-12-18 (owner):* the default form is an ordinary action of module-newsletter
    (module, group `main`, controller, action) with a thank-you action and a check action beside it
    — no reserved route. A project reaches it through a navigation entry with its own alias
    (Webseiten › Navigation, routing fields Modul / Group / Controller / Action, and its alias): the
    website keeps every path, nothing collides, the project chooses the path. The form stands in the
    website's skeleton (module-frontend) with the shared form partial `partials/publicForm` and its
    `data-public-form` contract, so the blur check works as on every public form. module-newsletter
    does not require module-frontend: it borrows the partial and the script by namespace (as
    module-member does); without module-frontend there is no website and no default form. HOW the
    action wears the website's skeleton is open — the build plan's §0 Q4.
22. **A project writes** for its own sign-up: a `FormDefinition` with its fields and its template
    (as for every public form), a controller action that drives `PublicFormHandler` and calls
    `request()` in `process($onValid)`, a hand-over class with its registry line, and the sentences
    that differ. It validates its own payload twice: in the form, and again in the hand-over — the
    payload was stored days ago and the project's data may have changed since (a product no longer
    offered, a postcode no longer served).
    *Changed 2026-12-18 (owner):* its form has the blur check like every public form (a check action
    with `PublicFormCheckTrait`), and the project reaches it through a navigation entry and alias of
    its own, as the default form.
23. **JavaScript (Rule 7):** ~~none is needed~~ *changed 2026-12-18 (owner): the blur check is the
    norm, in the framework too.* The default form uses the existing blur check: module-frontend's
    `public-form.js` posts one field to the form's check action, which runs the SAME validator as the
    submit on the server (`PublicFormCheckTrait`) and answers the field's verdict only; the server
    validates the whole submit again. No validation, no address look-up and no rule lives in the
    script. The confirmation page stays a plain form with one button and no script.

## Open — not answered here

- **Is the confirmation mail itself advertising?** (Q11 / R4 of the marketing-record build plan,
  UWG Art. 3 Abs. 1 lit. o — the owner's lawyer.) The same question as for the request mail of
  ADR-063, here for a mail to an address that only CLAIMS to have asked. This record does not
  answer it. What it does regardless: the mail carries no advertising content and no typed text
  (decision 5), and at most the capped number reach one address (decision 14). It blocks the first
  real sign-up on a live installation, not the build.
- **Open with it:** must the confirmation mail name a way to stop further confirmation mails, and
  must the proof of decision 19 hold more than the times (for example the wording the person
  agreed to)? For the lawyer as well.

## Questions for the owner

1. **Answered 2026-12-18 (owner): (a), as recommended.** **Where does it live?** (a) module-newsletter, cut neutral — no new package, both known users
   have the module, the default hand-over and the token pages are there; a project without the
   newsletter cannot use it. (b) a new small module — clean, usable alone; costs a package, its
   release steps and a dependency for module-newsletter. (c) kernel beside `PublicFormHandler` —
   the kernel would get a table and a backend list. *Recommendation: (a) now; move to (b) when a
   project without the newsletter asks. A later move changes class names for projects.*
2. **Answered 2026-12-18 (owner): 7 days default, a hand-over may declare shorter.** **How long is the link valid?** 24 hours / 7 days / per hand-over. *Recommendation: 7 days as
   the default, a hand-over may declare a shorter time.*
3. **Answered 2026-12-18 (owner): as written; the proof duration also goes to the lawyer.** **Retention.** (a) not confirmed: deleted 30 days after the submit; (b) handed over: proof row
   kept 12 months (as the recipient rows of a send), payload emptied at once. *Recommendation: as
   written; (b) is also a question for the lawyer — a longer proof may be wanted.*
4. **Answered 2026-12-18 (owner): as written.** **The mail cap per target address.** Default hand-over: 1 per 24 hours; a project's hand-over
   declares its own (for the gift subscriptions e.g. 3 per hour, 6 per day). *Recommendation: as
   written. Without a higher cap for the shop the second gift subscription gets no mail.*
5. **Answered 2026-12-18 (owner): (a), as recommended.** **An «unzustellbar» address signs up.** (a) request stored, no mail, form answers as always,
   operator sees it; (b) the mail is sent anyway and the click is refused; (c) the click lifts
   «unzustellbar» — this would change your decision of 2026-12-17. *Recommendation: (a). The
   person waits for a mail that does not come; the help must say where the operator sees it.*
6. **Answered 2026-12-18 (owner): (b), the default hand-over declares it; resend yes, counted against the cap.** **The operator's release.** (a) offered by every hand-over, the default one included (a yes
   with mandatory origin, never over a «no» — the same as «Einwilligung erfassen …» today); (b)
   only where a hand-over declares it. And: may the operator queue the confirmation mail again?
   *Recommendation: (b), the default hand-over declares it; resend yes, counted against the cap.*
7. **Answered 2026-12-18 (owner): (a).** **The hand-over fails after the click.** (a) the click stays recorded, the person reads
   «Bestätigt — wir melden uns», the operator repeats; (b) the request stays open, the person
   reads «bitte später nochmals» and clicks again. *Recommendation: (a).*
8. **Answered 2026-12-18 (owner): (a), e-mail the only field.** **A default sign-up form of the framework?** (a) yes: a ready page with the field e-mail (and
   optionally name), usable without project code; it needs module-frontend's form partial or its
   own template in the module's public skeleton; (b) no: every project writes its form, the
   framework ships the definition only. *Recommendation: (a), with e-mail as the only mandatory
   field. Whether it also asks first name, name or interests is your call — each extra field
   needs an answer for a known record (kept, not overwritten).*
   *Changed 2026-12-18 (owner):* not its own template in the module's public skeleton — the shared
   partial `partials/publicForm` in the website's skeleton, with the blur check (decisions 21, 23).
   «Usable without project code» stays; the project adds the navigation entry and its alias.
9. **Answered 2026-12-18 (owner): one neutral pair `/bestaetigung/<token>` + `/bestaetigung/bestaetigen/<token>`; the default form at `/newsletter`.** **The paths.** One neutral pair for every hand-over, e.g. `/bestaetigung/<token>` and
   `/bestaetigung/bestaetigen/<token>`, or a path per hand-over. And the path of the default form
   (e.g. `/newsletter`). *Recommendation: one neutral pair; you name the words.*
   *Changed 2026-12-18 (owner):* the default form at `/newsletter` is withdrawn — no reserved route
   for the form, its thank-you step or its check (`/newsletter`, `/newsletter/danke`,
   `/newsletter/pruefen` are not declared). A reserved route is the router's first rule on every
   installation and would hide a website page of that name; the form is an ordinary action the
   project links through a navigation entry with its own alias (decision 21). The confirmation pair
   stays reserved (decision 7).
10. **Answered 2026-12-18 (owner): outbox.** **Outbox or direct send for the confirmation mail?** Outbox: retry, visible in Postausgang,
    up to a pass of delay. Direct (`EmailService::send()`, as module-member): at once, no retry, not
    visible. *Recommendation: outbox.*
11. **Answered 2026-12-18 (owner): (a) for name and language; interests only through a project's own hand-over.** **Fields of a known record.** When a form asks first name, name or interests and the address
    has a record: (a) nothing of it is taken (your decision «no data overwritten», read strictly);
    (b) empty fields of the record are filled, filled ones stay; (c) interests are replaced, since
    the person stated them after proving the address. *Recommendation: (a) for name and language;
    interests only through a project's own hand-over.*
12. **Answered 2026-12-18 (owner): as written.** **A second click after a later «no».** Sign-up confirmed, then unsubscribed, then the old link
    is opened again: the request is handed over already, the page shows «bestätigt am …» and
    changes nothing. *Recommendation: as written — a link confirms once.*

## To verify before a build plan

- Whether the state change of the request and the hand-over's writes can share ONE unit of work:
  `MarketingRecords` opens its own transaction and takes the writers' lock; whether that nests in
  an outer transaction was not checked. If not, decision 17's «safe to call again» carries it.
- The exact refusal `recordConsent()` gives the caller for an `undeliverable` address (the screen
  refuses it before the call today — `SubscriberList`); the default hand-over needs the same check.
- `consentByPerson()` has no first name and no letter salutation for a NEW record; a default form
  that asks a first name needs them added (additive).
- Whether the module's public skeleton can render `PublicFormHandler`'s form without
  module-frontend (the partial `partials/publicForm` lives there; module-newsletter does not
  require that package).
- Whether an outbox draft can be queued from a guest request (the `actor` argument of `queue()`).

Verified 2026-12-18 in the code — the build plan [`newsletter-sign-up-bauplan.md`](../03-development/newsletter-sign-up-bauplan.md):

- verified 2026-12-18: a nested `run()` joins the open unit and `exclusively()` is a session-level
  `GET_LOCK`, so they can share one unit — but decision 18 forbids it for the click; three units (click,
  hand-over behind the lock, `failed`) → plan §2.1, stage 4.
- verified 2026-12-18: `recordConsent()` gives NO refusal — for an `undeliverable` address it inserts an
  `active` record; the rule of `SubscriberList::refusalFor()` moves into `MarketingRecords::operatorRefusal()`;
  it also replaces a never-asked record's language (Q11 a) → plan §2.2, stage 2.
- verified 2026-12-18: not needed for the default form (e-mail only, Q8); needed additively for a project's
  hand-over that creates a contact in the same unit → plan §2.3, stage 2.
- verified 2026-12-18: the skeleton can render the form, the partial of module-frontend cannot be relied on
  → own template, no blur check (owner question Q1 of the plan), explicit check URL → plan §2.4, stage 6.
  *Changed 2026-12-18 (owner):* the blur check is the norm — the form stands in the website's skeleton
  with the shared partial and module-frontend's script, borrowed by namespace without a composer
  requirement (module-member's way); the check URL is derived from the navigation entry's routing
  target, no explicit one. Open: how a module-newsletter action wears the website's skeleton — the
  layout, the site identity and the language switch follow the module of the request → plan §0 Q4.
- verified 2026-12-18: yes — the actor is a plain string, no user or session is read; a test door without
  `redirectAllTo` refuses the draft, `request()` records it → plan §2.5, stage 3.

## Reasoning

- **A request row, not a half-created person.** «Nothing before the click» is only checkable when
  the unconfirmed data sits in one table that the rest of the system never reads.
- **Each submit its own row** is what separates this from the account registration: a request is
  an intention, not an identity.
- **The same answer for every address** needs the look-up moved behind the link. The click is the
  first moment someone has proved to hold the address; only there may the system tell anything.
- **GET shows, POST writes** — mail scanners follow links; the pair exists twice and is the
  owner's rule for capability links.
- **The hand-over is told who confirmed** because ADR-063 distinguishes the person's yes from the
  operator's, and only the person's lifts a «no». A release that called `consentByPerson()` would
  let a backend click undo an unsubscribe.
- **A registry** because what a confirmed request becomes is the project's domain (Rule 1, Rule 9);
  the framework's part ends with «confirmed, by whom, when».
- **No typed text in the mail** closes the one door a public form with a mail to a free address
  opens.

## Consequences

- A new table with personal data of people who have not confirmed: it needs the cleanup, a line in
  the installation's privacy policy, and a list the operator can read.
- A new backend list with a release action — a board first (Rule 8), and a help text.
- The default hand-over is the second caller of `consentByPerson()`; the rule in newsletter.md
  («only where the person acted on a link sent to that address») names it then.
- A project's hand-over is called without a session and possibly days after the submit; its
  author must write it idempotent and re-validate. The module README must say so.
- The form reveals nothing — so a person who signs up with a blocked address, or twice within the
  cap, gets no mail and no hint. The operator's list is where that is seen.
- newsletter.md `## pending` «public sign-up with double opt-in» is replaced by this record once
  it is approved; the build plan follows the approval.
- The default form appears on a website only when the project adds a navigation entry and an
  alias for it (owner 2026-12-18); the framework seeds neither — where it sits in the menu and under
  which path is the project's choice. module-newsletter names module-frontend as a suggestion, not a
  requirement.
- Who may release is one role per action for the whole installation (owner 2026-12-18): a project
  that wants editors to release newsletter sign-ups but only admins to release its subscriptions
  cannot say so per hand-over with the shipped list.

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Extending module-member's `RegistrationFlow` | One account per address, created before the click; a second request replaces the first link |
| Creating the record (or the contact) at the submit, in a state «unconfirmed» | Against «nothing before the click»; every reader of records and contacts would have to skip the state |
| Confirming with the GET of the link | A mail scanner would confirm; the owner's rule for capability links is page plus POST |
| One open request per address (unique index) | Two gift subscriptions of one person would replace each other |
| Telling the visitor «already signed up» / «address blocked» on the form | Reveals whether an address is known |
| The operator's release through `consentByPerson()` | A backend click would lift a «no» (ADR-063 decision 16) |
| A hook or a closure in the config instead of a registry | The module's seams are registries with checked entries; a closure cannot be validated at registration |
| The typed name or message in the confirmation mail | Lets anyone mail their own text to a stranger's address |
| An installation-wide cap of confirmation mails | An attacker fills it and locks out every real sign-up (forms.md) |
| A reserved route `/newsletter` (and `/newsletter/danke`, `/newsletter/pruefen`) for the default form | The router's first rule on every installation with the module: it hides a website page of that name and everything under it; the project cannot choose the path (owner 2026-12-18) |
| The default form without the blur check, in the module's script-free public skeleton | The blur check is the norm for every public form, the framework's included (owner 2026-12-18) |
| A role declared by the hand-over (`releaseRole()`) | Roles are config per controller action everywhere in the framework; a second source of roles in code (owner 2026-12-18) |

## Addendum 2026-12-19 — the default form wears the website's layout by one config key

Decision 21 left open HOW an action of module-newsletter wears the website's skeleton (build plan §0
Q4). The owner chose (b) on 2026-12-18 and confirmed it on 2026-12-19, on the condition that it stays a
small kernel addition. Built the same day as stage 6a of the plan:

- A CONTROLLER layout config may name the module whose layout its pages wear:
  `'layoutModule' => 'frontend'`. The layout config, skeleton, sections and assets, the site identity
  and the offered languages are then that module's, override-first — a project's own website layout is
  worn without further work. `main`, routing, alias, roles, CSRF and the page cache stay the requested
  module's. Without the key nothing changes.
- It is generic kernel API, not a newsletter feature: the kernel names no module, and no package
  requires another one for it. A layout module that is not installed answers 404.
- Not included: the website's admin overlay. It belongs to module-frontend's base controller, not to the
  layout.
- Rejected: a controller config that copies module-frontend's `layoutConfig` (a project with its own
  website layout would have to keep a second copy — Rule 2); a trait for a controller the project writes
  (against Q8 (a), «usable without project code»).

Contract, rules and limits: [`view-layer.md`](../topics/view-layer.md) «wearing another module's layout»,
LAYOUT-MODULE-001.

## Addendum 2026-12-19 — the same sign-up again: its mail goes again (decisions 2, 8, 19)

Owner 2026-12-19: a second identical submit while the first request is still open sends the confirmation mail
again, when the 24-hour cap and the veto allow it. Until then the person who signed up again because she had no
mail got none for as long as the link was valid (7 days) — also when the first mail had been held back by the cap.

- **No second request.** The open one gets its mail queued again, as «Mail erneut senden …» does, behind the same
  lock, with the same veto and cap. Origin is the form (actor `signup`), not an operator.
- **24 hours, whatever the hand-over's cap.** The last mail of THIS request must be 24 hours old, else a shop's
  cap (three mails an hour) would let a double click send two. A request that never got a mail waits for the
  hand-over's cap only.
- **The link is valid anew (decision 8)** for the hand-over's hours from this mail; the mail names the new end. It is the
  SAME link — derived from the request, which keeps its secret —, so the old mail and the new one open one
  door, once. Only a queued mail renews it: a submit that sends none writes nothing at all. An operator's resend
  does not renew it.
- **Retention (decision 19):** an unconfirmed request is still deleted 30 days after the submit, but never while its
  link is valid.
- **What a stranger can do with an address:** at most one newsletter mail a day, the cap of decision 14 as decided;
  before, an identical submit reached it once per 7 days.
- The form's answer stays the same in every case (decision 9). The thank-you text says, for everybody, that another mail
  goes 24 hours after the last one at the earliest.
- Rejected: a new request with a link of its own per try (two valid links for one wish); the old end kept (a try on day 6
  would bring a link for one day); a new secret with the mail (the first mail, perhaps only late, would lead to «Link ungültig»).
