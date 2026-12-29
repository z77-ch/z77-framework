# Bauplan — video types: display videos with checked sizes and a poster (module-dms)

**Status:** `[PLAN]` — 2026-12-29, critically reviewed the same day (§19 lists what the review
changed and why). **All stages built 2026-12-29 on branch `video-type`:** stage 1 (poster of plain videos), stage 2 (the probe,
«As built» in §7), stage 3 (config, size check, §14), stage 4 (record, service, staging, gates, «As built» in §8), stage 5
(`mediaVideo()`, «As built» in §12), stage 6 as stages 3c (Drive) and 4 (picker) of the folder-key plan (its §7), stage 7 (docs) with
its stage 5. **Owed: the merge into main**, the hand check in a browser and on a phone (§12), the owner's approval of the ADR-016 addendum. All questions of §16 are
answered (owner, 2026-12-29), the boards of stage 6 are decided (§3 «Board decisions», §11). The owner decisions of 2026-12-29 (§3) are recorded in
[`documents.md`](../topics/documents.md#pending) → `## pending` → DMS-VIDEO-TYPE-001; this plan
implements them and does not reopen them. §16 holds the questions and their answers; the text above
them follows the answers.
> **Refined (owner 2026-12-29):** the folder stays the key to the video type (owner decision 1 as far
> as «the folder names the type»). Refined by [`folder-key-bauplan.md`](folder-key-bauplan.md): the
> assignment is written in the config by folder path with placeholders, and a folder may allow
> several types — so a display video MAY lie beside pictures when the folder's list holds an image
> type and a video type; what is not in the list is refused. Changed by it here: the second half of
> §3 decision 1 («never in an image-type folder»), board decision D10 (the folder dialog field), the
> list «assumed and built» (replaced by the list rule), §5 «Folder assignment», the gates of §8 by
> «video slot» / «image-type folder», §9 (`accept` of the field); D11 is put to the owner again in a
> wider form (that plan's §12 Q2). Its §6.2 lists unit by unit what stays and what changes; its
> stages 3c and 4 replace stage 6 here. Everything else stands. (A note of the same day that called
> decision 1 void — «the field names the type» — rested on a misreading of the owner and is
> withdrawn.)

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

The answers to §16 are there (2026-12-29). The boards gated stage 6 only and are decided (2026-12-29, §11) — stages 1 to 5 draw no window and change no screen.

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

### Board decisions (owner 2026-12-29)

What follows from them is built in stage 6 (§11); D11, the `contain` rule and the size proposal are built already. The numbers are the
board's; it has no D7 here.

- **D1 — one step, the second only on demand.** The window assigns and checks. JavaScript takes the poster by itself; a button
  «Poster ändern» opens the poster screen (time slider and stage) only when wanted. A poster picture of one's own: later.
- **D2 — size names** as the config name capitalised plus the dimensions: «Mobile · 768 × 1024».
- **D3 — adding a size later, NO matching by name.** Picker: the content field holds the video's id; when it already has a display
  video, an upload in the picker ADDS to that video (the window opens for that document, the size preselected by the file's
  dimensions, changeable); empty field = a new video. Drive: select the video, action «Grösse ergänzen», the size preselected
  the same way; what does not fit is refused. The system proposes the size, since it reads the dimensions anyway; the
  person says what it is.
- **D4 — what the slider shows is the poster**; no button «take this frame».
- **D5 — REPLACED the same evening (owner 2026-12-29), see D5a.** It read: the stage shows the film as the website shows it,
  cropped, one tab per size.
- **D5a — the poster screen shows each FILE whole** (owner: «the config defines which formats exist, and every video has its
  poster»). The stage has the file's own shape, upright or landscape; nothing is cropped to a size. A tab, a stage and a poster
  exist only for a size that HAS a file; a missing size gets no stand-in here. The slider is one moment for all files (one
  `posterAt` per video), each file's poster is its own frame at that moment. The backend makes no statement about how the
  website shows a video: that is the frontend's CSS.
- **D6 — a NEW video whose name is taken in the folder:** a short confirm after «Übernehmen», «Überschreiben» · «Abbrechen».
- **D8 — marks as for images:** short text in the row's meta line and in the details, e.g. «Grösse Mobile fehlt».
- **D9 — icon:** a video camera for ALL videos, plain ones too; the music note stays for audio.
- **D10 — folder dialog:** ONE field «Bild- oder Videotyp» with two groups.
- **D11 — a folder that holds videos can NOT change its video type.** Refused, no exception: a new format gets a new folder with
  its own type.
- **`contain` keeps its bars** (answers the question left by stage 5): when a size is missing and the stand-in has another shape it is
  shown whole, `fit` stays `contain` for the whole video. Only a type without `fit` or with `cover` fills the container (Q4 = A).

**Assumed and built — awaiting the owner's confirmation, NOT decided:**

- moving a folder with videos below an image-type folder is refused;
- assigning an image type to a folder WITHOUT a video type that holds videos stays allowed, and so does restoring a video from the trash
  into its image-type folder;
- only an ASSIGNED image type (own or inherited) refuses videos, not the partition's `default` profile;
- importers that write new videos into an image-type folder are now refused (upgrade note in the CHANGELOG);
- D11 is read to include a folder MOVE that would change the inherited video type, and a folder losing its video type.

## 4. Verified starting point (2026-12-29, read in the code twice: by the author and by the review)

| Fact | Where (`packages/module-dms/src/…`) |
|---|---|
| A document has one original (`orig.<ext>`) and a flat `variants` map; a row carries its own `ext` and content stamp `sum` (8 hex). Address, ETag, static copy and `resolve()` read them, so an `mp4` row beside `jpg` rows fits | `Entities/Document.php`, `Images/ProcessedVariant.php`, `Services/DocumentService.php` (`variantExt()`, `buildPublicUrl()`, `serve()`) |
| `mimeForExt()` knows image formats only; an `mp4` variant falls back to the document's MIME (right by luck while the document is an MP4) | `DocumentService.php:847` |
| **An overwrite empties the whole blob directory first** (`blob->delete($id)`), in both overwrite paths. For a video with sizes that would delete every other size | `Services/SaveService.php:405`, `:514` |
| Everything that reads «the document» reads the ORIGINAL blob by `(id, 'orig', ext)`: download, chunked download, ZIP bundle, module drive, mail, the public original. `BlobStorage` has no rename; `putFile(…, false)` renames a server file in | `Blob/BlobStorage.php`, `Services/ZipBundleService.php:971`, `Services/ModuleDrive.php:256` |
| A ZIP bundle records each entry's checksum and refuses the bundle (409) when the document changed since | `ZipBundleService.php:983`, `:1184` |
| The leaf of a `/media` address is split on dots (`<slug>[.<variant>].<ext>`): a variant name must not contain a dot | `DocumentService::resolve()` `:1092` |
| Same-name handling is per FILE: two size files have two names, so today they become two documents | `Services/UploadService.php` `findLiveByName()` |
| `Folder::$profile` is ONE name, looked up in the image registry only. An unknown name falls back SILENTLY to the partition's `default` | `SaveService::resolveProfile()` `:1460`, `chainInfoOf()` `:1495` |
| `needsImageRecompute()` compares a picture's recorded profile with the folder's; with a null effective profile and a stored `image` record it answers true | `DocumentService.php:1744` |
| A video's poster runs through `legacySpecs()` into `s/m/l/xl`, and the document's width / height are the POSTER's (longest edge 1250 px), not the video's | `SaveService.php:330`, `upload-poster.js` |
| **DMS-POSTER-GEN-001 is no one-line fix:** `saveGenerated()` drops `posterBytes`, and `save()` → `storeBytes()` has no poster branch at all (only `storeUpload()` has one) | `SaveService.php:555`, `:159` |
| The overwrite path ignores the poster (a TODO); `UploadService` already puts it into the request | `SaveService.php:408` |
| The rebuild answers `not-image` for a video: the poster's source frame is not stored | `SaveService.php:634` |
| Chunked upload: staging outside the web root, bound to its owner, 24 h life, at most 10 open per person; `begin()` checks `write` on the folder and the name's extension, `finish()` stores | `Services/ChunkedUploadService.php` |
| **The picker has neither the chunked transport nor the poster provider** (the Drive's upload window names both: `extra: dms-poster`, `transport: dms-chunk`): a video above the PHP limit cannot come in there, a smaller one gets no poster | `_pick.tpl.php`, compare `_upload.tpl.php:79` |
| The `chunk-*` actions are ADMIN in the backend (only `pick*` and `adjust*` are EDITOR). **They check `write` on the folder and nothing else; `pickUploadAction` additionally checks the picker's root, the public-only rule and the field's upload policy** | `module-backend` `backendConfig.inc.php:231`, `Ui/MediaPickerTrait.php:117` |
| A chunked finish answers with the DRIVE's panes | `DriveControllerTrait::chunkUploadCommands()` |
| Commands of an upload run are dropped when ONE file failed (only a `replace-html` outside the rows survives), and the kept ones are cleared: the files that did arrive never get their window. The kernel script emits no «run ended» event | kernel `upload.js:862`, `leavesRows()` |
| A transport's `accepts(file, config)` does not see the form — but `config` is rendered by the server PER FORM, and the target folder is a hidden field of that form, fixed when it is rendered | `upload.js:437`, `chunk-upload.js:305`, `_upload.tpl.php`, `_pick.tpl.php:96` |
| `MediaField::ACCEPT` knows `''` and `image`, and `accepts()` judges the KIND only — it cannot tell a display video from a plain one | `Ui/MediaField.php:25`, `:54`; callers `MediaPickerTrait`, `Content/ContentDocuments` |
| Alt text and caption are offered for images only | `_edit.tpl.php` (`$isImage`) |
| `finfo` names an MP4 by its brand (probed twice on the dev machine with synthetic headers, PHP 8.5): most brands `video/mp4`, `M4V ` `video/x-m4v`, `qt  ` `video/quicktime`, and `MSNV` (some cameras) **`audio/mp4`**. The answer depends on the host's libmagic | `UploadedFile::sniffMime()` |
| Delivery through PHP answers `Range` (206, one slice capped at `ByteRange::MAX_BYTES`, `If-Range`) and passes `DeliveryPolicy`, which shows `video/*` inline as is | kernel `Http/Response/FileResponse.php`, `DeliveryPolicy.php` |
| The FIRST public hit of a file copies it whole into `public/media` inside that request, then PHP answers; later hits are the web server's | `Ui/Controllers/Media/OutputController.php:82`, `DocumentService::materialize()` |
| A public video keeps its metadata, a phone's GPS position included | documents.md DMS-PUBLIC-CLEAN-002 |

## 5. Config — video types

**Where: a sibling file**, `override/z77/module/dms/src/App/Config/videoTypesConfig.inc.php`, with
the structure of the image profiles (partition → type → sizes). The framework ships none.

Why not inside `imageProfilesConfig` (Rule 2, judged again by the review): the rule asks for a
source whose NAME says what it is about, and a video type in a file called «image profiles» is what
it forbids. The two share no key (`format`, `quality`, `sharpen` mean nothing here), and renaming
the existing file would break every project that has one. No value is duplicated between the two.
The price is real and stays visible: a folder stores one profile name, so a name must be unique
across both files of a partition — checked when the registries are loaded, it throws.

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
  or one outside the accepted syntax — `(feature: value)`, several joined by ` and `, alternatives by
  a comma, optionally `screen and` / `all and` in front, lower case, at most 200 characters, which
  leaves no character that could end the attribute (`VideoSize::isMediaCondition()`); a type name
  with anything but letters, digits, `_`, `-` (`Folder::setProfile()` drops such a name in silence);
  a type named `default` or `admin` (a `default` would turn
  every unassigned folder of the partition into a video slot); a name the image profiles of the
  partition use; a size name that is not `[a-z][a-z0-9-]*` (it is a part of the address, and the
  leaf is split on dots, §4) or is `s`, `m`, `l`, `xl`, `orig…` or `poster…` (names of the store);
  more than 8 sizes in a type (a set is staged within the 10 open uploads of a person).

Classes, beside `Images/`: `Videos\VideoType`, `Videos\VideoSize`, `Videos\VideoTypeRegistry`.

**Folder assignment:** `Folder::$profile` unchanged. `FolderService::setProfile()` accepts a name from
either registry. Resolution = the nearest assignment up the chain, as today:

- nearest name is a video type → the folder is a video slot; `effectiveProfile()` answers null there
  and MUST NOT fall back to `default`;
- `setProfile()` refuses a video type while the folder, or a subfolder that would inherit it, holds
  a live document (§16 Q3) — a slot never starts with foreign content — and refuses to change or
  remove a video type under the same condition, display videos included (§3 D11). The same when the type
  comes or goes by CLEARING the own profile. The trash and subfolders with their own profile block nothing;
- `needsImageRecompute()` answers false in a video slot, as a second line: otherwise a picture that
  got there anyway would have its sizes recomputed to the Drive ladder (§4).

## 6. Data model

**One document per video.** The alternative, one document per size file, was weighed and dropped:
a content field stores ONE document id, and texts, access, delivery mode, order, move and trash
would all have to be kept in step across several documents.

**The leading file IS the original — it has no variant row.** One file of the first set stored
becomes the **leading file**: the one with the most pixels (ties: the most bytes). It is stored as
`orig.mp4`, exactly as a plain video is, and the document's `checksum`, `sizeBytes`, `width`,
`height` and `originalName` describe it. Every OTHER size is a real variant blob with its own row.
`video.leading` says which configured size the original fills.

Why this and not a row that points at the original (`blob: 'orig'`, the first draft): the pointer
needed a new resolver in `serve()`, `publicFileForPath()`, `send()` and `materialize()`, and one
forgotten reader would have answered 404 for the most important file. Now **no existing reader
changes**: a row always has its own blob, the original is read as ever. Download, chunked download,
ZIP bundle, mail, module drive, the player and the duplicate check work unchanged — they see the
leading file. The lead never moves by itself: a larger file added later is one more size.

```php
'variants' => [                                   // real blobs only
    'mobile'         => ['w' => 1080, 'h' => 1440, 'bytes' => 3120334, 'ext' => 'mp4', 'sum' => '9a3c01fe'],
    'poster-desktop' => ['w' => 1920, 'h' => 1080, 'bytes' => 210334,  'ext' => 'jpg', 'sum' => '…'],
    'poster-mobile'  => ['w' => 1080, 'h' => 1440, 'bytes' => 140334,  'ext' => 'jpg', 'sum' => '…'],
    's' => […], 'm' => […],                       // Drive previews, from the leading file's frame
],
'video' => [                                      // Document::$video, server-set, no #[Clean]
    'leading'  => 'desktop',                      // the size the original fills
    'names'    => ['desktop' => 'hero-wide.mp4', 'mobile' => 'hero-phone.mp4'],  // as uploaded, for the window
    'posterAt' => 2.4,                            // second the frames were taken at
    'by' => 12, 'at' => '2026-12-29T10:00:00.000000+00:00',  // stale-edit stamp (SaveService::editStamp())
],
```

`video` absent = a plain video, every existing document; no migration. A display video = `video` not
empty. `Document.profile` keeps the type's name; `width` / `height` are the leading FILE's display
dimensions, no longer the poster's.

**One reader for the set:** `Videos\VideoSet::of(Document)` → per stored size `{w, h, bytes, name,
variant}` with `variant` null for the leading file. The helper, the marks and the window read the
set through it and nowhere else. `mimeForExt()` gains `mp4` → `video/mp4`, so a size file is typed
by its own row, not by the document.

**Addresses.** The leading file: `/media/<path>/<slug>.mp4?v=<token of the checksum>`; another size:
`/media/<path>/<slug>.<size>.mp4?v=<sum>` — both through `publicUrl()`, all existing mechanics.

| Operation | What happens | Consequence checked by the review |
|---|---|---|
| **Add a size later** | The window of the document (§8): new blob, new row | Address, id, access, checksum stay |
| **Replace a size that is not leading** | Only that blob, its row and its poster | Its `sum` and so its `?v=` change; nothing else moves |
| **Replace the leading file** | `orig.mp4` is replaced in place (rename in), `checksum` / `sizeBytes` / dimensions / `originalName` follow. NEVER through `replaceUpload()` (§4: it empties the directory) | The original's `?v=` changes; the ETag of every row changes (it starts with the checksum) — one revalidation, no wrong byte; a ZIP bundle prepared before answers «changed» (409), as for any overwritten document; the activity log gets `document.video-changed` |
| **Remove a size that is not leading** | Row, blob and poster go | — |
| **Remove the leading file** | Not offered in the first cut: replace it, or delete the video. Promoting another file means a rename of `orig.mp4` beside a record change, which a crash between the two leaves inconsistent | §18 |
| **Overwrite** (the name exists in the folder) | The window asks «überschreiben?»; yes = the whole set is replaced, id, slug, address and access stay; `manage`, not sealed, no retention — the guards of `replaceExisting()` | As «replace the leading file» |
| **Move** | Metadata only. Into another video slot: the document keeps its stored type and is delivered by it, mark «Videotyp des Ordners geändert», the window offers its files for the new sizes. Out of a slot: it stays a display video, same mark. Nothing can be recomputed, so nothing is changed silently | The static copies go before the move, as today |
| **Delete / restore / purge** | Unchanged: the blob directory goes as a whole | — |
| **Config changed** | Size added: mark «Grösse … fehlt». Size enlarged: «Kleiner als Videotyp». Size removed: its row is ignored and goes with the next «Übernehmen»; if it was the leading one the original stays (it is the download) and is handed out as the fallback. The type's name removed: the helper answers with the leading file alone | — |
| **Rebuild** (`dms-rebuild-variants`) | Keeps skipping videos (`not-image`): the sizes are uploads, and the frames are not stored | Posters cannot be recomputed after a quality change; they are made again in the window |

Order of every write: probe all files → under the lock read the document again and compare
`video.at` → `invalidateMaterialized()` BEFORE the map changes (names come from the current map) →
blobs → rows and record → blobs of vanished rows → `ActivityLog` (`document.uploaded` for a new one,
new event `document.video-changed` for a changed one). The lock is the existing `ComputationLock`:
the posters are computed inside. A crash between «blobs» and «record» leaves what the existing
upload leaves in that case (a blob without a row, gone with the next replace or purge); nothing new.

**Duplicate check:** as for every document, name + checksum of the original. Two display videos
with the same leading file but another phone file are «the same» for it; the window then offers
«überschreiben?» — accepted, the window shows what is stored.

## 7. The MP4 probe

`Videos\Mp4Probe` in module-dms: reads a file path, answers a `Videos\VideoInfo`, no DI, no config —
the place and style of `Images\Metadata\ExifOrientation`. Not in the kernel: nothing else there
needs it (Rule 9 asks for sharing where a pattern recurs). Not in `z77/imaging`: that package
computes pictures.

**What it reads.** An MP4 is a list of boxes, each with a length and a four-letter name. The probe
walks the top-level boxes by SEEKING (`mdat` is never read, so a multi-GB file with `moov` at the
end costs a few reads). Inside `moov` it seeks from child to child as well and never reads `moov`
whole — its sample tables are megabytes in a long film. It reads only: `ftyp` (brands), `mvhd`
(duration), per `trak` `tkhd` (enabled flag, display width / height, matrix), `mdia/hdlr` (video
or sound) and `mdia/minf/stbl/stsd` (sample entry: codec name, coded width / height, `avcC`).

- **Container:** an `ftyp` box must exist, and its major brand must not be `qt  ` (QuickTime). No
  list of «good» brands: cameras invent their own (§4), the codec check below does the real work.
  A compressed header (`cmov`) and an encrypted entry (`encv`) are refused.
- **Dimensions** = `tkhd` width / height (16.16 fixed point, the DISPLAY size, pixel aspect
  included), swapped for a quarter turn of the matrix. Zero there: the sample entry's size. A matrix
  that is no multiple of 90°: refused. Where the sample entry's coded size differs from the display
  size by more than 2 px (non-square pixels, a clean aperture) the file passes by its DISPLAY size —
  that is what the page shows — and the window says so («anamorph: 1440 × 1080 gespeichert,
  1920 × 1080 gezeigt»).
- **Tracks:** exactly one video track counts. More than one ENABLED video track: refused («mehrere
  Bildspuren»). Where no track carries the enabled flag (some muxers never set it) every video
  track counts as enabled. A disabled video track (a cover picture) is ignored.
- **Codec, as declared in `stsd`:** every sample entry must be `avc1` or `avc3` with an `avcC` whose
  profile is 66, 77, 88 or 100 (Baseline, Main, Extended, High) — those profiles ARE 8 bit 4:2:0 by
  definition, so the optional chroma / depth bytes of `avcC`, which some muxers omit, are not
  needed. Profile 110 / 122 / 244, `hvc1` / `hev1` (HEVC), `av01`, `vp09`, `mp4v`: refused with the
  codec's name (§16 Q2). Sound: `mp4a` or none passes; anything else is a HINT («Ton spielt nicht
  überall»), not a refusal — the sound's inner format (`esds`) is not parsed.
- **Limits against crafted files — every one a test case:** a box length below its own header
  (8 bytes, 16 with a 64-bit length) → malformed, **this is the endless-loop case**; a length past
  the end of its parent or of the file; «length 0 = to the end» at top level only; at most 10 000
  boxes in all, depth 8; a box is read into memory only when it is one of the named ones AND at most
  1 MB, in one `fread` of its checked length; `stsd` at most 8 entries; unknown versions of `tkhd`
  / `mvhd` → malformed. PHP must be a 64-bit build (`PHP_INT_SIZE === 8`), else every file above
  2 GB is refused with that reason. Nothing is allocated by a length the file states.
- A fragmented MP4 (`mvex`) passes with a hint: its duration is often 0 in the header, the poster
  preset then starts at 1 s.

**What can be verified, honestly:**

| Verified in pure PHP | NOT verifiable without a decoder |
|---|---|
| It is an MP4 container with a complete header | That the picture decodes, or is not black |
| Dimensions, rotation, duration, picture codec AS DECLARED | That the stream matches the declaration |
| H.264 profile (and with it 8 bit, 4:2:0) | A damaged middle of the file (the chunk hashes prove a true copy of the person's file, not a sound one) |
| `moov` at the end (the video starts later on a page) | Visual quality; whether a phone copes with the level (4K) |

A file that lies about its codec harms nobody but the page that shows it: the server never decodes
it, and it is delivered as `video/mp4` with `nosniff` whatever it contains. The window plays the
file in the person's own browser before it is stored (§8) — the practical answer to the right
column — and shows the browser's own `videoWidth` × `videoHeight` beside the server's numbers when
they differ. The server's numbers decide.

**Verdict per file:** container not MP4 (`.mov`, `.webm`, a renamed AVI) → refused; picture codec
as above → refused with its name; `moov` at the end, a fragmented MP4, other sound, anamorphic →
accepted with a hint. **The probe decides, not `finfo`** (§4: `audio/mp4` for some cameras): in a
video slot a file that passes is stored as kind `video`, MIME `video/mp4`, ext `mp4`. Everywhere
else `finfo` decides as today.

**As built (stage 2, 2026-12-29)** — `Mp4Probe::probe($path)` answers a `VideoInfo` (facts, or a typed
`VideoRefusal` with the German line in `message()`; `VideoHint` for what is accepted with a hint).
Where the code says more than the text above:

- **Two matrices, not one.** `mvhd` carries a display matrix too; a player applies both. The probe
  adds the two turns; a movie matrix that is no multiple of 90° is refused like a track's. A mirrored
  or scaled matrix counts as «no multiple of 90°».
- **Depth 8 is the shape of the code, not a counter:** the probe descends one fixed path (`moov` →
  `avcC`, eight levels) and does not recurse; nesting anywhere else is one box, skipped.
- **«Not MP4» has a definition:** no `ftyp` before the structure breaks or the file ends. With an `ftyp`,
  a length past the end of the file is «incomplete», every other contradiction «malformed»; a named
  box that comes twice in one parent is malformed (which one would a player take?).
- A list inside `moov` may close with four zero bytes (a QuickTime habit); accepted.
- «No track carries the enabled flag» is meant for ALL tracks: with the sound enabled and the only
  picture track disabled the file is refused.
- **The 10 000 boxes also count a fragmented film's fragments** (two boxes each): one with more than
  about 5 000 fragments, some 80 minutes at one second each, is refused as too complex.
- The harness writes every file itself; the «few small real files» of §14 are not part of it (no
  binary fixtures). Real exports of common programs and phones are the owner's check in stage 6.
- Not checked, beside the right column above: that there is an `mdat` at all, and that the sample
  tables point into it.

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
   stands. The switches «Bilder einzeln anpassen» and «Originalbild unverändert ausliefern» do not
   appear, and the poster provider (`extra: dms-poster`) is NOT named for a video slot: it would
   decode every file before its upload for a frame nobody uses — the poster comes from the window.
2. Each file: `chunk-begin` (refuses a name that is not `.mp4` at once) → `chunk-append` … → new
   **`chunk-stage`** instead of `chunk-finish`: complete and exact size, checksum streamed, probe;
   the result goes into the manifest, the answer carries the command `dms-video {id, url}`.
3. When the run is over the ids are collected (as `dms-adjust` does) and ONE window opens:
   «Video zuordnen». **One run = one video** (§16 Q8).
4. The window shows per configured size the assigned file, its dimensions, ok or the reason, its file
   size; files that fit nowhere stand below with their reason. The assignment is prefilled: files
   from the largest down, each to the free size its dimensions speak for (`VideoType::sizeFor()`: its own
   orientation first, then the largest). The person may change it.
   A size may stay empty: the window says which file will stand in (§12).
5. The poster (§10): each frame is sent on its own to **`drive/video-frame`** (upload id + one JPEG)
   and lies beside its staged file. Then «Übernehmen» → `drive/video-apply`: the posted form names
   upload ids, sizes, the display name and the second — no file. The server judges EVERYTHING again
   from the staged files (Rule 7) and stores the set. At least one size is required.
6. Closing without «Übernehmen» → `drive/video-discard`; what is left expires after 24 h as every
   chunked upload does.

**What `video-apply` re-checks (Rule 7), each with a test:** every upload id is 32 hex, staged
(complete, probed), owned by the caller and begun for the SAME folder; `write` on that folder is
asked again, and the folder is still a video slot of the type the window showed; every size name
exists in the type and is assigned once; every file passes `judge()` for ITS size, from the probe
result the server wrote — never from a posted number; the display name is cleaned as a rename is;
the second is clamped to the file's duration; a frame is accepted only as §10 says. A posted field
the server does not know is ignored.

**The same window later** («Video zuordnen …» in the details and the ⋮ menu; «Grösse ergänzen», §11 B): the stored files are
listed as well; «Datei wählen» adds or replaces one through the same staging; a stale stamp is
refused with «inzwischen geändert, neu laden».

**The gate for every other way in.** The rule sits in `SaveService`, before anything is stored, on
all four byte paths — so the single-request upload, an importer and a module are caught too:

- a file that is no display video into a video slot → refused: «Dieser Ordner nimmt nur Videos (MP4)
  vom Typ «Slider» auf.» (§16 Q3);
- a NEW video into an IMAGE-type folder (a profile with `format`, own or inherited) → refused with a
  hint to use a folder with a video type or without a type (§16 Q3 c, owner 2026-12-29; **scope of
  stage 4**, in `save()` and `saveFromUpload()`). A legacy image profile refuses nothing. Videos
  already lying there are not touched; overwriting one of them by its name is no new video and works
  as before;
- one MP4 through the ordinary path (no script, `saveGenerated()`) → probed; it takes the size
  `sizeFor()` names, without a poster; passes none → refused with the reason;
- an overwrite of a document that carries `video` through the ordinary path → refused, pointing to the
  window. Importers with several files use `VideoTypeService::store($folderId, $name, $files, $posters)`,
  the method behind the window.
- A MOVE into a video slot is allowed for a display video only; every other document is refused with
  the same sentence (a bulk move skips those rows and names them). Adopting a plain video that lies
  elsewhere: §18.
- **Three ways past `setProfile()`, found while building stage 3, closed in stage 4:** a FOLDER
  moved below a video slot (`FolderService::move()`: its unassigned subtree inherits the type, files
  included); a document RESTORED from the trash into a slot (the trash does not block the
  assignment); the rebuild by the CLI, which recomputes a picture in a slot to the Drive ladder
  (`needsImageRecompute()` guards only the Drive's own recomputation).

**As built (stage 4, 2026-12-29)** — where the code decides more than the text above, or differently:

- **A file the probe refuses is removed at `stage()`**, with its reason as the answer (the row of the
  upload shows it). The window therefore lists only playable files; «fits nowhere» means its dimensions.
- **`VideoTypeService::poster($documentId, $size, $frame, $second, $seenAt)` is new:** a frame for a file that is
  already STORED has no upload id to lie beside. Stage 6 sends such frames after «Übernehmen», one
  request each. Every change moves the stamp, so each request carries the stamp of the answer before it.
- **Stored files are named `stored:<size>` in the assignment**, beside the upload ids.
- **A name conflict goes by the display name** among the display videos of the folder;
  `originalName` is the leading file's own name.
- **Leading file:** within one type it can be replaced, not removed. When its size is not in the folder's type (a video moved here, a changed config) and
  the old leading file is not assigned, the largest NEW file takes its place.
- **A folder that holds files does not change its video type** (§3 D11, changed 2026-12-29 after stage 4 had
  let display videos stay): `setProfile()` and `FolderService::move()` refuse it. The mark «Videotyp des Ordners geändert» and the
  reassignment stay, because the state still arises: a single video moved into another folder, one restored from
  the trash into a folder that changed while it was empty, a type gone from the config.
- **The size proposal** goes by orientation before size (`VideoType::sizeFor()`, 2026-12-29): with `cover` an upright 4K film
  passes the desktop size too and was proposed for it. Each file of `state()` / `stateOf()` also names `proposed`, the size
  its dimensions speak for even when that is filled.
- **Adding a size** is `stateOf($documentId, [$uploadId])` → `applyTo()`; no path adds to a video by its name.
- **An image type refuses a new video only when it is assigned** (own or inherited), not when it is the
  partition's `default`. A folder with videos moved below an image type is refused like the video itself.
  Assigning an image type to a folder without a video type that already holds videos stays allowed, and so does restoring
  a video into its image-type folder.
- **Sealed documents and those under retention** refuse every change of the set, the overwrite included.
- **`store()` asks for no right**, like `saveGenerated()`: it is for trusted code.
- **Left to stage 6:** the HTTP actions (`chunk-stage`, `video-*`, `pickChunk*`), the marks on screen, naming the rows
  a bulk move skips (it skips them, the answer does not name them yet), a warning before a large
  video is sent into an image-type folder (refused only at the end today). The file that stands in for
  an empty size comes from stage 5's fallback rule.

**Pieces**

| Piece | What |
|---|---|
| `Services\VideoTypeService` | `state`, `store`, `apply`, `discard`; gates: `write` on the folder for a new video, `manage` on the document for a stored one |
| `ChunkedUploadService` | `stage($id)`, `frame($id, $file)` and `withStaged($ids, $fn)` (owner check and lock of the manifests while the files are taken over by rename) |
| `Ui\VideoAssignTrait` | `videoAction` (GET, the window), `videoFrameAction`, `videoApplyAction`, `videoDiscardAction` (POST, CSRF) — the twin of `ImageAdjustTrait`, `region` included: in the picker the grid reloads behind the window |
| `partials/uploadImageType` | becomes the line of BOTH kinds (label «Bildtyp» / «Videotyp»), same partial, renamed `uploadTargetType` (Rule 9: shared, not copied) |
| `documents/video-assign.js` | collects `dms-video`, runs the window; values with `textContent` only |
| `documents/chunk-upload.js` | reads two more keys of ITS config: `always` (take every file, not only the big ones) and `finish` (the action that ends an upload: `chunk-finish` or `chunk-stage`). The server sets both when it renders the form of a video slot |
| kernel `upload.js` | ONE change, opt-in: a command marked `always: true` also runs when another file of the run failed. Without it one lost connection drops the window for the files that did arrive, and they would have to be sent again (§4). Commands without the mark behave exactly as today, so no other consumer changes (§16 Q9). The first draft's second change — handing the form to a transport's `accepts()` — is not needed (§4) and is dropped |
| picker | for a video slot its upload names the chunked transport with `always` and `finish: chunk-stage`, on endpoints of its OWN (`pickChunk*`, §9) |

Without the script a person can still store ONE file per video (the ordinary path above), as far as
the server's request limit goes.

**Shared with the image type, not copied (Rule 9):** the target-type line (one partial), the
collect-ids-then-one-window pattern of `image-adjust.js` (its collector becomes a small shared
function both scripts call), the stale-edit stamp (`SaveService::editStamp()`), the lock
(`ComputationLock`), the mark list (`VideoMarks` answers the shape `ImageMarks` answers, the Drive
renders both with the same partial), the folder dialog's one field, the picker's `region` reload.
New and video-only: the probe, the registry, `VideoSet`, the window's body.

## 9. Picker, content field, roles

`MediaField::ACCEPT` becomes `''`, `image`, `video`, `file`; `accepts()` takes the DOCUMENT instead of
its kind (all callers are in module-dms, §4).

| `accept` | Shows | Upload into the shown folder |
|---|---|---|
| `''` | everything, as today | as today |
| `image` | kind image, as today | as today; a video slot shows the note «Dieser Ordner nimmt nur Videos auf.» |
| `video` | display videos only | only into a video slot; else the note «Dieser Ordner hat keinen Videotyp.» |
| `file` | plain files: every document that is neither a display video nor an image-type picture (§16 Q5) | any folder without an image or video type, through the single request as today |

- `ContentDocuments::refusal()` asks the same predicate on save and names the wanted kind.
- Window titles: «Video auswählen», «Datei auswählen». The tile of a video shows its `s` poster.
- CONTENT-SCHEMA-002 (2) (`accept` knows only images) is settled for video and file by this.

**Role lines** (backend, coarse first line; the gate is the DMS right — §16 Q6):

- The Drive's `chunk-*` actions **stay ADMIN**. They check `write` on the folder and nothing else
  (§4); opening them to editors would let an editor skip what `pickUploadAction` checks for him.
- The picker gets its own thin actions, EDITOR: `pickChunkBeginAction`, `pickChunkAppendAction`,
  `pickChunkStatusAction`, `pickChunkStageAction`, `pickChunkAbortAction`. `begin` and `stage` run
  the checks of `pickUploadAction` first (picker state, folder inside the picker's root, the
  public-only rule, the folder is a video slot), then call the same service. There is no
  `pickChunkFinish`: the picker's chunked way ends in the staging only.
- `videoAction`, `videoFrameAction`, `videoApplyAction`, `videoDiscardAction` → EDITOR, as `adjust*`
  are. Their gate is in the domain: the owner of every upload id and `write` on the folder for a new
  video, `manage` on the document for a stored one. An editor reaches the videos he may manage and
  the uploads he made himself, nothing else.

## 10. Poster

- **Frame:** the window plays the leading file from the person's own computer (the `File` object, no
  server round trip; for a stored video the gated preview address). Taken automatically; the time slider only behind
  «Poster ändern» (§11 A); preset as today (5 s for a clip over 15 s, else 1 s).
- **One frame per size**, all at the same second, each taken from ITS file: an upright phone file
  needs an upright poster. As wide as the file but at most twice the configured width, JPEG 0.92.
  The present 1250 px and 0.75 stay for plain videos.
- **Transport:** one request per frame (`video-frame`, §8), not all with «Übernehmen»: four frames of
  a 4K set are several megabytes each and together pass the request limit of a shared host. A frame
  above the single-request limit is scaled down by the script and sent again.
- **Ladder:** `poster-<size>` per stored size (width: the frame's), plus `s` and `m` for the Drive from
  the leading frame. `l` / `xl` are not made. Computed by the existing GD path as JPG at
  `imageVariantQuality`; no new config key.
- **Server check:** an image by content, memory guard, aspect equal to its file's within 2 %. A bad
  or missing frame never fails the video: mark «Poster fehlt», `poster` = null.
- **Limits:** a `<video>` takes ONE poster address, no srcset (§12). Changing only the poster later:
  the same window, the frame is taken from the stored file.
- **The two known bugs are in scope, as stage 1 of their own** — they touch the lines this plan
  changes, and plain videos profit: DMS-POSTER-GEN-001 (pass `posterBytes` on AND give `storeBytes()`
  the poster branch, §4) and the poster on overwrite (the TODO in `replaceUpload()`, its twin
  `replaceBytes()`).

## 11. Stage 6 — the screens as decided, to build

The owner decided the boards on 2026-12-29 (§3, «Board decisions»; D1 to D11 below are its numbers). Where §8 to §10
describe the same thing, this section wins. Build from it; every screen keeps to
[`backend-screen.md`](../01-handbook/backend-screen.md), marks and dialogs look as those of the image type.

**A. The window «Video zuordnen»** (twin of «Bild anpassen»; one per upload run)

- One step (D1): name field, one row per size of the type — «Mobile · 768 × 1024» (D2: `VideoSize::label()`, width,
  height) — with file, dimensions, verdict, file size, poster; below it the files that fit nowhere, with `fits`. Button «Übernehmen».
- Content from `VideoTypeService::state()` (new video) or `stateOf()` (stored one). The size of a file is preselected from
  `assigned` and stays changeable. `proposed` = the size the dimensions speak for even when it is filled: with every size filled
  nothing is preselected for the new file, the window offers it as a replacement of that size.
- An empty size says only «Grösse Mobile fehlt.» (owner 2026-12-29): how the page shows a video is the frontend's CSS, the
  backend makes no statement about it. (Planned before: naming the stand-in and whether it is cropped.)
- **Poster (D1, D4, D5a).** `video-assign.js` takes the frame of every assigned file by itself at the preset second (§10) and
  sends each to `video-frame`. «Poster ändern» opens the poster screen on demand: a time slider and the stage, one tab per size that has a file.
  The stage shows the file whole, in the file's own shape (D5a; the size's shape and `fit` play no part here). What the slider shows IS the
  poster — no button «take this frame»; closing the screen or changing the tab sends the frame. One second for the whole video
  (`posterAt`), so the slider is shared by the tabs. A second frame for the same upload replaces the first; a file already STORED
  gets its frame through `VideoTypeService::poster()`, one request each, each with the stamp of the answer before it.
- **Taken name (D6), only for a NEW video:** `apply()` without `overwrite` answers `VideoAssignRefused::CONFLICT` → a short
  confirm with «Überschreiben» (the same request with `overwrite`: the WHOLE set is replaced) and «Abbrechen» (back to the
  window, nothing lost). A taken name never adds to the video that has it.
- `STALE` asks to reload, `INVALID` stands in the window. Closing without «Übernehmen» → `video-discard`.

**B. Adding a size later (D3) — the document is named, never matched by name**

- **Drive:** the video selected in the list, action «Grösse ergänzen» (also in details and ⋮). It opens the upload for THAT
  document: `chunk-begin` with the document's own folder, then the window with `stateOf($documentId, $uploadIds)`,
  «Übernehmen» = `applyTo()` with the complete assignment (stored files as `stored:<size>`) and `seenAt`.
- **Picker:** the field holds the video's id. It must reach the picker: today its address carries `target`, `root`, `accept`,
  `public` only. `media-field.js` puts the CURRENT value of the hidden input into the address at the click (the form may be
  unsaved), as `doc`. The server resolves it: a live display video, readable, inside the picker's root → an upload in the picker
  ADDS to that video, whatever folder is shown; begun for the VIDEO's folder, taken from the document and never from a posted
  folder id. Empty field, or an id that is no display video → a new video in the shown folder. The window says which of the two it
  does, with the video's name. After «Übernehmen» the field keeps its id; its thumbnail and the grid are refreshed.
- Rights: `write` on the folder for the upload, `manage` on the document for the change. An editor who may write but not
  manage that video gets the refusal BEFORE the upload, not after it.
- What fits no size is refused: the window shows the reasons and offers no size for it; `applyTo()` refuses it again.

**C. Drive list, details, folder dialog, upload window**

- Marks (D8) as for images: short text in the row's meta line and in the details, from `DocumentService::videoMarks()`:
  «Grösse Mobile fehlt», «Kleiner als Videotyp», «Videotyp des Ordners geändert», «Poster fehlt». Derived, never stored.
- Details: the lines «Videotyp» and «Grössen» (D2 names, file size each), «Video zuordnen …», «Grösse ergänzen».
- Icon (D9): ALL videos, plain ones too, get a video camera — a new symbol `i-video` in `listAction.tpl.php` and
  `DriveControllerTrait::KIND_UI['video']`; the note stays for `audio`.
- Folder dialog (D10): ONE field «Bild- oder Videotyp» with two groups, «Bildtypen» and «Videotypen» (`optgroup`), names from both
  registries of the partition. Today the field lists image profiles only.
- A folder that holds videos keeps its video type (D11): `FolderService::setProfile()` refuses (`InvalidArgumentException`, German
  line); the dialog shows that line. It saves name and mode BEFORE the profile: check the profile first or say what was saved.
  `FolderService::move()` refuses the same change by a move.
- Upload window: the line «Videotyp: Slider-video · Mobile · 768 × 1024, Desktop · 1920 × 800 · MP4» where «Bildtyp: …» stands; a large
  video chosen for an image-type folder is refused before it is sent. A bulk move names the rows it skipped.

**D. Picker and content field:** §9 as it stands (`accept` `video` / `file`, `pickChunk*`, `ContentDocuments`), plus B above.

**E. HTTP actions and role lines**

| Action | Role | Calls |
|---|---|---|
| `chunk-stage` | ADMIN | `ChunkedUploadService::stage()` |
| `pickChunkBegin` / `Append` / `Status` / `Stage` / `Abort` | EDITOR | the picker's checks first (§9), then the same service |
| `video` (GET) | EDITOR | `state()` / `stateOf()`, the window |
| `video-frame` | EDITOR | `ChunkedUploadService::frame()` for an upload, `VideoTypeService::poster()` for a stored file |
| `video-apply` | EDITOR | `apply()` / `applyTo()` |
| `video-discard` | EDITOR | `discard()` |

**F. Scripts:** `video-assign.js` (new), `chunk-upload.js` (`always`, `finish`), `media-field.js` (`doc`), kernel `upload.js` (the `always` mark) — as in
the table «Pieces» of §8. **Wording:** the screens say «Grösse»; the refusals of `VideoTypeService` still say «Fassung» — align them
in this stage. **Help** with field sections (Rule 8); on the screen only the bare minimum.

**Later, not in this stage:** a poster picture of one's own (D1).

## 12. Delivery — `mediaVideo()`

New global helper beside `mediaSrcset()`, backed by `Videos\MediaVideo` (the twin of
`Images\MediaSrcset`): `mediaVideo(string $path): ?array`.

```php
<?php if ($v = mediaVideo('front/slider/see.mp4')): ?>
<video width="<?= e((string) $v['width']) ?>" height="<?= e((string) $v['height']) ?>"
       <?php if ($v['poster']): ?>poster="<?= e($v['poster']) ?>"<?php endif; ?>
       <?php if ($v['fit']): ?>style="object-fit: <?= e($v['fit']) ?>"<?php endif; ?>
       muted autoplay loop playsinline>
    <?php foreach ($v['sources'] as $s): ?>
    <source src="<?= e($s['src']) ?>" type="video/mp4"<?php if ($s['media']): ?> media="<?= e($s['media']) ?>"<?php endif; ?>>
    <?php endforeach; ?>
</video>
<?php endif; ?>
```

- Returns `{sources: [{src, media, width, height, poster}], poster, width, height, fit}`. Sources in
  the order of the config, the base last. `width` / `height` = the CONFIGURED size, i.e. the slot,
  so the page does not jump; the top-level values are the base's.
- `muted`, `autoplay`, `controls`, `loop` are the template's: it knows what the video is for.
- **Null** when the path names no publicly delivered display video — a plain video or an image too.
- **Poster per screen:** the top-level `poster` is the base's. A template that needs the upright one
  on the phone lays a `<picture>` over the video, built from `sources[].poster`.
- **Fallback for a missing size:** (1) a stored size of the same aspect (1 %): the next larger, else
  the next smaller; (2) else the stored size of the nearest aspect, and a type without `fit` then hands out
  `cover`, so the slot stays filled (§16 Q4); `contain` stays, the stand-in is shown whole. Sources that end up with the same file and are
  neighbours are merged; if only one file is left it goes out alone, without `media`.
- Only effectively public documents are answered, as in `mediaSrcset()`.
- **Delivery of the bytes — nothing new:** the size files go the way every public variant goes.
  Through PHP they pass `DeliveryPolicy` (`video/mp4`, inline, `nosniff`) and answer `Range`, which a
  browser needs to seek and Safari needs to play at all; the static copy is typed by its `.mp4`
  extension and ranged by the web server. Stage 4 asserts that `mp4` is on the static-safe list and
  that a size row is typed `video/mp4` by its own ext.
- **The first hit** copies the file into `public/media` inside that request (§4) — for a 300 MB film
  a long first request for one visitor. `apply` therefore makes the static copies itself when the
  document is publicly delivered as it stands (what `ensurePublicOriginal()` does for an image).
  Disk use: twice the public sizes.

**Two browser facts this section relies on — known, not yet seen on the devices (stage 5 checks
them on a real phone and desktop, in Safari, Chrome and Firefox):**

| Claim | What is known | Certainty | If it fails |
|---|---|---|---|
| `<source media>` inside `<video>` picks the file | It was in HTML, was removed, came back in 2023; Safari kept it throughout, Firefox and Chrome have it again since their versions of about 120 (end of 2023). It is read ONCE, when the element loads: turning the phone does not swap the file. A browser without it takes the FIRST source | High for current browsers; not measured here | A small script sets `src` from `matchMedia` before the load — own origin, no data as HTML (Rule 7) |
| `object-fit` on the `<video>` also places the poster | Chrome and Firefox treat the poster as the video's picture; Safari did so in what the reviewer has seen, without a version at hand | Medium | The template lays the poster as a `<picture>` over the video (already described above) |

**As built (stage 5, 2026-12-29)** — where the code decides more than the text above, or differently:

- **The fallback rule is `VideoSize::standIn($files)`**, pure (dimensions in, key out), asked by the delivery alone since D5a. Planned before: the window of stage 6
  asks it which file will stand in. «Same aspect» goes by the FILE's dimensions, since a `cover` or
  `contain` file may have any. Of several files of the nearest aspect: the smallest that covers the size,
  else the largest.
- **`fit` becomes `cover`** only for a type without `fit`, when a file has another shape than its slot: a stand-in, or a
  size whose shape changed after the upload. A `contain` type stays `contain`: the stand-in is shown whole, with
  bars (owner 2026-12-29, changed after stage 5 had handed out `cover`).
- **Merging goes into the base only:** a source just before the base that plays the base's file is
  dropped. Two neighbours with conditions and the same file both stay — the browser does the same with them,
  and each keeps its slot size.
- Each source also names its `type` (`video/mp4`). A file whose size left the config is no candidate,
  the leading one excepted.
- **The stored type is looked up in the partition the document lies in now:** after a move into another
  partition without a type of that name the leading file goes out alone.
- **Checked over HTTP through the front controller** (`dms-video-delivery` G): `Range` (`bytes=0-1`, open end, 416),
  `If-Range`, `HEAD`, `video/mp4`, inline, `nosniff`, for the leading file and for a size file; the static copy
  after the first hit; 404 for a video that is not public. Not checked: `Range` on the static copy — the web server's.
- **The two browser claims of the table are NOT verified.** They stay on the owner's manual list, with the way out named there.
- `accept` `video` / `file` was never part of this stage: it is stage 6 (§14).
- The handbook section stands in [`dms-images.md`](../01-handbook/dms-images.md); stage 7 writes the full page on videos.

A framework content block (`media-video`), alt text and caption for videos: §18.

## 13. Legacy — what stays exactly as it is

- A video in a folder without a video type: upload, chunks, poster `s/m/l/xl`, player, address — no
  probe, no window. Only the two poster bugs are fixed.
- A video already lying in an IMAGE-type folder: as today (plain file with poster). A new one is
  refused since stage 4, uploaded or moved (§16 Q3 c).
- `accept` `''` and `image`, `mediaUrl()`, `mediaImage()`, `mediaSrcset()`: unchanged.
- The Drive's `chunk-*` role lines, `chunk-finish` and its answer: unchanged.
- No existing reader of a variant or of the original changes (§6).
- An installation without `videoTypesConfig` never loads the registry beyond the missing file.

## 14. Stages

Every stage: ask the owner before each test run (which harness, why, how long); commit with the
manual check list. Parallel builders work in one git worktree each with its own `composer install`;
the merging session registers the new harnesses in `tests/groups.php` (group `dms`) — two builders
editing that file would collide. `upload.js` is a kernel file: name the harnesses, never `--changed`
(TEST-RUN-001).

| Stage | Deliverable | Files it owns | Depends on | Harness | Owner checks by hand |
|---|---|---|---|---|---|
| **0** (done) | §16 answered; ADR-016 addendum drafted (§17); the boards of stage 6 (decided 2026-12-29, §3) | docs, canvas | — | — | Boards |
| **1** (built 2026-12-29) | The two poster bugs, plain videos | `SaveService`: `storeBytes()`, `saveGenerated()`, `replaceUpload()`, `replaceBytes()` | — | new `dms-video-poster` (generated, uploaded, overwritten, bad poster) | Overwrite a video in the Drive: the thumbnail is the new one |
| **2** (built 2026-12-29) | `Mp4Probe`, `VideoInfo`, limits, codec verdict | new files under `Videos/` only | Q2 | new `dms-mp4-probe` (boxes written by the test: `moov` first and last, 64-bit lengths, a sparse file above 4 GB, a length below the header, a length past the parent, rotation, pixel aspect, no enabled flag, HEVC, High 10, two tracks, `cmov`, `encv`, fragmented, truncated, box bombs; plus a few small real files) | — |
| **3** (built 2026-12-29) | `videoTypesConfig`, registry, `VideoSize::judge()`, `setProfile()` accepting and refusing, `effectiveProfile()` and `needsImageRecompute()` in a video slot. **No screen changes** — the folder dialog is stage 6, behind its board | new files under `Videos/`; `SaveService`: `resolveProfile()`, `effectiveProfile()`; `FolderService::setProfile()`; `DocumentService::needsImageRecompute()` | Q1, Q3 | new `dms-video-types` A–C (parse, throws, name clash, the three `fit` rules at their limits, inheritance, refusal on a folder with content); `dms-image-types` unchanged | — |
| **4** (built 2026-12-29) | `Document.video`, `VideoSet`, `VideoTypeService`, `chunk-stage` / `frame` / `withStaged`, the gates on the byte paths, move, marks, activity, `mimeForExt()`, static copies at `apply`; the refusal of a new video in an image-type folder (Q3 c); the three ways past `setProfile()` (§8) | `Entities/Document`, `Videos/`, `Services/VideoTypeService`, `ChunkedUploadService`, `SaveService` (the gate), `DocumentService` (`move()`, `mimeForExt()`) | 1, 2, 3 | `dms-video-types` D–J (add / replace a size, the leading one too; remove; overwrite; stale edit; move; every refusal of §8's re-check list; editor without right; foreign upload id); `dms-chunked-upload`, `dms-media-invalidate`, `dms-activity`, `dms-image-types`, `dms-zip-bundle` | — (no screen yet) |
| **5** (built 2026-12-29) | `mediaVideo()`, fallback | new `Videos/MediaVideo`, `VideoSize::standIn()`, `helpers.php` | 4 (the row shape of §6; can start against fixture documents) | new `dms-video-delivery` | A test page: phone, desktop, high density; one size missing; the two browser facts of §12 |
| **6** (built 2026-12-29 as stages 3c and 4 of the folder-key plan) | §11, all of it: window with the poster screen, «Grösse ergänzen», Drive (upload window, list, details, icon, folder dialog), picker (`accept` `video` / `file`, `pickChunk*`, upload into a slot), `ContentDocuments`, `chunk-upload.js`, kernel `upload.js` (the `always` mark), role lines, help | `Ui/*`, templates, `res/assets/js/documents/*`, `Content/ContentDocuments`, kernel `upload.js`, `module-backend` `backendConfig` | 4, Q5–Q9 | new `dms-video-assign`; `upload-component`, `dms-media-picker`, `content-media-blocks`, `content-media-editor`, `dms-image-adjust`, `js-min-markers` | Add a phone file a week later, in the Drive and in the picker. The whole flow with real files, as admin and as editor; close the window half-way; cut the connection during one file |
| **7** (docs done 2026-12-29, in `dms-images.md`; **merge into main owed**, then the first project) | Handbook `dms-videos.md`, topic doc (rules, known issues), CHANGELOG, group `dms` once; first project switches | docs | 5, 6 | group `dms` | The project's slider live |

**Side by side, checked by the review against the files each stage owns:**

- **1 + 2 + 3.** 2 writes new files only. 1 and 3 both edit `SaveService.php`, in different methods
  (see the column) — a textual merge, no shared line; the merging session reads the merged file once.
- **4 alone.** It touches the same services as 1 and 3 and must see both.
- **5 + 6.** Independent now: the first draft had `MediaField` and `ContentDocuments` in stage 5 and
  the picker's upload in stage 6 — both edit `MediaPickerTrait`, `_pick.tpl.php` and the
  `dms-media-picker` harness. Everything of the picker is stage 6; stage 5 owns one new class and
  `helpers.php`, which 6 does not touch.
- Stage 6 is the largest. If two builders share it: one takes the window (`VideoAssignTrait`, its
  template, `video-assign.js`, `chunk-upload.js`, `upload.js`), the other the picker
  (`MediaField`, `MediaPickerTrait`, `_pick*.tpl.php`, `ContentDocuments`); the Drive's templates and
  the role lines go to the window's builder.

## 15. Risks

| Risk | Counter |
|---|---|
| An ordinary overwrite deletes all sizes (§4) | Display videos never reach `replaceUpload()` / `replaceBytes()`; asserted in stage 4 |
| A crafted MP4 keeps the parser busy or eats memory | The limits of §7, each a test; `mdat` and `moov` never read whole |
| Declared H.264, broken stream | The person sees the file play before «Übernehmen»; stated in §7, not hidden; no server risk |
| A size file read by a path that knows only the original | By design it gets the leading file — a whole, valid video (§6). No pointer that can be forgotten |
| An editor reaches more than the picker allows | The Drive's `chunk-*` stay ADMIN; the picker's own actions run the picker's checks (§9); tests with an editor outside his root |
| The person's browser cannot decode a file (no frame) | Codec refusal catches HEVC; else mark «Poster fehlt» |
| A page with a 200 MB background video | The window shows the file size; guidance in the handbook; the static copy is made at `apply`, not by the first visitor (§12) |
| A phone's position in a public video | Unchanged from today: DMS-PUBLIC-CLEAN-002 stays open for every video; a warning in the window is §18 |
| Chunk hashing needs HTTPS or localhost | Known from DMS-CHUNK-001; a clear message instead of an upload |
| A future enforced CSP blocks `blob:` in the poster player | Report-only today, without a `media-src`; it needs `media-src 'self' blob:` for the backend before it is enforced |
| Ten open uploads per person include staged files | At most 8 sizes per type (§5); abandoned ones are discarded with the window |
| A typo in `videoTypesConfig` stops every upload of the installation (strict load) | The same as `imageProfilesConfig` today; the message names the key. The front end loads the registry only inside `mediaVideo()`; `SaveService` reads it on first use, for a folder with an assigned profile |

## 16. Questions for the owner — all answered 2026-12-29

In the order they were asked. The owner decisions of §3 were not asked again (the review removed
three questions they had already answered, §19).

**Q1. Which file for which screen?** (blocks stage 3)
A) A condition per size in the config (`media`, §5). B) The template says it, as it says `sizes` for
images. C) Derived from the size's width.
→ **A.** The size is made FOR a screen, so it is written where the size is; every template then does
the same. C fails for a tile: 550 px wide is no statement about the screen.
**Answered 2026-12-29: A**, e.g. `'mobile' => ['w' => 720, 'h' => 1280, 'media' => '(max-width: 768px)']`.

**Q2. A film in HEVC (the iPhone's standard) or another newer codec.** (blocks stage 2)
A) Refuse, with the hint to export as H.264. B) Accept with a warning. C) No codec check at all,
dimensions only — what the decisions literally ask for.
→ **A.** Many visitors would see a black box, and the server cannot convert it. Honest limit: the
server reads what the file DECLARES; it cannot prove the stream. C saves about a third of the probe.
**Answered 2026-12-29: A** — refused, with the hint to export as H.264. Built in stage 2.

