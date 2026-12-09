<?php
namespace Z77\Module\Backend\Ui\Content;

use Z77\Shared\Entities\Content;

/**
 * One row of Webseiten › Inhalte (owner 2026-12-09, board «Inhalte» variant B): ONE content in
 * ONE language — its live copy, its open variants and its versions, gathered from the document
 * store by {@see ContentListing::entries()}. Variants and versions are no rows of their own any
 * more: the row counts the versions (they open in the window «Versionen») and names the open
 * variants; their actions are in the row's ⋮.
 *
 * A content whose live copy is gone (deleted while variants or versions stay) still has a row —
 * its title then comes from the first variant or the newest version, it has no switch and counts
 * as inactive (nothing of it is on the website), so its variants and versions stay reachable.
 */
final class ContentEntry
{
    /**
     * @param list<Content> $variants the open variants (no version), by key
     * @param list<Content> $versions the versions, newest first (the key carries the archiving time)
     * @param string $groupKey the content's group — kept per slug, the same in every language
     *        ({@see \Z77\Shared\Entities\ContentGroup}), '' = none
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $language,
        public readonly ?Content $live,
        public readonly array $variants,
        public readonly array $versions,
        public readonly string $groupKey = '',
    ) {
    }

    /** The row's id — `data-entity="content:<id>"`, the live copy's entity-CSRF key (slug.language). */
    public function id(): string
    {
        return $this->slug . '.' . $this->language;
    }

    /** The document the row shows: the live copy, else the first variant, else the newest version. */
    public function lead(): ?Content
    {
        return $this->live ?? $this->variants[0] ?? $this->versions[0] ?? null;
    }

    /** The title as the list shows it — the slug when the document has none. */
    public function title(): string
    {
        $title = $this->lead()?->getTitle() ?? '';

        return $title !== '' ? $title : $this->slug;
    }

    /** The group key ('' = none) — the content's, not the document's: every language tab shows the same. */
    public function group(): string
    {
        return $this->groupKey;
    }

    /** Shown on the website: a live copy that is switched on. */
    public function isActive(): bool
    {
        return $this->live?->isActive() ?? false;
    }

    public function blockCount(): int
    {
        return count($this->lead()?->getBlocks() ?? []);
    }

    /** The live copy's last save (ISO-8601) — '' without a live copy or a stamp. */
    public function changedAt(): string
    {
        return $this->live?->getChangedAt() ?? '';
    }

    public function changedBy(): string
    {
        return $this->live?->getChangedBy() ?? '';
    }

    /** @return list<string> */
    public function variantKeys(): array
    {
        return array_map(static fn(Content $c): string => $c->getVariant(), $this->variants);
    }

    /** The address part every row action carries: `slug=…&language=…` (the live copy: `variant=`). */
    public function query(string $variant = ''): string
    {
        return 'slug=' . rawurlencode($this->slug) . '&language=' . rawurlencode($this->language)
            . '&variant=' . rawurlencode($variant);
    }
}
