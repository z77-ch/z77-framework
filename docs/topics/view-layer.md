# view-layer

2026-11-14

## entry

1. `packages/kernel/core/src/Services/LayoutManager.php` — layout config application, asset registration
2. `packages/kernel/core/src/Services/HtmlView.php` — template rendering, partial assembly, `<link>` output
3. `packages/kernel/core/src/Controller/AbstractBaseController.php` — `html()`: context injection, returns `HtmlResponse`

## file map

SOURCE=/packages/kernel/core/src/Services/LayoutManager.php
SOURCE=/packages/kernel/core/src/Services/HtmlView.php
SOURCE=/packages/kernel/core/src/Services/TemplateRenderer.php
SOURCE=/packages/kernel/core/src/Services/JavascriptManager.php
SOURCE=/packages/kernel/core/src/Services/AssetVersionService.php
SOURCE=/packages/kernel/shared/src/Libraries/Convention/LayoutDefaults.php
SOURCE=/packages/kernel/shared/res/view/templates/html-fetch-skeleton.tpl.php
SOURCE=/packages/kernel/core/src/Services/PartialLabels.php
SOURCE=/packages/kernel/shared/res/assets/js/partial-labels.js
SOURCE=/packages/kernel/shared/res/view/templates/partials/brandMark.tpl.php
SOURCE=/packages/kernel/shared/src/Site/SiteLogo.php
SOURCE=/packages/module-frontend/src/Ui/Controllers/Main/AdminPanelController.php
SOURCE=/packages/module-frontend/res/view/templates/partials/adminOverlay.tpl.php
SOURCE=/packages/kernel/core/src/Http/Response/HtmlResponse.php
SOURCE=/packages/kernel/core/src/Controller/AbstractBaseController.php
SOURCE=/packages/module-frontend/src/Ui/Config/layoutConfig.inc.php
SOURCE=/packages/module-frontend/res/view/templates/
SOURCE=/packages/module-frontend/res/view/templates/html-default-skeleton.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/html-fetch-skeleton.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/header.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/footer.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/sections/
SOURCE=/packages/module-frontend/src/Ui/Services/PageSections.php
SOURCE=/packages/module-frontend/src/Ui/Services/FooterContent.php
SOURCE=/packages/module-frontend/res/view/templates/partials/head/meta.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/head/seo.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/head/favicon.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/head/social.tpl.php
SOURCE=/packages/module-frontend/res/view/templates/partials/head/structured-data.tpl.php
SOURCE=/packages/module-backend/src/Ui/Config/layoutConfig.inc.php
SOURCE=/packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/flashMessages.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/popupMessages.tpl.php
SOURCE=/docs/01-handbook/templates.md

## mental model

Rendering is config-driven. `layoutConfig.inc.php` declares the document skeleton, partials (head, header, footer), CSS and JS; an optional controller config `Ui/Config/{Group}/{controller}Config.inc.php` extends / overrides it. `AbstractBaseController::html()` injects the standard context (see below) and returns an `HtmlResponse`. `HtmlView` assembles partials into the skeleton.

- Page mode → `html-default-skeleton.tpl.php` (full document).
- Fetch mode → `html-fetch-skeleton.tpl.php` (`$main` only). A module without its own falls back to the one in `Z77\Shared` (`LayoutManager::setFetchSkeleton()`). Fetch mode skips the layout configs; after the action, `LayoutManager::completeFetchMain()` (called by `AbstractBaseController::run()`) fills an empty `main` with the configs' `main` pin, else the `{action}.tpl.php` (LISTING-FETCH-001, [`listing.md`](listing.md)).
- All template output uses `e()` for escaping — never `htmlspecialchars` directly.

