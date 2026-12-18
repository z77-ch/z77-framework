<?php

namespace Z77\Module\Article\Stock;

use Z77\Core\Services\ModuleManager;

/**
 * The registry of {@see StockSourceLink}s (P7b stage 2) — the pattern of `invoicePostedListeners`
 * and `openWorkChecks`: a module DECLARES under its config key `stockSourceLinks` a list of link
 * classes; article collects the union across all modules (and every extension file
 * `App/Config/stockSourceLinksConfig.inc.php`, `ModuleManager::getConfigExtensions()`). A bad
 * entry fails at the first use, naming its origin. Two links for one source type: the first wins.
 *
 * ```php
 * // module-order: orderConfig.inc.php
 * 'stockSourceLinks' => [OrderStockSourceLink::class],
 * ```
 */
final class StockSourceLinks
{
    public const CONFIG_KEY = 'stockSourceLinks';

    /** @return array<string, StockSourceLink> source type → link, in module order */
    public static function fromModules(ModuleManager $modules): array
    {
        $links = [];
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declared = $modules->getModuleConfig($moduleKey)?->get(self::CONFIG_KEY, []);
            $sources  = [];
            if ($declared !== null && $declared !== []) {
                $sources[self::CONFIG_KEY . " of module '{$moduleKey}'"] = $declared;
            }
            $sources += $modules->getConfigExtensions($moduleKey, self::CONFIG_KEY);
            foreach ($sources as $origin => $list) {
                foreach (self::checked($list, $origin) as $class) {
                    $link = new $class();
                    $links[$link->sourceType()] ??= $link;
                }
            }
        }

        return $links;
    }

    /** @return list<class-string<StockSourceLink>> */
    private static function checked(mixed $list, string $origin): array
    {
        if (!is_array($list) || !array_is_list($list)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . StockSourceLink::class . ' classes.');
        }
        foreach ($list as $class) {
            if (!is_string($class) || !class_exists($class)) {
                throw new \RuntimeException("❌ {$origin} names a non-existent class: " . var_export($class, true));
            }
            if (!is_subclass_of($class, StockSourceLink::class)) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which does not implement " . StockSourceLink::class . '.');
            }
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which cannot be instantiated without arguments.");
            }
        }

        return $list;
    }
}
