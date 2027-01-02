# Changelog

All notable, user-visible changes to the z77 framework and its packages are recorded here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[Semantic Versioning](https://semver.org/).

This file starts on 2026-11-15. Earlier history lives in the git log and in the topic docs
([`docs/topics/`](docs/topics/) — each area's decisions, resolved issues and dates).

**How entries are added:** one line per user-visible change, written in the SAME commit as the
change, under `## [Unreleased]` in the matching group (Added / Changed / Fixed / Removed /
Security / Docs). Name the package or area first. No commit hashes, no client names. At a release the
`[Unreleased]` block becomes `## [x.y.z] — YYYY-MM-DD`.

## [Unreleased]

### Added

- **kernel, module-backend, module-dms — the preview picture of a page (`og:image`) is chosen in the metadata.** The window «Metadaten» has
  «Vorschaubild» (the media picker: upload, or a copy from the Drive) and «Bildbeschreibung», per page and language. A page without a picture
  shows the one of the same page in the default language, then the start page's, then `site.image` as before. A detail page passes its own as
  `previewImage` in the `html()` context. The pictures lie in one fixed folder, `SEO › vorschaubilder`, made with the first one, as JPG of
  1200 × 630; another size: `dmsConfig['previewImageSize']`. No migration, and nothing changes without module-dms. A project that overrides
  `dmsConfig.inc.php` as a whole or `partials/head/social` adds a line, and the context key `pagePreview` is taken; see the upgrade notes in
  [`dms-images.md`](docs/01-handbook/dms-images.md).
- **module-dms — pass-through types: a listed folder can take a file unchanged.** A fourth file, `passTypesConfig.inc.php`: partition → name →
  `ext` (from a fixed set: `gif`, `webp`, `jpg`, `png`, `mp4`, `json`), `label`, `maxBytes`; the name stands in a folder's list beside image and
  video types. For an animated GIF, an animated WebP, a film without configured sizes or a Lottie animation: stored as it came, nothing computed, no crop.
  Where a list has a video type every MP4 is still judged by it, where it has an image type every still picture becomes one; a
  list that claims otherwise is a config error at load. The upload rules are not widened: SVG, HTML and every kind outside the set
  are config errors. `json` takes Lottie animations only; one that carries
  script (expressions), an address of any form or HTML is refused. A file that replaces a passed-through one is read by the same type, in every folder. New template helper `mediaFile()`. The picker and the Drive's upload
  window show a third line, «Unverändert: …»; the kernel's `ImageHint` has a new optional list `skip`. A project without such a type notices nothing. No migration. How to:
  [`dms-images.md`](docs/01-handbook/dms-images.md).
- **module-dms — the folder of a content area.** `Content\ContentAreas` knows the folder of one slot of a content blueprint,
  `<content partition>/<page slug>/<slot key>`, and of a content document without a blueprint, `<content partition>/<slug>`:
  `folder()` makes it, `find()` looks it up. A page slug or slot key that is no folder name (a–z, 0–9 and `-`) is refused; the new
  health line `dms.content-areas` names such slots. The folder of a declared page or area can no longer be renamed or moved in the
  Drive, also by a super user. New `ModuleDrive::folderAt()` / `findAt()`: folders by slug path. No migration.
- **module-dms — the media picker opens on a content area.** `partials/mediaField` takes `area` (`slug`, `slot`): «Auswählen …» goes to
  the new `drive/pick-area` (EDITOR). Opening it makes nothing: the area's folder comes with the first file of a person who may
  write there (upload, a copy from the Drive, a film). `accept` knows
  `video` beside `image`, and narrows the choice inside a fixed folder too. A project with its own role list for the Drive adds
  `pickAreaAction`.
- **module-dms — pictures of an existing site are taken over as they are.** `ContentAreas::adopt($id, $slug, $slot)`, for a project's
  one-off script, moves a stored document into the folder of its content area without computing anything and marks it «Alter Stand».
  Neither the Drive nor `dms-rebuild-variants.php` computes it (reported as `kept`); it is computed when a person chooses it in the
  picker of that folder, adjusts it or replaces its file. The public address changes with the folder. New field `kept` on the
  document, no migration. How to: [`dms-images.md`](docs/01-handbook/dms-images.md).
- **module-dms — a project can keep the Drive from recomputing waiting pictures.** `dmsConfig['recomputeWaitingImages']`, default `true`;
  `false` for a project whose templates still read the old variant names: no bar with «Neu rechnen», no recomputation after a folder move
  or a change of a folder's «Bildprofil». The marks at the rows stay; a move of documents and `dms-rebuild-variants.php` recompute as before.
  No migration.
- **module-dms — image types: pictures in the format, crop and quality of their slot.** A profile in `imageProfilesConfig.inc.php`
  that names `format` (`jpg` / `webp` / `png`) is an image type: its sizes share one aspect and are cut to it, with an optional
  `quality` per lossy format, `sharpen` as a step (`none` / `light` / `medium` / `strong`) and a `label` for the screen; the
  installation's base is `dmsConfig['imageTypeDefaults']` (JPG 60, WebP 75, `medium`). A JPEG, PNG or WebP is computed at the upload from the
  centre crop by `z77/imaging` and cleaned of metadata; the Drive previews stay as they were. Refused before anything is stored: above
  150 MP, a transparent picture into a JPG type. Marks in the row and the details: «Ausschnitt automatisch», «Kleiner als Bildtyp», «Typ
  passt nicht zum Ordner», «Fassungen fehlen», «Farben nicht umgerechnet». Malformed values throw when the config is read. New
  health line `dms.imaging`. Profiles without `format`, `imageVariantQuality`, per-size `q` and the boolean `sharpen` are unchanged. No migration.
- **module-dms — which folder takes which types stands in the config, by its path.** A third file, `folderTypesConfig.inc.php`:
  partition → `'projekte/*/kachel' => ['kachel-hoch', 'kachel-quer', 'kachel-video']`; `*` stands for exactly one folder, a written-out
  name beats it, subfolders inherit, a malformed file throws at load. A folder may allow several types; the server picks one from the file:
  a picture by its shape, a film by its orientation and the sizes it passes. What is not in the list is refused on every way in (also a PDF,
  an SVG, a GIF), naming what the folder takes; a slug is unique there regardless of the extension. A folder with documents is not
  renamed, moved or re-keyed when a list would change by it. A folder without a list behaves as before. New field
  `Document.transparent`. No migration.
- **module-dms — video types: a display video is one document with a checked MP4 and a poster per size.** `videoTypesConfig.inc.php`
  defines the sizes (`w`, `h`, a CSS `media` condition, exactly one size without) and an optional `fit`. The server converts
  nothing; `Videos\Mp4Probe` reads dimensions, turn and codec from the header (a file of several GB costs a few small reads) and refuses
  what browsers do not play everywhere, HEVC with the hint to export as H.264. Not every size needs a file. Files wait in the chunk
  staging, nothing is stored before «Übernehmen»; the video changes as a set (`Services\VideoTypeService`, `store()` for importers), an ordinary
  overwrite of it is refused. New field `Document.video`, activity action `document.video-changed`. Videos in a folder without a list stay plain files. No migration.
- **module-dms, module-backend — the Drive shows and serves the types.** «Dateien hochladen» names the types of the target folder;
  «Ordner bearbeiten» shows them read-only with the path of the config, and «Bildprofil» offers only profiles without `format`.
  **«Bild anpassen»**: crop, then a preview original against our version, format, sharpening, quality, and with several image types the select
  «Bildtyp»; after an upload with the switch «Bilder einzeln anpassen» for each picture in turn, later from the details and the ⋮. **«Neu
  rechnen»** recomputes pictures that wait after a move or a changed config. **«Video zuordnen»** opens after an MP4 upload: one file per
  size, a missing size named, the files that fit nowhere with the reason, the name; a taken name asks «Überschreiben». «Poster ändern» shows
  each file whole, one tab per size that has a file; one slider for all, each file gets its own frame. **«Video
  anpassen …»** opens the same window for a stored video. Every video has a camera icon. A slug taken in the target folder of a move gets the next free one.
- **module-dms, module-backend — the media picker opens on the element's folder.** `partials/mediaField` takes `slot` (the folder's id, named by
  the controller). «In diesem Ordner» uploads into it, pictures and MP4, large files in pieces; «Aus dem Drive» shows the pictures of the readable Drive that
  fit (search, folder filter, enlargement) and stores a copy with its own crop (`UploadService::copyFrom()`, activity action
  `document.copied`). A single fresh picture or video is chosen at once; a field that holds a video of the folder gets the missing
  size and another poster (`write` on the folder is enough, also for a colleague's video, and also to replace or remove a stored size;
  overwriting another video by its name takes `manage`, as every change in the Drive). `MediaField::refusal($id, ['slot' => …])` is the shared check for a
  host's save. Without `slot` the picker keeps its folder tree; in a folder with an image type its upload has the type line and
  «Bilder einzeln anpassen» too.
- **module-dms — the template helpers `mediaSrcset()` and `mediaVideo()`**, by path (string) or by document id (int, what a form field stores). `mediaSrcset('front/kacheln/see.jpg')` returns
  `{src, srcset, width, height, alt, caption}`, the same candidates as the content blocks: for an image type exactly its sizes, `null` when one is missing, never
  the original. `mediaVideo('front/slider/see.mp4')` returns `{sources, poster, width, height, fit}`: one source per configured size
  with its media condition, the size without one last; a size without a file is filled by a stored one, and when its shape differs a type
  without `fit` hands out `cover`. Both return `null` for anything `/media` does not hand out. Examples in `docs/01-handbook/dms-images.md`.
- **module-dms — `bin/dms-rebuild-variants.php` knows image types.** It decides them by the stored record (a second pass and an engine update
  write nothing), names the reason per row, reports two pictures on one address (`collision`), takes `--reencode`, records transparency with
  `--apply`, and lists folders whose stored profile names a type the config does not give them.
- **module-dms, module-backend — upgrade notes for image types, folder types and video types.** Nothing changes until a project
  writes the config. (1) Types are assigned by path in `folderTypesConfig.inc.php`; the name of a profile with `format` stored on a folder
  has no effect: run the rebuild as a trial run and settle the folders it lists BEFORE `--apply`. (2) `format`, `quality` and `label` are
  reserved keys in `imageProfilesConfig`, `label` and `fit` in `videoTypesConfig`: rename a size of that name. (3) A project that overrides `backendConfig` with
  its own role list for the Drive adds as `AuthRole::EDITOR`: `adjustAction`, `adjustApplyAction`, `adjustPreviewAction`, `adjustStageAction`,
  `adjustFileAction`, `adjustDiscardAction`, `pickCopyAction`, `pickChunkBeginAction`, `pickChunkAppendAction`, `pickChunkStatusAction`,
  `pickChunkStageAction`, `pickChunkAbortAction`, `pickVideoAction`, `pickVideoFrameAction`, `pickVideoApplyAction`, `pickVideoDiscardAction`; as
  `AuthRole::ADMIN`: `chunkStageAction`, `videoAction`, `videoFrameAction`, `videoApplyAction`, `videoDiscardAction`. (4) A host judges a saved id with
  `MediaField::refusal()`. (5) Image types need vips or Imagick for colour conversion (else GD, marked) and 300 s of time limit. Ctrl+F5 for `dms.css`, `base.css`,
  `upload.min.js` and the scripts under `documents/`. Handbook: `dms-images.md`, with «Migrating an existing project».
- **kernel (upload component) — a picture's target warns before sending, and a command may run after a partly refused run.** A new optional
  `ImageHint` (largest width / height, `opaque` for JPEG) on `UploadPolicy::$image` or on a target `<option>` (`data-upload-image`): a
  smaller picture shows «2000 px, verlangt 3300 px» in its row and is still sent, a transparent PNG / WebP into a JPG type is not sent
  and names the way out, unless the form's `data-upload-image-adjust` switch is on. `always: true` on an envelope command runs it for the
  files that arrived although another one was refused. A tree picker node may carry `attrs` (`data-*` only) onto its `<option>`. Without them
  nothing changes; the endpoint still decides (UPLOAD-IMAGE-001).
- **imaging (new package `z77/imaging`) — the computing core of the image types.** A standalone library (`Z77\Imaging\`, PHP only, no
  kernel, no config): one job crops a JPEG / PNG / WebP in display orientation, converts it to sRGB, scales it down (never up), sharpens
  it in four steps and writes WebP, JPEG or PNG without metadata, several outputs from one decoded master — with vips, else Imagick (both
  only with colour management), else GD (then without colour conversion, reported on the result). Sources above 150 MP are refused from
  the header. `module-dms` requires it. The vips and Imagick paths are verified by the package's host script
  `packages/imaging/tests/engines.php`. No migration. **Upgrade:** `composer update` pulls the new package; it is not on Packagist yet (owner step before release).
- **module-api — a full-screen picture viewer for every screen of the z77 App.** A screen marks its pictures (`data-app-gallery`
  on a container, or `data-app-zoom` on a single `<img>`, also pictures inserted later) and a tap opens them full screen: pinch,
  wheel and double-tap zoom up to 5×, pan while zoomed, swipe or ← → to the next picture, «n / m» and the `alt` as caption; close
  with ×, Esc, a swipe down or the phone's back button. An optional `data-app-full-src` on the `<img>` names a larger picture for
  the viewer (a same-origin path only, anything else is ignored and `src` is shown). Runs under the app's enforced CSP (no inline style, same-origin pictures
  only). New shell script `app-viewer.js`, loaded on every app page; no migration. **Upgrade:** run the installer after
  `composer update` so the new asset is published to `public/assets/api/js/` — until then `/app` answers 500 (reported by a
  client project). A header-less picture read whose device lacks the scope now gets the guard's 403 `Missing X-Z77-App header.`
  like every other refused header-less read, no longer the JSON «lacks the scope».
- **module-api, kernel — the z77 App can show pictures a module serves (ADR-057 addendum 2026-12-23).** A service answers a
  picture with `ApiResult::image($path, $mime, $etag)` (JPEG, PNG, WebP, GIF only — SVG and other types throw); the gateway sends it
  with its exact type, `nosniff`, `inline`, `Cross-Origin-Resource-Policy: same-origin`, a sandbox CSP, `private, no-cache` and an
  ETag (304, HEAD). An `<img src="/api/v1/…">` of the app may read it without `X-Z77-App` when the service implements
  `MediaApiServiceInterface` and opens the path in `servesMedia()`, and the browser names the request `same-origin` (or sends no
  `Sec-Fetch-Site`); every other request without the header, and every write, gets the 403 of before. Scopes, rate limit and log
  are a device GET's. `ApiResponder::respond()` now returns `JsonResponse|ApiImageResponse`. No migration.
- **module-debtor, module-order, kernel — the group head «Gruppe» in orders, invoices and credit notes.** A new row type: a title
  (with the optional code) over article / priced lines and text lines indented beneath it, one level, no package inside a group.
  «+ Gruppe» in the order window and the invoice editor. After the group's last line a closing row «Total {Titel}» shows the sum of
  its lines (after the line discount, in the document's price mode, no VAT, no rounding): live on screen and on the invoice, credit
  note, quote and order confirmation; the delivery note prints the group as a heading only. The sum is computed at render and never
  stored; the document's totals, VAT and rounding are unchanged. A group without lines is a heading without «Total». The server
  refuses an indented group, a group with a quantity, price, tax code or account, and a package beneath a group. Order → invoice and
  credit notes carry the groups. No migration.

- **kernel, module-debtor — a confirm without a help of its own shows the help of the screen it comes from (HELP-INHERIT-001).**
  `HelpService::inherit($path, $nameSpace, $context, $title)` attaches the origin screen's help as that screen attaches it: a help the
  answer attached itself wins, the trigger stands in the window's title bar or the top bar, never in a list toolbar, and the block is
  marked `data-help-inherited`. Opt-in per confirm. In the debtor: «Alle per E-Mail senden …» / «Erneut senden …» show the help of the
  booking result («Hilfe: Fakturiert»), «Per E-Mail …» of a document the help of its window, both dunning mail confirmations the
  dunning list's help. Their warnings stay on the page. No migration.
- **module-debtor — the bank message warns how many hidden payments «Verbuchen» books too.** While a search, the status filter or
  another page hides matched payments of the camt.054 message, one line beside the button names them: «Verbucht auch 3 ausgeblendete
  Zahlungen.» («1 ausgeblendete Zahlung»). With every matched payment in sight there is no line. No migration.
- **module-newsletter — a project can delete its newsletter draft.** `Newsletters::create()->deleteDraft(int $newsletterId): void` deletes
  a draft with its manual exclusions and its test rows. Called inside the project's own unit of work it joins it: the project's record and
  the draft go together or not at all. A scheduled, sending, sent or closed newsletter and a template are refused (`\LogicException`); an id
  that no longer exists is no error. The module README has the example.
- **kernel, module-backend, module-newsletter — the block editor marks required fields and shows a refusal at the field (BLOCK-FAULT-001).**
  In the newsletter and in the web-page content editor every required block field carries the red «*». After a refused save the faulty
  field has the red frame and its message, the window scrolls there and the cursor stands in it; «n Fehler» in the action row leads there
  again (new in the newsletter window). The message at the top stays. Blocks and validators of a project need no change: the mark comes
  from the field's schema (`required`, `min`); a validator that gives only a text works as before. New, optional:
  `BlockSchemaValidator::faults()` / `isRequired()`, `ContentValidator::blockFaults()`, `faults` and `id` of `partials/blockEditor`,
  `error` of the DMS `partials/mediaField`. A project with its own copy of the content or newsletter edit template gets the marks, but not
  the messages at the fields, until it passes `faults`.
- **module-newsletter — a mail block can say what it does.** A block class adds the optional interface
  `Z77\Module\Newsletter\Block\DescribesBlock` with one method, `public function description(): string` — one short sentence, plain text.
  The editor shows it under the head of the block's card and under the choice beside «+ Block hinzufügen». A project adds its text with
  `final class MyBlock extends AbstractMailBlock implements DescribesBlock`; a block without it works and looks as before. Of the built-in
  blocks only «Spalten» has one. The shared `partials/blockEditor` takes the sentences as `descriptions` (type ⇒ text, optional); the
  content editor of the web pages passes none and is unchanged.
- **kernel, module-frontend — error pages (ROUTE-404-PAGE-001).** An unknown address on the website answers 404 in the website's own layout
  with the menu and a short text in the language of the address, instead of a bare «Module not Found». The backend, an invalid address
  (400), an error (500) and a 404 page that cannot be rendered get one plain page that needs no layout, database, session or config. A
  missing image, stylesheet or script gets one short sentence. All `no-store` and `noindex`; message and trace only in DEBUG, under the
  page. A project replaces words, template or the plain page under `override/` (routing.md «error pages»).
  **Upgrade:** let the installer publish the new file `public/assets/shared/css/error-page.css`. If the project's header or layout
  needs a signed-in person or a session, the visitor gets the plain page and `logs/php-error.log` says «ErrorPage: the 404 page could
  not be rendered»: ask `Request::isStateless()` in that place. A project's own 404 handling keeps working.
- **kernel — an action can stand in another module's layout.** The new key `'layoutModule' => 'frontend'` in a CONTROLLER layout config
  (`src/Ui/Config/{Group}/{controller}ControllerConfig.inc.php`) gives the pages of that controller the website's skeleton, header, footer,
  stylesheets, scripts, site identity and language switch — the project's own ones where it overrides them; the page content stays the
  module's. A layout module that is not installed answers 404. Without the key every page is as before; nothing to do on an update
  (ADR-064 addendum, the base for the public newsletter sign-up form).
- **module-backend — metadata for a page in another module's layout.** A navigation entry whose controller names a `layoutModule` is
  listed under that module's view area in Webseiten › Metadaten (a module's public form under the website), so its title, description,
  theme colour and JSON-LD can be entered per language; the page prints them. Without such a page the list is as before; nothing to do
  on an update (ADR-022 addendum, META-LAYOUT-001).
- **kernel — the tree picker as a form field.** `partials/treePicker` takes an optional `name`: the same field and search as the list
  filter, but a choice sets the value of a `<select>` that the form posts (without JavaScript that select is the control). Nodes with
  `pick: false` only group. The list filters (article list, article picker, `listFilter`) look and work as before.
- **kernel — a following fetch region can listen to a field outside itself.** `data-fetch-region-field="<region>"` on that field: its value
  goes along and a change reloads the region after the typing pause, but the field itself is not replaced. Opt-in, nothing changes
  without it (first user: «Zählzeitpunkt» of «Inventur eröffnen»).
- **module-newsletter — public sign-up with a confirmation link (ADR-064).** A visitor signs up on the website, gets a mail with a
  link, and only the click on the page behind it counts (double opt-in). By default it gives the address's marketing record its yes,
  with the origin «Anmeldung»; a project can use the same way for its own forms.
  - **The form:** one field (e-mail) and a thank-you page, in the website's own layout. It appears only where a project links it:
    Webseiten › Navigation, an entry with Modul `newsletter`, Group `main`, Controller `sign-up`, Action `subscribe`, plus an alias of
    your choice; optionally a second entry with Action `thanks` (slot «Ohne Menü»). One line links the website's privacy page (the active
    entry with Action `privacy`; none → no line). Title and description: Webseiten › Metadaten. Without module-frontend it answers 404.
  - **The visitor learns nothing about an address:** every valid submit gets the same answer. No mail goes to an undeliverable address or
    over the limit per address (one a day by default). The same sign-up again while the first is open makes no second one; its mail goes
    again after 24 hours at the earliest, the same link, valid anew. The mail holds fixed text and the link, nothing the visitor typed.
  - **The page** `/bestaetigung/<token>`: opening it changes nothing, so a mail scanner confirms nothing; the button confirms. The link is
    valid for 7 days by default. No script, no session.
  - **The screen Newsletter › Anmeldungen** (ADMIN, menu entry seeded on existing installations too): every sign-up with «wartet», «nicht
    bestätigt», «Fehler» or «erledigt», and why somebody got no mail. Steps: «Freigeben …» (the operator confirms for the person, the
    origin is mandatory, never over a recorded «no»), «Mail erneut senden …», «Nochmals versuchen …», «Verwerfen …». The dashboard
    counts the ones with «Fehler». «Erneut senden» on Postausgang is refused for a confirmation mail whose sign-up is done, expired or gone.
  - **For projects — «Sign-up contract v1»** (module README, with a complete example): the registry `signUpHandOvers` (what a confirmed
    sign-up becomes), `SignUp\SignUpRequests::request()` (the one call a form makes), the texts `signUpTexts`. Additive in
    `MarketingRecords`: `operatorRefusal()`, `refusedSince()`, and `consentByPerson()` takes a first name and a Briefanrede.
  - **Upgrade:**
    1. `vendor/bin/z77-db migrate` (`Version20261218120000` two tables, `Version20261219100000` one index; expand-only).
    2. `/bestaetigung` and `/bestaetigung/bestaetigen` are reserved routes from now on: a website page or alias of that name is hidden.
    3. Nothing else changes until a project links the form. Before it does: the cron runs (the mail waits in the outbox for it),
       `canonicalBaseUrl` is set, the privacy policy names the stored data, and a lawyer has seen the wording of the mail.
    4. The job `signup-retention` («Anmeldungen aufräumen») ships without a schedule: switch it on in Service › Jobs once a form is in
       use. It deletes a sign-up not confirmed 30 days after the submit (never while its link is valid), a done one 12 months
       after the confirmation, a failed one never; every new sign-up deletes up to 100 overdue ones by the same rule.
    5. Another role for the screen: `controllerRole` for `NewsletterSignUpsController` in a project's `backendConfig` (an override
       replaces the whole file); «Freigeben …» and «Nochmals versuchen …» stay ADMIN unless it opens them one by one.
- **Stock management (module-article, module-order) — what an installation does on the update.** The orders now book the stock; new menu
  group Auftragswesen › Lager with Bestand, Bewegungen and Inventur. The entries below describe the parts. In this order:
  1. Back up the database, then `composer update` (it also adds the menu entries) and at once `vendor/bin/z77-db migrate`: four migrations
     of module-article (`Version20261218150000`, `…18170000`, `…19110000`, `…19130000`), new tables and one nullable column, no data step.
     Without them no order can be saved.
  2. Only where the project overrides a config file as a whole: `articleConfig.inc.php` needs `StockMovement`, `StockDocument`,
     `Stocktake` and `StocktakeLine` (`Stock\Entities\`) in `doctrineEntities`; `orderConfig.inc.php` needs `stockSources`,
     `stockSourceLinks` and the scope `'stocktake'` in `openWorkChecks` (copy them from the package). Without `stockSources` step 3 never
     shows and the old orders stay out of the stock.
  3. Right after the update, before anybody works on an order: Lager › Bestand → **«Lager in Betrieb nehmen …»**. It reserves the orders in
     Termin and deducts the ones in Geliefert that existed before. The bar shows only where there are such orders. Orders already closed
     before the update are not taken over. It cannot be undone.
  4. THEN count: Lager › Inventur → «+ Inventur», over all product groups. Closing it sets the stock. An «Anfangsbestand» instead is for
     figures taken over from another system — never both, the stock would double. Until step 3 is done both are refused; the count time
     must lie after it, so an Inventur per year end needs step 3 before the year ends.
  5. Optional, before that Inventur is closed: the cost price «Einstandswert» per article. The valued list keeps the price of the closing.

  An installation that counts no stock has only steps 1 and 2 — and the bar of step 3 until somebody clicks it.
- **module-article — the stock journal.** Every order write books its stock into the new journal `stock_movement`: Termin reserves,
  Geliefert / Abgeschlossen consume, Eröffnet and Abgelegt hold nothing — only the difference to what the journal already holds, so a
  repeated save books nothing. Every article line is journalled, a service too («Führt Bestand» only decides what is shown); a return in
  Termin reserves nothing; negative stock is allowed. **Visible:** bringing consumed stock back (a delivered order moved back, a quantity
  lowered in Geliefert, «Abgelegt» after Geliefert) asks for the «Grund der Rückbuchung» in the order window — until now that question
  never came. An article that has stock movements cannot be deleted any more, only deactivated.
- **module-article — stock figures, the screens Lager › Bestand and Lager › Bewegungen.** **Bestand** lists every article that «führt
  Bestand» with Bestand · Reserviert · Verfügbar (negative red), filters Warengruppe, «Bestand: negativ» and «Status», sorts by each
  figure, and offers Einstandswert / Wert under «Spalten»; ⋮ opens the article's movements or the article. **Bewegungen** is the stock
  journal, newest first — date, article, kind, quantity, reservation, document and reason; the lock of an order movement opens the order
  (registry `stockSourceLinks`, filled by module-order). The article gets a **cost price «Einstandswert»** (per unit, one value, no history).
- **module-article — manual stock movements.** Lager › Bestand and Lager › Bewegungen have the action «+ Wareneingang», its ▾ offers
  Korrektur, Schwund, Bruch and Anfangsbestand; Bestand's ⋮ has «Wareneingang …» and «Korrektur …» for the row's article. Each opens the
  window «Lagerbewegung»: a mandatory note and article rows with Bestand and the new balance while typing. «Buchen» writes a numbered
  «Lagerbeleg»; it is never edited or deleted — «Stornieren …» in its view (the lock in Bewegungen) books a counter document, once.
  Nothing posts, no cost price is asked, a negative balance is allowed. Until «Lager in Betrieb nehmen» is done the window takes a goods
  receipt only. For a project's import: `Stock\StockBook::record()` (example in the module README).
- **module-article, module-order — «Lager in Betrieb nehmen».** Lager › Bestand shows a bar «Lager noch nicht in Betrieb · …» while orders
  in Termin or Geliefert are missing in the stock journal. The button opens a last look, then reserves the Termin orders and deducts the
  Geliefert ones; the orders themselves are not changed. An order that cannot be taken is named with its reason (also one somebody is
  saving at that moment), the others are in; repeating never books twice; a new installation never sees the step. A project's own source
  of stock movements joins through the registry `stockSources` (README).
- **module-article — the stocktake, Lager › Inventur.** «+ Inventur» opens one for a count time (also in the past) over all stock articles
  or one product group with its sub-groups; orders still in Termin that hold such goods are listed as a warning. The count window shows
  Soll, Gezählt, Differenz and value, 100 articles a page; «Drucken ▾» gives the count list (without Soll) and the valued list as PDF.
  «Inventur abschliessen …» corrects the stock by the differences at the count time and freezes the list. A correction is a new stocktake
  with the same count time: it starts with the counted quantities of the old one (or of all it replaces), keeps its articles and its cost
  prices, so only the wrong figure is changed; the old one never changes and reads «ersetzt durch Inventur n». Nothing is posted.
- **module-article — «Bestand per Stichtag …».** A tool in the toolbar of Lager › Bestand: choose a day (today or earlier) and a product
  group, «PDF» or «CSV» downloads the stock at the end of that day with Einstandswert, Wert per line and the total. A working list, not
  the year-end list — computed on every call with TODAY's cost price, and it says so. Books nothing.
- **module-order — the hint «verfügbar 18 Fl.» in the order window.** The quantity of an article line gets a frame in the warning colour
  while it is greater than what is available for this order — its own reservation is not counted against it; the hover title says
  «verfügbar 18 Fl.». It follows the typing and never refuses anything. Only for articles with «Führt Bestand» whose stock was recorded at
  least once (goods receipt, correction, opening or stocktake), only until the order is delivered. A project that overrides
  `OrderController/edit.tpl.php` shows none.
- **kernel — core.js «row hints».** `data-row-hints="<url>"` on a rows container: a field per row the server has something to say about
  is marked (`data-warn`), the text is its title — asked again while the rows are edited (contract in `fetch.md`).
- **module-backend — field marks are one family: the field's frame.** Red (`aria-invalid`) = an error, does not save; the warning
  colour = saves anyway: `data-warn` (new, a hint of the server) and `data-missing` (a value the next step needs; its focus ring is now
  in the warning colour too, so the mark stays while typing). In a table row the red frame of an error now stays on hover and has the
  red ring on focus, as in a form. See `css-backend.md`.
- **kernel — one selection window for every «… wählen».** `Z77\Shared\Listing\ListPicker` (reads one page of a list to choose from) and
  `partials/listPicker` (its whole window: title, count, «Zurücksetzen», column search, sort, pages, one icon «Übernehmen» per row;
  optional «+ Neu …», a toolbar filter, a quick search for the keyboard). First users: «Kunde wählen» and «Artikel wählen».

### Changed

- **module-dms — media picker of one folder: one file, one way.** The first tab is named «Hochladen» (was «In diesem Ordner»), with the same content. The
  switch «Bilder einzeln anpassen» stands on both tabs and holds for both: a picture of the Drive opens «Bild anpassen» only with it, without it the
  picture is computed as the type its shape gives and stands in the field at once. The copy is stored by «Übernehmen» of that dialog; closed without it
  nothing stays in the folder. `UploadService::copyFrom()` takes an optional `ImageAdjustment`. Nothing to configure, no migration.
- **module-backend, module-dms, kernel — a picture of a page goes into the folder of its area.** «Auswählen …» in the content form and in the
  page editor opens the folder of the area being edited (`<content partition>/<page slug>/<slot key>`, without a blueprint
  `<content partition>/<slug>`), with «In diesem Ordner» and «Aus dem Drive», no folder tree; opening a form makes no folder. The save
  refuses a picture that is new in its area and lies elsewhere; stored pictures and another order of rows are not asked. A new content
  says «Nach dem ersten Speichern wählbar» until the server knows its page: after the first save attempt for a slug with a blueprint
  or one that exists in another language. `partials/blockEditor` takes `documentScope`, `partials/mediaField` takes `locked`; a
  project's own `DocumentReferences` gets `area` in `$field`. A field for films names `'accept' => 'video'`; a slug or slot key that is
  no folder name takes no new picture. No migration.
- **module-dms — a media field with a `slot` opens on a folder without configured types.** It is plain storage: upload, choice and «Aus
  dem Drive» work, `MediaField::refusal()` asks for no type there. Before, the picker showed «… ist kein Typ konfiguriert.» A folder with
  types is unchanged. A project that relied on the refusal to notice a path missing in `folderTypesConfig` sees it now by the missing type line.
- **module-dms — a folder with a list of types refuses what is not in it, for importers too.** A module or importer that writes files
  through `saveGenerated()` or `VideoTypeService::store()` into a folder listed in `folderTypesConfig.inc.php` gets the same refusal as a
  person: a PDF or a video beside pictures, a video that fits no size, also new bytes under the name of such a file already there.
  `FolderService::setProfile()` takes no type any more. **Upgrade:** use a folder without a list for plain files.
- **module-backend, module-newsletter, module-article — the action cell's split button is gone; a click on a picker only opens its menu.**
  The five split buttons became one picker each: «+ Newsletter ▾», «↓ Sicherung ▾», «+ Lagerbewegung ▾», «+ Eintrag ▾» (Übersetzungen),
  «+ Datensatz ▾» (Marketing-Datensätze); the everyday kind stands first in the menu. Nothing starts by a click on the button itself
  any more (a backup ran at once, a new newsletter opened). `.be-shell-add--split`, `.be-shell-add__main` and `.be-shell-add__toggle`
  are removed — a project template that used them must become a plain `.be-shell-add` picker (ADR-033 addendum 2026-12-22,
  ACTION-PICKER-001).
- **module-order, module-debtor: the positions show «Rabatt %» in full, and the type of a row as plain text.** The column «Rabatt %» is
  wider (it read «Rabatt…»); the type of an order row («Leistung», «Text») stands as text, not in a badge (it read «Leistu…»).
- **module-backend — one caret for every select-like control (SELECT-CARET-001, owner 2026-12-22).** Selects, the tree picker and
  list filters, the status field, the rail-top selection, the action-cell pickers and «Drucken» / «Senden» / «Spalten» show the same
  chevron: 1rem wide, 2px, in the control's text colour, as far from the right border as the text from the left (`tokens/_caret.scss`,
  `.be-caret`); the OS arrow, the grey data-URI chevron, the glyphs «▾» / «▼» and the 10px sprite chevron are gone. A disabled field
  select is muted. `npm run build:backend` + `composer install` in projects. No migration.
- **All packages — no dash «—» in a text a user reads (TEXT-DASH-001, owner 2026-12-22).** Screen texts, hints, flashes, refusals,
  buttons, confirmations, help texts, mails, PDFs and public pages say it with a period, a comma or a colon instead («Nicht gespeichert:
  Der Betrag fehlt.»). An empty value is the short dash «–». Mail subjects with the sender use one separator « · » («Rechnung {nummer}
  · {absender}», «Offerte {nummer} · {absender}», the DMS ZIP mails in de/en/fr); without a sender a trailing « · », «—» or «,» is
  dropped, also from a subject an installation stored in the old form. The empty choice of a select reads «– wählen –»; a row's action
  menu is labelled «Aktionen: «…»» everywhere. Installations: texts already stored (Beleg-Mails under Service › E-Mail, a mandator's
  «Hinweis ohne MWST», a project's `zipMail` subject) keep their wording; a project's own templates and translations under `override/`
  keep theirs. Code, comments and English developer messages are unchanged. No migration.
- **module-order — the order list has no hint line beside «Fakturieren …» any more; the explanation is in the list's help** (D7).
  The print confirmation of the delivery note keeps its address line (without the dash). No migration.
- **module-debtor — the debtor screens carry no hint sentences any more; the explanations are in the help** (backend-screen.md §5, D7).
  Gone from the screens: the line beside «Fakturieren …», «Mahnlauf starten», «Per E-Mail senden …», «Verbuchen» and in the
  Faktura-Journal's step bar; the notes in the labels of the Zahlungskonditionen, Zahlungsziele, Mahnstufen and Debitor dialogs; the
  intro band of Zahlungseingänge and the paragraphs under the bank message, the payment and the mail confirmations. Each sentence is
  in the help of its screen (new sections «Kontakt» and «Kundennummer» in the Debitor help). «Mahnsperre», «Standard» and «Rest als
  Verlust ausbuchen» are switches. Warnings of irreversible steps stay. No migration; an override of one of these templates keeps its
  own text.
- **Backend lists — a number that only names something stands left (LIST-ALIGN-001, owner 2026-12-22).** «Nr.», «Re-Nr.», «Kd-Nr.», «Pos.» and «Reihenfolge» move from the right edge to the left in every list (orders, invoices, open items, dunning, journals, change log, stocktakes, payments, customers, order statuses, receipt templates, payment methods, the customer picker, the positions of an order and an invoice); amounts, quantities, counts and rates stay right. No migration; a project template that shows such a number with `be-list__cell--num` should use `be-list__cell--mono`.
- **module-backend — Service › Protokolle › Formular-Protokoll: the lines are searched, sorted and paged.** The list stopped at the newest
  300; now every line read can be reached, by time, form, country, address, outcome, identity or origin, with «Spalten» and 50 per page.
  «Formular» is a filter in the toolbar. The counts above and «Land sperren» stay; they count every line read of the chosen form. The page
  reads the newest 4 MB of the log (until now 512 KB) and says so when older lines exist. No migration. For PHP callers:
  `FormLog::recent()` takes no limit any more and returns `['rows' => …, 'cut' => bool]`, each row with its unix `time`; an override of
  `FormLogController/listAction` must be adapted.
- **module-newsletter — «Mail anzeigen für» reaches every recipient.** The select offered the first 200; now the field shows the person
  and «Empfänger wechseln» opens the selection window «Empfänger wählen» with search, sort and pages. The chosen person stays the same
  when the list changes; if he left it, the preview says so and the test mail is refused. No migration. For PHP callers:
  `DraftMails::previewRecipient()` and `sendTest()` take the key of `LiveList::keyOf()` instead of a place in the list; an override of
  `NewsletterController/{edit, test}` must be adapted (`choices` is gone, `pickUrl` is new, `pv` is a string).
- **module-member — Service › Member-Konten is searched, sorted and paged.** Every column searches with a click and sorts by its title,
  50 accounts per page, with «Spalten» and «Zurücksetzen»; the waiting registrations still stand first. The actions moved to the start of
  the row: the ⋮ of a waiting account holds «Freischalten …» and «Ablehnen …», a single action is an icon. What the activation does
  stands in a column of its own, «Freischaltung»; «Registriert», «Bestätigt» and «Mandant» are ticked in «Spalten» when needed. The questions, the mails and the roles are as before. A project's own list
  (`AccountsControllerTrait`) needs no change: its rows, title and addresses stay, its notes become the column «Hinweis»; a project's own
  copy of the old template keeps showing every account, without search and pages. No migration.
- **module-dms — Papierkorb, media picker and folder fields follow the list standard.** The **Papierkorb** of the Drive is a list in a
  window: search and sort by name, folder, date and size, 50 per page; «Wiederherstellen» and «Endgültig löschen» are in the row's ⋮;
  «Papierkorb leeren …» still empties the whole trash and says so while a search is active. **«Bild auswählen»** has a search by file
  name in the open folder and pages of 50; a click on the picture takes it as before. **Upload, «Verschieben» (file, several files,
  folder)** choose the target folder in the tree picker with a search instead of a flat select. Rights and what is stored are
  unchanged; nothing to do on an update.
- **module-debtor — Auftragswesen › Zahlungseingänge: both lists are searched, sorted and paged.** The messages (tabs «Offen» /
  «Erledigt») stopped at the newest 50; now every message can be reached, by date, message id, file, account or the counts per status.
  The payments of one message are a list of the same kind, with the filter «Status» and 50 per page. A click into a list opens the
  search of that column; a message, and the invoice of a payment, opens with the icon at the start of the row. «Verbuchen» takes every
  assigned payment of the message as before, and says so when the list shows only a part («Alle … verbuchen»). After «Zuordnen» or
  «Ignorieren» page, search and sort stay. No migration. For PHP callers: `BankImportService::recent()` and
  `BankMessageRepository::newestFirst()` are gone (use `BankMessageRepository::search()`); an override of one of the templates
  `BankImportController/{messages, detail, transactionRow, unbookedBar}` must be adapted.
- **module-creditor, module-article — Kreditoren and Artikel rest on «Aktive».** The toolbar has the filter «Status» (Aktive · Inaktive ·
  Alle), as Kontakte has it. **Inactive creditors and articles are no longer shown when the list opens** — choose «Inaktive» or «Alle»;
  under «Alle» they are grey and struck through. One switched off in the list stays in view until the next load. The counts of the
  filter «Warengruppe» follow the status; the article count on Warengruppen still counts inactive ones and opens the list under «Alle».
- **module-debtor, module-creditor, module-receipt — «Verbuchte Journale» can be searched.** Every column of the tab in the Faktura-Journal,
  the Kreditorenjournal and the Belegjournal searches and sorts. Columns a user had hidden there show once more. For PHP callers:
  `protocols()` and `countProtocols()` of the three posting services take a `Z77\Shared\Listing\PostedJournalSearch` first; `page()` of
  the three posting repositories too, and `countAll()` is now `countMatching()`.
- **module-financial — Bankkonto › Abgleich: every «Buchung ohne Bewegung» can be reached.** The list stopped at 50 («… und n weitere»); it
  now pages, searches and sorts. An entry opens with the eye at the left, no longer with its number. The figures and the result are the
  same. `BankReconciliation::LISTED` is gone; an override of `BankMovementController/reconcile` must be adapted.
- **kernel — a JSON error answer in production names no internals.** `error` of a 404 / 400 to a fetch request is a short sentence
  («Nicht gefunden.») instead of the exception's message; keys, status and the DEBUG answer are unchanged, as is the envelope of /api.
- **kernel — DEBUG shows an uncaught error under the 500 page** instead of in the red box, with a trace without arguments, and also
  writes it to the error log. Warnings and notices keep the box.
- **kernel — every log in one menu folder.** Service › «Protokolle» holds «Formular-Protokoll», «Anmeldeprotokoll» (until now under
  Stammdaten › System) and «Logs»; addresses and roles are the same. A new installation has it so. An existing one keeps its entries
  where they are; the update adds the empty folder, which the menu shows once entries are moved into it (Webseiten › Navigation).
- **module-article — Stammdaten › Artikel shows the stock.** The column «Bestand» shows the stock on hand (negative red, «–» for an
  article without «Führt Bestand») instead of «ja / nein»; «Spalten» offers Reserviert, Verfügbar and Einstandswert. The article window
  has a new section «Lager» with «Führt Bestand» (moved out of the MWST row), «Einstandswert», the figures and a «Bewegungen» link.
- **module-order, module-article — the help says what the stock does.** The help of the order list, the order window, the order statuses
  and the guide «Ablauf eines Auftrags» described the stock as not available; they now say what an order reserves and books, and when it
  asks for the «Grund der Rückbuchung».
- **module-backend — System › Navigation: «Verweis» can be searched.** The field in «Neuer Eintrag» / «Neues Kind in …» / «Eintrag
  bearbeiten» shows the whole menu (Bereich › Slot › Einträge) with a search over all levels and the path of each entry; «×» or
  «— kein Verweis» removes the ref. The same targets as before can be chosen, and the server checks them as before.
- **module-article — «Warengruppe» and «Übergeordnete Gruppe» can be searched.** The article window's group and the group window's
  parent are the same field as «Verweis»: the whole group tree with a search over all levels and the path of each group. The same groups
  as before can be chosen (active ones, the group an article already has, never a group's own sub-groups as its parent), and the server
  checks them as before; «Warengruppe» offers no empty choice any more (it was refused anyway). The kernel's form-field picker takes a
  «none» value of its own, a required mode, the form's label and its error.
- **Long trees can be searched in four more windows.** «Übergeordnete Gruppe» of a contact group, «Gruppe» of an account, «Navigations-Ziel»
  of a navigation alias and «Gruppe» under «Empfänger» of a newsletter are the same field as «Warengruppe»: a search over all levels, the
  path of each entry, one level at a time. Values and checks are as before; an account group no longer offers its own sub-groups as its
  parent (the save refused them anyway). No migration. A project's override of `AccountController/edit`, `ContactGroupController/edit` or
  `NavigationAliasController/edit` takes over the new template variables; `partials/treePicker` takes `selectAttrs`.
- **module-financial — Auswertungen › Kontoblatt: the account is typed.** «Konto» takes the number, with suggestions by number or name, instead
  of a select of the whole chart. Existing links keep working. An unknown account is named, also after «PDF», which opened the empty
  Kontoblatt until now.
- **backend, «Kunde wählen» and «Artikel wählen» — a click searches, only the icon takes.** In «Kunde wählen» (order window, invoice) and «Artikel
  wählen» (order window, Lagerbewegung) a click anywhere into the list, the name included, opens the search of that column; an entry is
  taken only with the icon «Übernehmen» at the left. Until now a click on a customer's name, or anywhere on an article's row, took it.
  No column head shows a magnifier any more.
- **module-newsletter («Aus Vorlage …» / «Aus Newsletter …»):** the same selection window — every template and every sent or draft newsletter
  is reachable (25 per page with the count; the list ended at 50), «Titel», «Betreff» and «Empfänger» search, a column «Geändert» with
  the newest first, in «Aus Newsletter …» a column «Status» (Entwurf, Versendet, Abgeschlossen) that searches and sorts, «Zurücksetzen»; taken with the icon «Übernehmen» instead of a wide button. It opens the new, unsaved newsletter in the
  same window as before. Nothing to run. A project with its own override of `Backend/NewsletterController/choose` takes over the new
  template variables (`picker`, `definition`).
- **kernel (`partials/listPicker`):** without a `field` the choice is a link (`href` per row) — for a window that only opens the next step;
  «nothing found» stands in one line under the table instead of wrapped in its first column.
- **module-debtor («Kunde wählen»):** «Ort» and «E-Mail» sort too.
- **module-creditor — one window «Kreditor wählen» instead of the selects.** In the invoice window of the Kreditorenjournal the creditor is
  shown as text with «Kreditor wählen …» / «Kreditor wechseln» and «entfernen»; «Kreditor übernehmen …» uses the same window («Kontakt
  wählen …»). It works like «Kunde wählen»: Name, Ort, UID and IBAN search and sort, every creditor is reachable (the select ended at 1000,
  the search at 20). It also lists the contacts that are no creditor yet («neu»); taking one for an invoice asks once and gives it the role
  «Kreditor». Inactive creditors and contacts are not offered.
- **module-creditor — choosing a creditor no longer overwrites what is typed.** Its IBAN, «Bezahlt mit», account and VAT go only into fields
  that are empty or still hold the values of the creditor chosen before; until now a choice replaced them all. **Upgrading:** nothing to
  run, no migration. A project with its own override of `Backend/CreditorJournalController/edit` or `…/adopt` takes over the new template
  variables (`creditorText`; `chosen`, `selected` — `creditors`, `query` and `matches` are gone).
- **module-mandator — a wide logo is readable in e-mails.** The e-mail logo may be 300 pixels wide (until now 100), its height stays at
  most 60. **Upgrading:** nothing to run; the stored logo keeps its size until the e-mail logo is saved once more in the logo window
  (Stammdaten › Firma › Mandant › «Firmenlogo …»).
- **module-debtor — Stammdaten › Auftragswesen › Debitoren searches, sorts and pages like every list.** A click into a column opens its
  search (Name, Kd-Nr., Ort, E-Mail, Zahlungskonditionen); every column but «Status» sorts; 50 per page with the count instead of a cut at
  200; «Spalten»; new columns Ort, E-Mail. The pencil opens the same dialog as the ⋮ did. The list opens with
  the debtors only; the filter «Kontakte» also shows the contacts without a debtor, or all. «Status» filters active / inactive. A contact
  switched off is now greyed out and struck through like a debtor switched off. The search field is gone; an old address with `?q=` shows
  the whole list. **Upgrading:** nothing to run, no migration. A project with its own override of `Backend/DebtorProfileController/listAction`,
  `_row` or `search` takes over the new templates (`search` is now `toolbar`). The setting `contactListLimit` has no effect any more.
- **module-article («Artikel wählen»):** a standard list — «Nr.» and «Bezeichnung» search and sort, all articles are reachable (25 per
  page with the count; the list ended at 50), «Zurücksetzen». The quick search field with its keys (↑ / ↓, Enter, Esc) and the filter
  «Warengruppe» stay. **Upgrading:** nothing to run, no migration. A project with its own override of `Backend/CustomerPicker/pick`,
  `Backend/ArticlePicker/pick` or `Ui/ArticlePickerTrait` takes over the new template variables (`picker`, `definition`);
  `ArticlePicker::search()` takes the list state, its `REGION`, `LIMIT`, `QUERY_LENGTH`, `query()` and `group()` are gone
  (`ListPicker::quickText()`, the list definition). A source's `articlePickPrices()` is also asked with no variant, for the column title.

### Removed

- **kernel (list head):** the option `shownFinds` of `partials/listHead` and the class `.be-list__find--shown` (since 2.4.3). **Upgrading:**
  a project list that names a column there makes the cells of that column the `<label for>` of its search, else the search can only be
  reached with the keyboard; a list to choose from uses `partials/listPicker`.

### Fixed

- **module-dms — media picker: «Übernehmen» on «Aus dem Drive» did nothing visible.** «Bild anpassen» did not open, the picker stayed open and a copy lay in
  the folder. It opens again, also in the page editor. A picture that is in the folder already now warns there that a change shows wherever it is used, and
  a Lottie animation or passed-through film uploaded again is put into the field like a picture. No migration.
- **module-debtor — Zahlungseingänge: a matched payment shows its invoice number.** The field «Re-Nr.» of a matched row was empty and looked as if
  nothing had been found; it now holds the number, and overtyping it assigns another invoice. «Zuordnen» without a valid number answers
  «Rechnungsnummer eingeben.» instead of «Rechnung 0 gibt es nicht.», and the column «Status» no longer cuts «nicht zugeordnet». No migration.
- **module-dms — no empty tab «Aus dem Drive» in the media picker.** Only pictures are offered there, so a field or a folder that takes videos only always showed
  it empty. The picker now shows «In diesem Ordner» alone, without tabs; a request for the tab is refused with the reason. No migration.
- **kernel (`upload.js`) — «Abbrechen» stops a file that is not sent yet.** A video cancelled at «wird vorbereitet» was uploaded all the same, and so was a file
  cancelled at the question «Überschreiben?» when «Ja» was clicked afterwards. A cancelled file is no longer sent, its row stays «abgebrochen» and the
  closing line counts it so. No migration.
- **module-frontend, module-backend — the page editor closes one layer per click or Esc.** With the media picker open in the editor on the website, the ×
  at the top right and an Esc after a click beside the editor closed the whole editor, and the changed text was lost. They now close what stands in front
  (the dialog, then the picker), and the editor only when nothing stands above its form. No migration.
- **module-dms, module-backend — «Bild anpassen» and «Video zuordnen» have their look on every backend page.** Opened from a media field outside the
  Drive (e.g. «Inhalte»), the crop frame and the comparison did not show: their styles were only in the Drive's sheet. They are now in the backend's
  `base.css`; the Drive looks as before. A project that overrides `base.css` or `_dms-host.scss` rebuilds it from the new sources. Ctrl+F5 for
  `base.css` and `dms.css`. No migration.
- **kernel — the upload says what became of a run.** The bar reaches its end when every file has ended, cancelled ones included. When nothing new
  was stored, a lasting line beside the bar says why («Nichts Neues hochgeladen: 1 schon vorhanden, 1 abgebrochen») instead of a flash «0 Dateien
  hochgeladen». A file refused earlier no longer keeps a later good one in the same open picker or dialog from «Bild anpassen», the automatic
  choice or closing the dialog. A project with its own `partials/upload` adds `<span data-upload-closing hidden>` to the summary; without it a flash
  carries the text. No migration.
- **module-dms, kernel (`upload.js`) — a picture that is already in the folder is taken into the field.** Uploading it again in the media picker of
  one folder only said «identisch, schon vorhanden». Now the existing picture is chosen, with «Bilder einzeln anpassen» after «Bild anpassen» for
  it, which says that a change shows wherever the picture is used. When the person may not use or adjust it, nothing is chosen and the row says
  why. The upload component runs the commands of a `duplicate` answer and shows its `data.reason`. `DuplicateUploadException` takes the
  existing document's id as a second argument. Videos, a picker without `slot` and the Drive's upload are unchanged. No migration.
- **kernel — a dialog asked for in a window over a dialog opens on top.** When a window stands over the open popup (a form's media picker) and its
  answer asks for a popup, core.js opens a further dialog in front instead of replacing the form under the window; the form keeps its unsaved
  input. Esc, × and `close-modal` close the dialog in front only. Module scripts ask `_Z77.core.popup.root()` for the popup in use. No migration.
- **module-backend, kernel — the website's page editor: the same, and Esc one layer at a time.** «Bild anpassen» and «Video zuordnen» from a media
  field's picker open in front inside the editor's frame, with their stylesheet; the changed text stays. Esc closes the layer in front
  (dialog, then picker); the editor closes only when nothing stands above its form. The popup's dialog is now the partial
  `partials/popupDialog`, rendered by both skeletons; a project's own skeleton keeps working as it is. No migration.
- **module-dms — «Bild anpassen» and «Video zuordnen» from a picker over a form.** They stand in front of the picker; after «Übernehmen» the picker
  chooses into the field and the form keeps its unsaved input, also for a further picture, film or field of the same open form. A stored
  video whose poster is sent last closes its own dialog only. Closing the dialog while
  «Übernehmen» still runs leaves the form as it is. With the picker closed before the dialog arrives, nothing opens: a picture stays in its
  folder with the automatic crop, a film is not saved and a message says so. The next picture of a queue comes as the command
  `dms-adjust-next`, no longer as an HTML answer. No migration.
- **module-dms — the bar «… Bilder warten auf neue Fassungen» in the Drive has its spacing, and «Neu rechnen» the look of a tool.** The text
  started at the pane's edge and the button was the green of booking; text and rows now stand on one line, the button is outlined like the
  Drive's other tools. No migration.
- **module-dms — the poster of a video is computed on every way in.** A generated video (`saveGenerated()` with `posterBytes`) now gets
  its poster sizes, and overwriting a video replaces the poster with the new video's; before, the generated one had none and the
  overwritten one lost it. Overwritten without a poster, no old one stays. Videos stored without a poster get one by uploading them
  again with «überschreiben» (DMS-POSTER-GEN-001). No migration.
- **kernel, module-debtor (QR-bill payment part):** every text stood 1 mm right of the SIX grid (the writer's cell padding); the payment part now draws inside the new `PdfDocument::withCellPadding(0, fn)` — receipt at 5 mm, «Annahmestelle» ending at 57, payment part at 67, information section at 118 and 87 mm wide; other PDFs unchanged (PDF-CMARGIN-001). A project with its own copy of `pdf/qrBill` must wrap it the same way: `$pdf->withCellPadding(0, static fn() => $pdf->withCoreFont(…))`.
- **kernel (FileFinder):** a template-only override (`res/` without `src/`) is no longer dropped silently after a deploy — a source path counts when its `src/` or its `res/` exists (BOOT-FILEFINDER-SRC-001, reported by a consuming project).
- **backend, menus «Drucken ▾» / «Senden ▾»:** the menu is as wide as its longest entry; «Auftragsbestätigung …» broke before its «…». Every menu item has 1rem more room at its end.
- **module-member (help «Member-Konten»):** the column section «Firma» named the tenant with the fixed word «Verwaltung»; it now
  takes the configured tenant noun (`TenantNoun`, memberConfig `tenantNoun`) like every other member text.
- **kernel (upload window):** a long success message (a ZIP of bank statements) ran out of the window and squeezed the file name and the ✓;
  it now stands below the name and wraps (UPLOAD-ROW-001).
- **module-newsletter — «Löschen …» no longer overruns a send of another window.** The deletion was judged on the newsletter as it was when
  the question was answered, without a lock, in separate steps: a send or a schedule started at the same moment could lose its newsletter and keep its
  recipients. It is now one unit of work, judged under the row's lock: one of the two wins, the other is refused.
- **kernel — «Kopieren» on a button copies its text.** A click on a newsletter placeholder (`{briefanrede}`) said «Kopiert» but copied
  nothing and emptied the clipboard. `data-copy` now takes `value` only from a field, otherwise the text; nothing to copy is reported
  as a failure.
- **kernel — a choice never discards what was typed.** A form of a window that loads again on a change (`data-window-form="change"`)
  ignores a field that is disabled because the window holds unsaved changes.
- **kernel/shared — «Senden als» keeps the chosen sender when a window is drawn again.** After «Testmail senden» and after a refused
  «Senden …» of a newsletter the window came back with the first sender identity selected, so the next click went out in the wrong name.
  It now keeps the posted one; an index that is not one of the user's still falls back to the first. Fixed in
  `SenderIdentities::choose()` / `viewModel()`: a project page that uses both on one object needs no change.
- **module-newsletter — «Senden …» proposes the sender of the last test mail.** A draft remembers the identity its last test mail went
  out with; «Senden …» and «Testmail …» open with it instead of the user's first one. It can be changed there; a user who does not have
  it gets his own first. No migration (the columns exist). New: `SenderIdentities::preselect()`, `NewsletterRepository::rememberSender()`.
- **kernel — a `#[Stateless]` page can print stored page content, such as the website's footer.** `PageEditing` asked for the
  signed-in person where no session exists, and the page answered 500.
- **module-newsletter — a failed test mail leaves a trace.** «Testmail …» names the last test mail of the newsletter: when, to whom, or why it
  was not sent; a failure is also written to the error log, without the address. With the mail transport `file` the dialog no longer says
  «gesendet» but «nur als Datei abgelegt, nicht verschickt». The result of earlier test mails is not known and is shown as such.
  **Upgrade:** `vendor/bin/z77-db migrate` (`Version20261219150000`, two columns on `newsletter_recipient`, expand-only).
- **module-backend — Service › E-Mail says when nobody is entered.** A form without a recipient shows the warning «kein Empfänger, wird
  nicht gesendet» (its visitors get a send error), an alarm without one the quiet text «kein Empfänger, niemand wird benachrichtigt».
  Recipients given as a list in `emailConfig` are shown as addresses, in the list and in «Übersteuern».
- **kernel/shared — PDF tables: a ruled row at the very bottom of a page no longer splits over two pages.** A total whose line just did
  not fit printed its first cell on one page and the rest on the next.
- **kernel/shared — PDF tables: all cells of a row stand on one line.** Beside a column that may wrap, figures and codes stood about
  0.35 mm higher than the text; they move down by that much on every newly rendered invoice, order PDF, delivery note, dunning notice,
  Faktura-Journal, ledger and VAT print. Row heights and page breaks stay; issued invoices already archived are not touched.
- **module-debtor («Kunde wählen»):** page 2 of the list loads inside the window; the link left the document behind it.
- **kernel (windows):** Esc, or a click beside the window, while a column search or «Spalten» is open closes only that, not the whole
  window; a window with a list takes the keyboard focus when it opens.

### Security

- **module-dms — public images are delivered without metadata (ADR-016 addendum 2026-12-26).** The public original of an image
  under `/media` (also its static copy and every «Originalbild unverändert» image) was the stored file with the camera's EXIF,
  XMP and IPTC: GPS position, device, serial numbers. It is now a clean copy beside the original (`orig-clean-v1.<ext>`, made at
  the save into a public folder or on the first public hit): metadata removed, pixels and ICC profile untouched; a photo with an
  EXIF Orientation other than 1 is turned. Variants are turned too, and the document stores the size as shown. The Drive keeps
  the original: signed-in preview, download, ZIP and mail attachments are unchanged. HEIC, AVIF, TIFF and damaged images
  are no longer delivered publicly (404, the `media-image` block stays empty); the Drive shows «Original nicht öffentlich
  abrufbar». SVG stays public as before, with its token and ETag. The `?v=` token and the ETag of every other public image
  original change once. A variant may no longer be named `orig`
  or `orig-…`. PDF, video and Office metadata stay as they are (known issue). **Upgrade:** run
  `php vendor/z77/module-dms/bin/dms-rebuild-variants.php --apply` once after the update (trial run without `--apply` first):
  it turns the variants of older photos, corrects their stored size and removes static copies of public originals that still
  carry the metadata.

## [2.9.0] — 2026-12-18

The marketing record (ADR-063): one record per e-mail address decides who gets a newsletter — advertising only with a yes, a notice to every
address with a record; the page `/mail-einstellungen/<token>`, the screen «Marketing-Datensätze» and the section «Marketing» in the contact dialog.
**Upgrading from 2.8.1:** before, let running sends finish and take scheduled newsletters back («Planung aufheben»); then `vendor/bin/z77-db migrate`
(four migrations of module-newsletter) and send nothing until the new release runs. A project with its own recipient source: source contract v1.2
(module README). Rename the menu item «Abonnenten» under System › Navigation by hand.

### Changed

- ⚠️ **BEHAVIOUR CHANGE — module-newsletter: the marketing record decides who gets a newsletter.**
  Advertising reaches only an address whose recorded answer is «ja»; a «Mitteilung» reaches every address with a record, also «nein» and
  «nie gefragt»; an undeliverable address and an address without a record get nothing. «Werbung an Kunden» can no longer be chosen; a stored one needs the yes.
  Every other recipient stays in the list with the reason. It is checked again when the job renders each mail and before a mail is sent again.
  **Steps for an existing installation:**
  1. Before the update: let running sends finish, and take every scheduled newsletter back («Planung aufheben»).
  2. Update, then `vendor/bin/z77-db migrate` (data only: drafts and templates move to the new list; sent and scheduled newsletters are not touched).
     Send nothing until the new release runs: the old one knows the new list without «Rolle» and «Gruppe» and would send such a draft to every subscriber.
  3. Open each draft, tab «Empfänger»: Quelle and Art, then read the count line — an advertising list is much shorter than before.
  4. A project with its own recipient source whose addresses are not active contacts registers a class under `marketingAddresses`
     (module README, «Source contract v1.2»), else that newsletter reaches nobody.
- **module-newsletter:** one recipient list, «Marketing-Datensätze», with the filters «Rolle» and «Gruppe»; `{vorname}` and `{briefanrede}` come from the
  record. The column «Hinweis» can be searched. The CSV import reads a column «Vorname».
- **module-newsletter:** a consent recorded on a contact is taken over into its marketing record, with its origin and time, never over a «nein».
- **module-contact:** the switch «Einwilligung» with «woher» and «am» is gone from the contact dialog; the answer stands under
  Newsletter › Marketing-Datensätze. The two columns stay until 3.0, deprecated. A contact's new e-mail address does not inherit the old consent.
- **module-newsletter:** «Vorschautext im Posteingang» is now «Kurztext neben dem Betreff», «Vorschau für» is «Mail anzeigen für» —
  two different things no longer share the word «Vorschau».
- **module-newsletter:** a subscriber's unsubscribe now records where it came from (the newsletter or the backend); existing ones are filled
  where it is known. No screen changes. Needs the migration (one new column): `vendor/bin/z77-db migrate`.
- **module-newsletter:** a subscriber can hold a periodicity, dates and interests; a project defines the choices in
  `marketingPeriodicities`, `marketingDateLabels` and `marketingInterests` (all shipped empty); they are edited in the record's window
  (Marketing-Datensätze). Needs the migration (one new column, two new tables): `vendor/bin/z77-db migrate`.
- **module-newsletter:** every active contact with an e-mail address now has a marketing record («never asked»); it is created before a
  recipient list is computed. A project can list more addresses with a class under `marketingAddresses`.
  Needs the migration (one new column): `vendor/bin/z77-db migrate`.
- **module-newsletter:** a button or image can lead to a page where the recipient switches advertising on or off himself («Empfänger-Link» ›
  «Werbung ein- / ausschalten», `/mail-einstellungen/<token>`). A yes is taken until 60 days after the send and lifts an earlier unsubscribe, a no always.
  A project words the page its own way with the sentences that differ (`advertisingTexts`), without copying a template.
  The module now reserves the address `/mail-einstellungen`: a website page of that address is no longer reached; a project link named `mail-einstellungen` is refused. No migration.
- **module-newsletter:** Newsletter › «Marketing-Datensätze» replaces «Abonnenten»: every address with its answer to advertising
  (ja / nein / nie gefragt), its origin and time, a filter «Werbung», the project's fields (Periodizität, Daten, Interessen) in the
  window, and «Einwilligung erfassen …» for an address that was never asked. An existing installation keeps the old menu name until it
  is renamed under System › Navigation. No migration.

### Added

- **module-newsletter:** the contact dialog shows a section «Marketing»: the address, its answer to advertising with origin and time, and the other
  contacts the answer holds for. «Bearbeiten» opens the marketing record above the dialog; what is typed in the contact stays. No migration.
- **module-contact:** a module can add a read-only section to the contact dialog with a class under `contactSections`
  (`Sections\ContactSection`). Without one the dialog is as before.

### Removed

- **module-newsletter:** the recipient sources «Kontakte» (`contacts`) and «Members» (`members`) with their classes `ContactSource` and `MemberSource`.
  Member accounts without a contact have no marketing record for now. What a source claims in `RecipientCandidate::$basis` is no longer read (deprecated).

### Fixed

- **module-newsletter:** «Planung aufheben», «Versand fortsetzen», «erneut senden», «Adresse sperren» and «Als Vorlage speichern»
  answered «Newsletter nicht gefunden»; they work now.
- **module-mailing:** «Erneut senden» and «Abbrechen» in the ⋮ of the Postausgang find their e-mail (the same fault).
- **module-creditor:** «Erneut versuchen» and «Entfernen» of a file on «Nicht eingelesen» find their file (the same fault).

## [2.8.1] — 2026-12-16

The green send button of a newsletter keeps to the chosen time; the ⋮ of the lists is centred.
**Upgrading from 2.8.0:** no migration, no configuration.

### Fixed

- **module-newsletter:** the green button in «Senden …» sends at the time in the field «Senden am»; until now it ignored the time and
  sent at once. Sending at once is its own button, «Sofort senden».
- **module-backend:** the ⋮ of a list row stands centred in its hover field again; in most lists the field was cut off on the right.

## [2.8.0] — 2026-12-16

A newsletter shows when it goes out and where it is found; a subscriber has a Briefanrede.
**Upgrading from 2.7.1:** a migration (module-newsletter, one new column): `vendor/bin/z77-db migrate`.

### Added

- **module-newsletter:** a subscriber has a «Briefanrede» («Liebe Anna»), editable in the window and read from the CSV column
  «Briefanrede». `{briefanrede}` now works for the source «Abonnenten» as well; empty greets with «Guten Tag» in the subscriber's language.
- **module-newsletter:** the newsletter list has a column «Versand»: the planned time, then the time it was sent. «Titel» and
  «Betreff» are narrower, «Geändert» is wide enough for name and time.

### Changed

- **module-newsletter:** after «senden» or «planen» the window shows the tab «Versand» («Geplant für Mi 16.12. 10:50, an 12 Empfänger»),
  and the message names the list's tab where the newsletter is found.
- **module-newsletter:** the send window proposes now + 5 minutes for «Später senden»; a time already past gets a new proposal.
  Enter in the window no longer sends at once. One recipient reads «1 E-Mail senden».
- **module-mailing:** an empty «Wartend» leads to the sent e-mails.

### Fixed

- **module-newsletter:** the message after sending counted the excluded recipients too.

### Docs

- **README:** installing straight on a server over SSH, without PHP or Composer on the PC — what to watch for.

## [2.7.1] — 2026-12-16

The backend says which release is running.
**Upgrading from 2.7.0:** no migration, no configuration.

### Changed

- **module-backend:** the last line of the user menu names the release («z77 · 2.7.0», with later commits «2.7.0 + 3 Änderungen»)
  instead of the commit, which stays in the tooltip. A project that takes z77 from Packagist sees its version there too, not «Entwicklung».

## [2.7.0] — 2026-12-15

A new installation is a demo until somebody takes the flag out.
**Upgrading from 2.6.0:** no migration. An existing installation has no `isDemo` in `config/client/systemConfig.inc.php` (the file is never
overwritten) and stays a real one, its PDFs do not change. An existing DEMO needs the line `'isDemo' => true,` added there by hand.
⚠️ A NEW installation is seeded with `isDemo = true`: remove it at go-live, before the first real invoice — an issued invoice is
archived as it was printed, with the stamp.

### Added

- **demo installation (kernel):** `isDemo` in `config/client/systemConfig.inc.php`. While it is set, every page of every PDF the
  framework creates carries «Demo» across the content and the line «Demo-Dokument: ungültig und nicht zahlbar» at the top.
- **module-debtor:** on a demo installation the payment part prints and encodes a sample IBAN instead of the entered one (invoice
  and dunning notice), so nothing is payable to a real account.
- **module-backend:** «Demo» in the top bar, beside the name of the installation; the SUPER_USER's dashboard names the open step.
- **installer:** says so after a run while the installation is a demo.

## [2.6.0] — 2026-12-15

The log files can be downloaded in the backend.
**Upgrading from 2.5.0:** no migration. `composer install` / `update` adds the menu entry «Logs» at the end of Service; on a
server in the release layout it has to be added there (INST-NAV-SHARED-001). A project with its own `backendConfig` adds
`LogFileController` with `SUPER_USER` to the group `service`, else an ADMIN can open the page too.

### Added

- **module-backend:** Service › Logs: download the installation's log files (technical errors, sign-ins, forms, API,
  KI-Assistent). SUPER_USER only; nothing is shown, changed or deleted there.

### Fixed

- **uploads (kernel):** a size limit that ends in a zero lost it in the hint and the error message: «bis 20 MB» read «bis 2 MB»,
  100 MB read «1 MB». Only the text was wrong, the limit itself was right.

## [2.5.0] — 2026-12-15

Who signed in, when and from where: a sign-in log for the backend, the member area and the app, and two alarm mails.
**Upgrading from 2.4.4:** no migration. `composer install` / `update` adds the menu entry «Anmeldeprotokoll» at the
end of Stammdaten › System by itself; unwanted, switch it inactive (deleted, the next run brings it back). ⚠️ Not on a server
in the release layout: `data/` is shared there and composer never runs, so the entry has to be added on the server, by hand
under Stammdaten › Navigation or by a merge of the seeds (`docs/topics/installer.md` INST-NAV-SHARED-001). A project with
its own `emailConfig` copies the entries `accessAlarm` and `errorAlarm` from the framework's file, else nobody can be named
for the two alarm mails. A project with its own `memberConfig` or `apiConfig` copies the key `accessLogNames`, or declares
it in `App/Config/accessLogNamesConfig.inc.php`; without it the list shows «Mitglied 17» instead of the name. The log holds
personal data for 12 months: a paragraph for the project's privacy text stands in `docs/topics/access-log.md`.

### Added

- **sign-in log (kernel, module-backend, module-member, module-api):** every sign-in, refusal and change of access in the
  backend, the member area and the app is recorded, with time, address and device: `logs/access-YYYY-MM.jsonl` and
  `logs/access-refused-YYYY-MM.jsonl`, deleted after 12 months. New screen Stammdaten › System › Anmeldeprotokoll (ADMIN),
  with the filters «Ergebnis» and «Bereich». No password, code or e-mail address is stored, nor a user name that does not exist.
- **alarm mails (kernel):** Service › E-Mail has two new entries, both without a recipient until somebody is named.
  `accessAlarm`: 20 refused sign-ins within an hour, or a remembered device that was possibly copied. `errorAlarm`: a page
  answered with an error 500 (the place of the error, never its message).

### Changed

- **module-member:** resuming through a remembered device is now a `login` in the member's account log too, with detail
  `remembered`.

## [2.4.4] — 2026-12-15

The same title for the same fact in every backend list, and one left line in the backend's left column.
**Upgrading from 2.4.3:** nothing to run — no migration, no config change; `composer install` /
`update` copies the new stylesheet. Stored column choices stay valid.

### Changed

- **backend lists:** the same fact has the same title in every list. The customer is «Kunde» (was
  «Name» in Debitoren and Rechnungen, «Debitor» in Mahnungen), the person behind an entry «Von» (was
  «Wer» in the change logs), its time «Zeitpunkt» (was «Zeit» in «Abschlüsse und MWST»), the manual
  order of the order statuses «Reihenfolge» (was «Sortierung»).
- **backend lists:** every column title starts with a capital letter («Fällig», «Offen», «Bezahlt am»,
  «Nächste Stufe», «Deklariert»). Status values in a badge stay lower case.
- **module-backend (left column):** the button of the action cell («Neuer Auftrag», «Journal verbuchen …»,
  «Daten sichern», uploads, pickers) is left-aligned instead of centred; the area's name, the button,
  «Dashboard», the fiscal-year and bank-account selection and the menu entries start on one line.

## [2.4.3] — 2026-12-15

Quieter column heads in every backend list, and the same title for the same number everywhere.
**Upgrading from 2.4.2:** nothing to run — no migration, no config change; `composer install` /
`update` copies the new stylesheet. Stored column choices stay valid. A project with its own override
of module-order's `OrderController/edit` passes the new `chosen` to `_addressCases`; a project list
whose cells are no `<label for>` of their column's search names that column in `shownFinds`, otherwise
its search can only be reached with the keyboard.

### Changed

- **backend lists:** a column head shows no magnifier and no ↕ any more; only the column the list is
  sorted by carries an arrow (↑ or ↓), from the start because every list has a default sort. The
  search of a column opens by a click on one of its cells, or on the search value after the title
  while a search is active; an unreadable search value is shown in red with a wavy line. The window
  «Kunde wählen» keeps the magnifier at «Name», because a click on a name takes the customer. The
  help texts say so.
- **backend lists:** the sort arrow stands right of a left-aligned column title and left of a
  right-aligned one («↓ Nr.»), so a title keeps the edge of its cells.
- **backend lists:** the customer number is titled «Kd-Nr.» in every list (was «KD-Nr.» or
  «Kundennr.»), the invoice number «Re-Nr.» (was also «Rechnung» in orders and dunning,
  «Rechnungs-Nr.» in the Kreditorenjournal).
- **module-order (order window):** the address selects of the cards «Rechnung» and «Lieferung» start
  with the short «Adresse» (was «Rechnungsadresse des Kunden» / «wie Rechnungsadresse»); the card
  shows below which address it is. Before a customer is chosen the card «Rechnung» says «Zuerst einen
  Kunden wählen.» instead of claiming that the customer has no address.
- **kernel (list head):** `partials/listHead` takes the optional `shownFinds` — the search keys whose
  head keeps the magnifier, for a column whose cells cannot open the search.

### Fixed

- **module-financial (journal report):** a click on a cell of «Nr.» (beside the number) or «Soll»
  opens the search of that column, as in the other lists.

## [2.4.2] — 2026-12-15

The backend's view switcher is an icon, and the active tab in Schwarz-Weiss is black. **Upgrading from
2.4.1:** nothing to run — no migration, no config change; `composer install` / `update` copies the
new stylesheet. A project with its own override of `partials/shell/topbar` takes the new switcher
markup over: the old pill's styles (dot, chevron) are gone.

### Changed

- **module-backend (top bar):** the switch between frontend and backend is an icon button («Ansicht
  wechseln») in the same square as the help button beside it; its menu shows an icon per view and
  marks the current one with a ground and a check mark.
- **module-backend (Schwarz-Weiss):** the active tab is white on black, like the primary button,
  instead of blue, and the first tab's fill starts flush with the cards below. The other palettes
  are unchanged.

## [2.4.1] — 2026-12-15

No text is set in capitals any more. **Upgrading from 2.4.0:** nothing to run — no migration, no
config change. The stylesheets changed: the project's `composer install` / `update` copies them to
`public/assets/`. A project that compiles its own stylesheet or overrides a template keeps its capitals
until it changes them there.

### Changed

- **all modules:** no text is set in capitals any more — block titles, labels, the environment
  pill, table heads, the Drive's badges, the frontend's eyebrows, form labels and language links, the
  member area's rail headings, the statistics report. Small labels went up one size. Abbreviations and codes
  (MWST, IBAN, DE) stay. A project with its own stylesheet keeps its own look (ADR-051 addendum).
- **module-debtor (PDF):** the watermark and the note of an invoice preview read «Vorschau»
  instead of «VORSCHAU».

## [2.4.0] — 2026-12-15

A project sets its PDFs in its own fonts. **Upgrading from 2.3.2:** nothing to run — no migration,
no config change; without an entry in `pdfConfig` every PDF stays in Helvetica. Update all `z77/*`
packages together: `module-debtor` 2.4.0 calls a method the kernel has only since 2.4.0. How a
project sets up its fonts: `docs/topics/pdf.md`, «set up the project's fonts».

### Added

- **kernel shared (PDF):** a project sets all its PDFs in its own fonts. `pdfConfig` `fonts` names a
  font per role (`text` and `strong` required; `textItalic`, `strongItalic`, `accent`, `mono`
  optional), and the new command `vendor/bin/z77-pdf-font` converts a TTF. A character the font lacks prints as its plain spelling. Without
  an entry every PDF stays in Helvetica (PDF-FONT-002, `docs/topics/pdf.md`).
- **kernel shared (PdfDocument):** `font('M')` and `mono()` for a project's own layouts,
  `withCoreFont()` for a block that must stay in Helvetica.

### Changed

- **module-debtor (`pdf/qrBill`):** the payment part is drawn in Helvetica whatever font the project
  configures. A project with its own override of `pdf/qrBill` wraps its drawing in
  `$pdf->withCoreFont()` before it configures a font.

## [2.3.2] — 2026-12-13

One fix after the 2.3.1 deploys, tagged on the commit a project already runs (the tag sits on the
fix itself; this changelog cut follows it). **Upgrading from 2.3.1:** nothing to run.

### Fixed

- **kernel core (FileResponse, ByteSourceResponse):** a `public` answer no longer carries the session
  limiter's `Expires: 1981` and `Pragma: no-cache` beside its `Cache-Control` — seen on the first
  `/media` hit of a not-yet-materialized variant (DMS-PUBLIC-CACHE-001 addendum 2).

## [2.3.1] — 2026-12-13

The owner's hand check of 2.3.0 on a live project and the decisions of the next morning: the
upload row and its summary flash, the camt ZIP summary, «ohne MWST» for a receipt of a mandator not
liable to VAT, the `xl` variant's quality, the partition guard's `Expires`, and two test harnesses
that coloured every full run red. **Upgrading from 2.3.0:** nothing to run — no migration, no
config change. After the deploy the first `/media` request that reaches PHP rewrites each
partition guard and sweeps the partition once (log «[dms] media guard written to …»). Stored `xl`
variants keep their bytes until `php vendor/z77/module-dms/bin/dms-rebuild-variants.php --apply`;
a project with its own `xl` in `imageProfilesConfig.inc.php` sets `'q' => 82` there itself if it
wants the same. Receipts captured before and still «MWST fehlt» stay so — pick «ohne MWST» once.

### Changed

- **module-dms:** the built-in `admin` profile's `xl` variant encodes at quality 82 (was the
  installation's 90): a source no wider than 2048 px is not downscaled, and its re-encode at 90
  came out heavier than the source (DMS-VARIANT-XL-SOURCE-001, owner 2026-12-13). Stored images
  follow after `bin/dms-rebuild-variants.php`; a project profile sets its own `'q'` on `xl`.
- **module-dms:** the partition guard (`public/media/<slug>/.htaccess`) unsets a host's `Expires` beside
  its one-day `Cache-Control`, so a static copy carries one lifetime (DMS-PUBLIC-CACHE-001 addendum,
  owner 2026-12-13). The changed guard is rewritten and each partition swept once on the first
  `/media` request that reaches PHP after the deploy.
- **tests:** `file-delivery-browser` gives the headless PDF viewer 12 tries at a 10 s virtual-time
  budget (were 8 at 5 s) — one of the two PDF checks stayed grey in about one run of three
  (TEST-PDF-RENDER-FLAKE-001, owner 2026-12-13).

### Fixed

- **kernel shared (upload):** a refused file's long reason no longer runs out of its row with a
  horizontal scrollbar — the row shows the short state «nicht gespeichert» at the name, the reason
  wraps in the line under it.
- **kernel shared (upload):** the summary flash at the end of a run appeared twice — it goes out
  once now, also when the first file of a drop is refused at once.
- **module-debtor:** a ZIP without any camt.054 in it (e.g. a camt.053) said «keine neue Meldung —
  alle 0 waren bereits eingelesen»; it says «keine camt.054-Meldung in dieser Datei» now
  (BANK-IMPORT-ZIP-SUMMARY-001).
- **module-receipt:** a mandator not liable to VAT gets a receipt captured without a template as
  «ohne MWST» instead of «MWST fehlt»; receipts captured earlier and still undecided keep «fehlt»
  (RECEIPT-VAT-002).
- **tests:** `backend-shell-browser` follows RAIL-ALIGN-001 — the rail's first menu entry is checked
  on the line of the work side's first text line (a list card), not right under «Dashboard»; the
  dashboard page carries its real `--sections` rail (SHELL-MENU-TOP-001 closed, SCSS untouched).

### Docs

- **module-dms:** the `xl` variant of a source no wider than 2048 px can be heavier than the source
  — cause and options recorded for the owner (documents.md DMS-VARIANT-XL-SOURCE-001).

## [2.3.0] — 2026-12-12

The DMS image variants, handed over by a client project: the quality of computed variants as a
setting (installation-wide and per variant), progressive JPEG, a sharpening switch per image
profile, and a CLI that recomputes the stored variants. **Upgrading from 2.2.0:** nothing to run —
no migration, no config change needed (`imageVariantQuality` is 90 when absent, the pixels as
before). New uploads get progressive variants at once; stored variants change only through
`php vendor/z77/module-dms/bin/dms-rebuild-variants.php` (trial run; `--apply` writes). An own
`BlobStorage` implementation must add `deleteVariant()`.

### Added

- **module-dms:** the quality of computed image variants is a setting, and JPEG variants are
  progressive (documents.md DMS-VARIANT-QUALITY-001). `dmsConfig['imageVariantQuality']` (default 90,
  as before) is the installation's value for JPEG and WebP; `'q' => N` on a variant in the project's
  `imageProfilesConfig.inc.php` is that variant's deviation. Integers from 1 to 100; anything else
  throws. Without a setting a project gets the same pixels as before, only progressive.
- **module-dms:** `'sharpen' => false` on an image profile switches the sharpening after the
  downscale off for that profile's variants (default on, as before) — about 40 % lighter files.
- **module-dms:** `php vendor/z77/module-dms/bin/dms-rebuild-variants.php` recomputes the variants
  of the images already stored — trial run by default, `--apply` writes, `--id=N` for one document.
  Idempotent; originals and addresses stay. A variant's `/media` address now carries the variant's
  own content stamp as `?v=`, so recomputed variants are fetched anew while unchanged ones keep
  their address. `BlobStorage` gains `deleteVariant()` — an own implementation of the interface must
  add it.

## [2.2.0] — 2026-12-12

Three weeks of the business suite in daily use, plus the security release: the VAT return end to
end (computation, «MWST buchen» / «Aufheben», reverse charge, corrections of earlier periods, the
yearly overview, the account lock), the newsletter module (first tag of `z77/module-newsletter`),
contact groups and the column chooser «Spalten» on every standard list, the dunning screen, the
content cards of Webseiten › Inhalte, «Schliessen» gone from the windows — and the fixes of the
external security review (packages 01–09, Codex / GPT-6, 2026-12-11/12) and of the own security
verification: member sessions and 2FA, the API device channel, request decoding and CSRF, DMS
delivery, page and data cache, bank claims, public forms and GeoIP, backup and restore.
**Upgrading from 2.1.1:** run `php vendor/bin/z77-db migrate` (24 migrations: financial, mandator,
creditor, receipt, contact, mailing, newsletter, order) and `composer install` (assets, `base.css`).
The APCu stamp moves to `shared/var/lib/apcu.stamp` (`deploy.php` creates the directory; the pool
is cleared once) and the page cache repopulates once (`var/cache/pages.generation`). API idempotency
records of the old namespace are orphaned once; a resend still in flight may answer 409 for up to
24 h. Copy the new `.releases/lib.php`, `deploy.php` and `check.php` into every project —
`target.json` entries with a trailing slash or duplicate shared-store names are refused from now on.
A backup root gets one `.<type>.lock` per backup type. `LocalFiles` / `LocalFileResolver` are gone
(a project that called `LocalFiles::path()` needs its own constrained reader). A TLS-terminating proxy in
front of the server must set `HTTPS=on`.

### Added

- **module-backend, kernel shared:** Webseiten › Inhalte shows ONE CARD PER GROUP in the dashboard
  tile's look, with an order of the contents per card set by hand (owner decision 2026-12-10, board
  «Inhalte-Karten» K1–K19; replaces the standard list of 2026-12-09). Cards in the config order of
  `contentGroups`, «Ohne Gruppe» last and only when it has contents, an empty group as a card with
  «0»; two columns on a wide pane. Per row: grip ⠿ · «Aktiv» · ⋮ · Titel (a click opens «Bearbeiten»;
  the sign «Variante») · Schlüssel · Geändert. Move by dragging the grip inside the card, Alt+↑ /
  Alt+↓, or ⋮ «Nach oben» / «Nach unten» — one order per website for every language, kept per slug
  next to the group (`ContentGroup` gains `position`; old records read as «none» and sort by title,
  no migration). A new content and a content whose group changed go to the end of their card; the
  «+» in a card head opens «Neuer Inhalt» with the group preset; cards fold, remembered per user.
  One search over all cards from a card's column head; no column sort, no «Spalten». A save in place
  redraws only its row. New routes `content/content/move` and `system/system/fold-card` (EDITOR).
