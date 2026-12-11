# Review pack 05 — Rendering, escaping and client script

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `RENDER`

How data becomes HTML, and what the browser does with HTML it receives: the view layer and
its escaping helpers, content blocks an editor writes, the frontend page editor, translations,
SEO head output, list and mail rendering, the client scripts that insert server HTML, and the
Content Security Policy behind all of it. Read the README of this folder for the procedure.

---

## 1. Scope

All paths are repo-relative. `core.js` is about 4,400 lines — the sections named below are the
ones where HTML enters the DOM.

**View layer and escaping helpers**

| Path | Role |
|---|---|
| `packages/kernel/core/src/autoload/prod/php/Helper.php` | `e()`, `raw()`, `brText()`, `t()`, `localizedUrl()`, `replacePlaceholders()` |
| `packages/kernel/core/src/Services/TemplateRenderer.php` | renders one template: `extract(EXTR_SKIP)` into an isolated scope, `partial()` |
| `packages/kernel/core/src/Services/HtmlView.php` | assembles the skeleton, appends the help block, inlines the i18n JSON island (`renderClientI18n()`) |
| `packages/kernel/core/src/Services/LayoutManager.php` | picks page / fetch skeleton, `completeFetchMain()`, script paths for `load-script` |
| `packages/kernel/core/src/Controller/AbstractBaseController.php` | `html()`: injects the standard context (`$metaData`, `$seo`, `$site`, `$csrfToken`, `$clientI18n` …) |
| `packages/kernel/core/src/Http/Response/HtmlResponse.php` | `getHtml()` appends the embedded envelope `<script type="application/json" data-z77-envelope>` |
| `packages/kernel/core/src/Http/Response/FetchResponse.php`, `EnvelopeFields.php` | the JSON envelope (flashes, commands, redirect, html) |
| `packages/kernel/core/src/Services/PartialLabels.php` | debug comment markers around partials (DEBUG + admin only) |
| `packages/kernel/core/src/Services/Translator.php` | `t()`, placeholders, `clientDictionary()` |
| `packages/kernel/core/src/Http/Response/SecurityHeaders.php` | security headers incl. the page CSP (Report-Only) |
| `packages/module-api/src/Ui/Controllers/App/AppController.php` | `CSP` — the one enforced CSP (`/app`), for comparison |

**Content, blocks, page editor**

| Path | Role |
|---|---|
| `packages/kernel/shared/src/Content/InlineMarkdown.php`, `InlineProfile.php` | escape-first inline formatting (bold, italic, links, break), link-target classes, `action:` links |
| `packages/kernel/shared/src/Content/BlockView.php`, `ContentView.php`, `ContentRenderer.php` | read paths: `text()` / `html()` / raw `get()`; `editAttribute()` marker |
| `packages/kernel/shared/src/Content/BlockSchemaValidator.php`, `Blueprint.php`, `ContentPreview.php`, `PageEditing.php` | save-time checks (`safeUrl()` :433), slot merge, preview key, who gets page-editor markers |
| `packages/kernel/shared/src/Validators/ContentValidator.php` | the content save's validation |
| `packages/kernel/shared/src/Content/Renderer/` | core block types (`heading`, `text`, `list`, `image` — `safeSrc()`) |
| `packages/module-frontend/src/Content/Renderer/` | frontend block types (hero, cards, cta, text-section …) |
| `packages/module-dms/src/Content/Renderer/` | `media-image` / `media-gallery` (`MediaBlockRenderer::safeHref()` :160) |
| `packages/module-frontend/src/Ui/Services/PageSections.php` | maps blueprint slots to partial data (`target()` :140, `safeSrc()`) |
| `packages/module-frontend/res/view/templates/partials/sections/` | section partials printing `…Html` values with `raw()` |
| `packages/module-backend/src/Ui/Controllers/Content/ContentController.php` | backend editor `edit()` :295 and page-editor save `slotAction()` :487 |
| `packages/kernel/shared/res/view/templates/partials/blockEditor.tpl.php` | the block editor form, built by closures (`$ceInput` :108) from stored values |
| `packages/module-frontend/src/Ui/Controllers/AbstractFrontendController.php`, `Main/AdminPanelController.php`, `res/view/templates/partials/adminOverlay.tpl.php` | admin / editor overlay on the public site, its switches |
| `packages/module-backend/res/view/templates/html-bare-skeleton.tpl.php` | the bare page the slot editor iframe loads |

