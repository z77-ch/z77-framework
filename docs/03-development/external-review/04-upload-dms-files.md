# Review pack 04 — Uploads, DMS and file delivery

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `DMS`

How to use this pack: [`README.md`](README.md). Review only this area; write only the findings
file named at the end. Do not change code, tests or docs.

---

## 1. Scope

All paths are repo-relative. Read these; follow calls out of them only as far as the behaviour
below needs.

**Kernel — upload input and file delivery**

| File | Role |
|---|---|
| `packages/kernel/core/src/Http/Request.php` | `getUploadedFiles()` / `getUploadedFile()` / `getAllUploadedFiles()` (the only `$_FILES` bridge), `getRange()`, `getIfNoneMatch()`, `getSlugs()` |
| `packages/kernel/shared/src/ValueObjects/UploadedFile.php` | Upload VO: client name/type as hints, `sniffMime()` (finfo), `extension()`, streamed `sha256()` |
| `packages/kernel/shared/src/Upload/UploadPolicy.php` | Per-endpoint accept/size policy; `check()` is the server verdict, `accepts()` compares the sniffed type |
| `packages/kernel/shared/src/Files/WriteOnceStore.php` | Write-once archive under the installation root (bank files, vouchers, VAT PDFs) |
| `packages/kernel/shared/src/Files/LocalFiles.php`, `LocalFileResolver.php` | Stored path → readable file on disk (project file or a resolver such as the DMS `/media` resolver) |
| `packages/kernel/core/src/Http/Response/DeliveryPolicy.php` | Type allowlist, inline vs attachment, `nosniff`, CSP `sandbox` / SVG CSP — applied by every file response |
| `packages/kernel/core/src/Http/Response/FileResponse.php` | Streams a file from disk, ETag/304, single `Range` (206/416) |
| `packages/kernel/core/src/Http/Response/BytesResponse.php` | In-memory bytes as a file (PDFs, archived vouchers) |
| `packages/kernel/core/src/Http/Response/ByteSourceResponse.php`, `ByteRange.php`, `ByteSource.php`, `Etag.php` | Positional answers (the ZIP), the one `Range` parser, ETag matching |
| `packages/kernel/core/src/Controller/AbstractBaseController.php` | `file()` / `bytes()` helpers (Rule 3) |

**module-dms — storage, ACL, delivery, ZIP**

| File | Role |
|---|---|
| `packages/module-dms/src/Ui/Controllers/Media/OutputController.php` | The only GUEST byte endpoint: `/media/<partition>/<folder…>/<slug>[.<variant>].<ext>` |
| `packages/module-dms/src/Ui/DocumentDeliveryTrait.php` | Backend preview/download by `?id=&variant=` → `DocumentService::serveFor()` |
| `packages/module-dms/src/Ui/DriveControllerTrait.php` | The Drive: `uploadAction()`, `storeUpload()`, `mountRoot()`, `readableDoc()`, `bulkDocs()`, all folder/document mutations |
| `packages/module-dms/src/Ui/MediaPickerTrait.php` | Media picker incl. `pickUploadAction()` (EDITOR-reachable) |
| `packages/module-dms/src/Ui/ChunkedUploadTrait.php`, `src/Services/ChunkedUploadService.php` | Upload in pieces (begin/append/status/finish/abort), staging under `data/dms/chunks/` |
| `packages/module-dms/src/Ui/ZipBundleTrait.php`, `src/Services/ZipBundleService.php`, `src/Zip/ZipLayout.php` | ZIP of a selection: manifest, per-piece gate, streamed ZIP built from the blobs |
| `packages/module-dms/src/Services/DocumentService.php` | `serve()`, `serveFor()`, `resolve()`, `effectiveDeliveryMode()`, `materialize()`, the `public/media` guards, `publicFileForPath()` |
| `packages/module-dms/src/Services/UploadService.php`, `SaveService.php` | Upload gate (write, allowlist on sniff, duplicate/conflict/overwrite), two-phase save, variants |
| `packages/module-dms/src/Services/AclService.php`, `Authz.php`, `src/ValueObjects/Principal.php`, `src/Services/PrincipalRoles.php` | Effective right (owner, ACE union over the chain, superUser bypass), session principal, member role hook |
| `packages/module-dms/src/Services/FolderService.php`, `ModuleDrive.php` | Folder mutations; the trusted module path (`saveGenerated`, `read`, `trash`, `ensurePublic`) |
| `packages/module-dms/src/Images/UploadTypes.php`, `DocumentKind.php`, `GdImageProcessor.php` | The allowlist, executable / static-safe extension lists, image derivatives |
| `packages/module-dms/src/Blob/LocalBlobStorage.php` | Id-addressed blob paths `data/blobs/<shard>/<id>/<variant>.<ext>` |
| `packages/module-dms/src/Entities/Document.php` | `setOriginalName()` sanitising; server-controlled fields |
| `packages/module-dms/src/Files/MediaFileResolver.php`, `src/helpers.php` | `/media` path → blob file for server-side readers; `mediaUrl()` / `mediaImage()` |
| `packages/module-dms/src/App/Config/dmsConfig.inc.php` | `/media` reserved route, `extraUploadTypes`, chunk/ZIP limits, hooks |
| `packages/module-dms/res/assets/js/documents/chunk-download.js`, `chunk-download-sw.js` | Ranged download in the browser and its service worker (Rule 7 surface) |

