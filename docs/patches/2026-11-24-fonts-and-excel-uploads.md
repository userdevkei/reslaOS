# Patch 3b — Interface font & text size; Excel templates for opening stock, adjustments and price lists

No migration. Copy the files, then `php artisan optimize:clear`. Fonts are in `public/fonts/` (self-hosted woff2,
SIL Open Font Licence via Fontsource — no Google calls).

## Settings → Preferences → Interface
- **Font**: Inter (default), Roboto, Open Sans, Lato, Poppins, Nunito Sans, Source Sans 3, IBM Plex Sans, Work Sans,
  Manrope, DM Sans, Noto Sans, or the device's own font. Only the chosen family is downloaded by browsers.
- **Text size**: Small 13 px → Extra large 17 px; scales text, spacing and tables everywhere (login page included).
- PDFs keep their own fonts (Inter / JetBrains Mono).

## Opening stock & adjustments (Stock operations → new Opening stock / Adjustment → draft)
- "Download template": every active stock product. Opening: fill quantity + unit_cost (+ bin/lot). Adjustment: today's
  quantity per bin/lot/status is listed; type the correct **new_qty** (difference is calculated at upload) or the
  change in **adjust_by** (+5 / −3).
- "Upload": rows load into the **draft** as lines (append or replace). Errors are reported by Excel row number and
  nothing is loaded. Stock moves only after Submit → Approve → Post, exactly like typed lines.

## Price lists (Sales → Pricing → a list)
- "Excel template": every active product with its current price on that list (one row per quantity break), VAT rate,
  cost (only with `pricing.view_cost`).
- Upload with **new_price** filled (blank = unchanged); min_quantity for breaks; valid_from to schedule a change.
  "Check only" (ticked by default) validates and shows the counts without saving. All-or-nothing; audited.