**SEO head, mail, lists**

| Path | Role |
|---|---|
| `packages/module-frontend/res/view/templates/partials/head/{seo,meta,social,structured-data}.tpl.php` | title, description, canonical, Open Graph, JSON-LD |
| `packages/kernel/shared/src/Entities/MetaData.php`, `Validators/MetaDataValidator.php` | `application_ld` stored as decoded JSON |
| `packages/kernel/shared/src/Mail/EmailService.php` | mail rendering (`renderHtml()` :429, own `extract` scope :511) |
| `packages/kernel/shared/res/view/templates/emails/` | layout (`raw($emailBody)` :49), public-form mail, document mail |
| `packages/module-newsletter/src/Block/Builtin/`, `src/Block/MailRenderContext.php`, `res/view/templates/emails/newsletter.tpl.php` | newsletter blocks as HTML strings (`raw($blockHtml)` :61) |
| `packages/module-mailing/res/view/templates/Backend/OutboxController/detail.tpl.php`, `packages/module-newsletter/res/view/templates/Backend/NewsletterController/edit.tpl.php` | mail previews in `<iframe sandbox srcdoc>` |
| `packages/kernel/shared/src/Listing/Parsers.php`, `Column.php`; `packages/kernel/shared/res/view/templates/partials/{listHead,listFindPop,pager}.tpl.php` | list search values reflected into the page |

**Templates that print built HTML with `raw()`** (found by grep, not exhaustive — see question 1)

| Path | Why it is on the list |
|---|---|
| `packages/module-debtor/res/view/templates/Backend/InvoiceController/_facts.tpl.php` | `$row` (:47) takes HTML; every caller (:54–145) must escape its own parts |
| `packages/module-debtor/res/view/templates/Backend/InvoiceController/form.tpl.php`, `packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php` | `raw($customerTitle)`, `raw($billAddress)`, `raw($textCell(…))`; JSON islands |
| `packages/module-mandator/res/view/templates/Backend/MandatorController/edit.tpl.php` | field closures `$text` / `$date` printed raw (:122–263) |
| `packages/module-backend/src/Ui/Controllers/Content/TranslationController.php` (`valueSummary()` :92) + `packages/module-backend/res/view/templates/Content/TranslationController/listAction.tpl.php` (:32, :57) | controller-built HTML printed raw, also sent as `update-fields` `html` |
| `packages/kernel/shared/res/view/templates/partials/modalActions.tpl.php`, `upload.tpl.php` | `$kind`, `$attrs`, `$extra`, `$attributes`, `$fields` printed unescaped |
| `packages/module-member/res/view/templates/Main/RegisterController/indexAction.tpl.php` (:63), `Main/LoginController/wartenAction.tpl.php` (:49, :56), `Main/LoginController/redeemAction.tpl.php` (:42), `emails/invite.tpl.php` (:34) | `raw(t('…Html'))` translation keys with placeholders |
| `packages/module-backend/res/view/templates/System/BackendUserController/twoFactor.tpl.php` | `raw($qrSvg)` |
| `packages/kernel/shared/res/view/templates/partials/brandMark.tpl.php`, `packages/module-frontend/res/view/templates/partials/lottie.tpl.php` | logo markup built in the partial; attributes for the Lottie component |

**Client script** (read the non-minified sources; production serves `*.min.js` built from them)

