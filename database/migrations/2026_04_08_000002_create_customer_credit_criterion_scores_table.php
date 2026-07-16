<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_credit_criterion_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')
                  ->constrained('customer_credit_sessions')
                  ->cascadeOnDelete();
            $table->string('criterion_key');
            $table->string('selected_option_label')->nullable();
            $table->decimal('score', 6, 2)->default(0);   // option score 0–100
            $table->decimal('earned', 6, 4)->default(0);  // weighted contribution
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_credit_criterion_scores');
    }
};