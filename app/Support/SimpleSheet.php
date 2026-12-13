<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One-sheet Excel download from headings + rows (reports). Requires phpoffice/phpspreadsheet. */
class SimpleSheet
{
    /** @param array<int, array<int, mixed>> $rows  @param string[] $meta  lines printed above the table */
    public static function download(string $filename, string $title, array $headings, iterable $rows, array $meta = []): StreamedResponse
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $title), 0, 31) ?: 'Report');

        $r = 1;
        // Colour document logo on top (Settings → Branding); report data starts below it.
        if ($logo = Pdf::logoPath()) {
            $drawing = new Drawing();
            $drawing->setPath($logo);
            $drawing->setHeight(44);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(4);
            $drawing->setWorksheet($sheet);
            $sheet->getRowDimension(1)->setRowHeight(40);
            $r++;
        }
        $org = setting('organization.trading_name') ?: (setting('organization.legal_name') ?: setting('branding.system_name'));
        $sheet->setCellValue('A' . $r, $title);
        $sheet->getStyle('A' . $r)->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(ltrim(Pdf::brandColor(), '#'));
        $r++;
        $sheet->setCellValue('A' . $r, $org);
        $sheet->getStyle('A' . $r)->getFont()->getColor()->setRGB('6B7280');
        $r++;
        if ($wm = request()?->attributes->get('export_watermark')) {   // X-20
            $meta[] = $wm;
        }
        foreach ($meta as $line) {
            $sheet->setCellValue('A' . $r++, $line);
        }
        $r++;
        $headRow = $r;
        $sheet->fromArray([$headings], null, 'A' . $r++, true);
        foreach ($rows as $row) {
            $sheet->fromArray([array_values($row)], null, 'A' . $r++, true);
        }

        $last = Coordinate::stringFromColumnIndex(count($headings));
        $head = $sheet->getStyle("A{$headRow}:{$last}{$headRow}");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim(Pdf::brandColor(), '#'));
        $sheet->freezePane('A' . ($headRow + 1));
        $sheet->setAutoFilter("A{$headRow}:{$last}" . max($headRow, $r - 1));
        for ($i = 1; $i <= count($headings); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        $writer = new Xlsx($book);

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
