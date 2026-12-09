<?php

namespace Z77\Module\Contact\Columns;

use Z77\Core\Services\ModuleManager;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;

/**
 * The contact-column registry (owner 2026-12-09, «Spalten»; Rule 9) — the columns OTHER modules
 * contribute to the lists of contacts, collected from their configuration like the contact roles
 * ({@see \Z77\Module\Contact\Roles\ContactRoles}): module-contact asks it and renders what it finds;
 * it names no module.
 *
 * A module declares under its config key `contactColumns` which class answers which column id:
 *
 * ```php
 * // module-debtor: debtorConfig.inc.php
 * 'contactColumns' => [
 *     'customer_number' => DebtorCustomerNumberColumn::class,
 * ],
 * ```
 *
 * A project adds one through the extension file
 * `override/z77/module/{module}/src/App/Config/contactColumnsConfig.inc.php` (the same shape,
 * `ModuleManager::getConfigExtensions()`).
 *
 * The id is `[a-z][a-z0-9_]`, 2–30 characters: the column's search key is `f_<id>` ({@see key()}),
 * its sort key the id itself — both travel in the list's address. A list that shows contacts takes
 * the columns through {@see listColumns()} (each OFF by default, `Column::$offByDefault`), its
 * repository the searched values and the sort through {@see search()}, its rows the cells through
 * {@see shown()} and `ContactRepository::columnValues()`. Users (2026-12-09): the contact list
 * (`Ui\ContactListing`) and the order list (module-order's `OrderListing`, the order's customer).
 *
 * A bad entry fails when the registry is built, naming the module. The same id twice with the SAME
 * class is one column; with another class it is a conflict. Order: module order, then declaration
 * order — the order of the columns.
 */
final class ContactColumns
{
    public const CONFIG_KEY  = 'contactColumns';
    public const KEY_PATTERN = '~^[a-z][a-z0-9_]{1,29}$~';

    /** @var array<string, class-string<ContactColumnInterface>|ContactColumnInterface> id → class (or an instance — a harness hands one) */
    private array $entries = [];

    /** @var array<string, ContactColumnInterface> id → instance, built on first use */
    private array $instances = [];

    /** @param array<string, class-string|ContactColumnInterface> $columnsById id → column class (or instance) */
    public function __construct(array $columnsById = [])
    {
        $this->addAll($columnsById, self::CONFIG_KEY);
    }

    /** The union of every module's `contactColumns` and their extension files. */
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

            foreach ($sources as $origin => $columnsById) {
                $registry->addAll($columnsById, $origin);
            }
        }

        return $registry;
    }

    /** The search key of column $id in a list — `f_<id>`; its chooser id too. */
    public static function key(string $id): string
    {
        return 'f_' . $id;
    }

    /** @return array<string, ContactColumnInterface> id → column, in registration order */
    public function all(): array
    {
        $columns = [];
        foreach (array_keys($this->entries) as $id) {
            $columns[$id] = $this->column($id);
        }

        return $columns;
    }

    /**
     * The list columns, in registration order: each a search column `f_<id>` that sorts by `<id>`,
     * OFF by default — offered in «Spalten», shown only when the user ticks it. Empty without a
     * contributing module: the list has no such column.
     *
     * @return list<Column>
     */
    public function listColumns(): array
    {
        $columns = [];
        foreach ($this->all() as $id => $column) {
            $columns[] = Column::search(self::key($id), $column->label(), $column->width(), $id, $column->parser(),
                numeric: $column->numeric(), descendingFirst: $column->numeric(), offByDefault: true);
        }

        return $columns;
    }

    /**
     * The contributed columns $definition renders (the user's choice applied) — the ones whose
     * cells the rows need and whose values the page reads.
     *
     * @return array<string, ContactColumnInterface> id → column
     */
    public function shown(ListDefinition $definition): array
    {
        return array_filter($this->all(), static fn(string $id): bool => $definition->shows(self::key($id)), ARRAY_FILTER_USE_KEY);
    }

    /**
     * What the repository is asked for: the searched values of the contributed columns (a hidden
     * column's search is not read — `parsed()` is null) and the sort when the list is sorted by one.
     */
    public function search(ListState $state): ContactColumnSearch
    {
        $values = [];
        foreach ($this->all() as $id => $column) {
            $value = $state->parsed(self::key($id));
            if ($value !== null && $value !== '') {
                $values[$id] = $value;
            }
        }

        return new ContactColumnSearch($this->all(), $values, isset($this->entries[$state->sort]) ? $state->sort : null);
    }

    private function column(string $id): ContactColumnInterface
    {
        $entry = $this->entries[$id];

        return $this->instances[$id] ??= $entry instanceof ContactColumnInterface ? $entry : new $entry();
    }

    private function addAll(mixed $columnsById, string $origin): void
    {
        if (!is_array($columnsById) || ($columnsById !== [] && array_is_list($columnsById))) {
            throw new \RuntimeException("❌ {$origin} must be an array of column id => column class.");
        }
        foreach ($columnsById as $id => $class) {
            $this->add((string) $id, $class, $origin);
        }
    }

    private function add(string $id, mixed $class, string $origin): void
    {
        if (preg_match(self::KEY_PATTERN, $id) !== 1) {
            throw new \RuntimeException("❌ {$origin}: '{$id}' is not a valid column id ([a-z][a-z0-9_], 2–30 characters).");
        }
        if ($class instanceof ContactColumnInterface) {
            $this->entries[$id] = $class;
            return;
        }
        if (!is_string($class) || !class_exists($class)) {
            throw new \RuntimeException("❌ {$origin}: column '{$id}' names a non-existent class: " . var_export($class, true));
        }
        if (!is_subclass_of($class, ContactColumnInterface::class)) {
            throw new \RuntimeException("❌ {$origin}: column '{$id}' names {$class}, which does not implement " . ContactColumnInterface::class . '.');
        }
        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
            throw new \RuntimeException("❌ {$origin}: column '{$id}' names {$class}, which cannot be instantiated without arguments.");
        }
        $known = $this->entries[$id] ?? null;
        if ($known !== null && $known !== $class) {
            throw new \RuntimeException("❌ {$origin}: column '{$id}' is already registered by " . (is_string($known) ? $known : $known::class) . '.');
        }
        $this->entries[$id] = $class;
    }
}
