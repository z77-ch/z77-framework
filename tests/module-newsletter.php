<?php

/**
 * module-newsletter harness (CLI) — stage 1 of the newsletter (ADR-062,
 * docs/03-development/newsletter-bauplan.md): the package skeleton, the seams as
 * code, the recipient tokens, the built-in source `subscribers` and the five
 * tables, against a REAL MariaDB (throwaway schema per run) created by the
 * module's own MIGRATION through the `z77-db` application.
 *
 * What is load-bearing here:
 *
 *   - (S) the contract classes have the shape sent to the consuming project
 *     (contract v1): namespaces, constants, readonly properties in order,
 *     method names and parameters; the later stages' bodies say which stage;
 *   - (V) the value objects refuse what the contract rules out (reference over
 *     128, placeholder names outside [a-z0-9_-]+, an unknown state / kind /
 *     event, a recipient of another newsletter) and accept a bad e-mail;
 *   - (R) the four registries: the module config key AND the extension file
 *     `App/Config/<key>Config.inc.php`, merged over every module; a bad entry
 *     fails at registration naming its origin, a key / type / link name
 *     declared twice differently fails fast; the listeners never throw;
 *   - (T) the tokens: stable, purpose-separated, per recipient, another
 *     secret or a changed character refused, URL-safe, 256-bit;
 *   - (A) `migrate` creates the five tables (unicode_ci / InnoDB, the unique
 *     keys and indexes), a second migrate is a no-op, `diff` reports NO change;
 *   - (E) the entities round-trip, the unique keys hold case-insensitively;
 *   - (F) the source `subscribers` yields the active rows, suppression is
 *     NOT its job (decision 13: applied at the freeze).
 *
 * Run: php tests/module-newsletter.php   (or php tests/run.php module-newsletter)
 * The offline sections (S, V, R, T) run without a database; the DB sections
 * need a reachable MariaDB with credentials in `%USERPROFILE%\.z77\mariadb.txt`
 * or Z77_TEST_DB_*, else they print SKIPPED. Nothing is written into the
 * repository; the schema `z77test_<random>` and the temp installation are
 * removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-newsletter: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

// Until the monorepo's `composer update z77/module-newsletter` has linked the
// package into vendor/, load it from packages/ (the member harnesses' pattern).
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-newsletter/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Block\AbstractMailBlock;
use Z77\Module\Newsletter\Block\MailBlock;
use Z77\Module\Newsletter\Block\MailBlocks;
use Z77\Module\Newsletter\Block\MailImage;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterLinks;
use Z77\Module\Newsletter\NewsletterListener;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\Newsletters;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Module\Newsletter\Source\SubscriberSource;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — got: {$got}" : '') . "\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

// ── doubles: what a project registers ────────────────────────────────────

final class HarnessDeliverySource implements RecipientSource
{
    public function label(): string { return 'Lieferabo'; }
    public function kind(): string { return self::SERVICE; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return ['vorname' => 'Vorname', 'briefanrede' => 'Briefanrede']; }
    public function recipients(array $parameters): iterable { yield new RecipientCandidate('a@example.ch', 'Anna', reference: 'abo:1', values: ['vorname' => 'Anna']); }
}

final class HarnessOtherSource implements RecipientSource
{
    public function label(): string { return 'Andere'; }
    public function kind(): string { return 'promo'; }   // neither marketing nor service
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

final class HarnessNeedsArgs implements RecipientSource
{
    public function __construct(public string $x) {}
    public function label(): string { return ''; }
    public function kind(): string { return self::MARKETING; }
    public function parameters(): array { return []; }
    public function placeholders(): array { return []; }
    public function recipients(array $parameters): iterable { return []; }
}

final class HarnessNotASource {}

final class HarnessDeliveryBlock extends AbstractMailBlock
{
    public function type(): string { return 'delivery'; }
    public function label(): string { return 'Lieferung'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

/** A second class claiming the same type. */
final class HarnessDeliveryBlockTwin extends AbstractMailBlock
{
    public function type(): string { return 'delivery'; }
    public function label(): string { return 'Lieferung'; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

final class HarnessBadTypeBlock extends AbstractMailBlock
{
    public function type(): string { return 'Bad_Type'; }
    public function label(): string { return ''; }
    public function schema(): array { return []; }
    public function render(array $data, MailRenderContext $context): string { return ''; }
}

final class HarnessListener implements NewsletterListener
{
    /** @var list<string> */
    public static array $heard = [];
    public function handle(NewsletterEvent $event): void { self::$heard[] = self::class . ':' . $event->name; }
}

final class HarnessThrowingListener implements NewsletterListener
{
    public function handle(NewsletterEvent $event): void { throw new \RuntimeException('listener broke'); }
}

final class HarnessSecondListener implements NewsletterListener
{
    public function handle(NewsletterEvent $event): void { HarnessListener::$heard[] = self::class . ':' . $event->name; }
}

// ── throwaway installation (no database needed for S, V, R, T) ───────────

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-newsletter-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);

$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
$cleanup = ['db' => null];
register_shutdown_function(static function () use (&$cleanup, $rm, $base): void {
    if ($cleanup['db'] !== null) {
        [$admin, $dbName] = $cleanup['db'];
        try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    }
    $rm($base);
});

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package  = $root . '/packages/module-newsletter';
$override = $base . '/override/module/newsletter';
$shop     = $base . '/project/shop';   // a project module of its own, next to the framework's

$writeFileFinder = function () use ($write, $override, $package, $shop, $root): void {
    $write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
        'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
        'namespaces'  => [
            'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$override, $package]],
            'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
            'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
        ],
    ], true) . ';');
};
$writeFileFinder();
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
// The project module's own config: declares nothing for the newsletter at first.
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");

