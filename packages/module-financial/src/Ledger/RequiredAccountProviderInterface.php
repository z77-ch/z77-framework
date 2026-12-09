<?php

namespace Z77\Module\Financial\Ledger;

use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The port by which a module names the ledger accounts it needs FIRMLY — the accounts its
 * configuration points at and its generated postings go to (owner decision 2026-12-09, «Weg 2»:
 * such an account cannot be switched off). `AccountService::setActive()` refuses to switch one of
 * them off, and `AccountService::activeLocks()` tells the chart of accounts which switches to
 * disable. Financial names no module (Rule 9): the classes are declared under the config key
 * `requiredAccounts` and collected by {@see RequiredAccounts}.
 *
 * ```php
 * // the owning module's config: <module>Config.inc.php
 * 'requiredAccounts' => [OwnRequiredAccounts::class],
 * ```
 *
 * Instantiated without arguments, reaching its services through DI or the EntityManager handed in.
 *
 * What to answer: the account numbers a CONFIGURED, LIVE reference of the module names and whose
 * posting would be refused if the account were inactive — a setting on the mandator record, the
 * ledger account of an active master-data row. Not an inactive referrer (an inactive bank account,
 * an inactive tax code), not a default a user may overwrite per document, not an account posted
 * only by hand. A number that is empty, unknown to the chart or a group may be answered — the
 * caller keeps only postable accounts. Lock-free reads only; MUST NOT write and MUST NOT throw for
 * an unreadable configuration (answer [] then — nothing can be told about it).
 */
interface RequiredAccountProviderInterface
{
    /** The module's user-facing name, German — «Debitoren», «MWST», «Bankkonten». Shown with the lock. */
    public function label(): string;

    /** @return list<string> the account numbers the module needs firmly; [] when none */
    public function accountNumbers(UnifiedEntityManager $em): array;
}
