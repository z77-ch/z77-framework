# Findings — 06 caching

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: static inspection of package 06. The working tree also contained concurrent edits in routing, session and authentication code. The cache primitives and policy cited below matched the reviewed commit. No harness or live request was run.

## Findings

### EXT-CACHE-01 — A stale ACL entry can be read and carried into the new cache generation

- **Severity:** high
- **Location:** `packages/kernel/core/src/Libraries/Cache/DataCache.php:118`, `:153`, `:198`; `packages/module-dms/src/Services/AclService.php:76`, `:283`.
- **What is wrong:** CACHE-FLUSH-001 fences the deferred writer. DataCache still reads entries from unversioned keys. Invalidation publishes the new generation before deleting the old entries. An overlapping flush can also briefly publish a stale value before its compensating delete. A request with the new generation can read an old index into its local tier and publish a right derived from it under a different key.
- **Attack / failure scenario:** At an ACE revocation, a new request obtains the new generation while a stale ACE index remains readable. It computes a right from that index. If that derived value is flushed after the wipe's key enumeration, it can persist until the next invalidation or expiry. The old index itself need not survive the wipe for this to happen.
- **Suggested fix:** Bind cached values and their lookups to the generation. Retire the namespace on invalidation and make cross-generation reads miss. Avoid unqualified cleanup that can delete another request's replacement value.
- **Confidence:** certain for the unversioned read, likely for durable stale rights under concurrent requests

### EXT-CACHE-02 — Concurrent or failed stamp writes can hide a cross-process invalidation

- **Severity:** high
- **Location:** `packages/kernel/core/src/Libraries/Cache/DataCache.php:287`, `:309`; `packages/kernel/persistence/src/File/FileEntityManager.php:120`.
- **What is wrong:** The claimed strictly monotonic stamp is a read/compute/touch sequence without a common lock. Two invalidators can choose the same timestamp. A touch failure is suppressed and unreported. The data write can succeed in both cases.
- **Attack / failure scenario:** A web pool observes the first of two same-value stamp updates and reloads state after that change. If a later ACL revocation in another pool publishes the same stamp, the web pool can keep the intermediate rights. An unwritable stamp likewise leaves another pool with previously cached authorization until a successful invalidation or eviction.
- **Suggested fix:** Publish a unique or locked monotonic version per committed invalidation. Report publication failure and ensure the authorization path can fall back to fresh reads when the cross-process signal is unhealthy.
- **Confidence:** certain for the update and failure paths, conditional on cross-process access and timing or storage failure