- **kernel shared:** the card list — a shared, opt-in block for entries grouped into cards and
  ordered by hand (`Listing\CardList`, `Listing\ManualOrder`, partials `cardList`, `cardListCard`,
  `cardGrip`; `UserPreferences` `card_folds`). core.js «rows» learns `[data-rows-post]`: a rows box
  that saves its order itself (`{key, to, place}`), puts the rows back on a refusal, Esc or a
  release outside the box (listing.md LIST-DRAGSORT-001 closed for card lists).

- **module-backend, kernel shared:** Webseiten › Inhalte is a standard list (owner decision
  2026-12-09, board «Inhalte» variant B without the column «Sprachen»). One row per content in the
  editing language: «Aktiv» · ⋮ · Titel · Gruppe · Schlüssel · Versionen · Variante · Geändert ·
  von («Blöcke» off by default in «Spalten»); sorted by Gruppe, then Titel, a content without a
  group last; column search on Titel, Gruppe, Schlüssel and «von»; the filter «Status: Aktive ▾»
  beside the language tabs. Versions are no list rows any more: ⋮ «Versionen (n) …» (or a click on
  the count) opens the window «Versionen» with the version actions (preview, restore, delete); the
  open variant's actions (edit, preview, publish, delete) moved into the row's ⋮. New field
  «Gruppe» in the content dialog — a fixed list in `backendConfig['contentGroups']` (defaults
  Seiten · Rechtliches · Bausteine · Mails; a project replaces it). The group belongs to the
  CONTENT, the same for every language (owner decision 2026-12-09): kept once per slug in the new
  `ContentGroup` store (`data/content_groups/<slug>.json`, `ContentGroupService`), not on the
  language documents — a save in any language sets it for all, a variant shares it, a restore or
  publish never brings back an old one; deleting a content's last document drops it. New route
  `content/content/versions` (EDITOR).

