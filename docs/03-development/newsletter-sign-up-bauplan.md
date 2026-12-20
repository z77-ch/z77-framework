# Newsletter — public sign-up: request, confirmation link, hand-over registry — build plan

**Status:** `[DONE]` — all eight stages built 2026-12-18 to 2026-12-20 (§6, each with what was settled while building).
Written with [ADR-064](../02-decisions/adr-064-newsletter-sign-up.md) (approved 2026-12-18, the owner's twelve answers bind this
plan) and checked against the code the same day (§2); §0 is answered. What is still owed — the lawyer before the first real form,
the owner's click-through, the job per installation — stands in [`newsletter.md`](../topics/newsletter.md) `## pending`.
**Date:** 2026-12-18
**Topic:** [`newsletter.md`](../topics/newsletter.md), [`forms.md`](../topics/forms.md),
[`security.md`](../topics/security.md). Model: [`marketing-record-bauplan.md`](marketing-record-bauplan.md).

## 0. Questions for the owner — before the build

Where the code checked in §2 does not fit a sentence of ADR-064, or a decision of the owner has a
consequence he may not have seen, it is asked here and not decided.

- **Q1 — no blur check on the default form?** *Asked:* the default form in the module's script-free
  public skeleton, checked on submit only. **Answered 2026-12-18 (owner): no — the blur check is the
  norm, in the framework too.** The server half is the kernel's (`PublicFormCheckTrait`,
  `packages/kernel/shared/src/Controller/PublicFormCheckTrait.php:31–54`: the same validator as the
  submit, on one field); only the transport script `public-form.js` and the partial `partials/publicForm`
  live in module-frontend (`packages/module-frontend/res/assets/js/public-form.js`,
  `res/view/templates/partials/publicForm.tpl.php`). Consequence: the default form stands in the
  website's skeleton with that partial, its `data-public-form` contract and a check action — the website's
  contact form is the reference (`packages/module-frontend/src/Ui/Controllers/Main/IndexController.php:84–126`).
  How a module-newsletter action wears that skeleton is Q4 (§2.4).
- **Q2 — the reserved route `/newsletter`?** *Asked:* a reserved route is the router's first rule
  (`Request::runParsing()`, `packages/kernel/core/src/Http/Request.php:74–90`) and would hide a website
  page `/newsletter` and everything under it on every installation with the module. **Answered
  2026-12-18 (owner): no reserved route for the form.** The form is an ordinary action (module
  `newsletter`, group `main`, controller `sign-up`) that a project reaches through a NAVIGATION ENTRY with
  its own alias (Webseiten › Navigation, routing fields Modul / Group / Controller / Action; the alias on
  «Nav Alias»): the website keeps every path, nothing collides, the project chooses the path. Only the
  confirmation pair stays reserved (`/bestaetigung/<token>`, `/bestaetigung/bestaetigen/<token>`) — the
  link in a mail must always work, like `/abmelden`. `/newsletter`, `/newsletter/danke` and
  `/newsletter/pruefen` are not declared; the thank-you step and the check endpoint are actions of the same
  controller (§2.4, S10).
- **Q3 — who may release?** *Asked:* a role declared by the hand-over (`releaseRole()`). **Answered
  2026-12-18 (owner): by config, as everywhere** — `controllerRole` / `actions` per controller action in
  the config of the module that hosts the list (module-backend, §2.6); default ADMIN; a project that wants
  another role changes its config. No
  `releaseRole()` on the interface. Consequence: the role is per action, the same for every hand-over of
  an installation (S11).