| Path | Role |
|---|---|
| `packages/kernel/shared/res/assets/js/core.js` | popup `show()` :213, `_extractEmbeddedEnvelope()` :834, `redirect` handler :924, `_wiredFragment()` :970, `replace-html` / `insert-html` / `update-html` :1000–1030, `post-message` :1098, `update-fields` :1170, `load-script` :1205, region swap :1290–1330, `windows.fill()` :1694, help edit button :2218, `submitNavigate` :2565, live listener :2371, context menu `_show()` :4243 |
| `packages/module-frontend/res/assets/js/content-edit.js` | page-editor pencils, iframe (:207), `message` handler (:246) |
| `packages/module-backend/res/assets/js/content/editor.js`, `content/slot.js` | block editor serialisation; iframe → parent messages |
| `packages/module-frontend/res/assets/js/lottie-figure.js` | web component that builds shadow-DOM markup from its attributes (:76–100) |
| `packages/module-backend/res/assets/js/password-meter.js`, `password-toggle.js` | remaining `innerHTML` writers |
| `packages/kernel/shared/res/assets/js/upload.js`, `packages/module-dms/res/assets/js/documents/{drive,media-field}.js`, `packages/module-frontend/res/assets/js/public-form.js`, `packages/kibot/res/assets/js/bot.js` | scripts that show user-supplied names, messages or model answers |

---

## 2. Context to read first

> A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

**Topic docs** (`docs/topics/`, the single source of truth per area):

- `view-layer.md` — `## escaping`, `## standard context`, `## rules` (`e()` always, `raw()` only for trusted HTML, reserved view variable names).
- `content.md` — `## mental model` (blueprints, «Editing on the page», DMS image blocks), `## rules` (scheme gate, no raw HTML in block text, `editAttribute`, `post-message`).
- `block-types.md` — `## rules` (every author value escaped, tag and class from fixed code).
- `fetch.md` — `## response type handling`, `## commands`, `## data-attribute wiring`, `## live listener`, `## rules`.
- `translation.md` — «UI strings» and «JS-side strings» in `## mental model`, `## rules` (`…Html` keys).
- `metadata.md` — `## mental model`, `## rules` (JSON-LD «MUST `json_encode` the array»).
- `security.md` — SEC-HEAD-001 in `## known issues` (what the CSP is and is not), `## pending`.
- `docs/01-handbook/templates.md` — «Output escaping», «brText()»; `docs/01-handbook/conventions.md` — «JavaScript».

**ADRs** (`docs/02-decisions/`): ADR-044 (blueprints; «escape-first stays the only path», no sanitizer —
rejected alternative «raw HTML fields + allow-list sanitizer»), ADR-045 (editor role, page editor in an
iframe, `postMessage` same origin), ADR-011 (block field schema), ADR-047 (windows: commands resolved
inside an origin), ADR-048 (help: no `innerHTML` with data), ADR-053 (mail preview only in a sandboxed
iframe), ADR-056 (`t()` placeholders unescaped, `…Html` keys raw), ADR-057 (enforced CSP for `/app` only),
ADR-062 (newsletter placeholders HTML-escaped, URL fields gated), ADR-003 (typed responses). ADR-002 is
superseded but still describes `TemplateRenderer`.

**Non-negotiables from `CLAUDE.md`:**

- Rule 7 — JavaScript never an attack surface: no data inserted as HTML (`innerHTML`, `insertAdjacentHTML`), no `eval` / `new Function`, no inline handlers, no foreign scripts; the server re-checks everything; a CSP limits scripts to the own origin.
- Rule 3 — every action answers through a typed response helper (the envelope is the only server → script channel).
- Rule 4 — HTTP input only through `Request` (no superglobals in templates).
- Rule 10 / view-layer rule — `e()` for every variable output; `raw()` must be justified at the call site.

---

## 3. Threat model

- **Anonymous visitor** whose text is later rendered for a signed-in user: public form posts, newsletter sign-ups, member registration data, statistics referrers, and foreign files imported by staff — bank statement texts (camt.053/054 remittance information) and supplier invoices read by recognition.
- **Member** (customer account) whose profile or tenant data appears in member pages, mails or the backend.
- **Backend EDITOR** (level 50, below ADMIN): writes content blocks (also live, through the page editor), newsletters, and uploads images through the media picker. An editor must not get script into an ADMIN's session (stored XSS → privilege gain) nor onto visitors' pages.
- **A compromised or injected client script / answer**: what `core.js` does with HTML and envelopes it receives.
- **Must hold:** every value is escaped for the context it lands in (HTML text, attribute, URL, CSS, inline JSON); no client script turns data into markup; the CSP (today Report-Only) is a second line, not the first.

---

## 4. Questions

