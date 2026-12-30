# Bauplan — the folder of a content area (a block's media field has a fixed target)

**Status:** building was approved by the owner 2026-12-30; the questions of §8 are answered there (Q2 stays
open, stage 6 is not built). What is built stands in §10. Recorded in
[`content.md`](../topics/content.md) → `## known issues` → CONTENT-AREA-FOLDER-001 and
[`documents.md`](../topics/documents.md) → `## pending`.
**Extends** (does not overturn): [`folder-key-bauplan.md`](folder-key-bauplan.md) («the folder is the
key»), [ADR-044](../02-decisions/adr-044-content-blueprints.md) (blueprints),
[ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md) addendum 2026-12-29.
**Read in the code for this plan** (main at `e279c02d`): `partials/blockEditor`, `partials/mediaField`,
`content/editor.js`, `documents/media-field.js`, `ContentController` (`edit()`, `slotAction()`),
`ContentValidator`, `BlockSchemaValidator`, `DocumentReferences`, `ContentExtensions`, `Blueprint`,
`Content\ContentDocuments`, `Ui\MediaField`, `Ui\MediaPickerTrait`, `Ui\MediaSlotTrait`,
`Ui\MediaSources`, `UploadService::copyFrom()`, `DocumentService` (`move()`, `recomputeImage()`,
`needsImageRecompute()`, `publicUrl()`, `forModule()`), `SaveService` (`moveRefusal()`,
`rebuildVariants()`), `Types\FolderRules` / `FolderRule`, `FolderService`, `ModuleDrive`, `Authz`,
`helpers.php`, `dmsConfig`, `backendConfig`, the newsletter's use of the block editor.
Paths below are relative to `packages/`.

---

## 0. The defect

In the backend's content form (Webseiten › Inhalte) and in the website's page editor, a block's image
field opens the media picker at the ROOT of the content partition, with the folder tree:
`kernel/shared/res/view/templates/partials/blockEditor.tpl.php:124-138` asks
`ContentDocuments::pickerRoot()` once (`:126`) and hands every `document` field `root` (`:131`), never
`slot`. In that picker mode the folder a person clicks in the tree is the upload target
(`module-dms/src/Ui/MediaPickerTrait.php:145-156`), so the type a picture gets depends on where the
person happens to stand. The owner: the target is fixed by what is being edited; another folder is only
a way to FIND an existing picture and take a copy of it.

---

## 1. The owner's decisions (2026-12-30, confirmed step by step against a real project) — binding

1. **A designed page is created by the developer in code:** `contentBlueprints` (slug ⇒ ordered slots
   `{key, type, label}`). Slug and slot key are fixed names; the client fills the slots, never
   restructures.
2. **THE RULE, fixed, no exception:** the folder of a media field is
   `<content partition>/<page slug>/<slot key>` (`inhalte/home/slider`, `inhalte/home/teasers`,
   `inhalte/shop/items`). The owner: «es muss eine regel geben die definiert wie die namensgebung der
   pfade aufgebaut wird, diese regel muss fix sein ansonsten kann ein parameter in irgend ein pfad
   schreiben». No `folder` key at the field, no placeholder, no project class, no config mapping. The
   server builds the path from the blueprint only; what comes from the browser (slug, slot) is checked
   against the blueprint.
3. **The content form and the page editor hand the picker the fixed target per area:** the picker's
   existing `slot` mode with the tabs «In diesem Ordner» and «Aus dem Drive». No folder tree that moves
   the target. The picker itself should need no new mode.
4. **The framework creates the folder itself, with the first file that goes into an area,** not when the
   form is merely opened (first written as «at the first «Auswählen …»»; corrected 2026-12-30: that click is
   a GET, and a GET changes nothing, §10, stage 2). It inherits from the content partition (public delivery, editors may write). No
   project script creates folders.
5. **An area WITHOUT an entry in `folderTypesConfig`:** the target is still fixed; files are stored as
   in a plain folder without a list (a picture with the standard sizes, a PDF unchanged); what the
   field takes is decided by the field's `accept`. The picker MUST NOT refuse to open. As soon as the
   developer writes an entry, its types hold for new pictures.
6. **No lasting exception for old stock in the framework:** a project that takes over an existing site
   migrates with its own script so that every picture a block references lies in the folder of its
   area. The framework ships no migration command.
7. **Existing pictures stay as they are** («alle bilder auf der jetzigen seite sollen bleiben wie sie
   sind, erst bei auswahl mit dem picker soll die neue berechnung durchgeführt werden»; on the
   migration: «bilder bleiben wie sie sind, es hat ja nur mit dem pfad zu tun»). A migration MOVES a
   document into the folder of its area WITHOUT recomputing it: it keeps its stored profile or type and
   its variants. The framework needs a server-side way for that (a PHP API for a project script, no
   button in the Drive).

**Where the code as it stands contradicts a decision** — said plainly, each is answered in §3:

| Decision | What the code says | Consequence |
|---|---|---|
| 3 «no new mode» | The `slot` mode cannot open without a list (`MediaSlotTrait.php:114-118`), its copy throws without one (`UploadService.php:229-230`), its source list is built from a list (`MediaSources.php:41`), and it does not read `accept` at all (`MediaPickerTrait.php:506`) | No new mode, but the `slot` mode gets a branch «folder without a list» and one new way in (§3 a, c, f). Decision 5 cannot be had for less |
| 4 «editors may write» | Editors get `write` only on a partition that `pickerRoot()` CREATED (`ContentDocuments.php:45-52`). An existing or remapped partition keeps what people set | The new folder inherits whatever the partition has. The framework switches nothing (§3 i) |
| 7 «only the path» | The path IS the public address: `/media/<partition slug>/<folder slugs>/<document slug>…` (`DocumentService.php:956`, `:2671-2700`) | Every migrated picture gets a new address (§3 d). True for the bytes, not for the addresses |
| 7 «without recompute» | `DocumentService::move($id, $folder, false)` exists (`:1544`), but it needs a signed-in person with `manage` (`:1546`), refuses what the target's list does not take (`:1569`), and leaves the picture WAITING: the Drive's bar, a later move of several, and the CLI rebuild recompute it. `recomputeWaitingImages => false` stops only the bar and the folder triggers (`DriveControllerTrait.php:358-364`, `dmsConfig.inc.php:75-82`) | «Stays as it is» needs a lasting mark on the document, read by every place that recomputes (§3 a, stage 4) |
| 6 against 7 | 6 wants no lasting exception, 7 needs a mark that lasts until a person chooses the picture | The mark is not an exception to the RULE (the picture lies in the right folder); it defers one computation. The owner should know it exists |
| 2 «slug and slot key» | A content slug may contain `_` and `/` (`kernel/persistence/src/Validation/EntityValidator.php:144-152`), a slot key is any non-empty string (`kernel/shared/src/Content/Blueprint.php:30-34`); a folder slug is `[a-z0-9][a-z0-9-]*` | The rule holds only for names that ARE folder slugs. Anything else is refused, never transformed (§3 f) |
| 2 `inhalte/…` | The config's first level is the partition's IDENT (`key ?? slug`, `module-dms/src/Types/FolderRules.php:168`) — for the content partition the key `content`, or what `moduleFolders` maps it to. `inhalte` is its slug, the first segment of the address | A developer writes `'content' => ['home/slider' => […]]`, and reads `/media/inhalte/home/slider/…` |

---

## 2. The model — an extension of «the folder is the key»

1. **An area** is one slot of one blueprint: `(page slug, slot key)`. Both are names the developer
   wrote in `contentBlueprints`.
2. **An area has exactly one folder:** below the content partition (module key `content`, remapped only
   through `dmsConfig['moduleFolders']`) the folder with the SLUG path `<page slug>/<slot key>`. Found
   by slug, never by name. Nothing else decides it: no field key, no block type, no language, no
   variant, no request value.