- **Q4 — answered 2026-12-18 (owner): (b), «if it does not get too complicated» — the build of stage 6a states its size first; if it grows beyond a small kernel addition, back to the owner. Confirmed 2026-12-19 (owner): (b). Built the same day, stage 6a (§6); the facts below are the state before it.** **How does the default form wear the website's skeleton? (new 2026-12-18) — blocks stage
  6.** Verified in the code: no package outside module-frontend renders in the website's skeleton today.
  The layout follows the MODULE OF THE REQUEST — `LayoutManager` takes its namespace from the routed module
  (`packages/kernel/core/src/Services/LayoutManager.php:77`) and reads that module's `Ui/Config/layoutConfig`
  plus the controller's `Ui/Config/{Group}/{controller}ControllerConfig` (232–250). An alias changes only
  the routing target, not the module (`Request.php:110–121`), so a navigation entry pointing at
  `newsletter/main/sign-up/…` renders in module-newsletter's lean public skeleton
  (`packages/module-newsletter/src/Ui/Config/layoutConfig.inc.php:21–33`: no stylesheet, no script). Beside
  the layout, two more things follow the request's module: the head's site identity (`site` config,
  `packages/kernel/core/src/Controller/AbstractBaseController.php:207, 327–335`) and the language switch
  (`languages` config, 199, 289–300); the admin overlay is module-frontend's base controller's own
  (`AbstractFrontendController::html()`). Three ways:
  - **(a) A controller layout config in module-newsletter** (`src/Ui/Config/Main/signUpControllerConfig.inc.php`)
    that names module-frontend's skeleton, its head and body partials, its stylesheets, `core` and
    `public-form`. Existing mechanism only: a controller config replaces the skeleton (module-member's
    `Ui/Config/Main/profileControllerConfig.inc.php:24–27`) and may name another namespace
    (`LayoutManager.php:575–583`). Costs: a COPY of module-frontend's `layoutConfig` (Rule 2) — a project
    that changed its website's layout must override this file as well, or the form looks like the stock
    website; the page has no site tags and no language switch unless `newsletterConfig` gets copies of
    `site` and `languages`; no admin overlay. Small.
  - **(b) A kernel addition: «this action wears the layout of module X».** One declaration (e.g. in the
    controller layout config) that makes `LayoutManager` read module X's `layoutConfig` — override-first,
    so the project's own website layout — and `html()` take `site` and `languages` from X; when X is not
    installed (`ModuleManager::hasModule()`, `packages/kernel/core/src/Services/ModuleManager.php:125`)
    the action answers 404. One place (Rule 2), a shared building block (Rule 9: module-member's guest
    pages or a shop's pages could use it). Costs: new kernel API in `LayoutManager` and
    `AbstractBaseController`, its own checks in a kernel harness, an ADR addendum. Medium — a stage 6a
    before stage 6.
  - **(c) The project's own website controller.** The framework ships the definition, the template and a
    trait (`SignUpFormTrait`: form, thanks, check — the shape of `PublicFormCheckTrait`); the project's
    controller under module-frontend's override (extends `AbstractFrontendController`) uses it and gets the
    navigation entry. Exactly the contact form's way, nothing new in the kernel. Costs: project code —
    against the owner's Q8 (a) «usable without project code»; to verify: whether a project can add a
    controller to module-frontend's namespace through `override/`.
  *Recommendation: (b) — the only way that keeps Rule 2 and Q8 (a) together. If no kernel change is wanted
  now: (a), with the copy named in the module README and the help.* Settled for (a) and (b) (S12): no
  composer requirement — module-newsletter borrows the partial and the script by namespace, as module-member
  does (`packages/module-member/src/Ui/Controllers/Main/LoginController.php:38`,
  `res/view/templates/Main/LoginController/indexAction.tpl.php:26–33`; its `composer.json` requires the
  kernel only) and lists module-frontend under `suggest`; without module-frontend there is no website, the
  form actions answer 404.

**Open — the lawyer (Q11 / R4 of ADR-064, its Q3 for the proof duration).** Whether the confirmation
mail is itself advertising, whether it must name a way to stop further confirmation mails, and how long
and with what content the proof row is kept. **It blocks the first real sign-up on a live installation,
not the build.** Until it is answered, the default form ships with its texts and the job off; the
project decides when it links the form.

## 1. Target (ADR-064, owner 2026-12-16 / -18)

A visitor submits a public form. The framework stores a REQUEST — nothing else — and mails a
confirmation link to the address. The click on that link (a page with one button, then a POST) hands the
request over to the registered hand-over: by default the marketing record's «yes of the person»; in a
subscription shop a project's hand-over that creates a contact, a debtor and a contract. The form answers
every valid submit the same way and checks a field on blur, like every public form. The framework's
default form is an ordinary action in the website's skeleton; a project links it through a navigation
entry under a path of its choice. The operator sees the requests, can release one whose click is missing
(where the hand-over allows it and the config gives him the action's role), queue the mail again, repeat
a failed hand-over. Requests are deleted after a fixed time; a handed-over request keeps a proof row.

## 2. What exists — verified in the code 2026-12-18

All paths under `packages/module-newsletter/` unless another package is named. §2.1 to §2.5 settle the
section «To verify before a build plan» of ADR-064.

### 2.1 One unit of work for the request state and `MarketingRecords`

- `DoctrineTransaction::run()` (`packages/persistence-doctrine/src/Transaction/DoctrineTransaction.php:71–114`)
  counts its own depth: a nested `run()` JOINS the open unit (no savepoint, no inner commit); an
  exception anywhere marks the whole unit rollback-only and the outermost `run()` rolls back
  (lines 89–108).
- `MarketingRecords::consentByPerson()` (`src/Marketing/MarketingRecords.php:128–140`) and `refuse()` are
  `exclusively(run(…))`; `recordConsent()` (110–113) is one statement inside `exclusively()`.
  `exclusively()` (153–168) takes the writers' lock `GET_LOCK` (`NewsletterSubscriberRepository::lockWriters()`,
  `src/Repositories/NewsletterSubscriberRepository.php:357–360`, 10 s, then on without it) — a
  SESSION-level lock, not a transactional one — and is re-entrant only through a flag of the SAME
  instance. The callers that combine several steps take the lock OUTSIDE the transaction:
  `SubscriberImport.php:295`, `SubscriberList.php:98 / 115`.
- **Answer:** yes, they can share one unit: inside an open `run()` the record's statements belong to it.
  **But ADR-064 decision 18 forbids it for the click:** a hand-over that throws would roll the click back.
- **Consequence for the plan (§3 S1, stage 4):** three units, in this order —
  1. **the click:** one conditional `UPDATE signup_request SET state = 'confirmed', … WHERE id = ? AND
     state = 'pending' AND expires_at > ?` (the row lock of decision 3; one affected row = this POST
     owns the hand-over), committed on its own;
  2. **the hand-over:** `$records->exclusively(fn() => $tx->run(hand-over + result row + payload emptied))`
     — lock before transaction, as the import does; the SAME `MarketingRecords` instance is handed to the
     hand-over, so its calls are re-entrant and wait for no second `GET_LOCK`;
  3. **on an exception:** a fresh unit writes `failed` with the error.
  A process that dies between 1 and 2 leaves `confirmed` without a result — the list shows it as
  «unterbrochen», the operator repeats. Unit 2 is all or nothing for the Doctrine driver; what a
  hand-over writes elsewhere (a File-driver entity, a mail) is its own idempotence (decision 17).

### 2.2 What `recordConsent()` gives for an undeliverable address

- `recordConsent()` → `NewsletterSubscriberRepository::recordConsent()` / `writeYes()`
  (`NewsletterSubscriberRepository.php:287–290, 315–344`): ONE `INSERT … ON DUPLICATE KEY UPDATE` whose
  only condition is `state = 'never_asked'`. It reads no suppression row.
- **Answer: no refusal at all.** For an `undeliverable` address without a record it INSERTS an `active`
  record and returns true; a `never_asked` record becomes `active`, true. The same for a «no» that stands
  on the suppression list alone. It returns false only for an `active` or `unsubscribed` record.
- The refusal lives in the screen: `SubscriberList::refusalFor()` (`src/Ui/Subscribers/SubscriberList.php:286–301`:
  «Steht als unzustellbar auf der Sperrliste.», «Hat am … nein gesagt — das ändert nur die Person
  selbst.», «Hat am … schon ja gesagt.»), checked INSIDE `exclusively()` before the write (98–102, 144–148).
- Also found: on a `never_asked` record `recordConsent()` REPLACES the language with a non-empty one given
  (`writeYes()` `$taken` holds `language`). Owner Q11 (a) — «nothing of name and language is taken» for a
  known record — so the default hand-over passes the request's language only when the address has no
  record.
- **Consequence (stage 2):** the rule of `refusalFor()` moves into `MarketingRecords::operatorRefusal(string
  $email): ?string` (additive; `SubscriberList::refusalFor()` delegates, its sentences unchanged); the
  default hand-over's operator path runs `operatorRefusal()` and `recordConsent()` behind one
  `exclusively()`.

### 2.3 `consentByPerson()` — first name and letter salutation of a new record

- `consentByPerson(string $email, string $origin, string $name = '', string $language = '', ?\DateTimeImmutable $now = null)`
  (`MarketingRecords.php:128`) → repository `consentByPerson()` (`NewsletterSubscriberRepository.php:304–307`)
  passes `''` as first name and Briefanrede; an existing record keeps everything (`$taken = []`).
- **For the default form: no change needed.** It asks the e-mail only (owner Q8); the default hand-over
  passes name `''` and the request's language — for a new record only, an existing one keeps its own.
- **For a project's hand-over: needed.** A subscription shop creates the contact and gives the yes in the
  same unit of work. The reconciliation cannot fill the record's first name then: the record exists by the
  time it runs, and `ContactRepository::activeMailRows()` reads through DBAL, so an unflushed contact is
  not seen. `{vorname}` would stay empty for that record.
- **Consequence (stage 2, additive):** `consentByPerson(…, string $firstName = '', string $letterSalutation = '')`,
  used for a NEW record only — the existing-record rule (Q11 a) unchanged.

### 2.4 The public form, the website's skeleton and the navigation

*Changed 2026-12-18 (owner, §0 Q1 and Q2):* the first five points below are the check of the first
version, which led to an own template without the blur check behind a reserved route — that answer is
replaced by the points after «Verified again». The facts stay true.

- `composer.json` of module-newsletter requires kernel, persistence-doctrine, module-mailing, module-dms,
  module-mandator — not module-frontend. `partials/publicForm` exists only in
  `packages/module-frontend/res/view/templates/partials/publicForm.tpl.php`; module-member borrows it with
  the namespace `Z77\Module\Frontend` without requiring the package
  (`packages/module-member/res/view/templates/Main/LoginController/indexAction.tpl.php:26`).
- `PublicFormHandler` is the kernel's (`packages/kernel/shared/src/Forms/PublicFormHandler.php`): it needs
  the session (`FormGuard`) and the CSRF service — both exist on a normal guest route — and a template that
  prints the hidden `csrf_token` and the honeypots. Its blur endpoint is the definition's explicit
  `checkUrl()`, else derived from the route (`/{module}/{group}/{controller}/check`, line 493–510).
- `res/view/templates/html-public-skeleton.tpl.php` renders `$main` in a lean page with inline styles and
  no script; nothing in it needs a session or module-frontend. The partial's texts are kernel keys
  (`form.submit`, `form.note.required`, `packages/kernel/core/data/framework/i18n/*.default.json`); its
  look is module-frontend's SCSS (`fe-form`), the blur check module-frontend's `public-form.js`.
- ~~**Answer:** the skeleton can render the form; the shared partial cannot be relied on → an own
  template in the module's public skeleton, no blur check, an explicit `checkUrl()` `/newsletter/pruefen`
  behind the reserved route `/newsletter`.~~ Replaced 2026-12-18.

**Verified again 2026-12-18, for the owner's answers:**

- **The blur check.** Server half in the kernel: `PublicFormCheckTrait::blurCheck()`
  (`packages/kernel/shared/src/Controller/PublicFormCheckTrait.php:31–54`) — 405 on a read, 400 for a field
  the definition does not declare, else the submit's validator on that one field, `{valid, message}`. No
  CSRF in the action: the guard checks the fetch POST's `X-CSRF-Token` header. Client half in module-frontend:
  `public-form.js` posts `field`, `value`, `csrf_token` with `X-Requested-With` and `X-CSRF-Token` to the
  form's `data-check-url` (`packages/module-frontend/res/assets/js/public-form.js:68–85`). Users today: the
  website's contact form (`IndexController.php:88, 122–126`) and module-member's login, register and resend
  pages (`LoginController.php:30, 38, 305–309`). The check validates the format only — it never looks the
  address up, so decision 9 holds.
- **The check URL behind an alias.** `PublicFormHandler::checkUrl()` takes the definition's explicit value,
  else derives `/{module}/{group}/{controller}/check` from the request
  (`packages/kernel/shared/src/Forms/PublicFormHandler.php:493–510`). After an alias match the request holds
  the navigation entry's routing target, not the alias (`packages/kernel/core/src/Http/Request.php:110–121`),
  and a fetch call is routed by its segments directly, never through the alias layer (92–98; mode from
  `Sec-Fetch-Mode`, 567–580). So the derived URL is right behind any alias: the website's contact form sits
  behind the alias `/contact` (`packages/kernel/core/data/framework/routing/navigation_aliases.default.json`)
  and declares no `checkUrl()` (`ContactFormDefinition`). The default form declares none either.
- **An alias reaches a module action.** Page-mode routing asks the alias first, longest prefix
  (`Request.php:100–122`; `NavigationUrlResolver::matchAlias()`, navigation.md «NavigationAlias + content
  slugs»); the matched entry's four routing fields become module, group, controller, action. A miss falls
  through to the static navigation and the convention path (`Request.php:124–139`), so
  `/newsletter/main/sign-up/subscribe` also reaches the action without an entry. A reserved route would come
  before all of this (74–90) — which is why the form has none. An entry with module `newsletter` is allowed
  in a website slot: `NavigationValidator` asks only that the four routing fields are all set or all empty
  and that the slot is registered (`packages/kernel/shared/src/Validators/NavigationValidator.php:67–89,
  156–173`), not that the module matches the slot; the slot `frontend-route` («Ohne Menü») gives a page an
  address without a menu place, as the website's `/thanks` (navigation.md «navigation.json slot»).
- **The website's skeleton follows the module of the request** — `LayoutManager.php:77, 232–250`; the
  site identity and the language switch too (`AbstractBaseController.php:199, 207, 289–300, 327–335`). No
  package outside module-frontend renders in it today → §0 Q4.
- **Borrowing without a requirement.** module-member requires the kernel only and uses
  `partials/publicForm` and `public-form.js` by the namespace `Z77\Module\Frontend`
  (`LoginController.php:38`, `indexAction.tpl.php:26–33`); a missing script throws
  `LayoutManagerException` (`LayoutManager.php:490–519`), a missing skeleton `\RuntimeException` (311–327).
  `ModuleManager::hasModule('frontend')` (`ModuleManager.php:125`) tells whether the website is installed.
- **Page cache:** module-newsletter switches it off for the whole module
  (`src/App/Config/newsletterConfig.inc.php:218–221`) — the form's CSRF token is never shared.
- **Consequence (stage 6):** the definition `Marketing\NewsletterSignUpForm` (no `checkUrl()`), the
  shared partial, `public-form.js`, actions `subscribe`, `thanks`, `check` of `Main/SignUpController`; the
  skeleton by the way the owner picks in §0 Q4.

### 2.5 An outbox mail from a guest request

- `OutboxService::queue(OutboxDraft $draft, string $actor)` (`packages/module-mailing/src/Outbox/OutboxService.php:70–73`)
  → `queueBatch()` (83–138): the actor is a plain string (`''` → `system`), no current user or session is
  read; the job is queued through `JobQueue::enqueue(…, $createdBy)`
  (`packages/kernel/shared/src/Jobs/JobQueue.php:29–49`); the body is rendered by `EmailService::renderBody()`.
  Its own `run()` joins an open unit of work.
- **Answer: yes**, with the actor `signup`.
- **Caveats for the plan (stage 3):** `problems()` refuses every draft on a non-production door without
  `mail.redirectAllTo` → `InvalidOutboxMailException`; `request()` catches it, records the reason on the
  request and answers as always. A guest has no sender identity: the installation's default sender. The
  outbox row keeps the rendered body, so the link sits in `mail_outbox` as the newsletter's links do
  (MAILING-RETENTION-001); it is valid for at most 7 days, and the Postausgang preview is a sandboxed
  `iframe` without forms (`Backend/OutboxController/detail.tpl.php:80`), so the button cannot be pressed
  there — someone who copies the URL from the text half can.

### 2.6 Further facts the plan builds on

- Reserved routes today: `/abmelden`, `/abmelden/bestaetigen`, `/mail-einstellungen`,
  `/mail-einstellungen/bestaetigen` (`src/App/Config/newsletterConfig.inc.php:166–194`), `/api`, `/app`
  (module-api), `/media` (module-dms), `/stats/report` (module-backend). **No collision** with
  `/bestaetigung` and `/bestaetigung/bestaetigen` — the sign-up's only reserved routes (owner 2026-12-18;
  `/newsletter`, `/newsletter/danke`, `/newsletter/pruefen` are not declared, §0 Q2); a prefix declared
  twice fails at boot (`ModuleManager::getReservedRoutes()`). Longest prefix wins, so
  `/bestaetigung/bestaetigen/<token>` reaches the POST.
- Roles are config per controller action: `AuthService` takes the controller's `actions[<method>]`, else
  its `controllerRole`, else the module's `moduleRole` (`packages/kernel/shared/src/Services/AuthService.php:105–128`).
  The operator's list is hosted in module-backend (group `newsletter`), whose `moduleRole` is ADMIN
  (`packages/module-backend/src/App/Config/backendConfig.inc.php:56`); the two newsletter screens are lowered
  to EDITOR there by entry (279–282). An action pinned to ADMIN although it equals the baseline — so that a
  project lowering the controller does not hand it out — is the pattern of «Wieder öffnen» and «Aufheben»
  (`FiscalYearController`, `VatReturnController`, same file). A screen hides an item with
  `AuthService::canReach()`; `AccessGuard` refuses the action itself before the controller runs. The
  pure rule is checked by `tests/backend-access.php`.
- `CapabilityPostGuard::MIN_TOKEN_LENGTH` = 32; the fence `tests/stateless-action.php` F1 names every
  `#[Stateless]` / `#[CapabilityPost]` action of the framework and fails on another one; security.md
  lists them.
