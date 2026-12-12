# Findings — 02 API

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: package 02, static source inspection at the reviewed commit. No harness or live requests were run.

## Findings

### EXT-API-01 — Sign-in can issue a device after both revocation passes

- **Severity:** high
- **Location:** `packages/module-api/src/Services/ApiAppLogin.php:155`, `:171`; `packages/module-api/src/Services/ApiAppUsers.php:286`, `:328`; `packages/module-api/src/Services/ApiDevices.php:75`, `:101`.
- **What is wrong:** Verification consumes the code, reads an active app user and later writes a device. Neither that sequence nor the lifecycle transitions share an authentication generation or a common lock. Reactivation's second revocation catches already-issued devices only. Code issuance similarly uses a previously read app user and can overlap an e-mail change's code invalidation.
- **Attack / failure scenario:** A verification already past its active-user check can finish after the account has been deactivated and reactivated. Its new device row was absent from both revocation passes and resolves against the now-active app user. A concurrent e-mail change can likewise leave a request based on the old address issuing a code after the old codes were spent.
- **Suggested fix:** Bind codes and devices to a durable app-user authentication generation. Validate the generation when issuing a device and on every resolution. Advance the generation for account deactivation and invalidate pending codes on e-mail change while preserving existing devices as ADR-058 specifies.
- **Confidence:** certain for the stale verification path, likely for the stale e-mail issuance path

### EXT-API-02 — A queued capture can be attributed to a different app user

- **Severity:** high
- **Location:** `packages/module-api/res/assets/js/app.js:201`, `:230`, `:259`; `packages/module-receipt/src/Api/ReceiptsService.php:51`, `:78`; `docs/topics/api.md:341`.
- **What is wrong:** The queue uses an in-memory app-user ID to select entries. The send contains the capture and its idempotency key without the expected app-user ID. The server attributes the capture exclusively to the principal behind the cookie attached to the send.
- **Attack / failure scenario:** The browser switches accounts in another tab while a queue flush is in progress. A submission from the old queue can reach the server with the new account's cookie and be accepted and attributed to the new account.
- **Suggested fix:** Carry the queue entry's expected app-user ID to the server and check it against the authenticated principal before idempotency or capture. Treat the ID as a precondition, with the principal remaining the authority. Keep a mismatched entry in its original queue.
- **Confidence:** certain for the missing server precondition, likely for the timing-dependent browser outcome

### EXT-API-03 — A diagnostic principal label is used as the idempotency namespace

- **Severity:** high
- **Location:** `packages/kernel/shared/src/Auth/ApiPrincipal.php:44`, `:98`; `packages/module-api/src/Ui/Controllers/Main/GatewayController.php:148`, `:210`; `packages/module-api/src/Services/IdempotencyStore.php:47`.
- **What is wrong:** Machine tenant and connection components and the device identifier are formatted for human-readable logging. Distinct principals can have the same string because the type and component boundaries are unencoded. The machine connection throttle also joins unconstrained components with a delimiter. The intended short key-reference grammar is documented, with no equivalent enforcement at this boundary.
- **Attack / failure scenario:** In a project whose resolver emits colliding labels and whose write service accepts both principals, a repeated key can return a different principal's result or produce a conflict. Ambiguous machine connection identifiers can also share a quota. The bundled receipt target independently rejects machines, so this result disclosure is conditional on a project service.
- **Suggested fix:** Encode a typed identity tuple with unambiguous component boundaries for both storage and throttle keys. Include a stable device generation if IDs can be recycled by operational restore. Keep the diagnostic label for logging.
- **Confidence:** certain for namespace collisions, conditional for cross-principal replay

### EXT-API-04 — Anonymous origin denials and sign-in throttles bypass the API log limit

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Services/ApiKeyGuard.php:177`, `:210`, `:303`; `packages/module-api/src/Ui/Controllers/Main/GatewayController.php:96`, `:205`; `packages/kernel/shared/src/Api/ApiLog.php:47`; `docs/topics/api.md:195`.
- **What is wrong:** The no-log path past the 401 quota works. Origin and app-header denials go straight to the 403 logger, and anonymous sign-in requests still reach the gateway logger when a downstream throttle rejects them. Rotation limits the retained history in normal operation but does not limit write volume.
- **Attack / failure scenario:** Repeated anonymous requests can keep producing log writes after their authentication or sign-in traffic ought to be bounded. Heavy churn can displace the diagnostic history the quota is meant to preserve.
- **Suggested fix:** Apply a shared logging budget to anonymous denials and throttled sign-in requests. Keep a bounded summary or sampled evidence after exhaustion.
- **Confidence:** certain

### EXT-API-05 — Idempotency cleanup can break serialization for the same key

- **Severity:** medium
- **Location:** `packages/module-api/src/Services/IdempotencyStore.php:47`, `:72`, `:84`, `:96`.
- **What is wrong:** The record file is the lock target, and cleanup can unlink it without acquiring a stable lock. On a filesystem that permits unlinking an open file, requests can then lock different file objects under the same logical key.
- **Attack / failure scenario:** A write is refreshing an expired idempotency entry while another request sweeps it. Overlapping retries can execute the service independently. The same lifetime problem exists when discarding an empty record after failure while another worker holds it open.
- **Suggested fix:** Lock a stable key or shard independently of the response file. Perform cleanup and response replacement through the same locking protocol and check write results.
- **Confidence:** certain on filesystems with open-file unlink semantics

### EXT-API-06 — A changed query can replay the previous write result

- **Severity:** medium
- **Location:** `packages/module-api/src/Ui/Controllers/Main/GatewayController.php:74`, `:243`; `packages/module-api/src/Services/IdempotencyStore.php:58`, `:107`.
- **What is wrong:** The fingerprint omits query parameters the service can read. It also omits the upload error, which the bundled receipt write does read, and uses partial JSON encoding. The stored result includes arbitrary service headers.
- **Attack / failure scenario:** A project write service uses a query parameter as a semantic input. A retry with a changed query and the same key can return the original result where the caller expects an input conflict. A project service that issues a credential-bearing response header could also leave that value in the response store.
- **Suggested fix:** Include semantic query and upload state in a reliably encoded fingerprint. Restrict response replay to safe headers or give services a way to opt out when their response carries a credential.
- **Confidence:** certain for the omissions and header persistence, conditional for project impact

### EXT-API-07 — A code can succeed although its spent marker failed to persist

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Auth/LoginCodeStore.php:121`, `:159`, `:175`, `:200`, `:291`.
- **What is wrong:** The correct-code branch returns the subject regardless of whether the tombstone rewrite succeeds. Subject invalidation likewise counts a record as spent without checking the rewrite. Cleanup happens after unlocking. The normal path serializes tries and consumption, but an early write failure can leave the old record intact.
- **Attack / failure scenario:** During a storage fault that preserves the live record, a waiting verifier may encounter that same record again after the successful response. Whether this can occur depends on the write failure and unlink result.
- **Suggested fix:** Return success only after durable invalidation. Report a storage failure to the lifecycle caller if it cannot invalidate pending codes. Use stable locking for deletion and refresh the expiration check after lock acquisition.
- **Confidence:** certain for the unchecked return values, conditional for replay