3. **Every `document` field of the area's block uses that folder** — a field of the block itself and a
   field in each row of its lists alike. A slider's rows share `home/slider`.
4. **What the folder takes is the folder-key rule, unchanged:** the entry for its path in
   `folderTypesConfig` (`'content' => ['home/slider' => ['slider-bild']]`, or a placeholder entry such
   as `'*/slider'`). No entry = a plain folder; then the field's `accept` decides.
5. **The folder is made by the framework, late:** with the first file (upload, «Übernehmen» of «Aus dem
   Drive», the first piece of a film), by a person who may write there. It carries no settings of its own; delivery and rights are the partition's.
6. **The picker is the `slot` picker:** «In diesem Ordner» (choose, upload) and «Aus dem Drive» (a
   copy into the area's folder). There is no tree.
7. **The save judges by area:** an id that the stored block of THIS area did not hold before must lie
   in the area's folder and fit it. An id it held before is not asked.
8. **A picture serves one area.** A second use is a copy (the picker's «Aus dem Drive»).
9. **Old stock is moved, not recomputed.** A project's script puts each referenced document into the
   folder of its area through one framework call. The document is marked «kept»; it is computed new
   when a person chooses it in the picker, adjusts it or replaces its file — not before.
10. **The area's folder keeps its name.** Nobody renames or moves it; an empty one may be deleted and
    comes back at the next «Auswählen …».

### 2.1 The real case, step by step

Page `home`, blueprint slots `slider` (a list of rows, each with an image) and `teasers` (rows with
image, video, poster). Config: `'content' => ['home/slider' => ['slider-bild'], 'home/teasers' =>
['teaser-bild', 'teaser-video']]`.

| Step | What happens | Where |
|---|---|---|
| The developer deploys the blueprint and the config | Nothing in the Drive | — |
| An editor opens Webseiten › Inhalte › «home» | The form renders. No folder is created. Each image field's «Auswählen …» names the area `home/slider` or `home/teasers`, no folder id | stage 3 |
| «+ Eintrag» in the slider | `editor.js` clones the row template (`module-backend/res/assets/js/content/editor.js:171-178`). The clone's field carries the same area; `media-field.js` gives it a fresh DOM id at its click (`:44-65`) | unchanged |
| «Auswählen …» in the new row | The server checks: `home` has a blueprint, `slider` is a slot of it, both are folder names, the person may write in the partition. It opens the slot window on the area and creates nothing | stages 1, 2 |
| A file is dropped | `home` and `home/slider` are created if missing. Stored in `inhalte/home/slider` as `slider-bild`; the one fresh file is chosen at once (as built) | unchanged |
| «Aus dem Drive» | The readable Drive's pictures that fit `slider-bild`; «Übernehmen» stores a copy in `home/slider`, «Bild anpassen» opens | unchanged |
| A row is moved up | No request. At the save the set of ids of the area is the same: nothing is asked | stage 3 |
| «Speichern» | The new row's id is new for the area: it must lie in `home/slider`, be a picture, have a type of the list and be delivered publicly | stage 3 |
| `teasers`, the image field | Same window on `home/teasers`; the field's `accept: image` shows and takes pictures only | stage 2 |
| `teasers`, the video field | Same folder; the field's `accept: video` shows and takes films only; an MP4 opens «Video zuordnen» | stage 2 |
| The website's pencil on the slider | `slotAction` renders the same form for the one slot; same area, same window, inside the frame | stage 3 |

---

## 3. The questions, answered from the code

### a. What the save check means, and what «erst bei Auswahl» means

**Today.** `MediaField::refusal($id, ['slot' => …])` checks: readable, lies in the folder, has one of
the list's types, delivered publicly (`module-dms/src/Ui/MediaField.php:144-170`; the type at
`:156-158`, `:173-176`). A folder without a list fails the type check («Kein Typ dieses Ordners»). The
slot picker disables a tile for the same reason (`MediaPickerTrait.php:419-439`).

**A migrated picture** (decision 7) lies in the right folder with an old profile. Three situations:

| Situation | Asked at the save? | Result |
|---|---|---|
| It stays where it is stored (same area) | No — an id the area held before is not asked (b) | Stays stored, untouched |
| Its row is moved, or it goes from one row to another of the same area | No — same set of ids | Stays, untouched |
| A person clicks it under «In diesem Ordner» | The CLICK computes it (below); the save then finds a type of the list | Chosen, computed new |
| A crafted post names it for an area that did not hold it | Yes | Refused: no type of the list. The picker is the way. **As built: accepted in the folder of its own area** (§10, stage 4) |

**So the check is:** «lies in the folder of its area» AND «is of the field's `accept` kind» AND
«delivered publicly» AND, **only where the folder has a list,** «has one of its types». Without a list
the last condition falls away (decision 5).

**«Erst bei Auswahl mit dem Picker»**, concretely. In the slot window a picture of the folder that
does not follow the folder's list — a kept one, or one that lay there before the developer wrote the
entry — is shown choosable with the note «Alter Stand: wird beim Wählen neu berechnet» instead of
disabled. A click does, in this order:

1. the picker's own choice action (`pickChoose()`, `MediaPickerTrait.php:208-251`) sees that the
   folder's rule gives the picture a type it does not have (`FolderRule::imageProfileFor()`,
   `module-dms/src/Types/FolderRule.php:38-51`; today's private `DocumentService::needsImageRecompute()`,
   `DocumentService.php:1808-1819`);
2. it recomputes that one document by the existing path — `SaveService::rebuildVariants()` under the
   computation lock, what `DocumentService::recomputeImage()` runs (`:1702-1718`) — centre crop, mark
   «Ausschnitt automatisch», the «kept» mark gone;
3. it answers like a fresh element: `dms-pick-fresh`, and `dms-adjust` when the person may adjust, so
   «Bild anpassen» opens over the picker (the path of a picture that is already in the slot,
   `MediaSlotTrait::pickExisting()`, `:296-313`).

A picture that cannot be given a type (too large for the memory limit, a transparent one into a JPG
type, a GIF) is not chosen; the row says why. A film is never recomputed (the server converts no
video): a kept film is chosen as it is while its type is in the list, else it is not choosable.

**Two things the owner must know:**

- **The computation happens at the click, not at the save.** The old variants go at that moment. If
  the picture is on the live page (it was the stored one), the live page shows the new crop at once,
  also when the person then closes the form without saving. (Q3.)
- **`recomputeImage()` needs `manage` on the document** (`:1704`). An editor has `write` on the
  partition and `manage` only on his own uploads; a migrated document belongs to nobody. The click
  therefore needs its own gate: `write` on the area's folder, the document in that folder — the rule
  the owner gave for supplementing a video on 2026-12-30 (`VideoTypeService::inSlot()`). (Q4.)

**The mark «kept».** A server-set field on the document (proposed: `Document::$kept`, a date; no
`#[Clean]`). Set by the migration call alone. While it stands:

| Reader | Today | With the mark |
|---|---|---|
| `DocumentService::needsImageRecompute()` (`:1808`) → the move's own recompute, `waitsForImages()` (`:1773`), the Drive's bar and «Neu rechnen» | recomputes | skips |
| `SaveService::rebuildVariants()` (`SaveService.php:745`) → `bin/dms-rebuild-variants.php` | recomputes | reports `kept`, writes nothing |
| `ImageMarks` / `VideoMarks` | «Typ passt nicht zum Ordner» | «Alter Stand» |
| the slot picker's tile, `MediaField::typeRefusal()` | disabled | choosable, with the note |

