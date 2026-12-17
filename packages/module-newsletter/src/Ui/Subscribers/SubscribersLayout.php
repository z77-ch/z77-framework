<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

/**
 * Layout config for a host that mounts the subscriber fragment (ADR-018 pattern, the order-status
 * model): the host's `Ui/Config/Newsletter/newsletterSubscribersControllerConfig.inc.php` delegates
 * here (one line) and pins the page body to the fragment's `listAction` template in
 * `module-newsletter`. The Sperrliste, the windows and the menus swap that section for their own.
 */
final class SubscribersLayout
{
    /** Namespace that owns the fragment's templates. */
    public const NS = 'Z77\\Module\\Newsletter';

    /** Template folder of the fragment (independent of the host's name). */
    public const TPL = 'Backend/SubscribersController';

    /** URL root of the backend mount (Newsletter › Marketing-Datensätze): host `Newsletter/NewsletterSubscribersController`. */
    public const BASE = '/backend/newsletter/newsletter-subscribers';

    /** @return array<string, mixed> */
    public static function config(): array
    {
        return [
            'levelElements' => [
                'body' => [
                    'main' => [[
                        'nameSpace' => self::NS,
                        'path'      => self::TPL,
                        'name'      => 'listAction',
                    ]],
                ],
            ],
        ];
    }
}
