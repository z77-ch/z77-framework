# Findings — 05 rendering-escaping

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: static review of package 05. The checkout also contained concurrent changes to frontend return paths, request parsing and related docs. The findings below cite unchanged source paths at the reviewed commit. No browser run or harness was executed.

## Findings

### EXT-RENDER-01 — URL-driven fragment loaders do not restrict response origin

- **Severity:** medium
- **Location:** `packages/kernel/shared/res/assets/js/core.js:861`, `:884`, `:894`, `:908`, `:1325`, `:1748`, `:1758`, `:4298`.
- **What is wrong:** Framework fetch helpers and several independent HTML loaders accept supplied URLs without enforcing same origin or requiring same-origin fetch mode. A CORS-readable response is treated as framework HTML or an envelope. The generic POST helpers also attach the session CSRF token before checking the destination.
- **Attack / failure scenario:** If configurable markup, a command or a project-provided URL points a framework control to a foreign origin and that origin permits the request, the response can be interpreted as local UI markup or commands. A foreign POST target could receive form data and the session token. I did not establish a bundled low-privilege writer for such a control URL.
- **Suggested fix:** Enforce same-origin HTTP(S) URLs and same-origin fetch mode for framework fragment and command transports. Validate the effective response origin before interpretation. Use a separate interface for explicitly public cross-origin requests that must never carry credentials, CSRF tokens or commands.
- **Confidence:** certain for the client trust boundary, conditional for a low-privilege source of the destination. [Fetch Standard, request mode and CORS](https://fetch.spec.whatwg.org/#concept-request-mode)

### EXT-RENDER-02 — Fragment markup can shadow the framework's embedded command envelope

- **Severity:** medium
- **Location:** `packages/kernel/shared/res/assets/js/core.js:834`, `:861`, `:1349`; `packages/kernel/core/src/Http/Response/HtmlResponse.php:167`.
- **What is wrong:** The client accepts the first envelope-shaped text match and the server appends its actual envelope at the end. The extractor is a regex over the response string and does not establish that the match is a framework-owned data node. Safe JSON encoding protects the real envelope's data from breaking out of it, while this is a distinct trust boundary.
- **Attack / failure scenario:** If a project fragment includes markup from a weaker trust boundary, an earlier match can suppress the genuine envelope or be dispatched as commands. The bundled block fields inspected escape literal HTML, so no direct stock text-to-envelope path was established.
- **Suggested fix:** Transport control metadata separately from fragment markup. If compatibility requires an embedded envelope, require an unambiguous framework-owned position and reject duplicate or unexpected candidates before executing commands.
- **Confidence:** certain for precedence and command dispatch, conditional for injection into a served fragment

### EXT-RENDER-03 — Page-only URL checks accept browser network-path syntax

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Content/InlineMarkdown.php:106`, `:135`; `packages/kernel/shared/src/Content/BlockSchemaValidator.php:433`; `packages/kernel/shared/src/Content/Renderer/ImageRenderer.php:48`; `packages/module-frontend/src/Ui/Services/PageSections.php:140`, `:157`; `packages/module-dms/src/Content/Renderer/MediaBlockRenderer.php:160`.
- **What is wrong:** Multiple validators treat a leading slash as local after excluding two literal slashes. They do not consistently exclude backslashes or interior URL whitespace. Browsers normalize these characters when parsing URLs. HTML attribute escaping does not enforce URL origin, and the schema's page-only inline profile depends on that classification.
- **Attack / failure scenario:** An editor supplies a value accepted as a same-site page link that a browser interprets as a foreign navigation. The same family of checks affects image and linked media sources. In preview mode a path accepted as internal can also be passed through the helper that carries the preview parameter.
- **Suggested fix:** Validate local targets with a shared browser-compatible path policy before localization and after URL assembly. Maintain separate field-specific decisions for permitted external image, link and mail schemes.
- **Confidence:** certain for the classification mismatch. [WHATWG URL Standard, relative slash parsing](https://url.spec.whatwg.org/#relative-slash-state)

### EXT-RENDER-04 — The page editor trusts every matching DOM marker as an iframe source

- **Severity:** medium
- **Location:** `packages/module-frontend/res/assets/js/content-edit.js:192`, `:207`, `:246`, `:260`; `packages/kernel/shared/src/Content/ContentView.php:120`.
- **What is wrong:** The stock marker generator emits escaped internal editor URLs. The JavaScript independently accepts any matching attribute in the document and assigns its decoded value to an unsandboxed iframe. The later origin/source checks validate messages only and do not restrict the iframe's navigation.
- **Attack / failure scenario:** If project HTML, imported markup or another injection path can introduce a marker, a victim clicking the pencil can open an unintended frame in the editor UI. I did not find a stock block field that emits the marker directly.
- **Suggested fix:** On iframe creation, require an HTTP(S) URL on the current origin whose path matches the expected slot editor route. Keep the existing message source and origin checks.
- **Confidence:** certain for the sink, conditional for a low-privilege marker source

### EXT-RENDER-05 — Inline formatting rewrites anchor attributes as well as text

- **Severity:** low
- **Location:** `packages/kernel/shared/src/Content/InlineMarkdown.php:32`, `:49`, `:63`; `packages/module-newsletter/src/Mail/MailText.php:39`.
- **What is wrong:** InlineMarkdown emits anchors before applying emphasis and line-break replacements across the whole output. Its comment says the opposite for stars in URLs. Those replacements can affect an emitted href or span an anchor boundary. The separate newsletter formatter uses placeholders to keep links out of the emphasis pass.
- **Attack / failure scenario:** Editorial content containing emphasis syntax in a valid URL or spanning a link can produce a changed href or incorrectly nested markup. The initial escaping still protects the inspected quote boundary. I did not establish script execution from formatting alone.
- **Suggested fix:** Apply formatting only to parsed text tokens or protected placeholders. Render links after processing their labels and validate their unchanged targets separately.
- **Confidence:** certain

## Challenges to decisions

- **ADR-044/045, preview visibility.** Public variant previews are intentional. A historical version, however, uses a timestamp-based key and preserves the old active flag when saved. The same public frontend lookup accepts that key and renders the archived content. This allows superseded or withdrawn text to remain reachable to a visitor with a predictable key. Noindex and cache bypass govern indexing and caching. If withdrawals are expected to stop public access, require editor authentication for history and use independently revocable, high-entropy links for previews intended to be shared. See `ContentPreview.php:58`, `PageContent.php:54`, `ContentService.php:61`, `ContentVariantService.php:190` and `:232`.
- **ADR-056, markup in runtime translations.** The sampled HTML translation values are intentionally emitted raw and the runtime layer overrides package values. That makes editing one of these keys a page-markup capability for an administrator. Decide explicitly whether that exceeds the translator's intended authority. Escaping the placeholder values does not constrain the translation markup itself.
- **SEC-JS-SINK-001, dynamic script loading.** The corrected loader verifies the initial URL's origin and the redirect handler rejects non-HTTP(S) schemes. The script element can still follow an HTTP redirect. On a deployment with a same-origin redirecting endpoint, the initial-origin check is weaker than an approved asset boundary. Restrict script commands to known asset URLs and use the enforcing CSP as independent protection. No bundled low-privilege script-command source was established.

## Checked and fine

- **Raw output:** The sampled invoice facts, order and mandator builders escape data before composing markup. The translation summary escapes its language and value for both initial HTML and update-fields. Navigation URL display is escaped and alias flags are fixed markup. Modal and upload raw attribute/HTML slots require trusted builders, so their contracts should remain explicit. This was a targeted source review rather than an exhaustive audit of every template call.
- **JSON and CSS:** The named JSON-LD, i18n, embedded envelope, tree picker and VAT schedule script blocks encode tag delimiters. The block-editor fallback stores its JSON in an escaped attribute and renders the text escaped. The sampled CSS values are either selected from fixed output or validated for their type, such as newsletter brand hex colours.
- **Editor to admin and DOM writes:** The sampled block editor, content cards, version screens and section views escape plain data or render through the inline formatter. Author-controlled selection values do not determine arbitrary tag names in the inspected renderers. Named inline actions select code-owned definitions. Popup, window, region, menu and HTML commands intentionally consume server HTML, so their safety depends on the producer and transport boundary. No stock same-origin uploaded script MIME path was established in the preceding DMS review.
- **Page-editor authorization:** The normal marker and script are editor-only and bypass the visitor page cache. The slot save checks an entity token and optimistic state and uses Blueprint::enforceSlot to merge only that slot against stored blocks. It does not take title, active flag or identity from the save body.
- **DOM data handling:** Lottie now creates nodes and sets individual CSS properties. Password controls use fixed markup and text for dynamic strength labels. The page-editor pencil is fixed markup. The sampled uploader, Drive, public-form and chatbot paths use DOM/text APIs for displayed data.
- **Translations and mail:** The member HTML translation call sites checked escape dynamic placeholders or use fixed wrapper markup. The public-form mail escapes labels and visitor values. The newsletter's built-in renderers escape text and validate link schemes, the brand constructor restricts colours, and mail previews use escaped srcdoc with an empty sandbox. No stock unsafe placeholder or brand-colour path was established.