Removed by: the picker's choice (above), «Übernehmen» in «Bild anpassen», a replaced file.
`mediaSrcset()` / `mediaVideo()` are untouched: they read the document's record, never the folder
(folder-key plan §5.2), so a kept picture renders exactly as before the move. **Corrected by stage 4:** they
read the sizes of the type from the config of the PARTITION the document lies in; see §10, stage 4.

### b. A list field: is reordering a «changed id»?

**Today it is not, and nothing compares positions.** `BlockSchemaValidator::refusal()` asks the store
unless the id is in `$known` (`kernel/shared/src/Content/BlockSchemaValidator.php:393-396`); `$known`
is the SET of every id the whole stored document names (`documentIds()`, `:406-435`, built in
`ContentValidator::useDocuments()`, `kernel/shared/src/Validators/ContentValidator.php:56-60`).
`editor.js` moves rows in the DOM and writes the JSON again (`:221-231`); the server sees a list in
another order. `ContentDocuments::refusal()` only forwards (`ContentDocuments.php:36-39`). So a
reorder passes today.

**What changes:** the set becomes the set of the AREA. An id is asked unless the stored block of the
same slot key named it. Comparison: `ids(posted block of slot K) − ids(stored block of slot K)`; each
id of the difference is judged against the folder of `(slug, K)`. Reordering, removing a row, and
moving a picture between rows of one area give an empty difference. A picture taken from `slider` to
`teasers` is new for `teasers` and refused (it lies in the other folder) — by a crafted post only, the
picker never offers it there.

Where it is built: `ContentValidator::useDocuments()` keeps the ids per slot key;
`validateBlockFields()` already knows the slot of each block (`:186`) and hands the validator the area
and that slot's ids. `BlockSchemaValidator` stays ignorant of the DMS: it passes the area on in the
field descriptor (`$field + ['area' => …]`), the store resolves it.

### c. One area, several field kinds (image, video, poster)

- **One folder, one list.** `home/teasers` needs image AND video types in its list
  (`['teaser-bild', 'teaser-video']`). The list rule sorts each file: a picture into an image type, an
  MP4 into a video type.
- **The fields are told apart by `accept`, which the slot mode must start to read.** Today `accept`
  is dropped as soon as there is a slot (`MediaPickerTrait.php:506`), and it knows only `''` and
  `image` (`MediaField.php:27-30`; CONTENT-SCHEMA-002 point 2). With one folder for three fields the
  image field would offer the films and the video field the pictures. So: in the slot mode `accept`
  filters ON TOP of the list (tiles, upload, the choice, the save check), and `video` joins the map
  (a display video; in a folder without a list any video). The folder-key plan listed this under
  «later» (§13); the rule makes it necessary now. (Q5.)
- **The poster.** A display video carries its own poster per file (video plan). A separate `poster`
  field is its own picture document; under the rule it lies in the same folder and gets one of the
  list's IMAGE types, chosen by its shape (`FolderTypeList::imageTypeFor()`). A field cannot ask for
  «the poster type»: if poster and teaser picture need different formats of the same shape, the
  server cannot tell them apart; the person switches «Bildtyp» in «Bild anpassen».
- **What a project changes in its block definition** (the blocks themselves stay): the video field
  gets `'accept' => 'video'`; the config lists the area with its image and video types; the `poster`
  field is dropped once the area's videos are display videos (the template reads the poster from
  `mediaVideo()`), and stays as a picture of the folder as long as they are not.
- **The limit:** all fields of one block share one list. An area whose video is a plain MP4 (no sizes)
  beside typed pictures cannot be described today — the open question on a pass-through type (§8 Q2).

### d. Does the public address change when a document moves?

**Yes.** `publicUrl()` builds `/media/<folder slug path>/<document slug>[.<variant>].<ext>?v=<token>`
(`DocumentService.php:901-957`); the folder path is every folder slug from the partition down
(`:2671-2700`). A move also gives the document a new slug when the name is taken in the target, in a
folder with a list regardless of the extension (`:1578`, `:1650-1661`).

| Who reads the address | After a move |
|---|---|
| A page that renders by document id (`mediaSrcset($id)`, `mediaVideo($id)`, the media blocks) | Builds the new address at the next render. Nothing to do |
| The page cache | Emptied by the write: `Document` and `Folder` invalidate the cache (`module-dms/src/Entities/Document.php:33`, `Folder.php:28`) |
| The static copies under `public/media` | The old ones are removed before the move (`:1573`, `:2227-2241`); the new ones are filled at the first hit |
| A template that names a PATH (`mediaUrl('…')`, `mediaImage('…')`, `mediaSrcset('…/see.jpg')`) | Finds nothing: null. The project changes the path or switches to the id |
| A `/media/…` address typed into running text (a link target `media`, `kernel/shared/src/Content/InlineMarkdown.php:140`), a browser's cached HTML, a search engine, a foreign site | 404. There is no redirect from an old address |
| The `?v=` token | Unchanged while the bytes are (a kept picture keeps its tokens); the path before it changes |

A project's migration therefore also rewrites the `/media/…` addresses it finds in its content texts,
and decides whether it needs redirects for addresses that are linked from outside.

### e. Folders below the content partition that are no area

They stay allowed and untouched: `downloads` with PDFs is a plain folder, in the Drive as today. The
rule claims only the paths `<slug>` and `<slug>/<slot key>` of declared blueprints.

- **A name clash is the one trap:** a folder whose slug equals a page slug with a blueprint IS that
  page's folder from then on (found by slug). With `moduleFolders` mapping `content` onto a shared
  partition (`'content' => 'front'`) a page `projekte` would claim an existing `front/projekte`. The
  health check of stage 1 lists such clashes; the framework does not rename anything.
- **The link target `media`** has no picker: an inline link is typed as `[Text](/media/…)`, and
  «media» is the class of a typed address that starts with `/media/` (`InlineMarkdown.php:140`,
  `InlineProfile.php:25-28`). Nothing opens, nothing changes. See d. for what a move does to such an
  address.

### f. One function: «the folder of an area, created if missing»

New class **`Z77\Module\Dms\Content\ContentAreas`** (module-dms, beside `ContentDocuments`; `shared`
must not know the DMS). The path is built here and nowhere else:

```php
final class ContentAreas
{
    public static function create(): self;

    /** The folder of an area; the page's folder and the area's are created when missing. */
    public function folder(string $slug, string $slot): Folder;      // throws AreaRefused

    /** Find-only: null while nobody has stored anything there. What a save and a render ask. */
    public function find(string $slug, string $slot): ?Folder;

    /** Why a folder may not be renamed or moved: it is a page's or an area's folder; else null. */
    public function claims(Folder $folder): ?string;

    /** Migration: a stored document into the folder of its area, as it is (stage 4). */
    public function adopt(int $documentId, string $slug, string $slot): Document;
}
```

`folder()` and `find()` validate, in this order; each failure is an `AreaRefused` with a sentence for
the developer, never a silent fallback:

| Check | Why |
|---|---|
| `$slug` and `$slot` match `^[a-z0-9][a-z0-9-]{0,63}$` | The folder slug charset (`Folder.php:116-124`, folder-key plan §2.3). A content slug may hold `_` or `/`, a slot key anything — such a name is REFUSED («Slot `imageText` of blueprint `home` is no folder name»), not transformed: a transformation would be a second naming rule |
| `ContentExtensions::assemble()->blueprint($slug)` exists | The page is declared in code |
| `->slot($slot)` is a slot of it | The area is declared in code |

Then the partition through `DocumentService::forModule('content', 'Inhalte')` (the one resolution,
`DocumentService.php:333-357`), and below it the two folders **by slug**. This needs one new method,
`ModuleDrive::folderAt(string ...$slugs)`: today's `ModuleDrive::folder()` matches by NAME and derives
the slug with a counter (`ModuleDrive.php:159-171`, `:386-403`), so a folder named «Slider» beside an
existing `slider` would become `slider-2` and fall out of the rule. `folderAt()` finds a child by its
slug, creates a missing one with name = slug = the key, and after the write resolves again and takes
the smallest id (two clicks at once, the pattern of `rootFolder()`, `DocumentService.php:318-321`).

