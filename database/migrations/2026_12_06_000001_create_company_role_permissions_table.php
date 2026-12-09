<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row = what ONE role may do on ONE feature inside ONE company.
        // No row for a company/role/feature => the built-in default applies
        // (see App\Services\PermissionService::defaults()).
        Schema::create('company_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('role', 30);
            $table->string('feature', 40);
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'role', 'feature'], 'crp_company_role_feature_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_role_permissions');
    }
};