**Q3. Wrong file, wrong folder.** (blocks stage 3)
Three cases, one rule each:
(a) Something that is no fitting MP4 goes into a video folder — A) refused, by upload and by move;
B) stored as a plain file. → **A**, B makes the folder unreliable.
(b) A folder that already holds other files gets a video type — A) refused until it is empty of
them; B) allowed, the old files stay and carry a mark. → **A**: a slot never starts with foreign
content, and nothing has to be explained later.
(c) A video goes into an IMAGE-type folder — A) as today, stored as a plain file; B) refused too.
→ **A**: an existing project may rely on it. B is the cleaner separation and one line of code: your call.
**Answered 2026-12-29: (a) A, (b) A, (c) B** — (c) against the recommendation: a NEW video upload into
an image-type folder is refused with a hint, videos already lying there stay untouched (§8, stage 4).
**Addendum 2026-12-29, answered with the recommendation:** MOVING a video into an image-type folder is
refused too. Overwriting a video that already lies in an image-type folder under its name keeps working —
it is no new video.

**Q4. A size is missing and the only file has another shape (wide desktop film on an upright phone).**
(blocks stage 5)
A) Fill the slot, the sides are cut off. B) Show the whole film with bars. C) Show only the poster.
→ **A.** The page keeps its look, and the window tells the person beforehand («Handy zeigt die
Desktop-Fassung, beschnitten»).
**Answered 2026-12-29: A** — the file fills the container, the sides are cut; the window warns beforehand.
**Addendum 2026-12-29 (owner):** the window says only «Grösse Mobile fehlt.», nothing about how the video is shown — the
frontend's CSS decides that.
**Addendum 2026-12-29:** a type with `fit => 'contain'` keeps its bars, the stand-in is shown whole.