Who calls it:

| Caller | Call |
|---|---|
| the picker's window (every GET) | `look()` — makes nothing (corrected 2026-12-30, §10) |
| the picker's POSTs that store something | `open()` — `folder()` after the right check of §3 i |
| the save check (`ContentDocuments::refusal()`) | `find()` — a save creates nothing |
| the rename / move guard | `claims()` |
| a project's importer or migration | `folder()` / `adopt()` — the same path, built in the same place |

**The health check** (`ProjectHealth`, beside `dms.imaging`): every blueprint slot whose block type has
a `document` field and whose slug or key is no folder name; every folder of the content partition
that a page claims by slug although people made it for something else is NOT detectable (a folder has
no purpose field) — the check lists the claimed folders so a developer reads them once.

### g. Documents without a blueprint, and other users of the block editor

| Host | Today | Proposed |
|---|---|---|
| A content document WITH a blueprint | root + tree | the area `<slug>/<slot key>` |
| A free content document (no blueprint, a stream of blocks) | root + tree | **one folder per document: `<partition>/<slug>`**, every `document` field of every block. Checked: the slug is a folder name and a content document of that slug exists in some language (there is no blueprint to check against). (Q1) |
| A NEW document, not saved yet (`addAction`) | root + tree | while the server does not know the page: the media fields show «Nach dem ersten Speichern wählbar» and open nothing; after a post whose slug is a known page: its areas. (Q6, corrected 2026-12-30) |
| module-newsletter's mail blocks (`module-newsletter/src/Ui/NewsletterControllerTrait.php:118-121`, `:1185`) | the content store's root + tree | **unchanged.** A newsletter is no content page and has no slug; the host passes no area, the partial keeps `root`. Its own target is the newsletter module's question, not this plan's |
| A project form with `partials/mediaField` and `slot` | the slot | unchanged |

The smallest consistent mechanism: `partials/blockEditor` gets ONE optional input, `documentScope`
(a string, the host's name for where this editor's documents belong; the content hosts pass the slug).
In fixed mode the card's slot key is appended. Without it — the newsletter — the field is rendered as
today. The partial still knows nothing of content documents; it passes a string through.

### h. Languages, variants, versions

- **The path uses the slug only.** `home.de`, `home.en`, a preview set's `home.de.herbst-a7f3k2` and
  every version share `inhalte/home/slider`: same pictures, other texts. Confirmed against the
  identity `(slug, language, variant)` in [`content.md`](../topics/content.md) and the function of f.,
  which takes neither language nor variant.
- **A picture uploaded for a preview variant is public at once.** The folder delivers publicly; who
  knows the address reaches the file before the text is published. As today for every content image.
- **A replaced picture stays in the folder.** Nothing limits a folder to one entry (folder-key plan
  Q3 = A), so a version that names the earlier picture keeps showing it.
- **Nothing protects a picture that a version still names.** There is no index of references (none in
  `module-dms/src`, none in `kernel/shared/src/Content`). `DocumentService::delete()` is a soft delete
  for whoever has `manage` (`DocumentService.php:1430-1443`) — an editor has it on his own uploads.
  Afterwards the renderer shows nothing at that place (`MediaBlockRenderer`, «nothing for what
  `/media` would not hand out»), also in a restored version; `restore()` goes through `writeLive()`
  without the validator, and a stored id is never asked again. The trash restores the picture until an
  admin purges it. Not changed by this plan; a «used by» check before a delete is a later piece.

### i. Rights

- **Opening the picker** is an EDITOR action like the content editor (`module-backend/src/App/Config/backendConfig.inc.php:171-172`, `:240-244`).
- **Creating the folder.** The framework creates it on the system path (no ACL, like
  `ModuleDrive::folder()`), but ONLY when the person may `write` in the content partition: whoever
  could not upload gets no folder made on his click. Otherwise any editor without rights would fill
  the Drive with empty folders.
- **What the folder inherits** is what the partition has. A partition that `pickerRoot()` created is
  public, editors `write`, admins `manage` (`ContentDocuments.php:45-52`). An existing or remapped
  partition is as people set it — never switched (media-picker plan decision 4).
- **A person without `write`:**

| State | The person sees |
|---|---|
| the area's folder does not exist | the window with «Für diesen Bereich gibt es noch keine Dateien. Du darfst hier nichts hochladen.» — no folder is created |
| the folder exists | «In diesem Ordner» with its tiles, choosable; in place of the upload zone «In diesen Ordner darfst du nichts hochladen.» (`MediaPickerTrait.php:450-451`); «Aus dem Drive» offers nothing (`MediaSlotTrait.php:174`) |
| the partition does not deliver publicly | the built note «Dieser Ordner liefert nicht öffentlich aus …» (`:453-456`); nothing is uploaded or copied |
| no `read` on the partition | «Ablageort nicht gefunden.» (`MediaSlotTrait.php:110-113`) |

- **The recompute at a click** takes `write` on the area's folder (a.).

### j. Renaming and moving

`FolderRules::changeRefusal()` refuses a change only when a POPULATED folder would get ANOTHER list
(`module-dms/src/Types/FolderRules.php:52-90`; same list → free, `:73-75`). That does not protect an
area: an empty one, one without an entry, and one covered by a placeholder entry (`*/slider`) rename
freely — and then the framework would make a second, empty folder at the next «Auswählen …» while the
stored pictures sit in the renamed one. `FolderService::rename()` and `move()` need `manage` (`:103`,
`:136`), which an admin has.

**A new guard is needed, at one place:** `DocumentService::assertFolderMayChange()`
(`DocumentService.php:1760-1765`), which `rename()`, `move()` and `setKey()` already ask, also asks
`ContentAreas::claims()`: a folder of the content partition whose slug path is `<slug>` or
`<slug>/<slot>` of a declared blueprint is refused with «Dieser Ordner gehört zum Bereich «Slider»
der Seite «home». Sein Name und sein Platz sind fest.» The seam is a callback the content side
registers, so `FolderService` learns nothing of content. Deleting stays as it is: only an empty folder
goes (`FolderService.php:299-314`), and it comes back. The partition itself is locked already when a
module created it (`:321-334`).

Not guarded, on purpose: a developer who renames a slot key in the blueprint. See §4.

### k. Inventory

