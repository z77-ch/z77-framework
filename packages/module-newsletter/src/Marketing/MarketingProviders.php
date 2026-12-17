<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;
use Z77\Module\Newsletter\Source\OptionalSource;
use Z77\Module\Newsletter\Source\RecipientSources;

/**
 * The registry of address providers — `marketingAddresses`, key ⇒ class (ADR-063 decision 5): who
 * has a marketing record.
 *
 * ```php
 * // newsletterConfig.inc.php (the built-in one)
 * 'marketingAddresses' => ['contacts' => ContactAddresses::class],
 * // a project: override/z77/module/<its module>/src/App/Config/marketingAddressesConfig.inc.php
 * return ['abo' => \Project\Newsletter\AboAddresses::class];
 * ```
 *
 * The rules of {@see RecipientSources}: a kebab key (the record's `created_by` is
 * `marketing:<key>`), a class implementing {@see AddressProvider} with a no-arg constructor, no key
 * declared by two classes; a bad entry fails at registration naming its origin. A provider of
 * another package ({@see OptionalSource}) is skipped while that package is missing.
 */
final class MarketingProviders
{
    public const CONFIG_KEY = 'marketingAddresses';

    /** @var array<string, AddressProvider> */
    private array $providers = [];

    /** @var array<string, string> key => origin */
    private array $origins = [];

    /** @param array<string, class-string> $classesByKey key => provider class (tests, or a caller that already knows them) */
    public function __construct(array $classesByKey = [])
    {
        $this->add($classesByKey, self::CONFIG_KEY);
    }

    /** The union of every module's `marketingAddresses` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach (ModuleDeclarations::collect($modules, self::CONFIG_KEY) as $origin => $classesByKey) {
            $registry->add($classesByKey, $origin);
        }

        return $registry;
    }

    /** @return array<string, AddressProvider> key => provider, in registration order; [] = none available */
    public function all(): array
    {
        return $this->providers;
    }

    private function add(mixed $classesByKey, string $origin): void
    {
        if (!is_array($classesByKey) || ($classesByKey !== [] && array_is_list($classesByKey))) {
            throw new \RuntimeException("❌ {$origin} must be an array of key => " . AddressProvider::class . ' class.');
        }
        foreach ($classesByKey as $key => $class) {
            if (!is_string($key) || strlen($key) > RecipientSources::KEY_LENGTH || preg_match(RecipientSources::KEY_PATTERN, $key) !== 1) {
                throw new \RuntimeException("❌ {$origin}: provider key " . var_export($key, true) . ' must be lower-case kebab of at most ' . RecipientSources::KEY_LENGTH . ' characters (e.g. contacts).');
            }
            if (!is_string($class)) {
                throw new \RuntimeException("❌ {$origin}: provider '{$key}' names a non-existent class: " . var_export($class, true));
            }
            if (is_subclass_of($class, OptionalSource::class) && !$class::available()) {
                continue;   // its other package is missing: no provider, not an error
            }
            ModuleDeclarations::assertInstantiable($class, AddressProvider::class, $origin, "provider '{$key}'");
            if (isset($this->providers[$key]) && $this->providers[$key]::class !== $class) {
                throw new \RuntimeException("❌ {$origin}: address provider '{$key}' is already provided by " . $this->providers[$key]::class . " ({$this->origins[$key]}).");
            }
            $this->providers[$key] = new $class();
            $this->origins[$key] ??= $origin;
        }
    }
}
