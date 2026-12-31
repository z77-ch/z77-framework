# Bauplan — the folder of a content area (a block's media field has a fixed target)

**Status:** building was approved by the owner 2026-12-30; the questions of §8 are answered there. Q2 was
decided by the owner 2026-12-31: the pass-through type is built. Its plan is §11 (stages 6a, 6b, 6c),
built the same day (§11.15). What of the other stages is built stands in §10. Recorded in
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
  beside typed pictures cannot be described today — decided 2026-12-31: the pass-through type (§11).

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
| **6a, 6b, 6c** (decided and built 2026-12-31, §11.15) | **The pass-through type**: the type, the list and the bytes (6a); what a person sees (6b); Lottie (6c, with §11.13) | see §11.11 | 1 to 4 | see §11.11 | see §11.11 |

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
| Q2 a pass-through type for GIF, Lottie, a plain MP4 | **jetzt** — it is built; an MP4 is either checked (a video type) or unchecked (a pass-through type), never both in one folder | **the owner's own decision** 2026-12-31, confirmed on two cases (§11.1). The plan is §11; the text of Q2 below is the question as it was put, and two of its statements are corrected in §11.1 |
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

A pieces transport in the picker for a film that passes through (§11.9); a pass-through kind beyond
the closed set — dotLottie, SVG, AVIF (§11.5); an `accept` value of its own for animations (§11.8). A «used by» check before a picture is deleted (§3 h); redirects for moved `/media` addresses; a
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

---

## 11. Stage 6 — the pass-through type (plan of 2026-12-31, built the same day: §11.15)

Recorded as DMS-PASS-TYPE-001 in [`documents.md`](../topics/documents.md). The text below is the plan; where the
code differs, §11.15 says so.

Read in the code for this section (main at `4ceff072`): `module-dms/src/Types/*`, `Videos/*`,
`Images/ImageProfileRegistry`, `ImageTypeRenderer`, `UploadTypes`, `DocumentKind`, `MediaSrcset`,
`Images/Metadata/*`, `Services/SaveService`, `UploadService`, `ChunkedUploadService`, `DocumentService`,
`Ui/MediaField`, `MediaPickerTrait`, `MediaSlotTrait`, `MediaVideoTrait`, `MediaSources`,
`ImageAdjustTrait`, the `_pick*` templates, `partials/uploadImageType`, `helpers.php`,
`Content/Renderer/MediaBlockRenderer`, `kernel/core/src/Http/Response/DeliveryPolicy.php`,
`kernel/shared/src/Upload/ImageHint.php`, the harnesses `dms-upload-types`, `dms-active-content`,
`file-delivery-policy`. Paths are relative to `packages/module-dms/src/` unless they name a package.

### 11.1 The owner's decisions (2026-12-31) — binding

1. **The pass-through type is built.** A type in the config that takes a file unchanged: no crop, no
   sizes, stored and delivered as it is. The developer names it in a folder's list beside image and
   video types: `'home/teasers' => ['teaser-bild', 'teaser-video', 'animation']`. Why: since the fixed
   rule `<content partition>/<page>/<area>` (§1, decision 2) every media field has exactly one folder,
   so a file that a list refuses and a project uses as a real element has no other place: an animated
   GIF, a Lottie animation (JSON), a plain MP4 without configured sizes.
2. **Video types stay exactly as they are:** a wrong format refused, HEVC refused, one file per size.
3. **An MP4 enters a folder either checked (a video type) or unchecked (a pass-through type), never
   both in one folder.** Where a folder's list has a video type, an MP4 there is always judged by the
   video type; a pass-through type of that list holds only for the other files. Confirmed by the owner
   on two cases: «teasers of the start page: a list with a video type and a pass-through type — films
   are checked strictly, GIF and Lottie pass through»; «contact film: a list with a pass-through type
   only — the film comes in unchecked».
4. **Which image type a picture gets where a folder allows several** (same day, context, unchanged):
   the server proposes by shape, the person changes it in «Bild anpassen» (select «Bildtyp»); with the
   switch «Bilder einzeln anpassen» off nobody is asked. The owner: «das genügt so».

Everything below is the technical consequence of these four. It is **settled by the plan, owner's look
owed**; the one question of §11.13 is answered.

**Two statements of §8 Q2 that the code does not bear out** (corrected here):

- «JSON is not in the upload allowlist» is wrong. `application/json`, and a `.json` sniffed as
  `text/plain`, is the kind `json` (`Images/DocumentKind.php:70`, `:82`; `tests/dms-upload-types.php:66-68`).
  A Lottie file can be uploaded into a folder WITHOUT a list today. What refuses it is the list: a
  folder with a list stores pictures and display videos only (`Services/SaveService.php:164-177`).
- A fourth `accept` value `file` is not needed (§11.8).

### 11.2 The model

1. **A third family of types.** A folder's list names image types, video types and pass-through types.
   A name is unique across the three config files of a partition; a document records one name
   (`Document.profile`).
2. **A pass-through type is a set of file kinds and a size limit.** Nothing else: no sizes, no format,
   no fit.
3. **The file kinds are a closed set of the framework,** each one a kind that an installation accepts
   anyway and that the delivery layer hands out inert (§11.5). A project cannot add to the set.
4. **The server sorts each file by its content, in this order** (one place, §11.4):
   an MP4 → the video types, when the list has one; a still JPEG / PNG / WebP → the image types, when
   the list has one; everything else, and both of these where the list has no such family → the
   pass-through type that names the file's kind; else refused.
