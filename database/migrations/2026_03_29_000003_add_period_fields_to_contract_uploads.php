<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_uploads', function (Blueprint $table) {
            $table->date('period_from')->after('stored_filename');
            $table->date('period_to')->after('period_from');
            $table->string('date_format', 20)->default('DD/MM/YYYY')->after('period_to');
        });
    }

    public function down(): void
    {
        Schema::table('contract_uploads', function (Blueprint $table) {
            $table->dropColumn(['period_from', 'period_to', 'date_format']);
        });
    }
};
