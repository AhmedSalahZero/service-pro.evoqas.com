<?php

namespace App\Imports;

use App\Models\ContractData;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ContractDataImport implements ToCollection, WithHeadingRow, WithChunkReading
{
    protected int $companyId;
    protected int $uploadId;
    protected array $activeFields;
    protected array $fieldLabels;
    protected string $dateFormat;
    protected int $rowCount = 0;
    protected int $maxRows  = 50000;
    protected int $rowsSeen = 0;          // every data row read, blank or not (gives the Excel row number)
    protected array $skipped = [];        // [['row' => 5, 'reason' => '...'], ...]
    protected int $skippedCount = 0;

    // Fast lookup map (normalized header → fieldKey)
    protected array $normalizedFieldMap = [];

    public function __construct(
        int    $companyId,
        int    $uploadId,
        array  $activeFields,
        array  $fieldLabels,
        string $dateFormat = 'DD/MM/YYYY'
    ) {
        $this->companyId    = $companyId;
        $this->uploadId     = $uploadId;
        $this->activeFields = $activeFields;
        $this->fieldLabels  = $fieldLabels;
        $this->dateFormat   = $dateFormat;

        // Pre-build fast lookup — done only once per import
        foreach ($this->activeFields as $fieldKey) {
            $label = $this->fieldLabels[$fieldKey] ?? $fieldKey;
            $norm  = Str::lower(preg_replace('/\s+/', '_', trim($label)));
            $this->normalizedFieldMap[$norm] = $fieldKey;
        }
    }

    public function collection(Collection $rows)
    {
        if ($this->rowCount >= $this->maxRows) return;

        $batch = [];

        foreach ($rows as $row) {
            if ($this->rowCount >= $this->maxRows) break;

            $this->rowsSeen++;
            $excelRow = $this->rowsSeen + 1;           // row 1 of the sheet is the heading

            $rowArray = $row->toArray();
            if ($this->isEmptyRow($rowArray)) continue;

            // Normalize row headers once
            $normalizedRow = [];
            foreach ($rowArray as $colName => $colValue) {
                $colNorm = Str::lower(preg_replace('/\s+/', '_', trim((string)$colName)));
                $normalizedRow[$colNorm] = $colValue;
            }

            $record = [
                'company_id' => $this->companyId,
                'upload_id'  => $this->uploadId,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // O(1) lookup for every active field
            foreach ($this->normalizedFieldMap as $normHeader => $fieldKey) {
                $value = $normalizedRow[$normHeader] ?? null;
                $record[$fieldKey] = $this->castValue($fieldKey, $value);
            }

            // A contract must belong to a customer. A row without one is skipped (and reported)
            // instead of failing the whole file.
            if (!array_key_exists('customer_name', $record) || trim((string) $record['customer_name']) === '') {
                $this->skippedCount++;
                if (count($this->skipped) < 25) {
                    $this->skipped[] = ['row' => $excelRow, 'reason' => 'Customer Name is empty'];
                }
                continue;
            }

            // Auto-compute contract_duration_months if start & end dates present
            if (!empty($record['contract_start_date']) && !empty($record['contract_end_date'])) {
                try {
                    $start = Carbon::parse($record['contract_start_date']);
                    $end   = Carbon::parse($record['contract_end_date']);
                    $record['contract_duration_months'] = (int) $start->diffInMonths($end);
                } catch (\Exception $e) {
                    $record['contract_duration_months'] = null;
                }
            }

            // Default status to 'active' if not supplied
            if (empty($record['contract_status'])) {
                $record['contract_status'] = 'active';
            }

            $batch[] = $record;
            $this->rowCount++;

            if (count($batch) >= 1800) {
                ContractData::insert($batch);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            ContractData::insert($batch);
        }
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /** Short plain-language note for the upload history, or null when nothing was skipped. */
    public function skippedSummary(): ?string
    {
        if ($this->skippedCount === 0) {
            return null;
        }
        $rows = implode(', ', array_column($this->skipped, 'row'));
        $more = $this->skippedCount > count($this->skipped) ? ' and ' . ($this->skippedCount - count($this->skipped)) . ' more' : '';

        return "{$this->skippedCount} row(s) skipped because Customer Name is empty - Excel row(s): {$rows}{$more}.";
    }

    private function castValue(string $fieldKey, $value)
    {
        if ($value === null || $value === '') return null;

        // ── Numeric fields ──────────────────────────────────────────────────
        $numericFields = [
            'value', 'fx_rate', 'value_main_currency',
            'expected_gross_margin_rate', 'renewal_count',
            'contract_duration_months',
        ];

        if (in_array($fieldKey, $numericFields)) {
            $clean = str_replace(',', '', (string)$value);
            return is_numeric($clean) ? (float)$clean : null;
        }

        // ── Boolean fields ──────────────────────────────────────────────────
        if ($fieldKey === 'renewal_flag') {
            $lower = Str::lower(trim((string)$value));
            return in_array($lower, ['1', 'yes', 'true', 'y']) ? 1 : 0;
        }

        // ── Date fields ─────────────────────────────────────────────────────
        if (in_array($fieldKey, ['contract_start_date', 'contract_end_date'])) {
            return $this->parseDate($value);
        }

        // ── Enum normalisation ──────────────────────────────────────────────
        if ($fieldKey === 'contract_nature') {
            $lower = Str::lower(trim((string)$value));
            if (Str::contains($lower, 'retainer')) return 'retainer';
            if (Str::contains($lower, ['job', 'order'])) return 'job_order';
            return null;
        }

        if ($fieldKey === 'contract_status') {
            $lower = Str::lower(trim((string)$value));
            if (Str::contains($lower, 'complet')) return 'completed';
            if (Str::contains($lower, ['hold', 'pause'])) return 'on_hold';
            return 'active';
        }

        if ($fieldKey === 'invoicing_cycle') {
            $lower = Str::lower(trim((string)$value));
            if (Str::contains($lower, 'complet')) return 'on_completion';
            return 'monthly';
        }

        return trim((string)$value);
    }

    private function parseDate($value): ?string
    {
        if ($value === null || $value === '') return null;

        try {
            // Excel serial date number
            if (is_numeric($value) && $value > 1000) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)
                    ->format('Y-m-d');
            }

            $str = trim((string)$value);

            $carbonFormat = match($this->dateFormat) {
                'DD/MM/YYYY' => 'd/m/Y',
                'MM/DD/YYYY' => 'm/d/Y',
                'YYYY/MM/DD' => 'Y/m/d',
                'DD-MM-YYYY' => 'd-m-Y',
                'MM-DD-YYYY' => 'm-d-Y',
                'YYYY-MM-DD' => 'Y-m-d',
                default      => 'd/m/Y',
            };

            return Carbon::createFromFormat($carbonFormat, $str)->format('Y-m-d');

        } catch (\Exception $e) {
            try {
                return Carbon::parse($value)->format('Y-m-d');
            } catch (\Exception $e2) {
                return null;
            }
        }
    }

    private function isEmptyRow(array $row): bool
    {
        return empty(array_filter($row, fn($v) => $v !== null && $v !== ''));
    }

    public function chunkSize(): int
    {
        // 1800 rows × ~22 cols = ~39,600 placeholders — safely under MySQL's 65,535 limit
        return 1800;
    }

    public function getRowCount(): int
    {
        return $this->rowCount;
    }

    public function hitRowLimit(): bool
    {
        return $this->rowCount >= $this->maxRows;
    }
}
