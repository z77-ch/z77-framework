# Bauplan — the field decides the type (image types and video types, module-dms)

> **WITHDRAWN 2026-12-29 — do not build from this plan.** It rests on a misreading of the owner: the
> main session took his objection to «one folder = one type» as «the FIELD decides the type, the
> folder is storage only». He stated his model the same day, step by step, and it is the opposite at
> the root: **the folder is the key to the config**; what he wanted changed is that the assignment is
> written in the config by folder path with placeholders and that one folder may allow several types.
> The valid plan is [`folder-key-bauplan.md`](folder-key-bauplan.md) (documents.md
> DMS-FOLDER-KEY-001). This file stays as the record of the misreading; its code inventory (§4) was
> read correctly and was used again there, its model (§2), stages (§5) and questions (§9) are void.

**Status:** `[PLAN]` — 2026-12-29. Nothing of it is built. Written after the owner overturned the base
rule «one slot = one folder, the folder's profile names the type» the same day. Recorded in
[`documents.md`](../topics/documents.md#pending) → `## pending` → DMS-FIELD-TYPE-001.
**Supersedes in part:** [`image-tool-bauplan.md`](image-tool-bauplan.md) (owner decision 4 and what
follows from it), [`video-type-bauplan.md`](video-type-bauplan.md) (owner decision 1, board decisions
D3 Drive half, D10, D11, the list «assumed and built») and point 6 of the
[ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md) addendum 2026-12-27.
Everything those plans say about the computation, the probe, the record, the window, the poster and
the delivery stays.
**Read in the code for this plan (worktree `video-type` = main + stages 1–5 of the video plan):**
`SaveService` (`resolveProfile()`, `effectiveProfile()`, `effectiveVideoType()`, the gates),
`FolderService::setProfile()` / `move()`, `DocumentService` (move, restore, marks, recompute),
`ImageMarks`, `VideoMarks`, `MediaSrcset`, `MediaVideo`, `ImageAdjustService`, `VideoTypeService`,
`ChunkedUploadService`, `UploadService`, `Ui\MediaField`, `Ui\MediaPickerTrait`,
`Ui\ImageAdjustTrait`, `partials/mediaField`, `partials/uploadImageType`, `Content\ContentDocuments`,
the kernel's `partials/blockEditor`, `VariantRebuild`.

---

## 1. What the owner said (2026-12-29)

A project list is shown as tiles. A tile is upright or landscape. A tile is an image or a video. A
tile hangs on a project; the project carries further images and videos. ONE folder per project record
holds all of it: pictures in several formats (2500 × 1500, 550 × 800, 1100 × 1600) and videos. «It
must be very simple. If we have wrong rules, we change them.»

- **Rule 1 — the field decides the type.** The field (the slot in a backend record) says which type or
  types it wants. The controller opens the picker and sets everything for the person: the folder (the
  record's storage) and the types. A person never chooses a folder in a picker.
- **Rule 2 — the config says what can go into the storage.** Per partition the list of image types and
  video types, as `imageProfilesConfig.inc.php` is keyed already. A field picks one or several.
- **Rule 3 — the folder is storage only.** In the Drive a file is a file: its kind is recognised at
  upload as today; what is not recognised is simply a file. An upload in the Drive creates NO display
  asset. Display assets arise through a field. A folder is assigned no type.

**Still valid, not reopened:** the server converts no video; one finished MP4 per configured size; a
missing size falls back (fills the container, a `contain` type keeps its bars); the size check per
`fit`; MP4 / H.264 only, HEVC refused with a hint; `media` per size in the config; one window, the
poster taken by JavaScript, «Poster ändern» on demand; one run = one video; the name field; a size
added later goes to the field's video (empty field = a new video), the size preselected by the
dimensions and changeable; editors work through the picker only; the kernel `upload.js` opt-in mark;
a video camera as the icon of all videos; marks as short text. For images: the three levels of
quality and sharpening, the computation in the upload request, the lock, «Bild anpassen», «Neu
rechnen», the previews, the public clean copy, «no `format` = as today».

## 2. The model

**Three things, each with one job.**

| Thing | Job | Where |
|---|---|---|
| **Type** | what is computed or checked: sizes, format, `fit`, `media` | config, per partition (unchanged files) |
| **Field** | which types it takes and where the record stores its files | the host's field descriptor → `partials/mediaField` |
| **Document** | which type THIS file was made for, with its record | `Document.profile` + `Document.image` / `Document.video` (exist) |

The folder drops out of the list. It keeps only what a storage place has: name, rights, delivery
mode — and, for projects that have not switched, the legacy size ladder (§2.7).

### 2.1 Where the type is stored

On the document, where it already is: `Document.profile` holds the type's name, `Document.image`
(image type) or `Document.video` (video type) holds the record. Nothing new is stored.

- **Typed image** = `image` not empty AND `profile` names an image type of the document's partition.
  This is today's `MediaSrcset::imageTypeOf()`; it becomes the ONE predicate, also for the marks, the
  adjustment and the rebuild, which ask the FOLDER today.
- **Display video** = `video` not empty (`Document::isDisplayVideo()`); its type is `profile`, read as
  `MediaVideo::typeOf()` reads it today.
- **Plain file** = neither. `profile` then names the legacy profile its previews were made with, or
  nothing, exactly as before the image tool.

So the delivery side needs no change of principle: both helpers resolve by the document already. What
changes is the WRITE side (who names the type) and everything that compared a document with its
folder.

### 2.2 One document has one type

Judged: three ways to answer «the same picture is wanted by the tile field and by the gallery field».

| Way | What it means | Cost | Verdict |
|---|---|---|---|
| **A. One type per document; another type = a typed copy** | «Als Kachel hoch verwenden» stores a second document beside the first: the same original, its own slug, its own crop, its own sizes | One new save path (the stored original through the existing typed save), one picker action. The original lies twice on the disk; two entries with the same name in the folder, told apart by their type line | **Recommended** |
| B. One type per document; another type is refused | The person uploads the file again through the second field | Least code, but the duplicate check (name + checksum) must then let the same bytes pass per type — which is way A by hand | Same result, one click more |
| C. Several renditions per document | Rows keyed by type and size, one crop record per type, `mediaSrcset($path, $type)`, the field stores id AND type | Address format, `Document.image`, `ImageMarks`, `ImageAdjustService`, the rebuild, `MediaSrcset`, the content blocks and every harness of stages 3–5 change; a record that held one id holds two values | Not recommended: it reopens what is built for a case a copy solves |

Why a copy is safe where «compute in place» is not: a file that is already used somewhere keeps its
bytes, its sizes and its addresses. Typing it in place would drop its legacy sizes (old `/media`
addresses answer 404), change what an untyped field shows for it, may force a new slug, and needs
`manage` on a file the editor often does not own. The copy needs only `read` on the source and `write`
on the folder, and touches nothing that exists.

The same path answers the second question — **an image that lies in the folder as a plain file and is
chosen through a typed field**: it is not chosen, it is USED: one click computes a typed copy for the
field's type (centre crop, mark «Ausschnitt automatisch»), in that request, under the lock. Then
«Bild anpassen» opens over the picker for it, by the `dms-adjust` command the picker's upload uses
already; after «Übernehmen» the grid reloads and the person chooses the new picture. Crop, format,
sharpening and quality live on the copy.

The owner decides between A, B and C (§9 Q1). The rest of this plan assumes A; B is A without the
action; C is a different plan.

### 2.3 The field hands the types to the picker

`partials/mediaField` gains ONE parameter, `types`: a list of type names of the root's partition,
image types and video types mixed (`['kachel-hoch', 'kachel-quer', 'kachel-video']`). `root` is the
record's folder, set by the controller. `accept` stays for untyped fields (`''`, `image`); with
`types` it is derived (image types → images, video types → videos) and not passed.

The picker's address is visible to the client. Three ways were judged:

| Way | Verdict |
|---|---|
| Signed parameter (HMAC over root, types, public) | Not needed. A forged `types` can only name another type of the SAME partition (the server checks every name against the registry of the shown folder's partition, an unknown one refuses the request as an unknown `accept` does today), into a folder the session may write anyway. The config says what may lie there (Rule 2); the forger gains nothing but a document his own record then refuses |
| Server-side field registry (the address carries a field key) | Every host module would have to register its fields in a second place beside its form — against Rule 2 (one source) for no gain over the next line |
| **Re-judgement at the host's save** | **Chosen.** It is the rule that exists (MEDIA-PICK-001: «the picker's checks are the convenience, not the gate»), widened by the type |

**The gate is one shared predicate**, `MediaField::refusal(int $id, array $spec): ?string`, called by
every host's save with the SAME descriptor array it rendered the field with (`root`, `types` or
`accept`, `public`): the document exists and is readable for the session; lies inside `root`; with
`types`: is a typed image or a display video whose `profile` is one of them and is defined in its
partition; with `public`: is delivered publicly. `ContentDocuments::refusal()` becomes a call to it.
The picker's own choice (`pickChoose()`) asks the same predicate. A host that forgets the call stores
a wrong type — this is the residual risk, and the reason for ONE helper instead of a recipe.

What the server checks in the picker, per request, from nothing but its own data: the root resolves
(find-only), every name in `types` is a type of the root's partition, the folder is inside the root,
`write` for an upload, `read` for a «verwenden», the public rule. The browser never sends a size, a
format or a path — only type NAMES the config knows.

### 2.4 A field with several types — who decides

- **Image or video:** the file. The sniffed kind decides (for a video the MP4 probe, as today).
- **Which of several image types (upright or landscape):** the picture's shape. The server takes the
  type whose aspect is nearest to the picture's; a type without a fixed aspect counts as a match; a
  tie goes to the order of the field's list. Nobody is asked at the upload — ten pictures at once stay
  ten pictures without a question, as decided for the image tool.
- **The person corrects it in «Bild anpassen»:** when the field has more than one image type the
  window shows one select «Bildtyp» above the frame; changing it changes the frame's shape and, with
  «Übernehmen», the document's type. This is the only place a type changes after the save, and only
  among the types the window was opened with (each checked against the partition again). The Drive's
  «Bild anpassen» shows no such select.
- **Which of several video types:** the type whose sizes take the most files of the run (`VideoType::sizeFor()`
  per file), a tie by the field's order; the window «Video zuordnen» shows the select «Videotyp» when
  the field has more than one. Changing it re-runs the assignment on the server.

Whether the person should rather choose at the upload is §9 Q4.

### 2.5 The picker with a typed field

- It shows the root folder — the record's storage. (The tree below a root stays as it is for fields
  whose root has subfolders, e.g. the content editor's partition; a controller that hands a record's
  folder gets exactly one folder.)
