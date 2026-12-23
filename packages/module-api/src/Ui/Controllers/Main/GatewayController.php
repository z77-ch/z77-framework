<?php

namespace Z77\Module\Api\Ui\Controllers\Main;

use Z77\Core\DI,
    Z77\Core\Http\Request,
    Z77\Core\Http\Response\ApiResponder,
    Z77\Core\Http\Response\ResponseInterface,
    Z77\Core\Services\ApiKeyGuard,
    Z77\Module\Api\Services\IdempotencyStore,
    Z77\Module\Api\Services\ServiceRegistry,
    Z77\Shared\Alert\ErrorAlarm,
    Z77\Shared\Api\ApiLog,
    Z77\Shared\Api\ApiRequest,
    Z77\Shared\Api\ApiResult,
    Z77\Shared\Api\ApiServiceInterface,
    Z77\Shared\Api\MediaApiServiceInterface,
    Z77\Shared\Api\ScopedApiServiceInterface,
    Z77\Shared\Auth\ApiPrincipal,
    Z77\Shared\Throttle\FileThrottle
;

/**
 * The one action behind the stateless `/api` reserved route. Parses version
 * and endpoint from the content slugs (`/api/v1/units` → `[v1, units]`),
 * rate-limits per principal, checks method and scope, dispatches to the
 * declared service, and maps the result onto the wire via ApiResponder — the
 * transport per api-envelope-v1, with the device channel of ADR-057.
 *
 * Deliberately NOT an AbstractBaseController: the base's run() resolves
 * MessageService (session-bound), which is unregistered on the stateless
 * path — by design (bootstrap.md). This controller implements the same
 * `run(): ResponseInterface` contract the Dispatcher expects, and nothing
 * session-shaped can sneak in.
 *
 * No `#[Fetch]`/`#[Page]` attributes anywhere here: API requests are
 * mode-agnostic (routing.md → Stateless reserved routes). Method policy is
 * enforced in-action because the envelope answers 405, not the attribute's 404:
 *
 *   - GET/HEAD: every service;
 *   - POST: only a {@see ScopedApiServiceInterface} that names a scope for it.
 *     Any POST that does not reach such a service answers 405, as every POST
 *     did before the device channel (v1 unchanged for machine clients);
 *   - anything else: 405.
 *
 * Access: a machine (bearer) principal passes as before — the service decides
 * by tenant. A device principal needs a scoped service and the named scope
 * (403 otherwise). A device POST needs an `Idempotency-Key` (400 otherwise);
 * a key is honoured for any principal ({@see IdempotencyStore}). A request that
 * names an app user (`X-Z77-App-User`, the app's queue) must come from it (409
 * `app_user_mismatch` otherwise, before idempotency and dispatch).
 *
 * A HEADER-LESS device read (an `<img>` of the app, no `X-Z77-App`; the guard let it pass,
 * ADR-057 addendum 2026-12-23) is served only when the endpoint's service is a
 * {@see MediaApiServiceInterface} whose servesMedia() names the path, and only when the service
 * answers with a picture ({@see ApiResult::image()}). Checked FIRST, before version, throttle and
 * endpoint lookup: every other header-less request gets the guard's own 403
 * ({@see ApiKeyGuard::refuseHeaderless()}) exactly as before — no 404 tells a prober which
 * endpoint exists. Past the opt-in, scope, rate limit, log line and principal are a device GET's.
 * A picture is never the answer to a POST (500 `internal`, the service is wrong).
 */
final class GatewayController
{
    private const VERSION = 'v1';

    public function __construct(private readonly string $actionMethod)
    {
    }

    public function run(): ResponseInterface
    {
        $actionMethod = $this->actionMethod;
        return $this->$actionMethod();
    }

