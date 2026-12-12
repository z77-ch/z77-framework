# Findings — 04 upload-dms-files

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: static inspection of package 04 at the named commit. The shared working tree had unrelated edits in the authentication area during review. No harness or live requests were run.

## Findings

### EXT-DMS-01 — Concurrent chunk uploads can consume the installation's free disk

- **Severity:** medium
- **Location:** `packages/module-dms/src/Services/ChunkedUploadService.php:154`, `:187`, `:240`; `packages/module-dms/src/App/Config/dmsConfig.inc.php:68`.
- **What is wrong:** Each begin compares one declared size against current free space, but creates an empty staging file. There is no reservation across uploads, aggregate staging budget, or free-space floor on append. The per-file limit is optional and cannot enforce an aggregate budget.
- **Attack / failure scenario:** A user with write rights in one folder opens several uploads while their staging files are empty. Concurrent subsequent appends can fill shared storage, starving other uploads, the persistence layer or background jobs. Some uploaded bytes remain on disk until cleanup.
- **Suggested fix:** Allocate a bounded staging budget per principal and per installation under a shared admission lock. Account for actual storage on append and release the reservation on completion, abort or expiry.
- **Confidence:** certain

### EXT-DMS-02 — Multipart upload passes a member ID to the backend ownership field

- **Severity:** medium
- **Location:** `packages/module-dms/src/Ui/DriveControllerTrait.php:448`; `packages/module-dms/src/Ui/MediaPickerTrait.php:127`; `packages/module-dms/src/Services/UploadService.php:139`; `packages/module-dms/src/Services/SaveService.php:172`; `packages/module-dms/src/Services/ChunkedUploadService.php:111`; `packages/module-dms/src/Services/AclService.php:201`.
- **What is wrong:** The Drive and picker share a multipart helper that passes the current identity's ID to a nullable integer argument. SaveService uses it as the default backend owner ID. The chunked path explicitly excludes non-backend identities.
- **Attack / failure scenario:** A project exposes the multipart Drive or picker upload to a member with folder write permission. A nonnumeric member ID can fail the call with a TypeError. A coercible member ID from a project identity source can instead be recorded as an unrelated backend user's owner ID, granting owner management rights. The built-in mounts are backend-only.
- **Suggested fix:** Apply the chunked path's realm-qualified owner derivation to both transports. Keep backend and member IDs in distinct fields if member ownership is later added.
- **Confidence:** certain for the unchecked argument, conditional for ID collision in a project mount

### EXT-DMS-03 — Member upload responses can reveal inactive documents

- **Severity:** medium
- **Location:** `packages/module-dms/src/Services/UploadService.php:154`, `:244`, `:291`; `packages/module-dms/src/Ui/DriveControllerTrait.php:466`; `packages/module-dms/src/Ui/ChunkedUploadTrait.php`.
- **What is wrong:** Duplicate and same-name conflict results depend on the existing document and its checksum but do not check its active state. Folder write covers the ordinary inherited ACL. Member byte delivery also imposes a separate active-state gate.
- **Attack / failure scenario:** In a project with the documented member chunk-upload mount, a folder writer can confirm that an inactive document exists under a guessed name and whether the submitted bytes match. Member ZIP and structural media delivery withhold that document.
- **Suggested fix:** Check member-visible state before disclosing the collision type. For a hidden collision, make the refusal indistinguishable across matching and differing contents. Keep the independent manage gate for overwrite.
- **Confidence:** certain for the response ordering, conditional on a member upload mount and an inactive document in a writable target

### EXT-DMS-04 — ZIP byte streaming can reopen a different blob generation after validation

- **Severity:** medium
- **Location:** `packages/module-dms/src/Services/ZipBundleService.php:708`, `:1211`, `:1309`; `packages/module-dms/src/Zip/ZipLayout.php:345`; `packages/module-dms/src/Services/SaveService.php:241`.
- **What is wrong:** A piece validates ACL, document checksum and file length, then streams by reopening the mutable blob path. Replacing a document reuses that path and publishes the blob and metadata in separate operations. The check does not pin the file object that the ZIP will emit.
- **Attack / failure scenario:** An in-place replacement overlaps a ZIP request. The range can include bytes from a different generation or fail after response headers are sent, even though the initial manifest check succeeded. In particular, checksum metadata can lag behind same-length replacement bytes. An ACL change after admission is also not observed while an already admitted piece is streamed.
- **Suggested fix:** Use immutable generation-specific blob names or pin already-open file handles tied to the checked generation. Fail before sending the response when a piece cannot be pinned.
- **Confidence:** certain for the check/open split, likely for concurrent generation mismatch

### EXT-DMS-05 — FileResponse handles HEAD differently from ZIP responses

