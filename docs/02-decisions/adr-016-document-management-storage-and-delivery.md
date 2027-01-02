# ADR-016 — Document management: storage layout, scoping, visibility & delivery

**Status:** Superseded by ADR-017 (2026-06-17) — the access model (visibility flag + publicPath, admin-only management, `/media` via NavigationAlias) is replaced by ownership + ACL + `active` + structural `/media` via a reserved route. The **engine** decisions below (id-addressed `BlobStorage` layout B, eager GD derivatives + config image profiles, two-phase save, range/inline `FileResponse`, `DocumentKind` allowlist, `Mailer`) remain valid and are carried forward.
**Date:** 2026-06-15

---

## Context

The framework needs a document management foundation (DMS) for client-project modules:
upload files via the browser, save files from any module (including generated ones such
as invoice PDFs), organise them in a folder tree, classify them, and expose them to a
module as a service (show / delete / move / send). Design and options were worked out in
[`../03-development/dokumentenverwaltung-bauplan.md`](../03-development/dokumentenverwaltung-bauplan.md);
this ADR records the binding decisions (the plan's OPEN-1…7).

Constraints shaping the decisions:

- **Two separate worlds:** metadata (folder tree, document records) live in the
  persistence layer (`#[Entity]`); the bytes (blobs) live in a **new** `BlobStorage`,
  separate from the metadata driver. `FileStorage` (JSON-only) is never abused for bytes.
- **File-first, Doctrine-ready.** Expected volume (~3'000–10'000 records cumulative)
  crosses the File O(n) limit (`ARCH-A001`, ~5k) in the foreseeable future, so a Doctrine
  switch is a planned milestone, not a "maybe". Entities must be Doctrine-tauglich from
  day one (server-controlled fields, no File-driver quirks).
- The store holds **legally retention-bound** documents (CH: invoices/accounting often
  10 years) → longevity, auditability, retention enforcement matter.
- CLAUDE.md: keep framework code minimal, no unnecessary dependencies, **portability is a
  hard requirement** (Windows dev, PHP built-in server, shared hosting).

## Decision

### 1. Blob layout — ID-based (`data/blobs/<shard>/<documentId>.<ext>`)

The blob key is the document's auto-increment `id`. Logical move/rename is a
**metadata-only** operation; bytes are never moved on disk.

### 2. Scope (`area`) — framework-enforced

`Folder.area` partitions the top-level forest. A module registers ownership of an `area`
via a config flag — the exact same opt-in pattern as `viewArea`. The framework enforces
isolation between modules of one installation. A module needing several areas uses its
module key plus an optional sub-scope.

### 3. Document fields incl. soft-delete & retention

`Document` carries (server-controlled, no `#[Clean]`): `kind, mimeType, sizeBytes,
checksum (sha256), area, source, visibility, publicPath, retentionUntil, deletedAt`.
Plus an optional `meta` array for module-specific data (e.g. invoice number). There is
**no** `storageKey` field — the blob key is the document `id` itself (layout B), so a
separate key would only duplicate `id`; `BlobStorage` is addressed by `int $id`.

- **`deletedAt`** — soft-delete; retention-bound documents are never hard-deleted on a
  normal "delete".
- **`retentionUntil`** — legal retention deadline; any purge MUST respect it.
- **`checksum`** — carries the integrity that the ID-based layout does not build in.

### 4. Storage mode — Collection mode

`Document` uses collection mode (ADR-010), because only it yields the auto-increment `id`
used as the blob key (document mode has no `id` → would need a UUID). The whole-file
rewrite per upload is acceptable because the Doctrine switch is planned before the
critical volume.

### 5. Mail transport — in-house (Phase 6)

`Mailer` (interface + SMTP `Transport` + `Message` VO) is built in-house, not pulled as a
dependency. Proven in the predecessor WDV framework; honours "no unnecessary
dependencies". Built only in Phase 6.

### 6. Versioning — out of scope for v1

Replace = overwrite bytes (same `id`/blob key, new `checksum`/`updatedAt`). No version
history.

### 7. Visibility & delivery — metadata-driven, single physical store

Storage location and visibility are **separate concepts**. All bytes — private and public
— live only in `BlobStorage` outside `public/`. There is no second physical store for
public files; visibility is a metadata property (`visibility: private | public`, default
`private`). A public document additionally carries `publicPath` (string|null), a stable
URL key independent of the internal blob path.

Delivery is **always** through `DocumentService::serve()`:

- `GET /documents/{id}/download` — private: load → `deletedAt IS NULL` → authorize → deliver.
- `GET /media/{publicPath}` — public: resolve by `publicPath` → `visibility=public` +
  `deletedAt IS NULL` → deliver.

> **Superseded (2026-06-23, ADR-017):** the web-server delegation switch below was
> **rejected** — `X-Sendfile`/`X-Accel-Redirect`/LiteSpeed are not portable (cyon ships no
> `mod_xsendfile`) and the PHP range-stream is sufficient. Byte transfer is now **always**
> the portable PHP range-stream; `FileResponse` has no `delivery`/`internalPath` switch.
> The Range-support / portability reasoning below still holds for that single path.

**Transfer is portable.** When the web server can do it, `serve()` delegates the actual
byte transfer via `X-Accel-Redirect` (Nginx) / `X-Sendfile` (Apache) and PHP only does
auth / authorization / metadata resolution / logging — so large files (videos, archives)
get Range requests, seek/resume and efficient streaming for free. **When no web-server
delegation is available** (PHP built-in server, dev, shared hosting, Windows), `serve()`
falls back to a **PHP stream with Range support** (`Accept-Ranges` / `Content-Range`,
chunked). Delivery strategy is configuration, not hard-coded.

## Reasoning

- **ID-based layout wins on the move pattern, not on convenience.** The decisive argument
  was the **folder-reparent asymmetry**: the folder tool can move folders. Re-parenting a
  folder with 1'000 documents costs **zero** file operations under ID-based layout (only
  `parentId` changes), versus **1'000 real file moves** on a transactionless File driver
  under a path-mirrored layout (`ARCH-A003` half-states). Single-document moves are also
  rare for invoices/balances (filed once). The price of ID-based layout — disk not
  self-describing without the DB, no dedup, no built-in integrity — is accepted; the
  `checksum` field carries integrity, and a human-readable read-only export mirror remains
  possible later **without** a data-model change.