    protected function handleAction(): ResponseInterface
    {
        $started = microtime(true);
        $request = DI::getRequest();
        /** @var ApiKeyGuard $guard */
        $guard     = DI::getInstance()->get('ApiKeyGuard');
        $principal = $guard->getPrincipal();
        $slugs     = $request->getSlugs();
        $method    = $request->getMethod();
        $isPost    = $method === 'post';

        $apiRequest = new ApiRequest(
            $principal?->tenantId ?? '',
            array_slice($slugs, 2),
            $request->getQueryParameters(),
            $request->getIfNoneMatch(),
            $principal?->keyRef,
            method: $method,
            body: $isPost ? self::body($request) : [],
            files: $isPost ? $request->getAllUploadedFiles() : [],
            principal: $principal,
            idempotencyKey: $isPost ? $request->getIdempotencyKey() : null,
            headerless: $guard->isHeaderless(),
        );

        $result = $this->route($method, $slugs, $apiRequest, $request);
        if ($result === null) {
            // A header-less read this gateway does not serve: the guard's answer, its budget and
            // its log line — the same as before the read exception existed (no second line here).
            return $guard->refuseHeaderless();
        }
        $response = ApiResponder::respond($apiRequest, $result);

        if ($request->isHead()) {
            $response->omitBody();
        }

        // Log the full principal (`8`, `8:widget-a`, `device:3`) — with two keys on
        // one tenant, WHICH one called is exactly the question a rotation asks.
        // An anonymous 429 (the gateway's or the sign-in's own limit) writes nothing: past
        // its budget an anonymous flood must stop reaching the disk (API-LOG-ANON-001).
        if ($principal !== null || $response->getStatus() !== 429) {
            ApiLog::line($principal?->label(), $response->getStatus(), (microtime(true) - $started) * 1000);
        }

        return $response;
    }

    /**
     * @param list<string> $slugs
     * @return ApiResult|null null = a header-less read that is not served (the caller answers
     *                        with the guard's refusal); the result otherwise
     */
    private function route(string $method, array $slugs, ApiRequest $apiRequest, Request $request): ?ApiResult
    {
        $media = null;
        if ($apiRequest->headerless) {
            $media = $this->mediaService($method, $slugs, $apiRequest);
            if ($media === null) {
                return null;
            }
        }

        if (!in_array($method, ['get', 'head', 'post'], true)) {
            return self::methodNotAllowed();
        }
        $isPost = $method === 'post';

        if (($slugs[0] ?? '') !== self::VERSION) {
            return $isPost
                ? self::methodNotAllowed()
                : ApiResult::error('unknown_version', 404, 'Unknown API version.');
        }

        $throttled = $this->throttle($apiRequest->principal, $request);
        if ($throttled !== null) {
            return $throttled;
        }

        // A queued capture names the app user it was captured by (`X-Z77-App-User`): sent under
        // another sign-in it is refused before anything judges or stores it — the client keeps it
        // as «foreign» (API-QUEUE-OWNER-001). A precondition only; the principal stays the authority.
        $expected = $request->getExpectedAppUser();
        if ($expected !== null && $apiRequest->principal !== null && $expected !== (string) $apiRequest->principal->appUserId) {
            return ApiResult::error('app_user_mismatch', 409, 'This request was captured under another app user.');
        }

        $endpoint = $slugs[1] ?? '';
        $service  = $media ?? ($endpoint === ''
            ? null
            : (new ServiceRegistry(DI::getModuleManager()))->resolve($endpoint));
        if ($service === null) {
            return $isPost
                ? self::methodNotAllowed()
                : ApiResult::error('unknown_endpoint', 404, 'Unknown endpoint.');
        }

        $denied = $this->access($service, $method, $endpoint, $apiRequest);
        if ($denied !== null) {
            // A header-less read gets a picture or the guard's refusal, nothing else — also when
            // the device lacks the scope (ADR-057 addendum 2026-12-23; reported by a client project).
            return $apiRequest->headerless ? null : $denied;
        }

        try {
            if (!$isPost) {
                $result = $service->handle($apiRequest);
                // Header-less: a picture or the guard's refusal — never JSON, an error included.
                return $apiRequest->headerless && !$result->isFile() ? null : $result;
            }

            // A picture answers a read only. Checked inside the store's callable too: a 500 is
            // never kept, so a resend does not replay an empty payload in its place.
            $handle = static function () use ($service, $apiRequest, $endpoint): ApiResult {
                $result = $service->handle($apiRequest);
                if (!$result->isFile()) {
                    return $result;
                }
                error_log("api: service for '{$endpoint}' answered a POST with a picture — ApiResult::image() is for GET/HEAD only.");
                return ApiResult::error('internal', 500, 'Internal error.');
            };

            if ($apiRequest->principal === null) {
                return $handle();
            }

            $key = $apiRequest->idempotencyKey;
            if ($key === null) {
                return $apiRequest->device() !== null
                    ? ApiResult::error('bad_request', 400, 'Idempotency-Key header required.')
                    : $handle();
            }
            if (preg_match(IdempotencyStore::KEY_PATTERN, $key) !== 1) {
                return ApiResult::error('bad_request', 400, 'Malformed Idempotency-Key header.');
            }

            return (new IdempotencyStore(self::varLib() . '/api/idempotency'))->run(
                self::idempotencyScope($apiRequest->principal),
                $key,
                self::fingerprint($endpoint, $apiRequest),
                $handle
            );
        } catch (\Throwable $e) {
            // The envelope never leaks internals; the real error goes to the
            // PHP error log for the operator.
            error_log("api: service for '{$endpoint}' failed: " . $e->getMessage());
            ErrorAlarm::raise($e); // caught here, so the kernel's exception handler never sees it
            return $apiRequest->headerless ? null : ApiResult::error('internal', 500, 'Internal error.');
        }
    }

