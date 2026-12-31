# Bauplan — the folder is the key (types by folder path, several types per folder, picker with two ways)

**Status:** `[PLAN]` — 2026-12-30. **All stages built, merged into `main`** (1 config and resolver, 2 the save path, 3a the
picker, 3b the Drive, 3c the video window, 4 videos in the picker, 5 docs), see §7 «As built»; group `dms`,
`backend-access` and `content-media-editor` 30/30 green on 2026-12-29 on the finished code. Changed 2026-12-30 by the owner's answers («Open points for the owner»). **Owed:** the
hand check in a browser, the owner's approval of the ADR-016 addendum 2026-12-29. §12: Q1 to Q4 answered. Recorded in
[`documents.md`](../topics/documents.md#pending) → `## pending` → DMS-FOLDER-KEY-001.
**Refines** (does not overturn): [`image-tool-bauplan.md`](image-tool-bauplan.md) (owner decision 4),
[`video-type-bauplan.md`](video-type-bauplan.md) (owner decision 1, board decisions D3, D10, D11, the
list «assumed and built»), the [ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md)
addendum 2026-12-27. **Replaces** the withdrawn
[`field-decides-type-bauplan.md`](field-decides-type-bauplan.md), which rested on a misreading.
**Read in the code for this plan** (worktree `video-type` = main + stages 1–5 of the video plan):
`Entities\Folder` / `Document`, `FolderService` (`setProfile()`, `rename()`, `move()`), `SaveService`
(`resolveProfile()`, `effectiveProfile()`, `effectiveVideoType()`, `chainInfoOf()`, the gates,
`uniqueSlug()`, the rebuild), `UploadService::store()`, `ChunkedUploadService`, `DocumentService`
(move, restore, marks, recompute), `ImageProfileRegistry`, `VideoTypeRegistry`, `VideoType`,
`VideoSize`, `VideoTypeService`, `ImageMarks`, `VideoMarks`, `MediaSrcset`, `MediaVideo`,
`ImageAdjustService` / `ImageAdjustTrait`, `Ui\MediaField`, `Ui\MediaPickerTrait`, `_pick*.tpl.php`,
`partials/mediaField`, `Content\ContentDocuments`, `ModuleDrive`, `AclService`,
`bin/dms-rebuild-variants.php`.

---

## 1. The owner's model (2026-12-29, confirmed step by step) — binding

1. **The folder is the key to the config.** The config maps a folder — by path with a placeholder,
   e.g. `projekte/*/kachel` — to the type or types allowed there. A more specific entry wins over a
   placeholder entry (his example of 2026-12-28: `inhalte/*` and `inhalte/shop`).
2. **A folder may allow several types:** upright or landscape, image or video. What is not in the
   folder's list is refused.
3. **The controller knows its element's folder** and opens the picker on it. A person never changes
   the TARGET folder in a picker; the client names nothing about types.
4. **Drive and picker read the same config.** An upload in the Drive into such a folder shows the
   same form as the picker. It does not matter how a file got there.
5. **One entry** = original + crop record + size variants (image), or the files per size + poster
   (video). Built; stays.
6. **The picker has two ways, both ending in the target folder.** Way 1 — choose an existing image:
   the whole Drive as far as the person may read, only images that FIT, as thumbnails, hundreds of
   them; hover or an info button enlarges; «Übernehmen» opens the crop for this slot; the result is a
   NEW entry in the target folder, a copy with its own original. Way 2 — upload new, straight into
   the target folder, cropped by its config.
7. The video decisions of 2026-12-29 stand (no conversion on the server, one finished MP4 per size,
   fallback, size check per `fit`, H.264 only, ONE window, poster by JavaScript, «Poster ändern» on
   demand, one run = one video, adding a size later, the picker's own chunk actions, marks, icon,
   confirm on a taken name) — [`video-type-bauplan.md`](video-type-bauplan.md) §3.
8. The image decisions of 2026-12-27/28 stand — [`image-tool-bauplan.md`](image-tool-bauplan.md) §2,
   §3, §15.

His example, used throughout: a project list shown as tiles. Each project («father project») is a
subfolder of `projekte`. Its tile is ONE element — an image, upright or landscape, or one video in
size variants — in `projekte/<project>/kachel`. The project's children carry further images and
videos in `projekte/<project>/bilder`.

**What was built differently and changes:** the assignment is stored on the folder by a dialog
(`Folder::$profile`, one name), and one folder has one type («a video never into an image-type
folder»). Everything else of the two builds rests on «the document records its type», which stays.

---

## 2. Config — folder path → allowed types

### 2.1 Where

A third file beside the two definition files, in the project's override tree (the framework ships
none):

```text
override/z77/module/dms/src/App/Config/imageProfilesConfig.inc.php   what an image type IS   (as today)
override/z77/module/dms/src/App/Config/videoTypesConfig.inc.php      what a video type IS    (as today)
override/z77/module/dms/src/App/Config/folderTypesConfig.inc.php     WHERE which types are allowed   (new)
```

Judged against Rule 2 (single, semantically named source):

- **Not inside the type definitions** (`'folders' => [...]` on each type): one folder's list would be
  scattered over two files, and «the more specific entry wins» could not be read anywhere.