- `AdvertisingController` + `AdvertisingAnswers` + `AdvertisingTexts` are the reference for the page pair,
  its answers (303 / 400 / 404 / 409), `Referrer-Policy` and `X-Robots-Tag`, and the text list.
- `Registry\ModuleDeclarations::collect()` / `assertInstantiable()` and `NewsletterLinks::NAME_PATTERN`
  are the registry rules; `MarketingProviders` skips a class that implements `Source\OptionalSource` and
  answers `available()` false.
- The consent origin shown on Marketing-Datensätze is built in SQL (`NewsletterSubscriberRepository::CONSENT_TEXT`,
  line 59): only `newsletter:<id>` is translated, anything else is shown raw.
- The navigation seed is add-only (ADR-050): a new leaf in `data/framework/routing/navigation.d/module-newsletter.json`
  reaches existing installations, a renamed one does not.
- Harnesses: `tests/module-newsletter.php` (5 899 lines, no `--from` checkpoints) and
  `tests/module-newsletter-subscribers.php`, both in the group `mail`. Run times not recorded.

**Assumed, not verified:** that the two known users run module-newsletter (ADR-064 Q1); the run times
of the harnesses.

## 3. Decisions

All in ADR-064 (23 numbered decisions, the owner's answers Q1–Q12, changed 2026-12-18 by his answers to
§0 Q1–Q3). Where a stage says «decision n», it is ADR-064's. Settled in this plan without the owner
(technical; he may overrule):

