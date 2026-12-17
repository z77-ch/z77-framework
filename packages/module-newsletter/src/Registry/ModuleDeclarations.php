<?php

namespace Z77\Module\Newsletter\Registry;

use Z77\Core\Services\ModuleManager;

/**
 * The two additive sources of a newsletter registry, read over every module (ADR-062: the
 * `AccountRemovedListeners::declared()` / `mailAttachments` pattern): the key in the module
 * config, then every extension file `App/Config/<key>Config.inc.php` of that module
 * (`ModuleManager::getConfigExtensions()`, override-first). A project registers its source,
 * block, link or listener in such a file under its own override path — without copying a
 * framework config (Rule 2).
 *
 * @internal shared by the registry readers of this module
 */
final class ModuleDeclarations
{
    /**
     * @return array<string, mixed> origin («newsletterSources of module 'x'», or the extension
     *         file) => what it declares, in module order; empty declarations left out
     */
    public static function collect(ModuleManager $modules, string $configKey): array
    {
        $declarations = [];
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declarations += self::collectModule($modules, $moduleKey, $configKey);
        }

        return $declarations;
    }

    /**
     * The declarations of ONE module — for a reader that skips a module whose files cannot be
     * read instead of failing (the listeners).
     *
     * @return array<string, mixed> origin => what it declares
     * @throws \RuntimeException an extension file that does not return an array
     */
    public static function collectModule(ModuleManager $modules, string $moduleKey, string $configKey): array
    {
        $declarations = [];
        $declared     = $modules->getModuleConfig($moduleKey)?->get($configKey, []);
        if ($declared !== null && $declared !== []) {
            $declarations["{$configKey} of module '{$moduleKey}'"] = $declared;
        }

        return $declarations + $modules->getConfigExtensions($moduleKey, $configKey);
    }

    /**
     * The no-arg instantiation rule of every registry here: a registered class reaches its
     * services through DI.
     *
     * @throws \RuntimeException naming the origin
     */
    public static function assertInstantiable(string $class, string $interface, string $origin, string $what): void
    {
        if (!class_exists($class)) {
            throw new \RuntimeException("❌ {$origin}: {$what} names a non-existent class: " . var_export($class, true));
        }
        if (!is_subclass_of($class, $interface)) {
            throw new \RuntimeException("❌ {$origin}: {$what} names {$class}, which does not implement {$interface}.");
        }
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
            throw new \RuntimeException("❌ {$origin}: {$what} names {$class}, which cannot be instantiated without arguments — it reaches its services through DI.");
        }
    }
}
