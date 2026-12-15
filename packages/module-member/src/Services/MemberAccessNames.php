<?php

namespace Z77\Module\Member\Services;

use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Auth\AccessNameResolver;

/** The name behind a member id of the sign-in log: the person, else the company, else the address. */
final class MemberAccessNames implements AccessNameResolver
{
    private MemberAccounts $accounts;

    public function __construct()
    {
        $this->accounts = new MemberAccounts(new UnifiedEntityManager(new DataSourceResolver(['file' => 'File'])));
    }

    public function nameOf(string $id): ?string
    {
        $account = $this->accounts->findById($id);
        if ($account === null) {
            return null;
        }

        return trim($account->getFirstName() . ' ' . $account->getLastName()) ?: ($account->getCompany() ?: $account->getEmail());
    }
}
