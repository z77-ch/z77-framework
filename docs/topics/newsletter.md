# newsletter

2026-12-16

## entry

1. `packages/module-newsletter/src/Newsletters.php` — the service a project calls: `draft()`, `find()`, `recipients()`, `resolveToken()`, `close()`, `templates()`, `lastOfSource()`, `findBySource()`, `windowUrl()`
2. `packages/module-newsletter/src/Source/RecipientSource.php` — the source contract (v1.1 with `RecipientCandidate::$basis`); every recipient list comes through it
3. `packages/module-newsletter/src/Sending/NewsletterSending.php` — the freeze at the send click, the job's pass (settle → pace → queue chunk), abort / resume / re-send / close / «Adresse sperren»

## file map

SOURCE=/packages/module-newsletter/composer.json
SOURCE=/packages/module-newsletter/README.md
SOURCE=/packages/module-newsletter/src/App/Config/newsletterConfig.inc.php
SOURCE=/packages/module-newsletter/data/framework/routing/navigation.d/module-newsletter.json
SOURCE=/packages/module-newsletter/res/migrations/Version20261204162334.php
SOURCE=/packages/module-newsletter/res/migrations/Version20261205100000.php
SOURCE=/packages/module-newsletter/res/migrations/Version20261205160000.php
SOURCE=/packages/module-newsletter/res/migrations/Version20261206120000.php
SOURCE=/packages/module-newsletter/res/migrations/Version20261216120000.php
SOURCE=/packages/module-newsletter/src/Entities/Newsletter.php
SOURCE=/packages/module-newsletter/src/Entities/NewsletterRecipient.php
SOURCE=/packages/module-newsletter/src/Entities/NewsletterExclusion.php
SOURCE=/packages/module-newsletter/src/Entities/NewsletterSubscriber.php
SOURCE=/packages/module-newsletter/src/Entities/NewsletterSuppression.php
SOURCE=/packages/module-newsletter/src/Repositories/NewsletterRepository.php
SOURCE=/packages/module-newsletter/src/Repositories/NewsletterRecipientRepository.php
SOURCE=/packages/module-newsletter/src/Repositories/NewsletterExclusionRepository.php
SOURCE=/packages/module-newsletter/src/Repositories/NewsletterSubscriberRepository.php
SOURCE=/packages/module-newsletter/src/Repositories/NewsletterSuppressionRepository.php
SOURCE=/packages/module-newsletter/src/Newsletters.php
SOURCE=/packages/module-newsletter/src/NewsletterView.php
SOURCE=/packages/module-newsletter/src/RecipientView.php
SOURCE=/packages/module-newsletter/src/RecipientAccess.php
SOURCE=/packages/module-newsletter/src/NewsletterEvent.php
SOURCE=/packages/module-newsletter/src/NewsletterListener.php
SOURCE=/packages/module-newsletter/src/NewsletterListeners.php
SOURCE=/packages/module-newsletter/src/NewsletterLinks.php
SOURCE=/packages/module-newsletter/src/Registry/ModuleDeclarations.php
SOURCE=/packages/module-newsletter/src/Source/RecipientSource.php
SOURCE=/packages/module-newsletter/src/Source/RecipientCandidate.php
SOURCE=/packages/module-newsletter/src/Source/RecipientSources.php
SOURCE=/packages/module-newsletter/src/Source/ChecksParameters.php
SOURCE=/packages/module-newsletter/src/Source/OptionalSource.php
SOURCE=/packages/module-newsletter/src/Source/SubscriberSource.php
SOURCE=/packages/module-newsletter/src/Source/ContactSource.php
SOURCE=/packages/module-newsletter/src/Usage/NewsletterContactUsage.php
SOURCE=/packages/module-newsletter/src/Source/MemberSource.php
SOURCE=/packages/module-newsletter/src/Block/MailBlock.php
SOURCE=/packages/module-newsletter/src/Block/AbstractMailBlock.php
SOURCE=/packages/module-newsletter/src/Block/MailBlocks.php
SOURCE=/packages/module-newsletter/src/Block/MailRenderContext.php
SOURCE=/packages/module-newsletter/src/Block/MailImage.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/BuiltinBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/HeadingBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/TextBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/ImageBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/ImageTextBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/ColumnsBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/ButtonBlock.php
SOURCE=/packages/module-newsletter/src/Block/Builtin/DividerBlock.php
SOURCE=/packages/module-newsletter/src/Mail/NewsletterRenderer.php
SOURCE=/packages/module-newsletter/src/Mail/ContentCheck.php
SOURCE=/packages/module-newsletter/src/Mail/Exclusions.php
SOURCE=/packages/module-newsletter/src/Mail/LiveList.php
SOURCE=/packages/module-newsletter/src/Mail/DraftMails.php
SOURCE=/packages/module-newsletter/src/Mail/DmsImages.php
SOURCE=/packages/module-newsletter/src/Mail/MailEnvironment.php
SOURCE=/packages/module-newsletter/src/Mail/MailSetup.php
SOURCE=/packages/module-newsletter/src/Sending/NewsletterSending.php
SOURCE=/packages/module-newsletter/src/Sending/SendCheck.php
SOURCE=/packages/module-newsletter/src/Jobs/NewsletterJob.php
SOURCE=/packages/module-newsletter/src/Jobs/NewsletterRetentionJob.php
SOURCE=/packages/module-newsletter/src/Editing/NewsletterDrafts.php
SOURCE=/packages/module-newsletter/src/Tokens/RecipientTokens.php
SOURCE=/packages/module-newsletter/src/Tokens/RecipientResolver.php
SOURCE=/packages/module-newsletter/src/Unsubscribe/Unsubscriptions.php
SOURCE=/packages/module-newsletter/src/Unsubscribe/QueuedMails.php
SOURCE=/packages/module-newsletter/src/Unsubscribe/SuppressionRetryVeto.php
SOURCE=/packages/module-newsletter/src/Ui/Controllers/Main/UnsubscribeController.php
SOURCE=/packages/module-newsletter/src/Ui/Config/layoutConfig.inc.php
SOURCE=/packages/module-newsletter/src/Ui/NewsletterControllerTrait.php
SOURCE=/packages/module-newsletter/src/Ui/NewsletterListing.php
SOURCE=/packages/module-newsletter/src/Ui/SendStatus.php
SOURCE=/packages/module-newsletter/src/Ui/Subscribers/SubscribersControllerTrait.php
SOURCE=/packages/module-newsletter/src/Ui/Subscribers/SubscriberImport.php
SOURCE=/packages/module-newsletter/src/Ui/Subscribers/SuppressionListing.php
SOURCE=/packages/module-newsletter/src/Dashboard/NewsletterDashboard.php
SOURCE=/packages/module-newsletter/res/view/templates/emails/newsletter.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/html-public-skeleton.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Main/UnsubscribeController/pageAction.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/NewsletterController/edit.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/NewsletterController/_recipients.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/NewsletterController/_tabcount.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/NewsletterController/send.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/NewsletterController/edit.help.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/SubscribersController/list.help.tpl.php
SOURCE=/packages/module-newsletter/res/view/templates/Backend/Guide/newsletterFlow.help.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterSubscribersController.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/blockEditor.tpl.php
SOURCE=/packages/kernel/shared/src/Mail/Placeholders.php
SOURCE=/packages/kernel/shared/src/Mail/MailDoor.php
SOURCE=/packages/kernel/shared/src/Attributes/Stateless.php
SOURCE=/packages/kernel/shared/src/Attributes/CapabilityPost.php
SOURCE=/packages/module-contact/src/Roles/ListsContacts.php
SOURCE=/tests/module-newsletter.php
SOURCE=/tests/module-newsletter-subscribers.php
SOURCE=/docs/02-decisions/adr-062-newsletter-module.md
SOURCE=/docs/03-development/newsletter-bauplan.md
SOURCE=/docs/03-development/newsletter-sources-bauplan.md

