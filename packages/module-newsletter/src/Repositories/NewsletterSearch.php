<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\NewsletterView;

/**
 * What the list «Newsletter» asks the repository for (stage 5, `Ui\NewsletterListing`): the view
 * (the toolbar's tab, or {@see ORIGINALS} of the chooser «Aus Newsletter …»), the column searches,
 * the sort. `sourceKeys` null = no search on the source column; [] = a search no source matched (no row).
 * `states` the same for the column «Status» of that chooser, within the view's own states.
 *
 * @internal
 */
final class NewsletterSearch
{
    /** The toolbar's tabs, in order; the first is the default. */
    public const VIEWS = ['drafts', 'sending', 'sent', 'templates'];

    /** No tab: what «Aus Newsletter …» offers to copy — every newsletter that went out and every draft. */
    public const ORIGINALS = 'originals';

    /**
     * @param list<string>|null $sourceKeys
     * @param list<string>|null $states
     */
    public function __construct(
        public readonly string $view = 'drafts',
        public readonly ?string $title = null,
        public readonly ?string $subject = null,
        public readonly ?array $sourceKeys = null,
        public readonly string $sort = 'updated',
        public readonly bool $descending = true,
        public readonly ?array $states = null,
    ) {
    }

    /**
     * The view as a condition: [template flag, states] — a template is never in the three send
     * views, whatever its state.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function scope(): array
    {
        return match ($this->view) {
            'sending'   => [false, [NewsletterView::STATE_SCHEDULED, NewsletterView::STATE_SENDING]],
            'sent'      => [false, [NewsletterView::STATE_SENT, NewsletterView::STATE_CLOSED]],
            'templates' => [true, []],
            self::ORIGINALS => [false, [NewsletterView::STATE_SENT, NewsletterView::STATE_CLOSED, NewsletterView::STATE_DRAFT]],
            default     => [false, [NewsletterView::STATE_DRAFT]],
        };
    }
}