- **S1 — three units of work for a confirmation** (§2.1).
- **S2 — the namespace `Z77\Module\Newsletter\SignUp\`** holds the request store, the token, the
  registry, the service, the operator's list and the texts; it uses nothing of the newsletter. The
  newsletter's parts — the default hand-over, the default form, the undeliverable check — sit in
  `Marketing\` and `Ui\Controllers\Main\` and are handed in (decision 20).
- **S3 — table names without the module prefix:** `signup_request`, `signup_mail` — a later move to
  its own module (ADR-064 Q1) keeps the tables.
- **S4 — the end of a hand-over is `handed_over` with a `result`** (`done` | `refused`) — decision 3's
  states stay as written; a refusal (decision 18) is not a fifth state.
- **S5 — the mail count per target address is its own table** (`signup_mail`, one row per queued
  confirmation mail): the cap of decision 14 counts across requests, sessions and resends (owner Q6:
  «counted against the cap»), and the outbox row cannot be used — on a test door its recipient is the
  redirect address.
- **S6 — the count, the identical-submit check and the insert run behind a named lock per address**
  (`GET_LOCK` of `z77-signup-` + hash of schema and address, 5 s, then on without it — the pattern of
  `lockWriters()`): two submits at once do not both see «no mail yet».
- **S7 — the undeliverable check reaches the neutral service as a seam** (`SignUp\MailVeto`, one
  implementation `Marketing\UndeliverableVeto` over the suppression list): decision 11 for every
  hand-over without the service knowing the newsletter.
- **S8 — the operator's release stores the typed origin on the record** (as «Einwilligung erfassen …»
  does); the request keeps it too, with `confirmed_by = operator`. The person's click stores
  `signup:<request id>`, shown as «Anmeldung» on Marketing-Datensätze.
- **S9 — the link's validity is declared in hours** (`linkHours()`, 1 to 168; default 168 = 7 days,
  owner Q2).
- **S10 — the default form's three actions and their URLs** (after §0 Q2): `Main/SignUpController` with
  `subscribeAction()` (GET / POST, the form), `thanksAction()` (the PRG target) and `checkAction()` (the blur
  endpoint). The form action is named `subscribe`, not `form`: the website's menu labels an entry with the UI
  text `nav.<action>` (navigation.md «navigation.json slot»). The PRG target is the public URL of a navigation
  entry with the thank-you action's routing target when the project made one (`NavigationService::findByPath()`
  + `urlFor()`, e.g. in the slot `frontend-route`), else its convention path `/newsletter/main/sign-up/thanks`;
  both through `localizedUrl()`. The check URL is derived (§2.4), no `checkUrl()`. No navigation seed and no
  alias seed: the menu place and the path are the project's (owner 2026-12-18).
- **S11 — the roles of the operator's list** (after §0 Q3): the host `NewsletterSignUpsController` gets no
  `controllerRole` entry in `backendConfig` — every action is module-backend's ADMIN («default ADMIN»,
  owner). Pinned in `actions` as well, so that a project that opens the list to EDITOR with a
  `controllerRole` does not hand out what creates data with it: `confirmReleaseAction`, `releaseAction`,
  `repeatAction` ⇒ ADMIN (the «Wieder öffnen» pattern, §2.6). «Mail erneut senden …» and «Verwerfen …» follow
  the controller's role. A project that wants another role writes its own entries in its config override.
  The ⋮ shows an item only when `canReach()` allows it; `SignUpRequests` itself takes the actor and does not
  check roles (the backend and the harness call it). One role per action for every hand-over of the
  installation (ADR-064 consequences).
- **S12 — module-frontend is a suggestion, not a requirement** (after §0 Q1): module-newsletter borrows
  `partials/publicForm` and `public-form.js` by the namespace `Z77\Module\Frontend` (module-member's way,
  §2.4), lists module-frontend under `suggest` in its `composer.json`, and its three form actions answer 404
  while `ModuleManager::getModuleKeys()` does not list `frontend` (not `hasModule()`, stage 6a) — without a
  website there is no public form.

## 4. Contract for projects (new, «sign-up contract v1»)

Told to the consuming project with stage 8; it is new API, nothing existing changes.

- **Registry `signUpHandOvers`** — key ⇒ class, in the module config or the extension file
  `App/Config/signUpHandOversConfig.inc.php` of any module, merged over all modules. The key matches
  `NewsletterLinks::NAME_PATTERN`, at most 32 characters. A class implements `SignUp\SignUpHandOver` with
  a no-arg constructor; a bad key, a duplicate with another class, a missing interface or a declaration
  out of range fails at registration naming its origin; a class that implements `Source\OptionalSource`
  and answers `available()` false is skipped. Built in: `newsletter` ⇒ `Marketing\NewsletterSignUp`.
- **Interface `SignUp\SignUpHandOver`** (names fixed here):
  - `title(): string` — for page and mail («Newsletter», «Abonnement»);
  - `linkHours(): int` — 1 to 168 (owner Q2);
  - `mailCap(): array<int, int>` — window in seconds ⇒ most mails per target address in it (owner Q4:
    the default `[86400 => 1]`, a shop e.g. `[3600 => 3, 86400 => 6]`);
  - `allowsRelease(): bool` (owner Q6 b) — whether the operator may release at all; WHO may is not the
    hand-over's: the config's role per action (§0 Q3, S11; no `releaseRole()`);
  - `summary(array $payload): list<string>` — plain-text lines shown on the confirmation PAGE only
    (escaped; never in the mail, decision 5);
  - `handOver(SignUpRequest $request, MarketingRecords $records): HandOverResult` — runs inside the
    framework's unit of work and writers' lock (§2.1).
- **`SignUp\AbstractSignUpHandOver`** — the defaults: 168 hours, `[86400 => 1]`, no release, no summary
  lines. A project writes `title()` and `handOver()`.
- **`SignUp\SignUpRequest`** (read-only value object): `id`, `email`, `language`, `payload` (the validated
  field values), `confirmedBy` (`PERSON` | `OPERATOR`), `origin` (`signup:<id>` or the release's typed
  origin), `confirmedAt`, `actor`.
- **`SignUp\HandOverResult`** — `done(string $reference)` (shown on the operator's list) or
  `refused(string $reason)` (shown to the person on the page, and on the list). An exception = failed
  (decision 18).
- **`signUpTexts`** — the sentences of the page, the mail and the default form; defaults in
  `SignUp\SignUpTexts::DEFAULTS`; a project declares only the ones it words differently, whole sentences,
  plain text, in `App/Config/signUpTextsConfig.inc.php`. Placeholders: `{titel}`, `{adresse}` (masked on the
  page), `{bis}` (expiry), since stage 4 `{datum}` (day of the confirmation) and `{dauer}` (validity of the link); a wrong key or placeholder fails naming file and key.
- **`SignUp\SignUpRequests::request(string $handOverKey, string $email, string $language, array $payload): void`**
  — the one call a project's form makes. It returns nothing the visitor could be told (decision 9); an
  unknown key throws `\InvalidArgumentException` (decision 15 — a programming error, not a visitor's).
- **What a project writes** (decision 22): a `FormDefinition` with its fields and template; a controller
  action that drives `PublicFormHandler::create(…)->withRateLimit(3, silent: true)` and calls
  `request()` in `process($onValid)`, returning true for every valid submit; a check action with
  `PublicFormCheckTrait::blurCheck()` and `public-form.js` on the page (the blur check, owner 2026-12-18);
  a navigation entry and alias for its form; a hand-over class and its registry line; the texts that
  differ.
- **To use the default form** (decision 21, owner 2026-12-18): a navigation entry with the routing target
  `newsletter` / `main` / `sign-up` / `subscribe` in a website slot and an alias with the path the project
  chooses; optionally a second entry for `…/thanks` (slot `frontend-route`, «Ohne Menü») to give the
  thank-you page a path of its own. Nothing is reserved: the website keeps every path. The way the page wears
  the website's skeleton follows §0 Q4.
- **Roles** (owner 2026-12-18): the operator's list is ADMIN on every action; a project that wants another
  role writes `controllerRole` / `actions` for `newsletter` › `NewsletterSignUpsController` in its config
  override (S11). A hand-over declares no role.
- **Rules for a hand-over** (module README): run without session, request and current user — called from
  a capability POST or the backend (decision 17); idempotent per request id — store it as the reference
  of what it creates and look it up first, the operator may repeat (decision 18); re-validate the payload
  — it may be days old (decision 22); give the advertising yes only through the `MarketingRecords`
  instance it receives, `consentByPerson()` for `PERSON`, `recordConsent()` for `OPERATOR` (decision 12);
  before `consentByPerson()` ask `refusedSince($request->email, $request->confirmedAt)` and give no yes when it
  is true — a repeat must not lift a «no» given after the click (2026-12-19);
  refuse with a reason a person can read; never put a payload value into a mail.

## 5. Boards owed (developer canvas, checked against backend-screen.md before the owner sees them)

- **Board S1 — the operator's request list and window** (stage 5): the place (a leaf «Newsletter ›
  Anmeldungen» or a tab of Marketing-Datensätze), tabs «Offen» / «Erledigt», the columns (Eingang, E-Mail,
  Übergabe, Status, Mail, Bestätigt, Ergebnis), the filter «Übergabe», the ⋮ by state («Freigeben …»,
  «Mail erneut senden …», «Wiederholen», «Verwerfen …»), the window with the typed fields, the dialog
  «Freigeben …» (Herkunft mandatory), the words of the states and of «keine Mail: unzustellbar /
  Obergrenze / Testbetrieb». An item the user's role does not reach is not shown (S11) — the board draws
  the ⋮ of an ADMIN. Reference boards: the order list, `MarketingDatensaetze`.
- **Board S2 — the confirmation page** (stage 4), one picture per state: waiting (masked address, title,
  summary lines, one button), confirmed / already, blocked, refused with the hand-over's reason, failed
  («Bestätigt — wir melden uns»), «bestätigt am …» after a later «no» (owner Q12), expired, invalid.
  Reference: the page `/mail-einstellungen` (approved 2026-12-17).
- **Board S3 — the default form page and its thank-you page, in the website's skeleton** (stage 6;
  changed 2026-12-18: no path `/newsletter` — the project's alias): heading, lead, the field through
  `partials/publicForm`, the button, the honeypot invisible, the field error after blur and after submit,
  the thank-you text that says a mail is on its way and nothing about the address; where a privacy-policy
  link goes (a plain-text sentence cannot carry one — a project overrides the template, or a config URL).
  Reference: the website's contact page and its thank-you page (`/contact`, `/thanks`). Drawn after §0 Q4.

**Board answers (owner 2026-12-18)** — boards AnmeldungListe, AnmeldungBestaetigung, AnmeldungFormular (drawn
2026-12-18, not on the canvas yet):

1. The list is its own menu entry «Newsletter › Anmeldungen» (ADMIN), not a tab of «Marketing-Datensätze».
2. Tabs «Offen · Erledigt» plus a filter «Status», not one tab per state.
3. **The screen shows FOUR states, in the operator's words** (owner: «ein Mensch weiss unmöglich, was die Begriffe heissen — das
   kommt nur alle paar Wochen vor»). The goal of the list: at a glance, must I do something, and what. **wartet** (mail sent, no
   click, link valid) → «Freigeben …»; **nicht bestätigt** (7 days without a click) → «Freigeben …»; **Fehler** (one plain
   sentence what went wrong and what to do, e.g. «Die Person hat bestätigt, das Abo konnte nicht angelegt werden.») → «Nochmals
   versuchen …»; **erledigt** (signed up, or refused on purpose with its reason). The stored states of the plan stay as they are
   (`pending`, `confirmed`, `handed_over`, `failed`, `expired`, refused); the screen maps them — «unterbrochen» and
   «gescheitert» are both «Fehler», since for the operator they mean the same: try again.
4. **The word «Übergabe» never appears on a screen** — it stays a term of the code. The column and filter say WHAT the person
   signed up for: «Anmeldung für» (e.g. «Newsletter», a project's «Geschenkabo»); shown only when more than one hand-over is
   registered.
5. The dashboard row counts every «Fehler».
6. A privacy line under the button links to the website's existing privacy page; without such a page, no line.
7. The thank-you page, the same for every address: «Fast geschafft» — «Sie erhalten in Kürze eine E-Mail mit einem Link. Erst mit dem Klick darauf ist die Anmeldung bestätigt. Keine E-Mail? Bitte den Spam-Ordner prüfen.»
8. The button stays «Senden» (the shared form part, unchanged).

## 6. Stages

**Every stage is one commit that is safe to deploy on its own** — the owner deploys the last commit of
`main`. Nothing is reachable by a visitor before stage 6 or before a project calls `request()`; after
stage 6 the form is reachable through its convention path, and appears on the website only once a project
adds the navigation entry. Every migration is expand-only.

Rules for the builder: ask the owner before every harness run (CLAUDE.md); code and comments in English;
report the manual check list with each commit; the entity mapping matches the migration (`z77-db diff`
after `migrate` reports no change); a write where two requests can meet is a conditional statement on the
DBAL connection; JavaScript: none of the module's own — the default form uses module-frontend's
`public-form.js` for the blur check, the server validates again (decision 23, changed 2026-12-18); the
confirmation page has no script.

A new harness **`tests/module-newsletter-signup.php`** (group `mail`, registered in `tests/groups.php`,
the harness contract of testing.md, its own schema and temp installation; the real-stack sections use
`tests/support/real-flow-server.php`) carries the checks of every stage, one section each.

| Stage | What | Waits for |
|---|---|---|
| 1 | Data model and migration | — (§0 Q1–Q3 answered 2026-12-18) |
| 2 | Hand-over registry, texts, default hand-over, `MarketingRecords` additions | stage 1 |
| 3 | Request service, token, confirmation mail | stage 2 |
| 4 | The confirmation pages `/bestaetigung/…` | stage 3, board S2 |
| 5 | Operator's list: release, resend, repeat, discard (roles by config) | stage 4, board S1 |
| 6a | Kernel: an action wears another module's layout (`layoutModule`) | — (§0 Q4 confirmed 2026-12-19) |
| 6 | Default form — an action reached through a navigation entry, blur check | stages 3 and 6a, board S3 |
| 7 | Retention | stage 4 |
| 8 | Docs and release | all; the lawyer before the first real use |

### Stage 1 — data model and migration

**Built 2026-12-18** — group `mail` green (module-newsletter-signup 34/0, module-newsletter 470/0,
module-newsletter-subscribers 121/0). `Version20261218120000` (schema only, two tables). Harness
`tests/module-newsletter-signup.php` sections E and A; `tests/module-newsletter.php` R2 lists the two new
entities. Points settled while building:

- The entities `SignUp\Entities\SignUpRequest` and `SignUp\Entities\SignUpMail` have a constructor and
  getters only — no setters: the ORM writes a row once, at the insert; every later change (click, release,
  result, repeat, emptying the payload) is a conditional statement of the repository (stages 3–5).
- The two repositories (`SignUp\Repositories\SignUpRequestRepository`, `SignUpMailRepository`) ship
  EMPTY: the plan's «with the conditional statements stages 3–5 need (written there)» is read as «written
  in those stages». They exist now so that the convention resolves them.
- The constructor of a request checks only what the columns hold — a key of 1 to 32 characters, an address
  of 1 to 254 after trim and lower-case, a language of at most 5, hash and secret as 64 lower-case hex, an
  expiry after the submit. Whether the key is REGISTERED (decision 15) and the key's kebab shape are the
  registry's and `request()`'s (stages 2–3): `NewsletterLinks::NAME_PATTERN` is the newsletter's, and
  `SignUp\` uses nothing of the newsletter (S2).
- The payload is stored as `json_encode()` of the field values (unicode and slashes unescaped); the
  CANONICAL form that `payload_hash` is built from is stage 3's. `getPayload()` reads '' as `[]`.
- No database defaults on the columns: the tables are new, nothing of the running release inserts into
  them. A later column comes with a default (expand-only).
- `signup_mail` has only the plan's index `(email, handover_key, queued_at)`; deleting a request's mail
  rows (stages 5 and 7) filters by `request_id`: the index came with stage 7
  (`Version20261219100000`).
- The harness creates the database with `utf8mb4_general_ci`, so that A5 proves the tables name their own
  collation.

Storage only; nothing reads or writes it yet.

- **Migration** `res/migrations/Version<timestamp>.php` (written by `php vendor/bin/z77-db setup`), charset
  and collation as the module's other tables (`utf8mb4_unicode_ci`, so the e-mail compares as the records do):
  - `signup_request`: `id` INT AUTO_INCREMENT; `handover_key` VARCHAR(32); `email` VARCHAR(254);
    `language` VARCHAR(5); `payload` LONGTEXT (JSON, `''` once emptied); `payload_hash` CHAR(64)
    (hand-over + lower-cased address + canonical payload, decision 2); `secret` CHAR(64); `state`
    VARCHAR(12) `pending` | `confirmed` | `handed_over` | `failed`; `created_at`, `expires_at`;
    `confirmed_at` NULL, `confirmed_by` VARCHAR(8) `''` | `person` | `operator`, `release_origin`
    VARCHAR(190), `actor` VARCHAR(64); `result` VARCHAR(8) `''` | `done` | `refused`, `result_text`
    VARCHAR(500); `error` VARCHAR(1000), `attempts` INT; `mail_note` VARCHAR(32) `''` | `undeliverable` |
    `cap` | `door` | `outbox`; `updated_at`. Indexes: `(email, handover_key, created_at)`,
    `(state, created_at)`, `(payload_hash, state)`. No unique index on the address (decision 2).
  - `signup_mail`: `id`, `request_id`, `email` VARCHAR(254), `handover_key` VARCHAR(32), `queued_at`;
    index `(email, handover_key, queued_at)`. No foreign keys (as everywhere in the module).
- **Entities** `src/SignUp/Entities/SignUpRequest.php`, `src/SignUp/Entities/SignUpMail.php`, added to
  `doctrineEntities` in `src/App/Config/newsletterConfig.inc.php`; repositories in
  `src/SignUp/Repositories/` with the conditional statements stages 3–5 need (written there).
- **Checks** — `tests/module-newsletter-signup.php` section A: migrate on an empty database, `diff` clean,
  the indexes, no unique index on `email`, two rows of one address side by side. `tests/module-newsletter.php`
  section A stays green (it runs `diff` over the module's entities).
- **Harnesses to ask for:** `module-newsletter-signup` (new), `module-newsletter` (section A — the whole
  harness, it has no checkpoints), `schema-reserved-words` (new table and column names).
- **Owner looks at:** nothing visible. **Manual check (deploy):** `php vendor/bin/z77-db migrate` runs clean.

### Stage 2 — hand-over registry, texts, default hand-over

**Built 2026-12-18** — green (module-newsletter-signup 67/0, module-newsletter-subscribers 123/0,
module-newsletter 470/0). No migration. Points settled while building:

- **S2 read as «nothing of the newsletter but what the contract names».** `SignUp\` names three types of the
  module outside itself: `Marketing\MarketingRecords` (§4 fixes it as the parameter of `handOver()`),
  `Registry\ModuleDeclarations` and `Source\OptionalSource` (the registry rules this stage names). The key's
  kebab shape is `SignUpHandOvers::KEY_PATTERN`, the same regex as `NewsletterLinks::NAME_PATTERN` written
  again, so that `SignUp\` does not read the newsletter's link registry. Harness R16 fences it (code tokens,
  comments aside).
- **`SignUpTexts` ships one key now, `blockedText`** — the only sentence stage 2 uses (the default hand-over's
  refusal). The texts of the mail, the page and the form come with stages 3, 4 and 6 (stage 6 names its four);
  a new key is additive, a project cannot have declared it before. Which placeholder a text takes is
  `SignUpTexts::PLACEHOLDERS` per key; `blockedText` takes `{titel}` only — it is stored as the request's
  result and shown on the list, so it never names the address. Its wording («An diese Adresse können wir
  zurzeit keine E-Mails senden. Die Anmeldung für «{titel}» lässt sich darum nicht abschliessen.») is a draft
  for board S2. `text($key, $values)` fills the placeholders of that key.
- **The declarations checked at registration:** a non-empty `title()`, `linkHours()` 1–168, `mailCap()` with at
  least one window, each `int` seconds ≥ 1 ⇒ `int` mails ≥ 1 (a string count is refused). `SignUpHandOvers`
  also has `all()` (stage 5 shows «Anmeldung für» only when more than one hand-over is registered).
- **`HandOverResult`** — `done()` / `refused()`, the text trimmed, 1 to 500 characters (the column
  `result_text`); a longer or empty one throws — in stage 4 that is «failed», not a silent cut.
- **`SignUp\SignUpRequest`** (the value object, beside the entity of the same short name) — `final readonly`,
  `PERSON` / `OPERATOR` are the row's words (`person` / `operator`), the constructor refuses an id below 1,
  another confirmer, an empty address or origin; `byPerson()`.
- **`MailVeto::isUndeliverable(string $email): bool`** — the method name. `Marketing\UndeliverableVeto` has a
  `create()` and no config entry: stage 3's `SignUpRequests::create()` wires it.
- **The default hand-over:** the person's path passes the request's `origin` (`signup:<id>`) and the click's
  time to `consentByPerson()`; DONE and ALREADY both answer `done('Marketing-Datensatz #<id>')`. The operator's
  path: an `active` record that is not undeliverable → `done('Marketing-Datensatz #<id> (hatte schon ja
  gesagt)')`, except when the record's yes IS this release's (same origin and time) — then the plain
  reference, so a repeat answers as the first call did. `recordConsent()` gets the release's time as the
  consent time and the wall clock as `now`; when it returns false behind the lock (cannot happen, as on the
  screen) the refusal is `operatorRefusal()` or «Hat schon geantwortet.». The record id is read through the
  repository — no new `MarketingRecords` method. Both reference wordings are drafts for board S1.