- **Framework-enforced `area` for consistency.** `viewArea` already establishes this exact
  opt-in ownership pattern; reusing it costs little and gives enforced isolation when an
  installation hosts several modules — preferable to trusting each module.
- **Separating storage from visibility removes a whole class of bugs.** The rejected
  "copy private → public temp → serve" approach causes needless I/O, cleanup/race
  problems, inconsistent delete states and duplication. One store + a metadata flag has
  none of these, and keeps a single delete/retention path.
- **`publicPath` independent of the blob path** is what the ID-based layout makes possible:
  a stable, human-meaningful URL that can change without touching the bytes, and an
  internal path that never contains user input.
- **Portability beats purity on delivery.** "Never stream through PHP" is correct for
  large files on Nginx/Apache but breaks the PHP built-in server, shared hosting and
  Windows dev. A PHP Range-stream fallback keeps the hard portability requirement; the
  fast path is taken automatically where available.

## Consequences

- **Path-traversal is structurally excluded.** No user input in the blob path. `publicPath`
  is a **lookup key, never a filesystem path** — resolved by equality (unique index),
  sanitised on **write**, never concatenated on read. The `/media/{publicPath}` route needs
  a catch-all segment (slashes allowed) but disk access stays ID-based.
- **Invariant `publicPath NOT NULL ⇒ visibility=public`.** Switching public→private or
  soft-deleting blocks `/media/...` delivery. `serve()` always checks `deletedAt IS NULL`;
  the public route additionally checks `visibility=public`.
