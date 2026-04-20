<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_expense_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();

            // ── Month index (1–12) + label (e.g. "Jan 26") ──────────────────
            $table->tinyInteger('month_index')->unsigned();
            $table->string('month_label', 10);

            // ── Aggregated monthly totals by tab type ────────────────────────
            $table->decimal('total_percentage',     15, 2)->default(0);
            $table->decimal('total_fixed_recurring', 15, 2)->default(0);
            $table->decimal('total_one_time',        15, 2)->default(0);
            $table->decimal('total_per_employee',    15, 2)->default(0);
            $table->decimal('total_employee_bonus',  15, 2)->default(0);

            // ── Grand total opex this month ──────────────────────────────────
            $table->decimal('total_opex', 15, 2)->default(0);

            // ── Business-unit breakdown for P&L per BU ───────────────────────
            // JSON: { "BU Name": { fixed_recurring: x, one_time: x, per_employee: x, ... }, ... }
            $table->json('bu_breakdown')->nullable();

            // ── Row-level breakdown (for Financial Results drill-down) ────────
            // JSON array: [{ row_id, tab_type, label, amount, bu_name|null }, ...]
            $table->json('row_breakdown')->nullable();

            // ── Payment schedule (cash outflow) ──────────────────────────────
            // JSON: { month_1_outflow: x, ..., month_12_outflow: x }
            $table->json('payment_schedule')->nullable();

            $table->timestamps();

            $table->unique(['plan_id', 'month_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_expense_results');
    }
};