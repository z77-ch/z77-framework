<?php

namespace Z77\Module\Newsletter\SignUp\Ui;

/**
 * Layout config for the host that mounts the sign-up list (ADR-018 pattern): the host's
 * `Ui/Config/Newsletter/newsletterSignUpsControllerConfig.inc.php` delegates here (one line) and pins the
 * page body to the fragment's `listAction` template in `module-newsletter`. The tab «Erledigt», the windows
 * and the menus swap that section for their own.
 */
final class SignUpsLayout
{
    /** Namespace that owns the fragment's templates. */
    public const NS = 'Z77\\Module\\Newsletter';

    /** Template folder of the fragment (independent of the host's name). */
    public const TPL = 'Backend/SignUpsController';

    /** Module, group and controller of the backend mount (Newsletter › Anmeldungen), as a menu entry names them. */
    public const ROUTE = ['backend', 'newsletter', 'newsletter-sign-ups'];

    /** URL root of the mount: host `Newsletter/NewsletterSignUpsController`. */
    public const BASE = '/backend/newsletter/newsletter-sign-ups';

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