**Q5. What does a field that wants a «file» show?** (stage 6)
A) Everything that is not a display asset: PDF, Office, plain videos, also pictures from folders without
an image type (a press photo to download). B) As A, but no pictures at all. C) Really everything.
→ **A.** It follows your «either plain file or display file» literally.
**Answered 2026-12-29: A.** Folders with an image type or a video type do not appear in such a field.

**Q6. May editors do this, and through which door?** (stage 6)
A) Yes, through the picker only: the picker gets its own upload actions for editors, which check what
the picker checks today (the field's folder tree, public only); the Drive's upload stays for admins.
B) Yes, by opening the Drive's upload actions to editors — fewer lines, but an editor could then
upload into every folder he may write to, past the picker's limits. C) Admins only.
→ **A.** With C the picker offers an editor a field he cannot fill; B widens more than you approved
for «Bild anpassen».
**Answered 2026-12-29: A** — the picker's own `pickChunk*` actions run the picker's checks first; the
Drive's `chunk-*` stay ADMIN.

**Q7. The name of the video when the files are called `see-1920.mp4` and `see-mobile.mp4`.** (stage 6, board V1)
A) The window has a name field, prefilled with the largest file's name; files are matched to sizes by
their dimensions, never by their name. B) The file name must contain the size.
→ **A.** The dimensions cannot lie; naming rules get forgotten.
**Answered 2026-12-29: A.** A file that fits several sizes is chosen in the window; the name is a field
in the window, proposed from the first file's name.

