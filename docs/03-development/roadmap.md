# Roadmap

**Last updated:** 2026-06-06 · milestones and status note 2026-12-20

> The sections from «Priorities of 2026-06» down are a snapshot of 2026-06 and are kept as
> history. What is open today: [pendenzen-2026-11-12.md](pendenzen-2026-11-12.md) and each
> topic's `## pending`.

## Milestones

| Milestone | Status | Description |
|---|---|---|
| M1 — Documentation Structure | `[DONE]` | Docs structure set up, lifecycle defined |
| M2 — Request Lifecycle & Routing | `[DONE]` | View Layer + Asset Pipeline + Cache + Auth + Navigation |
| M3 — Framework Core | `[DONE]` | PHP structure, autoloading, routing — code integrated and reviewed |
| M4 — First Production Use | `[DONE]` | Integration into a live project — client websites run on the web stack (1.x on Packagist since 2026-07-15) |
| Release 2.0.0 — Business Suite | `[DONE]` 2026-11-20 | First release with the business suite on Packagist: `persistence-doctrine`, `module-vat`, `-contact`, `-mandator`, `-financial`, `-article`, `-debtor`, `-order`, `-receipt`, `-mailing`, `-creditor`, `-member`, `-api` and `kibot` (14 new packages, 19 split targets); the web stack moves to 2.0.0 with them (breaking changes since `1.6.0`: [`upgrade-1.6-to-2.0.md`](upgrade-1.6-to-2.0.md), `CHANGELOG.md`). Precondition met 2026-11-19: the suite runs in production on the owner's own server. The manual explains only the Packagist installation now (D5). Plan, decisions D1–D5 and the after-tag steps (skeleton, clean-folder check, live projects): [`release-2.0.0-bauplan.md`](release-2.0.0-bauplan.md). |
| P7b — stock management | built 2026-12-20, owner's live test and release open | The stock behind the orders: movement journal, Lager › Bestand / Bewegungen / Inventur, manual movements, cost price, «Lager in Betrieb nehmen», «Bestand per Stichtag» ([plan](p7b-stock-plan.md), [article.md](../topics/article.md) «stock in short») |

## History

The git history of this repository starts at the public release (2026-07-15); the work before it
lived elsewhere and is recorded here so the start is not lost (owner 2026-11-20).

