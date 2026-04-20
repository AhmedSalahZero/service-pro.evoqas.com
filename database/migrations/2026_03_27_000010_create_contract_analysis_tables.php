<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Uploads — one row per import batch ──────────────────────────────
        Schema::create('contract_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('stored_filename');
            $table->unsignedInteger('row_count')->default(0);
            $table->enum('status', ['processing', 'done', 'failed'])->default('processing');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('company_id');
        });

        // ── 2. Contract data — one row per contract line ───────────────────────
        //
        //    A single contract may appear on multiple rows when it covers more
        //    than one service.  The natural key is (contract_code + service_name)
        //    but we purposely keep no unique constraint because duplicate entries
        //    from re-uploads are handled at the application level (delete-old,
        //    insert-new per upload batch).
        // ──────────────────────────────────────────────────────────────────────
        Schema::create('contract_data', function (Blueprint $table) {
            $table->id();

            // ── Foreign keys ───────────────────────────────────────────────────
            $table->foreignId('upload_id')
                  ->constrained('contract_uploads')
                  ->cascadeOnDelete();
            $table->foreignId('company_id')
                  ->constrained()
                  ->cascadeOnDelete();

            // ── 1. Customer name (always required) ─────────────────────────────
            $table->string('customer_name');

            // ── 2. Customer business sector ────────────────────────────────────
            $table->string('customer_business_sector')->nullable();

            // ── 3–4. Contract identity ─────────────────────────────────────────
            $table->string('contract_name')->nullable();
            $table->string('contract_code')->nullable();

            // ── 5–6. Dates ─────────────────────────────────────────────────────
            $table->date('contract_start_date')->nullable();
            $table->date('contract_end_date')->nullable();

            // ── 17. Duration — stored explicitly; also auto-computed on import ─
            //    Formula: TIMESTAMPDIFF(MONTH, start, end)  — stored so filters
            //    and reports don't need to recalculate on every query.
            $table->unsignedSmallInteger('contract_duration_months')->nullable();

            // ── 7–8. Sales info ────────────────────────────────────────────────
            $table->string('sales_order_number')->nullable();
            $table->string('sales_rep')->nullable();           // free text; field-map

            // ── 9. Contract nature ─────────────────────────────────────────────
            $table->enum('contract_nature', ['retainer', 'job_order'])->nullable();

            // ── 10–12. Service classification ──────────────────────────────────
            $table->string('service_category')->nullable();
            $table->string('service_subcategory')->nullable();  // optional per spec
            $table->string('service_name')->nullable();

            // ── 13–16. Financials ──────────────────────────────────────────────
            $table->decimal('value', 18, 4)->nullable();
            $table->string('currency', 10)->nullable();         // e.g. USD, EGP
            $table->decimal('fx_rate', 14, 6)->nullable();      // rate to main currency
            $table->decimal('value_main_currency', 18, 4)->nullable();

            // ── 18. Invoicing cycle ────────────────────────────────────────────
            $table->enum('invoicing_cycle', ['monthly', 'on_completion'])->nullable();

            // ── 19. Expected gross margin rate (%) ─────────────────────────────
            //    Stored as a decimal, e.g. 35.5 means 35.5 %
            $table->decimal('expected_gross_margin_rate', 8, 4)->nullable();

            // ── 20–21. Renewal info ────────────────────────────────────────────
            $table->boolean('renewal_flag')->default(false);
            $table->unsignedTinyInteger('renewal_count')->default(0);

            // ── 22. Contract status ────────────────────────────────────────────
            //    'active'    — contract is live (default logic: today < end_date)
            //    'completed' — manually or auto-set; today > end_date
            //    'on_hold'   — manually set by user; overrides date logic
            //
            //    The application layer enforces the override rule:
            //      • If status = 'on_hold' → never auto-flip
            //      • If status = 'completed' & today < end_date → keep (user override)
            //      • Otherwise auto-compute from today vs end_date
            //
            $table->enum('contract_status', ['active', 'completed', 'on_hold'])
                  ->default('active');

            // ── Audit ──────────────────────────────────────────────────────────
            // status_override: true means the user manually set the status and
            // we should NOT override it with the date-based auto-logic.
            $table->boolean('status_overridden')->default(false);

            $table->timestamps();

            // ── Indexes for common filter/report queries ───────────────────────
            $table->index('company_id');
            $table->index('upload_id');
            $table->index('contract_code');
            $table->index('contract_start_date');
            $table->index('contract_end_date');
            $table->index('contract_status');
            $table->index('customer_name');
            $table->index(['company_id', 'contract_status']);
            $table->index(['company_id', 'contract_start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_data');
        Schema::dropIfExists('contract_uploads');
    }
};