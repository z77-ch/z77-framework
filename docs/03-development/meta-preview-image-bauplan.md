# Bauplan — the preview picture of a page (og:image) in the SEO metadata

**Status:** built 2027-01-02, stages 1 to 4, not seen in a browser; where the code differs from the text
below, «As built» (§10) holds. Ordered by the owner 2027-01-02 («Baue den
picker in meta-data ein. dort kann man aus dem drive wählen oder hochladen.»). Recorded in
[`metadata.md`](../topics/metadata.md) → META-PREVIEW-IMAGE-001 and [`documents.md`](../topics/documents.md).
**Extends** (does not overturn): [`content-area-folder-bauplan.md`](content-area-folder-bauplan.md)
(a fixed folder, found by a rule, made with the first file),
[`folder-key-bauplan.md`](folder-key-bauplan.md) («the folder is the key»),
[ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md) addenda 2026-12-27 /
2026-12-29, [ADR-048](../02-decisions/adr-048-help-service.md) (help with field sections).
**Read in the code for this plan** (main at `dcf62496`): `MetaData`, `MetaDataValidator`,
`MetaDataRepository`, `MetaDataController` and its templates and help, `NavigationService`,
`AbstractBaseController::html()`, `SiteIdentity`, `SeoLinks`, the frontend `head/*` partials,
`ModuleManager` (default route, public view areas), `ConfigManager`, `ContentExtensions`,
`DocumentReferences`, `Content\ContentAreas` / `AreaPlace` / `ContentDocuments`, `Ui\MediaField`,
`Ui\MediaPickerTrait`, `Ui\MediaSlotTrait`, `partials/mediaField`, `Types\FolderRules` /
`FolderTypeRegistry`, `Images\ImageProfileRegistry` / `ImageProfile` / `ImageTypeDefaults` /
`MediaSrcset`, `DocumentService` (`forModule()`, `assertFolderMayChange()`, `publicUrl()`,
`isPubliclyDelivered()`), `ModuleDrive`, `helpers.php`, `dmsConfig`, `backendConfig`, the three
`composer.json`, `tests/groups.php`.
Paths below are relative to `packages/`.

---

## 0. The defect

The link preview of a page (`og:image`, `twitter:image`) comes from ONE place: the module config
`site.image` (`kernel/core/src/Libraries/Seo/SiteIdentity.php:48`, printed by
`module-frontend/res/view/templates/partials/head/social.tpl.php:34-55`). Nobody can set it in the
backend, and there is none per page. The owner (a project session, 2027-01-02): the preview picture
«gehört in die seo metadaten sonst kann das niemand mehr verwalten».

---

## 1. The owner's decisions (2027-01-02) — binding

