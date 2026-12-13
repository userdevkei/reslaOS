<?php

/*
 | M006 suppliers: onboarding documents and compliance.
 */
return [

    'document_types' => [
        'kra_pin_certificate'          => ['label' => 'KRA PIN certificate',          'expires' => false, 'number' => 'PIN'],
        'tax_compliance'               => ['label' => 'Tax compliance certificate',   'expires' => true,  'number' => 'TCC no.', 'validity_months' => 12],
        'certificate_of_incorporation' => ['label' => 'Certificate of incorporation / registration', 'expires' => false, 'number' => 'Reg. no.'],
        'cr12'                         => ['label' => 'CR12 (directors)',             'expires' => true,  'validity_months' => 12],
        'business_permit'              => ['label' => 'Single business permit',       'expires' => true,  'validity_months' => 12],
        'bank_letter'                  => ['label' => 'Bank confirmation letter',     'expires' => false],
        'distributor_agreement'        => ['label' => 'Distributor / dealer agreement', 'expires' => true],
        'iso_certificate'              => ['label' => 'ISO / quality certificate',    'expires' => true],
        'import_licence'               => ['label' => 'Import / export licence',      'expires' => true],
        'other'                        => ['label' => 'Other',                        'expires' => true],
    ],

    // Documents that must be uploaded (current) before a supplier can be submitted, and verified before approval.
    'required' => [
        'local'           => ['kra_pin_certificate', 'tax_compliance', 'certificate_of_incorporation'],
        'oem_distributor' => ['kra_pin_certificate', 'tax_compliance'],
        'partner'         => ['kra_pin_certificate', 'tax_compliance'],
        'import'          => [],     // overseas: no KRA documents
    ],

    'expiry_warning_days' => 30,     // task + badge this many days before expiry
    'remind_every_days'   => 7,      // repeat reminder tasks

    // Block new LPOs while a required document is missing or expired (otherwise only warn).
    'block_lpo_when_non_compliant' => false,

    'mimes'  => ['pdf', 'jpg', 'jpeg', 'png'],
    'max_kb' => 10240,

];
