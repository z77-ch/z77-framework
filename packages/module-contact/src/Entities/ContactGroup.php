<?php

namespace Z77\Module\Contact\Entities;

use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;
use Z77\Shared\Tree\TreeNode;

/**
 * One node of the CONTACT-GROUP TREE (contact-groups-bauplan.md §0, owner 2026-12-07) — a free
 * tree of labels the operator defines («Kunden › Schweiz › Deutsch»), managed as master data
 * under Stammdaten › Kontakte. A contact is in NONE, ONE or SEVERAL groups: the membership is the
 * link entity {@see ContactGroupMember} (n:m, plan D2), never a field of {@see Contact}.
 *
 * The shape of module-article's `ProductGroup` without what a label does not need (plan D3):
 * no `active` switch (a group no longer needed is deleted — Q1), no defaults, no `version`
 * (two fields, last write wins, like `AddressType`). Free depth, ONE forest, the name unique
 * among its SIBLINGS (plan D4, `ContactGroupValidator`).
 *
 * Placement is BY ID: the parent is a self-referencing foreign key (the database refuses to
 * delete a group that still has sub-groups), and the members point at the group's id — moving a
 * group moves its sub-groups and members with it, nothing is rewritten. The order among
 * siblings is `sortKey` ({@see TreeNode}; the shared `TreeService` appends and renumbers).
 *
 * Written only by {@see \Z77\Module\Contact\Services\ContactGroupService}.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'contact_group')]
class ContactGroup implements TreeNode
{
    public const NAME_LENGTH = 80;

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    /** null = a root of the tree. */
    #[ORM\ManyToOne(targetEntity: ContactGroup::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true)]
    private ?ContactGroup $parent = null;

    #[ORM\Column(length: self::NAME_LENGTH)]
    private string $name = '';

    /** Order among the siblings (same parent); lower first — set by the service, never from a form. */
    #[ORM\Column(name: 'sort_key')]
    private int $sortKey = 0;

    public function getId(): ?int { return $this->id; }
    public function getParent(): ?ContactGroup { return $this->parent; }
    public function getParentId(): ?int { return $this->parent?->getId(); }
    public function getName(): string { return $this->name; }
    public function getSortKey(): int { return $this->sortKey; }

    /** The name as the one save writes it — after the draft passed its validator. */
    public function rename(string $name): void
    {
        $this->name = $name;
    }

    /**
     * Hangs the group under $parent (null = root). The service checked the cycle and sets the
     * sort key at the end of the new siblings ({@see \Z77\Shared\Tree\TreeService::nextSortKey()}).
     */
    public function moveUnder(?ContactGroup $parent): void
    {
        $this->parent = $parent;
    }

    public function setSortKey(int $sortKey): void { $this->sortKey = $sortKey; }

    /**
     * Part of {@see TreeNode}, never used: the parent is a RELATION (the foreign key keeps the
     * tree whole), and an id alone cannot set it — a move goes through {@see moveUnder()}. The
     * shared `TreeService` only reads the parent id and writes sort keys.
     */
    public function setParentId(?int $parentId): void
    {
        if ($parentId !== $this->getParentId()) {
            throw new \LogicException('A contact group moves through moveUnder() — the parent is a relation, not an id');
        }
    }
}