- **`serve()` carries a delegation switch** (`X-Accel-Redirect` / `X-Sendfile` / PHP
  Range-stream) chosen by config/capability — a new infrastructure concern to document and
  test on each target.
- **`FileResponse` gains an inline variant** (currently hard-coded `attachment`,
  `packages/kernel/core/src/Http/Response/FileResponse.php`) and Range support for the fallback.
- **Public delivery may set cache headers** (`ETag` from `checksum`,
  `Cache-Control: public, immutable`); a CDN / read-only mirror can be added later without
  data-model or module-API change.
- **`Document` uses collection mode**, so it keeps an auto `id`; the per-upload whole-file
  rewrite is the known collection-mode trade-off, bounded by the planned Doctrine switch.
- Topic-doc `docs/topics/documents.md` is created together with Phase-1 code (the docs
  linter requires existing `SOURCE=` paths).

### 8. Image derivatives — eager, config-driven profiles

Images get **pre-generated** derivatives at save time (eager), not on-the-fly: fastest
serve (static byte serve via X-Sendfile) and responsive `srcset` needs discrete widths
anyway. On-the-fly is only justified for arbitrary sizes (image proxy). Library: **GD**
(PHP extension, no Composer dependency; WebP/AVIF available in the dev env).

Variant sizes are **named profiles in config**, not a fixed enum:

- A framework-fixed **`admin` profile** (list thumbnail + preview-pane sizes) is generated
  for every image so the management tool is universally browsable.
- **Project profiles** (`slider`, `team`, …) are freely defined in config. The save call
  selects one (`SaveService::save(bytes, meta, profile: 'slider')`); `admin` + the selected
  profile are generated. No profile → `admin` only.

**Sharpness escape hatch.** GD's encoding is weaker than professional tools. Two flags
skip reprocessing and serve the original bytes 1:1: **`showOriginal`** (per document) and
**`preserveOriginal`** (per profile, the default for all its images). When set, only the
160px `admin.s` thumbnail is generated for the tool; the front-end serves the original.
Trade-off (deliberate): no responsive downscale → mobile loads the original — correct for
hand-prepared hero/slider images. The default path (`showOriginal=false`) uses improved GD
quality (`imagecopyresampled`, JPEG quality 90–92, unsharp-mask after downscale).

Format v1 = source format; per-variant `format` (WebP/AVIF) is a later opt-in. Profile
changes are **not** retroactive (old images keep old widths); a reprocess command is a
later phase.

**Addendum 2026-12-12 (owner order, documents.md DMS-VARIANT-QUALITY-001).** Three points of
the paragraphs above are refined, the rest stands:

- **Quality is a setting, 90 its default.** `dmsConfig['imageVariantQuality']` holds the
  installation's value for the lossy formats (JPEG, WebP); a single variant deviates with `q`
  in its profile. Reason: at a fixed 90 a variant of a well-compressed photo came out heavier
  than the original.
- **JPEG variants are progressive.** Same pixels, fewer bytes, an early first pass in the browser.
- **The reprocess command exists:** `bin/dms-rebuild-variants.php`. Profile and quality changes
  are still not retroactive by themselves; the command makes the stored images follow. Because
  the original and its checksum do not change then, each variant carries its own content stamp
  as the `?v=` token of its address.

The unsharp mask stays the default. Because it costs about 40 % of a variant's bytes (measured on
a synthetic photo), a profile can switch it off with `'sharpen' => false` (owner decision
2026-12-12). Handing out the original's bytes as a variant that came out heavier was considered
and left out (owner decision the same day): the variant would carry the original's EXIF.

**Blob layout refinement (still B, not a reversal): per-`id` directory.**
```text
data/blobs/<shard>/<id>/orig.<ext>
data/blobs/<shard>/<id>/{s,m,l,…}.<ext>     # kind=image only
```
Still ID-based → blob key = `id` (the directory), variants resolved by name. Move =
nothing, purge = remove the directory (all variants at once). `BlobStorage` becomes
variant-aware (`put/get/path(id, variant)`, `delete(id)`) but stays profile-agnostic —
profiles live in `shared/Documents/`.

