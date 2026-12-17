<?php

namespace Z77\Module\Contact\Roles;

/**
 * OPTIONAL addition to a {@see ContactRoleInterface}: the role can say in ONE query WHICH
 * contacts hold it — not only, per contact, whether one does (`state()`, several queries each).
 * A mailing asks it for a whole list at once (newsletter-sources-bauplan.md stage 2, §8: one
 * interface instead of two). A role without it is simply not offered where a list of its
 * holders is needed; module-contact still names no module.
 *
 * Instantiated like the role itself (no arguments, services through DI) — the same class
 * implements both interfaces.
 */
interface ListsContacts
{
    /**
     * The ids of the contacts holding this role NOW (e.g. an ACTIVE profile of the role's
     * module), ascending, ONE query. Whether the contact itself is active is not asked here.
     *
     * @return list<int>
     */
    public function contactIds(): array;

    /**
     * Whether holding this role IS an existing customer relationship (fixed in code, no query) —
     * «Debitor» and «Kreditor» answer true (owner 2026-12-06, Q2), a prospect role would answer
     * false. Nothing in the framework reads it since 2026-12-17 (ADR-063 decision 11: advertising
     * needs the person's yes, also for a customer); it stays until 3.0 for the classes that implement it.
     */
    public function provesCustomer(): bool;
}
