<?php

/*
 | Inventory policy (read by the stock ledger and balances in steps 5–6).
 | Defaults pending Polparts decisions — record any change in the decision register.
 */
return [

    'costing_method' => 'weighted_average',   // weighted_average | fifo (fifo not implemented)

    'allow_negative_stock' => false,          // V31: negative-stock policy. Blocked by default.

    // System stock states. Logic depends on them, so they are config, not editable data.
    'stock_states' => [
        'available'  => 'Available',
        'reserved'   => 'Reserved',
        'quarantine' => 'Quarantine / inspection',
        'damaged'    => 'Damaged',
        'in_transit' => 'In transit',
    ],

    'quantity_scale' => 4,                    // DECIMAL(18,4)

    // Currencies offered on suppliers and LPOs (stock is always valued in KES).
    'currencies' => ['KES', 'USD', 'EUR', 'GBP', 'JPY', 'AED', 'INR', 'ZAR', 'UGX', 'TZS'],

    /* ---------------- Product master (M003) ---------------- */
    'products' => [
        'sku_pattern'       => '/^[A-Z0-9][A-Z0-9\-_.\/]{1,39}$/',
        'max_images'        => 20,
        'image_max_kb'      => 5120,              // 5 MB per image
        'image_mimes'       => ['jpg', 'jpeg', 'png', 'webp'],
        'attachment_max_kb' => 10240,             // 10 MB per document
        'attachment_mimes'  => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'txt'],
        'import_max_rows'   => 5000,
        // Fitment must be verified (by someone with products.fitment_verify) before it is shown as confirmed.
        'fitment_maker_checker' => true,
    ],

    /* ---------------- Stock operations (steps 5–9) ---------------- */
    // Opening stock documents are allowed only while this is true. Switch it off after go-live (M049 cutover),
    // so later stock can only come from receipts, transfers, returns and approved adjustments.
    'opening_stock_enabled' => env('OPENING_STOCK_ENABLED', true),

    // Receiving MORE than the LPO line: percentage ceiling above the ordered quantity (null = no ceiling).
    // Over-received lines must carry a note explaining why (e.g. "supplier sent 2 extra, accepted at LPO price").
    'receipt_over_tolerance_percent' => null,
    'receipt_over_requires_note'     => true,
    // Receiving LESS is always allowed (partial delivery); the rest stays outstanding unless the LPO is closed.

    // Receipts without an LPO need the stock.receive_without_po permission and a reason.
    'receipt_without_po_allowed' => true,

    // Reservations expire automatically (hours) unless the caller sets expires_at. null = never.
    'reservation_default_hours' => 72,

    'adjustment_reasons' => [
        'damage'          => 'Damaged',
        'loss'            => 'Lost / missing',
        'found'           => 'Found / surplus',
        'expiry'          => 'Expired',
        'theft'           => 'Theft (incident report required)',
        'data_correction' => 'Data correction',
        'write_off'       => 'Write-off',
        'inspection'      => 'Inspection result (quarantine release / reject)',
        'transit_loss'    => 'Transfer shortage written off',
    ],

    'issue_reasons' => [
        'workshop'   => 'Workshop / job card',
        'internal'   => 'Internal use',
        'warranty'   => 'Warranty replacement',
        'sample'     => 'Sample / demonstration',
        'sale'       => 'Counter sale (until Sales/Invoicing is live)',
        'other'      => 'Other',
    ],

    // Slow-moving report: no outgoing movement for this many days.
    'slow_moving_days' => 90,

    /* ---------------- Superseding chain (M038) ---------------- */
    'supersession' => [
        'maker_checker' => true,                  // the person who creates a link cannot verify it
        'max_chain'     => 25,                    // safety stop when walking A → B → C …
    ],

];
