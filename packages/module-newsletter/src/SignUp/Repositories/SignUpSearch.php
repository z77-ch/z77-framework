<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Z77\Module\Newsletter\SignUp\SignUpStatus;

/**
 * What the operator's list (Newsletter › Anmeldungen) searches for: the tab, the address, the status and what
 * the person signed up for — each but the tab optional, combined (AND). Built by
 * {@see \Z77\Module\Newsletter\SignUp\Ui\SignUpListing::search()}; read by
 * {@see SignUpRequestRepository::search()} / {@see SignUpRequestRepository::countSearch()}.
 */
final class SignUpSearch
{
    /** Columns the list can sort by — the key is the URL value, the ORDER BY is the repository's. */
    public const SORTS = ['email', 'created', 'confirmed'];

    /**
     * @param bool        $done        true: the tab «Erledigt», false: «Offen»
     * @param string|null $email       contained in the address
     * @param string|null $status      one of {@see SignUpStatus::OPEN} — the tab «Offen» only
     * @param string|null $handOverKey the request's `handover_key`
     */
    public function __construct(
        public readonly bool $done = false,
        public readonly ?string $email = null,
        public readonly ?string $status = null,
        public readonly ?string $handOverKey = null,
        public readonly string $sort = 'created',
        public readonly bool $descending = true,
    ) {
        if ($status !== null && ($done || !in_array($status, SignUpStatus::OPEN, true))) {
            throw new \InvalidArgumentException("Unknown sign-up status '{$status}'");
        }
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown sign-up sort '{$sort}'");
        }
    }
}