5. **A passed-through document is an ordinary document of its kind** (`image`, `video`, `json`) with
   the type's name in `profile`. It has no image-type record and no video record. Nothing is ever
   computed for it.

### 11.3 The config

**Where a pass-through type is defined: a third file,** `App/Config/passTypesConfig.inc.php` of
module-dms, provided by the project through the override tree, partition → name → definition. Not a
key in `imageProfilesConfig` or `videoTypesConfig`: each of the two is named for one family and holds
what a type of that family IS (`Types/FolderTypeRegistry.php:13-17`); a pass-through type in either
would be a setting parked in a file whose name announces something else (Key Rule 2). The framework
ships no such file; a missing file = no pass-through types.

```php
// override/z77/module/dms/src/App/Config/passTypesConfig.inc.php
return [
    'content' => [
        'animation' => ['label' => 'Animation', 'ext' => ['gif', 'json'], 'maxBytes' => 3 * 1024 * 1024],
        'film'      => ['label' => 'Film',      'ext' => ['mp4'],         'maxBytes' => 40 * 1024 * 1024],
    ],
];

// override/z77/module/dms/src/App/Config/folderTypesConfig.inc.php — the two confirmed cases
return [
    'content' => [
        'home/teasers' => ['teaser-bild', 'teaser-video', 'animation'], // films checked, GIF and Lottie pass
        'kontakt/film' => ['film'],                                     // the film comes in unchecked
    ],
];
```

| Key | Meaning |
|---|---|
| the name | `[a-z0-9_-]+` (as a video type, `Videos/VideoType.php:36-39`); not `admin`, not `default` |
| `ext` | required: a list of file kinds by extension, at least one, from the closed set of §11.5 |
| `label` | optional: what a person reads; else the name as words (`ImageProfile::labelOf()`) |
| `maxBytes` | optional: the largest file in bytes, a positive integer. Absent = the transport's limit. A Lottie file is never taken above 2 MiB, whatever this says (§11.5) |

**Config errors.** Each throws `\InvalidArgumentException` when the config is read, in the wording of the
two existing registries, and names its key. New class `Passes\PassTypeRegistry::fromConfig()`
(`passTypesConfig (<partition>): …`), and `Types\FolderTypeRegistry::fromConfig()` for the list.

