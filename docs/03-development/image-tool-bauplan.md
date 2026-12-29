# Bauplan — image tool: image types, quality and crop per image (`z77/imaging` + module-dms)

**Status:** `[PLAN]` — 2026-12-27, reviewed the same day (see «Review» below). Not built. Owner
decisions of 2026-12-27 recorded in [`documents.md`](../topics/documents.md#pending) →
`## pending` → DMS-IMAGE-OUT-001; this plan implements them and does not reopen them. §15
answered by the owner the same day (all eight; Q1 with an upload-time warning, Q3 changed to an
immediate recompute). **Stage 1 built 2026-12-27** (package `z77/imaging`, branch `imaging-pkg`; see
the §13 row for what is owed).
> **Superseded in part (owner 2026-12-29):** the rule «one image slot = one folder, the folder's
> profile names the type» (owner decision 4) is overturned — the FIELD names the type, a folder is
> storage only. New plan: [`field-decides-type-bauplan.md`](field-decides-type-bauplan.md) (its §4.1
> lists unit by unit what stays, changes and goes). Affected here: §3 row 4; §6 «folder» wherever it
> decides the type; §7 the mark «Bildtyp des Ordners geändert» and the migration by a folder's
> profile; §8 «Move», the rebuild built «from folder profile», the save path resolving the type from
> the folder; §9 the slug rule keyed to the folder; §10 the type line and the switch in the Drive's
> upload window; §13 stage 6. Everything else stands: the package (§5), the config (§6), the record
> (§7), the computation, the lock, the adjustment and the preview (§8), delivery (§9, §11).

**Sources (lab project «bildwerkzeug», a separate project outside this repository — its place on
the maintainer's machine is noted in `docs/_local/design-lab.md`; read only):**
`HANDOFF.md` (goal, flow), `docs/02-decisions/rechenkern-als-library.md` (the lab's draft ADR),
`docs/03-development/ideas/bild-upload.md` (measurements, image types, sharpening),
`server/labor/README.md` and `server/labor/render.php` (vips / Imagick / GD paths, unsharp values,
colour handling, encoder settings), `showcase/bild-upload/index.html` (prototype UI).
**Builds on:** [ADR-016](../02-decisions/adr-016-document-management-storage-and-delivery.md)
§8 and its addenda 2026-12-12 / 2026-12-26, [ADR-027](../02-decisions/adr-027-vendor-integrations-as-external-packages.md)
(library naming), [`backend-screen.md`](../01-handbook/backend-screen.md) (Rule 8).

---

## Review 2026-12-27 (Fable)

Checked against the code of module-dms, the kernel upload component, the rebuild pass and the lab
sources. The file:line facts of §4 hold (two corrected, eight added). Main changes:

- **Contradiction with a decision fixed:** the profile key `formats` (a list the person may switch
  to) is gone. Clarified decision: with «einzeln anpassen» the person chooses ANY format,
  sharpening step and quality; without it nobody chooses anything (§6, §8, §10).
- **New finding, address collision (§9, Q8):** a document slug is unique per folder AND source
  extension only. `foto.jpg` and `foto.png` in one image-type folder would both get
  `foto.t1100.webp`: `/media` answers 404 and the static copies overwrite each other.
- **New finding, stale blobs (§8):** a variant that changes its extension leaves the old file in
  the blob directory (`put()` writes the new name, the rebuild only removes orphan NAMES).
- **Cut as not needed by the ten decisions:** the recipe hash (replaced by comparing the recorded
  settings, engine name and one pipeline version), the CLI self test `bin/imaging-selftest.php`
  (no diagnostic helper on stock — the package's own test script runs on the host instead), the
  kernel change `UploadPolicy::$parallel` (one server-side computation lock does the same and also
  covers two people), the health warning for a `format` on a single size, the stored `small` flag
  and the move of `Images/Metadata/*` into the package.
- **Metadata guarantee by construction:** every output passes the existing
  `ImageMetadataStripper` in the adapter before it is stored; the package stays unaware (§5, §8).
- **Security and robustness added:** eligible sources, pixel cap, crop validation on the server,
  preview from a cached master (no heavy render per slider move), throttle, computation lock,
  stale-edit check, failure states («Fassungen fehlen»), animated / CMYK / 16-bit handling (§5, §8).
- **Stages reordered:** the board comes before the data model is built (Rule 8); the former stage
  3 is split — bulk upload with configured values ships first, the per-image adjustment after it
  (§13).
- **Tests split by machine:** what runs on the GD-only dev machine and what must be checked on
  the host is named per stage (§13).
- **Open questions:** two dropped (engine change GD → vips, self test — both settled in the
  plan), three added (Drive thumbnail of very large originals, TIFF/HEIC, slug rule). Eight
  remain, each with a recommendation (§15).

---

## 1. Goal

Every image upload into an image slot gets a version that a demanding designer accepts, computed
on the own server: colours converted to sRGB, cropped to the slot, downscaled, sharpened in four
steps, encoded as WebP, JPG or PNG, without metadata. Each project sets the compromise between
weight and quality itself — a base per installation, a deviation per image type, a deviation per
image. The normal upload needs no click per image (ten slider images at once); a switch opens the
per-image adjustment with a preview «original against our version».

An installation that configures no output format notices nothing after the update.

## 2. Gate

Nothing of this plan is built before both are given:

1. **The designer's verdict on the lab prototype** (`showcase/bild-upload/`). The values this plan
   takes over (sharpening table, encoder settings, base qualities) are taken from the lab **at the
   time of the verdict**, not from this text; a deviation is noted in the ADR.
2. **The owner's approval of this plan**, with answers to §15.

**Both given 2026-12-27/28:** the designer approved the prototype (owner 2026-12-27), the owner
approved this plan and started the build the same day.

### Board decisions (owner 2026-12-28)

Board «Bildwerkzeug im Drive» on the developer canvas, checked twice against `backend-screen.md`.
The owner took all nine recommendations and changed the adjustment window himself:

- **Crop and preview are two steps on two screens**, as in the lab prototype. Step 1 «Ausschnitt
  wählen»: a LARGE dedicated preview image (not the 480 px `m`) with frame, corner handles and
  thirds grid; slider «Motiv heranholen»; «Möglichst viel zeigen», «In die Mitte»; indicator
  «Schärfe-Reserve» with its one short sentence; button «Zuschneiden». Step 2 «Vorschau»:
  comparison original ↔ our version only, weight on both labels, «Ganzes Bild / 100 % / 200 %»;
  format, sharpening and quality as three selects (one look per control kind); button
  «Übernehmen», quiet «Ausschnitt ändern» and «Nächstes Bild».
- The image-type line stands as its own row under «Zielordner» in the upload window.
- The warning «2000 px, verlangt 3300 px» before sending needs a small extension of the kernel
  upload component (the row's existing message line in the warning colour).
- «Vorgabe (…)» is shown in all three selects (format, sharpening, quality).
- Quality is a select of the lab steps 95 to 50 (not a free number 1–100).
- Transparent picture into a JPG type with «einzeln anpassen» ON: original and previews are stored,
  «Bild anpassen» opens at once without pre-computation, WebP preselected (PNG selectable); closed
  without «Übernehmen» the image keeps «Fassungen fehlen».
- Lab hint texts: the Schärfe-Reserve sentence stays on screen, the other two go into the help.
- Frame and comparison slider are new controls, black and white in the backend's look.
- No «Andere Datei wählen» (replacing goes through the upload with «überschreiben?», §15 Q4).
- **«Originalbild unverändert ausliefern»** is not offered in a folder with an image type; it stays
  in folders without one. Removing it altogether once every project uses image types is a pending
  item.

The board of §10 may be drawn and checked while the gate is open (a board is not a build); it is
approved before stage 3.

## 3. Owner decisions → where they land

| # | Decision (2026-12-27) | Plan section |
|---|---|---|
| 1 | Computing core = own package `z77/imaging`, no kernel dependency, no config | §5 |
| 2 | Image types = extended profiles in the project's `imageProfilesConfig` | §6 |
| 3 | Quality and sharpening on three levels (installation per format → image type → image), four sharpening steps; bulk without interaction, switch for per-image adjustment, auto centre crop marked | §6, §7, §10 |
| 4 | One image slot = one folder, one document per folder slot | §6, §8 |
| 5 | Drive previews `admin` s/m/l/xl stay (source format, GD) | §8 (Q6 names one gap) |
| 6 | Computed in the upload request, one image per request; 300 s is a host prerequisite | §8, §10, §12 |
| 7 | Without vips and Imagick: GD with hint «Farben nicht umgerechnet» + setup warning | §5, §10, §12 |
| 8 | No redirect for old `/media` addresses; no format = as today | §6, §9 |
| 9 | No separate server-check page | §12 |
| 10 | Comparison with foreign versions (Tinify) stays in the lab | not built |

Clarified with the owner since (2026-12-27):

- **Three levels, the lower wins:** (1) base per format per installation (e.g. JPG 60, WebP 75),
  (2) deviation per image type in the project's image profiles, (3) deviation per image by the
  person, stored on the document.
- **No automatic size-dependent quality** in the framework (the lab's `default_jpeg_quality()`
  curve is not taken over). Instead a guidance note in the profile docs (§6).
- **With the switch «einzeln anpassen» the person may choose any format, sharpening step and
  quality per image; without it nobody chooses anything.**
- **vips and Imagick are standard on the hosting.** GD is the exception path, not the design
  centre.

## 4. Verified starting point (2026-12-27, `packages/module-dms/src/…`)

| Fact | Where |
|---|---|
| `ImageProcessor` is a pure seam: bytes in, `ProcessedVariant`s out, no DI | `Images/ImageProcessor.php:16-29` |
| `GdImageProcessor::fromConfig()` is the processor's only DI touch (reads `imageVariantQuality`, default 90) | `Images/GdImageProcessor.php:64-76` |
| GD always writes the source format (`ext: $ext`); quality = variant `q` ?? installation | `GdImageProcessor.php:128-131`, `encode()` :355-370 |
| Sharpening only after a real downscale, one fixed mild kernel | `GdImageProcessor.php:121-124`, `unsharp()` :341-349 |
| `fit: cover` = fixed centre crop; default `contain` | `GdImageProcessor.php:234-263` |
| GD memory guard: all bitmaps × 5 bytes ≤ 80 % of the free `memory_limit`; a quarter turn doubles the source; on refusal NO variants, no error | `GdImageProcessor.php:283-307` |
| `VariantSpec::$format` read from config, never used, not validated | `Images/VariantSpec.php:34`, :79 |
| `sharpen` refused on a size; it is a profile boolean | `VariantSpec.php:67-69`, `Images/ImageProfile.php:55-61` |
| `admin` ladder s/m/l/xl, `xl` at `q` 82; with a project profile only `s` + `m`; with `showOriginal` / `preserveOriginal` only `s` | `Images/ImageProfileRegistry.php:48-53`, `Services/SaveService.php:603-630` |
| `Document` has ONE `profile` and a flat `variants` map | `Entities/Document.php:77`, :84 |
| A variant row is `{w,h,bytes,ext,sum}` — own ext, own content stamp | `Images/ProcessedVariant.php:34-43` |
| Variants computed at save from the stored original (whole file in RAM) | `SaveService.php:121-123`, :213-215, :316-327 |
| Four byte paths: `save`, `saveFromUpload` (also the end of a chunked upload), `replace`, `replaceFromUpload` | `SaveService.php:67`, :150, :345, :254 |
| A video poster runs through the SAME specs as an image of that folder | `SaveService.php:227` |
| Explicit `SaveRequest.profile` strict, else folder profile ?? partition `default` | `SaveService.php:666-690` |
| The Drive upload passes `profile: null` (folder decides) | `Ui/DriveControllerTrait.php:467` |
| `rebuildVariants()` rebuilds the request from folder + `showOriginal` only | `SaveService.php:466-471` |
| Rebuild compares the new bytes with the stored ones per variant; orphans are found by NAME only — a changed ext writes the new file and leaves the old one | `SaveService.php:492`, :496, :507-513; `Blob/LocalBlobStorage.php:35-47` |
| The rebuild pass (document list, invalidation hook, stale original copy) is `Services/VariantRebuild`, the script only prints | `Services/VariantRebuild.php:58-85`, `bin/dms-rebuild-variants.php` |
| Document slug unique per folder AND source ext only | `SaveService.php:744-765` |
| Static copies are named from the CURRENT `variants` map (own ext) | `Services/DocumentService.php:1922-1936`, `materializedName()` :2321-2328 |
| `/media` URL: `<slug>.<variant>.<ext>?v=<sum>` from one assembler | `DocumentService.php:885-912` |
| `resolve()` matches a variant leaf by slug + the variant's STORED ext and refuses when more than one document matches | `DocumentService.php:1112-1144` |
| Variant ETag = `checksum-variantName` — does not change when the variant's bytes change | `DocumentService.php:453` |
| Public clean original: `publicOriginalPath()`, `ensurePublicOriginal()`; stripper `Images/Metadata/*` is kernel-free, supports JPEG / PNG / WebP / GIF, keeps the ICC profile | `DocumentService.php:601`, :654, :573-580 |
| Orientation read by the caller (`ExifOrientation`, own reader, no `exif` extension) and applied in GD | `SaveService.php:556-570`, `GdImageProcessor.php:209` |
| Per-image write actions are gated `manage` in `DocumentService` | `setImageText()` `DocumentService.php:1306-1319` |
| srcset: only variants with the original's aspect, a crop never; without candidates the original | `Content/Renderer/MediaBlockRenderer.php:57-60`, :76-85, `candidates()` :114-148 |
| Template helpers `mediaUrl()`, `mediaImage()`; no srcset helper | `helpers.php:21`, :47 |
| Upload component sends THREE files in parallel (hard constant), one request per file | `packages/kernel/shared/res/assets/js/upload.js:46` |
| Image upload cap = memory-derived (`effectiveMaxUploadBytes()`) | `Services/UploadService.php:81-94`, `DriveControllerTrait.php:323` |
| `webp` is static-safe and mapped to `image/webp` | `Images/UploadTypes.php:46-50`, `DocumentService.php:835` |
| Health lines: `Z77\Shared\ProjectHealth\ProjectCheck` (needs a `target()` screen); module-dms registers none yet | `packages/kernel/shared/src/ProjectHealth/ProjectCheck.php` |
| A fixed-window throttle exists | `packages/kernel/shared/src/Throttle/FileThrottle.php` |
| Drive UI texts are German literals in the templates; `res/i18n/*.json` holds mail texts only | `packages/module-dms/res/i18n/` |
| Library precedent: `packages/kibot` (`z77/kibot`, `Z77\KiBot\`, `require` php + extensions only, own `autoload.php`), split job in `.github/workflows/split.yml`; a new split repo needs an initial commit on `main` first | `packaging.md` |
| Dev machine PHP 8.5: GD only (WebP and AVIF write, no vips, imagick, exif). Host `ssh cyon-z77`, `php84`: imagick (ImageMagick 7.1.2, lcms), vips, gd (webp/avif), exif | — |

Lab measurements on a reference project's host (PHP 8.4, vips 8.16.1 as PHP extension, ImageMagick
7.1.2 with lcms, GD 2.3.3; `exec`/`proc_open` disabled → extensions only): vips JPG of 5504 × 8256
in 3.3 s; Imagick 25.7 s and 337 MB, «Insufficient memory» without a pixel cache on disk (peak
635 MB at `memory_limit` 512M); a 1100 × 1600 tile from it with vips 2.2–2.9 s; vips WebP fails at
about 44 MP (the retry at effort 2 without `smart_subsample` is built in the lab, not confirmed);
the host's libvips is built without mozjpeg. The lab renders ONE output per call; several outputs
from one decoded master (§5) are new and are measured in stage 1.

## 5. Package `z77/imaging` — interface

`packages/imaging/`, `composer.json` name `z77/imaging`, namespace `Z77\Imaging\` (ADR-027: a
standalone library), MIT, `require` only `php >=8.2`; `ext-vips`, `ext-imagick`, `ext-gd` under
`suggest`; own `autoload.php` like kibot. Added to the split matrix in
`.github/workflows/split.yml`, to the root `composer.json` and to `packaging.md`; required by
`z77/module-dms`. **Knows no config, no DI, no Document.** The caller hands it a job. Every public
class is used by module-dms — nothing is added for convenience.

### Input

```php
new Job(
    source:      '/abs/path/of/stored/original',   // read only
    orientation: 6,                                  // EXIF 1..8, read by the CALLER
    crop:        new Rect(x: 0, y: 125, w: 5504, h: 8006), // display-oriented pixels; null = whole
    outputs: [
        new Output('t1100', width: 1100, height: 1600, format: Format::Webp, quality: 85, sharpen: Sharpen::Strong),
        new Output('t550',  width: 550,  height: 800,  format: Format::Webp, quality: 85, sharpen: Sharpen::Strong),
    ],
    workDir:     '/abs/tmp/dir',                     // temp results, Imagick pixel cache
);
```

- `Format`: `Jpeg`, `Webp`, `Png`. `quality` 1–100 required for the lossy formats, null for PNG.
  The package never chooses a quality — no defaults, no curves.
- `Sharpen`: `None`, `Light`, `Medium`, `Strong`. The step table lives in the package (lab values,
  vips and Imagick alike: unsharp mask over all channels, `out = in + amount·(in − blur)`;
  light sigma 0.5 / amount 0.5, medium 0.7 / 0.9, strong 0.7 / 1.5, threshold 0). GD has its own
  convolution table (lab `SHARPEN_SETTINGS['gd']`). The package sharpens exactly as the job says;
  the rule «only when the output is really downscaled» is the caller's (§8) — the preview needs to
  sharpen a prepared master of the final size.
- An output with `height` takes the crop's aspect; `width` only = proportional. Never enlarged:
  an output larger than the crop is capped at the crop size.
- **Sources:** still JPEG, PNG and WebP — the formats GD reads too, so every engine and the Drive
  previews agree (TIFF / HEIC: §15 Q7). Animated WebP, GIF and SVG are refused with
  `UnsupportedSource`; the caller does not send them (§8).

### Pipeline (fixed order, every engine)

load → orient (the caller's value) → crop → 16 bit to 8 bit → to sRGB (embedded profile → bundled
`res/srgb.icc`, relative intent; untagged RGB = taken as sRGB; CMYK without a profile = the
engine's built-in fallback profile) → per output: resize (Lanczos 3, colours weighted by their
opacity) → sharpen (opacity untouched, pixels beside transparent ones skipped) → encode without
metadata → write into `workDir`.

Encoder settings from the lab: JPEG progressive, 4:4:4; WebP `smart_subsample` on, effort 5, on
«unable to encode» ONE retry at effort 2 without `smart_subsample` (noted on the result); PNG level
6, 8 bit. vips: `keep: none` (≥ 8.15; before that `strip`); the sharpening is the lab's own
unsharp mask over all channels (`gaussblur` with `min_ampl 0.0001`, `precision float` — otherwise
the mask at sigma 0.5 is one pixel), never libvips `sharpen` (lightness only, colours go dull).
Imagick: `stripImage()`, pixel cache on disk from 24 MP (`workDir`), resource limits set; when
memory still does not suffice the JPEG is written non-progressive (noted). vips mozjpeg options
(`trellis_quant`, …) are not sent: the host's libvips ignores them. `res/srgb.icc` is generated
with LittleCMS as in the lab («No copyright, use freely»), not downloaded.

### Output

`Result` with `engine` (name, e.g. `vips`), `engineVersion` (`8.16.1`), `colourConverted` (false
when GD met a source with a non-sRGB profile) and per output a `Rendered`:
`name, path, width, height, format, notes`. The caller reads the file, stamps and stores it.

`Imaging::PIPELINE` is one integer the package raises when a change of its own (step table,
encoder settings, order) changes the bytes — the precedent is `DocumentService::PUBLIC_CLEAN_VERSION`.

### Inspection

`Probe::inspect(path)`: stored width/height, format, animated or not, ICC present / sRGB or not
(read from the container, works without vips), alpha channel present. `Probe::isTransparent(path)`
decodes and answers whether a pixel really is transparent — called only when the source has an
alpha channel AND the target format is JPEG. The caller uses both for the eligibility, the aspect
check and the transparency rule before it builds the job.

### Engine selection

`Engines::best(Format ...$needed)`: vips > Imagick > GD, by capability, not only by
`extension_loaded()`: Imagick counts as colour-capable only with lcms; an engine that cannot write
a needed format (GD without WebP) is skipped. No `exec`. `Job` may name an engine (the tests run
each one).

### Limits (decompression bombs, memory)

- A source above 150 MP (the lab's limit) or with a side above 65 535 px is refused from the
  HEADER, before any decode; a WebP output side above 16 383 px is refused (format limit).
- GD: the bitmaps are estimated against `memory_limit` before decoding, as `GdImageProcessor` does.
- vips and Imagick allocate outside PHP's `memory_limit`; their errors are caught and reported as
  `InsufficientMemory`. A process the host kills cannot be caught — §8 «failure states».

### Error cases

`ImagingException` and subclasses: `UnsupportedSource` (not one of the three formats, animated,
cannot decode, over the pixel limit), `FormatNotSupported` (no engine writes the format),
`InsufficientMemory`, `EncodeFailed` (after the one WebP retry), `InvalidJob` (crop outside the
picture or empty, aspect of a sized output deviates more than 1 px from the crop, quality missing
or out of range, orientation not 1..8).

### Contracts

- **Metadata:** every engine is told to write none (above) and the outputs are untagged sRGB. The
  GUARANTEE is given by the caller: module-dms passes every output through its existing
  `ImageMetadataStripper` before storing it (§8). The stripper stays in module-dms.
- **Orientation:** the package never reads or applies EXIF orientation itself (no vips
  autorotate, no Imagick `autoOrient`); it applies exactly the value it is given. The crop is in
  display orientation. (The lab rotates itself today; this is separated on takeover.)
- **Determinism:** same engine, same engine version, same job → same bytes (asserted per engine
  in the tests). Across engines and engine versions the bytes differ — §8 «rebuild» deals with it.

## 6. Config — image types

An image type is a profile in the project's
`override/z77/module/dms/src/App/Config/imageProfilesConfig.inc.php` (structure unchanged:
partition → profile → sizes) **that carries `format`**. No second place in frontend or kernel. The
zoom factor of the lab is expressed as explicit sizes (1×, 2×, zoom version).

```php
// dmsConfig (framework default; a project overrides): level 1, once per installation
'imageTypeDefaults' => [
    'quality' => ['jpg' => 60, 'webp' => 75],   // per lossy output format
    'sharpen' => 'medium',                       // none | light | medium | strong
],

// imageProfilesConfig.inc.php (project): level 2
return [
    'front' => [
        // Legacy profile — no 'format': exactly as today (GD, source format, bool 'sharpen', 'q' per size).
        'default' => [
            'w800'  => ['w' => 800],
            'w1600' => ['w' => 1600],
        ],
        // Image type: 'format' makes it one.
        'tile' => [
            'format'  => 'webp',                  // jpg | webp | png — the format without a person's choice
            'quality' => ['jpg' => 80],           // deviation per format; omitted = level 1
            'sharpen' => 'strong',                // deviation; omitted = level 1
            't550'  => ['w' => 550,  'h' => 800],
            't1100' => ['w' => 1100, 'h' => 1600],
        ],
        'gallery' => [                            // width only = free aspect, crop optional
            'format' => 'webp',
            'g1300' => ['w' => 1300],
            'g3300' => ['w' => 3300],
        ],
    ],
];
```

Level 3 (per image, by a person) is stored on the document (§7). The lower level wins. `quality`
on level 2 may name a format that is not the type's `format`: it applies when a person switches
the image to that format.

`imageTypeDefaults` is the ONE new config key. `dmsConfig['imageVariantQuality']` (default 90)
stays the quality of legacy profiles and of the `admin` previews only; an image type never reads
it.

**Validation (at load, throws — a typo must not encode silently):** `format` ∈ jpg/webp/png;
`quality` keys ∈ jpg/webp, integers 1–100; `sharpen` a step name (a boolean on an image type
throws); all sizes with `h` share one aspect (±1 %) — that is the type's aspect, sizes without `h`
follow it; `fit: 'contain'` with `h` throws (`'cover'` accepted, same meaning); `q` or `format` on
a size of an image type throws (three levels, not four); `preserveOriginal` on an image type
throws. `imageTypeDefaults`: both lossy formats present, integers 1–100, a step name.

**«No format = as today»:** `ImageProfile::isImageType()` = `format !== null`. Every other profile
— and the `admin` previews — keeps `GdImageProcessor` unchanged, byte for byte, with
`imageVariantQuality`, the boolean `sharpen` and per-size `q`. A `format` on a size of a LEGACY
profile stays read and ignored, silently, as today. Proof: `tests/dms-variant-quality.php` stays
green unchanged.

**Guidance note (profile docs, from the lab):** small image types (long edge up to about 1600 px)
set `'quality' => ['jpg' => 80]` — at base 60 a 1100 × 1600 tile shows fringes around small text;
WebP 75 sufficed at all measured sizes; JPG without mozjpeg is 13–47 % heavier than a commercial
optimiser at the same level, WebP is on par → WebP as the usual `format`.

## 7. Document data model

New server-controlled field `Document::$image` (no `#[Clean]`, absent/empty = legacy document):

```php
'image' => [
    'crop'     => ['x' => 0, 'y' => 125, 'w' => 5504, 'h' => 8006], // display-oriented; null = whole picture
    'cropAuto' => true,      // centre crop of the normal upload → mark «Ausschnitt prüfen»
    'choice'   => ['format' => 'jpg', 'quality' => 82, 'sharpen' => 'strong'], // only the person's deviations
    'engine'   => 'vips',    // engine NAME of the stored variants (decides a recompute, §8)
    'engineVersion' => '8.16.1', // shown in the details, decides nothing
    'pipeline' => 1,         // Imaging::PIPELINE the variants were made with
    'colour'   => false,     // false = colours not converted (GD) → hint
    'by'       => 12, 'at' => '2026-12-27T10:00:00Z',  // who set crop/choice last; also the stale-edit stamp
],
```

Variant rows gain `q` and `sharpen` (the values the variant was MADE with; shown in the Drive
details and compared by the rebuild); `ext` is the output format. `Document.profile` keeps the
resolved type name. Getters only; written by `SaveService` and the gated
`DocumentService::adjustImage()` (§8).

Nothing else is stored. The other marks are derived on display: «Kleiner als Bildtyp» = a variant
narrower than its configured size; «Bildtyp des Ordners geändert» = `Document.profile` ≠ the
folder's effective profile; «Fassungen fehlen» = an image type as profile and a configured size
without a row.

**Migration:** none for data. Existing documents have no `image` and stay legacy until their
folder's profile becomes an image type and the rebuild runs with `--apply`; then they get `image`
with `crop` = centre (when the aspect differs) and `cropAuto: true` — every such image is marked for
review, as in the normal upload. Taking `format` away again and rebuilding returns the documents to
legacy variants; a stored crop and choice stay on the document, unused.

## 8. SaveService, adjustment, rebuild

- **Adapter:** `Images\ImageTypeRenderer` in module-dms resolves the effective spec (level 1 ⊕ 2 ⊕ 3,
  crop, orientation from `ExifOrientation`), runs `Probe`, builds the `Job`, calls `z77/imaging`,
  passes every output through `ImageMetadataStripper` (`Cleaned` required, anything else fails the
  computation), and returns `ProcessedVariant`s + the `image` record. It sets `Sharpen::None` on
  an output that is not smaller than the crop. The only place that knows both sides.
- **Eligible:** kind image, still JPEG / PNG / WebP, not `showOriginal`. Everything else in an
  image-type folder — GIF, SVG, animated WebP, a video's poster, a document uploaded with
  «Original ausliefern» — is handled exactly as today without a project profile's sizes: `admin`
  previews, original delivered as today, no `image` record.
- **Save path** (all four byte paths of §4): resolved profile is an image type and the file is
  eligible → `Probe` on the file BEFORE anything is stored (over the pixel limit, transparent into
  JPG per Q2: the row is refused with its reason, nothing is saved) → document and original
  stored as today → admin `s`/`m` by GD as today (decision 5), memory freed → the type's sizes by
  the adapter from the stored original's PATH (never the bytes in PHP memory) → blobs put,
  `variants` + `image` persisted. Aspect differs and no crop given → centre crop + `cropAuto`.
  The public clean original is made as today (`ensurePublicOriginal()`).
- **Failure states:** an engine error after the original is stored (memory, encode, timeout, a
  killed process) leaves the document with its original and previews and without the type's
  sizes; the upload row reports the reason where PHP still can. The Drive shows «Fassungen
  fehlen» (derived, §7); «Bild anpassen» or the rebuild computes them. Never a half set: the rows
  are written only after all outputs of the job exist.
- **Computation lock:** ONE image-type computation per installation at a time — an exclusive
  `flock` on a file in the installation's disposable state directory, taken by the save path,
  `adjustImage`, the preview and the CLI rebuild; waits up to 120 s, then the row answers «Server
  rechnet gerade, bitte erneut». This is decision 6's «one by one», enforced where it counts (two
  people, three parallel requests of the upload component, Imagick's 337 MB) without touching the
  kernel component. After the wait the document is read again from the store.
- **Per-image values (Rule 7):** `SaveRequest` gains an optional `imageChoice` (crop, format,
  quality, sharpen), set only by server code from validated input. The browser never sends a
  size, an engine, a path or a profile name. Without the switch «einzeln anpassen» no per-image
  value is read from the request at all.
- **`DocumentService::adjustImage(id, crop, format, quality, sharpen, seenAt)`:** gated `manage`
  (like `setImageText`), POST with the CSRF token. Validation on the server, against the
  document's own display dimensions (never the client's): crop four integers, inside the picture,
  at least 1 × 1, snapped to the type's exact aspect when the type has one (a deviation above
  1 % is refused, not snapped); `format` ∈ jpg/webp/png and writable by the engine; `quality`
  integer 1–100, ignored for PNG; `sharpen` a step name; transparent picture into JPG per Q2.
  `seenAt` ≠ the stored `image.at` → refused with «inzwischen geändert, neu laden» (two people on
  one image). Then, under the lock: compute into the work dir → `invalidateMaterialized()` BEFORE
  the map changes (names come from the current map) → put the new blobs → persist `variants` +
  `image` (`choice` holds only what differs from the type, `cropAuto: false`) → delete the blobs
  of rows that changed their ext or vanished → `ActivityLog`.
- **Preview:** `DocumentService::previewImage(id, crop, format, quality, sharpen)`, gated
  `manage`, POST. It works from a **preview master**: the crop, converted to sRGB and resized to
  the type's largest size, unsharpened, lossless PNG — also the reference «original» of the
  slider. The master is computed once per document and crop (the one heavy step, under the lock);
  every change of sharpening, quality or format only sharpens and encodes that small master
  (well under a second). Throttled per person with `FileThrottle`. Files live under a random name
  in the disposable state directory, outside the docroot, served only through the gated action;
  removed on apply and cancel, and anything older than an hour at the next preview call — no job.
  Nothing is stored on the document. The preview is visually what «Übernehmen» stores, not byte
  for byte (the stored version is computed in one go from the original).
- **Replace (overwrite upload):** new picture → crop reset to centre + `cropAuto`; format, quality,
  sharpening kept (§15 Q4).
- **Rebuild** (`VariantRebuild` + `SaveService::rebuildVariants()`): the request is built from
  folder profile + stored `image.choice` + `image.crop` (fixes :466-471, which would overwrite
  per-image choices). For an image-type document «unchanged» is decided by the RECORD, not the
  bytes (:492): same profile, every configured size has a row with the size, `ext`, `q` and
  `sharpen` the three levels give now, no surplus row, `image.engine` = the best engine's name,
  `image.pipeline` = `Imaging::PIPELINE`. So an engine VERSION update on the host, or a copy of
  the installation on another machine, rewrites nothing and rotates no `?v=` token. A better
  engine NAME (GD → vips) recomputes: that is what the hint «Farben nicht umgerechnet» waits for;
  the tokens of those images change once. `--reencode` forces a recompute. An ext change deletes
  the old-ext blob (today it would stay, §4). The trial run reports per document: unchanged /
  recompute (with the reason) / new auto crop / format change / address collision (§9). Legacy
  documents: unchanged logic, compared by bytes.
- **Move** into a folder of another image type, a folder move that changes the inherited type, or
  a folder's profile changed (§15 Q3, owner 2026-12-27): the change marks every affected document
  «Bildtyp des Ordners geändert» first, then recomputes AT ONCE from the original — one document
  moved: in the same request; several documents, a folder move or a profile change: the Drive
  sends one recompute request per document in turn (the upload pattern, decision 6) and shows the
  progress («12 von 200»). A recompute clears the mark; whatever is left when the window closes
  stays marked and is recomputed on a click or by the rebuild. Moving stays possible only in the
  Drive (`DocumentService::move()` / `FolderService::move()` have no other caller, checked
  2026-12-27).

## 9. Delivery, URL, token, ETag, static copy

- URL format unchanged: `/media/<path>/<slug>.<variant>.<ext>?v=<sum>`; `ext` = output format
  (`.webp`). The public original stays the clean copy in its source format (ADR-016 addendum
  2026-12-26, untouched by this plan).
- **Address collision (new):** the slug is unique per folder and SOURCE ext (§4). Two documents
  `foto.jpg` and `foto.png` in one image-type folder both get `foto.t1100.webp`: `resolve()`
  finds two candidates and answers 404, and the static copies overwrite each other — one picture
  shown for the other. Fix per §15 Q8: in a folder whose effective profile is an image type a new
  document's slug is unique regardless of the ext; the rebuild's trial run names existing
  collisions and `--apply` leaves those documents untouched until one is renamed.
- **ETag:** variants get `<checksum>-<variant>-<sum>` (today `checksum-variant`, :453, which stays
  the same when a rebuild or an adjustment changes the bytes → a cache revalidating an address
  without the `?v=` token gets 304 for new bytes). Applies to legacy variants too: one
  revalidation per cached variant, once, invisible.
- **Static copy:** removed BEFORE the variants map changes (names come from the current map);
  otherwise an old `.jpg` copy lingers and keeps an old address alive.
- **Per-image format change:** every variant's ext changes → old variant URLs answer 404 (no
  redirect, decision 8). Content blocks, `mediaUrl()`, `mediaImage()` and the new helper build URLs
  fresh and follow. Hand-written URLs in templates and in sent newsletters break → pending item
  DMS-IMAGE-REDIRECT (to open in `documents.md` when built): a redirect becomes due when a project
  with sent newsletters switches.
- Switching a project (config + rebuild) changes the ext of all variants of that type at once —
  same consequence, deliberate per-project step (§13 stage 6 gives the order).

## 10. Drive UI — board first

A board on the developer canvas before any markup, checked item by item by an agent against the
`backend-screen.md` checklist and the existing upload window and document details, then shown to
the owner. It invents no control or look; a deviation is a question on the board. The board is
approved before stage 3, because the marks and the adjustment decide what the document stores.
Content of the board:

- **Upload window** (existing kernel component in the Drive modal, unchanged in the kernel): for
  an image-type target the hint names the type («Kachel · 1100 × 1600 · WebP»); switch «Bilder
  einzeln anpassen» as a field in the component's form (like «Original ausliefern»). Off = bulk:
  one request per image, configured values, no click. On = every image is first computed with the
  configured values (it is complete even when the window is closed), then the adjustment window
  opens per image in turn; a recompute happens only when the person changes something. Before
  sending, the row of an image smaller than the type's largest size warns («2000 px, verlangt
  3300 px», read in the browser; the server re-checks and sets the mark, §15 Q1); a transparent
  picture into a JPG type is refused in its row with the way out (§15 Q2).
- **Recompute progress** for a move of several documents, a folder move or a folder's profile
  change (§8, §15 Q3): one request per document, progress in the Drive, the rest stays marked when
  the window closes.
- **Adjustment window** (also reachable later from a document, `manage`, action «Bild anpassen …»):
  crop frame (fixed aspect of the type, free for a width-only type), sharpening none / light /
  medium / strong, quality 1–100 with the configured value shown as «Vorgabe (n)», format JPG /
  WebP / PNG (any, per the clarified decision), preview slider original ↔ our version at 100 % /
  200 % (200 % is the same file enlarged in the browser), weight shown. «Übernehmen» stores,
  «Weiter» keeps the configured values.
- **Marks** in the list row and the details: «Ausschnitt automatisch», «Farben nicht umgerechnet»,
  «Kleiner als Bildtyp», «Bildtyp des Ordners geändert», «Fassungen fehlen». Bare minimum on
  screen; explanations in the help with field sections (Rule 8).
- **Questions the board itself asks:** whether «Original ausliefern» is offered for an image-type
  target; which picture the crop frame is drawn on (the 480 px preview `m` or the preview master).
- **Texts:** German literals in the Drive templates, as the Drive does today; the help text in
  the module's help.
- **JS** (Rule 7): new `documents/image-adjust.js` (frame by pointer and keyboard, slider); values
  are written with `textContent` and attributes, never `innerHTML`; own origin only; the server
  re-validates crop and values; minified with `npm run build:js -- <file>`, then
  `php tests/js-min-markers.php`. Without the script the bulk upload works; the window falls back
  to number fields for the frame.

## 11. Template helper

- `MediaBlockRenderer::candidates()` (:114-148): for an image-type document the srcset takes the
  type's sizes (all of the crop's aspect), not the original-aspect filter, and the 480 px `admin`
  preview is left out; legacy unchanged.
- New global helper in `module-dms/src/helpers.php`: `mediaSrcset(string $path): ?array` →
  `{src, srcset, width, height, alt, caption}` (URLs through `publicUrl()`), null-guarded, every
  value `e()`-escaped in the template. It answers for legacy documents too (the same candidates as
  the content block), so a project can move its templates to the helper BEFORE it switches a
  profile to an image type. `<picture>` is not needed while one image has one format; several
  formats per image are not decided and not built.
- An image-type document without its sizes («Fassungen fehlen») is not answered with the original
  — a 30 MB camera file in a tile is worse than a missing tile: the helper returns null and the
  content block renders nothing. A legacy document keeps today's fallback to the original.

## 12. Setup warning and 300 s

- Project check `dms.imaging` (`Z77\Shared\ProjectHealth\ProjectCheck`, category Health, target =
  the Drive), registered under module-dms' `projectChecks`, open only when the installation has at
  least one image type: (a) neither vips nor colour-capable Imagick → «Bilder: Farben werden nicht
  umgerechnet (kein vips/Imagick)»; (b) `max_execution_time` set and below 300. A dashboard line,
  no page (decision 9). Both read `ini` and `extension_loaded()` only — cheap, as the interface
  demands.
- The web server's timeout cannot be read from PHP: the setup docs name it (`.user.ini`
  `max_execution_time = 300` plus the host's web server limit). The code sets no time limit itself.
- No self test on stock. The vips and Imagick paths are verified on a host with the package's own
  test script (§13 stage 1), which is a test, not a part of the installed package.

## 13. Stages (build order)

Every stage: ask the owner before each test run (which harnesses, why, how long); commit with the
manual check list (what changed · where to check · what to expect). Every stage leaves an
installation without image types unchanged, so each can be committed and deployed on its own.

**Where a test can run.** The dev machine has GD only: everything of module-dms (config, save
path, adjustment, rebuild, delivery, UI) and the package's GD engine, job validation, geometry and
engine selection run there, through the runner. The vips and Imagick engines run ONLY on a host:
`packages/imaging/tests/engines.php` is a standalone script (package `autoload.php`, small
committed fixtures: wide-gamut JPEG, CMYK JPEG, 16-bit PNG, transparent PNG, a JPEG stored
sideways, an animated WebP), run by the owner or on his order with `php84` in a directory he
names on the host, outside every project; `tests/imaging.php` calls the same script for the
engines the machine has. It is kept out of the Composer dist (`export-ignore`).

| Stage | Deliverable | Tests (dev machine · host) | Owner checks by hand |
|---|---|---|---|
| **0** | Gate §2. Lab values frozen into the ADR draft. Board of §10 drawn and agent-checked | — | Designer's verdict; plan approved with §15 answered |
| **1** | `packages/imaging` (Job, Output, engines vips/Imagick/GD, Probe, limits, errors, `res/srgb.icc`), root `composer.json`, split matrix, `packaging.md`, README, ADR-016 addendum. Owner's step first: split repo with an initial commit, Packagist entry. **Built 2026-12-27 (branch `imaging-pkg`), not merged.** OWED: the `split.yml` matrix entry — added only after the owner created `z77-ch/imaging` with an initial commit and gave the split token access (packaging.md rules); until `z77/imaging` is on Packagist, module-dms' new `require` must not reach `main` (packaging.md PKG-IMAGING-001). Not run yet: `tests/imaging.php` (owner decides the run), `engines.php` on the host | new `tests/imaging.php` (GD: pipeline order, crop, never enlarged, sharpening steps change pixels, three formats, orientation contract, transparency, pixel limit, determinism, error cases) · host: `engines.php` on all three engines — the same assertions plus colours of the wide-gamut and CMYK fixtures, no metadata, 45 MP JPG and WebP (the unconfirmed retry), several outputs from one master, time and peak memory per engine | The host run's result table: three engines green, times |
| **2** | Image types in config: `ImageProfile` extended, `imageTypeDefaults`, validation, resolution of the three levels, health check `dms.imaging`, guidance note in the profile docs | new `tests/dms-image-types.php` (parse, throws, resolution, legacy untouched); `dms-variant-quality` unchanged · host: — | Dashboard line on the dev machine (GD only) with one image type configured |
| **3** | Board approved. `Document.image`, adapter with stripper pass, save path (four byte paths, eligibility, refusal before storing, failure state), computation lock, auto crop, marks in list and details, rebuild by record + `--reencode` + old-ext blob removed, ETag with `sum`, slug rule (Q8). **Built 2026-12-28 (branch `stage3`), not merged:** green on the dev machine `dms-image-types` 191/0, `dms-variant-quality` 104/0, `imaging` 80/0; also the health check `dms.imaging` (§12, deferred from stage 2) and the endpoint `recomputeImage` for the stage-5 loop. OWED: `dms-media-invalidate`, `dms-activity`, `dms-image-metadata`, `upload-component`, the host checks. Deviations: marks derived, not stored (§7); the stage-3 assertions of the other harnesses live in `dms-image-types` (sections G–I) | `dms-image-types` extended (bulk values, auto crop, marks, rebuild idempotent, no token change on a second pass, collision); `dms-variant-quality`, `dms-media-invalidate` (old `.jpg` copy and blob gone after a format change), `dms-activity`, `dms-image-metadata` (outputs clean), `upload-component` · host: — | On the host: 10 images of 45 MP into an image-type folder (time per image, Drive thumbnails), rebuild trial run on a copy |
| **4** | `candidates()` for image types, `mediaSrcset()`. **Built 2026-12-28 (branch `stage4`), not merged:** the rule lives in `Images\MediaSrcset` (renderer and helper); merged 2026-12-28, the merge point `MediaSrcset::imageTypeOf()` now reads stage 3's `image` record (documents.md). Not run yet: `content-media-blocks` | `content-media-blocks` extended · host: — | A page with a tile: srcset in the source, `.webp` delivered, static copy written |
| **5** | Per image: `adjustImage`, preview from the master, throttle, stale-edit check; Drive UI: switch, adjustment window, preview slider, upload-row warnings (Q1, Q2), recompute progress after a move or profile change (Q3). **Built 2026-12-28 (branch `stage5`), not merged:** also the slug on a move (§15 Q8 addendum), gaps 5a (a legacy rebuild drops the `image` record — deviates from §7) and 5b (no original in the srcset of a stale image-type document), a transparent picture into a JPG type waits for «Bild anpassen» in the rebuild. The upload-row warnings before sending came with the upload component (UPLOAD-IMAGE-001); the warning after saving (`data.warning`) is still not shown. Details, limits and owed tests: documents.md DMS-IMAGE-OUT-001 stage 5. **Picker (owner 2026-12-28, branch `picker-upload`, not merged):** the media picker's upload equipped like the Drive's — type line, hint, switch, «Bild anpassen» over the picker, its grid refreshed (documents.md DMS-IMAGE-OUT-001, picker) | new `tests/dms-image-adjust.php` (gates, CSRF, validation incl. crop outside / wrong aspect / foreign values, stale edit, preview files gone, throttle), `js-min-markers` · host: — | Switch on/off, crop, any format, 100/200 %, two browsers on one image, GD hint on the dev machine |
| **6** | `documents.md`: rules on quality and sharpening rewritten, known issues, pending (redirect); CHANGELOG; help texts. Reference project switches — owner's steps in this order: templates to `mediaSrcset()` → `format` into the profiles → rebuild trial run → `--apply` | group `dms` once, side by side · host: — | Reference project live: tiles, gallery, a newsletter image address |

After stage 4 a project can already switch a folder to an image type and upload in bulk; stage 5
adds only the per-image adjustment. New harnesses are registered in `tests/groups.php` (group
`dms`) and follow the harness contract.

## 14. Risks

| Risk | Counter |
|---|---|
| vips / Imagick paths cannot run on the dev machine; the lab wrote them without the libraries at hand | `engines.php` on the host in stage 1, before module-dms depends on them; GD path fully covered locally |
| Several outputs per image multiply the lab's times (measured: one output per call) | One decoded sRGB master per job; measured in stage 1; with vips about 3 s per output is acceptable even without it |
| Imagick: 25.7 s / 337 MB per full-size render, «Insufficient memory» without disk cache | Disk pixel cache from 24 MP, one computation at a time (lock), 300 s; vips is the standard path |
| vips WebP «unable to encode» at about 44 MP | Web sizes ≤ 3300 px never hit it; one retry at effort 2 without `smart_subsample`, confirmed or dropped in stage 1 |
| The host kills a request (memory outside `memory_limit`, web server timeout) | The original and previews are stored first; the document shows «Fassungen fehlen» and is recomputed on a click |
| A crafted image (huge dimensions in a small file) | Refused from the header at 150 MP, before decoding; uploads need `write` on the folder anyway |
| Repeated previews as a load | Master computed once per crop, the rest in milliseconds; throttle; the lock |
| JPG 13–47 % heavier than a commercial optimiser (no mozjpeg on the host) | WebP as the usual `format`; guidance note |
| GD previews of a 45 MP original: the guard refuses a sideways-stored one at 512M → no Drive thumbnail | §15 Q6 |
| Engine update or another machine would rotate every `?v=` token | Rebuild decides by the record (engine name + pipeline), not by bytes; `--reencode` only on purpose |
| Format change: old addresses 404, stale static copies and blobs | Invalidation before the change, old-ext blob deleted; redirect pending for newsletters |
| Two documents, one variant address | Slug rule in image-type folders; the trial run names existing collisions (§9) |
| Legacy installations change by accident | Legacy path untouched; `dms-variant-quality` unchanged as proof; the ETag change is the one deliberate exception |
| Upload of many big images takes minutes | Per-file progress exists; one request per image; time is the price of in-request (decision 6) |
| Wrong colours on a CMYK or 16-bit source | Lab handling taken over (16 → 8 bit before conversion, embedded profile first); fixtures on the host |
| A metadata leak through an engine or library version | Every output passes the stripper before it is stored; `dms-image-metadata` asserts it |

## 15. Owner answers (2026-12-27)

All eight questions of the review are answered; the plan above follows them.

1. **Source or chosen crop smaller than the type's largest size** — accepted, never enlarged,
   marked «Kleiner als Bildtyp». Added by the owner: the upload row warns already BEFORE sending
   (the browser reads the size; the server re-checks and sets the mark, §10).
2. **Transparent picture into a JPG image type (bulk, no person choosing)** — that row is refused
   before storing, with the reason and the way out «einzeln anpassen → PNG/WebP». No white box, no
   silent format change.
3. **Moving into a folder of another image type** (also a folder move that changes the inherited
   type, and a folder's profile changed) — recomputed AT ONCE from the original, one document per
   request with progress; the mark «Bildtyp des Ordners geändert» is the fallback for what is left
   when the window closes (§8, §10). Changed from the review's recommendation (metadata only).
4. **Replacing (overwriting) an adjusted image** — the crop goes back to centre with the mark;
   format, quality and sharpening are kept.
5. **GD hint «Farben nicht umgerechnet»** — only when the source carries a profile that is not
   sRGB (a small profile reader in the package; an sRGB or untagged image has nothing to convert).
6. **Drive thumbnail of very large originals (touches decision 5)** — when GD's memory guard
   refuses and vips or Imagick is there, the package computes `s` and `m` (source format, whole
   picture). Decision 5 stands; this is only the fallback where GD gives nothing.
7. **TIFF and HEIC as sources** — not in this build (JPEG, PNG, WebP only); a pending item of its
   own, moved forward if the designer's verdict asks for TIFF.
8. **Slug rule against the address collision (§9)** — in folders with an image type a new
   document's slug is unique regardless of its extension (`foto.png` beside `foto.jpg` becomes
   `foto-2`); existing addresses do not change, the rebuild names existing collisions before it
   switches.
   **Owner addendum 2026-12-28:** a MOVE follows the same rule. A document moved into an
   image-type folder where another one already has its slug (any extension) gets the next free
   one automatically (`foto` → `foto-2`) — a single move, several documents and a folder move
   alike; no refusal, no mere report: its address changes with the move anyway. Static copies and
   the path index follow as for any move. The rebuild's `collision` row stays for collisions that
   already existed (a folder that became an image type by a profile change). Built in stage 5.

## 16. What the ADR must decide

Addendum to ADR-016 §8 (as recorded in `documents.md`), written in stage 1:

1. Package boundary: `z77/imaging`, `Z77\Imaging\`, no kernel, no config; split repo; MIT.
2. Engine order vips > Imagick > GD by capability (Imagick needs lcms); extensions only, no `exec`.
3. Pipeline order, eligible sources, pixel limit, orientation contract (the caller passes it, crop
   in display orientation), metadata guarantee (engines told to write none, outputs sRGB untagged,
   stripper pass in module-dms).
4. Image type = profile with `format`; three levels of quality and sharpening; the step table
   (lab values at the gate); `imageTypeDefaults`; legacy keys (`imageVariantQuality`, boolean
   `sharpen`, per-size `q`) kept for legacy profiles and `admin` only, and when they are retired.
5. `Document.image` shape, server-controlled; engine name and pipeline version; rebuild decided by
   the record for image types, by bytes for legacy.
6. One document per folder slot; centre auto-crop with mark; the slug rule.
7. In-request computing, one image per request, one computation per installation at a time,
   300 s as prerequisite; why not the job queue (ADR-031) for now.
8. GD fallback and its hint; setup warning instead of a check page; no self test on stock.
9. Delivery: variant ext follows the output format, no redirect, variant ETag with `sum`, no
   fallback to the original for an image-type document without its sizes.
10. `admin` previews unchanged (with the answer to Q6); foreign comparison (Tinify) out of the
    framework.
11. The `documents.md` rules that fall (DMS-VARIANT-QUALITY-001 quality rule, profile `sharpen`
    rule) and their replacements.