1. **Unescaped output.** About 460 `raw(` calls and about 1,300 `<?= $…` echo sites without `e()` exist (`grep -rnE --include=*.tpl.php "<\?= *(raw\(|\\$)" packages`). Most print fixed markup or ints. Which print a string that contains data — a closure or controller that concatenates HTML (`_facts.tpl.php` `$row`, `TranslationController::valueSummary()`, `NavigationController` `urlDisplay`, `NavigationAliasController` `flags`, the mandator field closures, `modalActions` `$extra` / `$attrs`), and can any part of it come from a visitor, a foreign file, a member or an editor?
2. **Context-correct escaping.** `e()` is HTML-text/attribute escaping. Where does a value land in a URL attribute (`javascript:`), a `style` attribute or `<style>` text, or inline JSON? Compare the encoding of every JSON-in-`<script>` site — `structured-data.tpl.php:6`, `HtmlView::renderClientI18n()` (:131), `HtmlResponse::getHtml()` (:167–171), `treePicker.tpl.php:103`, the rate schedules (`InvoiceController/form.tpl.php:465`, `OrderController/edit.tpl.php:510`) — against `</script>` and `<!--` in the data, for every writer of that data (backend screens, the data import of ADR-032, files placed in `data/`).
3. **InlineMarkdown.** `toHtml()` escapes first, then runs the link, bold and italic regexes over the result — also over the `<a href="…">` the link step emitted. Can `*` or `**` inside a URL or label put markup inside an attribute or break nesting? Do the URL gates agree with each other — `InlineMarkdown::targetOf()` / `safeUrl()`, `BlockSchemaValidator::safeUrl()` (:433), `PageSections::target()` (:140), `ImageRenderer::safeSrc()` (:48), `MediaBlockRenderer::safeHref()` (:160) — and with `Z77\Shared\Security\LocalPath` (was `SiteLogo::isLocalPath()`; used by `SiteLogo`), which also refuses `/\` and whitespace? Is the gate re-applied at render for every URL field, so a document written without the save validator (import, file) cannot carry `javascript:` / `data:`?
4. **Editor → admin.** Trace editor-written data into the screens an ADMIN opens: the backend block editor (`blockEditor.tpl.php`, built from stored values), the versions window, the content cards, the newsletter editor and its preview, the frontend page with the overlay and pencils on. Is there a path where an editor's text reaches the admin's DOM unescaped or through a script sink? Is anything an editor stores (block `select` values, `contentActions` names, media `alt`) used to pick a tag, class or attribute name?
5. **Server HTML into the DOM.** `core.js` inserts answers with `innerHTML` (popup :217, `_wiredFragment()` :972, `windows.fill()` :1694, context menu :4248) and swaps regions through `DOMParser` + `replaceWith()` (:1313). Inline `<script>` does not run that way, but `on*=` attributes and `javascript:` URLs do once inserted, and the page CSP only reports (`SecurityHeaders.php:33`). So server escaping is the only line on these paths: is every endpoint whose answer `core.js` inserts (popups, windows, ⋮ menus, `replace-html`, `update-fields` with `html`, regions, the live listener) free of unescaped data? Does any same-origin path serve a user-uploaded file with a script MIME, which `script-src 'self'` would allow?
6. **Envelope trust.** `_extractEmbeddedEnvelope()` (:834) takes the FIRST `<script type="application/json" data-z77-envelope>` of an HTML answer; `HtmlResponse::getHtml()` appends the real one at the END. The envelope can order `load-script` (:1205, `s.src = p.src`, no origin check), `redirect` (:924, `location.href = r.url`, no scheme check), `open-window` and `post-message`. Can text inside an answer place such a block before the real one? Should `load-script` and `redirect` refuse what is not a same-origin path, as the help edit button (:2218) and `submitNavigate` (:2573) do?
7. **Page editor (ADR-045 §4).** `content-edit.js` takes the iframe address from any `[data-content-edit]` attribute (:275 → `iframe.src` :207) without a same-origin path check; the `message` handler checks origin and source (:246). Can a part of a page that is not `ContentView::editAttribute()` carry that attribute? Do `PageEditing::active()` and the page cache keep markers and the script off visitor pages? Does `slotAction()` (:487) take nothing but the one slot from the post (`Blueprint::enforceSlot()`, :547)?
8. **Data read back from the DOM.** `lottie-figure.js` (:76–100) concatenates its `ratio` and `poster` attributes into shadow-DOM markup (`cssRatio()` passes a value containing `/` through; `cssUrl()` escapes `'` and `\` only), and `getAttribute()` returns the decoded value even when the server `e()`-escaped it. Are there other scripts that read an attribute, text or message and write it back as HTML (`password-meter.js:38`, `password-toggle.js:46`, `content-edit.js:282`, `upload.js`, `drive.js`, `bot.js`)?
9. **Translations.** `t()` returns raw text and inserts placeholders unescaped; a `…Html` key is printed with `raw()` (member register / wait / redeem pages, member invite mails). The backend translation tool (ADMIN) writes the runtime layer, which overrides package keys. Is every placeholder of an `…Html` key escaped at the call, and is markup in a runtime `…Html` value an accepted ADMIN capability or a gap? Is the `data-z77-i18n` island safe for any value?
10. **Mail HTML.** `emails/layout.tpl.php:49` prints the rendered body raw; `emails/publicForm.tpl.php:49` carries visitor input to the operator's mail client; newsletter blocks build HTML strings (`BuiltinBlock::e()`, `ButtonBlock.php:34–38` puts `brand('primary')` unescaped into `style`). Is every visitor or editor value in a mail escaped, and every link in a mail scheme-gated?

