<?php

namespace Z77\Module\Contact\Services;

use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Module\Contact\Entities\ContactGroupMember;
use Z77\Module\Contact\Repositories\ContactGroupRepository;
use Z77\Module\Contact\Validators\ContactGroupValidator;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Tree\TreeService;

/**
 * The ONE write path of the contact-group tree and of the membership (contact-groups-bauplan.md
 * §5, owner 2026-12-07): {@see create()}, {@see update()} (rename and MOVE), {@see delete()},
 * {@see setGroups()}. A {@see ContactGroupDraft} in — no request.
 *
 *   - every save is validated FIRST ({@see ContactGroupValidator}: name unique among siblings,
 *     no cycle, the «Kürzel» unique across all groups), then written in one unit of work;
 *   - a NEW group, and a group that MOVES, goes to the END of its new siblings (the shared
 *     `TreeService`: `nextSortKey()`; the siblings it left are renumbered densely). No
 *     reordering (plan D4). Sub-groups and members follow by id — nothing is rewritten;
 *   - delete (owner Q1, 2026-12-07): a group with SUB-GROUPS is refused
 *     ({@see ContactGroupInUseException}); a group with MEMBERS is deleted — the membership rows
 *     first, then the group, in ONE transaction (no `ON DELETE CASCADE`, the repository uses
 *     none). The contacts are never touched. The number the confirmation names is
 *     `ContactGroupRepository::memberTotals()` — for a deletable group (no sub-groups) its total
 *     IS its direct count;
 *   - {@see setGroups()}: the groups of ONE contact, replaced as a set.
 *
 * A group is a label, not a field of the contact: `ContactService` is not involved, and a
 * contact's own save never writes its memberships (contact.md rule).
 */
final class ContactGroupService
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    /** @throws InvalidContactGroupException */
    public function create(ContactGroupDraft $draft): ContactGroup
    {
        $tree = $this->groups()->tree();
        $this->assertValid($draft, $tree, null);

        $group = new ContactGroup();
        $this->em->getTransaction(ContactGroup::class)->run(function () use ($group, $draft, $tree): void {
            $group->rename($draft->name);
            $group->setCode($draft->code);
            $group->moveUnder($draft->parentId > 0 ? $tree->find($draft->parentId) : null);
            $group->setSortKey($this->treeService()->nextSortKey($this->nodes($tree), $group));
            $this->em->persist($group);
        });

        return $group;
    }

    /**
     * Rename, recode and / or move. Last write wins (no version — plan D3).
     *
     * @throws ContactException             the group does not exist (any more)
     * @throws InvalidContactGroupException
     */
    public function update(int $groupId, ContactGroupDraft $draft): ContactGroup
    {
        $tree  = $this->groups()->tree();
        $group = $tree->find($groupId) ?? throw new ContactException("Contact group {$groupId} does not exist");
        $this->assertValid($draft, $tree, $group);

        $this->em->getTransaction(ContactGroup::class)->run(function () use ($group, $draft, $tree): void {
            $group->rename($draft->name);
            $group->setCode($draft->code);
            $from = $group->getParentId();
            $to   = $draft->parentId > 0 ? $draft->parentId : null;
            if ($from !== $to) {
                $nodes = $this->nodes($tree);
                $group->moveUnder($to !== null ? $tree->find($to) : null);
                $group->setSortKey($this->treeService()->nextSortKey($nodes, $group));
                // The siblings it left close the gap (dense 0..n — TreeService::renumber()).
                $this->treeService()->renumber($this->treeService()->siblingGroup($nodes, $from, null, $group->getId()));
            }
        });

        return $group;
    }

    /**
     * Deletes a group without sub-groups, with its memberships (owner Q1). A group that is gone
     * already is the outcome asked for — nothing happens.
     *
     * @throws ContactGroupInUseException it still has sub-groups
     */
    public function delete(int $groupId): void
    {
        $tree  = $this->groups()->tree();
        $group = $tree->find($groupId);
        if ($group === null) {
            return;
        }
        if (count($tree->subtreeIds($groupId)) > 1) {
            throw new ContactGroupInUseException($groupId);
        }
        $members = $this->em->getRepository(ContactGroupMember::class)->findBy(['group' => $group]);

        $this->em->getTransaction(ContactGroup::class)->run(function () use ($group, $members): void {
            foreach ($members as $member) {
                $this->em->remove($member);
            }
            $this->em->remove($group);
        });
    }

    /**
     * The groups of $contact become exactly $groupIds: the missing links are inserted, the others
     * removed, in ONE transaction; the same set again writes nothing. An id that is no group (any
     * more — deleted in the meantime) is dropped: that is the only possible outcome anyway.
     *
     * @param list<int> $groupIds
     * @throws \LogicException the contact has no id (save it first)
     */
    public function setGroups(Contact $contact, array $groupIds): void
    {
        $contactId = $contact->getId() ?? throw new \LogicException('setGroups() needs a saved contact — save it first');
        // The managed instance of this EntityManager (no query when it is already loaded): a
        // contact handed in from elsewhere must not be referenced detached by a new link.
        $managed = $this->em->getRepository(Contact::class)->find($contactId) ?? throw new \LogicException("Contact {$contactId} does not exist");
        $tree    = $this->groups()->tree();

        $wanted = [];
        foreach ($groupIds as $id) {
            if ($tree->find((int) $id) !== null) {
                $wanted[(int) $id] = true;
            }
        }
        $current = [];
        $remove  = [];
        foreach ($this->em->getRepository(ContactGroupMember::class)->findBy(['contact' => $managed]) as $member) {
            $id = (int) $member->getGroup()->getId();
            $current[$id] = true;
            if (!isset($wanted[$id])) {
                $remove[] = $member;
            }
        }
        $add = array_keys(array_diff_key($wanted, $current));
        if ($add === [] && $remove === []) {
            return;
        }

        $this->em->getTransaction(ContactGroup::class)->run(function () use ($managed, $add, $remove, $tree): void {
            foreach ($remove as $member) {
                $this->em->remove($member);
            }
            foreach ($add as $id) {
                $this->em->persist(new ContactGroupMember($managed, $tree->find($id)));
            }
        });
    }

    // ── the rules ────────────────────────────────────────────────────────

    /** @throws InvalidContactGroupException */
    private function assertValid(ContactGroupDraft $draft, ContactGroupTree $tree, ?ContactGroup $existing): void
    {
        $validator = new ContactGroupValidator($draft, $tree, $existing);
        if (!$validator->isValid()) {
            throw new InvalidContactGroupException($validator, $draft);
        }
    }

    /** @return list<ContactGroup> */
    private function nodes(ContactGroupTree $tree): array
    {
        return array_map(static fn(array $row): ContactGroup => $row['group'], $tree->rows());
    }

    private function treeService(): TreeService
    {
        return new TreeService();
    }

    private function groups(): ContactGroupRepository
    {
        return $this->em->getRepository(ContactGroup::class);
    }
}