- **module-contact, module-debtor, module-order, module-creditor, module-newsletter:** a contact
  that no document references can be deleted (owner decision 2026-12-09, CONTACT-ERASURE-001
  part 1). «Löschen …» in the contact dialog asks, naming the contact; a contact with documents is
  refused with the reasons («Hat Rechnungen», «Hat Aufträge», «Hat Kreditorenrechnungen») and the
  hint to deactivate it. `ContactService::delete()` asks the new opt-in registry
  `Usage\ContactUsages` (config key `contactUsage`, interface `ContactUsageInterface`:
  `blockers()` / `release()`; module-contact knows no other module) and deletes in ONE unit of
  work: the modules' own rows (an empty debtor or creditor profile with its IBANs; the newsletter
  recipient rows keep their e-mail / name copy and lose the link, `deleted:<row id>`; draft
  exclusions go; the suppression list stays), the group memberships, the address links and an
  address no other contact uses. POST with an entity token. No schema change. Anonymising a
  contact with documents (part 2) is not built.
- **module-contact, module-debtor, module-order:** two contact-list columns, off by default and
  offered in «Spalten» (owner 2026-12-09). «Kundennr.» — module-debtor's customer number,
  contributed through the new opt-in registry `Columns\ContactColumns` (config key
  `contactColumns`, interface `ContactColumnInterface`: an SQL expression for value, exact search
  and sort; module-contact knows no debtor), shown after «Name» on Kontakte and after «Kunde» on
  Aufträge; without module-debtor it does not exist. «Gruppen» — the contact's direct groups by
  their new «Kürzel» (`contact_group.code`, max 8, unique, optional; a group without one by its
  shortened name), the paths on hover, searchable by code. Migration
  `Version20261209150000` (module-contact, schema only, expand). The kernel's lists learn columns
  off by default (`Column::$offByDefault`, `UserPreferences` `list_columns_shown`, `optional[]`
  of the chooser).
