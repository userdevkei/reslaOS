<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductSupersession;
use App\Models\User;
use App\Services\Workflow\Flow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M038 Superseding chain.
 *  - Links are effective-dated and start "pending"; a second person verifies them (maker-checker).
 *  - Only verified links in effect are followed when suggesting a replacement, so an unverified
 *    or future link never steers a sale.
 *  - Cycles (A → B → … → A) are rejected on create and again on verify.
 *  - When a one-way link comes into effect the old product is flagged "superseded" (applyDue()).
 */
class SupersessionService
{
    public function create(array $data, ?User $by): ProductSupersession
    {
        $old = Product::findOrFail($data['old_product_id']);
        $new = Product::findOrFail($data['new_product_id']);

        if ($old->is($new)) {
            throw ValidationException::withMessages(['new_product_id' => 'A product cannot supersede itself.']);
        }
        if ($new->status === 'discontinued') {
            throw ValidationException::withMessages(['new_product_id' => "{$new->sku} is discontinued and cannot be a replacement."]);
        }

        $live = ProductSupersession::live()
            ->where(fn ($q) => $q->where(['old_product_id' => $old->id, 'new_product_id' => $new->id])
                                 ->orWhere(fn ($r) => $r->where(['old_product_id' => $new->id, 'new_product_id' => $old->id])))
            ->first();
        if ($live) {
            throw ValidationException::withMessages(['new_product_id' => 'These two products are already linked (' . $live->getAuditLabel() . ').']);
        }
        $existing = ProductSupersession::where(['old_product_id' => $old->id, 'new_product_id' => $new->id])->first();

        if (($data['type'] ?? 'replaced') === 'replaced') {
            $this->assertNoCycle($old->id, $new->id);
        }

        return DB::transaction(function () use ($existing, $data, $old, $new, $by) {
            // A rejected/ended link for the same old → new pair is reopened (the pair is unique); history stays in the audit log.
            $link = $existing ?? new ProductSupersession();

            $link->fill([
                'old_product_id'    => $old->id,
                'new_product_id'    => $new->id,
                'type'              => $data['type'] ?? 'replaced',
                'quantity_ratio'    => $data['quantity_ratio'] ?? 1,
                'effective_from'    => $data['effective_from'],
                'effective_to'      => $data['effective_to'] ?? null,
                'reason'            => $data['reason'] ?? null,
                'evidence'          => $data['evidence'] ?? null,
                'status'            => 'pending',
                'created_by'        => $by?->id,
                'verified_by'       => null,
                'verified_at'       => null,
                'verification_note' => null,
                'applied'           => false,
            ])->save();

            // A super admin's link needs no second person.
            if ($by?->is_platform_admin) {
                $this->verify($link, $by, 'Created by a super admin — no second verification required.');
            } else {
                Flow::task([
                    'type' => 'approval', 'title' => "Verify supersession {$old->sku} → {$new->sku}",
                    'body' => 'Evidence: ' . ($data['evidence'] ?? '—') . ($data['reason'] ?? null ? "\nReason: {$data['reason']}" : ''),
                    'subject' => $link, 'url' => route('supersessions.index', ['status' => 'pending']), 'assignee_permission' => 'supersessions.verify',
                ], $by);
            }

            return $link;
        });
    }

    public function verify(ProductSupersession $link, User $by, ?string $note = null): void
    {
        $this->assertStatus($link, ['pending']);
        $this->assertChecker($link, $by);

        if ($link->type === 'replaced') {
            $this->assertNoCycle($link->old_product_id, $link->new_product_id, $link->id);
        }
        if ($link->newProduct->status === 'discontinued') {
            throw ValidationException::withMessages(['link' => "{$link->newProduct->sku} is discontinued; reject this link instead."]);
        }

        DB::transaction(function () use ($link, $by, $note) {
            $link->forceFill(['status' => 'verified', 'verified_by' => $by->id, 'verified_at' => now(), 'verification_note' => $note])->save();
            $this->apply($link);
            Flow::done($link, 'approval', 'done', $by, 'Verified');
            Flow::event('supersession.verified', $link);
        });
    }

    public function reject(ProductSupersession $link, User $by, string $note): void
    {
        $this->assertStatus($link, ['pending']);
        $this->assertChecker($link, $by);

        $link->forceFill(['status' => 'rejected', 'verified_by' => $by->id, 'verified_at' => now(), 'verification_note' => $note])->save();
        Flow::done($link, 'approval', 'done', $by, 'Rejected: ' . $note);
        Flow::notify($link->created_by, 'Supersession rejected: ' . $link->getAuditLabel(), $note, route('supersessions.index'), 'warning');
    }

    /** Stop a link (e.g. OEM reverses the change). The old product is reactivated if this link had superseded it. */
    public function end(ProductSupersession $link, User $by, ?string $note = null): void
    {
        $this->assertStatus($link, ['pending', 'verified']);

        DB::transaction(function () use ($link, $note) {
            $link->forceFill([
                'status'            => 'ended',
                'effective_to'      => $link->effective_from->isFuture() ? $link->effective_from : now()->toDateString(),
                'verification_note' => $note ?: $link->verification_note,
            ])->save();

            $old = $link->oldProduct;
            if ($link->applied && $old->status === 'superseded'
                && ! $old->supersededBy()->inEffect()->where('type', 'replaced')->whereKeyNot($link->id)->exists()) {
                $old->forceFill(['status' => 'inactive'])->save(); // back to a safe, non-selling state; a person re-activates it
            }
        });
    }

