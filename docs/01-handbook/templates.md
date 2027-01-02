# Templates

**Status:** `[CURRENT]`
**Last updated:** 2026-05-02 · API sections checked against the code 2026-11-15

---

## How templates are filled

`AbstractBaseController::html(array $context)` injects variables into every template.
The context is passed through `LayoutManager` → `HtmlView` → `extract()`.

Context keys may carry any name. The render scope holds only prefixed locals
(`$z77TplPath` / `$z77TplContext`) besides `$this`, so nothing a controller passes can be
shadowed by the renderer's own variables.

---

## Template location (group-nested)

Action templates and controller-owned partials mirror the controller's physical
location — the view tree matches the controller tree (ADR-005, revised
2026-06-02):

```text
src/Ui/Controllers/{Group}/{Controller}.php
res/view/templates/{Group}/{Controller}/{action}Action.tpl.php
```

Examples:

```text
res/view/templates/System/DashboardController/overviewAction.tpl.php
res/view/templates/Content/NavigationController/listAction.tpl.php
res/view/templates/Main/IndexController/homeAction.tpl.php
```

- The action template is resolved automatically by `LayoutManager` from the
  controller's namespace group + base name — no manual wiring.
- Controller-owned partials add the same prefix explicitly:
  `addPartials('edit', 'Content/NavigationController', self::NAMESPACE)`.
- **Module-wide partials stay flat** under `templates/partials/` (header,
  footer, head/, flashMessages, …) — they are not controller-bound.
- Controller layout configs follow the same nesting:
  `src/Ui/Config/{Group}/{controller}Config.inc.php`.

Group nesting prevents collisions: two controllers with the same base name in
different groups (`Content\NavigationController`, `System\NavigationController`)
get distinct template and config paths.

---

## Templates contain no logic

`.tpl.php` files are pure templates. They contain display markup with variable output (`<?= e($x) ?>`) and trivial control flow that drives *display variants* (`foreach`, `if` around markup variations). Nothing else.

**What does NOT belong in templates:**

- **Defensive guards** (`if (empty($x)) return;`) — belong in the controller or in layout routing.
  *Example: the previous `if (empty($authUser) || !$authUser->isLoggedIn()) return;` in the backend header was a guard against an unauthenticated render context. The proper fix is a separate layout for unauthenticated pages, not a template-level escape hatch.*
- **State synchronisation** (inline `<script>` that syncs `localStorage` with server state, etc.) — belongs in the JS asset file or as a `data-*` attribute set server-side.
  *Example: the previous `<script>` block in `html-default-skeleton.tpl.php` that mirrored `$userPreferences` into `localStorage`. Replaced by `data-be-palette` / `data-be-theme` attributes on `<html>`, set directly from controller-provided context.*
- **Domain logic** (URL construction, active-state detection, ref resolution, palette token lookup) — belongs in a service or view helper.
- **Transformations / computations** (bool→string conversion, ternary chains beyond simple display, format calculations) — belongs in the controller, which passes the finished view model to the template.
  *Example: `$context['beTheme'] = $userPreferences->isDarkMode() ? 'dark' : 'light';` is set in the controller. The template only writes `<?= e($beTheme) ?>`.*

**Why:** Logic in templates is not testable, not reusable, and obscures the render path. Templates should be "dumb" — they receive a finished view model and render it. When a template has a conditional, it must control a *display variant*, not *what happens*.

**How to apply:** When writing or reviewing a `.tpl.php` file, question every `if`, every `?:`, every function call: *Is this display or is this logic?* Logic moves to service / controller / view helper. Inline `<script>` blocks are a smell — they belong in asset files.

---

## Always-available variables

Every partial and action template receives these automatically — no manual passing needed:

| Variable | Type | Source |
|---|---|---|
| `$navigationService` | `NavigationService` | DI singleton |
| `$navigation` | `?Navigation` | current matched entry, `null` on convention routes |
| `$language` | `string` | `'de'`, `'fr'`, … |
| `$metaData` | `?MetaData` | resolved from `$navigation->getId()` + `$language`, `null` if no entry |
| `$languageSwitch` | `array` | the language links (empty where the account decides the language, ADR-056) |
| `$seo` | `SeoLinks` | canonical + alternate links, built on first read |
| `$site` | site identity | name / logo of the installation for this language |
| `$pagePreview` | `PagePreview` | the picture of a link preview; `->image()` has `url`, `width`, `height`, `alt`, or is `null` |
| `$csrfToken` | `string` | the form token |
| `$clientI18n` | `array` | the strings the client scripts need |

Action-specific variables are merged on top via `return $this->html(['key' => $value])`.
The list is `AbstractBaseController::html()`'s; read it there when in doubt.