- **module-debtor:** the dunning screen (Auftragswesen › Mahnungen) in three tabs «Fällig ·
  Gemahnt · Erledigt» with counts. «Fällig» keeps the Stichtag and «Mahnlauf starten»; after a
  run the screen shows «Gemahnt» filtered on that run. «Gemahnt» lists every dunned invoice with
  something open (also a paid invoice whose fee is open) with its latest notice — level, date,
  open amount today, open fee, «Versand», «nächste Stufe» (incl. «letzte Stufe») — filters
  «Mahnlauf», «Versand», «Stufe», and «Per E-Mail senden …» for the ticked notices. «Erledigt»
  shows settled dunned invoices as bezahlt, gutgeschrieben or abgeschrieben, filter «Zeitraum»
  (from «letzte 90 Tage») and «Wie». The list of runs below the due list is gone.
- **module-financial / module-debtor / module-receipt:** an account a module needs firmly can no
  longer be switched off in the chart — «Das Konto 1100 wird von «Debitoren» gebraucht — es kann
  nicht ausgeschaltet werden.» Modules name their accounts under the new config key
  `requiredAccounts` («Debitoren»: the six debtor accounts and active payment targets; «MWST»: the
  VAT accounts while liable; «Bankkonten»: active bank accounts, «Privat», the transfer account;
  «Belege»: active payment methods; «Geschäftsjahre»: the year opening's two accounts). New `AccountService::activeLocks()` for the screen and
  `AccountActiveLockedException`; switching on stays free.
- **module-financial / kernel / module-backend:** the new chart of accounts screen (board
  «Kontenplan», owner 2026-12-09). The toolbar leads with tabs «Alle» · «1 Aktiven» … «9
  Abschluss», then the filter «Status», «Alle öffnen» / «Alle schliessen» and the help; «Alle»
  shows every class with its head row, a class tab its tree without a head. No search field: a
  click on an account's number or name opens that column's search, the hits shown within the tab
  with their path open (new shared `Shared\Listing\TreeSearch`, opt-in for every tree;
  `partials/listHead` takes `sortable => false`). Rows lead with the switch «Aktiv» (also on
  groups) · pencil · chevron · number · name; an account a module needs shows its switch on and
  disabled with the reason. Edit and «+ Konto» open a centred window («Konto 1100 — …», «Gruppe
  110 — …», «Konto anlegen»; «Speichern» only, the × closes); a new account or a move reloads the
  tree region, other saves replace the row. Badges «Nur Modul» / «Nur MWST» / «Nicht auf Belegen»
  behind the name, the type only where it differs from its group's; no «Inaktiv» badge. On a phone
  the toolbar wraps to a second line (`.be-toolbar--wrap`). A save that reloads the tree keeps the
  groups that were open and opens the path to the saved row (`TreeSearch` `opened` / `reveal`;
  core.js: `refresh-region` carries a region's `data-fetch-region-keep` values and the answer's
  `params`).
- **module-newsletter / module-contact:** the newsletter source «Kontakte» has a second field
  «Gruppe» — «Alle Gruppen» or one contact group, shown by its path («Kunden › Schweiz ›
  Deutsch»); a group includes its sub-groups and combines with «Rolle» (both must hold). A chosen
  group that is deleted later blocks the send («Die gewählte Gruppe gibt es nicht mehr — bitte eine
  andere wählen.») and is never silently widened to all groups. New read
  `ContactGroupRepository::contactIdsIn()`.
- **module-contact / module-backend:** «Kontaktgruppen» — the operator's own tree of contact
  groups (Kontakte › Kontaktgruppen: create, rename, move; delete is refused while a group has
  sub-groups, its contacts lose the group), the groups of a contact in its dialog, and the
  filter «Gruppe» of the contact list (a group includes its sub-groups).

- **kernel / module-backend:** the column chooser «Spalten» of the standard lists — each backend
  user chooses per list which columns he sees; the choice is stored with his account. First list:
  Debitoren (offene Posten); «Re-Nr.» and «Name» always stay, a chosen set scrolls sideways
  instead of dropping columns on a desktop.

- **module-debtor / module-order / module-article:** «Spalten» also on Rechnungen (one choice for
  every tab), the Faktura-Journal (each tab its own), Aufträge (one choice for every tab),
  Auftragsstatus and Artikel. Always shown: the number and the name of the row, «Hinweis» in the
  Faktura-Journal; the switch «Aktiv» leads the row and is no column of «Spalten».

- **module-creditor / module-financial / module-receipt:** «Spalten» also on Kreditoren, the
  Kreditorenjournal (open and posted each its own), Bankkonten, Bewegungen, the Änderungsprotokoll
  (both tabs), the Journal under Auswertungen, the MWST entries, the Belegjournal (open and posted),
  Belegvorlagen and Zahlungsarten. Always shown: the identifying columns, and «Zustand» in both
  journals (what blocks the posting). The Journal PDF still prints every column.

- **module-contact / module-mailing / module-newsletter / module-api:** «Spalten» also on Kontakte
  («Name» always stays), the Postausgang («Empfänger» and «Betreff»; one choice for every tab),
  Newsletter («Titel»; one choice for every tab), Abonnenten and Sperrliste (each its own; «E-Mail»)
  and App-Benutzer («Verknüpfte Person» and «App-E-Mail»; one choice for both tabs). The lists inside
  the newsletter window («Empfänger», «Versand») offer no «Spalten».

- **module-newsletter:** the job `newsletter-retention` («Newsletter-Empfänger anonymisieren»)
  anonymises the recipient rows of every newsletter whose send ended more than 12 months ago — the
  counts stay, address, name and values go, their links open nothing. Ships without a schedule:
  switch it on in Service › Jobs.

- **module-order:** the quote and the order confirmation name their payment terms — the fact
  «Konditionen» with the terms' label («30 Tage netto»), and the terms' document text under the
  total when one is set (Stammdaten › Zahlungskonditionen), as on the invoice.

- **kernel:** `#[Stateless]` on an action or a controller class: an anonymous read (GET / HEAD)
  runs without a session — no session cookie, no session file, no page cache. `html()` and
  `fetch()` keep working without session feedback (`fetch()` gives the same bytes as before for an
  answer without messages). A marked action must be public (role `guest`), or the installation
  refuses to boot it. A preview for a signed-in person stays an unmarked action.
- **kernel:** the cross-origin POST door now also refuses to boot on an action that requires a
  role other than `guest` — the door has no login check.

- **kernel:** a cross-origin POST door for a form on a foreign site (an embedded widget's
  enquiry): one action opened by `#[CrossOriginPost]` AND its entry in the module's
  `crossOriginPosts`, run without a session or cookie behind `CrossOriginPostGuard` (POST,
  fetch mode, urlencoded, ≤ 16 KB, `Origin` checked by the project's `CrossOriginPolicyInterface`,
  a signed `FormStamp` instead of the CSRF token, per-IP throttle), CORS headers on every answer,
  JSON only. New key file `config/client/cross-origin.inc.php` (`stampKey`); without it the door
  stays shut. Nothing changes for any other action.

- **module-backend:** the dashboard's rail is no longer empty — it lists the dashboard's tiles,
  each with its glyph; the tile head is a band in the accent colour over the whole tile width.
- **module-backend:** an eighth colour palette «Schwarz-Weiss» (black on white, white on black;
  service panel › Aussehen), and it is the new default: a new user, or one without a stored
  palette, gets it; a stored palette is kept. In light mode its left column is white with a black
  line instead of a dark band; «Bestätigen» stays green. The seven other palettes are unchanged.

- **module-financial + module-vat:** the VAT return computes reverse charge and the three
  input-tax corrections (VAT return wave 1, owner decisions of 2026-11-25). A period with
  reverse-charge lines is no longer refused: 382 / 383 and the input share in 400 / 405 (the
  tree «Herkunft» adds up to the form to the Rappen), plus the warning «Bezugsteuer (…) mit vollem
  Vorsteuerabzug gerechnet — … korrigiert den Abzug von Hand (Feld 415).» to confirm at «MWST
  buchen». New tax categories Einlageentsteuerung (410), Vorsteuerkorrektur (415) and
  Vorsteuerkürzung (420), always on the input account «Investitionen / übriger Betriebsaufwand»
  (1171). New seed codes `UL` (Leistungen im Ausland, 221), `VE`, `VK`, `VN` (rate 0, Sammelbuchung
  only), `BM`, `BI`, `BM2`, `BI2` (reverse charge at the normal and the reduced rate). An existing
  installation gets the missing ones once — opening Stammdaten › Finanzen › MWST-Codes or the
  setup check creates them («Neue MWST-Codes angelegt: …»), an existing code of that name is never
  changed; one with another category is reported (setup step «MWST-Codes: Code mit fremder
  Kategorie»).
- **module-financial:** the lock of the VAT accounts (ADR-042 addendum 2 of 2026-11-25, point 7).
  From «Abrechnung ab» to «Abrechnung bis» of a liable mandator the accounts for VAT owed and input
  tax — read from the mandator, no flag on the account — carry only the tax lines z77 computes from
  the tax codes; any other amount there is refused with one sentence («Auf dem MWST-Konto «…»
  stehen … — ein MWST-Konto nimmt nur die Steuer, die z77 aus den MWST-Codes berechnet»). Exempt:
  the VAT return's own entries, the year opening, a reversal by the ledger, a change of text or
  date with unchanged lines. The settlement account and 1179 stay open.
- **module-financial:** the Sammelbuchung writes its tax lines itself from «Abrechnung ab» on:
  one computed line per VAT account and side in the read-only block «MWST-Zeilen (berechnet)»
  before the total, a narrow column «Steuer» (empty = computed, a voucher tax within the one-line
  entry's tolerance), «nur Steuer» rows (base 0.00, the code's rate — VM / VI on their input
  account, VE / VK / VN with the account left empty), reverse charge with both lines. An uncoded
  row on a VAT account is a row error. An older entry with typed tax lines opens with them taken
  over when they match; one that does not match shows the error at its line.
- **module-financial:** the chart of accounts marks the mandator's VAT accounts «nur MWST» as soon
  as «Abrechnung ab» is set (also a day ahead); their dialog shows the fixed line «MWST-Konto des
  Mandanten — ab {Datum} («Abrechnung ab») nur Steuerzeilen, die z77 aus den MWST-Codes rechnet.»
  instead of the switch «Nur durch Module bebuchbar».
- **module-financial:** the dashboard names the VAT return that is due — «MWST-Abrechnung
  3. Quartal 2026 fällig bis 29.11.2026» (60 days after the period, urgent after the due day),
  linked to the return page; only for a mandator that settles its VAT in z77.
- **module-mandator:** «Rhythmus gilt ab» on the tab «UID und MWST» (owner follow-up F-3,
  MANDATOR-VAT-RHYTHM-001 resolved). A rhythm change is entered with the 1 January it applies
  from; the years before keep their rhythm («Davor: Quartal bis 31.12.2027» under the field). A
  change is accepted only on a 1 January and only once every VAT period before it is posted —
  refused at the field otherwise. New account «Vorsteuer, noch nicht abgerechnet» on the tab
  «Konten» (KMU 1179, the transit account for catching up input tax; pre-filled on a new record,
  empty on an existing one), asked by the setup check while liable; the KMU chart file carries the
  row 1179 («Nur durch Module bebuchbar»). Migration `Version20261126110000`.
- **module-creditor:** a warning at «MWST buchen» for a posted creditor invoice of the period in a
  foreign currency or from an address abroad with a line «ohne MWST» and no reverse-charge line —
  «… eine Zeile «ohne MWST» — prüfen, ob Bezugsteuer geschuldet ist.» (`ForeignWithoutVatCheck`,
  the first ten named, the rest counted; confirmed with the one tick, never a block).
- **module-financial (API):** `Services\VatAccountMap` — the one table of the VAT accounts' signs
  and of the lock (`taxLines()`, `mayCarryCode()`, `lockedAccounts()`, `accounts()`);
  `VatReturn\VatAccountExpectation`; `PostingRules::assertVatLinesComputed()` with the reasons
  `PostingRefusedException::VAT_LINE_NOT_COMPUTED` / `TAX_CODE_ON_VAT_ACCOUNT` and
  `LedgerService::vatLineRefusalText()`; `LedgerService::vatAccountKey()`, `vatSettings()`, the
  key `VAT_INPUT_PENDING_ACCOUNT` in `vatReturnAccount()`; `GrossEntryBuilder::build(…, $rateDate,
  $reverseCharge)`, `buildSplit()`, `taxCorrectionLimit()`, `Ledger\GrossPartKind` (`Standard` |
  `TaxOnly`) and `GrossPart::$kind` / `$taxBase`; `VatSettlement::claimableFrom()` (the first day
  of the first VAT period not yet posted) and `inputTaxDeferral($paymentDate)` →
  `VatReturn\InputTaxDeferral` — the INPUT-TAX catch-up rule only, by the payment date (reverse
  charge has its own rule, by the invoice date — not built). The documents call the catch-up and
  the tax-only and reverse-charge branches from the next wave on.
- **module-vat (API):** `TaxCategory::InputSubsequent` / `InputCorrection` / `InputReduction`,
  `isDebitNatural()`, `carriesTax()`, `allowsTaxOnly()`, `isManualOnly()`;
  `FormEdition::inputCategoryOf()`; `TaxCodeRepository::selectable($keep, $includeManualOnly)`;
  `VatCalculator` refuses an input-tax correction code (`ManualOnlyTaxCodeException`);
  `Services\VatSeedUpgrade`, `ProjectHealth\VatSeedCodesCheck` (setup slot 41).
- **module-receipt (API):** the shared VAT select for receipt, template and creditor line —
  `ReceiptFields::vatChoice()` / `vatToken()` (`-` «ohne MWST», a code, a code + `:nur-steuer`),
  `ReceiptChoices::taxChoices()` (no window renders it yet); `ReceiptFields::vatAccountRefusal()`,
  `lockedVatAccounts()`, `ReceiptChoices::offeredAccount()`.
- **module-debtor (API):** `AccountingGateway::lockedVatAccounts(\DateTimeImmutable $date)` — a NEW
  method of the port: an own implementation of `AccountingGateway` must add it (`[]` without a
  bookkeeping, as `NullAccountingGateway`); `AccountingRefusedException::VAT_LINE_NOT_COMPUTED` /
  `TAX_CODE_ON_VAT_ACCOUNT`.
- **Projects (wave 1):** run `php vendor/bin/z77-db migrate` (financial `Version20261126100000`,
  mandator `Version20261126110000`), then open Stammdaten › Finanzen › MWST-Codes once (the new
  codes); an existing chart creates 1179 by hand and names it on the mandator.
- **module-receipt:** the «nur Steuer» receipt and template (VAT return wave 2, owner decisions of
  2026-11-25) — «VM — nur Steuer» for import VAT: the amount is the input tax, «Soll» is set from
  the code («automatisch») and locked in the window. The receipt window and the template window
  offer the VAT codes in groups («Vorsteuer», «Nur Steuer (…)», «Umsatzsteuer»); a company not
  liable to VAT is offered «ohne MWST» only, and the save refuses a code.
- **module-receipt, module-creditor:** «Vorsteuer nachholen». A receipt (by its voucher date) or a
  creditor invoice (by «bezahlt am») with input tax in an already posted VAT period is no longer
  blocked within the calendar year: «Journal verbuchen» posts the expense on its date without VAT
  and catches the tax up on the first day of the running period — a second entry
  (`receipt:{id}:vat` / `creditor:{id}:vat`) through the mandator's account «Vorsteuer, noch nicht
  abgerechnet» (1179); the window names it in a grey line («… ist abgerechnet — Aufwand am … ohne
  MWST, Vorsteuer … am … nachgeholt.»), the posted document shows both entries. Across the
  calendar year it refuses with «Vorsteuer aus {Jahr} wird nicht nachgeholt — … «ohne MWST»
  verbuchen und die Vorsteuer als Korrekturbuchung zu {Periode} erfassen.»
- **module-creditor:** an invoice line «nur Steuer» (import VAT) — «Konto» is derived from the
  code and locked in the window; the creditor learns the kind together with the code.
- **module-creditor:** import VAT whose invoice date and payment date lie in different VAT periods
  is named twice, never blocking: a grey line in «Journal verbuchen» and the warning
  «Einfuhrsteuer der Rechnung …: Rechnungsdatum im {Periode}, abgezogen im {Periode} — prüfen.» to
  confirm at «MWST buchen» of the payment period.
- **module-financial:** MWST-Abrechnung › «Abstimmung» lists under each VAT account the entries
  that do not fit it one by one — «Buchungen ohne passenden Code (n)», each opening its journal
  entry; the blocking open point of a VAT account links there instead of the account statement.
- **module-mandator + module-financial:** the account «MWST-Korrektur, noch nicht abgerechnet»
  (KMU 2209, key `vat-correction-pending`) for a VAT correction at the year end — on Mandant ›
  Konten after 1179, pre-filled for a new mandator, asked by the setup step while liable, refused
  when it equals a VAT account, the settlement or rounding account or 1179. The year close warns
  while an amount is still open on it («Konto 2209 MWST-Korrektur, noch nicht abgerechnet: Saldo …
  — die Korrekturbuchung dazu steht noch aus.»), confirmed with the existing tick, never a block.
  The KMU chart of a new installation carries 2209 (hand-postable).
- **module-financial (API):** the correction entry «Korrekturbuchung zu Periode X» in the ledger
  and the return — no screen yet. `PostingRequest::manual(…, ?VatPeriod $corrects)` marks the
  posted VAT period a manual entry corrects; the ledger refuses it dated in a posted period, after
  «Abrechnung bis», for a period that is not posted or not before the date, or without a coded
  line (`PostingRules::CORRECTION_REASONS`, `LedgerService::correctionRefusalText()`). The VAT
  return leaves such entries out of its form and carries them as the block «Korrekturen früherer
  Perioden» (`VatReturnService::correctionBlocks()`, `VatReturnCorrectionBlock` — exact values,
  «frühere Korrekturen», «neu» rounded once); «MWST buchen» clears the block per corrected period
  and VAT account, stores it (`VatReturnCorrection`) and names it in the protocol; «Aufheben» is
  refused while a correction entry corrects the period.
- **module-financial (API):** `VatReturn\ReverseChargeTiming` / `ReverseChargeDate` — the
  reverse-charge date rule (the invoice date decides; a posted period is refused with one
  sentence, also within the year), not called by a document yet; `VatReturn\VatYearService`,
  `VatTaxYear`, `VatYearDeadlines` — the read model of the yearly overview (stored figures and
  blocks of one calendar year, turnover and VAT-account reconciliation, deadlines, «final»,
  a fingerprint), no screen yet; `VatReturn\VatCorrectionTransit` — the reader of 2209;
  `LedgerService::VAT_CORRECTION_PENDING_ACCOUNT`.
- **Projects (wave 2):** run `php vendor/bin/z77-db migrate` (financial `Version20261127100000`,
  receipt `Version20261127110000`, creditor `Version20261127120000`, mandator
  `Version20261127140000`). An existing installation names 1179 on the mandator before the first
  catch-up, creates 2209 in the chart by hand (Passiven, under 220, «Nur durch Module bebuchbar»
  off) and names it on the mandator.
- **module-financial:** the correction entry on the screen (VAT return wave 3, owner decisions of
  2026-11-25). The Sammelbuchung carries «Korrigiert Periode» — admin only (the pinned access
  entry `JournalController` → `correctionAction`), the posted periods newest first, the rate of
  the corrected period, a hint for a tax year more than five years back; a refusal stands at its
  field. An ordinary entry dated in a posted period names the way out — «Zwei Wege: …» within the
  calendar year of the running period, «Ein Fehler aus dem Steuerjahr … wird als Korrekturbuchung
  … erfasst» for an earlier year. The journal marks such an entry «Korrektur zu {Periode}» and a
  tax line z77 computed «berechnet».
- **module-financial:** the block «Korrekturen früherer Perioden — separat im ePortal melden» on
  the VAT return — under the form of an open and of a posted period («ursprünglich», «frühere
  Korrekturen», «Korrektur», «neu», the exact value small under every tax amount), on «Herkunft»
  and «Abstimmung», as a row and a hint in the window «MWST buchen», on the PDF and the archived
  voucher, in the posted head and in the protocol (the list's card and the tab «Abschlüsse und
  MWST»). «Aufheben» of a period a correction entry corrects links that entry.
- **module-financial:** the yearly overview «MWST-Jahresübersicht» (VAT return stage S7) — a
  screen with the tabs «Korrekturen», «Umsatz», «Vorsteuer» and a PDF, for the calendar year
  whose 31.12. lies in the chosen fiscal year; exact values, the accounts 1179 and 2209 with
  «offen heute», the deadlines; «vorläufig» until every period of the year is posted and the
  fiscal year is closed. It posts nothing. Reached by the new tool «Jahresübersicht» on the list
  of the returns and by the last line of the window «Jahr abschliessen».
- **module-financial:** «Ablegen …» stores the yearly overview as an unchangeable PDF in
  `data/archive/financial/vat-year/` — only when it is final, again whenever it has changed; every
  stored PDF stays. The protocol «Abschlüsse und MWST» gains the kind «Jahresübersicht abgelegt»
  with the icon of the stored PDF. Migration `Version20261128100000` (table `vat_year_overview`).
- **module-creditor:** reverse charge on creditor invoices (VAT return stage S6) — the codes BM,
  BI, BM2, BI2 on lines and as a creditor's default; the tax entry at the INVOICE date, also
  before the payment («Journal verbuchen» posts it, the invoice stays open), the expense at
  «bezahlt am», one entry when both dates are equal; the field «ESTV-Kurs» on a foreign-currency
  invoice («Basis Bezugsteuer CHF …»). An invoice dated in a posted VAT period is refused with one
  sentence («Die Bezugsteuer gehört in die Periode … — die Rechnung «ohne MWST» verbuchen und die
  Bezugsteuer als Korrekturbuchung zu … erfassen.»), never caught up; after «Abrechnung bis» the
  run posts no reverse-charge tax and shows a grey hint. The tax entry follows later edits of the
  invoice and is retracted on delete — refused once its VAT period is posted. «MWST buchen» is
  blocked while a reverse-charge invoice of the period has no tax entry
  (`Close\ReverseChargeEntryCheck`). Migration `Version20261128110000`
  (`creditor_invoice.estv_rate`).
- **module-receipt:** reverse charge on a receipt and a receipt template (BM, BI, BM2, BI2 — the
  group «Bezugsteuer» of the VAT select). One entry at the receipt date with the tax as debt and
  as input tax; the amount is the base, shown under the select («Basis … · Bezugsteuer … % = …»).
  A receipt dated in a posted VAT period is refused (the same sentence for «den Beleg»), never
  caught up; after «Abrechnung bis» it is posted without the tax and the run shows a grey hint.
- **module-financial (API):** `ReverseChargeDate::isAfterEnd()` — the reverse-charge rule says
  itself that an invoice date lies after «Abrechnung bis»; receipt and creditor ask it instead of
  comparing the date. `VatYearLayout::linkFor()` — the one link to the yearly overview.
  `VatReturnLayout::exact()` — the one formatter of an exact amount.
- **Projects (wave 3):** run `php vendor/bin/z77-db migrate` (financial `Version20261128100000`,
  creditor `Version20261128110000`). The VAT return is complete up to stage S7 and is deployed as
  a whole — the manual check list comes with the deploy.

- **module-financial:** a posted VAT return tells when its computed tabs no longer match what was
  posted (FIN-VAT-POSTED-VIEWS-001, owner 2026-11-25). «Herkunft» and «Abstimmung» stay computed
  from the journal; when the computed view differs, the tab shows one line on top «Seit dem Buchen
  geändert — der Beleg zeigt den Stand vom …» with the link to the archived voucher.
  `VatReturnService::changedSincePosting()` decides it from what the return stored at posting
  (the figures, the confirmed warnings), no new table. No line on an open period or on «Formular».
- **module-backend:** the icon `file-check` (a document with a check mark) in the backend's own
  icon sprite; the action cell «MWST buchen …» leads with it, so the phone shows a glyph instead
  of an empty green square (FIN-VAT-ACTCELL-001). The window button «MWST jetzt buchen» stays
  without an icon.

- **module-financial:** «MWST buchen» and «Aufheben» on the screen (VAT return stage S2, owner
  decisions of 2026-11-25). The return page of an open period carries «MWST buchen …» in the
  action cell while nothing blocks (else the cell is empty and the reason is the first open point);
  its window shows the payable amount, the rounding, the settlement entry line by line and the
  warnings with one tick, and posts through `VatReturnPostingService` — a refusal keeps the window
  and says why, a nil return posts without an entry. A posted return shows its STORED figures, who
  posted it and the entry, the tool «Beleg» (the archived voucher, verified by its checksum) and,
  for admins on the latest return, «Aufheben …» (mandatory reason; ADMIN pinned in the backend's
  access config). The list shows the states, «Gebucht von / am», the ⋮ on the newest posted row,
  the hint «Fassung n aufgehoben» and the last three protocol rows with «Ganzes Protokoll». The
  journal shows the voucher icon on the settlement entry and its reversal
  (`Ui\VatReturnEntryDocuments`), «Zur Abrechnung» in its window, and opens an entry with a VAT
  code in a settled period read only with the one refusal sentence. The help explains posting,
  the lock, lifting and how old balances of the VAT accounts are carried over.
- **module-financial:** Finanzen › Änderungsprotokoll has a second tab «Abschlüsse und MWST»
  (`/backend/finance/change-log/closes-and-vat`, owner decision 2026-11-25, board S2-9): the
  close / reopen protocol of the fiscal years and the protocol of the VAT returns (posted, lifted)
  as ONE standard list — newest first, read only, searchable by time, who, kind and subject, the
  year selection filters as on the first tab. Both tables are read as one `UNION ALL`
  (`FiscalYearCloseLogRepository::protocolPage()`), no new table. The two lists are tabs in the
  toolbar («Buchungen» · «Abschlüsse und MWST»). The voucher column comes with the VAT return's
  voucher action. Harness `tests/financial-close-protocol.php` (group `finance`).
- **module-financial:** the year-close modal shows the VAT hint of
  `UnsettledVatPeriodsCheck::hint()` («Hinweis MWST: …» — liable without «Abrechnung ab», or the
  settings no longer yield VAT periods although returns are posted) as information beside the
  findings: no tick, not part of the warnings fingerprint, it blocks nothing.
- **module-mandator + module-financial:** a posted VAT return binds the mandator's VAT settings
  (review finding of S2 slice 5a, MANDATOR-VAT-GUARD-001 / FIN-VAT-SETTINGS-001). While a live
  return exists, saving the mandator refuses a change of the rhythm, «Abrechnung ab», the method
  or the consideration, the liability switched off without «Abrechnung bis», and «Abrechnung bis»
  before the end of the latest return — one sentence at the field, naming the way out. The
  mandator asks through the open-work registry (its scope `mandator-vat-settings`,
  `VatSettingsGuard`); financial answers (`Close\VatSettingsChangeCheck`). The posting service's
  `period-overlaps` refusal stays the backstop.

- **kernel/shared + module-backend + module-financial:** menu conditions — a module may hide a
  backend menu entry by DATA, not only by access (owner 2026-11-24). It registers a
  `MenuCondition` (`visible(): bool`) for the entry's route under the config key `menuConditions`
  (a project: `App/Config/menuConditionsConfig.inc.php`); `BackendMenu` asks it after
  `canReach()`. No condition = shown as before; a condition that fails is logged and the entry
  shown. First user: Finanzen › «MWST-Abrechnungen» is no longer in the menu (rail, topbar,
  dashboard tile) for a mandator that is not liable to VAT and has no «Abrechnung bis»; the page
  itself still answers a typed URL with its message, Webseiten › Navigation still lists the record.

- **kernel/shared + module-backend:** a dashboard tile may show figures — stock numbers that are
  not open work, «12 Mandanten · 2 ruhend» (owner 2026-11-22, ADR-052 addendum, DASH-FIGURE-001).
  A contributor yields `DashboardEntry::figure(label, count, route, query = [], link = true)`;
  placed by route and filtered by `canReach()` like every entry, never in the pending list, never
  a badge. All figures of a tile stand in ONE quiet sub line under its head (`.be-tile__figures`,
  linked or plain text, never wraps). No stock module delivers one — without a contributor
  nothing changes. **Projects:** run `composer install` so `public/assets/backend` gets the new
  `base.css`.

- **module-mandator:** the settings of the VAT return on the tab «UID und MWST» —
  Abrechnungsmethode, Abrechnungsart, Abrechnungsrhythmus (Quartal / Monat / Jahr), Abrechnung ab /
  bis, shown while «Mehrwertsteuerpflichtig» is on — and the accounts «Abrechnungskonto MWST»
  (2201) and «Rundungsdifferenzen MWST» (6945) on «Konten»; `CurrentMandator::vatSettings()`. The
  setup step asks a LIABLE mandator for what is missing. KMU chart: 6945 «Rundungsdifferenzen
  MWST» — an existing installation creates the account by hand. Migration
  `Version20261124120000` (owner 2026-11-24, ADR-041 addendum points 1–3, 13). **Projects:** run
  `php vendor/bin/z77-db migrate`.
- **module-financial:** the tables of the POSTED VAT return — `vat_return` (one row per posted
  return: period, settings, form edition and resolved mapping, the declared payable amount, the
  settlement entry or none for a nil return, «Eingereicht am», the lift, the archived voucher),
  `vat_return_figure` (the declared figure of every form field, exact) and `vat_return_log` (the
  protocol) — and `VatReturn\VatSettlement`, the one reader of «settled»: a period is settled
  while a posted ordinary return covers it (ADR-042 addendum 2026-11-24 point 2; stage S2 slice 1).
  Nothing writes a return yet — every period stays «offen», nothing visible changes. Migration
  `Version20261124182954`. **Projects:** run `php vendor/bin/z77-db migrate`.
- **module-vat + module-financial:** the calculation core of the VAT return, without a screen
  yet (stage S1 of [`vat-return-review-2026-11-24.md`](docs/03-development/vat-return-review-2026-11-24.md)).
  Country pack CH — the form mapping as a readable rule file (`res/country-packs/ch.json`:
  category + rate → form field per form edition, exceptions per code, an unmapped code
  refuses); `VatReturnCalculator` computes the form from aggregated coded lines (field 235 by
  origin, tax = base × rate kept exact, the payable amount rounded once, input tax as posted, the
  plausibility checks of the electronic return); `VatPeriodCalendar` — quarter, month, year, a
  short first period. New harness `financial-vat-return`. No behaviour changes.
  Stage S1a adds the read-only data layer, still without a screen: `VatReturnService` — the
  settings gate (not liable, method / consideration not effective + agreed, rhythm or «Abrechnung
  ab» not set — each refusal with a German sentence), the periods ending in a fiscal year with
  their payable amount, «Nächste Abrechnung», one period's return (every field with its label and
  whether it is shown, the tree field › origin › account), the entries of a field as a list query,
  the reconciliation of turnover and VAT accounts by movements, and the findings (open work, a gap
  on a VAT account, uncoded revenue, uncoded credits on fixed assets, negative fields, exempt
  turnover, rounding). Credit notes, discounts and losses reduce the turnover by their origin: debtor,
  receipt, creditor and financial declare their journal source types under the new config key
  `vatReturnSources`. Refuses a period with reverse-charge lines (until that stage) or an unmapped
  code. New harness `financial-vat-return-ledger`. Nothing is written.
  Stage S1b makes the return VISIBLE, still read-only (nothing is posted): the new menu entry
  Finanzen › «MWST-Abrechnungen» lists the periods ending in the chosen fiscal year with state and
  payable amount, «Nächste Abrechnung» in the action cell; one return opens in three tabs —
  «Formular» (open points with links, the form with only the fields that carry an amount, the
  posted tax and its difference at the total owed and the payable amount, «Deklaration netto (ohne
  MWST)»), «Herkunft» (field › origin › account, the entries of each node as a searchable list) and
  «Abstimmung» (revenue and VAT accounts against the form, the unexplained remainder in red) — and
  as a PDF with the exact tax per rate field; help for each screen, including what z77 does not
  settle. «MWST buchen», corrections, reverse charge and the column «Ins ePortal» follow. A credit
  without a tax code on a value-adjustment account («Wertberichtigungen …») no longer warns. The
  backend list gains tree rows in its columns (`.be-list__table--tree`). Projects: run `composer
  install` (the new backend CSS reaches `public/`); the menu entry is added by the installer's seed
  step at the end of Finanzen — move it in Webseiten › Navigation if wanted.

