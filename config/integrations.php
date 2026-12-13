<?php

use App\Integrations\Drivers;

/*
 | Connector registry (FND-04). Each connector picks ONE driver; every driver sits behind an adapter
 | with logging, retry and a mock so modules can be built before provider credentials exist (PAUSE-02).
 |
 | Field types: text, email, number, url, select, password (secret = encrypted, never shown back).
 */
return [

    'connectors' => [

        'email' => [
            'label'       => 'Email',
            'icon'        => 'mail',
            'description' => 'Outgoing email: password links, notifications, documents.',
            'used_by'     => 'All modules',
            'drivers'     => [
                'smtp' => [
                    'label'  => 'SMTP server',
                    'fields' => [
                        'host'         => ['label' => 'SMTP host', 'type' => 'text', 'required' => true, 'placeholder' => 'smtp.office365.com'],
                        'port'         => ['label' => 'Port', 'type' => 'number', 'required' => true, 'default' => 587],
                        'encryption'   => ['label' => 'Security', 'type' => 'select', 'default' => 'tls', 'options' => ['tls' => 'STARTTLS (usually 587)', 'ssl' => 'SSL/TLS (usually 465)']],
                        'username'     => ['label' => 'Username', 'type' => 'text'],
                        'password'     => ['label' => 'Password', 'type' => 'password', 'secret' => true],
                        'from_address' => ['label' => 'From address', 'type' => 'email', 'required' => true, 'placeholder' => 'noreply@company.co.ke'],
                        'from_name'    => ['label' => 'From name', 'type' => 'text', 'hint' => 'Defaults to the branding email sender name.'],
                        'reply_to'     => ['label' => 'Reply-to address', 'type' => 'email', 'hint' => 'Optional. Where replies go if not the from address.'],
                    ],
                ],
                // Brevo transactional email over HTTPS (port 443) — no SMTP port needed; delivery, bounce,
                // spam and unsubscribe events come back on the webhook below.
                'brevo' => [
                    'label'    => 'Brevo (API)',
                    'webhooks' => ['brevo' => 'Brevo transactional webhook URL — Transactional → Settings → Webhook'],
                    'fields'   => [
                        'api_key'      => ['label' => 'API key', 'type' => 'password', 'secret' => true, 'required' => true, 'hint' => 'Brevo → SMTP & API → API keys (starts with xkeysib-). Not the SMTP key.'],
                        'from_address' => ['label' => 'From address', 'type' => 'email', 'required' => true, 'placeholder' => 'noreply@polparts.co.ke', 'hint' => 'Must be a verified sender, or on a domain authenticated in Brevo (SPF/DKIM/DMARC).'],
                        'from_name'    => ['label' => 'From name', 'type' => 'text', 'hint' => 'Defaults to the branding email sender name.'],
                        'reply_to'     => ['label' => 'Reply-to address', 'type' => 'email'],
                        'tag'          => ['label' => 'Tag on every email', 'type' => 'text', 'default' => 'resla', 'hint' => 'Lets you filter this system\'s mail in Brevo logs and statistics.'],
                        'sandbox'      => ['label' => 'Sandbox (accept but do not deliver)', 'type' => 'select', 'default' => 'no', 'options' => ['no' => 'No — deliver', 'yes' => 'Yes — testing only, nothing is delivered']],
                    ],
                ],
                'log' => [
                    'label'  => 'Log only (development)',
                    'fields' => [
                        'from_address' => ['label' => 'From address', 'type' => 'email', 'required' => true, 'default' => 'noreply@example.com'],
                        'from_name'    => ['label' => 'From name', 'type' => 'text'],
                    ],
                ],
            ],
        ],

        'sms' => [
            'label'       => 'SMS',
            'icon'        => 'smartphone',
            'description' => 'Text messages: OTPs, payment and delivery notifications, customer threads (M016).',
            'used_by'     => 'M016, M010, M017, M020',
            'drivers'     => [
                'africastalking' => [
                    'label'        => "Africa's Talking",
                    'class'        => Drivers\Sms\AfricasTalkingSms::class,
                    'environments' => true,
                    'webhooks'     => ['delivery' => 'Delivery reports callback URL'],
                    'fields'       => [
                        'username'  => ['label' => 'Username', 'type' => 'text', 'required' => true, 'hint' => 'Use "sandbox" in the sandbox environment.'],
                        'api_key'   => ['label' => 'API key', 'type' => 'password', 'secret' => true, 'required' => true],
                        'sender_id' => ['label' => 'Sender ID / short code', 'type' => 'text', 'hint' => 'Leave blank to use the shared default.'],
                    ],
                ],
                'brevo' => [
                    'label'    => 'Brevo transactional SMS',
                    'class'    => Drivers\Sms\BrevoSms::class,
                    'webhooks' => ['brevo' => 'Delivery reports URL (sent automatically with each SMS; or add as an SMS webhook in Brevo)'],
                    'fields'   => [
                        'api_key'             => ['label' => 'API key', 'type' => 'password', 'secret' => true, 'required' => true, 'hint' => 'Same Brevo API key as email works. SMS credits are bought separately in Brevo.'],
                        'sender'              => ['label' => 'Sender name', 'type' => 'text', 'required' => true, 'placeholder' => 'POLPARTS', 'hint' => 'Max 11 letters/digits, or 15 digits. Kenyan networks need the sender ID registered with them via Brevo.'],
                        'organisation_prefix' => ['label' => 'Brand prefix', 'type' => 'text', 'hint' => 'Optional text Brevo puts before every message, e.g. "Polparts:".'],
                    ],
                ],
                'mock' => ['label' => 'Mock (no messages sent)', 'class' => Drivers\Sms\MockSms::class, 'fields' => []],
            ],
        ],

        'whatsapp' => [
            'label'       => 'WhatsApp Business',
            'icon'        => 'message',
            'description' => 'WhatsApp Cloud API: customer threads, notifications, click-to-WhatsApp flows.',
            'used_by'     => 'M016, M077',
            'drivers'     => [
                'cloud_api' => [
                    'label'    => 'Meta WhatsApp Cloud API',
                    'class'    => Drivers\WhatsApp\CloudApiWhatsApp::class,
                    'webhooks' => ['' => 'Webhook callback URL (messages & statuses)'],
                    'fields'   => [
                        'phone_number_id'     => ['label' => 'Phone number ID', 'type' => 'text', 'required' => true],
                        'business_account_id' => ['label' => 'WhatsApp Business Account ID', 'type' => 'text'],
                        'access_token'        => ['label' => 'Permanent access token', 'type' => 'password', 'secret' => true, 'required' => true],
                        'app_secret'          => ['label' => 'App secret (verifies webhook signatures)', 'type' => 'password', 'secret' => true, 'required' => true],
                        'verify_token'        => ['label' => 'Webhook verify token', 'type' => 'text', 'required' => true, 'generate' => true, 'hint' => 'Paste this into Meta when registering the webhook.'],
                        'graph_version'       => ['label' => 'Graph API version', 'type' => 'text', 'default' => 'v21.0'],
                    ],
                ],
                'mock' => ['label' => 'Mock (no messages sent)', 'class' => Drivers\WhatsApp\MockWhatsApp::class, 'fields' => []],
            ],
        ],

        'mailboxes' => [
            'label'       => 'Staff mailboxes',
            'icon'        => 'mail',
            'description' => 'Copies of every email employees send and receive on their company mailbox go into the customer thread; staff can reply from the thread as themselves. Mailboxes are added on each employee.',
            'used_by'     => 'M016',
            'drivers'     => [
                'graph' => [
                    'label'  => 'Microsoft 365 (Graph API, one admin consent)',
                    'class'  => Drivers\Mailbox\GraphMailbox::class,
                    'fields' => [
                        'tenant_id'     => ['label' => 'Directory (tenant) ID', 'type' => 'text', 'required' => true, 'hint' => 'Entra admin centre → App registrations → your app.'],
                        'client_id'     => ['label' => 'Application (client) ID', 'type' => 'text', 'required' => true],
                        'client_secret' => ['label' => 'Client secret', 'type' => 'password', 'secret' => true, 'required' => true, 'hint' => 'Application permissions Mail.Read + Mail.Send, admin-consented. Optionally restrict to the staff group with an application access policy.'],
                        'own_domains'   => ['label' => 'Company email domains', 'type' => 'text', 'placeholder' => 'polparts.co.ke', 'hint' => 'Comma-separated. Mail between colleagues is not copied into customer threads.'],
                        'capture_unknown' => ['label' => 'Unknown senders', 'type' => 'select', 'default' => 'no', 'options' => ['no' => 'Ignore (only customers, suppliers, leads on file)', 'yes' => 'Put in the Unmatched queue']],
                        'initial_days'  => ['label' => 'First sync: days back', 'type' => 'number', 'default' => 30],
                    ],
                ],
                'gmail' => [
                    'label'  => 'Google Workspace (Gmail API, domain-wide delegation)',
                    'class'  => Drivers\Mailbox\GmailMailbox::class,
                    'fields' => [
                        'service_account' => ['label' => 'Service account key (JSON)', 'type' => 'password', 'secret' => true, 'required' => true, 'hint' => 'Paste the whole JSON key. In Admin console → Security → API controls → Domain-wide delegation, allow its client ID the scopes gmail.readonly and gmail.send.'],
                        'own_domains'     => ['label' => 'Company email domains', 'type' => 'text', 'placeholder' => 'polparts.co.ke'],
                        'capture_unknown' => ['label' => 'Unknown senders', 'type' => 'select', 'default' => 'no', 'options' => ['no' => 'Ignore (only customers, suppliers, leads on file)', 'yes' => 'Put in the Unmatched queue']],
                        'initial_days'    => ['label' => 'First sync: days back', 'type' => 'number', 'default' => 30],
                    ],
                ],
                'imap' => [
                    'label'  => 'IMAP / SMTP (cPanel or other host; password per mailbox)',
                    'class'  => Drivers\Mailbox\ImapMailbox::class,
                    'fields' => [
                        'imap_host'       => ['label' => 'IMAP host', 'type' => 'text', 'required' => true, 'placeholder' => 'mail.polparts.co.ke'],
                        'imap_port'       => ['label' => 'IMAP port', 'type' => 'number', 'default' => 993],
                        'smtp_host'       => ['label' => 'SMTP host', 'type' => 'text', 'required' => true, 'placeholder' => 'mail.polparts.co.ke'],
                        'smtp_port'       => ['label' => 'SMTP port', 'type' => 'number', 'default' => 465],
                        'encryption'      => ['label' => 'Encryption', 'type' => 'select', 'default' => 'ssl', 'options' => ['ssl' => 'SSL/TLS', 'tls' => 'STARTTLS']],
                        'own_domains'     => ['label' => 'Company email domains', 'type' => 'text', 'placeholder' => 'polparts.co.ke'],
                        'capture_unknown' => ['label' => 'Unknown senders', 'type' => 'select', 'default' => 'no', 'options' => ['no' => 'Ignore (only customers, suppliers, leads on file)', 'yes' => 'Put in the Unmatched queue']],
                        'initial_days'    => ['label' => 'First sync: days back', 'type' => 'number', 'default' => 30],
                    ],
                ],
                'mock' => ['label' => 'Mock (no mailboxes read)', 'class' => Drivers\Mailbox\MockMailbox::class, 'fields' => []],
            ],
        ],

        'voice' => [
            'label'       => 'Voice calls',
            'icon'        => 'phone',
            'description' => 'Click-to-call from a customer thread: the system rings the employee\'s company phone, then connects the customer. Calls (and recordings) are logged in the thread. Inbound calls to the number ring the account manager.',
            'used_by'     => 'M016',
            'drivers'     => [
                'africastalking' => [
                    'label'        => "Africa's Talking Voice",
                    'class'        => Drivers\Voice\AfricasTalkingVoice::class,
                    'environments' => true,
                    'webhooks'     => ['call' => 'Voice callback URL — set it on the number in the Africa\'s Talking dashboard'],
                    'fields'       => [
                        'username'       => ['label' => 'Username', 'type' => 'text', 'required' => true],
                        'api_key'        => ['label' => 'API key', 'type' => 'password', 'secret' => true, 'required' => true],
                        'virtual_number' => ['label' => 'Voice number', 'type' => 'text', 'required' => true, 'placeholder' => '+254711082XXX', 'hint' => 'The Africa\'s Talking number customers see.'],
                        'record'         => ['label' => 'Record calls', 'type' => 'select', 'default' => 'yes', 'options' => ['yes' => 'Yes (tell customers — Data Protection Act)', 'no' => 'No']],
                        'fallback_phone' => ['label' => 'Inbound fallback phone', 'type' => 'text', 'placeholder' => '+2547…', 'hint' => 'Rings when the caller has no account manager with a company phone.'],
                    ],
                ],
                'mock' => ['label' => 'Mock (no calls placed)', 'class' => Drivers\Voice\MockVoice::class, 'fields' => []],
            ],
        ],

        'daraja' => [
            'label'       => 'M-Pesa (Daraja)',
            'icon'        => 'credit-card',
            'description' => 'STK push payment requests and C2B paybill/till receipts with duplicate prevention.',
            'used_by'     => 'M010, M077',
            'drivers'     => [
                'daraja' => [
                    'label'        => 'Safaricom Daraja API',
                    'class'        => Drivers\Mpesa\DarajaMpesa::class,
                    'environments' => true,
                    'webhooks'     => [
                        'stk'          => 'STK push callback URL (set automatically on each request)',
                        'c2b-confirm'  => 'C2B confirmation URL',
                        'c2b-validate' => 'C2B validation URL',
                    ],
                    'fields' => [
                        'consumer_key'     => ['label' => 'Consumer key', 'type' => 'password', 'secret' => true, 'required' => true],
                        'consumer_secret'  => ['label' => 'Consumer secret', 'type' => 'password', 'secret' => true, 'required' => true],
                        'shortcode'        => ['label' => 'Business short code (paybill / store number)', 'type' => 'text', 'required' => true, 'placeholder' => '174379'],
                        'transaction_type' => ['label' => 'STK transaction type', 'type' => 'select', 'default' => 'CustomerPayBillOnline', 'options' => ['CustomerPayBillOnline' => 'Paybill', 'CustomerBuyGoodsOnline' => 'Buy goods (till)']],
                        'till_number'      => ['label' => 'Till number (buy goods only)', 'type' => 'text'],
                        'passkey'          => ['label' => 'Lipa Na M-Pesa passkey', 'type' => 'password', 'secret' => true, 'required' => true],
                        'c2b_version'      => ['label' => 'C2B register URL API', 'type' => 'select', 'default' => 'v1', 'options' => ['v1' => 'v1', 'v2' => 'v2']],
                    ],
                ],
                'mock' => ['label' => 'Mock (simulated payments)', 'class' => Drivers\Mpesa\MockMpesa::class, 'fields' => []],
            ],
        ],

        'maps' => [
            'label'       => 'Maps & geocoding',
            'icon'        => 'map-pin',
            'description' => 'Address geocoding, branch/customer maps and delivery locations.',
            'used_by'     => 'M033, M017, M041',
            'drivers'     => [
                'google' => [
                    'label'  => 'Google Maps Platform',
                    'class'  => Drivers\Maps\GoogleMaps::class,
                    'fields' => [
                        'server_key'  => ['label' => 'Server API key (Geocoding API)', 'type' => 'password', 'secret' => true, 'required' => true, 'hint' => 'Restrict by server IP in Google Cloud.'],
                        'browser_key' => ['label' => 'Browser API key (Maps JavaScript API)', 'type' => 'text', 'hint' => 'Public by nature: restrict by HTTP referrer to your domain.'],
                        'region'      => ['label' => 'Region bias', 'type' => 'text', 'default' => 'ke'],
                    ],
                ],
                'mock' => ['label' => 'Mock (approximate coordinates)', 'class' => Drivers\Maps\MockMaps::class, 'fields' => []],
            ],
        ],

        'etims' => [
            'label'       => 'KRA eTIMS',
            'icon'        => 'file-text',
            'description' => 'Tax invoice and credit note signing with KRA. Devices (one per KRA branch) are set up below the settings.',
            'used_by'     => 'M009',
            'drivers'     => [
                'manual' => [
                    'label'  => 'Manual (sign on the KRA eTIMS portal, type the CU number back)',
                    'class'  => Drivers\Etims\ManualEtims::class,
                    'fields' => [],
                ],
                'oscu' => [
                    'label'        => 'KRA eTIMS OSCU (system to system)',
                    'class'        => Drivers\Etims\OscuEtims::class,
                    'environments' => true,
                    'fields'       => [
                        'auth'              => ['label' => 'KRA endpoint', 'type' => 'select', 'default' => 'none', 'options' => [
                            'none'        => 'Simulation sandbox (etims-api-sbx, your own PIN, no token)',
                            'gavaconnect' => 'GavaConnect (automated testing / production: bearer token + apigee_app_id)',
                        ], 'hint' => 'Simulation first. GavaConnect automated testing uses the dummy Application Test PIN and serial shown on its test page.'],
                        'consumer_key'      => ['label' => 'GavaConnect consumer key', 'type' => 'password', 'secret' => true, 'hint' => 'GavaConnect only. My Apps → Load Credentials.'],
                        'consumer_secret'   => ['label' => 'GavaConnect consumer secret', 'type' => 'password', 'secret' => true],
                        'apigee_app_id'     => ['label' => 'GavaConnect apigee_app_id', 'type' => 'text', 'hint' => 'GavaConnect only. Shown at the top of the automated test page; sent as a header.'],
                        'sandbox_token_url' => ['label' => 'GavaConnect sandbox token URL', 'type' => 'url', 'default' => 'https://sbx.kra.go.ke/v1/token/generate'],
                        'live_token_url'    => ['label' => 'GavaConnect live token URL', 'type' => 'url', 'default' => 'https://api.kra.go.ke/v1/token/generate'],
                        'sandbox_url'       => ['label' => 'Simulation sandbox base URL', 'type' => 'url', 'required' => true, 'default' => 'https://etims-api-sbx.kra.go.ke/etims-api', 'hint' => 'Opening it in a browser shows "KRA eTIMS API v2.0".'],
                        'gava_url'          => ['label' => 'GavaConnect sandbox (automated testing) base URL', 'type' => 'url', 'default' => 'https://sbx.kra.go.ke/etims-oscu/api/v1'],
                        'live_url'          => ['label' => 'Live base URL', 'type' => 'url', 'default' => 'https://etims-api.kra.go.ke/etims-api', 'hint' => 'Confirm with KRA at go-live.'],
                        'tin'               => ['label' => 'Taxpayer PIN (tin)', 'type' => 'text', 'placeholder' => 'P051234567X', 'hint' => 'Blank = Settings → Organisation KRA PIN.'],
                        'item_class_goods'  => ['label' => 'Item classification: parts / goods', 'type' => 'text', 'placeholder' => '10-digit KRA itemClsCd', 'hint' => 'From KRA\'s item classification list. Confirm with the accountant.'],
                        'item_class_service'=> ['label' => 'Item classification: labour / services', 'type' => 'text', 'placeholder' => '10-digit KRA itemClsCd'],
                        'origin'            => ['label' => 'Default country of origin', 'type' => 'text', 'default' => 'KE', 'hint' => 'Nation code (KE, JP, CN…) for products without their own; set per product on eTIMS items.'],
                        'pkg_unit'          => ['label' => 'Default packaging unit code', 'type' => 'text', 'default' => 'NT'],
                        'qty_unit'          => ['label' => 'Default quantity unit code', 'type' => 'text', 'default' => 'U'],
                        'refund_reason'     => ['label' => 'Credit note reason code (rfdRsnCd)', 'type' => 'text', 'default' => '06'],
                        'user_id'           => ['label' => 'Registrant id sent to KRA (regrId)', 'type' => 'text', 'default' => 'RESLA'],
                    ],
                ],
                'simulator' => [
                    'label'  => 'Simulator (development only, dummy CU numbers)',
                    'class'  => Drivers\Etims\SimulatorEtims::class,
                    'fields' => [],
                ],
            ],
        ],
    ],

    // Scopes an API client can be granted (Administration → API clients).
    'api_scopes' => [
        'users:read'     => 'Read users',
        'products:read'  => 'Read the product catalogue and part lookup',
        'stock:read'     => 'Read stock availability by warehouse',
        'stock:reserve'  => 'Create and release stock reservations',
        'stock:issue'    => 'Issue reserved stock (channel sales)',
        'payments:read'  => 'Read M-Pesa transactions',
        'payments:write' => 'Request M-Pesa payments (STK push)',
        'messages:write' => 'Send SMS / WhatsApp messages',
        'maps:read'      => 'Geocode addresses',
    ],

    'log_retention_days'         => 90,  // php artisan model:prune (schedule daily)
    'idempotency_retention_hours' => 24,

];
