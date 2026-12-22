# mail

2026-12-22

## entry

1. `packages/kernel/shared/src/Mail/EmailService.php` — the app-facing façade (`DI::getEmailService()`): `sendForm()` / `send(EmailMessage)` / `getLastErrors()`; renders templates, derives plain text, maps onto `Message`
2. `packages/kernel/shared/src/Mail/Mailer.php` — the transport façade: reads `config/mail`, builds the configured transport (`mail`|`smtp`), holds the default sender, sends a `Message`; built on demand via `Mailer::create()`
3. `packages/kernel/shared/src/Mail/SmtpTransport.php` — the dependency-free SMTP client (the only place that talks the wire protocol)
4. `packages/kernel/shared/src/Config/emailConfig.inc.php` — app-level defaults (subjectPrefix, replyTo, `forms` map); projects override the whole file at `override/z77/shared/src/Config/emailConfig.inc.php`

## file map

SOURCE=/packages/kernel/shared/src/Mail/Message.php
SOURCE=/packages/kernel/shared/src/Mail/MailAddress.php
SOURCE=/packages/kernel/shared/src/Mail/Attachment.php
SOURCE=/packages/kernel/shared/src/Mail/MimeMessage.php
SOURCE=/packages/kernel/shared/src/Mail/MailTransport.php
SOURCE=/packages/kernel/shared/src/Mail/SmtpTransport.php
SOURCE=/packages/kernel/shared/src/Mail/PhpMailTransport.php
SOURCE=/packages/kernel/shared/src/Mail/FileTransport.php
SOURCE=/packages/kernel/shared/src/Mail/Mailer.php
SOURCE=/packages/kernel/shared/src/Mail/MailConfig.php
SOURCE=/packages/kernel/shared/src/Mail/EmailService.php
SOURCE=/packages/kernel/shared/src/Mail/EmailMessage.php
SOURCE=/packages/kernel/shared/src/Mail/HtmlToText.php
SOURCE=/packages/kernel/shared/src/Mail/InlineImages.php
SOURCE=/packages/kernel/shared/src/Mail/InlineImage.php
SOURCE=/packages/kernel/shared/src/Mail/InlineImageSource.php
SOURCE=/packages/module-mandator/src/Mail/EmailLogo.php
SOURCE=/packages/kernel/shared/src/Mail/LetterSalutation.php
SOURCE=/packages/kernel/shared/src/Mail/MailClosing.php
SOURCE=/packages/kernel/shared/src/Mail/MailCompany.php
SOURCE=/packages/kernel/shared/src/Mail/MailCompanySource.php
SOURCE=/packages/module-mandator/src/Mail/MandatorMailCompany.php
SOURCE=/packages/kernel/shared/src/Config/emailConfig.inc.php
SOURCE=/packages/kernel/shared/src/Entities/EmailFormSetting.php
SOURCE=/packages/kernel/shared/src/Repositories/EmailFormSettingRepository.php
SOURCE=/packages/kernel/shared/src/Validators/EmailFormSettingValidator.php
SOURCE=/packages/kernel/shared/src/Mail/DocumentMailKinds.php
SOURCE=/packages/kernel/shared/src/Mail/SenderIdentity.php
SOURCE=/packages/kernel/shared/src/Mail/SenderIdentities.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/senderIdentityField.tpl.php
SOURCE=/packages/kernel/shared/src/Entities/EmailDocumentSetting.php
SOURCE=/packages/kernel/shared/src/Repositories/EmailDocumentSettingRepository.php
SOURCE=/packages/kernel/shared/src/Validators/EmailDocumentSettingValidator.php
SOURCE=/packages/kernel/shared/res/view/templates/emails/documentMail.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Service/EmailSettingsController.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/edit.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/_row.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/actions.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/confirmReset.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/_documentRow.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/documentActions.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/documentEdit.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/EmailSettingsController/confirmDocumentReset.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/emails/layout.tpl.php
SOURCE=/packages/kernel/core/src/Config/mail.default.inc.php
RUNTIME=/skeleton/config/client/mail.inc.php
SOURCE=/packages/module-dms/src/Images/DocumentKind.php
SOURCE=/packages/module-dms/src/Services/DocumentService.php
SOURCE=/tests/mail-html-to-text.php
SOURCE=/tests/backend-user-identities.php
SOURCE=/tests/mail-sender-identity.php
SOURCE=/tests/mail-standard.php
SOURCE=/tests/support/TestPng.php

## mental model