### Changed

- **kernel shared (backup):** `.git`, `.vscode` and `.claude` are never part of a full archive —
  fixed excludes in code (`BackupService::FIXED_EXCLUDES`, like `logs/stats`), not configurable,
  effective on every installation without a config edit; both archive types are documented as
  carrying credentials — the data archive the encrypted TOTP secrets AND their keys
  (BACKUP-SCOPE-001, external review 09, owner decision 2026-12-12).
- **module-backend (security):** toggling DEBUG is SUPER_USER only (was ADMIN; owner decision 2026-12-11).
- **module-order (mail):** a queued order PDF mail (Offerte, Auftragsbestätigung, Lieferschein)
  is bound to the order version at queuing (`order-pdf:12@quote~v7`); any change to the order
  before the outbox sends it — also a status move — makes the mail fail in Service › Postausgang
  with «Order changed after queuing — send again (…)»; the operator sends it again from the order.
  References queued before this release still resolve live (ORDER-MAIL-002, ADR-053 addendum,
  owner 2026-12-12).
- **kibot, module-backend:** the backend KI-Assistent has its own daily cap
  `limits.assistantMaxPerDay` (default 500) and no longer counts against `globalMaxPerDay`; the
  website bot answers at most `limits.publicMaxConcurrent` questions at once (default 5, `flock`
  slot files in the rate directory) — the sixth gets «zur Zeit nicht verfügbar»
  (KIBOT-STAFF-CAP-001, KIBOT-CONCURRENCY-001, owner 2026-12-12). `Guard` takes an audience as
  5th constructor argument, `KibotEndpoint` passes it through.
- **docs:** ADR-062 «the door is the host» states that the hosting must not map the canonical host
  onto the `next` docroot; mail.md «mail redirect» names it (owner 2026-12-12).
- **module-backend, kernel shared (CSS):** the content cards of Webseiten › Inhalte (owner decision
  2026-12-11, board «Inhalte-Karten» K1 and K3 changed). The column «Schlüssel» and its search are
  gone — a row is grip ⠿ · «Aktiv» · ⋮ · Titel · Geändert; the slug stays the row's key and shows,
  locked, in the dialog («Slug»). Up to FOUR cards side by side, the dashboard's grid (4 → 3 → 2 → 1
  by width; four from a work pane of ~1536px), a card at least 22.75rem; on a pane narrower than one
  card the card takes the pane instead of pushing it open. A card table no longer takes the list's
  drop stages (40rem / 28rem) but its own phone stage (a table of 21rem or less, or a screen below
  768px): «Aktiv» · ⋮ · Titel, no grip. A long title wraps onto a second line instead of ending in
  «…»; «Geändert» shows the date only (date and time on hovering it).
- **module-contact, module-article, module-backend (CSS):** the contact groups and the product
  groups search like a list, as the chart of accounts (owner 2026-12-09, backend-screen.md §4 —
  hierarchies search like a list). Both trees are the tree table of the standard list now (head
  with the column search, no search field, no «Spalten»; every group always open, the levels
  indented). Kontaktgruppen: a click on a name or «Kürzel» opens the search of that field; the
  contacts are a column «Kontakte». Warengruppen: a click on a name opens «Name suchen»; new filter
  «Status: Aktive ▾» (an inactive group muted and struck through under «Alle», the badge «inaktiv»
  gone; the switch answers with the row, so a group switched off stays in view until the next
  load; the row's ⋮ is a menu «Bearbeiten · Untergruppe anlegen», the trailing «+ Untergruppe»
  icon is gone). The hits show with their path (shared `TreeSearch`); a save keeps the search. New
  `ContactGroupListing`, `ProductGroupListing`; CSS `.be-list__cell--depth` (indent by
  `--node-depth`). The navigation and the tax codes stay as they are (owner 2026-12-09: the tax
  codes become a standard list in a later job, the navigation gets its own board).
- **module-newsletter, kernel:** in the newsletter window, tab «Empfänger», «Senden» per recipient is
  the shared selection checkbox instead of a switch (owner 2026-12-09) — first leading cell, still
  saved per click; the head «Alle auswählen» ticks / unticks every recipient of the list as
  searched, all pages, in ONE request (`exclude-all`, the set computed on the server, locked
  recipients never change, refused unless a draft). The kernel's selection head learns a saving
  mode: `partials/listHead` opt-in `checkAll` (`data-check-all-post`, `data-check-all-more`), core.js
  «check all» posts once instead of ticking each row and counts the rows of other pages.
- **module-financial:** in the journal list the state icon of a hand-made entry (pencil) opens
  the entry window like every other row; «Bearbeiten» and «Löschen …» are there, and the edit
  form's «Abbrechen» returns to it. Before, the pencil opened the edit form directly and
  «Abbrechen» led to a window the user had never seen (owner 2026-12-09).
- **module-debtor:** the open-item list (Auftragswesen › Debitoren) shows a document settled by
  credit notes alone as «gutgeschrieben» and one settled with a loss as «abgeschrieben» (muted
  badge), no longer «bezahlt» — the distinction and precedence of the dunning tab «Erledigt»
  (owner 2026-12-09). `PaymentState` gained `written-off` «abgeschrieben» (a loss wins over a
  payment or credit note beside it); `PaymentStates` passes the loss figure, so «Rechnungen ›
  Verbucht» («Bezahlt am») and the order list / window say «abgeschrieben» for such a document
  too. `OpenItem` carries the credit-note and loss parts (`credited`, `loss`) of its one query and
  answers `paymentState()`; the badge carries `data-payment-state`.
- **kernel (core.js) / module-contact:** the shared popup asks «Ungespeicherte Änderungen
  verwerfen?» before × / `[data-popup-close]` or Esc drop a dirty form — only after a real
  change, the windows' question (owner rule D3 stage 1, 2026-12-09; fetch.md POPUP-ESC-001).
  `popup.close(force)` asks through the new `_Z77.core.dirty.confirmDiscard()` (windows use it
  too — one wording); a save's `close-modal` is forced and quiet; a short confirm never asks.
  The Esc of a dirty dialog is taken on `keydown` before the browser closes it, so it asks every
  time; a `cancel` without it asks while cancelable. A `[data-popup-close]` inside a window over
  the dialog closes only that window. First user: the contact dialog — `form#contact-form`
  renders `data-dirty="clean"` («anlegen» and «bearbeiten»), «Speichern» is its
  `data-dirty-submit`, `_dirty_base` is echoed where a POST saved nothing; the role link
  («Debitor bearbeiten …», which replaces the dialog) waits while it is dirty
  (`data-dirty-locks`). Tests written, not run: `tests/core-js.mjs` Q, `tests/core-js-windows-browser.mjs`
  11, `tests/module-contact.php` D3.
- **module-debtor:** the open-item list «Debitoren» no longer mixes open and settled documents
  (backend-screen.md §4 table rule 6, owner 2026-12-08): the view «Alle» (`all`) is replaced by
  a LAST tab «Bezahlt» (`?view=paid`, `OpenItemSearch::VIEW_PAID`) with the settled documents
  only (paid or credited — the open-item aggregates, DEBTOR-OPEN-001); «Offen» / «Überfällig»
  show open documents only, so each tab has one kind of leading cell (⋮ or lock). An old
  `?view=all` lands on «Offen»; `OpenItemSearch` refuses `all`. «Bezahlt» has no column «offen»
  and sorts by «Bezahlt am», newest first (owner 2026-12-09, `OpenItemListing::definition(settled:)`;
  the column choice stays one for every tab). Help and harness sections U1–U13 adjusted, U15 new
  (not run).
- **module-newsletter / kernel:** «Vorschau für» in the newsletter window waits while the window
  holds unsaved changes («Erst speichern — die Vorschau zeigt den gespeicherten Stand») — the
  preview shows the saved state. core.js `data-dirty-locks` now also sets `disabled` on a form
  control (select, input, button), since a swallowed click does not stop a select.
- **module-newsletter:** a new newsletter is written only on its first «Speichern» (owner
  2026-12-08 — «+ Wie letzter Newsletter» created a draft before anything was saved). «+ Wie letzter
  Newsletter», «Leer», «Aus Vorlage …» / «Aus Newsletter …» («Übernehmen»), «Kopieren» (⋮ and the
  window's action row) and «Neuer Newsletter aus Vorlage» open the newsletter window UNSAVED and
  prefilled; × on an untouched window leaves nothing behind. Until the first save «Testmail …» and
  «Senden …» are disabled («Erst nach dem ersten Speichern»), the tab «Versand» is left out, the
  live list's «Senden» switches wait, and the preview leaves out the blocks with a picture (a line
  says they appear after saving). A refused first save (content or recipients) writes nothing. New
  window action `add`; the former POSTs `create` / `copy` write nothing any more (a page loaded
  before the update gets the unsaved window). `Newsletters::draft()` for project code is unchanged.
- **module-newsletter / module-backend:** the mail preview in the newsletter window stays in view
  while the editor scrolls and fills the window's visible height (shared `.be-sticky-pane`).

- **module-newsletter / kernel:** in the newsletter window «Testmail …» and «Senden …» wait while
  the window holds unsaved changes (owner 2026-12-08: a test mail of an unsaved window showed the
  empty saved state) — grey, with the title «Erst speichern — …», a click does nothing until
  «Speichern». Built as a shared building block of core.js «dirty forms»: `data-dirty-locks="<form
  id>"` + `data-dirty-locks-title` on any control. Behind it the server refuses a test mail whose
  stored subject is empty or that has no block («Nicht gesendet: Der Betreff fehlt. Der Newsletter
  hat noch keinen Inhalt.»).
- **module-newsletter:** the field «Vorschauzeile» is «Vorschautext im Posteingang» (the preview
  line «Vorschautext: …»); the window's help explains it — the grey text next to the subject in the
  inbox list, not visible in the mail, about 40–90 characters.

- **module-debtor (order, invoice):** «Kunde wählen» (owner 2026-12-08) — the window is 72rem wide
  (was 56rem; still capped to the viewport, full width on a phone); the wide «Übernehmen» button per
  row is ONE narrow ✓ icon in the leading cell (table rule 5c, named «Übernehmen»), and a click on
  the customer's NAME takes him too — the same request, a contact without a debtor profile still
  asks «Debitor anlegen» first. The picker's own «Schliessen» is gone; only «+ Neuer Kontakt» stays
  in its action row, the window's × closes. The help of the order and the invoice says so.

- **module-financial:** the window of a bank movement (Finanzen › Bankkonto) is titled
  «Bankbewegung · Datum · Betrag» and has ONE field «Gegenkonto» — the select «Buchen als» is gone.
  The private and the transfer account are ordinary entries of the list (first on a purely business
  account) and are always booked without VAT; on an account «gemischt geführt» the private account
  is not offered and is refused («… die Bewegung mit «Privat …» markieren»). «Privat …» opens the
  same short confirmation as for ticked rows, with «alle von …, auch künftige» or «nur diese
  Bewegung» and the two narrowings — they left the booking form. Fixed with it: a typed
  «Gegenkonto» was ignored without a word when «Übertrag» or «Privat» was chosen.

- **module-article / module-order / module-creditor / module-financial / module-receipt:** the
  switch «Aktiv» stands at the start of the row, directly left of the pencil — in Artikel,
  Auftragsstatus, Kreditoren, Bankkonten, Belegvorlagen and Zahlungsarten, as in Kontakte and
  Adresstypen (it was the last column). The lists with a tree (Warengruppen, Kontenplan, MWST-Codes
  and the others) already had it there.

- **module-order:** Aufträge — the open Faktura-Journal stands as a box at the top of the list in
  «Termin» and «Geliefert»: «Faktura-Journal», «1 Rechnung nicht verbucht», «→», the whole box a
  link; the clock sign normally, the red sign with «gesperrt (neu fakturieren)» while the journal is
  blocked (the same decision as the dashboard). Replaces the small link beside «Fakturieren …», and
  shows also when the tab has no orders. The box is a shared building block for other lists.
- **backend lists:** a list with view tabs no longer repeats the active tab as its title («TERMIN»
  under «Termin») — orders, open items, documents, Faktura-Journal, Belegjournal,
  Kreditorenjournal, outbox, app users; «Zurücksetzen» stays left, the count right.
- **backend lists:** the magnifier in a column head is hidden until the pointer is over the head or
  the keyboard reaches it; a column with an active search keeps it visible.
- **module-backend:** the rail's menu starts lower, so its first entry stands on the line of the
  first text line in the list beside it («Dashboard» and the year selection stay where they are).
- **module-backend:** Schwarz-Weiss palette — the active view tab is a solid blue-grey («Fernblau»)
  block with white text (dark mode: white with black text) instead of an underline.
- **module-backend:** every link and navigation entry hovers the same way — a soft grey rounded
  ground behind it, in every palette, light and dark, and in the dark left column: rail entries,
  «Dashboard», crumbs, area name and area tiles, row menus and pickers, the avatar panel, the
  dashboard tiles' links and rows, the pending list, the pager, the product-group picker. The text
  no longer turns to the accent colour on hover. Fixes the rail entries' hover, which was invisible
  on the white Schwarz-Weiss rail. Buttons, cards and tabs keep their own hover.
- **module-backend:** a status is a sign before its word instead of a coloured pill or a dot
  (design-lab «Statuszeichen», step 1). Badges: a ring with «i» (neutral), a clock (offen), a red
  disc with «!» (dringend), a green disc with a check (erledigt) — no pill ground any more, the word
  in text colour. The dashboard tile rows take the clock / the red disc in place of the dot, the
  urgent figure is no longer red. Messages after saving carry a ring with a check, error messages,
  field errors, «n Fehler» in the form bar and error boxes in dialogs the red disc. The signs grow
  with the font slider. No template changed.
- **module-backend, module-dms, kernel (upload):** one font size. Every backend text is 16px at
  slider 100 % — lists, rail, menus, tabs, buttons, forms, service panel, cards, overview, help,
  the Drive, the media field and the upload; the smaller heads, hints and badges and the larger
  titles come back later, one by one. The slider runs 85–115 % in 5 % steps, default 100 in the
  middle (a stored 80 % reads 85 %). Buttons grow with the slider now. Top bar, band, crumb line,
  tab row, rail, the rail's entries and the service panel grow with it too (the rail entries are
  32px high at 100 %, were 26px). Replaces the tiered sizes and the 80–120 % range of the entry
  below. Projects: run `composer install` (the new backend and Drive CSS reach `public/`).
- **module-backend:** the font slider acts once and linearly (it counted twice: 140 % gave
  +96 %). At 100 % body text is 14px and the smallest text 12px — the token texts are about 14 %
  larger than before, the spacing stays. The slider runs 80–120 % (was 100–140), default 100 in
  the middle; the stored value is clamped to that range. Buttons and the service-panel info
  shrink with the slider below 100 % and never grow past 100 %.
- **module-receipt:** the «nur Steuer» lock of «Soll» in the receipt window and the template
  window now uses the core.js «fill» contract (`tax-fill`), as the creditor invoice window does —
  the same behaviour (lock, «automatisch», the typed account back on release) without a script of
  the module (RECEIPT-TAXONLY-LOCK-001).
- **module-financial, module-vat (help):** the lists «Noch nicht verfügbar» no longer name posting
  the return, the corrections, reverse charge on documents or the yearly overview — the help of
  the VAT return, the fiscal years, the reports and the guides «Buchhaltung» and «MWST» say what
  is built.
- **module-creditor:** the input tax of an invoice takes the rate of the INVOICE date (empty:
  «bezahlt am»); the posting stays on the payment date (owner decision of 2026-11-25 — before, the
  rate of the payment date). An invoice with VAT paid before «Abrechnung ab» is refused with the
  way out «…; die Rechnung «ohne MWST» verbuchen». The accounts of an invoice are judged for the
  invoice's day («bezahlt am», else the invoice date) instead of today.
- **module-receipt, module-creditor:** the amount label reads «Betrag» / «Betrag CHF» without
  «(inkl. MWST)» — the help says what the amount is per kind of line. The accounts offered in the
  receipt window follow the receipt's date. A kept inactive VAT code is no longer marked
  «(inaktiv)» in the select.
- **module-financial (API):** `VatReturnRepository::liveOrdinary()` / `ordinaryEndingBetween()` /
  `ordinaryRevisions()` are renamed `live()` / `endingBetween()` / `revisionsFrom()`;
  `ReceiptPostingBuilder::build()` (module-receipt) is replaced by `posting()`;
  `CreditorPostingStrategy::paymentPosting()` (module-creditor) returns `PaymentEntries`.
- **module-financial, module-receipt, module-creditor, module-debtor:** the mandator's VAT
  accounts are no longer offered as an account where a posting would write an amount by hand,
  while the lock applies — the one-line entry (Soll / Haben refused: «MWST-Konto 2200 — die
  Steuerzeile schreibt z77 …»), «Geschäftlich buchen …» of the bank («Nicht gebucht: 2200 ist ein
  MWST-Konto — die Zahlung an die ESTV geht auf das Abrechnungskonto 2201.»), receipts, receipt
  templates, payment methods, the creditor profile and invoice lines («Konto 1170 ist ein
  MWST-Konto — die Steuer schreibt z77 aus dem MWST-Code. …»), debtor's payment window. A stored
  default or a learned bank proposal naming one loads empty (the bank says «MWST-Konto 2200 nicht
  mehr wählbar — für die Zahlung an die ESTV das Abrechnungskonto 2201.»); nothing is migrated.
- **module-financial, module-receipt, module-creditor:** the input-tax corrections VE / VK / VN are
  offered and taken only in the Sammelbuchung; the one-line entry, the bank, receipts and creditor
  lines refuse them. The one-line entry's refusal of a reverse-charge code reads «Bezugsteuer (BM)
  wird auf beiden Seiten gebucht — als Sammelbuchung, Beleg oder Kreditorenrechnung erfassen.»
- **module-debtor:** the tax-code select of an invoice or credit note offers the output codes only
  (normal, reduced, special rate, zero-rated, exempt); a code the document already carries stays.
- **module-mandator + module-financial:** the guard of the VAT settings judges the rhythm year by
  year — a change from a 1 January after the latest posted return passes, one that would re-cut a
  posted period or leave a period before it unposted is refused with its sentence.
- **module-financial:** the VAT return's period calendar follows the rhythms by year
  (`VatSettings::rhythmsByYear()`); «settled» is «a live return covers the date» (no kind).
- **tests:** six new harnesses in the group `finance` — `creditor-vat`, `financial-account-ui`,
  `financial-manual-vat`, `financial-vat-categories`, `financial-vat-dashboard`,
  `financial-vat-lock`; the counts move to `module-financial` A10 = 16 migrations, A11 = 27
  executed, `module-mandator` A10 = 10. `tests/financial-bank.php` rebuilds the mandator table
  (`ALTER TABLE mandator FORCE`) before its fourth down cycle: MariaDB's INSTANT ADD / DROP COLUMN
  keeps dropped columns hidden in the clustered index and counts them in the worst-case row size
  (8126 bytes, innodb_strict_mode), so the harness's repeated down / up cycles hit «Row size too
  large» in `Version20261120150000::down()` although the live table has room for about 160 more
  VARCHAR columns; an installation never cycles its migrations (MANDATOR-ROWSIZE-001).
- **module-financial:** the action cell of Finanzen › MWST-Abrechnungen reads «Neue Abrechnung»
  (was «Nächste Abrechnung»). In the journal an entry with a VAT code in a settled VAT period shows
  the grey lock also when it was generated by a module (an invoice); the lock of a settled VAT
  period is grey (`be-list__state--vat-settled`), the closed year's stays amber.
- **module-mandator + module-financial:** owed VAT and input tax may no longer name the same
  account (owner decision 2026-11-25, FIN-VAT-ACCOUNTS-001: forbidden, no netting). Saving the
  mandator is refused at the fields involved — «Konto 2200 ist zugleich für die geschuldete MWST
  und für die Vorsteuer hinterlegt — die beiden brauchen je ein eigenes Konto (z.B. 2200 und
  1170).» — on every save, so a record stored before is corrected on its next save. The VAT return
  answers such a stored record with the blocking finding `vat-account-shared` that points at the
  mandator's tab «Konten», instead of a `vat-account-remainder` pointing at the account statement.
  The two input-tax accounts may still be one account (same sign in the return). Empty fields stay
  allowed.
- **module-financial (+ module-creditor, module-receipt):** «VAT-settled» is no longer a period
  state — a date is settled while a posted VAT return covers it (ADR-042 addendum 2026-11-24).
  The ledger refuses a posting, an amendment, a retraction, a manual edit or delete and a
  reversal that carries a tax line dated in a settled VAT period (`vat-period-settled`; a line
  without a tax code stays possible while the year is open), on a locking read after the period
  lock. New: `LedgerService::periodRefusal(date, withTaxLine)` — the answer a module asks before
  it posts — and `periodRefusalText()`, the one German sentence; creditor, receipt, the bank and
  the journal read them. Nothing visible changes yet: no return can be posted, so no period is
  settled. **Projects:** code that names `PeriodState::VatSettled`, `PERIOD_VAT_SETTLED` or the
  reason `period-vat-settled` must switch to `VAT_PERIOD_SETTLED` / `vat-period-settled`;
  `PostingRules::assertPeriodAccepts()` / `assertPeriodAllowsChange()` lost their
  `$withTaxLine` parameter (internal). No migration.

