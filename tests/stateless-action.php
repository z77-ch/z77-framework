<?php

/**
 * Stateless read harness (CLI) — STATELESS-GET-001, security.md «stateless reads».
 *
 * What is load-bearing here:
 *
 *   A. StatelessAction::applies(): #[Stateless] on a method or on its class marks the action
 *      (a missing method of a marked class too — its 404 sets no cookie either); a #[CrossOriginPost]
 *      method in a marked class takes the door's branch; on one method #[Stateless] with
 *      #[CrossOriginPost], #[Csrf] or a writing #[HttpMethod] throws; a role other than guest
 *      throws — a stateless branch has no login check.
 *   B. StatelessGuard: GET and HEAD pass, every other method is a 405 with Allow.
 *   C. Request: not stateless by default, stateless after enterStatelessAction().
 *   D. fetch() without a session: the same bytes as a stateful envelope without feedback —
 *      a frozen client on a foreign site reads it.
 *   E. The navigation of a stateless read is resolved without the SessionManager.
 *   G. CapabilityPostAction (#[CapabilityPost], security.md «capability POST»): a marked method
 *      takes the branch; on a class it throws; beside #[Csrf], #[CrossOriginPost], #[Stateless],
 *      #[HttpMethod], #[Fetch], #[Page] it throws; a role other than guest throws; inside a
 *      #[Stateless] class the marked method takes its own branch.
 *   H. CapabilityPostGuard: GET, HEAD, POST pass; any other method 405 with Allow: GET, HEAD, POST;
 *      no / two / a short / an empty token slug 404; a POST body other than a form 415; finish()
 *      puts no-store on a redirect.
 *   I. Request::enterCapabilityPost(): $_COOKIE, the Cookie header and the cookies in $_REQUEST
 *      are gone (DeviceCookie and getCookie() read nothing).
 *   J. The branch through the Dispatcher: inside the action no cookie, no session, no session
 *      service; Bootstrap's order (mark before the door, all before any session service).
 *   L. Dispatcher: the guard runs before the controller is constructed (DISPATCH-ORDER-001); a
 *      redeclared action that drops a parent or trait guard attribute throws, an unchanged inherited
 *      one passes; a class-level #[Stateless] covers an unmarked subclass (CSRF-REDECLARE-001).
 *   F. Fence (B5): the framework actions carrying #[Stateless] / #[CapabilityPost] are exactly the
 *      named ones — the newsletter's unsubscribe page and its POST.
 *
 * Not covered (needs a web server): html() through the real stack, and that no Set-Cookie and no
 * session file come out — tests/module-newsletter.php section H does that for both marks (the
 * unsubscribe page and POST, a probe action), the client project's harness for its widget.
 *
 * Run: php tests/stateless-action.php
 */

