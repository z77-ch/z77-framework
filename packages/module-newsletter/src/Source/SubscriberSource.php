<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;

/**
 * The built-in source `subscribers` («Abonnenten»): every ACTIVE row of the installation's own
 * subscriber list. Marketing by nature — the addresses gave their consent to a newsletter, and an
 * unsubscribe takes them out: every candidate carries the basis `opt_in` (contract v1.1), and a new
 * draft of this source starts as «Werbung mit Einwilligung».
 *
 * It applies NO suppression: the suppression list is applied by the framework for every source
 * alike at the freeze and re-checked per recipient at render (ADR-062 decisions 4 and 13), so a
 * suppressed address shows in the list as excluded with its reason instead of vanishing.
 *
 * Reference '' — the e-mail is unique in the list, so it alone is the dedupe key. No parameters,
 * no placeholders of its own (the framework's `{name}` is the subscriber's name).
 */
final class SubscriberSource implements RecipientSource
{
    public const KEY = 'subscribers';

    public function label(): string
    {
        return 'Abonnenten';
    }

    public function kind(): string
    {
        return self::MARKETING;
    }

    public function parameters(): array
    {
        return [];
    }

    public function placeholders(): array
    {
        return [];
    }

    /** @return iterable<RecipientCandidate> */
    public function recipients(array $parameters): iterable
    {
        /** @var NewsletterSubscriberRepository $subscribers */
        $subscribers = DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
        foreach ($subscribers->activeRows() as $row) {
            yield new RecipientCandidate(email: $row['email'], name: $row['name'], language: $row['language'], basis: RecipientCandidate::BASIS_OPT_IN);
        }
    }
}