Document fields added: `profile` (string|null), `showOriginal` (bool), `variants`
(map|null, `{name:{w,h,bytes}}` for `srcset`). All relevant only for `kind=image`.

**Addendum 2026-12-26 (owner decisions, documents.md DMS-PUBLIC-CLEAN-001) — public image
originals without metadata.**

*Context.* Owner rule: what the Drive stores belongs to the people who use it; what `/media`
hands out to anybody must not carry more than the picture. A review found that the public
ORIGINAL of an image (the `/media/<path>/<slug>.<ext>` address, its static copy, and every
`showOriginal` / `preserveOriginal` image) was delivered byte for byte — with the camera's EXIF
(GPS position, device, serial numbers), XMP and IPTC. Variants were already clean (GD writes
none), but they ignored the EXIF Orientation, so a phone photo stood sideways in every `srcset`
while the original lay right in the browser. The owner accepted nine decisions:

1. **The Drive keeps the original with all metadata.** Signed-in preview, download, ZIP
   bundles and `send()` are unchanged.
2. **A public image original is delivered as a clean copy** — the original with its metadata
   removed, made on demand by ONE resolver (`DocumentService::publicOriginalPath()`), stored as
   a blob beside the original (`<id>/orig-clean-v<N>.<ext>`, temp file + rename) and used by
   exactly the public read points: the public branch of `/media` (`servePublic()`),
   `materialize()` and `publicFileForPath()`. A save into a currently public place makes it at
   once; replace and purge remove it with the blob directory.
3. **Orientation is applied.** Variants are turned after decode (GD, within the memory
   budget); the document stores the DISPLAY size. The clean original of an Orientation 2–8
   photo is turned and re-encoded by GD at quality max(configured, 92) when it fits the memory
   guard, else it is the stripped original with ONLY the Orientation tag kept (the browser
   turns it). Orientation 1: strip only, the pixels stay untouched.
4. **The ICC colour profile is kept** in the stripped copy. Re-injecting it into GD variants is
   left open (pending).
5. **Copyright and IPTC fields are dropped** with the rest — a credit belongs into the
   caption, not into hidden bytes.
6. **Formats the stripper cannot clean are not publicly deliverable:** HEIC, AVIF, TIFF and
   any other `image/*`, and a file the stripper judges malformed. `/media` answers 404 for the
   original — never the stored original as a fallback — and `materialize()` copies nothing.
   The Drive shows a short hint on such a document; the help explains it. **Exception SVG**
   (owner decision 2026-12-26, changing this point the same day): an SVG stays publicly
   delivered as stored, with the token and ETag of the original. A vector graphic from a
   design tool carries no camera or GPS data; its active content is handled on every hit by
   `DeliveryPolicy::SVG_CSP`, and `materialize()` never copies it (not static-safe).
7. **`showOriginal` / `preserveOriginal` now mean «pixels untouched, metadata removed»** for
   public delivery (Orientation 2–8: turned, see 3).
8. **Out of scope:** metadata in videos, PDFs and Office files, and files a project places by
   hand under `public/media` — a known issue (documents.md).
9. **`send()` mail attachments keep the metadata** — sent to a named recipient, like a download.

*Cache.* The `?v=` token and the ETag of an image original derive from the document checksum
plus the pipeline version (`DocumentService::PUBLIC_CLEAN_VERSION`) — no stored state; a variant
token moves only with its own bytes. *Upgrade.* `bin/dms-rebuild-variants.php --apply` turns the
variants of Orientation 2–8 photos, stores their display size and removes a static copy of a
public original that is not the clean copy (compared by bytes, never a directory wiped).

**Addendum 2026-12-27 (image tool, documents.md DMS-IMAGE-OUT-001) — image types, quality and
crop per image.**