## mental model

`z77/module-newsletter` (ADR-062) sits on top of module-mailing's outbox: a newsletter is a list of blocks rendered into ONE layout (`emails/newsletter`), sent to the recipient list of ONE source. In a draft the list is computed LIVE; at the send click (or a scheduled send's due time) it is FROZEN into `newsletter_recipient` rows, and the job `newsletter` renders and queues them chunk by chunk into the outbox, which sends them throttled. Every newsletter states its Art (`basis`); every candidate carries what its source can prove for that person, and one rank comparison decides who is reached. Unsubscribe and «undeliverable» live on one suppression list per address. A project plugs in through four registries (sources, blocks, links, listeners) without overriding a framework file.

- **Tables** (five, migration `Version20261204162334` + four expand-only ones): `newsletter` (content as blocks JSON, source key + parameters, `basis` + derived `kind`, state, `secret`, `links_until`, `scheduled_at`, `send_started_at`, `redirect_to`, `is_template`), `newsletter_recipient` (the frozen snapshot row, state, reason, outbox source; test rows state `test`), `newsletter_exclusion` (manual exclusions of a draft, e-mail + reference), `newsletter_subscriber` (since 2026-12-16 with `letter_salutation`, the «Briefanrede»), `newsletter_suppression` (reason `unsubscribed` | `undeliverable` + flag `unsubscribed`).
- **A new newsletter of the screens is written only on its first «Speichern»** («Weg 1», owner 2026-12-08, ADR-062 addendum 2026-12-08 (2)): every entry point opens the window on a TRANSIENT draft (`NewsletterDrafts::buildBlank()` / `buildCopy()`, never persisted); `createFrom()` checks content AND recipients, then writes once. Project code's `Newsletters::draft()` still creates at once.
- **States:** newsletter `draft → scheduled → sending → sent`, plus `closed`; content frozen from `scheduled`. Recipient `excluded`, `pending`, `queued`, `sent`, `failed`, `test` (never queued, never counted).
- **Sources** (`newsletterSources`, key ⇒ class): `subscribers` («Abonnenten», `kind()` marketing, active rows only; placeholder `{briefanrede}` = the subscriber's «Briefanrede», else the greeting of his language alone — the rule and the name of `contacts`, `LetterSalutation`, owner 2026-12-16), `contacts` («Kontakte», module-contact; parameters «Rolle» and — with a module-contact that has contact groups, also while the tree is empty — «Gruppe»: «Alle Gruppen» or ONE group by its path («Kunden › Schweiz › Deutsch»), its sub-groups included, ANDed with the role; a stored group that was deleted blocks through `ChecksParameters` «Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.», the window shows it as «— nicht mehr vorhanden —» and a save refuses it — ui-patterns K8, 2026-12-08), `members` («Members», module-member, active accounts, no parameters), a project's own. `contacts` / `members` implement the internal `Source\OptionalSource` — skipped while their package is not installed AND registered (composer `suggest`, never `require`).
- **The Art** (`newsletter.basis`, select «Art» on tab «Empfänger», every source): `opt_in` «Werbung mit Einwilligung», `customer` «Werbung an Kunden», `service` «Mitteilung (keine Werbung)». `kind` is derived (`opt_in` / `customer` → `marketing`, `service` → `service`) and means only «advertising or not».
- **Candidate basis** (`RecipientCandidate::$basis`, contract v1.1): `opt_in` | `customer` | `none`; `null` = mapping of the source's `kind()` (`marketing` → `opt_in`, `service` → `none`). Contacts: recorded consent → `opt_in`, else a `ListsContacts` role with `provesCustomer()` (active debtor OR creditor profile) → `customer`, else `none`. Members: always `none`.
- **The rank rule** (`Mail\Exclusions::apply()`): candidate `none` 0 < `customer` 1 < `opt_in` 2; the Art needs 2 / 1 / 0; below → «keine Einwilligung» (`opt_in`) or «keine Kundenbeziehung» (`customer`). One reason per candidate, precedence: source's own `excludedReason` (final) → «manuell ausgeschlossen» → suppression → basis. Excluded candidates stay visible with their reason.
- **Suppression (Q5):** `undeliverable` keeps every mail away; `unsubscribed` keeps both advertising Arten away, never a `service` mail. One refusal per address for all advertising; a later consent on a contact does not lift it. The suppression is re-checked per recipient when the job renders; the basis is not (it is part of the frozen list). A mail already QUEUED in the outbox is withdrawn when its address is suppressed (ADR-062 addendum 2026-12-12, `Unsubscribe\QueuedMails`): an unsubscribe cancels the address's waiting marketing rows, «Adresse sperren» every row; the recipient settles `failed` «Abgemeldet — nicht gesendet.» / «Adresse gesperrt — nicht gesendet.». A manual «Erneut senden» of a failed newsletter mail in the outbox asks the suppression again (`SuppressionRetryVeto`, declared in `newsletterConfig` → `outboxRetryVetoes`, mailing.md MAILING-RETRY-VETO-001).
- **The new draft's Art:** the source's `kind()` mapping (`marketing` → `opt_in`, `service` → `service`); a copy keeps the original's; a source change without fitting fields resets to the new default; `draft()`: explicit `$basis` > copied > source default.
- **Seven built-in blocks** (`newsletterBlocks`): `heading`, `text`, `image`, `image-text`, `columns` («Spalten»: two fixed 258 px cells, side by side on every client, no stacking, no third column), `button`, `divider`. Each renders an HTML and a text half with the same number of URLs (`URI_COUNT_ODD`).
- **Placeholders** (`Z77\Shared\Mail\Placeholders`, shared with document mails): replaced after render in ONE pass, known names only; an unknown name blocks the send naming the block; an empty value is a counted warning; a placeholder in a URL field is refused.
- **Images:** the logo is the inline slot; a content photo is a REMOTE `<img>` — a derived file (≤ 1200 px, re-encoded) in the module's public DMS partition «Newsletter», one folder per newsletter, `?v=` token, canonical host (`Mail\DmsImages`; mail.md newsletter exception). Only a publicly delivered JPEG / PNG / GIF may be picked.
- **Tokens are derived, never stored:** `{recipientId}.{base64url HMAC-SHA256(secret, purpose|id)}`, purposes `link`, `unsubscribe`, `test`; the preview's transient recipient (id 0) carries the inert `vorschau`. Recipient links live until `close()` / `links_until`; the unsubscribe link as long as the recipient row. An anonymised row resolves to null.
- **Test mail** goes at once through `Mailer` (test row, `test` tokens, subject prefix). **Mail redirect:** a send from a non-production door (`MailDoor`) is stamped `redirect_to` at the click — a test send (`isTest`); without `redirectAllTo` it is refused.
- **Outbox source** per recipient `newsletter:<id>/<recipientId>`, a re-send `…/<recipientId>/<n>`; queueing is idempotent (sources `deliveriesOf()` already knows are only marked). Chunk pacing: a newsletter queues only while fewer than `OutboxSettings::batchSize` of its mails wait.
- **Retention (decision 15):** the job `newsletter-retention` («Newsletter-Empfänger anonymisieren», `Jobs\NewsletterRetentionJob`, NO schedule — the operator switches it on) anonymises every recipient row, test rows included, of a newsletter `sent` / `closed` whose send ended (`sent_at`, else `closed_at`) more than 12 months ago (`RETENTION_MONTHS`, a constant): e-mail `anonymized-<id>@invalid`, name / reference / values / `reason` / `test_to` emptied, `anonymized_at` set; state and `excluded_reason` stay, so the counts do. Never a newsletter `sending`, never a `pending` row (both conditions in the one UPDATE — a re-send cannot race it). Batches of 500, `again()` when the budget ends; idempotent. Its tokens resolve to null (the unsubscribe page: 404 «Link ungültig»), a re-send and «Adresse sperren» refuse it. Untouched: the suppression list, the subscribers, a draft's manual exclusions, the outbox rows (MAILING-RETENTION-001).
- **Events** (`newsletterListeners`, one `handle(NewsletterEvent)`): `recipients-frozen` (after the rows commit, BEFORE `sending` — guaranteed before the first render), `queued`, `sent` (once), `closed`, `unsubscribed`. Announced after commit; a throwing listener is logged and stops nothing.
- **Deleting a contact — newsletter's `contactUsage` provider** (owner decision 2026-12-09, contact.md «the contact-usage registry»): `Usage\NewsletterContactUsage`, registered in `newsletterConfig` → `contactUsage`. A send NEVER blocks (`blockers()` is []). `release()` (inside the contact's deletion): the recipient rows keep their own copy (e-mail, name, language, values, state) and lose the link — `NewsletterRecipientRepository::unlinkReference(ContactSource::reference($id))` sets the reference to `deleted:<row id>` (unique per row, so two deleted contacts with the same e-mail in one send never collide on `uniq_newsletter_recipient`); a pending row of a running send still goes out. The draft exclusions `contact:<id>` go (`NewsletterExclusionRepository::removeByReference()`). The suppression list (keyed by e-mail) is NOT touched — an unsubscribed / blocked address stays blocked. Both writes refuse '' (every subscriber row) and follow DOCTRINE-TX-006 / -008 (refused on a rollback-only unit of work, marking it on failure). The retention job anonymises the unlinked rows like any other.

