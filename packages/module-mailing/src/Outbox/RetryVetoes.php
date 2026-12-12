<?php

namespace Z77\Module\Mailing\Outbox;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Mailing\Entities\OutboxMail;

/**
 * The retry-veto registry of the outbox (MAILING-RETRY-VETO-001) — the shape of the attachment
 * registry: a module DECLARES under its config key `outboxRetryVetoes` which {@see RetryVeto}
 * answers for which SOURCE PREFIX (the part of `OutboxMail::source` before the first `:`), and
 * `OutboxService::retry()` asks the veto of the failed mail's prefix before it re-queues it.
 *
 * ```php
 * // module-newsletter: newsletterConfig.inc.php
 * 'outboxRetryVetoes' => ['newsletter' => SuppressionRetryVeto::class],
 * ```
 *
 * Two additive sources per module, like `mailAttachments`: the module config key and every
 * extension file `App/Config/outboxRetryVetoesConfig.inc.php`. A prefix claimed by two classes is
 * refused. A mail without a registered prefix has no veto.
 */
final class RetryVetoes
{
    public const CONFIG_KEY = 'outboxRetryVetoes';

    /** A source prefix: lower-case kebab, as the sources write it (`newsletter`, `invoice`). */
    private const PREFIX_PATTERN = '/^[a-z][a-z0-9-]*$/';

    /** @var array<string, class-string<RetryVeto>> prefix => class */
    private array $classes = [];

    /** @var array<string, RetryVeto> */
    private array $instances = [];

    /** @param array<string, class-string> $classesByPrefix prefix => veto class (tests, or a caller that already knows them) */
    public function __construct(array $classesByPrefix = [])
    {
        $this->add($classesByPrefix, self::CONFIG_KEY);
    }

    /** The union of every module's `outboxRetryVetoes` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declared = $modules->getModuleConfig($moduleKey)?->get(self::CONFIG_KEY, []);
            $sources  = [];
            if ($declared !== null && $declared !== []) {
                $sources[self::CONFIG_KEY . " of module '{$moduleKey}'"] = $declared;
            }
            $sources += $modules->getConfigExtensions($moduleKey, self::CONFIG_KEY);
            foreach ($sources as $origin => $classesByPrefix) {
                $registry->add($classesByPrefix, $origin);
            }
        }

        return $registry;
    }

    /** The veto of the mail's source prefix, German; null = no veto registered, or no objection. */
    public function refusal(OutboxMail $mail): ?string
    {
        $prefix = strstr($mail->getSource(), ':', true);
        if ($prefix === false || !isset($this->classes[$prefix])) {
            return null;
        }

        return ($this->instances[$prefix] ??= new ($this->classes[$prefix])())->refusal($mail);
    }

    /** Everything that would fail at the first use fails here: the shape, the class, no double prefix. */
    private function add(mixed $classesByPrefix, string $origin): void
    {
        if (!is_array($classesByPrefix) || ($classesByPrefix !== [] && array_is_list($classesByPrefix))) {
            throw new \RuntimeException("❌ {$origin} must be an array of source prefix => " . RetryVeto::class . ' class.');
        }
        foreach ($classesByPrefix as $prefix => $class) {
            if (!is_string($prefix) || preg_match(self::PREFIX_PATTERN, $prefix) !== 1) {
                throw new \RuntimeException("❌ {$origin}: source prefix " . var_export($prefix, true) . ' must be lower-case kebab (e.g. newsletter).');
            }
            if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, RetryVeto::class)) {
                throw new \RuntimeException("❌ {$origin}: prefix '{$prefix}' names " . var_export($class, true) . ', which is no ' . RetryVeto::class . '.');
            }
            if (isset($this->classes[$prefix]) && $this->classes[$prefix] !== $class) {
                throw new \RuntimeException("❌ {$origin}: source prefix '{$prefix}' already has the veto {$this->classes[$prefix]}.");
            }
            $this->classes[$prefix] = $class;
        }
    }
}