| # | Decision |
|---|---|
| D1 | The framework ships an image type «Vorschaubild», 1200 × 630, as the default; a project may override the size in its config. JPG (not every platform reads WebP; settled by the main session) |
| D2 | All preview pictures lie in ONE common, fixed folder; the picker of a metadata entry always points there. The path is fixed by a rule, never by a parameter (owner 2026-12-30: «diese regel muss fix sein ansonsten kann ein parameter in irgend ein pfad schreiben») |
| D3 | A page without a picture of its own uses the preview picture of the START PAGE's metadata entry; only if that has none, `site.image` from the config |
| — | A page WITHOUT a navigation entry (a controller's detail page) has no metadata record; it passes its own picture through its controller and keeps precedence. Order: page → metadata entry → start page's entry → config |
| — | Decided earlier and unchanged: the picker in slot mode has the tabs «Hochladen» and «Aus dem Drive», the switch «Bilder einzeln anpassen» on both, and closes once a file is chosen; a folder is made with the first file, never on a GET; a media field's save accepts only a document in its folder, public, of an allowed type |
| — | `og:url` is already the canonical address (`social.tpl.php:33`); nothing to do |

---

## 2. The model in one page

- **Two fields** on `MetaData`: `imageId` (a DMS document id) and `imageAlt` (text). The record is per
  language, so both are.
- **One folder:** `<partition of module key seo>/vorschaubilder`. Its list of types is framework-fixed:
  the one image type `preview` («Vorschaubild», JPG, 1200 × 630).
- **One read rule** in the kernel (`PagePreview`): page → entry → start page's entry → config. The head
  partial prints what it answers.
- **The kernel knows no DMS.** It defines an interface; module-dms declares the implementation in its
  config. Without module-dms there is no field, and the config picture shows as today.

---

## 3. The questions, answered from the code

### 3.1 The entity

`kernel/shared/src/Entities/MetaData.php` (`#[Entity('file', 'framework/seo/metadata.json',
invalidatesCache: true)]`, line 24) gets, by the rule of `entity-data-handling.md` (a `#[Clean]`
attribute, a dumb setter, a `validate{Field}()`):

| Property | Storage key | Clean | Setter | Reads as, in an old record |
|---|---|---|---|---|
| `?int $imageId = null` | `image_id` | `int` (as `navigationId`, line 40) | `≤ 0` → null | null: `mapFromArray()` calls a setter only for a key that is there (`ArrayMappable.php:9`) |
| `string $imageAlt = ''` | `image_alt` | `text` | plain | `''` |

No migration: `metadata.json` is an array file, a record without the keys keeps the defaults, and the
next save of it writes them. `metadata.default.json` stays without them.

**Validation** (`kernel/shared/src/Validators/MetaDataValidator.php`):

- `validateImageAlt()`: optional, `maxLength(200)`.
- `validateImageId()`: the kernel cannot judge a document. The validator gets two more constructor
  arguments, as it gets its repositories today (line 18): `?PreviewImages $images` (§3.2) and
  `?int $storedImageId`. Null id = fine. An id that equals the stored one is not judged (the rule of
  `DocumentReferences::refusal()`: a reference already stored never blocks the save of another
  field). A CHANGED id is judged by `$images->refusal($id)`; its sentence is the field error of
  `image_id`. `$images === null` with a changed id cannot happen: the controller forces the stored
  value back first (§3.4).

**Cache.** `MetaData`, `Document`, `Folder` and `AccessControlEntry` are all `invalidatesCache: true`
(«clear DataCache + PageCache after writes», `kernel/shared/src/Attributes/Entity.php:14`). Every
write that can change the answer of §3.5 therefore clears what §3.5 caches. Nothing to add.

**A picture that is deleted, made non-public or moved.** No reference index exists: the DMS does not
know who uses a document, and the content's `DocumentReferences` is a save check only, not a «where
used». So nothing blocks the delete, and the read path decides on every resolution (§3.5): a stored
id that no longer names a public, computed picture in the preview folder prints NOTHING of its own;
the order goes on to the next source. The backend field then shows the existing «missing» state of
`MediaField::thumb()` (`module-dms/src/Ui/MediaField.php:213`), and the next change of the id is
judged. A line «used by the metadata of …» in the Drive is §8, later.

**Import.** `MetaData` is an import entity (`module-backend/src/App/Config/backendConfig.inc.php:362`).
An `image_id` from another installation names another document there. The read path prints only a
public picture of the preview folder, so the worst case is a wrong preview picture, never a private
address. The builder of stage 2 checks the importer: if it has a way to leave a field out, `image_id`
and `image_alt` are left out; if not, this sentence goes into the import's help.

### 3.2 The dependency direction

`z77/kernel` requires no module; `z77/module-backend` and `z77/module-frontend` require the kernel
only; `z77/module-dms` requires kernel and imaging (the three `composer.json`). So: the kernel entity
and the frontend head may NOT know the DMS; module-dms may know the kernel; module-backend reaches
the DMS only by an opt-in.

The existing pattern is `DocumentReferences` (`kernel/shared/src/Content/DocumentReferences.php`): an
interface in the kernel, ONE implementation declared in a module config
(`dmsConfig['contentDocuments']`, `module-dms/src/App/Config/dmsConfig.inc.php:16`), folded in by
`ContentExtensions::assemble()` (`kernel/shared/src/Content/ContentExtensions.php:31`). The same here:

```php
namespace Z77\Core\Libraries\Seo;

interface PreviewImages
{
    /**
     * Read path. The picture a stored id names, or null: no such document, not delivered publicly,
     * not in the preview folder, not computed as the preview type. `url` is site-relative (`/media/…`)
     * or absolute; `alt` is the document's text for the request language ('' if none).
     *
     * @return array{url: string, width: int, height: int, alt: string}|null
     */
    public function image(int $documentId): ?array;

    /** Save check of a CHANGED id: why it may not stand here (German, continues «Vorschaubild»), or null. */
    public function refusal(int $documentId): ?string;
}
```

- Declared by module-dms: `'seoPreviewImages' => \Z77\Module\Dms\Seo\PreviewImages::class` in
  `dmsConfig.inc.php`. Found by `PagePreview::store()` (kernel): the loop of
  `ContentExtensions::assemble()` over the module configs, at most one, a second is a
  `LogicException`, built with no argument.
- **The head partial** gets address, width, height and alt from the kernel's `PagePreview` (§3.5),
  which asks the interface. It names no DMS class and calls no `mediaSrcset()`.
- **The backend screen** renders `partials/mediaField` with the namespace string
  `'Z77\\Module\\Dms'` and loads `documents/media-field` only when `PagePreview::store() !== null` —
  exactly what `ContentController` does for the block editor
  (`module-backend/src/Ui/Controllers/Content/ContentController.php:664`, `:673-690`).
- **An installation WITHOUT module-dms:** no store, so no field in the window, no lookup in the read
  path, and the tags come from `site.image` as today. Byte-identical head where no store is declared.
- **Settled by the plan, owner's look owed:** a project that overrides `dmsConfig.inc.php` as a whole
  file (the config loader takes the first match, it does not merge:
  `kernel/core/src/Libraries/ConfigManager.php:36`) must add the one line `seoPreviewImages`, as it
  carries `contentDocuments` today. Without it the installation behaves as one without module-dms.
  This is the existing cost of the pattern; a second discovery mechanism is not added for it.

### 3.3 The fixed folder

**Where.** Partition = the DMS partition of the module key `seo` (a code constant,
`Seo\PreviewFolder::MODULE_KEY`), Drive name «SEO», made by `DocumentService::forModule()`
(`module-dms/src/Services/DocumentService.php:344`). Folder = the slug path `vorschaubilder` below it.
The public address is `/media/seo/vorschaubilder/<name>.jpg`. A partition itself never has a list
(`FolderTypeRegistry::listFor()`, `module-dms/src/Types/FolderTypeRegistry.php:96`), hence one folder
below it. The slug is German because `ModuleDrive::folderAt()` gives a missing folder its slug as its
name (`module-dms/src/Services/ModuleDrive.php:182`) and the Drive shows that name.

**The rule has no parameter.** The path is two constants in `Seo\PreviewFolder`. There is NO config
key for the folder. The only deploy-side lever is the one that exists for every module partition,
`dmsConfig['moduleFolders']` (`'seo' => '<other partition key>'`,
`DocumentService::moduleTargetKey()`, line 385): it moves the partition, never the folder, and no
request can reach it. That is the same standing as `ContentAreas` (its class comment, line 30).

**One mechanism, not a second (Key Rule 9).** Today the picker reaches a folder that may not exist
yet only through `Content\ContentAreas`: `MediaSlotTrait::pickArea()` calls `look()`
(`module-dms/src/Ui/MediaSlotTrait.php:103`), `pickMakeFolder()` calls `open()` (`:123`), and
`DocumentService::create()` wires `claims()` as the rename guard (`DocumentService.php:129`). These
three verbs become an interface; `ContentAreas` is its first family, the preview folder its second:

| New / changed | What |
|---|---|
| `module-dms/src/Places/FixedPlaces.php` (interface) | `look(string $name, ?string $part): AreaPlace` (makes nothing) · `open(…): ?Folder` (a POST only) · `find(…): ?Folder` · `claims(Folder): ?string` — the signatures `ContentAreas` already has |
| `module-dms/src/Places/FixedFolder.php` | The mechanics both share, taken OUT of `ContentAreas` (`look()` line 106, `open()` 94, `partition()` 298, `newPartitionAllows()` 139), parameterised by module key, partition name, grants and a checked slug path. No copy stays behind |
| `module-dms/src/Places/PlaceFamilies.php` | A closed map in code: `content` → `ContentAreas`, `seo-preview` → `Seo\PreviewFolder`. `of(string $family): ?FixedPlaces`, `claims(Folder): ?string` (asks every family). Not config, not extendable by a request |
| `module-dms/src/Seo/PreviewFolder.php` | `implements FixedPlaces`; takes no name (`$name` other than `''`, or any `$part`, is `AreaRefused`); path `['vorschaubilder']`; `PARTITION_GRANTS` |
| `Content\ContentAreas` | `implements FixedPlaces`, delegates the mechanics to `FixedFolder`; `path()`, `adopt()`, `claims()` stay |
| `Ui\MediaSlotTrait::pickArea()`, `pickMakeFolder()` | ask `PlaceFamilies::of($family)` instead of `ContentAreas::create()` |
| `Ui\MediaPickerTrait::pickState()` (`:536`), `pickKeep()` (`:576`) | one more request field `place` = the family's name; absent = `content`, so every existing link and the page editor are unchanged; an unknown name is refused like an undeclared area. `pickVideoKeep()` builds from `pickKeep()` and follows |
| `partials/mediaField.tpl.php` (`:69`) | a new input `place` (`'seo-preview'`): the link goes to `drive/pick-area?place=seo-preview` with `accept`, `label`, `value`. `area` and `slot` are unchanged |
| `DocumentService::create()` (`:129`) | the guard closure asks `PlaceFamilies::claims()` |

**How the picker proves the target.** Like `pick-area`: the window carries `place=seo-preview` and
never a folder id; every request (`pickState()`) finds the folder again by the constants; `slot`,
`root`, `folder`, `area` in a request change nothing. A GET asks `look()` and makes nothing. The
folder is made in `pickMakeFolder()`, by the POST that brings the first file (`pick-upload`,
`pick-copy`), after every check that can refuse it.

**Rights.** `MetaDataController` has no entry in `backendConfig`, so it is `moduleRole` = ADMIN
(`backendConfig.inc.php:56`); the picker's actions are EDITOR (`:242-247`). The role that may edit
metadata is therefore ADMIN, and the partition this code CREATES is made public
(`ModuleDrive::ensurePublic()`) and gets `PARTITION_GRANTS = [AuthRole::ADMIN => 'manage']` — the
sibling of `ContentAreas::PARTITION_GRANTS` (`:44`). An editor who opens the address of the picker by
hand reads nothing and uploads nothing there (`AreaPlace::$mayRead` / `$mayMake`). An existing or
remapped partition stays as people have set it. A project that gives the metadata screen to editors
(a lower `controllerRole`) grants them `write` on «SEO» in the Drive or by `dmsPartitionGrants`
(upgrade note 5).

**Neither renamed nor retyped.**

- Rename / move: `PreviewFolder::claims()` answers «Dieser Ordner gehört zu den Vorschaubildern der
  Metadaten. Sein Name und sein Platz sind fest.» for the folder, empty or not;
  `DocumentService::assertFolderMayChange()` (`:1941`) asks it before every rename and move.
- Retype: the list is not in the project's config. `FolderTypeRegistry::fromConfig()`
  (`FolderTypeRegistry.php:41`) adds the built-in entry `<seo ident> => ['vorschaubilder' =>
  ['preview']]` and THROWS when `folderTypesConfig` names that path itself, the way
  `ImageProfileRegistry` refuses a redefined `admin` (`ImageProfileRegistry.php:93`). In a folder with
  a list `Folder::$profile` is not read (documents.md, rule on `FolderRules`), so the Drive's field
  «Bildprofil» changes nothing there.
- Deleted in the Drive: allowed as for any folder. Its pictures are gone, the read path falls through
  (§3.1), and the next upload makes the folder again.

**The default image type, and how a project overrides only the size (Key Rule 2).** The framework
ships NO `imageProfilesConfig` and NO `folderTypesConfig` today: both are project files found through
the override tree, and a missing file means «none» (`ImageProfileRegistry.php:71`,
`FolderTypeRegistry.php:41`). A shipped default file would be replaced as a whole by the first project
that has its own. Framework defaults for image output live in two other places today: constants in
code (the `admin` profile, `ImageProfileRegistry.php:48`) and a `dmsConfig` key with a code fallback
for a project that overrides the file without it (`imageTypeDefaults`, `ImageTypeDefaults.php:28`).
The preview type follows both:

- **Built in code**, in `ImageProfileRegistry::fromConfig()`, under the ident of the `seo` partition:
  name `preview`, `label` «Vorschaubild», `format` `jpg`, `quality` `['jpg' => 80]`, one size
  `og` = `['w' => 1200, 'h' => 630]`. All of it is expressible by an image type today: `jpg` is a
  format (`ImageOutputSettings.php:26`), a type records its own quality deviation and a label, and a
  size with `h` is cropped to the type's aspect (`ImageProfile.php`, `imageTypeFromConfig()`). A
  project that defines `preview` in that partition itself gets an exception naming the key below.
- **The size is the one thing a project sets:** `dmsConfig['previewImageSize'] => ['w' => 1200,
  'h' => 630]`. Absent key = 1200 × 630 from a constant (a project that overrides `dmsConfig` without
  the key). Taken strictly, as `imageTypeDefaults` is: both keys, positive integers, nothing else.
  The name announces what it is about; no other place repeats the numbers.
- **Settled by the plan, owner's look owed:** quality 80 (the installation's JPG base of 60 is «the
  weight compromise for large images», `ImageTypeDefaults.php:23-28`; a 1200-wide picture with text
  in it needs more). Changing the size later leaves stored pictures «Fassungen fehlen» until
  `bin/dms-rebuild-variants.php` has run, as for every image type; until then they are not served
  (§3.5) and the order falls through.