The action template is resolved group-nested, mirroring the controller location:
`res/view/templates/{Group}/{Controller}/{action}.tpl.php`. `LayoutManager`
derives the group via `Naming::toControllerGroupSegment()` (namespace segment
between `\Controllers\` and the class base name) and builds the FileFinder
sub-path in `controllerTplDir()`. Module-wide partials (`partials/…`) stay flat.
See ADR-005 (revised 2026-06-02).

## three layout modes

| Mode | Where layout lives |
|---|---|
| Pure config | `layoutConfig.inc.php` only |
| Config + action overrides | controller calls `addPartials()` / `removeSection()` / `addCss()` |
| All in action template | layout assembled in the action `.tpl.php` |

## RequestMode → skeleton

| RequestMode | Skeleton |
|---|---|
| `Page` | `html-default-skeleton.tpl.php` (full document) |
| `Fetch` | `html-fetch-skeleton.tpl.php` (`$main` only) |

## layoutConfig structure

```php
'documentTpl' => ['name' => 'html-default-skeleton', 'nameSpace' => '...']
'styleSheets' => [['nameSpace','name','media']]
'levelElements' => [
    'head' => ['meta'=>'partials/head/meta', 'seo'=>'partials/head/seo', ...]
    'body' => [
        'header'   => 'partials/header',
        // 'main' is intentionally absent — resolved dynamically from controller/action
        'footer'   => 'partials/footer',
        'flash'    => 'partials/flashMessages',   // top-right user feedback
        'messages' => 'partials/popupMessages',   // bottom-left persistent notifications
    ]
]
'javascripts' => [['name','nameSpace','position' (head|footer),'defer','async']]
```

The keys under `body` become template variables in the document skeleton. Backend skeleton renders `<?= $flash ?>` and `<?= $messages ?>` next to `$header` / `$footer`. Modules that omit these keys do not render feedback containers; backend and frontend both declare them (the frontend since FE-MSG-001, [`messages.md`](messages.md)).

## escaping

| Function | Use |
|---|---|
| `e($value)` | always for variable output |
| `raw($html)` | trusted HTML only — must be justified at call site |

## standard context (auto-injected)

`$navigationService` | `$navigation` | `$language` | `$languageSwitch` | `$seo` (`SeoLinks`, lazy) | `$metaData` | `$site` (`SiteIdentity`) | `$csrfToken` | `$clientI18n` | `$_flashes` / `$_messages` (page mode only) | `$helpBlock` / `$helpInToolbar` (only when the action attached help, ADR-048)

Reference: `docs/01-handbook/templates.md`.

## frontend section partials (starter pages)

Since 2026-10-22 the frontend starter pages are designed pages over content documents
([`content.md`](content.md) «Starter pages», ADR-044 addendum). An action template only places
section partials — `partials/sections/{hero,textSection,cards,imageText,cta,form,legalText}` —
each with `['section' => …]` built by `Ui\Services\PageSections` (one mapper per block type;
plain values for `e()`, running text as `…Html` from `ContentView` for `raw()`, and `edit`, the
page-editor marker the partial prints on its root element). Presentation switches the template
may pass: `alt` (alternate background), `titleTag` (`h1` when a text section opens the page).
The templates hold no copy (`tests/frontend-starter-pages.php` strips PHP and tags and expects
nothing left). Header and footer render the brand through `partials/brandMark` (below); the
footer reads its texts itself via `FooterContent::data()` — a layout element on every page, like
the navigation.

## brand mark (logo)

`partials/brandMark` in the **`Z77\Shared`** namespace is the one place the installation's
logo lives. The framework default is the `z77` wordmark linked to `/`; a project replaces
the whole file at `override/z77/shared/res/view/templates/partials/brandMark.tpl.php` and
writes its own wordmark, `<img>` or inline SVG. That is the FileFinder override tier
(`sourcePaths: override/z77/shared` before `vendor/z77/kernel/shared`) — the same CE
mechanism as everywhere else, deliberately NOT a config value: the mark is markup, and a
project that wants a picture needs HTML anyway.

Rendered by the frontend top bar and footer (since 2026-10-22; the footer unlinked), the backend
login screens (login, code, forgot, reset, logout), the setup page (unlinked — during setup the
site root has nothing to show) and module-member: its skeleton (above the card for every
member page at once), the shell header and the user menu. The caller passes the block class its own bundle styles:

```php
<?= $this->partial('partials/brandMark', ['class' => 'login__logo'], 'Z77\\Shared') ?>
```

The partial carries no CSS of its own — the mark fails ADR-018's geometry-only test
(colour, font and radius ARE the component), so only the markup is shared and each
view-area styles the class it passed in.

**Two opt-in logos** (2026-11-20, both registries with ONE declaring module, the kernel names no
module): `'logo' => true` — the installation's logo INLINED as a `data:` URI (`Site\BrandLogo`,
key `brandLogo`; the backend login screens, [`login.md`](login.md) LOGIN-LOGO-001);
`'siteLogo' => true` — the PUBLIC website's logo LINKED by its address (`Site\SiteLogo`, key
`siteLogo`, interface `SiteLogoSource`; a same-origin path only, checked by
`SiteLogo::isLocalPath()`; module-frontend's default header and footer pass it). module-mandator
answers both from its logo set-up window ([`mandator.md`](mandator.md) «The logo set-up
window»): the website variant lives in the DMS's public area, so the browser caches it
(`/media/…?v=<checksum>`). Nothing stored, any error → the wordmark; with a logo the caller's
class gets the modifier `<class>--image` (`.fe-topbar__brand--image`, `.fe-footer__brand--image`
cap the picture at 2.5rem high, module-frontend `_topbar.scss` / `_footer.scss`). A project that
overrides `brandMark` or module-frontend's `partials/header` keeps its own design — the logo
window then shows the use as «eigenes Design»; such a project may still render `brandMark` with
`siteLogo` in its own header.

## assets

CSS/JS versioned → `{name}_at-{version}.css` (`AssetVersionService`: production = source filemtime, debug = request time). Bypasses CDN cache; `AssetCleaner` removes the older versioned copies.
JS only: production expects `{name}.min.js`, debug uses `{name}.js`; a missing `.min.js`
falls back to the unminified source (error-logged). CSS has no `.min` variant — the sass
build compiles compressed into the same filename. Details: [`stylesheet.md`](stylesheet.md).

## partial labels (dev tool)

Built-in overlay showing which partial rendered each block — orientation for
developers/designers, zero project code. Built 2026-07-17 from a client project's
prototype handoff.

- **Mechanics:** when active, `TemplateRenderer::partial()` and
  `HtmlView::renderPartials()` (body level) wrap every partial's output in
  comment markers `<!--z77p:partials/intro-->…<!--/z77p-->` (`PartialLabels::wrap`);
  the overlay script `partial-labels.js` (shared asset, auto-registered by
  `LayoutManager::initialize()`) pairs the markers, measures each partial via a
  DOM Range and floats a label at its top-left corner (nested partials indent by
  depth; debounced reposition on resize + body ResizeObserver).
- **Gate (`PartialLabels::active()`, all three required, PARTIAL-LABELS-002):**
  `DEBUG` **AND** session role >= admin **AND** the per-user preference
  `partial_labels[viewArea]` on the `BackendUser` (`UserPreferences`, view area =
  request module key, ADR-022). Each user toggles the overlay for themselves —
  two simultaneously logged-in admins can have opposite states. The DEBUG part
  is load-bearing: under DEBUG the page cache is bypassed, so markers/script can
  never be cached into visitor pages (second net: admin sessions never enter the
  shared PageCache at all — [`cache.md`](cache.md) CACHE-ADMIN-001). Inactive →
  output byte-identical (verified).
- **Toggle:** section «Entwicklung» in the frontend admin overlay
  (`adminOverlay` partial; the section is rendered only for admins under DEBUG,
  `AbstractFrontendController` injects `overlayDev`) — a plain form POST to
  `AdminPanelController::togglePartialLabelsAction`
  (`/frontend/main/admin-panel/toggle-partial-labels`, role ADMIN via
  frontendConfig, CSRF via the `#[Csrf]` attribute checked by `AccessGuard`,
  303 back to the originating page). No JS — the reload is what makes the labels appear/disappear. The
  backend has NO toggle (v1): backend-area labels stay off until a switch is
  added there; the preference structure already supports it.
