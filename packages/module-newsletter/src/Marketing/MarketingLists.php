<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\NewsletterLinks;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The three lists a project defines for the marketing record (ADR-063 decision 4), each a config
 * key plus the extension file `App/Config/<key>Config.inc.php` of any module, key ⇒ label:
 *
 *   - `marketingInterests`     the kinds of interest (several per record);
 *   - `marketingDateLabels`    what a date of a record means (one date per label);
 *   - `marketingPeriodicities` how often the person wants mail (one per record).
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/marketingInterestsConfig.inc.php
 * return ['recipes' => 'Rezepte', 'events' => 'Anlässe'];
 * ```
 *
 * The framework ships all three empty, stores the keys and evaluates none of them. The key is what
 * a record stores: lower-case kebab, at most {@see KEY_LENGTH} characters. A bad entry fails at
 * registration naming its origin; a key declared twice with another label too.
 */
final class MarketingLists
{
    public const INTERESTS     = 'marketingInterests';
    public const DATE_LABELS   = 'marketingDateLabels';
    public const PERIODICITIES = 'marketingPeriodicities';

    /** The columns that store a key are this long. */
    public const KEY_LENGTH = 32;

    /** @var array<string, array<string, string>> config key => key => label */
    private array $lists = [self::INTERESTS => [], self::DATE_LABELS => [], self::PERIODICITIES => []];

    /** @var array<string, array<string, string>> config key => key => origin */
    private array $origins = [];

    /**
     * @param array<string, string> $interests     (tests, or a caller that already knows them)
     * @param array<string, string> $dateLabels
     * @param array<string, string> $periodicities
     */
    public function __construct(array $interests = [], array $dateLabels = [], array $periodicities = [])
    {
        $this->add(self::INTERESTS, $interests, self::INTERESTS);
        $this->add(self::DATE_LABELS, $dateLabels, self::DATE_LABELS);
        $this->add(self::PERIODICITIES, $periodicities, self::PERIODICITIES);
    }

    /** The union of every module's declarations and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $lists = new self();
        foreach ([self::INTERESTS, self::DATE_LABELS, self::PERIODICITIES] as $configKey) {
            foreach (ModuleDeclarations::collect($modules, $configKey) as $origin => $labels) {
                $lists->add($configKey, $labels, $origin);
            }
        }

        return $lists;
    }

    /** @return array<string, string> key => label, in the order declared */
    public function interests(): array
    {
        return $this->lists[self::INTERESTS];
    }

    /** @return array<string, string> key => label, in the order declared */
    public function dateLabels(): array
    {
        return $this->lists[self::DATE_LABELS];
    }

    /** @return array<string, string> key => label, in the order declared */
    public function periodicities(): array
    {
        return $this->lists[self::PERIODICITIES];
    }

    private function add(string $configKey, mixed $labels, string $origin): void
    {
        if (!is_array($labels) || ($labels !== [] && array_is_list($labels))) {
            throw new \RuntimeException("❌ {$origin} must be an array of key => 'label'.");
        }
        foreach ($labels as $key => $label) {
            if (!is_string($key) || strlen($key) > self::KEY_LENGTH || preg_match(NewsletterLinks::NAME_PATTERN . 'D', $key) !== 1) {
                throw new \RuntimeException("❌ {$origin}: key " . var_export($key, true) . ' must be lower-case kebab of at most ' . self::KEY_LENGTH . ' characters (e.g. recipes).');
            }
            if (!is_string($label) || trim($label) === '') {
                throw new \RuntimeException("❌ {$origin}: '{$key}' needs a non-empty label.");
            }
            $label = trim($label);
            if (isset($this->lists[$configKey][$key]) && $this->lists[$configKey][$key] !== $label) {
                throw new \RuntimeException("❌ {$origin}: '{$key}' is already declared with another label ({$this->origins[$configKey][$key]}).");
            }
            $this->lists[$configKey][$key] = $label;
            $this->origins[$configKey][$key] ??= $origin;
        }
    }
}
