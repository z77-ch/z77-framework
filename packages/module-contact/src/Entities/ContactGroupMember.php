<?php

namespace Z77\Module\Contact\Entities;

use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;

/**
 * «Contact X is in group Y» — the n:m membership of the contact-group tree as a LINK ENTITY
 * (contact-groups-bauplan.md D2), the `ContactAddress` shape this module already has:
 *
 *   - not a `ManyToMany` and not a collection on {@see Contact}: the contact stays untouched (a
 *     collection would have to be emptied in `__clone()` like `addresses` and ride along in every
 *     contact flush), and the table needs a mapping — an unmapped table is proposed as a DROP by
 *     `z77-db diff`;
 *   - no inverse side on either end; the reads are scalar SQL in
 *     {@see \Z77\Module\Contact\Repositories\ContactGroupRepository};
 *   - unique on (contact, group): a contact is in a group once. Two saves of one contact at the
 *     same moment can both insert the same pair — the index refuses the second (contact.md,
 *     known issue CONTACT-GROUP-RACE-001).
 *
 * A contact may be in a group AND in one of its sub-groups (plan D6) — every read counts DISTINCT
 * contacts. Constructor only, no setters: a membership is added or removed, never changed.
 * Written only by {@see \Z77\Module\Contact\Services\ContactGroupService}.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'contact_group_member')]
#[ORM\UniqueConstraint(name: ContactGroupMember::UNIQUE_CONTACT_GROUP, columns: ['contact_id', 'contact_group_id'])]
class ContactGroupMember
{
    /** The unique index on (contact, group). */
    public const UNIQUE_CONTACT_GROUP = 'uniq_contact_group_member';

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(name: 'contact_id', nullable: false)]
    private Contact $contact;

    #[ORM\ManyToOne(targetEntity: ContactGroup::class)]
    #[ORM\JoinColumn(name: 'contact_group_id', nullable: false)]
    private ContactGroup $group;

    public function __construct(Contact $contact, ContactGroup $group)
    {
        $this->contact = $contact;
        $this->group   = $group;
    }

    public function getId(): ?int { return $this->id; }
    public function getContact(): Contact { return $this->contact; }
    public function getGroup(): ContactGroup { return $this->group; }
}
