# Bauplan — video types: display videos with checked sizes and a poster (module-dms)

**Status:** `[PLAN]` — 2026-12-29. Not built, not reviewed yet. The owner decisions of 2026-12-29
(§3) are recorded in [`documents.md`](../topics/documents.md#pending) → `## pending` →
DMS-VIDEO-TYPE-001; this plan implements them and does not reopen them. §16 holds the questions that
are still open; the text above them follows the recommendations and is adjusted to the answers.
**Model:** [`image-tool-bauplan.md`](image-tool-bauplan.md) — the video type mirrors the image type
wherever the same thing happens (folder assignment, marks, picker, window after the upload).
**Builds on:** [ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md) §8,
[`dms-images.md`](../01-handbook/dms-images.md), [`backend-screen.md`](../01-handbook/backend-screen.md)
(Rule 8), DMS-CHUNK-001 and DMS-IMAGE-OUT-001 in [`documents.md`](../topics/documents.md).

---

## 1. Goal

The picker and the uploader treat a video as ONE of two things:

- a **plain file**, like a PDF, a DOC or an IFC: stored as uploaded, exactly as today;
- a **display video**: defined in the config, part of a page's assets. Only then is the upload a
  steered flow, as the upload of an image into an image type is.

The server never converts a video. A person delivers one finished MP4 per configured size; the
framework checks each file, stores the set as one document, makes the posters and hands a template
the right file per screen. An installation that configures no video type notices nothing (the two
poster fixes of stage 1 excepted).

## 2. Gate

Nothing is built before: (1) the owner's answers to §16; (2) the critical review of this plan;
(3) the boards of §11, for stage 6 only — stages 1 to 5 draw no window.

## 3. Owner decisions (2026-12-29) → where they land

| # | Decision | Section |
|---|---|---|
| 1 | A display video lies in its own folder with a **video type**, never in an image-type folder. One slot = one folder; the folder's profile names the type, resolved and inherited like an image profile | §5, §6 |
| 2 | The content field says what it wants (image, video, file); the picker shows only that. The folder's type is checked on the server at upload, in the Drive too. What does not fit is refused with a hint, like a transparent picture into a JPG type | §8, §9 |
| 3 | The server converts nothing. One finished file per configured size. JavaScript takes the poster frame from the video, the server computes the poster sizes | §8, §10 |
| 4 | Not all sizes are required; a missing one falls back to an existing one at delivery | §12 |
| 5 | Check at upload from the MP4 header, in pure PHP. No `fit`: the size's aspect within 1 % and at least its dimensions, no upper cap, the window shows the file size. `cover`: any aspect, width AND height at least the container's. `contain`: any aspect, at least one side reaches the container. The helper hands `fit` to the template (`object-fit`) | §5, §7, §12 |
| 6 | MP4 only; WebM later | §7 |
| 7 | The window at the upload assigns and checks (file ↔ size, dimensions ok or refused, file size, poster). No compressor, no conversion | §8, §11 |

## 4. Verified starting point (2026-12-29, read in the code)

| Fact | Where (`packages/module-dms/src/…`) |
|---|---|
| A document has one original (`orig.<ext>`) and a flat `variants` map; a row carries its own `ext` and content stamp `sum`. Address, ETag, static copy and `resolve()` read them, so an `mp4` row beside `jpg` rows fits | `Entities/Document.php`, `Images/ProcessedVariant.php`, `Services/DocumentService.php` (`variantExt()`, `buildPublicUrl()`, `serve()`) |
| `mimeForExt()` knows image formats only; an `mp4` variant falls back to the document's MIME (right by luck while the document is an MP4) | `DocumentService.php:847` |
| **An overwrite empties the whole blob directory first** (`blob->delete($id)`). For a video with sizes that would delete every other size | `Services/SaveService.php:405`, `:514` |
| Same-name handling is per FILE: two size files have two names, so today they become two documents | `Services/UploadService.php` `findLiveByName()` |
| `Folder::$profile` is ONE name, looked up in the image registry only. An unknown name falls back SILENTLY to the partition's `default` | `SaveService::resolveProfile()` `:1460`, `chainInfoOf()` `:1495` |
| `needsImageRecompute()` compares a picture's recorded profile with the folder's | `DocumentService.php:1744` |
| A video's poster runs through `legacySpecs()` into `s/m/l/xl`, and the document's width / height are the POSTER's (longest edge 1250 px), not the video's | `SaveService.php:330`, `upload-poster.js` |
| **DMS-POSTER-GEN-001 is no one-line fix:** `saveGenerated()` drops `posterBytes`, and `save()` → `storeBytes()` has no poster branch at all | `SaveService.php:555`, `:159` |
| The overwrite path ignores the poster (a TODO); `UploadService` already puts it into the request | `SaveService.php:408` |
| The rebuild answers `not-image` for a video: the poster's source frame is not stored | `SaveService.php:634` |
| Chunked upload: staging outside the web root, bound to its owner, 24 h life, at most 10 open per person; `finish()` stores | `Services/ChunkedUploadService.php` |
| **The picker has neither the chunked transport nor the poster provider**: a video above the PHP limit cannot come in there, a smaller one gets no poster | `_pick.tpl.php`, compare `_upload.tpl.php` |
| The `chunk-*` actions are ADMIN in the backend (only `pick*` and `adjust*` are EDITOR); a chunked finish answers with the DRIVE's panes | `backendConfig.inc.php`, `DriveControllerTrait::chunkUploadCommands()` |
| Commands of an upload run are dropped when ONE file failed (only a `replace-html` outside the rows survives) | kernel `upload.js` `done()`, `leavesRows()` |
| A transport's `accepts(file, config)` does not see the form, so it cannot know the target folder | `upload.js` `carrier()` |
| `MediaField::ACCEPT` knows `''` and `image`, and `accepts()` judges the KIND only — it cannot tell a display video from a plain one | `Ui/MediaField.php:25`, `:54`; callers `MediaPickerTrait`, `Content/ContentDocuments` |
| Alt text and caption are offered for images only | `_edit.tpl.php` (`$isImage`) |
| `finfo` names an MP4 by its brand (probed on the dev machine with synthetic headers): most brands `video/mp4`, `M4V ` `video/x-m4v`, `qt  ` `video/quicktime`, and `MSNV` (some cameras) **`audio/mp4`** | `UploadedFile::sniffMime()` |
| A public video keeps its metadata, a phone's GPS position included | documents.md DMS-PUBLIC-CLEAN-002 |

## 5. Config — video types

**Where: a sibling file**, `override/z77/module/dms/src/App/Config/videoTypesConfig.inc.php`, with
the structure of the image profiles (partition → type → sizes). The framework ships none.

Why not inside `imageProfilesConfig`: Rule 2 asks for a source whose NAME says what it is about, and
a video type in a file called «image profiles» is what the rule forbids. The two share no key either
(`format`, `quality`, `sharpen` mean nothing here). The price: a folder stores one profile name, so a
name must be unique across both files of a partition — checked at load, it throws.

```php
<?php
namespace Z77\Module\Dms\App;

return [
    'front' => [
        'tile-video' => [                       // no 'fit': a file has the size's own aspect
            't550'  => ['w' => 550,  'h' => 800],
            't1100' => ['w' => 1100, 'h' => 1600, 'media' => '(min-resolution: 1.5dppx)'],
        ],
        'slider-video' => [
            'fit'     => 'cover',               // any aspect, the page fills the container
            'mobile'  => ['w' => 768,  'h' => 1024, 'media' => '(max-width: 768px)'],
            'desktop' => ['w' => 1920, 'h' => 800],
        ],
    ],
];
```

- `w` and `h` are required on every size: without `h` there is neither an aspect nor a container.
- `fit` (`cover` | `contain`, absent = same aspect) belongs to the TYPE, once: the helper hands ONE
  `object-fit` to the template.
- `media` = the CSS media condition of the size, handed out as `<source media>`. **Exactly one size
  has none**: the base, always the last source. It may ask for the screen width or the pixel
  density, which is what separates a tile's two sizes (§16 Q1).
- Sizes may have different aspects (upright for the phone, wide for the desktop); an image type
  cannot do that.
- **Checked strictly at load, each throws with the key's name:** a missing `w` / `h`, not positive
  integers; an unknown `fit` or an unknown key; none or two sizes without `media`; an empty `media`
  or one with `<`, `>`, `"`, `{`, `}`, `;`; a type named `default` or `admin` (a `default` would turn
  every unassigned folder of the partition into a video slot); a name the image profiles of the
  partition use; a size named `s`, `m`, `l`, `xl`, `orig…` or `poster…` (names of the store).

Classes, beside `Images/`: `Videos\VideoType`, `Videos\VideoSize`, `Videos\VideoTypeRegistry`.

**Folder assignment:** `Folder::$profile` unchanged. `FolderService::setProfile()` accepts a name from
either registry, the folder dialog offers both in two groups. Resolution = the nearest assignment up
the chain, as today:

- nearest name is a video type → the folder is a video slot; `effectiveProfile()` answers null there
  and MUST NOT fall back to `default`;
- `needsImageRecompute()` answers false in a video slot. Otherwise a folder with pictures that gets
  a video type by mistake would have its picture sizes recomputed to the Drive ladder.

## 6. Data model

**One document per video, its sizes as variant rows.** The alternative, one document per size file,
was weighed and dropped: a content field stores ONE document id, and texts, access, delivery mode,
order, move and trash would all have to be kept in step across several documents.

**What is «the original» when there are only uploaded sizes?** One of them. The first set stored
names a **leading size**, the largest file; its bytes are the blob `orig.mp4` and its row points
there (`blob: 'orig'`) instead of holding a second copy. A larger file added later does not take
over the lead. So everything that reads an original —
download, chunked download, ZIP, the checksum, the player — works unchanged.

```php
'variants' => [
    'desktop'        => ['w' => 1920, 'h' => 1080, 'bytes' => 9120334, 'ext' => 'mp4', 'sum' => '1f…', 'blob' => 'orig', 'name' => 'hero-wide.mp4'],
    'mobile'         => ['w' => 1080, 'h' => 1440, 'bytes' => 3120334, 'ext' => 'mp4', 'sum' => '9a…', 'name' => 'hero-phone.mp4'],
    'poster-desktop' => ['w' => 1920, 'h' => 1080, 'bytes' => 210334,  'ext' => 'jpg', 'sum' => '…'],
    'poster-mobile'  => ['w' => 1080, 'h' => 1440, 'bytes' => 140334,  'ext' => 'jpg', 'sum' => '…'],
    's' => […], 'm' => […],                       // Drive previews, from the leading size's frame
],
'video' => [                                      // Document::$video, server-set, no #[Clean]
    'leading'  => 'desktop',
    'posterAt' => 2.4,                            // second the frame was taken at
    'by' => 12, 'at' => '2026-12-29T10:00:00.000000+00:00',  // stale-edit stamp (SaveService::editStamp())
],
```

`video` absent = a plain video, every existing document; no migration. A display video = `video` not
empty. `Document.profile` keeps the type's name; `width` / `height` are the leading FILE's display
dimensions, no longer the poster's.

**One new resolver:** `DocumentService::variantBlob($doc, $name)` → blob name and ext, honouring
`blob`. It replaces the direct `blob->path()` / `get()` for a variant in `serve()`,
`publicFileForPath()`, `send()` and `materialize()`. `mimeForExt()` gains `mp4` → `video/mp4`.

| Operation | What happens |
|---|---|
| **Add a size later** | The window of the document (§8): new blob, new row; address, id, access stay |
| **Replace one size** | Only that blob, its row and its poster; the leading size: `orig.mp4` is replaced and `checksum` / `sizeBytes` / dimensions follow. NEVER through `replaceUpload()` (§4: it empties the directory) |
| **Remove a size** | Row, blob and poster go. The leading size: the largest remaining file is renamed to `orig.mp4` and becomes leading. The last size cannot be removed — that is deleting the document |
| **Overwrite** (same name uploaded into the folder) | The window asks «überschreiben?»; yes = the whole set is replaced, id, slug, address and access stay; `manage`, not sealed, no retention — the guards of `replaceExisting()` |
| **Move** | Metadata only. Same type in the target: nothing else. Another type or none: the document keeps its stored type and is delivered by it, mark «Videotyp des Ordners geändert», the window offers its files for the new sizes. Nothing can be recomputed, so nothing is changed silently |
| **Delete / restore / purge** | Unchanged: the blob directory goes as a whole |
| **Config changed** | Size added: mark «Fassungen fehlen». Size enlarged: «Kleiner als Videotyp». Size removed: its row is ignored and goes with the next «Übernehmen». The type's name removed: the helper answers with the leading file alone |

Order of every write: probe all files → under the lock read the document again and compare
`video.at` → `invalidateMaterialized()` BEFORE the map changes (names come from the current map) →
blobs → rows and record → blobs of vanished rows → `ActivityLog` (`document.uploaded` for a new one,
new event `document.video-changed` for a changed one). The lock is the existing `ComputationLock`:
the posters are computed inside.

**Address, token, ETag, static copy:** `/media/<path>/<slug>.<size>.mp4?v=<sum>`, all existing
mechanics. The slug in a video slot is unique regardless of the extension (as in an image-type
folder): two videos of one name would share `<slug>.s.jpg`. **Rebuild:** `dms-rebuild-variants`
keeps skipping videos — the sizes are uploads, and the frames are not stored.

## 7. The MP4 probe

`Videos\Mp4Probe` in module-dms: reads a file path, answers a `Videos\VideoInfo`, no DI, no config —
the place and style of `Images\Metadata\ExifOrientation`. Not in the kernel: nothing else there
needs it (Rule 9 asks for sharing where a pattern recurs). Not in `z77/imaging`: that package
computes pictures.

**What it reads.** An MP4 is a list of boxes, each with a length and a four-letter name. The probe
walks the top-level boxes by SEEKING (`mdat` is never read, so a multi-GB file with `moov` at the
end costs a few reads), then inside `moov` only: `mvhd` (duration), and per `trak`: `tkhd`
(enabled flag, display width / height, rotation matrix), `mdia/hdlr` (video or sound), `stsd` (codec,
`avcC`: profile, chroma, bit depth). 64-bit lengths and «length 0 = to the end» are handled.

- Dimensions = `tkhd` width / height (the DISPLAY size, pixel aspect included), swapped for a quarter
  turn. Zero there: the sample entry's size. A matrix that is no multiple of 90°: refused.
- The first enabled video track counts; more than one: refused («mehrere Bildspuren»).
- Limits against crafted files: at most 10 000 boxes, depth 8, a parsed box at most 1 MB, every
  length inside its parent; else `MalformedVideo`. Never a loop, never a large allocation.

**What can be verified, honestly:**

| Verified in pure PHP | NOT verifiable without a decoder |
|---|---|
| It is an MP4 container with a complete header | That the picture decodes, or is not black |
| Dimensions, rotation, duration, picture and sound codec AS DECLARED | That the stream matches the declaration |
| H.264 profile, 8 bit, 4:2:0 (what browsers play) | A damaged middle of the file (the chunk hashes prove a true copy of the person's file, not a sound one) |
| `moov` at the end (starts later), a position tag in the metadata | Visual quality |

The window plays the file in the person's own browser before it is stored (§8) — the practical
answer to the right column.

**Verdict per file:** container not MP4 (`.mov`, `.webm`, a renamed AVI) → refused; codec other than
H.264 8 bit 4:2:0, or sound other than AAC / MP3 / none → refused with its name (§16 Q6); `moov` at
the end, a fragmented MP4 or a position tag → accepted with a hint. **The probe decides, not
`finfo`** (§4: `audio/mp4` for some cameras): in a video slot a file that passes is stored as kind
`video`, MIME `video/mp4`, ext `mp4`. Everywhere else `finfo` decides as today.

**The size check** (`VideoSize::judge(VideoInfo)`, one method for upload, window and marks; W × H =
the file, w × h = the configured size):

| `fit` | Passes when | Example refusal |
|---|---|---|
| absent | `abs((W/H)/(w/h) − 1) ≤ 0.01` AND `W ≥ w` AND `H ≥ h` | «1920 × 1080, verlangt Seitenverhältnis 550 × 800» |
| `cover` | `W ≥ w` AND `H ≥ h` | «1280 × 720, verlangt mindestens 1920 × 800» |
| `contain` | `W ≥ w` OR `H ≥ h` | «640 × 360, verlangt 1920 breit oder 800 hoch» |

## 8. Upload flow — Drive and picker alike

**Nothing is stored before «Übernehmen».** A video for a video slot always travels through the
chunked transport, whatever its size, and stops in the staging area that exists already. So a closed
window leaves no half document, and several files of one video cannot race for one document.

1. The person drops one or more MP4 into the upload (Drive: target = a video slot; picker: the shown
   folder is one). The line «Videotyp: Slider · 1920 × 800, 768 × 1024 · MP4» stands where «Bildtyp: …»
   stands. The switches «Bilder einzeln anpassen» and «Originalbild unverändert ausliefern» do not appear.
2. Each file: `chunk-begin` (refuses a name that is not `.mp4` at once) → `chunk-append` … → new
   **`chunk-stage`** instead of `chunk-finish`: complete and exact size, checksum streamed, probe;
   the result goes into the manifest, the answer carries the command `dms-video {id, url}`.
3. When the run is over the ids are collected (as `dms-adjust` does) and ONE window opens:
   «Video zuordnen». **One run = one video.**
4. The window shows per configured size the assigned file, its dimensions, ok or the reason, its file
   size; files that fit nowhere stand below with their reason. The assignment is prefilled: files
   from the largest down, each to the largest free size it passes. The person may change it.
   A size may stay empty: the window says which file will stand in (§12).
5. The poster (§10). Then «Übernehmen» → `drive/video-apply`: the posted form names upload ids,
   sizes, the display name and the frames. The server judges EVERYTHING again from the staged files
   (Rule 7) and stores the set. At least one size is required.
6. Closing without «Übernehmen» → `drive/video-discard`; what is left expires after 24 h as every
   chunked upload does.

**The same window later** («Video zuordnen …» in the details and the ⋮ menu): the stored files are
listed as well; «Datei wählen» adds one through the same staging; a stale stamp is refused with
«inzwischen geändert, neu laden».

**The gate for every other way in.** The rule sits in `SaveService`, before anything is stored, on
all four byte paths — so the single-request upload, an importer and a module are caught too:

- a file that is no display video into a video slot → refused: «Dieser Ordner nimmt nur Videos (MP4)
  vom Typ «Slider» auf.» (§16 Q5);
- one MP4 through the ordinary path (no script, `saveGenerated()`) → probed; it takes the largest size
  it passes, without a poster; passes none → refused with the reason;
- an overwrite of a document that carries `video` through the ordinary path → refused, pointing to the
  window. Importers with several files use `VideoTypeService::store($folderId, $name, $files, $posters)`,
  the method behind the window.
- A MOVE of a document that is no video into a video slot is refused with the same sentence (a bulk
  move skips those rows and names them). A plain video may be moved in: mark «Fassungen fehlen»
  until its file is assigned in the window.

**Pieces**

| Piece | What |
|---|---|
| `Services\VideoTypeService` | `state`, `store`, `apply`, `discard`; gates: `write` on the folder for a new video, `manage` on the document for a stored one |
| `ChunkedUploadService` | `stage($id)` and `withStaged($ids, $fn)` (owner check and lock of the manifests while the files are taken over by rename) |
| `Ui\VideoAssignTrait` | `videoAction` (GET, the window), `videoApplyAction`, `videoDiscardAction` (POST, CSRF) — the twin of `ImageAdjustTrait`, `region` included: in the picker the grid reloads behind the window |
| `partials/uploadImageType` | becomes the line of BOTH kinds (label «Bildtyp» / «Videotyp»), same partial, renamed `uploadTargetType` |
| `documents/video-assign.js` | collects `dms-video`, runs the window; values with `textContent` only |
| `documents/chunk-upload.js` | the transport takes every file for a video slot and ends in `chunk-stage` |
| kernel `upload.js` | (a) a transport's `accepts()` gets the form as third argument; (b) a command marked `always` also runs when another file of the run failed — else one lost connection would hide the window for the files that arrived |
| picker | gets the chunked transport ending in `chunk-stage` for a video slot (the poster comes from the window); for `accept` `file` also the normal chunked transport and the poster provider, answered with its own grid instead of the Drive's panes |

Without the script a person can still store ONE file per video (the ordinary path above).

## 9. Picker, content field, roles

`MediaField::ACCEPT` becomes `''`, `image`, `video`, `file`; `accepts()` takes the DOCUMENT instead of
its kind (all callers are in module-dms, §4).

| `accept` | Shows | Upload into the shown folder |
|---|---|---|
| `''` | everything, as today | as today |
| `image` | kind image, as today | as today; a video slot shows the note «Dieser Ordner nimmt nur Videos auf.» |
| `video` | display videos only | only into a video slot; else the note «Dieser Ordner hat keinen Videotyp.» |
| `file` | plain files: every document that is neither a display video nor an image-type picture (§16 Q8) | any folder without an image or video type |

- `ContentDocuments::refusal()` asks the same predicate on save and names the wanted kind.
- Window titles: «Video auswählen», «Datei auswählen». The tile of a video shows its `s` poster.
- CONTENT-SCHEMA-002 (2) (`accept` knows only images) is settled for video and file by this.

**Role lines** (backend, coarse first line; the gate is the DMS right): `videoAction`,
`videoApplyAction`, `videoDiscardAction` and `chunkBeginAction`, `chunkAppendAction`,
`chunkStatusAction`, `chunkStageAction`, `chunkAbortAction` → EDITOR, because the picker is EDITOR
(§16 Q9). `chunkFinishAction` follows for the picker's `file` upload. Every one of them checks `write`
on the folder and the owner of the upload in the domain already.

## 10. Poster

- **Frame:** the window plays the leading file from the person's own computer (the `File` object, no
  server round trip; for a stored video the gated preview address). A time slider and «Dieses Bild
  nehmen»; preset as today (5 s for a clip over 15 s, else 1 s).
- **One frame per size**, all at the same second, each taken from ITS file: an upright phone file
  needs an upright poster. The browser sends them with «Übernehmen», as wide as the file but at most
  twice the configured width, JPEG 0.92. The present 1250 px and 0.75 stay for plain videos.
- **Ladder:** `poster-<size>` per stored size (width: the frame's), plus `s` and `m` for the Drive from
  the leading frame. `l` / `xl` are not made. Computed by the existing GD path as JPG at
  `imageVariantQuality`; no new config key.
- **Server check:** an image by content, memory guard, aspect equal to its file's within 2 %. A bad
  or missing frame never fails the video: mark «Standbild fehlt», `poster` = null.
- **Limits:** a `<video>` takes ONE poster address, no srcset (§12). Changing only the poster later:
  the same window, the frame is taken from the stored file.
- **The two known bugs are in scope, as stage 1 of their own** — they touch the lines this plan
  changes, and plain videos profit: DMS-POSTER-GEN-001 (pass `posterBytes` on AND give `storeBytes()`
  the poster branch, §4) and the poster on overwrite (the TODO in `replaceUpload()`, its twin
  `replaceBytes()`).

## 11. Backend screens — boards needed before stage 6

Each on the developer canvas, checked item by item by an agent against `backend-screen.md` and the
named existing board, then shown to the owner. No board is part of this plan.

| Board | Content | Compared with |
|---|---|---|
| **V1 «Video zuordnen»** | The window after an upload: name, sizes with file / dimensions / verdict / file size, unassigned files with reasons, poster with slider; states: all fine, one size empty, one file refused, nothing fits, «überschreiben?» | «Bild anpassen» 3a / 3b |
| **V2 the same window for a stored video** | Stored files, add / replace / remove a size, new poster, type changed | V1 |
| **V3 upload window and picker** | The line «Videotyp: …», notes and refusals, the picker with `video` and `file` | the Drive's upload window, the picker |
| **V4 Drive list, details, folder dialog** | Marks, the lines «Videotyp» and «Fassungen» in the details, «Video zuordnen …» in details and ⋮, the folder field with both groups and its label (today «Bildprofil»), alt / caption for videos | list, details and folder dialog of today |

Marks, derived on display and never stored (`Videos\VideoMarks`, the twin of `ImageMarks`): «Fassungen
fehlen: Handy», «Kleiner als Videotyp», «Videotyp des Ordners geändert», «Standbild fehlt».
Explanations go into the help with field sections (Rule 8).

## 12. Delivery — `mediaVideo()`

New global helper beside `mediaSrcset()`, backed by `Videos\MediaVideo` (the twin of
`Images\MediaSrcset`): `mediaVideo(string $path): ?array`.

```php
<?php if ($v = mediaVideo('front/slider/see.mp4')): ?>
<video width="<?= e((string) $v['width']) ?>" height="<?= e((string) $v['height']) ?>"
       <?php if ($v['poster']): ?>poster="<?= e($v['poster']) ?>"<?php endif; ?>
       <?php if ($v['fit']): ?>style="object-fit: <?= e($v['fit']) ?>"<?php endif; ?>
       aria-label="<?= e($v['alt']) ?>" muted autoplay loop playsinline>
    <?php foreach ($v['sources'] as $s): ?>
    <source src="<?= e($s['src']) ?>" type="video/mp4"<?php if ($s['media']): ?> media="<?= e($s['media']) ?>"<?php endif; ?>>
    <?php endforeach; ?>
</video>
<?php endif; ?>
```

- Returns `{sources: [{src, media, width, height, poster}], poster, width, height, fit, alt,
  caption}`. Sources in the order of the config, the base last. `width` / `height` = the CONFIGURED
  size, i.e. the slot, so the page does not jump; the top-level values are the base's.
- `muted`, `autoplay`, `controls`, `loop` are the template's: it knows what the video is for.
- **Null** when the path names no publicly delivered display video — a plain video or an image too.
- **Poster per screen:** the top-level `poster` is the base's. A template that needs the upright one
  on the phone lays a `<picture>` over the video, built from `sources[].poster`.
- **Fallback for a missing size:** (1) a stored size of the same aspect (1 %): the next larger, else
  the next smaller; (2) else the stored size of the nearest aspect, and `fit` is then handed out as
  `cover`, so the slot stays filled (§16 Q2). Sources that end up with the same file and are
  neighbours are merged; if only one file is left it goes out alone, without `media`.
- **Browsers:** `<source media>` inside `<video>` is evaluated once at page load, turning the phone
  does not swap the file. To my knowledge Safari always had it, Chrome and Firefox have it again
  since about version 120 (end of 2023); older ones take the FIRST source. To be confirmed in stage 5,
  together with `object-fit` acting on the poster.
- Only effectively public documents are answered, as in `mediaSrcset()`.
- Static copy as today: the first hit copies the file into `public/media` and is answered by PHP, the
  next ones by the web server (disk use: twice the public sizes).

A framework content block (`media-video`) is not part of this plan (§16 Q10).

## 13. Legacy — what stays exactly as it is

- A video in a folder without a video type: upload, chunks, poster `s/m/l/xl`, player, address — no
  probe, no window. Only the two poster bugs are fixed.
- A video in an IMAGE-type folder: as today (plain file with poster), see §16 Q5.
- `accept` `''` and `image`, `mediaUrl()`, `mediaImage()`, `mediaSrcset()`: unchanged.
- An installation without `videoTypesConfig` never loads the registry beyond the missing file.

## 14. Stages

Every stage: ask the owner before each test run (which harness, why, how long); commit with the
manual check list. Parallel builders work in one git worktree each with its own `composer install`;
the merging session registers the new harnesses in `tests/groups.php` (group `dms`) — two builders
editing that file would collide. `upload.js` is a kernel file: name the harnesses, never `--changed`
(TEST-RUN-001).

| Stage | Deliverable | Depends on | Harness | Owner checks by hand |
|---|---|---|---|---|
| **0** | §16 answered, review done, ADR-016 addendum drafted; boards V1–V4 drawn and agent-checked | — | — | Boards |
| **1** | The two poster bugs, plain videos | — | new `dms-video-poster` (generated, uploaded, overwritten, bad poster) | Overwrite a video in the Drive: the thumbnail is the new one |
| **2** | `Mp4Probe`, `VideoInfo`, limits, codec verdict | — | new `dms-mp4-probe` (boxes written by the test: `moov` first and last, 64-bit lengths, a sparse file above 4 GB, rotation, pixel aspect, HEVC, 10 bit, two tracks, truncated, box bombs; plus a few small real files) | — |
| **3** | `videoTypesConfig`, registry, `VideoSize::judge()`, folder assignment, `effectiveProfile()` in a video slot | — | new `dms-video-types` A–C (parse, throws, name clash, the three `fit` rules at their limits, inheritance); `dms-image-types` unchanged | Assign a type to a folder |
| **4** | `Document.video`, `variantBlob()`, `VideoTypeService`, `chunk-stage`, gates on the byte paths, move, marks, slug, activity | 1, 2, 3 | `dms-video-types` D–J (add / replace / remove a size, the leading one too; overwrite; stale edit; move; refusals; editor without right; foreign upload id); `dms-chunked-upload`, `dms-media-invalidate`, `dms-activity`, `dms-image-types`, `dms-zip-bundle` | — (no screen yet) |
| **5** | `mediaVideo()`, fallback, `MediaField` `video` / `file`, `ContentDocuments` | 4 (the row shape of §6; can start against fixture documents) | new `dms-video-delivery`; `dms-media-picker`, `content-media-blocks`, `content-media-editor` | A test page: phone, desktop, high density; one size missing |
| **6** | Window, Drive, picker, kernel `upload.js` (a) and (b), role lines, help | 4, boards | new `dms-video-assign`; `upload-component`, `dms-media-picker`, `dms-image-adjust`, `js-min-markers` | The whole flow with real files, as admin and as editor; close the window half-way |
| **7** | Handbook `dms-videos.md`, topic doc (rules, known issues), CHANGELOG, group `dms` once; first project switches | 5, 6 | group `dms` | The project's slider live |

**Side by side:** 1 + 2 + 3 (1 and 3 both touch `SaveService`, in different methods), then 4 alone,
then 5 + 6. The boards of stage 0 can be drawn while 1 to 4 are built.

## 15. Risks

| Risk | Counter |
|---|---|
| An ordinary overwrite deletes all sizes (§4) | Display videos never reach `replaceUpload()` / `replaceBytes()`; asserted in stage 4 |
| A crafted MP4 keeps the parser busy or eats memory | Box, depth and length limits; `mdat` never read; tests with box bombs |
| Declared H.264, broken stream | The person sees the file play before «Übernehmen»; stated in §7, not hidden |
| `blob: 'orig'` forgotten at one reader | One resolver, `variantBlob()`; the harness reads every size through `serve`, the static copy and `publicFileForPath` |
| The person's browser cannot decode a file (no frame) | Codec refusal catches HEVC; else mark «Standbild fehlt» |
| A page with a 200 MB background video | The window shows the file size; guidance in the handbook (§16 Q4) |
| A phone's position in a public video | The window warns (§16 Q7); DMS-PUBLIC-CLEAN-002 stays open for plain videos |
| Chunk hashing needs HTTPS or localhost | Known from DMS-CHUNK-001; a clear message instead of an upload |
| A future enforced CSP blocks `blob:` in the poster player | Report-only today, without a `media-src`; it needs `media-src 'self' blob:` for the backend before it is enforced |
| Ten open uploads per person include staged files | Enough for one video; abandoned ones are discarded with the window |

## 16. Open questions for the owner

**1. Which file for which screen?**
A) A condition per size in the config (`media`, §5). B) The template says it, as it says `sizes` for
images. C) Derived from the size's width.
→ **A.** The size is made FOR a screen, so it is written where the size is; every template then does
the same. C fails for a tile: 550 px wide is no statement about the screen.

