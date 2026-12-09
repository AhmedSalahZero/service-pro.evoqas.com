<?php

namespace Tests\Zavero\Support;

// ══════════════════════════════════════════════════════════════════
//  MakesWorkbooks
//
//  Helper for tests that upload an Excel file: builds a real .xlsx
//  from a list of column headings and rows, and afterwards removes any
//  file the app stored while the test ran (so tests leave no mess).
// ══════════════════════════════════════════════════════════════════

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

trait MakesWorkbooks
{
    private array $workbookTempFiles = [];
    private int $uploadsClockStart = 0;

    protected function startUploadWatch(): void
    {
        $this->uploadsClockStart = time() - 1;
    }

    /** Build a real Excel upload. $rows is a list of lists, in the same order as $headers. */
    protected function workbook(array $headers, array $rows, string $name = 'data.xlsx'): UploadedFile
    {
        $sheet = new Spreadsheet();
        $ws    = $sheet->getActiveSheet();
        foreach (array_values($headers) as $c => $h) {
            $ws->setCellValueExplicitByColumnAndRow($c + 1, 1, $h, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        foreach ($rows as $r => $row) {
            foreach (array_values($row) as $c => $v) {
                if ($v === null) continue;
                $type = is_numeric($v) && ! is_string($v)
                    ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                    : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
                $ws->setCellValueExplicitByColumnAndRow($c + 1, $r + 2, $v, $type);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'zvr');
        (new Xlsx($sheet))->save($path);
        $this->workbookTempFiles[] = $path;

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Delete temp workbooks and anything the app stored in the given folders during this test. */
    protected function cleanWorkbooks(array $storedDirs = []): void
    {
        foreach ($this->workbookTempFiles as $f) {
            @unlink($f);
        }
        $this->workbookTempFiles = [];

        foreach ($storedDirs as $dir) {
            $full = storage_path('app/private/' . $dir);
            foreach (glob($full . '/*') ?: [] as $file) {
                if (is_file($file) && filemtime($file) >= $this->uploadsClockStart) {
                    @unlink($file);
                }
            }
        }
    }
}
