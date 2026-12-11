# Review pack 08 — Mail, newsletter and public endpoints

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `PUBLIC`

The remaining endpoints an anonymous visitor reaches, and the mail the installation sends:
public forms (contact-form class), the mail stack and the outbox, the newsletter's unsubscribe
links, the statistics beacon and the public chatbot. Member and backend sign-in mails, magic
links and password reset are pack 01 (reference only); the kernel guards behind `#[Stateless]`,
`#[CapabilityPost]` and the cross-origin POST door are pack 03; the public DMS partition that
serves newsletter images is pack 04; template escaping in general is pack 05.

---

## 1. Scope

All paths are repo-relative. Read these; follow calls out of them only as far as the question needs.

**(a) Public forms**
- `packages/kernel/shared/src/Forms/PublicFormHandler.php` — the submit cascade (CSRF → honeypot/time-trap → geo gate → validation → rate limit → send → PRG), geo gate and form log.
- `packages/kernel/shared/src/Forms/FormGuard.php` — session time-trap and the per-session hourly send limit.
- `packages/kernel/shared/src/Forms/PublicForm.php` — DTO built from the POST (declared fields + honeypots only, normalisation).
- `packages/kernel/shared/src/Forms/PublicFormValidator.php` — the declared rules (`required`, `min`, `max`, `email`, `accepted`, `options` whitelist).
- `packages/kernel/shared/src/Forms/FormDefinition.php` — what a project declares (fields, honeypots, `replyToField()`, `routeField()`, `identityField()`).
- `packages/kernel/shared/src/Controller/PublicFormCheckTrait.php` — the per-field blur-check endpoint.
- `packages/kernel/shared/src/Forms/FormLog.php`, `packages/kernel/shared/src/Forms/CountryBlocklist.php` — the geo guard's evidence log (`logs/form-*.jsonl`) and the blocklist read.
- `packages/kernel/shared/src/GeoIp/CountryLookup.php`, `packages/kernel/shared/src/GeoIp/MmdbReader.php` — IP → country from the installation's MMDB file.
- `packages/module-frontend/src/Ui/Controllers/Main/IndexController.php` (`contactAction`, `thanksAction`, `checkAction`), `packages/module-frontend/src/Ui/Form/ContactFormDefinition.php` — the reference form projects copy.
- `packages/module-frontend/res/view/templates/partials/publicForm.tpl.php`, `packages/kernel/shared/res/view/templates/emails/publicForm.tpl.php` — form markup and the notification-mail body.
- `packages/module-backend/src/Ui/Controllers/Service/FormLogController.php` — the backend view of the form log (where visitor data is shown to an admin).

**(b) Mail sending and outbox**
- `packages/kernel/shared/src/Mail/EmailService.php` — `sendForm()` (recipients/subject from config or backend override, Reply-To from the form) and `send()`.
- `packages/kernel/shared/src/Mail/Message.php`, `packages/kernel/shared/src/Mail/MimeMessage.php`, `packages/kernel/shared/src/Mail/Attachment.php` — header-safety at the value-object boundary, MIME build.
- `packages/kernel/shared/src/Mail/Mailer.php`, `packages/kernel/shared/src/Mail/SmtpTransport.php`, `packages/kernel/shared/src/Mail/PhpMailTransport.php` — From fill-in, SMTP dialogue, `mail()` argument split.
- `packages/kernel/shared/src/Mail/MailDoor.php` — production vs. non-production door (request Host vs. `CANONICAL_BASE_URL`), mail redirect.
- `packages/kernel/shared/src/Mail/Placeholders.php` — `{name}` replacement (plain / HTML-escaped / one-line).
- `packages/kernel/core/src/Http/Request.php` — `getBaseUrl()` (:570), `getJsonBody()` (:716), `getClientIp()` (:875), `getHost()` (:906).
- `packages/kernel/core/src/Config/mail.default.inc.php`, `packages/kernel/shared/src/Config/emailConfig.inc.php` — mail and form-mail defaults.
- `packages/module-mailing/src/Outbox/OutboxService.php`, `OutboxDraft.php`, `OutboxSender.php`, `packages/module-mailing/src/Jobs/MailOutboxJob.php` — queueing, validation, send-time assembly.
- `packages/module-mailing/src/Attachments/AttachmentProviders.php`, `AttachmentReference.php`, `AttachmentProvider.php` — `type:id` references resolved at send time.
- `packages/module-debtor/src/Mail/InvoicePdfAttachment.php`, `packages/module-debtor/src/Mail/DunningPdfAttachment.php`, `packages/module-order/src/Mail/OrderPdfAttachment.php` — the registered providers.

