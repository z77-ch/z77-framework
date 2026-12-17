<?php
namespace Z77\Module\Backend\Ui\Controllers\Newsletter;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Newsletter\Ui\Subscribers\SubscribersControllerTrait;

/**
 * Backend mount of Newsletter › Marketing-Datensätze (ADR-062 stage 5, ADR-018 pattern): all logic and
 * templates live in `module-newsletter` ({@see SubscribersControllerTrait}); this host only mounts
 * it under the backend route + auth + shell. The layout is pinned to `module-newsletter` via
 * `Ui/Config/Newsletter/newsletterSubscribersControllerConfig.inc.php`.
 *
 * Reachable only in projects that install z77/module-newsletter.
 *
 * URL: /backend/newsletter/newsletter-subscribers/list (tab «Sperrliste»: …/blocked).
 */

// Declared only when z77/module-newsletter is installed (the trait comes from it): without the
// package ControllerHandler's class_exists() loads this file, finds no class and the route answers
// «not found» — never a fatal «trait not found».
if (trait_exists(SubscribersControllerTrait::class)) {
    class NewsletterSubscribersController extends BackendAbstractController
    {
        use SubscribersControllerTrait;
    }
}