### EXT-CACHE-03 — An in-flight page render can repopulate the cache after invalidation

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Libraries/Cache/PageCache.php:119`, `:228`; `packages/kernel/core/src/Routing/Dispatcher.php:325`, `:393`; `packages/kernel/persistence/src/File/FileEntityManager.php:120`.
- **What is wrong:** The disk cache has no generation check from the MISS decision to the final rename. A complete old render can be written after the cache clear for a content, navigation or metadata mutation. Atomic rename protects against partial reads, while the invalidation ordering remains independent.
- **Attack / failure scenario:** A page render sees content that is then unpublished. The write clears the cache, but the earlier request finishes afterward and stores the old page with a new full TTL.
- **Suggested fix:** Capture a page-cache generation before sourcing a cacheable render and publish only into that generation. Advance it as part of invalidation, so readers cannot discover an older generation's late writes.
- **Confidence:** certain for the ordering gap

### EXT-CACHE-04 — Page ETags can identify different HTML as equivalent

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Libraries/Cache/PageCache.php:49`, `:84`, `:141`; `packages/kernel/core/src/Routing/PageCachePolicy.php:109`; `packages/kernel/core/src/Http/Response/Etag.php:30`.
- **What is wrong:** The server emits a strong ETag from the cache file's integer mtime. Different renders written in the same second can have the same tag. The cache read also obtains mtime and body separately, so a concurrent replacement can pair a body with another file's validator.
- **Attack / failure scenario:** A page changes and is regenerated in the same clock second. A client revalidating the previous body can receive 304 and retain it even though the current cached body has changed.
- **Suggested fix:** Store a representation hash with the cached entry and use a read that binds the validator to the same file generation as the body. Keep Last-Modified as separate metadata if needed.
- **Confidence:** certain. [RFC 9110, entity tags](https://www.rfc-editor.org/rfc/rfc9110.html#section-8.8.3)

### EXT-CACHE-05 — A cache-enabled project form can persist a session CSRF token

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Controller/AbstractBaseController.php:211`; `packages/module-frontend/res/view/templates/partials/publicForm.tpl.php:46`; `packages/module-frontend/res/view/templates/partials/sections/form.tpl.php:31`; `packages/kernel/core/src/Routing/PageCachePolicy.php:60`; `packages/module-frontend/src/App/Config/frontendConfig.inc.php:124`.
- **What is wrong:** The public-form partial writes the session token into the rendered body, but rendering a token does not itself mark the response as non-storable. The cookie-header fix affects HTTP caches and leaves the server-side disk-cache decision unchanged. The bundled contact route has an explicit bypass.
- **Attack / failure scenario:** A project mounts the reusable form partial on another frontend action that inherits the cache default. A MISS can store one session's token and pass it to later users, whose form submission may then fail because it belongs to a different session. This was not observed on the bundled contact route.
- **Suggested fix:** Make rendering a session-bound form declare a non-cacheable response at its normal integration point. Add a pre-lookup route policy for form actions so an old shared HIT cannot prevent the form from rendering.
- **Confidence:** certain for the data flow, conditional on the project mount

### EXT-CACHE-06 — Page-cache invalidation can follow filesystem links

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Libraries/Cache/PageCache.php:127`, `:228`, `:268`; `packages/kernel/core/src/Libraries/Cache/GeneratedPhpCache.php:91`.
- **What is wrong:** PageCache recursively descends every is_dir entry during a clear, including directory symlinks, and does not check the root or intermediate paths for containment. The generated PHP cache has explicit link checks during its own traversal. PageIdentity validates components on the normal read/write path, but does not guard recursive invalidation.
- **Attack / failure scenario:** A cache directory contains a link outside the cache root, through local access or an operational mistake. A routine cache invalidation can remove writable files in the linked directory. A writable cache tree can also allow a local party to alter replayed page HTML. Reachability depends on filesystem ownership, permissions and links.
- **Suggested fix:** Refuse linked cache roots and avoid following links in cache traversal. Verify containment and use explicit restrictive permissions, including for directories written by the Doctrine adapter.
- **Confidence:** certain for traversal behavior on platforms where is_dir follows links, conditional on filesystem layout

### EXT-CACHE-07 — Distinct cache inputs can map to the same key

- **Severity:** low
- **Location:** `packages/kernel/core/src/Libraries/Cache/DataCache.php:83`; `packages/kernel/core/src/Libraries/FileFinder.php:79`; `packages/kernel/core/src/Libraries/ConfigManager.php:28`, `:58`.
- **What is wrong:** The component sanitizer replaces every disallowed byte with an underscore. This is lossy. FileFinder and ConfigManager use structured resource and namespace names that may legitimately contain different characters that collapse to one cache identity.
- **Attack / failure scenario:** Two distinct project resource or configuration lookups with aliased components can return the first lookup's result. No stock external input path was established for selecting an arbitrary colliding configuration.
- **Suggested fix:** Hash a canonical tuple of the original typed components, keeping any human-readable diagnostic label separate from key identity.
- **Confidence:** certain for collisions, conditional for security impact

## Challenges to decisions

- **ADR-035, release-local authorization caches.** The documented current cron path shares the current release stamp. Another release with its own cache can still write the same shared data and advance only its own stamp. A rollback can likewise reopen a previously populated pool. Keep rendered pages and compiled code release-local, while invalidating cached shared-data rights through a shared data revision or explicitly fencing shared-data writes and warming on switch. This is separate from the same-stamp race in EXT-CACHE-02.
- **APCu trust boundary.** Prefixes isolate ordinary z77 lookups. PHP code that shares the same APCu instance can still enumerate or mutate its keys. The debug accessor can fetch values from all prefixes if called with detailed output enabled, although no stock web call site was identified. Module ACL maps, resolved paths and project configs may still be sensitive. Stock mail and database configs opt out of persistence. Process isolation is required for mutually untrusted PHP code.
- **Cache authorization at lookup.** The shared guest/member entry requires byte-identical HTML. Pending feedback and role bypass are evaluated ahead of HIT and 304. A controller's fixed NoStore prevents writing its new response, but cannot influence an existing earlier HIT or 304 because the controller does not run on that path. Session-dependent routes need a request-time bypass before cache lookup.
- **Private non-HTML and public media.** The private JSON/Fetch cache-policy gap with the backend assistant token is already recorded as EXT-KERNEL-04. Generic redirects also lack an explicit policy unless opted in, while PHP's limiter is host-configured. Long-lived public media copies remaining reusable after a visibility change were raised in package 04. On protected PHP delivery the document's ACL and active gate run before conditional handling.

## Checked and fine

- **Flash protection:** Pending feedback bypasses HIT and 304. The normal page renderer fixes responses with consumed feedback to NoStore, and the MISS store preserves a fixed mode. The bundled member pages and frontend contact form are configured outside the page cache.
- **Request dimensions:** Language is already reconciled when the policy constructs its key. Account-language overrides can alter that keyed language on modules that enable them. Slugs, populated query input, preview, Fetch and non-read methods bypass. Empty parsed queries can still carry raw URI syntax. The inspected stock public raw URI consumers are the preview bar and editor overlay, both on bypass paths. Absolute URL generation uses the canonical base. Arbitrary project-produced session or raw-request HTML still requires an explicit bypass.
- **HTTP session and conditional order:** A queued Set-Cookie downgrades HTML cache responses to private, while PHP may also emit its configured Pragma and Expires. Wildcard If-None-Match and HEAD run after the ordinary cacheable-request checks. The remaining validator issue is EXT-CACHE-04.
- **ACL ordinary lifecycle:** DMS folder, document and ACE entities are file-backed and marked to invalidate. FileEntityManager clears the caller's local cache tiers on ordinary writes. Backend stamp checks and per-request member projection normally change the next request's effective principal. Same-request identity objects may remain snapshots, and direct file writes or uncoordinated project storage changes bypass normal invalidation. The backend account-store failure case is recorded in package 01.
- **Runtime location and names:** The documented install uses public as the document root and var/cache outside it. PageIdentity rejects path separators and parent syntax for entry paths. GeneratedPhpCache only resolves registered directory names, with a separate existing CLI/OPcache limitation. The filesystem permissions and traversal conditions are covered in EXT-CACHE-06.
