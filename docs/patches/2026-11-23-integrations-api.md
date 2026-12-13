# Patch: Integrations & API platform (FND-04) — email, SMS, WhatsApp, M-Pesa, maps, eTIMS, REST API, webhooks

Extract into the project root and overwrite, then:

    composer dump-autoload
    php artisan migrate        # integrations, integration_logs, webhook_events, api_clients,
                               # api_idempotency_keys, outbound_messages, mpesa_transactions
    php artisan access:sync    # new permissions: integrations.*, api_clients.manage, payments.mpesa.*
    php artisan optimize:clear
    php artisan queue:work     # webhooks are processed by a queued job (keep running via Supervisor)

Schedule (routes/console.php):
    Schedule::command('model:prune')->daily();     // integration logs (90 days) + idempotency keys (24 h)

Webhooks need a PUBLIC HTTPS URL (production domain, or ngrok/Cloudflare Tunnel during development).

## What you get
Administration → Integrations: one card per connector with enabled/driver/environment/health.
Each connector: driver choice, sandbox/live, encrypted credentials (APP_KEY; secrets never shown back,
blank = keep), "Test connection", webhook URLs with copy + token rotation, recent calls.

| Connector | Drivers | Test does | Webhooks |
|---|---|---|---|
| Email | SMTP, log | sends a test email | — |
| SMS | Africa's Talking (sandbox/live), mock | sends a test SMS | delivery reports |
| WhatsApp | Meta Cloud API, mock | reads phone profile (sends nothing) | messages + statuses (HMAC-verified) |
| M-Pesa | Daraja (sandbox/live), mock | gets OAuth token | STK callback, C2B confirm/validate |
| Maps | Google, mock | geocodes an address | — |
| eTIMS | mock only (PAUSE-04) | mock | — |

Every connector has a MOCK driver (PAUSE-02: adapters/mocks first). Modules can be built and demoed
without provider credentials; mocks log exactly like real calls.

## Using connectors in code
    app(\App\Integrations\IntegrationManager::class)->maps()->geocode('Kitengela');
    app(\App\Services\Messaging\MessageSender::class)->sms('0712345678', 'Your order is ready', $order, auth()->user());
    app(\App\Services\Payments\MpesaService::class)->requestPayment('0712345678', 1500, 'INV-0012', 'Parts', auth()->user());
Disabled connector → IntegrationDisabledException with a clear message (API: 503 integration_disabled).

## M-Pesa (Payments → M-Pesa)
- Request payment (STK push) → customer PIN prompt → callback updates the transaction.
- C2B: "Register C2B URLs" on the connector page; paybill/till payments appear automatically.
- Duplicate protection: unique checkout_request_id and mpesa_receipt + unique webhook external id.
- No callback? "Check status with Safaricom" (STK query). Mock driver: "Simulate successful payment / cancel".
- Callback URLs avoid words Daraja rejects ("mpesa", "safaricom", "query"…): /webhooks/daraja/{token}/stk.
- Allocation to invoices is M010 and will build on mpesa_transactions.

## REST API — /api/v1
- Administration → API clients: create key (shown ONCE, stored as SHA-256), scopes, IP allow-list,
  rate limit/min, expiry; rotate; revoke. All audited.
- Auth: Authorization: Bearer rsl_XXXXXXXX_<40 chars>
- Idempotency-Key header required on POST /payments/mpesa/stk and /messages/sms.
- One error model: {"error":{"code","message","details","request_id"}}; X-Request-Id on every response.
- Endpoints: GET /ping, GET /users, GET /users/{id}, POST /payments/mpesa/stk, GET /payments/mpesa/{id},
  POST /messages/sms, GET /maps/geocode. Spec: GET /api/v1/openapi.yaml (OpenAPI 3.1).
- Every API call is logged (Integrations → Logs, integration "REST API").

    curl -X POST https://your-host/api/v1/payments/mpesa/stk \
      -H "Authorization: Bearer rsl_…" -H "Idempotency-Key: $(uuidgen)" \
      -H "Content-Type: application/json" \
      -d '{"phone":"0712345678","amount":10,"reference":"TEST1"}'

## Logs
- Integrations → Logs: every outbound call / inbound webhook / API request — timing, HTTP status, redacted payloads.
- Integrations → Webhooks: stored events (received / processed / stored / failed), re-queue failed ones.
- Secrets (passwords, tokens, keys, passkeys, Authorization) are redacted before logging.
- Audit log: integration changes (changed field names only, never secret values), tests, key rotation, STK requests.
  API-originated audit entries show "API: <client name>" and channel "api".
