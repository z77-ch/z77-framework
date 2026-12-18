<?php

namespace Z77\Module\Article\Stock;

/**
 * THE stock seam (plan §8.1, ADR-043 decisions 9–14 with the addendum 2026-10-14, owner O5:
 * «Lagerbuchung nur an einem Ort, nur ein Code, immer statusabhängig»). The one write path of
 * every stock quantity (ADR-040 decision 8): no controller, repository, import, form or run
 * touches a balance or a reservation any other way.
 *
 * The contract a SOURCE (module-order) relies on:
 *
 *   - it sends the COMPLETE target state of ONE source document every time — every article line
 *     with the quantities it should hold now (`reserved`, `consumed`), on every status change AND
 *     every position change (add / edit / delete). One method, one shape;
 *   - the ledger books only the DIFFERENCE against its journal (decision 12): a repeated call
 *     books nothing (idempotent by construction); what the journal holds for the source and the
 *     request no longer names (a deleted line, a line whose variant changed — keyed by line AND
 *     variant) is brought to zero;
 *   - QUANTITIES cross the boundary, never a status: article never knows `OrderStatus`, the
 *     source never reads the stock flag. EVERY article line is booked — «führt Bestand»
 *     (`stock_relevant`) decides only what is shown and counted, never what is journalled
 *     (ADR-043 addendum 2026-12-18 point 3); a negative reservation counts as zero (point 4);
 *   - a change that would bring CONSUMED stock back is refused with
 *     {@see StockReasonRequiredException} unless the request carries a {@see StockConfirmation}
 *     (reason + confirmed — decision 14);
 *   - it JOINS the caller's open unit of work (decision 13) and never commits; it never posts
 *     (decision 18).
 *
 * Selection: {@see StockLedgers::default()} — since P7b stage 1 the {@see JournalStockLedger}
 * (the journal `stock_movement`, p7b-stock-plan.md). {@see PendingStockLedger} (books nothing)
 * stays as a harness double only.
 */
interface StockLedger
{
    /**
     * Bring ONE source document to the given target state; books only the difference.
     *
     * @throws StockReasonRequiredException consumed stock would come back and the request carries no confirmation
     */
    public function bringTo(StockRequest $request): StockResult;
}
