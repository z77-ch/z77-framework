<?php
namespace Z77\Module\Newsletter\Ui\Config;

/**
 * Layout of the module's PUBLIC pages (the unsubscribe page, the advertising page and the confirmation page
 * of the public sign-up) — deliberately minimal and
 * neutral, the member area's approach: a lean skeleton with the installation's brand mark, its
 * few styles inline, NO script (Rule 7: the page is a link and a form, nothing for a script to do)
 * and no navigation. They stay lean on purpose and work without module-frontend: the link in a
 * mail must always open. An action that should stand in the website's layout names it in its
 * CONTROLLER config (`'layoutModule' => 'frontend'`, view-layer.md LAYOUT-MODULE-001), not here.
 *
 * A project that wants its own look overrides THIS FILE whole
 * (override/z77/module/newsletter/src/Ui/Config/layoutConfig.inc.php — first FileFinder match
 * wins, no merging): its skeleton, its stylesheets. The page templates under
 * res/view/templates/Main/UnsubscribeController/, AdvertisingController/ and ConfirmationController/ are override-first the
 * same way.
 *
 * A project's own capability page (a `newsletterLinks` entry) may point its `documentTpl` at
 * `html-public-skeleton` of this namespace — the reference fixture in tests/module-newsletter.php
 * does.
 */
return [
    'documentTpl' => [
        'name'      => 'html-public-skeleton',
        'nameSpace' => 'Z77\\Module\\Newsletter',
    ],
    'styleSheets'   => [],
    'levelElements' => [
        'head' => [],
        // 'main' is intentionally absent — resolved from the current controller/action
        'body' => [],
    ],
    'javascripts' => [],
];
