<?php
namespace Z77\Module\Newsletter\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Source\SubscriberSource;

/**
 * Newsletter module — step 4 of the mail plan (ADR-062, owner 2026-12-04): newsletters built
 * from blocks in one layout, a recipient list from a source, sent through the outbox of
 * module-mailing by one job, an unsubscribe page, a subscriber list and a suppression list.
 *
 * Built in stages (`docs/03-development/newsletter-bauplan.md`). Stage 1 ships the package, the
 * entities with their migration, the four registries and the seam classes a project compiles
 * against; no routes, screens, job or rendering yet.
 *
 * THE FOUR SEAMS — each a key here plus the extension file `App/Config/<key>Config.inc.php` of
 * any module, merged over all modules (a project registers without overriding this file):
 *
 *   - `newsletterSources`   key ⇒ class implementing `Source\RecipientSource`
 *   - `newsletterBlocks`    list of classes implementing `Block\MailBlock` (type unique)
 *   - `newsletterLinks`     name ⇒ ['path' => '/…/{token}', 'label' => '…']
 *   - `newsletterListeners` list of classes implementing `NewsletterListener`
 *
 * Registering the module on an EXISTING installation is the project's step: add
 * `"Z77\\Module\\Newsletter\\": ["override/z77/module/newsletter/src/"]` to the project
 * composer.json autoload, `composer update`, `php vendor/bin/z77-db migrate`
 * (`Version20261204162334`, the five `newsletter*` tables).
 */
return [
    'viewArea'   => false,
    'moduleRole' => AuthRole::EDITOR,   // ADR-062 decision 9 (owner)

    'doctrineEntities' => [
        Newsletter::class,
        NewsletterRecipient::class,
        NewsletterExclusion::class,
        NewsletterSubscriber::class,
        NewsletterSuppression::class,
    ],

    // Seam 1 — recipient sources, key => class. The built-in one: the subscriber list.
    'newsletterSources' => [
        SubscriberSource::KEY => SubscriberSource::class,
    ],

    // Seam 2 — mail blocks, a list of classes. The built-in blocks (heading, text, image,
    // image-text, button, divider) arrive with stage 2.
    'newsletterBlocks' => [],

    // Seam 3 — recipient links, name => ['path' => '/…/{token}', 'label' => '…']. The framework's
    // own unsubscribe page is a fixed route (stage 4), not an entry here.
    'newsletterLinks' => [],

    // Seam 4 — listeners, a list of classes. None of our own.
    'newsletterListeners' => [],

    'cache' => [
        'enabled' => false,
    ],
];
