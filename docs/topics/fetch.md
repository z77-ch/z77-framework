# fetch

2026-12-30

## entry

1. `packages/kernel/core/src/Http/Response/FetchResponse.php` — standardized JSON envelope (status, flashes, messages, fields, redirect, data, commands)
2. `packages/kernel/core/src/Http/Response/EnvelopeFields.php` — trait shared between FetchResponse and HtmlResponse for flashes/messages/commands
3. `packages/kernel/shared/res/assets/js/core.js` — single client module: fetch + CSRF header + flash/message + popup + field validation + clipboard + envelope/command dispatch (loaded by every module)

## file map

SOURCE=/packages/kernel/core/src/Http/Response/FetchResponse.php
SOURCE=/packages/kernel/core/src/Services/LayoutManager.php
SOURCE=/packages/kernel/core/src/Controller/AbstractBaseController.php
SOURCE=/packages/kernel/core/src/autoload/debug/php/Functions.php
SOURCE=/tests/core-js.mjs
SOURCE=/tests/core-js-windows-browser.mjs
SOURCE=/tests/modal-page.php
SOURCE=/tests/js-min-markers.php
SOURCE=/packages/kernel/core/src/Http/WindowOrigin.php
SOURCE=/packages/kernel/shared/res/scss/components/_windows.scss
SOURCE=/packages/module-backend/res/scss/components/_windows-host.scss
SOURCE=/packages/module-backend/res/scss/components/_menu.scss
SOURCE=/packages/kernel/core/src/Http/Response/HtmlResponse.php
SOURCE=/packages/kernel/core/src/Http/Response/EnvelopeFields.php
SOURCE=/packages/kernel/core/src/Http/Security/CsrfService.php
SOURCE=/packages/kernel/core/src/Http/RequestMode.php
SOURCE=/packages/kernel/core/src/Http/Request.php
SOURCE=/packages/kernel/core/src/Http/Response/JsonResponse.php
SOURCE=/packages/kernel/core/src/Services/AccessGuard.php
SOURCE=/packages/kernel/core/src/Services/MessageService.php
SOURCE=/packages/kernel/shared/res/assets/js/core.js
SOURCE=/packages/kernel/shared/res/assets/js/upload.js
SOURCE=/packages/kernel/shared/src/Upload/UploadPolicy.php
SOURCE=/packages/kernel/shared/src/Upload/ImageHint.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/upload.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/postConfirm.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/modalActions.tpl.php
SOURCE=/packages/kernel/shared/res/scss/components/_upload.scss
SOURCE=/packages/module-backend/res/scss/components/_upload-host.scss
SOURCE=/packages/kernel/shared/res/scss/components/_pending.scss
SOURCE=/packages/module-backend/res/scss/components/_pending-host.scss
SOURCE=/tests/upload-component.php
SOURCE=/tests/upload-run-browser.mjs
SOURCE=/packages/module-backend/res/assets/js/appearance.js
SOURCE=/packages/module-backend/res/view/templates/partials/flashMessages.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/popupMessages.tpl.php

## mental model

All server–browser communication uses a standardized JSON envelope. Two response types deliver it:
- **`FetchResponse`** — JSON body, used for explicit fetch endpoints (`status`, `flashes`, `messages`, `fields`, `redirect`, `data`, `commands`).
- **`HtmlResponse`** — HTML body, appends a `<script type="application/json" data-z77-envelope>` block at the end when `flashes`/`messages`/`commands` are populated (via the `EnvelopeFields` trait, shared with `FetchResponse`). `core.js` extracts it before injecting the HTML and dispatches the envelope through the same machinery as the JSON path.

Browser-side `core.js` reads a CSRF token from a `<meta>` tag once at init and attaches it as `X-CSRF-Token` on every POST. `AccessGuard` validates CSRF centrally for every Fetch-mode POST.

