<?php

namespace App\Http\Controllers\Catalogue;

use App\Http\Controllers\Controller;
use App\Services\Catalogue\ProductSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bulk Excel import / export of the product master. */
class ProductTransferController extends Controller
{
    public function __construct(private ProductSpreadsheet $sheets) {}

    public function export(Request $request, ProductController $products): StreamedResponse
    {
        $query = $products->filtered($request);
        $count = (clone $query)->count();
        $book  = $this->sheets->export($query);

        audit('export', "Exported {$count} products to Excel", null, [], [], ['filters' => $request->only(['status', 'category', 'brand', 'type', 'genuineness', 'q']), 'rows' => $count]);

        return $this->download($book, 'products-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function template(): StreamedResponse
    {
        return $this->download($this->sheets->template(), 'product-import-template.xlsx');
    }

    public function create(): View
    {
        return view('products.import', ['report' => session('import_report')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file'    => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:20480'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        @set_time_limit(300);
        $report = $this->sheets->import($request->file('file'), $request->boolean('dry_run'), $request->user());
        $report['file'] = $request->file('file')->getClientOriginalName();
        $report['error_rows'] = count($report['errors']);
        $report['errors'] = array_slice($report['errors'], 0, 500, true);   // keep the flashed session small

        $message = match (true) {
            ! $report['ok']      => 'Nothing was imported: fix the rows listed below and upload again.',
            $report['dry_run']   => "Check passed: {$report['created']} would be created and {$report['updated']} updated. Untick \"Check only\" to import.",
            default              => "Imported: {$report['created']} created, {$report['updated']} updated.",
        };

        return redirect()->route('products.import')->with($report['ok'] ? 'status' : 'error', $message)->with('import_report', $report);
    }

    private function download($book, string $name): StreamedResponse
    {
        $writer = $this->sheets->writer($book);

        return response()->streamDownload(fn () => $writer->save('php://output'), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