### 3.4 The screen

One field and one text input in the existing window (`module-backend/res/view/templates/Content/
MetaDataController/edit.tpl.php`), between «Beschreibung» and «Theme-Color», only when a store is
declared:

```php
<?= $this->partial('partials/mediaField', [
    'name'  => 'image_id',
    'value' => $meta->getImageId(),
    'place' => 'seo-preview',
    'label' => 'Vorschaubild',
    'error' => $validator->hasFieldError('image_id') ? $validator->getFieldError('image_id') : '',
], 'Z77\\Module\\Dms') ?>
```

then «Bildbeschreibung» (`name="image_alt"`, a text input, the existing field markup). Labels only,
no hint line (backend-screen.md §5, owner 2026-11-17).

`MetaDataController::edit()` (`:197`):

- captures `$storedImageId` and `$storedImageAlt` before `mapFromArray()` (`:217`), beside the
  identity it already captures (`:214`);
- with no store declared, forces both back after hydration: a crafted body cannot store an id that
  nothing will ever judge;
- hands the store and `$storedImageId` to the validator;
- adds to the fetched window, as `ContentController::loadMediaField()` does, the command
  `load-script` for `documents/media-field` with `init: 'dms-media-field'` and the popup body as
  scope. The window is fetched (`data-fetch-get`), so `addJs()` would not reach it.

