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
 *   F. Fence: no framework action carries #[Stateless].
 *
 * Not covered (needs a web server): html() through the real stack, and that no Set-Cookie and no
 * session file come out — the client project's harness and a curl look do that.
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
use Z77\Core\Routing\Dispatcher;
use Z77\Core\Services\ModuleManager;
use Z77\Core\Services\NavigationService;
use Z77\Core\Services\StatelessAction;
use Z77\Core\Services\StatelessGuard;
use Z77\Shared\Attributes\CrossOriginPost;
use Z77\Shared\Attributes\Csrf;
use Z77\Shared\Attributes\HttpMethod;
use Z77\Shared\Attributes\Stateless;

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

// ── F. Fence ──
$section('F. Fence');

$users = [];
// Never descend into vendor/ or node_modules/: filtered afterwards, the walk alone took ~40 s.
$it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator(__DIR__ . '/../packages', FilesystemIterator::SKIP_DOTS),
    static fn(SplFileInfo $f): bool => !$f->isDir() || !in_array($f->getFilename(), ['vendor', 'node_modules', '.git'], true)
));
foreach ($it as $file) {
    if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
        continue;
    }
    if (preg_match('~^\s*#\[(\\\\?Z77\\\\Shared\\\\Attributes\\\\)?Stateless\b~m', (string) file_get_contents($file->getPathname())) === 1) {
        $users[] = $file->getPathname();
    }
}
$check('F1 no framework action carries #[Stateless]' . ($users === [] ? '' : ': ' . implode(', ', $users)), $users === []);

echo "\n{$passed} passed, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
