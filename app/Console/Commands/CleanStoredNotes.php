<?php

namespace App\Console\Commands;

use App\Support\HtmlSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanStoredNotes extends Command
{
    protected $signature   = 'zavero:clean-notes';
    protected $description = 'Remove program code from dashboard notes saved before notes were cleaned on save';

    public function handle(): int
    {
        $changed = 0;
        foreach (['contract_dashboard_notes', 'sales_dashboard_notes', 'expense_dashboard_notes', 'profitability_dashboard_notes'] as $table) {
            foreach (DB::table($table)->select('id', 'note')->get() as $row) {
                $clean = HtmlSanitizer::clean($row->note);
                if ($clean !== $row->note) {
                    DB::table($table)->where('id', $row->id)->update(['note' => $clean]);
                    $changed++;
                }
            }
        }
        $this->info("Done. {$changed} note(s) were cleaned.");
        return self::SUCCESS;
    }
}
