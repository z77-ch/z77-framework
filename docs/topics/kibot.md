# kibot

2026-12-12

## entry

1. `packages/kernel/core/src/Kibot/KibotEndpoint.php` — the z77 side, shared by both bots: reads `config/client/kibot.inc.php`, resolves paths against the project root, runs Guard → Bot → SSE frames
2. `packages/kibot/src/Bot.php` — the framework-free core: routing round (tool `lies_themen`), sources within the budget, streamed answer round
3. `packages/module-backend/src/Ui/Assistant/BackendAssistant.php` — the backend KI-Assistent (ADR-055): config from the shared file, help index, on/off

## file map

SOURCE=/packages/kibot/README.md
SOURCE=/packages/kibot/composer.json
SOURCE=/packages/kibot/autoload.php
SOURCE=/packages/kibot/src/Bot.php
SOURCE=/packages/kibot/src/Config.php
SOURCE=/packages/kibot/src/Guard.php
SOURCE=/packages/kibot/src/SessionStore.php
SOURCE=/packages/kibot/src/Topics.php
SOURCE=/packages/kibot/src/AnthropicClient.php
SOURCE=/packages/kibot/src/KeyStore.php
SOURCE=/packages/kibot/src/Log.php
SOURCE=/packages/kibot/public/bot.php
SOURCE=/packages/kibot/res/assets/js/bot.js
SOURCE=/packages/kibot/res/assets/css/bot.css
SOURCE=/packages/kibot/kibot.config.example.php
SOURCE=/packages/kibot/topics.example.json
SOURCE=/packages/module-frontend/src/Ui/Controllers/Main/KibotController.php
SOURCE=/packages/kernel/core/src/Kibot/KibotEndpoint.php
SOURCE=/packages/kernel/core/src/Kibot/KibotSession.php
SOURCE=/packages/kernel/core/src/Kibot/HelpKnowledge.php
SOURCE=/packages/kernel/core/src/Services/HelpService.php
SOURCE=/packages/kernel/core/src/Services/HelpAddition.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/helpAddition.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/HelpController.php
SOURCE=/packages/module-backend/res/view/templates/System/HelpController/edit.tpl.php
SOURCE=/packages/kernel/core/src/Libraries/FileFinder.php
SOURCE=/packages/kernel/composer.json
SOURCE=/packages/module-frontend/composer.json
SOURCE=/packages/module-backend/src/Ui/Assistant/BackendAssistant.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/AssistantController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/BackendAbstractController.php
SOURCE=/packages/module-backend/src/App/Config/backendConfig.inc.php
SOURCE=/packages/module-backend/bin/assistant-index.php
SOURCE=/packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/shell/topbar.tpl.php
SOURCE=/packages/module-backend/res/scss/components/_assistant-host.scss
SOURCE=/packages/kernel/shared/res/view/templates/partials/helpTrigger.tpl.php
SOURCE=/packages/kernel/shared/res/assets/js/core.js
SOURCE=/packages/kernel/core/src/Services/AccessGuard.php
SOURCE=/packages/kernel/core/src/Http/Security/CsrfService.php
SOURCE=/docs/02-decisions/adr-055-ki-assistent-instead-of-help-button.md
SOURCE=/tests/kibot.php
SOURCE=/tests/kibot-adapter.php
SOURCE=/tests/kibot-assistant.php
RUNTIME=/skeleton/config/client/kibot.inc.php
RUNTIME=/skeleton/shared/kibot/topics.json
RUNTIME=/skeleton/data/kibot/help/topics.json
RUNTIME=/skeleton/data/help

## mental model

`z77/kibot` is a standalone package (namespace `Z77\KiBot`, PHP 8.2, curl + json, no z77 import) that answers questions from a topic set: a cheap routing model picks 1–3 topics from `topics.json`, the server reads their files within a character budget, and the answer model streams the reply. The z77 adapter lives in the kernel (`Z77\Core\Kibot`): `KibotEndpoint` runs exactly the sequence of the standalone `public/bot.php` on z77's request, session and CSRF token, and two bots use it — the website widget (module-frontend `KibotController`, hand-maintained sources) and the backend KI-Assistent (module-backend `AssistantController`, sources generated from the help templates, ADR-055). The package's `res/assets/` (widget JS + CSS) is published by the installer like any framework package's.

