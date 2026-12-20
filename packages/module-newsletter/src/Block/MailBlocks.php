<?php

namespace Z77\Module\Newsletter\Block;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The registry of mail blocks — `newsletterBlocks`, a list of classes (ADR-062 seam 2).
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/newsletterBlocksConfig.inc.php
 * return [\Project\Newsletter\DeliveryBlock::class];
 * ```
 *
 * A block is stateless with a no-arg constructor, so the registry builds each one once and asks
 * its `type()`: kebab, unique over all modules — a type declared by two different classes fails
 * at registration naming both origins. The same class listed twice (config and extension file)
 * counts once. The built-in blocks arrive with stage 2.
 */
final class MailBlocks
{
    public const CONFIG_KEY = 'newsletterBlocks';

    public const TYPE_PATTERN = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/';

    /** @var array<string, MailBlock> type => block */
    private array $blocks = [];

    /** @var array<string, string> type => origin */
    private array $origins = [];

    /** @param list<class-string> $classes (tests, or a caller that already knows them) */
    public function __construct(array $classes = [])
    {
        $this->add($classes, self::CONFIG_KEY);
    }

    /** The union of every module's `newsletterBlocks` declaration and extension files. */
    public static function fromModules(ModuleManager $modules): self
    {
        $registry = new self();
        foreach (ModuleDeclarations::collect($modules, self::CONFIG_KEY) as $origin => $classes) {
            $registry->add($classes, $origin);
        }

        return $registry;
    }

    /** @return list<string> the registered types, in declaration order */
    public function types(): array
    {
        return array_keys($this->blocks);
    }

    public function has(string $type): bool
    {
        return isset($this->blocks[$type]);
    }

    /** @throws \OutOfBoundsException an unknown type */
    public function get(string $type): MailBlock
    {
        return $this->blocks[$type] ?? throw new \OutOfBoundsException("No module provides the newsletter block '{$type}'.");
    }

    /**
     * The block's one sentence for the editor ({@see DescribesBlock}), '' when it has none.
     *
     * @throws \OutOfBoundsException an unknown type
     */
    public function description(string $type): string
    {
        $block = $this->get($type);

        return $block instanceof DescribesBlock ? trim($block->description()) : '';
    }

    private function add(mixed $classes, string $origin): void
    {
        if (!is_array($classes) || !array_is_list($classes)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . MailBlock::class . ' classes.');
        }
        foreach ($classes as $class) {
            if (!is_string($class)) {
                throw new \RuntimeException("❌ {$origin}: a block entry names a non-existent class: " . var_export($class, true));
            }
            ModuleDeclarations::assertInstantiable($class, MailBlock::class, $origin, 'a block entry');
            /** @var MailBlock $block */
            $block = new $class();
            $type  = $block->type();
            if (preg_match(self::TYPE_PATTERN, $type) !== 1) {
                throw new \RuntimeException("❌ {$origin}: {$class}::type() must be lower-case kebab, got " . var_export($type, true) . '.');
            }
            if (isset($this->blocks[$type])) {
                if ($this->blocks[$type]::class !== $class) {
                    throw new \RuntimeException("❌ {$origin}: newsletter block type '{$type}' is already provided by " . $this->blocks[$type]::class . " ({$this->origins[$type]}).");
                }
                continue;
            }
            $this->blocks[$type]  = $block;
            $this->origins[$type] = $origin;
        }
    }
}
