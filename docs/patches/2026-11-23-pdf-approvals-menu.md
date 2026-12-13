# Patch: PDFs via mPDF · super-admin approvals · sidebar search & scrollbar

    composer require mpdf/mpdf
    php artisan optimize:clear

Delete these old HTML print views (no longer used):
    resources/views/purchase-orders/print.blade.php
    resources/views/stock/documents/print.blade.php
    resources/views/partials/print-org.blade.php

## 1. PDFs (mPDF, streamed inline, new tab)
- `App\Support\Pdf::stream($view, $data, $filename, $options)` — every PDF goes through it: Blade → mPDF →
  `Content-Disposition: inline` (the browser's PDF viewer opens it in the new tab; its toolbar prints/downloads).
- Shared letterhead `resources/views/pdf/layout.blade.php` (logo read from the files disk, organisation details from
  Settings → Organisation), footer "printed … by … · Page x of y".
- LPO PDF and stock-document PDFs (GRN, transfer note, adjustment, count sheet, issue, opening stock).
  Unapproved/unposted documents carry a status watermark (e.g. "AWAITING APPROVAL"); blind count sheets print
  without system quantities.
- "PDF" buttons on the document pages and in the list Actions column, all `target="_blank"`.
- mPDF temp files: storage/app/mpdf (created automatically).

## 2. Super admin and approvals
A super admin (users.is_platform_admin) is exempt from maker-checker:
- LPOs and stock documents (opening, adjustment, count) a super admin submits are approved (and posted) in the same step;
  the buttons read "Approve" / "Save and approve".
- A super admin can approve anyone's submitted document, including their own, and has no value ceiling.
- Supersession links and fitment a super admin creates are verified immediately.
- Everyone else is unchanged: a different person, within their limit.
- "Approve" also appears in the Actions column of the LPO and stock-operation lists for whoever may approve that row.
Every approval is still recorded (who, when) and audited.

## 3. Sidebar
- Search box at the top of the menu: filters by label and keywords (e.g. "lpo", "grn", "stocktake", "transfer"),
  shows shortcuts that are not in the menu (Transfers, Adjustments, Stock counts, Issues, Opening stock, Stock ledger,
  Import products, Spec attributes, Categories, Warehouses, My profile).
  Keys: "/" or Ctrl/⌘+K to focus · Enter opens the first match · ↑/↓ move · Esc clears.
- Thin scrollbar that matches the sidebar colour (no white track or arrow buttons); the current page's link is
  scrolled into view.

## Update (v9.2) — documents look & one button size
- PDFs now use **Inter** (text) and **JetBrains Mono** (document/part numbers), embedded from `resources/fonts`
  (SIL Open Font License), with brand-colour accents (title number, rule, table header, totals line).
- New Branding setting **"Colour logo for documents"** (Settings → Branding). PDFs and Excel reports use it;
  if empty they fall back to the light-background logo, then the dark one. Logos are re-encoded once with GD
  (cached in storage/app/mpdf) — this removes the PNG gamma/colour-profile data that made the logo look faded.
- Excel reports (stock reports, ledger, on-hand) carry the colour logo, organisation name and a brand-coloured header row.
  (The product import/export file is unchanged — its header must stay on row 1 for re-import.)
- Every button is now the compact size (32 px), including icon buttons.