**Host mounts and other upload entry points (file handling only — business logic is pack 07)**

| File | Role |
|---|---|
| `packages/module-backend/src/Ui/Controllers/Documents/DriveController.php`, `DocumentController.php`, `src/App/Config/backendConfig.inc.php` (`'documents'`) | Backend mounts; Drive ADMIN, picker and preview EDITOR |
| `packages/module-receipt/src/Api/ReceiptsService.php`, `src/Services/ReceiptCaptureService.php` | Receipt photo from the API device channel: `sniff()`, `storePhoto()` → `ModuleDrive::saveGenerated()` |
| `packages/module-mandator/src/Ui/MandatorControllerTrait.php` (logo `save`), `src/Logo/LogoImage.php` | Logo upload, `decode()` (type + pixel cap, GD re-encode) |
| `packages/module-creditor/src/Ui/CreditorJournalControllerTrait.php` (`uploadAction` ~l.437), `src/Services/CreditorIntakeService.php` | Supplier PDF upload into the DMS |
| `packages/module-debtor/src/Ui/BankImportControllerTrait.php` (`uploadAction`, `bankImportZip`), `packages/kernel/shared/src/Payment/Camt/CamtArchive.php` | camt XML / ZIP upload, in-memory ZIP extraction |
| `packages/module-financial/src/Ui/BankMovementControllerTrait.php` (`voucher` upload ~l.448, `voucherAction`), `src/Bank/BankVoucherArchive.php` | Voucher upload, sniffed type, write-once archive, delivery |

The framework itself mounts the Drive, ZIP and chunk traits only in the backend. A client project
may mount `ZipBundleTrait` / `ChunkedUploadTrait` on a member page (recipes in
`docs/topics/documents.md` DMS-ZIP-001 / DMS-CHUNK-001); review the traits with that in mind.

---

## 2. Context to read first

- `docs/topics/documents.md` — `## mental model`, the whole `## rules` section (it is the
  contract), `## known issues` (DMS-ACTIVE-001, DMS-MEDIA-PHP-001/-002, DMS-INVALIDATE-001,
  DMS-ZIP-001, DMS-CHUNK-001, DMS-SEC-001), `## pending`.
- `docs/topics/security.md` — `## rules` (file delivery through `DeliveryPolicy`, files under
  `public/`), `## CSRF contract`.
- `docs/topics/fetch.md` — the upload component row (UPLOAD-001) in `## data-attribute wiring`,
  `## CSRF — synchronizer token pattern`, `## CSRF — entity-scoped token`.
- `docs/01-handbook/dms-images.md` — profiles, «What an upload produces», `mediaUrl()` /
  `mediaImage()` and their «Do NOT».