- **Resilient:** a missing `partial-labels.js` deployment logs an error and the
  tool stays off — it never takes a page down.

## rules

- When outputting variables in templates → MUST use `e($value)`; MUST NOT call `htmlspecialchars` directly
- When using `raw()` → MUST be justified inline at the call site (trusted HTML only)
- When handling Fetch mode → MUST render only `$main`; MUST NOT render the full document skeleton
- When naming a view variable of a page → MUST NOT use a name the skeleton prints: `head`, `css`, `jsHead`, `jsFooter`, any body section (`header`, `main`, `footer`, `flash`, `messages`, `preview`, `adminOverlay`, …) and the skeleton's own layout variables. A section of that name wins over the variable; an unchecked slot would print it. When writing a skeleton → MUST print an optional slot only as a string (`is_string($x ?? null) ? $x : ''`) (VIEW-SKELETON-NAMES-001)
- When writing a template → MUST NOT fetch standard context yourself (`AbstractBaseController::html()` injects it)
- When naming a context key → MAY use any name; the three render scopes (`TemplateRenderer`, `EmailService`, `StylesheetManager`) keep their locals behind the `z77Tpl` prefix so nothing is shadowed. When touching one of those scopes → MUST keep the prefix AND `EXTR_SKIP`: dropping the prefix silently swallows a same-named key, dropping `EXTR_SKIP` lets a key decide which file is included (resolved 2026-08-07, was MEM-003 + review-create-css B1)
- When placing an action template or controller-owned partial → MUST nest it under `res/view/templates/{Group}/{Controller}/`, mirroring the controller namespace; MUST NOT place it flat by controller base name
- When adding a controller-owned partial via `addPartials()` → MUST prefix the path with the group (`'Content/NavigationController'`); module-wide partials stay flat under `partials/`
- When a screen shows the installation's logo / brand mark → MUST render `partials/brandMark` from the `Z77\Shared` namespace and pass the block class the area styles; MUST NOT hard-code a wordmark or an `<img>` in the template (that is what left `z77` sitting in three templates until 2026-08-11) and MUST NOT introduce a brand config value — a project overrides the one partial. The logo
  the mark may show comes from ONE module through the class registries `brandLogo` (inlined,
  `'logo' => true`) and `siteLogo` (a public address, `'siteLogo' => true`) — MUST NOT declare
  either twice, and MUST NOT let a `SiteLogoSource` answer an address that is not a same-origin
  path (`SiteLogo::isLocalPath()` refuses it, the wordmark shows)