- The grid shows: documents of one of the field's types → choosable; images of another type or
  without one → with their type line («Galerie», «Datei») and the action «Als Kachel hoch verwenden»
  (§2.2; with several image types the shape decides, §2.4); other kinds are not shown. A plain video
  in a video field: §9 Q6.
- A typed picture the person may `manage` gets the tile action «Anpassen …» — editors reach «Bild
  anpassen» through the picker only, and today only right after an upload.
- The upload form shows «Bildtyp: Kachel hoch · 550 × 800 · WebP» per type of the field (the line of
  `partials/uploadImageType`, fed from `types` instead of the shown folder), the switch «Bilder einzeln
  anpassen», and the `ImageHint` of the least demanding type. The upload sends the type names the form
  was rendered with; the server picks per file (§2.4) and stores through the existing explicit path:
  `SaveRequest::$profile` set → `SaveService::resolveProfile()` strict (unknown → refused). That path
  exists since the first profiles and is what importers use.
- Same name, same bytes already in the folder: with one of the field's types → «schon vorhanden», the
  existing one is offered; plain or of another type → the typed copy is made instead of a refusal. The
  duplicate and the name conflict of a typed upload look at documents of the SAME type only.

### 2.6 The Drive

- **Upload:** a file is a file. No «Bildtyp: …» line, no «Bilder einzeln anpassen», no video slot. The
  kind is sniffed as today; the previews `s` / `m` and — in a legacy project — the folder's legacy
  sizes are made as today; a video gets its poster as today.
