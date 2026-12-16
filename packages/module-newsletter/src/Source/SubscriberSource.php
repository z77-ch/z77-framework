<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Shared\Mail\LetterSalutation;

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
 * Reference '' — the e-mail is unique in the list, so it alone is the dedupe key. No parameters.
 * One placeholder beside the framework's `{name}`: `{briefanrede}` (owner 2026-12-16) — the subscriber's
 * «Briefanrede», else the greeting of his language alone («Guten Tag»), never empty. Same name and same
 * rule ({@see LetterSalutation}) as the source «Kontakte», so one text fits both.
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
        return ['briefanrede' => 'Briefanrede des Abonnenten, sonst «Guten Tag»'];
    }

    /** @return iterable<RecipientCandidate> */
    public function recipients(array $parameters): iterable
    {
        /** @var NewsletterSubscriberRepository $subscribers */
        $subscribers = DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
        $default = DI::getI18n()->getDefaultLanguage();
        foreach ($subscribers->activeRows() as $row) {
            yield new RecipientCandidate(
                email: $row['email'],
                name: $row['name'],
                language: $row['language'],
                values: ['briefanrede' => LetterSalutation::resolve($row['letterSalutation'], '', '', '', $row['language'] ?: $default)],
                basis: RecipientCandidate::BASIS_OPT_IN,
            );
        }
    }
}
