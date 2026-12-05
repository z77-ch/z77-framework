<?php
namespace Z77\Module\Newsletter\Ui;

/**
 * Layout config for a host that mounts the newsletter fragment (ADR-018 pattern, the outbox model):
 * the host's `Ui/Config/Newsletter/newsletterControllerConfig.inc.php` delegates here (one line) and
 * pins the page body to the fragment's `listAction` template in `module-newsletter`. The window, the
 * dialogs and the menus swap that section for their own template in the trait.
 */
final class NewsletterLayout
{
    /** Namespace that owns the fragment's templates. */
    public const NS = 'Z77\\Module\\Newsletter';

    /** Template folder of the fragment (independent of the host's name). */
    public const TPL = 'Backend/NewsletterController';

    /** URL root of the backend mount (Newsletter › Newsletter): host `Newsletter/NewsletterController`. */
    public const BASE = '/backend/newsletter/newsletter';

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
