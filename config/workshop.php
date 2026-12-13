<?php

/*
| M018 Workshop and M017 Gate. Labour is billed flat-rate (estimate hours × rate); clocked time measures efficiency.
*/
return [
    'labour' => [
        'rate' => (float) env('WORKSHOP_LABOUR_RATE', 3500),    // KES per hour, excl. VAT — overridable per line
        'tax_rate' => 16,                                         // VAT on labour
        'sublet_tax_rate' => 16,
    ],

    'checklists' => [
        'arrival' => [
            'body' => 'Body, paint, glass — existing damage', 'lights' => 'Lights and indicators', 'tyres' => 'Tyres and spare wheel', 'interior' => 'Interior and seats',
            'tools' => 'Jack, tools, triangle, fire extinguisher', 'radio' => 'Radio / accessories', 'warning_lights' => 'Dashboard warning lights', 'valuables' => 'Valuables removed by customer',
        ],
        'qc' => [
            'complaint_fixed' => 'Customer complaint resolved', 'work_complete' => 'All authorised work complete', 'fluids' => 'Fluid levels and leaks', 'torque' => 'Wheel nuts torqued',
            'no_warning_lights' => 'No warning lights', 'old_parts' => 'Old parts bagged / returned if requested', 'clean' => 'Vehicle clean, covers removed', 'service_sticker' => 'Service sticker and records updated',
            'road_test' => 'Road test done (where applicable)',
        ],
    ],

    'qc_by_other' => true,                        // the lead technician cannot pass their own quality check
    'auto_invoice_on_qc' => true,                 // invoice authorised work when QC passes
    'release_requires_payment' => true,           // cash customers pay before release unless workshop.release_unpaid

    'next_service' => ['months' => 6, 'km' => 10000, 'remind_days' => 7],

    'gate' => [
        'pass_valid_hours' => 24,
        'require_pass_for' => ['service_job', 'sales_delivery'],   // exits of these need a valid pass (or gate.override)
    ],
];
