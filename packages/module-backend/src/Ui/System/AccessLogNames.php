<?php

namespace Z77\Module\Backend\Ui\System;

use Z77\Core\Services\ModuleManager;
use Z77\Shared\Auth\AccessLog;
use Z77\Shared\Auth\AccessNameResolver;
use Z77\Shared\Repositories\BackendUserRepository;

/**
 * Who a line of the sign-in log is about (access-log.md). A backend line carries the name it had at
 * that moment; a member or app line carries the id only, its name is asked now from the class the
 * module declares ({@see AccessNameResolver}) — once per id.
 *
 * A declaration that does not hold is logged and skipped: the log stays readable without names.
 */
final class AccessLogNames
{
    private const WORDS = [AccessLog::BACKEND => 'Benutzer', AccessLog::MEMBER => 'Mitglied', AccessLog::APP => 'App-Benutzer'];

    /** @var array<string, AccessNameResolver> realm => resolver */
    private array $resolvers = [];

    /** @var array<string, string> «realm:id» => what the row shows */
    private array $known = [];

    public function __construct(ModuleManager $modules, private BackendUserRepository $users)
    {
        foreach ($modules->getModuleKeys() as $moduleKey) {
            try {
                $sources   = $modules->getConfigExtensions($moduleKey, AccessNameResolver::CONFIG_KEY);
                $sources[] = $modules->getModuleConfig($moduleKey)?->get(AccessNameResolver::CONFIG_KEY, []) ?? [];
                foreach ($sources as $declared) {
                    foreach ((array) $declared as $realm => $class) {
                        $resolver = new $class();
                        if (!$resolver instanceof AccessNameResolver) {
                            throw new \LogicException($class . ' does not implement ' . AccessNameResolver::class);
                        }
                        $this->resolvers[(string) $realm] ??= $resolver;
                    }
                }
            } catch (\Throwable $e) {
                error_log("AccessLogNames: names of module '{$moduleKey}' not available — " . $e->getMessage());
            }
        }
    }

    /** @param array<string, mixed> $row */
    public function user(array $row): string
    {
        if (is_string($row['name'] ?? null) && $row['name'] !== '') {
            return $row['name'];
        }
        $id = (string) ($row['user'] ?? '');

        return $id === '' ? '' : $this->nameOf((string) ($row['realm'] ?? ''), $id);
    }

    /** The backend user who did it to somebody else, '' when the line names none. */
    public function actor(array $row): string
    {
        $id = (string) ($row['actor'] ?? '');

        return $id === '' ? '' : $this->nameOf(AccessLog::BACKEND, $id);
    }

    private function nameOf(string $realm, string $id): string
    {
        return $this->known[$realm . ':' . $id] ??= $this->ask($realm, $id);
    }

    private function ask(string $realm, string $id): string
    {
        $label    = (self::WORDS[$realm] ?? $realm) . ' ' . $id;
        $resolver = $this->resolvers[$realm] ?? null;
        if ($realm !== AccessLog::BACKEND && $resolver === null) {
            return $label; // nobody to ask: not the same as «gone»
        }
        try {
            $name = $realm === AccessLog::BACKEND ? $this->users->find((int) $id)?->getUsername() : $resolver->nameOf($id);
        } catch (\Throwable $e) {
            error_log("AccessLogNames: name of {$realm} {$id} not available — " . $e->getMessage());
            return $label;
        }

        return $name !== null && $name !== '' ? $name : $label . ' (gelöscht)';
    }
}