- **`operatorRefusal()`** is `refusalFor()`'s body moved unchanged; it reads through the `MarketingRecords`
  instance's entity manager. `CONSENT_TEXT` translates `signup:<digits>` only (`signup:x` stays as stored).
  The help of Marketing-Datensätze does not name «Anmeldung» yet — nothing stores it before stage 4.
- **Harness placement:** the subscribers harness checks sit as S6a (the sentences) and Q4b (the origin words —
  section Q is where the column's words are tested), not S / R. `tests/module-newsletter.php` needed no
  change: its `consentByPerson()` call keeps working with the two added optional parameters.

Library only; nothing calls it yet except the harness.

- **New in `src/SignUp/`:** `SignUpHandOver`, `AbstractSignUpHandOver`, `SignUpRequest`, `HandOverResult`
  (§4); `SignUpHandOvers` — the registry reader (`ModuleDeclarations::collect()`, `assertInstantiable()`,
  the key and declaration checks, `OptionalSource` skip, `get(string $key): ?SignUpHandOver`);
  `SignUpTexts` (`DEFAULTS`, `fromModules()`, the pattern of `AdvertisingTexts`); `MailVeto` (S7).
- **Config:** `newsletterConfig` → `signUpHandOvers` = `['newsletter' => Marketing\NewsletterSignUp::class]`,
  `signUpTexts` = `[]`.
- **`Marketing\NewsletterSignUp`** (the default hand-over, decisions 10 and 12): title «Newsletter»,
  168 hours, cap `[86400 => 1]`, `allowsRelease()` true (owner Q6 b), no summary lines (no role — §0 Q3).
  - `PERSON` → `$records->consentByPerson($email, 'signup:<id>', '', $language)` — `DONE` / `ALREADY` →
    `done('Marketing-Datensatz #<id>')` (the page says the same for both, decision 10); `BLOCKED` →
    `refused(<blockedText>)`.
  - `OPERATOR` → inside `$records->exclusively()`: `operatorRefusal()` — undeliverable or a «no» →
    `refused(<the sentence>)`; an `active` record → `done` («hatte schon ja gesagt»); else
    `recordConsent($email, '', <language only when the address has no record>, <release origin>,
    <confirmedAt>, <actor>, <now>)`.
- **`Marketing\UndeliverableVeto implements SignUp\MailVeto`** — `NewsletterSuppressionRepository::isUndeliverable()`.
- **`MarketingRecords`, additive:** `operatorRefusal()` (§2.2; `SubscriberList::refusalFor()` delegates);
  `consentByPerson(…, $firstName = '', $letterSalutation = '')` (§2.3). `NewsletterSubscriberRepository::CONSENT_TEXT`
  shows `signup:<id>` as «Anmeldung».
- **Checks** — signup harness section R (the registry: built-in key, an extension file, a bad key, a
  duplicate, a class without the interface, `linkHours` 0 / 169, an empty cap, an optional class skipped;
  the texts: a replaced sentence, an unknown key, a wrong placeholder) and section HO (the default hand-over
  on each record state × `PERSON` / `OPERATOR`: no record, never asked, `active`, `unsubscribed`, a «no»
  on the suppression list alone, `undeliverable`; the language of a new record and of a known one; a
  second call for the same request changes nothing). `tests/module-newsletter-subscribers.php` section S /
  R: `refusalFor()` gives the same sentences; the origin column shows «Anmeldung».
- **Harnesses to ask for:** `module-newsletter-signup`, `module-newsletter-subscribers`, `module-newsletter`
  (`consentByPerson()` signature — section AD).
- **Owner looks at:** nothing visible. **Manual check (deploy):** none.

### Stage 3 — request service, token, confirmation mail

**Built 2026-12-18** — module-newsletter-signup 97/0 (sections T and Q; R14 and R16 adjusted). No migration. The owner
saw the rendered mail before the commit. Points settled while building:

- **No `MarketingRecords` in the service yet.** The plan's «`create()` wires … the `MarketingRecords` instance» is read as
  «when it is used»: stage 3 has no hand-over call, so the constructor takes the entity manager, the registry, the texts,
  the outbox, the veto, the mail door, the base URL and the mail language; stage 4 adds the records instance with
  `confirm()`.
- **`create()` names `Marketing\UndeliverableVeto`** — the one place `SignUp\` hands the newsletter's veto in (S7, as
  stage 2 left it: no config entry). Harness R16 allows exactly this name in `SignUpRequests.php`.
- **The canonical payload of `payload_hash`:** SHA-256 hex of the key, a line break, the trimmed lower-cased address, a line
  break and `json_encode()` (unicode and slashes unescaped) of the payload with the keys of every associative level sorted
  (`SORT_STRING`); a list keeps its order; `"1"` and `1` differ. `SignUpRequests::payloadHash()` is public (the harness and
  later stages compare with it).
- **`mail_note` for a mail that could not be built or queued:** `door` only when the door is not production AND
  `redirectAllTo` is not a usable address; any other refusal of the outbox → `outbox` (logged with the outbox's sentence);
  an empty `CANONICAL_BASE_URL` → `outbox` too (logged), no new note value — the link would point nowhere. The order of the
  decision: veto, cap, then the outbox. The cap counts `signup_mail` rows of the address and key whose `queued_at` lies
  within the last N seconds of each window (a mail exactly N seconds old no longer counts).
- **The identical-submit check is inside the unit and behind the lock**, before the insert; it does not ask the veto, so a
  double click costs no read of the suppression list.
- **The mail:** subject and six sentences as new `SignUpTexts` keys (`mailSubject`, `mailGreeting`, `mailLead`,
  `mailButton`, `mailFallback`, `mailValidity`, `mailIgnore`); each takes `{titel}` and `{bis}`, none `{adresse}` (the mail
  never names its address). `{bis}` is the expiry as `d.m.Y, H:i` + « Uhr», in the server's time zone. The template gets
  `title`, `url`, `until` and `texts` (filled, not escaped — the template escapes). The wording is a draft for the owner's
  look and the lawyer (R4).
- **The text half is derived** by `HtmlToText` when the outbox sends (as for every template mail) — no second template; the
  button becomes «Anmeldung bestätigen (<link>)», so both halves carry the link twice (harness Q3).
- **The mail's language** is the installation's default language (`I18n::getDefaultLanguage()`), not the visitor's: the
  texts are one set (§7, no language variants), and the frame's closing note must match them.
- **`resend()`** — a missing request or a hand-over no longer registered is refused before the lock; then, in the unit, a
  `SELECT … FOR UPDATE` claim of a `pending`, unexpired row (an UPDATE's count cannot be used: MariaDB counts CHANGED rows),
  the veto, the cap and the outbox; any refusal throws `SignUp\SignUpRefused` (German, new tiny class beside
  `SubscriberRefused`) and rolls the claim back, so nothing is written. A resend that queues clears the mail note; the outbox
  row's actor is the operator. The sentences are drafts for board S1.
- **`SignUpRetryVeto`** refuses «Erneut senden» on Postausgang for a source `signup:<id>/<n>` when the request is gone, not
  `pending`, or expired — the plan's two conditions plus «gone»; it does not ask the suppression list (the plan does not
  name it; the operator's explicit retry of a mail that already counted). A retry adds no `signup_mail` row.
- **`SignUpRequestRepository::fresh()`** answers null for a row deleted in between (it detaches the copy the entity manager
  still holds) — the retry veto and `resolve()` need that within one process.
- **§8 «cost under the lock»:** measured in Q24 — with 10 000 more requests and 10 000 mail rows (100 per address) a
  `request()` stays well under a second. **§8 «template rendering in a guest request»:** run in section Q through the real
  `OutboxService` → `EmailService` path (no session, no current user).
- **Two other harnesses assert the declared retry vetoes exactly** (`module-mailing` U4, `module-newsletter` UC4): adjusted
  to the second entry `signup`, run green on the merged tree 2026-12-19 (162/0, 470/0).
- **`SignUpRequests::PAGE`** (`/bestaetigung/{token}`) is defined now, because the mail needs it; `POST` and the routes
  come with stage 4. Until then a link in a queued mail leads to no page — nothing calls `request()` before stage 6.

`request()` exists for project code; no route calls it yet.

- **`SignUp\RequestTokens`:** `{requestId}.{43 base64url}` = `HMAC-SHA256(secret, 'signup|' . id)`, the
  secret per row (64 hex), compared with `hash_equals()`, never stored; 45 characters or more (decision 4).
  Its own class, so no recipient token resolves a request and no request token a recipient.
- **`SignUp\SignUpRequests`** (final, `create()` wires the registry, the outbox, the veto, the
  `MarketingRecords` instance):
  - `request()` — the hand-over by key (unknown → throws, decision 15); the address trimmed and lower-cased;
    behind the per-address lock (S6) and in ONE unit of work: an identical OPEN request (same `payload_hash`,
    `pending`, not expired) → nothing (decision 2; since 2026-12-19 its mail again after 24 hours, «After the merge»); else insert the row with `expires_at` = now +
    `linkHours()`; then the mail decision — `MailVeto` says undeliverable → `mail_note = undeliverable`
    (decision 11, owner Q5 a); the hand-over's cap reached in any of its windows (count of `signup_mail` rows of
    address + key) → `cap` (decision 14); else queue the mail and add a `signup_mail` row. An
    `InvalidOutboxMailException` → `door` / `outbox`, the request stays. Returns nothing (decision 9).
  - `resolve(string $token): ?SignUpRequest` (null for unknown, malformed, deleted).
  - `resend(int $id, string $actor)` — only `pending` and not expired, counted against the cap (owner Q6);
    refuses with the reason for the operator.
- **The mail** — `OutboxDraft::template($email, <subject>, 'emails/signUpConfirmation', 'Z77\Module\Newsletter', …)`,
  actor `signup` (§2.5), source `signup:<requestId>/<n>`, no `List-Unsubscribe` (no advertising), the
  installation's default sender. The template gets `title`, `url`, `until` and the texts — no payload value
  and no typed name (decision 5). `res/view/templates/emails/signUpConfirmation.tpl.php`, text half with the
  same link.
- **Retry veto** `outboxRetryVetoes` → `'signup' => SignUp\SignUpRetryVeto::class`: «Erneut senden» on
  Postausgang is refused when the request is no longer pending or its link has expired.
- **Checks** — signup harness sections T (token round trip, a changed character, another row's secret, a
  recipient token of `RecipientTokens` refused, length ≥ 45) and Q (a request per submit; two different
  submits of one address → two rows, two links; the identical submit → one row, one mail; an unknown key
  throws; undeliverable → row, no mail; the cap per window and per hand-over, a shop's `[3600 => 3]`
  gives the third mail and not the fourth; two `request()` at once in two processes → one mail under the
  default cap; a test door without `redirectAllTo` → row with `door`; the outbox row: recipient, source,
  no payload text in subject or body even when the payload holds a name; nothing read or written in
  `newsletter_subscriber` or `newsletter_suppression` except the undeliverable read; `resend()`
  counted; the retry veto).
- **Harnesses to ask for:** `module-newsletter-signup`; `module-mailing` only if the veto registry is
  touched (it is not planned to be).
- **Owner looks at:** the confirmation mail as a rendered picture (HTML and text half) before the commit.
  **Manual check (deploy):** none reachable yet.

### Stage 4 — the confirmation pages `/bestaetigung/<token>`

**Built 2026-12-19** — module-newsletter-signup 125/0 (sections C and P), stateless-action 79/0. No migration. Board
S2 as approved; pictures of every state for the owner. Points settled while building:

- **The units, for stage 5:** `confirm()` = the claim `SignUpRequestRepository::claimClick()` (unit 1, one autocommitted
  statement) + the private `SignUpRequests::handOver(int $id)` (units 2 and 3). `handOver()` takes any CLAIMED row — state
  `confirmed`, `attempts` raised — and reads confirmer, origin (`release_origin` for an operator), time and actor from it.
  Stage 5 adds `claimRelease()` and `claimRepeat()` beside `claimClick()` and calls the same method; `finish()` and
  `fail()` need no change. Harness C7 and C8 run a `failed` and a left-over `confirmed` request through it again.
- **`attempts` names the run:** every claim raises it, `finish()` / `fail()` write only while it is still the run's number.
  A run overtaken by a repeat (a slow process, the repeat after 10 minutes) rolls its own writes back and leaves the row
  to the other one (C9).
- **`confirm()` returns a word** (`CONFIRMED`, `ALREADY`, `EXPIRED`, `INVALID`), not the result: the page reads it from the row.
  It throws only when the click itself could not be stored; the action catches that too and answers 303 to the page, which
  then still shows the button.
- **The second of two POSTs waits** for the running hand-over (it passes the marketing records' writers' lock once), so a
  double click does not read «Bestätigt — wir melden uns» of the moment in between. `confirmed` without a result reads
  as that page otherwise (the process died).
- **`?erledigt=1` only from the POST that confirmed.** A later POST is sent to the page without the flag and reads «wurde am …
  bestätigt» (board states 3 and 4).
- **The constructor** takes the `MarketingRecords` instance as a LAST, optional parameter (null = `create()` at the first
  hand-over), so existing calls keep working and a `request()` builds none.
- **Texts:** 14 keys `page…` in `SignUpTexts`, worded as the board; two new placeholders, `{datum}` (the day of the
  confirmation) and `{dauer}` («7 Tage», «1 Tag», «36 Stunden» — the validity THIS link had, from the request, since a
  hand-over may declare a shorter one). A heading is the browser tab too and takes no `{adresse}`.
- **The blocked address has two sentences.** The stored reason `blockedText` names no address (stage 2: it is shown on the
  operator's list); the board's sentence names the masked one. The page shows `pageBlockedText` when the stored reason is
  `blockedText` as worded now, else the stored reason as it is. A project that words one differently words both.
- **The error of a missing hand-over** reads «geschenkabo» ist nicht mehr eingerichtet. — not «Übergabe … ist nicht
  registriert» as below: the word «Übergabe» appears on no screen (board answer 4), and `resend()` says it the same way. Any
  other error is the exception's message, cut to 1000 characters; the full one is in the error log.
- **The masking** is `Marketing\AdvertisingAnswers::masked()`, called by the controller (`Ui\`), not by `SignUp\`.
- **Settled by stage 5:** the page tells a person's confirmation from an operator's release. After a release that was refused
  or failed it has words of its own (`pageReleased…` in `SignUpTexts`), not the operator's sentence («Hat am … nein gesagt …»)
  and not «Ihre Bestätigung ist gespeichert». Taken as built, see stage 5.
- **The page approved by the owner 2026-12-19, with the board's margin on a phone:** the shared skeleton gives the card 1 rem
  around it up to 40 rem wide — so «Abmelden» and «Werbung per E-Mail» have it as well.

The pair of ADR-062 decision 10, the shape of `AdvertisingController`. Board S2 first.

- **Controller** `src/Ui/Controllers/Main/ConfirmationController.php`:
  - `pageAction()` `#[Stateless]` — `GET /bestaetigung/<token>`: exactly one slug; the request as the
    database has it; changes nothing (decision 7).
  - `confirmAction()` `#[CapabilityPost]` — `POST /bestaetigung/bestaetigen/<token>`: resolves the token
    again → `SignUpRequests::confirm()` → 303 to the page `?erledigt=1`; expired 409 and the page; unknown
    404; a GET 303 to the page. It catches every exception of the hand-over path (a capability action would
    answer it as JSON, security.md).
  - Every answer `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow`; the template gets the
    address masked only; texts from `SignUpTexts`; the module's public skeleton.
- **`SignUpRequests::confirm()`** — the three units of §2.1; `confirmed_by = person`, origin
  `signup:<id>`; the hand-over not registered any more → `failed` «Übergabe «…» ist nicht registriert» (built with another sentence, above);
  after `done` or `refused` the payload is emptied (decision 19); a second POST finds the request no longer
  pending and shows its result (owner Q12).
- **Config:** `reservedRoutes` `/bestaetigung` → `confirmation/page`, `/bestaetigung/bestaetigen` →
  `confirmation/confirm` — the sign-up's only reserved routes (owner 2026-12-18: a link in a mail must
  always work); `controllers.main.ConfirmationController` → `controllerRole` GUEST; path constants
  `SignUpRequests::PAGE` / `POST` (the mail and the routes from one place).
