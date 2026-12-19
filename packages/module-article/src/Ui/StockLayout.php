<?php
namespace Z77\Module\Article\Ui;

/**
 * Layout configs for the hosts that mount the two stock screens of P7b stage 2 (ADR-018 pattern, as
 * {@see ArticleLayout}): Auftragswesen › Lager › Bestand (`StockControllerTrait`) and › Bewegungen
 * (`StockMovementControllerTrait`). Each host's `Ui/Config/Order/…ControllerConfig.inc.php`
 * delegates here (one line) and pins the page body to the fragment's `listAction` template in
 * `module-article`.
 */
final class StockLayout
{
    /** Namespace that owns the fragments' templates. */
    public const NS = 'Z77\Module\Article';

    /** URL root of Lager › Bestand. */
    public const BASE = '/backend/order/stock';

    /** URL root of Lager › Bewegungen. */
    public const MOVEMENTS_BASE = '/backend/order/stock-movement';

    /** URL root of Lager › Inventur (P7b stage 5, `StocktakeControllerTrait`). */
    public const STOCKTAKE_BASE = '/backend/order/stocktake';

    /** @return array<string, mixed> Lager › Bestand */
    public static function config(): array
    {
        return self::pinned('Backend/StockController');
    }

    /** @return array<string, mixed> Lager › Bewegungen */
    public static function movements(): array
    {
        return self::pinned('Backend/StockMovementController');
    }

    /** @return array<string, mixed> Lager › Inventur */
    public static function stocktakes(): array
    {
        return self::pinned('Backend/StocktakeController');
    }

    /** @return array<string, mixed> */
    private static function pinned(string $path): array
    {
        return [
            'levelElements' => [
                'body' => [
                    'main' => [[
                        'nameSpace' => self::NS,
                        'path'      => $path,
                        'name'      => 'listAction',
                    ]],
                ],
            ],
        ];
    }
}
