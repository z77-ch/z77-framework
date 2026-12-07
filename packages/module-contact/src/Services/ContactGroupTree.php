<?php

namespace Z77\Module\Contact\Services;

use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Shared\Tree\TreeService;

/**
 * The contact-group tree as one read model over ALL groups (a small set — one query,
 * {@see \Z77\Module\Contact\Repositories\ContactGroupRepository::tree()}): the rows in tree order
 * with their depth, a group's path, its subtree. Pure — no database, no request — so the harness
 * checks it offline (`tests/module-contact.php` I) and the screens, the service, the validator
 * and the newsletter source ask the same thing.
 *
 * Deliberately five questions and nothing else (contact-groups-bauplan.md §5): «has sub-groups»
 * is `count(subtreeIds($id)) > 1`, «would be a cycle» is `in_array($parent, subtreeIds($id))`,
 * the parent select is `rows()` without `subtreeIds($id)`.
 *
 * The tree order and the ancestor chain are the same ~20 lines of glue over the shared
 * {@see TreeService} that module-article's `ProductGroupTree` carries — kept LOCAL on purpose
 * (plan D9: a `packages/kernel/shared` change makes the test runs wide, TEST-RUN-001); the
 * extraction into `TreeService` is pending in tree.md.
 */
final class ContactGroupTree
{
    public const PATH_SEPARATOR = ' › ';

    /** @var array<int, ContactGroup> id → group */
    private array $byId = [];

    /** @var list<array{group: ContactGroup, depth: int}>|null */
    private ?array $rows = null;

    private readonly TreeService $tree;

    /** @param list<ContactGroup> $groups every group (saved — with an id) */
    public function __construct(array $groups)
    {
        $this->tree = new TreeService();
        foreach ($groups as $group) {
            if ($group->getId() !== null) {
                $this->byId[$group->getId()] = $group;
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->byId === [];
    }

    public function find(int $id): ?ContactGroup
    {
        return $this->byId[$id] ?? null;
    }

    /**
     * Every group in tree order — roots by `sortKey`, each followed by its subtree — with its
     * depth (root = 0). A group whose parent is missing (cannot happen with the foreign key)
     * is shown as a root rather than lost.
     *
     * @return list<array{group: ContactGroup, depth: int}>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $nodes = array_values($this->byId);
        $rows  = [];
        $roots = array_filter($nodes, fn(ContactGroup $g) => $g->getParentId() === null || !isset($this->byId[$g->getParentId()]));
        foreach ($this->tree->sort($roots) as $root) {
            $rows[] = ['group' => $root, 'depth' => 0];
            foreach ($this->tree->descendants($nodes, $root) as $entry) {
                $rows[] = ['group' => $entry['node'], 'depth' => $entry['depth'] + 1];
            }
        }

        return $this->rows = $rows;
    }

    /**
     * «Kunden › Schweiz › Deutsch» — how a group is shown wherever it stands alone (plan D8: the
     * newsletter select, the delete confirmation); '' for an unknown id.
     */
    public function path(int $id): string
    {
        $names = [];
        for ($group = $this->find($id), $guard = 64; $group !== null && $guard-- > 0; $group = $this->find((int) $group->getParentId())) {
            array_unshift($names, $group->getName());
            if ($group->getParentId() === null) {
                break;
            }
        }

        return implode(self::PATH_SEPARATOR, $names);
    }

    /**
     * $id and every group below it, $id first — what a chosen group includes wherever it is
     * chosen (counts, the newsletter parameter); [] for an unknown id.
     *
     * @return list<int>
     */
    public function subtreeIds(int $id): array
    {
        $root = $this->find($id);
        if ($root === null) {
            return [];
        }
        $ids = [$id];
        foreach ($this->tree->descendants(array_values($this->byId), $root) as $entry) {
            $ids[] = (int) $entry['node']->getId();
        }

        return $ids;
    }
}
