<?php

namespace Z77\Module\Contact\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Module\Contact\Services\ContactGroupTree;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Reads of the contact-group tree (contact-groups-bauplan.md §5). The tree is small (a handful
 * to a few hundred groups), so it is read WHOLE in one query and asked through
 * {@see ContactGroupTree}; the memberships are read as scalars in the `activeMailRows()` style —
 * no {@see \Z77\Module\Contact\Entities\ContactGroupMember} is hydrated for a count or a list of
 * ids. Doctrine-only (DQL / SQL, ADR-039 decision 8).
 */
class ContactGroupRepository extends DoctrineRepository
{
    /** Every group, as one tree — ordered by sort key, then id. ONE query. */
    public function tree(): ContactGroupTree
    {
        return new ContactGroupTree($this->em()->createQueryBuilder()
            ->select('g')->from(ContactGroup::class, 'g')
            ->orderBy('g.sortKey', 'ASC')->addOrderBy('g.id', 'ASC')
            ->getQuery()->getResult());
    }

    /**
     * How many DISTINCT contacts each group holds INCLUDING its sub-groups — the count on the
     * tree row and in the delete confirmation. A contact in a group AND in one of its sub-groups
     * (plan D6) counts ONCE: per group the union of its subtree's contact ids, not a sum of
     * direct counts (module-article's `ProductGroupTree::totals()` sums — right for an article on
     * exactly one group, wrong for n:m). ONE query over the link table; the union is built
     * bottom-up over the tree order (a group's sub-groups follow it, so walked backwards each set
     * is complete before it is merged into its parent's).
     *
     * @return array<int, int> group id → contacts (every group of $tree, 0 included)
     */
    public function memberTotals(ContactGroupTree $tree): array
    {
        $sets = [];
        foreach ($tree->rows() as $row) {
            $sets[(int) $row['group']->getId()] = [];
        }
        foreach ($this->connection()->fetchAllNumeric('SELECT contact_group_id, contact_id FROM contact_group_member') as [$groupId, $contactId]) {
            if (isset($sets[(int) $groupId])) {
                $sets[(int) $groupId][(int) $contactId] = true;
            }
        }
        foreach (array_reverse($tree->rows()) as $row) {
            $parent = $row['group']->getParentId();
            if ($parent !== null && isset($sets[$parent])) {
                $sets[$parent] += $sets[(int) $row['group']->getId()];
            }
        }

        return array_map('count', $sets);
    }

    /**
     * The groups a contact is in, ascending — the ticks of the contact dialog's section
     * «Gruppen». ONE query.
     *
     * @return list<int>
     */
    public function groupIdsOf(int $contactId): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT contact_group_id FROM contact_group_member WHERE contact_id = ? ORDER BY contact_group_id',
            [$contactId]
        ));
    }

    /**
     * The groups each of $contactIds is DIRECTLY in, ascending — the contact list's column
     * «Gruppen» for one page (owner 2026-12-09). ONE query; `[]` → `[]` without a query; a contact
     * in no group is absent.
     *
     * @param list<int> $contactIds
     * @return array<int, list<int>> contact id → group ids
     */
    public function groupIdsByContact(array $contactIds): array
    {
        if ($contactIds === []) {
            return [];
        }
        $byContact = [];
        foreach ($this->connection()->fetchAllNumeric(
            'SELECT contact_id, contact_group_id FROM contact_group_member WHERE contact_id IN (?) ORDER BY contact_id, contact_group_id',
            [array_values(array_map('intval', $contactIds))],
            [ArrayParameterType::INTEGER]
        ) as [$contactId, $groupId]) {
            $byContact[(int) $contactId][] = (int) $groupId;
        }

        return $byContact;
    }

    /**
     * The contacts in ANY of $groupIds, DISTINCT and ascending — a contact in two of them is
     * listed once. The caller passes a whole subtree (`ContactGroupTree::subtreeIds()`) when a
     * group includes its sub-groups: the newsletter source «Kontakte», parameter «Gruppe»
     * (contact-groups-bauplan.md §7). ONE query; `[]` → `[]` without a query. Inactive contacts
     * are included — filtering them is the caller's.
     *
     * @param list<int> $groupIds
     * @return list<int>
     */
    public function contactIdsIn(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT contact_id FROM contact_group_member WHERE contact_group_id IN (?) ORDER BY contact_id',
            [array_values(array_map('intval', $groupIds))],
            [ArrayParameterType::INTEGER]
        ));
    }
}
