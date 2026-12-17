# z77/module-newsletter

The **newsletter** of z77 (step 4 of the mail plan, [ADR-062](https://github.com/z77-ch/z77-framework/blob/main/docs/02-decisions/adr-062-newsletter-module.md)):
newsletters built from blocks in one layout, templates by copy, a recipient list from a source,
sent through the outbox of `z77/module-mailing` by one job, an unsubscribe page, a subscriber list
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
paste / CSV import), a dashboard entry, and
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

**The Art per newsletter** (2026-12-06, `docs/03-development/newsletter-sources-bauplan.md` stage 1,
ADR-062 addendum 2026-12-06 (2)): every newsletter states one of three Arten — «Werbung mit
Einwilligung» (`opt_in`), «Werbung an Kunden» (`customer`), «Mitteilung (keine Werbung)» (`service`)
— in the select «Art» on the tab «Empfänger», on every source. The source reports per recipient what
it can prove; whom the Art does not cover stays in the list, excluded «keine Einwilligung» / «keine
Kundenbeziehung». `kind` (`marketing` | `service`) is derived from the Art: both advertising Arten
carry `List-Unsubscribe`, the foot link «Keine weiteren Nachrichten dieser Art erhalten: Abmelden»,
and an unsubscribe keeps them away; a Mitteilung has no unsubscribe link.

**The source «Kontakte»** (`contacts`, 2026-12-07, `docs/03-development/newsletter-sources-bauplan.md`
stage 3): every ACTIVE contact of `z77/module-contact` — a composer `suggest`, not a `require`; without
it (or while it is not registered) the source is not offered (`Source\OptionalSource`, internal).
Parameter «Rolle»: «Alle Kontakte» or the holders of one role another module registers whose class
implements `Z77\Module\Contact\Roles\ListsContacts` («Debitor», «Kreditor»). Parameter «Gruppe»
(2026-12-08, with a module-contact that has contact groups — also while the tree is empty): «Alle
Gruppen» or one group, shown by its path («Kunden › Schweiz › Deutsch»), its sub-groups included;
group AND role. A stored group that was deleted blocks the send («Die gewählte Gruppe gibt es nicht
mehr — bitte eine andere wählen.», `Source\ChecksParameters`). The address: the first
«Newsletter» address with an e-mail, else the first main address with one, else the contact's own
e-mail; none → listed, excluded «keine E-Mail-Adresse». The basis per contact: a consent recorded on
the contact → `opt_in`; else holding a role whose `provesCustomer()` is true (an active debtor or
creditor profile) → `customer`; else `none`. Placeholders `{vorname}`, `{briefanrede}` (the
address's «Briefanrede», `LetterSalutation`); reference `contact:<id>`. Contacts sharing one address
get ONE mail (the strongest basis, then the lowest id). 2 queries + at most one per listing role; a
group adds 2.

**The source «Members»** (`members`, 2026-12-07, `docs/03-development/newsletter-sources-bauplan.md`
stage 4): every ACTIVE account of `z77/module-member` (one read of `framework/member/accounts.json`)
— a composer `suggest`, not a `require`; without it (or while it is not registered) the source is not
offered (`Source\OptionalSource`). No parameters. The basis of every account is `none` (an account
records no consent and no customer relationship): a members newsletter is a «Mitteilung» — a new
draft starts as one (`kind()` = service); with an advertising Art everyone is excluded «keine
Einwilligung». Name = first + last name, language = the account's (else the default), placeholders
`{vorname}` and `{briefanrede}` (the greeting of the language alone — an account has no salutation);
reference `member:<id>`. A project's own pause of a membership (ADR-038) is not known here — a
project that must leave paused members out registers its own source.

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

## The four seams

Each is a key of the module config plus the extension file `App/Config/<key>Config.inc.php` of
any module, merged over all modules — a project registers under its own override path without
copying a framework file.

| Key | Holds | Contract |
|---|---|---|
| `newsletterSources` | key ⇒ class | `Source\RecipientSource` → `iterable<Source\RecipientCandidate>`; built-in `subscribers`, `contacts` and `members` (contract v1.1, below) |
| `newsletterBlocks` | list of classes | `Block\MailBlock` / `Block\AbstractMailBlock`, `type()` unique |
| `newsletterLinks` | name ⇒ `['path' => '/…/{token}', 'label' => …]` | `Block\MailRenderContext::linkUrl($name)` |
| `newsletterListeners` | list of classes | `NewsletterListener::handle(NewsletterEvent)` |

The service a project calls: `Newsletters::create()` → `resolveToken()`, `find()`, `recipients()`,
`close()`, `draft()` (a new draft from project code, copied from a template or — without `$copyOf`
— from the newest newsletter of the source whose send has STARTED, never a draft), `templates()`
(every template, newest first — find one by title, hand its id to `draft()`), `lastOfSource()`
(what `draft()` would copy), `findBySource()` (the newsletters of a source by a stored parameter)
and the static `windowUrl()` (the backend window's address); a token resolves to a
`RecipientAccess` (`mayChange()` = open and not a test). A
source may also implement `Source\ChecksParameters` (`problems(array $parameters, ?int $newsletterId)`,
the id null before the newsletter exists) — its problems block the send.

**Source contract v1.1** (2026-12-06, additive — a v1 source keeps working unchanged):

- `RecipientCandidate` takes a LAST optional argument `basis`: `RecipientCandidate::BASIS_OPT_IN`
  (`opt_in`, an explicit consent), `BASIS_CUSTOMER` (`customer`, an existing customer relationship)
  or `BASIS_NONE` (`none`); another string throws. `null` = the mapping of the source's `kind()`:
  `marketing` → `opt_in`, `service` → `none`. The newsletter takes a candidate whose basis covers its
  Art (`opt_in` needs `opt_in`; `customer` needs `customer` or `opt_in`; `service` takes everyone).
- `RecipientSource::kind()` stays: it is the Art a NEW draft of the source starts with (`marketing`
  → «Werbung mit Einwilligung», `service` → «Mitteilung») and the basis of a candidate without one.
  The source never restricts the operator's choice of the Art.
- `NewsletterView::$basis` (`opt_in` | `customer` | `service`; a LAST optional constructor argument,
  null → derived from `$kind`). `Newsletters::draft()` takes a LAST optional `$basis`: an explicit
  value beats the copied newsletter's Art, which beats the source's default.

A listener runs where the event happens, so it must not count on a request: `recipients-frozen`,
`queued`, `sent` and `closed` come from a backend request or the cron job, and `unsubscribed` comes
from the unsubscribe POST (`#[CapabilityPost]`) — that listener **runs without a session**: no
current user, no CSRF token, no flash, no cookie (the kernel dropped them), no session service
registered. It reads the event, nothing else.

## Requirements

- PHP ≥ 8.4, `z77/kernel`, `z77/persistence-doctrine`, `z77/module-mailing`, `z77/module-dms`,
  `z77/module-mandator` (all ^2.0) with a database.
- Optional: `z77/module-contact` — the source «Kontakte»; `z77/module-member` — the source «Members».

## Enabling it in a project

`composer require z77/module-newsletter`, register
`"Z77\\Module\\Newsletter\\": ["override/z77/module/newsletter/src/"]` in the project's
`autoload.psr-4`, `composer install`, then `php vendor/bin/z77-db migrate`.

## Documentation

- Topic (current state, rules, open items): `docs/topics/newsletter.md`
- Decision: ADR-062; build plans: `docs/03-development/newsletter-bauplan.md`, `docs/03-development/newsletter-sources-bauplan.md`
- Harnesses: `tests/module-newsletter.php`, `tests/module-newsletter-subscribers.php`

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