The id travels in the hidden input of the partial inside the existing `data-fetch-post` form; no new
action, no new route, no JavaScript of the metadata screen. `media-field.js` is not changed (the
link's address is built by the partial on the server).

**Help** (`edit.help.tpl.php`, a section per field, ADR-048): the intro sentence names the preview
picture; two sections.

- `data-help-field="image_id"` — «Vorschaubild»: the picture shown when a link to this page is
  shared (messengers, social networks). «Auswählen …» opens the folder of all preview pictures:
  upload one or take a copy from the Drive; it is cut to 1200 × 630 (JPG). Freiwillig. Without one
  the page shows the preview picture of the start page, and without that the one of the
  installation.
- `data-help-field="image_alt"` — «Bildbeschreibung»: what the picture shows, in one short sentence,
  for people who cannot see it. Freiwillig; leer = the description stored with the picture in the
  Drive.

The builder writes them in the help's German and takes the numbers from the type, not from the text,
where the help has a context (it has none today: then the sentence says «auf das Format der
Vorschaubilder zugeschnitten» without numbers, so a project's other size does not make it wrong).

**The list: nothing new.** The status cell stays `✓ vorhanden · <title>`
(`MetaDataController::metaStatus()`, `:317`). Settled by the plan, owner's look owed: a mark «Bild»
would need a judgement per row (is the stored id still served?) and a second text in a cell that one
in-place answer updates (`pageRowUpdate()`, `:330`); the window shows the thumbnail.

**backend-screen.md's checklist, item by item:** 1 drawing — see below · 2 navigation seed — none,
no new entry · 3 action cell — unchanged (the list has none; the window saves with `modalActions`) ·
4 toolbar — unchanged · 5 lists — unchanged · 6 selection bar — none · 7 forms — save stays in the
window's action row; the form is a `data-fetch-post` form as before; the builder checks that a
chosen picture marks the form changed (`set-value` fires `change`, documents.md rule on the picker's
answer) · 8 help — two field sections (above) · 9 shared controls — `partials/mediaField` and the
picker as an ADR-047 window, no own control, no own busy look · 10 docs — `css-backend.md` has no new
row (no action cell changes); `metadata.md` updated in stage 4.

**Is a board required?** The plan's reading: no. The rule («a board on the developer canvas before
building», CLAUDE.md Key Rule 8; checklist item 1) is written for a new area or screen: its regions,
action cell, toolbar and lists are what a board settles. This change adds one field of an existing
control kind, drawn by an existing partial, to an existing window, and the picker it opens is the
accepted board «Picker with a slot» unchanged. Nothing here invents a control or a look. The owner's
look is owed on the built window (check list §7). If the owner wants to see it first, the board delta
is: the window «Metadaten bearbeiten» as it is today, with, below «Beschreibung», the media field
(label «Vorschaubild», the empty frame, «Auswählen …», «Entfernen») and the input
«Bildbeschreibung»; beside it the same field holding a picture (thumbnail, name); and the picker
window titled «Vorschaubild auswählen» with the folder line «SEO › vorschaubilder», the type line
«Vorschaubild 1200 × 630», the tabs «Hochladen» and «Aus dem Drive» and the switch «Bilder einzeln
anpassen» — copied from the existing picker board, not redrawn.

### 3.5 The read path and the head

**ONE place:** `kernel/core/src/Libraries/Seo/PagePreview.php`, built in
`AbstractBaseController::html()` beside `$site` (`kernel/core/src/Controller/
AbstractBaseController.php:207`) and resolved on the FIRST read, like `SeoLinks` (`:203`): a backend
page, a fetched fragment and a layout that prints no preview never pay for it.

The order, first hit wins:

| # | Source | Detail |
|---|---|---|
| 1 | **The page** | the controller's context key `previewImage` (below) |
| 2 | **The page's metadata entry** | `$metaData->getImageId()` of the request language; if that record has no served picture and the request language is not the default one, the record of the default language (`DI::getI18n()->getDefaultLanguage()`) |
| 3 | **The start page's entry** | the same two lookups for the start page's navigation entry (§3.6); skipped when the current page IS the start page |
| 4 | **The config** | `$site->imageUrl`, `imageWidth`, `imageHeight`, `imageAlt` — as today |

Steps 2 and 3 exist only with a declared store (§3.2). «Has a served picture» means
`PreviewImages::image($id) !== null`: a stored id that names nothing servable is passed over, never
printed.

**Which language (settled by the plan, owner's look owed).** The PICTURE may come from the default
language's record: it is the same page and a picture is rarely language-bound, and without this an
editor would have to choose every picture once per language. The ALT never crosses a language (the
rule of `SiteIdentity::perLanguage()`, «no guessing»): `imageAlt` of a record is used only when that
record is of the request language; otherwise the document's own text for the request language (the
DMS answers with its usual fallback, `DocumentService::localizeMap()`, `:1076`); otherwise the tag is
left out.

**How a page passes its own picture.** Today nothing can: `head/social` reads `$metaData`, `$site`
and `$seo` only, so no project passes a picture yet and nothing has to be kept. New: a controller
puts into its `html()` context

```php
'previewImage' => ['url' => '/media/…/haus.jpg', 'width' => 1200, 'height' => 630, 'alt' => '…'],
```

`url` site-relative or absolute; `width`, `height`, `alt` optional. A project builds it from what it
already has, e.g. from `mediaSrcset($id)` (`src`, `width`, `height`, `alt`). An empty or missing
`url` is «no picture of its own». The kernel takes an array, no document id, so step 1 needs no DMS
and no second method on the interface. What format the page hands over is the page's business (a
WebP tile is the project's risk; the handbook says so).

`html()` puts the resolver under the reserved key **`preview`** (`$preview->image()` answers a
`PreviewImage` value object `url`, `width`, `height`, `alt`, or null). `preview` joins the list of
keys `html()` overwrites (metadata.md, «Footgun»); `previewImage` is an input key and stays the
controller's.

**The tags** (`head/social.tpl.php`, lines 34-55 today), from `$preview->image()` alone:

- `og:image` — the address, absolute: a site-relative one gets `Request::getBaseUrl()` in front, the
  configured origin, never the Host header (SEC-005; what `SiteIdentity::fromConfig()` does, `:57`).
  An installation whose canonical origin is `https://…` prints `https://…`.
- `og:image:width`, `og:image:height` — the REAL size of the served file (a source smaller than
  1200 × 630 is never enlarged, so its row may be smaller); left out when unknown.
- `og:image:alt` — left out when empty.
- `twitter:card` — `summary_large_image` with a picture, `summary` without (unchanged rule),
  `twitter:image` — the same address.
- **JSON-LD `primaryImageOfPage`: not added.** `head/structured-data` prints exactly the object the
  editor typed (`application_ld`), of a type the framework does not know; writing a property into it
  would invent content in someone's structured data, and the property is defined for `WebPage` only.
  An editor who wants it types it.

Every value goes through `e()`; the address is never built from a request.

**What is served for a picture that is not a clean preview picture.** `Seo\PreviewImages::image()`
(module-dms) answers only for a document that (a) exists and is not in the trash, (b) is an image
delivered publicly (`DocumentService::isPubliclyDelivered()`, `:1251`), (c) lies in the preview
folder, (d) carries the folder's type with all of its sizes — then the largest size, its address
(`publicUrl()`, with the `?v=` token) and its measured width and height, the candidates rule of
`MediaSrcset::typeCandidates()` (`module-dms/src/Images/MediaSrcset.php:142`). Everything else is
null and the order goes on:

| State | Served |
|---|---|
| Deleted, protected, sealed, inactive chain, a format without a public copy | nothing of its own → next source |
| Moved out of the folder | nothing of its own → next source (its sizes there are another type's, or none) |
| «Fassungen fehlen» / «Typ passt nicht zum Ordner» (moved in, size changed, computation failed) | nothing of its own → next source, until «Neu rechnen» or the rebuild |
| «Alter Stand» (kept stock) | cannot arise by this plan (only `ContentAreas::adopt()` sets the mark); if a project's script puts one there: nothing of its own, and the click in the picker computes it (`pickKept()`) |
| A passed-through file, a film | not in this folder (the list has one image type); refused on every byte path |

Never the original instead of a missing size, never an address `/media` would answer with 404 or a
login.

**Cost per request.** Step 2 uses the `$metaData` that `html()` already has. What steps 2 and 3
resolve (navigation entry, language, layout module → `PreviewImage` or «none») is cached in the
`DataCache` like `findMetaData()` (`kernel/core/src/Services/NavigationService.php:549`), persisted,
with a stored «none» (a miss is an answer too; `findMetaData()` caches hits only). Cleared by every
write of `MetaData`, `Document`, `Folder` and of a navigation entry (all `invalidatesCache`). A page
out of the PageCache costs nothing; a cold render costs at most four record lookups and two document
lookups once.

### 3.6 «Start page»

No name is hard-coded. The start page of a public environment is the page `/<module>` routes to (and
`/` for the default module): the router's own cascade (routing.md, «per-group defaultController»,
«per-controller defaultAction»), read from `ModuleManager`
(`kernel/core/src/Services/ModuleManager.php:61-122`):

```
module     = LayoutManager::getLayoutModule()      // the environment whose head is printed, as for $site
group      = getDefaultGroup(module)
controller = getGroupDefaultController(module, group)
action     = getDefaultActionForController(module, group, controller) ?? getDefaultAction(module)
```

`NavigationService::findStartPage(string $module): ?Navigation` (new, next to `findByPath()`, `:295`)
answers the first non-ref entry with that 4-tuple, the matching rule of `resolveCurrent()` (`:245`).
A module without a `defaultGroup` (`getDefaultGroup()` throws, ROUTE-GROUP-001), or a start page
without a navigation entry, answers null: step 3 is skipped. The builder checks the controller key's
spelling against `Navigation::getController()` with `Naming`, not with string functions.

It is the layout module, not the requested one, so a form of another module in the website's layout
(LAYOUT-MODULE-001) gets the website's start page picture, as it gets the website's `$site`.

### 3.7 Security

| Point | How |
|---|---|
| The save check is the server's | `MetaDataValidator::validateImageId()` → `PreviewImages::refusal()` → `MediaField::refusal($id, ['slot' => <folder id, found find-only>, 'accept' => 'image', 'public' => true])` (`MediaField.php:146`): exists and readable for the session (one answer for both), in the preview folder, a type of its list, delivered publicly. No folder yet = nothing can lie there = refused. The picker's checks are the convenience (Rule 7) |
| No address from the client | the record stores an id; the address is built by `DocumentService::publicUrl()` at render. `image_alt` is text, cleaned, escaped |
| No folder from the client | the picker carries `place=seo-preview`; `slot`, `root`, `folder`, `area` are not read beside it (§3.3) |
| A GET changes no state | the window (`edit`, `add`) and the picker's GET make no folder and no partition: `find()` / `look()` only |
| Input through `Request` | `DI::getRequest()->getJsonBody()` in `edit()` as today; the picker's `pickState()` as today |
| Output escaped | `e()` on every tag value; JSON-LD untouched |
| Rights | the picker's actions are EDITOR, the partition's grant is ADMIN `manage`: the role of the metadata screen (§3.3) |
| CSRF | unchanged: `#[Csrf]` on `addAction`, the entity token on edit; the picker's POSTs carry `#[Csrf]` |
| No state without a store | with no store the stored id and alt are forced back (§3.4) |
| A forged start page | not reachable: the start page comes from the module config, the layout module from the controller's layout config |

---

## 4. A critical look — where the plan hurts

- **One picture, many pages, one delete.** The common folder (D2) means a picture can serve ten
  pages, and nothing tells the person who deletes it. The read path stays safe; the pages silently
  show the start page's picture. §8 names the remedy.
- **A project that overrides `dmsConfig` as a whole** gets nothing until it adds one line (§3.2).
- **The alt of a reused picture** is per record; the same picture on two pages may be described
  twice. That is why the document's own text is the fallback.
- **The picker generalisation touches the content editor's way in** (`pickState()`, `pickArea()`,
  `ContentAreas`). It is the price of one mechanism instead of two; the harnesses `dms-media-picker`
  (M) and `content-area-folder` prove the content side unchanged.