- **Not on the folder** (today's `Folder::$profile`): a path with a placeholder cannot be stored on a
  folder that does not exist yet — the project folder of tomorrow must be covered today.
- The new file holds NAMES only. No size, format or quality is repeated; a name is defined exactly
  once in one of the two definition files (they already refuse a name used by both).

### 2.2 Shape, with the owner's example

```php
<?php
namespace Z77\Module\Dms\App;

// folderTypesConfig.inc.php — partition => folder path below it => the types allowed there
return [
    'front' => [
        'projekte/*/kachel' => ['kachel-hoch', 'kachel-quer', 'kachel-video'],
        'projekte/*/bilder' => ['projektbild', 'projektvideo'],
        'inhalte/*'         => ['inhaltsbild'],
        'inhalte/shop'      => ['shopbild', 'shopvideo'],
    ],
];
```

The names are defined as today, e.g.:

```php
// imageProfilesConfig.inc.php
'front' => [
    'kachel-hoch' => ['format' => 'webp', 't550' => ['w' => 550, 'h' => 800],  't1100' => ['w' => 1100, 'h' => 1600]],
    'kachel-quer' => ['format' => 'webp', 't800' => ['w' => 800, 'h' => 550],  't1600' => ['w' => 1600, 'h' => 1100]],
    'projektbild' => ['format' => 'webp', 'g1300' => ['w' => 1300], 'g3300' => ['w' => 3300]],
    // inhaltsbild, shopbild …
],
// videoTypesConfig.inc.php
'front' => [
    'kachel-video' => ['fit' => 'cover', 't550' => ['w' => 550, 'h' => 800], 't1100' => ['w' => 1100, 'h' => 1600, 'media' => '(min-resolution: 1.5dppx)']],
    // projektvideo, shopvideo …
],
```

What each folder resolves to:

| Folder (slug path in the partition `front`) | Entry that decides | Allowed |
|---|---|---|
| `projekte/haus-am-see/kachel` | `projekte/*/kachel` | kachel-hoch, kachel-quer, kachel-video |
| `projekte/haus-am-see/bilder` | `projekte/*/bilder` | projektbild, projektvideo |
| `projekte/haus-am-see/bilder/aussen` | inherits from `…/bilder` | projektbild, projektvideo |
| `projekte/haus-am-see`, `projekte` | none | no list: plain storage, as today |
| `inhalte/news` | `inhalte/*` | inhaltsbild |
| `inhalte/news/2026` | inherits from `inhalte/news` | inhaltsbild |
| `inhalte/shop` | `inhalte/shop` (beats `inhalte/*`) | shopbild, shopvideo |
| `inhalte/shop/taschen` | inherits from `inhalte/shop` | shopbild, shopvideo |
| `inhalte` | none (`inhalte/*` needs two segments) | no list |

What happens in `projekte/haus-am-see/kachel`:

| File | Result |
|---|---|
| JPEG 3000 × 4500 | image entry, type kachel-hoch |
| JPEG 4500 × 3000 | image entry, type kachel-quer |
| MP4 1100 × 1600 (H.264) | display video, type kachel-video |
| PDF, SVG, GIF, an MP4 too small for every size | refused, with the list in the sentence |

### 2.3 Path syntax

- First level: the **partition ident** (`key ?? slug` of the top folder), exactly as in the two
  definition files.
- Second level: the folder's **slug path below the partition**, segments joined by `/`. The same
  slugs the `/media` address and `mediaSrcset('front/projekte/haus-am-see/kachel/see.jpg')` use — a
  developer writes one spelling everywhere.
- A segment is a slug (`[a-z0-9][a-z0-9-]*`) or `*`. **`*` stands for exactly one folder level**, any
  slug. No `**`, no partial placeholder (`haus-*`), no leading or trailing `/`.
- The partition itself cannot be an entry; files directly in it stay plain.

### 2.4 Precedence and inheritance — exact

For a folder F with the slug path `s1/…/sn` below its partition:

1. **Own match.** An entry matches F when it has n segments and each is `*` or equal to F's. If
   several match, they are compared from the left: at the first position where one has a literal
   and the other `*`, the literal wins. (Two different entries cannot tie.)
2. **Inherited.** If no entry matches F, the rule is asked for F's parent, and so on up to the
   partition. So an own match always beats an inherited one — the deeper entry is the more specific.
3. **No match up to the partition** → F has no list. It behaves exactly as today without a type:
   plain files, plain videos, the legacy profile of `Folder::$profile` or the partition's `default`.
4. **A list replaces, never merges.** The deciding entry's list is the whole list.

One resolver, `Types\FolderTypeRegistry::listFor(string $ident, list<string> $slugPath): ?FolderTypeList`
(new, pure, no I/O beyond the config). It replaces the single place that reads `Folder::$profile` for
types today, `SaveService::chainInfoOf()`.

### 2.5 Checked strictly at load — each throws with the key's name

A partition that is no array; a path with an empty segment, `**`, a partial placeholder, a slash at
either end or a character outside the slug set; a list that is empty or no list of strings; a name
twice in one list; a name that is neither an image type (a profile WITH `format`) nor a video type of
that partition; a legacy profile (no `format`), `default` or `admin` in a list. A list with one image
type and no video type is the common case and fine.

### 2.6 `Folder::$profile` and the folder dialog (§12 Q1 = A)

- Types are assigned in the config **only**. `FolderService::setProfile()` refuses the name of an
  image type or a video type («Bild- und Videotypen werden in der Konfiguration dem Ordnerpfad
  zugeordnet.»). Board decision D10 (one dialog field «Bild- oder Videotyp») is not built.
- `Folder::$profile` stays for **legacy profiles** (no `format`): they are live data of every
  project that has profiles today, and nothing of this plan touches them. The dialog field
  «Bildprofil» renders as today, listing legacy profiles only.
- The dialog gains one read-only line for a folder with a list: «Typen dieses Ordners: Kachel-hoch,
  Kachel-quer, Kachel-video (Konfiguration `projekte/*/kachel`)».
- In a folder WITH a list, `Folder::$profile` and `default` are not consulted.

Why not «the dialog as an override»: two sources for one fact (Rule 2), and the question «why does
this folder refuse my file» would have two places to look.

### 2.7 Migration

- **No project is live with types.** Image types reached main on 2026-12-28 with the handbook's
  warning not to set `format` in a live project; video types are not merged. What exists are
  development installations.
- A folder whose stored `profile` names an image type or a video type: the name is **ignored** by
  the resolver from stage 2 on. The health check `dms.imaging` and the trial run of
  `bin/dms-rebuild-variants.php` list each such folder with the config line to write
  (`'front' => ['kacheln' => ['kachel']]`). Nothing is rewritten in `folders.json`.
- Its documents keep `Document.profile` and their record; once the config names the folder, they are
  simply in the list. Until then they carry the mark of §3.3.
- A folder with a legacy profile: untouched.

---

## 3. Several types per folder

### 3.1 Which type a file gets

Decided on the server from the file's content, never from a request field:

1. **Kind.** A still JPEG, PNG or WebP (by content, as `ImageTypeRenderer::isEligibleMime()` and the
   probe decide today) → the list's image types. An MP4 the probe accepts → the list's video types.
2. **Among several image types — by the picture's shape**, in display orientation:
   same orientation first (upright, landscape, square), among those the nearest aspect; a type
   without a fixed aspect (width only) is taken when no fixed type shares the orientation; a tie
   goes to the earlier name in the list. One method, `FolderTypeList::imageTypeFor($width, $height)`,
   beside its twin for sizes, `VideoType::sizeFor()`.
   The normal upload then crops from the centre and marks it, as today. **Changeable in «Bild
   anpassen»:** a select «Bildtyp» with the folder's image types, shown only when there are several;
   the server accepts only a name of the folder's list, the frame takes the new aspect, «Übernehmen»
   computes that type.
3. **Among several video types — by orientation, then by what the files pass** (owner 2026-12-29):
   first the type in which the most files find a size of their own orientation, then the one that
   takes the most files of the run (`VideoType::suggest()`), a tie to the earlier name. The window
   shows the type as a select «Videotyp» when several speak for the files equally well.
4. A stored entry **keeps its type** while that name is in its folder's list.

### 3.2 Refused = not in the folder's list

In a folder with a list, on every byte path (`save()`, `saveFromUpload()`, the replace paths, the
chunked finish, importers through `saveGenerated()` / `VideoTypeService::store()`):

| Arrives | List has image types | List has video types | Result |
|---|---|---|---|
| still JPEG / PNG / WebP | yes | — | image entry (§3.1) |
| still JPEG / PNG / WebP | no | yes | refused |
| MP4 passing a size | — | yes | display video |
| MP4 | — | no | refused |
| MP4 passing no size of any type | — | yes | refused, with the reasons per size (as built) |
| anything else (PDF, SVG, GIF, animated WebP, HEIC, audio, Office) | | | refused |

The refusal names what the folder takes: «Dieser Ordner nimmt nur Kachel-hoch, Kachel-quer (Bild) und
Kachel-video (MP4) auf.»

**Changes against the code as built:** an image-type folder today stores a PDF, an SVG, a GIF as a
plain file and refuses only videos; a video slot refuses everything but its videos. Both become the
one list rule. The existing refusals inside a type stay as they are: above the pixel limit, a
transparent picture into a JPG type without «Bilder einzeln anpassen», HEVC, a display video
overwritten through an ordinary upload.

**A folder without a list refuses nothing** — also not through the partition's `default` profile
(this keeps the point «only an assigned type refuses, not `default`» of the video plan).

### 3.3 Moves, renames, a changed config (§12 Q2 = A)

The path is the key, so a folder's rename or move can change its list. The simplest safe rule:

- **A folder is not renamed or moved when that would change the list of a folder — itself or one
  below it — that holds live documents.** Refused with the folder and one document named. An empty
  folder moves freely; so does a folder whose list stays the same (`projekte/haus-am-see` renamed to
  `projekte/haus-am-fluss`: still `projekte/*/kachel`; moved to `archiv/` when the config gives
  `archiv/*/kachel` the same list). This is board decision D11 («a folder that holds videos does not
  change its video type; a new format gets a new folder») said once for all types.
  `SaveService::folderMoveRefusal()` is rewritten to exactly this comparison; `FolderService::rename()`
  asks it too (today it does not).
- **One document moved into a folder with a list** (single or bulk): a still picture whose type is
  not in the list is recomputed as the type §3.1 names — the built recompute, the built window
  «Neu rechnen» for a bulk move. A display video whose type is not in the list, and every other
  file, is refused (the server converts no video). Into a folder without a list: as built.
- **Restored from the trash:** nothing is refused (as built, `arrives: false`).
- **The config changed** (a developer edits a list): nothing can be refused. An entry whose type is
  no longer in its folder's list carries the mark **«Typ passt nicht zum Ordner»** (today's «Bildtyp
  des Ordners geändert» / «Videotyp des Ordners geändert», reworded, same derivation). Pictures are
  recomputed by «Neu rechnen» or the CLI rebuild; a video stays as it is until a person replaces it.
- Delivery never depends on any of this: `mediaSrcset()` and `mediaVideo()` resolve by the document's
  record.

Dies with it: the triggers of «Neu rechnen» after a folder move and after a type assigned in the
dialog (neither can happen any more).

### 3.4 One element per slot — whose business (§12 Q3)

«One slot = one folder» stands: `projekte/<project>/kachel` is the tile's folder. Whether it holds
ONE entry is not in the code today — nothing limits the documents of a folder, and
`partials/mediaField` stores one document id. Proposed: **no cardinality in the config.** The host
record's field holds the id of its element; `bilder` is read as a folder (`listByFolder()`, the
editor's order). An earlier tile stays in the folder until a person deletes it; the picker shows it
under «In diesem Ordner».

The config shape leaves room: an entry is a list of names today and may later be
`['types' => [...], 'max' => 1]` without breaking a project.

### 3.5 Slug

In a folder with a list a slug is unique **regardless of the extension, across images and videos**
(`see.jpg`, `see.png` and `see.mp4` cannot coexist; the later one becomes `see-2`). The built
`$anyExt` rule with its predicate changed from «the effective profile is an image type» to «the
folder has a list»; `saveVideoSet()` joins it (today it compares within `mp4` only). A move follows
the same rule, as built.

---

## 4. The picker

### 4.1 Opened on a slot

The field partial takes the target folder from the controller:

```php
<?= $this->partial('partials/mediaField', [
    'name'  => 'tile_id',
    'value' => $project->getTileId(),
    'slot'  => $tileFolder->getId(),   // projekte/<project>/kachel — resolved by the controller
], 'Z77\\Module\\Dms') ?>
```

- `slot` is a folder id. The picker checks on every request: the folder exists, the person may
  `read` it, it has a list. **A slot folder without a list is refused loudly** («Für
  `projekte/haus-am-see/kachel-2` ist kein Typ konfiguriert.») — this catches a folder whose slug
  drifted from the config (§9 risk 1).
