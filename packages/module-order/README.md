# z77/module-order

The sales order of the z77 business modules: **quote and order are one record** that climbs a
fixed ladder of phases — quote, confirmed, delivered, closed — prints its own documents
(quote, order confirmation, delivery note), sends them by e-mail, and is invoiced through
[`z77/module-debtor`](https://github.com/z77-ch/z77-framework/tree/main/packages/module-debtor). The status is data (labels the installation maintains);
all behaviour hangs on five phases fixed in code.

Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/module-order`); published on Packagist since 2.0.0:
`composer require z77/module-order`. MIT licence.

## What it does

- **One record from quote to invoice** (`Entities\SalesOrder`, `SalesOrderLine`,
  `SalesOrderStatusChange`): number from the range `order`, customer (a contact with a debtor
  profile), billing and delivery address as snapshots, lines that reference an **article**
  (every priced line is an article; text lines; one level of indented child lines), a status log.
- **Phases and statuses** (`Entities\OrderPhase`, `Entities\OrderStatus`): five fixed phases —
  `new` «Eröffnet», `confirmed` «Termin», `delivered` «Geliefert», `closed` «Abgeschlossen»,
  `cancelled` «Abgelegt» — carry every rule (printable, invoiceable, locked, stock target). The
  statuses are file master data (`data/framework/order/order_statuses.json`, seeded once from
  `order_statuses.default.json`) with a start status and one status per action (order
  confirmation, delivery note, invoicing, journal posting). See ADR-043 and its addenda.
- **One write path** (`Services\OrderService`): create, update with optimistic version, status
  change, the two prints that move the order (`printConfirmation()`, `printDeliveryNote()`),
  invoicing (`book()` → debtor's Faktura-Journal), re-invoicing (`reinvoice()`), delete with a
  reason (kept, tab «Gelöscht»). Totals always come from debtor's invoice preview (no VAT or
  rounding logic in this package).
- **PDFs** (`Pdf\OrderPdf`, layouts `pdf/order`, `pdf/deliveryNote` — overridable under
  `override/`): quote / order confirmation, delivery note, invoice preview.
- **E-mail** (`Mail\OrderMails` on debtor's `DocumentMailer`): quote, order confirmation and
  delivery note to the billing address's e-mail, the PDF rendered at send time
  (`Mail\OrderPdfAttachment`). Only where `z77/module-mailing` is installed.
- **Hooks into other modules** (`src/App/Config/orderConfig.inc.php`): the year-close warning for
  orders not yet invoiced (`openWorkChecks` → `Close\InvoiceableOrdersCheck`), debtor's journal
  posting moves invoiced orders to «Gebucht» (`invoicePostedListeners` →
  `Services\OrderInvoicePostedListener`), the stock registries of module-article (`stockSources` →
  `Stock\OrderStockSource`, `stockSourceLinks` → `Stock\OrderStockSourceLink`, `openWorkChecks` scope
  `stocktake` → `Stock\ReservingOrdersCheck`), dashboard entries (`Dashboard\OrderDashboard`), the
  document-mail kinds `quote`, `order-confirmation`, `delivery-note`.
- **Stock**: every write calls article's `StockLedger::bringTo()` once with the order's complete target
  state — the phase decides, never the status: reserved in `confirmed`, consumed in `delivered` and
  `closed`, else nothing. The ledger behind it writes module-article's stock journal (Auftragswesen ›
  Lager). Bringing consumed stock back (moved back, a quantity lowered, deleted) needs a reason. The
  window marks a quantity above what is available («verfügbar 18 Fl.») — a hint, never a refusal. After
  the update of an installation with open orders run **«Lager in Betrieb nehmen …»** once, before any
  count (Lager › Bestand, `OrderService::resyncStock()`): [module-article, «Go-live»](https://github.com/z77-ch/z77-framework/blob/main/packages/module-article/README.md#go-live-the-order-matters).
  A project that overrides `orderConfig.inc.php` as a whole keeps the three registries above.

## Requirements

PHP 8.4 and `z77/kernel`, `z77/persistence-doctrine`, `z77/module-vat`, `z77/module-contact`,
`z77/module-mandator`, `z77/module-article`, `z77/module-debtor`. Optional: `z77/module-mailing`
(«Senden ▾»), `z77/module-financial` (through debtor — posting the invoices).

## Enabling it in a project

1. Require the package (`composer require z77/module-order`).
   `composer install` / `update` adds the navigation entries of
   `data/framework/routing/navigation.d/module-order.json` (ADR-050) and the installer seeds
   `order_statuses.json` once.
2. Register the namespace in the project's `composer.json` `autoload.psr-4` — this module plus those of its requires (vat, contact, mandator, article, debtor):
   `"Z77\\Module\\Order\\": ["override/z77/module/order/src/"]`
   — an unregistered package is installed but not a module, and `z77-db` does not see its
   migrations ([Switch the modules on](https://github.com/z77-ch/z77-framework/blob/main/docs/01-handbook/business-suite-setup.md#2-switch-the-modules-on)).
3. Apply the migrations (`res/migrations`, namespace `Z77\Module\Order\Migrations`):
   `php vendor/bin/z77-db migrate`.
4. Maintain the statuses under Stammdaten › Auftragswesen › Auftragsstatus if the seed does not
   fit; check that a status in phase «Abgeschlossen» carries «Wird gesetzt beim Verbuchen».
5. Customise the PDF layouts by copying `res/view/templates/pdf/*.tpl.php` under `override/`
   (CE principle — never edit `vendor/`).

## Backend screens

Mounted by `z77/module-backend` (thin hosts in `src/Ui/Controllers/Order/`, logic in this
package's `Ui\*ControllerTrait`):

| Menu | URL | What |
|---|---|---|
| Auftragswesen › Aufträge | `/backend/order/order/list` | the list (tabs Eröffnet · Termin · Geliefert · Fakturiert · Gebucht · Erledigt · Abgelegt · Alle · Gelöscht), «+ Neuer Auftrag», «Fakturieren …» for a selection |
| (window) | `/backend/order/order/edit?id=` | the order: head, addresses, lines with the article picker, status, «Drucken ▾», «Senden ▾», «Fakturieren …», «Neu fakturieren …», «Löschen …», history and documents |
| Stammdaten › Auftragswesen › Auftragsstatus | `/backend/order/order-status/list` | the status master data with its window |

The order list, the order window and both status screens carry German help
(`res/view/templates/Backend/*/*.help.tpl.php`, ADR-048; the confirmation dialogs need none); the
workflow guides under `res/view/templates/Backend/Guide/` («Ablauf eines Auftrags», «Neuen
Kunden erfassen») feed the backend assistant (ADR-055).

## Not built

- Partial delivery: an order is delivered as a whole (split it into two orders).
- **The quote is not archived** (owner decision 2026-11-13): its PDF is always rendered from the
  order as it stands. To keep what was offered, a second order with the quote's content is
  captured by hand and parked in a status of phase «Abgelegt»; there is no copy action.
- Collective invoice (several orders, one invoice), article variants with options, orders created
  by a shop or an import screen, a sticky totals line in the window.

## Documentation

- Topic: [`docs/topics/order.md`](https://github.com/z77-ch/z77-framework/blob/main/docs/topics/order.md) — model, rules, known issues, pending.
- Decisions: ADR-040 (business module cut), ADR-043 (order status and stock movements, with its
  addenda), ADR-054 (Faktura-Journal); plan `docs/03-development/p7-order-plan.md`.
- Harness: `tests/module-order.php` (offline sections; section M needs the `z77test` database).

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