- `docs/03-development/dms-security-review-2026-07-02.md` — the previous (same-vendor) review:
  what it fixed and what it called sound. Re-check its «sound» claims, do not trust them.
- ADRs in `docs/02-decisions/`: **ADR-016** (storage engine: blob layout, allowlist, two-phase
  save, derivatives — access model superseded), **ADR-017** (ownership, ACL, `active`,
  `sealed|protected|public`, structural `/media`; §3, §4, §6, §8), **ADR-020** (scope = the
  folder tree, partitions are root folders), **ADR-021** (one drive root, superUser-only bypass,
  partition acts superUser-only, module writes through `ModuleDrive`), **ADR-029** (member
  session feeds the framework ACL), **ADR-003** (typed responses). ADR-046 is the installer's
  record of what it wrote into `public/` — not the DMS; read it only to know what else lives
  under `public/` (pack 09).
- Non-negotiables from `CLAUDE.md`, one line each:
  - CE-first: a project overrides under `override/`, never edits `vendor/` — a DMS config
    override replaces the whole file (no merge).
  - HTTP input only through `Request` — never `$_SERVER` / `$_POST` / `$_GET` / `$_FILES` elsewhere.
  - Every action returns a typed response via a helper; file bytes only through
    `FileResponse` / `BytesResponse` / `ByteSourceResponse`.
  - JavaScript is never an attack surface: the server re-checks everything; no data as HTML.
  - Build module-agnostic: one upload component, one picker, one delivery path.
  - ADRs take precedence; a contradiction is raised, not silently diverged from.

A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think
the decision itself is unsafe; then say so as a separate "challenge" item.

Decided on purpose (challenge, do not report as bugs): `public` is world-readable with no ACL and
inherited silently down a folder; only `superUser` bypasses the ACL; a denial is a 404; `text/html`
and SVG may be uploaded and are answered as `text/plain` resp. with the SVG CSP; PDF, video and
audio go inline without `sandbox`; management reads (`serveFor`) ignore `active`; the `?key=` Drive
mount is presentation, not a boundary; `saveGenerated()` / `ModuleDrive` are trusted, ungated
system paths; the first `/media` hit is answered by PHP and fills the static copy.

---

## 3. Threat model

- **Anonymous visitor** guessing `/media/…` paths or ids: must get bytes only of documents that
  are effectively `public` on a fully active chain; everything else is an indistinguishable 404.