> **Refined (owner 2026-12-29):** the folder stays the key to the type — point 6 below and every
> place where the FOLDER decides the image type stand. What changes is where the assignment is
> written and how many types a folder takes: the config maps a folder PATH with placeholders to the
> list of image types and video types allowed there; a folder may allow several, and what is not in
> its list is refused. Plan: [`folder-key-bauplan.md`](../03-development/folder-key-bauplan.md); its
> §11 names what the next addendum must decide (drafted: addendum 2026-12-29 below). (A note of the same day that called point 6
> overturned — «the field names the type» — rested on a misreading of the owner and is withdrawn.)
>
> **Status: PROPOSED — owner approval pending.** Written with stage 1 of
> [`image-tool-bauplan.md`](../03-development/image-tool-bauplan.md) (§16). Nothing below binds
> before the owner approves it. The gate of plan §2 is passed: the designer approved the lab
> prototype (owner 2026-12-27); the lab values named here are those of that verdict — a deviation
> is recorded here. Points 4–11 describe stages 2–6, which are not built yet.

*Context.* Owner decisions of 2026-12-27 (ten, documents.md DMS-IMAGE-OUT-001): the image tool of
the lab project «bildwerkzeug» — sRGB conversion, crop, downscale, sharpening, WebP / JPG / PNG — is
built into the framework. It changes §8 above and its 2026-12-12 addendum for image types only;
every other profile and the Drive previews stay as they are.

