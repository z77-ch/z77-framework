<?php

namespace Z77\Module\Contact\Usage;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Contact\Entities\Contact;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The registered {@see ContactUsageInterface}s — the union of every module's config key
 * `contactUsage` (a list of classes) and its extension files `App/Config/contactUsageConfig.inc.php`,
 * the `RequiredAccounts` / `ContactRoles` pattern: a module DECLARES, contact asks, nothing is
 * scanned. A bad entry fails at registration, naming its origin. Read by
 * {@see \Z77\Module\Contact\Services\ContactService::delete()} and the contact dialog's
 * «Löschen …» (owner decision 2026-12-09).
 */
final class ContactUsages
{
    public const CONFIG_KEY = 'contactUsage';

    /** @param list<ContactUsageInterface> $providers in registration order — the harness passes its own */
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

    /**
     * Why the contact cannot be deleted: every provider's reasons in registration order, each once,
     * empty ones dropped. [] = nothing documentary references it.
     *
     * @return list<string>
     */
    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        $reasons = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->blockers($em, $contactId) as $reason) {
                $reason = trim((string) $reason);
                if ($reason !== '' && !in_array($reason, $reasons, true)) {
                    $reasons[] = $reason;
                }
            }
        }

        return $reasons;
    }

    /** Every provider releases its own rows of $contact, in registration order — inside the deletion's unit of work. */
    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        foreach ($this->providers as $provider) {
            $provider->release($em, $contact);
        }
    }

    /** @return list<class-string<ContactUsageInterface>> */
    private static function checked(mixed $classes, string $origin): array
    {
        if (!is_array($classes) || !array_is_list($classes)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . ContactUsageInterface::class . ' classes.');
        }
        foreach ($classes as $class) {
            if (!is_string($class) || !class_exists($class)) {
                throw new \RuntimeException("❌ {$origin} names a non-existent class: " . var_export($class, true));
            }
            if (!is_subclass_of($class, ContactUsageInterface::class)) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which does not implement " . ContactUsageInterface::class . '.');
            }
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which cannot be instantiated without arguments — it reaches its services through DI.");
            }
        }

        return $classes;
    }
}
