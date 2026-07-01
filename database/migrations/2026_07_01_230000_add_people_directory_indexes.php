<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->index('created_at', 'people_created_at_index');
            $table->index(['relationship_status', 'created_at'], 'people_status_created_index');
            $table->index(['has_providence_profile', 'created_at'], 'people_profile_created_index');
            $table->index(['interest_level', 'created_at'], 'people_interest_created_index');
            $table->index(['ministry_role', 'created_at'], 'people_role_created_index');
            $table->index('hs_grad_year', 'people_hs_grad_year_index');
            $table->index('pbc_grad_year', 'people_pbc_grad_year_index');
            $table->index('origin', 'people_origin_index');
        });

        Schema::table('churches', function (Blueprint $table) {
            $table->index('name', 'churches_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropIndex('people_created_at_index');
            $table->dropIndex('people_status_created_index');
            $table->dropIndex('people_profile_created_index');
            $table->dropIndex('people_interest_created_index');
            $table->dropIndex('people_role_created_index');
            $table->dropIndex('people_hs_grad_year_index');
            $table->dropIndex('people_pbc_grad_year_index');
            $table->dropIndex('people_origin_index');
        });

        Schema::table('churches', function (Blueprint $table) {
            $table->dropIndex('churches_name_index');
        });
    }
};
