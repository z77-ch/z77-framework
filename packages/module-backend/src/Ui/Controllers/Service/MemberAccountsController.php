<?php
namespace Z77\Module\Backend\Ui\Controllers\Service;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Member\Ui\AccountsControllerTrait;

/**
 * Backend mount of the member accounts fragment (B7 — dms Drive pattern,
 * ADR-018): all logic and templates live in `module-member`
 * ({@see AccountsControllerTrait}); this host only mounts it under the
 * backend route + auth + shell (module default role: ADMIN). The layout is
 * pinned to `module-member` via
 * `Ui/Config/Service/memberAccountsControllerConfig.inc.php`.
 *
 * Reachable only in projects that install z77/module-member (like the Drive
 * without module-dms — the route then has no classes to load).
 *
 * URL: /backend/service/member-accounts/list.
 */

// Declared only when z77/module-member is installed (the trait comes from it): without the package
// ControllerHandler's class_exists() loads this file, finds no class and the route answers
// «not found» — never a fatal «trait not found» (reported by a client project 2026-12-05).
if (trait_exists(AccountsControllerTrait::class)) {
    class MemberAccountsController extends BackendAbstractController
    {
        use AccountsControllerTrait;
    }
}