| Place | Verdict | What changes |
|---|---|---|
| `kernel/shared/…/partials/blockEditor.tpl.php` (`$ceDocument`, `:124-138`) | **changes** | new optional input `documentScope`; with it the field gets `area` (scope, plus the card's slot key in fixed mode) instead of `root`; without it as today. `pickerRoot()` is no longer asked for a scoped editor, so opening a form creates nothing. New documents: the hint of g. |
| `module-backend/…/Content/ContentController/edit.tpl.php:171-187` | **changes** | passes `documentScope` = the slug (not for a new document) |
| `ContentController::edit()` (`:375-384`, `:454`) and `slotAction()` (`:550-561`, `:614`) | **small** | hand the template the scope; `useDocuments()` as today — the validator does the rest |
| `content/editor.js` (row clone `:171-178`, row move `:221-231`) | **unaffected** | a clone carries the area in its link; nothing is read from it |
| `documents/media-field.js` | **one condition** | `sendValue()` sends the field's `value` only for a link with `slot` (`:74`): also for one with `area`. Minify (`npm run build:js`), `js-min-markers` |
| `module-dms/…/partials/mediaField.tpl.php:61-63` | **changes** | new input `area`: the link goes to the picker's way in for an area (below), carrying `accept`, `public`, `label`, `value` |
| `Ui\MediaPickerTrait` / `Ui\MediaSlotTrait` | **changes** | (1) a way in, `pickAreaAction` (GET, EDITOR): validates the area and renders the slot window, creating nothing — every later request of the window carries the area's two names (`pickKeep()`) and is judged by them again; corrected 2026-12-30, §10, stage 2; (2) the slot window for a folder WITHOUT a list (`pickSlotFolder()` `:108-121`, `pickSlotVm()` `:201-227`, `pickSourceGrid()` `:236-270`); (3) `accept` read in the slot mode (`pickState()` `:497-520`), as a filter on the list; (4) the choice of a picture that does not follow the list (a.) |
| `Ui\MediaField` | **changes** | `ACCEPT` gains `video`; `refusal()` with a slot: `accept` on top of the list, no type condition without a list, a kept picture not accepted (as built: accepted, §10, stage 4); `typeRefusal()` |
| `Ui\MediaSources`, `UploadService::copyFrom()` / `isCopySource()` | **changes** | a folder without a list: every live, active, readable, unsealed still picture is a source (when the field accepts pictures); the copy runs the same pipeline as a plain upload |
| `Content\ContentDocuments` | **changes** | `refusal()` resolves `$field['area']` with `ContentAreas::find()` and asks `MediaField::refusal()` with that slot; without an area as today. `pickerRoot()` stays for unscoped hosts |
| `kernel/shared/…/DocumentReferences` | **doc only** | `$field` may carry `area` (`slug`, `slot`); no new method |
| `BlockSchemaValidator` (`:393-396`, `:406-435`) | **changes** | takes the area and the area's stored ids per block; passes the area on. `documentIds()` is used per block |
| `ContentValidator` (`:56-60`, `:173-197`) | **changes** | keeps the stored ids per slot key; hands each block its area |
| `Services\ModuleDrive` | **one method** | `folderAt()` |
| `Services\DocumentService`, `SaveService`, `ImageMarks`, `VideoMarks`, `Entities\Document` | **changes (stage 4)** | the mark «kept»; the guard of j. |
| `backendConfig.inc.php` | **one line** | `pickAreaAction` EDITOR |
| module-newsletter | **unaffected** | passes no scope |
| harness `content-media-editor` | **extended** | the form names areas and creates nothing; the save by area: reorder, row to row, slot to slot refused, a kept picture; a new document |
| harness `content-media-blocks` | **unaffected** | renders by id |
| harness `dms-media-picker` | **extended** | new sections: the way in (unknown slug, unknown slot, no folder name, no `write`, created once by two calls), a slot without a list, `accept` in a slot, the choice of a kept picture |
| harness `content-editor-template` | **check** | its identity hashes cover the block editor's markup; the scoped field changes the link only — the hashes move if the partial's output moves |

---

## 4. A critical look — where the fixed rule hurts

| Pain | Why it is still right, or what the owner must know |
|---|---|
| **Two blocks of one page cannot share a folder.** A hero and a teaser that show the same picture each hold a copy | Each area has its own crop anyway (folder-key plan §4.3). The copy costs disk space, some 20 MB for a large original |
| **A picture used in two areas exists twice.** Replacing «the» logo means replacing it in every area | Intended: one area, one decision. A picture that must be ONE everywhere (a logo) is no content of an area; it belongs to the layout (module-mandator's logo, a template) |
| **A renamed slot key or page slug orphans the folder.** The blueprint says `slider`, tomorrow `stage`: the block's ids still point into `home/slider`, the picker opens an empty `home/stage`, and the next changed picture is refused nowhere — but the old ones are not offered | A slot key is a fixed name (decision 1). Renaming one is a migration: rename the folder by script in the same deploy (the guard of j. lets nobody do it by hand). ADR-044 already makes a renamed key an orphan block |
| **No namespace segment.** Under a shared partition a page slug can claim a folder that people made (§3 e) | Only with `moduleFolders` pointing `content` at a shared partition. The default partition «Inhalte» is the content's own |
| **One list per area, not per field** (§3 c) | The folder is the key; a field kind is told apart by `accept`, not by a second folder |
| **Empty and near-empty folders.** Every area that ever had a picture is a folder; a site with 30 pages has some 60 | They are made late (decision 4) and are the map of the site. The Drive shows `home › slider` |
| **A free document has one folder for everything** (§3 g) | It has no slots to tell apart. Who needs types per element declares a blueprint |
| **The mark «kept» lasts** until somebody chooses the picture (§1 table) | It is the price of decision 7. The Drive shows it as a mark; the rebuild reports the count |
| **Old stock that nobody migrated still saves and renders.** An id the area already held is never asked (b.), so a picture outside its folder stays on the page until someone replaces it | No exception is CODED for it, and none is needed; but nothing forces the migration either. The project's script is what makes decision 6 true. The health check can list stored ids outside their area's folder (stage 5) |

---

## 5. Stages

Every stage: ask the owner before each test run (which harnesses, why, how long); commit with the
manual check list. One git worktree per parallel builder with its own `composer install`. Stages 2 and
3 touch kernel or widely used files: name the harnesses, never `--changed` (TEST-RUN-001). Durations
are the last recorded runs.

| Stage | Deliverable | Files it owns | Depends on | Harnesses | Not coverable without a browser |
|---|---|---|---|---|---|
| **0** (done 2026-12-30: the answers; no board, §8) | The answers of §8; a delta on the accepted board «Picker with a slot» (the tile note «Alter Stand», the window of a folder without a list, the three sentences of §3 i), agent-checked against `backend-screen.md` | docs, canvas | — | — | — |
| **1** (done 2026-12-30, §10) | **The area and its folder.** `Content\ContentAreas` (`folder()`, `find()`, `claims()`), `AreaRefused`, `ModuleDrive::folderAt()`, the guard in `assertFolderMayChange()`, the health check | new `module-dms/src/Content/ContentAreas.php`, `AreaRefused.php`; `Services/ModuleDrive.php` (one method), `Services/DocumentService.php` (`assertFolderMayChange()` only), `ProjectHealth/` | Q1 | new `content-area-folder` (register in `dms` and `content`; offline, seconds): names, blueprint checks, by slug not by name, created once, the guard on rename / move, a clash under a remapped partition. `project-health` (11 s) | — |
| **2** (done 2026-12-30, §10) | **The picker.** The way in `pickAreaAction`; the slot window without a list; `accept` in the slot mode with `video`; `partials/mediaField` with `area`; `media-field.js` | `Ui/MediaField.php`, `Ui/MediaPickerTrait.php`, `Ui/MediaSlotTrait.php`, `Ui/MediaSources.php`, `Services/UploadService.php` (`copyFrom()`, `isCopySource()`), `_pickSlot` / `_pickSource` / `_pickGrid` templates, `partials/mediaField.tpl.php`, `documents/media-field.js` (+ min), `module-backend` `backendConfig.inc.php` | 1; Q5 | `dms-media-picker` (22 s, new sections), `backend-access` (< 1 s, the role line), `upload-component` (< 1 s), `js-min-markers` (< 1 s), `content-area-folder` | the window opened from a cloned row; the value handed over at the click; the tabs; an upload by drag; «Aus dem Drive» → «Bild anpassen» over the picker |
| **3** (built 2026-12-30, §10) | **The editor and the save.** `documentScope` in the block editor; the save by area | `kernel/shared` `partials/blockEditor.tpl.php`, `Content/BlockSchemaValidator.php`, `Content/DocumentReferences.php` (doc), `Validators/ContentValidator.php`; `module-backend` `ContentController.php`, `edit.tpl.php`; `module-dms` `Content/ContentDocuments.php` | 1, 2; Q1, Q6 | `content-media-editor` (4 s), `content-editor-template`, `content-page-editor`, `content-blueprints`, `content-media-blocks` (each < 1 s), `module-newsletter` (80 s: the other user of the partial and of the validator) | the content form in the popup and the page editor in its frame: «+ Eintrag», «Auswählen …», the field filled, a refused save shown at the field |
| **4** (done 2026-12-30, §10) | **Kept stock.** `Document::$kept`; `ContentAreas::adopt()`; the readers of §3 a; the choice that computes | `Entities/Document.php`, `Content/ContentAreas.php` (`adopt()`), `Services/DocumentService.php` (`needsImageRecompute()`, `waitsForImages()`, a slot-gated recompute), `Services/SaveService.php` (`rebuildVariants()`), `Services/VariantRebuild.php`, `Images/ImageMarks.php`, `Videos/VideoMarks.php`, `bin/dms-rebuild-variants.php`; in `Ui/MediaPickerTrait.php` only `pickChoose()` and `pickItems()` | 2; Q3, Q4, Q7 | `dms-image-adjust` (4 s), `dms-image-types` (6 s), `dms-media-picker` (22 s), `dms-media-invalidate` (4 s), `dms-activity` (9 s), `content-area-folder` (adopt: address, slug, variants byte-identical, the mark, refused targets) | a kept picture clicked in the picker: the note, the new crop, «Bild anpassen» |
| **5** | **Docs.** `dms-images.md` (a section «The pictures of a content page», the migration, the upgrade notes of §6), the rules of `content.md` and `documents.md`, an ADR-044 addendum (the area and its folder, PROPOSED) and a line in the ADR-016 addendum 2026-12-29 (the slot without a list, `accept` in a slot), `CHANGELOG.md`; the health check's list of stored ids outside their area | docs | 2, 3, 4 | groups `content` (7 harnesses, seconds) and `dms` (29 harnesses, minutes side by side) once; `npm run docs:check` | the list of §7 on a real installation |
| **6** (only with Q2 = «jetzt») | A pass-through type | see §8 Q2 | 2 | `dms-folder-types`, `dms-upload-types`, `dms-media-picker` | — |

**Side by side:** 1 alone. Then 2. Then **3 ‖ 4** — their files do not overlap (`ContentDocuments`
belongs to 3; of `MediaPickerTrait` stage 4 takes `pickChoose()` and `pickItems()` only, after 2 is
merged). 5 last.

**What stage 2 must not do:** change the picker without a slot (the newsletter and every project form
with `root` keep it), or let the request name a folder for an area — the way in takes `area`, and no
folder id is carried by the window (corrected 2026-12-30).

---

## 6. What a project has to do (upgrade notes)

1. **Blueprints.** Every slot key and page slug whose block has a `document` field is a folder name:
   lower case, digits, `-`. A key such as `imageText` is renamed (with its stored blocks) before the
   update; the health check lists them.
2. **Block definitions.** A field that takes films gets `'accept' => 'video'`; a picture field keeps
   `'accept' => 'image'`. No `folder` key exists. A `poster` field beside a display video can go
   (§3 c).
3. **`folderTypesConfig`.** One entry per area that shall have types, under the partition's ident
   (the key `content`, or what `moduleFolders` names), path `<slug>/<slot key>`:
   `'content' => ['home/slider' => ['slider-bild'], 'home/teasers' => ['teaser-bild', 'teaser-video']]`.
   A placeholder covers a slot of the same name on every page: `'*/slider'`. An area without an entry
   is a plain folder.
4. **Its migration, once, as a script of the project:** for every block of every content document
   (all languages, open variants), for every `document` field: `ContentAreas::create()->adopt($id,
   $slug, $slotKey)`. The call builds the path, creates the folders, moves the document as it is
   (profile, variants, crop, texts untouched), gives it a free slug in the target and marks it
   «kept». A document two areas name: the script copies it first (`UploadService::copyFrom()` runs
   the pipeline and computes — for a copy that must stay as it is the project duplicates by its own
   means, or accepts the new computation) and writes the new id into the second block. Then: the
   `/media/…` addresses in running text (§3 d), the templates that name paths.
5. **Its importer** (new content from another system) asks `ContentAreas::create()->folder($slug,
   $slotKey)` and stores through `ModuleDrive::saveGenerated()` into that folder. It builds no path.
6. **`recomputeWaitingImages`** is no longer needed to protect migrated stock (the mark does it); it
   stays for other old pictures.
7. **A project with its own role list for the Drive** adds `pickAreaAction` => `AuthRole::EDITOR`.
8. **A content partition that people created or remapped:** check once that it delivers publicly and
   that editors may write; the framework does not switch it.

---

## 7. Manual check list for the owner

| What | Where to click | What to expect |
|---|---|---|
| The form creates nothing | Webseiten › Inhalte › «home» open, close; then the Drive, partition «Inhalte» | No folder `home` appeared |
| The fixed target | «home» › Slider › «+ Eintrag» › «Auswählen …» | The window «… auswählen» with the tabs «In diesem Ordner» and «Aus dem Drive». No folder tree. The Drive still shows no folder `home` |
| Upload | Drop one JPEG in that window | It is stored in `home/slider`, the window closes, the row shows it. The Drive now shows `Inhalte › home › slider` |
| A copy from the Drive | «Aus dem Drive», a picture, «Übernehmen» | «Bild anpassen» opens; after «Übernehmen» the row shows the picture; the original lies unchanged where it was, a copy in `home/slider` |
| Reorder | Move a row up, «Speichern» | Saved, no message |
| Another area | Teasers › a row › the picture's «Auswählen …» | The window of `home/teasers`; only pictures. The video's «Auswählen …»: the same folder, only films |
| An area without types | A page whose area has no config entry: «Auswählen …», drop a picture and a PDF into a field without `accept` | Both stored; the picture with the standard sizes. An image field takes the picture only |
| The page editor | On the website, «Seite bearbeiten» on, the pencil of the slider, «Auswählen …» | The same window inside the frame, the same folder |
| A fixed name | Drive › `home › slider` › «Umbenennen» (as admin) | Refused: «Dieser Ordner gehört zum Bereich …» |
| Without the right | As a user with `read` only on «Inhalte»: «Auswählen …» in an area that has a folder | The tiles, choosable; no upload zone, the sentence instead |
| Kept stock (after a project's migration) | Drive › `home › slider` | The old pictures with the mark «Alter Stand»; no bar «… warten auf neue Fassungen» for them; the website looks as before |
| The choice computes | «Auswählen …» › click a picture with «Alter Stand» | The note; then «Bild anpassen» with the area's type; the mark is gone; the website shows the new crop |
| The address | The page's source before and after a migration | `/media/inhalte/home/slider/…` instead of the old path; no broken picture on pages that render by id |

Invisible, with the harnesses: the save's judgement per area, the forged requests to the way in, the
two clicks at once, the rebuild that skips kept pictures.

---

## 8. Questions and answers

The owner approved building on 2026-12-30. He did not answer Q1 and Q4 to Q7 himself: he found them too
technical. The assistant told him that it takes this plan's recommendations as the technical consequences
of his decisions, and that he judges the result at the hand check. **These five are not owner decisions.**

| Question | Answer | Whose |
|---|---|---|
| Q1 a free content document gets `<content partition>/<slug>` | yes | taken on the plan's recommendation 2026-12-30, owner informed, owner's look owed |
| Q2 a pass-through type for GIF, Lottie, a plain MP4 | **open** | with the owner; stage 6 is not built |
| Q3 a kept picture is computed to the folder's type at the click in the picker, not at the save | yes, the click | **the owner's own word** 2026-12-30: «erst bei auswahl mit dem picker soll die neue berechnung durchgeführt werden» |
| Q4 `write` on the area's folder is enough for that computation | yes | taken on the plan's recommendation 2026-12-30, owner informed, owner's look owed |
| Q5 `accept` is read inside an area, with the new value `video` | yes | taken on the plan's recommendation 2026-12-30, owner informed, owner's look owed |
| Q6 a new, not yet saved document: «Nach dem ersten Speichern wählbar» | **corrected 2026-12-30:** only while the server does not know the page; a known page gets its areas in the form after the first save attempt (§10, stage 3) | taken on the plan's recommendation 2026-12-30, corrected as a defect of that recommendation: a page with a required picture could not be created; owner's look owed |
| Q7 a lasting mark «kept» on migrated stock | yes | taken on the plan's recommendation 2026-12-30, owner informed, owner's look owed; it is the technique behind his decision «bilder bleiben wie sie sind» |

**The public address after a move (§3 d)** is known to the owner and accepted, 2026-12-30: «das war schon
immer so wenn ich ein bild verschiebe ist es nicht mehr da». No redirect is asked for.

**No board** is drawn for this plan (stage 0 had asked for a delta): the picker in the slot mode keeps the
look of the board «PickerSlot» of 2026-12-29. It only leaves out what a folder without a list cannot offer.

The questions as they were put:

**Q1 — A content document without a blueprint: its own folder `<Inhalte>/<slug>`? (before stage 1)**
`ja` = every picture field of such a document uses that one folder, no tree. `nein` = it keeps the
tree at the partition's root, the defect stays there.
Recommendation **ja**: the rule «the target is fixed by what is edited» then holds for every content
document; the newsletter stays as it is (§3 g).

**Q2 — A pass-through type for files a list refuses (animated GIF, Lottie JSON, a plain MP4): `jetzt`
or `später`?**
What it would be: a third kind of name beside image and video types, defined in a new
`fileTypesConfig.inc.php` (partition → name → `['ext' => ['gif'], 'label' => 'Animation', 'maxBytes'
=> …]`) and listed in `folderTypesConfig` like the others. Checked: the sniffed type against the
type's extensions, the size. Stored unchanged, no sizes; `Document.profile` = the name, so list, marks
and the save check work as for the other kinds. Delivered: the original at its `/media` address.
The picker shows a tile with the file's kind and takes it for a field whose `accept` allows it (a
fourth `accept`, `file`). A template gets the address by id — `mediaUrl()` takes a path only today
(`module-dms/src/helpers.php:23`), so it learns the id as `mediaSrcset()` did. Cost: about 350 lines
(registry, the list's third kind, the list rule in `SaveService`, picker lines, `mediaUrl($id)`),
three harnesses. Lottie JSON costs more: JSON is not in the upload allowlist at all
(`module-dms/src/Images/UploadTypes.php:47-48`), so it cannot be uploaded into ANY folder today.
Without it: an area that needs such a file gets no config entry and is a plain folder — it then takes
everything its fields accept, and its pictures get the standard sizes, not a type.
Recommendation **später**, with one condition the owner can judge and this plan cannot (the real
project's files were not read): if an area of the real project needs TYPED pictures and a plain MP4 or
GIF together — the teasers, if their videos are plain files — the answer must be **jetzt**, because
«no entry» would take the types from its pictures.

**Q3 — A kept picture chosen in the picker: computed at the `Klick` or at the `Speichern`? (before
stage 4)**
`Klick` = as the owner said it; the live page shows the new crop at once, also if the form is then
closed without saving; «Bild anpassen» can follow directly. `Speichern` = nothing changes until the
form is saved; then the save computes (slower save, no «Bild anpassen» before it).
Recommendation **Klick**, with the note on the tile.

**Q4 — May a person with `write` on the area's folder trigger that computation? (before stage 4)**
`ja` / `nein` (`nein` = only who may `manage` the picture: an admin, or its uploader — a migrated
picture has no uploader).
Recommendation **ja**: the owner's rule of 2026-12-30 for a video in a slot, «the folder belongs to
one element of the website and a team works on it».

**Q5 — `accept` also inside an area, with the new value `video`? (before stage 2)**
`ja` = the image field of the teasers offers pictures, the video field films. `nein` = every field of
an area offers everything its list has.
Recommendation **ja** (§3 c).

**Q6 — A NEW document, not saved yet: media fields say «Nach dem ersten Speichern wählbar»? (before
stage 3)**
`ja` / `nein` (`nein` = the slug field must be fixed before the form shows blocks — a second step in
the dialog «Neuer Inhalt»).
Recommendation **ja**: the folder's name is the slug, and the slug is not stored yet.

**Q7 — The mark «kept» on a migrated document, lasting until it is chosen, adjusted or replaced?
(before stage 4)**
`ja` / `nein` (`nein` = no mark; the project sets `recomputeWaitingImages => false` and never runs the
rebuild with `--apply` — a moved picture is then still recomputed by a later move of several and by
the rebuild).
Recommendation **ja**: without it «bilder bleiben wie sie sind» holds only as long as nobody touches
the Drive.

### Read this way — say if wrong

- The area's folder is found by SLUG; its Drive name is the key (`slider`), not the slot's label.
- A slug or slot key that is no folder name is refused, not transformed (§3 f).
- An area folder cannot be renamed or moved by anyone, an admin included; an empty one can be deleted.
- The folder is created only for a person who may write in the partition (§3 i).
- A picture moved between two areas by a crafted post is refused; the picker's copy is the way.
- «Aus dem Drive» in an area without a list offers still pictures only; other files come by upload.
- The newsletter's mail blocks are not part of this plan.
- A renamed slot key is a migration of the project, by script (§4).

---

## 9. Later — not in this plan

A «used by» check before a picture is deleted (§3 h); redirects for moved `/media` addresses; a
target of its own for newsletter pictures; a framework migration command (decision 6: none); the area
of a block inside a future container block; cardinality per area (folder-key plan Q3 B).

---

## 10. As built

### Stage 0 — 2026-12-30

The answers of §8 recorded. Nothing drawn.

### Stage 1 — 2026-12-30

`Content\ContentAreas`, `AreaRefused`, `ModuleDrive::folderAt()` / `findAt()`, the guard, the health check
`dms.content-areas`, the harness `content-area-folder` (50 checks). Where it differs from §3:

- **`$slot` is optional** in `folder()` and `find()`: null is the one folder of a content document without a
  blueprint (Q1). A page with a blueprint must name its slot, a page without one must not.
- **`open()` was added** for a person: an existing folder is handed out, a missing one is made only with `write`
  in the partition (§3 i). Without it not even the partition is made. **`look()`** (corrected 2026-12-30) says
  where an area stands or will stand, and what the person may do there, and makes nothing (`AreaPlace`). `folder()` stays the ungated system path for scripts.
- **`partition()`** holds the set-up of a fresh partition (public, editors `write`, admins `manage`);
  `ContentDocuments::pickerRoot()` uses it too, so there is one place.
- **Two clicks at once:** the loser's empty folder is removed again, not left beside the winner.
- **The health check lists only names that are no folder name**, not the claimed folders (§3 f): a list of
  what is in order would keep the line open for ever, and a check line means «fixed means gone»
  (`ProjectCheck`). A clash with a folder people made stays undetectable, as §3 f says.
- **The guard follows §3 e and j to the letter: declared blueprints only.** The folder of a content document
  WITHOUT a blueprint can still be renamed or moved; the next «Auswählen …» would then make a new one.
  Open, for the owner.
- `adopt()` came with stage 4.

### Stage 2 — 2026-12-30

`pickAreaAction`, the slot window without a list, `accept` in the slot mode with `video`, `partials/mediaField`
with `area`, `media-field.js`, section (M) of `dms-media-picker`. Not seen in a browser. Where it differs, and
what it means:

- **The area travels as two parameters**, `area` (page) and `area_slot`, not as one joined string: a content
  slug may hold a `/`.
- **The way in makes nothing — corrected 2026-12-30.** §3 k and the first version let the GET `drive/pick-area` create the
  folder, with an exception in `security.md`. Decided the same day: the rule «MUST NOT change anything on a GET» holds, there
  is no exception. The folder comes with the first file:

  | Request (POST, CSRF token) | When it makes the folder |
  |---|---|
  | `pick-upload` | after rights, delivery and `accept` have passed |
  | `pick-copy` («Übernehmen» of «Aus dem Drive») | after the picture is known to fit and to be readable |
  | `pick-chunk-begin` (a film) | after the area is known to take films |

  Each finds the area by `area` / `area_slot` (`MediaSlotTrait::pickArea()` → `ContentAreas::look()`, then `open()`). The window
  carries these two names in every link and form and never a folder id; a `slot` or `folder_id` sent beside them is not
  read. The other actions (choice, the tabs, search, the later film requests) find the folder the same way and make none.
- **A folder to come shows what it will be:** its path, the delivery it inherits, its types
  (`FolderRules::ofMissing()`: the registry goes by the slug path, only the way in by folder id was in the way).
- **A file the save path refuses after these checks** (a picture no type of the list takes) leaves the empty folder behind.
- **`video` also works in the picker WITHOUT a slot.** A `root` field with `accept: video` was treated as a
  picture field before; the map is one, so it offers films now. Everything else there is unchanged.
- **A `slot` field sends no `accept`**, as before; only an `area` field does.
- **A folder without a list no longer refuses to open, for project forms with `slot` too** — a path that has
  drifted from `folderTypesConfig` shows only by the missing type line.
- **A film in a folder without a list is a plain file**: sent in one request, up to the server's upload limit,
  no «Video zuordnen». The endpoints for films in pieces still answer «… ist kein Typ konfiguriert.»
- **A film field keeps the tab «Aus dem Drive», empty** (only pictures are copied). Hiding it would change what
  the window shows; for the owner.
- **A copy into a folder without a list is chosen at once**, without «Bild anpassen» (no type, nothing to adjust).
- **Stale assertions changed** in `dms-media-picker`: `accept=video` is known now (two; the unknown one is
  `audio`), `accept=bogus` beside a slot is refused instead of ignored, and the three that expected a
  folder without a list to refuse the window, the copy and the upload.

### Stage 3 — 2026-12-30

`documentScope` in `partials/blockEditor`; the content form and the page editor hand every media field its area, the
row template of a list included; the save judges each area by itself (`ContentValidator` builds one check per block,
`ContentDocuments::refusal()` resolves the area with `ContentAreas::find()`). Not seen in a browser. Where it differs:

- **Q6 corrected.** As written it locked a page out of its creation: the first save of a page with fixed areas validates every
  area, a required picture (`media-image`, `media-gallery`) refuses it, and the picture was only choosable after that save. Now
  `ContentController::documentScope()` decides, and this is where the slug comes from:

  | Form | Slug | What validates it |
  |---|---|---|
  | a stored content, the page editor | the stored document's | it is stored; the page editor also asks the blueprint |
  | a new content, first opened | none: «Nach dem ersten Speichern wählbar» | a slug in the form's address is not read |
  | a new content after a refused save | the posted one | `ContentValidator` (its shape, free in this language) AND a blueprint or a stored document in another language |
  | the same, a slug that names no page yet | none | save it without blocks first |

  The slot key is always the blueprint's. The picker judges page and slot again.
- **A second language is not choosable «from the start»:** no form opens with a fixed slug; it is typed. Its areas are there after
  the first save attempt, with the same folder.
- **A slug changed after the choice:** the save asks the area of the slug it would store and refuses the picture at its field («… liegt
  nicht im Ordner dieses Feldes. Bitte neu wählen.»; a slug that is no page yet: «… kann hier nicht stehen. …»). Nothing is moved or
  deleted: the first page's folder and the picture stay, and that page uses them when it is created. An empty folder can be
  deleted in the Drive.
- **`partials/mediaField` got `locked`** (a sentence in place of «Auswählen …»); the sentence itself is the block editor's.
- **The scope is the slug, '' for a new content, null for none:** the newsletter passes nothing and keeps `root`.
- **`documents/media-field.js` and `content/editor.js` needed no change:** a cloned row carries the area in its link.
- **A free content whose slug is no folder name (`_`, `/`) takes no new picture any more:** picker and save say why. The health
  line `dms.content-areas` lists blueprints only, not these.
- **The seam for stage 4:** `MediaField::typeRefusal()`, asked by `MediaField::refusal()` with a slot — the only place where the
  save asks for the folder's list. A picture computed at the click has a type by then and passes; ids that were moved with
  `adopt()` are stored ids and are not asked. One that is new in its area and still kept passes by its mark (stage 4).
- **`content-editor-template`:** its six hashes are unchanged. The harness puts the root back where the area (or the
  sentence) now stands and compares the old bytes, so nothing else of the markup moved.

### Stage 4 — 2026-12-30

`Document::$kept`, `ContentAreas::adopt()`, `DocumentService::keepIn()` / `keptType()` / `computeKept()`, the gate in
`SaveService::rebuildVariants()` (`REBUILD_KEPT`), the marks, the picker's note and click. Harnesses:
`content-area-folder` (H), `dms-image-adjust` (J), `dms-media-picker` (N). Not seen in a browser. Where it differs, and
what it means:

- **The plan was wrong about the rendering (§3 a).** `MediaSrcset` and `MediaVideo` look the type up in the config of
  the partition the document lies in. A picture or film WITH a type, moved in from another partition, would be shown
  differently or not at all. `adopt()` therefore refuses it as long as the content partition does not define a type of
  that name with the same sizes, and names the config file and the partition. Legacy pictures (a profile without
  `format`, or none) are read from their own record and are not concerned.
- **Open, not built around: a kept picture depends on its old type staying in the config.** If the developer later
  changes or removes the sizes of that type, or a person moves the picture in the Drive into another partition, the
  page shows it differently, and the rebuild does not repair it because it is kept. A cure would be to render a kept
  document from its stored variant rows. For the owner ([`documents.md`](../topics/documents.md) `## known issues`).
- **`adopt()` refuses more than an unknown area:** a document in the trash, a sealed one, one under retention, one
  that lies in the folder of another area. It takes over what the folder's list would refuse (a GIF, a PDF): that is
  what «as they are» means. `$slot` is optional, as in `folder()`.
- **One gate for every recomputation**, `rebuildVariants()`: `--reencode` and `--id=N` of the command report `kept`
  and write nothing, too.
- **The save check accepts a kept picture** (§3 a said refuse). A crafted post can thus store a kept picture of the
  SAME area without the computation; it reaches nothing else.
- **Only a kept picture is computed by the click.** A picture that lay in the folder before the config entry came, and
  was never taken over, stays disabled as before; the Drive's «Neu rechnen» is its way.
- **`write` on the folder is enough for the click** (Q4); «Bild anpassen» follows only with `manage`. Closing it
  without «Übernehmen» leaves the picture computed and the field unchanged.
- **In a folder without a list the click only chooses**; nothing is computed and the mark stays.
- **A kept film** keeps its files and its mark; it is choosable while its type is in the list.
- **A document two areas name:** `copyFrom()` needs a signed-in person, so a script stores the second one through
  `ModuleDrive::saveGenerated()` — computed new, not kept ([`dms-images.md`](../01-handbook/dms-images.md)).
- **Files beyond the table of §5:** `MediaSlotTrait`, `MediaField`, `_pickGrid`, `DriveControllerTrait` (a kept picture
  shows no «Bildtyp» and «Fassungen» in the details), `drive.js` (the label of the status `kept`).
