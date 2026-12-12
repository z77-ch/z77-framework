<?php

/**
 * The REAL `Request` for a bare built-in-server router that runs no Bootstrap (2026-12-12,
 * FILE-RESPONSE-HEAD-001): a file answer reads the request through `DI::getRequest()` (Rule 4),
 * so such a router registers one. Built without its constructor, which needs the module manager
 * and the routing; only the method is set — what a file answer asks (`isHead()`, `getRange()`,
 * `getIfRange()`, `getIfNoneMatch()`) is the production code reading this request's headers.
 * Harness support only.
 */
final class BareRequest
{
    public static function register(): void
    {
        $request = (new ReflectionClass(\Z77\Core\Http\Request::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(\Z77\Core\Http\Request::class, 'method'))->setValue($request, strtolower((string) ($_SERVER['REQUEST_METHOD'] ?? 'get')));
        \Z77\Core\DI::getInstance()->set('Request', static fn () => $request, true);
    }
}