| Error | Message names |
|---|---|
| a partition is no array; a type is no array | the partition, the type |
| the name is `admin` / `default`, or has other characters | the name |
| the name is already an image profile or a video type of the partition | the name and the other file — «a document records one name» (the check `Videos/VideoTypeRegistry.php:52-54` makes for videos) |
| a key other than `ext`, `label`, `maxBytes` | the key: «unknown key 'sizes' — a pass-through type has 'ext', 'label' and 'maxBytes'; sizes belong to an image or a video type» |
| `ext` missing, empty, no list of strings, a kind named twice (`jpg` and `jpeg` are one kind) | `ext` |
| an extension outside the closed set | the extension and the set; for `svg`, `html`, `js` and their kin the reason «a browser runs it as a page or script», for a server-executable one (`UploadTypes::EXECUTABLE`) «a web server may run it» |
| `label` empty; `maxBytes` no positive integer | the key |
| **a list with a video type whose pass-through type names `mp4`** | path, both names: «'film' takes mp4, and the list has the video type 'teaser-video': an MP4 in this folder is always judged by the video type. Name a pass-through type without 'mp4' here.» |
| **a list with an image type whose pass-through type names `jpg` or `png`** | path, both names, the same sentence for a still picture |
| two pass-through types of one list name the same kind | path, both names, the kind |
| a name of a list that none of the three files defines | path, the name, the three files (today's message, `Types/FolderTypeRegistry.php:165-167`, extended) |

**Decision 3 as a config ERROR, not as a silent «checked».** Both readings give the owner's sentence
(«MP4 files there are always judged by the video type»). The error is recommended and planned because
it cannot surprise a developer: with the silent reading `['teaser-video', 'film']` loads, and the
developer who expects a film that fits no size to fall through to `film` learns otherwise from an
editor's refused upload. With the error the config says at the first request which of the two holds.
The cost is a second name where one type would have served two folders (`animation` without `mp4` for
the teasers, `film` for the contact page) — the example above.

`webp` is NOT an error beside an image type: a still WebP becomes an image type, an animated one can
only pass (§11.4). `gif` never is: no image type computes a GIF (`Images/ImageTypeRenderer.php:40`).

### 11.4 Which file goes where — the one rule

Today a folder with a list knows two ways (`Services/SaveService.php:164-177`, `:290-298`): an `.mp4`
name with a video type in the list → the video path; everything else → `listedImageType()`
(`:1077-1090`), which takes a still JPEG / PNG / WebP (`ImageTypeRenderer::isEligibleMime()`,
`Images/ImageTypeRenderer.php:70-73`; an animated one is no source, `SaveService.php:1638-1640`) and
refuses the rest. A GIF, an animated WebP and a JSON are therefore refused by every list today.

New, in one method that every byte path asks (proposed `FolderTypeList::routeFor()`; the callers are
`save()`, `saveFromUpload()`, `replace()`, `replaceFromUpload()`, `moveRefusal()`):

| The file, by content | The list has… | Result |
|---|---|---|
| name ends in `.mp4` | a video type | the video type judges it, as today. A pass-through type is not asked |
| name ends in `.mp4` | no video type, a pass-through type with `mp4` | passes (§11.5: it must be an MP4 film) |
| a still JPEG / PNG / WebP | an image type | an image type, by shape, as today. A pass-through type is not asked |
| a still JPEG / PNG / WebP | no image type, a pass-through type with its kind | passes unchanged |
| an animated GIF or WebP | a pass-through type with its kind | passes, whatever else the list has |
| a JSON | a pass-through type with `json` | passes when it is a Lottie document (§11.5, stage 6c) |
| anything else, or no type takes it | — | refused with the list's sentence (§11.9) |

**The rule for films, one sentence (decision 3):** where a folder has a video type, every MP4 is judged
by it; a pass-through type takes an MP4 only in a folder without a video type.

**The rule for pictures, one sentence (its mirror, settled 2026-12-31 on this recommendation, the owner's look owed):** where
a folder has image types, every still picture (JPG, PNG, WebP) becomes an image type; a pass-through
type there takes only what an image type cannot compute — a GIF and an animated WebP.

So in `home/teasers` an animated GIF passes although the folder has image types, and a still JPG there
becomes `teaser-bild`. A still GIF does NOT pass there (settled 2026-12-31, the stricter reading; the plan had let it
pass): it is refused with the hint to upload it as JPG, PNG or WebP. In a folder without image types it passes.

`FolderTypeList` gains `passTypes` (name ⇒ `PassType`), and `has()`, `same()`, `takesName()`, `takes()`,
`label()`, `refusal()` learn the third family (`Types/FolderTypeList.php:51-54`, `:57-64`, `:73-85`,
`:104-120`). `UploadService::store()` asks `takes()` before anything else (`Services/UploadService.php:313-316`)
and `ChunkedUploadService::begin()` asks `takesName()` (`Services/ChunkedUploadService.php:211-214`); both follow
without a change of their own.

### 11.5 Security — what may pass at all

**The rule that wins: the upload-type rules.** A pass-through type narrows; it never widens. It is asked
only after the installation's allowlist has taken the file (`UploadTypes::kindFor()`,
`Images/UploadTypes.php:85-92`: not executable, storable, a known kind), and it can name only kinds of the
closed set below. Nothing can enter through a pass-through type that the same installation refuses in a
folder without a list. An extension a project added with `dmsConfig['extraUploadTypes']` cannot be named
(it is outside the set: a config error). Where the two disagree, the file is refused.

**The closed set** (`Passes\PassType::KINDS`, extension ⇒ what the content must be):

| `ext` | Content check before anything is stored | Stored as | Delivered |
|---|---|---|---|
| `gif` | sniffed `image/gif`; `Imaging\Probe` reads it; within the pixel limits | kind `image`, `image/gif` | publicly: the copy without metadata, frames and loop kept (`Images/Metadata/GifStripper.php:11-16`), static copy allowed (`UploadTypes::STATIC_SAFE`, `Images/UploadTypes.php:46-50`) |
| `webp`, `jpg` / `jpeg`, `png` | sniffed MIME of the kind; `Probe` reads it; pixel limits | kind `image`, the sniffed MIME | the same |
| `mp4` | `Videos\Mp4Probe`: an MP4 container with a picture track (below) | kind `video`, `video/mp4` | as any plain video: static copy allowed |
| `json` (stage 6c) | a Lottie document (below), at most 2 MiB | kind `json`, `application/json` | through PHP on every hit, never a static copy (`Services/DocumentService.php:2301-2305`); `Content-Type: application/json`, `nosniff`, `Content-Security-Policy: sandbox` (`DeliveryPolicy`, kernel `Http/Response/DeliveryPolicy.php:15-23`) |

The extension and the content must agree: a `.gif` that sniffs as anything else is refused, never stored
under the other kind. The MIME stored is the server's, never the client's.

**«Unchanged» has one exception that already exists:** the PUBLIC original of a raster picture is always
its copy without metadata (`DocumentService::publicOriginalPath()`, `Services/DocumentService.php:625-670`;
the rule in [`documents.md`](../topics/documents.md) `## rules`). A passed-through GIF, WebP, JPG or PNG is
no exception: its bytes are stored as they came, the visitor gets them without EXIF / XMP / comments. A
JPG with an EXIF turn is delivered turned. Pixels, frames, timing and loop are untouched.

**An MP4 through a pass-through type** (decision 3, «unchecked»): not judged for size, codec, profile,
duration or bitrate; an HEVC film is taken (some browsers will not play it; that is what unchecked
means). It IS probed, for two reasons: the width and height for the record, and that the file is a film
at all — a `.mp4` name on other bytes must not be stored as `video/mp4`. Refused: unreadable, no MP4
container, QuickTime, truncated, malformed, too complex, no header, compressed header, encrypted, no
picture track, the platform limit (`Videos/VideoRefusal.php:13-40`, `:58`). Taken although a video type
would refuse them: `Codec`, `CodecProfile`, `Matrix`, `SeveralVideoTracks`, `NoDimensions` (`:43-55`);
width and height are stored where the probe gives them, else null.

**Lottie** is the one text format in the set and the one that can carry script. The file is a JSON that a
player script of the PROJECT turns into drawing; the framework ships no player (Key Rule 7). The known
carriers, by the format as the common players read it — the builder verifies each against the Lottie
specification and the player's source before coding the check, and adds what he finds:

| Carrier | What it does in a player | The check |
|---|---|---|
| an expression: a member `x` holding a STRING in a property | the full player evaluates it as JavaScript | refused: «enthält Skript (Expressions)» |
| a font with a `fPath` address | a player loads it from there, for one font origin as a `<script>` | refused: any non-empty `fPath` |
| an asset with an address (`u` / `p`) outside the file | the player fetches a foreign file | refused: an asset's `p` must be `data:image/png|jpeg|webp;base64,…` or absent |

The check (`Passes\LottieDocument::inspect()`), on the bytes before anything is stored: at most 2 MiB (a
fixed ceiling: `json_decode` needs a multiple of the file in memory); valid UTF-8; `json_decode` with depth
64 and `JSON_THROW_ON_ERROR`; the root is an object with `v` (string), `w`, `h` (integers 1 to 16384),
`fr`, `ip`, `op` (numbers) and `layers` (a list); none of the three carriers anywhere in the tree. The
bytes are stored as they came (not re-encoded). A JSON that is no Lottie document is refused in such a
folder: «Das ist keine Lottie-Animation.» dotLottie (`.lottie`, a ZIP) is not in the set.

What the check cannot give: a guarantee for a player the framework does not know. The delivery does not
depend on it — the file is never a page (`nosniff`, `sandbox`, `application/json`), and it is public only
in a folder that delivers publicly. The remaining risk lives in the page that plays it: the project uses a
player build without expressions and a page CSP without `unsafe-eval`. This is the trade-off of §11.13.

**SVG.** Today an SVG can be uploaded into a folder WITHOUT a list as kind `image`
(`Images/DocumentKind.php:49-51`; `tests/dms-active-content.php:222`), is delivered through PHP with the
SVG sandbox CSP and never as a static copy (`DeliveryPolicy::SVG_CSP`; `tests/dms-active-content.php:210`),
and is never accepted by extension (`Images/UploadTypes.php:53`). Every list refuses it. **It stays excluded
here:** `svg` in `ext` is a config error. An SVG is a document with its own script and styles; «unchanged
into the page» is exactly what the active-content rules forbid.

**HTML, XHTML, XML, JS, CSS, plain text, PDF, archives, office files:** never in the set. HTML never.

### 11.6 Storage and record

| Field | A passed-through document |
|---|---|
| `profile` | the type's name (`animation`) |
| `kind`, `mimeType` | by content, the table of §11.5 |
| `width`, `height` | GIF, WebP, JPG, PNG: read by the probe, in display orientation; MP4: the probe's, where it reads them; Lottie: its `w` / `h` |
| `image` (the image-type record) | empty. That is what makes `MediaSrcset` and `ImageMarks` read it as «no image type» |
| `video` (the display-video record) | empty: `isDisplayVideo()` is false, an overwrite is an ordinary byte replace |
| `variants` | a picture: the Drive's own `s` and `m` previews only (`SaveService::adminPreviewSpecs()`, `Services/SaveService.php:1986-1998`) — a still of the first frame, for the Drive and the picker, never a size of the page. An MP4: a poster only where the browser sent one, as for any plain film (the Drive's upload does, the picker's does not). Lottie: none |
| `showOriginal`, `transparent`, `kept` | not set by this path |
| the slug | the rule of a folder with a list, unchanged: unique regardless of the extension (`FolderRule::slugIgnoresExt()`, `Types/FolderRule.php:62-65`). `see.gif` beside `see.jpg` becomes `see-2` |

So the Drive and the picker always show something: the `s` preview for a picture, the poster or the
tile «MP4» for a film, the tile «JSON» for a Lottie file (`_pickGrid.tpl.php:70-76` renders the
extension where there is no preview).

**A replaced file** (`replace()`, `replaceFromUpload()`, `Services/SaveService.php:416-426`, `:587-600`):
the entry keeps its type; the new file must be one that this type takes, else the list's refusal.

### 11.7 Delivery for the template

A new helper beside `mediaSrcset()` and `mediaVideo()` (`helpers.php:84`, `:116`), backed by
`Passes\MediaFile::of()`:

```php
/**
 * @return array{url: string, type: string, mime: string, ext: string, width: ?int, height: ?int,
 *               bytes: int, alt: string, caption: string}|null
 */
function mediaFile(int|string $document): ?array
```

`$document` is the id (int) or the slug path (string), the one resolver `DocumentService::named()`. `url`
is the public address of the original with its `?v=` token (`DocumentService::publicUrl()`), `type` the
pass-through type's name, `mime` the stored MIME, `alt` / `caption` in the request's language. Null for:
an unknown, deleted or inactive document; one that `/media` does not hand to anybody; one whose `profile`
names no pass-through type of the partition it lies in.

| Document | `mediaSrcset()` | `mediaVideo()` | `mediaFile()` |
|---|---|---|---|
| an image type, a legacy picture | the bundle, as today | null | null |
| a display video | null | the bundle, as today | null |
| passed through | **null** (new: without this a passed GIF would get a `srcset` of its still previews, `Images/MediaSrcset.php:72-97`) | null (no video record, `Videos/MediaVideo.php:38-43`) | the bundle |
| a plain file in a folder without a list | as today | null | null |

A project template for a field that may hold any of the three:

```php
<?php if ($img = mediaSrcset($id)): ?>          <img …>
<?php elseif ($v = mediaVideo($id)): ?>         <video …><source …></video>
<?php elseif ($f = mediaFile($id)): ?>
    <?php if (str_starts_with($f['mime'], 'image/')): ?><img src="<?= e($f['url']) ?>" width="…" height="…" alt="<?= e($f['alt']) ?>">
    <?php elseif ($f['mime'] === 'video/mp4'): ?><video src="<?= e($f['url']) ?>" muted autoplay loop playsinline></video>
    <?php else: ?><div data-lottie="<?= e($f['url']) ?>"></div><?php endif; ?>
<?php endif; ?>
```

The content block `media-image` shows a passed picture as its original alone, with width and height:
`MediaSrcset::candidates()` answers `[]` for it, the branch `MediaBlockRenderer::img()` already has
(`Content/Renderer/MediaBlockRenderer.php:82-91`).

### 11.8 The save check of a media field, and `accept`

`MediaField::typeRefusal()` asks `FolderTypeList::has()` (`Ui/MediaField.php:179-182`); with the third
family in `has()` a passed-through document in its folder is accepted. `MediaField::refusal()` and the
content area check (`ContentDocuments::refusal()`) need no change of their own.

`accept` stays a filter by document KIND (`Ui/MediaField.php:27-31`, `:65-73`), with the three values it has:

| `accept` | Takes of the passed-through files |
|---|---|
| `image` | a GIF, a WebP, a JPG, a PNG — an animated GIF IS an image for `accept: image` |
| `video` | an MP4 — a passed-through film IS a video for `accept: video` |
| `''` | everything the folder's list takes, a Lottie file included |

A Lottie file (kind `json`) is therefore offered and taken only by a field without `accept`. No fourth
value is added: a field that shall hold «an animation» is a field without `accept` in an area whose list
says what an animation is. A template must then expect any of the three families (§11.7).

### 11.9 The picker and the Drive

Nothing new is drawn: no control, no window, no tab. Three texts gain a third part. **No board delta**:
the type line is the existing line of `partials/uploadImageType` with a third content, a tile is the
existing tile. The owner sees them at the hand check (§11.12).

| Place | Today | With a pass-through type |
|---|---|---|
| the type lines above the upload (`ImageAdjustTrait::folderTypeLines()`, `Ui/ImageAdjustTrait.php:439-450`; `partials/uploadImageType.tpl.php:33-38`; the slot window `Ui/MediaSlotTrait.php:379-390`; the Drive's upload window) | «Bildtyp: Teaser Bild · 1100 × 1600 · WebP», «Videotyp: Teaser Video · … · MP4» | a third line of the same look: «Unverändert: Animation · GIF, JSON · bis 3 MB». Shown in the slot window only when the field's `accept` lets one of its kinds through |
| the refusal (`FolderTypeList::refusal()`, `Types/FolderTypeList.php:115-120`) | «Dieser Ordner nimmt: Teaser Bild, Teaser Video» | «Dieser Ordner nimmt: Teaser Bild, Teaser Video, Animation (GIF, JSON)», then the reason: «Animation: grösser als 3 MB.», «Das ist keine Lottie-Animation.», «Die Animation enthält Skript (Expressions).», «Das ist kein MP4-Video.» |
| a tile in the picker (`pickItems()`, `Ui/MediaPickerTrait.php:439-462`; `_pickGrid.tpl.php:65-83`) | preview or extension, name, size | the same: the still preview for a picture, «MP4» / «JSON» for the others, the name, «480 × 270». No mark |
| after an upload | «Bild anpassen» for an image type, «Video zuordnen» for a video type | neither: the file is stored, and when it came alone it is chosen at once (`dms-pick-fresh` without `dms-adjust`, `Ui/MediaPickerTrait.php:190-203`; `withAdjustCommand()` finds nothing to adjust, `Ui/DriveControllerTrait.php:320-330`) |
| the switch «Bilder einzeln anpassen» with a mixed drop | opens «Bild anpassen» for each picture of the run | holds for the files that become an image type only; a passed file never opens a window. The switch stands only where the folder has an image type, as today |
| «Aus dem Drive» | still pictures that fit an image type of the list (`UploadService::isCopySource()`, `Services/UploadService.php:274-280`) | **unchanged.** Passed-through files are not offered there; an animation or a plain film comes by upload — as existing films do (folder-key plan Q4). In a folder whose list has no image type the tab stays empty |
| a row in the Drive | icon and name by kind | the same. The details show no select «Bildtyp» and no «Fassungen» (nothing to choose) |
| the Drive's upload window | follows the target select (`drive.js`) | the third line follows it too: one more hook, `data-dms-pass-type-hint` / `-text` |

**The upload component's picture hint** (`kernel/shared/src/Upload/ImageHint.php:9-13`) is asked of every
picture today: a small GIF would get the warning «kleiner als …» of an image type that never sees it,
and an animated WebP with transparency would be held back before a JPG type. `ImageHint` gains `skip` (a
list of extensions the hint is not asked of), which `imageHintOf()` fills with the kinds the list's
pass-through types take; `upload.js` reads it. The server decides as before.

**A film through a pass-through type in the picker goes in ONE request** (`pick-upload`), up to the
server's upload limit — as a film in a folder without a list does since stage 2 (§10). The picker's
pieces transport exists for video types only (`Ui/MediaVideoTrait.php:205-215`) and ends in «Video
zuordnen». In the Drive a large film goes in pieces as any file (`chunk-finish`). A pieces transport for
a passed film in the picker is not in this stage (§9).

### 11.10 Kept stock, moves, «Neu rechnen», the rebuild, the marks

| Path | What it does with a passed-through document |
|---|---|
| `FolderRule::imageProfileFor()` (`Types/FolderRule.php:38-51`) | null as soon as the document's `profile` names a pass-through type of the folder's list — asked FIRST. Without it an animated WebP beside image types would be given an image type by its shape and wait for a computation that can never succeed |
| `DocumentService::needsImageRecompute()` / `waitsForImages()` (`Services/DocumentService.php:1931-1942`, `:1895`), the Drive's bar, «Neu rechnen» | false: nothing waits |
| `SaveService::rebuildVariants()` (`Services/SaveService.php:752`), `bin/dms-rebuild-variants.php` | `skipped`, reason «passed through: nothing to compute», before any profile is resolved. Nothing written, also with `--reencode` and `--id=N` |
| a move into a folder WITHOUT a list | goes as it is; `profile` stays and names what it was stored as. `mediaFile()` keeps answering while the partition defines the type |
| a move into a folder WITH a list (`SaveService::moveRefusal()`, `Services/SaveService.php:1117-1129`) | judged by the rule of §11.4 on the stored file, as an upload would be: taken when the list has a pass-through type for it (its own name first, else the one that names its kind; `profile` is then set to that name — one field, no bytes), else REFUSED with the list's sentence. The same holds for a plain GIF or Lottie file that lay in a folder without a list |
| the mark «Typ passt nicht zum Ordner» | new `Passes\PassMarks::of()`, beside `ImageMarks` and `VideoMarks`: for a document whose `profile` names a pass-through type that the list of its folder does not (or no longer) have. Nothing is rewritten. **It cannot arise by a move** — a move the list does not take is refused, as for a display video (`:1123-1125`) — only when the developer changes the list or the type under stored documents |
| kept stock (`ContentAreas::adopt()`, stage 4) | taken over as it is and marked «Alter Stand», like everything else. A document that already carries a pass-through type is refused while the content partition defines no type of that name that takes its kind — the rule stage 4 built for image and video types (§10), for the same reason: `mediaFile()` reads the type from the partition the document lies in |
| a kept picture clicked in the picker (stage 4) | unchanged: computed to an image type when it is a still picture; a kept GIF is chosen as it is when the list has a pass-through type for it, else it stays not choosable |
| `FolderRules::changeRefusal()` (`Types/FolderRules.php:65`) | `FolderTypeList::same()` compares the pass-through types too: a populated folder is not renamed or moved into another list |

### 11.11 The stages

Three builder-sized stages. Every stage: ask the owner before each test run (which harnesses, why, how
long); one git worktree per builder with its own `composer install`; the durations are the last recorded
runs.

| Stage | Deliverable | Files it owns | Depends on | Harnesses | Not coverable without a browser |
|---|---|---|---|---|---|
| **6a** | **The type, the list, the bytes, the helper.** No screen. `passTypesConfig`, the registry and its errors; the third family in the list and its config errors; the rule of §11.4 on every byte path for `gif`, `webp`, `jpg`, `png`, `mp4`; the record of §11.6; moves, rebuild, marks (§11.10); `mediaFile()`, `MediaSrcset` for a passed picture; `adopt()` | new `Passes/PassType.php`, `PassTypeRegistry.php`, `PassContent.php`, `PassMarks.php`, `MediaFile.php`; `Types/FolderTypeRegistry.php`, `FolderTypeList.php`, `FolderRule.php`, `FolderRules.php` (`ofMissing()` only if the registry's signature moves); `Services/SaveService.php` (`save()`, `saveFromUpload()`, `replace()`, `replaceFromUpload()`, `moveRefusal()`, `rebuildVariants()`), `Services/DocumentService.php` (`move()`: the one field), `Images/MediaSrcset.php`, `helpers.php`, `Content/ContentAreas.php` (`adopt()`), `Ui/DriveControllerTrait.php` (the marks of a row only), `bin/dms-rebuild-variants.php` (the reason) | stages 1 to 4 | `dms-folder-types` (0.8 s: the config errors, the routing table), `dms-upload-types` (0.2 s: a pass-through type never widens the allowlist), `dms-video-types` (2.5 s: an MP4 beside a video type is judged; alone it passes; HEVC passes; a non-film is refused), `content-area-folder` (5 s: `adopt()`). **Further, with the reason:** `dms-image-types` (5.3 s: the list rule for pictures and the rebuild live in the paths it covers — a still JPG beside a pass-through type becomes the image type, a GIF and an animated WebP pass, the rebuild skips), `dms-image-metadata` (0.6 s: the public copy of a passed GIF keeps frames and loop), `dms-active-content` (0.6 s: the static-copy gates are untouched for passed files), `content-media-blocks` (0.2 s: `mediaFile()`, the three helpers' nulls, the block's original), `dms-chunked-upload` (0.4 s: a name a pass-through type takes may begin), `dms-media-invalidate` (4.1 s: the move) | an animated GIF moving on the page; a film playing |
| **6b** | **What a person sees.** The third type line, the refusal with its reasons, the tiles, no window after an upload, the mixed drop, `ImageHint::skip`, the Drive's upload window | `Ui/ImageAdjustTrait.php` (`folderTypeLines()`, `imageHintOf()`), `Ui/MediaSlotTrait.php` (`pickSlotVm()`), `Ui/MediaPickerTrait.php` (`pickItems()` only if a tile needs it), `res/view/templates/partials/uploadImageType.tpl.php`, `Documents/DriveController/_pickSlot.tpl.php`, `_upload.tpl.php`, `res/assets/js/documents/drive.js` (+ min); kernel `shared/src/Upload/ImageHint.php`, `shared/res/assets/js/upload.js` (+ min) | 6a. **`upload.js` is being changed by a parallel builder on 2026-12-31: start after that is merged** | `dms-media-picker` (23 s, a new section: the line, a GIF and a film chosen at once, a still JPG still opens «Bild anpassen», the refusal, `accept`), `upload-component` (0.2 s: `skip`), `js-min-markers` (0.2 s). A kernel file changes: name the harnesses, never `--changed` (TEST-RUN-001) | the three lines in the slot window and in the Drive's window when the target changes; a mixed drop of a JPG, a GIF and an MP4 with the switch on; the warning that no longer appears for a small GIF |
| **6c** (only with §11.13 = `ja`) | **Lottie.** `json` in the closed set; `Passes\LottieDocument`; kind `json` through a list; width and height from the file; the security rule in the docs | new `Passes/LottieDocument.php`; `Passes/PassType.php` (the set), `Passes/PassContent.php` | 6a. Side by side with 6b: no file in common | `dms-folder-types` (0.8 s: the document check — each carrier, depth, size, no Lottie, a re-ordered valid file), `dms-upload-types` (0.2 s), `dms-active-content` (0.6 s) and `dms-active-content-flow` (1.8 s: a public Lottie file never becomes a static copy and is answered through PHP), `file-delivery-policy` (7.3 s: the JSON row of the table, unchanged, proven once more), `dms-media-picker` (23 s: the tile «JSON», only for a field without `accept`) | a Lottie animation playing through the project's player under the page CSP |
| **docs** (with each stage; closed with the last) | [`dms-images.md`](../01-handbook/dms-images.md): a section «Pass-through types (`passTypesConfig`)», `mediaFile()`, the upgrade notes of §11.12; [`documents.md`](../topics/documents.md) `## rules` (the one routing rule, the closed set, `mediaFile()`), [`security.md`](../topics/security.md) (the rule «a pass-through type never widens the allowlist», Lottie), a line in the ADR-016 addendum 2026-12-29 (PROPOSED), `CHANGELOG.md` | docs | — | the groups `dms`, `content` and `js` ONCE on the merged tree; `npm run docs:check` | the list of §11.12 on a real installation |

**Side by side:** 6a alone. Then 6b ‖ 6c.

**What stage 6a must not do:** change what a list WITHOUT a pass-through type does (every existing
assertion of `dms-folder-types`, `dms-image-types`, `dms-video-types` stays as it is), touch
`DeliveryPolicy`, `UploadTypes::STATIC_SAFE` or `materialize()` (the delivery needs no change), or let a
pass-through type be read from the request.

### 11.12 Upgrade notes and the manual check list

**What a project has to do.** Nothing, as long as it defines no pass-through type: every list behaves as
before. To use one:

1. Write `passTypesConfig.inc.php` in the override tree (§11.3) and name the type in the area's list.
   A name must not exist in `imageProfilesConfig` or `videoTypesConfig` of the partition.
2. Beside a video type the pass-through type must not name `mp4`, beside an image type not `jpg` / `png`;
   the config says so at the first request.
3. A template that renders a field of such an area asks `mediaSrcset()`, then `mediaVideo()`, then
   `mediaFile()` (§11.7). A field that shall take a Lottie file has no `accept`.
4. For Lottie: the project brings its own player script from its own origin, in a build without
   expressions, and keeps the page CSP free of `unsafe-eval`.
5. A plain film in the picker is limited by the server's upload limit (`upload_max_filesize`,
   `post_max_size`); a larger one is uploaded in the Drive.
6. Files that lie in the area's folder from before keep their record; a GIF stored there as kept stock is
   chosen as it is once the list has a type for it.

| What | Where to click | What to expect |
|---|---|---|
| The type line | «home» › Teasers › a field without `accept` › «Auswählen …» | Three lines: «Bildtyp: …», «Videotyp: …», «Unverändert: Animation · GIF, JSON · bis 3 MB» |
| A GIF passes | Drop an animated GIF there | Stored, the window closes, the field shows it. No «Bild anpassen». On the page it moves |
| A still picture is still typed | Drop a JPG there | «Bild anpassen» (or stored at once with the switch off), type «Teaser Bild» |
| A film is still checked | Drop an MP4 that fits no size of «Teaser Video» | Refused with the video type's reasons; it does NOT pass as an animation |
| The contact film | «kontakt» › Film › «Auswählen …», drop an MP4 of any size, also an HEVC one | The line «Unverändert: Film · MP4 · bis 40 MB». Stored and chosen at once, no «Video zuordnen» |
| Not a film | Rename a text file to `.mp4`, drop it there | «Das ist kein MP4-Video.» |
| Too large | A GIF above the type's limit | «Animation: grösser als 3 MB.» |
| Lottie (stage 6c) | Drop a Lottie JSON into the teasers field without `accept`; then one with an expression | The first is stored, tile «JSON»; the second: «Die Animation enthält Skript (Expressions).» |
| The image field | The teasers' image field (`accept: image`) › «Auswählen …» | Pictures and the GIF; no film, no JSON |
| The Drive | Drive › `Inhalte › home › teasers` | The GIF with its preview, no bar «… warten auf neue Fassungen», no mark |
| A changed config | Remove `animation` from the list, reload the Drive | The GIF carries «Typ passt nicht zum Ordner»; the page still shows it |
| The config error | Write `'home/teasers' => ['teaser-video', 'film']` | An error page that names the path, both types and the sentence of §11.3 |

Invisible, with the harnesses: the routing table, every config error, the Lottie check, that no static
copy of a JSON is written, the rebuild that skips, the three helpers' nulls.

### 11.13 The one question for the owner — answered 2026-12-31: `ja`

**Lottie through a pass-through type: `ja` or `später`?**
A Lottie file is not a picture but a description that a script of the project draws. The framework can
check the three known ways such a file makes a player run or load foreign code (§11.5) and delivers it so
that it is never a page. It cannot vouch for the player a project chooses.
`ja` = stage 6c is built with these checks; the project is told to use a player without expressions.
`später` = stages 6a and 6b only: GIF, animated WebP and a plain MP4 pass; a Lottie file stays possible
only in a folder without a list, as today.
Recommendation **ja**: the check is strict and small, the file is inert in delivery, and without it the
one area that needs a Lottie file would have to give up its list — and with it the types of its pictures.

### 11.14 Read this way — say if wrong

- A pass-through type names file kinds from a fixed set; a project cannot let anything else pass.
- A still JPG, PNG or WebP never passes in a folder that has an image type; a film never passes in a
  folder that has a video type. The config refuses a list that claims otherwise.
- «Unchanged» means the stored bytes. The public copy of a picture is without metadata, as for every
  picture.
- An HEVC film passes through a pass-through type. A file that is no film does not.
- A GIF is a picture for `accept: image`, a passed film a video for `accept: video`; a Lottie file needs
  a field without `accept`.
- «Aus dem Drive» does not offer animations or plain films.
- A plain film in the picker is one request; a pieces transport for it is later.
- The mark «Typ passt nicht zum Ordner» on a passed file comes from a changed config, never from a move:
  a move the list does not take is refused.

### 11.15 As built

Not seen in a browser. Every rule below was proven by switching it off in the code (the named check went red) and on again.

#### Stage 6a — 2026-12-31

The five classes of `Passes/`, the third family in `Types/*`, the byte paths of `SaveService`, `mediaFile()`. Harnesses:
`dms-folder-types` (A, P), `dms-upload-types`, `content-area-folder` (H), `content-media-blocks`. Where it differs:

- **The one rule is `FolderTypeList::passTypeFor($ext, $still)`,** not `routeFor()`: null = the image and video types judge the
  file. Whether a picture stands still is read from its content, only where it decides. `Imaging\Probe` reads no GIF; its frames are
  counted by the metadata stripper (`GifStripper::strip()` returns them), so a GIF whose public copy could not be made does not pass.
- **A still GIF beside image types is refused** (§11.4). A move of one is refused too.
- **What a document was passed through as is read from the partition, not from the folder's list**
  (`DocumentService::passTypeOf()`): such a file is not computed either in a folder without a list or after the list has lost the type.
- **A replaced file must be one the entry's own type takes;** also a JPG on the entry of an animation is refused.
- **A move into a list with image types** takes a passed still JPG / PNG / WebP: its type goes, the picture is computed as an image type.
  The other way round the image record goes; the files of the old sizes stay in the store and are not shown.
- **A kept GIF clicked in the picker** gets the pass-through type and loses its mark; no byte changes.
- **`UploadTypes::PAGE` became public:** the config error for `svg` / `html` / `js` names its reason from that one list.
- `ImageAdjustService`, `UploadService::copyFrom()` and `MediaSources` know the third family too: a passed file is neither adjusted nor
  offered in «Aus dem Drive».

#### Stage 6b — 2026-12-31

As planned: the line «Unverändert», no window after the upload, `ImageHint::skip`, the Drive's upload window, the help texts. Harnesses:
`dms-media-picker` (P), `upload-component`, `js-min-markers`. To know:

- **`skip` goes by the extension.** A still WebP that is too small or transparent gets no hint before it is sent where a
  pass-through type names `webp`; the server decides as before.
- **`skip` in `upload.js` and the changing lines in `drive.js` were not run in a browser:** the harness reads the attribute and the source.

#### Stage 6c — 2026-12-31

`json` in the closed set, `Passes\LottieDocument::read()` (the plan says `inspect()`). Harnesses: `dms-folder-types` (A, P),
`dms-upload-types`, `dms-active-content`, `dms-active-content-flow` (A), `file-delivery-policy` (unchanged), `dms-media-picker` (P).
The sources were read 2026-12-31: the specification (lottie.github.io/lottie-spec/latest), the format as exporters write it
(lottiefiles.github.io/lottie-docs), the player's source (github.com/airbnb/lottie-web, `player/js`: `ExpressionManager`,
`FontManager`, `imagePreloader`, `AnimationItem`, `HBaseElement`). Where it differs:

- **More carriers than the three of §11.5 are refused:** `segments` (further files of an animation), an asset of the type «data
  source», an asset's `u` also beside an embedded picture, `tg` (the HTML element of a layer), markup in any text, any other
  text that is an address or holds `url(`, and an address as a list, which a player joins to one. Only the words of a text layer
  and the root's `meta` may name an address.
- **`v` may be missing:** the specification does not have it (its member is `ver`); as anything but a text it is refused.
- **An embedded picture must be marked as one** (`e` = 1): without it the player reads the text as a file name.
- **A JSON that the server sniffs as plain text is taken too;** what is stored is always `application/json`. A moved file gets the
  MIME and the size of its content.
- An uploaded file that reads as a page is refused before the check, by the folder's own sentence without the reason.

#### After the review — 2026-12-31

- **An overwrite in a folder WITHOUT a list was not judged,** although the entry kept its type and `mediaFile()` its answer. Now the
  entry's type reads the new file on both byte paths and refuses what it does not take. Where the partition does not know the
  recorded name (another partition, a type gone from the config), the file is stored and the name goes. A move into a
  folder with a list judges the file as before; `adopt()` takes a file whose name no type knows as a plain file.
- **An address in a Lottie file was refused only as text.** `fPath` and `u` with `true`, a number, a list or an object passed; a player
  joins them to an address too. Now anything but null and the empty text is refused, also an asset's `p` that is no
  text, and `assets` that are no list.
- **«Animated» is a claim of the file** and stays so: DMS-PASS-CLAIM-001 in [`documents.md`](../topics/documents.md).
