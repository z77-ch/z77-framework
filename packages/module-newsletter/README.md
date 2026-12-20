# z77/module-newsletter

The **newsletter** of z77 (step 4 of the mail plan, [ADR-062](https://github.com/z77-ch/z77-framework/blob/main/docs/02-decisions/adr-062-newsletter-module.md)):
newsletters built from blocks in one layout, templates by copy, a recipient list from a source,
sent through the outbox of `z77/module-mailing` by one job, an unsubscribe page, the marketing records
and a suppression list. No open or click tracking.

Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/module-newsletter`).

## Status

Built in stages (`docs/03-development/newsletter-bauplan.md`). **Stage 1:** the package, the five
tables with their migration, the four registries and the seam classes a project compiles
against. **Stage 2:** rendering (layout `emails/newsletter`, the six built-in blocks,
`Block\MailRenderContext`), the content check, the preview and the test mail. **Stage 3:** sending —
the freeze at the send click (or a scheduled send's due time), the job `newsletter` (`every:1m`)
that queues each send into the outbox in paced chunks, the pre-send check, close / abort / resume /
re-send / «Adresse sperren», `Newsletters::close()` and `Newsletters::draft()`, the optional source
interface `Source\ChecksParameters`. **Stage 4:** the public pages — the unsubscribe page
`GET /abmelden/<token>` (`#[Stateless]`: no session, no cookie) and its capability POST
`/abmelden/bestaetigen/<token>` (`#[CapabilityPost]`: no session, the kernel drops every cookie; the
button and the RFC 8058 one-click of `List-Unsubscribe` — it unsubscribes only with the body field
`List-Unsubscribe=One-Click`, else 400) —, and
`Newsletters::resolveToken()` / `find()` / `recipients()`. **Stage 5:** the backend screens —
Newsletter › Newsletter (list, the window with Inhalt / Empfänger / Versand, test mail and send
dialogs) and Newsletter › Marketing-Datensätze (every address with its answer to advertising, Sperrliste,
paste / CSV import), Newsletter › Anmeldungen (the public sign-ups, ADR-064), a dashboard entry, and
for a project's own button `Newsletters::windowUrl()` / `findBySource()`.

**The advertising page** (ADR-063 decision 17, 2026-12-17): `GET /mail-einstellungen/<token>` and its POST
`/mail-einstellungen/bestaetigen/<token>` — the same pair as the unsubscribe page — let the recipient switch
advertising on or off. The target «Werbung ein- / ausschalten» of the button and image blocks leads there;
a project's own block uses `MailRenderContext::advertisingUrl()`. A yes is taken until 60 days after the send
started and only while the newsletter's links are open, a no always; a yes lifts an earlier unsubscribe,
never an `undeliverable` block. For another look the template `Main/AdvertisingController/_page` is
override-first; for other words no template is copied — a project declares only the texts that differ, the
rest stays the default (the keys: `Marketing\AdvertisingTexts::DEFAULTS`):

```php
// override/z77/module/<a module>/src/App/Config/advertisingTextsConfig.inc.php
return [
    'title'      => 'Produktinformationen und Angebote per E-Mail',
    'question'   => 'Dürfen wir Ihnen Produktinformationen und Angebote an {adresse} senden?',
    'yesHeading' => 'Produktinformationen und Angebote sind eingeschaltet',
];
```

Whole sentences in plain text; `{adresse}` is the masked address, only in `question`, `yesText`, `noText` and
`blockedText`. An unknown key or an empty text fails with the name of the file. The text must say plainly what
the yes is for.
`/mail-einstellungen` is a reserved route, `mail-einstellungen` a reserved name in `newsletterLinks`.

**Retention** (ADR-062 decision 15, 2026-12-07): the job `newsletter-retention` («Newsletter-Empfänger
anonymisieren») anonymises the recipient rows of every newsletter whose send ended more than 12
months ago — the counts stay, e-mail, name, reference and values go; its links then open nothing. It
ships WITHOUT a schedule: switch it on in Service › Jobs (e.g. weekly). The suppression list and the
subscribers are not touched.

**Retention of sign-up requests** (ADR-064 decision 19, 2026-12-19): the job `signup-retention` («Anmeldungen
aufräumen») deletes a public sign-up request nobody confirmed 30 days after the submit (never while its link is valid), a handed-over one 12
months after the confirmation — a failed or interrupted one never. It ships WITHOUT a schedule as well; every
new request deletes up to 100 overdue ones by the same rule, so the table stays clean while it is off.

**Public sign-up** (ADR-064, 2026-12-20): a visitor signs up on the website and gets a mail with a link; only the
click on it counts (double opt-in). The module ships a form for the newsletter, and a project can use the same way for
its own forms — see «Sign-up contract v1» below.

**The marketing record decides who gets a newsletter** (ADR-063, stage 6, 2026-12-17). One record per
e-mail address (`newsletter_subscriber`) holds the person's answer to advertising: yes, no, never asked. Every
newsletter states one of two Arten in the select «Art» on the tab «Empfänger» — «Werbung mit Einwilligung»
(`opt_in`) or «Mitteilung (keine Werbung)» (`service`) — and the gate (`Mail\Exclusions`) asks the record of
every address, whatever source delivered it:

| The address | Advertising | Notice |
|---|---|---|
| has no marketing record | nothing — «kein Marketing-Datensatz» | nothing — «kein Marketing-Datensatz» |
| was never asked | nothing — «Werbung nicht eingeschaltet» | gets it |
| said no | nothing — «abgemeldet» | gets it |
| said yes | gets it | gets it |
| is undeliverable | nothing — «unzustellbar» | nothing — «unzustellbar» |

An excluded recipient stays in the list with the reason. The gate is asked again for every recipient when
the job renders the mail, before a mail is sent again to a corrected address and before the outbox retries one: an
answer given after the send click counts. «Werbung an Kunden» (`customer`) is history: a sent newsletter keeps
showing it, nothing writes it any more, and one that still holds it needs the yes. `kind` (`marketing` |
`service`) is derived from the Art: advertising carries `List-Unsubscribe` and the foot link «Keine weiteren
Nachrichten dieser Art erhalten: Abmelden», a notice has no unsubscribe link.

**Who has a record:** every address a provider lists (`Marketing\AddressProvider`, config key
`marketingAddresses`), whoever the operator adds or imports, whoever answers on the advertising page. Built in,
while `z77/module-contact` is registered: the ACTIVE contacts — the first «Newsletter» address with an e-mail,
else the first main address with one, else the contact's own e-mail. The records are brought up to date before
every recipient list (`MarketingRecords::reconcile()`): a new address is «nie gefragt», an unanswered record
nobody lists any more goes, an answer is never lost. A consent recorded on a contact before this release is
carried over once, with its origin and time, never over a «no». Member accounts without a contact have no
record for now.

**On the contact:** with `z77/module-contact` the contact dialog has a section «Marketing» (`Marketing\ContactMarketingSection`, registered
under that module's `contactSections`): the record of the contact's address — answer, origin, time, the other contacts with the same
address — and «Bearbeiten» into the record's window for a user who may open it.

**The one list «Marketing-Datensätze»** (`subscribers`) is the only source the framework ships; the sources
«Kontakte» (`contacts`) and «Members» (`members`) are gone. With `z77/module-contact` it has the filters «Rolle»
(«Alle» or the holders of one role whose class implements `Z77\Module\Contact\Roles\ListsContacts`) and «Gruppe»
(«Alle» or one contact group with its sub-groups); both set, one contact must meet both. A stored group that was
deleted blocks the send. Placeholders `{vorname}` and `{briefanrede}` come from the record.

**Built-in blocks (seven):** Überschrift (`heading`), Text (`text`), Bild (`image`), Bild und Text
(`image-text`), Spalten (`columns`, since 2026-12-06 — `docs/03-development/newsletter-sources-bauplan.md`
stage 5), Button (`button`), Trennlinie (`divider`). «Spalten» is two columns side by side, each an
optional photo, a heading, a text and a link (on the photo, else on the heading); two fixed table
cells of 258 px that stay side by side on a phone and get narrower — no stacking, no third column
(ADR-062 addendum 2026-12-06).

The public pages render in the module's lean skeleton (`html-public-skeleton`, no script); a project
restyles them by overriding `src/Ui/Config/layoutConfig.inc.php` or the templates under
`res/view/templates/Main/UnsubscribeController/`. A project's own recipient link follows the same
shape — a `#[Stateless]` GET that changes nothing and a separate `#[CapabilityPost]` POST that
resolves the token again and writes only when `mayChange()` (`docs/topics/security.md`, rule
«capability POST»); the reference is the `/bestellung/<token>` fixture in `tests/module-newsletter.php`.

Rendering uses the template helpers (`e()`, `raw()`): a CLI script that renders a newsletter
outside `vendor/bin/z77-run` calls `Bootstrap::loadTemplateHelpers()` after `pullUpServices()`
first, like any template mail from the command line.

## The seams

Each is a key of the module config plus the extension file `App/Config/<key>Config.inc.php` of
any module, merged over all modules — a project registers under its own override path without
copying a framework file.

| Key | Holds | Contract |
|---|---|---|
| `newsletterSources` | key ⇒ class | `Source\RecipientSource` → `iterable<Source\RecipientCandidate>`; built-in `subscribers` (contract v1.2, below) |
| `newsletterBlocks` | list of classes | `Block\MailBlock` / `Block\AbstractMailBlock`, `type()` unique; optional `Block\DescribesBlock`: `description()`, one sentence the editor shows |
| `newsletterLinks` | name ⇒ `['path' => '/…/{token}', 'label' => …]` | `Block\MailRenderContext::linkUrl($name)` |
| `newsletterListeners` | list of classes | `NewsletterListener::handle(NewsletterEvent)` |
| `marketingAddresses` | key ⇒ class | `Marketing\AddressProvider` → `iterable<Marketing\MarketingAddress>`; built-in `contacts` |
| `signUpHandOvers` | key ⇒ class | `SignUp\SignUpHandOver` / `SignUp\AbstractSignUpHandOver`; built-in `newsletter` («Sign-up contract v1») |
| `signUpTexts` | key ⇒ text | the sentences of form, mail and confirmation page that differ from `SignUp\SignUpTexts::DEFAULTS` |

The service a project calls: `Newsletters::create()` → `resolveToken()`, `find()`, `recipients()`,
`close()`, `draft()` (a new draft from project code, copied from a template or — without `$copyOf`
— from the newest newsletter of the source whose send has STARTED, never a draft), `templates()`
(every template, newest first — find one by title, hand its id to `draft()`), `lastOfSource()`
(what `draft()` would copy), `findBySource()` (the newsletters of a source by a stored parameter),
`deleteDraft()` (below) and the static `windowUrl()` (the backend window's address); a token resolves to a
`RecipientAccess` (`mayChange()` = open and not a test). A
source may also implement `Source\ChecksParameters` (`problems(array $parameters, ?int $newsletterId)`,
the id null before the newsletter exists) — its problems block the send.

**Deleting a project's record with its draft** (2026-12-20) — `deleteDraft(int $newsletterId): void` deletes a DRAFT with its
manual exclusions and its test rows, by the same rule as the screens' «Löschen …». Inside an open unit of work it joins: both
go, or neither. Call it first, catch the refusal outside:

```php
try {
    $em->getTransaction(Job::class)->run(function () use ($em, $job): void {
        Newsletters::create()->deleteDraft($job->getNewsletterId());
        $em->remove($job);
    });
} catch (\LogicException $e) {
    $error = $e->getMessage();   // German, for the operator; nothing was deleted
}
```

- `\LogicException`: scheduled, sending, sent or closed — or a template. Caught INSIDE `run()`, the unit of work is rolled back all
  the same (`TransactionRolledBackException`). Entities loaded before a refusal are detached: load them again.
- An id that no longer exists is no error — there is nothing left to delete.
- It is judged on the row as it is now, under its lock, which holds until the outermost `run()` ends: a send or a schedule started
  in another window comes first (then the deletion is refused) or waits and is refused itself. Keep the unit of work short.
- A record stored by the File driver (`#[Entity('file')]`) cannot join — `getTransaction()` refuses it, and its removal is never rolled
  back. Call `deleteDraft()` first, on its own, then delete the record; should that fail, the same click again finishes it.

**Source contract v1.2** (2026-12-17, ADR-063) — no signature changed, the behaviour did:

- The marketing record of a candidate's ADDRESS decides (the table above), never the source. A candidate whose
  address has no record gets nothing. Several candidates of one address (different references, one mail each)
  pass or fail together.
- A project whose recipients are not active contacts registers a provider, or its newsletter reaches nobody:

  ```php
  // override/z77/module/<a module>/src/App/Config/marketingAddressesConfig.inc.php
  return ['contracts' => \App\Marketing\ContractAddresses::class];
  ```

  The class implements `Marketing\AddressProvider::addresses(): iterable` and yields
  `new MarketingAddress($email, $name, $firstName, $language, $letterSalutation)` for ALL its addresses at every
  call — it runs in the backend and in the cron process, without session or request — and THROWS when it cannot: a
  shorter list would remove unanswered records. A consent the project already holds goes in as `consentSource:` and
  `consentAt:` (both, or it counts as none).
- `RecipientCandidate::$basis` is accepted, checked and not read — deprecated, like `BASIS_*` and
  `basisOfKind()`. `RecipientSource::kind()` says one thing: the Art a NEW draft starts with.
- `Newsletters::draft(…, basis: 'customer')` creates an `opt_in` draft; so does a copy of a «Werbung an Kunden».
- `Marketing\MarketingRecords::create()` is the public service of the records: `answer($email)` (`yes` | `no` |
  `never_asked` | null = no record), `fields($id)`, `lists()`.

A listener runs where the event happens, so it must not count on a request: `recipients-frozen`,
`queued`, `sent` and `closed` come from a backend request or the cron job, and `unsubscribed` comes
from the unsubscribe POST (`#[CapabilityPost]`) — that listener **runs without a session**: no
current user, no CSRF token, no flash, no cookie (the kernel dropped them), no session service
registered. It reads the event, nothing else.

## Sign-up contract v1

New 2026-12-20 ([ADR-064](https://github.com/z77-ch/z77-framework/blob/main/docs/02-decisions/adr-064-newsletter-sign-up.md)).
All classes are in the namespace `Z77\Module\Newsletter\SignUp\`.

### What happens

1. A visitor submits a form. The form calls `SignUpRequests::request()`, which stores a **request** and queues a mail with a
   link. Every valid submit gets the same answer, whatever the address — the page must not tell a stranger who is known here.
2. The link `GET /bestaetigung/<token>` shows what is being confirmed and one button. Opening it changes nothing, so a mail
   scanner confirms nothing.
3. The button posts to `/bestaetigung/bestaetigen/<token>`. The click is stored, then the **hand-over** of the form runs: the
   class that does what was signed up for. The module's own one, `newsletter`, gives the marketing record its yes.
4. The operator sees every request in Newsletter › Anmeldungen: «wartet», «nicht bestätigt», «Fehler» or «erledigt».

Both addresses are **reserved routes** of every installation with this module: a website page or alias `/bestaetigung` is hidden.

### Before the first form goes live

- **Migrate:** `php vendor/bin/z77-db migrate`.
- **Run the cron** (`php <project>/cron/run.php`, every minute). The mail waits in the outbox (Service › Postausgang) until the
  job `mail-outbox` sends it; without the cron nobody gets a link.
- **Set the installation's address** (`canonicalBaseUrl` in `config/client/systemConfig.inc.php`). The link is built from it;
  empty = no mail.
- **On a test installation** (DEBUG on — the state of a fresh installation —, or another host) a mail goes only to the address
  in `redirectAllTo` of `config/client/mail.inc.php`; without one the list says «keine · Testbetrieb».
- **Switch on the job** `signup-retention` («Anmeldungen aufräumen») in Service › Jobs › «Zeitplan setzen», e.g.
  `weekly@mon,03:45`. It ships without a schedule.
- **Extend the privacy policy.** The installation now stores: the e-mail address, the fields of the form, the language, the
  times of the submit and of the confirmation; and deletes them after the times below. Say so on the website's privacy page.
- **Ask a lawyer.** Whether the confirmation mail must name a way to stop further ones, and whether 12 months of proof are
  enough, is open (ADR-064, R4). The module does not answer it.

### Use the module's form (newsletter, one field)

Needs `z77/module-frontend` (without it the pages answer 404). Nothing appears by itself; in the backend:

1. Webseiten › Navigation, «+ Eintrag»: Modul `newsletter`, Group `main`, Controller `sign-up`, Action `subscribe`, in a
   slot of the website. The menu word is the UI text `nav.subscribe` («Newsletter»).
2. Navigation › Nav Alias, «+ Alias»: an alias for it, e.g. `/newsletter` — free to choose, nothing is reserved.
3. Optional: a second entry with the Action `thanks` in the slot «Ohne Menü» and an alias, e.g. `/newsletter/danke`. Without it
   the thank-you page has the address `/newsletter/main/sign-up/thanks`.
4. Webseiten › Metadaten: title and description of both pages.
5. Say what the newsletter is and how often it comes — the person says yes to exactly this sentence:

```php
// override/z77/module/<a module>/src/App/Config/signUpTextsConfig.inc.php
return ['formLead' => 'Neue Rezepte, einmal im Monat. Sie können den Newsletter jederzeit wieder abbestellen.'];
```

Under the button stands a line with a link to the privacy page: the first active navigation entry of the website with the
Action `privacy`. No such entry, no line.

All keys, with their default and the placeholders each one may hold, are `SignUpTexts::DEFAULTS` and `::PLACEHOLDERS`
(`form…` and `thanks…` the form, `mail…` the mail, `page…` the confirmation page). Plain text, whole sentences; an unknown key,
an empty text or a placeholder the text does not know fails with the name of the file. There is one set of texts, in one
language, and the mail goes out in the installation's default language.

### Write an own form and hand-over

A hand-over is one class and one line of config. With the form around it, this is a complete module `courses`: a visitor books
a course and may tick the newsletter; the booking exists only after the click. All files are under
`override/z77/module/courses/`; `composer.json` gets `"Z77\\Module\\Courses\\": ["override/z77/module/courses/src/"]` under
`autoload.psr-4`, then run `composer install` and `php vendor/bin/z77-db setup` (it writes and runs the table's migration).

`src/App/Config/coursesConfig.inc.php`

```php
<?php
namespace Z77\Module\Courses\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Courses\CourseSignUp;
use Z77\Module\Courses\Entities\CourseBooking;

return [
    'viewArea'         => false,                  // no area of its own: the page wears the website's layout
    'moduleRole'       => AuthRole::GUEST,
    'groupDefaults'    => ['main' => 'booking'],
    'cache'            => ['enabled' => false],   // a cached form would hand one visitor's CSRF token to the next
    'doctrineEntities' => [CourseBooking::class],
    'signUpHandOvers'  => ['course' => CourseSignUp::class],
];
```

`src/Ui/Config/Main/bookingControllerConfig.inc.php`

```php
<?php
return ['layoutModule' => 'frontend'];
```

`src/BookingForm.php`

```php
<?php
namespace Z77\Module\Courses;

use Z77\Shared\Forms\FormDefinition;

final class BookingForm extends FormDefinition
{
    public const COURSES = ['bread' => 'Brot backen', 'cheese' => 'Käse machen'];

    public function formKey(): string
    {
        return 'course-booking';
    }

    public function fields(): array
    {
        return [
            'name'       => ['label' => 'Name', 'autocomplete' => 'name', 'rules' => ['required' => true, 'max' => 100]],
            'email'      => ['label' => 'form.field.email', 'type' => self::TYPE_EMAIL, 'autocomplete' => 'email', 'rules' => ['required' => true, 'max' => 254, 'email' => true]],
            'course'     => ['label' => 'Kurs', 'type' => self::TYPE_RADIO, 'options' => self::COURSES, 'rules' => ['required' => true]],
            'newsletter' => ['label' => 'Ich möchte den Newsletter erhalten.', 'type' => self::TYPE_CHECKBOX],
        ];
    }
}
```

`src/Ui/Controllers/Main/BookingController.php`

```php
<?php
namespace Z77\Module\Courses\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\JsonResponse;
use Z77\Core\Http\Response\RedirectResponse;
use Z77\Module\Courses\BookingForm;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Shared\Controller\PublicFormCheckTrait;
use Z77\Shared\Forms\PublicFormHandler;

final class BookingController extends AbstractBaseController
{
    use PublicFormCheckTrait;

    protected function bookAction(): HtmlResponse|RedirectResponse
    {
        $this->layoutManager->addJs('public-form', 'Z77\\Module\\Frontend', 'footer', true);

        $form = PublicFormHandler::create(new BookingForm())->withRateLimit(3, silent: true);
        $sent = $form->process(static function ($valid): bool {
            try {
                SignUpRequests::create()->request('course', $valid->get('email'), DI::getRequest()->getLanguage(), [
                    'name'       => $valid->get('name'),
                    'course'     => $valid->get('course'),
                    'newsletter' => $valid->isChecked('newsletter'),
                ]);
            } catch (\Throwable $e) {
                error_log('BookingController: ' . $e::class . ': ' . $e->getMessage());

                return false;   // not stored: the form again, with its ordinary error
            }

            return true;        // always the same answer, whatever became of the address
        });
        if ($sent) {
            return $this->redirect(localizedUrl('/courses/main/booking/thanks'), 303);
        }

        return $this->html(['pageTitle' => 'Kurs buchen'] + $form->viewContext());
    }

    protected function thanksAction(): HtmlResponse
    {
        return $this->html(['pageTitle' => 'Fast geschafft']);
    }

    /** The check of one field when the visitor leaves it. */
    protected function checkAction(): JsonResponse
    {
        return $this->blurCheck(new BookingForm());
    }
}
```

`src/CourseSignUp.php`

```php
<?php
namespace Z77\Module\Courses;

use Z77\Core\DI;
use Z77\Module\Courses\Entities\CourseBooking;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver;
use Z77\Module\Newsletter\SignUp\HandOverResult;
use Z77\Module\Newsletter\SignUp\SignUpRequest;

final class CourseSignUp extends AbstractSignUpHandOver
{
    public function title(): string
    {
        return 'Kursbuchung';
    }

    // Optional — what differs from the defaults (168 hours, one mail a day, no release, no lines):
    public function linkHours(): int { return 48; }
    public function mailCap(): array { return [3600 => 3, 86400 => 6]; }
    public function allowsRelease(): bool { return true; }
    public function summary(array $payload): array
    {
        return [BookingForm::COURSES[$payload['course']] ?? 'Kurs nicht mehr im Angebot', 'für ' . $payload['name']];
    }

    public function handOver(SignUpRequest $request, MarketingRecords $records): HandOverResult
    {
        $em      = DI::getUnifiedEntityManager();
        $booking = $em->getRepository(CourseBooking::class)->findOneBy(['requestId' => $request->id]);
        if ($booking === null) {   // a repeat finds what the first run created
            if (!isset(BookingForm::COURSES[$request->payload['course']])) {   // the payload may be days old
                return HandOverResult::refused('Dieser Kurs wird nicht mehr angeboten.');
            }
            $booking = new CourseBooking($request->id, $request->payload['course'], $request->payload['name'], $request->email);
            $em->persist($booking);
            $em->flush();
        }
        if ($request->payload['newsletter']) {
            self::newsletter($request, $records);
        }

        return HandOverResult::done('Kursbuchung #' . $booking->getId());
    }

    /** The yes to the newsletter; an address that cannot take it still gets its booking. */
    private static function newsletter(SignUpRequest $request, MarketingRecords $records): void
    {
        $name = $request->payload['name'];
        if ($request->byPerson()) {
            if (!$records->refusedSince($request->email, $request->confirmedAt)) {
                $records->consentByPerson($request->email, $request->origin, $name, $request->language, $request->confirmedAt);
            }
        } elseif ($records->operatorRefusal($request->email) === null) {
            $records->recordConsent($request->email, $name, $request->language, $request->origin, $request->confirmedAt, $request->actor, new \DateTimeImmutable());
        }
    }
}
```

`src/Entities/CourseBooking.php`

```php
<?php
namespace Z77\Module\Courses\Entities;

use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;

#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'course_booking')]
class CourseBooking
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'request_id', unique: true)] private int $requestId,
        #[ORM\Column(length: 32)] private string $course,
        #[ORM\Column(length: 100)] private string $name,
        #[ORM\Column(length: 254)] private string $email,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
```

`res/view/templates/Main/BookingController/bookAction.tpl.php`

```php
<section class="fe-section fe-section--form">
    <div class="fe-container"><h1 class="fe-section__title"><?= e($pageTitle) ?></h1></div>
</section>
<?= $this->partial('partials/publicForm', [
    'form' => $form, 'fields' => $fields, 'errors' => $errors, 'formError' => $formError,
    'checkUrl' => $checkUrl, 'csrfToken' => $csrfToken,
], 'Z77\\Module\\Frontend') ?>
```

`res/view/templates/Main/BookingController/thanksAction.tpl.php`

```php
<section class="fe-section">
    <div class="fe-container">
        <h1 class="fe-section__title"><?= e($pageTitle) ?></h1>
        <p class="fe-section__lead">Sie erhalten in Kürze eine E-Mail mit einem Link. Erst mit dem Klick darauf ist der Kurs gebucht.</p>
    </div>
</section>
```

`res/i18n/de.json`

```json
{ "nav.book": "Kurs buchen" }
```

Then a navigation entry — Modul `courses`, Group `main`, Controller `booking`, Action `book` — and an alias, as above.

In a module that exists already, the registry line can stand alone in its extension file:

```php
// override/z77/module/<a module>/src/App/Config/signUpHandOversConfig.inc.php
return ['course' => \Z77\Module\Courses\CourseSignUp::class];
```

**The service** — `SignUpRequests::create()->request(string $handOverKey, string $email, string $language, array $payload): void`

- Returns nothing, on purpose: there is nothing to tell the visitor. Never read `signup_request` to say more.
- An unknown key throws `\InvalidArgumentException` (a programming error). A failing database throws too — catch it, as above.
- `$payload` holds the validated values and must be JSON-encodable. It is deleted from the request once the hand-over is done.
- The same submit again (same key, address and payload) while the first is still open makes no second request. Its mail goes again at
  the earliest 24 hours after the last one, with the same link, valid anew. Another payload is another request with its own mail.
- A form on a page that is cached must switch the cache off for it: the page holds the visitor's CSRF token.

**The hand-over** — the interface `SignUpHandOver`; `AbstractSignUpHandOver` has every default, so `title()` and `handOver()` are enough

| Method | Means | Default |
|---|---|---|
| `title(): string` | what is signed up for; in the mail, on the page, in the list | — |
| `linkHours(): int` | validity of the link in hours, 1 to 168 | 168 |
| `mailCap(): array` | seconds ⇒ the most confirmation mails to one address in that time; every window holds | `[86400 => 1]` |
| `allowsRelease(): bool` | may the operator confirm for the person («Freigeben …»), e.g. after a phone call | `false` |
| `summary(array $payload): array` | plain-text lines on the confirmation page, escaped; never in the mail | `[]` |
| `handOver(SignUpRequest $request, MarketingRecords $records): HandOverResult` | does it | — |

The registry key is lower-case kebab of at most 32 characters, the class has a constructor without arguments. A wrong key, a
class without the interface, a value out of range or a key declared twice with different classes fails with the name of the file.
A class may implement `Source\OptionalSource`: while `available()` is false it is left out.

**`SignUpRequest`** (read-only): `id` · `email` (trimmed, lower-case) · `language` (of the submit) · `payload` · `confirmedBy`
(`SignUpRequest::PERSON` | `OPERATOR`; `byPerson()`) · `origin` (`signup:<id>`, or what the operator typed when he released it) ·
`confirmedAt` · `actor` (the operator, empty for a person).

**`HandOverResult`** — `done(string $reference)`, shown on the operator's list, or `refused(string $reason)`, shown to the person
on the page and on the list; 1 to 500 characters each. An exception means «Fehler»: the click stays stored, the page says «wir
melden uns», and the operator can run it again («Nochmals versuchen …»).

**Rules for `handOver()`**

1. It may run more than once for the same request. Store `$request->id` with what you create (unique) and look it up first.
2. It runs inside one unit of work of the framework: throw, and everything it wrote is rolled back. What cannot be rolled back —
   a call to another service, a record of the File driver — does not belong in it.
3. It runs without a session: no current user, no flash, no CSRF token.
4. Check the payload again; the link may be a week old.
5. Give the yes to advertising only through the `$records` you receive:
   - the PERSON confirmed: `consentByPerson($email, $origin, $name, $language, $confirmedAt)`, but first ask
     `refusedSince($email, $confirmedAt)` — a run repeated days later must not lift a «no» given since. It answers
     `MarketingRecords::DONE`, `ALREADY` or `BLOCKED` (undeliverable);
   - the OPERATOR released: `operatorRefusal($email)` (null = allowed, else the reason in German), then `recordConsent(…)`.
     An operator never lifts a «no».
6. Never put a typed value into a mail: it would go to an address nobody has confirmed.

### Who may do what

Newsletter › Anmeldungen is for ADMIN. The entry is in `backendConfig` of `z77/module-backend`, group `newsletter`:

```php
'NewsletterSignUpsController' => [
    'actions' => [
        'releaseAction' => AuthRole::ADMIN,   // «Freigeben …»: gives somebody else's yes
        'repeatAction'  => AuthRole::ADMIN,   // «Nochmals versuchen …»: runs the hand-over again
    ],
],
```

`'controllerRole' => AuthRole::EDITOR` beside `actions` opens the list, «Mail erneut senden …» and «Verwerfen …» to the editor; the
two pinned actions stay ADMIN until you change them one by one. A project does this in
`override/z77/module/backend/src/App/Config/backendConfig.inc.php`. An override replaces the whole file, so copy the package's
file, change the entry, and compare the copy after every update (`docs/01-handbook/customize-business-module.md` §1.2).

### How long a request is kept

| Request | Deleted |
|---|---|
| not confirmed | 30 days after the submit, never while its link is valid |
| done or refused | 12 months after the confirmation — until then it proves the yes |
| failed or interrupted | never by itself; the operator repeats or discards it |

The job does it, and every new request deletes up to 100 overdue ones. The yes itself stands in the marketing record and stays.

## Requirements

- PHP ≥ 8.4, `z77/kernel`, `z77/persistence-doctrine`, `z77/module-mailing`, `z77/module-dms`,
  `z77/module-mandator` (all ^2.0) with a database.
- Optional: `z77/module-contact` — every active contact has a marketing record; the filters «Rolle» and «Gruppe»; the section «Marketing» in the contact dialog.
- Optional: `z77/module-frontend` — the public sign-up form stands in the website's layout; without it the form answers 404.

## Enabling it in a project

`composer require z77/module-newsletter`, register
`"Z77\\Module\\Newsletter\\": ["override/z77/module/newsletter/src/"]` in the project's
`autoload.psr-4`, `composer install`, then `php vendor/bin/z77-db migrate`.

## Documentation

- Topic (current state, rules, open items): `docs/topics/newsletter.md`
- Decisions: ADR-062, ADR-063 (the marketing record), ADR-064 (the public sign-up); build plans: `docs/03-development/newsletter-bauplan.md`, `docs/03-development/newsletter-sources-bauplan.md`, `docs/03-development/marketing-record-bauplan.md`, `docs/03-development/newsletter-sign-up-bauplan.md`
- Harnesses: `tests/module-newsletter.php`, `tests/module-newsletter-subscribers.php`, `tests/module-newsletter-signup.php`

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
