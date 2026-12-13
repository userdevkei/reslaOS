# Patch 11 — Counter sales (sale without a quotation)

Install: `php artisan migrate && php artisan access:sync && php artisan optimize:clear && php artisan queue:restart`
Give staff `orders.counter` + `orders.create` (+ `orders.deliver` to hand goods over) — or the new system role **Cashier**.

Sales → **Counter sale** (also a button on Sales orders).
1. Customer: walk-in (shared cash account, created on first use), existing (search), or new (name + phone required; email for the receipt).
2. Items: scan/type product; list price, floor and stock appear; price blank = list price; discount %.
   Controls as on quotations: below floor needs "Sell below floor price"; discount (KES vs list) must be within the seller's own
   quotations.discount limit — otherwise raise a quotation for approval.
3. Payment: cash (change shown), M-Pesa / card / cheque (reference required), or on account (credit customers; over-limit → credit approval).
4. "Customer takes the goods now": stock issued, delivery note (collected) printed, order completed, completion email sent
   (no separate confirmation email). Items not in stock stay on backorder (walk-in sales must be fully in stock).

Schema: sales_orders.quotation_id and sales_order_lines.quotation_line_id are now nullable; sales_orders.source (quotation|counter),
payment_method, payment_reference, amount_tendered; order lines keep reference_price, price_source, below_floor.
The counter record PDF states it is not a tax invoice — the eTIMS invoice comes with M009/M010.