- **module-debtor + module-financial (+ module-creditor, module-receipt):** a settled VAT period in
  the other modules (VAT return stage S2 slice 3). The refusal names the VAT period by its label
  («Die MWST-Periode 3. Quartal 2026 ist abgerechnet — …», `VatPeriod::label()`). Debtor asks
  through its port — new `AccountingGateway::periodRefusal(date, withTaxLine)` (Null gateway:
  never refuses): a document with a tax code dated in a settled period is not issued
  («Fakturieren», an order's «Fakturieren», a correction that moves the date, the dunning fee),
  the mask shows a hint band, «Journal verbuchen» names the document it refuses (also for every
  other refusal of the bookkeeping — `JournalRefusedException::LEDGER`), and a payment's Skonto /
  Verlust there is refused with a sentence. The bank's refusal says what did not happen («Nichts
  gebucht» / «Nichts zurückgenommen»); the receipt adds «das Belegdatum in die laufende Periode
  legen». Nothing visible changes yet: no return can be posted. **Projects:** a class that
  implements `AccountingGateway` must add `periodRefusal()`. No migration.

- **module-financial (+ module-debtor, module-creditor, module-receipt, module-mandator):** no tax
  line before «Abrechnung ab» (VAT return stage S2 slice 4a, ADR-041 addendum 2026-11-24 point 3).
  While the mandator is liable AND «Abrechnung ab» is set, the ledger refuses a NEW posting with a
  tax code dated before that day — a posting, a manual entry, a reversal (also the bank's
  take-back), an issued invoice / credit note / dunning fee, a Skonto / Verlust, a creditor
  invoice, a receipt — and a change that gives an entry a tax line there or moves one earlier
  (reason `before-vat-start`). An existing tax entry before the day may still be corrected on its
  date or later, retracted and deleted; existing entries are untouched. Not liable, or no
  «Abrechnung ab» set → nothing changes. The sentence: «Vor dem 01.12.2026 wird in z77 keine MWST
  abgerechnet — eine Buchung mit MWST-Code geht dort nicht», each module adds its way out (debtor
  «… auf diesen Tag oder später legen», receipt «beim Beleg «ohne MWST» wählen»). **Visible at
  once** where a liable mandator already has the day set. The mandator help says so. No migration.

- **module-financial (+ module-vat, persistence-doctrine):** «MWST buchen» as SERVICES — VAT
  return stage S2 slice 5a; no screen calls it yet (the buttons and dialogs follow with slice 5b).
  `VatReturn\VatReturnPostingService`: `plan()` (lock-free: the form, every reason it cannot be
  posted, the settlement entry, the fingerprints), `post()` (under the locks of the ledger: the
  settlement entry dated the period's last day — each VAT account cleared by the coded tax, the
  payable amount as declared on 2201, the Rappen difference on 6945, no entry for a nil return —,
  the return with its declared figures, the protocol, and the voucher PDF archived write-once under
  `data/archive/financial/vat-return/`), `setFiled()` («Eingereicht am»). Refusals with a reason and
  one German sentence (`not-next`, `not-elapsed`, `already-settled`, `year-closed`,
  `account-missing`, `blocked`, `warnings-unconfirmed`, `figures-changed`, …). New
  `LedgerService::vatReturnAccount()`, `NumberRangeRepository::lock()`, `FormMapping::$sha256`.
  **Visible at once:** the year close of a LIABLE mandator with «Abrechnung ab» set is refused while
  a VAT period ending in the year is not settled (`Close\UnsettledVatPeriodsCheck`) — and there is
  no button to settle it before slice 5b: do not deploy 5a alone (plan deploy gate: S2 as a whole).
  Without «Abrechnung ab» nothing changes. No migration.

- **module-financial:** lifting a posted VAT return («Aufheben») as a SERVICE — VAT return stage S2
  slice 6a; no screen calls it yet (the confirm window and the admin pin follow with the screens).
  `VatReturnPostingService::lift(returnId, version, reason)`: only the LATEST live return; the
  settlement entry is reversed through the ledger (a visible reversal entry dated the entry's own
  day, «Aufgehoben: MWST-Abrechnung … — {Grund}»; a nil return writes none), the return becomes
  «aufgehoben» with who / when / why, the period is open again and the next «MWST buchen» posts it
  as the next revision («(Neuerstellung n)», its own voucher); the archived voucher stays
  untouched; one protocol row `lift`. Refusals with a reason and one German sentence
  (`no-reason`, `reason-too-long`, `not-found`, `already-lifted`, `stale`, `not-latest`, `filed`,
  `year-closed`). Same lock order as posting (one place). Nothing visible. No migration.

### Removed

- **kernel shared, module-dms:** `LocalFiles`, the `LocalFileResolver` interface, `MediaFileResolver`
  and the `localFileResolvers` config key — no stock consumer, and the fallback read any readable
  file under the installation root (LOCALFILES-REMOVED-001, external review 04). A project that
  called `LocalFiles::path()` needs its own constrained reader.
- **module-newsletter:** the foot line of a «Mitteilung» («Diese Nachricht gehört zu einem
  bezogenen Dienst und wird darum ohne Abmeldelink versandt.») — not understandable for a reader
  (owner 2026-12-08). A Mitteilung ends with the company; the window's help still says why it has
  no unsubscribe link.

- **all modules:** «Schliessen» is gone where it only closed (ADR-049 addendum 2026-12-08, owner:
  «das X würd doch eigentlich reichen») — a dialog and a window close by the × top right (and Esc;
  a window with entered data still asks). `partials/modalActions` no longer writes a default
  «Schliessen»: a short confirm keeps its «no» answer as «Abbrechen», a link back beside a submit
  reads «Abbrechen», a link back alone «Zurück»; a dialog with nothing to offer (a refusal, the
  article picker, the Drive's upload) has no action row at all. Gone in the order, invoice and
  newsletter windows, the content editor (also on the page), the DMS dialogs, the refusals of the
  fiscal-year, VAT, journal, navigation, user, tax-code and contact-group confirms.

- **module-receipt:** `Ui\TaxOnlyScript` and `res/assets/js/backend/tax-only.js` / `.min.js` — the
  lock is the core.js «fill» contract (see Changed).
- **module-receipt:** the way out «das Belegdatum in die laufende Periode legen» for a receipt
  dated in a posted VAT period — input tax is caught up or refused instead (see Added).
- **module-financial:** `vat_return.kind`, the enum `VatReturnKind` and `VatReturn::getKind()` —
  z77 posts no correction return and no Jahresabstimmung, every row is the return of one period
  (ADR-042 addendum 2 of 2026-11-25, point 8). Migration `Version20261126100000` drops the column
  and rebuilds `uniq_vat_return_revision`, `uniq_vat_return_live` and `idx_vat_return_live_to`
  without it, in one `ALTER TABLE`. **Projects:** run `php vendor/bin/z77-db migrate`.
- **module-financial:** the refusal `reverse-charge` of a VAT return (`VatReturnRefusal::REVERSE_CHARGE`)
  — the return computes reverse charge.
- **module-vat:** `FieldKind::CATEGORIES_NOT_IN_MODEL_YET`, `INPUT_CORRECTION`, `INPUT_REDUCTION`,
  `INPUT_SUBSEQUENT` — the three categories are `TaxCategory` cases.
- **module-financial:** «Eingereicht am» of a posted VAT return (owner decision 2026-11-25: posted
  means filed) — `VatReturnPostingService::setFiled()`, the `filedOn` parameter of `post()`, the
  refusals `filed` / `filed-on-invalid` / `not-posted`, the log actions `filed` / `unfiled`, the
  line in the voucher and the column `vat_return.filed_on` (migration `Version20261125200000`;
  projects: `php vendor/bin/z77-db migrate`).
- **module-financial:** `PeriodState::VatSettled` (`vat-settled`) and the month badge «MWST
  abgerechnet» of the fiscal-year list — nothing ever set the state.
- **kernel core (cache):** `DataCache::debug()` and `CacheManager::debug()` with their hit
  counters — no stock caller, and the dump could read every APCu prefix on the host
  (CACHE-DEBUG-REMOVED-001, external review 06).

### Fixed

- **security, controllers:** eleven add forms (address types, content, metadata, navigation aliases,
  navigation, translations, backend users, dunning levels, payment targets, payment terms, tax codes)
  now require the CSRF token on a page-mode POST too (`#[Csrf]`, SEC-JSONPOST-001);
  `tests/form-post-csrf.php` scans the source for the next one.
- **security, kernel shared:** open redirect closed — the frontend overlay's `return`, the member tenant
  switcher's `back` and `afterLoginUrl` accepted `/\host`. One shared check, `Z77\Shared\Security\LocalPath`
  (SEC-REDIRECT-001); the tenant switcher checks the token before it reads `back`.
- **kernel core (security):** only a public or protected, non-static action without required parameters
  is routable; a private `*Action` helper no longer resolves (ROUTE-ACTION-001).
- **kernel shared (security):** a member login/confirm/invite link can be redeemed only once, also under
  concurrent requests (MEM-TOKEN-RACE-001). Backend: live polls (`X-Z77-Live`) no longer extend the idle
  clock (FETCH-LIVE-001).
- **kernel core (security):** page cache — a page that shows a flash or message is never stored, and a
  pending flash is no longer swallowed by a cache HIT or 304 (CACHE-FLASH-001); a response whose controller
  fixed its cache mode is not stored on a MISS (CACHE-FIX-002); an HTML answer that sets a cookie goes out
  as `private, no-cache`, not `public` (CACHE-COOKIE-001).
- **kernel core (security):** `DataCache` — the end-of-request flush no longer writes back data read before
  another request's invalidation, such as a revoked DMS ACL (CACHE-FLUSH-001).
- **kernel shared (security):** `config/client/mail.inc.php` is read through one place,
  `MailConfig::load()`, and never persisted to APCu, which a co-hosted installation could read
  (MAIL-CONFIG-001).
- **kernel core, module-frontend (security):** JSON-LD and the embedded envelope are encoded with
  `JSON_HEX_TAG | JSON_HEX_AMP`; the error page escapes the stack trace; `<lottie-figure>` builds its
  shadow DOM without `innerHTML`; core.js follows envelope redirects over http(s) only and loads
  `load-script` only from the own origin. The navigation fallbacks of a failed fetch region or window
  load (`_Z77.core.fetch.navigateFallback()`) follow http(s) or relative addresses only, otherwise they
  show «Anfrage fehlgeschlagen» (FETCH-NAV-001).
- **module-documents (security):** every folder parent walk is bounded by `Folder::MAX_CHAIN` (50) and
  fails closed beyond it; `FolderService::add()`/`move()` refuse deeper trees (DMS-DEPTH-001). Moving a
  document or folder out of a sealed area needs ADMIN or SUPER_USER (DMS-SEAL-MOVE-001, owner 2026-12-11).
  A member's ZIP skips inactive documents and folders; the backend ZIP is unchanged (DMS-ZIP-INACTIVE-001).
- **kernel shared (security):** `backup/` gets a deny `.htaccess` (run and installer); dumps and `.tmp`
  archives left by aborted runs are swept after a day (BACKUP-DENY-001, BACKUP-ORPHAN-001). The first-admin
  setup token is claimed atomically by rename (SETUP-RACE-001).
- **kernel shared, kibot (security):** public forms are limited per client address and form, hourly plus a
  daily cap, IPv6 per /64, fail closed; the address is read through `Request::getClientIp()` (FORM-IP-001).
  The KI-Bot address limit counts IPv6 per /64, has a daily cap `limits.ipMaxPerDay`, and fails closed
  (KIBOT-IP-001). A global daily cap `limits.globalMaxPerDay` (default 2000 questions per UTC day across
  all addresses, 0 = off; website bot and backend assistant share it) bounds the AI provider bill; once
  reached the bot answers the new `messages.unavailable` («… zur Zeit nicht verfügbar») until the next
  UTC day, and it fails closed (KIBOT-GLOBAL-001, owner 2026-12-11).
- **module-creditor:** changing the invoice date of an unpaid reverse-charge invoice into another fiscal
  year moves its tax entry to that year instead of failing the save (CREDITOR-RC-FY-001).
- **module-bank:** «Geschäftlich buchen …» refuses an account «nur durch Module bebuchbar» as contra account
  and no longer offers it (FIN-MODULE-ONLY-001).
- **module-receipt, module-creditor:** receipts, receipt templates, payment methods and creditor invoices
  refuse an account «nur durch Module bebuchbar» on Soll and Haben (receipt Soll/Haben, template Soll,
  payment method account, invoice lines, creditor default, «Bezahlt mit», «Als bezahlt markieren …»),
  with the bank's sentence on save and again at posting for data stored earlier; the shared account list
  no longer offers such accounts (FIN-MODULE-ONLY-001, owner 2026-12-11).
- **module-debtor:** a camt.054 credit already imported under another message id is left unmatched with the
  earlier message named, never booked twice (BANK-IMPORT-DUP-001).
- **kernel core, api:** a Bearer request on an installation without `apiKeyResolver` answers the throttled
  401 instead of a 500 (API-GUARD-001).
- **module-receipt:** a capture key is answered only to the device that used it; another device gets 422
  `capture_key` (RECEIPT-CAPTURE-KEY-001).
- **module-debtor:** «Fakturieren …» in the invoice window no longer finalizes the stored draft while the window holds
  unsaved changes — it left the window and the typed changes were lost. Every action on the saved document waits
  («Erst speichern — …») until it is saved: «Vorschau», «Entwurf löschen …», «Fakturieren …»; in the Faktura-Journal
  «PDF», «… löschen …», «Per E-Mail …» (core.js `data-dirty-locks`, backend-screen.md §4). The invoice form's id is
  keyed per document (`invoice-form-<key>`), so two invoice windows no longer share one (debtor.md DEBTOR-DIRTY-ACTIONS-001).
- **module-order:** «Fakturieren …» in the order window no longer drops unsaved changes — it left the
  window and invoiced the stored order. While the order holds unsaved changes, every action on the
  saved order waits («Erst speichern — …»): «Fakturieren …», «Neu fakturieren …», «Löschen …» and
  «Drucken ▾» / «Senden ▾» with their items (core.js `data-dirty-locks`, backend-screen.md §4); a
  waiting menu item is dimmed (`_shell.scss`, `base.css` rebuilt) (order.md ORDER-DIRTY-ACTIONS-001).
- **module-backend:** a status badge sits on the text baseline of its line — before, the word stood a
  few pixels above the row's other cells and a «M1» after it sat lower (the sign's bottom edge gave
  the badge its baseline). `.badge` aligns its word by `baseline` and centres the sign; the content
  cards' «Variante» drops its `vertical-align: middle` (css-backend.md BADGE-BASELINE-001).

- **module-backend, kernel shared:** a switch (field kind `bool`) inside a list row of a content block
  is saved as it is set — before, the editor read the input's value instead of its checked state, so
  an unchecked switch in a row was stored as on. The server now also stores every `bool` field of a
  block as a real true / false (`BlockSchemaValidator::normalizeBools()`). Rows saved before hold «on»
  and need one check by hand (content.md CE-LIST-BOOL-001).
- **module-debtor:** in Debitoren › «Bezahlt» the status «gutgeschrieben» is no longer cut to
  «gutgeschrieber» — the column «Status» is wider in that tab (also for «abgeschrieben» with «M2»).
- **module-debtor, module-order, module-backend:** «abgeschrieben» no longer looks like «offen» (the
  neutral ⓘ sign): it wears a sign of its own, a ring with a slash (`.badge--cancelled`), on
  Debitoren and in the order list and window — also for a fee written off.
- **module-backend:** a field error in a row of narrow columns (the journal's one-line entry) no longer
  wraps word by word inside its column — it runs on to the right.
- **module-backend:** the area chooser's third column no longer sticks out of its panel at a larger font
  (the panel grows with its widest tile).
- **module-backend:** the × (and ⤢, «?») of a dialog and an icon button no longer vanish on hover in
  the palette Schwarz-Weiss — the hover fill is the soft accent, not the (black) line colour.

- **module-newsletter / kernel:** the tab «Empfänger n» showed the SAVED list's count («Empfänger0»
  while the list below said 57) and stood glued to the word — it now shows the count line's number,
  follows the fields like the list (a fetch region's answer runs its embedded commands in core.js),
  shows no number for a refused combination, and has its gap (`.be-viewtabs__count`).
- **module-newsletter / module-backend:** in the newsletter window the label «Platzhalter» stood on
  the field above it (no gap); in the Schwarz-Weiss palette the first tab «Inhalt» looked cut off at
  the left (its fill started at the text) — radio tabs inside a window keep the first tab's padding
  there.
- **kernel:** `Message::embed()` refuses an EMPTY file like an unreadable one — an inline logo of
  0 bytes is left out instead of showing a broken image.

- **module-newsletter:** in the windows «Entwurf löschen?», «Versand abbrechen?» and «Newsletter
  abschliessen?» the button row covered the question; it now stands under the text.

- **kernel (core.js «dirty forms»), module-order, module-debtor, module-newsletter:** a window asked
  «Ungespeicherte Änderungen verwerfen?» for an untouched NEW order or invoice, and the newsletter
  window after a mere tab switch (DIRTY-NEW-001). A new record now compares like an existing one —
  untouched it closes at once, a typed change asks; the block editor (`content/editor.js`) settles
  the form after its first write (`_Z77.core.dirty.settle()`).

- **module-financial:** the pages of the VAT return and of the yearly overview printed the word
  «Array» in a row under the toolbar (first rendering on the demo, 2026-11-26): both handed
  their tab list to the view under the name `tabs`, which the backend shell prints as its own
  tab slot. The lists travel as `vatReturnTabs` / `vatYearTabs` now.
- **module-financial:** «gebucht» beside field 399 of the VAT return left out the reverse-charge
  tax, so a period with reverse charge showed a difference of exactly that tax although field
  500 and «Abstimmung» agreed. `VatReturnPreview::postedTaxOwed()` counts the acquisition
  fields as field 399 does.
- **module-financial (+ module-mandator):** «MWST buchen» / «Aufheben» as services (VAT return
  stage S2 slices 5a / 6a, still without a screen) — the findings of an independent review. Every
  state the plan calls postable now ends in a refusal with one German sentence, never in an
  exception: a VAT account of the settlement entry inactive, a group or unknown is a blocking
  `account-missing` in the plan; a period that overlaps a posted return (rhythm or «Abrechnung ab»
  changed after returns were posted) is refused `period-overlaps` instead of a unique-index
  violation; a refusal of the ledger at the last step (also when lifting) is `ledger-refused`. The
  writer row `vat-return` is created by a migration, so a refused first post can no longer leave a
  second one with a deadlock (1213). After its locks the writer re-reads the mandator
  (`CurrentMandator::fresh()`), reads the year and the lifted return as scalars, and decides on
  the account flags read under the lock. `mapping_hash` comes from the mapping the figures were
  computed with. One list of the VAT-account categories (`VatReturnService::vatAccountCategories()`)
  for the reconciliation and the lock. The year-close hint also names settings that no longer
  yield periods although returns are posted or «Abrechnung ab» is set (no block — not decided).
  Migration `Version20261125100000` (data only). **Projects:** run `php vendor/bin/z77-db migrate`.

- **module-mandator:** the PDF letterhead — invoices, credit notes, dunning notices, quotes,
  confirmations, delivery notes — prints the mandator's UID: «CHE-… MWST» while liable to VAT,
  without «MWST» otherwise, no line without a UID (MANDATOR-PDF-UID-001; Art. 26 MWSTG asks for
  the number on an invoice — the PDF variant of the letterhead had omitted it). The UID is now a
  required field while «Mehrwertsteuerpflichtig» is on (owner 2026-11-24): an existing liable
  mandator without one keeps loading and printing and must add it on its next save. PDFs issued
  before are not rendered again.
- **module-debtor:** a dunning fee of a mandator liable to VAT now carries VAT (owner 2026-11-24,
  ADR-041 addendum point 11, DEBTOR-FEE-VAT-001). The tax authority counts the fee to the
  consideration of the dunned supply (MWST-Info 04, 3.8.2.3); until now it was posted without a tax
  code and under-declared turnover and tax. The fee document takes the dunned invoice's tax code —
  with several codes the one of its largest share — at that invoice's snapshot rate (an invoice at
  7.7 % gives a fee at 7.7 %) and its service date; the level's fee is the amount the customer pays,
  the tax is extracted (20.00 at 8.1 % = 18.50 + 1.50). Posted on the dunning-fee account (6950)
  with the tax data on the net line and the tax on the VAT account, printed with the MWST column and
  summary. Unchanged: a mandator not liable, an invoice without a tax code (zero-rated / exempt only:
  the fee follows that code at 0 %). Fee documents issued before are not touched.
  `InvoicingService::chargesVat()` takes the dunned invoice as a third parameter;
  `InvoiceDraft::fee()` takes `dunnedInvoiceId` and drafts in gross price mode.
- **module-debtor:** a discount or loss on an invoice rounded DOWN by the 0.05 rounding split
  wrongly (DEBTOR-LOSS-SPLIT-001, vat-return review 2026-11-24). `PaymentPostingBuilder` weighted
  the uncoded part with its absolute value, so the rounding share was posted as a debit and the
  coded base came out too small — a full write-off of 92.53 + 7.49 − 0.02 left 0.04 of base as
  turnover. Now the coded part is amount × coded gross / gross total and the uncoded rest keeps its
  sign (a credit when negative). Entries already posted keep their error (at most 0.04 base /
  0.01 tax per document); saving the payment again re-posts it.
- **module-debtor + module-mandator:** a commission kept back by a card terminal, a payment
  provider or a bank no longer has to be cleared as «Skonto» or «Verlust», which reduced the
  invoice's turnover and VAT (owner 2026-11-24, ADR-041 addendum point 15, DEBTOR-FEE-KIND-001 —
  MWST-Info 07, 1.1: such fees are not deducted from the consideration). The payment form has a
  third way, **«Gebühren»**, between Skonto and Verlust: posted on the new mandator account
  «Gebühren Zahlungsverkehr» (KMU 6940 «Bankspesen», tab «Konten») against the receivable,
  without a tax code — turnover and VAT stay as invoiced. «Rest als Verlust» takes what is left
  after it; «Zahlbetrag» counts the money that arrived. Settlements booked earlier as Skonto /
  Verlust for a commission are not changed — move the amount to «Gebühren» in the payment.
  `PaymentDraft` takes `charges:` as a named argument; `AllocationKind::Charges`. Migration
  `Version20261124160000` (the column defaults to 6940). **Projects:** run
  `php vendor/bin/z77-db migrate`.

### Security

- **kernel shared (backup), module-backend, kernel bin:** backup and restore hardening after
  external review 09 (owner 2026-12-12). A restore proves the extracted dump complete — bytes
  copied, flush/close, size and CRC32 against the ZIP entry — before any table is dropped, and
  refuses otherwise (BACKUP-RESTORE-VERIFY-001, EXT-OPS-01). One backup per type at a time:
  `BackupService::run()` holds a non-blocking lock `<backupRoot>/.<type>.lock` for the CLI, the
  backend button, scheduled jobs and the restore's safety backup; a second run is refused with
  `BackupRunningException` (CLI exit 1, backend error «Es läuft bereits ein Backup dieses Typs …»,
  job failed); the archive name is reserved under the lock (unchanged format), and every run has its
  own scratch files `<final>.zip.<random>.sql` / `.tmp` (BACKUP-LOCK-001, EXT-OPS-02, ADR-031
  addendum). Backup directories `0750`, dump and scratch archive under `umask 0077`, archive `0640`
  (BACKUP-PERMS-001, EXT-OPS-03). The archive walk packs only what resolves inside the project
  root or the release layout's `shared/`; a link elsewhere is skipped and listed in the sidecar's
  `skipped_outside`, and excludes apply to resolved targets too (BACKUP-SYMLINK-002, EXT-OPS-04).
  The mysql option file quotes and escapes every value through one encoder and refuses a control
  character (`InvalidArgumentException`) before the client runs (BACKUP-MYSQL-OPTIONS-001,
  EXT-OPS-06).
- **kernel core (installer):** the setup token, the interactive backend user store and every
  installer-generated config are written `0640` under umask `0027` (`writePrivateFile()`); deploy,
  web and cron under different users share one group (INST-PERMS-001, EXT-OPS-03). Existing files
  keep their mode.
- **kernel core (errors):** the JSON error answer in DEBUG carries the trace without the frames'
  `args` (DEBUG-TRACE-ARGS-001, external review 09).
- **.releases:** `target.json` path lists (`shared`, `release_dirs`) are validated before packing or
  contacting the host — no empty, `.` or `..` component, no absolute path, drive letter, backslash
  or duplicate, distinct shared store names; a release name must also match the fixed pattern
  `^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$`; `deploy.php` refuses a `release_dirs` entry resolving outside
  the checkout and passes its config-compare diagnostic to the remote shell as quoted data;
  `check.php` warns about the same entries (RELEASES-PATHS-001, EXT-OPS-05). Copy `lib.php`,
  `deploy.php`, `check.php` into every project.
- **kernel core (cache):** cache hardening after external review 06 (owner 2026-12-12).
  `DataCache` stores every APCu value as an envelope of the pool generation and reads another
  generation (or a value from before) as a miss, so a request starting in the middle of a wipe can
  no longer derive a right from a revoked DMS ACL index (CACHE-GEN-ENVELOPE-001, EXT-CACHE-01);
  a failed stamp touch raises one `E_USER_WARNING` naming the path (CACHE-STAMP-WARN-001,
  EXT-CACHE-02); key components are `rawurlencode()`d instead of collapsed to `_`
  (CACHE-KEY-ENCODE-001, EXT-CACHE-07). The APCu stamp moved from the release-local
  `var/cache/apcu.stamp` to the shared `var/lib/apcu.stamp` — an invalidation on any release now
  reaches every release's pool (CACHE-STAMP-SHARED-001, ADR-035 amended). `PageCache` carries a
  generation marker (`var/cache/pages.generation`): a render that started before an invalidation
  is not stored, the mtime ETag is strictly increasing across invalidations, and deleting never
  follows a link (a `pages/` root that is a link is refused) (PAGE-CACHE-GEN-001, EXT-CACHE-03,
  -04, -06). `Dispatcher::tryStore()` does not store a render that contains the session CSRF
  token (BYPASS, one log line) (PAGE-CACHE-TOKEN-001, EXT-CACHE-05). **Deploy effect:** the
  first request after the deploy wipes the APCu pool once (old entries have no envelope, and the
  stamp is a new file); `var/lib` must exist — `deploy.php` links it to `shared/var/lib`, and
  `CacheManager` creates it on installations without the release layout; a dangling `var/lib`
  shows as the stamp warning in the PHP error log.
- **module-dms:** a chunked upload checks the free-space floor on every piece for the rest still to
  come (507) and a person may hold at most 10 open chunked uploads (429, config
  `maxOpenChunkedUploadsPerPerson`) — concurrent uploads can no longer fill the disk
  (DMS-CHUNK-SPACE-001, external review EXT-DMS-01).
- **module-dms:** the multipart picker/Drive upload sets `created_by` only for a backend user, null
  for a member (DMS-UPLOAD-OWNER-001, EXT-DMS-02).
- **module-dms:** a member upload onto the name of an inactive document answers only «name
  conflict», never «duplicate» — the content of a hidden document is no longer revealed
  (DMS-CONFLICT-HIDDEN-001, EXT-DMS-03).
- **kernel core:** `FileResponse` reads its conditional headers through `DI::getRequest()`, answers
  HEAD without a body (and without opening the file), and honours a Range only under a matching
  strong `If-Range`; `ByteSourceResponse` and the DMS ZIP bundle follow the same rule (new
  `Request::getIfRange()`, `ByteRange::underIfRange()`) (FILE-RESPONSE-HEAD-001, EXT-DMS-05).
- **module-dms:** public documents are cached one day instead of one year `immutable`, in PHP and in
  the partition guard `.htaccess` (`DocumentService::PUBLIC_CACHE_CONTROL`); a document turned
  private no longer stays in caches for a year. The new guard body replaces every guard on the
  next sweep. ADR-017 amendment 2026-12-12 (DMS-PUBLIC-CACHE-001).
- **module-dms:** the management preview/download (`DocumentService::serveFor()`) delivers to a
  non-backend identity only documents in the active chain (DMS-DELIVERY-ACTIVE-001).
