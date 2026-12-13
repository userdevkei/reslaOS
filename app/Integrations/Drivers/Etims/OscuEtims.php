<?php

namespace App\Integrations\Drivers\Etims;

use App\Integrations\Contracts\TaxInvoicing;
use App\Integrations\Drivers\Driver;
use App\Integrations\Exceptions\EtimsSetupException;
use App\Integrations\Exceptions\IntegrationException;
use App\Integrations\Support\Result;
use App\Models\EtimsCode;
use App\Models\EtimsDevice;
use App\Models\EtimsItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * KRA eTIMS OSCU (spec v2.0, April 2023), system to system.
 *
 * Two KRA endpoints: the simulation sandbox (etims-api-sbx…/etims-api, own PIN, headers tin/bhfId/cmcKey) and
 * GavaConnect automated testing (sbx.kra.go.ke/etims-oscu/api/v1, bearer token + apigee_app_id, dummy PIN).
 * Path names differ between the two (PATHS). resultCd "000" = success, "001" = no search result.
 */
class OscuEtims extends Driver implements TaxInvoicing
{
    /** Endpoint per function: [simulation sandbox, GavaConnect automated testing] (GavaConnect guide §7). */
    public const PATHS = [
        'init'            => ['selectInitOsdcInfo', 'initialize'],
        'codes'           => ['selectCodeList', 'selectCodeList'],
        'item_classes'    => ['selectItemClsList', 'selectItemClass'],
        'customer_pin'    => ['selectCustomer', 'customerPinInfo'],
        'branches'        => ['selectBhfList', 'branchList'],
        'notices'         => ['selectNoticeList', 'selectNoticeList'],
        'save_customer'   => ['saveBhfCustomer', 'branchSendCustomerInfo'],
        'save_user'       => ['saveBhfUser', 'branchUserAccount'],
        'save_insurance'  => ['saveBhfInsurance', 'branchInsuranceInfo'],
        'imports'         => ['selectImportItemList', 'importedItemInfo'],
        'update_import'   => ['updateImportItem', 'importedItemConvertedInfo'],
        'items'           => ['selectItemList', 'itemInfo'],
        'save_item'       => ['saveItem', 'saveItem'],
        'item_composition'=> ['saveItemComposition', 'saveItemComposition'],
        'purchases'       => ['selectTrnsPurchaseSalesList', 'getPurchaseTransactionInfo'],
        'save_purchase'   => ['insertTrnsPurchase', 'sendPurchaseTransactionInfo'],
        'sale'            => ['saveTrnsSalesOsdc', 'sendSalesTransaction'],
        'sales'           => ['selectTrnsSalesList', 'selectSalesTransactions'],
        'invoice_detail'  => ['selectInvoiceDetails', 'selectInvoiceDetail'],
        'stock_moves'     => ['selectStockMoveList', 'selectStockMoveLists'],
        'stock_io'        => ['insertStockIO', 'insert/stockIO'],
        'stock_master'    => ['saveStockMaster', 'save/stockMaster'],
    ];

    public function name(): string { return 'oscu'; }

    /* ---------------- Test & device initialisation ---------------- */

    public function test(array $input = []): Result
    {
        if ($this->usesOAuth()) {
            Cache::forget($this->tokenCacheKey());
            $this->accessToken();
        }

        $device = $this->defaultDevice();
        if (! $device) {
            return Result::ok(($this->usesOAuth() ? 'GavaConnect token issued. ' : '') . "No initialised {$this->integration->environment} device yet: add one under Devices and click Initialise.");
        }

        $this->request('codes', ['lastReqDt' => '20180520000000'], $device, allowEmpty: true);

        return Result::ok("Connected to KRA OSCU ({$this->integration->environment}) as {$this->tin()} using device {$device->label()}.");
    }

