<?php
namespace Z77\Module\Backend\Ui\Content;

use Z77\Core\DI,
    Z77\Shared\Entities\Navigation,
    Z77\Shared\Tree\TreeService
;

/**
 * The menu as the nodes of a FORM FIELD that names ONE navigation entry — the shared tree picker
 * with `name` (`Z77\Shared` `partials/treePicker`): «Verweis» of a navigation entry (owner
 * 2026-12-18, NAV-REF-PICK-001) and «Navigations-Ziel» of an URL alias (2026-12-20). WHICH entries
 * can be chosen is the caller's `$targets`; the server validates the posted id on its own (Rule 7).
 */
final class NavigationNodes
{
    /**
     * The WHOLE menu in tree order, so an entry is found by its name and shown with its path — view
     * area › render slot (only where the area has more than one) › entries, as the navigation list
     * groups them. Choosable are exactly `$targets`; everything else on the way — an area, a slot, a
     * menu without an address, an entry the caller left out — only groups (`pick: false`). Ref
     * entries are left out: they are no target and never have children. Every choosable node carries
     * its address as the note.
     *
     * @param Navigation[] $all
     * @param Navigation[] $targets
     * @return list<array{id: int|string, parent: int|string|null, name: string, note?: string, pick?: bool}>
     */
    public static function of(array $all, array $targets): array
    {
        $mm        = DI::getModuleManager();
        $tree      = new TreeService(static fn(Navigation $n) => $n->getSlot());
        $choosable = [];
        foreach ($targets as $target) {
            $choosable[$target->getId()] = true;
        }
        $entries   = array_values(array_filter($all, static fn(Navigation $e) => $e->getRef() === null));
        $nodes     = [];
        $seen      = [];
        $walk      = function (Navigation $entry, int|string $parent, int $depth) use (&$walk, &$nodes, &$seen, $entries, $choosable, $tree): void {
            $id = (int) $entry->getId();
            if (isset($seen[$id])) {
                return;
            }
            $seen[$id] = true;
            $nodes[]   = isset($choosable[$id])
                ? ['id' => $id, 'parent' => $parent, 'name' => $entry->getName(), 'note' => $entry->getUrl()]
                : ['id' => $id, 'parent' => $parent, 'name' => $entry->getName(), 'pick' => false];
            if ($depth < 20) {   // a guard against a hand-edited parent cycle, as the subnav's
                foreach ($tree->children($entries, $id) as $child) {
                    $walk($child, $id, $depth + 1);
                }
            }
        };
        $roots = static fn(callable $in): array => $tree->sort(array_filter(
            $entries,
            static fn(Navigation $e) => $e->getParentId() === null && $in($e->getSlot())
        ));

        $known = [];
        foreach ($mm->getViewAreaKeys() as $area) {
            $slots = [];
            foreach ($mm->getNavSlots($area) as $slug => $label) {
                $known[] = $slug;
                $top     = $roots(static fn(string $slot) => $slot === $slug);
                if ($top !== []) {
                    $slots[] = ['slug' => $slug, 'label' => $label, 'roots' => $top];
                }
            }
            if ($slots === []) {
                continue;
            }
            $areaId  = 'area:' . $area;
            $nodes[] = ['id' => $areaId, 'parent' => null, 'name' => $mm->getViewAreaLabel($area), 'pick' => false];
            foreach ($slots as $slot) {
                $under = $areaId;
                if (count($slots) > 1) {
                    $under   = 'slot:' . $slot['slug'];
                    $nodes[] = ['id' => $under, 'parent' => $areaId, 'name' => $slot['label'], 'pick' => false];
                }
                foreach ($slot['roots'] as $root) {
                    $walk($root, $under, 0);
                }
            }
        }
        // Roots under no registered slot (strays, legacy data) — the list shows them too — and any
        // target the walk did not reach (a parent that is gone): every target stays choosable.
        $stray = $roots(static fn(string $slot) => !in_array($slot, $known, true));
        foreach ($targets as $target) {
            if (!isset($seen[$target->getId()]) && $target->getParentId() !== null) {
                $stray[] = $target;
            }
        }
        if ($stray !== []) {
            $nodes[] = ['id' => 'area:-', 'parent' => null, 'name' => 'Ohne Bereich', 'pick' => false];
            foreach ($stray as $root) {
                $walk($root, 'area:-', 0);
            }
        }
        return $nodes;
    }
}
