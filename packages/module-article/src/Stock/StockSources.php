<?php

namespace Z77\Module\Article\Stock;

use Z77\Core\Services\ModuleManager;

/**
 * The registry of {@see StockSource}s (P7b stage 4) — the pattern of {@see StockSourceLinks} and of
 * `openWorkChecks`: a module DECLARES under its config key `stockSources` a list of classes; article
 * collects the union across all modules (and every extension file
 * `App/Config/stockSourcesConfig.inc.php`, `ModuleManager::getConfigExtensions()`). A bad entry fails
 * at the first use, naming its origin. Two sources for one source type: the first wins.
 *
 * ```php
 * // module-order: orderConfig.inc.php
 * 'stockSources' => [OrderStockSource::class],
 * ```
 */
final class StockSources
{
    public const CONFIG_KEY = 'stockSources';

    /** @return array<string, StockSource> source type → source, in module order */
    public static function fromModules(ModuleManager $modules): array
    {
        $found = [];
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declared = $modules->getModuleConfig($moduleKey)?->get(self::CONFIG_KEY, []);
            $sources  = [];
            if ($declared !== null && $declared !== []) {
                $sources[self::CONFIG_KEY . " of module '{$moduleKey}'"] = $declared;
            }
            $sources += $modules->getConfigExtensions($moduleKey, self::CONFIG_KEY);
            foreach ($sources as $origin => $list) {
                foreach (self::checked($list, $origin) as $class) {
                    $source = new $class();
                    $found[$source->sourceType()] ??= $source;
                }
            }
        }

        return $found;
    }

    /** @return list<class-string<StockSource>> */
    private static function checked(mixed $list, string $origin): array
    {
        if (!is_array($list) || !array_is_list($list)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . StockSource::class . ' classes.');
        }
        foreach ($list as $class) {
            if (!is_string($class) || !class_exists($class)) {
                throw new \RuntimeException("❌ {$origin} names a non-existent class: " . var_export($class, true));
            }
            if (!is_subclass_of($class, StockSource::class)) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which does not implement " . StockSource::class . '.');
            }
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which cannot be instantiated without arguments.");
            }
        }

        return $list;
    }
}
