<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Entities\ProductGroup;
use Z77\Module\Article\Repositories\ProductGroupRepository;
use Z77\Module\Article\Services\ArticleService;
use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\Repositories\StocktakeRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Money\Money;

/**
 * THE list of a stocktake (P7b stage 5, p7b-stock-plan.md §6.3) — for the window, both prints, the
 * closing and the list screen.
 *
 *   - OPEN: read live. Listed are the active articles that keep stock in the scope, an INACTIVE one
 *     only while it had stock at the count time (it must be countable away), and everything counted
 *     already. So an article that starts keeping stock between opening and closing is on the list.
 *     The expected quantity is the journal's sum up to the count time — movements after it do not
 *     matter, the differences another stocktake booked at the SAME count time are part of it;
 *   - CLOSED or discarded: the frozen lines alone.
 */
final class StocktakeReader
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    public function sheet(Stocktake $stocktake): StocktakeSheet
    {
        $currency = ArticleService::currency();
        if (!$stocktake->isOpen()) {
            return new StocktakeSheet($this->stocktakes()->frozenRows((int) $stocktake->getId(), $currency), $currency);
        }

        return $this->live((int) $stocktake->getId(), $stocktake->coversAll() ? null : $this->groupIds($stocktake->getScopeGroup()), $stocktake->getCountTime());
    }

    /**
     * The list a stocktake of this scope and count time would have — before it is opened.
     *
     * @param list<int>|null $groupIds null = all stock articles
     */
    public function preview(?array $groupIds, \DateTimeImmutable $countTime): StocktakeSheet
    {
        return $this->live(0, $groupIds, $countTime);
    }

    /** @return list<int> the group and everything below it, as the tree stands today; a deleted group: none */
    public function groupIds(?ProductGroup $group): array
    {
        /** @var ProductGroupRepository $groups */
        $groups = $this->em->getRepository(ProductGroup::class);

        return $group === null ? [] : $groups->tree()->subtreeIds((int) $group->getId());
    }

    /** @param list<int>|null $groupIds */
    private function live(int $stocktakeId, ?array $groupIds, \DateTimeImmutable $countTime): StocktakeSheet
    {
        $currency = ArticleService::currency();
        $articles = $this->stocktakes()->liveArticles($stocktakeId, $groupIds);
        // All articles: one sum over the journal, no list of ids; a group: its variants only.
        $stock    = (new StockFigures($this->em))->onHandAt($countTime, $groupIds === null ? null : array_column($articles, 'variant_id'));
        $rows     = [];
        foreach ($articles as $article) {
            $expected = $stock[$article['variant_id']] ?? 0;
            if (!$article['active'] && $expected === 0 && $article['counted'] === null) {
                continue;
            }
            $rows[] = new StocktakeRow(
                $article['variant_id'],
                $article['number'],
                $article['name'],
                $article['unit'],
                $expected,
                $article['counted'],
                $article['cost_price'] !== null ? Money::fromDecimal($article['cost_price'], $currency) : null,
            );
        }

        return new StocktakeSheet($rows, $currency);
    }

    private function stocktakes(): StocktakeRepository
    {
        return $this->em->getRepository(Stocktake::class);
    }
}