- **kernel shared (core.js):** every framework request (`_Z77.core.fetch.post/postForm/get`, the
  region, window, menu and live loaders) goes `mode: 'same-origin'` — a foreign address is refused
  by the browser before form data or the CSRF header leave; a project with a foreign API uses its own
  `fetch()` (JS-SAME-ORIGIN-001, EXT-RENDER-01). Only the envelope block at the very END of an HTML
  answer is dispatched, an envelope-shaped block inside the markup stays inert
  (JS-ENVELOPE-TAIL-001, EXT-RENDER-02). `load-script` loads only `*.js` below the own asset root
  (read from core.js's own `<script src>`, fallback `/assets/`) (JS-LOADSCRIPT-PATH-001). External review 05, owner 2026-12-12.
- **kernel shared, module-frontend, module-dms (content):** every site path in content — inline links,
  `kind: url` fields, the image block's `src`, the starter sections' buttons and images, the DMS
  media blocks' link — goes through `LocalPath::isLocal()`, so `/\host` and `/<TAB>/host` are
  refused like `//host` (the image block had no `//` check at all); `ContentPreview::carry()` adds
  the preview only to a local path (CONTENT-LOCALPATH-001, EXT-RENDER-03). `InlineMarkdown` keeps
  links behind placeholders while bold / italic / break run: an href is never rewritten
  (INLINE-LINK-001, EXT-RENDER-05). `content-edit.js` opens only the own slot editor
  (`ContentView::SLOT_EDITOR` on the page's origin) (CE-FRAME-ORIGIN-001, EXT-RENDER-04).
  `?preview=v-…` (a version) counts only for a signed-in editor or higher — a visitor sees live, a
  withdrawn page stays a 404; variant previews stay public (CONTENT-VERSION-GATE-001, ADR-044
  addendum 2026-12-12). **Behaviour change:** a site path with a space, a quote or a backslash is
  no link any more.
- **kernel core (translations):** the backend translation tool refuses a runtime value for a key
  ending in `Html` (printed raw — developer territory); new key `shared.translation.htmlKeyRefused`
  (TRANS-HTML-KEYS-001, ADR-056 addendum 2026-12-12).
- **kernel shared (forms, GeoIP), module-newsletter, module-mailing:** public paths after external
  review 08 (owner 2026-12-12). `FormLog` cuts the identity to 254 characters, writes at most 10
  lines per client address and hour (beyond that only a counter, `var/lib/throttle/formlog`) and
  `recent()` reads only the newest 512 KB (FORM-LOG-BOUND-001, EXT-PUBLIC-02). `MmdbReader` throws
  beyond nesting depth 32, on a map or array of more than 4096 entries and beyond 100'000 values
  per record — the lookup answers «unknown» instead of exhausting the worker; `GeoIpUpdateJob`
  activates a downloaded database only when 8.8.8.8 and 1.1.1.1 answer a country
  (GEOIP-DECODE-BOUND-001, EXT-PUBLIC-03). An unsubscribe cancels the address's waiting marketing
  mail in the outbox (recipient «Abgemeldet — nicht gesendet.»), «Adresse sperren» every waiting
  mail of the address; «Erneut senden» in Service › Postausgang refuses a newsletter mail whose
  address is on the Sperrliste — new module-agnostic registry `outboxRetryVetoes` (`RetryVeto`)
  (NEWSLETTER-UNSUB-CANCEL-001, MAILING-RETRY-VETO-001, EXT-PUBLIC-01, ADR-062 addendum).
- **module-api:** a code sign-in reads the app user again after issuing the device and revokes it
  when the app user is gone, inactive or changed meanwhile (API-VERIFY-RECHECK-001) — a
  deactivation and reactivation during one verify no longer leave a live device.
- **module-api:** the app's queue names the app user of each capture (`X-Z77-App-User`); the gateway
  answers 409 `app_user_mismatch` when the device is signed in as another app user, before
  idempotency and the service; the app keeps such an entry as «foreign» and reloads, and reloads
  too when `devices/me` names another app user (API-QUEUE-OWNER-001; envelope v1 addition).
- **module-api:** the idempotency namespace is the principal's typed tuple, no longer its log label,
  and the machine-connection throttle key a JSON tuple (API-IDEM-NAMESPACE-001). Deploy: stored
  idempotency records and connection counters orphan once (a resend within 24 h of the deploy runs
  the service again; the hourly counters start anew).
- **kernel core, module-api:** the device channel's 403s (missing `X-Z77-App`, missing or foreign
  `Origin`) count against the anonymous 30/h budget and answer the unlogged 429 past it; an
  anonymous 429 of the gateway writes no `api.log` line (API-LOG-ANON-001).
- **module-api:** the idempotency record file is no longer unlinked after a failed run, the sweep
  skips a file another request holds locked, and a failed record write is logged
  (API-IDEM-LOCK-001).
- **module-api:** the idempotency fingerprint includes the query and each file's upload status and
  is encoded with `serialize()` (API-IDEM-FINGERPRINT-001, ADR-057 §8). Deploy: a resend in flight
  at deploy time gets 409 `idempotency_conflict` for up to 24 h.
- **kernel shared:** `LoginCodeStore` answers a correct code only once its spent marker is written;
  `forgetSubject()` counts only written markers and logs a failed one (API-CODE-SPENT-001).
- **kernel core:** a device cookie named twice in the raw `Cookie` header (one planted from a sibling
  host) is a 401 (API-COOKIE-DUP-001, ADR-057 amendment; new `Request::countCookie()`).
- **kernel core:** a `#[CrossOriginPost]` door on a reserved stateless route throws at boot
  (CROSS-ORIGIN-STATELESS-001).
- **module-member:** an invitation acts only on a successful locked redemption
  (MEM-INVITE-REDEEM-001). When a revocation or a second submit wins the token between the page
  check and the redemption, the answer is the dead-link page: the project's `joinHook` is not called,
  the operator is not notified, and an account just created for a new address is deleted again.
- **module-member:** «Alle Geräte abmelden» now ends every live member session of the account, the
  one that asked included, and lands on the login page (MEM-SESSION-EPOCH-001, owner decision). New
  account field `session_epoch` (`MemberAccount::bumpSessionEpoch()`, no setter, `#[Counter]`),
  stamped into the member session at sign-in and compared by `MemberAuth::current()`. Switching 2FA
  on or off raises it too (other sessions end, the one that made the change keeps up), and so does
  the operator's 2FA reset (every session ends). Existing rows and sessions read 0: a deploy signs
  nobody out.
- **module-member:** switching 2FA on and the operator's 2FA reset clear every remembered device key
  of the account (MEM-TOTP-KEYS-001); the member ticks «angemeldet bleiben» again at the next login.
- **module-member:** the account owner gets a notice mail, without a link, when 2FA is switched on,
  removed, or reset by the operator (MEM-TOTP-NOTIFY-001; template `emails/totp-changed`, keys
  `member.mail.totp.*` in de/fr/en). Previously the operator's reset sent no mail.
- **kernel shared:** the member realm never carries a role at or above `member`
  (MEM-REALM-CAP-001, ADR-029 amendment 2026-12-12): `AuthService::establishMemberIdentity()` drops
  such roles from the projection and logs one line, so a project hook that puts a backend role on a
  member account cannot open backend routes.
- **kernel core:** the dialog fallback (a dialog action opened as a page → 303 to its list,
  MODAL-PAGE-001) builds its target from the resolved route — language prefix, module, group,
  controller, `/list` — instead of the raw request path, and passes it through `LocalPath::isLocal()`
  (SEC-REDIRECT-002). `//backend@1.2.3.4/content/navigation/add` answered
  `Location: //backend@1.2.3.4/content/navigation/list`, a redirect to another host; it now answers
  `/backend/content/navigation/list`.
- **kernel core:** the dispatcher checks the action constraints and runs the guard before it
  constructs the controller; a controller constructor no longer runs for a refused request
  (DISPATCH-ORDER-001).
- **kernel core:** `SessionManager` pins `session_cache_limiter('nocache')`, so a stateful JSON or
  Fetch answer stays `no-store` whatever the host's php.ini says (SESSION-CACHE-LIMITER-001).
- **kernel core:** in DEBUG, a warning or fatal on a stateless request (`/api`, also without
  `Sec-Fetch-Mode`) is logged instead of printed as an HTML box into the JSON
  (DEBUG-STATELESS-001).
- **kernel core:** the global Fetch CSRF check covers every non-read method — PUT, PATCH and DELETE
  too, not only POST (CSRF-METHOD-001). A project script that sends such a Fetch request must send
  `X-CSRF-Token`.
- **kernel core:** a controller that redeclares an inherited or trait action without its
  `#[Csrf]`, `#[HttpMethod]`, `#[Fetch]`, `#[Page]` or `#[Stateless]` now fails with a
  `LogicException` instead of silently dropping the guard; a class-level `#[Stateless]` covers
  subclasses (CSRF-REDECLARE-001, ADR-006 amendment 2026-12-12). **Projects:** an override that
  redeclares a framework action must repeat its guard attributes.
- **kernel core:** the request path is split before it is decoded and without the Host header; a
  segment decoding to `/`, `\` or a control character answers 404, the base path is removed only as
  whole segments, and an unparsable Host no longer raises a `TypeError`.
  `Request::getRawRequestUri()` returns the request target still percent-encoded; the member
  language links keep an encoded query (`?token=a%26b`) (ROUTE-DECODE-001).
- **module-financial:** «Geschäftlich buchen …» refuses a movement another module claims (debtor's
  QR collective credit) under the movement lock — `claimed`, with the module's sentence — and the
  movement window shows that sentence instead of «Buchen»; a customer payment is booked only by
  debtor (ADR-061 decision 12) (BANK-POST-CLAIM-001, external review EXT-FIN-01).
- **module-financial:** the window of a claimed movement hides «Privat …» as well — it only led to
  `markPrivate()`'s refusal (BANK-POST-CLAIM-001, owner 2026-12-12).
- **module-debtor:** camt.054 «Verbuchen» books nothing for a credit whose twin (same reference,
  amount, currency, value date) is already booked under another message — back to «offen» with the
  message named; «Zuordnen» keeps the import's note (the duplicate warning) and appends «Manuell
  zugeordnet.» (new `BankTransactionRepository::bookedTwin()`) (BANK-IMPORT-DUP-002, EXT-FIN-02).
- **kernel shared, module-receipt:** `Money::of(PHP_INT_MIN)` throws `OverflowException`; the receipt
  API takes amounts as exact decimal strings or ints only, a JSON float counts as missing
  (MONEY-INT-MIN-001, EXT-FIN-03).

### Docs

- **Framework gaps from a client project's migration:** fourteen further gaps recorded in the topic
  docs (navigation, content, documents, installer, mail, cache, bootstrap, security, backend, fetch,
  routing, css-frontend), each checked against the code — open bugs under `## known issues`,
  missing features under `## pending`, two found already available or not in the framework.
- **VAT return:** the handbook chapter [`docs/01-handbook/vat-return.md`](docs/01-handbook/vat-return.md)
  — the return end to end for a successor and a fiduciary, one worked example per rule, «Keine
  Steuerberatung», and for whom the first version is not suitable. Topic docs financial, receipt,
  creditor, vat and mandator carry the state of wave 3; ADR-041 addendum 2026-11-25 b, ADR-042
  addendum 3 and ADR-059 amendment b record what is built. FIN-VAT-AHEAD-001, FIN-VAT-RC-HINT-001,
  FIN-VAT-VOUCHER-ROLE-001, RECEIPT-TAXONLY-LOCK-001 and CREDITOR-TAXONLY-LOCK-001 are closed.
- **VAT return:** the owner's rulings made after the addenda of 2026-11-25 are recorded — ADR-041
  addendum 2026-11-25 b, ADR-042 addendum 3, ADR-059 amendment 2026-11-25 b, a line in ADR-061.
  Two separate date rules: input tax is caught up by the PAYMENT date within the calendar year,
  reverse charge goes by the INVOICE date and a posted period always takes the correction path;
  the block for a missing reverse-charge entry looks only at the period being posted; «laufende
  Periode» = the first VAT period not yet posted; no zero check of the VAT accounts, no warning
  «Vorsteuer vor Abrechnung ab»; the year-end account 2209 «MWST-Korrektur, noch nicht
  abgerechnet», the correction block's Rappen and «frühere Korrekturen», the yearly overview's
  year, storing and protocol kind — decided, not built. Topic docs financial, vat, mandator,
  creditor, receipt, bank, debtor and css-backend carry the state of wave 1; RECEIPT-VAT-RATE-001
  closed by design.
- **module-financial:** the VAT return is deployed only as a whole, complete up to and including
  reverse charge (stage S6) — no deploy of stage S2 alone, no tag before (owner decision 17 of
  2026-11-25); FIN-VAT-CLOSE-001 needs no change. FIN-PROTOCOL-YEAR-001 resolved: the year filter
  of the protocol «Abschlüsse und MWST» is by what a row is about, as built.
- **deploy:** a TLS-terminating proxy in front must make the server set `HTTPS=on` — the session
  and app cookies take `Secure` from PHP's `HTTPS` marker only (release-structure.md «Requirements»,
  security.md SEC-003, api.md API-012).
- **ADR-039 addendum 2026-12-12:** the lock order precised — inside the ledger the number range is
  locked first; a module locks its own ranges and rows before it enters the ledger and draws the
  journal range last (debtor, the bank's direct posting, creditor's reverse-charge correction;
  external review 07, challenge to ADR-039).

## [2.1.1] — 2026-11-22

### Changed

- **module-backend:** the rail starts directly under the action cell on every page (owner
  2026-11-21, SHELL-RAIL-TOP-001). Tab row and crumb line stand in the work column only; their
  island cells over the rail are gone, so a page with tabs no longer pushes the rail 39px down.
  «Dashboard» is the rail's first row (`.be-shell-home`, sticky; before: `.be-shell-crumb__home` in
  the crumb row), then the rail-top selection, then the menu; on a phone it rides in the drawer.
  The dashboard keeps its own start under the top bar. **Projects:** `.be-shell-crumb__slot--1`,
  `.be-shell-tabs__slot--1` and `.be-shell-crumb__home` no longer exist; `.be-shell__resizer` and
  `.be-shell-col--1` sit on `grid-row: 3 / -1`. Run `composer install` so `public/assets/backend`
  gets the new `base.css`.

### Fixed

- **module-backend:** on a phone a wide toolbar or list made the backend wider than the screen and
  pushed the action square off it — the phone grid column is `minmax(0, 1fr)` now (was `1fr`).
- **module-backend:** a long item ran out of the action cell's menu into the work column — the
  menu is at least as wide as the button and grows with its longest item, up to 24rem (then the
  text wraps); on a phone it stays on the screen (owner 2026-11-22, SHELL-ADD-WIDTH-001).

### Docs

- ADR-033 addendum 2026-11-21, `css-backend.md` SHELL-RAIL-TOP-001, `backend-screen.md` §1 regions,
  `shell-regions.svg`; new browser harness `tests/backend-shell-browser.php` (group `backend`).

## [2.1.0] — 2026-11-20

The first additions after 2.0.0, from the owner's fresh-install test: the logo set-up window, the
backend session owned by the framework with «Auf diesem Gerät angemeldet bleiben», the document of a
journal entry, the pending state for every request, and an article without VAT code or price.
**Upgrading from 2.0.0:** run `z77-db migrate` (one migration, module-mandator); every backend user is
signed out once (sessions move to `var/lib/sessions`); a project that had logo PATHS on the mandator
uploads its logo once in the window «Firmenlogo» — until then documents and mails print without logo.
`dev-main` is aliased `2.x-dev` from now on (was `2.0.x-dev`).

### Added

- **kernel/shared, module-backend, module-frontend, module-member:** a standard that shows a request
  went to the server (owner 2026-11-20 — without it users clicked twice). `core.js` «pending state»
  (`_Z77.core.pending`), one mechanism for every path: the control that sent the request is locked
  at once and shows a small spinner beside its text (in place of the icon on an icon-only control);
  the part that will be replaced (form, fetch region, window body) is `aria-busy`, inert at once and
  faded only after 300 ms; a thin bar at the top edge after 300 ms. Covers fetch forms and triggers,
  window openers and window forms, fetch-region links and forms, and full page loads (a same-tab link,
  a form the browser sends itself). Released on every outcome (the error message as before), after
  15 s for a page load that never comes, and on a back-forward-cache restore; background requests
  stay quiet; `prefers-reduced-motion` stills the spinner. Opt-out `data-no-pending` (set on the
  Backups, Dokumente and «Alle als ZIP» downloads). Styles: `kernel/shared` `_pending.scss`, bound
  by each host. `public-form.js` keeps its own disable only without core.js; the member area's
  pause switch uses the shared busy guard. UX only — the server keeps its own checks (Rule 7).