The framework's own e-mail capability (DMS Phase 6, ADR-016 / OPEN-5 — built in-house, no
Composer mail dependency). Four layers: a {@see Message} value object (fluent recipients /
subject / bodies / {@see Attachment}s), a {@see MimeMessage} builder (Message → RFC 5322 /
MIME wire bytes), a {@see MailTransport} interface with two implementations
({@see SmtpTransport} = the SMTP conversation; {@see PhpMailTransport} = PHP `mail()` over
the local MTA for shared hosting like cyon), and the {@see Mailer} façade that wires config →
transport and sends. Consumers: the **EmailService** on top, the outbox of module-mailing
(mailing.md — every business-document mail), and `DocumentService::send()` (attaches a DMS
document's blob bytes — no caller and no backend UI in the framework today, see pending).

**EmailService** (the final mail-service step, 2026-07-17 — see
[`../03-development/email-service-bauplan.md`](../03-development/email-service-bauplan.md))
is the app-facing façade for template mails: an {@see EmailMessage} builder carries intent
(`to/from/cc/replyTo/subject`, `template(tpl, ns, context)` OR `text()` for plain mails,
`attach(absPath, name)`); the service renders the body template inside the shared
`emails/layout` (both override-first via FileFinder), derives the plain-text alternative
with {@see HtmlToText} (template contract: `<tr data-str="new-line">` / closing block tags →
line breaks), maps everything onto `Message` and sends via `Mailer::create()`.
`sendForm(formKey, context, replyTo)` resolves recipient/subject/template from the
override-first `emailConfig`; the resolver is the single attachment point for the planned
v2 backend-editable settings entity.

- **Config-driven, fail-loud-when-absent.** `Mailer::create()` reads `config/client/mail.inc.php`
  (`MailConfig::load()` — the one read, `cachePersist: false`, MAIL-CONFIG-001; installer-seeded seed-once with
  `enabled=true`, `transport='mail'`, empty `fromAddress` to fill per project). Missing file
  or `enabled = false` → the mailer is *unconfigured* and `send()` throws a clear
  `RuntimeException` instead of failing deep in the socket layer. `isConfigured()` lets the
  UI warn up front.
- **Two error contracts.** `Mailer::send()` throws (consumers surface it, e.g. DMS flash).
  `EmailService::send()`/`sendForm()` return `false` + `getLastErrors()` and `error_log` the
  cause — a public form submit must never 500 on a transport/config problem. Programmer
  errors still throw there: unknown form key, missing template.
- **The only user-controlled header is Reply-To** (form sender): `EmailService` validates it
  with `filter_var` and silently drops it when invalid. Everything else (recipients, from,
  subject) comes from config; `Message` rejects CR/LF regardless.
- **Injection is closed at the VO boundary, not at build time.** `Message` rejects CR/LF in
  the subject and any non-RFC address on the way in (throws), and `Attachment` strips
  control chars + path from the filename. So a crafted display name / filename can never
  smuggle extra headers or recipients.
- **MIME structure follows the content:** text-only → `text/plain`; text+html →
  `multipart/alternative`; any body + attachments → `multipart/mixed` wrapping the body
  part; an HTML body with inline parts (`Message::embed()`) becomes `multipart/related`
  (html + the images it names by `cid:`) inside the alternative — the fullest mail reads
  mixed [ alternative [ text, related [ html, png ] ], pdf ]. Text bodies are quoted-printable (since 2026-09-11 — a base64 text part is a spam
  signal, `MIME_BASE64_TEXT`), attachments base64, both 76-col wrapped, CRLF throughout;
  non-ASCII subjects / display names are RFC 2047 B-encoded. `X-Mailer: z77` is always set
  (an absent user agent is a signal too, `MISSING_XM_UA`).
- **Text and HTML halves carry the same number of URLs.** `HtmlToText` keeps a link's
  address when its label does not spell it out (`label (href)`), so a button link is
  still a link in the text part. Spam filters compare the two counts (`URI_COUNT_ODD`).
- **Subjects do not end in a number** (`KAM_NUMSUBJECT`): the login mail puts the check
  digits FIRST («Prüfzahl 3710 — Anmeldung bestätigen»).
- **Envelope ≠ headers.** `MimeMessage::build()` returns `sender` + `recipients` (drives
  `MAIL FROM` / `RCPT TO`) separately from the `data` blob, so Bcc recipients are in the
  envelope but never in the visible headers.
- **SMTP dot-stuffing lives in the transport,** not the builder: `SmtpTransport` doubles a
  leading `.` on any DATA line. With quoted-printable bodies a line CAN start with `.`
  (a sentence starting with an ellipsis), so this is load-bearing. `PhpMailTransport`
  hands the body to the local MTA over a pipe, which stuffs on its own relay leg.
- **Encryption modes:** `tls` (plain connect + `STARTTLS` upgrade + re-`EHLO`, port 587),
  `ssl` (implicit TLS from connect, port 465), `none` (plaintext — local relay / tests).
  `AUTH LOGIN` runs only when a username is configured.
- Not DI singletons (placement decision B, like `DocumentService`): `Mailer` is built
  on demand via `create()`; the transport is injectable for isolated testing.

## flow

```text
DocumentService::send(id, recipients, subject, body, variant?)
  → get(id) (live) → DocumentKind::mailable() gate
  → BlobStorage::get(id, variant, ext)         (the bytes)
  → Message(from=config, to=recipients, subject, text) + Attachment(originalName, mime, bytes)
  → Mailer::create()->send(Message)
       → fill default From (config) if unset
       → MimeMessage::build(Message) → {sender, recipients, data}
       → transport 'smtp': SmtpTransport::send(sender, recipients, data)
            220 → EHLO → [STARTTLS → EHLO] → [AUTH LOGIN] → MAIL FROM → RCPT TO* → DATA(dot-stuffed) → QUIT
         transport 'mail': PhpMailTransport::send(sender, recipients, data)
            split data at first CRLFCRLF → extract To/Subject (mail() writes those itself)
            → leftover envelope recipients → Bcc header → mail(to, subject, body, headers, -f sender)
```

```text
Controller → DI::getEmailService()->sendForm('contactForm', ['form' => $form], $form->getEmail())
  → resolveFormSettings('contactForm')       emailConfig forms map (override-first, Z77\Shared)
  → EmailMessage: to/subject(+subjectPrefix)/template from config, replyTo = call parameter
  → send(EmailMessage)
      → render body tpl (FileFinder, override-first) into emails/layout → $html
      → HtmlToText → $text                    (or text-only: EmailMessage::text(), no template)
      → Message: addresses validated (throws→false), replyTo filter_var'd (invalid→dropped)
      → Mailer::create()->send(Message)
  → true | false + getLastErrors() (+ error_log)
```

## developer setup — configuring email sending

End-to-end checklist to make mail work in a project (query anchor: «how do I
configure email sending / a contact form»). Each step links to the section or
topic that owns the detail. Deep architecture is in «mental model» / «flow».

### A. once per project — sender identity + transport

`config/client/mail.inc.php` (base config, installer-seeded seed-once, hand-editable —
NOT `emailConfig`, and NOT per-form; the sender is one installation identity):

| Key | Meaning |
|---|---|
| `fromAddress` / `fromName` | the From — MUST match the sending domain (SPF/DKIM/DMARC), set once per project. Empty → send fails with a clear error. `Mailer` fills it into any `Message` that has no own From |
| `transport` | `'mail'` (PHP `mail()` over the local MTA — cyon), `'smtp'` (then fill `host`/`port`/`encryption`/`username`/`password`), or `'file'` (development, see below) |
| `outbox` | only for `transport = 'file'`: where the `.eml` files land. Default `data/framework/mail/outbox` |
| `enabled` | `true` to send; `false` → `Mailer::send()` throws the "not configured" error |

#### `transport = 'file'` — the dev box's inbox

A development machine has no MTA, so every mail took the graceful failure path
and anything hanging on a mail could only be walked through on a real host.
That made a deploy the cheapest way to test a login — the wrong price for the
wrong thing. `FileTransport` writes each mail as a complete `.eml` into
`outbox` instead of delivering it. A screen that says «gesendet» after its own send asks
`Mailer::writesToDisk()` first (first user: the newsletter's test mail, 2026-12-19) — the mailer
answers from the transport it built, no second read of the config.

What lands there is the SAME RFC 5322 blob the other transports hand to their
MTA, not a summary: subject line, headers, both bodies. That is what lets a
member login be walked through locally end to end — and it is the only way to
check the B8 rule that the check digits ride in the SUBJECT, since a transport
rendering its own version could not prove it.

⚠️ Development only. It never delivers, and it writes plain text — a magic-link
token IS a credential until redeemed. `config/client/mail.inc.php` is machine-specific
and gitignored, so the setting cannot travel to a server by accident; keep it
that way rather than switching on a flag.

A project can read the outbox however it likes (`.eml` opens in any mail
client). One client project keeps a small project-side script that lists sender,
decoded subject and the links of every `.eml` — a convenience, not part of the framework.

### B. per form mail — add a form key

1. **Declare the form** as a `FormDefinition` (fields + `formKey()`) and drive it
   with `PublicFormHandler` — that is the standard path, and it calls `sendForm()`
   for you. → [`forms.md`](forms.md)
2. **Body template:** the generic `['emails/publicForm', 'Z77\\Shared']` renders
   whatever the definition declares — only write an own
   `res/view/templates/partials/emails/{key}.tpl.php` when the mail must look
   different (escape with `e()`; use `<tr data-str="new-line">` rows / closing
   block tags so the plain-text alternative derives cleanly, see «mental model»).
   **Language line (2026-09-22):** pass `language` (the request language code) in
   the `sendForm()` context and the generic body opens with «Sprache: Deutsch» /
   «Langue: Français» — label `form.field.language`, name `lang.<code>`, both in the
   request language like every other label. Built for a client project that had kept
   a copy of this template only for that one row.
3. **Declare the key** in the project's `emailConfig.inc.php` override `forms`:
   `template` (required), `to` (developer test inbox — see «seed-address
   convention»), `subject`, optional `cc` / `routes`.
4. **Sending** happens inside the handler. Only when a mail is NOT a declared
   public form (dynamic recipients, a backend action) call the service directly —
   never hand-assemble mail:

   ```php
   DI::getEmailService()->sendForm('{key}', ['form' => $form], $replyTo);
   // optional 4th arg — subject/option-driven routing:
   //   ..., routeKey: $validatedChoice
   ```

### C. public-facing form — hardening

| Concern | Do | Owner |
|---|---|---|
| Bot / rate limit | `FormGuard::forKey('{key}')` — `armTimeTrap()` on render, `isTooFast()` + `isRateLimited()` on submit, `disarmTimeTrap()` when the submit completed | [`security.md`](security.md) |
| Honeypot | hidden fields on the form DTO; on trip pretend success, send nothing | [`security.md`](security.md) |
| CSRF | in-action `CsrfService::validate` (friendly re-render) OR the `#[Csrf]` attribute; a JS `fetch` MUST send the `X-CSRF-Token` header | [`security.md`](security.md) |
| Page cache | disable it for the form controller (module `cache.controllers.{segment}.enabled = false`) — the CSRF token + per-user form state must never be shared | [`cache.md`](cache.md) |

### D. go-live / handover

1. Set the **production recipient** in the backend (Service → E-Mail) — it overrides the config dev address.
2. Check: no form still runs on origin «Config» with a dev address (visible in the settings list).
3. Verify real delivery on the host (cyon). Locally, `transport = 'file'` shows what WOULD be sent — real delivery (SPF/DKIM, the receiving side) still has to be checked on the host.

### E. operator, ongoing (no deploy)

Backend **Service → E-Mail** (`EmailSettingsController`, [`backend.md`](backend.md)):
«Übersteuern» on a config-only row opens the edit prefilled with the config values
(the first save creates the override); edit to/cc/subject/routes per form key, active
toggle (temporarily disable an override without losing it), reset (back to the config
seed). The same screen's second section «Beleg-Mails» edits the document mails (below).
The sending account (`config/client/mail.inc.php`) is NOT edited on this screen — it is
a file on the server.

## form-mail settings v2 (backend-editable, 2026-07-18)

Recipients, CC, subject and recipient **routing** per form key are operator-
editable in the backend (Service → E-Mail, `EmailSettingsController`, role
ADMIN) — built per
[`../03-development/email-settings-v2-bauplan.md`](../03-development/email-settings-v2-bauplan.md)
(owner decisions E1–E4 recorded there).

Help (ADR-048): `Service/EmailSettingsController/list.help` (module-backend) is attached by
`listAction()` on a page load at the right end of the toolbar slot (`toolbar: true`, HELP-003 — like every list page, owner 2026-11-15; the slot shows it even without a toolbar template); it also explains the fields of
both edit dialogs, which are popups and carry no trigger. The cross-screen guide «E-Mails:
Absender, Beleg-Mails, Postausgang» is module-mailing's `Backend/Guide/emailFlow.help`.

- **Resolution (single point: `EmailService::resolveFormSettings`):** the form
  key + body template MUST exist in `emailConfig` `forms` (throw otherwise —
  templates/keys are code). to/cc/subject/routes come from the backend
  {@see EmailFormSetting} record when one exists **and is active** (wins
  **completely**), else from config (config = seed/fallback,
  `navigation.default.json` pattern). «Zurücksetzen» in the UI deletes the
  record → config applies again.
- **Active flag (`EmailFormSetting::active`, default true):** an override applies
  only while active. Toggling it off (the list switch, like the navigation
  `active` toggle) keeps the record but makes resolution fall back to config —
  the operator can disable an override temporarily (e.g. during a form change)
  without losing the entered recipients. The list shows the effective state as a
  badge: «Backend» (active) / «Backend inaktiv» (dormant → config) / «Config» (no
  record — with the button «Übersteuern»). A record whose key left the config stays
  listed with «(nicht mehr in der Config)»; its ⋮ offers only «Zurücksetzen».
- **Routing:** `sendForm(formKey, context, replyTo, routeKey)` — the controller
  passes a **server-validated form option value** as `routeKey`; it picks a
  `routes` map entry that replaces the recipients and optionally the subject.
  Unknown key → defaults + error_log. User input only ever selects a key from
  the server-defined map — never an address, never subject text.
- **Kundenstamm seam (v3):** recipient entries are literal addresses in v2; the
  reserved `ref:{source}:{id}` format (e.g. `ref:customer:1042`) is rejected by
  the validator on save and dropped (error_log) at send time.
  `EmailService::resolveRecipients()` is the single method v3 extends.
- **Storage:** `data/framework/mail/emailFormSettings.json`
  (`#[Entity('file', …)]`, collection mode, `invalidatesCache: false` — mail
  settings never render into cached pages). Multiple recipients are first-class
  lists; v1 config comma-strings keep working (normalized on read).
- **No recipient resolvable** (empty config `to` + no entity, or only `ref:`
  entries) → normal `false` failure path + `getLastErrors()`, not a throw. The visitor gets the
  form's general send error, so the list says it beforehand (2026-12-19): a form row carries the
  badge «kein Empfänger, wird nicht gesendet» (with routes «kein Empfänger, nur mit Route
  gesendet»), a `recipientsOnly` row the quiet text «kein Empfänger, niemand wird benachrichtigt»
  (an intended state). `statsReport` is a form row: its job fails without a recipient. The list and
  the prefilled «Übersteuern» mask take the recipients from `EmailService::formRecipients()`, so a
  config `to` / `cc` given as a LIST shows its addresses (it read «Array» before).
- **Recipients alone (`'recipientsOnly' => true`, 2026-11-02):** for a mail that writes
  its own text, such as an alert: the entry has no template, is read with
  `EmailService::formRecipients()`, `sendForm()` still throws on it, and the edit mask
  offers the recipients only; `'note'` says in the list and the mask what it is for.
  First user: `backendCodeLock` ([`login.md`](login.md) «code refused»); second:
  `apiLoginCap` (an address reached the daily limit of z77 App sign-in codes,
  [`api.md`](api.md) «app users», ADR-058); third and fourth:
  `accessAlarm` (a sign-in door under attack) and `errorAlarm` (a page answered 500), both
  [`access-log.md`](access-log.md) «alarm mails», each with a template of its own. A project with
  its own `emailConfig` copies the entries, the whole file wins.

## document mail kinds — «Beleg-Mails» (step 3 of the mail plan, 2026-10-22)

The mail that carries a business document to the customer has its own SUBJECT and TEXT per
KIND, fixed in the e-mail service like a form mail («eigener Dienst», owner 2026-10-22) and
edited in the SAME place — Service › E-Mail, second section «Beleg-Mails». The sender is the
installation's identity (`config/client/mail.inc.php`), as for every mail; nothing per kind.

| Piece | Detail |
|---|---|
| Kinds | DECLARED by the module that owns the document, config key `documentMails` (kind => `label`, `subject` / `body` per language, optional `facts` per language — the fact line, 2026-11-13 —, `placeholders` name => description) — `DocumentMailKinds::fromModules()`, the registry pattern of `mailAttachments`; a project adds one through `App/Config/documentMailsConfig.inc.php`. German (`de`) required; a kind is lower-case kebab; two modules declaring one kind is refused |
| Shipped | module-debtor: `invoice` «Rechnung», `invoice-replacement` «Rechnung (ersetzt eine frühere)» (a document that replaced another — ADR-054 decision 23; extra placeholders `{ersetzt}`, `{ersetzt_id}`, `{ersetzt_datum}`), `credit-note` «Gutschrift», `dunning` «Mahnung» (SENT — the dunning notice per notice since 2026-11-13, debtor.md); module-order: `quote` «Offerte», `order-confirmation` «Auftragsbestätigung», `delivery-note` «Lieferschein» (SENT since 2026-11-13 — the order window's «Senden ▾», order.md). Each de + en. Every sender goes through debtor's shared `Mail\DocumentMailer` (recipient rule, `documentMail()`, the outbox queue, the history) |
| Defaults | the E-Mail-Standard (owner 2026-11-13, see the section below): subject «Rechnung {nummer} · {absender}» (en «Invoice {nummer} · {absender}»; « — » until the dash sweep of 2026-12-22, TEXT-DASH-001 — a subject stored by an installation keeps its form, a dangling «—», «,» or «·» is trimmed when the sender is empty); fact line «Rechnung {nummer} · {betrag} · zahlbar bis {faellig}» (per kind: «Rechnung {nummer} (ersetzt {ersetzt}) · …», «Gutschrift {nummer} · {betrag}», «Zahlungserinnerung zu Rechnung {nummer} · offen {betrag}», «Offerte {nummer} · {betrag}», «Auftragsbestätigung {nummer} · {betrag} · Termin {termin}», «Lieferschein {nummer} · geliefert am {datum}»); the text opens with `{briefanrede}` and is NEUTRAL — no «Sie», no «du», so one text fits every Briefanrede («Die Rechnung {nummer} liegt als PDF bei, mit QR-Einzahlungsschein. / Besten Dank für die Zusammenarbeit.») — with NO greeting formula and NO signature (before 2026-11-13: «Guten Tag … Freundliche Grüsse / {anzeigename} / {absender}»). The subject does NOT end in the number (KAM_NUMSUBJECT, rule above) |
| Placeholders | debtor's kinds: `{nummer}` document number, `{kunde}` name of the billing address, `{betrag}` total with currency («CHF 1'234.50»), `{datum}` document date, `{faellig}` due date (invoice), `{absender}` mandator name (the company), `{anzeigename}` the display name of the sender identity chosen under «Senden als» (owner 2026-10-23), `{briefanrede}` the greeting of the document's address (2026-11-13, `LetterSalutation`, filled by `DocumentMailer` in the mail's language) — filled by `Mail\InvoiceMails::values()` (`Mail\DunningMails` for `dunning`: `{betrag}` the notice's open amount, `{datum}` the notice date); module-order's kinds the same names (no `{faellig}`) from `Mail\OrderMails` (`{betrag}` the stored total, `{datum}` the order date, the delivery note's «Leistung von») plus `{termin}` the order's date of service (order confirmation); `{absender}` / `{anzeigename}` by `DocumentMailer`; a placeholder without a value stays as written |
| Override | `EmailDocumentSetting` (file entity, `data/framework/mail/emailDocumentSettings.json`): subjects / facts / bodies per language + `active`. While active it wins COMPLETELY (the form mails' rule) — the fact line too once the record was saved with one; a record from before the fact line (`facts` = []) keeps the declaration's, and the editor shows that one so a save keeps it; switched off it is kept but dormant; «Zurücksetzen» deletes it. Validator: German subject and text required, a subject CR/LF-free and ≤ 150, a fact line one line ≤ 200 (optional), a text ≤ 5000 |
| Resolution | `EmailService::documentMail(kind, language, values)` — the ONE place: record (active) else declaration; the document's language when BOTH its subject and text are filled, else `de`; `{name}` replaced through `Z77\Shared\Mail\Placeholders` (since 2026-12-04, shared with the newsletter, ADR-062: ONE pass — `strtr`, a value's `{x}` is never filled again —, known names only; `text()`, `html()` with values escaped `ENT_QUOTES | ENT_SUBSTITUTE` (`&#039;`, read by old mail clients), `subject()` flattened, `names()`; harness `mail-standard` G/H) (line breaks of a value flattened in the subject); a body LINE of nothing but placeholders that all resolved to '' is dropped (2026-10-23 — `{anzeigename}` on its own line leaves no blank line when empty); the fact line likewise drops a « · » SEGMENT whose placeholders all resolved to '' («· Termin {termin}» without a date), an unknown placeholder stays as written; a fact line left EMPTY for the chosen language falls back to the German one (only an empty German line means no line). `documentMailLanguage(kind, language)` answers the language alone (for language-bound values: the Briefanrede). Answers text — the sender (the outbox) renders the body through `emails/documentMail` (paragraphs escaped, line breaks `<br>`) inside `emails/layout` |
| Screen | Service › E-Mail › «Beleg-Mails» (the section shows only when a module declares a kind): one row per kind (label, kind, the effective German subject, languages, origin «Modul» / «Backend» / «Backend inaktiv»), the switch where a record exists, ⋮ → «Bearbeiten» (a declared kind) / «Zurücksetzen» (a record exists), «Anpassen» on a module-only row; a record whose kind no module declares any more stays listed with «(kein Modul sendet diese Art mehr)» and can only be reset. Actions `document-actions`, `document-edit`, `document-toggle-active`, `confirm-document-reset`, `document-reset` of `EmailSettingsController`; the dialog has subject + «Faktenzeile» + text per language and the placeholder list, and says the text opens with `{briefanrede}` without greeting formula or signature |

## the e-mail standard — machine-sent mails say so (owner decision 2026-11-13)

Board «E-Mail-Standard — Entwurf 2026-11-13» on the developer canvas (approved «perfekt genau so»).
Every mail the system sends by machine is recognisable as such and accepted by its reader: facts
first, a greeting that fits the person, a closing that says a machine wrote it and who answers
questions, the company at the foot. No norm prescribes the wording (DIN 5008 / SN 010130 shape
the form only); Art. 954a OR requires the full registered firm in the correspondence — the foot
names it.

| Piece | Detail |
|---|---|
| Fact line | bold, on top of a DOCUMENT mail — the kind's `facts` (see «document mail kinds»), editable per language under Beleg-Mails; empty in the mail's language → the German line; empty in German too → no line |
| `{briefanrede}` | the greeting, first paragraph of the text — kernel `LetterSalutation::resolve()`: the ADDRESS's «Briefanrede» (module-contact `address.letter_salutation`, copied into debtor's `AddressSnapshot` — `invoice.addr_letter_salutation`, `sales_order.bill_/ship_letter_salutation`, migrations `Version20261113150000`) as written («Sehr geehrter Herr Meier», «Liebe Lulu»); empty → in German «Guten Tag» + salutation + title + name («Guten Tag Frau Dr. Muster»), no person (no name, no salutation, «Firma») → «Guten Tag»; other languages greet alone («Hello», «Bonjour», «Buongiorno» — the German salutation field is not put into a foreign sentence). `DocumentMailer::compose()` fills it in the language the mail renders in (`EmailService::documentMailLanguage()`) from `DocumentMail::$address` (each sender passes its snapshot) |
| Neutral text | one text per kind fits «Sie» and «du» only when it uses neither — the seeds are written so; the informal tone comes from the Briefanrede, there is no Du/Sie switch |
| Closing of a document mail | set by `emails/documentMail`, NOT editable: «Diese Nachricht wurde maschinell erstellt. Fragen beantwortet gerne:» + the «Senden als» identity's name (bold), e-mail, phone (optional field of the identity, 2026-11-13 — no phone, no line); plain text, no `mailto:` link (the text half would repeat it). Carries `data-z77-closing` (`MailClosing::MARKER`). Texts per language in `MailClosing` (de / en / fr / it, else German) — in the TEXT's language (`DocumentMailer` passes `language`), not the translator scope, so an English invoice closes in English where the installation knows German only |
| Closing of every other template mail | `emails/layout` adds «Diese Nachricht wurde maschinell erstellt.» when the body has no `data-z77-closing` — the app's sign-in code, «neues Gerät», DMS «ZIP bereit», the form mails, the member mails. No «Fragen beantwortet gerne» (no person) |
| Company foot | `emails/layout`, for EVERY template mail: a divider (one thin 1px line — the short dark accent at its start dropped, owner 2026-11-13) and, smaller and grey, the full company name (bold), the address on one line, phone · e-mail · web on the next — only the filled parts. From `MailCompany::current()`: ONE module registers a `MailCompanySource` under the config key `mailCompany` (module-mandator: `Mail\MandatorMailCompany` — name, address suffixes, street + no., zip + city, the country when not CH, phone, e-mail, website). Rendered with the body (the outbox: at QUEUE time). No source, nothing filled, the source throws (logged) → no divider, no foot; two modules declaring one, or a class that is no source → `LogicException` (loud) |
| Text half | `HtmlToText` reads it as: fact line ¶ Briefanrede ¶ text ¶ closing lines (single-spaced) ¶ company lines — no link, so the URL parity is untouched (`tests/mail-standard.php`) |
| Operator texts | a text saved under Beleg-Mails before 2026-11-13 keeps its own greeting and signature — the closing block then follows it (signature twice). The operator removes them in the editor (see `## pending` MAIL-STANDARD-TEXTS-001) |

## inline images — the e-mail logo (owner decision 2026-10-23)

A document mail shows the mandator's e-mail logo at the top, as an INLINE part of the mail
(not a remote URL: no «load images?» prompt, no tracking look, works offline). Separate from the
print logo because Outlook (desktop, Word engine) draws an image at its INTRINSIC pixel size and
ignores CSS widths — the file must already be the display size (≈ 100 px wide); nothing is
resized here.

**Since 2026-11-20 (the mandator's logo set-up window, [`mandator.md`](mandator.md))** the source
answers the e-mail variant the server derived (2× its display size, ≤ 96 KB) with **density 2**:
`InlineImage::fromFile($path, $alt, $density)` divides the pixel size by it, so the `<img width
height>` are the display size — Outlook honours those HTML attributes (it ignores only CSS widths).
The old «Logo (E-Mail)» path (`email_logo_path`) is no longer read (owner 2026-11-20). The mail's inline part is
named `logo.<ext>` (the derived file lies in `var/cache/mandator-logo/<sha256>/`).

| Piece | Detail |
|---|---|
| The slot | a template writes an EMPTY element with `data-z77-inline="<name>"`. The LOGO's slot `<p data-z77-inline="logo" style="margin:0 0 24px;"></p>` sits in the shared `emails/layout` above the body (owner 2026-11-12, before: in `emails/documentMail` and the DMS ZIP mails only) — so EVERY template mail carries the logo (document mails, the app's sign-in code, «neues Gerät», ZIP, …) and a body template never writes it; a project that overrides `emails/layout` writes it there itself. The stored / rendered HTML holds only the slot, never a path |
| Resolution | `InlineImages::embedInto(Message)` — called by `Mailer::send()` for every HTML body that has a slot (`hasSlots()`, so a mail without one never loads the registry). Per name: the registered `InlineImageSource` answers an `InlineImage` (path, real pixel size from `getimagesize()`, alt) → `Message::embed(path, cid)` (cid `logo.<12 hex>@z77`) and the element gets `<img src="cid:…" width height alt style="display:block;border:0;…">`, the attribute removed. No image (nothing stored, file missing / unreadable, not PNG / JPEG / GIF by its header, no module registers the name) → the WHOLE element is removed, the mail is what it was without the slot. A source that throws is logged (`error_log`) and treated as «no image» — an image never stops a mail |
| Why SEND time | the outbox renders bodies at QUEUE time and sends minutes or hours later; resolving in the `Mailer` — like the attachments — means a logo changed in between is the one that goes out, and it is the ONE place the outbox and `EmailService::send()` both pass |
| Registration | config key `mailInlineImages` (name => `InlineImageSource` class, no-arg constructor) or `App/Config/mailInlineImagesConfig.inc.php` — the `mailAttachments` registry pattern; a name by two classes is refused, a bad entry fails loud at the first mail with a slot. Shipped: module-mandator `logo` => `Mail\EmailLogo` (the logo window's e-mail variant, `email_logo_document_id` — 2026-11-20; alt = the mandator's name, mandator.md) |
| MIME | an `Attachment` with a `contentId` is inline (`isInline()`, shape `CONTENT_ID_PATTERN`); `Message::attach()` sorts it into `getEmbedded()`; `MimeMessage` writes `multipart/related; type="text/html"` with `Content-ID: <…>` and `Content-Disposition: inline`. No HTML body → inline parts are left out |
| Text half | the `<img>` carries no link, so the URL parity of `HtmlToText` is untouched; the empty slot leaves nothing in the text |

## sender identities — «Senden als» (owner decision 2026-10-23)

A mail a staff member triggers («Alle per E-Mail senden …» of the booking print; since 2026-11-13
the order's «Senden ▾» and the dunning notice; since 2026-12-07 the newsletter's send and test mail — newsletter.md NEWSLETTER-SENDER-001) goes out in HIS name. The SMTP account stays the sender —
SPF / DKIM / DMARC are aligned to it — and the person only signs:

| Header | Value |
|---|---|
| Envelope sender (`MAIL FROM`), From ADDRESS | the account: `config/client/mail.inc.php` `fromAddress` (e.g. `no-reply@z77.ch`), as before |
| From DISPLAY NAME | the chosen identity's `name` («Max Muster» → `From: "Max Muster" <no-reply@z77.ch>`) — `Message::fromName()`; the `Mailer` keeps a name the message carries and fills only the address |
| Reply-To | the identity: `"Max Muster" <max.muster@example.ch>` — `Message::replyTo(address, name)` |
| A template mail | `EmailMessage::signedBy($identity)` sets both; `EmailService::send()` applies a display name without an address (`EmailMessage::fromName()`, dropped silently before 2026-11-01). `InvitationFlow::inviteAsOperator()` and `sendJoinActivated()` take the identity as an optional `?SenderIdentity $sender` argument (`inviteAsOperator()` has `$language` after it) (`tests/mail-sender-identity.php`, `tests/member-operator-invite.php`) |
| Text | `{anzeigename}` in the document mail kinds = the identity's name |

| Piece | Detail |
|---|---|
| Where they live | `BackendUser::$senderIdentities` (`sender_identities`, 0..n rows `{name, email}` + `phone` when set — 2026-11-13, the closing block of a document mail names it; a row without it reads ''), the first the default, edited in System › Benutzer › «Absender für E-Mails» (backend.md «user management») |
| The rule | `SenderIdentity::problems()` — display name required, ≤ 80, none of CR/LF `"` `\` `<` `>` `@` (a name that reads like an address is the look-alike sender); address deliverable, ≤ 254; the optional phone ≤ 40, one line. The user form and the outbox ask the SAME rule |
| The one resolution | `SenderIdentities` (kernel shared, Rule 9): `ofCurrentUser()` (the logged-in backend user via `CurrentUserService`), `all()`, `default()` (index 0), `choose(index)` — the POSTED INDEX is re-checked against THIS user's list and the identity's validity (Rule 7); null = refuse. `userId()` for «Ausgelöst von», `viewModel()` for the page: it preselects the index `choose()` was asked for on the SAME object, else the default (2026-12-20, NEWSLETTER-SENDER-002) |
| The page | the shared partial `partials/senderIdentityField` (`Z77\Shared`): several → a select «Senden als» («Name <email>», the default preselected, posts `sender` = the index); one → read-only + hidden index; none → «Erfasse zuerst eine E-Mail an deinem User.» with a link to the user administration when `canReach()` allows it, NO field — the caller renders no send button and its POST refuses (`SenderIdentities::MISSING`) |
| The outbox | `OutboxDraft::withSender(identity, userId)` stores the identity as a snapshot on the row (mailing.md); the job signs with it at send time |

Rejected at the decision: the identity's address as the From ADDRESS (breaks DMARC alignment —
the receiving side rejects mail that claims a domain the account cannot sign, MAIL-SPAM-001);
Reply-To from the mandator's e-mail (the former rule of step 3 — removed: the answer belongs to
the person who sent).

### seed-address convention (config `to` = developer test inbox)

The config `forms[*].to` is the **developer's world**, the backend override is
the **operator's world** — do not collapse them by seeding the client's real
address in config:

- **Config `to` = a deliverable, developer-controlled address** (e.g.
  `webmaster@{project-domain}`). The developer is responsible that it exists
  (mailbox or forwarding) — otherwise pre-launch delivery tests on the staging
  host (cyon; locally `transport = 'file'` shows the mail but never delivers it)
  prove nothing. It must NOT be the client's production recipient — every
  dev/staging test would otherwise mail the client before launch, and a project
  that is never configured in the backend would silently send production mail to
  a stale config address.
- **Production recipient lives in the backend override**, set at handover.
- **Go-live check:** no form may go live with origin still «Config» on a
  developer address — the `EmailSettingsController` list shows the origin
  («Config» vs. «Backend») + effective recipient per key, so this is a visible,
  checkable state, not a hidden one.
- Deliberately a **convention, not a mechanism** (no framework enforcement — the
  address's existence is operational/DNS, outside the app). The structural
  safety for OUTBOX mail exists since 2026-12-04: the mail redirect of a
  non-production door (`mail.redirectAllTo`, section «mail redirect» below,
  ADR-062). It does not cover in-request mail such as a form's notification,
  so this convention stays for form mails.

## mail redirect — a non-production door (2026-12-04, ADR-062)

`Z77\Shared\Mail\MailDoor` decides per request whether outbox mail may reach
its recipient. NON-PRODUCTION when the request host differs from the host of
`CANONICAL_BASE_URL` (lower-cased, a leading `www.` ignored on both, a port
counts), when DEBUG is on, or — in an HTTP request — when `CANONICAL_BASE_URL`
is empty (fail-closed). The CLI (cron) is production unless DEBUG is on.
`next` and `current` share `config/client/` and the database, so the host is
the one thing that tells the doors apart.

- Config: `redirectAllTo` in the shared `config/client/mail.inc.php` (default
  `''`, kernel default `mail.default.inc.php`).
- `OutboxService::queueBatch()` on a non-production door: `recipient_email` =
  `redirectAllTo`, the original in `intended_recipient`, subject prefix
  `[Test → <original>] `; without `redirectAllTo` the draft is REFUSED («Auf
  dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo ist
  nicht gesetzt.»). A draft carrying `withRedirect()` (the newsletter's stamp,
  decided at the click) uses it and never asks the door. The Postausgang shows
  «<test inbox> (für <original>)».
- Outbox mail only: in-request mail (`Mailer::send()` directly — a login code,
  a form mail) is NOT redirected; a redirected login code would lock the tester
  out.
- **Deploy note:** a staging door or a DEBUG-on release without `redirectAllTo`
  can no longer queue ANY outbox mail, document mails included. Set the key
  before using `next` or DEBUG.
- **The reverse direction is a hosting rule, not a code check** (ADR-062 reasoning, precision
  2026-12-12, external review 08): a `next` docroot that also answers the canonical host would
  classify as production and send for real — name-based vhosts route the canonical host to
  `current`; the hosting MUST NOT map the canonical host to `next`.
- Harness `tests/mail-redirect.php`.

## setup check — «Ersteinrichtung» step 9 (2026-11-19)

`Z77\Module\Backend\ProjectHealth\MailSenderCheck` (id `mail.sender`, slot 90, target Service › E-Mail) is open while `config/client/mail.inc.php` has `enabled = false` («E-Mail-Versand einschalten»), the transport `file` («E-Mail-Versand einrichten (Transport «file»)») or no `fromAddress` («E-Mail-Absender erfassen») — read like `Mailer::create()`, one `MailConfig::load()`. Registered in module-backend's `projectChecks`; test `tests/mail-sender-check.php`. Plan: [`project-health-bauplan.md`](../03-development/project-health-bauplan.md).


## rules

- When a template mail goes to a person who reads another language than the request's (ADR-056) → MUST set `EmailMessage::language($code)`: `EmailService` renders body AND layout inside `Translator::inLanguage()` (every `t()` answers in it, the layout's `<html lang>` and the templates' `$mailLanguage` say it) — and MUST translate the subject with the same code, which the service does not touch. Null = the current language, as before.
- When sending mail → MUST build a `Message` and pass it to `Mailer::send()` (`Mailer::create()`); MUST NOT hand-assemble MIME or open an SMTP socket outside `SmtpTransport`.
- When putting any user/data-derived text into a header (subject, display name, attachment filename) → MUST route it through `Message`/`Attachment` (which reject CR/LF and sanitise); MUST NOT concatenate raw input into a header line.
- When mailing a stored DMS document directly (not a business document — those go through the outbox, see the document-mail rule below) → MUST go through `DocumentService::send()` (it enforces the `DocumentKind::mailable()` policy + reads bytes via `BlobStorage`); MUST NOT read the blob and build the attachment in a controller.
- When mail might be unconfigured → MUST treat `Mailer::send()` throwing `RuntimeException` as expected (surface it as a flash); MUST NOT assume `config/client/mail.inc.php` exists or `enabled = true`.
- When reading the mail account (`config/client/mail.inc.php`: transport, SMTP credentials, sender, `redirectAllTo`) → MUST go through `Z77\Shared\Mail\MailConfig::load()`; MUST NOT call `getBaseConfig('config/mail')` itself — the default `cachePersist: true` would put the SMTP password into APCu, which every vhost of the PHP pool can read (MAIL-CONFIG-001; checked by `tests/mail-sender-check.php` M10/M11)
- When adding a transport → MUST implement `MailTransport::send(string $sender, array $recipients, string $data)` and assert reply codes; MUST NOT trust the visible `To:`/`From:` headers for the envelope (use the `MimeMessage::build()` envelope).
- When a public form should send its mail → MUST declare it as a `FormDefinition` and let `PublicFormHandler::process()` call `sendForm()` ([`forms.md`](forms.md)); MUST NOT call `sendForm()` from a hand-written form cascade in the controller.
- When sending a form/notification mail from app code → MUST go through `DI::getEmailService()`. Recipient ownership (owner decision 2026-07-18, review-email-service-usage.md §2): **static, operator-defined recipients** (contact-form class) → `sendForm()` + emailConfig form key (backend-editable in v2); **dynamic, data-driven recipients** (mail to a user, an entity owner) → `send(EmailMessage)` with `->to()` in the controller. MUST NOT hardcode a static operator recipient in a controller.
- When setting a sender → MUST leave the From ADDRESS to the installation identity (`config/client/mail.inc.php`, SPF/DKIM/DMARC-bound); the per-mail "sender" is the display name (`Message::fromName()`) and Reply-To. `EmailMessage::from()` stays the exception for verified same-domain identities (a From control system is planned — see pending).
- When a record remembers the identity of an earlier step (a newsletter's test mail) → MUST propose it with `preselect(name, email)` before `viewModel()`; MUST NOT store the index (it is a position in the user's list)
- When an action draws its send page again after the POST → MUST ask `choose()` and `viewModel()` of the SAME `SenderIdentities` object (the posted choice then stays selected); MUST NOT build a second one for the page
- When a staff member triggers a mail → MUST sign it with one of HIS sender identities through `SenderIdentities` (page: `partials/senderIdentityField`; POST: `choose($index)`, refuse on null) and pass it on (`OutboxDraft::withSender()`); MUST NOT take the address or name from the request directly, fall back to another user's identity, or send when the user has none.
- When passing user input into a mail → MUST hand it to the template context (templates escape via `e()`); the only user-controlled header is Reply-To (validated, silently dropped when invalid); MUST NOT feed user input into subjects, recipients, or template paths.
- When a mail carries a link back into the installation → MUST build its origin from `Request::getBaseUrl()` / `CANONICAL_BASE_URL` (`config/client/systemConfig.inc.php`, ADR-030); MUST NOT derive it from the request's `Host` header, which the client chooses — a forged Host turns a genuine mail into an attacker-owned link (SEC-005, see [`security.md`](security.md)). On an installation where the value is unset this THROWS by design, so a cron aborts instead of mailing links that point nowhere.
- When changing the plain-text half (`HtmlToText`) → MUST keep the URL COUNT of both halves equal, a linked image included, because the receiver's filter compares them (`URI_COUNT_ODD`, MAIL-SPAM-001); MUST keep a paragraph end (`</p>`, a heading, a list) a BLANK line and a `<br>` / `</li>` / row a single break (MAIL-TEXT-002); MUST NOT re-introduce a whitespace pass that runs BEFORE the line breaks exist and cannot tell indentation from a space inside a sentence (MAIL-TEXT-001); and MUST re-run `php tests/mail-html-to-text.php` (22 checks, no bootstrap) — these rules look alike in a diff and none shows up in the HTML half anyone reads while testing.
- When a body template is written → MUST NOT write the logo slot: the shared `emails/layout` carries it, a second slot would show the logo twice. A project overriding `emails/layout` → MUST keep `<p data-z77-inline="logo" …></p>` above `$emailBody`.
- When a mail should show an image (a logo, a newsletter picture) → MUST mark the place with an empty element `data-z77-inline="<name>"` and register an `InlineImageSource` under `mailInlineImages`; the image is embedded at send time by `Mailer::send()`. MUST NOT link a remote image, write a file path or a `cid:` into a stored body, or embed in the caller — the slot is the contract, the `Mailer` the one place. **One exception, newsletter content photos** ([ADR-062](../02-decisions/adr-062-newsletter-module.md) decision 11, owner option C 2026-12-04): a newsletter content image MAY be a remote `<img>` on the installation's canonical host, a derived file of module-newsletter's own public partition; alt, width and height required; no recipient identifier in the URL (the `?v=` token is allowed). The logo stays the inline slot; every other mail keeps the rule.
- When a form mail fails → MUST treat `sendForm() === false` as the normal failure path (generic user message; cause is in `getLastErrors()` + `logs/php-error.log`); MUST NOT let a transport/config problem escalate to a 500 on a public form.
- When routing a form mail by a user choice → MUST pass a server-validated option value as `sendForm()`'s `routeKey` (it selects an entry of the server-defined `routes` map); MUST NOT derive recipients or subject text from user input directly.
- When a module mails a business document → MUST take subject and text from `EmailService::documentMail()` (its kind declared under `documentMails` in the module's config, German required) and queue the mail through the outbox (mailing.md); MUST NOT hard-code a subject or text in the sending code, read `emailDocumentSettings.json` directly, or put the document's text into the template as markup (it is plain text, escaped by `emails/documentMail`). A sending module fills `{anzeigename}` with the chosen identity's name and keeps `{absender}` the company (mandator).
- When reading form-mail settings anywhere → MUST go through `EmailService::sendForm()` (entity-first resolution); MUST NOT read `emailConfig` `forms` directly in app code — a backend override would be silently ignored; a screen that must SAY where a form mail goes uses `EmailService::formRecipients()` (same resolution, 2026-09-26). (The `EmailSettingsController` list is the one legitimate direct reader — it displays both tiers.)
- When declaring a form key in `emailConfig` `forms` → the `to` MUST be a deliverable, developer-controlled test address (e.g. `webmaster@{domain}`), NOT the client's production recipient (which is set in the backend override at handover); the developer MUST ensure that address exists (mailbox/forwarding) on the staging host. Before go-live no form may still show origin «Config» on a dev address (visible in the `EmailSettingsController` list).

## known issues

- **MAIL-CONFIG-001** — resolved 2026-12-11 (security verification). Five places read `config/client/mail.inc.php` with `getBaseConfig('config/mail')` and its default `cachePersist: true` — `Mailer::create()`, `MailDoor::current()`, `ZipBundleService::mailSender()`, the newsletter's `MailSetup::fromConfig()`, `MailSenderCheck`. Whichever ran first in a request persisted the whole file, SMTP password included, into APCu for a year; APCu is shared by every vhost of a PHP pool, so a co-hosted installation could read it. Now one accessor, `MailConfig::load()`, with `cachePersist: false` (read once per request, held in the local tier only); an edited file counts on the next request. An entry persisted before the change stays in the pool until the next «Cache leeren» or release switch (a release has its own pool).

- **MAIL-FILE-NAME-001** — resolved 2026-12-05 (reported by a client project, F-19). `FileTransport` named a file with `substr(hrtime(true), -4)`; on Windows those digits always end in `00`, so two mails of the same second to the same address shared a name and the second overwrote the first (60 outbox mails, 58 `.eml`). It now opens the file with `fopen(..., 'x')` — never overwrites — and adds `-1`, `-2`, … on a clash. Development transport only. Verified ad hoc: 60 mails in one second, 60 files.
- **MAIL-SETTINGS-UI-001** (2026-10-10, ADR-049 revision / ADR-047 addendum): the Service → E-Mail dialogs carry their actions in the shared row `partials/modalActions` — the edit form under the header with the «n Fehler» link (ids `es-*`; the Beleg-Mail editor the same with ids `ed-*`), the reset confirm (no input field) at the bottom (`end`). The row ⋮ is a context menu (`.be-menu`, MENU-001 — no dialog, no «Schliessen») with «Bearbeiten» / «Zurücksetzen». Save (also the first one, which creates the override), reset and the active toggle answer IN PLACE: `replaceRow('email-setting', key)` with `_row.tpl.php`, the list's own row partial (or `removeRow` when a reset leaves a key that is no longer in the config), plus an in-place flash. core.js wires the replaced row's switch, ⋮ and «Übersteuern» (FETCH-ROW-001). Don't assume the list badge «n» changes — only a reset of an entity-only key removes a row, and the count stays until the next load.
- **MAIL-SPAM-001 — resolved 2026-09-11: on cyon, send via `transport='smtp'`, not `'mail'`.**
  Cause chain (2026-09-09): `PhpMailTransport` → local sendmail → cyon's rspamd gateway
  scores 6.7 (9.00 of it `RBL_AMI_NOIP` — a locally injected mail has no client IP) →
  prefixes `[SPAM]` to the subject → the DKIM signature the server just made (covers
  `Subject:`) is broken → receiver: `dkim=fail`, `dmarc=fail (p=REJECT)`, phishing
  warning.
  Fix, two parts shipped together: (1) SMTP submission (`mail.cyon.ch:465`, `ssl`,
  authenticated as the From mailbox) — the gateway now sees `RCVD_VIA_SMTP_AUTH` and a
  whitelisted last hop (`RWL_AMI_LASTHOP` −4.00) instead of `RBL_AMI_NOIP` +9.00;
  (2) header hygiene in `MimeMessage` / `HtmlToText` / `LoginFlow` (quoted-printable,
  `X-Mailer`, URL parity, digits-first subject — 1.85 points). Measured on a login mail
  from a client project («project A», a release of 2026-09-11): `X-Spam-Status: No,
  score=-5.0`, Gmail `dkim=pass header.i=@<project A's domain>`, `dmarc=pass`, no `[SPAM]` — and that across a
  cyon-hosted forwarder (gateway passed twice). The two parts were not measured
  separately; the SMTP swing (≈13 points) is what carries the margin, the hygiene alone
  would have left ≈4.85. Remaining symbol: `KAM_LOTSOFHASH` (0.25, 64-hex token) — kept
  deliberately, not worth touching a reviewed security primitive.
  **Confirmed on a second client project the same day** — «project B», contact form, a
  release of 2026-09-11, From `no-reply@example.ch` (its own domain): `esmtpa` hand-off,
  `X-Authenticated-Sender: no-reply@example.ch`, `RWL_AMI_LASTHOP` −4.00 and
  `RCVD_VIA_SMTP_AUTH` present, no `RBL_AMI_NOIP`, `X-Spam-Status: No, score=-2.6`, Gmail
  `dkim=pass header.i=@example.ch`, no `[SPAM]` — again across a cyon forwarder. Two
  symbols are worth knowing before someone hunts the difference to project A's −5.0:
  **`FREEMAIL_REPLYTO_NEQ_FROM` +2.00 is structural for a contact form** (Reply-To is the
  visitor's address, and most visitors are on a freemail host — nothing to fix, the
  Reply-To is the point of the form), and `NEURAL_SPAM` reported `[1.000]` while scoring
  0.00 (cyon's classifier is not weighted into the total; ignore it, it is not a signal we
  can act on). Both mails also carry the hygiene from part (2): `X-Mailer: z77`,
  quoted-printable on both parts, no `URI_COUNT_ODD`.
  **DMARC confirmed 2026-09-11 15:58** on a second contact-form mail, after the record was
  published: Gmail reports `dmarc=pass (p=REJECT sp=REJECT dis=NONE)
  header.from=example.ch` (project B's domain). It passes on DKIM alignment alone — SPF is aligned to
  `z77.ch` after the forwarder's SRS rewrite, not to the From domain. Note that cyon's own
  gateway still stamped `DMARC_NA` on that same mail: its resolver had the `NXDOMAIN` for
  `_dmarc.example.ch` in negative cache (SOA minimum 3600 s) from the 15:06 lookup, and
  15:58 is inside that hour. Cosmetic — the symbol scores 0.00 and the receiver's verdict
  is the one that decides. **A publishing resolver can lag a fresh DMARC/SPF/DKIM record by
  the zone's negative TTL; read the receiver's `Authentication-Results`, not the sending
  gateway's symbol list.**
  **Consequence once the domain publishes `p=reject`** (the domains measured here do): the
  failure mode of this bug changes shape. What cost a `[SPAM]` prefix and a scary banner
  would now be an outright rejection at the receiver, because the mechanism is the same —
  *something on the path edits the message and thereby breaks the DKIM signature.* SPF
  cannot catch the fall on a forwarded mail: cyon's forwarder rewrites the envelope (SRS),
  so SPF is no longer aligned with the From domain and DMARC rests on DKIM alone. Measured
  2026-09-11 across exactly that forwarder: DKIM survived. Treat any future gateway that
  appends a footer or tags a subject as a delivery outage, not a cosmetic issue — and keep
  a server-side record of what a public form received (project B writes its submissions
  to a JSON-lines file under `data/`), so a submission is still readable when its mail
  never arrives.
  **Rule for every cyon project:** `transport='smtp'` with the From mailbox's
  credentials. The measurements are recorded in the two client projects' own docs (not
  part of this repository).
- **MAIL-TEXT-001 — resolved 2026-09-20, with the fix from wdv-6.3.0.** `HtmlToText`
  swallowed the space after an inline closing tag: the whitespace pass `(> )+` → `>` also
  ate the space in `</strong> Auf`, so the text part read «Vergleichen Sie zuerst:Auf»
  (2026-09-11 login mail). The pass is gone — the line above it (`(> <)+` → `><`) already
  closes the tag-to-tag case, so everything that pass still caught was a space a sentence
  needed. The markup's indentation is taken out at the END instead
  (`preg_replace('/^[ \t]+/m', '', …)`), once the line breaks exist: only the POSITION
  tells the two kinds of whitespace apart, and at the start of the conversion the position
  does not exist yet. The fix comes from a client project on wdv-6.3.0, which hit the
  same bug in the same ported code.
  Three sharpenings of the link rule came with it (see rules): the label is compared
  without its markup and without a trailing slash, and a bare `#fragment` keeps no
  address. ⚠️ One thing we deliberately did NOT copy: their callback drops the address
  when the label is EMPTY, which loses the URL of a linked image and re-opens
  `URI_COUNT_ODD` — ours keeps it (reported back; our mail templates carry no `<img>`
  today, so this is prevention).
- **MAIL-TEXT-002 — resolved 2026-10-23: the text half had no blank line between paragraphs.**
  A document mail arrived as «Guten Tag / Im Anhang … / Freundliche Grüsse …» in the
  `text/plain` alternative while the HTML showed `<p>` paragraphs: `HtmlToText` turned `</p>`
  into ONE line break. Now `</p>`, `</h1>`–`</h6>`, `</ul>`, `</ol>` end with a blank line, a
  `<br>`, `</li>` and rows stay single (the greeting block «Freundliche Grüsse / name / company»
  stays together), and a final pass keeps at most one blank line in a row. Applies to EVERY
  template mail (the member mails too) and to rows already queued: the outbox derives an empty
  text half at send time. Harness `tests/mail-html-to-text.php` (paragraph checks),
  `tests/module-mailing.php` O3, `tests/module-debtor.php` BM25.
- **MAIL-ATTACH-001 — checked 2026-10-23, no bug found: the PDF attachment carries its bytes.**
  A received document mail (outbox job, SMTP) looked as if the part `application/pdf;
  name="rechnung-26100004.pdf"` had no base64 body. Checked in code and by test: the provider
  `invoice-pdf` returns the rendered PDF (`InvoicePdf::of()->output()`, the bytes as a string),
  `MimeMessage` writes it base64, 76-col, CRLF; `SmtpTransport` hands the SAME blob over DATA
  (dot-stuffing only touches lines starting with `.`, which base64 never has). Proof:
  `tests/module-debtor.php` BM24 sends a queued invoice mail the way the job does
  (`OutboxSender`, the real provider, `FileTransport`) and decodes the part back to the whole PDF
  (`%PDF-` … `%%EOF`, > 2 KB); `tests/module-mailing.php` O4 the same with a test provider. Most
  likely the pasted source was cut. To verify a received mail, open its full source («Original
  anzeigen» / «Nachrichtenquelle»). Don't assume a short write corrupts it silently either:
  `SmtpTransport` writes DATA with ONE `fwrite()` whose return is not checked, but the terminator
  is the end of that same string — a short write leaves the server waiting, the reply times out,
  the mail is retried, never delivered half.
- **MAIL-V2-001 — built 2026-07-18.** Backend-editable form-mail settings (see «form-mail
  settings v2» section): `EmailFormSetting` entity (incl. `active` flag) +
  `EmailSettingsController` (Service → E-Mail, navigation seed key `email` in the kernel's
  `navigation.d/kernel.json`) + entity-first
  resolution (override applies only while active), `routeKey` routing and the `ref:`
  Kundenstamm seam in `EmailService`. Backend layout mirrors navigation/backend-user
  (`be-tree--hub` + inline active switch + ⋮ — since 2026-10-22 a context menu — → edit / confirm-reset). Verified
  via CLI harness (24 checks: config fallback, active override, dormant override → config +
  routeKey ignored, route hit with/without subject, unknown routeKey → defaults, `ref:`
  dropped / only-`ref:` → false, config-route normalization, validator matrix incl. CR/LF
  subject + `ref:` rejection, entity round-trip). Open: visual UI pass by the owner (list,
  active toggle, edit modal incl. route rows, reset). Existing projects: add the «E-Mail»
  navigation entry under Service manually (seed is seed-once).
- **MAIL-SERVICE-001 — resolved 2026-07-17.** The «mail is finalised LAST» reservation
  (2026-06-29) is closed: EmailService v1 built per
  [`../03-development/email-service-bauplan.md`](../03-development/email-service-bauplan.md)
  (EmailService / EmailMessage / HtmlToText / PhpMailTransport / `Mailer` transport switch /
  emailConfig / `emails/layout` / DI registration / installer `writeMailConfig()` seed-once).
  Verified 2026-07-17: 33-check e2e harness against a fake transport (real project templates +
  configs — multipart, RFC 2047 subject, Reply-To handling incl. injection attempt dropped,
  plain-text derivation, attachments, `mail()` arg splitting with Bcc), plus the live
  contact-form submit of a client project exercising the graceful `false` path (no local MTA on the
  Windows dev box — expected). Real delivery **confirmed on cyon 2026-07-21** (that client
  project's contact form → `webmaster@z77.ch`: recipient + forwarding, Reply-To = visitor address,
  RFC 2047 subject, `multipart/alternative` with readable plain-text alternative, DKIM +
  SPF pass, `PhpMailTransport` via `mail()`). The installer seeds the file at
  `config/client/mail.inc.php` (ADR-036 split); the file map lists it as
  `RUNTIME=/skeleton/config/client/mail.inc.php` (since 2026-11-14 — the local skeleton
  still has the pre-split flat layout (`mail.inc.php` directly under `config/`) until its next install, so the linter
  may print an advisory note).
- `PhpMailTransport` relies on the platform mailer honouring `Bcc:` in additional headers
  (sendmail `-t` on Linux does; PHP's win32 SMTP mailer does) — v1 consumers don't use Bcc.
- Live SMTP delivery: proven 2026-09-11 against `mail.cyon.ch:465` (`ssl`, AUTH LOGIN) from two client projects the same day — see MAIL-SPAM-001. Before that only e2e against a loopback fake-SMTP server (2026-06-15); the dev env still has no relay (use `transport='file'`).
- `SmtpTransport` does no connection pooling / retry and `STARTTLS` uses default peer verification — fine for a transactional "send one document" flow. Mail in numbers goes through the outbox of module-mailing (2026-10-22, [`mailing.md`](mailing.md)): queued rows, the `mail-outbox` job sends 10 per minute through `Mailer` (one connection per mail), retries with backoff — still no pooling here.
- **MAIL-NAME-001** (2026-10-23): don't assume a display name keeps a quote or backslash — `MimeMessage::formatAddress()` strips `"` and `\` from an ASCII name (either would end or escape the quoted word); `SenderIdentity` refuses them up front, other callers lose them silently.
- **MAIL-SENDER-INDEX-001** — open (found 2026-12-20 in the code, no case reported). Don't assume the posted `sender` index still means the identity the page showed: it is a POSITION in the user's list. When he removes or reorders his identities in another tab between opening a send page and the click, the mail goes out as the identity now at that position (always one of HIS, never another user's); a position that is gone is refused. Closing it needs a fingerprint of the identity beside the index in the shared field and in `choose()`.
- Long non-ASCII subjects are emitted as a single RFC 2047 encoded-word (no folding) — works with common MTAs; folding is not implemented.
- `DocumentKind::mailable()` excludes `video`/`audio` only (size); everything else is attachable. There is no per-size byte cap on attachments yet — a very large attachable document would build a large message.
- **MAIL-FORM-RECIPIENTS-001** — open (reported by studio-vonaarburg.ch 2026-12-09 as FW-19, one of three parts; project priority 2). Don't assume `EmailService::formRecipients()` answers an unknown form key softly: it throws like `sendForm()` (documented in its docblock). A screen that shows «goes to …» for a key the installation has not configured dies. Workaround in the project: `OrderMail` catches the exception and fails soft. Undecided — owner's call (a soft variant, e.g. an empty answer or a `hasForm()` check, versus the documented throw).
- **MAIL-LINK-ABS-001** — open (reported by studio-vonaarburg.ch 2026-12-09 as FW-19, second part; project priority 2). Don't assume a relative link in a mail's rich text (a Beleg-Mail or form text written with `/seite`) arrives usable: nothing in `Z77\Shared\Mail` turns it into an absolute URL against `canonicalBaseUrl` (checked: no absolutising step in `Message`, `EmailService`, `HtmlToText`) — in the mail client it points nowhere. Workaround in the project: absolute links in its texts. Undecided — owner's call (absolutise at render, or refuse relative links in mail texts).
- **MAIL-TEXT-NEWLINE-001** — open (reported by studio-vonaarburg.ch 2026-12-09 as FW-19, third part; project priority 2). Don't assume one `<tr data-str="new-line">` row gives one line break in the text part: `HtmlToText::convert()` turns BOTH the opening `<tr data-str="new-line">` AND the closing `</tr>` into `\r\n`, so every such row adds an extra break and blank lines double. Not confirmed by a test; the templates using the marker (`emails/publicForm`, `statsReport`, member `confirmed-notify`) are affected alike. Workaround in the project: none named beyond `OrderMail`'s own text.

## pending

- **Owner's look owed** (2026-12-19): Service › E-Mail, the rows without a recipient. `backend-2fa` (section «dead counters») is green, 404/0: rows without a recipient, the config `to` as a list.
- **MAIL-STANDARD-TEXTS-001 — z77.ch / every installation with own Beleg-Mail texts: remove greeting and signature** (2026-11-13, owner step, not done from here): the E-Mail-Standard closes every document mail itself («maschinell erstellt · Fragen beantwortet gerne:» + the «Senden als» identity) and expects the text to open with `{briefanrede}`. A text saved under Service › E-Mail › Beleg-Mails before (`data/framework/mail/emailDocumentSettings.json`) keeps «Guten Tag … Freundliche Grüsse / {anzeigename} / {absender}» — the mail then keeps that old greeting and signs twice (its own signature, then the closing block). Per kind: «Zurücksetzen» (the new seed applies) or edit the text (replace «Guten Tag» by `{briefanrede}`, drop the signature lines; the «Faktenzeile» field shows the module's line). The record's fact line stays the module's until the record is saved.
- **MAIL-LOGO-LAYOUT-001 — a client project: drop the layout override** (2026-11-12): `override/z77/shared/res/view/templates/emails/layout.tpl.php` of one client project existed only to put the logo slot above the body — the framework layout does that now. Until the project takes framework ≥ this change nothing differs; after it the override is a stale copy (it also hard-codes `lang="de"`, ADR-056). Before this change that project's document / ZIP mails carried TWO slots (layout + body) — check whether its logo showed twice. Project-side step, not done from here. Since 2026-11-13 the framework layout also writes the E-Mail-Standard's note «maschinell erstellt» and the company foot (`MailCompany`) — a project overriding `emails/layout` has neither until it drops or updates its copy.

- **Decide the fate of `DocumentService::send()`** (checked 2026-11-14): it has no caller in the framework and no backend UI — the Phase-6 send modal did not survive the Drive rebuild (documents.md MAIL-DMS-001). The Phase-7 plan «a module generates a PDF → `saveGenerated()` → `DocumentService::send()`» is superseded: business documents go out through the outbox, the PDF rendered at SEND time by an attachment provider (`invoice-pdf`, `dunning-pdf`, `order-pdf` — mailing.md), never through the DMS. Options: keep it as the API for mailing a stored DMS document (then build its UI and check the attachment path live over `transport='smtp'`), or remove it.
- **E-mail logo — owner's live look open** (built 2b09a5d, 2026-10-23): upload the logo in the window «Firmenlogo» (Mandant › Briefkopf › «Firmenlogo …»; since 2026-11-20 no path field), send a document mail (booking print → «Alle per E-Mail senden …»), check Outlook (desktop + web) and Gmail: logo at its size, no «Bilder herunterladen» prompt, not listed as an attachment, the PDF there, blank lines between paragraphs in the text part. Needs mandator migration `Version20261023120000`: applied on `z77ch_main`, missing on `z77ch_initial`, z77.ch live server applied (checked 2026-11-13 at the deploy of 9bf79bf). Since 7cb4e30 the logo sits in the shared `emails/layout` — check it on an invoice mail AND on the app sign-in code mail.
- **Beleg-Mails — owner's look open**: Service › E-Mail › «Beleg-Mails» (rows, «Anpassen», the dialog per language, the switch, «Zurücksetzen») — built and committed f1086d6 (2026-10-22), not seen in a browser.
- **Owner's look — Beleg-Mails for offer / order confirmation / delivery note / dunning** (SENT since 2026-11-13, `abb8997` — providers `order-pdf` / `dunning-pdf`, the order's «Senden ▾», the dunning notice's ⋮): order.md and debtor.md `## pending`.
- **v3 Kundenstamm:** resolve `ref:{source}:{id}` recipient entries against the customer master (extend `EmailService::resolveRecipients()`, add the UI picker + lift the validator rejection) — see the v2 bauplan's «Bewusst NICHT» section. Was blocked until a Kundenstamm exists; module-contact (the contact master every business module shares, contact.md) exists now — the `ref:` source for it is not designed yet.
- From control system (owner note 2026-07-18): a later mechanism guarantees any `EmailMessage::from()` is domain-conform (SPF/DKIM/DMARC) — until then From stays the `config/client/mail.inc.php` installation identity.

## see also

- [`access-log.md`](access-log.md) — the two alarm mails `accessAlarm` and `errorAlarm`, and `AfterResponse`, which sends them after the answer
- [`forms.md`](forms.md) — the public-form standard: a project declares fields + template, the framework owns validation, the submit cascade and the call into `sendForm()` (see «developer setup» step B)
- [`security.md`](security.md) — `FormGuard` (public-form abuse protection: time-trap, rate limit) + the CSRF contract (`#[Csrf]` / `X-CSRF-Token`) every mail-sending form endpoint needs (see «developer setup» step C)
- [`backend.md`](backend.md) — `EmailSettingsController` (Service → E-Mail): the backend editor for the per-form to/cc/subject/routes override + active toggle («developer setup» step E)
- [`cache.md`](cache.md) — disabling the page cache for a form controller (CSRF token + per-user state must not be shared — «developer setup» step C)
- [`documents.md`](documents.md) — `DocumentService::send()` is the first consumer; the DMS façade owns the mailable-document policy
- [`debtor.md`](debtor.md) — the first sender of document mails: the booking print's result list «Alle per E-Mail senden …» resolves the kinds `invoice` / `credit-note` through `documentMail()`
- [`backend.md`](backend.md) — the sender identities are edited in the user mask (System › Benutzer, «Absender für E-Mails»); stored on `BackendUser`
- [`mailing.md`](mailing.md) — the mail outbox (module-mailing): mails in numbers are queued and sent by the `mail-outbox` job in batches through `Mailer` (sender from `config/client/mail.inc.php`); a template is rendered at queue time through `EmailService::renderBody()` (public since 2026-10-22, the same rendering as `send()` without sending)
- [`newsletter.md`](newsletter.md) — step 4 of the mail plan (module-newsletter): the shared `Placeholders`, the mail redirect stamp, `List-Unsubscribe`, the remote content-image exception and the logo slot in the layout `emails/newsletter`
- [`contact.md`](contact.md) — the recipient of business documents (owner 2026-10-22): offer, order confirmation, delivery note and invoice go to the e-mail of the BILLING address stored on the order / invoice (`AddressSnapshot::getEmail()` — `bill_email`, `addr_email`; step 1 built, the sending is step 3); the newsletter to the contact's «Newsletter» address (type `newsletter`), else the main address
- [`../03-development/dokumentenverwaltung-bauplan.md`](../03-development/dokumentenverwaltung-bauplan.md) — OPEN-5 (own SMTP build) + the Phase-6 plan