- **Signed-in member** (a client project's member page, role grants via `principalRolesHook`):
  must never read, list, ZIP or overwrite another member's or a backend partition's files.
- **Backend editor / admin with limited folder rights**: must not exceed the effective ACL right,
  open a `sealed` subtree, or act on the drive root / a partition (superUser only).
- **Uploader of a hostile file** (HTML/SVG/XML polyglot, `.php` or double extension, decompression
  bomb, zip bomb, hostile file or ZIP entry names, huge chunked upload): nothing may execute, render
  as active content on the site's origin, escape its storage directory or exhaust disk/memory.

---

## 4. Questions

1. **Active content on the own origin.** `DocumentService::materialize()` (~l.1448) writes a
   static copy only when `UploadTypes::isStaticSafe()` on the variant ext AND
   `DeliveryPolicy::isInlineBinary()` on the stored MIME hold; the PHP path goes through
   `DeliveryPolicy::apply()` (~l.57). Find any combination of client extension, sniffed MIME,
   variant ext (`variantExt()` / `mimeForExt()`) or `extraUploadTypes` entry that still renders as
   HTML/script — statically from `public/media/<partition>/` or via `FileResponse`.
2. **Ancestor walks with a fixed depth.** `DocumentService::resolveEffective()` (~l.837) and
   `isActiveChain()` (~l.1908) stop after 50 ancestors; `AclService::ancestry()` uses
   `CHAIN_GUARD = 50` (l.47, ~l.223); `FolderService::add()` needs only `write` on the parent.
   What happens to the `sealed` cap, an inactive ancestor and ancestor ACEs for a folder chain
   deeper than 50 — can a principal with `write` inside a sealed partition reach a document
   whose effective mode is `public`?
3. **ACL and `active` on every byte path.** Compare the gates: `OutputController::serveAction()`
   (`AclService::canRead()` = read + active chain), `DocumentService::serveFor()` (~l.647, read
   only), and the ZIP — `ZipBundleService::create()` (l.255) passes `$authz->allows('document', $id,
   'read')` as the read gate, used by `open()` and `gate()` (~l.1180). Does a read-only principal
   (e.g. a member page that mounts `ZipBundleTrait`) get documents that are inactive or below an
   inactive folder, which `/media` refuses (ADR-017 §6)? Are variants and the poster gated like
   the original on each path?
4. **Owner identity on upload.** `DriveControllerTrait::storeUpload()` (l.448) passes
   `getCurrentUser()?->getId()` as `createdBy`, which `SaveService` stores as `ownerId`; the
   chunked path (`ChunkedUploadService::create()`) passes it only for a backend realm with an int
   id, and `Principal::fromAuthUser()` ignores non-backend ids. If a project mounts the Drive or
   picker for another realm, can a document end up owned by an unrelated backend user id (owner
   = `manage` in `AclService::ownsAny()`), or fail with a type error?
5. **Names reaching a path or a header.** Trace every client- or user-supplied name:
   `Document::setOriginalName()` (~l.175), `ChunkedUploadService::cleanName()` (~l.408),
   `ZipLayout::cleanName()` (~l.131), the ZIP bundle name → `Content-Disposition`,
   `CamtArchive::xmlFiles()` (`basename`), folder names → slugs → `public/media` directories
   (`materializedDir()`, `guardPartition()`), `LocalBlobStorage::file()` (regex on variant/ext),
   `WriteOnceStore::absolute()`. Can any of them produce `..`, an absolute path, a device name, a
   header break or an unintended directory? `LocalFiles::path()` resolves any readable file below
   the installation root (only `..` is refused) — which callers exist, and could a user-entered
   setting make it read `data/` or `config/`?
6. **Upload classification.** `UploadService::classify()` (~l.271) → `UploadTypes::kindFor()`
   (~l.85) → `DocumentKind::fromMime()`: the kind comes from the sniff, the stored ext from the
   client name (`SaveService`, l.63/144). Check `EXECUTABLE` (l.36) against what a typical Apache
   / PHP-FPM host executes or interprets, the `isStorable()` rule, the `posterBytesFor()` poster
   path (~l.318), and that `UploadPolicy::check()` / `accepts()` cannot be satisfied by the
   client's MIME.
7. **Chunked upload abuse.** `ChunkedUploadService::begin()` (~l.154) checks free disk for ONE
   declared size; `maxUploadBytes` defaults to `null` (`dmsConfig`); staging lives until the TTL
   sweep. Can a principal with `write` on one folder fill the disk with parallel uploads, append
   to another person's upload id, or make `finish()` (~l.315) store bytes that bypass the
   classification or the write gate of the moment?
8. **ZIP download.** Owner binding (`ownerKey()`, `owned()` ~l.1422), expiry, the per-piece gate
   via `gatedEntries()` / `ZipLayout::touched()`, and the manifest's offsets: can a crafted
   `Range`, a HEAD, an `If-None-Match` or a document replaced/deleted/re-permitted between pieces
   yield bytes of a document the requester may not read now? Can `open()` (~l.453) be used to
   probe the existence of unreadable document ids?
9. **Delivery headers.** `FileResponse::send()` reads `$_SERVER['HTTP_IF_NONE_MATCH']` (l.67)
   and `$_SERVER['HTTP_RANGE']` (l.88) directly (Rule 4) while `ByteSourceResponse` gets them from
   `Request` — any divergence in behaviour? Is the public branch's
   `Cache-Control: public, max-age=31536000, immutable` (`OutputController`) acceptable for a
   document that is later switched to protected or deleted (shared caches, URLs without `?v=`)?
10. **Other entry points that store files.** `ReceiptCaptureService::sniff()` / `storePhoto()`
    (stored via the ungated `saveGenerated()`), `LogoImage::decode()`, the creditor PDF intake,
    `BankVoucherArchive::typeOf()` + `voucherAction()` (`BytesResponse` with the archived type),
    and `CamtArchive::xmlFiles()` (limits count only `.xml` entries; declared vs real size; the
    XML then parsed with `LIBXML_NONET`). Does each check the bytes, bound size, pixels and entry
    count before work, and keep its files out of `public/`?

---

## 5. Known open issues — skip these

From `docs/topics/documents.md` unless noted. Report them only if you find a worse consequence
than the one described.

| ID | Gist |
|---|---|
| DMS-MEDIA-PHP-002 | `public/media` executable guard matches only a name ENDING in an executable ext (`x.php.jpg` under `AddHandler`); guard exists only after the first `/media` request; `public/storage` has no guard |
| DMS-ACTIVE-001 (pending / residual) | A file placed by hand in a partition gets no type rule; guard not verified on a real Apache; after a deploy an old unsafe copy is served until the first `/media` request reaches PHP; old documents keep their stored MIME |
| DMS-INVALIDATE-001 (residual) | A public hit racing a rename/move can leave a copy at the old path; an undeletable copy stays public (logged); a copy behind a link stays; a hand-placed file named like a copy is removed |
| DMS-MEDIA-PRAGMA-001 | Public PHP fallback of `/media` starts a session and sends `Pragma: no-cache` beside the immutable cache header |
| DMS-ZIP-001 (pending) | No per-person rate limit on `zip-create`; caps do not bound repeated open/delete cost; Drive UI (Z5) and host checks (Z6) not done |
| DMS-CHUNK-001 (pending) | `dms-chunk-cleanup` has no default schedule (sweep only on `begin()`); > 2 GB on a host not verified |
| ARCH-A003 / «Harden `SaveService`» | No transaction: a failed blob write leaves a row without bytes; overwrite removes old bytes before writing new |
| DMS-MEM-001 (leftovers) | An image whose derivatives were skipped for memory is stored silently without variants |
| DMS-POSTER-GEN-001 | `saveGenerated()` drops `posterBytes` |
| DMS-IMPORT-001 | `saveGenerated()` has no duplicate check; alt/caption only through the session-gated `setImageText()` |
| DMS-ACTIVITY-001 (limits) | Static copies and ZIP downloads are not reported to `activityHook`; the hook is a record, not a gate |
| `publicUrl()` known limit (rules) | A bare `/media` URL without `?v=` stays cached after an in-place replace |
| Bulk select (pending) | Bulk ids travel in the modal GET query (URL length) |
| MEDIA-PICK-001 (pending) | Picker lists every image of a folder (no paging) |
| ADR-017 §5 «Share» | Share materialization is not built — nothing to review |

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | Every folder parent walk is bounded by `Folder::MAX_CHAIN` (50) and fails closed beyond it; `FolderService::add()`/`move()` refuse deeper trees (question 2) — DMS-DEPTH-001, [`documents.md`](../../topics/documents.md). |
| 2 | Moving a document or folder out of a sealed area needs ADMIN or SUPER_USER — DMS-SEAL-MOVE-001, [`documents.md`](../../topics/documents.md). |
| 3 | A member's ZIP skips inactive documents and folders; the backend ZIP is unchanged (question 3, 8) — DMS-ZIP-INACTIVE-001, [`documents.md`](../../topics/documents.md). |
| 4 | A request in flight can no longer write a revoked DMS ACL back into APCu at shutdown — CACHE-FLUSH-001 (SEC-ACL-FLUSH-001), [`cache.md`](../../topics/cache.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/04-upload-dms-files.md`, area code `DMS`
(IDs `EXT-DMS-01`, `EXT-DMS-02`, …), in exactly this format:

```markdown
# Findings — 04 upload-dms-files

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-DMS-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-DMS-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide: see [`README.md`](README.md#findings-files). Answer every question of section 4
either as a finding, a challenge, or a line under «Checked and fine».