## see also

- [`stylesheet.md`](stylesheet.md) — `LayoutManager::addCss` / asset pipeline details
- [`fetch.md`](fetch.md) — Fetch-mode skeleton + JS architecture
- [`messages.md`](messages.md) — `flashMessages` / `popupMessages` partials, container ids, BEM classes for both backend (`be-` prefix) and frontend (`fe-` prefix)
- [`documents.md`](documents.md) — `mediaUrl('root-slug/folder-slug/file.ext')` global helper for DMS-managed image URLs in templates (`e()`-escape + null-guard)
- [`forms.md`](forms.md) — `partials/publicForm` renders a whole form from its declaration; a project template that replaces it must keep the `data-*` attribute contract the framework JS binds to

## known issues

- **VIEW-SKELETON-NAMES-001** — resolved 2026-12-05 (reported by a client project, F-20). A skeleton receives the controller's view variables beside its sections, and printed its optional slots unchecked: a project's array `$messages` showed «Array» plus a warning. The slots a project can collide with now print a string only (`is_string($x ?? null) ? $x : ''`): frontend `html-default-skeleton` (`header`, `main`, `footer`, `flash`, `messages`, `preview`, `adminOverlay`), backend bare / guest / shell (`flash`, `messages`), member default / shell (`flash`). The names stay reserved — see `## rules`.
- **LAYOUT-FETCH-SKEL-001** — resolved 2026-11-02 (owner's test on a real installation). A module without its own `html-fetch-skeleton.tpl.php` answered every fetch that reached one of its pages with a 500: module-member's login, after the browser followed a redirect in fetch mode. `LayoutManager` now falls back to the one in `Z77\Shared`; a module's own still wins. Open: such a fetch receives the login page's `main` as its answer, not a signal that the session ended; a caller that wants one needs the guard to answer an envelope.
- **PARTIAL-LABELS-001** — built 2026-07-17 (see «partial labels» section). Verified: gate
  matrix (flag/DEBUG/roles) + marker wrapping via CLI harness against a client project's
  templates; live guest request with flag set stays marker- and script-free. Open: visual
  pass of the overlay itself as an admin (labels position/indent/resize) — one panel-toggle
  click away. Fetch-injected partials carry markers too, but the overlay repositions only on
  resize/body-size changes; usually the popup resize triggers it, no dedicated hook (v1).
  _The global-flag gate described here was replaced by PARTIAL-LABELS-002; the visual pass
  stays open._
- **PARTIAL-LABELS-002** — rebuilt 2026-07-18. The global flag
  (`data/framework/partial-labels.flag` + backend service-panel toggle) became a
  **per-user, per-viewArea preference** (`UserPreferences::partial_labels`, stored on the
  `BackendUser`): each admin decides for themselves, concurrent admins are independent.
  Toggle moved into the frontend admin overlay (form POST, no JS, only rendered under
  DEBUG); backend toggle, flag file, and `PartialLabels::flagFile()/flagSet()` removed —
  a leftover flag file is inert and can be deleted. Gate now DEBUG AND admin AND
  preference (see «partial labels» section). Verified via CLI gate-matrix harness.
  Bauplan: [`../03-development/partial-labels-preference-bauplan.md`](../03-development/partial-labels-preference-bauplan.md).

## pending

- Backend toggle for the partial-label overlay (the preference structure already supports it; v1 has the switch only in the frontend admin overlay).
