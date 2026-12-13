<?php

/*
 | Patch 4: consent (M039), leads (M012), lost sales (M027), conversations (M016), Isuzu EA orders (M022),
 | partners (M023), vehicle sales (M024), weekly marketing (M020).
 */
return [

    /* ---------------- M039 Consent (Kenya Data Protection Act, 2019) ---------------- */
    'consent' => [
        'purposes' => [
            'marketing'    => 'Marketing & promotions',
            'service'      => 'Service messages (orders, deliveries, reminders)',
            'profiling'    => 'Profiling / personalised offers',
            'data_sharing' => 'Sharing with partners (e.g. financiers, dealers)',
        ],
        'channels' => ['sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'call' => 'Phone call', 'all' => 'All channels'],
        'sources'  => ['form' => 'Signed form', 'verbal' => 'Verbal (recorded by staff)', 'whatsapp' => 'WhatsApp message', 'sms_reply' => 'SMS reply',
                       'web' => 'Website', 'email' => 'Email', 'import' => 'Import', 'migration' => 'Migrated', 'system' => 'System (opt-out keyword)'],
        // The notice wording people agree to; bump the version whenever the text changes.
        'wording' => [
            'marketing' => ['version' => 'MKT-2026-01', 'text' => 'I agree to receive offers and news from Polparts East Africa by the channels ticked. I can opt out at any time by replying STOP or asking staff.'],
        ],
        // Purposes that do not need opt-in (contract / legitimate interest) — opt-out still honoured for marketing only.
        'no_opt_in_needed' => ['service'],
        'stop_keywords'    => ['STOP', 'UNSUBSCRIBE', 'OPT OUT', 'OPTOUT', 'STOP ALL'],
        'sms_footer'       => 'Reply STOP to opt out',
        // Data-subject request deadlines (days). Confirm with your Data Protection Officer / counsel.
        'dsr_due_days' => ['access' => 7, 'rectification' => 14, 'erasure' => 14, 'objection' => 14, 'portability' => 14, 'restriction' => 14],
        'dsr_types'    => ['access' => 'Access (copy of data)', 'rectification' => 'Correction', 'erasure' => 'Erasure / deletion', 'objection' => 'Objection to processing',
                           'portability' => 'Data portability', 'restriction' => 'Restriction of processing'],
    ],

    /* ---------------- M012 Leads ---------------- */
    'leads' => [
        'stages'    => ['new' => ['New', ''], 'contacted' => ['Contacted', 'info'], 'qualified' => ['Qualified', 'info'], 'proposal' => ['Quoted / proposal', 'warning'],
                        'deferred' => ['Deferred', ''], 'won' => ['Won', 'success'], 'lost' => ['Lost', 'danger']],
        'probability' => ['new' => 10, 'contacted' => 20, 'qualified' => 40, 'proposal' => 60, 'deferred' => 5, 'won' => 100, 'lost' => 0],
        // FR-04: a lead parked until a date (budget cycle, vehicle not due, customer travelling) — reactivated automatically.
        'defer_reasons' => ['budget' => 'Waiting for budget / approval', 'timing' => 'Not ready yet — buying later', 'vehicle' => 'Vehicle / service not due yet',
                            'tender' => 'Awaiting tender / LPO', 'away' => 'Contact unavailable', 'other' => 'Other'],
        'interests' => ['parts' => 'Spare parts', 'service' => 'Service / workshop', 'vehicle' => 'New vehicle', 'fleet' => 'Fleet supply', 'other' => 'Other'],
        'sources'   => ['walk_in' => 'Walk-in', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'web' => 'Website', 'referral' => 'Referral',
                        'campaign' => 'Marketing campaign', 'event' => 'Event / show', 'field' => 'Field sales', 'partner' => 'Partner'],
        'lost_reasons' => ['price' => 'Price', 'no_stock' => 'No stock / lead time', 'competitor' => 'Went to competitor', 'no_response' => 'No response',
                           'not_ready' => 'Not ready to buy', 'credit' => 'Credit / finance declined', 'duplicate' => 'Duplicate', 'other' => 'Other'],
        'first_contact_hours' => 2,     // new leads not contacted within this time escalate
        'activity_kinds' => ['call' => 'Call', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'meeting' => 'Meeting', 'visit' => 'Visit', 'note' => 'Note'],
    ],

    /* ---------------- M027 Lost sales ---------------- */
    'lost_sales' => [
        'reasons' => [
            'out_of_stock'      => 'Out of stock',
            'price_too_high'    => 'Price too high',
            'part_not_found'    => 'Part not in our range / not found',
            'lead_time'         => 'Lead time too long',
            'competitor'        => 'Bought from competitor',
            'credit'            => 'Credit / payment terms',
            'customer_declined' => 'Customer declined quote line',
            'quote_expired'     => 'Quotation expired',
            'other'             => 'Other',
        ],
        'sources' => ['counter' => 'Counter', 'phone' => 'Phone', 'whatsapp' => 'WhatsApp', 'web' => 'Website', 'quotation' => 'Quotation', 'order' => 'Order'],
    ],

    /* ---------------- M016 Conversations ---------------- */
    'conversations' => [
        'whatsapp_window_hours' => 24,      // free-text replies only within 24h of the customer's last WhatsApp message
        'call_outcomes' => ['answered' => 'Answered', 'no_answer' => 'No answer', 'busy' => 'Busy', 'voicemail' => 'Voicemail', 'wrong_number' => 'Wrong number'],
    ],

    /* ---------------- M022 OEM orders ---------------- */
    'oem' => [
        'order_types' => ['stock' => 'Stock replenishment', 'vor' => 'VOR / emergency', 'special' => 'Special order (customer)', 'campaign' => 'Campaign / promotion'],
        'line_statuses' => ['pending' => ['Pending', ''], 'confirmed' => ['Confirmed', 'info'], 'backordered' => ['Back-ordered', 'warning'],
                            'partially_shipped' => ['Part shipped', 'info'], 'shipped' => ['Shipped', 'success'], 'cancelled' => ['Cancelled', 'danger'],
                            'superseded' => ['Superseded', 'warning']],
    ],

    /* ---------------- M023 Partners ---------------- */
    'partners' => [
        'types' => ['dealer' => 'Partner dealer', 'parts_trader' => 'Parts trader', 'workshop' => 'Workshop', 'courier' => 'Courier', 'importer' => 'Importer'],
        'capabilities' => ['sourcing' => 'Parts sourcing', 'fulfilment' => 'Order fulfilment', 'fitting' => 'Fitting / service', 'delivery' => 'Delivery'],
        'genuineness' => ['genuine' => 'Genuine', 'oem_equivalent' => 'OEM equivalent', 'aftermarket' => 'Aftermarket'],
        'rfq_days' => 2,
    ],

    /* ---------------- M024 Vehicle sales ---------------- */
    'vehicles' => [
        'stages' => [
            'enquiry'              => ['Enquiry', ''],
            'qualified'            => ['Qualified', 'info'],
            'quoted'               => ['Quoted', 'info'],
            'allocation_requested' => ['Allocation requested', 'warning'],
            'allocated'            => ['Allocated (chassis)', 'info'],
            'finance_approved'     => ['Finance approved', 'info'],
            'invoiced'             => ['Invoiced', 'success'],
            'handed_over'          => ['Handed over', 'success'],
            'lost'                 => ['Lost', 'danger'],
        ],
        'finance_types' => ['cash' => 'Cash', 'bank' => 'Bank finance', 'asset_finance' => 'Asset finance', 'lease' => 'Lease', 'tender' => 'Tender / LPO'],
    ],

    /* ---------------- M020 Marketing ---------------- */
    'marketing' => [
        'channels' => ['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'social' => 'Social media', 'radio' => 'Radio', 'event' => 'Event / activation',
                       'field' => 'Field visits', 'print' => 'Print / flyers', 'web' => 'Website'],
        'sendable' => ['sms', 'whatsapp'],     // sent from the system to a consented audience
        'approval_levels' => [['label' => 'Marketing manager', 'permission' => 'marketing.approve']],
        'send_chunk' => 50,
    ],

];
