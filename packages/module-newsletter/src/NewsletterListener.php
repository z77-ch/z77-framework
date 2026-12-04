<?php

namespace Z77\Module\Newsletter;

/**
 * Seam 4 of ADR-062 (contract v1): told what happened to a newsletter. Registered under the
 * module config key `newsletterListeners` (a list of classes), or in the extension file
 * `App/Config/newsletterListenersConfig.inc.php`; {@see NewsletterListeners} merges them.
 *
 * Rules: called after the framework's commit; a throw is logged and changes nothing. No session,
 * request or current user (cron process, backend request, or a public request without a
 * session). A listener ignores event names it does not know — new events are added without
 * breaking implementers. No-arg constructor.
 */
interface NewsletterListener
{
    public function handle(NewsletterEvent $event): void;
}