---

## 5. Stages

Every stage: ask the owner before each test run (which harnesses, why, how long); commit with the
manual check list of §7. One git worktree per builder with its own `composer install`. Stages 1 and 2
touch the kernel or widely used files: name the harnesses, never `--changed` (TEST-RUN-001).
Durations are the last recorded ones (testing.md `## timings`, content-area-folder-bauplan §5); where
none is recorded the plan says «seconds, unmeasured».

| Stage | Deliverable | Files it owns | Depends on | Harnesses (reason, duration) | Not provable without a browser |
|---|---|---|---|---|---|
| **1** | **The folder, its type, the picker's way in** (§3.3) | new `module-dms/src/Places/FixedPlaces.php`, `FixedFolder.php`, `PlaceFamilies.php`, `Seo/PreviewFolder.php`; `Content/ContentAreas.php`; `Images/ImageProfileRegistry.php`; `Types/FolderTypeRegistry.php`; `Services/DocumentService.php` (the guard closure only); `Ui/MediaSlotTrait.php` (`pickArea()`, `pickMakeFolder()`); `Ui/MediaPickerTrait.php` (`pickState()`, `pickKeep()`); `partials/mediaField.tpl.php`; `App/Config/dmsConfig.inc.php` (`previewImageSize`) | — | new `meta-preview-folder` (register in `dms`; offline, seconds): the constants, made once and by a POST only, found by slug, the guard on rename and move, the built-in type and list, the two reserved names throw, `previewImageSize` strict, an unknown `place` refused, a folder id beside `place` not read · `dms-media-picker` (the picker's state, section M the content way in; 22 s) · `content-area-folder` (`ContentAreas` after the extraction; seconds) · `dms-folder-types`, `dms-image-types` (the two registries; seconds, unmeasured) · `content-media-editor` (4 s) and `module-newsletter` (80 s): the other users of `partials/mediaField` · `backend-access` (< 1 s) · `state-changing-get` (the GET makes nothing; seconds) | the picker window on the new folder: the type line, both tabs, the crop dialog, that it closes after the choice |
| **2** | **The entity and the read path** (§3.1, §3.5, §3.6), against the interface, with no DMS | `kernel/shared/src/Entities/MetaData.php`, `Validators/MetaDataValidator.php`; new `kernel/core/src/Libraries/Seo/PreviewImages.php`, `PagePreview.php`, `PreviewImage.php`; `Services/NavigationService.php` (`findStartPage()`); `Controller/AbstractBaseController.php` (`html()`); `module-frontend/res/view/templates/partials/head/social.tpl.php` | — | new `meta-preview-image` (register in `kernel`; offline with a fake store, seconds): old record reads null, clean and validate, unchanged id not judged, the order of the four sources, both languages, alt never crosses, a dead id passed over, no store = today's head byte for byte, absolute address from the configured origin, the start page from the module config, cached «none» · `site-identity` (the config fallback; < 1 s) · `layout-module` (metadata and head of a page in another layout, section F; seconds) · `frontend-starter-pages` (the starter's head; seconds) · `page-cache` (a write clears; seconds). The whole `kernel` group ran in 11 s wall with `js` | what a platform's link preview really shows |
| **3** | **The join: the store and the screen** (§3.2, §3.4) | new `module-dms/src/Seo/PreviewImages.php`; `dmsConfig.inc.php` (`seoPreviewImages`); `module-backend/src/Ui/Controllers/Content/MetaDataController.php`, `res/view/templates/Content/MetaDataController/edit.tpl.php`, `edit.help.tpl.php` | 1, 2 | `meta-preview-image` (new sections with the real store: in the folder, public, the type; a picture of another folder, a protected one, one without sizes refused on save and passed over on read) · `meta-preview-folder` · `dms-media-picker` (22 s) · `backend-access` (< 1 s) · `layout-module` (the metadata list, section F) | the field in the window, the thumbnail after the choice, the red frame on a refusal, «Entfernen», the help section that opens at the field |
| **4** | **Docs** | `metadata.md` (mental model, the rule on preview pictures in line 60, the reserved key `preview`, file map), `navigation.md` (`findStartPage()`, the template contract), `documents.md` (the rule «a fixed place» in `## rules`, the pointer resolved), `dms-images.md` (a section «Preview pictures», `previewImageSize`, the upgrade notes of §6), the class comment of `SiteIdentity` (`image` = the last fallback), an ADR-016 addendum (the built-in type and the second fixed place, PROPOSED), `CHANGELOG.md` | 3 | groups `kernel` (16 harnesses, seconds), `content` (8, seconds) and `dms` (30, minutes side by side) ONCE on the joined tree; `npm run docs:check` | the list of §7 on a real installation |

