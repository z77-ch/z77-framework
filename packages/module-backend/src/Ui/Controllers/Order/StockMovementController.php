<?php
namespace Z77\Module\Backend\Ui\Controllers\Order;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Article\Ui\StockMovementControllerTrait;

/**
 * Backend mount of Auftragswesen › Lager › Bewegungen (P7b stage 2; ADR-018 pattern): all logic and
 * templates live in `module-article` ({@see StockMovementControllerTrait}); this host only mounts it
 * under the backend route + auth + shell (module default role: ADMIN). The layout is pinned via
 * `Ui/Config/Order/stockMovementControllerConfig.inc.php`.
 *
 * Reachable only in projects that install z77/module-article.
 *
 * URL: /backend/order/stock-movement/list.
 */
class StockMovementController extends BackendAbstractController
{
    use StockMovementControllerTrait;
}