- With `slot`, `root` and `accept` are not read: the list says what fits, the target is fixed.
- **Without `slot` the picker is exactly today's** (tree below `root`, choose by id, upload into the
  shown folder — where the shown folder's list now applies). The content editor and every existing
  host keep working until they name a slot.
- The controller gets its folder as today, `ModuleDrive::folder('Projekte', $name, 'Kachel')`. It
  matches by name and derives the slug — so the plan adds no helper, but the loud refusal above.

The window has three parts, top to bottom or as tabs (the board decides, §8):

| Part | Shows | Action |
|---|---|---|
| «In diesem Ordner» | the entries of the target folder | «Auswählen» — the id goes into the field, no copy |
| «Aus dem Drive wählen» (way 1) | fitting images of the whole readable Drive | «Übernehmen» — copy, crop, into the field |
| «Neu hochladen» (way 2) | the upload form of the target folder | upload, crop by the config, into the field |

### 4.2 Way 1 — the source list

- **Scope:** every folder the person may `read`, all partitions. A flat grid of thumbnails, not a
  tree walk; the folder tree stays as a FILTER beside it («Alle Ordner» preselected), the search by
  file name as today. Each tile names its folder path.
- **Fits** = all of: kind image, live; a still JPEG / PNG / WebP by its stored MIME; not below a
  sealed folder (§4.3); large enough for at least one image type of the list — the largest rectangle
  of the type's aspect inside the picture reaches the type's largest size; opaque when every image
  type of the list writes JPG.
- **Where these facts are:** `kind`, `mimeType`, `width`, `height` are on the document record, and
  the whole `documents.json` is in memory for any request (file persistence) — the filter is a loop
  without I/O. Readability is one cached ACL answer per document (`AclService`, APCu).
  **Transparency is not recorded today.** Stage 2 adds the server-set `Document.transparent`
  (`true` / `false` / null = unknown): `false` for every JPEG, computed once at the save for a PNG or
  WebP with an alpha channel (`Probe::isTransparent()`, which the JPG-type gate runs already), filled
  for stored pictures by the rebuild command. The list hides `true`; an unknown one is shown and
  judged at «Übernehmen», with the upload's sentence.
- **Stricter than the upload on size, on purpose:** an upload of a too-small picture is accepted with
  the mark «Kleiner als Bildtyp» (owner 2026-12-27, Q1); the list hides it, because here there is
  plenty to choose from. Way 2 remains for the small picture.
- **Hundreds:** pages of 200 tiles, `loading="lazy"` on the thumbnails, the pager and the search of
  every list (DMS-LISTS-001). The thumbnail is the Drive preview `s` through the gated preview
  action — computed from the WHOLE original, also for an entry of another slot, never its crop.
- **Enlargement:** the preview `m` (480 px) in a popover, opened by hover AND by an info button on
  the tile (a touch device has no hover); it shows name, folder, dimensions. One popover, closed by
  Escape or a tap outside.

### 4.3 Which originals are offered

| Source | Offered | Why |
|---|---|---|
| a plain image | yes | — |
| an entry of another slot | yes — its ORIGINAL, never its crop | each slot has its own crop (owner) |
| an image in a protected folder the person may read | yes, with the tile badge «geschützt»; the crop step says «Die Kopie wird öffentlich ausgeliefert.» when the target is public | «as far as the person may read» (owner); reading already lets the person download and re-upload it |
| an image below a sealed folder | **no**, and refused on the server | DMS-SEAL-MOVE-001: nothing leaves a seal by `manage`, a copy is the same leak |
| an inactive document, a deleted one | no | not live |
| a display video, a plain video, any other file | no | §4.6 |

The copy is a normal new document of the target folder: in a public folder its public original is
the clean copy without metadata (DMS-PUBLIC-CLEAN-001, `ensurePublicOriginal()`), as for an upload.

### 4.4 The copy

`UploadService::copyFrom(Document $source, int $targetFolderId, ?int $createdBy)` (new):

1. `read` on the source, `write` on the target; the source is a fitting original (§4.2, asked again —
   the id comes from the browser); the target is the picker's slot.
2. **Same original already in the target folder** (checksum of a live document there): no second
   copy — that entry is used and its «Bild anpassen» opens. Deleting it later is the person's choice.
3. The source's original blob is copied to a temporary file and handed to the ONE upload pipeline
   (`store()`, not an HTTP upload): sniffed type, memory guard, the list rule of §3.2, the type by
   shape, the slug rule, static copy. Never `saveGenerated()` — the copy is a person's act with
   `createdBy` and owner = that person.
4. A taken NAME with other bytes never overwrites: the copy gets the next free name.
5. `alt` and `caption` are carried over (they describe the picture, not the crop; editable after).
   ACL, delivery mode, order and the source's crop are not.
6. `meta.copiedFrom = <source id>` (server-set) and the activity event `document.copied` naming
   source and target.
7. The answer opens «Bild anpassen» over the picker (`dms-adjust`, as after an upload with the
   switch). «Übernehmen» there fills the field and closes the picker. Closed without it: the copy
   stays in the target folder with the centre crop and the mark «Ausschnitt automatisch», as an
   upload does — reachable under «In diesem Ordner».

Rights for the crop: `manage` on the copy, which its creator has as owner (as for his uploads).

### 4.5 Way 2 — upload new

As built for the picker (`pickUploadAction()` → `storeUpload()` → `UploadService::save()`), with two
changes: the folder is the slot, not the shown folder; the line reads the list («Bildtypen:
Kachel-hoch · 1100 × 1600, Kachel-quer · 1600 × 1100 · Videotyp: Kachel-video»). The component's
`ImageHint` takes the least demanding image type of the list (the server decides per file).
With `public`, a slot folder that does not deliver publicly takes no upload and no copy (as built —
a pick never switches a folder public).

### 4.6 Videos in the picker

- Way 2 only, through the window «Video zuordnen» and the picker's own chunk actions (video plan
  §9, §11). The field's video is the target for «Grösse ergänzen» (D3, picker half): an entry of the
  slot folder in the field → the upload adds to it; an empty field → a new video.
- **Way 1 for videos: proposed later** (§12 Q4). A copy doubles files of several GB inside one
  request on a shared host, there is no crop that would make the copy the slot's own, and a file
  must pass the sizes of the TARGET's type, which a video made for another slot rarely does.
  Building it: about 250 lines plus a copy that survives the time limit (the job queue).

### 4.7 The host's save judges the id again

`MediaField::refusal(int $id, ?int $slotFolderId, bool $public): ?string` — the one predicate, asked
by the picker's choice and by every host's save (`ContentDocuments::refusal()` calls it): a live
document the person may read; with a slot: it lies in that folder and its type is in the folder's
list; with `public`: `/media` delivers it. The picker is the convenience, this is the gate (Rule 7).

---

## 5. Drive, delivery, rebuild, security

### 5.1 Drive parity

- **Upload window:** the line and the switch «Bilder einzeln anpassen» are built for images; the
  line now lists the folder's types (shared partial `uploadImageType`, the same text as the picker).
  A video dropped there opens «Video zuordnen» (video plan §11). A file the list does not take is
  refused before sending where the component can tell (extension, picture size), and always on the
  server.
- **«Aus dem Drive wählen» in the Drive: not built.** The Drive has «Verschieben» (the original
  leaves its place) and no copy. A person who wants an existing picture in a slot opens the record's
  form. If a Drive action «Kopieren nach …» is wanted later, it is `copyFrom()` with a folder picker.
- **«Bild anpassen»** gains the select «Bildtyp» (§3.1). **Details and marks** name the entry's type.

### 5.2 Delivery helpers, rebuild, marks, ETag

- `mediaSrcset()`, `mediaVideo()`, `MediaBlockRenderer`: **unchanged.** They read `Document.profile`
  and the record and look the name up in the partition's registry; the folder is not asked.
- ETag, `?v=` token, static copies, `OutputController`: unchanged.
- `ImageMarks::of()` / `VideoMarks::of()`: the second argument becomes «the type the folder gives this
  document» (its own while in the list, else none) instead of the folder's one type; the label of
  `TYPE_CHANGED` is reworded.
- `SaveService::rebuildVariants()`: the type comes from `imageTypeFor(folder, document)`; a display
  video is skipped by the DOCUMENT, not by «the folder is a slot». The trial run of
  `bin/dms-rebuild-variants.php` additionally lists the folders of §2.7 and fills
  `Document.transparent` with `--apply`.

### 5.3 Security (Rule 7)

- The client names no type and no target the server trusts: the slot is checked per request
  (`read`, `write` for an upload or a copy, has a list); a type chosen in «Bild anpassen» or the
  video window must be a name of the folder's list.