## Challenges to decisions

- **ADR-057, cookie and origin boundaries.** The host and port check ignores scheme by design. The mandatory app header and lack of CORS preflight support block ordinary foreign browser writes, and the shipped code rejects a different host or port in Origin. The origin comparison does not protect a cookie that a sibling host can plant through the parent domain and that the app later receives on a legitimate same-origin request. This is a conditional account-confusion risk for the device cookie and a request-confusion risk for the nonce. Consider a secure host-prefixed cookie, an explicit migration from the /api path, and an origin check that includes scheme. Same-origin script compromise also allows use of the device channel with the cookie attached, although HttpOnly prevents direct script access to the cookie. [MDN cookie scope and prefixes](https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Cookies)
- **Cross-origin POST door precedence.** A configured, guest, POST-only project action with both cross-origin declarations can select its cross-origin policy on a reserved stateless route. That is deliberate branch ordering. Keep any public project door off a route intended to require API credentials, or explicitly reject that combination at configuration time. The bundled gateway has no such declaration.
- **ADR-058, code-store availability and anti-oracle guarantees.** The main and dummy quotas are separate, but quota counting and insertion are separate operations, so concurrent writers may overshoot a cap. The per-address and network throttles limit admissions, with one persistent counter file per origin and window. Request status and nonce shape match for accepted e-mail inputs. Matching response shape is a stronger claim than matching timing: on early-finish servers there is no timing floor, and record paths, recipient lookup and deferred-job preparation differ. An address oracle was not measured.

## Checked and fine

- **Anonymous door:** Exact parsed slug arrays and POST are required by both guard and gateway. A path spelling accepted by normalization still resolves to the same allow-listed operation. HEAD and extra slugs do not extend the anonymous surface. With no tenant resolver, a supplied bearer sees the throttled 401 path, as fixed by API-GUARD-001.
- **Ordinary code lifecycle:** The nonce picks one record and the code hash binds to it. Wrong tries are counted under the lock. A normal successful tombstone prevents a waiting request from seeing a live record. A wrong try updates the file mtime without extending the stored expiry, and sweeping an old file cannot reset its try count. Subject records are gated by per-address hourly and daily limits, in addition to the network limit. Wrong, expired, spent and unusable-account verification leads to the same failure envelope. Invalid input and exhausted network quotas have separate validation and throttle envelopes.
- **Ordinary revocation:** A later request resolves the device and app user from the repository and recalculates the linked person's live scopes. Device blocking, an inactive app user, deletion of the linked person and a role reduction are visible on that path. A scope whose declaration disappeared is filtered out. The overlapping verification and reactivation case is EXT-API-01.
- **Service access:** The bundled device-person routes and receipt targets refuse machine principals. Devices cannot use a non-scoped service. Scoped routes use their method and slug declaration, with HEAD asking for GET access. The built-in anonymous login and verify results bypass idempotency, so their secret Set-Cookie values are not stored there.
- **Tenant and receipt boundaries:** Gateway tenant and connection come from the authenticated principal. The stateless gateway has no page-cache policy, and ApiResponder sends no-store, also on conditional responses. The receipt capture-key lookup refuses a result from another device, as fixed by RECEIPT-CAPTURE-KEY-001. The gateway's namespace issue is separate.
- **Administration:** The inspected service re-reads the actor's backend role, checks comparative rank and constrains new scopes to roles the actor and linked person can hold. The form keeps the stored state for disabled switches. Administrative device revocation checks the actor and the entity token. Self-service revocation uses the proven device identity. A rejected e-mail can leave the candidate entity changed in memory, but validation runs before persist/flush and the inspected HTTP path does not save that candidate afterward.
- **Kernel and shell:** Capability POST and stateless-read attributes do not displace the guard on an already-stateless reserved API route. The stateless branch returns before registering session services. The guest /app shell serves the app wrapper and configuration, while device identity and personal API data are resolved by authenticated calls.
