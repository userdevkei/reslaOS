<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Integrations\Exceptions\IntegrationException;
use App\Models\EtimsCode;
use App\Models\EtimsDevice;
use App\Models\EtimsItem;
use App\Models\EtimsItemClass;
use App\Models\EtimsSync;
use App\Models\Product;
use App\Services\Finance\Etims\EtimsReferenceService;
use App\Support\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * eTIMS item registration (OSCU §3.3.3, TIS verification "item creation process"): each product's KRA classification,
 * product type, origin, packaging and quantity units, and its registration status on every device of the environment.
 */
class EtimsItemController extends Controller
{
    public function __construct(private EtimsReferenceService $reference) {}

    public function index(): View
    {
        $env = rescue(fn () => $this->reference->driver()->integrationEnvironment(), 'sandbox', false);

        return view('integrations.etims-items', [
            'env'          => $env,
            'devices'      => EtimsDevice::with('branch')->where('environment', $env)->where('is_active', true)->get(),
            'syncs'        => EtimsSync::where('environment', $env)->get()->keyBy('kind'),
            'counts'       => ['codes' => EtimsCode::count(), 'classes' => EtimsItemClass::count(), 'unclassified' => $this->reference->unclassifiedCount(),
                               'registered' => EtimsItem::whereNotNull('registered_at')->whereNotNull('product_id')->whereHas('device', fn ($q) => $q->where('environment', $env))->distinct('product_id')->count('product_id')],
            'options'      => $this->options(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $env = rescue(fn () => $this->reference->driver()->integrationEnvironment(), 'sandbox', false);
        $deviceIds = EtimsDevice::where('environment', $env)->pluck('id');
        $query = Product::query()->with(['taxClass:id,etims_code', 'category:id,name'])->whereIn('status', ['active', 'inactive']);
        match ($request->input('state')) {
            'unclassified' => $query->whereNull('etims_item_cls_cd'),
            'unregistered' => $query->whereNotIn('id', EtimsItem::whereIn('etims_device_id', $deviceIds)->whereNotNull('registered_at')->whereNotNull('product_id')->select('product_id')),
            'registered'   => $query->whereIn('id', EtimsItem::whereIn('etims_device_id', $deviceIds)->whereNotNull('registered_at')->whereNotNull('product_id')->select('product_id')),
            'errors'       => $query->whereIn('id', EtimsItem::whereIn('etims_device_id', $deviceIds)->whereNotNull('last_error')->whereNotNull('product_id')->select('product_id')),
            default        => null,
        };
        $regs = fn (Product $p) => EtimsItem::with('device:id,bhf_id')->whereIn('etims_device_id', $deviceIds)->where('product_id', $p->id)->get();
        $classes = [];
        $o = $this->options();

        return DataTable::respond($request, $query, [
            'product' => ['search' => ['sku', 'name', 'oem_number'], 'order' => 'name'],
            'class'   => ['search' => ['etims_item_cls_cd'], 'order' => 'etims_item_cls_cd'],
            'attrs'   => [],
            'kra'     => [],
            'actions' => [],
        ], function (Product $p) use ($regs, &$classes, $o) {
            $r = $regs($p);
            $cls = $p->etims_item_cls_cd;
            $classes[$cls] ??= $cls ? EtimsItemClass::where('item_cls_cd', $cls)->value('name') : null;
            $kra = $r->isEmpty() ? '<span class="badge badge-warning">Not registered</span>'
                : $r->map(fn ($i) => '<div class="small"><span class="mono">' . e($i->item_cd) . '</span> · bhf ' . e($i->device?->bhf_id) . ' '
                    . ($i->registered_at ? '<span class="badge badge-success">Registered</span>' : '<span class="badge badge-danger" title="' . e($i->last_error) . '">Error</span>') . '</div>')->implode('');

            return [
                'product' => '<span class="strong">' . e($p->name) . '</span><div class="muted small mono">' . e($p->sku) . '</div>',
                'class'   => $cls ? '<span class="mono">' . e($cls) . '</span><div class="muted small">' . e(\Illuminate\Support\Str::limit((string) $classes[$cls], 60)) . '</div>' : '<span class="badge badge-warning">Not set</span>',
                'attrs'   => '<span class="small">' . e($o['types'][$p->etims_item_ty_cd ?: ($p->product_type === 'service' ? '3' : '2')] ?? '') . ' · ' . e($p->etims_origin ?: 'default origin')
                             . ' · ' . e($p->etims_pkg_unit ?: 'NT') . '/' . e($p->etims_qty_unit ?: 'U') . ' · tax ' . e($p->taxClass?->etims_code ?: 'B') . '</span>',
                'kra'     => $kra,
                'actions' => view('integrations.partials.etims-item-actions', ['p' => $p, 'o' => $o, 'clsName' => $classes[$cls]])->render(),
            ];
        }, fn (Builder $q) => $q->orderBy('name'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $o = $this->options();
        $d = $request->validate([
            'etims_item_cls_cd' => ['required', 'string', 'max:12', function ($a, $v, $fail) { if (EtimsItemClass::count() && ! EtimsItemClass::where('item_cls_cd', $v)->exists()) { $fail('Unknown KRA item classification — pick from the list (sync it first).'); } }],
            'etims_item_ty_cd'  => ['required', Rule::in(array_keys($o['types']))],
            'etims_origin'      => ['required', 'string', 'size:2'],
            'etims_pkg_unit'    => ['required', 'string', 'max:5'],
            'etims_qty_unit'    => ['required', 'string', 'max:5'],
            'register'          => ['nullable', 'boolean'],
        ]);
        $before = $product->only(array_keys($d));
        $product->forceFill(collect($d)->except('register')->map(fn ($v) => strtoupper(trim((string) $v)))->all())->save();
        audit('product.etims_updated', "eTIMS attributes of {$product->sku} updated", $product, $before, $product->only(array_keys($before)));

        if ($request->boolean('register')) {
            return $this->register($product, true);
        }

        return back()->with('status', "{$product->sku}: eTIMS attributes saved.");
    }

    public function register(Product $product, bool $force = true): RedirectResponse
    {
        [$ok, $msgs] = $this->registerOn($product, $force);

        return back()->with($ok ? 'status' : 'error', "{$product->sku}: " . implode(' ', $msgs));
    }

    /** Register up to 100 classified products that are not yet registered on every ready device. */
    public function registerAll(): RedirectResponse
    {
        $driver = $this->reference->driver();
        $devices = EtimsDevice::where('environment', $driver->integrationEnvironment())->where('is_active', true)->get()->filter->isReady();
        if ($devices->isEmpty()) {
            return back()->with('error', 'No initialised eTIMS device in this environment.');
        }
        $done = $failed = 0;
        $errors = [];
        $todo = Product::where('status', 'active')->whereNotNull('etims_item_cls_cd')
            ->where(function ($q) use ($devices) {
                foreach ($devices as $d) {   // missing on at least one device
                    $q->orWhereNotIn('id', EtimsItem::where('etims_device_id', $d->id)->whereNotNull('registered_at')->whereNotNull('product_id')->select('product_id'));
                }
            })
            ->orderBy('name')->limit(100)->get();
        foreach ($todo as $p) {
            [$ok, $msg] = $this->registerOn($p, false);
            if ($ok) {
                $done++;
            } else {
                $failed++;
                $errors[] = "{$p->sku}: " . implode(' ', $msg);
            }
        }
        audit('etims.items_registered', "eTIMS bulk registration: {$done} ok, {$failed} failed", null);

        return back()->with($failed ? 'error' : 'status', "Registered {$done} product(s) with KRA" . ($failed ? ", {$failed} failed — " . implode(' | ', array_slice($errors, 0, 3)) : '.')
            . ($todo->count() === 100 ? ' More remain: click again.' : ''));
    }

    public function syncCodes(Request $request): RedirectResponse
    {
        return $this->runSync(fn () => $this->reference->syncCodes($request->boolean('full')));
    }

    public function syncClasses(Request $request): RedirectResponse
    {
        return $this->runSync(fn () => $this->reference->syncItemClasses($request->boolean('full')));
    }

    /** Choices remote search: [{value, label}] */
    public function classes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json(EtimsItemClass::where('use_yn', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('item_cls_cd', 'like', "{$q}%")->orWhere('name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%')))
            ->orderByDesc('level')->orderBy('name')->limit(40)->get()
            ->map(fn ($c) => ['value' => $c->item_cls_cd, 'label' => $c->label() . ($c->tax_ty_cd ? " (tax {$c->tax_ty_cd})" : '')]));
    }

    /* ---------------- helpers ---------------- */

    private function registerOn(Product $product, bool $force): array
    {
        $driver = $this->reference->driver();
        $devices = EtimsDevice::where('environment', $driver->integrationEnvironment())->where('is_active', true)->get()->filter->isReady();
        if ($devices->isEmpty()) {
            return [false, ['No initialised eTIMS device in this environment.']];
        }
        $msgs = [];
        $ok = true;
        foreach ($devices as $device) {
            try {
                $item = $driver->registerProduct($product, $device, $force);
                $msgs[] = "registered as {$item->item_cd} (bhf {$device->bhf_id}).";
            } catch (Throwable $e) {
                $ok = false;
                $msgs[] = "bhf {$device->bhf_id}: " . \Illuminate\Support\Str::limit($e->getMessage(), 250);
            }
        }
        audit('product.etims_registered', "{$product->sku} eTIMS registration: " . implode(' ', $msgs), $product);

        return [$ok, $msgs];
    }

    private function runSync(callable $fn): RedirectResponse
    {
        try {
            [, $msg] = $fn();

            return back()->with('status', $msg);
        } catch (Throwable $e) {
            return back()->with('error', \Illuminate\Support\Str::limit($e->getMessage(), 400));
        }
    }

    private function options(): array
    {
        return [
            'types'   => EtimsCode::options(EtimsCode::PRODUCT_TYPE),
            'nations' => EtimsCode::options(EtimsCode::NATION),
            'pkg'     => EtimsCode::options(EtimsCode::PKG_UNIT),
            'qty'     => EtimsCode::options(EtimsCode::QTY_UNIT),
        ];
    }
}