**2. A size is missing and the only file has another shape (wide desktop film on an upright phone).**
A) Fill the slot, the sides are cut off. B) Show the whole film with bars. C) Show only the poster.
→ **A.** The page keeps its look, and the window tells the person beforehand («Handy zeigt die
Desktop-Fassung, beschnitten»).

**3. How is the poster chosen?**
A) A frame from the film, with a time slider. B) Always automatic. C) A, plus uploading a picture of
one's own.
→ **A.** B often hits a black opening frame. C can follow when somebody asks; it needs its own checks.

**4. Is there a limit on the file size?**
A) No limit, the window shows the size; big files go up in pieces. B) A limit per video type in the
config, above it refused. C) A warning above a value in the config.
→ **A**, as decided for the dimensions. The person sees «184 MB» and decides. C is quick to add later.

**5. Wrong file in the wrong folder.**
A) A video folder refuses everything but fitting MP4s, by upload and by move; an image-type folder
keeps taking a video as a plain file, as today. B) As A, but the image-type folder refuses videos too.
C) A video folder stores other files as plain files.
→ **A.** «As today» was decided for folders without a video type, and an existing project may rely on
it. B is the cleaner separation, one line of code more: your call. C makes the folder unreliable.

**6. A film in HEVC (iPhone standard) or another newer codec.**
A) Refuse, with the hint to export as H.264. B) Accept with a warning.
→ **A.** Many visitors would see a black box, and the server cannot convert it.