**Side by side:** 1 ‖ 2 (no shared file; stage 2 needs the interface only). Then 3. Then 4.

**What no stage may do:** give the folder a config key or read it from a request; add a second
picker or a second «folder by rule» beside `FixedPlaces`; let the kernel or module-frontend name a
class of module-dms; print an address the read path has not judged; start a test run without the
owner's answer.

---

## 6. What a project has to do (upgrade notes)

1. **Nothing, by default.** After the update the window «Metadaten bearbeiten» has the fields
   «Vorschaubild» and «Bildbeschreibung»; the partition «SEO» and its folder appear with the first
   upload. No setup step, no migration of `metadata.json`.
2. **`site.image` stays** and is the last fallback. A project may keep it, or remove it once the
   start page's entry has a picture.
3. **Another size:** `dmsConfig['previewImageSize'] => ['w' => …, 'h' => …]` in the project's
   `override/z77/module/dms/src/App/Config/dmsConfig.inc.php`. Pictures stored before follow with
   `bin/dms-rebuild-variants.php`; until then they are served in the size they have.
4. **A project that overrides `dmsConfig.inc.php` as a whole** adds
   `'seoPreviewImages' => \Z77\Module\Dms\Seo\PreviewImages::class`. Without it: no field, the config
   picture as before.