**Q8. Several different videos in one go (ten slider films)?** (stage 6, board V1)
A) One upload run = one video, ten runs. B) The window sorts several videos.
→ **A.** With several files per video only a guess by file name could tell which belong together.
B can follow when the ten runs prove tedious.
**Answered 2026-12-29: A** — one run = one video.

**Q9. One small change in the kernel's upload script.** (stage 6)
Today, when ONE file of a run fails (connection lost), the script drops what the others asked for —
the window would not open for the files that arrived, and 300 MB go up again.
A) An opt-in mark on a command («run me anyway»); every existing upload behaves as before.
B) No kernel change; after a failure the person uploads everything again.
→ **A.** One condition in `upload.js`, covered by its harness.
**Answered 2026-12-29: A.**

**Stated, not asked — say so if you see it differently:** downloading a display video (Drive, ZIP)
gives ONE file, the leading one (§6); the leading file can be replaced but not removed on its own
(§6); a display video in a protected folder can be stored but `mediaVideo()` hands out public ones
only (§12).

## 17. What the ADR addendum must decide

Addendum to ADR-016 §8 (drafted 2026-12-29 together with the folder-key plan's points, PROPOSED): (1) two natures of a video, plain file and display video;
the server never converts. (2) Video type = its own config file; one folder field, unique names.
(3) One document; the leading file is the original and has no row, every other size is a variant
row with its own blob; no reader changes. (4) The probe decides in a video slot, and what it cannot
prove. (5) Nothing is stored before the assignment; staging = the chunk area. (6) The size check per
`fit`; the fallback at delivery. (7) Posters per size, frames from the browser, not stored as a
source, so no rebuild. (8) A move changes no file. (9) Editors come in through the picker's own
actions; the Drive's chunk actions stay ADMIN.

## 18. Later — not in this plan

Moved out by the review because the owner decisions of §3 do not ask for them. Each is possible on
top of this plan; none is excluded — the owner decides when.

| What | Why later |
|---|---|
| Chunked upload and poster for a PLAIN video in the picker (`accept` `file`) | A real gap (§4), but its own change with its own endpoint answer; display videos do not need it |
| Warning about a phone's position in the film, or removing it | Needs the probe to read `udta` / `meta`; DMS-PUBLIC-CLEAN-002 owns metadata outside images |
| Alt text and caption for videos | Today for images only; the helper would hand them out. Small, but a screen change of its own |
| A slot that shows an image OR a video (`accept` `image,video`); a framework content block `media-video` | When a project needs it; nothing here stands in the way |
| Removing the leading file while others stay (promotion) | Needs a crash-safe exchange of `orig.mp4` |
| Adopting a plain video that lies elsewhere into a slot by moving it | Upload it into the slot instead |
| Uploading a picture of one's own as the poster | Needs its own checks |
| Several videos in one upload run; a warning threshold for the file size; WebM | Q8; decision 5 (no cap); decision 6 |

## 19. Review 2026-12-29

A second agent read the plan against the code and the topic doc. The claimed code findings of §4
all held (overwrite empties the blob directory; DMS-POSTER-GEN-001 needs two changes; the picker has
no chunked transport and no poster provider; `chunk-*` are ADMIN; one failed file drops the others'
commands; an unknown profile name falls back to `default`; `finfo` and the brands). What changed:

| # | Weight | What was wrong | What the plan says now |
|---|---|---|---|
| 1 | High | **Role lines:** all `chunk-*` actions were to become EDITOR «because the picker is». Those actions check only `write` on the folder; the picker's own upload also checks the field's root, the public-only rule and the upload policy. An editor could have uploaded past the picker's limits | The Drive's actions stay ADMIN; the picker gets thin actions of its own that run the picker's checks first (§9, Q6) |
| 2 | High | **Data model:** the leading size was a variant row pointing at the original (`blob: 'orig'`), with a new resolver to be honoured in four readers; removing it meant renaming blobs beside a record change | The leading file is the original and has no row; no existing reader changes; `VideoSet` is the one reader of the set; removing the leading file is not offered in the first cut (§6) |
| 3 | High | **Probe:** «a parsed box at most 1 MB» would have refused long films (`moov` is larger) or forced reading it whole; the endless-loop case (a length below the header) was not named; 8 bit 4:2:0 was to be read from `avcC` bytes some muxers omit; no rule for files without an enabled flag, for `cmov` / `encv`, for a 32-bit PHP; «not MP4» had no definition | `moov` is walked by seeking; the limits are listed one by one as test cases; the profile number decides; the missing cases are ruled (§7) |
| 4 | Medium | **Kernel:** two changes to `upload.js`. The form as third argument of `accepts()` is not needed — the transport's config is rendered per form and the folder is fixed in it | One opt-in change stays (the `always` mark), justified and asked as Q9; `chunk-upload.js` reads two keys of its own config instead (§8) |
| 5 | Medium | **Posters with «Übernehmen»:** several large JPEGs in one request pass a shared host's request limit | One request per frame into the staging (§8, §10) |
| 6 | Medium | **Stages 5 and 6 were not independent** (`MediaPickerTrait`, `_pick.tpl.php`, one harness); stage 3 changed the folder dialog without its board (Rule 8) | The picker is wholly stage 6; stage 3 changes no screen; each stage names the files it owns (§14) |
| 7 | Medium | **Scope:** position warning, alt / caption for videos, the picker's chunked upload for plain files, moving plain videos into a slot, promotion of another leading file — none asked for | §18, with the reason each |
| 8 | Medium | **A folder with content getting a video type** was handled only by a guard in `needsImageRecompute()` | The assignment is refused (§5, Q3 b); the guard stays as the second line |
| 9 | Low | The poster provider would still have decoded every file before its upload in the Drive; the first public hit of a large film copies it inside a visitor's request; size names were unchecked although they are part of an address split on dots; the slug rule «unique regardless of the extension» is moot where only MP4 documents live | §8 step 1; §12 (copies at `apply`); §5; dropped |
| 10 | Low | **Questions:** three were already answered by the decisions (file-size limit: decision 5; how the poster is chosen: decisions 3 and 7; image-or-video slot: not asked for) and one was scope (position). The codec question hid that the decisions ask for no codec check at all | Removed or moved to §18; Q2 names option C; Q3 gained the non-empty folder; Q6 the two doors; Q9 is new; consequences that need no decision are stated under the list |
| 11 | Low | The two browser claims stood as one sentence «to my knowledge» | A table with what is known, how certain, and the way out if a claim fails (§12) |

Kept as it was, after checking: the sibling config file (Rule 2, §5); one document per video;
staging in the chunk area with nothing stored before «Übernehmen»; the size check; the fallback;
stage 1 for the two poster bugs.
