<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\StockDocument;
use App\Services\Stock\StockSheetService;
use App\Support\SheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Excel template download and line upload for opening stock and adjustment drafts. */
class StockSheetController extends Controller
{
    public function __construct(private StockSheetService $sheets) {}

    public function template(StockDocument $document): StreamedResponse
    {
        Gate::authorize($document->typeConfig()['permissions']['create']);
        $book = $this->sheets->template($document->load('warehouse'), request()->query('bin'));

        return SheetReader::download($book, "{$document->number}-{$document->warehouse->code}-template.xlsx");
    }

    public function upload(Request $request, StockDocument $document): RedirectResponse
    {
        Gate::authorize($document->typeConfig()['permissions']['create']);
        $data = $request->validate([
            'file'    => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'append'  => ['nullable', 'boolean'],
            'default_bin_id' => ['nullable', Rule::exists('bins', 'id')->where('warehouse_id', $document->warehouse_id)],
            'default_lot'    => ['nullable', 'string', 'max:60'],
            'reason'  => [$document->type === 'adjustment' && blank($document->reason) ? 'required' : 'nullable', Rule::in(array_keys(config('inventory.adjustment_reasons')))],
        ], ['reason.required' => 'Choose the reason for this adjustment.']);
        if ($document->type === 'adjustment' && filled($data['reason'] ?? null)) {
            $document->forceFill(['reason' => $data['reason']])->save();
        }

        $result = $this->sheets->import($document->load('warehouse'), $request->file('file'), $request->boolean('append'), $request->user(),
            ['bin_id' => $data['default_bin_id'] ?? null, 'lot' => $data['default_lot'] ?? null]);

        return redirect()->route('stock.documents.show', $document)->with('status', "{$result['lines']} line(s) loaded"
            . ($result['skipped'] ? ", {$result['skipped']} row(s) without a quantity skipped" : '') . '. Check them, then submit.');
    }
}
