<?php
namespace Z77\Module\Backend\Ui\Controllers\Newsletter;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Newsletter\SignUp\Ui\SignUpsControllerTrait;

/**
 * Backend mount of Newsletter › Anmeldungen (ADR-064 stage 5, ADR-018 pattern): all logic and templates
 * live in `module-newsletter` ({@see SignUpsControllerTrait}); this host only mounts it under the backend
 * route + auth + shell. The layout is pinned to `module-newsletter` via
 * `Ui/Config/Newsletter/newsletterSignUpsControllerConfig.inc.php`; the roles per action are in `backendConfig`.
 *
 * Reachable only in projects that install z77/module-newsletter.
 *
 * URL: /backend/newsletter/newsletter-sign-ups/list (tab «Erledigt»: …/done).
 */

// Declared only when z77/module-newsletter is installed (the trait comes from it): without the
// package ControllerHandler's class_exists() loads this file, finds no class and the route answers
// «not found» — never a fatal «trait not found».
if (trait_exists(SignUpsControllerTrait::class)) {
    class NewsletterSignUpsController extends BackendAbstractController
    {
        use SignUpsControllerTrait;
    }
}