---

## 5. Known open issues to skip

- **SEC-HEAD-001 / `security.md` pending «Enforcing the page CSP»** — the page CSP is sent as `Content-Security-Policy-Report-Only` (blocks nothing); only `/app` runs under an enforced CSP. «The CSP is not enforced» is known; what an injection could do because of it is still in scope.
- **SEC-FE-CSRF-META-001** (`security.md` pending) — the frontend head renders no `csrf-token` meta, so a project script on a public page cannot use the fetch contract's header; owner's decision open.
- **`metadata.md` pending «Structured JSON-LD editor»** — `application_ld` is a raw JSON textarea by design (v1). How it is encoded on output is not covered by that item.
- **`content.md` pending «DMS image blocks»** — the core `image` block stays URL-based (external http(s) sources allowed, bauplan decision 6).
- **CONTENT-SCHEMA-001 (3)** (`content.md` pending) — `InlineMarkdown` has no escape for a literal `*` (formatting gap, not a security claim).
- **PARTIAL-LABELS-001** (`view-layer.md` known issues) — the overlay's visual pass is open; markers appear only under DEBUG for an admin who switched them on.
- **LAYOUT-FETCH-SKEL-001, open part** (`view-layer.md`) — a fetch after the session ended receives the login page's `main` instead of a signal.
- **ADR-044 decision** — no sanitizer and no raw HTML in content; `raw()`'s docblock still mentions a `purify()` that was deliberately not built. Challenge it as a decision, not as a finding.

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | JSON-LD and the embedded envelope inside `<script>` are encoded with `JSON_HEX_TAG | JSON_HEX_AMP`; the error page escapes the trace (question 2) — SEC-SCRIPT-DATA-001, [`security.md`](../../topics/security.md). |
| 2 | `<lottie-figure>` builds its shadow DOM without `innerHTML` (question 8) — LOTTIE-DOM-001, [`lottie.md`](../../topics/lottie.md). |
| 3 | core.js follows envelope `redirect` over http(s) only and loads `load-script` only from the own origin (question 6) — SEC-JS-SINK-001, [`security.md`](../../topics/security.md). |
| 4 | The navigation fallbacks of a failed fetch region or window load follow http(s) or relative addresses only (`navigateFallback()`) — FETCH-NAV-001, [`fetch.md`](../../topics/fetch.md). |
| 5 | Local-path check of `SiteLogo` is now the shared `LocalPath` (question 3) — SEC-REDIRECT-001, [`security.md`](../../topics/security.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/05-rendering-escaping.md`. Do not change code,
tests or docs. Area code: `RENDER`.

```markdown
# Findings — 05 rendering-escaping

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-RENDER-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-RENDER-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity follows the guide in [`README.md`](README.md). Answer each question of section 4 either
as a finding or as a line under «Checked and fine».
