<?php

/* Patch 24 — V4 access controls. */
return [
    // X-05 break-glass: longest emergency session; reviewers have one working day.
    'break_glass_max_minutes' => 240,

    // X-20 personal-data exports: the requester states a purpose; it is audited and printed on the file.
    'export_purposes' => [
        'statutory'  => 'Statutory filing (KRA, NSSF, SHA, housing levy)',
        'payment'    => 'Payment processing (bank / M-Pesa batch)',
        'audit'      => 'Internal or external audit',
        'dsr'        => 'Data-subject request (access / portability)',
        'management' => 'Management reporting',
        'other'      => 'Other (describe)',
    ],
];
