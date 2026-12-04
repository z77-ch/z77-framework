<?php

namespace Z77\Module\Newsletter;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The registry of listeners — `newsletterListeners`, a list of classes (ADR-062 seam 4), and
 * their dispatch.
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/newsletterListenersConfig.inc.php
 * return [\Project\Newsletter\RoundListener::class];
 * ```
 *
 * **It never throws** — where it differs from the other three registries and follows
 * `AccountRemovedListeners`: an event is told after the framework's commit, so nothing a listener
 * does can undo it. A declaration that cannot be read, a class that does not hold and a listener
 * that throws are logged and skipped; the others still run. Each class is told once per event,
 * in module order. The caller (stage 3: freeze, job, close; stage 4: unsubscribe) announces only
 * after its commit.
 */
final class NewsletterListeners
{
    public const CONFIG_KEY = 'newsletterListeners';

    /** @param list<string> $classes */
    private function __construct(private array $classes)
    {
    }

    /** The union of every module's `newsletterListeners` declaration and extension files; never throws. */
    public static function fromModules(ModuleManager $modules): self
    {
        $classes = [];
        try {
            $moduleKeys = $modules->getModuleKeys();
        } catch (\Throwable $e) {
            error_log('NewsletterListeners: the modules could not be read — ' . $e->getMessage());
            $moduleKeys = [];
        }
        foreach ($moduleKeys as $moduleKey) {
            try {
                $declarations = ModuleDeclarations::collectModule($modules, $moduleKey, self::CONFIG_KEY);
            } catch (\Throwable $e) {
                error_log("NewsletterListeners: the declarations of module '{$moduleKey}' could not be read — skipped: " . $e->getMessage());
                continue;
            }
            foreach ($declarations as $origin => $list) {
                if (!is_array($list) || !array_is_list($list)) {
                    error_log("NewsletterListeners: {$origin} must be a list of " . NewsletterListener::class . ' classes — skipped.');
                    continue;
                }
                foreach ($list as $class) {
                    if (is_string($class) && $class !== '') {
                        $classes[$class] = true;
                    }
                }
            }
        }

        return new self(array_keys($classes));
    }

    /** @return list<string> in module order, each class once */
    public function classes(): array
    {
        return $this->classes;
    }

    /** Tells every listener; a failing one is logged and skipped. */
    public function announce(NewsletterEvent $event): void
    {
        foreach ($this->classes as $class) {
            try {
                ModuleDeclarations::assertInstantiable($class, NewsletterListener::class, self::CONFIG_KEY, 'a listener entry');
                (new $class())->handle($event);
            } catch (\Throwable $e) {
                error_log("NewsletterListeners: {$class} failed on '{$event->name}' — " . $e->getMessage());
            }
        }
    }
}