    /**
     * The service that may answer this header-less read, or null (the guard's refusal follows).
     * Only a GET/HEAD of a device (the guard admits nothing else — asked again, second lock) to
     * this version, whose endpoint resolves to a {@see MediaApiServiceInterface} that serves the
     * path. A misdeclared endpoint (the registry or servesMedia() throws) is refused too, not turned into a 500
     * that would tell the prober the endpoint is configured.
     *
     * @param list<string> $slugs
     */
    private function mediaService(string $method, array $slugs, ApiRequest $apiRequest): ?MediaApiServiceInterface
    {
        if (!in_array($method, ['get', 'head'], true) || $apiRequest->device() === null
            || ($slugs[0] ?? '') !== self::VERSION || ($slugs[1] ?? '') === '') {
            return null;
        }
        try {
            $service = (new ServiceRegistry(DI::getModuleManager()))->resolve($slugs[1]);

            return $service instanceof MediaApiServiceInterface && $service->servesMedia($apiRequest->slugs)
                ? $service
                : null;
        } catch (\Throwable $e) {
            error_log("api: endpoint '{$slugs[1]}' failed to answer servesMedia() for a header-less read: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Method and scope (ADR-057). null = may proceed; the error result otherwise.
     * The anonymous principal exists only on the sign-in calls (`devices/login`,
     * `devices/verify`, ADR-058) — the guard lets nothing else through without a
     * credential; the check here is the second lock.
     */
    private function access(ApiServiceInterface $service, string $method, string $endpoint, ApiRequest $apiRequest): ?ApiResult
    {
        $asked = $method === 'head' ? 'get' : $method;
        $scope = $service instanceof ScopedApiServiceInterface
            ? $service->scopeFor($asked, $apiRequest->slugs)
            : null;

        if ($service instanceof ScopedApiServiceInterface ? $scope === null : $asked !== 'get') {
            return self::methodNotAllowed();
        }

        $principal = $apiRequest->principal;
        if ($principal === null) {
            return $asked === 'post' && ApiKeyGuard::isAnonymousPath(array_merge([self::VERSION, $endpoint], $apiRequest->slugs))
                ? null
                : ApiResult::error('unauthorized', 401, 'Missing credential.');
        }

        if (!$principal->isDevice()) {
            return null; // machine channel: today's rule, the service decides by tenant
        }
        if ($scope === null) {
            return ApiResult::error('forbidden', 403, 'This endpoint is not open to devices.');
        }
        if ($scope !== ScopedApiServiceInterface::NO_SCOPE && !$principal->hasScope($scope)) {
            return ApiResult::error('forbidden', 403, 'This device lacks the scope for this endpoint.');
        }
        return null;
    }

    /**
     * null while the caller stays under its hourly limit; the 429 result past
     * it. Counted per CONNECTION when the resolver names one (`keyRef`) — a
     * chatty connection must not eat a sibling's quota — else per tenant; a
     * device per device, the anonymous sign-in calls per source /64.
     */
    private function throttle(?ApiPrincipal $principal, Request $request): ?ApiResult
    {
        $limit = (int) (DI::getModuleManager()->getModuleConfig('api')?->get('rateLimitPerHour', 600) ?? 600);

        $counterKey = match (true) {
            $principal === null          => 'anon:' . (FileThrottle::normalizeIp((string) ($request->getClientIp() ?? '')) ?? '-'),
            $principal->isDevice()       => 'device:' . $principal->deviceId,
            // A typed tuple, not `tenant:ref` — the parts are the project's and may hold `:` (API-IDEM-NAMESPACE-001).
            $principal->keyRef !== null  => 'key:' . json_encode([$principal->tenantId, $principal->keyRef], JSON_THROW_ON_ERROR),
            default                      => 'tenant:' . $principal->tenantId,
        };

        $throttle = new FileThrottle(self::varLib() . '/throttle/api');
        if ($throttle->allow($counterKey, $limit, 3600)) {
            return null;
        }

        return ApiResult::error(
            'throttled',
            429,
            'Rate limit exceeded.',
            $throttle->retryAfter(3600)
        );
    }

    /**
     * POST body: the form fields (multipart / urlencoded — PHP fills them), else
     * the decoded JSON body. A multipart upload carries its fields as form fields.
     *
     * @return array<string,mixed>
     */
    private static function body(Request $request): array
    {
        $fields = $request->getPostParameters();
        return $fields !== [] ? $fields : $request->getJsonBody();
    }

    /**
     * Whose idempotency keys these are: the typed tuple (machine or device, tenant, connection,
     * device) — never `label()`, whose `tenant:ref` / `device:3` two different principals can
     * share (API-IDEM-NAMESPACE-001). The label stays the log's.
     */
    private static function idempotencyScope(ApiPrincipal $principal): string
    {
        return json_encode(
            [$principal->isDevice() ? 'd' : 'm', $principal->tenantId, $principal->keyRef, $principal->deviceId],
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * What makes two sends "the same request" (ADR-057 §8): method, path, query, body, and each
     * file's name, size, hash and upload status. serialize(), not a partial JSON — every value
     * counts, none is dropped silently (API-IDEM-FINGERPRINT-001).
     */
    private static function fingerprint(string $endpoint, ApiRequest $apiRequest): string
    {
        $files = [];
        foreach ($apiRequest->files as $field => $list) {
            foreach ($list as $file) {
                $files[$field][] = [$file->originalName, $file->size, $file->sha256(), $file->error];
            }
        }

        return hash('sha256', serialize(
            [$apiRequest->method, $endpoint, $apiRequest->slugs, $apiRequest->params, $apiRequest->body, $files]
        ));
    }

    private static function methodNotAllowed(): ApiResult
    {
        return ApiResult::error('method_not_allowed', 405, 'Method not supported on this endpoint.');
    }

    private static function varLib(): string
    {
        return rtrim(str_replace('\\', '/', ABS_BASE_PATH), '/') . '/var/lib';
    }
}
