<?php

namespace Z77\Module\Financial\Ledger;

use Z77\Core\Services\ModuleManager;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The registered {@see RequiredAccountProviderInterface}s — the union of every module's config key
 * `requiredAccounts` (a list of classes) and its extension files
 * `App/Config/requiredAccountsConfig.inc.php`, the `EntryDocuments` / `OpenWorkChecks` pattern: a
 * module DECLARES, financial asks, nothing is scanned. A bad entry fails at registration, naming
 * its origin. Read by `AccountService` (owner decision 2026-12-09, «Weg 2»).
 */
final class RequiredAccounts
{
    public const CONFIG_KEY = 'requiredAccounts';

    /** @param list<RequiredAccountProviderInterface> $providers in registration order — the harness passes its own */
    public function __construct(private readonly array $providers = []) {}

    public static function fromModules(ModuleManager $modules): self
    {
        $providers = [];
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declared = $modules->getModuleConfig($moduleKey)?->get(self::CONFIG_KEY, []);
            $sources  = [];
            if ($declared !== null && $declared !== []) {
                $sources[self::CONFIG_KEY . " of module '{$moduleKey}'"] = $declared;
            }
            $sources += $modules->getConfigExtensions($moduleKey, self::CONFIG_KEY);
            foreach ($sources as $origin => $classes) {
                foreach (self::checked($classes, $origin) as $class) {
                    $providers[$class] ??= new $class();
                }
            }
        }

        return new self(array_values($providers));
    }

    /** @return list<RequiredAccountProviderInterface> */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * Every number a provider names, with the labels of the providers naming it in registration
     * order (each once). Empty numbers are dropped; whether a number is in the chart, postable or
     * active is the caller's to judge. NOTE: a numeric string key becomes an int key in PHP —
     * read the keys back with `(string)`.
     *
     * @return array<string, list<string>> account number → labels
     */
    public function labelsByNumber(UnifiedEntityManager $em): array
    {
        $labels = [];
        foreach ($this->providers as $provider) {
            $label = $provider->label();
            foreach ($provider->accountNumbers($em) as $number) {
                $number = trim((string) $number);
                if ($number === '' || in_array($label, $labels[$number] ?? [], true)) {
                    continue;
                }
                $labels[$number][] = $label;
            }
        }

        return $labels;
    }

    /** @return list<class-string<RequiredAccountProviderInterface>> */
    private static function checked(mixed $classes, string $origin): array
    {
        if (!is_array($classes) || !array_is_list($classes)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . RequiredAccountProviderInterface::class . ' classes.');
        }
        foreach ($classes as $class) {
            if (!is_string($class) || !class_exists($class)) {
                throw new \RuntimeException("❌ {$origin} names a non-existent class: " . var_export($class, true));
            }
            if (!is_subclass_of($class, RequiredAccountProviderInterface::class)) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which does not implement " . RequiredAccountProviderInterface::class . '.');
            }
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which cannot be instantiated without arguments — it reaches its services through DI.");
            }
        }

        return $classes;
    }
}