- **A typed document lying in a folder** is shown as what it is: its type in the details («Bildtyp:
  Kachel hoch», «Videotyp: Slider · Mobile · 768 × 1024, …»), its marks, and its document-bound
  actions. «Bild anpassen …» and «Neu rechnen» stay (they never needed the folder, only asked it for
  the type). An overwrite by name keeps the document's type (centre crop again, the choice kept, as
  built). An ordinary overwrite of a display video stays refused.
- **A display video in the Drive — proposal:** ONE action «Video zuordnen …» on the selected video
  (details and ⋮), admin, opening the same window for that document (`VideoTypeService::stateOf()`):
  add a size, replace one, change the poster. A separate «Grösse ergänzen» is not needed, the window
  does it. An admin needs this way in: a record's video is repaired without knowing which record
  holds it. No upload of a NEW display video in the Drive (Rule 3). §9 Q5.
- **Folder dialog:** the field «Bild- oder Videotyp» is not built; the existing field «Bildprofil»
  lists legacy profiles only (§2.7).

### 2.7 What happens to the folder profile

`Folder::$profile` stays, for ONE purpose: the legacy size ladder of projects without image types
(«no `format` = as today», image-tool decision 8). Removing it would change every such project at the
next upload.

- `FolderService::setProfile()` accepts a LEGACY profile only (no `format`, no video type); the
  dialog's select lists only those and is hidden when the partition has none.
- `SaveService::resolveProfile()` without an explicit profile: the folder's effective profile when it
  is a legacy one, else the partition's `default` when it is a legacy one, else none. An image type is
  never resolved automatically. A `default` that carries `format` throws at load: nothing could ever
  assign it.
- **Migration: none for data.** A folder that still stores the name of an image type or a video type
  is read as «no assignment» (the lenient rule that exists for a name the config lost). The rebuild's
  trial run lists such folders once, so the name can be cleared by hand; nothing breaks if it stays.
- **Documents stored as image types since 2026-12-28:** they carry `profile` and `image` — they ARE
  typed documents of the new model, delivered and adjusted as before. Nothing is recomputed.
- **At risk:** an installation that configured a `format` profile AND assigned it to a folder after
  2026-12-28. Its pictures stay; a NEW Drive upload into that folder is no longer computed as that
  type. The reference project on `next` has no image type configured: nothing is at risk there.
  Display videos exist on this branch only.

Whether the legacy assignment should go as well is §9 Q2.

### 2.8 Delivery