/** The DI wiring Bootstrap does, reduced to what the module reads. Calling it again is the «fresh request». */
$wireDi = static function () use ($base): UnifiedEntityManager {
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$em = $wireDi();

$newsletterView = fn(int $id = 5, string $state = 'sent', array $over = []): NewsletterView => new NewsletterView(...($over + [
    'id' => $id, 'title' => 'Woche 49', 'subject' => 'Ihre Lieferung', 'state' => $state, 'sourceKey' => 'subscribers',
    'sourceParameters' => [], 'kind' => RecipientSource::MARKETING, 'isTestSend' => false,
    'linksUntil' => null, 'sendStartedAt' => null, 'closedAt' => null,
]));
$recipientView = fn(int $newsletterId = 5, array $over = []): RecipientView => new RecipientView(...($over + [
    'id' => 11, 'newsletterId' => $newsletterId, 'email' => 'a@example.ch', 'name' => 'Anna', 'language' => '',
    'reference' => 'abo:1', 'values' => ['vorname' => 'Anna'], 'excludedReason' => null, 'state' => 'sent',
]));

// ── S. contract shape ────────────────────────────────────────────────────

echo "S. Contract shape (contract v1 as sent to the consuming project)\n";

/** @return list<string> "name:type" of the public readonly properties, in declaration order */
$props = static function (string $class): array {
    $out = [];
    foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $p) {
        $out[] = ($p->isReadOnly() ? '' : '!rw ') . $p->getName() . ':' . $p->getType();
    }
    return $out;
};
/** @return string "name(type $a, type $b): ret" of a public method */
$sig = static function (string $class, string $method): string {
    $m = new \ReflectionMethod($class, $method);
    $ps = array_map(fn(\ReflectionParameter $p) => $p->getType() . ' $' . $p->getName(), $m->getParameters());
    return ($m->isStatic() ? 'static ' : '') . $method . '(' . implode(', ', $ps) . '): ' . $m->getReturnType();
};

check('S1 RecipientSource: interface, MARKETING/SERVICE, the five methods',
    interface_exists(RecipientSource::class) && RecipientSource::MARKETING === 'marketing' && RecipientSource::SERVICE === 'service'
    && $sig(RecipientSource::class, 'label') === 'label(): string' && $sig(RecipientSource::class, 'kind') === 'kind(): string'
    && $sig(RecipientSource::class, 'parameters') === 'parameters(): array' && $sig(RecipientSource::class, 'placeholders') === 'placeholders(): array'
    && $sig(RecipientSource::class, 'recipients') === 'recipients(array $parameters): iterable');
check('S2 RecipientCandidate: final, readonly email, name, language, reference, values, excludedReason with the contract defaults',
    (new \ReflectionClass(RecipientCandidate::class))->isFinal()
    && $props(RecipientCandidate::class) === ['email:string', 'name:string', 'language:string', 'reference:string', 'values:array', 'excludedReason:?string']
    && (fn(RecipientCandidate $c) => $c->name === '' && $c->language === '' && $c->reference === '' && $c->values === [] && $c->excludedReason === null)(new RecipientCandidate('x@example.ch')),
    json_encode($props(RecipientCandidate::class)));
check('S3 MailBlock: type, label, schema, render, renderText, problems; AbstractMailBlock: renderText null, problems []',
    $sig(MailBlock::class, 'render') === 'render(array $data, Z77\Module\Newsletter\Block\MailRenderContext $context): string'
    && $sig(MailBlock::class, 'renderText') === 'renderText(array $data, Z77\Module\Newsletter\Block\MailRenderContext $context): ?string'
    && $sig(MailBlock::class, 'problems') === 'problems(array $data, Z77\Module\Newsletter\NewsletterView $newsletter): array'
    && $sig(MailBlock::class, 'type') === 'type(): string' && $sig(MailBlock::class, 'schema') === 'schema(): array'
    && (new \ReflectionClass(AbstractMailBlock::class))->isAbstract()
    && (new HarnessDeliveryBlock())->problems([], $newsletterView()) === []);
check('S4 MailRenderContext: final, readonly recipient + newsletter, linkUrl / text / image / brand',
    (new \ReflectionClass(MailRenderContext::class))->isFinal()
    && $props(MailRenderContext::class) === ['recipient:Z77\Module\Newsletter\RecipientView', 'newsletter:Z77\Module\Newsletter\NewsletterView']
    && $sig(MailRenderContext::class, 'linkUrl') === 'linkUrl(string $name): string' && $sig(MailRenderContext::class, 'text') === 'text(string $markdown): string'
    && $sig(MailRenderContext::class, 'image') === 'image(int $documentId): ?Z77\Module\Newsletter\Block\MailImage' && $sig(MailRenderContext::class, 'brand') === 'brand(string $key): string',
    json_encode($props(MailRenderContext::class)));
check('S5 MailImage: url, width, height', $props(MailImage::class) === ['url:string', 'width:int', 'height:int']);
check('S6 Newsletters: final, static create(), resolveToken / find / recipients / close with the contract signatures',
    (new \ReflectionClass(Newsletters::class))->isFinal()
    && in_array($sig(Newsletters::class, 'create'), ['static create(): self', 'static create(): ' . Newsletters::class], true)   // PHP 8.5 reflects `self` resolved
    && $sig(Newsletters::class, 'resolveToken') === 'resolveToken(string $token): ?Z77\Module\Newsletter\RecipientAccess'
    && $sig(Newsletters::class, 'find') === 'find(int $newsletterId): ?Z77\Module\Newsletter\NewsletterView'
    && $sig(Newsletters::class, 'recipients') === 'recipients(int $newsletterId): iterable'
    && $sig(Newsletters::class, 'close') === 'close(int $newsletterId, string $actor): void');
check('S7 RecipientAccess: readonly recipient, newsletter, isOpen, isTest; mayChange(): bool',
    $props(RecipientAccess::class) === ['recipient:Z77\Module\Newsletter\RecipientView', 'newsletter:Z77\Module\Newsletter\NewsletterView', 'isOpen:bool', 'isTest:bool']
    && $sig(RecipientAccess::class, 'mayChange') === 'mayChange(): bool');
