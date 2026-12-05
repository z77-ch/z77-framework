<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Block\MailImage;

/**
 * Where a newsletter's content photo comes from (ADR-062 decision 11) — behind
 * {@see \Z77\Module\Newsletter\Block\MailRenderContext::image()}. The installation's answer is
 * {@see DmsImages} (the one class of this module that names module-dms); a harness may hand the
 * render pipeline its own.
 *
 * @internal
 */
interface ImageSource
{
    /**
     * The mail image of a picked document for one newsletter — derived once per newsletter, the
     * same answer for every recipient. Null = not usable as a mail image.
     */
    public function image(int $newsletterId, int $documentId): ?MailImage;

    /** Why a picked document cannot be a mail image (a German sentence for the send dialog), null = it can. Derives nothing. */
    public function refusal(int $documentId): ?string;
}