- `mediaSrcset()` and `mediaVideo()` resolve by the document's own type today (`MediaSrcset::imageTypeOf()`,
  `MediaVideo::typeOf()`: `Document.profile` in the document's partition). **No change of the rule.**
  With one type per document there is no «which type» to ask.
- Both results gain `type` (the name): a tile that may be upright or landscape must know which it got.
  A field that takes an image or a video is rendered as `mediaVideo($path) ?? mediaSrcset($path)` —
  `mediaVideo()` answers null for everything that is no display video. No new helper.
- Public materialisation, the clean public original, `publicUrl()`, the `?v=` token and the ETag
  (`<checksum>-<variant>-<sum>`) work per document and its rows: unchanged.

### 2.9 Marks, move, copy, rebuild

| Piece | Today | New |
|---|---|---|
| `ImageMarks` / `VideoMarks` | compared with the folder's effective type | compared with the document's OWN type. «Ausschnitt automatisch», «Farben nicht umgerechnet», «Kleiner als Bildtyp», «Fassungen fehlen», «Grösse … fehlt», «Kleiner als Videotyp», «Standbild fehlt» stay |
| «Bildtyp / Videotyp des Ordners geändert» | moved, folder moved, folder profile changed | **gone.** One mark replaces both: «Typ nicht mehr konfiguriert» — the document's type name is no longer in its partition's config |
| Move of a document inside a partition | recompute, mark, refusals by folder type | metadata only. Nothing is recomputed, nothing refused |
| Move to another partition (document or folder) | — | the type list is per partition: refused when the target partition does not define the document's type by the same name («Die Ablage … kennt den Bildtyp … nicht»). Same name, other sizes: allowed, the marks «Fassungen fehlen» / «Kleiner als …» and «Neu rechnen» take over. §9 Q3 |
| Restore from the trash | gate by folder type | no gate |
| Slug | unique regardless of the extension «in a folder whose effective profile is an image type» | unique regardless of the extension **in a partition that defines at least one image or video type** — two documents of one folder must never share `foto.t1100.webp`, whoever is typed. One predicate on the registry; `resolveSlugCollisionsIn()` after a folder move uses it too |
| Rebuild (`dms-rebuild-variants`) | the folder's effective profile decides; a folder that became an image type converts its pictures | a typed image follows ITS type (decided by the record, as built); a plain image follows the folder's legacy ladder as before the image tool; no conversion. `--reencode`, `reason`, `collision` rows stay. A type that lost its `format` in the config: its documents return to legacy variants (gap 5a, as built). Videos stay skipped |
| «Neu rechnen» (window, waiting bar) | after a bulk move, a folder move, a folder's profile change, missing sizes | after a config change only (a size added or enlarged) and for «Fassungen fehlen» |

### 2.10 Config

Unchanged: `imageProfilesConfig.inc.php` and `videoTypesConfig.inc.php`, both `partition → type →
sizes`. The rule that a name is unique across both files of a partition stays and now carries more
weight: a field lists names, the registry says which kind each is. **Nothing more is needed** for «the
config says what can go into the storage» — no path patterns, no folder rules: which folder a record
uses is the controller's business, which file kinds a partition takes stays the installation's
allowlist.

## 3. Flows

**Upload through a field (image).** Controller renders the field with `root` and `types` → «Auswählen
…» opens the picker on that folder → the person drops pictures → per file the server picks the type
(§2.4), probes, stores, computes (the built path, entered with an explicit type) → with the switch on,
«Bild anpassen» opens per picture → the person chooses → the host's save calls `MediaField::refusal()`.

**Upload through a field (video).** As decided for stage 6 of the video plan, with one change: the
type comes from the field's `types` (new video) or from the document (the field holds a display video
→ the upload adds to it). `chunk-begin` carries the type names; the staging probes; ONE window opens.

**A file from the folder.** «Als … verwenden» → typed copy → «Bild anpassen» → choose (§2.2).

**Drive.** Upload = a file. A typed document is adjusted («Bild anpassen …», «Video zuordnen …»),
moved, deleted and restored as any document.

## 4. Change inventory

Size = lines touched in `src` / templates / scripts, rough; tests are listed apart.

### 4.1 Image tool (on main: stages 1–5 and the picker upload)