5. **A project that lets editors edit metadata** (its own `controllerRole`) grants the role `write`
   on the partition «SEO» (in the Drive, or `dmsPartitionGrants`).
6. **A project that overrides `head/social`** keeps working unchanged and keeps printing
   `$site->image*` — the config picture only. To show the page's picture it prints from
   `$pagePreview->image()` (`url`, `width`, `height`, `alt`; null = no tag) instead; the shipped partial
   is the template. It must not resolve a document itself.
7. **A detail page without a navigation entry** passes `'previewImage' => ['url' => …, 'width' => …,
   'height' => …, 'alt' => …]` to `html()`. It takes precedence over everything else.
8. **Names that are now taken** in the partition of the module key `seo`: the image type `preview`
   and the folder path `vorschaubilder` in `imageProfilesConfig` / `folderTypesConfig` throw at load.
9. **A controller that used the context key `pagePreview`** for something of its own renames it
   (`html()` overwrites it).

---

## 7. Manual check list for the owner

| What | Where to click | What to expect |
|---|---|---|
| The window creates nothing | Webseiten › Metadaten › a page › «Bearbeiten», close; then the Drive | No partition «SEO», no folder appeared |
| The field | The same window | Below «Beschreibung»: «Vorschaubild» with an empty frame, «Auswählen …», «Entfernen»; then «Bildbeschreibung» |
| The fixed target | «Auswählen …» | The window «Vorschaubild auswählen»: no folder tree, the line «Vorschaubild 1200 × 630», the tabs «Hochladen» and «Aus dem Drive», the switch «Bilder einzeln anpassen». The Drive still shows no «SEO» |
| Upload | Drop a JPEG or PNG, at least 1200 × 630 | Stored, the picker closes, the field shows the thumbnail. The Drive shows `SEO › vorschaubilder` with the picture |
| With the crop | Switch on, drop a picture | «Bild anpassen» with the 1200 × 630 frame; after «Übernehmen» the picker closes |
| From the Drive | «Aus dem Drive», a picture, «Übernehmen» | A copy lies in `SEO › vorschaubilder`; the original where it was |
| Save and look | «Speichern»; the page's source on the website | `og:image` with `https://…/media/seo/vorschaubilder/….jpg`, `og:image:width` 1200, `og:image:height` 630, `og:image:alt`, `twitter:card` `summary_large_image`, `twitter:image` |
| The start page as the standard | A picture on the start page's entry only; the source of another page, and of a detail page | Both show the start page's picture |
| The config as the last one | «Entfernen» on the start page's entry, save | Every page shows the picture of `site.image` again, or no image tag where the project has none |
| A second language | Editing language FR, a page with a picture in DE only | The FR page shows the DE picture; its alt is not the German one |
| A deleted picture | Delete the picture in the Drive; reload the page | The page shows the start page's picture, no broken address; the window shows the field's «missing» state |
| A fixed name | Drive › `SEO › vorschaubilder` › «Umbenennen» | Refused: «Dieser Ordner gehört zu den Vorschaubildern der Metadaten. …» |
| A wrong file | Drop a PDF or an MP4 into the picker | Refused with the folder's sentence |
| As an editor | The picker's address opened by hand | «Ablageort nicht gefunden.», nothing listed, no upload |
| Without module-dms | An installation without it | The window as before, the head as before |