**7. The film carries the place where it was shot (phone).**
A) Warn in the window. B) Refuse. C) Remove the position on the server.
→ **A** for now: cheap and honest. C is possible without converting (the entry is blanked in the
file), but it changes the person's bytes and needs its own tests; a good second step.

**8. What does a field that wants a «file» show?**
A) Everything that is not a display asset: PDF, Office, plain videos, also pictures from folders without
an image type (a press photo to download). B) As A, but no pictures at all. C) Really everything.
→ **A.** It follows your «either plain file or display file» literally.

**9. May editors do this?**
A) Yes, with their own rights: upload where they may write, change what they own or manage — as with
«Bild anpassen». B) Admins only.
→ **A.** Otherwise the picker offers an editor a field he cannot fill.

**10. A slot that may show an image OR a video.**
A) The field allows both (`image,video`), its root is a folder with two subfolders, one with an image
type, one with a video type; the template asks which it got. B) Two fields and a choice in the content.
C) One folder with both types.
→ **A, but only when a project needs it**: nothing in this plan stands in its way. C breaks «one slot =
one folder with one type». The same holds for a ready-made content block `media-video`: later, on demand.

**11. The name of the video when the files are called `see-1920.mp4` and `see-mobile.mp4`.**
A) The window has a name field, prefilled with the largest file's name; files are matched to sizes by
their dimensions, never by their name. B) The file name must contain the size.
→ **A.** The dimensions cannot lie; naming rules get forgotten.

**12. Several different videos in one go (ten slider films)?**
A) One upload run = one video, ten runs. B) The window sorts several videos.
→ **A.** With several files per video only a guess by file name could tell which belong together.

## 17. What the ADR addendum must decide

Addendum to ADR-016 §8, drafted in stage 0: (1) two natures of a video, plain file and display video;
the server never converts. (2) Video type = its own config file; one folder field, unique names.
(3) One document, sizes as rows, the leading size is the original (`blob: 'orig'`). (4) The probe
decides in a video slot, and what it cannot prove. (5) Nothing is stored before the assignment;
staging = the chunk area. (6) The size check per `fit`; the fallback at delivery. (7) Posters per
size, frames from the browser, not stored as a source, so no rebuild. (8) A move changes no file.