| Unit | Verdict | What | Size |
|---|---|---|---|
| Stage 1 — package `z77/imaging` (`packages/imaging`) | **keep, untouched** | — | 0 |
| Stage 2 — `ImageProfile`, `ImageTypeDefaults`, `ImageChoice`, `ImageOutputSettings`, `ImageProfileRegistry`, health check `dms.imaging` | **keep**, two additions | `default` with `format` throws; `hasTypes($ident)` for the slug rule | +25 |
| Stage 3 — `Document.image`, `ImageTypeRenderer`, `ComputationLock`, the typed save (`typed()`, `imageTypeVariants()`), refusals before storing, ETag, old-ext blobs | **keep, untouched** | — | 0 |
| Stage 3 — `SaveService::resolveProfile()` / `effectiveProfile()` | **change** | automatic resolution answers legacy profiles only; a typed save is entered by `SaveRequest::$profile` | ~30 |
| Stage 3 — replace paths (`replaceFromUpload()`, `replace()`), `showOriginalIn()`, `dropImageRecordIn()`, `uniqueSlug()` | **change** | the document's type instead of the folder's; the slug predicate | ~50 |
| Stage 3 — `SaveService::rebuildVariants()` / `rebuildImageType()`, `VariantRebuild`, `bin/dms-rebuild-variants.php` | **change** | type from the record; conversion by folder removed; trial run lists folders with a stale type name | ~60 |
| Stage 3 — `ImageMarks` | **change** | signature: the document's type; `TYPE_CHANGED` → «Typ nicht mehr konfiguriert» | ~30 |
| Stage 3 — `DocumentService`: `needsImageRecompute()`, recompute inside `move()`, `resolveSlugCollisionsIn()` by folder type, `effectiveProfiles` cache | **remove / shrink** | move is metadata only; one cross-partition check comes | −90 / +40 |
| Stage 4 — `MediaSrcset`, `mediaSrcset()`, `MediaBlockRenderer` | **keep**, one key | `type` in the result | +10 |
| Stage 5 — `ImageAdjustService`, `ImageAdjustTrait`, `_adjust.tpl.php`, `image-adjust.js`, preview, throttle, stale-edit stamp | **keep**; small change | `typeOf()` reads the document; optional `type` among the given ones (§2.4), the select in the window | ~90 |
| Stage 5 — «Neu rechnen» (`recomputeImageAction`, `waitsForImages()`, the window) | **keep**; fewer triggers | the triggers after a bulk move, a folder move and a profile change go (`DriveControllerTrait` around the edit and move actions) | −50 |
| Stage 5 — Drive upload window: «Bildtyp: …» per target, switch «Bilder einzeln anpassen», `treePicker` `attrs`, the follow code in `drive.js` | **remove** from the Drive | `_upload.tpl.php`, `DriveControllerTrait` (folder options), `drive.js` (+ minified) | −90 |
| Stage 5 — folder dialog field «Bildprofil», `FolderService::setProfile()` | **change** | legacy profiles only | ~20 |
| Picker upload (`MediaPickerTrait`, `_pick.tpl.php`, `partials/uploadImageType`, `ImageAdjustTrait::folderImageType()`) | **change** | the type line, the hint and the save come from the field's `types`, not from the shown folder; `folderImageType()` goes | ~120 |
| `Ui\MediaField`, `partials/mediaField`, `media-field.js`, `ContentDocuments`, kernel `partials/blockEditor` | **change** | `types`; `MediaField::refusal()`; the descriptor key `types` | ~150 |
| New: typed copy («verwenden»), tile action «Anpassen …» | **new** | `SaveService` (one method on the stored original's path), `MediaPickerTrait`, `_pickGrid.tpl.php` | ~180 |

**Tests of the image tool.** `imaging` (80), `dms-variant-quality` (104, the legacy proof): untouched.
`dms-image-types` (191 assertions): A–F stay; **G «Saving into an image type»** keeps its assertions,
its fixtures name the type on the request instead of on the folder; **H «Move, folder profile,
recompute» dies** and is written anew (a move changes nothing; the cross-partition refusal); **I
«Rebuild»** loses the conversion of a folder that became a type. `dms-image-adjust` (90): fixtures
(`profile` on five folders → on the documents), F (gap 5a: the trigger becomes «the type lost its
`format`», not `setProfile(8, 'alt')`), **G «the slug on a move» is rewritten** for the new predicate;
A–E and H stay. `dms-media-picker` (118): the part on an image-type FOLDER (folder «Kacheln») is
rewritten for a typed FIELD; new sections for `types`, the forged name, «verwenden», the save gate.
`content-media-blocks`: stays (its documents carry `profile` themselves); `content-media-editor`:
gains the descriptor's `types`. `upload-component`: the Drive's hint assertions go.

### 4.2 Video types (branch `video-type`: stages 1–5)

| Unit | Verdict | What | Size |
|---|---|---|---|
| Stage 1 — poster of plain videos (`storeBytes()`, `saveGenerated()`, `replaceUpload()`, `replaceBytes()`) | **keep, untouched** | — | 0 |
| Stage 2 — `Mp4Probe`, `VideoInfo`, `VideoRefusal` | **keep, untouched** | — | 0 |
| Stage 3 — `videoTypesConfig`, `VideoTypeRegistry`, `VideoType`, `VideoSize::judge()` | **keep, untouched** | the load checks stay, the name clash with image profiles too | 0 |
| Stage 3 — `FolderService::setProfile()` taking a video type, «only empty folders», `holdsFilesUnderProfile()`, `VideoType::lockedRefusal()` | **remove** | a folder gets no video type | −70 |
| Stage 3 — `SaveService::effectiveVideoType()`, `videoTypeOf()`, the null answer of `effectiveProfile()` in a slot, `needsImageRecompute()` in a slot | **remove** | replaced by a lookup by name (`videoTypeNamed($ident, $name)`) | −40 / +15 |
| Stage 4 — `Document.video`, `VideoSet`, `VideoFile`, `saveVideoSet()`, `changeVideoSet()`, `replaceVideoPoster()`, posters, activity event, `mimeForExt()` | **keep, untouched** | — | 0 |
| Stage 4 — `VideoTypeService` | **change** | `typeOf($folderId)` → the type by name: from the validated field types for a new video, from `Document.profile` for a stored one; `state()` takes the type names; the «type changed» branches of `stateOf()` / `applyTo()` go | ~80 |
| Stage 4 — `ChunkedUploadService::stage()` / `frame()` and its slot closure | **change** | the upload names its type at `chunk-begin`, checked against the folder's partition | ~40 |
| Stage 4 — gates in `SaveService`: `assertNoNewVideo()`, `imageFolderRefusal()`, `assignedImageType()`, `imageTypeNamed()`, `folderRefusal()`, `folderMoveRefusal()`; the slot branches at the head of `save()` / `saveFromUpload()`; `UploadService::store()` «in a slot the probe decides» | **remove** | `saveSingleVideo()` stays, reached only with an explicit video type (importers, `VideoTypeService::store()`); the display-video half of `assertReplaceable()` stays | −170 / +25 |
| Stage 4 — `DocumentService`: the `folderRefusal()` calls in `move()` and `restore()`, `assertFolderMayMove()`, `FolderService::move()` asking it | **remove** | the cross-partition check of §2.9 replaces all of them | −40 |
| Stage 4 — `VideoMarks`, `DocumentService::videoMarks()` | **change** | the document's type; `TYPE_CHANGED` as for images | ~20 |
| Stage 5 — `MediaVideo`, `VideoSize::standIn()`, `mediaVideo()` | **keep**, one key | `type` in the result | +5 |
| Stage 6 (NOT built) | **built on the new rule** (§5 stage 4) | D1, D2, D4, D5, D6, D8, D9 and the picker half of D3 stay; **void:** D10 (folder field), D11 (a folder keeps its video type), the Drive half of D3 as a separate action, the upload into a slot in the Drive, the notes «Dieser Ordner nimmt nur Videos auf» / «… hat keinen Videotyp» | — |
| «Assumed and built, awaiting the owner's confirmation» (five points) | **void, all five** | they are rules about folder types | — |

**Tests of the video branch.** `dms-mp4-probe` (125), `dms-video-poster` (38): untouched.
`dms-video-types` (289): A «config» and B «size check» stay; **C «The folder» dies** (assignment,
inheritance, empty-folder rule; about 165 lines) and is replaced by a short «the type is named by the
caller»; D–G (new video, changed, same name, re-check list) keep their assertions, the fixtures name
the type instead of a slot folder; **H «The gates» dies** except the refusal of an ordinary overwrite
of a display video; I «Rights» stays; **J «Another type» dies** (a move into another slot).
`dms-video-delivery` (80): stays, the folders of its fixtures lose their `profile`; in E «the video
moved» only the config half remains.

### 4.3 Untouched altogether

`packages/imaging`; `Images\Metadata\*`, `ExifOrientation`, `GdImageProcessor`, `VariantSpec`,
`ImageTypeRenderer`, `ImageAdjustPreview`, `ComputationLock`; `Mp4Probe`, `VideoInfo`, `VideoSet`,
`VideoSize`, `VideoType`; the cores of `MediaSrcset` and `MediaVideo`; `Blob\*`; public
materialisation, `publicOriginalPath()`, `OutputController`, ETag and token; ACL, delivery mode,
ZIP, chunked download; the legacy path of every project without `format`.

## 5. Stages

Every stage: ask the owner before each test run (which harnesses, why, how long); commit with the
manual check list. One git worktree per parallel builder, with its own `composer install`; the
merging session runs the runner on the merged tree and registers new harnesses in `tests/groups.php`.
Kernel files (`upload.js`, `blockEditor`) are in stages 2 and 4: name the harnesses, never `--changed`
(TEST-RUN-001).

| Stage | Deliverable | Files it owns | Depends on | Harness | Owner checks by hand |
|---|---|---|---|---|---|
| **0** | §9 answered. ADR-016 addendum 2026-12-29 drafted (PROPOSED): the type on the document, the field names it, the folder stores. Board: the picker of a typed field (type lines, «Als … verwenden», «Anpassen …», the select «Bildtyp» in «Bild anpassen»), agent-checked against `backend-screen.md` and the existing picker board | docs, canvas | — | — | The board |
| **1** | **The type on the document.** Automatic resolution legacy only; typed save by the explicit type; replace, rebuild, marks and adjustment read the document; every folder-type gate removed (§4); the cross-partition check; the slug predicate; `setProfile()` legacy only; `VideoTypeService` and the staging by type name; `type` in both helper results | `Services/SaveService`, `DocumentService`, `FolderService`, `UploadService`, `ChunkedUploadService`, `VideoTypeService`, `ImageAdjustService`, `VariantRebuild`, `Images/ImageMarks`, `Images/ImageProfileRegistry`, `Images/MediaSrcset`, `Videos/VideoMarks`, `Videos/MediaVideo`, `bin/` | Q1 (only if C), Q2, Q3 | `dms-image-types` (G fixtures, H new, I), `dms-video-types` (C, H, J rewritten; D–G fixtures), `dms-image-adjust` (fixtures, F, G), `dms-video-delivery`, `dms-variant-quality` unchanged, `content-media-blocks` | A legacy project: upload, folder profile, rebuild trial run — all as before |
| **2** | **Field and picker.** `types` on the field and in the picker state; the upload picks the type per file; `MediaField::refusal()`; `ContentDocuments`; the descriptor key in the block editor; typed copy «verwenden»; tile action «Anpassen …»; the select «Bildtyp» in «Bild anpassen» | `Ui/MediaField`, `Ui/MediaPickerTrait`, `Ui/ImageAdjustTrait`, `_pick*.tpl.php`, `_adjust.tpl.php`, `partials/mediaField*`, `partials/uploadImageType`, `media-field.js`, `image-adjust.js`, `Content/ContentDocuments`, kernel `partials/blockEditor` | 1, Q1, Q4 | `dms-media-picker` (typed field, forged name, «verwenden», save gate), `dms-image-adjust` (type select), `content-media-editor`, `js-min-markers` | A record with a tile field «hoch oder quer»: upload both shapes, use a picture from the folder, change the type in «Bild anpassen», save with a forged id |
| **3** | **The Drive.** Upload window without type line and switch; folder dialog; details and marks of typed documents; the waiting bar's conditions; help texts | `Ui/DriveControllerTrait`, `Documents/DriveController/_upload`, `_edit`, `_list`, `_actions`, `list.help`, `drive.js` | 1 | `upload-component`, `dms-activity`, `js-min-markers` | Drive upload of a picture and a video into a record's folder: plain files; a typed picture beside them shows its type |
| **4** | **The video screens** — stage 6 of the video plan on the new rule: window «Video zuordnen» with the poster screen, `video-assign.js`, `chunk-upload.js`, the kernel `upload.js` mark, the picker's `pickChunk*` actions and `doc`, the Drive action «Video zuordnen …», the icon, role lines | `Ui/VideoAssignTrait` (new), its template, `video-assign.js`, `chunk-upload.js`, kernel `upload.js`, `module-backend` `backendConfig`; the picker's video half in `MediaPickerTrait` | 1; the picker half after 2; Q5, Q6 | new `dms-video-assign`; `dms-chunked-upload`, `dms-media-picker`, `upload-component`, `js-min-markers` | The whole flow with real files as admin and as editor; a phone file added a week later through the field |
| **5** | Docs: `dms-images.md` (the sections «Assigning a profile to a folder», «What an upload produces», the helpers), a `dms-videos.md`, the rules of `documents.md` rewritten (the folder-assignment rule, the slug rule, the picker rules), CHANGELOG with the upgrade note of §2.7, the addendum approved | docs | 2, 3, 4 | group `dms` once, side by side | The reference project: a tile and a gallery live |

**Side by side.** Stage 1 runs alone: it owns the services every other stage reads. Then **2 ‖ 3 ‖ the
window half of 4** — their file lists do not overlap (2: picker and field; 3: `DriveControllerTrait`
and the Drive's templates; 4: new files, the upload scripts). `DriveControllerTrait::storeUpload()` is
called by the picker: stage 1 gives it the type parameter, so 2 and 3 do not both edit it. The picker
half of stage 4 follows stage 2 (both edit `MediaPickerTrait`).

## 6. Risks

1. **The save path is cut open a third time in three days.** `SaveService` (2100 lines) loses about
   250 lines of gates built on 2026-12-28 / 29 and changes who names the type on all four byte paths.
   The danger is the legacy path («no `format` = as today»), not the typed one. Guard:
   `dms-variant-quality` unchanged and green, and stage 1 alone in its worktree.
2. **One type per document is a decision with a long tail.** A copy doubles the original on disk and
   shows two entries of one name. If the owner wants several renditions per document instead (Q1 = C),
   the address format, the record, the adjustment, the marks, the rebuild and the content blocks
   change — stage 1 then starts from another model. Q1 comes first for that reason.
3. **The type is named by the client and enforced by the host's save.** The picker cannot know what
   the record will accept; a host that renders the field with `types` and forgets
   `MediaField::refusal()` at its save stores any type of the partition, and its template then lays out
   the wrong shape. Guard: one helper, the result's `type` key, a rule in `documents.md`, and the
   harness that saves a forged id.
4. A type changed in «Bild anpassen» by someone with `manage` changes what an already SAVED record
   shows (its field took «hoch», the document is now «quer»). It stays inside the field's own types
   when done through the picker; the template reads `type`. Accepted, named in the help.
5. Folders that carry an image-type name since 2026-12-28 stop typing Drive uploads without a word
   (§2.7). The rebuild's trial run names them; the CHANGELOG carries the note.
6. The slug rule widens to whole partitions: in a partition with types `foto.png` beside `foto.jpg`
   becomes `foto-2`. Existing addresses never change; new ones differ from what a person may expect.
7. Stage 4 is still the largest piece and has no code yet; the board of 2026-12-29 was drawn for a
   folder with a video type and must be read again for the select «Videotyp» and the missing notes.
8. Importers: a project's importer that relied on the folder to type its pictures must name the type
   on the request (`SaveRequest::$profile`). Upgrade note.

## 7. What the ADR addendum must decide

A new addendum to ADR-016 §8 (2026-12-29, PROPOSED until the owner approves): (1) the type of a
display asset is stored on the document and named by the field that creates it; (2) a folder is
storage and carries at most a legacy profile; (3) one type per document, another type is another
document (per Q1); (4) the host's save is the gate (`MediaField::refusal()`); (5) point 6 of the
addendum 2026-12-27 («one document per folder slot», the slug rule «in a folder with an image type»)
is replaced by this.

## 8. Later — not in this plan

A plain video taken over as a display video (Q6 = B); a typed copy across folders; a list of where a
document is used; several renditions per document; removing `Folder::$profile` once no project runs
legacy profiles.

## 9. Open questions for the owner

Ordered so that the first answers unblock the earliest stages. What Rules 1–3 answer is not asked.

**Q1 — The same picture is wanted twice: by the tile field (type «Kachel hoch») and by the gallery
field (type «Galerie»). And: a picture that already lies in the folder as a plain file is wanted by a
field.** Blocks stage 1 (only for C) and stage 2.

- **A.** One click «Als Kachel hoch verwenden»: the system makes a second entry in the folder from the
  same original — own crop, own sizes. The first entry stays as it is.
- **B.** The system refuses («hat den Bildtyp Galerie»), the person uploads the file again through the
  tile field. Same result as A, by hand.
- **C.** One entry carries several types at once (one crop per type). The record then stores the
  picture AND the type.
- **Recommendation: A.** Nothing that exists is changed, so nothing that already shows the picture
  can break; it needs no right on someone else's file. Price: the original lies twice. C is the
  cleanest to look at and by far the most expensive: it reopens the stored record, the addresses and
  every screen of the image tool.

**Q2 — Projects that have NOT switched to image types use «Bildprofil» on the folder for their old
size ladders. Keep that?** Blocks stage 1.

- **A.** Keep it for the old ladders only; image types and video types can no longer be assigned to a
  folder.
- **B.** Remove it altogether; an old project gets only the partition's `default` ladder until it
  switches.
- **Recommendation: A.** «Without a format everything stays as today» was your decision 8 for the
  image tool; B changes every old project at its next upload.

**Q3 — A typed picture or video is moved into another partition whose config does not know its
type.** Blocks stage 1.

- **A.** Refused, with the reason («Die Ablage … kennt den Bildtyp … nicht»).
- **B.** Allowed; the entry is marked «Typ nicht mehr konfiguriert» and is no longer delivered as that
  type until the config knows it.
- **Recommendation: A.** A move that silently empties a tile on the website is worse than a refusal.
  Inside a partition every move stays free.

**Q4 — A field takes «Kachel hoch» OR «Kachel quer». Who decides which one a picture becomes?**
Blocks stage 2.

- **A.** The system, by the picture's shape; the person can switch it in «Bild anpassen».
- **B.** The person chooses at the upload (one choice for the whole run).
- **C.** The system only; a wrong guess means uploading a fitting picture.
- **Recommendation: A.** Ten pictures at once stay without a question, and the almost square picture
  the system guessed wrong is one click away. (Image or video is always decided by the file.)

**Q5 — Does an admin need a way in the Drive to work on a display video?** Blocks stage 4.

- **A.** Yes, one action «Video zuordnen …» on the video: the same window as in the picker — add a
  size, replace one, change the poster. No new display video can be created in the Drive.
- **B.** No. A display video is changed only through the field of its record.
- **Recommendation: A.** It costs one menu entry (the window exists for the picker anyway) and lets
  you repair a video without searching for the record that holds it.

**Q6 — A video lies in the folder as a plain file; a video field wants it.** Blocks stage 4.

- **A.** Not offered: «bitte über dieses Feld hochladen». First cut.
- **B.** «Als Slider-Video verwenden», when the file passes one of the type's sizes; the poster is
  taken in the window.
- **Recommendation: A for now**, B later: videos are few and large, and B adds a second way into the
  window before the first one has run in a project.