spl_autoload_register(static function (string $class): void {
    $map = [
        'Z77\\Core\\'        => __DIR__ . '/../packages/kernel/core/src/',
        'Z77\\Shared\\'      => __DIR__ . '/../packages/kernel/shared/src/',
        'Z77\\Persistence\\' => __DIR__ . '/../packages/kernel/persistence/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use Z77\Core\Config\Config;
use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\Controller\ControllerHandler;
use Z77\Core\DI;
use Z77\Core\Http\Request;
use Z77\Core\Http\RequestMode;
use Z77\Core\Http\Response\FetchResponse;
use Z77\Core\Http\Response\JsonResponse;
use Z77\Core\Http\Response\RedirectResponse;
use Z77\Core\Http\Response\ResponseInterface;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Routing\Dispatcher;
use Z77\Core\Services\CapabilityPostAction;
use Z77\Core\Services\CapabilityPostGuard;
use Z77\Core\Services\ModuleManager;
use Z77\Core\Services\NavigationService;
use Z77\Core\Services\StatelessAction;
use Z77\Core\Services\StatelessGuard;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\CrossOriginPost;
use Z77\Shared\Attributes\Csrf;
use Z77\Shared\Attributes\Fetch;
use Z77\Shared\Attributes\HttpMethod;
use Z77\Shared\Attributes\Page;
use Z77\Shared\Attributes\Stateless;
use Z77\Shared\Auth\DeviceCookie;

if (!defined('DEBUG')) {
    define('DEBUG', false);
}

$passed   = 0;
$failures = 0;
$check = function (string $label, bool $ok) use (&$passed, &$failures): void {
    echo $ok ? "  ok   {$label}\n" : "  FAIL {$label}\n";
    $ok ? $passed++ : $failures++;
};
$section = function (string $title): void {
    echo "\n{$title}\n";
};

$setPrivate = function (object $o, string $p, mixed $v): void {
    (new ReflectionProperty($o::class, $p))->setValue($o, $v);
};
$readPrivate = fn(object $o, string $p) => (new ReflectionProperty($o::class, $p))->getValue($o);

$requestWith = function (string $method) use ($setPrivate): Request {
    $r = (new ReflectionClass(Request::class))->newInstanceWithoutConstructor();
    $setPrivate($r, 'method', $method);
    $setPrivate($r, 'mode', RequestMode::Fetch);
    $setPrivate($r, 'module', 'frontend');
    $setPrivate($r, 'group', 'main');
    $setPrivate($r, 'controller', 'widget');
    $setPrivate($r, 'action', 'list');
    DI::getInstance(true)->set('Request', $r, true);
    return $r;
};

$modules = function (array $frontendConfig): ModuleManager {
    $mm = new class extends ModuleManager {
        public array $fake = [];
        public function __construct() {}
        public function getModuleConfig(string $moduleKey): ?Config
        {
            return isset($this->fake[$moduleKey]) ? new Config($this->fake[$moduleKey]) : null;
        }
    };
    $mm->fake = ['frontend' => $frontendConfig];
    return $mm;
};

// ── A. StatelessAction ──
$section('A. StatelessAction');

#[Stateless]
final class HarnessStatelessWidgetController
{
    public function listAction(): void {}

    #[CrossOriginPost]
    #[HttpMethod('POST')]
    public function enquiryAction(): void {}

    #[HttpMethod('POST')]
    public function writeAction(): void {}
}

final class HarnessMixedController
{
    #[Stateless]
    public function versionsAction(): void {}

    #[Stateless]
    #[HttpMethod('GET')]
    public function readAction(): void {}

    public function previewAction(): void {}

    #[Stateless]
    #[CrossOriginPost]
    #[HttpMethod('POST')]
    public function bothAction(): void {}

    #[Stateless]
    #[Csrf]
    public function csrfAction(): void {}
}

$applies = function (string $class, string $method, array $config = []) use ($modules): bool {
    $handler = new ControllerHandler($modules([]));
    foreach ([
        'currentModule'              => 'frontend',
        'currentGroup'               => 'main',
        'currentControllerClassName' => $class,
        'currentActionMethod'        => $method,
    ] as $p => $v) {
        (new ReflectionProperty(ControllerHandler::class, $p))->setValue($handler, $v);
    }
    return StatelessAction::applies($handler, $modules($config));
};
$throws = function (callable $fn): bool {
    try { $fn(); } catch (LogicException) { return true; }
    return false;
};

$check('A1 #[Stateless] on the class marks its action', $applies(HarnessStatelessWidgetController::class, 'listAction'));
$check('A2 … and a missing action of that class (its 404)', $applies(HarnessStatelessWidgetController::class, 'nopeAction'));
$check('A3 a #[CrossOriginPost] method in a marked class takes the door\'s branch', !$applies(HarnessStatelessWidgetController::class, 'enquiryAction'));
$check('A4 a writing #[HttpMethod] in a marked class throws', $throws(fn() => $applies(HarnessStatelessWidgetController::class, 'writeAction')));
$check('A5 #[Stateless] on a method marks it', $applies(HarnessMixedController::class, 'versionsAction'));
$check('A6 … with #[HttpMethod(GET)] too', $applies(HarnessMixedController::class, 'readAction'));
$check('A7 an unmarked method of an unmarked class → false', !$applies(HarnessMixedController::class, 'previewAction'));
$check('A8 #[Stateless] + #[CrossOriginPost] on one method throws', $throws(fn() => $applies(HarnessMixedController::class, 'bothAction')));
$check('A9 #[Stateless] + #[Csrf] throws', $throws(fn() => $applies(HarnessMixedController::class, 'csrfAction')));
$check('A10 the module requires a role (moduleRole admin) → throws',
    $throws(fn() => $applies(HarnessMixedController::class, 'versionsAction', ['moduleRole' => 'admin'])));
$check('A11 the controller requires a role → throws',
    $throws(fn() => $applies(HarnessMixedController::class, 'versionsAction',
        ['controllers' => ['main' => ['HarnessMixedController' => ['controllerRole' => 'member']]]])));
$check('A12 the action requires a role → throws',
    $throws(fn() => $applies(HarnessMixedController::class, 'versionsAction',
        ['controllers' => ['main' => ['HarnessMixedController' => ['actions' => ['versionsAction' => 'editor']]]]])));
$check('A13 a protected module whose action is opened to guest → true',
    $applies(HarnessMixedController::class, 'versionsAction',
        ['moduleRole' => 'admin', 'controllers' => ['main' => ['HarnessMixedController' => ['actions' => ['versionsAction' => 'guest']]]]]));

// ── B. StatelessGuard ──
$section('B. StatelessGuard');

$requestWith('get');
$check('B1 GET passes', (new StatelessGuard())->enforce() === null);
$requestWith('head');
$check('B2 HEAD passes', (new StatelessGuard())->enforce() === null);
$requestWith('post');
$answer = (new StatelessGuard())->enforce();
$check('B3 POST → 405', $answer instanceof JsonResponse && $answer->getStatus() === 405);
$check('B4 … with Allow: GET, HEAD', ($readPrivate($answer, 'headers')['Allow'] ?? '') === 'GET, HEAD');
$requestWith('options');
$check('B5 OPTIONS → 405', (new StatelessGuard())->enforce()?->getStatus() === 405);

// ── C. Request ──
$section('C. Request');

$r = $requestWith('get');
$setPrivate($r, 'statelessRoute', false);
$check('C1 not stateless by default', !$r->isStateless() && !$r->isStatelessAction());
$r->enterStatelessAction();
$check('C2 stateless after enterStatelessAction()', $r->isStateless() && $r->isStatelessAction());
$check('C3 … and not a cross-origin door', !$r->isCrossOriginPost());

// ── D. fetch() without a session ──
$section('D. fetch() without a session');

final class HarnessFetchController extends AbstractBaseController
{
    public function callFetch(): FetchResponse
    {
        return $this->fetch();
    }
}

// The body send() writes — the same build() and flags, without its header() calls (a CLI that
// already printed check lines cannot send headers, and their warnings would land in the buffer).
$bytes = function (FetchResponse $response): string {
    $build = new ReflectionMethod(FetchResponse::class, 'build');
    return json_encode($build->invoke($response), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
};
$sendSource = (string) file_get_contents(__DIR__ . '/../packages/kernel/core/src/Http/Response/FetchResponse.php');
$check('D0 send() writes exactly json_encode(build(), THROW | UNESCAPED_UNICODE)',
    str_contains($sendSource, 'echo json_encode($this->build(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);'));

$r = $requestWith('get');
$r->enterStatelessAction();
$controller = new HarnessFetchController('versionsAction');   // run() never called: no session services

$threw = false;
try {
    $stateless = $controller->callFetch();
} catch (Throwable $e) {
    $threw = true;
}
$check('D1 fetch() works without MessageService', !$threw);

$data     = ['widget' => 'w1', 'core' => '2.4.1', 'css' => '2.4.0'];
$check('D2 an empty envelope: the same bytes as a stateful one without feedback',
    $bytes($controller->callFetch()) === $bytes((new FetchResponse())->setFlashes([])->setMessages([])));
$check('D3 … with data (the /versions answer)',
    $bytes($controller->callFetch()->setData($data)) === $bytes((new FetchResponse())->setFlashes([])->setMessages([])->setData($data)));
$check('D4 … with an error status and a reason (the refusals)',
    $bytes($controller->callFetch()->setStatus('error')->setData(['reason' => 'unknown']))
        === $bytes((new FetchResponse())->setFlashes([])->setMessages([])->setStatus('error')->setData(['reason' => 'unknown'])));
$check('D5 … and the key order is status, flashes, messages, fields, data',
    array_keys(json_decode($bytes($controller->callFetch()->setData($data)), true)) === ['status', 'flashes', 'messages', 'fields', 'data']);

// ── E. navigation without the SessionManager ──
$section('E. Navigation without the SessionManager');

$requestWith('get');
$_GET = [];
$nav = new class extends NavigationService {
    public array $calls = [];
    public function __construct() {}
    public function resolveCurrent(string $module, string $group, string $controller, string $action, array $query = []): void
    {
        $this->calls[] = "{$module}/{$group}/{$controller}/{$action}";
    }
    public function resolveUiCurrent(?int $refId, array $memory = []): array
    {
        return $memory;
    }
};
DI::getInstance()->set('NavigationService', $nav, true);
// No 'SessionManager' registered: asking for it would throw.

$dispatcher = (new ReflectionClass(Dispatcher::class))->newInstanceWithoutConstructor();
$resolve    = new ReflectionMethod(Dispatcher::class, 'resolveNavigation');
$threw = false;
try {
    $resolve->invoke($dispatcher, false);
} catch (Throwable $e) {
    $threw = true;
}
$check('E1 resolveNavigation(refMemory: false) needs no SessionManager', !$threw);
$check('E2 … and still resolves the current entry', $nav->calls === ['frontend/main/widget/list']);

// ── G. CapabilityPostAction ──
$section('G. CapabilityPostAction (#[CapabilityPost])');

final class HarnessCapabilityController
{
    #[CapabilityPost]
    public function confirmAction(): void {}

    public function plainAction(): void {}

    #[CapabilityPost]
    #[Csrf]
    public function csrfAction(): void {}

    #[CapabilityPost]
    #[CrossOriginPost]
    public function doorAction(): void {}

    #[CapabilityPost]
    #[Stateless]
    public function statelessAction(): void {}

    #[CapabilityPost]
    #[HttpMethod('POST')]
    public function methodAction(): void {}

    #[CapabilityPost]
    #[HttpMethod('GET', 'HEAD', 'POST')]
    public function allMethodsAction(): void {}

    #[CapabilityPost]
    #[Fetch]
    public function fetchAction(): void {}

    #[CapabilityPost]
    #[Page]
    public function pageAction(): void {}
}

#[CapabilityPost]
final class HarnessCapabilityOnClassController
{
    public function confirmAction(): void {}
}

#[Stateless]
final class HarnessStatelessWithCapabilityController
{
    public function pageAction(): void {}

    #[CapabilityPost]
    public function confirmAction(): void {}
}

$handlerFor = function (string $class, string $method) use ($modules): ControllerHandler {
    $handler = new ControllerHandler($modules([]));
    foreach ([
        'currentModule'              => 'frontend',
        'currentGroup'               => 'main',
        'currentControllerClassName' => $class,
        'currentActionMethod'        => $method,
    ] as $p => $v) {
        (new ReflectionProperty(ControllerHandler::class, $p))->setValue($handler, $v);
    }
    return $handler;
};
$capability = fn(string $class, string $method, array $config = []): bool
    => CapabilityPostAction::applies($handlerFor($class, $method), $modules($config));

$check('G1 #[CapabilityPost] on a method marks it', $capability(HarnessCapabilityController::class, 'confirmAction'));
$check('G2 an unmarked method → false; a missing one → false (its 404)',
    !$capability(HarnessCapabilityController::class, 'plainAction') && !$capability(HarnessCapabilityController::class, 'nopeAction'));
$check('G3 on a CLASS it throws (one method, never a controller) — for every action of it, a missing one too',
    $throws(fn() => $capability(HarnessCapabilityOnClassController::class, 'confirmAction'))
    && $throws(fn() => $capability(HarnessCapabilityOnClassController::class, 'nopeAction')));
$check('G4 … with #[Csrf] throws', $throws(fn() => $capability(HarnessCapabilityController::class, 'csrfAction')));
$check('G5 … with #[CrossOriginPost] throws', $throws(fn() => $capability(HarnessCapabilityController::class, 'doorAction')));
$check('G6 … with #[Stateless] throws — from both readers',
    $throws(fn() => $capability(HarnessCapabilityController::class, 'statelessAction'))
    && $throws(fn() => $applies(HarnessCapabilityController::class, 'statelessAction')));
$check('G7 … with an #[HttpMethod] throws, also one naming exactly GET, HEAD, POST (the mark defines the methods)',
    $throws(fn() => $capability(HarnessCapabilityController::class, 'methodAction'))
    && $throws(fn() => $capability(HarnessCapabilityController::class, 'allMethodsAction')));
$check('G8 … with #[Fetch] or #[Page] throws (the branch serves both modes)',
    $throws(fn() => $capability(HarnessCapabilityController::class, 'fetchAction'))
    && $throws(fn() => $capability(HarnessCapabilityController::class, 'pageAction')));
$check('G9 a role other than guest throws (module, controller, action)',
    $throws(fn() => $capability(HarnessCapabilityController::class, 'confirmAction', ['moduleRole' => 'admin']))
    && $throws(fn() => $capability(HarnessCapabilityController::class, 'confirmAction',
        ['controllers' => ['main' => ['HarnessCapabilityController' => ['controllerRole' => 'member']]]]))
    && $throws(fn() => $capability(HarnessCapabilityController::class, 'confirmAction',
        ['controllers' => ['main' => ['HarnessCapabilityController' => ['actions' => ['confirmAction' => 'editor']]]]])));
$check('G10 a protected module whose action is opened to guest → true',
    $capability(HarnessCapabilityController::class, 'confirmAction',
        ['moduleRole' => 'admin', 'controllers' => ['main' => ['HarnessCapabilityController' => ['actions' => ['confirmAction' => 'guest']]]]]));
$check('G11 inside a #[Stateless] class the marked method takes the capability branch (StatelessAction false), its sibling stays stateless',
    $capability(HarnessStatelessWithCapabilityController::class, 'confirmAction')
    && !$applies(HarnessStatelessWithCapabilityController::class, 'confirmAction')
    && $applies(HarnessStatelessWithCapabilityController::class, 'pageAction')
    && !$capability(HarnessStatelessWithCapabilityController::class, 'pageAction'));
$check('G12 #[Stateless] alone still serves no POST: a writing #[HttpMethod] throws, POST on the guard is 405 (B3)',
    $throws(fn() => $applies(HarnessStatelessWidgetController::class, 'writeAction')));

// ── H. CapabilityPostGuard ──
$section('H. CapabilityPostGuard');

$token = str_repeat('a', CapabilityPostGuard::MIN_TOKEN_LENGTH);
$capRequest = function (string $method, array $slugs, string $contentType = '') use ($requestWith, $setPrivate): Request {
    $r = $requestWith($method);
    $setPrivate($r, 'slugs', $slugs);
    $_SERVER['CONTENT_TYPE'] = $contentType;
    return $r;
};
$guard  = new CapabilityPostGuard();
$status = fn(?object $answer): ?int => $answer instanceof JsonResponse ? $answer->getStatus() : null;
$reason = fn(?object $answer): string => $answer === null ? '' : (string) ($readPrivate($answer, 'data')['reason'] ?? '');
$headersOf = fn(?object $answer): array => $answer === null ? [] : $readPrivate($answer, 'headers');

$capRequest('get', [$token]);
$check('H1 GET with one token slug passes', $guard->enforce() === null);
$capRequest('head', [$token]);
$check('H2 HEAD passes', $guard->enforce() === null);
$capRequest('post', [$token], 'application/x-www-form-urlencoded; charset=UTF-8');
$check('H3 POST with a urlencoded body passes (parameters of the type allowed)', $guard->enforce() === null);
$capRequest('post', [$token], 'multipart/form-data; boundary=x');
$check('H4 POST with a multipart body passes', $guard->enforce() === null);
$methodsOk = true;
foreach (['put', 'delete', 'options', 'patch'] as $m) {
    $capRequest($m, [$token]);
    $answer = $guard->enforce();
    $methodsOk = $methodsOk && $status($answer) === 405 && $reason($answer) === 'method'
        && ($headersOf($answer)['Allow'] ?? '') === 'GET, HEAD, POST' && ($headersOf($answer)['Cache-Control'] ?? '') === 'no-store';
}
$check('H5 PUT, DELETE, OPTIONS, PATCH → 405 `method` with Allow: GET, HEAD, POST, no-store', $methodsOk);
$requestWith('post');
$check('H6 a plain #[Stateless] action still answers a POST with 405 (Allow: GET, HEAD)',
    ($a = (new StatelessGuard())->enforce()) instanceof JsonResponse && $a->getStatus() === 405 && ($readPrivate($a, 'headers')['Allow'] ?? '') === 'GET, HEAD');
$slugCases = [
    'no slug'              => [],
    'two slugs'            => [$token, $token],
    'a short slug (31)'    => [substr($token, 1)],
    'an empty slug'        => [''],
];
$slugOk = [];
foreach ($slugCases as $label => $slugs) {
    $capRequest('post', $slugs, 'application/x-www-form-urlencoded');
    $answer = $guard->enforce();
    if ($status($answer) !== 404 || $reason($answer) !== 'not_found') {
        $slugOk[] = $label;
    }
    $capRequest('get', $slugs);
    if ($status($guard->enforce()) !== 404) {
        $slugOk[] = $label . ' (GET)';
    }
}
$check('H7 no slug / two slugs / a slug under ' . CapabilityPostGuard::MIN_TOKEN_LENGTH . ' characters / an empty one → 404 `not_found` on POST and GET' . ($slugOk === [] ? '' : ': ' . implode(', ', $slugOk)), $slugOk === []);
$check('H8 the minimum is 32 and the newsletter token shape (`{id}.{43 base64url}`) is at least 45 — always above it',
    CapabilityPostGuard::MIN_TOKEN_LENGTH === 32 && strlen('1.' . str_repeat('A', 43)) === 45);
$typeOk = [];
foreach (['application/json', 'text/plain', ''] as $type) {
    $capRequest('post', [$token], $type);
    $answer = $guard->enforce();
    if ($status($answer) !== 415 || $reason($answer) !== 'content_type') {
        $typeOk[] = $type === '' ? '(none)' : $type;
    }
}
$capRequest('get', [$token], 'application/json');
$check('H9 a POST body other than a form (JSON, text, none) → 415 `content_type`; a GET is not asked for one' . ($typeOk === [] ? '' : ': ' . implode(', ', $typeOk)),
    $typeOk === [] && $guard->enforce() === null);
$capRequest('options', [], 'application/json');
$check('H10 the order: method first (405 before 404 before 415)', $status($guard->enforce()) === 405);
$capRequest('post', [], 'application/json');
$check('H11 … then the slug (404 before 415)', $status($guard->enforce()) === 404);
$redirect = new RedirectResponse('/abmelden/x', 303);
$finished = $guard->finish($redirect);
$json     = new JsonResponse(['ok' => true]);
$check('H12 finish(): a redirect gets Cache-Control: no-store; any other answer passes unchanged',
    $finished === $redirect && $readPrivate($redirect, 'noStore') === true && $guard->finish($json) === $json
    && $readPrivate(new RedirectResponse('/x'), 'noStore') === false);
unset($_SERVER['CONTENT_TYPE']);

// ── I. Request::enterCapabilityPost() ──
$section('I. Request: the cookies are dropped');

$r = $requestWith('post');
$setPrivate($r, 'statelessRoute', false);
$_COOKIE  = ['PHPSESSID' => 'abc', 'z77_backend_device' => 'sel.val'];
$_SERVER['HTTP_COOKIE'] = 'PHPSESSID=abc; z77_backend_device=sel.val';
$_GET     = ['q' => '1'];
$_POST    = ['List-Unsubscribe' => 'One-Click'];
$_REQUEST = $_GET + $_POST + $_COOKIE;
$check('I1 before: not stateless, the cookies readable', !$r->isStateless() && !$r->isCapabilityPost() && $r->getCookie('PHPSESSID') === 'abc');
$r->enterCapabilityPost();
$check('I2 after enterCapabilityPost(): stateless, a capability POST, neither a stateless read nor a door',
    $r->isStateless() && $r->isCapabilityPost() && !$r->isStatelessAction() && !$r->isCrossOriginPost());
$check('I3 … $_COOKIE empty, no Cookie header, getCookie() null, DeviceCookie::read() null',
    $_COOKIE === [] && !isset($_SERVER['HTTP_COOKIE']) && $r->getCookie('PHPSESSID') === null
    && (new DeviceCookie('z77_backend_device'))->read() === null);
$check('I4 … $_REQUEST holds GET and POST only, the body untouched', $_REQUEST === ['q' => '1', 'List-Unsubscribe' => 'One-Click'] && $r->getPostParameter('List-Unsubscribe') === 'One-Click');
$_GET = $_POST = $_REQUEST = [];

// ── J. the branch through the Dispatcher ──
$section('J. A #[CapabilityPost] action through the Dispatcher');

/** What the action saw — the harness reads it after execute(). */
final class HarnessCapabilityProbe
{
    public static array $seen = [];
}

final class HarnessCapabilityRunController
{
    public function __construct(private string $action) {}

    #[CapabilityPost]
    public function confirmAction(): void {}

    public function run(): ResponseInterface
    {
        HarnessCapabilityProbe::$seen = [
            'cookies'   => $_COOKIE,
            'header'    => $_SERVER['HTTP_COOKIE'] ?? null,
            'session'   => session_status(),
            'sessionDi' => DI::getInstance()->has('SessionManager'),
            'authDi'    => DI::getInstance()->has('AuthService'),
        ];
        return new class implements ResponseInterface {
            public function send(): void {}
        };
    }
}

$r = $requestWith('post');
$setPrivate($r, 'statelessRoute', false);
$setPrivate($r, 'slugs', [$token]);
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
$_COOKIE = ['PHPSESSID' => 'abc', 'z77_member_device' => 'sel.val'];
$_SERVER['HTTP_COOKIE'] = 'PHPSESSID=abc; z77_member_device=sel.val';
$runHandler = $handlerFor(HarnessCapabilityRunController::class, 'confirmAction');
(new ReflectionProperty(ControllerHandler::class, 'currentControllerInstance'))->setValue($runHandler, new HarnessCapabilityRunController('confirmAction'));
$di = DI::getInstance();
$di->set('ControllerHandler', $runHandler, true);
$di->set('NavigationService', $nav, true);
// What Bootstrap does on this branch: the mark read, the request entered, the guard wired.
$entered = CapabilityPostAction::applies($runHandler, $modules([]));
if ($entered) {
    $r->enterCapabilityPost();
}
$cache = new class extends CacheManager {
    public function __construct() {}
    public function flush(): void {}
};
$threw = null;
try {
    (new Dispatcher($cache, null, new CapabilityPostGuard(), stateless: true))->execute();
} catch (Throwable $e) {
    $threw = $e->getMessage();
}
$seen = HarnessCapabilityProbe::$seen;
$check('J1 the POST reaches the action through the guard' . ($threw === null ? '' : ': ' . $threw), $entered && $threw === null && $seen !== []);
$check('J2 inside the action: $_COOKIE empty and no Cookie header (sent with a session and a device cookie)',
    ($seen['cookies'] ?? null) === [] && array_key_exists('header', $seen) && $seen['header'] === null);
$check('J3 … no session started, no SessionManager / AuthService registered',
    ($seen['session'] ?? null) === PHP_SESSION_NONE && ($seen['sessionDi'] ?? true) === false && ($seen['authDi'] ?? true) === false);
$bootstrap = (string) file_get_contents(__DIR__ . '/../packages/kernel/core/src/Bootstrap.php');
$posMark   = strpos($bootstrap, 'CapabilityPostAction::applies(');
$posDoor   = strpos($bootstrap, 'CrossOriginPostDoor::policyFor(');
$posEnter  = strpos($bootstrap, '$request->enterCapabilityPost()');
$posGuard  = strpos($bootstrap, "'CapabilityPostGuard'");
$posReturn = strpos($bootstrap, 'return $di->getDispatcher();');
$posSess   = strpos($bootstrap, "->set('SessionManager'");
$check('J4 Bootstrap reads the mark BEFORE the door, enters the branch and wires CapabilityPostGuard before the stateless return — all before any session service',
    $posMark !== false && $posDoor !== false && $posEnter !== false && $posGuard !== false && $posReturn !== false && $posSess !== false
    && $posMark < $posDoor && $posDoor < $posEnter && $posEnter < $posGuard && $posGuard < $posReturn && $posReturn < $posSess);
$_COOKIE = [];
unset($_SERVER['HTTP_COOKIE'], $_SERVER['CONTENT_TYPE']);

// ── K. ControllerHandler: only a declared action resolves ──
$section('K. ControllerHandler — a URL reaches a public or protected action, nothing else (routing.md ROUTE-ACTION-001)');

final class HarnessRoutableController
{
    protected function listAction(): void {}
    public function showAction(): void {}
    private function secretAction(): void {}
    public static function staticAction(): void {}
    protected function argAction(string $section): void {}
    protected function optAction(string $section = ''): void {}
}

$resolves = function (string $action) use ($modules): bool {
    $handler = new ControllerHandler($modules([]));
    (new ReflectionProperty(ControllerHandler::class, 'currentControllerClassName'))->setValue($handler, HarnessRoutableController::class);
    return $handler->hasAction($action);
};
$check('K1 a protected action resolves (the convention)', $resolves('list'));
$check('K2 a public action resolves', $resolves('show'));
$check('K3 a private method named *Action does not', !$resolves('secret'));
$check('K4 a static one does not', !$resolves('static'));
$check('K5 one that wants an argument does not (the dispatcher passes none)', !$resolves('arg'));
$check('K6 one whose arguments are all optional does', $resolves('opt'));
$check('K7 a missing one does not', !$resolves('nope'));

// ── L. Dispatcher: guard before construction, guard attributes kept on redeclaration ──
$section('L. Dispatcher — no controller before the guard (DISPATCH-ORDER-001), a redeclaration keeps its guard attributes (CSRF-REDECLARE-001)');

$dispatcherSrc = (string) file_get_contents(__DIR__ . '/../packages/kernel/core/src/Routing/Dispatcher.php');
$execRef       = new ReflectionMethod(Dispatcher::class, 'execute');
$execBody      = implode("\n", array_slice(explode("\n", $dispatcherSrc), $execRef->getStartLine() - 1, $execRef->getEndLine() - $execRef->getStartLine() + 1));
$runRef        = new ReflectionMethod(Dispatcher::class, 'runAction');
$runBody       = implode("\n", array_slice(explode("\n", $dispatcherSrc), $runRef->getStartLine() - 1, $runRef->getEndLine() - $runRef->getStartLine() + 1));
$posEnforce    = strpos($execBody, '$this->guard->enforce()');
$posRun        = strpos($execBody, '$this->runAction()');
$check('L1 Dispatcher::execute(): guard->enforce() precedes getCurrentControllerInstance() — the instance is made only in runAction(), called after the guard',
    $posEnforce !== false && $posRun !== false && $posEnforce < $posRun
    && !str_contains($execBody, 'getCurrentControllerInstance()')
    && str_contains($runBody, 'getCurrentControllerInstance()')
    && substr_count($dispatcherSrc, 'getCurrentControllerInstance()') === 1);

final class HarnessConstructorProbe
{
    public static int $constructed = 0;
}

final class HarnessGuardedController
{
    public function __construct(private string $action)
    {
        HarnessConstructorProbe::$constructed++;
    }

    public function writeAction(): void {}

    public function run(): ResponseInterface
    {
        return new class implements ResponseInterface {
            public function send(): void {}
        };
    }
}

$guardReturning = fn(?ResponseInterface $answer) => new class($answer) implements \Z77\Core\Services\RequestGuardInterface {
    public function __construct(private ?ResponseInterface $answer) {}
    public function enforce(): ?ResponseInterface
    {
        return $this->answer;
    }
};
$refusal = new class implements ResponseInterface {
    public function send(): void {}
};
$dispatchGuarded = function (?ResponseInterface $answer) use ($requestWith, $handlerFor, $guardReturning, $cache): ?string {
    HarnessConstructorProbe::$constructed = 0;
    $requestWith('post');
    DI::getInstance()->set('ControllerHandler', $handlerFor(HarnessGuardedController::class, 'writeAction'), true);
    try {
        (new Dispatcher($cache, null, $guardReturning($answer), stateless: true))->execute();
    } catch (Throwable $e) {
        return $e->getMessage();
    }
    return null;
};
$err = $dispatchGuarded($refusal);
$check('L2 a guard refusal: the controller is never constructed' . ($err === null ? '' : ': ' . $err),
    $err === null && HarnessConstructorProbe::$constructed === 0);
$err = $dispatchGuarded(null);
$check('L3 a guard pass: the controller is constructed once, then runs' . ($err === null ? '' : ': ' . $err),
    $err === null && HarnessConstructorProbe::$constructed === 1);

trait HarnessWriteTrait
{
    #[Csrf, HttpMethod('POST')]
    protected function saveAction(): void {}

    #[Csrf, HttpMethod('POST')]
    protected function keepAction(): void {}
}

final class HarnessTraitDropsController
{
    use HarnessWriteTrait;

    // Redeclared without the trait's attributes — would answer a GET without token.
    protected function saveAction(): void {}
}

final class HarnessTraitRepeatsController
{
    use HarnessWriteTrait;

    #[Csrf, HttpMethod('POST')]
    protected function saveAction(): void {}
}

class HarnessGuardParentController
{
    #[Fetch, HttpMethod('POST')]
    protected function moveAction(): void {}
}

final class HarnessGuardChildDropsController extends HarnessGuardParentController
{
    #[Fetch]
    protected function moveAction(): void {}
}

final class HarnessGuardChildInheritsController extends HarnessGuardParentController {}

#[Stateless]
class HarnessStatelessParentController
{
    public function listAction(): void {}
}

final class HarnessStatelessChildController extends HarnessStatelessParentController {}

$constraintsFor = function (string $class, string $method) use ($requestWith, $handlerFor, $guardReturning, $cache): ?string {
    $requestWith('post');   // Fetch mode, POST: every declared constraint of the fixtures is met
    DI::getInstance()->set('ControllerHandler', $handlerFor($class, $method), true);
    $dispatcher = new Dispatcher($cache, null, $guardReturning(null), stateless: true);
    try {
        (new ReflectionMethod(Dispatcher::class, 'enforceActionConstraints'))->invoke($dispatcher, $class, DI::getRequest());
    } catch (LogicException $e) {
        return $e->getMessage();
    }
    return null;
};
$msg = $constraintsFor(HarnessTraitDropsController::class, 'saveAction');
$check('L4 a trait #[Csrf, HttpMethod(POST)] action redeclared without attributes → LogicException naming method and attribute',
    $msg !== null && str_contains($msg, 'saveAction') && str_contains($msg, '#[Csrf]'));
$check('L5 the same redeclaration repeating the attributes passes', $constraintsFor(HarnessTraitRepeatsController::class, 'saveAction') === null);
$check('L6 an unchanged trait method passes', $constraintsFor(HarnessTraitDropsController::class, 'keepAction') === null);
$msg = $constraintsFor(HarnessGuardChildDropsController::class, 'moveAction');
$check('L7 a subclass redeclaring a parent action without its #[HttpMethod] → LogicException',
    $msg !== null && str_contains($msg, 'moveAction') && str_contains($msg, '#[HttpMethod]'));
$check('L8 an unchanged inherited method passes', $constraintsFor(HarnessGuardChildInheritsController::class, 'moveAction') === null);
$check('L9 an unmarked subclass of a class-level #[Stateless] controller is stateless',
    $applies(HarnessStatelessChildController::class, 'listAction'));

// ── F. Fence ──
$section('F. Fence — the session-free marks, named');

// Every framework action that carries #[Stateless] or #[CapabilityPost] is named here (B5,
// 2026-12-05): a new one is a decision (security.md), not a side effect of a build.
$allowed = [
    'Z77\Module\Newsletter\Ui\Controllers\Main\UnsubscribeController::pageAction #[Stateless]',
    'Z77\Module\Newsletter\Ui\Controllers\Main\UnsubscribeController::confirmAction #[CapabilityPost]',
    'Z77\Module\Newsletter\Ui\Controllers\Main\AdvertisingController::pageAction #[Stateless]',
    'Z77\Module\Newsletter\Ui\Controllers\Main\AdvertisingController::confirmAction #[CapabilityPost]',
    'Z77\Module\Newsletter\Ui\Controllers\Main\ConfirmationController::pageAction #[Stateless]',
    'Z77\Module\Newsletter\Ui\Controllers\Main\ConfirmationController::confirmAction #[CapabilityPost]',
];

// A class under packages/module-<name>/src (Z77\Module\<Name>\…) — for the reflection below.
spl_autoload_register(static function (string $class): void {
    if (preg_match('~^Z77\\\\Module\\\\([A-Za-z0-9]+)\\\\(.+)$~', $class, $m) !== 1) {
        return;
    }
    $package = 'module-' . strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $m[1]));
    $file    = __DIR__ . '/../packages/' . $package . '/src/' . str_replace('\\', '/', $m[2]) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$found = [];
$unreadable = [];
// Never descend into vendor/ or node_modules/: filtered afterwards, the walk alone took ~40 s.
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator(__DIR__ . '/../packages', FilesystemIterator::SKIP_DOTS),
    static fn(SplFileInfo $f): bool => !$f->isDir() || !in_array($f->getFilename(), ['vendor', 'node_modules', '.git'], true)
));
foreach ($it as $file) {
    if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
        continue;
    }
    $source = (string) file_get_contents($file->getPathname());
    if (preg_match('~^\s*#\[(\\\\?Z77\\\\Shared\\\\Attributes\\\\)?(Stateless|CapabilityPost)\b~m', $source) !== 1) {
        continue;
    }
    $namespace = preg_match('~^namespace\s+([^;\s]+)\s*;~m', $source, $ns) === 1 ? $ns[1] . '\\' : '';
    $classOk   = preg_match('~^(?:final\s+|abstract\s+)*class\s+(\w+)~m', $source, $cl) === 1;
    $fqcn      = $classOk ? $namespace . $cl[1] : '';
    if (!$classOk || !class_exists($fqcn)) {
        $unreadable[] = $file->getPathname();
        continue;
    }
    $ref = new ReflectionClass($fqcn);
    foreach ([Stateless::class => '#[Stateless]', CapabilityPost::class => '#[CapabilityPost]'] as $attribute => $name) {
        if ($ref->getAttributes($attribute) !== []) {
            $found[] = $fqcn . ' (class) ' . $name;
        }
        foreach ($ref->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() === $fqcn && $method->getAttributes($attribute) !== []) {
                $found[] = $fqcn . '::' . $method->getName() . ' ' . $name;
            }
        }
    }
}
sort($found);
$expected = $allowed;
sort($expected);
$check('F1 the framework actions with #[Stateless] / #[CapabilityPost] are exactly the named ones (the newsletter\'s unsubscribe, advertising and sign-up confirmation pages, each with its POST)'
    . ($found === $expected ? '' : ': found ' . implode(', ', $found)), $found === $expected);
$check('F2 every file carrying such a mark could be read by reflection' . ($unreadable === [] ? '' : ': ' . implode(', ', $unreadable)), $unreadable === []);

echo "\n{$passed} passed, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
