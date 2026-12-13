<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductFitment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Fitment: which vehicles a part fits. Unverified fitment is shown as "unconfirmed" everywhere. */
class ProductFitmentController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_model_ids'   => ['required', 'array', 'min:1', 'max:50'],
            'vehicle_model_ids.*' => [Rule::exists('vehicle_models', 'id')],
            'year_from'           => ['nullable', 'integer', 'between:1950,2100'],
            'year_to'             => ['nullable', 'integer', 'between:1950,2100', 'gte:year_from'],
            'engine_code'         => ['nullable', 'string', 'max:40'],
            'position'            => ['nullable', 'string', 'max:40'],
            'notes'               => ['nullable', 'string', 'max:255'],
            'evidence'            => ['nullable', 'string', 'max:190'],
            'evidence_source'     => ['required', Rule::in(array_keys(ProductFitment::SOURCES))],
            'evidence_file'       => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
            'verify_now'          => ['nullable', 'boolean'],
        ], [], ['vehicle_model_ids' => 'vehicle models']);

        $engine   = filled($data['engine_code'] ?? null) ? strtoupper(trim($data['engine_code'])) : null;
        $position = filled($data['position'] ?? null) ? trim($data['position']) : null;
        // A super admin's fitment needs no second person; others may opt in only when maker-checker is off.
        $verify   = ($request->boolean('verify_now') || $request->user()->is_platform_admin) && $this->canVerifyOwn($request);

        if ($request->boolean('verify_now') && ! $verify) {
            throw ValidationException::withMessages(['verify_now' => 'Fitment you add must be verified by someone else (maker-checker).']);
        }

        // FR-07: one stored, hashed evidence file (EPC page, bulletin, photo of the old part) backs every line added together.
        $file = $request->file('evidence_file')
            ? app(\App\Services\Files\EvidenceService::class)->store($request->file('evidence_file'), 'fitment', $product, $request->user()) : null;

        $added = 0;
        foreach (array_unique($data['vehicle_model_ids']) as $modelId) {
            $exists = $product->fitments()->where('vehicle_model_id', $modelId)
                ->where('year_from', $data['year_from'] ?? null)->where('year_to', $data['year_to'] ?? null)
                ->where('engine_code', $engine)->where('position', $position)->exists();
            if ($exists) {
                continue;
            }

            $product->fitments()->create([
                'vehicle_model_id' => $modelId,
                'year_from'        => $data['year_from'] ?? null,
                'year_to'          => $data['year_to'] ?? null,
                'engine_code'      => $engine,
                'position'         => $position,
                'notes'            => $data['notes'] ?? null,
                'evidence'         => $data['evidence'] ?? null,
                'evidence_source'  => $data['evidence_source'],
                'evidence_file_id' => $file?->id,
                'created_by'       => $request->user()->id,
                'is_verified'      => $verify,
                'verified_by'      => $verify ? $request->user()->id : null,
                'verified_at'      => $verify ? now() : null,
            ]);
            $added++;
        }

        return redirect()->route('products.show', [$product, 'fitment'])
            ->with('status', $added ? "{$added} fitment " . str('line')->plural($added) . ' added' . ($verify ? ' and verified.' : ' (unconfirmed until verified).') : 'Nothing added: those lines already exist.');
    }

    public function verify(Request $request, Product $product, ProductFitment $fitment): RedirectResponse
    {
        abort_unless($fitment->product_id === $product->id, 404);
        Gate::authorize('products.fitment_verify');

        if (! $request->user()->is_platform_admin && config('inventory.products.fitment_maker_checker', true) && $fitment->created_by === $request->user()->id) {
            return back()->with('error', 'Maker-checker: someone other than the person who added this fitment must verify it.');
        }

        $verified = ! $fitment->is_verified;
        $note = $request->validate(['verify_note' => [$verified ? 'required' : 'nullable', 'string', 'max:255']],
            ['verify_note.required' => 'Say what you checked (e.g. "EPC fig. 1-120 matches VIN JAA…").'])['verify_note'] ?? null;
        if ($verified && ! $fitment->evidence_source && ! $fitment->evidence && ! $fitment->evidence_file_id) {
            return back()->with('error', 'This line has no evidence recorded — remove it and add it again with its source before verifying.');
        }
        $fitment->forceFill([
            'is_verified' => $verified,
            'verified_by' => $verified ? $request->user()->id : null,
            'verified_at' => $verified ? now() : null,
            'verify_note' => $note,
        ])->save();
        audit($verified ? 'fitment.verified' : 'fitment.unverified', "{$product->sku}: fitment " . $fitment->getAuditLabel() . ($verified ? ' verified' : ' marked unverified') . ($note ? " — {$note}" : ''),
            $fitment, [], ['confidence' => $fitment->confidence()], ['product_id' => $product->id, 'maker' => $fitment->created_by]);

        return back()->with('status', 'Fitment ' . ($verified ? 'verified — ' . ucfirst($fitment->confidence()) . '.' : 'marked unverified.'));
    }

    public function destroy(Product $product, ProductFitment $fitment): RedirectResponse
    {
        abort_unless($fitment->product_id === $product->id, 404);
        $fitment->delete();

        return back()->with('status', 'Fitment line removed.');
    }

    private function canVerifyOwn(Request $request): bool
    {
        return Gate::allows('products.fitment_verify')
            && ($request->user()->is_platform_admin || ! config('inventory.products.fitment_maker_checker', true));
    }
}