    /** selectInitOsdcInfo (§3.3.1): KRA returns cmcKey, sdcId and mrcNo once per device serial. */
    public function initialise(EtimsDevice $device): Result
    {
        $json = $this->request('init', ['dvcSrlNo' => $device->device_serial], $device, withKey: false);
        $info = data_get($json, 'data.info', []);

        if (blank($info['cmcKey'] ?? null)) {
            throw new IntegrationException('KRA did not return a cmcKey (902 = device already installed). If this serial was initialised before, enter the cmcKey you received manually, or ask eTIMSintegratorsupport@kra.go.ke to reinitialise it.');
        }

        $device->forceFill([
            'cmc_key' => $info['cmcKey'], 'sdc_id' => $info['sdcId'] ?? $info['sdicId'] ?? null, 'mrc_no' => $info['mrcNo'] ?? null,
            'status' => 'ready', 'last_error' => null, 'initialised_at' => now(),
        ])->save();

        return Result::ok('Device initialised: ' . ($info['taxprNm'] ?? '') . ' · ' . ($info['bhfNm'] ?? 'branch ' . $device->bhf_id) . ' · CU ' . ($info['sdcId'] ?? $info['sdicId'] ?? '?') . '.');
    }

    /** Ready device of the connector's environment for reference-data calls (head office first). */
    public function defaultDevice(): ?EtimsDevice
    {
        return EtimsDevice::where('environment', $this->integration->environment)->where('is_active', true)
            ->orderByRaw('branch_id IS NOT NULL')->orderBy('bhf_id')->get()->first(fn ($d) => $d->isReady());
    }

    /* ---------------- Items (§3.3.3.2 saveItem) ---------------- */

    /** Register (or re-send) a product with KRA on a device. Returns the registry row. */
    public function registerProduct(Product $product, EtimsDevice $device, bool $force = false): EtimsItem
    {
        $product->loadMissing('taxClass');
        $attrs = $this->productAttributes($product);

        // Default unit price (incl. VAT) from the branch's price list; 0 when the product has no price yet.
        $priced = rescue(fn () => app(\App\Services\Pricing\PricingService::class)->resolve($product, null, $device->branch_id), [], false);
        $net = (float) ($priced['reference_price'] ?? 0);
        $gross = $net * (1 + (float) ($product->taxClass?->rate ?? 0) / 100);

        return $this->saveItem($device, (string) $product->id, $product->id, $product->name, $attrs, $gross, $force);
    }

    /** eTIMS attributes of a product, with defaults; throws a set-up error when the classification is missing. */
    public function productAttributes(Product $product): array
    {
        $service = $product->product_type === 'service';
        $class = $product->etims_item_cls_cd ?: $this->integration->setting($service ? 'item_class_service' : 'item_class_goods');
        if (blank($class)) {
            throw new EtimsSetupException("No eTIMS item classification for {$product->sku}: set it on eTIMS items, or a default on the connector.");
        }

        return [
            'cls' => $class,
            'type' => $product->etims_item_ty_cd ?: ($service ? '3' : '2'),
            'origin' => $product->etims_origin ?: (string) $this->integration->setting('origin', 'KE'),
            'pkg' => $product->etims_pkg_unit ?: (string) $this->integration->setting('pkg_unit', 'NT'),
            'qty' => $product->etims_qty_unit ?: (string) $this->integration->setting('qty_unit', 'U'),
            'tax' => $product->taxClass?->etims_code ?: 'B',
        ];
    }

