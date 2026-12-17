<?php

namespace Z77\Module\Newsletter;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The registry of recipient links — `newsletterLinks`, name ⇒ `['path' => …, 'label' => …]`
 * (ADR-062 seam 3). A link is a capability page of the installation's own site for ONE recipient
 * of ONE newsletter; a block reaches it through `MailRenderContext::linkUrl($name)`, the built-in
 * button and image through a target select — never typed text.
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/newsletterLinksConfig.inc.php
 * return ['order' => ['path' => '/bestellung/{token}', 'label' => 'Bestellseite']];
 * ```
 *
 * The path is the own site: it starts with ONE `/`, holds exactly one `{token}` and nothing
 * else in braces, no whitespace, no backslash; the origin is `CANONICAL_BASE_URL`. A bad entry
 * fails at registration naming its origin; a name declared twice with a different definition
 * too. The name `mail-einstellungen` is the framework's own target ({@see ADVERTISING}) and refused.
 */
final class NewsletterLinks
{
    public const CONFIG_KEY = 'newsletterLinks';

    public const NAME_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    public const TOKEN = '{token}';

    /**
     * The fixed entry of the target select that is no declared link: the framework's page where the
     * recipient switches advertising on or off (ADR-063 decision 17). Its token has a purpose of its own,
     * so it goes through `MailRenderContext::advertisingUrl()`, never through {@see url()}.
     */
    public const ADVERTISING = 'mail-einstellungen';

    /** @var array<string, array{path: string, label: string}> */
    private array $links = [];

    /** @var array<string, string> name => origin */
    private array $origins = [];

    /** @param array<string, array{path: string, label: string}> $links (tests, or a caller that already knows them) */
    public function __construct(array $links = [])
    {
        $this->add($links, self::CONFIG_KEY);
    }

    /** The union of every module's `newsletterLinks` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach (ModuleDeclarations::collect($modules, self::CONFIG_KEY) as $origin => $links) {
            $registry->add($links, $origin);
        }

        return $registry;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->links);
    }

    public function has(string $name): bool
    {
        return isset($this->links[$name]);
    }

    /** @throws \OutOfBoundsException an unknown name */
    public function path(string $name): string
    {
        return $this->definition($name)['path'];
    }

    /** @throws \OutOfBoundsException an unknown name */
    public function label(string $name): string
    {
        return $this->definition($name)['label'];
    }

    /**
     * The absolute link: `$baseUrl` (CANONICAL_BASE_URL) + the path with `$token` in place of
     * `{token}`. The token is URL-safe by construction; it is encoded anyway.
     *
     * @throws \OutOfBoundsException an unknown name
     */
    public function url(string $name, string $baseUrl, string $token): string
    {
        return rtrim($baseUrl, '/') . str_replace(self::TOKEN, rawurlencode($token), $this->path($name));
    }

    /** @return array{path: string, label: string} */
    private function definition(string $name): array
    {
        return $this->links[$name] ?? throw new \OutOfBoundsException("No module declares the newsletter link '{$name}'.");
    }

    private function add(mixed $links, string $origin): void
    {
        if (!is_array($links) || ($links !== [] && array_is_list($links))) {
            throw new \RuntimeException("❌ {$origin} must be an array of name => ['path' => '/…/{token}', 'label' => '…'].");
        }
        foreach ($links as $name => $definition) {
            if (!is_string($name) || preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw new \RuntimeException("❌ {$origin}: link name " . var_export($name, true) . ' must be lower-case kebab (e.g. order).');
            }
            if ($name === self::ADVERTISING) {
                throw new \RuntimeException("❌ {$origin}: the link name '{$name}' is the framework's own (the page «Werbung ein- / ausschalten»).");
            }
            $path  = is_array($definition) ? ($definition['path'] ?? null) : null;
            $label = is_array($definition) ? ($definition['label'] ?? null) : null;
            if (!is_string($path) || !self::validPath($path)) {
                throw new \RuntimeException("❌ {$origin}: link '{$name}' needs a 'path' on the own site — starting with one '/', exactly one {token}, no other braces, no whitespace or backslash — got " . var_export($path, true) . '.');
            }
            if (!is_string($label) || trim($label) === '') {
                throw new \RuntimeException("❌ {$origin}: link '{$name}' needs a non-empty 'label' (shown in the target select).");
            }
            $clean = ['path' => $path, 'label' => trim($label)];
            if (isset($this->links[$name]) && $this->links[$name] !== $clean) {
                throw new \RuntimeException("❌ {$origin}: newsletter link '{$name}' is already declared differently ({$this->origins[$name]}).");
            }
            $this->links[$name] = $clean;
            $this->origins[$name] ??= $origin;
        }
    }

    private static function validPath(string $path): bool
    {
        return str_starts_with($path, '/') && !str_starts_with($path, '//')
            && substr_count($path, self::TOKEN) === 1
            && substr_count($path, '{') === 1 && substr_count($path, '}') === 1
            && preg_match('~[\s\\\\\x00-\x1F\x7F]~', $path) !== 1;
    }
}
