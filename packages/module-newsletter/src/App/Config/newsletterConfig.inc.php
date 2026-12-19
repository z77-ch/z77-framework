<?php
namespace Z77\Module\Newsletter\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Newsletter\Block\Builtin\ButtonBlock;
use Z77\Module\Newsletter\Block\Builtin\ColumnsBlock;
use Z77\Module\Newsletter\Block\Builtin\DividerBlock;
use Z77\Module\Newsletter\Block\Builtin\HeadingBlock;
use Z77\Module\Newsletter\Block\Builtin\ImageBlock;
use Z77\Module\Newsletter\Block\Builtin\ImageTextBlock;
use Z77\Module\Newsletter\Block\Builtin\TextBlock;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberDate;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Marketing\ContactAddresses;
use Z77\Module\Newsletter\Marketing\NewsletterSignUp;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\Source\SubscriberSource;

/**
 * Newsletter module — step 4 of the mail plan (ADR-062, owner 2026-12-04): newsletters built
 * from blocks in one layout, a recipient list from a source, sent through the outbox of
 * module-mailing by one job, an unsubscribe page, a subscriber list and a suppression list.
 *
 * Built in stages (`docs/03-development/newsletter-bauplan.md`). Stage 1 shipped the package, the
 * entities with their migration, the four registries and the seam classes a project compiles
 * against; stage 2 the rendering (`Mail\NewsletterRenderer`, the layout `emails/newsletter`, the six
 * built-in blocks), the preview and the test mail (`Mail\DraftMails`); stage 3 the sending
 * (`Sending\NewsletterSending`, the pre-send check `Sending\SendCheck`, the job `newsletter`,
 * `Newsletters::close()` / `draft()`); stage 4 the public pages and the token API (the unsubscribe
 * page `/abmelden/<token>` + its POST `/abmelden/bestaetigen/<token>`, `Newsletters::resolveToken()`,
 * `find()`, `recipients()`); stage 5 the backend screens Newsletter › Newsletter (`Ui\NewsletterControllerTrait`,
 * host `module-backend` `Newsletter/NewsletterController`, role EDITOR there) and Newsletter › Marketing-Datensätze
 * (`Ui\Subscribers`, host `Newsletter/NewsletterSubscribersController`), the menu area «Newsletter»
 * (`data/framework/routing/navigation.d/module-newsletter.json`), the dashboard entries and
 * `Newsletters::windowUrl()` / `findBySource()` (F-17).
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
 * (`Version20261204162334`, the five `newsletter*` tables; `Version20261205100000`, the test rows).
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
        NewsletterSubscriberDate::class,
        NewsletterSubscriberInterest::class,
        // The public sign-up (ADR-064, newsletter-sign-up-bauplan.md stage 1): its requests and the
        // confirmation mails counted per address. Storage only until stage 3.
        SignUpRequest::class,
        SignUpMail::class,
    ],

    // Seam 1 — recipient sources, key => class. The one built-in: the marketing records (ADR-063
    // decision 13), with the filters «Rolle» and «Gruppe» while module-contact is installed.
    'newsletterSources' => [
        SubscriberSource::KEY => SubscriberSource::class,
    ],

    // Deleting a contact (owner 2026-12-09): module-contact's registry `contactUsage` asks every
    // module. A send never blocks — its recipient rows lose the link and keep their copy; a draft's
    // exclusions of the contact go. Read only where module-contact is installed (a ::class string
    // loads nothing).
    'contactUsage' => [\Z77\Module\Newsletter\Usage\NewsletterContactUsage::class],

    // The section «Marketing» of the contact dialog (ADR-063 decision 20): module-contact's registry
    // `contactSections` asks every module. Read only where module-contact is installed, as above.
    'contactSections' => [\Z77\Module\Newsletter\Marketing\ContactMarketingSection::class],

    // «Erneut senden» on Service › Postausgang (NEWSLETTER-UNSUB-CANCEL-001): module-mailing's
    // registry `outboxRetryVetoes` asks the veto of the source prefix — a failed newsletter mail
    // to an address now on the suppression list is not sent again; a failed confirmation mail of the
    // public sign-up (ADR-064) only while its request is still open and its link valid.
    'outboxRetryVetoes' => [
        'newsletter' => \Z77\Module\Newsletter\Unsubscribe\SuppressionRetryVeto::class,
        'signup'     => \Z77\Module\Newsletter\SignUp\SignUpRetryVeto::class,
    ],

    // Seam 2 — mail blocks, a list of classes. The seven built-in ones (ADR-062 decision 2;
    // `columns` since the addendum 2026-12-06).
    'newsletterBlocks' => [
        HeadingBlock::class,
        TextBlock::class,
        ImageBlock::class,
        ImageTextBlock::class,
        ColumnsBlock::class,
        ButtonBlock::class,
        DividerBlock::class,
    ],

    // Seam 3 — recipient links, name => ['path' => '/…/{token}', 'label' => '…']. The framework's
    // own pages are fixed routes (`reservedRoutes` below), not entries here: the unsubscribe page, and
    // the advertising page, which the target select offers as `mail-einstellungen` (a name no entry may take).
    'newsletterLinks' => [],

    // Seam 4 — listeners, a list of classes. None of our own.
    'newsletterListeners' => [],

    // The project's lists for the marketing record (ADR-063 decision 4), each key => label, read by
    // `Marketing\MarketingLists` the way the seams are: the key here plus the extension file
    // `App/Config/<key>Config.inc.php` of any module. Shipped empty; the framework stores the keys
    // and evaluates none.
    'marketingInterests'     => [],
    'marketingDateLabels'    => [],
    'marketingPeriodicities' => [],

    // The texts of the page «Werbung per E-Mail» (ADR-063 decision 17): only the DEVIATION from the
    // defaults in code (`Marketing\AdvertisingTexts::DEFAULTS`, which lists the keys), key => whole
    // sentence, e.g. ['yesHeading' => 'Produktinformationen sind eingeschaltet'] — in a project's
    // extension file `App/Config/advertisingTextsConfig.inc.php` of any module.
    'advertisingTexts' => [],

    // The public sign-up (ADR-064 decision 16, newsletter-sign-up-bauplan.md §4): what a confirmed request
    // becomes, key => class implementing `SignUp\SignUpHandOver`, read by `SignUp\SignUpHandOvers` the way the
    // seams are (the key here plus the extension file `App/Config/signUpHandOversConfig.inc.php` of any module).
    // The built-in one gives the marketing record's yes. `SignUp\SignUpRequests::request()` takes a request
    // for a key (stage 3); the click on its confirmation page runs the hand-over (stage 4).
    'signUpHandOvers' => [
        'newsletter' => NewsletterSignUp::class,
    ],

    // The sentences of the sign-up's mail, page and form: only the DEVIATION from the defaults in code
    // (`SignUp\SignUpTexts::DEFAULTS`, which lists the keys and their placeholders), key => whole sentence —
    // in a project's extension file `App/Config/signUpTextsConfig.inc.php` of any module.
    'signUpTexts' => [],

    // Who has a marketing record (ADR-063 decisions 5 and 7): the address providers, key => class
    // implementing `Marketing\AddressProvider`, read the same way. The built-in one lists the active
    // contacts of module-contact (skipped while that package is not installed and registered).
    'marketingAddresses' => [
        'contacts' => ContactAddresses::class,
    ],

    // The job that sends (ADR-062 decision 7, bauplan stage 3): starts due scheduled sends (the
    // freeze), queues each sending newsletter's next chunk into the outbox — only while fewer than
    // the outbox's `batchSize` of its mails wait (chunk pacing) —, marks refused recipients, keeps
    // the outbox job queued, marks a send `sent`, closes at `links_until`. It ships a schedule: it
    // deletes nothing (jobs.md), like `creditor-intake`; a healthy pass prints nothing. The key is a
    // literal (= NewsletterJob::KEY): the deploy check reads keys without running the config.
    'jobs' => [
        'newsletter' => [
            'class'           => \Z77\Module\Newsletter\Jobs\NewsletterJob::class,
            'label'           => 'Newsletter-Versand',
            'runAs'           => AuthRole::CRON_JOB,
            'maxAttempts'     => 3,
            'defaultSchedule' => 'every:1m',
        ],
        // Retention (ADR-062 decision 15): anonymises the recipient rows of every newsletter whose
        // send ended more than 12 months ago — the counts stay, the people go. No 'defaultSchedule':
        // it removes the installation's data, so an operator switches it on in Service › Jobs
        // (jobs.md, the delete-vs-schedule rule; the ADR: «ships without a schedule»). Suggested
        // daily or weekly. Literal key (= NewsletterRetentionJob::KEY).
        'newsletter-retention' => [
            'class'       => \Z77\Module\Newsletter\Jobs\NewsletterRetentionJob::class,
            'label'       => 'Newsletter-Empfänger anonymisieren',
            'runAs'       => AuthRole::CRON_JOB,
            'maxAttempts' => 2,
        ],
        // Retention of the public sign-up (ADR-064 decision 19): deletes requests nobody confirmed 30
        // days after the submit and handed-over ones 12 months after the confirmation — never a failed
        // or interrupted one. No 'defaultSchedule', as above: it deletes. Every new request sweeps up to
        // 100 overdue ones with the same rule. Literal key (= SignUpRetentionJob::KEY).
        'signup-retention' => [
            'class'       => \Z77\Module\Newsletter\SignUp\Jobs\SignUpRetentionJob::class,
            'label'       => 'Anmeldungen aufräumen',
            'runAs'       => AuthRole::CRON_JOB,
            'maxAttempts' => 2,
        ],
    ],

    // The brand of the newsletter layout — only the DEVIATION from the defaults in code
    // (`Mail\MailEnvironment::BRAND_DEFAULTS`: primary #1a5fb4 — buttons and links —, text #222222,
    // background #f4f4f4 — around the 600 px card), hex colours, e.g. ['primary' => '#0b5394'].
    'brand' => [],

    // The unsubscribe link (ADR-062 decision 10, stage 4): two reserved routes, the token is the one
    // content slug — the paths the mail carries (Mail\NewsletterRenderer::UNSUBSCRIBE_PAGE /
    // UNSUBSCRIBE_POST; the harness fences the two in step). `/abmelden` is the stateless GET page,
    // `/abmelden/bestaetigen` (longest prefix wins) the capability POST. Literals: reserved routes are
    // global, a second module declaring the same prefix fails at boot.
    'reservedRoutes' => [
        '/abmelden' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'unsubscribe',
            'action'     => 'page',
        ],
        '/abmelden/bestaetigen' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'unsubscribe',
            'action'     => 'confirm',
        ],
        // The page where the person switches advertising on or off (ADR-063 decision 17) — the same pair:
        // `/mail-einstellungen` the stateless GET page, `/mail-einstellungen/bestaetigen` the capability POST
        // (Mail\NewsletterRenderer::ADVERTISING_PAGE / ADVERTISING_POST).
        '/mail-einstellungen' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'advertising',
            'action'     => 'page',
        ],
        '/mail-einstellungen/bestaetigen' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'advertising',
            'action'     => 'confirm',
        ],
        // The confirmation link of the public sign-up (ADR-064 decision 7) — the same pair, for every
        // hand-over, and the sign-up's ONLY reserved routes: a link in a mail must work whatever the website
        // calls its pages (SignUp\SignUpRequests::PAGE / POST).
        '/bestaetigung' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'confirmation',
            'action'     => 'page',
        ],
        '/bestaetigung/bestaetigen' => [
            'module'     => 'newsletter',
            'group'      => 'main',
            'controller' => 'confirmation',
            'action'     => 'confirm',
        ],
    ],

    // The group of the public pages — the router admits a reserved route's target only into a
    // declared group (Request::assignGroup()).
    'groupDefaults' => [
        'main' => 'unsubscribe',
    ],

    // Deviation-only (AUTH-B003): the public pages are GUEST — the recipient has no login, the token
    // is the access check inside the action. Everything else stays `moduleRole` (EDITOR).
    'controllers' => [
        'main' => [
            'UnsubscribeController' => [
                'controllerRole' => AuthRole::GUEST,
            ],
            'AdvertisingController' => [
                'controllerRole' => AuthRole::GUEST,
            ],
            'ConfirmationController' => [
                'controllerRole' => AuthRole::GUEST,
            ],
            // The default sign-up form (ADR-064 decision 21): no reserved route and no navigation seed — a
            // project links it with a navigation entry and an alias of its own.
            'SignUpController' => [
                'controllerRole' => AuthRole::GUEST,
            ],
        ],
    ],

    // The backend dashboard (ADR-052, stage 5): a send that does not move, sends with failed recipients.
    'dashboard' => [\Z77\Module\Newsletter\Dashboard\NewsletterDashboard::class],

    // Never page-cached: a page cached under one token would be served for another.
    'cache' => [
        'enabled' => false,
    ],
];
