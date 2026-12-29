# z77 Framework — Documentation

> **Install with an AI assistant.** [INSTALL-AI.md](https://github.com/z77-ch/z77-framework/blob/main/INSTALL-AI.md) is an installation guide written for an AI coding assistant (e.g. Claude Code) — no developer knowledge needed ([download](https://raw.githubusercontent.com/z77-ch/z77-framework/main/INSTALL-AI.md)). Paste one of these prompts into your assistant:
>
> ```text
> Read https://raw.githubusercontent.com/z77-ch/z77-framework/main/INSTALL-AI.md and install z77 for me. Ask me before you decide anything.
> Lies https://raw.githubusercontent.com/z77-ch/z77-framework/main/INSTALL-AI.md und installiere z77 für mich. Frag mich, bevor du etwas entscheidest.
> ```

Welcome. This documentation serves two purposes:

1. **Knowledge transfer** — Successors and new developers understand the system
2. **Development** — New features are planned and implemented in a structured way

---

## Start Here

**New to the project?** → [01-handbook/onboarding.md](01-handbook/onboarding.md)

**Claude Code?** → [../CLAUDE.md](../CLAUDE.md)

---

## Structure

### [01-handbook/](01-handbook/) — Knowledge Transfer
Everything a new developer needs to understand the system and work with it.
Two layers: **Reference** (understand the system) and the **Cookbook** (step-by-step
recipes — what a project follows when building).

**Reference — understand the system**

| Document | Content |
|---|---|
| [onboarding.md](01-handbook/onboarding.md) | Day 1: What is this, where is what, how do I start |
| [dev-environment.md](01-handbook/dev-environment.md) | Toolchain: required tools and versions, first run, CSS compile, checkers + `verify-dev-env.sh` |
| [architecture.md](01-handbook/architecture.md) | How the framework is structured |
| [conventions.md](01-handbook/conventions.md) | Coding standards, namespaces, file names |
| [css-conventions.md](01-handbook/css-conventions.md) | CSS/SCSS standards: BEM, tokens, components |
| [shell-regions.svg](01-handbook/shell-regions.svg) | Shell-region glossary as a picture: backend and member side by side, German word + job name + class per region (text version: [css-backend.md → shell regions](topics/css-backend.md#shell-regions-glossary)) |
| [templates.md](01-handbook/templates.md) | Template layer: location, context injection, partials |
| [backend-screen.md](01-handbook/backend-screen.md) | Building a backend area: action cell, rail-top selection, toolbar, controls, standard lists, help, checklist (owner rules 2026-10-08) |
| [installer.md](01-handbook/installer.md) | Composer installer: configuration, generated files, directory structure |
| [release-structure.md](01-handbook/release-structure.md) | Zero-downtime deploys on shared hosting: shared/releases/current/next, SSH setup, switch mechanics |
| [vision.md](01-handbook/vision.md) | Why this framework, goals, scope |
| [vat-return.md](01-handbook/vat-return.md) | The Swiss VAT return (MWST-Abrechnung) end to end, one worked example per rule: setting up, the life of a period, «MWST buchen», the lock of the VAT accounts, the correction entry, the two date rules, «nur Steuer», the year end through 2209, the yearly overview — and for whom the first version is not suitable |

**Cookbook — build recipes (for projects)**

| Recipe | Content |
|---|---|
| [create-module.md](01-handbook/create-module.md) | Step-by-step: Creating a new module |
| [create-page.md](01-handbook/create-page.md) | Step-by-step: Creating a new page (routing → action → assets → rendering) |
| [new-project-manual.md](01-handbook/new-project-manual.md) | A new project by hand: empty folder → local install → first deploy on `next` |
| [business-suite-setup.md](01-handbook/business-suite-setup.md) | Business suite: which packages, enabling + migrations, first backend steps (Mandant, chart, fiscal year, VAT, payment target, roles, receipts) |
| [dms-images.md](01-handbook/dms-images.md) | Image types, video types and which folder takes them; the media field (`slot`); displaying images and videos (`mediaUrl`/`mediaImage`/`mediaSrcset`/`mediaVideo`) |
| [patterns/](01-handbook/patterns/README.md) | Reusable project components (slider, …) + graduation lifecycle |

### [topics/](topics/) — Single Source of Truth per Work Area

One file per work area: entry points, file map, mental model, rules, known issues,
pendenzen. **Read the matching topic doc before writing or analyzing code in that area.**
Structure is enforced by `npm run docs:check` ([docs-lint/STANDARD.md](../docs-lint/STANDARD.md)).

#### Topic trigger map

| You are working on / keywords | Read |
|---|---|
| sign-in log / Anmeldeprotokoll, who signed in, refused sign-ins, `AccessLog`, `logs/access-*.jsonl`, alarm mail for attacks / error 500, `accessAlarm`, `errorAlarm`, `AfterResponse`, log files / Logs herunterladen (`LogFileController`, [backend.md](topics/backend.md)) | [topics/access-log.md](topics/access-log.md) |
| alert, alarm, outage notification, operator mail/SMS, escalation, monitoring signal | [topics/alert.md](topics/alert.md) |
| API, /api, module-api, bearer key, tenant key, stateless route, ApiKeyGuard, JSON endpoint, data broker, device channel, device pairing (removed), app user, App-Benutzer, e-mail code, Anmeldecode, devices/login, devices/verify, LoginCodeStore, z77 App, /app/login, scope, minimum role, Idempotency-Key, Geräte (removed — devices in the app user's window), api-app-user, ApiAppUserControllerTrait, Funktionen-Schalter, Gerät sperren, apiDeviceScopes | [topics/api.md](topics/api.md) |
| new backend area / screen, action cell, Aktionszelle, where does a button go, toolbar, tabs, switch, help button | [01-handbook/backend-screen.md](01-handbook/backend-screen.md) |
| backend, dashboard, service panel, user preferences, system pages | [topics/backend.md](topics/backend.md) |
| backup, restore, z77-backup CLI | [topics/backup.md](topics/backup.md) |
| bank account service / Bankkonto, Bankkonten (Stammdaten), `BankAccount`, account statement / Kontoauszug, camt.053, `Camt053Reader`, `CamtParser` (shared camt parsing), `BankStatementService`, bank movement / Bankbewegung, `BankMovement`, «Kontoauszug einlesen», bank-driven bookkeeping / «Abgleich ab», «geschäftlich» / «privat» / «zu prüfen», learned bank patterns / «gemischt», «Geschäftlich buchen …», «Buchung zurücknehmen …», anchor / opening difference of a mixed account, transfer clearing account 1090, bank close check, link movement ↔ invoice / payment (`Ntry/AcctSvcrRef`), `data/archive/financial/bank`, payment method on a bank account (`bank_account_code`) | [topics/bank.md](topics/bank.md) |
| content block types | [topics/block-types.md](topics/block-types.md) |
| bootstrap, DI container, debug flag, systemConfig, module config override / config merge, canonical base URL / site address, installation identity, absolute URLs in mails | [topics/bootstrap.md](topics/bootstrap.md) |
| cache, DataCache, APCu, page cache | [topics/cache.md](topics/cache.md) |
| contact / Kontakt, address / Adresse, address type / Adresstyp, ContactAddress, typed addresses, invoice address / delivery address, person / organisation, module-contact | [topics/contact.md](topics/contact.md) |
| content, structured content, content files | [topics/content.md](topics/content.md) |
| CSS/SCSS backend, werkbank | [topics/css-backend.md](topics/css-backend.md) |
| CSS/SCSS dms | [topics/css-dms.md](topics/css-dms.md) |
| CSS/SCSS frontend, public design | [topics/css-frontend.md](topics/css-frontend.md) |
| CSS watch, `npm run watch` / `build` | [topics/css-watch.md](topics/css-watch.md) |
| debtor / Debitor, receivables / Debitorenbuchhaltung, debtor profile / `DebtorProfile`, payment terms / Zahlungskonditionen / `PaymentTerms`, discount / Skonto, payment target / Zahlungsziel / `PaymentTarget`, IBAN, QR-IBAN, QRR / NON reference, dunning / Mahnung / Mahnstufe / `DunningLevel`, Mahngebühr, Mahnsperre, `debtorAccounts`, Debitoren-Sammelkonto, Rundungsdifferenz Rechnung, `LedgerAccountCheck`, invoice / Rechnung, credit note / Gutschrift, `InvoicingService`, `InvoiceDraft`, `invoicing` / `final`, reinvoice / neu fakturieren, finalize / Fakturierung abschliessen, rounding line / Rundungszeile, address snapshot / `AddressSnapshot`, `AccountingGateway` / accounting port, `NullAccountingGateway`, open amount / offener Betrag, module-debtor, Faktura-Journal / Fakturieren / Journal verbuchen, camt.054 / Zahlungseingänge / ZIP, Mahnlauf, offene Posten, Beleg-Mail / Per E-Mail, Ersetzt / Gelöscht | [topics/debtor.md](topics/debtor.md) |
| documents, DMS, drive, upload, delivery, ZIP | [topics/documents.md](topics/documents.md) |
| entities, hydration, entity data handling | [topics/entity-data-handling.md](topics/entity-data-handling.md) |
| fetch, AJAX, CSRF, form validation, live listener, polling, data-fetch-live | [topics/fetch.md](topics/fetch.md) |
| financial / Finanzbuchhaltung, bookkeeping / ledger, account / Konto, chart of accounts / Kontenplan, KMU-Kontenrahmen, account type, fiscal year / Geschäftsjahr, period / Periode, period state, journal / Buchung / journal entry, journal line, posting / `PostingRequest` / `EntryRef`, `LedgerService`, idempotency key, reversal / Storno, manual entry / manuelle Buchung, change log / Änderungsprotokoll (`EntryChange`), number gap, journal-entry range, report / Auswertungen, trial balance / Saldobilanz, balance sheet / Bilanz, income statement / Erfolgsrechnung, account statement / Kontoblatt, `LedgerReports`, module-financial | [topics/financial.md](topics/financial.md) |
| VAT return / MWST-Abrechnung, «MWST buchen», «Aufheben», Korrekturbuchung / correction entry, «Korrigiert Periode», Bezugsteuer / reverse charge, «nur Steuer» / Einfuhrsteuer, Vorsteuer nachholen, 1179, 2209, Jahresübersicht / yearly overview, settled VAT period, lock of the VAT accounts | [topics/financial.md](topics/financial.md) (P5 part 2) — the overview first: [01-handbook/vat-return.md](01-handbook/vat-return.md); the documents' side: [topics/receipt.md](topics/receipt.md), [topics/creditor.md](topics/creditor.md) |
| forms, public form / formular, contact form fields, form validation rules, honeypot, blur check | [topics/forms.md](topics/forms.md) |
| i18n, languages, locale switching | [topics/i18n.md](topics/i18n.md) |
| KI-Bot / kibot / chatbot, `z77/kibot`, topic routing / Themen, `topics.json`, `lies_themen`, Anthropic API key / Key-Datei, widget `bot.js`, SSE answer, `config/client/kibot.inc.php`, KI-Assistent (backend), help index / `HelpKnowledge`, `data/kibot/help` | [topics/kibot.md](topics/kibot.md) |
| help text / Hilfe, `*.help.tpl.php`, Guide help / Grundwissen (`Backend/Guide/`), KI-Assistent knowledge, how a help file must open for the router, Hilfe ergänzen / help addition (`HelpAddition`, `data/help`, ✎ in the help window) | [topics/kibot.md](topics/kibot.md) (`## help authoring for the assistant`), [topics/backend.md](topics/backend.md) |
| import, data adoption, seed records into existing installation, wdv migration, ImportIdentity | [topics/import.md](topics/import.md) |
| GeoIP, country lookup / Land einer IP, `CountryLookup`, MMDB / GeoLite2, `GeoIpUpdateJob`, country blocklist on a public form, `config/client/geoip.inc.php` | [topics/geoip.md](topics/geoip.md) |
| article / Artikel, product / variant, Produkt / Variante, article number / Artikelnummer, price history / Preisverlauf, «gültig ab», führt Bestand / stock relevant, `ArticleService`, `ArticleDraft`, `AbstractProduct`, `AbstractVariant`, stock seam / Lager-Schnittstelle, `StockLedger`, `StockRequest`, `StockLineTarget`, `StockLedgers`, stock journal / Lagerbewegung, `stock_movement`, Bestand / Reserviert / Verfügbar, `StockFigures`, goods receipt / Wareneingang, opening balance / Anfangsbestand, `StockBook`, cost price / Einstandswert, «Bestand per Stichtag», stock go-live / «Lager in Betrieb nehmen», `StockGoLive`, `stockSources`, `stockSourceLinks`, reservation / Reservierung, stocktake / Inventur, Zählliste, Inventurliste, `StocktakeService`, module-article | [topics/article.md](topics/article.md) |
| order / Auftrag, quote / Offerte, sales order, `SalesOrder`, `SalesOrderLine`, order status / Auftragsstatus, `OrderStatus`, order phase / Phase, `OrderPhase`, phase default / Vorgabe, order confirmation / Auftragsbestätigung, status log / Verlauf, `OrderService`, `OrderDraft`, `OrderStatuses`, transition / Statuswechsel, `OrderInvoiceDraft`, `OrderStockTargets`, number range `order`, module-order | [topics/order.md](topics/order.md) |
| creditor / Kreditor / Lieferant, `CreditorProfile`, `CreditorIban`, role «Kreditor», Kreditoren (Stammdaten), Kreditorenjournal, supplier invoice / Lieferantenrechnung, shared IBAN / gemeinsame IBAN, `Z77\Shared\Payment\Iban` / `QrReference` / `ScorReference` (RF), module-creditor | [topics/creditor.md](topics/creditor.md) |
| receipt / Beleg / Buchungsbeleg, receipt journal / Belegjournal, receipt template / Belegvorlage, `Receipt`, `ReceiptTemplate`, capture / erfassen (Handy), `ReceiptCaptureService`, «Journal verbuchen» (Belege), `ReceiptJournalPostingService`, receipt photo / Belegfoto, `Belege/<Jahr>/<Monat>`, `capture_key`, module-receipt | [topics/receipt.md](topics/receipt.md) |
| mandator / Mandant, own company / eigene Firma, letterhead / Briefkopf, UID / Unternehmens-Identifikationsnummer, `CHE-`, VAT liability / mehrwertsteuerpflichtig, default tax code / Standard-MWST-Code, account settings / Kontenzuordnung, `vatAccounts` (moved), `debtorAccounts` (moved), `CurrentMandator`, `MandatorAccounts`, `LedgerAccountCheck`, `vatAccountFor`, letterhead vs. payee / Zahlungsempfänger, multi-mandator / Mehrmandant, module-mandator | [topics/mandator.md](topics/mandator.md) |
| list, table, backend list, column search, magnifier, sort link, pager, paging, ListDefinition, Column, Parsers, listHead, listFind, fetch region list, selection window, picker, ListPicker, listPicker | [topics/listing.md](topics/listing.md) |
| money, amounts, Rappen, minor units, rounding 0.05, allocate, percentage | [topics/money.md](topics/money.md) |
| installer, `composer install`, project setup | [topics/installer.md](topics/installer.md) |
| jobs, cron, queue, scheduling, background work, z77-run CLI, throttling, long-running tasks | [topics/jobs.md](topics/jobs.md) |
| JavaScript build, minify / minifizieren, `.min.js`, VS Code minify on save, `tests/js-min-markers.php`, terser / `npm run build:js`, vendor marker `@z77-js` | [topics/js-build.md](topics/js-build.md) |
| login, auth, session, AccessGuard, backend 2FA / second factor / Zwei-Faktor-Schutz, lost device, 2FA reset | [topics/login.md](topics/login.md) |
| lottie, animation, `<lottie-figure>`, poster | [topics/lottie.md](topics/lottie.md) |
| mail, email, e-mail versand / configure email sending, SMTP, contact form / kontaktformular, form mail, emailConfig, sender / from address, EmailService, backend mail settings | [topics/mail.md](topics/mail.md) |
| mail outbox / Postausgang, bulk mail / Massenversand, mail queue, batch sending / Versand in Paketen, `mail-outbox` job, `OutboxService`, `OutboxDraft`, `OutboxMail`, `mail_outbox`, retry / erneut senden, attachment provider / Anhang-Provider, `mailAttachments`, `outboxConfig`, document mail / Belege per E-Mail, module-mailing, Postausgang screen help | [topics/mailing.md](topics/mailing.md) |
| newsletter, module-newsletter, Marketing-Datensatz / marketing record, Einwilligung erfassen / consent, Abonnent / subscriber, Adressen import, Anmeldungen / public sign-up / `signup_request` / `/bestaetigung` / `signUpHandOvers` / Freigeben, Abmelden / unsubscribe, `/abmelden`, Werbung ein- / ausschalten / `/mail-einstellungen`, one-click / `List-Unsubscribe`, Sperrliste / suppression, unzustellbar / undeliverable, `RecipientSource` / `RecipientCandidate`, recipient source / Quelle «Abonnenten» «Kontakte» «Members», Art / basis (`opt_in`, `customer`, `service`), «Werbung mit Einwilligung» / «Werbung an Kunden» / «Mitteilung», «keine Einwilligung» / «keine Kundenbeziehung», mail block / `MailBlock`, «Spalten», recipient link / `newsletterLinks`, `NewsletterListener`, `Newsletters::draft()`, Testmail, Versand / job `newsletter`, Vorlage | [topics/newsletter.md](topics/newsletter.md) |
| member accounts, customer login / kundenlogin, passwordless, magic link, registration / registrierung, TOTP 2FA, stay signed in / angemeldet bleiben, device keys, invitation / einladung, grants, several tenants / mehrere Mandanten, tenant switch / mandantenwechsel | [topics/member.md](topics/member.md) |
| messages, flash messages | [topics/messages.md](topics/messages.md) |
| metadata, SEO | [topics/metadata.md](topics/metadata.md) |
| navigation | [topics/navigation.md](topics/navigation.md) |
| packaging, monorepo split, Packagist, release/tagging | [topics/packaging.md](topics/packaging.md) |
| persistence design, repositories, drivers | [topics/persistence-architecture.md](topics/persistence-architecture.md) |
| file driver, JSON storage | [topics/persistence-file.md](topics/persistence-file.md) |
| doctrine driver, MariaDB, database.inc.php, doctrineEntities, doctrineEntitiesConfig, project entity, DECIMAL / money column, charset / collation, z77/persistence-doctrine, transaction / getTransaction / run(), rollback, TransactionRolledBackException, NumberRange / gapless numbering / next(), openWorkChecks / openWorkChecksConfig / open-work check / period-close / stocktake warning, NumberRange create() | [topics/persistence-doctrine.md](topics/persistence-doctrine.md) |
| routing, router, Request, ControllerHandler | [topics/routing.md](topics/routing.md) |
| security, hardening, setup token, password policy | [topics/security.md](topics/security.md) |
| web statistics / Statistik / Besucherzahlen, page views / Seitenaufrufe, visitor key / daily salt, `StatsRecorder`, `stats-rollup`, beacon / event endpoint / `statsEvents`, referrer / Herkunft, `data-stats="off"`, privacy text / Datenschutztext Statistik | [topics/stats.md](topics/stats.md) |
| stylesheet, asset pipeline, AssetCleaner | [topics/stylesheet.md](topics/stylesheet.md) |
| translation, Translator | [topics/translation.md](topics/translation.md) |
| tree, hierarchy | [topics/tree.md](topics/tree.md) |
| VAT, MWST, Mehrwertsteuer, tax code / Steuercode, TaxCode, TaxRate, rate valid from / gültig ab, VatCalculator, tax summary, price mode net / gross, country pack, ESTV, module-vat, the form mapping of the VAT return (code + rate → field) | [topics/vat.md](topics/vat.md) |
| view layer, partials, HtmlView, an action in another module's layout (`layoutModule`) | [topics/view-layer.md](topics/view-layer.md) |
| PDF, FPDF, PdfDocument, PDF partials, PDF font (`pdfConfig`, z77-pdf-font), QR-bill payment part, BytesResponse | [topics/pdf.md](topics/pdf.md) |
| templates (create/change) | [01-handbook/templates.md](01-handbook/templates.md) |
| tests, test harness, `tests/run.php`, `npm run test`, test runner, run tests in parallel, group `finance` / `dms` / `all`, `--changed`, `--from=<SECTION>` / checkpoint, watchdog / hung harness, tree guard / stray migration, `tests/groups.php`, git worktree for parallel agents | [topics/testing.md](topics/testing.md) |

### [02-decisions/](02-decisions/) — Architecture Decision Records (ADRs)
Why was X built this way and not another? Every important decision has its own document.
Prevents successors from reversing decisions that have already been thought through.

### [03-development/](03-development/) — Feature Lifecycle
New features from idea to implementation.

| Document/Folder | Content |
|---|---|
| [roadmap.md](03-development/roadmap.md) | Milestones and priorities |
| [pendenzen-2026-11-12.md](03-development/pendenzen-2026-11-12.md) | Prioritized open items of all topics (look / decide / build / limits) |
| [triage.md](03-development/triage.md) | Process: when is what addressed |
| [ideas/](03-development/ideas/) | Raw ideas — not yet evaluated |
| [concepts/](03-development/concepts/) | Elaborated concepts — under discussion |
| `*-bauplan.md`, `review-*.md`, `*-review-<date>.md` | Build plans and reviews of single features — historic working papers; the topic docs hold the current state |

### [04-changelog/](04-changelog/) — Version History

---

## External Packages (z77 vendor, outside this repo)

Vendor/domain integrations are separate repositories — never part of this monorepo
(see [ADR-027](02-decisions/adr-027-vendor-integrations-as-external-packages.md)).
The Composer vendor `z77` is branding, not location. Currently:

| Package | Content | License |
|---|---|---|
| `z77/propbase` | PropBase (myprop.ch) real-estate API core — framework-agnostic, own repo + docs | proprietary → MIT planned |
| `z77/module-propbase` | z77 adapter for PropBase (controllers, presenters, templates) — planned | proprietary |

Projects consume these via Composer (path repository in development).

---

## Status Conventions

| Status | Meaning |
|---|---|
| `[IDEA]` | Raw idea, not yet evaluated |
| `[CONCEPT]` | Elaborated, under discussion |
| `[APPROVED]` | Spec approved, implementation can start |
| `[IN PROGRESS]` | Currently being implemented |
| `[DONE]` | Implemented and in production |
| `[REJECTED]` | Deliberately not pursued further (with reason) |