Invisible, with the harnesses: the save's judgement of a forged id, the forged requests to the way in
(`slot`, `folder`, `place`), the order of the sources, the cache after a write, the GET that makes
nothing.

---

## 8. Later — not in this plan

- A line in the Drive «used by the metadata of …» before a delete, and a health line for stored ids
  that are no longer served (the sibling of the owed list in CONTENT-AREA-FOLDER-001 stage 5).
- A mark «Bild» in the metadata list.
- `og:image` for a content page from its first picture, when it has no entry of its own.
- `primaryImageOfPage` once the JSON-LD editor is schema-aware (metadata.md `## pending`).

---

## 9. Questions for the owner

None. The points the plan settled and the owner may overrule at his look: the Drive names «SEO» and
`vorschaubilder` (§3.3), JPG quality 80 (§3.3), the picture of the default language's record for a
language without one (§3.5), no mark in the list and no board before building (§3.4), the one line
in an overridden `dmsConfig` (§3.2), ADMIN as the only role with a grant (§3.3).

---

## 10. As built (2027-01-02)

Built as planned, except:

| Plan | Built | Why |
|---|---|---|
| The resolver stands under the context key `preview` (§3.5) | `pagePreview` | Controllers of the creditor, debtor, financial, newsletter and DMS modules pass a `preview` of their own; `html()` would have overwritten it and broken those screens |
| `PreviewImages::image(int)`, alt with the DMS's usual language fallback (§3.2, §3.5) | `image(int, string $language)`; the alt strictly in that language | The plan also says the text never crosses a language; the usual fallback does |
| A changed size leaves stored pictures unserved until the rebuild (§3.3, §3.5) | They are served in the size they have, with its real width and height | The stored row exists; nothing in it says it belongs to an older size. An old preview is better than none |
| The save asks `MediaField::refusal()` alone (§3.7) | After it, whether the picture can be shown at all | That gate lets through a picture whose size is missing or that is kept stock; the page would have shown nothing |
| «No store» is forced back in the controller; the help is static (§3.4) | The same; the help gets one flag and leaves the two sections out without a store | It would have explained fields that are not there |
| `FolderTypeRegistry` reads the image config only with a project list | It always reads it | The built-in list needs its type. One check of `tests/dms-folder-types.php` was changed to that |
| — | The built-in type does not count for `ImageProfileRegistry::hasImageType()` | Otherwise every installation would get the health line `dms.imaging` without having configured anything |
| — | `DocumentService::moduleTargetKey()` is static and reads the config itself | The registries need the partition's name without building a service |
| — | A new partition whose name is its key in other capitals takes the key as its slug | «SEO» became `s-e-o`; the planned address is `/media/seo/…` |
| The importer leaves the two fields out, if it can (§3.1) | It cannot; a sentence in the import's help | `ImportDescriptor` takes every property |

Harnesses: `tests/meta-preview-folder.php` (group `dms`), `tests/meta-preview-image.php` (group `kernel`). 33 conditions were
each taken out of the code once; the matching check turned red every time.
