<?php

namespace Z77\Module\Contact\Services;

/**
 * A group that still has SUB-GROUPS is not deleted (contact-groups-bauplan.md Q1: «zuerst die
 * Untergruppen verschieben oder löschen») — members alone never refuse a delete; they lose the
 * group, the contacts stay.
 */
final class ContactGroupInUseException extends ContactException
{
    public function __construct(
        public readonly int $groupId,
        ?\Throwable $previous = null,
    ) {
        parent::__construct("Contact group {$groupId} still has sub-groups — move or delete them first", 0, $previous);
    }
}