check('S8 NewsletterView: the eleven readonly properties in contract order',
    $props(NewsletterView::class) === ['id:int', 'title:string', 'subject:string', 'state:string', 'sourceKey:string', 'sourceParameters:array', 'kind:string',
        'isTestSend:bool', 'linksUntil:?DateTimeImmutable', 'sendStartedAt:?DateTimeImmutable', 'closedAt:?DateTimeImmutable'],
    json_encode($props(NewsletterView::class)));
check('S9 RecipientView: the nine readonly properties in contract order',
    $props(RecipientView::class) === ['id:int', 'newsletterId:int', 'email:string', 'name:string', 'language:string', 'reference:string', 'values:array', 'excludedReason:?string', 'state:string'],
    json_encode($props(RecipientView::class)));
check('S10 NewsletterListener::handle(NewsletterEvent): void; NewsletterEvent: the five names, readonly name, newsletter, recipient, email',
    $sig(NewsletterListener::class, 'handle') === 'handle(Z77\Module\Newsletter\NewsletterEvent $event): void'
    && NewsletterEvent::RECIPIENTS_FROZEN === 'recipients-frozen' && NewsletterEvent::QUEUED === 'queued' && NewsletterEvent::SENT === 'sent'
    && NewsletterEvent::CLOSED === 'closed' && NewsletterEvent::UNSUBSCRIBED === 'unsubscribed'
    && $props(NewsletterEvent::class) === ['name:string', 'newsletter:?Z77\Module\Newsletter\NewsletterView', 'recipient:?Z77\Module\Newsletter\RecipientView', 'email:string']);
$ctx = new MailRenderContext($recipientView(), $newsletterView());
$stage = static fn(callable $fn): string => (string) caught($fn, \LogicException::class)?->getMessage();
check('S11 the later stages\' bodies throw LogicException naming their stage (context: 2; close: 3; resolveToken / find / recipients: 4)',
    str_contains($stage(fn() => $ctx->linkUrl('order')), 'stage 2') && str_contains($stage(fn() => $ctx->text('**x**')), 'stage 2')
    && str_contains($stage(fn() => $ctx->image(1)), 'stage 2') && str_contains($stage(fn() => $ctx->brand('primary')), 'stage 2')
    && str_contains($stage(fn() => Newsletters::create()->close(1, 'x')), 'stage 3')
    && str_contains($stage(fn() => Newsletters::create()->resolveToken('1.x')), 'stage 4')
    && str_contains($stage(fn() => Newsletters::create()->find(1)), 'stage 4')
    && str_contains($stage(fn() => Newsletters::create()->recipients(1)), 'stage 4'));

// ── V. value objects ─────────────────────────────────────────────────────

echo "V. Value objects (the contract's invariants in the constructor)\n";
check('V1 a reference of 128 characters (multibyte counted as characters) is accepted, 129 refused',
    (new RecipientCandidate('a@example.ch', reference: str_repeat('ä', 128)))->reference === str_repeat('ä', 128)
    && caught(fn() => new RecipientCandidate('a@example.ch', reference: str_repeat('x', 129)), \InvalidArgumentException::class) !== null);
check('V2 placeholder names [a-z0-9_-]+ accepted; upper case, a space, braces, a numeric key refused',
    (new RecipientCandidate('a@example.ch', values: ['vorname' => 'Anna', 'brief_anrede-2' => 'Liebe Anna']))->values['vorname'] === 'Anna'
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['Vorname' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['vor name' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['{vorname}' => 'x']), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['x']), \InvalidArgumentException::class) !== null);
check('V3 a placeholder value must be a string (an int or null is refused)',
    caught(fn() => new RecipientCandidate('a@example.ch', values: ['nr' => 5]), \InvalidArgumentException::class) !== null
    && caught(fn() => new RecipientCandidate('a@example.ch', values: ['nr' => null]), \InvalidArgumentException::class) !== null);
check('V4 an invalid e-mail address is NOT refused by the candidate (refused per recipient at queueing — criterion 4)',
    (new RecipientCandidate('kein-at-zeichen'))->email === 'kein-at-zeichen');
check('V5 the dedupe key is the lower-cased e-mail + reference',
    (new RecipientCandidate(' Anna@Example.CH ', reference: 'abo:1'))->dedupeKey() === (new RecipientCandidate('anna@example.ch', reference: 'abo:1'))->dedupeKey()
    && (new RecipientCandidate('anna@example.ch', reference: 'abo:1'))->dedupeKey() !== (new RecipientCandidate('anna@example.ch', reference: 'abo:2'))->dedupeKey());
check('V6 NewsletterView refuses an unknown state and an unknown kind',
    caught(fn() => $newsletterView(5, 'archived'), \InvalidArgumentException::class) !== null
    && caught(fn() => $newsletterView(5, 'sent', ['kind' => 'promo']), \InvalidArgumentException::class) !== null
    && $newsletterView(5, 'draft')->state === 'draft');
check('V7 RecipientView refuses an unknown state, a reference over 128 and a bad placeholder name',
    caught(fn() => $recipientView(5, ['state' => 'bounced']), \InvalidArgumentException::class) !== null
    && caught(fn() => $recipientView(5, ['reference' => str_repeat('x', 129)]), \InvalidArgumentException::class) !== null
    && caught(fn() => $recipientView(5, ['values' => ['Bad' => 'x']]), \InvalidArgumentException::class) !== null);
$open = new RecipientAccess($recipientView(), $newsletterView(), isOpen: true, isTest: false);
check('V8 RecipientAccess::mayChange() = isOpen && !isTest',
    $open->mayChange() && !(new RecipientAccess($recipientView(), $newsletterView(), true, true))->mayChange()
    && !(new RecipientAccess($recipientView(), $newsletterView(), false, false))->mayChange());
check('V9 a recipient of another newsletter is refused by RecipientAccess and MailRenderContext',
    caught(fn() => new RecipientAccess($recipientView(6), $newsletterView(5), true, false), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailRenderContext($recipientView(6), $newsletterView(5)), \InvalidArgumentException::class) !== null);
