# Findings — 03 kernel-request-response

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Scope: package 03, static source review. No test harness or HTTP reproduction was run.

## Findings

### EXT-KERNEL-01 — The dialog fallback redirects using decoded request text

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Controller/AbstractBaseController.php:98`, `:123`; `packages/kernel/core/src/Http/Request.php:523`, `:606`; `packages/kernel/core/src/Http/Response/RedirectResponse.php:37`; `docs/topics/security.md:340`.
- **What is wrong:** Routing removes empty path segments and uses cleaned route names. The dialog fallback instead keeps the decoded request path up to the last separator and appends the list action. Checking the last action name does not establish that the resulting Location is local or a valid encoded URL. This caller falls outside the existing LocalPath fixes.
- **Attack / failure scenario:** If a web server delivers an ambiguous request target to PHP and the request resolves to a dialog action, the fallback may return a network-relative or malformed Location from a path that the router treated as local. Normalization or rejection by the front server and access to a dialog route determine reachability.
- **Suggested fix:** Build the redirect from the resolved route and language, re-encode its segments, and validate the final local path before sending it.
- **Confidence:** certain for the unchecked sink, conditional for cross-origin navigation on a deployed stack

### EXT-KERNEL-02 — Path decoding can change routing boundaries before parsing

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Http/Request.php:62`, `:134`, `:176`, `:523`, `:594`, `:606`, `:991`.
- **What is wrong:** The request target is decoded before its path and query are separated, and the parser prepends an authority built from Host. Encoded path separators become structural separators. Encoded query and fragment delimiters can end the parsed path even though PHP's query parameters still come from the original request. Reserved routes and slug-accepting aliases can receive dot segments before the convention branch checks for dots. Base-path stripping also matches a textual prefix without requiring a segment boundary.
- **Attack / failure scenario:** A proxy and the framework can disagree about which resource the same request names. A deployment relying on path restrictions at the front layer can apply a rule to a different path than the one the application dispatches. An invalid Host that makes parse_url return false can instead raise a type error. The specific route impact depends on the front server and the destination's own validation.
- **Suggested fix:** Parse the origin-form request target independently of Host. Separate the query and segment boundaries before decoding. Reject ambiguous structural characters at the routing boundary, give slug consumers an explicit dot-segment policy, and remove only a complete base-path segment prefix.
- **Confidence:** certain for the parser behavior, conditional for a front-layer policy bypass. [RFC 3986, reserved characters and percent encoding](https://www.rfc-editor.org/rfc/rfc3986.html#section-2.2)

### EXT-KERNEL-03 — Controller construction precedes method, CSRF and access checks

- **Severity:** medium
- **Location:** `packages/kernel/core/src/Routing/Dispatcher.php:49`, `:55`, `:237`; `packages/kernel/core/src/Controller/ControllerHandler.php:52`, `:99`.
- **What is wrong:** The dispatcher instantiates the resolved controller before checking method constraints or the request guard. Class resolution verifies existence and canonicalizes the name, but does not require an instantiable class or enforce a controller entry-point contract. The shipped base constructor only keeps the action name. CE overrides can supply other constructors.
- **Attack / failure scenario:** A project adds work with side effects to a protected controller constructor. That work can run for an unauthenticated request or a method the action would reject. A matching abstract or incompatible project controller can instead fail during dispatch before the ordinary refusal.
- **Suggested fix:** Use class and method metadata to validate the route and enforce its guard before constructing the controller. Validate instantiability and the controller contract without excluding the intentionally independent API gateway.
- **Confidence:** certain for execution order, conditional for effects in a project override

### EXT-KERNEL-04 — Sensitive JSON has no response-level cache policy

- **Severity:** medium
- **Location:** `packages/module-backend/src/Ui/Controllers/System/AssistantController.php:34`; `packages/kernel/core/src/Controller/AbstractBaseController.php:372`; `packages/kernel/core/src/Http/Response/JsonResponse.php:62`; `packages/kernel/core/src/Http/Response/FetchResponse.php:105`; `packages/kernel/core/src/Session/SessionManager.php:59`.
- **What is wrong:** The backend assistant's GET JSON includes the current session CSRF token. Its response helper supplies no Cache-Control. FetchResponse likewise has no response-level cache policy and may carry personal fragments. Stateful responses can receive cache headers from PHP's session cache limiter, which the framework does not set explicitly.
- **Attack / failure scenario:** Where the session limiter is disabled or supplies a cacheable policy and the front cache admits authenticated GET responses, a private JSON result can be stored beyond its intended request. This is configuration-dependent. A shared-cache leak was not observed.
- **Suggested fix:** Explicitly mark private JSON and Fetch responses no-store, with a deliberate policy for public stateless endpoints. Fence the assistant response specifically because it carries a synchronizer token.
- **Confidence:** certain for the missing policy, conditional for cache exposure

### EXT-KERNEL-05 — A stateless page-mode warning can write HTML into an API response in DEBUG

- **Severity:** low
- **Location:** `packages/kernel/core/src/autoload/debug/php/Functions.php:116`, `:168`, `:190`, `:216`; `packages/kernel/core/src/Exception/ExceptionHandler.php:31`.
- **What is wrong:** The DEBUG exception callback recognizes stateless requests. The ordinary error callback and the DEBUG shutdown callback use Fetch mode as their only reason to suppress the HTML box. A stateless API client often has no Sec-Fetch-Mode, so the request remains in Page mode and a warning can emit an escaped HTML box with diagnostic details.
- **Attack / failure scenario:** With DEBUG enabled, a page-mode API request encounters a PHP warning. The box can expose a path or diagnostic message and corrupt the JSON envelope, possibly before status or content headers are sent.
- **Suggested fix:** Use the same stateless-or-fetch decision in all DEBUG callbacks. Log diagnostics without writing HTML to a stateless response.
- **Confidence:** certain for the handler branch, conditional on DEBUG and a warning

## Challenges to decisions

- **ADR-006 and the stateful CSRF contract.** A redeclared method loses the parent's method, mode and CSRF constraints if it omits their attributes. An unchanged inherited method keeps those attributes. A class-level Stateless mark also disappears on an unmarked subclass, unlike the parent walk for UrlLanguage. Consider explicit inheritance or an override diagnostic. The Fetch-wide token check covers POST only. A new unannotated page-mode write or non-POST Fetch write may have no token check, and a POST's multipart encoding does not close that gap. Require an explicit protection decision for every stateful write, independent of client-selected mode. The sampled bundled mutations already pair their Fetch declaration with POST or use a page token.
- **ADR-030 and deployment HTTPS.** The canonical base remains independent of Host. Routing nevertheless uses raw Host to parse a path whose origin is irrelevant to dispatch. Request and session-cookie HTTPS detection depend on PHP's HTTPS marker. With TLS terminated upstream and that marker unset, the session cookie lacks Secure. Document the required server integration and use a trusted scheme strategy where deployments need it.
- **Redirect policies.** Backend loginUrl is trusted module configuration. The fetch redirect handler checks for HTTP(S) and deliberately permits foreign HTTP(S) destinations. Keep project-supplied destination policy explicit at callers. For internal links and redirects, consistently use LocalPath or generate a target from a resolved route.

## Checked and fine

- **Action selection:** ROUTE-ACTION-001 rejects private, static and required-parameter methods, with public/protected and all-optional methods still routable. An inherited or trait method that matches the action convention is still exposed by design. The stock action constraint harness documents both permitted and refused forms.
- **Module boundary:** Controller names are formed inside a known module and a configured group, with names rendered through Naming. The positional four-segment branch does not require a default group, but still requires the supplied group to exist in groupDefaults. Stock contact has neither and cannot be reached that way. Trusted reserved routes and alias targets have their own explicit tuples.
- **CSRF mechanics:** The session token is retained across session-ID regeneration and identity changes. Empty tokens fail. An entity validation in a tokenless session generates a random parent token and compares its HMAC against the provided value. It therefore does not accept a predictable token from an empty session. Explicit Csrf covers non-read methods, including page posts. Global Fetch POST expects the app's header.
- **Redirects inspected:** The localized alias 301 and account-language redirect re-encode each path segment. The sticky-language target is a configured language. The frontend overlay and member tenant-switch targets use LocalPath. The listing and debtor helpers inspected constrain the path prefix and/or reconstruct an allow-listed query. access.origin stores routing metadata, and its backend login consumer constructs the destination path rather than accepting a destination string from the query.
- **Errors:** The normal diagnostic message and trace in the HTML handler and the DEBUG exception box are escaped. Production uncaught 500 output is generic once display_errors is disabled. Handled errors still echo the exception message with diagnostics disabled, such as the documented route 404 and method-constraint detail. Stock stateless handled errors use a no-store JSON envelope and a generic 500 message. The known early display_errors issue stays SEC-002.
- **Response map:** HTML and handled HTML errors use SecurityHeaders where that path sends headers. Redirect, the early 301, generic JSON/Fetch, NoContent and JSON errors do not receive that common set. Redirect adds no-store when opted into, and capability redirect and API error paths opt in. The 301 is a session-independent alias canonicalization. The generic JSON, Fetch, 204 and stateful error classes or branches do not set an explicit cache policy themselves. File/bytes delivery applies its own headers. DeliveryPolicy removes controls and quotes the fallback filename, escaping quote and backslash. Raw non-ASCII uses a legacy filename only, so consistent international filename rendering is not guaranteed without filename*. [RFC 6266, filename parameters](https://www.rfc-editor.org/rfc/rfc6266.html#section-4.3)
