<?php
namespace Z77\Module\Backend\Ui\Controllers\Order;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Article\Ui\StockDocumentControllerTrait;

/**
 * Backend mount of the window «Lagerbewegung» and of a stock document (P7b stage 3; ADR-018
 * pattern): all logic and templates live in `module-article` ({@see StockDocumentControllerTrait});
 * this host only mounts it under the backend route + auth + shell (module default role: ADMIN).
 * No menu entry — it is opened from Lager › Bestand and Lager › Bewegungen. The layout is pinned
 * via `Ui/Config/Order/stockDocumentControllerConfig.inc.php`.
 *
 * Reachable only in projects that install z77/module-article.
 *
 * URL: /backend/order/stock-document/add?kind=receipt.
 */
class StockDocumentController extends BackendAbstractController
{
    use StockDocumentControllerTrait;
}
