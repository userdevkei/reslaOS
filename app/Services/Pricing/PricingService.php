<?php

namespace App\Services\Pricing;

use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\PriceFloor;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M013 price resolution (all amounts excl. VAT, KES):
 *   1. customer-specific price (contract / tender)
 *   2. the customer's price list (tier)
 *   3. the branch's default list
 *   4. the company default list
 * Quantity breaks: the item with the highest min_quantity ≤ qty wins. Effective dates on every row.
 * Floor: most specific price_floors rule (product → category → global, branch-specific first): max(fixed floor,
 * cost × (1 + margin%)); with no rule, cost × (1 + sales.default_min_margin_percent).
 */
class PricingService
{
    /** @return array{reference_price: ?float, source: string, source_label: string, floor: ?float, cost: ?float, tax_rate: float} */
    public function resolve(Product $product, ?Customer $customer, ?string $branchId, float $qty = 1, ?Carbon $date = null): array
    {
        $date ??= today();
        $rate = (float) ($product->taxClass?->rate ?? 0);
        $price = null;
        $source = 'none';
        $label = 'No price set';

        if ($customer) {
            $cp = CustomerPrice::where(['customer_id' => $customer->id, 'product_id' => $product->id])->where(fn ($q) => $this->valid($q, $date))
                ->orderByDesc('valid_from')->first();
            if ($cp) {
                [$price, $source, $label] = [(float) $cp->price, 'customer_price', 'Customer price' . ($cp->reference ? " ({$cp->reference})" : '')];
            }
        }

        if ($price === null) {
            foreach ($this->candidateLists($customer, $branchId) as $list) {
                $item = PriceListItem::where(['price_list_id' => $list->id, 'product_id' => $product->id])
                    ->where('min_quantity', '<=', max($qty, 0.0001))->where(fn ($q) => $this->valid($q, $date))
                    ->orderByDesc('min_quantity')->orderByDesc('valid_from')->first();
                if ($item) {
                    $p = (float) $item->price;
                    $price  = $list->prices_include_vat && $rate > 0 ? round($p / (1 + $rate / 100), 4) : $p;
                    $source = 'list:' . $list->code;
                    $label  = $list->name . ((float) $item->min_quantity > 1 ? ' (qty ' . rtrim(rtrim((string) $item->min_quantity, '0'), '.') . '+)' : '');
                    break;
                }
            }
        }

        $cost = $this->cost($product);

        return [
            'reference_price' => $price !== null ? round($price, 4) : null,
            'source'          => $source,
            'source_label'    => $label,
            'floor'           => $this->floor($product, $branchId, $date, $cost),
            'cost'            => $cost,
            'tax_rate'        => $rate,
        ];
    }

    /** Lists to try, most specific first. */
    public function candidateLists(?Customer $customer, ?string $branchId): array
    {
        $lists = [];
        if ($customer?->price_list_id && ($l = PriceList::where('is_active', true)->find($customer->price_list_id))) {
            $lists[] = $l;
        }
        if ($branchId && ($l = PriceList::where(['is_active' => true, 'is_default' => true, 'branch_id' => $branchId])->first())) {
            $lists[] = $l;
        }
        if ($l = PriceList::where(['is_active' => true, 'is_default' => true])->whereNull('branch_id')->first()) {
            $lists[] = $l;
        }

        return collect($lists)->unique('id')->values()->all();
    }

    public function cost(Product $product): ?float
    {
        $c = DB::table('product_costs')->where('product_id', $product->id)->first(['avg_cost', 'last_cost']);
        $v = $c ? ((float) $c->avg_cost > 0 ? (float) $c->avg_cost : (float) $c->last_cost) : 0.0;

        return $v > 0 ? round($v, 4) : null;
    }

    public function floor(Product $product, ?string $branchId, ?Carbon $date = null, ?float $cost = null): ?float
    {
        $date ??= today();
        $cost ??= $this->cost($product);

        $rules = PriceFloor::query()->where(fn ($q) => $this->valid($q, $date))
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($w) => $w->orWhere('branch_id', $branchId)))
            ->where(fn ($q) => $q->where('product_id', $product->id)
                ->orWhere(fn ($w) => $w->whereNull('product_id')->where('category_id', $product->category_id))
                ->orWhere(fn ($w) => $w->whereNull('product_id')->whereNull('category_id')))
            ->get();

        $rule = $rules->sortBy(fn (PriceFloor $r) => ($r->product_id ? 0 : ($r->category_id ? 2 : 4)) + ($r->branch_id ? 0 : 1))->first();

        if ($rule) {
            $candidates = array_filter([
                $rule->floor_price !== null ? (float) $rule->floor_price : null,
                $rule->min_margin_percent !== null && $cost ? $cost * (1 + (float) $rule->min_margin_percent / 100) : null,
            ], fn ($v) => $v !== null);

            return $candidates ? round(max($candidates), 4) : null;
        }

        $margin = config('sales.default_min_margin_percent');

        return $margin !== null && $cost ? round($cost * (1 + (float) $margin / 100), 4) : null;
    }

    private function valid(Builder $q, Carbon $date): void
    {
        $d = $date->toDateString();
        $q->where(fn ($w) => $w->whereNull('valid_from')->orWhere('valid_from', '<=', $d))
          ->where(fn ($w) => $w->whereNull('valid_to')->orWhere('valid_to', '>=', $d));
    }
}