check('V10 NewsletterEvent: a known name with its newsletter; unsubscribed with an e-mail, also without a newsletter',
    (new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()))->email === ''
    && (new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, null, null, 'a@example.ch'))->newsletter === null
    && (new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(), $recipientView(), 'a@example.ch'))->recipient?->id === 11);
check('V11 NewsletterEvent refuses: an unknown name, `sent` without a newsletter, `queued` with an e-mail, `unsubscribed` without one, a foreign recipient',
    caught(fn() => new NewsletterEvent('opened', $newsletterView()), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::SENT, null), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::QUEUED, $newsletterView(), null, 'a@example.ch'), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(), $recipientView()), \InvalidArgumentException::class) !== null
    && caught(fn() => new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $newsletterView(5), $recipientView(6), 'a@example.ch'), \InvalidArgumentException::class) !== null);
check('V12 MailImage: an absolute http(s) URL and a size of at least 1 px; a relative URL, a quote, a zero size refused',
    (new MailImage('https://example.ch/media/newsletter/5/foto.jpg?v=abc', 1200, 800))->width === 1200
    && caught(fn() => new MailImage('/media/foto.jpg', 10, 10), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailImage('https://example.ch/a".jpg', 10, 10), \InvalidArgumentException::class) !== null
    && caught(fn() => new MailImage('https://example.ch/a.jpg', 0, 10), \InvalidArgumentException::class) !== null);

// ── R. registries ────────────────────────────────────────────────────────

echo "R. The four registries (module config key + extension file, merged over all modules)\n";
$modules = DI::getModuleManager();
$config  = $modules->getModuleConfig('newsletter');
check('R1 newsletterConfig.inc.php declares the four keys; built-in source `subscribers`, no blocks / links / listeners yet',
    $config?->get('newsletterSources') === ['subscribers' => SubscriberSource::class]
    && $config->get('newsletterBlocks') === [] && $config->get('newsletterLinks') === [] && $config->get('newsletterListeners') === []);
check('R2 module role EDITOR (decision 9), no view area, the five entities announced',
    $config->get('moduleRole') === 'editor' && $config->get('viewArea') === false
    && $config->get('doctrineEntities') === [Newsletter::class, NewsletterRecipient::class, NewsletterExclusion::class, NewsletterSubscriber::class, NewsletterSuppression::class]);
$sources = RecipientSources::fromModules($modules);
check('R3 sources from the modules: `subscribers` = «Abonnenten», marketing, no parameters / placeholders',
    $sources->keys() === ['subscribers'] && $sources->get('subscribers')->label() === 'Abonnenten'
    && $sources->get('subscribers')->kind() === RecipientSource::MARKETING && $sources->get('subscribers')->parameters() === []
    && $sources->get('subscribers')->placeholders() === []);
check('R4 blocks, links, listeners from the modules: empty in stage 1',
    MailBlocks::fromModules($modules)->types() === [] && NewsletterLinks::fromModules($modules)->names() === []
    && NewsletterListeners::fromModules($modules)->classes() === []);

