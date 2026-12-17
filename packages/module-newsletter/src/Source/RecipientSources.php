<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The registry of recipient sources — `newsletterSources`, key ⇒ class (ADR-062 seam 1).
 *
 * ```php
 * // newsletterConfig.inc.php (the built-in one)
 * 'newsletterSources' => ['subscribers' => SubscriberSource::class],
 * // a project: override/z77/module/<its module>/src/App/Config/newsletterSourcesConfig.inc.php
 * return ['abo-delivery' => \Project\Newsletter\DeliverySource::class];
 * ```
 *
 * A bad entry fails at registration naming its origin (the `mailAttachments` pattern): the shape,
 * a kebab key, a class implementing {@see RecipientSource} with a no-arg constructor, and no key
 * declared by two different classes — which source would win is not a question for the boot
 * order. A source's `kind()` is checked when it is first used.
 *
 * A source that reads another package ({@see OptionalSource}) is asked `available()` BEFORE these checks
 * and skipped while that package is missing — its key is then simply not there (a stored one reads as an
 * unknown source, like the keys the framework had once: {@see REMOVED}).
 */
final class RecipientSources
{
    public const CONFIG_KEY = 'newsletterSources';

    /** A source key as stored on the newsletter (`source_key`). */
    public const KEY_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';
    public const KEY_LENGTH  = 64;

    /**
     * Built-in sources that are gone (ADR-063 decision 13), key => their last label: a newsletter sent
     * from one keeps its name in the lists. Their keys are free — a project may declare one.
     */
    public const REMOVED = ['contacts' => 'Kontakte', 'members' => 'Members'];

    /** @var array<string, class-string<RecipientSource>> */
    private array $classes = [];

    /** @var array<string, string> key => origin */
    private array $origins = [];

    /** @var array<string, RecipientSource> */
    private array $instances = [];

    /** @param array<string, class-string> $classesByKey key => source class (tests, or a caller that already knows them) */
    public function __construct(array $classesByKey = [])
    {
        $this->add($classesByKey, self::CONFIG_KEY);
    }

    /** The union of every module's `newsletterSources` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach (ModuleDeclarations::collect($modules, self::CONFIG_KEY) as $origin => $classesByKey) {
            $registry->add($classesByKey, $origin);
        }

        return $registry;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->classes);
    }

    public function has(string $key): bool
    {
        return isset($this->classes[$key]);
    }

    /** @throws \OutOfBoundsException an unknown key; \UnexpectedValueException a kind() that is neither marketing nor service */
    public function get(string $key): RecipientSource
    {
        if (!$this->has($key)) {
            throw new \OutOfBoundsException("No module provides the newsletter recipient source '{$key}'.");
        }
        if (!isset($this->instances[$key])) {
            $source = new ($this->classes[$key])();
            $kind   = $source->kind();
            if ($kind !== RecipientSource::MARKETING && $kind !== RecipientSource::SERVICE) {
                throw new \UnexpectedValueException($this->classes[$key] . "::kind() must return 'marketing' or 'service', got " . var_export($kind, true) . " ({$this->origins[$key]}).");
            }
            $this->instances[$key] = $source;
        }

        return $this->instances[$key];
    }

    /** «Die Empfängerquelle «x» gibt es nicht (mehr).» — why a newsletter of an unknown source is not sent. */
    public static function unknown(string $key): string
    {
        return "Die Empfängerquelle «{$key}» gibt es nicht (mehr).";
    }

    private function add(mixed $classesByKey, string $origin): void
    {
        if (!is_array($classesByKey) || ($classesByKey !== [] && array_is_list($classesByKey))) {
            throw new \RuntimeException("❌ {$origin} must be an array of key => " . RecipientSource::class . ' class.');
        }
        foreach ($classesByKey as $key => $class) {
            if (!is_string($key) || strlen($key) > self::KEY_LENGTH || preg_match(self::KEY_PATTERN, $key) !== 1) {
                throw new \RuntimeException("❌ {$origin}: source key " . var_export($key, true) . ' must be lower-case kebab of at most ' . self::KEY_LENGTH . ' characters (e.g. subscribers).');
            }
            if (!is_string($class)) {
                throw new \RuntimeException("❌ {$origin}: source '{$key}' names a non-existent class: " . var_export($class, true));
            }
            if (is_subclass_of($class, OptionalSource::class) && !$class::available()) {
                continue;   // its other package is missing: no source, not an error (§4.3 of the sources plan)
            }
            ModuleDeclarations::assertInstantiable($class, RecipientSource::class, $origin, "source '{$key}'");
            if (isset($this->classes[$key]) && $this->classes[$key] !== $class) {
                throw new \RuntimeException("❌ {$origin}: newsletter source '{$key}' is already provided by {$this->classes[$key]} ({$this->origins[$key]}).");
            }
            $this->classes[$key] = $class;
            $this->origins[$key] ??= $origin;
        }
    }
}
