<?php

/* M009 invoices / eTIMS · M010 payments · M015 collections */
return [

    'invoicing' => [
        'auto_on_delivery' => env('INVOICE_ON_DELIVERY', true),   // every delivery note issues a tax invoice for what left the store
        'default_terms_days' => 0,                                 // cash customers: due on invoice; credit customers: their credit days
        'credit_note_levels' => [
            ['label' => 'Finance', 'permission' => 'invoices.credit_approve'],
        ],
        'cancel_window_hours' => 24,                               // an un-transmitted, unpaid invoice may be cancelled within this window
    ],

    /*
     | KRA eTIMS. Drivers:
     |   manual    — the invoice is signed on KRA's eTIMS client / portal; staff type the CU invoice number (and QR link) back in.
     |   simulator — development only: produces dummy CU numbers so the flow can be tested.
     |   oscu      — set under Administration → Integrations → KRA eTIMS (GavaConnect key/secret + per-branch devices).
     | This driver value only applies while that connector is disabled. branch_id / device_serial below are legacy (manual payload only).
     */
    'etims' => [
        'driver'      => env('ETIMS_DRIVER', 'manual'),
        'branch_id'   => env('ETIMS_BRANCH_ID', '00'),
        'device_serial' => env('ETIMS_DEVICE_SERIAL'),
        'max_attempts' => 8,
        // Tax types (confirm with the accountant): A exempt · B 16% · C zero-rated · D non-VAT · E 8%
        'tax_codes'   => ['exempt' => 'A', 'standard' => 'B', 'zero_rated' => 'C', 'non_vat' => 'D', 'reduced' => 'E'],
    ],

    'payments' => [
        'methods' => ['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'card' => 'Card', 'cheque' => 'Cheque', 'bank' => 'Bank transfer / EFT', 'other' => 'Other'],
        'reference_required' => ['mpesa', 'card', 'cheque', 'bank'],
        'auto_allocate' => true,                                   // receipts settle the oldest open invoices first unless chosen
        'mpesa_match_window_days' => 60,
    ],

    'collections' => [
        'buckets' => [[0, 0, 'Current'], [1, 30, '1–30'], [31, 60, '31–60'], [61, 90, '61–90'], [91, null, '90+']],
        'reminder_days' => [1, 7, 30],                             // tasks to the account manager when an invoice is this many days overdue
        'hold_after_days' => 90,                                   // credit customers past this are flagged for a credit hold decision
    ],
];