⚠️ **A hand-written `fetch()` must send that header too — a token in the body does NOT satisfy the guard** (FETCH-CSRF-001, found 2026-08-12 in a client project's member area). `AccessGuard::enforce()` runs before any controller and reads the token from `X-CSRF-Token` ONLY (`Request::getCsrfToken()`); the answer to a missing header is an envelope carrying `CSRF token invalid` — as a **flash**, not a message, so a client that only reads `messages` shows nothing and the switch merely flickers back.

The trap is that this is invisible to a script test: the mode comes from `Sec-Fetch-Mode` (`resolveRequestMode()`), which only a real browser sends. curl/PowerShell/Postman land in Page mode, walk past the guard, and prove nothing about the browser. **Verify anything fetch-driven in a browser, or send `Sec-Fetch-Mode: cors` explicitly.** Keep the body field as well when the action validates in-action (both member switches of that client project do).

**The one fetch POST without a token:** a cross-origin POST door (`#[CrossOriginPost]`, CROSS-ORIGIN-POST-001, [`security.md`](security.md) «cross-origin POST door») for a form on a FOREIGN site. It runs stateless behind `CrossOriginPostGuard`, not `AccessGuard`: no session, no `X-CSRF-Token` (a custom header would trigger a preflight, and `OPTIONS` stays a 404), a signed `FormStamp` in the body instead, and the answer is a plain `JsonResponse` with CORS headers — not the envelope, core.js is not on the foreign page.

**A fetch READ without a session:** an action marked `#[Stateless]` (STATELESS-GET-001, [`security.md`](security.md) «stateless reads») answers GET / HEAD without starting a session; `fetch()` there is the envelope without flashes and messages, byte-identical to a stateful one that carried none, and `html()` renders its fragment with an empty CSRF token.

- **One JS module**: shared `core.js` contains the fetch communicator, flash/message channels, popup wiring, field validation, envelope/command dispatch, and `data-fetch-*` document-wide wiring. Action-scoped scripts (e.g. `navigation/edit.js`) are lazy-loaded via the `load-script` command and register init functions in `_Z77.scriptInit`.
- Fetch requests skip navigation lookup → use convention routing directly.
- Inspired by `JsonCommunicator` / `AjaxCommunicator` pattern from the WDV framework.

**Separation of concerns:**
- Client (JS): UI state only — filtering, sorting, tree-toggle, tab-switching, print. No server round-trips, no URL construction, no modal-fill logic.
- Server owns all data mutations and HTML rendering. Add/edit forms are server-rendered into the generic popup (any `[data-z77-popup]` `<dialog>` in the layout) via GET, posted back via auto-wired `data-fetch-post`.
- `core.js` is the only Fetch mediator: wires `data-fetch-get` / `data-fetch-post` document-wide on `DOMContentLoaded`, dispatches envelope keys / commands via extensible handler registries. All hooks use data-attributes / `aria-*` so the same code works in any module.
- Module-specific concerns are limited to CSS (e.g. backend's `.be-form__field` look) and the markup that triggers the conventions (e.g. providing the `<dialog data-z77-popup>` in the layout skeleton).

## envelope structure

```json
{
  "status": "success|error|validation",
  "flashes": [
    {"type": "success|info|error", "text": "Cache geleert"}
  ],
  "messages": [
    {"type": "success|info|error", "text": "Background job läuft"}
  ],
  "fields": {
    "email": {"valid": false, "message": "Ungültige E-Mail-Adresse"}
  },
  "redirect": {"url": "/backend/system/dashboard/overview", "delay": 0},
  "data": {},
  "html": "<p>Optional HTML content for generic popup</p>",
  "commands": [
    {"action": "replace-html",   "target": "[data-nav-id='202']", "html": "<div>...</div>"},
    {"action": "remove-element", "target": "[data-nav-id='202']"},
    {"action": "insert-html",    "target": "#section-tree", "position": "prepend", "html": "<div>...</div>"},
    {"action": "close-modal",    "target": "#js-nav-modal"},
    {"action": "scroll-to",      "target": "[data-nav-id='202']"},
    {"action": "reload",         "target": null}
  ]
}
```

`html` and `commands` are optional. `flashes` and `messages` are always present as arrays (possibly empty). Flashes are short-lived (top-right, success/info auto-dismiss), messages are persistent (bottom-left, stay until closed). See [`messages.md`](messages.md).

## controller API

```php
// User feedback goes through MessageService — see messages.md for full rules.
$this->messageService->pushFlash('success', 'Cache geleert');
// or for the persistent bottom-left channel:
$this->messageService->pushMessage('info', 'Background job läuft');

// Always build the response via $this->fetch() — it drains the buffers into the envelope.
$response = $this->fetch();
$response->setStatus('success');
$response->setField('email', false, 'Ungültige E-Mail');
$response->setRedirect('/backend/system/dashboard/overview');
$response->setData(['key' => 'value']);

// Commands (server-issued DOM instructions)
$response->addCommand('remove-element', ['target' => '[data-nav-id="202"]']);
$response->addCommand('close-modal',    ['target' => '#js-nav-modal']);
$response->addCommand('scroll-to',      ['target' => '[data-nav-id="202"]']);

// Update multiple fields from env.data (template spans need data-field="{key}")
$response->setData(array_merge($entity->mapToArray(), ['url_display' => $urlHtml, 'route' => '...']));
$response->addCommand('update-fields', [
    'target' => '[data-nav-id="202"]',
    'fields' => ['name' => 'text', 'url_display' => 'html', 'route' => 'text'],
]);

// HTML in popup
$response->setHtml((new TemplateRenderer(self::NAMESPACE))->partial('NavigationController/node', ['entry' => $nav]));

return $response;
```

## field validation handling

The envelope's `fields` key drives client-side validation feedback. `core.js` dispatches it to the default `fields` handler, which calls `_Z77.core.fields.mark()`. Server-side `FetchResponse::setField($name, $valid, $message)` writes the key.

| Step | Detail |
|---|---|
| Server returns `fields[name] = {valid: false, message: '...'}` | `core.js` fields-handler calls `_Z77.core.fields.mark(document, name, message)` |
| Server omits `fields` or returns `valid: true` | no client action — caller is responsible for prior `clear()` (see blur flow) |
| Markings on success | none — server stays silent on the success path |

`_Z77.core.fields` API:

```javascript
_Z77.core.fields.mark(scope, name, message)   // sets aria-invalid="true" + fills error slot
_Z77.core.fields.clear(scope, name)           // sets aria-invalid="false" + clears error slot
_Z77.core.fields.clearAll(scope)              // clears every input that has aria-invalid="true"
```

DOM convention (data-attributes only — module-agnostic):

```html
<div class="be-form__field" data-z77-field-wrapper>
    <label>Name</label>
    <input name="name" aria-invalid="true">
    <small class="be-form__field-error" data-z77-field-error>Name ist ein Pflichtfeld</small>
</div>
```

The `.be-form__field` / `.be-form__field-error` CSS classes are backend-styling only; the JS uses `[data-z77-field-wrapper]` and `[data-z77-field-error]` as anchors and `aria-invalid="true|false"` as state. Backend SCSS targets `.be-form__field input[aria-invalid="true"]` for the invalid look. The error-slot `<small data-z77-field-error>` is auto-created if missing; templates MAY render it pre-emptively (e.g. when the validator already failed on the server).

## blur-based field check

Opt-in per form via `data-check-url`. `core.js` wires a `blur` listener on every named input (skipping hidden / checkbox / radio) — both on initial page load and on every `popup.show()` re-render.

```html
<form data-fetch-post data-check-url="/backend/content/navigation/check-field">
    ...
</form>
```

Flow:

```text
input blur
  → _Z77.core.fields.clear(form, name)         preemptively clear any prior marking
  → POST data-check-url  {field: name, value: '...'}
  → server validates only this one field via Validator::isValid([$field])
    → error  → FetchResponse->setField(name, false, message)  → fields handler marks
    → valid  → empty FetchResponse  → handlers stay silent (already cleared)
```

POST save still runs the full validator. The blur-check is opportunistic UX, never authoritative.

Two guards keep the blur-check from firing spuriously (see FETCH-CHECK-001):
- **dirty-tracking** — a field is only checked after the user typed into it (`input` event). An untouched / autofocused field does not flag "required" merely by being left; submit catches it.
- **cancel guard** — when focus moves onto a `[data-popup-close]` control (Abbrechen / close), the pending blur-check is skipped (the form is being discarded). Implemented via a `mousedown` flag plus a `relatedTarget` check in `_bindCheckUrl`.

## response type handling (core.js)

`core.js` detects the response type and dispatches accordingly:

| Response | core.js behaviour |
|---|---|
| `Content-Type: text/html` | Extract the embedded `[data-z77-envelope]` JSON block — only the one at the very END of the answer, where `HtmlResponse` appends it; a block elsewhere is markup (JS-ENVELOPE-TAIL-001) — inject HTML into popup via `html` handler, then dispatch the embedded envelope (flashes, messages, commands incl. `load-script`) |
| `Content-Type: application/json` with `html` + `commands` | Inject `html` into popup AND execute `commands` |
| `Content-Type: application/json` with `commands` only | Execute `commands`, no popup |
| Command with `target` + `html` | Insert HTML at `target` CSS selector, skip popup |

A fetch endpoint that has nothing to deliver returns `$this->noContent()` — HTTP 204,
no body, no Content-Type (e.g. background revalidation: data unchanged → 204, changed →
fresh HTML). 204 means success without content, not an error. The core.js envelope
machinery is not involved — consumers are hand-rolled `fetch()` flows that branch on
`response.status`.

The generic popup is any `<dialog data-z77-popup>` in the page layout (backend skeleton renders one). `core.js` registers the default `html`-envelope handler that pipes the response into `[data-z77-popup-body]`. A module that doesn't want this behaviour can override the `html` handler via `_Z77.core.fetch.registerEnvelopeHandler('html', ...)`.

**HTML partial responses** use `html-fetch-skeleton.tpl.php` (renders `$main` only — no layout). `HtmlResponse::getHtml()` appends the embedded envelope block when `addFlash/addMessage/addCommand` were called. `LayoutManager::initialize()` applies the fetch skeleton automatically when the request is in Fetch mode (`Request::getMode()` — a browser's `Sec-Fetch-Mode` other than `navigate`, [`routing.md`](routing.md) RequestMode); `core.js` additionally sends `X-Requested-With: XMLHttpRequest`, which the mode does not read. No manual skeleton override needed in the controller.

## commands

Commands are server-issued instructions dispatched by the shared `core.js` to whichever module registered a handler for the command action (`registerCommand(action, fn)`).

| Command | Required params | Optional params | Effect |
|---|---|---|---|
| `replace-html`   | `target`, `html` | — | Replace `outerHTML` of matching element |
| `remove-element` | `target` | — | Remove element from DOM |
| `insert-html`    | `target`, `html` | `position` (prepend\|append\|before\|after, default: append) | Insert HTML relative to target |
| `update-text`    | `target`, `text` | — | Set `textContent` of matching element |
| `update-html`    | `target`, `html` | — | Set `innerHTML` of matching element |
| `set-class`      | `target`, `class`, `on` | — | Toggle a CSS class on the matching element (`on:true` adds, `false` removes) |
| `set-value`      | `target`, `value` | `untouched`, `origin` | Sets a field's `.value` and fires a bubbling `change` when it changed — whatever follows the field runs as on a choice by hand (2026-10-18; first user: debtor's customer picker sets the editor's `price_mode` from the debtor, the order's rows re-convert — core.js «price mode») |
| `focus`          | `target` | `origin` | Focuses the element — the field to go on with after a choice in another window (first user: the order row's quantity after «Artikel wählen …») |
| `add-row`        | `target`, `kind` | `values`, `focus`, `origin` | Adds a row from the `[data-rows]` container's template `kind` (as its `[data-row-add]` button does); `values` = `{selector: value}` set with a bubbling `change` (first user: «+ Artikel» → the article picker) |
| `scroll-to`      | `target` | — | `scrollIntoView` on target element |
| `stop-live`      | `target` | `origin` | The live listener on `target` asks no more (removes `data-fetch-live`, see «live listener») |
| `reload`         | — | — | Full page reload (escape hatch) |
| `close-modal`    | — | — | From a window: closes that window (ADR-047). With the shared popup on the page: `_Z77.core.popup.close()`. On a host without it (the member shell's native `<dialog>`s): closes the open `dialog[open]` — one vocabulary for both shells (2026-10-10) |
| `update-fields`  | `target`, `fields` | — | Update multiple `[data-field]` children from `env.data`; `fields` = `{key: "text"\|"html"}` |
| `close-window`   | — | `window` (id) | Closes the window the request came from (or `window`), with the windows opened from it (ADR-047) |
| `open-window`    | `url` | `replace`, `origin` | Opens a further window; `replace: true` loads the URL into the window the request came from (ADR-047) |
| `refresh-region` | `name` | `origin`, `params` | The fetch region of that name reloads by its own address (`data-fetch-region-src`, else the page's); with `data-fetch-region-keep` on the region its checked keep values ride along; `params` (`{key: value}`) are set on the address last (the chart's `reveal` of the row just saved, 2026-12-09) |
| `refresh-window` | — | `window` (id; default: the window the request came from — a live listener inside it) | That open window loads its last address again (`_Z77.core.windows.reload()`); nothing when it is gone. For a save in a CHILD window whose origin is `window:<id>`: the parent's content follows (first user: a receipt fixed out of «Journal verbuchen», `ReceiptJournalControllerTrait::receiptSaved()`, 2026-11-12) |
| `help-addition`  | `topic`, `title`, `paragraphs` | — | «Hilfe ergänzen» (HELP-004): a section built node by node from the texts (`textContent`, `
` → `<br>`, the shape of `partials/helpAddition`; no paragraphs = removed) replaces `[data-help-addition]` in every `template[data-help]` of that topic and in the open help window when it shows it (`_Z77.core.help.addition()`) |
| `post-message`   | `message` | — | Page shown in an iframe: `window.parent.postMessage(message, location.origin)` — same origin only; nothing when not framed. The receiver checks `event.origin`, `event.source` and `message.type`. First user: the page editor (`z77:content-saved`, [`content.md`](content.md) «Editing on the page») |
| `load-script`    | `src` | `init`, `scope` | Lazy-loads JS once per `src`; on load and on subsequent calls runs `_Z77.scriptInit[init](scopeEl)` — see "lazy-loaded action scripts" below |

`target` is a CSS selector string (e.g. `[data-nav-id="202"]`, `#js-nav-modal`).

Commands are executed in array order.

**The row vocabulary (FETCH-ROW-001, ADR-047 addendum 2026-10-10).** A one-row save answers
with what changed, not with `reload`. A list row carries `data-entity="<entity>:<id>"` (the
identity the windows use), a list that receives new rows `data-entity-list="<entity>"`.
`FetchResponse` turns that into one line each — `replaceRow($entity, $id, $html)`,
`removeRow($entity, $id)`, `insertRow($entity, $html, $position = 'append')` (plus
`rowTarget()` / `listTarget()` for a hand-written command); all take an optional `$origin`
and emit the commands above. What `core.js` gained: the HTML that `replace-html`, `insert-html`
and `update-html` bring in is WIRED before it enters the document (`_Z77.core.wire` +
`_bindCheckUrl` on the fragment; the window context when the target lives in a window) — a
replaced row keeps its ⋮, its switch and its forms alive, which it did not before (rows
arrived dead, the reason every controller answered `reload`). The row's HTML comes from the
same row partial the list renders, so list and answer cannot drift. `reload` is reserved for a page
that genuinely has to be rebuilt (the navigation tree → the shell's rail, a setting that
redraws the shell, a bulk operation whose result IS a new list).

## data-attribute wiring (document-wide auto-init)

`core.js` wires `data-fetch-post` / `data-fetch-get` on `DOMContentLoaded` for the initial document, and wires every piece of server HTML it inserts: popup content on `popup.show()`, a window's content on `windows.fill()`, the HTML of `replace-html` / `insert-html` / `update-html` / `update-fields` (`html`) before it enters the document, and a fetch region's new content after the swap. Every request a form or trigger sends goes through the **busy guard** (below).

| Attribute | Element | Behaviour |
|---|---|---|
| `data-fetch-get="/url"` | any clickable | GET on click; a second click while the first GET runs is ignored (busy guard) |
| `data-fetch-post="/url"` | `<form>` | POST on submit with collected form data (multi-value-aware); while it runs the form is `aria-busy="true"`, the submitter disabled, a second submit ignored (busy guard, FETCH-BUSY-001) |
| `data-fetch-toggle="/url"` | `<input type=checkbox>` | POST `{value: checked}` on change; disabled while its request runs; reverts the checkbox if the response status is not `success` |
| `data-fetch-live="/url"` | any element | Live listener: GET at intervals, the answer's commands do the rest (see «live listener»); `data-fetch-live-every="<s>"` sets the seconds |
| `data-row-hints="/url"` | the `[data-rows]` container | the server's hint about a field of each row (an order line's quantity, «verfügbar 18 Fl.», P7b stage 6): when a watched field (`data-row-hint-key="<key>"`) changes or a row is added, moved or removed, ONE POST `{rows: [{<key>: value}, …]}` once the typing rests (300 ms); the answer is plain JSON `{hints: ['', 'text', …]}`, one per row in order: the row's `[data-row-hint]` field gets `data-warn` (the frame in the warning colour, css-backend.md), the text as `title` and `aria-description`; '' takes all three away. The same rows are not asked twice, an older answer never wins, a failure is silent |
| `data-window-open="/url"` | any clickable (keep an `href` on a link) | opens a controller-led WINDOW (ADR-047, WIN-001): GET in fetch mode with `_origin`, the answer's root declares `data-window` (mask) + `data-window-entity` (`<type>:<id>`) + `data-window-title`; mask + entity open once; an editable field in two open masks of one entity is refused with a message. Opened while a modal `<dialog>` is open (the shared popup), the window lives INSIDE that dialog, above its content (WIN-002) |
| `data-menu-open="/url"` | the ⋮ `<button type="button">` of a list row (with `aria-haspopup="menu" aria-expanded="false"`) | opens the row's actions as a CONTEXT MENU at the ⋮ (MENU-001, owner 2026-10-22): GET in fetch mode, the answer's fragment (`.be-menu`, `role="menu"`) is wired like popup content and shown in ONE fixed box `[data-z77-menu]` below the ⋮; Esc, a click outside, Tab or a click on an item closes it; the same ⋮ again closes it, another ⋮ replaces it. Delegated on `document` — a replaced row needs no wiring. Without the script it does nothing (see «context menu») |
| `data-window-width="<length>"` | a window content's root | the width the CONTROLLER wants (rem/ch/px/%/vw; default 46rem, a phone ignores it) — a form row must not scroll sideways (ADR-048 part 5) |
| `<template data-help data-help-title="…">` | end of `main` — written by `HtmlView` from `HelpService`, never by hand | the help the controller attached (ADR-048, HELP-001); a window carrying one gets a «Hilfe» button in its title bar (the word, not an «i» — owner 2026-10-10) |
| `[data-help-open]` | «? Hilfe» in the top bar (`Z77\Shared` partial `partials/helpTrigger` — backend top bar, member head `partials/shell/userMenu` since 2026-10-09; also `[data-help-trigger]`, rendered `hidden`, core.js reveals it — no JS, no button); the «Hilfe» button in a window head (core.js) | opens the HELP WINDOW with the nearest help: not modal, docked right, movable, resizable, full screen, × — one at a time, stays until closed or the page changes. Opens at the `data-help-field` section of the form control focused last (same page / same window), else at the top. **Where it stands** (ui-patterns U2, owner 2026-12-07): where a window would open (`_Z77.core.windows.topHost()`, WIN-002) — INSIDE the open modal `<dialog>`, else in `<body>`; outside a window the open dialog's own template comes first (the 2FA dialog), then the page's; a CLOSED dialog's stale content offers none. The dialog closes → the help stays open and goes back to `<body>`. `_Z77.core.help.follow()` takes an open help into a dialog that opened after it (the shared popup calls it) |
| `[data-popup-help]` | the «?» in the shared popup's corner, left of ⤢ (backend `html-shell-skeleton`, a `[data-help-open]`, rendered `hidden`; the bare skeleton has none) | `popup.show()` shows it only when `_Z77.core.help.appliesTo(body)`: a help applies (the dialog's own, else the page's) AND the content holds a field the help can be about — a field-less confirm gets none. Always the CLASSIC help, also with the KI-Assistent configured (no `data-kibot-open`). The docked help moves the dialog beside it (`_modal.scss`, from 768px) |
| `data-help-edit="<url>"` | on `<template data-help>` — written by `HelpService` after `editAt()`, never by hand | the help may be extended by this user (HELP-004): the help window shows ✎ `[data-help-edit-open]` left of ⤢, a `[data-window-open]` to `<url>` (same-origin path only); the edit action checks the rights itself |
| `data-help-field="<key>"` | a section INSIDE a help template | the help about one field; `<key>` = the control's `name` without `[…]` (`debit[]` → `debit`). Opening scrolls to it and marks it `is-help-hit` for 1.6 s (CSS fade, none under `prefers-reduced-motion`) |
| `data-help-key="<key>"` | a form control | its section key when that is not its `name` |
| `form[data-upload="drop\|cell\|field"]` | the upload component — written by `partials/upload` out of an `UploadPolicy`, never by hand | `upload.js` takes the submit: a click opens the file dialog, a drop queues the files, each file gets its own request, its own progress bar and its own outcome. `drop` = the zone in the work area, `cell` = one button for the action cell (the whole work area becomes the drop target, or `[data-upload-area]` where one is marked; its rows and the overall bar run in a WINDOW — `_Z77.core.windows.openNode`, «{label} · n von m» in the title, closable at any time while the run goes on, the button counting «n / m» and showing the window again on a click; UPLOAD-DIALOG-001; with `UploadPolicy::$before` a click opens THAT window first instead of the file dialog — what to prepare before picking, first user the bank's «camt.053 Upload», owner 2026-11-18 — and a button `[data-upload-pick="<UploadPolicy::inputId()>"]` inside it opens the file dialog and closes the window; a drop skips it), `field` = one file inside a form. **ONE file that travels WITH its form** (no request of its own — the voucher of «Geschäftlich buchen …», owner 2026-11-19) is `partials/uploadField` (`$policy`, `$id`, optional `$form`, `$invalid`): no form of its own, the `--field` look, `[data-upload-inline]` — `upload.js` (`bindInline()`) shows the chosen name as text with «entfernen», takes a dropped file into the field through `DataTransfer`, binds a window's markup on the first touch; never a bare `<input type="file">` in a backend window. A **run** is the files added since the last one ended (files added while it lasts join it): bar, count, flash, closing line and commands go by its rows only, rows of earlier runs in a `drop` form stay readable. `[data-upload-closing]` beside the bar names what became of a run in which a file was already there, not overwritten or cancelled (UPLOAD-RUN-001). The answers' `commands` run ONCE at the end of the run, deduplicated — all of them when every file got through; after a refusal only a `replace-html` whose target holds neither the rows nor the form (`leavesRows()`, owner 2026-11-13: one ZIP refused, the XML imported, the list stayed empty until F5), so the reasons stay readable and a list beside the upload still shows what came in; a refusal's own `commands` count too. A command with `always: true` (opt-in, first user `dms-video`, 2026-12-29) runs after a refusal as well; what it opens must keep the refused rows readable. Without the script the form posts normally (UPLOAD-001) |
| `data-upload-max` / `-accept` / `-multiple` / `-conflict` | on that form | the policy's values — the client gate reads them, `UploadPolicy::check()` decides. `-conflict` (`ask\|overwrite\|skip\|error`) is the ENDPOINT's rule per endpoint (owner 2026-10-09): only `ask` puts the question on the row, and only that row waits |
| `data-upload-image` (JSON `{"width","height","opaque"}`) | on that form (`UploadPolicy::$image`), or on a selected `<option>` of a target select inside it — the option wins | an image target's hint (`ImageHint`, UPLOAD-IMAGE-001): before sending, the row of a smaller picture warns («2000 px, verlangt 3300 px», warning colour, still sent); a transparent PNG / WebP into an `opaque` (JPEG) target is not sent. Absent = no reading at all, the component as before |
| `input[type=checkbox][data-upload-image-adjust]` | a switch in the consumer's `$fields` | on = the person adjusts each image: a transparent picture into an `opaque` target is sent (the endpoint handles it); its label text is the way out the refusal names |
| `[data-upload-area]` | the work area of a page whose action cell carries a `cell` upload | the drop target for it; without the marker the shell's content column is taken |
| F1 | in a form control | opens the help of its page / window at its section; `preventDefault` only when there is help |
| `data-window-link` | `<a>` inside a window | loads its href into THAT window (read view ↔ edit form), the origin kept |
| `form[data-window-form]` | a GET `<form>` | WIN-GETFORM-001 (owner decision E16, 2026-11-12). Inside a window: the submit loads `action?<fields>` (empty values left out, the submitter's name/value with them, `formaction` honoured) into THAT window, the origin kept — the controller re-renders the whole content for the new values. Outside a window: the same submit OPENS the answer as a window (origin as for `data-window-open`; fields associated by `form=` count — ticked list rows). Loads into one window are numbered: an older answer arriving after a newer one is dropped. Not taken: `method="post"` (the window's POST path), a `target` other than `_self`. Without the script a plain GET — the controller renders the same URL as a page |
| `data-window-form="change"` | that form | a field change submits too: a select / switch at once, a typed field (date, text, number, …) when it LOSES the focus (or Enter / the submit button) — a re-render never cuts off typing. A DISABLED field submits nothing: a selection window above may still write (`set-value`) a field that waits for unsaved changes (`data-dirty-locks`), and a load would lose them (2026-12-20). First user: the cut-off of «Journal verbuchen» ([`receipt.md`](receipt.md)) |
| `data-window-close` / `data-popup-close` | any clickable inside a window | closes the window and the windows opened from it (× and Esc too) |
| `data-window-confirm-close="…"` | a window's content | the controller's OWN question before closing — kept only for that (ADR-047 addendum 2026-12-08); no template uses it today. The standard for unsaved changes is the dirty form (next row) |
| `form[data-dirty="clean"]` (+ `[data-dirty-submit]`, hidden `_dirty_base`) | a save form in a window or dialog — every one (owner 2026-12-08, backend-screen.md §4; today order, invoice, newsletter windows and the contact dialog in the shared popup — the rollout in `## pending`) | «dirty forms» (contract in core.js): the form compares its named fields with the state it was LOADED with; while equal the save is quiet (`aria-disabled`, a click / Enter does not submit) and × / Esc close the window or the shared popup without a question, a difference asks «Ungespeicherte Änderungen verwerfen?» — ONE question for both (`_Z77.core.dirty.confirmDiscard()`); a save's `close-window` / `close-modal` never asks. The server always renders `clean` — a new record too (DIRTY-NEW-001); `_dirty_base` carries the load's hash through a POST that re-renders without saving (the controller echoes the posted value), so an answer with errors still asks. A script that writes a field's FIRST value after the form was wired calls `_Z77.core.dirty.settle(form)` (the block editor's hidden JSON) |
| `data-dirty-locks="<form id>"` (+ `data-dirty-locks-title="…"`) | a control OUTSIDE (or inside) a dirty-tracked form whose action works on the SAVED state (owner 2026-12-08; first users: «Testmail …» and «Senden …» of the newsletter window; since 2026-12-11 every action of the order window on the saved order — «Fakturieren …», «Neu fakturieren …», «Löschen …», «Drucken ▾» / «Senden ▾» with their items, order.md ORDER-DIRTY-ACTIONS-001; and every action of the debtor invoice window on the saved document — «Vorschau», «Fakturieren …», «PDF», the deletes, «Per E-Mail …», debtor.md DEBTOR-DIRTY-ACTIONS-001. The form id must be unique on the page — `order-form-<key>`, `invoice-form-<key>` — or two windows lock each other) | while that form is dirty the control is `aria-disabled="true"`, shows its own sentence as `title` («Erst speichern — die Testmail zeigt den gespeicherten Stand») and its click is swallowed in the CAPTURE phase — before `data-window-open`, a fetch trigger or a submit; clean again → the `aria-disabled` and `title` it was rendered with come back. A form control (select, input, button, textarea) is `disabled` meanwhile too — a swallowed click does not stop a select's list or a keyboard change (first user: «Mail anzeigen für» of the newsletter window — since 2026-12-20 a hidden field and the link «Empfänger wechseln», both wait). A control that arrives while its form is dirty (new content) waits at once. Backend look: the quiet save's (`_buttons.scss`). Without the script it stays active — the server MUST check the stored state it acts on (Rule 7; the newsletter's `DraftMails::sendTest()` refuses an empty subject / no block) |
| `<form method="post">` | inside a window | sent by fetch as FormData (`$_POST` on the server) with the submitter (its `formaction` / `formmethod` honoured), busy guard as for `data-fetch-post`; HTML answer with `data-window` → the window's new content, any other HTML → popup, an envelope → its commands with the window as context. A form or submitter with `target` / `formtarget` other than `_self` (a PDF into a new tab) is left to the browser |
| `data-fetch-region="<name>"` | any container | a part of the page that reloads ALONE (FETCH-REGION-001): its `a[data-fetch-region-link]` and GET `form[data-fetch-region-form]` fetch their own URL, the region with the same name is taken from the answer's `main` (in fetch mode a list action that adds nothing gets its page's `main`, LISTING-FETCH-001) and swapped in, the address bar follows (`history.replaceState`) — NOT for a region inside a window (the customer picker, 2026-10-15): there the address stays the page's, and an answer without the region or a failed load shows an error message instead of navigating away from the half-filled form behind —, focus returns to the same id inside the new content. The region's own links and forms are delegated on `document`; the swapped content's `data-fetch-*` controls, copy buttons and blur checks are wired after the swap (inside a window with that window as context). Loads are numbered per region name: an older answer arriving after a newer one is dropped (FETCH-REGION-002). The answer's embedded envelope (`HtmlResponse::addCommand()`) runs its `commands` AFTER the swap, with the window as context inside one — a part OUTSIDE the region that follows it (owner 2026-12-08, first user: the newsletter's tab count «Empfänger n», `replace-html` of `[data-nl-tabcount]`); its flashes and messages are left out, a region load is quiet. Without the script the links and forms are plain page loads |
| `data-fetch-region-follow` | a `[data-fetch-region]` with `data-fetch-region-src` | the region FOLLOWS ITS FIELDS (FETCH-REGION-FOLLOW-001, 2026-12-05): a `change` of one of its named fields — not one of a `form[data-fetch-region-form]` (the list's own search), not a disabled one — reloads it from `data-fetch-region-src` with every such field's current value as a query parameter (multi-value aware, an unticked checkbox left out, empty values kept); a select / checkbox / radio at once, typing after 400 ms. A GET through the region load (numbered, focus and typed text kept); the fields may belong to a save form elsewhere (`form=`) — after the swap that form counts its unsaved changes again («dirty forms»). The server renders what the values give and SAVES NOTHING; the save checks again (Rule 7). First user: the newsletter window's tab «Empfänger» (ADR-062 addendum 2026-12-05 (4), F-22). Without the script the fields change on the save |
| `data-fetch-region-field="<region>"` | a named field OUTSIDE a following region, in the same window | it counts as one of the region's fields (2026-12-19): its value goes along with every reload, its own change reloads the region — always after 400 ms — but it is NOT replaced. For a date field: a swap would take the part under the cursor. First user: «Zählzeitpunkt» of «Inventur eröffnen» (module-article). Harness `core-js-windows-browser` 14 |
| `data-fetch-region-keep="<key>"` (+ `data-fetch-region-keep-value="<value>"` on inputs inside) | a `[data-fetch-region]` | opt-in (FETCH-REGION-KEEP-001, owner 2026-12-09 — a tree's open groups stay open after a save): when a `refresh-region` reloads the region, the values of its CHECKED keep inputs ride along under `<key>`, comma-joined (none checked → the key is dropped). Only on `refresh-region`, not on the region's own links. A GET the server renders as any address (Rule 7: the value opens groups, it unlocks nothing). First user: the chart of accounts (`opened`, its disclosure inputs; `data-fetch-region-src` without «Alle öffnen», financial.md «The chart screen») |
| `data-fetch-post=""` (empty) | `<form>` | POST on submit; URL falls back to source URL of last GET that delivered the popup HTML |
| `data-popup-close` | any clickable | closes the popup (the only way to close — see POPUP-CLOSE-001) |
| `data-z77-popup` | `<dialog>` | marks the popup root (`core.js` finds it for show/close and binds the fullscreen toggle; a backdrop click does NOT close — POPUP-CLOSE-001) |
| `data-z77-popup-body` | any element inside the popup | injection target for popup HTML |
| `data-z77-popup-pattern` | a closed `<dialog>` on a page whose popup root is no dialog (`html-bare-skeleton`) | never opened; `core.js` copies its frame for a further popup dialog (`partials/popupDialog` with `pattern`); it stands after the page body |
| `data-z77-popup-level` | set by `core.js`, never in a template | a further popup dialog above a window that covers the popup (the popup stack, POPUP-STACK-001); it carries `data-z77-popup` too and leaves the document when it closes |
| `data-z77-field-wrapper` | any element wrapping a labelled input | anchor for `mark()`/`clear()` field-validation |
| `data-z77-field-error` | `<small>` (or similar) inside a wrapper | error-message slot (auto-created if absent) |
| `data-check-url="/url"` | `<form>` | blur-validates each input via POST to this URL |
| `data-copy="<selector>"` | any clickable | copies the named element's text to the clipboard (`_Z77.core.clipboard`); selects it first, reports via flash |
| `data-select-on-focus` | a readonly `<input>` / `<textarea>` | selects its whole text on focus or click (a link to copy by hand) — replaces `onclick="this.select()"` (`_Z77.core.triggers`, delegated) |
| `data-range-presets` (+ `data-range-from` / `data-range-to` = element ids) | a `<select>` whose options carry `data-from` / `data-to` (`Y-m-d`) | picking an option fills the named date fields; editing such a date selects the option that agrees with the dates, else the option without dates («Eigene Daten») — the financial reports' range select, owner 2026-10-22, financial.md FIN-UI-013 (`_Z77.core.triggers`, delegated). Progressive: the server resolves the choice itself, so without the script the form only reads true after the submit |
| `data-print` | a `<button>`, rendered `hidden` | prints the page; core.js reveals it, so a page without the script shows no dead button — replaces `onclick="window.print()"` |
| `data-check-all="<form id>"` | a checkbox in a list head (`Column::checkAll()`), its label rendered `hidden` | «alle»: ticks / clears every enabled row checkbox of that form (its `elements` — `form="…"` or inside), a `change` per changed row; a row's change sets it checked / unchecked / indeterminate; `init()` (in `wire()`) reveals it, so a page without the script shows no dead control (`_Z77.core.checkAll`, delegated; owner 2026-11-16) |
| `data-fill-url="<url>"` (+ `data-fill-with="a b"`) | an `<input>` / `<select>` inside a `[data-fill-scope]` | on `change` GETs `<url>?value=<its value>` plus the form fields named in `data-fill-with`; the envelope's `data.fill` `{key: value}` sets `.value` of each `[data-fill-key="key"]` in the scope, `data.lock` `{key: bool}` locks a field (select `disabled`, input `readOnly`) or frees it; an error status fills nothing, flashes go the usual way (`_Z77.core.fill`, delegated, 2026-10-15). The server decides every value; no markup is inserted (Rule 7). First user: the order line's article (`order.md`). Without the script the fields stay as typed and the save decides |
| `data-no-pending` | a control, link or form (or an ancestor) | no pending state for it (PENDING-001, «pending state» below): no spinner, no `aria-busy`, no bar, no lock after a native page load — for a link or form whose answer is a FILE (a download: Backups, Dokumente, «Alle als ZIP»). A fetch form keeps the busy guard's lock |
| `data-submit-navigate="<url>"` | `<form target="_blank">` | after the NATIVE submit into the new tab, THIS tab goes to `<url>` (same origin only, 400 ms later, not when another handler prevented the submit) — the page that sent a form whose answer opens elsewhere does not stay stale (`_Z77.core.submitNavigate`, SUBMIT-NAV-001). Without the script the page simply stays |

**Copy to clipboard** — `data-copy` names the element that HOLDS the text; the trigger is any clickable:

```html
<textarea id="snippet-a1b2" readonly>…</textarea>
<button type="button" data-copy="#snippet-a1b2">Kopieren</button>
```

The source may be an `<input>`/`<textarea>` (its `value`) or any other element, a `<button>` included (its trimmed `textContent`; COPY-002). `_Z77.core.clipboard.copy(el)` selects the source first — that shows the user what was copied. `navigator.clipboard` exists only in a secure context, so over plain http (a dev host) `document.execCommand('copy')` is the only way; the text is handed over in its `copy` event. An empty text is never written and reported as a failure. Success and failure are reported through the flash channel (`js.copied` / `js.copyFailed`), so no module needs its own feedback. Inside a popup the selector is resolved within the popup body first, then document-wide.

**Default POST URL** — server-rendered popup forms can omit the value:

```html
<form data-fetch-post>
    <input type="hidden" name="entity_csrf" value="...">
    <input type="text" name="name" value="…">
    <button type="submit">Speichern</button>
</form>
```

If `data-fetch-post` is empty, the wire helper posts back to the same URL the popup HTML came from (e.g. `/backend/content/navigation/edit?id=3` returns the form → submit posts to `/backend/content/navigation/edit?id=3`). The controller's GET-branch renders, the POST-branch handles save. One endpoint, one URL, no duplication.

For forms outside the popup (or forms targeting a different endpoint), set `data-fetch-post="/explicit/url"` and the explicit value wins.

**Form data collection** — shared `core.js` builds the request body via `_z77CollectFormData(form)`, not `Object.fromEntries(new FormData(form))`:

- Multiple checkboxes sharing the same `name` are collected into an array
- Single checkbox is a boolean — under its bracket key too: a single `name="roles[debtor]"` → `data.roles.debtor = true|false` (fixed 2026-10-12: it stayed a flat `roles[debtor]` key, so the contact's «Debitor» switch on «Kontakt anlegen» never reached the server)
- Radio: selected `value`
- Single-level bracket notation is nested: `name="value[de]"` → `data.value.de` (so a server reading an associative array, e.g. the translation editor's per-language fields, receives `value` as a map, not a flat `value[de]` key). One level only — no `name[]` arrays, no `name[a][b]`.
- Disabled inputs are skipped (use this to make a field read-only without changing entity state)
- Button elements are skipped

Confirm-delete partial example (explicit URL, target differs from source):

```php
<form data-fetch-post="/backend/content/navigation/remove">
    <input type="hidden" name="id"          value="202">
    <input type="hidden" name="entity_csrf" value="...">
    <div class="be-modal__header"><h2 class="be-modal__title">Eintrag löschen</h2></div>
    <div class="be-modal__body"><p>«…» wirklich löschen?</p></div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Löschen', 'kind' => 'danger', 'end' => true], 'Z77\\Shared') ?>
</form>
```

The action row is the shared partial (ADR-049) — never a hand-written `.be-modal__footer` (retired, its CSS first aid removed 2026-10-13).

## pending state (every request shows that it waits)

PENDING-001 (owner 2026-11-20: «man sieht nicht, dass eine Anfrage an den Server gegangen ist — sonst beginnt der User doppelt zu klicken»). ONE mechanism in `core.js` («pending state», `_Z77.core.pending`) + ONE stylesheet primitive (`kernel/shared/…/_pending.scss`, bound by each host). No screen builds its own variant.

| Part | Set by core.js | Look (CSS) |
|---|---|---|
| The control that sent it | at once: `disabled` (button) or `aria-disabled="true"` (link, label); `data-z77-pending="text"` (it has text) or `="icon"` (icon only); a child `span.z77-pending__spin` (built node by node, `aria-hidden`) | a small ring spinner beside the text — the text stays; on an icon-only control the ring stands in place of the icon (no width added). A second click is swallowed (capture listener) |
| The part that is replaced | `aria-busy="true"` — the form (busy guard), the fetch region, the window (`.z77-window`); counted per element, so two overlapping loads do not free it early | `pointer-events: none` at once, faded (`--z77-pending-fade`, .55) only after 300 ms — no flicker on a fast answer. A window fades its body only: × stays usable |
| The top edge | `<html data-z77-loading>` 300 ms after the first waiting request, removed when the last one is in | a 3 px bar (`html[data-z77-loading] body::after`, no node), `--z77-pending-bar` — the host's accent |

Which requests: everything a user's action sends through core.js — `data-fetch-post` / `-get` / `-toggle` (busy guard), window forms (POST and `data-window-form`), `data-window-open` (the opener until the window stands), `a[data-window-link]`, fetch-region links and forms (the link / submitter), `data-menu-open` (its trigger is `aria-busy`), a `refresh-region` / `refresh-window` / `reload` / `redirect` an answer brings. And full page loads: a same-tab link (not `download`, not `target` ≠ `_self`, not `mailto:` / `tel:` / an anchor on the page) or a form the browser sends itself — decided after every other handler ran (a click a window or region took is not a page load); its control is locked, its form `aria-busy`, the bar comes after 300 ms, and the page change ends it.

Release: when the answer is in (`finally` — success, refusal, network error; the flash / message channel reports the failure as before). A page load that never comes (a file answered without `data-no-pending`, a cancelled load) is released after 15 s (`NAV_RELEASE_MS`). `pageshow` with `persisted` (the back button from the bfcache) resets every state. A fetch has no timeout of its own — it ends with the browser's network timeout; a long server job is not cut off. Background requests (the live listener's answers, `pending.quietly()`) show nothing and lock nothing. `prefers-reduced-motion`: the ring stands still, the bar is a still line.

From a module script: `_Z77.core.busy.guard(owner, control, send)` (lock + state), or `_Z77.core.pending.start(control, scope, after)` → `release()` for a request that is not a form's. Not `beforeunload`: a listener there costs Firefox the back-forward cache; F5 and the address bar keep the browser's own indicator.

## live listener

A part of a page that keeps asking the server while something runs, such as the progress of a running job (FETCH-LIVE-001). Polling, not SSE: PHP on shared hosting must not hold connections.

Activation is markup only. The controller or partial renders the attribute while there is something to watch, and nothing otherwise; no attribute means no request and no cost.

```php
<?= $this->partial('partials/jobStatusBox', ['job' => $job]) ?>

<?php /* partials/jobStatusBox */ ?>
<div id="job-status"<?= $job->isRunning() ? ' data-fetch-live="/member/jobs/status" data-fetch-live-every="10"' : '' ?>>
    <?= e($job->statusText()) ?>
</div>
```

The answer is the normal `FetchResponse`, so the controller decides what happens and where:

```php
protected function statusAction(): ResponseInterface
{
    $job = $this->currentJob();

    // The partial renders the box itself: with data-fetch-live while the job runs, without
    // it once the job is done, which ends the listening.
    $html = (new TemplateRenderer(self::NS))->partial('partials/jobStatusBox', ['job' => $job]);

    return $this->fetch()->addCommand('replace-html', ['target' => '#job-status', 'html' => $html]);
}
```

| Answer | What the listener does |
|---|---|
| Envelope with commands (`replace-html`, `update-html`, `update-text`, …) | Runs them, asks again |
| `reload`, a redirect, `refresh-region` or `refresh-window` in it | At once; while someone is at work (unsaved changes, a changed field — a ticked row, a typed search —, an open `<dialog>`; nothing in a closed `<dialog>` counts) it waits, the rest runs now; one held move per listener, its latest. A stored `data-fetch-toggle` is not work (its new state becomes its loaded one, FETCH-LIVE-TOGGLE-001) |
| `replace-html` on the listener itself | The old one ends; a fragment with `data-fetch-live` starts its own, one without ends the listening |
| `stop-live` with `target` | Ends the listening; use it when the listener stays on the page |
| 204 (`noContent()`) | Nothing, asks again |
| Network failure, broken body, 408, 429, 5xx | Silent, the content stays, asks again at the next tick |
| Any other 4xx (401, 403, 404, …) | Silent, the content stays, ends |
| Envelope with `status: error` | Shows its flashes once, ends |
| Not JSON (the login page after an expired session) | Silent, no popup, no jump, ends |

Default interval 10 s, floor 5 s. The next request is scheduled only after the answer, so requests never overlap. No request leaves while the tab is hidden (it asks on return) or from inside a closed `<dialog>`. A listener that left the document ends, and the commands of an answer that arrives after that do not run. Fragments inserted later (popup, window, region, `replace-html`) are picked up by `_Z77.core.wire`. Inside a window the answer runs with that window's context.

The first request comes one interval after the page load: the page was just rendered with current data. Every request carries `X-Z77-Live: 1` (`Request::isLiveRequest()`), and neither idle clock counts it as activity: the member's (`MemberAuth::create()`, since 2026-11-01) and the backend's (`AuthService::withinSessionClocks()` leaves `seen_at` alone, since 2026-12-11 — before, this sentence was wrong for the backend: a poll rolled «last seen» forward, and an open tab kept an absent user signed in until the 12-hour clock). A poll can still end a session whose clock ran out. Don't assume it stays out of a remembered device: with an «angemeldet bleiben» key the poll resumes the session as any request does (member and backend) — kept on purpose, owner 2026-12-11: whoever ticks «angemeldet bleiben» wants exactly that.

## context menu (row ⋮)

A row's ⋮ is a context menu, not a dialog (owner 2026-10-22: «es ist eigentlich ein Context-Menu … direkt am betroffenen Element neben dem Öffnungszeichen … Esc oder ein Klick ausserhalb schliesst es. Kein ×, kein Schliessen, kein Header, auch kein Fullscreen.»). `core.js` «context menu» (`_Z77.core.menu`) carries it; the controller's `actions` action stays as it was and decides what the menu offers.

| Step | Detail |
|---|---|
| Trigger | `[data-menu-open="<url>"]` on the ⋮, delegated on `document`; `aria-expanded` follows the menu |
| Request | GET `<url>` with `X-Requested-With` (fetch mode), through the busy guard; HTML with a success status → the menu; an error status or an envelope (`fetchError()`, session expired) → the envelope dispatch / one error message, no menu |
| Answer | ONLY the items: `<div class="be-menu" role="menu" aria-label="Aktionen: «…»">` (one form everywhere, TEXT-DASH-001 sweep 2026-12-22; the row's ⋮ button carries the same label) with `.be-menu__item` `<button>` / `<a>` (`role="menuitem"`), a `<form class="be-menu__form" role="none" data-fetch-post>` around a submit item, `.be-menu__note` for a line that is no action. No `be-modal__header`, no `partials/modalActions`, no `be-modal__body` |
| Wiring | `wire(menu, url, ctx)` like popup content — a `data-fetch-get` item opens its dialog through the popup channel, a `data-fetch-post` form posts; from a ⋮ inside a window with that window as context |
| Place | `position: fixed` from the ⋮'s `getBoundingClientRect()`: «eher unten rechts» (owner 2026-10-22): below it, opening to the right (left edges aligned); above it when there is no room below; to the left (right edges aligned) when it would leave the viewport on the right; clamped with a 4px margin. Appended to the ⋮'s `<dialog>` when it stands in one, else to `<body>` (`.z77-menu`, `z-index: var(--z-overlay)` — above windows and help) |
| Scroll / resize | a fixed box does not follow its row, so a scroll OUTSIDE the menu (any scroll container, capture) and a resize close it; the menu's own scroll (`max-height`) keeps it |
| Close | Esc (capture, prevented — the window or dialog under it keeps open), a click outside, Tab, the same ⋮ again, another ⋮; a click on an item closes it AFTER the item's own behaviour ran (`setTimeout 0`: its listener, the native submit, the link) |
| Switch row | a real checkbox in the menu (the Drive's «Aktiv», `.be-menu__switch` + `data-fetch-toggle`) is in the ↑/↓ round and toggles server-side as before — it does NOT close the menu (only a click on an `a[href]` / `button` does) |
| Keys | the first item takes the focus; ↑/↓ wrap, Home/End; Enter/Space activate (Space on a link too); the focus returns to the ⋮ on close — not after a click outside, a scroll or a resize |
| One at a time | opening another closes the first at once; a slow answer for a replaced or closed request is dropped |

Generic and opt-in (Rule 9): any module renders a `data-menu-open` trigger and an `actions` fragment of `.be-menu` items; the look is `components/_menu.scss` (css-backend.md). The page request of the `actions` URL (no fetch header) stays MODAL-PAGE-001: 303 to the list. Without JavaScript the ⋮ does nothing — as before (a `type="button"`); the actions are reachable through the row's window / the list's own controls.

Still a dialog (not a menu, owner to decide): module-vat's `TaxCodeController` `actions` (the rates inside). module-contact's `ContactController` `actions` is gone since ui-patterns K3 (2026-12-08): the row's pencil opens the contact dialog, the addresses are cards in it (contact.md). The Drive's ⋮ (module-dms, folders and documents) is a menu too since 2026-10-22 — its `data-modal` path stays for the preview pane's buttons only (documents.md).

## CSRF — synchronizer token pattern

| Step | Detail |
|---|---|
| Generation | `CsrfService` generates token, stored in session (per-session, not per-request) |
| Backend layout | rendered as `<meta name="csrf-token" content="...">` |
| Forms | also rendered as hidden `<input name="csrf_token">` |
| Client read | `core.js` (`_Z77.core.fetch`) reads the meta tag once at init |
| Transport | sends `X-CSRF-Token` header on every POST |
| Validation | `AccessGuard` validates centrally for every Fetch-mode POST (header only); a page-mode POST through `#[Csrf]` or in-action ([`security.md`](security.md)) |

## CSRF — entity-scoped token (destructive actions)

For destructive operations (delete), an additional entity-scoped token is used alongside the global CSRF token. It is bound to a specific entity type and ID — a token for `navigation:202` cannot be used for `navigation:203`.

```php
// Generation (in confirm-delete GET action)
$token = $csrfService->generateEntityToken('navigation', $id);

// Validation (in remove POST action)
$valid = $csrfService->validateEntityToken($body['entity_csrf'], 'navigation', $id);
```

Implementation: `hash_hmac('sha256', "{$context}:{$id}", $sessionCsrfToken)` — stateless, no extra session entries.

**Confirm-delete flow:**

```text
GET  /backend/content/navigation/confirm-delete?id=202
     → server generates entityToken for navigation:202
     → returns HTML partial (confirmation dialog with entityToken in hidden field)
     → core.js html-handler injects partial into popup, shows it

POST /backend/content/navigation/remove  { id: 202, entity_csrf: '...' }
     → server regenerates hash_hmac for navigation:202
     → hash_equals → valid → execute delete → return commands
```

**Edit flow (same pattern):**

```text
GET  /backend/content/navigation/edit?id=202
     → server generates entityToken for navigation:202
     → returns HTML partial (edit form with empty data-fetch-post, entityToken hidden)
     → core.js html-handler injects into popup, wires data-fetch-post with fallback URL = GET URL

POST /backend/content/navigation/edit?id=202  { entity_csrf, name, url, ... }
     → server validates entityToken for navigation:202
     → BodyCleaner → mapFromArray → validator
     → on success: update-fields + close-modal + scroll-to commands
     → on validation error: re-renders the form (validator errors visible in fields)
```

**Add flow (symmetric):**

```text
GET  /backend/content/navigation/add
     → server renders empty edit form (isNew=true, no CSRF token)
     → core.js html-handler injects into popup, fallback POST URL = /backend/content/navigation/add

POST /backend/content/navigation/add  { name, url, ... }
     → BodyCleaner → mapFromArray → validator
     → on success: FileEntityManager assigns id → reload + close-modal
```

## script loading — defer, no init.js

```html
<script src="/assets/shared/js/core.js"           defer></script>
<script src="/assets/backend/js/appearance.js"    defer></script>
<script src="/assets/backend/js/system/cache.js"  defer></script>
```

`defer` guarantees:
- Parallel download (no render blocking)
- Execution after full DOM parse
- Order within the page is preserved (so `core.js` always initialises before any module extends it)

No `init.js`, no `DOMContentLoaded` wrapper required.

## lazy-loaded action scripts

For action-scoped behaviour that's only needed when a specific modal opens (e.g. the ref-toggle in the navigation edit form), controllers emit a `load-script` command with the asset path:

```php
$response->addCommand('load-script', [
    'src'   => $this->layoutManager->resolveJsPath('navigation/edit', self::NAMESPACE),
    'init'  => 'navigation-edit',
    'scope' => '[data-z77-popup-body]',
]);
```

`LayoutManager::resolveJsPath()` returns a versioned web path without registering the asset in `$jsFooter` (the fetch skeleton doesn't render those anyway).

The script registers its initialiser:

```javascript
_Z77.scriptInit['navigation-edit'] = function (scope) {
    // scope = scopeEl from the command (e.g. the popup body)
    // run any DOM-binding for this specific modal here
};
```

The address must be of the page's own origin AND below the asset tree (`/<assetDir>/…/*.js`, what `resolveJsPath()` returns — core.js reads the root from its own `<script src>`, fallback `/assets/`); anything else is refused with `js.scriptLoadError` (JS-LOADSCRIPT-PATH-001, Rule 7). First `load-script` call appends the `<script>` to `<head>` and runs `init` on load. Subsequent calls skip the network and re-run `init` against the new scope (every popup-open gets a fresh init).

## JS architecture (single module + lazy scripts)

| File | Content | Loaded |
|---|---|---|
| `core.js` (shared) | fetch + CSRF + flash/message channels + popup + field validation + check-url binding + envelope/command dispatch + `data-fetch-*` wiring + default commands incl. `load-script` | every module |
| `appearance.js`, `system/cache.js` (backend) | small, action-aware behaviours always loaded with the backend layout | backend module |
| `{module}/{controller}/{action}.js` | per-action behaviour, **lazy-loaded** via `load-script` command, registers `_Z77.scriptInit[name]` | on demand, deduplicated by src |

## controller declares scripts via layoutConfig

Scripts that should be present on every page of a module are declared via `layoutConfig` (config pattern), not via a `$scripts` property. `LayoutManager` reads the config and renders `<script defer>` tags in the order they appear. `core.js` is always declared first (so action scripts and module extensions can find `_Z77.core.fetch.registerEnvelopeHandler` etc. when they execute).

Action-scoped scripts skip layoutConfig entirely — they ride in via `load-script`.

## FetchCommunicator (core.js)

```javascript
_Z77.core.fetch.post('/backend/system/system/clear-cache', data)
_Z77.core.fetch.get('/backend/system/system/status')

// Extension points (used by modules to opt into custom envelope/command handling):
_Z77.core.fetch.registerEnvelopeHandler('html', function (html, _env, sourceUrl) { ... });
_Z77.core.fetch.registerCommand('my-custom-command', function (p) { ... });
```

Internal behavior:
- Reads `<meta name="csrf-token">` once at init.
- Sends `X-CSRF-Token` header on POST.
- For `text/html` responses: extracts embedded `[data-z77-envelope]` JSON block, runs the `html`-handler (popup.show), then dispatches the envelope (so the order is: HTML lands in popup → flashes/messages/commands fire, including `load-script` whose `scope` selector then resolves against the just-mounted popup body).
- For `application/json` responses: dispatches every envelope key through its registered handler.
- An error status with an HTML body (a proxy's 502, a fatal) never becomes popup or window content: `fetch.unusable(r)` turns it into ONE error message with the status (`js.requestFailed`); a JSON body with an error status is dispatched as an envelope as always.
- Defaults: envelope handlers (`flashes`, `messages`, `redirect`, `commands`, `html`, `fields` — marks inside the window the request came from, else the document), commands (`replace-html`, `remove-element`, `insert-html`, `update-text`, `update-html`, `set-value`, `focus`, `add-row`, `update-fields`, `scroll-to`, `reload`, `stop-live`, `post-message`, `set-class`, `load-script`, `close-modal`, `close-window`, `open-window`, `refresh-region`, `refresh-window`).
- A failed load falls back to a page load only through `_Z77.core.fetch.navigateFallback(url)` (http(s) or relative, else the error message — FETCH-NAV-001); the `redirect` handler applies the same check.
- Busy guard: `_Z77.core.busy.guard(owner, control, send)` — what `wire()` and the window forms use; a module script that sends from a form of its own uses it too.
- Modules opt in to more via the two `register*` methods.

## field validation flow (opt-in via data-check-url)

| Step | Detail |
|---|---|
| Trigger | `blur` event on form field |
| Request | POST to `data-check-url` (one endpoint per form) |
| Server | `FetchResponse` with `setField()` on error, empty body on success |
| Client | `_Z77.core.fields.clear` preemptively, `mark` on error response via the `fields`-envelope handler |
| Wiring | bound in `core.js` on `DOMContentLoaded` for the initial document and on every `popup.show()` for popup-injected forms |

## use cases

```text
[1] Simple action (clear-cache, debug-toggle)
User clicks button
→ JS: fetchCommunicator.post(url)
→ Server: MessageService->pushFlash + $this->fetch()->setStatus('success')
→ JS: render flashes[] via flash.show, no reload

[2] Field validation (blur)
User leaves field
→ JS: fetchCommunicator.post('/validate', {field: 'email', value: '...'})
→ Server: FetchResponse status=validation, fields={email: {valid: false, message: '...'}}
→ JS: mark field red, show inline message

[3] Form save
User submits
→ JS: fetchCommunicator.post(url, formData)
→ Server: validate all fields → FetchResponse
→ JS: on error mark fields / on success show flash + optional redirect
```

## rules

- When a page part has to follow something running on the server → MUST use `data-fetch-live` and answer with commands; MUST NOT hand-roll a `setInterval` in a module script. MUST render the attribute only while there is something to watch, and MUST end it (a fragment without it, or `stop-live`) when the thing is done. A list that follows ARRIVALS (rows a job adds at any time) has something to watch as long as it is shown: it renders the attribute always, answers 204 against a cheap fingerprint, and MUST end with `stop-live` after a bound without change — a change reloads the part, whose fresh listener starts the bound again (first user: the Kreditorenjournal, creditor.md CREDITOR-LIVE-ALWAYS-001, owner 2026-11-16).
- When answering a live listener → MUST answer `noContent()` when nothing changed and MUST NOT put `html` into the envelope (it would open a popup at every tick); the HTML goes into a command. A session-bound or user-specific listener MUST NOT stand on a page the `PageCache` stores.
- When returning data from a Fetch endpoint → MUST construct a `FetchResponse` envelope; MUST NOT return raw `JsonResponse` from controllers
- When a Fetch endpoint has nothing to deliver (data unchanged / up to date) → MUST return `$this->noContent()` (HTTP 204); MUST NOT signal errors with 204 and MUST NOT set status codes via raw `http_response_code()`
- When validating CSRF for Fetch requests → MUST happen in `AccessGuard`; controllers MUST NOT validate CSRF themselves
- When declaring controller-specific JS → MUST use `layoutConfig` (config pattern); MUST NOT use a `$scripts` property
- When implementing field validation → MUST POST to a dedicated endpoint per form via `data-check-url` on the form; MUST NOT reuse the save endpoint
- When rendering a form template that should support inline error display → MUST wrap fields in an element marked `data-z77-field-wrapper` (backend uses `.be-form__field` for styling), MUST set `aria-invalid="true"/"false"` on the input, and MUST emit `<small data-z77-field-error>` from `$validator` on render (backend adds `.be-form__field-error` for styling)
- When a controller's checkField action is hit → MUST validate exactly the requested field via `Validator::isValid([$field])`; MUST return an empty `FetchResponse` on success (no message, no commands)
- When issuing a delete action → MUST use a confirm-delete GET endpoint that returns an HTML partial with an entity-scoped CSRF token; MUST NOT use client-side `confirm()`
- When a controller action returns `HtmlResponse` in fetch mode (e.g. confirm-delete partial) → MUST call `$this->layoutManager->addPartials(action, controller, namespace)` after `$this->html()` — `initialize()` skips auto-template-loading in fetch mode; an action that leaves `main` EMPTY gets its page's `main` after the action (the fragment pin = the list, else `{action}.tpl.php` — `LayoutManager::completeFetchMain()`, LISTING-FETCH-001), so a dialog that forgets its partial answers the list, not nothing
- When a list is a fetch region → its `listAction()` MUST NOT add a partial for the fetch case; the kernel fills the empty `main` with the list (LISTING-FETCH-001). Only an action whose page holds MORE than the list (the journal: capture form + list) puts the list alone into `main` itself
- When using entity-scoped CSRF → MUST validate via `CsrfService::validateEntityToken()`; MUST NOT skip validation on the remove endpoint
- When controller needs to update a specific DOM element after save → MUST use `addCommand('replace-html', ...)` with a rendered partial; MUST NOT instruct JS to `location.reload()` unless structure change makes targeted update impractical
- When controller-specific JS calls the server → MUST use `_Z77.core.fetch.post()` / `.get()`; MUST NOT define a local `fetch` wrapper
- When a window's content depends on a value the user changes in it (a date, a filter) → MUST make that value a GET `form[data-window-form]` (`="change"` to follow every change) whose action re-renders the whole window; MUST NOT write a module script, a `data-fetch-region` swap or a POST for it (WIN-GETFORM-001)
- When a journal (or any batch) is posted after a last look → MUST render that look as the shared `Z77\Shared` `partials/postConfirm` window — the controller hands in the errors or the summary as strings, the partial draws errors only / empty / summary + «Jetzt buchen»; MUST NOT build a second confirm layout per module (Rule 9, owner decision E16)
- When a form answers into a new tab (`target="_blank"` — a PDF, a print) and the page it was sent from would be stale afterwards → MUST add `data-submit-navigate="<url>"` on the form and keep a plain link onwards for the case without script; MUST NOT reload or redirect the origin from a per-module script, and MUST NOT let the navigation decide anything — the server acts on the POST alone (Rule 7, SUBMIT-NAV-001)
- When a page offers a copy-to-clipboard control → MUST use `data-copy="<selector>"` on the trigger; MUST NOT wire `navigator.clipboard` in a per-module script or an inline `<script>` (COPY-001)
- When a form or trigger sends a request → MUST go through the busy guard (`data-fetch-post`, `data-fetch-get`, window forms do it; a module script calls `_Z77.core.busy.guard()`); MUST NOT rely on it on the server side — a request can be repeated by hand, the server keeps its own checks (Rule 7, FETCH-BUSY-001)
- When a request goes to the server on a user's action → MUST show the shared pending state (core.js does it for every path above; a module script uses `busy.guard()` or `pending.start()`); MUST NOT build a spinner, a «Wird gesendet …» text, a disabled-on-submit or a loading overlay of its own (PENDING-001)
- When a link or form answers with a FILE in the same tab (a download, no new tab) → MUST carry `data-no-pending` (or `download` on a link); MUST NOT leave it to the 15 s release (PENDING-001)
- When a template needs a small behaviour on click or focus (print, select a field's text) → MUST use a delegated data trigger (`data-print`, `data-select-on-focus`, `data-copy`); MUST NOT write an inline handler (`onclick="…"`) — a CSP limited to the own origin blocks it (Rule 7)
- When an action renders a dialog (edit, add, confirm*, an actions hub) → MUST add its partial to `main` after `html()` and nothing else; MUST NOT build a page template for it or catch the page case per controller — the page request is answered once, generically, with 303 to the controller's `list` (MODAL-PAGE-001)
- When a list row offers its actions behind a ⋮ → MUST render the trigger as `<button type="button" … aria-haspopup="menu" aria-expanded="false" data-menu-open="<…/actions?…>">` and let the `actions` action render ONLY the `.be-menu` items (`role="menu"` / `menuitem`); MUST NOT open a dialog of buttons for it (no `be-modal__header`, no `partials/modalActions`, no «Schliessen») and MUST NOT wire the menu per module (MENU-001, owner 2026-10-22). A hub that holds MORE than actions (VAT rates) is a dialog until the owner moves that content
- When an inline status field (e.g. `active`) is toggled directly from a list row → MUST use `data-fetch-toggle="/url"` on the checkbox (server-authoritative: POST persists and returns a `set-class` command for the row; the checkbox reverts on a non-success response); the endpoint is `#[Fetch, HttpMethod('POST')]`, relies on the global CSRF header, and MUST NOT require an entity-scoped token (non-destructive). MUST NOT wire the change handler in a per-controller JS file.
- When closing a popup → MUST be a deliberate discard: the × top right of the dialog (`[data-popup-close]`; since the ADR-049 addendum 2026-12-08 no «Schliessen» in the action row — a short confirm's «Abbrechen» / «Nein» is a `[data-popup-close]` too) or the ESC key (both accepted, POPUP-ESC-001); a window or dialog whose save form is dirty (`form[data-dirty]`) asks «Ungespeicherte Änderungen verwerfen?» first — only after a real change, a new record too; untouched it closes at once; a short confirm never asks (owner 2026-12-08, backend-screen.md §4 — built for windows and, since 2026-12-09, the shared popup: `popup.close()` and its Esc ask the SAME question through `dirty.confirmDiscard()`; every save form opting in is the rollout in `## pending`). MUST NOT build a question of its own per screen (`data-window-confirm-close` only for a question the controller itself wants, ADR-047 addendum 2026-12-08); a backdrop click does NOT close it (POPUP-CLOSE-001) and MUST NOT be relied on as a discard path (it discarded edits on a stray click or a text-selection drag onto the backdrop)
- When script adds a layer that must be usable ABOVE an open modal `<dialog>` (a window, a context menu) → MUST append it INSIDE that dialog, never to `<body>` — a modal dialog is in the top layer and makes everything outside itself inert; MUST let the dialog's `close` take the layer's content along and MUST let the layer, not the dialog, answer Esc while it is open (WIN-002, `_Z77.core.windows`; MENU-001, `_Z77.core.menu`) — harness `tests/core-js-windows-browser.mjs`. A further MODAL dialog is not such a layer: `showModal()` puts it into the top layer itself, it stands beside the first dialog in `<body>` (the popup stack, next rule)
- When a popup is asked for while the popup in use is covered by a window (the popup stack, [ADR-047 addendum 2026-12-30](../02-decisions/adr-047-controller-led-windows.md); **built 2026-12-30, the DMS scripts and the page editor's bare page included**, what is still open: POPUP-STACK-001) → the kernel MUST open a second modal dialog on top and MUST leave the popup below untouched (content, form values, dirty state, its window); without a window over the popup it MUST write into the popup as before. `popup.show`, `popup.close`, × / `[data-popup-close]`, `close-modal` without a window context, the unsaved-changes question, the «?» and a command's `[data-z77-popup-body]` act on the TOPMOST dialog; Esc closes one layer per press, the topmost (second dialog, then the window, then the popup below — each asks when dirty); a second dialog without its own help shows the page's help; it looks like the first and is removed when it closes. A module script MUST NOT take the first `[data-z77-popup]` of the document as «the popup» — it asks the kernel for the topmost one (`_Z77.core.popup.root()`; a selector that names the body: `popup.find()`); a window over a popup MUST NOT answer HTML without `data-window` to re-render the popup below (that answer opens above the window) — it answers commands for the origin. No fixed upper limit: a window over the second dialog that asks for a popup opens a third (owner 2026-12-30). Harness: `tests/core-js-windows-browser.mjs` section 17
- When core.js navigates to an address it did not build itself (an envelope's `redirect`, a fetch region's or a window's address after a failed load) → MUST check it with `_httpUrl()` — http(s), absolute or relative — and show `js.requestFailed` instead of navigating otherwise (`_Z77.core.fetch.navigateFallback()` for a failed load); MUST NOT assign `window.location` from such an address unchecked (FETCH-NAV-001, Rule 7).
- When framework JS sends a request (`_Z77.core.fetch.post/postForm/get`, the region, window, menu and live loaders) → it goes `mode: 'same-origin'`: the browser refuses a foreign address before anything (form data, the CSRF header) is sent, and no foreign answer is read as markup or an envelope. `_Z77.core.fetch.*` is same-origin only; a project that needs a foreign API MUST use its own `fetch()` without the CSRF token and MUST NOT feed its answer into the envelope machinery (JS-SAME-ORIGIN-001, Rule 7).
- When core.js reads an embedded envelope from an HTML answer → MUST take only the block at the very end (`<script type="application/json" data-z77-envelope>` + `[^<]*` + `</script>` + whitespace + end); MUST NOT accept an envelope-shaped block elsewhere in the markup — fragment content could otherwise shadow or forge the server's commands. The server keeps it possible: `HtmlResponse` appends the block last, its JSON hex-escapes `<` (JS-ENVELOPE-TAIL-001).

- When an upload goes to an image target (an image type with a largest size or a JPEG format) → MUST hand the component an `ImageHint` — `UploadPolicy::$image` for a fixed target, `data-upload-image="<?= e($hint->attribute()) ?>"` on each target `<option>` for a target the person chooses; MUST NOT write the JSON by hand or read the picture in a module script; the endpoint MUST re-read the picture and decide (mark or refuse) — the browser's warning is a courtesy (Rule 7, UPLOAD-IMAGE-001)

## see also

- [`messages.md`](messages.md) — `MessageService` is the single source of truth for both feedback channels; `flashes[]` and `messages[]` envelope slots are drained by `$this->fetch()`
- [`login.md`](login.md) — `AccessGuard` is the same pipeline service that enforces auth + CSRF
- [`view-layer.md`](view-layer.md) — `html-fetch-skeleton` for Fetch-mode rendering

## known issues

- **POPUP-STACK-001** — **fixed 2026-12-30: the kernel (stage 1), the DMS scripts (stage 2), the bare page (stage 3)** (plan [`../03-development/popup-stack-bauplan.md`](../03-development/popup-stack-bauplan.md), [ADR-047 addendum 2026-12-30](../02-decisions/adr-047-controller-led-windows.md), the rule in `## rules`). **Before:** `popup.show()` wrote every HTML answer that is not window content into the ONE `[data-z77-popup-body]`; since WIN-002 a window opened from a popup stands INSIDE that dialog and makes its content inert, so an answer that asked for a popup while such a window stood replaced the popup's form under the window, without the unsaved-changes question, and the new content was covered and inert. First seen: a content form (popup) → media picker (window) → «Bild anpassen» / «Video zuordnen» (popup). Reproduced in Chrome with trusted input: section 17 of `tests/core-js-windows-browser.mjs`, 26 checks red against the code before. **Built:** when a window stands over the popup in use, `core.js` opens a further modal dialog on top (`[data-z77-popup-level]`, the frame and corner controls cloned node by node, removed after its `close`); show, close, ×, Esc, the dirty question, `close-modal`, `load-script` / `bind-upload` on `[data-z77-popup-body]`, field errors, «?» and `data-popup-refresh` act on the topmost dialog. Without such a window the path is the old one. Group `js` green 2026-12-30. No window over a popup relied on the old replacement (audit: plan §4.4). **Stage 2 (DMS):** `_Z77.dms.collect` waits for `popup.root()`, `video-assign.js` closes and reads its own dialog only ([`documents.md`](documents.md)); section 18 of the same harness runs the picker over a form with the real DMS scripts and templates. Stage 1 is deployed only together with stage 2. **Stage 3 (the bare page):** its popup root is a `<main>`, i.e. the page itself. It counts as covered when a window stands in the `<body>` layer; the further dialog is copied from a closed `<dialog data-z77-popup-pattern>` after the page body. Both backend skeletons render that dialog from one partial (`partials/popupDialog`). A page with a non-dialog root and no pattern keeps the old behaviour (the answer replaces the page body). Section 19 of the harness: the real `content-edit.js`, bare skeleton and `slot.js` in an iframe, 19 checks red before. What is open in the page editor: [`content.md`](content.md) CE-SLOT-ESC-001. **Still open:** (1) **a late answer without a window context means the popup in FRONT**, for HTML and for `close-modal`: when its own dialog was closed meanwhile it replaces or closes another form. An answer that can arrive late over a form MUST NOT use either; the DMS dialogs above a picker load and close by their own content since 2026-12-30 ([`documents.md`](documents.md)). Left: the Drive's own forms (a slow re-rendered «Bearbeiten», the `close-modal` of a pane refresh) can still hit another Drive form opened meanwhile; (2) the whole flow with a real backend has not been seen by hand (plan §7).
- **UPLOAD-RUN-001** — (a)–(d) fixed 2026-12-30 (plan [`../03-development/popup-stack-bauplan.md`](../03-development/popup-stack-bauplan.md) stages 4 and 5). Don't read `this.items` for the outcome of a run: it lists every row of the open form; `this.run` holds the rows of the current one, and `_settled()` is the one notion of an ended file. (a) The bar added a cancelled row's bytes only as far as they were sent while the text counted the row — «2 von 2» with the bar short of the end; now a settled file counts full. (b) A run that stored nothing new said so only in a success flash «0 Dateien hochgeladen»; now a lasting line beside the bar does («Nichts Neues hochgeladen: 1 schon vorhanden, 1 abgebrochen»; «1 hochgeladen, 1 abgebrochen» beside the usual flash when something was stored), and no flash — except where nobody can see the line (the `cell` window was closed): then an info flash carries it. No line after a plain success or when all others were refused: flash and rows say it. (c) One refused file made every later run in the same open `drop` form (media picker, Drive, video window) drop its commands — no «Bild anpassen», no automatic choice; now only a refusal of the SAME run does. Consequence: in the Drive a clean run after a refused one closes the dialog, the old refused row with it. The `cell` shape empties its rows per run and never had (c). Also: a run of refused files alone left the form `is-busy` (dimmed zone, the `cell` button stuck on its count). Tested in a browser: `tests/upload-run-browser.mjs` (15 of 21 checks red before); the real picker and Drive not (plan §7, rows 11–13). (d) fixed (stage 5, owner 2026-12-30): a `duplicate` answer's commands are kept and run at the end of the run like a success's, and an optional `data.reason` (text) stands under its row when the file that is there cannot be used. Don't assume a duplicate answer carries commands: only the media picker bound to a folder sends them ([`documents.md`](documents.md)); the Drive answers `duplicate {name}` as before. Browser: `tests/upload-run-browser.mjs` D.
- **UPLOAD-CANCEL-001** — fixed 2026-12-31 (found by reading 2026-12-30). A cancelled file is never sent (again), its row stays «abgebrochen» and the run counts it so. Three waits had the gap: (a) «wird vorbereitet» (a field provider, `data-upload-extra`: the Drive's poster frame) — the file went out when the provider was through; now a cancel frees the place in the queue at once and the provider's answer is dropped (the provider itself is not stopped, it has no signal: the Drive's frees its decoder after 10 s at the latest); (b) the question «Überschreiben?» — it stayed on the cancelled row and its «Ja» sent the file; now it goes with the cancel; (c) a module's transport that answers in spite of its abort signal turned the row to «hochgeladen»; its answer and commands are now dropped. Without the gap before: a file that waits for its turn, one whose picture is still read (`inspect()`). Don't assume a cancel takes back what the server has already stored: a file whose last byte is sent may be there. Browser: `tests/upload-run-browser.mjs` E.
- **UPLOAD-EXTRA-TEXT-001** — open, low (found 2026-12-31 by the harness of UPLOAD-CANCEL-001). Don't let a field provider answer a string: `transmit()` calls `FormData.append(name, value, undefined)`, which a browser refuses for a string, and the row hangs at «wird vorbereitet». The comment at `provider()` promises strings; the only provider (`dms-poster`) answers a Blob. Fix: the third argument only for a Blob.
- **UPLOAD-IMAGE-001** — built 2026-12-28 (owner, image tool board «Bildwerkzeug im Drive», bauplan §2 / §10 / §15 Q1–Q2; first user the Drive in stage 5). Don't assume the component sends a picture at once when its target has an image hint. **`ImageHint` (`width` / `height` = the image type's largest size, `opaque` = JPEG) travels as `data-upload-image`**, from `UploadPolicy::$image` or a selected target `<option>` (wins; read per drop, so a changed folder counts). Each chosen file's row WAITS («wartet», state `checking`, pending for the run) while `upload.js` reads its HEADER (first 512 KB, no decoding): size in display orientation (JPEG frame header, EXIF orientation 5–8 swaps it), alpha channel from the PNG colour type / `tRNS` and WebP `VP8X` / `VP8L` — the same reading as `z77/imaging` `Internal\Container`. **Smaller in either direction** → the row's existing message line in the warning colour (`__message--warn`, `--z77-up-warn` → `--be-warn`) «2000 px, verlangt 3300 px» (both sizes asked: «2000 × 1500 px, verlangt 1100 × 1600 px»), the file is still sent; the status words stay the component's. **An alpha channel into an `opaque` target** with the form's `[data-upload-image-adjust]` switch off → decoded with `createImageBitmap(file)` (the Blob itself, no `blob:` URL, so `img-src 'self'` holds) and scanned in 512 px tiles for a pixel with alpha below 254 (`Probe::isTransparent()`'s rule, so an alpha channel opaque everywhere is not refused); one found → not sent, «nicht gespeichert», message «Bild hat Transparenz, der Bildtyp verlangt JPG.» + «Mit «{switch label}» PNG oder WebP wählen.» (the second sentence only when the form has the switch). **Fails open:** another format, a header past 512 KB, a broken file, a picture above 50 MP or no `createImageBitmap` → sent unwarned, the endpoint decides. **The server side is the consumer's:** the kernel policy does not re-check size or alpha (`check()` is unchanged) — the Drive's endpoint re-reads with `Probe` and sets «Kleiner als Bildtyp» / refuses (stage 5). WebP EXIF orientation is not read (rare; the browser ignores it too). Verified: `tests/upload-component.php` (contract, source), `tests/core-js-windows-browser.mjs` part 16 (headless Chrome: warning, colour, refusal, opaque alpha, PDF, switch, no hint) — **not run yet**, owner's decision.
- **UPLOAD-ORDER-001** — open, low (found 2026-12-19, older than that day's changes). Don't assume the list behind an upload shows the last file: the files upload in parallel, `upload.js` keeps their `commands` in the order the ANSWERS ARRIVE and runs them at the end of the run, so when two answers overtake each other the last `replace-html` can be an older state — the list misses one or two entries until a reload; nothing is lost on the server. Seen as a rare red in `tests/core-js-windows-browser.mjs` («the run finishes in the open window», 2 of 31 runs). Fix: fetch the list once after the run, or keep only the answer of the newest request per target.
- **DIRTY-NEW-001** — fixed 2026-12-08 (owner: «neuer Auftrag, gleich × — er fragt "Ungespeicherte Änderungen verwerfen", dabei habe ich nichts geändert»). **An untouched new record asked before closing.** The order, invoice and newsletter forms rendered `data-dirty="dirty"` for a new record (the newsletter: for an answer with errors), and core.js kept that start STICKY — never compared, so × always asked and the save always called. Owner decision the same day: a new record compares like an existing one — untouched it closes quietly, a typed change asks, an answer with errors still asks (its `_dirty_base` is the hash of the empty load, the entered values differ from it); accepted side effect: «Erstellen» of an untouched new form is quiet until something is entered. Fix: the three forms render `clean`; the sticky start is GONE from core.js (no user left); the newsletter form got `_dirty_base` (its controller echoes the posted value like the order's). Second fault found on the way: the newsletter's block editor (`content/editor.js`) writes the hidden `blocks` JSON only after the form was tracked (`load-script`), so the base held an empty `blocks` — the first event in the form (a click on the tab «Empfänger») made it dirty; `editor.js` now calls `_Z77.core.dirty.settle(form)` after its first write (a base carried through `_dirty_base` stays). Verified: the demo (order-concept, served `core.min.js` of this tree through DevTools) before / after — new order and new invoice × at once: question before, none after; typed into «Betreff»: question before and after; typed and deleted again: no question; existing order × at once: none before and after. The block editor in headless Chrome against a static page (old: tab switch → dirty; new: clean, typed dirty, set back clean, a carried base stays dirty). **The newsletter window not seen live** (no newsletter in the demo); no harness run yet.
- **FETCH-LIVE-TOGGLE-001** — resolved 2026-11-17 (owner, live on z77.ch: Kreditorenjournal, «Jetzt erkennen» in an invoice window — the window closed, the row showed «in Arbeit …», the job recognised the invoice, but the row stayed «in Arbeit …» until F5). **A switch that saves itself counted as unsaved work for the rest of the page.** The «at work» check (core.js «live listener», `_changedField()`) compares every field with its LOADED value; a `data-fetch-toggle` switch (the journal's «KI-Erkennung» in the toolbar) is stored by its flip but kept its page-load `defaultChecked`, so once flipped it read as «a field changed» until the next page load — and every move of every live listener on that page (`refresh-region`, `refresh-window`, `reload`, a redirect) was held for ever. The listener itself kept asking and the server answered `refresh-region` every 15 s; nothing was lost on the server side. (The cause is read from the code: on that page the toolbar switch is the one field that stays changed after a window closes — that it was flipped in that page session fits the report, not confirmed by the owner.) Fix: a stored toggle takes its new state as its loaded one (`el.defaultChecked = el.checked` after a `success` envelope; a refused one goes back as before); the backend's font slider (`appearance.js`, saved on `change`) moves its `defaultValue` the same way. A control of that kind built elsewhere (saved at once, no form) must do the same, or it holds every live listener. `tests/core-js.mjs` L46–L48 (source and min; the old min fails L46/L47). **Not verified in a browser.**
- **FETCH-LIVE-001** (built 2026-11-01; first consumer: a member dashboard's progress display, its display seen working by the owner on a real installation the same day. Not tested: the idle sign-out while watching). `reload` and a redirect in a listener's answer wait while someone is at work (owner 2026-11-02): unsaved changes in a `form[data-dirty]`, a field changed from its loaded value, an open `<dialog>`; the rest of the answer runs at once, a look every 2 s moves the page when the work is done. Since 2026-11-15 (owner, the creditor journal's list that updates itself while the job recognises — creditor.md CREDITOR-RECOG-PROGRESS-001) `refresh-region` and `refresh-window` are held the same way: a region swapped under a ticked checkbox or a half-typed search would lose them; the held moves are kept per listener URL (two listeners — a list and a window — no longer overwrite each other's), and `refresh-window` without `window` reloads the window the answer came from (`tests/core-js.mjs` L43–L45; marker `reload refresh-region refresh-window`). A select counts as changed only against what the browser selects by itself: the last `selected` option, else in a one-row single select the first enabled option, in a list (`size` > 1) or a `multiple` select nothing but the `selected` ones. Comparing every option with its attribute held the reload for ever on any page with an untouched select without `selected`, also one in a closed `<dialog>` (fixed 2026-11-03, reported from a client installation: a finished job stayed at its last percentage, the server answered `reload` every 10 s; `tests/core-js.mjs` L38.x on source and min, the fields also checked in Edge). The same fault in a value the browser cleans up on load (a range without `value`, a color without `value` or in capitals, a number or date it cannot read): the attribute is cleaned up the same way on a copy before the two count as different. Nothing in a closed `<dialog>` counts, neither a changed field nor unsaved changes in a tracked form: closing one is a deliberate discard (owner 2026-11-03), so what was typed there is gone with the reload. A field a script set after loading still counts as changed — except a control that saves itself, which takes its stored state as its loaded one (FETCH-LIVE-TOGGLE-001: `data-fetch-toggle`, the backend's font slider). Still prefer `replace-html` on the part that changed: the waiting page shows the old state, and a rich editor that is neither a tracked form nor a field is not seen. Its questions do not count as activity (owner decision 2026-11-01): `core.js` sends `X-Z77-Live: 1`, `Request::isLiveRequest()` reads it, and `MemberAuth::create()` then leaves the member's idle clock alone, so a visible tab does not keep a member signed in (`tests/member-idle-clock.php`). The backend did count it until 2026-12-11 — a poll rolled its «last seen» — and now leaves it alone in `AuthService::withinSessionClocks()` the same way (`tests/backend-remember-device.php` D3b). The price: whoever only watches is signed out after `IDLE_SECONDS` (2 h) even while the job runs, and the listener then ends silently. Don't assume this covers a remembered device: with an «angemeldet bleiben» key the question resumes the session as any request does, which is what that member chose. Don't assume either: with a backend session that has expired, one question goes through `AccessGuard::buildRedirect()`, which stores the listener's URL as `access.origin`; a login directly after that returns to this URL until the next page request overwrites it.
- **FETCH-NAV-001** — resolved 2026-12-11 (security verification, SEC-JS-SINK-001 in [`security.md`](security.md)). Don't assume core.js navigates only to addresses the server meant: an envelope's `redirect` and two navigation fallbacks assigned `window.location.href` unchecked — a `javascript:` URL there runs script in the page's origin. The redirect handler checks its URL with `_httpUrl(url, base)` (http(s), absolute or relative; scheme read against a fixed base) since 2026-12-11 and shows `js.requestFailed` otherwise; `load-script` takes a script from the page's own origin only. The same day (owner decision) the two fallbacks followed: a fetch region outside a window whose load fails or whose answer lacks the region (`_Z77.core.region`), and a window whose load fails (`_Z77.core.windows.open()` — its address comes from `data-window-open`, a form or the `open-window` command) now navigate through `_Z77.core.fetch.navigateFallback(url)`, the same check: http(s) or relative navigates, any other scheme stays on the page with the error message. Verified: `tests/core-js.mjs` U1–U6 (redirect, load-script) and U7–U11 (the fallbacks), against `core.js` AND `core.min.js` (not run for U7–U11).
- **MENU-001** — built 2026-10-22 (owner decision the same day). The row ⋮ opened the shared dialog «Aktionen — «…»» with header, action row («Schliessen»), × and full screen around 2–7 buttons; it is now a context menu at the ⋮ (`data-menu-open`, `_Z77.core.menu`, «context menu» above). Converted: the ten pure action hubs — module-backend Content (Content, MetaData, Navigation, NavigationAlias, Translation ui + slug), Service (Backup, EmailSettings, Job), System (BackendUser), module-financial FiscalYear — and the Drive's ⋮ (module-dms, folder tree + document list: items, the «Aktiv» switch row, the delivery hints as notes). Placement «eher unten rechts» (owner 2026-10-22, second word of the day). Controllers unchanged. Don't assume a scrolled list moves the menu along — it closes on a scroll outside it (fixed box, by choice: simpler than following every scroll container, and a menu that slides away from its row is worse). Don't assume the windows' «click outside closes a chooser» (`data-window-dismiss`) knows the menu: a ⋮ menu inside a chooser window would close that window on an item click — no chooser has a ⋮ today. Verified: `tests/core-js.mjs` M1–M15 against `core.js` AND the hand-patched `core.min.js`, `tests/form-actions.php` (the hub / trigger lint), `tests/js-min-markers.php` (`data-menu-open`, `data-z77-menu`). **Not verified in a browser.**
- **MODAL-PAGE-001** — found 2026-10-12, **resolved 2026-10-13** (review H1, owner go). Every dialog action (edit, add, confirm*, the ⋮ hubs) opened as a PAGE (no fetch header — a direct URL, a reload, a bookmark) ended in HTTP 500, on every screen: fragment layouts pin `body.main` to the list template for EVERY action, so the dialog's partial was appended to a list rendered without its variables (`count(null)`); a non-fragment controller has no `{action}Action.tpl.php` (`Partial 'editAction' not found`). **Fix, once, in the kernel:** `LayoutManager::hasPage()` answers after the action whether `main` holds a page of THIS action — false when no config set `main` and the action template is missing, or when a pin is still first in `main` and the action only appended to it (an action that called `removeSection('main')` built its own page and stays one; the list, and the mandator form that keeps its pin alone, stay pages). `AbstractBaseController::run()` asks it for every `HtmlResponse` and answers **303 to the controller's `list`** (`dialogPageFallback()`: only when the requested path's last segment names the action; the target is `list` of the RESOLVED route — language prefix when the URL carried one, module, group, controller — never the raw path, and it passes `LocalPath::isLocal()` (SEC-REDIRECT-002 in [`security.md`](security.md), 2026-12-12); query dropped; the session flashes `html()` took for the page are put back for the list). An alias spelling or the list itself without a page stays the error it is — no redirect loop. Chosen over «render the list with the dialog open»: that needs the list's variables in every dialog action, i.e. per-screen code. Verified: `tests/modal-page.php` (17 checks, offline) and live on 8077 — page mode → 303 `…/list`, fetch mode → 200 for `payment-terms` edit/add, `payment-target`, `dunning-level`, `tax-code`, `contact` edit/add/actions, `navigation` edit/actions/confirm-delete/add, `journal` confirm-delete, `drive` add; every backend list, the journal edit page, mandator, report, invoice, bank-import pages unchanged (200); the frontend unchanged.
- **PENDING-001** — built 2026-11-20 (owner request: a standard that shows a request went to the server; users clicked twice). The busy guard now runs through `_Z77.core.pending` (section «pending state»): the control locked with a spinner, the replaced part `aria-busy` and inert (faded after 300 ms), a bar at the top after 300 ms, also for full page loads; released on every outcome, after 15 s for a page load that never comes, on a bfcache restore. Ad-hoc variants replaced: `public-form.js` disables its button only on a page without core.js; the member area's pause switch uses `busy.guard()`. Opted out with `data-no-pending`: the Backups «Herunterladen», the Drive's three «Download» links, the invoices' «Alle als ZIP». Verified: `tests/core-js-windows-browser.mjs` part 9 in headless Chrome (opener, sort link, fetch form, native form, network failure, opt-out, reduced motion, the way back from the bfcache), `tests/core-js.mjs` 217/0. **Not looked at live.**
- **Don't assume a page load can be watched to its end.** A link or form whose answer is a file never replaces the page — the browser gives no event for it. Mark such controls `data-no-pending`; otherwise the control stays locked for 15 s (PENDING-001).
- **FETCH-BUSY-001** — resolved 2026-10-13 (review H2). No double-submit guard: a double click on «Speichern» created two contacts or two journal entries. `_Z77.core.busy.guard(owner, control, send)`: per form (or trigger) a busy flag, `aria-busy="true"` and the submitter disabled while the request runs, released in `finally()`; a second submit while busy is ignored (still `preventDefault`, so no native page post either). Used by the `data-fetch-post` wire, the window forms, `data-fetch-get` and `data-fetch-toggle`. Not a server guarantee (Rule 7). Verified: `tests/core-js.mjs` B1–B7, W1–W5. **Not verified in a browser.**
- **WIN-STATUS-001** — resolved 2026-10-13 (review §2). A window took any answer as its content: an expired session (the login redirect envelope) or a 403/500 landed as raw text in the window. `windows` now accepts only HTML with a success status; anything else goes through `fetch.unusable()` (envelope → dispatched, e.g. the redirect to the login; an error page → one message «Anfrage fehlgeschlagen (HTTP n)»), and no window opens. The same rule for every fetch answer with an error status and an HTML body. The window's conflict probe is a `<template>` (nothing in it runs or loads). Verified: `tests/core-js.mjs` X1–X4.
- **FETCH-REGION-002** — resolved 2026-10-13 (review §2). Two region loads in flight (paging fast, typing a search) could finish in the wrong order and show the older page; the swapped content arrived unwired (its ⋮ and switches dead). Loads are numbered per region name, only the latest answer is applied; the new content is wired (`wire()` + `_bindCheckUrl()`, window context when inside a window); focus is found again inside the new content only. Verified: `tests/core-js.mjs` R1–R3.
- **DEBUG-FETCH-001** — resolved 2026-10-13 (review §2). The DEBUG error handler printed its HTML box into every answer — in fetch mode into the JSON, which then failed to parse («Verbindungsfehler»; the real cause of the PNG upload error). In fetch mode a notice / warning / deprecation is now logged (`error_log`) and pushed as an error MESSAGE into the envelope while the answer is still being built; an uncaught exception goes to `ExceptionHandler::handleUncaught()` (JSON with the message in DEBUG); a fatal is logged only. Page mode unchanged (`kernel/core/src/autoload/debug/php/Functions.php`). *Since 2026-12-12 a stateless request (`Request::isStateless()`, also in Page mode) takes the same branch, logged only, without an envelope message ([`security.md`](security.md) DEBUG-STATELESS-001).*
- **Don't make a destructive switch a plain toggle.** Toggles stay non-destructive; a switch whose OFF deletes something answers OFF with a question instead of acting — the contact's «Debitor» role (owner decision 2026-10-13, review 2026-10-13 §2): since ui-patterns K2 (2026-12-08) roles are FIELDS of the contact form taken with «Speichern», so the question comes at the save — the dialog returns with the posted values and the tick «Ja, Debitor entfernen», only a second «Speichern» with the tick removes it (the old `toggle-role` / `remove-role` with the entity token `contactRole.<key>` are gone).
- **Don't assume production runs what debug shows.** Production serves `core.min.js`, debug `core.js`. After every change to `core.js` its `.min.js` is rebuilt (`npm run build:js -- <file>` or a save in VS Code — the same build, js-build.md JS-BUILD-003); `php tests/js-min-markers.php` fails while the min lacks a marker of the source. `core.min.js` was stale from 2026-10-08 to (at least) 2026-10-13 (review K1).

- **SUBMIT-NAV-001** — added 2026-10-10 (owner decision of the day, debtor's booking print: «a printed invoice with a number IS a document»). A confirmation POSTs into a NEW TAB (`target="_blank"`) whose answer is the PDF of the documents it just booked; the confirmation tab would keep showing drafts that are booked by now. `form[target="_blank"][data-submit-navigate="<url>"]` (core.js `_Z77.core.submitNavigate`, delegated on `document`) sends the origin tab to `<url>` after the native submit — chosen over a redirect (the POST's answer must be the PDF in the new tab) and over a reload (the confirmation reloaded would show a stale selection). Non-authoritative: it moves a tab, nothing else; the server books on the POST alone and makes a repeated submit idempotent itself (`debtor.md`). Ordering: the navigation waits 400 ms so the browser has sent the POST, and the backend holds the PHP session for the whole request — the GET of `<url>` is served after the POST finished (a session-less backend would need another signal). `core.min.js` carries it since (`tests/js-min-markers.php` checks `data-submit-navigate`); the booking print itself works without it. Verified: the served `core.js` on 8077 carries it; the click itself was not exercised in a browser (the owner's drafts were not booked over HTTP).
- **UPLOAD-001 — owner's first live look, 2026-10-10 (Zahlungseingänge).** Three corrections, each general: (1) **No upload box in the middle of a page whose upload is everyday work.** The `cell` button is the whole surface; the page keeps only the drop AREA (`[data-upload-area]`) and the hint sentence. A `drop` zone is for a screen where receiving files IS the task. (2) **The QUEUE moves out of the cell**: on bind, a `cell` component appends its list + summary to `[data-upload-progress]` and marks that container `.z77-upload-queue` (the `--z77-up-*` tokens are defined for both roots, or the rows would land outside every variable). A 210px action cell cannot show a progress bar, and the cell must not grow while files upload. *(Superseded 2026-11-17 by UPLOAD-DIALOG-001: the queue runs in a window, `[data-upload-progress]` is gone.)* (3) **The cell label is the shell's `be-btn__label`**, so a phone hides it the way it hides every other action label — what is left in the toolbar square is the ↑, which is the whole upload on a phone. Keep the label SHORT («camt.054 Upload», not «camt.054-Dateien hierher ziehen»): it stands next to an arrow in a narrow cell.
- **UPLOAD-ROW-001** — resolved 2026-12-21 (owner, «camt.053 Upload»: a ZIP's success sentence ran out of the window, squeezed the file name to nothing and the ✓ to an oval). Don't assume only a refusal is long: the 2026-12-12 fix moved the refusal's reason under the row, a success still stood in an unbreakable `auto` column. Now `.z77-upload-row` is a wrapping flex: name and outcome share the line while both fit, else the outcome takes the line below and wraps; the icon is `flex: none`. CSS only, every shape and host.
- **UPLOAD-DIALOG-001** — built 2026-11-17 (owner, live on z77.ch: twenty PDFs dropped on «PDF hochladen» in the Kreditorenjournal wrote twenty full-width rows plus «20 von 20» above the journal, pushed it below the fold and stayed after the run). Don't assume the `cell` shape's queue has a place in the page: **it runs in a window.** On bind `upload.js` moves the summary (overall bar) and the list into a panel `.z77-upload-queue` (the token root) and the `[data-upload-count]` into the window's title, which reads «{button label} · 3 von 20» and never scrolls away; a run opens it through `_Z77.core.windows.openNode(node, {title, width})` — the ADR-047 window every record opens in (×, ⤢, Esc, the layer, the inert page; one look per control kind), no second dialog. The node is MOVED in, no markup from a string, and leaves with the window on close, so the uploader keeps writing into it. **Closing while files still upload asks nothing** (decided 2026-11-17 with the request): the XHRs go on, the button shows «3 / 20» instead of its label (`[data-upload-running]`, `.is-busy`; on a phone the count replaces the ↑), and a click on it while the run lasts shows the window again instead of the file dialog (one `click` listener on the input covers the label's click and Space). At the end the window STAYS until × / Esc; the end-of-run commands (the list's `replace-html`) refresh the page behind it. A new run starts its window empty. «· nicht schliessen» is no longer said inside the window (it would read as «don't close the window»). `drop` / `field` keep their rows under the zone (the Drive's modal) — unchanged. `[data-upload-progress]` is GONE from Zahlungseingänge, Kreditorenjournal and Bankkonto, and the script no longer looks for it. Without core's windows the queue stays in the form; without JS nothing changed. Verified: `tests/upload-component.php` (the markup: no inline progress container on the three screens, the window wiring), `tests/core-js-windows-browser.mjs` part 8 in headless Chrome (six PDFs → one window, title, Esc mid-run, the count on the button, a click reopens with no file dialog, the run ends in the open window, the list refreshed, × leaves nothing, a new run starts empty).
- **UPLOAD-ROW-001** — fixed 2026-12-12 (owner's hand check of release 2.3.0 on z77.ch, a camt ZIP refused with a long per-file reason). Two faults of `upload.js`: (1) **a refusal's reason stood in the one-line status** (`__status`, `white-space: nowrap`, the grid's `auto` column) — a sentence was cut off and gave the window a horizontal scrollbar. Now `finish()` writes only the short state «nicht gespeichert» (`js.upload.notSaved`) at the name; the reason goes into `__message` under the row only, which spans the row and wraps (`overflow-wrap: anywhere`, `min-width: 0` on both). A success keeps the endpoint's text at the name, unchanged. (2) **The summary flash came twice**: the last file's `settle()` reaches `done()` through `finish()` and again through `pump()`, and `done()` was guarded only by «nothing pending». A flag `announced` holds it; `add()` re-opens it for a new run — after the cancels of a single-file component (their `finish()` would announce the previous run again) — and queues every file of a drop BEFORE checking any, so a refused first file no longer announces the run before the others exist. The flag exposed an order fault in `settle()`'s success branch: `finish()` ran before `keepCommands()`, so the LAST file's commands were only run by the second `done()` — now kept first (the error branch already did), else the list beside the upload misses the last file. Checks: `tests/upload-component.php` (source), `tests/core-js-windows-browser.mjs` part 8 (six files → list shows all six; one file → exactly one flash) — green 2026-12-12 (125/0, 100/0); not seen live.
- **UPLOAD-001 — extended 2026-10-10: the Drive gave up its own uploader.** `documents/upload.js` (396 lines), its `.min.js` and its `components/_upload.scss` are DELETED; the Drive's modal renders the component. Three things the component learned for it, and each is general: (1) **two caps** — `UploadPolicy::$maxBytesPer` (`['image/*' => 8 MB]`, patterns in the `accept` vocabulary) next to the general one, because every file is bounded by what PHP takes over the wire while an `image/*` must also fit in the memory GD decodes it into; the map travels as `data-upload-max-per` (JSON) and `maxBytesFor()` / `limitFor()` resolve it the same way on both sides. (2) **The consumer's own fields ride INSIDE the component's form** (`$fields` in the partial) — the Drive's target folder and «Original ausliefern» — because `upload.js` collects the form's fields per request, so a select standing beside the component would reach nothing. (3) **A per-file field provider** (`data-upload-extra="<name>"`, `_Z77.upload.provider(name, fn)`) for what only a module can produce: the Drive's video poster frame, now `documents/upload-poster.js` (the proven canvas grab, moved unchanged — a rejected provider is not the upload's failure, the file goes without it). The endpoint answers the house envelope, so its `duplicate` (identical bytes — a row marked «schon vorhanden», not an error) and `conflict` (the `ask` prompt) needed no new protocol, and `paneRefresh()` now rides along: **commands run once, after the last file, and only when NO file failed** — a run with a refusal keeps its modal and its rows, which is what the Drive always did and is the general rule now. Verified: `tests/upload-component.php`, 95 checks.
- **UPLOAD-001 — extended 2026-10-31: a TRANSPORT hook (DMS chunked upload, F3).** Don't assume every file of the component goes as one multipart POST. `_Z77.upload.transport(name, {accepts(file, config), max(config), send(file, ctx)})` lets a module carry a file over another wire; the form picks it with `data-upload-transport` and gets the server's numbers as `data-upload-transport-config` (JSON) — both written by `partials/upload` from `$transport` / `$transportConfig`. A file the transport `accepts` is bounded by the transport's `max` (0 = none) instead of `data-upload-max`; a `data-upload-max-per` entry still lowers it. `send` resolves the same per-file envelope (`settle()` is shared with the XHR path), so rows, the conflict question and the end-of-run commands are unchanged; cancelling aborts through `ctx.signal`. First user: the Drive's `dms-chunk` (`documents/chunk-upload.js`, [`documents.md`](documents.md) DMS-CHUNK-001) for files bigger than one chunk. `upload.min.js` was patched by hand (no terser here) — re-save `upload.js` in VS Code. Verified ad hoc against a stub DOM (source and min); not in a browser.
- **FETCH-ROW-001** — built 2026-10-10 (ADR-047 addendum 2026-10-10; owner: «wenn immer
  möglich ein Fetch-Modal, nur wo ein Reload zwingend nötig ist eine eigene Seite»). **A one-row
  save answers in place.** The review of the day found 12 backend controllers (33 call sites)
  answering a one-row change with `close-modal` + `reload`, which throws away scroll, tree and
  filter; the in-place answer existed in the same codebase (`NavigationController` edit/delete,
  the DMS panes). Now `FetchResponse` carries the row helpers (table above: `replaceRow`,
  `removeRow`, `insertRow`, `data-entity` / `data-entity-list`), and the controllers of every
  module switched the same day where one row changes — each topic's entry of 2026-10-10 names
  which answers went in place and which `reload` stayed with its reason. The flash of an
  in-place answer travels in the envelope (`addFlash`), not through `pushFlashAfterRedirect`,
  which only a page load shows. Verified: `tests/form-actions.php` (helpers → commands) and the
  module harnesses. **Not verified live.**
- **UPLOAD-001** — built 2026-10-09 (owner 2026-10-08/09; design on the developer canvas board «Upload — Entwurf»). **One upload for the whole installation.** `Z77\Shared\Upload\UploadPolicy` is the single source: it writes the client's attributes AND performs the server's check (`check()` — size, `accept` by extension or by the SNIFFED type, never the client's claimed one, plus PHP's transport cap; the client's own gate only spares a round trip). `partials/upload` writes a real multipart form around a real `<input type=file>` inside a `<label>`; `upload.js` takes the submit and adds drag & drop, THREE parallel XHR uploads (one request per file — progress needs XHR, and three leaves the page its connections while finishing ten files in a third of the time), a row per file with its own bar, the outcome AT the file name (✓ / !) and ONE summary flash per run. Commands from the per-file answers are deduplicated and run ONCE, after the last file (ten files, one reload). A conflict is the endpoint's decision (`data-upload-conflict`), and in `ask` mode only the asking row waits — the rest keep uploading. Geometry: `components/_upload.scss` (host-neutral); the backend's surface `components/_upload-host.scss` binds `--be-*-page`, NOT the island accent (the ACTION-CELL-ISLAND-001 trap). ⚠️ Both are compiled into the BACKEND bundle only (`base.css`) — deliberately, every upload so far lives in the backend shell, the Drive's modal included (verified on z77.ch 2026-10-10: `dms.css` carries no upload rule any more). A fragment embedded outside that shell (a member or frontend page) needs its own bundle to `@use` the two partials first; the component itself is host-neutral and does not care. First user: Zahlungseingänge (camt.054) in both shapes — the action cell opens the dialog, the list carries the zone and is the drop area, the hand-written file field is gone, and `uploadAction` answers the envelope in fetch mode and the old flash + redirect on a page. Rule 7 justification: a plain file field cannot report progress, accept a drop, or say per file what became of it; without the script the form still works, only without those three. Verified: `tests/upload-component.php`, 63 checks (the policy incl. refusals and `withShape`, the attribute names on BOTH sides, the no-JS fallback, the styled states, the queue's rules, the backend binding, the first user's wiring). **Not verified live** — the drag states, the bars and the parallel queue need a browser.
- **HELP-004** — built 2026-11-15 (owner, ADR-048 addendum 2026-11-15). **«Hilfe ergänzen».** An admin adds the installation's own text to any help: plain text `data/help/<topic id>.txt` (`Z77\Core\Services\HelpAddition` — slug id, ≤ 20'000 chars, empty = removed), shown as the help's last section (`partials/helpAddition`, «Ergänzung», `e()`), part of the KI-Assistent's knowledge ([`kibot.md`](kibot.md)). The block carries `data-help-edit` only after `HelpService::editAt()` (backend, admin who can reach the route); core.js then adds ✎ `[data-help-edit-open]` left of ⤢ — a `[data-window-open]` to `/backend/system/help/edit?topic=<id>` (`HelpController`, ADMIN re-checked, id checked against the discovered templates). The save answers `close-window` + `help-addition`. No template is ever written. Verified: `tests/kibot-assistant.php` «help addition» (store, escaping, rights, ids, the action, the index). **Not verified live** (pencil, window above the help, swap).
- **HELP-003** — built 2026-10-20 (owner decision, ADR-048 addendum 2026-10-20). **A list's help stands in its toolbar.** `HelpService::attach(…, toolbar: true)` (`inToolbar()`; the base controller passes `helpInToolbar` beside `helpBlock`) → the backend skeleton renders `partials/helpTrigger` LAST in the toolbar slot hc2 (`margin-left: auto` in `_help-host.scss` pushes it to the right end; on a phone the tabs scroll beside its square), `partials/shell/topbar` renders it only without `helpInToolbar` — one button per page, same `[data-help-open]` trigger, no JS change. A list attaches before `html()` and only for the page (a region fetch carries none). Users: order list, invoice list, open items (Debitoren), bank import, dunning — each a short `list.help.tpl.php`. Backend shell only: the member shell ignores the flag (its trigger stays in the head). Verified: `tests/module-financial.php` HP11–HP13 (flag, skeleton rendered, top bar and CSS), `tests/module-order.php` H1–H2, `tests/module-debtor.php` P3C24b, R13b, T11b, U7b. **Not verified live** (position at the toolbar's end, phone square).
- **HELP-002** — built 2026-10-08 (ADR-048 addendum, owner). **Context help from the top bar.** The backend trigger «? Hilfe» (`partials/helpTrigger`) stands in the top bar before the avatar (before the bell until it was removed 2026-11-15), only with `helpBlock`, `hidden` until core.js reveals it; the crumb «i» is gone (the crumb line keeps one height). Help templates carry `data-help-field` sections; `_Z77.core.help` remembers the last focused control (`focusin`, not inside `[data-z77-help]`), key = `data-help-key` or `name` without `[…]`; a click on any `[data-help-open]` opens at the matching section of the same scope (page / that window), marks it `is-help-hit`; F1 in a control does the same. Section lookup compares `getAttribute` values — no selector built from data. First user: the journal (`financial.md`). Verified: `tests/module-financial.php` HP4b, HP6b/c, HP7/7b, HP9, HP10 (static: markup, scss, core.js contract). **Not verified live** (focus, F1, scroll and fade need a browser). **Member too** (owner 2026-10-09): «? Hilfe» moved from the member crumb line into the member head (`partials/shell/userMenu`, before the appearance switch; the skeleton passes `showHelp` = `!empty($helpBlock)`, work shape only — the plain shape never had page help), label hidden below 60rem; the member crumb line keeps one height (`--crumb-h` on track and cell, the cell clips, the path does not wrap). Field sections and F1 need nothing member-specific — `_Z77.core.help` is shell-neutral, `_help.scss` is in `member.css`. Verified: HP7, HP7c (static).
- **HELP-001** — built 2026-09-29 (ADR-048, approved the same day). **Help as a framework service**: any controller attaches help to its answer — `$this->help->attach('<tpl path>.help', <ns>, $vars, '<title>')` (`Z77\Core\Services\HelpService`, DI `HelpService`, on `AbstractBaseController`). The text is a `*.help.tpl.php` template (CE-overridable), rendered with live values; the base controller hands it to the view as `helpBlock`, `HtmlView` appends it to `main` as `<template data-help>` — page and fetch mode, so a window carries its own help. The «i»: the backend and member skeletons render `partials/helpOpen` in the crumb line when `helpBlock` is set; core.js adds it to a window's title bar. The help window (`_Z77.core.help`, geometry `kernel/shared/res/scss/components/_help.scss`) is not modal and never `inert`. First user: the journal forms (`financial.md` FIN-JOURNAL-CAPTURE-001) — the forms lost every explanation. Verified: `tests/module-financial.php` HP1–HP8, and in Edge headless against a static test page (the crumb «i» and a window «i» open the docked help, a real pointer drag floats it and clamps it to the viewport, full screen, Esc closes the window but not the help). **Not verified live.**

- **WIN-001** — built 2026-09-29 (ADR-047, approved the same day). **Controller-led windows**: a click opens a record in a window, a save answers with instructions, nothing else reloads. `core.js` → `_Z77.core.windows` (contract in the table above); geometry in `kernel/shared/res/scss/components/_windows.scss` (host-neutral), the backend's surface in `components/_windows-host.scss`. The fetch channel carries a CONTEXT now (`{window: id}`) from `wire()` through `get` / `post` / the new `postForm` into every envelope and command handler — existing handlers ignore the extra argument. The generic DOM commands take an optional `origin` (`page` / `region:<name>` / `window:<id>`) and resolve their target inside it; new commands `close-window`, `open-window` (`replace: true` = into the window the save came from), `refresh-region`; `close-modal` from a window closes that window. Server side: `Z77\Core\Http\WindowOrigin::of($request)` reads `_origin` (POST before GET, three shapes, else `page`). Rules the controller keeps: render the content with the window attributes on its root, write `_origin` into the form, answer a save with commands for that origin. **Placement is CSS only** — side by side on a wide screen, on top of each other below 767px; a window opened FROM a window (`data-z77-window-parent`: the customer picker, «+ Kontakt») lies OVER its parent, out of the flow (owner 2026-10-15 — beside the wide order window it wrapped and pushed the parent up); nothing in the contract depends on it. The page behind is `inert` (the message and flash channels are not). First user: the journal (`financial.md` FIN-JOURNAL-CAPTURE-001). Verified: `tests/module-financial.php` W1–W6, and in Edge headless against a static test page (two windows side by side, a second click brings the open one to the front, a mask that shares an editable field is refused with the message above the windows, phone: the newest on top). **Not verified live in a backend.**
- **WIN-GETFORM-001** — built 2026-11-12 (owner decision E16, `gateway-app-kanal-bauplan.md`: «Journal verbuchen» as a window, the date changeable in it). **A GET form inside a window re-renders that window** — the missing piece DEBTOR-WIN-002 named (`data-window-open` took only a fixed URL). `form[data-window-form]` (contract in the table above): inside a window `windows.load(win, formUrl(form))`, outside one `windows.open(…)`; `="change"` submits on a choice at once and on a typed field's blur; `windows.load()` numbers its loads per window (the latest wins); `refresh-window` reloads a window from its last address; `windows.formUrl()` / `windows.reload()` are exported for the harness. **The posting window** (`Z77\Shared` `partials/postConfirm`, first users: receipt's and debtor's «Journal verbuchen …»): root `data-post-confirm="errors|empty|summary"` + the window attributes (mask, entity, title, width 40rem) when fetched; the POST form first with the action row (`modalActions` kind `confirm` = green «Jetzt buchen» only in `summary`, the `$hidden` run — `{id}:{version}` pairs, a cut-off — only then; «Schliessen» in the window, «Zum Journal» as a page); an optional `$filter` GET form (`data-window-form="change"`); then the errors (`.be-modal__alert--error` with `.be-modal__alert-list`, each record a `data-window-open` link — a child window), or the empty sentence, or facts + VAT per code + muted notes + the rule. The controller decides which (Rule 7: nothing judged in the client); its POST answers fetched with `close-window` + `refresh-region` (origin), a refusal with an error flash + `open-window` `replace` (the window re-rendered as it is now). No new CSS. Verified: `tests/core-js.mjs` G1–G8, `tests/core-js-windows-browser.mjs` section 6 (real browser: «Anzeigen», a choice, a focused date waits for its blur), `tests/module-receipt.php` S13 / SM15–SM19b, `tests/module-debtor.php` FJ19 / FJ21 / FJ22 / FJ26. **Not seen by the owner live yet.**
- **WIN-003** — fixed 2026-11-12 (owner's browser test, an order window over the order list). **A window did not hold the page behind it still.** Nothing locked the document while a window was open: a wheel over the backdrop or the title bar, or one past the end of the window's content, scrolled the document behind (scroll chaining — the layer is `position: fixed`, but a wheel it cannot use goes on to the viewport), so the list moved under the window and the window looked attached to the page. Root cause in `kernel/shared/res/scss/components/_windows.scss` — no scroll lock, no `overscroll-behavior`. Fix, CSS only (core.js unchanged): `html:has(> body > .z77-windows:not([hidden])) { overflow: hidden }` — the page's layer is `hidden` exactly while no window stands in it, so the last close gives the scroll back at the position it had; `overscroll-behavior: contain` on `.z77-windows` and `.z77-window__body` (the content stops at its end); `100dvh` beside `100vh` in the window heights (a browser bar that comes and goes no longer makes the layer overflow). A layer inside a modal dialog (WIN-002) does not lock the page. Verified: `tests/core-js-windows-browser.mjs` section 4 (trusted wheel in headless Chrome: window body to its end, title bar, backdrop, a child window over its parent, full screen, the page scrolls again after the last close, phone width) — 6 of its checks fail against the CSS before the fix; 31/0 with it. **Not yet seen live**: the project needs `composer install` (asset publish, INST-ASSET-DIFF-001) and a deploy.
- **WIN-POPOVER-001** — fixed 2026-12-19 (the selection windows, [`listing.md`](listing.md) «The picker»). **A native `popover` open inside a window (a list's column search, «Spalten») did not own its Esc and its click outside.** Esc closed the browser's popover AND the whole window; a click outside the window that was meant to close the search closed a chooser (`data-window-dismiss`) with it; and the window's first focus went to the first `[autofocus]` — the field of a CLOSED search popover, where focusing does nothing, so the keyboard stayed behind the window. Now `_Z77.core.windows` leaves Esc and that one click to an open popover (the second Esc closes the window) and skips an `[autofocus]` inside a `[popover]`. Checked in headless Chrome with trusted input; `tests/core-js.mjs` K6 / K6a green (360/0), `core-js-windows-browser` 126/0.
- **WIN-002** — fixed 2026-11-11 (the media picker, [`documents.md`](documents.md) MEDIA-PICK-001). **A window opened over the shared popup stood BEHIND it.** The popup is a MODAL `<dialog>` (`showModal()`): it paints in the top layer and makes everything outside itself inert, so a window in the `<body>` layer was unreachable — a hit test landed on the dialog, a field could not take the focus, Esc closed the popup, and closing the popup left the window behind. Seen in Chrome before the fix, with trusted input. `core.js` → `_Z77.core.windows` now opens a window in the layer of the open modal dialog on top (`dialog[open]` matching `:modal`), else in `<body>` as before: one `[data-z77-windows]` layer per host, `all()` over every layer, the dialog's own content inert while a window stands in it, Esc closes the window over the dialog and not the dialog (its `cancel` is refused while a window is in it), the dialog's `close` takes its windows along. The context menu does the same (MENU-001). The bare page (`html-bare-skeleton`, the slot editor's iframe — its popup root is a `<main>`) needed nothing: a window there opens in `<body>` and works. Verified: `tests/core-js-windows-browser.mjs` 18/0 (headless Chrome and Edge over the DevTools protocol, trusted clicks and keys: popup, page, bare page; the popup checks fail against the code before the fix), `tests/core-js.mjs` unchanged green. **`core.min.js` must be re-saved** (marker `:modal` in `tests/js-min-markers.php`).

- **FETCH-REGION-001** — added 2026-09-28 (owner request on the journal page, FIN-JOURNAL-CAPTURE-001). **A fetch region reloads one part of a page and leaves the rest alone.** First user: the journal list below its capture form — sorting, paging, searching and the scope toggles must not throw away a half-typed entry or its focus, which a page load cannot keep (the Rule 7 justification; CSS cannot fetch). Contract in `core.js` → `_Z77.core.region`, table above. The server needs nothing special: a fetch arrives in fetch mode (`Sec-Fetch-Mode`, `Request::getMode()`), the answer is the fetch skeleton = `main` only; the action decides what `main` holds (the journal puts only its list there in fetch mode); an action that adds nothing gets its page's `main` — the fragment pin, i.e. the list (LISTING-FETCH-001, listing.md, 2026-10-14). The client looks the region up BY NAME in the answer, so an answer without it (an error page, a redirect to the login) makes the browser navigate to the URL instead of swapping in something wrong. Progressive: the markup is the same with and without the script. `aria-busy` marks the region while it loads. **Not verified live.**

- **FIELD-001** — resolved 2026-05-16, restructured 2026-05-17, consolidated 2026-05-21. Blur-based field validation. Originally backend-only inside `backendForm.js`; consolidated into shared `core.js` (see CORE-CONSOLIDATION-001) with data-attribute / `aria-invalid` markup. Opt-in via `data-check-url` on form. Reference implementation: `NavigationController::checkFieldAction` + `edit.tpl.php`. POST-only path: `tagEdit.tpl.php` (no `data-check-url`).
- **CORE-CONSOLIDATION-001** — resolved 2026-05-21. `backendForm.js` removed entirely. Its responsibilities (popup show/close, field mark/clear, check-url blur binding, html/fields envelope handlers, close-modal/update-fields commands) moved into shared `core.js`. All DOM coupling that used to live in CSS classes (`.be-form__field--invalid`) and IDs (`#z77-popup`) is now via data-attributes (`[data-z77-popup]`, `[data-z77-popup-body]`, `[data-z77-field-wrapper]`, `[data-z77-field-error]`) and native `aria-invalid`. Backend module renders the data-attributes in its skeleton + form templates; CSS targets `[aria-invalid="true"]` for the invalid look. Frontend or any other module gets the full fetch + popup + form-validation machinery for free as soon as it provides matching markup. `layoutConfig.inc.php` no longer references `backendForm`.

- **FETCH-CHECK-001** — resolved 2026-05-30. `_bindCheckUrl` fired the field-check on blur in two unwanted cases: (a) clicking Abbrechen/Close blurred the focused field → premature error right before the form was discarded; (b) leaving an untouched required field (e.g. the autofocused Name) → instant "Pflichtfeld". Fix in `core.js`: a cancel guard (`mousedown` on `[data-popup-close]` + `relatedTarget`) and dirty-tracking (blur-check runs only after an `input` event on the field). Submit still runs full server-side validation.

- **POPUP-CLOSE-001** — resolved 2026-06-05. The `<dialog>` backdrop-click handler closed the popup whenever the `click` target was the root element. Because `click` fires on the common ancestor of mousedown/mouseup, starting a text selection inside an input and releasing on the backdrop landed on the root → the popup closed and the edit was lost. Fix in `core.js` `popup.bindBackdrop()`: close-on-backdrop-click was removed entirely — an edit is discarded only via an explicit `[data-popup-close]` control. The fullscreen toggle (`[data-popup-fullscreen]`) stays bound on the root.

- **POPUP-ESC-001** — resolved 2026-06-07 (by decision, no code change). The native `<dialog>` (`showModal()`) closes on the ESC key. Decided to keep it: ESC is a deliberate keyboard action, not the accidental-discard path that POPUP-CLOSE-001 removed for backdrop clicks. Both `[data-popup-close]` (Abbrechen / ×) and ESC are accepted discard paths; only the backdrop click is excluded. **Amended 2026-12-08 (owner, audit D3):** a dialog with a DIRTY save form asks too, like a window — «Ungespeicherte Änderungen verwerfen?» on × and Esc; untouched it closes at once; a short confirm never asks (backend-screen.md §4). **Built 2026-12-09 (D3 stage 1):** `popup.close(force)` asks through `_Z77.core.dirty.confirmDiscard(root)` — the windows' question, one wording — for × / `[data-popup-close]`; a save's `close-modal` passes `force` and stays quiet. The Esc: a document `keydown` (bubble phase, after a control that used the Esc — tree picker, context menu — and after the windows) takes the Esc of a dirty dialog BEFORE the browser closes it (`preventDefault`), then asks — so a second Esc in a row asks again (Chrome lets a dialog refuse its `cancel` only once without a user activation; the keydown path never reaches that). A `cancel` without that keydown (a close request of another kind) asks too while it is `cancelable`. Untouched, the browser's own Esc closes as before. A window over the dialog (WIN-002) owns Esc and its close controls: a `[data-popup-close]` inside a window no longer closes the dialog behind it. First user: the contact dialog ([`contact.md`](contact.md)).

- **FORM-BRACKET-001** — resolved 2026-06-10. `_z77CollectFormData` flattened every input name verbatim, so the translation editor's per-language fields (`name="value[de]"`) arrived as literal keys `value[de]`/`value[fr]` instead of a nested `value` map. `TranslationController::readValues()` reads `$body['value']` as an array → got `null` → empty values → `saveUiEntry()` wrote the default language as `''` and dropped every non-default key. Symptom: editing any UI text (or slug), saving, all fields blank. Fix in `core.js`: a `put(name,value)` helper parses single-level bracket notation (`value[de]` → `data.value.de`) for the radio + scalar branches; checkbox-array/boolean behaviour unchanged. Applied to `core.js` + hand-maintained `core.min.js` (prod loads `.min.js`) in `packages/kernel/shared` and the installed `skeleton/public` copies. The translation editor was the first/only consumer of bracket-name inputs.

- **COPY-001** — added 2026-08-08. Copy to clipboard is a shared channel (`_Z77.core.clipboard`, markup `data-copy="<selector>"`), not a per-module script: its first consumer (a client project's widget-snippet lists, backend and member area) would otherwise have carried an inline `<script>` per page, and the next consumer another one. Selection-first with an `execCommand('copy')` fallback, because `navigator.clipboard` is undefined outside a secure context — over plain http (a dev host) the legacy path is the only one. Feedback rides the flash channel (`js.copied` / `js.copyFailed`), so a module needs markup and nothing else. Applied to `core.js` + hand-maintained `core.min.js` in `packages/kernel/shared` and the installed `skeleton/public` copies.
- **COPY-002 — fixed 2026-12-20.** A click on a newsletter placeholder said «Kopiert» and copied an empty text: the channel took `value` wherever the property exists, and a `<button>` has one (empty). Now only `<input>` / `<textarea>` / `<select>` give their `value`, everything else its text; an empty text reports a failure and leaves the clipboard alone. `tests/core-js.mjs` V1–V4.
- **FETCH-REGION-ORIGIN-001** — already available (reported by studio-vonaarburg.ch 2026-12-09 as a detail: «refresh-region cannot target by origin»). Don't assume `refresh-region` only finds a region in the page: it takes an optional `origin` (`{action: 'refresh-region', name, origin}`) and then looks for the region inside the window of that origin (`_Z77.core.windows.scope()`), since the windows of ADR-047 (2026-09-29); `## commands` lists it. If the project means something else (the region of the window the request came from, without naming it), to clear with the project.

## pending

- **UPLOAD-IMAGE-001 — owed runs** (built 2026-12-28 without a run, owner's rule): `php tests/upload-component.php` and `node tests/core-js-windows-browser.mjs` (part 16 new; parts 8 for the unchanged run without a hint). Then the first user: the Drive's folder options carry `data-upload-image` and the switch «Bilder einzeln anpassen» carries `data-upload-image-adjust` (stage 5, [`documents.md`](documents.md)). The Drive side is built 2026-12-28 (branch `stage5`, not merged); its runs are owed with it.
- **Dirty forms everywhere — «Ungespeicherte Änderungen verwerfen?» only after a real change** (owner 2026-12-08, audit D3; backend-screen.md §4, POPUP-ESC-001 amended): every window AND dialog with a save form opts in with `data-dirty="clean"` (+ `[data-dirty-submit]` on its save, `_dirty_base` where a POST re-renders without saving). In stages, each with its owner-decided harness run:
  1. **Built 2026-12-09 — the shared popup asks, the contact dialog first** (POPUP-ESC-001 above, [`contact.md`](contact.md)). **Ran green 2026-12-09:** `core-js` 261/0 (Q1–Q16), `core-js-windows-browser` 99/0 (section 11), `module-contact` 253/0 (D3-1…3). **Look at it live** (Ctrl+F5 for `core.min.js`): a contact «bearbeiten» × / Esc at once → closes; a name typed → «Ungespeicherte Änderungen verwerfen?», «Abbrechen» keeps it, Esc twice asks twice; typed and set back → no question; «Speichern» → closes without a question; «Kontakt anlegen» × at once → no question; a field error (empty name) → the answer still asks; «Debitor bearbeiten …» greyed with its title while typed; an address «Bearbeiten» window over the dialog: its Esc / × close only the window, its save swaps the cards and the dialog keeps what was typed.
  2. **The rest by module.** A grep of 2026-12-08 found 47 window / dialog templates with fields and a save but no `data-dirty`: kernel `partials/postConfirm` (1); module-api `ApiAppUserController/edit` (1); module-article `ArticleController/edit`, `ProductGroupController/edit` (2); module-backend `System/HelpController/edit` (1); module-creditor `CreditorJournalController/{adopt, confirmBank, confirmDelete, confirmDeleteSelected, confirmIntakeRemove, confirmPaid, edit}`, `CreditorProfileController/edit` (8); module-debtor `BankImportController/bankMatch`, `CustomerPicker/{debtor, pick}`, `DocumentMail/confirm`, `InvoiceController/{confirmDelete, confirmDiscard, confirmFinalize, confirmMail, confirmPaymentDelete, newContact, payment}` (11); module-financial `BankAccountController/edit`, `BankMovementController/{confirmPrivate, edit, reconcile}` (4); module-mandator `MandatorController/logo` (1); module-newsletter `NewsletterController/{linksUntil, resendTo, send, test}`, `SubscribersController/{edit, import}` (6); module-order `OrderController/{confirmBook, confirmDelete, confirmPrint, confirmReinvoice, status}`, `OrderStatusController/edit` (6); module-receipt `PaymentMethodController/edit`, `ReceiptJournalController/{confirmBank, confirmDelete, edit, split}`, `ReceiptTemplateController/edit` (6). Per template decide first whether it is a save form or a short confirm (a confirm never asks — a field-less confirm is out; a confirm whose only field is a reason or an option is to be judged). **The grep did not cover the modal dialogs whose form is `data-fetch-post`** (the contact dialog is one) — inventory them again at the start of stage 2. Found at stage 1 (2026-12-09): `module-contact` `ContactController/editAddress` (the address WINDOW over the contact dialog, `data-fetch-post` — its re-render with errors needs the `_dirty_base` echo) and `module-debtor` `DebtorProfileController/edit` (the popup a contact's role link opens). A `data-fetch-get` INSIDE a dirty-tracked popup body replaces it without a question — make it a window or let it wait (`data-dirty-locks`, as the contact dialog's role link, CONTACT-DIALOG-DIRTY-001).
- **Look at the pending state live** (PENDING-001; Ctrl+F5 for the new `core.min.js` / `base.css`): «Speichern» in a window and in the action cell, a sort link and paging of a list, a row's state icon (the ring in place of the icon), a native form (login, a page form), DevTools «Slow 4G» for the 300 ms bar and the fade, a download (Backups «Herunterladen», Dokumente «Download»: nothing locked), the back button after a page load.
- **Decided 2026-11-20 (owner, PENDING-001): no spoken status for screen readers.** No visually hidden live text («Wird geladen …») — `aria-busy` / `disabled` / `aria-disabled` are the signal; a live text would be announced on every slow request. Do not add one without a new decision.
- **Not covered by the pending state** (PENDING-001): the z77 App (`module-api`'s own skeleton, no core.js — `app.js`, `module-receipt` `app/receipt.js` keep their own «Wird gesendet …»); requests that are not a click (a `data-fill-url` change, a blur check, the tree picker's search) — on purpose quiet; the upload component keeps its own busy state (`is-busy`, the count); `fetch.get/post` called directly from a module script without `busy.guard()` (grep before relying on it). Links that answer a file and are not yet marked `data-no-pending` stay locked 15 s — mark them when found.

- **Look at «Journal verbuchen» as a window live** (WIN-GETFORM-001, E16): Finanzen › Belegjournal and Auftragswesen › Faktura-Journal — the window opens from the action cell; the date re-renders it (picker choice on leaving the field, «Anzeigen», Enter); errors only with links (a receipt fixed in its window → the posting window follows); «Jetzt buchen» closes it and reloads the list with the flash.
- **Look at the row ⋮ menus live** (MENU-001, 8079, Ctrl+F5): Inhalte › Navigation / Inhalte / Metadaten / Aliase / Übersetzungen (ui + slug), Service › Backups / Formular-Mails / Jobs («Jetzt starten» from the menu), System › Backend-Benutzer, Finanzen › Geschäftsjahre (the muted «keine Aktion» line), Dokumente (a folder's and a document's ⋮: «Aktiv» toggles and the menu stays, the delivery note, upload / move / delete open their dialogs). Position: below and to the right of the ⋮, above it near the bottom, to the left near the right edge; Esc, a click outside, ↑/↓, the dialog an item opens and its saved row, dark mode.
- **Owner: the hub that is still a dialog** (MENU-001): the VAT tax code (rates inside — into the edit mask?). Until then it keeps the dialog. The contact's hub is decided: it went with ui-patterns K3 (the addresses are cards in the contact dialog, owner 2026-12-08).
- **Look at the list help live** (HELP-003, 8077 → Aufträge › Aufträge, Rechnungen, Debitoren, Zahlungseingänge, Mahnungen): «Hilfe» at the right end of the toolbar and none in the top bar; it opens the docked help window; on a phone the square stays beside the scrolling tabs; with an order window open, the toolbar button still opens the help of the window last focused (the same `_templateFor()` rule as the top bar) — confirm that is wanted.
- **Look at the upload live, second round** (UPLOAD-001, 8077 → Aufträge › Zahlungseingänge): the first round brought the three corrections above. Still to see: a file dropped anywhere on the work area is taken (there is no box any more), the queue appears in its window (UPLOAD-DIALOG-001) and not in the cell, a `.jpg` is refused with its reason, and the phone square in the toolbar opens the picker.
- **Look at the upload window live** (UPLOAD-DIALOG-001, z77.ch → Finanzen › Kreditorenjournal, also Zahlungseingänge and Bankkonto; Ctrl+F5 after `composer install` brought the new `base.css` / `upload.min.js` / `core.min.js`): drop twenty PDFs — one window, «PDF hochladen · n von 20» in the title, the rows scroll inside it; × and Esc mid-run (the button counts «n / 20», a click shows the window again); the end in the open window; the phone square (the count instead of the ↑ — does «12 / 20» fit?). Verified in headless Chrome only (core-js-windows-browser part 8).
- **The remaining consumers of the component** (UPLOAD-001): a logo/image field uses the `field` shape (not built — the shape is styled and harness-checked, it has no user yet), and every later import uses the component instead of a form of its own. The Drive is done (2026-10-10).
- **Look at the Drive's upload live** (UPLOAD-001, 8077 → Dokumente): drag several files into the modal, a `.jpg` over the image cap (the row must name 8 MB, not the transport cap), the same name twice (the «überschreiben?» prompt must appear on that row while the others go on), a video (the poster frame must arrive — the preview shows it), and a run with one refusal (the modal must STAY open with its rows).
- **Look at the 2026-10-13 core.js changes in a browser** — double click on «Speichern» (one record, button disabled meanwhile), a window opened after the session expired (→ login, no text in the window), fast paging in the journal region, the stats page's link field and «Bericht drucken». The behaviour harness `tests/core-js.mjs` runs against a stub DOM only.
- **ROWS-GRID-001 — core.js `rows` drags along one axis only; no board component** (reported by studio-vonaarburg.ch 2026-12-09 as FW-24, with the earlier detail «there is no board component»). Checked in code: `_Z77.core.rows` (`[data-rows]`, built for form rows such as an order's positions) moves a row by comparing the pointer's `clientY` with the neighbours above and below — a vertical list only; a grid of tiles (several per line) cannot be sorted. The framework has no board / tile-grid component with drag order. Since 2026-12-10 a vertical rows box can save its order itself (`[data-rows-post]` with `data-row-key`: a drag or Alt+↑/↓ posts `{key, to, place}`, a refusal puts the rows back, Esc and a release outside the box cancel — first user the card list, `listing.md` «The card list», LIST-DRAGSORT-001 closed for cards) — still one axis. Workaround in the project: its own `projekt-raster.js`. Reading «board» as that tile grid is an assumption — to clear with the project. Undecided — owner's call.