    /** Flag the old product "superseded" once a verified one-way link is in effect. */
    public function apply(ProductSupersession $link): bool
    {
        if ($link->applied || $link->type !== 'replaced' || ! $link->isInEffect()) {
            return false;
        }

        $old = $link->oldProduct;
        if (in_array($old->status, ['draft', 'active', 'inactive'], true)) {
            $old->forceFill(['status' => 'superseded'])->save();
        }
        $link->forceFill(['applied' => true])->save();

        return true;
    }

    /** Scheduled daily: applies links whose effective date has arrived. */
    public function applyDue(): int
    {
        $count = 0;
        ProductSupersession::inEffect()->where('applied', false)->where('type', 'replaced')->with('oldProduct')
            ->each(function (ProductSupersession $link) use (&$count) {
                $count += (int) $this->apply($link);
            });

        return $count;
    }

    /* ======================= Chain resolution ======================= */

    /**
     * Walk verified, in-effect one-way links from $product to the latest part.
     *
     * @return array{chain: Collection<int, ProductSupersession>, final: Product, replacement: ?Product, broken: ?string}
     *   replacement = what to offer instead of $product (null when $product itself is current or nothing sellable exists)
     */
    public function resolve(Product $product, ?Carbon $on = null): array
    {
        $chain   = collect();
        $current = $product;
        $seen    = [$product->id => true];
        $max     = (int) config('inventory.supersession.max_chain', 25);

        while ($chain->count() < $max) {
            $next = ProductSupersession::inEffect($on)->where('type', 'replaced')
                ->where('old_product_id', $current->id)->with('newProduct')
                ->orderByDesc('effective_from')->first();

            if (! $next || isset($seen[$next->new_product_id])) {
                break;
            }
            $chain->push($next);
            $seen[$next->new_product_id] = true;
            $current = $next->newProduct;
        }

        $broken = null;
        $replacement = null;
        if ($chain->isNotEmpty()) {
            if ($current->isSellable()) {
                $replacement = $current;
            } else {
                $broken = "The latest part in the chain ({$current->sku}) is {$current->statusLabel()}.";
            }
        }

        return ['chain' => $chain, 'final' => $current, 'replacement' => $replacement, 'broken' => $broken];
    }

    /** Verified, in-effect two-way alternatives (both directions), sellable only. */
    public function interchangeable(Product $product): Collection
    {
        return ProductSupersession::inEffect()->where('type', 'interchangeable')
            ->where(fn ($q) => $q->where('old_product_id', $product->id)->orWhere('new_product_id', $product->id))
            ->with(['oldProduct', 'newProduct'])->get()
            ->map(fn (ProductSupersession $l) => $l->old_product_id === $product->id ? $l->newProduct : $l->oldProduct)
            ->filter(fn (?Product $p) => $p && $p->isSellable())
            ->unique('id')->values();
    }

    /**
     * What the sales screens/API should offer for a product.
     *
     * @return array{sell: ?Product, reason: string, chain: Collection, alternatives: Collection}
     */
    public function suggestion(Product $product): array
    {
        $resolved     = $this->resolve($product);
        $alternatives = $this->interchangeable($product);

        if ($resolved['replacement']) {
            return ['sell' => $resolved['replacement'], 'reason' => "Superseded by {$resolved['replacement']->sku}.", 'chain' => $resolved['chain'], 'alternatives' => $alternatives];
        }
        if ($product->isSellable()) {
            return ['sell' => $product, 'reason' => 'Current part.', 'chain' => collect(), 'alternatives' => $alternatives];
        }

        return [
            'sell'         => null,
            'reason'       => $resolved['broken'] ?? "{$product->sku} is {$product->statusLabel()} and has no verified replacement.",
            'chain'        => $resolved['chain'],
            'alternatives' => $alternatives,
        ];
    }

    /** Older parts that lead to this product (one level), for the product page. */
    public function predecessors(Product $product): Collection
    {
        return $product->supersedes()->with('oldProduct')->whereIn('status', ['pending', 'verified'])->get();
    }

    /* ======================= Guards ======================= */

    /** Adding old → new must not let new reach old through existing live one-way links. */
    private function assertNoCycle(string $oldId, string $newId, ?string $ignoreLinkId = null): void
    {
        $edges = ProductSupersession::live()->where('type', 'replaced')
            ->when($ignoreLinkId, fn ($q) => $q->whereKeyNot($ignoreLinkId))
            ->get(['old_product_id', 'new_product_id'])
            ->groupBy('old_product_id')
            ->map(fn ($g) => $g->pluck('new_product_id')->all());

        $stack = [$newId];
        $seen  = [];
        while ($stack) {
            $id = array_pop($stack);
            if ($id === $oldId) {
                throw ValidationException::withMessages(['new_product_id' => 'This link would create a loop in the superseding chain.']);
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($edges->get($id, []) as $to) {
                $stack[] = $to;
            }
        }
    }

    private function assertStatus(ProductSupersession $link, array $allowed): void
    {
        if (! in_array($link->status, $allowed, true)) {
            throw ValidationException::withMessages(['link' => 'This link is already ' . strtolower(ProductSupersession::STATUSES[$link->status][0] ?? $link->status) . '.']);
        }
    }

    private function assertChecker(ProductSupersession $link, User $by): void
    {
        if (! $by->is_platform_admin && config('inventory.supersession.maker_checker', true) && $link->created_by === $by->id) {
            throw ValidationException::withMessages(['link' => 'Maker-checker: someone other than the person who created this link must verify or reject it.']);
        }
    }
}