| Date | Event |
|---|---|
| 2025-10-16 | The start: the owner joins GitHub and takes the first steps with git — the bootstrap, nothing else yet. Successor of the Webdreams framework wdv-6.2.2. |
| 2025-10-22 | First commit on GitHub (owner's contribution graph). |
| 2026-04-06 | First recorded architecture decision ([ADR-001](../02-decisions/adr-001-bootstrap-minimal-dependencies.md), bootstrap with minimal dependencies). |
| 2026-07-09 | Monorepo and the first split repos created under `z77-ch`. |
| 2026-07-15 | 1.0.0 — public on GitHub and Packagist (kernel, web modules, docs, skeleton). |
| 2026-11-20 | 2.0.0 — the business suite published (19 packages). |
| 2026-11-20 | 2.1.0 — logo set-up window, backend session lifetime and «Auf diesem Gerät angemeldet bleiben», the pending state for every server action; `dev-main` aliased `2.x-dev`. |
| 2026-11-22 | 2.1.1 — backend shell: the rail starts directly under the action cell (SHELL-RAIL-TOP-001), the action cell's menu grows with its longest item (SHELL-ADD-WIDTH-001), no sideways scroll on a phone. |
| 2026-12-12 | 2.2.0 — the VAT return end to end, the newsletter module (first tag), contact groups, «Spalten», dunning, content cards; the security release after the external review (Codex / GPT-6, packages 01–09) and the own verification. Full run `all` on 2d03b52b: 130 harnesses, 128 ok, 2 known reds (SHELL-MENU-TOP-001, TEST-PDF-RENDER-FLAKE-001). |
| 2026-12-12 | 2.3.0 — DMS image variants: quality setting, progressive JPEG, sharpening switch, rebuild CLI (DMS-VARIANT-QUALITY-001; built in a worktree beside the security release, merged after 2.2.0). Groups dms + content + module-newsletter on the merge 43643f5b: 25 harnesses, 25 ok. |
| 2026-12-13 | 2.3.1 — hand check of 2.3.0 on z77.ch and the owner's decisions: upload row wraps the reason, one summary flash, camt ZIP summary, «ohne MWST» for a non-VAT mandator's receipt (RECEIPT-VAT-002), admin `xl` at q 82, guard unsets `Expires`, PDF browser budget, shell harness follows RAIL-ALIGN-001 (SHELL-MENU-TOP-001 and TEST-PDF-RENDER-FLAKE-001 closed). Runs: module-debtor 833/0, module-receipt 205/0, upload-component 125/0, core-js-windows-browser 100/0, dms + content harnesses touched 7/7, file-delivery-browser 3× green. |
| 2026-12-13 | 2.3.2 — a `public` FileResponse / ByteSourceResponse drops the session limiter's `Expires` and `Pragma` (DMS-PUBLIC-CACHE-001 addendum 2, seen on the first /media hit after the 2.3.1 deploy). Tagged on 7eace31c, the commit z77.ch deployed; changelog cut in the commit after. dms-active-content-flow 52/0, file-delivery-policy 2700/0, file-response-range 75/0. |
| 2026-12-15 | 2.4.0 — a project sets its PDFs in its own fonts (PDF-FONT-002): a font per role in `pdfConfig`, the converter `z77-pdf-font`, the QR-bill's payment part pinned to Helvetica. pdf 63/0, creditor-recognition 94/0, module-order 175/0, module-mandator 171/0, module-financial 602/0, module-creditor 248/0, module-debtor 833/0. |
| 2026-12-15 | 2.4.1 — no text in capitals in any module (ADR-051 addendum 2026-12-15): `text-transform: uppercase` and its letter-spacing removed, small labels one size up, the PDF preview stamp reads «Vorschau». No harness run (owner: no long tests for a text and style change); owed: module-debtor P3E1 (PDF-STAMP-CASE-001). |
| 2026-12-15 | 2.4.2 — backend look (owner): the frontend / backend switch is an icon button with icons and a check mark in its menu (`ViewAreaIcons`); in Schwarz-Weiss the active tab is white on black and the first tab's fill stands flush with the cards (VIEWTABS-SW-001). Template and CSS only, no harness run. |
| 2026-12-15 | 2.4.3 — backend lists (owner): no magnifier and no ↕ in a column head, one arrow at the sorted column on the title's inner side (LIST-FIND-HIDE-001, LIST-SORT-SIGN-001, LIST-ALIGN-001); «Kd-Nr.» and «Re-Nr.» in every list (LIST-TITLE-001); the order window's address selects start with «Adresse». No harness run (owner: titles, texts and CSS only); owed: the adapted checks, listing.md `## pending`. |
| 2026-12-15 | 2.4.4 — backend look (owner): one title per fact and a capital first letter in every list (LIST-TITLE-001 — «Kunde», «Von», «Zeitpunkt», «Reihenfolge»); the action button left-aligned, area name, button, rail-top selection and menu on one line (ACTION-CELL-LEFT-001). Titles, texts and CSS only, no harness run; owed: the adapted checks, listing.md `## pending`. |
| 2026-12-15 | 2.5.0 — sign-in log (owner): every sign-in, refusal and change of access of the backend, the members and the app in `logs/access*-YYYY-MM.jsonl`, 12 months, screen Stammdaten › System › Anmeldeprotokoll; alarm mails `accessAlarm` (many refusals, copied device) and `errorAlarm` (error 500), both without a recipient until one is named ([access-log.md](../topics/access-log.md)). 22 harnesses green; owed: both mails on a real host. |
| 2026-12-15 | 2.6.0 — Service › Logs (owner): download the files in `logs/`, SUPER_USER only, without the raw statistics ([backend.md](../topics/backend.md) `LogFileController`); the upload hint no longer reads 20 MB as 2 MB. Four harnesses green. |
| 2026-12-15 | 2.7.0 — demo installation (owner): `isDemo` in systemConfig, seeded true, missing = real ([bootstrap.md](../topics/bootstrap.md)); every PDF stamped «Demo» over its content ([pdf.md](../topics/pdf.md)), the QR-bill with a sample IBAN ([debtor.md](../topics/debtor.md)), «Demo» in the top bar. pdf 71/0, fresh-install-setup 25/0, module-debtor 835/0. |
| 2026-12-16 | 2.7.1 — the user menu names the release instead of the commit (owner): from the git tag in the deploy stamp, on a Packagist project from Composer ([packaging.md](../topics/packaging.md) `## build stamp`). Checked with throwaway data, no harness run. |
| 2026-12-16 | 2.8.0 — newsletter (owner): column «Versand», the window opens on «Versand» after planning or sending, the send window proposes now + 5 minutes and Enter never sends at once; «Briefanrede» per subscriber with `{briefanrede}` and the CSV column, migration `Version20261216120000` ([newsletter.md](../topics/newsletter.md)). module-newsletter 370/0, module-newsletter-subscribers 87/0, module-mailing 162/0. |
| 2026-12-16 | 2.8.1 — two fixes (owner): the green button in «Senden …» sends at the time in the field, «Sofort senden» is its own button ([newsletter.md](../topics/newsletter.md) NEWSLETTER-SENDTIME-001); the ⋮ of a list row is centred ([css-backend.md](../topics/css-backend.md) ROW-MENU-CENTRE-001). module-newsletter 371/0; the ⋮ measured in Chrome on a test page. |
| 2026-12-18 | 2.9.0 — the marketing record ([ADR-063](../02-decisions/adr-063-marketing-record.md), owner decisions 2026-12-17, build plan stages 1–8): one record per address decides who gets a newsletter (advertising only with a yes), the page `/mail-einstellungen/<token>`, the screen «Marketing-Datensätze», the section «Marketing» in the contact dialog; the sources «Kontakte» / «Members» removed, source contract v1.2. Group `mail`, module-contact 281/0, module-debtor --from=CN 23/0, module-creditor 248/0, module-order 175/0, group `sales`. |

## Open items — prioritized list

The swept, prioritized list of every topic's `## pending` (owner looks, owner decisions, ready to build, known limits): [pendenzen-2026-11-12.md](pendenzen-2026-11-12.md). The topic docs stay the source of truth.

## Priorities of 2026-06 (vor Publikation) — historic snapshot

1. **Backend Dashboard** — Dashboard-Controller als erster geschützter Bereich
2. **Backend Features** — Clear-Cache-Button, Debug-Toggle (gehören zum Dashboard)
3. **Active-State-Detection** — Navigation-Entry im Menü markieren
4. **DESIGN-V001** — CSS-Pipeline-Entscheid: `styles.tpl.php` Statics vs. Pipeline
5. **Code Reviews** — CacheManager, packages/kernel/shared, packages/kernel/persistence, module-frontend
6. **Niedrig-Cleanups** — `routingLog`, `SECRET_HASH_FILENAME`, Doctrine-Stubs, Driver.php Duplikat

7. **AUDIT — discoverable single source** — verify the config principle from
   [conventions.md](../01-handbook/conventions.md#configuration--semantically-discoverable-single-source)
   (introduced with ADR-013/i18n) is carried through the rest of the framework:
   no scattered duplicate config values, every global setting under a semantically
   named source. One-time framework-wide pass.

→ Detailed triage process and idea backlog: [triage.md](triage.md)

## i18n / Translation — Status (2026-06-05)

First production project needs `de` + `fr`. Built and verified live this session.
Per-area detail + rules live in the topic docs; this is the resume overview.

**Done:**
- **Language policy (ADR-013)** — central `config/i18n` (`defaultLanguage` + `languages`), `I18n` service, installer-generated config, scattered `DEFAULT_LANGUAGE` constants removed, URL language segment validated against the whitelist. → [`i18n.md`](../topics/i18n.md)
- **Frontend language switch** — per-module `languages` opt-in (frontend `['de','fr']`), session persistence (URL prefix sets + remembers, prefix-less reads session), content language fallback (`ContentService::find`), switch button (topbar + mobile overlay) with dedicated SCSS. `home`/`about` translated to `fr`.
- **Translation layer (ADR-014)** — UI strings via `t()` + per-language dictionaries (`data/framework/i18n/{lang}.json`); URL slug translation via `SlugTranslator` + `localizedUrl()` (canonical=default, inbound localized→canonical before routing, outbound canonical→localized for links), debug-validated slug tables. → [`translation.md`](../topics/translation.md)
- **Popup close hardening (POPUP-CLOSE-001)** — backdrop click no longer discards an edit. → [`fetch.md`](../topics/fetch.md)
- **Popup ESC (POPUP-ESC-001, 2026-06-07)** — kept ESC as a deliberate close shortcut (by decision, no code change); both `[data-popup-close]` and ESC are accepted discard paths, only the backdrop click is excluded. → [`fetch.md`](../topics/fetch.md)
- **JS-side i18n (JS-I18N-001, 2026-06-06)** — `core.js` runtime strings (close labels, connection/script-load errors) now read the single-source dictionary via the `_Z77.core.i18n` channel; the server inlines the JS-facing subset (`js.*` + `common.close`) as a `data-z77-i18n` JSON island in `<head>`. Inline chosen over a fetch endpoint (no round-trip/race/route). → [`translation.md`](../topics/translation.md)
- **Backend content editing-language mode (CONTENT-LANG-001, 2026-06-06)** — `/backend/content/content/list` filtered to one editing language (session-sticky, `?language=` only switches; key `backendContentLanguage`), prominent `be-lang-switch` banner + `be-lang-tag`; new documents inherit the mode language. Chosen over the frontend URL-prefix (which would drive the backend UI language). Reusable pattern for metadata. → [`content.md`](../topics/content.md)
- **Backend metadata per language (CONTENT-LANG-001, 2026-06-06)** — `MetaDataController` adopts the same editing-language mode: the "by navigation point" list is scoped to the active language (status per language), the `?env=` filter is preserved across switches, new records inherit the mode language. → [`metadata.md`](../topics/metadata.md)
- **SEO single-form 301 + canonical/alternate (2026-06-07)** — non-default-language pages reached via a canonical slug `301` to the localized form (`Request` → `LocalizedRedirectException` → `Bootstrap` `RedirectResponse`, fired only after a route match so it can't 404); head carries self-canonical + `hreflang` alternates + `x-default`. → [`translation.md`](../topics/translation.md)
- **Per-module subset validation (2026-06-07)** — `getModuleLanguages()` fails fast when a declared (non-empty) `languages` set omits the default language. → [`i18n.md`](../topics/i18n.md)

**Open (resume here):**
- **ROUTE-DYN-001 — dynamic friendly detail routes (slug capture)** — a clean public URL such as `/referenzen/musterstrasse` resolving to one detail action with the slug. **Update 2026-11-15:** the core shipped with ADR-015 (NavigationAlias + content slugs, `getSlugs()`); the rest is deferred until the first real detail-page controller — current state in [`routing.md`](../topics/routing.md) ROUTE-DYN-001.
- **AUDIT — discoverable single source** (priority 7 above) — framework-wide pass.

## M2 Detail — Request Lifecycle & Routing

| Task | Status |
|---|---|
| ADR-003 Response Objects | `[DONE]` |
| ADR-004 Dispatcher | `[DONE]` |
| Navigation entity moved to `packages/kernel/shared/src/Entities/` | `[DONE 2026-04-28]` |
| Navigation-Routing (JSON + CacheManager + Router + Request guard) | `[DONE]` |
| RequestMode — Page / Fetch (replaces IS_AJAX_HTTP_REQUEST) | `[DONE 2026-04-28]` |
| Language extraction before routing (`extractLanguage()`) | `[DONE 2026-04-28]` |
| Installer: data files (`data/framework/routing/`, `data/framework/auth/`) | `[DONE 2026-04-28]` |
| View Layer Bugs (BUG-V001–V008) | `[DONE 2026-04-29]` |
| Asset Versioning Refactor — `AssetVersionService`, MIN/VERSION removed | `[DONE 2026-04-29]` |
| Baukasten Layout — dynamic body sections in HtmlView | `[DONE 2026-04-29]` |
| Template helpers — `e()`, `raw()`, `replacePlaceholders()`, `partial()` | `[DONE 2026-04-29]` |
| Page Cache — ETag/304/atomic write/HEAD/RFC 7232 | `[DONE 2026-05-01]` |
| Navigation-Service `getByTag()` — menu rendering (since replaced by slots, `getBySlot()`, ADR-022) | `[DONE 2026-05-01]` |
| MetaData — title/description/structured-data in templates | `[DONE 2026-05-02]` |
| Auth — LoginUser, AuthService, LoginController, module-backend | `[DONE 2026-05-02]` |
| Installer — rewritten (instance pattern, full error handling) | `[DONE 2026-05-03]` |
| Code Reviews — DI, Router, FileFinder | `[DONE 2026-05-03]` |
| Active-state detection | `[OPEN]` |
| CSS-Pipeline decision (DESIGN-V001) | `[OPEN]` |
| Backend Dashboard + Cache/Debug controls | `[OPEN]` |
