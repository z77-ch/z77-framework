<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;
use Z77\Module\Newsletter\Source\OptionalSource;

/**
 * The registry of hand-overs — `signUpHandOvers`, key ⇒ class (ADR-064 decision 16, build plan §4):
 * what a confirmed sign-up request becomes.
 *
 * ```php
 * // newsletterConfig.inc.php (the built-in one)
 * 'signUpHandOvers' => ['newsletter' => NewsletterSignUp::class],
 * // a project: override/z77/module/<its module>/src/App/Config/signUpHandOversConfig.inc.php
 * return ['geschenkabo' => \Project\Shop\GiftSubscriptionSignUp::class];
 * ```
 *
 * The rules of the module's other registries: a lower-case kebab key of at most {@see KEY_LENGTH}
 * characters (the request stores it), a class implementing {@see SignUpHandOver} with a no-arg
 * constructor, no key declared by two classes; and its declarations in range — a title, a link of 1 to
 * {@see MAX_LINK_HOURS} hours, a mail cap of at least one window, each a positive number of seconds ⇒ at
 * least one mail. A bad entry fails at registration naming its origin. A class of another package
 * ({@see OptionalSource}) is skipped while that package is missing.
 */
final class SignUpHandOvers
{
    public const CONFIG_KEY = 'signUpHandOvers';

    /** The request's column `handover_key`. */
    public const KEY_LENGTH = SignUpRequestRow::KEY_LENGTH;

    /**
     * Lower-case kebab — the shape of the module's other registry keys (`NewsletterLinks::NAME_PATTERN`),
     * written here so that `SignUp\` reads nothing of the newsletter (plan S2).
     */
    public const KEY_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D';

    /** The longest validity of a link (owner Q2: 7 days); the shortest is one hour. */
    public const MAX_LINK_HOURS = 168;

    /** @var array<string, SignUpHandOver> */
    private array $handOvers = [];

    /** @var array<string, string> key => origin */
    private array $origins = [];

    /** @param array<string, class-string> $classesByKey key => hand-over class (tests, or a caller that already knows them) */
    public function __construct(array $classesByKey = [])
    {
        $this->add($classesByKey, self::CONFIG_KEY);
    }

    /** The union of every module's `signUpHandOvers` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach (ModuleDeclarations::collect($modules, self::CONFIG_KEY) as $origin => $classesByKey) {
            $registry->add($classesByKey, $origin);
        }

        return $registry;
    }

    /** The hand-over of the key; null = not registered (or its package is missing). */
    public function get(string $key): ?SignUpHandOver
    {
        return $this->handOvers[$key] ?? null;
    }

    /** @return array<string, SignUpHandOver> key => hand-over, in registration order */
    public function all(): array
    {
        return $this->handOvers;
    }

    private function add(mixed $classesByKey, string $origin): void
    {
        if (!is_array($classesByKey) || ($classesByKey !== [] && array_is_list($classesByKey))) {
            throw new \RuntimeException("❌ {$origin} must be an array of key => " . SignUpHandOver::class . ' class.');
        }
        foreach ($classesByKey as $key => $class) {
            if (!is_string($key) || strlen($key) > self::KEY_LENGTH || preg_match(self::KEY_PATTERN, $key) !== 1) {
                throw new \RuntimeException("❌ {$origin}: hand-over key " . var_export($key, true) . ' must be lower-case kebab of at most ' . self::KEY_LENGTH . ' characters (e.g. newsletter).');
            }
            if (!is_string($class)) {
                throw new \RuntimeException("❌ {$origin}: hand-over '{$key}' names a non-existent class: " . var_export($class, true));
            }
            if (is_subclass_of($class, OptionalSource::class) && !$class::available()) {
                continue;   // its other package is missing: no hand-over, not an error
            }
            ModuleDeclarations::assertInstantiable($class, SignUpHandOver::class, $origin, "hand-over '{$key}'");
            if (isset($this->handOvers[$key]) && $this->handOvers[$key]::class !== $class) {
                throw new \RuntimeException("❌ {$origin}: hand-over '{$key}' is already declared by " . $this->handOvers[$key]::class . " ({$this->origins[$key]}).");
            }
            $handOver = new $class();
            self::assertDeclarations($handOver, $key, $origin);
            $this->handOvers[$key] = $handOver;
            $this->origins[$key] ??= $origin;
        }
    }

    /** @throws \RuntimeException naming the origin */
    private static function assertDeclarations(SignUpHandOver $handOver, string $key, string $origin): void
    {
        $name = "hand-over '{$key}' (" . $handOver::class . ')';
        if (trim($handOver->title()) === '') {
            throw new \RuntimeException("❌ {$origin}: {$name} needs a title().");
        }
        $hours = $handOver->linkHours();
        if ($hours < 1 || $hours > self::MAX_LINK_HOURS) {
            throw new \RuntimeException("❌ {$origin}: {$name} declares linkHours() {$hours} — 1 to " . self::MAX_LINK_HOURS . '.');
        }
        $cap = $handOver->mailCap();
        if ($cap === []) {
            throw new \RuntimeException("❌ {$origin}: {$name} declares no mailCap() — at least one window, e.g. [86400 => 1].");
        }
        foreach ($cap as $seconds => $mails) {
            if (!is_int($seconds) || $seconds < 1 || !is_int($mails) || $mails < 1) {
                throw new \RuntimeException("❌ {$origin}: {$name} declares mailCap() " . var_export($seconds, true) . ' => ' . var_export($mails, true) . ' — seconds => mails, both at least 1.');
            }
        }
    }
}