- **Opt-in twice.** module-frontend only *suggests* `z77/kibot`; without the package, or without `config/client/kibot.inc.php`, both routes answer 404 (`KibotEndpoint::fromConfig()` returns null).
- **Routes:** `GET /frontend/main/kibot/config` → widget texts, CTAs, max length + CSRF token (JSON); `POST /frontend/main/kibot/ask` → `{messages, token, website}` → SSE (`data: {"text"}` … `data: {"error"}` … `data: [DONE]`). Both `#[Fetch]`: a navigation is a 404, so no page cache stores a token.
- **One token.** The config action hands out `CsrfService::getToken()`. `bot.js` sends it as `X-CSRF-Token` (AccessGuard's global fetch-POST check) and in the body; `KibotSession` maps Guard's `kibotCsrfToken` read onto the same z77 token. Guard then adds honeypot, session + IP rate limits, length caps and a daily cap per audience — the website bot `limits.globalMaxPerDay` plus at most `limits.publicMaxConcurrent` questions at once, the backend assistant (`Guard::AUDIENCE_ASSISTANT`, passed by `BackendAssistant`) its own `limits.assistantMaxPerDay`.
- **Config = one file** `config/client/kibot.inc.php` (machine/installation-owned, ADR-036; shared in the release layout). It returns KiBot's `Config` overrides unchanged — same shape as `packages/kibot/kibot.config.example.php`. Only deviations; lists (CTAs, prompt rules) replace as a whole.
- **Paths** resolve against `ABS_BASE_PATH`: `paths.sourceRoot` default `shared/kibot`, `paths.topicsFile` default `<sourceRoot>/topics.json`, `paths.logDir` default `logs/kibot`, rate files in `<logDir>/rate`. `paths.keyFile` has **no default** — outside `public/` and outside the repo (e.g. `HOSTING_ROOT/.z77/<project>/keys/anthropic.key`); missing → the `noApiKey` text as SSE error plus a line in `kibot-api-error.log`.
- **Streaming and Rule 3:** no response helper streams, so `askAction()` calls `KibotEndpoint::stream()` (drops the output buffers, sets the SSE headers, writes the frames while it runs) and returns `$this->void()`.
- **Context topic:** the optional body field `context` (a topic id, from the opener's `data-kibot-context`) goes to `Bot::ask()` as `$contextTopic`; the routing prompt asks the model to read it plus at most `maxTopics − 1` more (`prompt.contextTopic`). An unknown id is ignored.
- Session keys used: `kibotRateLimit`, `kibotTopics` (website: topics of the last answer), `kibotBackendTopics` (assistant); the CSRF token is z77's `csrf.token`.

```php
// config/client/kibot.inc.php — never the key itself, only its path
return [
    'paths'  => ['keyFile' => '/home/<hosting>/.z77/<project>/keys/anthropic.key'],
    'widget' => ['botName' => 'Muster-Assistent', 'welcomeMsg' => 'Grüezi, wie kann ich helfen?'],
    'prompt' => ['intro' => 'Du bist der Assistent der Website der Muster GmbH.'],
    'contactCtas' => [['label' => 'Kontakt', 'url' => '/kontakt']],
];
```

```html
<link rel="stylesheet" href="/assets/kibot/css/bot.css">
<script src="/assets/kibot/js/bot.js" data-config="/frontend/main/kibot/config" data-endpoint="/frontend/main/kibot/ask" defer></script>
```

## enable in a project

1. `composer require z77/kibot` (on Packagist since release 2.0.0) — the installer run publishes `res/assets` to `public/assets/kibot/`.
2. Put the key file outside the repo; write `config/client/kibot.inc.php` with at least `paths.keyFile`.
3. Create `shared/kibot/topics.json` and the source files (Markdown, text, HTML); format in the package README.
4. Add the two widget lines to the frontend layout override (`override/…/templates`), never in `vendor/`.

## backend KI-Assistent

ADR-055 (owner 2026-10-25): where the backend showed «Hilfe», it shows «✦ KI-Assistent» — a chat panel answering from ALL help texts, starting with the current screen's.

- **On** when z77/kibot is installed, `config/client/kibot.inc.php` exists and `paths.keyFile` is readable (`BackendAssistant::enabled()`, checked per page load in `BackendAbstractController::html()` → context `kibotAssistant`). Off → the shell renders the classic «Hilfe» trigger. Every logged-in backend user (EDITOR).
- **Config:** the same file; the backend takes only `paths.keyFile|logDir|rateDir`, `api`, `budget`, `limits`, `log` from it — never the website's `widget`, `prompt`, `contactCtas`, `messages`, sources. Its texts and prompt are `BackendAssistant::DEFAULTS` (du, Swiss German, no ß, names screens/fields as in the help, no invented menu paths, no data access); a project deviates under the key `backend`. Sources: `data/kibot/help/` (generated). Log: `kibot-backend-chat_YYYY-MM.jsonl`.
- **Routes:** `GET /backend/system/assistant/config`, `POST /backend/system/assistant/ask` (`{messages, token, website, context}`), both `#[Fetch]`.
- **Knowledge index** (`HelpKnowledge`): every `*.help.tpl.php` over the FileFinder namespaces in lookup order (override wins); id = `HelpService::topicIdFor()`; rendered with an empty context, static HTML (tokenizer) when it needs its context, skipped + logged when it does not parse. `topics.json` carries a `signature` of the template set; `ask` calls `BackendAssistant::refresh()` → `ensureFresh()` rebuilds when a template is newer than the index or the set changed. On demand: `php vendor/z77/module-backend/bin/assistant-index.php [--check]`.
- **UI:** the help trigger partial with `assistant` → `data-kibot-open data-kibot-fallback data-kibot-context(-label)`, still `data-help-open`. The skeleton loads `bot.css` + `bot.js data-mode="panel"` — versioned with `?v=<mtime>` (`BackendAssistant::assetUrl()`, owner 2026-11-15: the files are served with a week's max-age, so a deploy of bot.js otherwise reached the browser only after a hard reload); bot.js takes the opener's click in the capture phase; «Hilfetext anzeigen» closes the panel and re-dispatches the click with the bot bypassed → core.js opens the classic help. core.js builds a window's title-bar button as the opener once `<html data-kibot-ready>` is set. Esc closes. The widget carries `data-z77-stay-live`: core.js's window layer makes the page behind an open window inert but leaves such a node live — the panel answers questions about the open window (owner 2026-11-15: the panel and its «Hilfetext anzeigen» were blocked). Colours: `_assistant-host.scss`.
- **Privacy / cost:** only question, history and help texts are sent; ~2–3 Rp. per question.
- **Two rounds.** Round 1 (routing) sees only the catalog — one line per help: `- <id> | <titel>: <beschreibung>` (`Topics::catalog()`) — and picks up to `budget.maxTopics` (3); round 2 reads those texts within `budget.maxChars` (40'000). A help the catalog line does not sell is never read.
- **Guide helps (base knowledge).** A help attached to no screen — a workflow across screens — lives at `packages/<module>/res/view/templates/Backend/Guide/<name>.help.tpl.php`. It IS indexed: discovery walks every template root of every FileFinder namespace recursively (`HelpKnowledge::discover()`; a namespace root counts when it has `src/`, which every module has); id e.g. `module-debtor-backend-guide-invoice-workflow`; its catalog line ends with `(Bildschirm Backend/Guide/<name>)`. It is never the context topic (no screen carries its id), so only the catalog line brings it in. Verified by `tests/kibot-assistant.php` «guide help (no screen)» (2026-11-14).
- **Additions — «Hilfe ergänzen»** (owner 2026-11-15, ADR-048 + ADR-055 addenda). An admin writes the installation's own text to a help: ✎ left of ⤢ in the help window (core.js, only when the block carries `data-help-edit` — `HelpService::editAt()`, set by `BackendAbstractController::html()` for `HelpController::isEditor()` + `canReach`) opens the window `GET|POST /backend/system/help/edit?topic=<topic id>` (`HelpController`, module role ADMIN, re-checked in the action; the id must be a discovered help template — `HelpKnowledge::templates()`). Stored as plain text `data/help/<topic id>.txt` (`HelpAddition`: slug id, ≤ 20'000 chars, normalized, empty = removed; write-then-rename). Shown below the help as `partials/helpAddition` («Ergänzung», `e()` per paragraph). The save answers `close-window` + `help-addition {topic, title, paragraphs}` — core.js rebuilds the section from the texts (no markup) and swaps it in the page's templates and the open help window, no reload. Knowledge: `BackendAssistant::knowledge()` hands `HelpKnowledge` the store; the topic text ends with «## Ergänzung» + the text, the catalog line gets `Ergänzung: <≤ 200 chars>` before the screen; the signature hashes each addition's content, so a save makes the index stale. Verified by `tests/kibot-assistant.php` «help addition» (2026-11-15). **Runtime state:** `data/help/` comes into being on the server and must be writable by PHP and survive a release — in the release layout it lives under `shared/data` (the whole `data/` is one link, [`release-structure.md`](../01-handbook/release-structure.md)); an installation that links `data/` sub-folders one by one must add `data/help` (found on the z77.ch deploy 2026-11-15). The «Daten» backup carries it with the rest of `data/`.

```php
// config/client/kibot.inc.php — the assistant needs only the key path; texts only when deviating
return [
    'paths'   => ['keyFile' => '/home/<hosting>/.z77/<project>/keys/anthropic.key'],
    'backend' => ['widget' => ['botName' => 'Muster-Assistent']],
];
```

## help authoring for the assistant

What the router sees of a help, built by `HelpKnowledge` (`title()` + `describe()`):

| Part | Source in the template | Limit |
|---|---|---|
| `titel` | `data-help-title="…"` on an `<h1>`–`<h3>` of the general part, else the first non-empty `<h1>`–`<h3>` before the first `<section>`, else from the path (`Invoice – form`) | — |
| intro | the FIRST `<p>` of the rendered HTML (anywhere — also inside a field section) | 240 chars; cut back to the last `. ` / `; ` after char 40, else `…` |
| `Abschnitte:` | every `<h1>`–`<h6>` EXCEPT the one equal to `titel`, de-duplicated | whole line ≤ 600 chars |
| screen | `(Bildschirm <path without .help>)` | reserved first — a long line cuts its description part (`…`), never the screen |

So a help file opens like this:

```php
<h3>Rechnungen</h3>   <!-- 1. one general heading: the title, the screen's name as the user knows it -->
<p>Alle Rechnungen und Gutschriften. Hier stellst du eine Rechnung, stornierst sie, erfasst eine Zahlung
   oder schickst eine Mahnung.</p>   <!-- 2. ≤ 240 chars: what the screen is for + the user's own question words -->
<h4>Rechnung stornieren</h4>        <!-- 3. speaking headings — they are the catalog's «Abschnitte» -->
```

- The heading that is the title is NOT repeated in `Abschnitte`; without a general heading the title comes from the path and every heading, the first field heading too, is listed.
- The first `<p>` must be static text: a `<p>` printed by PHP from controller variables falls back to the static HTML (tokenizer), where it may be empty or cut.
- Headings name tasks or concepts («Zahlungskonditionen», «Rechnung stornieren»), never «Felder» / «Hinweise»; keep them short — they share the 600 chars with the intro.
- A Guide help follows the same opening; its title starts with what it explains («Ablauf: Auftrag → Rechnung → Zahlung»).

## rules

- When adapting the bot for a project → MUST change `config/client/kibot.inc.php` only; MUST NOT edit `packages/kibot/src/Config.php` defaults or copy them into the project file.
- When configuring the key → MUST set `paths.keyFile` to a file outside `public/` and outside the repository; MUST NOT put the key itself into any config, log or the widget config.
- When posting to the ask route from JS → MUST send the token as `X-CSRF-Token` header (AccessGuard checks only the header) and in the body (Guard); MUST NOT issue a second KiBot token in z77 (`KibotSession` throws on a write to `kibotCsrfToken`).
- When adding a route or action for the bot → MUST keep it `#[Fetch]` so a navigation never reaches a cached page with a token.
- When changing what the browser receives → MUST go through `Config::widget()` (texts, CTAs, max length); MUST NOT expose paths, models, limits or prompt.
- When the core needs something from z77 → MUST add it to the adapter in `Z77\Core\Kibot` (shared by both bots); MUST NOT import a `Z77\Core` / `Z77\Shared` class into `packages/kibot/`.
- When adding a bot or changing a bot's ask action → MUST go through `KibotEndpoint` (`stream()` / `ask()`); MUST NOT copy the SSE or Guard sequence into a controller.
- When the backend assistant needs knowledge → MUST come from the help templates and their additions (`data/help/`) via `HelpKnowledge`; MUST NOT hand-edit `data/kibot/help/` (it is regenerated) nor add `docs/` or other data as sources (ADR-055 decisions 1 and 8, addendum 2026-11-15).
- When letting a user extend a help → MUST store plain text through `HelpAddition` keyed by a discovered topic id and print it through `e()`; MUST NOT write or generate a `*.help.tpl.php` (code injection, overwritten by the next deploy) nor accept HTML from the user.
- When writing a help template → MUST name buttons and fields exactly as on screen (the assistant quotes them) and put a general `<h3>` before the first field section (it becomes the topic title).
- When writing a help template → MUST open with that heading and then a static `<p>` of ≤ 240 chars that says what the screen is for in the user's words (the questions it answers); MUST use speaking headings — the router sees nothing else (`## help authoring for the assistant`).
- When knowledge spans several screens → MUST put it in a Guide help `res/view/templates/Backend/Guide/<name>.help.tpl.php` of the module that owns the workflow; MUST NOT attach it to a screen or add a source outside the help templates.
- When sending anything to the assistant from the browser → MUST stay with question, history and the help topic id; MUST NOT add record data or form values.
- When changing or adding a rate limit in `Guard` → MUST count under an exclusive lock and fail CLOSED (`genericError` + `error_log`) when the counter store cannot count; MUST count the daily cap of the audience (`limits.globalMaxPerDay` public, `limits.assistantMaxPerDay` assistant) after every other check so a refused request never uses up the day — the public concurrency slot is taken before the cap and released when the cap refuses; 0 = off is the only way to switch a limit off; the daily caps and a full slot set answer `messages.unavailable`, never another case's key.
- When a caller runs a public question through `Guard` → MUST keep the `Guard` alive until the answer is done (or call `release()`): it holds the concurrency slot (`slot-<n>.lock`, `flock` LOCK_EX|LOCK_NB) until then; MUST NOT count staff questions against the public cap — the backend passes `Guard::AUDIENCE_ASSISTANT` (KIBOT-STAFF-CAP-001, KIBOT-CONCURRENCY-001).
- When changing the widget → MUST keep DOM-only rendering (`createElement` / `textContent`, no `innerHTML`, no inline script) so it runs under a CSP limited to the own origin (Rule 7).

## known issues

- **KIBOT-IP-001** — resolved 2026-12-11 (security verification). Don't assume the address limit in `Guard` (`limits.ipMaxRequests`) held: it counted per FULL IPv6 address (one home /64 = 2^64 counters), had no daily cap, and failed OPEN — no directory, a file that could not be opened → the question went through on the session limit alone (a fresh session per request). Now: IPv6 counts per /64 (`Guard::normalizeIp()`, the same rule as the framework's `FileThrottle::normalizeIp()`, own copy because the package imports nothing from z77); a daily cap `limits.ipMaxPerDay` (default 300 per address and UTC day) beside the window; and a limit that is on but cannot count refuses with `genericError` and an `error_log` line. Both limits set to 0 is the explicit off. The standalone `public/bot.php` still reads `REMOTE_ADDR` itself (no framework there); the z77 adapter passes `Request::getClientIp()`. Verified: `tests/kibot.php` «Guard» (not run).
- **KIBOT-GLOBAL-001** — resolved 2026-12-11 (owner decision, security verification). Don't assume the per-address limits bound the bill: many addresses, each under its own limit, still add up. Now a global daily cap `limits.globalMaxPerDay` (default 2000 questions per UTC day, 0 = off) in `<rateDir>/global.json` (`Guard::GLOBAL_FILE`), counted under a lock AFTER session limit, address limit and message check (a refused request never uses up the day), failing closed like KIBOT-IP-001. Once passed, the bot answers its own text `messages.unavailable` (default the same wording as `noApiKey`, «… zur Zeit nicht verfügbar», backend: plus «Hilfetext anzeigen»; its own key per Rule 2 — `noApiKey` stays for the missing key) until the next UTC day; the first refusal of the day writes one `error_log` line. Applies also without an address. The website bot and the backend assistant share the rate directory; since 2026-12-12 this cap counts the website bot only (KIBOT-STAFF-CAP-001). Verified: `tests/kibot.php` «Guard» KIBOT-GLOBAL-001 checks (not run).
- **KIBOT-STAFF-CAP-001** — resolved 2026-12-12 (owner decision, external review 08, [`findings/08`](../03-development/external-review/findings/08-mail-newsletter-public-forms.md)). Don't assume the global cap only shuts out strangers: the backend assistant counted against the same `global.json`, so a flood on the website bot also silenced the staff's assistant for the rest of the day. Now `Guard` takes an audience (5th constructor argument, default `AUDIENCE_PUBLIC`); `BackendAssistant::fromConfig()` passes `AUDIENCE_ASSISTANT`, which counts `limits.assistantMaxPerDay` (default 500 per UTC day, 0 = off) in `<rateDir>/assistant.json` (`Guard::ASSISTANT_FILE`) instead of the public cap — same lock, same fail-closed, same `messages.unavailable`, one `error_log` line on the first refusal. Session and address limits stay for both. Verified: `tests/kibot.php` «Guard» KIBOT-STAFF-CAP-001 checks (not run).
- **KIBOT-CONCURRENCY-001** — resolved 2026-12-12 (owner decision, external review 08). Don't assume the daily cap bounds the load: every question holds a PHP worker for the length of the AI call, and many addresses at once could block the whole site before the cap counted much. Now the website bot answers at most `limits.publicMaxConcurrent` questions at once (default 5, 0 = off): `Guard::check()` takes one of the slot files `<rateDir>/slot-1.lock` … `slot-<n>.lock` with `flock(LOCK_EX|LOCK_NB)` and holds it until `release()` / the destructor / the end of the process (`KibotEndpoint::ask()` keeps its `Guard` for the whole call); with all slots taken the question gets `messages.unavailable` and counts nothing. A slot file that cannot be opened fails closed (`genericError`). The assistant takes no slot. Verified: `tests/kibot.php` «Guard» KIBOT-CONCURRENCY-001 checks (not run).
- KIBOT-SESSION-LOCK: don't assume a second request of the same visitor runs while an answer streams — the z77 file session stays locked until the ask action ends (same in the standalone endpoint).
- KIBOT-BODY-CAP: don't assume `limits.maxBodyBytes` caps the raw upload — `Request::getJsonBody()` reads the body unbounded; the adapter checks the re-encoded size, Guard caps count and length per message.
- KIBOT-CSRF-ENVELOPE: don't expect an SSE error when the `X-CSRF-Token` header is missing — AccessGuard answers with a FetchResponse envelope before the action runs; the widget then ends with an empty answer.
- KIBOT-STANDALONE-ASSETS: don't look for `bot.js` / `bot.css` in `packages/kibot/public/` — they live in `res/assets/` (installer convention); the standalone demo needs a copy into `public/` (gitignored).
- KIBOT-ASSIST-LABEL: don't assume «KI-Assistent» on the trigger means the panel opens — the label is decided server-side (configured + key); if bot.js fails to load or its config fetch fails, the click opens the classic help.
- KIBOT-ASSIST-TITLE: don't expect a human title for a help topic without a static heading before its first field section — the index then names it from the path (`Invoice – form`). A heading whose text depends on controller variables carries `data-help-title="…"` for the index (resolved 2026-10-25 for the invoice form «Rechnung und Gutschrift» and the Faktura-Journal list).
- KIBOT-ASSIST-ASSETS: don't expect cache busting on `/assets/kibot/js/bot.js` — it is loaded directly by the skeleton (not through JavascriptManager), no version query, no `.min.js`.
- KIBOT-HARNESS-STATELESS: resolved 2026-12-08. `tests/kibot-assistant.php` fataled in «help addition» (exit 255 after 126 checks) since 5832a599 (2026-11-29, STATELESS-GET-001): `fetchError()` asks `Request::isStateless()`, the harness's fake request lacked it. The fake now answers `false`; 143/0.
- KIBOT-HARNESS-T: don't render `partials/helpTrigger` in a harness without a Translator — its classic label is `t('common.help')` (ADR-056); `tests/kibot-assistant.php` fataled from ab231b9 (2026-11-07) until it installed `tests/support/TestTranslator.php` over kernel/shared (fixed 2026-11-12, 75/0).
- KIBOT-ADDITION-ORPHAN: don't assume a help addition follows its template — it is keyed by the topic id (namespace + template path); renaming or moving a `*.help.tpl.php` leaves `data/help/<old id>.txt` behind, shown nowhere and not indexed (move the file by hand). An id longer than 64 chars carries a hash, so the same applies to any change of it.
- KIBOT-CATALOG-LINE: resolved 2026-11-15 (reported 2026-11-14). `HelpKnowledge::describe()` dropped the first heading of the file blindly — without a general heading that was the first FIELD heading — and appended the screen tag before the 600-char cut, so a help with many headings lost `(Bildschirm …)`. Now only the heading equal to `titel` is left out, and the screen tag is reserved before the cut. Test: `tests/kibot-assistant.php` «catalog line».
- KIBOT-ADDITION-CONFLICT: don't assume two admins editing one addition at once are warned — the last save wins (no version check; the file write itself is atomic).

## pending

- Live test with a real key (bin/ask.php, standalone widget, z77 project) — and of the backend assistant (panel, context, «Hilfetext anzeigen», window button).
- Live test of «Hilfe ergänzen» (2026-11-15, built without a browser): ✎ only for an admin, the edit window above the docked / full-screen help, the swap after «Speichern» (open help and a reopened one), an addition in a window's help, the assistant answering from an addition.
- Board for the assistant panel on the developer canvas (backend-screen recipe) — built without one by the owner's direct order.
- Decide whether the assistant also stands on screens WITHOUT attached help (today: only where «Hilfe» stood).
- The assistant's panel above a modal dialog — not checked, not built (ui-patterns D3, 2026-12-07): the dialog's «?» (`[data-popup-help]`) always opens the CLASSIC help, which stands above the dialog since U2; whether the panel (`data-z77-stay-live`, in `<body>`) is usable while the shared popup is open is unknown.
- KIBOT-SOURCE-ROOT: decide the source root for the release layout — `shared/kibot` relative to the release means a `target.shared` entry `shared/kibot` (→ `<root>/shared/shared/kibot`); `data/kibot` would ride on the already shared `data/`.
- KIBOT-STREAM-RESPONSE: consider a typed `StreamResponse` + `$this->stream()` helper (ADR-003 addendum) instead of streaming inside the action before `void()`.

## see also

- [`security.md`](security.md) — CSRF contract: AccessGuard checks every fetch POST via `X-CSRF-Token`
- [`fetch.md`](fetch.md) — `#[Fetch]` routes, FetchResponse envelope on a CSRF failure
- [`installer.md`](installer.md) — `res/assets` publication to `public/assets/{name}`
- [`packaging.md`](packaging.md) — path repositories, split targets, Packagist