The 404 page and every `#[Stateless]` page are rendered without a session and without a signed-in
person: a layout partial that reads either asks `DI::getRequest()->isStateless()` first. How a project
replaces the 404 and 500 pages: [`routing.md`](../topics/routing.md) «error pages».

---

## NavigationService API

```php
$navigationService->getBySlot('frontend-main')              // Navigation[] — active entries of a slot
$navigationService->getChildren($entry)                      // Navigation[]
$navigationService->findByPath('/about')                     // ?Navigation
$navigationService->getCurrent()                             // ?Navigation (same as $navigation)
$navigationService->isActive($entry)                         // bool — is it the current (UI) entry
$navigationService->urlFor($entry)                           // string — canonical public URL (alias, else 4-tuple path)
$navigationService->findMetaData($navigation->getId(), $language)  // ?MetaData
```

---

## Entity fields

**Navigation**
```php
$entry->getId()          // ?int
$entry->getName()        // string
$entry->getKey()         // ?string (stable seed key, ADR-050)
$entry->getUrl()         // string (canonical path — for the public URL use urlFor())
$entry->getModule()      // string
$entry->getGroup()       // string
$entry->getController()  // string
$entry->getAction()      // string
$entry->getSlot()        // string (`{module}-{slotKey}`, e.g. `frontend-main`; ADR-022)
$entry->getParentId()    // ?int (parent entry id; null = top-level root)
// children: use $navigationService->getChildren($entry) — there is no entity children accessor
```

**MetaData**
```php
$metaData->getTitle()          // string
$metaData->getDescription()    // string
$metaData->getThemeColor()     // string
$metaData->getApplicationLd()  // array (JSON-LD data)
$metaData->getImageId()        // ?int — never print it, ask $pagePreview->image()
$metaData->getImageAlt()       // string — likewise
$metaData->getLanguage()       // string
$metaData->getNavigationId()   // ?int
```

---

## Output escaping

Always use `e()` — never `htmlspecialchars()` directly:

```php
<?= e($entry->getName()) ?>
<?= e($metaData?->getTitle() ?: 'Fallback') ?>
```

For trusted HTML: `<?= raw($html) ?>`

### `brText()` — escaped flow text with hand-placed, viewport-aware breaks

German marketing copy often needs hand-placed line breaks whose position differs
per viewport. `brText()` keeps the copy an escaped plain string (stored in
controller data arrays, not as markup) and turns a small set of fixed markers
into break tags at output time. It escapes the whole string exactly like `e()`
first, then substitutes only these tokens — XSS safety is identical to `e()`.

| Marker | Output | Break on |
|---|---|---|
| `[br]` | `<br>` | every viewport |
| `[br-m]` | `<br class="z77-br--m">` | mobile only (≤ 767px) |
| `[br-d]` | `<br class="z77-br--d">` | desktop side only (≥ 768px, incl. tablet) |
| `[shy]` | `&shy;` | soft-hyphen wrap hint (only when the line wraps there) |

```php
// controller: plain escaped string, markup-free
'copy' => 'Frisch saniert:[br-d]Die Musterstrasse 1–9[br-m]am See',
```
```php
// template: opt in per output site
<?= brText($card['copy']) ?>
```

Opt in per output site — `e()` everywhere else; a template only changes
behaviour when it switches to `brText()`. **Flow text only:** never in attribute
values (`aria-label`, `title`, `alt`) or at `nl2br()` sites. The
`z77-br--m` / `z77-br--d` visibility is a CSS contract owned by the consuming
project — see [`../topics/css-frontend.md` → responsive text breaks](../topics/css-frontend.md#responsive-text-breaks-z77-br).

---

## IDE type hints

Templates receive variables at runtime — the IDE cannot infer them statically.
Add `@var` hints at the top of the file to suppress false errors and enable autocomplete:

```php
<?php
/** @var \Z77\Core\Services\NavigationService $navigationService */
/** @var \Z77\Shared\Entities\Navigation|null $navigation */
/** @var \Z77\Shared\Entities\MetaData|null $metaData */
/** @var string $language */
?>
```

Only declare what the template actually uses.

---

## Navigation slots

A navigation tree root carries a **slot** — a render area declared in the module config
(`navSlots`, [ADR-022](../02-decisions/adr-022-view-areas-and-nav-slots-in-module-config.md)).
The slug used in data and templates is `{moduleKey}-{slotKey}`. `module-frontend` declares:

| Slot | Usage |
|---|---|
| `frontend-main` | Main navigation (header) |
| `frontend-meta` | Footer links |
| `frontend-route` | Pages with an address but no menu place (e.g. `/thanks`) — rendered nowhere |

A slot renders only where a layout template calls `$navigationService->getBySlot('{slug}')`;
an unknown slot throws (`UnknownNavigationSlotException`). A project adds a slot by overriding
the module config's `navSlots` and adding one render call. Detail:
[`../topics/navigation.md`](../topics/navigation.md).
