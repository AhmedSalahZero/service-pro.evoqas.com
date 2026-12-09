<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_expense_rows', function (Blueprint $table) {
            // Stores the service category chosen on Variable % rows.
            // Used to restore the "All items in category" selection on page reload.
            // Nullable — only populated for tab_type = 'percentage' rows.
            $table->unsignedBigInteger('service_category_id')->nullable()->after('service_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('plan_expense_rows', function (Blueprint $table) {
            $table->dropColumn('service_category_id');
        });
    }
};