// A project registers in the extension files of its OWN module, and in its module config.
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false, 'newsletterLinks' => ['order' => ['path' => '/bestellung/{token}', 'label' => 'Bestellseite']]];");
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['abo-delivery' => \\HarnessDeliverySource::class];");
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessDeliveryBlock::class];");
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessListener::class, \\HarnessThrowingListener::class];");
// … and a project may also add to the newsletter module itself through its override path.
$write('override/module/newsletter/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessSecondListener::class, \\HarnessListener::class];");
$em = $wireDi();
$modules = DI::getModuleManager();
$sources = RecipientSources::fromModules($modules);
check('R5 a project source in its extension file joins the built-in one, in module order; kind() from the class',
    $sources->keys() === ['subscribers', 'abo-delivery'] && $sources->get('abo-delivery')->kind() === RecipientSource::SERVICE,
    json_encode($sources->keys()));
check('R6 a project block in its extension file is registered by its type()', MailBlocks::fromModules($modules)->types() === ['delivery']
    && MailBlocks::fromModules($modules)->get('delivery') instanceof HarnessDeliveryBlock);
$links = NewsletterLinks::fromModules($modules);
check('R7 a link in a project module\'s config: path, label, url() with the token in place of {token}',
    $links->names() === ['order'] && $links->path('order') === '/bestellung/{token}' && $links->label('order') === 'Bestellseite'
    && $links->url('order', 'https://example.ch/', '12.abc_-') === 'https://example.ch/bestellung/12.abc_-');
$listeners = NewsletterListeners::fromModules($modules);
check('R8 listeners merged over the override of module newsletter and the project module, each class once, module order',
    $listeners->classes() === [HarnessSecondListener::class, HarnessListener::class, HarnessThrowingListener::class], json_encode($listeners->classes()));
$logFile = $base . '/php-error.log';
$oldLog  = ini_set('error_log', $logFile);
HarnessListener::$heard = [];
$listeners->announce(new NewsletterEvent(NewsletterEvent::CLOSED, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R9 announce(): every listener hears the event once; a throwing one is logged and the others still run',
    HarnessListener::$heard === [HarnessSecondListener::class . ':closed', HarnessListener::class . ':closed']
    && str_contains((string) @file_get_contents($logFile), 'HarnessThrowingListener failed on \'closed\' — listener broke'),
    json_encode(HarnessListener::$heard));

// Duplicates and bad entries fail fast, naming the origin.
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['subscribers' => \\HarnessDeliverySource::class];");
$em = $wireDi();
$e = caught(fn() => RecipientSources::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R10 a source key declared by a second class fails at registration naming both origins',
    str_contains((string) $e?->getMessage(), "'subscribers' is already provided by " . SubscriberSource::class)
    && str_contains((string) $e?->getMessage(), 'newsletterSourcesConfig.inc.php'), (string) $e?->getMessage());
$write('project/shop/src/App/Config/newsletterSourcesConfig.inc.php', "<?php return ['subscribers' => \\" . SubscriberSource::class . "::class];");
$em = $wireDi();
check('R11 the same class under the same key twice is no conflict', RecipientSources::fromModules(DI::getModuleManager())->keys() === ['subscribers']);
@unlink($shop . '/src/App/Config/newsletterSourcesConfig.inc.php');
$write('project/shop/src/App/Config/newsletterBlocksConfig.inc.php', "<?php return [\\HarnessDeliveryBlock::class, \\HarnessDeliveryBlockTwin::class];");
$em = $wireDi();
$e = caught(fn() => MailBlocks::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R12 a block type declared by two classes fails at registration', str_contains((string) $e?->getMessage(), "block type 'delivery' is already provided by HarnessDeliveryBlock"), (string) $e?->getMessage());
$write('override/module/newsletter/src/App/Config/newsletterLinksConfig.inc.php', "<?php return ['order' => ['path' => '/order/{token}', 'label' => 'Bestellseite']];");
$em = $wireDi();
$e = caught(fn() => NewsletterLinks::fromModules(DI::getModuleManager()), \RuntimeException::class);
check('R13 a link name declared twice differently fails at registration', str_contains((string) $e?->getMessage(), "link 'order' is already declared differently"), (string) $e?->getMessage());
@unlink($override . '/src/App/Config/newsletterLinksConfig.inc.php');
@unlink($override . '/src/App/Config/newsletterListenersConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterBlocksConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterListenersConfig.inc.php');
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");
$em = $wireDi();

$msg = static fn(callable $fn): string => (string) caught($fn, \RuntimeException::class)?->getMessage();
check('R14 sources: a list, a bad key, a missing class, not a source, a constructor with arguments — each refused naming the problem',
    str_contains($msg(fn() => new RecipientSources([HarnessDeliverySource::class])), 'key =>')
    && str_contains($msg(fn() => new RecipientSources(['Abo_1' => HarnessDeliverySource::class])), 'kebab')
    && str_contains($msg(fn() => new RecipientSources(['abo' => 'Nope\\Missing'])), 'non-existent')
    && str_contains($msg(fn() => new RecipientSources(['abo' => HarnessNotASource::class])), 'does not implement')
    && str_contains($msg(fn() => new RecipientSources(['abo' => HarnessNeedsArgs::class])), 'without arguments'));
check('R15 a source whose kind() is neither marketing nor service is refused at its first use; an unknown key too',
    caught(fn() => (new RecipientSources(['other' => HarnessOtherSource::class]))->get('other'), \UnexpectedValueException::class) !== null
    && caught(fn() => (new RecipientSources())->get('nope'), \OutOfBoundsException::class) !== null);
check('R16 blocks: a map instead of a list, not a block, a non-kebab type() — refused; an unknown type throws',
    str_contains($msg(fn() => new MailBlocks(['delivery' => HarnessDeliveryBlock::class])), 'list of')
    && str_contains($msg(fn() => new MailBlocks([HarnessNotASource::class])), 'does not implement')
    && str_contains($msg(fn() => new MailBlocks([HarnessBadTypeBlock::class])), 'kebab')
    && caught(fn() => (new MailBlocks())->get('nope'), \OutOfBoundsException::class) !== null);
check('R17 links: the own site only — no {token}, two {token}, another brace, no leading /, // (protocol-relative), a scheme, whitespace, a backslash, an empty label — refused',
    str_contains($msg(fn() => new NewsletterLinks(['order' => ['path' => '/bestellung', 'label' => 'x']])), "needs a 'path'")
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}/{id}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => 'b/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '//evil.example/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => 'https://evil.example/{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b /{token}', 'label' => 'x']])) !== ''
    && $msg(fn() => new NewsletterLinks(['order' => ['path' => '/b\\{token}', 'label' => 'x']])) !== ''
    && str_contains($msg(fn() => new NewsletterLinks(['order' => ['path' => '/b/{token}', 'label' => ' ']])), "'label'")
    && str_contains($msg(fn() => new NewsletterLinks(['Order' => ['path' => '/b/{token}', 'label' => 'x']])), 'kebab')
    && (new NewsletterLinks(['order' => ['path' => '/b/{token}?x=1', 'label' => 'x']]))->has('order')
    && caught(fn() => (new NewsletterLinks())->path('nope'), \OutOfBoundsException::class) !== null);
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return ['a' => \\HarnessSecondListener::class];");
$write('override/module/newsletter/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\HarnessNotASource::class, \\HarnessListener::class];");
$em = $wireDi();
$oldLog = ini_set('error_log', $logFile);
$broken = NewsletterListeners::fromModules(DI::getModuleManager());
HarnessListener::$heard = [];
$broken->announce(new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R18 listeners never throw: a declaration that is no list is logged and skipped, a class that is no listener is logged at announce, the others still run',
    HarnessListener::$heard === [HarnessListener::class . ':sent'] && str_contains((string) file_get_contents($logFile), 'must be a list of')
    && str_contains((string) file_get_contents($logFile), 'HarnessNotASource failed'), json_encode(HarnessListener::$heard));
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return 'not an array';");
$em = $wireDi();
$oldLog = ini_set('error_log', $logFile);
HarnessListener::$heard = [];
NewsletterListeners::fromModules(DI::getModuleManager())->announce(new NewsletterEvent(NewsletterEvent::SENT, $newsletterView()));
ini_set('error_log', (string) $oldLog);
check('R19 an extension file that cannot be read skips THAT module (logged); the other modules\' listeners still run',
    HarnessListener::$heard === [HarnessListener::class . ':sent'] && str_contains((string) file_get_contents($logFile), "declarations of module 'shop' could not be read"),
    json_encode(HarnessListener::$heard));
@unlink($override . '/src/App/Config/newsletterListenersConfig.inc.php');
@unlink($shop . '/src/App/Config/newsletterListenersConfig.inc.php');
$em = $wireDi();

// ── T. tokens ────────────────────────────────────────────────────────────

echo "T. Recipient tokens (HMAC-SHA256(secret, purpose | recipientId), derived, never stored)\n";
$secret = RecipientTokens::newSecret();
$tokens = new RecipientTokens($secret);
$link   = $tokens->token(42, RecipientTokens::PURPOSE_LINK);
check('T1 a new secret is 64 hex characters, two secrets differ', preg_match('/^[0-9a-f]{64}$/', $secret) === 1 && $secret !== RecipientTokens::newSecret());
check('T2 the token is `{recipientId}.{43 base64url}` — URL-safe, 256 bits, rawurlencode leaves it unchanged',
    preg_match('/^42\.[A-Za-z0-9_-]{43}$/', $link) === 1 && rawurlencode($link) === $link, $link);
check('T3 stable: the same secret, recipient and purpose derive the same token (byte-identical preview, a re-send carries the same link)',
    (new RecipientTokens($secret))->token(42, RecipientTokens::PURPOSE_LINK) === $link);
check('T4 the signature is HMAC-SHA256 over "purpose|recipientId" with the secret',
    substr($link, 3) === rtrim(strtr(base64_encode(hash_hmac('sha256', 'link|42', $secret, true)), '+/', '-_'), '='));
check('T5 purpose-separated: link, unsubscribe and test derive three different tokens; each matches only its own purpose',
    count(array_unique([$link, $tokens->token(42, 'unsubscribe'), $tokens->token(42, 'test')])) === 3
    && $tokens->matches($link, 'link') && !$tokens->matches($link, 'unsubscribe') && !$tokens->matches($link, 'test')
    && $tokens->matches($tokens->token(42, 'unsubscribe'), 'unsubscribe') && !$tokens->matches($tokens->token(42, 'unsubscribe'), 'link'));
check('T6 per recipient: recipient 43 has another token; 42\'s signature with 43\'s id is refused',
    $tokens->token(43, 'link') !== $link && !$tokens->matches('43.' . substr($link, 3), 'link'));
check('T7 another newsletter\'s secret refuses the token', !(new RecipientTokens(RecipientTokens::newSecret()))->matches($link, 'link'));
$flipped = substr($link, 0, -1) . (substr($link, -1) === 'A' ? 'B' : 'A');
check('T8 tampering refused: a changed character, a cut token, a trailing character, a leading zero, an empty string, padding',
    !$tokens->matches($flipped, 'link') && !$tokens->matches(substr($link, 0, -1), 'link') && !$tokens->matches($link . 'A', 'link')
    && !$tokens->matches('042.' . substr($link, 3), 'link') && !$tokens->matches('', 'link') && !$tokens->matches($link . '=', 'link')
    && !$tokens->matches(str_replace('.', '-', $link), 'link'));
check('T9 recipientId(): the row a well-formed token names, null for a malformed one',
    RecipientTokens::recipientId($link) === 42 && RecipientTokens::recipientId('abc') === null && RecipientTokens::recipientId('0.' . substr($link, 3)) === null);
check('T10 refused: a secret under 32 characters, an unknown purpose, a recipient id below 1',
    caught(fn() => new RecipientTokens('short'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->token(42, 'login'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->matches($link, 'login'), \InvalidArgumentException::class) !== null
    && caught(fn() => $tokens->token(0, 'link'), \InvalidArgumentException::class) !== null);
check('T11 the comparison is constant-time (hash_equals) and the secret is a #[SensitiveParameter]',
    str_contains((string) file_get_contents($package . '/src/Tokens/RecipientTokens.php'), 'hash_equals(')
    && (new \ReflectionParameter([RecipientTokens::class, '__construct'], 'secret'))->getAttributes(\SensitiveParameter::class) !== []);

// ── the database sections ────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with($line, $credentials['user'] . '=')) {
            $credentials['password'] = substr($line, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '') {
    echo "A. Database — SKIPPED (no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD)\n";
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
// Deliberately NOT in our collation: the migration must state its own.
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$cleanup['db'] = [$admin, $dbName];
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
$em = $wireDi();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$ours   = ['newsletter', 'newsletter_exclusion', 'newsletter_recipient', 'newsletter_subscriber', 'newsletter_suppression'];

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = MigrationsApplication::create(
        DoctrineBootstrap::buildEntityManager(),
        MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
        DI::getCacheManager()->generatedPhp(),
        MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new BufferedOutput();
    $code = $app->run(new ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database)\n";
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Newsletter\\Migrations', ($dirs['Z77\\Module\\Newsletter\\Migrations'] ?? '') === $package . '/res/migrations', json_encode($dirs));
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$executed = $db->fetchFirstColumn('SELECT version FROM schema_migration');
check('A4 Version20261204162334 ran', in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261204162334', $executed, true), implode(', ', $executed));
check('A5 the five tables exist', array_values(array_intersect($ours, $tables())) === $ours, implode(', ', $tables()));
$info = $db->fetchAllKeyValue("SELECT TABLE_NAME, CONCAT(ENGINE, '/', TABLE_COLLATION) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'newsletter%'", [$dbName]);
check('A6 every table is InnoDB / utf8mb4_unicode_ci although the database default is general_ci',
    count($info) === 5 && array_unique(array_values($info)) === ['InnoDB/utf8mb4_unicode_ci'], json_encode($info));
$indexes = fn(string $table) => $db->fetchAllKeyValue(
    "SELECT INDEX_NAME, CONCAT(IF(NON_UNIQUE = 0, 'U:', ''), GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME",
    [$dbName, $table]);
check('A7 newsletter_recipient: unique (newsletter_id, email, reference), (newsletter_id, state), (email)',
    $indexes('newsletter_recipient') === ['idx_newsletter_recipient_email' => 'email', 'idx_newsletter_recipient_state' => 'newsletter_id,state', 'PRIMARY' => 'U:id', 'uniq_newsletter_recipient' => 'U:newsletter_id,email,reference'],
    json_encode($indexes('newsletter_recipient')));
check('A8 unique e-mail on subscriber and suppression; unique (newsletter_id, email, reference) on exclusion; newsletter (state, scheduled_at)',
    ($indexes('newsletter_subscriber')['uniq_newsletter_subscriber_email'] ?? '') === 'U:email'
    && ($indexes('newsletter_suppression')['uniq_newsletter_suppression_email'] ?? '') === 'U:email'
    && ($indexes('newsletter_exclusion')['uniq_newsletter_exclusion'] ?? '') === 'U:newsletter_id,email,reference'
    && ($indexes('newsletter')['idx_newsletter_state'] ?? '') === 'state,scheduled_at');
$types = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'newsletter']);
check('A9 newsletter: blocks MEDIUMTEXT, secret VARCHAR(64), the state times, redirect_to, is_template, links_until',
    ($types['blocks'] ?? '') === 'mediumtext' && ($types['secret'] ?? '') === 'varchar(64)' && ($types['redirect_to'] ?? '') === 'varchar(254)'
    && isset($types['links_until'], $types['scheduled_at'], $types['send_started_at'], $types['sent_at'], $types['closed_at'], $types['is_template'], $types['kind'], $types['source_key'], $types['source_parameters'], $types['preheader']),
    json_encode($types));
$rtypes = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'newsletter_recipient']);
check('A10 newsletter_recipient: reference VARCHAR(128), placeholder_values TEXT, outbox_source VARCHAR(128), anonymized_at (decision 15)',
    ($rtypes['reference'] ?? '') === 'varchar(128)' && ($rtypes['placeholder_values'] ?? '') === 'text' && ($rtypes['outbox_source'] ?? '') === 'varchar(128)' && isset($rtypes['anonymized_at']),
    json_encode($rtypes));
$fks = $db->fetchFirstColumn("SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'newsletter%' AND REFERENCED_TABLE_NAME IS NOT NULL", [$dbName]);
check('A11 no foreign key (newsletter_id is a plain column)', $fks === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A12 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'), trim($out));
$before = glob($package . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Newsletter\\Migrations']);
$after = glob($package . '/res/migrations/Version*.php');
foreach (array_diff($after, $before) as $stray) { @unlink($stray); }   // never leave a generated file behind
check('A13 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && $after === $before, trim($out));
check('A14 the migration is expand-only: no DROP outside down()', (function () use ($package): bool {
    foreach (glob($package . '/res/migrations/Version*.php') as $file) {
        $s = (string) file_get_contents($file);
        if (substr_count(substr($s, 0, (int) strpos($s, 'function down')), 'DROP') !== 0) { return false; }
    }
    return true;
})());

// ── E. entities ──────────────────────────────────────────────────────────

echo "E. Entities (round trip, views, unique keys)\n";
$now = new DateTimeImmutable('2026-12-04 10:00:00');
$nl  = new Newsletter('  Woche 49  ', SubscriberSource::KEY, RecipientSource::MARKETING, 'max.muster', $now);
$em->persist($nl);
$em->flush();
$nlId = (int) $nl->getId();
$em = $wireDi();
/** @var Newsletter $loaded */
$loaded = $em->getRepository(Newsletter::class)->find($nlId);
check('E1 a new newsletter is a draft with its own 64-hex secret, empty blocks and parameters, trimmed title',
    $loaded instanceof Newsletter && $loaded->getState() === 'draft' && $loaded->getTitle() === 'Woche 49' && $loaded->getBlocks() === []
    && $loaded->getSourceParameters() === [] && $loaded->getKind() === 'marketing' && !$loaded->isTemplate() && !$loaded->isTestSend()
    && preg_match('/^[0-9a-f]{64}$/', (string) $db->fetchOne('SELECT secret FROM newsletter WHERE id = ?', [$nlId])) === 1);
$view = $loaded->view();
check('E2 view(): the NewsletterView of the row, no secret in it',
    $view->id === $nlId && $view->state === 'draft' && $view->sourceKey === 'subscribers' && $view->kind === 'marketing' && !$view->isTestSend
    && !str_contains(serialize($view), (string) $db->fetchOne('SELECT secret FROM newsletter WHERE id = ?', [$nlId])));
check('E3 tokens() derives from the stored secret: a token minted before the reload matches after it',
    $loaded->tokens()->matches($nl->tokens()->token(7, 'link'), 'link'));
check('E4 a second newsletter gets another secret', (new Newsletter('x', 'subscribers', 'marketing', 'x', $now))->tokens()->token(7, 'link') !== $loaded->tokens()->token(7, 'link'));
check('E5 a newsletter of an unknown kind is refused', caught(fn() => new Newsletter('x', 'subscribers', 'promo', 'x', $now), \InvalidArgumentException::class) !== null);

$r1 = new NewsletterRecipient($nlId, new RecipientCandidate('Anna@Example.ch', 'Anna Muster', 'de', 'abo:1', ['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna']), $now);
$r2 = new NewsletterRecipient($nlId, new RecipientCandidate('anna@example.ch', 'Anna Muster', 'de', 'abo:2'), $now);
$r3 = new NewsletterRecipient($nlId, new RecipientCandidate('bert@example.ch', excludedReason: 'Lieferung pausiert'), $now);
$em->persist($r1); $em->persist($r2); $em->persist($r3);
$em->flush();
$em = $wireDi();
/** @var NewsletterRecipient $l1 */
$l1 = $em->getRepository(NewsletterRecipient::class)->find((int) $r1->getId());
$v1 = $l1->view();
check('E6 a recipient row keeps the snapshot: e-mail, name, language, reference, values; pending without an excluded reason',
    $v1->newsletterId === $nlId && $v1->email === 'Anna@Example.ch' && $v1->name === 'Anna Muster' && $v1->language === 'de'
    && $v1->reference === 'abo:1' && $v1->values === ['vorname' => 'Anna', 'briefanrede' => 'Liebe Anna'] && $v1->state === 'pending' && $v1->excludedReason === null);
$v3 = $em->getRepository(NewsletterRecipient::class)->find((int) $r3->getId())->view();
check('E7 a candidate with an excluded reason is frozen as excluded with it; empty values stored as an object', $v3->state === 'excluded' && $v3->excludedReason === 'Lieferung pausiert'
    && $v3->values === [] && $db->fetchOne('SELECT placeholder_values FROM newsletter_recipient WHERE id = ?', [$r3->getId()]) === '{}');
check('E8 one address with two references is two rows (two subscriptions, two mails)', (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND email = ?', [$nlId, 'anna@example.ch']) === 2);
$insertDup = fn(string $table, array $row) => caught(fn() => $db->insert($table, $row), \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class) !== null;
check('E9 the dedupe key holds in the database case-insensitively: (newsletter, ANNA@EXAMPLE.CH, abo:1) is refused',
    $insertDup('newsletter_recipient', ['newsletter_id' => $nlId, 'email' => 'ANNA@EXAMPLE.CH', 'name' => '', 'language' => '', 'reference' => 'abo:1',
        'placeholder_values' => '{}', 'state' => 'pending', 'reason' => '', 'outbox_source' => '', 'created_at' => '2026-12-04 10:00:00']));

$em->persist(new NewsletterExclusion($nlId, 'Bert@Example.ch', '', 'max.muster', $now));
$em->persist(new NewsletterSubscriber('Anna@Example.ch', 'Anna Muster', 'de', 'CSV-Import Kundenliste', $now, 'max.muster', $now));
$em->persist(new NewsletterSubscriber('carla@example.ch', 'Carla', '', 'Anmeldeformular', null, 'max.muster', $now));
$gone = new NewsletterSubscriber('dora@example.ch', 'Dora', '', 'Anmeldeformular', null, 'max.muster', $now);
$gone->unsubscribe($now);
$em->persist($gone);
$em->persist(new NewsletterSubscriber('emil@example.ch', 'Emil', 'fr', 'Messe', null, 'max.muster', $now));
$em->persist(new NewsletterSuppression('Carla@Example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:' . $nlId, $now));
$em->flush();
$em = $wireDi();
check('E10 exclusion and subscriber store the e-mail lower-cased; the subscriber keeps consent source and time',
    $db->fetchOne('SELECT email FROM newsletter_exclusion') === 'bert@example.ch'
    && $db->fetchAssociative("SELECT email, consent_source, consent_at, state FROM newsletter_subscriber WHERE email = 'anna@example.ch'")
        === ['email' => 'anna@example.ch', 'consent_source' => 'CSV-Import Kundenliste', 'consent_at' => '2026-12-04 10:00:00', 'state' => 'active']);
check('E11 unsubscribe(): state unsubscribed with its time, idempotent (the first time stays)',
    $gone->getState() === 'unsubscribed' && $gone->getUnsubscribedAt() == $now
    && (function () use ($gone): bool { $gone->unsubscribe(new DateTimeImmutable('2027-01-01')); return $gone->getUnsubscribedAt()->format('Y') === '2026'; })());
check('E12 one subscriber and one suppression row per address, case-insensitively',
    $insertDup('newsletter_subscriber', ['email' => 'CARLA@example.ch', 'name' => '', 'language' => '', 'state' => 'active', 'consent_source' => '', 'created_at' => '2026-12-04 10:00:00', 'created_by' => 'x', 'updated_at' => '2026-12-04 10:00:00'])
    && $insertDup('newsletter_suppression', ['email' => 'CARLA@EXAMPLE.CH', 'reason' => 'unsubscribed', 'origin' => 'x', 'created_at' => '2026-12-04 10:00:00'])
    && $insertDup('newsletter_exclusion', ['newsletter_id' => $nlId, 'email' => 'BERT@example.ch', 'reference' => '', 'created_at' => '2026-12-04 10:00:00', 'created_by' => 'x']));
$undeliverable = new NewsletterSuppression('x@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'backend', $now);
$unsubscribed  = new NewsletterSuppression('y@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1', $now);
check('E13 suppression rule (decision 13): undeliverable suppresses every kind, unsubscribed marketing only; an unknown reason refused',
    $undeliverable->suppresses('marketing') && $undeliverable->suppresses('service') && $unsubscribed->suppresses('marketing') && !$unsubscribed->suppresses('service')
    && caught(fn() => new NewsletterSuppression('z@example.ch', 'bounced', 'x', $now), \InvalidArgumentException::class) !== null);

// ── F. the built-in source ───────────────────────────────────────────────

echo "F. The source `subscribers` (through the registry, as the freeze will call it)\n";
$candidates = iterator_to_array(RecipientSources::fromModules(DI::getModuleManager())->get('subscribers')->recipients([]), false);
check('F1 the active subscribers in id order — the unsubscribed one is not among them',
    array_map(fn(RecipientCandidate $c) => $c->email, $candidates) === ['anna@example.ch', 'carla@example.ch', 'emil@example.ch'],
    json_encode(array_map(fn(RecipientCandidate $c) => $c->email, $candidates)));
check('F2 a candidate carries name and language, reference \'\', no values, no excluded reason',
    $candidates[0]->name === 'Anna Muster' && $candidates[0]->language === 'de' && $candidates[2]->language === 'fr'
    && $candidates[0]->reference === '' && $candidates[0]->values === [] && $candidates[0]->excludedReason === null);
check('F3 the suppressed address (carla, undeliverable) is still yielded — suppression is applied at the freeze, for every source alike (decision 13)',
    ($candidates[1]->email ?? '') === 'carla@example.ch' && $candidates[1]->excludedReason === null);
check('F4 recipients() is lazy (a generator) and asks no session or request', RecipientSources::fromModules(DI::getModuleManager())->get('subscribers')->recipients([]) instanceof \Generator
    && !preg_match('/getRequest|getAuthService|\$_SESSION|\$_SERVER/', (string) file_get_contents($package . '/src/Source/SubscriberSource.php')));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
