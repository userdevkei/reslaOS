<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Shared Excel/CSV helpers for upload templates: first sheet, header row, rows keyed by Excel row number. */
class SheetReader
{
    /** @return array<int, array<string, ?string>> Excel row number => [header => value] (blank rows skipped) */
    public static function rows(UploadedFile $file, array $required, int $max = 10000): array
    {
        Cell::setValueBinder(new StringValueBinder());
        try {
            $type = match (strtolower($file->getClientOriginalExtension())) {
                'csv', 'txt' => 'Csv',
                'xls'        => 'Xls',
                default      => 'Xlsx',
            };
            $reader = IOFactory::createReader($type);
            if (method_exists($reader, 'setReadDataOnly')) {
                $reader->setReadDataOnly(true);
            }
            $book = $reader->load($file->getRealPath());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Could not read the file. Upload the .xlsx template (or .csv).']);
        }

        $data    = $book->getSheet(0)->toArray(null, true, false, false);
        $headers = array_map(fn ($h) => preg_replace('/\s.*$/', '', strtolower(trim((string) $h))), array_shift($data) ?? []);
        if ($missing = array_diff($required, $headers)) {
            throw ValidationException::withMessages(['file' => 'Missing column(s): ' . implode(', ', $missing) . '. Download the template and keep its first row.']);
        }

        $rows = [];
        foreach ($data as $i => $values) {
            $row = [];
            foreach ($headers as $c => $h) {
                if ($h !== '') {
                    $v = $values[$c] ?? null;
                    $row[$h] = $v === null || trim((string) $v) === '' ? null : trim((string) $v);
                }
            }
            if (array_filter($row, fn ($v) => $v !== null) !== []) {
                $rows[$i + 2] = $row;
            }
        }
        if (count($rows) > $max) {
            throw ValidationException::withMessages(['file' => "At most {$max} rows per upload."]);
        }

        return $rows;
    }

    /** "1,234.50" / "1234.5" → float; null when blank; false when not a number. */
    public static function number(?string $v): float|false|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        $v = str_replace([',', ' ', 'KES', 'KSh'], '', $v);

        return is_numeric($v) ? (float) $v : false;
    }

    /** YYYY-MM-DD, DD/MM/YYYY or an Excel serial date → Y-m-d; null when blank; false when unreadable. */
    public static function date(?string $v): string|false|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v))->toDateString();
            }
            if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
            }

            return Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            return false;
        }
    }

    /** New book with a bold, frozen, filtered header row; text columns keep codes like 0123 intact. */
    public static function book(string $title, array $headers, array $textColumns = []): array
    {
        Cell::setValueBinder(new StringValueBinder());
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle($title);
        $sheet->fromArray([$headers], null, 'A1', true);
        foreach ($textColumns as $i) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getStyle("{$col}:{$col}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        return [$book, $sheet];
    }

    public static function finish(Worksheet $sheet, int $columns, array $editable = []): void
    {
        $last = Coordinate::stringFromColumnIndex($columns);
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
        // Columns to fill in are highlighted.
        $rows = max(2, $sheet->getHighestRow());
        foreach ($editable as $i) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getStyle("{$col}1:{$col}{$rows}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FEF9C3');
        }
        $sheet->freezePane('C2');
        for ($i = 1; $i <= $columns; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->setAutoFilter("A1:{$last}1");
    }

    /** Second sheet with instructions / code lists. */
    public static function reference(Spreadsheet $book, array $sections): void
    {
        $ref = $book->createSheet();
        $ref->setTitle('Help');
        $r = 1;
        foreach ($sections as $title => $lines) {
            $ref->setCellValue('A' . $r, $title);
            $ref->getStyle('A' . $r)->getFont()->setBold(true);
            $r++;
            foreach ($lines as $line) {
                $ref->fromArray([(array) $line], null, 'A' . $r++, true);
            }
            $r++;
        }
        $ref->getColumnDimension('A')->setWidth(28);
        $ref->getColumnDimension('B')->setWidth(100);
        $book->setActiveSheetIndex(0);
    }

    public static function download(Spreadsheet $book, string $filename): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** In-cell drop-down for a column (values kept on a hidden "Lists" sheet). Skipped quietly if the list is empty. */
    public static function dropdown(Spreadsheet $book, Worksheet $sheet, string $column, int $lastRow, array $values, string $name): void
    {
        $values = array_values(array_filter(array_map('strval', $values), fn ($v) => $v !== ''));
        if (! $values) {
            return;
        }
        try {
            $lists = $book->getSheetByName('Lists') ?? tap($book->createSheet(), fn ($s) => $s->setTitle('Lists'));
            $lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            $col = Coordinate::stringFromColumnIndex(($lists->getHighestDataColumn() === 'A' && $lists->getCell('A1')->getValue() === null) ? 1 : Coordinate::columnIndexFromString($lists->getHighestDataColumn()) + 1);
            foreach ($values as $i => $v) {
                $lists->setCellValue($col . ($i + 1), $v);
            }
            $dv = new \PhpOffice\PhpSpreadsheet\Cell\DataValidation();
            $dv->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST)
                ->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP)
                ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setErrorTitle("Unknown {$name}")->setError("Pick one of the {$name} in the list.")
                ->setFormula1('Lists!$' . $col . '$1:$' . $col . '$' . count($values));
            $sheet->setDataValidation("{$column}2:{$column}{$lastRow}", $dv);
            $book->setActiveSheetIndex(0);
        } catch (\Throwable $e) {
            report($e);   // the template still works without drop-downs
        }
    }
}
