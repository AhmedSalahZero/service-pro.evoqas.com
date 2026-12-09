<?php

namespace App\Jobs;

use App\Imports\ContractDataImport;
use App\Models\ContractUpload;
use App\Models\ContractFieldMapping;
use App\Http\Controllers\ContractAnalysisController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Facades\Excel;

class ProcessContractUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $uploadId;

    public $timeout = 1800; // 30 minutes — safe for large files
    public $tries   = 3;

    public function __construct(int $uploadId)
    {
        $this->uploadId = $uploadId;
    }

    public function handle()
    {
        $upload    = ContractUpload::findOrFail($this->uploadId);
        $companyId = $upload->company_id;

        // Get active fields + labels (same logic as controller)
        $activeFields = ContractFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('field_key')
            ->toArray();

        if (empty($activeFields)) {
            $activeFields = array_keys(ContractAnalysisController::FIELDS);
        }

        $fieldLabels = [];
        foreach ($activeFields as $key) {
            $fieldLabels[$key] = ContractAnalysisController::FIELDS[$key] ?? $key;
        }

        $importer = new ContractDataImport(
            $companyId,
            $upload->id,
            $activeFields,
            $fieldLabels,
            $upload->date_format ?? 'DD/MM/YYYY'
        );

        try {
            Excel::import($importer, storage_path('app/private/' . $upload->stored_filename));

            $upload->update([
                'row_count'     => $importer->getRowCount(),
                'status'        => 'done',
                // A finished upload may still carry a note about rows that were left out.
                'error_message' => $importer->skippedSummary(),
            ]);

        } catch (\Exception $e) {
            $upload->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage() . ' | Line: ' . $e->getLine(),
            ]);

            throw $e;
        }
    }
}
