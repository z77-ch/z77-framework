<?php

namespace Z77\Module\Api\Services;

use Z77\Shared\Auth\AccessNameResolver;

/** The name behind an app user's id of the sign-in log: the linked person, else the app address. */
final class ApiAccessNames implements AccessNameResolver
{
    private ApiAppUsers $appUsers;

    public function __construct()
    {
        $this->appUsers = new ApiAppUsers();
    }

    public function nameOf(string $id): ?string
    {
        $appUser = $this->appUsers->find((int) $id);

        return $appUser === null ? null : ($this->appUsers->linkedPerson($appUser)['name'] ?? $appUser->getEmail());
    }
}