- **kernel, module-backend:** the backend session belongs to the installation, and «Auf diesem
  Gerät angemeldet bleiben» (owner 2026-11-20: the production host signed him out after about ten
  minutes — the session files lay in the host's shared session directory and died by its garbage
  collection). The session files now live in `var/lib/sessions` (shared across releases, `0700`,
  outside the backups), with their own collection. A backend login ends by two clocks the framework
  checks on every request: 60 minutes idle, 12 hours absolute; the login then says «Aus
  Sicherheitsgründen abgemeldet — bitte neu anmelden.» and returns to where the user was. New
  checkbox on the login: a device cookie (selector + validator, only a hash stored, rotated on
  every use, a reused old value ends the user's sessions and devices) signs in without the
  password for 30 days after the last full login, by default without the TOTP code as well.
  Abmelden forgets the device; a password change, a reset, a role change or a 2FA reset end all of
  the user's devices. Config, all in `config/client/auth.inc.php`: `sessionIdleMinutes`,
  `sessionLifetimeHours`, `rememberDevice` (false: no checkbox, no cookie accepted),
  `rememberDeviceDays`, `rememberSkipsSecondFactor`. **Existing installations:** nothing to add —
  `var/lib` is shared already, missing keys read their defaults; the first deploy signs everybody
  out once. A project with its own `backendConfig` must add `'authBridges' => [DeviceBridge::class]`
  to get the checkbox. The member door's device cookie now runs on the same kernel carrier
  (`Z77\Shared\Auth\DeviceCookie`), unchanged in behaviour. Not seen on a real host yet.
  Harness: `tests/backend-remember-device.php` (group `auth`). → login.md LOGIN-SESSION-001,
  LOGIN-REMEMBER-001.- **module-mandator, module-dms, module-frontend, kernel:** the logo set-up window «Firmenlogo» —
  opened from the setup step «Firmenlogo … hinterlegen» on the dashboard and from Mandant ›
  Briefkopf. One upload («Ein Logo für alle», default) or one per use — Belege (PDF), E-Mail,
  Anmeldung, Website; PNG / JPG / GIF up to 5 MB, judged by content (no SVG). The server derives
  the variants with gd (print up to 2000 px, e-mail / login 2× display size ≤ 96 KB, website 2×
  header size), re-encoded (metadata stripped), stored in the DMS: «Firmenlogo» protected (admin
  reads), «Website-Logo» public. Readers take only the DMS documents (the old path fields are gone,
  see «Changed»). A replaced or
  removed logo goes to the DMS trash. Migration `Version20261120150000` (expand only: four
  nullable document ids, `logo_step_dismissed`). The default frontend header and footer show the
  website logo (new kernel registry `siteLogo`, `Site\SiteLogo`; a project with its own header /
  brand mark shows «eigenes Design»). «Später / kein Logo» silences the setup step.
- **kernel, module-backend:** a setup step may open its target as a window
  (`SetupCheck::opens()`, `DashboardEntry::pending(…, opens:)`); `InlineImage::fromFile()` takes a
  density (a 2× file shown at half its pixels); `ModuleDrive::publicUrl()`; CSS
  `.be-reveal__panel--off`, `.be-list__preview`.

### Changed

- **module-mandator — upgrade note:** the old logo path fields are gone. **Projekte mit
  Logo-Pfaden laden das Logo einmal im Fenster «Firmenlogo» hoch; bis dahin drucken Belege und
  E-Mails ohne Logo.** «Logo (Pfad)» / «Logo (E-Mail, Pfad)» left the Mandant form (field,
  validator, help) and the window's list («Pfad: …»); PDF letterhead, e-mail, login and website
  read ONLY the window's DMS documents; the setup step counts only documents, so such a project
  sees «Firmenlogo hinterlegen» after the deploy. The columns `logo_path` / `email_logo_path` stay
  in the database, unused (expand/contract — a later release drops them); no migration.
- **module-mandator:** the login logo (`brandLogo`) is now `Logo\LoginLogo` (the login variant,
  else the e-mail variant); the setup step `mandator.logo` counts every use the installation shows
  (the website too) and reads «Firmenlogo hinterlegen» / «Firmenlogo für … hinterlegen».
- **module-mandator:** the logo window says in one line when the project renders Anmeldung /
  Website with its own design («… eigenes Design dieses Projekts — das hochgeladene Logo erscheint
  dort nicht.»), the save message names those uses, the help explains the two ways out.
- **module-financial, module-debtor:** row icons lead the row (owner 2026-11-20): the journal's
  «Beleg» icon right after the state icon, the posted invoice journals' «Journalliste (PDF)» and
  the dunning runs' ⋮ first — no trailing icon column.

- **module-financial, module-receipt, module-creditor, module-debtor:** the finance journal shows
  the document behind a generated entry — a «Beleg» icon in the list (new tab) and «… öffnen» in
  the entry's window: the receipt photo, the supplier PDF, the issued invoice / credit note / fee.
  Only what the user may open (DMS read right, the invoice screen's role). New registry
  `entryDocuments` (`Ledger\EntryDocumentProviderInterface`); financial names no module.
- **module-dms, module-receipt, module-creditor:** deleting a captured receipt or an unposted
  creditor invoice moves its document to the DMS trash (restorable) through the new
  `ModuleDrive::trash()` — no DMS right of the user needed any more. The receipt's switch «Foto
  auch löschen» is gone; a photo a split part still uses stays, and so does the PDF of a
  discarded duplicate («Verwerfen …»).
- **module-article:** the price is optional — empty = no price row, the order line sets it (the
  list shows «–»; on an edit an emptied price writes nothing). While the mandator is not liable to
  VAT the tax code is optional too, and the article window hides «MWST-Code» and «Preis ist».
  New setup step 61 «Artikel ohne MWST-Code» (open only while liable).
- **module-vat:** the setup step «MWST-Codes: Konto fehlt im Kontenplan» is silent while the
  mandator is not liable to VAT. **module-mandator:** `CurrentMandator::liableToVat()` is the one
  answer «liable or not» (no record = liable); debtor's `chargesVat()` reads it.
- **module-receipt, module-debtor (help):** the payment-method option reads «— keines (Kasse,
  privat) —»; the help of Zahlungsarten and Zahlungsziele explains the cash box and a cash sale.
- **module-dms, module-receipt, module-creditor:** role admin reads the DMS partitions «Belege»
  and «Kreditorenrechnungen» (receipt photos, supplier PDFs — before only the super user). A module
  declares such grants under the new config key `dmsPartitionGrants`; module-dms applies each
  once per installation, an existing one on the first DMS use after the deploy, and never
  re-grants what a person removed in the Drive.
- **kernel shared, module-backend, module-mandator:** the backend login screens (login, forgot,
  code, reset, logout) show the mandator's «Logo (E-Mail)» instead of the site name, inlined into
  the page; no logo, a file above 96 KB or any error → the site name as before. New config key
  `brandLogo` (`Site\BrandLogoSource`), opt-in per call (`partials/brandMark` with `'logo' =>
  true`); a project override of the partial still wins. The setup step reads «Firmenlogo für
  E-Mails und Anmeldung hinterlegen».
- **module-order:** the refusal of «Fakturieren …» when the QR payment part cannot be drawn no
  longer suggests «kein Zahlteil» on the order (gone since 2026-10-18); it names the payment
  target, the mandator and, for a cash sale, the invoice editor.

## [2.0.0] — 2026-11-20

First release with the business suite on Packagist. Newly published (14 packages, now 19 split
targets with the web stack and `z77/docs`): `z77/persistence-doctrine`, `z77/module-vat`,
`-contact`, `-mandator`, `-financial`, `-article`, `-debtor`, `-order`, `-receipt`, `-mailing`,
`-creditor`, `-member`, `-api` and `z77/kibot`. The web stack (`kernel`, `module-frontend`,
`module-backend`, `module-dms`) and `z77/docs` move from 1.6.0 to 2.0.0 with them.
Upgrading a 1.6 project: [`docs/03-development/upgrade-1.6-to-2.0.md`](docs/03-development/upgrade-1.6-to-2.0.md)
— the changelog starts 2026-11-15, the breaking changes before that date are listed there.

### Added

- **module-backend, kernel (installer):** the way to the first admin after a non-interactive
  install is no longer hidden. While `data/framework/auth/SETUP_TOKEN` exists and no backend user
  does, `/login` shows «Noch kein Admin angelegt → Erstes Setup. Den Setup-Token findest du in
  data/framework/auth/SETUP_TOKEN.» with a link to `/backend/system/setup/setup`, and the installer
  ends its run with the token file and the URL (instead of a block mid-output). The token itself is
  never shown. Token path, setup URL and the «pending» rule now live in one class,
  `Z77\Shared\Auth\FirstAdminSetup`, used by the installer, `SetupController` and `LoginController`.
  New handbook section «First Login» (`docs/01-handbook/installer.md`), linked from the new-project
  manual, the dev environment page and INSTALL-AI.md step 7 (LOGIN-SETUP-HINT-001,
  INST-SETUP-HINT-001).
- **module-vat, module-debtor, module-receipt, module-backend, module-creditor:** further first-setup
  steps — «MWST-Codes: Konto fehlt im Kontenplan» (`vat.accounts`), «Zahlungsziel mit IBAN
  erfassen» (`debtor.payment-target`; the dashboard line «Kein Zahlungsziel mit IBAN» moved out of
  `DebtorDashboard`), «Zahlungsart erfassen» (`receipt.payment-method`), the e-mail sender / transport
  / switch (`mail.sender`), «KI-Schlüssel fehlt» (`creditor.ai-key`).
- **module-backend, kernel, module-financial, module-mandator, module-article:** first setup
  («Ersteinrichtung», owner 2026-11-19) — the dashboard shows the next three open setup steps in
  setup order, each a line to its screen: «Kontenplan übernehmen», «Mandant erfassen» / «Mandant:
  Konten zuweisen», «Geschäftsjahr eröffnen», «Artikel erfassen», bank accounts without a valid
  ledger account, the private / transfer accounts of a mixed bank account, «Firmenlogo …
  hinterlegen», «Eröffnung {code} nicht erstellt»; a done step disappears and the next appears.
  New registry `projectChecks` (kernel `ProjectHealth\ProjectChecks`, extension file
  `projectChecksConfig.inc.php`), check base `SetupCheck`, bridge contributor
  `ProjectHealthDashboard`, optional `backendConfig` key `dashboardSetupSteps` (default 3). The
  dashboard lines «Mandant nicht erfasst» and «Eröffnung … nicht erstellt» moved into the setup
  steps; «Kein offenes Geschäftsjahr für heute» now appears only once a fiscal year exists.

- **module-financial:** bank account switch «gemischt geführt (privat und geschäftlich)», beside
  «Kontoauszug einlesen». Off (a purely business account): no «Privat …», no tabs «Geschäftlich» /
  «Privat», no column «Stand», «Privat» refused — «Zu prüfen» stays. Switching off is refused while
  something is private. Migration `Version20261119100000`: existing accounts with a private
  decision start ON. Column «Original» renamed «FW» (owner 2026-11-19).
- **module-debtor:** the lists say when, how much and through which payment target a document
  was paid (owner 2026-11-19). Aufträge › Rechnungen, tab «Verbucht»: columns «Bezahlt am» (it
  also shows the payment state — empty = open, a date = paid, «· Teil» = partly paid,
  «gutgeschrieben»), «Zahlbetrag» and «Zahlziel»; an invoice with a booked credit note names it.
  Debitoren: columns «Bezahlt am» (searchable, sortable) and «Zahlziel».
- **module-creditor:** invoice window — field «Kurs» for an invoice in a foreign currency. With
  «Betrag CHF» empty the amount is computed on save (amount in currency × rate, rounded to the
  Rappen); the rate is stored with the invoice. For the case where one card payment covers
  several invoices and the bank shows only the total and the rate (owner 2026-11-18).
- **module-financial:** Finanzen › Bankkonto — a click on «camt.053 Upload» first shows, per bank
  account, how far it is read and from which day the next statement must be downloaded («Laden
  ab»); files dropped onto the page are read at once, as before. Statements of accounts that are
  not set up as a bank account (a bank's ZIP carries every account of the contract) are skipped
  and named in one neutral line instead of an error per account (owner 2026-11-18).
- **module-financial / module-debtor:** a collective credit of QR payments on the account customer
  payments arrive on can no longer be set «privat» — one «Privat» made every such credit private,
  the coming ones too. Modules claim such movements through the new registry `bankMovementClaims`.
- **kernel shared (upload):** `UploadPolicy::$before` — the action-cell button opens a window
  before the file dialog; `UploadPolicy::inputId()`.
- **module-financial:** bank-driven bookkeeping, stage C4 (ADR-061, owner 2026-11-17) — the date
  «Abgleich ab» per bank account (with «Kontoauszug einlesen» on, the account is bank-driven from
  that day; movements before it, and every movement of an account without the date, are
  information only); the anchor «Bank … · Fibu … · Differenz …» confirmed once and computed over
  the year change; the check per bank account and period (change of the ledger account = business
  movements, postings without a movement named); the window «Abgleich …» in Finanzen › Bankkonto;
  the year close and the VAT return are BLOCKED while the statement is not read to the period end,
  movements are «zu prüfen», the check fails or the transfer account is not at zero, and the VAT
  return shows «n Buchungen mit Vorsteuer ohne Beleg» (migration `Version20261117200000`:
  `bank_account.reconcile_from`, `bank_anchor`; registry `bankEntryOwners` for the modules that
  post for a linked record).
- **module-mandator:** two accounts on the tab «Konten» — «Privat (Privatbezug / Privateinlage)»
  and «Übertrag eigene Bankkonten» (migration `Version20261117190000`), read by «Geschäftlich
  buchen …» and the bank check; no start value.
- **module-receipt:** a receipt paid by bank or card finds its bank movement (ADR-061 stage C5) —
  «Zahlungen suchen …» in the Belegjournal proposes the movement of the same amount around the
  receipt date (ticked when unique, candidates otherwise, a foreign amount as a candidate whose
  CHF comes from the bank), «Zahlung suchen …» / «Zuordnung lösen» in the receipt window; the
  movement becomes «geschäftlich» (on a bank account with «Abgleich ab», from that day), and the
  bank check counts the posted receipt as booked for that movement. No migration.
- **tests:** the test runner `php tests/run.php <group|harness …>` / `--changed` / `--list`
  (`npm run test`, owner 2026-11-17, topic `testing.md`) — harnesses side by side (`--jobs`,
  longest first), one log per harness in the temp folder, seconds per section from the
  timestamped output (no harness change), a watchdog that kills a silent or overlong harness
  tree and reports it `hung`, a tree guard that names migrations and untracked files a run left
  in `packages/` / `tests/`, one summary table + `result.json`, exit ≠ 0 on red / hung / stray;
  groups in `tests/groups.php` (every harness in one, orphans fail `--list`), coverage read from
  each harness's source; refuses a tree whose `vendor/z77` links point elsewhere (worktrees);
  self-test `tests/run-selftest.php`. Rules for builders in `testing.md` and `CLAUDE.md`.
- **module-creditor:** the line text («Kontierungstext») per creditor (owner 2026-11-17) — an empty
  single line gets the creditor's STANDARD text (set with «als Standard übernehmen», which now
  takes the first line's text too, or the new creditor field «Kontierungstext»), else the text
  under the learned column header (e.g. «Description», continuation lines appended: «Studio Max ·
  Nov 14–Dec 14, 2026»), else the slip's / the AI's text, else the creditor's last saved text; the
  header is learned on save and is optional for the trust phase (migration `Version20261117170000`).
- **module-financial:** a bank movement can be LINKED to what it pays (ADR-061 stage C1): table
  `bank_link` with an amount and the owner as a key (migration `Version20261117100000`),
  `Bank\BankLinkService` as the port of the owning modules; Finanzen › Bankkonto shows the column
  «Zuordnung» and the view «Ohne Zuordnung».
- **module-creditor:** an invoice finds its payment on the bank statement (ADR-061 stage C1) — a
  QR / RF reference links by itself, otherwise «Zahlungen suchen …» proposes (ticked) or lists
  candidates; «Bezahlt am» and, in foreign currency, the CHF amount come from the bank; posted
  invoices are linked without a new posting; «Zuordnung lösen»; creditor field «Banktext», typed
  or learned (migration `Version20261117110000`).
- **module-debtor:** the camt.054 import keeps the bank's ENTRY reference (`Ntry/AcctSvcrRef`)
  per payment — the key to the camt.053 collective credit (ADR-061 C3a) — and archives every
  imported camt.054 file unaltered under `data/archive/debtor/bank/<YYYY>/` (path and SHA-256 on
  the message; migration `Version20261117153000`). **kernel shared:** `Files\WriteOnceStore`,
  the write-once file store of the archives.
- **module-debtor:** the payments of a camt.054 entry find their camt.053 collective credit
  (ADR-061 C3b) — linked by themselves when the bank's entry reference, the sum and the number of
  payments agree (at the camt.054 import, or by the new job «Debitoren-Bankabgleich» when the
  statement comes later); a disagreement is never linked; payments read before 2026-11-17 get a
  proposal. Zahlungseingänge › «Bankabgleich …» confirms proposals and releases a wrong one;
  Finanzen › Bankkonto shows «Zahlungseingang · n Zahlungen». Nothing is booked by a link.
  **module-financial:** `BankLinkService::freeMovementsByEntryRefs()`.
- **module-financial:** every bank movement is «zu prüfen», «geschäftlich» or «privat» (ADR-061
  stage C2) — nothing is private by silence. Finanzen › Bankkonto: the column «Stand», the views
  «Alle» · «Zu prüfen (n)» · «Geschäftlich» · «Privat» (they replace «Ohne Zuordnung»), a window
  per movement and «Privat …» for ticked rows. «Privat» remembers the merchant or counterparty
  (optionally only a similar amount / the day of the month), so its coming movements are private
  too; a document that finds such a movement makes it business and asks «Die restlichen … auf
  ‹zu prüfen› setzen?» (Ja → «gemischt», Nein → an exception). «Geschäftlich buchen …» posts a
  movement (contra account, «Privat» or «Übertrag eigenes Konto», optional VAT code; with a VAT
  code from CHF 100 a file is required and archived write-once under
  `data/archive/financial/bank-voucher/<YYYY>/`); account and VAT code are proposed the next
  time. «Buchung zurücknehmen» reverses it — refused in a closed year or, with a VAT code, a
  settled VAT period. Config `bankPosting` (threshold, private and transfer account); migration
  `Version20261117170000` (`bank_pattern`, `bank_movement_mark`, `bank_posting`,
  `bank_movement.pattern_key`).
- **module-creditor (in progress):** supplier as a role «Kreditor» of a contact — several IBANs,
  posting defaults, master-data screen Stammdaten › Finanzen › Kreditoren.
- **module-creditor (in progress):** creditor invoices with lines; backend PDF upload (sniffed,
  size-limited, the same file never twice by SHA-256) stored in the DMS; Finanzen ›
  Kreditorenjournal with the PDF beside the fields.
- **module-creditor (in progress):** «Bezahlt am …» for one or several invoices and «Journal
  verbuchen …» as a run up to a cut-off date (direct posting).
- **module-creditor (in progress):** recognition core for the Swiss QR payment part from the PDF
  text layer, and an AI recognition core — both not wired into the screen yet.
- **module-financial:** `GrossEntryBuilder` — one module-agnostic builder for postings from
  gross amounts (VAT split, rounding, balanced lines); used by module-receipt and the one-line
  journal entry.
- **Backend help:** «Hilfe ergänzen» — an admin adds his own text to any help; it is shown under
  «Ergänzung» and becomes part of the KI-Assistent's knowledge.
- **Backend help:** help for every backend screen that needs one, and base-knowledge guides
  for the KI-Assistent.
- **module-debtor:** Zahlungseingänge take a ZIP of camt.054 files; the list has the tabs
  «Offen» (default) and «Erledigt» — a message is done when every transaction is booked or
  ignored.
- **module-order:** the list splits «Abgeschlossen» into «Fakturiert», «Gebucht» and «Erledigt».
- **module-receipt / module-dms:** a posted receipt's photo is kept 10 years (end of the
  fiscal year of the receipt date + 10).
- **module-member:** «Ablehnen» cleans up like an account deletion (project hook, tokens,
  pending logins, listeners) and is logged.
- **module-creditor (in progress):** «Jetzt erkennen» in the invoice window re-runs the
  recognition (only empty fields); the header above the QR slip fills invoice number and dates
  from labels (DE/FR/IT/EN, «zahlbar innert N Tagen») and a missing street from the letterhead;
  the QR message becomes the line text.
- **module-dms:** `ModuleDrive::read()` — a module reads back a document it stored in its own
  partition, nothing else.
- **module-creditor:** the journal shows «in Arbeit …» (or «KI liest …» while the AI reads) for
  an invoice the job is still recognising, in the column «Erkannt» and on top of its window; the
  list and the window update themselves (about every 15 s, never under a ticked row, a typed
  search or an open dialog) and stop when nothing is in progress or after 10 minutes unchanged.
- **module-backend:** `.badge--busy` — a breathing state pill for work the server does right now.
- **module-creditor:** invoices in a foreign currency (stage A0) — the invoice keeps its amount and
  currency (e.g. 9.00 USD), the CHF amount the bank or card debited is typed by hand and may stay
  empty (the invoice is then incomplete and not posted); the rate is derived and shown; posting in
  CHF with «… · 9.00 USD» in the text; the recognition fills the original amount + currency.
- **module-receipt:** `receiptConfig['foreignCurrencies']` (EUR, USD) and `ReceiptFields::foreignCurrencies()`,
  `foreignCurrency()`, `originalAmount()`, `derivedRate()` — the one currency list, used by module-creditor.
- **module-contact:** `ContactRepository::findSameName()` — the active contacts carrying exactly a
  given name (case and whitespace normalised), for a duplicate check before a new contact.
- **module-creditor:** «Löschen …» for the ticked invoices of «Im Journal» and «Gesperrt» — a
  confirmation names them; each goes completely (blocked ones too), the PDFs to the DMS trash, the
  same files may be uploaded again; an invoice changed or posted meanwhile is skipped and named.
- **kernel (listing, core.js):** «alle» in the head of a list with a selection
  (`Column::checkAll()`, `data-check-all`) — ticks every row of the page; first user the
  Kreditorenjournal.
- **module-creditor:** the switch «KI-Erkennung» beside «PDF hochladen» — the owner turns the AI
  recognition on and off; shown only where `creditorAi.enabled` releases the AI; never set = on;
  switching off stops every AI step not yet started (the text recognition runs on).
- **module-backend (CSS):** `.be-switch__label-more` — the tail of a switch label that leaves on a
  phone.
- **module-creditor:** learning per creditor — saving an invoice with its creditor (or «Kreditor
  übernehmen …») teaches the creditor what stays the same on its invoices (a foreign VAT number,
  the domain, the sender line) and the label before number, dates and amount; its next invoice
  without a known IBAN or Swiss UID is recognised and read by them. The AI reads along until PHP
  and the AI agreed twice, then that creditor's invoices are read without it. The creditor window
  shows what was learned, with «Gelerntes vergessen». Migration `Version20261116100000`
  (`creditor_learned`, `creditor_invoice_text`).

### Changed

- **All packages:** every `z77/*` requirement is `^2.0` and every `composer.json` carries the
  branch alias `dev-main` → `2.0.x-dev` (was `^1.0` / `1.0.x-dev`). A project that takes the
  framework through `path` repositories changes its `z77/*` requires to `^2.0`.
- **kernel (installer):** the docs offer of an interactive install requires `z77/docs:^2.0`.
- **kibot:** `composer.json` gains `homepage` and `support` (source `z77-ch/kibot`) like the
  other packages.
- **Monorepo tooling:** `terser` is a devDependency pinned to `5.26.0` (the version the VS Code
  extension «autominify» bundles), so `npm install` brings the JS minifier on a fresh machine;
  `npm run build:js` prefers it over the extension's copy — same bytes (JS-BUILD-004).
- **module-financial:** «Abgleich …» — on a bank account that is not «gemischt geführt»
  «Differenz bestätigen» is refused (server and window): a difference is corrected by a booking;
  the expected difference there is 0.00, a mismatch warns at the year close (owner 2026-11-19).
- **module-backend / kernel shared:** form windows no longer grow past their edge — the form grid
  sizes its columns `minmax(0, 1fr)` (a native file field pushed «Geschäftlich buchen …» wider,
  text and «Gegenkonto» ran over). The voucher of «Geschäftlich buchen …» uses the upload
  component's look (new `partials/uploadField`: one file that travels with its form, drag and
  drop, «entfernen») (owner 2026-11-19).

- **module-financial:** Finanzen › Bankkonto — the question when a document makes a movement of a
  private pattern business is reworded: ««X» ist als privat gemerkt — N weitere Bewegungen sind
  dadurch privat. Gibt es bei «X» auch Geschäftliches?», answered with «Ja — jedes Mal prüfen» /
  «Nein — nur diese Bewegung»; a pattern's name no longer carries one movement's date and time
  (owner 2026-11-19).
- **module-financial:** the camt.053 import requires an OVERLAP — a statement file must start on or
  before the last stored day (owner 2026-11-18). A file that starts later, the day after
  included, is refused and names the day to download from. Before, a start on the following day
  was accepted. Several statements in one file still follow each other. Refusal reason `gap` is
  now `no-overlap`. In the list «Bewegungen», «Bestätigen …» and «Entscheiden …» are buttons.
- **module-creditor:** on a bank account with «Kontoauszug einlesen» and «Abgleich ab», «Bezahlt
  am» comes only from the bank from that day on — typing it in the invoice window and the bulk
  «Bezahlt am …» are refused with a sentence naming the bank account; other payment methods, a day
  before «Abgleich ab» and dates typed earlier are unchanged (ADR-061 decision 13).
- **module-financial:** the accounts of «Privat» and «Übertrag eigenes Konto» are read from the
  mandator record (Stammdaten › Firma › Mandant, Reiter «Konten») instead of
  `financialConfig → bankPosting` (which keeps only `voucherFromGross`); a bank movement has a
  state only on a bank-driven account from «Abgleich ab» — set the date after the update.
- **module-creditor:** lines that do not add up to «Betrag CHF» are REFUSED on save (owner
  2026-11-17 — the soft «Zeilen = Betrag» closed the window unseen): «Zeilen ergeben CHF 25.00,
  Rechnungstotal CHF 20.00 — Differenz CHF 5.00» under «Kontierung»; a line without amount or an
  empty «Betrag CHF» stays saveable as incomplete; a split foreign invoice whose lines miss the
  bank's CHF is refused when it takes its movement.
- **kernel shared (upload):** the `cell` shape's progress runs in a WINDOW instead of the page
  (UPLOAD-DIALOG-001, owner 2026-11-17 — twenty PDFs filled the Kreditorenjournal above the list
  and stayed): a run opens core's own window (new `_Z77.core.windows.openNode(node, {title,
  width})`) with «PDF hochladen · 3 von 20» in the title and the rows in its body; × / Esc close
  it at any time, the uploads go on, the button counts «3 / 20» and a click on it shows the window
  again. `[data-upload-progress]` removed from Zahlungseingänge, Kreditorenjournal and Bankkonto;
  `drop` / `field` unchanged. Browser harness `core-js-windows-browser.mjs` part 8.
- **module-creditor:** the job «Kreditoren-Eingang» starts a further AI recognition in the same
  pass while at least 30 s of its time budget remain (was: one AI invoice per pass).
- **module-creditor:** «Kreditor übernehmen …» gives the creditor also to every other open invoice
  whose proposal names the same party (same UID, an IBAN only this creditor holds, or exactly the
  same name — never with a different UID); the message counts them.
- **module-creditor:** a creditor without a default account takes the account (with its VAT) of
  the first line of a saved invoice, and «Bezahlt mit» when it has none — a set default is never
  overwritten; the message names what was taken (was: only the first complete invoice).
- **module-creditor:** the Kreditorenjournal has no intro band and no count line any more — the
  PDFs are dragged onto «PDF hochladen» (a dashed frame while they hang over it) or anywhere on the
  list; only the buttons stay above the list, their meaning in the help.
- **module-creditor:** the helps of the Kreditorenjournal, the invoice window and the guide
  «Lieferantenrechnungen» rewritten in plain words — short sentences, what you do and see, no
  internal terms.
- **kernel (core.js):** a live listener's `refresh-region` / `refresh-window` wait like `reload`
  while someone is at work; `refresh-window` without a window id reloads the window the answer
  came from.

- **Navigation:** deleting an entry also removes its aliases and metadata in all languages, is
  refused while a reference entry points at it, and the confirmation names what goes.
- **module-receipt:** a mandator not liable to VAT forces «ohne MWST» at posting; the app names
  the base currency and says «Journal verbuchen».
- **module-order:** the phase `cancelled` reads «Abgelegt» (was «Storniert»).
- **module-debtor:** «Gutschrift erstellen» only on a posted invoice; void invoices are refused
  with their own sentence; «Gutschrift löschen» for a credit note.
- **Installer:** a new project gets the module tree the packages really use (`src/Entities`,
  `src/Repositories`, `src/Validators`, `src/Services`, `src/App/Config`).
- **App:** a receipt tile asks the server first and opens the camera only when access allows it.
- **module-creditor:** the journal tab «Eingang» is now «Nicht eingelesen (n)».
- **Upload:** a success row shows the endpoint's message; a ZIP of messages read before says
  «keine neue Meldung».
- **KI-Assistent:** the panel stays usable while a window is open; the backend loads the bot's
  script and stylesheet with a version stamp, so a deploy reaches the browser without a hard
  reload.
- **Mail:** the footer divider is one thin line.
- **module-creditor:** the Kreditorenjournal («Im Journal», «Gesperrt», «Nicht eingelesen») asks
  for news every 15 s also when no row is in recognition — invoices from the intake folder and
  refused files appear without a reload; it stops after 10 minutes without a change.
- **module-financial (in progress):** bank account service, stage B1 as services — master data
  «Bankkonten» (IBAN, ledger account, the switch «Kontoauszug einlesen») and the camt.053 import
  with an own archive (`data/archive/financial/bank/<year>/`), an information source for the
  creditor journal. The import is seamless: a file that leaves a gap or whose overlap does not
  agree with what is stored is refused; an overlapping export adds only what is new. Migration
  `Version20261116140000` (ADR-060).
- **module-financial (in progress):** the bank screens — Stammdaten › Finanzen › Bankkonten (list
  and window with the switch «Kontoauszug einlesen») and Finanzen › Bankkonto (camt.053 upload
  in the action cell, answering with one sentence; one searchable list «Bewegungen» with the
  balance). The payment-method window offers «Bankkonto». The screens carry labels only — the
  explanations are in the help.
- **kernel:** one shared camt parser (`Z77\Shared\Payment\Camt`, camt.053 / .054, versions .04
  and .08) — debtor's camt.054 import reads through it, behaviour unchanged.
- **module-receipt:** a payment method can name a bank account and then takes its credit account
  from «Bankkonten»; payment methods without one behave as before.
- **kernel:** `composer.json` now declares `ext-openssl` (TotpVault, backend 2FA), `ext-iconv`
  (PdfDocument) and `ext-simplexml` (CamtParser) — used before, never declared; all three are in a default
  PHP build (owner 2026-11-19, release decision D3).

### Fixed

- **persistence-doctrine, module-financial, -debtor, -creditor, -order, -article:** every write of
  a versioned entity bumps its optimistic-lock version again under doctrine/orm 3.8 (DOCTRINE-VERSION-001).
  ORM 3.8 compares object values by their database value, so a `changed_at` re-stamped within the same
  second is no change: a write that changed only the lines / child rows (a journal entry, an order, a
  draft invoice, a creditor invoice, a payment's allocations) or only an article's price got no
  `UPDATE`, and the version did not move. New trait `Z77\Persistence\Doctrine\Mapping\WriteCounter`
  (column `write_count`, one migration per module) counts every write where the entity stamps
  `changed_at` — deterministic, independent of the clock and of the ORM's comparison.
- **module-financial:** on MariaDB 11.4 the change log's text search is case-insensitive again
  («bankspesen» finds «Bankspesen») and its text sort follows the collation — `JSON_UNQUOTE()`
  returns a binary collation there; the snapshot texts are compared in `utf8mb4_unicode_ci`.
- **persistence-doctrine:** on MariaDB 11.4 a number drawn after a swallowed deadlock is no longer
  committed outside the unit of work (a gap in a gapless range) — the server runs that statement in
  autocommit while DBAL still reports the transaction open. `NumberRange` `next()`, `create()` and
  `dropUnused()` now refuse with a `LogicException` before any statement once the unit of work is
  marked rollback-only; new `DoctrineTransaction::isRollbackOnly()` (internal) and
  `DoctrineRepository::isTransactionRollbackOnly()` for repositories that write on `connection()`
  (persistence-doctrine.md DOCTRINE-TX-008, `tests/persistence-doctrine-tx.php` N6–N9, O9b, O10).
- **module-mailing:** the same gap closed for the outbox — a state transition (`claim`, `markSent`,
  `markRetry`, `markFailed`, `cancel`, `requeue`, `failInterrupted`) inside a unit of work already
  marked rollback-only now refuses with a `LogicException` before any statement, so a mail cancelled
  by a replacement that rolls back stays queued. Outside a unit of work (the job) nothing changes
  (mailing.md MAILING-TX-001, `tests/module-mailing.php` P).
- **kernel (installer):** a `z77/module-*` package installed without its namespace in the project's `autoload.psr-4` is no longer silent — a WARNING after «installation complete» lists each such module with the exact line to paste (it gets no routes and no tables otherwise); warning only.
- **skeleton:** `composer dev` / `dev.bat` start `php -S 127.0.0.1:8080` — on Windows `localhost` listens on IPv6 only, so `http://127.0.0.1:8080` hung.
- **module-financial:** a fresh install on MariaDB 12.3+ (found on 13.0.2) no longer fails in `z77-db migrate`
  with error 1064 at `Version20261116140000` — the column `bank_statement.to_date` is a keyword since MariaDB 12.3
  (TO_DATE, MDEV-19683). The migration quotes it now (unchanged where it already ran); the new migration
  `Version20261119140000` renames `from_date` / `to_date` to `period_from` / `period_to` in one step (ADR-039
  decision 14 deviation, stated in the migration: with the single-database deploy, import no bank statement
  between `migrate` and the switch). Guard: `tests/schema-reserved-words.php` (group `persistence`) checks the
  mapping, every migration and raw SQL aliases against the MySQL 8.x / MariaDB ≤ 12.3 keyword lists
  (persistence-doctrine.md PERSIST-RESERVED-001, bank.md BANK-SCHEMA-001).
- **kernel (installer):** the admin password prompt ends on EOF — no terminal on stdin defers to the `SETUP_TOKEN`, an empty answer re-asks at most 3 times (was an endless loop under a nested `@composer install` in Git Bash); the skeleton's `dev` script runs `@composer install --no-interaction` and its `authors` are a placeholder (installer.md INST-PROMPT-EOF-001).
- **module-financial:** `z77-db migrate --dry-run` no longer fails on migration
  `Version20261117170000` — its `postUp()` writes directly and now does nothing when the column
  is not there (a real run is unchanged).
- **module-creditor:** the PDF recognition runs only in the job `creditor-intake`, never in the
  upload request — on a host whose web PHP forbids `proc_open()` an upload stayed unrecognised; an
  upload now shows «Erkennung ausstehend» and queues the job (migration `Version20261115140000`).
- **module-creditor:** «Kreditor übernehmen …» with an incomplete proposal (a QR slip without
  street) opens the prefilled contact form with the missing fields named instead of failing.
- **module-creditor:** «Kreditor übernehmen …» no longer creates a second contact of the same name
  (or for a UID a creditor already carries): it offers the existing one, pre-selected; a new one
  only with the explicit «Trotzdem einen neuen Kontakt anlegen».
- **Frontend:** the preview bar reads the URI through `Request` (Rule 4).
- **Help:** the help catalog line keeps the first heading and always the screen tag.
- **i18n:** the translation catalog saves under the i18n lock.
- **module-dms:** the edit dialog no longer claims the access rules apply only in «protected».
- **module-creditor:** an invoice deleted while the job recognises it is dropped quietly — no error,
  no «PDF nicht lesbar» note, and no AI call for an invoice already deleted.
- **module-creditor:** the tab «Nicht eingelesen» as a page or region load showed no files and
  its forms no CSRF token (the list template did not pass them to the region).
- **kernel/shared core.js:** a switch that saves itself (`data-fetch-toggle`, the backend's font
  slider) no longer counts as unsaved work once flipped — it held every live listener's refresh
  for the rest of the page (the Kreditorenjournal row stayed «in Arbeit …» until F5).
- **module-debtor:** the job `debtor-bank-link` is keyed by a literal in `debtorConfig` — the
  deploy check (`.releases`, reads configs without running them) did not see it.

### Removed

- **Installer / bootstrap:** the dead `apcuCachePrefix` default — installations are separated by
  the data cache's path-hash pool prefix.
- **Frontend:** the unused Google Fonts (Inter) link; the fonts slot stays empty for a project's
  self-hosted face.

### Docs

- Publishing status for 2.0.0: the root README, every package README, `INSTALL-AI.md` and the
  handbook (architecture, business-suite setup, new-project manual, optional modules) describe
  the installation from Packagist with `composer require`; `INSTALL-AI.md` loses the pre-2.0.0
  path-repository box. Path repositories are described only for work on the framework itself —
  new section «Working on the framework itself» in `docs/01-handbook/dev-environment.md`.
- `SECURITY.md`: supported versions name the 2.x line.

- **module-backend (dashboard «Ersteinrichtung»):** investigated a fresh install that showed
  «Mandant erfassen» without «Kontenplan übernehmen» in front of it (DASH-SETUP-FRESH-001,
  `docs/topics/backend.md`). Not reproducible with every module registered; reproduced exactly when
  `module-financial` is installed but not registered (no `Z77\Module\Financial\` line in the project's
  `autoload.psr-4`). New test `tests/project-health-fresh.php`: a fresh install end to end — every
  module's real config, the real `canReach()`, the first admin's roles, an empty schema — with the
  chart step first. No code change.
- **Handbook:** `dev-environment.md` §2 «PHP settings (php.ini)» — one table of the `php.ini`
  values the code needs (upload limits, `memory_limit`, execution time, APCu, OPcache,
  `allow_url_fopen`, `disable_functions`), each with its source, and the one complete extension list.
- **Release 2.0.0 — owner decisions (2026-11-19):** `module-creditor`, `module-member`, `module-api` and
  `kibot` ship in 2.0.0; the client names in old commit titles stay (no history rewrite); after the release
  the handbook explains only the Packagist installation. Recorded in `release-2.0.0-bauplan.md`, the
  roadmap and `packaging.md`.
- **Publication readiness (2026-11-19):** `INSTALL-AI.md` — an installation guide for an AI
  assistant, linked at the top of the root README and of every published package README; a
  `LICENSE` file in every package; one License section in all 18 READMEs, absolute links; the
  READMEs of financial, debtor, receipt, creditor brought to the current state; handbook: bank
  step in the business-suite setup, upload building blocks and form grid in the backend-screen
  recipe, PHP minimums made consistent, machine- and host-specific detail removed; client names
  removed from code comments and tests.
- **Handbook for the business suite (2026-11-19):** new pages `customize-business-module.md`
  (configure / extend / override, one section per business module), `bank-setup.md`,
  `jobs-and-cron.md`, `optional-modules.md` (member, api, kibot); release 2.0.0 prepared in
  `docs/03-development/release-2.0.0-bauplan.md` and `upgrade-1.6-to-2.0.md` (nothing released).
- **docs-lint:** `npm run docs:check` also checks `docs/01-handbook/` — unresolved links and
  anchors, machine paths, artifact URLs and client names (denylist kept outside the repository).

- **bank (ADR-061):** bank-driven bookkeeping decided (owner 2026-11-17) — every movement business,
  private or «zu prüfen», learned patterns, «Geschäftlich buchen …», creditor/debtor paid from the
  camt.053, close blocks; supersedes ADR-060 decisions 16/17 in part. Stages C1–C5 planned.
- Handbook checked against the code for the GitHub release: 18 packages, module discovery via
  the project's psr-4, templates API, installer defaults, conventions in English.
- Help texts, READMEs and topic docs of every business module checked against the code (second
  pass); customer data anonymised.
- New handbook page [`business-suite-setup.md`](docs/01-handbook/business-suite-setup.md) —
  packages, enabling, migrations and the first backend steps of the business suite.
- [`css-conventions.md`](docs/01-handbook/css-conventions.md) §3–§6 show the real token and
  class names (`--fe-*`, `--be-*` + the backend scale, `fe-`/`be-` blocks).
- [`patterns/slider.md`](docs/01-handbook/patterns/slider.md) is self-contained (minimal SCSS
  and JS, the framework pieces it builds on) and follows the Drive's editor order.
- [`backend-screen.md`](docs/01-handbook/backend-screen.md): «draw the screen first and agree on
  it» as the general rule; the board on the owner's canvas stays his practice.
- Build plan for module-creditor; ideas recorded (invoice intake automation, backend view
  sharing).
- Changelog started.

[Unreleased]: https://github.com/z77-ch/z77-framework/compare/2.1.0...HEAD
[2.1.0]: https://github.com/z77-ch/z77-framework/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/z77-ch/z77-framework/compare/1.6.0...2.0.0
