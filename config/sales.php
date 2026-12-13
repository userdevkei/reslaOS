<?php

/*
 | M011 customers, M013 pricing, M007 quotations, M008 orders.
 */
return [

    'customer_types' => [
        'retail'     => 'Retail / walk-in',
        'fleet'      => 'Fleet owner',
        'corporate'  => 'Corporate',
        'government' => 'Government / county',
        'dealer'     => 'Dealer / reseller',
        'workshop'   => 'Workshop / garage',
    ],

    'customer_sources' => [
        'walk_in' => 'Walk-in', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'web' => 'Website', 'referral' => 'Referral',
        'fleet_tender' => 'Fleet tender', 'field_sales' => 'Field sales', 'migration' => 'Data migration',
        'walk_in_cash' => 'Walk-in cash account (shared, counter sales)',
    ],

    'note_kinds' => ['note' => 'Note', 'call' => 'Call', 'visit' => 'Visit', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'complaint' => 'Complaint'],

    // Credit requests: amount = requested limit (KES); levels apply from min_amount (DEC-03 — confirm with Polparts).
    'credit_levels' => [
        ['label' => 'Credit control',  'permission' => 'customers.credit_approve'],
        ['label' => 'Finance director', 'permission' => 'customers.credit_approve_high', 'min_amount' => 1000000],
    ],

    'price_list_types' => ['retail' => 'Retail', 'trade' => 'Trade / workshop', 'fleet' => 'Fleet', 'dealer' => 'Dealer', 'special' => 'Special / promotion'],

    // Floor when no price_floors row applies: cost × (1 + this %). null = no default floor.
    'default_min_margin_percent' => 10,

    'quotation' => [
        'validity_days'   => 14,
        'prefix'          => 'QTN',
        'default_terms'   => "Prices in KES, exclusive of VAT unless stated. Valid until the date shown. Stock is not held until the order is confirmed. Genuine parts carry the manufacturer's warranty.",
        // Discount approval (amount = total discount given vs reference prices, KES). A user whose own
        // quotations.discount grant (with its KES limit on the role) covers the discount needs no approval.
        'discount_levels' => [
            ['label' => 'Sales manager', 'permission' => 'quotations.approve'],
            ['label' => 'General manager', 'permission' => 'quotations.approve_high', 'min_amount' => 100000],
        ],
        'acceptance_channels' => [
            'in_person' => 'In person', 'signed_copy' => 'Signed copy', 'email' => 'Email', 'whatsapp' => 'WhatsApp', 'phone' => 'Phone call', 'customer_lpo' => 'Customer LPO', 'portal' => 'Customer portal',
        ],
    ],

    'order' => [
        'prefix'           => 'SO',
        'delivery_prefix'  => 'DN',
        // Credit customers whose open exposure + this order exceeds the limit need approval (amount = excess, KES).
        'credit_levels'    => [
            ['label' => 'Credit control', 'permission' => 'orders.credit_approve'],
        ],
        'cash_requires_approval' => false,   // cash orders confirm without a credit check (payment gate comes with M009/M010)
        'backorder_task_permission' => 'purchase_orders.create',
    ],

    // Counter (walk-in) sales: sales orders captured at the shop without a quotation.
    'counter' => [
        'payment_methods' => ['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'card' => 'Card', 'cheque' => 'Cheque', 'credit' => 'On account (credit customers)'],
        'reference_required' => ['mpesa', 'card', 'cheque'],
        'walk_in_name' => 'Walk-in customer',   // shared cash account used when the buyer gives no details
    ],

    // Transactional emails to the customer (the address on the customer record), sent from the configured mail address
    // with the PDF attached and logged in the customer's conversation thread. Not marketing: no consent needed (DPA s.30(1)(b) contract).
    'customer_emails' => [
        'quotation_sent'  => env('EMAIL_CUSTOMER_QUOTATION', true),   // quotation "Send to customer"
        'order_confirmed' => env('EMAIL_CUSTOMER_ORDER', true),       // order confirmed / credit approved
        'delivery'        => env('EMAIL_CUSTOMER_DELIVERY', true),    // each delivery note (delivered or collected)
        'order_completed' => env('EMAIL_CUSTOMER_COMPLETED', true),   // order fully delivered
        'invoice'         => env('EMAIL_CUSTOMER_INVOICE', true),     // invoices not tied to a delivery note, and credit notes
        'receipt'         => env('EMAIL_CUSTOMER_RECEIPT', true),     // payment receipts (not counter sales: those get the completion email)
        'statement'       => true,                                    // only when someone clicks "Email statement"
        'bcc'             => env('EMAIL_CUSTOMER_BCC'),               // optional copy to a sales mailbox
    ],

];