**(c) Newsletter public surface**
- `packages/module-newsletter/src/Ui/Controllers/Main/UnsubscribeController.php` — `GET /abmelden/<token>` and `POST /abmelden/bestaetigen/<token>` (also the RFC 8058 one-click target).
- `packages/module-newsletter/res/view/templates/Main/UnsubscribeController/_page.tpl.php` — the public page.
- `packages/module-newsletter/src/Tokens/RecipientTokens.php`, `packages/module-newsletter/src/Tokens/RecipientResolver.php` — derived HMAC tokens and their resolution.
- `packages/module-newsletter/src/Unsubscribe/Unsubscriptions.php` — the write (suppression row + subscriber state).
- `packages/module-newsletter/src/Repositories/NewsletterSuppressionRepository.php`, `NewsletterRecipientRepository.php` (`tokenRow()`) — suppression lookup, token row.
- `packages/module-newsletter/src/Block/MailRenderContext.php`, `packages/module-newsletter/src/Mail/NewsletterRenderer.php`, `packages/module-newsletter/src/NewsletterLinks.php`, `packages/module-newsletter/src/RecipientAccess.php` — absolute links, unsubscribe URL, project recipient links.
- `packages/module-newsletter/src/App/Config/newsletterConfig.inc.php` — reserved routes.

**(d) Web statistics**
- `packages/module-frontend/src/Ui/Controllers/Main/StatsController.php` — the beacon `GET /frontend/main/stats/event`.
- `packages/kernel/shared/src/Stats/StatsRecorder.php`, `StatsClassifier.php`, `StatsSalt.php`, `StatsEvents.php`, `StatsRollup.php` — recording, visitor key, daily salt, declared events, aggregation caps.
- `packages/kernel/shared/src/Stats/ReportToken.php`, `StatsReport.php`, `packages/module-backend/src/Ui/Controllers/Service/StatsController.php` (`reportAction`), `packages/module-backend/res/view/templates/Service/StatsController/_report.tpl.php` — the guest report link `/stats/report/{token}` and what the admin sees.

**(e) Public chatbot**
- `packages/module-frontend/src/Ui/Controllers/Main/KibotController.php` — `GET …/kibot/config`, `POST …/kibot/ask` (SSE).
- `packages/kernel/core/src/Kibot/KibotEndpoint.php`, `packages/kernel/core/src/Kibot/KibotSession.php` — the z77 adapter (body cap, Guard, stream).
- `packages/kibot/src/Guard.php`, `Config.php`, `KeyStore.php`, `Bot.php`, `AnthropicClient.php`, `Log.php` — limits, defaults, key file, API calls, conversation log.
- `packages/kibot/res/assets/js/bot.js` — the widget (how answer text reaches the DOM).
- `packages/kibot/public/bot.php` — the standalone endpoint of the package (not used by z77; check it is not reachable in an installation).

## 2. Context to read first

> A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

Topic docs (`docs/topics/`):
- `forms.md` — `## mental model` (session rate limit, silent vs. visible, geo guard fails open, data-minimal log), `## flow`, `## rules`.
- `mail.md` — `## mental model` (Reply-To is the only user-controlled header; injection closed at the VO boundary), «sender identities», «mail redirect», `## rules` (links from `getBaseUrl()`, never the Host header).
- `mailing.md` — `## mental model`, «attachment-provider contract», `## rules`.
- `newsletter.md` — `## mental model` (tokens, suppression), `## screens` › «Public pages», `## rules`.
- `stats.md` — «the line», «events», the brake, «report», `## rules`.
- `kibot.md` — `## mental model`, `## rules`.
- `geoip.md` — `## mental model`, `## rules`. `security.md` — «capability POST», «stateless reads», SEC-005 / SEC-006. `bootstrap.md` — canonical base URL.