- **Checks** — signup harness section P on the real stack: GET changes nothing (also twice, also HEAD);
  POST confirms and hands over once; two POSTs at once → one hand-over; no `Set-Cookie`, no session file;
  an expired link: page without address and payload, POST 409; unknown / malformed / deleted 404; a
  token with a second slug 404; a throwing hand-over → `failed`, the page «Bestätigt — wir melden uns»,
  HTML, not JSON; a refusing one → its reason; `undeliverable` → blocked text; a request handed over,
  then a «no» on the record, then the link again → «bestätigt am …», nothing written; the headers. Section C:
  the units — the click survives a throwing hand-over; the hand-over's writes and the result commit
  together; `confirmed` left behind is repeatable.
- **Harnesses to ask for:** `module-newsletter-signup`; `stateless-action` (F1 names the two new actions —
  its fence list changes).
- **Owner looks at:** the page in each state of board S2 as rendered pictures before the commit (as stage 4
  of the marketing record). The page keeps the module's lean public skeleton (no script, no session) — it is
  not the form and is not affected by §0 Q4. **Manual check (deploy):** project code or the harness's
  fixture is needed to reach the page until stage 6.

### Stage 5 — the operator's list: release, resend, repeat

**Built 2026-12-19** — module-newsletter-signup 148/0 (section O), navigation-seeds 44/0, listing 46/0, backend-dashboard 52/0, backend-access 100/0. No migration. Board S1 (`AnmeldungListe`) as approved; pictures of every state for the
owner. The board answers of §5 replace the older words below. Points settled while building:

- **The four words** live in `SignUp\SignUpStatus` only, once for a row and once as SQL. A `confirmed` row younger than
  10 minutes is being created right now: «wartet», result «Wird gerade angelegt.», ⋮ only «Öffnen». Older, it is «Fehler».
- **«Verwerfen …» is offered for every «Fehler»**, also for the interrupted one (`confirmed`, older than 10 minutes), not
  only for `failed`: the operator sees one word, so it has one set of actions (board).
- **Question and step are one action each** (GET asks, POST does), as on the other screens: there is no
  `confirmReleaseAction`; `releaseAction` and `repeatAction` are the two pinned ones. The tabs are the actions `list` / `done`.
- **`repeat(int $id)` without an actor:** nothing records who repeated; who confirmed stays.
- **A refused release ends the request** (`handed_over` / `refused`, decision 18): the dialog stays with the reason and the
  typed origin, the row moves to «Erledigt». The link in the person's mail is then used up; to take back a «no» the
  person signs up again (said in the help). An undeliverable address is refused the same way.
- **What the person reads afterwards** on the own link (open since stage 4), by `confirmed_by = operator`: refused →
  «Anmeldung nicht möglich» / «Diese Anmeldung konnten wir nicht abschliessen. Bitte melden Sie sich nochmals an.»; failed
  or interrupted → «Wir melden uns» / «Ihre Anmeldung «{titel}» ist bei uns in Bearbeitung. Wir melden uns bei Ihnen.»;
  done → unchanged, «bestätigt am …». Keys `pageReleasedRefusedText`, `pageReleasedFailedHeading`,
  `pageReleasedFailedText`; the operator's sentence never reaches the page. The wording is the owner's.
- **`blockedText` and `pageBlockedText`:** the list needs no third text. It shows «Abgelehnt: » and the stored reason; that
  one names no address, the page's names the masked one.
- **Framework words for the board's «Abo»** (a hand-over may be anything): list «Nicht angelegt. Nochmals versuchen.»,
  window «Die Person hat bestätigt, die Anmeldung für «…» konnte aber nicht angelegt werden. Grund: … (Versuch n).» — after a
  release «Die Anmeldung für «…» ist freigegeben, konnte aber nicht angelegt werden. Grund: … (Versuch n).».
- **«Eingabe»** shows a project form's fields under their payload keys («Beschenkte person»): the contract has no labels.
- **The cap's sentence** says when the next mail is possible («Wieder möglich ab …»), and the window already says it
  instead of asking.
- **`tests/listing.php`** scans `src/SignUp/Ui/` as well (the trait stands there, not below `src/Ui/`).
- **Approved by the owner 2026-12-19:** the list and the window of a sign-up. The other views (release, questions, help,
  dashboard, the person's page after a release) are not shown to him one by one (his word the same day: a screen shows its
  worth in the application); they were checked against the board and [`backend-screen.md`](../01-handbook/backend-screen.md)
  without a deviation, he tests them in the application.
