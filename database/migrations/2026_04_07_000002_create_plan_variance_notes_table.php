<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_variance_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('row_key', 100);        // e.g. 'net_revenue', 'gross_profit', 'si_5_c_12'
            $table->tinyInteger('month')->nullable(); // 1–12, or null for annual-level note
            $table->text('note')->nullable();
            $table->text('action')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['plan_id', 'row_key', 'month'], 'plan_variance_notes_unique');
            $table->foreign('plan_id')->references('id')->on('financial_annual_plans')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_variance_notes');
    }
};