## flow

```text
draft (live list: source → dedupe e-mail+reference → Exclusions::apply)
  └─ «Senden …» dialog: SendCheck (blocking: content, list, mail setup, door, runner heartbeat > 180 s
     or job off; warnings: empty placeholders; counts, duration, «Art: …»)
     «Senden als»: the user's identities (first preselected), re-checked with choose(); none → no button
       ├─ «n E-Mails senden» (green, `when=at`) → scheduled for «Senden am» (the identity stored with it) → job freezes at due time («Planung aufheben» → draft)
       └─ «Sofort senden» (`when=now`) → freeze now (the identity stored with the claim)
freeze: claim (send_started_at, redirect stamp, «Senden als») + one row per candidate → commit
  → recipients-frozen listeners → sending
job `newsletter` (every:1m) per sending newsletter:
  settle queued rows from deliveriesOf() → pace (< batchSize waiting) → per recipient:
  suppression re-check → render (throw = «nicht versendbar: …») → OutboxService::problems()
  → queueBatch (List-Unsubscribe on marketing, withSender = the stored identity) → `queued` → all terminal → sent (`sent` once)
  → closes at links_until
```

- Unsubscribe (page, one-click, backend «Abmelden …») → suppression committed → `QueuedMails::withdraw(e-mail, marketing)`: waiting outbox rows of the address's queued marketing recipients cancelled, recipient `failed` «Abgemeldet — nicht gesendet.» (a row the outbox already picked up is not caught). «Adresse sperren» → the same for every Art, «Adresse gesperrt — nicht gesendet.».
- «Versand abbrechen»: waiting outbox rows cancelled, not-yet-queued recipients `failed` «Versand abgebrochen — nicht gesendet.», newsletter `sent`; «Versand fortsetzen» takes exactly those up again (same content).
- `close()`: idempotent, cancels waiting mails («Newsletter abgeschlossen — nicht gesendet.»), `closed` event; a scheduled one closes unsent; a draft refuses.
- «Erneut senden» (also to a corrected address) and «Adresse sperren» (S3) from a failed recipient.

