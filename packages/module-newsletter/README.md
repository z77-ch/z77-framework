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

## Requirements

- PHP ≥ 8.4, `z77/kernel`, `z77/persistence-doctrine`, `z77/module-mailing`, `z77/module-dms`,
  `z77/module-mandator` (all ^2.0) with a database.
- Optional: `z77/module-contact` — every active contact has a marketing record; the filters «Rolle» and «Gruppe»; the section «Marketing» in the contact dialog.

## Enabling it in a project

`composer require z77/module-newsletter`, register
`"Z77\\Module\\Newsletter\\": ["override/z77/module/newsletter/src/"]` in the project's
`autoload.psr-4`, `composer install`, then `php vendor/bin/z77-db migrate`.

## Documentation

- Topic (current state, rules, open items): `docs/topics/newsletter.md`
- Decisions: ADR-062, ADR-063 (the marketing record); build plans: `docs/03-development/newsletter-bauplan.md`, `docs/03-development/newsletter-sources-bauplan.md`, `docs/03-development/marketing-record-bauplan.md`
- Harnesses: `tests/module-newsletter.php`, `tests/module-newsletter-subscribers.php`

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
