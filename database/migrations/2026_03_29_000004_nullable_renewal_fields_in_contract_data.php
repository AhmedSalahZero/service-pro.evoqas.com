<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_data', function (Blueprint $table) {
            $table->tinyInteger('renewal_flag')->nullable()->default(null)->change();
            $table->tinyInteger('renewal_count')->unsigned()->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('contract_data', function (Blueprint $table) {
            $table->tinyInteger('renewal_flag')->nullable(false)->default(0)->change();
            $table->tinyInteger('renewal_count')->unsigned()->nullable(false)->default(0)->change();
        });
    }
};
