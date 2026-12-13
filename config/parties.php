<?php

/*
 | FND-02 shared parties: matching and merge.
 */
return [

    // Duplicate detection: a candidate is shown when its score reaches 'warn'; at 'block' creating a new party
    // needs an explicit "create anyway" (the user confirms it is a different organisation).
    'match' => [
        'scores' => [
            'kra_pin' => 100,   // same KRA PIN = same taxpayer
            'phone'   => 70,    // same normalised phone (party or any contact)
            'email'   => 70,    // same email (party or any contact)
            'name'    => 60,    // same normalised name (legal suffixes ignored)
            'similar' => 40,    // ≥ similar_percent alike
        ],
        'similar_percent' => 85,
        'warn'            => 40,
        'block'           => 70,
        'limit'           => 8,
    ],

    // Words ignored when comparing organisation names.
    'name_noise' => ['ltd', 'limited', 'plc', 'co', 'company', 'inc', 'llc', 'the', 'and', 'kenya ltd', 'k', 'enterprises', 'enterprise', 'group', 'holdings'],

    // Tables pointing at parties: merge moves these from the duplicate to the surviving party.
    // Modules add theirs (customers, fleets…) here.
    'references' => [
        'suppliers'      => 'party_id',
        'customers'      => 'party_id',
        'party_contacts' => 'party_id',
    ],

];