## screens

- Menu area «Newsletter» (navigation seed, sort 3, after «Kontakte»), role `EDITOR`; hosts in module-backend `Controllers/Newsletter/` (ADR-018), the area's help in `Backend/Guide/newsletterFlow.help`.
- **Newsletter › Newsletter:** list with tabs Entwürfe · Geplant/Versand · Gesendet · Vorlagen, action cell «+ Wie letzter Newsletter | ▾» (Leer, Aus Vorlage …, Aus Newsletter …). Each of them, «Kopieren» (⋮ and the action row) and «Neuer Newsletter aus Vorlage» open `add?from=last|empty|copy&copy=<id>[&fresh=1]` — the window of an UNSAVED newsletter («Neuer Newsletter»): its form posts to `add` with the build in `_from` / `_copy` / `_fresh`, «Testmail …» / «Senden …» disabled «Erst nach dem ersten Speichern», no tab «Versand», the «Senden» checkboxes and «Alle auswählen» disabled, no `data-window-entity` but `data-nl-window="new-<hex>"` (every id keyed on it), the preview without the blocks with a picture (a line says so); the first «Speichern» writes it and the saved window replaces the new one (`open-window` replace), the list reloads. Window (ADR-047) with action row «Speichern» · «Testmail …» · «Senden …» (both dialogs with «Senden als»; both act on the SAVED newsletter and wait while the window holds unsaved changes — core.js `data-dirty-locks`, title «Erst speichern — …», owner 2026-12-08; the server refuses a test mail without subject or block, `DraftMails::sendTest()`); the tab «Empfänger n» shows the count line's number, also for unsaved fields (the region's answer replaces it), none for a refused combination; tabs «Inhalt» (shared `partials/blockEditor`, placeholder chips copy to the clipboard, preview for a chosen recipient — «Vorschau für» waits while the window holds unsaved changes, `data-dirty-locks`, owner 2026-12-08), «Empfänger» (Quelle, Art, the source's parameters, count line, live list with the «Senden» SELECTION checkbox and «Alle auswählen» in its head — below; ONE fetch region that follows its fields through a GET that writes nothing, F-22), «Versand» (status card, recipient list with state and ⋮, «n fehlgeschlagene erneut senden», «Abschliessen …»). **«Spalten»** (table rule 7, list-columns-bauplan C4, 2026-12-09) on the newsletter list: «Titel» fixed; Betreff · Empfänger · Status (`status`) · Versand (`send`) · Geändert (`updated`) choosable, one choice for every tab. **Where a send is found** (owner 2026-12-16): the column «Versand» holds the planned time, then the time it was sent («Status» is the word alone); a planned or sent newsletter's window always opens on the tab «Versand» (its address may still name the draft's tab), the card says «Geplant für Mi 16.12. 10:50, an n Empfänger» (n = the list NOW, computed again at its time); the flash names the list's tab «Geplant / Versand»; the tab «Empfänger» points to «Versand». **Send dialog:** ONE time, one green button (NEWSLETTER-SENDTIME-001): «Senden am» is filled with now + 5 minutes (server clock) and «n E-Mails senden» sends at that time; a time that has passed by the click is refused with a new proposal, an empty one is refused too; «Sofort senden» is the secondary button under the field; the green one is the form's first submit button, so Enter never sends at once. **Exception — the two lists IN THE WINDOW offer none** (the live list `newsletter-live`, the recipients of a send `newsletter-sent`): table rule 7's «a list inside a dialog» — «Übernehmen» is a page-mode POST answered by a page load, which would close the window and lose a new, not yet saved newsletter (Weg 1); the recipients of a send also have fewer than three choosable columns. Their Name / E-Mail (and Status) are `fixed`, the others carry no id — nothing of them is choosable, so a hand-made POST cannot hide a cell their rows always render; the trait still builds all three definitions through `ColumnChoice::apply()` (the scan, listing.md).
- **«Senden» in the live list = the shared selection checkbox** (owner 2026-12-09: who receives is a SELECTION for the send, not an on/off property — backend-screen.md §4 table rule 5a; a `be-switch` until then): the first leading cell, `be-choice` as in the invoice list's «Fakturieren …» selection, joined by `form=` to the window's own empty form `newsletter-live-select-<key>` (`NewsletterListing::selectionForm()`; no name — the region's «follow» ignores it). Ticked = gets the mail, unticked = excluded by hand; each click saves at once (`exclude`, `data-fetch-toggle`, unchanged). Locked rows (`NewsletterListing::isSelectable()` false: the source's own reason, the Sperrliste, the Art) are disabled with the reason as title. The head «Alle auswählen» (`Column::checkAll()`, `partials/listHead` with `checkAll`) is a SAVING selection (core.js `data-check-all-post`, listing.md): ONE POST `exclude-all?id=…&<the list's search, sort, page>` `{value}` — the server takes the stored newsletter's live list, narrows it by the list's search (`f_name`, `f_email`), ALL pages, and ticks / unticks every selectable candidate (`NewsletterDrafts::setExcludedAll()`, one flush; locked ones never change); the answer replaces the whole list (`replace-html` of `[data-nl-live]`) and the tab count. Same rules as the row: a draft only (refused while scheduled / sending / sent), never a template, a fetch POST (the kernel's CSRF check). The head says all / none / some for the whole searched list (`data-check-all-more`: the selectable rows of the other pages). While the fields are unsaved, or in a new window, the head and the rows are disabled with «Erst nach «Speichern»» / «Erst nach dem ersten Speichern».
- **Newsletter › Abonnenten:** list + tab «Sperrliste», action cell «+ Abonnent | ▾» (Adressen einfügen / CSV importieren …); import preview by «Prüfen», «Übernehmen» bound to the preview by a fingerprint; Name, Briefanrede and Sprache editable, address and consent read-only after creation; the CSV import reads the column «Briefanrede» (not «Anrede»), the paste import does not, an existing subscriber stays as it is; an address on the Sperrliste skipped / refused; «Von der Sperrliste nehmen …» only on `undeliverable` and narrows a flagged row back to `unsubscribed`. **«Spalten»** (list-columns C4, 2026-12-09) on both tabs, each its own choice: Abonnenten — «E-Mail» fixed, Name · Briefanrede (`letter`) · Sprache (`language`) · Status · Einwilligung choosable; Sperrliste — «E-Mail» fixed, Grund · Seit (`since`, the default sort — it stays the order while hidden) · Herkunft (`origin`) choosable.
- **Public pages** (reserved routes, guest, own lean skeleton `html-public-skeleton`, no script): `GET /abmelden/<token>` `#[Stateless]` (shows, changes nothing), `POST /abmelden/bestaetigen/<token>` `#[CapabilityPost]` (button + RFC 8058 one-click; unsubscribes only with the body `List-Unsubscribe=One-Click`, else 400; 303 → page `?erledigt=1`; 409 a test link; its GET → 303). Both send `Referrer-Policy: no-referrer` as a header. Writes the suppression row `unsubscribed` (origin `newsletter:<id>`) and turns an active subscriber `unsubscribed`.
- Dashboard (`NewsletterDashboard`): urgent = a send that should move while the runner has problems; todo = failed recipients of the last 14 days.

## rules

- When a project needs its own recipients, blocks, recipient links or listeners → MUST register them in the extension file `App/Config/<key>Config.inc.php` of its own module (`newsletterSourcesConfig`, `newsletterBlocksConfig`, `newsletterLinksConfig`, `newsletterListenersConfig`) or its module config; MUST NOT override `newsletterConfig.inc.php`
- When a source delivers a candidate → MUST set `RecipientCandidate::$basis` to what it can PROVE for that person (`opt_in` only with a recorded consent, `customer` only with an existing customer relationship, else `none`); MUST NOT leave out persons the newsletter's Art does not cover — the framework excludes them visibly with the reason
- When a source must keep a person out for its own reason → MUST deliver the candidate with `excludedReason` (final, shown in the list; the operator cannot re-include it); MUST NOT expect the operator's Art to override it
- When a source takes parameters → MUST declare them in `parameters()` (block schema format) and read the NORMALIZED values `recipients()` receives; when a combination is unreadable → MUST return German sentences from `Source\ChecksParameters::problems(array, ?int $newsletterId)` (they block the send); MUST NOT parse form input
- When a select parameter's options come from data the operator can delete (contact groups, a project's rounds) → MUST keep the field in `parameters()` even when no option but «all» is left (`normalize()` drops a key the schema lost — a stored choice would silently become «all») and MUST refuse a stored value that is no option any more in `ChecksParameters::problems()`; MUST NOT fall back to «all» for it (ui-patterns K8: `ContactSource` «Gruppe»)
- When writing a source, block or listener → MUST work without session, request or current user (they run in the cron process and in session-less requests); a listener on `unsubscribed` MUST read only the event
- When a block links to a project page for the recipient → MUST use `MailRenderContext::linkUrl($name)` with a name registered in `newsletterLinks`; MUST NOT build a token URL, put a placeholder into a URL field or type a link as text
- When a block renders → MUST return a text half (`renderText()`) with exactly as many URLs as the HTML half has links (`URI_COUNT_ODD`), inline styles only, no `<style>`; MUST report content faults in `problems()` (blocking) and throw only for a fault of ONE recipient («nicht versendbar»)
- When a block shows a picture → MUST use `MailRenderContext::image($documentId)` (the derived public file) or the layout's logo slot; MUST NOT link any other remote image or put a recipient identifier into an image URL
- When a project builds a recipient-link page → MUST build TWO actions: a `#[Stateless]` GET without `#[HttpMethod]` that changes nothing, and a `#[CapabilityPost]` POST that resolves the token again (`Newsletters::resolveToken()`) and writes only when `RecipientAccess::mayChange()`, answering 303 to the GET; MUST NOT add `#[Csrf]`, start a session or use a flash message (reference: the `/bestellung/<token>` fixture in `tests/module-newsletter.php`)
- When a newsletter or its test mail is sent → MUST sign it with «Senden als» of the user who clicks (mail.md «sender identities»: `partials/senderIdentityField` in the dialog, `SenderIdentities::choose()` on the POST, refuse on null) and hand it to `NewsletterSending::send()` / `DraftMails::sendTest()`; MUST NOT copy an identity from another newsletter or a template, fall back to another user's, or send when the user has none. A re-send and «Versand fortsetzen» keep the identity stored at the click
- When a screen offers a NEW newsletter (empty, copied, from a template) → MUST open it unsaved through `add` (a transient build) and write it only on «Speichern» through `NewsletterDrafts::createFrom()` (content and recipients checked first, one write); MUST NOT persist at the click (`NewsletterDrafts` has no persisting `blank()` / `copy()` any more), MUST NOT render a new window with `data-window-entity` or with the id 0 as a DOM key (`new-<hex>`, `newsletterRef()`)
- When a screen changes the manual exclusions of many candidates at once («Alle auswählen») → MUST compute the candidates on the server (the stored newsletter's live list, narrowed by the list's own search) and write them through `NewsletterDrafts::setExcludedAll()`, leaving out every candidate `NewsletterListing::isSelectable()` refuses; MUST NOT accept a list of addresses or references from the client
- When project code needs a newsletter → MUST create it with `Newsletters::draft()` and link it with `Newsletters::windowUrl()` / `findBySource()` (it creates at once on purpose — the screens' «Weg 1» does not apply); MUST NOT send from code (there is no public `send()` — the operator checks and sends in the dialog) and MUST NOT hard-code the backend path
- When changing a newsletter's Art or source in code → MUST go through `Newsletter::setBasis()` / `changeSource()` (they keep `kind` derived); MUST NOT write `newsletter.basis` or `newsletter.kind` alone
- When code decides about unsubscribe, `List-Unsubscribe` or the foot link → MUST read `kind` (`marketing` = advertising); MUST read `basis` only in the accept rule (`Exclusions::apply()`)
- When an operator asks to re-admit an unsubscribed address → MUST NOT delete or narrow its suppression row; only the person can take it back by a new sign-up (not built yet)
- When a project overrides the layout `emails/newsletter` → MUST keep the unsubscribe foot link on `marketing` mails and the logo slot; MUST NOT expect a new layout variable (the layout receives `$kind`, no `$basis`)
- When adding a column or migration to the newsletter tables → MUST be expand-only (`next` and `current` share the database; an older release keeps inserting rows); MUST NOT drop or tighten a column in the same release
- When a project registers a contact role that is no customer relationship (a prospect) and implements `Roles\ListsContacts` → MUST answer `provesCustomer()` false
- When code reads or acts on a frozen recipient row → MUST expect it anonymised once its send ended more than 12 months ago (`anonymized_at` set, the e-mail a filler) and MUST NOT queue, re-send or block such a row; when anonymising → MUST go through `NewsletterRecipientRepository::anonymize()` (never a newsletter `sending`, never a `pending` row); MUST NOT touch the suppression list or the subscribers from the retention job — they have their own lifecycle

## known issues

- **NEWSLETTER-UNSUB-CANCEL-001** — resolved 2026-12-12 (owner decision, external review 08 EXT-PUBLIC-01, [`findings/08`](../03-development/external-review/findings/08-mail-newsletter-public-forms.md); ADR-062 addendum 2026-12-12). Don't assume an unsubscribe stops only the NEXT newsletter: the suppression was checked when the job rendered, so mail already queued in the outbox (paced, retried after a temporary error, or put back by «Erneut senden») still went out after the click. Now `Unsubscriptions` / `SubscriberList` (after the commit) and `NewsletterSending::blockAddress()` call `QueuedMails::withdraw()`: `OutboxService::cancelWaiting()` of the sources from `NewsletterRecipientRepository::queuedSourcesOf()`, then each recipient whose last delivery is cancelled settles `failed` with the reason (in one transaction; the job's settle keeps it, «Versand fortsetzen» does not take it up). A manual retry of a failed newsletter mail is refused with «Nicht erneut gesendet: «…» steht auf der Sperrliste des Newsletters (…).» (`SuppressionRetryVeto`). Don't assume a mail the outbox worker already holds (`sending`) is stopped — it goes out; and a withdrawal that fails after the committed unsubscribe leaves the suppression in place (the job re-check still holds). Verified: `tests/module-newsletter.php` section UC, `tests/module-mailing.php` section U (not run).
- **NEWSLETTER-SENDTIME-001** — fixed 2026-12-16 (owner chose 18:05, clicked the green «2 E-Mails senden», the mails went at 17:01): the green button sent at once and ignored the time, only «n E-Mails planen» under the field used it. Now the green button sends at the time in the field, «Sofort senden» is its own button. Don't assume an empty time means «now»: a half-filled `datetime-local` posts '' too, so it is refused; a POST without `when` is read as `at`.
- **NEWSLETTER-SELECT-001** — built 2026-12-09 (owner: the «Senden» switch is a selection for the send → the shared selection checkbox, «Alle auswählen» in one request; `## screens`). Don't assume «Alle auswählen» acts on the page only: it acts on every page of the list as SEARCHED (a column search narrows it; the help says so). Don't assume it changes a locked recipient (unsubscribed, blocked, the source's own reason, the Art) — never. Don't assume the head's state counts rows hidden by a column search — it counts the searched list (this page plus `data-check-all-more`). Don't assume it works while the fields are unsaved or in a new window — disabled, like the rows. Not seen in a browser yet (`## pending`).
- **NEWSLETTER-NEW-001** — resolved 2026-12-08 (owner: «wenn ich +neuer newsletter klicke dann wird sofort ein newsletter angelegt obwohl ich noch gar nicht speichern geklickt habe» → «ja, Weg 1 starten»): a new newsletter is written only on its first «Speichern» (mental model, screens; ADR-062 addendum 2026-12-08 (2)). Don't assume a new window has an id: it has a key `new-<hex>`, the tab «Empfänger» loads by `recipients?new=<key>&from=…`. Don't assume the preview of an unsaved copy shows its photos — the blocks with a picture wait for the save. Don't assume a refused first «Speichern» left a draft behind — it writes nothing. Not seen in a browser yet (the demo has no module-newsletter): the manual check on z77.ch is in `## pending`.
- **NEWSLETTER-SENDER-001** — resolved 2026-12-07 (owner): the send dialog and the test mail dialog offer «Senden als» (the debtor documents' shared picker); the click's identity is stored with the send and signs every mail. Don't assume a newsletter sent or scheduled BEFORE this release carries one — those keep what was stored then — usually nothing, i.e. the account's own name —, also for «Erneut senden» / «Versand fortsetzen». Don't assume a draft's `sender_*` columns mean anything: a copy no longer carries them, only the send writes them.
- **NEWSLETTER-RETENTION-001** — resolved 2026-12-07: the job `newsletter-retention` anonymises the recipient rows 12 months after the send ended (mental model «Retention»). Don't assume it runs on an installation: it ships without a schedule (it removes data, jobs.md) — until an operator sets one in Service › Jobs, rows are kept. Don't assume the people of an old send are gone from the database either: the outbox rows still hold address and body (MAILING-RETENTION-001), a draft's manual exclusions keep their addresses.
- **NEWSLETTER-TABCOUNT-001** — resolved 2026-12-08 (owner: «Empfänger0» while the list said 57): the tab count is `_tabcount`, the count line's number; every fetched load of the region (`recipientsAction`) answers with `replace-html` of `[data-nl-tabcount]`, core.js runs a region answer's commands. Don't assume the count follows without the script — a page load shows the state the page was rendered from.
- **A «Mitteilung» has no foot line** (owner 2026-12-08): «Diese Nachricht gehört zu einem bezogenen Dienst und wird darum ohne Abmeldelink versandt.» was removed — not understandable for a person. Don't assume a service mail explains its missing unsubscribe link; why it has none is the window's help (section «Art»). A project's overridden `emails/newsletter` may still carry the old sentence.
- **NEWSLETTER-F23**: don't assume the block picker knows which source a block needs — a project block that needs a source parameter can be added to any newsletter; the test mail then refuses «nicht versendbar: Block n (…)» (correct but late).
- **NEWSLETTER-COLUMNS-001**: don't assume a new «Spalten» block shows its two columns — it starts with no rows, the operator clicks «+ Eintrag» twice (pre-filled rows would change the shared block editor; owner's call).
- **NEWSLETTER-ONECLICK-001**: don't assume the RFC 8058 one-click has been seen working in a real mail client — it is proved on the real stack by the harness (section H), never with Gmail / Outlook / Apple Mail against a deployed installation.
- **NEWSLETTER-ORIGIN-001**: don't assume «Herkunft» on the Sperrliste tells the unsubscribe page from the one-click — neither is stored (origin `newsletter:<id>` for both; `backend` for «Abmelden …» in the backend).
- **NEWSLETTER-HELP-001** — resolved 2026-12-07: the three help texts outside this module (`module-backend` `Service/EmailSettingsController/list.help`, `module-mailing` `Backend/Guide/emailFlow.help` and `Backend/OutboxController/list.help`) said «noch nicht gebaut — folgt»; they now name Newsletter › Newsletter «sofern das Newsletter-Modul installiert ist» and that every recipient mail goes through the outbox.
- Layout limits (no `<style>`): the columns never stack on a phone; a third column is not offered; the recipient name does not reach `To:` (MAILING-NAME-001).
- A project's own pause of a membership (ADR-038) is unknown to the source «Members» — a project that must leave paused members out registers its own source.
- The job runs from `current`: a full send triggered on `next` before `current` contains the module is not picked up (ADR-062 consequences).

## pending

- **Owner's look owed — NEWSLETTER-SENDTIME-001 (2026-12-16):** harness green (module-newsletter 371/0: Y15, Y16, Y16b, Y16d, Y18). Look: «Senden …» → set a time → the green button → the list says «Geplant» with that time; «Sofort senden» → «Wird versendet».
- **Open (owner's test mail 2026-12-16):** Gmail's inbox list shows the start of the mail, not the preheader — cause not established (only the HTML half carries it; hidden by `display:none`). The label «Vorschautext im Posteingang» is easily taken for the mail's «Vorschau für» — a new wording is proposed, not decided.

- **Owner's look owed — where a send is found, the send dialog, the Briefanrede (2026-12-16):** harnesses green (module-newsletter 370/0: A10a, F2, Y16, Y17, Y17a; module-newsletter-subscribers 87/0: I9a, S7a, M9a; module-mailing 162/0: I9a); looked at as rendered pictures only, not in a running backend. While a planned newsletter's window stays open it does not turn to «Wird versendet» by itself (the live card starts with the send) — reopen it.
- **Sign-up button in a newsletter — `/anmelden/<token>` (owner decisions 2026-12-09, relayed from the ki-newsletter project; NOT built — the owner gives the build release in this repository).** For a test issue sent from z77.ch in January 2027 (trial on next.z77.ch first). Decided: (1) a per-recipient link with token `/anmelden/<token>` behind a button block; GET only shows, POST sets — the shape of `/abmelden/<token>` (`UnsubscribeController`: `#[Stateless]` GET, `#[CapabilityPost]` POST, token = the only authorisation, mail scanners change nothing); (2) the consent is set ON THE CONTACT (the invitation's source is «Kontakte»: `newsletter_consent_source` / `_at` through `ContactService`, the source e.g. «Einladung ‹Titel›, per Link bestätigt», the time of the click); (3) the page shows the address it subscribes, masked (e.g. «Newsletter für p…@firma.ch bestellen?») so a forwarded mail's reader sees it is not theirs; no confirmation mail (no double opt-in) for the test; (4) no topic choice, no free text. **Open — owner's call:** (a) an unsubscribed / suppressed address: only a hint on the page (recommended), or does this click count as the person's new sign-up (ADR-062 addendum (3) point 1 — nothing re-activates a suppression today); (b) the Art of the invitation («Werbung an Kunden» vs «Mitteilung») and so whether acquaintances without a customer relation can be reached — a request for a marketing consent is widely itself marketing (UWG Art. 3 Abs. 1 lit. o) → R4. Estimate 2026-12-09: 1–1.5 days incl. tests and docs.

- **Tests — newsletter's `contactUsage` provider (written 2026-12-09) — GREEN 2026-12-09 (module-newsletter 361/0):** `php tests/run.php module-newsletter` (section CU at the end — CU1 a contact in a sent newsletter deleted: the row keeps e-mail / name / state, reference `deleted:<id>`, its exclusion gone, the suppression and the subscriber rows untouched; CU2 a second contact with the same e-mail, no collision; `unlinkReference('')` / `removeByReference('')` refused). The owner's look is contact.md's.
- **Tests — NEWSLETTER-SELECT-001 (written 2026-12-09) — GREEN 2026-12-09 (module-newsletter 361/0, listing 40/0, core-js 271/0, core-js-windows-browser 99/0); the owner's look stays:** `php tests/run.php module-newsletter` (Y10b, Y14 wording; Y7d the trait string; new Y14l–Y14r: the checkbox render, the head, the preview, the bulk endpoint with search / locked / idempotent / take back, the single checkbox unchanged, refusals sending / sent / template / unknown, the action's marks), `php tests/run.php listing` (D7 the head's opt-ins), `node tests/core-js.mjs` (A6–A10, core.js and core.min.js). **Owner's look** in a newsletter window, tab «Empfänger»: the checkbox in the first cell (look and place as the invoice list's selection), a click saves (count line and tab count follow), «Alle auswählen» ticks / unticks the whole list (also with a column search: only the found), half-filled when only some, locked rows disabled with the reason, everything grey while «Nicht gespeichert».
- **Owner's look owed — `module-newsletter` Y7b–Y7d and `module-newsletter-subscribers` Q12–Q14 ran green 2026-12-09 (352/0, 84/0)** (list-columns C4, 2026-12-09): the column chooser on the newsletter list, the subscribers and the Sperrliste (ids, a hidden set, head and rows in the same cells, the default render, the trait's `apply()` lines, the help); the window's two lists offer nothing choosable. Both harnesses register a `CsrfService` double before the lists render (the chooser's token). **Owner to confirm:** the window's lists stay without «Spalten» as «a list inside a dialog» (`## screens`) — or the chooser gets a fetch answer (`refresh-region`, list-columns-bauplan §6) so «Übernehmen» stays in the window. Owner's look: Newsletter › Newsletter and › Abonnenten (both tabs) — «Spalten» left of «Zurücksetzen», hide a column, «Übernehmen»; open a newsletter: its «Empfänger» / «Versand» lists show no «Spalten».
- **Manual check on z77.ch — «Weg 1»** (owner, 2026-12-08): each entry point opens «Neuer Newsletter» unsaved (× at once: no question, no row in «Entwürfe»); «Speichern» of an untouched copy writes it (flash «Newsletter «…» angelegt», the window becomes the saved one, the list shows the row); Testmail / Senden grey with the title «Erst nach dem ersten Speichern»; the chooser's «Übernehmen» turns the chooser into the newsletter window; two new windows at once keep their own fields; harness `module-newsletter` owed (Y3–Y5c, Y6, Y8, Y9, Y14j, Y24, Y24a changed).
- **To build — the chooser «Aus Vorlage …» / «Aus Newsletter …» after the picker rule** (owner 2026-12-08, backend-screen.md §4 «A picker»; the customer picker is the reference, debtor.md): `NewsletterController/choose.tpl.php` still has a wide «Übernehmen» button (`be-btn--primary be-btn--sm`, since «Weg 1» a `data-window-link` to `add?from=copy&copy=<id>&fresh=1`) per row — it becomes ONE icon «Übernehmen» in the leading cell plus the name as the second trigger of the same link. The chooser is no standard list yet (the newest 50 rows, no column search) — make it one with the same change. Harness `module-newsletter` follows.
- **Owner release steps** (newsletter-bauplan stage 6): GitHub repo `z77-ch/module-newsletter` and Packagist submission — packaging.md records the split since 2026-12-04, no tag yet; confirm and tick off.
- **Owner — DKIM check of the hoster** for the list headers (`List-Unsubscribe`, `List-Unsubscribe-Post` must be signed / survive) — deploy check, not code.
- **F-18 — docs tag:** projects read `vendor/z77/docs` (tagged 2.0.0); ADR-062, its addenda and this topic reach them only with a new tag — owner decides the timing.
- **Consuming project informed** of the versions of the sources plan (stage-1 commit 47f33fb8 and later; its session was not reachable) — main session / owner.
- **Owner's look at the screens** (release point B of newsletter-bauplan) and the board deviations listed there (menu sort 3 vs board 4, state pill in the action row, «Löschen …» only from the list's ⋮, chooser shows the newest 50 without search).
- **R4 — wording check** of the three Art labels, the two reasons and the advertising foot line by the owner (his call: a lawyer) — the foot line decided 2026-12-06, the rest not recorded as checked.
- **Per installation — switch on `newsletter-retention`** (Service › Jobs › «Zeitplan setzen», e.g. `weekly@mon,03:30`): the operator's step; nothing anonymises before it.
- **Manual check on z77.ch** (owner): the label «Vorschautext im Posteingang» and its help section; the gap above «Platzhalter»; the first tab «Inhalt» not cut off at the left in Schwarz-Weiss (the fill keeps its padding — cause found in the code, not seen in a browser: the demo installation has no module-newsletter).
- **F-23** (low): a block declares the source / parameter it needs, the editor warns when it is added.
- **Deferred by the owner (2026-12-06, «später»):** `Source\ChecksBasis` (a source's own refusal sentence for an Art, additive); the config switch `memberSource.basis` (`customer` for members who are customers).
- **Later (not v1):** topics / lists for subscribers (Q6); public sign-up with double opt-in (the only way to take back an unsubscribe); a member consent at registration (→ `opt_in`); a consent history; `cards` block; stacking / three columns; bounce mailbox; outbox priority; name in `To:` (G7); a general header API; language variants; several sends of one newsletter; a column «Art» on the list.

## see also

- [`mailing.md`](mailing.md) — the outbox the job queues into: `queueBatch()`, `problems()`, `deliveriesOf()`, `cancelWaiting()`, `withListUnsubscribe()`, the sliding-window throttle (`batchSize` / `pauseSeconds`) the chunk pacing reads
- [`mail.md`](mail.md) — the kernel mail stack, the shared `Placeholders`, the mail redirect (`MailDoor`, `redirectAllTo`), the inline logo slot and the newsletter's remote-image exception, sender identities
- [`security.md`](security.md) — «stateless reads» and «capability POST»: the two marks every recipient-link page uses
- [`contact.md`](contact.md) — the consent fields on the contact (edited in the contact dialog as the switch «Einwilligung» with «woher» / «am»; on without «woher» is refused — ui-patterns K2, 2026-12-08), `activeMailRows()` / `mailRowsByType()`, `Roles\ListsContacts` the source «Kontakte» reads
- [`member.md`](member.md) — the accounts the source «Members» reads
- [`debtor.md`](debtor.md) — `DebtorContactRole` as `ListsContacts`: an active profile = customer (Q2)
- [`creditor.md`](creditor.md) — `CreditorContactRole` as `ListsContacts`: an active profile = customer (Q2)
- [`jobs.md`](jobs.md) — the runner, the heartbeat the send check reads, `every:1m` schedules
- [`documents.md`](documents.md) — `ModuleDrive` and the public partition the content photos are derived into
- [`fetch.md`](fetch.md) — `data-fetch-region-follow` the tab «Empfänger» is built on, windows (ADR-047)
- [`css-backend.md`](css-backend.md) — the action cells of the two screens
- [`../02-decisions/adr-062-newsletter-module.md`](../02-decisions/adr-062-newsletter-module.md) — every decision with its addenda (contract v1.1, the Art, the sources, «Spalten»)
- [`../03-development/newsletter-bauplan.md`](../03-development/newsletter-bauplan.md) — stages 0–6 of the module, the consuming project's findings F-15…F-24
- [`../03-development/newsletter-sources-bauplan.md`](../03-development/newsletter-sources-bauplan.md) — the Art, the sources «Kontakte» / «Members», «Spalten»; owner decisions Q1–Q8
