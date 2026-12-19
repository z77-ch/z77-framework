<?php
namespace Z77\Module\Backend\Ui\Controllers\Order;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Article\Ui\StocktakeControllerTrait;

/**
 * Backend mount of Auftragswesen › Lager › Inventur (P7b stage 5; ADR-018 pattern): all logic and
 * templates live in `module-article` ({@see StocktakeControllerTrait}); this host only mounts it
 * under the backend route + auth + shell (module default role: ADMIN). The layout is pinned via
 * `Ui/Config/Order/stocktakeControllerConfig.inc.php`.
 *
 * Reachable only in projects that install z77/module-article.
 *
 * URL: /backend/order/stocktake/list.
 */
class StocktakeController extends BackendAbstractController
{
    use StocktakeControllerTrait;
}