- **Open points taken as built 2026-12-19** — not put to the owner one by one, each can change later:
  - the texts of the person's page after a release (above). One of them fits less well: after a release refused for an
    UNDELIVERABLE address it says «Bitte melden Sie sich nochmals an.», but a new sign-up gets no mail while the address
    is blocked;
  - a refused release ends the request (above): the link is used up, the person signs up again;
  - a project form's fields stand in «Eingabe» under their payload keys (a known limit, `newsletter.md` `## pending`);
  - a «Fehler» older than 12 months whose repeat succeeds loses its proof at the next cleanup
    (`newsletter.md` NEWSLETTER-SIGNUP-REPEAT-001).

Board S1 first; §0 Q3 answered 2026-12-18 (roles by config, S11).

- **Code:** `src/SignUp/Ui/` — list, search, window, the actions; the trait `SignUpsControllerTrait`;
  host `packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterSignUpsController.php`; templates
  `res/view/templates/Backend/SignUpsController/` with help (field sections; owner Q5: where an «unzustellbar»
  request is seen; who may release: ADMIN by default, set in the config). Standard list (table rule,
  «Spalten»), the ⋮ per state, an item only where `canReach()` allows it, windows (ADR-047).
- **Config** (`packages/module-backend/src/App/Config/backendConfig.inc.php`, group `newsletter`, S11): no
  `controllerRole` for `NewsletterSignUpsController` (module-backend's ADMIN); `actions`
  `confirmReleaseAction`, `releaseAction`, `repeatAction` ⇒ `AuthRole::ADMIN`, with the comment why they are
  pinned although they equal the baseline.
- **`SignUpRequests`:** `release(int $id, string $origin, string $actor)` — `pending` (expired too,
  decision 8), the hand-over allows it, origin mandatory → units of §2.1 with `confirmed_by = operator`
  (the role is `AccessGuard`'s, before the action — not the service's); `repeat(int $id, string $actor)` —
  `failed`, or `confirmed` older than 10 minutes, claimed by a conditional UPDATE (`attempts` + 1) so two
  operators never repeat at once; `discard(int $id)` — `failed` only, deletes the row and its mail rows.
- **Navigation seed:** the leaf from board S1 (add-only, reaches existing installations).
- **Dashboard:** `NewsletterDashboard` gains «n Anmeldungen fehlgeschlagen» (todo, decision 18).
- **Checks** — signup harness section O (through a host double, the pattern of `module-newsletter-subscribers`
  W): the list per tab and filter, the ⋮ per state, release with and without origin, release over a «no»
  refused with the sentence, release of an expired request, release refused when the hand-over does not
  allow it, resend under and over the cap, repeat after a failure (then `handed_over`), discard, the
  dashboard entry, the help sections. The roles: `AuthService::requiredRole()` with the shipped
  `backendConfig` gives ADMIN for every action of the host; with a `controllerRole` EDITOR added it gives
  EDITOR for the list, resend and discard and still ADMIN for `confirmRelease`, `release`, `repeat`; an
  EDITOR's ⋮ then has no «Freigeben …» and no «Wiederholen», and his hand-made POST to `release` is refused
  by `AccessGuard`.
- **Harnesses to ask for:** `module-newsletter-signup`, `listing` (the list's columns), `navigation-seeds`,
  `backend-dashboard`, `backend-access` (if its fixture lists the backend config's pinned actions).
- **Owner looks at:** the screen against board S1. **Manual check (deploy):** the menu leaf as ADMIN (an
  EDITOR does not see it — the whole list is ADMIN by default); a request of the harness or of a test form:
  the list, «Freigeben …», «Mail erneut senden …».

### Stage 6a — kernel: an action wears another module's layout

**Built 2026-12-19** — the kernel part of §0 Q4 (b), on its own: no sign-up code in it, nothing visible
on any installation until a controller config names the key. Contract and limits: view-layer.md «wearing
another module's layout», LAYOUT-MODULE-001; ADR-064 addendum. Harness `tests/layout-module.php` (group
`kernel`, a fixture module on the real stack, no database). Points settled while building:

- The key is `layoutModule`, in the CONTROLLER layout config: the value is a module key, and the name says
  which module it means. In a module's `layoutConfig` it is not read — no chain of layouts.
- `LayoutManager::getLayoutModule()` is the one question; `LayoutManager`, `HtmlView` (a second default
  namespace for everything but `main`) and `AbstractBaseController` (`site`, `languages`) use it.
- A `body.main` the website's `layoutConfig` pins is not worn — `main` is always the own action's.
- A missing layout module is a 404 out of `html()`, in page and fetch mode. It is asked through
  `ModuleManager::getModuleKeys()`: `hasModule()` THROWS for a missing module that is the configured
  `defaultModule` — `frontend` on stock.
- **For stage 6:** S12 and the stage's text said `hasModule('frontend')`; that call is a 500, not a 404, on
  an installation without module-frontend whose `defaultModule` was left alone — both reworded. `subscribeAction()` (before
  it handles a POST) and `checkAction()` (JSON, never reaches `html()`) check the module keys themselves;
  `thanksAction()` needs no check of its own.
- The admin overlay is not worn; an editor on the sign-up page has no overlay bar there.

### Stage 6 — the default form: an action reached through a navigation entry

**Built 2026-12-19** — module-newsletter-signup 110/0 (new section F), layout-module 27/0. No migration. Points settled
while building:

- **`formLead` is neutral** (owner 2026-12-19): «Neuigkeiten per E-Mail. Sie können den Newsletter jederzeit wieder
  abbestellen.» — the board's sentence promised a shop and a monthly rhythm, which a framework default cannot; a project
  words its own in `signUpTexts`.
- **The four form texts take no placeholder** — the page names its subject itself.
- **The privacy line** is not in the shared partial (board answer 8: unchanged) and not in `SignUpTexts` (a plain sentence
  cannot carry a link): `subscribeAction.tpl.php` puts it in front of the partial's `</form>`, which is where the board draws
  it and works with a project's own partial; its words are UI texts (`newsletter.signup.privacy` with `{$link}`,
  `newsletter.signup.privacyLink`; de, en, fr). «The website's privacy page» = the first ACTIVE navigation entry with the
  action `privacy` in a slot of module-frontend, references skipped. Whether its content document exists is not asked: the
  footer links the same entry.
- **`nav.subscribe`** («Newsletter») comes from the new `res/i18n/{de,en,fr}.json` of the module — live, not seeded. Beside it
  since the merge **`nav.thanks`** («Danke», «Thank you», «Merci»): an entry for the thank-you page showed the raw key in the
  metadata list. Neutral on purpose — the key is `nav.<action>`, and the website's own page `/thanks` has the same action.
- **The redirect is a 303** (the website's contact form answers 302). A thank-you entry that is switched off counts as none.
- **The check for the website comes first in all three actions**, also in `thanksAction()`: one private method, one answer.
- **An exception of `request()`** (no database) is not caught: an error page, the same for every address.
- **A guard-refused blur check** (no `X-CSRF-Token`) answers the kernel's fetch envelope `status: error` with HTTP 200, as
  for every fetch POST — the harness checks that no verdict comes back.
- **Title and meta tags:** without metadata `<title>`, `og:title` and `twitter:title` are the site's name, the description is
  empty; the canonical and hreflang are the alias's. Both pages stand in the backend's metadata list under the website (owner
  2026-12-19, META-LAYOUT-001; harness F14) — the thank-you page only where the project gave it an entry of its own.

Board S3 first; §0 Q1 and Q2 answered 2026-12-18, Q4 confirmed 2026-12-19: the website's layout by
`layoutModule` (stage 6a, built) in `src/Ui/Config/Main/signUpControllerConfig.inc.php`. The first stage a
visitor can reach. *Changed 2026-12-18 (owner): no reserved route `/newsletter`, the blur check, the
website's skeleton.*

- **Code:** `Marketing\NewsletterSignUpForm extends FormDefinition` (one field `email`, required, max 254,
  `autocomplete="email"`; `formKey` `newsletter-signup`; no `checkUrl()` — derived from the routing target,
  §2.4); `src/Ui/Controllers/Main/SignUpController.php` (S10, S12), each action 404 while
  `getModuleKeys()` does not list `frontend` (stage 6a):
  - `subscribeAction()` (GET / POST): `addJs('public-form', 'Z77\\Module\\Frontend')`; `PublicFormHandler`
    with `withRateLimit(3, silent: true)` (decision 13); `process()` calls `request('newsletter', …,
    <language of the request>, [])` and returns true → PRG to the thank-you action's public URL (S10);
  - `thanksAction()` — the thank-you text, the same for every submit (decision 9);
  - `checkAction()` — `PublicFormCheckTrait::blurCheck(new NewsletterSignUpForm())`.
  Templates `res/view/templates/Main/SignUpController/subscribeAction.tpl.php` (heading, lead,
  `partials/publicForm` of `Z77\Module\Frontend`, as module-member's login page) and `thanksAction.tpl.php`;
  the layout by `src/Ui/Config/Main/signUpControllerConfig.inc.php` with `'layoutModule' => 'frontend'` (stage 6a). Texts `formHeading`,
  `formLead`, `thanksHeading`, `thanksText` in `SignUpTexts` — the lead says plainly what the yes is for
  (R4); the button and the field messages are the partial's kernel keys (`form.submit`, the validator's).
  `composer.json`: module-frontend under `suggest` (S12).
- **Config** (`newsletterConfig`): NO `reservedRoutes` entry for the form; `controllers.main.SignUpController`
  → `controllerRole` GUEST; the module's page cache stays off (§2.4). Not stateless: the form needs the
  session (CSRF, `FormGuard`). No navigation seed and no alias seed (S10).
- **Checks** — signup harness section F on the real stack, with module-frontend in the temp installation
  and a navigation entry plus alias the fixture creates (e.g. `/anmeldung`): the alias renders the form in
  the website's skeleton (the website's header, `public-form.js` loaded, `data-public-form` and
  `data-check-url="/newsletter/main/sign-up/check"`); the check action: a valid address `{valid: true}`, an
  invalid one the field message, an unknown field 400, a GET 405, a fetch POST without `X-CSRF-Token`
  refused, the answer the same for a known and an unknown address; a valid submit → 303 to the thank-you
  URL (the fixture's `frontend-route` entry, and without it the convention path) and one request; the same
  answer for an unknown address, a known one, an unsubscribed one, an undeliverable one and one over the cap
  (same status, same target, same bytes of the thank-you page); honeypot and too fast → the same answer, no
  request; the fourth submit of a session → the same answer, no request; a missing CSRF token → the form
  again; an invalid address → the field error; the alias under `/fr/` → language `fr` on the request; a
  website alias `/newsletter` of the fixture still reaches its own page (nothing reserved); without
  module-frontend → the three actions 404.
- **Harnesses to ask for:** `module-newsletter-signup`; `stateless-action` not (the form is not stateless,
  F1 unchanged by this stage); `form-post-csrf` only if the form's CSRF path differs from the kernel's (not
  planned); under §0 Q4 (b) the kernel harness of stage 6a and `site-identity`.
- **Owner looks at:** the form and thank-you page against board S3 on a test installation where he created
  the navigation entry and alias himself (Webseiten › Navigation and «Nav Alias»), the blur check on a wrong
  address, then the whole flow once with his own address (mail redirect): form → mail → page → «Bestätigen» →
  Marketing-Datensätze.
  **Manual check (deploy):** a navigation entry `newsletter` / `main` / `sign-up` / `subscribe` with an alias
  of the project's choice renders the form in the website's look; leaving the field with a wrong address
  shows the message before «Senden»; a submit lands on the thank-you page; the request is on the list.

### Stage 7 — retention

**Built 2026-12-19** — module-newsletter-signup 112/0 (new section D; E4, A4, A8, A13a/b, A14 and one fixture row of Q
adjusted). One migration, `Version20261219100000`: the index `idx_signup_mail_request` on `signup_mail (request_id)`.
Built beside stage 4 (in parallel): the harness creates the confirmed and handed-over rows itself. On the merged tree it
also opens the page of a request the sweep deleted: before «Link abgelaufen», after 404 «Link ungültig» (D10). Points
settled while building:

- **One rule, one place:** `SignUpRequestRepository::deleteOverdue($now, $limit)`, used by the job and by the sweep; the
  two periods are the job's constants. Per state one look-up and ONE `DELETE` over both tables that asks the whole
  condition again — a request released in between stays, with its mail rows (harness D7).
- **At exactly 30 days / 12 months the row goes;** a second earlier it stays. The end of a proof counts from
  `confirmed_at`, not from the submit; a refused hand-over is `handed_over` too (S4) and goes with the same rule.
- **`confirmed_at` NULL on a `handed_over` row → never deleted:** without a confirmation time no end is known. No code
  path writes such a row; if one exists, somebody has to look at it.
- **The database subtracts the months, not PHP:** on a 29.2. PHP's `-12 months` is the 1.3. of the year before and
  would delete a proof a day early; `DATE_SUB` stops at the 28.2.
- **The index was measured** (MariaDB 11.4, one mail row per request): a batch of 100 took 43 / 419 / 1 988 ms with
  2 000 / 20 000 / 100 000 requests without it and locked the whole of `signup_mail` meanwhile — a submit of another
  visitor waited; with it 1 to 2 ms and no wait. The look-up needs no new index: `created_at` is asked beside
  `confirmed_at`, so (state, created_at) serves it.
- **The sweep** runs at the end of every `request()` that did not throw (an identical submit too), after the unit and the
  address's lock, up to 100 rows over both states together (`SignUpRequests::SWEEP`). A failure is logged and does not
  reach the visitor. Inside a caller's open unit of work it does nothing — its locks would last until the caller's commit;
  the next request or the job takes the rows.
- **Not touched:** the rendered confirmation mail in the outbox holds the address beyond the request
  (MAILING-RETENTION-001).

- **Job** `signup-retention` («Anmeldungen aufräumen», `SignUp\Jobs\SignUpRetentionJob`, `runAs`
  `CRON_JOB`, NO `defaultSchedule` — it deletes, jobs.md): not confirmed → deleted 30 days after the submit
  (owner Q3 a); handed over → the row deleted 12 months after the confirmation (Q3 b; the payload is gone
  since stage 4); `failed` and an interrupted `confirmed` → never by the job (decision 19); their
  `signup_mail` rows with them. Batches of 500, `again()` when the budget ends; idempotent. Constants
  `PENDING_DAYS = 30`, `PROOF_MONTHS = 12`.
- **The sweep at every new request** (decision 19): `request()` deletes up to 100 overdue rows of the same
  rule in its own statement, after its own unit — so the table stays clean while the job is off.
- **Checks** — signup harness section D: each state at the boundary (a day before, a day after); a
  `failed` row of two years stays; the sweep; the job's budget and `again()`; a deleted request's link →
  404.
- **Harnesses to ask for:** `module-newsletter-signup`.
- **Owner looks at:** Service › Jobs lists the job without a schedule. **Manual check (deploy):** set a
  schedule per installation (operator's step, as `newsletter-retention`).

### After the merge — two findings of an independent review (2026-12-19)

- **A repeat lifted a «no» given after the click.** The click on Monday, the hand-over failed, a «no» on Wednesday, the
  operator's «Nochmals versuchen …» on Friday: `byPerson()` took the «no» away. It now asks
  `MarketingRecords::refusedSince()` behind the writers' lock and refuses with `withdrawnText`; the page has
  `pageWithdrawnText`. Compared to the second, both times from PHP's clock; in the same second the «no» counts. A «no»
  from before the click is lifted as before, one the person took back since does not count. The other runs of a
  hand-over: an interrupted one goes through the same `repeat()`; a link opened again starts none; an operator's
  release asks `operatorRefusal()` every time. Not covered: a second «no» of an address that held one before the click —
  its time is not stored (NEWSLETTER-SIGNUP-NO-001).
- **An exception while a request is stored was a 500.** `SignUpController` logs it and the form shows its ordinary error.
- **The same sign-up again sends the mail again** (owner 2026-12-19; ADR-064, second addendum). `request()` finds the open
  request (`openIdentical()`, a plain read — a locking one over the hash would lock the gap beside it), locks it by its id
  (`lockOpen()`, shared with the resend) and queues its mail (`mailAgain()`). Settled while building:
  - the 24 hours are counted on the request's own last mail, besides the hand-over's cap (`MAIL_AGAIN_SECONDS`);
  - the validity starts anew with the mail (`renewLink()`, after the outbox took it), never shorter than before; the
    same link, no new secret; a submit that sends no mail writes nothing, not even another mail note;
  - `OVERDUE` of `pending` asks for an expired link as well — the request could be older than 30 days with a valid link;
  - the page of an expired link names the hand-over's hours, not the time since the first submit;
  - the history says «Nochmals angemeldet, Mail erneut gesendet» / «Besucher» («… Mail gesendet» for a first mail);
  - texts: a section in the list's help, the end of the link in the window's help, the 24 hours in the help of «Freigeben …»,
    and one sentence more on the thank-you page (board S3, answer 7): «Eine weitere E-Mail senden wir frühestens 24 Stunden
    nach der letzten.» — the person's pages that say «melden Sie sich nochmals an» lead there. Approved by the owner 2026-12-19.

### Stage 8 — docs and release

**Built 2026-12-20** — docs, three help texts and one code comment; no code changed, no migration. The release itself
(version, tag) is the owner's. «Sign-up contract v1» in the module README holds a complete module `courses` (form, hand-over,
entity, pages). It ran in a throw-away project installed from the skeleton with composer, on MariaDB 11.4, over HTTP and
with the real cron pass: form → blur check → submit → mail → page → click → booking and marketing record; also the refusal,
a release, a repeat (one booking, not two), an address with a «no» released by the operator (booked, stays «nein») and the
cap of three mails an hour. The default form ran there as well, with entry, alias and thank-you entry
(written into the navigation files, not clicked together on the screens).

Where the code differs from this plan, the code and the README count:

- no `confirmReleaseAction`: the pinned actions are `releaseAction` and `repeatAction`; `repeat(int $id)` takes no actor;
- «Verwerfen …» and «Nochmals versuchen …» also take a `confirmed` request older than 10 minutes (the process died);
- beyond §4: `SignUpRequest::byPerson()`, the texts `withdrawnText`, `pageWithdrawnText`, `pageReleased…`, and the mail that
  goes again after 24 hours;
- the form's 404 without the website asks `getModuleKeys()`, not `hasModule()` (LAYOUT-MODULE-001).

Not done here: the consuming project is not told yet, and the group `mail` has not run since stage 7's merge
(newsletter.md `## pending`).

- `docs/topics/newsletter.md` — mental model (the request, the hand-over, the default form), flow, screens,
  rules (a hand-over's rules of §4; `consentByPerson()` now has a second caller, the default hand-over's
  person path; the two reserved confirmation routes; the default form reached through a navigation entry,
  not reserved; the roles of the list by config), known issues, pending (R4, the boards' looks, the
  per-installation job); the pending item «public sign-up with double opt-in» closed as ADR-064.
- `docs/topics/security.md` — the two new users of `#[Stateless]` / `#[CapabilityPost]` and the fence.
- `docs/topics/forms.md` — `see also`: a public form that stores a request instead of mailing; one more
  user of the blur check.
- The website's layout for a module's action is documented (stage 6a, view-layer.md); nothing left here.
- Module README — «Sign-up contract v1» (§4), the two confirmation routes, how a project links the default
  form (navigation entry, alias, optionally the thank-you entry), the roles and how to change them, the
  privacy-policy line an installation needs (ADR-064 consequences); the code comment of
  `src/Ui/Config/layoutConfig.inc.php` («cannot borrow the website's layout») was reworded in stage 6a.
- ADR-064 status; `CHANGELOG.md` with an upgrade note (migration, the confirmation routes `/bestaetigung`
  and `/bestaetigung/bestaetigen` — a website page of that name is hidden from then on —, the default form
  appears only after the project adds its navigation entry, the list is ADMIN, the job off);
  `npm run docs:check`.
- The consuming project told of the contract.
- **Harnesses:** none beyond what the stages ran; before the commit of stage 8 the group `mail` once
  (owner's go).

## 7. Not in this plan

- The subscription shop's own hand-over, form and texts — project code, written against §4.
- Language variants of the texts (the defaults are German, as `advertisingTexts`); interests or a name on
  the default form (owner Q8, Q11: interests only through a project's own hand-over).
- Moving `SignUp\` into its own module (ADR-064 Q1 b — when a project without the newsletter asks).
- What the lawyer may add: a stop line in the mail, a longer proof, the wording stored with the proof — each
  an expand-only change after his answer.
- A consent history, an event for a confirmed request, a mail after the hand-over.
- A navigation or alias seed for the default form (owner 2026-12-18: the project chooses menu place and
  path); a role per hand-over (owner 2026-12-18: roles are config per action).

## 8. Check at build

- **MariaDB's `GET_LOCK` re-entry on one connection** — the plan avoids depending on it (one
  `MarketingRecords` instance per confirmation, S6 uses another lock name); if a project's hand-over builds
  its own `MarketingRecords::create()` inside the unit, the second `GET_LOCK` of the same name on the same
  connection must not wait 10 s. Check in section C with a hand-over that does it.
  **Checked 2026-12-20** (throw-away script, MariaDB 11.4.14; no harness section does it, HO13 covers the same instance
  only): a hand-over with its own `MarketingRecords::create()` gave its yes in 0.4 ms, the whole confirmation took 7 ms. The
  inner release takes back one of two holds: the lock stays held until the outer one ends, then it is free.
- **The cost of the identical-submit check and the cap count** under the per-address lock — two indexed
  reads; measure with 10 000 rows. **Checked:** Q24 (10 000 requests and 10 000 mail rows).
- **The outbox's template rendering in a guest request** — read, not run (§2.5); section Q runs it. **Checked:** section Q, and F9 over HTTP on the real stack.
- **The website's partials with a module-newsletter request** (stage 6, after §0 Q4) — read, not run: the
  skeleton's head and header read `$navigationService`, `$metaData`, `$seo`, `$site`, `$languageSwitch`,
  which `AbstractBaseController::html()` sets for every module (185–215); on the convention path
  `$navigation` and `$metaData` are null. Section F renders the page once through the alias and once through
  the convention path. **Checked:** F1 (alias) and F4 (convention path).
