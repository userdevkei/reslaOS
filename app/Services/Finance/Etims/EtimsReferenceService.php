<?php

namespace App\Services\Finance\Etims;

use App\Integrations\Drivers\Etims\OscuEtims;
use App\Integrations\Exceptions\EtimsSetupException;
use App\Integrations\IntegrationManager;
use App\Models\EtimsCode;
use App\Models\EtimsItemClass;
use App\Models\EtimsSync;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * KRA reference data (OSCU spec §3.3.2–3.3.3): code lists and item classifications, fetched incrementally
 * with lastReqDt (spec §2.2: the TIS keeps the last successful request time per kind of data).
 */
class EtimsReferenceService
{
    public function __construct(private IntegrationManager $integrations) {}

    public function driver(): OscuEtims
    {
        $connector = $this->integrations->get('etims');
        $driver = $this->integrations->instantiate($connector);
        if (! $driver instanceof OscuEtims) {
            throw new EtimsSetupException('Select the "KRA eTIMS OSCU" driver on Integrations → KRA eTIMS first.');
        }

        return $driver;
    }

    /** @return array{0:int,1:string} rows saved, message */
    public function syncCodes(bool $full = false): array
    {
        return $this->sync('codes', $full, function (array $json) {
            $n = 0;
            foreach ((array) data_get($json, 'data.clsList', []) as $cls) {
                foreach ((array) ($cls['dtlList'] ?? []) as $c) {
                    EtimsCode::updateOrCreate(['cd_cls' => (string) $cls['cdCls'], 'cd' => (string) $c['cd']], [
                        'cd_cls_nm' => mb_substr((string) ($cls['cdClsNm'] ?? ''), 0, 60), 'cd_nm' => mb_substr((string) ($c['cdNm'] ?? $c['cd']), 0, 120),
                        'cd_desc' => isset($c['cdDesc']) ? mb_substr((string) $c['cdDesc'], 0, 500) : null, 'user_dfn_cd1' => $c['userDfnCd1'] ?? null,
                        'srt_ord' => (int) ($c['srtOrd'] ?? 0), 'use_yn' => ($c['useYn'] ?? 'Y') === 'Y',
                    ]);
                    $n++;
                }
            }

            return $n;
        });
    }

    public function syncItemClasses(bool $full = false): array
    {
        return $this->sync('item_classes', $full, function (array $json) {
            $rows = (array) data_get($json, 'data.itemClsList', []);
            foreach (array_chunk($rows, 500) as $chunk) {
                $now = now();
                DB::table('etims_item_classes')->upsert(array_map(fn ($r) => [
                    'id' => EtimsItemClass::generateStringId(), 'item_cls_cd' => (string) $r['itemClsCd'], 'name' => mb_substr((string) ($r['itemClsNm'] ?? ''), 0, 200),
                    'level' => is_numeric($r['itemClsLvl'] ?? null) ? (int) $r['itemClsLvl'] : null, 'tax_ty_cd' => $r['taxTyCd'] ?? null,
                    'use_yn' => ($r['useYn'] ?? 'Y') === 'Y', 'created_at' => $now, 'updated_at' => $now,
                ], $chunk), ['item_cls_cd'], ['name', 'level', 'tax_ty_cd', 'use_yn', 'updated_at']);
            }

            return count($rows);
        });
    }

    /** Products whose classification / units are still missing (blocks item registration). */
    public function unclassifiedCount(): int
    {
        return Product::where('status', 'active')->whereNull('etims_item_cls_cd')->count();
    }

    private function sync(string $kind, bool $full, callable $store): array
    {
        $driver = $this->driver();
        $device = $driver->defaultDevice() ?? throw new EtimsSetupException('Initialise an eTIMS device first (Devices section).');
        $env = $driver->integrationEnvironment();
        $state = EtimsSync::for($env, $kind);
        $from = $full ? '20180101000000' : $state->last_req_dt;
        $startedAt = now('Africa/Nairobi')->format('YmdHis');

        try {
            $json = $driver->request($kind, ['lastReqDt' => $from], $device, allowEmpty: true);
            $n = (string) ($json['resultCd'] ?? '') === '001' ? 0 : DB::transaction(fn () => $store($json));
        } catch (Throwable $e) {
            $state->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        $state->forceFill(['last_req_dt' => $startedAt, 'rows' => $n, 'synced_at' => now(), 'last_error' => null])->save();
        audit('etims.sync_' . $kind, "eTIMS {$kind} synced: {$n} rows", null);

        return [$n, $n ? "{$n} " . str_replace('_', ' ', $kind) . ' updated from KRA.' : 'Already up to date.'];
    }
}