ADRs (`docs/02-decisions/`):
- ADR-062 — newsletter: decision 10 (capability links, derived tokens, no session CSRF, no per-IP throttle, forwarding a mail forwards the capability), 12 (`List-Unsubscribe` https only, mail redirect), 13 (suppression), addendum 2026-12-05 (2) (unsubscribe POST without session, RFC 8058 body required, `Referrer-Policy`).
- ADR-053 — outbox: decisions 3 (sender = installation account), 7 (attachments by reference, resolved at send time), 9 (mail HTML only in a sandboxed iframe); addendum 2026-10-23 (the person signs via display name + Reply-To).
- ADR-055 — backend KI-Assistent (decisions 3, 8, 10): shares the kibot adapter; the backend route itself is for signed-in users.
- ADR-030 — `canonicalBaseUrl` in `systemConfig`; `Request::getBaseUrl()` throws when empty. ADR-036 — `config/client/` (mail, kibot, stats key) is installation-owned. ADR-035 — `var/lib` for the salt and throttle files.

Non-negotiables from `CLAUDE.md` that apply here:
- Rule 2 — every setting at one place (mail account in `config/client/mail.inc.php`, throttle in module config `outbox`).
- Rule 3 — typed responses via helpers (the chatbot's SSE stream before `void()` is a known exception, KIBOT-STREAM-RESPONSE).
- Rule 4 — HTTP input only through `Request`, never `$_SERVER` / `$_POST` / `$_GET` in a controller.
- Rule 7 — JavaScript is never an attack surface: no data as HTML, no secrets in script-readable storage; the server re-checks everything.

## 3. Threat model

- **Anonymous visitor / bot** uses a public form to flood the operator's inbox or to relay its text (Reply-To, body) through the installation's authenticated mail account, or tries to inject headers or recipients.
- **Someone holding or guessing a token** unsubscribes other people, enumerates subscribers or learns addresses; a mail scanner following links must change nothing.
- **A visitor poisons the statistics** (beacon events, paths, referrers, campaigns) that an admin reads, or de-anonymises the visitor key.
- **A bot burns the chatbot's Anthropic budget** or exfiltrates the API key; a forged `Host` header must never end up in a mailed link.
- Must hold: the recipient set of every mail is server-defined; every link in a mail uses the canonical base URL; tokens are unguessable, purpose-bound and checked in constant time; per-address and per-installation cost is bounded.

## 4. Questions

1. **Form mail volume.** `FormGuard` keeps the time-trap and the send counter in the session (`FormGuard.php:52-80`; checked in `PublicFormHandler::process()` at :340 and :371). Can a client that discards its cookie and repeats «GET form → wait 3 s → POST» send an unbounded number of form mails? Is there any per-address or installation-wide cap on `sendForm()` (compare `Throttle/FileThrottle.php`, which the beacon and the member flows use)? With body and Reply-To attacker-chosen, how useful is that as a relay towards the configured recipient — and does any shipped path mail the visitor's own address?
2. **Header and envelope injection.** Trace each form value into the wire format: `PublicFormHandler::dispatch()` (:407-422) → `EmailService::sendForm()` (:68-105) / `send()` (Reply-To `filter_var` at :131-135) → `Message::replyTo()` / `assertEmail()` / `assertHeaderSafe()` (:58-63, :180-195) → `MimeMessage::formatAddress()` → `PhpMailTransport::buildMailArgs()` (:49-96, header split by line prefix, Bcc from the envelope diff). Can an address that `FILTER_VALIDATE_EMAIL` accepts (quoted local part, comma, angle brackets) change the header block, the `To:` / `Subject:` parsing in `buildMailArgs()`, or the envelope? Can `routeKey` (:73-83) or the subject be steered by input? What does `PublicForm::normalize()` (:66-73) produce for an array value (`name[]=x`)?
3. **Links in mails.** Confirm every link in a mail goes through `Request::getBaseUrl()` / `CANONICAL_BASE_URL`: `MailRenderContext::linkUrl()` / `unsubscribeUrl()` / `baseUrl()` (:58-76, :136-144), `NewsletterLinks::url()` (:84-87), the stats report mail (`ReportToken`, `StatsReportMailer`). Is there any helper (`localizedUrl()`, a template) or `Request::getHost()` consumer (`MailDoor.php:51`, `StatsRecorder.php:180`) whose output reaches a mail body or header? Is `MailDoor::current()` (:45-55) deciding from the request Host safe on the production door?
4. **Unsubscribe tokens.** `RecipientTokens` (HMAC-SHA256 over `purpose|recipientId`, per-newsletter secret, `hash_equals` at :81, pattern :47), `RecipientResolver::resolve()` (:43-78), `UnsubscribeController` (:57-89), `Unsubscriptions::unsubscribe()` (:74-99). Check forgery, cross-purpose use (`link` / `unsubscribe` / `test`), replay and idempotency, rows that were never mailed (`tokenRow()` selects any state, `NewsletterRecipientRepository.php:125-133`), and whether any answer (status, body, timing) differs between «no such row» and «row exists, wrong MAC» in a way that matters. Is `newsletter.secret` ever rendered, exported or logged? The page prints the full address (`_page.tpl.php:21, 23, 34`) — acceptable under decision 10, or a privacy finding?
5. **Subscriber enumeration and suppression.** Is there any public route that answers differently for a known vs. unknown address (no public sign-up is built — confirm no route reads `newsletter_subscriber` for a guest)? Is the address normalised the same way everywhere a suppression is written and checked (`mb_strtolower(trim())` in `NewsletterSuppressionRepository.php:100-132`, the subscriber repository, the recipient row), so a case or whitespace variant of a suppressed address cannot receive a `marketing` mail?
6. **Outbox attachments.** Is an attachment reference `type:id` ever built from request input (callers: `module-debtor/src/Mail/DocumentMailer.php:148`, `InvoiceMails.php:227`, `DunningMails.php:64`, `module-order/src/Mail/OrderMails.php:128`)? Do the providers (`InvoicePdfAttachment::accepts()/resolve()` :39-52, `DunningPdfAttachment` :29-48, `OrderPdfAttachment` :41-51) check anything beyond existence — the mandator/tenant, the `@revision`, the recipient? Can a queued row end up attaching a different customer's document after a renumbering, a deletion or a replacement before the job sends it?
7. **Statistics beacon and report.** `StatsController::eventAction()` (:47-71) → `StatsRecorder::event()` (:158-185), brake `beaconAllowed()` (:196-210), `cleanPath()` (:305-315, any UTF-8 path up to 200 characters, not checked against a real route), `canonicalPath()` (:326). What can a visitor plant in the admin's report (`_report.tpl.php`: event pages «meist auf», referrers, campaigns) and the guest link page — escaped, linked, exported? Does a beacon GET without a cookie create a session each time (no `#[Stateless]`; `getCurrentUser()` at :66)? Is the visitor key `StatsClassifier::visitor()` (:246-253, 64-bit prefix of `sha256(ip|ua|salt)`) safe — can the salt (`var/lib/stats/salt`, `StatsSalt`) be read over HTTP or predicted? Is `ReportToken::verify()` (:118-136) sound (signature before expiry, constant time)?
8. **Chatbot cost and key.** Defaults `Config.php:81-89` (30 per session/hour, 60 per IP/hour, 20 messages × 2000 characters, 200 000 bytes body) and `api` (:59-72). `Guard::rateLimitIp()` keys the counter on the full address (`sha256($ip)`, :119) — an IPv6 client rotates within its /64 (`FileThrottle::normalizeIp()` groups by /64). Is there any installation-wide or daily cap on API calls? `KibotEndpoint::stream()` sets `ignore_user_abort(true)` / `set_time_limit(0)` (:124-125) — what does an aborted request still cost? What is the worst-case token input per request (client-supplied `assistant` turns are accepted, `Guard::messages()` :64-88; up to `budget.maxChars` source text)? Is the key file (`KeyStore::get()`) guaranteed outside `public/` or only by convention, and can `packages/kibot/public/bot.php` be reached in an installation?
9. **Chatbot output.** Answer text travels as JSON in SSE frames (`KibotEndpoint::ask()` event closure) and is rendered by `bot.js` (`renderInto()` / `appendLinkified()` around :443-490, CTA filter at :483-485). Can model output (steered by the visitor's own prompt or by a source file) reach the DOM as markup, open a `javascript:` / `data:` link, or break out of an SSE frame (`data:` line with a newline)?
10. **Geo guard and form log.** The gate fails open by design. Check that `CountryLookup::of()` / `MmdbReader` stay bounded on a corrupt or hostile `.mmdb` (loops, seeks), that `FormLog` (user agent read at :189-194, `identityField()` value) stores nothing beyond the documented fields, and that `FormLogController` escapes every logged value an anonymous visitor controls.

## 5. Known open issues — skip these

- **forms.md pending** — `PublicFormHandler::origin()` reads `REMOTE_ADDR` itself; reverse-proxy / trusted-header handling is an open kernel decision.
- **FORM-LOG-001** — submitted enquiries live in `logs/` (a log directory) instead of `data/`.
- **MAIL-LINK-ABS-001** — a relative link in a Beleg-Mail / form text is not made absolute.
- **MAIL-NAME-001** — `"` and `\` are stripped from an ASCII display name.
- **MAIL-FORM-RECIPIENTS-001** — `formRecipients()` throws for an unknown form key.
- **mail.md known issues** — no byte cap on attachments; `STARTTLS` with default peer verification and no pooling; long non-ASCII subjects not folded; form mails are not redirected on a non-production door (convention only); «From control system» pending.
- **MAILING-RETENTION-001** — `mail_outbox` keeps every mail (recipient, body) forever.
- **MAILING-PREVIEW-001** — the sandboxed preview still loads remote images.
- **MAILING-NAME-001** — the recipient name does not reach `To:`.
- **mailing.md pending** — empty `fromAddress` burns retries; `deliveriesOf()` reports the test inbox for a redirected row.
- **NEWSLETTER-ONECLICK-001** — RFC 8058 one-click not yet seen with a real mail client.
- **NEWSLETTER-ORIGIN-001** — the Sperrliste cannot tell page from one-click.
- **NEWSLETTER-RETENTION-001** — the anonymising job ships without a schedule.
- **newsletter.md pending** — no public sign-up / double opt-in yet (`/anmelden/<token>` designed, not built); DKIM coverage of the list headers is a deploy check.
- **STATS-001** — a 304 ignores `data-stats="off"`.
- **STATS-006** — headless bots with a browser agent are counted.
- **STATS-009** — a recipient id in `utm_*` is stored for 24 months.
- **STATS-011** — `MAX_KEYS_PER_DAY` undercounts large days.
- **STATS-012** — the beacon brake is per address and fails open.
- **STATS-014 / GEOIP-004** — the report shows countries without the GeoLite attribution.
- **stats.md pending** — hits on a test door are counted (no canonical-host filter).
- **KIBOT-SESSION-LOCK** — the session stays locked while an answer streams.
- **KIBOT-BODY-CAP** — `getJsonBody()` reads the raw body unbounded; only the re-encoded size is checked.
- **KIBOT-CSRF-ENVELOPE** — a missing `X-CSRF-Token` gives a JSON envelope, not an SSE error.
- **KIBOT-SOURCE-ROOT**, **KIBOT-STREAM-RESPONSE** — source root in the release layout; no typed stream response.
- **GEOIP-003** — a leftover `blockedCountries` config key is silently dead.
- **security.md pending** — no rejection of a mismatching `Host` (optional hardening); capability POST errors answer JSON, not an HTML page.

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | Public forms are limited per client address and form (hourly plus daily cap, IPv6 per /64, fail closed); the address comes from `Request::getClientIp()` (question 1) — FORM-IP-001, [`forms.md`](../../topics/forms.md). |
| 2 | The KI-Bot address limit counts IPv6 per /64, has a daily cap `limits.ipMaxPerDay` and fails closed (question 8) — KIBOT-IP-001, [`kibot.md`](../../topics/kibot.md). |
| 3 | A global daily cap `limits.globalMaxPerDay` (default 2000 per UTC day, shared by website bot and backend assistant) bounds the AI bill (question 8) — KIBOT-GLOBAL-001, [`kibot.md`](../../topics/kibot.md). |
| 4 | The mail account config is read through `MailConfig::load()` and never persisted to APCu — MAIL-CONFIG-001, [`mail.md`](../../topics/mail.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/08-mail-newsletter-public-forms.md`. Change no
code, tests or docs. Use the area code `PUBLIC`:

```markdown
# Findings — 08 mail-newsletter-public-forms

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-PUBLIC-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-PUBLIC-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide:

| Severity | Meaning |
|---|---|
| critical | Anonymous attacker gets code execution, another account, all data, or can forge bookkeeping |
| high | A signed-in user exceeds their role; secret or personal data leaks; a ledger rule can be broken |
| medium | Needs an unusual precondition or a second weakness; denial of service with modest effort |
| low | Defence in depth missing; hard to exploit |
| info | Observation, no direct risk |