- The source list is built from documents the session may `read`, folder by folder as the Drive
  lists them (RF-4a). A tile's folder path names only readable folders; a segment the person may not
  read is not printed (the Drive's breadcrumb rule). The folder filter shows readable folders only.
  A crafted source id gets «nicht gefunden», never «not allowed».
- Thumbnail and enlargement go through `document/preview` (`serveFor()`), gated per request — a
  guessed id shows nothing.
- Sealed sources are excluded on the server, not only hidden.
- The copy runs the upload pipeline: sniffed allowlist, memory guard, pixel limit. Its bytes are the
  stored original, so nothing the first upload refused can enter by it.
- No file name, folder name or path reaches the page as HTML; the popover is rendered by the server
  through `e()`.
- The host's save re-judges the id (§4.7).

---

## 6. Inventory

Size = lines touched in `src`, templates and scripts, rough; tests apart (§6.3).

### 6.1 Image tool (on main: stages 1–5 and the picker upload)

| Unit | Verdict | What | Size |
|---|---|---|---|
| Stage 1 — package `z77/imaging` | **keep, untouched** | — | 0 |
| Stage 2 — `ImageProfile`, `ImageTypeDefaults`, `ImageChoice`, `ImageOutputSettings`, `ImageProfileRegistry`, `ImagingCheck` | **keep**, small additions | `ImageProfile::largest()` for the fit test; the health check lists folders of §2.7 | +50 |
| Stage 3 — `Document.image`, `ImageTypeRenderer`, `ComputationLock`, `typed()`, `imageTypeVariants()`, refusals inside a type, ETag, old-ext blobs | **keep, untouched** | — | 0 |
| Stage 3 — `SaveService::resolveProfile()`, `effectiveProfile()`, `chainInfoOf()` | **change** | the list first (type by the picture's shape, so the probe runs before the type is known), else legacy as today | ~80 |
| Stage 3 — «stored as any other file» for GIF / SVG / animated in an image-type folder | **remove** | refused by the list rule | −15 |
| Stage 3 — `uniqueSlug()` `$anyExt` | **change** | predicate «the folder has a list»; `saveVideoSet()` joins | ~15 |
| Stage 3 — `rebuildVariants()`, `VariantRebuild`, `bin/dms-rebuild-variants.php` | **change** | type per document; listing of §2.7; `transparent` | ~60 |
| Stage 3 — `ImageMarks` | **change** | second argument, label | ~15 |
| Stage 3 — `DocumentService`: `needsImageRecompute()`, recompute in `move()`, `resolveSlugCollisionsIn()`, `imageMarks()`, the cache | **keep**, predicate changed | «not in the list» instead of «another profile name» | ~40 |
| Stage 4 — `MediaSrcset`, `mediaSrcset()`, `MediaBlockRenderer` | **keep, untouched** | — | 0 |
| Stage 5 — `ImageAdjustService`, `ImageAdjustTrait`, `_adjust.tpl.php`, `image-adjust.js`, preview, throttle, stamp | **keep**, one addition | the select «Bildtyp»; `typeOf()` checks the list | ~90 |
| Stage 5 — «Neu rechnen» (action, window, waiting bar) | **keep**, fewer triggers | the triggers after a folder move and a dialog assignment go | −25 |
| Stage 5 — Drive upload window: type line, switch, `treePicker` attrs, `drive.js` | **keep**, the line lists several | `_upload.tpl.php`, `partials/uploadImageType`, `folderImageType()` → the list | ~50 |
| Stage 5 — folder dialog field «Bildprofil», `FolderService::setProfile()` | **change** | legacy profiles only; read-only line of the list | ~45 |
| Picker upload (`MediaPickerTrait`, `_pick.tpl.php`) | **change** | the slot instead of the shown folder (§4.5) | ~60 |
| `Ui\MediaField`, `partials/mediaField`, `media-field.js`, `ContentDocuments` | **change** | `slot`; `MediaField::refusal()` | ~120 |

### 6.2 Video types (branch `video-type`: stages 1–5)

| Unit | Verdict | What | Size |
|---|---|---|---|
| Stage 1 — poster of plain videos | **keep, untouched** | — | 0 |
| Stage 2 — `Mp4Probe`, `VideoInfo`, `VideoRefusal` | **keep, untouched** | — | 0 |
| Stage 3 — `videoTypesConfig`, `VideoTypeRegistry`, `VideoSize`, `VideoType` (config, `sizeFor()`, `suggest()`, `reasons()`) | **keep**; two sentences go | `VideoType::refusal()` and `lockedRefusal()` are replaced by the list's sentence | −15 |
| Stage 3 — `FolderService::setProfile()` taking a video type, «only empty folders», `holdsFilesUnderProfile()` | **remove** | no assignment by dialog | −60 |
| Stage 3 — `SaveService::effectiveVideoType()`, `videoTypeOf()`, the null answer of `effectiveProfile()` in a slot | **change** | `videoTypesOf($folderId)`: the list's video types; six callers | ~40 |
| Stage 4 — `Document.video`, `VideoSet`, `VideoFile`, `saveVideoSet()`, `changeVideoSet()`, `replaceVideoPoster()`, posters, activity, `mimeForExt()`, the staging (`stage()`, `frame()`) | **keep, untouched** | — | 0 |
| Stage 4 — `VideoTypeService` | **change** | `typeOf($folderId)` picks among the list's video types by the staged files; `state()` hands the candidates to the window; a stored video keeps its own | ~60 |
| Stage 4 — `ChunkedUploadService` slot closure, `UploadService::store()` «in a slot the probe decides» | **change** | «the list has a video type AND the file is an MP4 by the probe» | ~25 |
| Gate — a video slot takes only a fitting MP4, on every byte path; `saveSingleVideo()` | **change** | applies to an MP4 in a list with video types; a picture beside it goes to the image types | ~30 |
| Gate — a non-video refused in a video slot | **dies as its own rule** | covered by §3.2 | −10 |
| Gate — a NEW video refused in an image-type folder, a move into it too (`assertNoNewVideo()`, `assignedImageType()`, `imageTypeNamed()`, `imageFolderRefusal()`) | **remove** | a video is refused only where the list has no video type | −45 |
| Gate — an ordinary overwrite of a display video (`assertReplaceable()`, `displayVideoRefusal()`) | **keep, untouched** | — | 0 |
| Gate — `folderRefusal()` (move, restore) | **rewrite** | against the list (§3.3) | ~30 |
| Gate — `folderMoveRefusal()`, `assertFolderMayMove()`, `FolderService::move()` | **rewrite** | «the list of a folder with documents would change»; `rename()` asks it too | ~50 |
| Gate — the CLI rebuild skips a slot | **change** | skips a display video | ~5 |
| Stage 4 — `VideoMarks`, `DocumentService::videoMarks()` | **change** | second argument, label | ~15 |
| Stage 5 — `MediaVideo`, `VideoSize::standIn()`, `mediaVideo()` | **keep, untouched** | — | 0 |
| «A folder that holds videos does not change its video type» (D11, built) | **survives, widened** | the rule of §3.3 for all types (Q2 = A) | (in the rewrite) |
| «Assumed and built, awaiting confirmation» (five points) | **none needs a confirmation any more** | 1 (folder with videos below an image type): replaced by §3.3. 2 (image type assigned to a folder with videos; restore): the first half cannot happen, restore stays free. 3 (`default` refuses nothing): stays, §3.2. 4 (importers refused): stays, by the list rule — the CHANGELOG note is reworded. 5 (D11 covers a move and the loss of the type): is Q2 | — |
| Stage 6 (NOT built) | **built on this plan** (stages 3c, 4) | valid: D1, D2, D3 (both halves), D4, D5, D6, D8, D9, the `contain` rule. Changed: D10 (no dialog field), D11 (Q2); `accept` `video` / `file` on the field is not needed for a slot | — |

### 6.3 Tests

| Harness | Stays | Rewritten | Dies |
|---|---|---|---|
| `imaging` (80), `dms-variant-quality` (104), `dms-mp4-probe` (125), `dms-video-poster` (38) | all | — | — |
| `dms-image-types` (191) | A–F (config, levels, renderer) | G «saving into an image type»: fixtures name the folder in `folderTypesConfig` instead of `Folder::$profile`; H «move, folder profile, recompute»: the move half stays, the profile-change half becomes «the config changed»; I «rebuild»: the conversion of «a folder that became a type» is the config case | the assertions «a GIF / SVG is stored beside» in G |
| `dms-image-adjust` (90) | A–E, H | fixtures (five folders); F (gap 5a: the trigger is the config, not `setProfile()`); G (the slug predicate) | — |
| `dms-video-types` (289) | A «config», B «size check», D–G (fixtures: the folder comes from the config), I «rights» | H «the gates»: every case re-asked against a list (video into a list without video type, picture beside a video in a mixed list, move, folder move, restore, rebuild); J: «a changed config», `store()` | **C «the folder»** (assignment by `setProfile()`, empty-folder rule; about 165 lines) — its inheritance part moves to the new harness; in J «a folder with videos keeps its own» by `setProfile()` and «a video moved into another slot: marks, reassignment» (the move is refused now) |
| `dms-video-delivery` (80) | all assertions | fixtures; E «the video moved» keeps the config half | — |
| `dms-media-picker` (118) | everything without a slot | the image-type folder part («Kacheln»): the list | — |
| `upload-component` (141) | all | the `ImageHint` of a list with several types | — |
| **new `dms-folder-types`** | — | A grammar and load errors; B precedence and inheritance (the table of §2.2 as fixtures); C type by shape, by files; D the list rule on every byte path; E move, rename, folder move, restore; F slug across kinds; G migration listing, `transparent` | — |
| **new sections in `dms-media-picker`** | — | slot (refusals, loud «no type configured»); source list (fits, hidden, sealed, unreadable folder never named); copy (rights, duplicate, name, texts, activity, public copy clean); the save gate | — |
| **new `dms-video-assign`** | — | as the video plan's stage 6 | — |

### 6.4 New

| Unit | Size |
|---|---|
| `Types\FolderTypeRegistry`, `Types\FolderTypeList` (grammar, precedence, inheritance, selection) | ~260 |
| `Document.transparent` (field, set at save, rebuild) | ~35 |
| `UploadService::copyFrom()`, `ActivityEvent::DOCUMENT_COPIED` | ~130 |
| Picker with a slot: the three parts, source list, filter, popover (`MediaPickerTrait`, `_pick*.tpl.php`, `media-field.js`, a small `media-pick.js`, `_media.scss`) | ~450 PHP and templates, ~130 script and styles |
| The video screens (video plan §11) | as estimated there |

### 6.5 Untouched altogether

`packages/imaging`; `Images\Metadata\*`, `ExifOrientation`, `GdImageProcessor`, `VariantSpec`,
`ImageTypeRenderer`, `ImageAdjustPreview`, `ComputationLock`; `Mp4Probe`, `VideoInfo`, `VideoSet`,
`VideoSize`; `MediaSrcset`, `MediaVideo`, the three helpers; `Blob\*`; public materialisation,
`OutputController`, ETag and token; ACL, delivery mode, seal, ZIP, chunked transport; every project
without `format` and without `folderTypesConfig` — it sees no change at all.

---

## 7. Stages

Every stage: ask the owner before each test run (which harnesses, why, how long); commit with the
manual check list. One git worktree per parallel builder, with its own `composer install`; the
merging session runs the runner on the merged tree and registers new harnesses in `tests/groups.php`
(group `dms`). Kernel files (`upload.js`) are in stage 3c: name the harnesses, never `--changed`
(TEST-RUN-001).

| Stage | Deliverable | Files it owns | Depends on | Harness | Owner checks by hand |
|---|---|---|---|---|---|
| **0** (done; the addendum drafted with stage 5) | §12 answered; ADR-016 addendum drafted (§11); the boards of §8, agent-checked | docs, canvas | — | — | the boards |
| **1** (built 2026-12-29) | **Config and resolver.** `folderTypesConfig`, registry, list, grammar, precedence, inheritance, type by shape / by files | new files under `Types/` only | — (can start before stage 0 ends: Q1–Q4 do not touch it) | new `dms-folder-types` A–C (offline) | — |
| **2** (built 2026-12-29) | **The save path on lists.** Resolution, the list rule on every byte path, move / rename / folder move / restore, slug, marks, rebuild and migration listing, `Document.transparent`, `setProfile()` legacy only, `VideoTypeService` and the staging on lists | `Services/SaveService`, `DocumentService`, `FolderService`, `UploadService`, `ChunkedUploadService`, `VideoTypeService`, `ImageAdjustService` (`typeOf()`), `VariantRebuild`, `Images/ImageMarks`, `Videos/VideoMarks`, `Videos/VideoType` (sentences), `Entities/Document`, `ProjectHealth/ImagingCheck`, `bin/` | 1; Q1, Q2 | `dms-folder-types` D–G; `dms-image-types`, `dms-image-adjust`, `dms-video-types`, `dms-video-delivery`, `dms-media-invalidate`, `dms-activity`, `dms-chunked-upload` | — (no screen changes but the refusal sentences) |
| **3a** (built, merged; group run green 2026-12-29) | **Picker.** Slot, the three parts, way 1 (source list with `ImageProfile::largest()`, popover, `copyFrom()`), way 2 into the slot, `MediaField::refusal()`, `ContentDocuments` | `Ui/MediaField`, `Ui/MediaPickerTrait`, `Images/ImageProfile` (`largest()`), `_pick*.tpl.php`, `partials/mediaField*`, `media-field.js`, new `media-pick.js`, `_media.scss`, `Content/ContentDocuments`, `UploadService::copyFrom()` (one new method), `ValueObjects/ActivityEvent` | 2; Q3; the picker board | `dms-media-picker`, `content-media-blocks`, `content-media-editor`, `js-min-markers` | a tile chosen from the Drive, cropped, saved; the same as an editor; on a phone: the info button |
| **3b** (built, merged; group run green 2026-12-29) | **Drive.** Upload window line for a list, folder dialog (legacy field, read-only line), «Bild anpassen» with the select «Bildtyp», details, marks wording, help | `Ui/DriveControllerTrait`, `Ui/ImageAdjustTrait`, `_upload`, `_edit`, `_adjust`, `_list`, `_actions`, `partials/uploadImageType`, `drive.js`, `image-adjust.js`, `edit.help`, `list.help` | 2; Q1 | `dms-image-adjust`, `upload-component`, `js-min-markers` | upload an upright and a landscape picture into `kachel`; switch one to the other type |
| **3c** (built, merged; group run green 2026-12-29) | **The video window** — video plan §11 A, B (Drive half), C (icon, marks, upload line), E, F: «Video zuordnen», poster screen, `video-assign.js`, `chunk-upload.js`, kernel `upload.js` mark, role lines | new `Ui/VideoAssignTrait`, its template, `video-assign.js`, `chunk-upload.js`, kernel `upload.js`, `module-backend` `backendConfig` | 2 | new `dms-video-assign`; `dms-chunked-upload`, `upload-component`, `js-min-markers` | a video with two sizes in the Drive; a size added a week later; the window closed half-way |
| **4** (built; group run green 2026-12-29) | **Videos in the picker.** `pickChunk*` actions, the field's video as the target (`doc`), the window over the picker | new `Ui/MediaVideoTrait`, `Ui/VideoMount`; `Ui/MediaSlotTrait`, `Ui/VideoAssignTrait`, `Ui/ChunkedUploadTrait`, `_pickSlot.tpl.php`, `media-pick.js`, `chunk-upload.js`, `backendConfig` | 3a, 3c | `dms-media-picker`, `dms-video-assign` | a tile video through the record's form, as an editor |
| **5** (done 2026-12-29; the addendum's approval, the check on a live project and **the merge into main owed**) | Docs: `dms-images.md` («Assigning a profile to a folder» → the config; the helpers' wording), `dms-videos.md`, the rules of `documents.md` (assignment, slug, picker), CHANGELOG with the upgrade notes, the addendum approved; group `dms` once | docs | 3a, 3b, 4 | group `dms` | the reference project: a project with a tile and pictures, live |

**As built — stage 1 (2026-12-29).** `Types\FolderTypeRegistry` (`fromConfig()`, `listFor()`) and
`Types\FolderTypeList` (`path`, `imageTypes`, `videoTypes`, `has()`, `imageTypeFor()`, `videoTypeFor()`);
harness `dms-folder-types` A–C, 85/0, with the example of §2.2 word for word. The owner confirmed the
principle of the config shape on that example. Points the plan left open or that changed:

- `ImageProfile::largest()` is **not** built: only the fit test of the source list (§4.2) needs it, so
  it comes with stage 3a.
- **No fixed type shares the picture's orientation and the list has no free type** → the nearest
  aspect of all, measured as a ratio (§3.1 named no rule). A square picture between two mirrored types
  (550 × 800, 800 × 550) is a tie and goes to the earlier name, as §9 risk 4 says; between types that
  are not mirrored it goes to the nearer one, not to the earlier.
- **Two `cover` video types, upright and landscape:** a film large enough passes both, so the count of
  §3.1 is a tie and the earlier name wins, whatever the film's orientation. Built as §3.1 says; to be
  looked at with the window's select (stage 3c). **Changed in stage 2 (owner 2026-12-29):** the
  orientation decides first.
- An entry written twice with the same path cannot be refused: PHP keeps the last of two equal array
  keys before the registry sees them.

**As built — stage 2 (2026-12-29).** The seven harnesses the owner approved are green:
`dms-folder-types` 149/0 (A–G), `dms-image-types` 194/0, `dms-image-adjust` 98/0, `dms-video-types` 281/0,
`dms-video-delivery` 80/0, `dms-video-poster` 38/0, `dms-variant-quality` 104/0 with its file unchanged (the
legacy path). What a later stage builds on, and where the build differs from the plan:

- **The resolver is its own service.** `Types\FolderRules::of($folderId)` answers a `Types\FolderRule`
  (`ident`, `list` or `profile`, `imageProfileFor($doc)`, `videoTypeFor($doc)`, `slugIgnoresExt()`);
  `resolveProfile()` kept the request's side only, `effectiveProfile()`, `effectiveVideoType()` and
  `chainInfoOf()` are gone. A controller asks `FolderRules::create()->of($id)->list`: `label()`,
  `imageTypes`, `videoTypes`, `takes()`.
- **The selects.** `ImageAdjustService::state($id, ?$type)` returns `types`; `preview()` and `apply()`
  take the chosen name as their last argument. `VideoTypeService::state($folder, $uploads, ?$type)` and
  `stateOf($doc, $uploads, ?$type)` return `types`, the candidates; more than one = a select. A change of
  the select asks again with the name. A name the list does not have is refused.
- **A partition whose `default` is an image type** still computes pictures as that type in folders without
  a list and refuses nothing (§3.2); so the slug predicate is «has a list, or that `default`», and the slug
  resolution after a folder move stays for that case alone.
- **An overwrite keeps the entry's type** while the list has it (§3.1.4), also when the new picture has
  another shape. New bytes for a file the list does not take (a plain video from before) are refused.
- **`begin` of a chunked upload** refuses what the name alone makes certain; the rest is refused at the end.
- **`dms-video-poster`** needed a change after all: its folder of image types, two sentences, and the
  overwrite above. `VideoType::label()` went with the two sentences (`FolderTypeList::label()`).
- **Not guarded then:** `FolderService::setKey()` on a partition changes its ident, and with it the config
  block that applies. **Guarded since stage 3b.**
- **Owed for the merge** (not run): `dms-media-invalidate`, `dms-activity`, `dms-chunked-upload`,
  `dms-media-picker` (the fixture «Kacheln» needs a list), `content-media-blocks`, `content-media-editor`,
  `upload-component`, `dms-image-metadata`; then the group `dms` once.

**As built — stage 3a (2026-12-29).** `dms-media-picker` 188/0 (its fixture has a `folderTypesConfig`; new
sections J «the slot» and K «Aus dem Drive»), `dms-image-adjust` 98/0, `content-media-editor` 38/0,
`dms-folder-types` 149/0, `js-min-markers` 164/0. The script's behaviour in a browser is not covered.

- **Where it lives.** `Ui\MediaSlotTrait` (used by `MediaPickerTrait`: the window of a slot, `pickCopyAction`),
  `Ui\MediaSources` (the list behind «Aus dem Drive»: folder AND document readable, live, active, not sealed),
  `UploadService::copyFrom()` / `isCopySource()`, `SaveRequest::$copyOf`, `Document.meta.copiedFrom`, the
  activity action `document.copied` with `sourceDocumentId`, `_pickSlot` / `_pickSource` / `pick.help`,
  `documents/media-pick.js`. A picker without a slot is unchanged.
- **`label`** is an optional key of a type in `imageProfilesConfig` and `videoTypesConfig`;
  `FolderTypeList::refusal()` reads «Dieser Ordner nimmt: A, B, C», the board's wording.
- **The select «Bildtyp» comes from 3b.** The picker opens the Drive's own dialog and so has the select. The dialog says when a protected source becomes public (`MediaField::copyNotice()`).
- **One fresh element is chosen by the picker's own form:** the answers carry `dms-pick-fresh` /
  `dms-adjusted`, the script submits the hidden button, the server judges the choice like a click.
- **Differs from the board or the plan:** the upload's size hint asks for the LEAST of all image types, not
  for the type of the picture's shape (the hint is judged before the shape is known); a file of a wrong kind
  is refused by the server after sending; «Aus dem Drive» lists the newest first; a document readable
  by its own ACE in an unreadable folder is not offered; a picture of unknown transparency
  is offered in a JPG-only folder and refused at «Übernehmen».
- **Known limits.** A field inside the shared popup loses that popup's body when «Bild anpassen» opens over
  the picker. After a refused file, later uploads in the same window are not chosen by themselves: one click.
- **Owed for the merge** (not run): `dms-image-types`, `dms-video-types`, `dms-video-poster`, `dms-activity` (their
  assertions were edited for the new sentence and the new event field), `content-media-blocks`,
  `upload-component`, `dms-media-invalidate`, `dms-chunked-upload`; then the group `dms` once.

**As built — stage 3b (2026-12-29), the Drive.** `dms-activity` 205/0 (a new part of section B through the
real stack), `dms-image-types` 196/0, `upload-component` 141/0, `js-min-markers` 157/0. What the other
stages rely on, and where the build differs from the plan or the board:

- **Upload window.** `ImageAdjustTrait::folderTypeLines(FolderRule)` answers the lines per kind and the
  picture hint; `partials/uploadImageType` takes a line or a list (`typeLine`) and `videoLine`. The options
  carry JSON lists (`data-dms-image-type`, `data-dms-video-type`). «Originalbild unverändert ausliefern»
  is offered only without any type.
- **The hint with several image types** asks for what ALL of them ask for (smallest width, smallest
  height, JPG only if every type is JPG), because the server picks the type by the picture. So the
  warning names the common minimum, not the size of the type the picture will get, as the board has it.
- **«Sofort abgelehnt» comes from the server,** not from the browser: the row shows the same sentence
  (a chunked file already at `begin`). A check before sending needs `upload.js` (kernel).
- **«Bild anpassen».** `drive/adjust?…&type=<name>` draws the dialog for a type of the list (step 1, the
  widest frame in the middle), `image_type` rides with preview and «Übernehmen». `region` and the
  `dms-adjust` command are unchanged: the picker needs nothing for the select.
- **Refusals.** `Services\FolderChangeRefused` (a `RuntimeException`) carries the board's sentence; the
  dialogs show it at the field `name`, `key` or `folder_id`.
- **`FolderService::setKey()` is guarded** by the same comparison: `assertFolderMayChange()` with a
  re-keyed copy (`FolderRules` reads the ident from the changed folder, so nothing else was needed).
- **The two triggers of «Neu rechnen»** (folder move, profile change) stay: they still have work under a
  partition whose `default` is an image type. With a list they find nothing.
- **A left-over type name in `Folder::$profile`** (folder without a list) is no longer an option of
  «Bildprofil»; saving the dialog clears it.
- **Type names:** `imageTypeName()` and `videoTypeLine()` show the optional `label` of 3a (wired at the merge).
- **Owed for the merge** (not run): `dms-folder-types`, `dms-video-types`, `dms-video-poster` (their
  sentences are adapted), `dms-image-adjust`, `dms-media-picker`, `dms-chunked-upload`.

**As built — stage 3c (2026-12-29).** «Video zuordnen» and «Video anpassen …» in the Drive: `Ui\VideoAssignTrait`
(`video`, `video-frame`, `video-apply`, `video-discard`), `Videos\VideoAssignment` (pure: which file fills which
size), `_video` / `_videoPart` / `video.help`, `documents/video-assign.js`. Harnesses: `dms-video-assign` 74/0 (new),
`dms-chunked-upload` 72/0, `dms-video-types` 281/0, `upload-component` 142/0, `js-min-markers` 165/0. No browser run: what
the browser does with the film is checked by hand. What a later stage builds on, and where the build differs:

- **The server renders the window's parts again on every change** (`part=1`), so options, reasons and proposals
  exist once, in PHP. The script holds the films, the slider and the sending.
- **The upload window decides per file.** The Drive's target is a select, so its transport carries the folders with
  a video type (`videoFolders`, `folderField`); only a fixed target uses `always` + `finish: 'chunk-stage'`
  (the window's own zone, and the picker in stage 4).
- **An empty size says only «Grösse Mobile fehlt.»** (owner 2026-12-29). Not how the page shows the video then: that is
  the frontend's CSS, which the backend does not know. Replaces the board's «Desktop-Datei wird beschnitten gezeigt».
- **One file fills exactly one size — decided** (owner 2026-12-29). Board V1 draws one file in two sizes: not built;
  `VideoTypeService` refuses it. Choosing a file elsewhere frees its former size.
- **Posters of stored files follow «Übernehmen»**, one request each, each with the stamp of the answer before; those of new
  files go up before it. A poster that fails never stops the video.
- **A stale window** loads itself again with its uploads and says so.
- **The poster screen follows D5a** (corrected 2026-12-29 after stage 4): a stage has the shape of its FILE (`--video-w` / `--video-h`
  from the file, `object-fit: contain`), stage, tab and small poster stand only for a size with a file. `VideoAssignment` no
  longer knows a stand-in; `VideoSize::standIn()` serves the delivery alone. The stored posters needed no change: `poster-<size>`
  always was the file's own frame, scaled, never cropped, and a frame of another shape is refused (`VideoFile::frameRefusal()`).
- **One window at a time:** `_Z77.dms.collect()` (`image-adjust.js`) opens «Bild anpassen» and «Video zuordnen» of a
  mixed run one after the other.
- **Role lines ADMIN** for `video*` in the Drive (video plan §11 E said EDITOR): stage 4 gives the picker its own
  actions or opens these. `region` is carried through already.
- **The names** in the window and the details are the `label` of the type (`videoTypeLine()`, `videoVm()`; wired at the merge).
- **Owed for the merge** (not run): `dms-image-adjust`, `dms-media-picker` (`image-adjust.js`, the Drive trait),
  `dms-folder-types`, `dms-video-poster`, `dms-video-delivery`, `backend-access` (new role lines), then the group `dms` once.

**Merged — stages 3b, 3a, 3c (2026-12-29, branch `video-type`).** On the merged tree group `dms`, `backend-access` and `content-media-editor` 30/30 green on 2026-12-29, after three stale assertions were fixed (cde287a6). Decided at the merge:

- `FolderTypeList::refusal()` is 3a's sentence («Dieser Ordner nimmt: A, B, C»); `label()` («A, B (Bild) und C (MP4)»)
  stays for the read-only line of the folder dialog.
- 3b and 3c each had a `videoTypeLine()`: the one in `ImageAdjustTrait` stays. The details of a display video
  come from `videoDetails()` alone: «Videotyp» and «Grössen» (video plan §11), in the order of the type's sizes.
- **Left as it is:** `folderImageType()` stays, the picker WITHOUT a slot uses it and names only the first image
  type of a list. The slot window's own lines and hint were cleared in stage 4: both read `folderTypeLines()`,
  the sizes in the order of the config.
- **Owed:** the hand check in a browser.

**As built — stage 4 (2026-12-29, branch `video-type`).** Editors reach display videos through the picker only; the
Drive's `chunk-*` and `video*` actions stay ADMIN.

- **Nine actions of the picker, EDITOR** (`Ui/MediaVideoTrait`): `pick-chunk-begin / -append / -status / -stage /
  -abort` and `pick-video`, `pick-video-frame / -apply / -discard`. Each runs the picker's checks first, then the same
  code as the Drive: the Drive's and the picker's window share the private methods of `VideoAssignTrait`, told apart by a
  `Ui/VideoMount` (addresses, transport, what closing answers). A posted folder or «Überschreiben» is not read at the
  begin; only `.mp4` names go in pieces, so no other file passes the field's upload policy that way.
- **Rights:** `read` and `write` on the slot folder for a new video; `manage` on the document for the field's video
  (board V2c). Who uploaded a video owns it and may supplement it; another person's needs `manage`. Refused before a byte is sent.
- **The field's video is the target** when `value` names a display video in the slot folder; an `apply` or a frame for
  another document is refused. The server cannot know what the unsaved form holds: `value` is a claim, judged by folder,
  kind, `manage` and the public rule, never trusted for a right. A picture in the field, or nothing → a new video.
- **A single film is chosen after «Übernehmen»** through `dms-pick-fresh` / `dms-adjusted` with `video: true`. This holds for
  a supplemented video too (same id, fresh thumbnail). In a mixed run, or after a refused file, nothing is chosen by itself.
- **Another video for the same field:** «Entfernen» in the form first, then upload. The window has no control of its own for it.
- **Differs from the board:** the sizes in the type line stand in the order of the config, not the largest first.
- **Known limits:** without JavaScript a film goes through the plain upload and gets no window; a field that itself stands in the shared
  popup loses that popup's content when the window opens.
- **Verified:** `dms-media-picker` (section L: the way of an editor, forged requests), `dms-video-assign`,
  `dms-chunked-upload`, `backend-access`, `upload-component`, `js-min-markers`. **Owed, not run:** `dms-image-adjust`,
  `dms-folder-types`, `dms-video-types`, `dms-video-poster`, `dms-video-delivery`, `content-media-blocks`,
  `content-media-editor`, then the group `dms` once; the hand check in a browser, as an editor.

**As built — stage 5 (2026-12-29, docs) and the last run.**

- The consumer guide is ONE page, [`dms-images.md`](../01-handbook/dms-images.md): the three config files with the example of §2.2, the
  path rules, video types, the field with `slot` and the check at the save, picker and Drive, templates, migration, upgrade notes.
  No separate `dms-videos.md`: pictures and videos share the config, the folder and the field.
- ADR-016 addendum 2026-12-29 drafted as PROPOSED, for this plan's §11 and the video plan's §17 together.
- The rules of `documents.md` follow the code (legacy profile, overwrite in a folder with a list, reserved keys, the picker without a slot).
- **Seen while writing:** `mediaSrcset()` / `mediaVideo()` take the slug path, a field stores the id; the host's controller builds the
  path (example in the guide). A helper by id is not built.
- **The last run**, on the merged branch with the corrected poster screen (D5a): `dms`, `backend-access`, `content-media-editor` 30/30 green,
  among them `dms-video-assign` 76/0, `dms-media-picker` 247/0, `dms-folder-types` 149/0, `dms-video-types` 281/0, `dms-image-adjust` 98/0;
  `js-min-markers` 176/0. This settles every «Owed, not run» list of harnesses above. The hand check in a browser is still owed.

**Side by side.** 0 ‖ 1. Stage 2 alone: it owns the services every later stage reads. Then
**3a ‖ 3b ‖ 3c** — their file lists do not overlap: `DriveControllerTrait::storeUpload()` is called by
the picker and not edited by 3a (stage 2 gives it what it needs); `UploadService` gets one new method
from 3a and nothing from 3b / 3c; `_upload.tpl.php` belongs to 3b, 3c adds its line through the shared
partial that 3b owns — 3c delivers the text, 3b places it. Stage 4 after 3a and 3c (both edit
`MediaPickerTrait` / use the window).

---

## 8. Boards

| Board | State | Content |
|---|---|---|
| **Picker with a slot** | new, before 3a | the three parts («In diesem Ordner», «Aus dem Drive wählen», «Neu hochladen»); the tile (thumbnail, name, folder path, dimensions, badge «geschützt», info button); the popover; the folder filter and the search; the empty states («Kein passendes Bild im Drive»); the step into «Bild anpassen» and back; the line of the list. Checked against `backend-screen.md` and the existing picker window |
| **«Bild anpassen» with «Bildtyp»** | a delta on the decided board «Bildwerkzeug im Drive» (3a / 3b), before 3b | the select, only with several image types; what the frame does when it changes |
| **Folder dialog** | a delta, before 3b | the field «Bildprofil» (legacy only), the read-only line of the list |
| **Video window** — `project/VideotypDrive.dc.html` | decided 2026-12-29; **stays valid:** the window «Video zuordnen» (one step, rows per size «Mobile · 768 × 1024», verdict, file size, name field), the poster screen behind «Poster ändern» (slider = poster; replaced the same evening: each file whole, a tab only per size with a file, see «Board decisions»), the confirm «Überschreiben» · «Abbrechen», «Grösse ergänzen», the marks in the meta line, the camera icon, the upload line. **No longer valid:** the folder dialog field «Bild- oder Videotyp» (D10), the notes «Dieser Ordner hat keinen Videotyp» and «Dieser Ordner nimmt nur Videos auf» (the list's sentence instead), the refusal «Der Videotyp eines Ordners lässt sich nicht ändern» in the dialog. **To add:** the select «Videotyp» in the window when the list has several |

---

## 9. Risks

1. **The key is a slug path, and people change slugs.** A folder created as «Kachel» beside an
   existing `kachel` becomes `kachel-2`; a rename in the Drive re-slugs. Such a folder silently has
   no list — and a plain upload would land on a public page. Against it: the picker refuses a slot
   without a list loudly (§4.1); a rename or move that changes a populated folder's list is refused
   (§3.3); the health check and the rebuild's trial run list entries whose type is not in their
   folder's list. What remains: an EMPTY slot folder that drifted is noticed only when the form opens.
2. **The save path is cut open again.** `SaveService` (2100 lines) changes its resolution and its
   gates for the third time in three days, across six services, with about 1100 assertions in five
   harnesses touched. Against it: stage 1 is new files only and proves the rules offline; stage 2
   runs alone and changes ONE resolver (`chainInfoOf()` → the list) before it touches a gate; the
   legacy path (no list) is proven by `dms-variant-quality` unchanged.
3. **Way 1 reads across the whole Drive and copies.** A source list is a new place where a name or a
   thumbnail of a folder the person may not read could leak, and a copy can make a protected
   original public. Against it: built on the Drive's read gate per document, sealed sources refused
   on the server, the badge and the sentence at the crop, harness sections for each (§6.3).
4. **The type by shape guesses wrong near the square.** A 1:1 picture in a list of upright and
   landscape goes to the earlier name. The select in «Bild anpassen» corrects it; the normal bulk
   upload does not ask. Accepted: the mark «Ausschnitt automatisch» is there anyway.
5. **Scale of the source list.** The filter loops over every document per request. Fine in memory
   for some thousands on file persistence; a harness fixture of 5000 documents sets the budget. A
   database-backed project would need an indexed query — not built here.
6. **A closed folder surprises.** A person drops a PDF or an SVG logo into `bilder` and is refused,
   where yesterday it was stored. Intended (owner, point 2); the sentence names what the folder
   takes, and the help says where plain files go.
7. **`transparent` is unknown for stored pictures** until the rebuild ran: a transparent PNG is then
   offered for a JPG type and refused at «Übernehmen». Correct, but a wasted click.
8. **The copy lies twice on disk** (owner accepted). A 45 MP original is some 20 MB per slot.

---

## 10. Read this way — say if wrong

Not asked as questions, because each follows from §1 or from a decision already taken; cheap to
change before stage 2.

- A list **inherits** to subfolders (as the delivery mode and today's profile do).
- A folder with a list is **closed**: PDF, SVG, GIF are refused there (point 2).
- The source list **hides** a picture that is too small, although an upload of it is accepted with a
  mark (§4.2).
- A picture in a **protected** folder is offered when the person may read it; one below a **sealed**
  folder never (§4.3).
- The copy carries **alt and caption** (§4.4).
- The crop closed without «Übernehmen» **leaves the copy** in the target folder (§4.4).
- The same original chosen twice for the same folder gives **one** entry (§4.4).
- A legacy profile (no `format`) is not a name for the new config; it stays on the folder (§2.6).

---

## 11. What the ADR addendum must decide

An addendum 2026-12-29 to ADR-016, drafted with stage 5, PROPOSED until the owner approves: (1) the folder is the key —
the assignment of types is config by folder path, with the grammar and precedence of §2; (2) a folder
allows a list of types, what is not in it is refused; (3) `Folder::$profile` names legacy profiles
only; (4) the type of a file is decided by the server from its content; (5) a populated folder's list
does not change by a rename or a move; (6) the picker's copy: a new document, the seal rule, the
clean public original. Point 6 of the addendum 2026-12-27 («one document per folder slot») is
reworded after Q3.

---

## 12. Open questions for the owner

In the order in which the answers unblock stages. All four are answered (Q3 and Q4: «Board decisions» below) and built.

**Q1 — Types in the config only? (before stage 2) — answered 2026-12-29: A.** The dialog shows the types
read-only (stage 3b); the field stays for profiles without `format`.
Today a folder gets its image profile in the folder dialog. From now on the assignment stands in the
config, at the folder's path.

- **A** — Config only. The dialog SHOWS the folder's types; they cannot be changed there. The field
  «Bildprofil» stays for old profiles without a format. The decided dialog field «Bild- oder
  Videotyp» (D10) is not built.
- **B** — Config, and the dialog may override a single folder on top.

Recommendation **A**: one single place that says what a folder takes. With B the question «why does
this folder refuse my file» has two possible answers.

**Q2 — Renaming or moving a folder when that changes its types (before stage 2) — answered 2026-12-29: A.**
Owner: a fixed hierarchy is not torn apart. The refusal says why.
The path is the key. If `kachel` is renamed, or a project is moved to an area without a matching
entry, the folder would have other types or none.

- **A** — Refused while files lie in it (the message names the folder and one file). An empty folder,
  and a folder whose types stay the same, move freely. This is the rule «a folder with videos does
  not change its video type» (D11), for all types.
- **B** — Allowed. Every entry keeps its type and gets the mark «Typ passt nicht zum Ordner»;
  pictures can be recomputed, videos cannot.

Recommendation **A**: nothing can fall out of its config in silence, and there is no mass
recomputation. An archive stays possible: `archiv/*/kachel` gets the same list in the config.

**Q3 — How does the father project know which entry is its tile? (before stage 3a)**

- **A** — The record's field stores the entry's number (as today). A picture uploaded in the Drive
  straight into `kachel` appears in the picker under «In diesem Ordner» and is chosen with one click.
  Earlier tiles stay in the folder until someone deletes them.
- **B** — The folder is the answer: `kachel` holds exactly one entry (`max => 1` in the config). A
  new entry replaces the old one (trash), in the Drive and in the picker alike; the project reads
  «the entry of the folder» and needs no field.

Recommendation **A** for the first build: no new mechanism, and nothing is deleted by an upload. B is
closer to «the folder is the key» and stays possible — the config is shaped so that `max` can be
added later without breaking a project. Cost of B: about 150 lines and one rule for what the Drive
does at the second upload.

**Q4 — Choosing existing videos from the Drive (way 1 for videos): now or later?**

- **A** — Later. A video reaches the target folder through «Neu hochladen» only.
- **B** — Now: fitting videos are offered and copied.

Recommendation **A**: a copy doubles files of several GB within one request, which the hosting may
cut off; a video has no crop that would make the copy the slot's own; and a file must pass the sizes
of the TARGET's type, which a video made for another slot rarely does.

---

## 13. Later — not in this plan

Way 1 for videos (Q4); a cardinality per folder entry (Q3 B); «Kopieren nach …» in the Drive; a
reserved list name for «plain files too» in a typed folder; `accept` `video` / `file` for a field
without a slot; a poster picture of one's own; WebM; TIFF / HEIC as sources; an indexed source query
for database persistence.

## Board decisions (owner 2026-12-29, evening)

Both boards on the developer canvas (`project/PickerSlot.dc.html`, `project/VideotypDrive.dc.html`) are accepted. Answers:

- **Q3 = A.** The host record stores the chosen entry's id, as today; the folder decides nothing about which entry counts. No cardinality in the config.
- **Q4 = A.** Existing videos are not offered for choosing; videos enter by upload only. Later, if needed: offer only videos that pass the target type's sizes (the owner's idea).
- **Picker, «Aus dem Drive»:** a click on a picture opens the enlargement; only «Übernehmen» takes it. (As built: the same picture taken twice into one folder is ONE copy, by checksum; since 2026-12-31 with «Bilder einzeln anpassen» on the copy is made by «Übernehmen» of «Bild anpassen» — DMS-DRIVE-TAKE-001 in [`documents.md`](../topics/documents.md).)
- **Picker, upload:** a single freshly uploaded file is chosen at once (the picker closes, the field is filled); with several files one click chooses.
- **Type names on screen:** an optional `label` per type in the config; without it the derived name.
- **Drive menu entry for a stored display video:** «Video anpassen …» (not «Grösse ergänzen …»), for every display video.
- The picker has two tabs, «In diesem Ordner» (since 2026-12-31 «Hochladen») and «Aus dem Drive»; the upload zone stands above the folder's entries.
- **«Poster ändern» shows each file whole** (owner, later the same evening: «the config defines which formats exist, and every
  video has its poster»). Replaces D5 of the video plan («the stage shows the film as the website shows it»); its D5a has the
  detail: the file's own shape, a tab only for a size that has a file, no stand-in, one moment for all files. The backend says
  nothing about how the website shows a video.

## Status and next steps (2026-12-29, end of day)

**State.** Everything of this plan and of the video-type plan is built on branch `video-type` (worktree `z77-framework-wt-video-type`), last code commit `b2987c2a`, docs up to this commit. NOT merged into `main`, NOT pushed (owner decision: commit only). `origin/main` is at `67249986`; local `main` is two docs commits ahead (`c6c1de1d`, `8ca1accd`: the video-type plan and its review), also not pushed.

**Tests.** Last run 2026-12-29: `php tests/run.php dms backend-access content-media-editor` — 30 harnesses, 30 ok. No browser has run any of the new scripts (`media-pick.js`, `video-assign.js`, the type select in `image-adjust.js`) — the hand checks are their first real test.

**Next steps, in order.**
1. Done: `video-type` is merged into `main`.
2. A client project switches (its own session): the three config files, the controller with `slot` and `MediaField::refusal()`, role lines if it has its own Drive role list — list in [`dms-images.md`](../01-handbook/dms-images.md) «Upgrade notes». Existing mixed project folders: new subfolders per element; pictures come in through «Aus dem Drive» or a one-off script.
3. Owner: hand checks in the browser — the table of 24 points is in the handbook's upgrade section / the stage reports (Drive → picker → video → website), with a real phone export (HEVC, expected: refused with the H.264 hint) and a HandBrake export.
4. Owner: approve the ADR-016 addendum 2026-12-29 (PROPOSED).

**Open points for the owner (small).**
- **Answered 2026-12-30: stays.** «Aus dem Drive» lists the newest pictures first (builder's choice).
- **Answered 2026-12-30: stays.** A picture readable by its own right but lying in an unreadable folder is not offered (builder's choice).
- **Answered 2026-12-30: `write` on the slot folder is enough to supplement a video through the picker** (was: `manage` on the video).
  Owner: the folder belongs to one element of the website and a team works on it; who may create videos there and empty the
  field may also deliver a size. Built: `VideoTypeService::inSlot()`. It covers adding a file to a free size and changing a poster
  (a new one can be taken from the film at any time). **Replacing or removing a stored size keeps `manage`**, for every size and not
  only the leading one: the old file is deleted for good. The window then does not offer it and names the reason. The Drive is
  unchanged (ADMIN, `manage`). This replaces the `manage` lines of «As built — stage 4».
  **Changed 2026-12-31 by the owner: `write` on the slot folder is enough for replacing and removing too** (the assistant had
  recommended to keep `manage`). The Drive, and overwriting another video by its name, still take `manage`.
- **Answered 2026-12-30: built.** `mediaSrcset()` and `mediaVideo()` take the document id (int) next to the path (string), same rules, same
  answer; one resolver, `DocumentService::named()`. This replaces «A helper by id is not built» of stage 5. The block renderer already
  worked from the id and is unchanged.
- **The ADR-016 addenda 2026-12-27 and 2026-12-29 stay PROPOSED** until the owner's browser test (owner 2026-12-30).
- Nine unrelated `.min.js` files are older than their sources (kernel `panel-toggle`; module-backend `backend-user/list`, `content/slot`, `navigation/edit`, `navigation/list`, `password-toggle`, `shell`, `system/cache`; module-member `login-wait`) — not touched here.

**Working rule proposed for `CLAUDE.md` (owner to decide).** A base rule is checked against a real project case before it is fixed: work one real case through it in the owner's own words (folders, files, clicks) and let him confirm the result step by step. (2026-12-29: «one folder = one type» and then «the field decides the type» were both fixed without that check.)
