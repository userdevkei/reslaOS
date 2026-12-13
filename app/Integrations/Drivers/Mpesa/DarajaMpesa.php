<?php

namespace App\Integrations\Drivers\Mpesa;

use App\Integrations\Contracts\MpesaGateway;
use App\Integrations\Drivers\Driver;
use App\Integrations\Exceptions\IntegrationException;
use App\Integrations\Support\Result;
use Illuminate\Support\Facades\Cache;

/**
 * Safaricom Daraja. Callback URLs must be public HTTPS and must not contain words Safaricom blocks
 * (e.g. "mpesa", "safaricom", "query", "exec") — hence /webhooks/daraja/{token}/stk.
 */
class DarajaMpesa extends Driver implements MpesaGateway
{
    public function stkPush(string $phone, int $amount, string $reference, string $description, string $callbackUrl): Result
    {
        [$password, $timestamp] = $this->stkPassword();
        $buyGoods = $this->integration->setting('transaction_type') === 'CustomerBuyGoodsOnline';

        $response = $this->http->send($this->integration, 'mpesa.stk_push', 'POST', $this->base() . '/mpesa/stkpush/v1/processrequest', [
            'token' => $this->accessToken(),
            'json'  => [
                'BusinessShortCode' => $this->integration->setting('shortcode'),
                'Password'          => $password,
                'Timestamp'         => $timestamp,
                'TransactionType'   => $this->integration->setting('transaction_type', 'CustomerPayBillOnline'),
                'Amount'            => $amount,
                'PartyA'            => $phone,
                'PartyB'            => $buyGoods ? $this->integration->setting('till_number') : $this->integration->setting('shortcode'),
                'PhoneNumber'       => $phone,
                'CallBackURL'       => $callbackUrl,
                'AccountReference'  => mb_substr($reference, 0, 12),
                'TransactionDesc'   => mb_substr($description, 0, 13),
            ],
        ]);

        if ($response->successful() && (string) $response->json('ResponseCode') === '0') {
            return Result::ok((string) $response->json('CustomerMessage', 'Request sent'), $response->json('CheckoutRequestID'), [
                'merchant_request_id' => $response->json('MerchantRequestID'),
                'checkout_request_id' => $response->json('CheckoutRequestID'),
                'customer_message'    => $response->json('CustomerMessage'),
            ]);
        }

        return Result::fail($response->json('errorMessage') ?? $response->json('ResponseDescription') ?? 'HTTP ' . $response->status());
    }

    public function stkQuery(string $checkoutRequestId): Result
    {
        [$password, $timestamp] = $this->stkPassword();

        $response = $this->http->send($this->integration, 'mpesa.stk_status', 'POST', $this->base() . '/mpesa/stkpushquery/v1/query', [
            'token' => $this->accessToken(),
            'json'  => [
                'BusinessShortCode' => $this->integration->setting('shortcode'),
                'Password'          => $password,
                'Timestamp'         => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ],
        ]);

        if ($response->json('ResultCode') !== null) {
            return Result::ok((string) $response->json('ResultDesc'), $checkoutRequestId, [
                'result_code' => (int) $response->json('ResultCode'),
                'result_desc' => (string) $response->json('ResultDesc'),
            ]);
        }

        // e.g. "The transaction is being processed" while the customer has the prompt open
        return Result::fail($response->json('errorMessage') ?? 'HTTP ' . $response->status());
    }

    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): Result
    {
        $version  = $this->integration->setting('c2b_version', 'v1') === 'v2' ? 'v2' : 'v1';
        $response = $this->http->send($this->integration, 'mpesa.c2b_register', 'POST', $this->base() . "/mpesa/c2b/{$version}/registerurl", [
            'token' => $this->accessToken(),
            'json'  => [
                'ShortCode'       => $this->integration->setting('shortcode'),
                'ResponseType'    => 'Completed',
                'ConfirmationURL' => $confirmationUrl,
                'ValidationURL'   => $validationUrl,
            ],
        ]);

        return $response->successful() && in_array((string) $response->json('ResponseCode'), ['0', '00000000'], true)
            ? Result::ok((string) $response->json('ResponseDescription', 'URLs registered'))
            : Result::fail($response->json('errorMessage') ?? $response->json('ResponseDescription') ?? 'HTTP ' . $response->status());
    }

    public function test(array $input = []): Result
    {
        Cache::forget($this->tokenCacheKey());
        $this->accessToken();

        return Result::ok('Authenticated with Daraja (' . $this->integration->environment . '). Access token issued.');
    }

    /* ------------------------------------------------------------------ */

    private function accessToken(): string
    {
        // Tokens live ~1h; cache for 50 min. Key includes updated_at so new credentials take effect immediately.
        return Cache::remember($this->tokenCacheKey(), 3000, function () {
            $response = $this->http->send($this->integration, 'mpesa.oauth', 'GET', $this->base() . '/oauth/v1/generate', [
                'basic' => [(string) $this->integration->setting('consumer_key'), (string) $this->integration->setting('consumer_secret')],
                'query' => ['grant_type' => 'client_credentials'],
            ]);

            $token = $response->json('access_token');
            if (! $response->successful() || ! $token) {
                throw new IntegrationException('Daraja authentication failed: ' . ($response->json('errorMessage') ?? 'HTTP ' . $response->status() . ' — check consumer key/secret and environment.'));
            }

            return $token;
        });
    }

    private function tokenCacheKey(): string
    {
        return 'daraja.token.' . $this->integration->getKey() . '.' . $this->integration->environment . '.' . $this->integration->updated_at?->timestamp;
    }

    /** Password = base64(shortcode + passkey + timestamp), timestamp in Kenyan time. */
    private function stkPassword(): array
    {
        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        return [base64_encode($this->integration->setting('shortcode') . $this->integration->setting('passkey') . $timestamp), $timestamp];
    }

    private function base(): string
    {
        return $this->integration->isLive() ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
    }
}