- **Severity:** low
- **Location:** `packages/kernel/core/src/Http/Response/FileResponse.php:49`, `:81`, `:123`; `packages/kernel/core/src/Http/Response/ByteSourceResponse.php:38`, `:53`; `packages/module-dms/src/Ui/DocumentDeliveryTrait.php:27`.
- **What is wrong:** FileResponse reads raw request globals, parses Range regardless of method and enters the body-streaming path for HEAD. ByteSourceResponse ignores Range on HEAD and suppresses byte emission explicitly. Both use the same range and ETag helpers. Neither checks If-Range internally.
- **Attack / failure scenario:** A HEAD against the ordinary file endpoint can perform unnecessary file reads and, on a stack that passes the header through, choose 206 or 416 by its Range value. Whether the body is observable depends on the server. A resumed ordinary file download can also combine versions if a client expects If-Range semantics.
- **Suggested fix:** Pass request method and conditional headers through Request into a shared file-response policy. Skip byte I/O and ignore Range for HEAD. Honor If-Range wherever mutable resources support resumption.
- **Confidence:** certain for source behavior. [RFC 9110, Range and If-Range](https://www.rfc-editor.org/rfc/rfc9110.html#section-14.2)

### EXT-DMS-06 — The camt ZIP import bounds XML entries but scans all archive members

- **Severity:** low
- **Location:** `packages/kernel/shared/src/Payment/Camt/CamtArchive.php:32`, `:47`, `:56`, `:62`; `packages/module-debtor/src/Ui/BankImportControllerTrait.php:205`.
- **What is wrong:** The XML count limit applies after directories, non-XML members and metadata have been skipped. A capped upload can still contain many archive entries that must be enumerated. The per-entry read is capped, but the aggregate pre-check uses the declared member length and accumulates actual lengths afterward without a final aggregate check.
- **Attack / failure scenario:** A bank-import upload with many irrelevant entries costs processing unrelated to the allowed number of XML documents. An aggregate-size discrepancy would additionally depend on whether the underlying ZIP library accepts inconsistent entry metadata.
- **Suggested fix:** Bound the total number of archive members and enforce the remaining actual-byte budget on every extracted entry. Parse incrementally where the import contract allows it.
- **Confidence:** certain for the iteration bound, conditional for inconsistent ZIP metadata

## Challenges to decisions

- **ADR-017 public materialization and cache lifetime.** Public delivery promises one year of freshness and immutability even on a bare URL. Deactivation, narrowing to protected and deletion invalidate the local static copy, but a fresh browser or intermediary cache can still reuse the public response. Use short freshness or revalidation for documents expected to become private. A version parameter can help replacement visibility but cannot revoke copies already cached under the previous URL. [RFC 8246, immutable responses](https://www.rfc-editor.org/rfc/rfc8246.html#section-2)
- **ADR-017 management delivery.** The preview/download trait intentionally ignores active status. The shipped backend can inspect inactive files. A project member controller that mounts this management trait inherits the same behavior, even though member ZIP and the structural media route enforce an active chain. Keep member-facing delivery on a gate that also enforces active state.
- **LocalFiles input contract.** The project-file fallback accepts any readable named file under the lexical installation root and follows existing filesystem links. It tries direct disk paths before the DMS resolver, whose own path checks public delivery. No stock consumer of LocalFiles::path was identified in the current checkout. If a project exposes a stored-path setting, constrain its resolved file to an allowed real directory and media type before reading or displaying it.

## Checked and fine

- **Active types and classification:** The regular upload pipeline uses sniffed bytes, except for explicitly configured extra extensions, which become download-only files. The static copy needs a safe extension and eligible stored MIME, and the PHP path applies DeliveryPolicy to all variants. HTML/SVG are handled by the documented policy. The known server-handler and legacy-copy residuals remain deployment-dependent. The supplied poster goes through the image derivative encoder. UploadPolicy's MIME matching uses the sniff, with explicit extension matching as a separate policy choice.
- **Depth and seal:** The inspected effective mode, active and public path walks close on depth exhaustion. Folder add and move check depth, and move counts subtree height. Document and folder move call the shared seal-exit rule. Existing management visibility of legacy deep trees follows DMS-DEPTH-001.
- **Byte gates:** The structural endpoint checks public/active or ACL plus active before sending originals and variants. Backend management requires document read for either disposition. The current ZIP member gate checks active for each selected document and for pieces, while backend ZIP retains deliberate management behavior. Blob version pinning is covered above.
- **Names and paths:** ZIP entry names are reduced to safe leaves, de-duplicated and checked against device names. Upload names and folder slugs are separate from ID-based blob paths. Blob variant and extension have restricted alphabets, and WriteOnceStore rejects parent segments. The bank ZIP uses basenames as labels only. DeliveryPolicy strips controls before constructing Content-Disposition. A local link or a project handing a raw path to a file-reader remains a separate trust boundary.
- **Chunk integrity:** Manifest lookup is owner-bound. Append and finish recheck current folder write, and append verifies chunk index, measured length and digest. Finish checks completeness and size and uses the shared UploadService classification and overwrite authorization for the assembled input.
- **ZIP owner and metadata:** Bundle lookup checks ownership and expiry. HEAD, full responses and first ranges gate all entries, and later ranges gate the entries they touch, including central-directory metadata. The 304 check comes after the applicable gate. A rejected range emits no bytes. Opening a bundle groups inaccessible and missing documents as denied without naming them.
- **Other storage entries:** Creditor intake has a PDF byte cap and verifies signature and sniff before sealed storage. The logo path bounds input bytes and pixels before GD re-encodes. Receipt capture limits photo bytes and derives type from bytes before sealed module storage, with the shared image memory guard on derivatives. Vouchers check byte limits and sniffed allowed types before write-once storage. The camt XML reader disables network access and does not request entity substitution. The bank ZIP limits issue is covered above.