    private function saveItem(EtimsDevice $device, string $ref, ?string $productId, string $name, array $a, float $price, bool $force = false): EtimsItem
    {
        $item = EtimsItem::where('etims_device_id', $device->id)->where('ref', $ref)->first();
        if ($item?->registered_at && ! $force) {
            return $item;
        }

        $item ??= DB::transaction(function () use ($device, $ref, $productId, $name, $a) {
            EtimsDevice::whereKey($device->id)->lockForUpdate()->first();
            $seq = EtimsItem::where('etims_device_id', $device->id)->count() + 1;

            // Item code (§4.19): origin + product type + packaging unit + quantity unit + 7-digit sequence.
            return EtimsItem::create([
                'etims_device_id' => $device->id, 'ref' => $ref, 'product_id' => $productId,
                'item_cd' => strtoupper($a['origin'] . $a['type'] . $a['pkg'] . $a['qty']) . str_pad((string) $seq, 7, '0', STR_PAD_LEFT),
                'item_cls_cd' => $a['cls'], 'name' => mb_substr($name, 0, 200),
            ]);
        });

        try {
            $this->request('save_item', [
                'itemCd' => $item->item_cd, 'itemClsCd' => $a['cls'], 'itemTyCd' => $a['type'], 'itemNm' => mb_substr($name, 0, 200), 'itemStdNm' => null,
                'orgnNatCd' => $a['origin'], 'pkgUnitCd' => $a['pkg'], 'qtyUnitCd' => $a['qty'], 'taxTyCd' => $a['tax'],
                'btchNo' => null, 'bcd' => null, 'dftPrc' => round($price, 2),
                'grpPrcL1' => null, 'grpPrcL2' => null, 'grpPrcL3' => null, 'grpPrcL4' => null, 'grpPrcL5' => null,
                'addInfo' => null, 'sftyQty' => null, 'isrcAplcbYn' => 'N', 'useYn' => 'Y',
            ] + $this->registrant(), $device);
        } catch (IntegrationException $e) {
            $item->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        $item->forceFill(['item_cls_cd' => $a['cls'], 'item_ty_cd' => $a['type'], 'pkg_unit' => $a['pkg'], 'qty_unit' => $a['qty'], 'tax_ty_cd' => $a['tax'],
            'name' => mb_substr($name, 0, 200), 'registered_at' => now(), 'last_error' => null])->save();

        return $item;
    }

    private function registerLine(InvoiceLine $line, EtimsDevice $device): EtimsItem
    {
        if ($line->product_id && ($product = Product::find($line->product_id))) {
            return $this->registerProduct($product, $device);
        }

        // Labour / free-text lines: one service item per distinct description.
        $class = $this->integration->setting('item_class_service');
        if (blank($class)) {
            throw new EtimsSetupException('Set the eTIMS item classification for labour / services on the connector.');
        }
        $a = ['cls' => $class, 'type' => '3', 'origin' => 'KE', 'pkg' => (string) $this->integration->setting('pkg_unit', 'NT'),
            'qty' => (string) $this->integration->setting('qty_unit', 'U'), 'tax' => $line->etims_tax_code ?: 'B'];

        return $this->saveItem($device, 'svc:' . sha1(mb_strtolower(trim($line->description))), null, $line->description, $a,
            (float) $line->unit_price * (1 + (float) $line->tax_rate / 100));
    }

    /* ---------------- Sales & credit notes (§3.3.6) ---------------- */

    public function transmit(Invoice $invoice, array $payload): array
    {
        $invoice->loadMissing(['lines', 'original']);
        $device = $invoice->etims_device_id ? EtimsDevice::find($invoice->etims_device_id) : EtimsDevice::forBranch($invoice->branch_id, $this->integration->environment);

        if (! $device?->isReady()) {
            return ['ok' => false, 'setup' => true, 'error' => 'No initialised eTIMS device for this branch (' . $this->integration->environment . '). Set one up under Integrations → KRA eTIMS → Devices.', 'request' => $payload];
        }

        $credit = $invoice->isCredit();
        if ($credit && ! $invoice->original?->etims_invc_no) {
            // The original was signed outside OSCU (portal / manual): KRA cannot link this credit note automatically.
            return ['ok' => false, 'manual' => true, 'error' => null, 'request' => $payload];
        }

        try {
            $this->tin();
            $registered = [];
            foreach ($invoice->lines as $line) {
                $registered[$line->id] = $this->registerLine($line, $device);
            }
        } catch (EtimsSetupException $e) {
            return ['ok' => false, 'setup' => true, 'error' => $e->getMessage(), 'request' => $payload];
        }
        $invcNo = $this->sequence($invoice, $device);   // only once the invoice can actually be sent: no number burnt on set-up errors

        $body = $this->saleBody($invoice, $invcNo, $credit, $registered);

        try {
            $json = $this->request('sale', $body, $device);
        } catch (IntegrationException $e) {
            if (preg_match('/\b(921|994)\b|duplicat|already exist|overlapped/i', $e->getMessage())) {
                // A previous attempt was accepted but the reply was lost: never resend under a new number.
                return ['ok' => false, 'manual' => true, 'error' => "KRA already holds invcNo {$invcNo}. Look it up on the eTIMS portal and enter the CU number.", 'request' => $body];
            }

            return ['ok' => false, 'error' => $e->getMessage(), 'request' => $body];
        }

        $d = (array) data_get($json, 'data', []);
        $sdc = $device->sdc_id;
        $cur = $d['curRcptNo'] ?? $d['rcptNo'] ?? null;
        $sign = $d['rcptSign'] ?? null;
        $sdcAt = filled($d['sdcDateTime'] ?? null) ? Carbon::createFromFormat('YmdHis', $d['sdcDateTime'], 'Africa/Nairobi') : null;

        return [
            'ok'            => true,
            'invoice_no'    => trim(($sdc ? "{$sdc}/" : '') . ($cur ?? $invcNo)) . ($credit ? ' NC' : ''),
            'cu_serial'     => $sdc,
            'signature'     => $sign,
            'qr'            => $sign ? $this->qrBase() . $this->tin() . $device->bhf_id . $sign : null,
            'rcpt_no'       => is_numeric($cur) ? (int) $cur : null,
            'total_rcpt_no' => is_numeric($d['totRcptNo'] ?? null) ? (int) $d['totRcptNo'] : null,
            'internal_data' => $d['intrlData'] ?? null,
            'sdc_at'        => $sdcAt,
            'mrc_no'        => $device->mrc_no,
            'request'       => $body,
            'response'      => $json,
        ];
    }

    /** OSCU invcNo: integer, unique and sequential per device. Assigned once; retries reuse it. */
    private function sequence(Invoice $invoice, EtimsDevice $device): int
    {
        if ($invoice->etims_invc_no) {
            return (int) $invoice->etims_invc_no;
        }

        return DB::transaction(function () use ($invoice, $device) {
            $locked = EtimsDevice::whereKey($device->id)->lockForUpdate()->first();
            $next   = $locked->last_invc_no + 1;
            $locked->forceFill(['last_invc_no' => $next])->save();
            $invoice->forceFill(['etims_device_id' => $device->id, 'etims_invc_no' => $next])->save();

            return $next;
        });
    }

    /**
     * TrnsSalesSaveWrReq. Amounts are tax-inclusive (KRA sample: taxblAmtB 10500, taxAmtB 1602 = 10500×16/116 rounded).
     * @param array<string, EtimsItem> $registered keyed by invoice line id
     */
    private function saleBody(Invoice $inv, int $invcNo, bool $credit, array $registered): array
    {
        $rates = EtimsCode::taxRates();
        $sum = array_fill_keys(array_keys($rates), ['taxable' => 0.0, 'tax' => 0.0]);
        $items = [];

        foreach ($inv->lines->values() as $i => $l) {
            $code  = $l->etims_tax_code ?: 'B';
            $q     = abs((float) $l->quantity);
            $gross = round(abs((float) $l->line_total) + abs((float) $l->tax_amount), 2);
            $tax   = round(abs((float) $l->tax_amount), 2);
            $disc  = round(abs((float) ($l->discount_amount ?? 0)), 2);
            $sum[$code]['taxable'] += $gross;
            $sum[$code]['tax']     += $tax;
            $item = $registered[$l->id];

            $items[] = [
                'itemSeq' => $i + 1, 'itemCd' => $item->item_cd, 'itemClsCd' => $item->item_cls_cd, 'itemNm' => mb_substr($l->description, 0, 200), 'bcd' => null,
                'pkgUnitCd' => $item->pkg_unit ?: 'NT', 'pkg' => $q, 'qtyUnitCd' => $item->qty_unit ?: 'U', 'qty' => $q,
                'prc' => $q > 0 ? round(($gross + $disc) / $q, 2) : $gross, 'splyAmt' => round($gross + $disc, 2),
                'dcRt' => $gross + $disc > 0 ? round($disc / ($gross + $disc) * 100, 2) : 0, 'dcAmt' => $disc,
                'isrccCd' => null, 'isrccNm' => null, 'isrcRt' => null, 'isrcAmt' => null,
                'taxTyCd' => $code, 'taxblAmt' => $gross, 'taxAmt' => $tax, 'totAmt' => $gross,
            ];
        }

        $now = now('Africa/Nairobi');
        $pin = strtoupper(trim((string) $inv->customer_pin));
        $pin = preg_match('/^[AP]\d{9}[A-Z]$/', $pin) ? $pin : null;
        $total = round(array_sum(array_column($sum, 'taxable')), 2);
        $taxTotal = round(array_sum(array_column($sum, 'tax')), 2);

        $body = [
            'trdInvcNo' => $inv->number, 'invcNo' => $invcNo, 'orgInvcNo' => $credit ? (int) $inv->original->etims_invc_no : 0,
            'custTin' => $pin, 'custNm' => mb_substr((string) $inv->customer_name, 0, 60),
            'salesTyCd' => 'N', 'rcptTyCd' => $credit ? 'R' : 'S',
            'pmtTyCd' => $this->paymentType($inv),
            'salesSttsCd' => '02', 'cfmDt' => $now->format('YmdHis'), 'salesDt' => $inv->invoice_date->format('Ymd'),
            'stockRlsDt' => $now->format('YmdHis'), 'cnclReqDt' => null, 'cnclDt' => null,
            'rfdDt' => $credit ? $now->format('YmdHis') : null,
            'rfdRsnCd' => $credit ? ($inv->etims_refund_reason ?? (string) $this->integration->setting('refund_reason', '06')) : null,
            'totItemCnt' => count($items),
        ];
        foreach ($rates as $c => $rate) { $body["taxblAmt{$c}"] = round($sum[$c]['taxable'], 2); }
        foreach ($rates as $c => $rate) { $body["taxRt{$c}"] = $rate; }
        foreach ($rates as $c => $rate) { $body["taxAmt{$c}"] = round($sum[$c]['tax'], 2); }

        return $body + [
            'totTaxblAmt' => $total, 'totTaxAmt' => $taxTotal, 'totAmt' => $total, 'prchrAcptcYn' => 'N', 'remark' => $credit ? ('Credit note for ' . $inv->original->number) : null,
            'receipt' => ['custTin' => $pin, 'custMblNo' => $inv->customer?->phone ? mb_substr($inv->customer->phone, 0, 20) : null, 'rcptPbctDt' => $now->format('YmdHis'),
                'trdeNm' => mb_substr((string) (setting('organization.name') ?: config('app.name')), 0, 20), 'adrs' => mb_substr((string) setting('organization.address'), 0, 200) ?: null,
                'topMsg' => null, 'btmMsg' => mb_substr($inv->number, 0, 20), 'prchrAcptcYn' => 'N'],
            'itemList' => $items,
        ] + $this->registrant();
    }

    /** Payment method (§4.11): from the receipts allocated so far, else credit when there are payment terms. */
    private function paymentType(Invoice $inv): string
    {
        $methods = DB::table('allocations')->join('payments', 'payments.id', '=', 'allocations.payment_id')
            ->where('allocations.invoice_id', $inv->isCredit() ? $inv->original_invoice_id : $inv->id)->pluck('payments.method')->unique()->values();
        $map = ['cash' => '01', 'mpesa' => '06', 'mobile_money' => '06', 'airtel' => '06', 'card' => '05', 'cheque' => '04', 'bank' => '07', 'bank_transfer' => '07', 'eft' => '07', 'rtgs' => '07'];
        if ($methods->count() === 1 && isset($map[$methods[0]])) {
            return $map[$methods[0]];
        }
        if ($methods->count() > 1) {
            return '03';
        }

        return $inv->due_date && $inv->due_date->gt($inv->invoice_date) ? '02' : '01';
    }

    /* ---------------- Reference data ---------------- */

    public function integrationEnvironment(): string
    {
        return (string) $this->integration->environment;
    }

    /** Generic call for services outside this class (reference sync, stock, purchases…). */
    public function request(string $key, array $body, EtimsDevice $device, bool $withKey = true, bool $allowEmpty = false): array
    {
        return $this->call('etims.' . $key, $key, $body, $device, $withKey, $allowEmpty);
    }

    /* ---------------- Transport ---------------- */

    /** POSTs to {base}/{endpoint}; throws unless resultCd is 000 (or 001 "no data" when allowed). */
    private function call(string $op, string $endpoint, array $body, EtimsDevice $device, bool $withKey = true, bool $allowEmpty = false): array
    {
        $headers = ['tin' => $this->tin(), 'bhfId' => $device->bhf_id];
        if ($withKey) {
            $headers['cmcKey'] = (string) $device->cmc_key;
        }

        if ($this->usesOAuth() && filled($this->integration->setting('apigee_app_id'))) {
            $headers['apigee_app_id'] = (string) $this->integration->setting('apigee_app_id');
        }
        $endpoint = self::PATHS[$endpoint][$this->usesOAuth() ? 1 : 0] ?? $endpoint;

        $options = ['headers' => $headers, 'json' => ['tin' => $this->tin(), 'bhfId' => $device->bhf_id] + $body, 'retries' => 0, 'timeout' => 40];
        if ($this->usesOAuth()) {
            $options['token'] = $this->accessToken();
        }

        $url      = rtrim($this->baseUrl(), '/') . '/' . $endpoint;
        $response = $this->http->send($this->integration, $op, 'POST', $url, $options);
        $json     = (array) $response->json();
        $code     = (string) ($json['resultCd'] ?? '');

        if ($code === '000' || ($allowEmpty && $code === '001')) {
            return $json;
        }

        // KRA replies {resultCd, resultMsg}; the GavaConnect gateway replies {errorCode, errorMessage} / {fault:{faultstring}} / {message}.
        $gateway = $json['errorMessage'] ?? $json['error_description'] ?? data_get($json, 'fault.faultstring') ?? $json['message'] ?? $json['error'] ?? null;
        $msg = $json['resultMsg'] ?? ($response->successful() ? 'Unexpected reply' : 'HTTP ' . $response->status() . " from {$url}")
            . (! isset($json['resultMsg']) && is_string($gateway) ? " — {$gateway}" : '')
            . (! isset($json['resultMsg']) && ! $gateway && trim($response->body()) !== '' ? ' — ' . \Illuminate\Support\Str::limit(trim(strip_tags($response->body())), 200) : '');
        if ($this->usesOAuth() && blank($this->integration->setting('apigee_app_id'))) {
            $msg .= ' (GavaConnect mode needs the apigee_app_id, Application Test PIN and Device Serial Number from "Initiate Go-Live" on your GavaConnect app.)';
        }
        if ($response->status() === 404) {
            $msg .= ' — wrong base URL for this endpoint. Check the KRA endpoint mode and base URL on the eTIMS connector.';
        } elseif (in_array($response->status(), [401, 403], true)) {
            $msg .= ' — rejected credentials. Check the authentication mode and GavaConnect key/secret.';
        }
        throw new IntegrationException('KRA eTIMS ' . ($code !== '' ? "{$code}: " : '') . $msg);
    }

    private function accessToken(): string
    {
        return Cache::remember($this->tokenCacheKey(), 3000, function () {
            $url = $this->integration->setting($this->integration->isLive() ? 'live_token_url' : 'sandbox_token_url');
            $response = $this->http->send($this->integration, 'etims.oauth', 'GET', (string) $url, [
                'basic' => [(string) $this->integration->setting('consumer_key'), (string) $this->integration->setting('consumer_secret')],
                'query' => ['grant_type' => 'client_credentials'],
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! $token) {
                throw new IntegrationException('GavaConnect authentication failed: ' . ($response->json('errorMessage') ?? $response->json('error_description') ?? 'HTTP ' . $response->status()) . ' — check the consumer key/secret and environment.');
            }

            return $token;
        });
    }

    private function tokenCacheKey(): string
    {
        return 'etims.token.' . $this->integration->getKey() . '.' . $this->integration->environment . '.' . $this->integration->updated_at?->timestamp;
    }

    private function usesOAuth(): bool
    {
        return $this->integration->setting('auth', 'none') === 'gavaconnect';
    }

    private function baseUrl(): string
    {
        return (string) $this->integration->setting($this->integration->isLive() ? 'live_url' : ($this->usesOAuth() ? 'gava_url' : 'sandbox_url'));
    }

    private function qrBase(): string
    {
        return $this->integration->isLive()
            ? 'https://etims.kra.go.ke/common/link/etims/receipt/indexEtimsInvoiceData?Data='
            : 'https://etims-sbx.kra.go.ke/common/link/etims/receipt/indexEtimsInvoiceData?Data=';
    }

    public function tin(): string
    {
        $tin = strtoupper(trim((string) ($this->integration->setting('tin') ?: setting('organization.kra_pin'))));
        if ($tin === '') {
            throw new EtimsSetupException('Taxpayer PIN missing: set it on the eTIMS connector or in Settings → Organisation.');
        }

        return $tin;
    }

    private function registrant(): array
    {
        $id = mb_substr((string) $this->integration->setting('user_id', 'RESLA'), 0, 20);

        return ['regrId' => $id, 'regrNm' => 'RESLA OS', 'modrId' => $id, 'modrNm' => 'RESLA OS'];
    }
}