1. **Package boundary.** The computing core is its own package `z77/imaging`
   (`packages/imaging`, namespace `Z77\Imaging\`, MIT, split into its own repository like every
   package): `require` PHP only, the extensions under `suggest`, own `autoload.php`. It knows no
   kernel, no config, no DI and no `Document`; the caller hands it a job (source, orientation,
   crop, outputs, work directory). Every public class is used by module-dms.
2. **Engines.** vips > Imagick > GD, chosen by capability: vips and Imagick count only when they
   convert colour profiles (libvips `icc_transform`, ImageMagick with lcms); an engine that cannot
   write a needed format is skipped. Extensions only — no `exec` / `proc_open`.
3. **Pipeline and contracts.** Fixed order in every engine: load → orient → crop → 16 to 8 bit →
   sRGB (embedded profile → bundled LittleCMS sRGB profile, relative intent; untagged RGB = sRGB) →
   per output resize (Lanczos 3, colours weighted by opacity) → sharpen (opacity untouched, pixels
   beside transparent ones skipped) → encode without metadata. Eligible sources: still JPEG, PNG,
   WebP; above 150 MP or 65 535 px per side refused from the header. **Orientation:** the caller
   reads it and passes it; the package applies exactly that value and never the file's EXIF; the
   crop is in display orientation. **Metadata:** every engine is told to write none and the outputs
   are untagged sRGB; the guarantee is module-dms' existing `ImageMetadataStripper` pass on every
   output before it is stored. **Determinism:** same engine, same engine version, same job → same
   bytes; `Imaging::PIPELINE` rises when the package's own change alters bytes.
4. **Image type = a profile with `format`** in the project's `imageProfilesConfig` — no second
   place. Quality and sharpening on three levels, the lower wins: per installation and lossy format
   (`dmsConfig['imageTypeDefaults']`, the one new key), per image type, per image (stored on the
   document). Four sharpening steps none / light / medium / strong with the lab's step table
   (vips / Imagick unsharp mask sigma 0.5 / 0.7 / 0.7, amount 0.5 / 0.9 / 1.5, threshold 0; GD kernel
   centre 32 / 20 / 14). No size-dependent quality curve. The legacy keys
   (`imageVariantQuality`, the boolean profile `sharpen`, per-size `q`) stay for legacy profiles and
   the `admin` previews only, unchanged byte for byte; they are retired when no installation uses a
   legacy project profile any more (owner decision then).
5. **`Document.image`** (server-controlled): crop, auto-crop mark, the person's deviations,
   engine name and version, pipeline version, colour flag, who and when. For an image-type
   document the rebuild decides «unchanged» by this record (profile, sizes, ext, quality,
   sharpening, engine NAME, pipeline) — an engine version update or another machine rotates no
   `?v=` token; a better engine name (GD → vips) recomputes. Legacy documents keep the comparison
   by bytes.
6. **One document per folder slot**; the normal upload crops a differing aspect from the centre
   and marks it; in a folder with an image type a new document's slug is unique regardless of its
   extension (no two documents on one variant address).
7. **Computed in the upload request**, one image per request, ONE image-type computation per
   installation at a time (a lock), 300 s as a host prerequisite (PHP and web server). Not the job
   queue (ADR-031) for now: the person waits for the result anyway (preview, adjustment), the
   heavy step is one image, and the in-request path needs no worker on a shared host.
8. **GD fallback** without colour conversion, with the hint «Farben nicht umgerechnet» on an image
   whose profile is not sRGB (the package's small profile reader), and a setup warning (project
   check `dms.imaging`) instead of a check page; no self test on stock — the package's own host
   test script is a test, not part of the installed package.
9. **Delivery:** a variant's ext follows its output format; no redirect for old addresses (pending
   DMS-IMAGE-REDIRECT when a project with sent newsletters switches); the variant ETag carries the
   variant's own content stamp; an image-type document without its sizes is not answered with the
   original.
10. **`admin` previews unchanged** (source format, GD); where GD's memory guard refuses and vips or
    Imagick is there, the package computes `s` and `m` (plan §15 Q6). A comparison with foreign
    versions (Tinify) stays in the lab.
11. **documents.md rules that fall** for image types: DMS-VARIANT-QUALITY-001's single quality
    value and the profile's boolean `sharpen`; replaced by point 4. Rewritten in stage 6.

*Stage 1 deviations from the plan (built 2026-12-27, owner to confirm):* (a) the package cleans
every JPEG output of `COM` / APP1–APP13 / APP15 itself, because GD always writes a «CREATOR» comment
and cannot be told not to — the stripper pass in module-dms stays the guarantee; (b) APNG
(`acTL`) is refused like an animated WebP; (c) Imagick skips sharpening beside pixels that are not
FULLY opaque (vips and GD: below 254 of 255) — written without ImageMagick at hand, to be confirmed
by the host run; (d) a PNG output with a quality is refused (`InvalidJob`) instead of ignored.

**Addendum 2026-12-29 (documents.md DMS-FOLDER-KEY-001, DMS-VIDEO-TYPE-001) — the folder is the key,
several types per folder, the picker's copy, display videos.**

> **Status: PROPOSED — owner approval pending.** Drafted with stage 5 of
> [`folder-key-bauplan.md`](../03-development/folder-key-bauplan.md) (§11) and stage 7 of
> [`video-type-bauplan.md`](../03-development/video-type-bauplan.md) (§17), after the build. The owner
> decisions of 2026-12-29 it rests on stand in both plans; as an addendum to this ADR the text binds
> only when the owner approves it.

*Context.* An element of a page (a tile) is a picture, upright or landscape, or a video in several
sizes, and has a folder of its own. The addendum 2026-12-27 knew one image type per folder, assigned on
the folder in the Drive. That covers neither the choice of kinds nor the folder that will be created tomorrow.

1. **The folder is the key.** Which types a folder takes is config, by its slug path below the partition
   (`folderTypesConfig`: `'projekte/*/kachel' => [names]`). `*` = exactly one level; an own match beats an
   inherited one, a literal beats `*` from the left; subfolders inherit; a list replaces, never merges.
   The type definitions stay in `imageProfilesConfig` and `videoTypesConfig`; a name exists in one of them only.
   The client names neither a type nor a target the server trusts.
2. **Several types per folder; what is not in the list is refused,** on every byte path, for a person
   and an importer alike. A folder without a list takes everything, as before. A slug is unique in a
   folder with a list regardless of the extension.
3. **`Folder::$profile` names legacy profiles only** (no `format`). There is no override in the Drive.
4. **The server picks the type from the content:** a picture by its shape, a film by its orientation and
   the sizes it passes. A person may choose another type of the same list.
5. **A populated folder's list does not change by a rename, a move or a new partition key.** Refused. A changed
   config refuses nothing: entries outside their list carry a mark, delivery goes by the document's record.
6. **The picker has two ways, both ending in the element's folder:** choose or upload there; or take a
   COPY of a readable picture that fits, with its own original and crop (`read` on the source, `write` on the
   target, never out of a sealed area, the public original of the copy is the clean one). The host's
   save judges the stored id again. This rewords point 6 of the addendum 2026-12-27: a folder may hold
   several entries, the record says which one counts; a document serves one slot, a second use is a copy.
7. **Two natures of a video:** a plain file, stored as uploaded, or a display video of a video type.
   **The server converts nothing.** The person brings one finished MP4 per size; the header probe judges
   declared codec (H.264) and dimensions, by the type's `fit`. It proves nothing about the picture data.
8. **One document per display video.** The leading file is the original, every other size a variant with a
   blob of its own. Nothing is stored before «Übernehmen»; until then the files wait in the chunk staging. It
   changes as a set, never through an ordinary overwrite; a move changes no file.
9. **Every file has its poster:** its own frame, whole, at one moment for the whole video, taken by the
   browser, scaled by the server, not kept as a source. A missing size has none. The backend makes no statement about how
   the website shows a video; at delivery a missing size is filled by a stored one (`mediaVideo()`).
10. **Editors reach videos through the picker's own actions only;** the Drive's chunk and video actions stay ADMIN.
11. **A list may name pass-through types** (owner 2026-12-31, DMS-PASS-TYPE-001): a file of a kind from a closed set is stored and
    delivered unchanged. Where a list has a video type every MP4 is judged by it, where it has an image type every still picture.
    A Lottie animation is in the set and is refused when it carries script or an address.

**Addendum 2027-01-02 (metadata.md META-PREVIEW-IMAGE-001) — a built-in image type and a second fixed
place.**

> **Status: PROPOSED — owner approval pending.** The owner decided the feature (the type and its
> default size, one common folder fixed by a rule, the order of the sources); the wording as an
> addendum to this ADR is not yet his.

1. **The framework may ship an image type of its own where it owns the place.** The addendum 2026-12-27
   left every image type to the project. The preview pictures of the metadata belong to a framework
   screen, so their type (`preview`, JPG, 1200 × 630) and the list of their folder are constants in code,
   as the `admin` sizes are: a shipped config file would be replaced as a whole by the project's own. A
   project sets the size (`dmsConfig['previewImageSize']`) and nothing else; defining the type or the
   path itself throws.
2. **A folder found by a rule has one mechanism.** What the folders of the content areas brought (found
   by constants or a checked name, made by the POST of the first file, neither renamed nor moved) is the
   interface `Places\FixedPlaces`; the families are a closed list in code. A request names a family,
   never a folder.
3. **The kernel asks for a picture through an interface**, and module-dms answers only for what anybody
   may fetch from `/media`. A page without module-dms works as before.

## Placement (package layout)

Derived from existing patterns, not invented: `z77/shared` holds the driver-agnostic
domain split **by kind** (`Entities/`, `Repositories/`, `Validators/`, `Services/`,
`ValueObjects/`), with feature-specific machinery in a **feature namespace** (precedent:
`Z77\Shared\Content\` holds `BlockRegistry`/`ContentRenderer`). `z77/persistence` is where
data physically lives. `z77/core` owns HTTP/runtime. The modules own controllers.

| Component | Package → path | Analog |
|---|---|---|
| `Folder`, `Document` entities (`#[Entity('file', …)]`, collection mode) | shared → `src/Entities/` | `Content.php` |
| `FolderRepository`, `DocumentRepository` (extends `FileRepository`) | shared → `src/Repositories/` | `ContentRepository.php` |
| `FolderValidator`, `DocumentValidator` | shared → `src/Validators/` | `ContentValidator.php` |
| `DocumentKind` (enum/registry + allowlist) | shared → `src/Documents/` (new feature NS) | `src/Content/BlockRegistry.php` |
| `VariantSpec`, `ImageProfile`, `ImageProfileRegistry` (config profiles) | shared → `src/Documents/` | `src/Content/BlockRegistry.php` |
| `ImageProcessor` (interface) + `GdImageProcessor` | shared → `src/Documents/` | — |
| `DocumentService`, `SaveService`, `UploadService`, `FolderService` | shared → `src/Services/` | `ContentService.php` |
| `UploadedFile` VO | shared → `src/ValueObjects/` | `UserPreferences.php` |
| `Mailer`, `SmtpTransport`, `Message` (Phase 6) | shared → `src/Mail/` (new feature NS) | — |
| `BlobStorage` (interface) + `LocalBlobStorage`, later `S3BlobStorage` | persistence → `src/Blob/` (new NS) | `File/Storage/FileStorage.php` |
| `Request` upload support; `FileResponse` inline + Range | core → `src/Http/` | extend existing files |
| `FolderController`, `DocumentController` (tree/DnD, upload, private download) | module-backend → `src/Ui/Controllers/Documents/` | `Controllers/Content/Navigation*` |
| `MediaController` (`GET /media/{publicPath}`, public) | module-frontend | public-facing endpoint |
| Blobs on disk: `data/blobs/<shard>/<id>.<ext>` | RUNTIME (installed app) | `data/content/…` |

Placement decisions:

- **`BlobStorage` lives in `z77/persistence` (`Blob/` namespace), not `core`.** It is a
  storage driver (FS → S3), sibling to `FileStorage`, but a separate namespace because
  bytes ≠ JSON metadata (decision: two separate worlds).
- **Domain services are built on-demand via `::create()` at the consumer boundary**
  (like `ContentService`, ADR-012), **not** registered as DI singletons. Only `BlobStorage`
  and `UnifiedEntityManager` are framework infrastructure.
- **`UploadService` stays HTTP-agnostic.** The `$_FILES` → `UploadedFile` bridge lives in
  `core/Http/Request`; `UploadService` consumes ready `UploadedFile` VOs and validates them.
  This keeps it next to the other domain services in `shared` without importing an HTTP
  runtime object. (Refines the plan, where `UploadService` read `$_FILES` directly.)

The `docs/topics/documents.md` topic-doc is created as the **first step of Phase 1** — the
moment `BlobStorage` + `DocumentKind` exist, so its `## file map` lists real `SOURCE=`
paths (the docs linter requires existing paths) and grows per phase thereafter.

## Rejected Alternatives

| Option | Why rejected |
|---|---|
| Blob layout A — content-addressed (`sha256`) | Dedup/integrity/free move, but needs refcount + GC → overengineering for now |
| Blob layout C — path-mirrored (`data/documents/<area>/<path>/file.pdf`) | Folder reparent = N real file moves on a transactionless driver (half-states); name collisions; larger path-traversal surface (user filenames in path) |
| `area` = free string (module owns consistency) | Minimal framework code, but no enforced isolation; inconsistent with the existing `viewArea` pattern |
| `area` = none (one global structure) | Simplest, but zero isolation between modules of one installation |
| Document mode (ADR-010) for `Document` | No auto `id` → would need a UUID as blob key; collection mode gives the `id` directly |
| Copy private blob → `public/` temp → serve | Needless I/O, cleanup/race problems, inconsistent delete states, duplication — the core problem OPEN-7 removes |
| "Never stream through PHP" (web-server only) | Breaks PHP built-in server / shared hosting / Windows dev; violates the hard portability requirement |
| External mail library | "No unnecessary dependencies"; in-house SMTP/MIME proven in WDV |
| Versioning in v1 | Overengineering for v1; replace = overwrite bytes |
